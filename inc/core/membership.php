<?php
/**
 * Annual/permanent membership and expiry logic.
 */

defined('ABSPATH') || exit;

function jl_get_membership(int $user_id = 0): array
{
    $user_id = $user_id ?: get_current_user_id();
    $type = (string) get_user_meta($user_id, '_jl_membership_type', true);
    $expires = (string) get_user_meta($user_id, '_jl_membership_expires_at', true);

    // Read-only fallbacks for common historical fields.
    if ($type === '') {
        $legacy_type = jl_get_first_user_meta($user_id, ['vip_level', 'vip_type', 'zibpay_vip_level'], '');
        if (in_array((string) $legacy_type, ['2', 'permanent', 'forever'], true)) {
            $type = 'permanent';
        } elseif ($legacy_type !== '' && $legacy_type !== '0') {
            $type = 'annual';
        }
    }
    if ($expires === '') {
        $legacy_expiry = jl_get_first_user_meta($user_id, ['vip_exp_date', 'vip_expire_time', 'zibpay_vip_exp_date'], '');
        if (is_numeric($legacy_expiry)) {
            $expires = gmdate('Y-m-d H:i:s', (int) $legacy_expiry);
        } elseif (is_string($legacy_expiry)) {
            $expires = $legacy_expiry;
        }
    }

    $active = false;
    if ($type === 'permanent') {
        $active = true;
        $expires = '';
    } elseif ($type === 'annual' && $expires !== '') {
        $timestamp = strtotime($expires . ' UTC');
        $active = $timestamp !== false && $timestamp > time();
    }

    return [
        'type' => $active ? $type : 'none',
        'active' => $active,
        'expires_at' => $active ? $expires : '',
        'raw_type' => $type,
        'raw_expires_at' => $expires,
    ];
}

function jl_membership_label(array|string $membership): string
{
    $type = is_array($membership) ? (string) ($membership['type'] ?? 'none') : $membership;
    return match ($type) {
        'annual' => '年费会员',
        'permanent' => '永久会员',
        default => '普通用户',
    };
}

function jl_membership_expiry_after_renewal(string $current_expiry, int $days, ?int $now = null): string
{
    $now ??= time();
    $current = $current_expiry !== '' ? strtotime($current_expiry . ' UTC') : false;
    $base = $current !== false && $current > $now ? $current : $now;
    return gmdate('Y-m-d H:i:s', $base + max(1, $days) * DAY_IN_SECONDS);
}

function jl_grant_membership(int $user_id, string $plan, int $days = 365, int $order_id = 0): array|WP_Error
{
    if (!in_array($plan, ['annual', 'permanent'], true)) {
        return new WP_Error('jl_invalid_membership', '会员计划无效。');
    }

    $current = jl_get_membership($user_id);
    if ($plan === 'permanent') {
        update_user_meta($user_id, '_jl_membership_type', 'permanent');
        delete_user_meta($user_id, '_jl_membership_expires_at');
        $expires = '';
    } else {
        if ($current['type'] === 'permanent') {
            return ['type' => 'permanent', 'expires_at' => '', 'unchanged' => true];
        }
        $expires = jl_membership_expiry_after_renewal((string) $current['raw_expires_at'], $days);
        update_user_meta($user_id, '_jl_membership_type', 'annual');
        update_user_meta($user_id, '_jl_membership_expires_at', $expires);
    }

    if ($order_id > 0) {
        update_user_meta($user_id, '_jl_last_membership_order', $order_id);
    }
    jl_add_notification($user_id, 'membership', '会员权益已生效', jl_membership_label($plan) . '已经开通或续期。', 'order', $order_id);
    do_action('jl_membership_granted', $user_id, $plan, $expires, $order_id);
    return ['type' => $plan, 'expires_at' => $expires, 'unchanged' => false];
}

function jl_cleanup_expired_memberships(): void
{
    $query = new WP_User_Query([
        'fields' => 'ID',
        'number' => 500,
        'meta_query' => [
            ['key' => '_jl_membership_type', 'value' => 'annual'],
        ],
    ]);
    foreach ((array) $query->get_results() as $user_id) {
        $membership = jl_get_membership((int) $user_id);
        if (!$membership['active']) {
            update_user_meta((int) $user_id, '_jl_membership_type', 'none');
            do_action('jl_membership_expired', (int) $user_id);
        }
    }
}

function jl_membership_plan_price(string $plan): string
{
    return match ($plan) {
        'annual' => jl_money(jl_get_setting('annual_membership_price', 99)),
        'permanent' => jl_money(jl_get_setting('permanent_membership_price', 299)),
        default => '0.00',
    };
}
