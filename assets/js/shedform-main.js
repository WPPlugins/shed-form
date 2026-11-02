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
		shedform_init_scroll_to_form();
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
				var msg = wrap.getAttribute('data-shedform-expiry-msg')
					|| (typeof shedformData !== 'undefined' && shedformData.expiry_message)
					|| 'このフォームの受付は終了しました。';
				var div = document.createElement('div');
				div.className = 'shedform-expiry-message';
				div.textContent = msg;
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

	// 確認・完了ステップへの遷移後にフォーム位置へスクロール
	function shedform_init_scroll_to_form() {
		var target = document.querySelector(
			'.shedform-form-wrap.shedform-step-confirm, .shedform-form-wrap.shedform-step-complete'
		);
		if (!target) return;
		target.scrollIntoView({ behavior: 'smooth', block: 'start' });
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
		document.querySelectorAll('.shedform-file-field').forEach(function (field) {
			var maxSize  = parseInt(field.dataset.maxSize, 10) || 5;
			var maxFiles = parseInt(field.dataset.maxFiles, 10) || 1;

			function getAccept(input) {
				return (input.getAttribute('accept') || '').split(',').map(function (e) {
					return e.trim().toLowerCase().replace(/^\./, '');
				}).filter(Boolean);
			}

			function filledSlots() {
				return field.querySelectorAll('.shedform-file-slot input[type="file"]').length;
			}

			function updateAddBtn() {
				var btn = field.querySelector('.shedform-file-add');
				if (!btn) return;
				btn.style.display = filledSlots() < maxFiles ? '' : 'none';
			}

			function bindSlot(slot) {
				var input  = slot.querySelector('input[type="file"]');
				var nameEl = slot.querySelector('.shedform-file-name');
				var removeBtn = slot.querySelector('.shedform-file-remove');

				input.addEventListener('change', function () {
					var file = input.files[0];
					if (!file) {
						nameEl.textContent = '';
						removeBtn.style.display = 'none';
						updateAddBtn();
						return;
					}

					var accept = getAccept(input);
					var ext = file.name.split('.').pop().toLowerCase();
					if (accept.length > 0 && accept.indexOf(ext) === -1) {
						alert('「' + file.name + '」は許可されていないファイル形式です。');
						input.value = '';
						nameEl.textContent = '';
						removeBtn.style.display = 'none';
						return;
					}
					if (file.size > maxSize * 1024 * 1024) {
						alert('「' + file.name + '」はファイルサイズが' + maxSize + 'MBを超えています。');
						input.value = '';
						nameEl.textContent = '';
						removeBtn.style.display = 'none';
						return;
					}

					nameEl.textContent = file.name + ' (' + (file.size / 1024 / 1024).toFixed(2) + 'MB)';
					removeBtn.style.display = '';
					updateAddBtn();
				});

				removeBtn.addEventListener('click', function () {
					var slots = field.querySelectorAll('.shedform-file-slot');
					if (slots.length > 1) {
						slot.parentNode.removeChild(slot);
					} else {
						input.value = '';
						nameEl.textContent = '';
						removeBtn.style.display = 'none';
					}
					updateAddBtn();
				});
			}

			// 最初のスロットを初期化
			field.querySelectorAll('.shedform-file-slot').forEach(bindSlot);

			// 「＋ ファイルを追加」ボタン
			var addBtn = field.querySelector('.shedform-file-add');
			if (addBtn) {
				addBtn.addEventListener('click', function () {
					if (filledSlots() >= maxFiles) return;

					var slotsContainer = field.querySelector('.shedform-file-slots');
					var newSlot = document.createElement('div');
					newSlot.className = 'shedform-file-slot';

					var fieldKey   = field.dataset.fieldKey || '';
					var accept     = addBtn.dataset.accept || '';
					var lblSelect  = (typeof shedformData !== 'undefined' && shedformData.file_select) ? shedformData.file_select : 'ファイルを選択';
					var lblRemove  = (typeof shedformData !== 'undefined' && shedformData.file_remove_label) ? shedformData.file_remove_label : 'このファイルを削除';
					newSlot.innerHTML =
						'<label class="shedform-file-select-label">'
						+ '<input type="file" name="' + fieldKey + '[]" class="shedform-file-input" accept="' + accept + '">'
						+ '<span class="shedform-file-btn">' + lblSelect + '</span>'
						+ '</label>'
						+ '<span class="shedform-file-name"></span>'
						+ '<button type="button" class="shedform-file-remove" style="display:none" aria-label="' + lblRemove + '">&#x2715;</button>';

					slotsContainer.appendChild(newSlot);
					bindSlot(newSlot);
					updateAddBtn();
				});
				updateAddBtn();
			}
		});
	}

	// 条件分岐
	// サーバー側（includes/shedform-conditions.php）と同じ規則で、全体を再評価する。
	//  - hide の行: 一致したら隠す（どれか 1 行でも一致したら隠れる）
	//  - show の行: 同じ起点フィールドの行どうしは「どれか 1 行が一致」で表示、異なる起点フィールドどうしは「すべて満たす」で表示
	function shedform_init_conditions() {
		// フィールドが属する行を確認し、行内の全フィールドが非表示なら行ごと隠す
		function updateRowVisibility(fieldWrap) {
			var row = fieldWrap.closest('.shedform-row');
			if (!row) return;
			// row 自身が data-shedform-field を持つ場合（table/DL/inline 単一フィールド行）は不要
			var siblings = row.querySelectorAll('[data-shedform-field]');
			if (siblings.length === 0) return;
			var allHidden = Array.from(siblings).every(function (w) {
				return w.style.display === 'none';
			});
			row.style.display = allHidden ? 'none' : '';
		}

		var triggers = [];
		document.querySelectorAll('[data-shedform-conditions]').forEach(function (el, index) {
			var conditions;
			try {
				conditions = JSON.parse(el.dataset.shedformConditions);
			} catch (e) {
				return;
			}
			if (!Array.isArray(conditions)) return;
			// radio/checkbox は wrapper div に付与されるため子 input を使う
			var isGroup = el.tagName === 'DIV';
			triggers.push({
				id: index,
				el: el,
				conditions: conditions,
				isGroup: isGroup,
				childInputs: isGroup
					? Array.from(el.querySelectorAll('input[type="radio"], input[type="checkbox"]'))
					: null
			});
		});
		if (triggers.length === 0) return;

		function checkedValues(name) {
			return Array.from(document.querySelectorAll('[name="' + name + '"]:checked')).map(function (el) {
				return el.value;
			});
		}

		function selectedValues(t) {
			var el = t.el;
			if (t.isGroup && t.childInputs && t.childInputs.length > 0) {
				return checkedValues(t.childInputs[0].name);
			}
			if (el.type === 'checkbox' || el.type === 'radio') {
				return checkedValues(el.name);
			}
			return el.value !== '' ? [el.value] : [];
		}

		function apply(fieldKey, visible) {
			var wrap = document.querySelector('[data-shedform-field="' + fieldKey + '"]');
			if (!wrap) return;
			wrap.style.display = visible ? '' : 'none';
			wrap.querySelectorAll('input, select, textarea').forEach(function (el) {
				el.disabled = !visible;
			});
			updateRowVisibility(wrap);
		}

		function evaluate() {
			var state = {};
			triggers.forEach(function (t) {
				var selected = selectedValues(t);
				t.conditions.forEach(function (cond) {
					if (!cond || !Array.isArray(cond.targets)) return;
					var matched = selected.indexOf(String(cond.trigger_value)) !== -1;
					cond.targets.forEach(function (fieldKey) {
						var s = state[fieldKey] || (state[fieldKey] = { hide: false, groups: {} });
						if (cond.action === 'show' || cond.action === undefined) {
							s.groups[t.id] = s.groups[t.id] || matched;
						} else if (matched) {
							s.hide = true;
						}
					});
				});
			});
			Object.keys(state).forEach(function (fieldKey) {
				var s = state[fieldKey];
				var visible = !s.hide;
				Object.keys(s.groups).forEach(function (g) {
					if (!s.groups[g]) visible = false;
				});
				apply(fieldKey, visible);
			});
		}

		triggers.forEach(function (t) {
			if (t.isGroup && t.childInputs) {
				t.childInputs.forEach(function (input) {
					input.addEventListener('change', evaluate);
				});
			} else {
				t.el.addEventListener('change', evaluate);
			}
		});
		evaluate();
	}
})();
