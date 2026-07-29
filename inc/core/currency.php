<?php
/**
 * Multi-currency settlement and immutable order exchange-rate snapshots.
 *
 * Product prices and internal account balances remain in the configured base
 * currency. External gateways may charge a settlement currency using the rate
 * locked when the order is created.
 */

defined('ABSPATH') || exit;

function jl_currency_codes(): array
{
    return (array) apply_filters('jl_currency_codes', [
        'CNY'=>['label'=>'人民币','symbol'=>'¥','decimals'=>2],
        'USD'=>['label'=>'美元','symbol'=>'$','decimals'=>2],
        'HKD'=>['label'=>'港币','symbol'=>'HK$','decimals'=>2],
        'EUR'=>['label'=>'欧元','symbol'=>'€','decimals'=>2],
        'GBP'=>['label'=>'英镑','symbol'=>'£','decimals'=>2],
        'JPY'=>['label'=>'日元','symbol'=>'¥','decimals'=>0],
        'SGD'=>['label'=>'新加坡元','symbol'=>'S$','decimals'=>2],
        'AUD'=>['label'=>'澳大利亚元','symbol'=>'A$','decimals'=>2],
        'CAD'=>['label'=>'加拿大元','symbol'=>'C$','decimals'=>2],
    ]);
}

function jl_base_currency(): string
{
    $code = strtoupper(jl_clean_text(jl_get_setting('base_currency', 'CNY'), 10));
    return isset(jl_currency_codes()[$code]) ? $code : 'CNY';
}

function jl_settlement_currency(): string
{
    $code = strtoupper(jl_clean_text(jl_get_setting('payment_currency', jl_base_currency()), 10));
    return isset(jl_currency_codes()[$code]) ? $code : jl_base_currency();
}

function jl_record_exchange_rate(string $base, string $quote, float $rate, string $source = 'manual', ?string $effective_at = null, int $ttl = 0): int|WP_Error
{
    $base = strtoupper(jl_clean_text($base, 10));
    $quote = strtoupper(jl_clean_text($quote, 10));
    if (!isset(jl_currency_codes()[$base], jl_currency_codes()[$quote])) return new WP_Error('jl_currency_unknown', '不支持的货币代码。');
    if (!is_finite($rate) || $rate <= 0 || $rate > 1000000000) return new WP_Error('jl_rate_invalid', '汇率必须是有效正数。');
    $effective_at = $effective_at ?: jl_now_mysql();
    $expires_at = $ttl > 0 ? gmdate('Y-m-d H:i:s', strtotime($effective_at . ' UTC') + $ttl) : null;
    global $wpdb;
    $ok = $wpdb->insert(jl_db_table('currency_rates'), [
        'base_currency'=>$base,
        'quote_currency'=>$quote,
        'rate'=>number_format($rate, 12, '.', ''),
        'source'=>jl_clean_text($source, 60),
        'effective_at'=>$effective_at,
        'expires_at'=>$expires_at,
        'created_by'=>get_current_user_id(),
        'created_at'=>jl_now_mysql(),
    ], ['%s','%s','%s','%s','%s','%s','%d','%s']);
    if (!$ok) return new WP_Error('jl_rate_insert', '汇率写入失败。');
    do_action('jl_exchange_rate_recorded', (int)$wpdb->insert_id, $base, $quote, $rate, $source);
    return (int)$wpdb->insert_id;
}

function jl_latest_exchange_rate(string $base, string $quote, bool $allow_stale = false): array|WP_Error
{
    $base = strtoupper(jl_clean_text($base, 10));
    $quote = strtoupper(jl_clean_text($quote, 10));
    if ($base === $quote) return ['rate'=>1.0,'source'=>'base','effective_at'=>jl_now_mysql(),'expires_at'=>null];
    global $wpdb;
    $table = jl_db_table('currency_rates');
    $expiry = $allow_stale ? '' : $wpdb->prepare(" AND (expires_at IS NULL OR expires_at>%s)", jl_now_mysql());
    $row = $wpdb->get_row($wpdb->prepare(
        "SELECT * FROM {$table} WHERE base_currency=%s AND quote_currency=%s AND effective_at<=%s{$expiry} ORDER BY effective_at DESC,id DESC LIMIT 1",
        $base, $quote, jl_now_mysql()
    ), ARRAY_A);
    if (!is_array($row)) {
        $configured_base = jl_base_currency();
        $configured_quote = jl_settlement_currency();
        $manual = (float) jl_get_setting('settlement_exchange_rate', 1);
        if ($base === $configured_base && $quote === $configured_quote && $manual > 0) {
            return ['rate'=>$manual,'source'=>'settings','effective_at'=>jl_now_mysql(),'expires_at'=>null];
        }
        return new WP_Error('jl_rate_missing', sprintf('没有 %s→%s 的可用汇率。', $base, $quote));
    }
    $row['rate'] = (float)$row['rate'];
    return $row;
}

