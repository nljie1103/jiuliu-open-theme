<?php get_header(); ?>
<div class="jl-container jl-page-wrap"><section class="jl-card jl-panel"><div class="jl-section-heading"><h1><?php echo get_query_var('jl_edit_post') ? '编辑文章' : '前台投稿'; ?></h1></div><?php echo do_shortcode('[jl_frontend_post_form post_id="'.(int)get_query_var('jl_edit_post').'"]'); ?></section></div>
<?php get_footer(); ?>
