<?php
defined('ABSPATH') || exit;

class MP_Settings {

    public static function init() {
        add_action('admin_menu', [__CLASS__, 'add_menu']);
        add_action('admin_init', [__CLASS__, 'register_settings']);
        add_action('admin_enqueue_scripts', [__CLASS__, 'enqueue_assets']);
        add_action('wp_ajax_mp_test_connection', [__CLASS__, 'ajax_test_connection']);
        add_action('wp_ajax_mp_sync_products', [__CLASS__, 'ajax_sync_products']);
    }

    public static function add_menu() {
        add_options_page(
            'MisterPneus Settings',
            'MisterPneus',
            'manage_woocommerce',
            'mister-pneus-light',
            [__CLASS__, 'render_page']
        );
    }

    public static function register_settings() {
        register_setting('mp_light_settings', 'mp_light_api_url', [
            'sanitize_callback' => 'esc_url_raw',
            'default'           => '',
        ]);
        register_setting('mp_light_settings', 'mp_light_api_key', [
            'sanitize_callback' => 'sanitize_text_field',
            'default'           => '',
        ]);
        register_setting('mp_light_settings', 'mp_light_markup', [
            'sanitize_callback' => 'absint',
            'default'           => 30,
        ]);
        register_setting('mp_light_settings', 'mp_light_brand_markups', [
            'sanitize_callback' => [__CLASS__, 'sanitize_brand_markups'],
            'default'           => [],
        ]);
        register_setting('mp_light_settings', 'mp_light_brands', [
            'sanitize_callback' => 'sanitize_text_field',
            'default'           => '',
        ]);

        add_settings_section('mp_light_main', 'Middleware Connection', '__return_false', 'mister-pneus-light');

        add_settings_field('mp_light_api_url', 'API URL', function () {
            $val = get_option('mp_light_api_url', '');
            echo '<input type="url" name="mp_light_api_url" value="' . esc_attr($val) . '" class="regular-text" placeholder="https://intersprint-middleware.onrender.com" />';
        }, 'mister-pneus-light', 'mp_light_main');

        add_settings_field('mp_light_api_key', 'API Key', function () {
            $val = get_option('mp_light_api_key', '');
            echo '<input type="password" name="mp_light_api_key" value="' . esc_attr($val) . '" class="regular-text" />';
        }, 'mister-pneus-light', 'mp_light_main');

        add_settings_field('mp_light_markup', 'Default Markup %', function () {
            $val = get_option('mp_light_markup', 30);
            echo '<input type="number" name="mp_light_markup" value="' . esc_attr($val) . '" min="0" max="200" step="1" class="small-text" /> ';
            echo '<span class="description">Default markup on net price. Can be overridden per brand below.</span>';
        }, 'mister-pneus-light', 'mp_light_main');

        add_settings_field('mp_light_brand_markups', 'Per-Brand Markup %', function () {
            $markups = get_option('mp_light_brand_markups', []);
            if ( ! is_array($markups) ) {
                $markups = [];
            }
            $default = get_option('mp_light_markup', 30);
            echo '<div id="mp-brand-markups">';
            echo '<table class="mp-brand-markup-table">';
            echo '<tr><th>Brand Code</th><th>Markup %</th><th></th></tr>';
            if ( ! empty($markups) ) {
                $i = 0;
                foreach ( $markups as $code => $pct ) {
                    echo '<tr>';
                    echo '<td><input type="text" name="mp_light_brand_markups[' . $i . '][code]" value="' . esc_attr($code) . '" placeholder="MI" class="small-text" style="width:80px" /></td>';
                    echo '<td><input type="number" name="mp_light_brand_markups[' . $i . '][markup]" value="' . esc_attr($pct) . '" min="0" max="200" step="1" class="small-text" /></td>';
                    echo '<td><button type="button" class="button mp-remove-brand-row">×</button></td>';
                    echo '</tr>';
                    $i++;
                }
            }
            echo '</table>';
            echo '<button type="button" class="button mp-add-brand-row">+ Add Brand</button>';
            echo '<p class="description">Override markup for specific brands. Brands not listed use the default (' . esc_html($default) . '%).</p>';
            echo '</div>';
        }, 'mister-pneus-light', 'mp_light_main');

        add_settings_field('mp_light_brands', 'Brands to sync', function () {
            $val = get_option('mp_light_brands', '');
            echo '<input type="text" name="mp_light_brands" value="' . esc_attr($val) . '" class="regular-text" placeholder="MI,CO,PI (leave empty for all)" />';
            echo '<p class="description">Comma-separated brand codes. Leave empty to sync all brands.</p>';
        }, 'mister-pneus-light', 'mp_light_main');
    }

    public static function enqueue_assets( $hook ) {
        if ( $hook !== 'settings_page_mister-pneus-light' ) {
            return;
        }
        wp_enqueue_style('mp-admin', MP_LIGHT_PLUGIN_URL . 'assets/admin.css', [], MP_LIGHT_VERSION);
        wp_enqueue_script('mp-admin', '', [], MP_LIGHT_VERSION, true);
    }

