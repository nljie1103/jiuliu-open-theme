<?php
/** Native modular homepage builder. */
defined('ABSPATH') || exit;

function jl_home_module_types(): array
{
    return [
        'hero'=>'主视觉/幻灯片','notice'=>'公告条','latest_posts'=>'最新文章','category_posts'=>'分类文章','featured_posts'=>'推荐文章',
        'hot_posts'=>'热门文章','carousel_posts'=>'文章轮播','masonry_posts'=>'瀑布流文章','forum_latest'=>'社区新帖','forum_boards'=>'社区板块',
        'products'=>'商品模块','product_categories'=>'商品分类','authors'=>'作者推荐','user_panel'=>'用户面板','categories'=>'分类导航',
        'tags'=>'标签云','stats'=>'数据统计','buttons'=>'按钮组','icon_cards'=>'图标卡片','image_cards'=>'图文卡片',
        'video'=>'视频模块','links'=>'合作伙伴/链接','html'=>'自定义 HTML',
    ];
}

function jl_home_module_defaults(string $type='latest_posts'): array
{
    $labels=jl_home_module_types();
    return [
        'id'=>$type.'-'.substr(wp_generate_uuid4(),0,8),'type'=>isset($labels[$type])?$type:'latest_posts','enabled'=>true,
        'title'=>$labels[$type]??'首页模块','subtitle'=>'','button_text'=>'查看全部','button_url'=>'','count'=>8,'layout'=>'grid','columns'=>3,
        'category'=>0,'visibility'=>'all','show_more'=>false,'html'=>'','background'=>'#ffffff','background_image'=>'',
    ];
}
function jl_default_home_modules(): array
{
    $hero=jl_home_module_defaults('hero');$hero['title']='';$hero['layout']='cover';$hero['columns']=1;
    $latest=jl_home_module_defaults('latest_posts');$latest['title']='最新文章';$latest['show_more']=true;
    $forum=jl_home_module_defaults('forum_latest');$forum['title']='社区新帖';$forum['count']=6;$forum['layout']='compact';$forum['columns']=1;$forum['show_more']=true;
    $products=jl_home_module_defaults('products');$products['title']='精选商品';$products['count']=4;$products['columns']=4;$products['show_more']=true;
    return [$hero,$latest,$forum,$products];
}
function jl_get_home_modules(bool $refresh=false): array
{
    static $modules=null;if($refresh||!is_array($modules)){$stored=get_option('jl_home_modules',[]);$modules=is_array($stored)&&$stored?$stored:jl_default_home_modules();$modules=array_map(static fn($m)=>array_merge(jl_home_module_defaults((string)($m['type']??'latest_posts')),is_array($m)?$m:[]),$modules);}return $modules;
}
function jl_sanitize_home_modules(array $input): array
{
    $types=jl_home_module_types();$clean=[];
    foreach(array_values($input) as $index=>$module){if(!is_array($module))continue;$type=sanitize_key((string)($module['type']??''));if(!isset($types[$type]))continue;$base=jl_home_module_defaults($type);$layout=sanitize_key((string)($module['layout']??$base['layout']));if(!in_array($layout,['cover','grid','list','compact','minimal','cards','masonry','carousel'],true))$layout='grid';$visibility=sanitize_key((string)($module['visibility']??'all'));if(!in_array($visibility,['all','guest','logged','desktop','tablet','mobile'],true))$visibility='all';$clean[]=[
        'id'=>sanitize_key((string)($module['id']??('module-'.($index+1))))?:'module-'.($index+1),'type'=>$type,'enabled'=>!empty($module['enabled']),
        'title'=>sanitize_text_field((string)($module['title']??'')),'subtitle'=>sanitize_text_field((string)($module['subtitle']??'')),
        'button_text'=>sanitize_text_field((string)($module['button_text']??'')),'button_url'=>esc_url_raw((string)($module['button_url']??'')),
        'count'=>max(1,min(50,(int)($module['count']??8))),'layout'=>$layout,'columns'=>max(1,min(6,(int)($module['columns']??3))),
        'category'=>max(0,(int)($module['category']??0)),'visibility'=>$visibility,'show_more'=>!empty($module['show_more']),
        'html'=>current_user_can('unfiltered_html')?(string)($module['html']??''):wp_kses_post((string)($module['html']??'')),
        'background'=>sanitize_hex_color((string)($module['background']??''))?:'#ffffff','background_image'=>esc_url_raw((string)($module['background_image']??'')),
    ];}
    return $clean?:jl_default_home_modules();
}
function jl_update_home_modules(array $input): bool
{
    if(!current_user_can('manage_options'))return false;update_option('jl_home_modules_backup',['time'=>time(),'modules'=>jl_get_home_modules()],false);$clean=jl_sanitize_home_modules($input);$updated=update_option('jl_home_modules',$clean,false);jl_get_home_modules(true);do_action('jl_home_modules_saved',$clean);return $updated;
}
function jl_module_is_visible(array $module): bool
{
    if(empty($module['enabled']))return false;return match($module['visibility']??'all'){'guest'=>!is_user_logged_in(),'logged'=>is_user_logged_in(),default=>true};
}
function jl_home_module_more_link(array $module): string
{
    if(empty($module['show_more'])&&empty($module['button_url']))return '';$url=(string)($module['button_url']??'');if($url==='')$url=match($module['type']){'forum_latest','forum_boards'=>get_post_type_archive_link('forum_post'),'products','product_categories'=>get_post_type_archive_link('shop_product'),'category_posts'=>$module['category']?get_category_link((int)$module['category']):home_url('/'),default=>get_post_type_archive_link('post')?:home_url('/')};return '<a class="jl-section-more" href="'.esc_url($url?:home_url('/')).'">'.esc_html((string)($module['button_text']?:'查看全部')).'</a>';
}
function jl_render_home_module(array $module): void
{
    $module=array_merge(jl_home_module_defaults((string)($module['type']??'latest_posts')),$module);if(!jl_module_is_visible($module))return;$type=$module['type'];$classes=['jl-home-module','jl-home-module--'.$type,'jl-visible-'.$module['visibility'],'jl-layout-'.$module['layout']];$styles=['--jl-module-bg:'.esc_attr($module['background'])];if($module['background_image'])$styles[]='--jl-module-image:url(\''.esc_url($module['background_image']).'\')';do_action('jl_before_home_module',$module);echo '<section id="jl-module-'.esc_attr($module['id']).'" class="'.esc_attr(implode(' ',$classes)).'" style="'.esc_attr(implode(';',$styles)).'">';
    if($type!=='hero'&&$type!=='notice'){echo '<div class="jl-container">';if($module['title']!==''||$module['subtitle']!=='')echo '<div class="jl-section-heading"><div>'.($module['title']!==''?'<h2>'.esc_html($module['title']).'</h2>':'').($module['subtitle']!==''?'<p>'.esc_html($module['subtitle']).'</p>':'').'</div>'.jl_home_module_more_link($module).'</div>';}
    match($type){
      'hero'=>jl_render_home_hero($module),'notice'=>jl_render_home_notice($module),'latest_posts'=>jl_render_home_posts($module,[]),'category_posts'=>jl_render_home_posts($module,['cat'=>(int)$module['category']]),
      'featured_posts'=>jl_render_home_posts($module,['post__in'=>get_option('sticky_posts',[]),'ignore_sticky_posts'=>1]),'hot_posts'=>jl_render_home_posts($module,['orderby'=>'comment_count']),
      'carousel_posts'=>jl_render_home_posts(array_merge($module,['layout'=>'carousel']),[]),'masonry_posts'=>jl_render_home_posts(array_merge($module,['layout'=>'masonry']),[]),
      'forum_latest'=>jl_render_home_forum($module),'forum_boards'=>jl_render_home_forum_boards($module),'products'=>jl_render_home_products($module),'product_categories'=>jl_render_home_product_categories($module),
      'authors'=>jl_render_home_authors($module),'user_panel'=>jl_render_home_user_panel(),'categories'=>jl_render_home_categories($module),'tags'=>jl_render_home_tags($module),
      'stats'=>jl_render_home_stats($module),'buttons'=>jl_render_home_buttons($module),'icon_cards','image_cards','links'=>jl_render_home_structured_cards($module),'video'=>jl_render_home_video($module),
      'html'=>print wp_kses_post(do_shortcode($module['html'])),default=>null,
    };
    if($type!=='hero'&&$type!=='notice')echo '</div>';echo '</section>';do_action('jl_after_home_module',$module);
}
function jl_render_home_hero(array $module): void
{
    if (!jl_value_enabled(jl_get_theme_value('hero_enabled', true))) return;
    $images = array_values(array_filter([
        (string) jl_get_theme_value('hero_image_1', ''),
        (string) jl_get_theme_value('hero_image_2', ''),
        (string) jl_get_theme_value('hero_image_3', ''),
    ]));
    if (!$images && $module['background_image']) $images = [$module['background_image']];
    if (!$images) $images = [''];
    $title = (string) jl_get_theme_value('hero_title', '发现值得阅读与分享的内容');
    $subtitle = (string) jl_get_theme_value('hero_subtitle', '聚合优质内容、社区讨论与数字资源，构建属于你的创作者空间。');
    $button = (string) jl_get_theme_value('hero_button_text', '开始浏览');
    $url = (string) jl_get_theme_value('hero_button_url', '');
    echo '<div class="jl-hero" data-jl-slider><div class="jl-hero__track">';
    foreach ($images as $i => $image) {
        echo '<article class="jl-hero__slide ' . ($i === 0 ? 'is-active' : '') . '"' . ($image ? ' style="--jl-slide-image:url(\'' . esc_url($image) . '\')"' : '') . '>';
        echo '<div class="jl-container jl-hero__content"><span class="jl-hero__eyebrow">' . jl_ui_icon('verified', 14) . ' 九流精选内容</span><h1>' . esc_html($title) . '</h1>';
        if ($subtitle) echo '<p>' . esc_html($subtitle) . '</p>';
        if ($button) echo '<a class="jl-button" data-jl-ripple href="' . esc_url($url ?: home_url('/')) . '">' . esc_html($button) . jl_ui_icon('arrow', 15) . '</a>';
        echo '</div></article>';
    }
    echo '</div>';
    if (count($images) > 1) {
        echo '<div class="jl-hero__dots">';
        foreach ($images as $i => $_) echo '<button type="button" data-slide="' . $i . '" class="' . ($i === 0 ? 'is-active' : '') . '" aria-label="第 ' . ($i + 1) . ' 张"></button>';
        echo '</div>';
    }
    echo '</div>';
}

