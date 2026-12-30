<?php
/**
 * Rewrites PDFs that use cross-reference streams / object streams (PDF 1.5+)
 * into the classic layout that the bundled FPDI parser can read.
 *
 * Page content is copied byte for byte; only the file's internal index changes.
 *
 * @package Damgora
 */

namespace Damgora;

defined( 'ABSPATH' ) || exit;

// phpcs:disable WordPress.Security.EscapeOutput.ExceptionNotEscaped -- Messages are internal codes, never printed.
class Pdf_Normalizer {

	const MAX_INFLATED = 104857600; // 100 MB per stream: guards against decompression bombs.
	const MAX_OBJECTS  = 500000;

	/** @var string */
	private $pdf;

	/** @var array<int,array> Object number => [ type, offset|stream object, generation|index ]. */
	private $xref = array();

	/** @var int[] Every known object / index offset, used to find where an object ends. */
	private $offsets = array();

	/** @var string Newest trailer dictionary. */
	private $trailer = '';

	/** @var array<int,array<int,string>> Decoded object streams. */
	private $object_streams = array();

	/**
	 * @param string $pdf Raw PDF.
	 * @return string Raw PDF with a classic cross-reference table.
	 * @throws \RuntimeException When the file cannot be converted safely.
	 */
	public static function normalize( $pdf ) {
		$instance = new self();
		return $instance->run( $pdf );
	}

	private function run( $pdf ) {
		$start = strpos( substr( $pdf, 0, 1024 ), '%PDF-' );
		if ( false === $start ) {
			throw new \RuntimeException( 'no_header' );
		}
		$this->pdf = $start ? substr( $pdf, $start ) : $pdf;

		$tail = strrpos( $this->pdf, 'startxref' );
		if ( false === $tail || ! preg_match( '/startxref\s+(\d+)/', substr( $this->pdf, $tail, 64 ), $m ) ) {
			throw new \RuntimeException( 'no_startxref' );
		}
		$this->read_sections( (int) $m[1] );

		if ( preg_match( '~/Encrypt\b~', $this->trailer ) ) {
			throw new \RuntimeException( 'encrypted' );
		}
		if ( ! preg_match( '~/Root\s+(\d+\s+\d+\s+R)~', $this->trailer, $root ) ) {
			throw new \RuntimeException( 'no_root' );
		}
		return $this->write( $root[1] );
	}

	/** Follows the chain of cross-reference sections, newest first. */
	private function read_sections( $offset ) {
		$queue = array( $offset );
		$seen  = array();
		while ( $queue ) {
			$offset = array_shift( $queue );
			if ( isset( $seen[ $offset ] ) ) {
				continue;
			}
			$seen[ $offset ]  = true;
			$this->offsets[] = $offset;
			if ( $offset < 0 || $offset >= strlen( $this->pdf ) ) {
				throw new \RuntimeException( 'bad_xref' );
			}
			$ws    = strspn( $this->pdf, " \t\r\n\f\0", $offset );
			$dict  = 'xref' === substr( $this->pdf, $offset + $ws, 4 )
				? $this->read_table( $offset + $ws + 4 )
				: $this->read_stream( $offset );
			$first = '' === $this->trailer;
			if ( $first ) {
				$this->trailer = $dict;
			}
			// In hybrid files the stream belonging to a table outranks older sections.
			if ( preg_match( '~/XRefStm\s+(\d+)~', $dict, $m ) ) {
				$queue[] = (int) $m[1];
			}
			if ( preg_match( '~/Prev\s+(\d+)~', $dict, $m ) ) {
				$queue[] = (int) $m[1];
			}
		}
	}

	private function read_table( $pos ) {
		while ( preg_match( '/\G\s*(\d+)\s+(\d+)[ \t]*[\r\n]+/', $this->pdf, $m, 0, $pos ) ) {
			$pos  += strlen( $m[0] );
			$num   = (int) $m[1];
			$count = (int) $m[2];
			for ( $i = 0; $i < $count; $i++, $num++ ) {
				if ( ! preg_match( '/\G\s*(\d{10})\s(\d{5})\s([nf])/', $this->pdf, $e, 0, $pos ) ) {
					throw new \RuntimeException( 'bad_xref' );
				}
				$pos += strlen( $e[0] );
				$this->add( $num, 'n' === $e[3] ? 1 : 0, (int) $e[1], (int) $e[2] );
			}
		}
		if ( ! preg_match( '/\G\s*trailer\s*/', $this->pdf, $m, 0, $pos ) ) {
			throw new \RuntimeException( 'bad_trailer' );
		}
		return $this->dictionary_at( $this->pdf, $pos + strlen( $m[0] ) );
	}

