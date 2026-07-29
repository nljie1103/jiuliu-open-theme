<?php
/** After-sale evidence, SLA, audit trail, and pluggable logistics tracking. */

defined('ABSPATH') || exit;

function jl_validate_after_sale_evidence_ids(array $ids, int $user_id): array|WP_Error
{
    $max = max(1, min(20, (int) jl_get_setting('after_sale_evidence_max_files', 8)));
    $max_mb = max(1, min(500, (int) jl_get_setting('after_sale_evidence_max_mb', 30)));
    $allowed = ['image/','video/','application/pdf'];
    $clean = [];
    foreach (array_slice(array_values(array_unique(array_filter(array_map('intval', $ids)))), 0, $max) as $id) {
        $attachment = get_post($id);
        if (!$attachment || $attachment->post_type !== 'attachment') return new WP_Error('jl_evidence_missing', '售后凭证附件不存在。');
        if (!user_can($user_id, 'manage_options') && (int) $attachment->post_author !== $user_id) return new WP_Error('jl_evidence_owner', '不能提交其他用户的附件。');
        $mime = (string) get_post_mime_type($id);
        $ok = false; foreach ($allowed as $prefix) if (str_starts_with($mime, $prefix)) { $ok = true; break; }
        if (!$ok) return new WP_Error('jl_evidence_type', '售后凭证仅支持图片、视频或 PDF。');
        $path = (string) get_attached_file($id, true);
        if ($path !== '' && is_file($path) && filesize($path) > $max_mb * MB_IN_BYTES) return new WP_Error('jl_evidence_size', '单个售后凭证超过大小限制。');
        $clean[] = $id;
    }
    return $clean;
}

function jl_after_sale_sla_deadlines(?int $base = null): array
{
    $base = $base ?: time();
    $response_hours = max(1, min(720, (int) jl_get_setting('after_sale_first_response_hours', 24)));
    $resolution_hours = max($response_hours, min(2160, (int) jl_get_setting('after_sale_resolution_hours', 168)));
    return [
        'first_response_due_at'=>gmdate('Y-m-d H:i:s', $base + $response_hours * HOUR_IN_SECONDS),
        'resolve_due_at'=>gmdate('Y-m-d H:i:s', $base + $resolution_hours * HOUR_IN_SECONDS),
    ];
}

function jl_after_sale_audit(int $after_sale_id, string $action, int $actor_id = 0, array $payload = []): void
{
    global $wpdb;
    $wpdb->insert(jl_db_table('after_sale_audit'), [
        'after_sale_id'=>$after_sale_id,
        'actor_id'=>$actor_id,
        'action'=>sanitize_key($action),
        'payload'=>jl_json_encode(jl_redact_sensitive_array($payload)),
        'ip_hash'=>jl_request_ip_hash(),
        'created_at'=>jl_now_mysql(),
    ], ['%d','%d','%s','%s','%s','%s']);
}

function jl_after_sale_store_evidence(int $after_sale_id, int $user_id, array $ids, string $context = 'request'): array|WP_Error
{
    $validated = jl_validate_after_sale_evidence_ids($ids, $user_id);
    if (is_wp_error($validated)) return $validated;
    global $wpdb;
    foreach ($validated as $id) {
        $path = (string) get_attached_file($id, true);
        $wpdb->query($wpdb->prepare(
            'INSERT IGNORE INTO ' . jl_db_table('after_sale_evidence') . ' (after_sale_id,attachment_id,user_id,context,mime_type,file_size,sha256,created_at) VALUES (%d,%d,%d,%s,%s,%d,%s,%s)',
            $after_sale_id, $id, $user_id, sanitize_key($context), (string) get_post_mime_type($id),
            ($path !== '' && is_file($path)) ? (int) filesize($path) : 0,
            ($path !== '' && is_file($path)) ? hash_file('sha256', $path) : '', jl_now_mysql()
        ));
    }
    if ($validated) jl_after_sale_audit($after_sale_id, 'evidence_added', $user_id, ['ids'=>$validated,'context'=>$context]);
    return $validated;
}

