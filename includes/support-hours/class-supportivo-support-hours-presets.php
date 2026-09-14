<?php
defined('ABSPATH') || exit;

class Supportivo_Support_Hours_Presets {

    public static function all(): array {
        return [
            'starter' => [
                'label' => __('Starter', 'supportivo-ticketing-helpdesk'),
                'minutes' => 300,
                'expires' => 'year',
            ],
            'basic' => [
                'label' => __('Basic', 'supportivo-ticketing-helpdesk'),
                'minutes' => 600,
                'expires' => 'year',
            ],
        ];
    }

    public static function get(string $key): ?array {
        return self::all()[$key] ?? null;
    }
}