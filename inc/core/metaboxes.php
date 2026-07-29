<?php
/**
 * Post/product access, resource, inventory and forum administration.
 */

defined('ABSPATH') || exit;

add_action('add_meta_boxes', static function (): void {
    foreach (['post', 'page', 'forum_post', 'shop_product'] as $post_type) {
        add_meta_box('jl_access', '九流：权限与价格', 'jl_render_access_metabox', $post_type, 'normal', 'high');
        add_meta_box('jl_downloads', '九流：多附件下载', 'jl_render_downloads_metabox', $post_type, 'normal', 'default');
    }
    add_meta_box('jl_product', '九流：商品与库存', 'jl_render_product_metabox', 'shop_product', 'side', 'high');
    add_meta_box('jl_forum_admin', '九流：论坛管理', 'jl_render_forum_metabox', 'forum_post', 'side', 'high');
});

function jl_render_access_metabox(WP_Post $post): void
{
    wp_nonce_field('jl_save_post_meta', 'jl_post_meta_nonce');
    $config = jl_get_access_config($post->ID);
    $free = $config['membership_free'];
    ?>
    <p><label>访问方式<br><select name="jl_access_mode">
        <?php foreach (['free' => '免费', 'paid' => '付费购买', 'membership' => '会员专属', 'paid_or_membership' => '购买或会员', 'points' => '积分购买'] as $value => $label) : ?>
            <option value="<?php echo esc_attr($value); ?>" <?php selected($config['mode'], $value); ?>><?php echo esc_html($label); ?></option>
        <?php endforeach; ?>
    </select></label></p>
    <div style="display:grid;grid-template-columns:repeat(4,minmax(0,1fr));gap:12px">
        <label>普通价格（元）<input type="number" min="0" step="0.01" name="jl_price" value="<?php echo esc_attr($config['price']); ?>"></label>
        <label>年费会员价格<input type="number" min="0" step="0.01" name="jl_annual_price" value="<?php echo esc_attr((string) $config['annual_price']); ?>"></label>
        <label>永久会员价格<input type="number" min="0" step="0.01" name="jl_permanent_price" value="<?php echo esc_attr((string) $config['permanent_price']); ?>"></label>
        <label>积分价格<input type="number" min="0" step="1" name="jl_points_price" value="<?php echo esc_attr((string) $config['points_price']); ?>"></label>
    </div>
    <p><label><input type="checkbox" name="jl_membership_free[]" value="annual" <?php checked(in_array('annual', $free, true)); ?>> 年费会员免费</label>　<label><input type="checkbox" name="jl_membership_free[]" value="permanent" <?php checked(in_array('permanent', $free, true)); ?>> 永久会员免费</label></p>
    <p><label>未解锁预览文字<br><textarea class="widefat" rows="4" name="jl_preview"><?php echo esc_textarea($config['preview']); ?></textarea></label></p>
    <p class="description">整篇保护由“访问方式”控制；<code>[jl_paid]</code> 可用于只输出已解锁区域，但文章本身仍需选择一种受保护的访问方式。</p>
    <?php
}

function jl_render_downloads_metabox(WP_Post $post): void
{
    $downloads = jl_get_downloads($post->ID);
    for ($i = 0; $i < 8; $i++) {
        $item = $downloads[$i] ?? ['name'=>'','url'=>'','attachment_id'=>0,'filename'=>'','extract_code'=>'','archive_password'=>'','max_uses'=>1,'delivery'=>'proxy'];
        ?>
        <fieldset style="border:1px solid #dcdcde;padding:12px;margin:0 0 10px">
            <legend>附件 <?php echo esc_html((string) ($i + 1)); ?></legend>
            <div style="display:grid;grid-template-columns:1fr 2fr 110px 1fr 1fr 110px;gap:8px">
                <label>名称<input class="widefat" name="jl_downloads[<?php echo esc_attr((string) $i); ?>][name]" value="<?php echo esc_attr($item['name']); ?>"></label>
                <label>HTTP/HTTPS 地址<input class="widefat" type="url" name="jl_downloads[<?php echo esc_attr((string) $i); ?>][url]" value="<?php echo esc_attr($item['url']); ?>"></label>
                <label>媒体ID<input class="widefat" type="number" min="0" name="jl_downloads[<?php echo esc_attr((string) $i); ?>][attachment_id]" value="<?php echo esc_attr((string)($item['attachment_id'] ?? 0)); ?>"></label>
                <label>下载文件名<input class="widefat" name="jl_downloads[<?php echo esc_attr((string) $i); ?>][filename]" value="<?php echo esc_attr((string)($item['filename'] ?? '')); ?>"></label>
                <label>交付方式<select class="widefat" name="jl_downloads[<?php echo esc_attr((string) $i); ?>][delivery]"><option value="proxy" <?php selected(($item['delivery'] ?? 'proxy'),'proxy'); ?>>安全代理</option><option value="redirect" <?php selected(($item['delivery'] ?? 'proxy'),'redirect'); ?>>直接跳转</option></select></label>
                <label>令牌次数<input class="widefat" type="number" min="1" max="20" name="jl_downloads[<?php echo esc_attr((string) $i); ?>][max_uses]" value="<?php echo esc_attr((string) $item['max_uses']); ?>"></label>
            </div>
            <div style="display:grid;grid-template-columns:1fr 1fr;gap:8px;margin-top:8px">
                <label>提取码<input class="widefat" name="jl_downloads[<?php echo esc_attr((string) $i); ?>][extract_code]" value="<?php echo esc_attr($item['extract_code']); ?>"></label>
                <label>解压密码<input class="widefat" name="jl_downloads[<?php echo esc_attr((string) $i); ?>][archive_password]" value="<?php echo esc_attr($item['archive_password']); ?>"></label>
            </div>
        </fieldset>
        <?php
    }
}

