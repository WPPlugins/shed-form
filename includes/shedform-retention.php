<?php
/**
 * 保持期間（古い送信履歴・メール送信履歴の自動削除）
 *
 * @package Shed_Form
 */

defined( 'ABSPATH' ) || exit;

// 設定の上限（日）。0 または空は、無期限（既定）。
if ( ! defined( 'SHEDFORM_RETENTION_MAX_DAYS' ) ) {
	define( 'SHEDFORM_RETENTION_MAX_DAYS', 3650 );
}

/**
 * 保持期間の入力値を整える（0 = 無期限、上限あり）。
 *
 * @param mixed $value 入力値
 */
function shedform_sanitize_retention_days( $value ): int {
	// 負の値は、無期限（0）にする（absint だと、-5 が 5 日になり、意図しない削除につながる）。
	$days = (int) $value;
	return $days < 1 ? 0 : min( $days, SHEDFORM_RETENTION_MAX_DAYS );
}

/**
 * フォームの送信履歴の保持期間（日）。0 = 無期限。
 */
function shedform_retention_days( int $form_id ): int {
	return shedform_sanitize_retention_days( Shedform_Settings::get( $form_id, 'retention_days', '0' ) );
}

/**
 * 保持期間の境目の日時（サイトのタイムゾーン。この日時より古いものが、削除の対象）。
 */
function shedform_retention_cutoff( int $days ): string {
	return wp_date( 'Y-m-d H:i:s', time() - $days * DAY_IN_SECONDS );
}

/**
 * 保持期間を超えている送信の件数（削除は行わない）。
 */
function shedform_retention_count( int $form_id, int $days ): int {
	global $wpdb;
	if ( $days < 1 ) {
		return 0;
	}
	return (int) $wpdb->get_var( // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching
		$wpdb->prepare(
			"SELECT COUNT(*) FROM {$wpdb->prefix}shedform_submissions WHERE form_id = %d AND created_at < %s", // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- table name is $wpdb->prefix plus a fixed name
			$form_id,
			shedform_retention_cutoff( $days )
		)
	);
}

/**
 * メール送信履歴で、保持期間を超えている件数。
 */
function shedform_retention_mail_log_count( int $days ): int {
	global $wpdb;
	if ( $days < 1 ) {
		return 0;
	}
	return (int) $wpdb->get_var( // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching
		$wpdb->prepare(
			"SELECT COUNT(*) FROM {$wpdb->prefix}shedform_mail_logs WHERE sent_at < %s", // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- table name is $wpdb->prefix plus a fixed name
			shedform_retention_cutoff( $days )
		)
	);
}

/**
 * 送信履歴を、項目・メモ・添付ファイル（ディスク上のファイルを含む）と一緒に削除する。
 *
 * @param int[] $ids 送信 ID の一覧
 * @return int 削除した件数
 */
function shedform_delete_submissions_by_ids( array $ids ): int {
	global $wpdb;

	$ids = array_values( array_filter( array_map( 'absint', $ids ) ) );
	if ( empty( $ids ) ) {
		return 0;
	}
	$in = implode( ',', $ids ); // absint 済みの整数だけ

	// phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching,WordPress.DB.PreparedSQL.NotPrepared,WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- $in is a list of integers (absint); table names are $wpdb->prefix plus fixed names
	$file_paths = $wpdb->get_col( "SELECT file_path FROM {$wpdb->prefix}shedform_submission_files WHERE submission_id IN ({$in})" );
	foreach ( $file_paths as $path ) {
		if ( is_string( $path ) && '' !== $path && file_exists( $path ) ) {
			wp_delete_file( $path );
		}
	}
	$wpdb->query( "DELETE FROM {$wpdb->prefix}shedform_submission_files WHERE submission_id IN ({$in})" );
	$wpdb->query( "DELETE FROM {$wpdb->prefix}shedform_submission_fields WHERE submission_id IN ({$in})" );
	$wpdb->query( "DELETE FROM {$wpdb->prefix}shedform_submission_memos WHERE submission_id IN ({$in})" );
	$deleted = (int) $wpdb->query( "DELETE FROM {$wpdb->prefix}shedform_submissions WHERE id IN ({$in})" );
	// phpcs:enable

	return $deleted;
}

/**
 * フォームの送信履歴を、すべて削除する（小分けで）。
 *
 * @return int 削除した件数
 */
function shedform_delete_all_submissions_of_form( int $form_id ): int {
	global $wpdb;
	$total = 0;
	while ( true ) {
		$ids = $wpdb->get_col( // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching
			$wpdb->prepare(
				"SELECT id FROM {$wpdb->prefix}shedform_submissions WHERE form_id = %d ORDER BY id ASC LIMIT 500", // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- table name is $wpdb->prefix plus a fixed name
				$form_id
			)
		);
		if ( empty( $ids ) ) {
			break;
		}
		$n      = shedform_delete_submissions_by_ids( $ids );
		$total += $n;
		if ( $n < 1 ) {
			break;
		}
	}
	return $total;
}

/**
 * 定期処理: 保持期間を超えた送信履歴・メール送信履歴を削除する。
 * 1 回の処理は、小分け（200 件）と時間の上限で止め、残りは次回に回す。
 *
 * @param float|null $time_limit 実行時間の上限（秒）。null で既定
 * @return array{submissions:int,mail_logs:int}
 */
