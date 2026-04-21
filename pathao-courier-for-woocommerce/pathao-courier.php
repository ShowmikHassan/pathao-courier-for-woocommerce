<?php
/**
 * Plugin Name:       Pathao Courier for WooCommerce
 * Plugin URI:        https://pathao.com/courier
 * Description:       Seamlessly integrate Pathao Courier delivery services with your WooCommerce store. Features include automated shipping rate calculation, one-click order dispatch, bulk order processing, real-time tracking, and COD support.
 * Version:           1.5.0
 * Author:            Pathao Ltd (Developed by Showmik)
 * Author URI:        https://pathao.com
 * License:           GPL-3.0+
 * License URI:       https://www.gnu.org/licenses/gpl-3.0.html
 * Text Domain:       pathao-courier
 * Domain Path:       /languages
 * Requires at least: 6.0
 * Tested up to:      6.7
 * Requires PHP:      7.4
 * WC requires at least: 7.0
 * WC tested up to:   9.5
 * 
 * @package PathaoCourier
 */

defined( 'ABSPATH' ) || exit;

defined( 'PTC_CACHE_GROUP' ) || define( 'PTC_CACHE_GROUP', 'ptc_cache_' );
defined( 'PTC_CACHE_TTL' ) || define( 'PTC_CACHE_TTL', 86400 * 7 );
defined( 'PTC_PLUGIN_URL' ) || define( 'PTC_PLUGIN_URL', WP_PLUGIN_URL . '/' . plugin_basename( dirname( __FILE__ ) ) . '/' );
defined( 'PTC_PLUGIN_DIR' ) || define( 'PTC_PLUGIN_DIR', plugin_dir_path( __FILE__ ) );
defined( 'PTC_PLUGIN_TEMPLATE_DIR' ) || define( 'PTC_PLUGIN_TEMPLATE_DIR', plugin_dir_path( __FILE__ ) . 'templates/');
defined( 'PTC_PLUGIN_FILE' ) || define( 'PTC_PLUGIN_FILE', plugin_basename( __FILE__ ) );
defined( 'PTC_PLUGIN_PREFIX' ) || define( 'PTC_PLUGIN_PREFIX', 'ptc' );

/**
 * Declare HPOS (High-Performance Order Storage) compatibility
 * Required for WooCommerce 8.0+ compatibility
 */
add_action( 'before_woocommerce_init', function() {
    if ( class_exists( \Automattic\WooCommerce\Utilities\FeaturesUtil::class ) ) {
        \Automattic\WooCommerce\Utilities\FeaturesUtil::declare_compatibility( 'custom_order_tables', __FILE__, true );
    }
});


require_once PTC_PLUGIN_DIR.'/settings-page.php';
require_once PTC_PLUGIN_DIR.'/pathao-bridge.php';
require_once PTC_PLUGIN_DIR.'/plugin-api.php';
require_once PTC_PLUGIN_DIR.'/wc-order-list.php';
require_once PTC_PLUGIN_DIR.'/db-queries.php';


const PTC_EMPTY_FLAG = '-';

/**
 * Check if current admin screen is a Pathao plugin-relevant screen.
 * Used to conditionally load JS/CSS only where needed.
 *
 * @return bool
 */
function ptc_is_plugin_screen() {
    $screen = get_current_screen();
    if ( ! $screen ) {
        return false;
    }

    $allowed_screens = [
        'toplevel_page_pt_hms_settings',                // Pathao Courier Settings page
        'pathao-courier_page_pt_hms_orders',             // Pathao Orders sub-page
        'pathao-courier_page_pathao-shipping-settings',  // Shipping Calculation sub-page
        'woocommerce_page_wc-orders',                    // WC Orders (HPOS)
        'edit-shop_order',                               // WC Orders list (legacy)
        'shop_order',                                    // Single order edit (legacy)
    ];

    return in_array( $screen->id, $allowed_screens, true );
}

