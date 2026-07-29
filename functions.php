<?php
/**
 * Jiuliu Open Theme bootstrap.
 *
 * Independently implemented. This package does not decrypt, load, copy, or
 * bypass third-party protected code.
 */

defined('ABSPATH') || exit;

define('JL_THEME_VERSION', '0.10.0');
define('JL_DB_VERSION', '0.10.0');
define('JL_THEME_PATH', get_template_directory());
define('JL_THEME_URL', get_template_directory_uri());

require_once JL_THEME_PATH . '/inc/bootstrap.php';
