<?php
/** OAuth 2.0 / OpenID Connect social login and account binding. */

defined('ABSPATH') || exit;

function jl_base64url_encode(string $data): string { return rtrim(strtr(base64_encode($data), '+/', '-_'), '='); }
function jl_base64url_decode(string $data): string|false { return base64_decode(strtr($data . str_repeat('=', (4 - strlen($data)%4)%4), '-_', '+/'), true); }

function jl_social_providers(): array
{
    $providers = [
        'google'=>['label'=>'Google','auth'=>'https://accounts.google.com/o/oauth2/v2/auth','token'=>'https://oauth2.googleapis.com/token','user'=>'https://openidconnect.googleapis.com/v1/userinfo','scope'=>'openid email profile','id'=>'sub','name'=>'name','email'=>'email','avatar'=>'picture','pkce'=>true],
        'microsoft'=>['label'=>'Microsoft','auth'=>'https://login.microsoftonline.com/common/oauth2/v2.0/authorize','token'=>'https://login.microsoftonline.com/common/oauth2/v2.0/token','user'=>'https://graph.microsoft.com/oidc/userinfo','scope'=>'openid email profile User.Read','id'=>'sub','name'=>'name','email'=>'email','avatar'=>'picture','pkce'=>true],
        'facebook'=>['label'=>'Facebook','auth'=>'https://www.facebook.com/v23.0/dialog/oauth','token'=>'https://graph.facebook.com/v23.0/oauth/access_token','user'=>'https://graph.facebook.com/v23.0/me?fields=id,name,email,picture.type(large)','scope'=>'email,public_profile','id'=>'id','name'=>'name','email'=>'email','avatar'=>'picture.data.url'],
        'github'=>['label'=>'GitHub','auth'=>'https://github.com/login/oauth/authorize','token'=>'https://github.com/login/oauth/access_token','user'=>'https://api.github.com/user','scope'=>'read:user user:email','id'=>'id','name'=>'name','email'=>'email','avatar'=>'avatar_url'],
        'gitee'=>['label'=>'Gitee','auth'=>'https://gitee.com/oauth/authorize','token'=>'https://gitee.com/oauth/token','user'=>'https://gitee.com/api/v5/user','scope'=>'user_info emails','id'=>'id','name'=>'name','email'=>'email','avatar'=>'avatar_url'],
        'twitter'=>['label'=>'Twitter / X','auth'=>'https://twitter.com/i/oauth2/authorize','token'=>'https://api.x.com/2/oauth2/token','user'=>'https://api.x.com/2/users/me?user.fields=profile_image_url,name,username','scope'=>'users.read tweet.read offline.access','id'=>'data.id','name'=>'data.name','email'=>'','avatar'=>'data.profile_image_url','pkce'=>true],
        'apple'=>['label'=>'Apple','auth'=>'https://appleid.apple.com/auth/authorize','token'=>'https://appleid.apple.com/auth/token','scope'=>'name email','id'=>'sub','name'=>'name','email'=>'email','avatar'=>'','apple'=>true],
        'qq'=>['label'=>'QQ','auth'=>'https://graph.qq.com/oauth2.0/authorize','token'=>'https://graph.qq.com/oauth2.0/token','scope'=>'get_user_info','qq'=>true],
        'wechat'=>['label'=>'微信开放平台','auth'=>'https://open.weixin.qq.com/connect/qrconnect','token'=>'https://api.weixin.qq.com/sns/oauth2/access_token','user'=>'https://api.weixin.qq.com/sns/userinfo','scope'=>'snsapi_login','id'=>'unionid','name'=>'nickname','email'=>'','avatar'=>'headimgurl','wechat'=>true],
        'weibo'=>['label'=>'微博','auth'=>'https://api.weibo.com/oauth2/authorize','token'=>'https://api.weibo.com/oauth2/access_token','user'=>'https://api.weibo.com/2/users/show.json','scope'=>'email','id'=>'idstr','name'=>'screen_name','email'=>'','avatar'=>'avatar_large','weibo'=>true],
        'baidu'=>['label'=>'百度','auth'=>'https://openapi.baidu.com/oauth/2.0/authorize','token'=>'https://openapi.baidu.com/oauth/2.0/token','user'=>'https://openapi.baidu.com/rest/2.0/passport/users/getInfo','scope'=>'basic','id'=>'userid','name'=>'username','email'=>'secureemail','avatar'=>'portrait','baidu'=>true],
        'alipay'=>['label'=>'支付宝','auth'=>'https://openauth.alipay.com/oauth2/publicAppAuthorize.htm','token'=>'https://openapi.alipay.com/gateway.do','scope'=>'auth_user','id'=>'user_id','name'=>'nick_name','email'=>'email','avatar'=>'avatar','alipay'=>true],
        'custom'=>['label'=>'自定义 OAuth2 / 聚合登录','auth'=>'','token'=>'','user'=>'','scope'=>'openid profile email','id'=>'id','name'=>'name','email'=>'email','avatar'=>'avatar','pkce'=>true,'custom'=>true],
    ];
    return apply_filters('jl_social_providers', $providers);
}

