// =========================================================
// コトダマンDB 検索エンジン：GA4検索・ソート・表示列分析イベント
// =========================================================
(function (win) {
    'use strict';

    const KotoEngine = win.KotoSearchEngine;
    const C = KotoEngine.constants;
    const S = KotoEngine.state;
    const U = KotoEngine.utils;
    const F = KotoEngine.filter;
    const UrlSync = KotoEngine.urlSync;

    /**
     * 数値パラメータを0以上の整数に安全パースする（null / 空文字を除外）
     * @param {*} value
     * @param {number|null} fallback
     * @returns {number|null}
     */
    function parseGaNonNegativeInt(value, fallback = null) {
        if (value === null || value === undefined || value === '') {
            return fallback;
        }
        const num = Number(value);
        if (!Number.isFinite(num)) {
            return fallback;
        }
        return Math.max(0, Math.floor(num));
    }

    /**
     * GA4パラメータ値の100文字上限トリム（サロゲートペア安全）
     * @param {*} value
     * @param {number} maxLen
     * @returns {string}
     */
    function truncateGaParam(value, maxLen = C.GA_MAX_PARAM_LENGTH) {
        const str = String(value == null ? '' : value).trim();
        if (!str) return '';
        const chars = Array.from(str);
        if (chars.length <= maxLen) return str;
        if (maxLen <= 3) return chars.slice(0, maxLen).join('');
        return chars.slice(0, maxLen - 3).join('') + '...';
    }

    /**
     * 配列値を重複除去・ソート・カンマ結合しGA4文字数上限内に整形する
     * @param {Array} values
     * @param {Function|null} mapper
     * @param {number} maxLen
     * @returns {{ value: string, rawValue: string, count: number }}
     */
    function formatGaListValue(values, mapper = null, maxLen = C.GA_MAX_PARAM_LENGTH) {
        if (!Array.isArray(values) || values.length === 0) {
            return { value: '', rawValue: '', count: 0 };
        }
        const normalized = [];
        const seen = new Set();
        for (let i = 0; i < values.length; i++) {
            let item = values[i];
            if (item == null) continue;
            item = mapper ? mapper(item) : String(item);
            item = String(item == null ? '' : item).trim();
            if (!item || seen.has(item)) continue;
            seen.add(item);
            normalized.push(item);
        }
        normalized.sort();
        const rawValue = normalized.join(',');
        return {
            value: truncateGaParam(rawValue, maxLen),
            rawValue,
            count: normalized.length
        };
    }

    /**
     * 検索状態オブジェクトからGA4送信用ペイロード一式を構築する純粋関数
     * 全25種の検索項目を漏れなく抽出し、フラットパラメータ・重複抑止シグネチャを生成する
     * @param {Object} state - collectSearchState() の戻り値
     * @param {Object} options - { trigger, resultCount }
     * @returns {Object}
     */
    function buildSearchAnalyticsPayload(state, options = {}) {
        const s = state || {};
        const trigger = String(options.trigger || 'modal_close');
        const resultCount = parseGaNonNegativeInt(options.resultCount, 0);
        const searchMode = s.searchMode === 'char' ? 'char' : 'freeword';

        const filterItems = [];
        const signatureEntries = [];
        const pushFilter = (category, key, value, relation, count, rawValueForSignature = null) => {
            const rel = relation || 'none';
            filterItems.push({
                filter_category: category,
                filter_key: key,
                filter_value: truncateGaParam(value, C.GA_MAX_PARAM_LENGTH),
                filter_relation: rel,
                filter_value_count: Number.isFinite(count) ? count : 1
            });
            signatureEntries.push([
                key,
                String(rawValueForSignature != null ? rawValueForSignature : value).trim(),
                rel
            ]);
        };

        // 1. bar: フリーワード
        const rawKeywordTrimmed = String(s.rawKeyword || '').trim();
        if (rawKeywordTrimmed) {
            const terms = rawKeywordTrimmed.split(/\s+/u).filter(Boolean);
            pushFilter('bar', 'freeword', rawKeywordTrimmed, terms.length > 1 ? 'AND' : 'none', terms.length, rawKeywordTrimmed);
        }

        // 2. bar: 使用可能文字（カタカナ→ひらがな正規化でGA4集計の表記ゆれを統一）
        const normSearchChar = U.normalizeForSearch(s.rawSearchChar || '')
            .replace(/[\u30A1-\u30F6]/g, ch => String.fromCharCode(ch.charCodeAt(0) - 0x60));
        const uniqueChars = normSearchChar
            ? Array.from(new Set(Array.from(normSearchChar))).filter(c => c.trim() !== '' && c !== ',' && c !== '、')
            : [];
        if (uniqueChars.length > 0) {
            const joinedChars = uniqueChars.join('');
            pushFilter('bar', 'search_char', joinedChars, s.relChar || 'AND', uniqueChars.length, joinedChars);
        }

        // 3. basic: 個別とくせい由来状態異常耐性をフリーワード対象に含める
        if (Boolean(s.includeTraitStatusResistance)) {
            pushFilter('basic', 'trait_status_res_kw', 'enabled', 'none', 1);
        }

        // 4-5, 7-13. basic: 複数選択系フィルタ
        const pushListFilter = (category, key, arr, relation, mapper = null) => {
            const formatted = formatGaListValue(arr, mapper);
            if (formatted.count > 0) {
                pushFilter(category, key, formatted.value, relation || 'OR', formatted.count, formatted.rawValue);
            }
        };

        const decodeValue = (v) => {
            const decoded = U.fullyDecode(String(v || ''));
            return decoded || String(v || '');
        };

        pushListFilter('basic', 'axis', s.checkedAxises, s.relAxis);
        pushListFilter('basic', 'attr', s.checkedAttrs, s.relAttr);

        // 6. basic: 副属性「含まない」トグル
        if (s.subAttrToggle === 'AND') {
            pushFilter('basic', 'attr_sub_exclude', 'exclude', 'exclude_sub', 1);
        }

        pushListFilter('basic', 'species', s.checkedSpecies, s.relSpecies);
        pushListFilter('basic', 'acq', s.checkedAcqs, s.relAcq, decodeValue);
        pushListFilter('basic', 'group', s.checkedGroups, s.relGroup, decodeValue);
        pushListFilter('basic', 'event', s.checkedEvents, s.relEvent, decodeValue);
        pushListFilter('basic', 'quest', s.checkedQuests, s.relQuest, decodeValue);
        pushListFilter('basic', 'gimmick', s.checkedGimmicks, s.relGimmick, decodeValue);
        pushListFilter('basic', 'rarity', s.checkedRarities, s.relRarity, decodeValue);

        // 14. basic: 声優名
        const rawCvTrimmed = String(s.rawSearchCv || '').trim();
        if (rawCvTrimmed) {
            pushFilter('basic', 'cv', rawCvTrimmed, 'none', 1, rawCvTrimmed);
        }

        // 15. waza: 行動順
        pushListFilter('waza', 'priority', s.checkedPriorities, 'OR');

        // 16. waza: 検索対象スコープ（デフォルト全3種から変更された場合のみ）
        if (s.hasSkillScopeInputs !== false && Array.isArray(s.checkedSkillScopes)) {
            const sortedSkillScopes = s.checkedSkillScopes.map(String).sort();
            const defaultSkillScopes = [...C.DEFAULT_SCOPE_SKILL].sort();
            if (!U.arraysEqual(sortedSkillScopes, defaultSkillScopes)) {
                const val = sortedSkillScopes.length > 0 ? sortedSkillScopes.join(',') : 'empty';
                pushFilter('waza', 'skill_scope', val, 'none', sortedSkillScopes.length);
            }
        }

        // 17. waza: わざ・すごわざ・コトワザタグ（type_ プレフィックス除去で100文字制限に収めやすくする）
        pushListFilter('waza', 'skill_tags', s.checkedSkillTags, s.relSkillTags, (v) => String(v || '').replace(/^type_/, ''));

        // 18. trait: 検索対象スコープ（デフォルト全3種から変更された場合のみ）
        if (s.hasTraitScopeInputs !== false && Array.isArray(s.checkedTraitScopes)) {
            const sortedTraitScopes = s.checkedTraitScopes.map(String).sort();
            const defaultTraitScopes = [...C.DEFAULT_SCOPE_TRAIT].sort();
            if (!U.arraysEqual(sortedTraitScopes, defaultTraitScopes)) {
                const val = sortedTraitScopes.length > 0 ? sortedTraitScopes.join(',') : 'empty';
                pushFilter('trait', 'trait_scope', val, 'none', sortedTraitScopes.length);
            }
        }

        // 19. trait: とくせい・祝福タグ（trait_ プレフィックス除去でcanonical slug化）
        pushListFilter('trait', 'trait_tags', s.checkedTraitTags, s.relTraitTags, (v) => String(v || '').replace(/^trait_/, ''));

        // 20-25. leader: リーダー検索（6項目）
        const leaderConditions = Array.isArray(s.leaderConditions) ? s.leaderConditions : [];
        const leaderQuery = leaderConditions.find(c => c && c.isNewLeaderQuery) || null;
        if (leaderQuery) {
            const mapLeaderTargetSlug = (targetType, slugOrId) => {
                if (targetType === 'attr') {
                    return (C.ATTR_MAP[slugOrId] && C.ATTR_MAP[slugOrId].slug) || String(slugOrId);
                }
                if (targetType === 'species') {
                    return (C.SPECIES_MAP[slugOrId] && C.SPECIES_MAP[slugOrId].slug) || String(slugOrId);
                }
                return decodeValue(slugOrId);
            };

            // 20. 対象
            if (leaderQuery.target && leaderQuery.target.active) {
                const tgt = leaderQuery.target;
                if (tgt.isAll) {
                    pushFilter('leader', 'leader_target', 'all', tgt.relation || 'AND', 1);
                } else {
                    const formattedSlugs = formatGaListValue(tgt.slugs || [], (slugOrId) => mapLeaderTargetSlug(tgt.type, slugOrId));
                    const prefix = tgt.type ? `${tgt.type}:` : '';
                    const rawTargetVal = `${prefix}${formattedSlugs.rawValue}`;
                    pushFilter(
                        'leader',
                        'leader_target',
                        rawTargetVal,
                        tgt.relation || 'AND',
                        Math.max(1, formattedSlugs.count),
                        rawTargetVal
                    );
                }
            }

            // 21. HP補正
            if (leaderQuery.hp !== null && Number.isFinite(Number(leaderQuery.hp)) && Number(leaderQuery.hp) > 0) {
                pushFilter('leader', 'leader_hp', String(leaderQuery.hp), 'none', 1);
            }

            // 22. ATK補正
            if (leaderQuery.atk !== null && Number.isFinite(Number(leaderQuery.atk)) && Number(leaderQuery.atk) > 0) {
                pushFilter('leader', 'leader_atk', String(leaderQuery.atk), 'none', 1);
            }

            // 23. 状態異常耐性
            if (Array.isArray(leaderQuery.statuses) && leaderQuery.statuses.length > 0) {
                const formattedStatuses = formatGaListValue(leaderQuery.statuses, (item) => {
                    if (!item || !item.status) return '';
                    const mv = Number(item.minVal);
                    return (Number.isFinite(mv) && mv > 0) ? `${item.status}:${mv}` : String(item.status);
                });
                if (formattedStatuses.count > 0) {
                    pushFilter('leader', 'leader_status', formattedStatuses.value, 'AND', formattedStatuses.count, formattedStatuses.rawValue);
                }
            }

            // 24. その他効果
            if (Array.isArray(leaderQuery.others) && leaderQuery.others.length > 0) {
                const formattedOthers = formatGaListValue(leaderQuery.others, (item) => {
                    if (!item || !item.type) return '';
                    const mv = Number(item.minVal);
                    return (Number.isFinite(mv) && mv > 0) ? `${item.type}:${mv}` : String(item.type);
                });
                if (formattedOthers.count > 0) {
                    pushFilter('leader', 'leader_other', formattedOthers.value, 'AND', formattedOthers.count, formattedOthers.rawValue);
                }
            }

            // 25. 追加条件（GA4送信値は条件タイプのみ、重複抑止シグネチャには詳細値も含める）
            if (Array.isArray(leaderQuery.conditions) && leaderQuery.conditions.length > 0) {
                const formattedConds = formatGaListValue(leaderQuery.conditions, (item) => (item && item.type) ? String(item.type) : '');
                if (formattedConds.count > 0) {
                    const condDetailSig = leaderQuery.conditions
                        .filter(item => item && item.type)
                        .map(item => {
                            const tType = String(item.targetType || '');
                            const tSlugs = formatGaListValue(item.targetSlugs || [], (slugOrId) => mapLeaderTargetSlug(tType, slugOrId)).rawValue;
                            const nVal = (item.numVal !== null && item.numVal !== undefined && item.numVal !== '') ? String(item.numVal) : '';
                            const txtVal = String(item.textVal || '').trim();
                            return `${String(item.type)}|${tType}|${tSlugs}|${nVal}|${txtVal}`;
                        })
                        .sort()
                        .join(';');
                    pushFilter('leader', 'leader_cond', formattedConds.value, 'AND', formattedConds.count, condDetailSig);
                }
            }
        }

        const hasSearch = filterItems.length > 0;
        const categorySet = new Set(filterItems.map(item => item.filter_category));
        const usedCategories = C.GA_CATEGORY_ORDER.filter(cat => categorySet.has(cat));
        const primaryCategory = usedCategories.length === 1
            ? usedCategories[0]
            : (usedCategories.length > 1 ? 'multi' : 'none');

        const usedFiltersFormatted = formatGaListValue(filterItems.map(item => item.filter_key));
        const hasAndRelation = filterItems.some(item =>
            C.GA_OR_DEFAULT_FILTER_KEYS.has(item.filter_key) && item.filter_relation === 'AND'
        );

        const searchEventParams = {
            search_trigger: trigger,
            search_mode: searchMode,
            primary_category: primaryCategory,
            used_categories: usedCategories.join(','),
            used_filters: usedFiltersFormatted.value,
            filter_count: filterItems.length,
            result_count: resultCount,
            is_zero_result: resultCount === 0 ? 'true' : 'false',
            has_and_relation: hasAndRelation ? 'true' : 'false'
        };

        if (rawKeywordTrimmed) {
            searchEventParams.search_term = truncateGaParam(rawKeywordTrimmed, C.GA_MAX_PARAM_LENGTH);
        }
        if (uniqueChars.length > 0) {
            searchEventParams.search_char = truncateGaParam(uniqueChars.join(''), C.GA_MAX_PARAM_LENGTH);
        }

        const signature = hasSearch
            ? JSON.stringify({
                mode: searchMode,
                filters: signatureEntries
            })
            : '';

        return {
            hasSearch,
            signature,
            searchEventParams,
            filterEvents: filterItems,
            mojiChars: uniqueChars
        };
    }

    function getSafeSessionStorage() {
        try {
            if (typeof win !== 'undefined' && win.sessionStorage) {
                return win.sessionStorage;
            }
            if (typeof sessionStorage !== 'undefined') {
                return sessionStorage;
            }
        } catch (err) {
            return null;
        }
        return null;
    }

    /**
     * 遷移先クエリと着地URLクエリを安全に照合するための正規化文字列を生成
     */
    function normalizeNavQueryForCompare(queryOrSearch) {
        try {
            const raw = String(queryOrSearch || '').replace(/^\?/, '');
            const params = (UrlSync && typeof UrlSync.expandSearchQueryToCanonical === 'function')
                ? UrlSync.expandSearchQueryToCanonical(raw)
                : new URLSearchParams(raw);
            const pairs = [];
            for (const [k, v] of params.entries()) {
                if (k === 'post_type' || k === 'sort' || k === 'order' || k === 'sort_key' || k === 'sort_order') continue;
                if (k === 's' && String(v).trim() === '') continue;
                pairs.push(`${k}=${v}`);
            }
            pairs.sort();
            return pairs.join('&');
        } catch (err) {
            return '';
        }
    }

    /**
     * 他ページから検索結果ページへ遷移する前に着地計測マーカーを保存する
     */
    function markPendingNavSearchAnalytics(targetForm) {
        const storage = getSafeSessionStorage();
        if (!storage) return;

        const form = U.resolveActiveSearchForm(targetForm);
        if (!form) return;

        const params = UrlSync.buildSearchParams(form);
        let hasCondition = false;
        for (const key of params.keys()) {
            if (key !== 'post_type' && key !== 'sort' && key !== 'order' && key !== 'sort_key' && key !== 'sort_order') {
                hasCondition = true;
                break;
            }
        }

        try {
            if (hasCondition) {
                storage.setItem(C.GA_PENDING_NAV_STORAGE_KEY, JSON.stringify({
                    query: params.toString(),
                    ts: Date.now()
                }));
            } else {
                storage.removeItem(C.GA_PENDING_NAV_STORAGE_KEY);
            }
        } catch (err) {
            // プライベートブラウジング等の容量・権限エラーは無視
        }
    }

    /**
     * 検索結果ページの初回ロード完了時に他ページ遷移マーカーを消費して1回だけ計測する
     */
    function consumePendingNavSearchAnalytics(targetForm) {
        const storage = getSafeSessionStorage();
        if (!storage) return false;

        let raw = null;
        try {
            raw = storage.getItem(C.GA_PENDING_NAV_STORAGE_KEY);
            if (raw !== null) {
                storage.removeItem(C.GA_PENDING_NAV_STORAGE_KEY);
            }
        } catch (err) {
            return false;
        }

        if (!raw || S.hasUserInteractedBeforeLoad) {
            return false;
        }

        try {
            const parsed = JSON.parse(raw);
            const ts = Number(parsed && parsed.ts);
            if (!Number.isFinite(ts) || (Date.now() - ts) > C.GA_PENDING_NAV_TTL_MS) {
                return false;
            }
            if (typeof parsed.query === 'string' && parsed.query.trim() !== '') {
                const expectedQuery = normalizeNavQueryForCompare(parsed.query);
                const currentSearch = (typeof win !== 'undefined' && win.location && typeof win.location.search === 'string')
                    ? win.location.search
                    : '';
                const actualQuery = normalizeNavQueryForCompare(currentSearch);
                if (!expectedQuery || expectedQuery !== actualQuery) {
                    return false;
                }
            }
        } catch (err) {
            return false;
        }

        return sendGA4SearchEvent(targetForm, { trigger: 'nav_landing' });
    }

    /**
     * GA4イベント送信の共通ディスパッチャ（本番ホスト限定＋ローカルデバッグ出力対応）
     */
    function dispatchGA4Event(eventName, params) {
        const isDebug = typeof win !== 'undefined' && win.KOTO_GA_DEBUG === true;
        const isProdHost = typeof win !== 'undefined' && win.location && win.location.hostname === 'www.kotodaman-db.com';
        const gtagFn = (typeof gtag === 'function')
            ? gtag
            : ((typeof win !== 'undefined' && typeof win.gtag === 'function') ? win.gtag : null);

        if (isDebug && typeof console !== 'undefined' && typeof console.debug === 'function') {
            console.debug('[KotoGA4]', eventName, params);
        }

        if (!isProdHost || !gtagFn) {
            return false;
        }

        gtagFn('event', eventName, params);
        return true;
    }

    function cancelScheduledGA4SearchEvent(preserveDeferred = false) {
        if (S.gaLiveInputTimer) {
            clearTimeout(S.gaLiveInputTimer);
            S.gaLiveInputTimer = null;
            if (preserveDeferred) {
                S.hasDeferredLiveInput = true;
            } else {
                S.hasDeferredLiveInput = false;
            }
        } else if (!preserveDeferred) {
            S.hasDeferredLiveInput = false;
        }
    }

    function resetLastSentSearchSignature() {
        cancelScheduledGA4SearchEvent(false);
        S.pendingPreloadSearchTrigger = null;
        S.lastSentSearchSignature = '';
    }

    function scheduleGA4LiveSearchEvent(targetForm, delayMs = C.GA_LIVE_INPUT_DEBOUNCE_MS) {
        cancelScheduledGA4SearchEvent(false);
        if (U.isSearchModalOpen()) {
            return;
        }
        const wait = typeof delayMs === 'number' ? delayMs : C.GA_LIVE_INPUT_DEBOUNCE_MS;
        S.gaLiveInputTimer = setTimeout(() => {
            S.gaLiveInputTimer = null;
            if (U.isSearchModalOpen() || S.composingInputs.size > 0) {
                return;
            }
            sendGA4SearchEvent(targetForm, { trigger: 'live_input' });
        }, wait);
    }

    /**
     * GA4検索イベント送信（character_search / character_search_filter / moji_search 統合版）
     * @param {HTMLFormElement|null} targetForm - 対象フォーム
     * @param {Object} options - { trigger, resultCount, force }
     * @returns {boolean} 送信処理を実行した場合 true
     */
    function sendGA4SearchEvent(targetForm = null, options = {}) {
        cancelScheduledGA4SearchEvent(false);

        const opts = (options && typeof options === 'object') ? options : {};
        const form = U.resolveActiveSearchForm(targetForm);
        const state = opts.state || F.collectSearchState(form);
        const fallbackResultCount = Array.isArray(S.filteredCharacters) ? S.filteredCharacters.length : 0;
        const resultCount = parseGaNonNegativeInt(opts.resultCount, fallbackResultCount);

        const payload = buildSearchAnalyticsPayload(state, {
            trigger: opts.trigger || 'modal_close',
            resultCount
        });

        if (!payload.hasSearch) {
            S.lastSentSearchSignature = '';
            return false;
        }

        // 直前と完全に同一の検索条件は重複送信しない
        if (!opts.force && payload.signature && payload.signature === S.lastSentSearchSignature) {
            return false;
        }

        S.lastSentSearchSignature = payload.signature;

        // 1. キーイベント（親イベント：1検索=1発火）
        dispatchGA4Event('character_search', payload.searchEventParams);

        // 2. 使用フィルター種別サブイベント（全25種カタログの横断ランキング・値傾向分析用）
        payload.filterEvents.forEach(filterParams => {
            dispatchGA4Event('character_search_filter', filterParams);
        });

        // 3. 文字単体需要ランキング用イベント（search_engine側へ完全一本化・長文ペースト時のバースト上限付き）
        payload.mojiChars.slice(0, C.GA_MAX_MOJI_EVENTS).forEach(char => {
            dispatchGA4Event('moji_search', {
                search_char: char,
                search_trigger: payload.searchEventParams.search_trigger
            });
        });

        return true;
    }

    /**
     * GA4ソート操作イベント送信（character_search_sort）
     */
    function sendGA4SortEvent(sortKey, sortOrder, targetForm = null) {
        if (!C.ALLOWED_SORT_KEYS.has(sortKey)) return false;

        const form = U.resolveActiveSearchForm(targetForm);
        const state = F.collectSearchState(form);
        const payload = buildSearchAnalyticsPayload(state, {
            trigger: 'sort',
            resultCount: Array.isArray(S.filteredCharacters) ? S.filteredCharacters.length : 0
        });

        return dispatchGA4Event('character_search_sort', {
            sort_key: String(sortKey),
            sort_order: sortOrder === 'DESC' ? 'DESC' : 'ASC',
            result_count: Array.isArray(S.filteredCharacters) ? S.filteredCharacters.length : 0,
            has_active_filter: payload.hasSearch ? 'true' : 'false'
        });
    }

    /**
     * GA4表示列トグル・リセット操作イベント送信（character_search_column_toggle）
     * @param {Object} options - { columnKey, columnCategory, action ('show'|'hide'|'reset'), isDefaultVisible, visibleColumnCount }
     */
    function sendGA4ColumnToggleEvent(options = {}) {
        const opts = (options && typeof options === 'object') ? options : {};
        const action = String(opts.action || '');
        if (action !== 'show' && action !== 'hide' && action !== 'reset') {
            return false;
        }

        const columnKey = truncateGaParam(opts.columnKey || '', C.GA_MAX_PARAM_LENGTH);
        if (!columnKey) {
            return false;
        }

        const columnCategory = truncateGaParam(opts.columnCategory || 'basic', C.GA_MAX_PARAM_LENGTH) || 'basic';
        const visibleColumnCount = parseGaNonNegativeInt(opts.visibleColumnCount, 0);

        return dispatchGA4Event('character_search_column_toggle', {
            column_key: columnKey,
            column_category: columnCategory,
            column_action: action,
            is_default_visible: opts.isDefaultVisible ? 'true' : 'false',
            visible_column_count: visibleColumnCount
        });
    }

    /**
     * GA4表示列の継続定着設定イベント送信（character_search_column_state）
     * localStorageに保存された設定のうち「デフォルトから変更して使い続けている列」のみを1セッション1回送信
     * @param {Array<Object>} columnEntries - [{ columnKey, columnCategory, isVisible, isDefaultVisible }]
     * @param {Object} options - { force }
     * @returns {number} 送信したイベント件数
     */
    function sendGA4ColumnStateEvents(columnEntries, options = {}) {
        if (!Array.isArray(columnEntries) || columnEntries.length === 0) {
            return 0;
        }

        const opts = (options && typeof options === 'object') ? options : {};
        const storage = getSafeSessionStorage();
        if (!opts.force && storage) {
            try {
                if (storage.getItem(C.GA_COLUMN_STATE_SENT_KEY) === '1') {
                    return 0;
                }
            } catch (err) {
                // 無視
            }
        }

        const visibleColumnCount = columnEntries.filter(entry => entry && entry.isVisible).length;
        const customizedEvents = [];

        columnEntries.forEach(entry => {
            if (!entry || !entry.columnKey) return;
            const isVisible = Boolean(entry.isVisible);
            const isDefaultVisible = Boolean(entry.isDefaultVisible);
            if (isVisible === isDefaultVisible) return;

            customizedEvents.push({
                column_key: truncateGaParam(entry.columnKey, C.GA_MAX_PARAM_LENGTH),
                column_category: truncateGaParam(entry.columnCategory || 'basic', C.GA_MAX_PARAM_LENGTH) || 'basic',
                column_action: isVisible ? 'retained_show' : 'retained_hide',
                is_default_visible: isDefaultVisible ? 'true' : 'false',
                visible_column_count: visibleColumnCount
            });
        });

        if (storage) {
            try {
                storage.setItem(C.GA_COLUMN_STATE_SENT_KEY, '1');
            } catch (err) {
                // 無視
            }
        }

        customizedEvents.forEach(params => {
            dispatchGA4Event('character_search_column_state', params);
        });

        return customizedEvents.length;
    }

    KotoEngine.analytics = {
        parseGaNonNegativeInt,
        truncateGaParam,
        formatGaListValue,
        buildSearchAnalyticsPayload,
        getSafeSessionStorage,
        normalizeNavQueryForCompare,
        markPendingNavSearchAnalytics,
        consumePendingNavSearchAnalytics,
        dispatchGA4Event,
        cancelScheduledGA4SearchEvent,
        resetLastSentSearchSignature,
        scheduleGA4LiveSearchEvent,
        sendGA4SearchEvent,
        sendGA4SortEvent,
        sendGA4ColumnToggleEvent,
        sendGA4ColumnStateEvents
    };
})(window);
