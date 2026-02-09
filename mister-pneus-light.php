<?php
/**
 * Plugin Name: MisterPneus Light
 * Description: Connects WooCommerce to the Inter-Sprint middleware for tyre product sync, stock updates, and order forwarding.
 * Version: 1.0.0
 * Author: MisterPneus
 * Requires at least: 5.8
 * Requires PHP: 7.4
 * Text Domain: mister-pneus-light
 * WC requires at least: 5.0
 */

defined('ABSPATH') || exit;

define('MP_LIGHT_VERSION', '1.0.0');
define('MP_LIGHT_PLUGIN_DIR', plugin_dir_path(__FILE__));
define('MP_LIGHT_PLUGIN_URL', plugin_dir_url(__FILE__));

require_once MP_LIGHT_PLUGIN_DIR . 'includes/class-mp-api-client.php';
require_once MP_LIGHT_PLUGIN_DIR . 'includes/class-mp-settings.php';
require_once MP_LIGHT_PLUGIN_DIR . 'includes/class-mp-product-sync.php';
require_once MP_LIGHT_PLUGIN_DIR . 'includes/class-mp-stock-sync.php';
require_once MP_LIGHT_PLUGIN_DIR . 'includes/class-mp-order-handler.php';

/**
 * Check WooCommerce dependency on activation.
 */
function mp_light_activate() {
    if ( ! class_exists('WooCommerce') ) {
        deactivate_plugins(plugin_basename(__FILE__));
        wp_die('MisterPneus Light requires WooCommerce to be installed and active.');
    }

    // Schedule cron events
    if ( ! wp_next_scheduled('mp_light_daily_product_sync') ) {
        wp_schedule_event(time(), 'daily', 'mp_light_daily_product_sync');
    }
    if ( ! wp_next_scheduled('mp_light_stock_sync') ) {
        wp_schedule_event(time(), 'mp_fifteen_minutes', 'mp_light_stock_sync');
    }
}
register_activation_hook(__FILE__, 'mp_light_activate');

/**
 * Clean up cron events on deactivation.
 */
function mp_light_deactivate() {
    wp_clear_scheduled_hook('mp_light_daily_product_sync');
    wp_clear_scheduled_hook('mp_light_stock_sync');
}
register_deactivation_hook(__FILE__, 'mp_light_deactivate');

/**
 * Add custom cron interval for 15 minutes.
 */
add_filter('cron_schedules', function ($schedules) {
    $schedules['mp_fifteen_minutes'] = [
        'interval' => 900,
        'display'  => __('Every 15 Minutes', 'mister-pneus-light'),
    ];
    return $schedules;
});

/**
 * Initialize plugin components after plugins are loaded.
 */
add_action('plugins_loaded', function () {
    if ( ! class_exists('WooCommerce') ) {
        return;
    }

    MP_Settings::init();
    MP_Product_Sync::init();
    MP_Stock_Sync::init();
    MP_Order_Handler::init();
});
