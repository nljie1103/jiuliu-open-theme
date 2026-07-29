<?php get_header(); ?>
<div class="jl-container <?php echo esc_attr(jl_layout_classes('archive')); ?>">
<section><header class="jl-page-header"><div><h1><?php echo esc_html(is_home() ? '最新文章' : wp_strip_all_tags(get_the_archive_title())); ?></h1><p>阅读最新发布的内容与观点</p></div></header>
<div class="jl-post-collection jl-layout-<?php echo esc_attr((string) jl_get_theme_value('archive_layout', 'grid')); ?> jl-cols-<?php echo (int) jl_get_theme_value('archive_columns', 2); ?>">
<?php if (have_posts()) : while (have_posts()) : the_post(); jl_render_post_card(); endwhile; else : echo jl_ui_empty('暂无内容', '发布第一篇文章后会显示在这里。', 'edit'); endif; ?>
</div><?php the_posts_pagination(); ?></section>
<?php if (jl_should_show_sidebar('archive')) : ?><aside class="<?php echo jl_value_enabled(jl_get_theme_value('sidebar_sticky', true)) ? 'is-sticky' : ''; ?>"><?php dynamic_sidebar('primary-sidebar'); ?></aside><?php endif; ?>
</div><?php get_footer(); ?>
