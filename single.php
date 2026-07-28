<?php get_header(); ?>
<?php while (have_posts()) : the_post(); ?>
<article <?php post_class('jl-article'); ?>>
  <h1><?php the_title(); ?></h1>
  <div class="jl-card__meta"><?php echo esc_html(get_the_date()); ?></div>
  <div class="jl-article__content"><?php the_content(); ?></div>
</article>
<?php comments_template(); endwhile; ?>
<?php get_footer(); ?>
