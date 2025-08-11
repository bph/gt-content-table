<?php

if (!defined('ABSPATH')) {
    exit;
}

class GT_Twitter_API {
    
    private $api_key;
    private $api_secret;
    private $access_token;
    private $access_token_secret;
    private $bearer_token;
    
    public function __construct() {
        $this->api_key = get_option('gt_twitter_api_key');
        $this->api_secret = get_option('gt_twitter_api_secret');
        $this->access_token = get_option('gt_twitter_access_token');
        $this->access_token_secret = get_option('gt_twitter_access_token_secret');
        $this->bearer_token = get_option('gt_twitter_bearer_token');
    }
    
    public function is_configured() {
        return !empty($this->api_key) && 
               !empty($this->api_secret) && 
               !empty($this->access_token) && 
               !empty($this->access_token_secret);
    }
    
    public function test_connection() {
        if (!$this->is_configured()) {
            return new WP_Error('not_configured', 'Twitter API credentials not configured');
        }
        
        $response = $this->make_authenticated_request('GET', 'https://api.twitter.com/2/users/me', array());
        
        if (is_wp_error($response)) {
            return $response;
        }
        
        return array(
            'success' => true,
            'user' => $response['data'] ?? array(),
            'message' => 'Twitter API connection successful'
        );
    }
    
    public function post_tweet($content, $options = array()) {
        if (!$this->is_configured()) {
            return new WP_Error('not_configured', 'Twitter API credentials not configured');
        }
        
        if (empty($content)) {
            return new WP_Error('empty_content', 'Tweet content cannot be empty');
        }
        
        if (strlen($content) > 280) {
            return new WP_Error('content_too_long', 'Tweet content exceeds 280 characters');
        }
        
        $tweet_data = array(
            'text' => $content
        );
        
        // Add optional parameters
        if (!empty($options['reply_to'])) {
            $tweet_data['reply'] = array(
                'in_reply_to_tweet_id' => $options['reply_to']
            );
        }
        
        if (!empty($options['media_ids'])) {
            $tweet_data['media'] = array(
                'media_ids' => $options['media_ids']
            );
        }
        
        $response = $this->make_authenticated_request(
            'POST', 
            'https://api.twitter.com/2/tweets',
            $tweet_data
        );
        
        if (is_wp_error($response)) {
            return $response;
        }
        
        return $response['data'] ?? array();
    }
    
    public function get_tweet_analytics($tweet_id) {
        if (!$this->is_configured()) {
            return new WP_Error('not_configured', 'Twitter API credentials not configured');
        }
        
        if (empty($tweet_id)) {
            return new WP_Error('missing_tweet_id', 'Tweet ID is required');
        }
        
        $endpoint = "https://api.twitter.com/2/tweets/{$tweet_id}";
        $params = array(
            'tweet.fields' => 'public_metrics,created_at,author_id'
        );
        
        $response = $this->make_authenticated_request('GET', $endpoint, $params);
        
        if (is_wp_error($response)) {
            return $response;
        }
        
        $tweet_data = $response['data'] ?? array();
        $metrics = $tweet_data['public_metrics'] ?? array();
        
        return array(
            'tweet_id' => $tweet_id,
            'created_at' => $tweet_data['created_at'] ?? '',
            'retweet_count' => $metrics['retweet_count'] ?? 0,
            'like_count' => $metrics['like_count'] ?? 0,
            'reply_count' => $metrics['reply_count'] ?? 0,
            'quote_count' => $metrics['quote_count'] ?? 0,
            'impression_count' => $metrics['impression_count'] ?? 0,
            'url_link_clicks' => $metrics['url_link_clicks'] ?? 0,
            'user_profile_clicks' => $metrics['user_profile_clicks'] ?? 0
        );
    }
    
