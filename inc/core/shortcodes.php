<?php
/**
 * Reusable front-end components.
 */

defined('ABSPATH') || exit;

function jl_signin_shortcode(): string
{
    if (!is_user_logged_in()) {
        return '<a class="jl-button" href="' . esc_url(wp_login_url(jl_current_url())) . '">登录后签到</a>';
    }
    $signed = jl_has_signed_today(get_current_user_id());
    return '<div class="jl-inline-action"><button type="button" class="jl-button" data-jl-signin ' . disabled($signed, true, false) . '>' . ($signed ? '今日已签到' : '每日签到') . '</button><span class="jl-action-message" aria-live="polite"></span></div>';
}
add_shortcode('jl_signin', 'jl_signin_shortcode');

function jl_account_shortcode(): string
{
    if (!is_user_logged_in()) return '<p>请先登录。</p>';
    $account = jl_get_account();
    $level = jl_level_from_experience($account['experience']);
    $membership = jl_get_membership();
    $commission = (string) ($account['commission_balance'] ?? '0.00');
    return sprintf(
        '<div class="jl-account-summary"><div><small>余额</small><strong>¥%s</strong></div><div><small>积分</small><strong>%d</strong></div><div><small>推广佣金</small><strong>¥%s</strong></div><div><small>等级</small><strong>%s</strong></div><div><small>会员</small><strong>%s</strong></div></div>',
        esc_html($account['balance']), (int) $account['points'], esc_html($commission), esc_html($level['name']), esc_html(jl_membership_label($membership))
    );
}
add_shortcode('jl_account', 'jl_account_shortcode');

function jl_membership_purchase_buttons(int $plan_id): string
{
    if (!is_user_logged_in()) return '<a class="jl-button" href="' . esc_url(wp_login_url(jl_current_url())) . '">登录后开通</a>';
    $html = '<div class="jl-payment-buttons">';
    foreach (jl_payment_method_choices(false) as $method => $label) {
        $class = $method === 'balance' ? 'jl-button' : 'jl-button jl-button--ghost';
        $html .= '<button type="button" class="' . esc_attr($class) . '" data-jl-buy data-object-type="membership" data-object-id="' . $plan_id . '" data-pay="' . esc_attr($method) . '">' . esc_html($label) . '</button>';
    }
    return $html . '</div>';
}

function jl_membership_shortcode(): string
{
    ob_start(); ?>
    <section class="jl-membership-plans">
        <article class="jl-card"><h3>年费会员</h3><div class="jl-price">¥<?php echo esc_html(jl_membership_plan_price('annual')); ?></div><p>有效期 365 天，续费从当前有效期末继续累加。</p><?php echo jl_membership_purchase_buttons(1); ?></article>
        <article class="jl-card"><h3>永久会员</h3><div class="jl-price">¥<?php echo esc_html(jl_membership_plan_price('permanent')); ?></div><p>永久有效，不会被年费续期降级。</p><?php echo jl_membership_purchase_buttons(2); ?></article>
        <p class="jl-action-message" aria-live="polite"></p>
    </section><?php
    return (string) ob_get_clean();
}
add_shortcode('jl_membership', 'jl_membership_shortcode');

function jl_favorite_button_shortcode(array $atts): string
{
    $atts = shortcode_atts(['object_type' => get_post_type() ?: 'post', 'object_id' => get_the_ID()], $atts, 'jl_favorite_button');
    if (!is_user_logged_in()) {
        return '<a href="' . esc_url(wp_login_url(jl_current_url())) . '">登录后收藏</a>';
    }
    $active = jl_is_favorite(get_current_user_id(), (string) $atts['object_type'], (int) $atts['object_id']);
    return '<button type="button" class="jl-button jl-button--ghost" data-jl-favorite data-object-type="' . esc_attr((string) $atts['object_type']) . '" data-object-id="' . esc_attr((string) $atts['object_id']) . '">' . ($active ? '取消收藏' : '收藏') . '</button>';
}
add_shortcode('jl_favorite_button', 'jl_favorite_button_shortcode');

function jl_follow_button_shortcode(array $atts): string
{
    $atts = shortcode_atts(['user_id' => get_the_author_meta('ID')], $atts, 'jl_follow_button');
    $followed_id = (int) $atts['user_id'];
    if (!is_user_logged_in() || $followed_id === get_current_user_id()) {
        return '';
    }
    $active = jl_is_following(get_current_user_id(), $followed_id);
    return '<button type="button" class="jl-button jl-button--ghost" data-jl-follow data-user-id="' . esc_attr((string) $followed_id) . '">' . ($active ? '取消关注' : '关注') . '</button>';
}
add_shortcode('jl_follow_button', 'jl_follow_button_shortcode');