function jl_render_home_notice(array $module): void
{
    $content = $module['html'] ?: jl_get_theme_value('site_notice_text', '');
    if ($content !== '') echo '<div class="jl-home-notice"><div class="jl-container">' . jl_ui_icon('bell', 16) . '<div>' . wp_kses_post(do_shortcode((string) $content)) . '</div></div></div>';
}

function jl_render_home_posts(array $module, array $extra): void
{
    $args = array_merge(['post_type' => 'post', 'post_status' => 'publish', 'posts_per_page' => $module['count'], 'ignore_sticky_posts' => 1], $extra);
    if (isset($args['post__in']) && !$args['post__in']) { echo jl_ui_empty('暂无内容', '发布内容后会自动显示在这里。', 'edit'); return; }
    $q = new WP_Query($args);
    echo '<div class="jl-post-collection jl-layout-' . esc_attr($module['layout']) . ' jl-cols-' . (int) $module['columns'] . '">';
    while ($q->have_posts()) { $q->the_post(); jl_render_post_card(null, $module['layout']); }
    echo '</div>';
    wp_reset_postdata();
}

function jl_render_home_forum(array $module): void
{
    $q = new WP_Query(['post_type' => 'forum_post', 'post_status' => 'publish', 'posts_per_page' => $module['count'], 'meta_key' => '_jl_sticky', 'orderby' => ['meta_value_num' => 'DESC', 'date' => 'DESC']]);
    echo '<div class="jl-forum-home-list">';
    while ($q->have_posts()) {
        $q->the_post(); $author_id = (int) get_the_author_meta('ID'); $views = jl_ui_post_views();
        echo '<article class="jl-forum-row"><a class="jl-forum-row__avatar" href="' . esc_url(get_author_posts_url($author_id)) . '">' . get_avatar($author_id, 42) . '</a><div class="jl-forum-row__main"><div class="jl-forum-row__top"><div class="jl-badges">' . jl_ui_post_badges() . '</div><h3><a href="' . esc_url(get_permalink()) . '">' . esc_html(get_the_title()) . '</a></h3></div><div class="jl-forum-row__meta"><span>' . esc_html(get_the_author()) . '</span><span>' . esc_html(human_time_diff(get_the_time('U'), current_time('timestamp'))) . '前</span>' . ($views ? '<span>' . jl_ui_icon('eye', 12) . esc_html(jl_ui_count($views)) . '</span>' : '') . '</div></div><div class="jl-forum-row__stats">' . jl_ui_icon('comment', 15) . (int) get_comments_number() . '</div></article>';
    }
    if (!$q->post_count) echo jl_ui_empty('暂无社区帖子', '发布后会显示在这里。', 'forum');
    echo '</div>';
    wp_reset_postdata();
}

