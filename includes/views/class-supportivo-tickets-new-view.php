<?php
defined('ABSPATH') || exit;

class Supportivo_Tickets_New_View {

    public static function build(): array {

        $form = apply_filters('supportivo_new_ticket_form_data', ['template_id' => 0, 'categories' => []]);

        // User domains
        $domains = class_exists('Supportivo_Domains')
            ? Supportivo_Domains::get_user_domains(get_current_user_id())
            : [];

        return [
            'template_id' => $form['template_id'],
            'categories'  => $form['categories'],
            'domains'     => $domains,
            'nonce'       => wp_create_nonce('supportivo_ticket'),
        ];
    }
}