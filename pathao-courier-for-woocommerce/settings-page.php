<?php
defined('ABSPATH') || exit;
defined('PTC_PLUGIN_ORDERS_PAGE_TYPE') || define('PTC_PLUGIN_PAGE_TYPE', 'pt_hms_orders');
defined('PTC_PLUGIN_SETTINGS_PAGE_TYPE') || define('PTC_PLUGIN_SETTINGS_PAGE_TYPE', 'pt_hms_settings');

add_action('wp_ajax_get_token', 'ajax_get_token');
add_action('wp_ajax_reset_token', 'ajax_reset_token');
add_action('wp_ajax_get_ptc_user', 'ajax_get_ptc_user');
add_action('update_option_pt_hms_settings', 'pt_hms_on_option_update', 10, 3);
add_action('admin_menu', 'pt_hms_menu_page'); // Admin menu setup, Pathao Courier page
add_action('admin_menu', 'pt_hms_orders_page'); // submenu settings page
add_action('admin_init', 'pt_hms_settings_init');

function ajax_get_token()
{
    check_ajax_referer('ptc_settings_nonce', '_nonce');

    if (!current_user_can('manage_options')) {
        wp_send_json_error(array('message' => 'Permission denied.'), 403);
    }

    $client_id     = sanitize_text_field($_POST['client_id'] ?? '');
    $client_secret = sanitize_text_field($_POST['client_secret'] ?? '');
    $environment   = sanitize_text_field($_POST['environment'] ?? '');

    $data = issue_access_token($client_id, $client_secret, $environment);

    $token = (is_array($data) && isset($data['access_token'])) ? $data['access_token'] : null;

    if ($token) {
        // Persist the validated token so all other operations use it.
        update_option('pt_hms_token_data', transformTokenResponse($data));
        // Clear stale caches tied to the old credentials.
        delete_transient('ptc_stores_list');
        wp_send_json_success($data);
    } else {
        wp_send_json_error(array('message' => 'Failed to retrieve the token. Please verify your Client ID and Secret.'));
    }
}

function ajax_reset_token()
{
    check_ajax_referer('ptc_settings_nonce', '_nonce');

    if (!current_user_can('manage_options')) {
        wp_send_json_error(array('message' => 'Permission denied.'), 403);
    }

    // Clear any cached data tied to the old token.
    delete_transient('ptc_stores_list');

    $token = pt_hms_get_token(true);
    if ($token) {
        wp_send_json_success(array('access_token' => $token));
    } else {
        wp_send_json_error(array('message' => 'Failed to retrieve a new token. Please check your API credentials.'));
    }
}

function ajax_get_ptc_user()
{
    check_ajax_referer('ptc_settings_nonce', '_nonce');

    if (!current_user_can('manage_options')) {
        wp_send_json_error(array('message' => 'Permission denied.'), 403);
    }

    $user = pt_hms_get_user();
    if ($user) {
        wp_send_json_success($user);
    } else {
        wp_send_json_error(array('message' => 'Failed to retrieve user info. Your token may be invalid.'));
    }
}

function pt_hms_on_option_update($old_value, $new_value, $option)
{
    // Reset the token stored in the database.
    delete_option('pt_hms_token_data');
    delete_transient('ptc_stores_list');

    // Fetch a new token.
    pt_hms_get_token();
}

function pt_hms_menu_page()
{
    add_menu_page(
        'Pathao Courier',
        'Pathao Courier',
        'manage_options',
        PTC_PLUGIN_SETTINGS_PAGE_TYPE,
        'pt_hms_settings_page_callback',
        'dashicons-car',
        6
    );
}

