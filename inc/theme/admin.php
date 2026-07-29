<?php
/** Appearance console and business administration. */
defined('ABSPATH') || exit;

add_action('admin_menu', static function (): void {
    add_theme_page('九流外观控制台','九流主题设置','manage_options','jiuliu-theme-settings','jl_render_theme_settings_page');
    add_menu_page('九流业务中心','九流业务','manage_options','jiuliu-business','jl_render_business_page','dashicons-money-alt',58);
});

add_action('admin_enqueue_scripts', static function(string $hook): void {
    if(!in_array($hook,['appearance_page_jiuliu-theme-settings','toplevel_page_jiuliu-business','jiuliu_page_jiuliu-finance','jiuliu_page_jiuliu-payments','jiuliu_page_jiuliu-social-login'],true))return;
    wp_enqueue_media();
    wp_enqueue_style('jl-admin-settings',JL_THEME_URL.'/assets/css/admin.css',[],JL_THEME_VERSION);
    wp_enqueue_script('jl-admin-settings',JL_THEME_URL.'/assets/js/admin-settings.js',['jquery','jquery-ui-sortable'],JL_THEME_VERSION,true);
    wp_localize_script('jl-admin-settings','JLAdminSettings',[
        'moduleTypes'=>jl_home_module_types(),'previewUrl'=>add_query_arg('jl_preview','1',home_url('/')),
        'confirmRemove'=>'确认删除这个首页模块吗？','settingCount'=>jl_settings_count(),'sectionCount'=>count(jl_settings_schema()),
    ]);
});

add_action('admin_post_jl_theme_save', static function():void{
    if(!current_user_can('manage_options'))wp_die('没有权限。');check_admin_referer('jl_theme_save');
    if (function_exists('jl_create_settings_snapshot')) jl_create_settings_snapshot('保存前自动快照');
    jl_update_theme_settings(is_array($_POST['settings']??null)?wp_unslash($_POST['settings']):[]);
    jl_update_home_modules(is_array($_POST['modules']??null)?wp_unslash($_POST['modules']):[]);
    wp_safe_redirect(add_query_arg(['page'=>'jiuliu-theme-settings','updated'=>'1'],admin_url('themes.php')));exit;
});
add_action('admin_post_jl_theme_preset',static function():void{
    if(!current_user_can('manage_options'))wp_die('没有权限。');check_admin_referer('jl_theme_preset');
    if (function_exists('jl_create_settings_snapshot')) jl_create_settings_snapshot('应用预设前快照');
    jl_apply_theme_preset(sanitize_key((string)($_POST['preset']??'')));
    wp_safe_redirect(add_query_arg(['page'=>'jiuliu-theme-settings','preset'=>'1'],admin_url('themes.php')));exit;
});
add_action('admin_post_jl_theme_export',static function():void{
    if(!current_user_can('manage_options'))wp_die('没有权限。');check_admin_referer('jl_theme_export');
    $payload=['format'=>'jiuliu-open-theme-settings','version'=>JL_THEME_VERSION,'exported_at'=>gmdate('c'),'settings'=>jl_redact_secret_settings(jl_get_settings()),'home_modules'=>jl_get_home_modules()];
    nocache_headers();header('Content-Type: application/json; charset=utf-8');header('Content-Disposition: attachment; filename="jiuliu-theme-settings-'.gmdate('Ymd-His').'.json"');
    echo wp_json_encode($payload,JSON_PRETTY_PRINT|JSON_UNESCAPED_UNICODE|JSON_UNESCAPED_SLASHES);exit;
});
add_action('admin_post_jl_theme_import',static function():void{
    if(!current_user_can('manage_options'))wp_die('没有权限。');check_admin_referer('jl_theme_import');$raw=trim((string)wp_unslash($_POST['import_json']??''));
    if(!empty($_FILES['import_file']['tmp_name'])&&is_uploaded_file($_FILES['import_file']['tmp_name'])){if((int)$_FILES['import_file']['size']>2*1024*1024)wp_die('导入文件超过 2MB。');$raw=(string)file_get_contents($_FILES['import_file']['tmp_name']);}
    $payload=json_decode($raw,true);if(!is_array($payload)||($payload['format']??'')!=='jiuliu-open-theme-settings')wp_die('不是有效的九流主题设置文件。');
    if (function_exists('jl_create_settings_snapshot')) jl_create_settings_snapshot('导入配置前快照');
    if(isset($payload['settings'])&&is_array($payload['settings']))jl_update_theme_settings($payload['settings']);if(isset($payload['home_modules'])&&is_array($payload['home_modules']))jl_update_home_modules($payload['home_modules']);
    wp_safe_redirect(add_query_arg(['page'=>'jiuliu-theme-settings','imported'=>'1'],admin_url('themes.php')));exit;
});
add_action('admin_post_jl_theme_rollback',static function():void{
    if(!current_user_can('manage_options'))wp_die('没有权限。');check_admin_referer('jl_theme_rollback');$index=max(0,(int)($_POST['snapshot']??0));$history=get_option('jl_theme_settings_history',[]);
    if(isset($history[$index])&&is_array($history[$index])){if(is_array($history[$index]['settings']??null))update_option('jl_theme_settings',$history[$index]['settings'],false);if(is_array($history[$index]['modules']??null))update_option('jl_home_modules',$history[$index]['modules'],false);jl_get_settings(true);jl_get_home_modules(true);}
    wp_safe_redirect(add_query_arg(['page'=>'jiuliu-theme-settings','rolled_back'=>'1'],admin_url('themes.php')));exit;
});