	private function read_stream( $offset ) {
		list( $dict, $data ) = $this->stream_at( $offset );
		if ( ! preg_match( '~/W\s*\[\s*(\d+)\s+(\d+)\s+(\d+)\s*\]~', $dict, $w ) ) {
			throw new \RuntimeException( 'bad_xref' );
		}
		$w = array( (int) $w[1], (int) $w[2], (int) $w[3] );
		if ( preg_match( '~/Index\s*\[([\d\s]+)\]~', $dict, $m ) ) {
			$index = array_map( 'intval', preg_split( '/\s+/', trim( $m[1] ) ) );
		} else {
			preg_match( '~/Size\s+(\d+)~', $dict, $m );
			$index = array( 0, isset( $m[1] ) ? (int) $m[1] : 0 );
		}
		$row = array_sum( $w );
		$pos = 0;
		$len = strlen( $data );
		for ( $s = 0; $s + 1 < count( $index ); $s += 2 ) {
			for ( $i = 0; $i < $index[ $s + 1 ]; $i++ ) {
				if ( $row < 1 || $pos + $row > $len ) {
					break 2;
				}
				$type = $w[0] ? $this->integer( $data, $pos, $w[0] ) : 1;
				$a    = $this->integer( $data, $pos + $w[0], $w[1] );
				$b    = $this->integer( $data, $pos + $w[0] + $w[1], $w[2] );
				$pos += $row;
				$this->add( $index[ $s ] + $i, $type, $a, $b );
			}
		}
		return $dict;
	}

	private function add( $num, $type, $a, $b ) {
		if ( 1 === $type ) {
			$this->offsets[] = $a;
		}
		if ( ! isset( $this->xref[ $num ] ) ) {
			if ( count( $this->xref ) >= self::MAX_OBJECTS ) {
				throw new \RuntimeException( 'too_many_objects' );
			}
			$this->xref[ $num ] = array( $type, $a, $b );
		}
	}

	private function integer( $data, $pos, $width ) {
		$value = 0;
		for ( $i = 0; $i < $width; $i++ ) {
			$value = ( $value << 8 ) | ord( $data[ $pos + $i ] );
		}
		return $value;
	}

	/** Returns the "<< ... >>" text starting at $pos, honouring nested dictionaries and strings. */
	private function dictionary_at( $text, $pos ) {
		if ( '<<' !== substr( $text, $pos, 2 ) ) {
			throw new \RuntimeException( 'bad_dictionary' );
		}
		$start = $pos;
		$depth = 0;
		$len   = strlen( $text );
		while ( $pos < $len ) {
			$pos += strcspn( $text, '<>(%', $pos );
			$two  = substr( $text, $pos, 2 );
			if ( '<<' === $two ) {
				++$depth;
				$pos += 2;
			} elseif ( '>>' === $two ) {
				--$depth;
				$pos += 2;
				if ( 0 === $depth ) {
					return substr( $text, $start, $pos - $start );
				}
			} elseif ( '(' === substr( $two, 0, 1 ) ) {
				$pos = $this->skip_string( $text, $pos );
			} elseif ( '%' === substr( $two, 0, 1 ) ) {
				$pos += strcspn( $text, "\r\n", $pos );
			} else {
				++$pos;
			}
		}
		throw new \RuntimeException( 'bad_dictionary' );
	}

	private function skip_string( $text, $pos ) {
		$depth = 0;
		$len   = strlen( $text );
		while ( $pos < $len ) {
			$pos += strcspn( $text, '()\\', $pos );
			if ( $pos >= $len ) {
				break;
			}
			$char = $text[ $pos ];
			$pos += '\\' === $char ? 2 : 1;
			if ( '(' === $char ) {
				++$depth;
			} elseif ( ')' === $char && 0 === --$depth ) {
				return $pos;
			}
		}
		throw new \RuntimeException( 'bad_string' );
	}

