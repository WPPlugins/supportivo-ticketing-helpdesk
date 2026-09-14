<?php
defined('ABSPATH') || exit;

class Supportivo_Dynamic_Fields {

    public static function init() {
        add_action(
            'supportivo_ticket_dynamic_fields',
            [__CLASS__, 'save'],
            10,
            2
        );
    }

    /**
     * Save dynamic field values for a ticket
     */
    public static function save($ticket_id, $post_data) {

        // Not empty()-checked: an unchecked checkbox is the ONLY field a
        // browser might submit nothing for, and that absence still needs to
        // reach the loop below so it can be saved as 0, not left untouched.
        if (!$ticket_id || !isset($post_data['fields']) || !is_array($post_data['fields'])) {
            return;
        }

        // Get active template — Templates/Template Fields are Premium only
        // (class-supportivo.php loads them conditionally).
        if (!class_exists('Supportivo_Templates')) {
            return;
        }
        $template = Supportivo_Templates::get_active_template();
        if (!$template) {
            return;
        }

        // Get all fields for template
        $fields = Supportivo_Template_Fields::get_by_template($template->id);

        if (empty($fields)) {
            return;
        }

        foreach ($fields as $field) {

            $field_id   = (int) $field->id;
            $field_type = $field->field_type;

            if (!isset($post_data['fields'][$field_id])) {
                // HTML forms never submit an unchecked checkbox at all — its
                // absence here means "unchecked", not "leave the old value".
                if ($field_type === 'checkbox') {
                    Supportivo_Tickets::set_meta($ticket_id, 'field_' . $field_id, 0);
                }
                continue;
            }

            // $post_data arrives already unslashed (the supportivo_ticket_dynamic_fields
            // caller does wp_unslash($_POST) before firing this hook) — sanitize_value()
            // below applies the real, per-field-type sanitization (wp_kses_post,
            // sanitize_email, esc_url_raw, etc.), so no further processing happens here.
            $value = self::sanitize_value($post_data['fields'][$field_id], $field_type);

            // Save value to ticket meta — key MUST match what the ticket view
            // reads (Supportivo_Ticket_View uses 'field_' . $field->id).
            Supportivo_Tickets::set_meta(
                $ticket_id,
                'field_' . $field_id,
                $value
            );
        }
    }

    /**
     * Sanitize value based on field type
     */
    protected static function sanitize_value($value, $type) {

        switch ($type) {

            case 'number':
                return is_numeric($value) ? $value + 0 : null;

            case 'email':
                return sanitize_email($value);

            case 'url':
                return esc_url_raw($value);

            case 'date':
                return sanitize_text_field($value);

            case 'textarea':
                return wp_kses_post($value);

            case 'select':
                return sanitize_text_field($value);

            case 'checkbox':
                return $value ? 1 : 0;

            case 'text':
            default:
                return sanitize_text_field($value);
        }
    }
}