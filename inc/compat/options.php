<?php
/**
 * Read legacy site options without changing the existing database contract.
 * This compatibility layer is independently implemented.
 */

defined('ABSPATH') || exit;

function jl_get_legacy_options(): array
{
    static $options = null;
    if (is_array($options)) {
        return $options;
    }

    $stored = get_option('zibll_options', []);
    $options = is_array($stored) ? $stored : [];
    return $options;
}

function jl_get_option(string $key, mixed $default = null): mixed
{
    $options = jl_get_legacy_options();
    return array_key_exists($key, $options) ? $options[$key] : $default;
}

/**
 * Temporary compatibility alias for templates/plugins that use the historical
 * option reader. It is defined only when no implementation already exists.
 */
if (!function_exists('_pz')) {
    function _pz($key, $default = false)
    {
        if (!is_string($key) || $key === '') {
            return $default;
        }
        return jl_get_option($key, $default);
    }
}
