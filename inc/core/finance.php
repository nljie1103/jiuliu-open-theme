<?php
/** Affiliate commissions, withdrawals, invoices, reports and reconciliation. */

defined('ABSPATH') || exit;

function jl_affiliate_referrer(int $user_id): int
{
    global $wpdb;return (int)$wpdb->get_var($wpdb->prepare('SELECT referrer_id FROM '.jl_db_table('affiliate_relations').' WHERE user_id=%d',$user_id));
}

function jl_set_affiliate_relation(int $user_id,int $referrer_id,string $source=''):true|WP_Error
{
    if($user_id<=0||$referrer_id<=0||$user_id===$referrer_id||!get_userdata($user_id)||!get_userdata($referrer_id))return new WP_Error('jl_affiliate_relation','推广关系无效。');global $wpdb;
    $ok=$wpdb->insert(jl_db_table('affiliate_relations'),['user_id'=>$user_id,'referrer_id'=>$referrer_id,'source'=>jl_clean_text($source,80),'created_at'=>jl_now_mysql()],['%d','%d','%s','%s']);return $ok?true:new WP_Error('jl_affiliate_exists','推广关系已经存在且不可覆盖。');
}

add_action('template_redirect',static function():void{
    if(!jl_value_enabled(jl_get_setting('affiliate_enabled',false))||empty($_GET['ref']))return;$ref=max(0,(int)$_GET['ref']);if($ref>0&&get_userdata($ref)){setcookie('jl_ref',(string)$ref,['expires'=>time()+30*DAY_IN_SECONDS,'path'=>COOKIEPATH?:'/','domain'=>COOKIE_DOMAIN?:'','secure'=>is_ssl(),'httponly'=>true,'samesite'=>'Lax']);$_COOKIE['jl_ref']=(string)$ref;}
},1);
add_action('user_register',static function(int $user_id):void{$ref=(int)($_COOKIE['jl_ref']??0);if($ref>0)jl_set_affiliate_relation($user_id,$ref,'cookie');},20);

function jl_create_order_commissions(array $order):void
{
    if(!jl_value_enabled(jl_get_setting('affiliate_enabled',false))||(float)$order['total']<=0)return;$source=(int)$order['user_id'];$ref1=jl_affiliate_referrer($source);if($ref1<=0)return;global $wpdb;$table=jl_db_table('commissions');$days=max(0,(int)jl_get_setting('commission_maturity_days',15));$matures=gmdate('Y-m-d H:i:s',time()+$days*DAY_IN_SECONDS);$rates=[1=>max(0,min(100,(float)jl_get_setting('commission_level1_rate',10))),2=>max(0,min(100,(float)jl_get_setting('commission_level2_rate',0)))];$beneficiary=$ref1;
    foreach($rates as $level=>$rate){if($beneficiary<=0||$rate<=0)break;$amount=round((float)$order['total']*$rate/100,2);if($amount>0)$wpdb->insert($table,['order_id'=>(int)$order['id'],'beneficiary_id'=>$beneficiary,'source_user_id'=>$source,'level'=>$level,'amount'=>jl_money($amount),'status'=>'pending','matures_at'=>$matures,'created_at'=>jl_now_mysql()],['%d','%d','%d','%d','%s','%s','%s','%s']);$beneficiary=jl_affiliate_referrer($beneficiary);}
}
add_action('jl_order_paid','jl_create_order_commissions',30,1);

function jl_mature_commissions(int $limit=200):array
{
    global $wpdb;$table=jl_db_table('commissions');$ids=$wpdb->get_col($wpdb->prepare("SELECT id FROM {$table} WHERE status='pending' AND matures_at<=%s ORDER BY id ASC LIMIT %d",jl_now_mysql(),max(1,min(1000,$limit))));$credited=0;$failed=0;
    foreach((array)$ids as $id){$result=jl_db_transaction(static function()use($wpdb,$table,$id){$row=$wpdb->get_row($wpdb->prepare("SELECT * FROM {$table} WHERE id=%d FOR UPDATE",$id),ARRAY_A);if(!is_array($row)||$row['status']!=='pending')return true;$credit=jl_adjust_account((int)$row['beneficiary_id'],'commission',$row['amount'],'commission',(int)$row['id'],'commission:mature:'.$row['id'],'推广佣金成熟');if(is_wp_error($credit))return $credit;$updated=$wpdb->update($table,['status'=>'credited','paid_at'=>jl_now_mysql()],['id'=>(int)$row['id'],'status'=>'pending']);return $updated===1?true:new WP_Error('jl_commission_race','佣金状态发生变化。');});if(is_wp_error($result))$failed++;else$credited++;}
    return ['credited'=>$credited,'failed'=>$failed];
}
add_action('jl_daily_maintenance',static function():void{jl_mature_commissions();},20);

