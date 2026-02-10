<?php
/**
 * Plugin Name: MisterPneus Light
 * Description: Connects WooCommerce to the Inter-Sprint middleware — thin admin UI for controlling the middleware.
 * Version: 2.0.0
 * Author: MisterPneus
 * Requires at least: 5.8
 * Requires PHP: 7.4
 * Text Domain: mister-pneus-light
 * WC requires at least: 5.0
 */

defined('ABSPATH') || exit;

define('MP_LIGHT_VERSION', '2.0.0');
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
    // No WP-Cron schedules — middleware handles all scheduling
}
register_activation_hook(__FILE__, 'mp_light_activate');

/**
 * Clean up legacy cron events on deactivation.
 */
function mp_light_deactivate() {
    wp_clear_scheduled_hook('mp_light_daily_product_sync');
    wp_clear_scheduled_hook('mp_light_stock_sync');
}
register_deactivation_hook(__FILE__, 'mp_light_deactivate');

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
