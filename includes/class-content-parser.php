<?php

if (!defined('ABSPATH')) {
    exit;
}

class GT_Content_Parser {
    
    private $ai_client;
    private $database;
    
    public function __construct() {
        $this->database = new GT_Database();
        $this->init_ai_client();
    }
    
    private function init_ai_client() {
        if (!class_exists('WP_AI_Client')) {
            add_action('admin_notices', array($this, 'missing_ai_client_notice'));
            return;
        }
        
        $api_key = get_option('gt_openai_api_key');
        if (empty($api_key)) {
            add_action('admin_notices', array($this, 'missing_api_key_notice'));
            return;
        }
        
        $this->ai_client = new WP_AI_Client(array(
            'provider' => 'openai',
            'api_key' => $api_key
        ));
    }
    
    public function missing_ai_client_notice() {
        echo '<div class="notice notice-error"><p>GT Mention Tracker requires the WordPress PHP AI Client plugin to be installed and activated.</p></div>';
    }
    
    public function missing_api_key_notice() {
        echo '<div class="notice notice-warning"><p>GT Mention Tracker: Please configure your OpenAI API key in the <a href="' . admin_url('admin.php?page=gt-settings') . '">settings</a>.</p></div>';
    }
    
    public function process_newsletter($post_id, $post) {
        if (!$this->ai_client) {
            error_log('GT Mention Tracker: AI client not initialized');
            return false;
        }
        
        $edition_number = $this->extract_edition_number($post->post_title);
        $content = $this->clean_content($post->post_content);
        
        $mentions = $this->parse_with_ai($content, $edition_number);
        
        if (is_wp_error($mentions)) {
            error_log('GT Mention Tracker: AI parsing failed - ' . $mentions->get_error_message());
            return false;
        }
        
        if (empty($mentions)) {
            return 0;
        }
        
        $processed_count = 0;
        foreach ($mentions as $mention_data) {
            if ($this->process_mention($post_id, $edition_number, $mention_data)) {
                $processed_count++;
            }
        }
        
        return $processed_count;
    }
    
    private function parse_with_ai($content, $edition_number) {
        $prompt = $this->build_extraction_prompt();
        
        $response = $this->ai_client->chat(array(
            'model' => 'gpt-4o-mini',
            'messages' => array(
                array(
                    'role' => 'system',
                    'content' => $prompt
                ),
                array(
                    'role' => 'user',
                    'content' => "NEWSLETTER EDITION #$edition_number\n\n" . $content
                )
            ),
            'temperature' => 0.1,
            'max_tokens' => 2000,
            'response_format' => array('type' => 'json_object')
        ));
        
        if (is_wp_error($response)) {
            return $response;
        }
        
        if (!isset($response['content'])) {
            return new WP_Error('invalid_response', 'Invalid AI response format');
        }
        
        $parsed_content = json_decode($response['content'], true);
        
        if (json_last_error() !== JSON_ERROR_NONE) {
            return new WP_Error('json_parse_error', 'Failed to parse AI response: ' . json_last_error_msg());
        }
        
        if (!isset($parsed_content['mentions']) || !is_array($parsed_content['mentions'])) {
            return array();
        }
        
        return $this->validate_mentions($parsed_content['mentions']);
    }
    
