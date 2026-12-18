<?php
/**
 * Plugin Name: Shed Form
 * Plugin URI:  https://wpshed.jp/plugins/shed-form/
 * Description: 確認画面付き・営業メール自動ブロック対応のお問い合わせフォームプラグイン
 * Version:     1.16.0
 * Author:      WP Shed
 * Author URI:  https://wpshed.jp
 * License:     GPL-2.0-or-later
 * License URI: https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain: shed-form
 * Domain Path: /languages
 * Requires at least: 6.0
 * Requires PHP: 8.1
 */

defined( 'ABSPATH' ) || exit;

define( 'SHEDFORM_VERSION', '1.16.0' );
// 1.15.0 までの Turnstile のエラーの既定の文（1.16.0 で変えた。保存されたままのフォームを新しい文に移すため）
define( 'SHEDFORM_TURNSTILE_ERROR_OLD', 'セキュリティ検証に失敗しました。ページを再読み込みしてやり直してください。' );
// 拡張ポイント（アドオン用のフィルター・アクション）の版。アドオンは、これで、必要な拡張ポイントがあるかを判定する。
define( 'SHEDFORM_EXTENSION_API', 3 );
define( 'SHEDFORM_DIR', plugin_dir_path( __FILE__ ) );
define( 'SHEDFORM_URL', plugin_dir_url( __FILE__ ) );

// バージョンチェック・マイグレーション
add_action( 'plugins_loaded', 'shedform_check_version' );
function shedform_check_version(): void {
	// v2.0.0 以降は shedform_version、それ以前は wsf_version に保存されていた
	$installed = get_option( 'shedform_version', '' );
	if ( '' === $installed ) {
		$installed = get_option( 'wsf_version', '0' );
	}

	if ( version_compare( $installed, SHEDFORM_VERSION, '<' ) ) {
		shedform_run_migrations( $installed );
		update_option( 'shedform_version', SHEDFORM_VERSION );
	}
}

// DBテーブル作成
function shedform_create_tables(): void {
	global $wpdb;
	$charset_collate = $wpdb->get_charset_collate();

	// shedform_forms
	$table_forms = $wpdb->prefix . 'shedform_forms';
	$sql_forms = "CREATE TABLE {$table_forms} (
		id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
		title varchar(200) NOT NULL,
		status tinyint(1) NOT NULL DEFAULT 1,
		created_at datetime NOT NULL DEFAULT CURRENT_TIMESTAMP,
		updated_at datetime NOT NULL DEFAULT CURRENT_TIMESTAMP,
		PRIMARY KEY (id)
	) {$charset_collate};";

	// shedform_form_rows
	$table_rows = $wpdb->prefix . 'shedform_form_rows';
	$sql_rows = "CREATE TABLE {$table_rows} (
		id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
		form_id bigint(20) unsigned NOT NULL,
		row_label varchar(200) DEFAULT NULL,
		columns varchar(20) NOT NULL DEFAULT 'full',
		sort_order int(11) NOT NULL DEFAULT 0,
		PRIMARY KEY (id),
		KEY idx_form_id (form_id)
	) {$charset_collate};";

	// shedform_form_fields
	$table_fields = $wpdb->prefix . 'shedform_form_fields';
	$sql_fields = "CREATE TABLE {$table_fields} (
		id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
		form_id bigint(20) unsigned NOT NULL,
		row_id bigint(20) unsigned DEFAULT NULL,
		col_index tinyint(1) NOT NULL DEFAULT 0,
		field_key varchar(100) NOT NULL,
		field_type varchar(50) NOT NULL,
		label varchar(200) NOT NULL,
		placeholder varchar(200) DEFAULT NULL,
		required tinyint(1) NOT NULL DEFAULT 0,
		options longtext DEFAULT NULL,
		validation longtext DEFAULT NULL,
		extras longtext DEFAULT NULL,
		sort_order int(11) NOT NULL DEFAULT 0,
		PRIMARY KEY (id),
		KEY idx_form_id (form_id),
		KEY idx_row_id (row_id),
		KEY idx_sort_order (sort_order)
	) {$charset_collate};";

	// shedform_form_settings
	$table_settings = $wpdb->prefix . 'shedform_form_settings';
	$sql_settings = "CREATE TABLE {$table_settings} (
		id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
		form_id bigint(20) unsigned NOT NULL,
		setting_key varchar(100) NOT NULL,
		setting_value longtext DEFAULT NULL,
		PRIMARY KEY (id),
		KEY idx_form_id (form_id),
		UNIQUE KEY idx_form_setting (form_id, setting_key)
	) {$charset_collate};";

	// shedform_submissions
	$table_submissions = $wpdb->prefix . 'shedform_submissions';
	$sql_submissions = "CREATE TABLE {$table_submissions} (
		id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
		form_id bigint(20) unsigned NOT NULL,
		serial_number varchar(100) DEFAULT NULL,
		status tinyint(2) NOT NULL DEFAULT 0,
		ip_address varchar(45) DEFAULT NULL,
		user_agent varchar(500) DEFAULT NULL,
		spam_score tinyint(3) unsigned NOT NULL DEFAULT 0,
		spam_reasons text DEFAULT NULL,
		created_at datetime NOT NULL DEFAULT CURRENT_TIMESTAMP,
		PRIMARY KEY (id),
		KEY idx_form_id (form_id),
		KEY idx_status (status),
		KEY idx_created_at (created_at)
	) {$charset_collate};";

	// shedform_submission_fields
	$table_sub_fields = $wpdb->prefix . 'shedform_submission_fields';
	$sql_sub_fields = "CREATE TABLE {$table_sub_fields} (
		id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
		submission_id bigint(20) unsigned NOT NULL,
		field_key varchar(100) NOT NULL,
		field_label varchar(200) NOT NULL,
		field_value longtext DEFAULT NULL,
		field_type varchar(50) NOT NULL DEFAULT 'text',
		PRIMARY KEY (id),
		KEY idx_submission_id (submission_id)
	) {$charset_collate};";

	// shedform_submission_memos
	$table_sub_memos = $wpdb->prefix . 'shedform_submission_memos';
	$sql_sub_memos = "CREATE TABLE {$table_sub_memos} (
		id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
		submission_id bigint(20) unsigned NOT NULL,
		memo text NOT NULL,
		created_by bigint(20) unsigned NOT NULL DEFAULT 0,
		created_at datetime NOT NULL DEFAULT CURRENT_TIMESTAMP,
		PRIMARY KEY (id),
		KEY idx_submission_id (submission_id)
	) {$charset_collate};";

	// shedform_mail_logs
	$table_mail_logs = $wpdb->prefix . 'shedform_mail_logs';
	$sql_mail_logs = "CREATE TABLE {$table_mail_logs} (
		id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
		submission_id bigint(20) unsigned DEFAULT NULL,
		mail_type varchar(50) NOT NULL,
		to_email varchar(200) NOT NULL,
		cc_email text DEFAULT NULL,
		bcc_email text DEFAULT NULL,
		from_header varchar(500) DEFAULT NULL,
		reply_to varchar(320) DEFAULT NULL,
		subject varchar(500) NOT NULL,
		body longtext NOT NULL,
		status varchar(20) NOT NULL DEFAULT 'sent',
		error_message text DEFAULT NULL,
		sent_at datetime NOT NULL DEFAULT CURRENT_TIMESTAMP,
		PRIMARY KEY (id),
		KEY idx_submission_id (submission_id),
		KEY idx_mail_type (mail_type),
		KEY idx_status (status),
		KEY idx_sent_at (sent_at)
	) {$charset_collate};";

	$sql_sub_files = "CREATE TABLE {$wpdb->prefix}shedform_submission_files (
		id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
		submission_id bigint(20) unsigned NOT NULL,
		field_key varchar(100) NOT NULL,
		original_name varchar(255) NOT NULL,
		file_path varchar(500) NOT NULL,
		file_size int(10) unsigned NOT NULL DEFAULT 0,
		mime_type varchar(100) NOT NULL DEFAULT '',
		created_at datetime NOT NULL DEFAULT CURRENT_TIMESTAMP,
		PRIMARY KEY (id),
		KEY idx_submission_id (submission_id)
	) {$charset_collate};";

	require_once ABSPATH . 'wp-admin/includes/upgrade.php';
	dbDelta( $sql_forms );
	dbDelta( $sql_rows );
	dbDelta( $sql_fields );
	dbDelta( $sql_settings );
	dbDelta( $sql_submissions );
	dbDelta( $sql_sub_fields );
	dbDelta( $sql_sub_memos );
	dbDelta( $sql_mail_logs );
	dbDelta( $sql_sub_files );
}

