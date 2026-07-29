<?php
/** Settings, diagnostics, orders, and refund administration. */

defined('ABSPATH') || exit;

add_action('admin_menu', static function (): void {
    add_theme_page('九流主题设置', '九流主题设置', 'manage_options', 'jiuliu-theme-settings', 'jl_render_theme_settings_page');
    add_menu_page('九流业务中心', '九流业务', 'manage_options', 'jiuliu-business', 'jl_render_business_page', 'dashicons-money-alt', 58);
});

add_action('admin_enqueue_scripts', static function(string $hook): void {
    if (!in_array($hook, ['appearance_page_jiuliu-theme-settings','toplevel_page_jiuliu-business','jiuliu_page_jiuliu-finance','jiuliu_page_jiuliu-payments','jiuliu_page_jiuliu-social-login'], true)) return;
    wp_enqueue_style('jl-admin-settings', JL_THEME_URL . '/assets/css/admin.css', [], JL_THEME_VERSION);
    wp_enqueue_script('jl-admin-settings', JL_THEME_URL . '/assets/js/admin-settings.js', [], JL_THEME_VERSION, true);
    wp_localize_script('jl-admin-settings', 'JLAdminSettings', [
        'moduleTypes'=>jl_home_module_types(),
        'previewUrl'=>add_query_arg('jl_preview','1',home_url('/')),
        'confirmRemove'=>'确认删除这个首页模块吗？',
    ]);
});

add_action('admin_post_jl_theme_save', static function (): void {
    if (!current_user_can('manage_options')) wp_die('没有权限。');
    check_admin_referer('jl_theme_save');
    jl_update_theme_settings(is_array($_POST['settings'] ?? null) ? wp_unslash($_POST['settings']) : []);
    jl_update_home_modules(is_array($_POST['modules'] ?? null) ? wp_unslash($_POST['modules']) : []);
    wp_safe_redirect(add_query_arg(['page'=>'jiuliu-theme-settings','updated'=>'1'], admin_url('themes.php'))); exit;
});

add_action('admin_post_jl_theme_export', static function (): void {
    if (!current_user_can('manage_options')) wp_die('没有权限。');
    check_admin_referer('jl_theme_export');
    $payload = [
        'format'=>'jiuliu-open-theme-settings','version'=>JL_THEME_VERSION,'exported_at'=>gmdate('c'),
        'settings'=>jl_redact_secret_settings(jl_get_settings()),'home_modules'=>jl_get_home_modules(),
    ];
    if (!empty($_POST['include_legacy'])) $payload['legacy_zibll_options'] = jl_get_legacy_options();
    nocache_headers();
    header('Content-Type: application/json; charset=utf-8');
    header('Content-Disposition: attachment; filename="jiuliu-theme-settings-' . gmdate('Ymd-His') . '.json"');
    echo wp_json_encode($payload, JSON_PRETTY_PRINT|JSON_UNESCAPED_UNICODE|JSON_UNESCAPED_SLASHES); exit;
});

add_action('admin_post_jl_theme_import', static function (): void {
    if (!current_user_can('manage_options')) wp_die('没有权限。');
    check_admin_referer('jl_theme_import');
    $raw = trim((string) wp_unslash($_POST['import_json'] ?? ''));
    if (!empty($_FILES['import_file']['tmp_name']) && is_uploaded_file($_FILES['import_file']['tmp_name'])) {
        if ((int) $_FILES['import_file']['size'] > 2*1024*1024) wp_die('导入文件超过 2MB。');
        $raw = (string) file_get_contents($_FILES['import_file']['tmp_name']);
    }
    $payload = json_decode($raw, true);
    if (!is_array($payload) || ($payload['format'] ?? '') !== 'jiuliu-open-theme-settings') wp_die('不是有效的九流主题设置文件。');
    if (isset($payload['settings']) && is_array($payload['settings'])) jl_update_theme_settings($payload['settings']);
    if (isset($payload['home_modules']) && is_array($payload['home_modules'])) jl_update_home_modules($payload['home_modules']);
    if (!empty($_POST['import_legacy']) && isset($payload['legacy_zibll_options']) && is_array($payload['legacy_zibll_options'])) {
        update_option('zibll_options', $payload['legacy_zibll_options'], false); jl_get_legacy_options(true);
    }
    wp_safe_redirect(add_query_arg(['page'=>'jiuliu-theme-settings','imported'=>'1'], admin_url('themes.php'))); exit;
});

