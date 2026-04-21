<?php

/**
 * Get post ids by search from post meta
 *
 * @param string $search
 *
 * @return array
 */
function ptc_get_post_ids_by_search_from_post_meta($search)
{
    $args = [
        'limit'      => -1,
        'return'     => 'ids',
        'meta_query' => [
            'relation' => 'OR',
            [
                'key'     => 'ptc_consignment_id',
                'value'   => $search,
                'compare' => 'LIKE'
            ],
            [
                'key'     => 'ptc_status',
                'value'   => $search,
                'compare' => 'LIKE'
            ]
        ]
    ];
    return wc_get_orders($args);
}

/**
 * Get post ids by search from orders
 *
 * @param string $search
 *
 * @return array
 */
function ptc_get_post_ids_by_billing_first_name($search)
{
    return wc_get_orders([
        'billing_first_name' => esc_sql($search),
        'return' => 'ids',
    ]);
}

/**
 * Get post ids by search from orders
 *
 * @param string $search
 *
 * @return array
 */
function ptc_get_post_ids_by_billing_last_name($search)
{
    return wc_get_orders([
        'billing_last_name' => esc_sql($search),
        'return' => 'ids',
    ]);
}

/**
 * Get post ids by status
 *
 * @param string $search
 *
 * @return array
 */
function ptc_get_post_ids_by_status($search)
{
    global $wpdb;

    $query = wc_get_orders([
        'status' => $search,
        'return' => 'ids',
    ]);

    return $query;
}

/**
 * Get post ids by search from post title
 *
 * @return array
 */
function ptc_get_all_pathao_orders()
{
    $args = [
        'limit'      => -1,
        'return'     => 'ids',
        'meta_query' => [
            [
                'key'     => 'ptc_consignment_id',
                'compare' => 'EXISTS'
            ]
        ]
    ];
    return wc_get_orders($args);
}

/**
 * Get post ids by search from post title
 *
 * @return string|null
 */
function ptc_get_all_pathao_orders_count()
{
    $args = [
        'limit'      => -1,
        'return'     => 'ids',
        'meta_query' => [
            [
                'key'     => 'ptc_consignment_id',
                'compare' => 'EXISTS'
            ]
        ]
    ];
    return count(wc_get_orders($args));
}

/**
 * Get total orders count
 *
 * @return int
 */
function ptc_wc_get_orders_count()
{

    $args = [
        'limit' => -1,
        'return' => 'ids',
    ];

    $query = wc_get_orders($args);

    return count($query);

}