function jl_get_after_sale_evidence(int $after_sale_id): array
{
    global $wpdb;
    $rows = $wpdb->get_results($wpdb->prepare('SELECT * FROM ' . jl_db_table('after_sale_evidence') . ' WHERE after_sale_id=%d ORDER BY id ASC', $after_sale_id), ARRAY_A);
    return is_array($rows) ? $rows : [];
}

add_action('jl_after_sale_requested', static function(int $after_sale_id, array $order, array $normalized): void {
    global $wpdb;
    $sale = jl_get_after_sale($after_sale_id);
    if (!$sale) return;
    $deadlines = jl_after_sale_sla_deadlines();
    $wpdb->update(jl_db_table('after_sales'), array_merge($deadlines, ['sla_state'=>'on_time']), ['id'=>$after_sale_id], ['%s','%s','%s'], ['%d']);
    if (!empty($sale['evidence_ids'])) jl_after_sale_store_evidence($after_sale_id, (int) $sale['user_id'], $sale['evidence_ids'], 'request');
    jl_after_sale_audit($after_sale_id, 'requested', (int) $sale['user_id'], ['type'=>$sale['type'],'amount'=>$sale['requested_amount']]);
}, 20, 3);

add_action('jl_after_sale_message_added', static function(int $after_sale_id, array $message): void {
    $ids = is_array($message['attachment_ids'] ?? null) ? $message['attachment_ids'] : [];
    if ($ids) jl_after_sale_store_evidence($after_sale_id, (int) ($message['user_id'] ?? 0), $ids, 'message');
    $sale = jl_get_after_sale($after_sale_id);
    if (!$sale) return;
    if (user_can((int) ($message['user_id'] ?? 0), 'manage_options') && empty($sale['first_responded_at'])) {
        global $wpdb;
        $wpdb->update(jl_db_table('after_sales'), ['first_responded_at'=>jl_now_mysql()], ['id'=>$after_sale_id], ['%s'], ['%d']);
    }
    jl_after_sale_audit($after_sale_id, 'message', (int) ($message['user_id'] ?? 0), ['message_id'=>(int)($message['id']??0)]);
}, 20, 2);

add_action('jl_after_sale_processed', static function(int $after_sale_id, string $status, array $previous): void {
    global $wpdb;
    $data=[];
    if (empty($previous['first_responded_at'])) $data['first_responded_at']=jl_now_mysql();
    if (in_array($status, ['completed','rejected'], true)) $data['resolved_at']=jl_now_mysql();
    if ($data) $wpdb->update(jl_db_table('after_sales'), $data, ['id'=>$after_sale_id]);
    jl_after_sale_audit($after_sale_id, 'status_' . $status, get_current_user_id(), ['previous'=>$previous['status']??'']);
}, 20, 3);

/** Mark refund/replacement terminal events as resolved even when they bypass the generic processor. */
add_action('jl_after_sale_refunded', static function(int $after_sale_id): void {
    global $wpdb;
    $sale = jl_get_after_sale($after_sale_id);
    if (!$sale) return;
    $now = jl_now_mysql();
    $data = ['resolved_at'=>$now, 'sla_state'=>'resolved'];
    if (empty($sale['first_responded_at'])) $data['first_responded_at'] = $now;
    $wpdb->update(jl_db_table('after_sales'), $data, ['id'=>$after_sale_id]);
    jl_after_sale_audit($after_sale_id, 'refunded_resolved', get_current_user_id());
}, 30, 1);

add_action('jl_after_sale_replacement_created', static function(int $after_sale_id, array|int $replacement_order): void {
    $replacement_order_id = is_array($replacement_order) ? (int) ($replacement_order['id'] ?? 0) : (int) $replacement_order;
    jl_after_sale_audit($after_sale_id, 'replacement_created', get_current_user_id(), ['replacement_order_id'=>$replacement_order_id]);
}, 20, 2);

