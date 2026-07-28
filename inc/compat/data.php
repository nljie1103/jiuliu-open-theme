<?php
/**
 * Read-only compatibility helpers for existing site data.
 */

defined('ABSPATH') || exit;

function jl_table_exists(string $suffix): bool
{
    global $wpdb;
    $table = $wpdb->prefix . ltrim($suffix, '_');
    return $wpdb->get_var($wpdb->prepare('SHOW TABLES LIKE %s', $table)) === $table;
}

function jl_get_current_user_orders(int $limit = 20): array
{
    if (!is_user_logged_in() || !jl_table_exists('zibpay_order')) {
        return [];
    }

    global $wpdb;
    $table   = $wpdb->prefix . 'zibpay_order';
    $user_id = get_current_user_id();
    $limit   = max(1, min(100, $limit));

    // Column names vary between historical versions. Inspect the table first.
    $columns = $wpdb->get_col("DESCRIBE {$table}", 0);
    if (!$columns) {
        return [];
    }

    $user_column = in_array('user_id', $columns, true) ? 'user_id' : (in_array('uid', $columns, true) ? 'uid' : '');
    if ($user_column === '') {
        return [];
    }

    $order_column = in_array('id', $columns, true) ? 'id' : $columns[0];
    $sql          = $wpdb->prepare(
        "SELECT * FROM {$table} WHERE {$user_column} = %d ORDER BY {$order_column} DESC LIMIT %d",
        $user_id,
        $limit
    );

    $rows = $wpdb->get_results($sql, ARRAY_A);
    return is_array($rows) ? $rows : [];
}

function jl_get_current_user_messages(int $limit = 20): array
{
    if (!is_user_logged_in() || !jl_table_exists('zib_message')) {
        return [];
    }

    global $wpdb;
    $table   = $wpdb->prefix . 'zib_message';
    $user_id = get_current_user_id();
    $limit   = max(1, min(100, $limit));
    $columns = $wpdb->get_col("DESCRIBE {$table}", 0);

    if (!$columns) {
        return [];
    }

    $user_column = '';
    foreach (['user_id', 'receive_user', 'to_user', 'uid'] as $candidate) {
        if (in_array($candidate, $columns, true)) {
            $user_column = $candidate;
            break;
        }
    }
    if ($user_column === '') {
        return [];
    }

    $order_column = in_array('id', $columns, true) ? 'id' : $columns[0];
    $sql          = $wpdb->prepare(
        "SELECT * FROM {$table} WHERE {$user_column} = %d ORDER BY {$order_column} DESC LIMIT %d",
        $user_id,
        $limit
    );

    $rows = $wpdb->get_results($sql, ARRAY_A);
    return is_array($rows) ? $rows : [];
}
