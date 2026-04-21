jQuery(document).ready(function ($) {

    // Failsafe: Load cities if empty
    function checkAndLoadCities() {
        var $city = $('#billing_pathao_city');
        if ($city.length > 0 && $city.children('option').length <= 1) {
            $city.empty().append('<option>Loading Cities...</option>');
            $.post(pathao_ajax.url, { action: 'get_pathao_cities' }, function (response) {
                if (response.success && response.data.length > 0) {
                    $city.empty().append('<option value="">Select City</option>');
                    $.each(response.data, function (i, city) {
                        $city.append('<option value="' + city.city_id + '">' + city.city_name + '</option>');
                    });
                }
            });
        }
    }
    checkAndLoadCities();

    // Helper to force shipping recalculation
    function triggerUpdate() {
        // Force update shipping method
        $('body').trigger('update_checkout', { update_shipping_method: true });
    }

    // City Change
    $(document).on('change', '#billing_pathao_city', function () {
        var city_id = $(this).val();
        var $zone = $('#billing_pathao_zone');
        var $area = $('#billing_pathao_area');

        // Sync city name to hidden inputs
        var cityName = $(this).find('option:selected').text();
        if (cityName && cityName !== 'Select City') {
            // For SSLCommerz & WC Fields
            $('#billing_city').val(cityName);
            $('#shipping_city').val(cityName);

            // For PHP Sync Logic
            $('input[name="billing_pathao_city_name"]').val(cityName);
        } else {
            $('input[name="billing_pathao_city_name"]').val('');
        }

        // Reset Zone/Area names
        $('input[name="billing_pathao_zone_name"]').val('');
        $('input[name="billing_pathao_area_name"]').val('');

        $zone.empty().append('<option>Loading...</option>');
        $area.empty().append('<option>Select Zone First</option>');

        // 1. Trigger Update INSTANTLY
        triggerUpdate();

        $.post(pathao_ajax.url, {
            action: 'get_pathao_zones',
            city_id: city_id
        }, function (response) {
            if (response.success) {
                $zone.empty().append('<option value="">Select Zone</option>');
                $.each(response.data, function (i, zone) {
                    $zone.append('<option value="' + zone.zone_id + '">' + zone.zone_name + '</option>');
                });
            }
        });
    });

    // Zone Change
    $(document).on('change', '#billing_pathao_zone', function () {
        var zone_id = $(this).val();
        var $area = $('#billing_pathao_area');

        // IMPORTANT: Set zone name BEFORE triggering update so shipping calculation gets the zone name
        var zoneName = $(this).find('option:selected').text();
        if (zoneName && zoneName !== 'Select Zone' && zoneName !== 'Loading...') {
            $('input[name="billing_pathao_zone_name"]').val(zoneName);

            // CRITICAL: Also update WC standard city fields to invalidate shipping cache
            // WC uses these for package hash - if they don't change, cached rates are returned
            $('#billing_city').val(zoneName);
            $('#shipping_city').val(zoneName);
        } else {
            $('input[name="billing_pathao_zone_name"]').val('');
        }

        $area.empty().append('<option>Loading...</option>');

        // Trigger Update AFTER zone name is set
        triggerUpdate();

        $.post(pathao_ajax.url, {
            action: 'get_pathao_areas',
            zone_id: zone_id
        }, function (response) {
            if (response.success) {
                $area.empty().append('<option value="">Select Area</option>');
                $.each(response.data, function (i, area) {
                    $area.append('<option value="' + area.area_id + '">' + area.area_name + '</option>');
                });
            }
        });
    });

    // Area Change
    $(document).on('change', '#billing_pathao_area', function () {
        var areaName = $(this).find('option:selected').text();
        if (areaName && areaName !== 'Select Area') {
            $('input[name="billing_pathao_area_name"]').val(areaName);
        }
        triggerUpdate();
    });
});