<?php
defined( 'ABSPATH' ) || exit;
// phpcs:disable WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedVariableFound -- template file included from admin callback; variables are scoped to this view

global $wpdb;

$table_sub       = $wpdb->prefix . 'shedform_submissions';
$table_sub_fields = $wpdb->prefix . 'shedform_submission_fields';
$table_sub_memos = $wpdb->prefix . 'shedform_submission_memos';
$table_forms     = $wpdb->prefix . 'shedform_forms';

$status_labels = array(
	0  => __( '未読', 'shed-form' ),
	1  => __( '既読', 'shed-form' ),
	2  => __( '対応済み', 'shed-form' ),
	9  => __( '保留（スパム疑い）', 'shed-form' ),
	10 => __( 'ブロック', 'shed-form' ),
);

$status_classes = array(
	0  => 'shedform-status-unread',
	1  => 'shedform-status-read',
	2  => 'shedform-status-done',
	9  => 'shedform-status-hold',
	10 => 'shedform-status-block',
);

// Detail view
$action = sanitize_text_field( wp_unslash( $_GET['action'] ?? '' ) ); // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- read-only routing parameter

if ( 'view' === $action && isset( $_GET['id'] ) ) {
	$sub_id = absint( $_GET['id'] );
	check_admin_referer( 'shedform_view_' . $sub_id );

	$submission = $wpdb->get_row( // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching,PluginCheck.Security.DirectDB.UnescapedDBParameter
		$wpdb->prepare( "SELECT * FROM {$table_sub} WHERE id = %d", $sub_id ), // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- $table_sub is built from $wpdb->prefix
		ARRAY_A
	);

	if ( ! $submission ) {
		echo '<div class="wrap"><p>' . esc_html__( '送信データが見つかりません。', 'shed-form' ) . '</p></div>';
		return;
	}

	// Auto-mark as read
	if ( (int) $submission['status'] === 0 ) {
		$wpdb->update( // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching
			$table_sub,
			array( 'status' => 1 ),
			array( 'id' => $sub_id ),
			array( '%d' ),
			array( '%d' )
		);
		$submission['status'] = 1;
	}

	// Get form title
	$form = $wpdb->get_row( // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching,PluginCheck.Security.DirectDB.UnescapedDBParameter
		$wpdb->prepare( "SELECT title FROM {$table_forms} WHERE id = %d", (int) $submission['form_id'] ), // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- $table_forms is built from $wpdb->prefix
		ARRAY_A
	);
	$form_title = $form ? $form['title'] : __( '(削除済み)', 'shed-form' );

	// Get fields
	$fields = shedform_get_submission_field_rows( (int) $sub_id ); // 読み出し用フィルター（復号など）を通した、項目の行

	// Get memos
	$memos = $wpdb->get_results( // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching,PluginCheck.Security.DirectDB.UnescapedDBParameter
		$wpdb->prepare( "SELECT * FROM {$table_sub_memos} WHERE submission_id = %d ORDER BY created_at ASC", $sub_id ), // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- $table_sub_memos is built from $wpdb->prefix
		ARRAY_A
	);

	$current_status = (int) $submission['status'];
	$back_url = admin_url( 'admin.php?page=shedform-submissions' );
	?>
	<div class="wrap">
		<h1 class="wp-heading-inline"><?php esc_html_e( '送信詳細', 'shed-form' ); ?></h1>
		<a href="<?php echo esc_url( $back_url ); ?>" class="page-title-action"><?php esc_html_e( '一覧に戻る', 'shed-form' ); ?></a>
		<button type="button" class="page-title-action shedform-delete-submission-btn" data-submission-id="<?php echo esc_attr( $sub_id ); ?>" style="color:#b32d2e;"><?php esc_html_e( '削除', 'shed-form' ); ?></button>
		<hr class="wp-header-end">

		<div id="poststuff">
			<div id="post-body" class="metabox-holder columns-2">
				<div id="post-body-content">
					<!-- 基本情報 -->
					<div class="postbox">
						<div class="postbox-header"><h2><?php esc_html_e( '基本情報', 'shed-form' ); ?></h2></div>
						<div class="inside">
							<table class="form-table">
								<tr>
									<th><?php esc_html_e( 'ID', 'shed-form' ); ?></th>
									<td><?php echo esc_html( $submission['id'] ); ?></td>
								</tr>
								<?php if ( ! empty( $submission['serial_number'] ) ) : ?>
								<tr>
									<th><?php esc_html_e( '受付番号', 'shed-form' ); ?></th>
									<td><?php echo esc_html( $submission['serial_number'] ); ?></td>
								</tr>
								<?php endif; ?>
								<tr>
									<th><?php esc_html_e( 'フォーム', 'shed-form' ); ?></th>
									<td><?php echo esc_html( $form_title ); ?> (ID: <?php echo esc_html( $submission['form_id'] ); ?>)</td>
								</tr>
								<tr>
									<th><?php esc_html_e( '送信日時', 'shed-form' ); ?></th>
									<td><?php echo esc_html( $submission['created_at'] ); ?></td>
								</tr>
								<tr>
									<th><?php esc_html_e( 'IPアドレス', 'shed-form' ); ?></th>
									<td><?php echo esc_html( $submission['ip_address'] ); ?></td>
								</tr>
								<tr>
									<th><?php esc_html_e( 'ステータス', 'shed-form' ); ?></th>
									<td>
										<select id="shedform-status-select" data-submission-id="<?php echo esc_attr( $sub_id ); ?>">
											<?php foreach ( $status_labels as $val => $label ) : ?>
												<option value="<?php echo esc_attr( $val ); ?>" <?php selected( $current_status, $val ); ?>><?php echo esc_html( $label ); ?></option>
											<?php endforeach; ?>
										</select>
										<span id="shedform-status-msg" style="margin-left: 10px;"></span>
									</td>
								</tr>
							</table>
						</div>
					</div>

					<?php if ( (int) $submission['spam_score'] > 0 ) : ?>
					<!-- スパム情報 -->
					<div class="postbox">
						<div class="postbox-header"><h2><?php esc_html_e( 'スパム判定', 'shed-form' ); ?></h2></div>
						<div class="inside">
							<table class="form-table">
								<tr>
									<th><?php esc_html_e( 'スパムスコア', 'shed-form' ); ?></th>
									<td><strong><?php echo esc_html( $submission['spam_score'] ); ?></strong></td>
								</tr>
								<?php if ( ! empty( $submission['spam_reasons'] ) ) :
									$spam_reasons = json_decode( $submission['spam_reasons'], true );
									if ( is_array( $spam_reasons ) ) : ?>
								<tr>
									<th><?php esc_html_e( '判定理由', 'shed-form' ); ?></th>
									<td>
										<ul style="margin: 0; padding-left: 20px;">
											<?php foreach ( $spam_reasons as $reason ) : ?>
												<li><?php echo esc_html( $reason ); ?></li>
											<?php endforeach; ?>
										</ul>
									</td>
								</tr>
								<?php endif; endif; ?>
							</table>
							<?php if ( in_array( $current_status, array( 9, 10 ), true ) ) : ?>
							<div style="margin-top: 10px; padding: 10px; background: #f0f0f1; border-radius: 4px;">
								<button type="button" class="button shedform-restore-btn" data-submission-id="<?php echo esc_attr( $sub_id ); ?>"><?php esc_html_e( '正常として処理（メール送信・未読に変更）', 'shed-form' ); ?></button>
								<?php if ( ! empty( $submission['ip_address'] ) ) : ?>
								<button type="button" class="button shedform-block-ip-btn" data-ip="<?php echo esc_attr( $submission['ip_address'] ); ?>" data-form-id="<?php echo esc_attr( $submission['form_id'] ); ?>"><?php esc_html_e( 'このIPをブロック', 'shed-form' ); ?></button>
								<?php endif; ?>
								<span id="shedform-spam-action-msg" style="margin-left: 10px;"></span>
							</div>
							<?php endif; ?>
						</div>
					</div>
				<?php endif; ?>

				<!-- 送信内容 -->
					<div class="postbox">
						<div class="postbox-header"><h2><?php esc_html_e( '送信内容', 'shed-form' ); ?></h2></div>
						<div class="inside">
							<table class="widefat striped">
								<thead>
									<tr>
										<th style="width: 30%;"><?php esc_html_e( '項目名', 'shed-form' ); ?></th>
										<th><?php esc_html_e( '値', 'shed-form' ); ?></th>
									</tr>
								</thead>
								<tbody>
									<?php foreach ( $fields as $f ) :
										$display_val = $f['field_value'];
										if ( ( $f['field_type'] ?? '' ) === 'consent' && $display_val === '1' ) {
											$display_val = __( '同意する', 'shed-form' );
										}
									?>
									<tr>
										<td><strong><?php echo esc_html( $f['field_label'] ); ?></strong></td>
										<td><?php echo nl2br( esc_html( $display_val ) ); ?></td>
									</tr>
									<?php endforeach; ?>
								</tbody>
							</table>
						</div>
					</div>

					<?php
					// 添付ファイル
					$sub_files = $wpdb->get_results( // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching
						$wpdb->prepare(
							"SELECT * FROM {$wpdb->prefix}shedform_submission_files WHERE submission_id = %d ORDER BY id ASC",
							$sub_id
						)
					);
					if ( ! empty( $sub_files ) ) : ?>
					<div class="postbox">
						<div class="postbox-header"><h2><?php esc_html_e( '添付ファイル', 'shed-form' ); ?></h2></div>
						<div class="inside">
							<?php foreach ( $sub_files as $sf ) :
								$dl_url = wp_nonce_url(
									admin_url( sprintf( 'admin-ajax.php?action=shedform_download_file&file_id=%d', $sf->id ) ),
									'shedform_admin_nonce',
									'nonce'
								);
							?>
							<div style="margin-bottom:6px;">
								<a href="<?php echo esc_url( $dl_url ); ?>" class="shedform-serial-link">
									&#128206; <?php echo esc_html( $sf->original_name ); ?>
								</a>
								<span style="color:#666;font-size:12px;">
									（<?php echo esc_html( size_format( $sf->file_size ) ); ?>）
								</span>
							</div>
							<?php endforeach; ?>
						</div>
					</div>
					<?php endif; ?>

					<!-- メモ -->
					<div class="postbox">
						<div class="postbox-header"><h2><?php esc_html_e( '対応メモ', 'shed-form' ); ?></h2></div>
						<div class="inside">
							<div id="shedform-memo-list">
								<?php if ( ! empty( $memos ) ) : ?>
									<?php foreach ( $memos as $m ) :
										$memo_user = get_userdata( (int) $m['created_by'] );
										$memo_name = $memo_user ? $memo_user->display_name : __( '不明', 'shed-form' );
									?>
									<div class="shedform-memo-item" style="border-bottom: 1px solid #ddd; padding: 10px 0;">
										<div style="color: #666; font-size: 12px; margin-bottom: 4px;">
											<?php echo esc_html( $memo_name ); ?> - <?php echo esc_html( $m['created_at'] ); ?>
										</div>
										<div><?php echo nl2br( esc_html( $m['memo'] ) ); ?></div>
									</div>
									<?php endforeach; ?>
								<?php else : ?>
									<p id="shedform-no-memos"><?php esc_html_e( 'メモはありません。', 'shed-form' ); ?></p>
								<?php endif; ?>
							</div>

							<div style="margin-top: 15px;">
								<textarea id="shedform-memo-text" rows="3" style="width: 100%;" placeholder="<?php esc_attr_e( 'メモを入力...', 'shed-form' ); ?>"></textarea>
								<button type="button" id="shedform-add-memo-btn" class="button button-primary" data-submission-id="<?php echo esc_attr( $sub_id ); ?>"><?php esc_html_e( 'メモを追加', 'shed-form' ); ?></button>
								<span id="shedform-memo-msg" style="margin-left: 10px;"></span>
							</div>
						</div>
					</div>
				</div>
			</div>
		</div>
	</div>
	<?php
	return;
}

