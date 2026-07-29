<?php
/**
 * Forum board membership, follow-gated access, reports, bans and moderator workflow.
 */

defined('ABSPATH') || exit;

function jl_plate_config(int $plate_id): array
{
    return [
        'read_mode' => (string) get_post_meta($plate_id, '_jl_read_mode', true) ?: 'free',
        'post_mode' => (string) get_post_meta($plate_id, '_jl_post_mode', true) ?: 'login',
        'join_price' => jl_money(get_post_meta($plate_id, '_jl_join_price', true) ?: 0),
        'join_points' => max(0, (int) get_post_meta($plate_id, '_jl_join_points', true)),
        'membership_days' => max(0, (int) get_post_meta($plate_id, '_jl_membership_days', true)),
        'allow_comments' => !metadata_exists('post', $plate_id, '_jl_allow_comments') || (bool) get_post_meta($plate_id, '_jl_allow_comments', true),
        'require_certification' => (bool) get_post_meta($plate_id, '_jl_require_certification', true),
    ];
}

function jl_forum_post_plate_id(int $post_id): int
{
    return max(0, (int) get_post_meta($post_id, '_jl_plate_id', true));
}

function jl_is_plate_following(int $user_id, int $plate_id): bool
{
    return $user_id > 0 && jl_is_favorite($user_id, 'plate_follow', $plate_id);
}

function jl_toggle_plate_follow(int $user_id, int $plate_id): bool|WP_Error
{
    if (get_post_type($plate_id) !== 'plate') return new WP_Error('jl_plate_missing', '板块不存在。');
    return jl_toggle_favorite($user_id, 'plate_follow', $plate_id);
}

function jl_get_plate_membership(int $user_id, int $plate_id, bool $for_update = false): ?array
{
    global $wpdb;
    $lock = $for_update ? ' FOR UPDATE' : '';
    $row = $wpdb->get_row($wpdb->prepare(
        "SELECT * FROM " . jl_db_table('forum_memberships') . " WHERE user_id=%d AND plate_id=%d AND status='active' AND (expires_at IS NULL OR expires_at>%s) ORDER BY id DESC LIMIT 1{$lock}",
        $user_id, $plate_id, jl_now_mysql()
    ), ARRAY_A);
    return is_array($row) ? $row : null;
}

function jl_join_plate(int $user_id, int $plate_id, string $method = 'balance'): array|WP_Error
{
    if (!get_userdata($user_id) || get_post_type($plate_id) !== 'plate') return new WP_Error('jl_plate_invalid', '用户或板块不存在。');
    $config = jl_plate_config($plate_id);
    if (!in_array($method, ['balance','points','free'], true)) return new WP_Error('jl_join_method', '加入方式无效。');
    $days = (int) $config['membership_days'];
    $expires_at = $days > 0 ? gmdate('Y-m-d H:i:s', time() + $days * DAY_IN_SECONDS) : null;
    global $wpdb;
    $table = jl_db_table('forum_memberships');
    return jl_db_transaction(static function () use ($wpdb, $table, $user_id, $plate_id, $method, $config, $expires_at) {
        // One row per user and plate provides a real concurrency lock while
        // allowing an expired member to renew the same record safely.
        $existing = $wpdb->get_row($wpdb->prepare(
            "SELECT * FROM {$table} WHERE user_id=%d AND plate_id=%d LIMIT 1 FOR UPDATE",
            $user_id,
            $plate_id
        ), ARRAY_A);
        if (is_array($existing) && $existing['status'] === 'active' && (empty($existing['expires_at']) || strtotime((string) $existing['expires_at']) > time())) {
            return $existing;
        }
        if ($method === 'balance' && (float) $config['join_price'] > 0) {
            $debit = jl_debit_account($user_id, 'balance', $config['join_price'], 'forum_membership', $plate_id, 'plate:balance:' . $plate_id . ':' . $user_id . ':' . jl_random_token(8), '加入板块 ' . get_the_title($plate_id));
            if (is_wp_error($debit)) return $debit;
        } elseif ($method === 'points' && (int) $config['join_points'] > 0) {
            $debit = jl_debit_account($user_id, 'points', (int) $config['join_points'], 'forum_membership', $plate_id, 'plate:points:' . $plate_id . ':' . $user_id . ':' . jl_random_token(8), '加入板块 ' . get_the_title($plate_id));
            if (is_wp_error($debit)) return $debit;
        } elseif ($method === 'free' && ((float) $config['join_price'] > 0 || (int) $config['join_points'] > 0)) {
            return new WP_Error('jl_plate_paid', '该板块需要付费或积分加入。');
        }
        $row = [
            'status'=>'active','access_type'=>$method,
            'amount'=>$method === 'balance' ? $config['join_price'] : '0.00',
            'points'=>$method === 'points' ? (int) $config['join_points'] : 0,
            'order_id'=>0,'starts_at'=>jl_now_mysql(),'expires_at'=>$expires_at,'created_at'=>jl_now_mysql(),
        ];
        if (is_array($existing)) {
            $ok = $wpdb->update($table, $row, ['id'=>(int) $existing['id']], ['%s','%s','%s','%d','%d','%s','%s','%s'], ['%d']);
            $membership_id = (int) $existing['id'];
        } else {
            $row['user_id']=$user_id; $row['plate_id']=$plate_id;
            $ok = $wpdb->insert($table, $row, ['%s','%s','%s','%d','%d','%s','%s','%s','%d','%d']);
            $membership_id = (int) $wpdb->insert_id;
        }
        if ($ok === false) return new WP_Error('jl_plate_join_failed', '加入板块失败。');
        $membership = $wpdb->get_row($wpdb->prepare("SELECT * FROM {$table} WHERE id=%d", $membership_id), ARRAY_A) ?: [];
        do_action('jl_plate_joined', $user_id, $plate_id, $membership);
        return $membership;
    });
}

