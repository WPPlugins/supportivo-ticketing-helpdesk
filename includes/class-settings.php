<?php
defined('ABSPATH') || exit;

class Supportivo_Settings
{
    public static function init()
    {
        add_action('admin_init', [__CLASS__, 'register']);
        add_action('admin_init', [__CLASS__, 'handle_excel_upload']);
        add_action('admin_init', [__CLASS__, 'handle_sla_settings']);
        add_action('admin_init', [__CLASS__, 'handle_files_toggle']);
    }

    public static function register()
    {
        $checkbox_sanitizer = function ($v) {
            return ($v === '1' || $v === 1 || $v === true) ? '1' : '0';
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
            'sanitize_callback' => fn($v) => max(1, absint($v)),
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
            'sanitize_callback' => 'sanitize_email',
        ]);

        // Staff Management
        register_setting('supportivo_settings_general', 'supportivo_staff_enabled', [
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

        // WooCommerce Integration — its own form, its own group (see the
        // note above the first register_setting() call in this method).
        register_setting('supportivo_settings_woocommerce', 'supportivo_woocommerce_enabled', [
            'type'    => 'string',
            'sanitize_callback' => function ($v) {
                return in_array($v, ['1', 'yes'], true) ? 'yes' : 'no';
            },
        ]);

        // File settings
        register_setting('supportivo_settings_general', 'supportivo_files_enabled', [
            'type'              => 'string',
            'sanitize_callback' => $checkbox_sanitizer,
        ]);
        register_setting('supportivo_settings_general', 'supportivo_files_max_size_mb', [
            'type' => 'integer',
            'sanitize_callback' => function ($v) {
                $v = (int) $v;
                return $v > 0 ? $v : 20;
            }
        ]);

        register_setting('supportivo_settings_general', 'supportivo_files_allowed_exts', [
            'type' => 'string',
            'sanitize_callback' => function ($v) {
                // accepts: "png,jpg,pdf,zip"
                $v = strtolower((string) $v);
                $parts = array_filter(array_map('trim', explode(',', $v)));
                // keep only a-z0-9
                $parts = array_map(function ($x) {
                    return preg_replace('/[^a-z0-9]/', '', $x);
                }, $parts);
                $parts = array_values(array_unique(array_filter($parts)));
                if (empty($parts)) {
                    $parts = ['png', 'jpg', 'jpeg', 'pdf', 'zip'];
                }
                return implode(',', $parts);
            }
        ]);

        register_setting('supportivo_settings_general', 'supportivo_autoclose_days', [
            'type' => 'integer',
            'sanitize_callback' => fn($v) => max(1, (int) $v),
            'default' => 14,
        ]);

        // NEW: grouped settings
        register_setting('supportivo_settings_general', 'supportivo_settings', [
            'type'              => 'array',
            'sanitize_callback' => function ($v) {
                $v = is_array($v) ? $v : [];
                return [
                    'tickets_per_page'  => max(1, min(200, absint($v['tickets_per_page'] ?? 20))),
                    'messages_per_page' => max(1, min(200, absint($v['messages_per_page'] ?? 30))),
                    'files_per_page'    => max(1, min(200, absint($v['files_per_page'] ?? 20))),
                    'max_width'         => max(900, min(1920, absint($v['max_width'] ?? 1280))),
                ];
            },
        ]);

        // supportivo_sla_hours is intentionally NOT registered via
        // register_setting() at all (it used to sit in the 'supportivo_settings'
        // group despite never being part of either form built on the
        // Settings API — the SLA Priority card posts to itself and is saved
        // by handle_sla_settings() below via a plain update_option() call,
        // never through options.php). Being registered to a group meant it
        // got silently reset to its hardcoded defaults (2/8/24/48) on every
        // save of the WooCommerce or General Settings forms, since it was
        // never present in either form's own POST. handle_sla_settings()
        // already clamps/sanitizes the value itself, so no sanitize callback
        // is lost by removing the registration.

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
            'sanitize_callback' => $checkbox_sanitizer,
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
     * EXCEL UPLOAD HANDLER
     * ======================================================
     */
    public static function handle_excel_upload()
    {
        // Excel_Importer is Premium only (class-supportivo.php loads it
        // conditionally). This handler is hooked to admin_init unconditionally
        // (see init(), above) — its own gated entry point in admin/categories.php
        // is stripped from the free build, but this endpoint itself isn't, so
        // it needs its own guard to avoid firing on a crafted request.
        if (!class_exists('Supportivo_Excel_Importer')) {
            return;
        }

        // Check if this is an Excel upload request
        if (
            !isset($_POST['supportivo_excel_import_nonce']) ||
            !wp_verify_nonce(sanitize_text_field(wp_unslash($_POST['supportivo_excel_import_nonce'])), 'supportivo_excel_import')
        ) {
            return;
        }

        // Permission check
        if (!current_user_can('manage_options')) {
            return;
        }

        // Validate template ID
        $template_id = isset($_POST['template_id']) ? absint($_POST['template_id']) : 0;
        if (!$template_id) {
            add_settings_error(
                'supportivo_excel_import',
                'no_template',
                __('Please select a template', 'supportivo-ticketing-helpdesk'),
                'error'
            );
            return;
        }

        // Check if file was uploaded
        if (!isset($_FILES['excel_file']) || $_FILES['excel_file']['error'] === UPLOAD_ERR_NO_FILE) {
            add_settings_error(
                'supportivo_excel_import',
                'no_file',
                __('Please select a file to upload', 'supportivo-ticketing-helpdesk'),
                'error'
            );
            return;
        }

        // Validate file
        $validation_errors = Supportivo_Excel_Importer::validate_upload($_FILES['excel_file']);
        if (!empty($validation_errors)) {
            foreach ($validation_errors as $error) {
                add_settings_error(
                    'supportivo_excel_import',
                    'validation_error',
                    $error,
                    'error'
                );
            }
            return;
        }

        // Get options
        $clear_existing = isset($_POST['clear_existing']) && $_POST['clear_existing'] === '1';
        $sla_hours = self::get_sla_hours();

        // Import file
        $result = Supportivo_Excel_Importer::import_from_excel(
            $_FILES['excel_file']['tmp_name'],
            $template_id,
            [
                'clear_existing' => $clear_existing,
                'sla_hours'      => $sla_hours,
            ]
        );

        // Display result
        if ($result['success']) {
            add_settings_error(
                'supportivo_excel_import',
                'import_success',
                $result['message'],
                'success'
            );
        } else {
            add_settings_error(
                'supportivo_excel_import',
                'import_error',
                $result['message'],
                'error'
            );

            // Display individual errors
            foreach ($result['errors'] as $error) {
                add_settings_error(
                    'supportivo_excel_import',
                    'import_error_detail',
                    $error,
                    'error'
                );
            }
        }

        // Store result in transient for display
        set_transient('supportivo_import_result', $result, 30);
    }

    /**
     * ======================================================
     * SLA SETTINGS HANDLER
     * ======================================================
     */
    public static function handle_sla_settings()
    {
        // Check if this is an SLA settings request
        if (
            !isset($_POST['supportivo_sla_nonce']) ||
            !wp_verify_nonce(sanitize_text_field(wp_unslash($_POST['supportivo_sla_nonce'])), 'supportivo_sla_settings')
        ) {
            return;
        }

        // Permission check
        if (!current_user_can('manage_options')) {
            return;
        }

        // Get SLA hours from POST — clamp to the same [1, 168] bounds the
        // form inputs declare (min/max attributes are client-side only and
        // can be bypassed by anyone posting directly to this handler).
        $clamp = static fn($value) => max(1, min(168, absint($value)));

        $sla_hours = [
            'critical' => $clamp(wp_unslash($_POST['sla_critical'] ?? 2)),
            'high'     => $clamp(wp_unslash($_POST['sla_high'] ?? 8)),
            'medium'   => $clamp(wp_unslash($_POST['sla_medium'] ?? 24)),
            'low'      => $clamp(wp_unslash($_POST['sla_low'] ?? 48)),
        ];

        // Save to database (WordPress automatically serializes arrays)
        update_option('supportivo_sla_hours', $sla_hours, false);

        add_settings_error(
            'supportivo_sla_settings',
            'sla_saved',
            __('SLA settings saved successfully', 'supportivo-ticketing-helpdesk'),
            'success'
        );

        if (class_exists('Supportivo_Debug')) {
            Supportivo_Debug::log(
                'SLA settings updated',
                ['sla_hours' => $sla_hours],
                'info',
                'settings'
            );
        }
    }

    /**
     * ======================================================
     * GET SLA HOURS
     * ======================================================
     */
    public static function get_sla_hours()
    {
        $default_sla_hours = [
            'critical' => 2,
            'high'     => 8,
            'medium'   => 24,
            'low'      => 48,
        ];

        $sla_hours = get_option('supportivo_sla_hours', $default_sla_hours);

        // Handle if it's stored as JSON string
        if (is_string($sla_hours)) {
            $decoded = json_decode($sla_hours, true);
            if (is_array($decoded)) {
                $sla_hours = $decoded;
            } else {
                $sla_hours = $default_sla_hours;
            }
        }

        // Ensure it's an array
        if (!is_array($sla_hours)) {
            $sla_hours = $default_sla_hours;
        }

        // Ensure all required keys exist
        $sla_hours = array_merge($default_sla_hours, $sla_hours);

        return $sla_hours;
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
        $enabled = isset($_POST['supportivo_files_enabled']) ? 1 : 0;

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
