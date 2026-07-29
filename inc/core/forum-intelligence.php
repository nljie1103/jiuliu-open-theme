<?php
/** Forum recommendation metrics and optional Meilisearch adapter. */

defined('ABSPATH') || exit;

function jl_get_forum_metrics(int $post_id): array
{
    global $wpdb;
    $row=$wpdb->get_row($wpdb->prepare('SELECT * FROM '.jl_db_table('forum_metrics').' WHERE post_id=%d',$post_id),ARRAY_A);
    return is_array($row)?$row:['post_id'=>$post_id,'views'=>0,'comments'=>0,'favorites'=>0,'votes'=>0,'score'=>'0.0000','updated_at'=>''];
}

function jl_forum_recommendation_score(int $post_id, array $metrics): float
{
    $post=get_post($post_id);if(!$post)return 0.0;
    $hours=max(1,(time()-strtotime($post->post_date_gmt.' UTC'))/HOUR_IN_SECONDS);
    $view_w=(float)jl_get_setting('forum_score_views',1.2);$comment_w=(float)jl_get_setting('forum_score_comments',4);$favorite_w=(float)jl_get_setting('forum_score_favorites',6);$vote_w=(float)jl_get_setting('forum_score_votes',1.5);$decay=(float)jl_get_setting('forum_score_decay',0.08);
    $quality=log(1+max(0,(int)$metrics['views']))*$view_w+max(0,(int)$metrics['comments'])*$comment_w+max(0,(int)$metrics['favorites'])*$favorite_w+max(0,(int)$metrics['votes'])*$vote_w;
    if(get_post_meta($post_id,'_jl_featured',true))$quality+=30;if(get_post_meta($post_id,'_jl_sticky',true))$quality+=100;
    return round($quality/pow($hours+2,max(0.01,$decay)),4);
}

function jl_rebuild_forum_metrics(int $post_id): array|WP_Error
{
    if(get_post_type($post_id)!=='forum_post')return new WP_Error('jl_forum_metrics_post','帖子不存在。');
    global $wpdb;$favorites=jl_db_table('favorites');$existing=jl_get_forum_metrics($post_id);
    $metrics=[
        'post_id'=>$post_id,
        'views'=>max((int)$existing['views'],(int)get_post_meta($post_id,'_jl_views',true)),
        'comments'=>(int)get_comments(['post_id'=>$post_id,'status'=>'approve','count'=>true]),
        'favorites'=>(int)$wpdb->get_var($wpdb->prepare("SELECT COUNT(*) FROM {$favorites} WHERE object_type='forum_post' AND object_id=%d",$post_id)),
        'votes'=>(int)$wpdb->get_var($wpdb->prepare("SELECT COUNT(*) FROM {$favorites} WHERE object_type LIKE 'poll_%%' AND object_id=%d",$post_id)),
        'updated_at'=>jl_now_mysql(),
    ];
    $metrics['score']=(string)jl_forum_recommendation_score($post_id,$metrics);
    $wpdb->replace(jl_db_table('forum_metrics'),$metrics,['%d','%d','%d','%d','%d','%s','%s']);
    do_action('jl_forum_metrics_updated',$post_id,$metrics);
    return $metrics;
}

function jl_forum_increment_view(int $post_id): void
{
    if(get_post_type($post_id)!=='forum_post'||is_user_logged_in()&&current_user_can('edit_post',$post_id))return;
    $viewer=get_current_user_id()>0?'u'.get_current_user_id():'i'.substr(jl_request_ip_hash(),0,16);
    $key='jl_fv_'.md5($viewer.':'.$post_id);if(get_transient($key))return;set_transient($key,1,30*MINUTE_IN_SECONDS);
    global $wpdb;$table=jl_db_table('forum_metrics');$now=jl_now_mysql();
    $wpdb->query($wpdb->prepare("INSERT INTO {$table} (post_id,views,comments,favorites,votes,score,updated_at) VALUES (%d,1,0,0,0,0,%s) ON DUPLICATE KEY UPDATE views=views+1,updated_at=VALUES(updated_at)",$post_id,$now));
    $views=(int)get_post_meta($post_id,'_jl_views',true)+1;update_post_meta($post_id,'_jl_views',$views);
    if($views<=10||$views%10===0)jl_rebuild_forum_metrics($post_id);
}
add_action('template_redirect',static function():void{if(is_singular('forum_post'))jl_forum_increment_view(get_queried_object_id());},20);