// List view
// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- read-only list filter parameters, protected by current_user_can check in calling page
$filter_form_id = absint( $_GET['form_id'] ?? 0 );
$filter_status  = isset( $_GET['status'] ) && $_GET['status'] !== '' ? absint( $_GET['status'] ) : null; // phpcs:ignore WordPress.Security.NonceVerification.Recommended,WordPress.Security.ValidatedSanitizedInput.MissingUnslash,WordPress.Security.ValidatedSanitizedInput.InputNotSanitized
$filter_keyword = sanitize_text_field( wp_unslash( $_GET['keyword'] ?? '' ) ); // phpcs:ignore WordPress.Security.NonceVerification.Recommended
$filter_from    = sanitize_text_field( wp_unslash( $_GET['date_from'] ?? '' ) ); // phpcs:ignore WordPress.Security.NonceVerification.Recommended
$filter_to      = sanitize_text_field( wp_unslash( $_GET['date_to'] ?? '' ) ); // phpcs:ignore WordPress.Security.NonceVerification.Recommended
$paged          = max( 1, absint( $_GET['paged'] ?? 1 ) ); // phpcs:ignore WordPress.Security.NonceVerification.Recommended
$per_page       = 20;
$offset         = ( $paged - 1 ) * $per_page;

// Build WHERE
$where  = array( '1=1' );
$params = array();

