<?php

defined( 'ABSPATH' ) || exit;
// phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- custom tables (no WP_Query/post-type equivalent); data changes on every write, not a caching candidate
class Supportivo_Installer {
    public static function install() {
        global $wpdb;
        require_once ABSPATH . 'wp-admin/includes/upgrade.php';
        $charset = $wpdb->get_charset_collate();
        /**
         * ======================================================
         * EXISTING TABLES (ΔΕΝ ΑΛΛΑΖΟΥΝ)
         * ======================================================
         */
        // Supportivo tickets table
        $tickets_table = $wpdb->prefix . 'supportivo_tickets';
        $sql_tickets = "CREATE TABLE {$tickets_table} (\n            id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,\n            user_id BIGINT UNSIGNED NOT NULL,\n            title VARCHAR(255) NOT NULL,\n            status VARCHAR(20) NOT NULL DEFAULT 'open',\n            created_at DATETIME NOT NULL,\n            updated_at DATETIME NULL,\n            PRIMARY KEY (id),\n            KEY user_id (user_id),\n            KEY updated_at (updated_at)\n        ) {$charset};";
        // Supportivo messages table
        $messages_table = $wpdb->prefix . 'supportivo_messages';
        $sql_messages = "CREATE TABLE {$messages_table} (\n            id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,\n            ticket_id BIGINT UNSIGNED NOT NULL,\n            user_id BIGINT UNSIGNED NOT NULL,\n            message TEXT NOT NULL,\n            created_at DATETIME NOT NULL,\n            PRIMARY KEY (id),\n            KEY ticket_id (ticket_id),\n            KEY user_id (user_id)\n        ) {$charset};";
        // Logs table
        $logs_table = $wpdb->prefix . 'supportivo_logs';
        $sql_logs = "CREATE TABLE {$logs_table} (\n            id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,\n            level VARCHAR(20) NOT NULL,\n            message TEXT NOT NULL,\n            context LONGTEXT NULL,\n            source VARCHAR(50) DEFAULT 'system',\n            created_at DATETIME NOT NULL,\n            PRIMARY KEY (id),\n            KEY level (level),\n            KEY created_at (created_at)\n        ) {$charset};";
        /**
         * ======================================================
         * NEW TABLES (ΠΡΟΣΘΗΚΗ – ΧΩΡΙΣ BREAKING CHANGES)
         * ======================================================
         */
        // Domains per user (multi-domain support)
        $domains_table = $wpdb->prefix . 'supportivo_domains';
        $sql_domains = "CREATE TABLE {$domains_table} (\n            id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,\n            user_id BIGINT UNSIGNED NOT NULL,\n            domain VARCHAR(255) NOT NULL,\n            is_primary TINYINT(1) DEFAULT 0,\n            created_at DATETIME NOT NULL,\n            PRIMARY KEY (id),\n            KEY user_id (user_id),\n            KEY domain (domain)\n        ) {$charset};";
        // Standalone files (NO wp_media)
        $files_table = $wpdb->prefix . 'supportivo_files';
        $sql_files = "CREATE TABLE {$files_table} (\n            id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,\n            owner_user_id BIGINT UNSIGNED NOT NULL,\n            uploaded_by BIGINT UNSIGNED NOT NULL,\n            original_name VARCHAR(255) NOT NULL,\n            stored_name VARCHAR(255) NOT NULL,\n            mime_type VARCHAR(100) NOT NULL,\n            file_size BIGINT UNSIGNED NOT NULL,\n            storage_driver VARCHAR(50) DEFAULT 'local',\n            storage_path TEXT NOT NULL,\n            visibility VARCHAR(20) DEFAULT 'private',\n            created_at DATETIME NOT NULL,\n            PRIMARY KEY (id),\n            KEY owner_user_id (owner_user_id),\n            KEY uploaded_by (uploaded_by),\n            KEY created_at (created_at)\n        ) {$charset};";
        // Polymorphic file relations (ticket / message / time / export / none)
        $file_links_table = $wpdb->prefix . 'supportivo_file_links';
        $sql_file_links = "CREATE TABLE {$file_links_table} (\n            id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,\n            file_id BIGINT UNSIGNED NOT NULL,\n            object_type VARCHAR(50) NOT NULL,\n            object_id BIGINT UNSIGNED NULL,\n            created_at DATETIME NOT NULL,\n            PRIMARY KEY (id),\n            KEY file_id (file_id),\n            KEY object_lookup (object_type, object_id)\n        ) {$charset};";
        // Flexible ticket metadata (category, SLA, domain, etc)
        $ticket_meta_table = $wpdb->prefix . 'supportivo_ticket_meta';
        $sql_ticket_meta = "CREATE TABLE {$ticket_meta_table} (\n            ticket_id BIGINT UNSIGNED NOT NULL,\n            meta_key VARCHAR(100) NOT NULL,\n            meta_value LONGTEXT NULL,\n            PRIMARY KEY (ticket_id, meta_key),\n            KEY meta_key (meta_key)\n        ) {$charset};";
        // Time tracking (support packages, billing, stats)
        $time_entries_table = $wpdb->prefix . 'supportivo_time_entries';
        $sql_time_entries = "CREATE TABLE {$time_entries_table} (\n            id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,\n            ticket_id BIGINT UNSIGNED NULL,\n            user_id BIGINT UNSIGNED NOT NULL,\n            minutes INT NOT NULL DEFAULT 0,\n            source VARCHAR(50) NOT NULL DEFAULT '',\n            note TEXT NULL,\n            created_at DATETIME NOT NULL,\n            expires_at DATETIME NULL,\n            expired TINYINT(1) NOT NULL DEFAULT 0,\n            PRIMARY KEY (id),\n            KEY ticket_id (ticket_id),\n            KEY user_id (user_id),\n            KEY expires_at (expires_at)\n        ) {$charset};";
        /**
         * ======================================================
         * TEMPLATE-BASED TICKETING SYSTEM TABLES
         * ======================================================
         */
        // Templates (predefined ticket categories/types)
        $templates_table = $wpdb->prefix . 'supportivo_templates';
        $sql_templates = "CREATE TABLE {$templates_table} (\n            id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,\n            name VARCHAR(255) NOT NULL,\n            slug VARCHAR(255) NOT NULL,\n            description TEXT NULL,\n            icon VARCHAR(100) NULL,\n            type VARCHAR(20) DEFAULT 'custom',\n            is_locked TINYINT(1) DEFAULT 0,\n            is_active TINYINT(1) DEFAULT 1,\n            sort_order INT UNSIGNED DEFAULT 0,\n            created_at DATETIME NOT NULL,\n            updated_at DATETIME NULL,\n            PRIMARY KEY (id),\n            UNIQUE KEY slug (slug),\n            KEY type (type),\n            KEY is_locked (is_locked),\n            KEY is_active (is_active),\n            KEY sort_order (sort_order)\n        ) {$charset};";
        // Template fields (dynamic form fields per template)
        $template_fields_table = $wpdb->prefix . 'supportivo_template_fields';
        $sql_template_fields = "CREATE TABLE {$template_fields_table} (\n            id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,\n            template_id BIGINT UNSIGNED NOT NULL,\n            field_key VARCHAR(100) NOT NULL,\n            field_label VARCHAR(255) NOT NULL,\n            field_type VARCHAR(50) NOT NULL,\n            field_options LONGTEXT NULL,\n            placeholder VARCHAR(255) NULL,\n            is_required TINYINT(1) DEFAULT 0,\n            validation_rules LONGTEXT NULL,\n            sort_order INT UNSIGNED DEFAULT 0,\n            help_text TEXT NULL,\n            conditional_logic LONGTEXT NULL,\n            created_at DATETIME NOT NULL,\n            PRIMARY KEY (id),\n            KEY template_id (template_id),\n            KEY field_key (field_key),\n            KEY sort_order (sort_order)\n        ) {$charset};";
        // SLA rules (Service Level Agreement per template/priority)
        $sla_rules_table = $wpdb->prefix . 'supportivo_sla_rules';
        $sql_sla_rules = "CREATE TABLE {$sla_rules_table} (\n            id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,\n            template_id BIGINT UNSIGNED NOT NULL,\n            priority VARCHAR(50) NOT NULL,\n            response_time_hours INT UNSIGNED NOT NULL,\n            resolution_time_hours INT UNSIGNED NOT NULL,\n            description TEXT NULL,\n            color VARCHAR(20) NULL,\n            sort_order INT UNSIGNED DEFAULT 0,\n            is_active TINYINT(1) DEFAULT 1,\n            created_at DATETIME NOT NULL,\n            updated_at DATETIME NULL,\n            PRIMARY KEY (id),\n            KEY template_id (template_id),\n            KEY priority (priority),\n            KEY is_active (is_active)\n        ) {$charset};";
        // Categories (hierarchical: category > subcategory > sub-subcategory)
        $categories_table = $wpdb->prefix . 'supportivo_categories';
        $sql_categories = "CREATE TABLE {$categories_table} (\n            id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,\n            template_id BIGINT UNSIGNED NOT NULL,\n            parent_id BIGINT UNSIGNED NULL,\n            name VARCHAR(255) NOT NULL,\n            slug VARCHAR(255) NOT NULL,\n            level TINYINT UNSIGNED NOT NULL DEFAULT 1,\n            sla_priority VARCHAR(50) NULL,\n            request_type VARCHAR(100) NULL,\n            required_fields LONGTEXT NULL,\n            sort_order INT UNSIGNED DEFAULT 0,\n            is_active TINYINT(1) DEFAULT 1,\n            created_at DATETIME NOT NULL,\n            PRIMARY KEY (id),\n            KEY template_id (template_id),\n            KEY parent_id (parent_id),\n            KEY slug (slug),\n            KEY level (level),\n            KEY is_active (is_active)\n        ) {$charset};";
        /**
         * ======================================================
         * RUN MIGRATIONS
         * ======================================================
         */
        dbDelta( $sql_tickets );
        dbDelta( $sql_messages );
        dbDelta( $sql_logs );
        dbDelta( $sql_domains );
        dbDelta( $sql_files );
        dbDelta( $sql_file_links );
        dbDelta( $sql_ticket_meta );
        dbDelta( $sql_time_entries );
        // Migration: add missing columns to existing installations
        // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared,PluginCheck.Security.DirectDB.UnescapedDBParameter -- table name is an internal constant, never user input
        $existing_columns = $wpdb->get_col( "DESCRIBE {$time_entries_table}", 0 );
        if ( !in_array( 'source', $existing_columns ) ) {
            // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared,PluginCheck.Security.DirectDB.UnescapedDBParameter,WordPress.DB.DirectDatabaseQuery.SchemaChange -- table name is internal; one-time activation-time schema migration, no user input
            $wpdb->query( "ALTER TABLE {$time_entries_table} ADD COLUMN `source` VARCHAR(50) NOT NULL DEFAULT '' AFTER `minutes`" );
        }
        if ( !in_array( 'expires_at', $existing_columns ) ) {
            // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared,PluginCheck.Security.DirectDB.UnescapedDBParameter,WordPress.DB.DirectDatabaseQuery.SchemaChange -- table name is internal; one-time activation-time schema migration, no user input
            $wpdb->query( "ALTER TABLE {$time_entries_table} ADD COLUMN `expires_at` DATETIME NULL AFTER `created_at`" );
        }
        if ( !in_array( 'expired', $existing_columns ) ) {
            // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared,PluginCheck.Security.DirectDB.UnescapedDBParameter,WordPress.DB.DirectDatabaseQuery.SchemaChange -- table name is internal; one-time activation-time schema migration, no user input
            $wpdb->query( "ALTER TABLE {$time_entries_table} ADD COLUMN `expired` TINYINT(1) NOT NULL DEFAULT 0 AFTER `expires_at`" );
        }
        // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared,PluginCheck.Security.DirectDB.UnescapedDBParameter -- table name is an internal constant, never user input
        if ( $wpdb->get_var( "SELECT DATA_TYPE FROM INFORMATION_SCHEMA.COLUMNS WHERE TABLE_NAME='{$time_entries_table}' AND COLUMN_NAME='minutes'" ) === 'int unsigned' ) {
            // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared,PluginCheck.Security.DirectDB.UnescapedDBParameter,WordPress.DB.DirectDatabaseQuery.SchemaChange -- table name is internal; one-time activation-time schema migration, no user input
            $wpdb->query( "ALTER TABLE {$time_entries_table} MODIFY COLUMN `minutes` INT NOT NULL DEFAULT 0" );
        }
        /**
         * ======================================================
         * DEFAULT OPTIONS
         * ======================================================
         */
        add_option( 'supportivo_debug_enabled', false );
        // Setup wizard options — set on first install only
        if ( get_option( 'supportivo_setup_completed' ) !== 'yes' ) {
            update_option( 'supportivo_needs_setup', 'yes' );
            update_option( 'supportivo_setup_completed', 'no' );
        }
        // Reset per-activation guard so a genuine future free->premium
        // transition can still prompt the post-upgrade wizard once (see
        // supportivo_redirect_to_wizard_after_premium_activation()).
        delete_option( 'supportivo_premium_wizard_prompted' );
        add_option( 'supportivo_debug_level', 'error' );
        // Seed pages always (idempotent)
        self::seed_pages();
        Supportivo_Debug::log(
            'Installer ran – supportivo tables checked/created',
            [],
            'info',
            'installer'
        );
    }

