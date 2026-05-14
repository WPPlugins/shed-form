<?php
defined( 'ABSPATH' ) || exit;
// phpcs:disable WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedVariableFound -- template file included from shortcode handler; variables are scoped to this view
?>
<div class="shedform-form-wrap shedform-step-complete">
	<div class="shedform-complete-msg">
		<?php echo wp_kses_post( $complete_message ); ?>
	</div>
</div>
