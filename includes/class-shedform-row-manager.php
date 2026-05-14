<?php
defined( 'ABSPATH' ) || exit;

// phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching,WordPress.DB.PreparedSQL.InterpolatedNotPrepared,PluginCheck.Security.DirectDB.UnescapedDBParameter -- CRUD for custom shedform_form_rows table; all table names built from $wpdb->prefix, never user-supplied

if ( ! class_exists( 'Shedform_Row_Manager' ) ) {

	/**
	 * Row CRUD manager.
	 */
	class Shedform_Row_Manager {

		/**
		 * Create a new row.
		 *
		 * @param int         $form_id    Form ID.
		 * @param string      $columns    Column layout (e.g. 'full', 'half').
		 * @param int         $sort_order Sort order.
		 * @param string|null $row_label  Optional row label override.
		 * @return int|false Insert ID on success, false on failure.
		 */
		public static function create( int $form_id, string $columns = 'full', int $sort_order = 0, ?string $row_label = null ) {
			global $wpdb;

			$table  = $wpdb->prefix . 'shedform_form_rows';
			$result = $wpdb->insert(
				$table,
				array(
					'form_id'    => $form_id,
					'row_label'  => $row_label,
					'columns'    => $columns,
					'sort_order' => $sort_order,
				),
				array( '%d', '%s', '%s', '%d' )
			);

			if ( false === $result ) {
				return false;
			}

			return (int) $wpdb->insert_id;
		}

		/**
		 * Get all rows for a form ordered by sort_order.
		 *
		 * @param int $form_id Form ID.
		 * @return array List of row data arrays.
		 */
		public static function get_by_form( int $form_id ): array {
			global $wpdb;

			$table   = $wpdb->prefix . 'shedform_form_rows';
			$results = $wpdb->get_results(
				$wpdb->prepare( "SELECT * FROM {$table} WHERE form_id = %d ORDER BY sort_order ASC", $form_id ),
				ARRAY_A
			);

			return $results ?: array();
		}

		/**
		 * Get a single row by ID.
		 *
		 * @param int $row_id Row ID.
		 * @return array|null Row as associative array, or null.
		 */
		public static function get( int $row_id ): ?array {
			global $wpdb;

			$table = $wpdb->prefix . 'shedform_form_rows';
			$row   = $wpdb->get_row(
				$wpdb->prepare( "SELECT * FROM {$table} WHERE id = %d", $row_id ),
				ARRAY_A
			);

			return $row ?: null;
		}

		/**
		 * Update row label.
		 *
		 * @param int         $row_id    Row ID.
		 * @param string|null $row_label New row label (null to clear).
		 * @return bool True on success.
		 */
		public static function update_label( int $row_id, ?string $row_label ): bool {
			global $wpdb;

			$table = $wpdb->prefix . 'shedform_form_rows';

			return (bool) $wpdb->update(
				$table,
				array( 'row_label' => $row_label ),
				array( 'id' => $row_id ),
				array( '%s' ),
				array( '%d' )
			);
		}

		/**
		 * Update row columns.
		 *
		 * @param int    $row_id  Row ID.
		 * @param string $columns New column layout.
		 * @return bool True on success.
		 */
		public static function update_columns( int $row_id, string $columns ): bool {
			global $wpdb;

			$table = $wpdb->prefix . 'shedform_form_rows';

			return (bool) $wpdb->update(
				$table,
				array( 'columns' => $columns ),
				array( 'id' => $row_id ),
				array( '%s' ),
				array( '%d' )
			);
		}

		/**
		 * Update sort order for multiple rows.
		 *
		 * @param array $order Array of row IDs in desired order.
		 * @return void
		 */
		public static function sort( array $order ): void {
			global $wpdb;

			$table = $wpdb->prefix . 'shedform_form_rows';

			foreach ( $order as $sort_index => $row_id ) {
				$wpdb->update(
					$table,
					array( 'sort_order' => (int) $sort_index ),
					array( 'id' => (int) $row_id ),
					array( '%d' ),
					array( '%d' )
				);
			}
		}

		/**
		 * Delete a row and its associated fields.
		 *
		 * @param int $row_id Row ID.
		 * @return bool True on success.
		 */
		public static function delete( int $row_id ): bool {
			global $wpdb;

			$rows_table   = $wpdb->prefix . 'shedform_form_rows';
			$fields_table = $wpdb->prefix . 'shedform_form_fields';

			// Delete fields in this row.
			$wpdb->delete( $fields_table, array( 'row_id' => $row_id ), array( '%d' ) );

			// Delete the row.
			return (bool) $wpdb->delete( $rows_table, array( 'id' => $row_id ), array( '%d' ) );
		}

		/**
		 * Delete all rows for a form.
		 *
		 * @param int $form_id Form ID.
		 * @return bool True on success.
		 */
		public static function delete_by_form( int $form_id ): bool {
			global $wpdb;

			$table = $wpdb->prefix . 'shedform_form_rows';

			return (bool) $wpdb->delete( $table, array( 'form_id' => $form_id ), array( '%d' ) );
		}
	}
}
