<?php

if (!defined('ABSPATH')) {
    exit;
}

class GT_Social_Post_Generator {
    
    private $ai_client;
    private $database;
    
    public function __construct() {
        $this->database = new GT_Database();
        $this->init_ai_client();
    }
    
    private function init_ai_client() {
        if (!class_exists('WP_AI_Client')) {
            return;
        }
        
        $api_key = get_option('gt_openai_api_key');
        if (empty($api_key)) {
            return;
        }
        
        $this->ai_client = new WP_AI_Client(array(
            'provider' => 'openai',
            'api_key' => $api_key
        ));
    }
    
    public function generate_draft_for_mention($mention_id) {
        if (!$this->ai_client) {
            error_log('GT Mention Tracker: AI client not initialized for social post generation');
            return false;
        }
        
        $mention_data = $this->get_mention_data($mention_id);
        if (!$mention_data) {
            return false;
        }
        
        $prompt = $this->build_social_post_prompt($mention_data);
        $response = $this->ai_client->chat(array(
            'model' => 'gpt-4o-mini',
            'messages' => array(
                array(
                    'role' => 'system',
                    'content' => $prompt['system']
                ),
                array(
                    'role' => 'user',
                    'content' => $prompt['user']
                )
            ),
            'temperature' => 0.7,
            'max_tokens' => 500
        ));
        
        if (is_wp_error($response)) {
            error_log('GT Mention Tracker: Social post generation failed - ' . $response->get_error_message());
            return false;
        }
        
        if (!isset($response['content'])) {
            return false;
        }
        
        return $this->clean_social_post($response['content']);
    }
    
    private function get_mention_data($mention_id) {
        global $wpdb;
        
        $mentions_table = $wpdb->prefix . 'gt_mentions';
        $authors_table = $wpdb->prefix . 'gt_authors';
        $articles_table = $wpdb->prefix . 'gt_articles';
        
        $sql = "SELECT 
            m.*,
            a.name as author_name,
            a.social_handles as author_social_handles,
            ar.title as article_title,
            ar.url as article_url,
            ar.domain as article_domain,
            ar.meta_description as article_description
        FROM $mentions_table m
        LEFT JOIN $authors_table a ON m.author_id = a.id
        LEFT JOIN $articles_table ar ON m.article_id = ar.id
        WHERE m.id = %d";
        
        return $wpdb->get_row($wpdb->prepare($sql, $mention_id));
    }
    
    private function build_social_post_prompt($mention_data) {
        $social_handles = !empty($mention_data->author_social_handles) 
            ? json_decode($mention_data->author_social_handles, true) 
            : array();
        
        $twitter_handle = $this->get_twitter_handle($social_handles);
        $author_mention = $twitter_handle ? "@$twitter_handle" : $mention_data->author_name;
        
        $system_prompt = "You are a social media manager for Gutenberg Times, a WordPress newsletter. 
Your job is to create engaging social media posts about articles mentioned in the newsletter.

TONE AND STYLE:
- Professional yet friendly and approachable
- Focus on the value and insights the article provides
- Use active voice and engaging language
- Include relevant WordPress/Gutenberg hashtags
- Keep posts concise and shareable

REQUIREMENTS:
- Stay within 280 characters for Twitter compatibility
- Always mention the author (use their @handle if provided, otherwise their name)
- Include 2-3 relevant hashtags
- Make the post compelling - why should people read this?
- Don't just restate the title - add context or highlight key insights

HASHTAG GUIDELINES:
Use appropriate hashtags from: #WordPress #Gutenberg #BlockEditor #WebDev #OpenSource #WP #WordPressDev #Blocks #FullSite #FSE #WebDesign";

        $user_prompt = "Create a social media post for this article mention:

ARTICLE: {$mention_data->article_title}
AUTHOR: {$mention_data->author_name}" . ($twitter_handle ? " (Twitter: @$twitter_handle)" : "") . "
URL: {$mention_data->article_url}
DOMAIN: {$mention_data->article_domain}
SECTION: {$mention_data->section}
EXCERPT: {$mention_data->excerpt}

Generate an engaging social post that highlights why this article is worth reading.";

        return array(
            'system' => $system_prompt,
            'user' => $user_prompt
        );
    }
    
    private function get_twitter_handle($social_handles) {
        if (empty($social_handles) || !is_array($social_handles)) {
            return null;
        }
        
        // Check for Twitter handle first
        if (!empty($social_handles['twitter'])) {
            return ltrim($social_handles['twitter'], '@');
        }
        
        // Check for X handle as fallback
        if (!empty($social_handles['x'])) {
            return ltrim($social_handles['x'], '@');
        }
        
        return null;
    }
    
    private function clean_social_post($content) {
        // Remove quotes if the AI wrapped the response
        $content = trim($content, '"\'');
        
        // Ensure we don't exceed character limits
        if (strlen($content) > 280) {
            $content = substr($content, 0, 277) . '...';
        }
        
        return $content;
    }
    
    public function generate_multiple_variants($mention_id, $count = 3) {
        $variants = array();
        
        for ($i = 0; $i < $count; $i++) {
            $variant = $this->generate_draft_for_mention($mention_id);
            if ($variant) {
                $variants[] = $variant;
            }
            
            // Small delay between requests to avoid rate limiting
            usleep(500000); // 0.5 seconds
        }
        
        return $variants;
    }
    
