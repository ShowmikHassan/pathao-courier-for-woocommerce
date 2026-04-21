<?php

// For logged-in users
add_action('wp_ajax_get_stores', 'pt_hms_ajax_get_stores');
add_action('wp_ajax_get_cities', 'pt_hms_ajax_get_cities');
add_action('wp_ajax_get_zones', 'pt_hms_ajax_get_zones');
add_action('wp_ajax_get_areas', 'pt_hms_ajax_get_areas');
add_action('wp_ajax_create_order_to_ptc', 'ajax_pt_hms_create_new_order');
add_action('wp_ajax_create_bulk_order_to_ptc', 'ajax_pt_hms_create_new_order_bulk');
add_action('wp_ajax_get_wc_order', 'ajax_pt_wc_order_details');
add_action('wp_ajax_get_wc_order_bulk', 'ajax_pt_wc_order_details_bulk');

$orderEventsStatusMap = [
    'order.created' => 'Order_Created',
    'order.updated' => 'Order_Updated',
    'order.pickup-requested' => 'Pickup_Requested',
    'order.assigned-for-pickup' => 'Assigned_for_Pickup',
    'order.picked' => 'Picked',
    'order.pickup-failed' => 'Pickup_Failed',
    'order.pickup-cancelled' => 'Pickup_Cancelled',
    'order.at-the-sorting-hub' => 'At_the_Sorting_HUB',
    'order.in-transit' => 'In_Transit',
    'order.received-at-last-mile-hub' => 'Received_at_Last_Mile_HUB',
    'order.assigned-for-delivery' => 'Assigned_for_Delivery',
    'order.delivered' => 'Delivered',
    'order.partial-delivery' => 'Partial_Delivery',
    'order.returned' => 'Return',
    'order.delivery-failed' => 'Delivery_Failed',
    'order.on-hold' => 'On_Hold',
    'order.paid-return' => 'paid_return',
    'order.exchanged' => 'exchange',
    'order.paid' => 'Payment_Invoice',
];

function ptc_order_list_column_values_callback($value, $column_name, $post_meta)
{
    $value = $post_meta[$column_name] ?? $value;
    return apply_filters('ptc_order_list_column_value_' . $column_name, $value);
}

function ptc_order_list_columns($columns = [])
{
    return apply_filters('custom_table_columns', [
            'order_number' => __('Order', 'pathao_text_domain'),
            'date' => __('Date', 'pathao_text_domain'),
            'status' => __('Status', 'pathao_text_domain'),
            'total' => __('Total', 'pathao_text_domain'),
            'pathao' => __('Pathao Courier', 'pathao_text_domain'),
            'pathao_status' => __('Pathao Courier Status', 'pathao_text_domain'),
            'pathao_delivery_fee' => __('Pathao Courier Delivery Fee', 'pathao_text_domain'),

        ] + $columns);
}

function pt_hms_ajax_get_stores()
{
    if (!current_user_can('edit_shop_orders')) { wp_send_json_error('Permission denied', 403); }
    $stores = pt_hms_get_stores();
    wp_send_json_success($stores);
}

function pt_hms_ajax_get_cities()
{
    if (!current_user_can('edit_shop_orders')) { wp_send_json_error('Permission denied', 403); }
    $cities = pt_hms_get_cities();
    wp_send_json_success($cities);
}

function pt_hms_ajax_get_zones()
{
    if (!current_user_can('edit_shop_orders')) { wp_send_json_error('Permission denied', 403); }
    if (isset($_POST['city_id'])) {
        $city_id = intval($_POST['city_id']);
        $zones = pt_hms_get_zones($city_id);
        wp_send_json_success($zones);
    } else {
        wp_send_json_error('Missing city_id parameter.');
    }
}

/**
 * @return void
 */
function pt_hms_ajax_get_areas()
{
    if (!current_user_can('edit_shop_orders')) { wp_send_json_error('Permission denied', 403); }
    if (isset($_POST['zone_id'])) {
        $zone_id = intval($_POST['zone_id']);
        $areas = pt_hms_get_areas($zone_id);
        wp_send_json_success($areas);
    } else {
        wp_send_json_error('Missing zone_id parameter.');
    }
}

