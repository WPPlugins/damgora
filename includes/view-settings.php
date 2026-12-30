<?php
/**
 * Settings screen. Variables: $settings.
 *
 * @package Damgora
 */

namespace Damgora;

defined( 'ABSPATH' ) || exit;
$damgora_name = Settings::OPTION;
$damgora_home = home_url( '/' );
?>
<div class="wrap damgora">
	<header class="dgr-header"><h1><?php esc_html_e( 'Settings', 'damgora' ); ?></h1></header>
	<hr class="wp-header-end">
	<?php settings_errors(); ?>
	<form method="post" action="options.php" class="dgr-card dgr-flush dgr-form">
		<?php settings_fields( 'damgora' ); ?>

		<section class="dgr-section">
			<div class="dgr-about">
				<h2><?php esc_html_e( 'On the document', 'damgora' ); ?></h2>
				<p><?php esc_html_e( 'What gets printed on your PDFs. Changes apply to new stamps, not to versions you already published.', 'damgora' ); ?></p>
			</div>
			<div>
				<div class="dgr-sample" aria-hidden="true">
					<div class="dgr-stamp">
						<?php echo Qr::svg( Settings::check_url( 'ABCDEFGHJK' ) ); // phpcs:ignore WordPress.Security.EscapeOutput -- SVG built by this plugin. ?>
						<p><span data-mirror="dgr-caption"><?php echo esc_html( $settings['caption'] ); ?></span><span>2026-2027</span><span>ABCDEFGHJK</span></p>
					</div>
				</div>
				<div class="dgr-field">
					<label for="dgr-caption"><?php esc_html_e( 'Text next to the QR', 'damgora' ); ?></label>
					<input type="text" id="dgr-caption" maxlength="40" name="<?php echo esc_attr( $damgora_name ); ?>[caption]" value="<?php echo esc_attr( $settings['caption'] ); ?>">
				</div>
				<div class="dgr-field">
					<label for="dgr-base"><?php esc_html_e( 'Address inside the QR codes', 'damgora' ); ?></label>
					<input type="url" id="dgr-base" name="<?php echo esc_attr( $damgora_name ); ?>[base_url]" value="<?php echo esc_attr( $settings['base_url'] ); ?>" placeholder="<?php echo esc_attr( $damgora_home ); ?>">
					<p class="dgr-hint"><?php esc_html_e( 'Leave empty to use this site.', 'damgora' ); ?></p>
					<p class="dgr-hint"><?php esc_html_e( 'Printed codes keep the address they were printed with, so it must keep working. If you move to a new domain, redirect the old one and keep the part after the question mark.', 'damgora' ); ?></p>
				</div>
			</div>
		</section>

		<section class="dgr-section">
			<div class="dgr-about">
				<h2><?php esc_html_e( 'On the status page', 'damgora' ); ?></h2>
				<p><?php esc_html_e( 'What people see after they scan a copy.', 'damgora' ); ?></p>
			</div>
			<div class="dgr-field">
				<label for="dgr-contact"><?php esc_html_e( 'Contact line', 'damgora' ); ?></label>
				<input type="text" id="dgr-contact" name="<?php echo esc_attr( $damgora_name ); ?>[contact]" value="<?php echo esc_attr( $settings['contact'] ); ?>">
				<p class="dgr-hint"><?php esc_html_e( 'Shown at the bottom of the status page, such as a phone number.', 'damgora' ); ?></p>
			</div>
		</section>

		<section class="dgr-section">
			<div class="dgr-about">
				<h2><?php esc_html_e( 'When the plugin is deleted', 'damgora' ); ?></h2>
			</div>
			<div class="dgr-field">
				<label class="dgr-choice"><input type="checkbox" name="<?php echo esc_attr( $damgora_name ); ?>[delete_data]" value="1" <?php checked( $settings['delete_data'], 1 ); ?>> <span><?php esc_html_e( 'Also delete all documents and files', 'damgora' ); ?></span></label>
				<p class="dgr-hint"><?php esc_html_e( 'If you leave this off, reinstalling the plugin brings all printed QR codes back.', 'damgora' ); ?></p>
			</div>
		</section>

		<div class="dgr-footer"><button id="submit" class="button button-primary dgr-button"><?php esc_html_e( 'Save changes', 'damgora' ); ?></button></div>
	</form>
</div>