foreach(['comment_post','edit_comment','deleted_comment','trashed_comment','untrashed_comment'] as $hook)add_action($hook,static function(int $id):void{$comment=get_comment($id);if($comment&&get_post_type((int)$comment->comment_post_ID)==='forum_post')jl_rebuild_forum_metrics((int)$comment->comment_post_ID);},30);
add_action('jl_favorite_added',static function(int $user,string $type,int $id):void{if($type==='forum_post')jl_rebuild_forum_metrics($id);},20,3);
add_action('jl_favorite_removed',static function(int $user,string $type,int $id):void{if($type==='forum_post')jl_rebuild_forum_metrics($id);},20,3);
add_action('jl_poll_voted',static fn(int $post_id)=>jl_rebuild_forum_metrics($post_id),20,1);
add_action('save_post_forum_post',static function(int $post_id,WP_Post $post,bool $update):void{if(!wp_is_post_revision($post_id)&&$post->post_status==='publish'){jl_rebuild_forum_metrics($post_id);jl_meili_sync_forum_post($post_id);}},40,3);
add_action('before_delete_post',static function(int $post_id):void{if(get_post_type($post_id)==='forum_post'){global $wpdb;$wpdb->delete(jl_db_table('forum_metrics'),['post_id'=>$post_id],['%d']);jl_meili_delete_forum_post($post_id);}},20);

function jl_forum_rebuild_batch(int $limit=200): int
{
    $ids=get_posts(['post_type'=>'forum_post','post_status'=>'publish','fields'=>'ids','posts_per_page'=>max(1,min(1000,$limit)),'orderby'=>'modified','order'=>'DESC']);$count=0;
    foreach($ids as $id)if(!is_wp_error(jl_rebuild_forum_metrics((int)$id)))$count++;
    return $count;
}
add_action('jl_daily_maintenance',static fn()=>jl_forum_rebuild_batch(500),30);

function jl_meili_enabled(): bool
{
    return jl_value_enabled(jl_get_setting('meili_enabled',false))&&jl_is_http_url((string)jl_get_setting('meili_url',''));
}
function jl_meili_request(string $method,string $path,mixed $body=null): array|WP_Error
{
    if(!jl_meili_enabled())return new WP_Error('jl_meili_disabled','Meilisearch 未启用。');
    $url=rtrim((string)jl_get_setting('meili_url',''),'/').'/'.ltrim($path,'/');$headers=['Content-Type'=>'application/json','Accept'=>'application/json'];$key=(string)jl_get_setting('meili_api_key','');if($key!=='')$headers['Authorization']='Bearer '.$key;
    $args=['method'=>$method,'timeout'=>max(2,min(30,(int)jl_get_setting('meili_timeout',5))),'headers'=>$headers];if($body!==null)$args['body']=wp_json_encode($body,JSON_UNESCAPED_UNICODE|JSON_UNESCAPED_SLASHES);
    $response=wp_safe_remote_request($url,$args);if(is_wp_error($response))return $response;$code=(int)wp_remote_retrieve_response_code($response);$data=json_decode((string)wp_remote_retrieve_body($response),true);
    return $code>=200&&$code<300&&is_array($data)?$data:new WP_Error('jl_meili_error',(string)($data['message']??'Meilisearch 请求失败。'),['status'=>$code]);
}
function jl_meili_index_name(): string{return preg_replace('/[^a-zA-Z0-9_-]/','',(string)jl_get_setting('meili_forum_index','jiuliu_forum'))?:'jiuliu_forum';}
function jl_meili_forum_document(int $post_id): array
{
    $post=get_post($post_id);$metrics=jl_get_forum_metrics($post_id);$topics=wp_get_object_terms($post_id,['forum_topic','forum_tag'],['fields'=>'names']);
    return ['id'=>$post_id,'title'=>(string)$post->post_title,'content'=>wp_strip_all_tags((string)$post->post_content),'excerpt'=>wp_strip_all_tags((string)$post->post_excerpt),'author_id'=>(int)$post->post_author,'author'=>(string)get_the_author_meta('display_name',(int)$post->post_author),'topics'=>is_wp_error($topics)?[]:$topics,'created_at'=>strtotime($post->post_date_gmt.' UTC'),'updated_at'=>strtotime($post->post_modified_gmt.' UTC'),'views'=>(int)$metrics['views'],'comments'=>(int)$metrics['comments'],'favorites'=>(int)$metrics['favorites'],'score'=>(float)$metrics['score']];
}
function jl_meili_sync_forum_post(int $post_id): void{if(!jl_meili_enabled()||get_post_status($post_id)!=='publish')return;jl_meili_request('POST','indexes/'.rawurlencode(jl_meili_index_name()).'/documents',[jl_meili_forum_document($post_id)]);}
function jl_meili_delete_forum_post(int $post_id): void{if(jl_meili_enabled())jl_meili_request('DELETE','indexes/'.rawurlencode(jl_meili_index_name()).'/documents/'.$post_id);}
function jl_meili_search_forum(string $query,int $limit=50,int $offset=0): array|WP_Error
{
    $filter=[];if(!empty($_GET['author_id']))$filter[]='author_id = '.(int)$_GET['author_id'];
    $sort=sanitize_key((string)($_GET['sort']??'relevance'));$sorts=match($sort){'recommended'=>['score:desc'],'newest'=>['created_at:desc'],'comments'=>['comments:desc'],default=>[]};
    $result=jl_meili_request('POST','indexes/'.rawurlencode(jl_meili_index_name()).'/search',['q'=>$query,'limit'=>max(1,min(100,$limit)),'offset'=>max(0,$offset),'filter'=>$filter?:null,'sort'=>$sorts?:null,'attributesToRetrieve'=>['id']]);
    if(is_wp_error($result))return $result;return array_values(array_filter(array_map(static fn($hit):int=>(int)($hit['id']??0),(array)($result['hits']??[]))));
}

