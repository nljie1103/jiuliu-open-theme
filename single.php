<?php get_header(); ?>
<div class="jl-reading-progress" data-jl-reading-progress></div>
<?php $has_sidebar = is_active_sidebar('primary-sidebar') && jl_should_show_sidebar('single'); ?>
<div class="jl-container jl-single-layout <?php echo $has_sidebar ? '' : 'jl-single-layout--full'; ?>"><section>
<?php while (have_posts()) : the_post(); $views = jl_ui_post_views(); ?>
<article <?php post_class('jl-article'); ?>>
  <header class="jl-article__header">
    <div class="jl-kicker"><?php echo jl_ui_icon('tag', 14); ?><?php the_category(' · '); ?></div>
    <h1><?php the_title(); ?></h1>
    <div class="jl-article__meta">
      <?php echo jl_ui_author_chip((int) get_the_author_meta('ID'), 30); ?>
      <span><?php echo jl_ui_icon('calendar', 14); ?><?php echo esc_html(get_the_date()); ?></span>
      <span><?php echo jl_ui_icon('clock', 14); ?><?php echo (int) jl_reading_time(); ?> 分钟阅读</span>
      <?php if ($views > 0) : ?><span><?php echo jl_ui_icon('eye', 14); ?><?php echo esc_html(jl_ui_count($views)); ?></span><?php endif; ?>
      <span><?php echo jl_ui_icon('comment', 14); ?><?php comments_number('0 条评论', '1 条评论', '% 条评论'); ?></span>
    </div>
  </header>
  <?php if (has_post_thumbnail()) : ?><div class="jl-article__cover"><?php the_post_thumbnail('full'); ?></div><?php endif; ?>
  <div class="jl-article__content"><?php the_content(); ?></div><?php wp_link_pages(); ?>
  <footer class="jl-article__footer"><div class="jl-inline-actions"><?php echo do_shortcode('[jl_favorite_button object_type="post" object_id="' . get_the_ID() . '"] [jl_follow_button user_id="' . get_the_author_meta('ID') . '"]'); ?></div><?php the_tags('<div class="jl-tags">', ' ', '</div>'); ?></footer>
</article>
<nav class="jl-post-nav"><?php previous_post_link('%link', '← 上一篇<br><strong>%title</strong>'); next_post_link('%link', '下一篇 →<br><strong>%title</strong>'); ?></nav>
<?php comments_template(); endwhile; ?>
</section><?php if ($has_sidebar) : ?><aside class="<?php echo jl_value_enabled(jl_get_theme_value('sidebar_sticky', true)) ? 'is-sticky' : ''; ?>"><?php dynamic_sidebar('primary-sidebar'); ?></aside><?php endif; ?></div>
<?php get_footer(); ?>
