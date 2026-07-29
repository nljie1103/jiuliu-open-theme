<?php
/**
 * Front-end forum publishing, editing, moderation, polls, sticky and featured state.
 */

defined('ABSPATH') || exit;

function jl_forum_status_for_user(int $user_id): string
{
    if (user_can($user_id, 'publish_posts') || !jl_get_setting('forum_require_moderation', true)) {
        return 'publish';
    }
    return 'pending';
}

function jl_handle_forum_submit(): void
{
    if (!is_user_logged_in()) {
        auth_redirect();
    }
    check_admin_referer('jl_forum_submit');

    $user_id = get_current_user_id();
    $post_id = max(0, (int) ($_POST['post_id'] ?? 0));
    $is_new = $post_id === 0;
    $title = jl_clean_text($_POST['title'] ?? '', 160);
    $content = wp_kses_post((string) ($_POST['content'] ?? ''));
    $topic = max(0, (int) ($_POST['topic'] ?? 0));
    $plate_id = max(0, (int) ($_POST['plate_id'] ?? 0));
    if ($plate_id > 0 && (!function_exists('jl_can_post_to_plate') || !jl_can_post_to_plate($plate_id, $user_id))) {
        wp_die('你没有在该板块发帖的权限。');
    }
    if (function_exists('jl_user_is_forum_banned') && jl_user_is_forum_banned($user_id, 'forum', $plate_id)) {
        wp_die('你的论坛发布权限已被限制。');
    }

    if ($title === '' || trim(wp_strip_all_tags($content)) === '') {
        wp_die('标题和内容不能为空。');
    }

    $post_data = [
        'post_type' => 'forum_post',
        'post_title' => $title,
        'post_content' => $content,
        'post_status' => jl_forum_status_for_user($user_id),
    ];

    if ($post_id > 0) {
        $post = get_post($post_id);
        if (!$post || $post->post_type !== 'forum_post' || (!current_user_can('edit_post', $post_id) && (int) $post->post_author !== $user_id)) {
            wp_die('无权编辑该帖子。');
        }
        $post_data['ID'] = $post_id;
        $result = wp_update_post(wp_slash($post_data), true);
    } else {
        $post_data['post_author'] = $user_id;
        $result = wp_insert_post(wp_slash($post_data), true);
    }

    if (is_wp_error($result)) {
        wp_die(esc_html($result->get_error_message()));
    }
    $post_id = (int) $result;
    if ($topic > 0 && term_exists($topic, 'forum_topic')) {
        wp_set_object_terms($post_id, [$topic], 'forum_topic', false);
    }
    if ($plate_id > 0 && get_post_type($plate_id) === 'plate') {
        update_post_meta($post_id, '_jl_plate_id', $plate_id);
    } elseif ($is_new) {
        delete_post_meta($post_id, '_jl_plate_id');
    }

    $poll_raw = sanitize_textarea_field((string) ($_POST['poll_options'] ?? ''));
    $poll_options = array_values(array_unique(array_filter(array_map('trim', preg_split('/\r\n|\r|\n/', $poll_raw) ?: []))));
    if (count($poll_options) >= 2 && jl_value_enabled(jl_get_theme_value('forum_allow_poll', true))) {
        update_post_meta($post_id, '_jl_poll_options', array_slice($poll_options, 0, 10));
    } elseif ($post_id > 0) {
        delete_post_meta($post_id, '_jl_poll_options');
    }

    $paid_price = max(0, (float) ($_POST['paid_price'] ?? 0));
    if (jl_value_enabled(jl_get_theme_value('forum_allow_paid', true)) && $paid_price > 0) {
        update_post_meta($post_id, '_jl_access_mode', 'paid');
        update_post_meta($post_id, '_jl_price', jl_money($paid_price));
        update_post_meta($post_id, '_jl_preview', sanitize_textarea_field((string) ($_POST['paid_preview'] ?? '')));
    } elseif ($is_new) {
        update_post_meta($post_id, '_jl_access_mode', 'free');
    }
    if ($is_new) {
        $bounty = max(0, (int) ($_POST['bounty_points'] ?? 0));
        if ($bounty > 0) {
            $bounty_result = jl_forum_create_bounty($post_id, $user_id, $bounty);
            if (is_wp_error($bounty_result)) { wp_delete_post($post_id, true); wp_die(esc_html($bounty_result->get_error_message())); }
        }
    }

    do_action('jl_forum_post_saved', $post_id, $user_id);
    $redirect = get_post_status($post_id) === 'publish' ? get_permalink($post_id) : home_url('/forum-posts/?submitted=1');
    wp_safe_redirect($redirect);
    exit;
}
add_action('admin_post_jl_forum_submit', 'jl_handle_forum_submit');

