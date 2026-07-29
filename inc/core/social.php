<?php
/**
 * Notifications, favorites, and follows.
 */

defined('ABSPATH') || exit;

function jl_add_notification(
    int $user_id,
    string $type,
    string $title,
    string $content = '',
    string $object_type = '',
    int $object_id = 0,
    int $actor_id = 0
): int|WP_Error {
    if ($user_id <= 0) {
        return new WP_Error('jl_invalid_recipient', '通知接收用户无效。');
    }
    global $wpdb;
    $table = jl_db_table('notifications');
    $ok = $wpdb->insert($table, [
        'user_id' => $user_id,
        'actor_id' => $actor_id,
        'type' => jl_clean_text($type, 40),
        'title' => jl_clean_text($title),
        'content' => sanitize_textarea_field($content),
        'object_type' => jl_clean_text($object_type, 40),
        'object_id' => $object_id,
        'is_read' => 0,
        'created_at' => jl_now_mysql(),
    ], ['%d','%d','%s','%s','%s','%s','%d','%d','%s']);
    return $ok ? (int) $wpdb->insert_id : new WP_Error('jl_notification_failed', '通知发送失败。');
}

function jl_get_notifications(int $user_id, int $limit = 30): array
{
    global $wpdb;
    $table = jl_db_table('notifications');
    $limit = max(1, min(100, $limit));
    $rows = $wpdb->get_results($wpdb->prepare(
        "SELECT * FROM {$table} WHERE user_id=%d ORDER BY id DESC LIMIT %d",
        $user_id,
        $limit
    ), ARRAY_A);
    return is_array($rows) ? $rows : [];
}

function jl_notification_unread_count(int $user_id): int
{
    global $wpdb;
    return (int) $wpdb->get_var($wpdb->prepare(
        'SELECT COUNT(*) FROM ' . jl_db_table('notifications') . ' WHERE user_id=%d AND is_read=0',
        $user_id
    ));
}

function jl_mark_notifications_read(int $user_id, array $ids = []): void
{
    global $wpdb;
    $table = jl_db_table('notifications');
    if ($ids) {
        $ids = array_values(array_filter(array_map('intval', $ids)));
        if (!$ids) {
            return;
        }
        $placeholders = implode(',', array_fill(0, count($ids), '%d'));
        $params = array_merge([jl_now_mysql(), $user_id], $ids);
        $wpdb->query($wpdb->prepare(
            "UPDATE {$table} SET is_read=1,read_at=%s WHERE user_id=%d AND id IN ({$placeholders})",
            ...$params
        ));
    } else {
        $wpdb->query($wpdb->prepare(
            "UPDATE {$table} SET is_read=1,read_at=%s WHERE user_id=%d AND is_read=0",
            jl_now_mysql(),
            $user_id
        ));
    }
}

function jl_is_favorite(int $user_id, string $object_type, int $object_id): bool
{
    global $wpdb;
    return (bool) $wpdb->get_var($wpdb->prepare(
        'SELECT object_id FROM ' . jl_db_table('favorites') . ' WHERE user_id=%d AND object_type=%s AND object_id=%d LIMIT 1',
        $user_id,
        $object_type,
        $object_id
    ));
}

function jl_toggle_favorite(int $user_id, string $object_type, int $object_id): bool|WP_Error
{
    global $wpdb;
    $table = jl_db_table('favorites');
    $object_type = jl_clean_text($object_type, 40);
    if ($object_id <= 0 || $object_type === '') {
        return new WP_Error('jl_invalid_favorite', '收藏对象无效。');
    }
    $allowed = [
        'post' => 'post',
        'page' => 'page',
        'forum_post' => 'forum_post',
        'shop_product' => 'shop_product',
        'plate_follow' => 'plate',
    ];
    $object = get_post($object_id);
    if (!isset($allowed[$object_type]) || !$object || $object->post_type !== $allowed[$object_type]) {
        return new WP_Error('jl_invalid_favorite', '收藏对象不存在。');
    }
    if (jl_is_favorite($user_id, $object_type, $object_id)) {
        $wpdb->delete($table, ['user_id' => $user_id, 'object_type' => $object_type, 'object_id' => $object_id], ['%d','%s','%d']);
        do_action('jl_favorite_removed', $user_id, $object_type, $object_id);
        return false;
    }
    $ok = $wpdb->insert($table, [
        'user_id' => $user_id,
        'object_type' => $object_type,
        'object_id' => $object_id,
        'created_at' => jl_now_mysql(),
    ], ['%d','%s','%d','%s']);
    if (!$ok) {
        return new WP_Error('jl_favorite_failed', '收藏失败。');
    }
    do_action('jl_favorite_added', $user_id, $object_type, $object_id);
    return true;
}