	/** Reads and decodes the stream object at $offset. */
	private function stream_at( $offset ) {
		if ( ! preg_match( '/\G\s*\d+\s+\d+\s+obj\s*/', $this->pdf, $m, 0, $offset ) ) {
			throw new \RuntimeException( 'bad_object' );
		}
		$pos  = $offset + strlen( $m[0] );
		$dict = $this->dictionary_at( $this->pdf, $pos );
		$pos += strlen( $dict );
		if ( ! preg_match( '/\G\s*stream(\r\n|\n|\r)/', $this->pdf, $m, 0, $pos ) ) {
			throw new \RuntimeException( 'bad_stream' );
		}
		$pos   += strlen( $m[0] );
		$length = $this->stream_length( $dict, $pos );
		return array( $dict, $this->decode( $dict, substr( $this->pdf, $pos, $length ) ) );
	}

	private function stream_length( $dict, $pos ) {
		if ( preg_match( '~/Length\s+(\d+)(\s+\d+\s+R)?~', $dict, $m ) ) {
			$length = (int) $m[1];
			if ( ! empty( $m[2] ) ) {
				$entry  = isset( $this->xref[ $length ] ) ? $this->xref[ $length ] : null;
				$length = $entry && 1 === $entry[0] && preg_match( '/\G\s*\d+\s+\d+\s+obj\s+(\d+)/', $this->pdf, $n, 0, $entry[1] ) ? (int) $n[1] : -1;
			}
			if ( $length >= 0 && preg_match( '/\G\s*endstream/', $this->pdf, $n, 0, min( $pos + $length, strlen( $this->pdf ) ) ) ) {
				return $length;
			}
		}
		$end = strpos( $this->pdf, 'endstream', $pos );
		if ( false === $end ) {
			throw new \RuntimeException( 'bad_stream' );
		}
		return $end - $pos;
	}

	private function decode( $dict, $data ) {
		if ( ! preg_match( '~/Filter\s*(\[[^\]]*\]|/\w+)~', $dict, $m ) ) {
			return $data;
		}
		if ( '/FlateDecode' !== trim( $m[1], "[] \t\r\n" ) ) {
			throw new \RuntimeException( 'unsupported_filter' );
		}
		// phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged -- Damaged streams are handled below.
		$out = @gzuncompress( $data, self::MAX_INFLATED );
		if ( false === $out ) {
			// phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged
			$out = @gzinflate( substr( $data, 2 ), self::MAX_INFLATED );
		}
		if ( false === $out ) {
			throw new \RuntimeException( 'bad_compression' );
		}
		$predictor = preg_match( '~/Predictor\s+(\d+)~', $dict, $m ) ? (int) $m[1] : 1;
		if ( $predictor < 2 ) {
			return $out;
		}
		if ( $predictor < 10 ) {
			throw new \RuntimeException( 'unsupported_predictor' );
		}
		$columns = preg_match( '~/Columns\s+(\d+)~', $dict, $m ) ? (int) $m[1] : 1;
		return $this->undo_png_predictor( $out, $columns );
	}

	/** One byte per pixel is all that index streams use. */
	private function undo_png_predictor( $data, $columns ) {
		$prev = array_fill( 0, $columns, 0 );
		$out  = '';
		$len  = strlen( $data );
		for ( $pos = 0; $pos + $columns < $len; $pos += $columns + 1 ) {
			$filter = ord( $data[ $pos ] );
			$row    = array();
			for ( $i = 0; $i < $columns; $i++ ) {
				$left = $i ? $row[ $i - 1 ] : 0;
				$up   = $prev[ $i ];
				$diag = $i ? $prev[ $i - 1 ] : 0;
				switch ( $filter ) {
					case 0:
						$add = 0;
						break;
					case 1:
						$add = $left;
						break;
					case 2:
						$add = $up;
						break;
					case 3:
						$add = ( $left + $up ) >> 1;
						break;
					case 4:
						$p   = $left + $up - $diag;
						$pa  = abs( $p - $left );
						$pb  = abs( $p - $up );
						$pc  = abs( $p - $diag );
						$add = ( $pa <= $pb && $pa <= $pc ) ? $left : ( $pb <= $pc ? $up : $diag );
						break;
					default:
						throw new \RuntimeException( 'unsupported_predictor' );
				}
				$row[ $i ] = ( ord( $data[ $pos + 1 + $i ] ) + $add ) & 255;
				$out      .= chr( $row[ $i ] );
			}
			$prev = $row;
		}
		return $out;
	}

