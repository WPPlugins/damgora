<?php
/**
 * Places the QR code on a PDF.
 *
 * @package Damgora
 */

namespace Damgora;

defined( 'ABSPATH' ) || exit;

// phpcs:disable WordPress.Security.EscapeOutput.ExceptionNotEscaped -- Messages are internal codes, never printed.
class Stamper {

	const MM = 2.834645669; // Points per millimetre.

	public static function default_placement() {
		return array(
			'mode'    => 'band', // The only choice that can never hide content.
			'corner'  => 'bl',
			'size'    => 18,
			'margin'  => 5,
			'pages'   => 'first',
			'caption' => 1,
		);
	}

	public static function clean_placement( $input ) {
		$input = array_merge( self::default_placement(), array_intersect_key( (array) $input, self::default_placement() ) );
		return array(
			'mode'    => 'corner' === $input['mode'] ? 'corner' : 'band',
			'corner'  => in_array( $input['corner'], array( 'tl', 'tr', 'bl', 'br' ), true ) ? $input['corner'] : 'bl',
			'size'    => max( 12, min( 40, (int) $input['size'] ) ),
			'margin'  => max( 0, min( 40, (int) $input['margin'] ) ),
			'pages'   => in_array( $input['pages'], array( 'first', 'last', 'all' ), true ) ? $input['pages'] : 'first',
			'caption' => empty( $input['caption'] ) ? 0 : 1,
		);
	}

	/**
	 * @param string $source    Absolute path of the original.
	 * @param string $target    Absolute path to write.
	 * @param string $url       Address to encode.
	 * @param array  $placement See default_placement().
	 * @param array  $text      Keys: title, caption, line.
	 * @throws \RuntimeException With a code from problem_message().
	 */
	public static function stamp( $source, $target, $url, $placement, $text ) {
		$raw = file_get_contents( $source ); // phpcs:ignore WordPress.WP.AlternativeFunctions -- Local file.
		if ( false === $raw ) {
			throw new \RuntimeException( 'unreadable' );
		}
		self::refuse_unsafe( $raw );
		wp_raise_memory_limit( 'admin' );

		$classic = false;
		if ( false !== strpos( $raw, '/XRefStm' ) || false !== strpos( $raw, '/ObjStm' ) ) {
			$raw     = self::normalize( $raw );
			$classic = true;
			self::refuse_unsafe( $raw ); // Form fields may have been hidden inside compressed objects.
		}
		try {
			$pdf = self::build( $raw, $url, $placement, $text );
		} catch ( \Throwable $e ) {
			if ( $classic ) {
				throw new \RuntimeException( 'unreadable' );
			}
			try {
				$raw = self::normalize( $raw );
				self::refuse_unsafe( $raw );
				$pdf = self::build( $raw, $url, $placement, $text );
			} catch ( \Throwable $second ) {
				throw new \RuntimeException( in_array( $second->getMessage(), array( 'encrypted', 'form' ), true ) ? $second->getMessage() : 'unreadable' );
			}
		}
		if ( false === file_put_contents( $target, $pdf ) ) { // phpcs:ignore WordPress.WP.AlternativeFunctions -- Local file.
			throw new \RuntimeException( 'not_writable' );
		}
	}

	private static function normalize( $raw ) {
		try {
			return Pdf_Normalizer::normalize( $raw );
		} catch ( \Throwable $e ) {
			throw new \RuntimeException( 'encrypted' === $e->getMessage() ? 'encrypted' : 'unreadable' );
		}
	}

	/** Files that would silently lose something important when rebuilt. */
	private static function refuse_unsafe( $raw ) {
		if ( preg_match( '~/ByteRange\s*\[~', $raw ) ) {
			throw new \RuntimeException( 'signed' );
		}
		if ( preg_match( '~/Encrypt\s+\d+\s+\d+\s+R~', $raw ) ) {
			throw new \RuntimeException( 'encrypted' );
		}
		if ( preg_match( '~/FT\s*/(Tx|Btn|Ch|Sig)\b~', $raw ) ) {
			throw new \RuntimeException( 'form' );
		}
	}

