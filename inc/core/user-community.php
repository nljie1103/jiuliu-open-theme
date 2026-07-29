<?php
/**
 * User badges, certification workflow, public rankings and profile extensions.
 */

defined('ABSPATH') || exit;

function jl_get_badges(bool $enabled_only = true): array
{
    global $wpdb;
    $where = $enabled_only ? ' WHERE enabled=1' : '';
    $rows = $wpdb->get_results('SELECT * FROM ' . jl_db_table('badges') . $where . ' ORDER BY sort_order ASC,id ASC', ARRAY_A);
    return is_array($rows) ? $rows : [];
}

function jl_get_badge(int|string $identifier): ?array
{
    global $wpdb;
    $table = jl_db_table('badges');
    $sql = is_numeric($identifier)
        ? $wpdb->prepare("SELECT * FROM {$table} WHERE id=%d LIMIT 1", (int) $identifier)
        : $wpdb->prepare("SELECT * FROM {$table} WHERE slug=%s LIMIT 1", sanitize_key((string) $identifier));
    $row = $wpdb->get_row($sql, ARRAY_A);
    return is_array($row) ? $row : null;
}

function jl_save_badge(array $data, int $badge_id = 0): array|WP_Error
{
    if (!current_user_can('manage_options')) return new WP_Error('jl_forbidden', '没有徽章管理权限。');
    global $wpdb;
    $table = jl_db_table('badges');
    $slug = sanitize_key((string) ($data['slug'] ?? ''));
    $name = jl_clean_text($data['name'] ?? '', 80);
    if ($slug === '' || $name === '') return new WP_Error('jl_badge_invalid', '徽章标识和名称不能为空。');
    $row = [
        'slug' => $slug,
        'name' => $name,
        'description' => sanitize_textarea_field((string) ($data['description'] ?? '')),
        'icon' => jl_clean_text($data['icon'] ?? '🏅', 32),
        'color' => sanitize_hex_color((string) ($data['color'] ?? '#635bff')) ?: '#635bff',
        'criteria_type' => sanitize_key((string) ($data['criteria_type'] ?? 'manual')),
        'criteria_value' => max(0, (int) ($data['criteria_value'] ?? 0)),
        'enabled' => empty($data['enabled']) ? 0 : 1,
        'sort_order' => max(0, (int) ($data['sort_order'] ?? 0)),
        'updated_at' => jl_now_mysql(),
    ];
    if ($badge_id > 0) {
        $ok = $wpdb->update($table, $row, ['id' => $badge_id]);
        if ($ok === false) return new WP_Error('jl_badge_save_failed', '徽章更新失败。');
    } else {
        $row['created_at'] = jl_now_mysql();
        $ok = $wpdb->insert($table, $row);
        if (!$ok) return new WP_Error('jl_badge_save_failed', '徽章创建失败，标识可能已经存在。');
        $badge_id = (int) $wpdb->insert_id;
    }
    return jl_get_badge($badge_id) ?: [];
}

function jl_assign_badge(int $user_id, int|string $badge, int $assigned_by = 0, ?string $expires_at = null, string $reason = ''): array|WP_Error
{
    $badge_row = jl_get_badge($badge);
    if (!$badge_row || !get_userdata($user_id)) return new WP_Error('jl_badge_missing', '用户或徽章不存在。');
    global $wpdb;
    $table = jl_db_table('user_badges');
    $existing = $wpdb->get_row($wpdb->prepare(
        "SELECT * FROM {$table} WHERE user_id=%d AND badge_id=%d LIMIT 1",
        $user_id,
        (int) $badge_row['id']
    ), ARRAY_A);
    if (is_array($existing)) {
        return $badge_row;
    }
    $ok = $wpdb->insert($table, [
        'user_id' => $user_id,
        'badge_id' => (int) $badge_row['id'],
        'assigned_by' => $assigned_by,
        'reason' => jl_clean_text($reason, 255),
        'assigned_at' => jl_now_mysql(),
        'expires_at' => $expires_at,
    ], ['%d','%d','%d','%s','%s','%s']);
    if (!$ok) {
        // A concurrent award may have inserted the same unique row first.
        $existing = $wpdb->get_var($wpdb->prepare(
            "SELECT id FROM {$table} WHERE user_id=%d AND badge_id=%d LIMIT 1",
            $user_id,
            (int) $badge_row['id']
        ));
        if ($existing) return $badge_row;
        return new WP_Error('jl_badge_assign_failed', '徽章授予失败。');
    }
    jl_add_notification($user_id, 'badge_awarded', '获得新徽章', (string) $badge_row['name'], 'badge', (int) $badge_row['id'], $assigned_by);
    do_action('jl_badge_awarded', $user_id, $badge_row, $assigned_by);
    return $badge_row;
}

