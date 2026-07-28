<?php get_header(); ?>
<div class="jl-container"><header class="jl-page-header"><div><h1>社区论坛</h1><p>发布、编辑、审核、投票、置顶与精华均由独立代码实现。</p></div><a class="jl-button" href="<?php echo esc_url(home_url('/forum/new/')); ?>">发布帖子</a></header>
<?php if (!empty($_GET['submitted'])) : ?><div class="jl-notice">帖子已提交，正在等待审核。</div><?php endif; ?>
<div class="jl-forum-list"><?php if (have_posts()) : while (have_posts()) : the_post(); ?>
<article class="jl-forum-row"><div><div class="jl-badges"><?php if (get_post_meta(get_the_ID(), '_jl_sticky', true)) : ?><span>置顶</span><?php endif; ?><?php if (get_post_meta(get_the_ID(), '_jl_featured', true)) : ?><span>精华</span><?php endif; ?></div><h2><a href="<?php the_permalink(); ?>"><?php the_title(); ?></a></h2><div class="jl-muted"><?php echo esc_html(get_the_author()); ?> · <?php echo esc_html(get_the_date()); ?></div></div><div><?php comments_number('0回复', '1回复', '%回复'); ?></div></article>
<?php endwhile; the_posts_pagination(); else : ?><p>暂无帖子。</p><?php endif; ?></div></div>
<?php get_footer(); ?>
