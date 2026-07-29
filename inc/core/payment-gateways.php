<?php
/**
 * Official payment adapters and provider-neutral payment attempts.
 *
 * Each adapter owns request signing and callback verification. An order is
 * fulfilled only after the provider callback/confirmation has been verified
 * and the paid amount/currency match the stored Jiuliu order.
 */

defined('ABSPATH') || exit;

function jl_secret_key(string $purpose = 'default'): string
{
    return hash('sha256', wp_salt('auth') . '|' . $purpose, true);
}

function jl_encrypt_secret(string $plaintext, string $purpose = 'secret'): string
{
    if ($plaintext === '') return '';
    $key = jl_secret_key($purpose);
    if (function_exists('sodium_crypto_secretbox')) {
        $nonce = random_bytes(SODIUM_CRYPTO_SECRETBOX_NONCEBYTES);
        return 's1:' . base64_encode($nonce . sodium_crypto_secretbox($plaintext, $nonce, $key));
    }
    $iv = random_bytes(12);
    $tag = '';
    $cipher = openssl_encrypt($plaintext, 'aes-256-gcm', $key, OPENSSL_RAW_DATA, $iv, $tag);
    return is_string($cipher) ? 'g1:' . base64_encode($iv . $tag . $cipher) : '';
}

function jl_decrypt_secret(string $encoded, string $purpose = 'secret'): string
{
    if ($encoded === '') return '';
    $key = jl_secret_key($purpose);
    $raw = base64_decode(substr($encoded, 3), true);
    if (!is_string($raw)) return '';
    if (str_starts_with($encoded, 's1:') && function_exists('sodium_crypto_secretbox_open')) {
        $n = SODIUM_CRYPTO_SECRETBOX_NONCEBYTES;
        if (strlen($raw) <= $n) return '';
        $plain = sodium_crypto_secretbox_open(substr($raw, $n), substr($raw, 0, $n), $key);
        return is_string($plain) ? $plain : '';
    }
    if (str_starts_with($encoded, 'g1:') && strlen($raw) > 28) {
        $plain = openssl_decrypt(substr($raw, 28), 'aes-256-gcm', $key, OPENSSL_RAW_DATA, substr($raw, 0, 12), substr($raw, 12, 16));
        return is_string($plain) ? $plain : '';
    }
    return '';
}

function jl_payment_gateways(): array
{
    $gateways = [
        'stripe' => ['label'=>'Stripe','enabled'=>'pay_stripe'],
        'paypal' => ['label'=>'PayPal','enabled'=>'pay_paypal'],
        'alipay' => ['label'=>'支付宝官方','enabled'=>'pay_alipay'],
        'wechat' => ['label'=>'微信支付官方','enabled'=>'pay_wechat'],
        'epay' => ['label'=>'易支付兼容接口','enabled'=>'pay_epay'],
    ];
    return apply_filters('jl_payment_gateways', $gateways);
}

function jl_enabled_payment_gateways(): array
{
    return array_filter(jl_payment_gateways(), static fn(array $g): bool => jl_value_enabled(jl_get_setting((string)$g['enabled'], false)));
}

function jl_payment_method_choices(bool $include_points = true): array
{
    $choices = [];
    if (jl_value_enabled(jl_get_setting('pay_balance', true))) $choices['balance'] = '余额支付';
    if ($include_points && jl_value_enabled(jl_get_setting('pay_points', true))) $choices['points'] = '积分支付';
    foreach (jl_enabled_payment_gateways() as $key => $gateway) $choices[$key] = (string) $gateway['label'];
    return $choices;
}

function jl_is_external_payment_method(string $method): bool
{
    return array_key_exists($method, jl_enabled_payment_gateways());
}

function jl_payment_gateway_enabled(string $gateway): bool
{
    $all = jl_payment_gateways();
    return isset($all[$gateway]) && jl_value_enabled(jl_get_setting((string)$all[$gateway]['enabled'], false));
}

function jl_payment_callback_url(string $gateway): string
{
    return rest_url('jl/v1/payment/' . sanitize_key($gateway));
}

function jl_payment_return_url(string $gateway, array $args = []): string
{
    return add_query_arg(array_merge(['jl_payment_return'=>$gateway], $args), home_url('/user/?tab=orders'));
}

function jl_http_json(string $method, string $url, array $headers = [], mixed $body = null, int $timeout = 20): array|WP_Error
{
    $args = ['method'=>$method,'timeout'=>$timeout,'redirection'=>2,'headers'=>$headers];
    if ($body !== null) {
        $args['body'] = is_string($body) ? $body : wp_json_encode($body, JSON_UNESCAPED_UNICODE|JSON_UNESCAPED_SLASHES);
        if (!isset($args['headers']['Content-Type'])) $args['headers']['Content-Type'] = 'application/json';
    }
    $response = wp_remote_request($url, $args);
    if (is_wp_error($response)) return $response;
    $code = (int) wp_remote_retrieve_response_code($response);
    $raw = (string) wp_remote_retrieve_body($response);
    $data = json_decode($raw, true);
    if ($code < 200 || $code >= 300) {
        $message = is_array($data) ? (string)($data['message'] ?? $data['error_description'] ?? $data['error'] ?? '') : '';
        return new WP_Error('jl_gateway_http_error', $message ?: '支付渠道请求失败（HTTP ' . $code . '）。', ['status'=>$code,'body'=>$raw]);
    }
    return ['code'=>$code,'headers'=>wp_remote_retrieve_headers($response),'body'=>$raw,'data'=>is_array($data)?$data:[]];
}

function jl_create_payment_attempt(int $order_id, string $gateway): array|WP_Error
{
    global $wpdb;
    $order = jl_get_order($order_id);
    if (!$order) return new WP_Error('jl_order_not_found','订单不存在。');
    $table = jl_db_table('payment_attempts');
    $request_id = $gateway . ':' . $order_id . ':' . substr(jl_random_token(10), 0, 16);
    $ok = $wpdb->insert($table, [
        'order_id'=>$order_id,'gateway'=>$gateway,'status'=>'created','request_id'=>$request_id,
        'amount'=>jl_order_settlement_amount($order),'currency'=>jl_order_settlement_currency($order),
        'created_at'=>jl_now_mysql(),'updated_at'=>jl_now_mysql(),
    ], ['%d','%s','%s','%s','%s','%s','%s','%s']);
    if (!$ok) return new WP_Error('jl_payment_attempt_failed','支付尝试创建失败。');
    return jl_get_payment_attempt((int)$wpdb->insert_id) ?: new WP_Error('jl_payment_attempt_reload_failed','支付尝试读取失败。');
}

function jl_get_payment_attempt(int $attempt_id, bool $for_update = false): ?array
{
    global $wpdb;
    $table = jl_db_table('payment_attempts');
    $row = $wpdb->get_row($wpdb->prepare("SELECT * FROM {$table} WHERE id=%d LIMIT 1" . ($for_update?' FOR UPDATE':''), $attempt_id), ARRAY_A);
    if (!is_array($row)) return null;
    $row['request_payload'] = jl_json_decode((string)($row['request_payload']??''));
    $row['response_payload'] = jl_json_decode((string)($row['response_payload']??''));
    return $row;
}

function jl_get_payment_attempt_by_provider(string $gateway, string $provider_order_id): ?array
{
    global $wpdb;
    $table = jl_db_table('payment_attempts');
    $row = $wpdb->get_row($wpdb->prepare("SELECT * FROM {$table} WHERE gateway=%s AND provider_order_id=%s ORDER BY id DESC LIMIT 1", $gateway, $provider_order_id), ARRAY_A);
    if (!is_array($row)) return null;
    $row['request_payload']=jl_json_decode((string)($row['request_payload']??''));
    $row['response_payload']=jl_json_decode((string)($row['response_payload']??''));
    return $row;
}

