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
		 * Returns all error message field definitions (key + translated label).
		 * Single source of truth used by both the admin template and save handler.
		 *
		 * @return array<int, array{key: string, label: string}>
		 */
		public static function get_error_fields(): array {
			return array(
				array( 'key' => 'error_required',        'label' => __( '必須エラー', 'shed-form' ) ),
				array( 'key' => 'error_email',           'label' => __( 'メール形式エラー', 'shed-form' ) ),
				array( 'key' => 'error_email_confirm',   'label' => __( 'メール確認エラー', 'shed-form' ) ),
				array( 'key' => 'error_exclude_carrier', 'label' => __( 'キャリアメールエラー', 'shed-form' ) ),
				array( 'key' => 'error_min_length',      'label' => __( '最小文字数エラー', 'shed-form' ) ),
				array( 'key' => 'error_max_length',      'label' => __( '最大文字数エラー', 'shed-form' ) ),
				array( 'key' => 'error_pattern',         'label' => __( '形式エラー', 'shed-form' ) ),
				array( 'key' => 'error_char_type',       'label' => __( '文字種エラー', 'shed-form' ) ),
				array( 'key' => 'error_tel_type',        'label' => __( '電話番号形式エラー', 'shed-form' ) ),
				array( 'key' => 'error_date_type',       'label' => __( '日付形式エラー', 'shed-form' ) ),
				array( 'key' => 'error_min_value',       'label' => __( '最小値エラー', 'shed-form' ) ),
				array( 'key' => 'error_max_value',       'label' => __( '最大値エラー', 'shed-form' ) ),
				array( 'key' => 'error_min_checked',     'label' => __( '最小チェック数エラー', 'shed-form' ) ),
				array( 'key' => 'error_max_checked',     'label' => __( '最大チェック数エラー', 'shed-form' ) ),
				array( 'key' => 'error_general',         'label' => __( '一般エラー', 'shed-form' ) ),
				array( 'key' => 'error_session',         'label' => __( 'セッションエラー', 'shed-form' ) ),
				array( 'key' => 'error_turnstile',       'label' => __( 'Turnstileエラー', 'shed-form' ) ),
			);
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
				'save_mail_log'          => '1',
				'retention_days'         => '0',
				'notify_no_content'      => '0',
				'form_description'       => '',
				'layout_style'           => 'dl',
				'label_width'            => '30%',
				'form_max_width'         => '',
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
				'error_char_type'        => '{label}の入力形式が正しくありません。',
				'error_tel_type'         => '正しい電話番号を入力してください。',
				'error_date_type'        => '正しい日付を入力してください。',
				'error_email_confirm'    => 'メールアドレスが一致しません。',
				'error_exclude_carrier'  => '携帯キャリアのメールアドレスはご利用いただけません。',
				'error_min_checked'      => '{min}個以上選択してください。',
				'error_max_checked'      => '{max}個以下で選択してください。',
				'error_general'          => '入力内容を確認してください。',
				'error_session'          => 'セッションが切れました。再度入力してください。',
				'turnstile_enabled'      => '0',
				'turnstile_require_keys' => '1',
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
				'spam_threshold_hold'    => '45',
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
				'color_label_bg'         => '',
				'color_label_text'       => '',
				'color_border'           => '',
				'color_required_bg'      => '',
				'color_required_text'    => '',
				'color_optional_bg'      => '',
				'color_optional_text'    => '',
				'custom_css'             => '',
				'gchat_enabled'          => '0',
				'gchat_webhook'          => '',
				'gchat_notify_spam'      => '0',
				'gchat_body'             => '',
				'line_enabled'           => '0',
				'line_channel_token'     => '',
				'line_user_id'           => '',
				'line_notify_spam'       => '0',
				'line_body'              => '',
				'domain_block_enabled'   => '0',
				'domain_block_score'     => '80',
				'domain_block_action'    => 'block',
				'domain_block_list'      => wp_json_encode( array(), JSON_UNESCAPED_UNICODE ),
				'company_block_enabled'  => '0',
				'company_block_score'    => '80',
				'company_block_action'   => 'block',
				'company_block_field_key' => '',
				'company_block_list'     => wp_json_encode( array(), JSON_UNESCAPED_UNICODE ),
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