function jl_social_provider_config(string $provider): array|WP_Error
{
    $all=jl_social_providers();if(!isset($all[$provider]))return new WP_Error('jl_social_provider','未知的社交登录方式。');$cfg=$all[$provider];
    if(!jl_value_enabled(jl_get_setting('social_'.$provider.'_enabled',false)))return new WP_Error('jl_social_disabled','该社交登录方式未启用。');
    if(!empty($cfg['custom'])){
        $cfg['auth']=(string)jl_get_setting('social_custom_auth_url','');$cfg['token']=(string)jl_get_setting('social_custom_token_url','');$cfg['user']=(string)jl_get_setting('social_custom_user_url','');$cfg['scope']=(string)jl_get_setting('social_custom_scope','openid profile email');
        foreach(['id','name','email','avatar'] as $field)$cfg[$field]=(string)jl_get_setting('social_custom_'.$field.'_field',$cfg[$field]);
    }
    $cfg['client_id']=trim((string)jl_get_setting('social_'.$provider.'_client_id',''));
    $cfg['client_secret']=trim((string)jl_get_setting('social_'.$provider.'_client_secret',''));
    if($cfg['client_id']===''||($cfg['client_secret']===''&&!in_array($provider,['apple','alipay'],true)))return new WP_Error('jl_social_config',$cfg['label'].' 登录凭证未配置。');
    if($provider==='alipay'&&(trim((string)jl_get_setting('social_alipay_private_key',''))===''||trim((string)jl_get_setting('social_alipay_public_key',''))===''))return new WP_Error('jl_social_config','支付宝登录应用私钥或支付宝公钥未配置。');
    return $cfg;
}

function jl_social_callback_url(string $provider): string { return add_query_arg('jl_social_callback',$provider,home_url('/')); }

function jl_social_begin_url(string $provider,string $return_url=''): string
{
    return add_query_arg(['jl_social_login'=>$provider,'return'=>$return_url ?: jl_current_url()],home_url('/'));
}

function jl_social_state_create(string $provider,string $return_url): array
{
    $state=substr(jl_random_token(24),0,48);$verifier=substr(jl_random_token(48),0,96);$nonce=substr(jl_random_token(18),0,36);
    set_transient('jl_social_state_'.$state,['provider'=>$provider,'return'=>wp_validate_redirect($return_url,home_url('/user/')),'verifier'=>$verifier,'nonce'=>$nonce,'user_id'=>get_current_user_id(),'created'=>time()],10*MINUTE_IN_SECONDS);
    return ['state'=>$state,'verifier'=>$verifier,'challenge'=>jl_base64url_encode(hash('sha256',$verifier,true)),'nonce'=>$nonce];
}

function jl_social_state_consume(string $state,string $provider): array|WP_Error
{
    $key='jl_social_state_'.$state;$data=get_transient($key);delete_transient($key);
    if(!is_array($data)||($data['provider']??'')!==$provider||time()-(int)($data['created']??0)>600)return new WP_Error('jl_social_state','登录状态已过期或无效。');
    return $data;
}

function jl_social_authorization_url(string $provider,string $return_url=''): string|WP_Error
{
    $cfg=jl_social_provider_config($provider);if(is_wp_error($cfg))return $cfg;$state=jl_social_state_create($provider,$return_url ?: home_url('/user/'));$redirect=jl_social_callback_url($provider);
    if(!empty($cfg['apple'])){
        $params=['client_id'=>$cfg['client_id'],'redirect_uri'=>$redirect,'response_type'=>'code id_token','response_mode'=>'form_post','scope'=>$cfg['scope'],'state'=>$state['state'],'nonce'=>$state['nonce']];
    }elseif(!empty($cfg['wechat'])){
        $params=['appid'=>$cfg['client_id'],'redirect_uri'=>$redirect,'response_type'=>'code','scope'=>$cfg['scope'],'state'=>$state['state']];
    }elseif(!empty($cfg['alipay'])){
        $params=['app_id'=>$cfg['client_id'],'scope'=>$cfg['scope'],'redirect_uri'=>$redirect,'state'=>$state['state']];
    }else{
        $params=['client_id'=>$cfg['client_id'],'redirect_uri'=>$redirect,'response_type'=>'code','scope'=>$cfg['scope'],'state'=>$state['state']];
        if(!empty($cfg['pkce'])){$params['code_challenge']=$state['challenge'];$params['code_challenge_method']='S256';}
        if(in_array($provider,['google','microsoft'],true))$params['nonce']=$state['nonce'];
    }
    return (string)$cfg['auth'].(str_contains((string)$cfg['auth'],'?')?'&':'?').http_build_query($params,'','&',PHP_QUERY_RFC3986).($provider==='wechat'?'#wechat_redirect':'');
}

