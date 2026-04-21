jQuery(document).ready(function ($) {

    // Create notification container if it doesn't exist
    if ($('#ptc-notification-container').length === 0) {
        $('body').append('<div id="ptc-notification-container" class="ptc-notification-container"></div>');
    }

    // Slide notification helper function
    window.showPtcNotification = function (message, type = 'success', title = null) {
        const container = $('#ptc-notification-container');
        const icon = type === 'success' ? '✓' : '✕';
        const defaultTitle = type === 'success' ? 'Success!' : 'Error';

        const notification = $(`
            <div class="ptc-notification ptc-notification-${type}">
                <span class="ptc-notification-icon">${icon}</span>
                <div class="ptc-notification-content">
                    <div class="ptc-notification-title">${title || defaultTitle}</div>
                    <div class="ptc-notification-message">${message}</div>
                </div>
                <button class="ptc-notification-close">&times;</button>
            </div>
        `);

        container.append(notification);

        // Close button
        notification.find('.ptc-notification-close').on('click', function () {
            notification.addClass('hide');
            setTimeout(() => notification.remove(), 300);
        });

        // Auto-hide after 5 seconds
        setTimeout(() => {
            notification.addClass('hide');
            setTimeout(() => notification.remove(), 300);
        }, 5000);
    };

    let orderData = {};
    const nameInput = $('#ptc_wc_order_name');
    const phoneInput = $('#ptc_wc_order_phone');
    const shippingAddressInput = $('#ptc_wc_shipping_address');
    const totalPriceDom = $('#ptc_wc_order_total_price');
    const totalPriceInput = $('#ptc_wc_order_price');
    const totalWeightInput = $('#ptc_wc_order_weight');
    const totalQuantityInput = $('#ptc_wc_order_quantity');
    const orderItemsDom = $('#ptc_wc_order_items');
    const orderItemsDisplayDom = $('#ptc_wc_order_items_display');
    const orderTotalItemsDom = $('#ptc_wc_total_order_items');
    const ptcModal = $('#ptc-custom-modal');
    const hubSelection = $('.ptc-field-hub-selection');
    const secondaryPhoneInput = $('#ptc_wc_order_secondary_phone');
    const cityInput = $('#city');
    const zoneInput = $('#zone');
    const areaInput = $('#area');
    const itemDescriptionInput = $('#ptc_wc_item_description');
    const specialInstructionInput = $('#ptc_wc_special_instruction');
    const storeIdInput = $('#store');
    const deliveryTypeInput = $('#ptc_wc_delivery_type');
    const itemTypeInput = $('#ptc_wc_item_type');
    const loading = $("#ptc-loading-img");

    $('.ptc-open-modal-button').on('click', async function (e) {
        e.preventDefault();
        //hubSelection.hide();
        var orderID = $(this).data('order-id');
        $('#ptc_wc_order_number').val(orderID);  // Set the Order ID in a hidden field
        $('#ptc_wc_order_number_display').text(orderID);  // Set display for new modal
        ptcModal.show();
        clearModalData();
        clearErrorMessages()
        await getOrderInfoAndPopulateModalData(orderID);
    });

    // Close button click - hide the modal (support both old and new modal close buttons)
    $('.close, #ptc-close-modal, #ptc-close-modal-btn').on('click', function () {
        ptcModal.hide();
        orderData = {};
    });

    // Close the modal if clicked outside the modal content (overlay click)
    ptcModal.on('click', function (e) {
        // Only close if clicking the overlay itself, not the modal container
        if ($(e.target).is('#ptc-custom-modal') || $(e.target).is('.ptc-modal-overlay')) {
            ptcModal.hide();
            orderData = {};
        }
    });

    let getOrderInfoAndPopulateModalData = async function (orderID) {
        loading.fadeIn()
        $.post(ajaxurl, {
            action: 'get_wc_order',
            order_id: orderID
        }, async function (response) {
            orderData = response.data;
            await populateModalData();
            loading.fadeOut()
        });
    }

    let populateModalData = async function () {
        if (orderData) {
            // Try to load from storage first
            LocationDataManager.loadFromStorage();

            // Build address in correct order: Street Address > House > Area > Zone > City
            // Get the source (shipping or billing)
            const source = orderData?.shipping?.address_1 ? orderData.shipping : orderData.billing;

            let addressParts = [];

            // 1. Street Address (address_1)
            if (source?.address_1) {
                addressParts.push(source.address_1);
            }

            // 2. House/Apartment (address_2) - if entered
            if (source?.address_2) {
                addressParts.push(source.address_2);
            }

            // 3. Area Name
            if (source?.area_name) {
                addressParts.push(source.area_name);
            }

            // 4. Zone Name
            if (source?.zone_name) {
                addressParts.push(source.zone_name);
            }

            // 5. City Name
            if (source?.city_name) {
                addressParts.push(source.city_name);
            }

            const address = addressParts.join(', ');

            nameInput.val(orderData?.billing?.full_name);
            phoneInput.val(orderData?.billing?.phone);
            shippingAddressInput.val(address);

            totalPriceDom.html(`${orderData.total} ${orderData.currency}`);

            // COD Logic: Only collect money if payment method is Cash on Delivery
            // For all other payment methods (SSLCommerz, Bkash, Cards, etc.), collectable amount is 0
            if (orderData.is_cod === true || orderData.payment_method_id === 'cod') {
                // COD order - customer needs to pay on delivery
                totalPriceInput.val(orderData.total);
                $('#ptc_wc_order_payment_status').html('<span style="color:#b45309; font-weight:600;">Cash on Delivery</span>');
            } else {
                // Already paid online (SSLCommerz, Bkash, Cards, etc.)
                totalPriceInput.val(0);
                $('#ptc_wc_order_payment_status').html('<span style="color:#15803d; font-weight:600;">Paid Online</span>');
            }

            totalWeightInput.val(orderData.total_weight ? orderData.total_weight : 0.5);
            totalQuantityInput.val(orderData.total_items);

            let orderItems = '';
            let orderItemsDisplay = '';

            orderData?.items?.forEach(function (item) {
                orderItems += `
                <li> 
                    <img width="40px" src="${item.image}" /> 
                    ${item.name}, 
                    Price: ${item.price} ${orderData.currency}, 
                    Quantity: ${item.quantity}  
                    <a href="${item.product_url}">Detail</a>
                </li>`;

                // New visual order items display
                orderItemsDisplay += `
                <div class="ptc-order-item">
                    <img class="ptc-order-item-image" src="${item.image}" alt="${item.name}" />
                    <div class="ptc-order-item-details">
                        <div class="ptc-order-item-name">${item.name}</div>
                        <div class="ptc-order-item-meta">Price: ${item.price} ${orderData.currency}, Qty: ${item.quantity}</div>
                    </div>
                    <a href="${item.product_url}" class="ptc-order-item-link" target="_blank">Detail</a>
                </div>`;
            });

            orderTotalItemsDom.html(orderData?.total_items);
            orderItemsDom.html(orderItems);
            orderItemsDisplayDom.html(orderItemsDisplay);

            const addressSource = orderData?.shipping?.wc_address_1 ? orderData.shipping : orderData.billing;
            await populateCityZoneArea(addressSource);
            await populateStores();

            // Autofill item description with SKU x quantity, comma-separated
            const productDescriptions = orderData.pathao_note || (orderData?.items?.map(item => `${item.sku || item.name} x${item.quantity}`).join(', ') || '');
            itemDescriptionInput.val(productDescriptions);

            // Autofill special instruction with API field (or fallback to customer note)
            if (orderData.ptc_special_instruction) {
                specialInstructionInput.val(orderData.ptc_special_instruction);
            } else if (orderData?.customer_note) {
                specialInstructionInput.val(orderData.customer_note);
            }
        }
    }

    let clearModalData = function () {
        nameInput.val('');
        phoneInput.val('');
        shippingAddressInput.val('');
        totalPriceDom.html('');
        orderItemsDom.html('');
        orderItemsDisplayDom.html('');
        orderTotalItemsDom.html('');
        totalPriceInput.val('');
        totalWeightInput.val('');
        totalQuantityInput.val('');
        secondaryPhoneInput.val('');
        cityInput.val('');
        zoneInput.val('');
        areaInput.val('');
        itemDescriptionInput.val('');
        specialInstructionInput.val('');
        storeIdInput.val('');
        deliveryTypeInput.val('48');
        itemTypeInput.val('2');
    }

    $('#ptc-submit-button').on('click', function (event) {

        let orderId = $('#ptc_wc_order_number').val();
        const orderData = {
            merchant_order_id: orderId,
            recipient_name: nameInput.val(),
            recipient_phone: phoneInput.val().replace('+88', ''),
            recipient_secondary_phone: secondaryPhoneInput.val().replace('+88', ''),
            recipient_address: shippingAddressInput.val(),
            recipient_city: +cityInput.val() || 0,
            recipient_zone: +zoneInput.val() || 0,
            recipient_area: +areaInput.val() || 0,
            item_description: itemDescriptionInput.val() || '',
            special_instruction: specialInstructionInput.val() || '',
            amount_to_collect: totalPriceInput.val(),
            store_id: +storeIdInput.val() || 0,
            delivery_type: deliveryTypeInput.val(),
            item_type: itemTypeInput.val(),
            item_quantity: totalQuantityInput.val(),
            item_weight: totalWeightInput.val(),
        };

        $.post({
            url: ajaxurl,
            headers: {
                'X-WPTC-Nonce': ptcSettings.nonce
            },
            data: {
                action: "create_order_to_ptc",
                order_data: orderData
            },
            success: function (response) {
                let consignmentId = response.data?.consignment_id;
                let deliveryFee = response.data?.delivery_fee;

                // Only update the column if we have a valid consignment ID
                if (consignmentId) {
                    $(`[data-order-id="${orderId}"].ptc-open-modal-button`).parent().html(`
                        <a href="${ptcSettings?.merchantPanelBaseUrl}/courier/orders/${consignmentId}" class="order-view" target="_blank">
                          ${consignmentId}
                        </a>
                   `);
                }

                $(`span#${orderId}`).html(`Pending`);
                if (deliveryFee) {
                    $(`span#ptc_delivery_fee-${orderId}`).html(deliveryFee);
                }

                ptcModal.hide();

                // Show success notification
                showPtcNotification(`Order #${orderId} sent to Pathao successfully!`, 'success', 'Order Sent');

            },
            error: function (response) {

                if (response.status === 401) {
                    alert('Unauthorized access. Please reset your token.');
                    return;
                }

                if (
                    'recipient_city' in response?.responseJSON?.data.errors ||
                    'recipient_zone' in response?.responseJSON?.data.errors
                ) {
                    response.responseJSON.data.errors['recipient_address'] = 'Wrong address, please select the correct city and zone instead';

                    //hubSelection.show();
                }

                showErrorMessages(response?.responseJSON?.data.errors);
            }
        });

    });

    function showErrorMessages(errors) {

        const responseFiledMappingWithFieldLabel = {
            'recipient_name': 'name',
            'recipient_address': 'address',
            'recipient_city': 'city',
            'recipient_zone': 'zone',
            'recipient_area': 'area',
            'recipient_phone': 'phone',
            'amount_to_collect': 'collectable-amount',
            'store_id': 'store',
            'delivery_type': 'delivery-type',
            'item_type': 'item-type',
            'item_quantity': 'quantity',
            'item_weight': 'weight',
        };

        if (typeof errors === 'string') {
            alert(errors);
            return;
        }

        for (const [key, value] of Object.entries(errors)) {

            if (responseFiledMappingWithFieldLabel[key]) {
                const errorField = $(`#${responseFiledMappingWithFieldLabel[key]}-error`);
                if (!errorField) {
                    continue;
                }
                errorField.show();
                errorField.html(value);
            }

            $(`#${key}`).next().html(value);
        }
    }

    function clearErrorMessages() {

        const responseFiledMappingWithFieldLabel = {
            'recipient_name': 'name',
            'recipient_address': 'address',
            'recipient_city': 'city',
            'recipient_zone': 'zone',
            'recipient_area': 'area',
            'recipient_phone': 'phone',
            'amount_to_collect': 'collectable-amount',
            'store_id': 'store',
            'delivery_type': 'delivery-type',
            'item_type': 'item-type',
            'item_quantity': 'quantity',
            'item_weight': 'weight',
        };

        for (const [key, value] of Object.entries(responseFiledMappingWithFieldLabel)) {

            const errorField = $(`#${responseFiledMappingWithFieldLabel[key]}-error`);

            if (!errorField) {
                continue;
            }

            errorField.hide();
            errorField.html('');

            $(`#${key}`).next().html('');
        }
    }

    async function populateCityZoneArea(addressSource) {
        const cityDom = $('#city');
        const zoneDom = $('#zone');
        const areaDom = $('#area');

        let searchQuery = [
            addressSource?.wc_city,
            addressSource?.wc_state, 
            addressSource?.wc_address_1, 
            addressSource?.wc_address_2
        ].filter(Boolean).join(' ');

        // Clear stale cache
        try { localStorage.removeItem(LocationDataManager.CACHE_KEY); } catch(e) {}
        LocationDataManager.cities = null;
        LocationDataManager.zones = {};
        LocationDataManager.areas = {};
        LocationDataManager._citiesPromise = null;
        LocationDataManager._zonesPromises = {};
        LocationDataManager._areasPromises = {};

        // Fetch and populate cities
        let cities = [];
        try { cities = await LocationDataManager.getCities() || []; } catch(e) {}

        let selectedCity = null;
        try { selectedCity = searchQuery ? LocationDataManager.findBestMatch(searchQuery, cities, 50) : null; } catch(e) {}

        let cityHtml = '<option value="">Select city</option>';
        cities.forEach(city => {
            const sel = selectedCity && selectedCity.id == city.id ? 'selected' : '';
            cityHtml += `<option ${sel} value="${city.id}">${city.name}</option>`;
        });
        cityDom.html(cityHtml);

        // Fetch and populate zones if city matched
        let zones = [];
        let selectedZone = null;

        if (selectedCity && selectedCity.id) {
            try { zones = await LocationDataManager.getZones(selectedCity.id) || []; } catch(e) {}
            try { selectedZone = searchQuery ? LocationDataManager.findBestMatch(searchQuery, zones, 50) : null; } catch(e) {}

            let zoneHtml = '<option value="">Select Zone</option>';
            zones.forEach(zone => {
                const sel = selectedZone && selectedZone.id == zone.id ? 'selected' : '';
                zoneHtml += `<option ${sel} value="${zone.id}">${zone.name}</option>`;
            });
            zoneDom.html(zoneHtml);
        }

        // Fetch and populate areas if zone matched
        if (selectedZone && selectedZone.id) {
            let areas = [];
            let selectedArea = null;

            try { areas = await LocationDataManager.getAreas(selectedZone.id) || []; } catch(e) {}
            try { selectedArea = searchQuery ? LocationDataManager.findBestMatch(searchQuery, areas, 50) : null; } catch(e) {}

            let areaHtml = '<option value="">Select Area</option>';
            areas.forEach(area => {
                const sel = selectedArea && selectedArea.id == area.id ? 'selected' : '';
                areaHtml += `<option ${sel} value="${area.id}">${area.name}</option>`;
            });
            areaDom.html(areaHtml);
        }

        // Manual zone change → load areas
        zoneDom.off('change').on('change', async function () {
            const zoneId = parseInt($(this).val(), 10);
            if (!zoneId || isNaN(zoneId)) {
                areaDom.html('<option value="">Select Area</option>');
                return;
            }
            areaDom.html('<option value="">Loading areas...</option>');
            try {
                const areaList = await LocationDataManager.getAreas(zoneId) || [];
                let html = '<option value="">Select Area</option>';
                areaList.forEach(a => { html += `<option value="${a.id}">${a.name}</option>`; });
                areaDom.html(html);
            } catch (e) {
                areaDom.html('<option value="">Select Area</option>');
            }
        });

        // Manual city change → load zones
        cityDom.off('change').on('change', async function () {
            const cityId = parseInt($(this).val(), 10);
            areaDom.html('<option value="">Select Area</option>');
            if (!cityId || isNaN(cityId)) {
                zoneDom.html('<option value="">Select Zone</option>');
                return;
            }
            zoneDom.html('<option value="">Loading zones...</option>');
            try {
                const zoneList = await LocationDataManager.getZones(cityId) || [];
                let html = '<option value="">Select Zone</option>';
                zoneList.forEach(z => { html += `<option value="${z.id}">${z.name}</option>`; });
                zoneDom.html(html);
            } catch (e) {
                zoneDom.html('<option value="">Select Zone</option>');
            }
        });
    }

    // Modal Close Handler - Support all close buttons
    $('.close, #ptc-close-modal, #ptc-close-modal-btn').on('click', function () {
        ptcModal.hide();
        orderData = {};
    });

    // Click outside modal to close (new overlay)
    $(document).on('click', '.ptc-modal-overlay', function (e) {
        if (e.target === this) {
            $(this).hide();
            orderData = {};
        }
    });

    async function populateStores() {
        const stores = await LocationDataManager.getStores();
        const defaultStoreId = ptcSettings?.defaultStoreId || 0;

        let options = '<option value="">Select store</option>';
        stores?.forEach(function (store) {
            // Use settings default store, fallback to API is_default_store
            let selected = (store.id == defaultStoreId) || (!defaultStoreId && store.is_default_store) ? 'selected' : '';
            options += `<option ${selected} value="${store.id}">${store.name}</option>`;
        });
        $('#store').html(options);
    }

});