function jl_order_currency_snapshot(): array
{
    $base = jl_base_currency();
    $settlement = jl_settlement_currency();
    $rate = jl_latest_exchange_rate($base, $settlement);
    if (is_wp_error($rate)) {
        if (jl_value_enabled(jl_get_setting('currency_fail_closed', true))) {
            // Order creation checks the error through this sentinel.
            return ['base_currency'=>$base,'settlement_currency'=>$settlement,'rate'=>0.0,'source'=>'missing','locked_at'=>jl_now_mysql(),'error'=>$rate];
        }
        $rate = ['rate'=>1.0,'source'=>'fallback','effective_at'=>jl_now_mysql()];
    }
    return [
        'base_currency'=>$base,
        'settlement_currency'=>$settlement,
        'rate'=>(float)$rate['rate'],
        'source'=>(string)($rate['source'] ?? 'manual'),
        'locked_at'=>jl_now_mysql(),
        'effective_at'=>(string)($rate['effective_at'] ?? jl_now_mysql()),
    ];
}

function jl_order_settlement_currency(array $order): string
{
    $code = strtoupper((string)($order['settlement_currency'] ?? $order['currency'] ?? jl_settlement_currency()));
    return isset(jl_currency_codes()[$code]) ? $code : jl_settlement_currency();
}

function jl_order_exchange_rate(array $order): float
{
    $rate = (float)($order['exchange_rate'] ?? 1);
    return $rate > 0 ? $rate : 1.0;
}

function jl_order_settlement_amount(array $order, float|int|string|null $base_amount = null): string
{
    if ($base_amount === null && isset($order['settlement_total']) && ((float)$order['settlement_total'] > 0 || (float)($order['total'] ?? 0) == 0.0)) return jl_money($order['settlement_total']);
    $base_amount = $base_amount === null ? (float)($order['total'] ?? 0) : (float)$base_amount;
    return jl_money($base_amount * jl_order_exchange_rate($order));
}

function jl_format_order_total(array $order, bool $include_base = false): string
{
    $currency = jl_order_settlement_currency($order);
    $meta = jl_currency_codes()[$currency] ?? ['symbol'=>$currency . ' ','decimals'=>2];
    $decimals = (int)($meta['decimals'] ?? 2);
    $value = number_format((float)jl_order_settlement_amount($order), $decimals, '.', '');
    $formatted = (string)($meta['symbol'] ?? ($currency.' ')) . $value;
    if ($include_base && $currency !== (string)($order['currency'] ?? jl_base_currency())) {
        $formatted .= '（基础金额 ' . (string)($order['currency'] ?? jl_base_currency()) . ' ' . jl_money($order['total'] ?? 0) . '）';
    }
    return $formatted;
}

function jl_currency_rate_health(): array
{
    $base = jl_base_currency(); $settlement = jl_settlement_currency();
    $rate = jl_latest_exchange_rate($base, $settlement);
    return is_wp_error($rate)
        ? ['ok'=>false,'base'=>$base,'settlement'=>$settlement,'message'=>$rate->get_error_message()]
        : ['ok'=>true,'base'=>$base,'settlement'=>$settlement,'rate'=>(float)$rate['rate'],'source'=>(string)($rate['source']??'')];
}

add_action('admin_post_jl_record_exchange_rate', static function(): void {
    if (!current_user_can('manage_options')) wp_die('没有权限。');
    check_admin_referer('jl_record_exchange_rate');
    $result = jl_record_exchange_rate(
        (string)($_POST['base']??''), (string)($_POST['quote']??''), (float)($_POST['rate']??0),
        (string)($_POST['source']??'manual'), null, max(0,(int)($_POST['ttl']??0))
    );
    $args=['page'=>'jiuliu-operations','tab'=>'currency'];
    $args[is_wp_error($result)?'error':'updated'] = is_wp_error($result) ? rawurlencode($result->get_error_message()) : '1';
    wp_safe_redirect(add_query_arg($args, admin_url('admin.php'))); exit;
});

add_filter('jl_theme_settings_schema', static function(array $schema): array {
    $options=[]; foreach(jl_currency_codes() as $code=>$meta) $options[$code]=($meta['label']??$code).' '.$code;
    $schema['currency_settlement']=['title'=>'货币与结算','fields'=>[
        'base_currency'=>['label'=>'站内基础货币','type'=>'select','default'=>'CNY','options'=>$options,'description'=>'商品价格、余额、佣金和财务报表使用的内部记账货币。'],
        'payment_currency'=>['label'=>'外部支付结算货币','type'=>'select','default'=>'CNY','options'=>$options],
        'settlement_exchange_rate'=>['label'=>'备用手工汇率','type'=>'number','default'=>1,'min'=>0.00000001,'max'=>1000000000,'step'=>0.00000001],
        'currency_fail_closed'=>['label'=>'缺少汇率时禁止创建订单','type'=>'checkbox','default'=>true],
    ]];
    return $schema;
});
