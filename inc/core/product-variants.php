<?php
/** Product variants, independent inventory, reviews and merchandising content. */

defined('ABSPATH') || exit;

function jl_get_product_variants(int $product_id, bool $enabled_only = true): array
{
    global $wpdb;
    $where = $enabled_only ? ' AND enabled=1' : '';
    $rows = $wpdb->get_results($wpdb->prepare(
        'SELECT * FROM ' . jl_db_table('product_variants') . " WHERE product_id=%d{$where} ORDER BY sort_order ASC,id ASC",
        $product_id
    ), ARRAY_A);
    if (!is_array($rows)) return [];
    foreach ($rows as &$row) $row['attributes'] = jl_json_decode((string) ($row['attributes'] ?? ''));
    unset($row);
    return $rows;
}

function jl_get_product_variant(int $variant_id, int $product_id = 0, bool $for_update = false): ?array
{
    global $wpdb;
    $table = jl_db_table('product_variants');
    $lock = $for_update ? ' FOR UPDATE' : '';
    $sql = $product_id > 0
        ? $wpdb->prepare("SELECT * FROM {$table} WHERE id=%d AND product_id=%d LIMIT 1{$lock}", $variant_id, $product_id)
        : $wpdb->prepare("SELECT * FROM {$table} WHERE id=%d LIMIT 1{$lock}", $variant_id);
    $row = $wpdb->get_row($sql, ARRAY_A);
    if (!is_array($row)) return null;
    $row['attributes'] = jl_json_decode((string) ($row['attributes'] ?? ''));
    return $row;
}

function jl_save_product_variants(int $product_id, array $rows): array|WP_Error
{
    if (get_post_type($product_id) !== 'shop_product' || !current_user_can('edit_post', $product_id)) return new WP_Error('jl_variant_forbidden', '没有商品规格编辑权限。');
    global $wpdb;
    $table = jl_db_table('product_variants');
    $keep = [];
    foreach (array_slice($rows, 0, 100) as $position => $data) {
        if (!is_array($data)) continue;
        $name = jl_clean_text($data['name'] ?? '', 120);
        if ($name === '') continue;
        $id = max(0, (int) ($data['id'] ?? 0));
        $sku = jl_clean_text($data['sku'] ?? ('JL-' . $product_id . '-' . ($position + 1)), 80);
        $attributes = [];
        $raw_attributes = is_array($data['attributes'] ?? null) ? $data['attributes'] : [];
        foreach ($raw_attributes as $key => $value) {
            $key = jl_clean_text($key, 40); $value = jl_clean_text($value, 80);
            if ($key !== '' && $value !== '') $attributes[$key] = $value;
        }
        $row = [
            'product_id'=>$product_id,'sku'=>$sku,'name'=>$name,'attributes'=>jl_json_encode($attributes),
            'price'=>jl_money(max(0,(float)($data['price']??0))),
            'annual_price'=>($data['annual_price']??'')===''?null:jl_money(max(0,(float)$data['annual_price'])),
            'permanent_price'=>($data['permanent_price']??'')===''?null:jl_money(max(0,(float)$data['permanent_price'])),
            'points_price'=>max(0,(int)($data['points_price']??0)),
            'stock'=>max(-1,(int)($data['stock']??-1)),
            'image_id'=>max(0,(int)($data['image_id']??0)),
            'enabled'=>empty($data['enabled'])?0:1,'sort_order'=>$position,'updated_at'=>jl_now_mysql(),
        ];
        if ($id > 0 && jl_get_product_variant($id, $product_id)) {
            $wpdb->update($table, $row, ['id'=>$id]);
        } else {
            $row['reserved']=0; $row['sold']=0; $row['version']=0; $row['created_at']=jl_now_mysql();
            $ok=$wpdb->insert($table,$row);
            if (!$ok) return new WP_Error('jl_variant_save_failed','商品规格保存失败，SKU 可能重复。');
            $id=(int)$wpdb->insert_id;
        }
        $keep[]=$id;
    }
    if ($keep) {
        $placeholders=implode(',',array_fill(0,count($keep),'%d'));
        $wpdb->query($wpdb->prepare("UPDATE {$table} SET enabled=0 WHERE product_id=%d AND id NOT IN ({$placeholders})",array_merge([$product_id],$keep)));
    } else {
        $wpdb->update($table,['enabled'=>0],['product_id'=>$product_id]);
    }
    do_action('jl_product_variants_saved',$product_id,$keep);
    return jl_get_product_variants($product_id,false);
}

