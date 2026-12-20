<?php
// Removes the saved dates and settings when the plugin is deleted from the Plugins screen.
defined( 'WP_UNINSTALL_PLUGIN' ) || exit;

wp_clear_scheduled_hook( 'jdate_midnight' );
delete_option( 'jdate_items' );
delete_option( 'jdate_settings' );