function jl_user_is_forum_banned(int $user_id, string $scope = 'forum', int $object_id = 0): bool
{
    if ($user_id <= 0) return false;
    global $wpdb;
    $table = jl_db_table('user_bans');
    $now = jl_now_mysql();
    $count = (int) $wpdb->get_var($wpdb->prepare(
        "SELECT COUNT(*) FROM {$table} WHERE user_id=%d AND status='active' AND (expires_at IS NULL OR expires_at>%s) AND (scope='site' OR scope=%s OR (scope='plate' AND object_id=%d))",
        $user_id, $now, $scope, $object_id
    ));
    return $count > 0;
}

function jl_can_read_plate(int $plate_id, int $user_id = 0): bool
{
    $user_id = $user_id ?: get_current_user_id();
    if (user_can($user_id, 'manage_options') || user_can($user_id, 'jl_moderate_forum')) return true;
    if (jl_user_is_forum_banned($user_id, 'forum', $plate_id)) return false;
    $config = jl_plate_config($plate_id);
    if ($config['require_certification'] && !$user_id) return false;
    if ($config['require_certification'] && !jl_get_user_certification($user_id)) return false;
    return match ($config['read_mode']) {
        'login' => $user_id > 0,
        'follow' => jl_is_plate_following($user_id, $plate_id),
        'member', 'paid' => (bool) jl_get_plate_membership($user_id, $plate_id),
        default => true,
    };
}

function jl_can_post_to_plate(int $plate_id, int $user_id = 0): bool
{
    $user_id = $user_id ?: get_current_user_id();
    if ($user_id <= 0 || jl_user_is_forum_banned($user_id, 'forum', $plate_id)) return false;
    if (user_can($user_id, 'manage_options') || user_can($user_id, 'jl_moderate_forum') || jl_user_moderates_plate($user_id, $plate_id)) return true;
    $config = jl_plate_config($plate_id);
    if ($config['require_certification'] && !jl_get_user_certification($user_id)) return false;
    return match ($config['post_mode']) {
        'follow' => jl_is_plate_following($user_id, $plate_id),
        'member', 'paid' => (bool) jl_get_plate_membership($user_id, $plate_id),
        default => true,
    };
}

function jl_user_moderates_plate(int $user_id, int $plate_id): bool
{
    $plates = array_map('intval', (array) get_user_meta($user_id, '_jl_forum_moderator_plates', true));
    return in_array($plate_id, $plates, true);
}