    /**
     * ======================================================
     * SEED DEFAULT BUILT-IN TEMPLATES
     * ======================================================
     */
    /**
     * Seed ONLY the Quick Ticket template on fresh install.
     * All other templates are imported via the Setup Wizard.
     */
    protected static function seed_simple_template() : void {
        if ( !class_exists( 'Supportivo_Templates' ) ) {
            return;
        }
        $existing = Supportivo_Templates::get_by_slug( 'simple' );
        if ( $existing ) {
            // Auto-rename if still called 'Simple' or 'Απλό'
            if ( in_array( $existing->name, ['Simple', 'Απλό', 'Απλο'], true ) ) {
                Supportivo_Templates::update( $existing->id, [
                    'name' => __( 'Quick Ticket', 'supportivo-ticketing-helpdesk' ),
                ] );
            }
            if ( !get_option( 'supportivo_active_template' ) ) {
                update_option( 'supportivo_active_template', $existing->id );
            }
            return;
        }
        $template_id = Supportivo_Templates::create( [
            'name'        => __( 'Quick Ticket', 'supportivo-ticketing-helpdesk' ),
            'slug'        => 'simple',
            'description' => __( 'Basic ticket: title, description and file attachments only. No categories required.', 'supportivo-ticketing-helpdesk' ),
            'icon'        => 'dashicons-email-alt',
            'type'        => 'built-in',
            'is_locked'   => 1,
            'is_active'   => 1,
            'sort_order'  => 0,
        ] );
        if ( $template_id ) {
            update_option( 'supportivo_active_template', $template_id );
        }
    }

