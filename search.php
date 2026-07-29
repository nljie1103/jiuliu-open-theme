<?php get_header(); ?>
<div class="jl-container <?php echo esc_attr(jl_layout_classes('search')); ?>">
<section><header class="jl-page-header"><div><h1>搜索“<?php echo esc_html(get_search_query()); ?>”</h1><p>找到 <?php echo (int) $wp_query->found_posts; ?> 条相关结果</p></div></header>
<div class="jl-post-collection jl-layout-<?php echo esc_attr((string) jl_get_theme_value('archive_layout', 'grid')); ?> jl-cols-<?php echo (int) jl_get_theme_value('archive_columns', 2); ?>">
<?php if (have_posts()) : while (have_posts()) : the_post(); jl_render_post_card(); endwhile; else : echo jl_ui_empty('没有找到相关内容', '尝试使用更简短的关键词重新搜索。', 'search'); endif; ?>
</div><?php the_posts_pagination(); ?></section>
<?php if (jl_should_show_sidebar('search')) : ?><aside class="<?php echo jl_value_enabled(jl_get_theme_value('sidebar_sticky', true)) ? 'is-sticky' : ''; ?>"><?php dynamic_sidebar('primary-sidebar'); ?></aside><?php endif; ?>
</div><?php get_footer(); ?>
