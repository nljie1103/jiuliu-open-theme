<?php
/**
 * Read-only compatibility helpers for existing site data.
 */

defined('ABSPATH') || exit;

function jl_table_exists(string $suffix): bool
{
    global $wpdb;
    $table = $wpdb->prefix . ltrim($suffix, '_');
    $pattern = $wpdb->esc_like($table);
    return $wpdb->get_var($wpdb->prepare('SHOW TABLES LIKE %s', $pattern)) === $table;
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

/**
 * Conservative legacy purchase lookup. It only grants access when a known
 * user column, object column, and paid-status column are all present.
 */
function jl_legacy_user_has_purchase(int $user_id, int $object_id): bool
{
    if ($user_id <= 0 || $object_id <= 0 || !jl_table_exists('zibpay_order')) {
        return false;
    }

    global $wpdb;
    $table = $wpdb->prefix . 'zibpay_order';
    $columns = $wpdb->get_col("DESCRIBE {$table}", 0);
    if (!$columns) {
        return false;
    }

    $find = static function (array $candidates) use ($columns): string {
        foreach ($candidates as $candidate) {
            if (in_array($candidate, $columns, true)) {
                return $candidate;
            }
        }
        return '';
    };

    $user_column = $find(['user_id', 'uid']);
    $object_column = $find(['post_id', 'object_id', 'pay_id']);
    $status_column = $find(['status', 'pay_status', 'order_status', 'payment_status']);
    if ($user_column === '' || $object_column === '' || $status_column === '') {
        return false;
    }

    $paid_values = apply_filters('jl_legacy_paid_status_values', ['1', 'paid', 'success', 'completed', 'finish']);
    $paid_values = array_values(array_filter(array_map('strval', (array) $paid_values)));
    if (!$paid_values) {
        return false;
    }
    $placeholders = implode(',', array_fill(0, count($paid_values), '%s'));
    $sql = "SELECT 1 FROM {$table} WHERE {$user_column}=%d AND {$object_column}=%d AND CAST({$status_column} AS CHAR) IN ({$placeholders}) LIMIT 1";
    $params = array_merge([$user_id, $object_id], $paid_values);
    return (bool) $wpdb->get_var($wpdb->prepare($sql, ...$params));
}
