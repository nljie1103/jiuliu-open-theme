<?php get_header(); ?>
<div class="jl-container">
  <header class="jl-page-header"><div><h1>社区论坛</h1><p>分享经验、讨论问题，与社区成员共同成长</p></div><a class="jl-button" data-jl-ripple href="<?php echo esc_url(home_url('/forum/new/')); ?>"><?php echo jl_ui_icon('edit', 16); ?>发布帖子</a></header>
  <?php if (!empty($_GET['submitted'])) : ?><div class="jl-notice">帖子已提交，正在等待审核。</div><?php endif; ?>
  <?php $jl_sort=sanitize_key((string)($_GET['sort']??'recommended')); ?><nav class="jl-forum-sort" aria-label="帖子排序"><?php foreach(['recommended'=>'推荐','newest'=>'最新','comments'=>'热议','unanswered'=>'待回答'] as $value=>$label): ?><a class="<?php echo $jl_sort===$value?'is-active':''; ?>" href="<?php echo esc_url(add_query_arg('sort',$value,get_post_type_archive_link('forum_post'))); ?>"><?php echo esc_html($label); ?></a><?php endforeach; ?></nav>
  <div class="jl-forum-list">
  <?php if (have_posts()) : while (have_posts()) : the_post(); $author_id = (int) get_the_author_meta('ID'); $views = jl_ui_post_views(); ?>
    <article class="jl-forum-row">
      <a class="jl-forum-row__avatar" href="<?php echo esc_url(get_author_posts_url($author_id)); ?>"><?php echo get_avatar($author_id, 44); ?></a>
      <div class="jl-forum-row__main"><div class="jl-forum-row__top"><div class="jl-badges"><?php echo jl_ui_post_badges(); ?></div><h2><a href="<?php the_permalink(); ?>"><?php the_title(); ?></a></h2></div><div class="jl-forum-row__meta"><span><?php echo esc_html(get_the_author()); ?></span><span><?php echo esc_html(human_time_diff(get_the_time('U'), current_time('timestamp'))); ?>前</span><?php if ($views > 0) : ?><span><?php echo jl_ui_icon('eye', 12); ?><?php echo esc_html(jl_ui_count($views)); ?></span><?php endif; ?></div></div>
      <div class="jl-forum-row__stats"><?php echo jl_ui_icon('comment', 15); ?><?php echo (int) get_comments_number(); ?></div>
    </article>
  <?php endwhile; the_posts_pagination(); else : echo jl_ui_empty('社区还没有帖子', '成为第一个发起讨论的人。', 'forum'); endif; ?>
  </div>
</div>
<?php get_footer(); ?>