// Preload Button Handler
jQuery(document).ready(function ($) {

    $('#preload-city-zones-btn').on('click', async function () {
        const $btn = $(this);
        const $container = $('#preload-progress-container');
        const $bar = $('#preload-progress-bar');
        const $status = $('#preload-status-text');
        const $percent = $('#preload-percentage');

        if (confirm('This will fetch all city, zone, and area data from the API. This process may take a few minutes. Do you want to continue?')) {
            $btn.prop('disabled', true);
            $container.show();
            $bar.css('width', '0%');
            $status.text('Starting...');
            $percent.text('0%');

            try {
                await LocationDataManager.fetchAllWithProgress((current, total, message) => {
                    const percentage = Math.round((current / total) * 100);
                    $bar.css('width', `${percentage}%`);
                    $status.text(message);
                    $percent.text(`${percentage}%`);
                });

                // Show success toast (using the existing showToast function if available in scope, or fallback)
                // Note: showToast is defined in settings-page.php script block, not here.
                // We can assume the user sees the "Complete!" message.
                alert('Data synchronization complete!');

            } catch (e) {
                console.error(e);
                alert('An error occurred during synchronization.');
                $status.text('Error occurred.');
                $bar.css('background', '#d63638');
            } finally {
                $btn.prop('disabled', false);
                setTimeout(() => {
                    $container.fadeOut();
                }, 3000);
            }
        }
    });
});
