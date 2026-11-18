<?php
/**
 * Shed Form アンインストール処理
 */

defined( 'WP_UNINSTALL_PLUGIN' ) || exit;

global $wpdb;

// DBテーブル削除（依存関係のある順序で削除）
// phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching,WordPress.DB.DirectDatabaseQuery.SchemaChange,WordPress.DB.PreparedSQL.InterpolatedNotPrepared,PluginCheck.Security.DirectDB.UnescapedDBParameter -- uninstall DROP TABLE; $wpdb->prefix is safe, no user input
$wpdb->query( "DROP TABLE IF EXISTS {$wpdb->prefix}shedform_mail_logs" );
$wpdb->query( "DROP TABLE IF EXISTS {$wpdb->prefix}shedform_submission_files" );
$wpdb->query( "DROP TABLE IF EXISTS {$wpdb->prefix}shedform_submission_memos" );
$wpdb->query( "DROP TABLE IF EXISTS {$wpdb->prefix}shedform_submission_fields" );
$wpdb->query( "DROP TABLE IF EXISTS {$wpdb->prefix}shedform_submissions" );
$wpdb->query( "DROP TABLE IF EXISTS {$wpdb->prefix}shedform_form_settings" );
$wpdb->query( "DROP TABLE IF EXISTS {$wpdb->prefix}shedform_form_fields" );
$wpdb->query( "DROP TABLE IF EXISTS {$wpdb->prefix}shedform_form_rows" );
$wpdb->query( "DROP TABLE IF EXISTS {$wpdb->prefix}shedform_forms" );
// phpcs:enable

// オプション全削除
delete_option( 'shedform_version' );
delete_option( 'shedform_admin_email' );
delete_option( 'shedform_default_from_name' );
delete_option( 'shedform_default_from_email' );
delete_option( 'shedform_show_credit' );
delete_option( 'shedform_mail_log_retention_days' );
delete_option( 'shedform_mail_log_retention_armed_at' );
delete_option( 'shedform_retention_last_run' );
wp_clear_scheduled_hook( 'shedform_retention_cleanup' );
// クラウドフレーズ関連
delete_option( 'shedform_default_phrases_cache' );
delete_option( 'shedform_phrases_cache_version' );
delete_option( 'shedform_phrases_cache_updated' );
delete_option( 'shedform_phrases_update_available' );
// 旧 Turnstile オプション（Shed Turnstile に移管済み）
delete_option( 'shedform_turnstile_site_key' );
delete_option( 'shedform_turnstile_secret_key' );
delete_option( 'shedform_turnstile_enabled' );
// 旧プレフィックスから移行されたオプション
delete_option( 'shedform_settings' );
// サーバーの入力数の上限に達した記録と、その書き込みを制限する一時データ
delete_option( 'shedform_input_limit_hits' );
// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- bulk transient cleanup in uninstall context; no WP API for LIKE-pattern deletion
$wpdb->query(
	$wpdb->prepare(
		"DELETE FROM {$wpdb->options} WHERE option_name LIKE %s OR option_name LIKE %s", // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- $wpdb->options is a core table name, not user input
		$wpdb->esc_like( '_transient_shedform_' ) . '%', // 送信途中のセッション（shedform_token_）・頻度制限（shedform_rate_）・入力数の上限（shedform_ilh_）など、すべて
		$wpdb->esc_like( '_transient_timeout_shedform_' ) . '%'
	)
);

// アップロードディレクトリを削除
$shedform_upload_dir = wp_upload_dir();
$shedform_dir        = trailingslashit( $shedform_upload_dir['basedir'] ) . 'shed-form';
if ( is_dir( $shedform_dir ) ) {
	require_once ABSPATH . 'wp-admin/includes/file.php';
	WP_Filesystem();
	global $wp_filesystem;
	$wp_filesystem->delete( $shedform_dir, true );
}
