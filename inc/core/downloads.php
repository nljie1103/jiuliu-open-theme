<?php
/**
 * Multi-attachment resources with short-lived single-use tokens.
 */

defined('ABSPATH') || exit;

function jl_get_downloads(int $post_id): array
{
    $downloads = get_post_meta($post_id, '_jl_downloads', true);
    if (is_string($downloads)) {
        $decoded = json_decode($downloads, true);
        if (is_array($decoded)) {
            $downloads = $decoded;
        }
    }
    if (!is_array($downloads)) {
        return [];
    }
    $clean = [];
    foreach ($downloads as $download) {
        if (!is_array($download)) {
            continue;
        }
        $url = esc_url_raw((string) ($download['url'] ?? ''));
        if (!jl_is_http_url($url)) {
            continue;
        }
        $clean[] = [
            'name' => jl_clean_text($download['name'] ?? '下载资源', 120),
            'url' => $url,
            'extract_code' => jl_clean_text($download['extract_code'] ?? '', 80),
            'archive_password' => jl_clean_text($download['archive_password'] ?? '', 120),
            'max_uses' => max(1, min(20, (int) ($download['max_uses'] ?? 1))),
        ];
    }
    return $clean;
}

function jl_download_rate_limited(int $user_id, int $post_id): bool
{
    global $wpdb;
    $table = jl_db_table('download_logs');
    $limit = max(1, (int) jl_get_setting('download_limit_5min', 10));
    $since = gmdate('Y-m-d H:i:s', time() - 5 * MINUTE_IN_SECONDS);
    $count = (int) $wpdb->get_var($wpdb->prepare(
        "SELECT COUNT(*) FROM {$table} WHERE user_id=%d AND post_id=%d AND created_at>%s",
        $user_id,
        $post_id,
        $since
    ));
    return $count >= $limit;
}

function jl_create_download_token(int $user_id, int $post_id, int $attachment_index): string|WP_Error
{
    if (!jl_user_can_access($post_id, $user_id)) {
        return new WP_Error('jl_download_forbidden', '没有该资源的下载权限。');
    }
    $downloads = jl_get_downloads($post_id);
    if (!isset($downloads[$attachment_index])) {
        return new WP_Error('jl_download_missing', '下载资源不存在。');
    }
    if (jl_download_rate_limited($user_id, $post_id)) {
        return new WP_Error('jl_download_rate_limit', '下载请求过于频繁，请稍后再试。');
    }

    global $wpdb;
    $table = jl_db_table('download_tokens');
    $token = jl_random_token(32);
    $ttl = max(60, min(3600, (int) jl_get_setting('download_token_ttl', 600)));
    $ok = $wpdb->insert($table, [
        'token_hash' => hash('sha256', $token),
        'user_id' => $user_id,
        'post_id' => $post_id,
        'attachment_index' => $attachment_index,
        'ip_hash' => jl_request_ip_hash(),
        'agent_hash' => jl_request_agent_hash(),
        'max_uses' => $downloads[$attachment_index]['max_uses'],
        'uses' => 0,
        'expires_at' => gmdate('Y-m-d H:i:s', time() + $ttl),
        'created_at' => jl_now_mysql(),
    ], ['%s','%d','%d','%d','%s','%s','%d','%d','%s','%s']);
    if (!$ok) {
        return new WP_Error('jl_download_token_failed', '下载令牌创建失败。');
    }
    return $token;
}