    protected static function seed_default_templates() {
        if ( !class_exists( 'Supportivo_Templates' ) || !class_exists( 'Supportivo_Categories' ) ) {
            return;
        }
        $templates = [
            [
                'name'        => __( 'Quick Ticket', 'supportivo-ticketing-helpdesk' ),
                'slug'        => 'simple',
                'description' => 'Basic ticket: title, description and file attachments only. No categories required.',
                'icon'        => 'dashicons-email-alt',
                'csv_file'    => null,
            ],
            [
                'name'        => 'Digital Agency',
                'slug'        => 'digital-agency',
                'description' => 'Support template for digital marketing and creative agencies',
                'icon'        => 'dashicons-admin-multisite',
                'csv_file'    => 'digital-agency.csv',
            ],
            [
                'name'        => 'Developer',
                'slug'        => 'developer',
                'description' => 'Support template for software development and technical services',
                'icon'        => 'dashicons-admin-tools',
                'csv_file'    => 'developer.csv',
            ],
            [
                'name'        => 'Designer',
                'slug'        => 'designer',
                'description' => 'Support template for graphic design and creative services',
                'icon'        => 'dashicons-art',
                'csv_file'    => 'designer.csv',
            ],
            [
                'name'        => 'Accountant',
                'slug'        => 'accountant',
                'description' => 'Support template for accounting and financial services',
                'icon'        => 'dashicons-calculator',
                'csv_file'    => 'accountant.csv',
            ]
        ];
        $active_template_id = null;
        foreach ( $templates as $index => $template_data ) {
            // 1. Βρες ή δημιούργησε template
            $template = Supportivo_Templates::get_by_slug( $template_data['slug'] );
            if ( !$template ) {
                $template_id = Supportivo_Templates::create( [
                    'name'        => $template_data['name'],
                    'slug'        => $template_data['slug'],
                    'description' => $template_data['description'],
                    'icon'        => $template_data['icon'],
                    'type'        => 'built-in',
                    'is_locked'   => 1,
                    'is_active'   => 1,
                    'sort_order'  => $index,
                ] );
            } else {
                $template_id = (int) $template->id;
            }
            if ( !$template_id ) {
                continue;
            }
            // 2. Αν έχει ήδη categories → ΜΗΝ πειράζεις τίποτα
            $existing_categories = Supportivo_Categories::count( [
                'template_id' => $template_id,
            ] );
            if ( $existing_categories > 0 ) {
                continue;
            }
            // 3. Import CSV ΜΟΝΟ αν δεν υπάρχουν categories και υπάρχει csv_file
            if ( !empty( $template_data['csv_file'] ) ) {
                $csv_path = self::get_data_file_path( $template_data['csv_file'] );
                if ( !empty( $csv_path ) && class_exists( 'Supportivo_Excel_Importer' ) ) {
                    Supportivo_Excel_Importer::import_from_excel( $csv_path, $template_id, [
                        'clear_existing' => false,
                        'sla_hours'      => Supportivo_Excel_Importer::get_default_sla_hours(),
                    ] );
                }
            }
            if ( $index === 0 ) {
                $active_template_id = $template_id;
            }
        }
        if ( $active_template_id ) {
            update_option( 'supportivo_active_template', $active_template_id );
        }
    }