// Enqueue styles and scripts
add_action('admin_enqueue_scripts', 'enqueue_custom_admin_script');
function enqueue_custom_admin_script($hook) {

    if ( ! ptc_is_plugin_screen() ) {
        return;
    }

    wp_enqueue_style(
        'ptc-admin-css', 
        plugin_dir_url(__FILE__) . 'css/ptc-admin-style.css',
        null,
        filemtime(plugin_dir_path( __FILE__ ) . '/css/ptc-admin-style.css'),
        'all'
    );

    wp_enqueue_script(
        'ptc-location-manager',
        plugin_dir_url(__FILE__) . 'js/ptc-location-manager.js',
        ['jquery'],
        filemtime(plugin_dir_path( __FILE__ ) . '/js/ptc-location-manager.js'),
        true
    );

    wp_enqueue_script(
        'ptc-admin-js',
        plugin_dir_url(__FILE__) . 'js/ptc-admin-script.js',
        ['jquery', 'ptc-location-manager'],
        filemtime(plugin_dir_path( __FILE__ ) . '/js/ptc-admin-script.js'),
        true
    );

    wp_enqueue_script(
        'ptc-admin-alpine-js',
        'https://cdn.jsdelivr.net/npm/alpinejs@3.13.5/dist/cdn.min.js',
        ['jquery'],
    );

    $settings = get_option('pt_hms_settings');
    $default_store_id = isset($settings['default_store']) ? intval($settings['default_store']) : 0;
    
    wp_localize_script( 'ptc-admin-js', 'ptcSettings', [
        'nonce' => wp_create_nonce( 'wp_rest' ),
        'merchantPanelBaseUrl' => get_ptc_merchant_panel_base_url(),
        'defaultStoreId' => $default_store_id,
    ]);

    wp_enqueue_script(
        'ptc-bulk-action',
        plugin_dir_url( __FILE__ ) . 'js/ptc-bulk-action.js',
        ['jquery', 'ptc-location-manager'],
        filemtime(plugin_dir_path( __FILE__ ) . '/js/ptc-bulk-action.js'),
        true
    );
    wp_enqueue_style(
        'sweetalert2',
        'https://cdn.jsdelivr.net/npm/sweetalert2@11/dist/sweetalert2.min.css'
    );
    wp_enqueue_script(
        'sweetalert2',
        'https://cdn.jsdelivr.net/npm/sweetalert2@11/dist/sweetalert2.all.min.js',
        ['jquery'],
        null,
        true
    );

    wp_enqueue_script(
        'handsontable-js',
        'https://cdn.jsdelivr.net/npm/handsontable@13.0.0/dist/handsontable.full.min.js',
        ['jquery'],
        null,
        true
    );
    wp_enqueue_style(
        'handsontable-css',
        'https://cdn.jsdelivr.net/npm/handsontable@13.0.0/dist/handsontable.full.min.css'
    );
}


add_filter( 'bulk_actions-woocommerce_page_wc-orders', 'add_custom_bulk_action' );

function add_custom_bulk_action( $bulk_actions ) {
    $bulk_actions['send_with_pathao'] = __('Send with Pathao', 'pathao_text_domain');
    return $bulk_actions;
}


add_filter( 'handle_bulk_actions-woocommerce_page_wc-orders', 'handle_custom_bulk_action', 10, 3 );

function handle_custom_bulk_action( $redirect_to, $do_action, $post_ids ) {
    if ( $do_action !== 'send_with_pathao' ) {
        return $redirect_to;
    }

    $processed = 0;
    $failed = 0;
    $settings = get_option('pt_hms_settings');
    $default_store_id = $settings['default_store'] ?? '';

    $orders_to_send = [];

    foreach ( $post_ids as $order_id ) {
        $order = wc_get_order( $order_id );
        if ( ! $order ) continue;

        // Skip if already sent
        if ( get_post_meta( $order_id, 'ptc_consignment_id', true ) ) continue;

        // Get City/Zone/Area from checkout data
        $city_id = intval( $order->get_meta('_billing_pathao_city') );
        $zone_id = intval( $order->get_meta('_billing_pathao_zone') );
        $area_id = intval( $order->get_meta('_billing_pathao_area') );

        if ( empty($city_id) || empty($zone_id) ) {
            $order->add_order_note( 'Pathao Sync Skipped: Missing City/Zone data from checkout.' );
            $failed++;
            continue;
        }

        // Prepare order data
        $orders_to_send[] = prepare_pathao_order_data( $order, $default_store_id, $city_id, $zone_id, $area_id );
    }

    if ( ! empty( $orders_to_send ) ) {
        $response = pt_hms_create_new_order_bulk( $orders_to_send );

        if ( ! is_wp_error( $response ) ) {
            foreach ( $orders_to_send as $order_data ) {
               $merchant_order_id = $order_data['merchant_order_id'];
               update_post_meta( $merchant_order_id, 'ptc_consignment_id', PTC_EMPTY_FLAG );
               update_post_meta( $merchant_order_id, 'ptc_status', 'pending' );
               $order = wc_get_order( $merchant_order_id );
               if ( $order ) {
                  $order->add_order_note( 'Bulk sent to Pathao. Waiting for webhook confirmation.' );
               }
               $processed++;
            }
        } else {
             $error_msg = is_wp_error( $response ) ? $response->get_error_message() : 'Unknown Error';
             foreach ( $orders_to_send as $order_data ) {
                 $order = wc_get_order( $order_data['merchant_order_id'] );
                 if ( $order ) {
                     $order->add_order_note( 'Pathao Bulk Sync Failed: ' . $error_msg );
                 }
                 $failed++;
             }
        }
    }

    $redirect_to = add_query_arg( 'pathao_processed', $processed, $redirect_to );
    if ( $failed > 0 ) {
        $redirect_to = add_query_arg( 'pathao_failed', $failed, $redirect_to );
    }
    return $redirect_to;
}

/**
 * Prepare order data for Pathao API
 */
