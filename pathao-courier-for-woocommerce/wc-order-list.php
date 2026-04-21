<?php
// Hook for adding admin columns and populating them
add_action('init', 'initialize_admin_columns');

add_filter('woocommerce_get_wp_query_args', function ($wp_query_args, $query_vars) {
    if (isset($query_vars['meta_query'])) {
        $meta_query = $wp_query_args['meta_query'] ?? [];
        $wp_query_args['meta_query'] = array_merge($meta_query, $query_vars['meta_query']);
    }
    return $wp_query_args;
}, 10, 2);

function initialize_admin_columns()
{
    add_filter('manage_edit-shop_order_columns', 'ptc_add_column_to_order_list');
    add_action('manage_shop_order_posts_custom_column', 'ptc_populate_store_column', 10, 2);

    add_filter('woocommerce_shop_order_list_table_columns', 'ptc_add_column_to_order_list'); // new woocommerce orders table
    add_action('woocommerce_shop_order_list_table_custom_column', 'ptc_populate_store_column_for_orders_table', 10, 2); // new woocommerce orders table
}

function ptc_add_column_to_order_list($columns)
{
    $columns['pathao'] = __('Pathao Courier', 'pathao_text_domain');
    $columns['pathao_status'] = __('Pathao Courier Status', 'pathao_text_domain');
    $columns['pathao_delivery_fee'] = __('Pathao Courier Delivery Fee', 'pathao_text_domain');
    return $columns;
}

function ptc_populate_store_column_for_orders_table($column, $order)
{
    ptc_populate_store_column($column, $order->get_id());
}


function ptc_populate_store_column($column, $post_id)
{
    if ($column === 'pathao') {
        $order = wc_get_order($post_id);
        echo ptc_render_store_modal_button($post_id);
    }

    if ($column === 'pathao_status') {
        $status = get_post_meta($post_id, 'ptc_status', true);
        echo sprintf('<span id="%s"> %s </span>', esc_attr($post_id), esc_html(ucfirst($status)));
    }

    if ($column === 'pathao_delivery_fee') {
        $status = get_post_meta($post_id, 'ptc_delivery_fee', true);
        echo sprintf('<span id="ptc_delivery_fee-%s"> %s </span>', esc_attr($post_id), esc_html(ucfirst($status)));
    }
}

function ptc_render_store_modal_button($post_id)
{
    $consignmentId = get_post_meta($post_id, 'ptc_consignment_id', true);

    $button = sprintf('<button class="ptc-open-modal-button" data-order-id="%s">%s</button>', $post_id, __('Send with Pathao', 'pathao_text_domain'));

    if ($consignmentId) {

        if ($consignmentId !== PTC_EMPTY_FLAG) {
            return sprintf('<a href="%s" class="order-view" target="_blank">
                                    %s
                              </a>',
                get_ptc_merchant_panel_base_url() . '/courier/orders/' . $consignmentId,
                $consignmentId
            );
        }
        else {
            return '---';
        }


    }

    return sprintf('<span class="ptc-assign-area">' . $button . '</span>', $post_id);
}