    private function build_extraction_prompt() {
        return "You are an expert at parsing Gutenberg Times newsletter content to extract article mentions.

TASK: Extract all article mentions from the newsletter content provided.

WHAT TO EXTRACT:
- Article title (clean, without formatting)
- Author name (full name, consistent format)
- Article URL (complete, valid URL)
- Newsletter section (e.g., 'Developing Gutenberg and WordPress', 'Plugins, Themes, and Tools')
- Brief excerpt or description if available

WHAT TO IGNORE:
- WordPress.org plugin/theme directory links
- Internal Gutenberg Times links
- Social media profile links
- Navigation/footer content
- Advertisements or sponsored content

WHAT TO KEEP from WordPress.org:
- Developer blog posts (developer.wordpress.org/news/)
- Make team posts (make.wordpress.org/*)
- Learn WordPress content (learn.wordpress.org)
- Documentation articles

OUTPUT FORMAT: Return valid JSON only:
{
  \"mentions\": [
    {
      \"title\": \"Article title here\",
      \"author\": \"Author Name\",
      \"url\": \"https://example.com/article\",
      \"section\": \"Section name\",
      \"excerpt\": \"Brief description if available\"
    }
  ]
}

IMPORTANT RULES:
1. Extract ONLY genuine article/blog post mentions
2. Ensure URLs are complete and valid
3. Standardize author names (e.g., 'Rich Tabor' not 'Richard Tabor')
4. Clean titles of markdown formatting (**bold**, etc.)
5. If uncertain about a mention, include it - human review will validate
6. Return empty mentions array if no valid mentions found

Newsletter content to parse:";
    }
    
    private function validate_mentions($mentions) {
        $valid_mentions = array();
        
        foreach ($mentions as $mention) {
            if (!$this->is_valid_mention($mention)) {
                continue;
            }
            
            $cleaned_mention = array(
                'title' => sanitize_text_field($mention['title']),
                'author' => sanitize_text_field($mention['author']),
                'url' => esc_url_raw($mention['url']),
                'section' => sanitize_text_field($mention['section'] ?? ''),
                'excerpt' => sanitize_textarea_field($mention['excerpt'] ?? '')
            );
            
            $valid_mentions[] = $cleaned_mention;
        }
        
        return $valid_mentions;
    }
    
    private function is_valid_mention($mention) {
        if (empty($mention['title']) || empty($mention['author']) || empty($mention['url'])) {
            return false;
        }
        
        if (strlen($mention['title']) < 10 || strlen($mention['title']) > 500) {
            return false;
        }
        
        if (!filter_var($mention['url'], FILTER_VALIDATE_URL)) {
            return false;
        }
        
        return $this->is_allowed_url($mention['url']);
    }
    
    private function is_allowed_url($url) {
        $parsed_url = parse_url($url);
        $domain = $parsed_url['host'] ?? '';
        $path = $parsed_url['path'] ?? '';
        
        // Block social media and internal links
        $blocked_domains = array(
            'gutenbergtimes.com',
            'twitter.com',
            'x.com',
            'linkedin.com',
            'facebook.com',
            'instagram.com',
            'youtube.com'
        );
        
        if (in_array($domain, $blocked_domains)) {
            return false;
        }
        
        // Special handling for WordPress.org
        if ($domain === 'wordpress.org') {
            return $this->is_wordpress_org_content_link($path);
        }
        
        return true;
    }
    
    private function is_wordpress_org_content_link($path) {
        $allowed_paths = array(
            '/news/',
            '/developer/',
            '/make/',
            '/learn/',
            '/support/article/',
            '/documentation/'
        );
        
        $blocked_paths = array(
            '/plugins/',
            '/themes/',
            '/about/',
            '/hosting/',
            '/download/',
            '/showcase/'
        );
        
        // Check blocked paths first
        foreach ($blocked_paths as $blocked_path) {
            if (strpos($path, $blocked_path) !== false) {
                return false;
            }
        }
        
        // Check allowed paths
        foreach ($allowed_paths as $allowed_path) {
            if (strpos($path, $allowed_path) !== false) {
                return true;
            }
        }
        
        return false; // Default to blocking other WordPress.org links
    }
    
    private function process_mention($post_id, $edition_number, $mention_data) {
        $author_id = $this->get_or_create_author($mention_data['author']);
        $article_id = $this->get_or_create_article($mention_data);
        
        if (!$author_id || !$article_id) {
            return false;
        }
        
        $mention_id = $this->database->insert_mention(array(
            'newsletter_post_id' => $post_id,
            'edition_number' => $edition_number,
            'author_id' => $author_id,
            'article_id' => $article_id,
            'section' => $mention_data['section'],
            'excerpt' => $mention_data['excerpt'],
            'status' => 'needs_review'
        ));
        
        if ($mention_id) {
            $this->generate_social_post_draft($mention_id);
            $this->update_author_mention_count($author_id);
            return true;
        }
        
        return false;
    }
    
    private function get_or_create_author($author_name) {
        global $wpdb;
        
        $authors_table = $wpdb->prefix . 'gt_authors';
        $slug = sanitize_title($author_name);
        
        // Look for existing author by name or slug
        $existing = $wpdb->get_row($wpdb->prepare(
            "SELECT id FROM $authors_table WHERE slug = %s OR name = %s",
            $slug, $author_name
        ));
        
        if ($existing) {
            return $existing->id;
        }
        
        // Create new author
        $author_data = array(
            'name' => $author_name,
            'slug' => $slug,
            'social_handles' => wp_json_encode(array()),
            'handle_status' => 'missing'
        );
        
        if ($this->database->insert_author($author_data)) {
            return $wpdb->insert_id;
        }
        
        return false;
    }
    
    private function get_or_create_article($mention_data) {
        global $wpdb;
        
        $articles_table = $wpdb->prefix . 'gt_articles';
        
        // Check if article already exists
        $existing = $wpdb->get_row($wpdb->prepare(
            "SELECT id FROM $articles_table WHERE url = %s",
            $mention_data['url']
        ));
        
        if ($existing) {
            return $existing->id;
        }
        
        // Create new article
        $article_data = array(
            'title' => $mention_data['title'],
            'url' => $mention_data['url'],
            'meta_description' => $mention_data['excerpt']
        );
        
        if ($this->database->insert_article($article_data)) {
            return $wpdb->insert_id;
        }
        
        return false;
    }
    
    private function generate_social_post_draft($mention_id) {
        if (!class_exists('GT_Social_Post_Generator')) {
            return;
        }
        
        $generator = new GT_Social_Post_Generator();
        $draft = $generator->generate_draft_for_mention($mention_id);
        
        if ($draft) {
            global $wpdb;
            $mentions_table = $wpdb->prefix . 'gt_mentions';
            
            $wpdb->update(
                $mentions_table,
                array('social_post_draft' => $draft),
                array('id' => $mention_id),
                array('%s'),
                array('%d')
            );
        }
    }
    
    private function update_author_mention_count($author_id) {
        global $wpdb;
        
        $authors_table = $wpdb->prefix . 'gt_authors';
        $mentions_table = $wpdb->prefix . 'gt_mentions';
        
        $count = $wpdb->get_var($wpdb->prepare(
            "SELECT COUNT(*) FROM $mentions_table WHERE author_id = %d",
            $author_id
        ));
        
        $wpdb->update(
            $authors_table,
            array('total_mentions' => $count),
            array('id' => $author_id),
            array('%d'),
            array('%d')
        );
    }
    
    private function extract_edition_number($title) {
        // Match "Edition #337" or "Weekend Edition 337"
        if (preg_match('/Edition\s*#?(\d+)/i', $title, $matches)) {
            return intval($matches[1]);
        }
        
        // Fallback to any number in title
        if (preg_match('/(\d+)/', $title, $matches)) {
            return intval($matches[1]);
        }
        
        return 0;
    }
    
    private function clean_content($content) {
        // Strip HTML tags but preserve structure
        $content = wp_strip_all_tags($content);
        
        // Normalize whitespace
        $content = preg_replace('/\s+/', ' ', $content);
        
        // Remove common newsletter header/footer content
        $content = preg_replace('/^.*?(?=Developing Gutenberg|This Week|Featured|New Blocks)/i', '', $content);
        $content = preg_replace('/Thanks for reading.*$/i', '', $content);
        $content = preg_replace('/Subscribe to.*$/i', '', $content);
        
        return trim($content);
    }
    
    public function process_historical_newsletters($args = array()) {
        $defaults = array(
            'post_ids' => array(),
            'date_start' => '2018-01-01',
            'date_end' => current_time('Y-m-d'),
            'batch_size' => 10
        );
        
        $args = wp_parse_args($args, $defaults);
        
        $results = array(
            'processed' => 0,
            'mentions_found' => 0,
            'errors' => array(),
            'status' => 'processing'
        );
        
        $newsletters = $this->get_newsletter_posts($args);
        
        if (empty($newsletters)) {
            $results['status'] = 'no_posts_found';
            return $results;
        }
        
        $batch = array_slice($newsletters, 0, $args['batch_size']);
        
        foreach ($batch as $post) {
            try {
                $mention_count = $this->process_newsletter($post->ID, $post);
                
                if ($mention_count !== false) {
                    $results['processed']++;
                    $results['mentions_found'] += $mention_count;
                } else {
                    $results['errors'][] = array(
                        'post_id' => $post->ID,
                        'title' => $post->post_title,
                        'error' => 'Processing failed'
                    );
                }
            } catch (Exception $e) {
                $results['errors'][] = array(
                    'post_id' => $post->ID,
                    'title' => $post->post_title,
                    'error' => $e->getMessage()
                );
            }
        }
        
        $results['status'] = count($newsletters) > $args['batch_size'] ? 'more_batches' : 'complete';
        $results['remaining'] = max(0, count($newsletters) - $args['batch_size']);
        
        return $results;
    }
    
    private function get_newsletter_posts($args) {
        $query_args = array(
            'post_type' => 'post',
            'post_status' => 'publish',
            'posts_per_page' => -1,
            'orderby' => 'date',
            'order' => 'ASC'
        );
        
        if (!empty($args['post_ids'])) {
            $query_args['post__in'] = $args['post_ids'];
        } else {
            $query_args['date_query'] = array(
                array(
                    'after' => $args['date_start'],
                    'before' => $args['date_end'],
                    'inclusive' => true
                )
            );
            
            // Look for newsletter-like titles
            $query_args['s'] = 'Edition';
        }
        
        return get_posts($query_args);
    }
}