function jl_update_payment_attempt(int $attempt_id, array $data): bool
{
    global $wpdb;
    $allowed = ['status','provider_order_id','checkout_url','qr_code','request_payload','response_payload','expires_at'];
    $clean = ['updated_at'=>jl_now_mysql()];
    foreach ($allowed as $key) {
        if (!array_key_exists($key,$data)) continue;
        $value=$data[$key];
        if (in_array($key,['request_payload','response_payload'],true) && is_array($value)) $value=jl_json_encode($value);
        $clean[$key]=$value;
    }
    return $wpdb->update(jl_db_table('payment_attempts'), $clean, ['id'=>$attempt_id]) !== false;
}

function jl_record_payment_event(string $gateway, string $event_id, string $event_type, int $order_id, bool $signature_valid, array $payload): array|WP_Error
{
    global $wpdb;
    $table=jl_db_table('payment_events');
    $event_id=jl_clean_text($event_id ?: hash('sha256', jl_json_encode($payload)),120);
    $ok=$wpdb->insert($table,[
        'gateway'=>$gateway,'event_id'=>$event_id,'event_type'=>jl_clean_text($event_type,80),'order_id'=>$order_id,
        'signature_valid'=>$signature_valid?1:0,'payload'=>jl_json_encode($payload),'created_at'=>jl_now_mysql(),
    ],['%s','%s','%s','%d','%d','%s','%s']);
    if (!$ok) {
        $existing=$wpdb->get_row($wpdb->prepare("SELECT * FROM {$table} WHERE gateway=%s AND event_id=%s LIMIT 1",$gateway,$event_id),ARRAY_A);
        return is_array($existing)?$existing:new WP_Error('jl_payment_event_failed','支付事件记录失败。');
    }
    return $wpdb->get_row($wpdb->prepare("SELECT * FROM {$table} WHERE id=%d",(int)$wpdb->insert_id),ARRAY_A) ?: [];
}

function jl_mark_payment_event_processed(string $gateway, string $event_id): void
{
    global $wpdb;
    $wpdb->update(jl_db_table('payment_events'),['processed_at'=>jl_now_mysql()],['gateway'=>$gateway,'event_id'=>$event_id]);
}

function jl_assert_gateway_amount(array $order, float|int|string $amount, string $currency): true|WP_Error
{
    if (strtoupper($currency) !== jl_order_settlement_currency($order)) return new WP_Error('jl_currency_mismatch','支付币种与订单不一致。');
    if (abs((float)$amount - (float)jl_order_settlement_amount($order)) > 0.009) return new WP_Error('jl_amount_mismatch','支付金额与订单不一致。');
    return true;
}

function jl_gateway_start_payment(int $order_id, int $user_id, string $gateway): array|WP_Error
{
    if (!jl_payment_gateway_enabled($gateway)) return new WP_Error('jl_gateway_disabled','该支付方式未启用。');
    $order=jl_get_order($order_id);
    if (!$order || (int)$order['user_id']!==$user_id) return new WP_Error('jl_order_not_found','订单不存在。');
    if ($order['status']!=='pending') return new WP_Error('jl_order_not_pending','该订单不能发起支付。');
    if ((float)jl_order_settlement_amount($order)<=0) return new WP_Error('jl_zero_order','零金额订单无需调用外部支付。');
    $attempt=jl_create_payment_attempt($order_id,$gateway);
    if (is_wp_error($attempt)) return $attempt;
    $function='jl_gateway_create_' . $gateway;
    if (!is_callable($function)) return new WP_Error('jl_gateway_missing','支付适配器未实现。');
    $result=$function($order,$attempt);
    if (is_wp_error($result)) {
        jl_update_payment_attempt((int)$attempt['id'],['status'=>'failed','response_payload'=>['error'=>$result->get_error_message()]]);
        return $result;
    }
    jl_update_payment_attempt((int)$attempt['id'],array_merge(['status'=>'pending'],(array)$result));
    // Persist the selected channel while the order is pending. Active query,
    // payment diagnostics, cancellation, and refund routing must not depend on
    // a callback that has not arrived yet.
    global $wpdb;
    $wpdb->update(jl_db_table('orders'), ['pay_method'=>$gateway], ['id'=>$order_id,'status'=>'pending'], ['%s'], ['%d','%s']);
    return array_merge(['attempt_id'=>(int)$attempt['id'],'gateway'=>$gateway],$result);
}

/* Stripe Checkout */
function jl_gateway_create_stripe(array $order, array $attempt): array|WP_Error
{
    $secret=trim((string)jl_get_setting('stripe_secret_key',''));
    if ($secret==='') return new WP_Error('jl_stripe_config','Stripe Secret Key 未配置。');
    $currency=strtolower(jl_order_settlement_currency($order));
    $expires=max(time()+1800,min(time()+DAY_IN_SECONDS,strtotime((string)$order['expires_at'].' UTC') ?: time()+1800));
    $body=[
        'mode'=>'payment','client_reference_id'=>(string)$order['order_no'],
        'success_url'=>jl_payment_return_url('stripe',['order_id'=>(int)$order['id']]).'&session_id={CHECKOUT_SESSION_ID}',
        'cancel_url'=>jl_payment_return_url('stripe',['cancelled'=>'1','order_id'=>(int)$order['id']]),
        'expires_at'=>(string)$expires,
        'line_items[0][quantity]'=>'1','line_items[0][price_data][currency]'=>$currency,
        'line_items[0][price_data][unit_amount]'=>(string)round((float)jl_order_settlement_amount($order)*100),
        'line_items[0][price_data][product_data][name]'=>mb_substr((string)$order['subject'],0,120),
        'metadata[order_id]'=>(string)$order['id'],'metadata[order_no]'=>(string)$order['order_no'],
    ];
    $response=wp_remote_post('https://api.stripe.com/v1/checkout/sessions',[
        'timeout'=>20,'headers'=>['Authorization'=>'Bearer '.$secret,'Content-Type'=>'application/x-www-form-urlencoded'],
        'body'=>http_build_query($body,'','&',PHP_QUERY_RFC3986),
    ]);
    if (is_wp_error($response)) return $response;
    $data=json_decode((string)wp_remote_retrieve_body($response),true);
    if ((int)wp_remote_retrieve_response_code($response)!==200 || !is_array($data) || empty($data['id']) || empty($data['url'])) {
        return new WP_Error('jl_stripe_create_failed',(string)($data['error']['message']??'Stripe Checkout 创建失败。'));
    }
    return ['provider_order_id'=>(string)$data['id'],'checkout_url'=>esc_url_raw((string)$data['url']),'expires_at'=>gmdate('Y-m-d H:i:s',$expires),'request_payload'=>['order_id'=>$order['id']],'response_payload'=>$data];
}

function jl_verify_stripe_signature(string $payload, string $header, string $secret, int $tolerance=300): bool
{
    $parts=[]; foreach(explode(',',$header) as $item){[$k,$v]=array_pad(explode('=',trim($item),2),2,'');$parts[$k][]=$v;}
    $timestamp=(int)($parts['t'][0]??0); if($timestamp<=0 || abs(time()-$timestamp)>$tolerance) return false;
    $expected=hash_hmac('sha256',$timestamp.'.'.$payload,$secret);
    foreach((array)($parts['v1']??[]) as $sig) if(hash_equals($expected,(string)$sig)) return true;
    return false;
}

