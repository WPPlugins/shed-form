<?php
defined( 'ABSPATH' ) || exit;

/**
 * Generate complete HTML (with CSS) for preview rendering.
 */
function shedform_render_preview_html( array $form_data ): string {
	$css_url = SHEDFORM_URL . 'assets/css/shedform-style.css?ver=' . SHEDFORM_VERSION;

	ob_start();
	?>
	<!DOCTYPE html>
	<html lang="ja">
	<head>
	<meta charset="UTF-8">
	<meta name="viewport" content="width=device-width, initial-scale=1">
	<link rel="stylesheet" href="<?php echo esc_url( $css_url ); ?>"> <?php // phpcs:ignore WordPress.WP.EnqueuedResources.NonEnqueuedStylesheet -- standalone iframe HTML, wp_enqueue_style() not applicable ?>
	<style>
		body { margin: 16px; font-family: sans-serif; font-size: 14px; overflow-x: hidden; }
	</style>
	</head>
	<body>
	<?php echo shedform_render_form_html( $form_data ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- function returns sanitized HTML ?>
	</body>
	</html>
	<?php
	return ob_get_clean();
}

/**
 * Render form HTML from form_data array (preview mode, no DB save needed).
 */
function shedform_render_form_html( array $form_data ): string {
	$raw_settings = $form_data['settings'] ?? array();
	$raw_rows     = $form_data['rows'] ?? array();

	$defaults       = Shedform_Settings::get_defaults();
	$layout_style   = sanitize_text_field( $raw_settings['layout_style'] ?? $defaults['layout_style'] );
	$label_width    = sanitize_text_field( $raw_settings['label_width'] ?? $defaults['label_width'] );
	$required_badge = sanitize_text_field( $raw_settings['required_badge'] ?? $defaults['required_badge'] );
	$optional_badge = sanitize_text_field( $raw_settings['optional_badge'] ?? $defaults['optional_badge'] );
	$required_text  = sanitize_text_field( $raw_settings['required_text'] ?? $defaults['required_text'] );
	$optional_text  = sanitize_text_field( $raw_settings['optional_text'] ?? $defaults['optional_text'] );

	$settings      = array_merge( $defaults, $raw_settings );
	$rows          = array();
	$fields_by_row = array();
	$all_fields    = array();
	$form_id       = 0;
	$errors        = array();
	$values        = array();

	foreach ( $raw_rows as $raw_row ) {
		$row_id  = (int) ( $raw_row['row_id'] ?? 0 );
		$columns = sanitize_text_field( $raw_row['columns'] ?? 'full' );
		$row_label = isset( $raw_row['row_label'] ) ? sanitize_text_field( $raw_row['row_label'] ) : null;
		$rows[]  = array( 'id' => $row_id, 'columns' => $columns, 'row_label' => $row_label );
		$fields_by_row[ $row_id ] = array();

		$raw_fields = $raw_row['fields'] ?? array();
		foreach ( $raw_fields as $raw_field ) {
			$options    = $raw_field['options'] ?? null;
			$validation = $raw_field['validation'] ?? null;
			$extras     = $raw_field['extras'] ?? null;

			$field = array(
				'id'          => (int) ( $raw_field['field_id'] ?? 0 ),
				'form_id'     => 0,
				'row_id'      => $row_id,
				'col_index'   => (int) ( $raw_field['col_index'] ?? 0 ),
				'field_key'   => sanitize_key( $raw_field['field_key'] ?? '' ),
				'field_type'  => sanitize_text_field( $raw_field['field_type'] ?? 'text' ),
				'label'       => sanitize_text_field( $raw_field['label'] ?? '' ),
				'placeholder' => sanitize_text_field( $raw_field['placeholder'] ?? '' ),
				'required'    => absint( $raw_field['required'] ?? 0 ),
				'options'     => is_string( $options ) ? $options : null,
				'validation'  => is_string( $validation ) ? $validation : null,
				'extras'      => is_string( $extras ) ? $extras : null,
				'sort_order'  => 0,
			);

			$fields_by_row[ $row_id ][] = $field;
			$all_fields[]               = $field;
		}
	}

	$fields = $all_fields;

	ob_start();
	include SHEDFORM_DIR . 'templates/form-input.php';
	return ob_get_clean();
}

/**
 * Get form data from DB for "open in new tab" preview.
 */
function shedform_get_form_data( int $form_id ): array {
	$rows     = Shedform_Row_Manager::get_by_form( $form_id );
	$settings = Shedform_Settings::get_all( $form_id );
	$fields   = Shedform_Field_Manager::get_by_form( $form_id );

	// Group fields by row_id.
	$fields_by_row = array();
	foreach ( $fields as $field ) {
		$rid = (int) ( $field['row_id'] ?? 0 );
		$fields_by_row[ $rid ][] = $field;
	}

	$raw_rows = array();
	foreach ( $rows as $row ) {
		$row_id     = (int) $row['id'];
		$row_fields = $fields_by_row[ $row_id ] ?? array();

		$raw_fields = array();
		foreach ( $row_fields as $field ) {
			$raw_fields[] = array(
				'field_id'    => $field['id'],
				'col_index'   => (int) ( $field['col_index'] ?? 0 ),
				'field_key'   => $field['field_key'],
				'field_type'  => $field['field_type'],
				'label'       => $field['label'],
				'placeholder' => $field['placeholder'] ?? '',
				'required'    => $field['required'],
				'options'     => $field['options'],
				'validation'  => $field['validation'],
				'extras'      => $field['extras'],
			);
		}

		$raw_rows[] = array(
			'row_id'    => $row_id,
			'row_label' => $row['row_label'] ?? null,
			'columns'   => $row['columns'],
			'fields'    => $raw_fields,
		);
	}

	return array(
		'settings' => $settings,
		'rows'     => $raw_rows,
	);
}
