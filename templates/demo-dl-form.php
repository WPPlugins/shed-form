<?php
defined( 'ABSPATH' ) || exit;

/**
 * DL型レイアウト デモフォーム
 * ショートコード: [shedform_demo_dl]
 * 送信ボタンは disabled（レイアウト確認専用）
 */
?>
<div class="shedform-form-wrap">
<form method="post" action="">

<dl class="shedform-form-dl">

	<!-- 行1: 姓 / 名（half） -->
	<div class="shedform-row">
		<dt class="shedform-dt" style="width:30%">
			お名前
			<span class="shedform-badge shedform-badge-required">必須</span>
		</dt>
		<dd class="shedform-dd">
			<div class="shedform-cols shedform-cols-half">
				<div class="shedform-col">
					<input type="text" name="shedform_last_name" class="shedform-input" placeholder="姓">
				</div>
				<div class="shedform-col">
					<input type="text" name="shedform_first_name" class="shedform-input" placeholder="名">
				</div>
			</div>
		</dd>
	</div>

	<!-- 行2: セイ / メイ（half） -->
	<div class="shedform-row">
		<dt class="shedform-dt" style="width:30%">
			フリガナ
			<span class="shedform-badge shedform-badge-required">必須</span>
		</dt>
		<dd class="shedform-dd">
			<div class="shedform-cols shedform-cols-half">
				<div class="shedform-col">
					<input type="text" name="shedform_last_kana" class="shedform-input" placeholder="セイ">
				</div>
				<div class="shedform-col">
					<input type="text" name="shedform_first_kana" class="shedform-input" placeholder="メイ">
				</div>
			</div>
		</dd>
	</div>

	<!-- 行3: メールアドレス（full） -->
	<div class="shedform-row">
		<dt class="shedform-dt" style="width:30%">
			メールアドレス
			<span class="shedform-badge shedform-badge-required">必須</span>
		</dt>
		<dd class="shedform-dd">
			<input type="email" name="shedform_email" class="shedform-input" placeholder="example@example.com">
		</dd>
	</div>

	<!-- 行4: メールアドレス確認（full） -->
	<div class="shedform-row">
		<dt class="shedform-dt" style="width:30%">
			メールアドレス（確認）
			<span class="shedform-badge shedform-badge-required">必須</span>
		</dt>
		<dd class="shedform-dd">
			<input type="email" name="shedform_email_confirm" class="shedform-input" placeholder="example@example.com">
		</dd>
	</div>

	<!-- 行5: 郵便番号 / 都道府県（one-two） -->
	<div class="shedform-row">
		<dt class="shedform-dt" style="width:30%">
			郵便番号・都道府県
			<span class="shedform-badge shedform-badge-required">必須</span>
		</dt>
		<dd class="shedform-dd">
			<div class="shedform-cols shedform-cols-one-two">
				<div class="shedform-col">
					<input type="text" name="shedform_zipcode" class="shedform-input" placeholder="例：100-0001">
				</div>
				<div class="shedform-col">
					<input type="text" name="shedform_prefecture" class="shedform-input" placeholder="都道府県">
				</div>
			</div>
		</dd>
	</div>

	<!-- 行6: 市区町村・番地（full） -->
	<div class="shedform-row">
		<dt class="shedform-dt" style="width:30%">
			市区町村・番地
			<span class="shedform-badge shedform-badge-required">必須</span>
		</dt>
		<dd class="shedform-dd">
			<input type="text" name="shedform_address1" class="shedform-input" placeholder="例：千代田区千代田1-1">
		</dd>
	</div>

	<!-- 行7: 建物名・部屋番号（full） -->
	<div class="shedform-row">
		<dt class="shedform-dt" style="width:30%">
			建物名・部屋番号
			<span class="shedform-badge shedform-badge-optional">任意</span>
		</dt>
		<dd class="shedform-dd">
			<input type="text" name="shedform_address2" class="shedform-input" placeholder="例：〇〇マンション 101号室">
		</dd>
	</div>

	<!-- 行8: 電話番号（full） -->
	<div class="shedform-row">
		<dt class="shedform-dt" style="width:30%">
			電話番号
			<span class="shedform-badge shedform-badge-optional">任意</span>
		</dt>
		<dd class="shedform-dd">
			<input type="tel" name="shedform_tel" class="shedform-input" placeholder="例：03-1234-5678">
		</dd>
	</div>

	<!-- 行9: お問い合わせ種別（checkbox・複数選択） -->
	<div class="shedform-row">
		<dt class="shedform-dt" style="width:30%">
			お問い合わせ種別
			<span class="shedform-badge shedform-badge-optional">任意</span>
		</dt>
		<dd class="shedform-dd">
			<div class="shedform-checkbox-group">
				<label class="shedform-checkbox-label">
					<input type="checkbox" name="shedform_category[]" value="web" class="shedform-checkbox-input">
					<span>Webサイト制作</span>
				</label>
				<label class="shedform-checkbox-label">
					<input type="checkbox" name="shedform_category[]" value="plugin" class="shedform-checkbox-input">
					<span>プラグイン開発</span>
				</label>
				<label class="shedform-checkbox-label">
					<input type="checkbox" name="shedform_category[]" value="custom" class="shedform-checkbox-input">
					<span>カスタム依頼</span>
				</label>
				<label class="shedform-checkbox-label">
					<input type="checkbox" name="shedform_category[]" value="other" class="shedform-checkbox-input">
					<span>その他</span>
				</label>
			</div>
		</dd>
	</div>

	<!-- 行10: お問い合わせ内容（textarea・full） -->
	<div class="shedform-row">
		<dt class="shedform-dt" style="width:30%">
			お問い合わせ内容
			<span class="shedform-badge shedform-badge-required">必須</span>
		</dt>
		<dd class="shedform-dd">
			<textarea name="shedform_message" class="shedform-textarea" rows="6" placeholder="お問い合わせ内容をご記入ください。"></textarea>
		</dd>
	</div>

	<!-- 行11: 個人情報の取り扱い（consent） -->
	<div class="shedform-row">
		<dt class="shedform-dt" style="width:30%">
			個人情報の取り扱い
			<span class="shedform-badge shedform-badge-required">必須</span>
		</dt>
		<dd class="shedform-dd">
			<div class="shedform-field shedform-field-consent">
				<label class="shedform-consent-label">
					<input
						type="checkbox"
						name="shedform_consent"
						value="1"
						class="shedform-consent-input"
					>
					<span class="shedform-consent-text">
						<a href="#" target="_blank" class="shedform-consent-link" rel="noopener noreferrer">プライバシーポリシー</a>
						に同意します。
					</span>
				</label>
			</div>
		</dd>
	</div>

	<!-- 行12: 利用規約（consent + スクロール強制） -->
	<div class="shedform-row">
		<dt class="shedform-dt" style="width:30%">
			利用規約
			<span class="shedform-badge shedform-badge-required">必須</span>
		</dt>
		<dd class="shedform-dd">
			<div class="shedform-field shedform-field-consent shedform-consent-scroll-required">
				<div class="shedform-consent-scroll-box" data-shedform-scroll-target="shedform_terms">
					<div class="shedform-consent-scroll-content">
						第1条（目的）<br>
						本利用規約は、WP Shed（以下「当サイト」）が提供するサービスの利用条件を定めるものです。<br><br>
						第2条（禁止事項）<br>
						ユーザーは以下の行為を行ってはなりません。<br>
						・法令または公序良俗に違反する行為<br>
						・当サイトのサービスの運営を妨害する行為<br>
						・不正アクセスを行う行為<br><br>
						第3条（免責事項）<br>
						当サイトは、提供するコンテンツについて正確性・完全性を保証するものではありません。<br><br>
						第4条（個人情報の取り扱い）<br>
						当サイトは、プライバシーポリシーに従い個人情報を適切に管理します。<br><br>
						第5条（規約の変更）<br>
						当サイトは、必要に応じて本規約を変更することができます。変更後の規約はサイト上に掲示した時点から効力を持ちます。<br><br>
						※ 最後までスクロールすると同意チェックボックスが有効になります。
					</div>
				</div>
				<p class="shedform-consent-scroll-notice">上記をすべてお読みいただいた後、同意してください。</p>
				<label class="shedform-consent-label">
					<input
						type="checkbox"
						name="shedform_terms"
						value="1"
						class="shedform-consent-input"
						disabled
					>
					<span class="shedform-consent-text">利用規約に同意します。</span>
				</label>
			</div>
		</dd>
	</div>

</dl>

<div class="shedform-actions">
	<button type="submit" class="shedform-btn shedform-btn-primary" disabled>
		確認画面へ（デモ）
	</button>
</div>
<?php echo shedform_render_credit(); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- function returns escaped HTML ?>

</form>
</div>