function prepare_pathao_order_data( $order, $store_id, $city_id, $zone_id, $area_id ) {
    // Sanitize phone number
    $raw_phone = $order->get_billing_phone();
    $phone = preg_replace( '/[^0-9]/', '', $raw_phone );
    if ( strlen( $phone ) > 11 && substr( $phone, 0, 2 ) === '88' ) {
        $phone = substr( $phone, 2 );
    }

    // Calculate amount to collect (COD orders only)
    $amount_to_collect = 0;
    if ( $order->get_payment_method() === 'cod' ) {
        $amount_to_collect = $order->get_total();
    }

    // Calculate total items
    $item_qty = 0;
    foreach ( $order->get_items() as $item ) {
        $item_qty += $item->get_quantity();
    }
    if ( $item_qty < 1 ) $item_qty = 1;

    // Build address
    $address = $order->get_shipping_address_1();
    if ( $order->get_shipping_address_2() ) {
        $address .= ', ' . $order->get_shipping_address_2();
    }

    return [
        'store_id'          => intval( $store_id ),
        'merchant_order_id' => (string) $order->get_id(),
        'recipient_name'    => $order->get_shipping_first_name() . ' ' . $order->get_shipping_last_name(),
        'recipient_phone'   => $phone,
        'recipient_address' => substr( $address, 0, 200 ),
        'recipient_city'    => $city_id,
        'recipient_zone'    => $zone_id,
        'recipient_area'    => $area_id,
        'delivery_type'     => 48,
        'item_type'         => 2,
        'special_instruction' => substr( $order->get_customer_note(), 0, 100 ),
        'item_quantity'     => $item_qty,
        'item_weight'       => 0.5,
        'amount_to_collect' => intval( $amount_to_collect ),
        'item_description'  => 'Order #' . $order->get_order_number()
    ];
}

/**
 * ==========================================
 * PATHAO PRO FEATURE INTEGRATION
 * ==========================================
 */

// Define Pro Constants using the Base Plugin's location
if ( ! defined( 'PATHAO_PRO_PATH' ) ) {
    define( 'PATHAO_PRO_PATH', plugin_dir_path( __FILE__ ) );
}
if ( ! defined( 'PATHAO_PRO_URL' ) ) {
    define( 'PATHAO_PRO_URL', plugin_dir_url( __FILE__ ) );
}

function ptc_add_order_meta_box() {
    add_meta_box('pathao_order_manager', 'Pathao Courier', 'ptc_render_single_order_meta_box', 'shop_order', 'side', 'high');
    add_meta_box('pathao_order_manager', 'Pathao Courier', 'ptc_render_single_order_meta_box', 'woocommerce_page_wc-orders', 'side', 'high');
}
add_action('add_meta_boxes', 'ptc_add_order_meta_box');

function ptc_render_single_order_meta_box($post_or_order_object) {
    if ( $post_or_order_object instanceof \WP_Post ) {
        $order_id = $post_or_order_object->ID;
    } elseif( is_object($post_or_order_object) && method_exists($post_or_order_object, 'get_id') ) {
        $order_id = $post_or_order_object->get_id(); // HPOS compatibility
    } else {
        return; // Unable to get order ID
    }

    $consignment_id = get_post_meta($order_id, 'ptc_consignment_id', true);
    if ( $consignment_id && $consignment_id !== PTC_EMPTY_FLAG ) {
        echo '<div style="padding: 10px 0;">';
        echo '<strong>Consignment ID:</strong> ' . esc_html( $consignment_id ) . '<br>';
        echo '<a href="' . esc_url( get_ptc_merchant_panel_base_url() . '/courier/orders/' . $consignment_id ) . '" target="_blank" class="button button-primary" style="margin-top: 10px; width: 100%; text-align: center;">View Order</a>';
        echo '</div>';
    } else {
        echo '<button type="button" class="button button-primary pathao-send-btn ptc-open-modal-button" style="width: 100%;" data-order-id="' . esc_attr($order_id) . '">Send with Pathao</button>';
    }
}

// Register the custom order status from Pro
function register_pathao_pro_order_status() {
    register_post_status( 'wc-shipped-to-courier', array(
        'label'                     => 'Shipped to Courier',
        'public'                    => true,
        'exclude_from_search'       => false,
        'show_in_admin_all_list'    => true,
        'show_in_admin_status_list' => true,
        'label_count'               => _n_noop( 'Shipped to Courier <span class="count">(%s)</span>', 'Shipped to Courier <span class="count">(%s)</span>' )
    ) );
}
add_action( 'init', 'register_pathao_pro_order_status' );

function add_pathao_pro_order_statuses( $order_statuses ) {
    $new_order_statuses = array();
    foreach ( $order_statuses as $key => $status ) {
        $new_order_statuses[ $key ] = $status;
        if ( 'wc-processing' === $key ) {
            $new_order_statuses['wc-shipped-to-courier'] = 'Shipped to Courier';
        }
    }
    return $new_order_statuses;
}
add_filter( 'wc_order_statuses', 'add_pathao_pro_order_statuses' );
