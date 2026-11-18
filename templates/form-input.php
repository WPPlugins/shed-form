<?php
defined( 'ABSPATH' ) || exit;
// phpcs:disable WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedVariableFound -- template file included from shortcode handler; variables are scoped to this view

/**
 * Variables available:
 * $form_id, $fields, $errors, $values, $rows, $settings
 * $layout_style, $label_width, $required_badge, $optional_badge
 * $required_text, $optional_text, $fields_by_row
 */

// hidden フィールドを先に収集
$hidden_fields = array_filter( $fields, fn( $f ) => ( $f['field_type'] ?? '' ) === 'hidden' );

// カラー変数 + カスタム CSS をスコープ付きで出力
$shedform_style_parts = array();
$shedform_color_map   = array(
	'color_label_bg'      => '--shedform-label-bg',
	'color_label_text'    => '--shedform-label-text',
	'color_border'        => '--shedform-border',
	'color_required_bg'   => '--shedform-required-bg',
	'color_required_text' => '--shedform-required-text',
	'color_optional_bg'   => '--shedform-optional-bg',
	'color_optional_text' => '--shedform-optional-text',
);
$shedform_css_vars = array();
foreach ( $shedform_color_map as $shedform_ck => $shedform_cv ) {
	$shedform_val = trim( $settings[ $shedform_ck ] ?? '' );
	if ( '' !== $shedform_val ) {
		$shedform_css_vars[] = $shedform_cv . ':' . esc_attr( $shedform_val );
	}
}
if ( $shedform_css_vars ) {
	$shedform_style_parts[] = '.shedform-form-wrap[data-shedform-id="' . absint( $form_id ) . '"]{' . implode( ';', $shedform_css_vars ) . '}';
}
$shedform_custom_css = trim( $settings['custom_css'] ?? '' );
if ( '' !== $shedform_custom_css ) {
	$shedform_style_parts[] = $shedform_custom_css; // sanitized on save
}
if ( $shedform_style_parts ) {
	echo '<style>' . implode( "\n", $shedform_style_parts ) . '</style>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- sanitized on save via wp_strip_all_tags
}
?>
<div class="shedform-form-wrap shedform-step-input" data-shedform-id="<?php echo absint( $form_id ); ?>"<?php
if ( ( $settings['expiry_enabled'] ?? '0' ) === '1' ) {
	if ( ! empty( $settings['expiry_end'] ) ) {
		echo ' data-shedform-expiry-end="' . esc_attr( $settings['expiry_end'] ) . '"';
	}
	if ( ! empty( $settings['expiry_after_message'] ) ) {
		echo ' data-shedform-expiry-msg="' . esc_attr( $settings['expiry_after_message'] ) . '"';
	}
}
$shedform_max_w = trim( $settings['form_max_width'] ?? '' );
if ( $shedform_max_w !== '' ) {
	echo ' style="max-width:' . esc_attr( $shedform_max_w ) . ';"';
}
?>>

	<?php if ( ! empty( $errors['general'] ) ) : ?>
		<div class="shedform-error-general">
			<p><?php echo esc_html( $errors['general'] ); ?></p>
		</div>
	<?php endif; ?>

	<form method="post" action="" enctype="multipart/form-data">
		<?php wp_nonce_field( 'shedform_input_' . $form_id, 'shedform_nonce' ); ?>
		<input type="hidden" name="shedform_step" value="confirm">
		<input type="hidden" name="shedform_form_id" value="<?php echo esc_attr( $form_id ); ?>">
		<?php /* ハニーポット: ボットは自動的にここを埋める。正常ユーザーには非表示。 */ ?>
		<div class="shedform-hp" aria-hidden="true" style="position:absolute;left:-9999px;width:1px;height:1px;overflow:hidden;" tabindex="-1">
			<label for="shedform_confirm_name_<?php echo esc_attr( $form_id ); ?>"><?php esc_html_e( 'Please leave this field empty', 'shed-form' ); ?></label>
			<input type="text" name="shedform_confirm_name" id="shedform_confirm_name_<?php echo esc_attr( $form_id ); ?>" value="" tabindex="-1" autocomplete="off">
		</div>

		<?php // hidden フィールドを出力（動的変数を解決） ?>
		<?php foreach ( $hidden_fields as $hf ) :
			$hf_key = $hf['field_key'];
			$hf_val = $values[ $hf_key ] ?? '';
			if ( empty( $hf_val ) ) {
				// URL パラメーター（許可された値のみ）、なければ初期値
				$hf_url = shedform_url_param_value( $hf, shedform_get_query_params() );
				if ( is_string( $hf_url ) ) {
					$hf_val = $hf_url;
				} else {
					$hf_extras  = json_decode( $hf['extras'] ?? '{}', true ) ?: [];
					$hf_default = $hf['default_value'] ?? $hf_extras['default_value'] ?? '';
					$hf_val     = shedform_resolve_dynamic_value( $hf_default );
				}
			}
		?>
			<input type="hidden" name="<?php echo esc_attr( $hf_key ); ?>" value="<?php echo esc_attr( $hf_val ); ?>">
		<?php endforeach; ?>

		<?php
		// フォーム説明文（入力画面のみ表示）
		$form_description = $settings['form_description'] ?? '';
		if ( ! empty( trim( $form_description ) ) ) :
		?>
		<div class="shedform-form-description">
			<?php echo wp_kses_post( $form_description ); ?>
		</div>
		<?php endif; ?>

		<?php
		// Turnstile: 表示位置（送信ボタンの直前 / 同意チェックボックスの後）。
		$turnstile_active    = shedform_turnstile_enabled( $form_id ) && function_exists( 'shedturn_enqueue_script' );
		$turnstile_after_row = $turnstile_active ? shedform_turnstile_after_row_id( $rows, $fields_by_row, (string) ( $settings['turnstile_position'] ?? 'before_submit' ) ) : 0;
		$turnstile_rendered  = false;
		?>

		<?php
		// 条件分岐: 現在の入力値（確認画面から戻った場合はセッション値）に基づいて
		// 各ターゲットフィールドの初期表示状態を導出する。
		// 値なし → action='show' ターゲットは非表示、action='hide' ターゲットは表示（初回ロード）
		// 値あり → 実際の値でマッチング評価（確認画面→戻るで正しく復元）
		$_sf_condition_state = []; // field_key => true（非表示）| false（表示）
		// URL パラメーター・初期値で選択済みの起点も、最初から表示状態に反映する
		foreach ( shedform_compute_condition_visibility( $fields, shedform_initial_values( $fields, $values ) ) as $_sf_tgt => $_sf_visible ) {
			$_sf_condition_state[ $_sf_tgt ] = ! $_sf_visible;
		}

		// 条件ターゲットはその評価結果を優先。非ターゲットは condition_default にフォールバック。
		$shedform_is_field_hidden = function ( string $field_key, array $extras ) use ( $_sf_condition_state ): bool {
			if ( isset( $_sf_condition_state[ $field_key ] ) ) {
				return $_sf_condition_state[ $field_key ];
			}
			return ( $extras['condition_default'] ?? '' ) === 'hidden';
		};
		?>

		<?php if ( $layout_style === 'table' ) : ?>
			<?php // テーブル型レイアウト ?>
			<table class="shedform-form-table">
			<?php foreach ( $rows as $row ) :
				$row_id      = (int) $row['id'];
				$columns     = $row['columns'] ?? 'full';
				$row_fields  = $fields_by_row[ $row_id ] ?? [];
				$row_fields  = array_filter( $row_fields, fn( $f ) => $f['field_type'] !== 'hidden' );
				if ( empty( $row_fields ) ) continue;
				$first_field = reset( $row_fields );
				$row_display_label = ! empty( $row['row_label'] ) ? $row['row_label'] : $first_field['label'];
				$required    = (bool) $first_field['required'];
				$distributed = shedform_distribute_row_errors( $form_id, array_values( $row_fields ), $errors );
				$has_error   = ! empty( $distributed['individual'] ) || ! empty( $distributed['row'] );
				$row_field_key   = ( count( $row_fields ) === 1 ) ? $first_field['field_key'] : '';
				$row_extras      = json_decode( $first_field['extras'] ?? '{}', true ) ?: [];
				$multi_field_row = count( $row_fields ) > 1;
				$row_cond_hidden = array_reduce(
					array_values( $row_fields ),
					function ( $carry, $f ) use ( $shedform_is_field_hidden ) {
						$e = json_decode( $f['extras'] ?? '{}', true ) ?: [];
						return $carry && $shedform_is_field_hidden( $f['field_key'], $e );
					},
					true
				);
			?>
				<tr class="shedform-row<?php echo $has_error ? ' shedform-has-error' : ''; ?>"<?php if ( $row_field_key ) : ?> data-shedform-field="<?php echo esc_attr( $row_field_key ); ?>"<?php endif; ?><?php if ( $row_cond_hidden ) : ?> style="display:none;"<?php endif; ?>>
					<th class="shedform-label-cell" style="width: <?php echo esc_attr( $label_width ); ?>">
						<div class="shedform-label-inner">
							<span><?php echo esc_html( $row_display_label ); ?></span>
							<?php echo Shedform_Form::render_badge( $required, $required_badge, $optional_badge, $required_text, $optional_text ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- function returns escaped HTML ?>
						</div>
					</th>
					<td class="shedform-field-cell">
						<div class="shedform-row-wrap">
							<?php if ( count( $row_fields ) > 1 || $columns !== 'full' ) : ?>
								<div class="shedform-cols shedform-cols-<?php echo esc_attr( $columns ); ?>">
									<?php foreach ( $row_fields as $field ) :
										$col_extras = json_decode( $field['extras'] ?? '{}', true ) ?: [];
										$col_hidden = $multi_field_row && $shedform_is_field_hidden( $field['field_key'], $col_extras );
									?>
										<div class="shedform-col"<?php if ( $multi_field_row ) : ?> data-shedform-field="<?php echo esc_attr( $field['field_key'] ); ?>"<?php if ( $col_hidden ) : ?> style="display:none;"<?php endif; ?><?php endif; ?>>
											<?php shedform_render_field_input( $field, $values, $errors ); ?>
											<?php if ( ! empty( $distributed['individual'][ $field['field_key'] ] ) ) : ?>
												<p class="shedform-error-msg"><?php echo esc_html( $distributed['individual'][ $field['field_key'] ] ); ?></p>
											<?php endif; ?>
										</div>
									<?php endforeach; ?>
								</div>
							<?php else : ?>
								<?php shedform_render_field_input( $first_field, $values, $errors ); ?>
								<?php if ( ! empty( $distributed['individual'][ $first_field['field_key'] ] ) ) : ?>
									<p class="shedform-error-msg"><?php echo esc_html( $distributed['individual'][ $first_field['field_key'] ] ); ?></p>
								<?php endif; ?>
							<?php endif; ?>
							<?php if ( ! empty( $distributed['row'] ) ) : ?>
								<div class="shedform-row-errors">
									<?php foreach ( $distributed['row'] as $err_msg ) : ?>
										<p class="shedform-error-msg"><?php echo esc_html( $err_msg ); ?></p>
									<?php endforeach; ?>
								</div>
							<?php endif; ?>
						</div>
					</td>
				</tr>
			<?php
			if ( $turnstile_active && ! $turnstile_rendered && $row_id === $turnstile_after_row ) {
				shedform_render_turnstile_widget( $settings, 'tr' );
				$turnstile_rendered = true;
			}
			?>
			<?php endforeach; ?>
			</table>

		<?php elseif ( $layout_style === 'stacked' ) : ?>
			<?php // スタック型レイアウト ?>
			<div class="shedform-form-stacked">
			<?php foreach ( $rows as $row ) :
				$row_id     = (int) $row['id'];
				$columns    = $row['columns'] ?? 'full';
				$row_fields = $fields_by_row[ $row_id ] ?? [];
				$row_fields = array_filter( $row_fields, fn( $f ) => $f['field_type'] !== 'hidden' );
				if ( empty( $row_fields ) ) continue;
				$distributed = shedform_distribute_row_errors( $form_id, array_values( $row_fields ), $errors );
				$has_error   = ! empty( $distributed['individual'] ) || ! empty( $distributed['row'] );
				// 行内の全フィールドが初期非表示なら行ごと隠す（JS 実行前の空行フラッシュを防ぐ）
				$stacked_row_all_hidden = array_reduce(
					array_values( $row_fields ),
					function ( $carry, $f ) use ( $shedform_is_field_hidden ) {
						$e = json_decode( $f['extras'] ?? '{}', true ) ?: [];
						return $carry && $shedform_is_field_hidden( $f['field_key'], $e );
					},
					true
				);
			?>
				<div class="shedform-row<?php echo $has_error ? ' shedform-has-error' : ''; ?>"<?php if ( $stacked_row_all_hidden ) echo ' style="display:none;"'; ?>>
					<div class="shedform-cols shedform-cols-<?php echo esc_attr( $columns ); ?>">
						<?php foreach ( $row_fields as $field ) :
							$key      = $field['field_key'];
							$required = (bool) $field['required'];
							$f_extras = json_decode( $field['extras'] ?? '{}', true ) ?: [];
							$f_cond_hidden = $shedform_is_field_hidden( $key, $f_extras );
						?>
							<div class="shedform-col">
								<div class="shedform-field<?php echo ! empty( $distributed['individual'][ $key ] ) ? ' shedform-has-error' : ''; ?>" data-shedform-field="<?php echo esc_attr( $key ); ?>"<?php if ( $f_cond_hidden ) : ?> style="display:none;"<?php endif; ?>>
									<label class="shedform-label" for="shedform-<?php echo esc_attr( $key ); ?>">
										<?php echo esc_html( $field['label'] ); ?>
										<?php echo Shedform_Form::render_badge( $required, $required_badge, $optional_badge, $required_text, $optional_text ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- function returns escaped HTML ?>
									</label>
									<?php shedform_render_field_input( $field, $values, $errors ); ?>
									<?php if ( ! empty( $distributed['individual'][ $key ] ) ) : ?>
										<p class="shedform-error-msg"><?php echo esc_html( $distributed['individual'][ $key ] ); ?></p>
									<?php endif; ?>
								</div>
							</div>
						<?php endforeach; ?>
					</div>
					<?php if ( ! empty( $distributed['row'] ) ) : ?>
						<div class="shedform-row-errors">
							<?php foreach ( $distributed['row'] as $err_msg ) : ?>
								<p class="shedform-error-msg"><?php echo esc_html( $err_msg ); ?></p>
							<?php endforeach; ?>
						</div>
					<?php endif; ?>
				</div>
			<?php
			if ( $turnstile_active && ! $turnstile_rendered && $row_id === $turnstile_after_row ) {
				shedform_render_turnstile_widget( $settings, 'div' );
				$turnstile_rendered = true;
			}
			?>
			<?php endforeach; ?>
			</div>

		<?php elseif ( $layout_style === 'dl' ) : ?>
			<?php // DL型レイアウト ?>
			<dl class="shedform-form-dl">
			<?php foreach ( $rows as $row ) :
				$row_id      = (int) $row['id'];
				$columns     = $row['columns'] ?? 'full';
				$row_fields  = $fields_by_row[ $row_id ] ?? [];
				$row_fields  = array_filter( $row_fields, fn( $f ) => $f['field_type'] !== 'hidden' );
				if ( empty( $row_fields ) ) continue;
				$first_field = reset( $row_fields );
				$row_display_label = ! empty( $row['row_label'] ) ? $row['row_label'] : $first_field['label'];
				$required    = (bool) $first_field['required'];
				$distributed = shedform_distribute_row_errors( $form_id, array_values( $row_fields ), $errors );
				$has_error   = ! empty( $distributed['individual'] ) || ! empty( $distributed['row'] );
				$row_field_key   = ( count( $row_fields ) === 1 ) ? $first_field['field_key'] : '';
				$row_extras      = json_decode( $first_field['extras'] ?? '{}', true ) ?: [];
				$multi_field_row = count( $row_fields ) > 1;
				$row_cond_hidden = array_reduce(
					array_values( $row_fields ),
					function ( $carry, $f ) use ( $shedform_is_field_hidden ) {
						$e = json_decode( $f['extras'] ?? '{}', true ) ?: [];
						return $carry && $shedform_is_field_hidden( $f['field_key'], $e );
					},
					true
				);
			?>
				<div class="shedform-row<?php echo $has_error ? ' shedform-has-error' : ''; ?>"<?php if ( $row_field_key ) : ?> data-shedform-field="<?php echo esc_attr( $row_field_key ); ?>"<?php endif; ?><?php if ( $row_cond_hidden ) : ?> style="display:none;"<?php endif; ?>>
					<div class="shedform-row-dl-inner">
						<dt class="shedform-dt" style="width: <?php echo esc_attr( $label_width ); ?>">
							<?php echo esc_html( $row_display_label ); ?>
							<?php echo Shedform_Form::render_badge( $required, $required_badge, $optional_badge, $required_text, $optional_text ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- function returns escaped HTML ?>
						</dt>
						<dd class="shedform-dd">
							<div class="shedform-row-wrap">
							<?php if ( count( $row_fields ) > 1 || $columns !== 'full' ) : ?>
								<div class="shedform-cols shedform-cols-<?php echo esc_attr( $columns ); ?>">
									<?php foreach ( $row_fields as $field ) :
										$col_extras = json_decode( $field['extras'] ?? '{}', true ) ?: [];
										$col_hidden = $multi_field_row && $shedform_is_field_hidden( $field['field_key'], $col_extras );
									?>
										<div class="shedform-col"<?php if ( $multi_field_row ) : ?> data-shedform-field="<?php echo esc_attr( $field['field_key'] ); ?>"<?php if ( $col_hidden ) : ?> style="display:none;"<?php endif; ?><?php endif; ?>>
											<?php shedform_render_field_input( $field, $values, $errors ); ?>
											<?php if ( ! empty( $distributed['individual'][ $field['field_key'] ] ) ) : ?>
												<p class="shedform-error-msg"><?php echo esc_html( $distributed['individual'][ $field['field_key'] ] ); ?></p>
											<?php endif; ?>
										</div>
									<?php endforeach; ?>
								</div>
							<?php else : ?>
								<?php shedform_render_field_input( $first_field, $values, $errors ); ?>
								<?php if ( ! empty( $distributed['individual'][ $first_field['field_key'] ] ) ) : ?>
									<p class="shedform-error-msg"><?php echo esc_html( $distributed['individual'][ $first_field['field_key'] ] ); ?></p>
								<?php endif; ?>
							<?php endif; ?>
							<?php if ( ! empty( $distributed['row'] ) ) : ?>
								<div class="shedform-row-errors">
									<?php foreach ( $distributed['row'] as $err_msg ) : ?>
										<p class="shedform-error-msg"><?php echo esc_html( $err_msg ); ?></p>
									<?php endforeach; ?>
								</div>
							<?php endif; ?>
							</div>
						</dd>
					</div>
				</div>
			<?php
			if ( $turnstile_active && ! $turnstile_rendered && $row_id === $turnstile_after_row ) {
				shedform_render_turnstile_widget( $settings, 'div' );
				$turnstile_rendered = true;
			}
			?>
			<?php endforeach; ?>
			</dl>

		<?php else : ?>
			<?php // インライン型レイアウト ?>
			<div class="shedform-form-inline">
			<?php foreach ( $rows as $row ) :
				$row_id      = (int) $row['id'];
				$columns     = $row['columns'] ?? 'full';
				$row_fields  = $fields_by_row[ $row_id ] ?? [];
				$row_fields  = array_filter( $row_fields, fn( $f ) => $f['field_type'] !== 'hidden' );
				if ( empty( $row_fields ) ) continue;
				$first_field = reset( $row_fields );
				$row_display_label = ! empty( $row['row_label'] ) ? $row['row_label'] : $first_field['label'];
				$required    = (bool) $first_field['required'];
				$distributed = shedform_distribute_row_errors( $form_id, array_values( $row_fields ), $errors );
				$has_error   = ! empty( $distributed['individual'] ) || ! empty( $distributed['row'] );
				$row_field_key   = ( count( $row_fields ) === 1 ) ? $first_field['field_key'] : '';
				$row_extras      = json_decode( $first_field['extras'] ?? '{}', true ) ?: [];
				$multi_field_row = count( $row_fields ) > 1;
				$row_cond_hidden = array_reduce(
					array_values( $row_fields ),
					function ( $carry, $f ) use ( $shedform_is_field_hidden ) {
						$e = json_decode( $f['extras'] ?? '{}', true ) ?: [];
						return $carry && $shedform_is_field_hidden( $f['field_key'], $e );
					},
					true
				);
			?>
				<div class="shedform-row<?php echo $has_error ? ' shedform-has-error' : ''; ?>"<?php if ( $row_field_key ) : ?> data-shedform-field="<?php echo esc_attr( $row_field_key ); ?>"<?php endif; ?><?php if ( $row_cond_hidden ) : ?> style="display:none;"<?php endif; ?>>
					<label class="shedform-inline-label" style="width: <?php echo esc_attr( $label_width ); ?>">
						<?php echo esc_html( $row_display_label ); ?>
						<?php echo Shedform_Form::render_badge( $required, $required_badge, $optional_badge, $required_text, $optional_text ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- function returns escaped HTML ?>
					</label>
					<div class="shedform-inline-field">
						<div class="shedform-row-wrap">
							<?php if ( count( $row_fields ) > 1 || $columns !== 'full' ) : ?>
								<div class="shedform-cols shedform-cols-<?php echo esc_attr( $columns ); ?>">
									<?php foreach ( $row_fields as $field ) :
										$col_extras = json_decode( $field['extras'] ?? '{}', true ) ?: [];
										$col_hidden = $multi_field_row && $shedform_is_field_hidden( $field['field_key'], $col_extras );
									?>
										<div class="shedform-col"<?php if ( $multi_field_row ) : ?> data-shedform-field="<?php echo esc_attr( $field['field_key'] ); ?>"<?php if ( $col_hidden ) : ?> style="display:none;"<?php endif; ?><?php endif; ?>>
											<?php shedform_render_field_input( $field, $values, $errors ); ?>
											<?php if ( ! empty( $distributed['individual'][ $field['field_key'] ] ) ) : ?>
												<p class="shedform-error-msg"><?php echo esc_html( $distributed['individual'][ $field['field_key'] ] ); ?></p>
											<?php endif; ?>
										</div>
									<?php endforeach; ?>
								</div>
							<?php else : ?>
								<?php shedform_render_field_input( $first_field, $values, $errors ); ?>
								<?php if ( ! empty( $distributed['individual'][ $first_field['field_key'] ] ) ) : ?>
									<p class="shedform-error-msg"><?php echo esc_html( $distributed['individual'][ $first_field['field_key'] ] ); ?></p>
								<?php endif; ?>
							<?php endif; ?>
							<?php if ( ! empty( $distributed['row'] ) ) : ?>
								<div class="shedform-row-errors">
									<?php foreach ( $distributed['row'] as $err_msg ) : ?>
										<p class="shedform-error-msg"><?php echo esc_html( $err_msg ); ?></p>
									<?php endforeach; ?>
								</div>
							<?php endif; ?>
						</div>
					</div>
				</div>
			<?php
			if ( $turnstile_active && ! $turnstile_rendered && $row_id === $turnstile_after_row ) {
				shedform_render_turnstile_widget( $settings, 'div' );
				$turnstile_rendered = true;
			}
			?>
			<?php endforeach; ?>
			</div>

		<?php endif; ?>

		<?php // rowに属さないフィールドのフォールバック ?>
		<?php if ( ! empty( $fields_by_row[0] ) ) :
			$orphan_fields = array_filter( $fields_by_row[0], fn( $f ) => $f['field_type'] !== 'hidden' );
			foreach ( $orphan_fields as $field ) :
				$key       = $field['field_key'];
				$required  = (bool) $field['required'];
				$has_error = ! empty( $errors[ $key ] );
		?>
			<div class="shedform-field<?php echo $has_error ? ' shedform-has-error' : ''; ?>" data-shedform-field="<?php echo esc_attr( $key ); ?>">
				<label class="shedform-label" for="shedform-<?php echo esc_attr( $key ); ?>">
					<?php echo esc_html( $field['label'] ); ?>
					<?php echo Shedform_Form::render_badge( $required, $required_badge, $optional_badge, $required_text, $optional_text ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- function returns escaped HTML ?>
				</label>
				<?php shedform_render_field_input( $field, $values, $errors ); ?>
				<?php if ( $has_error ) : ?>
					<p class="shedform-error-msg"><?php echo esc_html( $errors[ $key ] ); ?></p>
				<?php endif; ?>
			</div>
		<?php
			endforeach;
		endif; ?>

		<?php
		// 同意の後に出していない場合（既定・同意の項目がない場合）は、送信ボタンの直前に出す。
		if ( $turnstile_active && ! $turnstile_rendered ) {
			shedform_render_turnstile_widget( $settings, 'div' );
			$turnstile_rendered = true;
		}
		?>

		<div class="shedform-actions">
			<button type="submit" class="shedform-btn shedform-btn-primary"
				<?php if ( $turnstile_active ) echo esc_attr( 'disabled' ); ?>>
				<?php echo esc_html( $settings['btn_confirm'] ?? __( '確認画面へ', 'shed-form' ) ); ?>
			</button>
		</div>
		<?php echo shedform_render_credit(); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- function returns escaped HTML ?>
	</form>
</div>
