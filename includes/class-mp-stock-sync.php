<?php
defined('ABSPATH') || exit;

/**
 * Stock sync — delegates entirely to the middleware.
 * The middleware owns all stock update logic and pushes to WooCommerce directly.
 */
class MP_Stock_Sync {

    public static function init() {
        // No WP-Cron action needed — middleware handles scheduling
    }

    /**
     * Trigger stock push to WooCommerce via the middleware.
     *
     * @return array|WP_Error
     */
    public static function sync() {
        return MP_API_Client::post('/api/woocommerce/push-stock');
    }
}
