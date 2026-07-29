<?php
/**
 * Production download acceleration.
 *
 * Adds optional Nginx X-Accel-Redirect / Apache X-Sendfile offload for local
 * files and safe byte-range retrieval for remote object storage. The default
 * remains portable PHP streaming; offload must be explicitly configured.
 */

defined('ABSPATH') || exit;

function jl_download_counted_statuses(): array
{
    return (array) apply_filters('jl_download_counted_statuses', ['completed', 'offloaded']);
}

function jl_download_offload_mode(): string
{
    $mode = sanitize_key((string) jl_get_setting('download_offload_mode', 'php'));
    return in_array($mode, ['php', 'x_accel', 'x_sendfile', 'auto'], true) ? $mode : 'php';
}

function jl_download_offload_root(): string
{
    $configured = trim((string) jl_get_setting('download_offload_root', ''));
    $uploads = wp_upload_dir();
    $root = $configured !== '' ? $configured : (string) ($uploads['basedir'] ?? '');
    $real = realpath($root);
    return $real === false ? '' : wp_normalize_path($real);
}

/** @return array{mode:string,header:string,value:string}|WP_Error */
function jl_prepare_download_offload(array $source): array|WP_Error
{
    $path = realpath((string) ($source['path'] ?? ''));
    if ($path === false || !is_file($path) || !is_readable($path) || !empty($source['temporary'])) {
        return new WP_Error('jl_offload_source', '该资源不能使用服务器卸载。');
    }
    $path = wp_normalize_path($path);
    $root = jl_download_offload_root();
    if ($root === '' || !str_starts_with($path, trailingslashit($root))) {
        return new WP_Error('jl_offload_root', '资源不在允许的卸载目录内。');
    }

    $mode = jl_download_offload_mode();
    if ($mode === 'auto') {
        if (defined('JL_X_ACCEL_PREFIX') && (string) JL_X_ACCEL_PREFIX !== '') $mode = 'x_accel';
        elseif (defined('JL_X_SENDFILE_HEADER') && (string) JL_X_SENDFILE_HEADER !== '') $mode = 'x_sendfile';
        else $mode = 'php';
    }
    if ($mode === 'php') return new WP_Error('jl_offload_disabled', '服务器卸载未启用。');

    if ($mode === 'x_accel') {
        $prefix = defined('JL_X_ACCEL_PREFIX') ? (string) JL_X_ACCEL_PREFIX : (string) jl_get_setting('download_x_accel_prefix', '/_jl_protected');
        $prefix = '/' . trim($prefix, '/');
        $relative = ltrim(substr($path, strlen($root)), '/');
        $segments = array_map('rawurlencode', explode('/', str_replace('\\', '/', $relative)));
        return ['mode'=>'x_accel', 'header'=>'X-Accel-Redirect', 'value'=>$prefix . '/' . implode('/', $segments)];
    }

    $header = defined('JL_X_SENDFILE_HEADER') ? (string) JL_X_SENDFILE_HEADER : (string) jl_get_setting('download_x_sendfile_header', 'X-Sendfile');
    if (!preg_match('/^[A-Za-z0-9-]{1,60}$/', $header)) return new WP_Error('jl_offload_header', 'X-Sendfile Header 配置无效。');
    return ['mode'=>'x_sendfile', 'header'=>$header, 'value'=>$path];
}

function jl_send_download_common_headers(array $source): void
{
    nocache_headers();
    header('Content-Type: ' . sanitize_mime_type((string) ($source['mime'] ?? 'application/octet-stream')));
    $filename = str_replace(['"', "\r", "\n"], '', (string) ($source['filename'] ?? 'download.bin'));
    header('Content-Disposition: attachment; filename="' . $filename . '"; filename*=UTF-8\'\'' . rawurlencode($filename));
    header('Accept-Ranges: bytes');
    header('X-Content-Type-Options: nosniff');
    header('Content-Security-Policy: sandbox');
}

function jl_try_download_offload(array $source, array $download): bool
{
    $prepared = jl_prepare_download_offload($source);
    if (is_wp_error($prepared)) return false;
    while (ob_get_level() > 0) @ob_end_clean();
    jl_send_download_common_headers($source);
    header('X-Jiuliu-Offload: ' . $prepared['mode']);
    header($prepared['header'] . ': ' . $prepared['value']);
    jl_finish_download_log((int) ($download['log_id'] ?? 0), 'offloaded', 0, (int) (@filesize((string) $source['path']) ?: 0));
    do_action('jl_resource_download_offloaded', (int) ($download['user_id'] ?? 0), (int) ($download['post_id'] ?? 0), (int) ($download['attachment_index'] ?? 0), $prepared['mode']);
    return true;
}

