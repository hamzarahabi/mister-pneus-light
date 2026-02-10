<?php
defined('ABSPATH') || exit;

/**
 * Product sync — delegates entirely to the middleware.
 * The middleware owns all product creation/update logic and pushes to WooCommerce directly.
 */
class MP_Product_Sync {

    public static function init() {
        // No WP-Cron action needed — middleware handles scheduling
    }

    /**
     * Trigger product push to WooCommerce via the middleware.
     *
     * @return array|WP_Error
     */
    public static function sync() {
        return MP_API_Client::post('/api/woocommerce/push-products');
    }
}
