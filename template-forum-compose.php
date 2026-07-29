<?php get_header(); ?>
<div class="jl-container jl-page-wrap">
<section class="jl-card jl-form-card"><h1><?php echo get_query_var('jl_edit_forum_post') ? '编辑帖子' : '发布帖子'; ?></h1><?php echo do_shortcode('[jl_forum_form post_id="' . (int) get_query_var('jl_edit_forum_post') . '"]'); ?></section>
</div>
<?php get_footer(); ?>