    public static function render_page() {
        if ( ! current_user_can('manage_woocommerce') ) {
            return;
        }
        ?>
        <div class="wrap mp-settings-wrap">
            <h1>MisterPneus Settings</h1>
            <form method="post" action="options.php">
                <?php
                settings_fields('mp_light_settings');
                do_settings_sections('mister-pneus-light');
                submit_button('Save Settings');
                ?>
            </form>

            <hr />

            <h2>Actions</h2>
            <div class="mp-actions">
                <button type="button" id="mp-test-connection" class="button button-secondary">Test Connection</button>
                <button type="button" id="mp-sync-products" class="button button-primary">Sync Products Now</button>
                <span id="mp-action-status"></span>
            </div>

            <script>
            (function(){
                // Brand markup dynamic rows
                var table = document.querySelector('.mp-brand-markup-table');
                var addBtn = document.querySelector('.mp-add-brand-row');
                if (addBtn && table) {
                    var rowIdx = table.rows.length - 1; // minus header
                    addBtn.addEventListener('click', function(){
                        var tr = document.createElement('tr');
                        tr.innerHTML = '<td><input type="text" name="mp_light_brand_markups[' + rowIdx + '][code]" placeholder="MI" class="small-text" style="width:80px" /></td>'
                            + '<td><input type="number" name="mp_light_brand_markups[' + rowIdx + '][markup]" value="30" min="0" max="200" step="1" class="small-text" /></td>'
                            + '<td><button type="button" class="button mp-remove-brand-row">&times;</button></td>';
                        table.appendChild(tr);
                        rowIdx++;
                    });
                    table.addEventListener('click', function(e){
                        if (e.target.classList.contains('mp-remove-brand-row')) {
                            e.target.closest('tr').remove();
                        }
                    });
                }

                var statusEl = document.getElementById('mp-action-status');

                document.getElementById('mp-test-connection').addEventListener('click', function(){
                    statusEl.textContent = 'Testing…';
                    fetch(ajaxurl + '?action=mp_test_connection&_wpnonce=<?php echo wp_create_nonce('mp_action'); ?>')
                        .then(function(r){ return r.json(); })
                        .then(function(d){
                            statusEl.textContent = d.success ? '✓ Connected!' : '✗ ' + (d.data || 'Connection failed');
                            statusEl.className = d.success ? 'mp-success' : 'mp-error';
                        })
                        .catch(function(){ statusEl.textContent = '✗ Request failed'; statusEl.className = 'mp-error'; });
                });

                document.getElementById('mp-sync-products').addEventListener('click', function(){
                    statusEl.textContent = 'Syncing products… this may take a minute.';
                    statusEl.className = '';
                    fetch(ajaxurl + '?action=mp_sync_products&_wpnonce=<?php echo wp_create_nonce('mp_action'); ?>')
                        .then(function(r){ return r.json(); })
                        .then(function(d){
                            if(d.success){
                                statusEl.textContent = '✓ Synced! Created: ' + d.data.created + ', Updated: ' + d.data.updated + ', Total: ' + d.data.total;
                                statusEl.className = 'mp-success';
                            } else {
                                statusEl.textContent = '✗ ' + (d.data || 'Sync failed');
                                statusEl.className = 'mp-error';
                            }
                        })
                        .catch(function(){ statusEl.textContent = '✗ Request failed'; statusEl.className = 'mp-error'; });
                });
            })();
            </script>
        </div>
        <?php
    }

    /**
     * Sanitize the per-brand markups array from form input.
     */
    public static function sanitize_brand_markups( $input ) {
        $clean = [];
        if ( ! is_array($input) ) {
            return $clean;
        }
        foreach ( $input as $row ) {
            $code   = strtoupper(sanitize_text_field($row['code'] ?? ''));
            $markup = absint($row['markup'] ?? 0);
            if ( ! empty($code) ) {
                $clean[$code] = $markup;
            }
        }
        return $clean;
    }

    /**
     * Get the effective markup for a given brand code.
     */
    public static function get_markup_for_brand( $brand_code ) {
        $brand_markups = get_option('mp_light_brand_markups', []);
        if ( is_array($brand_markups) && isset($brand_markups[strtoupper($brand_code)]) ) {
            return (float) $brand_markups[strtoupper($brand_code)];
        }
        return (float) get_option('mp_light_markup', 30);
    }

    public static function ajax_test_connection() {
        check_ajax_referer('mp_action');
        if ( ! current_user_can('manage_woocommerce') ) {
            wp_send_json_error('Unauthorized', 403);
        }

        $result = MP_API_Client::test_connection();
        if ( is_wp_error($result) ) {
            wp_send_json_error($result->get_error_message());
        }
        wp_send_json_success();
    }

    public static function ajax_sync_products() {
        check_ajax_referer('mp_action');
        if ( ! current_user_can('manage_woocommerce') ) {
            wp_send_json_error('Unauthorized', 403);
        }

        $result = MP_Product_Sync::sync();
        if ( is_wp_error($result) ) {
            wp_send_json_error($result->get_error_message());
        }
        wp_send_json_success($result);
    }
}