function jl_variant_price(int $variant_id, int $user_id = 0): array|WP_Error
{
    $variant = jl_get_product_variant($variant_id);
    if (!$variant || empty($variant['enabled'])) return new WP_Error('jl_variant_missing','商品规格不存在或已停用。');
    $membership=jl_get_membership($user_id ?: get_current_user_id());
    $price=(float)$variant['price'];
    if ($membership['type']==='permanent' && $variant['permanent_price']!==null) $price=(float)$variant['permanent_price'];
    elseif ($membership['type']==='annual' && $variant['annual_price']!==null) $price=(float)$variant['annual_price'];
    return [
        'title'=>get_the_title((int)$variant['product_id']).' · '.$variant['name'],'price'=>jl_money($price),'points'=>(int)$variant['points_price'],
        'extra'=>['variant_id'=>(int)$variant['id'],'variant_name'=>$variant['name'],'sku'=>$variant['sku'],'attributes'=>$variant['attributes'],'image_id'=>(int)$variant['image_id']],
    ];
}

function jl_variant_available(int $variant_id): ?int
{
    $variant=jl_get_product_variant($variant_id);
    if (!$variant || (int)$variant['stock']<0) return null;
    return max(0,(int)$variant['stock']-(int)$variant['reserved']-(int)$variant['sold']);
}

function jl_reserve_variant_inventory(int $variant_id, int $product_id, int $quantity): true|WP_Error
{
    global $wpdb; $table=jl_db_table('product_variants');
    $row=jl_get_product_variant($variant_id,$product_id,true);
    if (!$row || empty($row['enabled'])) return new WP_Error('jl_variant_missing','商品规格不存在或已停用。');
    if ((int)$row['stock']>=0 && $quantity>((int)$row['stock']-(int)$row['reserved']-(int)$row['sold'])) return new WP_Error('jl_variant_out_of_stock','所选规格库存不足。');
    $ok=$wpdb->query($wpdb->prepare("UPDATE {$table} SET reserved=reserved+%d,version=version+1,updated_at=%s WHERE id=%d",$quantity,jl_now_mysql(),$variant_id));
    return $ok===1?true:new WP_Error('jl_variant_reserve_failed','规格库存保留失败。');
}

function jl_commit_variant_inventory(int $variant_id, int $quantity): true|WP_Error
{
    global $wpdb; $table=jl_db_table('product_variants'); $row=jl_get_product_variant($variant_id,0,true);
    if (!$row || (int)$row['reserved']<$quantity) return new WP_Error('jl_variant_commit_failed','规格库存保留数量异常。');
    $ok=$wpdb->query($wpdb->prepare("UPDATE {$table} SET reserved=reserved-%d,sold=sold+%d,version=version+1,updated_at=%s WHERE id=%d",$quantity,$quantity,jl_now_mysql(),$variant_id));
    return $ok===1?true:new WP_Error('jl_variant_commit_failed','规格库存扣减失败。');
}

function jl_release_variant_inventory(int $variant_id, int $quantity): void
{
    global $wpdb; $table=jl_db_table('product_variants'); $row=jl_get_product_variant($variant_id,0,true); if(!$row)return;
    $release=min($quantity,(int)$row['reserved']); if($release>0)$wpdb->query($wpdb->prepare("UPDATE {$table} SET reserved=reserved-%d,version=version+1,updated_at=%s WHERE id=%d",$release,jl_now_mysql(),$variant_id));
}

function jl_restore_variant_inventory(int $variant_id, int $quantity): void
{
    global $wpdb; $table=jl_db_table('product_variants'); $row=jl_get_product_variant($variant_id,0,true); if(!$row)return;
    $restore=min($quantity,(int)$row['sold']); if($restore>0)$wpdb->query($wpdb->prepare("UPDATE {$table} SET sold=sold-%d,version=version+1,updated_at=%s WHERE id=%d",$restore,jl_now_mysql(),$variant_id));
}