    /**
     * ======================================================
     * SEED PORTAL PAGES (runs on activation, idempotent)
     * Same pattern as WooCommerce page installer.
     * ======================================================
     */
    public static function seed_pages() : void {
        $pages = [
            'login'         => [
                'title'     => 'Login',
                'slug'      => 'login',
                'template'  => 'page-login.php',
                'option'    => 'supportivo_page_login',
                'shortcode' => ( class_exists( 'Supportivo_Login_Content_Migration' ) ? Supportivo_Login_Content_Migration::default_content() : '' ),
            ],
            'dashboard'     => [
                'title'     => 'Dashboard',
                'slug'      => 'dashboard',
                'template'  => 'page-dashboard.php',
                'option'    => 'supportivo_page_dashboard',
                'shortcode' => '[supportivo_dashboard]',
            ],
            'tickets'       => [
                'title'     => 'Tickets',
                'slug'      => 'tickets',
                'template'  => 'page-tickets.php',
                'option'    => 'supportivo_page_tickets',
                'shortcode' => '[supportivo_tickets]',
            ],
            'ticket'        => [
                'title'     => 'Ticket',
                'slug'      => 'ticket',
                'template'  => 'page-ticket.php',
                'option'    => 'supportivo_page_ticket',
                'shortcode' => '[supportivo_ticket]',
            ],
            'files'         => [
                'title'     => 'My Files',
                'slug'      => 'files',
                'template'  => 'page-files.php',
                'option'    => 'supportivo_page_files',
                'shortcode' => '[supportivo_files]',
            ],
            'support-hours' => [
                'title'     => 'Support Hours',
                'slug'      => 'support-hours',
                'template'  => 'page-support-hours.php',
                'option'    => 'supportivo_page_support_hours',
                'shortcode' => '[supportivo_support_hours]',
                'requires'  => [],
            ],
            'profile'       => [
                'title'     => 'My Profile',
                'slug'      => 'profile',
                'template'  => 'page-profile.php',
                'option'    => 'supportivo_page_profile',
                'shortcode' => '[supportivo_profile]',
            ],
        ];
        foreach ( $pages as $page ) {
            // Έλεγχος προϋποθέσεων
            if ( !empty( $page['requires'] ) ) {
                if ( in_array( 'woocommerce', $page['requires'], true ) && !class_exists( 'WooCommerce' ) ) {
                    continue;
                }
                if ( in_array( 'hours_enabled', $page['requires'], true ) && !get_option( 'supportivo_hours_enabled' ) ) {
                    continue;
                }
                if ( in_array( 'woocommerce_packages_enabled', $page['requires'], true ) && get_option( 'supportivo_woocommerce_enabled' ) !== 'yes' ) {
                    continue;
                }
            }
            $existing_id = (int) get_option( $page['option'], 0 );
            // Αν υπάρχει ήδη και δεν έχει διαγραφεί → skip
            if ( $existing_id && get_post_status( $existing_id ) === 'publish' ) {
                // Βεβαιώσου ότι έχει shortcode αν δεν υπάρχει περιεχόμενο
                if ( !empty( $page['shortcode'] ) ) {
                    $post = get_post( $existing_id );
                    if ( $post && empty( trim( $post->post_content ) ) ) {
                        wp_update_post( [
                            'ID'           => $existing_id,
                            'post_content' => $page['shortcode'],
                        ] );
                    }
                }
                continue;
            }
            // Ψάξε με slug
            $existing = get_page_by_path( $page['slug'] );
            if ( $existing && $existing->post_status === 'publish' ) {
                update_option( $page['option'], $existing->ID );
                if ( get_page_template_slug( $existing->ID ) !== $page['template'] ) {
                    update_post_meta( $existing->ID, '_wp_page_template', $page['template'] );
                }
                if ( !empty( $page['shortcode'] ) && empty( trim( $existing->post_content ) ) ) {
                    wp_update_post( [
                        'ID'           => $existing->ID,
                        'post_content' => $page['shortcode'],
                    ] );
                }
                continue;
            }
            // Only gate page creation on the companion theme template when
            // this page has no shortcode of its own (currently just Login).
            // A page with a real shortcode (Dashboard, Tickets, etc.)
            // degrades gracefully without the theme via that shortcode, so
            // it must always be created — gating it here was a regression
            // that silently created ZERO plugin pages on a theme-less
            // install. Only a page with empty post_content and no theme
            // template would have nothing to render at all, so that's the
            // only case worth skipping. This still only gates *creating* a
            // brand-new page here; an already-existing page (handled by the
            // two branches above) is never touched by this check, so
            // deactivating/switching the theme later can't delete or break
            // a page that was already seeded.
            if ( empty( $page['shortcode'] ) && empty( locate_template( $page['template'] ) ) ) {
                continue;
            }
            // Δημιούργησε τη σελίδα
            $page_id = wp_insert_post( [
                'post_title'     => $page['title'],
                'post_name'      => $page['slug'],
                'post_status'    => 'publish',
                'post_type'      => 'page',
                'post_content'   => $page['shortcode'] ?? '',
                'comment_status' => 'closed',
            ] );
            if ( $page_id && !is_wp_error( $page_id ) ) {
                update_post_meta( $page_id, '_wp_page_template', $page['template'] );
                update_option( $page['option'], $page_id );
                Supportivo_Debug::log(
                    'Supportivo page created',
                    [
                        'page' => $page['slug'],
                        'id'   => $page_id,
                    ],
                    'info',
                    'installer'
                );
            }
        }
    }

