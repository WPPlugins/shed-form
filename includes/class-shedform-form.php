<?php
defined( 'ABSPATH' ) || exit;

if ( ! class_exists( 'Shedform_Form' ) ) {

	class Shedform_Form {

		/**
		 * ショートコードのコールバック
		 *
		 * @param array|string $atts ショートコード属性
		 * @return string フォームHTML
		 */
		public static function shortcode( $atts = [] ): string {
			// フォームページでのみCSS/JSを読み込む
			shedform_enqueue_assets();

			$atts = shortcode_atts( [
				'id' => 0,
			], $atts, 'shedform_form' );

			$form_id = absint( $atts['id'] );

			// id未指定またはid=0の場合はデフォルトフォームを使用
			if ( $form_id === 0 ) {
				$form_id = Shedform_Form_Manager::ensure_default_form();
			}

			$form = Shedform_Form_Manager::get( $form_id );
			if ( ! $form || (int) $form['status'] !== 1 ) {
				return '';
			}

			$fields = Shedform_Field_Manager::get_by_form( $form_id );
			if ( empty( $fields ) ) {
				return '';
			}

			$rows     = Shedform_Row_Manager::get_by_form( $form_id );
			$settings = Shedform_Settings::get_all( $form_id );

			// 有効期限チェック
			$expiry_message = self::check_expiry( $settings );
			if ( $expiry_message !== '' ) {
				return $expiry_message;
			}

			// POST 処理中は同一フォームの2回目以降の呼び出しに1回目の出力を返す（ショートコード重複対策）
			static $step_cache = [];
			$step = sanitize_text_field( wp_unslash( $_POST['shedform_step'] ?? '' ) ); // phpcs:ignore WordPress.Security.NonceVerification.Missing -- nonce verified downstream
			if ( ! empty( $step ) && isset( $step_cache[ $form_id ] ) ) {
				return $step_cache[ $form_id ];
			}

			ob_start();
			self::handle_request( $form_id, $fields, $rows, $settings );
			$output = ob_get_clean();

			if ( ! empty( $step ) ) {
				$step_cache[ $form_id ] = $output;
			}

			return $output;
		}

		/**
		 * リクエストを処理してステップを制御する
		 */
		private static function handle_request( int $form_id, array $fields, array $rows, array $settings ): void {
			$step    = sanitize_text_field( wp_unslash( $_POST['shedform_step'] ?? '' ) ); // phpcs:ignore WordPress.Security.NonceVerification.Missing -- nonce verified in step_confirm/step_submit downstream
			$post_id = absint( $_POST['shedform_form_id'] ?? 0 ); // phpcs:ignore WordPress.Security.NonceVerification.Missing -- nonce verified downstream

			// 別フォームからのPOSTは無視
			if ( ! empty( $step ) && $post_id !== $form_id ) {
				self::render_input( $form_id, $fields, [], [], $rows, $settings );
				return;
			}

			// POST送信時も有効期限を再チェック（確認・送信ステップのバイパス防止）
			if ( ! empty( $step ) ) {
				$expiry_message = self::check_expiry( $settings );
				if ( $expiry_message !== '' ) {
					echo wp_kses_post( $expiry_message );
					return;
				}
			}

			switch ( $step ) {
				case 'confirm':
					self::step_confirm( $form_id, $fields, $rows, $settings );
					break;

				case 'complete':
					self::step_complete( $form_id, $fields, $rows, $settings );
					break;

				case 'back':
					self::step_back( $form_id, $fields, $rows, $settings );
					break;

				default:
					self::render_input( $form_id, $fields, [], [], $rows, $settings );
					break;
			}
		}

		/**
		 * 有効期限チェック（共通メソッド）
		 *
		 * @return string 期限外の場合はメッセージHTML、期限内なら空文字
		 */
		private static function check_expiry( array $settings ): string {
			if ( ( $settings['expiry_enabled'] ?? '0' ) !== '1' ) {
				return '';
			}

			$now = current_time( 'Y-m-d\TH:i' );

			if ( ! empty( $settings['expiry_start'] ) && $now < $settings['expiry_start'] ) {
				$msg = trim( wp_kses_post( $settings['expiry_before_message'] ?? '' ) );
				// メッセージが空でも、期限外は、必ず拒否する（空を返すと「期限内」と同じ扱いになり、表示も送信もできてしまう）。
				if ( '' === $msg ) {
					$msg = esc_html__( '受付開始前です。', 'shed-form' );
				}
				return '<div class="shedform-expiry-message">' . $msg . '</div>';
			}

			if ( ! empty( $settings['expiry_end'] ) && $now > $settings['expiry_end'] ) {
				$msg = trim( wp_kses_post( $settings['expiry_after_message'] ?? '' ) );
				// メッセージが空でも、期限外は、必ず拒否する（空を返すと「期限内」と同じ扱いになり、表示も送信もできてしまう）。
				if ( '' === $msg ) {
					$msg = esc_html__( '受付は終了しました。', 'shed-form' );
				}
				return '<div class="shedform-expiry-message">' . $msg . '</div>';
			}

			return '';
		}

		/**
		 * 確認ステップ
		 */
		private static function step_confirm( int $form_id, array $fields, array $rows, array $settings ): void {
			if ( ! isset( $_POST['shedform_nonce'] )
				|| ! wp_verify_nonce( sanitize_text_field( wp_unslash( $_POST['shedform_nonce'] ) ), 'shedform_input_' . $form_id ) ) {
				wp_die( esc_html__( 'セキュリティエラー', 'shed-form' ), 403 );
			}

			// サーバーの入力数の上限（max_input_vars）に達していたら、入力が捨てられた可能性があるため、受け付けない。
			// （PHP は、超えた分を、エラーなしで捨てるため、後ろの項目が、気づかれずに失われるのを防ぐ。）
			$shedform_received = shedform_count_post_vars( $_POST ); // phpcs:ignore WordPress.Security.NonceVerification.Missing -- nonce verified above; only the number of variables is counted
			$shedform_limit    = shedform_input_limit();
			if ( shedform_post_input_truncated( $shedform_received, $shedform_limit ) ) {
				shedform_record_input_limit_hit( $form_id, $shedform_received, $shedform_limit );
				$limit_msg = __( '入力項目が多すぎて、サーバーの設定の上限を超えたため、送信できませんでした。お手数ですが、このサイトの管理者にご連絡ください。', 'shed-form' );
				self::render_input( $form_id, $fields, array( 'general' => $limit_msg ), array(), $rows, $settings );
				return;
			}

			// ハニーポットチェック: ボットが非表示フィールドを埋めていれば強制ブロック（ユーザーには成功に見せるサイレントブロック）
			$honeypot_triggered = '' !== sanitize_text_field( wp_unslash( $_POST['shedform_confirm_name'] ?? '' ) );

			$raw_data = self::sanitize_input_for_display( $fields );

			// IPブロックリストチェック
			if ( shedform_is_blocked_ip( $form_id ) ) {
				$block_msg = __( 'アクセスが制限されています。', 'shed-form' );
				self::render_input( $form_id, $fields, array( 'general' => $block_msg ), $raw_data, $rows, $settings );
				return;
			}

			// レート制限チェック（カウント増加なし、判定のみ）
			if ( shedform_is_rate_limited( $form_id ) ) {
				$rate_msg = __( '送信回数の上限に達しました。しばらくしてから再度お試しください。', 'shed-form' );
				self::render_input( $form_id, $fields, array( 'general' => $rate_msg ), $raw_data, $rows, $settings );
				return;
			}

			$data = self::sanitize_input( $fields );

			// 条件分岐で非表示のフィールドを特定
			$hidden_keys = shedform_evaluate_hidden_field_keys( $fields, $data );

			$errors = Shedform_Validator::validate( $form_id, $fields, $data, $hidden_keys );

			// Turnstile を有効にしているのに、キーが未設定のときは、送信を受け付けない（検証なしで通さない）。
			if ( shedform_turnstile_blocks_submission( $form_id ) ) {
				/**
				 * Turnstile のキーが未設定で、送信を止めたとき。
				 *
				 * @param int $form_id フォームID
				 */
				do_action( 'shedform_turnstile_blocked', $form_id );
				$blocked_message = __( 'ただいま、このフォームを送信できません。お手数ですが、サイトの管理者にお問い合わせください。', 'shed-form' );
				self::render_input( $form_id, $fields, array( 'general' => $blocked_message ), $raw_data, $rows, $settings );
				return;
			}

			// Turnstile 検証（同一リクエスト内での重複検証を防止）
			if ( shedform_turnstile_enabled( $form_id ) ) {
				static $verified_tokens = [];
				$turnstile_token = sanitize_text_field( wp_unslash( $_POST['cf-turnstile-response'] ?? '' ) );

				if ( empty( $turnstile_token ) ) {
					if ( function_exists( 'shedturn_note_empty_token' ) ) {
						shedturn_note_empty_token( shedform_get_client_ip() );
					}
					$turnstile_error = Shedform_Settings::get( $form_id, 'error_turnstile' )
						?: esc_html__( 'セキュリティ検証に失敗しました。ページを再読み込みしてやり直してください。', 'shed-form' );
					self::render_input( $form_id, $fields, array( 'general' => $turnstile_error ), $raw_data, $rows, $settings );
					return;
				}

				$token_hash = hash( 'sha256', $turnstile_token );
				if ( ! in_array( $token_hash, $verified_tokens, true ) ) {
					if ( ! shedform_verify_turnstile( $turnstile_token, shedform_get_client_ip() ) ) {
						$turnstile_error = Shedform_Settings::get( $form_id, 'error_turnstile' )
							?: esc_html__( 'セキュリティ検証に失敗しました。ページを再読み込みしてやり直してください。', 'shed-form' );
						self::render_input( $form_id, $fields, array( 'general' => $turnstile_error ), $raw_data, $rows, $settings );
						return;
					}
					$verified_tokens[] = $token_hash;
				}
			}

			// スパムスコア判定
			$spam_result = shedform_calculate_spam_score( $form_id, $data, $fields );
			$spam_action = shedform_get_spam_action( $form_id, $spam_result['score'] );

			// ハニーポットが埋まっていた場合はスパムスコアに関係なく強制ブロック
			if ( $honeypot_triggered ) {
				$spam_action = 'block';
			}

			if ( ! empty( $errors ) ) {
				// エラー時は表示用データ（sanitize_text_field済み）を渡す
				self::render_input( $form_id, $fields, $errors, $raw_data, $rows, $settings );
				return;
			}

			$data = self::normalize_values( $fields, $data );

			// 非表示フィールドの値をセッションデータから除外（確認画面・メール・DB保存に含めない）
			foreach ( $hidden_keys as $hk ) {
				unset( $data[ $hk ] );
			}

			// ファイルアップロード処理
			$rejected_files = array();
			// 条件分岐で非表示のファイル欄は、処理しない（確認画面・メール・DB に含めない設計。改変した送信で、非表示の欄にファイルを付けても、受け付けない）
			$upload_fields  = array_values( array_filter( $fields, static fn( $f ) => ! in_array( $f['field_key'], $hidden_keys, true ) ) );
			$uploaded_files = shedform_handle_file_uploads( $upload_fields, $rejected_files );

			// 1 つでも拒否されたファイルがあれば、受け付けた分も捨てて、理由つきで入力画面に戻す
			$file_upload_errors = array();
			foreach ( $upload_fields as $_field ) {
				if ( 'file' !== $_field['field_type'] ) {
					continue;
				}
				$_fkey     = $_field['field_key'];
				$submitted = shedform_file_field_has_upload( $_fkey );
				if ( ! empty( $rejected_files[ $_fkey ] ) ) {
					$file_upload_errors[ $_fkey ] = shedform_format_rejected_files( $rejected_files[ $_fkey ] );
				} elseif ( $submitted && empty( $uploaded_files[ $_fkey ] ) ) {
					$file_upload_errors[ $_fkey ] = __( 'ファイルが拒否されました。ファイルの形式またはサイズを確認してください。', 'shed-form' );
				}
			}
			if ( ! empty( $file_upload_errors ) ) {
				shedform_cleanup_uploaded_files( $uploaded_files, $fields );
				self::render_input( $form_id, $fields, $file_upload_errors, $raw_data, $rows, $settings );
				return;
			}

			foreach ( $uploaded_files as $file_key => $file_info ) {
				$data[ $file_key ] = $file_info;
			}

			// フォームID・スパム情報をトークンに紐付け（フォームをまたいだトークン流用を防止）
			$data['_shedform_form_id']      = $form_id;
			$data['_shedform_spam_score']   = $spam_result['score'];
			$data['_shedform_spam_reasons'] = $spam_result['reasons'];
			$data['_shedform_spam_action']  = $spam_action;

			// トークンベースで transient に保存
			$token = Shedform_Session::generate_token();
			Shedform_Session::set( $token, $data );

			self::render_confirm( $form_id, $fields, $data, $rows, $settings, $token );
		}

		/**
		 * 送信ステップ
		 */
		private static function step_complete( int $form_id, array $fields, array $rows, array $settings ): void {
			if ( ! isset( $_POST['shedform_nonce'] )
				|| ! wp_verify_nonce( sanitize_text_field( wp_unslash( $_POST['shedform_nonce'] ) ), 'shedform_confirm_' . $form_id ) ) {
				wp_die( esc_html__( 'セキュリティエラー', 'shed-form' ), 403 );
			}

			// レート制限チェック（送信完了時にカウント増加）
			if ( shedform_is_rate_limited( $form_id ) ) {
				// 完了しない場合も、確認画面の途中データ（入力内容）を、すぐに破棄する（期限まで残さない）。
				Shedform_Session::destroy( sanitize_text_field( wp_unslash( $_POST['shedform_token'] ?? '' ) ) );
				$rate_msg = __( '送信回数の上限に達しました。しばらくしてから再度お試しください。', 'shed-form' );
				self::render_input( $form_id, $fields, [ 'general' => $rate_msg ], [], $rows, $settings );
				return;
			}

			$token  = sanitize_text_field( wp_unslash( $_POST['shedform_token'] ?? '' ) );
			$values = Shedform_Session::get( $token );
			// 取得直後にトークンを無効化してリプレイアタックを防止
			Shedform_Session::destroy( $token );
			if ( empty( $values ) ) {
				$session_msg = Shedform_Settings::get( $form_id, 'error_session' );
				if ( empty( $session_msg ) ) {
					$session_msg = __( 'セッションが切れました。お手数ですが再度入力してください。', 'shed-form' );
				}
				self::render_input( $form_id, $fields, [ 'general' => $session_msg ], [], $rows, $settings );
				return;
			}

			// フォームIDが一致することを検証（フォームAのトークンでフォームBへ送信するロジックバイパスを防止）
			if ( (int) ( $values['_shedform_form_id'] ?? 0 ) !== $form_id ) {
				$session_msg = Shedform_Settings::get( $form_id, 'error_session' );
				if ( empty( $session_msg ) ) {
					$session_msg = __( 'セッションが切れました。お手数ですが再度入力してください。', 'shed-form' );
				}
				self::render_input( $form_id, $fields, [ 'general' => $session_msg ], [], $rows, $settings );
				return;
			}
			unset( $values['_shedform_form_id'] );

			// セッション検証を通過したリクエストのみカウント
			shedform_increment_rate_count( $form_id );

			// スパム情報を取得して削除
			$spam_score   = (int) ( $values['_shedform_spam_score'] ?? 0 );
			$spam_reasons = $values['_shedform_spam_reasons'] ?? array();
			$spam_action  = $values['_shedform_spam_action'] ?? 'allow';
			unset( $values['_shedform_spam_score'], $values['_shedform_spam_reasons'], $values['_shedform_spam_action'] );

			// ファイル添付フィールドの表示用値をメーラーに渡す（ファイル名のみ）
			// 同時に添付ファイルのパス一覧を収集する
			$mail_values    = $values;
			$attachment_paths = array();
			foreach ( $fields as $field ) {
				if ( 'file' === $field['field_type'] ) {
					$fkey = $field['field_key'];
					if ( isset( $values[ $fkey ] ) && is_array( $values[ $fkey ] ) ) {
						$file_names = array();
						foreach ( $values[ $fkey ] as $fi ) {
							if ( is_array( $fi ) ) {
								if ( isset( $fi['name'] ) ) {
									$file_names[] = $fi['name'];
								}
								if ( ! empty( $fi['file'] ) && file_exists( $fi['file'] ) ) {
									$attachment_paths[] = $fi['file'];
								}
							}
						}
						$mail_values[ $fkey ] = implode( "\n", $file_names );
					}
				}
			}

			// メーラー準備（シリアル番号の取得に必要）
			$mailer = new Shedform_Mailer( $form_id, $fields, $mail_values );
			$mailer->set_attachments( $attachment_paths );
			$serial = $mailer->get_serial();

			// スパムアクションに応じたステータス決定
			$db_status = match ( $spam_action ) {
				'hold'  => 9,
				'block' => 10,
				default => 0,
			};

			// 全ケースでDB保存（ブロックも保存）
			$submission_id = 0;
			if ( '0' !== Shedform_Settings::get( $form_id, 'save_submission', '1' ) ) {
				$submission_id = shedform_save_submission( $form_id, $fields, $values, $serial );

				// スパム情報をsubmissionに記録
				if ( $submission_id > 0 && ( $spam_score > 0 || $db_status > 0 ) ) {
					global $wpdb;
					$table = $wpdb->prefix . 'shedform_submissions';
					$wpdb->update( // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching
						$table,
						array(
							'spam_score'   => $spam_score,
							'spam_reasons' => ! empty( $spam_reasons ) ? wp_json_encode( $spam_reasons ) : null,
							'status'       => $db_status,
						),
						array( 'id' => $submission_id ),
						array( '%d', '%s', '%d' ),
						array( '%d' )
					);
				}
			}

			// ファイルをサーバーに永続保存する場合
			$file_save = Shedform_Settings::get( $form_id, 'file_save_to_server', '0' );
			if ( '1' === $file_save && $submission_id > 0 && ! empty( $attachment_paths ) ) {
				shedform_save_files_to_server( $form_id, $submission_id, $values, $fields );
			}

			$complete_msg = Shedform_Settings::get( $form_id, 'complete_message' );
			if ( empty( $complete_msg ) ) {
				$complete_msg = __( 'お問い合わせありがとうございます。', 'shed-form' )
					. "\n" . __( '内容を確認のうえ、担当者よりご連絡いたします。', 'shed-form' );
			}

			// ブロック → サイレント完了（メール送信なし）
			if ( 'block' === $spam_action ) {
				shedform_cleanup_uploaded_files( $values, $fields );
				self::render_complete( $form_id, $complete_msg, '', $values, $submission_id );
				return;
			}

			// 保留 → サイレント完了（管理者に保留通知のみ）
			if ( 'hold' === $spam_action ) {
				shedform_cleanup_uploaded_files( $values, $fields );
				shedform_send_hold_notification( $form_id, $submission_id, array(
					'score'   => $spam_score,
					'reasons' => $spam_reasons,
				) );
				shedform_send_gchat_notification( $form_id, $mailer, 'hold', $submission_id, $spam_score );
				shedform_send_line_notification( $form_id, $mailer, 'hold', $submission_id, $spam_score );
				self::render_complete( $form_id, $complete_msg, '', $values, $submission_id );
				return;
			}

			// 通常送信（allow）のみメールを送る
			$mailer->set_submission_id( $submission_id );

			if ( Shedform_Settings::get( $form_id, 'admin_mail_enabled', '1' ) === '1' ) {
				$admin_sent = $mailer->send_admin_notification();
				if ( ! $admin_sent && defined( 'WP_DEBUG' ) && WP_DEBUG ) {
					error_log( '[Shed Form] 管理者通知メールの送信に失敗しました。form_id: ' . $form_id ); // phpcs:ignore WordPress.PHP.DevelopmentFunctions.error_log_error_log
				}
			}

			if ( Shedform_Settings::get( $form_id, 'reply_mail_enabled', '1' ) === '1' ) {
				$reply_sent = $mailer->send_auto_reply();
				if ( ! $reply_sent && defined( 'WP_DEBUG' ) && WP_DEBUG ) {
					error_log( '[Shed Form] 自動返信メールの送信に失敗しました。form_id: ' . $form_id ); // phpcs:ignore WordPress.PHP.DevelopmentFunctions.error_log_error_log
				}
			}

			shedform_send_gchat_notification( $form_id, $mailer, 'allow', $submission_id, $spam_score );
			shedform_send_line_notification( $form_id, $mailer, 'allow', $submission_id, $spam_score );

			// メール送信完了後にアップロードファイルを削除
			shedform_cleanup_uploaded_files( $values, $fields );

			self::render_complete( $form_id, $complete_msg, $serial, $values, $submission_id );
		}

		/**
		 * 戻るステップ
		 */
		private static function step_back( int $form_id, array $fields, array $rows, array $settings ): void {
			if ( ! isset( $_POST['shedform_nonce'] )
				|| ! wp_verify_nonce( sanitize_text_field( wp_unslash( $_POST['shedform_nonce'] ) ), 'shedform_confirm_' . $form_id ) ) {
				wp_die( esc_html__( 'セキュリティエラー', 'shed-form' ), 403 );
			}

			$token  = sanitize_text_field( wp_unslash( $_POST['shedform_token'] ?? '' ) );
			$values = Shedform_Session::get( $token );

			// 戻る時にアップロード済みファイルを削除（再送信時に再アップロード）
			shedform_cleanup_uploaded_files( $values, $fields );
			foreach ( $fields as $field ) {
				if ( 'file' === $field['field_type'] ) {
					unset( $values[ $field['field_key'] ] );
				}
			}
			Shedform_Session::destroy( $token );

			self::render_input( $form_id, $fields, [], $values, $rows, $settings );
		}

		/**
		 * バリデーション通過後の値を正規化する（ハイフン挿入など）
		 */
		private static function normalize_values( array $fields, array $data ): array {
			foreach ( $fields as $field ) {
				$key = $field['field_key'];
				if ( ! isset( $data[ $key ] ) || $data[ $key ] === '' ) {
					continue;
				}

				$rules = json_decode( $field['validation'] ?? '[]', true );
				if ( is_array( $rules ) && ! empty( $rules ) && ! isset( $rules[0] ) ) {
					$rules = shedform_convert_legacy_validation( $rules );
				}
				if ( ! is_array( $rules ) ) {
					continue;
				}

				foreach ( $rules as $rule_def ) {
					$rule  = $rule_def['rule'] ?? '';
					$param = $rule_def['value'] ?? null;

					// 郵便番号: 1234567 → 123-4567
					if ( $rule === 'char_type' && $param === 'zipcode' ) {
						$digits = preg_replace( '/[^0-9]/', '', $data[ $key ] );
						if ( strlen( $digits ) === 7 ) {
							$data[ $key ] = substr( $digits, 0, 3 ) . '-' . substr( $digits, 3 );
						}
					}

					// 電話番号: ハイフン付きに正規化
					if ( $rule === 'tel_type' ) {
						$digits = preg_replace( '/[^0-9]/', '', $data[ $key ] );
						$data[ $key ] = self::format_phone_number( $digits, $param );
					}
				}
			}

			return $data;
		}

		/**
		 * 電話番号をハイフン付きにフォーマットする
		 */
		private static function format_phone_number( string $digits, ?string $tel_type ): string {
			$len = strlen( $digits );

			// 携帯電話: 090-1234-5678（11桁、0[789]0始まり）
			if ( $len === 11 && preg_match( '/^0[789]0/', $digits ) ) {
				return substr( $digits, 0, 3 ) . '-' . substr( $digits, 3, 4 ) . '-' . substr( $digits, 7 );
			}

			// フリーダイヤル 0120: 0120-123-456（10桁）
			if ( $len === 10 && str_starts_with( $digits, '0120' ) ) {
				return substr( $digits, 0, 4 ) . '-' . substr( $digits, 4, 3 ) . '-' . substr( $digits, 7 );
			}

			// フリーダイヤル 0800: 0800-123-4567（11桁）
			if ( $len === 11 && str_starts_with( $digits, '0800' ) ) {
				return substr( $digits, 0, 4 ) . '-' . substr( $digits, 4, 3 ) . '-' . substr( $digits, 7 );
			}

			// 固定電話（10桁）: エリアコード長が可変のため元の入力を尊重
			// ハイフンが既にある場合はそのまま、ない場合は数字のみ返す
			return $digits;
		}

		/**
		 * 入力データをサニタイズする
		 */
		private static function sanitize_input( array $fields ): array {
			$data = [];
			// phpcs:disable WordPress.Security.NonceVerification.Missing,WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- private method; nonce verified by step_confirm/step_submit callers; each field sanitized per-type below
			foreach ( $fields as $field ) {
				$key  = $field['field_key'];
				$type = $field['field_type'];

				// ファイル添付はshedform_handle_file_uploadsで別途処理
				if ( $type === 'file' ) {
					continue;
				}

				// 値を持たない種類（拡張が追加した表示専用の種類）は、値を作らない
				if ( shedform_is_display_only_field( $field ) ) {
					continue;
				}

				// consent / radio は未選択時に$_POSTに含まれないため常にセット
				if ( $type === 'consent' || $type === 'radio' ) {
					$data[ $key ] = sanitize_text_field( shedform_posted_string( $key ) );
					continue;
				}

				// checkbox は未選択時に$_POSTに含まれないため空配列をセット
				if ( $type === 'checkbox' && ! array_key_exists( $key, $_POST ) ) {
					$data[ $key ] = [];
					continue;
				}

				if ( ! array_key_exists( $key, $_POST ) ) {
					$data[ $key ] = '';
					continue;
				}

				switch ( $type ) {
					case 'email':
						// sanitize_email は、形式が違う値を黙って空にし、メール形式のエラーを出せなくする。文字のクリーンアップだけにして、形式は検証（is_email）で確かめる。
						$data[ $key ] = shedform_clean_text( shedform_posted_string( $key ) );
						break;

					case 'textarea':
						$data[ $key ] = mb_substr( shedform_clean_text( shedform_posted_string( $key ), true ), 0, 20000 );
						break;

					case 'number':
						$data[ $key ] = sanitize_text_field( shedform_posted_string( $key ) );
						break;

					case 'checkbox':
						$raw = wp_unslash( $_POST[ $key ] ?? [] );
						if ( is_array( $raw ) ) {
							$data[ $key ] = array_values( array_unique( array_map( 'sanitize_text_field', $raw ) ) ); // 重複した値は数えない（改ざんで、最小・最大のチェック数をすり抜けさせない）
						} else {
							$data[ $key ] = [ sanitize_text_field( (string) $raw ) ];
						}
						break;

					case 'hidden':
						$data[ $key ] = sanitize_text_field( shedform_posted_string( $key ) );
						break;

					default:
						// 1 行の欄（text・tel・url・date など）。入力は、そのまま保存する（タグの除去・< の変換・%xx の除去をしない）
						$data[ $key ] = shedform_clean_text( shedform_posted_string( $key ) );
						break;
				}
			}
			// phpcs:enable WordPress.Security.NonceVerification.Missing,WordPress.Security.ValidatedSanitizedInput.InputNotSanitized
			return $data;
		}

		/**
		 * バリデーションエラー時の表示用に入力値を取得する。
		 * sanitize_email()はメール形式でない値を空にするため、
		 * 表示用にはsanitize_text_field()で保持する。
		 */
		private static function sanitize_input_for_display( array $fields ): array {
			$data = [];
			// phpcs:disable WordPress.Security.NonceVerification.Missing,WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- private method; nonce verified by calling functions; all values sanitized per-type in loop body
			foreach ( $fields as $field ) {
				$key  = $field['field_key'];
				$type = $field['field_type'];

				if ( $type === 'file' || shedform_is_display_only_field( $field ) ) {
					continue;
				}

				if ( $type === 'checkbox' ) {
					$raw = wp_unslash( $_POST[ $key ] ?? [] );
					$data[ $key ] = is_array( $raw )
						? array_map( 'sanitize_text_field', $raw )
						: [ sanitize_text_field( (string) $raw ) ];
					continue;
				}

				if ( $type === 'textarea' ) {
					$data[ $key ] = mb_substr( shedform_clean_text( shedform_posted_string( $key ), true ), 0, 20000 );
					continue;
				}

				$data[ $key ] = shedform_clean_text( shedform_posted_string( $key ) );
			}
			// phpcs:enable WordPress.Security.NonceVerification.Missing
			return $data;
		}

		/**
		 * 入力画面をレンダリングする
		 */
		private static function render_input( int $form_id, array $fields, array $errors = [], array $values = [], array $rows = [], array $settings = [] ): void {
			$layout_style   = $settings['layout_style'] ?? 'table';
			$label_width    = $settings['label_width'] ?? '30%';
			$required_badge = $settings['required_badge'] ?? 'badge';
			$optional_badge = $settings['optional_badge'] ?? 'badge';
			$required_text  = $settings['required_text'] ?? '必須';
			$optional_text  = $settings['optional_text'] ?? '任意';
			$fields_by_row  = self::group_fields_by_row( $fields );
			$settings       = shedform_filter_submit_labels( $settings, $form_id, $values );
			include SHEDFORM_DIR . 'templates/form-input.php';
		}

		/**
		 * 確認画面をレンダリングする
		 */
		private static function render_confirm( int $form_id, array $fields, array $values, array $rows = [], array $settings = [], string $token = '' ): void {
			$layout_style  = $settings['layout_style'] ?? 'table';
			$label_width   = $settings['label_width'] ?? '30%';
			$fields_by_row = self::group_fields_by_row( $fields );
			$settings      = shedform_filter_submit_labels( $settings, $form_id, $values );
			include SHEDFORM_DIR . 'templates/form-confirm.php';
		}

		/**
		 * 完了画面をレンダリングする
		 */
		private static function render_complete( int $form_id, string $complete_message, string $serial = '', array $values = [], int $submission_id = 0 ): void {
			$complete_message = shedform_filter_complete_message( $complete_message, $form_id, $values );
			$redirect_url     = shedform_filter_complete_redirect_url( $form_id, $values, $submission_id );
			// 受付番号を末尾に自動追加
			if ( ! empty( $serial ) ) {
				$complete_message .= sprintf(
					'<p class="shedform-serial-number">受付番号: <strong>%s</strong></p>',
					esc_html( $serial )
				);
			}
			include SHEDFORM_DIR . 'templates/form-complete.php';
		}

		/**
		 * フィールドを row_id でグループ化する
		 *
		 * @param array $fields フィールド配列
		 * @return array row_id => フィールド配列（col_indexでソート済み）
		 */
		private static function group_fields_by_row( array $fields ): array {
			$grouped = [];
			foreach ( $fields as $field ) {
				$row_id = (int) ( $field['row_id'] ?? 0 );
				$grouped[ $row_id ][] = $field;
			}
			// 各行内でcol_indexでソート
			foreach ( $grouped as &$row_fields ) {
				usort( $row_fields, function ( $a, $b ) {
					return ( (int) ( $a['col_index'] ?? 0 ) ) - ( (int) ( $b['col_index'] ?? 0 ) );
				} );
			}
			return $grouped;
		}

		/**
		 * 必須/任意バッジのHTMLを出力する
		 */
		public static function render_badge( bool $required, string $required_badge, string $optional_badge, string $required_text, string $optional_text ): string {
			if ( $required ) {
				switch ( $required_badge ) {
					case 'badge':
						return '<span class="shedform-badge shedform-badge-required">' . esc_html( $required_text ) . '</span>';
					case 'text':
						return '<span class="shedform-text-required">' . esc_html( $required_text ) . '</span>';
					case 'asterisk':
						return '<span class="shedform-asterisk">*</span>';
					default:
						return '';
				}
			} else {
				switch ( $optional_badge ) {
					case 'badge':
						return '<span class="shedform-badge shedform-badge-optional">' . esc_html( $optional_text ) . '</span>';
					case 'text':
						return '<span class="shedform-text-optional">' . esc_html( $optional_text ) . '</span>';
					default:
						return '';
				}
			}
		}

		/**
		 * フィールドの表示値を取得する（確認画面・メール用）
		 */
		public static function get_display_value( array $field, mixed $value ): string {
			if ( $value === '' || $value === null ) {
				return '';
			}

			$type = $field['field_type'];

			// ファイル添付フィールド
			if ( $type === 'file' && is_array( $value ) ) {
				$names = array();
				foreach ( $value as $fi ) {
					if ( is_array( $fi ) && isset( $fi['name'] ) ) {
						$names[] = $fi['name'];
					}
				}
				return implode( ', ', $names );
			}

			if ( $type === 'checkbox' && is_array( $value ) ) {
				$options = json_decode( $field['options'] ?? '[]', true ) ?: [];
				$labels  = [];
				foreach ( $value as $v ) {
					foreach ( $options as $opt ) {
						if ( $opt['value'] === $v ) {
							$labels[] = $opt['label'];
							break;
						}
					}
				}
				return implode( '、', $labels );
			}

			if ( $type === 'consent' ) {
				return $value ? __( '同意する', 'shed-form' ) : '';
			}

			if ( in_array( $type, [ 'select', 'radio' ], true ) ) {
				$options = json_decode( $field['options'] ?? '[]', true ) ?: [];
				foreach ( $options as $opt ) {
					if ( $opt['value'] === $value ) {
						return $opt['label'];
					}
				}
				return $value;
			}

			return (string) $value;
		}
	}
}