function jl_render_home_forum_boards(array $module): void
{
    $terms = get_terms(['taxonomy' => 'plate_cat', 'hide_empty' => false, 'number' => $module['count']]);
    echo '<div class="jl-icon-card-grid jl-cols-' . (int) $module['columns'] . '">';
    if (!is_wp_error($terms)) foreach ($terms as $term) echo '<a class="jl-icon-card" href="' . esc_url(get_term_link($term)) . '"><span>' . jl_ui_icon('forum', 19) . '</span><strong>' . esc_html($term->name) . '</strong><small>' . (int) $term->count . ' 个帖子</small></a>';
    echo '</div>';
}

function jl_render_home_products(array $module): void
{
    $q = new WP_Query(['post_type' => 'shop_product', 'post_status' => 'publish', 'posts_per_page' => $module['count']]);
    echo '<div class="jl-grid jl-grid--products jl-cols-' . (int) $module['columns'] . '">';
    while ($q->have_posts()) {
        $q->the_post(); $price = jl_get_product_price(get_the_ID()); $sales = (int) get_post_meta(get_the_ID(), '_jl_sales', true);
        echo '<article class="jl-product"><a class="jl-product__thumb" href="' . esc_url(get_permalink()) . '">';
        if (has_post_thumbnail()) the_post_thumbnail('medium_large', ['loading' => 'lazy']); else echo '<span class="jl-thumb-placeholder">' . jl_ui_icon('package', 34) . '</span>';
        echo '<span class="jl-product__flag">精选</span></a><div class="jl-product__body"><h3><a href="' . esc_url(get_permalink()) . '">' . esc_html(get_the_title()) . '</a></h3><div class="jl-product__meta"><div class="jl-price"><small>¥</small>' . esc_html($price) . '</div><span class="jl-product__sales">' . esc_html(jl_ui_count($sales)) . ' 人已购</span></div></div></article>';
    }
    if (!$q->post_count) echo jl_ui_empty('暂无商品', '商品发布后会显示在这里。', 'store');
    echo '</div>';
    wp_reset_postdata();
}

