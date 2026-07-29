<?php
/**
 * Transactional balance, points, experience, and daily sign-in.
 */

defined('ABSPATH') || exit;

function jl_ensure_account(int $user_id): array|WP_Error
{
    if ($user_id <= 0 || !get_userdata($user_id)) {
        return new WP_Error('jl_invalid_user', '用户不存在。');
    }

    global $wpdb;
    $table = jl_db_table('accounts');
    $now = jl_now_mysql();
    $inserted = $wpdb->query($wpdb->prepare(
        "INSERT IGNORE INTO {$table} (user_id,balance,commission_balance,points,experience,version,updated_at) VALUES (%d,0,0,0,0,0,%s)",
        $user_id,
        $now
    ));

    if ($inserted === 1) {
        $legacy_balance = max(0, (float) apply_filters('jl_legacy_user_balance', jl_get_first_user_meta($user_id, ['zibpay_balance', 'user_balance', 'balance'], 0), $user_id));
        $legacy_points = max(0, (int) apply_filters('jl_legacy_user_points', jl_get_first_user_meta($user_id, ['points', 'user_points', 'integral', 'zibpay_points'], 0), $user_id));
        $legacy_experience = max(0, (int) apply_filters('jl_legacy_user_experience', jl_get_first_user_meta($user_id, ['experience', 'exp', 'user_exp'], 0), $user_id));
        if ($legacy_balance > 0 || $legacy_points > 0 || $legacy_experience > 0) {
            $wpdb->query($wpdb->prepare(
                "UPDATE {$table} SET balance=%s,points=%d,experience=%d,updated_at=%s WHERE user_id=%d",
                jl_money($legacy_balance),
                $legacy_points,
                $legacy_experience,
                $now,
                $user_id
            ));
        }
    }

    $row = $wpdb->get_row($wpdb->prepare("SELECT * FROM {$table} WHERE user_id=%d", $user_id), ARRAY_A);
    return is_array($row) ? $row : new WP_Error('jl_account_missing', '账户初始化失败。');
}

function jl_get_account(int $user_id = 0): array
{
    $user_id = $user_id ?: get_current_user_id();
    $account = jl_ensure_account($user_id);
    if (is_wp_error($account)) {
        return ['user_id' => $user_id, 'balance' => '0.00', 'commission_balance' => '0.00', 'points' => 0, 'experience' => 0, 'version' => 0];
    }
    $account['balance'] = jl_money($account['balance']);
    $account['commission_balance'] = jl_money($account['commission_balance'] ?? 0);
    $account['points'] = (int) $account['points'];
    $account['experience'] = (int) $account['experience'];
    return $account;
}

function jl_account_asset_column(string $asset): string
{
    return match ($asset) {
        'balance' => 'balance',
        'commission' => 'commission_balance',
        'points' => 'points',
        'experience' => 'experience',
        default => '',
    };
}

/**
 * Must run inside a transaction when combined with another state change.
 */
