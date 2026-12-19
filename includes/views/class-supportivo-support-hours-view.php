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
        // The whole history, a page at a time.
        $entries    = [];
        $pagination = null;
        if (class_exists('Supportivo_Support_Hours_Ledger')) {
            $per_page = 30;
            $total    = Supportivo_Support_Hours_Ledger::count_entries_for_user($user_id);
            $pagination = Supportivo_Pagination::build([
                'current_page' => Supportivo_Pagination::get_current_page('paged'),
                'total_items'  => $total,
                'per_page'     => $per_page,
                'base_url'     => get_permalink() ?: home_url('/'),
                'query_arg'    => 'paged',
            ]);
            $entries = Supportivo_Support_Hours_Ledger::get_entries_for_user($user_id, $per_page, ($pagination['current_page'] - 1) * $per_page);
        }

        $buy_url_value = apply_filters('supportivo_hours_view_buy_url', null);

        return [
            'user_id'         => $user_id,
            'balance_minutes' => $balance_minutes,
            'entries'         => $entries,
            'pagination'      => $pagination,
            'buy_url'         => $buy_url_value,
            'hours_enabled'   => class_exists('Supportivo_Support_Hours')
                ? Supportivo_Support_Hours::enabled()
                : false,
        ];
    }
}
