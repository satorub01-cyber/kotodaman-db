#!/usr/bin/env node
/**
 * コトダマンDB キャラクター検索 GA4分析イベント単体・結合テスト
 * （all_characters_search.json に依存せず単独実行可能）
 * 実行: node lib/character-search/test-search-analytics.js
 */
'use strict';

const fs = require('fs');
const path = require('path');
const vm = require('vm');
const assert = require('assert');

const DIR = __dirname;
const ENGINE_PATH = path.join(DIR, 'search-engine.js');
const SEARCHFORM_PATH = path.join(DIR, 'searchform.js');

function createMemoryStorage() {
    const map = new Map();
    return {
        getItem(key) {
            return map.has(key) ? map.get(key) : null;
        },
        setItem(key, val) {
            map.set(String(key), String(val));
        },
        removeItem(key) {
            map.delete(key);
        },
        clear() {
            map.clear();
        },
        _dump() {
            return Object.fromEntries(map.entries());
        }
    };
}

function createSearchEngineSandbox(options = {}) {
    const gtagCalls = [];
    const debugCalls = [];
    const storage = options.sessionStorage || createMemoryStorage();
    const hostname = options.hostname || 'www.kotodaman-db.com';

    const sandbox = {
        console: {
            log: console.log,
            warn: console.warn,
            error: console.error,
            debug(...args) {
                debugCalls.push(args);
            }
        },
        Intl,
        Set,
        WeakSet,
        Map,
        URL,
        URLSearchParams,
        Date,
        JSON,
        encodeURIComponent,
        decodeURIComponent,
        setTimeout,
        clearTimeout,
        sessionStorage: storage,
        gtag(cmd, eventName, params) {
            gtagCalls.push({ cmd, eventName, params });
        },
        document: {
            addEventListener() {},
            getElementById() { return null; },
            querySelector() { return null; },
            querySelectorAll() { return []; },
            body: { classList: { contains() { return false; } } }
        },
        window: {
            location: {
                hostname,
                origin: `https://${hostname}`,
                pathname: '/',
                search: '?post_type=character',
                href: `https://${hostname}/?post_type=character`
            },
            history: { replaceState() {} },
            addEventListener() {},
            sessionStorage: storage,
            KOTO_GA_DEBUG: Boolean(options.debug)
        }
    };
    sandbox.window.gtag = sandbox.gtag;
    sandbox.window.window = sandbox.window;
    sandbox.self = sandbox.window;

    vm.runInNewContext(fs.readFileSync(ENGINE_PATH, 'utf8'), sandbox, { filename: 'search-engine.js' });
    return { sandbox, core: sandbox.window.KotoSearchCore, gtagCalls, debugCalls, storage };
}

function makeEmptyState(overrides = {}) {
    return Object.assign({
        searchMode: 'freeword',
        rawKeyword: '',
        includeTraitStatusResistance: false,
        rawSearchChar: '',
        rawSearchCv: '',
        checkedAxises: [],
        checkedAttrs: [],
        checkedSpecies: [],
        checkedRarities: [],
        checkedGroups: [],
        checkedEvents: [],
        checkedQuests: [],
        checkedGimmicks: [],
        checkedPriorities: [],
        checkedAcqs: [],
        checkedSkillTags: [],
        checkedSkillScopes: ['waza', 'sugo', 'kotowaza'],
        checkedTraitTags: [],
        checkedTraitScopes: ['t1', 't2', 'blessing'],
        relAxis: 'OR',
        relGroup: 'OR',
        relEvent: 'OR',
        relQuest: 'OR',
        relGimmick: 'OR',
        relAcq: 'OR',
        relAttr: 'OR',
        subAttrToggle: 'OR',
        relSpecies: 'OR',
        relRarity: 'OR',
        relSkillTags: 'OR',
        relTraitTags: 'OR',
        relChar: 'AND',
        leaderConditions: []
    }, overrides);
}