if ( $filter_form_id > 0 ) {
	$where[]  = 's.form_id = %d';
	$params[] = $filter_form_id;
}

if ( null !== $filter_status ) {
	$where[]  = 's.status = %d';
	$params[] = $filter_status;
}

if ( '' !== $filter_from ) {
	$where[]  = 's.created_at >= %s';
	$params[] = $filter_from . ' 00:00:00';
}

if ( '' !== $filter_to ) {
	$where[]  = 's.created_at <= %s';
	$params[] = $filter_to . ' 23:59:59';
}

// キーワード検索: SQL JOINで実現（ページネーションと整合性を保つ）
$join_sql = '';
if ( '' !== $filter_keyword ) {
	$join_sql  = " INNER JOIN {$table_sub_fields} sf ON s.id = sf.submission_id";
	$keyword_like = '%' . $wpdb->esc_like( $filter_keyword ) . '%';
	$kw_cond  = shedform_filter_keyword_condition(
		array(
			'sql'    => '(sf.field_value LIKE %s OR s.serial_number LIKE %s)',
			'params' => array( $keyword_like, $keyword_like ),
		),
		$filter_keyword,
		'list'
	);
	$where[]  = $kw_cond['sql'];
	foreach ( $kw_cond['params'] as $kw_param ) {
		$params[] = $kw_param;
	}
}

