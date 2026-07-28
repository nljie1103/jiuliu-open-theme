<?php get_header(); ?>
<div class="jl-container jl-page-wrap">
<?php while (have_posts()) : the_post(); ?>
<article class="jl-article"><header class="jl-article__header"><div class="jl-kicker"><?php the_terms(get_the_ID(), 'forum_topic', '', ' · '); ?></div><h1><?php the_title(); ?></h1><div class="jl-article__meta"><?php echo esc_html(get_the_author()); ?> · <?php echo esc_html(get_the_date()); ?></div></header><div class="jl-article__content"><?php the_content(); ?></div></article>
<?php comments_template(); endwhile; ?>
</div>
<?php get_footer(); ?>