/* PayPal Orders v2 */
function jl_paypal_api_base(): string { return jl_value_enabled(jl_get_setting('paypal_sandbox',true))?'https://api-m.sandbox.paypal.com':'https://api-m.paypal.com'; }
function jl_paypal_access_token(): string|WP_Error
{
    $client=trim((string)jl_get_setting('paypal_client_id','')); $secret=trim((string)jl_get_setting('paypal_client_secret',''));
    if($client===''||$secret==='') return new WP_Error('jl_paypal_config','PayPal Client ID 或 Secret 未配置。');
    $r=wp_remote_post(jl_paypal_api_base().'/v1/oauth2/token',['timeout'=>20,'headers'=>['Authorization'=>'Basic '.base64_encode($client.':'.$secret),'Accept'=>'application/json'],'body'=>'grant_type=client_credentials']);
    if(is_wp_error($r))return $r; $d=json_decode((string)wp_remote_retrieve_body($r),true);
    return ((int)wp_remote_retrieve_response_code($r)===200 && is_array($d) && !empty($d['access_token']))?(string)$d['access_token']:new WP_Error('jl_paypal_auth_failed',(string)($d['error_description']??'PayPal 鉴权失败。'));
}
function jl_gateway_create_paypal(array $order,array $attempt):array|WP_Error
{
    $token=jl_paypal_access_token(); if(is_wp_error($token))return $token;
    $payload=['intent'=>'CAPTURE','purchase_units'=>[0=>['reference_id'=>(string)$order['id'],'custom_id'=>(string)$order['id'],'invoice_id'=>(string)$order['order_no'],'description'=>mb_substr((string)$order['subject'],0,127),'amount'=>['currency_code'=>jl_order_settlement_currency($order),'value'=>jl_money(jl_order_settlement_amount($order))]]],'payment_source'=>['paypal'=>['experience_context'=>['return_url'=>jl_payment_return_url('paypal'),'cancel_url'=>jl_payment_return_url('paypal',['cancelled'=>'1']),'user_action'=>'PAY_NOW']]]];
    $r=jl_http_json('POST',jl_paypal_api_base().'/v2/checkout/orders',['Authorization'=>'Bearer '.$token,'PayPal-Request-Id'=>(string)$attempt['request_id']],$payload);
    if(is_wp_error($r))return $r; $d=$r['data']; $url=''; foreach((array)($d['links']??[]) as $link)if(($link['rel']??'')==='payer-action'||($link['rel']??'')==='approve'){$url=(string)$link['href'];break;}
    if(empty($d['id'])||$url==='')return new WP_Error('jl_paypal_create_failed','PayPal 未返回批准链接。');
    return ['provider_order_id'=>(string)$d['id'],'checkout_url'=>esc_url_raw($url),'request_payload'=>$payload,'response_payload'=>$d];
}
function jl_paypal_capture(string $provider_order_id):array|WP_Error
{
    $token=jl_paypal_access_token();if(is_wp_error($token))return $token;
    $r=jl_http_json('POST',jl_paypal_api_base().'/v2/checkout/orders/'.rawurlencode($provider_order_id).'/capture',['Authorization'=>'Bearer '.$token,'PayPal-Request-Id'=>'capture-'.$provider_order_id],new stdClass());
    return is_wp_error($r)?$r:$r['data'];
}

/* Alipay RSA2 */
function jl_pem_normalize(string $key,string $type):string
{
    $key=trim(str_replace(["\r","\n",'-----BEGIN PRIVATE KEY-----','-----END PRIVATE KEY-----','-----BEGIN PUBLIC KEY-----','-----END PUBLIC KEY-----'], '', $key));
    if($key==='')return '';
    return "-----BEGIN {$type} KEY-----\n".chunk_split($key,64,"\n")."-----END {$type} KEY-----";
}
function jl_alipay_sign(array $params,string $private_key):string|WP_Error
{
    unset($params['sign']); ksort($params); $pieces=[];foreach($params as $k=>$v)if($v!==''&&$v!==null)$pieces[]=$k.'='.$v;
    $pem=str_contains($private_key,'BEGIN')?$private_key:jl_pem_normalize($private_key,'PRIVATE');
    $ok=openssl_sign(implode('&',$pieces),$signature,$pem,OPENSSL_ALGO_SHA256);
    return $ok?base64_encode($signature):new WP_Error('jl_alipay_sign_failed','支付宝 RSA2 签名失败。');
}
function jl_alipay_verify(array $params,string $public_key):bool
{
    $sign=(string)($params['sign']??'');unset($params['sign'],$params['sign_type']);ksort($params);$pieces=[];foreach($params as $k=>$v)if($v!==''&&$v!==null)$pieces[]=$k.'='.$v;
    $pem=str_contains($public_key,'BEGIN')?$public_key:jl_pem_normalize($public_key,'PUBLIC');
    return $sign!=='' && openssl_verify(implode('&',$pieces),base64_decode($sign,true)?:'',$pem,OPENSSL_ALGO_SHA256)===1;
}

function jl_alipay_verify_content(string $content,string $signature,string $public_key):bool
{
    $pem=str_contains($public_key,'BEGIN')?$public_key:jl_pem_normalize($public_key,'PUBLIC');
    return $content!==''&&$signature!==''&&$pem!==''&&openssl_verify($content,base64_decode($signature,true)?:'',$pem,OPENSSL_ALGO_SHA256)===1;
}
function jl_json_object_source(string $json,string $key):string
{
    $marker='"'.$key.'"';$pos=strpos($json,$marker);if($pos===false)return '';$pos=strpos($json,'{',$pos+strlen($marker));if($pos===false)return '';$depth=0;$in=false;$escape=false;$len=strlen($json);
    for($i=$pos;$i<$len;$i++){$ch=$json[$i];if($in){if($escape){$escape=false;continue;}if($ch==='\\'){$escape=true;continue;}if($ch==='"')$in=false;continue;}if($ch==='"'){$in=true;continue;}if($ch==='{')$depth++;elseif($ch==='}'&&--$depth===0)return substr($json,$pos,$i-$pos+1);}return '';
}
function jl_alipay_api_call(string $method,array $biz,string $response_key):array|WP_Error
{
    $app=trim((string)jl_get_setting('alipay_app_id',''));$private=(string)jl_get_setting('alipay_private_key','');$public=(string)jl_get_setting('alipay_public_key','');
    if($app===''||trim($private)===''||trim($public)==='')return new WP_Error('jl_alipay_config','支付宝 AppID、应用私钥或支付宝公钥未配置。');
    $params=['app_id'=>$app,'method'=>$method,'format'=>'JSON','charset'=>'utf-8','sign_type'=>'RSA2','timestamp'=>current_time('Y-m-d H:i:s'),'version'=>'1.0','biz_content'=>wp_json_encode($biz,JSON_UNESCAPED_UNICODE|JSON_UNESCAPED_SLASHES)];$sign=jl_alipay_sign($params,$private);if(is_wp_error($sign))return $sign;$params['sign']=$sign;
    $gateway=jl_value_enabled(jl_get_setting('alipay_sandbox',false))?'https://openapi-sandbox.dl.alipaydev.com/gateway.do':'https://openapi.alipay.com/gateway.do';$r=wp_remote_post($gateway,['timeout'=>20,'body'=>$params]);if(is_wp_error($r))return $r;$raw=(string)wp_remote_retrieve_body($r);$d=json_decode($raw,true);$response=(array)($d[$response_key]??[]);
    if(!is_array($d)||!$response)return new WP_Error('jl_alipay_response','支付宝响应无法解析。');
    if(!empty($d['sign'])){$source=jl_json_object_source($raw,$response_key);if($source===''||!jl_alipay_verify_content($source,(string)$d['sign'],$public))return new WP_Error('jl_alipay_response_signature','支付宝响应签名验证失败。');}
    if(($response['code']??'')!=='10000')return new WP_Error('jl_alipay_api_error',(string)($response['sub_msg']??$response['msg']??'支付宝接口请求失败。'));
    return ['data'=>$response,'request'=>$params,'raw'=>$d];
}
function jl_gateway_create_alipay(array $order,array $attempt):array|WP_Error
{
    $call=jl_alipay_api_call('alipay.trade.precreate',['out_trade_no'=>$order['order_no'],'total_amount'=>jl_money(jl_order_settlement_amount($order)),'subject'=>mb_substr((string)$order['subject'],0,256),'timeout_express'=>max(5,(int)jl_get_setting('order_expiry_minutes',30)).'m'],'alipay_trade_precreate_response');if(is_wp_error($call))return $call;$response=$call['data'];if(empty($response['qr_code']))return new WP_Error('jl_alipay_create_failed','支付宝预下单未返回二维码。');return ['provider_order_id'=>(string)($response['out_trade_no']??$order['order_no']),'qr_code'=>(string)$response['qr_code'],'request_payload'=>$call['request'],'response_payload'=>$call['raw']];
}
function jl_alipay_query_order(array $order):array|WP_Error
{
    $call=jl_alipay_api_call('alipay.trade.query',['out_trade_no'=>(string)$order['order_no']],'alipay_trade_query_response');return is_wp_error($call)?$call:$call['data'];
}