/**
 * 行のエラーを表示方式に応じて振り分ける
 *
 * @param int   $form_id    フォームID
 * @param array $row_fields 行に属するフィールド配列
 * @param array $errors     全フィールドのエラー配列
 * @return array{individual: array, row: array}
 */
function shedform_distribute_row_errors( int $form_id, array $row_fields, array $errors ): array {
	$position   = Shedform_Settings::get( $form_id, 'error_position', 'hybrid' );
	$row_errors = [];

	foreach ( $row_fields as $field ) {
		$key = $field['field_key'];
		if ( ! empty( $errors[ $key ] ) ) {
			$row_errors[ $key ] = $errors[ $key ];
		}
	}

	$error_count = count( $row_errors );

	if ( $error_count === 0 ) {
		return [ 'individual' => [], 'row' => [] ];
	}

	switch ( $position ) {
		case 'individual':
			return [ 'individual' => $row_errors, 'row' => [] ];

		case 'row':
			return [ 'individual' => [], 'row' => array_values( $row_errors ) ];

		case 'hybrid':
		default:
			if ( $error_count === 1 ) {
				return [ 'individual' => $row_errors, 'row' => [] ];
			} else {
				return [ 'individual' => [], 'row' => array_values( $row_errors ) ];
			}
	}
}
