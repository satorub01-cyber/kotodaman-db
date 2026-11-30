// =========================================================
// コトダマンDB 検索エンジン：URLパラメータ同期・フォーム復元
// =========================================================
(function (win) {
    'use strict';

    const KotoEngine = win.KotoSearchEngine;
    const C = KotoEngine.constants;
    const S = KotoEngine.state;
    const U = KotoEngine.utils;

    /**
     * 検索結果ページかどうか判定
     * @returns {boolean}
     */
    function isSearchResultPage() {
        const params = new URLSearchParams(win.location.search);
        return (win.location.pathname === C.SEARCH_PATH && params.get('post_type') === 'character') ||
            document.getElementById('chara-list-body') !== null;
    }

    /**
     * 値がデフォルトと同じかチェック
     * @param {string} key - パラメータ名
     * @param {string} value - 値
     * @param {FormData} formData - フォームデータ（配列値チェック用）
     * @returns {boolean} - デフォルトと同じならtrue
     */
    function isDefaultValue(key, value, formData) {
        const strVal = (value === null || value === undefined) ? '' : String(value);
        if (!strVal || strVal.trim() === '') return true;

        if (Object.prototype.hasOwnProperty.call(C.DEFAULT_PARAMS, key)) {
            return strVal === C.DEFAULT_PARAMS[key];
        }

        if (key === 'scope_skill[]') {
            const currentValues = formData.getAll('scope_skill[]').map(String).sort();
            const defaultValues = [...C.DEFAULT_SCOPE_SKILL].sort();
            return U.arraysEqual(currentValues, defaultValues);
        }

        if (key === 'scope_trait[]') {
            const currentValues = formData.getAll('scope_trait[]').map(String).sort();
            const defaultValues = [...C.DEFAULT_SCOPE_TRAIT].sort();
            return U.arraysEqual(currentValues, defaultValues);
        }

        return false;
    }

    /**
     * 検索フォームからURLパラメータを構築する
     * @param {HTMLFormElement|null} targetForm - 対象フォーム
     * @returns {URLSearchParams} 構築されたパラメータ
     */
    function buildSearchParams(targetForm) {
        const form = U.resolveActiveSearchForm(targetForm);
        if (!form) return new URLSearchParams();

        if (typeof win !== 'undefined' && typeof win.buildKotoSearchParams === 'function') {
            return win.buildKotoSearchParams(form, {
                sortKey: typeof S.currentSortKey !== 'undefined' ? S.currentSortKey : 'name_ruby',
                sortOrder: typeof S.currentSortOrder !== 'undefined' ? S.currentSortOrder : 'ASC'
            });
        }

        const formData = new FormData(form);
        const params = new URLSearchParams();

        params.append('post_type', 'character');
        const searchTerm = String(formData.get('s') || '');
        if (searchTerm.trim() !== '') {
            params.append('s', searchTerm);
        }

        // iOSトグルスイッチはDOM上のcheckbox状態を正とする（hidden disabled競合を回避）
        const toggleValueMap = new Map();
        if (typeof form.querySelectorAll === 'function') {
            form.querySelectorAll('input.ios-toggle-checkbox[name]').forEach(cb => {
                if (cb.name) {
                    toggleValueMap.set(cb.name, cb.checked ? 'AND' : 'OR');
                }
            });
        }

        const processedKeys = new Set();
        const hasLeaderTargetSelection =
            formData.getAll('leader_target_attr[]').length > 0 ||
            formData.getAll('leader_target_species[]').length > 0 ||
            formData.getAll('leader_target_group[]').length > 0;

        const inactiveCondPrefixes = [];
        if (typeof form.querySelectorAll === 'function') {
            form.querySelectorAll('.js-leader-cond-item').forEach(item => {
                const condType = item.querySelector('.js-leader-cond-type-select')?.value || '';
                const idx = item.getAttribute('data-cond-index');
                if (!condType && idx !== null) {
                    inactiveCondPrefixes.push(`leader_cond_${idx}_`);
                }
            });
        }

        for (const [key, rawValue] of formData.entries()) {
            if (key === 's' || key === 'post_type') continue;
            if (toggleValueMap.has(key)) continue;

            const value = (rawValue === null || rawValue === undefined) ? '' : String(rawValue);
            if (key === 'leader_target_type' && value !== 'all' && !hasLeaderTargetSelection) continue;
            if (key === 'leader_status_type[]' || key === 'leader_status_val[]' || key === 'leader_other_type[]' || key === 'leader_other_val[]') continue;
            if (inactiveCondPrefixes.some(prefix => key.startsWith(prefix))) continue;

            if (value.trim() === '') continue;

            if (key.endsWith('[]')) {
                if (processedKeys.has(key)) continue;
                processedKeys.add(key);

                if (isDefaultValue(key, value, formData)) {
                    continue;
                }

                const allValues = formData.getAll(key);
                allValues.forEach(v => {
                    const sv = (v === null || v === undefined) ? '' : String(v);
                    if (sv.trim() !== '') params.append(key, sv);
                });
            } else {
                if (isDefaultValue(key, value, formData)) {
                    continue;
                }
                params.append(key, value);
            }
        }

        toggleValueMap.forEach((toggleVal, toggleName) => {
            if (!isDefaultValue(toggleName, toggleVal, formData)) {
                params.append(toggleName, toggleVal);
            }
        });

        if (typeof form.querySelectorAll === 'function') {
            form.querySelectorAll('.js-leader-status-row').forEach(row => {
                const type = row.querySelector('select[name="leader_status_type[]"]')?.value || '';
                const val = row.querySelector('input[name="leader_status_val[]"]')?.value?.trim() || '';
                if (type !== '') {
                    params.append('leader_status_type[]', type);
                    params.append('leader_status_val[]', val);
                }
            });

            form.querySelectorAll('.js-leader-other-row').forEach(row => {
                const type = row.querySelector('select[name="leader_other_type[]"]')?.value || '';
                const val = row.querySelector('input[name="leader_other_val[]"]')?.value?.trim() || '';
                if (type !== '') {
                    params.append('leader_other_type[]', type);
                    params.append('leader_other_val[]', val);
                }
            });
        }

        if (typeof S.currentSortKey !== 'undefined' && S.currentSortKey !== 'name_ruby') {
            params.append('sort_key', S.currentSortKey);
            params.append('sort_order', S.currentSortOrder);
        }

        return params;
    }

    /**
     * URLを即座に更新（同期実行、iOS Chrome / WKWebView 対策済み）
     * @param {HTMLFormElement|null} targetForm - 対象フォーム
     */
    function updateSearchUrlImmediate(targetForm) {
        if (S.isInitialLoad) {
            return;
        }

        if (!isSearchResultPage()) return;

        if (S.urlUpdateDebounceTimer) {
            clearTimeout(S.urlUpdateDebounceTimer);
            S.urlUpdateDebounceTimer = null;
        }

        const params = buildSearchParams(targetForm);
        const queryString = params.toString();
        const nextRelative = win.location.pathname + (queryString ? '?' + queryString : '');

        let nextUrl = nextRelative;
        if (typeof URL === 'function' && win.location && win.location.origin) {
            try {
                nextUrl = new URL(nextRelative, win.location.origin).href;
            } catch (err) {
                nextUrl = nextRelative;
            }
        }

        // 現在URLと同一であれば不要なreplaceStateをスキップ（iOS WebKitのレート制限対策）
        const currentHref = win.location && win.location.href ? win.location.href : (win.location.pathname + (win.location.search || ''));
        if (currentHref === nextUrl) {
            return;
        }

        try {
            win.history.replaceState({ kotoSearch: true }, '', nextUrl);
        } catch (err) {
            console.warn('URLの更新に失敗しました:', err);
        }
    }

    /**
     * URLをデバウンス付きで更新（入力中の連続更新を防止）
     * @param {HTMLFormElement|null} targetForm - 対象フォーム
     */
    function updateSearchUrl(targetForm) {
        if (S.isInitialLoad) {
            return;
        }

        if (S.urlUpdateDebounceTimer) {
            clearTimeout(S.urlUpdateDebounceTimer);
        }

        S.urlUpdateDebounceTimer = setTimeout(() => {
            S.urlUpdateDebounceTimer = null;
            updateSearchUrlImmediate(targetForm);
        }, 100);
    }

    function restoreSingleFormFromUrl(searchFormEl, urlParams) {
        if (!searchFormEl) return;

        // 動的リーダー検索行の復元（チェックボックス復元前にDOMを生成しておく）
        const statusListEl = searchFormEl.querySelector('.js-leader-status-list');
        const statusTypes = urlParams.getAll('leader_status_type[]');
        const statusVals = urlParams.getAll('leader_status_val[]');
        if (statusListEl && statusTypes.length > 0) {
            while (statusListEl.querySelectorAll('.js-leader-status-row').length < statusTypes.length && typeof win.appendLeaderStatusRow === 'function') {
                win.appendLeaderStatusRow(statusListEl);
            }
            const statusRows = statusListEl.querySelectorAll('.js-leader-status-row');
            statusTypes.forEach((st, idx) => {
                const row = statusRows[idx];
                if (!row) return;
                const sel = row.querySelector('select[name="leader_status_type[]"]');
                const inp = row.querySelector('input[name="leader_status_val[]"]');
                if (sel) sel.value = st;
                if (inp && statusVals[idx] !== undefined) inp.value = statusVals[idx];
            });
        }

        const otherListEl = searchFormEl.querySelector('.js-leader-other-list');
        const otherTypes = urlParams.getAll('leader_other_type[]');
        const otherVals = urlParams.getAll('leader_other_val[]');
        if (otherListEl && otherTypes.length > 0 && typeof win.appendLeaderOtherRow === 'function') {
            otherListEl.querySelectorAll('.js-leader-other-row').forEach(row => row.remove());
            otherTypes.forEach((ot, idx) => {
                const row = win.appendLeaderOtherRow(otherListEl);
                if (!row) return;
                const sel = row.querySelector('select[name="leader_other_type[]"]');
                const inp = row.querySelector('input[name="leader_other_val[]"]');
                if (sel) sel.value = ot;
                if (inp && otherVals[idx] !== undefined) inp.value = otherVals[idx];
            });
        }

        const condListEl = searchFormEl.querySelector('.js-leader-cond-list');
        const condIndexSet = new Set();
        for (const [key] of urlParams.entries()) {
            const m = key.match(/^leader_cond_(\d+)_/);
            if (m) condIndexSet.add(Number(m[1]));
        }
        if (condListEl && condIndexSet.size > 0 && typeof win.appendLeaderCondItem === 'function') {
            condListEl.querySelectorAll('.js-leader-cond-item').forEach(item => item.remove());
            Array.from(condIndexSet).sort((a, b) => a - b).forEach(condIdx => {
                const condItem = win.appendLeaderCondItem(condListEl, condIdx);
                if (!condItem) return;
                const prefix = `leader_cond_${condIdx}_`;
                const typeSel = condItem.querySelector(`select[name="${prefix}type"]`);
                const targetSel = condItem.querySelector(`select[name="${prefix}target"]`);
                const numInp = condItem.querySelector(`input[name="${prefix}val"]`);
                const textInp = condItem.querySelector(`input[name="${prefix}text"]`);
                if (typeSel && urlParams.has(`${prefix}type`)) typeSel.value = urlParams.get(`${prefix}type`);
                if (targetSel && urlParams.has(`${prefix}target`)) targetSel.value = urlParams.get(`${prefix}target`);
                if (numInp && urlParams.has(`${prefix}val`)) numInp.value = urlParams.get(`${prefix}val`);
                if (textInp && urlParams.has(`${prefix}text`)) textInp.value = urlParams.get(`${prefix}text`);
            });
        }

        const allFormControls = Array.from(searchFormEl.querySelectorAll('input, select'));

        // 1. 通常のテキスト・数値入力やセレクトボックスの復元
        const textInputs = ['s', 'tx_cv', 'search_char', 'leader_target_type', 'leader_hp_val', 'leader_atk_val'];
        textInputs.forEach(name => {
            if (urlParams.has(name)) {
                const input = allFormControls.find(el =>
                    el.name === name && ((el.tagName === 'INPUT' && (el.type === 'text' || el.type === 'number')) || el.tagName === 'SELECT')
                );
                if (input) {
                    input.value = urlParams.get(name);
                }
            }
        });

        // 2. ラジオボタンやトグルスイッチ（単一値）の復元
        const radioNames = [
            'search_char_relation', 'tx_axis_relation', 'tx_attr_relation', 'tx_attr_sub',
            'tx_species_relation', 'tx_acq_relation', 'tx_group_relation', 'tx_event_relation',
            'tx_quest_relation', 'tx_gimmick_relation', 'tx_rarity_relation', 'tx_skill_tags_relation',
            'tx_trait_tags_relation', 'string_match_target', 'include_trait_status_resistance', 'leader_target_relation'
        ];
        radioNames.forEach(name => {
            if (urlParams.has(name)) {
                const value = urlParams.get(name);

                // render_ios_toggle は hidden input と checkbox を両方生成するため、hidden の value('OR') は壊さず disabled で制御
                const allInputs = allFormControls.filter(el => el.name === name);
                const hasRadio = allInputs.some(el => el.type === 'radio');

                if (hasRadio) {
                    allInputs.forEach(el => {
                        if (el.type === 'radio') {
                            el.checked = (el.value === value);
                        }
                    });
                } else if (allInputs.length > 1) {
                    // iOS トグルスイッチの場合（hidden=OR, checkbox=AND）
                    const isChecked = (value === 'AND');
                    allInputs.forEach(el => {
                        if (el.type === 'hidden') {
                            el.value = 'OR';
                            el.disabled = isChecked;
                        } else if (el.type === 'checkbox') {
                            el.checked = isChecked;
                            const wrapper = el.closest('.ios-toggle-wrapper');
                            if (wrapper) {
                                const labels = wrapper.querySelectorAll('.ios-toggle-label-text');
                                if (labels.length >= 2) {
                                    labels[0].classList.toggle('active', !isChecked);
                                    labels[1].classList.toggle('active', isChecked);
                                }
                            }
                            el.dispatchEvent(new Event('change', { bubbles: true }));
                        }
                    });
                } else if (allInputs.length === 1) {
                    const element = allInputs[0];
                    if (element.type === 'checkbox') {
                        element.checked = (value === 'AND' || value === 'true' || value === '1' || value === element.value);
                        element.dispatchEvent(new Event('change', { bubbles: true }));
                    } else if (element.type === 'radio') {
                        element.checked = true;
                    } else if (element.type === 'hidden') {
                        element.value = value;
                    }
                }
            }
        });

        // 3. 配列形式のチェックボックスの復元
        for (const [key, value] of urlParams.entries()) {
            if (key.endsWith('[]')) {
                let checkbox = null;
                const allCheckboxes = allFormControls.filter(el => el.tagName === 'INPUT' && el.name === key);
                const normTargetVal = U.normalizeForSearch(U.fullyDecode(value));
                for (const cb of allCheckboxes) {
                    if (cb.value === value || U.normalizeForSearch(U.fullyDecode(cb.value)) === normTargetVal) {
                        checkbox = cb;
                        break;
                    }
                }
                if (checkbox) {
                    checkbox.checked = true;
                    if (checkbox.classList.contains('js-parent-checkbox') && typeof win.syncCheckboxHierarchy === 'function') {
                        win.syncCheckboxHierarchy(checkbox);
                    }

                    let currentElement = checkbox;
                    while (currentElement) {
                        const parentDetails = currentElement.closest('details');
                        if (parentDetails) {
                            parentDetails.open = true;
                            currentElement = parentDetails.parentElement;
                        } else {
                            break;
                        }
                    }
                }
            }
        }

        // scope_skill[] / scope_trait[] がURLに明示されている場合は、含まれていない項目を外す
        ['scope_skill[]', 'scope_trait[]'].forEach(scopeKey => {
            if (urlParams.has(scopeKey)) {
                const selectedScopes = new Set(urlParams.getAll(scopeKey));
                allFormControls
                    .filter(el => el.tagName === 'INPUT' && el.type === 'checkbox' && el.name === scopeKey)
                    .forEach(cb => {
                        cb.checked = selectedScopes.has(cb.value);
                    });
            }
        });

        if (typeof win.syncStringMatchTargetUI === 'function') {
            win.syncStringMatchTargetUI(searchFormEl);
        }
        if (typeof win.syncAllParentCheckboxes === 'function') {
            win.syncAllParentCheckboxes(searchFormEl);
        }
        if (typeof win.syncLeaderFormUI === 'function') {
            win.syncLeaderFormUI(searchFormEl);
        }
    }

    /**
     * URLパラメータを解析し、HTMLフォームの各部品に値を反映させる
     * @param {boolean} triggerFilter - 復元後に filterCharacters を呼び出すか（デフォルト: false）
     * @param {HTMLFormElement|null} targetForm - 対象フォーム（省略時は全 .js-search-form に復元）
     */
    function restoreFormFromUrl(triggerFilter = false, targetForm = null) {
        const urlParams = new URLSearchParams(win.location.search);
        const forms = targetForm
            ? [targetForm]
            : Array.from(document.querySelectorAll('.js-search-form'));

        if (forms.length === 0) {
            const fallbackForm = document.getElementById('searchform');
            if (fallbackForm) forms.push(fallbackForm);
        }

        S.isRestoringFromUrl = true;
        try {
            forms.forEach(formEl => restoreSingleFormFromUrl(formEl, urlParams));
        } finally {
            S.isRestoringFromUrl = false;
        }

        if (triggerFilter && KotoEngine.controller && typeof KotoEngine.controller.filterCharacters === 'function') {
            KotoEngine.controller.filterCharacters({
                form: U.resolveActiveSearchForm(targetForm),
                immediateUrl: false,
                updateUrl: false
            });
        }
    }

    KotoEngine.urlSync = {
        isSearchResultPage,
        isDefaultValue,
        buildSearchParams,
        updateSearchUrlImmediate,
        updateSearchUrl,
        restoreSingleFormFromUrl,
        restoreFormFromUrl
    };
})(window);
