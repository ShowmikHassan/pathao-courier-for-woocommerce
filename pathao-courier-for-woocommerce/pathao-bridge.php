<?php
function get_base_url($environment = null)
{
    $options = get_option('pt_hms_settings');
    $environment = $environment ?: $options['environment'] ?? 'live';

    return ($environment === 'staging') ? 'https://courier-api-sandbox.pathao.com' : 'https://api-hermes.pathao.com';
}

function get_ptc_merchant_panel_base_url($environment = null)
{
//    $options = get_option('pt_hms_settings');
//    $environment = $environment ?: $options['environment'] ?? 'live';
    return 'https://merchant.pathao.com';
}

function issue_access_token($clientId = null, $clientSecret = null, $environment = null)
{
    // Get settings from WordPress options
    $options = get_option('pt_hms_settings');

    $clientId = ($clientId ?:  $options['client_id']) ?? '';
    $clientSecret = ($clientSecret?: $options['client_secret']) ?? '';

    $base_url = get_base_url($environment) . "/aladdin/api/v1/external/login";

    $response = wp_remote_post($base_url, array(
        'headers' => array(
            'accept' => 'application/json',
            'content-type' => 'application/json'
        ),
        'body' => json_encode(array(
            'client_id' => $clientId,
            'client_secret' => $clientSecret,
        ))
    ));

    if (is_wp_error($response)) {
        return $response->get_error_message();
    }

    $body = wp_remote_retrieve_body($response);

    return json_decode($body, true);
}

function pt_hms_get_token($reset = false)
{
    $token_data = get_option('pt_hms_token_data');

    $needs_new_token = false;

    if ($reset) {
        // Force a fresh token regardless of expiry.
        $needs_new_token = true;
    } elseif ($token_data && time() > $token_data['expires_in']) {
        // Token exists but has expired.
        $needs_new_token = true;
    } elseif (!$token_data) {
        // No token stored at all.
        $needs_new_token = true;
    }

    if ($needs_new_token) {
        // Clear old token first so a failure doesn't leave stale data.
        delete_option('pt_hms_token_data');

        $response = issue_access_token();

        if (is_array($response) && isset($response['access_token'])) {
            $token_data = transformTokenResponse($response);
            update_option('pt_hms_token_data', $token_data);
        } else {
            // Token fetch failed – return false.
            return false;
        }
    }

    return isset($token_data['access_token']) ? $token_data['access_token'] : false;
}

/**
 * @param mixed $refresh_response
 * @return array
 */
function transformTokenResponse($refresh_response)
{
    return array(
        'access_token' => $refresh_response['access_token'],
        'refresh_token' => $refresh_response['refresh_token'],
        'expires_in' => time() + $refresh_response['expires_in']
    );
}

function pt_hms_get_user()
{
    $url = get_base_url() . '/aladdin/api/v1/user/short-info';
    $token = pt_hms_get_token();
    
    if ( ! $token ) {
        return null;
    }

    $args = array(
        'headers' => array(
            'Authorization' => 'Bearer ' . $token,
            'Content-Type' => 'application/json',
            'Accept' => 'application/json',
        ),
    );

    $response = wp_remote_get( $url, $args );

    if ( is_wp_error( $response ) || wp_remote_retrieve_response_code( $response ) >= 300 ) {
        return null;
    }

    $data = json_decode( wp_remote_retrieve_body( $response ), true );
    return $data['data'] ?? null;
}

function pt_hms_get_stores()
{
    $cache_key = 'ptc_stores_list';
    $stores = get_transient($cache_key);

    if (false !== $stores) {
        return $stores;
    }

    $url = get_base_url() . "/aladdin/api/v1/stores";
    $token = pt_hms_get_token();

    $args = array(
        'headers' => array(
            'Authorization' => 'Bearer ' . $token,
            'Content-Type' => 'application/json',
            'Accept' => 'application/json',
        )
    );

    $response = wp_remote_get($url, $args);
    
    if (is_wp_error($response) || wp_remote_retrieve_response_code($response) >= 300) {
        return [];
    }

    $data = json_decode(wp_remote_retrieve_body($response), true)['data']['data'] ?? [];
    
    if (!empty($data)) {
        set_transient($cache_key, $data, PTC_CACHE_TTL);
    }
    
    return $data;
}

function pt_hms_get_cities()
{
    $cache_key = 'ptc_cities_list';
    $cities = get_transient($cache_key);

    if (false !== $cities) {
        return $cities;
    }

    $url = get_base_url() . "/aladdin/api/v1/countries/1/city-list";
    $token = pt_hms_get_token();

    $args = array(
        'headers' => array(
            'Authorization' => 'Bearer ' . $token,
            'Content-Type' => 'application/json',
            'Accept' => 'application/json',
        )
    );

    $response = wp_remote_get($url, $args);
    
    if (is_wp_error($response) || wp_remote_retrieve_response_code($response) >= 300) {
        return [];
    }
    
    $data = json_decode(wp_remote_retrieve_body($response), true)['data']['data'];
    
    if (!empty($data)) {
        set_transient($cache_key, $data, PTC_CACHE_TTL);
    }

    return $data;
}


