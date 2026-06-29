<?php
/**
 * Admin template: Mail logs page.
 */
defined( 'ABSPATH' ) || exit;
// phpcs:disable WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedVariableFound -- template file included from admin callback; variables are scoped to this view

global $wpdb;
$table = $wpdb->prefix . 'shedform_mail_logs';

// Detail view
if ( isset( $_GET['action'] ) && 'view' === $_GET['action'] && isset( $_GET['id'] ) ) {
	$log_id = absint( $_GET['id'] );
	check_admin_referer( 'shedform_view_log_' . $log_id );
	$log    = $wpdb->get_row( // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching,PluginCheck.Security.DirectDB.UnescapedDBParameter
		$wpdb->prepare( "SELECT * FROM {$table} WHERE id = %d", $log_id ), // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- $table is built from $wpdb->prefix
		ARRAY_A
	);

	if ( ! $log ) {
		echo '<div class="wrap"><h1>' . esc_html__( 'メール送信履歴', 'shed-form' ) . '</h1>';
		echo '<div class="notice notice-error"><p>' . esc_html__( 'ログが見つかりません。', 'shed-form' ) . '</p></div></div>';
		return;
	}

	$cc_list  = ! empty( $log['cc_email'] ) ? json_decode( $log['cc_email'], true ) : array();
	$bcc_list = ! empty( $log['bcc_email'] ) ? json_decode( $log['bcc_email'], true ) : array();
	?>
	<div class="wrap">
		<h1><?php esc_html_e( 'メール送信詳細', 'shed-form' ); ?></h1>
		<p>
			<a href="<?php echo esc_url( admin_url( 'admin.php?page=shedform-mail-logs' ) ); ?>" class="button">&larr; <?php esc_html_e( '一覧に戻る', 'shed-form' ); ?></a>
			<?php if ( 'failed' === $log['status'] ) : ?>
				<button type="button" class="button button-primary shedform-resend-mail-btn" data-log-id="<?php echo esc_attr( $log_id ); ?>"><?php esc_html_e( '再送信', 'shed-form' ); ?></button>
			<?php endif; ?>
		</p>

		<table class="form-table">
			<tr>
				<th><?php esc_html_e( 'ID', 'shed-form' ); ?></th>
				<td><?php echo esc_html( $log['id'] ); ?></td>
			</tr>
			<tr>
				<th><?php esc_html_e( '送信日時', 'shed-form' ); ?></th>
				<td><?php echo esc_html( $log['sent_at'] ); ?></td>
			</tr>
			<tr>
				<th><?php esc_html_e( '種別', 'shed-form' ); ?></th>
				<td><?php echo 'admin_notification' === $log['mail_type'] ? esc_html__( '管理者通知', 'shed-form' ) : esc_html__( '自動返信', 'shed-form' ); ?></td>
			</tr>
			<tr>
				<th><?php esc_html_e( 'ステータス', 'shed-form' ); ?></th>
				<td>
					<?php if ( 'sent' === $log['status'] ) : ?>
						<span style="color: #00a32a;">&#x1F7E2; <?php esc_html_e( '送信成功', 'shed-form' ); ?></span>
					<?php else : ?>
						<span style="color: #d63638;">&#x1F534; <?php esc_html_e( '送信失敗', 'shed-form' ); ?></span>
					<?php endif; ?>
				</td>
			</tr>
			<tr>
				<th><?php esc_html_e( '送信先', 'shed-form' ); ?></th>
				<td><?php echo esc_html( $log['to_email'] ); ?></td>
			</tr>
			<?php if ( ! empty( $cc_list ) ) : ?>
			<tr>
				<th><?php esc_html_e( 'CC', 'shed-form' ); ?></th>
				<td><?php echo esc_html( implode( ', ', $cc_list ) ); ?></td>
			</tr>
			<?php endif; ?>
			<?php if ( ! empty( $bcc_list ) ) : ?>
			<tr>
				<th><?php esc_html_e( 'BCC', 'shed-form' ); ?></th>
				<td><?php echo esc_html( implode( ', ', $bcc_list ) ); ?></td>
			</tr>
			<?php endif; ?>
			<tr>
				<th><?php esc_html_e( '件名', 'shed-form' ); ?></th>
				<td><?php echo esc_html( $log['subject'] ); ?></td>
			</tr>
			<tr>
				<th><?php esc_html_e( '本文', 'shed-form' ); ?></th>
				<td><pre style="white-space: pre-wrap; background: #f6f7f7; padding: 12px; border: 1px solid #dcdcde; border-radius: 4px; max-height: 400px; overflow-y: auto;"><?php echo esc_html( $log['body'] ); ?></pre></td>
			</tr>
			<?php if ( ! empty( $log['error_message'] ) ) : ?>
			<tr>
				<th><?php esc_html_e( 'エラーメッセージ', 'shed-form' ); ?></th>
				<td><code><?php echo esc_html( $log['error_message'] ); ?></code></td>
			</tr>
			<?php endif; ?>
			<?php if ( ! empty( $log['submission_id'] ) ) : ?>
			<tr>
				<th><?php esc_html_e( '関連する送信データ', 'shed-form' ); ?></th>
				<td>
					<a href="<?php echo esc_url( wp_nonce_url( admin_url( 'admin.php?page=shedform-submissions&action=view&id=' . absint( $log['submission_id'] ) ), 'shedform_view_' . absint( $log['submission_id'] ) ) ); ?>">
						<?php /* translators: %d: submission ID number */ ?>
					<?php printf( esc_html__( '送信ID: %d', 'shed-form' ), absint( $log['submission_id'] ) ); ?>
					</a>
				</td>
			</tr>
			<?php endif; ?>
		</table>
	</div>

	<?php
	return;
}