function runSearchAnalyticsTests() {
    const env = createSearchEngineSandbox();
    const { core, sandbox, gtagCalls, storage } = env;

    assert.ok(core && typeof core.buildSearchAnalyticsPayload === 'function', 'buildSearchAnalyticsPayload should be exported');

    // ---------------------------------------------------------
    // 1. デフォルト状態（検索条件なし）では発火しない
    // ---------------------------------------------------------
    const emptyPayload = core.buildSearchAnalyticsPayload(makeEmptyState(), { trigger: 'submit', resultCount: 3000 });
    assert.strictEqual(emptyPayload.hasSearch, false, 'Empty search state must have hasSearch=false');
    assert.strictEqual(emptyPayload.filterEvents.length, 0);
    assert.strictEqual(emptyPayload.mojiChars.length, 0);
    assert.strictEqual(emptyPayload.signature, '');

    const sentEmpty = core.sendGA4SearchEvent(null, { state: makeEmptyState(), trigger: 'submit', resultCount: 3000 });
    assert.strictEqual(sentEmpty, false, 'sendGA4SearchEvent should not emit when no filter is active');
    assert.strictEqual(gtagCalls.length, 0);

    // ---------------------------------------------------------
    // 2. 全25種 filter_key の網羅検証
    // ---------------------------------------------------------
    const fullState = makeEmptyState({
        searchMode: 'char',
        rawKeyword: '言霊祭 回復',
        includeTraitStatusResistance: true,
        rawSearchChar: 'あい、いウ ',
        rawSearchCv: '石見舞菜香',
        checkedAxises: ['axis_u', 'axis_i'],
        checkedAttrs: ['water', 'fire'],
        subAttrToggle: 'AND',
        checkedSpecies: ['god'],
        checkedAcqs: ['ガチャ'],
        checkedGroups: ['%e3%83%86%e3%82%b9%e3%83%88%e7%b5%84'],
        checkedEvents: ['%e8%a8%80%e9%9c%8a%e7%a5%ad'],
        checkedQuests: ['%e9%99%8d%e8%87%a8A'],
        checkedGimmicks: ['shield', 'toge'],
        checkedRarities: ['special'],
        checkedPriorities: ['2', '1'],
        checkedSkillScopes: ['sugo'],
        checkedSkillTags: ['type_atk_buff', 'type_heal'],
        checkedTraitScopes: ['blessing', 't1'],
        checkedTraitTags: ['trait_damage_correction_killer', 'trait_other_combo_plus_1'],
        relAttr: 'AND',
        relGimmick: 'AND',
        leaderConditions: [{
            isNewLeaderQuery: true,
            target: { active: true, type: 'attr', slugs: [2, 1], relation: 'AND', isAll: false },
            hp: 60,
            atk: 200,
            statuses: [{ status: 'poison', minVal: 100 }, { status: 'sleep', minVal: 0 }],
            others: [{ type: 'crit_rate', minVal: 50 }, { type: 'exp_up', minVal: 0 }],
            conditions: [
                { type: 'moji_count', targetType: '', targetSlugs: [], numVal: 4, textVal: '' },
                { type: 'chara_num', targetType: 'attr', targetSlugs: [1], numVal: 4, textVal: '' }
            ]
        }]
    });

    const fullPayload = core.buildSearchAnalyticsPayload(fullState, { trigger: 'modal_apply', resultCount: 0 });
    assert.strictEqual(fullPayload.hasSearch, true);
    assert.strictEqual(fullPayload.filterEvents.length, 25, 'All 25 filter_key items must be detected');

    const byKey = new Map(fullPayload.filterEvents.map(item => [item.filter_key, item]));
    const expectedAll25Keys = [
        'freeword', 'search_char', 'trait_status_res_kw', 'axis', 'attr', 'attr_sub_exclude',
        'species', 'acq', 'group', 'event', 'quest', 'gimmick', 'rarity', 'cv',
        'priority', 'skill_scope', 'skill_tags', 'trait_scope', 'trait_tags',
        'leader_target', 'leader_hp', 'leader_atk', 'leader_status', 'leader_other', 'leader_cond'
    ];
    expectedAll25Keys.forEach(k => {
        assert.ok(byKey.has(k), `Missing filter_key: ${k}`);
    });

    // 個別値の正規化・整形確認
    assert.strictEqual(byKey.get('freeword').filter_relation, 'AND');
    assert.strictEqual(byKey.get('freeword').filter_value_count, 2);
    assert.strictEqual(byKey.get('search_char').filter_value, 'あいう');
    assert.deepStrictEqual(Array.from(fullPayload.mojiChars), ['あ', 'い', 'う']);
    assert.strictEqual(byKey.get('group').filter_value, 'テスト組', 'URL-encoded slugs should be decoded');
    assert.strictEqual(byKey.get('event').filter_value, '言霊祭');
    assert.strictEqual(byKey.get('quest').filter_value, '降臨A');
    assert.strictEqual(byKey.get('attr').filter_value, 'fire,water');
    assert.strictEqual(byKey.get('attr').filter_relation, 'AND');
    assert.strictEqual(byKey.get('attr_sub_exclude').filter_relation, 'exclude_sub');
    assert.strictEqual(byKey.get('skill_scope').filter_value, 'sugo');
    assert.strictEqual(byKey.get('skill_tags').filter_value, 'atk_buff,heal', 'type_ prefix should be stripped');
    assert.strictEqual(byKey.get('trait_scope').filter_value, 'blessing,t1');
    assert.strictEqual(byKey.get('trait_tags').filter_value, 'damage_correction_killer,other_combo_plus_1', 'trait_ prefix should be stripped');
    assert.strictEqual(byKey.get('leader_target').filter_value, 'attr:fire,water', 'Leader attr IDs should map to slugs');
    assert.strictEqual(byKey.get('leader_hp').filter_value, '60');
    assert.strictEqual(byKey.get('leader_atk').filter_value, '200');
    assert.strictEqual(byKey.get('leader_status').filter_value, 'poison:100,sleep');
    assert.strictEqual(byKey.get('leader_other').filter_value, 'crit_rate:50,exp_up');
    assert.strictEqual(byKey.get('leader_cond').filter_value, 'chara_num,moji_count');

    // 親イベント character_search のフラット構造・集計値確認
    const sp = fullPayload.searchEventParams;
    assert.strictEqual(sp.search_trigger, 'modal_apply');
    assert.strictEqual(sp.search_mode, 'char');
    assert.strictEqual(sp.primary_category, 'multi');
    assert.strictEqual(sp.used_categories, 'bar,basic,waza,trait,leader');
    assert.strictEqual(sp.filter_count, 25);
    assert.strictEqual(sp.result_count, 0);
    assert.strictEqual(sp.is_zero_result, 'true');
    assert.strictEqual(sp.has_and_relation, 'true');
    assert.strictEqual(sp.search_term, '言霊祭 回復');
    assert.strictEqual(sp.search_char, 'あいう');
    assert.ok(!('custom_parameters' in sp), 'Nested custom_parameters must not exist');
    assert.ok(!('event_category' in sp), 'Legacy UA event_category must not exist');
    assert.ok(!('event_label' in sp), 'Legacy UA event_label must not exist');

    Object.entries(sp).forEach(([k, v]) => {
        const t = typeof v;
        assert.ok(t === 'string' || t === 'number', `Param ${k} must be primitive string/number, got ${t}`);
        if (t === 'string') {
            assert.ok(Array.from(v).length <= 100, `Param ${k} must be <= 100 chars`);
        }
    });

    // ---------------------------------------------------------
    // 3. 単一カテゴリ判定・リーダー「すべて」・スコープ全外し・100文字切り詰め
    // ---------------------------------------------------------
    const leaderOnlyPayload = core.buildSearchAnalyticsPayload(makeEmptyState({
        leaderConditions: [{
            isNewLeaderQuery: true,
            target: { active: true, type: 'attr', slugs: [1, 2, 3, 4, 5, 6, 7, 8], relation: 'AND', isAll: true },
            hp: null, atk: null, statuses: [], others: [], conditions: []
        }]
    }), { trigger: 'modal_close', resultCount: 42 });
    assert.strictEqual(leaderOnlyPayload.searchEventParams.primary_category, 'leader');
    assert.strictEqual(leaderOnlyPayload.searchEventParams.is_zero_result, 'false');
    assert.strictEqual(leaderOnlyPayload.searchEventParams.has_and_relation, 'false');
    assert.strictEqual(leaderOnlyPayload.filterEvents[0].filter_value, 'all');

    const emptyScopePayload = core.buildSearchAnalyticsPayload(makeEmptyState({
        checkedSkillScopes: [],
        checkedTraitScopes: []
    }), { trigger: 'modal_apply', resultCount: 0 });
    const scopeMap = new Map(emptyScopePayload.filterEvents.map(i => [i.filter_key, i]));
    assert.strictEqual(scopeMap.get('skill_scope').filter_value, 'empty');
    assert.strictEqual(scopeMap.get('trait_scope').filter_value, 'empty');

    const longKeyword = 'あ'.repeat(130);
    const longPayload = core.buildSearchAnalyticsPayload(makeEmptyState({ rawKeyword: longKeyword }), { trigger: 'live_input', resultCount: 1 });
    assert.strictEqual(Array.from(longPayload.searchEventParams.search_term).length, 100);
    assert.ok(longPayload.searchEventParams.search_term.endsWith('...'));
    assert.strictEqual(Array.from(longPayload.filterEvents[0].filter_value).length, 100);

    // ---------------------------------------------------------
    // 4. 送信・重複抑止・リセット後再送信
    // ---------------------------------------------------------
    gtagCalls.length = 0;
    const sampleState = makeEmptyState({
        rawSearchChar: 'あい',
        checkedAttrs: ['fire'],
        checkedGimmicks: ['shield']
    });
    const firstSent = core.sendGA4SearchEvent(null, { state: sampleState, trigger: 'live_input', resultCount: 12 });
    assert.strictEqual(firstSent, true);
    // character_search(1) + character_search_filter(3: search_char, attr, gimmick) + moji_search(2: あ, い) = 6
    assert.strictEqual(gtagCalls.length, 6, `Expected 6 gtag calls, got ${gtagCalls.length}`);
    assert.strictEqual(gtagCalls[0].eventName, 'character_search');
    assert.strictEqual(gtagCalls.filter(c => c.eventName === 'character_search_filter').length, 3);
    assert.strictEqual(gtagCalls.filter(c => c.eventName === 'moji_search').length, 2);
    assert.deepStrictEqual(
        JSON.parse(JSON.stringify(gtagCalls.filter(c => c.eventName === 'moji_search').map(c => c.params))),
        [
            { search_char: 'あ', search_trigger: 'live_input' },
            { search_char: 'い', search_trigger: 'live_input' }
        ]
    );

    // 同一条件で別トリガー（例: live_input直後にsubmit）は重複抑止
    const dupSent = core.sendGA4SearchEvent(null, { state: sampleState, trigger: 'submit', resultCount: 12 });
    assert.strictEqual(dupSent, false, 'Identical consecutive search condition must be deduplicated');
    assert.strictEqual(gtagCalls.length, 6);

    // リセット後は同一条件でも再送信される
    core.resetLastSentSearchSignature();
    const afterResetSent = core.sendGA4SearchEvent(null, { state: sampleState, trigger: 'submit', resultCount: 12 });
    assert.strictEqual(afterResetSent, true, 'After reset, identical search should be sent again');
    assert.strictEqual(gtagCalls.length, 12);

    // ---------------------------------------------------------
    // 5. ホストガード（localhostではgtag送信せず、debugモードでログ出力）
    // ---------------------------------------------------------
    const localEnv = createSearchEngineSandbox({ hostname: 'localhost', debug: true });
    localEnv.core.sendGA4SearchEvent(null, { state: sampleState, trigger: 'submit', resultCount: 5 });
    assert.strictEqual(localEnv.gtagCalls.length, 0, 'Non-production host must not invoke gtag');
    assert.strictEqual(localEnv.debugCalls.length, 6, 'Debug mode should log all 6 event payloads');

    // ---------------------------------------------------------
    // 6. ソート操作イベント（character_search_sort）
    // ---------------------------------------------------------
    gtagCalls.length = 0;
    const sortDispatched = core.sendGA4SortEvent('firepower_index', 'DESC', null);
    assert.strictEqual(sortDispatched, true);
    assert.strictEqual(gtagCalls.length, 1);
    assert.strictEqual(gtagCalls[0].eventName, 'character_search_sort');
    assert.deepStrictEqual(JSON.parse(JSON.stringify(gtagCalls[0].params)), {
        sort_key: 'firepower_index',
        sort_order: 'DESC',
        result_count: 0,
        has_active_filter: 'false'
    });
    assert.strictEqual(core.sendGA4SortEvent('__proto__', 'DESC', null), false, 'Invalid sort key must be rejected');
    assert.strictEqual(gtagCalls.length, 1);

    // ---------------------------------------------------------
    // 7. 他ページ遷移着地マーカー（sessionStorage 1回限り消費 & 期限切れ無視）
    // ---------------------------------------------------------
    const navEnv = createSearchEngineSandbox();
    const navStorage = navEnv.storage;
    const mockNavForm = {
        nodeType: 1,
        isConnected: true,
        querySelector(sel) {
            if (sel === 'input[name="s"]') return { value: 'ウタイ' };
            return null;
        },
        querySelectorAll() { return []; }
    };
    navStorage.setItem(navEnv.core.GA_PENDING_NAV_STORAGE_KEY, JSON.stringify({ source: 'submit', ts: Date.now() }));
    const consumedFirst = navEnv.core.consumePendingNavSearchAnalytics(mockNavForm);
    assert.strictEqual(consumedFirst, true, 'Valid pending nav marker should emit nav_landing');
    assert.strictEqual(navStorage.getItem(navEnv.core.GA_PENDING_NAV_STORAGE_KEY), null, 'Marker must be removed immediately after consumption');
    assert.strictEqual(navEnv.gtagCalls[0].eventName, 'character_search');
    assert.strictEqual(navEnv.gtagCalls[0].params.search_trigger, 'nav_landing');

    // 2回目（リロード想定）はマーカー無しなので発火しない
    const consumedSecond = navEnv.core.consumePendingNavSearchAnalytics(mockNavForm);
    assert.strictEqual(consumedSecond, false);

    // 期限切れマーカー（60秒前）は無視される
    navEnv.core.resetLastSentSearchSignature();
    navStorage.setItem(navEnv.core.GA_PENDING_NAV_STORAGE_KEY, JSON.stringify({ source: 'submit', ts: Date.now() - 60000 }));
    const consumedExpired = navEnv.core.consumePendingNavSearchAnalytics(mockNavForm);
    assert.strictEqual(consumedExpired, false, 'Expired nav marker must be ignored');
    assert.strictEqual(navStorage.getItem(navEnv.core.GA_PENDING_NAV_STORAGE_KEY), null);

    // ---------------------------------------------------------
    // 8. searchform.js 結合テスト（他ページ遷移マーカー保存・モーダル理由区別・旧moji_search削除確認）
    // ---------------------------------------------------------
    const sfStorage = createMemoryStorage();
    const sfListeners = [];
    const sfGtagCalls = [];
    const sfSandbox = {
        console,
        Set,
        Map,
        URL,
        URLSearchParams,
        Date,
        JSON,
        FormData: function MockFormData(form) {
            const entries = form && Array.isArray(form._entries) ? form._entries : [];
            return {
                get(key) {
                    const found = entries.find(([k]) => k === key);
                    return found ? found[1] : null;
                },
                getAll(key) {
                    return entries.filter(([k]) => k === key).map(([, v]) => v);
                },
                entries() {
                    return entries[Symbol.iterator]();
                }
            };
        },
        sessionStorage: sfStorage,
        gtag(cmd, eventName, params) {
            sfGtagCalls.push({ cmd, eventName, params });
        },
        document: {
            addEventListener(type, handler, capture) {
                sfListeners.push({ type, handler, capture: Boolean(capture) });
            },
            getElementById() { return null; },
            querySelector() { return null; },
            querySelectorAll() { return []; },
            body: { style: {}, classList: { add() {}, remove() {}, contains() { return false; } } }
        },
        window: {
            location: { hostname: 'www.kotodaman-db.com', href: '' },
            sessionStorage: sfStorage
        }
    };
    sfSandbox.window.window = sfSandbox.window;
    vm.runInNewContext(fs.readFileSync(SEARCHFORM_PATH, 'utf8'), sfSandbox, { filename: 'searchform.js' });

    // 旧 sendMojiSearchEvent が削除されていること
    assert.strictEqual(typeof sfSandbox.sendMojiSearchEvent, 'undefined', 'Legacy sendMojiSearchEvent in searchform.js should be removed');

    const submitListener = sfListeners.find(l => l.type === 'submit' && l.capture === true);
    assert.ok(submitListener, 'searchform.js should register capture submit listener');

    // 条件ありSubmitで sessionStorage にマーカーが保存される
    const filteredSfForm = {
        nodeType: 1,
        isConnected: true,
        classList: { contains: (c) => c === 'js-search-form' },
        _entries: [['post_type', 'character'], ['s', 'ウタイ']],
        querySelectorAll() { return []; }
    };
    submitListener.handler({
        target: filteredSfForm,
        preventDefault() {},
        stopImmediatePropagation() {}
    });
    assert.ok(sfStorage.getItem('koto_pending_search_analytics'), 'Filtered cross-page submit should save nav marker');
    assert.strictEqual(sfSandbox.window.location.href, '/?post_type=character&s=%E3%82%A6%E3%82%BF%E3%82%A4');

    // 条件なしSubmitではマーカーが残らない（削除される）
    const emptySfForm = {
        nodeType: 1,
        isConnected: true,
        classList: { contains: (c) => c === 'js-search-form' },
        _entries: [['post_type', 'character']],
        querySelectorAll() { return []; }
    };
    submitListener.handler({
        target: emptySfForm,
        preventDefault() {},
        stopImmediatePropagation() {}
    });
    assert.strictEqual(sfStorage.getItem('koto_pending_search_analytics'), null, 'Empty cross-page submit must clear nav marker');
    assert.strictEqual(sfGtagCalls.length, 0, 'searchform.js must not call gtag directly');

    // ---------------------------------------------------------
    // 9. 文字検索・ギミック検索の一致ハイライト判定 & DOM適用
    // ---------------------------------------------------------
    const emptyHlCtx = core.buildSearchHighlightContext(makeEmptyState());
    assert.strictEqual(emptyHlCtx.hasAnyHighlight, false, 'Empty search state should not highlight anything');

    const hlCtx = core.buildSearchHighlightContext(makeEmptyState({
        rawSearchChar: 'あいウ',
        checkedGimmicks: ['shield'],
        rawKeyword: 'トゲ 回復'
    }));
    assert.strictEqual(hlCtx.hasCharHighlight, true);
    assert.strictEqual(hlCtx.hasGimmickHighlight, true);
    assert.strictEqual(hlCtx.hasAnyHighlight, true);

    assert.strictEqual(core.isCharHighlighted('あ', hlCtx), true);
    assert.strictEqual(core.isCharHighlighted('う', hlCtx), true, 'Katakana query ウ should highlight hiragana う');
    assert.strictEqual(core.isCharHighlighted('ウ', hlCtx), true);
    assert.strictEqual(core.isCharHighlighted('か', hlCtx), false);

    assert.strictEqual(core.isGimmickHighlighted('shield', 'シールドブレイカー', hlCtx), true, 'Checked gimmick slug should match');
    assert.strictEqual(core.isGimmickHighlighted('toge', 'トゲガード', hlCtx), true, 'Freeword matching gimmick JP name should highlight');
    assert.strictEqual(core.isGimmickHighlighted('change', 'チェンジガード', hlCtx), false, 'Non-matching gimmick must not highlight');

    const makeClassList = () => {
        const classes = new Set();
        return {
            add(c) { classes.add(c); },
            contains(c) { return classes.has(c); }
        };
    };
    const charElMatch = { dataset: { value: 'う' }, classList: makeClassList() };
    const charElMiss = { dataset: { value: 'か' }, classList: makeClassList() };
    const badgeMatchSlug = { textContent: 'シールドブレイカー', classList: makeClassList() };
    const badgeMatchKw = { textContent: 'トゲガード', classList: makeClassList() };
    const badgeMiss = { textContent: 'チェンジガード', classList: makeClassList() };
    const gimmickLink1 = { dataset: { value: 'shield' }, textContent: 'シールドブレイカー', classList: makeClassList(), querySelector: () => badgeMatchSlug };
    const gimmickLink2 = { dataset: { value: 'toge' }, textContent: 'トゲガード', classList: makeClassList(), querySelector: () => badgeMatchKw };
    const gimmickLink3 = { dataset: { value: 'change' }, textContent: 'チェンジガード', classList: makeClassList(), querySelector: () => badgeMiss };
    const mockRow = {
        querySelectorAll(sel) {
            if (sel === '.td-moji .char-link-item') return [charElMatch, charElMiss];
            if (sel === '.td-gimmick .js-quick-filter') return [gimmickLink1, gimmickLink2, gimmickLink3];
            return [];
        }
    };
    core.applySearchHighlightsToRows([mockRow], hlCtx);
    assert.strictEqual(charElMatch.classList.contains('is-search-match'), true);
    assert.strictEqual(charElMiss.classList.contains('is-search-match'), false);
    assert.strictEqual(badgeMatchSlug.classList.contains('is-search-match'), true);
    assert.strictEqual(badgeMatchKw.classList.contains('is-search-match'), true);
    assert.strictEqual(badgeMiss.classList.contains('is-search-match'), false);

    // ---------------------------------------------------------
    // 10. 表示列利用状況のGA4計測（character_search_column_toggle / character_search_column_state）
    // ---------------------------------------------------------
    const colEnv = createSearchEngineSandbox();
    const colCore = colEnv.core;

    const showOk = colCore.sendGA4ColumnToggleEvent({
        columnKey: 'power',
        columnCategory: 'status',
        action: 'show',
        isDefaultVisible: false,
        visibleColumnCount: 6
    });
    assert.strictEqual(showOk, true);
    assert.strictEqual(colEnv.gtagCalls.length, 1);
    assert.strictEqual(colEnv.gtagCalls[0].eventName, 'character_search_column_toggle');
    assert.deepStrictEqual(JSON.parse(JSON.stringify(colEnv.gtagCalls[0].params)), {
        column_key: 'power',
        column_category: 'status',
        column_action: 'show',
        is_default_visible: 'false',
        visible_column_count: 6
    });

    const resetOk = colCore.sendGA4ColumnToggleEvent({
        columnKey: 'all',
        columnCategory: 'all',
        action: 'reset',
        isDefaultVisible: true,
        visibleColumnCount: 5
    });
    assert.strictEqual(resetOk, true);
    assert.strictEqual(colEnv.gtagCalls[1].params.column_action, 'reset');

    assert.strictEqual(colCore.sendGA4ColumnToggleEvent({ columnKey: 'power', action: 'invalid' }), false);
    assert.strictEqual(colCore.sendGA4ColumnToggleEvent({ columnKey: '', action: 'show' }), false);

    // 継続定着列（デフォルトと異なる列のみ1セッション1回）
    colEnv.gtagCalls.length = 0;
    const stateEntries = [
        { columnKey: 'moji', columnCategory: 'basic', isVisible: true, isDefaultVisible: true }, // 変更なし
        { columnKey: 'power', columnCategory: 'status', isVisible: true, isDefaultVisible: false }, // retained_show
        { columnKey: 'date', columnCategory: 'basic', isVisible: false, isDefaultVisible: true } // retained_hide
    ];
    const emittedStateCount = colCore.sendGA4ColumnStateEvents(stateEntries);
    assert.strictEqual(emittedStateCount, 2, 'Only customized columns should emit character_search_column_state');
    assert.strictEqual(colEnv.gtagCalls.length, 2);
    assert.strictEqual(colEnv.gtagCalls[0].eventName, 'character_search_column_state');
    assert.deepStrictEqual(JSON.parse(JSON.stringify(colEnv.gtagCalls[0].params)), {
        column_key: 'power',
        column_category: 'status',
        column_action: 'retained_show',
        is_default_visible: 'false',
        visible_column_count: 2
    });
    assert.deepStrictEqual(JSON.parse(JSON.stringify(colEnv.gtagCalls[1].params)), {
        column_key: 'date',
        column_category: 'basic',
        column_action: 'retained_hide',
        is_default_visible: 'true',
        visible_column_count: 2
    });

    // 同セッションでの2回目呼び出しは重複抑止される
    const emittedSecond = colCore.sendGA4ColumnStateEvents(stateEntries);
    assert.strictEqual(emittedSecond, 0, 'Column state events must be emitted at most once per session');
    assert.strictEqual(colEnv.gtagCalls.length, 2);

    console.log('[PASS] All GA4 search analytics, highlight, and column tracking assertions passed!');
}

if (require.main === module) {
    runSearchAnalyticsTests();
}

module.exports = { runSearchAnalyticsTests };
