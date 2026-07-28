<?php get_header(); ?>
<div class="jl-container jl-layout">
<section>
  <header class="jl-page-header"><h1><?php echo is_home() ? '最新文章' : get_the_archive_title(); ?></h1></header>
  <div class="jl-grid jl-grid--posts">
    <?php if (have_posts()) : while (have_posts()) : the_post(); get_template_part('template-parts/post', 'card'); endwhile; else : ?><p>暂无内容。</p><?php endif; ?>
  </div>
  <?php the_posts_pagination(); ?>
</section>
<aside><?php if (is_active_sidebar('primary-sidebar')) dynamic_sidebar('primary-sidebar'); ?></aside>
</div>
<?php get_footer(); ?>
