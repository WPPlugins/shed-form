<?php
defined( 'ABSPATH' ) || exit;

if ( ! class_exists( 'Shedform_Validator' ) ) {

	/**
	 * フォーム入力値のバリデーション処理（複数ルール配列対応）
	 */
	class Shedform_Validator {

		const CARRIER_DOMAINS = [
			'docomo.ne.jp', 'dwmail.jp', 'didenko.com',
			'ezweb.ne.jp', 'au.com', 'uqmobile.jp',
			'softbank.ne.jp', 'vodafone.ne.jp', 'disney.ne.jp',
			'ymobile.ne.jp', 'emnet.ne.jp', 'emobile.ne.jp',
			'pdx.ne.jp', 'dti.ne.jp', 'willcom.com', 'y-mobile.ne.jp',
		];

		const CHAR_TYPE_PATTERNS = [
			'hiragana'            => '/^[ぁ-んー\s]+$/u',
			'katakana'            => '/^[ァ-ヶー\s]+$/u',
			'halfwidth_katakana'  => '/^[ｦ-ﾟ\s]+$/u',
			'katakana_all'        => '/^[ァ-ヶーｦ-ﾟ\s]+$/u',
			'hiragana_katakana'   => '/^[ぁ-んァ-ヶー\s]+$/u',
			'fullwidth'           => '/^[^\x{01}-\x{7E}\x{FF61}-\x{FF9F}]+$/u',
			'halfwidth'           => '/^[\x{01}-\x{7E}\x{FF61}-\x{FF9F}]+$/u',
			'halfwidth_alpha'     => '/^[a-zA-Z]+$/',
			'halfwidth_num'       => '/^[0-9]+$/',
			'halfwidth_alphanum'  => '/^[a-zA-Z0-9]+$/',
			'zipcode'             => '/^\d{3}-?\d{4}$/',
		];

		const TEL_TYPE_PATTERNS = [
			'jp_tel'       => '/^0\d{9,10}$/',
			'jp_mobile'    => '/^0[789]0\d{8}$/',
			'jp_fixed'     => '/^0(?!(?:[789]0|120|800|50|20|570|990))[1-9]\d{8}$/',
			'jp_freephone' => '/^0(?:120\d{6}|800\d{7})$/',
		];

		/**
		 * フォームデータをバリデーションする
		 *
		 * @param int   $form_id       フォームID
		 * @param array $fields        DBから取得したフィールド行の配列
		 * @param array $posted_values サニタイズ済み field_key => 値
		 * @return array エラー配列（field_key => メッセージ、空配列 = エラーなし）
		 */
		public static function validate( int $form_id, array $fields, array $posted_values, array $hidden_keys = [] ): array {
			$errors = [];

			foreach ( $fields as $field ) {
				$key = $field['field_key'];

				// 条件分岐で非表示のフィールドはバリデーションしない
				if ( in_array( $key, $hidden_keys, true ) ) {
					continue;
				}

				// fileフィールドは required のみサーバー側で検証（MIME・サイズはアップロード処理で実施済み）。
				// ファイル欄の値は $posted_values に入らない（$_FILES で別に受ける）ため、「POSTに存在しない項目を飛ばす」より前で判定する。
				if ( $field['field_type'] === 'file' ) {
					if ( self::is_required( $field ) && ! shedform_file_field_has_upload( $key ) ) {
						$errors[ $key ] = shedform_resolve_error_message( $form_id, $field, 'required', [
							'label' => $field['label'] ?? '',
						] );
					}
					continue;
				}

				// POSTに存在しないフィールドはスキップ
				if ( ! array_key_exists( $key, $posted_values ) ) {
					continue;
				}

				// hiddenフィールドはバリデーションしない
				if ( $field['field_type'] === 'hidden' ) {
					continue;
				}

				// consentフィールドは値が '1' でなければエラー（必須固定）
				if ( $field['field_type'] === 'consent' ) {
					$value = $posted_values[ $key ] ?? '';
					if ( $value !== '1' ) {
						$errors[ $key ] = shedform_resolve_error_message( $form_id, $field, 'required', [
							'label' => $field['label'] ?? '同意',
						] );
					}
					continue;
				}

				$value = $posted_values[ $key ];
				$error = shedform_validate_field( $form_id, $field, $value, $posted_values );
				if ( $error !== '' ) {
					$errors[ $key ] = $error;
				}
			}

			return $errors;
		}

		/**
		 * 必須の指定があるか（required 列、または検証ルールの required。テキスト欄の扱いと同じ）。
		 *
		 * @param array $field フィールド行
		 */
		private static function is_required( array $field ): bool {
			if ( ! empty( $field['required'] ) ) {
				return true;
			}
			$rules = json_decode( $field['validation'] ?? '[]', true );
			if ( is_array( $rules ) && ! empty( $rules ) && ! isset( $rules[0] ) ) {
				$rules = shedform_convert_legacy_validation( $rules );
			}
			foreach ( is_array( $rules ) ? $rules : [] as $r ) {
				if ( ( $r['rule'] ?? '' ) === 'required' ) {
					return true;
				}
			}
			return false;
		}
	}
}

