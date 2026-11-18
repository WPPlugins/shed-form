<?php
defined( 'ABSPATH' ) || exit;

/**
 * フィールドの初期値を動的変数で解決する
 * select / radio / checkbox / hidden / text で使用
 */
function shedform_resolve_dynamic_value( string $value ): string {
	// {url_param:xxx}
	$value = preg_replace_callback(
		'/\{url_param:([a-zA-Z0-9_\-]+)\}/',
		function( array $matches ): string {
			return wp_kses( sanitize_text_field( wp_unslash( $_GET[ $matches[1] ] ?? '' ) ), array() ); // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- front-end URL parameter, nonce not applicable
		},
		$value
	);

	// {page_title}
	$value = str_replace(
		'{page_title}',
		esc_html( get_the_title() ),
		$value
	);

	// {page_url} — home_url() で登録済みホストを使うことでホストヘッダー注入を防止
	$value = str_replace(
		'{page_url}',
		esc_url( home_url( sanitize_text_field( wp_unslash( $_SERVER['REQUEST_URI'] ?? '' ) ) ) ),
		$value
	);

	// {referrer}
	$value = str_replace(
		'{referrer}',
		esc_url( sanitize_url( wp_unslash( $_SERVER['HTTP_REFERER'] ?? '' ) ) ), // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- sanitize_url() sanitizes, esc_url() escapes for output
		$value
	);

	// {today}
	$value = str_replace(
		'{today}',
		wp_date( 'Y-m-d' ),
		$value
	);

	return $value;
}

/**
 * 現在のリクエストのクエリ（URL パラメーター）。値の検証は、使う側で行う。
 */
function shedform_get_query_params(): array {
	return is_array( $_GET ) ? $_GET : array(); // phpcs:ignore WordPress.Security.NonceVerification.Recommended,WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- front-end URL parameters; each value is sanitized and checked against an allow list before use
}

/**
 * フィールドの「URL パラメーター」設定から、許可された初期値を返す。
 *
 * 設定: extras.url_param（クエリ名）・extras.url_param_allow（許可する値。カンマ区切り）。
 * 許可する値が空のとき、select / radio / checkbox は選択肢の値を許可とする。text と hidden は、空なら任意の値を受け付ける。
 * 許可にない値は、無視する（null を返す）。
 *
 * @param array $field フィールド（DB行）
 * @param array $query クエリ（通常は shedform_get_query_params()）
 * @return string|string[]|null 許可された値（checkbox は配列）。該当なしは null
 */
function shedform_url_param_value( array $field, array $query ) {
	$type = (string) ( $field['field_type'] ?? '' );
	if ( ! in_array( $type, array( 'text', 'select', 'radio', 'checkbox', 'hidden' ), true ) ) {
		return null;
	}
	$extras = json_decode( $field['extras'] ?? '{}', true );
	if ( ! is_array( $extras ) ) {
		return null;
	}
	$name = (string) ( $extras['url_param'] ?? '' );
	if ( '' === $name || ! preg_match( '/^[A-Za-z0-9_\-]{1,64}$/', $name ) || ! isset( $query[ $name ] ) ) {
		return null;
	}

	$raw   = $query[ $name ];
	$items = is_array( $raw ) ? $raw : ( 'checkbox' === $type ? explode( ',', (string) $raw ) : array( $raw ) );
	$clean = array();
	foreach ( array_slice( $items, 0, 20 ) as $item ) {
		if ( ! is_scalar( $item ) ) {
			continue;
		}
		$v = trim( sanitize_text_field( wp_unslash( (string) $item ) ) );
		if ( '' !== $v && mb_strlen( $v ) <= 200 ) {
			$clean[] = $v;
		}
	}

	$allow = array_values( array_filter( array_map( 'trim', explode( ',', (string) ( $extras['url_param_allow'] ?? '' ) ) ), 'strlen' ) );
	if ( empty( $allow ) && in_array( $type, array( 'select', 'radio', 'checkbox' ), true ) ) {
		$options = json_decode( $field['options'] ?? '[]', true );
		foreach ( is_array( $options ) ? $options : array() as $opt ) {
			if ( is_array( $opt ) && isset( $opt['value'] ) && '' !== (string) $opt['value'] ) {
				$allow[] = (string) $opt['value'];
			}
		}
		// 許可する値がない（選択肢がない）ときは、何も受け付けない
		if ( empty( $allow ) ) {
			return null;
		}
	}
	if ( ! empty( $allow ) ) {
		$clean = array_values( array_filter( $clean, fn( $v ) => in_array( $v, $allow, true ) ) );
	}
	if ( empty( $clean ) ) {
		return null;
	}
	return 'checkbox' === $type ? array_values( array_unique( $clean ) ) : $clean[0];
}

