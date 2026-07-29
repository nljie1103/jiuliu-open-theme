<?php $layout=sanitize_key((string)($args['layout']??jl_get_theme_value('archive_layout','grid'))); ?>
<article <?php post_class('jl-card jl-post-card jl-post-card--'.$layout); ?>>
  <?php if ($layout!=='minimal') : ?><a class="jl-post-card__thumb" href="<?php the_permalink(); ?>"><?php if(has_post_thumbnail()):the_post_thumbnail('large',['loading'=>'lazy']);else:?><span class="jl-thumb-placeholder"></span><?php endif;?></a><?php endif; ?>
  <div class="jl-post-card__body">
    <div class="jl-post-card__meta">
      <?php if(jl_value_enabled(jl_get_theme_value('card_show_date',true))):?><span><?php echo esc_html(get_the_date());?></span><?php endif;?>
      <?php if(jl_value_enabled(jl_get_theme_value('card_show_category',true))):?><span><?php the_category(' / ');?></span><?php endif;?>
      <?php if(jl_value_enabled(jl_get_theme_value('card_show_reading_time',true))):?><span><?php echo jl_reading_time();?> 分钟</span><?php endif;?>
    </div>
    <h2><a href="<?php the_permalink(); ?>"><?php the_title(); ?></a></h2>
    <?php if(jl_value_enabled(jl_get_theme_value('card_show_excerpt',true))&&$layout!=='minimal'):?><div class="jl-post-card__excerpt"><?php the_excerpt();?></div><?php endif;?>
    <div class="jl-post-card__foot"><?php if(jl_value_enabled(jl_get_theme_value('card_show_author',true))):?><span><?php echo esc_html(get_the_author());?></span><?php endif;?><a href="<?php the_permalink();?>">阅读全文 →</a></div>
  </div>
</article>
