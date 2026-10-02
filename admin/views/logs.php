<?php
defined('ABSPATH') || exit;

if (!current_user_can('manage_options')) {
    // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- static string, no dynamic input
    wp_die(__('You do not have permission to access this page.', 'supportivo-ticketing-helpdesk'));
}

$level  = isset($_GET['level'])  ? sanitize_key(wp_unslash($_GET['level']))          : '';
$source = isset($_GET['source']) ? sanitize_text_field(wp_unslash($_GET['source']))   : '';
$page   = isset($_GET['paged'])  ? max(1, absint($_GET['paged']))         : 1;
$per_page = 50;
$offset   = ($page - 1) * $per_page;

$filter_args = ['limit' => $per_page, 'offset' => $offset];
if ($level)  $filter_args['level']  = $level;
if ($source) $filter_args['source'] = $source;

$logs        = Supportivo_Logs::get($filter_args);
$total       = Supportivo_Logs::count(array_diff_key($filter_args, ['limit' => 0, 'offset' => 0]));
$total_pages = max(1, (int) ceil($total / $per_page));

$base_url  = admin_url('admin.php?page=supportivo');
$clear_url = wp_nonce_url(admin_url('admin-post.php?action=supportivo_clear_logs'), 'supportivo_logs_action');

$level_colors = [
    'error'   => ['bg' => '#fef2f2', 'color' => '#dc2626', 'border' => '#fecaca'],
    'warning' => ['bg' => '#fffbeb', 'color' => '#d97706', 'border' => '#fde68a'],
    'info'    => ['bg' => '#eff6ff', 'color' => '#2563eb', 'border' => '#bfdbfe'],
    'debug'   => ['bg' => '#f8fafc', 'color' => '#64748b', 'border' => '#e2e8f0'],
];

$all_levels = ['error', 'warning', 'info', 'debug'];
?>

<!-- Export Modal -->
<div class="spv-modal-backdrop" id="spv-export-modal">
    <div class="spv-modal">
        <p class="spv-modal-title"><?php esc_html_e('Export Logs as CSV', 'supportivo-ticketing-helpdesk'); ?></p>
        <p class="spv-modal-sub"><?php esc_html_e('Select which log levels to include:', 'supportivo-ticketing-helpdesk'); ?></p>
        <div class="spv-modal-levels">
            <?php
            $level_meta = [
                'error'   => ['label' => __('Error', 'supportivo-ticketing-helpdesk'),   'bg' => '#fef2f2', 'color' => '#dc2626', 'border' => '#fecaca'],
                'warning' => ['label' => __('Warning', 'supportivo-ticketing-helpdesk'), 'bg' => '#fffbeb', 'color' => '#d97706', 'border' => '#fde68a'],
                'info'    => ['label' => __('Info', 'supportivo-ticketing-helpdesk'),    'bg' => '#eff6ff', 'color' => '#2563eb', 'border' => '#bfdbfe'],
                'debug'   => ['label' => __('Debug', 'supportivo-ticketing-helpdesk'),   'bg' => '#f8fafc', 'color' => '#64748b', 'border' => '#e2e8f0'],
            ];
            foreach ($level_meta as $slug => $meta):
                $cnt = Supportivo_Logs::count(['level' => $slug]);
            ?>
                <label class="spv-modal-level-row">
                    <input type="checkbox" name="export_levels[]" value="<?php echo esc_attr($slug); ?>"
                        <?php echo ($slug === 'error' || $slug === 'warning') ? 'checked' : ''; ?>>
                    <span class="lvl-badge"
                        style="background:<?php echo esc_attr($meta['bg']); ?>;color:<?php echo esc_attr($meta['color']); ?>;border-color:<?php echo esc_attr($meta['border']); ?>">
                        <?php echo esc_html(strtoupper($slug)); ?>
                    </span>
                    <span class="lvl-count"><?php echo number_format($cnt); ?> <?php esc_html_e('entries', 'supportivo-ticketing-helpdesk'); ?></span>
                </label>
            <?php endforeach; ?>
        </div>
        <div class="spv-modal-actions">
            <button type="button" class="spv-btn spv-btn-ghost" onclick="document.getElementById('spv-export-modal').classList.remove('open')">
                <?php esc_html_e('Cancel', 'supportivo-ticketing-helpdesk'); ?>
            </button>
            <button type="button" class="spv-btn spv-btn-primary" id="spv-export-confirm">
                <svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round">
                    <path d="M21 15v4a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2v-4" />
                    <polyline points="7 10 12 15 17 10" />
                    <line x1="12" y1="15" x2="12" y2="3" />
                </svg>
                <?php esc_html_e('Download CSV', 'supportivo-ticketing-helpdesk'); ?>
            </button>
        </div>
    </div>
