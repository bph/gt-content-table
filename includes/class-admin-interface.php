<?php

if (!defined('ABSPATH')) {
    exit;
}

class GT_Admin_Interface {
    
    private $database;
    
    public function __construct() {
        $this->database = new GT_Database();
        add_action('wp_ajax_gt_get_mentions', array($this, 'ajax_get_mentions'));
        add_action('wp_ajax_gt_get_authors', array($this, 'ajax_get_authors'));
        add_action('wp_ajax_gt_update_mention', array($this, 'ajax_update_mention'));
        add_action('wp_ajax_gt_bulk_action', array($this, 'ajax_bulk_action'));
        add_action('wp_ajax_gt_get_settings', array($this, 'ajax_get_settings'));
        add_action('wp_ajax_gt_save_settings', array($this, 'ajax_save_settings'));
        add_action('wp_ajax_gt_test_twitter_connection', array($this, 'ajax_test_twitter_connection'));
        add_action('wp_ajax_gt_import_historical', array($this, 'ajax_import_historical'));
    }
    
    public function render_mentions_page() {
        echo '<div class="wrap">';
        echo '<h1>GT Mentions</h1>';
        echo '<div id="gt-mentions-dataview"></div>';
        echo '</div>';
    }
    
    public function render_authors_page() {
        echo '<div class="wrap">';
        echo '<h1>Authors</h1>';
        echo '<div id="gt-authors-dataview"></div>';
        echo '</div>';
    }
    
    public function ajax_get_mentions() {
        if (!current_user_can('manage_options')) {
            wp_die('Insufficient permissions');
        }
        
        check_ajax_referer('gt_admin_nonce', 'nonce');
        
        $page = intval($_GET['page'] ?? 1);
        $per_page = intval($_GET['per_page'] ?? 20);
        $search = sanitize_text_field($_GET['search'] ?? '');
        $status = sanitize_text_field($_GET['status'] ?? '');
        $edition = intval($_GET['edition'] ?? 0);
        $orderby = sanitize_text_field($_GET['orderby'] ?? 'mention_date');
        $order = sanitize_text_field($_GET['order'] ?? 'DESC');
        
        $offset = ($page - 1) * $per_page;
        
        $args = array(
            'limit' => $per_page,
            'offset' => $offset,
            'search' => $search,
            'status' => $status,
            'edition' => $edition > 0 ? $edition : '',
            'orderby' => $orderby,
            'order' => $order
        );
        
        $mentions = $this->database->get_mentions($args);
        $total = $this->database->get_mention_count($args);
        
        // Format data for DataViews
        $formatted_mentions = array_map(array($this, 'format_mention_for_dataview'), $mentions);
        
        wp_send_json_success(array(
            'data' => $formatted_mentions,
            'total' => $total,
            'page' => $page,
            'per_page' => $per_page,
            'total_pages' => ceil($total / $per_page)
        ));
    }
    
    public function ajax_get_authors() {
        if (!current_user_can('manage_options')) {
            wp_die('Insufficient permissions');
        }
        
        check_ajax_referer('gt_admin_nonce', 'nonce');
        
        global $wpdb;
        $authors_table = $wpdb->prefix . 'gt_authors';
        
        $page = intval($_GET['page'] ?? 1);
        $per_page = intval($_GET['per_page'] ?? 20);
        $search = sanitize_text_field($_GET['search'] ?? '');
        $handle_status = sanitize_text_field($_GET['handle_status'] ?? '');
        
        $offset = ($page - 1) * $per_page;
        
        $where_clauses = array('1=1');
        $where_params = array();
        
        if (!empty($search)) {
            $where_clauses[] = 'name LIKE %s';
            $where_params[] = '%' . $wpdb->esc_like($search) . '%';
        }
        
        if (!empty($handle_status)) {
            $where_clauses[] = 'handle_status = %s';
            $where_params[] = $handle_status;
        }
        
        $where_sql = implode(' AND ', $where_clauses);
        
        $sql = "SELECT * FROM $authors_table WHERE $where_sql ORDER BY total_mentions DESC LIMIT %d OFFSET %d";
        $where_params[] = $per_page;
        $where_params[] = $offset;
        
        $authors = $wpdb->get_results($wpdb->prepare($sql, $where_params));
        
        $count_sql = "SELECT COUNT(*) FROM $authors_table WHERE $where_sql";
        $total = $wpdb->get_var($wpdb->prepare($count_sql, array_slice($where_params, 0, -2)));
        
        $formatted_authors = array_map(array($this, 'format_author_for_dataview'), $authors);
        
        wp_send_json_success(array(
            'data' => $formatted_authors,
            'total' => intval($total),
            'page' => $page,
            'per_page' => $per_page,
            'total_pages' => ceil($total / $per_page)
        ));
    }
    
