<?php
defined('ABSPATH') || exit;

class MP_Product_Sync {

    public static function init() {
        add_action('mp_light_daily_product_sync', [__CLASS__, 'sync']);
    }

    /**
     * Pull all products from the middleware and create/update WooCommerce products.
     *
     * @return array|WP_Error  { created: int, updated: int, total: int }
     */
    public static function sync() {
        $markup   = (float) get_option('mp_light_markup', 30);
        $brands   = get_option('mp_light_brands', '');
        $page     = 1;
        $limit    = 100;
        $created  = 0;
        $updated  = 0;
        $total    = 0;

        do {
            $query = ['page' => $page, 'limit' => $limit];
            if ( ! empty($brands) ) {
                // API supports one brand at a time; we'll handle multiple brands
                // by making separate requests per brand.
            }

            $result = self::fetch_page($query, $brands, $page, $limit);
            if ( is_wp_error($result) ) {
                return $result;
            }

            foreach ( $result['products'] as $product_data ) {
                $counts = self::upsert_product($product_data, $markup);
                if ( $counts === 'created' ) {
                    $created++;
                } elseif ( $counts === 'updated' ) {
                    $updated++;
                }
                $total++;
            }

            $total_pages = $result['pagination']['totalPages'] ?? 1;
            $page++;
        } while ( $page <= $total_pages );

        return compact('created', 'updated', 'total');
    }

    /**
     * Fetch a page of products, handling brand filtering.
     */
    private static function fetch_page( $query, $brands, $page, $limit ) {
        if ( ! empty($brands) ) {
            $brand_list = array_map('trim', explode(',', strtoupper($brands)));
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

            return [
                'products'   => $all_products,
                'pagination' => ['totalPages' => $max_pages],
            ];
        }

        return MP_API_Client::get('/api/products', $query);
    }

    /**
     * Create or update a single WooCommerce product from middleware data.
     *
     * @param array $data   Product data from middleware API.
     * @param float $markup Markup percentage.
     * @return string 'created'|'updated'|'skipped'
     */
    private static function upsert_product( $data, $markup ) {
        $sku = $data['articleSystemNumber'] ?? '';
        if ( empty($sku) ) {
            return 'skipped';
        }

        $existing_id = wc_get_product_id_by_sku($sku);

        $net_price   = (float) ($data['netPrice'] ?? 0);
        $gross_price = (float) ($data['grossPrice'] ?? 0);
        $sale_price  = round($net_price * (1 + $markup / 100), 2);

        $args = [
            'name'           => $data['description'] ?? $sku,
            'regular_price'  => (string) $gross_price,
            'sale_price'     => (string) $sale_price,
            'sku'            => $sku,
            'manage_stock'   => true,
            'stock_quantity' => (int) ($data['stockQuantity'] ?? 0),
            'stock_status'   => ( (int) ($data['stockQuantity'] ?? 0) > 0 ) ? 'instock' : 'outofstock',
        ];

        if ( $existing_id ) {
            $product = wc_get_product($existing_id);
            if ( ! $product ) {
                return 'skipped';
            }
        } else {
            $product = new WC_Product_Simple();
        }

        $product->set_name($args['name']);
        $product->set_regular_price($args['regular_price']);
        $product->set_sale_price($args['sale_price']);
        $product->set_sku($args['sku']);
        $product->set_manage_stock($args['manage_stock']);
        $product->set_stock_quantity($args['stock_quantity']);
        $product->set_stock_status($args['stock_status']);
        $product->set_catalog_visibility('visible');
        $product->set_status('publish');

        $product_id = $product->save();

        // Store middleware product ID
        update_post_meta($product_id, '_mp_middleware_id', $data['id'] ?? '');
        update_post_meta($product_id, '_mp_ean', $data['ean'] ?? '');

        // Set product attributes
        self::set_attributes($product, $data);

        // Set image if available
        if ( ! empty($data['pictureUrl']) && ! $existing_id ) {
            // Only set image on creation to avoid re-downloading
            // pictureUrl is often just the article number, skip if not a full URL
            if ( filter_var($data['pictureUrl'], FILTER_VALIDATE_URL) ) {
                self::set_product_image($product_id, $data['pictureUrl']);
            }
        }

        return $existing_id ? 'updated' : 'created';
    }

    /**
     * Set WooCommerce product attributes from middleware data.
     */
    private static function set_attributes( $product, $data ) {
        $attr_map = [
            'brand'       => $data['brandName'] ?? '',
            'width'       => $data['width'] ?? '',
            'height'      => $data['height'] ?? '',
            'diameter'    => $data['diameter'] ?? '',
            'speed_index' => $data['speedIndex'] ?? '',
            'load_index'  => $data['loadIndex'] ?? '',
            'season'      => $data['season'] ?? '',
            'profile'     => $data['profile'] ?? '',
        ];

        $attributes = [];
        foreach ( $attr_map as $name => $value ) {
            if ( empty($value) ) {
                continue;
            }
            $attr = new WC_Product_Attribute();
            $attr->set_name(ucfirst(str_replace('_', ' ', $name)));
            $attr->set_options([$value]);
            $attr->set_visible(true);
            $attr->set_variation(false);
            $attributes[] = $attr;
        }

        $product->set_attributes($attributes);
        $product->save();
    }

    /**
     * Download and attach a product image.
     */
    private static function set_product_image( $product_id, $url ) {
        if ( ! function_exists('media_sideload_image') ) {
            require_once ABSPATH . 'wp-admin/includes/media.php';
            require_once ABSPATH . 'wp-admin/includes/file.php';
            require_once ABSPATH . 'wp-admin/includes/image.php';
        }

        $attachment_id = media_sideload_image($url, $product_id, '', 'id');
        if ( ! is_wp_error($attachment_id) ) {
            set_post_thumbnail($product_id, $attachment_id);
        }
    }
}
