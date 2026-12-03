// =========================================================
// コトダマンDB フロントエンド検索エンジン（オーケストレーション＆初期化エントリ）
//
// 依存モジュール読み込み順（engine/modules.json 定義）:
//   1. engine/search-state.js     定数・外部マップ・共有ランタイム状態
//   2. engine/search-utils.js     正規化・エスケープ・フォーム/トークン補助
//   3. engine/leader-matcher.js   リーダー検索照合ロジック
//   4. engine/search-filter.js    インデックス構築・状態収集・フィルタリング
//   5. engine/search-sorter.js    ソートロジック・ソートUI更新
//   6. engine/search-renderer.js  行HTML生成・ハイライト・段階描画・動的列制御
//   7. engine/url-sync.js         URLパラメータ同期・フォーム復元
//   8. engine/search-analytics.js GA4検索・ソート・表示列分析イベント
//   9. search-engine.js           本ファイル（検索制御・イベント登録・公開API）
// =========================================================
(function (win) {
    'use strict';

    const KotoEngine = win.KotoSearchEngine;
    if (!KotoEngine || !KotoEngine.constants || !KotoEngine.utils || !KotoEngine.filter ||
        !KotoEngine.sorter || !KotoEngine.renderer || !KotoEngine.urlSync || !KotoEngine.analytics) {
        throw new Error('KotoSearchEngine modules must be loaded before search-engine.js');
    }

    const C = KotoEngine.constants;
    const S = KotoEngine.state;
    const U = KotoEngine.utils;
    const L = KotoEngine.leader;
    const F = KotoEngine.filter;
    const Sorter = KotoEngine.sorter;
    const R = KotoEngine.renderer;
    const UrlSync = KotoEngine.urlSync;
    const A = KotoEngine.analytics;

    // 検索ロジックの本体
    function filterCharacters(options) {
        const opts = (options && typeof options === 'object') ? options : {};
        const activeForm = U.resolveActiveSearchForm(opts.form);
        if (activeForm && typeof win.setActiveSearchForm === 'function') {
            win.setActiveSearchForm(activeForm);
        }

        const state = F.collectSearchState(activeForm);
        const searchChar = U.normalizeForSearch(state.rawSearchChar);
        S.currentHighlightContext = R.buildSearchHighlightContext(state);

        // AND検索・一致数ランキングフラグをグローバルに設定
        win._isCharAndSearch = Boolean(searchChar && state.relChar === 'AND');
        win._isGimmickAndSearch = Boolean(state.checkedGimmicks.length > 0 && state.relGimmick === 'AND');
        win._hasGimmickSearch = state.checkedGimmicks.length > 0;
        win._hasCharSearch = Boolean(searchChar);
        win._shouldRankByCharMatch = Boolean(searchChar);
        win._shouldRankByGimmickMatch = Boolean(state.checkedGimmicks.length > 0);

        S.filteredCharacters = F.filterCharacterList(S.allCharacters, state);
        R.renderTable(Sorter.sortCharacters(S.filteredCharacters), activeForm);

        // 初期ロード時はスキップ、確定操作時は同期で即時URL更新（iOS Chrome対策）
        if (opts.updateUrl !== false) {
            if (opts.immediateUrl) {
                UrlSync.updateSearchUrlImmediate(activeForm);
            } else {
                UrlSync.updateSearchUrl(activeForm);
            }
        }
    }

    function scheduleFilterCharacters(delayMs, targetForm) {
        if (U.isSearchModalOpen()) {
            S.pendingModalFilter = true;
            if (targetForm) S.pendingModalForm = targetForm;
            return;
        }
        const wait = typeof delayMs === 'number' ? delayMs : C.INPUT_DEBOUNCE_MS;
        if (S.filterDebounceTimer) {
            clearTimeout(S.filterDebounceTimer);
        }
        S.filterDebounceTimer = setTimeout(() => {
            S.filterDebounceTimer = null;
            filterCharacters({ form: targetForm, immediateUrl: true });
        }, wait);
    }

    function requestFilterCharacters(immediate, targetForm) {
        if (U.isSearchModalOpen()) {
            S.pendingModalFilter = true;
            if (targetForm) S.pendingModalForm = targetForm;
            return;
        }
        if (immediate) {
            if (S.filterDebounceTimer) {
                clearTimeout(S.filterDebounceTimer);
                S.filterDebounceTimer = null;
            }
            filterCharacters({ form: targetForm, immediateUrl: true });
        } else {
            scheduleFilterCharacters(undefined, targetForm);
        }
    }

    function flushPendingModalFilter(targetForm) {
        if (!S.pendingModalFilter) return false;
        const form = targetForm || S.pendingModalForm;
        S.pendingModalFilter = false;
        S.pendingModalForm = null;
        if (S.filterDebounceTimer) {
            clearTimeout(S.filterDebounceTimer);
            S.filterDebounceTimer = null;
        }
        filterCharacters({ form, immediateUrl: true });
        return true;
    }

    /**
     * 統合検索実行関数（GA4送信 + 他ページからの遷移）
     * @param {boolean} shouldSendGA4 - trueの場合のみGA4イベントを送信
     * @param {HTMLFormElement|null} targetForm - 対象フォーム
     * @param {string} trigger - 発火契機（'modal_apply' | 'modal_close'）
     */
    function executeSearch(shouldSendGA4 = false, targetForm = null, trigger = 'modal_close') {
        const form = U.resolveActiveSearchForm(targetForm);
        if (!form) {
            return;
        }

        if (typeof win.setActiveSearchForm === 'function') {
            win.setActiveSearchForm(form);
        }

        const isSearchPage = UrlSync.isSearchResultPage();

        if (isSearchPage) {
            if (!S.isCharactersLoaded) {
                if (!S.isRestoringFromUrl) {
                    S.hasUserInteractedBeforeLoad = true;
                }
                if (shouldSendGA4 || trigger === 'modal_apply') {
                    S.pendingPreloadSearchTrigger = trigger;
                }
                return;
            }
            // モーダル内で保留された検索変更があれば閉じたタイミングで同期反映する
            const flushed = flushPendingModalFilter(form);
            if (!flushed && shouldSendGA4) {
                filterCharacters({ form, immediateUrl: true });
            } else {
                UrlSync.updateSearchUrlImmediate(form);
            }
            if (shouldSendGA4 || trigger === 'modal_apply') {
                A.sendGA4SearchEvent(form, { trigger });
            } else if (S.hasDeferredLiveInput) {
                S.hasDeferredLiveInput = false;
                A.scheduleGA4LiveSearchEvent(form);
            }
        } else {
            // 他ページ：着地計測マーカーを保存してから検索結果ページへ遷移（短縮クエリ付き）
            A.markPendingNavSearchAnalytics(form);
            const params = UrlSync.buildSearchParams(form);
            const queryString = params.toString();
            const targetUrl = C.SEARCH_PATH + (queryString ? '?' + queryString : '');
            win.location.href = targetUrl;
        }
    }

    function handleKotoCharacterSearchSubmit(form) {
        const targetForm = U.resolveActiveSearchForm(form);
        if (!targetForm) {
            return;
        }
        if (typeof win.setActiveSearchForm === 'function') {
            win.setActiveSearchForm(targetForm);
        }
        if (!UrlSync.isSearchResultPage()) {
            A.markPendingNavSearchAnalytics(targetForm);
            const params = UrlSync.buildSearchParams(targetForm);
            const queryString = params.toString();
            win.location.href = C.SEARCH_PATH + (queryString ? '?' + queryString : '');
            return;
        }
        if (S.filterDebounceTimer) {
            clearTimeout(S.filterDebounceTimer);
            S.filterDebounceTimer = null;
        }
        S.pendingModalFilter = false;
        S.pendingModalForm = null;
        if (!S.isCharactersLoaded) {
            if (!S.isRestoringFromUrl) {
                S.hasUserInteractedBeforeLoad = true;
            }
            S.pendingPreloadSearchTrigger = 'submit';
            return;
        }
        filterCharacters({ form: targetForm, immediateUrl: true });
        A.sendGA4SearchEvent(targetForm, { trigger: 'submit' });
    }

    // フォーム入力イベントを登録（JSONロード前の先行登録）
    function bindSearchFormEvents() {
        const allSearchForms = Array.from(document.querySelectorAll('.js-search-form'));
        if (allSearchForms.length === 0) {
            const fallbackForm = document.getElementById('searchform');
            if (fallbackForm) allSearchForms.push(fallbackForm);
        }

        allSearchForms.forEach(searchForm => {
            const markUserInteraction = () => {
                if (S.isRestoringFromUrl) return;
                if (!S.isCharactersLoaded) {
                    S.hasUserInteractedBeforeLoad = true;
                }
                if (typeof win.setActiveSearchForm === 'function') {
                    win.setActiveSearchForm(searchForm);
                }
            };

            searchForm.addEventListener('change', function (e) {
                if (S.isRestoringFromUrl) return;
                if (e.target.type === 'checkbox' || e.target.type === 'radio') {
                    markUserInteraction();
                    if (S.isCharactersLoaded) {
                        requestFilterCharacters(true, searchForm);
                    }
                }
            });

            // フリーワード・使用可能文字・CVのみにIME制御＋デバウンスを適用（ツリー絞り込み等は除外）
            searchForm.querySelectorAll('input[name="s"], input[name="search_char"], input[name="tx_cv"]').forEach(input => {
                let lastAppliedValue = input.value;

                const syncTextInputNow = () => {
                    S.composingInputs.delete(input);
                    if (S.isRestoringFromUrl) return;
                    markUserInteraction();
                    if (!S.isCharactersLoaded) return;
                    if (input.value !== lastAppliedValue) {
                        lastAppliedValue = input.value;
                        requestFilterCharacters(true, searchForm);
                        if (!U.isSearchModalOpen()) {
                            A.scheduleGA4LiveSearchEvent(searchForm);
                        }
                    } else {
                        UrlSync.updateSearchUrlImmediate(searchForm);
                    }
                };

                input.addEventListener('compositionstart', () => {
                    S.composingInputs.add(input);
                    A.cancelScheduledGA4SearchEvent();
                });
                input.addEventListener('compositionend', () => {
                    S.composingInputs.delete(input);
                    markUserInteraction();
                    if (!S.isCharactersLoaded) return;
                    lastAppliedValue = input.value;
                    scheduleFilterCharacters(undefined, searchForm);
                    if (!U.isSearchModalOpen()) {
                        A.scheduleGA4LiveSearchEvent(searchForm);
                    }
                });
                input.addEventListener('input', (e) => {
                    if (S.isRestoringFromUrl) return;
                    markUserInteraction();
                    if (S.composingInputs.has(input) || e.isComposing) return;
                    if (!S.isCharactersLoaded) return;
                    lastAppliedValue = input.value;
                    scheduleFilterCharacters(undefined, searchForm);
                    if (!U.isSearchModalOpen()) {
                        A.scheduleGA4LiveSearchEvent(searchForm);
                    }
                });
                input.addEventListener('change', syncTextInputNow);
                input.addEventListener('blur', syncTextInputNow);
            });
        });
    }

    // 表の中のリンクをクリックした時のクイック絞り込みイベント登録
    function bindQuickFilterEvents() {
        const tbody = document.getElementById('chara-list-body');
        if (!tbody) return;

        tbody.addEventListener('click', function (e) {
            const link = e.target.closest('.js-quick-filter');
            if (!link) return;

            e.preventDefault();

            const filterName = link.dataset.name;
            const filterValue = link.dataset.value;

            const searchForm = U.resolveActiveSearchForm();
            const allInputs = searchForm
                ? Array.from(searchForm.querySelectorAll('input'))
                : Array.from(document.querySelectorAll('input'));
            const sameNameInputs = allInputs.filter(el => el.name === filterName);
            const inputElement = sameNameInputs[0];

            if (inputElement) {
                if (inputElement.type === 'text') {
                    inputElement.value = filterValue;
                } else {
                    sameNameInputs.forEach(cb => {
                        cb.checked = false;
                        cb.indeterminate = false;
                    });

                    let checkbox = null;
                    const normFilterVal = U.normalizeForSearch(U.fullyDecode(filterValue));
                    for (const cb of sameNameInputs) {
                        if (cb.value === filterValue || U.normalizeForSearch(U.fullyDecode(cb.value)) === normFilterVal) {
                            checkbox = cb;
                            break;
                        }
                    }
                    if (checkbox) {
                        checkbox.checked = true;
                        if (typeof win.syncCheckboxHierarchy === 'function') {
                            win.syncCheckboxHierarchy(checkbox, searchForm || document);
                        }

                        let parentDetails = checkbox.closest('details');
                        while (parentDetails) {
                            parentDetails.open = true;
                            parentDetails = parentDetails.parentElement.closest('details');
                        }
                    } else if (typeof win.syncAllParentCheckboxes === 'function') {
                        win.syncAllParentCheckboxes(searchForm || document);
                    }
                }

                if (S.filterDebounceTimer) {
                    clearTimeout(S.filterDebounceTimer);
                    S.filterDebounceTimer = null;
                }
                if (typeof win.filterCharacters === 'function') {
                    win.filterCharacters({ form: searchForm, immediateUrl: true });
                }

                const searchWrapper = document.querySelector('.search-wrapper');
                if (searchWrapper) {
                    searchWrapper.scrollIntoView({ behavior: 'smooth', block: 'start' });
                }
            }
        });
    }

    // 初期化とイベント登録
    document.addEventListener('DOMContentLoaded', async function () {
        // URLからソート状態を復元（短縮 sort/order と旧 sort_key/sort_order 両対応・ホワイトリスト検証）
        const urlParams = UrlSync.expandSearchQueryToCanonical(win.location.search);
        if (urlParams.has('sort_key')) {
            const requestedSortKey = urlParams.get('sort_key');
            if (C.ALLOWED_SORT_KEYS.has(requestedSortKey)) {
                S.currentSortKey = requestedSortKey;
            }
            const requestedOrder = (urlParams.get('sort_order') || '').toUpperCase();
            S.currentSortOrder = requestedOrder === 'DESC' ? 'DESC' : 'ASC';
        }

        const spinner = document.getElementById('loading-spinner');
        if (spinner) spinner.style.display = 'block';

        bindSearchFormEvents();
        bindQuickFilterEvents();

        try {
            const res = await fetch(C.JSON_URL, { cache: 'no-cache' });
            if (!res.ok) throw new Error(`HTTP error! status: ${res.status}`);
            S.allCharacters = await res.json();
            F.prepareSearchIndex(S.allCharacters);

            if (!S.hasUserInteractedBeforeLoad) {
                UrlSync.restoreFormFromUrl(false);
            }

            Sorter.updateSortUI();
            const initialForm = U.resolveActiveSearchForm();
            filterCharacters({ form: initialForm, updateUrl: false });

            // 初期ロード完了を記録し、長いURLで開かれた場合はフォーム復元完了後に1回だけ自動で短縮URLへ正規化
            S.isCharactersLoaded = true;
            S.isInitialLoad = false;
            UrlSync.updateSearchUrlImmediate(initialForm);
            if (S.pendingPreloadSearchTrigger) {
                const preloadTrigger = S.pendingPreloadSearchTrigger;
                S.pendingPreloadSearchTrigger = null;
                A.consumePendingNavSearchAnalytics(initialForm);
                A.sendGA4SearchEvent(initialForm, { trigger: preloadTrigger });
            } else {
                A.consumePendingNavSearchAnalytics(initialForm);
            }
        } catch (e) {
            console.error('キャラデータの読み込みに失敗しました:', e);
            if (spinner) spinner.style.display = 'none';
            const tbody = document.getElementById('chara-list-body');
            if (tbody) tbody.innerHTML = '<tr><td colspan="100%" class="error">データの読み込みに失敗しました。</td></tr>';
        }

        // iOS Chrome 等の bfcache 復元時にフォーム状態と描画・URLを同期
        win.addEventListener('pageshow', function (event) {
            if (event.persisted && S.isCharactersLoaded) {
                const activeForm = U.resolveActiveSearchForm();
                filterCharacters({ form: activeForm, immediateUrl: true });
            }
        });

        const loadMoreBtn = document.getElementById('koto-load-more-btn');
        if (loadMoreBtn) {
            loadMoreBtn.addEventListener('click', () => R.appendNextRenderChunk(C.RENDER_CHUNK_SIZE));
        }

        const showAllBtn = document.getElementById('koto-show-all-btn');
        if (showAllBtn) {
            showAllBtn.addEventListener('click', () => R.appendNextRenderChunk(Infinity));
        }

        // テーブルヘッダー（ソートリンク）のクリックイベント
        document.querySelectorAll('.js-sort-link').forEach(link => {
            link.addEventListener('click', function (e) {
                e.preventDefault();

                const key = this.dataset.sortKey;
                if (!C.ALLOWED_SORT_KEYS.has(key)) return;

                if (S.currentSortKey === key) {
                    S.currentSortOrder = S.currentSortOrder === 'ASC' ? 'DESC' : 'ASC';
                } else {
                    S.currentSortKey = key;
                    S.currentSortOrder = (key === 'name_ruby') ? 'ASC' : 'DESC';
                }

                const activeForm = U.resolveActiveSearchForm();
                Sorter.updateSortUI();
                R.renderTable(Sorter.sortCharacters(S.filteredCharacters), activeForm);

                UrlSync.updateSearchUrlImmediate(activeForm);
                A.sendGA4SortEvent(S.currentSortKey, S.currentSortOrder, activeForm);
            });
        });
    });

    KotoEngine.controller = {
        filterCharacters,
        scheduleFilterCharacters,
        requestFilterCharacters,
        flushPendingModalFilter,
        executeSearch,
        handleKotoCharacterSearchSubmit
    };

    // グローバル公開（既存スクリプト・テンプレート・テストとの互換維持）
    win.filterCharacters = filterCharacters;
    win.scheduleFilterCharacters = scheduleFilterCharacters;
    win.requestFilterCharacters = requestFilterCharacters;
    win.flushPendingModalFilter = flushPendingModalFilter;
    win.executeSearch = executeSearch;
    win.isSearchResultPage = UrlSync.isSearchResultPage;
    win.resetKotoSearchAnalyticsState = A.resetLastSentSearchSignature;
    win.cancelScheduledGA4SearchEvent = A.cancelScheduledGA4SearchEvent;
    win.sendGA4ColumnToggleEvent = A.sendGA4ColumnToggleEvent;
    win.sendGA4ColumnStateEvents = A.sendGA4ColumnStateEvents;
    win.handleKotoCharacterSearchSubmit = handleKotoCharacterSearchSubmit;

    win.KotoSearchCore = {
        normalizeForSearch: U.normalizeForSearch,
        normalizeRawForSearch: U.normalizeRawForSearch,
        fullyDecode: U.fullyDecode,
        escapeHtml: U.escapeHtml,
        sanitizeThumbUrl: U.sanitizeThumbUrl,
        escapeCssAttrValue: U.escapeCssAttrValue,
        prepareSearchIndex: F.prepareSearchIndex,
        filterCharacterList: F.filterCharacterList,
        sortCharacters: Sorter.sortCharacters,
        buildRenderItems: R.buildRenderItems,
        createCharacterRowHtml: R.createCharacterRowHtml,
        formatRarityLabel: U.formatRarityLabel,
        formatLeaderSummaryHtml: R.formatLeaderSummaryHtml,
        matchLeaderCharacter: L.matchLeaderCharacter,
        matchLeaderEffect: L.matchLeaderEffect,
        matchLeaderTarget: L.matchLeaderTarget,
        ALLOWED_SORT_KEYS: C.ALLOWED_SORT_KEYS,
        DEFAULT_PARAMS: C.DEFAULT_PARAMS,
        isDefaultValue: UrlSync.isDefaultValue,
        expandSearchQueryToCanonical: UrlSync.expandSearchQueryToCanonical,
        buildSearchParams: UrlSync.buildSearchParams,
        restoreSingleFormFromUrl: UrlSync.restoreSingleFormFromUrl,
        restoreFormFromUrl: UrlSync.restoreFormFromUrl,
        resolveActiveSearchForm: U.resolveActiveSearchForm,
        updateSearchUrlImmediate: UrlSync.updateSearchUrlImmediate,
        buildSearchHighlightContext: R.buildSearchHighlightContext,
        isCharHighlighted: R.isCharHighlighted,
        isGimmickHighlighted: R.isGimmickHighlighted,
        applySearchHighlightsToRows: R.applySearchHighlightsToRows,
        GA_LIVE_INPUT_DEBOUNCE_MS: C.GA_LIVE_INPUT_DEBOUNCE_MS,
        GA_MAX_PARAM_LENGTH: C.GA_MAX_PARAM_LENGTH,
        GA_MAX_MOJI_EVENTS: C.GA_MAX_MOJI_EVENTS,
        GA_PENDING_NAV_STORAGE_KEY: C.GA_PENDING_NAV_STORAGE_KEY,
        GA_COLUMN_STATE_SENT_KEY: C.GA_COLUMN_STATE_SENT_KEY,
        truncateGaParam: A.truncateGaParam,
        buildSearchAnalyticsPayload: A.buildSearchAnalyticsPayload,
        sendGA4SearchEvent: A.sendGA4SearchEvent,
        sendGA4SortEvent: A.sendGA4SortEvent,
        sendGA4ColumnToggleEvent: A.sendGA4ColumnToggleEvent,
        sendGA4ColumnStateEvents: A.sendGA4ColumnStateEvents,
        scheduleGA4LiveSearchEvent: A.scheduleGA4LiveSearchEvent,
        cancelScheduledGA4SearchEvent: A.cancelScheduledGA4SearchEvent,
        executeSearch,
        markPendingNavSearchAnalytics: A.markPendingNavSearchAnalytics,
        consumePendingNavSearchAnalytics: A.consumePendingNavSearchAnalytics,
        resetLastSentSearchSignature: A.resetLastSentSearchSignature
    };
})(window);
