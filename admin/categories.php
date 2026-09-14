<?php

/**
 * Categories Management Page
 * @package Supportivo
 */
defined( 'ABSPATH' ) || exit;
?>
    <div class="wrap">
        <div class="notice notice-info inline" style="margin-top:16px;">
            <p>
                <?php 
esc_html_e( 'Custom categories are a Supportivo PRO feature.', 'supportivo-ticketing-helpdesk' );
?>
                <a href="<?php 
echo esc_url( supportivo_fs()->get_upgrade_url() );
?>" target="_blank"><?php 
esc_html_e( 'Upgrade to PRO', 'supportivo-ticketing-helpdesk' );
?></a>
            </p>
        </div>
    </div>
    