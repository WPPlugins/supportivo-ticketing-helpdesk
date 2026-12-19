<?php
/**
 * Clients > Import clients. Included by clients.php ($spv_base, $error).
 */
defined('ABSPATH') || exit;

// phpcs:disable WordPress.Security.NonceVerification.Recommended -- which step, source, filter and result to show
$spv_source = isset($_GET['source']) && $_GET['source'] === 'csv' ? 'csv' : 'users';
$spv_step   = isset($_GET['step']) && $_GET['step'] === 'check' ? 'check' : 'source';
$spv_token  = isset($_GET['token']) ? sanitize_key(wp_unslash($_GET['token'])) : '';
$spv_role   = isset($_GET['role']) ? sanitize_key(wp_unslash($_GET['role'])) : '';
$spv_search = isset($_GET['s']) ? sanitize_text_field(wp_unslash($_GET['s'])) : '';
$spv_ierr   = isset($_GET['import_error']) ? sanitize_key(wp_unslash($_GET['import_error'])) : '';
$spv_done   = isset($_GET['imported']) ? absint($_GET['imported']) : null;
$spv_none   = isset($_GET['not_imported']) ? absint($_GET['not_imported']) : 0;
$spv_mailed = isset($_GET['mailed']) && $_GET['mailed'] === '1';
// phpcs:enable

