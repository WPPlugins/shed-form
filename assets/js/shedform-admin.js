/**
 * WP Shed Form Admin - v0.8.0
 */
(function () {
    'use strict';

    function shedformEscHtml(str) {
        return String(str)
            .replace(/&/g, '&amp;')
            .replace(/</g, '&lt;')
            .replace(/>/g, '&gt;')
            .replace(/"/g, '&quot;');
    }

    var shedform_preview_debounced;
    var shedform_preserved_conditions    = null;

    // 条件の起点にできるフィールドの種類（拡張が、フィルターで増やせる）
    function shedform_condition_trigger_types() {
        var types = window.shedformAdmin && window.shedformAdmin.condition_trigger_types;
        return Array.isArray(types) ? types : ['select', 'radio', 'checkbox'];
    }
    var shedform_current_field_options   = [];
    var shedform_current_trigger_key     = '';

    /**
     * wp_editor (TinyMCE) またはプレーンtextareaからコンテンツを取得するヘルパー
     */
    function shedform_get_editor_content(editorId) {
        // TinyMCE がアクティブならそちらから取得
        if (typeof tinymce !== 'undefined') {
            var editor = tinymce.get(editorId);
            if (editor && !editor.isHidden()) {
                return editor.getContent();
            }
        }
        // テキストモード or TinyMCE未ロード時はtextareaから取得
        var el = document.getElementById(editorId);
        return el ? el.value : '';
    }

    /**
     * 保存ボタン横にわかりやすい結果メッセージを表示するヘルパー
     */
    function shedform_show_save_result(btn, success) {
        if (!btn) return;
        var msg = btn.nextElementSibling;
        if (!msg || !msg.classList.contains('shedform-save-result-msg')) return;

        msg.textContent = success ? '✓ 保存しました' : '✗ エラーが発生しました';
        msg.className = 'shedform-save-result-msg ' + (success ? 'is-success' : 'is-error');

        setTimeout(function () {
            msg.classList.add('is-fading');
            setTimeout(function () {
                msg.textContent = '';
                msg.className = 'shedform-save-result-msg';
            }, 300);
        }, 2500);
    }

    document.addEventListener('DOMContentLoaded', function () {
        shedform_admin_init_form_list();
        shedform_admin_init_row_sortable();
        shedform_admin_init_row_management();
        shedform_admin_init_modal();
        shedform_admin_init_delete_field();
        shedform_admin_init_mail_save();
        shedform_admin_init_settings_save();
        shedform_admin_init_title_editor();
        shedform_admin_init_input_limit_clear();
        shedform_admin_init_postbox_toggle();
        shedform_admin_init_layout_bar();
        shedform_admin_init_preview();
        shedform_admin_init_resize();
        shedform_admin_init_mail_vars();
        shedform_admin_init_submissions();
        shedform_admin_init_phrase_table();
        shedform_admin_init_mail_toggles();
        shedform_admin_init_expiry_toggle();
        shedform_admin_init_unsaved_warning();
        shedform_admin_init_ajax_test();
        shedform_admin_init_gchat_test();
        shedform_admin_init_line_test();
    });

    /* -------------------------------------------------------
     * 保存中オーバーレイ
     * ------------------------------------------------------- */
    function shedform_show_saving_overlay() {
        var overlay = document.getElementById('shedform-saving-overlay');
        if (!overlay) {
            overlay = document.createElement('div');
            overlay.id = 'shedform-saving-overlay';
            overlay.innerHTML =
                '<div class="shedform-saving-spinner"></div>' +
                '<div class="shedform-saving-label">' + (shedformAdmin.i18n.saving || '保存中...') + '</div>';
            document.body.appendChild(overlay);
        }
        overlay.classList.add('is-visible');
    }

    /* -------------------------------------------------------
     * Form list: toggle new form creation, delete confirmation
     * ------------------------------------------------------- */
    function shedform_admin_init_form_list() {
        var newBtn = document.getElementById('shedform-new-form-btn');
        var cancelBtn = document.getElementById('shedform-new-form-cancel');
        var newFormWrap = document.getElementById('shedform-new-form-wrap');

        if (newBtn && newFormWrap) {
            newBtn.addEventListener('click', function () {
                newFormWrap.style.display = newFormWrap.style.display === 'none' ? 'block' : 'none';
            });
        }
        if (cancelBtn && newFormWrap) {
            cancelBtn.addEventListener('click', function () {
                newFormWrap.style.display = 'none';
            });
        }

        document.querySelectorAll('.shedform-delete-form').forEach(function (link) {
            link.addEventListener('click', function (e) {
                if (!confirm(shedformAdmin.i18n.confirm_delete_form)) {
                    e.preventDefault();
                    return;
                }
                // 送信履歴がある場合は、あわせて削除するか、別に確認する（OK = 送信履歴も削除、キャンセル = 送信履歴は残す）
                var subs = parseInt(link.getAttribute('data-submissions'), 10) || 0;
                if (subs > 0 && confirm('このフォームの送信履歴 ' + subs + ' 件も、あわせて削除しますか？\n\nOK: 送信履歴も削除する（元に戻せません）\nキャンセル: 送信履歴は残す')) {
                    link.href = link.href + (link.href.indexOf('?') >= 0 ? '&' : '?') + 'delete_submissions=1';
                }
            });
        });
    }

    /* -------------------------------------------------------
     * Sortable: drag-and-drop row reordering
     * ------------------------------------------------------- */
    function shedform_admin_init_row_sortable() {
        var list = document.getElementById('shedform-row-list');
        if (!list || typeof Sortable === 'undefined') return;

        new Sortable(list, {
            handle: '.shedform-row-handle',
            animation: 150,
            ghostClass: 'sortable-ghost',
            onEnd: function () {
                var order = Array.from(list.querySelectorAll('.shedform-row-item'))
                    .map(function (item) { return item.dataset.rowId; });
                shedform_admin_ajax('shedform_sort_rows', { order: order });
                if (typeof shedform_preview_debounced === 'function') shedform_preview_debounced();
            }
        });
    }

    /* -------------------------------------------------------
     * Row management: add, delete, column change
     * ------------------------------------------------------- */
    function shedform_admin_init_row_management() {
        // Add row
        var addRowBtn = document.getElementById('shedform-add-row-btn');
        if (addRowBtn) {
            addRowBtn.addEventListener('click', function () {
                var formId = document.getElementById('shedform-form-id');
                if (!formId) return;
                addRowBtn.disabled = true;
                var rowCount = document.querySelectorAll('.shedform-row-item').length;
                shedform_admin_ajax('shedform_add_row', {
                    form_id: formId.value,
                    columns: 'full',
                    sort_order: rowCount
                }, function (json) {
                    if (json.success) {
                        shedform_show_saving_overlay();
                        window.location.reload();
                    } else {
                        addRowBtn.disabled = false;
                    }
                });
            });
        }

        // Delete row
        document.querySelectorAll('.shedform-delete-row').forEach(function (btn) {
            btn.addEventListener('click', function () {
                if (!confirm(shedformAdmin.i18n.confirm_delete_row)) return;
                var rowId = this.getAttribute('data-row-id');
                shedform_admin_ajax('shedform_delete_row', { row_id: rowId }, function (json) {
                    if (json.success) {
                        shedform_show_saving_overlay();
                        window.location.reload();
                    }
                });
            });
        });

        // Column configuration change
        document.querySelectorAll('.shedform-row-columns-select').forEach(function (select) {
            select.addEventListener('change', function () {
                var rowId = this.getAttribute('data-row-id');
                var columns = this.value;

                // Check field count vs column count
                var colCounts = {
                    full: 1, half: 2, third: 3, quarter: 4,
                    'two-one': 2, 'one-two': 2, 'one-one-two': 3,
                    'three-one': 2, 'one-three': 2
                };
                var maxCols = colCounts[columns] || 1;
                var rowItem = this.closest('.shedform-row-item');
                var fieldCount = rowItem ? rowItem.querySelectorAll('.shedform-field-item').length : 0;

                if (fieldCount > maxCols) {
                    alert(shedformAdmin.i18n.column_overflow);
                    // Revert to previous value
                    var rowCells = rowItem.querySelector('.shedform-row-cells');
                    if (rowCells) {
                        var current = rowCells.className.match(/shedform-cols-([a-z-]+)/);
                        if (current) this.value = current[1];
                    }
                    return;
                }

                shedform_admin_ajax('shedform_update_row_columns', {
                    row_id: rowId,
                    columns: columns
                }, function (json) {
                    if (json.success) {
                        shedform_show_saving_overlay();
                        window.location.reload();
                    }
                });
            });
        });

        // Add field to cell button
        document.querySelectorAll('.shedform-add-field-to-cell').forEach(function (btn) {
            btn.addEventListener('click', function () {
                var rowId = this.getAttribute('data-row-id');
                var colIndex = this.getAttribute('data-col-index');
                shedform_admin_open_modal_for_cell(rowId, colIndex);
            });
        });

        // Row label change (debounced save)
        var rowLabelTimers = {};
        document.querySelectorAll('.shedform-row-label-input').forEach(function (input) {
            input.addEventListener('input', function () {
                var rowId = this.getAttribute('data-row-id');
                var val = this.value;
                if (rowLabelTimers[rowId]) clearTimeout(rowLabelTimers[rowId]);
                rowLabelTimers[rowId] = setTimeout(function () {
                    shedform_admin_ajax('shedform_update_row_label', {
                        row_id: rowId,
                        row_label: val
                    });
                    if (typeof shedform_preview_debounced === 'function') shedform_preview_debounced();
                }, 600);
            });
        });
    }

    /* -------------------------------------------------------
     * Open modal for a specific cell
     * ------------------------------------------------------- */
    function shedform_admin_open_modal_for_cell(rowId, colIndex) {
        var modal = document.getElementById('shedform-field-modal');
        if (!modal) return;

        resetModal();

        document.getElementById('shedform-modal-row-id').value = rowId;
        document.getElementById('shedform-modal-col-index').value = colIndex;

        var typeSelect = document.getElementById('shedform-modal-field-type');
        if (typeSelect) toggleRows(typeSelect.value);

        modal.style.display = 'flex';
    }

    /* -------------------------------------------------------
     * Validation rule definitions
     * ------------------------------------------------------- */
    var rulesByFieldType = {
        text:     ['required', 'min_length', 'max_length', 'char_type', 'pattern'],
        textarea: ['required', 'min_length', 'max_length', 'char_type'],
        email:    ['required', 'min_length', 'max_length', 'email_confirm', 'exclude_carrier'],
        tel:      ['required', 'min_length', 'max_length', 'tel_type', 'pattern'],
        number:   ['required', 'min_value', 'max_value'],
        select:   ['required'],
        radio:    ['required'],
        checkbox: ['required', 'min_checked', 'max_checked'],
        consent:  [],
        date:     ['required', 'date_type', 'min_value', 'max_value'],
        file:     [],
        hidden:   []
    };

    var ruleLabels = {
        required:        '必須',
        min_length:      '最小文字数',
        max_length:      '最大文字数',
        char_type:       '文字種',
        tel_type:        '電話番号種別',
        date_type:       '日付種別',
        email_confirm:   'メール確認',
        exclude_carrier: 'キャリア除外',
        min_checked:     '最小選択数',
        max_checked:     '最大選択数',
        pattern:         '正規表現',
        min_value:       '最小値',
        max_value:       '最大値'
    };

    var charTypeOptions = {
        'hiragana':            'ひらがなのみ',
        'katakana':            '全角カタカナのみ',
        'halfwidth_katakana':  '半角カタカナのみ',
        'katakana_all':        'カタカナ（全角・半角両方）',
        'hiragana_katakana':   'ひらがな・全角カタカナ',
        'fullwidth':           '全角のみ',
        'halfwidth':           '半角のみ',
        'halfwidth_alpha':    '半角英字のみ',
        'halfwidth_num':      '半角数字のみ',
        'halfwidth_alphanum': '半角英数字のみ',
        'zipcode':            '郵便番号',
        'url':                'URL'
    };

    var telTypeOptions = {
        'jp_tel':       '日本の電話番号全般',
        'jp_mobile':    '携帯電話のみ',
        'jp_fixed':     '固定電話のみ',
        'jp_freephone': 'フリーダイヤルのみ'
    };

    var dateTypeOptions = {
        'any':         '制限なし',
        'birthdate':   '生年月日',
        'future_only': '未来日付のみ',
        'past_only':   '過去日付のみ'
    };

    var patternPresets = [
        { label: '数字のみ',                value: '^\\d+$' },
        { label: '半角英字のみ',            value: '^[a-zA-Z]+$' },
        { label: '半角英数字のみ',          value: '^[a-zA-Z0-9]+$' },
        { label: '半角英数字・記号',        value: '^[\\x21-\\x7E]+$' },
        { label: '郵便番号（ハイフンあり）', value: '^\\d{3}-\\d{4}$' },
        { label: '郵便番号（ハイフンなし）', value: '^\\d{7}$' },
        { label: '電話番号（ハイフンあり）', value: '^\\d{2,4}-\\d{2,4}-\\d{4}$' },
        { label: '日付（YYYY-MM-DD）',      value: '^\\d{4}-\\d{2}-\\d{2}$' },
        { label: '日付（YYYY/MM/DD）',      value: '^\\d{4}\\/\\d{2}\\/\\d{2}$' },
    ];

    /* -------------------------------------------------------
     * Modal: type-based row visibility
     * ------------------------------------------------------- */
    var typeRowMap = {
        text:     ['placeholder', 'default-value', 'url-param', 'zipcode-target', 'condition'],
        textarea: ['placeholder', 'condition'],
        email:    ['placeholder', 'condition'],
        tel:      ['placeholder', 'condition'],
        number:   ['placeholder', 'condition'],
        select:   ['options', 'default-value', 'url-param', 'condition'],
        radio:    ['options', 'default-value', 'url-param', 'condition'],
        checkbox: ['options', 'default-value', 'url-param', 'condition'],
        consent:  ['consent'],
        date:     ['condition'],
        file:     ['file-settings'],
        hidden:   ['default-value', 'url-param']
    };

    function toggleRows(type) {
        var modal = document.getElementById('shedform-field-modal');
        if (!modal) return;
        var visibleRows = typeRowMap[type] || [];

        ['placeholder', 'options', 'default-value', 'url-param', 'zipcode-target', 'condition', 'file-settings'].forEach(function (name) {
            var row = modal.querySelector('.shedform-modal-row-' + name);
            if (row) row.style.display = visibleRows.indexOf(name) !== -1 ? '' : 'none';
        });

        // 動的変数ヒント: 初期値対応フィールドタイプで表示
        var dynHint = modal.querySelector('.shedform-dynamic-var-hint');
        if (dynHint) {
            var dynTypes = ['select', 'radio', 'checkbox', 'hidden', 'text'];
            dynHint.style.display = dynTypes.indexOf(type) !== -1 ? 'block' : 'none';
        }

        // Consent fields
        var consentRows = modal.querySelectorAll('.shedform-modal-row-consent');
        consentRows.forEach(function (row) {
            row.style.display = visibleRows.indexOf('consent') !== -1 ? '' : 'none';
        });

        // Required checkbox: consent is always required
        var reqCheckbox = document.getElementById('shedform-modal-required');
        if (reqCheckbox) {
            if (type === 'consent') {
                reqCheckbox.checked = true;
                reqCheckbox.disabled = true;
            } else {
                reqCheckbox.disabled = false;
            }
        }

        // Conditions trigger row: show only for select/radio/checkbox
        var condTriggerRow = modal.querySelector('.shedform-modal-row-conditions-trigger');
        if (condTriggerRow) {
            var triggerCapable = shedform_condition_trigger_types();
            condTriggerRow.style.display = triggerCapable.indexOf(type) !== -1 ? '' : 'none';
        }

        // Validation rules: hide for hidden, consent and file types
        var valRow = modal.querySelector('.shedform-modal-row-validation');
        if (valRow) valRow.style.display = (type !== 'hidden' && type !== 'consent' && type !== 'file') ? '' : 'none';
    }

    /* -------------------------------------------------------
     * Modal: reset
     * ------------------------------------------------------- */
    function resetModal() {
        document.getElementById('shedform-modal-field-id').value = '0';
        document.getElementById('shedform-modal-row-id').value = '0';
        document.getElementById('shedform-modal-col-index').value = '0';

        var typeSelect = document.getElementById('shedform-modal-field-type');
        if (typeSelect) typeSelect.value = 'text';

        var ids = [
            'shedform-modal-label', 'shedform-modal-field-key', 'shedform-modal-placeholder',
            'shedform-modal-options', 'shedform-modal-default-value',
            'shedform-modal-url-param', 'shedform-modal-url-param-allow'
        ];
        ids.forEach(function (id) {
            var el = document.getElementById(id);
            if (el) el.value = '';
        });

        var req = document.getElementById('shedform-modal-required');
        if (req) req.checked = false;

        // Clear file settings
        setVal('shedform-modal-file-max-size', '5');
        setVal('shedform-modal-file-allowed-ext', 'pdf,jpg,jpeg,png,zip');
        setVal('shedform-modal-file-max-files', '3');

        // Clear consent fields
        setVal('shedform-modal-consent-text', '個人情報の取り扱いについて同意します。');
        setVal('shedform-modal-consent-link-text', '');
        setVal('shedform-modal-consent-link-url', '');
        var linkTarget = document.getElementById('shedform-modal-consent-link-target');
        if (linkTarget) linkTarget.value = '_blank';
        var scrollReq = document.getElementById('shedform-modal-consent-scroll-required');
        if (scrollReq) scrollReq.checked = false;
        setVal('shedform-modal-consent-scroll-content', '');

        // Clear zipcode target fields
        var zipEnabled = document.getElementById('shedform-modal-zipcode-enabled');
        if (zipEnabled) zipEnabled.checked = false;
        var zipWrap = document.getElementById('shedform-modal-zipcode-targets-wrap');
        if (zipWrap) zipWrap.style.display = 'none';
        setVal('shedform-modal-zipcode-pref', '');
        setVal('shedform-modal-zipcode-city', '');

        // Clear condition fields
        var condDefault = document.getElementById('shedform-modal-condition-default');
        if (condDefault) condDefault.value = '';
        shedform_preserved_conditions  = null;
        shedform_current_field_options = [];
        shedform_current_trigger_key   = '';
        var condList = document.getElementById('shedform-conditions-list');
        if (condList) condList.innerHTML = '';

        // Clear validation rules
        var rulesContainer = document.getElementById('shedform-validation-rules');
        if (rulesContainer) rulesContainer.innerHTML = '';

        // 拡張が、自分の項目を初期状態に戻せる
        document.dispatchEvent(new CustomEvent('shedform:admin-field-reset'));
    }

    /* -------------------------------------------------------
     * Modal: init
     * ------------------------------------------------------- */
    function shedform_admin_init_modal() {
        var modal = document.getElementById('shedform-field-modal');
        if (!modal) return;

        var typeSelect = document.getElementById('shedform-modal-field-type');

        if (typeSelect) {
            typeSelect.addEventListener('change', function () {
                toggleRows(this.value);
            });
        }

        // Open modal for editing an existing field
        document.querySelectorAll('.shedform-edit-field').forEach(function (btn) {
            btn.addEventListener('click', function () {
                resetModal();
                var fieldData = JSON.parse(this.getAttribute('data-field'));
                populateModal(fieldData);
                modal.style.display = 'flex';
                if (typeSelect) toggleRows(typeSelect.value);
            });
        });

        // Close modal
        modal.querySelectorAll('.shedform-modal-close').forEach(function (btn) {
            btn.addEventListener('click', function () {
                modal.style.display = 'none';
            });
        });

        modal.addEventListener('click', function (e) {
            if (e.target === modal) modal.style.display = 'none';
        });

        // Required checkbox: auto-sync validation rule
        var reqCb = document.getElementById('shedform-modal-required');
        if (reqCb) {
            reqCb.addEventListener('change', function () {
                var container = document.getElementById('shedform-validation-rules');
                if (!container) return;
                var items = container.querySelectorAll('.shedform-rule-item');

                if (this.checked) {
                    // Add required rule if not exists
                    var hasRequired = false;
                    items.forEach(function (item) {
                        var sel = item.querySelector('.shedform-rule-type');
                        if (sel && sel.value === 'required') hasRequired = true;
                    });
                    if (!hasRequired) {
                        shedform_add_validation_rule('required', '');
                    }
                } else {
                    // Remove required rule
                    items.forEach(function (item) {
                        var sel = item.querySelector('.shedform-rule-type');
                        if (sel && sel.value === 'required') item.remove();
                    });
                }
            });
        }

        // Zipcode enabled toggle
        var zipEnabledCb = document.getElementById('shedform-modal-zipcode-enabled');
        if (zipEnabledCb) {
            zipEnabledCb.addEventListener('change', function () {
                var wrap = document.getElementById('shedform-modal-zipcode-targets-wrap');
                if (wrap) wrap.style.display = this.checked ? '' : 'none';
            });
        }

        // Add condition button
        var addCondBtn = document.getElementById('shedform-add-condition-btn');
        if (addCondBtn) {
            addCondBtn.addEventListener('click', function () {
                shedform_add_condition_row('', 'show', []);
            });
        }

        // Add rule button
        var addRuleBtn = document.getElementById('shedform-add-rule-btn');
        if (addRuleBtn) {
            addRuleBtn.addEventListener('click', function () {
                shedform_add_rule_row('', '', '');
            });
        }

        // Save field
        var saveBtn = document.getElementById('shedform-modal-save');
        if (saveBtn) {
            saveBtn.addEventListener('click', function () {
                saveBtn.disabled = true;
                var data = collectModalData();
                shedform_admin_ajax('shedform_save_field', data, function (json) {
                    if (json.success) {
                        shedform_show_saving_overlay();
                        window.location.reload();
                    } else {
                        saveBtn.disabled = false;
                        shedform_admin_show_notice(json.data || shedformAdmin.i18n.error, 'error');
                    }
                });
            });
        }
    }

    /* -------------------------------------------------------
     * Modal: populate for editing
     * ------------------------------------------------------- */
    function populateModal(f) {
        document.getElementById('shedform-modal-field-id').value = f.id || '0';
        document.getElementById('shedform-modal-row-id').value = f.row_id || '0';
        document.getElementById('shedform-modal-col-index').value = f.col_index || '0';

        var typeSelect = document.getElementById('shedform-modal-field-type');
        if (typeSelect) typeSelect.value = f.field_type || 'text';

        setVal('shedform-modal-label', f.label);
        setVal('shedform-modal-field-key', f.field_key);
        setVal('shedform-modal-placeholder', f.placeholder);

        var req = document.getElementById('shedform-modal-required');
        if (req) req.checked = parseInt(f.required) === 1;

        // Options
        var optionsEl = document.getElementById('shedform-modal-options');
        if (optionsEl && f.options) {
            var opts = f.options;
            if (typeof opts === 'string') {
                try { opts = JSON.parse(opts); } catch (e) { opts = []; }
            }
            if (Array.isArray(opts)) {
                optionsEl.value = opts.map(function (o) {
                    return o.label === o.value ? o.label : o.label + '|' + o.value;
                }).join('\n');
            }
        }

        // Validation rules (array format)
        var rules = [];
        if (f.validation) {
            var parsed = f.validation;
            if (typeof parsed === 'string') {
                try { parsed = JSON.parse(parsed); } catch (e) { parsed = []; }
            }
            if (Array.isArray(parsed)) {
                // New array format
                rules = parsed;
            } else if (typeof parsed === 'object' && parsed !== null) {
                // Legacy object format: convert to array
                rules = shedform_convert_legacy_rules(parsed);
            }
        }

        rules.forEach(function (r) {
            shedform_add_rule_row(r.rule || '', r.value || '', r.message || '');
        });

        // Extras parse
        var extrasObj = {};
        if (f.extras) {
            var rawExtras = f.extras;
            if (typeof rawExtras === 'string') {
                try { rawExtras = JSON.parse(rawExtras); } catch (e) { rawExtras = {}; }
            }
            extrasObj = rawExtras || {};
        }

        // 拡張が、保存済みの extras から、自分の項目を埋められる
        document.dispatchEvent(new CustomEvent('shedform:admin-field-open', {
            detail: { field: f, extras: extrasObj }
        }));

        // 補足説明
        setVal('shedform-modal-description', extrasObj.description || '');

        // Default value (初期値)
        setVal('shedform-modal-default-value', extrasObj.default_value || f.default_value || '');
        setVal('shedform-modal-url-param', extrasObj.url_param || '');
        setVal('shedform-modal-url-param-allow', extrasObj.url_param_allow || '');

        if (f.field_type === 'file') {
            setVal('shedform-modal-file-max-size', extrasObj.max_file_size || '5');
            setVal('shedform-modal-file-allowed-ext', extrasObj.allowed_extensions || 'pdf,jpg,jpeg,png,zip');
            setVal('shedform-modal-file-max-files', extrasObj.max_files || '3');
            var zipEnc = document.getElementById('shedform-modal-file-zip-encrypted');
            if (zipEnc) zipEnc.checked = (extrasObj.zip_allow_encrypted === undefined) ? true : !!extrasObj.zip_allow_encrypted;
        } else if (f.field_type === 'consent') {
            setVal('shedform-modal-consent-text', extrasObj.consent_text || '個人情報の取り扱いについて同意します。');
            setVal('shedform-modal-consent-link-text', extrasObj.consent_link_text || '');
            setVal('shedform-modal-consent-link-url', extrasObj.consent_link_url || '');
            var linkTarget = document.getElementById('shedform-modal-consent-link-target');
            if (linkTarget) linkTarget.value = extrasObj.consent_link_target || '_blank';
            var scrollReq = document.getElementById('shedform-modal-consent-scroll-required');
            if (scrollReq) scrollReq.checked = !!extrasObj.scroll_required;
            setVal('shedform-modal-consent-scroll-content', extrasObj.scroll_content || '');
        } else {
            // Zipcode targets (API keys: address1=都道府県, address2=市区町村)
            var zipTargets = extrasObj.zipcode_targets || {};
            var hasZipTargets = Object.keys(zipTargets).length > 0;
            var zipEnabled = document.getElementById('shedform-modal-zipcode-enabled');
            if (zipEnabled) zipEnabled.checked = hasZipTargets;
            var zipWrap = document.getElementById('shedform-modal-zipcode-targets-wrap');
            if (zipWrap) zipWrap.style.display = hasZipTargets ? '' : 'none';
            setVal('shedform-modal-zipcode-pref', zipTargets['address1'] || '');
            setVal('shedform-modal-zipcode-city', zipTargets['address2'] || '');

            // Condition default
            var condDefault = document.getElementById('shedform-modal-condition-default');
            if (condDefault) condDefault.value = extrasObj.condition_default || '';

            // Conditions: populate UI for trigger types, preserve for others
            var triggerTypes = shedform_condition_trigger_types();
            var condList = document.getElementById('shedform-conditions-list');
            if (condList) condList.innerHTML = '';

            if (triggerTypes.indexOf(f.field_type) !== -1) {
                // Set current field context for condition row UI
                shedform_current_trigger_key   = f.field_key || '';
                shedform_current_field_options  = [];
                var fOpts = f.options;
                if (typeof fOpts === 'string') { try { fOpts = JSON.parse(fOpts); } catch(e) { fOpts = []; } }
                if (Array.isArray(fOpts)) { shedform_current_field_options = fOpts; }

                if (Array.isArray(extrasObj.conditions)) {
                    extrasObj.conditions.forEach(function (cond) {
                        var targetArr = Array.isArray(cond.targets) ? cond.targets : [];
                        shedform_add_condition_row(cond.trigger_value || '', cond.action || 'show', targetArr, cond);
                    });
                }
                shedform_preserved_conditions = null;
            } else {
                shedform_current_field_options = [];
                shedform_current_trigger_key   = '';
                shedform_preserved_conditions  = extrasObj.conditions || null;
            }
        }
    }

    /* -------------------------------------------------------
     * Modal: collect data for save
     * ------------------------------------------------------- */
    function collectModalData() {
        var typeSelect = document.getElementById('shedform-modal-field-type');
        var data = {};
        data.form_id = document.getElementById('shedform-modal-form-id').value;
        data.field_id = document.getElementById('shedform-modal-field-id').value;
        data.row_id = document.getElementById('shedform-modal-row-id').value;
        data.col_index = document.getElementById('shedform-modal-col-index').value;
        data.field_type = typeSelect ? typeSelect.value : 'text';
        data.label = getVal('shedform-modal-label');
        data.field_key = getVal('shedform-modal-field-key');
        data.placeholder = getVal('shedform-modal-placeholder');
        data.required = document.getElementById('shedform-modal-required').checked ? '1' : '0';

        // Validation: collect rules from UI
        var rules = [];
        var ruleItems = document.querySelectorAll('#shedform-validation-rules .shedform-rule-item');
        ruleItems.forEach(function (item) {
            var ruleSelect = item.querySelector('.shedform-rule-type');
            var ruleType = ruleSelect ? ruleSelect.value : '';
            if (!ruleType) return;

            var ruleDef = { rule: ruleType };

            // Get value from param input
            var paramInput = item.querySelector('.shedform-rule-value');
            if (paramInput) {
                var paramVal = paramInput.value;
                if (paramVal !== '') {
                    // Parse numbers for numeric params
                    if (['min_length', 'max_length', 'min_checked', 'max_checked'].indexOf(ruleType) !== -1) {
                        ruleDef.value = parseInt(paramVal) || 0;
                    } else {
                        ruleDef.value = paramVal;
                    }
                }
            }

            // Get message
            var msgInput = item.querySelector('.shedform-rule-message');
            if (msgInput && msgInput.value.trim()) {
                ruleDef.message = msgInput.value.trim();
            }

            rules.push(ruleDef);
        });

        data.validation = JSON.stringify(rules);

        // Options
        var optionsText = document.getElementById('shedform-modal-options');
        var options = [];
        if (optionsText && optionsText.value.trim()) {
            optionsText.value.trim().split('\n').forEach(function (line) {
                var parts = line.split('|');
                if (parts.length >= 2) {
                    options.push({ label: parts[0].trim(), value: parts[1].trim() });
                } else if (parts[0].trim()) {
                    options.push({ label: parts[0].trim(), value: parts[0].trim() });
                }
            });
        }
        data.options = JSON.stringify(options);

        // Default value (初期値) - all types store in extras
        var defaultValue = getVal('shedform-modal-default-value').trim();

        // Extras: build from UI fields
        if (data.field_type === 'consent') {
            var consentExtras = {};
            var ct = getVal('shedform-modal-consent-text').trim();
            if (ct) consentExtras.consent_text = ct;
            var clt = getVal('shedform-modal-consent-link-text').trim();
            if (clt) consentExtras.consent_link_text = clt;
            var clu = getVal('shedform-modal-consent-link-url').trim();
            if (clu) consentExtras.consent_link_url = clu;
            var cltarget = document.getElementById('shedform-modal-consent-link-target');
            if (cltarget) consentExtras.consent_link_target = cltarget.value;
            var scrollReq = document.getElementById('shedform-modal-consent-scroll-required');
            if (scrollReq && scrollReq.checked) {
                consentExtras.scroll_required = true;
                var sc = getVal('shedform-modal-consent-scroll-content').trim();
                if (sc) consentExtras.scroll_content = sc;
            }
            data.extras = JSON.stringify(consentExtras);
        } else if (data.field_type === 'file') {
            var fileExtras = {};
            var maxFileSize = getVal('shedform-modal-file-max-size').trim();
            if (maxFileSize) fileExtras.max_file_size = parseInt(maxFileSize) || 5;
            var allowedExt = getVal('shedform-modal-file-allowed-ext').trim();
            if (allowedExt) fileExtras.allowed_extensions = allowedExt;
            var maxFileCount = getVal('shedform-modal-file-max-files').trim();
            if (maxFileCount) fileExtras.max_files = parseInt(maxFileCount) || 3;
            var zipEncEl = document.getElementById('shedform-modal-file-zip-encrypted');
            if (zipEncEl && !zipEncEl.checked) fileExtras.zip_allow_encrypted = false;
            data.extras = JSON.stringify(fileExtras);
        } else if (data.field_type === 'hidden') {
            var extras = {};
            if (defaultValue) extras.default_value = defaultValue;
            shedform_collect_url_param(extras);
            if (Object.keys(extras).length > 0) {
                data.extras = JSON.stringify(extras);
            }
        } else {
            var extras = {};

            // Zipcode targets
            var zipEnabled = document.getElementById('shedform-modal-zipcode-enabled');
            if (zipEnabled && zipEnabled.checked) {
                var zt = {};
                var prefKey = getVal('shedform-modal-zipcode-pref').trim();
                var cityKey = getVal('shedform-modal-zipcode-city').trim();
                if (prefKey) zt['address1'] = prefKey;
                if (cityKey) zt['address2'] = cityKey;
                if (Object.keys(zt).length > 0) extras.zipcode_targets = zt;
            }

            // Condition default
            var condDefault = document.getElementById('shedform-modal-condition-default');
            if (condDefault && condDefault.value) {
                extras.condition_default = condDefault.value;
            }

            // Conditions: collect from UI for trigger-capable types
            var triggerTypes = shedform_condition_trigger_types();
            if (triggerTypes.indexOf(data.field_type) !== -1) {
                var uiConditions = shedform_collect_conditions();
                if (uiConditions.length > 0) {
                    extras.conditions = uiConditions;
                }
            } else if (shedform_preserved_conditions && Array.isArray(shedform_preserved_conditions) && shedform_preserved_conditions.length > 0) {
                extras.conditions = shedform_preserved_conditions;
            }

            if (defaultValue) extras.default_value = defaultValue;
            shedform_collect_url_param(extras);

            if (Object.keys(extras).length > 0) {
                data.extras = JSON.stringify(extras);
            }
        }

        // 補足説明: すべてのフィールドタイプで extras に追加
        var descriptionVal = getVal('shedform-modal-description').trim();
        if (descriptionVal) {
            var mergedExtras = {};
            if (data.extras) {
                try { mergedExtras = JSON.parse(data.extras); } catch (e) { mergedExtras = {}; }
            }
            mergedExtras.description = descriptionVal;
            data.extras = JSON.stringify(mergedExtras);
        }

        // 拡張が、extras に自分のキーを足せる（detail.extras を直接変更する）。
        // 値の検証は、サーバー側の shedform_sanitize_extra フィルターで行う。
        var collectExtras = {};
        if (data.extras) {
            try { collectExtras = JSON.parse(data.extras); } catch (e) { collectExtras = {}; }
        }
        var collectDetail = { data: data, extras: collectExtras };
        document.dispatchEvent(new CustomEvent('shedform:admin-field-collect', { detail: collectDetail }));
        if (Object.keys(collectDetail.extras).length > 0) {
            data.extras = JSON.stringify(collectDetail.extras);
        }

        return data;
    }

    /* -------------------------------------------------------
     * Sync required checkbox with validation rules
     * ------------------------------------------------------- */
    function shedform_sync_required_checkbox() {
        var reqCb = document.getElementById('shedform-modal-required');
        if (!reqCb || reqCb.disabled) return;
        var container = document.getElementById('shedform-validation-rules');
        if (!container) return;
        var hasRequired = false;
        container.querySelectorAll('.shedform-rule-item').forEach(function (item) {
            var sel = item.querySelector('.shedform-rule-type');
            if (sel && sel.value === 'required') hasRequired = true;
        });
        reqCb.checked = hasRequired;
    }

    /* -------------------------------------------------------
     * Validation rule row management
     * ------------------------------------------------------- */
    function shedform_add_rule_row(rule, value, message) {
        var container = document.getElementById('shedform-validation-rules');
        if (!container) return;

        var item = document.createElement('div');
        item.className = 'shedform-rule-item';

        // Rule type select
        var typeSelect = document.createElement('select');
        typeSelect.className = 'shedform-rule-type';
        var fieldType = shedform_get_current_field_type();
        var available = rulesByFieldType[fieldType] || [];

        var emptyOpt = document.createElement('option');
        emptyOpt.value = '';
        emptyOpt.textContent = '選択...';
        typeSelect.appendChild(emptyOpt);

        available.forEach(function (r) {
            var opt = document.createElement('option');
            opt.value = r;
            opt.textContent = ruleLabels[r] || r;
            if (r === rule) opt.selected = true;
            typeSelect.appendChild(opt);
        });

        // If editing a rule not in the current type's list, add it anyway
        if (rule && available.indexOf(rule) === -1) {
            var opt = document.createElement('option');
            opt.value = rule;
            opt.textContent = ruleLabels[rule] || rule;
            opt.selected = true;
            typeSelect.appendChild(opt);
        }

        typeSelect.addEventListener('change', function () {
            shedform_update_rule_param(item, this.value);
            shedform_sync_required_checkbox();
        });

        item.appendChild(typeSelect);

        // Param container
        var paramSpan = document.createElement('span');
        paramSpan.className = 'shedform-rule-param';
        item.appendChild(paramSpan);

        // Message input
        var msgInput = document.createElement('input');
        msgInput.type = 'text';
        msgInput.className = 'shedform-rule-message';
        msgInput.placeholder = 'エラー文言（任意）';
        msgInput.value = message || '';
        item.appendChild(msgInput);

        // Delete button
        var delBtn = document.createElement('button');
        delBtn.type = 'button';
        delBtn.className = 'button button-small shedform-remove-rule';
        delBtn.textContent = '削除';
        delBtn.addEventListener('click', function () {
            item.remove();
            shedform_sync_required_checkbox();
        });
        item.appendChild(delBtn);

        container.appendChild(item);

        // Set param if rule is specified
        if (rule) {
            shedform_update_rule_param(item, rule, value);
        }
    }

    function shedform_update_rule_param(ruleItem, ruleType, existingValue) {
        var paramSpan = ruleItem.querySelector('.shedform-rule-param');
        if (!paramSpan) return;
        paramSpan.innerHTML = '';

        if (!ruleType || ruleType === 'required' || ruleType === 'exclude_carrier') {
            return;
        }

        var input;

        if (ruleType === 'char_type') {
            input = shedform_create_select(charTypeOptions, existingValue);
        } else if (ruleType === 'tel_type') {
            input = shedform_create_select(telTypeOptions, existingValue);
        } else if (ruleType === 'date_type') {
            input = shedform_create_select(dateTypeOptions, existingValue);
        } else if (['min_length', 'max_length', 'min_checked', 'max_checked'].indexOf(ruleType) !== -1) {
            input = document.createElement('input');
            input.type = 'number';
            input.min = '0';
            input.style.width = '80px';
            if (existingValue !== undefined && existingValue !== '') input.value = existingValue;
        } else if (ruleType === 'email_confirm') {
            input = document.createElement('input');
            input.type = 'text';
            input.placeholder = 'shedform_email';
            input.style.width = '150px';
            if (existingValue !== undefined && existingValue !== '') input.value = existingValue;
        } else if (ruleType === 'pattern') {
            // Preset selector
            var presetSelect = document.createElement('select');
            presetSelect.className = 'shedform-pattern-preset';
            var blankOpt = document.createElement('option');
            blankOpt.value = '';
            blankOpt.textContent = '— プリセット —';
            presetSelect.appendChild(blankOpt);
            patternPresets.forEach(function (p) {
                var o = document.createElement('option');
                o.value = p.value;
                o.textContent = p.label;
                presetSelect.appendChild(o);
            });

            input = document.createElement('input');
            input.type = 'text';
            input.placeholder = '正規表現';
            input.style.width = '180px';
            if (existingValue !== undefined && existingValue !== '') input.value = existingValue;

            presetSelect.addEventListener('change', function () {
                if (this.value) {
                    input.value = this.value;
                    this.value = '';
                }
            });

            paramSpan.appendChild(presetSelect);
        } else if (ruleType === 'min_value' || ruleType === 'max_value') {
            input = document.createElement('input');
            input.type = 'text';
            input.style.width = '120px';
            if (existingValue !== undefined && existingValue !== '') input.value = existingValue;
        }

        if (input) {
            input.className = 'shedform-rule-value';
            paramSpan.appendChild(input);
        }
    }

    function shedform_create_select(options, selectedValue) {
        var select = document.createElement('select');
        select.className = 'shedform-rule-value';
        Object.keys(options).forEach(function (key) {
            var opt = document.createElement('option');
            opt.value = key;
            opt.textContent = options[key];
            if (key === selectedValue) opt.selected = true;
            select.appendChild(opt);
        });
        return select;
    }

    function shedform_get_current_field_type() {
        var typeSelect = document.getElementById('shedform-modal-field-type');
        return typeSelect ? typeSelect.value : 'text';
    }

    /**
     * Convert legacy flat object validation to array format (client-side)
     */
    function shedform_convert_legacy_rules(obj) {
        var rules = [];
        var messages = obj.messages || {};

        var keys = [
            'min_length', 'max_length', 'char_type', 'tel_type', 'date_type',
            'email_confirm', 'exclude_carrier', 'min_checked', 'max_checked',
            'pattern', 'min_value', 'max_value'
        ];

        keys.forEach(function (key) {
            if (obj[key] === undefined || obj[key] === '' || obj[key] === null) return;

            if (key === 'exclude_carrier') {
                if (obj[key]) {
                    rules.push({ rule: key, message: messages[key] || '' });
                }
                return;
            }

            if (key === 'date_type' && obj[key] === 'any') return;

            var ruleDef = { rule: key, value: obj[key] };
            if (messages[key]) ruleDef.message = messages[key];
            rules.push(ruleDef);
        });

        return rules;
    }

    /* -------------------------------------------------------
     * Condition row management for trigger fields
     * ------------------------------------------------------- */

    // Returns option array for the currently open trigger field.
    // Falls back to parsing the options textarea for unsaved new fields.
    function shedform_get_current_options() {
        if (shedform_current_field_options.length > 0) {
            return shedform_current_field_options;
        }
        var optionsEl = document.getElementById('shedform-modal-options');
        if (!optionsEl) return [];
        var opts = [];
        optionsEl.value.split('\n').forEach(function(line) {
            line = line.trim();
            if (!line) return;
            var parts = line.split('|');
            var label = parts[0].trim();
            var value = parts.length > 1 ? parts[1].trim() : label;
            if (label) opts.push({ label: label, value: value });
        });
        return opts;
    }

    // targetKeys: array of field_key strings (empty array for a new row)
    // cond: 保存済みの条件の行（新規は未指定）。拡張が足した項目（op など）を、行に持たせるために渡す。
    function shedform_add_condition_row(triggerValue, action, targetKeys, cond) {
        var container = document.getElementById('shedform-conditions-list');
        if (!container) return;

        var item = document.createElement('div');
        item.className = 'shedform-condition-item';
        item.style.cssText = 'display:flex; gap:8px; align-items:flex-start; margin-bottom:8px; flex-wrap:wrap;';

        // Trigger value: dropdown from field options
        var opts = shedform_get_current_options();
        var valueSelect = document.createElement('select');
        valueSelect.className = 'shedform-condition-trigger-value';
        var emptyOpt = document.createElement('option');
        emptyOpt.value = '';
        emptyOpt.textContent = '値を選択';
        valueSelect.appendChild(emptyOpt);
        opts.forEach(function(opt) {
            var o = document.createElement('option');
            o.value = opt.value;
            o.textContent = opt.label !== opt.value ? opt.label + ' (' + opt.value + ')' : opt.label;
            if (opt.value === triggerValue) o.selected = true;
            valueSelect.appendChild(o);
        });
        item.appendChild(valueSelect);

        // Action select
        var actionSelect = document.createElement('select');
        actionSelect.className = 'shedform-condition-action';
        [['show', 'のとき表示'], ['hide', 'のとき非表示']].forEach(function(pair) {
            var o = document.createElement('option');
            o.value = pair[0];
            o.textContent = pair[1];
            if (pair[0] === action) o.selected = true;
            actionSelect.appendChild(o);
        });
        item.appendChild(actionSelect);

        // Targets: checkbox list built from DOM field cards
        var targetsWrap = document.createElement('div');
        targetsWrap.className = 'shedform-condition-targets';
        targetsWrap.style.cssText = 'display:flex; flex-direction:column; gap:3px; max-height:100px; overflow-y:auto; border:1px solid #ddd; border-radius:3px; padding:4px 8px; min-width:180px; background:#fff;';

        var triggerKey = shedform_current_trigger_key;
        var allFields = [];
        document.querySelectorAll('.shedform-edit-field').forEach(function(btn) {
            try {
                var fd = JSON.parse(btn.getAttribute('data-field') || '{}');
                if (fd.field_key && fd.field_key !== triggerKey) {
                    allFields.push({ field_key: fd.field_key, label: fd.label || fd.field_key });
                }
            } catch(e) {}
        });

        if (allFields.length === 0) {
            var noMsg = document.createElement('span');
            noMsg.style.cssText = 'font-size:11px; color:#888;';
            noMsg.textContent = '対象フィールドがありません';
            targetsWrap.appendChild(noMsg);
        } else {
            allFields.forEach(function(fld) {
                var lbl = document.createElement('label');
                lbl.style.cssText = 'display:flex; align-items:center; gap:4px; font-size:12px; cursor:pointer; white-space:nowrap;';
                var cb = document.createElement('input');
                cb.type = 'checkbox';
                cb.value = fld.field_key;
                cb.className = 'shedform-condition-target-cb';
                if (Array.isArray(targetKeys) && targetKeys.indexOf(fld.field_key) !== -1) cb.checked = true;
                lbl.appendChild(cb);
                lbl.appendChild(document.createTextNode(fld.label + ' (' + fld.field_key + ')'));
                targetsWrap.appendChild(lbl);
            });
        }
        item.appendChild(targetsWrap);

        // Delete button
        var delBtn = document.createElement('button');
        delBtn.type = 'button';
        delBtn.className = 'button button-small';
        delBtn.textContent = '削除';
        delBtn.style.marginTop = '2px';
        delBtn.addEventListener('click', function () { item.remove(); });
        item.appendChild(delBtn);

        item.shedformCondition = cond || {};
        container.appendChild(item);

        // 拡張が、行に UI を足せる（detail.item: 行の要素、detail.cond: 保存済みの条件の行）。
        document.dispatchEvent(new CustomEvent('shedform:admin-condition-row', {
            detail: { item: item, cond: item.shedformCondition }
        }));
    }

    // URL パラメーターの設定（名前と許可する値）を extras に入れる。対応する種類のときだけ。
    function shedform_collect_url_param(extras) {
        var name = getVal('shedform-modal-url-param').trim();
        if (!name || !/^[A-Za-z0-9_\-]{1,64}$/.test(name)) return;
        extras.url_param = name;
        var allow = getVal('shedform-modal-url-param-allow').trim();
        if (allow) extras.url_param_allow = allow;
    }

    function shedform_collect_conditions() {
        var conditions = [];
        var items = document.querySelectorAll('#shedform-conditions-list .shedform-condition-item');
        items.forEach(function (item) {
            var triggerValue = item.querySelector('.shedform-condition-trigger-value');
            var action = item.querySelector('.shedform-condition-action');
            var targetCbs = item.querySelectorAll('.shedform-condition-target-cb:checked');
            if (!triggerValue || !action) return;

            var tv = triggerValue.value.trim();

            var targetKeys = [];
            targetCbs.forEach(function(cb) { if (cb.value) targetKeys.push(cb.value); });
            if (targetKeys.length === 0) return;

            // 拡張が、項目（op など）を足したり、値が空の行を有効にしたりできる。
            //   detail.cond: 保存する条件の行、detail.skip: true なら保存しない
            var detail = {
                item: item,
                cond: { trigger_value: tv, action: action.value, targets: targetKeys },
                skip: !tv
            };
            document.dispatchEvent(new CustomEvent('shedform:admin-condition-collect', { detail: detail }));
            if (detail.skip) return;
            conditions.push(detail.cond);
        });
        return conditions;
    }

    /* -------------------------------------------------------
     * Delete field handler
     * ------------------------------------------------------- */
    function shedform_admin_init_delete_field() {
        document.querySelectorAll('.shedform-delete-field').forEach(function (btn) {
            btn.addEventListener('click', function () {
                if (!confirm(shedformAdmin.i18n.confirm_delete)) return;

                var fieldId = this.getAttribute('data-field-id');
                shedform_admin_ajax('shedform_delete_field', { field_id: fieldId }, function (json) {
                    if (json.success) {
                        shedform_show_saving_overlay();
                        window.location.reload();
                    } else {
                        shedform_admin_show_notice(json.data || shedformAdmin.i18n.error, 'error');
                    }
                });
            });
        });
    }

    /* -------------------------------------------------------
     * Mail settings save
     * ------------------------------------------------------- */
    function shedform_admin_init_mail_save() {
        var saveBtns = document.querySelectorAll('.shedform-save-mail-btn');
        if (!saveBtns.length) return;

        var btn = null;
        function shedform_do_save_mail(clickedBtn) {
            btn = clickedBtn;
            var formId = document.getElementById('shedform-form-id');
            var data = {};
            if (formId) data.form_id = formId.value;

            var mailKeys = [
                'admin_email_to', 'admin_email_cc', 'admin_email_bcc',
                'admin_email_from_name', 'admin_email_from_email',
                'admin_email_reply_to', 'admin_email_subject', 'admin_email_body',
                'reply_email_to', 'reply_email_cc', 'reply_email_bcc',
                'reply_email_reply_to', 'reply_email_subject', 'reply_email_body',
                'gchat_webhook', 'gchat_body',
                'line_channel_token', 'line_user_id', 'line_body'
            ];
            data.mail = {};
            mailKeys.forEach(function (key) {
                var el = document.querySelector('[name="' + key + '"]');
                if (el) data.mail[key] = el.value;
            });

            // トグル（要素が存在する場合のみ送信）
            var adminToggle      = document.getElementById('shedform_admin_mail_enabled');
            var replyToggle      = document.getElementById('shedform_reply_mail_enabled');
            var gchatToggle      = document.getElementById('shedform_gchat_enabled');
            var gchatSpamToggle  = document.getElementById('shedform_gchat_notify_spam');
            var lineToggle       = document.getElementById('shedform_line_enabled');
            var lineSpamToggle   = document.getElementById('shedform_line_notify_spam');
            if (adminToggle)     data.mail.admin_mail_enabled  = adminToggle.checked     ? '1' : '0';
            if (replyToggle)     data.mail.reply_mail_enabled  = replyToggle.checked     ? '1' : '0';
            if (gchatToggle)     data.mail.gchat_enabled       = gchatToggle.checked     ? '1' : '0';
            if (gchatSpamToggle) data.mail.gchat_notify_spam   = gchatSpamToggle.checked ? '1' : '0';
            if (lineToggle)      data.mail.line_enabled        = lineToggle.checked      ? '1' : '0';
            if (lineSpamToggle)  data.mail.line_notify_spam    = lineSpamToggle.checked  ? '1' : '0';

            shedform_admin_ajax('shedform_save_mail_settings', data, function (json) {
                shedform_show_save_result(btn, json.success);
            });
        }

        saveBtns.forEach(function (btn) {
            btn.addEventListener('click', function () { shedform_do_save_mail(this); });
        });
    }

    /* -------------------------------------------------------
     * Expiry checkbox toggle
     * ------------------------------------------------------- */
    function shedform_admin_init_expiry_toggle() {
        var cb = document.getElementById('shedform-expiry-enabled');
        var details = document.getElementById('shedform-expiry-details');
        if (!cb || !details) return;

        cb.addEventListener('change', function () {
            details.style.display = this.checked ? '' : 'none';
        });
    }

    /* -------------------------------------------------------
     * Settings save (with layout/badge settings)
     * ------------------------------------------------------- */
    function shedform_admin_init_settings_save() {
        var saveBtns = document.querySelectorAll('.shedform-save-settings-btn');
        if (!saveBtns.length) return;

        function shedform_do_save_settings() {
            var formId = document.getElementById('shedform-form-id');
            var data = {};
            if (formId) data.form_id = formId.value;

            data.settings = {};

            // Form status (有効/無効)
            var formStatusEl = document.getElementById('shedform-form-status');
            if (formStatusEl) data.settings.form_status = formStatusEl.checked ? '1' : '0';

            // Form title
            var titleEl = document.getElementById('shedform-form-title');
            if (titleEl) data.settings.title = titleEl.value;

            // Layout settings
            var layoutKeys = [
                'layout_style', 'label_width', 'form_max_width',
                'required_badge', 'optional_badge', 'required_text', 'optional_text'
            ];
            layoutKeys.forEach(function (key) {
                var el = document.querySelector('[name="' + key + '"]');
                if (el) data.settings[key] = el.value;
            });

            // Form description (wp_editor / TinyMCE対応)
            data.settings.form_description = shedform_get_editor_content('shedform-form-description');

            // Complete message (wp_editor / TinyMCE対応)
            data.settings.complete_message = shedform_get_editor_content('shedform-complete-message');

            // Expiry settings
            var expiryEnabled = document.getElementById('shedform-expiry-enabled');
            if (expiryEnabled) data.settings.expiry_enabled = expiryEnabled.checked ? '1' : '0';

            var expiryStart = document.getElementById('shedform-expiry-start');
            if (expiryStart) data.settings.expiry_start = expiryStart.value;

            var expiryEnd = document.getElementById('shedform-expiry-end');
            if (expiryEnd) data.settings.expiry_end = expiryEnd.value;

            data.settings.expiry_before_message = shedform_get_editor_content('shedform-expiry-before-message');
            data.settings.expiry_after_message = shedform_get_editor_content('shedform-expiry-after-message');

            // Save submission & file storage
            var saveSubmission = document.getElementById('shedform-save-submission');
            if (saveSubmission) data.settings.save_submission = saveSubmission.checked ? '1' : '0';
            var retentionDays = document.getElementById('shedform-retention-days');
            if (retentionDays) data.settings.retention_days = retentionDays.value || '0';
            // 拡張（アドオン）の設定: data-shedform-setting="キー" を付けた入力を、そのまま送る（キーは、PHP 側のフィルター shedform_setting_keys で許可されたものだけが保存される）
            document.querySelectorAll('[data-shedform-setting]').forEach(function (el) {
                var key = el.getAttribute('data-shedform-setting');
                if (!key) return;
                if (el.type === 'checkbox') { data.settings[key] = el.checked ? '1' : '0'; }
                else if (el.type === 'radio') { if (el.checked) data.settings[key] = el.value; }
                else { data.settings[key] = el.value; }
            });
            var notifyNoContent = document.getElementById('shedform-notify-no-content');
            if (notifyNoContent) data.settings.notify_no_content = notifyNoContent.checked ? '1' : '0';
            var saveMailLog = document.getElementById('shedform-save-mail-log');
            if (saveMailLog) data.settings.save_mail_log = saveMailLog.checked ? '1' : '0';

            var fileSave = document.getElementById('shedform-file-save-to-server');
            if (fileSave) data.settings.file_save_to_server = fileSave.checked ? '1' : '0';

            // Serial number
            var serialEnabled = document.getElementById('shedform-serial-enabled');
            if (serialEnabled) data.settings.serial_enabled = serialEnabled.checked ? '1' : '0';

            var serialPrefix = document.getElementById('shedform-serial-prefix');
            if (serialPrefix) data.settings.serial_prefix = serialPrefix.value;

            var serialDigits = document.getElementById('shedform-serial-digits');
            if (serialDigits) data.settings.serial_digits = serialDigits.value;

            var serialNext = document.getElementById('shedform-serial-next');
            if (serialNext) data.settings.serial_next = serialNext.value;

            // Button labels
            var btnKeys = ['btn_confirm', 'btn_submit', 'btn_back'];
            btnKeys.forEach(function (key) {
                var el = document.querySelector('[name="' + key + '"]');
                if (el) data.settings[key] = el.value;
            });

            // Turnstile settings
            var turnstileEnabled = document.getElementById('shedform-turnstile-enabled');
            if (turnstileEnabled) data.settings.turnstile_enabled = turnstileEnabled.checked ? '1' : '0';
            var turnstileRequire = document.getElementById('shedform-turnstile-require');
            if (turnstileRequire) data.settings.turnstile_require_keys = turnstileRequire.checked ? '1' : '0';

            var turnstileSelectKeys = ['turnstile_theme', 'turnstile_size'];
            turnstileSelectKeys.forEach(function (key) {
                var el = document.querySelector('[name="' + key + '"]');
                if (el) data.settings[key] = el.value;
            });

            var turnstilePosition = document.querySelector('[name="turnstile_position"]:checked');
            if (turnstilePosition) data.settings.turnstile_position = turnstilePosition.value;

            // Error messages
            var errorKeys = [
                'error_required', 'error_email', 'error_email_confirm', 'error_exclude_carrier',
                'error_min_length', 'error_max_length', 'error_pattern', 'error_char_type',
                'error_tel_type', 'error_date_type', 'error_min_value', 'error_max_value',
                'error_min_checked', 'error_max_checked',
                'error_general', 'error_session', 'error_turnstile'
            ];
            errorKeys.forEach(function (key) {
                var el = document.querySelector('[name="' + key + '"]');
                if (el) data.settings[key] = el.value;
            });

            // Security: Spam enabled toggle
            var spamEnabled = document.getElementById('shedform-spam-enabled');
            if (spamEnabled) data.settings.spam_enabled = spamEnabled.checked ? '1' : '0';

            // Security: Rate limiting
            var rateLimitEnabled = document.getElementById('shedform-rate-limit-enabled');
            if (rateLimitEnabled) data.settings.rate_limit_enabled = rateLimitEnabled.checked ? '1' : '0';

            var securityNumKeys = [
                'rate_limit_count', 'rate_limit_window',
                'spam_threshold_hold', 'spam_threshold_block',
                'score_no_japanese', 'score_blocked_phrase', 'score_many_urls', 'score_repeat_ip'
            ];
            securityNumKeys.forEach(function (key) {
                var el = document.querySelector('[name="' + key + '"]');
                if (el) data.settings[key] = el.value;
            });

            // Security: Blocked phrases (JSON from hidden input)
            var blockedPhrasesEl = document.getElementById('shedform-blocked-phrases-json');
            if (blockedPhrasesEl) {
                data.settings.blocked_phrases = blockedPhrasesEl.value;
            }

            // Security: Blocked IPs (textarea, keep as-is comma-separated)
            var blockedIpsEl = document.getElementById('shedform-blocked-ips');
            if (blockedIpsEl) data.settings.blocked_ips = blockedIpsEl.value;

            // Security: Domain block
            var domainBlockEnabled = document.getElementById('shedform-domain-block-enabled');
            if (domainBlockEnabled) data.settings.domain_block_enabled = domainBlockEnabled.checked ? '1' : '0';
            var domainBlockAction = document.getElementById('shedform-domain-block-action');
            if (domainBlockAction) data.settings.domain_block_action = domainBlockAction.value;
            var domainBlockScore = document.getElementById('shedform-domain-block-score');
            if (domainBlockScore) data.settings.domain_block_score = domainBlockScore.value;
            var domainBlockList = document.getElementById('shedform-domain-block-list');
            if (domainBlockList) data.settings.domain_block_list = domainBlockList.value;

            // Security: Company block
            var companyBlockEnabled = document.getElementById('shedform-company-block-enabled');
            if (companyBlockEnabled) data.settings.company_block_enabled = companyBlockEnabled.checked ? '1' : '0';
            var companyBlockFieldKey = document.getElementById('shedform-company-block-field-key');
            if (companyBlockFieldKey) data.settings.company_block_field_key = companyBlockFieldKey.value;
            var companyBlockAction = document.getElementById('shedform-company-block-action');
            if (companyBlockAction) data.settings.company_block_action = companyBlockAction.value;
            var companyBlockScore = document.getElementById('shedform-company-block-score');
            if (companyBlockScore) data.settings.company_block_score = companyBlockScore.value;
            var companyBlockList = document.getElementById('shedform-company-block-list');
            if (companyBlockList) data.settings.company_block_list = companyBlockList.value;

            // Color settings
            ['color_label_bg', 'color_label_text', 'color_border',
             'color_required_bg', 'color_required_text',
             'color_optional_bg', 'color_optional_text'].forEach(function (key) {
                var el = document.querySelector('.shedform-color-value[name="' + key + '"]');
                if (el) data.settings[key] = el.value;
            });

            // Custom CSS
            var customCssEl = document.getElementById('shedform-custom-css');
            if (customCssEl) data.settings.custom_css = customCssEl.value;

            // 送信したタイトル（完了時の入力欄の値ではなく、送った値で上部の表示を合わせる）
            var sentTitle = titleEl ? titleEl.value.trim() : '';
            shedform_admin_ajax('shedform_save_settings', data, function (json) {
                shedform_show_save_result(settingsBtn, json.success);
                // 基本設定でタイトルを保存したときは、上部の表示も合わせる
                if (json.success && sentTitle !== '') {
                    shedform_title_apply(sentTitle);
                }
            });
        }

        var settingsBtn = null;
        saveBtns.forEach(function (btn) {
            btn.addEventListener('click', function () {
                settingsBtn = this;
                shedform_do_save_settings();
            });
        });
    }

    /* -------------------------------------------------------
     * フォームタイトル: 画面上部でのインライン編集（タイトルだけを保存する）
     * ------------------------------------------------------- */
    // 保存済みのタイトルを、見出し・編集欄・基本設定タブの入力欄にそろえる
    function shedform_title_apply(title) {
        var display = document.getElementById('shedform-title-display');
        if (display) display.textContent = title;
        var input = document.getElementById('shedform-title-input');
        if (input) {
            input.value = title;
            input.setAttribute('data-saved', title);
        }
        var settingsInput = document.getElementById('shedform-form-title');
        if (settingsInput) settingsInput.value = title;
    }

    function shedform_admin_init_title_editor() {
        var editBtn   = document.getElementById('shedform-title-edit-btn');
        var editor    = document.getElementById('shedform-title-editor');
        var input     = document.getElementById('shedform-title-input');
        var saveBtn   = document.getElementById('shedform-title-save-btn');
        var cancelBtn = document.getElementById('shedform-title-cancel-btn');
        var status    = document.getElementById('shedform-title-status');
        var formIdEl  = document.getElementById('shedform-form-id');
        if (!editBtn || !editor || !input || !saveBtn || !cancelBtn || !status || !formIdEl) return;

        var i18n = (shedformAdmin && shedformAdmin.i18n) || {};
        var saveLabel = saveBtn.textContent.trim();
        var saving = false;

        function savedTitle() { return input.getAttribute('data-saved') || ''; }
        function isDirty() { return !editor.hidden && input.value.trim() !== savedTitle(); }

        function setStatus(text, kind) {
            status.textContent = text;
            status.className = 'shedform-title-status' + (kind ? ' is-' + kind : '');
        }

        function openEditor() {
            editor.hidden = false;
            editBtn.setAttribute('aria-expanded', 'true');
            editBtn.disabled = true;
            setStatus('', '');
            input.focus();
            input.select();
        }

        function closeEditor() {
            editor.hidden = true;
            editBtn.setAttribute('aria-expanded', 'false');
            editBtn.disabled = false;
            editBtn.focus();
        }

        function refreshDirty() {
            if (editor.hidden || saving) return;
            if (isDirty()) {
                setStatus(i18n.title_dirty || '', 'dirty');
            } else {
                setStatus('', '');
            }
        }

        function setBusy(busy) {
            saving = busy;
            saveBtn.disabled = busy;
            cancelBtn.disabled = busy;
            input.disabled = busy;
            saveBtn.textContent = busy ? (i18n.title_saving || '...') : saveLabel;
        }

        function save() {
            if (saving) return;
            var title = input.value.trim();
            if (title === '') {
                setStatus(i18n.title_empty || '', 'error');
                input.focus();
                return;
            }
            if (title === savedTitle()) {
                // 変更がないときは、保存せずに閉じる
                closeEditor();
                setStatus('', '');
                return;
            }
            setBusy(true);
            setStatus('', '');

            shedform_admin_ajax('shedform_save_form_title', { form_id: formIdEl.value, title: title }, function (json) {
                setBusy(false);
                if (json && json.success) {
                    shedform_title_apply(json.data && json.data.title ? json.data.title : title);
                    closeEditor();
                    var d = new Date();
                    var hh = ('0' + d.getHours()).slice(-2) + ':' + ('0' + d.getMinutes()).slice(-2);
                    setStatus((i18n.title_saved || '') + ' ' + hh, 'success');
                } else {
                    var msg = (json && typeof json.data === 'string' && json.data) ? json.data : (i18n.title_error || '');
                    setStatus(msg, 'error');
                    input.focus();
                }
            });
        }

        editBtn.addEventListener('click', openEditor);
        saveBtn.addEventListener('click', save);
        cancelBtn.addEventListener('click', function () {
            if (saving) return;
            input.value = savedTitle();
            setStatus('', '');
            closeEditor();
        });
        input.addEventListener('input', refreshDirty);
        input.addEventListener('keydown', function (e) {
            if (e.key === 'Enter') {
                e.preventDefault();
                save();
            } else if (e.key === 'Escape') {
                e.preventDefault();
                cancelBtn.click();
            }
        });

        // 未保存のまま画面を離れるときは、確認する
        window.addEventListener('beforeunload', function (e) {
            if (isDirty()) {
                e.preventDefault();
                e.returnValue = '';
            }
        });
    }

    /* -------------------------------------------------------
     * 入力数の上限に達した記録を消す（通知の「記録を消す」ボタン）
     * ------------------------------------------------------- */
    function shedform_admin_init_input_limit_clear() {
        document.querySelectorAll('.shedform-input-limit-notice .shedform-input-limit-clear').forEach(function (btn) {
            btn.addEventListener('click', function () {
                var notice = btn.closest('.shedform-input-limit-notice');
                if (!notice || btn.disabled) return;
                btn.disabled = true;
                shedform_admin_ajax('shedform_clear_input_limit_hit', { form_id: notice.getAttribute('data-form-id') }, function (json) {
                    if (json && json.success) {
                        notice.remove();
                        shedform_admin_show_notice('記録を消しました。', 'success');
                    } else {
                        btn.disabled = false;
                        shedform_admin_show_notice((json && typeof json.data === 'string' && json.data) ? json.data : shedformAdmin.i18n.error, 'error');
                    }
                });
            });
        });
    }

    /* -------------------------------------------------------
     * Shortcode copy button (form edit page)
     * ------------------------------------------------------- */
    (function () {
        var copyBtn = document.getElementById('shedform-copy-shortcode-btn');
        if (!copyBtn) return;
        copyBtn.addEventListener('click', function () {
            var shortcode = this.getAttribute('data-shortcode');
            navigator.clipboard.writeText(shortcode).then(function () {
                var msg = document.getElementById('shedform-copy-shortcode-msg');
                if (!msg) return;
                msg.style.display = 'inline';
                setTimeout(function () { msg.style.display = 'none'; }, 2000);
            }).catch(function () {
                /* clipboard unavailable (non-HTTPS or permission denied) — silent */
            });
        });
    }());

    /* -------------------------------------------------------
     * Form max-width: num + unit select → hidden field sync
     * ------------------------------------------------------- */
    (function () {
        var numEl  = document.getElementById('shedform-form-max-width-num');
        var unitEl = document.getElementById('shedform-form-max-width-unit');
        var hidEl  = document.getElementById('shedform-form-max-width');
        if (!numEl || !unitEl || !hidEl) return;

        function syncMaxWidth() {
            var unit = unitEl.value;
            if (unit === 'none') {
                numEl.disabled = true;
                hidEl.value = 'none';
            } else {
                numEl.disabled = false;
                var num = numEl.value.trim();
                hidEl.value = num !== '' ? num + unit : '800px';
            }
        }

        numEl.addEventListener('input', syncMaxWidth);
        unitEl.addEventListener('change', syncMaxWidth);
    }());

    /* -------------------------------------------------------
     * Postbox toggle
     * ------------------------------------------------------- */
    function shedform_admin_init_postbox_toggle() {
        document.querySelectorAll('.postbox .handlediv').forEach(function (btn) {
            btn.addEventListener('click', function () {
                var postbox = this.closest('.postbox');
                if (postbox) {
                    postbox.classList.toggle('closed');
                    var expanded = !postbox.classList.contains('closed');
                    this.setAttribute('aria-expanded', expanded ? 'true' : 'false');
                }
            });
        });
    }

    /* -------------------------------------------------------
     * Helper: Ajax request
     * ------------------------------------------------------- */
    function shedform_admin_ajax(action, data, callback) {
        var formData = new URLSearchParams();
        formData.append('action', action);
        formData.append('nonce', shedformAdmin.nonce);

        function appendData(prefix, obj) {
            if (Array.isArray(obj)) {
                obj.forEach(function (v, i) { formData.append(prefix + '[' + i + ']', v); });
            } else if (typeof obj === 'object' && obj !== null) {
                Object.keys(obj).forEach(function (k) { appendData(prefix + '[' + k + ']', obj[k]); });
            } else {
                formData.append(prefix, obj);
            }
        }
        Object.keys(data).forEach(function (k) { appendData(k, data[k]); });

        fetch(shedformAdmin.ajax_url, {
            method: 'POST',
            body: formData,
        })
        .then(function (res) { return res.json(); })
        .then(function (json) {
            if (callback) callback(json);
        })
        .catch(function (e) {
            console.error('[WSF Admin]', e);
        });
    }

    /* -------------------------------------------------------
     * Helper: Show notice
     * ------------------------------------------------------- */
    function shedform_admin_show_notice(message, type) {
        var notice = document.createElement('div');
        notice.className = 'shedform-save-notice';
        notice.textContent = message;
        if (type === 'error') notice.style.background = '#d63638';
        document.body.appendChild(notice);
        setTimeout(function () {
            notice.style.opacity = '0';
            setTimeout(function () { notice.remove(); }, 300);
        }, 2000);
    }

    /* -------------------------------------------------------
     * Helper: get/set element values
     * ------------------------------------------------------- */
    function getVal(id) {
        var el = document.getElementById(id);
        return el ? el.value : '';
    }

    function setVal(id, val) {
        var el = document.getElementById(id);
        if (el) el.value = val || '';
    }

    function getSelectVal(id) {
        var el = document.getElementById(id);
        return el ? el.value : '';
    }

    function setSelectVal(id, val) {
        var el = document.getElementById(id);
        if (el) el.value = val || '';
    }

    /* -------------------------------------------------------
     * Preview: debounce utility
     * ------------------------------------------------------- */
    function shedform_debounce(fn, wait) {
        var timer;
        return function () {
            clearTimeout(timer);
            timer = setTimeout(fn, wait);
        };
    }

    /* -------------------------------------------------------
     * Preview: collect form state from DOM
     * ------------------------------------------------------- */
    function shedform_collect_rows() {
        var rows = [];
        document.querySelectorAll('.shedform-row-item').forEach(function (rowEl) {
            var row_id = rowEl.dataset.rowId || '0';
            var colsEl = rowEl.querySelector('.shedform-row-columns-select');
            var columns = colsEl ? colsEl.value : 'full';
            var labelEl = rowEl.querySelector('.shedform-row-label-input');
            var row_label = labelEl ? labelEl.value : '';
            var fields = [];

            rowEl.querySelectorAll('.shedform-cell').forEach(function (cellEl) {
                var col_index = parseInt(cellEl.dataset.colIndex || '0', 10);
                var editBtn = cellEl.querySelector('.shedform-edit-field');
                if (editBtn) {
                    try {
                        var fd = JSON.parse(editBtn.getAttribute('data-field') || '{}');
                        fields.push({
                            field_id:    fd.id || '0',
                            col_index:   col_index,
                            field_key:   fd.field_key || '',
                            field_type:  fd.field_type || 'text',
                            label:       fd.label || '',
                            placeholder: fd.placeholder || '',
                            required:    fd.required || '0',
                            options:     fd.options || null,
                            validation:  fd.validation || null,
                            extras:      fd.extras || null,
                        });
                    } catch (e) {}
                }
            });

            rows.push({ row_id: row_id, row_label: row_label || null, columns: columns, fields: fields });
        });
        return rows;
    }

    /* -------------------------------------------------------
     * Layout bar: toggle label_width visibility
     * ------------------------------------------------------- */
    function shedform_admin_init_layout_bar() {
        var layoutSelect = document.getElementById('shedform-layout-style');
        if (!layoutSelect) return;

        function toggleLabelWidth() {
            var style = layoutSelect.value;
            var show = (style === 'table' || style === 'inline' || style === 'dl');
            document.querySelectorAll('.shedform-layout-bar-label-width').forEach(function (el) {
                el.style.display = show ? '' : 'none';
            });
        }

        toggleLabelWidth();
        layoutSelect.addEventListener('change', toggleLabelWidth);

        // レイアウト保存ボタン
        var saveLayoutBtn = document.querySelector('.shedform-save-layout-btn');
        if (saveLayoutBtn) {
            saveLayoutBtn.addEventListener('click', function () {
                var formId = document.getElementById('shedform-form-id');
                var data = {};
                if (formId) data.form_id = formId.value;
                var maxWidthEl = document.getElementById('shedform-form-max-width');
                data.settings = {
                    layout_style: layoutSelect.value,
                    label_width: document.getElementById('shedform-label-width').value,
                    form_max_width: maxWidthEl ? maxWidthEl.value : ''
                };
                shedform_admin_ajax('shedform_save_settings', data, function (json) {
                    var msg = document.querySelector('.shedform-layout-saved-msg');
                    if (msg) {
                        msg.style.display = 'inline';
                        msg.textContent = json.success ? '保存しました' : 'エラー';
                        msg.style.color = json.success ? '#00a32a' : '#d63638';
                        setTimeout(function () { msg.style.display = 'none'; }, 2000);
                    }
                });
            });
        }
    }

    function shedform_collect_form_state() {
        function getInputVal(selector) {
            var el = document.querySelector(selector);
            return el ? el.value : '';
        }
        var settings = {
            layout_style:     getInputVal('[name="layout_style"]') || 'table',
            label_width:      getInputVal('[name="label_width"]') || '30%',
            form_description: getInputVal('[name="form_description"]') || '',
            required_text:    getInputVal('[name="required_text"]') || '必須',
            optional_text:    getInputVal('[name="optional_text"]') || '任意',
            required_badge:   getInputVal('[name="required_badge"]') || 'badge',
            optional_badge:   getInputVal('[name="optional_badge"]') || 'badge',
        };
        ['color_label_bg', 'color_label_text', 'color_border',
         'color_required_bg', 'color_required_text',
         'color_optional_bg', 'color_optional_text'].forEach(function (key) {
            var el = document.querySelector('.shedform-color-value[name="' + key + '"]');
            if (el) settings[key] = el.value;
        });
        var customCssEl = document.getElementById('shedform-custom-css');
        if (customCssEl) settings.custom_css = customCssEl.value;
        return {
            settings: settings,
            rows: shedform_collect_rows(),
        };
    }

    /* -------------------------------------------------------
     * Preview: dispatch by active tab
     * ------------------------------------------------------- */
    function shedform_update_preview() {
        var tab = (typeof shedformPreview !== 'undefined') ? (shedformPreview.activeTab || 'fields') : 'fields';
        if (tab === 'mail') {
            shedform_update_preview_mail();
        } else if (tab === 'settings') {
            shedform_update_preview_complete();
        } else {
            shedform_update_preview_form();
        }
    }

    function shedform_update_preview_form() {
        var frame = document.getElementById('shedform-preview-frame');
        if (!frame) return;

        fetch(shedformAdmin.ajax_url, {
            method: 'POST',
            body: new URLSearchParams({
                action:    'shedform_render_preview',
                nonce:     shedformAdmin.nonce,
                form_data: JSON.stringify(shedform_collect_form_state()),
            }),
        })
        .then(function (res) { return res.json(); })
        .then(function (json) {
            if (json.success && json.data && json.data.html) {
                frame.srcdoc = json.data.html;
            }
        })
        .catch(function (e) { console.error('[WSF Preview]', e); });
    }

    function shedform_update_preview_mail() {
        var frame = document.getElementById('shedform-preview-frame');
        if (!frame) return;

        function getVal(name) {
            var el = document.querySelector('[name="' + name + '"]');
            return el ? el.value : '';
        }

        var adminTo       = getVal('admin_email_to');
        var adminCc       = getVal('admin_email_cc');
        var adminBcc      = getVal('admin_email_bcc');
        var adminReplyTo  = getVal('admin_email_reply_to');
        var adminSubject  = shedform_replace_mail_vars(getVal('admin_email_subject'));
        var adminBody     = shedform_replace_mail_vars(getVal('admin_email_body'));

        var replyTo       = shedform_replace_mail_vars(getVal('reply_email_to'));
        var replyCc       = getVal('reply_email_cc');
        var replyBcc      = getVal('reply_email_bcc');
        var replyReplyTo  = getVal('reply_email_reply_to');
        var replySubject  = shedform_replace_mail_vars(getVal('reply_email_subject'));
        var replyBody     = shedform_replace_mail_vars(getVal('reply_email_body'));

        function headerRow(label, value) {
            if (!value) return '';
            return '<div class="card-header-row"><span class="card-header-label">' +
                shedform_html_escape(label) + ':</span> ' + shedform_html_escape(value) + '</div>';
        }

        var html = '<!DOCTYPE html><html><head><meta charset="UTF-8"><style>' +
            'body{margin:0;padding:16px;background:#f0f0f1;font-family:-apple-system,BlinkMacSystemFont,"Segoe UI",sans-serif;}' +
            '.card{background:#fff;border:1px solid #dcdcde;border-radius:4px;margin-bottom:16px;overflow:hidden;}' +
            '.card-head{background:#f6f7f7;padding:10px 16px;border-bottom:1px solid #dcdcde;}' +
            '.card-tag{font-size:11px;font-weight:600;color:#787c82;text-transform:uppercase;letter-spacing:.05em;margin-bottom:4px;}' +
            '.card-subject{font-size:14px;font-weight:600;color:#1d2327;}' +
            '.card-headers{padding:10px 16px;border-bottom:1px solid #f0f0f1;font-size:12px;color:#50575e;line-height:1.8;}' +
            '.card-header-label{font-weight:600;color:#787c82;}' +
            '.card-body{padding:16px;font-size:13px;line-height:1.8;white-space:pre-wrap;color:#3c434a;}' +
            '</style></head><body>' +
            '<div class="card"><div class="card-head"><div class="card-tag">管理者通知</div>' +
            '<div class="card-subject">' + shedform_html_escape(adminSubject) + '</div></div>' +
            '<div class="card-headers">' +
            headerRow('To', adminTo || '（管理者メールアドレス）') +
            headerRow('CC', adminCc) +
            headerRow('BCC', adminBcc) +
            headerRow('Reply-To', adminReplyTo || '（送信者のメールアドレス）') +
            '</div>' +
            '<div class="card-body">' + shedform_html_escape(adminBody) + '</div></div>' +
            '<div class="card"><div class="card-head"><div class="card-tag">自動返信</div>' +
            '<div class="card-subject">' + shedform_html_escape(replySubject) + '</div></div>' +
            '<div class="card-headers">' +
            headerRow('To', replyTo || '（送信者のメールアドレス）') +
            headerRow('CC', replyCc) +
            headerRow('BCC', replyBcc) +
            headerRow('Reply-To', replyReplyTo) +
            '</div>' +
            '<div class="card-body">' + shedform_html_escape(replyBody) + '</div></div>' +
            '</body></html>';

        frame.srcdoc = html;
    }

    function shedform_update_preview_complete() {
        var frame = document.getElementById('shedform-preview-frame');
        if (!frame) return;

        var text  = shedform_get_editor_content('shedform-complete-message').trim();
        var content = text || '<p style="color:#787c82;">完了メッセージが未入力です。</p>';

        var html = '<!DOCTYPE html><html><head><meta charset="UTF-8"><style>' +
            'body{margin:0;padding:24px;background:#f0f0f1;font-family:-apple-system,BlinkMacSystemFont,"Segoe UI",sans-serif;}' +
            '.box{background:#fff;border:1px solid #dcdcde;border-radius:4px;padding:32px 40px;}' +
            '.box p{margin:0 0 1em;font-size:15px;line-height:1.8;color:#3c434a;}' +
            '.box p:last-child{margin-bottom:0;}' +
            '</style></head><body><div class="box">' + content + '</div></body></html>';

        frame.srcdoc = html;
    }

    function shedform_replace_mail_vars(text) {
        var siteName = (typeof shedformPreview !== 'undefined' && shedformPreview.siteName) ? shedformPreview.siteName : 'サイト名';
        var siteUrl  = (typeof shedformPreview !== 'undefined' && shedformPreview.siteUrl)  ? shedformPreview.siteUrl  : 'https://example.com';
        var domain   = siteUrl.replace(/^https?:\/\//, '').split('/')[0];
        var now = new Date();
        var pad = function (n) { return String(n).padStart(2, '0'); };
        var dateStr = now.getFullYear() + '-' + pad(now.getMonth() + 1) + '-' + pad(now.getDate()) +
                      ' ' + pad(now.getHours()) + ':' + pad(now.getMinutes()) + ':' + pad(now.getSeconds());
        var fields = (typeof shedformPreview !== 'undefined' && shedformPreview.fields) ? shedformPreview.fields : [];
        var allFields = fields.map(function (f) { return f.label + ': （サンプル値）'; }).join('\n') ||
                        '（フィールドが未登録です）';

        var result = text
            .replace(/\{site_name\}/g,  siteName)
            .replace(/\{site_url\}/g,   siteUrl)
            .replace(/\{domain\}/g,     domain)
            .replace(/\{date\}/g,       dateStr)
            .replace(/\{serial\}/g,     'FORM-20260319-000001')
            .replace(/\{all_fields\}/g, allFields);

        fields.forEach(function (f) {
            var re = new RegExp('\\{' + f.key.replace(/[.*+?^${}()|[\]\\]/g, '\\$&') + '\\}', 'g');
            result = result.replace(re, '（' + f.label + '）');
        });
        return result;
    }

    function shedform_html_escape(str) {
        return str.replace(/&/g, '&amp;').replace(/</g, '&lt;').replace(/>/g, '&gt;').replace(/"/g, '&quot;');
    }

    /* -------------------------------------------------------
     * Mail settings: template variable insertion
     * ------------------------------------------------------- */
    var mailSystemVars = [
        { key: '{site_name}',  label: 'サイト名' },
        { key: '{site_url}',   label: 'サイトURL' },
        { key: '{domain}',     label: 'ドメイン' },
        { key: '{date}',       label: '送信日時' },
        { key: '{serial}',     label: '受付番号' },
        { key: '{all_fields}', label: '全フィールド（一覧）' },
    ];

    function shedform_admin_init_mail_vars() {
        var tab = document.getElementById('shedform-tab-mail');
        if (!tab) return;

        // Target inputs and textareas that accept template variables
        var targets = tab.querySelectorAll(
            '[name="admin_email_from_name"], [name="admin_email_subject"], [name="admin_email_body"],' +
            '[name="reply_email_subject"], [name="reply_email_body"]'
        );

        targets.forEach(function (el) {
            var wrap = el.parentNode;

            // Create button
            var btn = document.createElement('button');
            btn.type = 'button';
            btn.className = 'button button-small shedform-var-insert-btn';
            btn.textContent = '変数を挿入 ▾';
            btn.style.marginTop = '4px';

            // Create dropdown
            var dropdown = document.createElement('div');
            dropdown.className = 'shedform-var-dropdown';
            dropdown.style.display = 'none';

            // System vars group
            shedform_build_var_group(dropdown, 'システム変数', mailSystemVars, el);

            // Field vars group (from shedformPreview.fields if available)
            var fieldVars = (typeof shedformPreview !== 'undefined' && shedformPreview.fields) ? shedformPreview.fields : [];
            if (fieldVars.length > 0) {
                var mapped = fieldVars.map(function (f) {
                    return { key: '{' + f.key + '}', label: f.label + '（' + f.key + '）' };
                });
                shedform_build_var_group(dropdown, 'フォームフィールド', mapped, el);
            }

            btn.addEventListener('click', function (e) {
                e.stopPropagation();
                var isOpen = dropdown.style.display !== 'none';
                // Close all other dropdowns
                document.querySelectorAll('.shedform-var-dropdown').forEach(function (d) {
                    d.style.display = 'none';
                });
                dropdown.style.display = isOpen ? 'none' : 'block';
            });

            var container = document.createElement('div');
            container.className = 'shedform-var-insert-wrap';
            container.appendChild(btn);
            container.appendChild(dropdown);
            wrap.appendChild(container);
        });

        // Close dropdown on outside click
        document.addEventListener('click', function () {
            document.querySelectorAll('.shedform-var-dropdown').forEach(function (d) {
                d.style.display = 'none';
            });
        });
    }

    function shedform_build_var_group(dropdown, groupLabel, vars, targetEl) {
        var header = document.createElement('div');
        header.className = 'shedform-var-group-label';
        header.textContent = groupLabel;
        dropdown.appendChild(header);

        vars.forEach(function (v) {
            var item = document.createElement('button');
            item.type = 'button';
            item.className = 'shedform-var-item';
            item.title = v.key;

            var keySpan = document.createElement('code');
            keySpan.textContent = v.key;
            var labelSpan = document.createElement('span');
            labelSpan.textContent = v.label;

            item.appendChild(keySpan);
            item.appendChild(labelSpan);

            item.addEventListener('click', function (e) {
                e.stopPropagation();
                shedform_insert_at_cursor(targetEl, v.key);
                dropdown.style.display = 'none';
            });

            dropdown.appendChild(item);
        });
    }

    function shedform_insert_at_cursor(el, text) {
        var start = el.selectionStart;
        var end = el.selectionEnd;
        el.value = el.value.substring(0, start) + text + el.value.substring(end);
        el.selectionStart = el.selectionEnd = start + text.length;
        el.focus();
    }

    /* -------------------------------------------------------
     * Resize handle: drag to resize builder/preview columns
     * ------------------------------------------------------- */
    function shedform_admin_init_resize() {
        var handle = document.getElementById('shedform-resize-handle');
        var pane = document.getElementById('shedform-preview-pane');
        if (!handle || !pane) return;

        // Restore saved width
        var saved = localStorage.getItem('shedform_preview_pane_width');
        if (saved) pane.style.width = saved + 'px';

        var startX, startWidth;

        handle.addEventListener('mousedown', function (e) {
            e.preventDefault();
            startX = e.clientX;
            startWidth = pane.offsetWidth;
            handle.classList.add('is-dragging');
            document.body.style.cursor = 'col-resize';
            document.body.style.userSelect = 'none';

            function onMove(e) {
                var dx = startX - e.clientX;
                var newWidth = Math.max(250, Math.min(800, startWidth + dx));
                pane.style.width = newWidth + 'px';
            }

            function onUp() {
                handle.classList.remove('is-dragging');
                document.body.style.cursor = '';
                document.body.style.userSelect = '';
                localStorage.setItem('shedform_preview_pane_width', parseInt(pane.style.width, 10));
                document.removeEventListener('mousemove', onMove);
                document.removeEventListener('mouseup', onUp);
            }

            document.addEventListener('mousemove', onMove);
            document.addEventListener('mouseup', onUp);
        });
    }

    /* -------------------------------------------------------
     * Preview: init
     * ------------------------------------------------------- */
    function shedform_admin_init_preview() {
        var frame = document.getElementById('shedform-preview-frame');
        if (!frame) return;

        var tab = (typeof shedformPreview !== 'undefined') ? (shedformPreview.activeTab || 'fields') : 'fields';

        shedform_preview_debounced = shedform_debounce(shedform_update_preview, 300);

        // Initial render
        shedform_update_preview();

        // Width selector
        document.querySelectorAll('[name="shedform_preview_width"]').forEach(function (radio) {
            radio.addEventListener('change', function () {
                if (this.value === '100%') {
                    frame.style.width = '';
                    frame.style.maxWidth = '';
                } else {
                    frame.style.width = this.value;
                    frame.style.maxWidth = this.value;
                }
            });
        });

        if (tab === 'fields') {
            ['[name="layout_style"]', '[name="label_width"]',
             '[name="required_text"]', '[name="optional_text"]',
             '[name="required_badge"]', '[name="optional_badge"]'].forEach(function (selector) {
                var el = document.querySelector(selector);
                if (el) {
                    el.addEventListener('change', shedform_preview_debounced);
                    el.addEventListener('input', shedform_preview_debounced);
                }
            });
        } else if (tab === 'mail') {
            ['admin_email_subject', 'admin_email_body', 'reply_email_subject', 'reply_email_body'].forEach(function (name) {
                var el = document.querySelector('[name="' + name + '"]');
                if (el) el.addEventListener('input', shedform_preview_debounced);
            });
        } else if (tab === 'settings') {
            // TinyMCE の初期化完了後にバインド
            if (typeof tinymce !== 'undefined') {
                tinymce.on('AddEditor', function (e) {
                    if (e.editor.id === 'shedform-complete-message') {
                        e.editor.on('input change keyup', shedform_preview_debounced);
                    }
                });
            }
            // テキストモードのフォールバック
            var msgEl = document.getElementById('shedform-complete-message');
            if (msgEl) msgEl.addEventListener('input', shedform_preview_debounced);
        }

    }

    /* -------------------------------------------------------
     * Submissions: status update + memo add (detail page)
     * ------------------------------------------------------- */
    function shedform_admin_init_submissions() {
        // Status update
        var statusSelect = document.getElementById('shedform-status-select');
        if (statusSelect) {
            statusSelect.addEventListener('change', function () {
                var submissionId = this.getAttribute('data-submission-id');
                var newStatus = this.value;
                var msgEl = document.getElementById('shedform-status-msg');

                var fd = new FormData();
                fd.append('action', 'shedform_update_status');
                fd.append('nonce', shedformAdmin.nonce);
                fd.append('submission_id', submissionId);
                fd.append('status', newStatus);

                fetch(shedformAdmin.ajax_url, { method: 'POST', body: fd })
                    .then(function (res) { return res.json(); })
                    .then(function (res) {
                        if (res.success) {
                            if (msgEl) {
                                msgEl.textContent = shedformAdmin.i18n.saved || '保存しました。';
                                setTimeout(function () { msgEl.textContent = ''; }, 2000);
                            }
                        } else {
                            if (msgEl) {
                                msgEl.textContent = (res.data && typeof res.data === 'string') ? res.data : (shedformAdmin.i18n.error || 'エラーが発生しました。');
                            }
                        }
                    })
                    .catch(function () {
                        if (msgEl) msgEl.textContent = shedformAdmin.i18n.error || 'エラーが発生しました。';
                    });
            });
        }

        // Memo add
        var memoBtn = document.getElementById('shedform-add-memo-btn');
        if (memoBtn) {
            memoBtn.addEventListener('click', function () {
                var textEl = document.getElementById('shedform-memo-text');
                var msgEl = document.getElementById('shedform-memo-msg');
                var listEl = document.getElementById('shedform-memo-list');
                var memo = textEl ? textEl.value.trim() : '';
                var submissionId = this.getAttribute('data-submission-id');

                if (!memo) {
                    if (msgEl) msgEl.textContent = 'メモを入力してください。';
                    return;
                }

                var fd = new FormData();
                fd.append('action', 'shedform_add_memo');
                fd.append('nonce', shedformAdmin.nonce);
                fd.append('submission_id', submissionId);
                fd.append('memo', memo);

                fetch(shedformAdmin.ajax_url, { method: 'POST', body: fd })
                    .then(function (res) { return res.json(); })
                    .then(function (res) {
                        if (res.success) {
                            // Remove "no memos" message
                            var noMemos = document.getElementById('shedform-no-memos');
                            if (noMemos) noMemos.remove();

                            // Append memo
                            var item = document.createElement('div');
                            item.className = 'shedform-memo-item';
                            item.style.borderBottom = '1px solid #ddd';
                            item.style.padding = '10px 0';

                            var meta = document.createElement('div');
                            meta.style.color = '#666';
                            meta.style.fontSize = '12px';
                            meta.style.marginBottom = '4px';
                            meta.textContent = res.data.created_by + ' - ' + res.data.created_at;

                            var body = document.createElement('div');
                            body.textContent = res.data.memo;

                            item.appendChild(meta);
                            item.appendChild(body);
                            listEl.appendChild(item);

                            textEl.value = '';
                            if (msgEl) {
                                msgEl.textContent = shedformAdmin.i18n.saved || '保存しました。';
                                setTimeout(function () { msgEl.textContent = ''; }, 2000);
                            }
                        } else {
                            if (msgEl) {
                                msgEl.textContent = (res.data && typeof res.data === 'string') ? res.data : (shedformAdmin.i18n.error || 'エラーが発生しました。');
                            }
                        }
                    })
                    .catch(function () {
                        if (msgEl) msgEl.textContent = shedformAdmin.i18n.error || 'エラーが発生しました。';
                    });
            });
        }

        // Restore submission (mark as normal, send mail)
        document.querySelectorAll('.shedform-restore-btn').forEach(function (btn) {
            btn.addEventListener('click', function () {
                if (!confirm('この送信を正常として処理し、メールを送信しますか？')) return;
                var submissionId = this.getAttribute('data-submission-id');
                var msgEl = document.getElementById('shedform-spam-action-msg');

                var fd = new FormData();
                fd.append('action', 'shedform_restore_submission');
                fd.append('nonce', shedformAdmin.nonce);
                fd.append('submission_id', submissionId);

                fetch(shedformAdmin.ajax_url, { method: 'POST', body: fd })
                    .then(function (res) { return res.json(); })
                    .then(function (res) {
                        if (msgEl) msgEl.textContent = res.success ? res.data : (res.data || 'エラー');
                        if (res.success) setTimeout(function () { location.reload(); }, 1500);
                    })
                    .catch(function () {
                        if (msgEl) msgEl.textContent = 'エラーが発生しました。';
                    });
            });
        });

        // Block IP
        document.querySelectorAll('.shedform-block-ip-btn').forEach(function (btn) {
            btn.addEventListener('click', function () {
                var ip = this.getAttribute('data-ip');
                var formId = this.getAttribute('data-form-id');
                if (!confirm(ip + ' をブロックリストに追加しますか？')) return;
                var msgEl = document.getElementById('shedform-spam-action-msg');

                var fd = new FormData();
                fd.append('action', 'shedform_block_ip');
                fd.append('nonce', shedformAdmin.nonce);
                fd.append('ip', ip);
                fd.append('form_id', formId);

                fetch(shedformAdmin.ajax_url, { method: 'POST', body: fd })
                    .then(function (res) { return res.json(); })
                    .then(function (res) {
                        if (msgEl) msgEl.textContent = res.success ? res.data : (res.data || 'エラー');
                    })
                    .catch(function () {
                        if (msgEl) msgEl.textContent = 'エラーが発生しました。';
                    });
            });
        });

        // Color pickers
        document.querySelectorAll('.shedform-color-picker').forEach(function (picker) {
            picker.addEventListener('input', function () {
                var key = this.getAttribute('data-key');
                var hidden = document.querySelector('.shedform-color-value[name="' + key + '"]');
                if (hidden) hidden.value = this.value;
            });
        });
        document.querySelectorAll('.shedform-color-reset').forEach(function (btn) {
            btn.addEventListener('click', function () {
                var key = this.getAttribute('data-key');
                var def = this.getAttribute('data-default');
                var picker = document.querySelector('.shedform-color-picker[data-key="' + key + '"]');
                var hidden = document.querySelector('.shedform-color-value[name="' + key + '"]');
                if (picker) picker.value = def;
                if (hidden) hidden.value = '';
            });
        });

        // Retention: show how many items the entered period would delete (nothing is deleted here)
        document.querySelectorAll('[data-shedform-retention]').forEach(function (input) {
            var note = input.closest('td').querySelector('.shedform-retention-note');
            var timer = null;
            var check = function () {
                var days = parseInt(input.value, 10) || 0;
                if (!note) return;
                if (days < 1) { note.textContent = ''; return; }
                var fd = new FormData();
                fd.append('action', 'shedform_retention_count');
                fd.append('nonce', shedformAdmin.nonce);
                fd.append('days', String(days));
                fd.append('kind', input.getAttribute('data-shedform-retention'));
                fd.append('form_id', input.getAttribute('data-form-id') || '0');
                fetch(shedformAdmin.ajax_url, { method: 'POST', body: fd })
                    .then(function (res) { return res.json(); })
                    .then(function (res) {
                        if (!res.success) { note.textContent = ''; return; }
                        note.textContent = res.data.count > 0
                            ? '現在、' + res.data.days + ' 日より古い ' + res.data.count + ' 件が対象です。保存すると、1 時間後以降の定期処理で削除され、元に戻せません。'
                            : '';
                    })
                    .catch(function () { note.textContent = ''; });
            };
            input.addEventListener('input', function () { clearTimeout(timer); timer = setTimeout(check, 500); });
            check();
        });

        // Delete all submissions
        var deleteAllBtn = document.getElementById('shedform-delete-all-btn');
        if (deleteAllBtn) {
            deleteAllBtn.addEventListener('click', function () {
                var formId = this.getAttribute('data-form-id') || '0';
                var scopeTotal = parseInt(this.getAttribute('data-scope-total'), 10) || 0;
                var scopeLabel = this.getAttribute('data-scope-label') || '';
                // 削除されるのは、絞り込み（ステータス・キーワード・期間）に関係なく、対象のフォームの全件。確認文に、その範囲を出す。
                var msg = '【' + scopeLabel + '】の送信データ ' + scopeTotal + ' 件を、すべて削除します。\n'
                    + (formId === '0' ? 'フォームを選んでいないため、全フォームの送信データ（項目・メモ・添付ファイルを含む）が対象です。\n' : '')
                    + '絞り込み中でも、絞り込みの結果だけではなく、全件が対象です。\nこの操作は取り消せません。削除しますか？';
                if (!confirm(msg)) return;

                var self = this;
                self.disabled = true;
                self.textContent = '削除中...';

                var fd = new FormData();
                fd.append('action', 'shedform_delete_all_submissions');
                fd.append('nonce', shedformAdmin.nonce);
                fd.append('form_id', formId);

                fetch(shedformAdmin.ajax_url, { method: 'POST', body: fd })
                    .then(function (res) { return res.json(); })
                    .then(function (res) {
                        if (res.success) {
                            window.location.href = shedformAdmin.admin_url + '?page=shedform-submissions';
                        } else {
                            alert(res.data || 'エラーが発生しました。');
                            self.disabled = false;
                            self.textContent = '全件削除';
                        }
                    })
                    .catch(function () {
                        alert('エラーが発生しました。');
                        self.disabled = false;
                        self.textContent = '全件削除';
                    });
            });
        }

        // Delete submission
        document.querySelectorAll('.shedform-delete-submission-btn').forEach(function (btn) {
            btn.addEventListener('click', function () {
                if (!confirm('この送信データを完全に削除しますか？この操作は取り消せません。')) return;
                var submissionId = this.getAttribute('data-submission-id');

                var fd = new FormData();
                fd.append('action', 'shedform_delete_submission');
                fd.append('nonce', shedformAdmin.nonce);
                fd.append('submission_id', submissionId);

                fetch(shedformAdmin.ajax_url, { method: 'POST', body: fd })
                    .then(function (res) { return res.json(); })
                    .then(function (res) {
                        if (res.success) {
                            // 詳細ページなら一覧に戻る、一覧なら行を削除
                            var row = btn.closest('tr');
                            if (row && row.closest('tbody')) {
                                row.remove();
                            } else {
                                window.location.href = shedformAdmin.admin_url + '?page=shedform-submissions';
                            }
                        } else {
                            alert(res.data || 'エラーが発生しました。');
                        }
                    })
                    .catch(function () {
                        alert('エラーが発生しました。');
                    });
            });
        });
    }

    /* -------------------------------------------------------
     * Blocked phrase table management
     * ------------------------------------------------------- */
    function shedform_admin_init_phrase_table() {
        var jsonInput = document.getElementById('shedform-blocked-phrases-json');
        var listEl    = document.getElementById('shedform-phrase-list');
        var addBtn    = document.getElementById('shedform-add-phrase-btn');
        var modal     = document.getElementById('shedform-phrase-modal');

        if (!jsonInput || !listEl) return;

        var phrases = [];
        try { phrases = JSON.parse(jsonInput.value) || []; } catch (e) { phrases = []; }

        var editIndex = -1; // -1 = new, >= 0 = editing

        var sectionLabels = { greeting: '挨拶文', body: '本文', closing: '締め', any: '共通' };
        var typeLabels    = { exact: '部分一致（含む）', regex: '正規表現' };

        function renderTable() {
            syncJson();
            listEl.innerHTML = '';
            if (phrases.length === 0) {
                listEl.innerHTML = '<tr><td colspan="6" style="text-align:center;color:#787c82;">フレーズが登録されていません</td></tr>';
                return;
            }
            phrases.forEach(function (item, idx) {
                var tr = document.createElement('tr');
                var phraseDisplay = item.phrase.length > 40 ? item.phrase.substring(0, 40) + '…' : item.phrase;
                tr.innerHTML =
                    '<td title="' + shedform_escAttr(item.phrase) + '"><code>' + shedform_escHtml(phraseDisplay) + '</code></td>' +
                    '<td><span class="shedform-field-type-badge">' + shedform_escHtml(typeLabels[item.type] || item.type) + '</span></td>' +
                    '<td><span class="shedform-field-type-badge">' + shedform_escHtml(sectionLabels[item.section] || item.section) + '</span></td>' +
                    '<td>' + parseInt(item.score, 10) + '</td>' +
                    '<td>' + (item.enabled ? '✓' : '—') + '</td>' +
                    '<td>' +
                        '<button type="button" class="button button-small shedform-phrase-edit" data-idx="' + idx + '">編集</button> ' +
                        '<button type="button" class="button button-small button-link-delete shedform-phrase-del" data-idx="' + idx + '">削除</button>' +
                    '</td>';
                listEl.appendChild(tr);
            });
        }

        function syncJson() {
            jsonInput.value = JSON.stringify(phrases);
        }

        function shedform_escHtml(s) {
            var d = document.createElement('div');
            d.appendChild(document.createTextNode(s));
            return d.innerHTML;
        }

        function shedform_escAttr(s) {
            return s.replace(/&/g,'&amp;').replace(/"/g,'&quot;').replace(/</g,'&lt;').replace(/>/g,'&gt;');
        }

        // Event delegation for edit/delete
        listEl.addEventListener('click', function (e) {
            var editBtn = e.target.closest('.shedform-phrase-edit');
            var delBtn  = e.target.closest('.shedform-phrase-del');

            if (editBtn) {
                var idx = parseInt(editBtn.dataset.idx, 10);
                openModal(idx);
            }
            if (delBtn) {
                var idx2 = parseInt(delBtn.dataset.idx, 10);
                if (confirm('このフレーズを削除しますか？')) {
                    phrases.splice(idx2, 1);
                    renderTable();
                }
            }
        });

        // Add button
        if (addBtn) {
            addBtn.addEventListener('click', function () { openModal(-1); });
        }

        // Modal handling
        function openModal(idx) {
            if (!modal) return;
            editIndex = idx;

            var titleEl = document.getElementById('shedform-phrase-modal-title');
            var textEl  = document.getElementById('shedform-phrase-text');
            var scoreEl = document.getElementById('shedform-phrase-score');
            var secEl   = document.getElementById('shedform-phrase-section');
            var enEl    = document.getElementById('shedform-phrase-enabled');
            var errEl   = document.getElementById('shedform-phrase-error');

            if (errEl) errEl.style.display = 'none';

            if (idx >= 0 && phrases[idx]) {
                var item = phrases[idx];
                titleEl.textContent = 'NGフレーズ編集';
                textEl.value  = item.phrase;
                scoreEl.value = item.score;
                secEl.value   = item.section || 'body';
                enEl.checked  = item.enabled !== false;
                // Set type radio
                var typeRadio = document.querySelector('[name="shedform_phrase_type"][value="' + (item.type || 'exact') + '"]');
                if (typeRadio) typeRadio.checked = true;
            } else {
                titleEl.textContent = 'NGフレーズ追加';
                textEl.value  = '';
                scoreEl.value = 60;
                secEl.value   = 'body';
                enEl.checked  = true;
                var exactRadio = document.querySelector('[name="shedform_phrase_type"][value="exact"]');
                if (exactRadio) exactRadio.checked = true;
            }

            // Toggle regex hint
            updateRegexHint();
            modal.style.display = 'flex';
        }

        function closeModal() {
            if (modal) modal.style.display = 'none';
        }

        function updateRegexHint() {
            var hint = document.getElementById('shedform-regex-hint');
            var selected = document.querySelector('[name="shedform_phrase_type"]:checked');
            if (hint && selected) {
                hint.style.display = selected.value === 'regex' ? '' : 'none';
            }
        }

        // Radio change for regex hint
        document.querySelectorAll('[name="shedform_phrase_type"]').forEach(function (radio) {
            radio.addEventListener('change', updateRegexHint);
        });

        // Modal close
        var closeBtn  = document.getElementById('shedform-phrase-modal-close');
        var cancelBtn = document.getElementById('shedform-phrase-cancel');
        if (closeBtn)  closeBtn.addEventListener('click', closeModal);
        if (cancelBtn) cancelBtn.addEventListener('click', closeModal);

        if (modal) {
            modal.addEventListener('click', function (e) {
                if (e.target === modal) closeModal();
            });
        }

        // Save phrase
        var saveBtn = document.getElementById('shedform-phrase-save');
        if (saveBtn) {
            saveBtn.addEventListener('click', function () {
                var textEl  = document.getElementById('shedform-phrase-text');
                var scoreEl = document.getElementById('shedform-phrase-score');
                var secEl   = document.getElementById('shedform-phrase-section');
                var enEl    = document.getElementById('shedform-phrase-enabled');
                var errEl   = document.getElementById('shedform-phrase-error');
                var typeVal = (document.querySelector('[name="shedform_phrase_type"]:checked') || {}).value || 'exact';

                var phrase = (textEl.value || '').trim();
                if (!phrase) {
                    if (errEl) { errEl.textContent = 'フレーズを入力してください。'; errEl.style.display = ''; }
                    return;
                }

                // Regex validation
                if (typeVal === 'regex') {
                    try {
                        new RegExp(phrase, 'u');
                    } catch (e) {
                        if (errEl) { errEl.textContent = '正規表現パターンが不正です: ' + e.message; errEl.style.display = ''; }
                        return;
                    }
                }

                var entry = {
                    phrase:  phrase,
                    type:    typeVal,
                    score:   parseInt(scoreEl.value, 10) || 60,
                    section: secEl.value || 'body',
                    enabled: enEl.checked
                };

                if (editIndex >= 0) {
                    phrases[editIndex] = entry;
                } else {
                    phrases.push(entry);
                }

                renderTable();
                closeModal();
            });
        }

        // Initial render
        renderTable();

        // 全クリアボタン
        var clearBtn = document.getElementById('shedform-phrase-clear');
        if (clearBtn) {
            clearBtn.addEventListener('click', function () {
                if (!confirm('全てのNGフレーズを削除しますか？\nこの操作はフォームを保存するまで反映されません。')) return;
                phrases = [];
                renderTable();
            });
        }

        // デフォルトに戻すボタン
        var resetBtn = document.getElementById('shedform-phrase-reset');
        if (resetBtn) {
            resetBtn.addEventListener('click', function () {
                if (!confirm('NGフレーズをデフォルト設定に戻しますか？\n現在の設定は失われます。\nこの操作はフォームを保存するまで反映されません。')) return;
                fetch(ajaxurl, {
                    method: 'POST',
                    body: new URLSearchParams({
                        action: 'shedform_get_default_phrases',
                        nonce: shedformAdmin.nonce
                    })
                })
                .then(function (r) { return r.json(); })
                .then(function (json) {
                    if (!json.success) { alert('エラーが発生しました。'); return; }
                    phrases = json.data.phrases;
                    renderTable();
                });
            });
        }

        // クラウドから取得ボタン
        var cloudFetchBtn = document.getElementById('shedform-phrase-cloud-fetch');
        if (cloudFetchBtn) {
            cloudFetchBtn.addEventListener('click', function () {
                var btn = this;
                btn.disabled = true;
                btn.textContent = '取得中...';

                fetch(ajaxurl, {
                    method: 'POST',
                    body: new URLSearchParams({
                        action: 'shedform_fetch_cloud_phrases',
                        nonce: shedformAdmin.nonce
                    })
                })
                .then(function (r) { return r.json(); })
                .then(function (json) {
                    btn.disabled = false;
                    btn.textContent = '☁ クラウドから取得';

                    if (!json.success) {
                        alert(json.data || '取得に失敗しました。');
                        return;
                    }

                    var data = json.data;
                    if (confirm('最新フレーズを取得しました（' + data.count + '件 / v' + data.version + '）\nNGフレーズ一覧を更新しますか？')) {
                        phrases = data.phrases;
                        renderTable();
                    }
                })
                .catch(function () {
                    btn.disabled = false;
                    btn.textContent = '☁ クラウドから取得';
                    alert('ネットワークエラーが発生しました。');
                });
            });
        }
    }

    // NGフレーズ検証ツール
    var spamVerifyBtn = document.getElementById( 'shedform-spam-verify-btn' );
    if ( spamVerifyBtn ) {
        spamVerifyBtn.addEventListener( 'click', async function() {
            var text   = document.getElementById( 'shedform-spam-verify-text' ).value.trim();
            var formId = document.getElementById( 'shedform-form-id' ).value;

            if ( ! text ) {
                alert( 'テキストを入力してください。' );
                return;
            }

            this.disabled    = true;
            this.textContent = '判定中...';

            try {
                var res = await fetch( ajaxurl, {
                    method: 'POST',
                    body:   new URLSearchParams( {
                        action:  'shedform_verify_spam_score',
                        nonce:   shedformAdmin.nonce,
                        form_id: formId,
                        text:    text,
                    } ),
                } );
                var json = await res.json();

                this.disabled    = false;
                this.textContent = '判定する';

                if ( ! json.success ) {
                    alert( json.data );
                    return;
                }

                shedform_render_spam_result( json.data );
            } catch ( e ) {
                this.disabled    = false;
                this.textContent = '判定する';
                alert( 'エラーが発生しました。' );
            }
        } );
    }

    function shedform_render_spam_result( data ) {
        var result  = document.getElementById( 'shedform-spam-result' );
        var labels  = { allow: '通過', hold: '保留', block: 'ブロック' };
        var colors  = { allow: '#27ae60', hold: '#e67e22', block: '#c0392b' };
        var action  = data.action;

        var html = '<div style="margin-bottom:12px">'
            + '<span style="font-size:18px;font-weight:700;color:' + colors[action] + '">'
            + '● ' + labels[action] + '（スコア: ' + data.score + '点）'
            + '</span>'
            + '<span style="font-size:12px;color:#666;margin-left:12px">'
            + '閾値: 保留' + data.threshold_hold + '点以上 / ブロック' + data.threshold_block + '点以上'
            + '</span>'
            + '</div>';

        if ( data.hits.length ) {
            var sectionLabels = { greeting: '挨拶文', body: '本文', closing: '締め', bonus: 'ボーナス', any: '共通' };
            var typeLabels    = { exact: '部分一致（含む）', regex: '正規表現', bonus: 'ボーナス' };

            html += '<table class="widefat striped shedform-spam-hits-table">'
                + '<thead><tr>'
                + '<th>フレーズ</th>'
                + '<th style="width:60px;text-align:center">スコア</th>'
                + '<th style="width:80px;text-align:center">セクション</th>'
                + '<th style="width:80px;text-align:center">タイプ</th>'
                + '</tr></thead><tbody>';

            data.hits.forEach( function( hit ) {
                html += '<tr>'
                    + '<td><code>' + shedformEscHtml( hit.phrase ) + '</code></td>'
                    + '<td style="text-align:center;font-weight:700;color:#c0392b">+' + hit.score + '</td>'
                    + '<td style="text-align:center">' + ( sectionLabels[hit.section] || hit.section ) + '</td>'
                    + '<td style="text-align:center">' + ( typeLabels[hit.type] || hit.type ) + '</td>'
                    + '</tr>';
            } );

            html += '</tbody></table>';
        } else {
            html += '<p style="color:#27ae60">ヒットしたNGフレーズはありませんでした。</p>';
        }

        result.innerHTML  = html;
        result.style.display = 'block';
        result.className  = 'shedform-result-' + action;
    }

    /* -------------------------------------------------------
     * Mail toggle (ON/OFF greyed out)
     * ------------------------------------------------------- */
    function shedform_admin_init_mail_toggles() {
        [
            { checkbox: 'shedform_admin_mail_enabled', body: 'shedform_admin_mail_body' },
            { checkbox: 'shedform_reply_mail_enabled', body: 'shedform_reply_mail_body' },
        ].forEach(function (item) {
            var checkbox = document.getElementById(item.checkbox);
            var body     = document.getElementById(item.body);
            if (!checkbox || !body) return;

            function toggle() {
                if (checkbox.checked) {
                    body.style.opacity = '1';
                    body.style.pointerEvents = 'auto';
                } else {
                    body.style.opacity = '0.4';
                    body.style.pointerEvents = 'none';
                }
            }

            toggle();
            checkbox.addEventListener('change', toggle);
        });
    }

    /* -------------------------------------------------------
     * 未保存警告ダイアログ
     * ------------------------------------------------------- */
    function shedform_admin_init_unsaved_warning() {
        // フォーム編集画面でのみ動作
        var formEditPage = document.getElementById('shedform-form-id');
        if (!formEditPage) return;

        var isDirty = false;
        var isSaving = false;

        // メール設定・基本設定・エラー文言タブでのみ変更検知（フィールド設定は自動保存のため除外）
        function isWatchedTab(el) {
            return el.closest('#shedform-tab-mail') || el.closest('#shedform-tab-settings') || el.closest('#shedform-tab-errors');
        }

        document.addEventListener('input', function (e) {
            if (isWatchedTab(e.target)) isDirty = true;
        });
        document.addEventListener('change', function (e) {
            if (isWatchedTab(e.target)) isDirty = true;
        });

        // TinyMCE の変更検知
        if (typeof tinymce !== 'undefined') {
            tinymce.on('AddEditor', function (e) {
                e.editor.on('input change keyup', function () {
                    isDirty = true;
                });
            });
        }

        // 保存ボタンクリック時はダーティフラグをリセット
        document.querySelectorAll('.shedform-save-mail-btn, .shedform-save-settings-btn, .shedform-save-layout-btn').forEach(function (btn) {
            btn.addEventListener('click', function () {
                isSaving = true;
            });
        });

        // Ajax保存完了時にダーティフラグをリセット（成功時）
        var origXHROpen = XMLHttpRequest.prototype.open;
        XMLHttpRequest.prototype.open = function () {
            this.addEventListener('load', function () {
                if (isSaving) {
                    isDirty = false;
                    isSaving = false;
                }
            });
            origXHROpen.apply(this, arguments);
        };

        // ページ離脱・タブ移動時の警告
        window.addEventListener('beforeunload', function (e) {
            if (isDirty && !isSaving) {
                e.preventDefault();
                e.returnValue = '';
            }
        });
    }

    /* -------------------------------------------------------
     * AJAX 接続テスト
     * ------------------------------------------------------- */
    function shedform_admin_init_ajax_test() {
        var btn    = document.getElementById('shedform-ajax-test-btn');
        var result = document.getElementById('shedform-ajax-test-result');
        if (!btn || !result) return;

        btn.addEventListener('click', function () {
            btn.disabled = true;
            result.textContent = shedformAdmin.i18n.ajax_test_checking;
            result.style.color = '#666';

            var controller = new AbortController();
            var timer = setTimeout(function () { controller.abort(); }, 8000);

            var params = new URLSearchParams();
            params.append('action', 'shedform_connectivity_test');
            params.append('nonce', shedformAdmin.nonce);

            fetch(shedformAdmin.ajax_url, {
                method: 'POST',
                body: params,
                signal: controller.signal,
            })
            .then(function (res) {
                clearTimeout(timer);
                if (!res.ok) {
                    var msg = shedformAdmin.i18n.ajax_test_blocked.replace('{status}', res.status);
                    throw new Error(msg);
                }
                return res.json();
            })
            .then(function (json) {
                btn.disabled = false;
                if (json && json.success) {
                    result.textContent = shedformAdmin.i18n.ajax_test_ok;
                    result.style.color = '#008a00';
                } else {
                    result.textContent = shedformAdmin.i18n.error;
                    result.style.color = '#d63638';
                }
            })
            .catch(function (e) {
                clearTimeout(timer);
                btn.disabled = false;
                if (e.name === 'AbortError') {
                    result.textContent = shedformAdmin.i18n.ajax_test_timeout;
                } else {
                    result.textContent = e.message || shedformAdmin.i18n.ajax_test_error;
                }
                result.style.color = '#d63638';
            });
        });
    }

    /* -------------------------------------------------------
     * Google Chat テスト送信
     * ------------------------------------------------------- */
    function shedform_admin_init_gchat_test() {
        var btn    = document.getElementById('shedform-gchat-test-btn');
        var result = document.getElementById('shedform-gchat-test-result');
        if (!btn || !result) return;

        btn.addEventListener('click', function () {
            var webhookEl = document.getElementById('shedform-gchat-webhook');
            var bodyEl    = document.getElementById('shedform-gchat-body');
            if (!webhookEl) return;

            btn.disabled = true;
            result.textContent = shedformAdmin.i18n.gchat_test_sending;
            result.style.color = '#666';

            var params = new URLSearchParams();
            params.append('action', 'shedform_test_gchat');
            params.append('nonce', shedformAdmin.nonce);
            params.append('gchat_webhook', webhookEl.value);
            params.append('gchat_body', bodyEl ? bodyEl.value : '');

            fetch(shedformAdmin.ajax_url, { method: 'POST', body: params })
            .then(function (res) { return res.json(); })
            .then(function (json) {
                btn.disabled = false;
                if (json && json.success) {
                    result.textContent = json.data || shedformAdmin.i18n.saved;
                    result.style.color = '#008a00';
                } else {
                    result.textContent = json.data || shedformAdmin.i18n.error;
                    result.style.color = '#d63638';
                }
            })
            .catch(function () {
                btn.disabled = false;
                result.textContent = shedformAdmin.i18n.error;
                result.style.color = '#d63638';
            });
        });
    }

    /* -------------------------------------------------------
     * LINE テスト送信
     * ------------------------------------------------------- */
    function shedform_admin_init_line_test() {
        var btn    = document.getElementById('shedform-line-test-btn');
        var result = document.getElementById('shedform-line-test-result');
        if (!btn || !result) return;

        btn.addEventListener('click', function () {
            var tokenEl  = document.getElementById('shedform-line-channel-token');
            var userIdEl = document.getElementById('shedform-line-user-id');
            var bodyEl   = document.getElementById('shedform-line-body');
            if (!tokenEl || !userIdEl) return;

            btn.disabled = true;
            result.textContent = shedformAdmin.i18n.line_test_sending;
            result.style.color = '#666';

            var params = new URLSearchParams();
            params.append('action', 'shedform_test_line');
            params.append('nonce', shedformAdmin.nonce);
            params.append('line_channel_token', tokenEl.value);
            params.append('line_user_id', userIdEl.value);
            params.append('line_body', bodyEl ? bodyEl.value : '');

            fetch(shedformAdmin.ajax_url, { method: 'POST', body: params })
            .then(function (res) { return res.json(); })
            .then(function (json) {
                btn.disabled = false;
                if (json && json.success) {
                    result.textContent = json.data || shedformAdmin.i18n.saved;
                    result.style.color = '#008a00';
                } else {
                    result.textContent = json.data || shedformAdmin.i18n.error;
                    result.style.color = '#d63638';
                }
            })
            .catch(function () {
                btn.disabled = false;
                result.textContent = shedformAdmin.i18n.error;
                result.style.color = '#d63638';
            });
        });
    }

})();