function render_form_group($label, $input, $formGroupClass = '')
{

    $id = strtolower(str_replace(' ', '-', $label));

    return sprintf('
        <div class="form-group %3$s">
            <label for="%1$s">
                %1$s:
            </label>
            <div class="form-input">
                %2$s
                <span id="%4$s" class="pt-field-error-message">error message</span>
            </div>
            
        </div>', $label, $input, $formGroupClass, "{$id}-error");
}


function ptc_render_store_modal_content()
{
    if (!ptc_is_plugin_screen()) {
        return;
    }

    $nameForm = render_form_group('Name', '<input type="text" id="ptc_wc_order_name" name="name" value="">');
    $phoneForm = render_form_group('Phone', '<input type="text" id="ptc_wc_order_phone" name="phone" value="">');
    $SecondaryPhoneForm = render_form_group('Secondary Phone', '<input type="text" id="ptc_wc_order_secondary_phone" name="secondary_phone" value="">');

    $orderNumber = render_form_group('Order Number', '<input type="text" id="ptc_wc_order_number" name="order_number" value="" readonly>');
    $priceForm = render_form_group('Collectable Amount', '<input type="text" id="ptc_wc_order_price" name="ptc_wc_order_price">');
    $weightForm = render_form_group('Weight', '<input type="text" id="ptc_wc_order_weight" name="ptc_wc_order_weight" value="0.5">');
    $quantityForm = render_form_group('Quantity', '<input type="number" disabled id="ptc_wc_order_quantity" name="ptc_wc_order_quantity">');
    $addressForm = render_form_group('Address', '<textarea id="ptc_wc_shipping_address" name="address"></textarea>');

    $storeForm = render_form_group('Store', '<select id="store" required name="store"><option>Select store</option></select>');
    $citiesForm = render_form_group('City', '<select id="city" name="city"><option>Select city</option></select>', 'ptc-field-hub-selection');
    $zoneForm = render_form_group('Zone', '<select id="zone" name="zone"><option>Select zone</option></select>', 'ptc-field-hub-selection');
    $areaForm = render_form_group('Area', '<select id="area" name="area"><option>Select area</option></select>', 'ptc-field-hub-selection');

    $deliveryType = render_form_group('Delivery Type', '
            <select id="ptc_wc_delivery_type" name="ptc_wc_delivery_type">
                 <option value="48" selected>Normal Delivery</option>
                 <option value="12">On Demand</option>
                 <option value="24">Express Delivery</option>
            </select>
    ');

    $itemType = render_form_group('Item Type', '
            <select id="ptc_wc_item_type" name="ptc_wc_item_type">
                 <option value="2" selected>Parcel</option>
                 <option value="1">Document</option>
                 <option value="3">Fragile</option>
            </select>
    ');

    $itemDescription = render_form_group('Note', '<textarea id="ptc_wc_item_description" name="item_description"></textarea>');
    $specialInstruction = render_form_group('Special Instruction', '<textarea id="ptc_wc_special_instruction" name="special_instruction"></textarea>');


    echo '
    <div id="ptc-custom-modal" class="ptc-modal-overlay" style="display:none;">
        <div class="ptc-modal-container">
            <!-- Header -->
            <div class="ptc-modal-header">
                <div class="ptc-modal-logo">
                    <img src="' . PTC_PLUGIN_URL . 'assets/images/courier-logo.svg' . '" alt="Pathao Courier" height="30">
                    <span class="ptc-modal-title">Send with Pathao</span>
                </div>
                <button type="button" id="ptc-close-modal" class="ptc-modal-close">&times;</button>
            </div>
            
            <!-- Order Summary Bar -->
            <div class="ptc-order-summary">
                <div class="ptc-summary-item">
                    <span class="ptc-summary-label">Order #</span>
                    <span id="ptc_wc_order_number_display" class="ptc-summary-value">-</span>
                    <input type="hidden" id="ptc_wc_order_number" name="order_number" value="">
                </div>
                <div class="ptc-summary-item">
                    <span class="ptc-summary-label">Total</span>
                    <span id="ptc_wc_order_total_price" class="ptc-summary-value ptc-highlight">-</span>
                </div>
                <div class="ptc-summary-item">
                    <span class="ptc-summary-label">Payment</span>
                    <span id="ptc_wc_order_payment_status" class="ptc-summary-value">-</span>
                </div>
                <div class="ptc-summary-item">
                    <span class="ptc-summary-label">Items</span>
                    <span id="ptc_wc_total_order_items" class="ptc-summary-value">-</span>
                </div>
            </div>
            
            <!-- Loading Indicator -->
            <img src="' . PTC_PLUGIN_URL . 'assets/images/loading.gif' . '" id="ptc-loading-img" alt="Loading" class="ptc-loading-img" style="display:none;">
            
            <!-- Order Items Display with Images -->
            <div class="ptc-order-items-container">
                <div class="ptc-order-items-title">Order Items:</div>
                <div id="ptc_wc_order_items_display" class="ptc-order-items-list"></div>
            </div>
            
            <!-- Hidden list for compatibility -->
            <ul id="ptc_wc_order_items" style="display:none;"></ul>
            
            <!-- Form Content -->
            <div class="ptc-modal-body">
                <!-- Section: Recipient Info -->
                <div class="ptc-form-section">
                    <h4 class="ptc-section-title">👤 Recipient Information</h4>
                    <div class="ptc-form-grid ptc-grid-3">
                        ' . $nameForm . '
                        ' . $phoneForm . '
                        ' . $SecondaryPhoneForm . '
                    </div>
                </div>
                
                <!-- Section: Parcel Details -->
                <div class="ptc-form-section">
                    <h4 class="ptc-section-title">📦 Parcel Details</h4>
                    <div class="ptc-form-grid ptc-grid-4">
                        ' . $priceForm . '
                        ' . $weightForm . '
                        ' . $quantityForm . '
                        ' . $storeForm . '
                    </div>
                </div>
                
                <!-- Section: Location -->
                <div class="ptc-form-section">
                    <h4 class="ptc-section-title">📍 Delivery Location</h4>
                    <div class="ptc-form-grid ptc-grid-3">
                        ' . $citiesForm . '
                        ' . $zoneForm . '
                        ' . $areaForm . '
                    </div>
                    <div class="ptc-form-grid ptc-grid-1">
                        ' . $addressForm . '
                    </div>
                </div>
                
                <!-- Section: Delivery Options & Notes -->
                <div class="ptc-form-section">
                    <h4 class="ptc-section-title">🚚 Delivery Options</h4>
                    <div class="ptc-form-grid ptc-grid-2">
                        ' . $deliveryType . '
                        ' . $itemType . '
                    </div>
                     <div class="ptc-form-grid ptc-grid-2">
                        ' . $itemDescription . '
                        ' . $specialInstruction . '
                    </div>
                </div>
            </div>
            
            <!-- Footer -->
            <div class="ptc-modal-footer">
                <button type="button" id="ptc-close-modal-btn" class="ptc-btn ptc-btn-secondary">Cancel</button>
                <button type="button" id="ptc-submit-button" class="ptc-btn ptc-btn-primary">🚚 Confirm</button>
            </div>
        </div>
    </div>';
}

add_action('admin_enqueue_scripts', 'ptc_render_store_modal_content');

function ptc_render_bulk_modal_content()
{
    if (!ptc_is_plugin_screen()) {
        return;
    }

    echo
        '<div id="ptc-bulk-modal-overlay" class="ptc-modal-overlay" style="display:none;">
            <div class="ptc-modal-container ptc-modal-bulk-order">
                <!-- Header (matching single order modal) -->
                <div class="ptc-modal-header">
                    <div class="ptc-modal-logo">
                        <img src="' . PTC_PLUGIN_URL . 'assets/images/courier-logo.svg' . '" alt="Pathao Courier" height="32">
                        <span class="ptc-modal-title">Bulk Send with Pathao</span>
                    </div>
                    <button type="button" id="ptc-bulk-close-modal" class="ptc-modal-close">&times;</button>
                </div>
                
                <!-- Loading Indicator -->
                <img src="' . PTC_PLUGIN_URL . 'assets/images/loading.gif' . '" id="ptc-loading-img"
                     alt="Loading" class="ptc-loading-img" style="display: none;">
                
                <!-- Preload Container -->
                <div id="ptc-bulk-preload-container" class="ptc-bulk-preload-section" style="display: none;">
                    <div class="ptc-preload-message">
                        <span class="dashicons dashicons-warning" style="color: #f59e0b; font-size: 24px;"></span>
                        <p>City, Zone, and Area data is required. Please preload it to continue.</p>
                    </div>
                    <button type="button" id="ptc-bulk-preload-btn" class="ptc-btn ptc-btn-primary">
                        <span class="dashicons dashicons-database-import"></span>
                        Preload City, Zone & Area
                    </button>
                    
                    <div id="ptc-bulk-preload-progress" class="ptc-progress-container" style="display: none;">
                        <div class="ptc-progress-header">
                            <span id="ptc-bulk-preload-status">Starting...</span>
                            <span id="ptc-bulk-preload-percent" class="ptc-progress-percent">0%</span>
                        </div>
                        <div class="pathao-progress">
                            <div id="ptc-bulk-preload-bar" class="pathao-progress-bar" style="width: 0%;"></div>
                        </div>
                    </div>
                </div>
                
                <!-- Table Container -->
                <div class="ptc-modal-body ptc-bulk-body">
                    <div id="hot-container" class="ptc-hot-container"></div>
                    <ul id="ptc-response-list" class="ptc-response-list"></ul>
                </div>
                
                <!-- Footer -->
                <div class="ptc-modal-footer" id="ptc-modal-footer">
                    <button type="button" id="modal-cancel" class="ptc-btn ptc-btn-secondary">Cancel</button>
                    <button type="button" id="modal-confirm" class="ptc-btn ptc-btn-primary">🚚 Confirm & Send</button>
                </div>
            </div>
        </div>';
}

add_action('admin_enqueue_scripts', 'ptc_render_bulk_modal_content');