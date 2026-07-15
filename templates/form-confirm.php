<?php
defined( 'ABSPATH' ) || exit;
// phpcs:disable WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedVariableFound -- template file included from shortcode handler; variables are scoped to this view

/**
 * Variables available:
 * $form_id, $fields, $values, $rows, $settings
 * $layout_style, $label_width, $fields_by_row
 */
$shedform_style_parts = array();
$shedform_color_map   = array(
	'color_label_bg'      => '--shedform-label-bg',
	'color_label_text'    => '--shedform-label-text',
	'color_border'        => '--shedform-border',
	'color_required_bg'   => '--shedform-required-bg',
	'color_required_text' => '--shedform-required-text',
	'color_optional_bg'   => '--shedform-optional-bg',
	'color_optional_text' => '--shedform-optional-text',
);
$shedform_css_vars = array();
foreach ( $shedform_color_map as $shedform_ck => $shedform_cv ) {
	$shedform_val = trim( $settings[ $shedform_ck ] ?? '' );
	if ( '' !== $shedform_val ) {
		$shedform_css_vars[] = $shedform_cv . ':' . esc_attr( $shedform_val );
	}
}
if ( $shedform_css_vars ) {
	$shedform_style_parts[] = '.shedform-form-wrap[data-shedform-id="' . absint( $form_id ) . '"]{' . implode( ';', $shedform_css_vars ) . '}';
}
$shedform_custom_css = trim( $settings['custom_css'] ?? '' );
if ( '' !== $shedform_custom_css ) {
	$shedform_style_parts[] = $shedform_custom_css;
}
if ( $shedform_style_parts ) {
	echo '<style>' . implode( "\n", $shedform_style_parts ) . '</style>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- sanitized on save via wp_strip_all_tags
}
?>
<div class="shedform-form-wrap shedform-step-confirm" data-shedform-id="<?php echo absint( $form_id ); ?>">

	<p class="shedform-confirm-lead"><?php esc_html_e( '入力内容をご確認ください。', 'shed-form' ); ?></p>

	<?php if ( $layout_style === 'table' ) : ?>
		<table class="shedform-confirm-table">
		<?php foreach ( $rows as $row ) :
			$row_id     = (int) $row['id'];
			$columns    = $row['columns'] ?? 'full';
			$row_fields = $fields_by_row[ $row_id ] ?? [];
			$row_fields = array_filter( $row_fields, fn( $f ) => $f['field_type'] !== 'hidden' );
			if ( empty( $row_fields ) ) continue;
			// 条件分岐で非表示のフィールドをスキップ
			$row_fields = array_filter( $row_fields, fn( $f ) => array_key_exists( $f['field_key'], $values ) );
			if ( empty( $row_fields ) ) continue;
			$first_field = reset( $row_fields );
			$row_display_label = ! empty( $row['row_label'] ) ? $row['row_label'] : $first_field['label'];
		?>
			<tr class="shedform-row">
				<th class="shedform-confirm-label" style="width: <?php echo esc_attr( $label_width ); ?>">
					<?php echo esc_html( $row_display_label ); ?>
				</th>
				<td class="shedform-confirm-value">
					<?php if ( count( $row_fields ) > 1 || $columns !== 'full' ) : ?>
						<div class="shedform-cols shedform-cols-<?php echo esc_attr( $columns ); ?>">
							<?php foreach ( $row_fields as $field ) : ?>
								<div class="shedform-col">
									<?php echo shedform_render_confirm_field( $field, $values ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- function returns escaped HTML ?>
								</div>
							<?php endforeach; ?>
						</div>
					<?php else : ?>
						<?php echo shedform_render_confirm_field( $first_field, $values ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- function returns escaped HTML ?>
					<?php endif; ?>
				</td>
			</tr>
		<?php endforeach; ?>
		</table>

	<?php elseif ( $layout_style === 'stacked' ) : ?>
		<div class="shedform-confirm-stacked">
		<?php foreach ( $rows as $row ) :
			$row_id     = (int) $row['id'];
			$columns    = $row['columns'] ?? 'full';
			$row_fields = $fields_by_row[ $row_id ] ?? [];
			$row_fields = array_filter( $row_fields, fn( $f ) => $f['field_type'] !== 'hidden' );
			$row_fields = array_filter( $row_fields, fn( $f ) => array_key_exists( $f['field_key'], $values ) );
			if ( empty( $row_fields ) ) continue;
		?>
			<div class="shedform-row shedform-cols shedform-cols-<?php echo esc_attr( $columns ); ?>">
				<?php foreach ( $row_fields as $field ) : ?>
					<div class="shedform-col">
						<div class="shedform-confirm-item">
							<div class="shedform-confirm-label"><?php echo esc_html( $field['label'] ); ?></div>
							<?php echo shedform_render_confirm_field( $field, $values ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- function returns escaped HTML ?>
						</div>
					</div>
				<?php endforeach; ?>
			</div>
		<?php endforeach; ?>
		</div>

	<?php elseif ( $layout_style === 'dl' ) : ?>
		<dl class="shedform-form-dl shedform-confirm-dl">
		<?php foreach ( $rows as $row ) :
			$row_id     = (int) $row['id'];
			$columns    = $row['columns'] ?? 'full';
			$row_fields = $fields_by_row[ $row_id ] ?? [];
			$row_fields = array_filter( $row_fields, fn( $f ) => $f['field_type'] !== 'hidden' );
			$row_fields = array_filter( $row_fields, fn( $f ) => array_key_exists( $f['field_key'], $values ) );
			if ( empty( $row_fields ) ) continue;
			$first_field = reset( $row_fields );
			$row_display_label = ! empty( $row['row_label'] ) ? $row['row_label'] : $first_field['label'];
		?>
			<div class="shedform-row">
				<dt class="shedform-dt" style="width: <?php echo esc_attr( $label_width ); ?>">
					<?php echo esc_html( $row_display_label ); ?>
				</dt>
				<dd class="shedform-dd">
					<?php if ( count( $row_fields ) > 1 || $columns !== 'full' ) : ?>
						<div class="shedform-cols shedform-cols-<?php echo esc_attr( $columns ); ?>">
							<?php foreach ( $row_fields as $field ) : ?>
								<div class="shedform-col">
									<?php echo shedform_render_confirm_field( $field, $values ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- function returns escaped HTML ?>
								</div>
							<?php endforeach; ?>
						</div>
					<?php else : ?>
						<?php echo shedform_render_confirm_field( $first_field, $values ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- function returns escaped HTML ?>
					<?php endif; ?>
				</dd>
			</div>
		<?php endforeach; ?>
		</dl>

	<?php else : ?>
		<div class="shedform-confirm-inline">
		<?php foreach ( $rows as $row ) :
			$row_id     = (int) $row['id'];
			$columns    = $row['columns'] ?? 'full';
			$row_fields = $fields_by_row[ $row_id ] ?? [];
			$row_fields = array_filter( $row_fields, fn( $f ) => $f['field_type'] !== 'hidden' );
			$row_fields = array_filter( $row_fields, fn( $f ) => array_key_exists( $f['field_key'], $values ) );
			if ( empty( $row_fields ) ) continue;
			$first_field = reset( $row_fields );
			$row_display_label = ! empty( $row['row_label'] ) ? $row['row_label'] : $first_field['label'];
		?>
			<div class="shedform-row">
				<div class="shedform-inline-label" style="width: <?php echo esc_attr( $label_width ); ?>">
					<?php echo esc_html( $row_display_label ); ?>
				</div>
				<div class="shedform-inline-field">
					<?php if ( count( $row_fields ) > 1 || $columns !== 'full' ) : ?>
						<div class="shedform-cols shedform-cols-<?php echo esc_attr( $columns ); ?>">
							<?php foreach ( $row_fields as $field ) : ?>
								<div class="shedform-col">
									<?php echo shedform_render_confirm_field( $field, $values ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- function returns escaped HTML ?>
								</div>
							<?php endforeach; ?>
						</div>
					<?php else : ?>
						<?php echo shedform_render_confirm_field( $first_field, $values ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- function returns escaped HTML ?>
					<?php endif; ?>
				</div>
			</div>
		<?php endforeach; ?>
		</div>
	<?php endif; ?>

	<?php // rowに属さないフィールドのフォールバック ?>
	<?php if ( ! empty( $fields_by_row[0] ) ) :
		$orphan_fields = array_filter( $fields_by_row[0], fn( $f ) => $f['field_type'] !== 'hidden' && array_key_exists( $f['field_key'], $values ) );
		if ( ! empty( $orphan_fields ) ) : ?>
			<table class="shedform-confirm-table">
			<?php foreach ( $orphan_fields as $field ) : ?>
				<tr>
					<th class="shedform-confirm-label"><?php echo esc_html( $field['label'] ); ?></th>
					<td class="shedform-confirm-value"><?php echo shedform_render_confirm_field( $field, $values ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- function returns escaped HTML ?></td>
				</tr>
			<?php endforeach; ?>
			</table>
		<?php endif;
	endif; ?>

	<div class="shedform-actions">
		<form method="post" action="" class="shedform-action-back">
			<?php wp_nonce_field( 'shedform_confirm_' . $form_id, 'shedform_nonce' ); ?>
			<input type="hidden" name="shedform_step" value="back">
			<input type="hidden" name="shedform_form_id" value="<?php echo esc_attr( $form_id ); ?>">
			<input type="hidden" name="shedform_token" value="<?php echo esc_attr( $token ); ?>">
			<button type="submit" class="shedform-btn shedform-btn-secondary">
				<?php echo esc_html( $settings['btn_back'] ?? __( '戻る', 'shed-form' ) ); ?>
			</button>
		</form>

		<form method="post" action="" class="shedform-action-submit">
			<?php wp_nonce_field( 'shedform_confirm_' . $form_id, 'shedform_nonce' ); ?>
			<input type="hidden" name="shedform_step" value="complete">
			<input type="hidden" name="shedform_form_id" value="<?php echo esc_attr( $form_id ); ?>">
			<input type="hidden" name="shedform_token" value="<?php echo esc_attr( $token ); ?>">
			<button type="submit" class="shedform-btn shedform-btn-primary">
				<?php echo esc_html( $settings['btn_submit'] ?? __( '送信する', 'shed-form' ) ); ?>
			</button>
		</form>
	</div>
	<?php echo shedform_render_credit(); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- function returns escaped HTML ?>
</div>