add_action('jl_order_refunded',static function(array $order):void{
    global $wpdb;$table=jl_db_table('commissions');$rows=$wpdb->get_results($wpdb->prepare("SELECT * FROM {$table} WHERE order_id=%d AND status IN ('pending','credited') FOR UPDATE",$order['id']),ARRAY_A);foreach((array)$rows as $row){if($row['status']==='pending'){$wpdb->update($table,['status'=>'reversed'],['id'=>(int)$row['id']]);continue;}$debit=jl_adjust_account((int)$row['beneficiary_id'],'commission',-(float)$row['amount'],'commission_refund',(int)$row['id'],'commission:reverse:'.$row['id'],'退款撤销推广佣金');$wpdb->update($table,['status'=>is_wp_error($debit)?'clawback_due':'reversed'],['id'=>(int)$row['id']]);}
},30,1);

function jl_get_user_commissions(int $user_id,int $limit=100):array
{
    global $wpdb;return (array)$wpdb->get_results($wpdb->prepare('SELECT * FROM '.jl_db_table('commissions').' WHERE beneficiary_id=%d ORDER BY id DESC LIMIT %d',$user_id,max(1,min(300,$limit))),ARRAY_A);
}

function jl_request_withdrawal(int $user_id,float $amount,string $method,string $account):array|WP_Error
{
    if(!jl_value_enabled(jl_get_setting('withdrawals_enabled',false)))return new WP_Error('jl_withdraw_disabled','提现功能未启用。');$minimum=max(0,(float)jl_get_setting('withdrawal_minimum',50));if($amount<$minimum)return new WP_Error('jl_withdraw_minimum','提现金额低于最低限额。');$method=sanitize_key($method);if(!in_array($method,['alipay','wechat','paypal','bank'],true))return new WP_Error('jl_withdraw_method','提现方式无效。');$account=jl_clean_text($account,500);if($account==='')return new WP_Error('jl_withdraw_account','请填写收款账号。');
    return jl_db_transaction(static function()use($user_id,$amount,$method,$account){global $wpdb;$fee_rate=max(0,min(100,(float)jl_get_setting('withdrawal_fee_rate',0)));$fee_fixed=max(0,(float)jl_get_setting('withdrawal_fee_fixed',0));$fee=min($amount,round($amount*$fee_rate/100+$fee_fixed,2));$debit=jl_adjust_account($user_id,'commission',-$amount,'withdrawal',0,'withdrawal:reserve:'.$user_id.':'.substr(jl_random_token(12),0,20),'提现申请冻结');if(is_wp_error($debit))return $debit;$ok=$wpdb->insert(jl_db_table('withdrawals'),['user_id'=>$user_id,'amount'=>jl_money($amount),'fee'=>jl_money($fee),'net_amount'=>jl_money($amount-$fee),'method'=>$method,'account'=>jl_encrypt_secret($account,'withdrawal-'.$user_id),'status'=>'requested','created_at'=>jl_now_mysql()],['%d','%s','%s','%s','%s','%s','%s','%s']);if(!$ok)return new WP_Error('jl_withdraw_create','提现申请创建失败。');$id=(int)$wpdb->insert_id;do_action('jl_withdrawal_requested',$id,$user_id,$amount);return ['id'=>$id,'status'=>'requested'];});
}

