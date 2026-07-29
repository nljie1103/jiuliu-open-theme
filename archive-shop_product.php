<?php get_header(); ?>
<div class="jl-container">
  <header class="jl-page-header"><div><h1>精选商城</h1><p>发现数字资源、服务与优质商品</p></div></header>
  <div class="jl-grid jl-grid--products">
  <?php if (have_posts()) : while (have_posts()) : the_post(); $price = jl_get_product_price(get_the_ID()); $sales = (int) get_post_meta(get_the_ID(), '_jl_sales', true); ?>
    <article class="jl-product">
      <a href="<?php the_permalink(); ?>" class="jl-product__thumb"><?php if (has_post_thumbnail()) the_post_thumbnail('large'); else echo '<span class="jl-thumb-placeholder">' . jl_ui_icon('package', 36) . '</span>'; ?><span class="jl-product__flag">精选</span></a>
      <div class="jl-product__body"><h2><a href="<?php the_permalink(); ?>"><?php the_title(); ?></a></h2><div class="jl-product__excerpt"><?php the_excerpt(); ?></div><div class="jl-product__meta"><?php if ($price !== '') : ?><div class="jl-price"><small>¥</small><?php echo esc_html($price); ?></div><?php endif; ?><span class="jl-product__sales"><?php echo esc_html(jl_ui_count($sales)); ?> 人已购</span></div></div>
    </article>
  <?php endwhile; the_posts_pagination(); else : echo jl_ui_empty('暂无商品', '商品发布后会显示在这里。', 'store'); endif; ?>
  </div>
</div>
<?php get_footer(); ?>