add_action('pre_get_posts',static function(WP_Query $query):void{
    if(is_admin()||!$query->is_main_query())return;
    if($query->is_post_type_archive('forum_post')){
        $sort=sanitize_key((string)($_GET['sort']??'recommended'));
        if(in_array($sort,['recommended','hot'],true)){
            global $wpdb;$limit=max(20,(int)get_option('posts_per_page',10)*10);$ids=$wpdb->get_col("SELECT post_id FROM ".jl_db_table('forum_metrics')." ORDER BY score DESC,updated_at DESC LIMIT ".(int)$limit);
            if($ids){$query->set('post__in',array_map('intval',$ids));$query->set('orderby','post__in');}
        }elseif($sort==='unanswered'){$query->set('jl_forum_unanswered',1);$query->set('orderby','date');$query->set('order','DESC');}
    }
    if($query->is_search()&&$query->get('post_type')==='forum_post'&&jl_meili_enabled()){
        $ids=jl_meili_search_forum((string)$query->get('s'),100,0);if(!is_wp_error($ids)){$query->set('post__in',$ids?:[0]);$query->set('orderby','post__in');$query->set('s','');}
    }
},35);

add_filter('posts_where',static function(string $where,WP_Query $query):string{
    if(!is_admin()&&$query->get('jl_forum_unanswered')){
        global $wpdb;
        $where.=' AND '.$wpdb->posts.'.comment_count = 0';
    }
    return $where;
},20,2);

add_filter('jl_theme_settings_schema',static function(array $schema):array{
    $schema['forum_intelligence']=['title'=>'社区搜索与推荐','fields'=>[
        'forum_score_views'=>['label'=>'阅读权重','type'=>'number','default'=>1.2,'min'=>0,'max'=>20,'step'=>0.1],
        'forum_score_comments'=>['label'=>'评论权重','type'=>'number','default'=>4,'min'=>0,'max'=>50,'step'=>0.1],
        'forum_score_favorites'=>['label'=>'收藏权重','type'=>'number','default'=>6,'min'=>0,'max'=>50,'step'=>0.1],
        'forum_score_votes'=>['label'=>'投票权重','type'=>'number','default'=>1.5,'min'=>0,'max'=>20,'step'=>0.1],
        'forum_score_decay'=>['label'=>'时间衰减系数','type'=>'number','default'=>0.08,'min'=>0.01,'max'=>2,'step'=>0.01],
        'meili_enabled'=>['label'=>'启用 Meilisearch','type'=>'checkbox','default'=>false],
        'meili_url'=>['label'=>'Meilisearch 地址','type'=>'url','default'=>'','depends'=>['meili_enabled'=>true]],
        'meili_api_key'=>['label'=>'管理 API Key','type'=>'password','default'=>'','depends'=>['meili_enabled'=>true]],
        'meili_forum_index'=>['label'=>'论坛索引名称','type'=>'text','default'=>'jiuliu_forum','depends'=>['meili_enabled'=>true]],
        'meili_timeout'=>['label'=>'搜索超时','type'=>'number','default'=>5,'min'=>2,'max'=>30,'unit'=>'秒','depends'=>['meili_enabled'=>true]],
    ]];return $schema;
});
