<?php
/** Conservative, repeatable migration utilities for known legacy data shapes. */

defined('ABSPATH') || exit;

function jl_legacy_order_mapping(): array
{
    if (!jl_table_exists('zibpay_order')) return [];
    global $wpdb;
    $table = $wpdb->prefix . 'zibpay_order';
    $columns = (array) $wpdb->get_col("DESCRIBE {$table}", 0);
    $pick = static function(array $candidates) use ($columns): string {
        foreach ($candidates as $candidate) if (in_array($candidate, $columns, true)) return $candidate;
        return '';
    };
    return [
        'table'=>$table,
        'primary'=>$pick(['id','order_id']),
        'user'=>$pick(['user_id','uid']),
        'object'=>$pick(['post_id','object_id','pay_id']),
        'status'=>$pick(['status','pay_status','order_status','payment_status']),
        'order_no'=>$pick(['order_num','order_no','trade_no']),
        'created_at'=>$pick(['create_time','created_at','time']),
        'columns'=>$columns,
    ];
}

function jl_legacy_migration_report(): array
{
    global $wpdb;
    $mapping = jl_legacy_order_mapping();
    $paid = 0;
    if ($mapping && $mapping['user'] && $mapping['object'] && $mapping['status']) {
        $paid_values = array_values(array_filter(array_map('strval', (array) apply_filters('jl_legacy_paid_status_values', ['1','paid','success','completed','finish']))));
        $holders = implode(',', array_fill(0, count($paid_values), '%s'));
        $paid = (int) $wpdb->get_var($wpdb->prepare("SELECT COUNT(*) FROM {$mapping['table']} WHERE CAST({$mapping['status']} AS CHAR) IN ({$holders})", ...$paid_values));
    }
    $legacy_user_meta = ['zibpay_balance','user_balance','balance','points','user_points','integral','zibpay_points','experience','exp','user_exp','vip_level','vip_type','zibpay_vip_level','vip_exp_date','vip_expire_time','zibpay_vip_exp_date'];
    $meta_holders = implode(',', array_fill(0, count($legacy_user_meta), '%s'));
    $users = (int) $wpdb->get_var($wpdb->prepare("SELECT COUNT(DISTINCT user_id) FROM {$wpdb->usermeta} WHERE meta_key IN ({$meta_holders})", ...$legacy_user_meta));
    return [
        'zibll_options_keys'=>count(jl_get_legacy_options()),
        'legacy_order_table'=>!empty($mapping),
        'legacy_order_mapping'=>$mapping,
        'paid_rows_detected'=>$paid,
        'users_with_known_meta'=>$users,
        'native_entitlements'=>(int)$wpdb->get_var('SELECT COUNT(*) FROM '.jl_db_table('entitlements')),
        'notes'=>[
            '只迁移参数形状明确的余额、积分、经验、会员和已支付内容权益。',
            '旧订单金额、支付渠道、退款和财务明细不会在字段不确定时猜测写入。',
            '迁移操作可重复执行，权益使用唯一键避免重复。',
        ],
    ];
}

