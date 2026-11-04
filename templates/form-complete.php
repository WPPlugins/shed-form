<?php
defined( 'ABSPATH' ) || exit;
// phpcs:disable WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedVariableFound -- template file included from shortcode handler; variables are scoped to this view
?>
<div class="shedform-form-wrap shedform-step-complete"<?php if ( ! empty( $redirect_url ) ) : ?> data-shedform-redirect="<?php echo esc_url( $redirect_url ); ?>"<?php endif; ?>>
	<div class="shedform-complete-msg">
		<?php echo wp_kses_post( $complete_message ); ?>
	</div>
	<?php if ( ! empty( $redirect_url ) ) : ?>
		<p class="shedform-redirect-link"><a href="<?php echo esc_url( $redirect_url ); ?>"><?php esc_html_e( 'Click here if you are not redirected automatically.', 'shed-form' ); ?></a></p>
	<?php endif; ?>
</div>