function jl_array_path(array $data,string $path,mixed $default=''):mixed
{
    if($path==='')return $default;foreach(explode('.',$path) as $key){if(!is_array($data)||!array_key_exists($key,$data))return $default;$data=$data[$key];}return $data;
}

function jl_social_token_request(string $provider,array $cfg,string $code,array $state):array|WP_Error
{
    $redirect=jl_social_callback_url($provider);
    if(!empty($cfg['apple']))$secret=jl_apple_client_secret($cfg);else $secret=$cfg['client_secret'];if(is_wp_error($secret))return $secret;
    if(!empty($cfg['wechat'])){
        $url=add_query_arg(['appid'=>$cfg['client_id'],'secret'=>$cfg['client_secret'],'code'=>$code,'grant_type'=>'authorization_code'],$cfg['token']);$r=jl_http_json('GET',$url);return is_wp_error($r)?$r:$r['data'];
    }
    if(!empty($cfg['alipay']))return jl_alipay_social_token($cfg,$code);
    $body=['grant_type'=>'authorization_code','code'=>$code,'redirect_uri'=>$redirect,'client_id'=>$cfg['client_id'],'client_secret'=>$secret];if(!empty($cfg['pkce']))$body['code_verifier']=(string)$state['verifier'];
    $headers=['Accept'=>'application/json','Content-Type'=>'application/x-www-form-urlencoded'];if($provider==='twitter'){$headers['Authorization']='Basic '.base64_encode($cfg['client_id'].':'.$cfg['client_secret']);unset($body['client_secret']);}
    $r=wp_remote_post($cfg['token'],['timeout'=>20,'headers'=>$headers,'body'=>http_build_query($body,'','&',PHP_QUERY_RFC3986)]);if(is_wp_error($r))return $r;$raw=(string)wp_remote_retrieve_body($r);$data=json_decode($raw,true);if(!is_array($data)){parse_str($raw,$data);}if((int)wp_remote_retrieve_response_code($r)<200||(int)wp_remote_retrieve_response_code($r)>=300||!is_array($data)||empty($data['access_token']))return new WP_Error('jl_social_token',(string)($data['error_description']??$data['error']??'社交登录令牌获取失败。'));return $data;
}

function jl_social_profile_request(string $provider,array $cfg,array $token,array $state=[]):array|WP_Error
{
    if(!empty($cfg['apple'])){
        $claims=jl_jwt_claims((string)($token['id_token']??''),'https://appleid.apple.com/auth/keys','https://appleid.apple.com',$cfg['client_id']);if(is_wp_error($claims))return $claims;
        if(!empty($state['nonce'])&&!hash_equals((string)$state['nonce'],(string)($claims['nonce']??'')))return new WP_Error('jl_social_nonce','Apple 身份令牌 nonce 校验失败。');
        return ['sub'=>(string)($claims['sub']??''),'email'=>(string)($claims['email']??''),'email_verified'=>in_array((string)($claims['email_verified']??''),['true','1'],true)||($claims['email_verified']??false)===true,'name'=>'Apple 用户'];
    }
    if(!empty($cfg['qq']))return jl_qq_profile($cfg,$token);
    if(!empty($cfg['wechat'])){
        $url=add_query_arg(['access_token'=>$token['access_token'],'openid'=>$token['openid'],'lang'=>'zh_CN'],$cfg['user']);$r=jl_http_json('GET',$url);return is_wp_error($r)?$r:$r['data'];
    }
    if(!empty($cfg['weibo'])){
        $url=add_query_arg(['access_token'=>$token['access_token'],'uid'=>$token['uid']??''],$cfg['user']);$r=jl_http_json('GET',$url);return is_wp_error($r)?$r:$r['data'];
    }
    if(!empty($cfg['baidu'])){
        $url=add_query_arg(['access_token'=>$token['access_token']],$cfg['user']);$r=jl_http_json('GET',$url);$data=is_wp_error($r)?$r:$r['data'];if(is_array($data)&&!empty($data['portrait']))$data['portrait']='https://himg.bdimg.com/sys/portrait/item/'.rawurlencode((string)$data['portrait']);return $data;
    }
    if(!empty($cfg['alipay']))return jl_alipay_social_profile($cfg,(string)$token['access_token']);
    $headers=['Authorization'=>'Bearer '.$token['access_token'],'Accept'=>'application/json','User-Agent'=>'JiuliuOpenTheme/'.JL_THEME_VERSION];$r=jl_http_json('GET',$cfg['user'],$headers);if(is_wp_error($r))return $r;$profile=$r['data'];
    if($provider==='github'&&empty($profile['email'])){$er=jl_http_json('GET','https://api.github.com/user/emails',$headers);if(!is_wp_error($er))foreach((array)$er['data'] as $email)if(!empty($email['primary'])&&!empty($email['verified'])){$profile['email']=$email['email'];$profile['email_verified']=true;break;}}
    return $profile;
}

