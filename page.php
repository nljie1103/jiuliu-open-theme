<?php get_header(); ?>
<div class="jl-container jl-page-wrap">
<?php while (have_posts()) : the_post(); ?>
<article <?php post_class('jl-article'); ?>><header class="jl-article__header"><div class="jl-kicker"><?php echo jl_ui_icon('edit', 14); ?>页面</div><h1><?php the_title(); ?></h1></header><?php if (has_post_thumbnail()) : ?><div class="jl-article__cover"><?php the_post_thumbnail('full'); ?></div><?php endif; ?><div class="jl-article__content"><?php the_content(); ?></div></article>
<?php comments_template(); endwhile; ?>
</div>
<?php get_footer(); ?>
