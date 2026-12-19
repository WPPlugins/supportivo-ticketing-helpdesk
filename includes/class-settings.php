<?php
defined('ABSPATH') || exit;

class Supportivo_Settings
{
    public static function init()
    {
        add_action('admin_init', [__CLASS__, 'register']);
        add_action('update_option_supportivo_hours_expiration', [__CLASS__, 'expiry_switch_updated'], 10, 2);
        add_action('add_option_supportivo_hours_expiration', [__CLASS__, 'expiry_switch_added'], 10, 2);
        add_action('admin_init', [__CLASS__, 'handle_files_toggle']);
        add_filter('allowed_options', [__CLASS__, 'only_this_tab'], 99); // after WordPress adds the registered options
    }

    /** The Settings tabs' forms and the option groups they save. */
    const TAB_GROUPS = ['supportivo_settings_general', 'supportivo_support_hours'];

    /**
     * The Settings page is in tabs, each its own form, and several tabs save
     * to one option group. options.php writes every option of the group, and
     * one not in the form as empty: each tab form lists the options it shows
     * (spv_fields[]), and only those are saved. The list can only narrow the
     * group, never add to it; the nonce and the group are checked by
     * options.php as before.
     */
    public static function only_this_tab($allowed)
    {
        // phpcs:disable WordPress.Security.NonceVerification.Missing -- options.php verifies the nonce of this group before it saves
        if (!is_array($allowed) || !isset($_POST['option_page'], $_POST['spv_fields']) || !is_array($_POST['spv_fields'])) {
            return $allowed;
        }
        $page = sanitize_key(wp_unslash($_POST['option_page']));
        if (!in_array($page, self::TAB_GROUPS, true) || empty($allowed[$page])) {
            return $allowed;
        }
        $fields = array_map('sanitize_key', array_map('strval', wp_unslash($_POST['spv_fields'])));
        // phpcs:enable
        $allowed[$page] = array_values(array_intersect((array) $allowed[$page], $fields));
        return $allowed;
    }

