<?php
/** Front-end article submission and resumable chunk uploads. */

defined('ABSPATH') || exit;

function jl_upload_limits(int $user_id): array
{
    $membership=jl_get_membership($user_id);$max=(int)jl_get_theme_value('upload_max_mb',50);
    if($membership['type']==='annual')$max=(int)jl_get_theme_value('upload_max_mb_annual',200);
    elseif($membership['type']==='permanent')$max=(int)jl_get_theme_value('upload_max_mb_permanent',500);
    return ['max_bytes'=>max(1,$max)*MB_IN_BYTES,'chunk_bytes'=>max(1,min(20,(int)jl_get_theme_value('upload_chunk_mb',5)))*MB_IN_BYTES,'daily_files'=>max(1,min(200,(int)jl_get_theme_value('upload_daily_files',20)))];
}

function jl_upload_allowed_extensions(): array
{
    $raw=(string)jl_get_theme_value('upload_extensions','jpg,jpeg,png,gif,webp,pdf,zip,txt,mp4');
    return array_values(array_unique(array_filter(array_map('sanitize_key',explode(',',$raw)))));
}

function jl_create_upload_session(int $user_id,string $filename,int $filesize,int $total_chunks): array|WP_Error
{
    if(!get_userdata($user_id))return new WP_Error('jl_upload_user','用户不存在。');
    if(jl_user_is_forum_banned($user_id,'site'))return new WP_Error('jl_upload_banned','当前账号无法上传文件。');
    $limits=jl_upload_limits($user_id);$filename=sanitize_file_name($filename);$ext=strtolower((string)pathinfo($filename,PATHINFO_EXTENSION));
    if($filename===''||!in_array($ext,jl_upload_allowed_extensions(),true))return new WP_Error('jl_upload_extension','文件扩展名不允许。');
    if($filesize<=0||$filesize>$limits['max_bytes'])return new WP_Error('jl_upload_size','文件大小超过当前账号限制。');
    $total_chunks=max(1,min(10000,(int)ceil($filesize/max(1,(int)$limits['chunk_bytes']))));
    global $wpdb;$table=jl_db_table('upload_sessions');$today=gmdate('Y-m-d 00:00:00');
    $count=(int)$wpdb->get_var($wpdb->prepare("SELECT COUNT(*) FROM {$table} WHERE user_id=%d AND created_at>=%s",$user_id,$today));if($count>=$limits['daily_files'])return new WP_Error('jl_upload_daily','今日创建的上传任务已达上限。');
    $token=jl_random_token(24);$upload=wp_upload_dir();$dir=trailingslashit($upload['basedir']).'jiuliu-chunks/'.$user_id.'/'.substr(hash('sha256',$token),0,24);
    if(!wp_mkdir_p($dir))return new WP_Error('jl_upload_dir','无法创建上传临时目录。');
    file_put_contents($dir.'/.htaccess',"Deny from all\n");file_put_contents($dir.'/index.php',"<?php exit;\n");
    $ok=$wpdb->insert($table,['token_hash'=>hash('sha256',$token),'user_id'=>$user_id,'filename'=>$filename,'filesize'=>$filesize,'chunk_size'=>$limits['chunk_bytes'],'total_chunks'=>$total_chunks,'received_chunks'=>0,'status'=>'uploading','temp_dir'=>$dir,'created_at'=>jl_now_mysql(),'expires_at'=>gmdate('Y-m-d H:i:s',time()+DAY_IN_SECONDS)],['%s','%d','%s','%d','%d','%d','%d','%s','%s','%s','%s']);
    if(!$ok){wp_delete_file($dir.'/.htaccess');return new WP_Error('jl_upload_session','上传任务创建失败。');}
    return ['id'=>(int)$wpdb->insert_id,'token'=>$token,'chunk_size'=>$limits['chunk_bytes'],'total_chunks'=>$total_chunks,'expires_at'=>gmdate('c',time()+DAY_IN_SECONDS)];
}

function jl_get_upload_session(string $token,int $user_id,bool $for_update=false): ?array
{
    global $wpdb;$lock=$for_update?' FOR UPDATE':'';$row=$wpdb->get_row($wpdb->prepare("SELECT * FROM ".jl_db_table('upload_sessions')." WHERE token_hash=%s AND user_id=%d LIMIT 1{$lock}",hash('sha256',$token),$user_id),ARRAY_A);return is_array($row)?$row:null;
}

