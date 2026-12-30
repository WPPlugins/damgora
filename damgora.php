<?php
/**
 * Plugin Name:       Damgora – PDF Version Check with QR Code
 * Description:       Puts a version-specific QR code on your PDFs. Anyone holding a copy can scan it and see whether it is still the current version.
 * Version:           1.0.1
 * Requires at least: 6.2
 * Requires PHP:      7.4
 * Author:            Levent Sadık Yavuz
 * License:           GPL-2.0-or-later
 * License URI:       https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain:       damgora
 *
 * @package Damgora
 */

defined( 'ABSPATH' ) || exit;

define( 'DAMGORA_VERSION', '1.0.1' );
define( 'DAMGORA_FILE', __FILE__ );
define( 'DAMGORA_DIR', plugin_dir_path( __FILE__ ) );

spl_autoload_register(
	static function ( $class_name ) {
		$fpdi = 'Damgora\\Vendor\\Fpdi\\';
		if ( 0 === strpos( $class_name, $fpdi ) ) {
			$file = DAMGORA_DIR . 'vendor-prefixed/fpdi/' . str_replace( '\\', '/', substr( $class_name, strlen( $fpdi ) ) ) . '.php';
		} elseif ( 'Damgora\\Vendor\\FPDF' === $class_name ) {
			$file = DAMGORA_DIR . 'vendor-prefixed/fpdf/fpdf.php';
		} elseif ( 0 === strpos( $class_name, 'Damgora\\' ) && false === strpos( $class_name, '\\Vendor\\' ) ) {
			$file = DAMGORA_DIR . 'includes/class-' . strtolower( str_replace( '_', '-', substr( $class_name, strlen( 'Damgora\\' ) ) ) ) . '.php';
		} else {
			return;
		}
		if ( is_file( $file ) ) {
			require_once $file;
		}
	}
);

register_activation_hook( __FILE__, array( 'Damgora\\Store', 'install' ) );

add_action(
	'init',
	static function () {
		Damgora\Store::maybe_upgrade();
	}
);

Damgora\Front::register();
if ( is_admin() ) {
	Damgora\Admin::register();
}