function jl_product_review_summary(int $product_id): array
{
    $comments=get_comments(['post_id'=>$product_id,'status'=>'approve','type'=>'comment','number'=>0]); $count=0;$sum=0;
    foreach($comments as $comment){$rating=(int)get_comment_meta($comment->comment_ID,'_jl_rating',true);if($rating>=1&&$rating<=5){$count++;$sum+=$rating;}}
    return ['count'=>$count,'average'=>$count?round($sum/$count,2):0];
}

add_action('comment_post', static function(int $comment_id,int|string $approved,array $data):void{
    $post_id=(int)($data['comment_post_ID']??0);if(get_post_type($post_id)!=='shop_product')return;
    $rating=max(1,min(5,(int)($_POST['jl_rating']??5)));update_comment_meta($comment_id,'_jl_rating',$rating);
},10,3);

add_filter('comment_form_defaults', static function(array $defaults):array{
    if(!is_singular('shop_product'))return $defaults;
    $defaults['comment_field']='<p class="comment-form-rating"><label for="jl-rating">评分</label><select id="jl-rating" name="jl_rating"><option value="5">5 星</option><option value="4">4 星</option><option value="3">3 星</option><option value="2">2 星</option><option value="1">1 星</option></select></p>'.$defaults['comment_field'];
    return $defaults;
});

add_filter('comment_text', static function(string $text,?WP_Comment $comment=null):string{
    if(!$comment||get_post_type((int)$comment->comment_post_ID)!=='shop_product')return $text;
    $rating=(int)get_comment_meta((int)$comment->comment_ID,'_jl_rating',true);return $rating?'<div class="jl-rating" aria-label="'.$rating.' 星">'.str_repeat('★',$rating).str_repeat('☆',5-$rating).'</div>'.$text:$text;
},15,2);

function jl_product_merchandising(int $product_id): array
{
    $faq=get_post_meta($product_id,'_jl_product_faq',true);$highlights=get_post_meta($product_id,'_jl_product_highlights',true);$specs=get_post_meta($product_id,'_jl_product_specs',true);
    return ['faq'=>is_array($faq)?$faq:[],'highlights'=>is_array($highlights)?$highlights:[],'specs'=>is_array($specs)?$specs:[]];
}

function jl_render_product_variant_selector(int $product_id): string
{
    $variants=jl_get_product_variants($product_id); if(!$variants)return '';
    ob_start();?><section class="jl-variants" data-jl-variants><h3>选择规格</h3><div class="jl-variant-list"><?php foreach($variants as $index=>$variant):$available=jl_variant_available((int)$variant['id']);?><label class="jl-variant-option"><input type="radio" name="jl_variant" value="<?php echo (int)$variant['id']; ?>" data-price="<?php echo esc_attr((string)$variant['price']); ?>" <?php checked($index,0); ?> <?php disabled($available===0); ?>><span><?php if((int)$variant['image_id'])echo wp_get_attachment_image((int)$variant['image_id'],'thumbnail');?><b><?php echo esc_html((string)$variant['name']); ?></b><small>¥<?php echo esc_html((string)$variant['price']); ?><?php if($available!==null):?> · 库存 <?php echo (int)$available;endif;?></small></span></label><?php endforeach;?></div></section><?php return (string)ob_get_clean();
}

add_action('add_meta_boxes_shop_product', static function():void{
    add_meta_box('jl_product_variants','九流：商品多规格','jl_render_product_variants_metabox','shop_product','normal','high');
    add_meta_box('jl_product_merchandising','九流：商品参数、亮点与 FAQ','jl_render_product_merchandising_metabox','shop_product','normal','default');
});