function jl_render_home_product_categories(array $module): void
{
    $terms = get_terms(['taxonomy' => 'shop_cat', 'hide_empty' => false, 'number' => $module['count']]);
    echo '<div class="jl-icon-card-grid jl-cols-' . (int) $module['columns'] . '">';
    if (!is_wp_error($terms)) foreach ($terms as $term) echo '<a class="jl-icon-card" href="' . esc_url(get_term_link($term)) . '"><span>' . jl_ui_icon('store', 19) . '</span><strong>' . esc_html($term->name) . '</strong><small>' . (int) $term->count . ' 件商品</small></a>';
    echo '</div>';
}

function jl_render_home_authors(array $module): void
{
    $users = get_users(['number' => $module['count'], 'orderby' => 'post_count', 'order' => 'DESC', 'who' => 'authors']);
    echo '<div class="jl-author-grid jl-cols-' . (int) $module['columns'] . '">';
    foreach ($users as $u) echo '<a class="jl-author-card" href="' . esc_url(get_author_posts_url($u->ID)) . '">' . get_avatar($u->ID, 72) . '<strong>' . esc_html($u->display_name) . '</strong><small>' . count_user_posts($u->ID) . ' 篇内容</small></a>';
    echo '</div>';
}

function jl_render_home_user_panel(): void
{
    echo '<div class="jl-home-user-panel jl-card">';
    if (is_user_logged_in()) echo get_avatar(get_current_user_id(), 64) . '<div><h3>' . esc_html(wp_get_current_user()->display_name) . '</h3>' . do_shortcode('[jl_account][jl_signin]') . '</div>';
    else echo '<span class="jl-empty-state__icon">' . jl_ui_icon('user', 28) . '</span><div><h3>欢迎加入社区</h3><p>登录后可收藏、关注、购买资源并参与讨论。</p><a class="jl-button" href="' . esc_url(wp_login_url(jl_current_url())) . '">' . jl_ui_icon('user', 15) . '登录账号</a></div>';
    echo '</div>';
}

