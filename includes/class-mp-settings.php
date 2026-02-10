<?php
defined('ABSPATH') || exit;

/**
 * Settings page — thin UI that reads/writes to the middleware API.
 * Only mp_light_api_url and mp_light_api_key are stored locally in WordPress.
 */
class MP_Settings {

    public static function init() {
        add_action('admin_menu', [__CLASS__, 'add_menu']);
        add_action('admin_init', [__CLASS__, 'register_settings']);
        add_action('admin_enqueue_scripts', [__CLASS__, 'enqueue_assets']);
        add_action('wp_ajax_mp_test_connection', [__CLASS__, 'ajax_test_connection']);
        add_action('wp_ajax_mp_sync_products', [__CLASS__, 'ajax_sync_products']);
        add_action('wp_ajax_mp_push_wc_products', [__CLASS__, 'ajax_push_wc_products']);
        add_action('wp_ajax_mp_push_wc_stock', [__CLASS__, 'ajax_push_wc_stock']);
        add_action('wp_ajax_mp_save_middleware_settings', [__CLASS__, 'ajax_save_middleware_settings']);
        add_action('wp_ajax_mp_load_middleware_settings', [__CLASS__, 'ajax_load_middleware_settings']);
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
        // Only local connection settings
        register_setting('mp_light_settings', 'mp_light_api_url', [
            'sanitize_callback' => 'esc_url_raw',
            'default'           => '',
        ]);
        register_setting('mp_light_settings', 'mp_light_api_key', [
            'sanitize_callback' => 'sanitize_text_field',
            'default'           => '',
        ]);

        add_settings_section('mp_light_connection', 'Middleware Connection', '__return_false', 'mister-pneus-light');

        add_settings_field('mp_light_api_url', 'API URL', function () {
            $val = get_option('mp_light_api_url', '');
            echo '<input type="url" name="mp_light_api_url" value="' . esc_attr($val) . '" class="regular-text" placeholder="https://intersprint-middleware.onrender.com" />';
        }, 'mister-pneus-light', 'mp_light_connection');

        add_settings_field('mp_light_api_key', 'API Key', function () {
            $val = get_option('mp_light_api_key', '');
            echo '<input type="password" name="mp_light_api_key" value="' . esc_attr($val) . '" class="regular-text" />';
        }, 'mister-pneus-light', 'mp_light_connection');
    }

    public static function enqueue_assets( $hook ) {
        if ( $hook !== 'settings_page_mister-pneus-light' ) {
            return;
        }
        wp_enqueue_style('mp-admin', MP_LIGHT_PLUGIN_URL . 'assets/admin.css', [], MP_LIGHT_VERSION);
    }