function jl_check_after_sale_sla(): int
{
    global $wpdb;
    $table = jl_db_table('after_sales');
    $now = jl_now_mysql();
    $rows = $wpdb->get_results($wpdb->prepare(
        "SELECT * FROM {$table} WHERE status NOT IN ('completed','rejected','cancelled') AND ((first_responded_at IS NULL AND first_response_due_at<%s) OR resolve_due_at<%s) LIMIT 500",
        $now, $now
    ), ARRAY_A);
    $changed=0;
    foreach ((array) $rows as $row) {
        $state = empty($row['first_responded_at']) && !empty($row['first_response_due_at']) && $row['first_response_due_at'] < $now ? 'response_overdue' : 'resolution_overdue';
        if (($row['sla_state'] ?? '') === $state) continue;
        $wpdb->update($table, ['sla_state'=>$state], ['id'=>(int)$row['id']], ['%s'], ['%d']);
        jl_add_notification((int)$row['user_id'], 'after_sale_sla', '售后处理时效提醒', '售后单 #' . (int)$row['id'] . ' 当前状态：' . $state, 'after_sale', (int)$row['id'], 0);
        jl_after_sale_audit((int)$row['id'], 'sla_' . $state, 0);
        $changed++;
    }
    return $changed;
}
add_action('jl_hourly_maintenance', 'jl_check_after_sale_sla', 50);

function jl_tracking_providers(): array
{
    return (array) apply_filters('jl_tracking_providers', [
        'manual'=>['label'=>'手动维护','callback'=>null],
        'generic_json'=>['label'=>'通用 JSON 物流接口','callback'=>'jl_tracking_generic_json'],
    ]);
}

function jl_tracking_generic_json(array $shipment): array|WP_Error
{
    $url = trim((string) jl_get_setting('tracking_api_url', ''));
    if (!jl_is_http_url($url) || !wp_http_validate_url($url)) return new WP_Error('jl_tracking_url', '物流查询接口未配置。');
    $secret = (string) jl_get_setting('tracking_api_secret', '');
    $body = ['company'=>$shipment['company'],'tracking_no'=>$shipment['tracking_no']];
    $response = wp_safe_remote_post($url, [
        'timeout'=>max(3,min(30,(int)jl_get_setting('tracking_api_timeout',8))),
        'headers'=>array_filter(['Content-Type'=>'application/json','Authorization'=>$secret!==''?'Bearer '.$secret:'']),
        'body'=>wp_json_encode($body, JSON_UNESCAPED_UNICODE|JSON_UNESCAPED_SLASHES),
    ]);
    if (is_wp_error($response)) return $response;
    $data=json_decode((string)wp_remote_retrieve_body($response),true);$code=(int)wp_remote_retrieve_response_code($response);
    if ($code<200||$code>=300||!is_array($data)) return new WP_Error('jl_tracking_response','物流接口响应无效。');
    return ['status'=>sanitize_key((string)($data['status']??'in_transit')),'events'=>array_slice((array)($data['events']??[]),0,100),'raw'=>$data];
}