function jl_adjust_account(
    int $user_id,
    string $asset,
    float|int|string $amount,
    string $reference_type,
    int $reference_id,
    string $idempotency_key,
    string $note = ''
): array|WP_Error {
    global $wpdb;

    $column = jl_account_asset_column($asset);
    if ($column === '') {
        return new WP_Error('jl_invalid_asset', '未知账户资产类型。');
    }
    if ($idempotency_key === '') {
        return new WP_Error('jl_missing_idempotency', '缺少幂等键。');
    }

    $accounts = jl_db_table('accounts');
    $ledger = jl_db_table('account_ledger');
    $now = jl_now_mysql();

    jl_ensure_account($user_id);

    $existing = $wpdb->get_row($wpdb->prepare(
        "SELECT * FROM {$ledger} WHERE idempotency_key=%s LIMIT 1",
        $idempotency_key
    ), ARRAY_A);
    if (is_array($existing)) {
        return [
            'before' => (string) $existing['balance_before'],
            'after' => (string) $existing['balance_after'],
            'idempotent' => true,
        ];
    }

    $account = $wpdb->get_row($wpdb->prepare(
        "SELECT * FROM {$accounts} WHERE user_id=%d FOR UPDATE",
        $user_id
    ), ARRAY_A);
    if (!is_array($account)) {
        return new WP_Error('jl_account_lock_failed', '无法锁定账户。');
    }

    // Recheck after acquiring the account lock so a concurrent request that
    // committed while this request waited is returned as an idempotent hit.
    $existing = $wpdb->get_row($wpdb->prepare(
        "SELECT * FROM {$ledger} WHERE idempotency_key=%s LIMIT 1",
        $idempotency_key
    ), ARRAY_A);
    if (is_array($existing)) {
        return ['before' => (string) $existing['balance_before'], 'after' => (string) $existing['balance_after'], 'idempotent' => true];
    }

    $before = (float) $account[$column];
    $delta = (float) $amount;
    $after = $before + $delta;

    if ($after < 0) {
        return new WP_Error(
            in_array($asset, ['balance','commission'], true) ? 'jl_insufficient_balance' : 'jl_insufficient_points',
            $asset === 'commission' ? '可提现佣金不足。' : ($asset === 'balance' ? '余额不足。' : '积分不足。')
        );
    }

    $money_asset = in_array($asset, ['balance', 'commission'], true);
    $stored_before = $money_asset ? jl_money($before) : (string) (int) $before;
    $stored_after = $money_asset ? jl_money($after) : (string) (int) $after;
    $stored_delta = $money_asset ? jl_money($delta) : (string) (int) $delta;

    $updated = $wpdb->query($wpdb->prepare(
        "UPDATE {$accounts} SET {$column}=%s,version=version+1,updated_at=%s WHERE user_id=%d",
        $stored_after,
        $now,
        $user_id
    ));
    if ($updated !== 1) {
        return new WP_Error('jl_account_update_failed', '账户更新失败。');
    }

    $inserted = $wpdb->insert($ledger, [
        'user_id' => $user_id,
        'asset' => $asset,
        'amount' => $stored_delta,
        'balance_before' => $stored_before,
        'balance_after' => $stored_after,
        'reference_type' => jl_clean_text($reference_type, 40),
        'reference_id' => $reference_id,
        'idempotency_key' => jl_clean_text($idempotency_key, 100),
        'note' => jl_clean_text($note),
        'created_at' => $now,
    ], ['%d','%s','%s','%s','%s','%s','%d','%s','%s','%s']);

    if (!$inserted) {
        return new WP_Error('jl_ledger_insert_failed', '账户流水写入失败。');
    }

    do_action('jl_account_adjusted', $user_id, $asset, $stored_delta, $stored_after, $reference_type, $reference_id);

    return ['before' => $stored_before, 'after' => $stored_after, 'idempotent' => false];
}

function jl_credit_account(
    int $user_id,
    string $asset,
    float|int|string $amount,
    string $reference_type,
    int $reference_id,
    string $idempotency_key,
    string $note = ''
): array|WP_Error {
    if ((float) $amount < 0) {
        return new WP_Error('jl_invalid_credit', '入账金额不能为负数。');
    }
    return jl_db_transaction(static fn () => jl_adjust_account(
        $user_id,
        $asset,
        $amount,
        $reference_type,
        $reference_id,
        $idempotency_key,
        $note
    ));
}

function jl_debit_account(
    int $user_id,
    string $asset,
    float|int|string $amount,
    string $reference_type,
    int $reference_id,
    string $idempotency_key,
    string $note = ''
): array|WP_Error {
    if ((float) $amount < 0) {
        return new WP_Error('jl_invalid_debit', '扣款金额不能为负数。');
    }
    return jl_db_transaction(static fn () => jl_adjust_account(
        $user_id,
        $asset,
        -abs((float) $amount),
        $reference_type,
        $reference_id,
        $idempotency_key,
        $note
    ));
}