add_action('admin_post_jl_theme_rollback', static function (): void {
    if (!current_user_can('manage_options')) wp_die('没有权限。');
    check_admin_referer('jl_theme_rollback');
    $settings = get_option('jl_theme_settings_backup', []);
    $modules = get_option('jl_home_modules_backup', []);
    if (is_array($settings['settings'] ?? null)) { update_option('jl_theme_settings', $settings['settings'], false); jl_get_settings(true); }
    if (is_array($modules['modules'] ?? null)) { update_option('jl_home_modules', $modules['modules'], false); jl_get_home_modules(true); }
    wp_safe_redirect(add_query_arg(['page'=>'jiuliu-theme-settings','rolled_back'=>'1'], admin_url('themes.php'))); exit;
});

function jl_render_setting_field(string $key, array $field, mixed $value): void
{
    $name = 'settings[' . $key . ']';
    $type = (string) ($field['type'] ?? 'text');
    $attrs = ' data-jl-setting="' . esc_attr($key) . '"';
    if (!empty($field['preview'])) $attrs .= ' data-jl-preview="1"';
    $depends = jl_setting_dependencies_json($field);
    echo '<tr class="jl-setting-row"' . ($depends ? ' data-depends="' . esc_attr($depends) . '"' : '') . '><th><label for="jl-' . esc_attr($key) . '">' . esc_html($field['label'] ?? $key) . '</label></th><td>';
    if ($type === 'checkbox') {
        echo '<label class="jl-switch"><input id="jl-' . esc_attr($key) . '" type="checkbox" name="' . esc_attr($name) . '" value="1"' . checked(jl_value_enabled($value), true, false) . $attrs . '><span></span></label>';
    } elseif ($type === 'select') {
        echo '<select id="jl-' . esc_attr($key) . '" name="' . esc_attr($name) . '"' . $attrs . '>';
        foreach ((array)($field['options']??[]) as $option=>$label) echo '<option value="' . esc_attr((string)$option) . '"' . selected((string)$value,(string)$option,false) . '>' . esc_html($label) . '</option>';
        echo '</select>';
    } elseif (in_array($type, ['textarea', 'code', 'secret_textarea'], true)) {
        $is_secret = $type === 'secret_textarea';
        echo '<textarea id="jl-' . esc_attr($key) . '" class="large-text ' . ($type==='code'?'code':'') . '" rows="' . ($type==='code'?8:($is_secret?6:4)) . '" name="' . esc_attr($name) . '"' . $attrs . ' placeholder="' . ($is_secret && $value !== '' ? '已保存，留空保持不变' : '') . '">' . ($is_secret ? '' : esc_textarea((string)$value)) . '</textarea>';
    } else {
        $htmlType = in_array($type,['number','color','url','password'],true) ? $type : 'text';
        $shown = $htmlType === 'password' ? '' : (string) $value;
        echo '<input id="jl-' . esc_attr($key) . '" class="' . ($htmlType==='color'?'jl-color':'regular-text') . '" type="' . esc_attr($htmlType) . '" name="' . esc_attr($name) . '" value="' . esc_attr($shown) . '"' . ($htmlType === 'password' && $value !== '' ? ' placeholder="已保存，留空保持不变" autocomplete="new-password"' : '');
        foreach (['min','max','step'] as $attribute) if (isset($field[$attribute])) echo ' ' . $attribute . '="' . esc_attr((string)$field[$attribute]) . '"';
        echo $attrs . '>';
    }
    if (!empty($field['unit'])) echo ' <span class="description">' . esc_html($field['unit']) . '</span>';
    if (!empty($field['description'])) echo '<p class="description">' . esc_html($field['description']) . '</p>';
    echo '</td></tr>';
}

