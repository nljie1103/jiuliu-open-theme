<?php
/** Database leases, settings snapshots, health checks and recovery tools. */

defined('ABSPATH') || exit;

function jl_db_supports_transactions(): bool
{
    global $wpdb;
    $engine = strtoupper((string)$wpdb->get_var("SELECT ENGINE FROM information_schema.TABLES WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME='" . esc_sql(jl_db_table('accounts')) . "' LIMIT 1"));
    return in_array($engine, ['INNODB','XTRADB'], true);
}

function jl_acquire_distributed_lease(string $resource, int $ttl = 30, string $owner = ''): string|WP_Error
{
    $resource = substr(sanitize_key(str_replace([':', '/'], '-', $resource)), 0, 191);
    if ($resource === '') return new WP_Error('jl_lease_resource', '租约资源名称无效。');
    $ttl = max(1, min(86400, $ttl));
    $owner = $owner !== '' ? hash('sha256', $owner) : hash('sha256', jl_random_token(32));
    global $wpdb; $table=jl_db_table('distributed_leases'); $now=jl_now_mysql(); $expires=gmdate('Y-m-d H:i:s', time()+$ttl);
    return jl_db_transaction(static function() use($wpdb,$table,$resource,$owner,$now,$expires){
        $row=$wpdb->get_row($wpdb->prepare("SELECT * FROM {$table} WHERE resource_key=%s FOR UPDATE",$resource),ARRAY_A);
        if(!$row){$ok=$wpdb->insert($table,['resource_key'=>$resource,'owner_token'=>$owner,'expires_at'=>$expires,'updated_at'=>$now],['%s','%s','%s','%s']);return $ok?$owner:new WP_Error('jl_lease_insert','无法创建分布式租约。');}
        if(strtotime((string)$row['expires_at'].' UTC')>time()&&!hash_equals((string)$row['owner_token'],$owner))return new WP_Error('jl_lease_busy','资源正在由其他节点处理。');
        $ok=$wpdb->update($table,['owner_token'=>$owner,'expires_at'=>$expires,'updated_at'=>$now],['resource_key'=>$resource],['%s','%s','%s'],['%s']);
        return $ok!==false?$owner:new WP_Error('jl_lease_update','无法更新分布式租约。');
    });
}

function jl_refresh_distributed_lease(string $resource,string $owner,int $ttl=30): bool
{
    global $wpdb;$expires=gmdate('Y-m-d H:i:s',time()+max(1,min(86400,$ttl)));
    return $wpdb->update(jl_db_table('distributed_leases'),['expires_at'=>$expires,'updated_at'=>jl_now_mysql()],['resource_key'=>sanitize_key(str_replace([':','/'],'-',$resource)),'owner_token'=>$owner],['%s','%s'],['%s','%s'])===1;
}

function jl_release_distributed_lease(string $resource,string $owner): bool
{
    global $wpdb;return $wpdb->delete(jl_db_table('distributed_leases'),['resource_key'=>sanitize_key(str_replace([':','/'],'-',$resource)),'owner_token'=>$owner],['%s','%s'])===1;
}

function jl_cleanup_distributed_leases(): int
{
    global $wpdb;return (int)$wpdb->query($wpdb->prepare('DELETE FROM '.jl_db_table('distributed_leases').' WHERE expires_at<%s',jl_now_mysql()));
}
add_action('jl_hourly_maintenance','jl_cleanup_distributed_leases',60);

function jl_create_settings_snapshot(string $label='手动快照'): int|WP_Error
{
    global $wpdb;$settings=jl_get_settings();$modules=jl_get_home_modules();$payload=jl_json_encode(['settings'=>$settings,'modules'=>$modules]);$checksum=hash('sha256',$payload);
    $ok=$wpdb->insert(jl_db_table('settings_snapshots'),[
        'label'=>jl_clean_text($label,160),'theme_version'=>JL_THEME_VERSION,'db_version'=>(string)get_option('jl_db_version',''),
        'settings'=>jl_json_encode($settings),'modules'=>jl_json_encode($modules),'checksum'=>$checksum,'created_by'=>get_current_user_id(),'created_at'=>jl_now_mysql(),
    ],['%s','%s','%s','%s','%s','%s','%d','%s']);
    if(!$ok)return new WP_Error('jl_snapshot_insert','无法创建设置快照。');
    $id=(int)$wpdb->insert_id;do_action('jl_settings_snapshot_created',$id,$label,$checksum);return $id;
}

