<?php
defined('ABSPATH') || exit;

class MP_Order_Handler {

    public static function init() {
        add_action('woocommerce_order_status_processing', [__CLASS__, 'send_order'], 10, 1);
    }

    /**
     * Send order data to the middleware when an order moves to "processing" (paid).
     *
     * @param int $order_id WooCommerce order ID.
     */
    public static function send_order( $order_id ) {
        $order = wc_get_order($order_id);
        if ( ! $order ) {
            return;
        }

        // Don't send the same order twice
        if ( $order->get_meta('_mp_middleware_order_id') ) {
            return;
        }

        $line_items = [];
        foreach ( $order->get_items() as $item ) {
            /** @var WC_Order_Item_Product $item */
            $product = $item->get_product();
            if ( ! $product ) {
                continue;
            }
            $sku = $product->get_sku();
            if ( empty($sku) ) {
                continue;
            }

            $line_items[] = [
                'sku'      => $sku,
                'quantity' => $item->get_quantity(),
                'price'    => (string) $item->get_total(),
                'meta_data' => [
                    [
                        'key'   => 'article_system_number',
                        'value' => $sku,
                    ],
                ],
            ];
        }

        if ( empty($line_items) ) {
            return;
        }

        $shipping = [
            'first_name' => $order->get_shipping_first_name(),
            'last_name'  => $order->get_shipping_last_name(),
            'address_1'  => $order->get_shipping_address_1(),
            'address_2'  => $order->get_shipping_address_2(),
            'city'       => $order->get_shipping_city(),
            'postcode'   => $order->get_shipping_postcode(),
            'country'    => $order->get_shipping_country() ?: 'FR',
        ];

        $payload = [
            'id'         => $order_id,
            'order_id'   => $order_id,
            'line_items' => $line_items,
            'shipping'   => $shipping,
        ];

        $result = MP_API_Client::post('/api/webhooks/woocommerce/order', $payload);

        if ( is_wp_error($result) ) {
            $order->add_order_note(
                sprintf('MisterPneus middleware error: %s', $result->get_error_message())
            );
            return;
        }

        $middleware_order_id = $result['order_id'] ?? '';
        if ( $middleware_order_id ) {
            $order->update_meta_data('_mp_middleware_order_id', $middleware_order_id);
            $order->save();
        }

        $order->add_order_note(
            sprintf('Order sent to MisterPneus middleware (ID: %s).', $middleware_order_id)
        );
    }
}