/* WeChat Pay API v3 Native */
function jl_wechat_sign_message(string $message,string $private_key):string|WP_Error
{
    $pem=str_contains($private_key,'BEGIN')?$private_key:jl_pem_normalize($private_key,'PRIVATE');
    return openssl_sign($message,$signature,$pem,OPENSSL_ALGO_SHA256)?base64_encode($signature):new WP_Error('jl_wechat_sign_failed','微信支付签名失败。');
}
function jl_wechat_authorization(string $method,string $path,string $body):string|WP_Error
{
    $mchid=trim((string)jl_get_setting('wechat_mchid',''));$serial=trim((string)jl_get_setting('wechat_serial_no',''));$private=(string)jl_get_setting('wechat_private_key','');
    if($mchid===''||$serial===''||trim($private)==='')return new WP_Error('jl_wechat_config','微信支付商户号、证书序列号或私钥未配置。');
    $ts=(string)time();$nonce=substr(jl_random_token(12),0,24);$message=strtoupper($method)."\n{$path}\n{$ts}\n{$nonce}\n{$body}\n";$sig=jl_wechat_sign_message($message,$private);if(is_wp_error($sig))return $sig;
    return 'WECHATPAY2-SHA256-RSA2048 mchid="'.$mchid.'",nonce_str="'.$nonce.'",timestamp="'.$ts.'",serial_no="'.$serial.'",signature="'.$sig.'"';
}
function jl_wechat_api_request(string $method,string $path,array|string|null $payload=null):array|WP_Error
{
    $body=is_array($payload)?wp_json_encode($payload,JSON_UNESCAPED_UNICODE|JSON_UNESCAPED_SLASHES):(string)($payload??'');$auth=jl_wechat_authorization($method,$path,$body);if(is_wp_error($auth))return $auth;$args=['timeout'=>20,'method'=>strtoupper($method),'headers'=>['Authorization'=>$auth,'Accept'=>'application/json','Content-Type'=>'application/json','User-Agent'=>'JiuliuOpenTheme/'.JL_THEME_VERSION]];if($body!=='')$args['body']=$body;$r=wp_remote_request('https://api.mch.weixin.qq.com'.$path,$args);if(is_wp_error($r))return $r;$d=json_decode((string)wp_remote_retrieve_body($r),true);$code=(int)wp_remote_retrieve_response_code($r);return $code>=200&&$code<300&&is_array($d)?$d:new WP_Error('jl_wechat_api_error',(string)($d['message']??'微信支付接口请求失败。'));
}
function jl_wechat_query_order(array $order):array|WP_Error
{
    $mchid=rawurlencode((string)jl_get_setting('wechat_mchid',''));$path='/v3/pay/transactions/out-trade-no/'.rawurlencode((string)$order['order_no']).'?mchid='.$mchid;return jl_wechat_api_request('GET',$path);
}

function jl_gateway_create_wechat(array $order,array $attempt):array|WP_Error
{
    $appid=trim((string)jl_get_setting('wechat_app_id',''));$mchid=trim((string)jl_get_setting('wechat_mchid',''));if($appid===''||$mchid==='')return new WP_Error('jl_wechat_config','微信支付 AppID 或商户号未配置。');
    if(trim((string)jl_get_setting('wechat_api_v3_key',''))===''||trim((string)jl_get_setting('wechat_platform_cert',''))==='')return new WP_Error('jl_wechat_callback_config','微信 APIv3 密钥或平台证书未配置，无法安全接收付款通知。');
    $path='/v3/pay/transactions/native';$payload=['appid'=>$appid,'mchid'=>$mchid,'description'=>mb_substr((string)$order['subject'],0,127),'out_trade_no'=>(string)$order['order_no'],'notify_url'=>jl_payment_callback_url('wechat'),'amount'=>['total'=>(int)round((float)jl_order_settlement_amount($order)*100),'currency'=>jl_order_settlement_currency($order)]];$d=jl_wechat_api_request('POST',$path,$payload);if(is_wp_error($d))return $d;if(empty($d['code_url']))return new WP_Error('jl_wechat_create_failed','微信支付未返回付款码。');
    return ['provider_order_id'=>(string)$order['order_no'],'qr_code'=>(string)$d['code_url'],'request_payload'=>$payload,'response_payload'=>$d];
}
function jl_wechat_decrypt_resource(array $resource,string $api_v3_key):array|WP_Error
{
    $cipher=base64_decode((string)($resource['ciphertext']??''),true);$nonce=(string)($resource['nonce']??'');$aad=(string)($resource['associated_data']??'');
    if(!is_string($cipher)||strlen($api_v3_key)!==32)return new WP_Error('jl_wechat_decrypt_config','微信 APIv3 密钥或通知密文无效。');
    $tag=substr($cipher,-16);$data=substr($cipher,0,-16);$plain=openssl_decrypt($data,'aes-256-gcm',$api_v3_key,OPENSSL_RAW_DATA,$nonce,$tag,$aad);$decoded=is_string($plain)?json_decode($plain,true):null;
    return is_array($decoded)?$decoded:new WP_Error('jl_wechat_decrypt_failed','微信支付通知解密失败。');
}

/* EPay-compatible redirect gateway */
function jl_gateway_create_epay(array $order,array $attempt):array|WP_Error
{
    $api=rtrim((string)jl_get_setting('epay_api_url',''),'/');$pid=trim((string)jl_get_setting('epay_pid',''));$key=trim((string)jl_get_setting('epay_key',''));
    if($api===''||$pid===''||$key==='')return new WP_Error('jl_epay_config','易支付接口地址、商户 ID 或密钥未配置。');
    $params=['pid'=>$pid,'type'=>(string)jl_get_setting('epay_type','alipay'),'out_trade_no'=>$order['order_no'],'notify_url'=>jl_payment_callback_url('epay'),'return_url'=>jl_payment_return_url('epay',['order_id'=>(int)$order['id']]),'name'=>mb_substr((string)$order['subject'],0,127),'money'=>jl_money(jl_order_settlement_amount($order)),'sitename'=>get_bloginfo('name')];ksort($params);$query=urldecode(http_build_query($params));$params['sign']=md5($query.$key);$params['sign_type']='MD5';
    return ['provider_order_id'=>(string)$order['order_no'],'checkout_url'=>esc_url_raw($api.'/submit.php?'.http_build_query($params)),'request_payload'=>$params];
}

