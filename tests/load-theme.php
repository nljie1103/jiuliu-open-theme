<?php
declare(strict_types=1);
define('ABSPATH', __DIR__ . '/');
class WP_Widget { public function __construct(...$args) {} }
function get_template_directory(): string { return dirname(__DIR__); }
function get_template_directory_uri(): string { return 'https://example.test/wp-content/themes/jiuliu-open-theme'; }
function add_action(...$args): void {}
function add_filter(...$args): void {}
function apply_filters(string $hook, mixed $value, ...$args): mixed { return $value; }
function add_shortcode(...$args): void {}
require dirname(__DIR__) . '/functions.php';
if (JL_THEME_VERSION !== '0.11.0') { fwrite(STDERR, "Wrong theme version\n"); exit(1); }
if (!function_exists('jl_create_order') || !function_exists('jl_user_can_access') || !class_exists('JL_Account_Widget') || !function_exists('jl_settings_schema') || !function_exists('jl_render_home_module') || !function_exists('jl_compatibility_registry')) { fwrite(STDERR, "Bootstrap incomplete\n"); exit(1); }
echo "PASS: theme bootstrap loaded with " . count(get_defined_functions()['user']) . " user functions\n";