function jl_restore_settings_snapshot(int $snapshot_id): true|WP_Error
{
    global $wpdb;$row=$wpdb->get_row($wpdb->prepare('SELECT * FROM '.jl_db_table('settings_snapshots').' WHERE id=%d',$snapshot_id),ARRAY_A);
    if(!$row)return new WP_Error('jl_snapshot_missing','设置快照不存在。');
    $settings=jl_json_decode((string)$row['settings']);$modules=jl_json_decode((string)$row['modules']);
    if(!is_array($settings)||!is_array($modules))return new WP_Error('jl_snapshot_invalid','设置快照内容损坏。');
    $checksum=hash('sha256',jl_json_encode(['settings'=>$settings,'modules'=>$modules]));
    if(!hash_equals((string)$row['checksum'],$checksum))return new WP_Error('jl_snapshot_checksum','设置快照校验失败。');
    update_option('jl_theme_settings',$settings,false);update_option('jl_home_modules',$modules,false);jl_get_settings(true);jl_get_home_modules(true);
    do_action('jl_settings_snapshot_restored',$snapshot_id);return true;
}

function jl_system_health_report(): array
{
    global $wpdb;$checks=[];
    $checks['php']=['ok'=>version_compare(PHP_VERSION,'8.1','>='),'value'=>PHP_VERSION,'label'=>'PHP 版本'];
    $checks['wordpress']=['ok'=>version_compare(get_bloginfo('version'),'6.6','>='),'value'=>get_bloginfo('version'),'label'=>'WordPress 版本'];
    $checks['mysql']=['ok'=>true,'value'=>$wpdb->db_version(),'label'=>'数据库版本'];
    $checks['transactions']=['ok'=>jl_db_supports_transactions(),'value'=>jl_db_supports_transactions()?'InnoDB 可用':'不可用','label'=>'数据库事务'];
    $upload=wp_upload_dir();$checks['uploads']=['ok'=>empty($upload['error'])&&wp_is_writable((string)$upload['basedir']),'value'=>empty($upload['error'])?(string)$upload['basedir']:(string)$upload['error'],'label'=>'上传目录'];
    $checks['cron']=['ok'=>!defined('DISABLE_WP_CRON')||!DISABLE_WP_CRON,'value'=>(defined('DISABLE_WP_CRON')&&DISABLE_WP_CRON)?'已禁用（需系统 Cron）':'启用','label'=>'定时任务'];
    $checks['currency']=array_merge(['label'=>'订单汇率'],jl_currency_rate_health());
    $checks['https']=['ok'=>is_ssl()||wp_get_environment_type()!=='production','value'=>is_ssl()?'HTTPS':'HTTP','label'=>'HTTPS'];
    $checks['debug']=['ok'=>!defined('WP_DEBUG_DISPLAY')||!WP_DEBUG_DISPLAY,'value'=>(defined('WP_DEBUG_DISPLAY')&&WP_DEBUG_DISPLAY)?'前台显示错误':'安全','label'=>'错误显示'];
    return (array)apply_filters('jl_system_health_report',$checks);
}

function jl_health_score(array $report): int
{
    if(!$report)return 0;$ok=0;foreach($report as $check)if(!empty($check['ok']))$ok++;return (int)round($ok/count($report)*100);
}

add_action('admin_menu',static function():void{add_submenu_page('jiuliu-business','系统运行与恢复','系统运行','manage_options','jiuliu-operations','jl_render_operations_admin');},25);
add_action('admin_post_jl_create_snapshot',static function():void{if(!current_user_can('manage_options'))wp_die('没有权限。');check_admin_referer('jl_create_snapshot');jl_create_settings_snapshot((string)($_POST['label']??'手动快照'));wp_safe_redirect(admin_url('admin.php?page=jiuliu-operations&tab=snapshots&updated=1'));exit;});
add_action('admin_post_jl_restore_snapshot',static function():void{if(!current_user_can('manage_options'))wp_die('没有权限。');$id=max(0,(int)($_POST['snapshot_id']??0));check_admin_referer('jl_restore_snapshot_'.$id);$r=jl_restore_settings_snapshot($id);$url=admin_url('admin.php?page=jiuliu-operations&tab=snapshots');$url=add_query_arg(is_wp_error($r)?['error'=>rawurlencode($r->get_error_message())]:['restored'=>'1'],$url);wp_safe_redirect($url);exit;});