// List view

// Clear all logs
if ( isset( $_GET['log-cleared'] ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- read-only notice flag
	echo '<div class="notice notice-success is-dismissible"><p>' . esc_html__( 'メール送信履歴をすべて削除しました。', 'shed-form' ) . '</p></div>';
}

// Filters
// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- read-only list filter parameters, protected by current_user_can check in calling page
$filter_mail_type = sanitize_text_field( wp_unslash( $_GET['mail_type'] ?? '' ) ); // phpcs:ignore WordPress.Security.NonceVerification.Recommended
$filter_status    = sanitize_text_field( wp_unslash( $_GET['status'] ?? '' ) );    // phpcs:ignore WordPress.Security.NonceVerification.Recommended
$filter_date_from = sanitize_text_field( wp_unslash( $_GET['date_from'] ?? '' ) ); // phpcs:ignore WordPress.Security.NonceVerification.Recommended
$filter_date_to   = sanitize_text_field( wp_unslash( $_GET['date_to'] ?? '' ) );   // phpcs:ignore WordPress.Security.NonceVerification.Recommended

// Pagination
$per_page     = 20;
$current_page = max( 1, absint( $_GET['paged'] ?? 1 ) ); // phpcs:ignore WordPress.Security.NonceVerification.Recommended
$offset       = ( $current_page - 1 ) * $per_page;

// Build WHERE
$where  = array();
$params = array();

if ( ! empty( $filter_mail_type ) ) {
	$where[]  = 'mail_type = %s';
	$params[] = $filter_mail_type;
}
if ( ! empty( $filter_status ) ) {
	$where[]  = 'status = %s';
	$params[] = $filter_status;
}
if ( ! empty( $filter_date_from ) ) {
	$where[]  = 'sent_at >= %s';
	$params[] = $filter_date_from . ' 00:00:00';
}
if ( ! empty( $filter_date_to ) ) {
	$where[]  = 'sent_at <= %s';
	$params[] = $filter_date_to . ' 23:59:59';
}

$where_sql = ! empty( $where ) ? 'WHERE ' . implode( ' AND ', $where ) : '';

// Count
$count_sql = "SELECT COUNT(*) FROM {$table} {$where_sql}";
if ( ! empty( $params ) ) {
	$total_items = (int) $wpdb->get_var( $wpdb->prepare( $count_sql, ...$params ) ); // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared,WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching,PluginCheck.Security.DirectDB.UnescapedDBParameter -- query built from whitelisted components
} else {
	$total_items = (int) $wpdb->get_var( $count_sql ); // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared,WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching,PluginCheck.Security.DirectDB.UnescapedDBParameter -- no user input when $params is empty
}
$total_pages = max( 1, ceil( $total_items / $per_page ) );

// Query
$query = "SELECT * FROM {$table} {$where_sql} ORDER BY sent_at DESC LIMIT %d OFFSET %d";
$query_params = array_merge( $params, array( $per_page, $offset ) );
$logs = $wpdb->get_results( $wpdb->prepare( $query, ...$query_params ), ARRAY_A ); // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared,WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching,PluginCheck.Security.DirectDB.UnescapedDBParameter -- query built from whitelisted components

$base_url = admin_url( 'admin.php?page=shedform-mail-logs' );
?>
<div class="wrap">
	<h1><?php esc_html_e( 'メール送信履歴', 'shed-form' ); ?></h1>

	<!-- Filters -->
	<form method="get" style="margin-bottom: 16px;">
		<input type="hidden" name="page" value="shedform-mail-logs">
		<select name="mail_type">
			<option value=""><?php esc_html_e( 'すべての種別', 'shed-form' ); ?></option>
			<option value="admin_notification" <?php selected( $filter_mail_type, 'admin_notification' ); ?>><?php esc_html_e( '管理者通知', 'shed-form' ); ?></option>
			<option value="auto_reply" <?php selected( $filter_mail_type, 'auto_reply' ); ?>><?php esc_html_e( '自動返信', 'shed-form' ); ?></option>
		</select>
		<select name="status">
			<option value=""><?php esc_html_e( 'すべてのステータス', 'shed-form' ); ?></option>
			<option value="sent" <?php selected( $filter_status, 'sent' ); ?>><?php esc_html_e( '送信成功', 'shed-form' ); ?></option>
			<option value="failed" <?php selected( $filter_status, 'failed' ); ?>><?php esc_html_e( '送信失敗', 'shed-form' ); ?></option>
		</select>
		<input type="date" name="date_from" value="<?php echo esc_attr( $filter_date_from ); ?>" placeholder="<?php esc_attr_e( '開始日', 'shed-form' ); ?>">
		<span>~</span>
		<input type="date" name="date_to" value="<?php echo esc_attr( $filter_date_to ); ?>" placeholder="<?php esc_attr_e( '終了日', 'shed-form' ); ?>">
		<button type="submit" class="button"><?php esc_html_e( '絞り込み', 'shed-form' ); ?></button>
		<?php if ( ! empty( $filter_mail_type ) || ! empty( $filter_status ) || ! empty( $filter_date_from ) || ! empty( $filter_date_to ) ) : ?>
			<a href="<?php echo esc_url( $base_url ); ?>" class="button"><?php esc_html_e( 'リセット', 'shed-form' ); ?></a>
		<?php endif; ?>
	</form>

	<p class="description" style="display: flex; align-items: center; gap: 12px;">
		<span>
			<?php /* translators: %d: total number of items */ ?>
			<?php printf( esc_html__( '全 %d 件', 'shed-form' ), absint( $total_items ) ); ?>
		</span>
		<?php if ( $total_items > 0 ) : ?>
		<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" style="display: inline;"
			onsubmit="return confirm( <?php echo wp_json_encode( __( 'メール送信履歴をすべて削除しますか？この操作は元に戻せません。', 'shed-form' ) ); ?> );">
			<?php wp_nonce_field( 'shedform_clear_mail_logs' ); ?>
			<input type="hidden" name="action" value="shedform_clear_mail_logs">
			<button type="submit" class="button"><?php esc_html_e( '全件削除', 'shed-form' ); ?></button>
		</form>
		<?php endif; ?>
	</p>

	<table class="wp-list-table widefat fixed striped">
		<thead>
			<tr>
				<th style="width: 160px;"><?php esc_html_e( '送信日時', 'shed-form' ); ?></th>
				<th style="width: 100px;"><?php esc_html_e( '種別', 'shed-form' ); ?></th>
				<th><?php esc_html_e( '送信先', 'shed-form' ); ?></th>
				<th><?php esc_html_e( '件名', 'shed-form' ); ?></th>
				<th style="width: 100px;"><?php esc_html_e( 'ステータス', 'shed-form' ); ?></th>
				<th style="width: 120px;"><?php esc_html_e( '操作', 'shed-form' ); ?></th>
			</tr>
		</thead>
		<tbody>
			<?php if ( empty( $logs ) ) : ?>
				<tr>
					<td colspan="6"><?php esc_html_e( 'メール送信履歴がありません。', 'shed-form' ); ?></td>
				</tr>
			<?php else : ?>
				<?php foreach ( $logs as $log ) : ?>
					<tr>
						<td><?php echo esc_html( $log['sent_at'] ); ?></td>
						<td>
							<?php if ( 'admin_notification' === $log['mail_type'] ) : ?>
								<?php esc_html_e( '管理者通知', 'shed-form' ); ?>
							<?php else : ?>
								<?php esc_html_e( '自動返信', 'shed-form' ); ?>
							<?php endif; ?>
						</td>
						<td><?php echo esc_html( $log['to_email'] ); ?></td>
						<td><?php echo esc_html( mb_strimwidth( $log['subject'], 0, 60, '...' ) ); ?></td>
						<td>
							<?php if ( 'sent' === $log['status'] ) : ?>
								<span style="color: #00a32a;">&#x1F7E2; <?php esc_html_e( 'sent', 'shed-form' ); ?></span>
							<?php else : ?>
								<span style="color: #d63638;">&#x1F534; <?php esc_html_e( 'failed', 'shed-form' ); ?></span>
							<?php endif; ?>
						</td>
						<td>
							<a href="<?php echo esc_url( wp_nonce_url( add_query_arg( array( 'action' => 'view', 'id' => $log['id'] ), $base_url ), 'shedform_view_log_' . $log['id'] ) ); ?>" class="button button-small"><?php esc_html_e( '詳細', 'shed-form' ); ?></a>
							<?php if ( 'failed' === $log['status'] ) : ?>
								<button type="button" class="button button-small shedform-resend-mail-btn" data-log-id="<?php echo esc_attr( $log['id'] ); ?>"><?php esc_html_e( '再送信', 'shed-form' ); ?></button>
							<?php endif; ?>
						</td>
					</tr>
				<?php endforeach; ?>
			<?php endif; ?>
		</tbody>
	</table>

	<?php if ( $total_pages > 1 ) : ?>
		<div class="tablenav bottom">
			<div class="tablenav-pages">
				<?php
				$pagination_args = array(
					'mail_type' => $filter_mail_type,
					'status'    => $filter_status,
					'date_from' => $filter_date_from,
					'date_to'   => $filter_date_to,
				);
				$pagination_args = array_filter( $pagination_args );

				for ( $i = 1; $i <= $total_pages; $i++ ) :
					$page_url = add_query_arg( array_merge( $pagination_args, array( 'paged' => $i ) ), $base_url );
					if ( $i === $current_page ) :
						?>
						<span class="button button-primary disabled"><?php echo esc_html( $i ); ?></span>
					<?php else : ?>
						<a href="<?php echo esc_url( $page_url ); ?>" class="button"><?php echo esc_html( $i ); ?></a>
					<?php endif; ?>
				<?php endfor; ?>
			</div>
		</div>
	<?php endif; ?>
</div>