function jl_gateway_handle_verified_payment(string $gateway,string $event_id,string $event_type,int $order_id,string $provider_id,float|string $amount,string $currency,array $payload):array|WP_Error
{
    $order=jl_get_order($order_id);if(!$order)return new WP_Error('jl_order_not_found','订单不存在。');$match=jl_assert_gateway_amount($order,$amount,$currency);if(is_wp_error($match))return $match;
    $event=jl_record_payment_event($gateway,$event_id,$event_type,$order_id,true,$payload);if(is_wp_error($event))return $event;
    if(!empty($event['processed_at']))return $order;
    $paid=jl_mark_order_paid($order_id,$gateway,$provider_id);if(is_wp_error($paid))return $paid;
    jl_mark_payment_event_processed($gateway,(string)$event['event_id']);
    global $wpdb;$wpdb->update(jl_db_table('payment_attempts'),['status'=>'paid','provider_order_id'=>$provider_id,'response_payload'=>jl_json_encode($payload),'updated_at'=>jl_now_mysql()],['order_id'=>$order_id,'gateway'=>$gateway]);
    return $paid;
}

add_action('rest_api_init', static function():void {
    foreach(['stripe','paypal','alipay','wechat','epay'] as $gateway){
        register_rest_route('jl/v1','/payment/'.$gateway,['methods'=>'POST','callback'=>'jl_rest_payment_'.$gateway,'permission_callback'=>'__return_true']);
    }
});

function jl_rest_payment_stripe(WP_REST_Request $request):WP_REST_Response|WP_Error
{
    $raw=$request->get_body();$secret=(string)jl_get_setting('stripe_webhook_secret','');$header=(string)$request->get_header('stripe-signature');
    if($secret===''||!jl_verify_stripe_signature($raw,$header,$secret))return new WP_Error('jl_bad_signature','Stripe 签名无效。',['status'=>400]);
    $event=json_decode($raw,true);$session=(array)($event['data']['object']??[]);$type=(string)($event['type']??'');
    if(in_array($type,['refund.updated','charge.refunded'],true)){$refund_id=(int)($session['metadata']['refund_id']??0);if($refund_id<=0&&!empty($session['id'])){$row=jl_get_refund_by_provider('stripe',(string)$session['id']);$refund_id=(int)($row['id']??0);}if($refund_id>0&&in_array((string)($session['status']??'succeeded'),['succeeded','completed'],true)){$done=jl_finalize_external_refund($refund_id,(string)($session['id']??''),$event);if(is_wp_error($done))return $done;}return new WP_REST_Response(['received'=>true],200);}
    $order_id=(int)($session['metadata']['order_id']??0);$amount=((int)($session['amount_total']??0))/100;$currency=strtoupper((string)($session['currency']??''));
    if(!in_array($type,['checkout.session.completed','checkout.session.async_payment_succeeded'],true))return new WP_REST_Response(['received'=>true],200);
    $paid=jl_gateway_handle_verified_payment('stripe',(string)($event['id']??''),(string)$event['type'],$order_id,(string)($session['payment_intent']??$session['id']??''),$amount,$currency,$event);
    return is_wp_error($paid)?$paid:new WP_REST_Response(['received'=>true],200);
}

function jl_rest_payment_paypal(WP_REST_Request $request):WP_REST_Response|WP_Error
{
    $event=$request->get_json_params();if(!is_array($event))return new WP_Error('jl_bad_payload','PayPal 通知无效。',['status'=>400]);
    $token=jl_paypal_access_token();if(is_wp_error($token))return $token;$webhook_id=trim((string)jl_get_setting('paypal_webhook_id',''));if($webhook_id==='')return new WP_Error('jl_paypal_webhook_config','PayPal Webhook ID 未配置。',['status'=>500]);
    $verify=['auth_algo'=>$request->get_header('paypal-auth-algo'),'cert_url'=>$request->get_header('paypal-cert-url'),'transmission_id'=>$request->get_header('paypal-transmission-id'),'transmission_sig'=>$request->get_header('paypal-transmission-sig'),'transmission_time'=>$request->get_header('paypal-transmission-time'),'webhook_id'=>$webhook_id,'webhook_event'=>$event];
    $vr=jl_http_json('POST',jl_paypal_api_base().'/v1/notifications/verify-webhook-signature',['Authorization'=>'Bearer '.$token],$verify);if(is_wp_error($vr)||($vr['data']['verification_status']??'')!=='SUCCESS')return new WP_Error('jl_bad_signature','PayPal 签名验证失败。',['status'=>400]);
    $type=(string)($event['event_type']??'');$resource=(array)($event['resource']??[]);
    if(in_array($type,['PAYMENT.CAPTURE.REFUNDED','PAYMENT.CAPTURE.REVERSED'],true)){$row=!empty($resource['id'])?jl_get_refund_by_provider('paypal',(string)$resource['id']):null;$refund_id=(int)($row['id']??0);if($refund_id>0){$done=jl_finalize_external_refund($refund_id,(string)($resource['id']??''),$event);if(is_wp_error($done))return $done;}return new WP_REST_Response(['received'=>true],200);}
    if(!in_array($type,['PAYMENT.CAPTURE.COMPLETED','CHECKOUT.ORDER.APPROVED'],true))return new WP_REST_Response(['received'=>true],200);
    $order_id=(int)($resource['custom_id']??$resource['purchase_units'][0]['custom_id']??0);$amount=(string)($resource['amount']['value']??$resource['purchase_units'][0]['amount']['value']??'0');$currency=(string)($resource['amount']['currency_code']??$resource['purchase_units'][0]['amount']['currency_code']??'');
    if($type==='CHECKOUT.ORDER.APPROVED')return new WP_REST_Response(['received'=>true],200);
    $paid=jl_gateway_handle_verified_payment('paypal',(string)($event['id']??''),$type,$order_id,(string)($resource['id']??''),$amount,$currency,$event);
    return is_wp_error($paid)?$paid:new WP_REST_Response(['received'=>true],200);
}

function jl_rest_payment_alipay(WP_REST_Request $request):WP_REST_Response|WP_Error
{
    $payload=$request->get_params();if(!jl_alipay_verify($payload,(string)jl_get_setting('alipay_public_key','')))return new WP_Error('jl_bad_signature','支付宝签名无效。',['status'=>400]);
    $configuredApp=trim((string)jl_get_setting('alipay_app_id',''));if($configuredApp!==''&&!hash_equals($configuredApp,(string)($payload['app_id']??'')))return new WP_Error('jl_alipay_app_mismatch','支付宝通知 AppID 不匹配。',['status'=>400]);
    if(!in_array((string)($payload['trade_status']??''),['TRADE_SUCCESS','TRADE_FINISHED'],true))return new WP_REST_Response('success',200,['Content-Type'=>'text/plain']);
    $order=jl_get_order((string)($payload['out_trade_no']??''));if(!$order)return new WP_Error('jl_order_not_found','订单不存在。',['status'=>404]);
    $paid=jl_gateway_handle_verified_payment('alipay',(string)($payload['notify_id']??$payload['trade_no']??''),(string)$payload['trade_status'],(int)$order['id'],(string)($payload['trade_no']??''),(string)($payload['total_amount']??'0'),(string)($payload['currency']??jl_order_settlement_currency($order)),$payload);
    return is_wp_error($paid)?$paid:new WP_REST_Response('success',200,['Content-Type'=>'text/plain']);
}

