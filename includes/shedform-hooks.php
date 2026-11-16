<?php
/**
 * 拡張ポイント（フィルター・アクション）の呼び出しと、戻り値の検証
 *
 * @package Shed_Form
 */

defined( 'ABSPATH' ) || exit;

/**
 * フォームのフィールドの種類のうち、本体が描画するもの。
 *
 * @return string[]
 */
function shedform_core_field_types(): array {
	return array( 'text', 'textarea', 'email', 'tel', 'number', 'select', 'radio', 'checkbox', 'consent', 'date', 'file', 'hidden' );
}

/**
 * 入力画面で、本来の描画ができない種類の項目（本体の種類でも、拡張が描画する種類でもない）。
 * 入力画面では、テキスト欄として描画される（shedform_render_field_input）。
 *
 * @param array $fields フォームの全フィールド（DB行）
 * @return array field_key => 種類
 */
function shedform_undrawable_field_types( array $fields ): array {
	$out = array();
	foreach ( $fields as $f ) {
		$type = (string) ( $f['field_type'] ?? '' );
		if ( '' === $type || in_array( $type, shedform_core_field_types(), true ) ) {
			continue;
		}
		if ( ! has_action( 'shedform_render_field_' . sanitize_key( $type ) ) ) {
			$out[ (string) ( $f['field_key'] ?? '' ) ] = $type;
		}
	}
	return $out;
}

/**
 * Shed Form の検証に実装がなく、効かないルール名 → 置き換え先（効くルール）。
 * MW WP Form Importer 1.0.12 以前が、これらの名前で、検証を設定に書いていた（設定には入るが、検証は、されない）。
 *
 * @return array<string,string> ルール名 => 置き換え先の説明
 */
function shedform_ineffective_rule_map(): array {
	return array(
		'email_format' => 'pattern（メール形式）。種類が「メール」の項目は、種類が確認するので不要',
		'tel_format'   => 'pattern（電話番号の形式）',
		'url_format'   => 'char_type = url',
		'zip_format'   => 'char_type = zipcode',
		'numeric'      => 'char_type = halfwidth_num',
		'alpha'        => 'char_type = halfwidth_alpha',
		'alphanumeric' => 'char_type = halfwidth_alphanum',
		'katakana'     => 'char_type = katakana',
		'hiragana'     => 'char_type = hiragana',
	);
}

/**
 * 効かないルールのうち、**不要なので、削除してよい**もの: 種類が「メール」の項目の email_format
 * （メール形式は、種類が確認する。置き換えるルールは、要らない）。
 */
function shedform_ineffective_rule_is_unneeded( array $field, string $rule ): bool {
	return 'email_format' === $rule && 'email' === (string) ( $field['field_type'] ?? '' );
}

/**
 * 項目に設定されている検証のうち、効かないルール（shedform_ineffective_rule_map）を、項目ごとに返す。
 * 不要なもの（shedform_ineffective_rule_is_unneeded）は含めない（shedform_unneeded_rules で返す）。
 *
 * @param array $fields フォームの全フィールド（DB行）
 * @param bool  $unneeded true のとき、不要なもの（削除してよい）だけを返す
 * @return array field_key => ルール名の配列
 */
function shedform_ineffective_rules( array $fields, bool $unneeded = false ): array {
	$map = shedform_ineffective_rule_map();
	$out = array();
	foreach ( $fields as $f ) {
		$rules = $f['validation'] ?? array();
		if ( is_string( $rules ) ) {
			$rules = json_decode( $rules, true );
		}
		if ( ! is_array( $rules ) ) {
			continue;
		}
		foreach ( $rules as $r ) {
			$name = is_array( $r ) ? (string) ( $r['rule'] ?? '' ) : '';
			if ( '' !== $name && isset( $map[ $name ] ) && shedform_ineffective_rule_is_unneeded( $f, $name ) === $unneeded ) {
				$out[ (string) ( $f['field_key'] ?? '' ) ][] = $name;
			}
		}
	}
	return $out;
}

/**
 * 効かない検証ルールが入っているフォームの一覧（旧い版の変換ツールで取り込んだフォームの検査）。
 *
 * @return array<int,array{title:string,fields:array}> form_id => タイトルと、項目ごとのルール名
 */
function shedform_forms_with_ineffective_rules(): array {
	$out = array();
	foreach ( Shedform_Form_Manager::get_all() as $form ) {
		$form_id = (int) $form['id'];
		$bad     = shedform_ineffective_rules( Shedform_Field_Manager::get_by_form( $form_id ) );
		if ( $bad ) {
			$out[ $form_id ] = array( 'title' => (string) $form['title'], 'fields' => $bad );
		}
	}
	return $out;
}

/**
 * フォーム編集画面の警告: 効かない検証ルールが入っているとき。
 */
