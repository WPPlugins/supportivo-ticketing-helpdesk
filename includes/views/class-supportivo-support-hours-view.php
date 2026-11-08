<?php
defined('ABSPATH') || exit;

class Supportivo_Support_Hours_View
{
    public static function build(): array
    {
        $user_id = get_current_user_id();

        $balance_minutes = class_exists('Supportivo_Support_Hours')
            ? Supportivo_Support_Hours::get_balance_minutes($user_id)
            : 0;

        // This is a personal "my account" page — always scope entries to the
        // viewing user, admin or not. Staff/admins who need to see every
        // user's ledger already have the dedicated admin dashboard
        // (admin/views/support-hours-dashboard.php via
        // Supportivo_Support_Hours_Report::get_monthly_overview()).
        $entries = class_exists('Supportivo_Support_Hours_Ledger')
            ? Supportivo_Support_Hours_Ledger::get_entries_for_user($user_id, 30)
            : [];

        $buy_url_value = apply_filters('supportivo_hours_view_buy_url', null);

        return [
            'user_id'         => $user_id,
            'balance_minutes' => $balance_minutes,
            'entries'         => $entries,
            'buy_url'         => $buy_url_value,
            'hours_enabled'   => class_exists('Supportivo_Support_Hours')
                ? Supportivo_Support_Hours::enabled()
                : false,
        ];
    }
}
