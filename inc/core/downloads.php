<?php
/**
 * Protected multi-attachment downloads.
 *
 * The public URL only contains a short-lived token. When proxy mode is
 * enabled, the original resource URL is never sent to the browser. Local
 * files support HTTP Range requests and optional per-membership throttling;
 * remote files are fetched with WordPress' safe HTTP client into a temporary
 * file before streaming.
 */

defined('ABSPATH') || exit;

function jl_get_downloads(int $post_id): array
{
    $downloads = get_post_meta($post_id, '_jl_downloads', true);
    if (is_string($downloads)) {
        $decoded = json_decode($downloads, true);
        if (is_array($decoded)) $downloads = $decoded;
    }
    if (!is_array($downloads)) return [];

    $clean = [];
    foreach ($downloads as $download) {
        if (!is_array($download)) continue;
        $attachment_id = max(0, (int) ($download['attachment_id'] ?? 0));
        $url = esc_url_raw((string) ($download['url'] ?? ''));
        if ($attachment_id <= 0 && !jl_is_http_url($url)) continue;
        if ($attachment_id > 0 && get_post_type($attachment_id) !== 'attachment') continue;
        $clean[] = [
            'name' => jl_clean_text($download['name'] ?? '下载资源', 120),
            'url' => $url,
            'attachment_id' => $attachment_id,
            'filename' => sanitize_file_name((string) ($download['filename'] ?? '')),
            'extract_code' => jl_clean_text($download['extract_code'] ?? '', 80),
            'archive_password' => jl_clean_text($download['archive_password'] ?? '', 120),
            'max_uses' => max(1, min(20, (int) ($download['max_uses'] ?? 1))),
            'delivery' => in_array((string) ($download['delivery'] ?? 'proxy'), ['proxy','redirect'], true) ? (string) $download['delivery'] : 'proxy',
        ];
    }
    return $clean;
}

function jl_download_daily_limit(int $user_id): int
{
    $membership = jl_get_membership($user_id);
    $key = match ($membership['type']) {
        'permanent' => 'download_daily_limit_permanent',
        'annual' => 'download_daily_limit_annual',
        default => 'download_daily_limit_regular',
    };
    return max(0, (int) jl_get_setting($key, $membership['active'] ? 0 : 20));
}

function jl_download_daily_limited(int $user_id): bool
{
    $limit = jl_download_daily_limit($user_id);
    if ($limit === 0) return false;
    global $wpdb;
    $table = jl_db_table('download_logs');
    $start = gmdate('Y-m-d 00:00:00');
    $statuses = array_values(array_filter(array_map('sanitize_key', function_exists('jl_download_counted_statuses') ? jl_download_counted_statuses() : ['completed'])));
    if (!$statuses) $statuses = ['completed'];
    $placeholders = implode(',', array_fill(0, count($statuses), '%s'));
    $params = array_merge([$user_id], $statuses, [$start]);
    $count = (int) $wpdb->get_var($wpdb->prepare(
        "SELECT COUNT(*) FROM {$table} WHERE user_id=%d AND status IN ({$placeholders}) AND created_at>=%s",
        ...$params
    ));
    return $count >= $limit;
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
    if (!jl_user_can_access($post_id, $user_id)) return new WP_Error('jl_download_forbidden', '没有该资源的下载权限。');
    $downloads = jl_get_downloads($post_id);
    if (!isset($downloads[$attachment_index])) return new WP_Error('jl_download_missing', '下载资源不存在。');
    if (jl_download_rate_limited($user_id, $post_id)) return new WP_Error('jl_download_rate_limit', '下载请求过于频繁，请稍后再试。');
    if (jl_download_daily_limited($user_id)) return new WP_Error('jl_download_daily_limit', '今日下载次数已达到上限。');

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
    return $ok ? $token : new WP_Error('jl_download_token_failed', '下载令牌创建失败。');
}