function jl_render_setting_field(string $key,array $field,mixed $value):void
{
    $name='settings['.$key.']';$type=(string)($field['type']??'text');$attrs=' data-jl-setting="'.esc_attr($key).'"';if(!empty($field['css_var']))$attrs.=' data-jl-preview-var="'.esc_attr((string)$field['css_var']).'"';
    $depends=jl_setting_dependencies_json($field);$search=strtolower((string)($field['label']??$key).' '.$key.' '.($field['description']??''));
    echo '<div class="jl-setting-card" data-setting-search="'.esc_attr($search).'"'.($depends?' data-depends="'.esc_attr($depends).'"':'').'><div class="jl-setting-label"><label for="jl-'.esc_attr($key).'">'.esc_html($field['label']??$key).'</label><code>'.esc_html($key).'</code></div><div class="jl-setting-control">';
    if($type==='checkbox')echo '<label class="jl-switch"><input id="jl-'.esc_attr($key).'" type="checkbox" name="'.esc_attr($name).'" value="1"'.checked(jl_value_enabled($value),true,false).$attrs.'><span></span></label>';
    elseif($type==='select'){echo '<select id="jl-'.esc_attr($key).'" name="'.esc_attr($name).'"'.$attrs.'>';foreach((array)($field['options']??[]) as $option=>$label)echo '<option value="'.esc_attr((string)$option).'"'.selected((string)$value,(string)$option,false).'>'.esc_html($label).'</option>';echo '</select>';}
    elseif(in_array($type,['textarea','code','secret_textarea'],true)){$secret=$type==='secret_textarea';echo '<textarea id="jl-'.esc_attr($key).'" class="large-text '.($type==='code'?'code':'').'" rows="'.($type==='code'?7:4).'" name="'.esc_attr($name).'"'.$attrs.' placeholder="'.($secret&&$value!==''?'已保存，留空保持不变':'').'">'.($secret?'':esc_textarea((string)$value)).'</textarea>';}
    elseif($type==='media'){echo '<div class="jl-media-control"><input id="jl-'.esc_attr($key).'" class="regular-text" type="url" name="'.esc_attr($name).'" value="'.esc_attr((string)$value).'"'.$attrs.'><button type="button" class="button" data-jl-media>选择媒体</button><button type="button" class="button-link-delete" data-jl-media-clear>清除</button><span class="jl-media-preview">'.($value?'<img src="'.esc_url((string)$value).'" alt="">':'').'</span></div>';}
    else{$htmlType=in_array($type,['number','color','url','password'],true)?$type:'text';$shown=$htmlType==='password'?'':(string)$value;echo '<input id="jl-'.esc_attr($key).'" class="'.($htmlType==='color'?'jl-color':'regular-text').'" type="'.esc_attr($htmlType).'" name="'.esc_attr($name).'" value="'.esc_attr($shown).'"'.($htmlType==='password'&&$value!==''?' placeholder="已保存，留空保持不变" autocomplete="new-password"':'');foreach(['min','max','step'] as $a)if(isset($field[$a]))echo ' '.$a.'="'.esc_attr((string)$field[$a]).'"';echo $attrs.'>';}
    if(!empty($field['unit']))echo ' <span class="description">'.esc_html((string)$field['unit']).'</span>';if(!empty($field['description']))echo '<p class="description">'.esc_html((string)$field['description']).'</p>';echo '</div></div>';
}

