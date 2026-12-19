<?php
defined('ABSPATH') || exit;

/**
 * The plugin's own words in the reader's language: priorities, statuses,
 * request types, and the names and descriptions of the built-in templates.
 *
 * The names of categories and fields are never here: they belong to the shop
 * (or to the template it installed) and are shown exactly as written.
 */
class Supportivo_Labels
{
    public static function priority($value): string
    {
        $key = sanitize_key((string) $value);

        $map = [
            'critical' => __('Critical', 'supportivo-ticketing-helpdesk'),
            'high'     => __('High', 'supportivo-ticketing-helpdesk'),
            'medium'   => __('Medium', 'supportivo-ticketing-helpdesk'),
            'normal'   => __('Normal', 'supportivo-ticketing-helpdesk'),
            'low'      => __('Low', 'supportivo-ticketing-helpdesk'),
            'urgent'   => __('Urgent', 'supportivo-ticketing-helpdesk'),
            'none'     => '—',
        ];

        if (isset($map[$key])) {
            return $map[$key];
        }

        return is_scalar($value) ? (string) $value : '';
    }

    public static function status($value): string
    {
        $key = sanitize_key((string) $value);

        $map = [
            'open'        => __('Open', 'supportivo-ticketing-helpdesk'),
            'in_progress' => __('In Progress', 'supportivo-ticketing-helpdesk'),
            'waiting'     => __('Waiting for client', 'supportivo-ticketing-helpdesk'),
            'pending'     => __('Pending', 'supportivo-ticketing-helpdesk'),
            'resolved'    => __('Resolved', 'supportivo-ticketing-helpdesk'),
            'closed'      => __('Closed', 'supportivo-ticketing-helpdesk'),
        ];

        if (isset($map[$key])) {
            return $map[$key];
        }

        return is_scalar($value) ? (string) $value : '';
    }

    public static function request_type($value): string
    {
        $canonical = self::canonical($value);

        $map = [
            'Bug'            => __('Bug', 'supportivo-ticketing-helpdesk'),
            'Change Request' => __('Change Request', 'supportivo-ticketing-helpdesk'),
            'Content'        => __('Content', 'supportivo-ticketing-helpdesk'),
            'Feature'        => __('Feature', 'supportivo-ticketing-helpdesk'),
            'Request'        => __('Request', 'supportivo-ticketing-helpdesk'),
            'Support'        => __('Support', 'supportivo-ticketing-helpdesk'),
        ];

        return $map[$canonical] ?? $canonical;
    }

    /** A request type as it is compared: the English name of a known one, in whichever language it is stored. */
    public static function canonical($value): string
    {
        $value = is_scalar($value) ? trim((string) $value) : '';

        $map = [
            'bug' => 'Bug',
            'change request' => 'Change Request',
            'request' => 'Request',
            'support' => 'Support',
            'αίτημα' => 'Request',
            'αίτημα αλλαγής' => 'Change Request',
            'μεταβολή αιτήματος' => 'Change Request',
            'σφάλμα' => 'Bug',
            'υποστήριξη' => 'Support',
            'feature' => 'Feature',
            'content' => 'Content',
            'περιεχόμενο' => 'Content',
        ];

        return $map[self::normalize($value)] ?? $value;
    }

