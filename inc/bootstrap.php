<?php

defined('ABSPATH') || exit;

$files = [
    '/inc/compat/options.php',
    '/inc/compat/data.php',
    '/inc/theme/setup.php',
    '/inc/theme/post-types.php',
    '/inc/theme/rewrite.php',
    '/inc/theme/template-tags.php',
    '/inc/theme/assets.php',
    '/inc/theme/admin.php',
];

foreach ($files as $file) {
    require_once JL_THEME_PATH . $file;
}