function ajax_pt_hms_create_new_order()
{
    if (!current_user_can('edit_shop_orders')) { wp_send_json_error('Permission denied', 403); }
    $key = 'ptc_consignment_id';
    // Check nonce for security
    $nonce = wp_verify_nonce( $_SERVER['HTTP_X_WPTC_NONCE'] ?? '', 'wp_rest', false );

    if(!$nonce){

        wp_send_json_error([
            'error' => 'validation_failed',
            'message' => 'nonce mismatch'
            ], 403);
    }

    // sanitize input fields
    $orderData = array_map(function ($value) {
        return sanitize_text_field(trim((string)$value));
    }, $_POST['order_data'] ?? []);

    $orderId = trim($orderData['merchant_order_id'] ?? '');

    // check order already have the consignment id
    if (get_post_meta($orderId, $key, true)) {
        wp_send_json_error([
            'error' => 'validation_failed',
            'message' => 'Order already have a consignment id'
            ], 403);
    }

    $order = wc_get_order($orderId);

    if (!$order) {
        wp_send_json_error('no_order', 'No order found', 404);
    }

    // Call function to create a new order
    $response = pt_hms_create_new_order($orderData);

    if (is_wp_error($response)) {
        wp_send_json_error($response->get_error_message(), $response->get_error_code());
    }

    // add consignment_id to order meta
    update_post_meta($orderId, 'ptc_consignment_id', $response['data']['consignment_id']);
    update_post_meta($orderId, 'ptc_status', 'pending');
    update_post_meta($orderId, 'ptc_delivery_fee', $response['data']['delivery_fee']);

    // Send the response back to JavaScript
    wp_send_json($response);
}

function ajax_pt_hms_create_new_order_bulk()
{
    if (!current_user_can('edit_shop_orders')) { wp_send_json_error('Permission denied', 403); }
    // Check nonce for security
    $nonce = wp_verify_nonce( $_SERVER['HTTP_X_WPTC_NONCE'] ?? '', 'wp_rest', false );

    if(!$nonce){

        wp_send_json_error([
            'error' => 'validation_failed',
            'message' => 'nonce mismatch'
        ], 403);
    }


    // sanitize input fields
    $orderData = array_map(function ($order) {

        if (!is_array($order)) {
            wp_send_json_error("Invalid Data", 403);
        }
        return makeDto($order);

    }, $_POST['orders'] ?? []);

    // Call function to create a new order
    $response = pt_hms_create_new_order_bulk($orderData);

    if (is_wp_error($response)) {
        wp_send_json_error($response->get_error_message(), $response->get_error_code());
    } else {
        foreach ($orderData as $order) {
            $orderId = $order['merchant_order_id'];
            update_post_meta($orderId, 'ptc_status', 'pending');
            update_post_meta($orderId, 'ptc_consignment_id', PTC_EMPTY_FLAG);
        }
    }

    // Send the response back to JavaScript
    wp_send_json($response);
}

function ajax_pt_wc_order_details()
{
    if (!current_user_can('edit_shop_orders')) { wp_send_json_error('Permission denied', 403); }
    
    $orderId =  (int)$_POST['order_id'] ?? null;

    if (!$orderId) {
        wp_send_json_error('no_order_id', 'No order id found', 404);
    }

    $order = wc_get_order($orderId);

    if (!$order) {
        wp_send_json_error('no_order', 'No order found', 404);
    }

    $orderData = getPtOrderData($order);

    wp_send_json_success($orderData);
}

function ajax_pt_wc_order_details_bulk()
{
    if (!current_user_can('edit_shop_orders')) { wp_send_json_error('Permission denied', 403); }

    $orderIds =  $_POST['order_id'] ?? null;

    if (!$orderIds) {
        wp_send_json_error('no_order_id', 'No order id found', 404);
    }

    $orderIds = explode(',', $orderIds);

    $orderData = [];
    foreach ($orderIds as $orderId) {
        $order = wc_get_order($orderId);

        if (!$order) {
            continue;
        }

        if (metadata_exists('post', $order->get_id(), 'ptc_consignment_id')) {
            continue;
        }

        $orderData[] = getPtOrderData($order);
    }

    wp_send_json_success($orderData);
}

/**
 * @param bool|WC_Order|WC_Order_Refund $order
 * @return array
 */
