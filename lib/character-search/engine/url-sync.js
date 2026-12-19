// =========================================================
// コトダマンDB 検索エンジン：URLパラメータ同期・フォーム復元
// =========================================================
(function (win) {
    'use strict';

    const KotoEngine = win.KotoSearchEngine;
    const C = KotoEngine.constants;
    const S = KotoEngine.state;
    const U = KotoEngine.utils;

    const SHORT_TO_FORM_SCALAR_MAP = {};
    Object.entries(C.FORM_TO_SHORT_SCALAR_MAP || {}).forEach(([formKey, shortKey]) => {
        SHORT_TO_FORM_SCALAR_MAP[shortKey] = formKey;
    });
    SHORT_TO_FORM_SCALAR_MAP['sort'] = 'sort_key';
    SHORT_TO_FORM_SCALAR_MAP['order'] = 'sort_order';

    const SHORT_TO_FORM_ARRAY_MAP = {};
    Object.entries(C.FORM_TO_SHORT_ARRAY_MAP || {}).forEach(([formKey, shortKey]) => {
        SHORT_TO_FORM_ARRAY_MAP[shortKey] = formKey;
    });

    function splitCommaTokens(val) {
        if (val === null || val === undefined) return [];
        return String(val)
            .split(',')
            .map(s => s.trim())
            .filter(s => s !== '');
    }

    function attachCleanQueryToString(params, listMap, pairMap) {
        Object.defineProperty(params, 'toString', {
            configurable: true,
            writable: true,
            value() {
                const parts = [];
                for (const [k, v] of params.entries()) {
                    const encKey = encodeURIComponent(k);
                    if (listMap && listMap.has(k)) {
                        const items = listMap.get(k);
                        if (items.join(',') === v) {
                            parts.push(`${encKey}=${items.map(item => encodeURIComponent(item)).join(',')}`);
                            continue;
                        }
                    }
                    if (pairMap && pairMap.has(k)) {
                        const pairs = pairMap.get(k);
                        const rawJoined = pairs.map(p => p.val !== '' ? `${p.type}:${p.val}` : p.type).join(',');
                        if (rawJoined === v) {
                            const encPairs = pairs.map(p => p.val !== ''
                                ? `${encodeURIComponent(p.type)}:${encodeURIComponent(p.val)}`
                                : encodeURIComponent(p.type)
                            ).join(',');
                            parts.push(`${encKey}=${encPairs}`);
                            continue;
                        }
                    }
                    parts.push(`${encKey}=${encodeURIComponent(v)}`);
                }
                return parts.join('&');
            }
        });
        return params;
    }

    /**
     * 短縮URLパラメータおよび旧URLパラメータの両方を内部フォーム名形式の URLSearchParams に正規化展開する
     * @param {string|URLSearchParams} rawSearchOrParams
     * @returns {URLSearchParams}
     */
    function expandSearchQueryToCanonical(rawSearchOrParams) {
        const src = (rawSearchOrParams && typeof rawSearchOrParams.entries === 'function')
            ? rawSearchOrParams
            : new URLSearchParams(String(rawSearchOrParams || '').replace(/^\?/, ''));
        const out = new URLSearchParams();

        const setSingle = (key, val) => {
            const s = (val === null || val === undefined) ? '' : String(val).trim();
            if (s !== '') out.set(key, s);
        };
        const appendArray = (key, values) => {
            values.forEach(v => {
                const s = (v === null || v === undefined) ? '' : String(v).trim();
                if (s !== '') out.append(key, s);
            });
        };

        // 1. 単一値・トグル（旧キー → 短縮キーの順に評価し、短縮キーがあれば優先）
        Object.entries(C.FORM_TO_SHORT_SCALAR_MAP || {}).forEach(([formKey, shortKey]) => {
            if (src.has(shortKey)) {
                const rawVal = formKey === 's' ? String(src.get(shortKey) || '') : String(src.get(shortKey) || '').trim();
                if (rawVal.trim() !== '') out.set(formKey, rawVal);
            } else if (src.has(formKey)) {
                const rawVal = formKey === 's' ? String(src.get(formKey) || '') : String(src.get(formKey) || '').trim();
                if (rawVal.trim() !== '') out.set(formKey, rawVal);
            }
        });

        if (src.has('sort')) {
            setSingle('sort_key', src.get('sort'));
        } else if (src.has('sort_key')) {
            setSingle('sort_key', src.get('sort_key'));
        }
        if (src.has('order')) {
            setSingle('sort_order', src.get('order'));
        } else if (src.has('sort_order')) {
            setSingle('sort_order', src.get('sort_order'));
        }

        // 2. カンマ区切り配列（短縮キーと旧 [] キーの両対応）
        Object.entries(C.FORM_TO_SHORT_ARRAY_MAP || {}).forEach(([formKey, shortKey]) => {
            const legacyBareKey = formKey.replace(/\[\]$/, '');
            if (src.has(shortKey)) {
                const merged = [];
                src.getAll(shortKey).forEach(chunk => {
                    splitCommaTokens(chunk).forEach(item => merged.push(item));
                });
                appendArray(formKey, merged);
            } else if (src.has(formKey)) {
                appendArray(formKey, src.getAll(formKey));
            } else if (legacyBareKey !== shortKey && src.has(legacyBareKey)) {
                const merged = [];
                src.getAll(legacyBareKey).forEach(chunk => {
                    splitCommaTokens(chunk).forEach(item => merged.push(item));
                });
                appendArray(formKey, merged);
            }
        });

        // 3. リーダー対象（短縮: l_tgt=all / l_attr / l_spe / l_grp、旧: leader_target_*）
        if (src.get('l_tgt') === 'all') {
            out.set('leader_target_type', 'all');
        } else if (src.has('l_attr')) {
            const items = [];
            src.getAll('l_attr').forEach(c => splitCommaTokens(c).forEach(v => items.push(v)));
            if (items.length > 0) {
                out.set('leader_target_type', 'attribute');
                appendArray('leader_target_attr[]', items);
            }
        } else if (src.has('l_spe')) {
            const items = [];
            src.getAll('l_spe').forEach(c => splitCommaTokens(c).forEach(v => items.push(v)));
            if (items.length > 0) {
                out.set('leader_target_type', 'species');
                appendArray('leader_target_species[]', items);
            }
        } else if (src.has('l_grp')) {
            const items = [];
            src.getAll('l_grp').forEach(c => splitCommaTokens(c).forEach(v => items.push(v)));
            if (items.length > 0) {
                out.set('leader_target_type', 'affiliation');
                appendArray('leader_target_group[]', items);
            }
        } else {
            if (src.has('leader_target_type')) {
                setSingle('leader_target_type', src.get('leader_target_type'));
            }
            ['leader_target_attr[]', 'leader_target_species[]', 'leader_target_group[]'].forEach(lk => {
                if (src.has(lk)) appendArray(lk, src.getAll(lk));
            });
        }

        // 4. リーダー状態異常耐性・その他効果（短縮: l_st=burn:100,sleep / l_oth=crit_rate:50,exp_up）
        if (src.has('l_st')) {
            src.getAll('l_st').forEach(chunk => {
                splitCommaTokens(chunk).forEach(pairStr => {
                    const colonIdx = pairStr.indexOf(':');
                    const stType = (colonIdx >= 0 ? pairStr.slice(0, colonIdx) : pairStr).trim();
                    const stVal = colonIdx >= 0 ? pairStr.slice(colonIdx + 1).trim() : '';
                    if (stType !== '') {
                        out.append('leader_status_type[]', stType);
                        out.append('leader_status_val[]', stVal);
                    }
                });
            });
        } else if (src.has('leader_status_type[]')) {
            const types = src.getAll('leader_status_type[]');
            const vals = src.getAll('leader_status_val[]');
            types.forEach((t, idx) => {
                if (String(t || '').trim() !== '') {
                    out.append('leader_status_type[]', String(t).trim());
                    out.append('leader_status_val[]', vals[idx] !== undefined ? String(vals[idx]).trim() : '');
                }
            });
        }

        if (src.has('l_oth')) {
            src.getAll('l_oth').forEach(chunk => {
                splitCommaTokens(chunk).forEach(pairStr => {
                    const colonIdx = pairStr.indexOf(':');
                    const otType = (colonIdx >= 0 ? pairStr.slice(0, colonIdx) : pairStr).trim();
                    const otVal = colonIdx >= 0 ? pairStr.slice(colonIdx + 1).trim() : '';
                    if (otType !== '') {
                        out.append('leader_other_type[]', otType);
                        out.append('leader_other_val[]', otVal);
                    }
                });
            });
        } else if (src.has('leader_other_type[]')) {
            const types = src.getAll('leader_other_type[]');
            const vals = src.getAll('leader_other_val[]');
            types.forEach((t, idx) => {
                if (String(t || '').trim() !== '') {
                    out.append('leader_other_type[]', String(t).trim());
                    out.append('leader_other_val[]', vals[idx] !== undefined ? String(vals[idx]).trim() : '');
                }
            });
        }

        // 5. リーダー追加条件（短縮: lc0=chara_num&lc0_spe=god&lc0_v=4、旧: leader_cond_0_*）
        const shortCondIndices = new Set();
        for (const [k] of src.entries()) {
            const m = k.match(/^lc(\d+)$/);
            if (m) shortCondIndices.add(Number(m[1]));
        }
        if (shortCondIndices.size > 0) {
            Array.from(shortCondIndices).sort((a, b) => a - b).forEach(idx => {
                const cType = String(src.get(`lc${idx}`) || '').trim();
                if (!cType) return;
                const prefix = `leader_cond_${idx}_`;
                out.set(`${prefix}type`, cType);

                if (src.has(`lc${idx}_attr`)) {
                    const items = [];
                    src.getAll(`lc${idx}_attr`).forEach(c => splitCommaTokens(c).forEach(v => items.push(v)));
                    out.set(`${prefix}target`, 'attribute');
                    appendArray(`${prefix}attr[]`, items);
                } else if (src.has(`lc${idx}_spe`)) {
                    const items = [];
                    src.getAll(`lc${idx}_spe`).forEach(c => splitCommaTokens(c).forEach(v => items.push(v)));
                    out.set(`${prefix}target`, 'species');
                    appendArray(`${prefix}species[]`, items);
                } else if (src.has(`lc${idx}_grp`)) {
                    const items = [];
                    src.getAll(`lc${idx}_grp`).forEach(c => splitCommaTokens(c).forEach(v => items.push(v)));
                    out.set(`${prefix}target`, 'affiliation');
                    appendArray(`${prefix}group[]`, items);
                } else if (src.has(`lc${idx}_tgt`)) {
                    setSingle(`${prefix}target`, src.get(`lc${idx}_tgt`));
                }

                if (src.has(`lc${idx}_v`)) {
                    setSingle(`${prefix}val`, src.get(`lc${idx}_v`));
                }
                if (src.has(`lc${idx}_txt`)) {
                    setSingle(`${prefix}text`, src.get(`lc${idx}_txt`));
                }
            });
        } else {
            for (const [k, v] of src.entries()) {
                if (/^leader_cond_\d+_/.test(k)) {
                    if (k.endsWith('[]')) {
                        if (String(v || '').trim() !== '') out.append(k, String(v).trim());
                    } else {
                        setSingle(k, v);
                    }
                }
            }
        }

        return out;
    }

    /**
     * 検索結果ページかどうか判定
     * @returns {boolean}
     */
    function isSearchResultPage() {
        const rawPath = String((win.location && win.location.pathname) || '');
        const normPath = rawPath.replace(/\/+$/, '') || '/';
        const normSearchPath = String(C.SEARCH_PATH || '/character/').replace(/\/+$/, '') || '/character';
        if (normPath === normSearchPath) {
            return true;
        }
        if (normPath === '/') {
            const params = new URLSearchParams((win.location && win.location.search) || '');
            if (params.get('post_type') === 'character') {
                return true;
            }
        }
        return document.getElementById('chara-list-body') !== null;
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

    function getCompactedCheckboxValues(form, formData, key) {
        if (!form || typeof form.querySelectorAll !== 'function') {
            return formData.getAll(key);
        }

        const parentCheckboxes = Array.from(form.querySelectorAll('input.js-parent-checkbox')).filter(cb =>
            cb && cb.type === 'checkbox' && cb.checked && !cb.disabled && cb.name === key && String(cb.value || '').trim() !== ''
        );
        if (parentCheckboxes.length === 0) {
            return formData.getAll(key);
        }

        const redundantCheckboxes = new Set();
        parentCheckboxes.forEach(parentCb => {
            const summary = typeof parentCb.closest === 'function' ? parentCb.closest('summary') : null;
            const details = summary
                ? (typeof summary.closest === 'function' ? summary.closest('details') : null)
                : (typeof parentCb.closest === 'function' ? parentCb.closest('details') : null);
            const childContainer = (details && typeof details.querySelector === 'function')
                ? details.querySelector('.tag-children, .term-children-container')
                : null;
            if (!childContainer || typeof childContainer.querySelectorAll !== 'function') {
                return;
            }

            const descendants = Array.from(childContainer.querySelectorAll('input[type="checkbox"]')).filter(desc =>
                desc && desc !== parentCb && desc.name === key && !desc.disabled
            );
            if (descendants.length > 0 && descendants.every(desc => desc.checked)) {
                descendants.forEach(desc => redundantCheckboxes.add(desc));
            }
        });

        if (redundantCheckboxes.size === 0) {
            return formData.getAll(key);
        }

        const checkedCheckboxes = Array.from(form.querySelectorAll('input[type="checkbox"]')).filter(cb =>
            cb && cb.name === key && cb.checked && !cb.disabled
        );
        if (checkedCheckboxes.length === 0) {
            return formData.getAll(key);
        }

        return checkedCheckboxes
            .filter(cb => !redundantCheckboxes.has(cb))
            .map(cb => cb.value);
    }

    /**
     * 検索フォームから短縮URLパラメータを構築する
     * @param {HTMLFormElement|null} targetForm - 対象フォーム
     * @returns {URLSearchParams} 構築されたパラメータ
     */
    function buildSearchParams(targetForm) {
        const form = U.resolveActiveSearchForm(targetForm);
        if (!form) return attachCleanQueryToString(new URLSearchParams(), null, null);

        if (typeof win !== 'undefined' && typeof win.buildKotoSearchParams === 'function') {
            return win.buildKotoSearchParams(form, {
                sortKey: typeof S.currentSortKey !== 'undefined' ? S.currentSortKey : 'name_ruby',
                sortOrder: typeof S.currentSortOrder !== 'undefined' ? S.currentSortOrder : 'ASC'
            });
        }

        const formData = new FormData(form);
        const params = new URLSearchParams();
        const listMap = new Map();
        const pairMap = new Map();

        const setListParam = (shortKey, rawItems) => {
            const items = rawItems
                .map(v => (v === null || v === undefined) ? '' : U.fullyDecode(String(v).trim()))
                .filter(v => v !== '');
            if (items.length > 0) {
                listMap.set(shortKey, items);
                params.set(shortKey, items.join(','));
            }
        };

        const searchTerm = String(formData.get('s') || '');
        if (searchTerm.trim() !== '') {
            params.set('s', searchTerm);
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
        const leaderSkipKeys = new Set([
            'leader_target_type',
            'leader_target_relation',
            'leader_target_attr[]',
            'leader_target_species[]',
            'leader_target_group[]',
            'leader_hp_val',
            'leader_atk_val',
            'leader_status_type[]',
            'leader_status_val[]',
            'leader_other_type[]',
            'leader_other_val[]'
        ]);

        for (const [key, rawValue] of formData.entries()) {
            if (key === 's' || key === 'post_type') continue;
            if (toggleValueMap.has(key)) continue;
            if (leaderSkipKeys.has(key) || key.startsWith('leader_cond_')) continue;

            const value = (rawValue === null || rawValue === undefined) ? '' : String(rawValue);
            if (value.trim() === '') continue;

            if (key.endsWith('[]')) {
                if (processedKeys.has(key)) continue;
                processedKeys.add(key);

                if (isDefaultValue(key, value, formData)) {
                    continue;
                }

                const shortKey = C.FORM_TO_SHORT_ARRAY_MAP[key] || key.replace(/\[\]$/, '');
                setListParam(shortKey, getCompactedCheckboxValues(form, formData, key));
            } else {
                if (isDefaultValue(key, value, formData)) {
                    continue;
                }
                const shortKey = C.FORM_TO_SHORT_SCALAR_MAP[key] || key;
                params.set(shortKey, value.trim());
            }
        }

        toggleValueMap.forEach((toggleVal, toggleName) => {
            if (toggleName === 'leader_target_relation') return;
            if (!isDefaultValue(toggleName, toggleVal, formData)) {
                const shortKey = C.FORM_TO_SHORT_SCALAR_MAP[toggleName] || toggleName;
                params.set(shortKey, toggleVal);
            }
        });

        // リーダー検索セクションの短縮シリアライズ
        const rawTargetAttrs = formData.getAll('leader_target_attr[]');
        const rawTargetSpes = formData.getAll('leader_target_species[]');
        const rawTargetGrps = getCompactedCheckboxValues(form, formData, 'leader_target_group[]');
        let rawTargetType = String(formData.get('leader_target_type') || '').trim();
        if (!rawTargetType) {
            if (rawTargetAttrs.length > 0) rawTargetType = 'attribute';
            else if (rawTargetSpes.length > 0) rawTargetType = 'species';
            else if (rawTargetGrps.length > 0) rawTargetType = 'affiliation';
        }

        if (rawTargetType === 'all') {
            params.set('l_tgt', 'all');
        } else if (rawTargetType === 'attribute' && rawTargetAttrs.length > 0) {
            setListParam('l_attr', rawTargetAttrs);
        } else if (rawTargetType === 'species' && rawTargetSpes.length > 0) {
            setListParam('l_spe', rawTargetSpes);
        } else if (rawTargetType === 'affiliation' && rawTargetGrps.length > 0) {
            setListParam('l_grp', rawTargetGrps);
        }

        const leaderRelVal = toggleValueMap.has('leader_target_relation')
            ? toggleValueMap.get('leader_target_relation')
            : String(formData.get('leader_target_relation') || '').trim();
        if (leaderRelVal && !isDefaultValue('leader_target_relation', leaderRelVal, formData)) {
            params.set('l_rel', leaderRelVal);
        }

        const lHp = String(formData.get('leader_hp_val') || '').trim();
        if (lHp !== '') params.set('l_hp', lHp);
        const lAtk = String(formData.get('leader_atk_val') || '').trim();
        if (lAtk !== '') params.set('l_atk', lAtk);

        const statusRows = (typeof form.querySelectorAll === 'function')
            ? Array.from(form.querySelectorAll('.js-leader-status-row'))
            : [];
        const statusPairs = [];
        if (statusRows.length > 0) {
            statusRows.forEach(row => {
                const type = row.querySelector('select[name="leader_status_type[]"]')?.value || '';
                const val = row.querySelector('input[name="leader_status_val[]"]')?.value?.trim() || '';
                if (type !== '') statusPairs.push({ type, val });
            });
        } else {
            const stTypes = formData.getAll('leader_status_type[]');
            const stVals = formData.getAll('leader_status_val[]');
            stTypes.forEach((t, idx) => {
                const type = String(t || '').trim();
                const val = stVals[idx] !== undefined ? String(stVals[idx]).trim() : '';
                if (type !== '') statusPairs.push({ type, val });
            });
        }
        if (statusPairs.length > 0) {
            pairMap.set('l_st', statusPairs);
            params.set('l_st', statusPairs.map(p => p.val !== '' ? `${p.type}:${p.val}` : p.type).join(','));
        }

        const otherRows = (typeof form.querySelectorAll === 'function')
            ? Array.from(form.querySelectorAll('.js-leader-other-row'))
            : [];
        const otherPairs = [];
        if (otherRows.length > 0) {
            otherRows.forEach(row => {
                const type = row.querySelector('select[name="leader_other_type[]"]')?.value || '';
                const val = row.querySelector('input[name="leader_other_val[]"]')?.value?.trim() || '';
                if (type !== '') otherPairs.push({ type, val });
            });
        } else {
            const otTypes = formData.getAll('leader_other_type[]');
            const otVals = formData.getAll('leader_other_val[]');
            otTypes.forEach((t, idx) => {
                const type = String(t || '').trim();
                const val = otVals[idx] !== undefined ? String(otVals[idx]).trim() : '';
                if (type !== '') otherPairs.push({ type, val });
            });
        }
        if (otherPairs.length > 0) {
            pairMap.set('l_oth', otherPairs);
            params.set('l_oth', otherPairs.map(p => p.val !== '' ? `${p.type}:${p.val}` : p.type).join(','));
        }

        const condDomItems = (typeof form.querySelectorAll === 'function')
            ? Array.from(form.querySelectorAll('.js-leader-cond-item'))
            : [];
        const rawCondEntries = [];
        if (condDomItems.length > 0) {
            condDomItems.forEach(item => {
                const condType = item.querySelector('.js-leader-cond-type-select')?.value || '';
                const idx = item.getAttribute('data-cond-index');
                if (!condType || idx === null) return;
                const prefix = `leader_cond_${idx}_`;
                rawCondEntries.push({
                    type: condType,
                    target: String(formData.get(`${prefix}target`) || '').trim(),
                    attrs: formData.getAll(`${prefix}attr[]`),
                    spes: formData.getAll(`${prefix}species[]`),
                    grps: getCompactedCheckboxValues(form, formData, `${prefix}group[]`),
                    val: String(formData.get(`${prefix}val`) || '').trim(),
                    text: String(formData.get(`${prefix}text`) || '').trim()
                });
            });
        } else {
            const condIdxSet = new Set();
            for (const [k] of formData.entries()) {
                const m = k.match(/^leader_cond_(\d+)_/);
                if (m) condIdxSet.add(Number(m[1]));
            }
            Array.from(condIdxSet).sort((a, b) => a - b).forEach(idx => {
                const prefix = `leader_cond_${idx}_`;
                const condType = String(formData.get(`${prefix}type`) || '').trim();
                if (!condType) return;
                rawCondEntries.push({
                    type: condType,
                    target: String(formData.get(`${prefix}target`) || '').trim(),
                    attrs: formData.getAll(`${prefix}attr[]`),
                    spes: formData.getAll(`${prefix}species[]`),
                    grps: getCompactedCheckboxValues(form, formData, `${prefix}group[]`),
                    val: String(formData.get(`${prefix}val`) || '').trim(),
                    text: String(formData.get(`${prefix}text`) || '').trim()
                });
            });
        }

        rawCondEntries.forEach((cond, outIdx) => {
            params.set(`lc${outIdx}`, cond.type);
            if (cond.type === 'chara_num' || cond.type === 'cooperate') {
                const resolvedTarget = cond.target
                    || (cond.attrs.length > 0 ? 'attribute' : (cond.spes.length > 0 ? 'species' : (cond.grps.length > 0 ? 'affiliation' : '')));
                if (resolvedTarget === 'attribute') {
                    if (cond.attrs.length > 0) setListParam(`lc${outIdx}_attr`, cond.attrs);
                    else if (cond.target) params.set(`lc${outIdx}_tgt`, 'attribute');
                } else if (resolvedTarget === 'species') {
                    if (cond.spes.length > 0) setListParam(`lc${outIdx}_spe`, cond.spes);
                    else if (cond.target) params.set(`lc${outIdx}_tgt`, 'species');
                } else if (resolvedTarget === 'affiliation') {
                    if (cond.grps.length > 0) setListParam(`lc${outIdx}_grp`, cond.grps);
                    else if (cond.target) params.set(`lc${outIdx}_tgt`, 'affiliation');
                }
            }
            if ((cond.type === 'chara_num' || cond.type === 'moji_count' || cond.type === 'combo' || cond.type === 'wave_count') && cond.val !== '') {
                params.set(`lc${outIdx}_v`, cond.val);
            }
            if ((cond.type === 'theme' || cond.type === 'moji_contain') && cond.text !== '') {
                params.set(`lc${outIdx}_txt`, cond.text);
            }
        });

        if (typeof S.currentSortKey !== 'undefined' && S.currentSortKey !== 'name_ruby') {
            params.set('sort', S.currentSortKey);
            params.set('order', S.currentSortOrder);
        }

        return attachCleanQueryToString(params, listMap, pairMap);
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

    function restoreSingleFormFromUrl(searchFormEl, rawUrlParams) {
        if (!searchFormEl) return;
        const urlParams = expandSearchQueryToCanonical(rawUrlParams);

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
                const allCheckboxes = allFormControls.filter(el => el.tagName === 'INPUT' && el.name === key);
                const decodedTargetVal = U.fullyDecode(value);
                const normTargetVal = U.normalizeForSearch(decodedTargetVal);
                const checkbox = allCheckboxes.find(cb => cb.value === value || U.fullyDecode(cb.value) === decodedTargetVal)
                    || allCheckboxes.find(cb => U.normalizeForSearch(U.fullyDecode(cb.value)) === normTargetVal)
                    || null;
                if (checkbox) {
                    checkbox.checked = true;
                    if (checkbox.classList && checkbox.classList.contains('js-parent-checkbox')) {
                        if (typeof win.syncCheckboxHierarchy === 'function') {
                            win.syncCheckboxHierarchy(checkbox, searchFormEl);
                        } else {
                            const summary = typeof checkbox.closest === 'function' ? checkbox.closest('summary') : null;
                            const details = summary
                                ? (typeof summary.closest === 'function' ? summary.closest('details') : null)
                                : (typeof checkbox.closest === 'function' ? checkbox.closest('details') : null);
                            const childContainer = (details && typeof details.querySelector === 'function')
                                ? details.querySelector('.tag-children, .term-children-container')
                                : null;
                            if (childContainer && typeof childContainer.querySelectorAll === 'function') {
                                childContainer.querySelectorAll('input[type="checkbox"]').forEach(child => {
                                    child.checked = true;
                                    child.indeterminate = false;
                                });
                            }
                        }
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
        expandSearchQueryToCanonical,
        buildSearchParams,
        updateSearchUrlImmediate,
        updateSearchUrl,
        restoreSingleFormFromUrl,
        restoreFormFromUrl
    };
})(window);
