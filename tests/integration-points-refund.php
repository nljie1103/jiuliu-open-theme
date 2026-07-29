<?php
$_SERVER['REMOTE_ADDR']='127.0.0.1';$_SERVER['HTTP_USER_AGENT']='JiuliuPointsTest/0.9';
if (getenv('JL_ALLOW_DESTRUCTIVE_TESTS') !== '1') { fwrite(STDERR, "Set JL_ALLOW_DESTRUCTIVE_TESTS=1 for an isolated test site.\n"); exit(2); }
$wp_load = getenv('JL_WP_LOAD') ?: '';
if ($wp_load === '' || !is_file($wp_load)) { fwrite(STDERR, "Set JL_WP_LOAD to wp-load.php.\n"); exit(2); }
require $wp_load;
function out($n,$ok,$d=''){echo ($ok?'PASS ':'FAIL ').$n.($d?' '.$d:'')."\n";if(!$ok)$GLOBALS['bad']=1;}
$login='jl090p_'.wp_generate_password(6,false,false);$uid=wp_create_user($login,'TestPass!123',$login.'@example.test');out('user',!is_wp_error($uid));$uid=(int)$uid;
wp_set_current_user(1);$c=jl_credit_account($uid,'points',200,'test',0,'jl090p:seed:'.$uid,'seed');out('seed',!is_wp_error($c));
$posts=[];foreach(['A','B'] as $x){$id=wp_insert_post(['post_type'=>'post','post_status'=>'publish','post_title'=>'积分内容'.$x,'post_content'=>'x']);update_post_meta($id,'_jl_access_type','points');update_post_meta($id,'_jl_points_price',50);$posts[]=$id;}
$o=jl_create_order($uid,'cart',[['object_type'=>'content','object_id'=>$posts[0],'quantity'=>1],['object_type'=>'content','object_id'=>$posts[1],'quantity'=>1]],[]);out('order',!is_wp_error($o),is_wp_error($o)?$o->get_error_message():'');
$p=jl_pay_order_with_points((int)$o['id'],$uid);out('pay',!is_wp_error($p),is_wp_error($p)?$p->get_error_message():'');
$a=jl_get_account($uid);out('points after pay',(int)$a['points']===100,json_encode($a));
$items=jl_get_order_items((int)$o['id']);$sale=jl_create_after_sale((int)$o['id'],$uid,'refund','退其中一项',[(int)$items[0]['id']=>1]);out('sale',!is_wp_error($sale),is_wp_error($sale)?$sale->get_error_message():'');
$ap=jl_process_after_sale((int)$sale['id'],'approve','ok');out('approve',!is_wp_error($ap),is_wp_error($ap)?$ap->get_error_message():'');
$r=jl_process_after_sale((int)$sale['id'],'refund','points');out('refund',!is_wp_error($r),is_wp_error($r)?$r->get_error_message():'');
$a=jl_get_account($uid);out('partial points refund',(int)$a['points']===150,json_encode($a));
$row=jl_get_after_sale((int)$sale['id']);out('approved points amount',(float)$row['approved_amount']===0.0,json_encode($row));
exit(!empty($GLOBALS['bad'])?1:0);