function jl_render_home_module_editor(array $module, int $index): void
{
    $types=jl_home_module_types(); $categories=get_categories(['hide_empty'=>false]);
    echo '<article class="jl-module-editor" data-module-index="' . $index . '"><header><span class="dashicons dashicons-move"></span><strong>' . esc_html($types[$module['type']]??$module['type']) . '</strong><button type="button" class="button-link-delete" data-remove-module>删除</button></header><div class="jl-module-fields">';
    echo '<input type="hidden" name="modules['.$index.'][id]" value="'.esc_attr($module['id']).'">';
    echo '<label>类型<select name="modules['.$index.'][type]" data-module-type>'; foreach($types as $value=>$label) echo '<option value="'.esc_attr($value).'"'.selected($module['type'],$value,false).'>'.esc_html($label).'</option>'; echo '</select></label>';
    echo '<label>启用<input type="checkbox" name="modules['.$index.'][enabled]" value="1"'.checked(!empty($module['enabled']),true,false).'></label>';
    echo '<label>标题<input name="modules['.$index.'][title]" value="'.esc_attr($module['title']).'"></label>';
    echo '<label>数量<input type="number" min="1" max="24" name="modules['.$index.'][count]" value="'.(int)$module['count'].'"></label>';
    echo '<label>布局<select name="modules['.$index.'][layout]">'; foreach(['cover'=>'封面','grid'=>'网格','list'=>'列表','compact'=>'紧凑','minimal'=>'极简','cards'=>'卡片'] as $value=>$label) echo '<option value="'.$value.'"'.selected($module['layout'],$value,false).'>'.$label.'</option>'; echo '</select></label>';
    echo '<label>列数<select name="modules['.$index.'][columns]">'; for($i=1;$i<=4;$i++) echo '<option value="'.$i.'"'.selected((int)$module['columns'],$i,false).'>'.$i.'</option>'; echo '</select></label>';
    echo '<label>分类<select name="modules['.$index.'][category]"><option value="0">全部</option>'; foreach($categories as $category) echo '<option value="'.(int)$category->term_id.'"'.selected((int)$module['category'],(int)$category->term_id,false).'>'.esc_html($category->name).'</option>'; echo '</select></label>';
    echo '<label>可见范围<select name="modules['.$index.'][visibility]">'; foreach(['all'=>'全部','guest'=>'仅访客','logged'=>'仅登录','desktop'=>'仅桌面','mobile'=>'仅手机'] as $value=>$label) echo '<option value="'.$value.'"'.selected($module['visibility'],$value,false).'>'.$label.'</option>'; echo '</select></label>';
    echo '<label>更多链接<input type="checkbox" name="modules['.$index.'][show_more]" value="1"'.checked(!empty($module['show_more']),true,false).'></label>';
    echo '<label>背景色<input type="color" name="modules['.$index.'][background]" value="'.esc_attr((string)($module['background']??'#ffffff')).'"></label>';
    echo '<label class="jl-module-html">内容 / HTML<textarea name="modules['.$index.'][html]" rows="4">'.esc_textarea($module['html']).'</textarea></label>';
    echo '</div></article>';
}

