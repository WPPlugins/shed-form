<?php
/**
 * 条件分岐の評価（extras.conditions）
 *
 * @package Shed_Form
 */

defined( 'ABSPATH' ) || exit;

/**
 * 条件の起点フィールドの値を、文字列の配列にそろえる。
 *
 * @param mixed $value 送信値（文字列または配列）
 * @return string[]
 */
function shedform_condition_selected_values( $value ): array {
	if ( is_array( $value ) ) {
		return array_map( 'strval', array_values( $value ) );
	}
	$value = (string) $value;
	return '' !== $value ? array( $value ) : array();
}

/**
 * 条件の対象になっている各フィールドの表示状態を求める。
 *
 * 規則:
 * - action が show 以外の行（hide）は、起点の値が一致したら対象を隠す。どれか 1 行でも一致したら隠れる。
 * - show の行は、同じ起点フィールドの行どうしは「どれか 1 行が一致」で表示（IN）。
 *   異なる起点フィールドの show の行どうしは、すべて満たしたときだけ表示（AND）。
 * - 単一の行だけの場合は、従来と同じ結果になる。
 *
 * @param array $fields フォームの全フィールド（DB行）
 * @param array $values field_key => 送信値
 * @return array<string,bool> field_key => true（表示）| false（非表示）。条件の対象のみ。
 */
function shedform_compute_condition_visibility( array $fields, array $values ): array {
	$state = array();

	foreach ( $fields as $field ) {
		$extras     = json_decode( $field['extras'] ?? '{}', true );
		$conditions = is_array( $extras ) ? ( $extras['conditions'] ?? array() ) : array();
		if ( empty( $conditions ) || ! is_array( $conditions ) ) {
			continue;
		}

		$trigger_key = (string) ( $field['field_key'] ?? '' );
		$selected    = shedform_condition_selected_values( $values[ $trigger_key ] ?? '' );

		foreach ( $conditions as $cond ) {
			if ( ! is_array( $cond ) ) {
				continue;
			}
			$trigger_val = (string) ( $cond['trigger_value'] ?? '' );
			$is_show     = 'show' === ( $cond['action'] ?? 'show' );
			$matched     = in_array( $trigger_val, $selected, true );

			/**
			 * 条件の行が一致したかを、拡張が差し替えられる（演算子の拡張など）。
			 *
			 * @param bool  $matched  本体の判定（値の一致）
			 * @param array $cond     条件の行
			 * @param array $selected 起点フィールドの選択値（文字列の配列）
			 * @param array $values   送信値の全体
			 */
			$matched = (bool) apply_filters( 'shedform_condition_matched', $matched, $cond, $selected, $values );

			foreach ( (array) ( $cond['targets'] ?? array() ) as $target ) {
				$target = (string) $target;
				if ( ! isset( $state[ $target ] ) ) {
					$state[ $target ] = array(
						'hide'   => false,
						'groups' => array(),
					);
				}
				if ( $is_show ) {
					$state[ $target ]['groups'][ $trigger_key ] = ( $state[ $target ]['groups'][ $trigger_key ] ?? false ) || $matched;
				} elseif ( $matched ) {
					$state[ $target ]['hide'] = true;
				}
			}
		}
	}

	$visibility = array();
	foreach ( $state as $target => $s ) {
		$visible = ! $s['hide'];
		foreach ( $s['groups'] as $group_ok ) {
			if ( ! $group_ok ) {
				$visible = false;
			}
		}
		$visibility[ $target ] = $visible;
	}

	/**
	 * 条件の結果（field_key => 表示するか）を、拡張が差し替えられる。
	 *
	 * @param array $visibility field_key => bool
	 * @param array $fields     フォームの全フィールド（DB行）
	 * @param array $values     送信値
	 */
	$filtered = apply_filters( 'shedform_visibility', $visibility, $fields, $values );
	if ( ! is_array( $filtered ) ) {
		return $visibility;
	}
	$clean = array();
	foreach ( $filtered as $key => $visible ) {
		$clean[ (string) $key ] = (bool) $visible;
	}
	return $clean;
}

/**
 * 条件分岐によって非表示になるフィールドキーの一覧を返す。
 *
 * @param array $fields           フォームの全フィールド（DB行）
 * @param array $submitted_values サニタイズ済み field_key => 値
 * @return string[]               非表示になるフィールドキーの配列
 */
function shedform_evaluate_hidden_field_keys( array $fields, array $submitted_values ): array {
	$hidden = array();
	foreach ( shedform_compute_condition_visibility( $fields, $submitted_values ) as $key => $visible ) {
		if ( ! $visible ) {
			$hidden[] = (string) $key;
		}
	}
	return $hidden;
}