function jl_consume_download_token(string $token): array|WP_Error
{
    global $wpdb;
    $tokens = jl_db_table('download_tokens');
    $logs = jl_db_table('download_logs');

    return jl_db_transaction(static function () use ($wpdb, $tokens, $logs, $token) {
        $hash = hash('sha256', $token);
        $row = $wpdb->get_row($wpdb->prepare("SELECT * FROM {$tokens} WHERE token_hash=%s FOR UPDATE", $hash), ARRAY_A);
        if (!is_array($row)) return new WP_Error('jl_invalid_download_token', '下载链接无效。');
        if (strtotime($row['expires_at'] . ' UTC') <= time() || (int) $row['uses'] >= (int) $row['max_uses']) {
            return new WP_Error('jl_download_token_expired', '下载链接已过期或使用次数已达上限。');
        }
        if (!hash_equals((string) $row['ip_hash'], jl_request_ip_hash()) || !hash_equals((string) $row['agent_hash'], jl_request_agent_hash())) {
            return new WP_Error('jl_download_client_changed', '下载环境已变化，请重新获取链接。');
        }
        if (!jl_user_can_access((int) $row['post_id'], (int) $row['user_id'])) return new WP_Error('jl_download_forbidden', '下载权限已失效。');
        if (jl_download_daily_limited((int) $row['user_id'])) return new WP_Error('jl_download_daily_limit', '今日下载次数已达到上限。');
        $downloads = jl_get_downloads((int) $row['post_id']);
        if (!isset($downloads[(int) $row['attachment_index']])) return new WP_Error('jl_download_missing', '资源已被移除。');

        $wpdb->query($wpdb->prepare("UPDATE {$tokens} SET uses=uses+1 WHERE id=%d", (int) $row['id']));
        $wpdb->insert($logs, [
            'user_id' => (int) $row['user_id'],
            'post_id' => (int) $row['post_id'],
            'attachment_index' => (int) $row['attachment_index'],
            'ip_hash' => jl_request_ip_hash(),
            'agent_hash' => jl_request_agent_hash(),
            'bytes_sent' => 0,
            'file_size' => 0,
            'status' => 'started',
            'created_at' => jl_now_mysql(),
        ], ['%d','%d','%d','%s','%s','%d','%d','%s','%s']);
        $download = $downloads[(int) $row['attachment_index']];
        $download['log_id'] = (int) $wpdb->insert_id;
        $download['user_id'] = (int) $row['user_id'];
        $download['post_id'] = (int) $row['post_id'];
        $download['attachment_index'] = (int) $row['attachment_index'];
        return $download;
    });
}

function jl_download_local_path_from_url(string $url): string
{
    $uploads = wp_upload_dir();
    $baseurl = trailingslashit((string) ($uploads['baseurl'] ?? ''));
    $basedir = wp_normalize_path((string) ($uploads['basedir'] ?? ''));
    if ($baseurl === '' || $basedir === '' || !str_starts_with($url, $baseurl)) return '';
    $relative = rawurldecode(substr($url, strlen($baseurl)));
    $candidate = wp_normalize_path($basedir . '/' . ltrim($relative, '/'));
    $real = realpath($candidate);
    $base_real = realpath($basedir);
    if ($real === false || $base_real === false || !str_starts_with(wp_normalize_path($real), trailingslashit(wp_normalize_path($base_real)))) return '';
    return is_file($real) && is_readable($real) ? $real : '';
}