function shedform_render_rule_notice( int $form_id, array $fields ): void {
	$bad      = shedform_ineffective_rules( $fields );
	$unneeded = shedform_ineffective_rules( $fields, true );
	if ( ! $bad && ! $unneeded ) {
		return;
	}
	$map = shedform_ineffective_rule_map();
	if ( $bad ) {
		echo '<div class="notice notice-warning inline shedform-ineffective-rule-notice" data-form-id="' . esc_attr( (string) $form_id ) . '">';
		echo '<p><strong>' . esc_html__( '検証が、効いていない項目があります。', 'shed-form' ) . '</strong> ' . esc_html__( 'この名前の検証ルールは、Shed Form に実装がなく、設定に入っていても、入力は確認されません。項目の「検証」を、置き換え先のルールに直してください。', 'shed-form' ) . '</p><ul style="list-style:disc;margin-left:20px">';
		foreach ( $bad as $key => $names ) {
			$parts = array();
			foreach ( array_unique( $names ) as $n ) {
				$parts[] = $n . ' → ' . $map[ $n ];
			}
			echo '<li>' . esc_html( $key . '： ' . implode( '／', $parts ) ) . '</li>';
		}
		echo '</ul></div>';
	}
	if ( $unneeded ) {
		// 直す必要はない（メール形式は、種類が確認する）。削除してよい、と、はっきり分けて示す。
		echo '<div class="notice notice-info inline shedform-unneeded-rule-notice" data-form-id="' . esc_attr( (string) $form_id ) . '">';
		echo '<p><strong>' . esc_html__( '不要な検証ルールがあります（削除してよい）。', 'shed-form' ) . '</strong> ' . esc_html__( '種類が「メール」の項目は、種類がメールの形式を確認するので、次のルールは、要りません。直す必要はなく、削除してかまいません。', 'shed-form' ) . ' ' . esc_html( implode( '、', array_keys( $unneeded ) ) ) . '</p>';
		echo '</div>';
	}
}

/**
 * Shed Form の画面の上に出す警告: 効かない検証ルールが入っているフォームの一覧。
 * Shed Form の管理画面（page=shedform…）だけに出す。
 */
