<?php
/**
 * サーバーの入力数の上限（PHP の max_input_vars）への備え
 *
 * PHP は、POST の変数の数が max_input_vars（既定 1000）を超えると、超えた分を、エラーなしで捨てる。
 * 項目が多いフォームで、後ろの入力が、気づかれずに失われることを防ぐ。
 *  - 送信時: 受け取った変数の数が上限に達していたら、受け付けずに、入力した人に知らせ、管理者に分かるように記録する
 *  - 管理画面: フォームが送る変数の数の見込みが、上限に近づいたら、知らせる
 *
 * @package Shed_Form
 */

defined( 'ABSPATH' ) || exit;

/** 見込みが、上限のこの割合に達したら、警告する。 */
const SHEDFORM_INPUT_LIMIT_WARN_RATIO = 0.7;

/** フォームの入力以外に、送られる変数の数の見込み（nonce・ステップ・フォーム ID・トークン・ハニーポット・Turnstile など）。 */
const SHEDFORM_INPUT_OVERHEAD_VARS = 15;

/** 記録を表示・保持する期間（秒）。 */
const SHEDFORM_INPUT_LIMIT_HITS_TTL = 30 * DAY_IN_SECONDS;

/**
 * このサーバーの、POST の変数の数の上限。
 *
 * @return int 0 以下は「上限なし（または不明）」
 */
function shedform_input_limit(): int {
	/**
	 * POST の変数の数の上限（既定は、PHP の max_input_vars）。確認や、特殊な環境のために、差し替えられる。
	 *
	 * @param int $limit 上限
	 */
	$limit = apply_filters( 'shedform_input_limit', (int) ini_get( 'max_input_vars' ) );
	return is_numeric( $limit ) ? (int) $limit : 0;
}

/**
 * 配列の要素（入れ子を含む）の数。PHP の max_input_vars は、入れ子の要素 1 つ 1 つを、1 変数として数える。
 *
 * @param array $post $_POST
 */
function shedform_count_post_vars( array $post ): int {
	$count = 0;
	foreach ( $post as $value ) {
		$count += is_array( $value ) ? max( 1, shedform_count_post_vars( $value ) ) : 1;
	}
	return $count;
}

/**
 * 受け取った変数の数が、上限に達していて、入力が捨てられた可能性があるか。
 *
 * PHP は、上限を超えた分を黙って捨てるため、受け取った数が、上限と同じ（または超える）ときは、捨てられたと判断する。
 *
 * @param int $received 受け取った変数の数
 * @param int $limit    上限（0 以下は、上限なし）
 */
function shedform_post_input_truncated( int $received, int $limit ): bool {
	return $limit > 0 && $received >= $limit;
}

/**
 * フォームが送る変数の数の、最大の見込み。
 *
 * @param array $fields フォームの全フィールド（DB行）
 */
function shedform_estimate_post_vars( array $fields ): int {
	$total = SHEDFORM_INPUT_OVERHEAD_VARS;
	foreach ( $fields as $field ) {
		if ( function_exists( 'shedform_is_display_only_field' ) && shedform_is_display_only_field( $field ) ) {
			continue;
		}
		if ( 'checkbox' === ( $field['field_type'] ?? '' ) ) {
			// すべての選択肢を選んだときが、最大
			$options = json_decode( (string) ( $field['options'] ?? '[]' ), true );
			$total  += max( 1, is_array( $options ) ? count( $options ) : 1 );
			continue;
		}
		++$total;
	}
	return $total;
}

/**
 * 見込みと上限から、状態を決める。
 *
 * @param int   $estimated  フォームが送る変数の数の見込み
 * @param int   $limit      上限（0 以下は、上限なし）
 * @param float $warn_ratio 警告する割合
 * @return string 'ok'・'warn'（上限に近い）・'over'（上限を超える）
 */
function shedform_input_limit_status( int $estimated, int $limit, float $warn_ratio = SHEDFORM_INPUT_LIMIT_WARN_RATIO ): string {
	if ( $limit <= 0 ) {
		return 'ok';
	}
	if ( $estimated >= $limit ) {
		return 'over';
	}
	return $estimated >= (int) ceil( $limit * $warn_ratio ) ? 'warn' : 'ok';
}

