<?php
/** Modular homepage builder. */

defined('ABSPATH') || exit;

function jl_default_home_modules(): array
{
    return [
        ['id'=>'hero','type'=>'hero','enabled'=>true,'title'=>'','count'=>5,'layout'=>'cover','columns'=>1,'category'=>0,'visibility'=>'all','show_more'=>false,'html'=>''],
        ['id'=>'latest','type'=>'latest_posts','enabled'=>true,'title'=>'最新文章','count'=>8,'layout'=>'grid','columns'=>2,'category'=>0,'visibility'=>'all','show_more'=>true,'html'=>''],
        ['id'=>'forum','type'=>'forum_latest','enabled'=>true,'title'=>'社区新帖','count'=>6,'layout'=>'compact','columns'=>1,'category'=>0,'visibility'=>'all','show_more'=>true,'html'=>''],
        ['id'=>'products','type'=>'products','enabled'=>true,'title'=>'精选商品','count'=>4,'layout'=>'grid','columns'=>4,'category'=>0,'visibility'=>'all','show_more'=>true,'html'=>''],
    ];
}

function jl_get_home_modules(bool $refresh=false): array
{
    static $modules = null;
    if ($refresh || !is_array($modules)) {
        $stored = get_option('jl_home_modules', []);
        $modules = is_array($stored) && $stored ? $stored : jl_default_home_modules();
    }
    return $modules;
}

function jl_home_module_types(): array
{
    return [
        'hero'=>'幻灯片','notice'=>'公告条','latest_posts'=>'最新文章','category_posts'=>'分类文章','featured_posts'=>'置顶文章',
        'forum_latest'=>'论坛新帖','products'=>'商品模块','user_panel'=>'用户面板','html'=>'自定义 HTML','spacer'=>'留白',
    ];
}

function jl_sanitize_home_modules(array $input): array
{
    $types = jl_home_module_types();
    $clean = [];
    foreach (array_values($input) as $index=>$module) {
        if (!is_array($module)) continue;
        $type = sanitize_key((string) ($module['type'] ?? ''));
        if (!isset($types[$type])) continue;
        $id = sanitize_key((string) ($module['id'] ?? 'module-' . ($index+1)));
        if ($id === '') $id = 'module-' . ($index+1);
        $layout = sanitize_key((string) ($module['layout'] ?? 'grid'));
        if (!in_array($layout, ['cover','grid','list','compact','minimal','cards'], true)) $layout = 'grid';
        $visibility = sanitize_key((string) ($module['visibility'] ?? 'all'));
        if (!in_array($visibility, ['all','guest','logged','desktop','mobile'], true)) $visibility = 'all';
        $clean[] = [
            'id'=>$id,'type'=>$type,'enabled'=>!empty($module['enabled']),
            'title'=>sanitize_text_field((string) ($module['title'] ?? '')),
            'count'=>max(1,min(24,(int) ($module['count'] ?? 6))),
            'layout'=>$layout,'columns'=>max(1,min(4,(int) ($module['columns'] ?? 2))),
            'category'=>max(0,(int) ($module['category'] ?? 0)),
            'visibility'=>$visibility,'show_more'=>!empty($module['show_more']),
            'html'=>current_user_can('unfiltered_html') ? (string) ($module['html'] ?? '') : wp_kses_post((string) ($module['html'] ?? '')),
            'background'=>sanitize_hex_color((string) ($module['background'] ?? '')) ?: '',
        ];
    }
    return $clean ?: jl_default_home_modules();
}

function jl_update_home_modules(array $input): bool
{
    if (!current_user_can('manage_options')) return false;
    update_option('jl_home_modules_backup', ['time'=>time(),'modules'=>jl_get_home_modules()], false);
    $clean = jl_sanitize_home_modules($input);
    $updated = update_option('jl_home_modules', $clean, false);
    jl_get_home_modules(true);
    do_action('jl_home_modules_saved', $clean);
    return $updated;
}

function jl_module_is_visible(array $module): bool
{
    if (empty($module['enabled'])) return false;
    return match($module['visibility'] ?? 'all') {
        'guest' => !is_user_logged_in(),
        'logged' => is_user_logged_in(),
        default => true,
    };
}

function jl_render_home_module(array $module): void
{
    if (!jl_module_is_visible($module)) return;
    $type = $module['type'];
    $classes = ['jl-home-module','jl-home-module--'.$type,'jl-visible-'.$module['visibility']];
    $style = !empty($module['background']) ? '--jl-module-bg:' . esc_attr($module['background']) : '';
    do_action('jl_before_home_module', $module);
    echo '<section id="jl-module-' . esc_attr($module['id']) . '" class="' . esc_attr(implode(' ', $classes)) . '" style="' . $style . '">';
    if ($type !== 'hero' && $type !== 'spacer' && $type !== 'notice') {
        echo '<div class="jl-container">';
        if ($module['title'] !== '') echo '<div class="jl-section-heading"><h2>' . esc_html($module['title']) . '</h2>' . jl_home_module_more_link($module) . '</div>';
    }
    match($type) {
        'hero' => jl_render_home_hero(),
        'notice' => jl_render_home_notice($module),
        'latest_posts' => jl_render_home_posts($module, []),
        'category_posts' => jl_render_home_posts($module, ['cat'=>(int)$module['category']]),
        'featured_posts' => jl_render_home_posts($module, ['post__in'=>get_option('sticky_posts',[]),'ignore_sticky_posts'=>1]),
        'forum_latest' => jl_render_home_forum($module),
        'products' => jl_render_home_products($module),
        'user_panel' => jl_render_home_user_panel(),
        'html' => print wp_kses_post(do_shortcode($module['html'])),
        'spacer' => print '<div class="jl-home-spacer"></div>',
        default => null,
    };
    if ($type !== 'hero' && $type !== 'spacer' && $type !== 'notice') echo '</div>';
    echo '</section>';
    do_action('jl_after_home_module', $module);
}