if ( ! function_exists( 'shedform_validate_field' ) ) {

	/**
	 * フィールドのバリデーションを実行する（複数ルール対応・セクション31-5）
	 *
	 * @param int   $form_id    フォームID
	 * @param array $field      フィールド行
	 * @param mixed $value      入力値
	 * @param array $all_values 全フィールドの入力値
	 * @return string エラーメッセージ（空文字 = エラーなし）
	 */
	function shedform_validate_field( int $form_id, array $field, $value, array $all_values ): string {
		$rules = json_decode( $field['validation'] ?? '[]', true );

		// レガシー形式（オブジェクト）を配列形式に変換
		if ( is_array( $rules ) && ! empty( $rules ) && ! isset( $rules[0] ) ) {
			$rules = shedform_convert_legacy_validation( $rules );
		}
		if ( ! is_array( $rules ) ) {
			$rules = [];
		}

		// required フラグが DB で ON だが rules に required がない場合は先頭に追加
		$has_required_rule = false;
		foreach ( $rules as $r ) {
			if ( ( $r['rule'] ?? '' ) === 'required' ) {
				$has_required_rule = true;
				break;
			}
		}
		if ( ! $has_required_rule && ! empty( $field['required'] ) ) {
			array_unshift( $rules, [ 'rule' => 'required' ] );
		}

		// ルールを順番に実行（最初のエラーで停止）
		foreach ( $rules as $rule_def ) {
			$rule    = $rule_def['rule'] ?? '';
			$param   = $rule_def['value'] ?? null;
			$message = $rule_def['message'] ?? '';

			$error = shedform_apply_rule( $rule, $param, $value, $all_values, $field );

			if ( ! empty( $error ) ) {
				// カスタムメッセージがあればそれを使う、なければ3段階解決
				if ( ! empty( $message ) ) {
					return str_replace(
						[ '{label}', '{min}', '{max}' ],
						[ $field['label'] ?? '', $param, $param ],
						$message
					);
				}
				return shedform_resolve_error_message( $form_id, $field, $rule, [
					'min'   => $param,
					'max'   => $param,
					'value' => $param,
					'label' => $field['label'] ?? '',
				] );
			}
		}

		// フィールドタイプ固有の暗黙チェック（空値以外）
		if ( $value === '' || $value === null || ( is_array( $value ) && empty( $value ) ) ) {
			return '';
		}

		$field_type = $field['field_type'];

		// email 形式チェック
		// is_email() は、ローカル部の先頭・末尾・連続するドット（a..b@example.com など）を許すが、メールサーバーは拒否する。
			if ( $field_type === 'email' && ( ! is_email( $value ) || preg_match( '/^\.|\.\.|\.@/', (string) $value ) ) ) {
			return shedform_resolve_error_message( $form_id, $field, 'email' );
		}

		// number 数値チェック
		if ( $field_type === 'number' && ! is_numeric( $value ) ) {
			return shedform_resolve_error_message( $form_id, $field, 'number' );
		}

		// date フォーマットチェック
		if ( $field_type === 'date' ) {
			$dt = \DateTime::createFromFormat( 'Y-m-d', $value );
			if ( ! $dt || $dt->format( 'Y-m-d' ) !== $value ) {
				return shedform_resolve_error_message( $form_id, $field, 'date' );
			}
		}

		// select / radio 選択肢チェック
		if ( in_array( $field_type, [ 'select', 'radio' ], true ) ) {
			$options      = json_decode( $field['options'] ?? '[]', true ) ?: [];
			$valid_values = array_column( $options, 'value' );
			if ( ! in_array( $value, $valid_values, true ) ) {
				return shedform_resolve_error_message( $form_id, $field, 'select' );
			}
		}

		// checkbox 選択肢チェック
		if ( $field_type === 'checkbox' && is_array( $value ) ) {
			$options      = json_decode( $field['options'] ?? '[]', true ) ?: [];
			$valid_values = array_column( $options, 'value' );
			foreach ( $value as $v ) {
				if ( ! in_array( $v, $valid_values, true ) ) {
					return shedform_resolve_error_message( $form_id, $field, 'select' );
				}
			}
		}

		return '';
	}
}

