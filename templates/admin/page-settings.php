<?php
/**
 * Admin template: Global plugin settings page.
 *
 * @var string|null $notice Save notice.
 */
defined( 'ABSPATH' ) || exit;
// phpcs:disable WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedVariableFound -- template file included from admin callback; variables are scoped to this view
?>
<div class="wrap">
	<h1><?php esc_html_e( '設定', 'shed-form' ); ?></h1>

	<?php if ( ! empty( $notice ) ) : ?>
		<div class="notice notice-success is-dismissible">
			<p><?php echo esc_html( $notice ); ?></p>
		</div>
	<?php endif; ?>

	<form method="post" action="">
		<?php wp_nonce_field( 'shedform_global_settings', 'shedform_nonce' ); ?>

		<table class="form-table">
			<tr>
				<th><label for="shedform-default-from-name"><?php esc_html_e( 'デフォルト差出人名', 'shed-form' ); ?></label></th>
				<td><input type="text" id="shedform-default-from-name" name="shedform_default_from_name" value="<?php echo esc_attr( get_option( 'shedform_default_from_name', '' ) ); ?>" class="regular-text"></td>
			</tr>
			<tr>
				<th><label for="shedform-default-from-email"><?php esc_html_e( 'デフォルト差出人メール', 'shed-form' ); ?></label></th>
				<td><input type="email" id="shedform-default-from-email" name="shedform_default_from_email" value="<?php echo esc_attr( get_option( 'shedform_default_from_email', '' ) ); ?>" class="regular-text"></td>
			</tr>
		</table>

		<h2><?php esc_html_e( 'メール送信履歴の保持期間', 'shed-form' ); ?></h2>
		<table class="form-table">
			<tr>
				<th><label for="shedform-mail-log-retention-days"><?php esc_html_e( '保持期間', 'shed-form' ); ?></label></th>
				<td>
					<input type="number" id="shedform-mail-log-retention-days" name="shedform_mail_log_retention_days" min="0" max="<?php echo esc_attr( SHEDFORM_RETENTION_MAX_DAYS ); ?>" step="1" class="small-text" value="<?php echo esc_attr( (string) ( (int) get_option( 'shedform_mail_log_retention_days', 0 ) ) ); ?>" data-shedform-retention="mail"> <?php esc_html_e( '日', 'shed-form' ); ?>
					<p class="description"><?php esc_html_e( '0（または空）は、無期限（既定）。日数を指定すると、それより古いメール送信履歴を、1 日 1 回の定期処理で自動削除します。削除したデータは、元に戻せません。', 'shed-form' ); ?></p>
					<p class="description shedform-retention-note" style="color:#b32d2e;"></p>
				</td>
			</tr>
		</table>

		<h2><?php esc_html_e( 'クレジット表示', 'shed-form' ); ?></h2>
		<table class="form-table">
			<tr>
				<th><?php esc_html_e( 'Powered by WP Shed', 'shed-form' ); ?></th>
				<td>
					<label>
						<input type="checkbox" name="shedform_show_credit" value="1" <?php checked( get_option( 'shedform_show_credit', '0' ), '1' ); ?>>
						<?php esc_html_e( 'フォーム下部に「Powered by WP Shed」を表示する', 'shed-form' ); ?>
					</label>
					<p class="description"><?php esc_html_e( 'デフォルトは非表示です。表示したい場合はチェックしてください。', 'shed-form' ); ?></p>
				</td>
			</tr>
		</table>

		<h2><?php esc_html_e( 'Cloudflare Turnstile', 'shed-form' ); ?></h2>

		<?php if ( function_exists( 'shedturn_is_configured' ) ) : ?>
			<?php if ( shedturn_is_configured() ) : ?>
				<div class="notice notice-success inline" style="max-width: 800px;">
					<p>
						<?php esc_html_e( 'Shed Turnstile が有効です。Turnstile キーは設定済みです。', 'shed-form' ); ?>
						<a href="<?php echo esc_url( admin_url( 'options-general.php?page=shedturn-settings' ) ); ?>">
							<?php esc_html_e( 'Turnstile 設定を変更する', 'shed-form' ); ?>
						</a>
					</p>
				</div>
			<?php else : ?>
				<div class="notice notice-warning inline" style="max-width: 800px;">
					<p>
						<?php esc_html_e( 'Shed Turnstile が有効ですが、キーが未設定です。', 'shed-form' ); ?>
						<a href="<?php echo esc_url( admin_url( 'options-general.php?page=shedturn-settings' ) ); ?>">
							<?php esc_html_e( 'Turnstile 設定を行う', 'shed-form' ); ?>
						</a>
					</p>
				</div>
			<?php endif; ?>
		<?php else : ?>
			<div class="notice notice-error inline" style="max-width: 800px;">
				<p>
					<?php esc_html_e( 'Turnstile を利用するには「Shed Turnstile」プラグインを有効化してください。', 'shed-form' ); ?>
				</p>
			</div>
		<?php endif; ?>

		<p class="description" style="max-width: 800px;">
			<?php
			printf(
				/* translators: %s: form list link */
				esc_html__( '各フォームの Turnstile ON/OFF は %s の「基本設定」タブで切り替えできます。', 'shed-form' ),
				'<a href="' . esc_url( admin_url( 'admin.php?page=shedform-forms' ) ) . '">' . esc_html__( 'フォーム一覧', 'shed-form' ) . '</a>'
			);
			?>
		</p>

		<?php submit_button(); ?>
	</form>

	<hr>

	<h2><?php esc_html_e( 'AJAX 接続テスト', 'shed-form' ); ?></h2>

	<p class="description" style="max-width:800px; margin-bottom:12px;">
		<?php esc_html_e( 'フォーム送信・確認画面遷移が動作しない場合に、WordPress の AJAX 通信（admin-ajax.php）が正常に到達できるかを確認するためのツールです。', 'shed-form' ); ?>
	</p>

	<p style="margin-bottom:16px;">
		<button type="button" class="button" id="shedform-ajax-test-btn">
			<?php esc_html_e( 'AJAX 接続テスト', 'shed-form' ); ?>
		</button>
		<span id="shedform-ajax-test-result" style="margin-left:8px; font-size:13px;"></span>
	</p>

	<table class="widefat" style="max-width:800px;">
		<thead>
			<tr>
				<th><?php esc_html_e( '結果', 'shed-form' ); ?></th>
				<th><?php esc_html_e( '意味', 'shed-form' ); ?></th>
				<th><?php esc_html_e( '確認箇所', 'shed-form' ); ?></th>
			</tr>
		</thead>
		<tbody>
			<tr>
				<td><strong style="color:#008a00;">✅ AJAX 通信 OK</strong></td>
				<td><?php esc_html_e( '正常に通信できています。', 'shed-form' ); ?></td>
				<td><?php esc_html_e( '対応不要。', 'shed-form' ); ?></td>
			</tr>
			<tr>
				<td><strong style="color:#d63638;">❌ タイムアウト</strong></td>
				<td><?php esc_html_e( '8 秒以内に admin-ajax.php から応答がありませんでした。サーバーへのリクエストは届いているが処理に時間がかかりすぎている状態です。', 'shed-form' ); ?></td>
				<td>
					<ul style="margin:0; list-style:disc; padding-left:1.5em;">
						<li><?php esc_html_e( 'WAF（Web アプリケーションファイアウォール）が admin-ajax.php へのアクセスを遅延・制限していないか確認してください。', 'shed-form' ); ?></li>
						<li><?php esc_html_e( 'セキュリティプラグイン（Wordfence・SiteGuard など）が AJAX リクエストをブロックしていないか確認してください。', 'shed-form' ); ?></li>
						<li><?php esc_html_e( 'サーバーの PHP 処理時間制限（max_execution_time）が極端に短く設定されていないか確認してください。', 'shed-form' ); ?></li>
					</ul>
				</td>
			</tr>
			<tr>
				<td><strong style="color:#d63638;">❌ HTTP 403 / 404 / 503 などのエラー</strong></td>
				<td><?php esc_html_e( 'admin-ajax.php へのリクエストがサーバーまたはセキュリティ設定によって拒否されています。', 'shed-form' ); ?></td>
				<td>
					<ul style="margin:0; list-style:disc; padding-left:1.5em;">
						<li><?php esc_html_e( '403 の場合: .htaccess またはサーバーの WAF・IP 制限が admin-ajax.php へのアクセスをブロックしています。ホスティング会社のセキュリティ設定を確認してください。', 'shed-form' ); ?></li>
						<li><?php esc_html_e( '404 の場合: WordPress のパーマリンク設定をリセット（設定 → パーマリンク → 変更を保存）してください。', 'shed-form' ); ?></li>
						<li><?php esc_html_e( '503 の場合: サーバーが高負荷またはメンテナンス中です。時間をおいて再試行してください。', 'shed-form' ); ?></li>
					</ul>
				</td>
			</tr>
			<tr>
				<td><strong style="color:#d63638;">❌ 通信エラー</strong></td>
				<td><?php esc_html_e( 'ブラウザから admin-ajax.php に対してリクエスト自体が送れなかった状態です。', 'shed-form' ); ?></td>
				<td>
					<ul style="margin:0; list-style:disc; padding-left:1.5em;">
						<li><?php esc_html_e( 'ブラウザの拡張機能（広告ブロッカーなど）が AJAX 通信を妨害していないか確認してください。', 'shed-form' ); ?></li>
						<li><?php esc_html_e( 'HTTPS サイトで HTTP の admin-ajax.php を呼び出している場合（混在コンテンツエラー）、WordPress の「サイトアドレス」設定が https:// になっているか確認してください。', 'shed-form' ); ?></li>
						<li><?php esc_html_e( 'ブラウザのコンソール（F12 → コンソールタブ）にエラーメッセージが表示されている場合は、その内容をもとに調査してください。', 'shed-form' ); ?></li>
					</ul>
				</td>
			</tr>
		</tbody>
	</table>
</div>