function jl_render_home_module_editor(array $module,int $index):void
{
    $module=array_merge(jl_home_module_defaults((string)($module['type']??'latest_posts')),$module);$types=jl_home_module_types();$categories=get_categories(['hide_empty'=>false]);
    echo '<article class="jl-module-editor" data-module-index="'.$index.'"><header><span class="dashicons dashicons-move"></span><strong>'.esc_html($types[$module['type']]??$module['type']).'</strong><div><button type="button" class="button-link" data-toggle-module>折叠</button> <button type="button" class="button-link" data-duplicate-module>复制</button> <button type="button" class="button-link-delete" data-remove-module>删除</button></div></header><div class="jl-module-fields">';
    echo '<input type="hidden" name="modules['.$index.'][id]" value="'.esc_attr($module['id']).'">';
    echo '<label>类型<select name="modules['.$index.'][type]" data-module-type>';foreach($types as $value=>$label)echo '<option value="'.esc_attr($value).'"'.selected($module['type'],$value,false).'>'.esc_html($label).'</option>';echo '</select></label>';
    echo '<label>启用<input type="checkbox" name="modules['.$index.'][enabled]" value="1"'.checked(!empty($module['enabled']),true,false).'></label>';
    foreach(['title'=>'标题','subtitle'=>'副标题','button_text'=>'按钮文字','button_url'=>'按钮链接'] as $key=>$label)echo '<label>'.$label.'<input name="modules['.$index.']['.$key.']" value="'.esc_attr((string)$module[$key]).'"></label>';
    echo '<label>数量<input type="number" min="1" max="50" name="modules['.$index.'][count]" value="'.(int)$module['count'].'"></label><label>布局<select name="modules['.$index.'][layout]">';foreach(['cover'=>'封面','grid'=>'网格','list'=>'列表','compact'=>'紧凑','minimal'=>'极简','cards'=>'卡片','masonry'=>'瀑布流','carousel'=>'轮播'] as $value=>$label)echo '<option value="'.$value.'"'.selected($module['layout'],$value,false).'>'.$label.'</option>';echo '</select></label>';
    echo '<label>列数<select name="modules['.$index.'][columns]">';for($i=1;$i<=6;$i++)echo '<option value="'.$i.'"'.selected((int)$module['columns'],$i,false).'>'.$i.'</option>';echo '</select></label>';
    echo '<label>分类<select name="modules['.$index.'][category]"><option value="0">全部</option>';foreach($categories as $category)echo '<option value="'.(int)$category->term_id.'"'.selected((int)$module['category'],(int)$category->term_id,false).'>'.esc_html($category->name).'</option>';echo '</select></label>';
    echo '<label>可见范围<select name="modules['.$index.'][visibility]">';foreach(['all'=>'全部','guest'=>'仅访客','logged'=>'仅登录','desktop'=>'仅桌面','tablet'=>'仅平板','mobile'=>'仅手机'] as $value=>$label)echo '<option value="'.$value.'"'.selected($module['visibility'],$value,false).'>'.$label.'</option>';echo '</select></label>';
    echo '<label>显示更多<input type="checkbox" name="modules['.$index.'][show_more]" value="1"'.checked(!empty($module['show_more']),true,false).'></label><label>背景色<input type="color" name="modules['.$index.'][background]" value="'.esc_attr((string)$module['background']).'"></label><label>背景图片<div class="jl-media-control"><input type="url" name="modules['.$index.'][background_image]" value="'.esc_attr((string)$module['background_image']).'"><button type="button" class="button" data-jl-media>选择</button></div></label>';
    echo '<label class="jl-module-html">内容 / JSON / HTML<textarea name="modules['.$index.'][html]" rows="5">'.esc_textarea((string)$module['html']).'</textarea></label></div></article>';
}