function jl_store_upload_chunk(string $token,int $user_id,int $index,string $source_path): array|WP_Error
{
    $session=jl_get_upload_session($token,$user_id);if(!$session||$session['status']!=='uploading')return new WP_Error('jl_upload_session_missing','上传任务不存在或状态无效。');
    if(strtotime((string)$session['expires_at'])<time())return new WP_Error('jl_upload_expired','上传任务已过期。');
    if($index<0||$index>=(int)$session['total_chunks']||!is_file($source_path))return new WP_Error('jl_upload_chunk','分片参数无效。');
    $size=(int)filesize($source_path);if($size<=0||$size>(int)$session['chunk_size']+1024)return new WP_Error('jl_upload_chunk_size','分片大小无效。');
    $target=trailingslashit((string)$session['temp_dir']).sprintf('%08d.part',$index);$tmp=$target.'.tmp-'.jl_random_token(4);
    if(!copy($source_path,$tmp)||!rename($tmp,$target))return new WP_Error('jl_upload_write','分片保存失败。');
    $parts=glob(trailingslashit((string)$session['temp_dir']).'*.part')?:[];global $wpdb;$wpdb->update(jl_db_table('upload_sessions'),['received_chunks'=>count($parts),'updated_at'=>jl_now_mysql()],['id'=>(int)$session['id']]);
    return ['received'=>count($parts),'total'=>(int)$session['total_chunks'],'complete'=>count($parts)===(int)$session['total_chunks']];
}

function jl_finalize_upload_session(string $token,int $user_id,int $parent_post_id=0): array|WP_Error
{
    global $wpdb;$table=jl_db_table('upload_sessions');
    return jl_db_transaction(static function()use($wpdb,$table,$token,$user_id,$parent_post_id){
        $session=jl_get_upload_session($token,$user_id,true);if(!$session)return new WP_Error('jl_upload_session_missing','上传任务不存在。');
        if($session['status']==='completed'&&(int)$session['attachment_id']>0)return ['attachment_id'=>(int)$session['attachment_id'],'url'=>wp_get_attachment_url((int)$session['attachment_id'])];
        if($session['status']!=='uploading')return new WP_Error('jl_upload_state','上传任务状态无效。');
        $dir=trailingslashit((string)$session['temp_dir']);$final=$dir.'assembled-'.sanitize_file_name((string)$session['filename']);$out=fopen($final,'wb');if(!$out)return new WP_Error('jl_upload_assemble','无法创建合并文件。');
        for($i=0;$i<(int)$session['total_chunks'];$i++){$part=$dir.sprintf('%08d.part',$i);if(!is_file($part)){fclose($out);return new WP_Error('jl_upload_incomplete','上传分片不完整。');}$in=fopen($part,'rb');if(!$in){fclose($out);return new WP_Error('jl_upload_read','无法读取上传分片。');}stream_copy_to_stream($in,$out);fclose($in);}fclose($out);
        if((int)filesize($final)!==(int)$session['filesize'])return new WP_Error('jl_upload_size_mismatch','合并文件大小不一致。');
        $check=wp_check_filetype_and_ext($final,(string)$session['filename']);if(empty($check['ext'])||!in_array(strtolower((string)$check['ext']),jl_upload_allowed_extensions(),true))return new WP_Error('jl_upload_type','文件类型验证失败。');
        require_once ABSPATH.'wp-admin/includes/file.php';require_once ABSPATH.'wp-admin/includes/media.php';require_once ABSPATH.'wp-admin/includes/image.php';
        $sideload=['name'=>(string)$session['filename'],'type'=>(string)($check['type']??'application/octet-stream'),'tmp_name'=>$final,'error'=>0,'size'=>(int)$session['filesize']];
        $attachment_id=media_handle_sideload($sideload,$parent_post_id);if(is_wp_error($attachment_id))return $attachment_id;
        $wpdb->update($table,['status'=>'completed','attachment_id'=>(int)$attachment_id,'completed_at'=>jl_now_mysql(),'updated_at'=>jl_now_mysql()],['id'=>(int)$session['id']]);
        foreach(glob($dir.'*.part')?:[] as $part)wp_delete_file($part);@unlink($dir.'/.htaccess');@unlink($dir.'/index.php');@rmdir($dir);
        do_action('jl_chunk_upload_completed',(int)$attachment_id,$user_id,$session);
        return ['attachment_id'=>(int)$attachment_id,'url'=>wp_get_attachment_url((int)$attachment_id),'title'=>get_the_title((int)$attachment_id)];
    });
}

function jl_handle_frontend_post_submit(): void
{
    if(!is_user_logged_in())auth_redirect();check_admin_referer('jl_frontend_post_submit');$user_id=get_current_user_id();
    if(jl_user_is_forum_banned($user_id,'site'))wp_die('当前账号不能投稿。');
    $post_id=max(0,(int)($_POST['post_id']??0));$title=jl_clean_text($_POST['title']??'',180);$content=wp_kses_post((string)wp_unslash($_POST['content']??''));$excerpt=sanitize_textarea_field((string)wp_unslash($_POST['excerpt']??''));
    if($title===''||mb_strlen(trim(wp_strip_all_tags($content)))<20)wp_die('标题不能为空，正文至少需要 20 个字。');
    $data=['post_type'=>'post','post_title'=>$title,'post_content'=>$content,'post_excerpt'=>$excerpt,'post_status'=>current_user_can('publish_posts')?'publish':'pending'];
    if($post_id){$old=get_post($post_id);if(!$old||$old->post_type!=='post'||((int)$old->post_author!==$user_id&&!current_user_can('edit_post',$post_id)))wp_die('无权编辑该文章。');$data['ID']=$post_id;$result=wp_update_post(wp_slash($data),true);}else{$data['post_author']=$user_id;$result=wp_insert_post(wp_slash($data),true);}
    if(is_wp_error($result))wp_die(esc_html($result->get_error_message()));$post_id=(int)$result;
    $categories=array_filter(array_map('intval',(array)($_POST['categories']??[])));if($categories)wp_set_post_categories($post_id,$categories,false);
    $attachment_ids=array_filter(array_map('intval',explode(',',(string)($_POST['attachment_ids']??''))));foreach($attachment_ids as $attachment_id){$attachment=get_post($attachment_id);if($attachment&&$attachment->post_type==='attachment'&&(int)$attachment->post_author===$user_id)wp_update_post(['ID'=>$attachment_id,'post_parent'=>$post_id]);}
    do_action('jl_frontend_post_submitted',$post_id,$user_id);wp_safe_redirect(get_post_status($post_id)==='publish'?get_permalink($post_id):add_query_arg('submitted','1',home_url('/user/')));exit;
}
add_action('admin_post_jl_frontend_post_submit','jl_handle_frontend_post_submit');

