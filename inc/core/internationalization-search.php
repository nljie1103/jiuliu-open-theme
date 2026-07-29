<?php
/** Front/back locale separation, currency display and advanced native search filters. */

defined('ABSPATH') || exit;

function jl_supported_locales(): array
{
    return apply_filters('jl_supported_locales', ['zh_CN'=>'简体中文','zh_TW'=>'繁體中文','en_US'=>'English','ja'=>'日本語','ko_KR'=>'한국어']);
}

function jl_selected_frontend_locale(): string
{
    $allowed=array_keys(function_exists('jl_enabled_locales') ? jl_enabled_locales() : jl_supported_locales());
    $query=sanitize_text_field((string)($_GET['jl_lang']??''));
    if(in_array($query,$allowed,true))return $query;
    $cookie=sanitize_text_field((string)($_COOKIE['jl_front_locale']??''));
    if(in_array($cookie,$allowed,true))return $cookie;
    $configured=function_exists('jl_get_theme_value')?(string)jl_get_theme_value('frontend_locale','zh_CN'):'zh_CN';return in_array($configured,$allowed,true)?$configured:(string)($allowed[0]??'zh_CN');
}

add_filter('locale',static function(string $locale):string{
    if(is_admin()&&!wp_doing_ajax()){$admin=function_exists('jl_get_theme_value')?(string)jl_get_theme_value('backend_locale','site'):'site';return $admin==='site'?$locale:(array_key_exists($admin,jl_supported_locales())?$admin:$locale);}
    return jl_selected_frontend_locale();
},50);

add_action('init',static function():void{
    if(!isset($_GET['jl_lang']))return;$locale=sanitize_text_field((string)$_GET['jl_lang']);$allowed=function_exists('jl_enabled_locales')?jl_enabled_locales():jl_supported_locales();if(!array_key_exists($locale,$allowed))return;
    setcookie('jl_front_locale',$locale,['expires'=>time()+YEAR_IN_SECONDS,'path'=>COOKIEPATH?:'/','domain'=>COOKIE_DOMAIN,'secure'=>is_ssl(),'httponly'=>true,'samesite'=>'Lax']);
    if((string)jl_get_theme_value('language_url_strategy','query')==='cookie'){wp_safe_redirect(remove_query_arg('jl_lang'));exit;}
},1);

function jl_currency_config(): array
{
    $code=strtoupper(jl_clean_text(jl_get_theme_value('site_currency','CNY'),10));$symbol=(string)jl_get_theme_value('currency_symbol','¥');$rate=max(0.000001,(float)jl_get_theme_value('currency_rate',1));$position=(string)jl_get_theme_value('currency_position','before');
    return ['code'=>$code,'symbol'=>$symbol,'rate'=>$rate,'position'=>in_array($position,['before','after'],true)?$position:'before'];
}

function jl_format_money(float|int|string $base_amount,?array $snapshot=null): string
{
    $c=$snapshot?:jl_currency_config();$value=jl_money((float)$base_amount*(float)($c['rate']??1));$symbol=(string)($c['symbol']??'¥');return ($c['position']??'before')==='after'?$value.' '.$symbol:$symbol.$value;
}

function jl_language_switcher_shortcode(): string
{
    $current=jl_selected_frontend_locale();$html='<nav class="jl-language-switcher" aria-label="'.esc_attr(function_exists('jl_tr')?jl_tr('language','语言'):'语言').'">';foreach((function_exists('jl_enabled_locales')?jl_enabled_locales():jl_supported_locales()) as $locale=>$label)$html.='<a class="'.($current===$locale?'is-active':'').'" href="'.esc_url(add_query_arg('jl_lang',$locale,jl_current_url())).'">'.esc_html($label).'</a>';return $html.'</nav>';
}
add_shortcode('jl_language_switcher','jl_language_switcher_shortcode');