function jl_cart_shortcode(): string
{
    if (!is_user_logged_in()) return '<p>请先登录后查看购物车。</p>';
    $items = jl_cart_items();
    $methods = jl_payment_method_choices(false);
    ob_start(); ?>
    <section class="jl-cart" data-jl-cart><h2>购物车</h2><?php if (!$items) : ?><p>购物车为空。</p><?php else : ?>
        <div class="jl-table-wrap"><table class="jl-table"><thead><tr><th>商品</th><th>单价</th><th>数量</th><th>小计</th><th></th></tr></thead><tbody><?php foreach ($items as $item) : ?><tr>
            <td><a href="<?php echo esc_url(get_permalink($item['product_id'])); ?>"><?php echo esc_html($item['title']); ?><?php if(!empty($item['variant_name'])): ?><small class="jl-muted"> · <?php echo esc_html($item['variant_name']); ?></small><?php endif; ?></a></td><td>¥<?php echo esc_html($item['unit_price']); ?></td><td><input type="number" min="0" max="999" value="<?php echo esc_attr((string) $item['quantity']); ?>" data-jl-cart-quantity data-product-id="<?php echo (int)$item['product_id']; ?>" data-variant-id="<?php echo (int)$item['variant_id']; ?>"></td><td>¥<?php echo esc_html($item['total']); ?></td><td><button type="button" data-jl-cart-remove data-product-id="<?php echo (int)$item['product_id']; ?>" data-variant-id="<?php echo (int)$item['variant_id']; ?>">移除</button></td>
        </tr><?php endforeach; ?></tbody></table></div>
        <form class="jl-checkout-form" data-jl-checkout><h3>收货信息</h3><input name="name" required placeholder="收货人"><input name="phone" required placeholder="手机号"><input type="email" name="email" value="<?php echo esc_attr((string) wp_get_current_user()->user_email); ?>" placeholder="发货邮箱（自动发货商品可能必填）"><textarea name="address" required placeholder="收货地址"></textarea><input name="coupon_code" placeholder="优惠码（可选）"><label>支付方式<select name="pay_method"><?php foreach ($methods as $key=>$label) : ?><option value="<?php echo esc_attr($key); ?>"><?php echo esc_html($label); ?></option><?php endforeach; ?></select></label><button class="jl-button" type="submit">提交订单</button><p class="jl-action-message" aria-live="polite"></p></form>
    <?php endif; ?></section><?php
    return (string) ob_get_clean();
}
add_shortcode('jl_cart', 'jl_cart_shortcode');

function jl_forum_form_shortcode(array $atts): string
{
    if (!is_user_logged_in()) {
        return '<a class="jl-button" href="' . esc_url(wp_login_url(jl_current_url())) . '">登录后发帖</a>';
    }
    $post_id = max(0, (int) ($atts['post_id'] ?? ($_GET['edit'] ?? 0)));
    $post = $post_id ? get_post($post_id) : null;
    if ($post && ((int) $post->post_author !== get_current_user_id() && !current_user_can('edit_post', $post_id))) {
        return '<p>无权编辑该帖子。</p>';
    }
    $topics = get_terms(['taxonomy' => 'forum_topic', 'hide_empty' => false]);
    $plates = get_posts(['post_type'=>'plate','post_status'=>'publish','numberposts'=>200,'orderby'=>'menu_order title','order'=>'ASC']);
    $selected_plate = $post ? (int) get_post_meta($post_id, '_jl_plate_id', true) : 0;
    $poll = $post ? get_post_meta($post_id, '_jl_poll_options', true) : [];
    ob_start();
    ?><form class="jl-forum-form" method="post" action="<?php echo esc_url(admin_url('admin-post.php')); ?>">
        <input type="hidden" name="action" value="jl_forum_submit"><input type="hidden" name="post_id" value="<?php echo esc_attr((string) $post_id); ?>"><?php wp_nonce_field('jl_forum_submit'); ?>
        <label>标题<input name="title" required maxlength="160" value="<?php echo esc_attr($post ? $post->post_title : ''); ?>"></label>
        <label>所属板块<select name="plate_id"><option value="0">公共区域</option><?php foreach ((array)$plates as $plate) : if (function_exists('jl_can_post_to_plate') && !jl_can_post_to_plate((int)$plate->ID, get_current_user_id()) && (int)$plate->ID!==$selected_plate) continue; ?><option value="<?php echo (int)$plate->ID; ?>" <?php selected($selected_plate,(int)$plate->ID); ?>><?php echo esc_html($plate->post_title); ?></option><?php endforeach; ?></select></label>
        <label>话题<select name="topic"><option value="0">请选择</option><?php foreach ((array) $topics as $topic) : ?><option value="<?php echo esc_attr((string) $topic->term_id); ?>"><?php echo esc_html($topic->name); ?></option><?php endforeach; ?></select></label>
        <label>正文<textarea name="content" required rows="12"><?php echo esc_textarea($post ? $post->post_content : ''); ?></textarea></label>
        <label>投票选项（每行一个，至少两个）<textarea name="poll_options" rows="5"><?php echo esc_textarea(is_array($poll) ? implode("\n", $poll) : ''); ?></textarea></label>
        <?php if (!$post && jl_value_enabled(jl_get_theme_value('forum_allow_bounty',true))) : ?><label>悬赏积分<input type="number" min="0" name="bounty_points" value="0"><small>发布后积分进入托管，采纳回答时发给答主。</small></label><?php endif; ?>
        <?php if (jl_value_enabled(jl_get_theme_value('forum_allow_paid',true))) : ?><label>付费价格（0 为免费）<input type="number" min="0" step="0.01" name="paid_price" value="<?php echo esc_attr((string)($post?get_post_meta($post_id,'_jl_price',true):0)); ?>"></label><label>未购买预览<textarea name="paid_preview" rows="3"><?php echo esc_textarea($post?(string)get_post_meta($post_id,'_jl_preview',true):''); ?></textarea></label><?php endif; ?>
        <button class="jl-button" type="submit"><?php echo $post ? '保存修改' : '发布帖子'; ?></button>
    </form><?php
    return (string) ob_get_clean();
}
add_shortcode('jl_forum_form', 'jl_forum_form_shortcode');