if ( ! function_exists( 'shedform_compile_pattern' ) ) {

	/**
	 * 検証ルール pattern の値を、preg_match に渡せる形にする。
	 * 管理画面の入力欄とプリセットは、区切り文字なし（例: ^\d+$）。MW WP Form からの変換ツールは、区切りつき（例: /^\d+$/）で保存する。
	 * 区切りつき（/ # ~ @ % ! | のいずれかで、始まりと終わりが同じ）なら、そのまま使い、そうでなければ、/ で囲む（u フラグつき）。
	 *
	 * @param string $pattern ルールの値。
	 * @return string
	 */
	function shedform_compile_pattern( string $pattern ): string {
		if ( preg_match( '/^([\/#~@%!|])(.*)\1[imsuxADSUXJ]*$/s', $pattern ) ) {
			return $pattern;
		}
		return '/' . (string) preg_replace( '#(?<!\\\\)/#', '\\/', $pattern ) . '/u';
	}
}

if ( ! function_exists( 'shedform_apply_rule' ) ) {

	/**
	 * 個別バリデーションルールを適用する
	 *
	 * @param string $rule       ルール名
	 * @param mixed  $param      ルールパラメータ
	 * @param mixed  $value      入力値
	 * @param array  $all_values 全入力値
	 * @param array  $field      フィールド行
	 * @return string 'error' = エラー、'' = OK
	 */
	function shedform_apply_rule( string $rule, $param, $value, array $all_values, array $field ): string {
		// required
		if ( $rule === 'required' ) {
			if ( $field['field_type'] === 'checkbox' ) {
				if ( empty( $value ) || ( is_array( $value ) && count( $value ) === 0 ) ) {
					return 'error';
				}
			} else {
				if ( $value === '' || $value === null ) {
					return 'error';
				}
			}
			return '';
		}

		// 空値なら required 以外のルールはスキップ
		if ( $value === '' || $value === null || ( is_array( $value ) && empty( $value ) ) ) {
			return '';
		}

		switch ( $rule ) {
			case 'min_length':
				if ( (int) $param > 0 && mb_strlen( (string) $value ) < (int) $param ) {
					return 'error';
				}
				break;

			case 'max_length':
				if ( (int) $param > 0 && mb_strlen( (string) $value ) > (int) $param ) {
					return 'error';
				}
				break;

			case 'char_type':
				if ( $param === 'url' ) {
					if ( ! filter_var( $value, FILTER_VALIDATE_URL ) ) {
						return 'error';
					}
				} elseif ( isset( Shedform_Validator::CHAR_TYPE_PATTERNS[ $param ] ) ) {
					if ( ! preg_match( Shedform_Validator::CHAR_TYPE_PATTERNS[ $param ], (string) $value ) ) {
						return 'error';
					}
				}
				break;

			case 'tel_type':
				$digits = preg_replace( '/[^0-9]/', '', (string) $value );
				if ( isset( Shedform_Validator::TEL_TYPE_PATTERNS[ $param ] ) ) {
					if ( ! preg_match( Shedform_Validator::TEL_TYPE_PATTERNS[ $param ], $digits ) ) {
						return 'error';
					}
				}
				break;

			case 'date_type':
				$dt = \DateTime::createFromFormat( '!Y-m-d', (string) $value, wp_timezone() );
				if ( ! $dt || $dt->format( 'Y-m-d' ) !== (string) $value ) {
					return 'error';
				}
				$today = new \DateTime( 'today', wp_timezone() ); // サイトの時刻帯の今日（0:00）
				if ( $param === 'birthdate' ) {
					$max_past = ( clone $today )->modify( '-100 years' );
					if ( $dt > $today || $dt < $max_past ) {
						return 'error';
					}
				} elseif ( $param === 'future_only' ) {
					if ( $dt <= $today ) {
						return 'error';
					}
				} elseif ( $param === 'past_only' ) {
					if ( $dt >= $today ) {
						return 'error';
					}
				}
				break;

			case 'email_confirm':
				$confirm_val = $all_values[ $param ] ?? '';
				if ( strtolower( (string) $value ) !== strtolower( (string) $confirm_val ) ) {
					return 'error';
				}
				break;

			case 'exclude_carrier':
				$parts  = explode( '@', (string) $value );
				$domain = isset( $parts[1] ) ? strtolower( $parts[1] ) : '';
				if ( in_array( $domain, Shedform_Validator::CARRIER_DOMAINS, true ) ) {
					return 'error';
				}
				break;

			case 'min_checked':
				if ( is_array( $value ) && count( $value ) < (int) $param ) {
					return 'error';
				}
				break;

			case 'max_checked':
				if ( is_array( $value ) && count( $value ) > (int) $param ) {
					return 'error';
				}
				break;

			case 'pattern':
				$prev_bt  = ini_get( 'pcre.backtrack_limit' );
				$prev_rec = ini_get( 'pcre.recursion_limit' );
				ini_set( 'pcre.backtrack_limit', 5000 ); // phpcs:ignore WordPress.PHP.IniSet.Risky,Squiz.PHP.DiscouragedFunctions.Discouraged -- temporarily reduced for ReDoS protection, restored in finally block
				ini_set( 'pcre.recursion_limit', 500 ); // phpcs:ignore WordPress.PHP.IniSet.Risky,Squiz.PHP.DiscouragedFunctions.Discouraged -- temporarily reduced for ReDoS protection, restored in finally block
				set_error_handler( static function() {}, E_WARNING ); // phpcs:ignore WordPress.PHP.DevelopmentFunctions -- temporary suppression of PCRE warnings during ReDoS-guarded match, restored in finally block
				$match = false;
				try {
					$match = preg_match( shedform_compile_pattern( (string) $param ), (string) $value );
				} finally {
					restore_error_handler();
					ini_set( 'pcre.backtrack_limit', $prev_bt ); // phpcs:ignore WordPress.PHP.IniSet.Risky,Squiz.PHP.DiscouragedFunctions.Discouraged -- restoring previous value after ReDoS-guarded match
					ini_set( 'pcre.recursion_limit', $prev_rec ); // phpcs:ignore WordPress.PHP.IniSet.Risky,Squiz.PHP.DiscouragedFunctions.Discouraged -- restoring previous value after ReDoS-guarded match
				}
				if ( ! $match ) {
					return 'error';
				}
				break;

			case 'min_value':
				if ( is_numeric( $value ) && is_numeric( $param ) ) {
					if ( (float) $value < (float) $param ) {
						return 'error';
					}
				} elseif ( (string) $value < (string) $param ) {
					return 'error';
				}
				break;

			case 'max_value':
				if ( is_numeric( $value ) && is_numeric( $param ) ) {
					if ( (float) $value > (float) $param ) {
						return 'error';
					}
				} elseif ( (string) $value > (string) $param ) {
					return 'error';
				}
				break;
		}

		return '';
	}
}