function jl_refresh_shipping_tracking(int $shipping_event_id): array|WP_Error
{
    global $wpdb;
    $shipment=$wpdb->get_row($wpdb->prepare('SELECT * FROM '.jl_db_table('shipping_events').' WHERE id=%d',$shipping_event_id),ARRAY_A);
    if(!is_array($shipment))return new WP_Error('jl_tracking_missing','物流记录不存在。');
    $provider=sanitize_key((string)jl_get_setting('tracking_provider','manual'));$providers=jl_tracking_providers();
    if(!isset($providers[$provider]))return new WP_Error('jl_tracking_provider','物流服务商不存在。');
    $callback=$providers[$provider]['callback']??null;
    if(!$callback||!is_callable($callback))return new WP_Error('jl_tracking_manual','当前物流记录需要手动维护。');
    $result=call_user_func($callback,$shipment);if(is_wp_error($result))return $result;
    $wpdb->replace(jl_db_table('tracking_cache'),[
        'shipping_event_id'=>$shipping_event_id,'provider'=>$provider,'status'=>sanitize_key((string)($result['status']??'in_transit')),
        'events'=>jl_json_encode($result['events']??[]),'raw_payload'=>jl_json_encode(jl_redact_sensitive_array((array)($result['raw']??[]))),
        'checked_at'=>jl_now_mysql(),'next_check_at'=>gmdate('Y-m-d H:i:s',time()+max(300,(int)jl_get_setting('tracking_poll_minutes',60))*MINUTE_IN_SECONDS),
    ],['%d','%s','%s','%s','%s','%s','%s']);
    $wpdb->update(jl_db_table('shipping_events'),['status'=>sanitize_key((string)($result['status']??'in_transit')),'updated_at'=>jl_now_mysql()],['id'=>$shipping_event_id],['%s','%s'],['%d']);
    do_action('jl_shipping_tracking_updated',$shipping_event_id,$result);
    return $result;
}

function jl_poll_shipping_tracking(): int
{
    global $wpdb;
    if((string)jl_get_setting('tracking_provider','manual')==='manual')return 0;
    $rows=$wpdb->get_col($wpdb->prepare(
        'SELECT s.id FROM '.jl_db_table('shipping_events').' s LEFT JOIN '.jl_db_table('tracking_cache')." c ON c.shipping_event_id=s.id WHERE s.tracking_no<>'' AND s.status NOT IN ('delivered','closed') AND (c.next_check_at IS NULL OR c.next_check_at<=%s) LIMIT 100",
        jl_now_mysql()
    ));$count=0;foreach((array)$rows as $id)if(!is_wp_error(jl_refresh_shipping_tracking((int)$id)))$count++;return $count;
}
add_action('jl_hourly_maintenance','jl_poll_shipping_tracking',60);

add_filter('jl_theme_settings_schema',static function(array $schema):array{
    $schema['after_sale_service']=['title'=>'售后服务与物流','fields'=>[
        'after_sale_first_response_hours'=>['label'=>'首次响应 SLA','type'=>'number','default'=>24,'min'=>1,'max'=>720,'unit'=>'小时'],
        'after_sale_resolution_hours'=>['label'=>'处理完成 SLA','type'=>'number','default'=>168,'min'=>1,'max'=>2160,'unit'=>'小时'],
        'after_sale_evidence_max_files'=>['label'=>'凭证最多文件数','type'=>'number','default'=>8,'min'=>1,'max'=>20],
        'after_sale_evidence_max_mb'=>['label'=>'单个凭证大小','type'=>'number','default'=>30,'min'=>1,'max'=>500,'unit'=>'MB'],
        'tracking_provider'=>['label'=>'物流轨迹服务','type'=>'select','default'=>'manual','options'=>array_map(static fn($row)=>(string)($row['label']??''),jl_tracking_providers())],
        'tracking_api_url'=>['label'=>'通用物流 JSON 接口','type'=>'url','default'=>'','depends'=>['tracking_provider'=>'generic_json']],
        'tracking_api_secret'=>['label'=>'物流接口密钥','type'=>'password','default'=>'','depends'=>['tracking_provider'=>'generic_json']],
        'tracking_api_timeout'=>['label'=>'物流接口超时','type'=>'number','default'=>8,'min'=>3,'max'=>30,'unit'=>'秒','depends'=>['tracking_provider'=>'generic_json']],
        'tracking_poll_minutes'=>['label'=>'物流轮询间隔','type'=>'number','default'=>60,'min'=>5,'max'=>1440,'unit'=>'分钟','depends'=>['tracking_provider'=>'generic_json']],
    ]];return $schema;
});
