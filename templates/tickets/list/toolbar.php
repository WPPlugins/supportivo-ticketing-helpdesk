<?php
defined('ABSPATH') || exit;
?>

<div class="supportivo-toolbar-ui">

    <div class="supportivo-toolbar-left">
        <form method="get" action="<?php echo esc_url(get_permalink()); ?>">

            <div class="supportivo-search-ui">
                <svg viewBox="0 0 24 24" class="icon">
                    <circle cx="11" cy="11" r="8"></circle>
                    <line x1="21" y1="21" x2="16.65" y2="16.65"></line>
                </svg>

                <input
                    type="text"
                    name="q"
                    value="<?php echo esc_attr($filters['search'] ?? ''); ?>"
                    placeholder="<?php esc_attr_e('Search by subject or IDâ¦', 'supportivo-ticketing-helpdesk'); ?>" />
            </div>

            <div class="supportivo-filter-ui">
                <svg viewBox="0 0 24 24" class="icon">
                    <path d="M3 4h18l-7 8v6l-4 2v-8z"></path>
                </svg>

                <select name="status" onchange="this.form.submit()">
                    <option value="all" <?php selected($filters['status'], 'all'); ?>><?php esc_html_e('All Tickets', 'supportivo-ticketing-helpdesk'); ?></option>
                    <option value="open" <?php selected($filters['status'], 'open'); ?>><?php esc_html_e('Open', 'supportivo-ticketing-helpdesk'); ?></option>
                    <option value="in_progress" <?php selected($filters['status'], 'in_progress'); ?>><?php esc_html_e('In Progress', 'supportivo-ticketing-helpdesk'); ?></option>
                    <option value="resolved" <?php selected($filters['status'], 'resolved'); ?>><?php esc_html_e('Resolved', 'supportivo-ticketing-helpdesk'); ?></option>
                    <option value="closed" <?php selected($filters['status'], 'closed'); ?>><?php esc_html_e('Closed', 'supportivo-ticketing-helpdesk'); ?></option>
                </select>
            </div>

        </form>
    </div>

    <div class="supportivo-toolbar-right">
        <?php
        $new_ctx = Supportivo_Tickets_New_View::build();
        // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- output already escaped in leaf template
        echo Supportivo_Template_Loader::render('tickets/list/new.php', $new_ctx);
        ?>
    </div>

</div>