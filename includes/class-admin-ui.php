<?php
defined('ABSPATH') || exit;

/**
 * The shared frame of every Supportivo admin page: the header (mark,
 * "Supportivo", title, subtitle, buttons on the right) and the place under
 * it where every notice goes, Supportivo's and those of WordPress and other
 * plugins (WordPress moves them after .wp-header-end).
 */
class Supportivo_Admin_UI
{
    public static function init(): void
    {
        add_action('admin_enqueue_scripts', [__CLASS__, 'enqueue'], 50);
        add_filter('admin_body_class', [__CLASS__, 'body_class']);
        add_action('admin_enqueue_scripts', [__CLASS__, 'open_menu']);
        add_filter('submenu_file', [__CLASS__, 'submenu_file'], 99);
    }

    /** Pages outside the menu, and the menu item they belong to. */
    const HIDDEN_PAGES = ['supportivo-support-hours-user' => 'supportivo-support-hours', 'supportivo-categories' => 'supportivo-templates'];

    protected static function hidden_page(): string
    {
        $page = isset($_GET['page']) ? sanitize_key(wp_unslash($_GET['page'])) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- which page is shown
        return self::HIDDEN_PAGES[$page] ?? '';
    }

    /**
     * Keep the Supportivo menu open on a page that is not in it.
     * WordPress works the parent out again after the parent_file filter
     * (get_admin_page_parent()) and finds none for such a page, so the
     * menu is opened here, as WordPress opens it on its own pages.
     */
    public static function open_menu(): void
    {
        if (self::hidden_page() === '') {
            return;
        }
        wp_add_inline_script('common', "document.addEventListener('DOMContentLoaded',function(){var m=document.getElementById('toplevel_page_supportivo');if(!m){return;}m.classList.remove('wp-not-current-submenu');m.classList.add('wp-has-current-submenu','wp-menu-open');var a=m.querySelector('a.menu-top');if(a){a.classList.remove('wp-not-current-submenu');a.classList.add('wp-has-current-submenu','wp-menu-open');}});");
    }

    public static function submenu_file($file)
    {
        $item = self::hidden_page();
        return $item !== '' ? $item : $file;
    }

    /** A Supportivo admin page (or the setup wizard). */
    public static function is_supportivo_page(): bool
    {
        // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- routing only
        $page = isset($_GET['page']) ? sanitize_key(wp_unslash($_GET['page'])) : '';
        return $page !== '' && strpos($page, 'supportivo') === 0;
    }

    public static function enqueue(): void
    {
        if (!self::is_supportivo_page()) {
            return;
        }
        // After the page's own stylesheet (and before the mobile one, which loads at 100).
        wp_enqueue_style('supportivo-admin-ui', SUPPORTIVO_URL . 'assets/css/admin/admin-ui.css', [], SUPPORTIVO_VERSION);
        $b = Supportivo_Brand::get();
        wp_add_inline_style('supportivo-admin-ui', '.spv-ui{--spv-ink:' . self::css_color($b['ink'], '#0f172a') . ';--spv-mark:' . self::css_color($b['color'], '#8c55b8') . ';--spv-tile:' . self::css_color($b['tile'], '#17121f') . ';}');
    }

    public static function body_class($classes)
    {
        return self::is_supportivo_page() ? $classes . ' spv-ui-page' : $classes;
    }

    protected static function css_color($value, string $fallback): string
    {
        $value = (string) $value;
        return preg_match('/^#[0-9a-fA-F]{3,8}$/', $value) ? $value : $fallback;
    }