function jl_vote_poll(int $post_id, int $option_index, int $user_id): array|WP_Error
{
    $options = get_post_meta($post_id, '_jl_poll_options', true);
    if (!is_array($options) || !isset($options[$option_index])) {
        return new WP_Error('jl_invalid_poll_option', '投票选项不存在。');
    }
    global $wpdb;
    $table = jl_db_table('favorites');
    return jl_db_transaction(static function () use ($wpdb, $table, $post_id, $option_index, $user_id, $options) {
        $wpdb->query($wpdb->prepare(
            "DELETE FROM {$table} WHERE user_id=%d AND object_id=%d AND object_type LIKE 'poll_%%'",
            $user_id,
            $post_id
        ));
        $ok = $wpdb->insert($table, [
            'user_id' => $user_id,
            'object_type' => 'poll_' . $option_index,
            'object_id' => $post_id,
            'created_at' => jl_now_mysql(),
        ], ['%d','%s','%d','%s']);
        if (!$ok) {
            return new WP_Error('jl_poll_vote_failed', '投票失败。');
        }
        $counts = [];
        foreach (array_keys($options) as $index) {
            $counts[$index] = (int) $wpdb->get_var($wpdb->prepare(
                "SELECT COUNT(*) FROM {$table} WHERE object_type=%s AND object_id=%d",
                'poll_' . $index,
                $post_id
            ));
        }
        do_action('jl_poll_voted', $post_id, $option_index, $user_id);
        return ['selected' => $option_index, 'counts' => $counts];
    });
}

function jl_get_poll_results(int $post_id, int $user_id = 0): array
{
    $options = get_post_meta($post_id, '_jl_poll_options', true);
    if (!is_array($options)) {
        return [];
    }
    global $wpdb;
    $table = jl_db_table('favorites');
    $result = [];
    foreach ($options as $index => $label) {
        $result[] = [
            'index' => $index,
            'label' => $label,
            'count' => (int) $wpdb->get_var($wpdb->prepare(
                "SELECT COUNT(*) FROM {$table} WHERE object_type=%s AND object_id=%d",
                'poll_' . $index,
                $post_id
            )),
            'selected' => $user_id > 0 && jl_is_favorite($user_id, 'poll_' . $index, $post_id),
        ];
    }
    return $result;
}

function jl_render_poll(int $post_id): string
{
    $results = jl_get_poll_results($post_id, get_current_user_id());
    if (!$results) {
        return '';
    }
    $total = array_sum(array_column($results, 'count'));
    ob_start();
    ?><section class="jl-poll" data-post-id="<?php echo esc_attr((string) $post_id); ?>"><h3>投票</h3><?php foreach ($results as $item) :
        $percent = $total > 0 ? round($item['count'] / $total * 100, 1) : 0;
        ?><button type="button" class="jl-poll__option <?php echo $item['selected'] ? 'is-selected' : ''; ?>" data-jl-poll data-option="<?php echo esc_attr((string) $item['index']); ?>">
            <span><?php echo esc_html($item['label']); ?></span><small><?php echo esc_html((string) $item['count']); ?>票 · <?php echo esc_html((string) $percent); ?>%</small><i style="width:<?php echo esc_attr((string) $percent); ?>%"></i>
        </button><?php endforeach; ?><p class="jl-action-message" aria-live="polite"></p></section><?php
    return (string) ob_get_clean();
}

add_filter('the_content', static function (string $content): string {
    if (is_singular('forum_post') && in_the_loop() && is_main_query() && jl_user_can_access(get_the_ID())) {
        $content .= jl_render_poll(get_the_ID());
    }
    return $content;
}, 45);

function jl_moderate_forum_post(int $post_id, string $action): true|WP_Error
{
    if (!jl_user_can_manage_forum($post_id)) {
        return new WP_Error('jl_forbidden', '没有论坛管理权限。');
    }
    if (get_post_type($post_id) !== 'forum_post') {
        return new WP_Error('jl_forum_post_missing', '帖子不存在。');
    }
    switch ($action) {
        case 'approve':
            wp_update_post(['ID' => $post_id, 'post_status' => 'publish']);
            break;
        case 'reject':
            wp_update_post(['ID' => $post_id, 'post_status' => 'draft']);
            break;
        case 'sticky':
            update_post_meta($post_id, '_jl_sticky', 1);
            break;
        case 'unsticky':
            delete_post_meta($post_id, '_jl_sticky');
            break;
        case 'feature':
            update_post_meta($post_id, '_jl_featured', 1);
            break;
        case 'unfeature':
            delete_post_meta($post_id, '_jl_featured');
            break;
        default:
            return new WP_Error('jl_invalid_action', '管理操作无效。');
    }
    do_action('jl_forum_moderated', $post_id, $action, get_current_user_id());
    return true;
}

add_action('pre_get_posts', static function (WP_Query $query): void {
    if (is_admin() || !$query->is_main_query() || !$query->is_post_type_archive('forum_post')) {
        return;
    }
    $query->set('meta_query', [
        'relation' => 'OR',
        'sticky' => ['key' => '_jl_sticky', 'value' => 1, 'compare' => '='],
        'ordinary' => ['key' => '_jl_sticky', 'compare' => 'NOT EXISTS'],
    ]);
    $query->set('orderby', ['sticky' => 'DESC', 'date' => 'DESC']);
});