function jl_submit_forum_report(int $reporter_id, string $object_type, int $object_id, string $reason, string $details = ''): array|WP_Error
{
    if (!in_array($object_type, ['post','comment','user','plate','message'], true)) return new WP_Error('jl_report_type', '举报对象类型无效。');
    $reason = jl_clean_text($reason, 80);
    $details = sanitize_textarea_field($details);
    if ($reason === '') return new WP_Error('jl_report_reason', '请选择或填写举报原因。');
    global $wpdb;
    $table = jl_db_table('forum_reports');
    $existing = $wpdb->get_var($wpdb->prepare("SELECT id FROM {$table} WHERE reporter_id=%d AND object_type=%s AND object_id=%d AND status='pending'", $reporter_id, $object_type, $object_id));
    if ($existing) return new WP_Error('jl_report_duplicate', '你已经举报过该内容，正在处理中。');
    $ok = $wpdb->insert($table, [
        'reporter_id'=>$reporter_id,'object_type'=>$object_type,'object_id'=>$object_id,'reason'=>$reason,
        'details'=>$details,'status'=>'pending','created_at'=>jl_now_mysql(),'updated_at'=>jl_now_mysql(),
    ], ['%d','%s','%d','%s','%s','%s','%s','%s']);
    if (!$ok) return new WP_Error('jl_report_failed', '举报提交失败。');
    do_action('jl_forum_report_submitted', (int) $wpdb->insert_id, $reporter_id, $object_type, $object_id);
    return $wpdb->get_row($wpdb->prepare("SELECT * FROM {$table} WHERE id=%d", (int) $wpdb->insert_id), ARRAY_A) ?: [];
}

function jl_resolve_forum_report(int $report_id, string $decision, string $note = ''): array|WP_Error
{
    if (!current_user_can('jl_moderate_forum') && !current_user_can('manage_options')) return new WP_Error('jl_forbidden', '没有举报处理权限。');
    if (!in_array($decision, ['resolved','rejected'], true)) return new WP_Error('jl_report_decision', '处理决定无效。');
    global $wpdb;
    $table = jl_db_table('forum_reports');
    $row = $wpdb->get_row($wpdb->prepare("SELECT * FROM {$table} WHERE id=%d", $report_id), ARRAY_A);
    if (!is_array($row)) return new WP_Error('jl_report_missing', '举报不存在。');
    $wpdb->update($table, ['status'=>$decision,'admin_note'=>sanitize_textarea_field($note),'handled_by'=>get_current_user_id(),'handled_at'=>jl_now_mysql(),'updated_at'=>jl_now_mysql()], ['id'=>$report_id]);
    jl_add_notification((int) $row['reporter_id'], 'report_' . $decision, '举报处理结果', $note ?: ($decision === 'resolved' ? '举报已处理。' : '举报未被采纳。'), 'report', $report_id, get_current_user_id());
    do_action('jl_forum_report_resolved', $report_id, $decision, $row);
    return array_merge($row, ['status'=>$decision]);
}

function jl_ban_user(int $user_id, string $scope, int $object_id, string $reason, ?string $expires_at = null): array|WP_Error
{
    if (!current_user_can('jl_moderate_forum') && !current_user_can('manage_options')) return new WP_Error('jl_forbidden', '没有封禁权限。');
    if ($user_id === get_current_user_id() || user_can($user_id, 'manage_options')) return new WP_Error('jl_ban_protected', '不能封禁当前管理员或其他管理员。');
    if (!in_array($scope, ['site','forum','plate','comment'], true)) return new WP_Error('jl_ban_scope', '封禁范围无效。');
    global $wpdb;
    $table = jl_db_table('user_bans');
    $ok = $wpdb->insert($table, [
        'user_id'=>$user_id,'scope'=>$scope,'object_id'=>$object_id,'reason'=>sanitize_textarea_field($reason),
        'status'=>'active','created_by'=>get_current_user_id(),'created_at'=>jl_now_mysql(),'expires_at'=>$expires_at,
    ], ['%d','%s','%d','%s','%s','%d','%s','%s']);
    if (!$ok) return new WP_Error('jl_ban_failed', '封禁失败。');
    $ban_id = (int) $wpdb->insert_id;
    jl_add_notification($user_id, 'user_banned', '账号权限受限', $reason ?: '你的社区权限已被限制。', 'ban', $ban_id, get_current_user_id());
    do_action('jl_user_banned', $user_id, $scope, $object_id, $expires_at);
    return $wpdb->get_row($wpdb->prepare("SELECT * FROM {$table} WHERE id=%d", $ban_id), ARRAY_A) ?: [];
}

