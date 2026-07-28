<?php get_header(); ?>
<section class="jl-list">
<?php if (have_posts()) : while (have_posts()) : the_post(); ?>
  <article <?php post_class('jl-card'); ?>>
    <h2 class="jl-card__title"><a href="<?php the_permalink(); ?>"><?php the_title(); ?></a></h2>
    <div class="jl-card__meta"><?php echo esc_html(get_the_date()); ?></div>
    <div class="jl-card__excerpt"><?php the_excerpt(); ?></div>
  </article>
<?php endwhile; the_posts_pagination(); else : ?>
  <p><?php esc_html_e('暂无内容。', 'jiuliu-open'); ?></p>
<?php endif; ?>
</section>
<?php get_footer(); ?>