    public static function register()
    {
        $checkbox_sanitizer = function ($v) {
            return ($v === '1' || $v === 1 || $v === true) ? '1' : '0';
        };

        // Premium fields (staff, WooCommerce packages, hours expiration) are
        // in the form only when premium supplies them; each then sends a
        // hidden "0" plus the checkbox. When the field is not shown (free
        // edition, or premium off without a valid license), options.php
        // still saves the option with null: the stored value is kept then.
        $keep_when_absent = function (string $option, callable $sanitize) {
            return function ($v) use ($option, $sanitize) {
                if ($v === null) {
                    $stored = get_option($option, null);
                    return $stored === null ? $sanitize($v) : $stored;
                }
                return $sanitize($v);
            };
        };
        // A number field left empty: the stored number stays.
        $number = function (string $option, int $default, callable $sanitize) {
            return function ($v) use ($option, $default, $sanitize) {
                return $sanitize(trim(is_scalar($v) ? (string) $v : '') === '' ? get_option($option, $default) : $v);
            };
        };
        $yes_no = function ($v) {
            return in_array($v, ['1', 'yes'], true) ? 'yes' : 'no';
        };

        // Every option below used to share one 'supportivo_settings' group
        // across TWO separate <form> elements on the Settings page (this
        // "General Settings" form and the smaller "WooCommerce Integration"
        // form). WordPress's options.php processes every option registered
        // to a group on every submit of ANY form sharing that group — if an
        // option's field isn't present in the specific form that was
        // submitted, options.php still calls update_option($option, null),
        // wiping it. Confirmed live: saving the WooCommerce form alone reset
        // General Settings fields (e.g. "From Name") to blank. Each group
        // below now corresponds to exactly one <form> — see
        // admin/views/settings.php.
        register_setting('supportivo_settings_general', 'supportivo_debug_enabled', [
            'type'              => 'string',
            'sanitize_callback' => $checkbox_sanitizer,
        ]);
        register_setting('supportivo_settings_general', 'supportivo_debug_level', [
            'type'              => 'string',
            'default'           => 'error',
            'sanitize_callback' => function ($v) {
                return in_array($v, ['error', 'warning', 'info'], true) ? $v : 'error';
            },
        ]);
        register_setting('supportivo_settings_general', 'supportivo_log_retention_days', [
            'type'              => 'integer',
            'default'           => 30,
            'sanitize_callback' => $number('supportivo_log_retention_days', 30, fn($v) => max(1, absint($v))),
        ]);
        // Login codes by email for portal clients: off by default, and only
        // once a test email was confirmed (Supportivo_Login_Codes).
        register_setting('supportivo_settings_general', Supportivo_Login_Codes::OPT_CODE, [
            'type'              => 'string',
            'default'           => '0',
            'sanitize_callback' => [Supportivo_Login_Codes::class, 'sanitize_setting'],
        ]);
        register_setting('supportivo_settings_general', Supportivo_Login_Codes::OPT_VERIFY, [
            'type'              => 'string',
            'default'           => '0',
            'sanitize_callback' => [Supportivo_Login_Codes::class, 'sanitize_setting'],
        ]);
        // Off by default: deleting the plugin keeps every piece of data.
        register_setting('supportivo_settings_general', 'supportivo_delete_data_on_uninstall', [
            'type'              => 'string',
            'default'           => '0',
            'sanitize_callback' => $checkbox_sanitizer,
        ]);
        register_setting('supportivo_settings_general', 'supportivo_ui_enabled', [
            'type'              => 'string',
            'default'           => '1',
            'sanitize_callback' => $checkbox_sanitizer,
        ]);

        // Email notifications
        register_setting('supportivo_settings_general', 'supportivo_email_notifications_enabled', [
            'type'    => 'string',
            'sanitize_callback' => function ($v) {
                // Accepts both the raw HTML checkbox value ('1', from the
                // Settings page form) and an already-correct 'yes' (written
                // directly via update_option() from the setup wizard) —
                // register_setting()'s sanitize callback intercepts every
                // update_option() call for this option, not just form saves.
                return in_array($v, ['1', 'yes'], true) ? 'yes' : 'no';
            },
        ]);
        register_setting('supportivo_settings_general', 'supportivo_email_from_name', [
            'type' => 'string',
            'default' => '',
            'sanitize_callback' => 'sanitize_text_field',
        ]);
        register_setting('supportivo_settings_general', 'supportivo_email_from_address', [
            'type' => 'string',
            'default' => '',
            'sanitize_callback' => function ($v) {
                return sanitize_email(supportivo_request_string($v));
            },
        ]);

        // Staff Management
        // Accepts both the raw HTML checkbox value ('1', from the Settings
        // page form) and an already-correct 'yes' (written directly via
        // update_option() from the setup wizard).
        register_setting('supportivo_settings_general', 'supportivo_staff_enabled', [
            'type'              => 'string',
            'sanitize_callback' => $keep_when_absent('supportivo_staff_enabled', $yes_no),
        ]);

        // WooCommerce packages: saved with the Support Hours tab (same group).
        register_setting('supportivo_support_hours', 'supportivo_woocommerce_enabled', [
            'type'              => 'string',
            'sanitize_callback' => $keep_when_absent('supportivo_woocommerce_enabled', $yes_no),
        ]);

        // File settings
        register_setting('supportivo_settings_general', 'supportivo_files_enabled', [
            'type'              => 'string',
            'sanitize_callback' => $checkbox_sanitizer,
        ]);
        register_setting('supportivo_settings_general', 'supportivo_files_max_size_mb', [
            'type' => 'integer',
            'sanitize_callback' => $number('supportivo_files_max_size_mb', 20, function ($v) {
                $v = (int) $v;
                return $v > 0 ? $v : 20;
            }),
        ]);

        register_setting('supportivo_settings_general', 'supportivo_files_allowed_exts', [
            'type' => 'string',
            'sanitize_callback' => function ($v) {
                // "png,jpg,pdf,zip"; spaces, semicolons and dots separate too
                // ("PNG, .pdf; zip"), so no two types run together.
                $parts = Supportivo_Files::split_extensions(supportivo_request_string($v));
                // Types a browser or server may run (html, svg, php, ...) are dropped.
                $parts = Supportivo_Files::without_blocked_extensions($parts);
                if (empty($parts)) {
                    $parts = ['png', 'jpg', 'jpeg', 'pdf', 'zip'];
                }
                return implode(',', $parts);
            }
        ]);

        register_setting('supportivo_settings_general', 'supportivo_autoclose_days', [
            'type' => 'integer',
            'sanitize_callback' => $number('supportivo_autoclose_days', 14, fn($v) => max(1, (int) $v)),
            'default' => 14,
        ]);

        // NEW: grouped settings
        register_setting('supportivo_settings_general', 'supportivo_settings', [
            'type'              => 'array',
            'sanitize_callback' => function ($v) {
                // Its keys are on two Settings tabs: a key not sent, or left
                // empty, keeps the stored value.
                $v      = is_array($v) ? array_filter($v, static fn($one) => is_scalar($one) && trim((string) $one) !== '') : [];
                $stored = get_option('supportivo_settings', []);
                $stored = is_array($stored) ? $stored : [];
                $pick   = function (string $k, int $def) use ($v, $stored) {
                    return absint($v[$k] ?? $stored[$k] ?? $def);
                };
                return [
                    'tickets_per_page'  => max(1, min(200, $pick('tickets_per_page', 20))),
                    'messages_per_page' => max(1, min(200, $pick('messages_per_page', 30))),
                    'files_per_page'    => max(1, min(200, $pick('files_per_page', 20))),
                    'max_width'         => max(900, min(1920, $pick('max_width', 1280))),
                ];
            },
        ]);

        // supportivo_sla_hours is not registered: the SLA Priority card that
        // wrote it was removed in 1.0.5 (no code used the value). A stored
        // value is kept as it is.

        // Support Hours settings (separate settings group, own form —
        // unaffected by the group-collision bug above; all 3 of its fields
        // live in the same single form).
        register_setting('supportivo_support_hours', 'supportivo_hours_enabled', [
            'type'              => 'string',
            'sanitize_callback' => $checkbox_sanitizer,
        ]);
        register_setting('supportivo_support_hours', 'supportivo_hours_required', [
            'type'              => 'string',
            'sanitize_callback' => $checkbox_sanitizer,
        ]);
        register_setting('supportivo_support_hours', 'supportivo_hours_expiration', [
            'type'              => 'string',
            'sanitize_callback' => $keep_when_absent('supportivo_hours_expiration', $checkbox_sanitizer),
        ]);
        // How long the hours of a new one-off plan last by default (months);
        // set by the setup wizard too. Each plan can still be changed on its own.
        register_setting('supportivo_support_hours', 'supportivo_hours_expire_months', [
            'type'              => 'integer',
            'sanitize_callback' => $number('supportivo_hours_expire_months', 12, static function ($v) {
                return max(1, min(60, absint($v ?: 12)));
            }),
        ]);

        // Profile page
        register_setting('supportivo_settings_general', 'supportivo_profile_enabled', [
            'type'              => 'string',
            'default'           => 'yes',
            'sanitize_callback' => function ($v) {
                return in_array($v, ['1', 'yes'], true) ? 'yes' : 'no';
            },
        ]);
    }