    /**
     * The name or the description of a template. A built-in one is stored in
     * the language of the day it was installed: shown in the reader's, unless
     * the shop has changed it. Every other one is shown as written.
     */
    public static function template_text($template, string $what = 'name'): string
    {
        $text = trim((string) ($template->$what ?? ''));
        if (!in_array((string) ($template->slug ?? ''), ['simple', 'developer', 'designer', 'accountant', 'digital-agency'], true)) {
            return $text;
        }

        $known = [
            'accountant' => 'Accountant',
            'basic ticket: title, description and file attachments only. no categories required.' => 'Basic ticket: title, description and file attachments only. No categories required.',
            'designer' => 'Designer',
            'developer' => 'Developer',
            'digital agency' => 'Digital Agency',
            'quick ticket' => 'Quick Ticket',
            'simple' => 'Simple',
            'support template for accounting and financial services' => 'Support template for accounting and financial services',
            'support template for digital marketing and creative agencies' => 'Support template for digital marketing and creative agencies',
            'support template for graphic design and creative services' => 'Support template for graphic design and creative services',
            'support template for software development and technical services' => 'Support template for software development and technical services',
            'απλό' => 'Simple',
            'γρήγορο αίτημα' => 'Quick Ticket',
            'basic ticket: title, description and file attachments only.' => 'Basic ticket: title, description and file attachments only.',
            'βασικό αίτημα: μόνο τίτλος, περιγραφή και συνημμένα αρχεία.' => 'Basic ticket: title, description and file attachments only.',
            'βασικό αίτημα: τίτλος, περιγραφή και συνημμένα αρχεία μόνο. δεν απαιτούνται κατηγορίες.' => 'Basic ticket: title, description and file attachments only. No categories required.',
            'σχεδιαστής' => 'Designer',
            'πρότυπο υποστήριξης για ψηφιακό μάρκετινγκ' => 'Support template for digital marketing and creative agencies',
            'βασικό αίτημα: μόνο τίτλος, περιγραφή και συνημμένα αρχεία. δεν απαιτούνται κατηγορίες.' => 'Basic ticket: title, description and file attachments only. No categories required.',
            'λογιστής' => 'Accountant',
            'προγραμματιστής' => 'Developer',
            'πρότυπο υποστήριξης για digital marketing και δημιουργικά γραφεία' => 'Support template for digital marketing and creative agencies',
            'πρότυπο υποστήριξης για ανάπτυξη λογισμικού και τεχνικές υπηρεσίες' => 'Support template for software development and technical services',
            'πρότυπο υποστήριξης για γραφιστική και δημιουργικές υπηρεσίες' => 'Support template for graphic design and creative services',
            'πρότυπο υποστήριξης για λογιστικές και οικονομικές υπηρεσίες' => 'Support template for accounting and financial services',
        ];
        $shown = [
            'Accountant' => __('Accountant', 'supportivo-ticketing-helpdesk'),
            'Designer' => __('Designer', 'supportivo-ticketing-helpdesk'),
            'Developer' => __('Developer', 'supportivo-ticketing-helpdesk'),
            'Digital Agency' => __('Digital Agency', 'supportivo-ticketing-helpdesk'),
            'Quick Ticket' => __('Quick Ticket', 'supportivo-ticketing-helpdesk'),
            'Simple' => __('Simple', 'supportivo-ticketing-helpdesk'),
            'Basic ticket: title, description and file attachments only.' => __('Basic ticket: title, description and file attachments only.', 'supportivo-ticketing-helpdesk'),
            'Basic ticket: title, description and file attachments only. No categories required.' => __('Basic ticket: title, description and file attachments only. No categories required.', 'supportivo-ticketing-helpdesk'),
            'Support template for accounting and financial services' => __('Support template for accounting and financial services', 'supportivo-ticketing-helpdesk'),
            'Support template for digital marketing and creative agencies' => __('Support template for digital marketing and creative agencies', 'supportivo-ticketing-helpdesk'),
            'Support template for graphic design and creative services' => __('Support template for graphic design and creative services', 'supportivo-ticketing-helpdesk'),
            'Support template for software development and technical services' => __('Support template for software development and technical services', 'supportivo-ticketing-helpdesk'),
        ];

        return $shown[$known[self::normalize($text)] ?? ''] ?? $text;
    }

    private static function normalize(string $value): string
    {
        $value = preg_replace('/\s+/u', ' ', trim($value));

        return function_exists('mb_strtolower') ? mb_strtolower($value, 'UTF-8') : strtolower($value);
    }
}