function jl_revoke_badge(int $user_id, int $badge_id): bool
{
    global $wpdb;
    return $wpdb->delete(jl_db_table('user_badges'), ['user_id' => $user_id, 'badge_id' => $badge_id], ['%d','%d']) !== false;
}

function jl_get_user_badges(int $user_id, bool $include_expired = false): array
{
    global $wpdb;
    $badges = jl_db_table('badges');
    $users = jl_db_table('user_badges');
    $expiry = $include_expired ? '' : $wpdb->prepare(' AND (ub.expires_at IS NULL OR ub.expires_at>%s)', jl_now_mysql());
    $rows = $wpdb->get_results($wpdb->prepare(
        "SELECT b.*,ub.assigned_at,ub.expires_at,ub.reason FROM {$users} ub INNER JOIN {$badges} b ON b.id=ub.badge_id WHERE ub.user_id=%d AND b.enabled=1{$expiry} ORDER BY b.sort_order ASC,b.id ASC",
        $user_id
    ), ARRAY_A);
    return is_array($rows) ? $rows : [];
}

function jl_badge_metric(int $user_id, string $type): int
{
    global $wpdb;
    return match ($type) {
        'points' => (int) jl_get_account($user_id)['points'],
        'experience' => (int) jl_get_account($user_id)['experience'],
        'signins' => (int) $wpdb->get_var($wpdb->prepare('SELECT COUNT(*) FROM ' . jl_db_table('signins') . ' WHERE user_id=%d', $user_id)),
        'followers' => (int) $wpdb->get_var($wpdb->prepare('SELECT COUNT(*) FROM ' . jl_db_table('follows') . ' WHERE followed_id=%d', $user_id)),
        'posts' => (int) count_user_posts($user_id, 'post', true),
        'forum_posts' => (int) count_user_posts($user_id, 'forum_post', true),
        'orders' => (int) $wpdb->get_var($wpdb->prepare("SELECT COUNT(*) FROM " . jl_db_table('orders') . " WHERE user_id=%d AND status IN ('paid','completed')", $user_id)),
        default => 0,
    };
}

function jl_evaluate_user_badges(int $user_id): array
{
    $awarded = [];
    foreach (jl_get_badges(true) as $badge) {
        $type = (string) $badge['criteria_type'];
        if ($type === 'manual' || (int) $badge['criteria_value'] <= 0) continue;
        if (jl_badge_metric($user_id, $type) < (int) $badge['criteria_value']) continue;
        $result = jl_assign_badge($user_id, (int) $badge['id'], 0, null, '系统自动授予');
        if (!is_wp_error($result)) $awarded[] = $result;
    }
    return $awarded;
}

