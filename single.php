<?php get_header(); ?>
<div class="jl-container jl-single-layout"><section>
<?php while (have_posts()) : the_post(); ?>
<article <?php post_class('jl-article'); ?>>
  <header class="jl-article__header"><div class="jl-kicker"><?php the_category(' · '); ?></div><h1><?php the_title(); ?></h1><div class="jl-article__meta"><?php echo esc_html(get_the_date()); ?> · <?php echo esc_html(get_the_author()); ?> · <?php comments_number('0条评论', '1条评论', '%条评论'); ?></div></header>
  <?php if (has_post_thumbnail()) : ?><div class="jl-article__cover"><?php the_post_thumbnail('full'); ?></div><?php endif; ?>
  <div class="jl-article__content"><?php the_content(); ?></div><?php wp_link_pages(); ?>
  <footer class="jl-article__footer"><div class="jl-inline-actions"><?php echo do_shortcode('[jl_favorite_button object_type="post" object_id="' . get_the_ID() . '"] [jl_follow_button user_id="' . get_the_author_meta('ID') . '"]'); ?></div><?php the_tags('<div class="jl-tags">', ' ', '</div>'); ?></footer>
</article>
<nav class="jl-post-nav"><?php previous_post_link('%link', '← %title'); next_post_link('%link', '%title →'); ?></nav>
<?php comments_template(); endwhile; ?>
</section><aside><?php if (is_active_sidebar('primary-sidebar')) dynamic_sidebar('primary-sidebar'); ?></aside></div>
<?php get_footer(); ?>
