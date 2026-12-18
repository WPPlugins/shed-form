<?php
/**
 * Admin template: Form edit page with tabbed interface.
 *
 * @var array  $form        Form data array.
 * @var int    $form_id     Form ID.
 * @var array  $fields      Array of field data arrays.
 * @var array  $rows        Array of row data arrays.
 * @var array  $settings    Associative array of form settings.
 * @var string $active_tab  Active tab slug (fields, mail, settings).
 * @var array  $field_types Associative array of field type value => label.
 */
defined( 'ABSPATH' ) || exit;
// phpcs:disable WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedVariableFound -- template file included from admin callback; variables are scoped to this view

// Group fields by row_id.
$fields_by_row = array();
foreach ( $fields as $field ) {
	$rid = (int) ( $field['row_id'] ?? 0 );
	$fields_by_row[ $rid ][] = $field;
}

// Column config map for select options.
$column_options = array(
	'full'        => '1列（100%）',
	'half'        => '2列（50%/50%）',
	'third'       => '3列（33%/33%/33%）',
	'quarter'     => '4列（25%x4）',
	'two-one'     => '2列（66%/33%）',
	'one-two'     => '2列（33%/66%）',
	'one-one-two' => '3列（25%/25%/50%）',
	'three-one'   => '2列（75%/25%）',
	'one-three'   => '2列（25%/75%）',
);