    /**
     * supportivo_hours_expire_enabled is the setup wizard's older copy of the
     * Hours Expiry switch (yes/no): it follows supportivo_hours_expiration, so
     * the two never disagree.
     */
    public static function expiry_switch_updated($old, $value): void
    {
        update_option('supportivo_hours_expire_enabled', (string) $value === '1' ? 'yes' : 'no');
    }

    public static function expiry_switch_added($option, $value): void
    {
        update_option('supportivo_hours_expire_enabled', (string) $value === '1' ? 'yes' : 'no');
    }

    public static function defaults()
    {
        return [
            'tickets_per_page'  => 20,
            'messages_per_page' => 30,
            'files_per_page'    => 20,
            'max_width'         => 1280,
            'files_enabled'     => (bool) get_option('supportivo_files_enabled', false),
            'files_max_size_mb' => (int) get_option('supportivo_files_max_size_mb', 20),
        ];
    }

    public static function get($key)
    {
        $defaults = self::defaults();
        $options  = get_option('supportivo_settings', []);

        return $options[$key] ?? $defaults[$key] ?? null;
    }

    /**
     * ======================================================
     * SUPPORT HOURS HELPERS
     * ======================================================
     */
    public static function hours_enabled(): bool
    {
        return get_option('supportivo_hours_enabled') == '1';
    }

    public static function hours_required(): bool
    {
        return get_option('supportivo_hours_required') == '1';
    }

    public static function hours_expiration(): bool
    {
        return get_option('supportivo_hours_expiration') == '1';
    }

    /**
     * ======================================================
     * FILES MODULE TOGGLE HANDLER
     * ======================================================
     */
    public static function handle_files_toggle()
    {
        // Trigger only when saving the General Settings form (options.php) —
        // supportivo_files_enabled lives in the 'supportivo_settings_general'
        // group (see register(), above).
        if (!isset($_POST['option_page']) || $_POST['option_page'] !== 'supportivo_settings_general') {
            return;
        }

        if (!current_user_can('manage_options')) {
            return;
        }

        // WP nonce for options.php
        if (
            !isset($_POST['_wpnonce']) ||
            !wp_verify_nonce(sanitize_text_field(wp_unslash($_POST['_wpnonce'])), 'supportivo_settings_general-options')
        ) {
            return;
        }

        // checkbox: if missing, it's disabled
        // (the form sends a hidden "0" before the checkbox)
        $enabled = isset($_POST['supportivo_files_enabled']) && $_POST['supportivo_files_enabled'] === '1' ? 1 : 0;

        // if not enabled -> do nothing (do NOT delete tables)
        if (!$enabled) {
            return;
        }

        // if already installed -> do nothing
        $version = (int) get_option('supportivo_files_schema_version', 0);
        if ($version >= 1) {
            return;
        }

        // Install files module
        require_once SUPPORTIVO_PATH . 'includes/installers/class-installer-files.php';
        Supportivo_Installer_Files::install();
    }

    /**
     * ======================================================
     * GET MAX WIDTH CSS
     * ======================================================
     */
    public static function get_max_width_css()
    {
        $ui_mode = apply_filters('supportivo_ui_mode', 'plugin');

        // Theme mode → always full width
        if ($ui_mode === 'theme') {
            return '100%';
        }

        $raw = self::get('max_width');

        // Αν είναι αριθμός → px
        if (is_numeric($raw)) {
            return absint($raw) . 'px';
        }

        // Αν είναι string με μονάδα (π.χ. 80%, 1200px, 90vw)
        if (is_string($raw) && preg_match('/(px|%|vw)$/', trim($raw))) {
            return trim($raw);
        }

        // Fallback
        return '1280px';
    }
}