function jl_submit_certification(int $user_id, array $data): array|WP_Error
{
    if (!get_userdata($user_id)) return new WP_Error('jl_user_missing', '用户不存在。');
    $type = sanitize_key((string) ($data['type'] ?? 'personal'));
    if (!in_array($type, ['personal','organization','creator','professional'], true)) return new WP_Error('jl_cert_type', '认证类型无效。');
    $title = jl_clean_text($data['title'] ?? '', 120);
    $statement = sanitize_textarea_field((string) ($data['statement'] ?? ''));
    $proof_url = esc_url_raw((string) ($data['proof_url'] ?? ''));
    if ($title === '' || mb_strlen($statement) < 10) return new WP_Error('jl_cert_content', '请填写认证名称和至少 10 个字的说明。');
    global $wpdb;
    $table = jl_db_table('certifications');
    $existing = $wpdb->get_row($wpdb->prepare("SELECT * FROM {$table} WHERE user_id=%d AND status IN ('pending','approved') ORDER BY id DESC LIMIT 1", $user_id), ARRAY_A);
    if (is_array($existing)) return new WP_Error('jl_cert_exists', '你已有待审核或有效认证。');
    $ok = $wpdb->insert($table, [
        'user_id'=>$user_id,'type'=>$type,'title'=>$title,'statement'=>$statement,'proof_url'=>$proof_url,
        'status'=>'pending','created_at'=>jl_now_mysql(),'updated_at'=>jl_now_mysql(),
    ], ['%d','%s','%s','%s','%s','%s','%s','%s']);
    if (!$ok) return new WP_Error('jl_cert_submit_failed', '认证申请提交失败。');
    do_action('jl_certification_submitted', (int) $wpdb->insert_id, $user_id);
    return $wpdb->get_row($wpdb->prepare("SELECT * FROM {$table} WHERE id=%d", (int) $wpdb->insert_id), ARRAY_A) ?: [];
}

function jl_review_certification(int $certification_id, string $decision, string $note = '', ?string $expires_at = null): array|WP_Error
{
    if (!current_user_can('manage_options')) return new WP_Error('jl_forbidden', '没有认证审核权限。');
    if (!in_array($decision, ['approve','reject','revoke'], true)) return new WP_Error('jl_cert_decision', '审核决定无效。');
    global $wpdb;
    $table = jl_db_table('certifications');
    $row = $wpdb->get_row($wpdb->prepare("SELECT * FROM {$table} WHERE id=%d", $certification_id), ARRAY_A);
    if (!is_array($row)) return new WP_Error('jl_cert_missing', '认证申请不存在。');
    $status = ['approve'=>'approved','reject'=>'rejected','revoke'=>'revoked'][$decision];
    $wpdb->update($table, [
        'status'=>$status,'review_note'=>sanitize_textarea_field($note),'reviewed_by'=>get_current_user_id(),
        'reviewed_at'=>jl_now_mysql(),'expires_at'=>$decision === 'approve' ? $expires_at : null,'updated_at'=>jl_now_mysql(),
    ], ['id'=>$certification_id]);
    update_user_meta((int) $row['user_id'], '_jl_certification_status', $status === 'approved' ? $row['type'] : '');
    jl_add_notification((int) $row['user_id'], 'certification_' . $status, '认证状态更新', $note ?: ('认证状态：' . $status), 'certification', $certification_id, get_current_user_id());
    do_action('jl_certification_reviewed', $certification_id, $status, (int) $row['user_id']);
    return array_merge($row, ['status'=>$status]);
}

function jl_get_user_certification(int $user_id): ?array
{
    global $wpdb;
    $row = $wpdb->get_row($wpdb->prepare("SELECT * FROM " . jl_db_table('certifications') . " WHERE user_id=%d AND status='approved' AND (expires_at IS NULL OR expires_at>%s) ORDER BY id DESC LIMIT 1", $user_id, jl_now_mysql()), ARRAY_A);
    return is_array($row) ? $row : null;
}