if ( ! function_exists( 'shedform_convert_legacy_validation' ) ) {

	/**
	 * レガシー形式（フラットオブジェクト）を配列形式に変換する
	 *
	 * @param array $old レガシー形式のバリデーション設定
	 * @return array 配列形式のルール
	 */
	function shedform_convert_legacy_validation( array $old ): array {
		$rules    = [];
		$messages = $old['messages'] ?? [];

		$mapping = [
			'min_length'      => 'int',
			'max_length'      => 'int',
			'char_type'       => 'string',
			'tel_type'        => 'string',
			'date_type'       => 'string',
			'email_confirm'   => 'string',
			'exclude_carrier' => 'bool',
			'min_checked'     => 'int',
			'max_checked'     => 'int',
			'pattern'         => 'string',
			'min_value'       => 'raw',
			'max_value'       => 'raw',
		];

		foreach ( $mapping as $key => $type ) {
			if ( ! isset( $old[ $key ] ) || $old[ $key ] === '' ) {
				continue;
			}
			$val = $old[ $key ];

			// date_type: 'any' はスキップ
			if ( $key === 'date_type' && $val === 'any' ) {
				continue;
			}

			if ( $type === 'bool' ) {
				if ( ! $val ) {
					continue;
				}
				$rules[] = [
					'rule'    => $key,
					'message' => $messages[ $key ] ?? '',
				];
			} else {
				$rules[] = [
					'rule'    => $key,
					'value'   => $type === 'int' ? (int) $val : $val,
					'message' => $messages[ $key ] ?? '',
				];
			}
		}

		return $rules;
	}
}