function jl_social_normalize_identity(string $provider,array $cfg,array $profile,array $token):array|WP_Error
{
    $id=(string)jl_array_path($profile,(string)$cfg['id'],'');if($provider==='wechat'&&$id==='')$id=(string)($profile['openid']??'');if($id==='')return new WP_Error('jl_social_identity','登录渠道没有返回稳定的用户标识。');
    $verified = in_array($profile['email_verified'] ?? false, [true, 1, '1', 'true'], true);
    return ['provider'=>$provider,'provider_user_id'=>$id,'email'=>sanitize_email((string)jl_array_path($profile,(string)$cfg['email'],'')),'email_verified'=>$verified,'name'=>jl_clean_text((string)jl_array_path($profile,(string)$cfg['name'],$cfg['label'].' 用户'),191),'avatar'=>esc_url_raw((string)jl_array_path($profile,(string)$cfg['avatar'],'')),'access_token'=>(string)($token['access_token']??''),'refresh_token'=>(string)($token['refresh_token']??''),'expires_in'=>(int)($token['expires_in']??0),'profile'=>$profile];
}

function jl_social_find_account(string $provider,string $provider_user_id):?array
{
    global $wpdb;$row=$wpdb->get_row($wpdb->prepare('SELECT * FROM '.jl_db_table('social_accounts').' WHERE provider=%s AND provider_user_id=%s LIMIT 1',$provider,$provider_user_id),ARRAY_A);return is_array($row)?$row:null;
}

function jl_social_upsert_account(int $user_id,array $identity):true|WP_Error
{
    global $wpdb;$table=jl_db_table('social_accounts');$existing=jl_social_find_account($identity['provider'],$identity['provider_user_id']);if($existing&&(int)$existing['user_id']!==$user_id)return new WP_Error('jl_social_conflict','该社交账号已经绑定其他用户。');
    $data=['user_id'=>$user_id,'provider'=>$identity['provider'],'provider_user_id'=>$identity['provider_user_id'],'email'=>$identity['email'],'display_name'=>$identity['name'],'avatar_url'=>$identity['avatar'],'access_token_enc'=>jl_encrypt_secret($identity['access_token'],'social-'.$identity['provider']),'refresh_token_enc'=>jl_encrypt_secret($identity['refresh_token'],'social-'.$identity['provider']),'token_expires_at'=>$identity['expires_in']>0?gmdate('Y-m-d H:i:s',time()+$identity['expires_in']):null,'profile'=>jl_json_encode($identity['profile']),'updated_at'=>jl_now_mysql()];
    if($existing)$ok=$wpdb->update($table,$data,['id'=>(int)$existing['id']]);else{$data['created_at']=jl_now_mysql();$ok=$wpdb->insert($table,$data);}return $ok===false?new WP_Error('jl_social_save','社交账号绑定保存失败。'):true;
}

function jl_social_create_username(string $provider,string $provider_user_id,string $name):string
{
    $base=sanitize_user($name,true);if($base==='')$base=$provider.'_'.substr(hash('sha256',$provider_user_id),0,10);$candidate=$base;$i=1;while(username_exists($candidate)){$candidate=substr($base,0,48).'_'.$i++;}return $candidate;
}

function jl_social_accept_identity(array $identity,array $state):int|WP_Error
{
    $existing=jl_social_find_account($identity['provider'],$identity['provider_user_id']);
    $state_user=(int)($state['user_id']??0);
    if($state_user>0&&get_userdata($state_user)){
        if($existing&&(int)$existing['user_id']!==$state_user)return new WP_Error('jl_social_conflict','该社交账号已经绑定其他用户，不能切换或覆盖绑定。');
        $saved=jl_social_upsert_account($state_user,$identity);return is_wp_error($saved)?$saved:$state_user;
    }
    if($existing)return (int)$existing['user_id'];
    $email_user=$identity['email']!==''?get_user_by('email',$identity['email']):false;
    if($email_user&&!empty($identity['email_verified'])&&jl_value_enabled(jl_get_setting('social_auto_link_verified_email',false))){$saved=jl_social_upsert_account((int)$email_user->ID,$identity);return is_wp_error($saved)?$saved:(int)$email_user->ID;}
    if(!jl_value_enabled(jl_get_setting('social_allow_registration',true)))return new WP_Error('jl_social_registration_closed','社交账号注册已关闭，请先登录现有账号后绑定。');
    $email=$identity['email'];if($email===''||email_exists($email))$email=$identity['provider'].'_'.substr(hash('sha256',$identity['provider_user_id']),0,16).'@noemail.invalid';
    $user_id=wp_insert_user(['user_login'=>jl_social_create_username($identity['provider'],$identity['provider_user_id'],$identity['name']),'user_pass'=>wp_generate_password(32,true,true),'user_email'=>$email,'display_name'=>$identity['name'],'role'=>get_option('default_role','subscriber')]);if(is_wp_error($user_id))return $user_id;
    if($identity['avatar']!=='')update_user_meta((int)$user_id,'jl_social_avatar',$identity['avatar']);$saved=jl_social_upsert_account((int)$user_id,$identity);return is_wp_error($saved)?$saved:(int)$user_id;
}