function jl_get_ranking(string $metric = 'experience', int $limit = 20): array
{
    global $wpdb;
    $limit = max(1, min(100, $limit));
    $accounts = jl_db_table('accounts');
    if (in_array($metric, ['balance','commission_balance','points','experience'], true)) {
        $rows = $wpdb->get_results("SELECT user_id,{$metric} score FROM {$accounts} ORDER BY {$metric} DESC,user_id ASC LIMIT {$limit}", ARRAY_A);
    } elseif ($metric === 'followers') {
        $rows = $wpdb->get_results("SELECT followed_id user_id,COUNT(*) score FROM " . jl_db_table('follows') . " GROUP BY followed_id ORDER BY score DESC,followed_id ASC LIMIT {$limit}", ARRAY_A);
    } elseif ($metric === 'signins') {
        $rows = $wpdb->get_results("SELECT user_id,COUNT(*) score FROM " . jl_db_table('signins') . " GROUP BY user_id ORDER BY score DESC,user_id ASC LIMIT {$limit}", ARRAY_A);
    } else {
        $metric = 'experience';
        $rows = $wpdb->get_results("SELECT user_id,experience score FROM {$accounts} ORDER BY experience DESC,user_id ASC LIMIT {$limit}", ARRAY_A);
    }
    if (!is_array($rows)) return [];
    foreach ($rows as &$row) {
        $row['user'] = get_userdata((int) $row['user_id']);
        $row['badges'] = jl_get_user_badges((int) $row['user_id']);
    }
    unset($row);
    return array_values(array_filter($rows, static fn(array $row): bool => $row['user'] instanceof WP_User));
}

function jl_badges_shortcode(array $atts): string
{
    $atts = shortcode_atts(['user_id'=>get_the_author_meta('ID') ?: get_current_user_id()], $atts, 'jl_badges');
    $badges = jl_get_user_badges((int) $atts['user_id']);
    if (!$badges) return '<span class="jl-muted">暂无徽章</span>';
    $html = '<div class="jl-badges">';
    foreach ($badges as $badge) $html .= '<span class="jl-badge" title="' . esc_attr((string) $badge['description']) . '" style="--jl-badge-color:' . esc_attr((string) $badge['color']) . '"><i>' . esc_html((string) $badge['icon']) . '</i>' . esc_html((string) $badge['name']) . '</span>';
    return $html . '</div>';
}
add_shortcode('jl_badges', 'jl_badges_shortcode');

function jl_ranking_shortcode(array $atts): string
{
    $atts = shortcode_atts(['metric'=>'experience','limit'=>20], $atts, 'jl_ranking');
    $metric = sanitize_key((string) $atts['metric']);
    $rows = jl_get_ranking($metric, (int) $atts['limit']);
    ob_start(); ?><section class="jl-ranking"><ol><?php foreach ($rows as $row) : $user=$row['user']; ?><li><?php echo get_avatar($user->ID, 42); ?><div><strong><?php echo esc_html($user->display_name); ?></strong><?php echo jl_badges_shortcode(['user_id'=>$user->ID]); ?></div><b><?php echo esc_html((string) $row['score']); ?></b></li><?php endforeach; ?></ol></section><?php return (string) ob_get_clean();
}
add_shortcode('jl_ranking', 'jl_ranking_shortcode');

function jl_certification_form_shortcode(): string
{
    if (!is_user_logged_in()) return '<a class="jl-button" href="' . esc_url(wp_login_url(jl_current_url())) . '">登录后申请认证</a>';
    $cert = jl_get_user_certification(get_current_user_id());
    if ($cert) return '<div class="jl-alert jl-alert--success"><strong>已认证：</strong>' . esc_html((string) $cert['title']) . '</div>';
    ob_start(); ?><form method="post" action="<?php echo esc_url(admin_url('admin-post.php')); ?>" class="jl-form"><input type="hidden" name="action" value="jl_submit_certification"><?php wp_nonce_field('jl_submit_certification'); ?><label>认证类型<select name="type"><option value="personal">个人认证</option><option value="creator">创作者认证</option><option value="professional">专业认证</option><option value="organization">机构认证</option></select></label><label>认证名称<input name="title" maxlength="120" required></label><label>申请说明<textarea name="statement" minlength="10" rows="5" required></textarea></label><label>公开证明链接<input type="url" name="proof_url"></label><button class="jl-button">提交认证</button></form><?php return (string) ob_get_clean();
}
add_shortcode('jl_certification_form', 'jl_certification_form_shortcode');

add_action('admin_post_jl_submit_certification', static function (): void {
    if (!is_user_logged_in()) auth_redirect();
    check_admin_referer('jl_submit_certification');
    $result = jl_submit_certification(get_current_user_id(), wp_unslash($_POST));
    $url = add_query_arg(is_wp_error($result) ? ['cert_error'=>$result->get_error_message()] : ['cert_submitted'=>1], wp_get_referer() ?: home_url('/user/'));
    wp_safe_redirect($url); exit;
});