function jl_render_product_variants_metabox(WP_Post $post):void
{
    $rows=jl_get_product_variants($post->ID,false);while(count($rows)<12)$rows[]=['id'=>0,'sku'=>'','name'=>'','price'=>'','annual_price'=>'','permanent_price'=>'','points_price'=>0,'stock'=>-1,'image_id'=>0,'enabled'=>1,'attributes'=>[]];
    echo '<p class="description">每行一个可购买规格。规格库存独立参与事务保留、成交和退款恢复。</p><div class="jl-table-wrap"><table class="widefat striped"><thead><tr><th>启用</th><th>规格名</th><th>SKU</th><th>价格</th><th>年费价</th><th>永久价</th><th>积分</th><th>库存</th><th>图片ID</th><th>属性 JSON</th></tr></thead><tbody>';
    foreach($rows as $i=>$row){echo '<tr><td><input type="hidden" name="jl_variants['.$i.'][id]" value="'.(int)$row['id'].'"><input type="checkbox" name="jl_variants['.$i.'][enabled]" value="1"'.checked(!empty($row['enabled']),true,false).'></td><td><input name="jl_variants['.$i.'][name]" value="'.esc_attr((string)$row['name']).'"></td><td><input name="jl_variants['.$i.'][sku]" value="'.esc_attr((string)$row['sku']).'"></td><td><input type="number" step="0.01" min="0" name="jl_variants['.$i.'][price]" value="'.esc_attr((string)$row['price']).'"></td><td><input type="number" step="0.01" min="0" name="jl_variants['.$i.'][annual_price]" value="'.esc_attr((string)($row['annual_price']??'')).'"></td><td><input type="number" step="0.01" min="0" name="jl_variants['.$i.'][permanent_price]" value="'.esc_attr((string)($row['permanent_price']??'')).'"></td><td><input type="number" min="0" name="jl_variants['.$i.'][points_price]" value="'.(int)$row['points_price'].'"></td><td><input type="number" min="-1" name="jl_variants['.$i.'][stock]" value="'.(int)$row['stock'].'"></td><td><input type="number" min="0" name="jl_variants['.$i.'][image_id]" value="'.(int)$row['image_id'].'"></td><td><input class="widefat" name="jl_variants['.$i.'][attributes_json]" value="'.esc_attr(jl_json_encode((array)$row['attributes'])).'"></td></tr>';}
    echo '</tbody></table></div>';
}

function jl_render_product_merchandising_metabox(WP_Post $post):void
{
    $data=jl_product_merchandising($post->ID);?>
    <p><label>商品亮点（每行一个）<textarea class="widefat" rows="5" name="jl_product_highlights"><?php echo esc_textarea(implode("\n",$data['highlights']));?></textarea></label></p>
    <p><label>商品参数（每行“名称=内容”）<textarea class="widefat" rows="6" name="jl_product_specs"><?php foreach($data['specs'] as $k=>$v)echo esc_textarea($k.'='.$v)."\n";?></textarea></label></p>
    <p><label>常见问题（每两行一组：问题、答案）<textarea class="widefat" rows="8" name="jl_product_faq"><?php foreach($data['faq'] as $item)echo esc_textarea(($item['question']??'')."\n".($item['answer']??''))."\n";?></textarea></label></p><?php
}

add_action('save_post_shop_product', static function(int $post_id):void{
    if(!isset($_POST['jl_post_meta_nonce'])||!wp_verify_nonce((string)$_POST['jl_post_meta_nonce'],'jl_save_post_meta')||!current_user_can('edit_post',$post_id))return;
    $rows=[];foreach((array)($_POST['jl_variants']??[]) as $row){if(!is_array($row))continue;$attrs=json_decode((string)wp_unslash($row['attributes_json']??'{}'),true);$row['attributes']=is_array($attrs)?$attrs:[];$rows[]=$row;}jl_save_product_variants($post_id,$rows);
    $lines=array_values(array_filter(array_map('trim',preg_split('/\R/',sanitize_textarea_field((string)wp_unslash($_POST['jl_product_highlights']??'')))?:[])));update_post_meta($post_id,'_jl_product_highlights',array_slice($lines,0,30));
    $specs=[];foreach(preg_split('/\R/',sanitize_textarea_field((string)wp_unslash($_POST['jl_product_specs']??'')))?:[] as $line){if(!str_contains($line,'='))continue;[$k,$v]=array_map('trim',explode('=',$line,2));if($k!==''&&$v!=='')$specs[jl_clean_text($k,80)]=jl_clean_text($v,300);}update_post_meta($post_id,'_jl_product_specs',$specs);
    $faqLines=array_values(array_filter(array_map('trim',preg_split('/\R/',sanitize_textarea_field((string)wp_unslash($_POST['jl_product_faq']??'')))?:[])));$faq=[];for($i=0;$i<count($faqLines)-1;$i+=2)$faq[]=['question'=>jl_clean_text($faqLines[$i],200),'answer'=>jl_clean_text($faqLines[$i+1],1000)];update_post_meta($post_id,'_jl_product_faq',array_slice($faq,0,30));
},20);