    public function get_suggested_hashtags($domain, $section = '') {
        $hashtags = array('#WordPress', '#Gutenberg');
        
        // Add domain-specific hashtags
        if (strpos($domain, 'developer.wordpress.org') !== false) {
            $hashtags[] = '#WordPressDev';
        }
        
        if (strpos($domain, 'make.wordpress.org') !== false) {
            $hashtags[] = '#WordPressDev';
            $hashtags[] = '#OpenSource';
        }
        
        // Add section-specific hashtags
        $section_lower = strtolower($section);
        if (strpos($section_lower, 'block') !== false) {
            $hashtags[] = '#BlockEditor';
            $hashtags[] = '#Blocks';
        }
        
        if (strpos($section_lower, 'theme') !== false) {
            $hashtags[] = '#WordPressThemes';
        }
        
        if (strpos($section_lower, 'plugin') !== false) {
            $hashtags[] = '#WordPressPlugins';
        }
        
        if (strpos($section_lower, 'full site') !== false || strpos($section_lower, 'fse') !== false) {
            $hashtags[] = '#FSE';
            $hashtags[] = '#FullSite';
        }
        
        return array_unique($hashtags);
    }
    
    public function schedule_social_posts($mention_ids, $platform = 'twitter', $delay_minutes = 30) {
        if (!class_exists('GT_Twitter_API')) {
            return new WP_Error('missing_api', 'Social media API not available');
        }
        
        $results = array(
            'scheduled' => 0,
            'failed' => 0,
            'errors' => array()
        );
        
        $base_time = time();
        
        foreach ($mention_ids as $index => $mention_id) {
            $scheduled_time = $base_time + ($index * $delay_minutes * 60);
            
            if ($this->schedule_single_post($mention_id, $platform, $scheduled_time)) {
                $results['scheduled']++;
            } else {
                $results['failed']++;
                $results['errors'][] = "Failed to schedule post for mention ID: $mention_id";
            }
        }
        
        return $results;
    }
    
    private function schedule_single_post($mention_id, $platform, $scheduled_time) {
        global $wpdb;
        
        $mentions_table = $wpdb->prefix . 'gt_mentions';
        
        // Update mention with scheduling info
        $result = $wpdb->update(
            $mentions_table,
            array(
                'social_post_status' => 'scheduled',
                'scheduled_at' => date('Y-m-d H:i:s', $scheduled_time)
            ),
            array('id' => $mention_id),
            array('%s', '%s'),
            array('%d')
        );
        
        if ($result === false) {
            return false;
        }
        
        // Schedule WordPress cron job
        wp_schedule_single_event($scheduled_time, 'gt_post_to_social', array($mention_id, $platform));
        
        return true;
    }
    
    public function post_to_social_media($mention_id, $platform = 'twitter') {
        if (!class_exists('GT_Twitter_API')) {
            $this->mark_post_failed($mention_id, 'Social media API not available');
            return false;
        }
        
        global $wpdb;
        $mentions_table = $wpdb->prefix . 'gt_mentions';
        
        // Get the social post draft
        $mention = $wpdb->get_row($wpdb->prepare(
            "SELECT social_post_draft FROM $mentions_table WHERE id = %d",
            $mention_id
        ));
        
        if (!$mention || empty($mention->social_post_draft)) {
            $this->mark_post_failed($mention_id, 'No social post draft available');
            return false;
        }
        
        // Post to social media
        $api = new GT_Twitter_API();
        $post_result = $api->post_tweet($mention->social_post_draft);
        
        if (is_wp_error($post_result)) {
            $this->mark_post_failed($mention_id, $post_result->get_error_message());
            return false;
        }
        
        // Mark as posted
        $wpdb->update(
            $mentions_table,
            array(
                'social_post_status' => 'posted',
                'twitter_post_id' => $post_result['id'] ?? '',
                'posted_at' => current_time('mysql')
            ),
            array('id' => $mention_id),
            array('%s', '%s', '%s'),
            array('%d')
        );
        
        return true;
    }
    
    private function mark_post_failed($mention_id, $error_message) {
        global $wpdb;
        $mentions_table = $wpdb->prefix . 'gt_mentions';
        
        $wpdb->update(
            $mentions_table,
            array('social_post_status' => 'failed'),
            array('id' => $mention_id),
            array('%s'),
            array('%d')
        );
        
        error_log("GT Mention Tracker: Failed to post mention ID $mention_id - $error_message");
    }
    
    public function get_post_analytics($mention_id) {
        if (!class_exists('GT_Twitter_API')) {
            return false;
        }
        
        global $wpdb;
        $mentions_table = $wpdb->prefix . 'gt_mentions';
        
        $mention = $wpdb->get_row($wpdb->prepare(
            "SELECT twitter_post_id FROM $mentions_table WHERE id = %d",
            $mention_id
        ));
        
        if (!$mention || empty($mention->twitter_post_id)) {
            return false;
        }
        
        $api = new GT_Twitter_API();
        $analytics = $api->get_tweet_analytics($mention->twitter_post_id);
        
        if (!is_wp_error($analytics)) {
            // Store analytics in database
            $wpdb->update(
                $mentions_table,
                array('engagement_stats' => wp_json_encode($analytics)),
                array('id' => $mention_id),
                array('%s'),
                array('%d')
            );
        }
        
        return $analytics;
    }
}

// Register the cron hook
add_action('gt_post_to_social', function($mention_id, $platform) {
    $generator = new GT_Social_Post_Generator();
    $generator->post_to_social_media($mention_id, $platform);
}, 10, 2);