function jl_home_module_more_link(array $module): string
{
    if (empty($module['show_more'])) return '';
    $url = match($module['type']) {
        'forum_latest' => get_post_type_archive_link('forum_post'),
        'products' => get_post_type_archive_link('shop_product'),
        'category_posts' => $module['category'] ? get_category_link((int)$module['category']) : home_url('/'),
        default => get_post_type_archive_link('post') ?: home_url('/'),
    };
    return '<a href="' . esc_url($url ?: home_url('/')) . '">查看全部</a>';
}

function jl_render_home_hero(): void
{
    $slides = jl_get_legacy_slides();
    if (!$slides) return;
    echo '<div class="jl-hero" data-jl-slider><div class="jl-hero__track">';
    foreach ($slides as $index=>$slide) {
        echo '<article class="jl-hero__slide ' . ($index===0?'is-active':'') . '" style="--jl-slide-image:url(\'' . esc_url($slide['background']) . '\')">';
        if ($slide['url']) echo '<a class="jl-hero__link" href="' . esc_url($slide['url']) . '" target="' . esc_attr($slide['target']) . '">';
        echo '<div class="jl-container jl-hero__content">';
        if ($slide['title']) echo '<h1>' . esc_html($slide['title']) . '</h1>';
        if ($slide['desc']) echo '<p>' . esc_html($slide['desc']) . '</p>';
        echo '</div>';
        if ($slide['url']) echo '</a>';
        echo '</article>';
    }
    echo '</div>';
    if (count($slides)>1) {
        echo '<div class="jl-hero__dots">';
        foreach ($slides as $index=>$_) echo '<button type="button" data-slide="' . esc_attr((string)$index) . '" class="' . ($index===0?'is-active':'') . '"></button>';
        echo '</div>';
    }
    echo '</div>';
}

function jl_render_home_notice(array $module): void
{
    if ($module['html']==='') return;
    echo '<div class="jl-home-notice"><div class="jl-container">' . wp_kses_post(do_shortcode($module['html'])) . '</div></div>';
}

function jl_render_home_posts(array $module, array $extra): void
{
    $args = array_merge(['post_type'=>'post','post_status'=>'publish','posts_per_page'=>$module['count'],'ignore_sticky_posts'=>1], $extra);
    if (isset($args['post__in']) && !$args['post__in']) { echo '<p class="jl-muted">暂无置顶文章。</p>'; return; }
    $query = new WP_Query($args);
    echo '<div class="jl-post-collection jl-layout-' . esc_attr($module['layout']) . ' jl-cols-' . (int)$module['columns'] . '">';
    while ($query->have_posts()) { $query->the_post(); jl_render_post_card(null, $module['layout']); }
    echo '</div>'; wp_reset_postdata();
}

function jl_render_home_forum(array $module): void
{
    $query = new WP_Query(['post_type'=>'forum_post','post_status'=>'publish','posts_per_page'=>$module['count'],'meta_key'=>'_jl_sticky','orderby'=>['meta_value_num'=>'DESC','date'=>'DESC']]);
    echo '<div class="jl-forum-home-list">';
    while ($query->have_posts()) { $query->the_post();
        echo '<article><div><h3><a href="' . esc_url(get_permalink()) . '">' . esc_html(get_the_title()) . '</a></h3><small>' . esc_html(get_the_author()) . ' · ' . esc_html(get_the_date()) . '</small></div><span>' . (int)get_comments_number() . ' 回复</span></article>';
    }
    echo '</div>'; wp_reset_postdata();
}

function jl_render_home_products(array $module): void
{
    $query = new WP_Query(['post_type'=>'shop_product','post_status'=>'publish','posts_per_page'=>$module['count']]);
    echo '<div class="jl-grid jl-grid--products jl-cols-' . (int)$module['columns'] . '">';
    while ($query->have_posts()) { $query->the_post();
        echo '<article class="jl-card jl-product"><a class="jl-product__thumb" href="' . esc_url(get_permalink()) . '">';
        if (has_post_thumbnail()) the_post_thumbnail('medium_large',['loading'=>'lazy']);
        echo '</a><div class="jl-product__body"><h3><a href="' . esc_url(get_permalink()) . '">' . esc_html(get_the_title()) . '</a></h3><div class="jl-price">¥' . esc_html(jl_get_product_price(get_the_ID())) . '</div></div></article>';
    }
    echo '</div>'; wp_reset_postdata();
}

function jl_render_home_user_panel(): void
{
    echo '<div class="jl-home-user-panel jl-card">';
    if (is_user_logged_in()) echo get_avatar(get_current_user_id(),64) . '<div><h3>' . esc_html(wp_get_current_user()->display_name) . '</h3>' . do_shortcode('[jl_account][jl_signin]') . '</div>';
    else echo '<div><h3>欢迎加入</h3><p>登录后可收藏、关注、购买资源并参与社区。</p><a class="jl-button" href="' . esc_url(wp_login_url(jl_current_url())) . '">登录</a></div>';
    echo '</div>';
}