</div>

<div id="spv-logs-wrap">

    <div class="spv-admin-header">
        <div class="spv-admin-header-left">
            <div class="spv-admin-logo">S</div>
            <div>
                <h1 class="spv-admin-title">
                    <?php esc_html_e('Logs', 'supportivo-ticketing-helpdesk'); ?>
                    <span class="spv-total-badge"><?php echo number_format($total); ?></span>
                </h1>
                <div class="spv-admin-subtitle"><?php esc_html_e('System activity & debug log', 'supportivo-ticketing-helpdesk'); ?></div>
            </div>
        </div>
    </div>

    <form method="get">
        <input type="hidden" name="page" value="supportivo">
        <div class="spv-filters">
            <div class="spv-filter-group">
                <label><?php esc_html_e('Level', 'supportivo-ticketing-helpdesk'); ?></label>
                <select name="level">
                    <option value=""><?php esc_html_e('All levels', 'supportivo-ticketing-helpdesk'); ?></option>
                    <?php foreach ($all_levels as $l): ?>
                        <option value="<?php echo esc_attr($l); ?>" <?php selected($level, $l); ?>>
                            <?php echo esc_html($level_meta[$l]['label'] ?? ucfirst($l)); ?>
                        </option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div class="spv-filter-group">
                <label><?php esc_html_e('Source', 'supportivo-ticketing-helpdesk'); ?></label>
                <input type="text" name="source" value="<?php echo esc_attr($source); ?>" placeholder="<?php esc_attr_e('e.g. woocommerce', 'supportivo-ticketing-helpdesk'); ?>">
            </div>
            <button type="submit" class="spv-btn spv-btn-primary"><?php esc_html_e('Filter', 'supportivo-ticketing-helpdesk'); ?></button>
            <?php if ($level || $source): ?>
                <a href="<?php echo esc_url($base_url); ?>" class="spv-btn spv-btn-ghost"><?php esc_html_e('Reset', 'supportivo-ticketing-helpdesk'); ?></a>
            <?php endif; ?>

            <div class="spv-actions">
                <button type="button" class="spv-btn spv-btn-ghost" onclick="document.getElementById('spv-export-modal').classList.add('open')">
                    <svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round">
                        <path d="M21 15v4a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2v-4" />
                        <polyline points="7 10 12 15 17 10" />
                        <line x1="12" y1="15" x2="12" y2="3" />
                    </svg>
                    <?php esc_html_e('Export CSV', 'supportivo-ticketing-helpdesk'); ?>
                </button>
                <a href="<?php echo esc_url($clear_url); ?>"
                    class="spv-btn spv-btn-danger"
                    onclick="return confirm('<?php echo esc_js(__('Clear all logs? This cannot be undone.', 'supportivo-ticketing-helpdesk')); ?>')">
                    <?php esc_html_e('Clear All', 'supportivo-ticketing-helpdesk'); ?>
                </a>
            </div>
        </div>
    </form>

    <div class="spv-table-wrap">
        <table class="spv-table">
            <thead>
                <tr>
                    <th width="150"><?php esc_html_e('Time', 'supportivo-ticketing-helpdesk'); ?></th>
                    <th width="90"><?php esc_html_e('Level', 'supportivo-ticketing-helpdesk'); ?></th>
                    <th width="110"><?php esc_html_e('Source', 'supportivo-ticketing-helpdesk'); ?></th>
                    <th><?php esc_html_e('Message', 'supportivo-ticketing-helpdesk'); ?></th>
                </tr>
            </thead>
            <tbody>
                <?php if (empty($logs)): ?>
                    <tr>
                        <td colspan="4">
                            <div class="spv-empty-state">
                                <svg width="40" height="40" viewBox="0 0 24 24" fill="none" stroke="#cbd5e1" stroke-width="1.5" stroke-linecap="round" stroke-linejoin="round">
                                    <path d="M14 2H6a2 2 0 0 0-2 2v16a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2V8z" />
                                    <polyline points="14 2 14 8 20 8" />
                                    <line x1="16" y1="13" x2="8" y2="13" />
                                    <line x1="16" y1="17" x2="8" y2="17" />
                                    <polyline points="10 9 9 9 8 9" />
                                </svg>
                                <div class="spv-empty-text"><?php esc_html_e('No log entries found.', 'supportivo-ticketing-helpdesk'); ?></div>
                            </div>
                        </td>
                    </tr>
                <?php else: ?>
                    <?php foreach ($logs as $log):
                        $lvl = strtolower($log->level ?? 'info');
                        $clr = $level_colors[$lvl] ?? $level_colors['info'];
                    ?>
                        <tr>
                            <td class="spv-time"><?php echo esc_html($log->created_at); ?></td>
                            <td>
                                <span class="spv-level-badge"
                                    style="background:<?php echo esc_attr($clr['bg']); ?>;color:<?php echo esc_attr($clr['color']); ?>;border-color:<?php echo esc_attr($clr['border']); ?>">
                                    <?php echo esc_html(strtoupper($lvl)); ?>
                                </span>
                            </td>
                            <td><span class="spv-source-tag"><?php echo esc_html($log->source ?? '—'); ?></span></td>
                            <td>
                                <div class="spv-log-msg"><?php echo esc_html($log->message); ?></div>
                                <?php if (!empty($log->context)): ?>
                                    <div class="spv-log-ctx"><?php echo esc_html($log->context); ?></div>
                                <?php endif; ?>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                <?php endif; ?>
            </tbody>
        </table>

        <?php if ($total_pages > 1): ?>
            <?php
            $qs   = array_filter(['level' => $level, 'source' => $source]);
            $prev = $page > 1            ? add_query_arg(array_merge($qs, ['paged' => $page - 1, 'page' => 'supportivo']), admin_url('admin.php')) : '';
            $next = $page < $total_pages ? add_query_arg(array_merge($qs, ['paged' => $page + 1, 'page' => 'supportivo']), admin_url('admin.php')) : '';
            ?>
            <div class="spv-pagination">
                <span><?php printf(esc_html__('Page %d of %d — %s entries', 'supportivo-ticketing-helpdesk'), (int) $page, (int) $total_pages, esc_html(number_format($total))); ?></span>
                <div class="spv-pagination-links">
                    <?php if ($prev): ?><a href="<?php echo esc_url($prev); ?>" class="spv-btn spv-btn-ghost" style="padding:5px 12px;font-size:12px;">← <?php esc_html_e('Prev', 'supportivo-ticketing-helpdesk'); ?></a><?php endif; ?>
                    <?php if ($next): ?><a href="<?php echo esc_url($next); ?>" class="spv-btn spv-btn-ghost" style="padding:5px 12px;font-size:12px;"><?php esc_html_e('Next', 'supportivo-ticketing-helpdesk'); ?> →</a><?php endif; ?>
                </div>
            </div>
        <?php endif; ?>
    </div>
</div>

