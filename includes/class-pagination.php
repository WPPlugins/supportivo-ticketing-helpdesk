<?php
defined('ABSPATH') || exit;

class Supportivo_Pagination {

    /**
     * Build pagination data.
     *
     * @param array $args
     * @return array
     */
    public static function build($args = []) {

        $defaults = [
            'current_page' => 1,
            'total_items'  => 0,
            'per_page'     => 20,
            'base_url'     => '',
            'query_arg'    => 'paged',
            'extra_args'   => [], // keep other query args (ticket_id, etc.)
        ];

        $a = wp_parse_args($args, $defaults);

        $current_page = max(1, (int) $a['current_page']);
        $per_page     = max(1, (int) $a['per_page']);
        $total_items  = max(0, (int) $a['total_items']);

        $total_pages  = (int) max(1, (int) ceil($total_items / $per_page));

        if ($current_page > $total_pages) {
            $current_page = $total_pages;
        }

        $has_prev = $current_page > 1;
        $has_next = $current_page < $total_pages;

        $prev_page = $has_prev ? $current_page - 1 : null;
        $next_page = $has_next ? $current_page + 1 : null;

        $make_url = function($page) use ($a) {
            $args = (array) $a['extra_args'];
            $args[$a['query_arg']] = (int) $page;

            // base_url can be absolute or relative
            $base = $a['base_url'];
            if ($base === '') {
                $base = home_url(add_query_arg([])); // fallback
            }

            return add_query_arg($args, $base);
        };

        return [
            'current_page' => $current_page,
            'per_page'     => $per_page,
            'total_items'  => $total_items,
            'total_pages'  => $total_pages,

            'has_prev'     => $has_prev,
            'has_next'     => $has_next,

            'prev_page'    => $prev_page,
            'next_page'    => $next_page,

            'prev_url'     => $has_prev ? $make_url($prev_page) : '',
            'next_url'     => $has_next ? $make_url($next_page) : '',
        ];
    }

    /**
     * Read integer page param safely from request.
     */
    public static function get_current_page($key = 'paged') {
        $raw = wp_unslash($_GET[$key] ?? 1);
        return max(1, absint($raw));
    }
}