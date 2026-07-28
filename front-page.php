<?php get_header(); ?>
<?php $slides = jl_get_legacy_slides(); ?>
<?php if ($slides) : ?>
<section class="jl-hero" data-jl-slider>
  <div class="jl-hero__track">
    <?php foreach ($slides as $index => $slide) : ?>
      <article class="jl-hero__slide <?php echo $index === 0 ? 'is-active' : ''; ?>" style="--jl-slide-image:url('<?php echo esc_url($slide['background']); ?>')">
        <?php if ($slide['url']) : ?><a class="jl-hero__link" href="<?php echo esc_url($slide['url']); ?>" target="<?php echo esc_attr($slide['target']); ?>"><?php endif; ?>
        <div class="jl-container jl-hero__content">
          <?php if ($slide['title']) : ?><h1><?php echo esc_html($slide['title']); ?></h1><?php endif; ?>
          <?php if ($slide['desc']) : ?><p><?php echo esc_html($slide['desc']); ?></p><?php endif; ?>
        </div>
        <?php if ($slide['url']) : ?></a><?php endif; ?>
      </article>
    <?php endforeach; ?>
  </div>
  <?php if (count($slides) > 1) : ?>
  <div class="jl-hero__dots"><?php foreach ($slides as $index => $_) : ?><button type="button" data-slide="<?php echo esc_attr((string) $index); ?>" class="<?php echo $index === 0 ? 'is-active' : ''; ?>"></button><?php endforeach; ?></div>
  <?php endif; ?>
</section>
<?php endif; ?>

<div class="jl-container jl-layout">
  <section>
    <div class="jl-section-heading"><h2>最新文章</h2><a href="<?php echo esc_url(get_post_type_archive_link('post') ?: home_url('/')); ?>">查看全部</a></div>
    <div class="jl-grid jl-grid--posts">
      <?php
      $query = new WP_Query(['post_type' => 'post', 'posts_per_page' => (int) get_option('posts_per_page', 10), 'paged' => max(1, get_query_var('paged'))]);
      if ($query->have_posts()) : while ($query->have_posts()) : $query->the_post();
          get_template_part('template-parts/post', 'card');
      endwhile; wp_reset_postdata(); else : ?>
          <p>暂无文章。</p>
      <?php endif; ?>
    </div>
  </section>
  <aside><?php if (is_active_sidebar('primary-sidebar')) dynamic_sidebar('primary-sidebar'); ?></aside>
</div>
<?php get_footer(); ?>