function jl_process_withdrawal(int $id,string $decision,string $note='',string $provider_txn=''):array|WP_Error
{
    if(!current_user_can('manage_options'))return new WP_Error('jl_withdraw_forbidden','没有提现处理权限。');if(!in_array($decision,['approve','reject'],true))return new WP_Error('jl_withdraw_decision','处理决定无效。');
    return jl_db_transaction(static function()use($id,$decision,$note,$provider_txn){global $wpdb;$table=jl_db_table('withdrawals');$row=$wpdb->get_row($wpdb->prepare("SELECT * FROM {$table} WHERE id=%d FOR UPDATE",$id),ARRAY_A);if(!is_array($row)||$row['status']!=='requested')return new WP_Error('jl_withdraw_state','提现申请不存在或已处理。');if($decision==='reject'){$credit=jl_adjust_account((int)$row['user_id'],'commission',$row['amount'],'withdrawal_reject',$id,'withdrawal:reject:'.$id,'提现驳回退回');if(is_wp_error($credit))return $credit;$status='rejected';}else{$status='paid';}$wpdb->update($table,['status'=>$status,'admin_note'=>sanitize_textarea_field($note),'provider_txn_id'=>jl_clean_text($provider_txn,160),'processed_at'=>jl_now_mysql()],['id'=>$id]);jl_add_notification((int)$row['user_id'],'withdrawal_'.$status,'提现状态更新','提现单 #'.$id.' 已变更为 '.$status.'。','withdrawal',$id);do_action('jl_withdrawal_processed',$id,$status,$row);return array_merge($row,['status'=>$status]);});
}

function jl_request_invoice(int $order_id,int $user_id,array $data):array|WP_Error
{
    $order=jl_get_order($order_id);if(!$order||(int)$order['user_id']!==$user_id||!in_array($order['status'],['paid','completed'],true))return new WP_Error('jl_invoice_order','该订单不能申请发票。');global $wpdb;$type=($data['type']??'personal')==='company'?'company':'personal';$title=jl_clean_text($data['title']??'',191);if($title==='')return new WP_Error('jl_invoice_title','请填写发票抬头。');$tax=jl_clean_text($data['tax_no']??'',80);if($type==='company'&&$tax==='')return new WP_Error('jl_invoice_tax','企业发票需要税号。');$ok=$wpdb->insert(jl_db_table('invoices'),['order_id'=>$order_id,'user_id'=>$user_id,'type'=>$type,'title'=>$title,'tax_no'=>$tax,'email'=>sanitize_email((string)($data['email']??'')),'status'=>'requested','amount'=>$order['total'],'created_at'=>jl_now_mysql()],['%d','%d','%s','%s','%s','%s','%s','%s','%s']);return $ok?['id'=>(int)$wpdb->insert_id,'status'=>'requested']:new WP_Error('jl_invoice_exists','该订单已经申请过发票。');
}

function jl_process_invoice(int $id,string $decision,string $file_url='',string $note=''):array|WP_Error
{
    if(!current_user_can('manage_options'))return new WP_Error('jl_invoice_forbidden','没有发票处理权限。');global $wpdb;$table=jl_db_table('invoices');$row=$wpdb->get_row($wpdb->prepare("SELECT * FROM {$table} WHERE id=%d",$id),ARRAY_A);if(!is_array($row)||$row['status']!=='requested')return new WP_Error('jl_invoice_state','发票申请不存在或已处理。');$status=$decision==='issue'?'issued':'rejected';if($status==='issued'&&!jl_is_http_url($file_url))return new WP_Error('jl_invoice_file','请填写有效的电子发票 URL。');$wpdb->update($table,['status'=>$status,'file_url'=>$status==='issued'?esc_url_raw($file_url):'','admin_note'=>sanitize_textarea_field($note),'processed_at'=>jl_now_mysql()],['id'=>$id]);jl_add_notification((int)$row['user_id'],'invoice_'.$status,'发票状态更新','发票申请 #'.$id.' 已变更为 '.$status.'。','invoice',$id);return array_merge($row,['status'=>$status]);
}

