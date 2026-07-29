<?php if (post_password_required()) return; ?>
<section class="jl-comments" id="comments">
  <?php if (have_comments()) : ?>
    <h2><?php comments_number('暂无评论', '1条评论', '%条评论'); ?></h2>
    <ol class="comment-list"><?php wp_list_comments(['style' => 'ol', 'short_ping' => true, 'avatar_size' => 48]); ?></ol>
    <?php the_comments_pagination(); ?>
  <?php endif; ?>
  <?php comment_form(); ?>
</section>