function jl_button_shortcode(array $atts,string $content=''):string
{
    $a=shortcode_atts(['url'=>'#','style'=>'primary','target'=>'_self','rel'=>''], $atts,'jl_button');
    $style=in_array($a['style'],['primary','secondary','ghost'],true)?$a['style']:'primary';$target=$a['target']==='_blank'?'_blank':'_self';$rel=$target==='_blank'?'noopener noreferrer':sanitize_text_field((string)$a['rel']);
    return '<a class="jl-button '.($style!=='primary'?'jl-button--'.$style:'').'" href="'.esc_url($a['url']).'" target="'.$target.'" rel="'.esc_attr($rel).'">'.wp_kses_post(do_shortcode($content)).'</a>';
}
add_shortcode('jl_button','jl_button_shortcode');
function jl_alert_shortcode(array $atts,string $content=''):string{$a=shortcode_atts(['type'=>'info','title'=>''],$atts,'jl_alert');$type=in_array($a['type'],['info','success','warning','danger'],true)?$a['type']:'info';return '<div class="jl-alert jl-alert--'.$type.'">'.($a['title']?'<strong>'.esc_html($a['title']).'</strong>':'').wpautop(wp_kses_post(do_shortcode($content))).'</div>';}
add_shortcode('jl_alert','jl_alert_shortcode');
function jl_posts_shortcode(array $atts):string{$a=shortcode_atts(['count'=>6,'category'=>0,'layout'=>'grid','columns'=>2],$atts,'jl_posts');$q=new WP_Query(['post_type'=>'post','post_status'=>'publish','posts_per_page'=>max(1,min(24,(int)$a['count'])),'cat'=>(int)$a['category']]);ob_start();echo '<div class="jl-post-collection jl-layout-'.esc_attr(sanitize_key($a['layout'])).' jl-cols-'.max(1,min(4,(int)$a['columns'])).'">';while($q->have_posts()){$q->the_post();jl_render_post_card(null,sanitize_key($a['layout']));}echo '</div>';wp_reset_postdata();return (string)ob_get_clean();}
add_shortcode('jl_posts','jl_posts_shortcode');
function jl_products_shortcode(array $atts):string{$a=shortcode_atts(['count'=>4,'columns'=>4],$atts,'jl_products');ob_start();jl_render_home_products(['count'=>max(1,min(24,(int)$a['count'])),'columns'=>max(1,min(4,(int)$a['columns']))]);return (string)ob_get_clean();}
add_shortcode('jl_products','jl_products_shortcode');
function jl_forum_posts_shortcode(array $atts):string{$a=shortcode_atts(['count'=>6,'title'=>''],$atts,'jl_forum_posts');ob_start();jl_render_home_forum(['count'=>max(1,min(24,(int)$a['count']))]);return (string)ob_get_clean();}
add_shortcode('jl_forum_posts','jl_forum_posts_shortcode');
function jl_user_card_shortcode(array $atts):string{$a=shortcode_atts(['user_id'=>get_the_author_meta('ID')],$atts,'jl_user_card');$u=get_userdata((int)$a['user_id']);if(!$u)return '';return '<div class="jl-card jl-user-card">'.get_avatar($u->ID,72).'<div><h3>'.esc_html($u->display_name).'</h3><p>'.esc_html(get_the_author_meta('description',$u->ID)).'</p>'.do_shortcode('[jl_follow_button user_id="'.$u->ID.'"]').' <a class="jl-button jl-button--ghost" href="'.esc_url(add_query_arg(['tab'=>'private','with'=>$u->ID],home_url('/message/'))).'">私信</a></div></div>';}
add_shortcode('jl_user_card','jl_user_card_shortcode');
function jl_private_button_shortcode(array $atts):string{$a=shortcode_atts(['user_id'=>get_the_author_meta('ID'),'label'=>'私信'],$atts,'jl_private_button');$id=(int)$a['user_id'];if(!$id||$id===get_current_user_id())return '';return '<a class="jl-button jl-button--ghost" href="'.esc_url(add_query_arg(['tab'=>'private','with'=>$id],home_url('/message/'))).'">'.esc_html($a['label']).'</a>';}
add_shortcode('jl_private_button','jl_private_button_shortcode');
