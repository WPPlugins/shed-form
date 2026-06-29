<?php
/**
 * Admin template: Global plugin settings page.
 *
 * @var string|null $notice Save notice.
 */
defined( 'ABSPATH' ) || exit;
// phpcs:disable WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedVariableFound -- template file included from admin callback; variables are scoped to this view
?>
<div class="wrap">
	<h1><?php esc_html_e( '設定', 'shed-form' ); ?></h1>

	<?php if ( ! empty( $notice ) ) : ?>
		<div class="notice notice-success is-dismissible">
			<p><?php echo esc_html( $notice ); ?></p>
		</div>
	<?php endif; ?>

	<form method="post" action="">
		<?php wp_nonce_field( 'shedform_global_settings', 'shedform_nonce' ); ?>

		<table class="form-table">
			<tr>
				<th><label for="shedform-default-from-name"><?php esc_html_e( 'デフォルト差出人名', 'shed-form' ); ?></label></th>
				<td><input type="text" id="shedform-default-from-name" name="shedform_default_from_name" value="<?php echo esc_attr( get_option( 'shedform_default_from_name', '' ) ); ?>" class="regular-text"></td>
			</tr>
			<tr>
				<th><label for="shedform-default-from-email"><?php esc_html_e( 'デフォルト差出人メール', 'shed-form' ); ?></label></th>
				<td><input type="email" id="shedform-default-from-email" name="shedform_default_from_email" value="<?php echo esc_attr( get_option( 'shedform_default_from_email', '' ) ); ?>" class="regular-text"></td>
			</tr>
		</table>

		<h2><?php esc_html_e( 'クレジット表示', 'shed-form' ); ?></h2>
		<table class="form-table">
			<tr>
				<th><?php esc_html_e( 'Powered by WP Shed', 'shed-form' ); ?></th>
				<td>
					<label>
						<input type="checkbox" name="shedform_show_credit" value="1" <?php checked( get_option( 'shedform_show_credit', '0' ), '1' ); ?>>
						<?php esc_html_e( 'フォーム下部に「Powered by WP Shed」を表示する', 'shed-form' ); ?>
					</label>
					<p class="description"><?php esc_html_e( 'デフォルトは非表示です。表示したい場合はチェックしてください。', 'shed-form' ); ?></p>
				</td>
			</tr>
		</table>

		<h2><?php esc_html_e( 'Cloudflare Turnstile', 'shed-form' ); ?></h2>

		<?php if ( function_exists( 'shedturn_is_configured' ) ) : ?>
			<?php if ( shedturn_is_configured() ) : ?>
				<div class="notice notice-success inline" style="max-width: 800px;">
					<p>
						<?php esc_html_e( 'Shed Turnstile が有効です。Turnstile キーは設定済みです。', 'shed-form' ); ?>
						<a href="<?php echo esc_url( admin_url( 'options-general.php?page=shedturn-settings' ) ); ?>">
							<?php esc_html_e( 'Turnstile 設定を変更する', 'shed-form' ); ?>
						</a>
					</p>
				</div>
			<?php else : ?>
				<div class="notice notice-warning inline" style="max-width: 800px;">
					<p>
						<?php esc_html_e( 'Shed Turnstile が有効ですが、キーが未設定です。', 'shed-form' ); ?>
						<a href="<?php echo esc_url( admin_url( 'options-general.php?page=shedturn-settings' ) ); ?>">
							<?php esc_html_e( 'Turnstile 設定を行う', 'shed-form' ); ?>
						</a>
					</p>
				</div>
			<?php endif; ?>
		<?php else : ?>
			<div class="notice notice-error inline" style="max-width: 800px;">
				<p>
					<?php esc_html_e( 'Turnstile を利用するには「Shed Turnstile」プラグインを有効化してください。', 'shed-form' ); ?>
				</p>
			</div>
		<?php endif; ?>

		<p class="description" style="max-width: 800px;">
			<?php
			printf(
				/* translators: %s: form list link */
				esc_html__( '各フォームの Turnstile ON/OFF は %s の「基本設定」タブで切り替えできます。', 'shed-form' ),
				'<a href="' . esc_url( admin_url( 'admin.php?page=shedform-forms' ) ) . '">' . esc_html__( 'フォーム一覧', 'shed-form' ) . '</a>'
			);
			?>
		</p>

		<?php submit_button(); ?>
	</form>
</div>
