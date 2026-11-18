<?php
defined( 'ABSPATH' ) || exit;

if ( ! class_exists( 'Shedform_Admin' ) ) {

	/**
	 * Admin screen controller.
	 */
	class Shedform_Admin {

		/**
		 * Register all admin hooks.
		 */
		public static function init(): void {
			add_action( 'admin_init', array( self::class, 'handle_early_redirects' ) );
			add_action( 'admin_menu', array( self::class, 'add_menus' ) );
			add_action( 'admin_enqueue_scripts', array( self::class, 'enqueue_assets' ) );

			// Ajax handlers (admin only).
			add_action( 'wp_ajax_shedform_save_field', array( self::class, 'ajax_save_field' ) );
			add_action( 'wp_ajax_shedform_delete_field', array( self::class, 'ajax_delete_field' ) );
			add_action( 'wp_ajax_shedform_sort_fields', array( self::class, 'ajax_sort_fields' ) );
			add_action( 'wp_ajax_shedform_save_settings', array( self::class, 'ajax_save_settings' ) );
			add_action( 'wp_ajax_shedform_save_form_title', array( self::class, 'ajax_save_form_title' ) );
			add_action( 'wp_ajax_shedform_clear_input_limit_hit', 'shedform_ajax_clear_input_limit_hit' );
			add_action( 'wp_ajax_shedform_save_mail_settings', array( self::class, 'ajax_save_mail_settings' ) );
			add_action( 'wp_ajax_shedform_add_row', array( self::class, 'ajax_add_row' ) );
			add_action( 'wp_ajax_shedform_delete_row', array( self::class, 'ajax_delete_row' ) );
			add_action( 'wp_ajax_shedform_sort_rows', array( self::class, 'ajax_sort_rows' ) );
			add_action( 'wp_ajax_shedform_update_row_columns', array( self::class, 'ajax_update_row_columns' ) );
			add_action( 'wp_ajax_shedform_update_row_label', array( self::class, 'ajax_update_row_label' ) );
			add_action( 'wp_ajax_shedform_render_preview', array( self::class, 'ajax_render_preview' ) );
			add_action( 'wp_ajax_shedform_update_status', array( self::class, 'ajax_update_status' ) );
			add_action( 'wp_ajax_shedform_add_memo', array( self::class, 'ajax_add_memo' ) );
			add_action( 'wp_ajax_shedform_resend_mail', array( self::class, 'ajax_resend_mail' ) );
			add_action( 'wp_ajax_shedform_restore_submission', array( self::class, 'ajax_restore_submission' ) );
			add_action( 'wp_ajax_shedform_block_ip', array( self::class, 'ajax_block_ip' ) );
			add_action( 'wp_ajax_shedform_delete_submission', array( self::class, 'ajax_delete_submission' ) );
		add_action( 'wp_ajax_shedform_delete_all_submissions', array( self::class, 'ajax_delete_all_submissions' ) );
			add_action( 'wp_ajax_shedform_verify_spam_score', array( self::class, 'ajax_verify_spam_score' ) );
			add_action( 'wp_ajax_shedform_get_default_phrases', array( self::class, 'ajax_get_default_phrases' ) );
			add_action( 'wp_ajax_shedform_download_file', array( self::class, 'ajax_download_file' ) );
			add_action( 'wp_ajax_shedform_fetch_cloud_phrases', array( self::class, 'ajax_fetch_cloud_phrases' ) );
			add_action( 'wp_ajax_shedform_connectivity_test', array( self::class, 'ajax_connectivity_test' ) );
			add_action( 'wp_ajax_shedform_test_gchat', array( self::class, 'ajax_test_gchat' ) );
			add_action( 'wp_ajax_shedform_test_line', array( self::class, 'ajax_test_line' ) );

			// CSV export
			add_action( 'admin_post_shedform_export_csv', array( self::class, 'handle_export_csv' ) );

			// Mail log clear
			add_action( 'admin_post_shedform_clear_mail_logs', array( self::class, 'handle_clear_mail_logs' ) );

			// Nginx 環境での .htaccess 無効警告
			add_action( 'admin_notices', array( self::class, 'notice_nginx_upload_warning' ) );
		}

		/**
		 * Handle redirects before any output.
		 */
		public static function handle_early_redirects(): void {
			if ( ! current_user_can( 'manage_options' ) ) {
				return;
			}

			$page = sanitize_text_field( wp_unslash( $_GET['page'] ?? '' ) ); // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- read-only routing parameter, protected by current_user_can check above

			if ( 'shedform-forms' !== $page ) {
				return;
			}

			// Handle create form.
			if ( isset( $_POST['shedform_action'] ) && 'create_form' === $_POST['shedform_action'] ) {
				check_admin_referer( 'shedform_admin_nonce', 'shedform_nonce' );

				$title   = sanitize_text_field( wp_unslash( $_POST['form_title'] ?? '' ) );
				$form_id = Shedform_Form_Manager::create( $title ?: __( '新しいフォーム', 'shed-form' ) );

				if ( $form_id ) {
					Shedform_Settings::set_defaults( $form_id );
					wp_safe_redirect( admin_url( 'admin.php?page=shedform-forms&action=edit&form_id=' . $form_id ) );
					exit;
				}
			}

			// Handle create sample DL form.
			if ( isset( $_POST['shedform_action'] ) && 'create_sample_dl' === $_POST['shedform_action'] ) {
				check_admin_referer( 'shedform_admin_nonce', 'shedform_nonce' );

				$form_id = self::create_sample_dl_form();
				if ( $form_id ) {
					wp_safe_redirect( admin_url( 'admin.php?page=shedform-forms&action=edit&form_id=' . $form_id ) );
					exit;
				}
			}

			// Handle delete form.
			if ( isset( $_GET['action'] ) && 'delete' === $_GET['action'] && isset( $_GET['form_id'] ) ) {
				$form_id = absint( $_GET['form_id'] );
				check_admin_referer( 'shedform_delete_form_' . $form_id );

				// 「送信履歴も削除する」を選んだときだけ、送信履歴も（項目・メモ・添付ファイルごと）削除する。既定は、残す（従来どおり）。
				if ( isset( $_GET['delete_submissions'] ) && '1' === sanitize_text_field( wp_unslash( $_GET['delete_submissions'] ) ) ) {
					shedform_delete_all_submissions_of_form( $form_id );
				}
				Shedform_Form_Manager::delete( $form_id );
				wp_safe_redirect( admin_url( 'admin.php?page=shedform-forms' ) );
				exit;
			}

			// Handle duplicate form.
			if ( isset( $_GET['action'] ) && 'duplicate' === $_GET['action'] && isset( $_GET['form_id'] ) ) {
				$form_id = absint( $_GET['form_id'] );
				check_admin_referer( 'shedform_duplicate_form_' . $form_id );

				$new_form_id = Shedform_Form_Manager::duplicate( $form_id );
				if ( $new_form_id ) {
					wp_safe_redirect( admin_url( 'admin.php?page=shedform-forms&action=edit&form_id=' . $new_form_id . '&duplicated=1' ) );
				} else {
					wp_safe_redirect( admin_url( 'admin.php?page=shedform-forms' ) );
				}
				exit;
			}
		}

		/**
		 * Register admin menus.
		 */
		public static function add_menus(): void {
			add_menu_page(
				__( 'Shed Form', 'shed-form' ),
				__( 'Shed Form', 'shed-form' ),
				'manage_options',
				'shedform-forms',
				array( self::class, 'page_form_list' ),
				'dashicons-feedback',
				30
			);

			add_submenu_page(
				'shedform-forms',
				__( 'フォーム一覧', 'shed-form' ),
				__( 'フォーム一覧', 'shed-form' ),
				'manage_options',
				'shedform-forms',
				array( self::class, 'page_form_list' )
			);

			add_submenu_page(
				'shedform-forms',
				__( '送信履歴', 'shed-form' ),
				__( '送信履歴', 'shed-form' ),
				'manage_options',
				'shedform-submissions',
				array( self::class, 'page_submissions' )
			);

			add_submenu_page(
				'shedform-forms',
				__( 'メール送信履歴', 'shed-form' ),
				__( 'メール送信履歴', 'shed-form' ),
				'manage_options',
				'shedform-mail-logs',
				array( self::class, 'page_mail_logs' )
			);

			add_submenu_page(
				'shedform-forms',
				__( '設定', 'shed-form' ),
				__( '設定', 'shed-form' ),
				'manage_options',
				'shedform-settings',
				array( self::class, 'page_settings' )
			);

		}

		/**
		 * Enqueue admin CSS/JS on plugin pages only.
		 *
		 * @param string $hook Current admin page hook suffix.
		 */
		public static function enqueue_assets( string $hook ): void {
			if ( false === strpos( $hook, 'shedform-forms' )
				&& false === strpos( $hook, 'shedform-settings' )
				&& false === strpos( $hook, 'shedform-form-edit' )
				&& false === strpos( $hook, 'shedform-submissions' )
				&& false === strpos( $hook, 'shedform-mail-logs' )
			) {
				return;
			}

			wp_enqueue_script( 'sortablejs', SHEDFORM_URL . 'assets/js/Sortable.min.js', array(), '1.15.7', true );

			$admin_css_ver = SHEDFORM_VERSION . '.' . filemtime( SHEDFORM_DIR . 'assets/css/shedform-admin.css' );
			$admin_js_ver  = SHEDFORM_VERSION . '.' . filemtime( SHEDFORM_DIR . 'assets/js/shedform-admin.js' );
			wp_enqueue_style( 'shedform-admin', SHEDFORM_URL . 'assets/css/shedform-admin.css', array(), $admin_css_ver );
			wp_enqueue_script( 'shedform-admin', SHEDFORM_URL . 'assets/js/shedform-admin.js', array( 'sortablejs' ), $admin_js_ver, true );
			wp_localize_script( 'shedform-admin', 'shedformAdmin', array(
				'ajax_url'  => admin_url( 'admin-ajax.php' ),
				'admin_url' => admin_url( 'admin.php' ),
				'nonce'     => wp_create_nonce( 'shedform_admin_nonce' ),
				'condition_trigger_types' => shedform_filter_condition_trigger_types( array( 'select', 'radio', 'checkbox' ) ),
				'i18n'     => array(
					'confirm_delete'       => __( 'このフィールドを削除しますか？', 'shed-form' ),
					'confirm_delete_form'  => __( 'このフォームを削除しますか？', 'shed-form' ),
					'confirm_delete_row'   => __( 'この行と含まれるフィールドを削除しますか？', 'shed-form' ),
					'column_overflow'      => __( 'フィールド数が列数を超えています。先にフィールドを移動または削除してください。', 'shed-form' ),
					'saved'                => __( '保存しました。', 'shed-form' ),
					'title_saving'         => __( '保存中...', 'shed-form' ),
					'title_saved'          => __( '✓ タイトルを保存しました', 'shed-form' ),
					'title_dirty'          => __( '未保存の変更があります。「タイトルを保存」を押すと確定します。', 'shed-form' ),
					'title_error'          => __( '✗ タイトルを保存できませんでした', 'shed-form' ),
					'title_empty'          => __( 'タイトルを入力してください。', 'shed-form' ),
					'error'                => __( 'エラーが発生しました。', 'shed-form' ),
					'confirm_resend'       => __( 'このメールを再送信しますか？', 'shed-form' ),
					'ajax_test_checking'   => __( '確認中...', 'shed-form' ),
					'ajax_test_ok'         => __( '✅ AJAX 通信 OK', 'shed-form' ),
					'ajax_test_timeout'    => __( '❌ タイムアウト（admin-ajax.php に到達できません）', 'shed-form' ),
					'ajax_test_blocked'    => __( '❌ HTTP {status}（admin-ajax.php がブロックされています）', 'shed-form' ),
					'ajax_test_error'      => __( '❌ 通信エラー（admin-ajax.php がブロックされている可能性があります）', 'shed-form' ),
					'gchat_test_sending'   => __( '送信中...', 'shed-form' ),
				'line_test_sending'    => __( '送信中...', 'shed-form' ),
					'saving'               => __( '保存中...', 'shed-form' ),
				),
			) );

			if ( false !== strpos( $hook, 'shedform-mail-logs' ) ) {
				wp_add_inline_script(
					'shedform-admin',
					'(function(){' .
					'document.querySelectorAll(\'.shedform-resend-mail-btn\').forEach(function(btn){' .
					'btn.addEventListener(\'click\',function(){' .
					'if(!confirm(shedformAdmin.i18n.confirm_resend))return;' .
					'var logId=this.getAttribute(\'data-log-id\');' .
					'var fd=new URLSearchParams();' .
					'fd.append(\'action\',\'shedform_resend_mail\');' .
					'fd.append(\'nonce\',shedformAdmin.nonce);' .
					'fd.append(\'log_id\',logId);' .
					'fetch(shedformAdmin.ajax_url,{method:\'POST\',body:fd})' .
					'.then(function(r){return r.json();})' .
					'.then(function(j){alert(j.success?j.data:(j.data||shedformAdmin.i18n.error));if(j.success)window.location.reload();});' .
					'});});' .
					'})();'
				);
			}
		}

		/**
		 * Form list page (also routes to edit / delete).
		 */
		public static function page_form_list(): void {
			if ( ! current_user_can( 'manage_options' ) ) {
				wp_die( esc_html__( '権限がありません。', 'shed-form' ) );
			}

			// Handle edit form.
			// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- read-only routing, protected by current_user_can check
			if ( isset( $_GET['action'] ) && 'edit' === $_GET['action'] && isset( $_GET['form_id'] ) ) {
				self::page_form_edit();
				return;
			}

			// Default: show list.
			$forms = Shedform_Form_Manager::get_all();
			foreach ( $forms as &$f ) {
				$f['expiry_enabled'] = Shedform_Settings::get( (int) $f['id'], 'expiry_enabled', '0' );
				$f['expiry_start']   = Shedform_Settings::get( (int) $f['id'], 'expiry_start', '' );
				$f['expiry_end']     = Shedform_Settings::get( (int) $f['id'], 'expiry_end', '' );
			}
			unset( $f );
			include SHEDFORM_DIR . 'templates/admin/page-form-list.php';
		}

		/**
		 * Form edit page.
		 */
		private static function page_form_edit(): void {
			$form_id = absint( $_GET['form_id'] ?? 0 ); // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- read-only admin GET parameter, protected by current_user_can check
			$form    = Shedform_Form_Manager::get( $form_id );

			if ( ! $form ) {
				wp_die( esc_html__( 'フォームが見つかりません。', 'shed-form' ) );
			}

			$fields     = Shedform_Field_Manager::get_by_form( $form_id );
			$rows       = Shedform_Row_Manager::get_by_form( $form_id );
			$settings   = Shedform_Settings::get_all( $form_id );
			$active_tab = sanitize_text_field( wp_unslash( $_GET['tab'] ?? 'fields' ) ); // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- read-only tab parameter, protected by current_user_can check

			// Define field types for the modal.
			$field_types = array(
				'text'     => __( 'テキスト', 'shed-form' ),
				'textarea' => __( 'テキストエリア', 'shed-form' ),
				'email'    => __( 'メールアドレス', 'shed-form' ),
				'tel'      => __( '電話番号', 'shed-form' ),
				'number'   => __( '数値', 'shed-form' ),
				'select'   => __( 'セレクトボックス', 'shed-form' ),
				'radio'    => __( 'ラジオボタン', 'shed-form' ),
				'checkbox' => __( 'チェックボックス', 'shed-form' ),
				'consent'  => __( '同意チェックボックス', 'shed-form' ),
				'date'     => __( '日付', 'shed-form' ),
				'file'     => __( 'ファイル添付', 'shed-form' ),
			'hidden'   => __( '隠し項目', 'shed-form' ),
			);
			// 拡張がフィールドの種類を足せる（本体の種類は変えられない）
			$field_types = shedform_filter_field_types( $field_types );

			$preview_url = add_query_arg( array(
				'shedform_preview' => '1',
				'form_id'     => $form_id,
				'nonce'       => wp_create_nonce( 'shedform_preview_' . $form_id ),
			), home_url( '/' ) );

			// フィールドを行順（row sort_order → col_index）にソート
			$row_order = array();
			foreach ( $rows as $i => $row ) {
				$row_order[ (int) $row['id'] ] = $i;
			}
			$sorted_fields = $fields;
			usort( $sorted_fields, function ( $a, $b ) use ( $row_order ) {
				$a_row = $row_order[ (int) ( $a['row_id'] ?? 0 ) ] ?? 9999;
				$b_row = $row_order[ (int) ( $b['row_id'] ?? 0 ) ] ?? 9999;
				if ( $a_row !== $b_row ) {
					return $a_row - $b_row;
				}
				return ( (int) ( $a['col_index'] ?? 0 ) ) - ( (int) ( $b['col_index'] ?? 0 ) );
			} );

			$field_vars = array_map( function ( $f ) {
				return array(
					'key'   => $f['field_key'],
					'label' => $f['label'],
				);
			}, $sorted_fields );

		wp_add_inline_script( 'shedform-admin', 'var shedformPreview = ' . wp_json_encode( array(
				'formId'     => $form_id,
				'previewUrl' => $preview_url,
				'fields'     => $field_vars,
				'activeTab'  => $active_tab,
				'siteName'   => get_bloginfo( 'name' ),
				'siteUrl'    => home_url(),
			) ) . ';', 'before' );

			include SHEDFORM_DIR . 'templates/admin/page-form-edit.php';
		}

		/**
		 * Settings page.
		 */
		public static function page_settings(): void {
			if ( ! current_user_can( 'manage_options' ) ) {
				wp_die( esc_html__( '権限がありません。', 'shed-form' ) );
			}

			$notice = null;
			if ( isset( $_POST['shedform_nonce'] )
				&& wp_verify_nonce( sanitize_text_field( wp_unslash( $_POST['shedform_nonce'] ) ), 'shedform_global_settings' )
			) {
				update_option( 'shedform_default_from_name', sanitize_text_field( wp_unslash( $_POST['shedform_default_from_name'] ?? '' ) ) );
				update_option( 'shedform_default_from_email', sanitize_email( wp_unslash( $_POST['shedform_default_from_email'] ?? '' ) ) );
				update_option( 'shedform_show_credit', isset( $_POST['shedform_show_credit'] ) ? '1' : '0' );
				// メール送信履歴の保持期間（日。0 = 無期限）。変えたときは、最初の削除まで 1 時間の猶予をおく。
				$mail_days = shedform_sanitize_retention_days( intval( wp_unslash( $_POST['shedform_mail_log_retention_days'] ?? 0 ) ) );
				if ( $mail_days !== shedform_sanitize_retention_days( get_option( 'shedform_mail_log_retention_days', '0' ) ) ) {
					update_option( 'shedform_mail_log_retention_armed_at', time() + HOUR_IN_SECONDS, false );
				}
				update_option( 'shedform_mail_log_retention_days', (string) $mail_days );
				$notice = __( '設定を保存しました。', 'shed-form' );
			}

			include SHEDFORM_DIR . 'templates/admin/page-settings.php';
		}

		/**
		 * Mail logs page.
		 */
		public static function page_mail_logs(): void {
			if ( ! current_user_can( 'manage_options' ) ) {
				wp_die( esc_html__( '権限がありません。', 'shed-form' ) );
			}

			include SHEDFORM_DIR . 'templates/admin/page-mail-logs.php';
		}

		/* =========================================================
		 * Ajax handlers
		 * ========================================================= */

		/**
		 * Save (create or update) a single field.
		 */
		public static function ajax_save_field(): void {
			check_ajax_referer( 'shedform_admin_nonce', 'nonce' );

			if ( ! current_user_can( 'manage_options' ) ) {
				wp_send_json_error( __( '権限がありません。', 'shed-form' ), 403 );
			}

			$form_id  = absint( $_POST['form_id'] ?? 0 );
			$field_id = absint( $_POST['field_id'] ?? 0 );

			// Sanitize scalar values.
			$field_key   = sanitize_key( wp_unslash( $_POST['field_key'] ?? '' ) );
			$field_type  = sanitize_text_field( wp_unslash( $_POST['field_type'] ?? 'text' ) );
			$label       = sanitize_text_field( wp_unslash( $_POST['label'] ?? '' ) );
			$placeholder = sanitize_text_field( wp_unslash( $_POST['placeholder'] ?? '' ) );
			$required    = absint( $_POST['required'] ?? 0 );
			$sort_order  = absint( $_POST['sort_order'] ?? 0 );
			$row_id      = absint( $_POST['row_id'] ?? 0 );
			$col_index   = absint( $_POST['col_index'] ?? 0 );

			// フィールドのキー: 内部で使う名前は使えない。同じフォームの中で、重複もさせない。
			if ( '' !== $field_key ) {
				if ( shedform_is_reserved_field_key( $field_key ) ) {
					wp_send_json_error( __( 'このフィールドキーは、Shed Form が内部で使う名前のため、使えません。別のキーにしてください。', 'shed-form' ) );
				}
				foreach ( Shedform_Field_Manager::get_by_form( $form_id ) as $existing_field ) {
					if ( (string) $existing_field['field_key'] === $field_key && (int) $existing_field['id'] !== $field_id ) {
						wp_send_json_error( __( 'このフィールドキーは、このフォームですでに使われています。別のキーにしてください。', 'shed-form' ) );
					}
				}
			}

			// options: sanitize_text_field を再帰適用（ラベル・値はプレーンテキスト）
			$options_raw = isset( $_POST['options'] ) ? sanitize_text_field( wp_unslash( $_POST['options'] ) ) : null;
			if ( $options_raw !== null && $options_raw !== '' ) {
				$options_dec = json_decode( $options_raw, true );
				if ( null === $options_dec ) {
					wp_send_json_error( __( 'options の JSON が不正です。', 'shed-form' ) );
				}
				$options = wp_json_encode( shedform_sanitize_json_value( $options_dec ) );
			} else {
				$options = $options_raw;
			}

			// validation: 構造チェック + キーホワイトリスト + 値サニタイズ
			$validation_raw = isset( $_POST['validation'] ) ? wp_unslash( $_POST['validation'] ) : null; // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- JSON decoded below; each value sanitized per-key
			if ( $validation_raw !== null && $validation_raw !== '' ) {
				$validation_dec = json_decode( $validation_raw, true );
				if ( null === $validation_dec || ! is_array( $validation_dec ) ) {
					wp_send_json_error( __( 'validation の JSON が不正です。', 'shed-form' ) );
				}
				// 'value' は JS/デモビルダーが使うキー名。validator も $rule_def['value'] で参照する。
				$allowed_v_keys   = array( 'rule', 'value', 'message' );
				$validation_clean = array();
				foreach ( $validation_dec as $v_item ) {
					if ( ! is_array( $v_item ) ) {
						continue;
					}
					foreach ( array_keys( $v_item ) as $k ) {
						if ( ! in_array( $k, $allowed_v_keys, true ) ) {
							wp_send_json_error( __( 'validation に不正なキーが含まれています。', 'shed-form' ) );
						}
					}
					$clean_item = array();
					if ( isset( $v_item['rule'] ) ) {
						$clean_item['rule'] = sanitize_key( (string) $v_item['rule'] );
					}
					if ( isset( $v_item['message'] ) ) {
						$clean_item['message'] = sanitize_text_field( (string) $v_item['message'] );
					}
					if ( array_key_exists( 'value', $v_item ) ) {
						$rule = $clean_item['rule'] ?? '';
						if ( 'pattern' === $rule ) {
							// 正規表現値: sanitize_text_field は < > を除去するため使用不可。検証のみ行う
							if ( ! shedform_validate_regex_phrase( (string) $v_item['value'] ) ) {
								wp_send_json_error( __( '正規表現パターンが不正です。', 'shed-form' ) );
							}
							$clean_item['value'] = (string) $v_item['value'];
						} else {
							$clean_item['value'] = sanitize_text_field( (string) $v_item['value'] );
						}
					}
					$validation_clean[] = $clean_item;
				}
				$validation = wp_json_encode( $validation_clean );
			} else {
				$validation = $validation_raw;
			}

			// extras: 構造チェック + キー名パターン（英数字アンダースコアのみ許可）+ 値サニタイズ
			$extras_raw = isset( $_POST['extras'] ) ? wp_unslash( $_POST['extras'] ) : null; // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- JSON decoded below; each value sanitized per-key
			if ( $extras_raw !== null && $extras_raw !== '' ) {
				$extras_dec = json_decode( $extras_raw, true );
				if ( null === $extras_dec || ! is_array( $extras_dec ) ) {
					wp_send_json_error( __( 'extras の JSON が不正です。', 'shed-form' ) );
				}
				$extras_clean = array();
				foreach ( (array) $extras_dec as $ek => $ev ) {
					$ek = (string) $ek;
					if ( ! preg_match( '/^[a-zA-Z_][a-zA-Z0-9_]*$/', $ek ) ) {
						wp_send_json_error( __( 'extras に不正なキーが含まれています。', 'shed-form' ) );
					}

					if ( 'conditions' === $ek && is_array( $ev ) ) {
						// 条件分岐ルール配列: 各要素を個別サニタイズ
						$clean_conds = array();
						foreach ( $ev as $cond ) {
							if ( ! is_array( $cond ) ) {
								continue;
							}
							$action = sanitize_key( $cond['action'] ?? 'show' );
							if ( ! in_array( $action, array( 'show', 'hide' ), true ) ) {
								$action = 'show';
							}
							$targets = array_values( array_filter(
								array_map( 'sanitize_key', (array) ( $cond['targets'] ?? array() ) )
							) );
							$trigger_value = sanitize_text_field( (string) ( $cond['trigger_value'] ?? '' ) );
							if ( empty( $targets ) ) {
								continue;
							}
							$clean_cond = array(
								'trigger_value' => $trigger_value,
								'action'        => $action,
								'targets'       => $targets,
							);
							// 拡張が、条件の行に項目（演算子など）を足せる（本体の項目は変えられない）。検証は拡張の責任。
							$filtered_cond = apply_filters( 'shedform_sanitize_condition', $clean_cond, $cond );
							$final_cond   = is_array( $filtered_cond ) ? $clean_cond + $filtered_cond : $clean_cond;
							// 値が空の行は、拡張が演算子（空かどうか、など）を付けた場合だけ保存する
							if ( '' === $trigger_value && empty( $final_cond['op'] ) ) {
								continue;
							}
							$clean_conds[] = $final_cond;
						}
						$extras_clean[ $ek ] = $clean_conds;
					} elseif ( 'url_param' === $ek ) {
						// URL パラメーター名: 英数字・ハイフン・アンダースコアのみ（それ以外は保存しない）
						$shedform_up = sanitize_text_field( (string) $ev );
						if ( preg_match( '/^[A-Za-z0-9_\-]{1,64}$/', $shedform_up ) ) {
							$extras_clean[ $ek ] = $shedform_up;
						}
					} elseif ( null !== ( $shedform_custom_extra = apply_filters( 'shedform_sanitize_extra', null, $ek, $ev, $field_type ) ) ) {
						// 拡張が、自分のキーを検証して返した値（本体は、そのまま保存する）
						$extras_clean[ $ek ] = $shedform_custom_extra;
					} elseif ( 'zipcode_targets' === $ek && is_array( $ev ) ) {
						// 郵便番号ターゲット: 値はフィールドキー
						$clean_zip = array();
						foreach ( $ev as $zk => $zv ) {
							$clean_zip[ sanitize_key( $zk ) ] = sanitize_key( $zv );
						}
						$extras_clean[ $ek ] = $clean_zip;
					} elseif ( str_ends_with( $ek, '_url' ) ) {
						$extras_clean[ $ek ] = esc_url_raw( (string) $ev );
					} else {
						$extras_clean[ $ek ] = sanitize_text_field( (string) $ev );
					}
				}
				$extras = wp_json_encode( $extras_clean );
			} else {
				$extras = $extras_raw;
			}

			$data = array(
				'field_key'   => $field_key,
				'field_type'  => $field_type,
				'label'       => $label,
				'placeholder' => $placeholder,
				'required'    => $required,
				'options'     => $options,
				'validation'  => $validation,
				'extras'      => $extras,
				'sort_order'  => $sort_order,
				'row_id'      => $row_id > 0 ? $row_id : null,
				'col_index'   => $col_index,
			);

			if ( $field_id > 0 ) {
				// Update existing field.
				Shedform_Field_Manager::update( $field_id, $data );
			} else {
				// Create new field.
				if ( '' === $field_key ) {
					$data['field_key'] = Shedform_Field_Manager::generate_field_key( $form_id );
				}
				$field_id = Shedform_Field_Manager::create( $form_id, $data );

				if ( false === $field_id ) {
					wp_send_json_error( __( 'フィールドの作成に失敗しました。', 'shed-form' ) );
				}
			}

			$field = Shedform_Field_Manager::get( $field_id );
			wp_send_json_success( $field );
		}

		/**
		 * Delete a single field.
		 */
		public static function ajax_delete_field(): void {
			check_ajax_referer( 'shedform_admin_nonce', 'nonce' );

			if ( ! current_user_can( 'manage_options' ) ) {
				wp_send_json_error( __( '権限がありません。', 'shed-form' ), 403 );
			}

			$field_id = absint( $_POST['field_id'] ?? 0 );
			Shedform_Field_Manager::delete( $field_id );

			wp_send_json_success();
		}

		/**
		 * Update field sort order.
		 */
		public static function ajax_sort_fields(): void {
			check_ajax_referer( 'shedform_admin_nonce', 'nonce' );

			if ( ! current_user_can( 'manage_options' ) ) {
				wp_send_json_error( __( '権限がありません。', 'shed-form' ), 403 );
			}

			$order = array_map( 'absint', (array) ( $_POST['order'] ?? array() ) );
			Shedform_Field_Manager::update_sort_order( $order );

			wp_send_json_success();
		}

		/**
		 * Save the form title only (inline editor at the top of the form edit screen).
		 */
		public static function ajax_save_form_title(): void {
			check_ajax_referer( 'shedform_admin_nonce', 'nonce' );

			if ( ! current_user_can( 'manage_options' ) ) {
				wp_send_json_error( __( '権限がありません。', 'shed-form' ), 403 );
			}

			$form_id = absint( $_POST['form_id'] ?? 0 );
			$form    = $form_id > 0 ? Shedform_Form_Manager::get( $form_id ) : null;
			if ( ! $form ) {
				wp_send_json_error( __( 'フォームが見つかりません。', 'shed-form' ), 404 );
			}

			$title = trim( sanitize_text_field( wp_unslash( $_POST['title'] ?? '' ) ) );
			if ( '' === $title ) {
				wp_send_json_error( __( 'タイトルを入力してください。', 'shed-form' ) );
			}
			if ( mb_strlen( $title ) > 200 ) {
				wp_send_json_error( __( 'タイトルは200文字以内で入力してください。', 'shed-form' ) );
			}

			// 変更がないときは、更新せずに成功として返す
			if ( $title !== (string) $form['title'] && ! Shedform_Form_Manager::update( $form_id, array( 'title' => $title ) ) ) {
				wp_send_json_error( __( 'タイトルを保存できませんでした。', 'shed-form' ) );
			}

			wp_send_json_success( array( 'title' => $title ) );
		}

		/**
		 * Save form general settings.
		 */
		public static function ajax_save_settings(): void {
			check_ajax_referer( 'shedform_admin_nonce', 'nonce' );

			if ( ! current_user_can( 'manage_options' ) ) {
				wp_send_json_error( __( '権限がありません。', 'shed-form' ), 403 );
			}

			$form_id  = absint( $_POST['form_id'] ?? 0 );
			$settings = wp_unslash( $_POST['settings'] ?? array() ); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- array values sanitized per-key in the loops below

			// Update form title and status.
			if ( isset( $settings['title'] ) ) {
				Shedform_Form_Manager::update( $form_id, array(
					'title' => sanitize_text_field( $settings['title'] ),
				) );
			}
			if ( isset( $settings['form_status'] ) ) {
				Shedform_Form_Manager::update( $form_id, array(
					'status' => absint( $settings['form_status'] ) === 1 ? 1 : 0,
				) );
			}

			// HTML settings (sanitize with wp_kses_post).
			$html_keys = array( 'complete_message', 'form_description', 'expiry_before_message', 'expiry_after_message' );
			foreach ( $html_keys as $key ) {
				if ( isset( $settings[ $key ] ) ) {
					Shedform_Settings::set( $form_id, $key, wp_kses_post( $settings[ $key ] ) );
				}
			}

			// Single-line settings (sanitize with sanitize_text_field).
			$text_keys = array(
				'save_submission', 'save_mail_log', 'notify_no_content', 'file_save_to_server',
				'form_max_width',
			'expiry_enabled', 'expiry_start', 'expiry_end',
				'serial_enabled', 'serial_prefix', 'serial_digits',
				'layout_style', 'label_width',
				'required_badge', 'optional_badge', 'required_text', 'optional_text',
				'btn_confirm', 'btn_submit', 'btn_back',
				'turnstile_enabled', 'turnstile_require_keys', 'turnstile_position', 'turnstile_theme', 'turnstile_size',
				'spam_enabled',
				'rate_limit_enabled', 'rate_limit_count', 'rate_limit_window',
				'spam_threshold_block', 'spam_threshold_hold',
				'score_no_japanese', 'score_blocked_phrase', 'score_many_urls', 'score_repeat_ip',
				'domain_block_enabled', 'domain_block_score', 'domain_block_action',
				'company_block_enabled', 'company_block_score', 'company_block_action', 'company_block_field_key',
			);
			foreach ( $text_keys as $key ) {
				if ( isset( $settings[ $key ] ) ) {
					Shedform_Settings::set( $form_id, $key, sanitize_text_field( $settings[ $key ] ) );
				}
			}

			// 拡張（アドオン）の設定キー。拡張が、フィルターで、自分のキーを登録すると、フォーム編集画面の保存で、保存される（1 行のテキストとして）。
			$extra_keys = apply_filters( 'shedform_setting_keys', array(), $form_id );
			if ( is_array( $extra_keys ) ) {
				foreach ( $extra_keys as $extra_key ) {
					$extra_key = is_string( $extra_key ) ? sanitize_key( $extra_key ) : '';
					if ( '' !== $extra_key && isset( $settings[ $extra_key ] ) && is_scalar( $settings[ $extra_key ] ) ) {
						Shedform_Settings::set( $form_id, $extra_key, sanitize_text_field( (string) $settings[ $extra_key ] ) );
					}
				}
			}

			// 送信履歴の保持期間（日。0 = 無期限）。変えたときは、最初の削除まで 1 時間の猶予をおく（取り消せるように）。
			if ( isset( $settings['retention_days'] ) ) {
				$new_days = shedform_sanitize_retention_days( $settings['retention_days'] );
				if ( $new_days !== shedform_retention_days( $form_id ) ) {
					Shedform_Settings::set( $form_id, 'retention_armed_at', (string) ( time() + HOUR_IN_SECONDS ) );
				}
				Shedform_Settings::set( $form_id, 'retention_days', (string) $new_days );
			}

			// 受付番号スタート位置（UI は「次の受付番号 N」で受け取り、内部は「発番済み N-1」で保存）
			if ( isset( $settings['serial_next'] ) ) {
				$serial_next = max( 1, absint( $settings['serial_next'] ) );
				Shedform_Settings::set( $form_id, 'serial_current', (string) ( $serial_next - 1 ) );
			}

			// Error message settings.
			foreach ( array_column( Shedform_Settings::get_error_fields(), 'key' ) as $key ) {
				if ( isset( $settings[ $key ] ) ) {
					Shedform_Settings::set( $form_id, $key, sanitize_text_field( $settings[ $key ] ) );
				}
			}

			// Blocked IPs (plain textarea).
			if ( isset( $settings['blocked_ips'] ) ) {
				Shedform_Settings::set( $form_id, 'blocked_ips', sanitize_textarea_field( $settings['blocked_ips'] ) );
			}

			// Blocked phrases: accept full JSON with type/section/score.
			if ( isset( $settings['blocked_phrases'] ) ) {
				$raw = $settings['blocked_phrases']; // already unslashed at line 516
				$arr = json_decode( $raw, true );

				if ( is_array( $arr ) ) {
					$clean = array();
					foreach ( $arr as $item ) {
						if ( ! is_array( $item ) || empty( $item['phrase'] ) ) {
							continue;
						}

						$type = sanitize_text_field( $item['type'] ?? 'exact' );

						// 正規表現バリデーション
						if ( 'regex' === $type && ! shedform_validate_regex_phrase( $item['phrase'] ) ) {
							wp_send_json_error( __( '正規表現パターンが不正です: ', 'shed-form' ) . sanitize_text_field( $item['phrase'] ) );
						}

						$clean[] = array(
							'phrase'  => sanitize_text_field( $item['phrase'] ),
							'type'    => $type,
							'score'   => absint( $item['score'] ?? 60 ),
							'section' => sanitize_key( $item['section'] ?? 'any' ),
							'enabled' => ! empty( $item['enabled'] ),
						);
					}
					Shedform_Settings::set( $form_id, 'blocked_phrases', wp_json_encode( $clean, JSON_UNESCAPED_UNICODE ) );
				}
			}

		// Domain block list (newline-separated textarea → JSON array).
			if ( isset( $settings['domain_block_list'] ) ) {
				$lines = array_filter( array_map( 'trim', explode( "\n", $settings['domain_block_list'] ) ) );
				$clean = array_values( array_map( 'sanitize_text_field', $lines ) );
				Shedform_Settings::set( $form_id, 'domain_block_list', wp_json_encode( $clean, JSON_UNESCAPED_UNICODE ) );
			}

			// Company block list (newline-separated textarea → JSON array).
			if ( isset( $settings['company_block_list'] ) ) {
				$lines = array_filter( array_map( 'trim', explode( "\n", $settings['company_block_list'] ) ) );
				$clean = array_values( array_map( 'sanitize_text_field', $lines ) );
				Shedform_Settings::set( $form_id, 'company_block_list', wp_json_encode( $clean, JSON_UNESCAPED_UNICODE ) );
			}

			// Color settings.
		$color_keys = array( 'color_label_bg', 'color_label_text', 'color_border', 'color_required_bg', 'color_required_text', 'color_optional_bg', 'color_optional_text' );
		foreach ( $color_keys as $key ) {
			if ( isset( $settings[ $key ] ) ) {
				$sanitized = sanitize_hex_color( $settings[ $key ] );
				Shedform_Settings::set( $form_id, $key, null !== $sanitized ? $sanitized : '' );
			}
		}

		// Custom CSS.
		if ( isset( $settings['custom_css'] ) ) {
			$safe_css = str_replace( '</style>', '<\/style>', wp_strip_all_tags( $settings['custom_css'] ) );
			Shedform_Settings::set( $form_id, 'custom_css', $safe_css );
		}

			wp_send_json_success();
		}

		/**
		 * Save mail-related settings.
		 */
		public static function ajax_save_mail_settings(): void {
			check_ajax_referer( 'shedform_admin_nonce', 'nonce' );

			if ( ! current_user_can( 'manage_options' ) ) {
				wp_send_json_error( __( '権限がありません。', 'shed-form' ), 403 );
			}

			$form_id = absint( $_POST['form_id'] ?? 0 );
			$mail    = wp_unslash( $_POST['mail'] ?? array() ); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- array values sanitized per-key in the loops below

			// 送信先 To: 実メールアドレスのみ想定（sanitize_email）
			if ( isset( $mail['admin_email_to'] ) ) {
				Shedform_Settings::set( $form_id, 'admin_email_to', sanitize_email( $mail['admin_email_to'] ) );
			}

			// 差出人メールアドレス: {domain} などのテンプレート変数を許容するため sanitize_text_field
			// 実際のメール検証・sanitize_email は送信時（get_from_header）で実施している
			if ( isset( $mail['admin_email_from_email'] ) ) {
				Shedform_Settings::set( $form_id, 'admin_email_from_email', sanitize_text_field( $mail['admin_email_from_email'] ) );
			}

			// Reply-To: {shedform_email} 等のテンプレート変数を許容するため sanitize_text_field
			// 実際の is_email() 検証は送信時（send_admin_notification / send_auto_reply）で実施している
			$reply_to_keys = array( 'admin_email_reply_to', 'reply_email_reply_to' );
			foreach ( $reply_to_keys as $key ) {
				if ( isset( $mail[ $key ] ) ) {
					Shedform_Settings::set( $form_id, $key, sanitize_text_field( $mail[ $key ] ) );
				}
			}

			// Comma-separated email fields (sanitize_text_field).
			$csv_keys = array( 'admin_email_cc', 'admin_email_bcc', 'reply_email_cc', 'reply_email_bcc' );
			foreach ( $csv_keys as $key ) {
				if ( isset( $mail[ $key ] ) ) {
					Shedform_Settings::set( $form_id, $key, sanitize_text_field( $mail[ $key ] ) );
				}
			}

			// Subject / name fields (sanitize_text_field).
			$text_keys = array( 'admin_email_subject', 'admin_email_from_name', 'reply_email_subject', 'reply_email_to' );
			foreach ( $text_keys as $key ) {
				if ( isset( $mail[ $key ] ) ) {
					Shedform_Settings::set( $form_id, $key, sanitize_text_field( $mail[ $key ] ) );
				}
			}

			// Body templates (sanitize_textarea_field).
			$body_keys = array( 'admin_email_body', 'reply_email_body' );
			foreach ( $body_keys as $key ) {
				if ( isset( $mail[ $key ] ) ) {
					Shedform_Settings::set( $form_id, $key, sanitize_textarea_field( $mail[ $key ] ) );
				}
			}

			// Mail toggle ON/OFF (0 or 1).
			$toggle_keys = array( 'admin_mail_enabled', 'reply_mail_enabled', 'gchat_enabled', 'gchat_notify_spam', 'line_enabled', 'line_notify_spam' );
			foreach ( $toggle_keys as $key ) {
				if ( isset( $mail[ $key ] ) ) {
					Shedform_Settings::set( $form_id, $key, $mail[ $key ] === '1' ? '1' : '0' );
				}
			}

			// Google Chat Webhook URL.
			if ( isset( $mail['gchat_webhook'] ) ) {
				Shedform_Settings::set( $form_id, 'gchat_webhook', esc_url_raw( $mail['gchat_webhook'] ) );
			}

			// Google Chat body template.
			if ( isset( $mail['gchat_body'] ) ) {
				Shedform_Settings::set( $form_id, 'gchat_body', sanitize_textarea_field( $mail['gchat_body'] ) );
			}

			// LINE settings.
			if ( isset( $mail['line_channel_token'] ) ) {
				Shedform_Settings::set( $form_id, 'line_channel_token', sanitize_text_field( $mail['line_channel_token'] ) );
			}
			if ( isset( $mail['line_user_id'] ) ) {
				Shedform_Settings::set( $form_id, 'line_user_id', sanitize_text_field( $mail['line_user_id'] ) );
			}
			if ( isset( $mail['line_body'] ) ) {
				Shedform_Settings::set( $form_id, 'line_body', sanitize_textarea_field( $mail['line_body'] ) );
			}

			wp_send_json_success();
		}

		/* =========================================================
		 * Row Ajax handlers
		 * ========================================================= */

		/**
		 * Add a new row.
		 */
		public static function ajax_add_row(): void {
			check_ajax_referer( 'shedform_admin_nonce', 'nonce' );

			if ( ! current_user_can( 'manage_options' ) ) {
				wp_send_json_error( __( '権限がありません。', 'shed-form' ), 403 );
			}

			$form_id    = absint( $_POST['form_id'] ?? 0 );
			$columns    = sanitize_text_field( wp_unslash( $_POST['columns'] ?? 'full' ) );
			$sort_order = absint( $_POST['sort_order'] ?? 0 );

			$row_id = Shedform_Row_Manager::create( $form_id, $columns, $sort_order );

			if ( false === $row_id ) {
				wp_send_json_error( __( '行の作成に失敗しました。', 'shed-form' ) );
			}

			$row = Shedform_Row_Manager::get( $row_id );
			wp_send_json_success( $row );
		}

		/**
		 * Delete a row and its fields.
		 */
		public static function ajax_delete_row(): void {
			check_ajax_referer( 'shedform_admin_nonce', 'nonce' );

			if ( ! current_user_can( 'manage_options' ) ) {
				wp_send_json_error( __( '権限がありません。', 'shed-form' ), 403 );
			}

			$row_id = absint( $_POST['row_id'] ?? 0 );
			Shedform_Row_Manager::delete( $row_id );

			wp_send_json_success();
		}

		/**
		 * Update row sort order.
		 */
		public static function ajax_sort_rows(): void {
			check_ajax_referer( 'shedform_admin_nonce', 'nonce' );

			if ( ! current_user_can( 'manage_options' ) ) {
				wp_send_json_error( __( '権限がありません。', 'shed-form' ), 403 );
			}

			$order = array_map( 'absint', (array) ( $_POST['order'] ?? array() ) );
			Shedform_Row_Manager::sort( $order );

			wp_send_json_success();
		}

		/**
		 * Update row column configuration.
		 */
		public static function ajax_update_row_columns(): void {
			check_ajax_referer( 'shedform_admin_nonce', 'nonce' );

			if ( ! current_user_can( 'manage_options' ) ) {
				wp_send_json_error( __( '権限がありません。', 'shed-form' ), 403 );
			}

			$row_id  = absint( $_POST['row_id'] ?? 0 );
			$columns = sanitize_text_field( wp_unslash( $_POST['columns'] ?? 'full' ) );

			Shedform_Row_Manager::update_columns( $row_id, $columns );

			wp_send_json_success();
		}

		/**
		 * Update row label.
		 */
		public static function ajax_update_row_label(): void {
			check_ajax_referer( 'shedform_admin_nonce', 'nonce' );

			if ( ! current_user_can( 'manage_options' ) ) {
				wp_send_json_error( __( '権限がありません。', 'shed-form' ), 403 );
			}

			$row_id    = absint( $_POST['row_id'] ?? 0 );
			$row_label = sanitize_text_field( wp_unslash( $_POST['row_label'] ?? '' ) );

			Shedform_Row_Manager::update_label( $row_id, '' === $row_label ? null : $row_label );

			wp_send_json_success();
		}

		/**
		 * Submissions list / detail page.
		 */
		public static function page_submissions(): void {
			if ( ! current_user_can( 'manage_options' ) ) {
				wp_die( esc_html__( '権限がありません。', 'shed-form' ) );
			}

			include SHEDFORM_DIR . 'templates/admin/page-submissions.php';
		}

		/**
		 * Ajax: Update submission status.
		 */
		public static function ajax_update_status(): void {
			check_ajax_referer( 'shedform_admin_nonce', 'nonce' );

			if ( ! current_user_can( 'manage_options' ) ) {
				wp_send_json_error( __( '権限がありません。', 'shed-form' ), 403 );
			}

			global $wpdb;

			$submission_id = absint( $_POST['submission_id'] ?? 0 );
			$status        = absint( $_POST['status'] ?? 0 );

			$allowed_statuses = array( 0, 1, 2, 9, 10 );
			if ( ! in_array( $status, $allowed_statuses, true ) ) {
				wp_send_json_error( __( '無効なステータスです。', 'shed-form' ) );
			}

			$table  = $wpdb->prefix . 'shedform_submissions';
			$result = $wpdb->update( // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching
				$table,
				array( 'status' => $status ),
				array( 'id' => $submission_id ),
				array( '%d' ),
				array( '%d' )
			);

			if ( false === $result ) {
				wp_send_json_error( __( '更新に失敗しました。', 'shed-form' ) );
			}

			$status_labels = array(
				0 => __( '未読', 'shed-form' ),
				1 => __( '既読', 'shed-form' ),
				2 => __( '対応済み', 'shed-form' ),
				9 => __( '保留', 'shed-form' ),
				10 => __( 'ブロック', 'shed-form' ),
			);

			wp_send_json_success( array(
				'status'       => $status,
				'status_label' => $status_labels[ $status ] ?? '',
			) );
		}

		/**
		 * Ajax: Add memo to submission.
		 */
		public static function ajax_add_memo(): void {
			check_ajax_referer( 'shedform_admin_nonce', 'nonce' );

			if ( ! current_user_can( 'manage_options' ) ) {
				wp_send_json_error( __( '権限がありません。', 'shed-form' ), 403 );
			}

			global $wpdb;

			$submission_id = absint( $_POST['submission_id'] ?? 0 );
			$memo          = sanitize_textarea_field( wp_unslash( $_POST['memo'] ?? '' ) );

			if ( '' === $memo ) {
				wp_send_json_error( __( 'メモを入力してください。', 'shed-form' ) );
			}

			$table  = $wpdb->prefix . 'shedform_submission_memos';
			$now    = current_time( 'mysql' );
			$result = $wpdb->insert( // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery
				$table,
				array(
					'submission_id' => $submission_id,
					'memo'          => $memo,
					'created_by'    => get_current_user_id(),
					'created_at'    => $now,
				),
				array( '%d', '%s', '%d', '%s' )
			);

			if ( false === $result ) {
				wp_send_json_error( __( '保存に失敗しました。', 'shed-form' ) );
			}

			$user = wp_get_current_user();

			wp_send_json_success( array(
				'id'         => (int) $wpdb->insert_id,
				'memo'       => $memo,
				'created_by' => $user->display_name,
				'created_at' => $now,
			) );
		}

		/**
		 * Mail log clear handler.
		 */
		public static function handle_clear_mail_logs(): void {
			if ( ! current_user_can( 'manage_options' ) ) {
				wp_die( esc_html__( '権限がありません。', 'shed-form' ) );
			}
			check_admin_referer( 'shedform_clear_mail_logs' );

			global $wpdb;
			$table = $wpdb->prefix . 'shedform_mail_logs';
			$wpdb->query( "DELETE FROM {$table}" ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared,WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching,PluginCheck.Security.DirectDB.UnescapedDBParameter -- $table is built from $wpdb->prefix, no user input

			wp_safe_redirect( add_query_arg( 'log-cleared', '1', admin_url( 'admin.php?page=shedform-mail-logs' ) ) );
			exit;
		}

		/**
		 * CSV export handler — バッチ処理でメモリ消費を抑制。
		 */
		public static function handle_export_csv(): void {
			if ( ! current_user_can( 'manage_options' ) ) {
				wp_die( esc_html__( '権限がありません。', 'shed-form' ), 403 );
			}

			if ( ! isset( $_GET['_wpnonce'] )
				|| ! wp_verify_nonce( sanitize_text_field( wp_unslash( $_GET['_wpnonce'] ) ), 'shedform_export_csv' )
			) {
				wp_die( esc_html__( 'セキュリティエラー', 'shed-form' ), 403 );
			}

			global $wpdb;

			$form_id  = absint( $_GET['form_id'] ?? 0 );
			$status   = isset( $_GET['status'] ) && $_GET['status'] !== '' ? absint( $_GET['status'] ) : null;
			$keyword  = sanitize_text_field( wp_unslash( $_GET['keyword'] ?? '' ) );
			$from     = sanitize_text_field( wp_unslash( $_GET['date_from'] ?? '' ) );
			$date_to  = sanitize_text_field( wp_unslash( $_GET['date_to'] ?? '' ) );

			$table_sub    = $wpdb->prefix . 'shedform_submissions';
			$table_fields = $wpdb->prefix . 'shedform_submission_fields';

			// Build WHERE
			$where  = array( '1=1' );
			$params = array();

			if ( $form_id > 0 ) {
				$where[]  = 's.form_id = %d';
				$params[] = $form_id;
			}

			if ( null !== $status ) {
				$where[]  = 's.status = %d';
				$params[] = $status;
			}

			if ( '' !== $from ) {
				$where[]  = 's.created_at >= %s';
				$params[] = $from . ' 00:00:00';
			}

			if ( '' !== $date_to ) {
				$where[]  = 's.created_at <= %s';
				$params[] = $date_to . ' 23:59:59';
			}

			// キーワードフィルタを SQL レベルで実施（PHP 側で全件ロードを避ける）
			if ( '' !== $keyword ) {
				$like     = '%' . $wpdb->esc_like( $keyword ) . '%';
				$kw_cond  = shedform_filter_keyword_condition(
					array(
						'sql'    => "(s.serial_number LIKE %s OR EXISTS (SELECT 1 FROM {$table_fields} kf WHERE kf.submission_id = s.id AND kf.field_value LIKE %s))",
						'params' => array( $like, $like ),
					),
					$keyword,
					'csv'
				);
				$where[]  = $kw_cond['sql'];
				foreach ( $kw_cond['params'] as $kw_param ) {
					$params[] = $kw_param;
				}
			}

			$where_sql  = implode( ' AND ', $where );
			$base_sql   = "SELECT s.* FROM {$table_sub} s WHERE {$where_sql} ORDER BY s.created_at DESC";
			$base_query = ! empty( $params )
				? $wpdb->prepare( $base_sql, ...$params ) // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared
				: $base_sql;

			// 1回目: フィールドキーと表示名のみ取得（全値は不要）
			$key_sql   = "SELECT DISTINCT f.field_key, f.field_label FROM {$table_fields} f WHERE f.submission_id IN (SELECT s.id FROM {$table_sub} s WHERE {$where_sql}) ORDER BY f.id ASC";
			$key_query = ! empty( $params )
				? $wpdb->prepare( $key_sql, ...$params ) // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared
				: $key_sql;

			$key_rows        = $wpdb->get_results( $key_query, ARRAY_A ); // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared,WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching,PluginCheck.Security.DirectDB.UnescapedDBParameter
			$all_field_keys  = array();
			$all_field_labels = array();
			foreach ( $key_rows as $kr ) {
				if ( ! in_array( $kr['field_key'], $all_field_keys, true ) ) {
					$all_field_keys[]                      = $kr['field_key'];
					$all_field_labels[ $kr['field_key'] ] = $kr['field_label'];
				}
			}
			unset( $key_rows );

			$status_labels = array(
				0 => __( '未読', 'shed-form' ),
				1 => __( '既読', 'shed-form' ),
				2 => __( '対応済み', 'shed-form' ),
				9 => __( '保留', 'shed-form' ),
				10 => __( 'ブロック', 'shed-form' ),
			);

			$date_str    = wp_date( 'Ymd' );
			$filename    = 'shedform-submissions-' . ( $form_id > 0 ? $form_id : 'all' ) . '-' . $date_str . '.csv';
			$ascii_csv   = preg_replace( '/[^\x20-\x7E]/', '_', $filename );
			$encoded_csv = rawurlencode( $filename );
			header( 'Content-Type: text/csv; charset=UTF-8' );
			header( 'Content-Disposition: attachment; filename="' . $ascii_csv . '"; filename*=UTF-8\'\'' . $encoded_csv );
			header( 'Pragma: no-cache' );
			header( 'Expires: 0' );

			$output = fopen( 'php://output', 'w' ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fopen -- streaming to php://output

			fwrite( $output, "\xEF\xBB\xBF" ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fwrite -- BOM for Excel

			// ヘッダー行
			$csv_header = array( 'ID', '受付番号', 'フォームID', 'ステータス', 'IPアドレス', '送信日時' );
			foreach ( $all_field_keys as $fk ) {
				$csv_header[] = $all_field_labels[ $fk ] ?? $fk;
			}
			fputcsv( $output, $csv_header, ',', '"', '\\' ); // PHP 8.4: escape 引数の省略は非推奨。従来の既定値を明示する。

			// 2回目以降: 500件ずつバッチ処理してメモリを節約
			$batch_size = 500;
			$offset     = 0;
			while ( true ) {
				$batch = $wpdb->get_results( // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching,PluginCheck.Security.DirectDB.UnescapedDBParameter
					$base_query . $wpdb->prepare( ' LIMIT %d OFFSET %d', $batch_size, $offset ), // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared -- $base_query is built via $wpdb->prepare() above
					ARRAY_A
				);
				if ( empty( $batch ) ) {
					break;
				}

				$batch_ids    = array_column( $batch, 'id' );
				$placeholders = implode( ',', array_fill( 0, count( $batch_ids ), '%d' ) );
				$field_rows   = $wpdb->get_results( // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching,PluginCheck.Security.DirectDB.UnescapedDBParameter
					$wpdb->prepare(
						"SELECT * FROM {$table_fields} WHERE submission_id IN ({$placeholders}) ORDER BY id ASC", // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared,WordPress.DB.PreparedSQLPlaceholders.ReplacementsWrongNumber,WordPress.DB.PreparedSQLPlaceholders.UnfinishedPrepare
						...$batch_ids
					),
					ARRAY_A
				);
				// 値の読み出し用フィルター（復号など）を通す
				$field_rows = shedform_prepare_field_rows( (array) $field_rows );

				$batch_map = array();
				foreach ( $field_rows as $fr ) {
					$fval = $fr['field_value'];
					if ( ( $fr['field_type'] ?? '' ) === 'consent' && $fval === '1' ) {
						$fval = __( '同意する', 'shed-form' );
					}
					$batch_map[ (int) $fr['submission_id'] ][ $fr['field_key'] ] = $fval;
				}

				foreach ( $batch as $sub ) {
					$sid = (int) $sub['id'];
					$row = array(
						$sid,
						$sub['serial_number'] ?? '',
						$sub['form_id'],
						$status_labels[ (int) $sub['status'] ] ?? $sub['status'],
						$sub['ip_address'] ?? '',
						$sub['created_at'],
					);
					foreach ( $all_field_keys as $fk ) {
						$row[] = self::csv_escape( $batch_map[ $sid ][ $fk ] ?? '' );
					}
					fputcsv( $output, $row, ',', '"', '\\' );
				}

				$offset += $batch_size;
				unset( $batch, $field_rows, $batch_map );
			}

			fclose( $output ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fclose -- streaming to php://output
			exit;
		}

		/**
		 * CSV セルをスプレッドシートのフォーミュラ注入から保護する
		 * =, +, -, @, タブ, CR で始まる値にシングルクォートを付加する
		 */
		private static function csv_escape( string $value ): string {
			if ( '' === $value ) {
				return $value;
			}
			$first = mb_substr( $value, 0, 1 );
			if ( in_array( $first, array( '=', '+', '-', '@', "\t", "\r" ), true ) ) {
				return "'" . $value;
			}
			return $value;
		}

		/**
		 * Nginx 環境で .htaccess 保護が無効になることをアップロードフォルダ管理者に通知する
		 */
		public static function notice_nginx_upload_warning(): void {
			if ( ! current_user_can( 'manage_options' ) ) {
				return;
			}
			$server_software = sanitize_text_field( wp_unslash( $_SERVER['SERVER_SOFTWARE'] ?? '' ) );
			if ( stripos( $server_software, 'nginx' ) === false ) {
				return;
			}
			echo '<div class="notice notice-warning"><p>'
				. esc_html__( 'Shed Form: このサーバーは Nginx のため、アップロードフォルダへの .htaccess によるアクセス制限が有効になりません。Nginx の設定で wp-content/uploads/shed-form/ への直接アクセスを拒否してください。', 'shed-form' )
				. '</p></div>';
		}

		/**
		 * Create a sample DL-layout form with pre-configured fields.
		 *
		 * @return int|false New form ID on success, false on failure.
		 */
		private static function create_sample_dl_form() {
			$form_id = Shedform_Form_Manager::create( 'サンプルフォーム' );
			if ( ! $form_id ) {
				return false;
			}

			Shedform_Settings::set_defaults( $form_id );
			Shedform_Settings::set( $form_id, 'layout_style', 'dl' );
			Shedform_Settings::set( $form_id, 'label_width', '30%' );

			// 管理者通知メール
			Shedform_Settings::set( $form_id, 'admin_email_subject', '[{site_name}] お問い合わせが届きました（{date}）' );
			Shedform_Settings::set( $form_id, 'admin_email_body',
				"以下の内容でお問い合わせが届きました。\n\n" .
				"{all_fields}\n\n" .
				"---\n" .
				"送信日時: {date}\n" .
				"受付番号: {serial}"
			);

			// 自動返信メール
			Shedform_Settings::set( $form_id, 'reply_email_subject', '【{site_name}】お問い合わせを受け付けました' );
			Shedform_Settings::set( $form_id, 'reply_email_body',
				"{shedform_last_name} {shedform_first_name} 様\n\n" .
				"この度は、{site_name} にお問い合わせいただきありがとうございます。\n" .
				"以下の内容を受け付けました。\n\n" .
				"────────────────────────────\n" .
				"{all_fields}\n" .
				"────────────────────────────\n\n" .
				"内容を確認のうえ、2〜3営業日以内にご連絡差し上げます。\n" .
				"今しばらくお待ちくださいませ。\n\n" .
				"※ このメールは自動送信されています。直接返信はご遠慮ください。\n\n" .
				"{site_name}\n" .
				"{site_url}"
			);

			// 完了メッセージ（HTML対応）
			Shedform_Settings::set( $form_id, 'complete_message',
				"<p style=\"text-align: center; font-size: 1.1em; font-weight: bold;\">お問い合わせいただきありがとうございます。</p>\n" .
				"<p>担当者にて内容を確認のうえ、2〜3営業日以内にご連絡いたします。<br>\n" .
				"今しばらくお待ちくださいませ。</p>\n" .
				"<p>なお、確認メールが届かない場合は、迷惑メールフォルダをご確認ください。<br>\n" .
				"それでも届かない場合は、お手数ですがお電話にてお問い合わせください。</p>"
			);

			$v_req       = wp_json_encode( array( array( 'rule' => 'required' ) ) );
			$v_kana      = wp_json_encode( array( array( 'rule' => 'required' ), array( 'rule' => 'char_type', 'value' => 'katakana' ) ) );
			$v_zip       = wp_json_encode( array( array( 'rule' => 'required' ), array( 'rule' => 'char_type', 'value' => 'zipcode' ) ) );
			$v_e_confirm = wp_json_encode( array( array( 'rule' => 'required' ), array( 'rule' => 'email_confirm', 'value' => 'shedform_email' ) ) );
			$opts_type   = wp_json_encode( array(
				array( 'label' => '製品について',     'value' => 'product' ),
				array( 'label' => 'サービスについて', 'value' => 'service' ),
				array( 'label' => 'その他',           'value' => 'other' ),
			) );
			$opts_category = wp_json_encode( array(
				array( 'label' => 'Webサイト制作',   'value' => 'web' ),
				array( 'label' => 'プラグイン開発',   'value' => 'plugin' ),
				array( 'label' => 'カスタム依頼',     'value' => 'custom' ),
				array( 'label' => 'その他',           'value' => 'other' ),
			) );

			$ext_consent = wp_json_encode( array(
				'consent_text'        => 'に同意します。',
				'consent_link_text'   => 'プライバシーポリシー',
				'consent_link_url'    => get_privacy_policy_url() ?: home_url( '/privacy/' ),
				'consent_link_target' => '_blank',
			) );

			$rows = array(
				array( 'columns' => 'half', 'row_label' => '氏名', 'fields' => array(
					array( 'key' => 'shedform_last_name',       'type' => 'text',     'label' => '姓',                    'ph' => '姓',                              'req' => 1, 'ci' => 0, 'val' => $v_req,       'opt' => null, 'ext' => null ),
					array( 'key' => 'shedform_first_name',      'type' => 'text',     'label' => '名',                    'ph' => '名',                              'req' => 1, 'ci' => 1, 'val' => $v_req,       'opt' => null, 'ext' => null ),
				) ),
				array( 'columns' => 'half', 'row_label' => 'フリガナ', 'fields' => array(
					array( 'key' => 'shedform_last_kana',       'type' => 'text',     'label' => 'セイ',                  'ph' => 'セイ',                            'req' => 1, 'ci' => 0, 'val' => $v_kana,      'opt' => null, 'ext' => null ),
					array( 'key' => 'shedform_first_kana',      'type' => 'text',     'label' => 'メイ',                  'ph' => 'メイ',                            'req' => 1, 'ci' => 1, 'val' => $v_kana,      'opt' => null, 'ext' => null ),
				) ),
				array( 'columns' => 'full',    'fields' => array(
					array( 'key' => 'shedform_email',           'type' => 'email',    'label' => 'メールアドレス',         'ph' => 'example@example.com',             'req' => 1, 'ci' => 0, 'val' => $v_req,       'opt' => null, 'ext' => null ),
				) ),
				array( 'columns' => 'full',    'fields' => array(
					array( 'key' => 'shedform_email_confirm',   'type' => 'email',    'label' => 'メールアドレス（確認）', 'ph' => 'example@example.com',             'req' => 1, 'ci' => 0, 'val' => $v_e_confirm,  'opt' => null, 'ext' => null ),
				) ),
				array( 'columns' => 'one-two', 'fields' => array(
					array( 'key' => 'shedform_zipcode',         'type' => 'text',     'label' => '郵便番号',               'ph' => '例：100-0001',                    'req' => 1, 'ci' => 0, 'val' => $v_zip,       'opt' => null, 'ext' => null ),
					array( 'key' => 'shedform_prefecture',      'type' => 'text',     'label' => '都道府県',               'ph' => '都道府県',                        'req' => 1, 'ci' => 1, 'val' => $v_req,       'opt' => null, 'ext' => null ),
				) ),
				array( 'columns' => 'full',    'fields' => array(
					array( 'key' => 'shedform_address1',        'type' => 'text',     'label' => '市区町村・番地',         'ph' => '例：千代田区千代田1-1',            'req' => 1, 'ci' => 0, 'val' => $v_req,       'opt' => null, 'ext' => null ),
				) ),
				array( 'columns' => 'full',    'fields' => array(
					array( 'key' => 'shedform_address2',        'type' => 'text',     'label' => '建物名・部屋番号',       'ph' => '例：○○マンション 101号室',         'req' => 0, 'ci' => 0, 'val' => null,         'opt' => null, 'ext' => null ),
				) ),
				array( 'columns' => 'full',    'fields' => array(
					array( 'key' => 'shedform_tel',             'type' => 'tel',      'label' => '電話番号',               'ph' => '例：03-1234-5678',                'req' => 0, 'ci' => 0, 'val' => null,         'opt' => null, 'ext' => null ),
				) ),
				array( 'columns' => 'full',    'fields' => array(
					array( 'key' => 'shedform_inquiry_type',    'type' => 'radio',    'label' => 'お問い合わせ種別',       'ph' => '',                                'req' => 1, 'ci' => 0, 'val' => $v_req,       'opt' => $opts_type,    'ext' => null ),
				) ),
				array( 'columns' => 'full',    'fields' => array(
					array( 'key' => 'shedform_category',        'type' => 'checkbox', 'label' => 'ご興味のある項目',       'ph' => '',                                'req' => 0, 'ci' => 0, 'val' => null,         'opt' => $opts_category, 'ext' => null ),
				) ),
				array( 'columns' => 'full',    'fields' => array(
					array( 'key' => 'shedform_message',         'type' => 'textarea', 'label' => 'お問い合わせ内容',       'ph' => 'お問い合わせ内容をご記入ください。', 'req' => 1, 'ci' => 0, 'val' => $v_req,       'opt' => null, 'ext' => null ),
				) ),
				array( 'columns' => 'full',    'fields' => array(
					array( 'key' => 'shedform_consent',         'type' => 'consent',  'label' => '個人情報の取り扱い',     'ph' => '',                                'req' => 1, 'ci' => 0, 'val' => null,         'opt' => null, 'ext' => $ext_consent ),
				) ),
			);

			$sort = 0;
			foreach ( $rows as $row_order => $row_def ) {
				$row_id = Shedform_Row_Manager::create( $form_id, $row_def['columns'], $row_order, $row_def['row_label'] ?? null );
				if ( ! $row_id ) {
					continue;
				}
				foreach ( $row_def['fields'] as $fd ) {
					Shedform_Field_Manager::create( $form_id, array(
						'field_key'   => $fd['key'],
						'field_type'  => $fd['type'],
						'label'       => $fd['label'],
						'placeholder' => $fd['ph'],
						'required'    => $fd['req'],
						'options'     => $fd['opt'],
						'validation'  => $fd['val'],
						'extras'      => $fd['ext'],
						'sort_order'  => $sort++,
						'row_id'      => $row_id,
						'col_index'   => $fd['ci'],
					) );
				}
			}

			return $form_id;
		}

		/**
		 * Render form preview HTML from posted form state.
		 */
		public static function ajax_render_preview(): void {
			check_ajax_referer( 'shedform_admin_nonce', 'nonce' );

			if ( ! current_user_can( 'manage_options' ) ) {
				wp_send_json_error( __( '権限がありません。', 'shed-form' ), 403 );
			}

			$form_data_raw = isset( $_POST['form_data'] ) ? wp_unslash( $_POST['form_data'] ) : ''; // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- JSON-encoded form preview data, decoded and rendered server-side only
			$form_data     = json_decode( $form_data_raw, true );

			if ( ! is_array( $form_data ) ) {
				$form_data = array();
			}

			$html = shedform_render_preview_html( $form_data );
			wp_send_json_success( array( 'html' => $html ) );
		}

		/**
		 * Resend a failed mail from the mail logs.
		 */
		public static function ajax_resend_mail(): void {
			check_ajax_referer( 'shedform_admin_nonce', 'nonce' );

			if ( ! current_user_can( 'manage_options' ) ) {
				wp_send_json_error( __( '権限がありません。', 'shed-form' ), 403 );
			}

			global $wpdb;
			$log_id = absint( $_POST['log_id'] ?? 0 );
			$table  = $wpdb->prefix . 'shedform_mail_logs';

			$log = $wpdb->get_row( // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching,PluginCheck.Security.DirectDB.UnescapedDBParameter
				$wpdb->prepare( "SELECT * FROM {$table} WHERE id = %d", $log_id ), // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- $table is built from $wpdb->prefix
				ARRAY_A
			);

			if ( ! $log ) {
				wp_send_json_error( __( 'ログが見つかりません。', 'shed-form' ) );
			}

			$headers = array( 'Content-Type: text/plain; charset=UTF-8' );

			// CC/BCC を復元（CRLF ストリップと is_email() 検証を再度適用）
			$cc_list = ! empty( $log['cc_email'] ) ? json_decode( $log['cc_email'], true ) : array();
			if ( is_array( $cc_list ) ) {
				foreach ( $cc_list as $cc ) {
					$cc = str_replace( array( "\r", "\n" ), '', (string) $cc );
					if ( is_email( $cc ) ) {
						$headers[] = 'Cc: ' . $cc;
					}
				}
			}

			$bcc_list = ! empty( $log['bcc_email'] ) ? json_decode( $log['bcc_email'], true ) : array();
			if ( is_array( $bcc_list ) ) {
				foreach ( $bcc_list as $bcc ) {
					$bcc = str_replace( array( "\r", "\n" ), '', (string) $bcc );
					if ( is_email( $bcc ) ) {
						$headers[] = 'Bcc: ' . $bcc;
					}
				}
			}

			// 差出人と返信先を復元する（保存されていない古い履歴は、従来どおり、サイトの既定の差出人・返信先なし）。改行は除き、形式を確かめる。
			$from_header = trim( (string) preg_replace( '/\s*[\r\n]+\s*/', ' ', (string) ( $log['from_header'] ?? '' ) ) );
			if ( '' !== $from_header && 1 === preg_match( '/<([^<>]+)>\s*$/', $from_header, $from_m ) && is_email( $from_m[1] ) ) {
				$headers[] = 'From: ' . $from_header;
			}
			$reply_to = str_replace( array( "\r", "\n" ), '', (string) ( $log['reply_to'] ?? '' ) );
			if ( '' !== $reply_to && is_email( $reply_to ) ) {
				$headers[] = 'Reply-To: ' . $reply_to;
			}

			$result = shedform_mail_plain( $log['to_email'], $log['subject'], $log['body'], $headers );

			// 再送信ログを記録
			// 元の送信のフォームが、「メール送信履歴に保存しない」設定なら、再送も記録しない。
			$resend_form_id = 0;
			if ( ! empty( $log['submission_id'] ) ) {
				$resend_form_id = (int) $wpdb->get_var( // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching
					$wpdb->prepare( "SELECT form_id FROM {$wpdb->prefix}shedform_submissions WHERE id = %d", (int) $log['submission_id'] ) // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- table name is $wpdb->prefix plus a fixed name
				);
			}
			shedform_log_mail( array(
				'form_id'       => $resend_form_id,
				'submission_id' => $log['submission_id'] ? (int) $log['submission_id'] : null,
				'mail_type'     => $log['mail_type'],
				'to_email'      => $log['to_email'],
				'cc_email'      => $cc_list,
				'bcc_email'     => $bcc_list,
				'from_header'   => $from_header,
				'reply_to'      => $reply_to,
				'subject'       => $log['subject'],
				'body'          => $log['body'],
				'status'        => $result ? 'sent' : 'failed',
				'error_message' => $result ? null : 'wp_mail returned false (resend)',
			) );

			if ( $result ) {
				wp_send_json_success( __( '再送信しました。', 'shed-form' ) );
			} else {
				wp_send_json_error( __( '再送信に失敗しました。', 'shed-form' ) );
			}
		}

		/**
		 * 保留・ブロックされた送信を正常として処理する
		 */
		public static function ajax_restore_submission(): void {
			check_ajax_referer( 'shedform_admin_nonce', 'nonce' );

			if ( ! current_user_can( 'manage_options' ) ) {
				wp_send_json_error( __( '権限がありません。', 'shed-form' ), 403 );
			}

			global $wpdb;
			$submission_id = absint( $_POST['submission_id'] ?? 0 );
			$table_sub     = $wpdb->prefix . 'shedform_submissions';
			$table_fields  = $wpdb->prefix . 'shedform_submission_fields';

			$submission = $wpdb->get_row( // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching,PluginCheck.Security.DirectDB.UnescapedDBParameter
				$wpdb->prepare( "SELECT * FROM {$table_sub} WHERE id = %d", $submission_id ), // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- $table_sub is built from $wpdb->prefix
				ARRAY_A
			);

			if ( ! $submission ) {
				wp_send_json_error( __( '送信データが見つかりません。', 'shed-form' ) );
			}

			// ステータスを未読（0）に変更
			$wpdb->update( // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching
				$table_sub,
				array( 'status' => 0 ),
				array( 'id' => $submission_id ),
				array( '%d' ),
				array( '%d' )
			);

			// フィールド値を取得してメール送信
			$form_id = (int) $submission['form_id'];
			// 読み出し用フィルター（復号など）を通した、項目の行を取得する
			$fields  = shedform_get_submission_field_rows( $submission_id );

			$values = array();
			foreach ( $fields as $f ) {
				$values[ $f['field_key'] ] = $f['field_value'];
			}

			// フォームのフィールド定義を取得
			$form_fields = Shedform_Field_Manager::get_by_form( $form_id );

			$mailer = new Shedform_Mailer( $form_id, $form_fields, $values );
			$mailer->set_submission_id( $submission_id );
			$mailer->send_admin_notification();
			$mailer->send_auto_reply();

			wp_send_json_success( __( '正常として処理しました。メールを送信しました。', 'shed-form' ) );
		}

		/**
		 * IPアドレスをブロックリストに追加する
		 */
		public static function ajax_block_ip(): void {
			check_ajax_referer( 'shedform_admin_nonce', 'nonce' );

			if ( ! current_user_can( 'manage_options' ) ) {
				wp_send_json_error( __( '権限がありません。', 'shed-form' ), 403 );
			}

			$ip      = sanitize_text_field( wp_unslash( $_POST['ip'] ?? '' ) );
			$form_id = absint( $_POST['form_id'] ?? 0 );

			if ( empty( $ip ) || 0 === $form_id ) {
				wp_send_json_error( __( 'パラメータが不正です。', 'shed-form' ) );
			}

			$current = Shedform_Settings::get( $form_id, 'blocked_ips', '' );
			$list    = array_filter( array_map( 'trim', explode( ',', $current ) ) );

			if ( ! in_array( $ip, $list, true ) ) {
				$list[] = $ip;
				Shedform_Settings::set( $form_id, 'blocked_ips', implode( ', ', $list ) );
			}

			/* translators: %s: IP address */
			wp_send_json_success( sprintf( __( '%s をブロックリストに追加しました。', 'shed-form' ), $ip ) );
		}

		/**
		 * Delete a submission and its related data.
		 */
		public static function ajax_delete_submission(): void {
			check_ajax_referer( 'shedform_admin_nonce', 'nonce' );

			if ( ! current_user_can( 'manage_options' ) ) {
				wp_send_json_error( __( '権限がありません。', 'shed-form' ), 403 );
			}

			$sub_id = absint( $_POST['submission_id'] ?? 0 );
			if ( 0 === $sub_id ) {
				wp_send_json_error( __( 'パラメータが不正です。', 'shed-form' ) );
			}

			global $wpdb;

			$table_sub        = $wpdb->prefix . 'shedform_submissions';
			$table_sub_fields = $wpdb->prefix . 'shedform_submission_fields';
			$table_sub_memos  = $wpdb->prefix . 'shedform_submission_memos';
			$table_sub_files  = $wpdb->prefix . 'shedform_submission_files';

			// サーバー保存済み添付ファイルを削除（個人情報の残留防止）
			$file_paths = $wpdb->get_col( // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching
				$wpdb->prepare( "SELECT file_path FROM {$wpdb->prefix}shedform_submission_files WHERE submission_id = %d", $sub_id ) // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
			);
			foreach ( $file_paths as $path ) {
				if ( is_string( $path ) && file_exists( $path ) ) {
					wp_delete_file( $path );
				}
			}

			// 関連データを削除
			$wpdb->delete( $table_sub_files,  array( 'submission_id' => $sub_id ), array( '%d' ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching
			$wpdb->delete( $table_sub_fields, array( 'submission_id' => $sub_id ), array( '%d' ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching
			$wpdb->delete( $table_sub_memos,  array( 'submission_id' => $sub_id ), array( '%d' ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching
			$wpdb->delete( $table_sub,        array( 'id' => $sub_id ),            array( '%d' ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching

			wp_send_json_success( __( '送信データを削除しました。', 'shed-form' ) );
		}

		/**
		 * Delete all submissions (optionally filtered by form_id).
		 */
		public static function ajax_delete_all_submissions(): void {
			check_ajax_referer( 'shedform_admin_nonce', 'nonce' );

			if ( ! current_user_can( 'manage_options' ) ) {
				wp_send_json_error( __( '権限がありません。', 'shed-form' ), 403 );
			}

			$form_id = absint( $_POST['form_id'] ?? 0 );

			global $wpdb;

			// phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching,WordPress.DB.PreparedSQL.NotPrepared,WordPress.DB.PreparedSQL.InterpolatedNotPrepared,PluginCheck.Security.DirectDB.UnescapedDBParameter -- table names are built from $wpdb->prefix + literal strings, never user-supplied
			$table_sub        = $wpdb->prefix . 'shedform_submissions';
			$table_sub_fields = $wpdb->prefix . 'shedform_submission_fields';
			$table_sub_memos  = $wpdb->prefix . 'shedform_submission_memos';
			$table_sub_files  = $wpdb->prefix . 'shedform_submission_files';

			// 削除対象の ID を取得
			if ( $form_id > 0 ) {
				$sub_ids = $wpdb->get_col(
					$wpdb->prepare( "SELECT id FROM {$table_sub} WHERE form_id = %d", $form_id )
				);
			} else {
				$sub_ids = $wpdb->get_col( "SELECT id FROM {$table_sub}" );
			}
			// phpcs:enable

			if ( empty( $sub_ids ) ) {
				wp_send_json_success( __( '削除対象のデータがありません。', 'shed-form' ) );
			}

			// サーバー保存済み添付ファイルを削除
			$safe_ids   = implode( ',', array_map( 'absint', $sub_ids ) );

			// phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching,WordPress.DB.PreparedSQL.NotPrepared,WordPress.DB.PreparedSQL.InterpolatedNotPrepared,PluginCheck.Security.DirectDB.UnescapedDBParameter -- table names are $wpdb->prefix + literals; $safe_ids is absint-sanitized
			$file_paths = $wpdb->get_col( "SELECT file_path FROM {$table_sub_files} WHERE submission_id IN ({$safe_ids})" );
			foreach ( $file_paths as $path ) {
				if ( is_string( $path ) && file_exists( $path ) ) {
					wp_delete_file( $path );
				}
			}

			// 関連テーブルを一括削除
			$wpdb->query( "DELETE FROM {$table_sub_files}  WHERE submission_id IN ({$safe_ids})" );
			$wpdb->query( "DELETE FROM {$table_sub_fields} WHERE submission_id IN ({$safe_ids})" );
			$wpdb->query( "DELETE FROM {$table_sub_memos}  WHERE submission_id IN ({$safe_ids})" );
			$wpdb->query( "DELETE FROM {$table_sub}        WHERE id IN ({$safe_ids})" );
			// phpcs:enable

			$count = count( $sub_ids );
			/* translators: %d: number of deleted submissions */
			wp_send_json_success( sprintf( __( '%d 件の送信データを削除しました。', 'shed-form' ), $count ) );
		}

		/**
		 * Ajax: NGフレーズ検証ツール
		 */
		public static function ajax_verify_spam_score(): void {
			check_ajax_referer( 'shedform_admin_nonce', 'nonce' );

			if ( ! current_user_can( 'manage_options' ) ) {
				wp_send_json_error( __( '権限がありません。', 'shed-form' ), 403 );
			}

			$form_id = absint( $_POST['form_id'] ?? 0 );
			$text    = sanitize_textarea_field( wp_unslash( $_POST['text'] ?? '' ) );

			if ( empty( $text ) ) {
				wp_send_json_error( __( 'テキストを入力してください。', 'shed-form' ) );
			}

			$hits  = shedform_check_blocked_phrases( $form_id, $text );
			$score = array_sum( array_column( $hits, 'score' ) );

			wp_send_json_success( [
				'score'           => $score,
				'action'          => shedform_get_spam_action( $form_id, $score ),
				'hits'            => $hits,
				'threshold_hold'  => (int) Shedform_Settings::get( $form_id, 'spam_threshold_hold', '45' ),
				'threshold_block' => (int) Shedform_Settings::get( $form_id, 'spam_threshold_block', '60' ),
			] );
		}

		/**
		 * デフォルトNGフレーズを返す
		 */
		public static function ajax_get_default_phrases(): void {
			check_ajax_referer( 'shedform_admin_nonce', 'nonce' );
			if ( ! current_user_can( 'manage_options' ) ) {
				wp_send_json_error( __( '権限がありません。', 'shed-form' ), 403 );
			}
			wp_send_json_success( [
				'phrases' => shedform_get_default_blocked_phrases(),
			] );
		}

		/**
		 * 添付ファイルのダウンロード
		 */
		public static function ajax_download_file(): void {
			check_ajax_referer( 'shedform_admin_nonce', 'nonce' );
			if ( ! current_user_can( 'manage_options' ) ) {
				wp_die( esc_html__( '権限がありません。', 'shed-form' ), 403 );
			}

			global $wpdb;
			$file_id = absint( $_GET['file_id'] ?? 0 );
			$table   = $wpdb->prefix . 'shedform_submission_files';

			$file = $wpdb->get_row( // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching,PluginCheck.Security.DirectDB.UnescapedDBParameter
				$wpdb->prepare( "SELECT * FROM {$table} WHERE id = %d", $file_id ) // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- $table is built from $wpdb->prefix
			);

			if ( ! $file || ! file_exists( $file->file_path ) ) {
				wp_die( esc_html__( 'ファイルが見つかりません。', 'shed-form' ), 404 );
			}

			// パストラバーサル防御: shed-form アップロードディレクトリ配下であることを検証
			// trailing separator を付加して "shed-form-evil/" 等の前方一致バイパスを防止
			$real_path    = realpath( $file->file_path );
			$base         = realpath( shedform_get_upload_base_dir() );
			$allowed_base = $base ? rtrim( $base, DIRECTORY_SEPARATOR ) . DIRECTORY_SEPARATOR : false;
			if ( ! $real_path || ! $allowed_base || ! str_starts_with( $real_path, $allowed_base ) ) {
				wp_die( esc_html__( '不正なファイルパスです。', 'shed-form' ), 403 );
			}
			if ( ! is_file( $real_path ) || ! is_readable( $real_path ) ) {
				wp_die( esc_html__( 'ファイルが見つかりません。', 'shed-form' ), 404 );
			}

			$raw_name     = preg_replace( '/[\x00-\x1F\x7F\/\\\\]/', '_', (string) $file->original_name );
			$ascii_name   = str_replace( array( '"', '\\' ), '_', preg_replace( '/[^\x20-\x7E]/', '_', $raw_name ) );
			if ( '' === trim( $ascii_name ) ) {
				$ascii_name = 'download';
			}
			$encoded_name = rawurlencode( $raw_name );
			header( 'Content-Type: application/octet-stream' );
			header( 'X-Content-Type-Options: nosniff' );
			header( 'Cache-Control: private, no-store' );
			header( 'Content-Disposition: attachment; filename="' . $ascii_name . '"; filename*=UTF-8\'\'' . $encoded_name );
			header( 'Content-Length: ' . filesize( $file->file_path ) );
			readfile( $file->file_path ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_readfile -- direct stream required for file download
			exit;
		}

		/**
		 * クラウドからNGフレーズを取得
		 */
		public static function ajax_fetch_cloud_phrases(): void {
			check_ajax_referer( 'shedform_admin_nonce', 'nonce' );
			if ( ! current_user_can( 'manage_options' ) ) {
				wp_send_json_error();
			}

			$phrases = shedform_fetch_cloud_phrases();
			if ( false === $phrases ) {
				wp_send_json_error( __( 'フレーズの取得に失敗しました。ネットワーク接続を確認してください。', 'shed-form' ) );
			}

			wp_send_json_success( array(
				'phrases' => $phrases,
				'version' => get_option( 'shedform_phrases_cache_version', '' ),
				'count'   => count( $phrases ),
			) );
		}

		/**
		 * AJAX 接続テスト。ブラウザから admin-ajax.php に到達できるか確認する。
		 */
		public static function ajax_connectivity_test(): void {
			check_ajax_referer( 'shedform_admin_nonce', 'nonce' );
			if ( ! current_user_can( 'manage_options' ) ) {
				wp_send_json_error( null, 403 );
			}
			wp_send_json_success();
		}

		/**
		 * Google Chat テスト送信。
		 */
		public static function ajax_test_gchat(): void {
			check_ajax_referer( 'shedform_admin_nonce', 'nonce' );

			if ( ! current_user_can( 'manage_options' ) ) {
				wp_send_json_error( esc_html__( '権限がありません。', 'shed-form' ), 403 );
			}

			$webhook  = esc_url_raw( wp_unslash( $_POST['gchat_webhook'] ?? '' ) );
			$body_raw = sanitize_textarea_field( wp_unslash( $_POST['gchat_body'] ?? '' ) );

			if ( empty( $webhook ) ) {
				wp_send_json_error( esc_html__( 'Webhook URL が入力されていません。', 'shed-form' ) );
			}

			$message = ! empty( $body_raw ) ? $body_raw : shedform_get_default_gchat_body();

			$host = wp_parse_url( home_url(), PHP_URL_HOST );

			$message = str_replace(
				array( '{site_name}', '{site_url}', '{domain}', '{date}', '{serial}', '{form_name}', '{status}', '{submission_url}', '{all_fields}', '{spam_score}', '{subject}' ),
				array(
					get_bloginfo( 'name' ),
					home_url(),
					$host ? $host : '',
					wp_date( 'Y-m-d H:i:s' ),
					'TEST-000001',
					__( 'テストフォーム', 'shed-form' ),
					__( '通常', 'shed-form' ),
					admin_url( 'admin.php?page=shedform-submissions' ),
					__( 'お名前: テスト 太郎', 'shed-form' ) . "\n" . __( 'メールアドレス: test@example.com', 'shed-form' ),
					'0',
					'',
				),
				$message
			);

			// 未置換のプレースホルダを除去
			$message = preg_replace( '/\{[a-zA-Z0-9_]+\}/', '', $message );

			/* translators: test prefix prepended to Google Chat test messages */
			$prefix   = __( '[テスト送信] ', 'shed-form' );
			$response = wp_remote_post(
				$webhook,
				array(
					'headers' => array( 'Content-Type' => 'application/json; charset=utf-8' ),
					'body'    => wp_json_encode( array( 'text' => $prefix . $message ) ),
					'timeout' => 10,
				)
			);

			if ( is_wp_error( $response ) ) {
				wp_send_json_error( esc_html( $response->get_error_message() ) );
			}

			$code = wp_remote_retrieve_response_code( $response );
			if ( $code >= 200 && $code < 300 ) {
				wp_send_json_success( esc_html__( 'テスト通知を送信しました。', 'shed-form' ) );
			} else {
				wp_send_json_error(
					sprintf(
						/* translators: %d: HTTP response code */
						esc_html__( '送信に失敗しました（HTTP %d）。Webhook URL を確認してください。', 'shed-form' ),
						(int) $code
					)
				);
			}
		}

		/**
		 * LINE テスト送信。
		 */
		public static function ajax_test_line(): void {
			check_ajax_referer( 'shedform_admin_nonce', 'nonce' );

			if ( ! current_user_can( 'manage_options' ) ) {
				wp_send_json_error( esc_html__( '権限がありません。', 'shed-form' ), 403 );
			}

			$token    = sanitize_text_field( wp_unslash( $_POST['line_channel_token'] ?? '' ) );
			$to       = sanitize_text_field( wp_unslash( $_POST['line_user_id'] ?? '' ) );
			$body_raw = sanitize_textarea_field( wp_unslash( $_POST['line_body'] ?? '' ) );

			if ( empty( $token ) ) {
				wp_send_json_error( esc_html__( 'チャンネルアクセストークンが入力されていません。', 'shed-form' ) );
			}
			if ( empty( $to ) ) {
				wp_send_json_error( esc_html__( '送信先ユーザーIDが入力されていません。', 'shed-form' ) );
			}

			$message = ! empty( $body_raw ) ? $body_raw : shedform_get_default_line_body();
			$host    = wp_parse_url( home_url(), PHP_URL_HOST );

			$message = str_replace(
				array( '{site_name}', '{site_url}', '{domain}', '{date}', '{serial}', '{form_name}', '{status}', '{submission_url}', '{all_fields}', '{spam_score}', '{subject}' ),
				array(
					get_bloginfo( 'name' ),
					home_url(),
					$host ? $host : '',
					wp_date( 'Y-m-d H:i:s' ),
					'TEST-000001',
					__( 'テストフォーム', 'shed-form' ),
					__( '通常', 'shed-form' ),
					admin_url( 'admin.php?page=shedform-submissions' ),
					__( 'お名前: テスト 太郎', 'shed-form' ) . "\n" . __( 'メールアドレス: test@example.com', 'shed-form' ),
					'0',
					'',
				),
				$message
			);

			// 未置換のプレースホルダを除去
			$message = preg_replace( '/\{[a-zA-Z0-9_]+\}/', '', $message );

			/* translators: test prefix prepended to LINE test messages */
			$prefix   = __( '[テスト送信] ', 'shed-form' );
			$response = wp_remote_post(
				'https://api.line.me/v2/bot/message/push',
				array(
					'headers' => array(
						'Content-Type'  => 'application/json; charset=utf-8',
						'Authorization' => 'Bearer ' . $token,
					),
					'body'    => wp_json_encode( array(
						'to'       => $to,
						'messages' => array(
							array( 'type' => 'text', 'text' => $prefix . $message ),
						),
					) ),
					'timeout' => 10,
				)
			);

			if ( is_wp_error( $response ) ) {
				wp_send_json_error( esc_html( $response->get_error_message() ) );
			}

			$code = wp_remote_retrieve_response_code( $response );
			if ( $code >= 200 && $code < 300 ) {
				wp_send_json_success( esc_html__( 'テスト通知を送信しました。', 'shed-form' ) );
			} else {
				$body_json = json_decode( wp_remote_retrieve_body( $response ), true );
				$detail    = is_array( $body_json ) && isset( $body_json['message'] )
					? $body_json['message']
					: '';
				wp_send_json_error(
					sprintf(
						/* translators: 1: HTTP response code, 2: error detail */
						esc_html__( '送信に失敗しました（HTTP %1$d）。%2$s', 'shed-form' ),
						(int) $code,
						esc_html( $detail )
					)
				);
			}
		}
	}
}