function jl_render_theme_settings_page():void
{
    if(!current_user_can('manage_options'))return;$settings=array_merge(jl_settings_defaults(),jl_get_settings());$modules=jl_get_home_modules();$history=get_option('jl_theme_settings_history',[]);
    echo '<div class="wrap jl-settings-wrap"><div class="jl-console-header"><div><h1>九流外观控制台 <small>'.esc_html(JL_THEME_VERSION).'</small></h1><p>干净安装后从这里重新配置外观，不依赖旧主题设置或迁移数据。</p></div><div class="jl-console-stats"><span><strong>'.count(jl_appearance_settings_schema()).'</strong>外观分区</span><span><strong>'.jl_appearance_settings_count().'</strong>外观配置</span><span><strong>'.jl_settings_count().'</strong>全部配置</span><span><strong>'.count(jl_home_module_types()).'</strong>首页模块</span></div></div>';
    foreach(['updated'=>'全部设置已保存。','imported'=>'配置已导入。','rolled_back'=>'已恢复历史快照。','preset'=>'外观预设已应用。'] as $flag=>$message)if(!empty($_GET[$flag]))echo '<div class="notice notice-success"><p>'.esc_html($message).'</p></div>';
    echo '<div class="jl-preset-bar"><strong>快速预设</strong>';foreach(jl_theme_presets() as $key=>$preset){echo '<form method="post" action="'.esc_url(admin_url('admin-post.php')).'"><input type="hidden" name="action" value="jl_theme_preset"><input type="hidden" name="preset" value="'.esc_attr($key).'">';wp_nonce_field('jl_theme_preset');echo '<button class="button">'.esc_html($preset['label']).'</button></form>';}echo '</div>';
    echo '<div class="jl-settings-layout"><div class="jl-settings-main"><div class="jl-settings-search"><input type="search" placeholder="搜索设置名称、键名或说明…" data-jl-setting-search><span data-jl-search-count></span></div><form method="post" action="'.esc_url(admin_url('admin-post.php')).'" id="jl-theme-settings-form"><input type="hidden" name="action" value="jl_theme_save">';wp_nonce_field('jl_theme_save');
    echo '<nav class="jl-settings-tabs">';foreach(jl_settings_schema() as $id=>$section)echo '<button type="button" data-settings-tab="'.esc_attr($id).'">'.esc_html((string)($section['title']??$id)).'</button>';echo '<button type="button" data-settings-tab="homepage">首页搭建</button><button type="button" data-settings-tab="tools">导入与快照</button></nav>';
    foreach(jl_settings_schema() as $id=>$section){echo '<section class="jl-settings-panel" data-settings-panel="'.esc_attr($id).'"><div class="jl-panel-heading"><div><h2>'.esc_html((string)($section['title']??$id)).'</h2><p>'.count($section['fields']).' 项设置</p></div></div><div class="jl-setting-grid">';foreach((array)($section['fields']??[]) as $key=>$field)jl_render_setting_field($key,$field,$settings[$key]??($field['default']??''));echo '</div></section>';}
    echo '<section class="jl-settings-panel" data-settings-panel="homepage"><div class="jl-panel-heading"><div><h2>首页模块搭建</h2><p>支持拖拽排序、复制、折叠、设备可见性和模块背景。</p></div><button type="button" class="button button-primary" data-add-module>添加模块</button></div><div id="jl-home-modules">';foreach($modules as $index=>$module)jl_render_home_module_editor($module,$index);echo '</div></section>';
    echo '<section class="jl-settings-panel" data-settings-panel="tools"><h2>导入、导出与历史快照</h2><div class="jl-tools-grid"><form method="post" action="'.esc_url(admin_url('admin-post.php')).'"><input type="hidden" name="action" value="jl_theme_export">';wp_nonce_field('jl_theme_export');echo '<p>导出当前原生主题设置和首页模块。</p><button class="button">导出 JSON</button></form><form method="post" enctype="multipart/form-data" action="'.esc_url(admin_url('admin-post.php')).'"><input type="hidden" name="action" value="jl_theme_import">';wp_nonce_field('jl_theme_import');echo '<input type="file" name="import_file" accept="application/json,.json"><textarea name="import_json" rows="5" placeholder="或粘贴 JSON"></textarea><p><button class="button">导入配置</button></p></form><form method="post" action="'.esc_url(admin_url('admin-post.php')).'"><input type="hidden" name="action" value="jl_theme_rollback">';wp_nonce_field('jl_theme_rollback');echo '<select name="snapshot">';foreach((array)$history as $index=>$snapshot)echo '<option value="'.(int)$index.'">'.esc_html(wp_date('Y-m-d H:i:s',(int)($snapshot['time']??0))).'</option>';echo '</select><p><button class="button">恢复所选快照</button></p></form></div></section>';
    echo '<div class="jl-save-bar">'.get_submit_button('保存全部设置','primary large','submit',false).'<span>保存前自动建立快照，最多保留 10 份。</span></div></form></div>';
    echo '<aside class="jl-preview-pane"><div class="jl-preview-toolbar"><strong>响应式实时预览</strong><div><button type="button" class="button" data-preview-size="desktop">桌面</button><button type="button" class="button" data-preview-size="tablet">平板</button><button type="button" class="button" data-preview-size="mobile">手机</button><button type="button" class="button" data-refresh-preview>刷新</button></div></div><div class="jl-preview-stage" data-preview-stage="desktop"><iframe title="主题实时预览" src="'.esc_url(add_query_arg('jl_preview','1',home_url('/'))).'" data-jl-preview-frame></iframe></div></aside></div></div>';
}

