<?php
/**
 * Plugin Name: GT Mention Tracker
 * Plugin URI: https://github.com/your-username/gt-mention-tracker
 * Description: Track and manage article mentions from Gutenberg Times newsletters with automated social media posting.
 * Version: 1.0.0
 * Author: Birgit Pauli-Haack
 * Author URI: https://icodeforapurpose.com 
 * License: GPL v2 or later
 * Text Domain: gt-mention-tracker
 * Requires at least: 6.0
 * Requires PHP: 8.0
 */

if (!defined('ABSPATH')) {
    exit;
}

define('GT_MENTION_TRACKER_VERSION', '1.0.0');
define('GT_MENTION_TRACKER_PLUGIN_DIR', plugin_dir_path(__FILE__));
define('GT_MENTION_TRACKER_PLUGIN_URL', plugin_dir_url(__FILE__));

class GT_Mention_Tracker {
    
    public function __construct() {
        add_action('plugins_loaded', array($this, 'init'));
        register_activation_hook(__FILE__, array($this, 'activate'));
        register_deactivation_hook(__FILE__, array($this, 'deactivate'));
    }
    
    public function init() {
        $this->load_dependencies();
        $this->init_hooks();
    }
    
    private function load_dependencies() {
        require_once GT_MENTION_TRACKER_PLUGIN_DIR . 'includes/class-database.php';
        require_once GT_MENTION_TRACKER_PLUGIN_DIR . 'includes/class-content-parser.php';
        require_once GT_MENTION_TRACKER_PLUGIN_DIR . 'includes/class-admin-interface.php';
        require_once GT_MENTION_TRACKER_PLUGIN_DIR . 'includes/class-twitter-api.php';
        require_once GT_MENTION_TRACKER_PLUGIN_DIR . 'includes/class-social-post-generator.php';
    }
    
    private function init_hooks() {
        add_action('admin_menu', array($this, 'add_admin_menu'));
        add_action('admin_enqueue_scripts', array($this, 'enqueue_admin_scripts'));
        add_action('publish_post', array($this, 'process_newsletter_mentions'), 10, 2);
    }
    
    public function add_admin_menu() {
        add_menu_page(
            'GT Mentions',
            'GT Mentions',
            'manage_options',
            'gt-mentions',
            array($this, 'admin_page'),
            'dashicons-megaphone',
            30
        );
        
        add_submenu_page(
            'gt-mentions',
            'All Mentions',
            'All Mentions',
            'manage_options',
            'gt-mentions',
            array($this, 'mentions_page')
        );
        
        add_submenu_page(
            'gt-mentions',
            'Authors',
            'Authors',
            'manage_options',
            'gt-authors',
            array($this, 'authors_page')
        );
        
        add_submenu_page(
            'gt-mentions',
            'Import History',
            'Import History',
            'manage_options',
            'gt-import',
            array($this, 'import_page')
        );
        
        add_submenu_page(
            'gt-mentions',
            'Settings',
            'Settings',
            'manage_options',
            'gt-settings',
            array($this, 'settings_page')
        );
    }
    
    public function enqueue_admin_scripts($hook) {
        if (strpos($hook, 'gt-') === false) {
            return;
        }
        
        // Check if we have built assets, otherwise fallback to development
        $asset_file = GT_MENTION_TRACKER_PLUGIN_DIR . 'build/index.asset.php';
        $asset_data = file_exists($asset_file) ? include $asset_file : array(
            'dependencies' => array('wp-element', 'wp-components', 'wp-api-fetch', 'wp-dataviews', 'wp-i18n'),
            'version' => GT_MENTION_TRACKER_VERSION
        );
        
        // Use built assets if they exist, otherwise fallback to development
        $js_file = file_exists(GT_MENTION_TRACKER_PLUGIN_DIR . 'build/index.js') 
            ? GT_MENTION_TRACKER_PLUGIN_URL . 'build/index.js'
            : GT_MENTION_TRACKER_PLUGIN_URL . 'assets/js/admin.js';
            
        $css_file = file_exists(GT_MENTION_TRACKER_PLUGIN_DIR . 'build/style-index.css')
            ? GT_MENTION_TRACKER_PLUGIN_URL . 'build/style-index.css'
            : GT_MENTION_TRACKER_PLUGIN_URL . 'assets/css/admin.css';
        
        wp_enqueue_script(
            'gt-mention-tracker-admin',
            $js_file,
            $asset_data['dependencies'],
            $asset_data['version'],
            true
        );
        
        wp_enqueue_style(
            'gt-mention-tracker-admin',
            $css_file,
            array('wp-components'),
            $asset_data['version']
        );
        
        wp_localize_script('gt-mention-tracker-admin', 'gtAdminData', array(
            'ajaxUrl' => admin_url('admin-ajax.php'),
            'nonce' => wp_create_nonce('gt_admin_nonce'),
            'pluginUrl' => GT_MENTION_TRACKER_PLUGIN_URL
        ));
        
        // Make strings available for translation in JavaScript
        wp_set_script_translations('gt-mention-tracker-admin', 'gt-mention-tracker');
    }
    
    public function process_newsletter_mentions($post_id, $post) {
        if (!$this->is_gutenberg_times_newsletter($post)) {
            return;
        }
        
        $parser = new GT_Content_Parser();
        $parser->process_newsletter($post_id, $post);
    }
    
    private function is_gutenberg_times_newsletter($post) {
        return strpos($post->post_title, 'Edition') !== false ||
               strpos($post->post_title, 'Weekend Edition') !== false;
    }
    
    public function mentions_page() {
        $admin_interface = new GT_Admin_Interface();
        $admin_interface->render_mentions_page();
    }
    
    public function authors_page() {
        $admin_interface = new GT_Admin_Interface();
        $admin_interface->render_authors_page();
    }
    
    public function import_page() {
        echo '<div id="gt-import-app"></div>';
    }
    
    public function settings_page() {
        echo '<div id="gt-settings-app"></div>';
    }
    
    public function admin_page() {
        $this->mentions_page();
    }
    
    public function activate() {
        // Load dependencies first
        $this->load_dependencies();
        
        if (class_exists('GT_Database')) {
            $database = new GT_Database();
            $database->create_tables();
        }
        
        flush_rewrite_rules();
    }
    
    public function deactivate() {
        flush_rewrite_rules();
    }
}

new GT_Mention_Tracker();