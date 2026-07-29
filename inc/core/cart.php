<?php
/**
 * Persistent user cart and transactional inventory reservation.
 */

defined('ABSPATH') || exit;

function jl_get_cart(int $user_id = 0): array
{
    $user_id = $user_id ?: get_current_user_id();
    $cart = get_user_meta($user_id, '_jl_cart', true);
    if (!is_array($cart)) {
        return [];
    }
    $clean = [];
    foreach ($cart as $product_id => $quantity) {
        $product_id = (int) $product_id;
        $quantity = max(1, min(999, (int) $quantity));
        if ($product_id > 0 && get_post_type($product_id) === 'shop_product') {
            $clean[$product_id] = $quantity;
        }
    }
    return $clean;
}

function jl_update_cart(int $user_id, int $product_id, int $quantity): array|WP_Error
{
    if (get_post_type($product_id) !== 'shop_product') {
        return new WP_Error('jl_product_not_found', '商品不存在。');
    }
    $cart = jl_get_cart($user_id);
    if ($quantity <= 0) {
        unset($cart[$product_id]);
    } else {
        $cart[$product_id] = min(999, $quantity);
    }
    update_user_meta($user_id, '_jl_cart', $cart);
    return $cart;
}

function jl_cart_count(int $user_id = 0): int
{
    return array_sum(jl_get_cart($user_id));
}

function jl_cart_items(int $user_id = 0): array
{
    $items = [];
    foreach (jl_get_cart($user_id) as $product_id => $quantity) {
        $post = get_post($product_id);
        if (!$post) {
            continue;
        }
        $pricing = jl_resolve_object_price('product', $product_id, $user_id ?: get_current_user_id());
        if (is_wp_error($pricing)) {
            continue;
        }
        $items[] = [
            'product_id' => $product_id,
            'title' => $post->post_title,
            'quantity' => $quantity,
            'unit_price' => $pricing['price'],
            'total' => jl_money((float) $pricing['price'] * $quantity),
            'stock' => jl_inventory_available($product_id),
        ];
    }
    return $items;
}

function jl_initialize_inventory(int $product_id): array|WP_Error
{
    global $wpdb;
    $table = jl_db_table('inventory');
    $stock_meta = jl_get_first_post_meta($product_id, ['_jl_stock', 'stock', 'shop_stock'], -1);
    $stock = is_numeric($stock_meta) ? (int) $stock_meta : -1;
    $wpdb->query($wpdb->prepare(
        "INSERT IGNORE INTO {$table} (product_id,stock,reserved,sold,version,updated_at) VALUES (%d,%d,0,0,0,%s)",
        $product_id,
        $stock,
        jl_now_mysql()
    ));
    $row = $wpdb->get_row($wpdb->prepare("SELECT * FROM {$table} WHERE product_id=%d", $product_id), ARRAY_A);
    return is_array($row) ? $row : new WP_Error('jl_inventory_missing', '库存初始化失败。');
}

function jl_inventory_available(int $product_id): int|null
{
    $inventory = jl_initialize_inventory($product_id);
    if (is_wp_error($inventory) || (int) $inventory['stock'] < 0) {
        return null;
    }
    return max(0, (int) $inventory['stock'] - (int) $inventory['reserved'] - (int) $inventory['sold']);
}

/** Must be called inside a transaction. */
function jl_reserve_inventory(int $product_id, int $quantity): true|WP_Error
{
    global $wpdb;
    $table = jl_db_table('inventory');
    jl_initialize_inventory($product_id);
    $row = $wpdb->get_row($wpdb->prepare("SELECT * FROM {$table} WHERE product_id=%d FOR UPDATE", $product_id), ARRAY_A);
    if (!is_array($row)) {
        return new WP_Error('jl_inventory_lock_failed', '无法锁定商品库存。');
    }
    if ((int) $row['stock'] >= 0) {
        $available = (int) $row['stock'] - (int) $row['reserved'] - (int) $row['sold'];
        if ($quantity > $available) {
            return new WP_Error('jl_out_of_stock', '商品库存不足。');
        }
    }
    $updated = $wpdb->query($wpdb->prepare(
        "UPDATE {$table} SET reserved=reserved+%d,version=version+1,updated_at=%s WHERE product_id=%d",
        $quantity,
        jl_now_mysql(),
        $product_id
    ));
    return $updated === 1 ? true : new WP_Error('jl_inventory_reserve_failed', '库存保留失败。');
}