/**
 * フィールドの初期値を求める。
 *
 * 入力済みの値があればそれを使う。なければ、URL パラメーター（許可された値のみ）、次に初期値（動的変数を解決）。
 *
 * @param array $field  フィールド（DB行）
 * @param array $values 入力済みの値（field_key => 値）
 * @param array $query  クエリ
 * @return string|array
 */
function shedform_initial_field_value( array $field, array $values, array $query ) {
	$key  = (string) ( $field['field_key'] ?? '' );
	$type = (string) ( $field['field_type'] ?? '' );
	$val  = $values[ $key ] ?? '';
	if ( '' !== $val || ! in_array( $type, array( 'text', 'select', 'radio', 'checkbox' ), true ) ) {
		return $val;
	}
	$from_url = shedform_url_param_value( $field, $query );
	if ( null !== $from_url ) {
		return $from_url;
	}
	$extras      = json_decode( $field['extras'] ?? '{}', true );
	$default_val = $field['default_value'] ?? ( is_array( $extras ) ? ( $extras['default_value'] ?? '' ) : '' );
	return '' !== $default_val ? shedform_resolve_dynamic_value( (string) $default_val ) : '';
}

/**
 * 条件分岐の表示状態を求めるための値。入力済みの値に、初期値（URL パラメーター・初期値）を補う。
 *
 * 初めて表示するとき、URL パラメーターで選択済みの起点に合わせて、最初から正しい表示状態にする。
 *
 * @param array $fields フォームの全フィールド（DB行）
 * @param array $values 入力済みの値
 * @return array
 */
function shedform_initial_values( array $fields, array $values ): array {
	$query = shedform_get_query_params();
	foreach ( $fields as $field ) {
		if ( ! in_array( (string) ( $field['field_type'] ?? '' ), array( 'select', 'radio', 'checkbox' ), true ) ) {
			continue;
		}
		$initial = shedform_initial_field_value( $field, $values, $query );
		if ( '' !== $initial && array() !== $initial ) {
			$values[ (string) $field['field_key'] ] = $initial;
		}
	}
	return $values;
}

/**
 * フィールドの入力要素をレンダリングする
 */