$where_sql = implode( ' AND ', $where );
$distinct  = '' !== $filter_keyword ? 'DISTINCT' : '';

// Count total
if ( ! empty( $params ) ) {
	$total = (int) $wpdb->get_var( // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching,PluginCheck.Security.DirectDB.UnescapedDBParameter
		$wpdb->prepare( "SELECT COUNT({$distinct} s.id) FROM {$table_sub} s{$join_sql} WHERE {$where_sql}", ...$params ) // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared,WordPress.DB.PreparedSQLPlaceholders.UnfinishedPrepare -- $distinct is 'DISTINCT' or '', $table_sub/$join_sql/$where_sql use wpdb->prefix and placeholders
	);
} else {
	$total = (int) $wpdb->get_var( "SELECT COUNT(s.id) FROM {$table_sub} s WHERE {$where_sql}" ); // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared,WordPress.DB.PreparedSQL.InterpolatedNotPrepared,WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching,PluginCheck.Security.DirectDB.UnescapedDBParameter -- no user input when $params is empty
}

// Get submissions
$limit_params = array_merge( $params, array( $offset, $per_page ) );
$submissions = $wpdb->get_results( // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching,PluginCheck.Security.DirectDB.UnescapedDBParameter
	$wpdb->prepare( // phpcs:ignore WordPress.DB.PreparedSQLPlaceholders.ReplacementsWrongNumber -- spread operator with dynamic placeholder count
		"SELECT {$distinct} s.* FROM {$table_sub} s{$join_sql} WHERE {$where_sql} ORDER BY s.created_at DESC LIMIT %d, %d", // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- $distinct is 'DISTINCT' or '', table/join/where use safe prefixed names
		...$limit_params // phpcs:ignore WordPress.DB.PreparedSQLPlaceholders.ReplacementsWrongNumber -- spread operator with dynamic placeholder count
	),
	ARRAY_A
);