function jl_finance_summary(string $from='',string $to=''):array
{
    global $wpdb;$from=$from?:gmdate('Y-m-01 00:00:00');$to=$to?:gmdate('Y-m-d H:i:s');$orders=jl_db_table('orders');$refunds=jl_db_table('refunds');$commissions=jl_db_table('commissions');$withdrawals=jl_db_table('withdrawals');
    $paid=(array)$wpdb->get_row($wpdb->prepare("SELECT COUNT(*) count,COALESCE(SUM(total),0) gross FROM {$orders} WHERE status IN ('paid','completed','refunding','refunded') AND paid_at BETWEEN %s AND %s",$from,$to),ARRAY_A);$refund=(array)$wpdb->get_row($wpdb->prepare("SELECT COUNT(*) count,COALESCE(SUM(amount),0) total FROM {$refunds} WHERE status='refunded' AND processed_at BETWEEN %s AND %s",$from,$to),ARRAY_A);$commission=(array)$wpdb->get_row($wpdb->prepare("SELECT COALESCE(SUM(amount),0) total FROM {$commissions} WHERE status IN ('pending','credited') AND created_at BETWEEN %s AND %s",$from,$to),ARRAY_A);$withdraw=(array)$wpdb->get_row($wpdb->prepare("SELECT COALESCE(SUM(net_amount),0) total FROM {$withdrawals} WHERE status='paid' AND processed_at BETWEEN %s AND %s",$from,$to),ARRAY_A);$by_method=(array)$wpdb->get_results($wpdb->prepare("SELECT pay_method,COUNT(*) count,SUM(total) total FROM {$orders} WHERE status IN ('paid','completed','refunding','refunded') AND paid_at BETWEEN %s AND %s GROUP BY pay_method",$from,$to),ARRAY_A);
    return ['from'=>$from,'to'=>$to,'orders'=>$paid,'refunds'=>$refund,'commissions'=>$commission,'withdrawals'=>$withdraw,'net'=>jl_money((float)($paid['gross']??0)-(float)($refund['total']??0)-(float)($commission['total']??0)),'by_method'=>$by_method];
}

function jl_payment_reconciliation(int $limit=200):array
{
    global $wpdb;$orders=jl_db_table('orders');$events=jl_db_table('payment_events');$rows=$wpdb->get_results($wpdb->prepare("SELECT o.id,o.order_no,o.pay_method,o.provider_order_id,o.total,o.currency,o.status,COUNT(e.id) event_count FROM {$orders} o LEFT JOIN {$events} e ON e.order_id=o.id AND e.signature_valid=1 WHERE o.pay_method NOT IN ('','balance','points') AND o.status IN ('paid','completed','refunding','refunded') GROUP BY o.id ORDER BY o.id DESC LIMIT %d",max(1,min(1000,$limit))),ARRAY_A);$issues=[];foreach((array)$rows as $row){if((int)$row['event_count']===0)$issues[]=['order_id'=>(int)$row['id'],'order_no'=>$row['order_no'],'issue'=>'已支付外部订单没有已验证回调事件'];if((string)$row['provider_order_id']==='')$issues[]=['order_id'=>(int)$row['id'],'order_no'=>$row['order_no'],'issue'=>'缺少渠道交易号'];}return ['checked'=>count((array)$rows),'issues'=>$issues];
}

add_action('wp_ajax_jl_request_withdrawal',static function():void{jl_verify_ajax_nonce();jl_require_login_json();$r=jl_request_withdrawal(get_current_user_id(),(float)($_POST['amount']??0),sanitize_key((string)($_POST['method']??'')),(string)wp_unslash($_POST['account']??''));jl_send_result($r,'提现申请已提交。');});
add_action('wp_ajax_jl_request_invoice',static function():void{jl_verify_ajax_nonce();jl_require_login_json();$r=jl_request_invoice((int)($_POST['order_id']??0),get_current_user_id(),wp_unslash($_POST));jl_send_result($r,'发票申请已提交。');});

