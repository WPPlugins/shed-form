<?php
defined( 'ABSPATH' ) || exit;

// phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching,WordPress.DB.PreparedSQL.InterpolatedNotPrepared,PluginCheck.Security.DirectDB.UnescapedDBParameter -- CRUD for custom shedform_form_fields table; all table names built from $wpdb->prefix, never user-supplied

if ( ! class_exists( 'Shedform_Field_Manager' ) ) {

	/**
	 * Form field CRUD manager.
	 */
	class Shedform_Field_Manager {

		/**
		 * Create a new field.
		 *
		 * @param int   $form_id Form ID.
		 * @param array $data    Field data.
		 * @return int|false Insert ID on success, false on failure.
		 */
		public static function create( int $form_id, array $data ) {
			global $wpdb;

			$table = $wpdb->prefix . 'shedform_form_fields';

			$result = $wpdb->insert(
				$table,
				array(
					'form_id'     => $form_id,
					'row_id'      => $data['row_id'] ?? null,
					'col_index'   => $data['col_index'] ?? 0,
					'field_key'   => $data['field_key'],
					'field_type'  => $data['field_type'],
					'label'       => $data['label'],
					'placeholder' => $data['placeholder'] ?? null,
					'required'    => $data['required'] ?? 0,
					'options'     => $data['options'] ?? null,
					'validation'  => $data['validation'] ?? null,
					'extras'      => $data['extras'] ?? null,
					'sort_order'  => $data['sort_order'] ?? 0,
				),
				array( '%d', '%d', '%d', '%s', '%s', '%s', '%s', '%d', '%s', '%s', '%s', '%d' )
			);

			if ( false === $result ) {
				return false;
			}

			return (int) $wpdb->insert_id;
		}

		/**
		 * Get a single field by ID.
		 *
		 * @param int $field_id Field ID.
		 * @return array|null Row as associative array, or null.
		 */
		public static function get( int $field_id ): ?array {
			global $wpdb;

			$table = $wpdb->prefix . 'shedform_form_fields';

			$row = $wpdb->get_row(
				$wpdb->prepare( "SELECT * FROM {$table} WHERE id = %d", $field_id ),
				ARRAY_A
			);

			return $row ?: null;
		}

		/**
		 * Get all fields for a form ordered by sort_order ascending.
		 *
		 * @param int $form_id Form ID.
		 * @return array List of field rows.
		 */
		public static function get_by_form( int $form_id ): array {
			global $wpdb;

			$table = $wpdb->prefix . 'shedform_form_fields';

			$results = $wpdb->get_results(
				$wpdb->prepare( "SELECT * FROM {$table} WHERE form_id = %d ORDER BY sort_order ASC", $form_id ),
				ARRAY_A
			);

			return $results ?: array();
		}

		/**
		 * Get all fields for a specific row ordered by col_index.
		 *
		 * @param int $row_id Row ID.
		 * @return array List of field rows.
		 */
		public static function get_by_row( int $row_id ): array {
			global $wpdb;

			$table = $wpdb->prefix . 'shedform_form_fields';

			$results = $wpdb->get_results(
				$wpdb->prepare( "SELECT * FROM {$table} WHERE row_id = %d ORDER BY col_index ASC", $row_id ),
				ARRAY_A
			);

			return $results ?: array();
		}

		/**
		 * Update a field.
		 *
		 * @param int   $field_id Field ID.
		 * @param array $data     Allowed keys: field_key, field_type, label, placeholder, required, options, validation, extras, sort_order.
		 * @return bool True on success.
		 */
		public static function update( int $field_id, array $data ): bool {
			global $wpdb;

			$table   = $wpdb->prefix . 'shedform_form_fields';
			$allowed = array(
				'row_id', 'col_index',
				'field_key', 'field_type', 'label', 'placeholder',
				'required', 'options', 'validation', 'extras', 'sort_order',
			);

			$format_map = array(
				'row_id'      => '%d',
				'col_index'   => '%d',
				'field_key'   => '%s',
				'field_type'  => '%s',
				'label'       => '%s',
				'placeholder' => '%s',
				'required'    => '%d',
				'options'     => '%s',
				'validation'  => '%s',
				'extras'      => '%s',
				'sort_order'  => '%d',
			);

			$update  = array();
			$formats = array();

			foreach ( $allowed as $key ) {
				if ( array_key_exists( $key, $data ) ) {
					$update[ $key ] = $data[ $key ];
					$formats[]      = $format_map[ $key ];
				}
			}

			if ( empty( $update ) ) {
				return false;
			}

			return (bool) $wpdb->update(
				$table,
				$update,
				array( 'id' => $field_id ),
				$formats,
				array( '%d' )
			);
		}

		/**
		 * Delete a single field.
		 *
		 * @param int $field_id Field ID.
		 * @return bool True on success.
		 */
		public static function delete( int $field_id ): bool {
			global $wpdb;

			$table = $wpdb->prefix . 'shedform_form_fields';

			return (bool) $wpdb->delete( $table, array( 'id' => $field_id ), array( '%d' ) );
		}

		/**
		 * Update sort order for multiple fields.
		 *
		 * @param array $order Array of field IDs in desired order.
		 * @return void
		 */
		public static function update_sort_order( array $order ): void {
			global $wpdb;

			$table = $wpdb->prefix . 'shedform_form_fields';

			foreach ( $order as $sort_index => $field_id ) {
				$wpdb->update(
					$table,
					array( 'sort_order' => (int) $sort_index ),
					array( 'id' => (int) $field_id ),
					array( '%d' ),
					array( '%d' )
				);
			}
		}

		/**
		 * Generate next available field key for a form.
		 *
		 * @param int $form_id Form ID.
		 * @return string Generated key like shedform_1, shedform_2, etc.
		 */
		public static function generate_field_key( int $form_id ): string {
			global $wpdb;

			$table = $wpdb->prefix . 'shedform_form_fields';

			$existing_keys = $wpdb->get_col(
				$wpdb->prepare( "SELECT field_key FROM {$table} WHERE form_id = %d", $form_id )
			);

			$max_num = 0;

			foreach ( $existing_keys as $key ) {
				if ( preg_match( '/^shedform_(\d+)$/', $key, $matches ) ) {
					$num = (int) $matches[1];
					if ( $num > $max_num ) {
						$max_num = $num;
					}
				}
			}

			return 'shedform_' . ( $max_num + 1 );
		}
	}
}