    public function ajax_update_mention() {
        if (!current_user_can('manage_options')) {
            wp_die('Insufficient permissions');
        }
        
        check_ajax_referer('gt_admin_nonce', 'nonce');
        
        $mention_id = intval($_POST['mention_id']);
        $field = sanitize_text_field($_POST['field']);
        $value = sanitize_textarea_field($_POST['value']);
        
        if (!$mention_id || !$field) {
            wp_send_json_error('Invalid parameters');
        }
        
        global $wpdb;
        $mentions_table = $wpdb->prefix . 'gt_mentions';
        
        $allowed_fields = array('social_post_draft', 'social_post_status', 'status', 'section', 'excerpt');
        
        if (!in_array($field, $allowed_fields)) {
            wp_send_json_error('Field not allowed for update');
        }
        
        $result = $wpdb->update(
            $mentions_table,
            array($field => $value),
            array('id' => $mention_id),
            array('%s'),
            array('%d')
        );
        
        if ($result !== false) {
            wp_send_json_success(array('message' => 'Updated successfully'));
        } else {
            wp_send_json_error('Update failed');
        }
    }
    
    public function ajax_bulk_action() {
        if (!current_user_can('manage_options')) {
            wp_die('Insufficient permissions');
        }
        
        check_ajax_referer('gt_admin_nonce', 'nonce');
        
        $action = sanitize_text_field($_POST['action_type']);
        $mention_ids = array_map('intval', $_POST['mention_ids'] ?? array());
        
        if (empty($mention_ids)) {
            wp_send_json_error('No mentions selected');
        }
        
        $results = array(
            'success' => 0,
            'failed' => 0,
            'messages' => array()
        );
        
        switch ($action) {
            case 'approve':
                $results = $this->bulk_approve_mentions($mention_ids);
                break;
                
            case 'generate_social_posts':
                $results = $this->bulk_generate_social_posts($mention_ids);
                break;
                
            case 'delete':
                $results = $this->bulk_delete_mentions($mention_ids);
                break;
                
            default:
                wp_send_json_error('Invalid bulk action');
        }
        
        wp_send_json_success($results);
    }
    
    private function bulk_approve_mentions($mention_ids) {
        global $wpdb;
        $mentions_table = $wpdb->prefix . 'gt_mentions';
        
        $results = array('success' => 0, 'failed' => 0, 'messages' => array());
        
        foreach ($mention_ids as $mention_id) {
            $result = $wpdb->update(
                $mentions_table,
                array('status' => 'approved'),
                array('id' => $mention_id),
                array('%s'),
                array('%d')
            );
            
            if ($result !== false) {
                $results['success']++;
            } else {
                $results['failed']++;
            }
        }
        
        $results['messages'][] = sprintf(
            'Approved %d mentions, %d failed',
            $results['success'],
            $results['failed']
        );
        
        return $results;
    }
    