    public function delete_tweet($tweet_id) {
        if (!$this->is_configured()) {
            return new WP_Error('not_configured', 'Twitter API credentials not configured');
        }
        
        if (empty($tweet_id)) {
            return new WP_Error('missing_tweet_id', 'Tweet ID is required');
        }
        
        $endpoint = "https://api.twitter.com/2/tweets/{$tweet_id}";
        
        $response = $this->make_authenticated_request('DELETE', $endpoint, array());
        
        if (is_wp_error($response)) {
            return $response;
        }
        
        return $response['data'] ?? array();
    }
    
    public function upload_media($file_path, $media_type = 'image') {
        if (!$this->is_configured()) {
            return new WP_Error('not_configured', 'Twitter API credentials not configured');
        }
        
        if (!file_exists($file_path)) {
            return new WP_Error('file_not_found', 'Media file not found');
        }
        
        // Get file info
        $file_size = filesize($file_path);
        $mime_type = mime_content_type($file_path);
        
        // Twitter media upload is a multi-step process
        // Step 1: Initialize upload
        $init_response = $this->initialize_media_upload($file_size, $mime_type);
        if (is_wp_error($init_response)) {
            return $init_response;
        }
        
        $media_id = $init_response['media_id_string'];
        
        // Step 2: Upload file chunks
        $upload_response = $this->upload_media_chunks($media_id, $file_path);
        if (is_wp_error($upload_response)) {
            return $upload_response;
        }
        
        // Step 3: Finalize upload
        $finalize_response = $this->finalize_media_upload($media_id);
        if (is_wp_error($finalize_response)) {
            return $finalize_response;
        }
        
        return array(
            'media_id' => $media_id,
            'size' => $file_size,
            'type' => $mime_type
        );
    }
    
    private function initialize_media_upload($file_size, $mime_type) {
        $params = array(
            'command' => 'INIT',
            'total_bytes' => $file_size,
            'media_type' => $mime_type,
            'media_category' => 'tweet_image'
        );
        
        return $this->make_authenticated_request(
            'POST',
            'https://upload.twitter.com/1.1/media/upload.json',
            $params
        );
    }
    
    private function upload_media_chunks($media_id, $file_path) {
        $file_handle = fopen($file_path, 'rb');
        if (!$file_handle) {
            return new WP_Error('file_read_error', 'Unable to read media file');
        }
        
        $segment_index = 0;
        $chunk_size = 1048576; // 1MB chunks
        
        while (!feof($file_handle)) {
            $chunk = fread($file_handle, $chunk_size);
            
            $params = array(
                'command' => 'APPEND',
                'media_id' => $media_id,
                'segment_index' => $segment_index,
                'media_data' => base64_encode($chunk)
            );
            
            $response = $this->make_authenticated_request(
                'POST',
                'https://upload.twitter.com/1.1/media/upload.json',
                $params
            );
            
            if (is_wp_error($response)) {
                fclose($file_handle);
                return $response;
            }
            
            $segment_index++;
        }
        
        fclose($file_handle);
        return true;
    }
    
    private function finalize_media_upload($media_id) {
        $params = array(
            'command' => 'FINALIZE',
            'media_id' => $media_id
        );
        
        return $this->make_authenticated_request(
            'POST',
            'https://upload.twitter.com/1.1/media/upload.json',
            $params
        );
    }
    
    private function make_authenticated_request($method, $url, $params = array()) {
        $oauth_params = $this->generate_oauth_params();
        
        if ($method === 'GET' && !empty($params)) {
            $url .= '?' . http_build_query($params);
            $params = array();
        }
        
        $oauth_signature = $this->generate_oauth_signature($method, $url, array_merge($oauth_params, $params));
        $oauth_params['oauth_signature'] = $oauth_signature;
        
        $oauth_header = $this->build_oauth_header($oauth_params);
        
        $args = array(
            'method' => $method,
            'headers' => array(
                'Authorization' => $oauth_header,
                'Content-Type' => 'application/json'
            ),
            'timeout' => 30
        );
        
        if ($method !== 'GET' && !empty($params)) {
            $args['body'] = wp_json_encode($params);
        }
        
        $response = wp_remote_request($url, $args);
        
        if (is_wp_error($response)) {
            return $response;
        }
        
        $status_code = wp_remote_retrieve_response_code($response);
        $body = wp_remote_retrieve_body($response);
        
        if ($status_code >= 400) {
            $error_data = json_decode($body, true);
            $error_message = $error_data['detail'] ?? $error_data['title'] ?? 'Twitter API error';
            
            return new WP_Error(
                'twitter_api_error',
                sprintf('Twitter API Error (%d): %s', $status_code, $error_message),
                array('status_code' => $status_code, 'response' => $error_data)
            );
        }
        
        $decoded_response = json_decode($body, true);
        
        if (json_last_error() !== JSON_ERROR_NONE) {
            return new WP_Error('json_decode_error', 'Failed to decode Twitter API response');
        }
        
        return $decoded_response;
    }
    
