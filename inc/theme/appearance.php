<?php
/** Page-level appearance overrides and front-end helpers. */
defined('ABSPATH') || exit;

function jl_page_appearance_defaults(): array
{
    return ['width'=>'inherit','sidebar'=>'inherit','title'=>'inherit','header'=>'inherit','background'=>'','background_image'=>'','hide_footer'=>false,'hide_mobile_nav'=>false];
}
function jl_get_page_appearance(int $post_id=0): array
{
    $post_id=$post_id?:get_queried_object_id();$stored=$post_id?(array)get_post_meta($post_id,'_jl_page_appearance',true):[];return array_merge(jl_page_appearance_defaults(),$stored);
}
add_action('add_meta_boxes',static function():void{
    foreach(['post','page','forum_post','shop_product'] as $type)add_meta_box('jl-page-appearance','九流页面外观','jl_render_page_appearance_metabox',$type,'side','default');
});
function jl_render_page_appearance_metabox(WP_Post $post):void
{
    wp_nonce_field('jl_page_appearance_'.$post->ID,'jl_page_appearance_nonce');$v=jl_get_page_appearance($post->ID);
    echo '<p><label>内容宽度<select name="jl_page_appearance[width]">';foreach(['inherit'=>'继承全局','narrow'=>'窄','normal'=>'标准','wide'=>'宽','full'=>'全宽'] as $k=>$l)echo '<option value="'.$k.'"'.selected($v['width'],$k,false).'>'.$l.'</option>';echo '</select></label></p>';
    echo '<p><label>侧边栏<select name="jl_page_appearance[sidebar]">';foreach(['inherit'=>'继承全局','none'=>'无','left'=>'左侧','right'=>'右侧'] as $k=>$l)echo '<option value="'.$k.'"'.selected($v['sidebar'],$k,false).'>'.$l.'</option>';echo '</select></label></p>';
    echo '<p><label>标题区<select name="jl_page_appearance[title]">';foreach(['inherit'=>'继承全局','simple'=>'简洁','banner'=>'横幅','cover'=>'封面','hidden'=>'隐藏'] as $k=>$l)echo '<option value="'.$k.'"'.selected($v['title'],$k,false).'>'.$l.'</option>';echo '</select></label></p>';
    echo '<p><label>页眉<select name="jl_page_appearance[header]">';foreach(['inherit'=>'继承全局','classic'=>'经典','centered'=>'居中','transparent'=>'透明','minimal'=>'极简'] as $k=>$l)echo '<option value="'.$k.'"'.selected($v['header'],$k,false).'>'.$l.'</option>';echo '</select></label></p>';
    echo '<p><label>背景色<input type="color" name="jl_page_appearance[background]" value="'.esc_attr((string)$v['background']).'"></label></p><p><label>背景图 URL<input type="url" name="jl_page_appearance[background_image]" value="'.esc_attr((string)$v['background_image']).'"></label></p>';
    echo '<p><label><input type="checkbox" name="jl_page_appearance[hide_footer]" value="1"'.checked(!empty($v['hide_footer']),true,false).'> 隐藏页脚</label></p><p><label><input type="checkbox" name="jl_page_appearance[hide_mobile_nav]" value="1"'.checked(!empty($v['hide_mobile_nav']),true,false).'> 隐藏手机底部导航</label></p>';
}
add_action('save_post',static function(int $post_id):void{
    if(empty($_POST['jl_page_appearance_nonce'])||!wp_verify_nonce((string)$_POST['jl_page_appearance_nonce'],'jl_page_appearance_'.$post_id)||!current_user_can('edit_post',$post_id)||wp_is_post_revision($post_id))return;$in=is_array($_POST['jl_page_appearance']??null)?wp_unslash($_POST['jl_page_appearance']):[];$clean=jl_page_appearance_defaults();
    foreach(['width'=>['inherit','narrow','normal','wide','full'],'sidebar'=>['inherit','none','left','right'],'title'=>['inherit','simple','banner','cover','hidden'],'header'=>['inherit','classic','centered','transparent','minimal']] as $key=>$allowed){$value=sanitize_key((string)($in[$key]??'inherit'));$clean[$key]=in_array($value,$allowed,true)?$value:'inherit';}
    $clean['background']=sanitize_hex_color((string)($in['background']??''))?:'';$clean['background_image']=esc_url_raw((string)($in['background_image']??''));$clean['hide_footer']=!empty($in['hide_footer']);$clean['hide_mobile_nav']=!empty($in['hide_mobile_nav']);update_post_meta($post_id,'_jl_page_appearance',$clean);
});
add_filter('body_class',static function(array $classes):array{
    if(is_singular()){$a=jl_get_page_appearance();foreach(['width','sidebar','title','header'] as $k)if(($a[$k]??'inherit')!=='inherit')$classes[]='jl-page-'.$k.'-'.sanitize_html_class((string)$a[$k]);if(!empty($a['hide_footer']))$classes[]='jl-hide-footer';if(!empty($a['hide_mobile_nav']))$classes[]='jl-hide-mobile-nav';}
    return $classes;
});
add_action('wp_head',static function():void{if(!is_singular())return;$a=jl_get_page_appearance();$css='';if($a['background'])$css.='body{background-color:'.esc_attr($a['background']).';}';if($a['background_image'])$css.='body{background-image:url("'.esc_url($a['background_image']).'");}';if($css)echo '<style id="jl-page-appearance">'.$css.'</style>';},98);

function jl_render_topbar(): void
{
    if(!jl_value_enabled(jl_get_theme_value('topbar_enabled',false)))return;$text=(string)jl_get_theme_value('topbar_text','');if($text==='')return;$link=(string)jl_get_theme_value('topbar_link','');echo '<div class="jl-topbar" data-jl-topbar><div class="jl-container"><span>'.wp_kses_post($text).'</span>';if($link)echo '<a href="'.esc_url($link).'">'.esc_html((string)jl_get_theme_value('topbar_link_text','了解更多')).'</a>';if(jl_value_enabled(jl_get_theme_value('topbar_closeable',true)))echo '<button type="button" data-jl-topbar-close aria-label="关闭">×</button>';echo '</div></div>';
}
function jl_current_header_layout(): string
{
    if(is_singular()){$a=jl_get_page_appearance();if(($a['header']??'inherit')!=='inherit')return (string)$a['header'];}return (string)jl_get_theme_value('header_layout','classic');
}
function jl_should_hide_footer(): bool { return is_singular()&&!empty(jl_get_page_appearance()['hide_footer']); }
function jl_should_hide_mobile_nav(): bool { return is_singular()&&!empty(jl_get_page_appearance()['hide_mobile_nav']); }