add_action('admin_post_jl_save_string_translation',static function():void{
    if(!current_user_can('manage_options'))wp_die('没有权限。');check_admin_referer('jl_save_string_translation');
    $result=jl_set_database_string_translation(sanitize_text_field((string)($_POST['locale']??'')),sanitize_text_field((string)($_POST['string_key']??'')),(string)wp_unslash($_POST['translated_value']??''));
    $url=admin_url('admin.php?page=jiuliu-operations&tab=translations');$url=add_query_arg(is_wp_error($result)?['error'=>rawurlencode($result->get_error_message())]:['updated'=>'1'],$url);wp_safe_redirect($url);exit;
});

function jl_render_operations_admin():void
{
    if(!current_user_can('manage_options'))return;global $wpdb;$tab=sanitize_key((string)($_GET['tab']??'health'));
    echo '<div class="wrap"><h1>系统运行与恢复</h1><nav class="nav-tab-wrapper">';foreach(['health'=>'健康检查','currency'=>'汇率','translations'=>'界面翻译','snapshots'=>'设置快照','deployment'=>'部署配置'] as $k=>$v)echo '<a class="nav-tab '.($tab===$k?'nav-tab-active':'').'" href="'.esc_url(admin_url('admin.php?page=jiuliu-operations&tab='.$k)).'">'.esc_html($v).'</a>';echo '</nav>';
    if($tab==='currency'){
        $health=jl_currency_rate_health();echo '<h2>当前订单汇率</h2><pre>'.esc_html(wp_json_encode($health,JSON_PRETTY_PRINT|JSON_UNESCAPED_UNICODE)).'</pre><h2>录入汇率</h2><form method="post" action="'.esc_url(admin_url('admin-post.php')).'"><input type="hidden" name="action" value="jl_record_exchange_rate">';wp_nonce_field('jl_record_exchange_rate');echo '<table class="form-table"><tr><th>基础货币</th><td><input name="base" value="'.esc_attr(jl_base_currency()).'"></td></tr><tr><th>结算货币</th><td><input name="quote" value="'.esc_attr(jl_settlement_currency()).'"></td></tr><tr><th>汇率</th><td><input type="number" step="0.000000000001" min="0.000000000001" name="rate" required></td></tr><tr><th>来源</th><td><input name="source" value="manual"></td></tr><tr><th>有效秒数</th><td><input type="number" min="0" name="ttl" value="86400"><p class="description">0 表示长期有效。</p></td></tr></table><button class="button button-primary">保存汇率</button></form>';
        $rows=$wpdb->get_results('SELECT * FROM '.jl_db_table('currency_rates').' ORDER BY id DESC LIMIT 100',ARRAY_A);echo '<h2>汇率历史</h2><table class="widefat striped"><thead><tr><th>货币对</th><th>汇率</th><th>来源</th><th>生效/过期</th></tr></thead><tbody>';foreach((array)$rows as $r)echo '<tr><td>'.esc_html($r['base_currency'].'→'.$r['quote_currency']).'</td><td><code>'.esc_html($r['rate']).'</code></td><td>'.esc_html($r['source']).'</td><td>'.esc_html($r['effective_at']).'<br>'.esc_html((string)$r['expires_at']).'</td></tr>';echo '</tbody></table>';
    }elseif($tab==='translations'){
        echo '<h2>界面字符串覆盖</h2><p>用于补充主题词典。字符串键必须由字母、数字、点、下划线或连字符组成。</p><form method="post" action="'.esc_url(admin_url('admin-post.php')).'"><input type="hidden" name="action" value="jl_save_string_translation">';wp_nonce_field('jl_save_string_translation');echo '<table class="form-table"><tr><th>语言</th><td><select name="locale">';foreach(jl_supported_locales() as $locale=>$label)echo '<option value="'.esc_attr($locale).'">'.esc_html($label.' '.$locale).'</option>';echo '</select></td></tr><tr><th>字符串键</th><td><input class="regular-text" name="string_key" required pattern="[A-Za-z0-9_.-]{1,191}"></td></tr><tr><th>译文</th><td><textarea class="large-text" rows="4" name="translated_value"></textarea><p class="description">留空保存会删除该覆盖。</p></td></tr></table><button class="button button-primary">保存译文</button></form>';
        $rows=$wpdb->get_results('SELECT * FROM '.jl_db_table('string_translations').' ORDER BY updated_at DESC LIMIT 200',ARRAY_A);echo '<h2>最近译文</h2><table class="widefat striped"><thead><tr><th>语言</th><th>键</th><th>译文</th><th>更新时间</th></tr></thead><tbody>';foreach((array)$rows as $r)echo '<tr><td>'.esc_html($r['locale']).'</td><td><code>'.esc_html($r['string_key']).'</code></td><td>'.wp_kses_post($r['translated_value']).'</td><td>'.esc_html($r['updated_at']).'</td></tr>';echo '</tbody></table>';
    }elseif($tab==='snapshots'){
        echo '<h2>创建快照</h2><form method="post" action="'.esc_url(admin_url('admin-post.php')).'"><input type="hidden" name="action" value="jl_create_snapshot">';wp_nonce_field('jl_create_snapshot');echo '<input class="regular-text" name="label" value="手动快照"><button class="button button-primary">立即创建</button></form>';
        $rows=$wpdb->get_results('SELECT * FROM '.jl_db_table('settings_snapshots').' ORDER BY id DESC LIMIT 50',ARRAY_A);echo '<h2>快照历史</h2><table class="widefat striped"><thead><tr><th>ID</th><th>标签</th><th>版本</th><th>校验</th><th>时间</th><th>操作</th></tr></thead><tbody>';foreach((array)$rows as $r){echo '<tr><td>'.(int)$r['id'].'</td><td>'.esc_html($r['label']).'</td><td>'.esc_html($r['theme_version'].' / '.$r['db_version']).'</td><td><code>'.esc_html(substr($r['checksum'],0,16)).'…</code></td><td>'.esc_html($r['created_at']).'</td><td><form method="post" action="'.esc_url(admin_url('admin-post.php')).'"><input type="hidden" name="action" value="jl_restore_snapshot"><input type="hidden" name="snapshot_id" value="'.(int)$r['id'].'">';wp_nonce_field('jl_restore_snapshot_'.(int)$r['id']);echo '<button class="button" onclick="return confirm(\'确认恢复此快照？当前设置会被覆盖。\')">恢复</button></form></td></tr>';}echo '</tbody></table>';
    }elseif($tab==='deployment'){
        echo '<h2>下载卸载配置示例</h2><p>请按真实站点路径修改，配置完成后再在测试环境验证。</p><h3>Nginx</h3><pre>'.esc_html(jl_nginx_download_config()).'</pre><h3>Apache</h3><pre>'.esc_html(jl_apache_download_config()).'</pre><h3>Meilisearch</h3><pre>'.esc_html(jl_meilisearch_deployment_config()).'</pre>';
    }else{
        $report=jl_system_health_report();echo '<h2>健康分数：'.jl_health_score($report).'/100</h2><table class="widefat striped"><thead><tr><th>项目</th><th>状态</th><th>详情</th></tr></thead><tbody>';foreach($report as $c)echo '<tr><td>'.esc_html((string)($c['label']??'')).'</td><td>'.(!empty($c['ok'])?'✅ 正常':'⚠️ 需要处理').'</td><td>'.esc_html((string)($c['message']??$c['value']??'')).'</td></tr>';echo '</tbody></table>';
    }echo '</div>';
}

function jl_nginx_download_config():string
{
    $root=jl_download_offload_root()?:'/var/www/example/wp-content/uploads';$prefix=(string)jl_get_setting('download_x_accel_prefix','/_jl_protected');return "location ^~ {$prefix}/ {\n    internal;\n    alias {$root}/;\n    add_header X-Content-Type-Options nosniff always;\n}";
}
function jl_apache_download_config():string{return "# 安装并启用 mod_xsendfile\nXSendFile On\nXSendFilePath \"".(jl_download_offload_root()?:'/var/www/example/wp-content/uploads')."\"";}
function jl_meilisearch_deployment_config():string{return "MEILI_ENV=production\nMEILI_MASTER_KEY=<生成至少32字节随机密钥>\nMEILI_DB_PATH=/var/lib/meilisearch/data.ms\n# 仅监听内网，由反向代理限制访问";}
