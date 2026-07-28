<?php
/**
 * Legacy option compatibility.
 */

defined('ABSPATH') || exit;

function jl_get_legacy_options(bool $refresh = false): array
{
    static $options = null;

    if ($refresh || !is_array($options)) {
        $stored  = get_option('zibll_options', []);
        $options = is_array($stored) ? $stored : [];
    }

    return $options;
}

function jl_get_option(string $key, mixed $default = null): mixed
{
    $options = jl_get_legacy_options();
    return array_key_exists($key, $options) ? $options[$key] : $default;
}

function jl_get_nested_option(string $key, array $path, mixed $default = null): mixed
{
    $value = jl_get_option($key, $default);
    foreach ($path as $part) {
        if (!is_array($value) || !array_key_exists($part, $value)) {
            return $default;
        }
        $value = $value[$part];
    }
    return $value;
}

function jl_option_enabled(string $key, bool $default = false): bool
{
    $value = jl_get_option($key, $default);
    if (is_array($value)) {
        return !empty($value);
    }
    return in_array($value, [true, 1, '1', 'on', 'yes', 'true'], true);
}

function jl_update_legacy_option(string $key, mixed $value): bool
{
    if (!current_user_can('manage_options')) {
        return false;
    }

    $options       = jl_get_legacy_options();
    $options[$key] = $value;
    $updated       = update_option('zibll_options', $options, false);
    jl_get_legacy_options(true);

    return $updated;
}

if (!function_exists('_pz')) {
    function _pz($key, $default = false)
    {
        return is_string($key) && $key !== '' ? jl_get_option($key, $default) : $default;
    }
}

/**
 * Native settings are stored separately from legacy zibll_options.
 */
function jl_get_settings(bool $refresh = false): array
{
    static $settings = null;
    if ($refresh || !is_array($settings)) {
        $stored = get_option('jl_theme_settings', []);
        $settings = is_array($stored) ? $stored : [];
    }
    return $settings;
}

function jl_get_setting(string $key, mixed $default = null): mixed
{
    $settings = jl_get_settings();
    return array_key_exists($key, $settings) ? $settings[$key] : $default;
}

function jl_update_setting(string $key, mixed $value): bool
{
    if (!current_user_can('manage_options')) {
        return false;
    }
    $settings = jl_get_settings();
    $settings[$key] = $value;
    $updated = update_option('jl_theme_settings', $settings, false);
    jl_get_settings(true);
    return $updated;
}