// Get forms for filter dropdown
$forms = $wpdb->get_results( "SELECT id, title FROM {$table_forms} ORDER BY id ASC", ARRAY_A ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching,WordPress.DB.PreparedSQL.InterpolatedNotPrepared,PluginCheck.Security.DirectDB.UnescapedDBParameter -- static query, $table_forms uses wpdb->prefix

// Get form titles for display
$form_titles = array();
foreach ( $forms as $f ) {
	$form_titles[ (int) $f['id'] ] = $f['title'];
}

$total_pages = (int) ceil( $total / $per_page );

// CSV export URL
$csv_url = add_query_arg( array(
	'action'    => 'shedform_export_csv',
	'form_id'   => $filter_form_id,
	'status'    => null !== $filter_status ? $filter_status : '',
	'keyword'   => $filter_keyword,
	'date_from' => $filter_from,
	'date_to'   => $filter_to,
	'_wpnonce'  => wp_create_nonce( 'shedform_export_csv' ),
), admin_url( 'admin-post.php' ) );
?>
<div class="wrap">
	<h1 class="wp-heading-inline"><?php esc_html_e( '送信履歴', 'shed-form' ); ?></h1>
	<a href="<?php echo esc_url( $csv_url ); ?>" class="page-title-action"><?php esc_html_e( 'CSV出力', 'shed-form' ); ?></a>
	<?php
	// 「全件削除」の対象は、絞り込み（ステータス・キーワード・期間）に関係なく、対象のフォームの全件（フォームを選んでいなければ、全フォーム）。確認文に、その範囲を出す。
	$shedform_scope_total = $filter_form_id > 0
		? (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM {$table_sub} WHERE form_id = %d", $filter_form_id ) ) // phpcs:ignore PluginCheck.Security.DirectDB.UnescapedDBParameter,WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching,WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- $table_sub is $wpdb->prefix plus a fixed name
		: (int) $wpdb->get_var( "SELECT COUNT(*) FROM {$table_sub}" ); // phpcs:ignore PluginCheck.Security.DirectDB.UnescapedDBParameter,WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching,WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- $table_sub is $wpdb->prefix plus a fixed name
	$shedform_scope_form  = $filter_form_id > 0 ? Shedform_Form_Manager::get( $filter_form_id ) : null;
	$shedform_scope_label = $shedform_scope_form ? (string) $shedform_scope_form['title'] : __( 'すべてのフォーム', 'shed-form' );
	?>
	<button type="button" id="shedform-delete-all-btn"
		class="page-title-action"
		style="color:#b32d2e; cursor:pointer; background:none; border:1px solid #b32d2e; border-radius:3px;"
		data-form-id="<?php echo esc_attr( $filter_form_id ); ?>"
		data-total="<?php echo esc_attr( $total ); ?>"
		data-scope-total="<?php echo esc_attr( $shedform_scope_total ); ?>"
		data-scope-label="<?php echo esc_attr( $shedform_scope_label ); ?>">
		<?php esc_html_e( '全件削除', 'shed-form' ); ?>
	</button>
	<hr class="wp-header-end">

	<!-- Status Tabs -->
	<?php
	$tab_counts = array();
	if ( $filter_form_id > 0 ) {
		$count_rows = $wpdb->get_results( // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching,PluginCheck.Security.DirectDB.UnescapedDBParameter
			$wpdb->prepare( "SELECT status, COUNT(*) as cnt FROM {$table_sub} s WHERE form_id = %d GROUP BY status", $filter_form_id ), // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- $table_sub uses wpdb->prefix
			ARRAY_A
		);
	} else {
		$count_rows = $wpdb->get_results( "SELECT status, COUNT(*) as cnt FROM {$table_sub} s GROUP BY status", ARRAY_A ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared,WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching,PluginCheck.Security.DirectDB.UnescapedDBParameter -- static query, $table_sub uses wpdb->prefix
	}
	foreach ( $count_rows as $cr ) {
		$tab_counts[ (int) $cr['status'] ] = (int) $cr['cnt'];
	}
	$tab_total = array_sum( $tab_counts );

	$tabs = array(
		''   => __( 'すべて', 'shed-form' ) . ' (' . $tab_total . ')',
		'0'  => __( '未読', 'shed-form' ) . ' (' . ( $tab_counts[0] ?? 0 ) . ')',
		'1'  => __( '既読', 'shed-form' ) . ' (' . ( $tab_counts[1] ?? 0 ) . ')',
		'2'  => __( '対応済み', 'shed-form' ) . ' (' . ( $tab_counts[2] ?? 0 ) . ')',
		'9'  => __( '保留', 'shed-form' ) . ' (' . ( $tab_counts[9] ?? 0 ) . ')',
		'10' => __( 'ブロック', 'shed-form' ) . ' (' . ( $tab_counts[10] ?? 0 ) . ')',
	);
	$current_tab = null !== $filter_status ? (string) $filter_status : '';
	?>
	<ul class="subsubsub">
		<?php $i = 0; foreach ( $tabs as $tab_val => $tab_label ) : $i++; ?>
			<li>
				<a href="<?php echo esc_url( add_query_arg( array( 'page' => 'shedform-submissions', 'status' => $tab_val, 'form_id' => $filter_form_id ?: '' ), admin_url( 'admin.php' ) ) ); ?>"
				   class="<?php echo (string) $current_tab === (string) $tab_val ? 'current' : ''; ?>">
					<?php echo esc_html( $tab_label ); ?>
				</a><?php echo $i < count( $tabs ) ? ' |' : ''; ?>
			</li>
		<?php endforeach; ?>
	</ul>
	<br class="clear">

	<!-- Filters -->
	<form method="get" action="">
		<input type="hidden" name="page" value="shedform-submissions">
		<div class="tablenav top">
			<div class="alignleft actions">
				<select name="form_id">
					<option value=""><?php esc_html_e( '全てのフォーム', 'shed-form' ); ?></option>
					<?php foreach ( $forms as $f ) : ?>
						<option value="<?php echo esc_attr( $f['id'] ); ?>" <?php selected( $filter_form_id, (int) $f['id'] ); ?>><?php echo esc_html( $f['title'] ); ?></option>
					<?php endforeach; ?>
				</select>

				<select name="status">
					<option value=""><?php esc_html_e( '全てのステータス', 'shed-form' ); ?></option>
					<?php foreach ( $status_labels as $val => $label ) : ?>
						<option value="<?php echo esc_attr( $val ); ?>" <?php selected( $filter_status, $val, null !== $filter_status ); ?>><?php echo esc_html( $label ); ?></option>
					<?php endforeach; ?>
				</select>

				<input type="text" name="keyword" value="<?php echo esc_attr( $filter_keyword ); ?>" placeholder="<?php esc_attr_e( 'キーワード', 'shed-form' ); ?>" style="width: 150px;">

				<input type="date" name="date_from" value="<?php echo esc_attr( $filter_from ); ?>" placeholder="<?php esc_attr_e( '開始日', 'shed-form' ); ?>">
				<span>-</span>
				<input type="date" name="date_to" value="<?php echo esc_attr( $filter_to ); ?>" placeholder="<?php esc_attr_e( '終了日', 'shed-form' ); ?>">

				<input type="submit" class="button" value="<?php esc_attr_e( '絞り込み', 'shed-form' ); ?>">
			</div>
			<div class="tablenav-pages">
				<?php /* translators: %s: formatted number of submissions */ ?>
				<span class="displaying-num"><?php printf( esc_html__( '%s 件', 'shed-form' ), number_format_i18n( $total ) ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- number_format_i18n() returns safe numeric string ?></span>
				<?php if ( $total_pages > 1 ) : ?>
					<?php
					$page_links = paginate_links( array(
						'base'      => add_query_arg( 'paged', '%#%' ),
						'format'    => '',
						'prev_text' => '&laquo;',
						'next_text' => '&raquo;',
						'total'     => $total_pages,
						'current'   => $paged,
					) );
					if ( $page_links ) {
						echo wp_kses_post( $page_links );
					}
					?>
				<?php endif; ?>
			</div>
		</div>
	</form>

	<!-- Table -->
	<table class="wp-list-table widefat fixed striped">
		<thead>
			<tr>
				<th style="width: 60px;"><?php esc_html_e( 'ID', 'shed-form' ); ?></th>
				<th><?php esc_html_e( '受付番号', 'shed-form' ); ?></th>
				<th><?php esc_html_e( 'フォーム名', 'shed-form' ); ?></th>
				<th><?php esc_html_e( '送信日時', 'shed-form' ); ?></th>
				<th style="width: 80px;"><?php esc_html_e( 'スコア', 'shed-form' ); ?></th>
				<th style="width: 120px;"><?php esc_html_e( 'ステータス', 'shed-form' ); ?></th>
				<th style="width: 120px;"><?php esc_html_e( '操作', 'shed-form' ); ?></th>
			</tr>
		</thead>
		<tbody>
			<?php if ( empty( $submissions ) ) : ?>
				<tr>
					<td colspan="7"><?php esc_html_e( '送信データがありません。', 'shed-form' ); ?></td>
				</tr>
			<?php else : ?>
				<?php foreach ( $submissions as $sub ) :
					$sid        = (int) $sub['id'];
					$sub_status = (int) $sub['status'];
					$detail_url = wp_nonce_url(
						admin_url( 'admin.php?page=shedform-submissions&action=view&id=' . $sid ),
						'shedform_view_' . $sid
					);
					$fid        = (int) $sub['form_id'];
					$ftitle     = $form_titles[ $fid ] ?? __( '(削除済み)', 'shed-form' );
				?>
				<tr<?php echo 0 === $sub_status ? ' style="font-weight: bold;"' : ''; ?>>
					<td><?php echo esc_html( $sid ); ?></td>
					<td><?php
					if ( ! empty( $sub['serial_number'] ) ) {
						$detail_url = wp_nonce_url(
							admin_url( sprintf( 'admin.php?page=shedform-submissions&action=view&id=%d', $sid ) ),
							'shedform_view_' . $sid
						);
						printf(
							'<a href="%s" class="shedform-serial-link">%s</a>',
							esc_url( $detail_url ),
							esc_html( $sub['serial_number'] )
						);
					} else {
						echo '—';
					}
				?></td>
					<td><?php echo esc_html( $ftitle ); ?></td>
					<td><?php echo esc_html( $sub['created_at'] ); ?></td>
					<td><?php echo (int) $sub['spam_score'] > 0 ? esc_html( $sub['spam_score'] ) : '-'; ?></td>
					<td>
						<span class="<?php echo esc_attr( $status_classes[ $sub_status ] ?? '' ); ?>">
							<?php echo esc_html( $status_labels[ $sub_status ] ?? $sub_status ); ?>
						</span>
					</td>
					<td>
						<a href="<?php echo esc_url( $detail_url ); ?>" class="button button-small"><?php esc_html_e( '詳細', 'shed-form' ); ?></a>
						<button type="button" class="button button-small button-link-delete shedform-delete-submission-btn" data-submission-id="<?php echo esc_attr( $sid ); ?>"><?php esc_html_e( '削除', 'shed-form' ); ?></button>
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
			$page_links = paginate_links( array(
				'base'      => add_query_arg( 'paged', '%#%' ),
				'format'    => '',
				'prev_text' => '&laquo;',
				'next_text' => '&raquo;',
				'total'     => $total_pages,
				'current'   => $paged,
			) );
			if ( $page_links ) {
				echo wp_kses_post( $page_links );
			}
			?>
		</div>
	</div>
	<?php endif; ?>
</div>