if ( ! function_exists( 'shedform_resolve_error_message' ) ) {

	/**
	 * バリデーションエラーメッセージを解決する
	 *
	 * 優先順位: フォーム設定 > プラグインデフォルト
	 * （ルール個別メッセージは shedform_validate_field() 内で処理済み）
	 *
	 * @param int    $form_id フォームID
	 * @param array  $field   フィールド行
	 * @param string $rule    バリデーションルール名
	 * @param array  $context 置換変数（min, max, label など）
	 * @return string エラーメッセージ
	 */
	function shedform_resolve_error_message( int $form_id, array $field, string $rule, array $context = [] ): string {
		$message = '';

		// パラメータ付きルールの場合、具体的なキーを生成（例: char_type_katakana）
		$specific_key = '';
		if ( isset( $context['value'] ) && is_string( $context['value'] ) && $context['value'] !== '' ) {
			$specific_key = $rule . '_' . $context['value'];
		}

		// 1. フォーム共通設定（具体的なキー → 汎用キーの順）
		if ( class_exists( 'Shedform_Settings' ) ) {
			if ( $specific_key !== '' ) {
				$form_message = Shedform_Settings::get( $form_id, 'error_' . $specific_key );
				if ( ! empty( $form_message ) ) {
					$message = $form_message;
				}
			}
			if ( $message === '' ) {
				$form_message = Shedform_Settings::get( $form_id, 'error_' . $rule );
				if ( ! empty( $form_message ) ) {
					$message = $form_message;
				}
			}
		}

		// 2. プラグインデフォルト
		if ( $message === '' ) {
			$defaults = [
				'required'        => __( '{label}を入力してください。', 'shed-form' ),
				'email'           => __( '正しいメールアドレスを入力してください。', 'shed-form' ),
				'min_length'      => __( '{min}文字以上で入力してください。', 'shed-form' ),
				'max_length'      => __( '{max}文字以内で入力してください。', 'shed-form' ),
				'pattern'         => __( '{label}の入力形式が正しくありません。', 'shed-form' ),
				'char_type'       => __( '{label}の入力形式が正しくありません。', 'shed-form' ),
				'min_value'       => __( '{min}以上の値を入力してください。', 'shed-form' ),
				'max_value'       => __( '{max}以下の値を入力してください。', 'shed-form' ),
				'tel_type'        => __( '正しい電話番号を入力してください。', 'shed-form' ),
				'date_type'       => __( '正しい日付を入力してください。', 'shed-form' ),
				'email_confirm'   => __( 'メールアドレスが一致しません。', 'shed-form' ),
				'exclude_carrier' => __( '携帯キャリアのメールアドレスはご利用いただけません。', 'shed-form' ),
				'min_checked'     => __( '{min}個以上選択してください。', 'shed-form' ),
				'max_checked'     => __( '{max}個以下で選択してください。', 'shed-form' ),
				'number'          => __( '数値を入力してください。', 'shed-form' ),
				'select'          => __( '選択肢から選んでください。', 'shed-form' ),
				'date'            => __( '正しい日付を入力してください。', 'shed-form' ),

				// char_type の具体的なデフォルト
				'char_type_katakana'           => __( '全角カタカナで入力してください。', 'shed-form' ),
				'char_type_halfwidth_katakana' => __( '半角カタカナで入力してください。', 'shed-form' ),
				'char_type_katakana_all'       => __( 'カタカナ（全角・半角）で入力してください。', 'shed-form' ),
				'char_type_hiragana'           => __( 'ひらがなで入力してください。', 'shed-form' ),
				'char_type_hiragana_katakana'  => __( 'ひらがな・全角カタカナで入力してください。', 'shed-form' ),
				'char_type_fullwidth'          => __( '全角で入力してください。', 'shed-form' ),
				'char_type_halfwidth'          => __( '半角で入力してください。', 'shed-form' ),
				'char_type_halfwidth_alpha'    => __( '半角英字で入力してください。', 'shed-form' ),
				'char_type_halfwidth_num'      => __( '半角数字で入力してください。', 'shed-form' ),
				'char_type_halfwidth_alphanum' => __( '半角英数字で入力してください。', 'shed-form' ),
				'char_type_zipcode'            => __( '正しい郵便番号を入力してください。', 'shed-form' ),
				'char_type_url'                => __( '正しいURLを入力してください。', 'shed-form' ),

				// tel_type の具体的なデフォルト
				'tel_type_jp_tel'       => __( '正しい電話番号を入力してください。', 'shed-form' ),
				'tel_type_jp_mobile'    => __( '正しい携帯電話番号を入力してください。', 'shed-form' ),
				'tel_type_jp_fixed'     => __( '正しい固定電話番号を入力してください。', 'shed-form' ),
				'tel_type_jp_freephone' => __( '正しいフリーダイヤル番号を入力してください。', 'shed-form' ),
			];

			// 具体的なキー → 汎用キーの順で検索
			if ( $specific_key !== '' && isset( $defaults[ $specific_key ] ) ) {
				$message = $defaults[ $specific_key ];
			} elseif ( isset( $defaults[ $rule ] ) ) {
				$message = $defaults[ $rule ];
			} else {
				$message = $rule;
			}
		}

		// 変数置換
		$replacements = [
			'{label}' => $field['label'] ?? '',
		];

		if ( isset( $context['min'] ) ) {
			$replacements['{min}'] = $context['min'];
		}
		if ( isset( $context['max'] ) ) {
			$replacements['{max}'] = $context['max'];
		}
		if ( isset( $context['value'] ) ) {
			$replacements['{value}'] = $context['value'];
		}

		$message = str_replace( array_keys( $replacements ), array_values( $replacements ), $message );

		return $message;
	}
}
