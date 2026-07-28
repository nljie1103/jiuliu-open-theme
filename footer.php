</main>
<footer class="jl-footer">
  <div class="jl-container jl-footer__grid">
    <div>
      <strong><?php bloginfo('name'); ?></strong>
      <p><?php echo wp_kses_post((string) jl_get_option('footer_text', get_bloginfo('description'))); ?></p>
    </div>
    <?php if (is_active_sidebar('footer-1')) dynamic_sidebar('footer-1'); ?>
    <?php if (is_active_sidebar('footer-2')) dynamic_sidebar('footer-2'); ?>
  </div>
  <div class="jl-container jl-footer__bottom">
    <span>&copy; <?php echo esc_html(wp_date('Y')); ?> <?php bloginfo('name'); ?></span>
    <?php wp_nav_menu(['theme_location' => 'footer', 'container' => false, 'fallback_cb' => false]); ?>
  </div>
</footer>
<?php wp_footer(); ?>
</body>
</html>