add_action('admin_post_jl_adjust_account', static function (): void {
    if (!current_user_can('manage_options')) wp_die('没有权限。');
    check_admin_referer('jl_adjust_account');
    $user_id = max(1, (int) ($_POST['user_id'] ?? 0));
    $asset = sanitize_key((string) ($_POST['asset'] ?? 'balance'));
    $amount = (float) ($_POST['amount'] ?? 0);
    $note = jl_clean_text($_POST['note'] ?? '管理员调整');
    $request_key = preg_replace('/[^a-f0-9]/', '', strtolower((string) ($_POST['request_key'] ?? '')));
    if (strlen($request_key) < 16) $request_key = jl_random_token(16);
    $result = jl_credit_account($user_id, $asset, max(0, $amount), 'admin', get_current_user_id(), 'admin:' . $request_key, $note);
    $args = ['page'=>'jiuliu-business','tab'=>'accounts'];
    $args[is_wp_error($result) ? 'error' : 'updated'] = is_wp_error($result) ? $result->get_error_message() : '1';
    wp_safe_redirect(add_query_arg($args, admin_url('admin.php'))); exit;
});

add_action('admin_post_jl_process_refund', static function (): void {
    if (!current_user_can('manage_options')) wp_die('没有权限。');
    $refund_id = (int) ($_POST['refund_id'] ?? 0);
    check_admin_referer('jl_refund_' . $refund_id);
    $result = jl_process_refund($refund_id, sanitize_key((string) ($_POST['decision'] ?? '')), sanitize_textarea_field((string) ($_POST['admin_note'] ?? '')));
    $args = ['page'=>'jiuliu-business','tab'=>'refunds'];
    $args[is_wp_error($result) ? 'error' : 'updated'] = is_wp_error($result) ? $result->get_error_message() : '1';
    wp_safe_redirect(add_query_arg($args, admin_url('admin.php'))); exit;
});


function jl_admin_business_redirect(string $tab, true|array|WP_Error $result): never
{
    $args = ['page'=>'jiuliu-business','tab'=>$tab];
    $args[is_wp_error($result) ? 'error' : 'updated'] = is_wp_error($result) ? $result->get_error_message() : '1';
    wp_safe_redirect(add_query_arg($args, admin_url('admin.php')));
    exit;
}

add_action('admin_post_jl_create_coupon', static function (): void {
    if (!current_user_can('manage_options')) wp_die('没有权限。');
    check_admin_referer('jl_create_coupon');
    jl_admin_business_redirect('coupons', jl_create_coupon(wp_unslash($_POST)));
});

add_action('admin_post_jl_ship_order', static function (): void {
    if (!current_user_can('manage_options')) wp_die('没有权限。');
    $order_id = (int) ($_POST['order_id'] ?? 0);
    check_admin_referer('jl_ship_order_' . $order_id);
    jl_admin_business_redirect('orders', jl_update_shipping($order_id, (string) wp_unslash($_POST['company'] ?? ''), (string) wp_unslash($_POST['tracking_no'] ?? '')));
});