// Render the settings page
function pt_hms_settings_page_callback()
{
    $options = get_option('pt_hms_settings');
    $all_fields_filled = isset(
        $options['client_id'],
        $options['client_secret'],
        $options['environment']
    );

    $token = $all_fields_filled ? pt_hms_get_token() : null;
    ?>
    <div class="wrap pathao-admin-wrap">
        <div class="pathao-header">
            <h1>
                <img src="<?php echo PTC_PLUGIN_URL . 'assets/images/courier-logo.svg'; ?>" 
                     alt="Pathao Courier" class="pathao-logo">
                Pathao Courier Settings
            </h1>
            <span class="dashicons dashicons-admin-generic" style="font-size: 28px; color: var(--pathao-red);"></span>
        </div>

        <!-- Add Toast Container -->
        <div id="ptc-toast-container" style="position: fixed; top: 50px; right: 20px; z-index: 9999;"></div>
        
        <?php if ($all_fields_filled && !$token): ?>
            <div class="pathao-alert pathao-alert-error">
                <span class="dashicons dashicons-warning"></span>
                <div>
                    <strong>Error:</strong> API credentials are invalid. Please check your credentials and try again.
                </div>
            </div>
        <?php endif; ?>

        <!-- API Credentials Card -->
        <div class="pathao-card">
            <h2><span class="dashicons dashicons-admin-network"></span> API Credentials</h2>
            <p class="pathao-card-description">Enter your Pathao Merchant API credentials to connect.</p>
            <form method="post" action="options.php">
                <?php
                settings_fields('pt_hms_settings_group');
                do_settings_sections('pt_hms_settings');
                ?>
                <button type="submit" class="pathao-save-btn">
                    <span class="dashicons dashicons-saved" style="margin-right: 8px;"></span>
                    Save Settings
                </button>
            </form>
        </div>

        <!-- Token Management Card -->
        <div class="pathao-card">
            <h2><span class="dashicons dashicons-yes-alt"></span> API Connection Test</h2>
            <p class="pathao-card-description">Verify your API credentials and manage the connection token.</p>

            <div class="pathao-field-row" style="margin-top: 20px;">
                <button type="button" id="fetch-token-btn" class="pathao-btn pathao-btn-primary">
                    <span class="dashicons dashicons-visibility"></span>
                    Test API Connection
                </button>

                <button type="button" id="reset-token-btn" class="pathao-btn pathao-btn-outline">
                    <span class="dashicons dashicons-update"></span>
                    Reset Token
                </button>
            </div>
        </div>

        <!-- Merchant Info Card -->
        <div class="pathao-card" id="ptc-merchant-info-card" <?php echo !$token ? 'style="display:none;"' : ''; ?>>
            <div style="display: flex; align-items: center; justify-content: space-between;">
                <h2 style="margin: 0;"><span class="dashicons dashicons-businessman"></span> Merchant Info</h2>
                <button type="button" id="ptc-refresh-merchant-btn" class="pathao-btn pathao-btn-outline" style="font-size: 13px; padding: 4px 10px; min-height: unset; line-height: 1;">
                    <span class="dashicons dashicons-update" style="font-size: 14px; margin: 0 4px 0 0; line-height: 1;"></span> Refresh
                </button>
            </div>
            <div id="ptc-merchant-info-content" style="margin-top: 15px;">
                <p class="pathao-card-description">Loading…</p>
            </div>
        </div>

        <!-- Data Synchronization Card -->
        <div class="pathao-card">
            <h2><span class="dashicons dashicons-download"></span> Data Synchronization</h2>
            <p class="pathao-card-description">Preload city, zone, and area data to speed up order creation.</p>

            <div style="margin-top: 20px;">
                <button type="button" id="preload-city-zones-btn" class="pathao-btn pathao-btn-secondary">
                    <span class="dashicons dashicons-database-import"></span>
                    Preload City, Zone & Area
                </button>
            </div>

            <div id="preload-progress-container" style="display: none; margin-top: 20px;">
                <div style="display: flex; justify-content: space-between; margin-bottom: 8px;">
                    <span id="preload-status-text" style="font-weight: 600; color: var(--pathao-gray-700);">Starting...</span>
                    <span id="preload-percentage" style="font-weight: 600; color: var(--pathao-red);">0%</span>
                </div>
                <div class="pathao-progress">
                    <div id="preload-progress-bar" class="pathao-progress-bar" style="width: 0%;"></div>
                </div>
            </div>
        </div>
    </div>

        <script type="text/javascript">
            jQuery(document).ready(function ($) {
                var ptcNonce = '<?php echo wp_create_nonce("ptc_settings_nonce"); ?>';

                function showToast(title, message, type) {
                    type = type || 'error';
                    var toast = $(
                        '<div class="ptc-toast ptc-toast-' + type + '">' +
                            '<div class="ptc-toast-title">' + title + '</div>' +
                            '<div class="ptc-toast-message">' + message + '</div>' +
                        '</div>'
                    );

                    $('#ptc-toast-container').append(toast);
                    toast[0].offsetHeight; // trigger reflow
                    toast.addClass('show');

                    setTimeout(function () {
                        toast.removeClass('show');
                        setTimeout(function () { toast.remove(); }, 300);
                    }, 4000);
                }

                // ── Test API Connection ──
                $('#fetch-token-btn').on('click', function () {
                    var $btn = $(this);
                    $btn.prop('disabled', true).text('Testing...');

                    var clientId     = $('#client_id').val();
                    var clientSecret = $('#client_secret').val();
                    var environment  = $('#client_environment').val();

                    if (!clientId || !clientSecret || !environment) {
                        showToast('Validation Error', 'Please fill in all required fields.');
                        $btn.prop('disabled', false).html('<span class="dashicons dashicons-visibility" style="margin: 4px 5px 0 0;"></span>Test API Connection');
                        return;
                    }

                    $.ajax({
                        url: ajaxurl,
                        method: 'POST',
                        data: {
                            action: 'get_token',
                            _nonce: ptcNonce,
                            client_id: clientId,
                            client_secret: clientSecret,
                            environment: environment
                        },
                        success: function (response) {
                            if (response.success) {
                                showToast('Success', 'API connection successful! Reloading…', 'success');
                                // Show merchant card & fetch info with the new token.
                                $('#ptc-merchant-info-card').show();
                                fetchMerchantInfo();
                            } else {
                                showToast('Connection Failed', response.data.message);
                            }
                        },
                        error: function () {
                            showToast('Error', 'Failed to retrieve token. Please check your credentials and try again.');
                        },
                        complete: function () {
                            $btn.prop('disabled', false).html('<span class="dashicons dashicons-visibility" style="margin: 4px 5px 0 0;"></span>Test API Connection');
                        }
                    });
                });

                // ── Reset Token ──
                $('#reset-token-btn').on('click', function () {
                    var $btn = $(this);
                    $btn.prop('disabled', true).text('Resetting...');

                    $.ajax({
                        url: ajaxurl,
                        method: 'POST',
                        data: {
                            action: 'reset_token',
                            _nonce: ptcNonce
                        },
                        success: function (response) {
                            if (response.success) {
                                showToast('Success', 'Token has been successfully reset.', 'success');
                                // Show the merchant card (in case it was hidden) and refresh info.
                                $('#ptc-merchant-info-card').show();
                                fetchMerchantInfo();
                            } else {
                                showToast('Reset Failed', response.data.message);
                            }
                        },
                        error: function () {
                            showToast('Error', 'An error occurred while resetting the token.');
                        },
                        complete: function () {
                            $btn.prop('disabled', false).html('<span class="dashicons dashicons-update" style="margin: 4px 5px 0 0;"></span>Reset Token');
                        }
                    });
                });

                // ── Merchant Info ──
                function renderMerchantInfo(user) {
                    var $content = $('#ptc-merchant-info-content');
                    var country = (user.country_id === 1) ? 'Bangladesh' : (user.country_id ? 'Other' : '—');
                    var html = '<table class="form-table" style="background:#fafafa; border:1px solid #eee; padding: 15px; border-radius: 6px;">';
                    html += '<tr><th style="width: 150px; padding: 8px;">Merchant Name</th><td style="padding: 8px;"><strong>' + (user.merchant_name || '—') + '</strong></td></tr>';
                    html += '<tr><th style="padding: 8px;">Email</th><td style="padding: 8px;">' + (user.user_email || '—') + '</td></tr>';
                    html += '<tr><th style="padding: 8px;">Phone</th><td style="padding: 8px;">' + (user.user_phone || '—') + '</td></tr>';
                    html += '<tr><th style="padding: 8px;">Country</th><td style="padding: 8px;">' + country + '</td></tr>';
                    html += '</table>';
                    $content.html(html);
                }

                function fetchMerchantInfo() {
                    var $card    = $('#ptc-merchant-info-card');
                    var $content = $('#ptc-merchant-info-content');
                    var $btn     = $('#ptc-refresh-merchant-btn');

                    if ($card.is(':hidden')) return;

                    $content.html('<p class="pathao-card-description">Loading…</p>');
                    $btn.prop('disabled', true);

                    $.post(ajaxurl, { action: 'get_ptc_user', _nonce: ptcNonce })
                        .done(function (response) {
                            if (response.success && response.data) {
                                renderMerchantInfo(response.data);
                            } else {
                                $content.html('<p class="pathao-card-description" style="color:var(--pathao-red);">Could not load merchant info. Check your API settings.</p>');
                            }
                        })
                        .fail(function () {
                            $content.html('<p class="pathao-card-description" style="color:var(--pathao-red);">Network error while fetching merchant info.</p>');
                        })
                        .always(function () {
                            $btn.prop('disabled', false);
                        });
                }

                // Auto-load merchant info on page load if the card is visible.
                fetchMerchantInfo();

                $('#ptc-refresh-merchant-btn').on('click', function () {
                    fetchMerchantInfo();
                });
            });
        </script>
    </div>
    <?php
}