/**
 * 上限に達した記録を、1 件ぶん足す（純粋な処理。古い記録は消す）。
 *
 * @param array $hits    保存済みの記録（フォーム ID => [count, last, limit, received]）
 * @param int   $form_id フォーム ID
 * @param int   $received 受け取った変数の数
 * @param int   $limit   上限
 * @param int   $now     現在の時刻（UNIX 時間）
 * @param int   $ttl     記録を保持する期間（秒）
 * @return array
 */
function shedform_merge_input_limit_hit( array $hits, int $form_id, int $received, int $limit, int $now, int $ttl = SHEDFORM_INPUT_LIMIT_HITS_TTL ): array {
	foreach ( $hits as $id => $hit ) {
		if ( ! is_array( $hit ) || (int) ( $hit['last'] ?? 0 ) < $now - $ttl ) {
			unset( $hits[ $id ] );
		}
	}
	$previous        = $hits[ $form_id ]['count'] ?? 0;
	$hits[ $form_id ] = array(
		'count'    => (int) $previous + 1,
		'last'     => $now,
		'limit'    => $limit,
		'received' => $received,
	);
	return $hits;
}

/**
 * 上限に達したことを記録する（管理画面で知らせるため）。書き込みは、フォームごとに 1 分に 1 回までにする。
 */
function shedform_record_input_limit_hit( int $form_id, int $received, int $limit ): void {
	if ( get_transient( 'shedform_ilh_' . $form_id ) ) {
		return;
	}
	set_transient( 'shedform_ilh_' . $form_id, 1, MINUTE_IN_SECONDS );

	$hits = get_option( 'shedform_input_limit_hits', array() );
	update_option( 'shedform_input_limit_hits', shedform_merge_input_limit_hit( is_array( $hits ) ? $hits : array(), $form_id, $received, $limit, time() ), false );

	if ( defined( 'WP_DEBUG' ) && WP_DEBUG ) {
		error_log( sprintf( '[Shed Form] form_id=%d: received %d input variables, which reaches the server limit (%d). Input may have been dropped.', $form_id, $received, $limit ) ); // phpcs:ignore WordPress.PHP.DevelopmentFunctions.error_log_error_log
	}
}

/**
 * フォームの記録を、フォームの削除のときに消す。
 */
function shedform_forget_input_limit_hits( $form_id ): void {
	$hits = get_option( 'shedform_input_limit_hits', array() );
	if ( is_array( $hits ) && isset( $hits[ (int) $form_id ] ) ) {
		unset( $hits[ (int) $form_id ] );
		update_option( 'shedform_input_limit_hits', $hits, false );
	}
}

/**
 * 管理画面（フォーム編集）の通知の内容を決める（純粋な処理）。通知は、常に 1 つだけ。
 *
 * 「実際に送信が受け付けられなかった記録」と「フォームの入力数の見込み」を、1 つの通知にまとめる。
 *
 * @param array|null $hit       上限に達した記録（count・last・limit・received）。なければ null
 * @param int        $estimated フォームが送る変数の数の見込み
 * @param int        $limit     サーバーの上限（0 以下は、上限なし）
 * @param int        $now       現在の時刻（UNIX 時間）
 * @param string     $date_text 記録の最後の時刻を、表示用に整えた文字列
 * @return array|null level（error・warning・info）・title・lines（文）・has_record（記録を消すボタンを出すか）。通知が要らないときは null
 */
