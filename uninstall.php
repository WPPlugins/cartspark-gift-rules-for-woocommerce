<?php
/**
 * Removes plugin settings when the plugin is deleted.
 *
 * @package CartSparkGiftRules
 */

defined( 'WP_UNINSTALL_PLUGIN' ) || exit;

delete_option( 'csgift_settings' );

// Remove settings saved by the previously submitted plugin version.
delete_option( 'afg_settings' );
