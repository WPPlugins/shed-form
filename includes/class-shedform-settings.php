<?php
defined( 'ABSPATH' ) || exit;

// phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching,WordPress.DB.PreparedSQL.InterpolatedNotPrepared,PluginCheck.Security.DirectDB.UnescapedDBParameter -- CRUD for custom shedform_form_settings table; all table names built from $wpdb->prefix, never user-supplied

if ( ! class_exists( 'Shedform_Settings' ) ) {

	/**
	 * Form settings manager with in-memory cache.
	 */
	class Shedform_Settings {

		/** @var array<int, array<string, string>> リクエスト内キャッシュ */
		private static array $cache = [];

		/**
		 * Get a single setting value.
		 * 初回呼び出し時に get_all() で一括取得してキャッシュする。
		 */
		public static function get( int $form_id, string $key, string $default = '' ): string {
			if ( ! isset( self::$cache[ $form_id ] ) ) {
				self::$cache[ $form_id ] = self::get_all( $form_id );
			}
			return self::$cache[ $form_id ][ $key ] ?? $default;
		}

		/**
		 * Get all settings for a form as key=>value array.
		 */
		public static function get_all( int $form_id ): array {
			// キャッシュがあればそのまま返す
			if ( isset( self::$cache[ $form_id ] ) ) {
				return self::$cache[ $form_id ];
			}

			global $wpdb;

			$table = $wpdb->prefix . 'shedform_form_settings';

			$rows = $wpdb->get_results(
				$wpdb->prepare(
					"SELECT setting_key, setting_value FROM {$table} WHERE form_id = %d",
					$form_id
				),
				ARRAY_A
			);

			$settings = array();

			if ( $rows ) {
				foreach ( $rows as $row ) {
					$settings[ $row['setting_key'] ] = $row['setting_value'];
				}
			}

			self::$cache[ $form_id ] = $settings;

			return $settings;
		}

		/**
		 * Insert or update a setting.
		 */
		public static function set( int $form_id, string $key, string $value ): bool {
			global $wpdb;

			$table = $wpdb->prefix . 'shedform_form_settings';

			$existing = $wpdb->get_var(
				$wpdb->prepare(
					"SELECT id FROM {$table} WHERE form_id = %d AND setting_key = %s",
					$form_id,
					$key
				)
			);

			if ( $existing ) {
				$result = (bool) $wpdb->update(
					$table,
					array( 'setting_value' => $value ),
					array( 'id' => $existing ),
					array( '%s' ),
					array( '%d' )
				);
			} else {
				$result = (bool) $wpdb->insert(
					$table,
					array(
						'form_id'       => $form_id,
						'setting_key'   => $key,
						'setting_value' => $value,
					),
					array( '%d', '%s', '%s' )
				);
			}

			// キャッシュを無効化
			self::invalidate( $form_id );

			return $result;
		}

		/**
		 * Delete a single setting.
		 */
		public static function delete( int $form_id, string $key ): bool {
			global $wpdb;

			$table = $wpdb->prefix . 'shedform_form_settings';

			$result = (bool) $wpdb->delete(
				$table,
				array(
					'form_id'     => $form_id,
					'setting_key' => $key,
				),
				array( '%d', '%s' )
			);

			self::invalidate( $form_id );

			return $result;
		}

		/**
		 * Delete all settings for a form.
		 */
		public static function delete_all( int $form_id ): bool {
			global $wpdb;

			$table = $wpdb->prefix . 'shedform_form_settings';

			$result = (bool) $wpdb->delete(
				$table,
				array( 'form_id' => $form_id ),
				array( '%d' )
			);

			self::invalidate( $form_id );

			return $result;
		}

		/**
		 * キャッシュを無効化する。
		 */
		public static function invalidate( int $form_id ): void {
			unset( self::$cache[ $form_id ] );
		}

		/**
		 * Get default settings values.
		 */
		public static function get_defaults(): array {
			return array(
				'admin_mail_enabled'     => '1',
				'reply_mail_enabled'     => '1',
				'admin_email_to'         => get_option( 'admin_email' ),
				'admin_email_cc'         => '',
				'admin_email_bcc'        => '',
				'admin_email_subject'    => '[{site_name}] {shedform_subject}',
				'admin_email_body'       => '{all_fields}',
				'admin_email_from_name'  => '{site_name}',
				'admin_email_from_email' => 'noreply@{domain}',
				'reply_email_subject'    => '【{site_name}】お問い合わせを受け付けました',
				'reply_email_body'       => '{all_fields}',
				'complete_message'       => 'お問い合わせありがとうございます。',
				'save_submission'        => '1',
				'form_description'       => '',
				'layout_style'           => 'table',
				'label_width'            => '30%',
				'required_badge'         => 'badge',
				'optional_badge'         => 'badge',
				'required_text'          => '必須',
				'optional_text'          => '任意',
				'serial_enabled'         => '0',
				'serial_prefix'          => 'FORM',
				'serial_digits'          => '6',
				'serial_current'         => '0',
				'error_required'         => '{label}を入力してください。',
				'error_email'            => '正しいメールアドレスを入力してください。',
				'error_min_length'       => '{min}文字以上で入力してください。',
				'error_max_length'       => '{max}文字以内で入力してください。',
				'error_pattern'          => '{label}の入力形式が正しくありません。',
				'error_min_value'        => '{min}以上の値を入力してください。',
				'error_max_value'        => '{max}以下の値を入力してください。',
				'error_general'          => '入力内容を確認してください。',
				'error_session'          => 'セッションが切れました。再度入力してください。',
				'turnstile_enabled'      => '0',
				'turnstile_position'     => 'before_submit',
				'turnstile_theme'        => 'auto',
				'turnstile_size'         => 'normal',
				'error_turnstile'        => 'セキュリティ検証に失敗しました。ページを再読み込みしてやり直してください。',
				'error_position'         => 'hybrid',
				'btn_confirm'            => '確認画面へ',
				'btn_submit'             => '送信する',
				'btn_back'               => '戻る',
				'spam_enabled'           => '1',
				'rate_limit_enabled'     => '0',
				'rate_limit_count'       => '5',
				'rate_limit_window'      => '3600',
				'spam_threshold_block'   => '60',
				'spam_threshold_hold'    => '30',
				'score_no_japanese'      => '40',
				'score_blocked_phrase'   => '60',
				'score_many_urls'        => '30',
				'score_repeat_ip'        => '50',
				'blocked_phrases'        => wp_json_encode( shedform_get_default_blocked_phrases(), JSON_UNESCAPED_UNICODE ),
				'blocked_ips'            => '',
				'file_save_to_server'    => '0',
				'expiry_enabled'         => '0',
				'expiry_start'           => '',
				'expiry_end'             => '',
				'expiry_before_message'  => 'このフォームはまだ受付を開始していません。',
				'expiry_after_message'   => 'このフォームの受付は終了しました。',
			);
		}

		/**
		 * Set all default settings for a new form.
		 */
		public static function set_defaults( int $form_id ): void {
			$defaults = self::get_defaults();

			foreach ( $defaults as $key => $value ) {
				self::set( $form_id, $key, $value );
			}
		}
	}
}