function shedform_render_field_input( array $field, array $values, array $errors ): void {
	$key        = $field['field_key'];
	$type       = $field['field_type'];
	$ph         = $field['placeholder'] ?? '';
	$options    = json_decode( $field['options'] ?? '[]', true ) ?: [];
	$validation = json_decode( $field['validation'] ?? '{}', true ) ?: [];
	$extras     = json_decode( $field['extras'] ?? '{}', true ) ?: [];
	$val        = $values[ $key ] ?? '';

	// 本体にない種類（拡張が追加した種類）は、拡張が描画する
	if ( ! in_array( $type, shedform_core_field_types(), true ) ) {
		if ( has_action( 'shedform_render_field_' . sanitize_key( $type ) ) ) {
			/**
			 * 拡張が追加したフィールドの種類を描画する。
			 *
			 * @param array $field  フィールド（DB行）
			 * @param array $values 入力値
			 * @param array $errors エラー
			 */
			do_action( 'shedform_render_field_' . sanitize_key( $type ), $field, $values, $errors );
			return;
		}
		// 描画する拡張がない種類（インポートで入った url・password など）は、テキスト欄として描画する。
		// 黙って入力欄を空にすると、必須の項目があるフォームが、送信できなくなる。
		$type = 'text';
	}

	// 初回表示時: 値が空なら、URL パラメーター（許可された値のみ）、次に default_value（動的変数を解決）
	$val = shedform_initial_field_value( $field, $values, shedform_get_query_params() );

	// 条件分岐
	$conditions      = $extras['conditions'] ?? [];
	$conditions_attr = '';
	if ( ! empty( $conditions ) ) {
		$conditions_attr = ' data-shedform-conditions="' . esc_attr( wp_json_encode( $conditions ) ) . '"';
	}

	// バリデーション設定を属性用フラット形式に正規化（新形式配列 → char_type/max_length キーで参照可能に）
	$validation_flat = [];
	if ( is_array( $validation ) ) {
		if ( isset( $validation[0] ) ) {
			foreach ( $validation as $rule_def ) {
				$r = $rule_def['rule'] ?? '';
				$v = $rule_def['value'] ?? null;
				if ( $r !== '' && $v !== null ) {
					$validation_flat[ $r ] = $v;
				}
			}
		} else {
			$validation_flat = $validation;
		}
	}

	// 郵便番号
	$zipcode_targets = $extras['zipcode_targets'] ?? [];
	$zipcode_attr    = '';
	if ( ! empty( $zipcode_targets ) && ( $validation_flat['char_type'] ?? '' ) === 'zipcode' ) {
		$zipcode_attr = ' data-shedform-zipcode data-shedform-zipcode-targets="' . esc_attr( wp_json_encode( $zipcode_targets ) ) . '"';
	}

	$max_length = $validation_flat['max_length'] ?? 0;
	$max_attr   = $max_length > 0 ? ' maxlength="' . esc_attr( $max_length ) . '"' : '';

	if ( $type === 'text' || $type === 'tel' || $type === 'number' || $type === 'date' ) :
		$input_type = $type;
		?>
		<input
			type="<?php echo esc_attr( $input_type ); ?>"
			id="shedform-<?php echo esc_attr( $key ); ?>"
			name="<?php echo esc_attr( $key ); ?>"
			class="shedform-input"
			value="<?php echo esc_attr( $val ); ?>"
			<?php if ( ! empty( $ph ) ) : ?>placeholder="<?php echo esc_attr( $ph ); ?>"<?php endif; ?>
			<?php echo $max_attr; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- esc_attr() applied on build ?>
			<?php echo $zipcode_attr; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- esc_attr() applied on build ?>
			<?php echo $conditions_attr; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- esc_attr() applied on build ?>
		>
	<?php elseif ( $type === 'email' ) : ?>
		<input
			type="email"
			id="shedform-<?php echo esc_attr( $key ); ?>"
			name="<?php echo esc_attr( $key ); ?>"
			class="shedform-input"
			value="<?php echo esc_attr( $val ); ?>"
			<?php if ( ! empty( $ph ) ) : ?>placeholder="<?php echo esc_attr( $ph ); ?>"<?php endif; ?>
			<?php echo $max_attr; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- esc_attr() applied on build ?>
		>
	<?php elseif ( $type === 'textarea' ) : ?>
		<textarea
			id="shedform-<?php echo esc_attr( $key ); ?>"
			name="<?php echo esc_attr( $key ); ?>"
			class="shedform-textarea"
			rows="8"
			<?php if ( ! empty( $ph ) ) : ?>placeholder="<?php echo esc_attr( $ph ); ?>"<?php endif; ?>
			<?php echo $max_attr; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- esc_attr() applied on build ?>
		><?php echo esc_textarea( $val ); ?></textarea>
	<?php elseif ( $type === 'select' ) : ?>
		<select
			id="shedform-<?php echo esc_attr( $key ); ?>"
			name="<?php echo esc_attr( $key ); ?>"
			class="shedform-input"
			<?php echo $conditions_attr; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- esc_attr() applied on build ?>
		>
			<option value=""><?php esc_html_e( '選択してください', 'shed-form' ); ?></option>
			<?php foreach ( $options as $opt ) : ?>
				<option value="<?php echo esc_attr( $opt['value'] ); ?>"<?php selected( $val, $opt['value'] ); ?>>
					<?php echo esc_html( $opt['label'] ); ?>
				</option>
			<?php endforeach; ?>
		</select>
	<?php elseif ( $type === 'radio' ) : ?>
		<div class="shedform-radio-group"<?php echo $conditions_attr; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- esc_attr() applied on build ?>>
			<?php foreach ( $options as $opt ) : ?>
				<label class="shedform-radio-label">
					<input
						type="radio"
						name="<?php echo esc_attr( $key ); ?>"
						value="<?php echo esc_attr( $opt['value'] ); ?>"
						<?php checked( $val, $opt['value'] ); ?>
								>
					<?php echo esc_html( $opt['label'] ); ?>
				</label>
			<?php endforeach; ?>
		</div>
	<?php elseif ( $type === 'consent' ) :
		$extras_data     = json_decode( $field['extras'] ?? '{}', true ) ?: [];
		$consent_text    = $extras_data['consent_text'] ?? '個人情報の取り扱いについて同意します。';
		$link_text       = $extras_data['consent_link_text'] ?? '';
		$link_url        = $extras_data['consent_link_url'] ?? '';
		$link_target     = $extras_data['consent_link_target'] ?? '_blank';
		$scroll_required = ! empty( $extras_data['scroll_required'] );
		$scroll_content  = $extras_data['scroll_content'] ?? '';
		$consent_checked = ( $val === '1' ) ? ' checked' : '';
		?>
		<div class="shedform-field shedform-field-consent<?php echo $scroll_required ? ' shedform-consent-scroll-required' : ''; ?>">
			<?php if ( $scroll_required && ! empty( $scroll_content ) ) : ?>
				<div class="shedform-consent-scroll-box" data-shedform-scroll-target="<?php echo esc_attr( $key ); ?>">
					<div class="shedform-consent-scroll-content">
						<?php echo wp_kses_post( nl2br( $scroll_content ) ); ?>
					</div>
				</div>
				<p class="shedform-consent-scroll-notice"><?php esc_html_e( '上記をすべてお読みいただいた後、同意してください。', 'shed-form' ); ?></p>
			<?php endif; ?>
			<label class="shedform-consent-label">
				<input
					type="checkbox"
					name="<?php echo esc_attr( $key ); ?>"
					value="1"
					class="shedform-consent-input"
					<?php echo $consent_checked; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- literal ' checked' or '' ?>
					<?php echo $scroll_required ? 'disabled' : ''; ?>
				>
				<span class="shedform-consent-text">
					<?php if ( ! empty( $link_url ) && ! empty( $link_text ) ) : ?>
						<a href="<?php echo esc_url( $link_url ); ?>"
						   target="<?php echo esc_attr( $link_target ); ?>"
						   class="shedform-consent-link"
						   rel="noopener noreferrer"><?php echo esc_html( $link_text ); ?></a>
						<?php echo esc_html( $consent_text ); ?>
					<?php else : ?>
						<?php echo esc_html( $consent_text ); ?>
					<?php endif; ?>
				</span>
			</label>
		</div>
	<?php elseif ( $type === 'file' ) :
		$file_extras = json_decode( $field['extras'] ?? '{}', true );
		if ( ! is_array( $file_extras ) ) {
			$file_extras = array();
		}
		$max_size  = (int) ( $file_extras['max_file_size'] ?? 5 );
		$allowed   = shedform_filter_allowed_upload_extensions( (string) ( $file_extras['allowed_extensions'] ?? 'pdf,jpg,jpeg,png,zip' ) );
		$max_files = (int) ( $file_extras['max_files'] ?? 3 );
		$exts      = array_map( fn( $e ) => '.' . ltrim( trim( $e ), '.' ), explode( ',', $allowed ) );
		$accept    = implode( ',', $exts );
		?>
		<div class="shedform-file-field"
			data-max-size="<?php echo esc_attr( $max_size ); ?>"
			data-max-files="<?php echo esc_attr( $max_files ); ?>"
			data-field-key="<?php echo esc_attr( $key ); ?>"
		>
			<div class="shedform-file-slots">
				<div class="shedform-file-slot">
					<label class="shedform-file-select-label">
						<input type="file" name="<?php echo esc_attr( $key ); ?>[]"
							class="shedform-file-input"
							accept="<?php echo esc_attr( $accept ); ?>"
						>
						<span class="shedform-file-btn"><?php esc_html_e( 'ファイルを選択', 'shed-form' ); ?></span>
					</label>
					<span class="shedform-file-name"></span>
					<button type="button" class="shedform-file-remove" style="display:none" aria-label="<?php esc_attr_e( 'このファイルを削除', 'shed-form' ); ?>">&#x2715;</button>
				</div>
			</div>
			<?php if ( $max_files > 1 ) : ?>
			<button type="button" class="shedform-file-add" style="display:none"
				data-accept="<?php echo esc_attr( $accept ); ?>"
				data-field-key="<?php echo esc_attr( $key ); ?>"
			>&#xFF0B; <?php esc_html_e( 'ファイルを追加', 'shed-form' ); ?></button>
			<?php endif; ?>
			<p class="shedform-file-hint"><?php
				echo esc_html( sprintf(
					/* translators: 1: max MB size, 2: allowed extensions, 3: max file count */
					__( '最大%1$dMB・%2$s形式・%3$dファイルまで', 'shed-form' ),
					$max_size,
					$allowed,
					$max_files
				) );
			?></p>
		</div>
	<?php elseif ( $type === 'checkbox' ) : ?>
		<div class="shedform-checkbox-group"<?php echo $conditions_attr; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- esc_attr() applied on build ?>>
			<?php
			if ( is_array( $val ) ) {
				$checked_values = $val;
			} elseif ( is_string( $val ) && $val !== '' ) {
				$checked_values = array_map( 'trim', explode( ',', $val ) );
			} else {
				$checked_values = [];
			}
			foreach ( $options as $opt ) : ?>
				<label class="shedform-checkbox-label">
					<input
						type="checkbox"
						name="<?php echo esc_attr( $key ); ?>[]"
						value="<?php echo esc_attr( $opt['value'] ); ?>"
						<?php checked( in_array( $opt['value'], $checked_values, true ) ); ?>
								>
					<?php echo esc_html( $opt['label'] ); ?>
				</label>
			<?php endforeach; ?>
		</div>
	<?php endif;

	// 補足説明テキスト
	$description = trim( $extras['description'] ?? '' );
	if ( $description !== '' ) {
		echo '<p class="shedform-field-description">' . esc_html( $description ) . '</p>';
	}
}

