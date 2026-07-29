<?php

defined('ABSPATH') || exit;

add_action('init', static function (): void {
    add_rewrite_rule('^user/?$', 'index.php?jl_user_center=1', 'top');
    add_rewrite_rule('^message/?$', 'index.php?jl_message_center=1', 'top');
    add_rewrite_rule('^cart/?$', 'index.php?jl_cart_page=1', 'top');
    add_rewrite_rule('^submit/?$', 'index.php?jl_submission=1', 'top');
    add_rewrite_rule('^submit/edit/([0-9]+)/?$', 'index.php?jl_submission=1&jl_edit_post=$matches[1]', 'top');
    add_rewrite_rule('^forum/new/?$', 'index.php?jl_forum_compose=1', 'top');
    add_rewrite_rule('^forum/edit/([0-9]+)/?$', 'index.php?jl_forum_compose=1&jl_edit_forum_post=$matches[1]', 'top');
    add_rewrite_rule('^jl-download/([a-f0-9]{64})/?$', 'index.php?jl_download_token=$matches[1]', 'top');
});

add_filter('query_vars', static function (array $vars): array {
    foreach (['jl_user_center', 'jl_message_center', 'jl_cart_page', 'jl_submission', 'jl_edit_post', 'jl_forum_compose', 'jl_edit_forum_post', 'jl_download_token'] as $var) {
        $vars[] = $var;
    }
    return $vars;
});

add_filter('template_include', static function (string $template): string {
    if (get_query_var('jl_user_center')) {
        return JL_THEME_PATH . '/template-user-center.php';
    }
    if (get_query_var('jl_message_center')) {
        return JL_THEME_PATH . '/template-message-center.php';
    }
    if (get_query_var('jl_cart_page')) {
        return JL_THEME_PATH . '/template-cart.php';
    }
    if (get_query_var('jl_submission')) {
        return JL_THEME_PATH . '/template-submission.php';
    }
    if (get_query_var('jl_forum_compose')) {
        return JL_THEME_PATH . '/template-forum-compose.php';
    }
    return $template;
});
