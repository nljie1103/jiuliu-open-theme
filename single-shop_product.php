<?php get_header(); ?>
<div class="jl-container jl-single-layout"><section>
<?php while (have_posts()) : the_post(); $price = jl_get_product_price(get_the_ID()); ?>
<article class="jl-article"><header class="jl-article__header"><div class="jl-kicker"><?php the_terms(get_the_ID(), 'shop_cat', '', ' · '); ?></div><h1><?php the_title(); ?></h1><?php if ($price !== '') : ?><div class="jl-price jl-price--large">¥<?php echo esc_html($price); ?></div><?php endif; ?></header><?php if (has_post_thumbnail()) : ?><div class="jl-article__cover"><?php the_post_thumbnail('full'); ?></div><?php endif; ?><div class="jl-article__content"><?php the_content(); ?></div><div class="jl-notice">此预览版只兼容商品展示；购物车、库存、支付及售后状态机尚未实现。</div></article>
<?php comments_template(); endwhile; ?>
</section><aside><?php if (is_active_sidebar('primary-sidebar')) dynamic_sidebar('primary-sidebar'); ?></aside></div>
<?php get_footer(); ?>