    /**
     * Install a single template by key (for wizard)
     */
    public static function install_template_by_key( string $template_key ) : array {
        $builtin = self::get_builtin_template_meta();
        if ( !isset( $builtin[$template_key] ) ) {
            return [];
        }
        $meta = $builtin[$template_key];
        if ( !class_exists( 'Supportivo_Templates' ) || !class_exists( 'Supportivo_Categories' ) ) {
            return [];
        }
        $template = Supportivo_Templates::get_by_slug( $template_key );
        if ( !$template ) {
            $template_id = Supportivo_Templates::create( [
                'name'        => $meta['name'],
                'slug'        => $template_key,
                'description' => $meta['description'],
                'icon'        => $meta['icon'],
                'type'        => 'built-in',
                'is_locked'   => 1,
                'is_active'   => 0,
                'sort_order'  => $meta['sort_order'],
            ] );
        } else {
            $template_id = (int) $template->id;
        }
        if ( !$template_id ) {
            return [];
        }
        $cats_before = Supportivo_Categories::count( [
            'template_id' => $template_id,
        ] );
        if ( $cats_before === 0 && !empty( $meta['csv_file'] ) ) {
            $csv_path = self::get_data_file_path( $meta['csv_file'] );
            if ( !empty( $csv_path ) && class_exists( 'Supportivo_Excel_Importer' ) ) {
                Supportivo_Excel_Importer::import_from_excel( $csv_path, $template_id, [
                    'clear_existing' => false,
                    'sla_hours'      => Supportivo_Excel_Importer::get_default_sla_hours(),
                ] );
            }
        }
        return [
            'template_id' => $template_id,
            'categories'  => Supportivo_Categories::count( [
                'template_id' => $template_id,
            ] ),
        ];
    }