function jl_get_favorites(int $user_id, string $object_type = 'post', int $limit = 30): array
{
    global $wpdb;
    $table = jl_db_table('favorites');
    $limit = max(1, min(100, $limit));
    $ids = $wpdb->get_col($wpdb->prepare(
        "SELECT object_id FROM {$table} WHERE user_id=%d AND object_type=%s ORDER BY created_at DESC LIMIT %d",
        $user_id,
        $object_type,
        $limit
    ));
    return array_values(array_filter(array_map('intval', (array) $ids)));
}

function jl_is_following(int $follower_id, int $followed_id): bool
{
    global $wpdb;
    return (bool) $wpdb->get_var($wpdb->prepare(
        'SELECT followed_id FROM ' . jl_db_table('follows') . ' WHERE follower_id=%d AND followed_id=%d LIMIT 1',
        $follower_id,
        $followed_id
    ));
}

function jl_toggle_follow(int $follower_id, int $followed_id): bool|WP_Error
{
    if ($follower_id <= 0 || $followed_id <= 0 || $follower_id === $followed_id) {
        return new WP_Error('jl_invalid_follow', '不能关注该用户。');
    }
    global $wpdb;
    $table = jl_db_table('follows');
    if (jl_is_following($follower_id, $followed_id)) {
        $wpdb->delete($table, ['follower_id' => $follower_id, 'followed_id' => $followed_id], ['%d','%d']);
        do_action('jl_user_unfollowed', $follower_id, $followed_id);
        return false;
    }
    $ok = $wpdb->insert($table, [
        'follower_id' => $follower_id,
        'followed_id' => $followed_id,
        'created_at' => jl_now_mysql(),
    ], ['%d','%d','%s']);
    if (!$ok) {
        return new WP_Error('jl_follow_failed', '关注失败。');
    }
    jl_add_notification($followed_id, 'follow', '有人关注了你', '一位用户开始关注你。', 'user', $follower_id, $follower_id);
    do_action('jl_user_followed', $follower_id, $followed_id);
    return true;
}

function jl_follow_counts(int $user_id): array
{
    global $wpdb;
    $table = jl_db_table('follows');
    return [
        'following' => (int) $wpdb->get_var($wpdb->prepare("SELECT COUNT(*) FROM {$table} WHERE follower_id=%d", $user_id)),
        'followers' => (int) $wpdb->get_var($wpdb->prepare("SELECT COUNT(*) FROM {$table} WHERE followed_id=%d", $user_id)),
    ];
}

function jl_get_following(int $user_id, int $limit = 50): array
{
    global $wpdb;
    $limit = max(1, min(200, $limit));
    $ids = $wpdb->get_col($wpdb->prepare(
        'SELECT followed_id FROM ' . jl_db_table('follows') . ' WHERE follower_id=%d ORDER BY created_at DESC LIMIT %d',
        $user_id,
        $limit
    ));
    return array_values(array_filter(array_map('intval', (array) $ids)));
}

function jl_get_followers(int $user_id, int $limit = 50): array
{
    global $wpdb;
    $limit = max(1, min(200, $limit));
    $ids = $wpdb->get_col($wpdb->prepare(
        'SELECT follower_id FROM ' . jl_db_table('follows') . ' WHERE followed_id=%d ORDER BY created_at DESC LIMIT %d',
        $user_id,
        $limit
    ));
    return array_values(array_filter(array_map('intval', (array) $ids)));
}

add_action('comment_post', static function (int $comment_id, int|string $approved): void {
    if (!in_array((string) $approved, ['1', 'approve', 'approved'], true)) {
        return;
    }
    $comment = get_comment($comment_id);
    if (!$comment) {
        return;
    }
    $post = get_post((int) $comment->comment_post_ID);
    if ($post && (int) $post->post_author !== (int) $comment->user_id) {
        jl_add_notification((int) $post->post_author, 'comment', '你的内容收到新评论', wp_trim_words($comment->comment_content, 20), 'post', (int) $post->ID, (int) $comment->user_id);
    }
    if ((int) $comment->comment_parent > 0) {
        $parent = get_comment((int) $comment->comment_parent);
        if ($parent && (int) $parent->user_id > 0 && (int) $parent->user_id !== (int) $comment->user_id) {
            jl_add_notification((int) $parent->user_id, 'reply', '你的评论收到回复', wp_trim_words($comment->comment_content, 20), 'comment', $comment_id, (int) $comment->user_id);
        }
    }
}, 10, 2);
