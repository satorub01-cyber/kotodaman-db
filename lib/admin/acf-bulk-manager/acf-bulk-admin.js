(function () {
    'use strict';

    document.addEventListener('DOMContentLoaded', function () {
        var wrap = document.querySelector('.koto-abm-wrap');
        if (!wrap) return;

        var nativeMeta = {};
        try {
            nativeMeta = JSON.parse(wrap.getAttribute('data-native-meta') || '{}');
        } catch (e) {
            nativeMeta = {};
        }

        var existingSet = {};
        if (Array.isArray(nativeMeta.existing_keys)) {
            nativeMeta.existing_keys.forEach(function (k) {
                existingSet[k] = true;
            });
        }
        var protectedMap = (nativeMeta.protected_keys && typeof nativeMeta.protected_keys === 'object')
            ? nativeMeta.protected_keys
            : {};

        var isDirty = false;
        var nativeForm = document.getElementById('post');
        var orderInput = document.getElementById('koto-abm-field-order');
        var execModeInput = document.getElementById('koto-abm-exec-mode');
        var allowDeleteCb = document.getElementById('koto-abm-allow-delete');
        var fieldListRoot = document.querySelector('#acf-field-group-fields > .inside > .acf-field-list-wrap > .acf-field-list');

        function confirmDiscardIfDirty() {
            if (!isDirty) return true;
            return window.confirm('未反映の変更があります。画面を切り替えると破棄されます。よろしいですか？');
        }

        // 1. 既存フィールド・固有保護フィールドのマーキング
        function markExistingAndProtectedRows() {
            if (!fieldListRoot) return;
            var children = fieldListRoot.children;
            for (var i = 0; i < children.length; i++) {
                var el = children[i];
                if (!el.classList || !el.classList.contains('acf-field-object')) continue;
                var key = el.getAttribute('data-key') || '';
                if (existingSet[key]) {
                    el.setAttribute('data-koto-existing', '1');
                }
                if (Object.prototype.hasOwnProperty.call(protectedMap, key)) {
                    el.setAttribute('data-koto-protected', '1');
                    var labelStrong = el.querySelector(':scope > .handle .li-field-label > strong');
                    if (labelStrong && !labelStrong.querySelector('.koto-abm-inline-prot')) {
                        var badge = document.createElement('span');
                        badge.className = 'koto-abm-inline-prot';
                        badge.textContent = '固有保護';
                        badge.title = protectedMap[key] || '構造固有フィールドのため保護';
                        labelStrong.appendChild(badge);
                    }
                }
            }
        }
        markExistingAndProtectedRows();

        // 2. 削除許可トグル
        function syncAllowDeleteState() {
            if (!allowDeleteCb) return;
            if (allowDeleteCb.checked) {
                wrap.classList.add('is-allow-delete');
            } else {
                wrap.classList.remove('is-allow-delete');
            }
        }
        if (allowDeleteCb) {
            syncAllowDeleteState();
            allowDeleteCb.addEventListener('change', syncAllowDeleteState);
        }

        // 3. 固有保護・既存ロック時の削除ボタン遮断（キャプチャフェーズ）
        if (fieldListRoot) {
            fieldListRoot.addEventListener('click', function (ev) {
                var target = ev.target && ev.target.closest ? ev.target.closest('.delete-field') : null;
                if (!target) return;
                var fieldObj = target.closest('.acf-field-object');
                if (!fieldObj) return;

                if (fieldObj.getAttribute('data-koto-protected') === '1') {
                    var pKey = fieldObj.getAttribute('data-key') || '';
                    var reason = protectedMap[pKey] || '構造固有フィールドのため保護';
                    ev.preventDefault();
                    ev.stopPropagation();
                    window.alert('この項目は固有保護されているため削除できません。\n' + reason);
                    return;
                }

                if (fieldObj.getAttribute('data-koto-existing') === '1' && (!allowDeleteCb || !allowDeleteCb.checked)) {
                    ev.preventDefault();
                    ev.stopPropagation();
                    window.alert('既存フィールドの削除はデフォルトでロックされています。\n削除する場合は上部の「既存フィールドの削除を許可する」にチェックを入れてください。');
                }
            }, true);
        }

        // 4. ACF の変更イベントで未保存フラグ管理
        if (nativeForm) {
            nativeForm.addEventListener('change', function () {
                isDirty = true;
            });
            if (window.acf && typeof window.acf.addAction === 'function') {
                ['change_field_object', 'save_field_object', 'delete_field_object', 'add_field_object', 'sortstop_field_object', 'duplicate_field_object'].forEach(function (act) {
                    window.acf.addAction(act, function () {
                        isDirty = true;
                    });
                });
            }
        }

        // 5. トップレベル順序のキャプチャ（ACF が未編集 input を削除する前に実行）
        function captureFieldOrder() {
            if (!orderInput || !fieldListRoot) return;
            var entries = [];
            var children = fieldListRoot.children;
            for (var i = 0; i < children.length; i++) {
                var el = children[i];
                if (!el.classList || !el.classList.contains('acf-field-object')) continue;
                var key = el.getAttribute('data-key') || '';
                var id = el.getAttribute('data-id') || key;
                if (!key || key === 'acfcloneindex') continue;

                var nameInput = el.querySelector(':scope > .settings .field-name');
                var nameSpan = el.querySelector(':scope > .handle .li-field-name .copyable');
                var nameVal = nameInput && typeof nameInput.value === 'string' && nameInput.value.trim() !== ''
                    ? nameInput.value.trim()
                    : (nameSpan ? (nameSpan.textContent || '').trim() : '');

                entries.push({
                    id: id,
                    key: key,
                    name: nameVal,
                    is_new: !existingSet[key]
                });
            }
            orderInput.value = JSON.stringify(entries);
        }

        // 6. 実行モード設定・確認ダイアログ・順序キャプチャ
        wrap.querySelectorAll('.koto-abm-submit-mode').forEach(function (btn) {
            btn.addEventListener('click', function () {
                if (execModeInput) {
                    execModeInput.value = btn.getAttribute('data-exec-mode') || 'dry_run';
                }
                captureFieldOrder();
            });
        });

        wrap.querySelectorAll('.koto-abm-confirm-apply').forEach(function (btn) {
            btn.addEventListener('click', function (ev) {
                var msg = btn.getAttribute('data-confirm-msg') || 'DBとacf-jsonへ反映します。よろしいですか？';
                if (!window.confirm(msg)) {
                    ev.preventDefault();
                    ev.stopPropagation();
                    if (window.acf && typeof window.acf.unlockForm === 'function' && nativeForm && window.jQuery) {
                        window.acf.unlockForm(window.jQuery(nativeForm));
                    }
                    return;
                }
                isDirty = false;
            });
        });

        if (nativeForm) {
            nativeForm.addEventListener('submit', function () {
                captureFieldOrder();
                isDirty = false;
            }, true);
        }

        // 7. タブ・グループ・サブ構造・表示ベース切替時の未保存確認
        wrap.querySelectorAll('.koto-abm-nav-confirm').forEach(function (link) {
            link.addEventListener('click', function (ev) {
                if (!confirmDiscardIfDirty()) {
                    ev.preventDefault();
                }
            });
        });

        var structureSelect = document.getElementById('koto-abm-structure-select');
        if (structureSelect && structureSelect.form) {
            var prevStructure = structureSelect.value;
            structureSelect.addEventListener('change', function () {
                if (!confirmDiscardIfDirty()) {
                    structureSelect.value = prevStructure;
                    return;
                }
                isDirty = false;
                structureSelect.form.submit();
            });
        }

        var baseTargetSelect = document.getElementById('koto-abm-base-target-select');
        if (baseTargetSelect) {
            var prevBase = baseTargetSelect.value;
            baseTargetSelect.addEventListener('change', function () {
                if (!confirmDiscardIfDirty()) {
                    baseTargetSelect.value = prevBase;
                    return;
                }
                var baseUrl = nativeMeta.base_switch_base_url || '';
                if (!baseUrl) return;
                var sep = baseUrl.indexOf('?') === -1 ? '?' : '&';
                isDirty = false;
                window.location.href = baseUrl + sep + 'base_target=' + encodeURIComponent(baseTargetSelect.value);
            });
        }

        // 8. 書き込み先ワンクリック選択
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

        // 9. 同期タブ: 差分フィールドの一括選択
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
    });
})();
