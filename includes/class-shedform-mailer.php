<?php
defined( 'ABSPATH' ) || exit;

if ( ! class_exists( 'Shedform_Mailer' ) ) {

	class Shedform_Mailer {

		/** @var int フォームID */
		private int $form_id;

		/** @var array DBから取得したフィールド定義 */
		private array $fields;

		/** @var array field_key => 送信値 */
		private array $values;

		/** @var string 採番されたシリアル番号（空の場合あり） */
		private string $serial;

		/** @var bool 受付番号を使う設定なのに、番号を付けられなかったか（DB のエラー） */
		private bool $serial_failed = false;

		/** @var int|null 送信履歴ID（紐付け用） */
		private ?int $submission_id = null;

		/** @var array 添付ファイルパス一覧 */
		private array $attachments = array();

		public function __construct( int $form_id, array $fields, array $values ) {
			$this->form_id = $form_id;
			$this->fields  = $fields;
			$this->values  = $values;
			$this->serial  = $this->generate_serial();
		}

		/**
		 * 送信履歴IDをセットする
		 *
		 * @param int $submission_id 送信履歴ID
		 */
		public function set_submission_id( int $submission_id ): void {
			$this->submission_id = $submission_id;
		}

		/**
		 * 添付ファイルパスをセットする（shed-form アップロードディレクトリ配下のみ許可）
		 *
		 * @param array $paths ファイルパスの配列
		 */
		public function set_attachments( array $paths ): void {
			$base = realpath( shedform_get_upload_base_dir() );
			if ( ! $base ) {
				$this->attachments = array();
				return;
			}
			// Trailing separator prevents "shed-form-evil/" from matching the prefix.
			$allowed_base = rtrim( $base, DIRECTORY_SEPARATOR ) . DIRECTORY_SEPARATOR;
			$validated    = array();
			foreach ( $paths as $path ) {
				$real = realpath( $path );
				if ( $real && str_starts_with( $real, $allowed_base ) && is_file( $real ) ) {
					$validated[] = $real;
				}
			}
			$this->attachments = $validated;
		}

		/**
		 * 管理者通知メールを送信する
		 */
		public function send_admin_notification(): bool {
			$settings = shedform_filter_mail_settings( Shedform_Settings::get_all( $this->form_id ), $this->form_id, $this->values, 'admin' );

			$to_raw = ( ! empty( $settings['admin_email_to'] ) && is_string( $settings['admin_email_to'] ) )
				? $settings['admin_email_to']
				: (string) get_option( 'admin_email' );
			// カンマ区切りで、複数の宛先を指定できる。正しいメールアドレスだけを使い、重複は取り除く（1 つだけなら、従来と同じ）。
			$to_list = array_values(
				array_unique(
					array_filter(
						array_map( 'trim', explode( ',', str_replace( array( "\r", "\n" ), '', $to_raw ) ) ),
						'is_email'
					)
				)
			);
			$to = implode( ', ', $to_list );
			if ( empty( $to_list ) ) {
				if ( defined( 'WP_DEBUG' ) && WP_DEBUG ) {
					error_log( sprintf( '[Shed Form] Invalid admin_email_to for form_id=%d', $this->form_id ) ); // phpcs:ignore WordPress.PHP.DevelopmentFunctions.error_log_error_log
				}
				return false;
			}

			$default_subject = '[{site_name}] {subject}';
			$subject_template = ! empty( $settings['admin_email_subject'] )
				? $settings['admin_email_subject']
				: $default_subject;
			$subject = str_replace( array( "\r", "\n" ), ' ', $this->replace_variables( $subject_template ) );

			$default_body = "{site_name} にお問い合わせがありました。\n\n"
				. "──────────────────────────────\n"
				. "{all_fields}\n"
				. "──────────────────────────────\n\n"
				. "送信日時: {date}\n";
			if ( $this->serial !== '' ) {
				$default_body .= "受付番号: {serial}\n";
			}
			$body_template = ! empty( $settings['admin_email_body'] )
				? $settings['admin_email_body']
				: $default_body;
			$body = $this->replace_variables( $body_template );

			// 「入力内容を載せない」設定のとき、件名・本文を、入力値を含まない定型の通知にする（内容は、管理画面の送信履歴で確認する）。
			if ( '1' === (string) ( $settings['notify_no_content'] ?? '0' ) ) {
				$subject = str_replace( array( "\r", "\n" ), ' ', $this->replace_variables( '[{site_name}] 新しい送信がありました' ) . '（' . shedform_get_form_title( $this->form_id ) . '）' );
				$body    = $this->replace_variables( "{site_name} に新しい送信がありました。\n\n" ) . $this->no_content_body_lines();
			}

			$headers = array(
				'Content-Type: text/plain; charset=UTF-8',
				'From: ' . $this->get_from_header(),
			);

			// Reply-To: 設定値優先（{field_key} 形式のプレースホルダを展開）、未設定なら送信者のメールアドレス
			// MW WP Form 由来の admin_mail_reply_to に {Email} のようなフィールド参照が入るパターンを
			// 正しく解決するため replace_variables() を通す。改行除去はヘッダ注入対策として展開後に実施。
			$reply_to = ! empty( $settings['admin_email_reply_to'] )
				? $this->replace_variables( $settings['admin_email_reply_to'] )
				: $this->find_email_value();
			$reply_to = str_replace( array( "\r", "\n" ), '', $reply_to );
			if ( $reply_to && is_email( $reply_to ) ) {
				$headers[] = 'Reply-To: ' . $reply_to;
			}

			// CC
			if ( ! empty( $settings['admin_email_cc'] ) ) {
				$cc_list = array_map( 'trim', explode( ',', $settings['admin_email_cc'] ) );
				foreach ( $cc_list as $cc ) {
					if ( is_email( $cc ) ) {
						$headers[] = 'Cc: ' . $cc;
					}
				}
			}

			// BCC
			if ( ! empty( $settings['admin_email_bcc'] ) ) {
				$bcc_list = array_map( 'trim', explode( ',', $settings['admin_email_bcc'] ) );
				foreach ( $bcc_list as $bcc ) {
					if ( is_email( $bcc ) ) {
						$headers[] = 'Bcc: ' . $bcc;
					}
				}
			}

			$result = $this->send_plain( $to_list, $subject, $body, $headers, $this->attachments );

			if ( ! $result && defined( 'WP_DEBUG' ) && WP_DEBUG ) {
				error_log( // phpcs:ignore WordPress.PHP.DevelopmentFunctions.error_log_error_log
					sprintf(
						'[Shed Form] Admin notification failed for form_id=%d, to=%s',
						$this->form_id,
						$to
					)
				);
			}

			// メール送信ログを記録
			shedform_log_mail( array(
				'form_id'       => $this->form_id,
				'submission_id' => $this->submission_id,
				'mail_type'     => 'admin_notification',
				'to_email'      => $to,
				'cc_email'      => shedform_extract_header( $headers, 'Cc' ),
				'bcc_email'     => shedform_extract_header( $headers, 'Bcc' ),
				'from_header'   => ( shedform_extract_header( $headers, 'From' )[0] ?? '' ),
				'reply_to'      => ( shedform_extract_header( $headers, 'Reply-To' )[0] ?? '' ),
				'subject'       => $subject,
				'body'          => $body,
				'status'        => $result ? 'sent' : 'failed',
				'error_message' => $result ? null : 'wp_mail returned false',
			) );

			return $result;
		}

		/**
		 * 自動返信メールを送信する
		 */
		public function send_auto_reply(): bool {
			$settings = shedform_filter_mail_settings( Shedform_Settings::get_all( $this->form_id ), $this->form_id, $this->values, 'reply' );

			// TO: 設定値のテンプレート変数を展開、未設定なら最初のemailフィールド
			$to = ! empty( $settings['reply_email_to'] )
				? $this->replace_variables( $settings['reply_email_to'] )
				: $this->find_email_value();

			if ( ! $to || ! is_email( $to ) ) {
				return false;
			}

			$default_subject = '【{site_name}】お問い合わせを受け付けました';
			$subject_template = ! empty( $settings['reply_email_subject'] )
				? $settings['reply_email_subject']
				: $default_subject;
			$subject = str_replace( array( "\r", "\n" ), ' ', $this->replace_variables( $subject_template ) );

			$default_body = "この度はお問い合わせいただきありがとうございます。\n"
				. "以下の内容でお問い合わせを受け付けました。\n\n"
				. "──────────────────────────────\n"
				. "{all_fields}\n"
				. "──────────────────────────────\n\n"
				. "送信日時: {date}\n";
			if ( $this->serial !== '' ) {
				$default_body .= "受付番号: {serial}\n";
			}
			$default_body .= "\n内容を確認のうえ、担当者よりご連絡いたします。\n"
				. "しばらくお待ちくださいますようお願いいたします。\n\n"
				. "──────────────────────────────\n"
				. "{site_name}\n"
				. "{site_url}\n";

			$body_template = ! empty( $settings['reply_email_body'] )
				? $settings['reply_email_body']
				: $default_body;
			$body = $this->replace_variables( $body_template );

			$headers = array(
				'Content-Type: text/plain; charset=UTF-8',
				'From: ' . $this->get_from_header(),
			);

			// Reply-To: {field_key} プレースホルダ対応（admin 通知側と同じ挙動）
			$reply_to_addr = ! empty( $settings['reply_email_reply_to'] )
				? $this->replace_variables( $settings['reply_email_reply_to'] )
				: '';
			$reply_to_addr = str_replace( array( "\r", "\n" ), '', $reply_to_addr );
			if ( $reply_to_addr && is_email( $reply_to_addr ) ) {
				$headers[] = 'Reply-To: ' . $reply_to_addr;
			}

			// CC
			if ( ! empty( $settings['reply_email_cc'] ) ) {
				$cc_list = array_map( 'trim', explode( ',', $settings['reply_email_cc'] ) );
				foreach ( $cc_list as $cc ) {
					if ( is_email( $cc ) ) {
						$headers[] = 'Cc: ' . $cc;
					}
				}
			}

			// BCC
			if ( ! empty( $settings['reply_email_bcc'] ) ) {
				$bcc_list = array_map( 'trim', explode( ',', $settings['reply_email_bcc'] ) );
				foreach ( $bcc_list as $bcc ) {
					if ( is_email( $bcc ) ) {
						$headers[] = 'Bcc: ' . $bcc;
					}
				}
			}

			$result = $this->send_plain( $to, $subject, $body, $headers );

			if ( ! $result && defined( 'WP_DEBUG' ) && WP_DEBUG ) {
				error_log( // phpcs:ignore WordPress.PHP.DevelopmentFunctions.error_log_error_log
					sprintf(
						'[Shed Form] Auto-reply failed for form_id=%d, to=%s',
						$this->form_id,
						$to
					)
				);
			}

			// メール送信ログを記録
			shedform_log_mail( array(
				'form_id'       => $this->form_id,
				'submission_id' => $this->submission_id,
				'mail_type'     => 'auto_reply',
				'to_email'      => $to,
				'cc_email'      => shedform_extract_header( $headers, 'Cc' ),
				'bcc_email'     => shedform_extract_header( $headers, 'Bcc' ),
				'from_header'   => ( shedform_extract_header( $headers, 'From' )[0] ?? '' ),
				'reply_to'      => ( shedform_extract_header( $headers, 'Reply-To' )[0] ?? '' ),
				'subject'       => $subject,
				'body'          => $body,
				'status'        => $result ? 'sent' : 'failed',
				'error_message' => $result ? null : 'wp_mail returned false',
			) );

			return $result;
		}

		/**
		 * テンプレート変数を置換する
		 */
		/**
		 * メールを送る。送信の間だけ、wp_mail_content_type を text/plain に固定する。
		 *
		 * 入力は、そのまま保存し、タグを除かない（1.13.2〜）。他のプラグインが、サイト全体のメールを HTML に変えていても、
		 * このメールは、HTML として解釈されない（入力されたタグが効かない）。送信のあとは、固定を外す。
		 *
		 * @param string|string[] $to          宛先
		 * @param string[]        $attachments 添付
		 */
		private function send_plain( $to, string $subject, string $body, array $headers, array $attachments = array() ): bool {
			return shedform_mail_plain( $to, $subject, $body, $headers, $attachments );
		}

		/**
		 * テンプレートの差し込みを解決する。
		 *
		 * @param string        $template テンプレート
		 * @param callable|null $escape   入力された値（項目の値・{all_fields}）に、かける変換。出力先の記法を無効にするため
		 *                                （例: Google Chat の `<URL|文字>`）。メールは、text/plain なので、不要。
		 */
		public function replace_variables( string $template, ?callable $escape = null ): string {
			$replacements = array(
				'{site_name}'  => get_bloginfo( 'name' ),
				'{site_url}'   => home_url(),
				'{domain}'     => wp_parse_url( home_url(), PHP_URL_HOST ),
				'{date}'       => wp_date( 'Y-m-d H:i:s' ),
				'{serial}'     => $this->serial,
				'{all_fields}' => $escape ? (string) $escape( $this->build_all_fields() ) : $this->build_all_fields(),
			);

			// {subject} の置換（後方互換）
			$subject_value = '';
			if ( isset( $this->values['shedform_subject'] ) ) {
				$subject_value = $escape ? (string) $escape( (string) $this->values['shedform_subject'] ) : $this->values['shedform_subject'];
			}
			$replacements['{subject}'] = $subject_value;

			// 各フィールドのキーに対応する変数を置換
			foreach ( $this->fields as $field ) {
				$key = $field['field_key'] ?? '';
				if ( $key === '' ) {
					continue;
				}
				$value = $this->values[ $key ] ?? '';
				if ( is_array( $value ) ) {
					$value = implode( '、', $value );
				}
				$replacements[ '{' . $key . '}' ] = $escape ? (string) $escape( (string) $value ) : $value;
			}

			// 1 回で置換する（strtr）。str_replace に配列を渡すと、置換が順番に何度も行われ、入力値に含まれる {…} が、あとの置換で、もう一度展開されてしまう。
			return strtr( $template, array_map( 'strval', $replacements ) );
		}

		/**
		 * 全フィールドをテキストブロックとして組み立てる
		 * フロントエンドと同じ行順序（row sort_order → col_index）で出力する
		 */
		public function build_all_fields(): string {
			$lines = array();

			// 行の sort_order を取得してフィールドを行順に並び替え
			$rows = Shedform_Row_Manager::get_by_form( $this->form_id );
			$row_order = array();
			foreach ( $rows as $i => $row ) {
				$row_order[ (int) $row['id'] ] = $i;
			}

			$sorted_fields = $this->fields;
			usort( $sorted_fields, function ( $a, $b ) use ( $row_order ) {
				$a_row = $row_order[ (int) ( $a['row_id'] ?? 0 ) ] ?? 9999;
				$b_row = $row_order[ (int) ( $b['row_id'] ?? 0 ) ] ?? 9999;
				if ( $a_row !== $b_row ) {
					return $a_row - $b_row;
				}
				return ( (int) ( $a['col_index'] ?? 0 ) ) - ( (int) ( $b['col_index'] ?? 0 ) );
			} );

			foreach ( $sorted_fields as $field ) {
				$type = $field['field_type'] ?? '';
				$key  = $field['field_key'] ?? '';

				// hiddenフィールドと、値を持たない種類（表示専用）はスキップ
				if ( $type === 'hidden' || shedform_is_display_only_field( $field ) ) {
					continue;
				}

				$label = $field['label'] ?? $key;

				// fileフィールド（メール本文にはファイル名のみ記載）
				if ( $type === 'file' ) {
					$file_val = $this->values[ $key ] ?? '';
					if ( ! empty( $file_val ) ) {
						$lines[] = $label . ': ' . $file_val;
					}
					continue;
				}
				if ( ! array_key_exists( $key, $this->values ) ) {
					continue;
				}
				$value = $this->values[ $key ];
				$lines[] = $label . ': ' . Shedform_Form::get_display_value( $field, $value );
			}

			return implode( "\n", $lines );
		}

		/**
		 * シリアル番号を採番する
		 */
		private function generate_serial(): string {
			$enabled = Shedform_Settings::get( $this->form_id, 'serial_enabled' );
			if ( $enabled !== '1' ) {
				return '';
			}

			$prefix  = Shedform_Settings::get( $this->form_id, 'serial_prefix' ) ?: 'FORM';
			$digits  = (int) ( Shedform_Settings::get( $this->form_id, 'serial_digits' ) ?: 6 );

			// 1 増やした値を、同じ UPDATE の中で、この接続だけの値として受け取る（LAST_INSERT_ID( expr )）。
			// 増やす処理と読む処理を分けると、同時の送信で、同じ番号を読むため。
			global $wpdb;
			$table  = $wpdb->prefix . 'shedform_form_settings';
			$update = $wpdb->prepare(
				"UPDATE {$table} SET setting_value = LAST_INSERT_ID( GREATEST( COALESCE( CAST( setting_value AS SIGNED ), 0 ), 0 ) + 1 ) WHERE form_id = %d AND setting_key = 'serial_current'", // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- $table is built from $wpdb->prefix
				$this->form_id
			);
			$rows = $wpdb->query( $update ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching,WordPress.DB.PreparedSQL.NotPrepared,PluginCheck.Security.DirectDB.UnescapedDBParameter -- $update is built with $wpdb->prepare() above
			if ( 0 === $rows ) {
				// 番号の行が無い（取り込んだフォームなど）。無いときだけ作る（ほかの送信が先に作った行は上書きしない）。
				$wpdb->query( // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching,PluginCheck.Security.DirectDB.UnescapedDBParameter -- prepared; $table is built from $wpdb->prefix
					$wpdb->prepare(
						"INSERT IGNORE INTO {$table} ( form_id, setting_key, setting_value ) VALUES ( %d, 'serial_current', '0' )", // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- $table is built from $wpdb->prefix
						$this->form_id
					)
				);
				$rows = $wpdb->query( $update ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching,WordPress.DB.PreparedSQL.NotPrepared,PluginCheck.Security.DirectDB.UnescapedDBParameter -- $update is built with $wpdb->prepare() above
			}
			// DB直接更新でキャッシュが古くなるため無効化する
			Shedform_Settings::invalidate( $this->form_id );

			if ( 1 !== $rows ) {
				// DB のエラー。増えたかどうか分からない番号は出さない（送信は、呼び出し側で受け付けない）。
				$this->serial_failed = true;
				if ( defined( 'WP_DEBUG' ) && WP_DEBUG ) {
					error_log( '[Shed Form] 受付番号を付けられませんでした。form_id: ' . $this->form_id ); // phpcs:ignore WordPress.PHP.DevelopmentFunctions.error_log_error_log
				}
				return '';
			}

			$next = (int) $wpdb->get_var( 'SELECT LAST_INSERT_ID()' ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching
			if ( $next <= 0 ) {
				// 増えたことは確か。読み書きを振り分ける DB などで受け取れないときは、今までどおり読み直す。
				$next = (int) Shedform_Settings::get( $this->form_id, 'serial_current' );
			}
			if ( $next <= 0 ) {
				$this->serial_failed = true;
				return '';
			}

			$number_part = str_pad( (string) $next, $digits, '0', STR_PAD_LEFT );

			return $prefix . '-' . $number_part;
		}

		/**
		 * 受付番号を使う設定なのに、番号を付けられなかったか
		 */
		public function serial_failed(): bool {
			return $this->serial_failed;
		}

		/**
		 * 差出人ヘッダーを組み立てる
		 */
		private function get_from_header(): string {
			$from_name = Shedform_Settings::get( $this->form_id, 'admin_email_from_name' );
			if ( empty( $from_name ) ) {
				$from_name = get_bloginfo( 'name' );
			}
			$from_name = $this->replace_variables( $from_name );
			$from_name = str_replace( array( "\r", "\n" ), '', $from_name );
			// 差出人名に入力値を差し込む設定のとき、< > " があると、From ヘッダーが壊れて送信が失敗する（訪問者が通知を止められる）。除く。
			$from_name = trim( str_replace( array( '<', '>', '"' ), '', $from_name ) );

			$from_email = Shedform_Settings::get( $this->form_id, 'admin_email_from_email' );
			if ( empty( $from_email ) ) {
				$from_email = 'noreply@' . wp_parse_url( home_url(), PHP_URL_HOST );
			}
			$from_email = $this->replace_variables( $from_email );
			$from_email = sanitize_email( $from_email );

			// RFC 2047 MIME エンコードで非 ASCII 文字とヘッダー注入を防止
			$encoded_name = mb_encode_mimeheader( $from_name, 'UTF-8', 'B', "\r\n" );
			return sprintf( '%s <%s>', $encoded_name, $from_email );
		}

		/**
		 * 「入力内容を載せない」通知の本文（入力値を含まない）。
		 */
		private function no_content_body_lines(): string {
			$lines   = array();
			$lines[] = sprintf( '送信フォーム: %s', shedform_get_form_title( $this->form_id ) );
			$lines[] = '送信日時: ' . $this->replace_variables( '{date}' );
			if ( '' !== $this->serial ) {
				$lines[] = '受付番号: ' . $this->serial;
			}
			$url = $this->submission_id > 0
				? wp_nonce_url( admin_url( 'admin.php?page=shedform-submissions&action=view&id=' . (int) $this->submission_id ), 'shedform_view_' . (int) $this->submission_id )
				: admin_url( 'admin.php?page=shedform-submissions' );
			$lines[] = '';
			$lines[] = '入力内容は、この通知には含めていません。管理画面の送信履歴で確認してください。';
			$lines[] = $url;
			return implode( "\n", $lines ) . "\n";
		}

		/**
		 * シリアル番号を返す
		 */
		public function get_serial(): string {
			return $this->serial;
		}

		/**
		 * フィールド定義からメールアドレスの値を取得する
		 */
		private function find_email_value(): string {
			foreach ( $this->fields as $field ) {
				if ( ( $field['field_type'] ?? '' ) === 'email' ) {
					$key = $field['field_key'] ?? '';
					if ( $key !== '' && ! empty( $this->values[ $key ] ) ) {
						return $this->values[ $key ];
					}
				}
			}

			return '';
		}
	}
}