function shedform_input_limit_notice_data( ?array $hit, int $estimated, int $limit, int $now, string $date_text = '' ): ?array {
	$status = shedform_input_limit_status( $estimated, $limit );
	$recent = null !== $hit && (int) ( $hit['last'] ?? 0 ) >= $now - SHEDFORM_INPUT_LIMIT_HITS_TTL;

	$numbers = sprintf(
		/* translators: 1: estimated maximum number of input variables, 2: server limit (max_input_vars) */
		__( 'このフォームは、最大で約 %1$d 個の入力値を送ります。このサーバーで受け付けられる上限は %2$d 個です。', 'shed-form' ),
		$estimated,
		$limit
	);
	$howto = __( '対処: フォームの項目を減らすか、サーバーの設定（PHP の max_input_vars）を大きくしてください。上限を超えた入力は、エラーなしで失われるため、そのままにしないでください。', 'shed-form' );

	if ( $recent ) {
		$happened = sprintf(
			/* translators: 1: number of times, 2: date and time of the last occurrence */
			__( '実際に、送信が %1$d 回、受け付けられませんでした（最後: %2$s）。', 'shed-form' ),
			(int) ( $hit['count'] ?? 0 ),
			$date_text
		);
		if ( 'ok' === $status ) {
			// 項目を減らすなどして、いまは、上限の範囲に収まっている
			return array(
				'level'      => 'info',
				'title'      => __( '過去に、入力数の上限で、送信が受け付けられなかった記録があります。', 'shed-form' ),
				'lines'      => array(
					$happened,
					sprintf(
						/* translators: 1: estimated maximum number of input variables, 2: server limit (max_input_vars) */
						__( 'いまは、このフォームの入力数の見込み（約 %1$d 個）が、サーバーの上限（%2$d 個）の範囲に収まっています。問題がなければ、記録を消してください。', 'shed-form' ),
						$estimated,
						$limit
					),
				),
				'has_record' => true,
			);
		}
		return array(
			'level'      => 'error',
			'title'      => __( '入力項目が多すぎて、送信が受け付けられていません。', 'shed-form' ),
			'lines'      => array( $happened, $numbers, $howto ),
			'has_record' => true,
		);
	}

	if ( 'over' === $status ) {
		return array(
			'level'      => 'error',
			'title'      => __( '入力項目が多すぎて、送信できない可能性があります。', 'shed-form' ),
			'lines'      => array( $numbers, $howto ),
			'has_record' => false,
		);
	}
	if ( 'warn' === $status ) {
		return array(
			'level'      => 'warning',
			'title'      => __( '入力項目の数が、サーバーの上限に近づいています。', 'shed-form' ),
			'lines'      => array( $numbers, $howto ),
			'has_record' => false,
		);
	}
	return null;
}

/**
 * 管理画面（フォーム編集）の通知を出力する。
 *
 * @param int   $form_id フォーム ID
 * @param array $fields  フォームの全フィールド（DB行）
 */
function shedform_render_input_limit_notice( int $form_id, array $fields ): void {
	$hits = get_option( 'shedform_input_limit_hits', array() );
	$hit  = is_array( $hits ) && isset( $hits[ $form_id ] ) && is_array( $hits[ $form_id ] ) ? $hits[ $form_id ] : null;

	$data = shedform_input_limit_notice_data(
		$hit,
		shedform_estimate_post_vars( $fields ),
		shedform_input_limit(),
		time(),
		$hit ? wp_date( 'Y-m-d H:i', (int) ( $hit['last'] ?? 0 ) ) : ''
	);
	if ( null === $data ) {
		return;
	}

	$classes = array(
		'error'   => 'notice-error',
		'warning' => 'notice-warning',
		'info'    => 'notice-info',
	);
	echo '<div class="notice ' . esc_attr( $classes[ $data['level'] ] ?? 'notice-warning' ) . ' inline shedform-input-limit-notice" data-form-id="' . esc_attr( (string) $form_id ) . '">';
	echo '<p><strong>' . esc_html( $data['title'] ) . '</strong></p>';
	foreach ( $data['lines'] as $line ) {
		echo '<p>' . esc_html( $line ) . '</p>';
	}
	if ( $data['has_record'] ) {
		echo '<p><button type="button" class="button button-small shedform-input-limit-clear">' . esc_html__( '記録を消す', 'shed-form' ) . '</button></p>';
	}
	echo '</div>';
}

/**
 * 上限に達した記録を消す（管理画面のボタンから）。
 */
function shedform_ajax_clear_input_limit_hit(): void {
	check_ajax_referer( 'shedform_admin_nonce', 'nonce' );

	if ( ! current_user_can( 'manage_options' ) ) {
		wp_send_json_error( __( '権限がありません。', 'shed-form' ), 403 );
	}

	$form_id = absint( $_POST['form_id'] ?? 0 );
	if ( $form_id <= 0 ) {
		wp_send_json_error( __( 'フォームが見つかりません。', 'shed-form' ), 404 );
	}

	shedform_forget_input_limit_hits( $form_id );
	wp_send_json_success();
}
