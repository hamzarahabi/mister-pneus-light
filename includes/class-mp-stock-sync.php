<?php
defined('ABSPATH') || exit;

class MP_Stock_Sync {

    public static function init() {
        add_action('mp_light_stock_sync', [__CLASS__, 'sync']);
    }

    /**
     * Lightweight sync — only update stock quantities and prices for existing WC products.
     *
     * @return array|WP_Error  { updated: int, total: int }
     */
    public static function sync() {
        $brands  = get_option('mp_light_brands', '');
        $page    = 1;
        $limit   = 100;
        $updated = 0;
        $total   = 0;

        do {
            $query = ['page' => $page, 'limit' => $limit];
            if ( ! empty($brands) ) {
                $brand_list = array_map('trim', explode(',', strtoupper($brands)));
                // For stock sync, iterate one brand at a time
                $all_products = [];
                $max_pages    = 1;
                foreach ( $brand_list as $brand_code ) {
                    $q = ['page' => $page, 'limit' => $limit, 'brand' => $brand_code];
                    $result = MP_API_Client::get('/api/products', $q);
                    if ( is_wp_error($result) ) {
                        return $result;
                    }
                    $all_products = array_merge($all_products, $result['products'] ?? []);
                    $tp = $result['pagination']['totalPages'] ?? 1;
                    if ( $tp > $max_pages ) {
                        $max_pages = $tp;
                    }
                }
                $products    = $all_products;
                $total_pages = $max_pages;
            } else {
                $result = MP_API_Client::get('/api/products', $query);
                if ( is_wp_error($result) ) {
                    return $result;
                }
                $products    = $result['products'] ?? [];
                $total_pages = $result['pagination']['totalPages'] ?? 1;
            }

            foreach ( $products as $product_data ) {
                $sku = $product_data['articleSystemNumber'] ?? '';
                if ( empty($sku) ) {
                    continue;
                }

                $product_id = wc_get_product_id_by_sku($sku);
                if ( ! $product_id ) {
                    continue;
                }

                $product = wc_get_product($product_id);
                if ( ! $product ) {
                    continue;
                }

                $stock_qty   = (int) ($product_data['stockQuantity'] ?? 0);

                $product->set_stock_quantity($stock_qty);
                $product->set_stock_status($stock_qty > 0 ? 'instock' : 'outofstock');

                // Only update prices if no per-product override
                $has_override = get_post_meta($product_id, '_mp_price_override', true) === 'yes';
                if ( ! $has_override ) {
                    $brand_code  = $product_data['brandCode'] ?? '';
                    $markup      = MP_Settings::get_markup_for_brand($brand_code);
                    $net_price   = (float) ($product_data['netPrice'] ?? 0);
                    $gross_price = (float) ($product_data['grossPrice'] ?? 0);
                    $sale_price  = round($net_price * (1 + $markup / 100), 2);

                    $product->set_regular_price((string) $gross_price);
                    $product->set_sale_price((string) $sale_price);
                }

                $product->save();

                $updated++;
                $total++;
            }

            $page++;
        } while ( $page <= $total_pages );

        return compact('updated', 'total');
    }
}
