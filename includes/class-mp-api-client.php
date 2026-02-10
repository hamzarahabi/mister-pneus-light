<?php
defined('ABSPATH') || exit;

class MP_API_Client {

    /**
     * Make a GET request to the middleware API.
     *
     * @param string $endpoint  e.g. '/api/products'
     * @param array  $query     Query parameters.
     * @return array|WP_Error   Decoded JSON body or WP_Error.
     */
    public static function get( $endpoint, $query = [] ) {
        $url = self::build_url($endpoint, $query);
        if ( is_wp_error($url) ) {
            return $url;
        }

        $response = wp_remote_get($url, [
            'headers' => self::headers(),
            'timeout' => 90,
        ]);

        return self::handle_response($response);
    }

    /**
     * Make a POST request to the middleware API.
     *
     * @param string $endpoint  e.g. '/api/webhooks/woocommerce/order'
     * @param array  $body      Request body (will be JSON-encoded).
     * @return array|WP_Error   Decoded JSON body or WP_Error.
     */
    public static function post( $endpoint, $body = [] ) {
        $url = self::build_url($endpoint);
        if ( is_wp_error($url) ) {
            return $url;
        }

        $response = wp_remote_post($url, [
            'headers' => array_merge(self::headers(), [
                'Content-Type' => 'application/json',
            ]),
            'body'    => wp_json_encode($body),
            'timeout' => 90,
        ]);

        return self::handle_response($response);
    }

    /**
     * Make a PUT request to the middleware API.
     *
     * @param string $endpoint  e.g. '/api/settings'
     * @param array  $body      Request body (will be JSON-encoded).
     * @return array|WP_Error   Decoded JSON body or WP_Error.
     */
    public static function put( $endpoint, $body = [] ) {
        $url = self::build_url($endpoint);
        if ( is_wp_error($url) ) {
            return $url;
        }

        $response = wp_remote_request($url, [
            'method'  => 'PUT',
            'headers' => array_merge(self::headers(), [
                'Content-Type' => 'application/json',
            ]),
            'body'    => wp_json_encode($body),
            'timeout' => 90,
        ]);

        return self::handle_response($response);
    }

    /**
     * Make a PATCH request to the middleware API.
     *
     * @param string $endpoint  e.g. '/api/products/1/price-override'
     * @param array  $body      Request body (will be JSON-encoded).
     * @return array|WP_Error   Decoded JSON body or WP_Error.
     */
    public static function patch( $endpoint, $body = [] ) {
        $url = self::build_url($endpoint);
        if ( is_wp_error($url) ) {
            return $url;
        }

        $response = wp_remote_request($url, [
            'method'  => 'PATCH',
            'headers' => array_merge(self::headers(), [
                'Content-Type' => 'application/json',
            ]),
            'body'    => wp_json_encode($body),
            'timeout' => 90,
        ]);

        return self::handle_response($response);
    }

    /**
     * Test the connection to the middleware.
     *
     * @return true|WP_Error
     */
    public static function test_connection() {
        $base_url = get_option('mp_light_api_url', '');
        if ( empty($base_url) ) {
            return new WP_Error('mp_no_url', 'Middleware API URL is not configured.');
        }

        // Hit /health first to wake the server (Render free tier cold start)
        wp_remote_get(rtrim($base_url, '/') . '/health', ['timeout' => 90]);

        $result = self::get('/api/products', ['limit' => 1]);
        if ( is_wp_error($result) ) {
            return $result;
        }
        return true;
    }

    private static function build_url( $endpoint, $query = [] ) {
        $base_url = get_option('mp_light_api_url', '');
        if ( empty($base_url) ) {
            return new WP_Error('mp_no_url', 'Middleware API URL is not configured.');
        }
        $url = rtrim($base_url, '/') . '/' . ltrim($endpoint, '/');
        if ( ! empty($query) ) {
            $url = add_query_arg($query, $url);
        }
        return $url;
    }

    private static function headers() {
        return [
            'x-api-key' => get_option('mp_light_api_key', ''),
        ];
    }

    private static function handle_response( $response ) {
        if ( is_wp_error($response) ) {
            return $response;
        }

        $code = wp_remote_retrieve_response_code($response);
        $body = wp_remote_retrieve_body($response);
        $data = json_decode($body, true);

        if ( $code < 200 || $code >= 300 ) {
            $message = isset($data['error']) ? $data['error'] : "HTTP {$code}";
            return new WP_Error('mp_api_error', $message, ['status' => $code]);
        }

        return $data;
    }
}