function getPtOrderData(bool|WC_Order|WC_Order_Refund $order): array
{
    $orderData = $order->get_data();
    $orderItems = 0;
    $totalWeight = 0;
    
    // --- BUNDLE LOGIC START ---
    
    // 1. Identify Bundle Parents
    $parent_lookup = []; // [ ItemID => SKU, ProductID => SKU ]
    $all_items = $order->get_items();
    
    foreach ($all_items as $item_id => $item) {
        $product = $item->get_product();
        if (!$product) continue;
        
        if ($product->get_type() === 'woosb') {
            $sku = $product->get_sku() ? $product->get_sku() : $product->get_name(); 
            // Map both Item ID and Product ID to this SKU for loose matching
            $parent_lookup[$item_id] = $sku;
            $parent_lookup[$product->get_id()] = $sku; 
        }
    }
    
    $processed_items = [];
    $bundle_groups = []; // parent_sku => [ strings... ]
    $loose_items = [];   // [ strings... ]
    
    // 2. Process Items
    foreach ($all_items as $item_id => $item) {
        $product = $item->get_product();
        if (!$product) continue;
        
        // --- Item Data Construction ---
        $quantity = $item->get_quantity();
        $weight = (float)$product->get_weight();
        $is_bundle_parent = ($product->get_type() === 'woosb');

        // IF Bundle Parent: Set Quantity to 0 for Pathao (so it shows but doesn't count)
        $report_quantity = $is_bundle_parent ? 0 : $quantity;

        // Only add to Total Weight/Count if NOT a bundle parent
        if ( ! $is_bundle_parent ) {
            $totalWeight += $weight;
            $orderItems += $quantity;
        }

        $processed_items[] = [
            'name' => $item->get_name(),
            'sku' => $product->get_sku(),
            'quantity' => $report_quantity, // Send 0 for bundle parent
            'weight' => $totalWeight, 
            'price' => $item->get_total(),
            'product_id' => $item->get_product_id(),
            'variation_id' => $item->get_variation_id(),
            'image' => wp_get_attachment_image_src($product->get_image_id(), 'thumbnail')[0] ?? null,
            'product_url' => $product->get_permalink(),
        ];
        
        // --- Note String Construction ---
        // We only add children and loose items to the note list
        if ( ! $is_bundle_parent ) {
            $sku = $product->get_sku() ? $product->get_sku() : $product->get_name();
            $item_str = $sku . ' x' . $quantity;
            
            // Check if this item belongs to a bundle
            $parent_ref_id = $item->get_meta('_woosb_parent_id');
            
            if ($parent_ref_id && isset($parent_lookup[$parent_ref_id])) {
                $parent_sku = $parent_lookup[$parent_ref_id];
                $bundle_groups[$parent_sku][] = $item_str;
            } else {
                $loose_items[] = $item_str;
            }
        }
    }
    
    $orderData['items'] = $processed_items;
    
    // 3. Construct Note String
    $note_parts = [];
    
    // Add Bundles first: Just the children strings
    foreach ($bundle_groups as $parent_sku => $children) {
        $note_parts[] = implode(', ', $children);
    }
    
    // Add Loose items: "SKU x1, SKU x2"
    if (!empty($loose_items)) {
        $note_parts[] = implode(', ', $loose_items);
    }
    
    $generated_note = implode(', ', $note_parts);
    
    // --- BUNDLE LOGIC END ---

    $orderData['billing']['full_name'] = $order->get_formatted_billing_full_name();
    $orderData['billing']['phone'] = $order->get_billing_phone();

    $orderData['billing']['wc_state'] = $order->get_billing_state();
    $orderData['billing']['wc_city'] = $order->get_billing_city();
    $orderData['billing']['wc_address_1'] = $order->get_billing_address_1();
    $orderData['billing']['wc_address_2'] = $order->get_billing_address_2();

    $orderData['shipping']['wc_state'] = $order->get_shipping_state();
    $orderData['shipping']['wc_city'] = $order->get_shipping_city();
    $orderData['shipping']['wc_address_1'] = $order->get_shipping_address_1();
    $orderData['shipping']['wc_address_2'] = $order->get_shipping_address_2();

    $orderData['total_items'] = $orderItems;
    $orderData['total_weight'] = $totalWeight;
    $orderData['payment_date'] = $order->get_date_paid();
    
    // Add explicit payment method for COD detection
    $orderData['payment_method_id'] = $order->get_payment_method();
    $orderData['is_cod'] = ($order->get_payment_method() === 'cod');
    
    // EXPLICIT FIELD: Pathao Note (Just the items string)
    $orderData['pathao_note'] = $generated_note;

    // EXPLICIT FIELD: Special Instruction (Customer Note + formatted items)
    $customer_note = $order->get_customer_note();
    if ( !empty($customer_note) ) {
        $orderData['ptc_special_instruction'] = $customer_note . "\n\nItems: " . $generated_note;
    } else {
        $orderData['ptc_special_instruction'] = "Items: " . $generated_note;
    }
    
    // Keep 'customer_note' clean for reference if needed
    $orderData['customer_note'] = $customer_note;

    return $orderData;
}