// マイグレーション処理
function shedform_run_migrations( string $from ): void {
	// 1.16.0: Turnstile のエラーの既定の文を変えた（転送して出すため、「再読み込みして」では、同じ文がまた出る）。初めの文のままのフォームだけ書き換える。
	if ( version_compare( $from, '1.16.0', '<' ) && '0' !== $from ) {
		global $wpdb;
		$wpdb->update( // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching
			$wpdb->prefix . 'shedform_form_settings',
			array( 'setting_value' => __( 'セキュリティの確認ができませんでした。お手数ですが、もう一度「確認」ボタンを押してください。', 'shed-form' ) ),
			array( 'setting_key' => 'error_turnstile', 'setting_value' => SHEDFORM_TURNSTILE_ERROR_OLD )
		);
	}

	// 1.14.0: メール履歴に、差出人（from_header）と返信先（reply_to）の列を足す（再送で、元の差出人・返信先を復元するため）。dbDelta が列を追加する。
	if ( version_compare( $from, '1.14.0', '<' ) ) {
		shedform_create_tables();
	}

	if ( version_compare( $from, '0.2.0', '<' ) ) {
		global $wpdb;

		// テーブル作成（shedform_form_rows 含む）
		shedform_create_tables();

		// 既存テーブルに row_id / col_index を追加（ALTER TABLE）
		$table_fields = $wpdb->prefix . 'shedform_form_fields';
		$col_exists   = $wpdb->get_var( // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching,PluginCheck.Security.DirectDB.UnescapedDBParameter -- migration probe; INFORMATION_SCHEMA query, no user input
			$wpdb->prepare(
				"SELECT COLUMN_NAME FROM INFORMATION_SCHEMA.COLUMNS WHERE TABLE_SCHEMA = %s AND TABLE_NAME = %s AND COLUMN_NAME = 'row_id'",
				DB_NAME,
				$table_fields
			)
		);
		if ( ! $col_exists ) {
			$wpdb->query( "ALTER TABLE {$table_fields} ADD COLUMN row_id bigint(20) unsigned DEFAULT NULL AFTER form_id" ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared,WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching,WordPress.DB.DirectDatabaseQuery.SchemaChange,PluginCheck.Security.DirectDB.UnescapedDBParameter -- migration DDL, no user input
			$wpdb->query( "ALTER TABLE {$table_fields} ADD COLUMN col_index tinyint(1) NOT NULL DEFAULT 0 AFTER row_id" ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared,WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching,WordPress.DB.DirectDatabaseQuery.SchemaChange,PluginCheck.Security.DirectDB.UnescapedDBParameter -- migration DDL, no user input
		}
	}

	if ( version_compare( $from, '0.3.0', '<' ) ) {
		global $wpdb;

		// dbDelta でテーブル定義を最新に更新
		shedform_create_tables();

		// shedform_form_rows に row_label カラムを追加
		$table_rows   = $wpdb->prefix . 'shedform_form_rows';
		$label_exists = $wpdb->get_var( // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching,PluginCheck.Security.DirectDB.UnescapedDBParameter -- migration probe; INFORMATION_SCHEMA query, no user input
			$wpdb->prepare(
				"SELECT COLUMN_NAME FROM INFORMATION_SCHEMA.COLUMNS WHERE TABLE_SCHEMA = %s AND TABLE_NAME = %s AND COLUMN_NAME = 'row_label'",
				DB_NAME,
				$table_rows
			)
		);
		if ( ! $label_exists ) {
			$wpdb->query( "ALTER TABLE {$table_rows} ADD COLUMN row_label varchar(200) DEFAULT NULL AFTER form_id" ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared,WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching,WordPress.DB.DirectDatabaseQuery.SchemaChange,PluginCheck.Security.DirectDB.UnescapedDBParameter -- migration DDL, no user input
		}
	}

	if ( version_compare( $from, '0.5.0', '<' ) ) {
		// 送信履歴テーブル作成
		shedform_create_tables();
	}

	if ( version_compare( $from, '0.7.0', '<' ) ) {
		// メール送信履歴テーブル作成
		shedform_create_tables();
	}

	if ( version_compare( $from, '0.8.0', '<' ) ) {
		// セキュリティ設定のデフォルト値はフォーム作成時に設定されるため、
		// 既存フォームには影響なし（未設定の場合はコード側でデフォルト値を使用）
		shedform_create_tables();
	}

	if ( version_compare( $from, '1.3.6', '<' ) ) {
		// shedform_submission_files テーブル作成 + shedform-uploads フォルダ作成
		shedform_create_tables();
		shedform_create_upload_dir();
	}

	if ( version_compare( $from, '1.4.8', '<' ) ) {
		// shedform_submission_files テーブルが未作成の場合に備えて再実行
		shedform_create_tables();
		shedform_create_upload_dir();
	}

	if ( version_compare( $from, '1.6.14', '<' ) ) {
		// アップロードディレクトリを wp-content/shedform-uploads から wp-content/uploads/shed-form に移行
		shedform_migrate_upload_dir();
		shedform_create_upload_dir();
	}

	if ( version_compare( $from, '1.6.15', '<' ) ) {
		shedform_migrate_v2_prefix();
		shedform_create_tables();
	}

	if ( version_compare( $from, '1.12.5', '<' ) ) {
		// 既存アップロードディレクトリの .htaccess を Apache 2.2/2.4 両対応の内容へ更新
		shedform_refresh_htaccess_protection();
	}

	if ( version_compare( $from, '1.13.1', '<' ) ) {
		// 既存アップロードディレクトリの .htaccess を、php_flag を mod_php のときだけ有効にする内容へ更新
		shedform_refresh_htaccess_protection();
	}

	if ( version_compare( $from, '1.6.21', '<' ) ) {
		// wpshed_ プレフィックスのフレーズキャッシュオプションを shedform_ に移行
		$cache = get_option( 'wpshed_default_phrases_cache', false );
		if ( false !== $cache ) {
			update_option( 'shedform_default_phrases_cache', $cache );
			delete_option( 'wpshed_default_phrases_cache' );
		}
		$ver = get_option( 'wpshed_phrases_cache_version', false );
		if ( false !== $ver ) {
			update_option( 'shedform_phrases_cache_version', $ver );
			delete_option( 'wpshed_phrases_cache_version' );
		}
		$upd = get_option( 'wpshed_phrases_cache_updated', false );
		if ( false !== $upd ) {
			update_option( 'shedform_phrases_cache_updated', $upd );
			delete_option( 'wpshed_phrases_cache_updated' );
		}
	}

	// 1.13.2: Turnstile を有効にしているフォームの、キー未設定のときの扱い（turnstile_require_keys）。
	// 更新の前から動いているフォームは、これまでの動き（送信を受け付ける）を保ち、管理画面の警告で知らせる。新しいフォームは、既定（止める）。
	if ( version_compare( $from, '1.13.2', '<' ) && '0' !== $from ) {
		shedform_migrate_turnstile_require_keys();
	}
}

/**
 * 更新の前から Turnstile を有効にしていたフォームに、turnstile_require_keys = 0（これまでの動き）を、明示して保存する。
 */
function shedform_migrate_turnstile_require_keys(): void {
	// この移行は、プラグインの読み込みの直後（plugins_loaded）に動く。クラスは、init で読み込まれるので、この時点では、まだ無い。
	require_once SHEDFORM_DIR . 'includes/class-shedform-settings.php';
	require_once SHEDFORM_DIR . 'includes/class-shedform-form-manager.php';
	foreach ( Shedform_Form_Manager::get_all() as $form ) {
		$form_id = (int) $form['id'];
		if ( '1' === Shedform_Settings::get( $form_id, 'turnstile_enabled', '0' )
			&& '__unset__' === Shedform_Settings::get( $form_id, 'turnstile_require_keys', '__unset__' ) ) {
			Shedform_Settings::set( $form_id, 'turnstile_require_keys', '0' );
		}
	}
}

/**
 * v1.x → v2.0.0: wsf_* テーブル・オプションを shedform_* に改名する
 */
function shedform_migrate_v2_prefix(): void {
	global $wpdb;

	$tables = array(
		'wsf_forms'             => 'shedform_forms',
		'wsf_form_rows'         => 'shedform_form_rows',
		'wsf_form_fields'       => 'shedform_form_fields',
		'wsf_form_settings'     => 'shedform_form_settings',
		'wsf_submissions'       => 'shedform_submissions',
		'wsf_submission_fields' => 'shedform_submission_fields',
		'wsf_submission_memos'  => 'shedform_submission_memos',
		'wsf_submission_files'  => 'shedform_submission_files',
		'wsf_mail_logs'         => 'shedform_mail_logs',
	);

	foreach ( $tables as $old => $new ) {
		$old_table = $wpdb->prefix . $old;
		$new_table = $wpdb->prefix . $new;
		if ( $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', $old_table ) ) ) { // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- migration one-time check
			$wpdb->query( "RENAME TABLE `{$old_table}` TO `{$new_table}`" ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared,WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching,WordPress.DB.DirectDatabaseQuery.SchemaChange,PluginCheck.Security.DirectDB.UnescapedDBParameter -- migration DDL; $old_table/$new_table built from $wpdb->prefix + hardcoded string map, no user input
		}
	}

	$options = array(
		'wsf_settings'        => 'shedform_settings',
		'wsf_admin_email'     => 'shedform_admin_email',
		'wsf_show_credit'     => 'shedform_show_credit',
	);

	foreach ( $options as $old_key => $new_key ) {
		$val = get_option( $old_key );
		if ( false !== $val ) {
			update_option( $new_key, $val );
			delete_option( $old_key );
		}
	}

	delete_option( 'wsf_version' );
}

// クラスロード・ショートコード登録
add_action( 'init', 'shedform_init' );
function shedform_init(): void {
	require_once SHEDFORM_DIR . 'includes/class-shedform-session.php';
	require_once SHEDFORM_DIR . 'includes/class-shedform-settings.php';
	require_once SHEDFORM_DIR . 'includes/class-shedform-row-manager.php';
	require_once SHEDFORM_DIR . 'includes/class-shedform-field-manager.php';
	require_once SHEDFORM_DIR . 'includes/class-shedform-form-manager.php';
	require_once SHEDFORM_DIR . 'includes/shedform-hooks.php';
	require_once SHEDFORM_DIR . 'includes/shedform-request.php';
	require_once SHEDFORM_DIR . 'includes/shedform-input-limit.php';
	require_once SHEDFORM_DIR . 'includes/shedform-retention.php';
	// 保持期間の定期処理（更新で入った版でも、登録されるようにする）
	shedform_retention_schedule();
	require_once SHEDFORM_DIR . 'includes/shedform-upload-guard.php';
	// フォームを削除したときは、入力数の上限に達した記録も消す
	add_action( 'shedform_form_deleted', 'shedform_forget_input_limit_hits' );
	// 入力欄の名前が、WordPress の公開クエリ変数（name・s など）と同じでも、送信が 404 にならないようにする
	add_filter( 'query_vars', 'shedform_hide_post_query_vars', 99 );
	add_filter( 'request', 'shedform_restore_post_query_vars', 1 );
	// 保険: 何らかの理由で request フィルターが呼ばれなくても、後続のフックで、必ず元に戻す（2 回目以降は何もしない）
	add_action( 'parse_request', 'shedform_restore_post_query_vars', 0 );
	add_action( 'wp', 'shedform_restore_post_query_vars', 0 );
	require_once SHEDFORM_DIR . 'includes/shedform-conditions.php';
	require_once SHEDFORM_DIR . 'includes/class-shedform-validator.php';
	require_once SHEDFORM_DIR . 'includes/class-shedform-mailer.php';
	require_once SHEDFORM_DIR . 'includes/class-shedform-form.php';
	require_once SHEDFORM_DIR . 'includes/shedform-template-helpers.php';
	require_once SHEDFORM_DIR . 'includes/shedform-preview.php';

	add_shortcode( 'shedform_form', [ 'Shedform_Form', 'shortcode' ] );
	// 送信のあと、同じページへ転送して画面を出す（PRG。ブラウザの「戻る」で再送信の確認を出さない）。
	// 会員制・パスワード・ほかのプラグインの転送のあとで動かすため、優先度は 999。
	add_action( 'template_redirect', [ 'Shedform_Form', 'maybe_send_view_headers' ], 999 );
	add_action( 'template_redirect', [ 'Shedform_Form', 'maybe_handle_post' ], 999 );
	// 確認画面などの出力が、WordPress の記号の自動整形（10x20 → 10×20、-- → —、... → … など）で、入力と違う表示にならないようにする。
	add_filter( 'no_texturize_shortcodes', static function ( $shortcodes ) {
		$shortcodes   = is_array( $shortcodes ) ? $shortcodes : array();
		$shortcodes[] = 'shedform_form';
		return $shortcodes;
	} );

	add_shortcode( 'shedform_demo_dl', function(): string {
		shedform_enqueue_assets();
		ob_start();
		require SHEDFORM_DIR . 'templates/demo-dl-form.php';
		return ob_get_clean();
	} );

	// 管理画面クラスのロード
	if ( is_admin() ) {
		require_once SHEDFORM_DIR . 'includes/class-shedform-admin.php';
		Shedform_Admin::init();
	}
}

// フロントエンド CSS/JS登録（読み込みはショートコード実行時）
add_action( 'wp_enqueue_scripts', 'shedform_register_assets' );
function shedform_register_assets(): void {
	if ( is_admin() ) {
		return;
	}

	$css_ver = SHEDFORM_VERSION . '.' . filemtime( SHEDFORM_DIR . 'assets/css/shedform-style.css' );
	$js_ver  = SHEDFORM_VERSION . '.' . filemtime( SHEDFORM_DIR . 'assets/js/shedform-main.js' );

	wp_register_style(
		'shed-form',
		SHEDFORM_URL . 'assets/css/shedform-style.css',
		[],
		$css_ver
	);

	wp_register_script(
		'shed-form',
		SHEDFORM_URL . 'assets/js/shedform-main.js',
		[],
		$js_ver,
		[ 'in_footer' => true ]
	);

	wp_localize_script( 'shed-form', 'shedformData', [
		'ajax_url'          => admin_url( 'admin-ajax.php' ),
		'nonce'             => wp_create_nonce( 'shedform_ajax' ),
		'zipcode_not_found' => esc_html__( '住所が見つかりませんでした。', 'shed-form' ),
		'expiry_message'    => esc_html__( 'このフォームの受付は終了しました。', 'shed-form' ),
		'file_select'       => esc_html__( 'ファイルを選択', 'shed-form' ),
		'file_remove_label' => esc_html__( 'このファイルを削除', 'shed-form' ),
	] );
}

/**
 * ショートコード実行時にCSS/JSを読み込む
 */
function shedform_enqueue_assets(): void {
	wp_enqueue_style( 'shed-form' );
	wp_enqueue_script( 'shed-form' );
}

// 有効化
register_activation_hook( __FILE__, 'shedform_activate' );
function shedform_activate(): void {
	shedform_create_tables();
	shedform_create_upload_dir();
	add_option( 'shedform_version', SHEDFORM_VERSION );
	add_option( 'shedform_admin_email', get_option( 'admin_email' ) );
	shedform_migrate_license_options();

}

/**
 * ダイレクトアクセス拒否用 .htaccess の内容を返す（Apache 2.2/2.4 両対応）
 */
function shedform_deny_all_htaccess_content(): string {
	return "<IfModule mod_authz_core.c>\n"
		. "Require all denied\n"
		. "</IfModule>\n"
		. "<IfModule !mod_authz_core.c>\n"
		. "Order allow,deny\n"
		. "Deny from all\n"
		. "</IfModule>\n"
		. "<FilesMatch \"\\.(php|phtml|phar)$\">\n"
		. "<IfModule mod_authz_core.c>\n"
		. "Require all denied\n"
		. "</IfModule>\n"
		. "<IfModule !mod_authz_core.c>\n"
		. "Order allow,deny\n"
		. "Deny from all\n"
		. "</IfModule>\n"
		. "</FilesMatch>\n"
		. "<IfModule mod_php.c>\nphp_flag engine off\n</IfModule>\n"
		. "<IfModule mod_php5.c>\nphp_flag engine off\n</IfModule>\n"
		. "<IfModule mod_php7.c>\nphp_flag engine off\n</IfModule>\n"
		. "<IfModule mod_php8.c>\nphp_flag engine off\n</IfModule>\n";
}

/**
 * 既存アップロードディレクトリ配下の全 .htaccess を最新の内容で上書きする
 */
function shedform_refresh_htaccess_protection(): void {
	$base = shedform_get_upload_base_dir();
	if ( ! is_dir( $base ) ) {
		return;
	}

	global $wp_filesystem;
	if ( empty( $wp_filesystem ) ) {
		require_once ABSPATH . 'wp-admin/includes/file.php';
		WP_Filesystem();
	}

	$content = shedform_deny_all_htaccess_content();
	$wp_filesystem->put_contents( $base . '/.htaccess', $content, FS_CHMOD_FILE );

	$iterator = new RecursiveIteratorIterator(
		new RecursiveDirectoryIterator( $base, FilesystemIterator::SKIP_DOTS ),
		RecursiveIteratorIterator::SELF_FIRST
	);
	foreach ( $iterator as $item ) {
		if ( $item->isDir() ) {
			$wp_filesystem->put_contents( $item->getPathname() . '/.htaccess', $content, FS_CHMOD_FILE );
		}
	}
}

/**
 * アップロードフォルダを作成する
 */
function shedform_create_upload_dir(): void {
	$base = shedform_get_upload_base_dir();

	if ( ! is_dir( $base ) ) {
		wp_mkdir_p( $base );
	}

	global $wp_filesystem;
	if ( empty( $wp_filesystem ) ) {
		require_once ABSPATH . 'wp-admin/includes/file.php';
		WP_Filesystem();
	}

	$htaccess = $base . '/.htaccess';
	if ( ! file_exists( $htaccess ) ) {
		$wp_filesystem->put_contents( $htaccess, shedform_deny_all_htaccess_content(), FS_CHMOD_FILE );
	}

	$index = $base . '/index.php';
	if ( ! file_exists( $index ) ) {
		$wp_filesystem->put_contents( $index, "<?php // Silence is golden.\n", FS_CHMOD_FILE );
	}
}

/**
 * 旧ライセンスオプション（shedform_license_*）を削除する
 */
function shedform_migrate_license_options(): void {
	delete_option( 'shedform_license_key' );
	delete_option( 'shedform_license_cache' );
	delete_transient( 'shedform_license_status' );
}

/**
 * クレジット表示HTML（オプトイン方式）
 *
 * @return string クレジットHTML
 */
function shedform_render_credit(): string {
	if ( get_option( 'shedform_show_credit', '0' ) !== '1' ) {
		return '';
	}
	return '<p class="shedform-credit"><a href="https://wpshed.jp/" target="_blank" rel="noopener nofollow">'
		. esc_html__( 'Powered by WP Shed', 'shed-form' )
		. '</a></p>';
}

/**
 * アップロードベースディレクトリを返す（wp_upload_dir() ベース）
 */
function shedform_get_upload_base_dir(): string {
	$upload = wp_upload_dir();
	return trailingslashit( $upload['basedir'] ) . 'shed-form';
}

/**
 * JSON 値を再帰的にサニタイズ（配列は再帰、文字列は sanitize_text_field）
 *
 * @param mixed $value
 * @return mixed
 */
function shedform_sanitize_json_value( $value ) {
	if ( is_array( $value ) ) {
		return array_map( 'shedform_sanitize_json_value', $value );
	}
	if ( is_string( $value ) ) {
		return sanitize_text_field( $value );
	}
	if ( is_int( $value ) || is_float( $value ) || is_bool( $value ) ) {
		return $value;
	}
	return '';
}

/**
 * メールを送る。**送信の間だけ**、wp_mail_content_type を text/plain に固定する（優先度 PHP_INT_MAX。送信のあとは外す）。
 *
 * 入力は、そのまま保存し、タグを除かない（1.13.2〜）。他のプラグインが、サイト全体のメールを HTML に変えていても、
 * このプラグインのメール（通知・自動返信・再送・スパム保留の通知）は、HTML として解釈されない（入力されたタグが効かない）。
 *
 * @param string|string[] $to          宛先
 * @param string[]|string $headers     ヘッダー
 * @param string[]        $attachments 添付
 */
function shedform_mail_plain( $to, string $subject, string $body, $headers = array(), array $attachments = array() ): bool {
	$force_plain = static function () {
		return 'text/plain';
	};
	add_filter( 'wp_mail_content_type', $force_plain, PHP_INT_MAX );
	try {
		return (bool) wp_mail( $to, $subject, $body, $headers, $attachments );
	} finally {
		remove_filter( 'wp_mail_content_type', $force_plain, PHP_INT_MAX );
	}
}

/**
 * Google Chat の通知に入れる、入力された値の、記法を無効にする。
 *
 * Google Chat は、`<URL|表示する文字>` を、リンクとして表示する。入力された値に含まれると、通知の中で、偽のリンクになる
 * （見た目だけが、信頼できる文字で、実際は、別のサイトへ）。`<` と `>` を、全角に置き換えて、記法として働かないようにする。
 */
function shedform_escape_chat_text( string $text ): string {
	return str_replace( array( '<', '>' ), array( '＜', '＞' ), $text );
}

/**
 * 送信された文字列の欄（1 行・複数行）の値を整える。**入力は、そのまま保存する**（出力のときに、場面ごとにエスケープする）。
 *
 * sanitize_text_field() は、使わない: 「p<0.05 ... age >= 65」のような通常の文の `<` から `>` までが、タグとして消える・
 * 孤立した `<` が `&lt;` に変わる・`%E9%8D%8B` のようなパーセントエンコード（URL）が消える、ため。
 * 除くのは、不正な UTF-8 と、制御文字だけ。1 行の欄は、連続する空白・改行を 1 つの空白にして、前後の空白を除く。複数行の欄は、改行を残す。
 *
 * 保存した値は、画面・管理画面では esc_html()（等）、CSV では式の無効化、メールは text/plain（送信の間、固定）で、出力する。
 *
 * @param string $value     入力（wp_unslash 済み）
 * @param bool   $multiline 複数行の欄か
 */
function shedform_clean_text( string $value, bool $multiline = false ): string {
	$value = wp_check_invalid_utf8( $value );
	if ( $multiline ) {
		// 制御文字を除く（改行・タブは残す）。改行は LF にそろえる。
		$value = (string) preg_replace( '/[\x00-\x08\x0B\x0C\x0E-\x1F\x7F]/', '', $value );
		return trim( str_replace( array( "\r\n", "\r" ), "\n", $value ) );
	}
	// 1 行: 制御文字・改行・タブを空白にし、連続する空白を 1 つにして、前後の空白を除く。
	$value = (string) preg_replace( '/[\x00-\x1F\x7F]/', ' ', $value );
	return trim( (string) preg_replace( '/ {2,}/', ' ', $value ) );
}

/**
 * フィールドのキーとして使えない名前か（Shed Form 自身が、送信の内部で使う名前）。
 * 同名の欄があると、送信のステップ・フォームの ID・nonce・確認のトークン・ハニーポット・Turnstile の値を上書きして、フォームが壊れる。
 * 一覧は docs/shed-form/shed-form-reserved-names.md の A 群。`shedform_subject` は、メール本文の {subject} 用の機能なので、使える。
 *
 * @param string $key sanitize_key 済みのキー。
 * @return bool
 */
function shedform_is_reserved_field_key( string $key ): bool {
	if ( in_array( $key, array( 'shedform_step', 'shedform_form_id', 'shedform_nonce', 'shedform_token', 'shedform_confirm_name', '_wp_http_referer', 'cf-turnstile-response' ), true ) ) {
		return true;
	}
	return 0 === strpos( $key, '_shedform_' );
}

/**
 * POST の値を、文字列として取り出す（wp_unslash 済み）。配列・オブジェクトなどが送られてきたときは、空文字にする
 * （「キー[]=a」を text 欄に送られても、致命的エラーにしない。値が無いものとして扱い、必須ならエラーにする）。
 *
 * @param string $key POST のキー。
 * @return string
 */
function shedform_posted_string( string $key ): string {
	$value = wp_unslash( $_POST[ $key ] ?? '' ); // phpcs:ignore WordPress.Security.NonceVerification.Missing,WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- nonce verified upstream; the value is returned as a plain string and cleaned by the caller
	return is_string( $value ) ? $value : '';
}

/**
 * 旧 shedform-uploads ディレクトリを新しい uploads/shed-form に移行する
 */
function shedform_migrate_upload_dir(): void {
	$old_dir = WP_CONTENT_DIR . '/shedform-uploads';
	$new_dir = shedform_get_upload_base_dir();
	if ( is_dir( $old_dir ) && ! is_dir( $new_dir ) ) {
		rename( $old_dir, $new_dir ); // phpcs:ignore WordPress.WP.AlternativeFunctions.rename_rename -- no WP API for directory rename
	}
}

/**
 * 指定フォームで Turnstile が有効かどうか
 *
 * @param int $form_id フォームID
 * @return bool
 */
function shedform_turnstile_enabled( int $form_id ): bool {
	if ( ! function_exists( 'shedturn_is_configured' ) || ! shedturn_is_configured() ) {
		return false;
	}
	return '1' === Shedform_Settings::get( $form_id, 'turnstile_enabled', '0' );
}

/**
 * Turnstile を ON にしているのに、実際には保護されていない理由を返す
 *
 * @param string $setting     フォームの turnstile_enabled の値
 * @param bool   $plugin_on   Shed Turnstile が有効か
 * @param bool   $configured  キーが両方設定されているか
 * @return string ''（問題なし／ON にしていない）|'plugin_missing'|'not_configured'
 */
function shedform_turnstile_gap( string $setting, bool $plugin_on, bool $configured ): string {
	if ( '1' !== $setting ) {
		return '';
	}
	if ( ! $plugin_on ) {
		return 'plugin_missing';
	}
	return $configured ? '' : 'not_configured';
}

/**
 * 指定フォームで Turnstile が ON なのに保護されていないとき、管理画面の警告を出す
 */
function shedform_render_turnstile_gap_notice( int $form_id ): void {
	$gap = shedform_turnstile_gap(
		(string) Shedform_Settings::get( $form_id, 'turnstile_enabled', '0' ),
		function_exists( 'shedturn_is_configured' ),
		function_exists( 'shedturn_is_configured' ) && shedturn_is_configured()
	);
	if ( '' === $gap ) {
		return;
	}
	$message = 'plugin_missing' === $gap
		? __( 'このフォームは Turnstile を有効にしていますが、「Shed Turnstile」プラグインが有効化されていないため、Turnstile による保護は動いていません。', 'shed-form' )
		: __( 'このフォームは Turnstile を有効にしていますが、Site Key / Secret Key が設定されていないため、Turnstile による保護は動いていません。', 'shed-form' );
	echo '<div class="notice notice-error inline"><p>' . esc_html( $message );
	if ( 'not_configured' === $gap ) {
		echo ' <a href="' . esc_url( admin_url( 'options-general.php?page=shedturn-settings' ) ) . '">' . esc_html__( 'Shed Turnstile 設定', 'shed-form' ) . '</a>';
	}
	echo '</p></div>';
}

/**
 * Turnstile を有効にしているのに、キーが未設定（または Shed Turnstile が無効）で、検証できないとき、送信を止めるか（1.13.2〜）。
 *
 * 「Turnstile を有効にする」は、「必ず検証する」という意味。キーが無いときに、黙って検証をやめない（防御のないまま公開されない）。
 * フォームごとの設定 turnstile_require_keys（既定 '1' = 止める）。更新の前から Turnstile を有効にしていたフォームは、更新のときに '0'
 * （これまでの動き）にして、管理画面の警告で知らせる（突然、送信できなくなる事故を避けるため）。
 *
 * @param int $form_id フォームID
 */
function shedform_turnstile_blocks_submission( int $form_id ): bool {
	if ( '1' !== Shedform_Settings::get( $form_id, 'turnstile_enabled', '0' ) ) {
		return false;
	}
	if ( function_exists( 'shedturn_is_configured' ) && shedturn_is_configured() ) {
		return false;
	}
	return '1' === Shedform_Settings::get( $form_id, 'turnstile_require_keys', '1' );
}

/**
 * Turnstile が ON なのに、動いていないフォームの一覧（フォームID => 'blocking'|'open'）。
 * blocking: 送信を止めている。open: 検証なしで、送信を受け付けている（防御がない）。
 *
 * @return array<int,array{title:string,state:string}>
 */
function shedform_turnstile_gap_forms(): array {
	$plugin_ok = function_exists( 'shedturn_is_configured' ) && shedturn_is_configured();
	if ( $plugin_ok ) {
		return array();
	}
	$out = array();
	foreach ( Shedform_Form_Manager::get_all() as $form ) {
		$form_id = (int) $form['id'];
		if ( '1' !== Shedform_Settings::get( $form_id, 'turnstile_enabled', '0' ) ) {
			continue;
		}
		$out[ $form_id ] = array(
			'title' => (string) $form['title'],
			'state' => shedform_turnstile_blocks_submission( $form_id ) ? 'blocking' : 'open',
		);
	}
	return $out;
}

/**
 * 管理画面の、常時の警告: Turnstile が ON なのに、キー未設定で、動いていないフォーム（1.13.2〜）。
 */
function shedform_turnstile_gap_admin_notice(): void {
	if ( ! current_user_can( 'manage_options' ) ) {
		return;
	}
	$gaps = shedform_turnstile_gap_forms();
	if ( ! $gaps ) {
		return;
	}
	echo '<div class="notice notice-error"><p><strong>' . esc_html__( 'Shed Form: Turnstile が動いていません。', 'shed-form' ) . '</strong> '
		. esc_html__( 'Turnstile を有効にしているフォームがありますが、Shed Turnstile の Site Key / Secret Key が未設定（または、プラグインが無効）です。', 'shed-form' ) . ' ';
	echo '<a href="' . esc_url( admin_url( 'options-general.php?page=shedturn-settings' ) ) . '">' . esc_html__( 'Shed Turnstile 設定', 'shed-form' ) . '</a></p><ul style="margin:0 0 .5em 1.5em;list-style:disc">';
	foreach ( $gaps as $form_id => $g ) {
		$label = 'blocking' === $g['state']
			? __( '送信を止めています', 'shed-form' )
			: __( '検証なしで送信を受け付けています（防御がありません）', 'shed-form' );
		echo '<li><a href="' . esc_url( admin_url( 'admin.php?page=shedform-forms&action=edit&form_id=' . $form_id ) ) . '">' . esc_html( $g['title'] ) . '</a> — ' . esc_html( $label ) . '</li>';
	}
	echo '</ul></div>';
}
add_action( 'admin_notices', 'shedform_turnstile_gap_admin_notice' );

/**
 * Turnstile トークンをサーバー側で検証する
 *
 * @param string $token Turnstileレスポンストークン
 * @param string $ip    クライアントIP
 * @return bool
 */
function shedform_verify_turnstile( string $token, string $ip ): bool {
	if ( ! function_exists( 'shedturn_verify_token' ) ) {
		return true;
	}
	return shedturn_verify_token( $token, $ip );
}

/**
 * IP がプライベート/予約アドレスかどうかを判定する
 *
 * @param string $ip 判定対象の IP。
 * @return bool
 */
function shedform_is_private_ip( string $ip ): bool {
	if ( ! filter_var( $ip, FILTER_VALIDATE_IP ) ) {
		return false;
	}

	return ! filter_var( $ip, FILTER_VALIDATE_IP, FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE );
}

/**
 * "client, proxy1, proxy2" 形式のヘッダー値から最右の IP を取り出す
 *
 * 左端はクライアントが偽装可能なため使用しない。右端は信頼済みプロキシが
 * 付加した値になる。CF-Connecting-IP 等の単一値ヘッダーも正しく取得できる。
 *
 * @param string $header_value ヘッダー値。
 * @return string 検証済みの IP。取り出せない場合は空文字。
 */
function shedform_rightmost_ip( string $header_value ): string {
	$parts = array_map( 'trim', explode( ',', $header_value ) );
	$ip    = (string) end( $parts );

	return filter_var( $ip, FILTER_VALIDATE_IP ) ? $ip : '';
}

/**
 * クライアントIPを取得する
 *
 * X-Forwarded-For はクライアントが自由に送信できるため、プロキシ配下であることを
 * 確認できない限り信頼しない。次の順で解決する。
 *
 * 1. 信頼済みプロキシヘッダー定数が定義されていれば、そのヘッダーの最右を採用
 *    例: define( 'SHEDFORM_TRUSTED_PROXY_HEADER', 'HTTP_CF_CONNECTING_IP' ); // Cloudflare
 *        define( 'SHEDFORM_TRUSTED_PROXY_HEADER', 'HTTP_X_FORWARDED_FOR' ); // 一般的なリバースプロキシ
 * 2. REMOTE_ADDR がプライベート/予約アドレス（= ローカルリバースプロキシ配下）の
 *    場合のみ X-Forwarded-For の最右を採用
 * 3. それ以外は REMOTE_ADDR
 *
 * shed-turnstile が有効な場合は同一ロジックの shedturn_get_client_ip() に委譲する。
 *
 * @return string 検証済みの IP。取得できない場合は空文字。
 */
function shedform_get_client_ip(): string {
	if ( function_exists( 'shedturn_get_client_ip' ) ) {
		return shedturn_get_client_ip();
	}

	$remote = isset( $_SERVER['REMOTE_ADDR'] )
		? sanitize_text_field( wp_unslash( $_SERVER['REMOTE_ADDR'] ) )
		: '';

	// 1. 明示的なオプトイン
	foreach ( array( 'SHEDFORM_TRUSTED_PROXY_HEADER', 'SHEDTURN_TRUSTED_PROXY_HEADER' ) as $shedform_const ) {
		if ( ! defined( $shedform_const ) ) {
			continue;
		}
		$shedform_header = (string) constant( $shedform_const );
		if ( '' === $shedform_header || empty( $_SERVER[ $shedform_header ] ) ) {
			continue;
		}
		$ip = shedform_rightmost_ip( sanitize_text_field( wp_unslash( $_SERVER[ $shedform_header ] ) ) );
		if ( '' !== $ip ) {
			return $ip;
		}
	}

	// 2. ローカルリバースプロキシ配下とみなせる場合のみ X-Forwarded-For を採用
	if ( ! empty( $_SERVER['HTTP_X_FORWARDED_FOR'] ) && shedform_is_private_ip( $remote ) ) {
		$ip = shedform_rightmost_ip( sanitize_text_field( wp_unslash( $_SERVER['HTTP_X_FORWARDED_FOR'] ) ) );
		if ( '' !== $ip ) {
			return $ip;
		}
	}

	// 3. 直接接続。X-Forwarded-For は攻撃者由来の可能性があるため無視する
	return filter_var( $remote, FILTER_VALIDATE_IP ) ? $remote : '';
}

/**
 * 送信データをDBに保存する
 *
 * @param int    $form_id フォームID
 * @param array  $fields  フィールド定義配列
 * @param array  $values  field_key => 値
 * @param string $serial  シリアル番号
 * @return int 挿入された submission_id（失敗時は 0）
 */
function shedform_save_submission( int $form_id, array $fields, array $values, string $serial = '' ): int {
	global $wpdb;

	$table_submissions = $wpdb->prefix . 'shedform_submissions';
	$table_sub_fields  = $wpdb->prefix . 'shedform_submission_fields';

	$user_agent_raw = isset( $_SERVER['HTTP_USER_AGENT'] )
		? sanitize_text_field( wp_unslash( $_SERVER['HTTP_USER_AGENT'] ) )
		: '';
	// 500文字以内に切り詰め
	$user_agent = mb_substr( $user_agent_raw, 0, 500 );

	$result = $wpdb->insert( // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery
		$table_submissions,
		array(
			'form_id'       => $form_id,
			'serial_number' => $serial !== '' ? $serial : null,
			'status'        => 0,
			'ip_address'    => shedform_get_client_ip(),
			'user_agent'    => $user_agent,
			'spam_score'    => 0,
			'spam_reasons'  => null,
			'created_at'    => current_time( 'mysql' ),
		),
		array( '%d', '%s', '%d', '%s', '%s', '%d', '%s', '%s' )
	);

	if ( false === $result ) {
		return 0;
	}

	$submission_id = (int) $wpdb->insert_id;

	$hidden_keys = shedform_evaluate_hidden_field_keys( $fields, $values );

	// 各フィールドの値を保存
	foreach ( $fields as $field ) {
		$key   = $field['field_key'] ?? '';
		$type  = $field['field_type'] ?? 'text';
		$label = $field['label'] ?? $key;

		if ( '' === $key ) {
			continue;
		}

		// 値を持たない種類（拡張が追加した表示専用の種類）は保存しない
		if ( shedform_is_display_only_field( $field ) ) {
			continue;
		}

		// 条件分岐で非表示になったフィールドは保存しない
		if ( in_array( $key, $hidden_keys, true ) ) {
			continue;
		}

		$value = $values[ $key ] ?? '';

		// select / radio / checkbox はラベルに変換して保存
		$display = Shedform_Form::get_display_value( $field, $value );

		/**
		 * 項目の値を、データベースに保存する直前に、差し替える（暗号化などの拡張用）。
		 * 読み出すときは、フィルター shedform_read_field_value で、元に戻す。
		 *
		 * @param string $display       保存する文字列（選択肢はラベルに変換済み）
		 * @param array  $field         項目の定義（DB行）
		 * @param int    $form_id       フォームID
		 * @param int    $submission_id 送信履歴ID
		 */
		$stored = apply_filters( 'shedform_store_field_value', $display, $field, $form_id, $submission_id );
		if ( ! is_string( $stored ) ) {
			$stored = (string) $display; // 文字列以外が返ったときは、差し替えない
		}

		$wpdb->insert( // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery
			$table_sub_fields,
			array(
				'submission_id' => $submission_id,
				'field_key'     => $key,
				'field_label'   => $label,
				'field_value'   => $stored,
				'field_type'    => $type,
			),
			array( '%d', '%s', '%s', '%s', '%s' )
		);
	}

	/**
	 * 送信内容を保存した直後に呼ばれる。
	 *
	 * @param int   $submission_id 送信履歴ID
	 * @param int   $form_id       フォームID
	 * @param array $values        送信値
	 */
	do_action( 'shedform_submission_saved', $submission_id, $form_id, $values );

	return $submission_id;
}

/**
 * メールヘッダーから指定名のヘッダー値を抽出する
 *
 * @param array  $headers ヘッダー配列
 * @param string $name    ヘッダー名（Cc, Bcc等）
 * @return array
 */
function shedform_extract_header( array $headers, string $name ): array {
	$values = array();
	foreach ( $headers as $h ) {
		if ( stripos( $h, $name . ':' ) === 0 ) {
			$values[] = trim( substr( $h, strlen( $name ) + 1 ) );
		}
	}
	return $values;
}

/**
 * メール送信ログをDBに記録する
 *
 * @param array $args ログデータ
 * @return int|false 挿入されたログID、失敗時はfalse
 */
/**
 * 送信履歴の項目の行（DB行）の値に、読み出し用のフィルターをかける（復号などの拡張用）。
 * 送信内容を読む場所（詳細画面・CSV・再処理）は、すべて、この関数を通る。
 *
 * @param array[] $rows          submission_fields の行
 * @param int     $submission_id 送信履歴ID（複数の送信の行が混ざるときは 0）
 * @return array[]
 */
function shedform_prepare_field_rows( array $rows, int $submission_id = 0 ): array {
	foreach ( $rows as $i => $row ) {
		if ( ! is_array( $row ) || ! array_key_exists( 'field_value', $row ) ) {
			continue;
		}
		$sid = $submission_id > 0 ? $submission_id : (int) ( $row['submission_id'] ?? 0 );
		/**
		 * 保存された項目の値を、読み出すときに、差し替える（復号など）。
		 *
		 * @param string|null $value         保存されている値
		 * @param array       $row           項目の行（field_key・field_type・field_label ほか）
		 * @param int         $submission_id 送信履歴ID
		 */
		$value = apply_filters( 'shedform_read_field_value', $row['field_value'], $row, $sid );
		$rows[ $i ]['field_value'] = is_string( $value ) || null === $value ? $value : $row['field_value'];
	}
	return $rows;
}

/**
 * 送信履歴の項目の行を取得する（読み出し用のフィルター済み）。
 *
 * @return array[]
 */
function shedform_get_submission_field_rows( int $submission_id ): array {
	global $wpdb;
	$rows = $wpdb->get_results( // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching
		$wpdb->prepare(
			"SELECT * FROM {$wpdb->prefix}shedform_submission_fields WHERE submission_id = %d ORDER BY id ASC", // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- table name is $wpdb->prefix plus a fixed name
			$submission_id
		),
		ARRAY_A
	);
	return shedform_prepare_field_rows( (array) $rows, $submission_id );
}

/**
 * 送信履歴のキーワード検索の条件を、拡張が差し替えられるようにする（暗号化した項目の検索用）。
 *
 * @param array  $cond    array( 'sql' => 条件の SQL（プレースホルダ付き）, 'params' => 値の配列 )
 * @param string $keyword 検索語
 * @param string $context 'list'（一覧）または 'csv'（CSV 出力）
 * @return array 同じ形（不正な戻り値は、元の条件を使う）
 */
function shedform_filter_keyword_condition( array $cond, string $keyword, string $context ): array {
	$new = apply_filters( 'shedform_keyword_condition', $cond, $keyword, $context );
	if ( is_array( $new ) && isset( $new['sql'], $new['params'] ) && is_string( $new['sql'] ) && is_array( $new['params'] ) && substr_count( $new['sql'], '%s' ) + substr_count( $new['sql'], '%d' ) === count( $new['params'] ) ) {
		return $new;
	}
	return $cond;
}

function shedform_log_mail( array $args ) {
	global $wpdb;

	/**
	 * メール送信履歴に記録する内容を、記録の直前に、差し替える（暗号化・伏せ字用）。false を返すと、記録しない。
	 *
	 * @param array $args 記録する内容（form_id・submission_id・mail_type・to_email・subject・body ほか）
	 */
	$filtered = apply_filters( 'shedform_mail_log_args', $args );
	if ( false === $filtered ) {
		return false;
	}
	if ( is_array( $filtered ) ) {
		$args = $filtered;
	}

	// フォームの設定「メール送信履歴に保存する」が OFF のときは、記録しない（個人情報を残さない）。form_id が渡されたときだけ判定する。
	if ( ! empty( $args['form_id'] ) && '0' === (string) Shedform_Settings::get( (int) $args['form_id'], 'save_mail_log', '1' ) ) {
		return false;
	}

	$table = $wpdb->prefix . 'shedform_mail_logs';

	$result = $wpdb->insert( // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery
		$table,
		array(
			'submission_id' => $args['submission_id'] ?? null,
			'mail_type'     => $args['mail_type'] ?? '',
			'to_email'      => $args['to_email'] ?? '',
			'cc_email'      => ! empty( $args['cc_email'] ) ? wp_json_encode( $args['cc_email'] ) : null,
			'bcc_email'     => ! empty( $args['bcc_email'] ) ? wp_json_encode( $args['bcc_email'] ) : null,
			'from_header'   => isset( $args['from_header'] ) && '' !== $args['from_header'] ? substr( (string) $args['from_header'], 0, 500 ) : null,
			'reply_to'      => isset( $args['reply_to'] ) && '' !== $args['reply_to'] ? substr( (string) $args['reply_to'], 0, 320 ) : null,
			'subject'       => $args['subject'] ?? '',
			'body'          => $args['body'] ?? '',
			'status'        => $args['status'] ?? 'sent',
			'error_message' => $args['error_message'] ?? null,
			'sent_at'       => wp_date( 'Y-m-d H:i:s' ),
		),
		array( '%d', '%s', '%s', '%s', '%s', '%s', '%s', '%s', '%s', '%s', '%s', '%s' )
	);

	return $result ? $wpdb->insert_id : false;
}

/**
 * レート制限チェック
 *
 * @param int $form_id フォームID
 * @return bool true=制限超過（ブロック）
 */
function shedform_check_rate_limit( int $form_id ): bool {
	return shedform_is_rate_limited( $form_id );
}

/**
 * レート制限に達しているか判定（カウント増加なし）
 */
function shedform_is_rate_limited( int $form_id ): bool {
	$enabled = Shedform_Settings::get( $form_id, 'rate_limit_enabled', '0' );
	if ( '1' !== $enabled ) {
		return false;
	}

	$max_count = (int) Shedform_Settings::get( $form_id, 'rate_limit_count', '5' );
	$ip        = shedform_get_client_ip();

	if ( empty( $ip ) ) {
		return false;
	}

	$transient_key = 'shedform_rate_' . $form_id . '_' . md5( $ip );
	$count         = (int) get_transient( $transient_key );

	return $count >= $max_count;
}

/**
 * レート制限カウントを1増加（送信完了時に呼ぶ）
 */
function shedform_increment_rate_count( int $form_id ): void {
	$enabled = Shedform_Settings::get( $form_id, 'rate_limit_enabled', '0' );
	if ( '1' !== $enabled ) {
		return;
	}

	$window = (int) Shedform_Settings::get( $form_id, 'rate_limit_window', '3600' );
	$ip     = shedform_get_client_ip();

	if ( empty( $ip ) ) {
		return;
	}

	$transient_key = 'shedform_rate_' . $form_id . '_' . md5( $ip );
	$count         = (int) get_transient( $transient_key );

	set_transient( $transient_key, $count + 1, $window );
}

/**
 * IPブロックリストチェック
 *
 * @param int $form_id フォームID
 * @return bool true=ブロック対象
 */
function shedform_is_blocked_ip( int $form_id ): bool {
	$blocked_ips = Shedform_Settings::get( $form_id, 'blocked_ips', '' );
	if ( empty( $blocked_ips ) ) {
		return false;
	}

	$ip = shedform_get_client_ip();
	if ( empty( $ip ) ) {
		return false;
	}

	$list = array_map( 'trim', explode( ',', $blocked_ips ) );
	$list = array_filter( $list );

	return in_array( $ip, $list, true );
}

/**
 * 日本語を含まないかチェック
 *
 * @param string $text テキスト
 * @return bool true=日本語なし
 */
function shedform_has_no_japanese( string $text ): bool {
	if ( empty( $text ) ) {
		return false;
	}
	return ! preg_match( '/[\x{3040}-\x{309F}\x{30A0}-\x{30FF}\x{4E00}-\x{9FFF}]/u', $text );
}

/**
 * ブロックフレーズチェック
 *
 * @param int    $form_id フォームID
 * @param string $text    テキスト
 * @return array マッチしたフレーズの配列
 */
function shedform_check_blocked_phrases( int $form_id, string $text ): array {
	// 極端に長いテキストによるスパムスコアリング DoS を防止
	if ( mb_strlen( $text ) > 20000 ) {
		$text = mb_substr( $text, 0, 20000 );
	}

	$phrases_json = Shedform_Settings::get( $form_id, 'blocked_phrases', '' );
	if ( empty( $phrases_json ) ) {
		return array();
	}

	$phrases = json_decode( $phrases_json, true );
	if ( ! is_array( $phrases ) ) {
		return array();
	}

	// 旧形式マイグレーション（type/section 未設定を補完）
	$phrases = shedform_migrate_blocked_phrases( $phrases );

	$hits     = array();
	$sections = array();

	foreach ( $phrases as $item ) {
		if ( ! is_array( $item ) || empty( $item['phrase'] ) ) {
			continue;
		}
		if ( empty( $item['enabled'] ) ) {
			continue;
		}

		$type    = $item['type']    ?? 'exact';
		$phrase  = $item['phrase'];
		$score   = (int) ( $item['score'] ?? 60 );
		$section = $item['section'] ?? 'any';
		$matched = false;

		if ( 'regex' === $type ) {
			// 正規表現マッチ（バックトラック・再帰制限で ReDoS を抑止）
			$prev_bt   = ini_get( 'pcre.backtrack_limit' );
			$prev_rec  = ini_get( 'pcre.recursion_limit' );
			ini_set( 'pcre.backtrack_limit', 5000 ); // phpcs:ignore WordPress.PHP.IniSet.Risky,Squiz.PHP.DiscouragedFunctions.Discouraged -- temporarily reduced for ReDoS protection, restored in finally block
			ini_set( 'pcre.recursion_limit', 500 );  // phpcs:ignore WordPress.PHP.IniSet.Risky,Squiz.PHP.DiscouragedFunctions.Discouraged -- temporarily reduced for ReDoS protection, restored in finally block
			set_error_handler( static function() {}, E_WARNING ); // phpcs:ignore WordPress.PHP.DevelopmentFunctions -- temporary PCRE warning suppression, restored in finally block
			$result = false;
			try {
				$result = preg_match( '#' . str_replace( '#', '\\#', $phrase ) . '#u', $text );
			} finally {
				restore_error_handler();
				ini_set( 'pcre.backtrack_limit', $prev_bt ); // phpcs:ignore WordPress.PHP.IniSet.Risky,Squiz.PHP.DiscouragedFunctions.Discouraged -- restoring previous value
				ini_set( 'pcre.recursion_limit', $prev_rec ); // phpcs:ignore WordPress.PHP.IniSet.Risky,Squiz.PHP.DiscouragedFunctions.Discouraged -- restoring previous value
			}
			if ( false === $result || PREG_BACKTRACK_LIMIT_ERROR === preg_last_error() ) {
				if ( defined( 'WP_DEBUG' ) && WP_DEBUG ) {
				error_log( '[Shed Form] Skipped regex (invalid or backtrack limit exceeded): ' . $phrase ); // phpcs:ignore WordPress.PHP.DevelopmentFunctions.error_log_error_log
			}
				continue;
			}
			$matched = (bool) $result;
		} else {
			// 文字列一致（全角・半角を統一して比較）
			$normalized_text   = mb_convert_kana( $text,    'as', 'UTF-8' );
			$normalized_phrase = mb_convert_kana( $phrase, 'as', 'UTF-8' );
			$matched = mb_strpos(
				mb_strtolower( $normalized_text, 'UTF-8' ),
				mb_strtolower( $normalized_phrase, 'UTF-8' )
			) !== false;
		}

		if ( $matched ) {
			$hits[] = array(
				'phrase'  => $phrase,
				'type'    => $type,
				'score'   => $score,
				'section' => $section,
			);
			$sections[ $section ] = true;
		}
	}

	// セクションボーナス加算
	$section_count = count( array_filter(
		array_keys( $sections ),
		fn( $s ) => in_array( $s, array( 'greeting', 'body', 'closing' ), true )
	) );

	$bonus = match ( $section_count ) {
		3       => 40,
		2       => 20,
		default => 0,
	};

	if ( $bonus > 0 ) {
		$hits[] = array(
			'phrase'  => '複数セクションボーナス',
			'type'    => 'bonus',
			'score'   => $bonus,
			'section' => 'bonus',
		);
	}

	return $hits;
}

/**
 * 旧形式のNGフレーズ設定を新形式に変換する
 */
function shedform_migrate_blocked_phrases( array $phrases ): array {
	return array_map( function ( $item ) {
		if ( is_string( $item ) ) {
			return array(
				'phrase'  => $item,
				'type'    => 'exact',
				'score'   => 60,
				'section' => 'any',
				'enabled' => true,
			);
		}
		if ( is_array( $item ) ) {
			if ( ! isset( $item['type'] ) ) {
				$item['type'] = 'exact';
			}
			if ( ! isset( $item['section'] ) ) {
				$item['section'] = 'any';
			}
		}
		return $item;
	}, $phrases );
}

/**
 * 正規表現パターンが有効か検証する（ReDoS 対策付き）
 */
function shedform_validate_regex_phrase( string $pattern ): bool {
	if ( strlen( $pattern ) > 500 ) {
		return false;
	}
	// PCRE 制御動詞（(*LIMIT_BACKTRACK=N) など）は ini_set 制限を内部から上書きできるため拒否
	if ( preg_match( '/\(\*[A-Z_]+/', $pattern ) ) {
		return false;
	}
	$escaped   = str_replace( '#', '\\#', $pattern );
	$prev_bt   = ini_get( 'pcre.backtrack_limit' );
	$prev_rec  = ini_get( 'pcre.recursion_limit' );
	ini_set( 'pcre.backtrack_limit', 1000 ); // phpcs:ignore WordPress.PHP.IniSet.Risky,Squiz.PHP.DiscouragedFunctions.Discouraged -- temporarily reduced for ReDoS probe, restored in finally block
	ini_set( 'pcre.recursion_limit', 100 );  // phpcs:ignore WordPress.PHP.IniSet.Risky,Squiz.PHP.DiscouragedFunctions.Discouraged -- temporarily reduced for ReDoS probe, restored in finally block
	set_error_handler( static function() {}, E_WARNING ); // phpcs:ignore WordPress.PHP.DevelopmentFunctions -- temporary PCRE warning suppression, restored in finally block
	// 均一文字列・ニアミス文字列・混合文字列の3種で典型的な ReDoS パターンを検出
	$probes = array(
		str_repeat( 'a', 100 ),
		str_repeat( 'a', 50 ) . '!',
		str_repeat( 'aA1', 30 ),
	);
	$safe = true;
	try {
		foreach ( $probes as $test ) {
			$result = preg_match( '#' . $escaped . '#u', $test );
			if ( false === $result || PREG_BACKTRACK_LIMIT_ERROR === preg_last_error() ) {
				$safe = false;
				break;
			}
		}
	} finally {
		restore_error_handler();
		ini_set( 'pcre.backtrack_limit', $prev_bt ); // phpcs:ignore WordPress.PHP.IniSet.Risky,Squiz.PHP.DiscouragedFunctions.Discouraged -- restoring previous value
		ini_set( 'pcre.recursion_limit', $prev_rec ); // phpcs:ignore WordPress.PHP.IniSet.Risky,Squiz.PHP.DiscouragedFunctions.Discouraged -- restoring previous value
	}
	return $safe;
}

/**
 * デフォルトNGフレーズ完全版を返す（約60件）
 */
function shedform_get_default_blocked_phrases(): array {
	$cached = get_option( 'shedform_default_phrases_cache', [] );
	if ( ! empty( $cached ) ) {
		return $cached;
	}
	return shedform_get_builtin_blocked_phrases();
}

function shedform_get_builtin_blocked_phrases(): array {
	return array(
		// ===== ① 挨拶文セクション =====
		array( 'phrase' => '突然のご連絡失礼いたします',         'type' => 'exact', 'score' => 60, 'section' => 'greeting', 'enabled' => true ),
		array( 'phrase' => '突然のご連絡を失礼いたします',        'type' => 'exact', 'score' => 60, 'section' => 'greeting', 'enabled' => true ),
		array( 'phrase' => '突然のメッセージ失礼いたします',       'type' => 'exact', 'score' => 60, 'section' => 'greeting', 'enabled' => true ),
		array( 'phrase' => '突然のご連絡をお許しください',         'type' => 'exact', 'score' => 60, 'section' => 'greeting', 'enabled' => true ),
		array( 'phrase' => '貴社のホームページを拝見し',           'type' => 'exact', 'score' => 40, 'section' => 'greeting', 'enabled' => true ),
		array( 'phrase' => '貴社ホームページを拝見し',             'type' => 'exact', 'score' => 40, 'section' => 'greeting', 'enabled' => true ),
		array( 'phrase' => '貴社の事業内容を拝見し',               'type' => 'exact', 'score' => 40, 'section' => 'greeting', 'enabled' => true ),
		array( 'phrase' => '貴社のサービスを拝見し',               'type' => 'exact', 'score' => 40, 'section' => 'greeting', 'enabled' => true ),
		array( 'phrase' => '貴社に求人を掲載されているのを拝見し', 'type' => 'exact', 'score' => 40, 'section' => 'greeting', 'enabled' => true ),
		array( 'phrase' => '初めてご連絡いたします',               'type' => 'exact', 'score' => 30, 'section' => 'greeting', 'enabled' => true ),
		array( 'phrase' => '弊社サービスのご案内',                 'type' => 'exact', 'score' => 60, 'section' => 'greeting', 'enabled' => true ),
		array( 'phrase' => '弊社は.*でございます',                 'type' => 'regex', 'score' => 20, 'section' => 'greeting', 'enabled' => true ),
		array( 'phrase' => '弊社は.*事業を展開しております',       'type' => 'regex', 'score' => 30, 'section' => 'greeting', 'enabled' => true ),
		// 経営者・担当者への呼びかけ
		array( 'phrase' => '経営者様',                             'type' => 'exact', 'score' => 30, 'section' => 'greeting', 'enabled' => true ),
		array( 'phrase' => 'ご担当者様',                           'type' => 'exact', 'score' => 30, 'section' => 'greeting', 'enabled' => true ),
		array( 'phrase' => '社長様',                               'type' => 'exact', 'score' => 30, 'section' => 'greeting', 'enabled' => true ),
		array( 'phrase' => 'オーナー様',                           'type' => 'exact', 'score' => 30, 'section' => 'greeting', 'enabled' => true ),

		// ===== ② 本文セクション =====
		array( 'phrase' => 'お役に立てるのではないかと思い',       'type' => 'exact', 'score' => 40, 'section' => 'body', 'enabled' => true ),
		array( 'phrase' => '弊社サービスがお役に立てる',           'type' => 'exact', 'score' => 40, 'section' => 'body', 'enabled' => true ),
		array( 'phrase' => '一度ご紹介できればと思い',             'type' => 'exact', 'score' => 40, 'section' => 'body', 'enabled' => true ),
		array( 'phrase' => 'ぜひ一度、弊社',                       'type' => 'exact', 'score' => 40, 'section' => 'body', 'enabled' => true ),
		array( 'phrase' => '直接ご説明させていただきたい',         'type' => 'exact', 'score' => 60, 'section' => 'body', 'enabled' => true ),
		array( 'phrase' => 'ご紹介のお時間をいただけますでしょうか', 'type' => 'exact', 'score' => 60, 'section' => 'body', 'enabled' => true ),
		array( 'phrase' => 'オンラインで.*お時間をいただく',       'type' => 'regex', 'score' => 60, 'section' => 'body', 'enabled' => true ),
		array( 'phrase' => '\\d+分.*お時間をいただ',               'type' => 'regex', 'score' => 60, 'section' => 'body', 'enabled' => true ),
		array( 'phrase' => '\\d+分ほど',                           'type' => 'regex', 'score' => 30, 'section' => 'body', 'enabled' => true ),
		array( 'phrase' => '訪問可能な候補日程',                   'type' => 'exact', 'score' => 60, 'section' => 'body', 'enabled' => true ),
		array( 'phrase' => '下記日程でご都合はいかがでしょうか',   'type' => 'exact', 'score' => 60, 'section' => 'body', 'enabled' => true ),
		array( 'phrase' => '以下日程でいかがでしょうか',           'type' => 'exact', 'score' => 60, 'section' => 'body', 'enabled' => true ),
		array( 'phrase' => '[・•]\\d+月\\d+日',                    'type' => 'regex', 'score' => 40, 'section' => 'body', 'enabled' => true ),
		array( 'phrase' => '\\d+月\\d+日.*\\d+:\\d+',              'type' => 'regex', 'score' => 50, 'section' => 'body', 'enabled' => true ),
		array( 'phrase' => '\\d+社.*導入',                         'type' => 'regex', 'score' => 30, 'section' => 'body', 'enabled' => true ),
		array( 'phrase' => '\\d+社.*実績',                         'type' => 'regex', 'score' => 30, 'section' => 'body', 'enabled' => true ),
		array( 'phrase' => '[0-9,，]+媒体',                        'type' => 'regex', 'score' => 40, 'section' => 'body', 'enabled' => true ),
		array( 'phrase' => '\\d+倍.*増加',                         'type' => 'regex', 'score' => 30, 'section' => 'body', 'enabled' => true ),
		array( 'phrase' => '\\d+件以上',                           'type' => 'regex', 'score' => 20, 'section' => 'body', 'enabled' => true ),
		array( 'phrase' => '\\d+[%％].*削減',                      'type' => 'regex', 'score' => 30, 'section' => 'body', 'enabled' => true ),
		array( 'phrase' => '\\d+[%％].*向上',                      'type' => 'regex', 'score' => 20, 'section' => 'body', 'enabled' => true ),
		array( 'phrase' => '無料.*\\d+日',                         'type' => 'regex', 'score' => 30, 'section' => 'body', 'enabled' => true ),
		array( 'phrase' => '無料トライアル',                       'type' => 'exact', 'score' => 30, 'section' => 'body', 'enabled' => true ),
		array( 'phrase' => '採用コストの削減',                     'type' => 'exact', 'score' => 40, 'section' => 'body', 'enabled' => true ),
		array( 'phrase' => '広報支援',                             'type' => 'exact', 'score' => 60, 'section' => 'body', 'enabled' => true ),
		array( 'phrase' => 'テレビ・新聞・WEB・雑誌',             'type' => 'exact', 'score' => 60, 'section' => 'body', 'enabled' => true ),
		array( 'phrase' => '報道メディアに取り上げられる',         'type' => 'exact', 'score' => 60, 'section' => 'body', 'enabled' => true ),
		array( 'phrase' => '報道関係者',                           'type' => 'exact', 'score' => 40, 'section' => 'body', 'enabled' => true ),
		array( 'phrase' => 'SEO対策のご提案',                     'type' => 'exact', 'score' => 60, 'section' => 'body', 'enabled' => true ),
		array( 'phrase' => '集客のご提案',                         'type' => 'exact', 'score' => 60, 'section' => 'body', 'enabled' => true ),
		array( 'phrase' => 'リスティング広告',                     'type' => 'exact', 'score' => 40, 'section' => 'body', 'enabled' => true ),
		array( 'phrase' => '採用支援サービス',                     'type' => 'exact', 'score' => 40, 'section' => 'body', 'enabled' => true ),
		array( 'phrase' => 'ホームページ制作会社',                 'type' => 'exact', 'score' => 40, 'section' => 'body', 'enabled' => true ),
		array( 'phrase' => 'システム開発会社でございます',         'type' => 'exact', 'score' => 60, 'section' => 'body', 'enabled' => true ),
		array( 'phrase' => '協業',                                 'type' => 'exact', 'score' => 60, 'section' => 'any',  'enabled' => true ),
		array( 'phrase' => '情報交換',                             'type' => 'exact', 'score' => 50, 'section' => 'any',  'enabled' => true ),
		array( 'phrase' => 'マーケティング支援',                   'type' => 'exact', 'score' => 40, 'section' => 'body', 'enabled' => true ),
		array( 'phrase' => 'コスト削減',                           'type' => 'exact', 'score' => 20, 'section' => 'body', 'enabled' => true ),
		array( 'phrase' => '業務効率化',                           'type' => 'exact', 'score' => 20, 'section' => 'body', 'enabled' => true ),
		array( 'phrase' => '初期費用無料',                         'type' => 'exact', 'score' => 40, 'section' => 'body', 'enabled' => true ),
		array( 'phrase' => '無料でご提供',                         'type' => 'exact', 'score' => 40, 'section' => 'body', 'enabled' => true ),
		array( 'phrase' => '添付資料に.*詳細',                     'type' => 'regex', 'score' => 20, 'section' => 'body', 'enabled' => true ),
		array( 'phrase' => 'ぜひご一読くださいますよう',           'type' => 'exact', 'score' => 20, 'section' => 'body', 'enabled' => true ),
		// セミナー・ウェビナー誘導
		array( 'phrase' => '視聴のご予約',                         'type' => 'exact', 'score' => 60, 'section' => 'body', 'enabled' => true ),
		array( 'phrase' => 'ZOOM開催',                             'type' => 'exact', 'score' => 50, 'section' => 'body', 'enabled' => true ),
		array( 'phrase' => 'Zoom開催',                             'type' => 'exact', 'score' => 50, 'section' => 'body', 'enabled' => true ),
		array( 'phrase' => 'オンラインでお伝えします',             'type' => 'exact', 'score' => 40, 'section' => 'body', 'enabled' => true ),
		array( 'phrase' => '費用は不要',                           'type' => 'exact', 'score' => 40, 'section' => 'body', 'enabled' => true ),
		array( 'phrase' => '参加費無料',                           'type' => 'exact', 'score' => 40, 'section' => 'body', 'enabled' => true ),
		// ビジネス・FC勧誘
		array( 'phrase' => 'ビジネスチャンス',                     'type' => 'exact', 'score' => 30, 'section' => 'body', 'enabled' => true ),
		array( 'phrase' => '新規事業',                             'type' => 'exact', 'score' => 20, 'section' => 'body', 'enabled' => true ),
		array( 'phrase' => 'フランチャイズ',                       'type' => 'exact', 'score' => 40, 'section' => 'body', 'enabled' => true ),
		array( 'phrase' => 'FC加盟',                               'type' => 'exact', 'score' => 60, 'section' => 'body', 'enabled' => true ),
		array( 'phrase' => '運営実績',                             'type' => 'exact', 'score' => 20, 'section' => 'body', 'enabled' => true ),
		array( 'phrase' => 'ホワイトスペース',                     'type' => 'exact', 'score' => 30, 'section' => 'body', 'enabled' => true ),
		// 正規表現パターン
		array( 'phrase' => '▼.*はこちら',                         'type' => 'regex', 'score' => 40, 'section' => 'body', 'enabled' => true ),
		array( 'phrase' => '\\d+校舎',                             'type' => 'regex', 'score' => 30, 'section' => 'body', 'enabled' => true ),
		array( 'phrase' => '\\d+店舗.*実績',                       'type' => 'regex', 'score' => 30, 'section' => 'body', 'enabled' => true ),
		array( 'phrase' => '市場.*成長',                           'type' => 'regex', 'score' => 20, 'section' => 'body', 'enabled' => true ),

		// ===== ③ 締めの言葉セクション =====
		array( 'phrase' => 'ご返信を心よりお待ち申し上げます',     'type' => 'exact', 'score' => 40, 'section' => 'closing', 'enabled' => true ),
		array( 'phrase' => 'ご返信お待ちしております',             'type' => 'exact', 'score' => 40, 'section' => 'closing', 'enabled' => true ),
		array( 'phrase' => 'ご返信いただけますと幸いです',         'type' => 'exact', 'score' => 40, 'section' => 'closing', 'enabled' => true ),
		array( 'phrase' => 'ご都合のよい日時を.*候補',             'type' => 'regex', 'score' => 50, 'section' => 'closing', 'enabled' => true ),
		array( 'phrase' => 'ご希望の日時をお知らせください',       'type' => 'exact', 'score' => 40, 'section' => 'closing', 'enabled' => true ),
		array( 'phrase' => '.*までにご返信いただけると幸いです',   'type' => 'regex', 'score' => 40, 'section' => 'closing', 'enabled' => true ),
		array( 'phrase' => '誠に勝手ではございますが',             'type' => 'exact', 'score' => 30, 'section' => 'closing', 'enabled' => true ),
		array( 'phrase' => '何卒よろしくお願い申し上げます',       'type' => 'exact', 'score' => 20, 'section' => 'closing', 'enabled' => true ),
		array( 'phrase' => 'もしよろしければ',                     'type' => 'exact', 'score' => 20, 'section' => 'closing', 'enabled' => true ),
		// セミナー・視聴促進
		array( 'phrase' => 'ぜひご視聴ください',                   'type' => 'exact', 'score' => 40, 'section' => 'closing', 'enabled' => true ),
		array( 'phrase' => 'ご視聴お待ちしております',             'type' => 'exact', 'score' => 40, 'section' => 'closing', 'enabled' => true ),
		array( 'phrase' => 'ご参加お待ちしております',             'type' => 'exact', 'score' => 40, 'section' => 'closing', 'enabled' => true ),
		array( 'phrase' => 'ぜひご参加ください',                   'type' => 'exact', 'score' => 40, 'section' => 'closing', 'enabled' => true ),
		array( 'phrase' => 'ぜひご確認ください',                   'type' => 'exact', 'score' => 30, 'section' => 'closing', 'enabled' => true ),
	);
}

/**
 * クラウドからNGフレーズを取得してキャッシュに保存する
 */
function shedform_fetch_cloud_phrases(): array|false {
	// ループバック回避: 配信元と同一ホストの場合はフィルター経由で直接取得する。
	// wpshed-site が shedform_cloud_phrases_direct フックに登録し、HTTP を使わずデータを返す。
	$direct = apply_filters( 'shedform_cloud_phrases_direct', false );
	if ( false !== $direct ) {
		if ( ! is_array( $direct ) ) {
			return false;
		}
		$phrases = is_array( $direct['phrases'] ?? null ) ? $direct['phrases'] : array();
		$phrases = shedform_sanitize_cloud_phrases( $phrases );
		update_option( 'shedform_default_phrases_cache', $phrases );
		update_option( 'shedform_phrases_cache_version', sanitize_text_field( $direct['version'] ?? '' ) );
		update_option( 'shedform_phrases_cache_updated', current_time( 'mysql' ) );
		return $phrases;
	}

	$response = wp_remote_get(
		apply_filters( 'shedform_phrases_api_url', 'https://wpshed.jp/wp-json/wpshed/v1/phrases' ),
		array( 'timeout' => 10 )
	);

	if ( is_wp_error( $response ) ) {
		return false;
	}
	if ( wp_remote_retrieve_response_code( $response ) !== 200 ) {
		return false;
	}

	$body = json_decode( wp_remote_retrieve_body( $response ), true );
	if ( empty( $body['phrases'] ) ) {
		return false;
	}

	$phrases = shedform_sanitize_cloud_phrases( $body['phrases'] );
	update_option( 'shedform_default_phrases_cache', $phrases );
	update_option( 'shedform_phrases_cache_version', sanitize_text_field( $body['version'] ?? '' ) );
	update_option( 'shedform_phrases_cache_updated', current_time( 'mysql' ) );

	return $phrases;
}

/**
 * クラウドから取得したフレーズ配列をキャッシュ保存前に検証・サニタイズする。
 * regex タイプのパターンは保存前に shedform_validate_regex_phrase() でチェックし、
 * 不正なパターンを除外することで ReDoS を防ぐ。
 *
 * @param array $phrases 取得したフレーズ配列。
 * @return array 安全なフレーズのみを含む配列。
 */
function shedform_sanitize_cloud_phrases( array $phrases ): array {
	$safe = array();
	foreach ( $phrases as $item ) {
		if ( ! is_array( $item ) ) {
			continue;
		}
		if ( ( $item['type'] ?? 'exact' ) === 'regex' ) {
			if ( ! shedform_validate_regex_phrase( $item['phrase'] ?? '' ) ) {
				continue;
			}
		}
		$safe[] = $item;
	}
	return $safe;
}

/**
 * スパムスコアを計算する
 *
 * @param int   $form_id フォームID
 * @param array $values  field_key => 値
 * @return array ['score' => int, 'reasons' => array]
 */
function shedform_calculate_spam_score( int $form_id, array $values, array $fields = [] ): array {
	if ( Shedform_Settings::get( $form_id, 'spam_enabled', '1' ) !== '1' ) {
		return array( 'score' => 0, 'reasons' => array() );
	}

	$score   = 0;
	$reasons = array();

	$all_text = '';
	foreach ( $values as $val ) {
		if ( is_array( $val ) ) {
			$all_text .= implode( ' ', $val ) . ' ';
		} else {
			$all_text .= $val . ' ';
		}
	}
	$all_text = trim( $all_text );

	// 日本語チェック: text/textarea フィールドのみ対象（email・tel 等は日本語が入らないため除外）
	$score_no_jp = (int) Shedform_Settings::get( $form_id, 'score_no_japanese', '40' );
	if ( $score_no_jp > 0 ) {
		if ( ! empty( $fields ) ) {
			$jp_text = '';
			foreach ( $fields as $field ) {
				if ( ! in_array( $field['field_type'], array( 'text', 'textarea' ), true ) ) {
					continue;
				}
				$val      = $values[ $field['field_key'] ] ?? '';
				$jp_text .= ( is_array( $val ) ? implode( ' ', $val ) : $val ) . ' ';
			}
		} else {
			$jp_text = $all_text;
		}
		if ( shedform_has_no_japanese( trim( $jp_text ) ) ) {
			$score    += $score_no_jp;
			$reasons[] = __( '日本語が含まれていません', 'shed-form' );
		}
	}

	$hits = shedform_check_blocked_phrases( $form_id, $all_text );

	// フィールド単位でもチェック（全フィールドのスペース結合でフレーズが分断されるバイパスを補完）
	$found_phrases = array_column( $hits, 'phrase' );
	foreach ( $values as $val ) {
		$field_text = is_array( $val ) ? implode( ' ', $val ) : (string) $val;
		if ( '' === trim( $field_text ) ) {
			continue;
		}
		foreach ( shedform_check_blocked_phrases( $form_id, $field_text ) as $fh ) {
			if ( ! in_array( $fh['phrase'], $found_phrases, true ) ) {
				$hits[]          = $fh;
				$found_phrases[] = $fh['phrase'];
			}
		}
	}

	if ( ! empty( $hits ) ) {
		$phrase_names = array();
		foreach ( $hits as $h ) {
			$score        += $h['score'];
			$phrase_names[] = $h['phrase'];
		}
		/* translators: %s: list of detected blocked phrases */
		$reasons[] = sprintf( __( 'ブロックフレーズ検出: %s', 'shed-form' ), implode( ', ', $phrase_names ) );
	}

	$score_urls = (int) Shedform_Settings::get( $form_id, 'score_many_urls', '30' );
	if ( $score_urls > 0 ) {
		$url_count = preg_match_all( '/https?:\/\/[^\s]+/i', $all_text );
		if ( $url_count >= 3 ) {
			$score    += $score_urls;
			/* translators: %d: number of URLs detected */
			$reasons[] = sprintf( __( 'URLが%d個含まれています', 'shed-form' ), $url_count );
		}
	}

	// 同一IP繰り返しチェック: レート制限が有効なときのみ実行
	$score_repeat = (int) Shedform_Settings::get( $form_id, 'score_repeat_ip', '50' );
	if ( $score_repeat > 0 && Shedform_Settings::get( $form_id, 'rate_limit_enabled', '0' ) === '1' ) {
		$ip = shedform_get_client_ip();
		if ( ! empty( $ip ) ) {
			global $wpdb;
			$table        = $wpdb->prefix . 'shedform_submissions';
			$recent_count = (int) $wpdb->get_var( // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching,PluginCheck.Security.DirectDB.UnescapedDBParameter
				$wpdb->prepare(
					"SELECT COUNT(*) FROM {$table} WHERE form_id = %d AND ip_address = %s AND created_at > %s", // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- $table is built from $wpdb->prefix
					$form_id,
					$ip,
					wp_date( 'Y-m-d H:i:s', time() - 3600 )
				)
			);
			$repeat_threshold = max( 1, (int) Shedform_Settings::get( $form_id, 'rate_limit_count', '5' ) );
			if ( $recent_count >= $repeat_threshold ) {
				$score    += $score_repeat;
				/* translators: %d: number of recent submissions from the same IP */
				$reasons[] = sprintf( __( '同一IPから1時間以内に%d件の送信があります', 'shed-form' ), $recent_count );
			}
		}
	}

	// ドメインブロックチェック
	$domain_result = shedform_check_domain_block( $form_id, $values, $fields );
	if ( $domain_result['hit'] ) {
		if ( 'block' === $domain_result['action'] ) {
			return array( 'score' => 100, 'reasons' => array( $domain_result['reason'] ) );
		}
		$score    += $domain_result['score'];
		$reasons[] = $domain_result['reason'];
	}

	// 企業名ブロックチェック
	$company_result = shedform_check_company_block( $form_id, $values, $fields );
	if ( $company_result['hit'] ) {
		if ( 'block' === $company_result['action'] ) {
			return array( 'score' => 100, 'reasons' => array( $company_result['reason'] ) );
		}
		$score    += $company_result['score'];
		$reasons[] = $company_result['reason'];
	}

	return array(
		'score'   => $score,
		'reasons' => $reasons,
	);
}

/**
 * メールアドレスのドメインがブロックリストに含まれるか確認する
 *
 * @param int   $form_id Form ID.
 * @param array $values  Submitted values (field_key => value).
 * @param array $fields  Field definitions.
 * @return array{hit: bool, action: string, score: int, reason: string}
 */
function shedform_check_domain_block( int $form_id, array $values, array $fields ): array {
	$result = array( 'hit' => false, 'action' => 'block', 'score' => 80, 'reason' => '' );

	if ( Shedform_Settings::get( $form_id, 'domain_block_enabled', '0' ) !== '1' ) {
		return $result;
	}

	$raw_list = Shedform_Settings::get( $form_id, 'domain_block_list', '[]' );
	$list     = json_decode( $raw_list, true );
	if ( ! is_array( $list ) || empty( $list ) ) {
		return $result;
	}

	$result['action'] = Shedform_Settings::get( $form_id, 'domain_block_action', 'block' );
	$result['score']  = (int) Shedform_Settings::get( $form_id, 'domain_block_score', '80' );

	// メールフィールドのドメインを全て抽出して照合
	foreach ( $fields as $field ) {
		if ( 'email' !== $field['field_type'] ) {
			continue;
		}
		$email  = is_array( $values[ $field['field_key'] ] ?? '' )
			? '' : trim( $values[ $field['field_key'] ] ?? '' );
		$domain = strtolower( substr( $email, strrpos( $email, '@' ) + 1 ) );
		if ( '' === $domain ) {
			continue;
		}
		foreach ( $list as $blocked ) {
			if ( strtolower( trim( $blocked ) ) === $domain ) {
				$result['hit']    = true;
				/* translators: %s: blocked email domain */
				$result['reason'] = sprintf( __( 'ブロック済みドメイン: %s', 'shed-form' ), esc_html( $domain ) );
				return $result;
			}
		}
	}

	return $result;
}

/**
 * 企業名フィールドがブロックリストに含まれるか確認する
 *
 * @param int   $form_id Form ID.
 * @param array $values  Submitted values (field_key => value).
 * @param array $fields  Field definitions (unused, kept for API symmetry).
 * @return array{hit: bool, action: string, score: int, reason: string}
 */
function shedform_check_company_block( int $form_id, array $values, array $fields ): array { // phpcs:ignore Generic.CodeAnalysis.UnusedFunctionParameter.FoundAfterLastUsed -- kept for API symmetry
	$result = array( 'hit' => false, 'action' => 'block', 'score' => 80, 'reason' => '' );

	if ( Shedform_Settings::get( $form_id, 'company_block_enabled', '0' ) !== '1' ) {
		return $result;
	}

	$field_key = Shedform_Settings::get( $form_id, 'company_block_field_key', '' );
	if ( '' === $field_key ) {
		return $result;
	}

	$raw_list = Shedform_Settings::get( $form_id, 'company_block_list', '[]' );
	$list     = json_decode( $raw_list, true );
	if ( ! is_array( $list ) || empty( $list ) ) {
		return $result;
	}

	$result['action'] = Shedform_Settings::get( $form_id, 'company_block_action', 'block' );
	$result['score']  = (int) Shedform_Settings::get( $form_id, 'company_block_score', '80' );

	$company_value = is_array( $values[ $field_key ] ?? '' )
		? implode( ' ', $values[ $field_key ] ) : trim( $values[ $field_key ] ?? '' );
	if ( '' === $company_value ) {
		return $result;
	}

	foreach ( $list as $blocked ) {
		$blocked_str = trim( $blocked );
		if ( '' === $blocked_str ) {
			continue;
		}
		if ( false !== mb_stripos( $company_value, $blocked_str ) ) {
			$result['hit']    = true;
			/* translators: %s: blocked company name */
			$result['reason'] = sprintf( __( 'ブロック済み企業名: %s', 'shed-form' ), esc_html( $blocked_str ) );
			return $result;
		}
	}

	return $result;
}

/**
 * スパムスコアに基づくアクションを決定する
 *
 * @param int $form_id フォームID
 * @param int $score   スパムスコア
 * @return string 'allow' / 'hold' / 'block'
 */
function shedform_get_spam_action( int $form_id, int $score ): string {
	$block_threshold = (int) Shedform_Settings::get( $form_id, 'spam_threshold_block', '60' );
	$hold_threshold  = (int) Shedform_Settings::get( $form_id, 'spam_threshold_hold', '45' );

	if ( $score >= $block_threshold ) {
		return 'block';
	}
	if ( $score >= $hold_threshold ) {
		return 'hold';
	}
	return 'allow';
}

/**
 * フォームタイトルを取得する
 *
 * @param int $form_id フォームID
 * @return string フォームタイトル
 */
function shedform_get_form_title( int $form_id ): string {
	global $wpdb;
	$table = $wpdb->prefix . 'shedform_forms';
	$title = $wpdb->get_var( // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching,PluginCheck.Security.DirectDB.UnescapedDBParameter
		$wpdb->prepare( "SELECT title FROM {$table} WHERE id = %d", $form_id ) // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- $table is built from $wpdb->prefix
	);
	return $title ? $title : __( '(不明)', 'shed-form' );
}

/**
 * スパム保留時に管理者へ通知メールを送る
 *
 * @param int   $form_id       フォームID
 * @param int   $submission_id 送信ID
 * @param array $spam          ['score' => int, 'reasons' => array]
 */
function shedform_send_hold_notification( int $form_id, int $submission_id, array $spam ): void {
	$admin_email = get_option( 'admin_email' );
	$form_title  = shedform_get_form_title( $form_id );

	$reasons = is_array( $spam['reasons'] ) ? $spam['reasons'] : array();

	shedform_mail_plain(
		$admin_email,
		/* translators: %s: form title */
		sprintf( __( '[Shed Form] スパム疑いの送信があります（%s）', 'shed-form' ), $form_title ),
		sprintf(
			/* translators: 1: form title, 2: spam score, 3: list of reasons, 4: admin URL */
			__( "フォーム: %1\$s\nスパムスコア: %2\$d\n判定理由: %3\$s\n\n管理画面で確認してください。\n%4\$s", 'shed-form' ),
			$form_title,
			$spam['score'],
			implode( "\n", $reasons ),
			admin_url( 'admin.php?page=shedform-submissions&status=9' )
		)
	);
}

/**
 * Google Chat 通知のデフォルトメッセージテンプレートを返す
 */
function shedform_get_default_gchat_body(): string {
	return "🔔 *{site_name}* へのお問い合わせ（{form_name}）\n\n"
		. "日時: {date}\n"
		. "受付番号: {serial}\n"
		. "ステータス: {status}\n\n"
		. "{all_fields}\n\n"
		. "▶ 詳細: {submission_url}";
}

/**
 * Google Chat Incoming Webhook へ送信通知を送る
 *
 * @param int              $form_id       フォームID
 * @param Shedform_Mailer  $mailer        メーラーインスタンス（プレースホルダ解決に使用）
 * @param string           $spam_action   'allow' | 'hold'
 * @param int              $submission_id 送信履歴ID（0 の場合は一覧リンク）
 * @param int              $spam_score    スパムスコア
 */
function shedform_send_gchat_notification( int $form_id, Shedform_Mailer $mailer, string $spam_action, int $submission_id, int $spam_score ): void {
	if ( Shedform_Settings::get( $form_id, 'gchat_enabled', '0' ) !== '1' ) {
		return;
	}

	$webhook = Shedform_Settings::get( $form_id, 'gchat_webhook', '' );
	if ( empty( $webhook ) ) {
		return;
	}

	// hold の場合のみスパム通知フラグを確認（block は通知しない）
	if ( 'hold' === $spam_action && Shedform_Settings::get( $form_id, 'gchat_notify_spam', '0' ) !== '1' ) {
		return;
	}

	$body_template = Shedform_Settings::get( $form_id, 'gchat_body', '' );
	if ( empty( $body_template ) ) {
		$body_template = shedform_get_default_gchat_body();
	}
	// 「入力内容を載せない」設定のとき、入力値を含まない定型の本文にする。
	if ( '1' === (string) Shedform_Settings::get( $form_id, 'notify_no_content', '0' ) ) {
		$body_template = shedform_get_no_content_chat_body();
	}

	// submission_id をメーラーにセット（{submission_url} 生成で使用）
	if ( $submission_id > 0 ) {
		$mailer->set_submission_id( $submission_id );
	}

	// 共通プレースホルダを解決（入力された値は、Google Chat の記法 `<URL|文字>` を無効にして、差し込む）
	$message = $mailer->replace_variables( $body_template, 'shedform_escape_chat_text' );

	// Google Chat 固有のプレースホルダを解決
	$status_label   = 'hold' === $spam_action ? __( 'スパム（保留）', 'shed-form' ) : __( '通常', 'shed-form' );
	$submission_url = $submission_id > 0
		? wp_nonce_url(
			admin_url( 'admin.php?page=shedform-submissions&action=view&id=' . $submission_id ),
			'shedform_view_' . $submission_id
		)
		: admin_url( 'admin.php?page=shedform-submissions' );

	$message = str_replace(
		array( '{form_name}', '{status}', '{submission_url}', '{spam_score}' ),
		array( shedform_get_form_title( $form_id ), $status_label, $submission_url, (string) $spam_score ),
		$message
	);

	$response = wp_remote_post(
		$webhook,
		array(
			'headers' => array( 'Content-Type' => 'application/json; charset=utf-8' ),
			'body'    => wp_json_encode( array( 'text' => $message ) ),
			'timeout' => 10,
		)
	);

	if ( is_wp_error( $response ) && defined( 'WP_DEBUG' ) && WP_DEBUG ) {
		error_log( '[Shed Form] Google Chat 通知の送信に失敗: ' . $response->get_error_message() ); // phpcs:ignore WordPress.PHP.DevelopmentFunctions.error_log_error_log
	}
}

/**
 * 「入力内容を載せない」設定のときの、Google Chat・LINE 通知の本文（入力値を含まない）。
 */
function shedform_get_no_content_chat_body(): string {
	return "🔔 {site_name} に新しい送信がありました（{form_name}）\n\n"
		. "日時: {date}\n"
		. "状態: {status}\n"
		. "入力内容は、通知に含めていません。管理画面で確認してください。\n"
		. "{submission_url}";
}

/**
 * LINE 通知のデフォルトメッセージテンプレートを返す
 */
function shedform_get_default_line_body(): string {
	return "🔔 {site_name} へのお問い合わせ（{form_name}）\n\n"
		. "日時: {date}\n"
		. "{all_fields}";
}

/**
 * LINE Messaging API でフォーム送信通知を送る
 *
 * @param int              $form_id       フォームID
 * @param Shedform_Mailer  $mailer        メーラーインスタンス（プレースホルダ解決用）
 * @param string           $spam_action   'allow' / 'hold'
 * @param int              $submission_id 送信履歴ID（0 の場合は一覧リンク）
 * @param int              $spam_score    スパムスコア
 */
function shedform_send_line_notification( int $form_id, Shedform_Mailer $mailer, string $spam_action, int $submission_id, int $spam_score ): void {
	if ( Shedform_Settings::get( $form_id, 'line_enabled', '0' ) !== '1' ) {
		return;
	}

	$token = Shedform_Settings::get( $form_id, 'line_channel_token', '' );
	$to    = Shedform_Settings::get( $form_id, 'line_user_id', '' );
	if ( empty( $token ) || empty( $to ) ) {
		return;
	}

	// hold の場合のみスパム通知フラグを確認（block は通知しない）
	if ( 'hold' === $spam_action && Shedform_Settings::get( $form_id, 'line_notify_spam', '0' ) !== '1' ) {
		return;
	}

	$body_template = Shedform_Settings::get( $form_id, 'line_body', '' );
	if ( empty( $body_template ) ) {
		$body_template = shedform_get_default_line_body();
	}
	// 「入力内容を載せない」設定のとき、入力値を含まない定型の本文にする。
	if ( '1' === (string) Shedform_Settings::get( $form_id, 'notify_no_content', '0' ) ) {
		$body_template = shedform_get_no_content_chat_body();
	}

	// submission_id をメーラーにセット（{submission_url} 生成で使用）
	if ( $submission_id > 0 ) {
		$mailer->set_submission_id( $submission_id );
	}

	// 共通プレースホルダを解決
	$message = $mailer->replace_variables( $body_template );

	// LINE 固有のプレースホルダを解決
	$status_label   = 'hold' === $spam_action ? __( 'スパム（保留）', 'shed-form' ) : __( '通常', 'shed-form' );
	$submission_url = $submission_id > 0
		? wp_nonce_url(
			admin_url( 'admin.php?page=shedform-submissions&action=view&id=' . $submission_id ),
			'shedform_view_' . $submission_id
		)
		: admin_url( 'admin.php?page=shedform-submissions' );

	$message = str_replace(
		array( '{form_name}', '{status}', '{submission_url}', '{spam_score}' ),
		array( shedform_get_form_title( $form_id ), $status_label, $submission_url, (string) $spam_score ),
		$message
	);

	$response = wp_remote_post(
		'https://api.line.me/v2/bot/message/push',
		array(
			'headers' => array(
				'Content-Type'  => 'application/json; charset=utf-8',
				'Authorization' => 'Bearer ' . $token,
			),
			'body'    => wp_json_encode( array(
				'to'       => $to,
				'messages' => array(
					array( 'type' => 'text', 'text' => $message ),
				),
			) ),
			'timeout' => 10,
		)
	);

	if ( is_wp_error( $response ) && defined( 'WP_DEBUG' ) && WP_DEBUG ) {
		error_log( '[Shed Form] LINE 通知の送信に失敗: ' . $response->get_error_message() ); // phpcs:ignore WordPress.PHP.DevelopmentFunctions.error_log_error_log
	}
}

/**
 * ファイルアップロードを処理する
 *
 * @param array $fields フィールド定義配列
 * @return array アップロード結果（field_key => ファイル情報配列）
 */
/**
 * セキュアなアップロードディレクトリを取得・作成する
 */
function shedform_get_secure_upload_dir(): string {
	$dir = trailingslashit( shedform_get_upload_base_dir() );
	if ( ! is_dir( $dir ) ) {
		wp_mkdir_p( $dir );
		global $wp_filesystem;
		if ( empty( $wp_filesystem ) ) {
			require_once ABSPATH . 'wp-admin/includes/file.php';
			WP_Filesystem();
		}
		$wp_filesystem->put_contents( $dir . '.htaccess', shedform_deny_all_htaccess_content(), FS_CHMOD_FILE );
		$wp_filesystem->put_contents( $dir . 'index.php', "<?php\n// Silence is golden.\n", FS_CHMOD_FILE );
	}
	return $dir;
}

/**
 * ディレクトリに .htaccess と index.php を設置してダイレクトアクセスを防ぐ
 */
function shedform_protect_dir( string $dir ): void {
	if ( ! is_dir( $dir ) ) {
		return;
	}
	global $wp_filesystem;
	if ( empty( $wp_filesystem ) ) {
		require_once ABSPATH . 'wp-admin/includes/file.php';
		WP_Filesystem();
	}
	if ( ! file_exists( $dir . '/.htaccess' ) ) {
		$wp_filesystem->put_contents( $dir . '/.htaccess', shedform_deny_all_htaccess_content(), FS_CHMOD_FILE );
	}
	if ( ! file_exists( $dir . '/index.php' ) ) {
		$wp_filesystem->put_contents( $dir . '/index.php', "<?php\n// Silence is golden.\n", FS_CHMOD_FILE );
	}
}

/**
 * 拒否したファイルの理由を、表示用の 1 行にまとめる。
 *
 * @param array<int, array{name:string, reason:string}> $items 拒否したファイル。
 */
function shedform_format_rejected_files( array $items ): string {
	$parts = array();
	foreach ( $items as $item ) {
		$parts[] = sprintf(
			/* translators: 1: file name, 2: reason */
			__( '「%1$s」は受け付けられません。%2$s', 'shed-form' ),
			$item['name'],
			$item['reason']
		);
	}
	return implode( ' ', $parts );
}

/**
 * ファイル欄に、ファイルが選ばれて送られてきたか。複数の入力のうち、どれか 1 つでも選ばれていれば true。
 * （1 つ目が空で、2 つ目にだけファイルがある場合も、添付ありとする。）
 *
 * @param string $key フィールドのキー。
 * @return bool
 */
function shedform_file_field_has_upload( string $key ): bool {
	$files = $_FILES[ $key ] ?? null; // phpcs:ignore WordPress.Security.NonceVerification.Missing,WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- nonce verified upstream; only the presence of a file name is checked
	if ( ! is_array( $files ) || ! isset( $files['name'] ) ) {
		return false;
	}
	$names  = (array) $files['name'];
	$errors = isset( $files['error'] ) ? (array) $files['error'] : array();
	foreach ( $names as $i => $name ) {
		if ( ! is_string( $name ) || '' === $name ) {
			continue;
		}
		if ( UPLOAD_ERR_NO_FILE === (int) ( $errors[ $i ] ?? UPLOAD_ERR_OK ) ) {
			continue;
		}
		return true;
	}
	return false;
}

/**
 * 添付ファイルを検査して、安全な保存先へ移す。
 *
 * @param array                $fields   フィールド定義。
 * @param array<string, array> $rejected 参照渡し。拒否したファイルを、フィールドのキーごとに { name, reason } で受け取る。
 * @return array 受け付けたファイル。
 */
function shedform_handle_file_uploads( array $fields, array &$rejected = array() ): array {
	$uploaded = array();
	$rejected = array();
	foreach ( $fields as $field ) {
		if ( 'file' !== $field['field_type'] ) {
			continue;
		}
		$key    = $field['field_key'];
		$extras = json_decode( $field['extras'] ?? '{}', true );
		if ( ! is_array( $extras ) ) {
			$extras = array();
		}
		$allowed   = array_map( 'trim', explode( ',', shedform_filter_allowed_upload_extensions( (string) ( $extras['allowed_extensions'] ?? 'pdf,jpg,jpeg,png,zip' ) ) ) );
		$max_mb    = max( 1, min( 50, (int) ( $extras['max_file_size'] ?? 5 ) ) );
		$max_files = max( 1, min( 10, (int) ( $extras['max_files'] ?? 3 ) ) );
		$zip_allow_encrypted = ! isset( $extras['zip_allow_encrypted'] ) || ! empty( $extras['zip_allow_encrypted'] );
		$files     = $_FILES[ $key ] ?? null; // phpcs:ignore WordPress.Security.NonceVerification.Missing,WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- nonce verified upstream; filename sanitized via sanitize_file_name() below

		if ( ! is_array( $files ) || ! isset( $files['name'], $files['tmp_name'] ) || ! is_array( $files['name'] ) || ! is_array( $files['tmp_name'] ) ) {
			continue;
		}
		if ( ! shedform_file_field_has_upload( $key ) ) {
			continue;
		}

		$secure_dir = shedform_get_secure_upload_dir();
		$count = 0;
		foreach ( $files['name'] as $i => $name ) {
			if ( empty( $name ) || ! is_string( $name ) ) {
				continue;
			}
			$disp = mb_substr( sanitize_text_field( wp_basename( $name ) ), 0, 60 );
			$fail = static function ( string $reason ) use ( &$rejected, $key, $disp ): void {
				$rejected[ $key ][] = array(
					'name'   => $disp,
					'reason' => $reason,
				);
			};
			if ( $count >= $max_files ) {
				/* translators: %d: maximum number of files */
				$fail( sprintf( __( '添付できるファイルは %d 個までです。', 'shed-form' ), $max_files ) );
				continue;
			}

			// PHPアップロードエラーチェック
			if ( ! empty( $files['error'][ $i ] ) && $files['error'][ $i ] !== UPLOAD_ERR_OK ) {
				if ( UPLOAD_ERR_INI_SIZE === $files['error'][ $i ] || UPLOAD_ERR_FORM_SIZE === $files['error'][ $i ] ) {
					/* translators: %d: maximum file size in MB */
					$fail( sprintf( __( 'ファイルが大きすぎます（上限 %dMB）。', 'shed-form' ), $max_mb ) );
				} else {
					$fail( __( 'アップロードに失敗しました。もう一度お試しください。', 'shed-form' ) );
				}
				continue;
			}

			$safe_name = sanitize_file_name( $name );
			$ext = strtolower( pathinfo( $safe_name, PATHINFO_EXTENSION ) );
			if ( ! in_array( $ext, $allowed, true ) ) {
				/* translators: %s: allowed extensions */
				$fail( sprintf( __( 'この形式のファイルは添付できません（添付できる形式: %s）。', 'shed-form' ), implode( ', ', $allowed ) ) );
				continue;
			}

			// 受け付けない形式（実行形式・スクリプト・マクロ付き文書など）と、名前の途中に実行形式の拡張子を含むもの（invoice.bat.pdf など）を拒否。
			// sanitize_file_name が、名前の途中の拡張子に「_」を足して書き換える（bat → bat_）ため、元の名前も調べる。
			if ( shedform_upload_name_rejected( wp_basename( $name ), $safe_name ) ) {
				$fail( __( '安全のため、このファイル名または形式は受け付けられません。', 'shed-form' ) );
				continue;
			}

			// (M2) サーバー側でファイルサイズを再計測（クライアント送信値は信頼しない）
			$tmp_path = $files['tmp_name'][ $i ] ?? '';
			if ( ! is_string( $tmp_path ) || '' === $tmp_path ) {
				$fail( __( 'アップロードに失敗しました。もう一度お試しください。', 'shed-form' ) );
				continue;
			}
			$real_size = filesize( $tmp_path );
			if ( false === $real_size || $real_size > $max_mb * 1024 * 1024 ) {
				/* translators: %d: maximum file size in MB */
				$fail( sprintf( __( 'ファイルが大きすぎます（上限 %dMB）。', 'shed-form' ), $max_mb ) );
				continue;
			}

			// 拡張子ベースのMIME型チェック
			$filetype = wp_check_filetype( $safe_name );
			if ( empty( $filetype['type'] ) ) {
				$fail( __( 'この形式のファイルは添付できません。', 'shed-form' ) );
				continue;
			}

			// ファイル実体のMIME検証（拡張子偽装対策）（H1: finfo_file非搭載環境は拒否）
			if ( ! function_exists( 'finfo_file' ) ) {
				$fail( __( 'このサーバーでは、ファイルの中身を確認できないため、添付できません。', 'shed-form' ) );
				continue;
			}
			$finfo     = finfo_open( FILEINFO_MIME_TYPE );
			$real_mime = finfo_file( $finfo, $tmp_path );
			// finfo は PHP 8.1 以降、自動で解放される（finfo_close() は PHP 8.5 で非推奨）。

			// 実体MIMEが許可された拡張子のMIMEと一致するか検証
			$allowed_mimes = array();
			foreach ( $allowed as $a_ext ) {
				$a_type = wp_check_filetype( 'dummy.' . $a_ext );
				if ( ! empty( $a_type['type'] ) ) {
					$allowed_mimes[] = $a_type['type'];
				}
			}
			if ( ! in_array( $real_mime, $allowed_mimes, true ) ) {
				$fail( __( 'ファイルの中身が、拡張子（名前の末尾）と一致しません。', 'shed-form' ) );
				continue;
			}

			// ZIP は中身を検査する（実行形式・不正なパス・ZIP 爆弾）
			// 拡張子ではなく、中身が ZIP のものも検査する（x.pdf という名前の ZIP で、検査をすり抜けさせない）。
			if ( 'zip' === $ext || in_array( $real_mime, array( 'application/zip', 'application/x-zip-compressed' ), true ) ) {
				$zip_problem = shedform_inspect_zip( $tmp_path, null, $zip_allow_encrypted );
				if ( 'encrypted_entry' === $zip_problem ) {
					$fail( __( 'パスワード付きの ZIP は受け付けていません。', 'shed-form' ) );
					continue;
				}
				if ( null !== $zip_problem ) {
					$fail( __( 'ZIP の中に、受け付けられないファイルまたは形式が含まれています。', 'shed-form' ) );
					continue;
				}
			}

			if ( ! function_exists( 'wp_handle_upload' ) ) {
				require_once ABSPATH . 'wp-admin/includes/file.php';
			}

			// upload_dir を一時的に shedform-uploads/ に向ける
			$upload_dir_override = static function( array $dirs ) use ( $secure_dir ): array {
				$dirs['path']   = rtrim( $secure_dir, '/' );
				$dirs['url']    = '';
				$dirs['subdir'] = '';
				return $dirs;
			};
			add_filter( 'upload_dir', $upload_dir_override );

			$file_array = array(
				'name'     => $safe_name,
				'type'     => $real_mime,
				'tmp_name' => $tmp_path,
				'error'    => 0,
				'size'     => $real_size,
			);
			try {
				$result = wp_handle_upload( $file_array, array( 'test_form' => false ) );
			} finally {
				remove_filter( 'upload_dir', $upload_dir_override );
			}

			if ( ! isset( $result['error'] ) && ! empty( $result['file'] ) ) {
				$uploaded[ $key ][] = array(
					'file' => $result['file'],
					'name' => $safe_name,
				);
				$count++;
			} elseif ( isset( $result['error'] ) ) {
				$fail( __( 'ファイルの種類を確認できませんでした（中身と拡張子が一致していない可能性があります）。', 'shed-form' ) );
			} else {
				$fail( __( 'ファイルを保存できませんでした。もう一度お試しください。', 'shed-form' ) );
			}
		}
	}
	return $uploaded;
}

/**
 * アップロードファイルをshedform-uploadsに永続保存し、DBに記録する
 */
function shedform_save_files_to_server( int $form_id, int $submission_id, array $values, array $fields ): void {
	global $wpdb;

	$year     = wp_date( 'Y' );
	$month    = wp_date( 'm' );
	$dir_form = shedform_get_upload_base_dir() . "/{$form_id}";
	$dir_year = $dir_form . "/{$year}";
	$dir      = $dir_year . "/{$month}";
	wp_mkdir_p( $dir );
	shedform_protect_dir( $dir_form );
	shedform_protect_dir( $dir_year );
	shedform_protect_dir( $dir );

	$table = $wpdb->prefix . 'shedform_submission_files';

	foreach ( $fields as $field ) {
		if ( 'file' !== $field['field_type'] ) {
			continue;
		}
		$key = $field['field_key'];
		if ( ! isset( $values[ $key ] ) || ! is_array( $values[ $key ] ) ) {
			continue;
		}
		foreach ( $values[ $key ] as $fi ) {
			if ( ! is_array( $fi ) || empty( $fi['file'] ) || ! file_exists( $fi['file'] ) ) {
				continue;
			}

			$random    = bin2hex( random_bytes( 8 ) );
			$safe_name = sanitize_file_name( $fi['name'] ?? basename( $fi['file'] ) );
			$filename  = "{$submission_id}_" . time() . "_{$random}_{$safe_name}";
			$dest      = $dir . '/' . $filename;

			if ( copy( $fi['file'], $dest ) ) {
				$result = $wpdb->insert( // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery
					$table,
					array(
						'submission_id' => $submission_id,
						'field_key'     => $key,
						'original_name' => $fi['name'] ?? $safe_name,
						'file_path'     => $dest,
						'file_size'     => filesize( $dest ),
						'mime_type'     => wp_check_filetype( $safe_name )['type'] ?? '',
					),
					array( '%d', '%s', '%s', '%s', '%d', '%s' )
				);
				if ( false === $result && defined( 'WP_DEBUG' ) && WP_DEBUG ) {
					error_log( '[Shed Form] shedform_submission_files insert failed: ' . $wpdb->last_error ); // phpcs:ignore WordPress.PHP.DevelopmentFunctions.error_log_error_log
				}
			}
		}
	}
}

/**
 * アップロード済みファイルを削除する
 */
function shedform_cleanup_uploaded_files( array $values, array $fields ): void {
	foreach ( $fields as $field ) {
		if ( 'file' !== $field['field_type'] ) {
			continue;
		}
		$key = $field['field_key'];
		if ( ! isset( $values[ $key ] ) || ! is_array( $values[ $key ] ) ) {
			continue;
		}
		foreach ( $values[ $key ] as $fi ) {
			if ( is_array( $fi ) && ! empty( $fi['file'] ) && file_exists( $fi['file'] ) ) {
				wp_delete_file( $fi['file'] );
			}
		}
	}
}

// 無効化
register_deactivation_hook( __FILE__, 'shedform_deactivate' );
function shedform_deactivate(): void {
	delete_transient( 'shedform_turnstile_cache' );
	wp_clear_scheduled_hook( 'shedform_cleanup_orphaned_files' );
	wp_clear_scheduled_hook( 'shedform_fetch_phrases_cron' );
	wp_clear_scheduled_hook( 'shedform_retention_cleanup' );
}

// 孤立ファイルの定期クリーンアップ（24時間以上経過したファイルを削除）
register_activation_hook( __FILE__, function(): void {
	if ( ! wp_next_scheduled( 'shedform_cleanup_orphaned_files' ) ) {
		wp_schedule_event( time(), 'daily', 'shedform_cleanup_orphaned_files' );
	}
} );

add_action( 'shedform_cleanup_orphaned_files', 'shedform_cron_cleanup_files' );

function shedform_cron_cleanup_files(): void {
	$dir = trailingslashit( shedform_get_upload_base_dir() );
	if ( ! is_dir( $dir ) ) {
		return;
	}
	$threshold = time() - DAY_IN_SECONDS;
	$iterator  = new RecursiveIteratorIterator(
		new RecursiveDirectoryIterator( $dir, RecursiveDirectoryIterator::SKIP_DOTS )
	);
	foreach ( $iterator as $f ) {
		if ( ! $f->isFile() ) {
			continue;
		}
		$basename = $f->getBasename();
		if ( '.htaccess' === $basename || 'index.php' === $basename ) {
			continue;
		}
		if ( $f->getMTime() < $threshold ) {
			wp_delete_file( $f->getPathname() );
		}
	}
}

// プライバシーポリシー向け情報提供
add_action( 'admin_init', function(): void {
	$content = '<p>' . esc_html__( 'Shed Form はフォーム送信時に以下のデータを収集し、WordPress データベースに保存します。', 'shed-form' ) . '</p>'
		. '<ul>'
		. '<li>' . esc_html__( '送信者の入力データ（名前・メールアドレス・その他フォームフィールドの値）', 'shed-form' ) . '</li>'
		. '<li>' . esc_html__( '送信日時', 'shed-form' ) . '</li>'
		. '<li>' . esc_html__( 'IPアドレス（スパム判定・レート制限に使用）', 'shed-form' ) . '</li>'
		. '</ul>'
		. '<p>' . esc_html__( 'プラグインをアンインストールするとすべての送信データが削除されます。', 'shed-form' ) . '</p>';

	wp_add_privacy_policy_content( 'Shed Form', wp_kses_post( $content ) );
} );

// フォームプレビュー（別タブ表示）
add_action( 'template_redirect', 'shedform_handle_preview_request' );
function shedform_handle_preview_request(): void {
	if ( empty( $_GET['shedform_preview'] ) ) {
		return;
	}

	$form_id = absint( $_GET['form_id'] ?? 0 );

	if ( ! isset( $_GET['nonce'] )
		|| ! wp_verify_nonce( sanitize_text_field( wp_unslash( $_GET['nonce'] ) ), 'shedform_preview_' . $form_id )
	) {
		wp_die( esc_html__( '不正なリクエストです。', 'shed-form' ) );
	}

	if ( ! current_user_can( 'manage_options' ) ) {
		wp_die( esc_html__( '権限がありません。', 'shed-form' ) );
	}

	$form_html = shedform_render_form_html( shedform_get_form_data( $form_id ) );

	// テーマのCSS読み込み後にフォームCSSを追加
	add_action( 'wp_enqueue_scripts', function () {
		wp_enqueue_style( 'shed-form', SHEDFORM_URL . 'assets/css/shedform-style.css', array(), SHEDFORM_VERSION );
	} );

	// ページタイトルを設定
	add_filter( 'document_title_parts', function ( array $parts ): array {
		$parts['title'] = esc_html__( 'フォームプレビュー', 'shed-form' );
		return $parts;
	} );

	get_header();
	echo '<div style="padding: 40px 0;">';
	echo $form_html; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- shedform_render_form_html() returns sanitized HTML
	echo '</div>';
	get_footer();
	exit;
}
