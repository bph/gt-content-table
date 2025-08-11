<?php

if (!defined('ABSPATH')) {
    exit;
}

class GT_Database {
    
    private $version = '1.0.0';
    
    public function create_tables() {
        global $wpdb;
        
        $charset_collate = $wpdb->get_charset_collate();
        
        $this->create_authors_table($charset_collate);
        $this->create_articles_table($charset_collate);
        $this->create_mentions_table($charset_collate);
        
        update_option('gt_mention_tracker_db_version', $this->version);
    }
    
    private function create_authors_table($charset_collate) {
        global $wpdb;
        
        $table_name = $wpdb->prefix . 'gt_authors';
        
        $sql = "CREATE TABLE $table_name (
            id mediumint(9) NOT NULL AUTO_INCREMENT,
            name varchar(255) NOT NULL,
            slug varchar(255) NOT NULL,
            social_handles longtext,
            bio text,
            website varchar(255),
            avatar_url varchar(255),
            handle_status enum('complete', 'partial', 'missing', 'verified') DEFAULT 'missing',
            first_mentioned datetime DEFAULT CURRENT_TIMESTAMP,
            total_mentions int(11) DEFAULT 0,
            last_updated datetime DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
            created_at datetime DEFAULT CURRENT_TIMESTAMP,
            PRIMARY KEY (id),
            UNIQUE KEY slug (slug),
            KEY name (name),
            KEY handle_status (handle_status),
            KEY total_mentions (total_mentions)
        ) $charset_collate;";
        