/** @return array{path:string,url:string,temporary:bool,filename:string,mime:string}|WP_Error */
function jl_resolve_download_source(array $download): array|WP_Error
{
    $attachment_id = (int) ($download['attachment_id'] ?? 0);
    $url = (string) ($download['url'] ?? '');
    $path = '';
    if ($attachment_id > 0) {
        $path = (string) get_attached_file($attachment_id, true);
        $url = (string) wp_get_attachment_url($attachment_id);
    }
    if ($path === '' && $url !== '') $path = jl_download_local_path_from_url($url);
    $filename = sanitize_file_name((string) ($download['filename'] ?? ''));

    if ($path !== '' && is_file($path) && is_readable($path)) {
        if ($filename === '') $filename = basename($path);
        $mime = (string) (wp_check_filetype($filename)['type'] ?? 'application/octet-stream');
        return ['path'=>$path,'url'=>$url,'temporary'=>false,'filename'=>$filename,'mime'=>$mime ?: 'application/octet-stream'];
    }

    if (!jl_is_http_url($url) || !wp_http_validate_url($url)) return new WP_Error('jl_download_unsafe_url', '资源地址无效或不安全。');
    if (!jl_value_enabled(jl_get_setting('download_remote_proxy', true))) {
        return ['path'=>'','url'=>$url,'temporary'=>false,'filename'=>$filename ?: basename((string) wp_parse_url($url, PHP_URL_PATH)),'mime'=>'application/octet-stream'];
    }

    $temp = wp_tempnam($filename ?: 'jiuliu-download');
    if (!$temp) return new WP_Error('jl_download_temp_failed', '无法创建下载临时文件。');
    $max_mb = max(1, min(20480, (int) jl_get_setting('download_remote_max_mb', 2048)));
    $response = wp_safe_remote_get($url, [
        'timeout' => max(10, min(300, (int) jl_get_setting('download_remote_timeout', 60))),
        'redirection' => 3,
        'stream' => true,
        'filename' => $temp,
        'limit_response_size' => $max_mb * MB_IN_BYTES,
        'headers' => ['Accept-Encoding'=>'identity','User-Agent'=>'JiuliuOpenTheme/' . JL_THEME_VERSION],
    ]);
    if (is_wp_error($response) || (int) wp_remote_retrieve_response_code($response) < 200 || (int) wp_remote_retrieve_response_code($response) >= 300) {
        @unlink($temp);
        return is_wp_error($response) ? $response : new WP_Error('jl_download_remote_failed', '远程资源获取失败。');
    }
    if (!is_file($temp) || filesize($temp) === 0) {
        @unlink($temp);
        return new WP_Error('jl_download_remote_empty', '远程资源为空。');
    }
    if ($filename === '') {
        $disposition = (string) wp_remote_retrieve_header($response, 'content-disposition');
        if (preg_match('/filename\*?=(?:UTF-8\'\')?["\']?([^"\';]+)/i', $disposition, $match)) $filename = sanitize_file_name(rawurldecode(trim($match[1])));
        if ($filename === '') $filename = sanitize_file_name(basename((string) wp_parse_url($url, PHP_URL_PATH))) ?: 'download.bin';
    }
    $mime = sanitize_mime_type((string) wp_remote_retrieve_header($response, 'content-type')) ?: (string) (wp_check_filetype($filename)['type'] ?? 'application/octet-stream');
    return ['path'=>$temp,'url'=>$url,'temporary'=>true,'filename'=>$filename,'mime'=>$mime ?: 'application/octet-stream'];
}

/** @return array{start:int,end:int,length:int,status:int}|WP_Error */
function jl_parse_download_range(int $size): array|WP_Error
{
    $start = 0; $end = max(0, $size - 1); $status = 200;
    $header = trim((string) ($_SERVER['HTTP_RANGE'] ?? ''));
    if ($header === '') return ['start'=>$start,'end'=>$end,'length'=>$size,'status'=>$status];
    if (!preg_match('/^bytes=(\d*)-(\d*)$/', $header, $m)) return new WP_Error('jl_download_range_invalid', '不支持的 Range 请求。');
    if ($m[1] === '' && $m[2] === '') return new WP_Error('jl_download_range_invalid', 'Range 请求无效。');
    if ($m[1] === '') {
        $suffix = min($size, max(1, (int) $m[2]));
        $start = $size - $suffix;
    } else {
        $start = (int) $m[1];
    }
    if ($m[2] !== '') $end = min($end, (int) $m[2]);
    if ($start < 0 || $start >= $size || $end < $start) return new WP_Error('jl_download_range_unsatisfiable', '请求的文件范围无效。');
    return ['start'=>$start,'end'=>$end,'length'=>$end-$start+1,'status'=>206];
}

function jl_download_speed_kbps(int $user_id): int
{
    $membership = jl_get_membership($user_id);
    $key = $membership['active'] ? 'download_speed_member_kbps' : 'download_speed_regular_kbps';
    return max(0, (int) jl_get_setting($key, 0));
}

function jl_finish_download_log(int $log_id, string $status, int $bytes, int $size): void
{
    if ($log_id <= 0) return;
    global $wpdb;
    $wpdb->update(jl_db_table('download_logs'), [
        'status' => jl_clean_text($status, 20),
        'bytes_sent' => max(0, $bytes),
        'file_size' => max(0, $size),
        'completed_at' => jl_now_mysql(),
    ], ['id'=>$log_id], ['%s','%d','%d','%s'], ['%d']);
}