function jl_rest_payment_wechat(WP_REST_Request $request):WP_REST_Response|WP_Error
{
    $raw=$request->get_body();$ts=(string)$request->get_header('wechatpay-timestamp');$nonce=(string)$request->get_header('wechatpay-nonce');$sig=(string)$request->get_header('wechatpay-signature');$cert=(string)jl_get_setting('wechat_platform_cert','');
    if($cert===''||openssl_verify($ts."\n".$nonce."\n".$raw."\n",base64_decode($sig,true)?:'',$cert,OPENSSL_ALGO_SHA256)!==1)return new WP_Error('jl_bad_signature','微信支付签名无效。',['status'=>400]);
    $event=json_decode($raw,true);$resource=jl_wechat_decrypt_resource((array)($event['resource']??[]),(string)jl_get_setting('wechat_api_v3_key',''));if(is_wp_error($resource))return $resource;
    $configuredApp=trim((string)jl_get_setting('wechat_app_id',''));$configuredMchid=trim((string)jl_get_setting('wechat_mchid',''));if(($configuredApp!==''&&!hash_equals($configuredApp,(string)($resource['appid']??'')))||($configuredMchid!==''&&!hash_equals($configuredMchid,(string)($resource['mchid']??''))))return new WP_Error('jl_wechat_merchant_mismatch','微信支付通知商户身份不匹配。',['status'=>400]);
    if(str_starts_with((string)($event['event_type']??''),'REFUND.')){$refund_id=0;if(preg_match('/^JLREF(\d+)$/',(string)($resource['out_refund_no']??''),$m))$refund_id=(int)$m[1];if($refund_id<=0&&!empty($resource['refund_id'])){$row=jl_get_refund_by_provider('wechat',(string)$resource['refund_id']);$refund_id=(int)($row['id']??0);}if($refund_id>0&&($resource['refund_status']??'')==='SUCCESS'){$done=jl_finalize_external_refund($refund_id,(string)($resource['refund_id']??''),$event);if(is_wp_error($done))return $done;}return new WP_REST_Response(['code'=>'SUCCESS','message'=>'成功'],200);}
    if(($resource['trade_state']??'')!=='SUCCESS')return new WP_REST_Response(['code'=>'SUCCESS','message'=>'成功'],200);
    $order=jl_get_order((string)($resource['out_trade_no']??''));if(!$order)return new WP_Error('jl_order_not_found','订单不存在。',['status'=>404]);
    $paid=jl_gateway_handle_verified_payment('wechat',(string)($event['id']??$resource['transaction_id']??''),(string)($event['event_type']??'TRANSACTION.SUCCESS'),(int)$order['id'],(string)($resource['transaction_id']??''),((int)($resource['amount']['total']??0))/100,(string)($resource['amount']['currency']??''),$event);
    return is_wp_error($paid)?$paid:new WP_REST_Response(['code'=>'SUCCESS','message'=>'成功'],200);
}

function jl_rest_payment_epay(WP_REST_Request $request):WP_REST_Response|WP_Error
{
    $payload=$request->get_params();$sign=(string)($payload['sign']??'');unset($payload['sign'],$payload['sign_type']);ksort($payload);$query=urldecode(http_build_query(array_filter($payload,static fn($v)=>$v!==''&&$v!==null)));$expected=md5($query.(string)jl_get_setting('epay_key',''));
    if($sign===''||!hash_equals($expected,$sign))return new WP_Error('jl_bad_signature','易支付签名无效。',['status'=>400]);
    $configuredPid=trim((string)jl_get_setting('epay_pid',''));if($configuredPid!==''&&!hash_equals($configuredPid,(string)($payload['pid']??'')))return new WP_Error('jl_epay_merchant_mismatch','易支付通知商户 ID 不匹配。',['status'=>400]);
    if((string)($payload['trade_status']??'')!=='TRADE_SUCCESS')return new WP_REST_Response('success',200,['Content-Type'=>'text/plain']);
    $order=jl_get_order((string)($payload['out_trade_no']??''));if(!$order)return new WP_Error('jl_order_not_found','订单不存在。',['status'=>404]);
    $paid=jl_gateway_handle_verified_payment('epay',(string)($payload['trade_no']??''),'TRADE_SUCCESS',(int)$order['id'],(string)($payload['trade_no']??''),(string)($payload['money']??'0'),jl_order_settlement_currency($order),$payload);
    return is_wp_error($paid)?$paid:new WP_REST_Response('success',200,['Content-Type'=>'text/plain']);
}

add_action('wp_ajax_jl_start_external_payment', static function():void {
    jl_verify_ajax_nonce();jl_require_login_json();$result=jl_gateway_start_payment((int)($_POST['order_id']??0),get_current_user_id(),sanitize_key((string)($_POST['gateway']??'')));
    if(is_wp_error($result))wp_send_json_error(['message'=>$result->get_error_message()],400);wp_send_json_success(['message'=>'支付请求已创建。','data'=>$result]);
});

add_action('template_redirect', static function():void {
    $gateway=sanitize_key((string)($_GET['jl_payment_return']??''));if($gateway==='paypal'&&!empty($_GET['token'])&&is_user_logged_in()){
        $provider=jl_clean_text(wp_unslash($_GET['token']),120);$attempt=jl_get_payment_attempt_by_provider('paypal',$provider);if($attempt){$order=jl_get_order((int)$attempt['order_id']);if($order&&(int)$order['user_id']===get_current_user_id()&&$order['status']==='pending'){$capture=jl_paypal_capture($provider);if(!is_wp_error($capture)&&($capture['status']??'')==='COMPLETED'){$cap=(array)($capture['purchase_units'][0]['payments']['captures'][0]??[]);jl_gateway_handle_verified_payment('paypal','return-'.$provider,'PAYMENT.CAPTURE.COMPLETED',(int)$order['id'],(string)($cap['id']??$provider),(string)($cap['amount']['value']??'0'),(string)($cap['amount']['currency_code']??''),$capture);}}}
        wp_safe_redirect(home_url('/user/?tab=orders'));exit;
    }
});

add_filter('jl_external_refund', static function($default,array $order,array $refund){
    $method=(string)$order['pay_method'];if(!in_array($method,['stripe','paypal','alipay','wechat'],true))return $default;
    $fn='jl_gateway_refund_'.$method;if(!is_callable($fn))return $default;return $fn($order,$refund);
},10,3);

