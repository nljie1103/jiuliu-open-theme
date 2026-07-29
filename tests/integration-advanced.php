<?php
$_SERVER['REMOTE_ADDR']='127.0.0.1';
$_SERVER['HTTP_USER_AGENT']='JiuliuTest/0.9';
if (getenv('JL_ALLOW_DESTRUCTIVE_TESTS') !== '1') { fwrite(STDERR, "Set JL_ALLOW_DESTRUCTIVE_TESTS=1 for an isolated test site.\n"); exit(2); }
$wp_load = getenv('JL_WP_LOAD') ?: '';
if ($wp_load === '' || !is_file($wp_load)) { fwrite(STDERR, "Set JL_WP_LOAD to wp-load.php.\n"); exit(2); }
require $wp_load;
$pass=0;$fail=0;
function t($name,$ok,$details=''){global $pass,$fail;if($ok){$pass++;echo "PASS $name\n";}else{$fail++;echo "FAIL $name $details\n";}}
function err($v){return is_wp_error($v)?$v->get_error_code().':'.$v->get_error_message():json_encode($v,JSON_UNESCAPED_UNICODE);}
// Isolated user and product.
$login='jl090_'.wp_generate_password(6,false,false);$uid=wp_create_user($login,'TestPass!123',$login.'@example.test');
t('create user',!is_wp_error($uid),err($uid));$uid=(int)$uid;
wp_set_current_user(1);
$credit=jl_credit_account($uid,'balance',1000,'test',0,'jl090:seed:'.$uid,'0.9 test balance');t('seed balance',!is_wp_error($credit),err($credit));
$product=wp_insert_post(['post_type'=>'shop_product','post_status'=>'publish','post_title'=>'0.9售后测试商品','post_author'=>1]);update_post_meta($product,'_jl_price','100.00');update_post_meta($product,'_jl_stock',10);jl_initialize_inventory($product);global $wpdb;$wpdb->update(jl_db_table('inventory'),['stock'=>10,'reserved'=>0,'sold'=>0],['product_id'=>$product]);
$order=jl_create_order($uid,'cart',[['object_type'=>'product','object_id'=>$product,'quantity'=>3]],[]);t('create product order',!is_wp_error($order),err($order));
$paid=jl_pay_order_with_balance((int)$order['id'],$uid);t('pay product order',!is_wp_error($paid),err($paid));
$items=jl_get_order_items((int)$order['id']);$item=$items[0]??[];$inventory=$wpdb->get_row($wpdb->prepare('SELECT * FROM '.jl_db_table('inventory').' WHERE product_id=%d',$product),ARRAY_A);t('sold inventory 3',(int)$inventory['sold']===3,json_encode($inventory));
// Partial refund quantity 1.
$sale=jl_create_after_sale((int)$order['id'],$uid,'refund','其中一件存在问题',[(int)$item['id']=>1]);t('create partial after sale',!is_wp_error($sale),err($sale));
$approved=jl_process_after_sale((int)$sale['id'],'approve','同意部分退款');t('approve partial after sale',!is_wp_error($approved),err($approved));
$refunded=jl_process_after_sale((int)$sale['id'],'refund','已原路退款');t('execute partial refund',!is_wp_error($refunded),err($refunded));
$account=jl_get_account($uid);t('partial refund amount',(float)$account['balance']===800.0,json_encode($account));
$inventory=$wpdb->get_row($wpdb->prepare('SELECT * FROM '.jl_db_table('inventory').' WHERE product_id=%d',$product),ARRAY_A);t('partial inventory restore',(int)$inventory['sold']===2,json_encode($inventory));
$order_after=jl_get_order((int)$order['id']);t('order remains paid after partial',$order_after['status']==='paid',err($order_after));t('partial flag stored',!empty($order_after['extra']['partially_refunded']),json_encode($order_after['extra']));
// Asking for more than remaining quantity must fail.
$over=jl_create_after_sale((int)$order['id'],$uid,'refund','超额测试',[(int)$item['id']=>3]);t('reject excess after sale quantity',is_wp_error($over)&&$over->get_error_code()==='jl_after_sale_quantity',err($over));
// Exchange one remaining item, approve and create replacement.
$exchange=jl_create_after_sale((int)$order['id'],$uid,'exchange','申请换一件',[(int)$item['id']=>1]);t('create exchange',!is_wp_error($exchange),err($exchange));
$exchange_approved=jl_process_after_sale((int)$exchange['id'],'approve','同意换货');t('approve exchange',!is_wp_error($exchange_approved),err($exchange_approved));
$return=jl_submit_return_shipping((int)$exchange['id'],$uid,'测试快递','RETURN090');t('submit return shipping',!is_wp_error($return),err($return));
$received=jl_process_after_sale((int)$exchange['id'],'receive_return','已收到退货');t('receive returned item',!is_wp_error($received),err($received));
$replacement=jl_create_replacement_order((int)$exchange['id'],'补发快递','REPLACE090');t('create replacement order',!is_wp_error($replacement),err($replacement));
$exchange_row=jl_get_after_sale((int)$exchange['id']);t('replacement linked',(int)$exchange_row['replacement_order_id']>0,json_encode($exchange_row));
$shipping=jl_get_shipping_events((int)$order['id'],(int)$exchange['id']);t('return shipping event recorded',count($shipping)>=1,json_encode($shipping));
$msg=jl_add_after_sale_message((int)$exchange['id'],$uid,'请尽快补发');t('after-sale message',!is_wp_error($msg),err($msg));
// Downloads: attachment source, token, range parser and daily cap.
$bits=wp_upload_bits('jl090-download.txt',null,str_repeat('0123456789',200));t('create upload file',empty($bits['error']),$bits['error']??'');
$att=wp_insert_attachment(['post_mime_type'=>'text/plain','post_title'=>'JL090 download','post_status'=>'inherit'],$bits['file']);update_post_meta($product,'_jl_downloads',[['name'=>'测试资源','url'=>$bits['url'],'attachment_id'=>$att,'filename'=>'safe-download.txt','max_uses'=>2,'delivery'=>'proxy']]);
update_option('jl_theme_settings',array_merge(jl_get_settings(),['download_daily_limit_regular'=>1,'download_proxy_enabled'=>true]));jl_get_settings(true);
wp_set_current_user($uid);$token=jl_create_download_token($uid,$product,0);t('create protected token',is_string($token),err($token));$download=is_string($token)?jl_consume_download_token($token):$token;t('consume protected token',!is_wp_error($download),err($download));$source=is_array($download)?jl_resolve_download_source($download):$download;t('resolve local protected source',is_array($source)&&$source['path']===$bits['file'],err($source));$range=jl_parse_download_range(2000);t('full range parse',!is_wp_error($range)&&$range['length']===2000,err($range));$_SERVER['HTTP_RANGE']='bytes=100-199';$range=jl_parse_download_range(2000);unset($_SERVER['HTTP_RANGE']);t('partial range parse',!is_wp_error($range)&&$range['status']===206&&$range['length']===100,err($range));if(is_array($download))jl_finish_download_log((int)$download['log_id'],'completed',2000,2000);$second=jl_create_download_token($uid,$product,0);t('daily download cap',is_wp_error($second)&&$second->get_error_code()==='jl_download_daily_limit',err($second));
// Forum score and native recommendation.
wp_set_current_user(1);$a=wp_insert_post(['post_type'=>'forum_post','post_status'=>'publish','post_title'=>'普通推荐测试','post_content'=>'普通内容','post_author'=>1]);$b=wp_insert_post(['post_type'=>'forum_post','post_status'=>'publish','post_title'=>'精选推荐测试','post_content'=>'精选内容','post_author'=>1]);update_post_meta($a,'_jl_views',100);update_post_meta($b,'_jl_views',100);update_post_meta($b,'_jl_featured',1);$ma=jl_rebuild_forum_metrics($a);$mb=jl_rebuild_forum_metrics($b);t('forum metrics rebuild',!is_wp_error($ma)&&!is_wp_error($mb),err([$ma,$mb]));t('featured score higher',(float)$mb['score']>(float)$ma['score'],json_encode([$ma,$mb]));update_option('jl_theme_settings',array_merge(jl_get_settings(),['meili_enabled'=>false]));jl_get_settings(true);$disabled=jl_meili_search_forum('测试');t('meili disabled safely',is_wp_error($disabled)&&$disabled->get_error_code()==='jl_meili_disabled',err($disabled));
// Schema assertions.
$tables=['after_sale_messages','shipping_events','refund_allocations','forum_metrics'];foreach($tables as $table){$found=$wpdb->get_var($wpdb->prepare('SHOW TABLES LIKE %s',jl_db_table($table)));t('schema '.$table,$found===jl_db_table($table),(string)$found);}
echo "TOTAL=".($pass+$fail)." PASS=$pass FAIL=$fail\n";exit($fail?1:0);
