<?php
/** Security hardening, persistent rate limits, and privacy-safe audit events. */

defined('ABSPATH') || exit;

function jl_redact_sensitive_array(array $value): array
{
    $sensitive = '/pass(word)?|secret|token|private|certificate|cookie|authorization|signature|openid|api[_-]?key|card|account/i';
    $walk = static function(mixed $item, string $key = '') use (&$walk, $sensitive): mixed {
        if (preg_match($sensitive, $key)) return '[redacted]';
        if (!is_array($item)) return is_string($item) && strlen($item) > 4000 ? substr($item,0,4000).'…' : $item;
        $out=[];foreach($item as $k=>$v)$out[$k]=$walk($v,(string)$k);return $out;
    };
    return $walk($value);
}

function jl_security_table_exists(string $suffix): bool
{
    global $wpdb; static $cache=[]; if(isset($cache[$suffix]))return $cache[$suffix];
    $table=jl_db_table($suffix);$cache[$suffix]=($wpdb->get_var($wpdb->prepare('SHOW TABLES LIKE %s',$table))===$table);return $cache[$suffix];
}

function jl_security_event(string $type, string $severity = 'info', int $user_id = 0, array $context = []): void
{
    if(!jl_security_table_exists('security_events'))return;
    global $wpdb;
    $severity = in_array($severity,['info','warning','critical'],true)?$severity:'info';
    $wpdb->insert(jl_db_table('security_events'),[
        'event_type'=>sanitize_key($type),'severity'=>$severity,'user_id'=>$user_id,'ip_hash'=>jl_request_ip_hash(),'agent_hash'=>jl_request_agent_hash(),
        'request_path'=>jl_clean_text((string)($_SERVER['REQUEST_URI']??''),255),'context'=>jl_json_encode(jl_redact_sensitive_array($context)),'created_at'=>jl_now_mysql(),
    ],['%s','%s','%d','%s','%s','%s','%s','%s']);
}

/** Returns true when allowed, WP_Error when the persistent window is exceeded. */
function jl_rate_limit_check(string $scope, string $identity, int $limit, int $window_seconds): true|WP_Error
{
    if(!jl_security_table_exists('rate_limits'))return true;
    $limit=max(1,$limit);$window_seconds=max(1,$window_seconds);$scope=sanitize_key($scope);$hash=hash('sha256',$identity);
    $window_start=(int)(floor(time()/$window_seconds)*$window_seconds);$expires=$window_start+$window_seconds;
    global $wpdb;$table=jl_db_table('rate_limits');
    $result=jl_db_transaction(static function()use($wpdb,$table,$scope,$hash,$window_start,$expires,$limit){
        $row=$wpdb->get_row($wpdb->prepare("SELECT * FROM {$table} WHERE scope=%s AND identity_hash=%s AND window_start=%d FOR UPDATE",$scope,$hash,$window_start),ARRAY_A);
        if(!$row){
            $inserted=$wpdb->insert($table,['scope'=>$scope,'identity_hash'=>$hash,'window_start'=>$window_start,'hits'=>1,'expires_at'=>gmdate('Y-m-d H:i:s',$expires)],['%s','%s','%d','%d','%s']);
            if($inserted)return true;
            $row=$wpdb->get_row($wpdb->prepare("SELECT * FROM {$table} WHERE scope=%s AND identity_hash=%s AND window_start=%d FOR UPDATE",$scope,$hash,$window_start),ARRAY_A);
            if(!$row)return new WP_Error('jl_rate_limit_storage','限流状态写入失败。');
        }
        if((int)$row['hits'] >= $limit)return new WP_Error('jl_rate_limited','操作过于频繁，请稍后再试。',['retry_after'=>max(1,$expires-time())]);
        $wpdb->query($wpdb->prepare("UPDATE {$table} SET hits=hits+1 WHERE id=%d",(int)$row['id']));return true;
    });
    if(is_wp_error($result)){ $error_data=$result->get_error_data(); jl_security_event('rate_limit_'.$scope,'warning',get_current_user_id(),['retry_after'=>is_array($error_data)?($error_data['retry_after']??0):0]); }
    return $result;
}

function jl_cleanup_rate_limits(): int
{
    global $wpdb;return (int)$wpdb->query($wpdb->prepare('DELETE FROM '.jl_db_table('rate_limits').' WHERE expires_at<%s',jl_now_mysql()));
}
add_action('jl_hourly_maintenance','jl_cleanup_rate_limits',70);

add_action('wp_login_failed',static function(string $username):void{
    jl_security_event('login_failed','warning',0,['username'=>substr($username,0,80)]);
    jl_rate_limit_check('login',jl_request_ip_hash(),max(3,(int)jl_get_setting('security_login_attempts',10)),max(60,(int)jl_get_setting('security_login_window',900)));
});
add_action('wp_login',static function(string $login,WP_User $user):void{jl_security_event('login_success','info',(int)$user->ID);},20,2);