    public static function render_page() {
        if ( ! current_user_can('manage_woocommerce') ) {
            return;
        }
        $nonce = wp_create_nonce('mp_action');
        ?>
        <div class="wrap mp-settings-wrap">
            <h1>MisterPneus Settings</h1>

            <!-- Section 1: Local Connection Settings -->
            <form method="post" action="options.php">
                <?php
                settings_fields('mp_light_settings');
                do_settings_sections('mister-pneus-light');
                submit_button('Save Connection');
                ?>
            </form>

            <hr />

            <!-- Section 2: WooCommerce Credentials (stored in middleware) -->
            <h2>WooCommerce Credentials</h2>
            <p class="description">These are saved to the middleware so it can push products directly to your WooCommerce store.</p>
            <table class="form-table">
                <tr>
                    <th>Store URL</th>
                    <td><input type="url" id="mp-wc-store-url" class="regular-text" placeholder="https://yourstore.com" /></td>
                </tr>
                <tr>
                    <th>Consumer Key</th>
                    <td><input type="text" id="mp-wc-consumer-key" class="regular-text" placeholder="ck_..." /></td>
                </tr>
                <tr>
                    <th>Consumer Secret</th>
                    <td><input type="password" id="mp-wc-consumer-secret" class="regular-text" placeholder="cs_..." /></td>
                </tr>
            </table>

            <hr />

            <!-- Section 3: Markup Settings (stored in middleware) -->
            <h2>Markup Settings</h2>
            <table class="form-table">
                <tr>
                    <th>Default Markup %</th>
                    <td><input type="number" id="mp-default-markup" value="30" min="0" max="200" step="1" class="small-text" /></td>
                </tr>
            </table>
            <h3>Per-Brand Markup Overrides</h3>
            <table class="mp-brand-markup-table" id="mp-brand-markups-table">
                <tr><th>Brand Code</th><th>Markup %</th><th></th></tr>
            </table>
            <button type="button" class="button" id="mp-add-brand-row">+ Add Brand</button>

            <hr />

            <!-- Section 4: Sync Config (stored in middleware) -->
            <h2>Sync Configuration</h2>
            <table class="form-table">
                <tr>
                    <th>Auto-push to WooCommerce</th>
                    <td><label><input type="checkbox" id="mp-auto-push-wc" /> Automatically push products/stock to WooCommerce after Inter-Sprint sync</label></td>
                </tr>
            </table>

            <p>
                <button type="button" id="mp-save-settings" class="button button-primary">Save All Settings to Middleware</button>
                <span id="mp-settings-status"></span>
            </p>

            <hr />

            <!-- Section 5: Actions -->
            <h2>Actions</h2>
            <div class="mp-actions">
                <button type="button" id="mp-test-connection" class="button button-secondary">Test Connection</button>
                <button type="button" id="mp-sync-products" class="button button-secondary">Sync from Inter-Sprint</button>
                <button type="button" id="mp-push-wc-products" class="button button-primary">Push Products to WooCommerce</button>
                <button type="button" id="mp-push-wc-stock" class="button button-secondary">Push Stock to WooCommerce</button>
                <span id="mp-action-status"></span>
            </div>

            <script>
            (function(){
                var ajaxUrl = '<?php echo esc_url(admin_url('admin-ajax.php')); ?>';
                var nonce = '<?php echo esc_js($nonce); ?>';
                var statusEl = document.getElementById('mp-action-status');
                var settingsStatusEl = document.getElementById('mp-settings-status');

                function apiCall(action, btn, callback) {
                    if (btn) btn.disabled = true;
                    statusEl.textContent = 'Working…';
                    statusEl.className = '';
                    fetch(ajaxUrl + '?action=' + action + '&_wpnonce=' + nonce)
                        .then(function(r){ return r.json(); })
                        .then(function(d){
                            if (btn) btn.disabled = false;
                            callback(d);
                        })
                        .catch(function(){
                            if (btn) btn.disabled = false;
                            statusEl.textContent = '✗ Request failed';
                            statusEl.className = 'mp-error';
                        });
                }

                // Load settings from middleware on page load
                fetch(ajaxUrl + '?action=mp_load_middleware_settings&_wpnonce=' + nonce)
                    .then(function(r){ return r.json(); })
                    .then(function(d){
                        if (!d.success || !d.data) return;
                        var s = d.data;
                        if (s.wc_credentials) {
                            document.getElementById('mp-wc-store-url').value = s.wc_credentials.store_url || '';
                            document.getElementById('mp-wc-consumer-key').value = s.wc_credentials.consumer_key || '';
                            document.getElementById('mp-wc-consumer-secret').value = s.wc_credentials.consumer_secret || '';
                        }
                        if (s.default_markup) {
                            document.getElementById('mp-default-markup').value = s.default_markup.percent || 30;
                        }
                        if (s.sync_config && s.sync_config.auto_push_wc) {
                            document.getElementById('mp-auto-push-wc').checked = true;
                        }
                        if (s.brand_markups && typeof s.brand_markups === 'object') {
                            var table = document.getElementById('mp-brand-markups-table');
                            Object.keys(s.brand_markups).forEach(function(code){
                                addBrandRow(table, code, s.brand_markups[code]);
                            });
                        }
                    })
                    .catch(function(){});

                // Brand markup dynamic rows
                var brandRowIdx = 0;
                function addBrandRow(table, code, markup) {
                    var tr = document.createElement('tr');
                    tr.innerHTML = '<td><input type="text" class="mp-brand-code small-text" style="width:80px" value="' + (code||'') + '" placeholder="MI" /></td>'
                        + '<td><input type="number" class="mp-brand-markup small-text" value="' + (markup||30) + '" min="0" max="200" step="1" /></td>'
                        + '<td><button type="button" class="button mp-remove-brand-row">&times;</button></td>';
                    table.appendChild(tr);
                    brandRowIdx++;
                }

                document.getElementById('mp-add-brand-row').addEventListener('click', function(){
                    addBrandRow(document.getElementById('mp-brand-markups-table'), '', 30);
                });

                document.getElementById('mp-brand-markups-table').addEventListener('click', function(e){
                    if (e.target.classList.contains('mp-remove-brand-row')) {
                        e.target.closest('tr').remove();
                    }
                });

                // Save all settings to middleware
                document.getElementById('mp-save-settings').addEventListener('click', function(){
                    var btn = this;
                    btn.disabled = true;
                    settingsStatusEl.textContent = 'Saving…';
                    settingsStatusEl.className = '';

                    var brandMarkups = {};
                    document.querySelectorAll('#mp-brand-markups-table tr').forEach(function(tr){
                        var codeInput = tr.querySelector('.mp-brand-code');
                        var markupInput = tr.querySelector('.mp-brand-markup');
                        if (codeInput && markupInput && codeInput.value.trim()) {
                            brandMarkups[codeInput.value.trim().toUpperCase()] = parseInt(markupInput.value) || 0;
                        }
                    });

                    var payload = {
                        wc_credentials: {
                            store_url: document.getElementById('mp-wc-store-url').value,
                            consumer_key: document.getElementById('mp-wc-consumer-key').value,
                            consumer_secret: document.getElementById('mp-wc-consumer-secret').value
                        },
                        default_markup: {
                            percent: parseInt(document.getElementById('mp-default-markup').value) || 30
                        },
                        brand_markups: brandMarkups,
                        sync_config: {
                            auto_push_wc: document.getElementById('mp-auto-push-wc').checked
                        }
                    };

                    fetch(ajaxUrl, {
                        method: 'POST',
                        headers: {'Content-Type': 'application/x-www-form-urlencoded'},
                        body: 'action=mp_save_middleware_settings&_wpnonce=' + nonce + '&payload=' + encodeURIComponent(JSON.stringify(payload))
                    })
                    .then(function(r){ return r.json(); })
                    .then(function(d){
                        btn.disabled = false;
                        if (d.success) {
                            settingsStatusEl.textContent = '✓ Settings saved to middleware';
                            settingsStatusEl.className = 'mp-success';
                        } else {
                            settingsStatusEl.textContent = '✗ ' + (d.data || 'Save failed');
                            settingsStatusEl.className = 'mp-error';
                        }
                    })
                    .catch(function(){
                        btn.disabled = false;
                        settingsStatusEl.textContent = '✗ Request failed';
                        settingsStatusEl.className = 'mp-error';
                    });
                });

                // Action buttons
                document.getElementById('mp-test-connection').addEventListener('click', function(){
                    apiCall('mp_test_connection', this, function(d){
                        statusEl.textContent = d.success ? '✓ Connected!' : '✗ ' + (d.data || 'Connection failed');
                        statusEl.className = d.success ? 'mp-success' : 'mp-error';
                    });
                });

                document.getElementById('mp-sync-products').addEventListener('click', function(){
                    statusEl.textContent = 'Syncing from Inter-Sprint… this may take a minute.';
                    apiCall('mp_sync_products', this, function(d){
                        if (d.success) {
                            var r = d.data;
                            statusEl.textContent = '✓ Synced! Processed: ' + (r.processed||0) + ', Failed: ' + (r.failed||0);
                            statusEl.className = 'mp-success';
                        } else {
                            statusEl.textContent = '✗ ' + (d.data || 'Sync failed');
                            statusEl.className = 'mp-error';
                        }
                    });
                });

                document.getElementById('mp-push-wc-products').addEventListener('click', function(){
                    statusEl.textContent = 'Pushing products to WooCommerce…';
                    apiCall('mp_push_wc_products', this, function(d){
                        if (d.success) {
                            var r = d.data;
                            statusEl.textContent = '✓ Pushed! Created: ' + (r.created||0) + ', Updated: ' + (r.updated||0) + ', Failed: ' + (r.failed||0);
                            statusEl.className = 'mp-success';
                        } else {
                            statusEl.textContent = '✗ ' + (d.data || 'Push failed');
                            statusEl.className = 'mp-error';
                        }
                    });
                });

                document.getElementById('mp-push-wc-stock').addEventListener('click', function(){
                    statusEl.textContent = 'Pushing stock to WooCommerce…';
                    apiCall('mp_push_wc_stock', this, function(d){
                        if (d.success) {
                            var r = d.data;
                            statusEl.textContent = '✓ Stock pushed! Updated: ' + (r.updated||0) + ', Failed: ' + (r.failed||0);
                            statusEl.className = 'mp-success';
                        } else {
                            statusEl.textContent = '✗ ' + (d.data || 'Stock push failed');
                            statusEl.className = 'mp-error';
                        }
                    });
                });
            })();
            </script>
        </div>
        <?php
    }