// Column count map.
$column_counts = array(
	'full' => 1, 'half' => 2, 'third' => 3, 'quarter' => 4,
	'two-one' => 2, 'one-two' => 2, 'one-one-two' => 3,
	'three-one' => 2, 'one-three' => 2,
);
?>
<div class="wrap">
	<h1 class="shedform-edit-heading">
		<?php
		echo wp_kses(
			sprintf(
				/* translators: %s: form title */
				esc_html__( 'フォーム編集: %s', 'shed-form' ),
				'<span id="shedform-title-display" class="shedform-title-display">' . esc_html( $form['title'] ) . '</span>'
			),
			array( 'span' => array( 'id' => true, 'class' => true ) )
		);
		?>
		<button type="button" class="button button-small shedform-title-edit-btn" id="shedform-title-edit-btn" aria-controls="shedform-title-editor" aria-expanded="false">
			<?php esc_html_e( 'タイトルを編集', 'shed-form' ); ?>
		</button>
		<span id="shedform-title-status" class="shedform-title-status" role="status" aria-live="polite"></span>
	</h1>

	<div id="shedform-title-editor" class="shedform-title-editor" hidden>
		<label for="shedform-title-input"><?php esc_html_e( 'フォームタイトル', 'shed-form' ); ?></label>
		<input type="text" id="shedform-title-input" class="regular-text" maxlength="200" value="<?php echo esc_attr( $form['title'] ); ?>" data-saved="<?php echo esc_attr( $form['title'] ); ?>">
		<button type="button" class="button button-primary" id="shedform-title-save-btn"><?php esc_html_e( 'タイトルを保存', 'shed-form' ); ?></button>
		<button type="button" class="button" id="shedform-title-cancel-btn"><?php esc_html_e( 'キャンセル', 'shed-form' ); ?></button>
	</div>

	<?php if ( isset( $_GET['duplicated'] ) && '1' === $_GET['duplicated'] ) : // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- display-only notice ?>
	<div class="notice notice-success is-dismissible">
		<p><?php esc_html_e( 'フォームを複製しました。ステータスは「非公開」に設定されています。', 'shed-form' ); ?></p>
	</div>
	<?php endif; ?>

	<p style="margin:4px 0 12px;">
		<code id="shedform-edit-shortcode">[shedform_form id="<?php echo esc_attr( (int) $form_id ); ?>"]</code>
		<button type="button" class="button button-small" id="shedform-copy-shortcode-btn"
			data-shortcode="[shedform_form id=&quot;<?php echo esc_attr( (int) $form_id ); ?>&quot;]">
			<?php esc_html_e( 'コピー', 'shed-form' ); ?>
		</button>
		<span id="shedform-copy-shortcode-msg" style="display:none; margin-left:6px; color:#46b450;">
			<?php esc_html_e( 'コピーしました', 'shed-form' ); ?>
		</span>
	</p>

	<nav class="nav-tab-wrapper">
		<a href="<?php echo esc_url( admin_url( 'admin.php?page=shedform-forms&action=edit&form_id=' . (int) $form_id . '&tab=fields' ) ); ?>"
		   class="nav-tab <?php echo 'fields' === $active_tab ? esc_attr( 'nav-tab-active' ) : ''; ?>">
			<?php esc_html_e( 'フィールド設定', 'shed-form' ); ?>
		</a>
		<a href="<?php echo esc_url( admin_url( 'admin.php?page=shedform-forms&action=edit&form_id=' . (int) $form_id . '&tab=mail' ) ); ?>"
		   class="nav-tab <?php echo 'mail' === $active_tab ? esc_attr( 'nav-tab-active' ) : ''; ?>">
			<?php esc_html_e( 'メール設定', 'shed-form' ); ?>
		</a>
		<a href="<?php echo esc_url( admin_url( 'admin.php?page=shedform-forms&action=edit&form_id=' . (int) $form_id . '&tab=notify' ) ); ?>"
		   class="nav-tab <?php echo 'notify' === $active_tab ? esc_attr( 'nav-tab-active' ) : ''; ?>">
			<?php esc_html_e( '通知', 'shed-form' ); ?>
		</a>
		<a href="<?php echo esc_url( admin_url( 'admin.php?page=shedform-forms&action=edit&form_id=' . (int) $form_id . '&tab=settings' ) ); ?>"
		   class="nav-tab <?php echo 'settings' === $active_tab ? esc_attr( 'nav-tab-active' ) : ''; ?>">
			<?php esc_html_e( '基本設定', 'shed-form' ); ?>
		</a>
		<a href="<?php echo esc_url( admin_url( 'admin.php?page=shedform-forms&action=edit&form_id=' . (int) $form_id . '&tab=security' ) ); ?>"
		   class="nav-tab <?php echo 'security' === $active_tab ? esc_attr( 'nav-tab-active' ) : ''; ?>">
			<?php esc_html_e( 'セキュリティ', 'shed-form' ); ?>
		</a>
		<a href="<?php echo esc_url( admin_url( 'admin.php?page=shedform-forms&action=edit&form_id=' . (int) $form_id . '&tab=errors' ) ); ?>"
		   class="nav-tab <?php echo 'errors' === $active_tab ? esc_attr( 'nav-tab-active' ) : ''; ?>">
			<?php esc_html_e( 'エラー文言', 'shed-form' ); ?>
		</a>
		<?php
		/**
		 * フォーム編集画面のタブ（<a class="nav-tab">）を、拡張が足せる。
		 *
		 * @param int    $form_id    フォームID
		 * @param string $active_tab 表示中のタブ
		 */
		do_action( 'shedform_admin_tabs', (int) $form_id, $active_tab );
		?>
	</nav>

	<input type="hidden" id="shedform-form-id" value="<?php echo esc_attr( (int) $form_id ); ?>">

	<div class="shedform-edit-page">
	<div class="shedform-edit-settings">

	<?php if ( 'fields' === $active_tab ) : ?>
	<!-- ==============================
	     Tab: フィールド設定（行ベースビルダー）
	     ============================== -->
	<div class="shedform-tab-content" id="shedform-tab-fields">
		<?php shedform_render_turnstile_gap_notice( (int) $form_id ); ?>
		<?php shedform_render_input_limit_notice( (int) $form_id, $fields ); ?>
		<?php shedform_render_field_type_notice( (int) $form_id, $fields ); ?>
		<?php shedform_render_rule_notice( (int) $form_id, $fields ); ?>
		<!-- レイアウト設定（フィールドタブ内） -->
		<div class="shedform-layout-bar">
			<label for="shedform-layout-style"><?php esc_html_e( 'レイアウト', 'shed-form' ); ?></label>
			<select id="shedform-layout-style" name="layout_style">
				<option value="table" <?php selected( $settings['layout_style'] ?? 'dl', 'table' ); ?>><?php esc_html_e( 'テーブル型', 'shed-form' ); ?></option>
				<option value="stacked" <?php selected( $settings['layout_style'] ?? 'dl', 'stacked' ); ?>><?php esc_html_e( 'スタック型', 'shed-form' ); ?></option>
				<option value="inline" <?php selected( $settings['layout_style'] ?? 'dl', 'inline' ); ?>><?php esc_html_e( 'インライン型', 'shed-form' ); ?></option>
				<option value="dl" <?php selected( $settings['layout_style'] ?? 'dl', 'dl' ); ?>><?php esc_html_e( 'DL型', 'shed-form' ); ?></option>
			</select>
			<label for="shedform-label-width" class="shedform-layout-bar-label-width"><?php esc_html_e( 'ラベル幅', 'shed-form' ); ?></label>
			<input type="text" id="shedform-label-width" name="label_width" value="<?php echo esc_attr( $settings['label_width'] ?? '30%' ); ?>" class="small-text shedform-layout-bar-label-width">
			<?php
			$mw_raw = $settings['form_max_width'] ?? '';
			if ( '' === $mw_raw ) {
				$mw_num  = '100';
				$mw_unit = '%';
				$mw_raw  = '100%';
			} elseif ( 'none' === $mw_raw ) {
				$mw_num  = '';
				$mw_unit = 'none';
			} else {
				preg_match( '/^(\d+(?:\.\d+)?)(px|%|em|rem|vw)$/', $mw_raw, $mw_m );
				$mw_num  = $mw_m[1] ?? '800';
				$mw_unit = $mw_m[2] ?? 'px';
			}
			?>
			<label><?php esc_html_e( '最大幅', 'shed-form' ); ?></label>
			<input type="number" id="shedform-form-max-width-num" value="<?php echo esc_attr( $mw_num ); ?>" class="small-text" min="0" style="width:60px;"<?php echo 'none' === $mw_unit ? ' disabled' : ''; ?>>
			<select id="shedform-form-max-width-unit" style="width:auto; min-width:0;">
				<option value="px"  <?php selected( $mw_unit, 'px' ); ?>>px</option>
				<option value="%"   <?php selected( $mw_unit, '%' ); ?>>%</option>
				<option value="em"  <?php selected( $mw_unit, 'em' ); ?>>em</option>
				<option value="rem" <?php selected( $mw_unit, 'rem' ); ?>>rem</option>
				<option value="vw"  <?php selected( $mw_unit, 'vw' ); ?>>vw</option>
				<option value="none" <?php selected( $mw_unit, 'none' ); ?>>none</option>
			</select>
			<input type="hidden" id="shedform-form-max-width" name="form_max_width" value="<?php echo esc_attr( $mw_raw ); ?>">
			<?php
			// カラー設定・カスタムCSS を hidden で埋め込む（プレビュー用 shedform_collect_form_state で参照）
			foreach ( array( 'color_label_bg', 'color_label_text', 'color_border', 'color_required_bg', 'color_required_text', 'color_optional_bg', 'color_optional_text' ) as $shedform_ck ) :
				echo '<input type="hidden" class="shedform-color-value" name="' . esc_attr( $shedform_ck ) . '" value="' . esc_attr( $settings[ $shedform_ck ] ?? '' ) . '">';
			endforeach;
			echo '<input type="hidden" id="shedform-custom-css" value="' . esc_attr( $settings['custom_css'] ?? '' ) . '">';
			?>
			<button type="button" class="button shedform-save-layout-btn" title="<?php esc_attr_e( 'レイアウトスタイル・ラベル幅・最大幅の設定を保存します', 'shed-form' ); ?>"><?php esc_html_e( 'レイアウト保存', 'shed-form' ); ?></button>
			<span class="shedform-layout-saved-msg" style="display:none; color:#00a32a; font-size:13px;"><?php esc_html_e( '保存しました', 'shed-form' ); ?></span>
		</div>

		<p class="description" style="margin-bottom:12px;"><?php esc_html_e( '※ レイアウト設定の変更は「レイアウト保存」が必要です。行・フィールドの追加・編集・削除は自動保存されます。', 'shed-form' ); ?></p>
		<div id="shedform-row-list">
			<?php if ( empty( $rows ) ) : ?>
				<p><?php esc_html_e( '行がありません。「行を追加」ボタンで追加してください。', 'shed-form' ); ?></p>
			<?php else : ?>
				<?php foreach ( $rows as $row ) :
					$row_id     = (int) $row['id'];
					$columns    = $row['columns'] ?? 'full';
					$col_count  = $column_counts[ $columns ] ?? 1;
					$row_fields = $fields_by_row[ $row_id ] ?? array();
				?>
				<div class="shedform-row-item" data-row-id="<?php echo esc_attr( $row_id ); ?>">
					<div class="shedform-row-header">
						<span class="shedform-row-handle">&equiv;</span>
						<?php /* translators: %d: row number */ ?>
						<span class="shedform-row-title"><?php printf( esc_html__( '行 %d', 'shed-form' ), absint( $row['sort_order'] ) + 1 ); ?></span>
						<input type="text" class="shedform-row-label-input" data-row-id="<?php echo esc_attr( $row_id ); ?>" value="<?php echo esc_attr( $row['row_label'] ?? '' ); ?>" placeholder="<?php esc_attr_e( '行ラベル（空欄＝フィールドラベル使用）', 'shed-form' ); ?>" style="width:220px;">
						<select class="shedform-row-columns-select" data-row-id="<?php echo esc_attr( $row_id ); ?>">
							<?php foreach ( $column_options as $val => $lbl ) : ?>
								<option value="<?php echo esc_attr( $val ); ?>" <?php selected( $columns, $val ); ?>>
									<?php echo esc_html( $lbl ); ?>
								</option>
							<?php endforeach; ?>
						</select>
						<button type="button" class="button button-small shedform-delete-row" data-row-id="<?php echo esc_attr( $row_id ); ?>">
							<?php esc_html_e( '削除', 'shed-form' ); ?>
						</button>
					</div>
					<div class="shedform-row-cells shedform-cols shedform-cols-<?php echo esc_attr( $columns ); ?>">
						<?php for ( $ci = 0; $ci < $col_count; $ci++ ) :
							// Find field for this cell.
							$cell_field = null;
							foreach ( $row_fields as $rf ) {
								if ( (int) ( $rf['col_index'] ?? 0 ) === $ci ) {
									$cell_field = $rf;
									break;
								}
							}
						?>
						<div class="shedform-cell" data-col-index="<?php echo esc_attr( $ci ); ?>">
							<?php if ( $cell_field ) : ?>
								<div class="shedform-field-item" data-field-id="<?php echo esc_attr( (int) $cell_field['id'] ); ?>">
									<span class="shedform-field-label"><?php echo esc_html( $cell_field['label'] ); ?></span>
									<span class="shedform-field-type-badge"><?php echo esc_html( $field_types[ $cell_field['field_type'] ] ?? $cell_field['field_type'] ); ?></span>
									<?php if ( ! empty( $cell_field['required'] ) ) : ?>
										<span class="shedform-field-required-badge"><?php esc_html_e( '必須', 'shed-form' ); ?></span>
									<?php endif; ?>
									<span class="shedform-field-actions">
										<button type="button" class="button button-small shedform-edit-field" data-field="<?php echo esc_attr( wp_json_encode( $cell_field ) ); ?>">
											<?php esc_html_e( '編集', 'shed-form' ); ?>
										</button>
										<button type="button" class="button button-small shedform-delete-field" data-field-id="<?php echo esc_attr( (int) $cell_field['id'] ); ?>">
											<?php esc_html_e( '削除', 'shed-form' ); ?>
										</button>
									</span>
								</div>
							<?php else : ?>
								<button type="button" class="button shedform-add-field-to-cell" data-row-id="<?php echo esc_attr( $row_id ); ?>" data-col-index="<?php echo esc_attr( $ci ); ?>">
									+ <?php esc_html_e( 'フィールド追加', 'shed-form' ); ?>
								</button>
							<?php endif; ?>
						</div>
						<?php endfor; ?>
					</div>
				</div>
				<?php endforeach; ?>
			<?php endif; ?>
		</div>

		<p>
			<button type="button" class="button button-primary" id="shedform-add-row-btn">
				<?php esc_html_e( '行を追加', 'shed-form' ); ?>
			</button>
		</p>
	</div>

	<!-- Field modal -->
	<div id="shedform-field-modal" class="shedform-modal" style="display:none;">
		<div class="shedform-modal-content">
			<div class="shedform-modal-header">
				<h2><?php esc_html_e( 'フィールド設定', 'shed-form' ); ?></h2>
				<button type="button" class="shedform-modal-close">&times;</button>
			</div>
			<div class="shedform-modal-body">
				<input type="hidden" id="shedform-modal-field-id" value="0">
				<input type="hidden" id="shedform-modal-form-id" value="<?php echo esc_attr( (int) $form_id ); ?>">
				<input type="hidden" id="shedform-modal-row-id" value="0">
				<input type="hidden" id="shedform-modal-col-index" value="0">

				<table class="form-table">
					<tr>
						<th><label for="shedform-modal-field-type"><?php esc_html_e( 'フィールドタイプ', 'shed-form' ); ?></label></th>
						<td>
							<select id="shedform-modal-field-type">
								<?php foreach ( $field_types as $value => $label ) : ?>
									<option value="<?php echo esc_attr( $value ); ?>"><?php echo esc_html( $label ); ?></option>
								<?php endforeach; ?>
							</select>
						</td>
					</tr>
					<tr>
						<th><label for="shedform-modal-label"><?php esc_html_e( 'ラベル', 'shed-form' ); ?></label></th>
						<td><input type="text" id="shedform-modal-label" class="regular-text"></td>
					</tr>
					<tr>
						<th><label for="shedform-modal-field-key"><?php esc_html_e( 'フィールドキー', 'shed-form' ); ?></label></th>
						<td>
							<input type="text" id="shedform-modal-field-key" class="regular-text">
							<p class="description"><?php esc_html_e( '空欄の場合は自動生成されます。', 'shed-form' ); ?></p>
						</td>
					</tr>
					<tr class="shedform-modal-row-placeholder">
						<th><label for="shedform-modal-placeholder"><?php esc_html_e( 'プレースホルダー', 'shed-form' ); ?></label></th>
						<td><input type="text" id="shedform-modal-placeholder" class="regular-text"></td>
					</tr>
					<tr>
						<th><label for="shedform-modal-description"><?php esc_html_e( '補足説明', 'shed-form' ); ?></label></th>
						<td>
							<textarea id="shedform-modal-description" rows="3" class="large-text" placeholder="<?php esc_attr_e( '入力欄の下に表示する補足テキスト（省略可）', 'shed-form' ); ?>"></textarea>
						</td>
					</tr>
					<tr>
						<th><?php esc_html_e( '必須', 'shed-form' ); ?></th>
						<td>
							<label><input type="checkbox" id="shedform-modal-required"> <?php esc_html_e( '必須項目にする', 'shed-form' ); ?></label>
						</td>
					</tr>
					<tr class="shedform-modal-row-options" style="display:none;">
						<th><label for="shedform-modal-options"><?php esc_html_e( '選択肢', 'shed-form' ); ?></label></th>
						<td>
							<textarea id="shedform-modal-options" rows="5" class="large-text" placeholder="<?php echo esc_attr( "ラベル|値\nラベル|値" ); ?>"></textarea>
							<p class="description"><?php esc_html_e( '1行ごとに「ラベル|値」の形式で入力してください。', 'shed-form' ); ?></p>
						</td>
					</tr>
					<tr class="shedform-modal-row-default-value" style="display:none;">
						<th><label for="shedform-modal-default-value"><?php esc_html_e( '初期値', 'shed-form' ); ?></label></th>
						<td>
							<input type="text" id="shedform-modal-default-value" class="regular-text">
							<p class="description shedform-dynamic-var-hint" style="display:none; margin-top:8px; line-height:1.8; font-size:11px;">
								<strong><?php esc_html_e( '利用可能な変数:', 'shed-form' ); ?></strong><br>
								<code>{url_param:xxx}</code> <?php esc_html_e( 'URLパラメータ（例: ?campaign=summer）', 'shed-form' ); ?><br>
								<code>{page_title}</code> <?php esc_html_e( '現在のページタイトル', 'shed-form' ); ?><br>
								<code>{page_url}</code> <?php esc_html_e( '現在のページのURL', 'shed-form' ); ?><br>
								<code>{referrer}</code> <?php esc_html_e( '遷移元のURL', 'shed-form' ); ?><br>
								<code>{today}</code> <?php esc_html_e( '今日の日付（YYYY-MM-DD）', 'shed-form' ); ?>
							</p>
						</td>
					</tr>
					<tr class="shedform-modal-row-url-param" style="display:none;">
						<th><label for="shedform-modal-url-param"><?php esc_html_e( 'URLパラメーター', 'shed-form' ); ?></label></th>
						<td>
							<input type="text" id="shedform-modal-url-param" class="regular-text" placeholder="type" maxlength="64" pattern="[A-Za-z0-9_\-]*">
							<p class="description" style="margin-top:6px;"><?php esc_html_e( 'このパラメーター名（例: ?type=…）で、初期値を選択済みにします。英数字・ハイフン・アンダースコアのみ。', 'shed-form' ); ?></p>
							<input type="text" id="shedform-modal-url-param-allow" class="regular-text" style="margin-top:8px;" placeholder="a,b,c">
							<p class="description" style="margin-top:6px;"><?php esc_html_e( '許可する値（カンマ区切り）。許可にない値は無視します。空の場合、選択肢のある項目は選択肢の値だけを許可します。テキスト・隠し項目は、空だと任意の値を受け付けるため、許可する値の指定をおすすめします。', 'shed-form' ); ?></p>
						</td>
					</tr>
					<tr class="shedform-modal-row-validation">
						<th><?php esc_html_e( 'バリデーション', 'shed-form' ); ?></th>
						<td>
							<div id="shedform-validation-rules"></div>
							<button type="button" class="button button-small" id="shedform-add-rule-btn">+ <?php esc_html_e( 'ルールを追加', 'shed-form' ); ?></button>
							<p class="description" style="margin-top:8px;"><?php esc_html_e( 'エラー文言が空の場合はフォーム共通設定のデフォルト文言を使用します。', 'shed-form' ); ?></p>
						</td>
					</tr>
					<tr class="shedform-modal-row-consent" style="display:none;">
						<th><label for="shedform-modal-consent-text"><?php esc_html_e( '同意テキスト', 'shed-form' ); ?></label></th>
						<td>
							<input type="text" id="shedform-modal-consent-text" class="regular-text" value="<?php esc_attr_e( '個人情報の取り扱いについて同意します。', 'shed-form' ); ?>">
							<p class="description"><?php esc_html_e( 'チェックボックス横に表示するテキスト', 'shed-form' ); ?></p>
						</td>
					</tr>
					<tr class="shedform-modal-row-consent" style="display:none;">
						<th><label for="shedform-modal-consent-link-text"><?php esc_html_e( 'リンクテキスト', 'shed-form' ); ?></label></th>
						<td>
							<input type="text" id="shedform-modal-consent-link-text" class="regular-text" placeholder="<?php esc_attr_e( '例：プライバシーポリシー', 'shed-form' ); ?>">
							<p class="description"><?php esc_html_e( '同意テキストの前にリンクとして表示（空欄でリンクなし）', 'shed-form' ); ?></p>
						</td>
					</tr>
					<tr class="shedform-modal-row-consent" style="display:none;">
						<th><label for="shedform-modal-consent-link-url"><?php esc_html_e( 'リンクURL', 'shed-form' ); ?></label></th>
						<td><input type="url" id="shedform-modal-consent-link-url" class="regular-text" placeholder="https://example.com/privacy/"></td>
					</tr>
					<tr class="shedform-modal-row-consent" style="display:none;">
						<th><label for="shedform-modal-consent-link-target"><?php esc_html_e( 'リンクの開き方', 'shed-form' ); ?></label></th>
						<td>
							<select id="shedform-modal-consent-link-target">
								<option value="_blank"><?php esc_html_e( '新しいタブ', 'shed-form' ); ?></option>
								<option value="_self"><?php esc_html_e( '同じタブ', 'shed-form' ); ?></option>
							</select>
						</td>
					</tr>
					<tr class="shedform-modal-row-consent" style="display:none;">
						<th><?php esc_html_e( 'スクロール強制読了', 'shed-form' ); ?></th>
						<td>
							<label><input type="checkbox" id="shedform-modal-consent-scroll-required"> <?php esc_html_e( '有効にする', 'shed-form' ); ?></label>
							<p class="description"><?php esc_html_e( '規約全文を最後までスクロールするまでチェックできなくなります', 'shed-form' ); ?></p>
						</td>
					</tr>
					<tr class="shedform-modal-row-consent" style="display:none;">
						<th><label for="shedform-modal-consent-scroll-content"><?php esc_html_e( '規約全文', 'shed-form' ); ?></label></th>
						<td>
							<textarea id="shedform-modal-consent-scroll-content" rows="6" class="large-text" placeholder="<?php esc_attr_e( 'スクロールボックスに表示する規約全文', 'shed-form' ); ?>"></textarea>
						</td>
					</tr>
					<tr class="shedform-modal-row-zipcode-target" style="display:none;">
						<th><label for="shedform-modal-zipcode-target"><?php esc_html_e( '郵便番号→住所自動入力', 'shed-form' ); ?></label></th>
						<td>
							<label><input type="checkbox" id="shedform-modal-zipcode-enabled"> <?php esc_html_e( '有効にする', 'shed-form' ); ?></label>
							<div id="shedform-modal-zipcode-targets-wrap" style="display:none; margin-top:8px;">
								<table class="widefat" style="max-width:400px;">
									<tr>
										<th style="padding:4px 8px;"><?php esc_html_e( '都道府県', 'shed-form' ); ?></th>
										<td style="padding:4px 8px;"><input type="text" id="shedform-modal-zipcode-pref" class="regular-text" placeholder="<?php esc_attr_e( 'フィールドキー（例：shedform_prefecture）', 'shed-form' ); ?>"></td>
									</tr>
									<tr>
										<th style="padding:4px 8px;"><?php esc_html_e( '市区町村', 'shed-form' ); ?></th>
										<td style="padding:4px 8px;"><input type="text" id="shedform-modal-zipcode-city" class="regular-text" placeholder="<?php esc_attr_e( 'フィールドキー（例：shedform_address1）', 'shed-form' ); ?>"></td>
									</tr>
								</table>
								<p class="description"><?php esc_html_e( '郵便番号入力時に自動入力するフィールドキーを指定します。', 'shed-form' ); ?></p>
							</div>
						</td>
					</tr>
					<tr class="shedform-modal-row-file-settings" style="display:none;">
						<th><?php esc_html_e( 'ファイル設定', 'shed-form' ); ?></th>
						<td>
							<table class="widefat" style="max-width:400px;">
								<tr>
									<th style="padding:4px 8px;"><label for="shedform-modal-file-max-size"><?php esc_html_e( '最大ファイルサイズ (MB)', 'shed-form' ); ?></label></th>
									<td style="padding:4px 8px;"><input type="number" id="shedform-modal-file-max-size" min="1" max="50" value="5" style="width:80px;"></td>
								</tr>
								<tr>
									<th style="padding:4px 8px;"><label for="shedform-modal-file-allowed-ext"><?php esc_html_e( '許可する拡張子', 'shed-form' ); ?></label></th>
									<td style="padding:4px 8px;"><input type="text" id="shedform-modal-file-allowed-ext" class="regular-text" value="pdf,jpg,jpeg,png,zip" placeholder="pdf,jpg,jpeg,png,zip"><p class="description"><?php echo esc_html( sprintf( /* translators: %s: blocked extensions */ __( '安全のため、次の形式は指定しても受け付けません: %s', 'shed-form' ), implode( ', ', shedform_blocked_upload_extensions() ) ) ); ?></p></td>
								</tr>
								<tr>
									<th style="padding:4px 8px;"><label for="shedform-modal-file-max-files"><?php esc_html_e( '最大ファイル数', 'shed-form' ); ?></label></th>
									<td style="padding:4px 8px;"><input type="number" id="shedform-modal-file-max-files" min="1" max="10" value="3" style="width:80px;"></td>
								</tr>
								<tr>
									<th style="padding:4px 8px;"><label for="shedform-modal-file-zip-encrypted"><?php esc_html_e( 'パスワード付き ZIP', 'shed-form' ); ?></label></th>
									<td style="padding:4px 8px;"><label><input type="checkbox" id="shedform-modal-file-zip-encrypted" checked> <?php esc_html_e( '受け付ける', 'shed-form' ); ?></label><p class="description"><?php esc_html_e( 'パスワード付き ZIP は、ファイル名の一覧だけを検査でき、中身は検査できません。', 'shed-form' ); ?></p></td>
								</tr>
							</table>
						</td>
					</tr>
					<tr class="shedform-modal-row-condition" style="display:none;">
						<th><label for="shedform-modal-condition-default"><?php esc_html_e( '条件分岐（対象）', 'shed-form' ); ?></label></th>
						<td>
							<select id="shedform-modal-condition-default">
								<option value=""><?php esc_html_e( 'なし（常に表示）', 'shed-form' ); ?></option>
								<option value="hidden"><?php esc_html_e( '初期状態で非表示', 'shed-form' ); ?></option>
							</select>
							<p class="description" style="margin-top:6px;"><?php esc_html_e( 'このフィールドが他のフィールドの条件によって表示/非表示される場合に設定します。', 'shed-form' ); ?></p>
						</td>
					</tr>
					<tr class="shedform-modal-row-condition shedform-modal-row-conditions-trigger" style="display:none;">
						<th><?php esc_html_e( '条件分岐（トリガー）', 'shed-form' ); ?></th>
						<td>
							<div id="shedform-conditions-list"></div>
							<button type="button" class="button button-small" id="shedform-add-condition-btn">+ <?php esc_html_e( '条件を追加', 'shed-form' ); ?></button>
							<p class="description" style="margin-top:6px;"><?php esc_html_e( 'このフィールドの値に応じて他のフィールドを表示/非表示にします（select / radio / checkbox のみ）。', 'shed-form' ); ?></p>
						</td>
					</tr>
				</table>
				<?php
				/**
				 * フィールドのモーダルの末尾に、拡張が項目を足せる。
				 *
				 * @param int $form_id フォームID
				 */
				do_action( 'shedform_admin_field_modal_after', (int) $form_id );
				?>
			</div>
			<div class="shedform-modal-footer">
				<button type="button" class="button button-primary" id="shedform-modal-save"><?php esc_html_e( '保存', 'shed-form' ); ?></button>
				<button type="button" class="button shedform-modal-close"><?php esc_html_e( 'キャンセル', 'shed-form' ); ?></button>
			</div>
		</div>
	</div>

	<?php elseif ( 'mail' === $active_tab ) : ?>
	<!-- ==============================
	     Tab: メール設定
	     ============================== -->
	<div class="shedform-tab-content" id="shedform-tab-mail">
		<p style="margin-bottom:12px;">
			<button type="button" class="button button-primary shedform-save-mail-btn"><?php esc_html_e( '保存', 'shed-form' ); ?></button>
			<span class="shedform-save-result-msg"></span>
		</p>
		<div id="shedform-mail-message" class="notice" style="display:none;"></div>

		<!-- 管理者通知 -->
		<div class="postbox">
			<div class="postbox-header">
				<div class="shedform-mail-section-header">
					<h2><?php esc_html_e( '管理者通知', 'shed-form' ); ?></h2>
					<label class="shedform-toggle">
						<input type="hidden" name="admin_mail_enabled" value="0">
						<input
							type="checkbox"
							name="admin_mail_enabled"
							value="1"
							id="shedform_admin_mail_enabled"
							<?php checked( $settings['admin_mail_enabled'] ?? '1', '1' ); ?>
						>
						<span class="shedform-toggle-label"><?php esc_html_e( '送信する', 'shed-form' ); ?></span>
					</label>
				</div>
			</div>
			<div class="inside shedform-mail-section-body" id="shedform_admin_mail_body">
				<table class="form-table">
					<tr>
						<th><label for="shedform-admin-email-to"><?php esc_html_e( '送信先（To）', 'shed-form' ); ?></label></th>
						<td><input type="text" id="shedform-admin-email-to" name="admin_email_to" value="<?php echo esc_attr( $settings['admin_email_to'] ?? '' ); ?>" class="regular-text"><p class="description"><?php esc_html_e( '複数の宛先は、カンマ（,）で区切って入力できます。', 'shed-form' ); ?></p></td>
					</tr>
					<tr>
						<th><label for="shedform-admin-email-cc"><?php esc_html_e( 'CC', 'shed-form' ); ?></label></th>
						<td><input type="text" id="shedform-admin-email-cc" name="admin_email_cc" value="<?php echo esc_attr( $settings['admin_email_cc'] ?? '' ); ?>" class="regular-text" placeholder="<?php esc_attr_e( 'カンマ区切りで複数指定', 'shed-form' ); ?>"></td>
					</tr>
					<tr>
						<th><label for="shedform-admin-email-bcc"><?php esc_html_e( 'BCC', 'shed-form' ); ?></label></th>
						<td><input type="text" id="shedform-admin-email-bcc" name="admin_email_bcc" value="<?php echo esc_attr( $settings['admin_email_bcc'] ?? '' ); ?>" class="regular-text" placeholder="<?php esc_attr_e( 'カンマ区切りで複数指定', 'shed-form' ); ?>"></td>
					</tr>
					<tr>
						<th><label for="shedform-admin-email-reply-to"><?php esc_html_e( 'Reply-To', 'shed-form' ); ?></label></th>
						<td><input type="text" id="shedform-admin-email-reply-to" name="admin_email_reply_to" value="<?php echo esc_attr( $settings['admin_email_reply_to'] ?? '' ); ?>" class="regular-text" placeholder="<?php esc_attr_e( '空欄＝送信者のメールアドレス', 'shed-form' ); ?>"></td>
					</tr>
					<tr>
						<th><label for="shedform-admin-email-from-name"><?php esc_html_e( '差出人名', 'shed-form' ); ?></label></th>
						<td><input type="text" id="shedform-admin-email-from-name" name="admin_email_from_name" value="<?php echo esc_attr( $settings['admin_email_from_name'] ?? '' ); ?>" class="regular-text"></td>
					</tr>
					<tr>
						<th><label for="shedform-admin-email-from-email"><?php esc_html_e( '差出人メールアドレス', 'shed-form' ); ?></label></th>
						<td>
							<input type="text" id="shedform-admin-email-from-email" name="admin_email_from_email" value="<?php echo esc_attr( $settings['admin_email_from_email'] ?? '' ); ?>" class="regular-text">
							<p class="description"><?php esc_html_e( '初期値: noreply@{domain}', 'shed-form' ); ?></p>
						</td>
					</tr>
					<tr>
						<th><label for="shedform-admin-email-subject"><?php esc_html_e( '件名', 'shed-form' ); ?></label></th>
						<td><input type="text" id="shedform-admin-email-subject" name="admin_email_subject" value="<?php echo esc_attr( $settings['admin_email_subject'] ?? '' ); ?>" class="large-text"></td>
					</tr>
					<tr>
						<th><label for="shedform-admin-email-body"><?php esc_html_e( '本文', 'shed-form' ); ?></label></th>
						<td><textarea id="shedform-admin-email-body" name="admin_email_body" rows="10" class="large-text"><?php echo esc_textarea( $settings['admin_email_body'] ?? '' ); ?></textarea></td>
					</tr>
				</table>
			</div>
		</div>

		<!-- 自動返信 -->
		<div class="postbox">
			<div class="postbox-header">
				<div class="shedform-mail-section-header">
					<h2><?php esc_html_e( '自動返信', 'shed-form' ); ?></h2>
					<label class="shedform-toggle">
						<input type="hidden" name="reply_mail_enabled" value="0">
						<input
							type="checkbox"
							name="reply_mail_enabled"
							value="1"
							id="shedform_reply_mail_enabled"
							<?php checked( $settings['reply_mail_enabled'] ?? '1', '1' ); ?>
						>
						<span class="shedform-toggle-label"><?php esc_html_e( '送信する', 'shed-form' ); ?></span>
					</label>
				</div>
			</div>
			<div class="inside shedform-mail-section-body" id="shedform_reply_mail_body">
				<table class="form-table">
					<tr>
						<th><label for="shedform-reply-email-to"><?php esc_html_e( '送信先（To）', 'shed-form' ); ?></label></th>
						<td><input type="text" id="shedform-reply-email-to" name="reply_email_to" value="<?php echo esc_attr( $settings['reply_email_to'] ?? '' ); ?>" class="regular-text" placeholder="<?php esc_attr_e( '例: {shedform_email}', 'shed-form' ); ?>">
						<p class="description"><?php esc_html_e( 'テンプレート変数でメールフィールドを指定してください', 'shed-form' ); ?></p></td>
					</tr>
					<tr>
						<th><label for="shedform-reply-email-cc"><?php esc_html_e( 'CC', 'shed-form' ); ?></label></th>
						<td><input type="text" id="shedform-reply-email-cc" name="reply_email_cc" value="<?php echo esc_attr( $settings['reply_email_cc'] ?? '' ); ?>" class="regular-text" placeholder="<?php esc_attr_e( 'カンマ区切りで複数指定', 'shed-form' ); ?>"></td>
					</tr>
					<tr>
						<th><label for="shedform-reply-email-bcc"><?php esc_html_e( 'BCC', 'shed-form' ); ?></label></th>
						<td><input type="text" id="shedform-reply-email-bcc" name="reply_email_bcc" value="<?php echo esc_attr( $settings['reply_email_bcc'] ?? '' ); ?>" class="regular-text" placeholder="<?php esc_attr_e( 'カンマ区切りで複数指定', 'shed-form' ); ?>"></td>
					</tr>
					<tr>
						<th><label for="shedform-reply-email-reply-to"><?php esc_html_e( 'Reply-To', 'shed-form' ); ?></label></th>
						<td><input type="text" id="shedform-reply-email-reply-to" name="reply_email_reply_to" value="<?php echo esc_attr( $settings['reply_email_reply_to'] ?? '' ); ?>" class="regular-text" placeholder="<?php esc_attr_e( '空欄＝差出人メールアドレス', 'shed-form' ); ?>"></td>
					</tr>
					<tr>
						<th><label for="shedform-reply-email-subject"><?php esc_html_e( '件名', 'shed-form' ); ?></label></th>
						<td><input type="text" id="shedform-reply-email-subject" name="reply_email_subject" value="<?php echo esc_attr( $settings['reply_email_subject'] ?? '' ); ?>" class="large-text"></td>
					</tr>
					<tr>
						<th><label for="shedform-reply-email-body"><?php esc_html_e( '本文', 'shed-form' ); ?></label></th>
						<td><textarea id="shedform-reply-email-body" name="reply_email_body" rows="10" class="large-text"><?php echo esc_textarea( $settings['reply_email_body'] ?? '' ); ?></textarea></td>
					</tr>
				</table>
			</div>
		</div>

		<p class="description">
			<?php esc_html_e( '利用可能なテンプレート変数:', 'shed-form' ); ?>
			<code>{site_name}</code>, <code>{site_url}</code>, <code>{domain}</code>, <code>{date}</code>, <code>{serial}</code>, <code>{all_fields}</code>, <code>{shedform_name}</code>, <code>{shedform_email}</code>
		</p>

		<p>
			<button type="button" class="button button-primary shedform-save-mail-btn"><?php esc_html_e( '保存', 'shed-form' ); ?></button>
			<span class="shedform-save-result-msg"></span>
		</p>
	</div>

	<?php elseif ( 'notify' === $active_tab ) : ?>
	<!-- ==============================
	     Tab: 通知
	     ============================== -->
	<div class="shedform-tab-content" id="shedform-tab-notify">
		<p style="margin-bottom:12px;">
			<button type="button" class="button button-primary shedform-save-mail-btn"><?php esc_html_e( '保存', 'shed-form' ); ?></button>
			<span class="shedform-save-result-msg"></span>
		</p>
		<div id="shedform-mail-message" class="notice" style="display:none;"></div>

		<!-- Google Chat 通知 -->
		<div class="postbox">
			<div class="postbox-header">
				<div class="shedform-mail-section-header">
					<h2><?php esc_html_e( 'Google Chat 通知', 'shed-form' ); ?></h2>
					<label class="shedform-toggle">
						<input type="hidden" name="gchat_enabled" value="0">
						<input
							type="checkbox"
							name="gchat_enabled"
							value="1"
							id="shedform_gchat_enabled"
							<?php checked( $settings['gchat_enabled'] ?? '0', '1' ); ?>
						>
						<span class="shedform-toggle-label"><?php esc_html_e( '送信する', 'shed-form' ); ?></span>
					</label>
				</div>
			</div>
			<div class="inside shedform-mail-section-body" id="shedform_gchat_body_wrap">
				<table class="form-table">
					<tr>
						<th><label for="shedform-gchat-webhook"><?php esc_html_e( 'Webhook URL', 'shed-form' ); ?></label></th>
						<td>
							<input type="url" id="shedform-gchat-webhook" name="gchat_webhook"
								value="<?php echo esc_attr( $settings['gchat_webhook'] ?? '' ); ?>"
								class="large-text"
								placeholder="https://chat.googleapis.com/v1/spaces/.../messages?key=...">
							<p class="description"><?php esc_html_e( 'Google Chat スペースの Incoming Webhook URL を入力してください。', 'shed-form' ); ?></p>
							<p style="margin-top:8px">
								<button type="button" id="shedform-gchat-test-btn" class="button"><?php esc_html_e( 'テスト送信', 'shed-form' ); ?></button>
								<span id="shedform-gchat-test-result" style="margin-left:8px;font-size:13px;"></span>
							</p>
						</td>
					</tr>
					<tr>
						<th><?php esc_html_e( 'スパム通知', 'shed-form' ); ?></th>
						<td>
							<label>
								<input type="hidden" name="gchat_notify_spam" value="0">
								<input type="checkbox" name="gchat_notify_spam" value="1"
									id="shedform_gchat_notify_spam"
									<?php checked( $settings['gchat_notify_spam'] ?? '0', '1' ); ?>>
								<?php esc_html_e( 'スパム（保留）と判定された送信も通知する', 'shed-form' ); ?>
							</label>
						</td>
					</tr>
					<tr>
						<th><label for="shedform-gchat-body"><?php esc_html_e( 'メッセージ本文', 'shed-form' ); ?></label></th>
						<td>
							<textarea id="shedform-gchat-body" name="gchat_body" rows="10" class="large-text"><?php echo esc_textarea( ! empty( $settings['gchat_body'] ) ? $settings['gchat_body'] : shedform_get_default_gchat_body() ); ?></textarea>
							<p class="description"><?php esc_html_e( 'メッセージ本文をカスタマイズできます。', 'shed-form' ); ?></p>
						</td>
					</tr>
				</table>
			</div>
		</div>

		<!-- LINE 通知 -->
		<div class="postbox">
			<div class="postbox-header">
				<div class="shedform-mail-section-header">
					<h2><?php esc_html_e( 'LINE 通知', 'shed-form' ); ?></h2>
					<label class="shedform-toggle">
						<input type="hidden" name="line_enabled" value="0">
						<input
							type="checkbox"
							name="line_enabled"
							value="1"
							id="shedform_line_enabled"
							<?php checked( $settings['line_enabled'] ?? '0', '1' ); ?>
						>
						<span class="shedform-toggle-label"><?php esc_html_e( '送信する', 'shed-form' ); ?></span>
					</label>
				</div>
			</div>
			<div class="inside shedform-mail-section-body" id="shedform_line_body_wrap">
				<div style="background:#f0f6fc;border-left:4px solid #0073aa;padding:10px 14px;margin-bottom:16px;font-size:13px;line-height:1.8;">
					<strong><?php esc_html_e( '初回セットアップ手順', 'shed-form' ); ?></strong><br>
					<?php
					printf(
						/* translators: %s: LINE Developers Console link */
						esc_html__( '① %s にログイン（個人 LINE アカウントでも可）', 'shed-form' ),
						'<a href="https://developers.line.biz/console/" target="_blank" rel="noopener noreferrer">LINE Developers Console</a>'
					);
					?>
					<br>
					<?php esc_html_e( '② プロバイダーを作成 → 「新規チャンネル作成」→「Messaging API」を選択', 'shed-form' ); ?><br>
					<?php esc_html_e( '③ チャンネル作成後、下記の「チャンネルアクセストークン」と「送信先ユーザーID」を取得して入力', 'shed-form' ); ?><br>
					<?php esc_html_e( '④ 「Messaging API 設定」タブの QR コードから Bot を友だち追加', 'shed-form' ); ?><br>
					<?php esc_html_e( '⑤ 「テスト送信」で動作確認', 'shed-form' ); ?>
				</div>
				<table class="form-table">
					<tr>
						<th><label for="shedform-line-channel-token"><?php esc_html_e( 'チャンネルアクセストークン', 'shed-form' ); ?></label></th>
						<td>
							<input type="text" id="shedform-line-channel-token" name="line_channel_token"
								value="<?php echo esc_attr( $settings['line_channel_token'] ?? '' ); ?>"
								class="large-text"
								placeholder="<?php esc_attr_e( 'チャンネルアクセストークン（長期）', 'shed-form' ); ?>">
							<p class="description">
								<?php
								printf(
									/* translators: %s: LINE Developers Console link */
									esc_html__( '%s → プロバイダー → 作成したチャンネル →「Messaging API 設定」タブ → 一番下の「チャンネルアクセストークン（長期）」→「発行」ボタンで取得できます。', 'shed-form' ),
									'<a href="https://developers.line.biz/console/" target="_blank" rel="noopener noreferrer">LINE Developers Console</a>'
								);
								?>
							</p>
						</td>
					</tr>
					<tr>
						<th><label for="shedform-line-user-id"><?php esc_html_e( '送信先ユーザーID', 'shed-form' ); ?></label></th>
						<td>
							<input type="text" id="shedform-line-user-id" name="line_user_id"
								value="<?php echo esc_attr( $settings['line_user_id'] ?? '' ); ?>"
								class="large-text"
								placeholder="Uxxxxxxxxxxxxxxxxxxxxxxxxxxxxxxxx">
							<p class="description">
								<?php esc_html_e( '通知を受け取る自分の LINE ユーザーID を入力してください。', 'shed-form' ); ?><br>
								<?php esc_html_e( '取得方法：LINE Developers Console → チャンネル →「チャンネル基本設定」タブ → 下部の「あなたのユーザーID」（U から始まる文字列）', 'shed-form' ); ?><br>
								<?php esc_html_e( '※ 必ず Bot を友だち追加してからテスト送信してください。「Messaging API 設定」タブの QR コードから追加できます。', 'shed-form' ); ?>
							</p>
							<p style="margin-top:8px">
								<button type="button" id="shedform-line-test-btn" class="button"><?php esc_html_e( 'テスト送信', 'shed-form' ); ?></button>
								<span id="shedform-line-test-result" style="margin-left:8px;font-size:13px;"></span>
							</p>
						</td>
					</tr>
					<tr>
						<th><?php esc_html_e( 'スパム通知', 'shed-form' ); ?></th>
						<td>
							<label>
								<input type="hidden" name="line_notify_spam" value="0">
								<input type="checkbox" name="line_notify_spam" value="1"
									id="shedform_line_notify_spam"
									<?php checked( $settings['line_notify_spam'] ?? '0', '1' ); ?>>
								<?php esc_html_e( 'スパム（保留）と判定された送信も通知する', 'shed-form' ); ?>
							</label>
						</td>
					</tr>
					<tr>
						<th><label for="shedform-line-body"><?php esc_html_e( 'メッセージ本文', 'shed-form' ); ?></label></th>
						<td>
							<textarea id="shedform-line-body" name="line_body" rows="10" class="large-text"><?php echo esc_textarea( ! empty( $settings['line_body'] ) ? $settings['line_body'] : shedform_get_default_line_body() ); ?></textarea>
							<p class="description"><?php esc_html_e( 'メッセージ本文をカスタマイズできます。下部のテンプレート変数が使用できます。', 'shed-form' ); ?></p>
						</td>
					</tr>
				</table>
			</div>
		</div>

		<p class="description">
			<?php esc_html_e( '利用可能なテンプレート変数:', 'shed-form' ); ?>
			<code>{site_name}</code>, <code>{site_url}</code>, <code>{domain}</code>, <code>{date}</code>, <code>{serial}</code>, <code>{all_fields}</code>, <code>{form_name}</code>, <code>{status}</code>, <code>{submission_url}</code>, <code>{spam_score}</code>, <code>{shedform_name}</code>, <code>{shedform_email}</code>
		</p>

		<p>
			<button type="button" class="button button-primary shedform-save-mail-btn"><?php esc_html_e( '保存', 'shed-form' ); ?></button>
			<span class="shedform-save-result-msg"></span>
		</p>
	</div>

	<?php elseif ( 'settings' === $active_tab ) : ?>
	<!-- ==============================
	     Tab: 基本設定
	     ============================== -->
	<div class="shedform-tab-content" id="shedform-tab-settings">
		<p style="margin-bottom:12px;">
			<button type="button" class="button button-primary shedform-save-settings-btn"><?php esc_html_e( '保存', 'shed-form' ); ?></button>
			<span class="shedform-save-result-msg"></span>
		</p>
		<table class="form-table">
			<tr>
				<th><?php esc_html_e( 'フォーム状態', 'shed-form' ); ?></th>
				<td>
					<label>
						<input type="checkbox" id="shedform-form-status" name="form_status" value="1" <?php checked( (int) $form['status'], 1 ); ?>>
						<?php esc_html_e( 'このフォームを有効にする', 'shed-form' ); ?>
					</label>
					<p class="description"><?php esc_html_e( 'チェックを外すとフォームが表示されなくなります。', 'shed-form' ); ?></p>
				</td>
			</tr>
			<tr>
				<th><label for="shedform-form-title"><?php esc_html_e( 'フォームタイトル', 'shed-form' ); ?></label></th>
				<td><input type="text" id="shedform-form-title" name="form_title" value="<?php echo esc_attr( $form['title'] ); ?>" class="regular-text"></td>
			</tr>
			<tr>
				<th><label><?php esc_html_e( 'フォーム説明文', 'shed-form' ); ?></label></th>
				<td>
					<?php wp_editor(
						$settings['form_description'] ?? '',
						'shedform-form-description',
						[
							'textarea_name' => 'form_description',
							'textarea_rows' => 6,
							'media_buttons' => false,
							'teeny'         => true,
							'quicktags'     => true,
						]
					); ?>
					<p class="description">
						<?php esc_html_e( 'フォーム入力画面のみに表示されます。確認画面・完了画面には表示されません。', 'shed-form' ); ?>
					</p>
				</td>
			</tr>
			<tr>
				<th><label><?php esc_html_e( '完了メッセージ', 'shed-form' ); ?></label></th>
				<td>
					<?php wp_editor(
						$settings['complete_message'] ?? '',
						'shedform-complete-message',
						[
							'textarea_name' => 'complete_message',
							'textarea_rows' => 8,
							'media_buttons' => false,
							'teeny'         => true,
							'quicktags'     => true,
						]
					); ?>
					<p class="description"><?php esc_html_e( 'HTMLコードが使用できます。配置やスタイルはHTMLで指定してください。', 'shed-form' ); ?><br>
					<?php esc_html_e( '受付番号が有効な場合、完了メッセージの末尾に自動的に受付番号が表示されます。', 'shed-form' ); ?></p>
				</td>
			</tr>
			<tr>
				<th><label for="shedform-expiry-enabled"><?php esc_html_e( 'フォーム有効期限', 'shed-form' ); ?></label></th>
				<td>
					<label>
						<input type="hidden" name="expiry_enabled" value="0">
						<input type="checkbox" id="shedform-expiry-enabled" name="expiry_enabled" value="1" <?php checked( $settings['expiry_enabled'] ?? '0', '1' ); ?>>
						<?php esc_html_e( '有効期限を設定する', 'shed-form' ); ?>
					</label>
					<div id="shedform-expiry-details" style="margin-top: 12px;<?php echo esc_attr( ( $settings['expiry_enabled'] ?? '0' ) !== '1' ? ' display:none;' : '' ); ?>">
						<table class="form-table" style="margin: 0;">
							<tr>
								<th style="padding: 8px 10px 8px 0; width: 100px;"><label for="shedform-expiry-start"><?php esc_html_e( '開始日時', 'shed-form' ); ?></label></th>
								<td style="padding: 8px 0;">
									<input type="datetime-local" id="shedform-expiry-start" name="expiry_start" value="<?php echo esc_attr( $settings['expiry_start'] ?? '' ); ?>" class="regular-text">
									<p class="description"><?php esc_html_e( '空欄の場合、開始制限なし（すぐに受付開始）', 'shed-form' ); ?></p>
								</td>
							</tr>
							<tr>
								<th style="padding: 8px 10px 8px 0; width: 100px;"><label for="shedform-expiry-end"><?php esc_html_e( '終了日時', 'shed-form' ); ?></label></th>
								<td style="padding: 8px 0;">
									<input type="datetime-local" id="shedform-expiry-end" name="expiry_end" value="<?php echo esc_attr( $settings['expiry_end'] ?? '' ); ?>" class="regular-text">
									<p class="description"><?php esc_html_e( '空欄の場合、終了制限なし（無期限で受付）', 'shed-form' ); ?></p>
								</td>
							</tr>
							<tr>
								<th style="padding: 8px 10px 8px 0;"><label><?php esc_html_e( '開始前メッセージ', 'shed-form' ); ?></label></th>
								<td style="padding: 8px 0;">
									<?php wp_editor(
										$settings['expiry_before_message'] ?? 'このフォームはまだ受付を開始していません。',
										'shedform-expiry-before-message',
										[
											'textarea_name' => 'expiry_before_message',
											'textarea_rows' => 5,
											'media_buttons' => false,
											'teeny'         => true,
											'quicktags'     => true,
										]
									); ?>
									<p class="description"><?php esc_html_e( '開始日時前にフォームにアクセスした場合に表示されるメッセージです。HTMLコードが使用できます。', 'shed-form' ); ?></p>
								</td>
							</tr>
							<tr>
								<th style="padding: 8px 10px 8px 0;"><label><?php esc_html_e( '期限切れメッセージ', 'shed-form' ); ?></label></th>
								<td style="padding: 8px 0;">
									<?php wp_editor(
										$settings['expiry_after_message'] ?? 'このフォームの受付は終了しました。',
										'shedform-expiry-after-message',
										[
											'textarea_name' => 'expiry_after_message',
											'textarea_rows' => 5,
											'media_buttons' => false,
											'teeny'         => true,
											'quicktags'     => true,
										]
									); ?>
									<p class="description"><?php esc_html_e( '終了日時を過ぎた後にフォームにアクセスした場合に表示されるメッセージです。HTMLコードが使用できます。', 'shed-form' ); ?></p>
								</td>
							</tr>
						</table>
					</div>
				</td>
			</tr>
			<tr>
				<th><label for="shedform-save-submission"><?php esc_html_e( '送信履歴', 'shed-form' ); ?></label></th>
				<td>
					<label>
						<input type="hidden" name="save_submission" value="0">
						<input type="checkbox" id="shedform-save-submission" name="save_submission" value="1" <?php checked( $settings['save_submission'] ?? '1', '1' ); ?>>
						<?php esc_html_e( '送信内容をデータベースに保存する', 'shed-form' ); ?>
					</label>
				</td>
			</tr>
			<tr>
				<th><label for="shedform-notify-no-content"><?php esc_html_e( '通知に入力内容を載せない', 'shed-form' ); ?></label></th>
				<td>
					<label>
						<input type="hidden" name="notify_no_content" value="0">
						<input type="checkbox" id="shedform-notify-no-content" name="notify_no_content" value="1" <?php checked( $settings['notify_no_content'] ?? '0', '1' ); ?>>
						<?php esc_html_e( '管理者への通知（メール・Google Chat・LINE）に、入力内容を含めない', 'shed-form' ); ?>
					</label>
					<p class="description"><?php esc_html_e( '件名と本文は、定型の通知（フォーム名・日時・受付番号・管理画面へのリンク）になります。入力内容は、管理画面の送信履歴で確認します。メール送信履歴にも、入力内容は残りません。入力した人への自動返信は、この設定の対象外です。', 'shed-form' ); ?></p>
				</td>
			</tr>
			<tr>
				<th><label for="shedform-retention-days"><?php esc_html_e( '送信履歴の保持期間', 'shed-form' ); ?></label></th>
				<td>
					<input type="number" id="shedform-retention-days" name="retention_days" min="0" max="<?php echo esc_attr( SHEDFORM_RETENTION_MAX_DAYS ); ?>" step="1" class="small-text" value="<?php echo esc_attr( (string) ( (int) ( $settings['retention_days'] ?? 0 ) ) ); ?>" data-shedform-retention="form" data-form-id="<?php echo esc_attr( (string) $form_id ); ?>"> <?php esc_html_e( '日', 'shed-form' ); ?>
					<p class="description"><?php esc_html_e( '0（または空）は、無期限（既定）。日数を指定すると、それより古い送信履歴を、項目・メモ・添付ファイルと一緒に、1 日 1 回の定期処理で自動削除します。削除したデータは、元に戻せません。', 'shed-form' ); ?></p>
					<p class="description shedform-retention-note" style="color:#b32d2e;"></p>
				</td>
			</tr>
			<tr>
				<th><label for="shedform-save-mail-log"><?php esc_html_e( 'メール送信履歴', 'shed-form' ); ?></label></th>
				<td>
					<label>
						<input type="hidden" name="save_mail_log" value="0">
						<input type="checkbox" id="shedform-save-mail-log" name="save_mail_log" value="1" <?php checked( $settings['save_mail_log'] ?? '1', '1' ); ?>>
						<?php esc_html_e( '送信したメール（宛先・件名・本文）を、メール送信履歴に保存する', 'shed-form' ); ?>
					</label>
					<p class="description"><?php esc_html_e( 'チェックを外すと、このフォームのメールは、メール送信履歴に残りません（個人情報を残したくない場合）。残さないと、失敗したメールの再送もできません。', 'shed-form' ); ?></p>
				</td>
			</tr>
			<tr>
				<th scope="row"><?php esc_html_e( '添付ファイルの保存', 'shed-form' ); ?></th>
				<td>
					<label>
						<input type="hidden" name="file_save_to_server" value="0">
						<input type="checkbox" id="shedform-file-save-to-server" name="file_save_to_server" value="1" <?php checked( $settings['file_save_to_server'] ?? '0', '1' ); ?>>
						<?php esc_html_e( 'サーバーにファイルを保存する', 'shed-form' ); ?>
					</label>
					<p class="description">
						<?php esc_html_e( 'チェックなし（推奨）: 送信完了後にファイルを削除します。メールに添付して送信します。', 'shed-form' ); ?><br>
						<?php echo wp_kses_post( __( 'チェックあり: <code>wp-content/uploads/shed-form/</code> に保存し、管理画面からダウンロードできます。', 'shed-form' ) ); ?>
					</p>
				</td>
			</tr>
		</table>

		<!-- ボタン名称 -->
		<div class="postbox">
			<div class="postbox-header">
				<h2><?php esc_html_e( 'ボタン名称', 'shed-form' ); ?></h2>
			</div>
			<div class="inside">
				<table class="form-table">
					<tr>
						<th><label for="shedform-btn-confirm"><?php esc_html_e( '確認ボタン', 'shed-form' ); ?></label></th>
						<td><input type="text" id="shedform-btn-confirm" name="btn_confirm" value="<?php echo esc_attr( $settings['btn_confirm'] ?? '確認画面へ' ); ?>" class="regular-text"></td>
					</tr>
					<tr>
						<th><label for="shedform-btn-submit"><?php esc_html_e( '送信ボタン', 'shed-form' ); ?></label></th>
						<td><input type="text" id="shedform-btn-submit" name="btn_submit" value="<?php echo esc_attr( $settings['btn_submit'] ?? '送信する' ); ?>" class="regular-text"></td>
					</tr>
					<tr>
						<th><label for="shedform-btn-back"><?php esc_html_e( '戻るボタン', 'shed-form' ); ?></label></th>
						<td><input type="text" id="shedform-btn-back" name="btn_back" value="<?php echo esc_attr( $settings['btn_back'] ?? '戻る' ); ?>" class="regular-text"></td>
					</tr>
				</table>
			</div>
		</div>

		<!-- Required/Optional badge settings -->
		<div class="postbox">
			<div class="postbox-header">
				<h2><?php esc_html_e( '必須・任意バッジ', 'shed-form' ); ?></h2>
			</div>
			<div class="inside">
				<table class="form-table">
					<tr>
						<th><label for="shedform-required-badge"><?php esc_html_e( '必須バッジスタイル', 'shed-form' ); ?></label></th>
						<td>
							<select id="shedform-required-badge" name="required_badge">
								<option value="badge" <?php selected( $settings['required_badge'] ?? 'badge', 'badge' ); ?>><?php esc_html_e( 'バッジ', 'shed-form' ); ?></option>
								<option value="text" <?php selected( $settings['required_badge'] ?? 'badge', 'text' ); ?>><?php esc_html_e( 'テキスト', 'shed-form' ); ?></option>
								<option value="asterisk" <?php selected( $settings['required_badge'] ?? 'badge', 'asterisk' ); ?>><?php esc_html_e( 'アスタリスク（*）', 'shed-form' ); ?></option>
								<option value="none" <?php selected( $settings['required_badge'] ?? 'badge', 'none' ); ?>><?php esc_html_e( 'なし', 'shed-form' ); ?></option>
							</select>
						</td>
					</tr>
					<tr>
						<th><label for="shedform-required-text"><?php esc_html_e( '必須バッジテキスト', 'shed-form' ); ?></label></th>
						<td><input type="text" id="shedform-required-text" name="required_text" value="<?php echo esc_attr( $settings['required_text'] ?? '必須' ); ?>" class="small-text"></td>
					</tr>
					<tr>
						<th><label for="shedform-optional-badge"><?php esc_html_e( '任意バッジスタイル', 'shed-form' ); ?></label></th>
						<td>
							<select id="shedform-optional-badge" name="optional_badge">
								<option value="badge" <?php selected( $settings['optional_badge'] ?? 'badge', 'badge' ); ?>><?php esc_html_e( 'バッジ', 'shed-form' ); ?></option>
								<option value="text" <?php selected( $settings['optional_badge'] ?? 'badge', 'text' ); ?>><?php esc_html_e( 'テキスト', 'shed-form' ); ?></option>
								<option value="none" <?php selected( $settings['optional_badge'] ?? 'badge', 'none' ); ?>><?php esc_html_e( 'なし', 'shed-form' ); ?></option>
							</select>
						</td>
					</tr>
					<tr>
						<th><label for="shedform-optional-text"><?php esc_html_e( '任意バッジテキスト', 'shed-form' ); ?></label></th>
						<td><input type="text" id="shedform-optional-text" name="optional_text" value="<?php echo esc_attr( $settings['optional_text'] ?? '任意' ); ?>" class="small-text"></td>
					</tr>
				</table>
			</div>
		</div>

		<!-- Serial number section -->
		<div class="postbox">
			<div class="postbox-header">
				<h2><?php esc_html_e( '受付番号', 'shed-form' ); ?></h2>
			</div>
			<div class="inside">
				<table class="form-table">
					<tr>
						<th><?php esc_html_e( '受付番号を有効化', 'shed-form' ); ?></th>
						<td>
							<label>
								<input type="checkbox" id="shedform-serial-enabled" name="serial_enabled" value="1" <?php checked( ! empty( $settings['serial_enabled'] ) ); ?>>
								<?php esc_html_e( '受付番号を使用する', 'shed-form' ); ?>
							</label>
						</td>
					</tr>
					<tr>
						<th><label for="shedform-serial-prefix"><?php esc_html_e( 'プレフィックス', 'shed-form' ); ?></label></th>
						<td><input type="text" id="shedform-serial-prefix" name="serial_prefix" value="<?php echo esc_attr( $settings['serial_prefix'] ?? '' ); ?>" class="regular-text"></td>
					</tr>
					<tr>
						<th><label for="shedform-serial-digits"><?php esc_html_e( '桁数', 'shed-form' ); ?></label></th>
						<td><input type="number" id="shedform-serial-digits" name="serial_digits" value="<?php echo esc_attr( $settings['serial_digits'] ?? '' ); ?>" min="1" max="10" style="width:80px;"></td>
					</tr>
					<tr>
						<th><label for="shedform-serial-next"><?php esc_html_e( '次の受付番号', 'shed-form' ); ?></label></th>
						<td>
							<input type="number" id="shedform-serial-next" name="serial_next"
								value="<?php echo esc_attr( (int) ( $settings['serial_current'] ?? '0' ) + 1 ); ?>"
								data-orig="<?php echo esc_attr( (int) ( $settings['serial_current'] ?? '0' ) + 1 ); ?>"
								min="1" style="width:120px;">
							<p class="description"><?php esc_html_e( '次回送信時に採番される番号（1以上）。変更すると以降の番号が変わります。', 'shed-form' ); ?></p>
						</td>
					</tr>
				</table>
			</div>
		</div>

		<h3><?php esc_html_e( 'カラー設定', 'shed-form' ); ?></h3>
		<p class="description"><?php esc_html_e( '空欄の場合はデフォルトの配色が適用されます。リセットボタンでデフォルトに戻せます。', 'shed-form' ); ?></p>
		<table class="form-table">
			<?php
			$shedform_color_fields = array(
				array( 'key' => 'color_label_bg',      'label' => 'ラベル背景色',     'default' => '#f5f5f5', 'note' => 'DL型レイアウトのラベル背景色' ),
				array( 'key' => 'color_label_text',    'label' => 'ラベル文字色',     'default' => '#333333', 'note' => 'DL型レイアウトのラベル文字色' ),
				array( 'key' => 'color_border',        'label' => '枠線色',           'default' => '#dddddd', 'note' => 'DL型レイアウトの枠線・区切り線色' ),
				array( 'key' => 'color_required_bg',   'label' => '必須バッジ背景色', 'default' => '#e74c3c', 'note' => '全レイアウト共通' ),
				array( 'key' => 'color_required_text', 'label' => '必須バッジ文字色', 'default' => '#ffffff', 'note' => '全レイアウト共通' ),
				array( 'key' => 'color_optional_bg',   'label' => '任意バッジ背景色', 'default' => '#95a5a6', 'note' => '全レイアウト共通' ),
				array( 'key' => 'color_optional_text', 'label' => '任意バッジ文字色', 'default' => '#ffffff', 'note' => '全レイアウト共通' ),
			);
			foreach ( $shedform_color_fields as $shedform_cf ) :
				$shedform_stored  = $settings[ $shedform_cf['key'] ] ?? '';
				$shedform_display = $shedform_stored !== '' ? $shedform_stored : $shedform_cf['default'];
			?>
			<tr>
				<th><?php echo esc_html__( $shedform_cf['label'], 'shed-form' ); // phpcs:ignore WordPress.WP.I18n.NonSingularStringLiteralText ?></th>
				<td>
					<input type="color"
						class="shedform-color-picker"
						data-key="<?php echo esc_attr( $shedform_cf['key'] ); ?>"
						data-default="<?php echo esc_attr( $shedform_cf['default'] ); ?>"
						value="<?php echo esc_attr( $shedform_display ); ?>">
					<input type="hidden"
						class="shedform-color-value"
						name="<?php echo esc_attr( $shedform_cf['key'] ); ?>"
						value="<?php echo esc_attr( $shedform_stored ); ?>">
					<button type="button"
						class="button shedform-color-reset"
						data-key="<?php echo esc_attr( $shedform_cf['key'] ); ?>"
						data-default="<?php echo esc_attr( $shedform_cf['default'] ); ?>">
						<?php esc_html_e( 'リセット', 'shed-form' ); ?>
					</button>
					<span style="font-size:12px;color:#888;margin-left:4px;"><?php echo esc_html( $shedform_cf['note'] ); ?></span>
				</td>
			</tr>
			<?php endforeach; ?>
		</table>

		<h3><?php esc_html_e( 'カスタム CSS', 'shed-form' ); ?></h3>
		<table class="form-table">
			<tr>
				<th><label for="shedform-custom-css"><?php esc_html_e( 'カスタム CSS', 'shed-form' ); ?></label></th>
				<td>
					<textarea id="shedform-custom-css" name="custom_css" rows="8" class="large-text code"
						placeholder=".shedform-btn { background: #1a73e8; border-radius: 4px; }"><?php echo esc_textarea( $settings['custom_css'] ?? '' ); ?></textarea>
					<p class="description">
						<?php esc_html_e( 'このフォームにのみ適用される CSS を入力してください。通常の CSS セレクタ形式で記述できます。', 'shed-form' ); ?>
					</p>
					<details style="margin-top:8px;">
						<summary style="cursor:pointer;color:#2271b1;font-size:13px;"><?php esc_html_e( '利用可能なセレクタ・CSS 変数を見る', 'shed-form' ); ?></summary>
						<div style="margin-top:10px;font-size:12px;line-height:1.8;">

							<p style="margin:0 0 6px;font-weight:600;"><?php esc_html_e( '主なセレクタ', 'shed-form' ); ?></p>
							<table style="border-collapse:collapse;width:100%;margin-bottom:12px;">
								<tr><td style="padding:2px 8px;font-family:monospace;white-space:nowrap;">.shedform-form-wrap</td><td style="padding:2px 8px;color:#555;"><?php esc_html_e( 'フォーム全体のラッパー', 'shed-form' ); ?></td></tr>
								<tr><td style="padding:2px 8px;font-family:monospace;white-space:nowrap;">.shedform-input</td><td style="padding:2px 8px;color:#555;"><?php esc_html_e( 'テキスト・テキストエリア入力欄', 'shed-form' ); ?></td></tr>
								<tr><td style="padding:2px 8px;font-family:monospace;white-space:nowrap;">.shedform-select</td><td style="padding:2px 8px;color:#555;"><?php esc_html_e( 'セレクトボックス', 'shed-form' ); ?></td></tr>
								<tr><td style="padding:2px 8px;font-family:monospace;white-space:nowrap;">.shedform-btn</td><td style="padding:2px 8px;color:#555;"><?php esc_html_e( 'すべてのボタン共通', 'shed-form' ); ?></td></tr>
								<tr><td style="padding:2px 8px;font-family:monospace;white-space:nowrap;">.shedform-btn-primary</td><td style="padding:2px 8px;color:#555;"><?php esc_html_e( '送信ボタン', 'shed-form' ); ?></td></tr>
								<tr><td style="padding:2px 8px;font-family:monospace;white-space:nowrap;">.shedform-btn-secondary</td><td style="padding:2px 8px;color:#555;"><?php esc_html_e( '戻るボタン', 'shed-form' ); ?></td></tr>
								<tr><td style="padding:2px 8px;font-family:monospace;white-space:nowrap;">.shedform-row</td><td style="padding:2px 8px;color:#555;"><?php esc_html_e( '各フィールド行', 'shed-form' ); ?></td></tr>
								<tr><td style="padding:2px 8px;font-family:monospace;white-space:nowrap;">.shedform-dt</td><td style="padding:2px 8px;color:#555;"><?php esc_html_e( 'DL 型ラベル', 'shed-form' ); ?></td></tr>
								<tr><td style="padding:2px 8px;font-family:monospace;white-space:nowrap;">.shedform-dd</td><td style="padding:2px 8px;color:#555;"><?php esc_html_e( 'DL 型フィールド欄', 'shed-form' ); ?></td></tr>
								<tr><td style="padding:2px 8px;font-family:monospace;white-space:nowrap;">.shedform-label-cell</td><td style="padding:2px 8px;color:#555;"><?php esc_html_e( 'テーブル型ラベルセル', 'shed-form' ); ?></td></tr>
								<tr><td style="padding:2px 8px;font-family:monospace;white-space:nowrap;">.shedform-field-cell</td><td style="padding:2px 8px;color:#555;"><?php esc_html_e( 'テーブル型フィールドセル', 'shed-form' ); ?></td></tr>
								<tr><td style="padding:2px 8px;font-family:monospace;white-space:nowrap;">.shedform-badge-required</td><td style="padding:2px 8px;color:#555;"><?php esc_html_e( '必須バッジ', 'shed-form' ); ?></td></tr>
								<tr><td style="padding:2px 8px;font-family:monospace;white-space:nowrap;">.shedform-badge-optional</td><td style="padding:2px 8px;color:#555;"><?php esc_html_e( '任意バッジ', 'shed-form' ); ?></td></tr>
								<tr><td style="padding:2px 8px;font-family:monospace;white-space:nowrap;">.shedform-error-msg</td><td style="padding:2px 8px;color:#555;"><?php esc_html_e( 'バリデーションエラー文', 'shed-form' ); ?></td></tr>
							</table>

							<p style="margin:0 0 6px;font-weight:600;"><?php esc_html_e( 'CSS 変数（カラー設定の値を上書き可）', 'shed-form' ); ?></p>
							<table style="border-collapse:collapse;width:100%;margin-bottom:12px;">
								<tr><td style="padding:2px 8px;font-family:monospace;white-space:nowrap;">--shedform-label-bg</td><td style="padding:2px 8px;color:#555;"><?php esc_html_e( 'ラベル背景色', 'shed-form' ); ?></td></tr>
								<tr><td style="padding:2px 8px;font-family:monospace;white-space:nowrap;">--shedform-label-text</td><td style="padding:2px 8px;color:#555;"><?php esc_html_e( 'ラベル文字色', 'shed-form' ); ?></td></tr>
								<tr><td style="padding:2px 8px;font-family:monospace;white-space:nowrap;">--shedform-border</td><td style="padding:2px 8px;color:#555;"><?php esc_html_e( '枠線・区切り線色', 'shed-form' ); ?></td></tr>
								<tr><td style="padding:2px 8px;font-family:monospace;white-space:nowrap;">--shedform-required-bg</td><td style="padding:2px 8px;color:#555;"><?php esc_html_e( '必須バッジ背景色', 'shed-form' ); ?></td></tr>
								<tr><td style="padding:2px 8px;font-family:monospace;white-space:nowrap;">--shedform-required-text</td><td style="padding:2px 8px;color:#555;"><?php esc_html_e( '必須バッジ文字色', 'shed-form' ); ?></td></tr>
								<tr><td style="padding:2px 8px;font-family:monospace;white-space:nowrap;">--shedform-optional-bg</td><td style="padding:2px 8px;color:#555;"><?php esc_html_e( '任意バッジ背景色', 'shed-form' ); ?></td></tr>
								<tr><td style="padding:2px 8px;font-family:monospace;white-space:nowrap;">--shedform-optional-text</td><td style="padding:2px 8px;color:#555;"><?php esc_html_e( '任意バッジ文字色', 'shed-form' ); ?></td></tr>
							</table>

							<p style="margin:0 0 6px;font-weight:600;"><?php esc_html_e( '記述例', 'shed-form' ); ?></p>
							<pre style="background:#f6f7f7;padding:10px;font-size:11px;line-height:1.7;overflow-x:auto;margin:0;">/* ボタンを角丸・色変更 */