add_action('admin_menu',static function():void{add_submenu_page('jiuliu-business','九流财务','财务与结算','manage_options','jiuliu-finance','jl_render_finance_admin');},20);
function jl_render_finance_admin():void
{
    if(!current_user_can('manage_options'))return;global $wpdb;$tab=sanitize_key((string)($_GET['tab']??'report'));echo '<div class="wrap"><h1>九流财务与结算</h1><nav class="nav-tab-wrapper">';foreach(['report'=>'财务统计','withdrawals'=>'提现','invoices'=>'发票','reconcile'=>'支付对账'] as $k=>$v)echo '<a class="nav-tab '.($tab===$k?'nav-tab-active':'').'" href="'.esc_url(admin_url('admin.php?page=jiuliu-finance&tab='.$k)).'">'.$v.'</a>';echo '</nav>';
    if($tab==='withdrawals'){$rows=$wpdb->get_results('SELECT * FROM '.jl_db_table('withdrawals').' ORDER BY id DESC LIMIT 200',ARRAY_A);echo '<table class="widefat striped"><thead><tr><th>ID</th><th>用户</th><th>金额</th><th>手续费/实付</th><th>方式/账号</th><th>状态</th><th>操作</th></tr></thead><tbody>';foreach((array)$rows as $r){echo '<tr><td>#'.(int)$r['id'].'</td><td>'.(int)$r['user_id'].'</td><td>¥'.esc_html($r['amount']).'</td><td>¥'.esc_html($r['fee']).' / ¥'.esc_html($r['net_amount']).'</td><td>'.esc_html($r['method']).'<br>'.esc_html(jl_decrypt_secret((string)$r['account'],'withdrawal-'.(int)$r['user_id'])).'</td><td>'.esc_html($r['status']).'</td><td>';if($r['status']==='requested'){echo '<form method="post" action="'.esc_url(admin_url('admin-post.php')).'"><input type="hidden" name="action" value="jl_process_withdrawal"><input type="hidden" name="id" value="'.(int)$r['id'].'">';wp_nonce_field('jl_process_withdrawal_'.(int)$r['id']);echo '<input name="provider_txn" placeholder="渠道交易号"><input name="note" placeholder="备注"><button class="button button-primary" name="decision" value="approve">标记已付款</button> <button class="button" name="decision" value="reject">驳回</button></form>';}echo '</td></tr>';}echo '</tbody></table>';
    }elseif($tab==='invoices'){$rows=$wpdb->get_results('SELECT * FROM '.jl_db_table('invoices').' ORDER BY id DESC LIMIT 200',ARRAY_A);echo '<table class="widefat striped"><thead><tr><th>ID</th><th>订单/用户</th><th>抬头</th><th>金额</th><th>邮箱</th><th>状态</th><th>操作</th></tr></thead><tbody>';foreach((array)$rows as $r){echo '<tr><td>#'.(int)$r['id'].'</td><td>#'.(int)$r['order_id'].' / '.(int)$r['user_id'].'</td><td>'.esc_html($r['title']).'<br>'.esc_html($r['tax_no']).'</td><td>¥'.esc_html($r['amount']).'</td><td>'.esc_html($r['email']).'</td><td>'.esc_html($r['status']).'</td><td>';if($r['status']==='requested'){echo '<form method="post" action="'.esc_url(admin_url('admin-post.php')).'"><input type="hidden" name="action" value="jl_process_invoice"><input type="hidden" name="id" value="'.(int)$r['id'].'">';wp_nonce_field('jl_process_invoice_'.(int)$r['id']);echo '<input type="url" name="file_url" placeholder="电子发票 URL"><input name="note" placeholder="备注"><button class="button button-primary" name="decision" value="issue">开具</button> <button class="button" name="decision" value="reject">驳回</button></form>';}echo '</td></tr>';}echo '</tbody></table>';
    }elseif($tab==='reconcile'){$r=jl_payment_reconciliation();echo '<p>检查订单：'.(int)$r['checked'].'；问题：'.count($r['issues']).'</p><pre>'.esc_html(wp_json_encode($r['issues'],JSON_PRETTY_PRINT|JSON_UNESCAPED_UNICODE)).'</pre>';
    }else{$s=jl_finance_summary();echo '<div class="jl-admin-cards"><div><strong>有效支付订单</strong><span>'.(int)$s['orders']['count'].'</span></div><div><strong>总收款</strong><span>¥'.esc_html($s['orders']['gross']).'</span></div><div><strong>退款</strong><span>¥'.esc_html($s['refunds']['total']).'</span></div><div><strong>佣金成本</strong><span>¥'.esc_html($s['commissions']['total']).'</span></div><div><strong>估算净额</strong><span>¥'.esc_html($s['net']).'</span></div></div><h2>按支付方式</h2><pre>'.esc_html(wp_json_encode($s['by_method'],JSON_PRETTY_PRINT|JSON_UNESCAPED_UNICODE)).'</pre>';}
    echo '</div>';
}

