<?php get_header(); ?>
<?php foreach (jl_get_home_modules() as $module) jl_render_home_module($module); ?>
<?php if (jl_should_show_sidebar('home')) : ?>
<div class="jl-container jl-home-sidebar"><aside class="<?php echo jl_value_enabled(jl_get_theme_value('sidebar_sticky',true))?'is-sticky':''; ?>"><?php dynamic_sidebar('primary-sidebar'); ?></aside></div>
<?php endif; ?>
<?php get_footer(); ?>