function jl_render_theme_settings_page(): void
{
    if (!current_user_can('manage_options')) return;
    $settings=array_merge(jl_settings_defaults(),jl_get_settings()); $modules=jl_get_home_modules(); $legacy=jl_get_legacy_options();
    echo '<div class="wrap jl-settings-wrap"><h1>九流开放主题 '.esc_html(JL_THEME_VERSION).'</h1>';
    foreach (['updated'=>'设置和首页布局已保存。','imported'=>'设置已导入。','rolled_back'=>'已恢复到上一次保存前的快照。'] as $flag=>$message) if(!empty($_GET[$flag])) echo '<div class="notice notice-success"><p>'.esc_html($message).'</p></div>';
    echo '<p class="jl-version-note"><strong>本版本定位：</strong>设置、首页、支付、社交登录、自动发货与财务能力的开发里程碑。接口兼容仍按已验证契约逐项实现，不会用空处理器凑数量。</p>';
    echo '<div class="jl-settings-layout"><div class="jl-settings-main"><form method="post" action="'.esc_url(admin_url('admin-post.php')).'" id="jl-theme-settings-form"><input type="hidden" name="action" value="jl_theme_save">'; wp_nonce_field('jl_theme_save');
    echo '<nav class="jl-settings-tabs">'; foreach(jl_settings_schema() as $id=>$section) echo '<button type="button" data-settings-tab="'.esc_attr($id).'">'.esc_html($section['title']).'</button>'; echo '<button type="button" data-settings-tab="homepage">首页搭建</button><button type="button" data-settings-tab="compat">兼容诊断</button></nav>';
    foreach(jl_settings_schema() as $id=>$section){ echo '<section class="jl-settings-panel" data-settings-panel="'.esc_attr($id).'"><h2>'.esc_html($section['title']).'</h2><table class="form-table">'; foreach($section['fields'] as $key=>$field) jl_render_setting_field($key,$field,$settings[$key]??($field['default']??'')); echo '</table></section>'; }
    echo '<section class="jl-settings-panel" data-settings-panel="homepage"><div class="jl-panel-heading"><div><h2>首页模块化搭建</h2><p>拖动排序、添加模块并控制访客/登录、桌面/手机可见范围。</p></div><button type="button" class="button" data-add-module>添加模块</button></div><div id="jl-home-modules">'; foreach($modules as $index=>$module) jl_render_home_module_editor($module,$index); echo '</div></section>';
    $registry=jl_compatibility_registry(); $implementedHooks=count(array_filter($registry['hooks'],fn($x)=>$x['status']==='implemented')); $implementedAjax=count(array_filter($registry['ajax'],fn($x)=>$x['status']==='implemented'));
    echo '<section class="jl-settings-panel" data-settings-panel="compat"><h2>兼容与数据诊断</h2><div class="jl-stat-grid"><div><strong>'.count($legacy).'</strong><span>旧设置顶级键</span></div><div><strong>'.count(jl_get_legacy_slides()).'</strong><span>旧幻灯片</span></div><div><strong>'.$implementedHooks.'/'.count($registry['hooks']).'</strong><span>已确认事件契约</span></div><div><strong>'.$implementedAjax.'/'.count($registry['ajax']).'</strong><span>已安全转接 AJAX</span></div></div><input class="regular-text" type="search" placeholder="搜索旧设置键" data-legacy-search><table class="widefat striped jl-legacy-table"><thead><tr><th>设置键</th><th>类型</th><th>摘要</th></tr></thead><tbody>';
    foreach($legacy as $key=>$value){ $summary=is_scalar($value)?(string)$value:wp_json_encode($value,JSON_UNESCAPED_UNICODE|JSON_UNESCAPED_SLASHES); echo '<tr data-legacy-key="'.esc_attr(strtolower((string)$key)).'"><td><code>'.esc_html((string)$key).'</code></td><td>'.esc_html(gettype($value)).'</td><td>'.esc_html(mb_substr((string)$summary,0,180)).'</td></tr>'; }
    echo '</tbody></table><h3>兼容契约注册表</h3><table class="widefat striped"><thead><tr><th>接口</th><th>类型</th><th>状态</th><th>说明</th></tr></thead><tbody>';
    foreach(['hooks'=>'Hook','ajax'=>'AJAX'] as $kind=>$label) foreach($registry[$kind] as $name=>$item) echo '<tr><td><code>'.esc_html($name).'</code></td><td>'.$label.'</td><td>'.esc_html($item['status']).'</td><td>'.esc_html($item['reason']??('风险：'.($item['risk']??'已知'))).'</td></tr>';
    echo '</tbody></table></section><div class="jl-save-bar">'.get_submit_button('保存全部设置','primary large','submit',false).'<span>保存前会自动保留一份回滚快照。</span></div></form>';
    echo '<div class="jl-tools"><h2>导入、导出与回滚</h2><div class="jl-tools-grid"><form method="post" action="'.esc_url(admin_url('admin-post.php')).'"><input type="hidden" name="action" value="jl_theme_export">'; wp_nonce_field('jl_theme_export'); echo '<label><input type="checkbox" name="include_legacy" value="1"> 包含原 zibll_options</label><p><button class="button">导出 JSON</button></p></form><form method="post" enctype="multipart/form-data" action="'.esc_url(admin_url('admin-post.php')).'"><input type="hidden" name="action" value="jl_theme_import">'; wp_nonce_field('jl_theme_import'); echo '<input type="file" name="import_file" accept="application/json,.json"><textarea name="import_json" rows="4" placeholder="或粘贴 JSON"></textarea><label><input type="checkbox" name="import_legacy" value="1"> 同时导入旧设置</label><p><button class="button">导入</button></p></form><form method="post" action="'.esc_url(admin_url('admin-post.php')).'"><input type="hidden" name="action" value="jl_theme_rollback">'; wp_nonce_field('jl_theme_rollback'); echo '<p>恢复最近一次保存之前的设置与首页模块。</p><button class="button">回滚一次</button></form></div></div></div>';
    echo '<aside class="jl-preview-pane"><div class="jl-preview-toolbar"><strong>实时预览</strong><button type="button" class="button" data-refresh-preview>刷新</button></div><iframe title="主题实时预览" src="'.esc_url(add_query_arg('jl_preview','1',home_url('/'))).'" data-jl-preview-frame></iframe></aside></div></div>';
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
    jl_admin_business_redirect('after-sales', jl_process_after_sale($after_sale_id, sanitize_key((string) ($_POST['decision'] ?? '')), sanitize_textarea_field((string) wp_unslash($_POST['admin_note'] ?? ''))));
});