function jl_social_complete_callback(string $provider,array $request):array|WP_Error
{
    $state=jl_social_state_consume((string)($request['state']??''),$provider);if(is_wp_error($state))return $state;if(!empty($request['error']))return new WP_Error('jl_social_denied',jl_clean_text((string)($request['error_description']??$request['error']),200));
    $cfg=jl_social_provider_config($provider);if(is_wp_error($cfg))return $cfg;$code=(string)($request['code']??'');if($code==='')return new WP_Error('jl_social_code','登录回调缺少授权码。');
    $token=jl_social_token_request($provider,$cfg,$code,$state);if(is_wp_error($token))return $token;$profile=jl_social_profile_request($provider,$cfg,$token,$state);if(is_wp_error($profile))return $profile;$identity=jl_social_normalize_identity($provider,$cfg,$profile,$token);if(is_wp_error($identity))return $identity;$user_id=jl_social_accept_identity($identity,$state);if(is_wp_error($user_id))return $user_id;
    $binding=(int)($state['user_id']??0)>0;
    if(!$binding){$user=get_userdata($user_id);wp_set_current_user($user_id);wp_set_auth_cookie($user_id,true,is_ssl());if($user)do_action('wp_login',$user->user_login,$user);do_action('jl_social_login',$user_id,$provider,$identity);}else{do_action('jl_social_account_bound',$user_id,$provider,$identity);}
    return ['user_id'=>$user_id,'bound'=>$binding,'return'=>$state['return']??home_url('/user/')];
}

add_action('template_redirect', static function():void {
    if(!empty($_GET['jl_social_login'])){$provider=sanitize_key((string)$_GET['jl_social_login']);$url=jl_social_authorization_url($provider,(string)($_GET['return']??home_url('/user/')));if(is_wp_error($url))wp_die(esc_html($url->get_error_message()),'社交登录错误',['response'=>400]);wp_redirect($url);exit;}
    if(!empty($_GET['jl_social_callback'])||!empty($_POST['state'])){$provider=sanitize_key((string)($_GET['jl_social_callback']??''));if($provider===''){ $saved=get_transient('jl_social_state_'.(string)($_POST['state']??'')); if(is_array($saved))$provider=sanitize_key((string)($saved['provider']??'')); }$result=jl_social_complete_callback($provider,array_merge(wp_unslash($_GET),wp_unslash($_POST)));if(is_wp_error($result))wp_die(esc_html($result->get_error_message()),'社交登录失败',['response'=>400]);wp_safe_redirect((string)$result['return']);exit;}
});

function jl_social_login_buttons_shortcode():string
{
    $buttons=[];foreach(jl_social_providers() as $provider=>$cfg){if(!jl_value_enabled(jl_get_setting('social_'.$provider.'_enabled',false)))continue;$buttons[]='<a class="jl-button jl-social-login jl-social-'.$provider.'" href="'.esc_url(jl_social_begin_url($provider,jl_current_url())).'">'.esc_html($cfg['label']).'</a>';}
    return $buttons?'<div class="jl-social-login-list">'.implode('',$buttons).'</div>':'<p class="jl-muted">管理员尚未启用社交登录。</p>';
}
add_shortcode('jl_social_login','jl_social_login_buttons_shortcode');

function jl_get_user_social_accounts(int $user_id):array
{
    global $wpdb;return (array)$wpdb->get_results($wpdb->prepare('SELECT id,provider,provider_user_id,email,display_name,avatar_url,created_at,updated_at FROM '.jl_db_table('social_accounts').' WHERE user_id=%d ORDER BY id ASC',$user_id),ARRAY_A);
}