function shedform_ineffective_rules_admin_notice(): void {
	if ( ! current_user_can( 'manage_options' ) ) {
		return;
	}
	$page = isset( $_GET['page'] ) ? sanitize_key( wp_unslash( $_GET['page'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- 表示の判定だけ
	if ( 0 !== strpos( $page, 'shedform' ) ) {
		return;
	}
	$forms = shedform_forms_with_ineffective_rules();
	if ( ! $forms ) {
		return;
	}
	echo '<div class="notice notice-warning"><p><strong>' . esc_html__( 'Shed Form: 検証が効いていないフォームがあります。', 'shed-form' ) . '</strong> '
		. esc_html__( '旧い版の変換ツール（MW WP Form Importer 1.0.12 以前）で取り込んだフォームの、次の項目の検証は、実装がなく、効いていません。', 'shed-form' ) . '</p><ul style="list-style:disc;margin-left:20px">';
	foreach ( $forms as $form_id => $info ) {
		echo '<li><a href="' . esc_url( admin_url( 'admin.php?page=shedform-forms&action=edit&form_id=' . $form_id ) ) . '">' . esc_html( $info['title'] ) . '</a>： ' . esc_html( implode( '、', array_keys( $info['fields'] ) ) ) . '</li>';
	}
	echo '</ul></div>';
}
add_action( 'admin_notices', 'shedform_ineffective_rules_admin_notice' );

/**
 * フォーム編集画面の警告: 入力画面で、本来の描画ができない種類の項目があるとき。
 */
function shedform_render_field_type_notice( int $form_id, array $fields ): void {
	$bad = shedform_undrawable_field_types( $fields );
	if ( ! $bad ) {
		return;
	}
	$names = array();
	foreach ( $bad as $key => $type ) {
		$names[] = $key . '（' . $type . '）';
	}
	echo '<div class="notice notice-warning inline shedform-field-type-notice" data-form-id="' . esc_attr( (string) $form_id ) . '">';
	echo '<p><strong>' . esc_html__( '入力画面で、本来の描画ができない種類の項目があります。', 'shed-form' ) . '</strong></p>';
	echo '<p>' . esc_html__( 'この項目は、テキスト欄として表示されます。必要なら、項目の種類を選び直してください。', 'shed-form' ) . ' ' . esc_html( implode( '、', $names ) ) . '</p>';
	echo '</div>';
}

/**
 * 管理画面で選べるフィールドの種類（本体の種類に、拡張の種類を加えたもの）。
 *
 * @param array $types 値 => ラベル
 * @return array
 */
function shedform_filter_field_types( array $types ): array {
	$filtered = apply_filters( 'shedform_field_types', $types );
	if ( ! is_array( $filtered ) ) {
		return $types;
	}
	$clean = array();
	foreach ( $filtered as $value => $label ) {
		$value = (string) $value;
		if ( preg_match( '/^[a-z][a-z0-9_]*$/', $value ) && is_string( $label ) ) {
			$clean[ $value ] = $label;
		}
	}
	// 本体の種類は、拡張が消したり、ラベルを変えたりできない。
	return $types + array_diff_key( $clean, $types );
}

/**
 * 値を持たない（表示専用の）フィールドの種類。
 *
 * 保存・必須判定・メール本文・確認画面の対象にしない。
 *
 * @return string[]
 */
function shedform_display_only_field_types(): array {
	$types = apply_filters( 'shedform_display_only_field_types', array() );
	if ( ! is_array( $types ) ) {
		return array();
	}
	$types = array_map( 'sanitize_key', array_filter( $types, 'is_string' ) );
	// 本体の種類は、表示専用にできない。
	return array_values( array_diff( $types, shedform_core_field_types() ) );
}

/**
 * フィールドが、値を持たない種類かどうか。
 *
 * @param array $field フィールド（DB行）
 */
function shedform_is_display_only_field( array $field ): bool {
	return in_array( (string) ( $field['field_type'] ?? '' ), shedform_display_only_field_types(), true );
}

/**
 * 条件の起点にできるフィールドの種類を、拡張が増やせるようにする（管理画面の条件の編集に使う）。
 *
 * @param string[] $types 本体の種類
 * @return string[] 本体の種類に、拡張が足した種類（本体の種類は、減らせない）
 */
function shedform_filter_condition_trigger_types( array $types ): array {
	$filtered = apply_filters( 'shedform_condition_trigger_types', $types );
	if ( ! is_array( $filtered ) ) {
		return $types;
	}
	$extra = array_map( 'sanitize_key', array_filter( $filtered, 'is_string' ) );
	return array_values( array_unique( array_merge( $types, $extra ) ) );
}

/**
 * メール設定を、拡張が差し替えられるようにする。
 *
 * @param array  $settings フォームの設定
 * @param int    $form_id  フォームID
 * @param array  $values   送信値
 * @param string $kind     'admin'（管理者通知）または 'reply'（自動返信）
 * @return array
 */
function shedform_filter_mail_settings( array $settings, int $form_id, array $values, string $kind ): array {
	$filtered = apply_filters( 'shedform_mail_settings', $settings, $form_id, $values, $kind );
	if ( ! is_array( $filtered ) ) {
		return $settings;
	}
	// 文字列だった設定は、文字列のまま使う（型の違う値は、元の値に戻す）。メールの組み立てが、型エラーで止まらないようにする。
	foreach ( $settings as $key => $value ) {
		if ( is_string( $value ) && array_key_exists( $key, $filtered ) && ! is_string( $filtered[ $key ] ) ) {
			$filtered[ $key ] = $value;
		}
	}
	return $filtered;
}

/**
 * 送信後の遷移先。同じサイトの URL だけを許可する。
 *
 * @param int   $form_id       フォームID
 * @param array $values        送信値
 * @param int   $submission_id 送信履歴ID（保存しないときは 0）
 * @return string 検証済みの URL。遷移しないときは空文字
 */
function shedform_filter_complete_redirect_url( int $form_id, array $values, int $submission_id ): string {
	$url = apply_filters( 'shedform_complete_redirect_url', '', $form_id, $values, $submission_id );
	if ( ! is_string( $url ) || '' === $url ) {
		return '';
	}
	$url = esc_url_raw( $url, array( 'http', 'https' ) );
	if ( '' === $url ) {
		return '';
	}
	// 許可していないホスト（外部サイト）の場合は、空文字にする。
	return (string) wp_validate_redirect( $url, '' );
}

/**
 * 完了メッセージを、拡張が差し替えられるようにする。
 *
 * @param string $message  完了メッセージ
 * @param int    $form_id  フォームID
 * @param array  $values   送信値
 * @return string
 */
function shedform_filter_complete_message( string $message, int $form_id, array $values ): string {
	$filtered = apply_filters( 'shedform_complete_message', $message, $form_id, $values );
	return is_string( $filtered ) ? $filtered : $message;
}

/**
 * ボタンの文言（確認・送信・戻る）を、拡張が差し替えられるようにする。
 *
 * @param array $settings フォームの設定
 * @param int   $form_id  フォームID
 * @param array $values   入力値（入力画面の初回は空）
 * @return array 差し替え後の設定
 */
function shedform_filter_submit_labels( array $settings, int $form_id, array $values ): array {
	$keys   = array( 'btn_confirm', 'btn_submit', 'btn_back' );
	$labels = array();
	foreach ( $keys as $key ) {
		if ( isset( $settings[ $key ] ) ) {
			$labels[ $key ] = (string) $settings[ $key ];
		}
	}
	$filtered = apply_filters( 'shedform_submit_labels', $labels, $form_id, $values );
	if ( ! is_array( $filtered ) ) {
		return $settings;
	}
	foreach ( $keys as $key ) {
		if ( isset( $filtered[ $key ] ) && is_string( $filtered[ $key ] ) && '' !== $filtered[ $key ] ) {
			$settings[ $key ] = $filtered[ $key ];
		}
	}
	return $settings;
}