// Add submenu page to the 'Settings' menu
function pt_hms_orders_page()
{
    add_submenu_page(
        PTC_PLUGIN_SETTINGS_PAGE_TYPE,
        'Orders',
        'Orders',
        'manage_options',
        PTC_PLUGIN_PAGE_TYPE,
        'pt_hms_pathao_courier_page_callback'
    );

}

// Callback function to display the content of the submenu page
function pt_hms_pathao_courier_page_callback()
{
    echo '<div class="wrap">';
    echo '<h2>Pathao Courier Order Page</h2>';
    echo '<p>Manage your deliveries without any distraction</p>';

    ob_start();
    include_once PTC_PLUGIN_TEMPLATE_DIR . 'ptc-hms-list-template.php';
    echo ob_get_clean();

    echo '</div>';
}

// Admin init callback
function pt_hms_settings_init()
{
    register_setting('pt_hms_settings_group', 'pt_hms_settings');

    // API Credentials
    add_settings_section('section_one', 'API Credentials', 'section_one_callback', 'pt_hms_settings');
    add_settings_field('client_id', 'Client ID', 'field_client_id_callback', 'pt_hms_settings', 'section_one');
    add_settings_field('client_secret', 'Client Secret', 'field_client_secret_callback', 'pt_hms_settings', 'section_one');

    add_settings_field('environment', 'Environment', 'field_environment_callback', 'pt_hms_settings', 'section_one');
    add_settings_field('client_webhook', 'Client Default Webhook', 'field_webhook_callback', 'pt_hms_settings', 'section_one');
    add_settings_field('client_webhook_secret', 'Client Webhook Secret', 'field_webhook_secret_callback', 'pt_hms_settings', 'section_one');
    
    // Default Store Selection (shown after API connection)
    add_settings_field('default_store', 'Default Store', 'field_default_store_callback', 'pt_hms_settings', 'section_one');
}