add_action('wp_ajax_jl_unbind_social', static function():void {
    jl_verify_ajax_nonce();jl_require_login_json();global $wpdb;$provider=sanitize_key((string)($_POST['provider']??''));$count=(int)$wpdb->get_var($wpdb->prepare('SELECT COUNT(*) FROM '.jl_db_table('social_accounts').' WHERE user_id=%d',get_current_user_id()));$user=get_userdata(get_current_user_id());if($count<=1&&$user&&str_ends_with((string)$user->user_email,'@noemail.invalid'))wp_send_json_error(['message'=>'请先绑定邮箱或设置可用密码，再解绑最后一个登录方式。'],400);$wpdb->delete(jl_db_table('social_accounts'),['user_id'=>get_current_user_id(),'provider'=>$provider]);wp_send_json_success(['message'=>'已解绑。']);
});

function jl_apple_client_secret(array $cfg):string|WP_Error
{
    $team=trim((string)jl_get_setting('social_apple_team_id',''));$kid=trim((string)jl_get_setting('social_apple_key_id',''));$key=(string)jl_get_setting('social_apple_private_key','');if($team===''||$kid===''||trim($key)==='')return new WP_Error('jl_apple_config','Apple Team ID、Key ID 或私钥未配置。');
    $now=time();$header=jl_base64url_encode(wp_json_encode(['alg'=>'ES256','kid'=>$kid]));$payload=jl_base64url_encode(wp_json_encode(['iss'=>$team,'iat'=>$now,'exp'=>$now+300,'aud'=>'https://appleid.apple.com','sub'=>$cfg['client_id']]));$input=$header.'.'.$payload;if(!openssl_sign($input,$der,$key,OPENSSL_ALGO_SHA256))return new WP_Error('jl_apple_sign','Apple Client Secret 签名失败。');$raw=jl_ecdsa_der_to_raw($der,32);return $raw===false?new WP_Error('jl_apple_sign','Apple ECDSA 签名格式转换失败。'):$input.'.'.jl_base64url_encode($raw);
}
function jl_ecdsa_der_to_raw(string $der,int $partLength):string|false
{
    $pos=0;if(ord($der[$pos++])!==0x30)return false;$len=ord($der[$pos++]);if($len&0x80){$n=$len&0x7f;$len=0;while($n--)$len=($len<<8)|ord($der[$pos++]);}if(ord($der[$pos++])!==0x02)return false;$rlen=ord($der[$pos++]);$r=substr($der,$pos,$rlen);$pos+=$rlen;if(ord($der[$pos++])!==0x02)return false;$slen=ord($der[$pos++]);$s=substr($der,$pos,$slen);$r=ltrim($r,"\0");$s=ltrim($s,"\0");return str_pad($r,$partLength,"\0",STR_PAD_LEFT).str_pad($s,$partLength,"\0",STR_PAD_LEFT);
}

function jl_jwt_claims(string $jwt,string $jwks_url,string $issuer,string $audience):array|WP_Error
{
    $parts=explode('.',$jwt);if(count($parts)!==3)return new WP_Error('jl_jwt','身份令牌格式无效。');$header=json_decode(jl_base64url_decode($parts[0])?:'',true);$claims=json_decode(jl_base64url_decode($parts[1])?:'',true);if(!is_array($header)||!is_array($claims))return new WP_Error('jl_jwt','身份令牌无法解析。');
    if(($claims['iss']??'')!==$issuer||($claims['aud']??'')!==$audience||(int)($claims['exp']??0)<time()-30)return new WP_Error('jl_jwt_claims','身份令牌声明无效。');$r=jl_http_json('GET',$jwks_url);if(is_wp_error($r))return $r;$jwk=null;foreach((array)($r['data']['keys']??[]) as $key)if(($key['kid']??'')===($header['kid']??'')){$jwk=$key;break;}if(!$jwk)return new WP_Error('jl_jwt_key','找不到身份令牌签名密钥。');$pem=jl_rsa_jwk_to_pem((string)$jwk['n'],(string)$jwk['e']);if($pem===''||openssl_verify($parts[0].'.'.$parts[1],jl_base64url_decode($parts[2])?:'',$pem,OPENSSL_ALGO_SHA256)!==1)return new WP_Error('jl_jwt_signature','身份令牌签名无效。');return $claims;
}
function jl_asn1_len(int $length):string { if($length<128)return chr($length);$temp='';while($length>0){$temp=chr($length&0xff).$temp;$length>>=8;}return chr(0x80|strlen($temp)).$temp; }
function jl_asn1_int(string $bytes):string { if((ord($bytes[0])&0x80)!==0)$bytes="\0".$bytes;return "\x02".jl_asn1_len(strlen($bytes)).$bytes; }
function jl_rsa_jwk_to_pem(string $n,string $e):string
{
    $mod=jl_base64url_decode($n);$exp=jl_base64url_decode($e);if(!is_string($mod)||!is_string($exp)||$mod===''||$exp==='')return '';$rsa=jl_asn1_int($mod).jl_asn1_int($exp);$rsa="\x30".jl_asn1_len(strlen($rsa)).$rsa;$bit="\x00".$rsa;$bit="\x03".jl_asn1_len(strlen($bit)).$bit;$oid=hex2bin('300d06092a864886f70d0101010500');$seq=$oid.$bit;$seq="\x30".jl_asn1_len(strlen($seq)).$seq;return "-----BEGIN PUBLIC KEY-----\n".chunk_split(base64_encode($seq),64,"\n")."-----END PUBLIC KEY-----\n";
}