add_action('jl_daily_maintenance', static function (): void {
    global $wpdb;
    $wpdb->query($wpdb->prepare("UPDATE " . jl_db_table('certifications') . " SET status='expired',updated_at=%s WHERE status='approved' AND expires_at IS NOT NULL AND expires_at<=%s", jl_now_mysql(), jl_now_mysql()));
    $user_ids = get_users(['fields'=>'ID','number'=>500,'orderby'=>'ID','order'=>'ASC']);
    foreach ($user_ids as $user_id) jl_evaluate_user_badges((int) $user_id);
}, 20);

add_action('profile_update', static function (int $user_id): void { jl_evaluate_user_badges($user_id); });
add_action('jl_user_signed_in', static function (int $user_id): void { jl_evaluate_user_badges($user_id); });
add_action('jl_order_paid', static function (array $order): void { jl_evaluate_user_badges((int) $order['user_id']); });

add_filter('jl_theme_settings_schema', static function(array $schema): array {
    $schema['user']['fields'] = array_merge($schema['user']['fields'] ?? [], [
        'user_badges_enabled'=>['label'=>'启用用户徽章','type'=>'checkbox','default'=>true],
        'user_certification_enabled'=>['label'=>'启用用户认证','type'=>'checkbox','default'=>true],
        'user_rankings_enabled'=>['label'=>'启用用户排行榜','type'=>'checkbox','default'=>true],
        'private_rate_per_minute'=>['label'=>'每分钟私信上限','type'=>'number','default'=>10,'min'=>1,'max'=>60],
        'private_rate_per_day'=>['label'=>'每日私信上限','type'=>'number','default'=>200,'min'=>10,'max'=>2000],
        'private_attachment_limit'=>['label'=>'单条私信附件上限','type'=>'number','default'=>3,'min'=>0,'max'=>10],
    ]);
    $schema['forum']['fields'] = array_merge($schema['forum']['fields'] ?? [], [
        'forum_plate_memberships'=>['label'=>'启用板块成员与付费加入','type'=>'checkbox','default'=>true],
        'forum_reports'=>['label'=>'启用举报与封禁','type'=>'checkbox','default'=>true],
    ]);
    $schema['shop']['fields'] = array_merge($schema['shop']['fields'] ?? [], [
        'shop_variants'=>['label'=>'启用商品多规格','type'=>'checkbox','default'=>true],
        'shop_reviews'=>['label'=>'启用商品评分评价','type'=>'checkbox','default'=>true],
        'shop_merchandising'=>['label'=>'启用参数、亮点和 FAQ','type'=>'checkbox','default'=>true],
    ]);
    $schema['submission']=['title'=>'投稿与上传','fields'=>[
        'frontend_submission_enabled'=>['label'=>'启用前台投稿','type'=>'checkbox','default'=>true],
        'upload_max_mb'=>['label'=>'普通用户单文件上限','type'=>'number','default'=>50,'min'=>1,'max'=>2048,'unit'=>'MB'],
        'upload_max_mb_annual'=>['label'=>'年费会员单文件上限','type'=>'number','default'=>200,'min'=>1,'max'=>4096,'unit'=>'MB'],
        'upload_max_mb_permanent'=>['label'=>'永久会员单文件上限','type'=>'number','default'=>500,'min'=>1,'max'=>8192,'unit'=>'MB'],
        'upload_chunk_mb'=>['label'=>'上传分片大小','type'=>'number','default'=>5,'min'=>1,'max'=>20,'unit'=>'MB'],
        'upload_daily_files'=>['label'=>'每日上传任务上限','type'=>'number','default'=>20,'min'=>1,'max'=>200],
        'upload_extensions'=>['label'=>'允许扩展名','type'=>'text','default'=>'jpg,jpeg,png,gif,webp,pdf,zip,txt,mp4'],
    ]];
    return $schema;
});