function jl_render_home_categories(array $module): void
{
    $terms = get_categories(['hide_empty' => false, 'number' => $module['count']]);
    echo '<div class="jl-icon-card-grid jl-cols-' . (int) $module['columns'] . '">';
    foreach ($terms as $term) echo '<a class="jl-icon-card" href="' . esc_url(get_category_link($term)) . '"><span>' . jl_ui_icon('tag', 19) . '</span><strong>' . esc_html($term->name) . '</strong><small>' . (int) $term->count . ' 篇内容</small></a>';
    echo '</div>';
}

function jl_render_home_tags(array $module): void
{
    echo '<div class="jl-tag-cloud">'; wp_tag_cloud(['number' => $module['count'], 'smallest' => 12, 'largest' => 12, 'unit' => 'px']); echo '</div>';
}

function jl_render_home_stats(array $module): void
{
    $counts = wp_count_posts(); $users = count_users(); $comments = wp_count_comments();
    echo '<div class="jl-stats-grid"><div><strong>' . jl_ui_count((int) ($counts->publish ?? 0)) . '</strong><span>优质文章</span></div><div><strong>' . jl_ui_count((int) $comments->approved) . '</strong><span>互动评论</span></div><div><strong>' . jl_ui_count((int) $users['total_users']) . '</strong><span>社区用户</span></div><div><strong>' . jl_ui_count((int) (wp_count_posts('forum_post')->publish ?? 0)) . '</strong><span>论坛帖子</span></div></div>';
}

function jl_render_home_buttons(array $module): void
{
    $items = json_decode((string) $module['html'], true);
    if (!is_array($items)) $items = [['text' => $module['button_text'] ?: '了解更多', 'url' => $module['button_url'] ?: home_url('/')]];
    echo '<div class="jl-button-group">';
    foreach ($items as $item) if (is_array($item)) echo '<a class="jl-button" data-jl-ripple href="' . esc_url((string) ($item['url'] ?? '#')) . '">' . esc_html((string) ($item['text'] ?? '按钮')) . jl_ui_icon('arrow', 14) . '</a>';
    echo '</div>';
}

function jl_render_home_structured_cards(array $module): void
{
    $items = json_decode((string) $module['html'], true); if (!is_array($items)) $items = [];
    echo '<div class="jl-icon-card-grid jl-cols-' . (int) $module['columns'] . '">';
    foreach ($items as $item) if (is_array($item)) echo '<a class="jl-icon-card" href="' . esc_url((string) ($item['url'] ?? '#')) . '">' . (!empty($item['image']) ? '<img src="' . esc_url((string) $item['image']) . '" alt="">' : '<span>' . jl_ui_icon('star', 19) . '</span>') . '<strong>' . esc_html((string) ($item['title'] ?? '卡片')) . '</strong><small>' . esc_html((string) ($item['description'] ?? '')) . '</small></a>';
    echo '</div>';
}

function jl_render_home_video(array $module): void
{
    $url = trim((string) $module['html']); if ($url === '') return; echo '<div class="jl-video-wrap">' . wp_video_shortcode(['src' => esc_url($url)]) . '</div>';
}
