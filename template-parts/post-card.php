<article <?php post_class('jl-card jl-post-card'); ?>>
  <a class="jl-post-card__thumb" href="<?php the_permalink(); ?>">
    <?php if (has_post_thumbnail()) : the_post_thumbnail('large', ['loading' => 'lazy']); else : ?><span class="jl-thumb-placeholder"></span><?php endif; ?>
  </a>
  <div class="jl-post-card__body">
    <div class="jl-post-card__meta"><span><?php echo esc_html(get_the_date()); ?></span><span><?php the_category(' / '); ?></span></div>
    <h2><a href="<?php the_permalink(); ?>"><?php the_title(); ?></a></h2>
    <div class="jl-post-card__excerpt"><?php the_excerpt(); ?></div>
    <div class="jl-post-card__foot"><span><?php echo esc_html(get_the_author()); ?></span><a href="<?php the_permalink(); ?>">阅读全文 →</a></div>
  </div>
</article>