function jl_render_product_metabox(WP_Post $post): void
{
    $stock = jl_get_first_post_meta($post->ID, ['_jl_stock', 'stock', 'shop_stock'], -1);
    $shipping = jl_get_first_post_meta($post->ID, ['_jl_shipping_fee', 'shipping_fee'], 0);
    ?><p><label>库存（-1 表示不限）<input class="widefat" type="number" min="-1" name="jl_stock" value="<?php echo esc_attr((string) $stock); ?>"></label></p>
    <p><label>单件运费（元）<input class="widefat" type="number" min="0" step="0.01" name="jl_shipping_fee" value="<?php echo esc_attr((string) $shipping); ?>"></label></p>
    <p class="description">库存会同步到独立库存表，并通过事务完成保留、成交、超时释放和退款恢复。</p><?php
}

function jl_render_forum_metabox(WP_Post $post): void
{
    ?><p><label><input type="checkbox" name="jl_sticky" value="1" <?php checked((bool) get_post_meta($post->ID, '_jl_sticky', true)); ?>> 置顶</label></p>
    <p><label><input type="checkbox" name="jl_featured" value="1" <?php checked((bool) get_post_meta($post->ID, '_jl_featured', true)); ?>> 精华</label></p><?php
}

add_action('save_post', static function (int $post_id, WP_Post $post): void {
    if (!isset($_POST['jl_post_meta_nonce']) || !wp_verify_nonce((string) $_POST['jl_post_meta_nonce'], 'jl_save_post_meta')) {
        return;
    }
    if (defined('DOING_AUTOSAVE') && DOING_AUTOSAVE) {
        return;
    }
    if (!current_user_can('edit_post', $post_id)) {
        return;
    }
    if (!in_array($post->post_type, ['post', 'page', 'forum_post', 'shop_product'], true)) {
        return;
    }

    $mode = jl_clean_text($_POST['jl_access_mode'] ?? 'free', 30);
    if (!in_array($mode, ['free', 'paid', 'membership', 'paid_or_membership', 'points'], true)) {
        $mode = 'free';
    }
    update_post_meta($post_id, '_jl_access_mode', $mode);
    update_post_meta($post_id, '_jl_price', jl_money(max(0, (float) ($_POST['jl_price'] ?? 0))));
    update_post_meta($post_id, '_jl_annual_price', jl_money(max(0, (float) ($_POST['jl_annual_price'] ?? 0))));
    update_post_meta($post_id, '_jl_permanent_price', jl_money(max(0, (float) ($_POST['jl_permanent_price'] ?? 0))));
    update_post_meta($post_id, '_jl_points_price', max(0, (int) ($_POST['jl_points_price'] ?? 0)));
    update_post_meta($post_id, '_jl_membership_free', array_values(array_intersect((array) ($_POST['jl_membership_free'] ?? []), ['annual', 'permanent'])));
    update_post_meta($post_id, '_jl_preview', wp_kses_post((string) ($_POST['jl_preview'] ?? '')));

    $downloads = [];
    foreach ((array) ($_POST['jl_downloads'] ?? []) as $item) {
        if (!is_array($item)) {
            continue;
        }
        $url = esc_url_raw((string) ($item['url'] ?? ''));
        $attachment_id = max(0, (int) ($item['attachment_id'] ?? 0));
        if ($attachment_id <= 0 && !jl_is_http_url($url)) continue;
        if ($attachment_id > 0 && get_post_type($attachment_id) !== 'attachment') continue;
        $downloads[] = [
            'name' => jl_clean_text($item['name'] ?? '下载资源', 120),
            'url' => $url,
            'attachment_id' => $attachment_id,
            'filename' => sanitize_file_name((string) ($item['filename'] ?? '')),
            'delivery' => in_array((string)($item['delivery'] ?? 'proxy'), ['proxy','redirect'], true) ? (string)$item['delivery'] : 'proxy',
            'extract_code' => jl_clean_text($item['extract_code'] ?? '', 80),
            'archive_password' => jl_clean_text($item['archive_password'] ?? '', 120),
            'max_uses' => max(1, min(20, (int) ($item['max_uses'] ?? 1))),
        ];
    }
    update_post_meta($post_id, '_jl_downloads', $downloads);

    if ($post->post_type === 'shop_product') {
        $stock = max(-1, (int) ($_POST['jl_stock'] ?? -1));
        update_post_meta($post_id, '_jl_stock', $stock);
        update_post_meta($post_id, '_jl_shipping_fee', jl_money(max(0, (float) ($_POST['jl_shipping_fee'] ?? 0))));
        global $wpdb;
        $table = jl_db_table('inventory');
        jl_initialize_inventory($post_id);
        $wpdb->query($wpdb->prepare(
            "UPDATE {$table} SET stock=%d,version=version+1,updated_at=%s WHERE product_id=%d",
            $stock,
            jl_now_mysql(),
            $post_id
        ));
    }

    if ($post->post_type === 'forum_post' && jl_user_can_manage_forum()) {
        !empty($_POST['jl_sticky']) ? update_post_meta($post_id, '_jl_sticky', 1) : delete_post_meta($post_id, '_jl_sticky');
        !empty($_POST['jl_featured']) ? update_post_meta($post_id, '_jl_featured', 1) : delete_post_meta($post_id, '_jl_featured');
    }
}, 10, 2);
