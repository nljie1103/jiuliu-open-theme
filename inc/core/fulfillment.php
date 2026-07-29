<?php
/** Virtual goods, card/code inventory, and automatic delivery. */

defined('ABSPATH') || exit;

function jl_product_delivery_config(int $product_id): array
{
    $mode=(string)get_post_meta($product_id,'_jl_delivery_mode',true);if(!in_array($mode,['manual','text','codes'],true))$mode='manual';
    return ['mode'=>$mode,'content'=>(string)get_post_meta($product_id,'_jl_delivery_content',true),'email_mode'=>(string)(get_post_meta($product_id,'_jl_delivery_email_mode',true)?:'optional'),'code_label'=>(string)(get_post_meta($product_id,'_jl_code_label',true)?:'卡密')];
}

function jl_import_license_codes(int $product_id,string $raw,string $label='卡密'):array|WP_Error
{
    if(!current_user_can('edit_post',$product_id))return new WP_Error('jl_code_forbidden','没有卡密管理权限。');global $wpdb;$table=jl_db_table('license_codes');$added=0;$duplicates=0;$invalid=0;
    foreach(preg_split('/\r\n|\r|\n/',trim($raw)) as $line){$code=trim($line);if($code==='')continue;if(strlen($code)>1000){$invalid++;continue;}$hash=hash('sha256',$product_id.'|'.$code);$ok=$wpdb->insert($table,['product_id'=>$product_id,'code_hash'=>$hash,'code_cipher'=>jl_encrypt_secret($code,'license-'.$product_id),'label'=>jl_clean_text($label,80),'status'=>'available','created_at'=>jl_now_mysql()],['%d','%s','%s','%s','%s','%s']);if($ok)$added++;else$duplicates++;}
    return ['added'=>$added,'duplicates'=>$duplicates,'invalid'=>$invalid];
}

function jl_license_code_stock(int $product_id):array
{
    global $wpdb;$table=jl_db_table('license_codes');$rows=$wpdb->get_results($wpdb->prepare("SELECT status,COUNT(*) total FROM {$table} WHERE product_id=%d GROUP BY status",$product_id),ARRAY_A);$result=['available'=>0,'assigned'=>0,'disabled'=>0];foreach((array)$rows as $row)$result[(string)$row['status']]=(int)$row['total'];return $result;
}

function jl_assign_license_codes(int $product_id,int $order_id,int $user_id,int $quantity):array|WP_Error
{
    global $wpdb;$table=jl_db_table('license_codes');$quantity=max(1,$quantity);$rows=$wpdb->get_results($wpdb->prepare("SELECT * FROM {$table} WHERE product_id=%d AND status='available' ORDER BY id ASC LIMIT %d FOR UPDATE",$product_id,$quantity),ARRAY_A);if(count((array)$rows)<$quantity)return new WP_Error('jl_codes_out_of_stock','自动发货卡密库存不足。');$delivered=[];
    foreach($rows as $row){$updated=$wpdb->update($table,['status'=>'assigned','order_id'=>$order_id,'user_id'=>$user_id,'assigned_at'=>jl_now_mysql()],['id'=>(int)$row['id'],'status'=>'available'],['%s','%d','%d','%s'],['%d','%s']);if($updated!==1)return new WP_Error('jl_code_race','卡密库存发生并发变化，请重试。');$code=jl_decrypt_secret((string)$row['code_cipher'],'license-'.$product_id);if($code==='')return new WP_Error('jl_code_decrypt','卡密解密失败。');$delivered[]=['id'=>(int)$row['id'],'label'=>(string)$row['label'],'code'=>$code];}
    return $delivered;
}

function jl_fulfill_product_delivery(array $order,array $item):true|WP_Error
{
    $product_id=(int)$item['object_id'];$cfg=jl_product_delivery_config($product_id);if($cfg['mode']==='manual')return true;$delivery=['product_id'=>$product_id,'title'=>(string)$item['title'],'mode'=>$cfg['mode'],'content'=>wp_kses_post($cfg['content']),'codes'=>[],'delivered_at'=>jl_now_mysql()];
    if($cfg['mode']==='codes'){$codes=jl_assign_license_codes($product_id,(int)$order['id'],(int)$order['user_id'],(int)$item['quantity']);if(is_wp_error($codes))return $codes;$delivery['codes']=$codes;}
    global $wpdb;$fresh=jl_get_order((int)$order['id'],true);if(!$fresh)return new WP_Error('jl_delivery_order','自动发货读取订单失败。');$extra=(array)$fresh['extra'];$extra['deliveries']=(array)($extra['deliveries']??[]);$extra['deliveries'][]=$delivery;$wpdb->update(jl_db_table('orders'),['extra'=>jl_json_encode($extra)],['id'=>(int)$order['id']],['%s'],['%d']);
    $message='订单 '.$order['order_no'].' 已自动发货。';if($cfg['content']!=='')$message.=' 请在订单详情查看使用说明。';jl_add_notification((int)$order['user_id'],'auto_delivery','商品已自动发货',$message,'order',(int)$order['id']);do_action('jl_product_auto_delivered',$order,$item,$delivery);return true;
}