function jl_migrate_legacy_users(int $limit=500, int $offset=0, bool $dry_run=true): array
{
    $query = new WP_User_Query(['fields'=>'ID','number'=>max(1,min(2000,$limit)),'offset'=>max(0,$offset),'orderby'=>'ID','order'=>'ASC']);
    $result=['scanned'=>0,'accounts'=>0,'memberships'=>0,'dry_run'=>$dry_run,'errors'=>[]];
    foreach ((array)$query->get_results() as $user_id) {
        $user_id=(int)$user_id;$result['scanned']++;
        $legacy_balance=max(0,(float)jl_get_first_user_meta($user_id,['zibpay_balance','user_balance','balance'],0));
        $legacy_points=max(0,(int)jl_get_first_user_meta($user_id,['points','user_points','integral','zibpay_points'],0));
        $legacy_exp=max(0,(int)jl_get_first_user_meta($user_id,['experience','exp','user_exp'],0));
        if($legacy_balance>0||$legacy_points>0||$legacy_exp>0){
            $result['accounts']++;
            if(!$dry_run && !get_user_meta($user_id,'_jl_legacy_account_migrated_at',true)){
                jl_ensure_account($user_id);
                $account=jl_get_account($user_id);
                $is_zero=$account['balance']==='0.00'&&(int)$account['points']===0&&(int)$account['experience']===0;
                $already_equal=$account['balance']===jl_money($legacy_balance)&&(int)$account['points']===$legacy_points&&(int)$account['experience']===$legacy_exp;
                if($is_zero){
                    foreach([['balance',$legacy_balance],['points',$legacy_points],['experience',$legacy_exp]] as [$asset,$amount]){
                        if((float)$amount<=0)continue;
                        $credit=jl_credit_account($user_id,$asset,$amount,'legacy_user_meta',$user_id,'legacy:'.$asset.':'.$user_id,'旧子比用户资产迁移');
                        if(is_wp_error($credit))$result['errors'][]=['user_id'=>$user_id,'asset'=>$asset,'error'=>$credit->get_error_message()];
                    }
                    if(!$result['errors'])update_user_meta($user_id,'_jl_legacy_account_migrated_at',jl_now_mysql());
                }elseif($already_equal){
                    update_user_meta($user_id,'_jl_legacy_account_migrated_at',jl_now_mysql());
                }else{
                    $result['errors'][]=['user_id'=>$user_id,'error'=>'新系统账户已有不同资产，未自动叠加旧值。'];
                }
            }
        }
        $legacy_type=jl_get_first_user_meta($user_id,['vip_level','vip_type','zibpay_vip_level'],'');
        $legacy_expiry=jl_get_first_user_meta($user_id,['vip_exp_date','vip_expire_time','zibpay_vip_exp_date'],'');
        if($legacy_type!==''||$legacy_expiry!==''){
            $result['memberships']++;
            if(!$dry_run){
                $membership=jl_get_membership($user_id);
                update_user_meta($user_id,'_jl_membership_type',$membership['type']);
                update_user_meta($user_id,'_jl_membership_expires_at',$membership['expires_at']);
                update_user_meta($user_id,'_jl_legacy_membership_migrated_at',jl_now_mysql());
            }
        }
    }
    return $result;
}

function jl_migrate_legacy_entitlements(int $limit=500, int $offset=0, bool $dry_run=true): array|WP_Error
{
    $mapping=jl_legacy_order_mapping();
    if(!$mapping||!$mapping['user']||!$mapping['object']||!$mapping['status'])return new WP_Error('jl_legacy_schema_unknown','旧订单表缺少可确认的用户、内容或支付状态字段。');
    global $wpdb;
    $paid_values=array_values(array_filter(array_map('strval',(array)apply_filters('jl_legacy_paid_status_values',['1','paid','success','completed','finish']))));
    $holders=implode(',',array_fill(0,count($paid_values),'%s'));
    $primary=$mapping['primary']?:$mapping['object'];
    $sql="SELECT * FROM {$mapping['table']} WHERE CAST({$mapping['status']} AS CHAR) IN ({$holders}) ORDER BY {$primary} ASC LIMIT %d OFFSET %d";
    $rows=$wpdb->get_results($wpdb->prepare($sql,...array_merge($paid_values,[max(1,min(2000,$limit)),max(0,$offset)])),ARRAY_A);
    $result=['scanned'=>0,'eligible'=>0,'inserted'=>0,'existing'=>0,'skipped'=>0,'dry_run'=>$dry_run];
    foreach((array)$rows as $row){
        $result['scanned']++;$user_id=(int)($row[$mapping['user']]??0);$object_id=(int)($row[$mapping['object']]??0);
        $post=$object_id>0?get_post($object_id):null;
        if($user_id<=0||!$post){$result['skipped']++;continue;}
        $result['eligible']++;
        $object_type=$post->post_type==='forum_post'?'forum':($post->post_type==='shop_product'?'product':'content');
        $exists=(bool)$wpdb->get_var($wpdb->prepare('SELECT id FROM '.jl_db_table('entitlements').' WHERE user_id=%d AND object_type=%s AND object_id=%d AND revoked_at IS NULL LIMIT 1',$user_id,$object_type,$object_id));
        if($exists){$result['existing']++;continue;}
        if($dry_run)continue;
        $legacy_id=$mapping['primary']?(int)($row[$mapping['primary']]??0):0;
        $ok=$wpdb->insert(jl_db_table('entitlements'),[
            'user_id'=>$user_id,'object_type'=>$object_type,'object_id'=>$object_id,'order_id'=>0,'access_type'=>'legacy_purchase','starts_at'=>jl_now_mysql(),'extra'=>jl_json_encode(['legacy_table'=>'zibpay_order','legacy_id'=>$legacy_id,'legacy_order_no'=>$mapping['order_no']?(string)($row[$mapping['order_no']]??''):''])
        ],['%d','%s','%d','%d','%s','%s','%s']);
        if($ok)$result['inserted']++;else $result['skipped']++;
    }
    return $result;
}