add_action('admin_post_jl_process_withdrawal',static function():void{if(!current_user_can('manage_options'))wp_die('无权限');$id=(int)($_POST['id']??0);check_admin_referer('jl_process_withdrawal_'.$id);$r=jl_process_withdrawal($id,sanitize_key((string)($_POST['decision']??'')),sanitize_textarea_field((string)wp_unslash($_POST['note']??'')),jl_clean_text($_POST['provider_txn']??'',160));wp_safe_redirect(add_query_arg(['page'=>'jiuliu-finance','tab'=>'withdrawals','result'=>is_wp_error($r)?'error':'ok'],admin_url('admin.php')));exit;});
add_action('admin_post_jl_process_invoice',static function():void{if(!current_user_can('manage_options'))wp_die('无权限');$id=(int)($_POST['id']??0);check_admin_referer('jl_process_invoice_'.$id);$r=jl_process_invoice($id,sanitize_key((string)($_POST['decision']??'')),esc_url_raw((string)($_POST['file_url']??'')),sanitize_textarea_field((string)wp_unslash($_POST['note']??'')));wp_safe_redirect(add_query_arg(['page'=>'jiuliu-finance','tab'=>'invoices','result'=>is_wp_error($r)?'error':'ok'],admin_url('admin.php')));exit;});

function jl_affiliate_center_shortcode():string
{
    if(!is_user_logged_in())return '<p>请先登录。</p>';$u=get_current_user_id();$account=jl_get_account($u);$rows=jl_get_user_commissions($u,50);ob_start();echo '<section class="jl-affiliate-center"><h3>推广中心</h3><p>推广链接：<code>'.esc_html(add_query_arg('ref',$u,home_url('/'))).'</code></p><p>可提现佣金：<strong>¥'.esc_html($account['commission_balance']).'</strong></p><form data-jl-withdrawal><input type="number" name="amount" min="0" step="0.01" required placeholder="提现金额"><select name="method"><option value="alipay">支付宝</option><option value="wechat">微信</option><option value="paypal">PayPal</option><option value="bank">银行卡</option></select><input name="account" required placeholder="收款账号"><button class="jl-button">申请提现</button><p class="jl-action-message"></p></form><table class="jl-table"><thead><tr><th>订单</th><th>层级</th><th>金额</th><th>状态</th><th>时间</th></tr></thead><tbody>';foreach($rows as $r)echo '<tr><td>#'.(int)$r['order_id'].'</td><td>'.(int)$r['level'].'</td><td>¥'.esc_html($r['amount']).'</td><td>'.esc_html($r['status']).'</td><td>'.esc_html($r['created_at']).'</td></tr>';echo '</tbody></table></section>';return (string)ob_get_clean();
}
add_shortcode('jl_affiliate_center','jl_affiliate_center_shortcode');

add_filter('jl_theme_settings_schema', static function (array $schema): array {
    $schema['finance'] = [
        'title' => '分销、提现与发票',
        'fields' => [
            'affiliate_enabled' => ['label'=>'启用推广返佣','type'=>'checkbox','default'=>false],
            'commission_level1_rate' => ['label'=>'一级佣金比例','type'=>'number','default'=>10,'min'=>0,'max'=>100,'step'=>0.01,'unit'=>'%','depends'=>['affiliate_enabled'=>true]],
            'commission_level2_rate' => ['label'=>'二级佣金比例','type'=>'number','default'=>0,'min'=>0,'max'=>100,'step'=>0.01,'unit'=>'%','depends'=>['affiliate_enabled'=>true]],
            'commission_maturity_days' => ['label'=>'佣金成熟期','type'=>'number','default'=>15,'min'=>0,'max'=>365,'unit'=>'天','depends'=>['affiliate_enabled'=>true]],
            'withdrawals_enabled' => ['label'=>'启用佣金提现','type'=>'checkbox','default'=>false,'depends'=>['affiliate_enabled'=>true]],
            'withdrawal_minimum' => ['label'=>'最低提现金额','type'=>'number','default'=>50,'min'=>0,'step'=>0.01,'unit'=>'元','depends'=>['withdrawals_enabled'=>true]],
            'withdrawal_fee_rate' => ['label'=>'提现手续费比例','type'=>'number','default'=>0,'min'=>0,'max'=>100,'step'=>0.01,'unit'=>'%','depends'=>['withdrawals_enabled'=>true]],
            'withdrawal_fee_fixed' => ['label'=>'固定提现手续费','type'=>'number','default'=>0,'min'=>0,'step'=>0.01,'unit'=>'元','depends'=>['withdrawals_enabled'=>true]],
            'invoice_enabled' => ['label'=>'启用发票申请','type'=>'checkbox','default'=>false],
        ],
    ];
    return $schema;
});