function jl_unban_user(int $ban_id): bool|WP_Error
{
    if (!current_user_can('jl_moderate_forum') && !current_user_can('manage_options')) return new WP_Error('jl_forbidden', '没有解除封禁权限。');
    global $wpdb;
    return $wpdb->update(jl_db_table('user_bans'), ['status'=>'revoked','revoked_at'=>jl_now_mysql(),'revoked_by'=>get_current_user_id()], ['id'=>$ban_id]) !== false;
}

function jl_submit_moderator_application(int $user_id, int $plate_id, string $statement): array|WP_Error
{
    if (!jl_value_enabled(jl_get_theme_value('forum_moderator_apply', true))) return new WP_Error('jl_moderator_apply_closed', '版主申请已关闭。');
    if (get_post_type($plate_id) !== 'plate') return new WP_Error('jl_plate_missing', '板块不存在。');
    if (mb_strlen(trim($statement)) < 20) return new WP_Error('jl_application_short', '申请说明至少需要 20 个字。');
    global $wpdb;
    $table = jl_db_table('moderator_applications');
    $existing = $wpdb->get_var($wpdb->prepare("SELECT id FROM {$table} WHERE user_id=%d AND plate_id=%d AND status='pending'", $user_id, $plate_id));
    if ($existing) return new WP_Error('jl_application_exists', '已有待审核申请。');
    $wpdb->insert($table, ['user_id'=>$user_id,'plate_id'=>$plate_id,'statement'=>sanitize_textarea_field($statement),'status'=>'pending','created_at'=>jl_now_mysql(),'updated_at'=>jl_now_mysql()]);
    return $wpdb->get_row($wpdb->prepare("SELECT * FROM {$table} WHERE id=%d", (int) $wpdb->insert_id), ARRAY_A) ?: [];
}

function jl_review_moderator_application(int $application_id, string $decision, string $note = ''): array|WP_Error
{
    if (!current_user_can('manage_options')) return new WP_Error('jl_forbidden', '没有版主审核权限。');
    if (!in_array($decision, ['approve','reject'], true)) return new WP_Error('jl_application_decision', '审核决定无效。');
    global $wpdb;
    $table = jl_db_table('moderator_applications');
    $row = $wpdb->get_row($wpdb->prepare("SELECT * FROM {$table} WHERE id=%d", $application_id), ARRAY_A);
    if (!is_array($row)) return new WP_Error('jl_application_missing', '申请不存在。');
    $status = $decision === 'approve' ? 'approved' : 'rejected';
    $wpdb->update($table, ['status'=>$status,'admin_note'=>sanitize_textarea_field($note),'reviewed_by'=>get_current_user_id(),'reviewed_at'=>jl_now_mysql(),'updated_at'=>jl_now_mysql()], ['id'=>$application_id]);
    if ($decision === 'approve') {
        $plates = array_unique(array_merge(array_map('intval', (array) get_user_meta((int) $row['user_id'], '_jl_forum_moderator_plates', true)), [(int) $row['plate_id']]));
        update_user_meta((int) $row['user_id'], '_jl_forum_moderator_plates', $plates);
    }
    jl_add_notification((int) $row['user_id'], 'moderator_' . $status, '版主申请结果', $note ?: ($decision === 'approve' ? '申请已通过。' : '申请未通过。'), 'plate', (int) $row['plate_id'], get_current_user_id());
    $result = array_merge($row, ['status'=>$status, 'admin_note'=>sanitize_textarea_field($note), 'reviewed_by'=>get_current_user_id()]);
    do_action('jl_moderator_application_reviewed', $application_id, $result, $decision);
    return $result;
}

