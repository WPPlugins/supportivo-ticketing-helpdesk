<?php
defined('ABSPATH') || exit;

class Supportivo_Debug
{

    /**
     * Is debug enabled
     */
    public static function is_enabled()
    {
        return (bool) get_option('supportivo_debug_enabled', false);
    }

    public static function log_throttled($key, $message, $context = [], $level = 'info', $source = 'core', $ttl = 300)
    {
        $key = 'supportivo_log_throttle_' . sanitize_key($key);

        if (get_transient($key)) {
            return;
        }

        set_transient($key, 1, (int) $ttl);
        self::log($message, $context, $level, $source);
    }

    /**
     * Current debug level
     * error | warning | info
     */
    public static function level()
    {
        return get_option('supportivo_debug_level', 'error');
    }

    /**
     * Main log method
     */
    public static function log($message, $context = [], $level = 'info', $source = 'system')
    {
        if (!self::is_enabled()) {
            return;
        }

        if (!self::level_allowed($level)) {
            return;
        }

        Supportivo_Logs::insert(
            $level,
            $message,
            $context,
            $source
        );
    }

    /**
     * Level filter
     */
    protected static function level_allowed($level)
    {

        $map = [
            'error'   => 1,
            'warning' => 2,
            'info'    => 3,
        ];

        $current = self::level();

        // Unknown level: treat as least-severe rather than letting an
        // undefined-array-key null<=N comparison silently always permit it
        // regardless of the configured threshold.
        $level_value   = $map[$level] ?? 3;
        $current_value = $map[$current] ?? 3;

        return $level_value <= $current_value;
    }
}