function jl_gateway_refund_stripe(array $order,array $refund):array|true|WP_Error
{
    $secret=trim((string)jl_get_setting('stripe_secret_key',''));if($secret===''||empty($order['provider_order_id']))return new WP_Error('jl_stripe_refund_config','Stripe 退款配置不完整。');
    $r=wp_remote_post('https://api.stripe.com/v1/refunds',['timeout'=>20,'headers'=>['Authorization'=>'Bearer '.$secret,'Content-Type'=>'application/x-www-form-urlencoded'],'body'=>http_build_query(['payment_intent'=>$order['provider_order_id'],'amount'=>(string)round((float)$refund['amount']*100),'metadata[refund_id]'=>(string)$refund['id']])]);$d=json_decode((string)wp_remote_retrieve_body($r),true);if(is_wp_error($r)||(int)wp_remote_retrieve_response_code($r)!==200||empty($d['id']))return new WP_Error('jl_stripe_refund_failed',(string)($d['error']['message']??'Stripe 退款失败。'));return ($d['status']??'')==='succeeded'?true:['pending'=>true,'provider_refund_id'=>(string)$d['id'],'payload'=>$d];
}
function jl_gateway_refund_paypal(array $order,array $refund):array|true|WP_Error
{
    $token=jl_paypal_access_token();if(is_wp_error($token))return $token;if(empty($order['provider_order_id']))return new WP_Error('jl_paypal_refund_config','PayPal Capture ID 缺失。');
    $r=jl_http_json('POST',jl_paypal_api_base().'/v2/payments/captures/'.rawurlencode((string)$order['provider_order_id']).'/refund',['Authorization'=>'Bearer '.$token,'PayPal-Request-Id'=>'refund-'.$refund['id']],['amount'=>['value'=>jl_money(jl_order_settlement_amount($order, (float)$refund['amount'])),'currency_code'=>jl_order_settlement_currency($order)],'invoice_id'=>(string)$order['order_no'],'note_to_payer'=>mb_substr((string)($refund['reason']??''),0,255)]);if(is_wp_error($r))return $r;$d=$r['data'];return ($d['status']??'')==='COMPLETED'?true:['pending'=>true,'provider_refund_id'=>(string)($d['id']??''),'payload'=>$d];
}
function jl_gateway_refund_alipay(array $order,array $refund):array|true|WP_Error
{
    $call=jl_alipay_api_call('alipay.trade.refund',['out_trade_no'=>(string)$order['order_no'],'refund_amount'=>jl_money(jl_order_settlement_amount($order, (float)$refund['amount'])),'out_request_no'=>'JLREF'.(int)$refund['id'],'refund_reason'=>mb_substr((string)($refund['reason']??''),0,256)],'alipay_trade_refund_response');if(is_wp_error($call))return $call;$d=$call['data'];return ($d['fund_change']??'Y')==='Y'?true:['pending'=>true,'provider_refund_id'=>'JLREF'.(int)$refund['id'],'payload'=>$d];
}
function jl_gateway_refund_wechat(array $order,array $refund):array|true|WP_Error
{
    $path='/v3/refund/domestic/refunds';$payload=['out_trade_no'=>(string)$order['order_no'],'out_refund_no'=>'JLREF'.(int)$refund['id'],'reason'=>mb_substr((string)($refund['reason']??''),0,80),'notify_url'=>jl_payment_callback_url('wechat'),'amount'=>['refund'=>(int)round((float)jl_order_settlement_amount($order, (float)$refund['amount'])*100),'total'=>(int)round((float)jl_order_settlement_amount($order)*100),'currency'=>jl_order_settlement_currency($order)]];$d=jl_wechat_api_request('POST',$path,$payload);if(is_wp_error($d))return $d;return ($d['status']??'')==='SUCCESS'?true:['pending'=>true,'provider_refund_id'=>(string)($d['refund_id']??''),'payload'=>$d];
}


function jl_gateway_query_order(int $order_id,int $request_user_id=0):array|WP_Error
{
    $order=jl_get_order($order_id);if(!$order)return new WP_Error('jl_order_not_found','订单不存在。');if($request_user_id>0&&(int)$order['user_id']!==$request_user_id&&!current_user_can('manage_options'))return new WP_Error('jl_order_forbidden','无权查询该订单。');if($order['status']!=='pending')return $order;$gateway=(string)$order['pay_method'];if(!jl_is_external_payment_method($gateway))return new WP_Error('jl_query_method','该订单不是可主动查询的外部支付订单。');global $wpdb;$attempt=$wpdb->get_row($wpdb->prepare('SELECT * FROM '.jl_db_table('payment_attempts').' WHERE order_id=%d AND gateway=%s ORDER BY id DESC LIMIT 1',$order_id,$gateway),ARRAY_A);if(!is_array($attempt))return new WP_Error('jl_attempt_not_found','没有找到支付尝试记录。');
    if($gateway==='stripe'){$secret=trim((string)jl_get_setting('stripe_secret_key',''));$r=wp_remote_get('https://api.stripe.com/v1/checkout/sessions/'.rawurlencode((string)$attempt['provider_order_id']),['timeout'=>20,'headers'=>['Authorization'=>'Bearer '.$secret]]);if(is_wp_error($r))return $r;$d=json_decode((string)wp_remote_retrieve_body($r),true);if(($d['payment_status']??'')==='paid')return jl_gateway_handle_verified_payment('stripe','query-'.(string)$d['id'],'ACTIVE_QUERY',$order_id,(string)($d['payment_intent']??$d['id']),((int)($d['amount_total']??0))/100,(string)($d['currency']??''),$d);return ['status'=>'pending','provider_status'=>(string)($d['payment_status']??$d['status']??'unknown')];}
    if($gateway==='paypal'){$token=jl_paypal_access_token();if(is_wp_error($token))return $token;$r=jl_http_json('GET',jl_paypal_api_base().'/v2/checkout/orders/'.rawurlencode((string)$attempt['provider_order_id']),['Authorization'=>'Bearer '.$token]);if(is_wp_error($r))return $r;$d=$r['data'];if(($d['status']??'')==='APPROVED'){$d=jl_paypal_capture((string)$attempt['provider_order_id']);if(is_wp_error($d))return $d;}$capture=(array)($d['purchase_units'][0]['payments']['captures'][0]??[]);if(($d['status']??'')==='COMPLETED'&&!empty($capture))return jl_gateway_handle_verified_payment('paypal','query-'.(string)($capture['id']??$attempt['provider_order_id']),'ACTIVE_QUERY',$order_id,(string)($capture['id']??''),(string)($capture['amount']['value']??'0'),(string)($capture['amount']['currency_code']??''),$d);return ['status'=>'pending','provider_status'=>(string)($d['status']??'unknown')];}
    if($gateway==='alipay'){$d=jl_alipay_query_order($order);if(is_wp_error($d))return $d;if(in_array((string)($d['trade_status']??''),['TRADE_SUCCESS','TRADE_FINISHED'],true))return jl_gateway_handle_verified_payment('alipay','query-'.(string)($d['trade_no']??$order['order_no']),'ACTIVE_QUERY',$order_id,(string)($d['trade_no']??''),(string)($d['total_amount']??jl_order_settlement_amount($order)),jl_order_settlement_currency($order),$d);return ['status'=>'pending','provider_status'=>(string)($d['trade_status']??'unknown')];}
    if($gateway==='wechat'){$d=jl_wechat_query_order($order);if(is_wp_error($d))return $d;if(($d['trade_state']??'')==='SUCCESS')return jl_gateway_handle_verified_payment('wechat','query-'.(string)($d['transaction_id']??$order['order_no']),'ACTIVE_QUERY',$order_id,(string)($d['transaction_id']??''),((int)($d['amount']['total']??0))/100,(string)($d['amount']['currency']??''),$d);return ['status'=>'pending','provider_status'=>(string)($d['trade_state']??'unknown')];}
    return new WP_Error('jl_query_unsupported','该支付渠道不支持主动查询。');
}

add_action('wp_ajax_jl_query_payment',static function():void{jl_verify_ajax_nonce();jl_require_login_json();jl_send_result(jl_gateway_query_order((int)($_POST['order_id']??0),get_current_user_id()),'支付状态查询完成。');});
add_action('admin_post_jl_query_payment',static function():void{if(!current_user_can('manage_options'))wp_die('无权限');$id=(int)($_POST['order_id']??0);check_admin_referer('jl_query_payment_'.$id);$r=jl_gateway_query_order($id);set_transient('jl_payment_query_'.get_current_user_id(),is_wp_error($r)?['error'=>$r->get_error_message()]:$r,60);wp_safe_redirect(admin_url('admin.php?page=jiuliu-payments'));exit;});