    // --- AJAX handlers ---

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

        $result = MP_API_Client::post('/api/sync/products');
        if ( is_wp_error($result) ) {
            wp_send_json_error($result->get_error_message());
        }
        wp_send_json_success($result);
    }

    public static function ajax_push_wc_products() {
        check_ajax_referer('mp_action');
        if ( ! current_user_can('manage_woocommerce') ) {
            wp_send_json_error('Unauthorized', 403);
        }

        $result = MP_API_Client::post('/api/woocommerce/push-products');
        if ( is_wp_error($result) ) {
            wp_send_json_error($result->get_error_message());
        }
        wp_send_json_success($result);
    }

    public static function ajax_push_wc_stock() {
        check_ajax_referer('mp_action');
        if ( ! current_user_can('manage_woocommerce') ) {
            wp_send_json_error('Unauthorized', 403);
        }

        $result = MP_API_Client::post('/api/woocommerce/push-stock');
        if ( is_wp_error($result) ) {
            wp_send_json_error($result->get_error_message());
        }
        wp_send_json_success($result);
    }

    public static function ajax_save_middleware_settings() {
        check_ajax_referer('mp_action');
        if ( ! current_user_can('manage_woocommerce') ) {
            wp_send_json_error('Unauthorized', 403);
        }

        $payload = json_decode(stripslashes($_POST['payload'] ?? '{}'), true);
        if ( empty($payload) ) {
            wp_send_json_error('No settings provided');
        }

        $result = MP_API_Client::put('/api/settings', $payload);
        if ( is_wp_error($result) ) {
            wp_send_json_error($result->get_error_message());
        }
        wp_send_json_success($result);
    }

    public static function ajax_load_middleware_settings() {
        check_ajax_referer('mp_action');
        if ( ! current_user_can('manage_woocommerce') ) {
            wp_send_json_error('Unauthorized', 403);
        }

        $result = MP_API_Client::get('/api/settings');
        if ( is_wp_error($result) ) {
            wp_send_json_error($result->get_error_message());
        }
        wp_send_json_success($result);
    }
}
