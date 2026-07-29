<?php
/** Forum bounties, answer adoption, paid topics and moderator assignments. */

defined('ABSPATH') || exit;

function jl_forum_create_bounty(int $post_id,int $user_id,int $points): true|WP_Error
{
    $points=max(0,$points);if($points===0)return true;
    if(!jl_value_enabled(jl_get_theme_value('forum_allow_bounty',true)))return new WP_Error('jl_bounty_disabled','悬赏功能已关闭。');
    if((int)get_post_field('post_author',$post_id)!==$user_id)return new WP_Error('jl_bounty_forbidden','只有作者可以设置悬赏。');
    $debit=jl_db_transaction(static fn()=>jl_adjust_account($user_id,'points',-$points,'forum_bounty',$post_id,'forum:bounty:hold:'.$post_id,'帖子悬赏托管'));
    if(is_wp_error($debit))return $debit;
    update_post_meta($post_id,'_jl_bounty_points',$points);update_post_meta($post_id,'_jl_bounty_status','open');
    do_action('jl_forum_bounty_created',$post_id,$user_id,$points);return true;
}

function jl_adopt_forum_answer(int $post_id, int $comment_id, int $actor_id): true|WP_Error
{
    $post = get_post($post_id);
    $comment = get_comment($comment_id);
    if (!$post || $post->post_type !== 'forum_post' || !$comment || (int) $comment->comment_post_ID !== $post_id) {
        return new WP_Error('jl_answer_missing', '回答不存在。');
    }
    if ((int) $post->post_author !== $actor_id && !jl_user_can_manage_forum($post_id)) {
        return new WP_Error('jl_adopt_forbidden', '只有提问者或版主可以采纳。');
    }
    $answer_user = (int) $comment->user_id;
    if ($answer_user <= 0) {
        return new WP_Error('jl_answer_guest', '游客回答不能领取悬赏。');
    }

    global $wpdb;
    return jl_db_transaction(static function () use ($wpdb, $post_id, $comment_id, $actor_id, $answer_user) {
        // 所有采纳请求先锁定同一条帖子记录，防止两个并发请求分别采纳不同回答。
        $locked = $wpdb->get_var($wpdb->prepare("SELECT ID FROM {$wpdb->posts} WHERE ID=%d FOR UPDATE", $post_id));
        if (!$locked) {
            return new WP_Error('jl_answer_missing', '帖子不存在。');
        }
        $meta_table = $wpdb->postmeta;
        $adopted = (int) $wpdb->get_var($wpdb->prepare(
            "SELECT meta_value FROM {$meta_table} WHERE post_id=%d AND meta_key='_jl_adopted_comment_id' LIMIT 1",
            $post_id
        ));
        if ($adopted > 0) {
            return new WP_Error('jl_answer_adopted', '该帖子已经采纳回答。');
        }
        $points = max(0, (int) $wpdb->get_var($wpdb->prepare(
            "SELECT meta_value FROM {$meta_table} WHERE post_id=%d AND meta_key='_jl_bounty_points' LIMIT 1",
            $post_id
        )));
        if ($points > 0) {
            $credit = jl_adjust_account($answer_user, 'points', $points, 'forum_bounty', $post_id, 'forum:bounty:award:' . $post_id, '悬赏回答被采纳');
            if (is_wp_error($credit)) return $credit;
        }
        update_post_meta($post_id, '_jl_adopted_comment_id', $comment_id);
        update_post_meta($post_id, '_jl_bounty_status', 'awarded');
        update_comment_meta($comment_id, '_jl_adopted', 1);
        jl_add_notification($answer_user, 'answer_adopted', '你的回答被采纳', $points > 0 ? '获得 ' . $points . ' 积分悬赏。' : '回答已被作者采纳。', 'forum_post', $post_id, $actor_id);
        do_action('answer_adopted', $post_id, $comment_id, $answer_user);
        do_action('jl_forum_answer_adopted', $post_id, $comment_id, $answer_user, $points);
        return true;
    });
}

function jl_assign_forum_moderator(int $user_id,int $term_id,int $actor_id): true|WP_Error
{
    if(!user_can($actor_id,'manage_options'))return new WP_Error('jl_moderator_forbidden','没有任命版主权限。');
    if(!get_userdata($user_id)||!term_exists($term_id,'forum_topic'))return new WP_Error('jl_moderator_invalid','用户或论坛话题不存在。');
    $terms=array_values(array_unique(array_filter(array_map('intval',(array)get_user_meta($user_id,'_jl_forum_moderator_terms',true)))));if(!in_array($term_id,$terms,true))$terms[]=$term_id;update_user_meta($user_id,'_jl_forum_moderator_terms',$terms);do_action('jl_forum_moderator_assigned',$user_id,$term_id,$actor_id);return true;
}

function jl_user_moderates_post(int $user_id,int $post_id): bool
{
    if(user_can($user_id,'manage_options')||user_can($user_id,'jl_moderate_forum'))return true;
    $terms=wp_get_object_terms($post_id,'forum_topic',['fields'=>'ids']);$allowed=(array)get_user_meta($user_id,'_jl_forum_moderator_terms',true);return (bool)array_intersect(array_map('intval',(array)$terms),array_map('intval',$allowed));
}

add_action('wp_ajax_jl_adopt_answer',static function():void{jl_verify_ajax_nonce();jl_require_login_json();$r=jl_adopt_forum_answer((int)($_POST['post_id']??0),(int)($_POST['comment_id']??0),get_current_user_id());jl_send_result($r,'回答已采纳。');});


add_filter('comment_text', static function(string $text, ?WP_Comment $comment=null): string {
    if (!$comment || get_post_type((int)$comment->comment_post_ID)!=='forum_post') return $text;
    if (get_comment_meta((int)$comment->comment_ID,'_jl_adopted',true)) $text='<div class="jl-adopted-badge">✓ 已采纳回答</div>'.$text;
    $post=get_post((int)$comment->comment_post_ID);
    if (is_user_logged_in() && $post && !get_post_meta($post->ID,'_jl_adopted_comment_id',true) && ((int)$post->post_author===get_current_user_id() || jl_user_can_manage_forum($post->ID))) {
        $text.='<p><button type="button" class="jl-button jl-button--ghost" data-jl-adopt data-post-id="'.(int)$post->ID.'" data-comment-id="'.(int)$comment->comment_ID.'">采纳此回答</button></p>';
    }
    return $text;
}, 20, 2);
