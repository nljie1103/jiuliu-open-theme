<?php get_header(); ?>
<div class="jl-container jl-page-wrap">
<?php while (have_posts()) : the_post(); ?>
<article class="jl-article"><header class="jl-article__header"><div class="jl-kicker"><?php the_terms(get_the_ID(), 'forum_topic', '', ' · '); ?><?php if (get_post_meta(get_the_ID(), '_jl_sticky', true)) echo ' · 置顶'; ?><?php if (get_post_meta(get_the_ID(), '_jl_featured', true)) echo ' · 精华'; ?></div><h1><?php the_title(); ?></h1><div class="jl-article__meta"><?php echo esc_html(get_the_author()); ?> · <?php echo esc_html(get_the_date()); ?></div></header><div class="jl-article__content"><?php the_content(); ?></div>
<footer class="jl-article__footer"><div class="jl-inline-actions"><?php echo do_shortcode('[jl_favorite_button object_type="forum_post" object_id="' . get_the_ID() . '"] [jl_follow_button user_id="' . get_the_author_meta('ID') . '"]'); ?><?php if (get_current_user_id() === (int) get_the_author_meta('ID') || current_user_can('edit_post', get_the_ID())) : ?><a class="jl-button jl-button--ghost" href="<?php echo esc_url(home_url('/forum/edit/' . get_the_ID() . '/')); ?>">编辑</a><?php endif; ?></div>
<?php if (jl_user_can_manage_forum()) : ?><div class="jl-moderation"><button data-jl-moderate="sticky" data-post-id="<?php echo esc_attr((string) get_the_ID()); ?>">置顶</button><button data-jl-moderate="unsticky" data-post-id="<?php echo esc_attr((string) get_the_ID()); ?>">取消置顶</button><button data-jl-moderate="feature" data-post-id="<?php echo esc_attr((string) get_the_ID()); ?>">设为精华</button><button data-jl-moderate="unfeature" data-post-id="<?php echo esc_attr((string) get_the_ID()); ?>">取消精华</button></div><?php endif; ?></footer></article>
<?php comments_template(); endwhile; ?>
</div>
<?php get_footer(); ?>
