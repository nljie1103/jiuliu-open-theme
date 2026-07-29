<?php
/** S3-compatible request signing for AWS S3, Cloudflare R2, OSS gateways and MinIO. */

defined('ABSPATH') || exit;

function jl_object_storage_hosts(): array
{
    $raw=(string)jl_get_setting('object_storage_hosts','');$hosts=[];foreach(preg_split('/[\s,]+/',$raw,-1,PREG_SPLIT_NO_EMPTY) as $host){$host=strtolower(trim($host));if(preg_match('/^[a-z0-9.-]+$/',$host))$hosts[]=$host;}return array_values(array_unique($hosts));
}

function jl_aws_uri_encode(string $path):string
{
    $segments=explode('/',$path);return implode('/',array_map(static fn(string $s):string=>rawurlencode(rawurldecode($s)),$segments));
}

/** @return array<string,string>|WP_Error */
function jl_s3_sigv4_headers(string $url,string $method,array $headers,array $credentials,?int $timestamp=null):array|WP_Error
{
    $parts=wp_parse_url($url);if(!is_array($parts)||empty($parts['host']))return new WP_Error('jl_s3_url','对象存储 URL 无效。');
    $access=(string)($credentials['access_key']??'');$secret=(string)($credentials['secret_key']??'');$region=(string)($credentials['region']??'auto');$service=(string)($credentials['service']??'s3');$token=(string)($credentials['session_token']??'');
    if($access===''||$secret==='')return new WP_Error('jl_s3_credentials','对象存储访问密钥不完整。');
    $timestamp=$timestamp??time();$amzdate=gmdate('Ymd\THis\Z',$timestamp);$date=gmdate('Ymd',$timestamp);$host=strtolower((string)$parts['host']);$payload='UNSIGNED-PAYLOAD';
    $canonicalHeaders=['host'=>$host,'x-amz-content-sha256'=>$payload,'x-amz-date'=>$amzdate];
    foreach($headers as $k=>$v){$key=strtolower(trim((string)$k));if(in_array($key,['range','content-type','if-match','if-none-match'],true))$canonicalHeaders[$key]=preg_replace('/\s+/',' ',trim((string)$v));}
    if($token!=='')$canonicalHeaders['x-amz-security-token']=$token;
    ksort($canonicalHeaders);$headerBlock='';foreach($canonicalHeaders as $k=>$v)$headerBlock.=$k.':'.$v."\n";$signed=implode(';',array_keys($canonicalHeaders));
    $query=[];if(!empty($parts['query']))parse_str((string)$parts['query'],$query);ksort($query);$canonicalQuery=http_build_query($query,'','&',PHP_QUERY_RFC3986);
    $path=jl_aws_uri_encode((string)($parts['path']??'/'));if($path===''||$path[0]!=='/')$path='/'.$path;
    $canonicalRequest=strtoupper($method)."\n".$path."\n".$canonicalQuery."\n".$headerBlock."\n".$signed."\n".$payload;
    $scope=$date.'/'.$region.'/'.$service.'/aws4_request';$stringToSign="AWS4-HMAC-SHA256\n{$amzdate}\n{$scope}\n".hash('sha256',$canonicalRequest);
    $kDate=hash_hmac('sha256',$date,'AWS4'.$secret,true);$kRegion=hash_hmac('sha256',$region,$kDate,true);$kService=hash_hmac('sha256',$service,$kRegion,true);$kSigning=hash_hmac('sha256','aws4_request',$kService,true);$signature=hash_hmac('sha256',$stringToSign,$kSigning);
    $out=$headers;$out['Host']=$host;$out['x-amz-date']=$amzdate;$out['x-amz-content-sha256']=$payload;if($token!=='')$out['x-amz-security-token']=$token;$out['Authorization']='AWS4-HMAC-SHA256 Credential='.$access.'/'.$scope.', SignedHeaders='.$signed.', Signature='.$signature;
    return $out;
}

function jl_object_storage_request_headers(string $url,string $method,array $headers):array
{
    if(!jl_value_enabled(jl_get_setting('object_storage_signing_enabled',false)))return $headers;$host=strtolower((string)wp_parse_url($url,PHP_URL_HOST));$allowed=jl_object_storage_hosts();if(!$host||!in_array($host,$allowed,true))return $headers;
    $credentials=['access_key'=>(string)jl_get_setting('object_storage_access_key',''),'secret_key'=>(string)jl_get_setting('object_storage_secret_key',''),'session_token'=>(string)jl_get_setting('object_storage_session_token',''),'region'=>(string)jl_get_setting('object_storage_region','auto'),'service'=>'s3'];
    $signed=jl_s3_sigv4_headers($url,$method,$headers,$credentials);if(is_wp_error($signed)){jl_security_event('object_storage_signing_failed','warning',get_current_user_id(),['host'=>$host,'error'=>$signed->get_error_code()]);return $headers;}return $signed;
}

function jl_object_storage_health():array
{
    if(!jl_value_enabled(jl_get_setting('object_storage_signing_enabled',false)))return ['ok'=>true,'value'=>'未启用签名','label'=>'对象存储签名'];$hosts=jl_object_storage_hosts();$key=(string)jl_get_setting('object_storage_access_key','');$secret=(string)jl_get_setting('object_storage_secret_key','');return ['ok'=>(bool)$hosts&&$key!==''&&$secret!=='','value'=>$hosts?implode(', ',$hosts):'未配置允许主机','label'=>'对象存储签名'];
}
add_filter('jl_system_health_report',static function(array $checks):array{$checks['object_storage']=jl_object_storage_health();return $checks;});

add_filter('jl_theme_settings_schema',static function(array $schema):array{
    $schema['object_storage']=['title'=>'对象存储与 CDN','fields'=>[
        'object_storage_signing_enabled'=>['label'=>'启用 S3 兼容签名','type'=>'checkbox','default'=>false],
        'object_storage_hosts'=>['label'=>'允许签名的主机名','type'=>'textarea','default'=>'','description'=>'每行或逗号分隔；只有明确列出的主机才会附加签名。'],
        'object_storage_region'=>['label'=>'区域','type'=>'text','default'=>'auto'],
        'object_storage_access_key'=>['label'=>'Access Key','type'=>'password','default'=>'','secret'=>true],
        'object_storage_secret_key'=>['label'=>'Secret Key','type'=>'password','default'=>'','secret'=>true],
        'object_storage_session_token'=>['label'=>'临时 Session Token','type'=>'secret_textarea','default'=>'','secret'=>true],
    ]];return $schema;
});
