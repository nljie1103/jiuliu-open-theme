<?php get_header(); ?>
<div class="jl-container"><header class="jl-page-header"><h1>商城</h1><p>兼容显示现有 shop_product 数据。</p></header>
<div class="jl-grid jl-grid--products">
<?php if (have_posts()) : while (have_posts()) : the_post(); $price = jl_get_product_price(get_the_ID()); ?>
<article class="jl-card jl-product"><a href="<?php the_permalink(); ?>" class="jl-product__thumb"><?php if (has_post_thumbnail()) the_post_thumbnail('large'); ?></a><div class="jl-product__body"><h2><a href="<?php the_permalink(); ?>"><?php the_title(); ?></a></h2><?php if ($price !== '') : ?><div class="jl-price">¥<?php echo esc_html($price); ?></div><?php endif; ?><div><?php the_excerpt(); ?></div></div></article>
<?php endwhile; the_posts_pagination(); else : ?><p>暂无商品。</p><?php endif; ?>
</div></div>
<?php get_footer(); ?>
