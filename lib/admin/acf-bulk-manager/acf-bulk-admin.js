(function () {
    'use strict';

    document.addEventListener('DOMContentLoaded', function () {
        var wrap = document.querySelector('.koto-abm-wrap');
        if (!wrap) return;

        var fieldsData = {};
        var siblings = {};
        try {
            fieldsData = JSON.parse(wrap.getAttribute('data-fields-json') || '{}');
            siblings = JSON.parse(wrap.getAttribute('data-siblings-json') || '{}');
        } catch (e) {
            fieldsData = {};
            siblings = {};
        }

        // 1. 適用ボタンの確認ダイアログ
        wrap.querySelectorAll('.koto-abm-confirm-apply').forEach(function (btn) {
            btn.addEventListener('click', function (ev) {
                var msg = btn.getAttribute('data-confirm-msg') || 'DBとacf-jsonへ反映します。よろしいですか？';
                if (!window.confirm(msg)) {
                    ev.preventDefault();
                }
            });
        });

        // 2. 不足・差分フィールドの一括選択
        var btnCheckDiff = wrap.querySelector('.koto-abm-check-diff-fields');
        if (btnCheckDiff) {
            btnCheckDiff.addEventListener('click', function () {
                wrap.querySelectorAll('.koto-abm-sync-cb').forEach(function (cb) {
                    cb.checked = true;
                });
            });
        }
        var btnUncheckAll = wrap.querySelector('.koto-abm-uncheck-all-sync');
        if (btnUncheckAll) {
            btnUncheckAll.addEventListener('click', function () {
                wrap.querySelectorAll('.koto-abm-sync-cb').forEach(function (cb) {
                    cb.checked = false;
                });
            });
        }

        // 3. 書き込み先ワンクリック選択
        wrap.querySelectorAll('.koto-abm-select-targets').forEach(function (btn) {
            btn.addEventListener('click', function () {
                var scope = btn.getAttribute('data-scope');
                var containerId = btn.getAttribute('data-container');
                var container = document.getElementById(containerId);
                if (!container) return;
                container.querySelectorAll('input[type="checkbox"]').forEach(function (cb) {
                    var variant = cb.getAttribute('data-variant') || '';
                    if (scope === 'all') cb.checked = true;
                    else if (scope === 'none') cb.checked = false;
                    else cb.checked = (variant === scope);
                });
            });
        });

        // 4. フィールド型に応じた追加フォームの開閉
        function toggleTypeExtras(prefix, typeVal) {
            wrap.querySelectorAll('.koto-abm-type-extra[data-for-prefix="' + prefix + '"]').forEach(function (box) {
                var types = (box.getAttribute('data-types') || '').split(',');
                if (types.indexOf(typeVal) !== -1) {
                    box.classList.remove('is-hidden');
                } else {
                    box.classList.add('is-hidden');
                }
            });
        }

        wrap.querySelectorAll('.koto-abm-type-select').forEach(function (sel) {
            var prefix = sel.getAttribute('data-prefix') || 'new';
            toggleTypeExtras(prefix, sel.value);
            sel.addEventListener('change', function () {
                toggleTypeExtras(prefix, sel.value);
            });
        });

        // 5. 条件ビルダー (OR × AND)
        var groupCounterMap = {};

        function createSiblingSelect(nameAttr, selectedVal) {
            var sel = document.createElement('select');
            sel.name = nameAttr;
            var emptyOpt = document.createElement('option');
            emptyOpt.value = '';
            emptyOpt.textContent = '-- フィールド --';
            sel.appendChild(emptyOpt);

            Object.keys(siblings).forEach(function (fn) {
                var opt = document.createElement('option');
                opt.value = fn;
                opt.textContent = siblings[fn];
                if (fn === selectedVal) opt.selected = true;
                sel.appendChild(opt);
            });
            return sel;
        }

        function createOperatorSelect(nameAttr, selectedVal) {
            var ops = [
                ['==', '== (等しい)'],
                ['!=', '!= (異なる)'],
                ['>', '> (より大きい)'],
                ['<', '< (より小さい)'],
                ['!=empty', '!=empty (空でない)'],
                ['==empty', '==empty (空である)']
            ];
            var sel = document.createElement('select');
            sel.name = nameAttr;
            ops.forEach(function (pair) {
                var opt = document.createElement('option');
                opt.value = pair[0];
                opt.textContent = pair[1];
                if (pair[0] === selectedVal) opt.selected = true;
                sel.appendChild(opt);
            });
            return sel;
        }

        function appendRuleRow(groupEl, inputPrefix, gIdx, rIdx, ruleData) {
            var data = ruleData || {};
            var row = document.createElement('div');
            row.className = 'koto-abm-cond-rule';

            var fSel = createSiblingSelect(inputPrefix + '[' + gIdx + '][' + rIdx + '][field_name]', data.field_name || '');
            var oSel = createOperatorSelect(inputPrefix + '[' + gIdx + '][' + rIdx + '][operator]', data.operator || '==');
            var vInp = document.createElement('input');
            vInp.type = 'text';
            vInp.name = inputPrefix + '[' + gIdx + '][' + rIdx + '][value]';
            vInp.placeholder = '値 (例: hp_up / 1)';
            vInp.value = data.value !== undefined ? String(data.value) : '';

            function syncValVisibility() {
                if (oSel.value === '!=empty' || oSel.value === '==empty') {
                    vInp.classList.add('is-hidden');
                } else {
                    vInp.classList.remove('is-hidden');
                }
            }
            oSel.addEventListener('change', syncValVisibility);
            syncValVisibility();

            var delBtn = document.createElement('button');
            delBtn.type = 'button';
            delBtn.className = 'button';
            delBtn.textContent = '削除';
            delBtn.addEventListener('click', function () {
                row.remove();
            });

            row.appendChild(fSel);
            row.appendChild(oSel);
            row.appendChild(vInp);
            row.appendChild(delBtn);
            groupEl.appendChild(row);
        }

        function appendOrGroup(builderEl, initialRules) {
            var inputPrefix = builderEl.getAttribute('data-input-name');
            var idKey = builderEl.id;
            if (groupCounterMap[idKey] === undefined) {
                groupCounterMap[idKey] = 0;
            }
            var gIdx = groupCounterMap[idKey]++;
            var ruleIdx = 0;

            var groupEl = document.createElement('div');
            groupEl.className = 'koto-abm-cond-group';

            var head = document.createElement('div');
            head.className = 'koto-abm-cond-group-head';
            var title = document.createElement('span');
            title.textContent = 'ORグループ #' + (gIdx + 1) + '（グループ内は AND 条件）';

            var btnWrap = document.createElement('div');
            var addAndBtn = document.createElement('button');
            addAndBtn.type = 'button';
            addAndBtn.className = 'button';
            addAndBtn.textContent = '+ AND行';
            addAndBtn.addEventListener('click', function () {
                appendRuleRow(groupEl, inputPrefix, gIdx, ruleIdx++, {});
            });
            var delGrpBtn = document.createElement('button');
            delGrpBtn.type = 'button';
            delGrpBtn.className = 'button';
            delGrpBtn.textContent = 'グループ削除';
            delGrpBtn.addEventListener('click', function () {
                groupEl.remove();
            });
            btnWrap.appendChild(addAndBtn);
            btnWrap.appendChild(document.createTextNode(' '));
            btnWrap.appendChild(delGrpBtn);

            head.appendChild(title);
            head.appendChild(btnWrap);
            groupEl.appendChild(head);

            var list = Array.isArray(initialRules) && initialRules.length > 0 ? initialRules : [{}];
            list.forEach(function (r) {
                appendRuleRow(groupEl, inputPrefix, gIdx, ruleIdx++, r);
            });

            builderEl.appendChild(groupEl);
        }

        wrap.querySelectorAll('.koto-abm-add-or-group').forEach(function (btn) {
            btn.addEventListener('click', function () {
                var builder = document.getElementById(btn.getAttribute('data-builder'));
                if (builder) {
                    appendOrGroup(builder, [{}]);
                }
            });
        });

        // 6. 既存フィールド更新フォーム: 選択時に現在の値を自動セット＆保護箇所を自動解除
        var updSelect = document.getElementById('upd_field_name');
        if (updSelect) {
            updSelect.addEventListener('change', function () {
                var fn = updSelect.value;
                var info = fieldsData[fn] || null;
                var labelEl = document.getElementById('upd_label');
                var instEl = document.getElementById('upd_instructions');
                var choicesEl = document.getElementById('upd_choices');
                var condBuilder = document.getElementById('upd-cond-builder');
                var protectNotice = document.getElementById('upd-protect-notice');
                var targetsBox = document.getElementById('upd-targets');

                if (condBuilder) {
                    condBuilder.innerHTML = '';
                    groupCounterMap[condBuilder.id] = 0;
                }

                if (!info) {
                    if (protectNotice) protectNotice.classList.add('is-hidden');
                    return;
                }

                if (labelEl) labelEl.value = info.label || '';
                if (instEl) instEl.value = info.instructions || '';
                if (choicesEl) choicesEl.value = info.choices_text || '';

                if (condBuilder && Array.isArray(info.sample_cond) && info.sample_cond.length > 0) {
                    info.sample_cond.forEach(function (orRules) {
                        appendOrGroup(condBuilder, orRules);
                    });
                }

                if (targetsBox && Array.isArray(info.allowed_targets)) {
                    targetsBox.querySelectorAll('input[type="checkbox"]').forEach(function (cb) {
                        cb.checked = (info.allowed_targets.indexOf(cb.value) !== -1);
                    });
                }

                if (protectNotice) {
                    if (info.protected && info.protect_reason) {
                        protectNotice.textContent = '固有保護フィールド: ' + info.protect_reason + '（許可対象のみ自動チェックしました）';
                        protectNotice.classList.remove('is-hidden');
                    } else {
                        protectNotice.classList.add('is-hidden');
                    }
                }
            });
        }
    });
})();