$spv_here = add_query_arg('view', 'import', $spv_base);
$spv_rows = $spv_step === 'check' ? Supportivo_Client_Import::stored($spv_token) : null;
if ($spv_step === 'check' && $spv_rows === null) {
    $spv_step = 'source';
    $spv_ierr = 'expired';
}
$spv_errors = [
    'no_file'  => __('Please choose a CSV file to upload.', 'supportivo-ticketing-helpdesk'),
    /* translators: %s: largest file size, e.g. "1 MB" */
    'too_big'  => sprintf(__('The file is larger than %s.', 'supportivo-ticketing-helpdesk'), size_format(Supportivo_Client_Import::MAX_BYTES)),
    'not_csv'  => __('The uploaded file is not a valid CSV.', 'supportivo-ticketing-helpdesk'),
    'expired'  => __('This check has expired. Upload the file again.', 'supportivo-ticketing-helpdesk'),
    /* translators: %d: how many form fields PHP accepts */
    'cut'      => sprintf(__('Nothing was imported: the server accepts up to %d form fields (max_input_vars in PHP), and this list has more. Split the file into smaller files.', 'supportivo-ticketing-helpdesk'), (int) ini_get('max_input_vars')),
    'parse'    => $error,
    'hours'    => $error,
];
$spv_sample = "name,email,username,company,vat_number,hours\nGiorgos Papadopoulos,client@example.com,,Papadopoulos Ltd,EL123456789,5h 30m\n";
$spv_step_names = [
    'source' => __('Source', 'supportivo-ticketing-helpdesk'),
    'check'  => __('Check', 'supportivo-ticketing-helpdesk'),
    'import' => __('Import', 'supportivo-ticketing-helpdesk'),
];
?>
<div id="spv-clients-wrap" class="spv-ui">
    <?php
    Supportivo_Admin_UI::header([
        'title'    => __('Import clients', 'supportivo-ticketing-helpdesk'),
        'subtitle' => __('Give portal access to many people at once.', 'supportivo-ticketing-helpdesk'),
        'actions'  => Supportivo_Admin_UI::button('← ' . __('Clients', 'supportivo-ticketing-helpdesk'), $spv_base, 'secondary'),
    ]);
    if ($spv_done !== null) {
        $spv_msg = sprintf(
            /* translators: %s: number of clients */
            _n('%s client imported.', '%s clients imported.', $spv_done, 'supportivo-ticketing-helpdesk'),
            number_format_i18n($spv_done)
        );
        if ($spv_none) {
            /* translators: %s: number of rows or users */
            $spv_msg .= ' ' . sprintf(_n('%s was not imported.', '%s were not imported.', $spv_none, 'supportivo-ticketing-helpdesk'), number_format_i18n($spv_none));
        }
        $spv_msg .= ' ' . ($spv_mailed ? __('An email was sent to each new client.', 'supportivo-ticketing-helpdesk') : __('No email was sent.', 'supportivo-ticketing-helpdesk'));
        Supportivo_Admin_UI::notice($spv_done ? 'success' : 'warning', $spv_msg, '', true);
    }
    if ($spv_ierr !== '' && !empty($spv_errors[$spv_ierr])) {
        Supportivo_Admin_UI::notice('error', $spv_errors[$spv_ierr], '', true);
    }
    ?>

    <div class="spv-ui-body spv-ui-split">
        <nav class="spv-ui-side spv-ui-snav" aria-label="<?php esc_attr_e('Steps', 'supportivo-ticketing-helpdesk'); ?>">
            <?php $spv_i = 0; foreach ($spv_step_names as $spv_k => $spv_n) : $spv_i++; ?>
                <a class="<?php echo $spv_k === $spv_step ? 'is-current' : ''; ?>"<?php echo $spv_k === $spv_step ? ' aria-current="step"' : ''; ?> <?php echo $spv_k === 'source' ? 'href="' . esc_url($spv_here) . '"' : 'role="link" aria-disabled="true"'; ?>>
                    <span><?php echo esc_html(number_format_i18n($spv_i) . ' · ' . $spv_n); ?></span>
                </a>
            <?php endforeach; ?>
        </nav>

        <div class="spv-ui-stack">
        <?php if ($spv_step === 'source') : ?>
            <nav class="spv-ui-tabs" aria-label="<?php esc_attr_e('Source', 'supportivo-ticketing-helpdesk'); ?>">
                <a href="<?php echo esc_url(add_query_arg('source', 'users', $spv_here)); ?>" class="<?php echo $spv_source === 'users' ? 'is-current' : ''; ?>"><?php esc_html_e('Existing WordPress users', 'supportivo-ticketing-helpdesk'); ?></a>
                <a href="<?php echo esc_url(add_query_arg('source', 'csv', $spv_here)); ?>" class="<?php echo $spv_source === 'csv' ? 'is-current' : ''; ?>"><?php esc_html_e('CSV file', 'supportivo-ticketing-helpdesk'); ?></a>
            </nav>

            <?php if ($spv_source === 'users') :
                // Not yet clients and not administrators.
                $spv_roles = [];
                foreach (wp_roles()->role_names as $spv_slug => $spv_rname) {
                    if (in_array($spv_slug, ['administrator', Supportivo_Clients::ROLE], true)) {
                        continue;
                    }
                    $spv_roles[$spv_slug] = translate_user_role($spv_rname);
                }
                $spv_q = [
                    'number'       => 100,
                    'count_total'  => true,
                    'role__not_in' => ['administrator', Supportivo_Clients::ROLE],
                    'orderby'      => 'display_name',
                ];
                if ($spv_role !== '' && isset($spv_roles[$spv_role])) {
                    $spv_q['role'] = $spv_role;
                }
                if ($spv_search !== '') {
                    $spv_q['search']         = '*' . $spv_search . '*';
                    $spv_q['search_columns'] = ['user_login', 'user_email', 'display_name'];
                }
                $spv_uq    = new WP_User_Query($spv_q);
                $spv_more  = $spv_uq->get_total() > 100;
                $spv_users = array_filter($spv_uq->get_results(), static function ($u) {
                    return supportivo_role_refusal($u, 'client') === '';
                });
            ?>
                <div class="spv-ui-card">
                    <form method="get" class="spv-ui-card__body spv-ui-toolbar" style="margin:0" role="search">
                        <input type="hidden" name="page" value="supportivo-clients">
                        <input type="hidden" name="view" value="import">
                        <input type="hidden" name="source" value="users">
                        <label class="screen-reader-text" for="spv-import-role"><?php esc_html_e('Role', 'supportivo-ticketing-helpdesk'); ?></label>
                        <select id="spv-import-role" name="role">
                            <option value=""><?php esc_html_e('All roles', 'supportivo-ticketing-helpdesk'); ?></option>
                            <?php foreach ($spv_roles as $spv_slug => $spv_rname) : ?>
                                <option value="<?php echo esc_attr($spv_slug); ?>" <?php selected($spv_role, $spv_slug); ?>><?php echo esc_html($spv_rname); ?></option>
                            <?php endforeach; ?>
                        </select>
                        <div class="spv-ui-toolbar__grow">
                            <label class="screen-reader-text" for="spv-import-search"><?php esc_html_e('Search users', 'supportivo-ticketing-helpdesk'); ?></label>
                            <input type="search" id="spv-import-search" name="s" value="<?php echo esc_attr($spv_search); ?>" placeholder="<?php esc_attr_e('Search by name, username or email', 'supportivo-ticketing-helpdesk'); ?>">
                        </div>
                        <button type="submit" class="spv-btn spv-btn-secondary"><?php esc_html_e('Search', 'supportivo-ticketing-helpdesk'); ?></button>
                    </form>
                    <form method="post" action="<?php echo esc_url(admin_url('admin-post.php')); ?>">
                        <?php wp_nonce_field('supportivo_import_clients'); ?>
                        <input type="hidden" name="action" value="supportivo_import_clients">
                        <input type="hidden" name="mode" value="users">
                        <p class="spv-ui-card__desc" style="padding:0 18px 10px"><?php esc_html_e('Their account stays as it is; only the client role is added. Administrators and existing clients are not listed.', 'supportivo-ticketing-helpdesk'); ?></p>
                        <table class="spv-ui-table">
                            <thead><tr>
                                <th scope="col" style="width:32px"><input type="checkbox" class="spv-import-all" aria-label="<?php esc_attr_e('Select all', 'supportivo-ticketing-helpdesk'); ?>"></th>
                                <th scope="col"><?php esc_html_e('Name', 'supportivo-ticketing-helpdesk'); ?></th>
                                <th scope="col"><?php esc_html_e('Email', 'supportivo-ticketing-helpdesk'); ?></th>
                                <th scope="col"><?php esc_html_e('Role', 'supportivo-ticketing-helpdesk'); ?></th>
                            </tr></thead>
                            <tbody>
                            <?php if (!$spv_users) : ?>
                                <tr><td colspan="4" class="spv-ui-empty"><?php esc_html_e('No users to import.', 'supportivo-ticketing-helpdesk'); ?></td></tr>
                            <?php else : foreach ($spv_users as $spv_u) :
                                $spv_rn = array_map(static function ($r) use ($spv_roles) { return $spv_roles[$r] ?? $r; }, (array) $spv_u->roles); ?>
                                <tr>
                                    <td><input type="checkbox" name="user_ids[]" value="<?php echo (int) $spv_u->ID; ?>" id="spv-iu-<?php echo (int) $spv_u->ID; ?>"></td>
                                    <td data-label="<?php esc_attr_e('Name', 'supportivo-ticketing-helpdesk'); ?>"><label for="spv-iu-<?php echo (int) $spv_u->ID; ?>"><strong><?php echo esc_html($spv_u->display_name ?: $spv_u->user_login); ?></strong></label></td>
                                    <td data-label="<?php esc_attr_e('Email', 'supportivo-ticketing-helpdesk'); ?>"><?php echo esc_html($spv_u->user_email); ?></td>
                                    <td data-label="<?php esc_attr_e('Role', 'supportivo-ticketing-helpdesk'); ?>"><?php echo esc_html($spv_rn ? implode(', ', $spv_rn) : '—'); ?></td>
                                </tr>
                            <?php endforeach; endif; ?>
                            </tbody>
                        </table>
                        <?php if ($spv_more) : ?>
                            <p class="spv-ui-card__desc" style="padding:0 16px"><?php esc_html_e('Only the first 100 users are shown. Search by name or email to find the others.', 'supportivo-ticketing-helpdesk'); ?></p>
                        <?php endif; ?>
                        <div class="spv-ui-card__foot">
                            <label class="spv-ui-check"><input type="checkbox" name="notify" value="1"> <?php esc_html_e('Email each of them that they have access to the portal', 'supportivo-ticketing-helpdesk'); ?></label>
                            <button type="submit" class="spv-btn" style="margin-left:auto"><?php esc_html_e('Import selected', 'supportivo-ticketing-helpdesk'); ?></button>
                        </div>
                    </form>
                </div>
            <?php else : ?>
                <form class="spv-ui-card" method="post" action="<?php echo esc_url(admin_url('admin-post.php')); ?>" enctype="multipart/form-data">
                    <?php wp_nonce_field('supportivo_import_clients_check'); ?>
                    <input type="hidden" name="action" value="supportivo_import_clients_check">
                    <div class="spv-ui-card__body">
                        <p class="spv-ui-field__help"><?php esc_html_e('Columns:', 'supportivo-ticketing-helpdesk'); ?> <code>name,email,username,company,vat_number,hours</code>
                            &middot; <a href="<?php echo esc_attr('data:text/csv;charset=utf-8,' . rawurlencode($spv_sample)); ?>" download="supportivo-clients-sample.csv"><?php esc_html_e('Download sample CSV', 'supportivo-ticketing-helpdesk'); ?></a></p>
                        <p class="spv-ui-field__help"><?php
                            echo esc_html(sprintf(
                                /* translators: 1: largest file size, 2: largest number of rows */
                                __('Only name and email are needed. Username, company, VAT number and hours (e.g. 5h 30m) are optional. Up to %1$s and %2$s rows. Nothing is imported before you check the rows.', 'supportivo-ticketing-helpdesk'),
                                size_format(Supportivo_Client_Import::MAX_BYTES),
                                number_format_i18n(Supportivo_Client_Import::MAX_ROWS)
                            ));
                        ?></p>
                        <label class="screen-reader-text" for="spv-clients-csv"><?php esc_html_e('CSV file', 'supportivo-ticketing-helpdesk'); ?></label>
                        <input type="file" id="spv-clients-csv" name="clients_csv" accept=".csv,text/csv" required>
                    </div>
                    <div class="spv-ui-card__foot"><button type="submit" class="spv-btn"><?php esc_html_e('Check the file', 'supportivo-ticketing-helpdesk'); ?> →</button></div>
                </form>
            <?php endif; ?>

        <?php else : // check
            $spv_ok = count(array_filter($spv_rows, static function ($r) { return in_array($r['status'], ['new', 'existing'], true); }));
        ?>
            <form class="spv-ui-card" method="post" action="<?php echo esc_url(admin_url('admin-post.php')); ?>">
                <?php wp_nonce_field('supportivo_import_clients'); ?>
                <input type="hidden" name="action" value="supportivo_import_clients">
                <input type="hidden" name="mode" value="csv">
                <input type="hidden" name="token" value="<?php echo esc_attr($spv_token); ?>">
                <div class="spv-ui-card__head">
                    <div>
                        <h2 class="spv-ui-card__title"><?php esc_html_e('Check the rows', 'supportivo-ticketing-helpdesk'); ?></h2>
                        <p class="spv-ui-card__desc"><?php
                            echo esc_html(sprintf(
                                /* translators: 1: rows that can be imported, 2: all rows */
                                __('%1$s of %2$s rows can be imported. Untick any you do not want.', 'supportivo-ticketing-helpdesk'),
                                number_format_i18n($spv_ok),
                                number_format_i18n(count($spv_rows))
                            ));
                        ?></p>
                    </div>
                </div>
                <table class="spv-ui-table">
                    <thead><tr>
                        <th scope="col" style="width:32px"><span class="screen-reader-text"><?php esc_html_e('Import', 'supportivo-ticketing-helpdesk'); ?></span></th>
                        <th scope="col"><?php esc_html_e('Name', 'supportivo-ticketing-helpdesk'); ?></th>
                        <th scope="col"><?php esc_html_e('Email', 'supportivo-ticketing-helpdesk'); ?></th>
                        <th scope="col"><?php esc_html_e('Username', 'supportivo-ticketing-helpdesk'); ?></th>
                        <th scope="col"><?php esc_html_e('Company', 'supportivo-ticketing-helpdesk'); ?></th>
                        <th scope="col"><?php esc_html_e('Hours', 'supportivo-ticketing-helpdesk'); ?></th>
                        <th scope="col"><?php esc_html_e('Result', 'supportivo-ticketing-helpdesk'); ?></th>
                    </tr></thead>
                    <tbody>
                    <?php foreach ($spv_rows as $spv_i => $spv_r) :
                        $spv_can = in_array($spv_r['status'], ['new', 'existing'], true);
                        [$spv_label, $spv_tone] = Supportivo_Client_Import::result_label($spv_r); ?>
                        <tr>
                            <td><input type="checkbox" name="rows[]" value="<?php echo (int) $spv_i; ?>" <?php checked($spv_can); ?> <?php disabled(!$spv_can); ?> aria-label="<?php echo esc_attr($spv_r['email'] !== '' ? $spv_r['email'] : $spv_r['row']['email']); ?>"></td>
                            <td data-label="<?php esc_attr_e('Name', 'supportivo-ticketing-helpdesk'); ?>"><?php echo esc_html($spv_r['name'] !== '' ? $spv_r['name'] : '—'); ?></td>
                            <td data-label="<?php esc_attr_e('Email', 'supportivo-ticketing-helpdesk'); ?>"><?php echo esc_html($spv_r['row']['email']); ?></td>
                            <td data-label="<?php esc_attr_e('Username', 'supportivo-ticketing-helpdesk'); ?>"><?php echo esc_html($spv_r['username'] !== '' ? $spv_r['username'] : '—'); ?></td>
                            <td data-label="<?php esc_attr_e('Company', 'supportivo-ticketing-helpdesk'); ?>"><?php echo esc_html($spv_r['row']['company'] !== '' ? $spv_r['row']['company'] : '—'); ?></td>
                            <td data-label="<?php esc_attr_e('Hours', 'supportivo-ticketing-helpdesk'); ?>"><?php echo $spv_r['minutes'] ? esc_html(Supportivo_Support_Hours_Report::format_minutes((int) $spv_r['minutes'])) : '—'; ?></td>
                            <td data-label="<?php esc_attr_e('Result', 'supportivo-ticketing-helpdesk'); ?>"><span class="spv-ui-status spv-ui-status--<?php echo esc_attr($spv_tone); ?>"><?php echo esc_html($spv_label); ?></span></td>
                        </tr>
                    <?php endforeach; ?>
                    </tbody>
                </table>
                <div class="spv-ui-card__foot">
                    <label class="spv-ui-check"><input type="checkbox" name="notify" value="1"> <?php esc_html_e('Email each of them that they have access to the portal', 'supportivo-ticketing-helpdesk'); ?></label>
                    <a class="spv-btn spv-btn-secondary" style="margin-left:auto" href="<?php echo esc_url(add_query_arg('source', 'csv', $spv_here)); ?>"><?php esc_html_e('Back', 'supportivo-ticketing-helpdesk'); ?></a>
                    <button type="submit" class="spv-btn" <?php disabled($spv_ok === 0); ?>><?php esc_html_e('Import', 'supportivo-ticketing-helpdesk'); ?></button>
                </div>
                <?php // Stays last: without it the server cut the form short. ?>
                <input type="hidden" name="complete" value="1">
            </form>
        <?php endif; ?>
        </div>
    </div>
</div>
