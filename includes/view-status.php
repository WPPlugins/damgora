<?php
/**
 * Public status page. Stands alone so it looks the same in every theme and loads fast on a phone.
 *
 * Variables: $status, $document, $version, $current, $contact.
 *
 * @package Damgora
 */

namespace Damgora;

defined( 'ABSPATH' ) || exit;

$damgora_copy = array(
	'current'   => array( '#0b6b3a', __( 'This copy is current', 'damgora' ), __( 'You can use it.', 'damgora' ), 'M5 12.5l4.5 4.5L19 7.5' ),
	'outdated'  => array( '#b3261e', __( 'This copy is out of date', 'damgora' ), __( 'Do not use it. Get the current version below.', 'damgora' ), 'M7 7l10 10M17 7L7 17' ),
	'withdrawn' => array( '#2b2b2b', __( 'This document has been withdrawn', 'damgora' ), __( 'It is no longer valid and has no newer version.', 'damgora' ), 'M5 12h14' ),
	'draft'     => array( '#8a5300', __( 'This version has not been published', 'damgora' ), __( 'Do not rely on this copy.', 'damgora' ), 'M12 6v7M12 17v.5' ),
	'unknown'   => array( '#8a5300', __( 'We do not recognise this code', 'damgora' ), __( 'Check the code printed next to the QR and try again.', 'damgora' ), 'M12 6v7M12 17v.5' ),
);
list( $damgora_color, $damgora_title, $damgora_hint, $damgora_icon ) = $damgora_copy[ $status ];
$damgora_known = $document && 'draft' !== $status;
$damgora_link  = $damgora_known && $current && 'withdrawn' !== $status;
?>
<!DOCTYPE html>
<html <?php language_attributes(); ?>>
<head>
<meta charset="<?php bloginfo( 'charset' ); ?>">
<meta name="viewport" content="width=device-width, initial-scale=1">
<meta name="robots" content="noindex, nofollow">
<title><?php echo esc_html( $damgora_title . ' · ' . get_bloginfo( 'name' ) ); ?></title>
<style>
*{box-sizing:border-box}
body{margin:0;font:17px/1.5 system-ui,-apple-system,"Segoe UI",Roboto,sans-serif;color:#1b1b1b;background:#fff}
.verdict{background:<?php echo esc_html( $damgora_color ); ?>;color:#fff;padding:40px 24px 36px}
.wrap{max-width:560px;margin:0 auto}
svg{display:block;width:72px;height:72px;margin:0 0 20px -6px}
h1{font-size:clamp(30px,8vw,42px);line-height:1.12;margin:0 0 10px;font-weight:700;letter-spacing:-.01em;text-wrap:balance}
.verdict p{margin:0;font-size:19px}
main{padding:28px 24px 40px}
h2{font-size:22px;line-height:1.3;margin:0 0 16px;overflow-wrap:anywhere}
dl{margin:0 0 28px}
dl div{display:flex;justify-content:space-between;gap:24px;padding:11px 0;border-bottom:1px solid #ddd}
dt{color:#595959}
dd{margin:0;text-align:end;font-weight:600;overflow-wrap:anywhere}
.note{margin:0 0 28px;white-space:pre-line}
.note b{display:block}
.button{display:block;text-align:center;background:#1b1b1b;color:#fff;text-decoration:none;font-weight:600;padding:16px 20px;border-radius:8px}
.button:focus-visible{outline:3px solid #2f6fed;outline-offset:3px}
form{display:flex;gap:10px;flex-wrap:wrap;margin-bottom:28px}
label{width:100%;font-weight:600}
input{flex:1;min-width:0;font:inherit;padding:12px;border:1px solid #767676;border-radius:8px;text-transform:uppercase}
button{font:inherit;font-weight:600;padding:12px 20px;border:0;border-radius:8px;background:#1b1b1b;color:#fff}
footer{color:#595959;font-size:15px;margin-top:28px}
footer p{margin:0 0 6px}
</style>
</head>
<body>
<header class="verdict"><div class="wrap">
	<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.4" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="<?php echo esc_attr( $damgora_icon ); ?>"/></svg>
	<h1><?php echo esc_html( $damgora_title ); ?></h1>
	<p><?php echo esc_html( $damgora_hint ); ?></p>
</div></header>
<main><div class="wrap">
<?php if ( $damgora_known ) : ?>
	<h2><?php echo esc_html( $document->title ); ?></h2>
	<dl>
		<div><dt><?php esc_html_e( 'Your copy', 'damgora' ); ?></dt><dd><?php echo esc_html( Front::version_name( $version ) ); ?><br><?php echo esc_html( Front::date( $version->published_at ) ); ?></dd></div>
		<?php if ( 'outdated' === $status && $current ) : ?>
			<div><dt><?php esc_html_e( 'Current version', 'damgora' ); ?></dt><dd><?php echo esc_html( Front::version_name( $current ) ); ?><br><?php echo esc_html( Front::date( $current->published_at ) ); ?></dd></div>
		<?php elseif ( 'withdrawn' === $status ) : ?>
			<div><dt><?php esc_html_e( 'Withdrawn on', 'damgora' ); ?></dt><dd><?php echo esc_html( Front::date( $document->withdrawn_at ) ); ?></dd></div>
		<?php endif; ?>
	</dl>
	<?php if ( 'outdated' === $status && $current && $current->note ) : ?>
		<p class="note"><b><?php esc_html_e( 'What changed', 'damgora' ); ?></b><?php echo esc_html( $current->note ); ?></p>
	<?php elseif ( 'withdrawn' === $status && $document->withdrawn_note ) : ?>
		<p class="note"><?php echo esc_html( $document->withdrawn_note ); ?></p>
	<?php endif; ?>
	<?php if ( $damgora_link ) : ?>
		<a class="button" href="<?php echo esc_url( Settings::latest_url( $document->doc_key ) ); ?>"><?php 'current' === $status ? esc_html_e( 'Open the document', 'damgora' ) : esc_html_e( 'Open the current version', 'damgora' ); ?></a>
	<?php endif; ?>
<?php else : ?>
	<form method="get" action="<?php echo esc_url( home_url( '/' ) ); ?>">
		<label for="dgr"><?php esc_html_e( 'Code on your copy', 'damgora' ); ?></label>
		<input id="dgr" name="dgr" autocomplete="off" autocapitalize="characters" spellcheck="false" maxlength="16" required>
		<button><?php esc_html_e( 'Check', 'damgora' ); ?></button>
	</form>
<?php endif; ?>
	<footer>
		<p><?php echo esc_html( get_bloginfo( 'name' ) ); ?></p>
		<?php if ( $contact ) : ?>
			<p><?php echo esc_html( $contact ); ?></p>
		<?php endif; ?>
		<p>
		<?php
		/* translators: %s: date and time. */
		echo esc_html( sprintf( __( 'Checked on %s', 'damgora' ), wp_date( get_option( 'date_format' ) . ' ' . get_option( 'time_format' ) ) ) );
		?>
		</p>
	</footer>
</div></main>
</body>
</html>
