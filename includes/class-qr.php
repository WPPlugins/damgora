<?php
/**
 * QR code matrix and image output.
 *
 * @package Damgora
 */

namespace Damgora;

defined( 'ABSPATH' ) || exit;

class Qr {

	const QUIET = 4; // Blank modules the standard requires around the code.

	/** @return bool[][] Rows of modules, true = dark. */
	public static function matrix( $text ) {
		require_once DAMGORA_DIR . 'vendor-prefixed/qrcode/qrcode.php';
		$qr   = Vendor\QR\QRCode::getMinimumQRCode( $text, Vendor\QR\QR_ERROR_CORRECT_LEVEL_M );
		$size = $qr->getModuleCount();
		$rows = array();
		for ( $r = 0; $r < $size; $r++ ) {
			for ( $c = 0; $c < $size; $c++ ) {
				$rows[ $r ][ $c ] = (bool) $qr->isDark( $r, $c );
			}
		}
		return $rows;
	}

	/** Joins neighbouring dark modules so no hairline gaps appear in print. Calls $draw( column, row, width ). */
	public static function runs( $matrix, $draw ) {
		$size = count( $matrix );
		foreach ( $matrix as $r => $row ) {
			for ( $c = 0; $c < $size; $c++ ) {
				$start = $c;
				while ( $c < $size && $row[ $c ] ) {
					++$c;
				}
				if ( $c > $start ) {
					$draw( $start, $r, $c - $start );
				}
			}
		}
	}

	public static function svg( $text ) {
		$matrix = self::matrix( $text );
		$total  = count( $matrix ) + 2 * self::QUIET;
		$path   = '';
		self::runs(
			$matrix,
			static function ( $c, $r, $w ) use ( &$path ) {
				$path .= sprintf( 'M%d %dh%dv1h-%dz', $c + Qr::QUIET, $r + Qr::QUIET, $w, $w );
			}
		);
		return sprintf( '<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 %1$d %1$d" shape-rendering="crispEdges"><path fill="#fff" d="M0 0h%1$dv%1$dH0z"/><path d="%2$s"/></svg>', $total, $path );
	}

	/** @return string PNG data, or an empty string without the GD extension. */
	public static function png( $text, $scale = 24 ) {
		if ( ! function_exists( 'imagecreate' ) ) {
			return '';
		}
		$matrix = self::matrix( $text );
		$side   = ( count( $matrix ) + 2 * self::QUIET ) * $scale;
		$image  = imagecreate( $side, $side );
		imagecolorallocate( $image, 255, 255, 255 );
		$black = imagecolorallocate( $image, 0, 0, 0 );
		self::runs(
			$matrix,
			static function ( $c, $r, $w ) use ( $image, $scale, $black ) {
				$x = ( $c + Qr::QUIET ) * $scale;
				$y = ( $r + Qr::QUIET ) * $scale;
				imagefilledrectangle( $image, $x, $y, $x + $w * $scale - 1, $y + $scale - 1, $black );
			}
		);
		ob_start();
		imagepng( $image );
		return ob_get_clean();
	}
}