	/** Returns the body of an object kept inside an object stream. */
	private function packed_object( $stream, $num ) {
		if ( ! isset( $this->object_streams[ $stream ] ) ) {
			if ( ! isset( $this->xref[ $stream ] ) || 1 !== $this->xref[ $stream ][0] ) {
				throw new \RuntimeException( 'bad_object_stream' );
			}
			list( $dict, $data ) = $this->stream_at( $this->xref[ $stream ][1] );
			if ( ! preg_match( '~/N\s+(\d+)~', $dict, $n ) || ! preg_match( '~/First\s+(\d+)~', $dict, $f ) ) {
				throw new \RuntimeException( 'bad_object_stream' );
			}
			$first   = (int) $f[1];
			$header  = array_map( 'intval', preg_split( '/\s+/', trim( substr( $data, 0, $first ) ) ) );
			$count   = min( (int) $n[1], intdiv( count( $header ), 2 ) );
			$objects = array();
			for ( $i = 0; $i < $count; $i++ ) {
				$from                          = $first + $header[ 2 * $i + 1 ];
				$to                            = $i + 1 < $count ? $first + $header[ 2 * $i + 3 ] : strlen( $data );
				$objects[ $header[ 2 * $i ] ] = trim( substr( $data, $from, $to - $from ) );
			}
			$this->object_streams[ $stream ] = $objects;
		}
		if ( ! isset( $this->object_streams[ $stream ][ $num ] ) ) {
			throw new \RuntimeException( 'missing_object' );
		}
		return $this->object_streams[ $stream ][ $num ];
	}

	/** Copies one ordinary object verbatim. */
	private function plain_object( $num, $offset, $ends ) {
		if ( ! preg_match( '/\G\s*(\d+)\s+\d+\s+obj/', $this->pdf, $m, 0, $offset ) || (int) $m[1] !== $num ) {
			throw new \RuntimeException( 'bad_object' );
		}
		$end = isset( $ends[ $offset ] ) ? $ends[ $offset ] : strlen( $this->pdf );
		$raw = substr( $this->pdf, $offset, $end - $offset );
		$cut = strrpos( $raw, 'endobj' );
		if ( false === $cut ) {
			throw new \RuntimeException( 'bad_object' );
		}
		return trim( substr( $raw, 0, $cut + 6 ), "\r\n\t " );
	}

	private function write( $root ) {
		$offsets = array_values( array_unique( $this->offsets ) );
		sort( $offsets );
		$ends = array();
		foreach ( $offsets as $i => $offset ) {
			$ends[ $offset ] = isset( $offsets[ $i + 1 ] ) ? $offsets[ $i + 1 ] : strlen( $this->pdf );
		}

		ksort( $this->xref );
		$out   = "%PDF-1.7\n%\xE2\xE3\xCF\xD3\n";
		$table = array();
		foreach ( $this->xref as $num => $entry ) {
			if ( 1 === $entry[0] ) {
				$body = $this->plain_object( $num, $entry[1], $ends );
				if ( preg_match( '~^\d+\s+\d+\s+obj\s*<<[^>]*/Type\s*/(ObjStm|XRef)\b~', substr( $body, 0, 1024 ) ) ) {
					continue;
				}
				$table[ $num ] = array( strlen( $out ), $entry[2] );
				$out          .= $body . "\n";
			} elseif ( 2 === $entry[0] ) {
				$body          = $this->packed_object( $entry[1], $num );
				$table[ $num ] = array( strlen( $out ), 0 );
				$out          .= $num . " 0 obj\n" . $body . "\nendobj\n";
			}
		}

		$size  = $table ? max( array_keys( $table ) ) + 1 : 1;
		$start = strlen( $out );
		$out  .= "xref\n0 1\n0000000000 65535 f \n";
		foreach ( $table as $num => $entry ) {
			$out .= sprintf( "%d 1\n%010d %05d n \n", $num, $entry[0], $entry[1] );
		}
		return $out . "trailer\n<< /Size {$size} /Root {$root} >>\nstartxref\n{$start}\n%%EOF\n";
	}
}
