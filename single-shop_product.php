<?php get_header(); ?>
<div class="jl-container jl-single-layout"><section>
<?php while (have_posts()) : the_post(); $pricing = jl_resolve_object_price('product', get_the_ID(), get_current_user_id()); $price = is_wp_error($pricing) ? '0.00' : $pricing['price']; $stock = jl_inventory_available(get_the_ID()); ?>
<article class="jl-article"><header class="jl-article__header"><div class="jl-kicker"><?php the_terms(get_the_ID(), 'shop_cat', '', ' · '); ?></div><h1><?php the_title(); ?></h1><div class="jl-price jl-price--large">¥<?php echo esc_html($price); ?></div><?php if ($stock !== null) : ?><div class="jl-muted">可售库存：<?php echo esc_html((string) $stock); ?></div><?php endif; ?></header>
<?php if (has_post_thumbnail()) : ?><div class="jl-article__cover"><?php the_post_thumbnail('full'); ?></div><?php endif; ?><div class="jl-article__content"><?php the_content(); ?></div>
<div class="jl-product-actions"><?php if (is_user_logged_in()) : ?><button type="button" class="jl-button" data-jl-cart-add data-product-id="<?php echo esc_attr((string) get_the_ID()); ?>">加入购物车</button><button type="button" class="jl-button jl-button--secondary" data-jl-buy data-object-type="product" data-object-id="<?php echo esc_attr((string) get_the_ID()); ?>" data-pay="balance">余额直接购买</button><?php else : ?><a class="jl-button" href="<?php echo esc_url(wp_login_url(get_permalink())); ?>">登录后购买</a><?php endif; ?><span class="jl-action-message" aria-live="polite"></span></div>
</article><?php comments_template(); endwhile; ?>
</section><aside><?php if (is_active_sidebar('primary-sidebar')) dynamic_sidebar('primary-sidebar'); ?></aside></div>
<?php get_footer(); ?>
