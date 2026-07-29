<?php
/** Private-message blocks, attachments, quick replies, deletion and rate limits. */

defined('ABSPATH') || exit;

function jl_private_is_blocked(int $sender_id, int $recipient_id): bool
{
    global $wpdb;
    return (bool) $wpdb->get_var($wpdb->prepare(
        'SELECT 1 FROM ' . jl_db_table('message_blocks') . ' WHERE blocker_id=%d AND blocked_id=%d LIMIT 1',
        $recipient_id, $sender_id
    ));
}

function jl_toggle_private_block(int $user_id, int $other_id): bool|WP_Error
{
    if ($user_id <= 0 || $other_id <= 0 || $user_id === $other_id || !get_userdata($other_id)) return new WP_Error('jl_block_invalid', '屏蔽对象无效。');
    global $wpdb; $table=jl_db_table('message_blocks');
    $exists=$wpdb->get_var($wpdb->prepare("SELECT 1 FROM {$table} WHERE blocker_id=%d AND blocked_id=%d",$user_id,$other_id));
    if($exists){$wpdb->delete($table,['blocker_id'=>$user_id,'blocked_id'=>$other_id],['%d','%d']);return false;}
    $ok=$wpdb->insert($table,['blocker_id'=>$user_id,'blocked_id'=>$other_id,'created_at'=>jl_now_mysql()],['%d','%d','%s']);
    return $ok?true:new WP_Error('jl_block_failed','屏蔽操作失败。');
}

function jl_private_rate_check(int $sender_id): true|WP_Error
{
    global $wpdb; $table=jl_db_table('private_messages');
    $per_min=max(1,min(60,(int)jl_get_theme_value('private_rate_per_minute',10)));
    $per_day=max(10,min(2000,(int)jl_get_theme_value('private_rate_per_day',200)));
    $minute=(int)$wpdb->get_var($wpdb->prepare("SELECT COUNT(*) FROM {$table} WHERE sender_id=%d AND created_at>%s",$sender_id,gmdate('Y-m-d H:i:s',time()-MINUTE_IN_SECONDS)));
    if($minute>=$per_min)return new WP_Error('jl_private_rate_minute','发送过于频繁，请稍后再试。');
    $day=(int)$wpdb->get_var($wpdb->prepare("SELECT COUNT(*) FROM {$table} WHERE sender_id=%d AND created_at>%s",$sender_id,gmdate('Y-m-d H:i:s',time()-DAY_IN_SECONDS)));
    return $day>=$per_day?new WP_Error('jl_private_rate_day','今日私信发送次数已达上限。'):true;
}

function jl_validate_private_attachments(int $user_id, array $attachment_ids): array|WP_Error
{
    $clean=[];$max=max(0,min(10,(int)jl_get_theme_value('private_attachment_limit',3)));
    foreach(array_slice(array_unique(array_map('intval',$attachment_ids)),0,$max) as $id){
        $post=get_post($id);if(!$post||$post->post_type!=='attachment'||((int)$post->post_author!==$user_id&&!current_user_can('manage_options')))return new WP_Error('jl_private_attachment','私信附件无效或不属于当前用户。');
        $mime=(string)get_post_mime_type($id);if(!str_starts_with($mime,'image/')&&!in_array($mime,['application/pdf','text/plain','application/zip'],true))return new WP_Error('jl_private_attachment_type','附件类型不允许。');
        $clean[]=$id;
    }
    return $clean;
}

function jl_get_private_quick_replies(int $user_id): array
{
    $items=get_user_meta($user_id,'_jl_private_quick_replies',true);return is_array($items)?array_slice(array_values(array_filter(array_map(static fn($v)=>jl_clean_text($v,500),$items))),0,20):[];
}

function jl_save_private_quick_replies(int $user_id,array $items): array
{
    $clean=[];foreach(array_slice($items,0,20) as $item){$item=jl_clean_text($item,500);if($item!=='')$clean[]=$item;}$clean=array_values(array_unique($clean));update_user_meta($user_id,'_jl_private_quick_replies',$clean);return $clean;
}

function jl_delete_private_message_for_user(int $message_id,int $user_id): bool|WP_Error
{
    global $wpdb;$table=jl_db_table('private_messages');$row=$wpdb->get_row($wpdb->prepare("SELECT * FROM {$table} WHERE id=%d",$message_id),ARRAY_A);
    if(!is_array($row)||!in_array($user_id,[(int)$row['sender_id'],(int)$row['recipient_id']],true))return new WP_Error('jl_private_missing','私信不存在或无权删除。');
    $field=(int)$row['sender_id']===$user_id?'deleted_by_sender':'deleted_by_recipient';$wpdb->update($table,[$field=>1],['id'=>$message_id]);
    if(((int)$row['sender_id']===$user_id&&(int)$row['deleted_by_recipient']===1)||((int)$row['recipient_id']===$user_id&&(int)$row['deleted_by_sender']===1))$wpdb->delete($table,['id'=>$message_id]);
    return true;
}

function jl_private_attachment_html(array $ids): string
{
    if(!$ids)return '';$html='<div class="jl-private-attachments">';foreach($ids as $id){$url=wp_get_attachment_url((int)$id);if(!$url)continue;$mime=(string)get_post_mime_type((int)$id);$html.=str_starts_with($mime,'image/')?'<a href="'.esc_url($url).'" target="_blank" rel="noopener">'.wp_get_attachment_image((int)$id,'medium').'</a>':'<a href="'.esc_url($url).'" target="_blank" rel="noopener">'.esc_html(get_the_title((int)$id)?:'下载附件').'</a>'; }return $html.'</div>';
}

add_action('wp_ajax_jl_private_block',static function():void{jl_verify_ajax_nonce();jl_require_login_json();$r=jl_toggle_private_block(get_current_user_id(),(int)($_POST['user_id']??0));jl_send_result($r,$r?'已屏蔽该用户。':'已取消屏蔽。');});
add_action('wp_ajax_jl_private_delete',static function():void{jl_verify_ajax_nonce();jl_require_login_json();jl_send_result(jl_delete_private_message_for_user((int)($_POST['message_id']??0),get_current_user_id()),'私信已删除。');});
add_action('wp_ajax_jl_private_quick_replies',static function():void{jl_verify_ajax_nonce();jl_require_login_json();$raw=sanitize_textarea_field((string)wp_unslash($_POST['items']??''));jl_send_result(jl_save_private_quick_replies(get_current_user_id(),preg_split('/\R/',$raw)?:[]),'快捷回复已保存。');});
