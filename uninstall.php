<?php
/**
 * Data is kept unless the owner asked for removal: printed copies stay in the world
 * after the plugin is gone, and reinstalling must bring their QR codes back to life.
 *
 * @package Damgora
 */

defined( 'WP_UNINSTALL_PLUGIN' ) || exit;

$damgora_settings = get_option( 'damgora_settings', array() );
if ( ! empty( $damgora_settings['delete_data'] ) ) {
	require_once __DIR__ . '/includes/class-store.php';
	Damgora\Store::remove_everything();
}
