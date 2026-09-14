<?php
defined('ABSPATH') || exit;

class Supportivo_Tickets_New_View {

    public static function build(): array {

        // Active template — Templates/Categories are Premium only
        // (class-supportivo.php loads them conditionally).
        $template = class_exists('Supportivo_Templates') ? Supportivo_Templates::get_active_template() : null;
        $template_id = $template ? (int) $template->id : 0;

        // Level 1 categories
        $categories = $template_id
            ? Supportivo_Categories::get_all([
                'template_id' => $template_id,
                'level'       => 1,
                'is_active'   => true,
                'per_page'    => 9999,
            ])
            : [];

        // User domains
        $domains = class_exists('Supportivo_Domains')
            ? Supportivo_Domains::get_user_domains(get_current_user_id())
            : [];

        return [
            'template_id' => $template_id,
            'categories'  => $categories,
            'domains'     => $domains,
            'nonce'       => wp_create_nonce('supportivo_ticket'),
        ];
    }
}