add_action('admin_post_jl_run_legacy_migration', static function (): void {
    if (!current_user_can('manage_options')) wp_die('没有权限。');
    check_admin_referer('jl_run_legacy_migration');
    $dry_run = empty($_POST['execute']);
    $limit = max(1, min(2000, (int) ($_POST['limit'] ?? 500)));
    $offset = max(0, (int) ($_POST['offset'] ?? 0));
    $users = jl_migrate_legacy_users($limit, $offset, $dry_run);
    $entitlements = jl_migrate_legacy_entitlements($limit, $offset, $dry_run);
    set_transient('jl_migration_result_' . get_current_user_id(), ['users'=>$users,'entitlements'=>$entitlements,'time'=>time()], 300);
    jl_admin_business_redirect('migration', is_wp_error($entitlements) ? $entitlements : true);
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
        'migration'=>'旧数据迁移',
    ];
    if (!isset($tabs[$tab])) $tab = 'orders';
    if (!empty($_GET['error'])) echo '<div class="notice notice-error"><p>' . esc_html((string) $_GET['error']) . '</p></div>';
    if (!empty($_GET['updated'])) echo '<div class="notice notice-success"><p>操作完成。</p></div>';

    echo '<div class="wrap"><h1>九流业务中心</h1><nav class="nav-tab-wrapper">';
    foreach ($tabs as $key=>$label) {
        echo '<a class="nav-tab ' . ($tab===$key?'nav-tab-active':'') . '" href="' . esc_url(admin_url('admin.php?page=jiuliu-business&tab='.$key)) . '">' . esc_html($label) . '</a>';
    }
    echo '</nav>';

    if ($tab === 'migration') {
        $report = jl_legacy_migration_report();
        $last = get_transient('jl_migration_result_' . get_current_user_id());
        echo '<h2>旧子比数据迁移</h2><p>迁移器只处理字段含义可以确认的数据。默认是预演，不会写数据库；勾选“正式执行”后才写入。</p>';
        echo '<table class="widefat striped"><tbody><tr><th>旧设置顶级键</th><td>'.(int)$report['zibll_options_keys'].'</td></tr><tr><th>旧订单表</th><td>'.($report['legacy_order_table']?'已发现':'未发现').'</td></tr><tr><th>可识别已支付记录</th><td>'.(int)$report['paid_rows_detected'].'</td></tr><tr><th>含已知用户字段的用户</th><td>'.(int)$report['users_with_known_meta'].'</td></tr><tr><th>新系统权益</th><td>'.(int)$report['native_entitlements'].'</td></tr></tbody></table>';
        if ($last) echo '<h3>最近一次结果</h3><pre>'.esc_html(wp_json_encode($last,JSON_PRETTY_PRINT|JSON_UNESCAPED_UNICODE|JSON_UNESCAPED_SLASHES)).'</pre>';
        echo '<form method="post" action="'.esc_url(admin_url('admin-post.php')).'"><input type="hidden" name="action" value="jl_run_legacy_migration">';
        wp_nonce_field('jl_run_legacy_migration');
        echo '<table class="form-table"><tr><th>每批数量</th><td><input type="number" min="1" max="2000" name="limit" value="500"></td></tr><tr><th>偏移量</th><td><input type="number" min="0" name="offset" value="0"></td></tr><tr><th>模式</th><td><label><input type="checkbox" name="execute" value="1"> 正式执行（不勾选即预演）</label></td></tr></table><button class="button button-primary">运行迁移批次</button></form>';
    } elseif ($tab === 'accounts') {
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
        echo '<h2>售后申请</h2><table class="widefat striped"><thead><tr><th>ID</th><th>订单</th><th>用户</th><th>类型</th><th>状态</th><th>原因</th><th>处理说明</th><th>操作</th></tr></thead><tbody>';
        foreach((array)$rows as $row){
            echo '<tr><td>#'.(int)$row['id'].'</td><td>#'.(int)$row['order_id'].'</td><td>'.(int)$row['user_id'].'</td><td>'.esc_html($row['type']).'</td><td>'.esc_html($row['status']).'</td><td>'.esc_html((string)$row['reason']).'</td><td>'.esc_html((string)$row['admin_note']).'</td><td>';
            if(in_array($row['status'],['requested','approved'],true)){
                echo '<form method="post" action="'.esc_url(admin_url('admin-post.php')).'"><input type="hidden" name="action" value="jl_process_after_sale"><input type="hidden" name="after_sale_id" value="'.(int)$row['id'].'">';
                wp_nonce_field('jl_after_sale_'.(int)$row['id']);
                echo '<textarea name="admin_note" placeholder="处理说明">'.esc_textarea((string)$row['admin_note']).'</textarea><p>';
                if($row['status']==='requested')echo '<button class="button button-primary" name="decision" value="approve">批准受理</button> ';
                if($row['status']==='approved')echo '<button class="button button-primary" name="decision" value="complete">处理完成</button> ';
                echo '<button class="button" name="decision" value="reject">驳回</button></p></form>';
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