        require_once(ABSPATH . 'wp-admin/includes/upgrade.php');
        dbDelta($sql);
    }
    
    private function create_articles_table($charset_collate) {
        global $wpdb;
        
        $table_name = $wpdb->prefix . 'gt_articles';
        
        $sql = "CREATE TABLE $table_name (
            id mediumint(9) NOT NULL AUTO_INCREMENT,
            title varchar(500) NOT NULL,
            url varchar(500) NOT NULL,
            canonical_url varchar(500),
            domain varchar(255),
            publication_date datetime,
            meta_description text,
            featured_image varchar(500),
            word_count int(11),
            created_at datetime DEFAULT CURRENT_TIMESTAMP,
            updated_at datetime DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
            PRIMARY KEY (id),
            UNIQUE KEY url (url),
            KEY canonical_url (canonical_url),
            KEY domain (domain),
            KEY publication_date (publication_date)
        ) $charset_collate;";
        
        require_once(ABSPATH . 'wp-admin/includes/upgrade.php');
        dbDelta($sql);
    }
    
    private function create_mentions_table($charset_collate) {
        global $wpdb;
        
        $table_name = $wpdb->prefix . 'gt_mentions';
        
        $sql = "CREATE TABLE $table_name (
            id mediumint(9) NOT NULL AUTO_INCREMENT,
            newsletter_post_id bigint(20) unsigned NOT NULL,
            edition_number int(11),
            author_id mediumint(9),
            article_id mediumint(9),
            section varchar(255),
            excerpt text,
            mention_date datetime DEFAULT CURRENT_TIMESTAMP,
            social_post_draft text,
            social_post_status enum('draft', 'approved', 'scheduled', 'posted', 'failed') DEFAULT 'draft',
            twitter_post_id varchar(50),
            scheduled_at datetime,
            posted_at datetime,
            engagement_stats longtext,
            status enum('pending', 'processed', 'needs_review', 'approved') DEFAULT 'pending',
            created_at datetime DEFAULT CURRENT_TIMESTAMP,
            updated_at datetime DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
            PRIMARY KEY (id),
            KEY newsletter_post_id (newsletter_post_id),
            KEY edition_number (edition_number),
            KEY author_id (author_id),
            KEY article_id (article_id),
            KEY mention_date (mention_date),
            KEY social_post_status (social_post_status),
            KEY status (status),
            FOREIGN KEY (author_id) REFERENCES {$wpdb->prefix}gt_authors(id) ON DELETE SET NULL,
            FOREIGN KEY (article_id) REFERENCES {$wpdb->prefix}gt_articles(id) ON DELETE SET NULL
        ) $charset_collate;";
        
        require_once(ABSPATH . 'wp-admin/includes/upgrade.php');
        dbDelta($sql);
    }
    
    public function get_mentions($args = array()) {
        global $wpdb;
        
        $defaults = array(
            'limit' => 20,
            'offset' => 0,
            'orderby' => 'mention_date',
            'order' => 'DESC',
            'status' => '',
            'edition' => '',
            'author_id' => '',
            'search' => ''
        );
        
        $args = wp_parse_args($args, $defaults);
        
        $mentions_table = $wpdb->prefix . 'gt_mentions';
        $authors_table = $wpdb->prefix . 'gt_authors';
        $articles_table = $wpdb->prefix . 'gt_articles';
        
        $sql = "SELECT 
            m.*,
            a.name as author_name,
            a.social_handles as author_social_handles,
            ar.title as article_title,
            ar.url as article_url,
            ar.domain as article_domain
        FROM $mentions_table m
        LEFT JOIN $authors_table a ON m.author_id = a.id
        LEFT JOIN $articles_table ar ON m.article_id = ar.id
        WHERE 1=1";
        
        $where_params = array();
        
        if (!empty($args['status'])) {
            $sql .= " AND m.status = %s";
            $where_params[] = $args['status'];
        }
        
        if (!empty($args['edition'])) {
            $sql .= " AND m.edition_number = %d";
            $where_params[] = $args['edition'];
        }
        
        if (!empty($args['author_id'])) {
            $sql .= " AND m.author_id = %d";
            $where_params[] = $args['author_id'];
        }
        
        if (!empty($args['search'])) {
            $sql .= " AND (ar.title LIKE %s OR a.name LIKE %s)";
            $search_term = '%' . $wpdb->esc_like($args['search']) . '%';
            $where_params[] = $search_term;
            $where_params[] = $search_term;
        }
        
        $sql .= " ORDER BY m.{$args['orderby']} {$args['order']}";
        $sql .= " LIMIT %d OFFSET %d";
        $where_params[] = $args['limit'];
        $where_params[] = $args['offset'];
        
        if (!empty($where_params)) {
            $sql = $wpdb->prepare($sql, $where_params);
        }
        
        return $wpdb->get_results($sql);
    }
    
    public function get_mention_count($args = array()) {
        global $wpdb;
        
        $mentions_table = $wpdb->prefix . 'gt_mentions';
        $authors_table = $wpdb->prefix . 'gt_authors';
        $articles_table = $wpdb->prefix . 'gt_articles';
        
        $sql = "SELECT COUNT(*) 
        FROM $mentions_table m
        LEFT JOIN $authors_table a ON m.author_id = a.id
        LEFT JOIN $articles_table ar ON m.article_id = ar.id
        WHERE 1=1";
        
        $where_params = array();
        
        if (!empty($args['status'])) {
            $sql .= " AND m.status = %s";
            $where_params[] = $args['status'];
        }
        
        if (!empty($args['search'])) {
            $sql .= " AND (ar.title LIKE %s OR a.name LIKE %s)";
            $search_term = '%' . $wpdb->esc_like($args['search']) . '%';
            $where_params[] = $search_term;
            $where_params[] = $search_term;
        }
        
        if (!empty($where_params)) {
            $sql = $wpdb->prepare($sql, $where_params);
        }
        
        return (int) $wpdb->get_var($sql);
    }
    
    public function insert_author($data) {
        global $wpdb;
        
        $table_name = $wpdb->prefix . 'gt_authors';
        
        $defaults = array(
            'name' => '',
            'slug' => '',
            'social_handles' => wp_json_encode(array()),
            'bio' => '',
            'website' => '',
            'avatar_url' => '',
            'handle_status' => 'missing'
        );
        
        $data = wp_parse_args($data, $defaults);
        
        if (empty($data['slug'])) {
            $data['slug'] = sanitize_title($data['name']);
        }
        
        return $wpdb->insert($table_name, $data);
    }
    
    public function insert_article($data) {
        global $wpdb;
        
        $table_name = $wpdb->prefix . 'gt_articles';
        
        $defaults = array(
            'title' => '',
            'url' => '',
            'canonical_url' => '',
            'domain' => '',
            'publication_date' => null,
            'meta_description' => '',
            'featured_image' => '',
            'word_count' => 0
        );
        
        $data = wp_parse_args($data, $defaults);
        
        if (empty($data['domain']) && !empty($data['url'])) {
            $parsed_url = parse_url($data['url']);
            $data['domain'] = $parsed_url['host'] ?? '';
        }
        
        return $wpdb->insert($table_name, $data);
    }
    
    public function insert_mention($data) {
        global $wpdb;
        
        $table_name = $wpdb->prefix . 'gt_mentions';
        
        $defaults = array(
            'newsletter_post_id' => 0,
            'edition_number' => 0,
            'author_id' => null,
            'article_id' => null,
            'section' => '',
            'excerpt' => '',
            'social_post_draft' => '',
            'social_post_status' => 'draft',
            'status' => 'pending'
        );
        
        $data = wp_parse_args($data, $defaults);
        
        return $wpdb->insert($table_name, $data);
    }
}