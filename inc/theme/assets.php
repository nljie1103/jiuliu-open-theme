<?php

defined('ABSPATH') || exit;

add_action('wp_enqueue_scripts', static function (): void {
    wp_enqueue_style('jiuliu-open', JL_THEME_URL . '/assets/css/main.css', [], JL_THEME_VERSION);
    wp_enqueue_script('jiuliu-open', JL_THEME_URL . '/assets/js/main.js', [], JL_THEME_VERSION, true);
});