function jl_payment_configuration_status():array
{
    return [
        'stripe'=>['enabled'=>jl_payment_gateway_enabled('stripe'),'configured'=>trim((string)jl_get_setting('stripe_secret_key',''))!==''&&trim((string)jl_get_setting('stripe_webhook_secret',''))!==''],
        'paypal'=>['enabled'=>jl_payment_gateway_enabled('paypal'),'configured'=>trim((string)jl_get_setting('paypal_client_id',''))!==''&&trim((string)jl_get_setting('paypal_client_secret',''))!==''&&trim((string)jl_get_setting('paypal_webhook_id',''))!==''],
        'alipay'=>['enabled'=>jl_payment_gateway_enabled('alipay'),'configured'=>trim((string)jl_get_setting('alipay_app_id',''))!==''&&trim((string)jl_get_setting('alipay_private_key',''))!==''&&trim((string)jl_get_setting('alipay_public_key',''))!==''],
        'wechat'=>['enabled'=>jl_payment_gateway_enabled('wechat'),'configured'=>trim((string)jl_get_setting('wechat_mchid',''))!==''&&trim((string)jl_get_setting('wechat_private_key',''))!==''&&strlen((string)jl_get_setting('wechat_api_v3_key',''))===32&&trim((string)jl_get_setting('wechat_platform_cert',''))!==''],
        'epay'=>['enabled'=>jl_payment_gateway_enabled('epay'),'configured'=>trim((string)jl_get_setting('epay_api_url',''))!==''&&trim((string)jl_get_setting('epay_pid',''))!==''&&trim((string)jl_get_setting('epay_key',''))!==''],
    ];
}
add_action('admin_menu',static function():void{add_submenu_page('jiuliu-business','支付渠道','支付渠道','manage_options','jiuliu-payments','jl_render_payment_admin');},21);
function jl_render_payment_admin():void
{
    if(!current_user_can('manage_options'))return;global $wpdb;$status=jl_payment_configuration_status();$last=get_transient('jl_payment_query_'.get_current_user_id());echo '<div class="wrap"><h1>九流支付渠道</h1><p>渠道只有在启用、凭证完整并通过平台沙箱/商户环境验收后才应投入生产。回调地址必须允许支付平台公网访问。</p>';if($last)echo '<div class="notice notice-info"><pre>'.esc_html(wp_json_encode($last,JSON_PRETTY_PRINT|JSON_UNESCAPED_UNICODE)).'</pre></div>';echo '<table class="widefat striped"><thead><tr><th>渠道</th><th>启用</th><th>配置</th><th>回调地址</th></tr></thead><tbody>';foreach(jl_payment_gateways() as $key=>$gateway){$st=$status[$key]??['enabled'=>false,'configured'=>false];echo '<tr><td>'.esc_html($gateway['label']).'</td><td>'.($st['enabled']?'是':'否').'</td><td>'.($st['configured']?'完整':'缺失').'</td><td><code>'.esc_html(jl_payment_callback_url($key)).'</code></td></tr>';}echo '</tbody></table>';
    $rows=$wpdb->get_results("SELECT o.*,a.provider_order_id,a.status attempt_status FROM ".jl_db_table('orders')." o LEFT JOIN ".jl_db_table('payment_attempts')." a ON a.id=(SELECT MAX(a2.id) FROM ".jl_db_table('payment_attempts')." a2 WHERE a2.order_id=o.id) WHERE o.pay_method NOT IN ('','balance','points') ORDER BY o.id DESC LIMIT 100",ARRAY_A);echo '<h2>外部支付订单</h2><table class="widefat striped"><thead><tr><th>订单</th><th>渠道</th><th>金额</th><th>本地/渠道状态</th><th>操作</th></tr></thead><tbody>';foreach((array)$rows as $row){echo '<tr><td>'.esc_html($row['order_no']).'<br>'.esc_html($row['subject']).'</td><td>'.esc_html($row['pay_method']).'</td><td>'.esc_html(function_exists('jl_format_order_total')?jl_format_order_total($row,true):$row['currency'].' '.$row['total']).'</td><td>'.esc_html($row['status'].' / '.($row['attempt_status']??'')).'</td><td>';if($row['status']==='pending'&&in_array($row['pay_method'],['stripe','paypal','alipay','wechat'],true)){echo '<form method="post" action="'.esc_url(admin_url('admin-post.php')).'"><input type="hidden" name="action" value="jl_query_payment"><input type="hidden" name="order_id" value="'.(int)$row['id'].'">';wp_nonce_field('jl_query_payment_'.(int)$row['id']);echo '<button class="button">主动查单</button></form>';}echo '</td></tr>';}echo '</tbody></table></div>';
}

add_filter('jl_theme_settings_schema', static function(array $schema):array {
    $schema['payment']['fields']=array_merge($schema['payment']['fields']??[],[
        'payment_currency'=>['label'=>'订单币种','type'=>'select','default'=>'CNY','options'=>['CNY'=>'人民币 CNY','USD'=>'美元 USD','HKD'=>'港币 HKD','EUR'=>'欧元 EUR','GBP'=>'英镑 GBP']],
        'pay_stripe'=>['label'=>'Stripe Checkout','type'=>'checkbox','default'=>false],
        'stripe_secret_key'=>['label'=>'Stripe Secret Key','type'=>'password','default'=>'','depends'=>['pay_stripe'=>true]],
        'stripe_webhook_secret'=>['label'=>'Stripe Webhook Secret','type'=>'password','default'=>'','depends'=>['pay_stripe'=>true]],
        'paypal_sandbox'=>['label'=>'PayPal 沙箱模式','type'=>'checkbox','default'=>true,'depends'=>['pay_paypal'=>true]],
        'paypal_client_id'=>['label'=>'PayPal Client ID','type'=>'text','default'=>'','depends'=>['pay_paypal'=>true]],
        'paypal_client_secret'=>['label'=>'PayPal Client Secret','type'=>'password','default'=>'','depends'=>['pay_paypal'=>true]],
        'paypal_webhook_id'=>['label'=>'PayPal Webhook ID','type'=>'text','default'=>'','depends'=>['pay_paypal'=>true]],
        'alipay_sandbox'=>['label'=>'支付宝沙箱模式','type'=>'checkbox','default'=>false,'depends'=>['pay_alipay'=>true]],
        'alipay_app_id'=>['label'=>'支付宝 AppID','type'=>'text','default'=>'','depends'=>['pay_alipay'=>true]],
        'alipay_private_key'=>['label'=>'支付宝应用私钥','type'=>'secret_textarea','default'=>'','depends'=>['pay_alipay'=>true]],
        'alipay_public_key'=>['label'=>'支付宝公钥','type'=>'textarea','default'=>'','depends'=>['pay_alipay'=>true]],
        'wechat_app_id'=>['label'=>'微信支付 AppID','type'=>'text','default'=>'','depends'=>['pay_wechat'=>true]],
        'wechat_mchid'=>['label'=>'微信支付商户号','type'=>'text','default'=>'','depends'=>['pay_wechat'=>true]],
        'wechat_serial_no'=>['label'=>'商户证书序列号','type'=>'text','default'=>'','depends'=>['pay_wechat'=>true]],
        'wechat_private_key'=>['label'=>'微信支付商户私钥','type'=>'secret_textarea','default'=>'','depends'=>['pay_wechat'=>true]],
        'wechat_api_v3_key'=>['label'=>'微信 APIv3 密钥','type'=>'password','default'=>'','depends'=>['pay_wechat'=>true]],
        'wechat_platform_cert'=>['label'=>'微信支付平台证书','type'=>'textarea','default'=>'','depends'=>['pay_wechat'=>true]],
        'pay_epay'=>['label'=>'启用易支付兼容接口','type'=>'checkbox','default'=>false],
        'epay_api_url'=>['label'=>'易支付 API 地址','type'=>'url','default'=>'','depends'=>['pay_epay'=>true]],
        'epay_pid'=>['label'=>'易支付商户 ID','type'=>'text','default'=>'','depends'=>['pay_epay'=>true]],
        'epay_key'=>['label'=>'易支付密钥','type'=>'password','default'=>'','depends'=>['pay_epay'=>true]],
        'epay_type'=>['label'=>'易支付默认通道','type'=>'select','default'=>'alipay','options'=>['alipay'=>'支付宝','wxpay'=>'微信','qqpay'=>'QQ 钱包'],'depends'=>['pay_epay'=>true]],
    ]);
    return $schema;
});