function section_one_callback()
{
    echo '<p class="description" style="margin-bottom: 20px;">Enter your Pathao API credentials below. You can find these in your Pathao merchant dashboard.</p>';
}

function field_client_id_callback()
{
    $options = get_option('pt_hms_settings');
    $value = is_array($options) && isset($options['client_id']) ? $options['client_id'] : '';
    echo "<input type='text' id='client_id' name='pt_hms_settings[client_id]' value='{$value}' class='regular-text' />";
    echo "<p class='description'>Your Pathao API Client ID</p>";
}

function field_client_secret_callback()
{
    $options = get_option('pt_hms_settings');
    $value = is_array($options) && isset($options['client_secret']) ? $options['client_secret'] : '';
    echo "<input type='password' id='client_secret' name='pt_hms_settings[client_secret]' value='{$value}' class='regular-text' />";
    echo "<p class='description'>Your Pathao API Client Secret</p>";
}

function field_webhook_callback()
{
    $baseUrl = get_site_url();
    echo "{$baseUrl}/wp-json/ptc/v1/webhook";
    echo "<p class='description'>
            This is the default <a href=\"https://merchant.pathao.com/courier/developer-api\">webhook</a> URL that will be used for all orders.
          </p>";
}

function field_webhook_secret_callback()
{
    $options = get_option('pt_hms_settings');
    $clientSecret = $options['client_secret'] ?? '';
    $webhookSecret = $options['webhook_secret'] ?? '';
    $value = $webhookSecret ? $webhookSecret : $clientSecret;
    echo "<input type='text' name='pt_hms_settings[webhook_secret]' value='{$value}' style='width: 300px;' />";
    echo "<p class='description'>
            The default <a href=\"https://merchant.pathao.com/courier/developer-api\">webhook</a> secret will be your client secret if you don't provide any webhook secret.
            </p>";
}

function field_username_callback()
{
    $options = get_option('pt_hms_settings');
    $value = is_array($options) && isset($options['username']) ? $options['username'] : '';
    echo "<input type='text' name='pt_hms_settings[username]' value='{$value}' style='width: 300px;' />";
}

function field_password_callback()
{
    $options = get_option('pt_hms_settings');
    $value = is_array($options) && isset($options['password']) ? $options['password'] : '';
    echo "<input type='password' name='pt_hms_settings[password]' value='{$value}' style='width: 300px;' />";
}

function field_environment_callback()
{
    $options = get_option('pt_hms_settings');
    $selected = is_array($options) && isset($options['environment']) ? $options['environment'] : '';
    echo "<select name='pt_hms_settings[environment]' id='client_environment'  style='width: 300px;'>
      <option value='live' " . selected($selected, 'live', false) . ">Live</option>
      <option value='staging' " . selected($selected, 'staging', false) . ">Staging</option>
  </select>";
}

function field_default_store_callback()
{
    $stores = pt_hms_get_stores(); // Assuming this function returns an array of stores
    if (!$stores || !is_array($stores) || empty($stores)) {
        echo "No stores found.";
        return;
    }

    $options = get_option('pt_hms_settings');
    $selected_store = is_array($options) && isset($options['default_store']) ? $options['default_store'] : '';

    echo "<select name='pt_hms_settings[default_store]' style='width: 300px;'>";
    foreach ($stores as $store) {
        $selected = ($selected_store == $store['store_id']) ? 'selected' : '';
        echo "<option value='{$store['store_id']}' $selected>{$store['store_name']}</option>";
    }
    echo "</select>";
}