function pt_hms_get_zones($city_id)
{
    $cache_key = 'ptc_zones_' . $city_id;
    $zones = get_transient($cache_key);

    if (false !== $zones) {
        return $zones;
    }

    $url = get_base_url() . "/aladdin/api/v1/cities/" . $city_id . "/zone-list";
    $token = pt_hms_get_token();

    $args = array(
        'headers' => array(
            'Authorization' => 'Bearer ' . $token,
            'Content-Type' => 'application/json',
            'Accept' => 'application/json',
        )
    );

    $response = wp_remote_get($url, $args);
    
    if (is_wp_error($response) || wp_remote_retrieve_response_code($response) >= 300) {
        return [];
    }
    
    $data = json_decode(wp_remote_retrieve_body($response), true);
    
    // Safety check for expected structure
    if (isset($data['data']['data'])) {
         $data = $data['data']['data'];
         if (!empty($data)) {
             set_transient($cache_key, $data, PTC_CACHE_TTL);
         }
         return $data;
    }
    
    return [];
}


function pt_hms_get_areas($zone_id)
{
    $cache_key = 'ptc_areas_' . $zone_id;
    $areas = get_transient($cache_key);

    if (false !== $areas) {
        return $areas;
    }

    $url = get_base_url() . "/aladdin/api/v1/zones/" . $zone_id . "/area-list";
    $token = pt_hms_get_token();

    $args = array(
        'headers' => array(
            'Authorization' => 'Bearer ' . $token,
            'Content-Type' => 'application/json',
            'Accept' => 'application/json',
        )
    );

    $response = wp_remote_get($url, $args);
    
    if (is_wp_error($response) || wp_remote_retrieve_response_code($response) >= 300) {
        return [];
    }

    $data = json_decode(wp_remote_retrieve_body($response), true);
    
    // Safety check for expected structure
    if (isset($data['data']['data'])) {
         $data = $data['data']['data'];
         if (!empty($data)) {
             set_transient($cache_key, $data, PTC_CACHE_TTL);
         }
         return $data;
    }
    
    return [];
}

function pt_hms_create_new_order($order_data)
{
    $api_url = get_base_url() . '/aladdin/api/v1/orders';
    $token = pt_hms_get_token();

    $payload = makeDto($order_data);

    $args = array(
        'headers' => array(
            'Authorization' => 'Bearer ' . $token,
            'Content-Type' => 'application/json',
            'Accept' => 'application/json',
            'source' => 'woocommerce'
        ),
        'body' => json_encode($payload)
    );

    $response = wp_remote_post($api_url, $args);

    // status code 201 means created
    if (wp_remote_retrieve_response_code($response) >= 300) {
        wp_send_json_error(json_decode(wp_remote_retrieve_body($response), true), wp_remote_retrieve_response_code($response));
    }

    if (is_wp_error($response)) {
        return $response->get_error_message();
    }

    $body = wp_remote_retrieve_body($response);

    return json_decode($body, true);
}

/**
 * @param $order_data
 * @return array
 */
function makeDto($order_data): array
{

    $payload = [
        'store_id' => sanitize_text_field($order_data['store_id'] ?? 0),
        'merchant_order_id' => sanitize_text_field($order_data['merchant_order_id'] ?? ''),
        'recipient_name' => sanitize_text_field($order_data['recipient_name'] ?? ''),
        'recipient_phone' => sanitize_text_field($order_data['recipient_phone'] ?? ''),
        'recipient_secondary_phone' => sanitize_text_field($order_data['recipient_secondary_phone'] ?? ''),
        'recipient_address' => sanitize_text_field($order_data['recipient_address'] ?? ''),
        'delivery_type' => sanitize_text_field($order_data['delivery_type'] ?? 0),
        'item_type' => sanitize_text_field($order_data['item_type'] ?? 0),
        'special_instruction' => sanitize_text_field($order_data['special_instruction'] ?? ''),
        'item_quantity' => sanitize_text_field($order_data['item_quantity'] ?? 0),
        'item_weight' => (float)sanitize_text_field($order_data['item_weight'] ?? 0),
        'item_description' => sanitize_text_field($order_data['item_description'] ?? '')
    ];

    if (!empty($order_data['recipient_city'])) {
        $payload['recipient_city'] = (int)sanitize_text_field($order_data['recipient_city']);
    }

    if (!empty($order_data['recipient_zone'])) {
        $payload['recipient_zone'] = (int)sanitize_text_field($order_data['recipient_zone']);
    }

    if (!empty($order_data['recipient_area'])) {
        $payload['recipient_area'] = (int)sanitize_text_field($order_data['recipient_area']);
    }

    if ($order_data['amount_to_collect'] !== "") {
        $payload['amount_to_collect'] =  (int)sanitize_text_field($order_data['amount_to_collect']);
    }

    return $payload;
}

function pt_hms_create_new_order_bulk($order_data)
{
    $api_url = get_base_url() . '/aladdin/api/v1/orders/bulk';
    $token = pt_hms_get_token();

    $payload = [
        'orders' => $order_data
    ];

    $args = [
        'headers' => [
            'Authorization' => 'Bearer ' . $token,
            'Content-Type' => 'application/json',
            'Accept' => 'application/json',
            'source' => 'woocommerce'
        ],
        'body' => json_encode($payload)
    ];

    $response = wp_remote_post($api_url, $args);

    // status code 201 means created
    if (wp_remote_retrieve_response_code($response) >= 300) {
        wp_send_json_error(json_decode(wp_remote_retrieve_body($response), true), wp_remote_retrieve_response_code($response));
    }

    if (is_wp_error($response)) {
        return $response->get_error_message();
    }

    $body = wp_remote_retrieve_body($response);

    return json_decode($body, true);
}
