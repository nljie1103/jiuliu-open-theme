<?php
declare(strict_types=1);

define('ABSPATH', __DIR__ . '/');
define('DAY_IN_SECONDS', 86400);
define('MINUTE_IN_SECONDS', 60);

class WP_Error {
    public function __construct(private string $code = '', private string $message = '') {}
    public function get_error_code(): string { return $this->code; }
    public function get_error_message(): string { return $this->message; }
}
function is_wp_error($value): bool { return $value instanceof WP_Error; }
function current_time(string $format, bool $gmt = false): string { return $format === 'mysql' ? '2026-07-28 10:00:00' : gmdate($format, 1785232800); }
function wp_json_encode($value, int $flags = 0): string|false { return json_encode($value, $flags); }
function sanitize_text_field(string $value): string { return trim(strip_tags($value)); }
function sanitize_key(string $value): string { return strtolower(preg_replace('/[^a-z0-9_\-]/i', '', $value)); }
function wp_parse_url(string $url): array|false { return parse_url($url); }
function wp_salt(string $scheme = 'auth'): string { return 'test-' . $scheme; }
function wp_generate_password(int $length, bool $special = true, bool $extra = false): string { return str_repeat('x', $length); }
function esc_url_raw(string $url): string { return filter_var($url, FILTER_SANITIZE_URL); }
function wp_unslash(string $value): string { return stripslashes($value); }
function home_url(string $path = ''): string { return 'https://example.com' . $path; }
function sanitize_textarea_field(string $value): string { return trim(strip_tags($value)); }
function add_action(...$args): void {}
function do_action(...$args): void {}
function apply_filters(string $hook, $value, ...$args) { return $value; }
function get_userdata(int $id): object|false { return $id > 0 ? (object) ['ID' => $id] : false; }
function get_current_user_id(): int { return 1; }
function get_user_meta(int $id, string $key, bool $single = true) { return ''; }
function update_user_meta(...$args): bool { return true; }
function delete_user_meta(...$args): bool { return true; }
function jl_get_setting(string $key, mixed $default = null): mixed { return $default; }
function jl_add_notification(...$args): int { return 1; }

require dirname(__DIR__) . '/inc/core/helpers.php';
require dirname(__DIR__) . '/inc/core/accounts.php';
require dirname(__DIR__) . '/inc/core/membership.php';
require dirname(__DIR__) . '/inc/core/orders.php';

$tests = [];
$assert = static function (bool $condition, string $name) use (&$tests): void {
    if (!$condition) {
        fwrite(STDERR, "FAIL: {$name}\n");
        exit(1);
    }
    $tests[] = $name;
};

$assert(jl_money('12') === '12.00', 'money normalization');
$assert(jl_decimal_add('1.20', '2.35') === '3.55', 'decimal add');
$assert(jl_decimal_sub('5.00', '1.25') === '3.75', 'decimal subtract');
$assert(jl_json_decode('{"a":1}') === ['a' => 1], 'json decode');
$assert(jl_json_decode('broken', ['fallback' => true]) === ['fallback' => true], 'json fallback');
$assert(jl_is_http_url('https://example.com/a.zip'), 'https URL allowed');
$assert(!jl_is_http_url('javascript:alert(1)'), 'javascript URL rejected');
$assert(jl_order_allowed_transition('pending', 'paid'), 'pending to paid');
$assert(jl_order_allowed_transition('paid', 'refunding'), 'paid to refunding');
$assert(!jl_order_allowed_transition('refunded', 'paid'), 'refunded terminal');
$assert(!jl_order_allowed_transition('closed', 'paid'), 'closed terminal');

$now = strtotime('2026-07-28 00:00:00 UTC');
$assert(jl_membership_expiry_after_renewal('', 365, $now) === '2027-07-28 00:00:00', 'annual membership from now');
$assert(jl_membership_expiry_after_renewal('2026-08-10 00:00:00', 10, $now) === '2026-08-20 00:00:00', 'renew active membership from expiry');
$assert(jl_membership_label('annual') === '年费会员', 'annual label');
$assert(jl_membership_label('permanent') === '永久会员', 'permanent label');

$payload = ['order_no' => 'JL1', 'amount' => '9.90', 'provider_order_id' => 'P1'];
ksort($payload);
$payload['signature'] = hash_hmac('sha256', http_build_query($payload, '', '&', PHP_QUERY_RFC3986), 'secret');
$assert(jl_verify_custom_gateway_signature($payload, 'secret'), 'custom gateway valid signature');
$payload['amount'] = '9.91';
$assert(!jl_verify_custom_gateway_signature($payload, 'secret'), 'custom gateway tamper detection');

$level = jl_level_from_experience(650);
$assert($level['name'] === '社区达人' && $level['next_min'] === 2000, 'experience level resolution');

printf("PASS: %d contract tests\n", count($tests));