/** Must be called inside a transaction. */
function jl_commit_inventory_sale(int $product_id, int $quantity): true|WP_Error
{
    global $wpdb;
    $table = jl_db_table('inventory');
    $row = $wpdb->get_row($wpdb->prepare("SELECT * FROM {$table} WHERE product_id=%d FOR UPDATE", $product_id), ARRAY_A);
    if (!is_array($row) || (int) $row['reserved'] < $quantity) {
        return new WP_Error('jl_inventory_commit_failed', '库存保留数量异常。');
    }
    $updated = $wpdb->query($wpdb->prepare(
        "UPDATE {$table} SET reserved=reserved-%d,sold=sold+%d,version=version+1,updated_at=%s WHERE product_id=%d",
        $quantity,
        $quantity,
        jl_now_mysql(),
        $product_id
    ));
    return $updated === 1 ? true : new WP_Error('jl_inventory_commit_failed', '库存扣减失败。');
}

function jl_release_order_inventory(int $order_id): true|WP_Error
{
    global $wpdb;
    $table = jl_db_table('inventory');
    foreach (jl_get_order_items($order_id) as $item) {
        if ($item['item_type'] !== 'product') {
            continue;
        }
        $product_id = (int) $item['object_id'];
        $quantity = (int) $item['quantity'];
        $row = $wpdb->get_row($wpdb->prepare("SELECT * FROM {$table} WHERE product_id=%d FOR UPDATE", $product_id), ARRAY_A);
        if (!is_array($row)) {
            continue;
        }
        $release = min($quantity, (int) $row['reserved']);
        if ($release > 0) {
            $wpdb->query($wpdb->prepare(
                "UPDATE {$table} SET reserved=reserved-%d,version=version+1,updated_at=%s WHERE product_id=%d",
                $release,
                jl_now_mysql(),
                $product_id
            ));
        }
    }
    return true;
}

function jl_restore_order_inventory(int $order_id): true|WP_Error
{
    global $wpdb;
    $table = jl_db_table('inventory');
    foreach (jl_get_order_items($order_id) as $item) {
        if ($item['item_type'] !== 'product') {
            continue;
        }
        $product_id = (int) $item['object_id'];
        $quantity = (int) $item['quantity'];
        $row = $wpdb->get_row($wpdb->prepare("SELECT * FROM {$table} WHERE product_id=%d FOR UPDATE", $product_id), ARRAY_A);
        if (!is_array($row)) {
            continue;
        }
        $restore = min($quantity, (int) $row['sold']);
        if ($restore > 0) {
            $wpdb->query($wpdb->prepare(
                "UPDATE {$table} SET sold=sold-%d,version=version+1,updated_at=%s WHERE product_id=%d",
                $restore,
                jl_now_mysql(),
                $product_id
            ));
        }
    }
    return true;
}

function jl_create_cart_order(int $user_id, array $shipping = []): array|WP_Error
{
    $cart = jl_get_cart($user_id);
    if (!$cart) {
        return new WP_Error('jl_empty_cart', '购物车为空。');
    }
    $items = [];
    $shipping_fee = 0.0;
    $email_required = false;
    foreach ($cart as $product_id => $quantity) {
        $items[] = ['object_type' => 'product', 'object_id' => $product_id, 'quantity' => $quantity];
        $shipping_fee += max(0, (float) jl_get_first_post_meta($product_id, ['_jl_shipping_fee', 'shipping_fee'], 0)) * $quantity;
        if (function_exists('jl_product_delivery_config') && jl_product_delivery_config((int)$product_id)['email_mode'] === 'required') $email_required = true;
    }
    $email = sanitize_email((string)($shipping['email'] ?? ''));
    if ($email_required && !is_email($email)) return new WP_Error('jl_checkout_email_required', '该订单包含自动发货商品，请填写有效邮箱。');
    $order = jl_create_order($user_id, 'cart', $items, [
        'shipping_fee' => $shipping_fee,
        'coupon_code' => jl_clean_text($shipping['coupon_code'] ?? '', 80),
        'shipping' => [
            'name' => jl_clean_text($shipping['name'] ?? '', 80),
            'phone' => jl_clean_text($shipping['phone'] ?? '', 40),
            'email' => $email,
            'address' => jl_clean_text($shipping['address'] ?? '', 500),
        ],
    ]);
    if (!is_wp_error($order)) {
        delete_user_meta($user_id, '_jl_cart');
    }
    return $order;
}
