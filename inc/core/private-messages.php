<?php
/** Private conversations independent from legacy message tables. */

defined('ABSPATH') || exit;

function jl_private_thread_key(int $a, int $b): string
{
    $ids=[$a,$b];sort($ids,SORT_NUMERIC);return $ids[0].':'.$ids[1];
}

function jl_send_private_message(int $sender_id,int $recipient_id,string $content,array $attachment_ids=[],int $reply_to=0): array|WP_Error
{
    if(!jl_value_enabled(jl_get_theme_value('private_messages',true)))return new WP_Error('jl_private_disabled','私信功能已关闭。');
    if($sender_id<=0||$recipient_id<=0||$sender_id===$recipient_id)return new WP_Error('jl_private_invalid','私信收发用户无效。');
    if(!get_userdata($recipient_id))return new WP_Error('jl_private_recipient_missing','接收用户不存在。');
    if(function_exists('jl_private_is_blocked')&&jl_private_is_blocked($sender_id,$recipient_id))return new WP_Error('jl_private_blocked','对方已屏蔽你的私信。');
    if(function_exists('jl_private_rate_check')){$rate=jl_private_rate_check($sender_id);if(is_wp_error($rate))return $rate;}
    $attachment_ids=function_exists('jl_validate_private_attachments')?jl_validate_private_attachments($sender_id,$attachment_ids):[];if(is_wp_error($attachment_ids))return $attachment_ids;
    $content=trim(sanitize_textarea_field($content));if($content===''&&$attachment_ids)$content='[附件]';if($content===''||mb_strlen($content)>2000)return new WP_Error('jl_private_content','私信内容应为 1—2000 字，或至少包含一个附件。');
    global $wpdb;$table=jl_db_table('private_messages');$thread=jl_private_thread_key($sender_id,$recipient_id);
    $ok=$wpdb->insert($table,['thread_key'=>$thread,'sender_id'=>$sender_id,'recipient_id'=>$recipient_id,'content'=>$content,'attachment_ids'=>jl_json_encode($attachment_ids),'reply_to'=>max(0,$reply_to),'is_read'=>0,'created_at'=>jl_now_mysql()],['%s','%d','%d','%s','%s','%d','%d','%s']);
    if(!$ok)return new WP_Error('jl_private_send_failed','私信发送失败。');
    $id=(int)$wpdb->insert_id;jl_add_notification($recipient_id,'private_message','收到新私信',wp_trim_words($content,20),'private_message',$id,$sender_id);
    do_action('jl_private_message_sent',$id,$sender_id,$recipient_id);
    return ['id'=>$id,'thread_key'=>$thread,'content'=>$content,'attachment_ids'=>$attachment_ids,'reply_to'=>$reply_to,'created_at'=>jl_now_mysql()];
}

function jl_get_private_threads(int $user_id,int $limit=30): array
{
    global $wpdb;$table=jl_db_table('private_messages');$limit=max(1,min(100,$limit));
    $sql=$wpdb->prepare("SELECT m.* FROM {$table} m INNER JOIN (SELECT thread_key,MAX(id) max_id FROM {$table} WHERE (sender_id=%d AND deleted_by_sender=0) OR (recipient_id=%d AND deleted_by_recipient=0) GROUP BY thread_key) latest ON latest.max_id=m.id ORDER BY m.id DESC LIMIT %d",$user_id,$user_id,$limit);
    $rows=$wpdb->get_results($sql,ARRAY_A);if(!is_array($rows))return [];
    foreach($rows as &$row){$other=(int)$row['sender_id']===$user_id?(int)$row['recipient_id']:(int)$row['sender_id'];$row['other_user']=get_userdata($other);$row['unread_count']=(int)$wpdb->get_var($wpdb->prepare("SELECT COUNT(*) FROM {$table} WHERE thread_key=%s AND recipient_id=%d AND is_read=0 AND deleted_by_recipient=0",$row['thread_key'],$user_id));}unset($row);return $rows;
}

function jl_get_private_messages(int $user_id,int $other_id,int $limit=100): array
{
    global $wpdb;$table=jl_db_table('private_messages');$limit=max(1,min(200,$limit));$thread=jl_private_thread_key($user_id,$other_id);
    $rows=$wpdb->get_results($wpdb->prepare("SELECT * FROM {$table} WHERE thread_key=%s AND ((sender_id=%d AND deleted_by_sender=0) OR (recipient_id=%d AND deleted_by_recipient=0)) ORDER BY id ASC LIMIT %d",$thread,$user_id,$user_id,$limit),ARRAY_A);
    if(!is_array($rows))return [];foreach($rows as &$row)$row['attachment_ids']=jl_json_decode((string)($row['attachment_ids']??''));unset($row);return $rows;
}

function jl_mark_private_read(int $user_id,int $other_id=0): int
{
    global $wpdb;$table=jl_db_table('private_messages');
    if($other_id>0)return (int)$wpdb->query($wpdb->prepare("UPDATE {$table} SET is_read=1,read_at=%s WHERE recipient_id=%d AND thread_key=%s AND is_read=0",jl_now_mysql(),$user_id,jl_private_thread_key($user_id,$other_id)));
    return (int)$wpdb->query($wpdb->prepare("UPDATE {$table} SET is_read=1,read_at=%s WHERE recipient_id=%d AND is_read=0",jl_now_mysql(),$user_id));
}

function jl_private_unread_count(int $user_id): int
{
    global $wpdb;return (int)$wpdb->get_var($wpdb->prepare('SELECT COUNT(*) FROM '.jl_db_table('private_messages').' WHERE recipient_id=%d AND is_read=0 AND deleted_by_recipient=0',$user_id));
}

add_action('wp_ajax_jl_send_private',static function():void{jl_verify_ajax_nonce();jl_require_login_json();$ids=array_filter(array_map('intval',explode(',',(string)($_POST['attachment_ids']??''))));$r=jl_send_private_message(get_current_user_id(),(int)($_POST['recipient_id']??0),(string)wp_unslash($_POST['content']??''),$ids,(int)($_POST['reply_to']??0));jl_send_result($r,'私信已发送。');});
add_action('wp_ajax_jl_mark_private_read',static function():void{jl_verify_ajax_nonce();jl_require_login_json();jl_send_result(jl_mark_private_read(get_current_user_id(),(int)($_POST['other_id']??0)),'已读状态已更新。');});
