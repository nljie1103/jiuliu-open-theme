<?php
/**
 * Shared low-level helpers. Functions in this file intentionally avoid UI.
 */

defined('ABSPATH') || exit;

function jl_now_mysql(): string
{
    return current_time('mysql', true);
}

function jl_money(float|int|string $amount): string
{
    return number_format((float) $amount, 2, '.', '');
}

function jl_decimal_add(float|int|string $a, float|int|string $b): string
{
    return jl_money((float) $a + (float) $b);
}

function jl_decimal_sub(float|int|string $a, float|int|string $b): string
{
    return jl_money((float) $a - (float) $b);
}

function jl_json_encode(mixed $value): string
{
    $json = wp_json_encode($value, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    return is_string($json) ? $json : '{}';
}

function jl_json_decode(string|null $value, array $default = []): array
{
    if (!$value) {
        return $default;
    }
    $decoded = json_decode($value, true);
    return is_array($decoded) ? $decoded : $default;
}

function jl_request_ip_hash(): string
{
    $ip = (string) ($_SERVER['REMOTE_ADDR'] ?? '');
    return hash_hmac('sha256', $ip, wp_salt('auth'));
}

function jl_request_agent_hash(): string
{
    $agent = substr((string) ($_SERVER['HTTP_USER_AGENT'] ?? ''), 0, 500);
    return hash_hmac('sha256', $agent, wp_salt('secure_auth'));
}

function jl_random_token(int $bytes = 32): string
{
    try {
        return bin2hex(random_bytes(max(16, $bytes)));
    } catch (Throwable) {
        return wp_generate_password(max(32, $bytes * 2), false, false);
    }
}

function jl_order_no(): string
{
    return 'JL' . gmdate('YmdHis') . strtoupper(substr(jl_random_token(8), 0, 10));
}

function jl_db_table(string $name): string
{
    global $wpdb;
    return $wpdb->prefix . 'jl_' . ltrim($name, '_');
}

function jl_db_begin(): void
{
    global $wpdb;
    $wpdb->query('START TRANSACTION');
}

function jl_db_commit(): void
{
    global $wpdb;
    $wpdb->query('COMMIT');
}

function jl_db_rollback(): void
{
    global $wpdb;
    $wpdb->query('ROLLBACK');
}

/**
 * Executes a callback inside a database transaction.
 *
 * @template T
 * @param callable():T $callback
 * @return T
 */
function jl_db_transaction(callable $callback): mixed
{
    static $depth = 0;

    // WordPress does not expose a portable transaction manager. Avoid issuing
    // START TRANSACTION inside an already active Jiuliu transaction: MySQL
    // would implicitly commit the outer transaction and break atomicity.
    if ($depth > 0) {
        try {
            return $callback();
        } catch (Throwable $error) {
            return new WP_Error('jl_transaction_failed', $error->getMessage());
        }
    }

    $depth++;
    jl_db_begin();
    try {
        $result = $callback();
        if (is_wp_error($result)) {
            jl_db_rollback();
            return $result;
        }
        jl_db_commit();
        return $result;
    } catch (Throwable $error) {
        jl_db_rollback();
        return new WP_Error('jl_transaction_failed', $error->getMessage());
    } finally {
        $depth--;
    }
}

function jl_clean_text(mixed $value, int $max_length = 255): string
{
    $value = sanitize_text_field((string) $value);
    return function_exists('mb_substr') ? mb_substr($value, 0, $max_length) : substr($value, 0, $max_length);
}

function jl_is_http_url(string $url): bool
{
    $parts = wp_parse_url($url);
    return is_array($parts)
        && in_array(strtolower((string) ($parts['scheme'] ?? '')), ['http', 'https'], true)
        && !empty($parts['host']);
}

function jl_get_first_post_meta(int $post_id, array $keys, mixed $default = ''): mixed
{
    foreach ($keys as $key) {
        $value = get_post_meta($post_id, $key, true);
        if ($value !== '' && $value !== null) {
            return $value;
        }
    }
    return $default;
}

function jl_get_first_user_meta(int $user_id, array $keys, mixed $default = ''): mixed
{
    foreach ($keys as $key) {
        $value = get_user_meta($user_id, $key, true);
        if ($value !== '' && $value !== null) {
            return $value;
        }
    }
    return $default;
}

function jl_current_url(): string
{
    $uri = wp_unslash((string) ($_SERVER['REQUEST_URI'] ?? '/'));
    $parts = wp_parse_url($uri);
    $path = is_array($parts) ? (string) ($parts['path'] ?? '/') : '/';
    $query = is_array($parts) ? (string) ($parts['query'] ?? '') : '';
    $url = home_url('/' . ltrim($path, '/'));
    return esc_url_raw($query !== '' ? $url . '?' . $query : $url);
}

function jl_require_login_json(): void
{
    if (!is_user_logged_in()) {
        wp_send_json_error(['message' => '请先登录。'], 401);
    }
}

function jl_verify_ajax_nonce(): void
{
    check_ajax_referer('jl_frontend', 'nonce');
}

function jl_user_can_manage_forum(int $post_id = 0): bool
{
    if (current_user_can('edit_others_posts') || current_user_can('jl_moderate_forum')) return true;
    return $post_id > 0 && function_exists('jl_user_moderates_post') && jl_user_moderates_post(get_current_user_id(), $post_id);
}

