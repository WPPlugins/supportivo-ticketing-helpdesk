<?php
/**
 * Single Ticket View
 * CLEAN VERSION – uses View Context
 *
 * @package Supportivo
 */

defined('ABSPATH') || exit;

/**
 * IMPORTANT:
 * - NO data logic here
 * - NO queries here
 * - View Context is the ONLY source of data
 */

$context = Supportivo_Ticket_View::single($ticket);

// Render main layout
// phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- output already escaped in leaf template
echo Supportivo_Template_Loader::render(
    'tickets/layout.php',
    // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- output already escaped in leaf template
    $context
);
?>

<div id="supportivo-confirm-modal" class="supportivo-confirm-modal hidden" aria-hidden="true">

    <div class="supportivo-confirm-modal-backdrop"></div>

    <div class="supportivo-confirm-modal-box" role="dialog" aria-modal="true">

        <h3 id="supportivo-confirm-title">
            <?php esc_html_e('Confirm action', 'supportivo-ticketing-helpdesk'); ?>
        </h3>

        <p id="supportivo-confirm-message">
            <?php esc_html_e('Are you sure you want to continue?', 'supportivo-ticketing-helpdesk'); ?>
        </p>

        <!-- SUPPORT HOURS INPUT (κρυφό by default) -->
        <div id="supportivo-confirm-minutes" class="supportivo-confirm-minutes hidden">
            <label for="supportivo-confirm-minutes-input">
                <?php esc_html_e('Minutes spent on this ticket', 'supportivo-ticketing-helpdesk'); ?>
            </label>

            <input
                type="number"
                id="supportivo-confirm-minutes-input"
                min="1"
                step="1"
                placeholder="30"
                autocomplete="off"
            />

            <p class="supportivo-confirm-hint">
                <?php esc_html_e('Enter the time spent before closing the ticket.', 'supportivo-ticketing-helpdesk'); ?>
            </p>
        </div>

        <div class="supportivo-confirm-modal-actions">
            <button
                type="button"
                class="btn-secondary"
                data-confirm-cancel
            >
                <?php esc_html_e('Cancel', 'supportivo-ticketing-helpdesk'); ?>
            </button>

            <button
                type="button"
                class="btn-danger"
                data-confirm-ok
            >
                <?php esc_html_e('Confirm', 'supportivo-ticketing-helpdesk'); ?>
            </button>
        </div>

    </div>
</div>