    /**
     * Prints the page header, then the marker after which WordPress places
     * notices, then the notices given here (Supportivo's own, already
     * escaped by the caller as HTML).
     *
     * @param array{title:string, subtitle?:string, actions?:string, crumb?:string, crumb_url?:string, notices?:array} $args
     *        actions: HTML of the buttons (escaped by the caller).
     *        notices: list of ['type' => success|warning|error|info, 'text' => plain text, 'html' => escaped HTML].
     */
    public static function header(array $args): void
    {
        $args = wp_parse_args($args, [
            'title'     => '',
            'subtitle'  => '',
            'actions'   => '',
            'crumb'     => Supportivo_Brand::name(),
            'crumb_url' => '',
            'notices'   => [],
        ]);
        ?>
        <div class="spv-ui-header">
            <?php echo Supportivo_Brand::mark_box(); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- SVG built from escaped brand values ?>
            <div class="spv-ui-header__text">
                <div class="spv-ui-crumb"><?php
                    if ($args['crumb_url'] !== '') {
                        echo '<a href="' . esc_url($args['crumb_url']) . '">' . esc_html($args['crumb']) . '</a>';
                    } else {
                        echo esc_html($args['crumb']);
                    }
                ?></div>
                <h1 class="spv-ui-title"><?php echo esc_html($args['title']); ?></h1>
                <?php if ($args['subtitle'] !== '') : ?>
                    <p class="spv-ui-sub"><?php echo esc_html($args['subtitle']); ?></p>
                <?php endif; ?>
            </div>
            <?php if ($args['actions'] !== '') : ?>
                <div class="spv-ui-header__actions"><?php echo $args['actions']; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped by the caller ?></div>
            <?php endif; ?>
        </div>
        <hr class="wp-header-end">
        <?php
        foreach ((array) $args['notices'] as $notice) {
            self::notice((string) ($notice['type'] ?? 'info'), (string) ($notice['text'] ?? ''), (string) ($notice['html'] ?? ''), !empty($notice['dismissible']));
        }
    }

    /**
     * The switch (on/off). A hidden field goes first (default "0"), so an
     * unchecked switch is saved as off; pass 'hidden' => null to leave it out.
     * The row label that names it has the id "spv-l-<name>".
     *
     * @param array{hidden?:?string, disabled?:bool, label_id?:string} $args
     */
    public static function toggle(string $name, bool $on, array $args = []): string
    {
        $hidden   = array_key_exists('hidden', $args) ? $args['hidden'] : '0';
        $disabled = !empty($args['disabled']);
        $label_id = $args['label_id'] ?? 'spv-l-' . sanitize_key($name);
        $out  = '<label class="spv-toggle"><span class="spv-toggle-switch">';
        if ($hidden !== null) {
            $out .= '<input type="hidden" name="' . esc_attr($name) . '" value="' . esc_attr($hidden) . '">';
        }
        $out .= '<input type="checkbox" name="' . esc_attr($name) . '" value="1"' . ($on ? ' checked' : '') . ($disabled ? ' disabled' : '')
            . ' aria-labelledby="' . esc_attr($label_id) . '">';
        $out .= '<span class="spv-toggle-slider"></span></span></label>';
        return $out;
    }

    /**
     * One settings row: label on the left, control and help on the right,
     * on one line and centred. Rows are searchable (data-spv-search).
     *
     * @param string   $id      anchor of the row ("spv-row-<id>")
     * @param string[] $help    paragraphs (plain text) or ['warn' => text] / ['note' => text]
     * @param string   $control HTML, escaped by the caller (toggle(), inputs...)
     * @param array{switch?:bool, pro?:bool, label_id?:string, top?:bool} $args
     */
    public static function row(string $id, string $label, array $help, string $control, array $args = []): void
    {
        $classes = 'spv-ui-row';
        if (!empty($args['switch'])) {
            $classes .= ' spv-ui-row--switch';
        }
        if (!empty($args['top'])) {
            $classes .= ' spv-ui-row--top';
        }
        ?>
        <div class="<?php echo esc_attr($classes); ?>" id="spv-row-<?php echo esc_attr($id); ?>" data-spv-search>
            <div class="spv-ui-row__label" id="spv-l-<?php echo esc_attr($args['label_id'] ?? $id); ?>">
                <?php echo esc_html($label); ?>
                <?php if (!empty($args['pro'])) : ?><span class="spv-ui-badge">PRO</span><?php endif; ?>
            </div>
            <div class="spv-ui-row__control">
                <?php echo $control; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- built from escaped parts ?>
                <?php if ($help) : ?>
                    <div class="spv-ui-row__help">
                        <?php foreach ($help as $kind => $text) : ?>
                            <p<?php echo $kind === 'warn' ? ' class="spv-field-warning"' : ($kind === 'note' ? ' class="spv-field-note"' : ''); ?>><?php echo esc_html($text); ?></p>
                        <?php endforeach; ?>
                    </div>
                <?php endif; ?>
            </div>
        </div>
        <?php
    }

