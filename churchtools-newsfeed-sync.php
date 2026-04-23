<?php
/**
 * Plugin Name: ChurchTools Newsfeed Sync
 * Plugin URI: https://github.com/narnitz/wp-churchtools-newsfeed-posts
 * Description: Synchronisiert WordPress-Posts aus einer konfigurierbaren Kategorie automatisch in den ChurchTools-Newsfeed einer konfigurierbaren Gruppe.
 * Version: 0.1.0
 * Author: Niklas Arnitz
 * Requires at least: 6.2
 * Requires PHP: 8.1
 * Text Domain: churchtools-newsfeed-sync
 */

if (! defined('ABSPATH')) {
    exit;
}

define('CTNFS_PLUGIN_FILE', __FILE__);
define('CTNFS_PLUGIN_DIR', plugin_dir_path(__FILE__));
define('CTNFS_PLUGIN_URL', plugin_dir_url(__FILE__));
define('CTNFS_OPTION_KEY', 'ctnfs_settings');

require_once CTNFS_PLUGIN_DIR . 'includes/class-ctnfs-markdown-converter.php';
require_once CTNFS_PLUGIN_DIR . 'includes/class-ctnfs-churchtools-client.php';
require_once CTNFS_PLUGIN_DIR . 'includes/class-ctnfs-sync-service.php';
require_once CTNFS_PLUGIN_DIR . 'includes/class-ctnfs-plugin.php';

CTNFS_Plugin::bootstrap();