add_action('admin_post_jl_process_after_sale', static function (): void {
    if (!current_user_can('manage_options')) wp_die('没有权限。');
    $after_sale_id = (int) ($_POST['after_sale_id'] ?? 0);
    check_admin_referer('jl_after_sale_' . $after_sale_id);
    $decision = sanitize_key((string) ($_POST['decision'] ?? ''));
    $result = $decision === 'replace'
        ? jl_create_replacement_order($after_sale_id, (string) wp_unslash($_POST['company'] ?? ''), (string) wp_unslash($_POST['tracking_no'] ?? ''))
        : jl_process_after_sale($after_sale_id, $decision, sanitize_textarea_field((string) wp_unslash($_POST['admin_note'] ?? '')));
    jl_admin_business_redirect('after-sales', $result);
});


function jl_render_business_page(): void
{
    if (!current_user_can('manage_options')) return;
    global $wpdb;
    $tab = sanitize_key((string) ($_GET['tab'] ?? 'orders'));
    $tabs = [
        'orders'=>'订单与发货',
        'refunds'=>'整单退款',
        'after-sales'=>'售后服务',
        'coupons'=>'优惠券',
        'accounts'=>'账户入账',
    ];
    if (!isset($tabs[$tab])) $tab = 'orders';
    if (!empty($_GET['error'])) echo '<div class="notice notice-error"><p>' . esc_html((string) $_GET['error']) . '</p></div>';
    if (!empty($_GET['updated'])) echo '<div class="notice notice-success"><p>操作完成。</p></div>';

    echo '<div class="wrap"><h1>九流业务中心</h1><nav class="nav-tab-wrapper">';
    foreach ($tabs as $key=>$label) {
        echo '<a class="nav-tab ' . ($tab===$key?'nav-tab-active':'') . '" href="' . esc_url(admin_url('admin.php?page=jiuliu-business&tab='.$key)) . '">' . esc_html($label) . '</a>';
    }
    echo '</nav>';

    if ($tab === 'accounts') {
        echo '<h2>人工入账</h2><p>所有入账都写入带幂等键的资产流水。人工扣款不在这里执行，以免绕过订单和退款状态机。</p><form method="post" action="' . esc_url(admin_url('admin-post.php')) . '"><input type="hidden" name="action" value="jl_adjust_account"><input type="hidden" name="request_key" value="' . esc_attr(jl_random_token(16)) . '">';
        wp_nonce_field('jl_adjust_account');
        echo '<table class="form-table"><tr><th>用户 ID</th><td><input type="number" min="1" name="user_id" required></td></tr><tr><th>资产</th><td><select name="asset"><option value="balance">余额（元）</option><option value="points">积分</option><option value="experience">经验</option></select></td></tr><tr><th>入账数量</th><td><input type="number" min="0" step="0.01" name="amount" required></td></tr><tr><th>说明</th><td><input class="regular-text" name="note" value="管理员入账"></td></tr></table><button class="button button-primary">确认入账</button></form>';
    } elseif ($tab === 'coupons') {
        echo '<h2>创建优惠券</h2><form method="post" action="' . esc_url(admin_url('admin-post.php')) . '"><input type="hidden" name="action" value="jl_create_coupon">';
        wp_nonce_field('jl_create_coupon');
        echo '<table class="form-table"><tr><th>优惠码</th><td><input name="code" required pattern="[A-Za-z0-9_-]{3,80}"></td></tr><tr><th>类型</th><td><select name="type"><option value="fixed">固定金额</option><option value="percent">百分比</option></select></td></tr><tr><th>优惠值</th><td><input type="number" step="0.01" min="0" name="value" required></td></tr><tr><th>最低订单金额</th><td><input type="number" step="0.01" min="0" name="minimum" value="0"></td></tr><tr><th>总使用次数</th><td><input type="number" min="0" name="usage_limit" value="0"><p class="description">0 表示不限。</p></td></tr><tr><th>每用户次数</th><td><input type="number" min="0" name="per_user_limit" value="1"></td></tr><tr><th>生效时间</th><td><input type="datetime-local" name="starts_at"></td></tr><tr><th>过期时间</th><td><input type="datetime-local" name="expires_at"></td></tr><tr><th>状态</th><td><label><input type="checkbox" name="enabled" value="1" checked> 启用</label></td></tr></table><button class="button button-primary">创建优惠券</button></form>';
        $rows = $wpdb->get_results('SELECT c.*,COUNT(u.id) used FROM ' . jl_db_table('coupons') . ' c LEFT JOIN ' . jl_db_table('coupon_usages') . ' u ON u.coupon_id=c.id GROUP BY c.id ORDER BY c.id DESC LIMIT 100', ARRAY_A);
        echo '<h2>优惠券列表</h2><table class="widefat striped"><thead><tr><th>优惠码</th><th>规则</th><th>门槛</th><th>已用/限额</th><th>每人</th><th>有效期</th><th>状态</th></tr></thead><tbody>';
        foreach ((array)$rows as $row) {
            $rule=$row['type']==='percent' ? rtrim(rtrim((string)$row['value'],'0'),'.').'%' : '¥'.$row['value'];
            echo '<tr><td><code>'.esc_html($row['code']).'</code></td><td>'.esc_html($rule).'</td><td>¥'.esc_html($row['minimum']).'</td><td>'.(int)$row['used'].' / '.((int)$row['usage_limit']?:'不限').'</td><td>'.((int)$row['per_user_limit']?:'不限').'</td><td>'.esc_html((string)$row['starts_at']).'<br>'.esc_html((string)$row['expires_at']).'</td><td>'.(!empty($row['enabled'])?'启用':'停用').'</td></tr>';
        }
        echo '</tbody></table>';
    } elseif ($tab === 'after-sales') {
        $rows=$wpdb->get_results('SELECT * FROM '.jl_db_table('after_sales').' ORDER BY id DESC LIMIT 100',ARRAY_A);
        echo '<h2>售后申请</h2><p>支持按订单明细和数量处理部分退款、退货物流、换货补发、维修与售后协商。</p><table class="widefat striped"><thead><tr><th>ID</th><th>订单/用户</th><th>类型与金额</th><th>状态</th><th>申请明细</th><th>原因/说明</th><th>操作</th></tr></thead><tbody>';
        foreach((array)$rows as $row){
            $sale=jl_get_after_sale((int)$row['id'])?:$row;$allocations=jl_get_after_sale_allocations((int)$row['id']);$messages=jl_get_after_sale_messages((int)$row['id'],get_current_user_id());
            echo '<tr><td>#'.(int)$row['id'].'</td><td>订单 #'.(int)$row['order_id'].'<br>用户 #'.(int)$row['user_id'].'</td><td>'.esc_html((string)$row['type']).'<br>申请 '.esc_html(jl_format_money((string)($row['requested_amount']??0))).'<br>批准 '.esc_html(jl_format_money((string)($row['approved_amount']??0))).'</td><td>'.esc_html((string)$row['status']).'<br>'.esc_html((string)($row['resolution']??'')).'</td><td><ul>';
            foreach($allocations as $allocation)echo '<li>明细 #'.(int)$allocation['order_item_id'].' × '.(int)$allocation['quantity'].' · '.esc_html(jl_format_money($allocation['amount'])).'</li>';
            echo '</ul></td><td>'.esc_html((string)$row['reason']);if($row['admin_note'])echo '<hr>'.esc_html((string)$row['admin_note']);if($messages)echo '<details><summary>协商记录（'.count($messages).'）</summary><ul>'.implode('',array_map(static fn(array $m):string=>'<li>#'.(int)$m['user_id'].'：'.esc_html((string)$m['message']).'</li>',$messages)).'</ul></details>';echo '</td><td>';
            $status=(string)$row['status'];
            if(!in_array($status,['completed','rejected','cancelled'],true)){
                echo '<form method="post" action="'.esc_url(admin_url('admin-post.php')).'"><input type="hidden" name="action" value="jl_process_after_sale"><input type="hidden" name="after_sale_id" value="'.(int)$row['id'].'">';wp_nonce_field('jl_after_sale_'.(int)$row['id']);
                echo '<textarea name="admin_note" placeholder="处理说明">'.esc_textarea((string)$row['admin_note']).'</textarea><p><input name="company" placeholder="补发快递"><input name="tracking_no" placeholder="补发单号"></p><p>';
                if($status==='requested')echo '<button class="button button-primary" name="decision" value="approve">批准受理</button> <button class="button" name="decision" value="reject">驳回</button>';
                elseif($status==='approved')echo '<button class="button" name="decision" value="await_return">要求寄回</button> <button class="button button-primary" name="decision" value="refund">执行退款</button> <button class="button" name="decision" value="replace">创建补发</button> <button class="button" name="decision" value="complete">直接完成</button>';
                elseif($status==='return_shipped')echo '<button class="button button-primary" name="decision" value="receive_return">确认收货</button>';
                elseif($status==='returned')echo '<button class="button button-primary" name="decision" value="refund">执行退款</button> <button class="button" name="decision" value="replace">创建补发</button> <button class="button" name="decision" value="complete">维修完成</button>';
                elseif(in_array($status,['replacement_processing','replacement_shipped'],true))echo '<button class="button button-primary" name="decision" value="complete">确认完成</button>';
                echo '</p></form>';
            }
            echo '</td></tr>';
        }
        echo '</tbody></table>';
    } elseif ($tab === 'refunds') {
        $rows = $wpdb->get_results('SELECT * FROM ' . jl_db_table('refunds') . ' ORDER BY id DESC LIMIT 100', ARRAY_A);
        echo '<h2>整单退款</h2><table class="widefat striped"><thead><tr><th>ID</th><th>订单</th><th>用户</th><th>金额</th><th>状态</th><th>原因</th><th>处理</th></tr></thead><tbody>';
        foreach ((array) $rows as $row) {
            echo '<tr><td>' . (int) $row['id'] . '</td><td>' . (int) $row['order_id'] . '</td><td>' . (int) $row['user_id'] . '</td><td>¥' . esc_html($row['amount']) . '</td><td>' . esc_html($row['status']) . '</td><td>' . esc_html($row['reason']) . '</td><td>';
            if ($row['status']==='requested') {
                echo '<form method="post" action="' . esc_url(admin_url('admin-post.php')) . '"><input type="hidden" name="action" value="jl_process_refund"><input type="hidden" name="refund_id" value="' . (int) $row['id'] . '">'; wp_nonce_field('jl_refund_' . (int) $row['id']);
                echo '<textarea name="admin_note" placeholder="处理说明"></textarea><button class="button button-primary" name="decision" value="approve">批准</button> <button class="button" name="decision" value="reject">驳回</button></form>';
            }
            echo '</td></tr>';
        }
        echo '</tbody></table>';
    } else {
        $rows = $wpdb->get_results('SELECT * FROM ' . jl_db_table('orders') . ' ORDER BY id DESC LIMIT 100', ARRAY_A);
        echo '<h2>订单与物流</h2><table class="widefat striped"><thead><tr><th>订单号</th><th>用户</th><th>内容</th><th>金额</th><th>支付</th><th>状态</th><th>物流</th><th>创建时间</th></tr></thead><tbody>';
        foreach ((array) $rows as $row) {
            $extra=jl_json_decode((string)($row['extra']??''));
            echo '<tr><td>'.esc_html($row['order_no']).'</td><td>'.(int)$row['user_id'].'</td><td>'.esc_html($row['subject']).'</td><td>¥'.esc_html($row['total']).'</td><td>'.esc_html($row['pay_method']).'</td><td>'.esc_html($row['status']).'</td><td>';
            if(!empty($extra['shipping_status']))echo esc_html((string)($extra['shipping_company']??'')).' '.esc_html((string)($extra['tracking_no']??'')).'<br>';
            if(in_array($row['status'],['paid','completed'],true)){
                echo '<details><summary>填写/更新物流</summary><form method="post" action="'.esc_url(admin_url('admin-post.php')).'"><input type="hidden" name="action" value="jl_ship_order"><input type="hidden" name="order_id" value="'.(int)$row['id'].'">';
                wp_nonce_field('jl_ship_order_'.(int)$row['id']);
                echo '<input name="company" placeholder="快递公司" value="'.esc_attr((string)($extra['shipping_company']??'')).'"><input name="tracking_no" placeholder="运单号" value="'.esc_attr((string)($extra['tracking_no']??'')).'"><button class="button">保存发货</button></form></details>';
            }
            echo '</td><td>'.esc_html($row['created_at']).'</td></tr>';
        }
        echo '</tbody></table>';
    }
    echo '</div>';
}
