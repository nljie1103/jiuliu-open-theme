<?php

defined('ABSPATH') || exit;

$files = [
    '/inc/compat/options.php',
    '/inc/compat/data.php',
    '/inc/compat/contracts.php',
    '/inc/core/helpers.php',
    '/inc/core/install.php',
    '/inc/core/accounts.php',
    '/inc/core/user-community.php',
    '/inc/core/membership.php',
    '/inc/core/product-variants.php',
    '/inc/core/orders.php',
    '/inc/core/payment-gateways.php',
    '/inc/core/social-login.php',
    '/inc/core/fulfillment.php',
    '/inc/core/finance.php',
    '/inc/core/cart.php',
    '/inc/core/access.php',
    '/inc/core/category-access.php',
    '/inc/core/downloads.php',
    '/inc/core/social.php',
    '/inc/core/private-messages.php',
    '/inc/core/messaging-advanced.php',
    '/inc/core/forum-advanced.php',
    '/inc/core/forum-governance.php',
    '/inc/core/commerce-ops.php',
    '/inc/core/forum.php',
    '/inc/core/forum-intelligence.php',
    '/inc/core/frontend-submissions.php',
    '/inc/core/internationalization-search.php',
    '/inc/core/ajax.php',
    '/inc/core/shortcodes.php',
    '/inc/core/metaboxes.php',
    '/inc/core/widgets.php',
    '/inc/theme/settings-schema.php',
    '/inc/theme/appearance.php',
    '/inc/theme/ui.php',
    '/inc/theme/home-builder.php',
    '/inc/theme/setup.php',
    '/inc/theme/post-types.php',
    '/inc/theme/rewrite.php',
    '/inc/theme/template-tags.php',
    '/inc/theme/assets.php',
    '/inc/theme/admin.php',
    '/inc/theme/community-admin.php',
];

foreach ($files as $file) {
    require_once JL_THEME_PATH . $file;
}