    public static function get_builtin_template_meta() : array {
        return [
            'simple'         => [
                'name'        => __( 'Quick Ticket', 'supportivo-ticketing-helpdesk' ),
                'description' => __( 'Basic ticket: title, description and file attachments only.', 'supportivo-ticketing-helpdesk' ),
                'icon'        => 'dashicons-email-alt',
                'csv_file'    => null,
                'sort_order'  => 0,
            ],
            'developer'      => [
                'name'        => __( 'Developer', 'supportivo-ticketing-helpdesk' ),
                'description' => __( 'Support template for software development and technical services', 'supportivo-ticketing-helpdesk' ),
                'icon'        => 'dashicons-admin-tools',
                'csv_file'    => 'developer.csv',
                'sort_order'  => 1,
            ],
            'designer'       => [
                'name'        => __( 'Designer', 'supportivo-ticketing-helpdesk' ),
                'description' => __( 'Support template for graphic design and creative services', 'supportivo-ticketing-helpdesk' ),
                'icon'        => 'dashicons-art',
                'csv_file'    => 'designer.csv',
                'sort_order'  => 2,
            ],
            'accountant'     => [
                'name'        => __( 'Accountant', 'supportivo-ticketing-helpdesk' ),
                'description' => __( 'Support template for accounting and financial services', 'supportivo-ticketing-helpdesk' ),
                'icon'        => 'dashicons-calculator',
                'csv_file'    => 'accountant.csv',
                'sort_order'  => 3,
            ],
            'digital-agency' => [
                'name'        => 'Digital Agency',
                'description' => __( 'Support template for digital marketing and creative agencies', 'supportivo-ticketing-helpdesk' ),
                'icon'        => 'dashicons-admin-multisite',
                'csv_file'    => 'digital-agency.csv',
                'sort_order'  => 4,
            ],
        ];
    }

    public static function uninstall() {
        Supportivo_Debug::log(
            'Plugin uninstalled',
            [],
            'warning',
            'installer'
        );
        // intentionally not deleting tables
    }

    /**
     * Get the locale folder for data CSV files.
     * Maps WordPress locale to a supported language folder.
     */
    public static function get_data_locale() : string {
        $locale = get_locale();
        if ( strpos( $locale, 'el' ) === 0 ) {
            return 'el';
        }
        if ( strpos( $locale, 'en' ) === 0 ) {
            return 'en';
        }
        return 'en';
    }

    /**
     * Get the full path to a data CSV file, with locale fallback.
     * Looks first in data/{locale}/, then falls back to data/en/.
     */
    public static function get_data_file_path( string $filename ) : string {
        $filename = sanitize_file_name( $filename );
        $locale = self::get_data_locale();
        $localized_path = SUPPORTIVO_PATH . 'data/' . $locale . '/' . $filename;
        $fallback_path = SUPPORTIVO_PATH . 'data/en/' . $filename;
        if ( file_exists( $localized_path ) ) {
            return $localized_path;
        }
        if ( file_exists( $fallback_path ) ) {
            return $fallback_path;
        }
        return '';
    }

}
