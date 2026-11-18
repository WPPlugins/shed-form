<?php
/**
 * Admin template: Form list page.
 *
 * @var array $forms Array of form data arrays (id, title, status, created_at, updated_at).
 */
defined( 'ABSPATH' ) || exit;
global $wpdb;
// phpcs:disable WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedVariableFound -- template file included from admin callback; variables are scoped to this view
?>
<div class="wrap">
	<h1 class="wp-heading-inline"><?php esc_html_e( 'フォーム一覧', 'shed-form' ); ?></h1>

	<button type="button" class="page-title-action" id="shedform-new-form-btn"><?php esc_html_e( '新規作成', 'shed-form' ); ?></button>

	<form method="post" action="" style="display:inline;">
		<?php wp_nonce_field( 'shedform_admin_nonce', 'shedform_nonce' ); ?>
		<input type="hidden" name="shedform_action" value="create_sample_dl">
		<button type="submit" class="page-title-action">
			<?php esc_html_e( 'サンプル登録', 'shed-form' ); ?>
		</button>
	</form>

	<hr class="wp-header-end">

	<!-- Inline new form (hidden by default) -->
	<div id="shedform-new-form-wrap" style="display:none; margin: 15px 0; padding: 15px; background: #fff; border: 1px solid #ccd0d4;">
		<form method="post" action="">
			<?php wp_nonce_field( 'shedform_admin_nonce', 'shedform_nonce' ); ?>
			<input type="hidden" name="shedform_action" value="create_form">
			<label>
				<?php esc_html_e( 'フォームタイトル', 'shed-form' ); ?>:
				<input type="text" name="form_title" value="" class="regular-text" required>
			</label>
			<button type="submit" class="button button-primary"><?php esc_html_e( '作成', 'shed-form' ); ?></button>
			<button type="button" class="button" id="shedform-new-form-cancel"><?php esc_html_e( 'キャンセル', 'shed-form' ); ?></button>
		</form>
	</div>

	<!-- Form list table -->
	<table class="wp-list-table widefat fixed striped">
		<thead>
			<tr>
				<th scope="col"><?php esc_html_e( 'タイトル', 'shed-form' ); ?></th>
				<th scope="col"><?php esc_html_e( 'ショートコード', 'shed-form' ); ?></th>
				<th scope="col"><?php esc_html_e( 'ステータス', 'shed-form' ); ?></th>
				<th scope="col"><?php esc_html_e( '更新日', 'shed-form' ); ?></th>
			</tr>
		</thead>
		<tbody>
			<?php if ( empty( $forms ) ) : ?>
				<tr>
					<td colspan="4"><?php esc_html_e( 'フォームがありません。', 'shed-form' ); ?></td>
				</tr>
			<?php else : ?>
				<?php foreach ( $forms as $form ) : ?>
				<tr>
					<td>
						<strong>
							<a href="<?php echo esc_url( admin_url( 'admin.php?page=shedform-forms&action=edit&form_id=' . (int) $form['id'] ) ); ?>">
								<?php echo esc_html( $form['title'] ); ?>
							</a>
						</strong>
						<div class="row-actions">
							<span class="edit">
								<a href="<?php echo esc_url( admin_url( 'admin.php?page=shedform-forms&action=edit&form_id=' . (int) $form['id'] ) ); ?>">
									<?php esc_html_e( '編集', 'shed-form' ); ?>
								</a> |
							</span>
							<span class="duplicate">
								<a href="<?php echo esc_url( wp_nonce_url( admin_url( 'admin.php?page=shedform-forms&action=duplicate&form_id=' . (int) $form['id'] ), 'shedform_duplicate_form_' . (int) $form['id'] ) ); ?>">
									<?php esc_html_e( '複製', 'shed-form' ); ?>
								</a> |
							</span>
							<span class="trash">
								<a href="<?php echo esc_url( wp_nonce_url( admin_url( 'admin.php?page=shedform-forms&action=delete&form_id=' . (int) $form['id'] ), 'shedform_delete_form_' . (int) $form['id'] ) ); ?>"
								   class="shedform-delete-form"
								   data-submissions="<?php echo esc_attr( (string) (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM {$wpdb->prefix}shedform_submissions WHERE form_id = %d", (int) $form['id'] ) ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching,WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- table name is $wpdb->prefix plus a fixed name ?>"
								   style="color:#b32d2e;">
									<?php esc_html_e( '削除', 'shed-form' ); ?>
								</a>
							</span>
						</div>
					</td>
					<td><code>[shedform_form id="<?php echo esc_attr( (int) $form['id'] ); ?>"]</code></td>
					<td>
						<?php
						$f_status  = (int) $form['status'];
						$f_expiry  = ( $form['expiry_enabled'] ?? '0' ) === '1';
						$f_start   = $form['expiry_start'] ?? '';
						$f_end     = $form['expiry_end'] ?? '';
						$f_now     = current_time( 'Y-m-d\TH:i' );

						if ( $f_status !== 1 ) :
						?>
							<span class="shedform-status-badge shedform-status-disabled"><?php esc_html_e( '無効', 'shed-form' ); ?></span>
						<?php elseif ( $f_expiry ) :
							if ( ! empty( $f_start ) && $f_now < $f_start ) : ?>
								<span class="shedform-status-badge shedform-status-before"><?php esc_html_e( '受付前', 'shed-form' ); ?></span>
								<br><small><?php echo esc_html( $f_start ); ?> 〜</small>
							<?php elseif ( ! empty( $f_end ) && $f_now > $f_end ) : ?>
								<span class="shedform-status-badge shedform-status-closed"><?php esc_html_e( '受付終了', 'shed-form' ); ?></span>
								<br><small>〜 <?php echo esc_html( $f_end ); ?></small>
							<?php else : ?>
								<span class="shedform-status-badge shedform-status-active"><?php esc_html_e( '受付中', 'shed-form' ); ?></span>
								<?php if ( ! empty( $f_end ) ) : ?>
									<br><small>〜 <?php echo esc_html( $f_end ); ?></small>
								<?php endif; ?>
							<?php endif; ?>
						<?php else : ?>
							<span class="shedform-status-badge shedform-status-active"><?php esc_html_e( '有効', 'shed-form' ); ?></span>
						<?php endif; ?>
					</td>
					<td><?php echo esc_html( $form['updated_at'] ); ?></td>
				</tr>
				<?php endforeach; ?>
			<?php endif; ?>
		</tbody>
	</table>
</div>