    private function bulk_generate_social_posts($mention_ids) {
        $results = array('success' => 0, 'failed' => 0, 'messages' => array());
        
        if (!class_exists('GT_Social_Post_Generator')) {
            $results['messages'][] = 'Social post generator not available';
            return $results;
        }
        
        $generator = new GT_Social_Post_Generator();
        
        foreach ($mention_ids as $mention_id) {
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
                
                $results['success']++;
            } else {
                $results['failed']++;
            }
        }
        
        $results['messages'][] = sprintf(
            'Generated %d social posts, %d failed',
            $results['success'],
            $results['failed']
        );
        
        return $results;
    }
    
    private function bulk_delete_mentions($mention_ids) {
        global $wpdb;
        $mentions_table = $wpdb->prefix . 'gt_mentions';
        
        $results = array('success' => 0, 'failed' => 0, 'messages' => array());
        
        foreach ($mention_ids as $mention_id) {
            $result = $wpdb->delete(
                $mentions_table,
                array('id' => $mention_id),
                array('%d')
            );
            
            if ($result !== false) {
                $results['success']++;
            } else {
                $results['failed']++;
            }
        }
        
        $results['messages'][] = sprintf(
            'Deleted %d mentions, %d failed',
            $results['success'],
            $results['failed']
        );
        
        return $results;
    }
    
    private function format_mention_for_dataview($mention) {
        $social_handles = !empty($mention->author_social_handles) 
            ? json_decode($mention->author_social_handles, true) 
            : array();
        
        return array(
            'id' => intval($mention->id),
            'edition' => intval($mention->edition_number),
            'mention_date' => $mention->mention_date,
            'article' => array(
                'title' => $mention->article_title,
                'url' => $mention->article_url,
                'domain' => $mention->article_domain
            ),
            'author' => array(
                'id' => intval($mention->author_id),
                'name' => $mention->author_name,
                'social_handles' => $social_handles
            ),
            'section' => $mention->section,
            'excerpt' => $mention->excerpt,
            'social_post_draft' => $mention->social_post_draft,
            'social_post_status' => $mention->social_post_status,
            'status' => $mention->status,
            'created_at' => $mention->created_at
        );
    }
    
    private function format_author_for_dataview($author) {
        $social_handles = !empty($author->social_handles) 
            ? json_decode($author->social_handles, true) 
            : array();
        
        return array(
            'id' => intval($author->id),
            'name' => $author->name,
            'slug' => $author->slug,
            'social_handles' => $social_handles,
            'bio' => $author->bio,
            'website' => $author->website,
            'handle_status' => $author->handle_status,
            'total_mentions' => intval($author->total_mentions),
            'first_mentioned' => $author->first_mentioned,
            'last_updated' => $author->last_updated
        );
    }
    
    public function get_mentions_dataview_config() {
        return array(
            'fields' => array(
                array(
                    'id' => 'edition',
                    'label' => 'Edition',
                    'type' => 'integer',
                    'enableSorting' => true,
                    'enableGlobalSearch' => false,
                    'width' => 80
                ),
                array(
                    'id' => 'mention_date',
                    'label' => 'Date',
                    'type' => 'datetime',
                    'enableSorting' => true,
                    'enableGlobalSearch' => false,
                    'width' => 120
                ),
                array(
                    'id' => 'article.title',
                    'label' => 'Article',
                    'enableSorting' => false,
                    'enableGlobalSearch' => true,
                    'width' => 300
                ),
                array(
                    'id' => 'author.name',
                    'label' => 'Author',
                    'enableSorting' => true,
                    'enableGlobalSearch' => true,
                    'width' => 150
                ),
                array(
                    'id' => 'author.social_handles',
                    'label' => 'Social',
                    'enableSorting' => false,
                    'enableGlobalSearch' => false,
                    'width' => 120
                ),
                array(
                    'id' => 'social_post_draft',
                    'label' => 'Social Draft',
                    'enableSorting' => false,
                    'enableGlobalSearch' => false,
                    'width' => 200
                ),
                array(
                    'id' => 'status',
                    'label' => 'Status',
                    'type' => 'enumeration',
                    'elements' => array(
                        array('value' => 'pending', 'label' => 'Pending'),
                        array('value' => 'needs_review', 'label' => 'Needs Review'),
                        array('value' => 'approved', 'label' => 'Approved')
                    ),
                    'enableSorting' => true,
                    'enableGlobalSearch' => false,
                    'width' => 100
                )
            ),
            'actions' => array(
                array(
                    'id' => 'edit',
                    'label' => 'Edit',
                    'isPrimary' => true,
                    'icon' => 'edit'
                ),
                array(
                    'id' => 'approve',
                    'label' => 'Approve',
                    'supportsBulk' => true,
                    'icon' => 'yes-alt'
                ),
                array(
                    'id' => 'generate_social_post',
                    'label' => 'Generate Social Post',
                    'supportsBulk' => true,
                    'icon' => 'megaphone'
                ),
                array(
                    'id' => 'view_article',
                    'label' => 'View Article',
                    'icon' => 'external'
                ),
                array(
                    'id' => 'delete',
                    'label' => 'Delete',
                    'isDestructive' => true,
                    'supportsBulk' => true,
                    'icon' => 'trash'
                )
            ),
            'defaultLayouts' => array('table', 'grid'),
            'defaultLayout' => 'table'
        );
    }
    
    public function get_authors_dataview_config() {
        return array(
            'fields' => array(
                array(
                    'id' => 'name',
                    'label' => 'Author',
                    'enableSorting' => true,
                    'enableGlobalSearch' => true,
                    'width' => 200
                ),
                array(
                    'id' => 'social_handles',
                    'label' => 'Social Handles',
                    'enableSorting' => false,
                    'enableGlobalSearch' => false,
                    'width' => 150
                ),
                array(
                    'id' => 'total_mentions',
                    'label' => 'Mentions',
                    'type' => 'integer',
                    'enableSorting' => true,
                    'enableGlobalSearch' => false,
                    'width' => 80
                ),
                array(
                    'id' => 'handle_status',
                    'label' => 'Handle Status',
                    'type' => 'enumeration',
                    'elements' => array(
                        array('value' => 'complete', 'label' => 'Complete'),
                        array('value' => 'partial', 'label' => 'Partial'),
                        array('value' => 'missing', 'label' => 'Missing'),
                        array('value' => 'verified', 'label' => 'Verified')
                    ),
                    'enableSorting' => true,
                    'enableGlobalSearch' => false,
                    'width' => 120
                ),
                array(
                    'id' => 'first_mentioned',
                    'label' => 'First Seen',
                    'type' => 'datetime',
                    'enableSorting' => true,
                    'enableGlobalSearch' => false,
                    'width' => 120
                )
            ),
            'actions' => array(
                array(
                    'id' => 'edit_social_handles',
                    'label' => 'Edit Social Handles',
                    'isPrimary' => true,
                    'icon' => 'admin-users'
                ),
                array(
                    'id' => 'view_mentions',
                    'label' => 'View Mentions',
                    'icon' => 'list-view'
                ),
                array(
                    'id' => 'merge_author',
                    'label' => 'Merge Duplicate',
                    'supportsBulk' => true,
                    'icon' => 'merge'
                )
            ),
            'defaultLayouts' => array('table', 'grid'),
            'defaultLayout' => 'table'
        );
    }
    
    public function ajax_get_settings() {
        if (!current_user_can('manage_options')) {
            wp_die('Insufficient permissions');
        }
        
        check_ajax_referer('gt_admin_nonce', 'nonce');
        
        $settings = array(
            'gt_openai_api_key' => get_option('gt_openai_api_key', ''),
            'gt_twitter_api_key' => get_option('gt_twitter_api_key', ''),
            'gt_twitter_api_secret' => get_option('gt_twitter_api_secret', ''),
            'gt_twitter_access_token' => get_option('gt_twitter_access_token', ''),
            'gt_twitter_access_token_secret' => get_option('gt_twitter_access_token_secret', ''),
            'gt_twitter_bearer_token' => get_option('gt_twitter_bearer_token', ''),
            'gt_auto_process_newsletters' => get_option('gt_auto_process_newsletters', true),
            'gt_auto_generate_social_posts' => get_option('gt_auto_generate_social_posts', true),
            'gt_default_social_delay' => get_option('gt_default_social_delay', 30)
        );
        
        wp_send_json_success($settings);
    }
    
    public function ajax_save_settings() {
        if (!current_user_can('manage_options')) {
            wp_die('Insufficient permissions');
        }
        
        check_ajax_referer('gt_admin_nonce', 'nonce');
        
        // Log incoming data for debugging
        error_log('GT Settings Save - POST data: ' . print_r($_POST, true));
        
        $settings = json_decode(stripslashes($_POST['settings']), true);
        
        // Log decoded settings
        error_log('GT Settings Save - Decoded settings: ' . print_r($settings, true));
        
        if (!$settings) {
            error_log('GT Settings Save - Invalid settings data, JSON error: ' . json_last_error_msg());
            wp_send_json_error('Invalid settings data: ' . json_last_error_msg());
        }
        
        $allowed_settings = array(
            'gt_openai_api_key',
            'gt_twitter_api_key', 
            'gt_twitter_api_secret',
            'gt_twitter_access_token',
            'gt_twitter_access_token_secret',
            'gt_twitter_bearer_token',
            'gt_auto_process_newsletters',
            'gt_auto_generate_social_posts',
            'gt_default_social_delay'
        );
        
        $updated_count = 0;
        foreach ($settings as $key => $value) {
            if (in_array($key, $allowed_settings)) {
                $sanitized_value = is_bool($value) ? $value : sanitize_text_field($value);
                $result = update_option($key, $sanitized_value);
                
                if ($result) {
                    $updated_count++;
                    error_log("GT Settings Save - Updated $key successfully");
                } else {
                    error_log("GT Settings Save - Failed to update $key (value might be same as existing)");
                }
            } else {
                error_log("GT Settings Save - Skipped disallowed setting: $key");
            }
        }
        
        error_log("GT Settings Save - Updated $updated_count settings");
        wp_send_json_success(array('message' => "Settings saved successfully ($updated_count updated)"));
    }
    
    public function ajax_test_twitter_connection() {
        if (!current_user_can('manage_options')) {
            wp_die('Insufficient permissions');
        }
        
        check_ajax_referer('gt_admin_nonce', 'nonce');
        
        if (!class_exists('GT_Twitter_API')) {
            wp_send_json_error('Twitter API class not available');
        }
        
        $api = new GT_Twitter_API();
        $result = $api->test_connection();
        
        if (is_wp_error($result)) {
            wp_send_json_error($result->get_error_message());
        }
        
        wp_send_json_success($result);
    }
    
    public function ajax_import_historical() {
        if (!current_user_can('manage_options')) {
            wp_die('Insufficient permissions');
        }
        
        check_ajax_referer('gt_admin_nonce', 'nonce');
        
        $settings = json_decode(stripslashes($_POST['settings']), true);
        
        if (!$settings) {
            wp_send_json_error('Invalid import settings');
        }
        
        if (!class_exists('GT_Content_Parser')) {
            wp_send_json_error('Content parser not available');
        }
        
        $parser = new GT_Content_Parser();
        
        $import_args = array(
            'date_start' => sanitize_text_field($settings['dateStart']),
            'date_end' => sanitize_text_field($settings['dateEnd']),
            'batch_size' => intval($settings['batchSize'])
        );
        
        if (!empty($settings['specificPostIds'])) {
            $post_ids = array_map('intval', explode(',', $settings['specificPostIds']));
            $import_args['post_ids'] = array_filter($post_ids);
        }
        
        $results = $parser->process_historical_newsletters($import_args);
        
        wp_send_json_success($results);
    }
}