add_filter('authenticate',static function($user,string $username,string $password){
    if($username===''&&$password==='')return $user;
    $check=jl_rate_limit_check('login_pre',jl_request_ip_hash(),max(3,(int)jl_get_setting('security_login_attempts',10)),max(60,(int)jl_get_setting('security_login_window',900)));
    return is_wp_error($check)?new WP_Error('jl_login_rate_limit',$check->get_error_message()):$user;
},5,3);

add_action('send_headers',static function():void{
    if(headers_sent())return;
    if(jl_value_enabled(jl_get_setting('security_headers_enabled',true))){
        header('X-Content-Type-Options: nosniff');header('Referrer-Policy: strict-origin-when-cross-origin');header('Permissions-Policy: camera=(), microphone=(), geolocation=()');
        if(is_ssl())header('Strict-Transport-Security: max-age=31536000; includeSubDomains');
        $frame=(string)jl_get_setting('security_frame_policy','SAMEORIGIN');if(in_array($frame,['DENY','SAMEORIGIN'],true))header('X-Frame-Options: '.$frame);
    }
    $csp=trim((string)jl_get_setting('security_csp',''));
    if($csp!=='')header((jl_value_enabled(jl_get_setting('security_csp_report_only',true))?'Content-Security-Policy-Report-Only: ':'Content-Security-Policy: ').str_replace(["\r","\n"],'',$csp));
});

add_action('rest_api_init',static function():void{
    register_rest_route('jiuliu/v1','/security/csp-report',[
        'methods'=>'POST','permission_callback'=>'__return_true','callback'=>static function(WP_REST_Request $request){
            $check=jl_rate_limit_check('csp',jl_request_ip_hash(),60,HOUR_IN_SECONDS);if(is_wp_error($check))return new WP_REST_Response(null,204);
            jl_security_event('csp_violation','warning',get_current_user_id(),(array)$request->get_json_params());return new WP_REST_Response(null,204);
        }
    ]);
});

add_filter('upload_mimes',static function(array $mimes):array{
    foreach(['php','phtml','phar','cgi','pl','py','sh','exe','dll','com','bat','cmd','msi','jar'] as $ext)unset($mimes[$ext]);
    return $mimes;
},999);
add_filter('wp_check_filetype_and_ext',static function(array $data,string $file,string $filename,array $mimes,string|false $real_mime):array{
    $dangerous='/\.(php\d*|phtml|phar|cgi|pl|py|sh|exe|dll|com|bat|cmd|msi|jar)(\.|$)/i';
    if(preg_match($dangerous,$filename)){jl_security_event('dangerous_upload','critical',get_current_user_id(),['filename'=>$filename]);return ['ext'=>false,'type'=>false,'proper_filename'=>false];}
    return $data;
},999,5);

add_filter('jl_theme_settings_schema',static function(array $schema):array{
    $schema['security_center']=['title'=>'安全中心','fields'=>[
        'security_headers_enabled'=>['label'=>'启用安全响应头','type'=>'checkbox','default'=>true],
        'security_frame_policy'=>['label'=>'页面嵌入策略','type'=>'select','default'=>'SAMEORIGIN','options'=>['SAMEORIGIN'=>'仅同源','DENY'=>'禁止嵌入',''=>'不设置']],
        'security_login_attempts'=>['label'=>'登录窗口最大尝试次数','type'=>'number','default'=>10,'min'=>3,'max'=>100],
        'security_login_window'=>['label'=>'登录限制窗口','type'=>'number','default'=>900,'min'=>60,'max'=>86400,'unit'=>'秒'],
        'security_csp'=>['label'=>'Content Security Policy','type'=>'textarea','default'=>"default-src 'self'; img-src 'self' data: https:; style-src 'self' 'unsafe-inline'; script-src 'self' 'unsafe-inline'; connect-src 'self' https:; frame-ancestors 'self'; report-uri /wp-json/jiuliu/v1/security/csp-report"],
        'security_csp_report_only'=>['label'=>'CSP 仅报告模式','type'=>'checkbox','default'=>true],
        'security_event_retention_days'=>['label'=>'安全日志保留天数','type'=>'number','default'=>90,'min'=>7,'max'=>730,'unit'=>'天'],
    ]];return $schema;
});

add_action('jl_daily_maintenance',static function():void{
    global $wpdb;$days=max(7,(int)jl_get_setting('security_event_retention_days',90));$wpdb->query($wpdb->prepare('DELETE FROM '.jl_db_table('security_events').' WHERE created_at<%s',gmdate('Y-m-d H:i:s',time()-$days*DAY_IN_SECONDS)));
},80);