/**
 * 確認画面のフィールド値をレンダリングする
 */
function shedform_render_confirm_field( array $field, array $values ): string {
	$key   = $field['field_key'];
	$value = $values[ $key ] ?? '';

	$display = Shedform_Form::get_display_value( $field, $value );

	if ( $field['field_type'] === 'file' ) {
		$file_info = $values[ $key ] ?? array();
		if ( is_array( $file_info ) && ! empty( $file_info ) ) {
			$names = array();
			foreach ( $file_info as $fi ) {
				if ( is_array( $fi ) && isset( $fi['name'] ) ) {
					$names[] = esc_html( $fi['name'] );
				}
			}
			return '<div class="shedform-confirm-value">' . implode( '<br>', $names ) . '</div>';
		}
		return '<div class="shedform-confirm-value"></div>';
	}

	if ( $field['field_type'] === 'consent' ) {
		return '<div class="shedform-confirm-value"><span class="shedform-confirm-consent">&#10003; ' . esc_html__( '同意済み', 'shed-form' ) . '</span></div>';
	}

	if ( $field['field_type'] === 'textarea' ) {
		return '<div class="shedform-confirm-value">' . nl2br( htmlspecialchars( (string) $display, ENT_QUOTES, "UTF-8", true ) ) . '</div>';
	}

	return '<div class="shedform-confirm-value">' . htmlspecialchars( (string) $display, ENT_QUOTES, "UTF-8", true ) . '</div>';
}

