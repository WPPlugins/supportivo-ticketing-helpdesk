<?php
defined('ABSPATH') || exit;

/**
 * @var array $filters
 */
?>

<div class="supportivo-toolbar-ui">

    <div class="supportivo-toolbar-left">
        <form method="get" action="<?php echo esc_url(get_permalink()); ?>">
            <?php supportivo_form_query_fields((string) get_permalink()); ?>

            <div class="supportivo-search-ui">
                <svg viewBox="0 0 24 24" class="icon">
                    <circle cx="11" cy="11" r="8"></circle>
                    <line x1="21" y1="21" x2="16.65" y2="16.65"></line>
                </svg>

                <input
                    type="text"
                    name="q"
                    value="<?php echo esc_attr($filters['search'] ?? ''); ?>"
                    placeholder="<?php esc_attr_e('Search by filename or type…', 'supportivo-ticketing-helpdesk'); ?>" />
            </div>

            <div class="supportivo-filter-ui">
                <svg viewBox="0 0 24 24" class="icon">
                    <path d="M3 4h18l-7 8v6l-4 2v-8z"></path>
                </svg>

                <select name="month" onchange="this.form.submit()">
                    <option value=""><?php esc_html_e('Month', 'supportivo-ticketing-helpdesk'); ?></option>
                    <?php for ($m = 1; $m <= 12; $m++): ?>
                        <option value="<?php echo (int) $m; ?>" <?php selected($filters['month'], $m); ?>>
                            <?php echo esc_html(date_i18n('F', mktime(0, 0, 0, $m, 1))); ?>
                        </option>
                    <?php endfor; ?>
                </select>
            </div>

            <div class="supportivo-filter-ui">
                <svg viewBox="0 0 24 24" class="icon">
                    <path d="M3 4h18l-7 8v6l-4 2v-8z"></path>
                </svg>

                <select name="year" onchange="this.form.submit()">
                    <option value=""><?php esc_html_e('Year', 'supportivo-ticketing-helpdesk'); ?></option>
                    <?php
                    $y = (int) current_time('Y');
                    for ($i = 0; $i < 6; $i++):
                    ?>
                        <option value="<?php echo (int) ($y - $i); ?>" <?php selected($filters['year'], $y - $i); ?>>
                            <?php echo (int) ($y - $i); ?>
                        </option>
                    <?php endfor; ?>
                </select>
            </div>

        </form>
    </div>

    <div class="supportivo-toolbar-right">
        <button type="button" class="supportivo-btn supportivo-btn-primary supportivo-upload-btn">
            <?php esc_html_e('Upload file', 'supportivo-ticketing-helpdesk'); ?>
        </button>
    </div>

</div>