function jl_restore_license_codes(int $order_id):void
{
    global $wpdb;$wpdb->query($wpdb->prepare("UPDATE ".jl_db_table('license_codes')." SET status='available',order_id=0,user_id=0,assigned_at=NULL WHERE order_id=%d AND status='assigned'",$order_id));
}
add_action('jl_order_refunded',static function(array $order):void{if(jl_value_enabled(jl_get_setting('shop_code_refund_restore',true)))jl_restore_license_codes((int)$order['id']);},20,1);

function jl_order_deliveries(array $order):array { return (array)($order['extra']['deliveries']??[]); }
function jl_render_order_deliveries(array $order):string
{
    $deliveries=jl_order_deliveries($order);if(!$deliveries)return '';ob_start();echo '<div class="jl-deliveries"><h4>自动发货内容</h4>';
    foreach($deliveries as $delivery){echo '<article class="jl-delivery"><strong>'.esc_html((string)($delivery['title']??'商品')).'</strong>';if(!empty($delivery['content']))echo '<div class="jl-delivery-content">'.wp_kses_post((string)$delivery['content']).'</div>';foreach((array)($delivery['codes']??[]) as $code)echo '<p><span>'.esc_html((string)($code['label']??'卡密')).'</span> <code>'.esc_html((string)($code['code']??'')).'</code></p>';echo '</article>';}
    echo '</div>';return (string)ob_get_clean();
}

add_action('add_meta_boxes',static function():void{add_meta_box('jl_auto_delivery','九流：自动发货与卡密','jl_render_auto_delivery_metabox','shop_product','normal','default');});
function jl_render_auto_delivery_metabox(WP_Post $post):void
{
    wp_nonce_field('jl_save_delivery','jl_delivery_nonce');$cfg=jl_product_delivery_config($post->ID);$stock=jl_license_code_stock($post->ID);
    echo '<p><label>发货方式 <select name="jl_delivery_mode"><option value="manual"'.selected($cfg['mode'],'manual',false).'>人工发货</option><option value="text"'.selected($cfg['mode'],'text',false).'>自动发送固定内容</option><option value="codes"'.selected($cfg['mode'],'codes',false).'>自动分配卡密</option></select></label></p>';
    echo '<p><label>邮箱要求 <select name="jl_delivery_email_mode"><option value="required"'.selected($cfg['email_mode'],'required',false).'>必填</option><option value="optional"'.selected($cfg['email_mode'],'optional',false).'>选填</option><option value="disabled"'.selected($cfg['email_mode'],'disabled',false).'>关闭</option></select></label></p>';
    echo '<p><label>发货说明 / 使用教程<textarea class="widefat" rows="5" name="jl_delivery_content">'.esc_textarea($cfg['content']).'</textarea></label></p>';
    echo '<p><label>卡密显示名称 <input name="jl_code_label" value="'.esc_attr($cfg['code_label']).'"></label>　当前库存：可用 '.(int)$stock['available'].'，已发 '.(int)$stock['assigned'].'</p>';
    echo '<p><label>批量导入卡密（每行一条）<textarea class="widefat code" rows="8" name="jl_import_codes"></textarea></label></p><p class="description">卡密以站点密钥加密保存；重复内容会跳过。商品退款后已分配卡密会恢复为可用，请结合实际业务判断是否允许退款。</p>';
}
add_action('save_post_shop_product',static function(int $post_id):void{
    if(!isset($_POST['jl_delivery_nonce'])||!wp_verify_nonce((string)$_POST['jl_delivery_nonce'],'jl_save_delivery')||!current_user_can('edit_post',$post_id))return;$mode=sanitize_key((string)($_POST['jl_delivery_mode']??'manual'));if(!in_array($mode,['manual','text','codes'],true))$mode='manual';update_post_meta($post_id,'_jl_delivery_mode',$mode);$email=sanitize_key((string)($_POST['jl_delivery_email_mode']??'optional'));if(!in_array($email,['required','optional','disabled'],true))$email='optional';update_post_meta($post_id,'_jl_delivery_email_mode',$email);update_post_meta($post_id,'_jl_delivery_content',wp_kses_post((string)wp_unslash($_POST['jl_delivery_content']??'')));update_post_meta($post_id,'_jl_code_label',jl_clean_text($_POST['jl_code_label']??'卡密',80));$codes=(string)wp_unslash($_POST['jl_import_codes']??'');if(trim($codes)!=='')jl_import_license_codes($post_id,$codes,(string)get_post_meta($post_id,'_jl_code_label',true));
});

add_filter('jl_theme_settings_schema',static function(array $schema):array{$schema['shop']['fields']['shop_auto_delivery']=['label'=>'启用虚拟商品自动发货','type'=>'checkbox','default'=>true,'depends'=>['shop_enabled'=>true]];$schema['shop']['fields']['shop_code_refund_restore']=['label'=>'退款后恢复卡密库存','type'=>'checkbox','default'=>true,'depends'=>['shop_auto_delivery'=>true]];return $schema;});