function shedform_retention_cleanup( ?float $time_limit = null ): array {
	global $wpdb;

	$limit   = null === $time_limit ? (float) apply_filters( 'shedform_retention_time_limit', 20.0 ) : $time_limit;
	$started = microtime( true );
	$batch   = (int) apply_filters( 'shedform_retention_batch_size', 200 );
	$batch   = max( 1, min( 1000, $batch ) );
	$result  = array(
		'submissions' => 0,
		'mail_logs'   => 0,
	);

	// フォームごとの保持期間（0 = 無期限のフォームは対象外）
	$settings = $wpdb->get_results( // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching
		$wpdb->prepare(
			"SELECT form_id, setting_value FROM {$wpdb->prefix}shedform_form_settings WHERE setting_key = %s", // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- table name is $wpdb->prefix plus a fixed name
			'retention_days'
		),
		ARRAY_A
	);
	foreach ( (array) $settings as $row ) {
		$form_id = (int) $row['form_id'];
		$days    = shedform_sanitize_retention_days( $row['setting_value'] );
		if ( $days < 1 ) {
			continue;
		}
		// 保持期間を変えた直後は、取り消せる猶予（1 時間）をおく
		$armed_at = (int) Shedform_Settings::get( $form_id, 'retention_armed_at', '0' );
		if ( $armed_at > time() ) {
			continue;
		}
		$cutoff = shedform_retention_cutoff( $days );
		while ( ( microtime( true ) - $started ) < $limit ) {
			$ids = $wpdb->get_col( // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching
				$wpdb->prepare(
					"SELECT id FROM {$wpdb->prefix}shedform_submissions WHERE form_id = %d AND created_at < %s ORDER BY id ASC LIMIT %d", // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- table name is $wpdb->prefix plus a fixed name
					$form_id,
					$cutoff,
					$batch
				)
			);
			if ( empty( $ids ) ) {
				break;
			}
			$n = shedform_delete_submissions_by_ids( $ids );
			$result['submissions'] += $n;
			/**
			 * 保持期間で、送信履歴を削除したあとに呼ばれる。
			 *
			 * @param int   $form_id フォームID
			 * @param int[] $ids     削除した送信 ID
			 */
			do_action( 'shedform_submissions_purged', $form_id, array_map( 'intval', $ids ) );
			if ( $n < 1 ) {
				break; // 削除できないとき、同じ行を繰り返さない
			}
		}
	}

	// メール送信履歴（全体の設定）
	$mail_days = shedform_sanitize_retention_days( get_option( 'shedform_mail_log_retention_days', '0' ) );
	$armed     = (int) get_option( 'shedform_mail_log_retention_armed_at', 0 );
	if ( $mail_days > 0 && $armed <= time() ) {
		$cutoff = shedform_retention_cutoff( $mail_days );
		while ( ( microtime( true ) - $started ) < $limit ) {
			$n = (int) $wpdb->query( // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching
				$wpdb->prepare(
					"DELETE FROM {$wpdb->prefix}shedform_mail_logs WHERE sent_at < %s ORDER BY id ASC LIMIT %d", // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- table name is $wpdb->prefix plus a fixed name
					$cutoff,
					$batch
				)
			);
			$result['mail_logs'] += $n;
			if ( $n < 1 ) {
				break;
			}
		}
	}

	// 件数と日時だけを記録する（削除した内容は残さない）
	if ( $result['submissions'] > 0 || $result['mail_logs'] > 0 ) {
		update_option(
			'shedform_retention_last_run',
			array(
				'time'        => time(),
				'submissions' => $result['submissions'],
				'mail_logs'   => $result['mail_logs'],
			),
			false
		);
	}

	return $result;
}
add_action( 'shedform_retention_cleanup', 'shedform_retention_cleanup' );

/**
 * 定期処理を登録する（1 日 1 回）。
 */
function shedform_retention_schedule(): void {
	if ( ! wp_next_scheduled( 'shedform_retention_cleanup' ) ) {
		wp_schedule_event( time() + HOUR_IN_SECONDS, 'daily', 'shedform_retention_cleanup' );
	}
}

/**
 * Ajax: 保持期間を超えている件数（保存の前の確認用。削除はしない）
 */
function shedform_ajax_retention_count(): void {
	check_ajax_referer( 'shedform_admin_nonce', 'nonce' );
	if ( ! current_user_can( 'manage_options' ) ) {
		wp_send_json_error( __( '権限がありません。', 'shed-form' ), 403 );
	}
	$days    = shedform_sanitize_retention_days( intval( wp_unslash( $_POST['days'] ?? 0 ) ) );
	$kind    = isset( $_POST['kind'] ) && 'mail' === sanitize_key( wp_unslash( $_POST['kind'] ) ) ? 'mail' : 'form';
	$form_id = absint( $_POST['form_id'] ?? 0 );
	$count   = 'mail' === $kind ? shedform_retention_mail_log_count( $days ) : ( $form_id > 0 ? shedform_retention_count( $form_id, $days ) : 0 );
	wp_send_json_success(
		array(
			'days'  => $days,
			'count' => $count,
		)
	);
}
add_action( 'wp_ajax_shedform_retention_count', 'shedform_ajax_retention_count' );