function jl_get_account_ledger(int $user_id, int $limit = 30): array
{
    global $wpdb;
    $table = jl_db_table('account_ledger');
    $limit = max(1, min(100, $limit));
    $rows = $wpdb->get_results($wpdb->prepare(
        "SELECT * FROM {$table} WHERE user_id=%d ORDER BY id DESC LIMIT %d",
        $user_id,
        $limit
    ), ARRAY_A);
    return is_array($rows) ? $rows : [];
}

function jl_daily_signin(int $user_id): array|WP_Error
{
    global $wpdb;
    $table = jl_db_table('signins');
    $date = current_time('Y-m-d');
    $points = max(0, (int) jl_get_setting('signin_points', 10));
    $experience = max(0, (int) jl_get_setting('signin_experience', 5));

    return jl_db_transaction(static function () use ($wpdb, $table, $date, $points, $experience, $user_id) {
        $existing = $wpdb->get_row($wpdb->prepare(
            "SELECT * FROM {$table} WHERE user_id=%d AND sign_date=%s LIMIT 1 FOR UPDATE",
            $user_id,
            $date
        ), ARRAY_A);
        if (is_array($existing)) {
            return new WP_Error('jl_already_signed', '今天已经签到。');
        }

        $ok = $wpdb->insert($table, [
            'user_id' => $user_id,
            'sign_date' => $date,
            'points' => $points,
            'experience' => $experience,
            'created_at' => jl_now_mysql(),
        ], ['%d','%s','%d','%d','%s']);
        if (!$ok) {
            return new WP_Error('jl_signin_failed', '签到记录写入失败。');
        }
        $signin_id = (int) $wpdb->insert_id;

        if ($points > 0) {
            $result = jl_adjust_account($user_id, 'points', $points, 'signin', $signin_id, "signin:points:{$user_id}:{$date}", '每日签到');
            if (is_wp_error($result)) {
                return $result;
            }
        }
        if ($experience > 0) {
            $result = jl_adjust_account($user_id, 'experience', $experience, 'signin', $signin_id, "signin:exp:{$user_id}:{$date}", '每日签到');
            if (is_wp_error($result)) {
                return $result;
            }
        }

        do_action('jl_user_signed_in', $user_id, $signin_id, $points, $experience);
        return ['signin_id' => $signin_id, 'points' => $points, 'experience' => $experience];
    });
}

function jl_has_signed_today(int $user_id): bool
{
    global $wpdb;
    $table = jl_db_table('signins');
    return (bool) $wpdb->get_var($wpdb->prepare(
        "SELECT id FROM {$table} WHERE user_id=%d AND sign_date=%s LIMIT 1",
        $user_id,
        current_time('Y-m-d')
    ));
}

function jl_level_from_experience(int $experience): array
{
    $levels = jl_get_setting('levels', []);
    if (!is_array($levels) || !$levels) {
        $levels = [
            ['name' => '初来乍到', 'min' => 0],
            ['name' => '渐入佳境', 'min' => 100],
            ['name' => '社区达人', 'min' => 500],
            ['name' => '资深成员', 'min' => 2000],
            ['name' => '九流名士', 'min' => 10000],
        ];
    }
    usort($levels, static fn ($a, $b) => ((int) ($a['min'] ?? 0)) <=> ((int) ($b['min'] ?? 0)));
    $current = $levels[0];
    $next = null;
    foreach ($levels as $index => $level) {
        if ($experience >= (int) ($level['min'] ?? 0)) {
            $current = $level;
            $next = $levels[$index + 1] ?? null;
        }
    }
    return [
        'name' => jl_clean_text($current['name'] ?? '会员', 40),
        'min' => (int) ($current['min'] ?? 0),
        'next_min' => $next ? (int) ($next['min'] ?? 0) : null,
    ];
}

add_action('user_register', static function (int $user_id): void {
    jl_ensure_account($user_id);
});