    private function generate_oauth_params() {
        return array(
            'oauth_consumer_key' => $this->api_key,
            'oauth_nonce' => wp_generate_password(32, false),
            'oauth_signature_method' => 'HMAC-SHA1',
            'oauth_timestamp' => time(),
            'oauth_token' => $this->access_token,
            'oauth_version' => '1.0'
        );
    }
    
    private function generate_oauth_signature($method, $url, $params) {
        // Parse URL to get base
        $url_parts = parse_url($url);
        $base_url = $url_parts['scheme'] . '://' . $url_parts['host'] . $url_parts['path'];
        
        // Sort parameters
        ksort($params);
        
        // Build parameter string
        $param_string = '';
        foreach ($params as $key => $value) {
            $param_string .= '&' . rawurlencode($key) . '=' . rawurlencode($value);
        }
        $param_string = ltrim($param_string, '&');
        
        // Build signature base string
        $signature_base = strtoupper($method) . '&' . rawurlencode($base_url) . '&' . rawurlencode($param_string);
        
        // Build signing key
        $signing_key = rawurlencode($this->api_secret) . '&' . rawurlencode($this->access_token_secret);
        
        // Generate signature
        return base64_encode(hash_hmac('sha1', $signature_base, $signing_key, true));
    }
    
    private function build_oauth_header($oauth_params) {
        $header_params = array();
        
        foreach ($oauth_params as $key => $value) {
            $header_params[] = rawurlencode($key) . '="' . rawurlencode($value) . '"';
        }
        
        return 'OAuth ' . implode(', ', $header_params);
    }
    
    public function get_rate_limit_status() {
        if (!$this->bearer_token) {
            return new WP_Error('no_bearer_token', 'Bearer token required for rate limit check');
        }
        
        $response = wp_remote_get('https://api.twitter.com/2/usage/tweets', array(
            'headers' => array(
                'Authorization' => 'Bearer ' . $this->bearer_token
            )
        ));
        
        if (is_wp_error($response)) {
            return $response;
        }
        
        $body = wp_remote_retrieve_body($response);
        return json_decode($body, true);
    }
    
    public function verify_webhook($webhook_url) {
        // Twitter webhook verification logic would go here
        // This is a placeholder for webhook verification
        return true;
    }
    
    public static function get_setup_instructions() {
        return array(
            'title' => 'Twitter API Setup Instructions',
            'steps' => array(
                '1. Go to https://developer.twitter.com/ and create a new app',
                '2. Generate API Keys and Access Tokens',
                '3. Copy the following credentials to the settings page:',
                '   - API Key (Consumer Key)',
                '   - API Secret (Consumer Secret)', 
                '   - Access Token',
                '   - Access Token Secret',
                '   - Bearer Token (optional, for rate limiting)',
                '4. Test the connection using the button below'
            ),
            'permissions' => array(
                'Read and Write permissions are required',
                'Consider enabling Direct Message permissions for future features'
            ),
            'rate_limits' => array(
                'Tweet creation: 300 per 15 minutes',
                'Tweet deletion: 300 per 15 minutes',
                'Media upload: 300 per 15 minutes'
            )
        );
    }
}