function jl_stream_download_file(array $source, array $download): never
{
    $path = (string) $source['path'];
    $size = (int) filesize($path);
    $pre_ranged = !empty($source['pre_ranged']);
    if (!$pre_ranged && function_exists('jl_try_download_offload') && jl_download_offload_mode() !== 'php' && jl_try_download_offload($source, $download)) exit;
    $range = $pre_ranged
        ? ['start'=>0,'end'=>max(0,$size-1),'length'=>$size,'status'=>206]
        : jl_parse_download_range($size);
    if (is_wp_error($range)) {
        status_header(416); header('Content-Range: bytes */' . $size); jl_finish_download_log((int)$download['log_id'],'failed',0,$size); wp_die(esc_html($range->get_error_message()));
    }
    $handle = fopen($path, 'rb');
    if (!$handle) { jl_finish_download_log((int)$download['log_id'],'failed',0,$size); wp_die('无法读取资源。'); }
    while (ob_get_level() > 0) @ob_end_clean();
    @set_time_limit(0); ignore_user_abort(true);
    status_header((int) $range['status']);
    nocache_headers();
    header('Content-Type: ' . (string) $source['mime']);
    header('Content-Disposition: attachment; filename="' . str_replace(['"',"\r","\n"], '', (string)$source['filename']) . '"; filename*=UTF-8\'\'' . rawurlencode((string)$source['filename']));
    header('Accept-Ranges: bytes');
    header('X-Content-Type-Options: nosniff');
    header('Content-Length: ' . (int) $range['length']);
    if ($pre_ranged) {
        $total = max((int)($source['total_size'] ?? 0), (int)($source['range_end'] ?? 0) + 1);
        header('Content-Range: bytes ' . (int)$source['range_start'] . '-' . (int)$source['range_end'] . '/' . ($total > 0 ? $total : '*'));
    } elseif ((int)$range['status'] === 206) header('Content-Range: bytes ' . $range['start'] . '-' . $range['end'] . '/' . $size);
    fseek($handle, (int) $range['start']);
    $remaining = (int) $range['length'];
    $sent = 0; $chunk = 64 * 1024; $started = microtime(true);
    $speed = jl_download_speed_kbps((int) $download['user_id']);
    while ($remaining > 0 && !feof($handle)) {
        $data = fread($handle, min($chunk, $remaining));
        if ($data === false || $data === '') break;
        echo $data; $length = strlen($data); $sent += $length; $remaining -= $length;
        flush();
        if ($speed > 0) {
            $expected = $sent / ($speed * 1024);
            $elapsed = microtime(true) - $started;
            if ($expected > $elapsed) usleep((int) min(1000000, ($expected - $elapsed) * 1000000));
        }
        if (connection_aborted()) break;
    }
    fclose($handle);
    if (!empty($source['temporary'])) @unlink($path);
    $status = $sent === (int)$range['length'] ? 'completed' : 'interrupted';
    $logged_size = $pre_ranged ? max((int)($source['total_size'] ?? 0), $size) : $size;
    jl_finish_download_log((int)$download['log_id'],$status,$sent,$logged_size);
    if ($status === 'completed') do_action('jl_resource_downloaded',(int)$download['user_id'],(int)$download['post_id'],(int)$download['attachment_index'],$sent);
    exit;
}

function jl_handle_download_request(string $token): never
{
    if (!is_user_logged_in()) auth_redirect();
    $download = jl_consume_download_token($token);
    if (is_wp_error($download)) wp_die(esc_html($download->get_error_message()), '下载失败', ['response'=>403]);
    $proxy = jl_value_enabled(jl_get_setting('download_proxy_enabled', true)) && ($download['delivery'] ?? 'proxy') === 'proxy';
    if (!$proxy) {
        jl_finish_download_log((int)$download['log_id'],'redirected',0,0);
        wp_safe_redirect((string)$download['url'],302,'Jiuliu Open Theme'); exit;
    }
    $source = null;
    if (function_exists('jl_resolve_remote_range_source') && empty($download['attachment_id']) && jl_is_http_url((string)($download['url'] ?? '')) && !empty($_SERVER['HTTP_RANGE'])) {
        $source = jl_resolve_remote_range_source($download);
        if (is_wp_error($source) && !in_array($source->get_error_code(), ['jl_remote_no_range','jl_remote_range_disabled'], true)) {
            jl_finish_download_log((int)$download['log_id'],'failed',0,0);
            wp_die(esc_html($source->get_error_message()),'下载失败',['response'=>502]);
        }
    }
    if (!is_array($source)) $source = jl_resolve_download_source($download);
    if (is_wp_error($source)) { jl_finish_download_log((int)$download['log_id'],'failed',0,0); wp_die(esc_html($source->get_error_message()),'下载失败',['response'=>502]); }
    if ($source['path'] === '') { jl_finish_download_log((int)$download['log_id'],'redirected',0,0); wp_safe_redirect((string)$source['url'],302,'Jiuliu Open Theme'); exit; }
    jl_stream_download_file($source,$download);
}