    /**
     * Tabs as links (each tab has its own URL). $tabs: key => label, or
     * key => [label, count|null]. 'card' => true for tabs on top of a card.
     */
    public static function tabs(array $tabs, string $current, string $base_url, string $aria_label, array $args = []): void
    {
        $param = $args['param'] ?? 'tab';
        echo '<nav class="spv-ui-tabs' . (!empty($args['card']) ? ' spv-ui-tabs--card' : '') . '" aria-label="' . esc_attr($aria_label) . '">';
        foreach ($tabs as $key => $tab) {
            $label = is_array($tab) ? (string) $tab[0] : (string) $tab;
            $count = is_array($tab) ? ($tab[1] ?? null) : null;
            $is    = (string) $key === $current;
            echo '<a href="' . esc_url(add_query_arg($param, $key, $base_url)) . '" class="' . ($is ? 'is-current' : '') . '"' . ($is ? ' aria-current="page"' : '') . '>' . esc_html($label);
            if ($count !== null) {
                echo ' <span class="spv-ui-count">' . esc_html(number_format_i18n((int) $count)) . '</span>';
            }
            echo '</a>';
        }
        echo '</nav>';
    }

    /** One notice under the header. $html is printed as given (escaped by the caller). */
    public static function notice(string $type, string $text, string $html = '', bool $dismissible = false): void
    {
        $types = ['success' => 'notice-success', 'warning' => 'notice-warning', 'error' => 'notice-error', 'info' => 'notice-info'];
        $class = $types[$type] ?? 'notice-info';
        ?>
        <div class="notice <?php echo esc_attr($class); ?> inline spv-ui-inline-notice<?php echo $dismissible ? ' is-dismissible' : ''; ?>">
            <p><?php echo $html !== '' ? $html : esc_html($text); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped by the caller ?></p>
        </div>
        <?php
    }

    /**
     * A sortable table header cell: a link that sorts by $key (ascending,
     * then descending on a second click), keeping the page's other arguments.
     *
     * @param array $sort ['by' => current key, 'order' => 'asc'|'desc']
     */
    public static function sort_th(string $label, string $key, array $sort, string $base_url): string
    {
        $current = ($sort['by'] ?? '') === $key;
        $order   = $current && ($sort['order'] ?? 'asc') === 'asc' ? 'desc' : 'asc';
        $aria    = $current ? (($sort['order'] ?? 'asc') === 'asc' ? 'ascending' : 'descending') : 'none';
        $arrow   = $current ? (($sort['order'] ?? 'asc') === 'asc' ? ' ↑' : ' ↓') : '';
        $url     = add_query_arg(['orderby' => $key, 'order' => $order], $base_url);
        return '<th scope="col" aria-sort="' . esc_attr($aria) . '" class="spv-ui-sort' . ($current ? ' is-current' : '') . '"><a href="' . esc_url($url) . '">'
            . esc_html($label) . '<span aria-hidden="true">' . esc_html($arrow) . '</span></a></th>';
    }

    /**
     * Reads ?orderby= and ?order= for a table: the key when it is one of
     * $keys, else $default.
     *
     * @return array{by:string, order:string}
     */
    public static function sort_args(array $keys, string $default, string $default_order = 'asc'): array
    {
        // phpcs:disable WordPress.Security.NonceVerification.Recommended -- how to sort a list
        $by    = isset($_GET['orderby']) ? sanitize_key(wp_unslash($_GET['orderby'])) : '';
        $order = isset($_GET['order']) ? sanitize_key(wp_unslash($_GET['order'])) : '';
        // phpcs:enable
        return [
            'by'    => in_array($by, $keys, true) ? $by : $default,
            'order' => in_array($order, ['asc', 'desc'], true) ? $order : $default_order,
        ];
    }

    /** HTML of a header button (a link). */
    public static function button(string $label, string $url, string $variant = 'primary', array $attrs = []): string
    {
        $class = $variant === 'secondary' ? 'spv-btn spv-btn-secondary' : 'spv-btn spv-btn-primary';
        $extra = '';
        foreach ($attrs as $k => $v) {
            $extra .= ' ' . esc_attr($k) . '="' . esc_attr($v) . '"';
        }
        return '<a class="' . esc_attr($class) . '" href="' . esc_url($url) . '"' . $extra . '>' . esc_html($label) . '</a>';
    }
}
