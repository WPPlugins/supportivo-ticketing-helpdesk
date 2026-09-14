<?php
defined('ABSPATH') || exit;

class Supportivo_File_Provider_Registry {

    protected static $providers = [];

    public static function register(Supportivo_File_Provider_Interface $provider): void {
        self::$providers[$provider->get_id()] = $provider;
    }

    public static function get(string $key): ?Supportivo_File_Provider_Interface {
        return self::$providers[$key] ?? null;
    }

    public static function all(): array {
        return self::$providers;
    }

    public static function has(string $key): bool {
        return isset(self::$providers[$key]);
    }
}