add_action('add_meta_boxes_plate', static function (): void {
    add_meta_box('jl_plate_access', '九流：板块权限与成员', static function (WP_Post $post): void {
        wp_nonce_field('jl_save_plate_access', 'jl_plate_access_nonce'); $c=jl_plate_config($post->ID); ?>
        <p><label>阅读权限<select class="widefat" name="jl_read_mode"><?php foreach(['free'=>'公开','login'=>'登录后','follow'=>'关注后','member'=>'加入成员后','paid'=>'付费成员后'] as $v=>$l): ?><option value="<?php echo esc_attr($v); ?>" <?php selected($c['read_mode'],$v); ?>><?php echo esc_html($l); ?></option><?php endforeach; ?></select></label></p>
        <p><label>发布权限<select class="widefat" name="jl_post_mode"><?php foreach(['login'=>'登录用户','follow'=>'关注后','member'=>'加入成员后','paid'=>'付费成员后'] as $v=>$l): ?><option value="<?php echo esc_attr($v); ?>" <?php selected($c['post_mode'],$v); ?>><?php echo esc_html($l); ?></option><?php endforeach; ?></select></label></p>
        <p><label>加入价格（元）<input class="widefat" type="number" min="0" step="0.01" name="jl_join_price" value="<?php echo esc_attr($c['join_price']); ?>"></label></p>
        <p><label>加入积分<input class="widefat" type="number" min="0" name="jl_join_points" value="<?php echo (int)$c['join_points']; ?>"></label></p>
        <p><label>成员有效期（0=永久）<input class="widefat" type="number" min="0" name="jl_membership_days" value="<?php echo (int)$c['membership_days']; ?>"></label></p>
        <p><label><input type="checkbox" name="jl_require_certification" value="1" <?php checked($c['require_certification']); ?>> 仅认证用户可加入/发帖</label></p>
        <?php
    }, 'plate', 'side', 'high');
});

add_action('save_post_plate', static function (int $post_id): void {
    if (!isset($_POST['jl_plate_access_nonce']) || !wp_verify_nonce((string) $_POST['jl_plate_access_nonce'], 'jl_save_plate_access') || !current_user_can('edit_post',$post_id)) return;
    $read = sanitize_key((string) ($_POST['jl_read_mode'] ?? 'free')); $post = sanitize_key((string) ($_POST['jl_post_mode'] ?? 'login'));
    update_post_meta($post_id, '_jl_read_mode', in_array($read,['free','login','follow','member','paid'],true)?$read:'free');
    update_post_meta($post_id, '_jl_post_mode', in_array($post,['login','follow','member','paid'],true)?$post:'login');
    update_post_meta($post_id, '_jl_join_price', jl_money(max(0,(float)($_POST['jl_join_price']??0))));
    update_post_meta($post_id, '_jl_join_points', max(0,(int)($_POST['jl_join_points']??0)));
    update_post_meta($post_id, '_jl_membership_days', max(0,(int)($_POST['jl_membership_days']??0)));
    !empty($_POST['jl_require_certification']) ? update_post_meta($post_id,'_jl_require_certification',1) : delete_post_meta($post_id,'_jl_require_certification');
});

add_filter('the_content', static function (string $content): string {
    if (!is_singular('plate') || !in_the_loop() || !is_main_query()) return $content;
    $plate_id=get_the_ID(); $c=jl_plate_config($plate_id); $user_id=get_current_user_id();
    $actions='<div class="jl-plate-actions">';
    if ($user_id) {
        $actions.='<button class="jl-button jl-button--ghost" data-jl-plate-follow data-plate-id="'.$plate_id.'">'.(jl_is_plate_following($user_id,$plate_id)?'取消关注':'关注板块').'</button>';
        if (!jl_get_plate_membership($user_id,$plate_id) && ((float)$c['join_price']>0 || (int)$c['join_points']>0)) {
            if ((float)$c['join_price']>0) $actions.='<button class="jl-button" data-jl-plate-join data-plate-id="'.$plate_id.'" data-method="balance">余额加入 ¥'.esc_html($c['join_price']).'</button>';
            if ((int)$c['join_points']>0) $actions.='<button class="jl-button jl-button--secondary" data-jl-plate-join data-plate-id="'.$plate_id.'" data-method="points">积分加入 '.(int)$c['join_points'].'</button>';
        }
    } else $actions.='<a class="jl-button" href="'.esc_url(wp_login_url(get_permalink())).'">登录后加入</a>';
    return $content.$actions.'<span class="jl-action-message"></span></div>';
}, 30);