function jl_frontend_post_form_shortcode(array $atts): string
{
    if(!is_user_logged_in())return '<a class="jl-button" href="'.esc_url(wp_login_url(jl_current_url())).'">登录后投稿</a>';
    $post_id=max(0,(int)($atts['post_id']??($_GET['edit_post']??0)));$post=$post_id?get_post($post_id):null;if($post&&((int)$post->post_author!==get_current_user_id()&&!current_user_can('edit_post',$post_id)))return '<p>无权编辑该文章。</p>';
    $categories=get_categories(['hide_empty'=>false]);ob_start();?><form class="jl-submission-form" method="post" action="<?php echo esc_url(admin_url('admin-post.php'));?>"><input type="hidden" name="action" value="jl_frontend_post_submit"><input type="hidden" name="post_id" value="<?php echo (int)$post_id;?>"><input type="hidden" name="attachment_ids" value="" data-jl-upload-attachments><?php wp_nonce_field('jl_frontend_post_submit');?><label>标题<input name="title" maxlength="180" required value="<?php echo esc_attr($post?$post->post_title:'');?>"></label><label>分类<select name="categories[]" multiple><?php foreach($categories as $cat):?><option value="<?php echo (int)$cat->term_id;?>"><?php echo esc_html($cat->name);?></option><?php endforeach;?></select></label><label>摘要<textarea name="excerpt" rows="3"><?php echo esc_textarea($post?$post->post_excerpt:'');?></textarea></label><label>正文<textarea name="content" rows="18" minlength="20" required><?php echo esc_textarea($post?$post->post_content:'');?></textarea></label><div class="jl-chunk-upload" data-jl-chunk-upload><input type="file" multiple><button type="button" class="jl-button jl-button--ghost" data-jl-upload-start>上传附件</button><progress max="100" value="0"></progress><div data-jl-upload-list></div></div><button class="jl-button"><?php echo $post?'保存修改':'提交文章';?></button></form><?php return (string)ob_get_clean();
}
add_shortcode('jl_frontend_post_form','jl_frontend_post_form_shortcode');

add_action('wp_ajax_jl_upload_start',static function():void{jl_verify_ajax_nonce();jl_require_login_json();jl_send_result(jl_create_upload_session(get_current_user_id(),(string)($_POST['filename']??''),(int)($_POST['filesize']??0),(int)($_POST['total_chunks']??1)),'上传任务已创建。');});
add_action('wp_ajax_jl_upload_chunk',static function():void{jl_verify_ajax_nonce();jl_require_login_json();if(empty($_FILES['chunk']['tmp_name'])||!is_uploaded_file($_FILES['chunk']['tmp_name']))jl_send_result(new WP_Error('jl_upload_chunk_missing','未收到上传分片。'));jl_send_result(jl_store_upload_chunk((string)($_POST['token']??''),get_current_user_id(),(int)($_POST['index']??0),(string)$_FILES['chunk']['tmp_name']),'分片已接收。');});
add_action('wp_ajax_jl_upload_finalize',static function():void{jl_verify_ajax_nonce();jl_require_login_json();jl_send_result(jl_finalize_upload_session((string)($_POST['token']??''),get_current_user_id(),(int)($_POST['parent_post_id']??0)),'文件上传完成。');});

add_action('jl_hourly_maintenance',static function():void{global $wpdb;$table=jl_db_table('upload_sessions');$rows=$wpdb->get_results($wpdb->prepare("SELECT * FROM {$table} WHERE status='uploading' AND expires_at<%s LIMIT 100",jl_now_mysql()),ARRAY_A);foreach((array)$rows as $row){$dir=(string)$row['temp_dir'];foreach(glob(trailingslashit($dir).'*')?:[] as $file)if(is_file($file))wp_delete_file($file);@rmdir($dir);$wpdb->update($table,['status'=>'expired','updated_at'=>jl_now_mysql()],['id'=>(int)$row['id']]);}},20);