.shedform-btn-primary { background: #1a73e8; border-radius: 8px; }

/* 入力欄の角丸 */
.shedform-input, .shedform-select { border-radius: 6px; }

/* ラベル背景色を変数で上書き */
.shedform-form-wrap { --shedform-label-bg: #e8f0fe; }</pre>

						</div>
					</details>
				</td>
			</tr>
		</table>

		<p>
			<button type="button" class="button button-primary shedform-save-settings-btn"><?php esc_html_e( '保存', 'shed-form' ); ?></button>
			<span class="shedform-save-result-msg"></span>
		</p>
	</div>

	<?php endif; ?>

	<?php if ( 'security' === $active_tab ) : ?>
	<!-- ==============================
	     Tab: セキュリティ
	     ============================== -->
	<div class="shedform-tab-content" id="shedform-tab-security">
		<p>
			<button type="button" class="button button-primary shedform-save-settings-btn"><?php esc_html_e( '保存', 'shed-form' ); ?></button>
			<span class="shedform-save-result-msg"></span>
		</p>

		<!-- Turnstile settings section -->
		<div class="postbox">
			<button type="button" class="handlediv" aria-expanded="true">
				<span class="screen-reader-text"><?php esc_html_e( 'Turnstile 設定を開閉', 'shed-form' ); ?></span>
				<span class="toggle-indicator" aria-hidden="true"></span>
			</button>
			<div class="postbox-header">
				<h2><?php esc_html_e( 'Cloudflare Turnstile（スパム対策）', 'shed-form' ); ?></h2>
			</div>
			<div class="inside">
				<?php if ( ! function_exists( 'shedturn_is_configured' ) ) : ?>
					<div class="notice notice-error inline" style="margin: 0 0 12px;">
						<p><?php esc_html_e( 'Turnstile を利用するには「Shed Turnstile」プラグインを有効化してください。', 'shed-form' ); ?></p>
					</div>
				<?php elseif ( ! shedturn_is_configured() ) : ?>
					<div class="notice notice-warning inline" style="margin: 0 0 12px;">
						<p><?php
						printf(
							/* translators: %s: settings page link */
							esc_html__( 'Turnstile を利用するには、先に %s でサイトキーとシークレットキーを設定してください。', 'shed-form' ),
							'<a href="' . esc_url( admin_url( 'options-general.php?page=shedturn-settings' ) ) . '">' . esc_html__( 'Shed Turnstile 設定', 'shed-form' ) . '</a>'
						);
						?></p>
					</div>
				<?php endif; ?>
				<table class="form-table">
					<tr>
						<th><?php esc_html_e( 'Turnstile', 'shed-form' ); ?></th>
						<td>
							<label>
								<input type="checkbox" id="shedform-turnstile-enabled" name="turnstile_enabled" value="1" <?php checked( $settings['turnstile_enabled'] ?? '0', '1' ); ?>>
								<?php esc_html_e( '有効にする', 'shed-form' ); ?>
							</label>
							<p class="description"><?php esc_html_e( 'フォーム送信時に Cloudflare Turnstile による BOT 判定を行います。', 'shed-form' ); ?></p>
							<p>
								<label>
									<input type="checkbox" id="shedform-turnstile-require" name="turnstile_require_keys" value="1" <?php checked( $settings['turnstile_require_keys'] ?? '1', '1' ); ?>>
									<?php esc_html_e( 'キーが未設定のときは、送信を受け付けない（推奨）', 'shed-form' ); ?>
								</label>
							</p>
							<p class="description"><?php esc_html_e( 'オフにすると、Shed Turnstile のキーが未設定・誤りのとき、Turnstile の検証なしで送信を受け付けます（防御がないまま公開されます）。', 'shed-form' ); ?></p>
						</td>
					</tr>
					<tr>
						<th><?php esc_html_e( '表示位置', 'shed-form' ); ?></th>
						<td>
							<label>
								<input type="radio" name="turnstile_position" value="before_submit" <?php checked( $settings['turnstile_position'] ?? 'before_submit', 'before_submit' ); ?>>
								<?php esc_html_e( '送信ボタン直前', 'shed-form' ); ?>
							</label><br>
							<label>
								<input type="radio" name="turnstile_position" value="after_consent" <?php checked( $settings['turnstile_position'] ?? 'before_submit', 'after_consent' ); ?>>
								<?php esc_html_e( '同意チェックボックスの後', 'shed-form' ); ?>
							</label>
						</td>
					</tr>
					<tr>
						<th><?php esc_html_e( 'テーマ', 'shed-form' ); ?></th>
						<td>
							<select name="turnstile_theme">
								<option value="auto" <?php selected( $settings['turnstile_theme'] ?? 'auto', 'auto' ); ?>><?php esc_html_e( '自動', 'shed-form' ); ?></option>
								<option value="light" <?php selected( $settings['turnstile_theme'] ?? 'auto', 'light' ); ?>><?php esc_html_e( 'ライト', 'shed-form' ); ?></option>
								<option value="dark" <?php selected( $settings['turnstile_theme'] ?? 'auto', 'dark' ); ?>><?php esc_html_e( 'ダーク', 'shed-form' ); ?></option>
							</select>
						</td>
					</tr>
					<tr>
						<th><?php esc_html_e( 'サイズ', 'shed-form' ); ?></th>
						<td>
							<select name="turnstile_size">
								<option value="normal" <?php selected( $settings['turnstile_size'] ?? 'normal', 'normal' ); ?>><?php esc_html_e( '標準', 'shed-form' ); ?></option>
								<option value="compact" <?php selected( $settings['turnstile_size'] ?? 'normal', 'compact' ); ?>><?php esc_html_e( 'コンパクト', 'shed-form' ); ?></option>
							</select>
						</td>
					</tr>
				</table>
			</div>
		</div>

		<!-- Security settings section -->
		<div class="postbox">
			<button type="button" class="handlediv" aria-expanded="true">
				<span class="screen-reader-text"><?php esc_html_e( 'セキュリティ設定を開閉', 'shed-form' ); ?></span>
				<span class="toggle-indicator" aria-hidden="true"></span>
			</button>
			<div class="postbox-header">
				<h2><?php esc_html_e( 'セキュリティ設定', 'shed-form' ); ?></h2>
			</div>
			<div class="inside">
				<h3><?php esc_html_e( 'レート制限', 'shed-form' ); ?></h3>
				<table class="form-table">
					<tr>
						<th><?php esc_html_e( 'レート制限', 'shed-form' ); ?></th>
						<td>
							<label>
								<input type="checkbox" id="shedform-rate-limit-enabled" name="rate_limit_enabled" value="1" <?php checked( $settings['rate_limit_enabled'] ?? '0', '1' ); ?>>
								<?php esc_html_e( '有効にする', 'shed-form' ); ?>
							</label>
						</td>
					</tr>
					<tr>
						<th><label for="shedform-rate-limit-count"><?php esc_html_e( '最大送信回数', 'shed-form' ); ?></label></th>
						<td>
							<input type="number" id="shedform-rate-limit-count" name="rate_limit_count" value="<?php echo esc_attr( $settings['rate_limit_count'] ?? '5' ); ?>" min="1" max="100" style="width:80px;">
							<p class="description"><?php esc_html_e( '指定期間内に許可する最大送信回数', 'shed-form' ); ?></p>
						</td>
					</tr>
					<tr>
						<th><label for="shedform-rate-limit-window"><?php esc_html_e( '制限期間（秒）', 'shed-form' ); ?></label></th>
						<td>
							<input type="number" id="shedform-rate-limit-window" name="rate_limit_window" value="<?php echo esc_attr( $settings['rate_limit_window'] ?? '3600' ); ?>" min="60" max="86400" style="width:100px;">
							<p class="description"><?php esc_html_e( '例: 3600 = 1時間', 'shed-form' ); ?></p>
						</td>
					</tr>
				</table>

				<h3><?php esc_html_e( 'スパム判定スコア', 'shed-form' ); ?></h3>
				<table class="form-table">
					<tr>
						<th><?php esc_html_e( 'スパム判定', 'shed-form' ); ?></th>
						<td>
							<label>
								<input type="checkbox" id="shedform-spam-enabled" name="spam_enabled" value="1" <?php checked( $settings['spam_enabled'] ?? '1', '1' ); ?>>
								<?php esc_html_e( '有効にする', 'shed-form' ); ?>
							</label>
							<p class="description"><?php esc_html_e( '無効にするとスパムスコアの計算をスキップして全件メール送信します。メールアドレス登録フォームなど日本語入力のないフォームに適しています。', 'shed-form' ); ?></p>
						</td>
					</tr>
					<tr>
						<th><label for="shedform-spam-threshold-hold"><?php esc_html_e( '保留スコア閾値', 'shed-form' ); ?></label></th>
						<td>
							<input type="number" id="shedform-spam-threshold-hold" name="spam_threshold_hold" value="<?php echo esc_attr( $settings['spam_threshold_hold'] ?? '45' ); ?>" min="0" max="100" style="width:80px;">
							<p class="description"><?php esc_html_e( 'このスコア以上で送信を保留（メール送信をスキップ）', 'shed-form' ); ?></p>
						</td>
					</tr>
					<tr>
						<th><label for="shedform-spam-threshold-block"><?php esc_html_e( 'ブロックスコア閾値', 'shed-form' ); ?></label></th>
						<td>
							<input type="number" id="shedform-spam-threshold-block" name="spam_threshold_block" value="<?php echo esc_attr( $settings['spam_threshold_block'] ?? '60' ); ?>" min="0" max="200" style="width:80px;">
							<p class="description"><?php esc_html_e( 'このスコア以上で送信をブロック', 'shed-form' ); ?></p>
						</td>
					</tr>
					<tr>
						<th><label for="shedform-score-no-japanese"><?php esc_html_e( '日本語なし', 'shed-form' ); ?></label></th>
						<td>
							<input type="number" id="shedform-score-no-japanese" name="score_no_japanese" value="<?php echo esc_attr( $settings['score_no_japanese'] ?? '40' ); ?>" min="0" max="100" style="width:80px;">
							<p class="description"><?php esc_html_e( '日本語が含まれない場合に加算するスコア', 'shed-form' ); ?></p>
						</td>
					</tr>
					<tr>
						<th><?php esc_html_e( 'ブロックフレーズ', 'shed-form' ); ?></th>
						<td>
							<p class="description"><?php esc_html_e( '※ フレーズごとに個別スコアが設定されています（下のブロックフレーズ設定を参照）', 'shed-form' ); ?></p>
						</td>
					</tr>
					<tr>
						<th><label for="shedform-score-many-urls"><?php esc_html_e( 'URL多数', 'shed-form' ); ?></label></th>
						<td>
							<input type="number" id="shedform-score-many-urls" name="score_many_urls" value="<?php echo esc_attr( $settings['score_many_urls'] ?? '30' ); ?>" min="0" max="100" style="width:80px;">
							<p class="description"><?php esc_html_e( 'URLが3個以上含まれる場合に加算するスコア', 'shed-form' ); ?></p>
						</td>
					</tr>
					<tr>
						<th><label for="shedform-score-repeat-ip"><?php esc_html_e( '同一IPの繰り返し', 'shed-form' ); ?></label></th>
						<td>
							<input type="number" id="shedform-score-repeat-ip" name="score_repeat_ip" value="<?php echo esc_attr( $settings['score_repeat_ip'] ?? '50' ); ?>" min="0" max="100" style="width:80px;">
							<p class="description"><?php esc_html_e( '同一IPから1時間以内に規定回数以上の送信がある場合に加算するスコア（レートリミットが有効な場合は最大送信回数を基準にします）', 'shed-form' ); ?></p>
						</td>
					</tr>
				</table>

				<div style="background:#f6f7f7;border:1px solid #c3c4c7;border-left:4px solid #2271b1;padding:12px 16px;margin:12px 0 20px;max-width:700px;">
					<strong><?php esc_html_e( '判定の仕組み', 'shed-form' ); ?></strong>
					<p style="margin:8px 0 4px;"><?php esc_html_e( '各項目のスコアを合計し、閾値と比較してアクションを決定します。', 'shed-form' ); ?></p>
					<table style="border-collapse:collapse;font-size:13px;width:100%;">
						<tr style="background:#fff;">
							<td style="padding:4px 10px;border:1px solid #dcdcde;font-weight:600;"><?php esc_html_e( 'スコア合計 ≥ ブロック閾値', 'shed-form' ); ?></td>
							<td style="padding:4px 10px;border:1px solid #dcdcde;"><?php esc_html_e( '送信をブロック。送信者には完了画面を表示するが、メールは送らず、送信履歴に「ブロック」として記録されます。', 'shed-form' ); ?></td>
						</tr>
						<tr style="background:#fff;">
							<td style="padding:4px 10px;border:1px solid #dcdcde;font-weight:600;"><?php esc_html_e( 'スコア合計 ≥ 保留閾値', 'shed-form' ); ?></td>
							<td style="padding:4px 10px;border:1px solid #dcdcde;"><?php esc_html_e( '送信を保留。データは保存され、管理者にスパム疑い通知メールが届きます。送信者への自動返信は送られません。', 'shed-form' ); ?></td>
						</tr>
						<tr style="background:#fff;">
							<td style="padding:4px 10px;border:1px solid #dcdcde;font-weight:600;"><?php esc_html_e( 'それ以外', 'shed-form' ); ?></td>
							<td style="padding:4px 10px;border:1px solid #dcdcde;"><?php esc_html_e( '通常の送信として処理します。', 'shed-form' ); ?></td>
						</tr>
					</table>
				</div>

				<h3><?php esc_html_e( 'ブロックフレーズ', 'shed-form' ); ?></h3>
				<?php
				$blocked_phrases_raw = $settings['blocked_phrases'] ?? '[]';
				$blocked_phrases_arr = json_decode( $blocked_phrases_raw, true );
				if ( ! is_array( $blocked_phrases_arr ) ) {
					$blocked_phrases_arr = array();
				}
				$blocked_phrases_arr = shedform_migrate_blocked_phrases( $blocked_phrases_arr );
				$section_labels = array(
					'greeting' => '挨拶文',
					'body'     => '本文',
					'closing'  => '締め',
					'any'      => '共通',
				);
				?>
				<input type="hidden" id="shedform-blocked-phrases-json" name="blocked_phrases" value="<?php echo esc_attr( wp_json_encode( $blocked_phrases_arr, JSON_UNESCAPED_UNICODE ) ); ?>">
				<table class="widefat striped shedform-phrase-table" style="margin-bottom: 10px;">
					<thead>
						<tr>
							<th style="width:40%"><?php esc_html_e( 'フレーズ', 'shed-form' ); ?></th>
							<th style="width:12%"><?php esc_html_e( 'タイプ', 'shed-form' ); ?></th>
							<th style="width:12%"><?php esc_html_e( 'セクション', 'shed-form' ); ?></th>
							<th style="width:10%"><?php esc_html_e( 'スコア', 'shed-form' ); ?></th>
							<th style="width:8%"><?php esc_html_e( '有効', 'shed-form' ); ?></th>
							<th style="width:18%"><?php esc_html_e( '操作', 'shed-form' ); ?></th>
						</tr>
					</thead>
					<tbody id="shedform-phrase-list">
					</tbody>
				</table>
				<div class="shedform-phrase-actions" style="display:flex;gap:8px;margin-top:8px;flex-wrap:wrap">
					<button type="button" class="button" id="shedform-add-phrase-btn"><?php esc_html_e( '＋ フレーズを追加', 'shed-form' ); ?></button>
					<button type="button" class="button button-link-delete" id="shedform-phrase-clear"><?php esc_html_e( '全クリア', 'shed-form' ); ?></button>
					<button type="button" class="button" id="shedform-phrase-reset"><?php esc_html_e( 'デフォルトに戻す', 'shed-form' ); ?></button>
					<button type="button" class="button button-secondary" id="shedform-phrase-cloud-fetch"><?php esc_html_e( '☁ クラウドから取得', 'shed-form' ); ?></button>
				</div>
				<p class="description" style="margin-top:6px">
					<?php
					$cloud_version = get_option( 'shedform_phrases_cache_version', '' );
					$cloud_updated = get_option( 'shedform_phrases_cache_updated', '' );
					if ( $cloud_version && $cloud_updated ) {
						printf(
							/* translators: 1: date, 2: version */
							esc_html__( '最終取得: %1$s　バージョン: %2$s', 'shed-form' ),
							esc_html( wp_date( 'Y年n月j日', strtotime( $cloud_updated ) ) ),
							esc_html( $cloud_version )
						);
					} else {
						esc_html_e( 'クラウドからの取得: 未実施', 'shed-form' );
					}
					?>
				</p>

				<!-- フレーズ追加/編集モーダル -->
				<div id="shedform-phrase-modal" class="shedform-modal" style="display:none">
					<div class="shedform-modal-content" style="width:500px">
						<div class="shedform-modal-header">
							<h2 id="shedform-phrase-modal-title"><?php esc_html_e( 'NGフレーズ追加', 'shed-form' ); ?></h2>
							<button type="button" class="shedform-modal-close" id="shedform-phrase-modal-close">&times;</button>
						</div>
						<div class="shedform-modal-body">
							<table class="form-table">
								<tr>
									<th><?php esc_html_e( 'マッチ方式', 'shed-form' ); ?></th>
									<td>
										<label><input type="radio" name="shedform_phrase_type" value="exact" checked> <?php esc_html_e( '部分一致（含む）', 'shed-form' ); ?></label><br>
										<label><input type="radio" name="shedform_phrase_type" value="regex"> <?php esc_html_e( '正規表現（上級者向け）', 'shed-form' ); ?></label>
										<div id="shedform-regex-hint" class="description" style="display:none; margin-top:8px; padding:8px; background:#f0f6fc; border-radius:3px;">
											<p style="margin:0 0 4px">/ で囲まないでください。</p>
											<p style="margin:0 0 4px"><?php esc_html_e( '例:', 'shed-form' ); ?> <code>\d+分ほど</code> → 「30分ほど」「15分ほど」にヒット</p>
											<p style="margin:0"><?php esc_html_e( '例:', 'shed-form' ); ?> <code>\d+社.*導入</code> → 「500社に導入実績」にヒット</p>
										</div>
									</td>
								</tr>
								<tr>
									<th><label for="shedform-phrase-text"><?php esc_html_e( 'フレーズ', 'shed-form' ); ?></label></th>
									<td><input type="text" id="shedform-phrase-text" class="regular-text" style="width:100%"></td>
								</tr>
								<tr>
									<th><label for="shedform-phrase-section"><?php esc_html_e( 'セクション', 'shed-form' ); ?></label></th>
									<td>
										<select id="shedform-phrase-section">
											<option value="greeting"><?php esc_html_e( '① 挨拶文', 'shed-form' ); ?></option>
											<option value="body" selected><?php esc_html_e( '② 本文', 'shed-form' ); ?></option>
											<option value="closing"><?php esc_html_e( '③ 締めの言葉', 'shed-form' ); ?></option>
											<option value="any"><?php esc_html_e( '共通（どこでも）', 'shed-form' ); ?></option>
										</select>
									</td>
								</tr>
								<tr>
									<th><label for="shedform-phrase-score"><?php esc_html_e( 'スコア', 'shed-form' ); ?></label></th>
									<td><input type="number" id="shedform-phrase-score" value="60" min="0" max="100" style="width:80px"></td>
								</tr>
								<tr>
									<th><?php esc_html_e( '有効', 'shed-form' ); ?></th>
									<td><label><input type="checkbox" id="shedform-phrase-enabled" checked> <?php esc_html_e( '有効にする', 'shed-form' ); ?></label></td>
								</tr>
							</table>
							<p id="shedform-phrase-error" style="color:#d63638; display:none;"></p>
						</div>
						<div class="shedform-modal-footer">
							<button type="button" class="button" id="shedform-phrase-cancel"><?php esc_html_e( 'キャンセル', 'shed-form' ); ?></button>
							<button type="button" class="button button-primary" id="shedform-phrase-save"><?php esc_html_e( '保存', 'shed-form' ); ?></button>
						</div>
					</div>
				</div>

				<h3><?php esc_html_e( 'IPブロックリスト', 'shed-form' ); ?></h3>
				<table class="form-table">
					<tr>
						<th><label for="shedform-blocked-ips"><?php esc_html_e( 'ブロックするIPアドレス', 'shed-form' ); ?></label></th>
						<td>
							<textarea id="shedform-blocked-ips" name="blocked_ips" rows="4" class="large-text"><?php echo esc_textarea( $settings['blocked_ips'] ?? '' ); ?></textarea>
							<p class="description"><?php esc_html_e( 'カンマ区切りでIPアドレスを指定してください。例: 192.168.1.1, 10.0.0.1', 'shed-form' ); ?></p>
						</td>
					</tr>
				</table>

				<h3><?php esc_html_e( 'NGフレーズ検証ツール', 'shed-form' ); ?></h3>
				<p class="description"><?php esc_html_e( 'テキストを入力してスパム判定をシミュレーションできます。', 'shed-form' ); ?></p>
				<textarea
					id="shedform-spam-verify-text"
					rows="10"
					style="width:100%;font-family:monospace;font-size:13px"
					placeholder="<?php esc_attr_e( 'ここに検証したいテキストを入力してください...', 'shed-form' ); ?>"
				></textarea>
				<p>
					<button type="button" id="shedform-spam-verify-btn" class="button button-secondary">
						<?php esc_html_e( '判定する', 'shed-form' ); ?>
					</button>
				</p>
				<div id="shedform-spam-result" style="display:none;margin-top:16px;padding:16px;background:#f9f9f9;border:1px solid #ddd;border-radius:4px">
				</div>
			</div>
		</div>

		<!-- Domain block section -->
		<div class="postbox">
			<button type="button" class="handlediv" aria-expanded="true">
				<span class="screen-reader-text"><?php esc_html_e( 'ドメインブロック設定を開閉', 'shed-form' ); ?></span>
				<span class="toggle-indicator" aria-hidden="true"></span>
			</button>
			<div class="postbox-header">
				<h2><?php esc_html_e( 'ドメインブロック', 'shed-form' ); ?></h2>
			</div>
			<div class="inside">
				<p class="description"><?php esc_html_e( 'メールアドレスのドメインがリストに含まれる場合、スコアを加算またはブロックします。', 'shed-form' ); ?></p>
				<table class="form-table">
					<tr>
						<th><?php esc_html_e( 'ドメインブロック', 'shed-form' ); ?></th>
						<td>
							<label>
								<input type="checkbox" id="shedform-domain-block-enabled" name="domain_block_enabled" value="1" <?php checked( $settings['domain_block_enabled'] ?? '0', '1' ); ?>>
								<?php esc_html_e( '有効にする', 'shed-form' ); ?>
							</label>
						</td>
					</tr>
					<tr>
						<th><?php esc_html_e( 'アクション', 'shed-form' ); ?></th>
						<td>
							<select name="domain_block_action" id="shedform-domain-block-action">
								<option value="block" <?php selected( $settings['domain_block_action'] ?? 'block', 'block' ); ?>><?php esc_html_e( '即時ブロック', 'shed-form' ); ?></option>
								<option value="score" <?php selected( $settings['domain_block_action'] ?? 'block', 'score' ); ?>><?php esc_html_e( 'スコア加算', 'shed-form' ); ?></option>
							</select>
						</td>
					</tr>
					<tr id="shedform-domain-block-score-row">
						<th><label for="shedform-domain-block-score"><?php esc_html_e( 'スコア加算値', 'shed-form' ); ?></label></th>
						<td>
							<input type="number" id="shedform-domain-block-score" name="domain_block_score" value="<?php echo esc_attr( $settings['domain_block_score'] ?? '80' ); ?>" min="0" max="200" style="width:80px;">
							<p class="description"><?php esc_html_e( 'アクションが「スコア加算」の場合に加算される値', 'shed-form' ); ?></p>
						</td>
					</tr>
					<tr>
						<th><label for="shedform-domain-block-list"><?php esc_html_e( 'ブロックドメインリスト', 'shed-form' ); ?></label></th>
						<td>
							<?php
							$domain_list_raw = $settings['domain_block_list'] ?? '[]';
							$domain_list_arr = json_decode( $domain_list_raw, true );
							$domain_list_txt = is_array( $domain_list_arr ) ? implode( "\n", $domain_list_arr ) : '';
							?>
							<textarea id="shedform-domain-block-list" name="domain_block_list" rows="6" class="large-text" placeholder="example.com"><?php echo esc_textarea( $domain_list_txt ); ?></textarea>
							<p class="description"><?php esc_html_e( '1行に1ドメインを入力してください。例: example.com', 'shed-form' ); ?></p>
						</td>
					</tr>
				</table>
			</div>
		</div>

		<!-- Company block section -->
		<div class="postbox">
			<button type="button" class="handlediv" aria-expanded="true">
				<span class="screen-reader-text"><?php esc_html_e( '企業名ブロック設定を開閉', 'shed-form' ); ?></span>
				<span class="toggle-indicator" aria-hidden="true"></span>
			</button>
			<div class="postbox-header">
				<h2><?php esc_html_e( '企業名ブロック', 'shed-form' ); ?></h2>
			</div>
			<div class="inside">
				<p class="description"><?php esc_html_e( '指定フィールドの値がリストに含まれる場合、スコアを加算またはブロックします。', 'shed-form' ); ?></p>
				<table class="form-table">
					<tr>
						<th><?php esc_html_e( '企業名ブロック', 'shed-form' ); ?></th>
						<td>
							<label>
								<input type="checkbox" id="shedform-company-block-enabled" name="company_block_enabled" value="1" <?php checked( $settings['company_block_enabled'] ?? '0', '1' ); ?>>
								<?php esc_html_e( '有効にする', 'shed-form' ); ?>
							</label>
						</td>
					</tr>
					<tr>
						<th><label for="shedform-company-block-field-key"><?php esc_html_e( '対象フィールド', 'shed-form' ); ?></label></th>
						<td>
							<select name="company_block_field_key" id="shedform-company-block-field-key">
								<option value=""><?php esc_html_e( '選択してください', 'shed-form' ); ?></option>
								<?php foreach ( $fields as $shedform_cbf ) : ?>
									<option value="<?php echo esc_attr( $shedform_cbf['field_key'] ); ?>" <?php selected( $settings['company_block_field_key'] ?? '', $shedform_cbf['field_key'] ); ?>>
										<?php echo esc_html( $shedform_cbf['label'] ?: $shedform_cbf['field_key'] ); ?> (<?php echo esc_html( $shedform_cbf['field_key'] ); ?>)
									</option>
								<?php endforeach; ?>
							</select>
							<p class="description"><?php esc_html_e( '企業名が入力されるフィールドを選択してください。', 'shed-form' ); ?></p>
						</td>
					</tr>
					<tr>
						<th><?php esc_html_e( 'アクション', 'shed-form' ); ?></th>
						<td>
							<select name="company_block_action" id="shedform-company-block-action">
								<option value="block" <?php selected( $settings['company_block_action'] ?? 'block', 'block' ); ?>><?php esc_html_e( '即時ブロック', 'shed-form' ); ?></option>
								<option value="score" <?php selected( $settings['company_block_action'] ?? 'block', 'score' ); ?>><?php esc_html_e( 'スコア加算', 'shed-form' ); ?></option>
							</select>
						</td>
					</tr>
					<tr id="shedform-company-block-score-row">
						<th><label for="shedform-company-block-score"><?php esc_html_e( 'スコア加算値', 'shed-form' ); ?></label></th>
						<td>
							<input type="number" id="shedform-company-block-score" name="company_block_score" value="<?php echo esc_attr( $settings['company_block_score'] ?? '80' ); ?>" min="0" max="200" style="width:80px;">
							<p class="description"><?php esc_html_e( 'アクションが「スコア加算」の場合に加算される値', 'shed-form' ); ?></p>
						</td>
					</tr>
					<tr>
						<th><label for="shedform-company-block-list"><?php esc_html_e( 'ブロック企業名リスト', 'shed-form' ); ?></label></th>
						<td>
							<?php
							$company_list_raw = $settings['company_block_list'] ?? '[]';
							$company_list_arr = json_decode( $company_list_raw, true );
							$company_list_txt = is_array( $company_list_arr ) ? implode( "\n", $company_list_arr ) : '';
							?>
							<textarea id="shedform-company-block-list" name="company_block_list" rows="6" class="large-text" placeholder="<?php esc_attr_e( '迷惑株式会社', 'shed-form' ); ?>"><?php echo esc_textarea( $company_list_txt ); ?></textarea>
							<p class="description"><?php esc_html_e( '1行に1企業名（部分一致）を入力してください。', 'shed-form' ); ?></p>
						</td>
					</tr>
				</table>
			</div>
		</div>

		<p>
			<button type="button" class="button button-primary shedform-save-settings-btn"><?php esc_html_e( '保存', 'shed-form' ); ?></button>
			<span class="shedform-save-result-msg"></span>
		</p>
	</div><!-- #shedform-tab-security -->

	<?php endif; ?>

	<?php if ( 'errors' === $active_tab ) : ?>
	<!-- ==============================
	     Tab: エラー文言設定
	     ============================== -->
	<?php $shedform_err_defaults = Shedform_Settings::get_defaults(); ?>
	<div class="shedform-tab-content" id="shedform-tab-errors">
		<p>
			<button type="button" class="button button-primary shedform-save-settings-btn"><?php esc_html_e( '保存', 'shed-form' ); ?></button>
			<span class="shedform-save-result-msg"></span>
		</p>
		<p class="description">
			<?php esc_html_e( '利用可能な変数：{label}（項目名）、{min}（最小値）、{max}（最大値）', 'shed-form' ); ?>
		</p>
		<table class="form-table">
			<?php foreach ( Shedform_Settings::get_error_fields() as $shedform_ef ) :
				$shedform_ef_key = $shedform_ef['key'];
				$shedform_ef_val = $settings[ $shedform_ef_key ] ?? $shedform_err_defaults[ $shedform_ef_key ] ?? '';
			?>
			<tr>
				<th><label for="shedform-<?php echo esc_attr( str_replace( '_', '-', $shedform_ef_key ) ); ?>"><?php echo esc_html( $shedform_ef['label'] ); ?></label></th>
				<td><input type="text" id="shedform-<?php echo esc_attr( str_replace( '_', '-', $shedform_ef_key ) ); ?>" name="<?php echo esc_attr( $shedform_ef_key ); ?>" value="<?php echo esc_attr( $shedform_ef_val ); ?>" class="regular-text"></td>
			</tr>
			<?php endforeach; ?>
		</table>
		<p>
			<button type="button" class="button button-primary shedform-save-settings-btn"><?php esc_html_e( '保存', 'shed-form' ); ?></button>
			<span class="shedform-save-result-msg"></span>
		</p>
	</div>
	<?php endif; ?>

	<?php
	$shedform_core_tabs = array( 'fields', 'mail', 'notify', 'settings', 'security', 'errors' );
	if ( ! in_array( $active_tab, $shedform_core_tabs, true ) ) {
		/**
		 * 拡張のタブの内容を出力する。
		 *
		 * @param string $active_tab 表示中のタブ
		 * @param int    $form_id    フォームID
		 */
		do_action( 'shedform_admin_tab_content', $active_tab, (int) $form_id );
	}
	// 拡張のタブでは、プレビューを出さない（既定）。出すときは、フィルターで false を返す。
	$shedform_hide_preview = in_array( $active_tab, array( 'errors', 'notify', 'security' ), true )
		|| ( ! in_array( $active_tab, $shedform_core_tabs, true ) && (bool) apply_filters( 'shedform_admin_tab_hides_preview', true, $active_tab ) );
	?>

	</div><!-- .shedform-edit-settings -->

	<?php if ( ! $shedform_hide_preview ) : ?>
	<div class="shedform-resize-handle" id="shedform-resize-handle"></div>

	<div class="shedform-preview-pane" id="shedform-preview-pane">
		<div class="shedform-preview-header">
			<strong><?php esc_html_e( 'プレビュー', 'shed-form' ); ?></strong>
			<a href="<?php echo esc_url( $preview_url ); ?>" class="button button-small" target="_blank" id="shedform-preview-new-tab">
				<?php esc_html_e( '別タブで開く', 'shed-form' ); ?>
			</a>
		</div>
		<div class="shedform-preview-frame-wrap">
			<iframe id="shedform-preview-frame" srcdoc="" frameborder="0"></iframe>
		</div>
		<div class="shedform-preview-width">
			<label><input type="radio" name="shedform_preview_width" value="100%" checked> <?php esc_html_e( 'デスクトップ', 'shed-form' ); ?></label>
			<label><input type="radio" name="shedform_preview_width" value="768px"> <?php esc_html_e( 'タブレット', 'shed-form' ); ?></label>
			<label><input type="radio" name="shedform_preview_width" value="375px"> <?php esc_html_e( 'スマホ', 'shed-form' ); ?></label>
		</div>
	</div><!-- .shedform-preview-pane -->
	<?php endif; ?>

	</div><!-- .shedform-edit-page -->
</div>
