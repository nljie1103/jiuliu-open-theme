<?php get_header(); ?>
<div class="jl-container jl-page-wrap">
<?php while (have_posts()) : the_post(); ?>
<article <?php post_class('jl-article'); ?>><header class="jl-article__header"><h1><?php the_title(); ?></h1></header><div class="jl-article__content"><?php the_content(); ?></div></article>
<?php comments_template(); endwhile; ?>
</div>
<?php get_footer(); ?>
