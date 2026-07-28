<?php get_header(); ?>
<div class="jl-container">
<header class="jl-page-header"><h1>社区论坛</h1><p>兼容显示现有 forum_post 数据。</p></header>
<div class="jl-forum-list">
<?php if (have_posts()) : while (have_posts()) : the_post(); ?>
<article class="jl-forum-row"><div><h2><a href="<?php the_permalink(); ?>"><?php the_title(); ?></a></h2><div class="jl-muted"><?php echo esc_html(get_the_author()); ?> · <?php echo esc_html(get_the_date()); ?></div></div><div><?php comments_number('0回复', '1回复', '%回复'); ?></div></article>
<?php endwhile; the_posts_pagination(); else : ?><p>暂无帖子。</p><?php endif; ?>
</div></div>
<?php get_footer(); ?>