function jl_render_downloads(int $post_id): string
{
    $downloads = jl_get_downloads($post_id);
    if (!$downloads) return '';
    if (!jl_user_can_access($post_id)) return jl_render_paywall($post_id);
    ob_start();
    ?><section class="jl-downloads"><h3>资源下载</h3><?php foreach ($downloads as $index => $download) : ?>
        <div class="jl-download-row"><div><strong><?php echo esc_html($download['name']); ?></strong>
        <?php if ($download['extract_code']) : ?><small>提取码：<code><?php echo esc_html($download['extract_code']); ?></code></small><?php endif; ?>
        <?php if ($download['archive_password']) : ?><small>解压密码：<code><?php echo esc_html($download['archive_password']); ?></code></small><?php endif; ?></div>
        <button type="button" class="jl-button" data-jl-download data-post-id="<?php echo esc_attr((string)$post_id); ?>" data-index="<?php echo esc_attr((string)$index); ?>">安全下载</button></div>
    <?php endforeach; ?><p class="jl-action-message" aria-live="polite"></p></section><?php
    return (string) ob_get_clean();
}

function jl_downloads_shortcode(array $atts): string
{
    $atts = shortcode_atts(['post_id'=>get_the_ID()],$atts,'jl_downloads');
    return jl_render_downloads((int)$atts['post_id']);
}
add_shortcode('jl_downloads','jl_downloads_shortcode');

add_filter('the_content', static function(string $content): string {
    if (!is_singular(['post','page','forum_post','shop_product']) || !in_the_loop() || !is_main_query()) return $content;
    if (jl_get_downloads(get_the_ID()) && jl_user_can_access(get_the_ID())) $content .= jl_render_downloads(get_the_ID());
    return $content;
},40);

function jl_cleanup_download_tokens(): void
{
    global $wpdb;
    $wpdb->query($wpdb->prepare('DELETE FROM ' . jl_db_table('download_tokens') . ' WHERE expires_at<%s',jl_now_mysql()));
}

add_filter('jl_theme_settings_schema', static function(array $schema): array {
    $schema['downloads'] = ['title'=>'下载与资源保护','fields'=>[
        'download_proxy_enabled'=>['label'=>'启用安全代理下载','type'=>'checkbox','default'=>true],
        'download_remote_proxy'=>['label'=>'远程资源也通过本站代理','type'=>'checkbox','default'=>true,'depends'=>['download_proxy_enabled'=>true]],
        'download_remote_max_mb'=>['label'=>'远程文件最大缓存','type'=>'number','default'=>2048,'min'=>1,'max'=>20480,'unit'=>'MB'],
        'download_remote_timeout'=>['label'=>'远程获取超时','type'=>'number','default'=>60,'min'=>10,'max'=>300,'unit'=>'秒'],
        'download_token_ttl'=>['label'=>'下载令牌有效期','type'=>'number','default'=>600,'min'=>60,'max'=>3600,'unit'=>'秒'],
        'download_limit_5min'=>['label'=>'5分钟请求上限','type'=>'number','default'=>10,'min'=>1,'max'=>100],
        'download_daily_limit_regular'=>['label'=>'普通用户每日下载上限（0不限）','type'=>'number','default'=>20,'min'=>0,'max'=>10000],
        'download_daily_limit_annual'=>['label'=>'年费会员每日下载上限（0不限）','type'=>'number','default'=>0,'min'=>0,'max'=>10000],
        'download_daily_limit_permanent'=>['label'=>'永久会员每日下载上限（0不限）','type'=>'number','default'=>0,'min'=>0,'max'=>10000],
        'download_speed_regular_kbps'=>['label'=>'普通用户限速（0不限）','type'=>'number','default'=>0,'min'=>0,'max'=>1048576,'unit'=>'KB/s'],
        'download_speed_member_kbps'=>['label'=>'会员限速（0不限）','type'=>'number','default'=>0,'min'=>0,'max'=>1048576,'unit'=>'KB/s'],
    ]];
    return $schema;
});