	private static function build( $raw, $url, $placement, $text ) {
		$pdf = new Vendor\Fpdi\Fpdi( 'P', 'pt' );
		$pdf->SetAutoPageBreak( false );
		$pdf->SetMargins( 0, 0, 0 );
		$pdf->SetTitle( $text['title'], true );
		$pdf->AddFont( 'dgrcaption', '', 'DejaVuSansCondensed-Bold.json' );

		$matrix = Qr::matrix( $url );
		$count  = $pdf->setSourceFile( Vendor\Fpdi\PdfParser\StreamReader::createByString( $raw ) );
		for ( $page = 1; $page <= $count; $page++ ) {
			$template = $pdf->importPage( $page, 'CropBox', true, true );
			$size     = $pdf->getTemplateSize( $template );
			$w        = $size['width'];
			$h        = $size['height'];
			$pdf->AddPage( $size['orientation'], array( $w, $h ) );

			$stamped = 'all' === $placement['pages'] || ( 'first' === $placement['pages'] && 1 === $page ) || ( 'last' === $placement['pages'] && $count === $page );
			$side    = min( $placement['size'] * self::MM, $w * 0.5, $h * 0.5 );
			$margin  = min( $placement['margin'] * self::MM, $w * 0.2, $h * 0.2 );

			if ( $stamped && 'band' === $placement['mode'] ) {
				// Shrink the page a little and keep the freed strip for the code, so nothing is covered.
				$band  = $side + $margin;
				$scale = ( $h - $band ) / $h;
				$pdf->useTemplate( $template, ( $w - $w * $scale ) / 2, 0, $w * $scale, $h * $scale );
				self::draw( $pdf, $matrix, max( $margin, ( $w - $w * $scale ) / 2 ), $h - $side - $margin / 2, $side, $placement, $text, $w, 'l' );
			} else {
				$pdf->useTemplate( $template, 0, 0, $w, $h );
				if ( $stamped ) {
					$right = 'r' === $placement['corner'][1];
					$x     = $right ? $w - $margin - $side : $margin;
					$y     = 't' === $placement['corner'][0] ? $margin : $h - $margin - $side;
					self::draw( $pdf, $matrix, $x, $y, $side, $placement, $text, $w, $right ? 'r' : 'l' );
				}
			}
		}
		return $pdf->Output( 'S' );
	}

	private static function draw( $pdf, $matrix, $x, $y, $side, $placement, $text, $page_width, $align ) {
		$lines = array();
		if ( $placement['caption'] ) {
			$lines = array_filter( array( self::encode( $text['caption'] ), self::encode( $text['line'] ), self::encode( $text['code'] ) ), 'strlen' );
		}
		$font  = max( 5.5, $side / 7.5 );
		$width = 0;
		if ( $lines ) {
			$pdf->SetFont( 'dgrcaption', '', $font );
			$width = max( array_map( array( $pdf, 'GetStringWidth' ), $lines ) );
			$room  = $page_width - $side - 2 * $font - 2 * min( $x, $page_width - $x - $side );
			if ( $width > $room && $width > 0 ) {
				$font *= $room / $width;
				$width = $room;
				$pdf->SetFontSize( $font );
			}
		}

		$pdf->SetFillColor( 255, 255, 255 );
		$box = $lines ? $width + $font : 0;
		$pdf->Rect( 'r' === $align ? $x - $box : $x, $y, $side + $box, $side, 'F' );

		$pdf->SetFillColor( 0, 0, 0 );
		$module = $side / ( count( $matrix ) + 2 * Qr::QUIET );
		Qr::runs(
			$matrix,
			static function ( $c, $r, $w ) use ( $pdf, $x, $y, $module ) {
				$pdf->Rect( $x + ( $c + Qr::QUIET ) * $module, $y + ( $r + Qr::QUIET ) * $module, $w * $module, $module, 'F' );
			}
		);

		$pdf->SetTextColor( 0, 0, 0 );
		$step = $font * 1.35;
		$base = $y + ( $side - $step * count( $lines ) ) / 2 + $font;
		foreach ( array_values( $lines ) as $i => $line ) {
			$left = 'r' === $align ? $x - $pdf->GetStringWidth( $line ) : $x + $side;
			$pdf->Text( $left, $base + $i * $step, $line );
		}
	}

	/** The bundled caption font covers Western European languages and Turkish (Windows-1254). */
	private static function encode( $text ) {
		$out = function_exists( 'iconv' ) ? @iconv( 'UTF-8', 'CP1254//TRANSLIT', $text ) : false; // phpcs:ignore WordPress.PHP.NoSilencedErrors
		return false === $out ? remove_accents( $text ) : $out;
	}

	public static function problem_message( $code ) {
		$messages = array(
			'signed'       => __( 'This PDF carries an electronic signature. Stamping it would invalidate the signature.', 'damgora' ),
			'encrypted'    => __( 'This PDF is password-protected or restricted, so it cannot be changed.', 'damgora' ),
			'form'         => __( 'This PDF has fillable fields. Stamping it would remove them.', 'damgora' ),
			'not_writable' => __( 'The stamped file could not be saved. Check that the uploads folder is writable.', 'damgora' ),
			'no_file'      => __( 'No PDF has been uploaded for this version yet.', 'damgora' ),
			'unreadable'   => __( 'The structure of this PDF could not be read.', 'damgora' ),
		);
		return isset( $messages[ $code ] ) ? $messages[ $code ] : $messages['unreadable'];
	}
}
