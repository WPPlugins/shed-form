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