function jl_remote_cache_dir(): string
{
    $uploads = wp_upload_dir();
    $dir = trailingslashit((string) ($uploads['basedir'] ?? sys_get_temp_dir())) . 'jl-remote-range-cache';
    if (!is_dir($dir)) wp_mkdir_p($dir);
    return wp_normalize_path($dir);
}

function jl_remote_cache_key(string $url, int $start, int $end): string
{
    return hash('sha256', $url . '|' . $start . '|' . $end);
}

function jl_remote_range_from_header(): array|WP_Error
{
    $header = trim((string) ($_SERVER['HTTP_RANGE'] ?? ''));
    if ($header === '') return new WP_Error('jl_remote_no_range', '没有 Range 请求。');
    if (!preg_match('/^bytes=(\d+)-(\d*)$/', $header, $m)) return new WP_Error('jl_remote_range_invalid', '远程代理仅支持单个正向 Range。');
    $start = (int) $m[1];
    $max_chunk = max(1, min(128, (int) jl_get_setting('download_remote_chunk_mb', 16))) * MB_IN_BYTES;
    $end = $m[2] === '' ? $start + $max_chunk - 1 : (int) $m[2];
    if ($end < $start || ($end - $start + 1) > $max_chunk) $end = $start + $max_chunk - 1;
    return ['start'=>$start, 'end'=>$end];
}

/** @return array{path:string,url:string,temporary:bool,filename:string,mime:string,pre_ranged:bool,total_size:int,range_start:int,range_end:int}|WP_Error */
function jl_resolve_remote_range_source(array $download): array|WP_Error
{
    if (!jl_value_enabled(jl_get_setting('download_remote_range_proxy', true))) return new WP_Error('jl_remote_range_disabled', '远程分段代理未启用。');
    $url = (string) ($download['url'] ?? '');
    if (!jl_is_http_url($url) || !wp_http_validate_url($url)) return new WP_Error('jl_download_unsafe_url', '远程资源地址无效。');
    $range = jl_remote_range_from_header();
    if (is_wp_error($range)) return $range;

    $cache_key = jl_remote_cache_key($url, $range['start'], $range['end']);
    $cache = trailingslashit(jl_remote_cache_dir()) . $cache_key . '.part';
    $meta_file = $cache . '.json';
    $lock_file = $cache . '.lock';
    $ttl = max(60, min(DAY_IN_SECONDS, (int) jl_get_setting('download_remote_cache_ttl', 1800)));
    $metadata = [];
    if (is_file($cache) && is_file($meta_file) && filemtime($cache) >= time() - $ttl) {
        $metadata = json_decode((string) file_get_contents($meta_file), true) ?: [];
    } else {
        $lock = fopen($lock_file, 'c');
        if (!$lock || !flock($lock, LOCK_EX)) return new WP_Error('jl_remote_lock', '无法锁定远程分段缓存。');
        clearstatcache(true, $cache);
        if (!(is_file($cache) && is_file($meta_file) && filemtime($cache) >= time() - $ttl)) {
            $temp = $cache . '.tmp-' . wp_generate_password(8, false, false);
            $request_headers = [
                'Range'=>'bytes=' . $range['start'] . '-' . $range['end'],
                'Accept-Encoding'=>'identity',
                'User-Agent'=>'JiuliuOpenTheme/' . JL_THEME_VERSION,
            ];
            if (function_exists('jl_object_storage_request_headers')) $request_headers = jl_object_storage_request_headers($url, 'GET', $request_headers);
            $response = wp_safe_remote_get($url, [
                'timeout'=>max(10, min(180, (int) jl_get_setting('download_remote_timeout', 60))),
                'redirection'=>3,
                'stream'=>true,
                'filename'=>$temp,
                'limit_response_size'=>($range['end'] - $range['start'] + 1) + 4096,
                'headers'=>$request_headers,
            ]);
            $code = is_wp_error($response) ? 0 : (int) wp_remote_retrieve_response_code($response);
            $content_range = is_wp_error($response) ? '' : (string) wp_remote_retrieve_header($response, 'content-range');
            if (is_wp_error($response) || $code !== 206 || !preg_match('/bytes\s+(\d+)-(\d+)\/(\d+|\*)/i', $content_range, $m)) {
                @unlink($temp); flock($lock, LOCK_UN); fclose($lock);
                return is_wp_error($response) ? $response : new WP_Error('jl_remote_range_unsupported', '远程资源不支持安全分段读取。');
            }
            $actual_start = (int) $m[1]; $actual_end = (int) $m[2]; $total = $m[3] === '*' ? 0 : (int) $m[3];
            if ($actual_start !== $range['start'] || $actual_end < $actual_start || !is_file($temp)) {
                @unlink($temp); flock($lock, LOCK_UN); fclose($lock);
                return new WP_Error('jl_remote_range_mismatch', '远程分段响应与请求不一致。');
            }
            @chmod($temp, 0640);
            if (!@rename($temp, $cache)) { @unlink($temp); flock($lock, LOCK_UN); fclose($lock); return new WP_Error('jl_remote_cache_write', '无法保存远程分段缓存。'); }
            $metadata = [
                'start'=>$actual_start,
                'end'=>$actual_end,
                'total'=>$total,
                'mime'=>sanitize_mime_type((string) wp_remote_retrieve_header($response, 'content-type')) ?: 'application/octet-stream',
                'created_at'=>time(),
            ];
            file_put_contents($meta_file, wp_json_encode($metadata, JSON_UNESCAPED_SLASHES));
        } else {
            $metadata = json_decode((string) file_get_contents($meta_file), true) ?: [];
        }
        flock($lock, LOCK_UN); fclose($lock);
    }

    if (!is_file($cache) || !$metadata) return new WP_Error('jl_remote_cache_missing', '远程分段缓存不可用。');
    $filename = sanitize_file_name((string) ($download['filename'] ?? ''));
    if ($filename === '') $filename = sanitize_file_name(basename((string) wp_parse_url($url, PHP_URL_PATH))) ?: 'download.bin';
    return [
        'path'=>$cache,
        'url'=>$url,
        'temporary'=>false,
        'filename'=>$filename,
        'mime'=>(string) ($metadata['mime'] ?? 'application/octet-stream'),
        'pre_ranged'=>true,
        'total_size'=>(int) ($metadata['total'] ?? 0),
        'range_start'=>(int) ($metadata['start'] ?? $range['start']),
        'range_end'=>(int) ($metadata['end'] ?? $range['end']),
    ];
}