function jl_advanced_search_form_shortcode(): string
{
    $types=['post'=>'文章','forum_post'=>'帖子','shop_product'=>'商品'];$type=sanitize_key((string)($_GET['content_type']??'post'));$sort=sanitize_key((string)($_GET['sort']??'relevance'));
    ob_start();?><form role="search" class="jl-advanced-search" method="get" action="<?php echo esc_url(home_url('/'));?>"><input type="search" name="s" value="<?php echo esc_attr(get_search_query());?>" placeholder="搜索标题、正文、标签或作者"><select name="content_type"><?php foreach($types as $v=>$l):?><option value="<?php echo esc_attr($v);?>" <?php selected($type,$v);?>><?php echo esc_html($l);?></option><?php endforeach;?></select><select name="sort"><option value="relevance" <?php selected($sort,'relevance');?>>相关度</option><option value="newest" <?php selected($sort,'newest');?>>最新</option><option value="oldest" <?php selected($sort,'oldest');?>>最早</option><option value="comments" <?php selected($sort,'comments');?>>评论最多</option><option value="sales" <?php selected($sort,'sales');?>>销量</option></select><label><input type="checkbox" name="title_only" value="1" <?php checked(!empty($_GET['title_only']));?>>仅标题</label><button class="jl-button">搜索</button></form><?php return (string)ob_get_clean();
}
add_shortcode('jl_advanced_search','jl_advanced_search_form_shortcode');

add_action('pre_get_posts',static function(WP_Query $query):void{
    if(is_admin()||!$query->is_main_query()||!$query->is_search())return;
    $type=sanitize_key((string)($_GET['content_type']??''));if(in_array($type,['post','page','forum_post','shop_product'],true))$query->set('post_type',$type);
    $sort=sanitize_key((string)($_GET['sort']??'relevance'));
    if($sort==='newest'){$query->set('orderby','date');$query->set('order','DESC');}
    elseif($sort==='oldest'){$query->set('orderby','date');$query->set('order','ASC');}
    elseif($sort==='comments'){$query->set('orderby','comment_count');$query->set('order','DESC');}
    elseif($sort==='sales'){$query->set('meta_key','_jl_sales_count');$query->set('orderby','meta_value_num');$query->set('order','DESC');}
    if(!empty($_GET['author_id']))$query->set('author',max(0,(int)$_GET['author_id']));
    if(!empty($_GET['date_from']))$query->set('date_query',[['after'=>sanitize_text_field((string)$_GET['date_from']),'inclusive'=>true]]);
});

add_filter('posts_search',static function(string $search,WP_Query $query):string{
    if(is_admin()||!$query->is_search()||empty($_GET['title_only']))return $search;
    global $wpdb;$term=$query->get('s');if(!is_string($term)||$term==='')return $search;$like='%'.$wpdb->esc_like($term).'%';return $wpdb->prepare(" AND ({$wpdb->posts}.post_title LIKE %s)",$like);
},20,2);

add_filter('jl_theme_settings_schema',static function(array $schema):array{
    $schema['internationalization']=['title'=>'语言、货币与搜索','fields'=>[
        'frontend_locale'=>['label'=>'前台默认语言','type'=>'select','default'=>'zh_CN','options'=>jl_supported_locales()],
        'backend_locale'=>['label'=>'后台语言','type'=>'select','default'=>'site','options'=>array_merge(['site'=>'跟随 WordPress'],jl_supported_locales())],
        'show_language_switcher'=>['label'=>'页脚显示语言切换','type'=>'checkbox','default'=>true],
        'site_currency'=>['label'=>'显示货币代码','type'=>'text','default'=>'CNY'],
        'currency_symbol'=>['label'=>'货币符号','type'=>'text','default'=>'¥'],
        'currency_rate'=>['label'=>'相对基础金额汇率','type'=>'number','default'=>1,'min'=>0.000001,'max'=>1000000,'step'=>0.000001],
        'currency_position'=>['label'=>'货币符号位置','type'=>'select','default'=>'before','options'=>['before'=>'金额前','after'=>'金额后']],
        'search_title_only_default'=>['label'=>'搜索默认仅匹配标题','type'=>'checkbox','default'=>false],
    ]];return $schema;
});

add_action('wp_footer',static function():void{if(jl_value_enabled(jl_get_theme_value('show_language_switcher',true)))echo do_shortcode('[jl_language_switcher]');},35);
