<?php
defined( 'ABSPATH' ) || exit;

// phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching,WordPress.DB.PreparedSQL.InterpolatedNotPrepared,PluginCheck.Security.DirectDB.UnescapedDBParameter -- CRUD for custom shedform_forms table; all table names built from $wpdb->prefix, never user-supplied

if ( ! class_exists( 'Shedform_Form_Manager' ) ) {

	/**
	 * Form CRUD manager.
	 */
	class Shedform_Form_Manager {

		/**
		 * Create a new form.
		 *
		 * @param string $title Form title.
		 * @return int|false Insert ID on success, false on failure.
		 */
		public static function create( string $title ) {
			global $wpdb;

			$table = $wpdb->prefix . 'shedform_forms';
			$now   = current_time( 'mysql' );

			$result = $wpdb->insert(
				$table,
				array(
					'title'      => $title,
					'status'     => 1,
					'created_at' => $now,
					'updated_at' => $now,
				),
				array( '%s', '%d', '%s', '%s' )
			);

			if ( false === $result ) {
				return false;
			}

			return (int) $wpdb->insert_id;
		}

		/**
		 * Get a single form by ID.
		 *
		 * @param int $form_id Form ID.
		 * @return array|null Row as associative array, or null.
		 */
		public static function get( int $form_id ): ?array {
			global $wpdb;

			$table = $wpdb->prefix . 'shedform_forms';

			$row = $wpdb->get_row(
				$wpdb->prepare( "SELECT * FROM {$table} WHERE id = %d", $form_id ),
				ARRAY_A
			);

			return $row ?: null;
		}

		/**
		 * Get all forms ordered by ID ascending.
		 *
		 * @return array List of form rows.
		 */
		public static function get_all(): array {
			global $wpdb;

			$table = $wpdb->prefix . 'shedform_forms';

			$results = $wpdb->get_results( "SELECT * FROM {$table} ORDER BY id ASC", ARRAY_A ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- table name is $wpdb->prefix + hardcoded string, no user input

			return $results ?: array();
		}

		/**
		 * Update a form.
		 *
		 * @param int   $form_id Form ID.
		 * @param array $data    Allowed keys: title, status.
		 * @return bool True on success.
		 */
		public static function update( int $form_id, array $data ): bool {
			global $wpdb;

			$table   = $wpdb->prefix . 'shedform_forms';
			$allowed = array( 'title', 'status' );
			$update  = array();
			$formats = array();

			foreach ( $allowed as $key ) {
				if ( array_key_exists( $key, $data ) ) {
					$update[ $key ] = $data[ $key ];
					$formats[]      = 'status' === $key ? '%d' : '%s';
				}
			}

			if ( empty( $update ) ) {
				return false;
			}

			$update['updated_at'] = current_time( 'mysql' );
			$formats[]            = '%s';

			return (bool) $wpdb->update(
				$table,
				$update,
				array( 'id' => $form_id ),
				$formats,
				array( '%d' )
			);
		}

		/**
		 * Delete a form and its related fields and settings.
		 *
		 * @param int $form_id Form ID.
		 * @return bool True on success.
		 */
		public static function delete( int $form_id ): bool {
			global $wpdb;

			$forms_table    = $wpdb->prefix . 'shedform_forms';
			$fields_table   = $wpdb->prefix . 'shedform_form_fields';
			$settings_table = $wpdb->prefix . 'shedform_form_settings';

			// Delete related fields.
			$wpdb->delete( $fields_table, array( 'form_id' => $form_id ), array( '%d' ) );

			// Delete related rows.
			Shedform_Row_Manager::delete_by_form( $form_id );

			// Delete related settings.
			$wpdb->delete( $settings_table, array( 'form_id' => $form_id ), array( '%d' ) );

			// Delete the form itself.
			$result = $wpdb->delete( $forms_table, array( 'id' => $form_id ), array( '%d' ) );

			return (bool) $result;
		}

		/**
		 * Ensure a default form exists. Idempotent.
		 *
		 * @return int Form ID of the default (or existing) form.
		 */
		public static function ensure_default_form(): int {
			global $wpdb;

			$table = $wpdb->prefix . 'shedform_forms';

			// Check if any form exists.
			$existing_id = $wpdb->get_var( "SELECT id FROM {$table} ORDER BY id ASC LIMIT 1" ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- table name is $wpdb->prefix + hardcoded string, no user input

			if ( $existing_id ) {
				return (int) $existing_id;
			}

			// Create default form.
			$form_id = self::create( 'お問い合わせ' );

			if ( false === $form_id ) {
				return 0;
			}

			// Insert default rows and fields.
			$default_items = array(
				array(
					'columns' => 'full',
					'field'   => array(
						'field_key'   => 'shedform_name',
						'field_type'  => 'text',
						'label'       => 'お名前',
						'required'    => 1,
						'validation'  => wp_json_encode( array( 'max_length' => 100 ) ),
					),
				),
				array(
					'columns' => 'full',
					'field'   => array(
						'field_key'   => 'shedform_email',
						'field_type'  => 'email',
						'label'       => 'メールアドレス',
						'required'    => 1,
						'validation'  => wp_json_encode( array( 'max_length' => 200 ) ),
					),
				),
				array(
					'columns' => 'full',
					'field'   => array(
						'field_key'   => 'shedform_subject',
						'field_type'  => 'text',
						'label'       => '件名',
						'required'    => 1,
						'validation'  => wp_json_encode( array( 'max_length' => 200 ) ),
					),
				),
				array(
					'columns' => 'full',
					'field'   => array(
						'field_key'   => 'shedform_message',
						'field_type'  => 'textarea',
						'label'       => 'お問い合わせ内容',
						'required'    => 1,
						'validation'  => wp_json_encode( array( 'max_length' => 2000 ) ),
					),
				),
			);

			foreach ( $default_items as $sort => $item ) {
				$row_id = Shedform_Row_Manager::create( $form_id, $item['columns'], $sort );
				if ( $row_id ) {
					$field_data               = $item['field'];
					$field_data['row_id']     = $row_id;
					$field_data['col_index']  = 0;
					$field_data['sort_order'] = $sort;
					Shedform_Field_Manager::create( $form_id, $field_data );
				}
			}

			// Set default settings.
			Shedform_Settings::set_defaults( $form_id );

			return $form_id;
		}
	}
}
