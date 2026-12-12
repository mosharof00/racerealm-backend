<?php

if (! function_exists('ecommerce_feature')) {
    /**
     * Check if a specific ecommerce feature flag is enabled in config.
     */
    function ecommerce_feature(string $key, bool $default = false): bool
    {
        return (bool) config("ecommerce.features.{$key}", $default);
    }
}

if (! function_exists('ecommerce_config')) {
    /**
     * Retrieve an ecommerce configuration value.
     */
    function ecommerce_config(string $key, mixed $default = null): mixed
    {
        return config("ecommerce.{$key}", $default);
    }
}