add_action('rest_api_init', 'register_custom_endpoint');

function register_custom_endpoint() {
    register_rest_route('ptc/v1', '/webhook', array(
        'methods' => 'POST',
        'callback' => 'ptc_webhook_handler',
        'permission_callback' => function ($request) {

            if (isset($_SERVER['HTTP_X_PATHAO_SIGNATURE'])) {
                $client_secret = $_SERVER['HTTP_X_PATHAO_SIGNATURE'];
                $secret = get_option('pt_hms_settings')['webhook_secret'] ?? null;

                if (!$secret || !hash_equals($secret, $client_secret)) {
                    return false;
                }

                return true;
            }
            return false;
        },
    ));
}

function ptc_webhook_handler($data) {

    $event = $data['event'];

    if ($event == 'webhook_integration') {
        return webhookResponse('Successfully accepted webhook_integration', 202);
    }

    $orderId = $data['merchant_order_id'] ?? null;
    $status = $data['order_status'] ?? null;
    $event = $data['event'] ?? null;
    $deliveryFee = $data['delivery_fee'] ?? null;
    $consignmentID = $data['consignment_id'] ?? null;

    if (!$status) {
        global $orderEventsStatusMap;
        $status = $orderEventsStatusMap[$event] ?? null;
    }

    $order = wc_get_order($orderId);

    if (!$order) {
        wp_send_json_error('no_order', 'No order found', 404);
    }

    if ($status) {
        update_post_meta($orderId, 'ptc_status', $status);
    }

    if ($deliveryFee) {
        update_post_meta($orderId, 'ptc_delivery_fee', $deliveryFee);
    }

    if ($consignmentID) {
        update_post_meta($orderId, 'ptc_consignment_id', $consignmentID);
    }

    return webhookResponse('Order status updated', 202);
}

/**
 * @return WP_Error|WP_HTTP_Response|WP_REST_Response
 */
function webhookResponse($message, $statusCode = 200)
{
    $response = rest_ensure_response(array(
        'status' => $statusCode,
        'message' => $message,
        'data' => null
    ));

    $response->set_status($statusCode);
    $response->header('X-Pathao-Merchant-Webhook-Integration-Secret', 'f3992ecc-59da-4cbe-a049-a13da2018d51');
    return $response;
}


/**
 * Cache remember helper – persistent cache if available,
 * fallback to transients otherwise.
 *
 * @param string   $key
 * @param int      $ttl     Seconds to store the cache.
 * @param callable $callback Function that returns the value to cache.
 *
 * @return mixed
 */
function pathaoCacheRemember( $key, $ttl, $callback ) {

    $cache_group = PTC_CACHE_GROUP;

    // Check if persistent object cache is available
    if ( wp_using_ext_object_cache() ) {

        // Try object cache
        $value = wp_cache_get( $key, $cache_group );

        if ( false !== $value ) {
            return $value;
        }

        // Cache miss → generate value
        $value = call_user_func( $callback );

        if (!$value) {
            return false;
        }

        // Save in object cache
        wp_cache_set( $key, $value, $cache_group, $ttl );

        return $value;
    }

    // Fallback to transients
    $transient_key = PTC_CACHE_GROUP . $key;

    $value = get_transient( $transient_key );

    if ( false !== $value ) {
        return $value;
    }

    // Cache miss → generate value
    $value = call_user_func( $callback );

    if (!$value) {
        return false;
    }

    // Save in transient cache
    set_transient( $transient_key, $value, $ttl );

    return $value;
}
