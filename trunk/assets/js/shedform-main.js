/**
 * WP Shed Form - v0.6.0
 */
(function () {
	'use strict';

	// Turnstile検証完了コールバック（グローバルスコープに公開）
	window.shedform_turnstile_ready = function () {
		var forms = document.querySelectorAll('.shedform-form-wrap form');
		forms.forEach(function (form) {
			var btn = form.querySelector('.shedform-btn-primary[disabled]');
			if (btn) btn.disabled = false;
		});
	};

	document.addEventListener('DOMContentLoaded', function () {
		shedform_init_expiry_guard();
		shedform_init_double_submit_guard();
		shedform_init_zipcode();
		shedform_init_conditions();
		shedform_init_consent_scroll();
		shedform_init_file_validation();
	});

	// CDNキャッシュ対策: クライアント側で有効期限を再チェック
	function shedform_init_expiry_guard() {
		var wraps = document.querySelectorAll('.shedform-form-wrap[data-shedform-expiry-end]');
		wraps.forEach(function (wrap) {
			var end = wrap.getAttribute('data-shedform-expiry-end');
			if (!end) return;

			var endDate = new Date(end);
			var now = new Date();
			if (now > endDate) {
				var msg = wrap.getAttribute('data-shedform-expiry-msg') || 'このフォームの受付は終了しました。';
				var div = document.createElement('div');
				div.className = 'shedform-expiry-message';
				div.innerHTML = msg;
				wrap.parentNode.replaceChild(div, wrap);
			}
		});
	}

	// 送信ボタンの二重クリック防止
	function shedform_init_double_submit_guard() {
		var forms = document.querySelectorAll('.shedform-form-wrap form');
		forms.forEach(function (form) {
			form.addEventListener('submit', function () {
				var buttons = form.querySelectorAll('.shedform-btn');
				buttons.forEach(function (btn) {
					btn.disabled = true;
				});
				setTimeout(function () {
					buttons.forEach(function (btn) {
						btn.disabled = false;
					});
				}, 3000);
			});
		});
	}

	// 郵便番号→住所自動入力
	function shedform_init_zipcode() {
		document.querySelectorAll('[data-shedform-zipcode]').forEach(function (input) {
			input.addEventListener('change', function () {
				var zip = this.value.replace(/[^0-9]/g, '');
				var targetsJson = this.dataset.shedformZipcodeTargets || '{}';
				var targets;
				try {
					targets = JSON.parse(targetsJson);
				} catch (e) {
					return;
				}

				if (zip.length !== 7) return;

				fetch('https://zipcloud.ibsnet.co.jp/api/search?zipcode=' + zip)
					.then(function (res) { return res.json(); })
					.then(function (data) {
						if (data.status !== 200 || !data.results) {
							shedform_show_zipcode_error(input);
							return;
						}

						var result = data.results[0];
						Object.keys(targets).forEach(function (apiKey) {
							var fieldKey = targets[apiKey];
							var el = document.querySelector('[name="' + fieldKey + '"]');
							if (el) el.value = result[apiKey] || '';
						});

						// エラーメッセージを消す
						shedform_clear_zipcode_error(input);
					})
					.catch(function (e) {
						console.error('[Shed Form] 郵便番号検索エラー', e);
					});
			});
		});
	}

	function shedform_show_zipcode_error(input) {
		shedform_clear_zipcode_error(input);
		var msg = (typeof shedformData !== 'undefined' && shedformData.zipcode_not_found)
			? shedformData.zipcode_not_found
			: '住所が見つかりませんでした。';
		var p = document.createElement('p');
		p.className = 'shedform-error-msg shedform-zipcode-error';
		p.textContent = msg;
		input.parentNode.appendChild(p);
	}

	function shedform_clear_zipcode_error(input) {
		var existing = input.parentNode.querySelector('.shedform-zipcode-error');
		if (existing) existing.remove();
	}

	// スクロール強制の同意チェックボックス
	function shedform_init_consent_scroll() {
		document.querySelectorAll('.shedform-consent-scroll-box').forEach(function (box) {
			var targetName = box.dataset.shedformScrollTarget;
			var input = document.querySelector('[name="' + targetName + '"]');

			if (!input) return;

			box.addEventListener('scroll', function () {
				var scrolled = box.scrollTop + box.clientHeight;
				var total = box.scrollHeight;

				if (scrolled >= total - 10) {
					input.disabled = false;
					box.classList.add('shedform-scroll-completed');
				}
			});
		});
	}

	// ファイル添付バリデーション
	function shedform_init_file_validation() {
		document.querySelectorAll('.shedform-file-input').forEach(function (input) {
			input.addEventListener('change', function () {
				var maxSize = parseInt(input.dataset.maxSize, 10) || 5;
				var maxFiles = parseInt(input.dataset.maxFiles, 10) || 3;
				var accept = (input.getAttribute('accept') || '').split(',').map(function (e) {
					return e.trim().toLowerCase().replace(/^\./, '');
				});
				var preview = input.closest('.shedform-file-field').querySelector('.shedform-file-preview');
				if (preview) preview.innerHTML = '';

				var files = input.files;
				if (!files || files.length === 0) return;

				if (files.length > maxFiles) {
					alert(maxFiles + 'ファイルまで選択できます。');
					input.value = '';
					return;
				}

				var hasError = false;
				for (var i = 0; i < files.length; i++) {
					var file = files[i];
					var ext = file.name.split('.').pop().toLowerCase();

					if (accept.length > 0 && accept[0] !== '' && accept.indexOf(ext) === -1) {
						alert('「' + file.name + '」は許可されていないファイル形式です。');
						hasError = true;
						break;
					}

					if (file.size > maxSize * 1024 * 1024) {
						alert('「' + file.name + '」はファイルサイズが' + maxSize + 'MBを超えています。');
						hasError = true;
						break;
					}

					if (preview) {
						var span = document.createElement('span');
						span.className = 'shedform-file-name';
						span.textContent = file.name + ' (' + (file.size / 1024 / 1024).toFixed(2) + 'MB)';
						preview.appendChild(span);
					}
				}

				if (hasError) {
					input.value = '';
					if (preview) preview.innerHTML = '';
				}
			});
		});
	}

	// 条件分岐
	function shedform_init_conditions() {
		document.querySelectorAll('[data-shedform-conditions]').forEach(function (trigger) {
			var conditions;
			try {
				conditions = JSON.parse(trigger.dataset.shedformConditions);
			} catch (e) {
				return;
			}

			var handler = function () {
				var selected;
				if (trigger.type === 'checkbox') {
					selected = Array.from(
						document.querySelectorAll('[name="' + trigger.name + '"]:checked')
					).map(function (el) { return el.value; });
				} else if (trigger.type === 'radio') {
					var checkedRadio = document.querySelector('[name="' + trigger.name + '"]:checked');
					selected = checkedRadio ? [checkedRadio.value] : [];
				} else {
					selected = [trigger.value];
				}

				conditions.forEach(function (cond) {
					var matched = selected.indexOf(cond.trigger_value) !== -1;
					var show = cond.action === 'show' ? matched : !matched;

					cond.targets.forEach(function (fieldKey) {
						var wrap = document.querySelector('[data-shedform-field="' + fieldKey + '"]');
						if (!wrap) return;
						wrap.style.display = show ? '' : 'none';
						wrap.querySelectorAll('input, select, textarea').forEach(function (el) {
							el.disabled = !show;
						});
					});
				});
			};

			trigger.addEventListener('change', handler);
			handler();
		});
	}
})();