function jl_cleanup_remote_range_cache(): int
{
    $dir = jl_remote_cache_dir();
    $ttl = max(60, min(7 * DAY_IN_SECONDS, (int) jl_get_setting('download_remote_cache_ttl', 1800)));
    $removed = 0;
    foreach ((array) glob(trailingslashit($dir) . '*') as $file) {
        if (!is_file($file) || filemtime($file) >= time() - $ttl) continue;
        if (@unlink($file)) $removed++;
    }
    return $removed;
}
add_action('jl_hourly_maintenance', 'jl_cleanup_remote_range_cache', 40);

add_filter('jl_theme_settings_schema', static function(array $schema): array {
    $schema['download_acceleration'] = ['title'=>'下载加速与集群', 'fields'=>[
        'download_offload_mode'=>['label'=>'本地文件发送方式','type'=>'select','default'=>'php','options'=>['php'=>'PHP 流式','x_accel'=>'Nginx X-Accel','x_sendfile'=>'Apache X-Sendfile','auto'=>'根据常量自动选择']],
        'download_offload_root'=>['label'=>'允许卸载的文件根目录','type'=>'text','default'=>''],
        'download_x_accel_prefix'=>['label'=>'Nginx Internal URI 前缀','type'=>'text','default'=>'/_jl_protected','depends'=>['download_offload_mode'=>'x_accel']],
        'download_x_sendfile_header'=>['label'=>'X-Sendfile Header','type'=>'text','default'=>'X-Sendfile','depends'=>['download_offload_mode'=>'x_sendfile']],
        'download_remote_range_proxy'=>['label'=>'远程对象存储分段回源','type'=>'checkbox','default'=>true],
        'download_remote_chunk_mb'=>['label'=>'单次远程分段上限','type'=>'number','default'=>16,'min'=>1,'max'=>128,'unit'=>'MB','depends'=>['download_remote_range_proxy'=>true]],
        'download_remote_cache_ttl'=>['label'=>'远程分段缓存时间','type'=>'number','default'=>1800,'min'=>60,'max'=>86400,'unit'=>'秒','depends'=>['download_remote_range_proxy'=>true]],
    ]];
    return $schema;
});