add_action('template_redirect', static function (): void {
    if (is_singular('plate') && !jl_can_read_plate(get_queried_object_id())) wp_die('你没有查看该板块的权限。','访问受限',['response'=>403]);
    if (is_singular('forum_post')) { $plate=jl_forum_post_plate_id(get_queried_object_id()); if ($plate>0 && !jl_can_read_plate($plate)) wp_die('你没有查看该帖所属板块的权限。','访问受限',['response'=>403]); }
});

add_filter('comments_open', static function (bool $open, int $post_id): bool {
    if (get_post_type($post_id)!=='forum_post') return $open;
    $plate=jl_forum_post_plate_id($post_id); if ($plate && !jl_plate_config($plate)['allow_comments']) return false;
    return !jl_user_is_forum_banned(get_current_user_id(),'comment',$plate) && $open;
}, 20, 2);

add_action('wp_ajax_jl_plate_follow', static function (): void { jl_verify_ajax_nonce(); jl_require_login_json(); $r=jl_toggle_plate_follow(get_current_user_id(),(int)($_POST['plate_id']??0)); jl_send_result($r,$r?'已关注板块。':'已取消关注。'); });
add_action('wp_ajax_jl_plate_join', static function (): void { jl_verify_ajax_nonce(); jl_require_login_json(); jl_send_result(jl_join_plate(get_current_user_id(),(int)($_POST['plate_id']??0),sanitize_key((string)($_POST['method']??'free'))),'已加入板块。'); });
add_action('wp_ajax_jl_forum_report', static function (): void { jl_verify_ajax_nonce(); jl_require_login_json(); jl_send_result(jl_submit_forum_report(get_current_user_id(),sanitize_key((string)($_POST['object_type']??'post')),(int)($_POST['object_id']??0),(string)($_POST['reason']??''),(string)($_POST['details']??'')),'举报已提交。'); });

add_action('jl_daily_maintenance', static function (): void {
    global $wpdb; $now=jl_now_mysql();
    $wpdb->query($wpdb->prepare("UPDATE " . jl_db_table('forum_memberships') . " SET status='expired' WHERE status='active' AND expires_at IS NOT NULL AND expires_at<=%s",$now));
    $wpdb->query($wpdb->prepare("UPDATE " . jl_db_table('user_bans') . " SET status='expired' WHERE status='active' AND expires_at IS NOT NULL AND expires_at<=%s",$now));
}, 25);

function jl_report_button_shortcode(array $atts): string
{
    if(!is_user_logged_in())return '';$atts=shortcode_atts(['object_type'=>get_post_type()==='forum_post'?'post':'user','object_id'=>get_the_ID()],$atts,'jl_report_button');
    return '<button type="button" class="jl-link-button" data-jl-report data-object-type="'.esc_attr(sanitize_key((string)$atts['object_type'])).'" data-object-id="'.(int)$atts['object_id'].'">举报</button>';
}
add_shortcode('jl_report_button','jl_report_button_shortcode');

add_filter('the_content',static function(string $content):string{
    if(is_singular('forum_post')&&in_the_loop()&&is_main_query()&&is_user_logged_in())$content.='<div class="jl-content-tools">'.do_shortcode('[jl_report_button object_type="post" object_id="'.get_the_ID().'"]').'</div>';
    return $content;
},90);

add_filter('comment_text',static function(string $text,?WP_Comment $comment=null):string{
    if($comment&&get_post_type((int)$comment->comment_post_ID)==='forum_post'&&is_user_logged_in())$text.='<div class="jl-content-tools">'.do_shortcode('[jl_report_button object_type="comment" object_id="'.(int)$comment->comment_ID.'"]').'</div>';
    return $text;
},90,2);