function jl_qq_profile(array $cfg,array $token):array|WP_Error
{
    $r=wp_remote_get(add_query_arg('access_token',$token['access_token'],'https://graph.qq.com/oauth2.0/me'),['timeout'=>20]);if(is_wp_error($r))return $r;$raw=(string)wp_remote_retrieve_body($r);preg_match('/\{.*\}/s',$raw,$m);$openid=json_decode($m[0]??'',true);if(empty($openid['openid']))return new WP_Error('jl_qq_openid','QQ OpenID 获取失败。');$url=add_query_arg(['access_token'=>$token['access_token'],'oauth_consumer_key'=>$cfg['client_id'],'openid'=>$openid['openid']],'https://graph.qq.com/user/get_user_info');$u=jl_http_json('GET',$url);if(is_wp_error($u))return $u;return array_merge($u['data'],['openid'=>$openid['openid']]);
}
function jl_alipay_social_response(string $raw,string $response_key):array|WP_Error
{
    $decoded=json_decode($raw,true);$response=(array)($decoded[$response_key]??[]);if(!$response)return new WP_Error('jl_alipay_login_response','支付宝登录响应无法解析。');
    $public=(string)jl_get_setting('social_alipay_public_key','');$signature=(string)($decoded['sign']??'');$source=jl_json_object_source($raw,$response_key);
    if($public===''||$signature===''||$source===''||!jl_alipay_verify_content($source,$signature,$public))return new WP_Error('jl_alipay_login_signature','支付宝登录响应签名验证失败。');
    if(($response['code']??'10000')!=='10000')return new WP_Error('jl_alipay_login_api',(string)($response['sub_msg']??$response['msg']??'支付宝登录接口失败。'));
    return $response;
}
function jl_alipay_social_token(array $cfg,string $code):array|WP_Error
{
    $params=['app_id'=>$cfg['client_id'],'method'=>'alipay.system.oauth.token','format'=>'JSON','charset'=>'utf-8','sign_type'=>'RSA2','timestamp'=>current_time('Y-m-d H:i:s'),'version'=>'1.0','grant_type'=>'authorization_code','code'=>$code];$sign=jl_alipay_sign($params,(string)jl_get_setting('social_alipay_private_key',''));if(is_wp_error($sign))return $sign;$params['sign']=$sign;$r=wp_remote_post($cfg['token'],['timeout'=>20,'body'=>$params]);if(is_wp_error($r))return $r;$x=jl_alipay_social_response((string)wp_remote_retrieve_body($r),'alipay_system_oauth_token_response');return is_wp_error($x)||empty($x['access_token'])?(is_wp_error($x)?$x:new WP_Error('jl_alipay_login_token','支付宝登录令牌获取失败。')):$x;
}
function jl_alipay_social_profile(array $cfg,string $access_token):array|WP_Error
{
    $params=['app_id'=>$cfg['client_id'],'method'=>'alipay.user.info.share','format'=>'JSON','charset'=>'utf-8','sign_type'=>'RSA2','timestamp'=>current_time('Y-m-d H:i:s'),'version'=>'1.0','auth_token'=>$access_token];$sign=jl_alipay_sign($params,(string)jl_get_setting('social_alipay_private_key',''));if(is_wp_error($sign))return $sign;$params['sign']=$sign;$r=wp_remote_post($cfg['token'],['timeout'=>20,'body'=>$params]);if(is_wp_error($r))return $r;$x=jl_alipay_social_response((string)wp_remote_retrieve_body($r),'alipay_user_info_share_response');return is_wp_error($x)||empty($x['user_id'])?(is_wp_error($x)?$x:new WP_Error('jl_alipay_login_profile','支付宝用户信息获取失败。')):$x;
}


