<?php
$layout = sanitize_key((string) ($args['layout'] ?? jl_get_theme_value('archive_layout', 'grid')));
$category = jl_ui_primary_category();
$views = jl_ui_post_views();
$comments = (int) get_comments_number();
?>
<article <?php post_class('jl-post-card jl-post-card--' . $layout); ?>>
  <?php if ($layout !== 'minimal') : ?>
    <a class="jl-post-card__thumb" href="<?php the_permalink(); ?>" aria-label="<?php the_title_attribute(); ?>">
      <?php if (has_post_thumbnail()) : the_post_thumbnail('large', ['loading' => 'lazy']); else : ?><span class="jl-thumb-placeholder"><?php echo jl_ui_icon('edit', 32); ?></span><?php endif; ?>
      <span class="jl-post-card__overlay"><?php echo jl_ui_post_badges(); ?></span>
    </a>
  <?php endif; ?>
  <div class="jl-post-card__body">
    <?php if ($category && jl_value_enabled(jl_get_theme_value('card_show_category', true))) : ?><a class="jl-post-card__category" href="<?php echo esc_url(get_category_link($category)); ?>"><?php echo esc_html($category->name); ?></a><?php endif; ?>
    <h2><a href="<?php the_permalink(); ?>"><?php the_title(); ?></a></h2>
    <?php if (jl_value_enabled(jl_get_theme_value('card_show_excerpt', true)) && $layout !== 'minimal') : ?><div class="jl-post-card__excerpt"><?php the_excerpt(); ?></div><?php endif; ?>
    <div class="jl-post-card__meta">
      <?php if (jl_value_enabled(jl_get_theme_value('card_show_date', true))) : ?><span><?php echo jl_ui_icon('calendar', 13); ?><?php echo esc_html(get_the_date('m-d')); ?></span><?php endif; ?>
      <?php if ($views > 0) : ?><span><?php echo jl_ui_icon('eye', 13); ?><?php echo esc_html(jl_ui_count($views)); ?></span><?php endif; ?>
      <span><?php echo jl_ui_icon('comment', 13); ?><?php echo esc_html(jl_ui_count($comments)); ?></span>
      <?php if (jl_value_enabled(jl_get_theme_value('card_show_reading_time', true))) : ?><span><?php echo jl_ui_icon('clock', 13); ?><?php echo (int) jl_reading_time(); ?> 分钟</span><?php endif; ?>
    </div>
    <div class="jl-post-card__foot">
      <?php if (jl_value_enabled(jl_get_theme_value('card_show_author', true))) echo jl_ui_author_chip(); ?>
      <a class="jl-read-more" href="<?php the_permalink(); ?>">阅读全文<?php echo jl_ui_icon('arrow', 14); ?></a>
    </div>
  </div>
</article>
