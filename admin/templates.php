<?php

/**
 * Templates Management Page
 * @package Supportivo
 */
defined( 'ABSPATH' ) || exit;
?>
    <div class="wrap">
        <div class="spv-admin-header">
            <div class="spv-admin-header-left">
                <div class="spv-admin-logo">S</div>
                <div>
                    <h1 class="spv-admin-title"><?php 
esc_html_e( 'Templates', 'supportivo-ticketing-helpdesk' );
?></h1>
                </div>
            </div>
        </div>
        <div class="notice notice-info inline" style="margin-top:16px;">
            <p>
                <?php 
esc_html_e( 'Custom ticket templates are a Supportivo PRO feature.', 'supportivo-ticketing-helpdesk' );
?>
                <a href="<?php 
echo esc_url( supportivo_fs()->get_upgrade_url() );
?>" target="_blank"><?php 
esc_html_e( 'Upgrade to PRO', 'supportivo-ticketing-helpdesk' );
?></a>
            </p>
        </div>
    </div>
    