function jl_social_configuration_status():array
{
    $result=[];foreach(jl_social_providers() as $key=>$provider){$enabled=jl_value_enabled(jl_get_setting('social_'.$key.'_enabled',false));$client=trim((string)jl_get_setting('social_'.$key.'_client_id',''));$secret=trim((string)jl_get_setting('social_'.$key.'_client_secret',''));$configured=$client!==''&&($key==='apple'||$secret!=='');if($key==='apple')$configured=$configured&&trim((string)jl_get_setting('social_apple_team_id',''))!==''&&trim((string)jl_get_setting('social_apple_key_id',''))!==''&&trim((string)jl_get_setting('social_apple_private_key',''))!=='';if($key==='alipay')$configured=$client!==''&&trim((string)jl_get_setting('social_alipay_private_key',''))!==''&&trim((string)jl_get_setting('social_alipay_public_key',''))!=='';if($key==='custom')$configured=$configured&&filter_var((string)jl_get_setting('social_custom_auth_url',''),FILTER_VALIDATE_URL)&&filter_var((string)jl_get_setting('social_custom_token_url',''),FILTER_VALIDATE_URL)&&filter_var((string)jl_get_setting('social_custom_user_url',''),FILTER_VALIDATE_URL);$result[$key]=['label'=>$provider['label'],'enabled'=>$enabled,'configured'=>(bool)$configured,'callback'=>jl_social_callback_url($key)];}return $result;
}
add_action('admin_menu',static function():void{add_submenu_page('jiuliu-business','社交登录','社交登录','manage_options','jiuliu-social-login','jl_render_social_login_admin');},22);
function jl_render_social_login_admin():void
{
    if(!current_user_can('manage_options'))return;global $wpdb;$status=jl_social_configuration_status();$counts=$wpdb->get_results('SELECT provider,COUNT(*) total FROM '.jl_db_table('social_accounts').' GROUP BY provider',OBJECT_K);echo '<div class="wrap"><h1>九流社交登录</h1><p>请把对应回调地址逐项填写到各平台开发者后台。启用前必须确认应用域名、隐私政策、回调域名和凭证均已审核通过。</p><table class="widefat striped"><thead><tr><th>平台</th><th>启用</th><th>配置</th><th>已绑定</th><th>回调地址</th></tr></thead><tbody>';foreach($status as $key=>$row){echo '<tr><td>'.esc_html($row['label']).'</td><td>'.($row['enabled']?'是':'否').'</td><td>'.($row['configured']?'完整':'缺失').'</td><td>'.(int)($counts[$key]->total??0).'</td><td><code>'.esc_html($row['callback']).'</code></td></tr>';}echo '</tbody></table><p><a class="button button-primary" href="'.esc_url(admin_url('themes.php?page=jiuliu-theme-settings')).'">前往主题设置填写凭证</a></p></div>';
}

add_filter('jl_theme_settings_schema', static function(array $schema):array {
    $fields=[
        'social_allow_registration'=>['label'=>'允许社交账号创建新用户','type'=>'checkbox','default'=>true],
        'social_auto_link_verified_email'=>['label'=>'按已验证邮箱自动绑定现有用户','type'=>'checkbox','default'=>false,'description'=>'存在账号接管风险，默认关闭。建议用户先登录后手动绑定。'],
    ];
    foreach(jl_social_providers() as $key=>$provider){$fields['social_'.$key.'_enabled']=['label'=>'启用 '.$provider['label'],'type'=>'checkbox','default'=>false];$fields['social_'.$key.'_client_id']=['label'=>$provider['label'].' Client ID / AppID','type'=>'text','default'=>'','depends'=>['social_'.$key.'_enabled'=>true]];$fields['social_'.$key.'_client_secret']=['label'=>$provider['label'].' Client Secret / AppSecret','type'=>'password','default'=>'','depends'=>['social_'.$key.'_enabled'=>true]];}
    $fields['social_apple_team_id']=['label'=>'Apple Team ID','type'=>'text','default'=>'','depends'=>['social_apple_enabled'=>true]];$fields['social_apple_key_id']=['label'=>'Apple Key ID','type'=>'text','default'=>'','depends'=>['social_apple_enabled'=>true]];$fields['social_apple_private_key']=['label'=>'Apple .p8 私钥','type'=>'secret_textarea','default'=>'','depends'=>['social_apple_enabled'=>true]];
    $fields['social_alipay_private_key']=['label'=>'支付宝登录应用私钥','type'=>'secret_textarea','default'=>'','depends'=>['social_alipay_enabled'=>true]];$fields['social_alipay_public_key']=['label'=>'支付宝登录公钥','type'=>'textarea','default'=>'','depends'=>['social_alipay_enabled'=>true]];
    foreach(['auth_url'=>'授权地址','token_url'=>'Token 地址','user_url'=>'用户信息地址','scope'=>'Scope','id_field'=>'用户 ID 字段','name_field'=>'昵称字段','email_field'=>'邮箱字段','avatar_field'=>'头像字段'] as $suffix=>$label)$fields['social_custom_'.$suffix]=['label'=>'自定义 OAuth '.$label,'type'=>str_ends_with($suffix,'url')?'url':'text','default'=>'','depends'=>['social_custom_enabled'=>true]];
    $schema['social_login']=['title'=>'社交登录','fields'=>$fields];return $schema;
});