/**
 * Turnstile のウィジェットを出力する（Shed Turnstile の公開 API を使う）。
 *
 * @param array  $settings フォームの設定（turnstile_theme・turnstile_size）
 * @param string $wrap     'tr' = テーブル型の行として出力、'div' = そのまま出力
 */
function shedform_render_turnstile_widget( array $settings, string $wrap = 'div' ): void {
	if ( ! function_exists( 'shedturn_enqueue_script' ) ) {
		return;
	}
	shedturn_enqueue_script();
	if ( 'tr' === $wrap ) {
		echo '<tr class="shedform-turnstile-row"><td colspan="2">';
	}
	?>
	<div class="wst-turnstile shedform-turnstile">
		<div class="cf-turnstile"
			data-sitekey="<?php echo esc_attr( shedturn_get_site_key() ); ?>"
			data-theme="<?php echo esc_attr( $settings['turnstile_theme'] ?? 'auto' ); ?>"
			data-size="<?php echo esc_attr( $settings['turnstile_size'] ?? 'normal' ); ?>"
			data-callback="shedform_turnstile_ready"
		></div>
	</div>
	<?php
	if ( 'tr' === $wrap ) {
		echo '</td></tr>';
	}
}

/**
 * 「同意チェックボックスの後」に Turnstile を出す行の ID（0 = 出さない。送信ボタンの直前に出す）。
 *
 * @param array  $rows          行（DB行）の一覧（表示順）
 * @param array  $fields_by_row row_id => 項目の一覧
 * @param string $position      設定 turnstile_position
 */
function shedform_turnstile_after_row_id( array $rows, array $fields_by_row, string $position ): int {
	if ( 'after_consent' !== $position ) {
		return 0;
	}
	$found = 0;
	foreach ( $rows as $row ) {
		$row_id = (int) ( $row['id'] ?? 0 );
		foreach ( (array) ( $fields_by_row[ $row_id ] ?? array() ) as $f ) {
			if ( 'consent' === ( $f['field_type'] ?? '' ) ) {
				$found = $row_id; // 最後の同意の行
			}
		}
	}
	return $found;
}