function jl_consume_download_token(string $token): array|WP_Error
{
    global $wpdb;
    $tokens = jl_db_table('download_tokens');
    $logs = jl_db_table('download_logs');

    return jl_db_transaction(static function () use ($wpdb, $tokens, $logs, $token) {
        $hash = hash('sha256', $token);
        $row = $wpdb->get_row($wpdb->prepare("SELECT * FROM {$tokens} WHERE token_hash=%s FOR UPDATE", $hash), ARRAY_A);
        if (!is_array($row)) {
            return new WP_Error('jl_invalid_download_token', '下载链接无效。');
        }
        if (strtotime($row['expires_at'] . ' UTC') <= time() || (int) $row['uses'] >= (int) $row['max_uses']) {
            return new WP_Error('jl_download_token_expired', '下载链接已过期或使用次数已达上限。');
        }
        if (!hash_equals((string) $row['ip_hash'], jl_request_ip_hash()) || !hash_equals((string) $row['agent_hash'], jl_request_agent_hash())) {
            return new WP_Error('jl_download_client_changed', '下载环境已变化，请重新获取链接。');
        }
        if (!jl_user_can_access((int) $row['post_id'], (int) $row['user_id'])) {
            return new WP_Error('jl_download_forbidden', '下载权限已失效。');
        }
        $downloads = jl_get_downloads((int) $row['post_id']);
        if (!isset($downloads[(int) $row['attachment_index']])) {
            return new WP_Error('jl_download_missing', '资源已被移除。');
        }

        $wpdb->query($wpdb->prepare("UPDATE {$tokens} SET uses=uses+1 WHERE id=%d", (int) $row['id']));
        $wpdb->insert($logs, [
            'user_id' => (int) $row['user_id'],
            'post_id' => (int) $row['post_id'],
            'attachment_index' => (int) $row['attachment_index'],
            'ip_hash' => jl_request_ip_hash(),
            'agent_hash' => jl_request_agent_hash(),
            'created_at' => jl_now_mysql(),
        ], ['%d','%d','%d','%s','%s','%s']);
        do_action('jl_resource_downloaded', (int) $row['user_id'], (int) $row['post_id'], (int) $row['attachment_index']);
        return $downloads[(int) $row['attachment_index']];
    });
}

function jl_render_downloads(int $post_id): string
{
    $downloads = jl_get_downloads($post_id);
    if (!$downloads) {
        return '';
    }
    if (!jl_user_can_access($post_id)) {
        return jl_render_paywall($post_id);
    }
    ob_start();
    ?><section class="jl-downloads"><h3>资源下载</h3><?php foreach ($downloads as $index => $download) : ?>
        <div class="jl-download-row">
            <div><strong><?php echo esc_html($download['name']); ?></strong>
            <?php if ($download['extract_code']) : ?><small>提取码：<code><?php echo esc_html($download['extract_code']); ?></code></small><?php endif; ?>
            <?php if ($download['archive_password']) : ?><small>解压密码：<code><?php echo esc_html($download['archive_password']); ?></code></small><?php endif; ?></div>
            <button type="button" class="jl-button" data-jl-download data-post-id="<?php echo esc_attr((string) $post_id); ?>" data-index="<?php echo esc_attr((string) $index); ?>">获取下载链接</button>
        </div>
    <?php endforeach; ?><p class="jl-action-message" aria-live="polite"></p></section><?php
    return (string) ob_get_clean();
}

function jl_downloads_shortcode(array $atts): string
{
    $atts = shortcode_atts(['post_id' => get_the_ID()], $atts, 'jl_downloads');
    return jl_render_downloads((int) $atts['post_id']);
}
add_shortcode('jl_downloads', 'jl_downloads_shortcode');

add_filter('the_content', static function (string $content): string {
    if (!is_singular(['post', 'page', 'forum_post', 'shop_product']) || !in_the_loop() || !is_main_query()) {
        return $content;
    }
    if (jl_get_downloads(get_the_ID()) && jl_user_can_access(get_the_ID())) {
        $content .= jl_render_downloads(get_the_ID());
    }
    return $content;
}, 40);

function jl_cleanup_download_tokens(): void
{
    global $wpdb;
    $table = jl_db_table('download_tokens');
    $wpdb->query($wpdb->prepare("DELETE FROM {$table} WHERE expires_at<%s", jl_now_mysql()));
}
