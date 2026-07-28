<?php

defined('ABSPATH') || exit;

add_action('init', static function (): void {
    add_rewrite_rule('^user/?$', 'index.php?jl_user_center=1', 'top');
    add_rewrite_rule('^message/?$', 'index.php?jl_message_center=1', 'top');
});

add_filter('query_vars', static function (array $vars): array {
    $vars[] = 'jl_user_center';
    $vars[] = 'jl_message_center';
    return $vars;
});

add_filter('template_include', static function (string $template): string {
    if (get_query_var('jl_user_center')) {
        return JL_THEME_PATH . '/template-user-center.php';
    }
    if (get_query_var('jl_message_center')) {
        return JL_THEME_PATH . '/template-message-center.php';
    }
    return $template;
});

add_action('after_switch_theme', static function (): void {
    flush_rewrite_rules(false);
});
