#!/usr/bin/env node
/**
 * コトダマンDB フロントエンド検索エンジン（search-engine.js）回帰・性能・セキュリティテスト
 * 実行: node lib/character-search/test-search-engine.js
 */
'use strict';

const fs = require('fs');
const path = require('path');
const vm = require('vm');
const assert = require('assert');
const { performance } = require('perf_hooks');

const DIR = __dirname;
const ENGINE_MODULES_PATH = path.join(DIR, 'engine', 'modules.json');
const ENGINE_MODULE_FILES = JSON.parse(fs.readFileSync(ENGINE_MODULES_PATH, 'utf8'));
const JSON_PATH = path.join(DIR, 'all_characters_search.json');

if (!fs.existsSync(JSON_PATH)) {
    console.error(`[ERROR] 検索JSONが見つかりません: ${JSON_PATH}`);
    process.exit(1);
}

const rawCharacters = JSON.parse(fs.readFileSync(JSON_PATH, 'utf8'));
console.log(`Loaded ${rawCharacters.length} characters from all_characters_search.json`);

// 実データに含まれるイベント・グループ・クエストからテスト用日本語マップを構築
const testEventMap = {
    '%e8%a8%80%e9%9c%8a%e7%a5%ad': '言霊祭',
    '%e7%a5%9e%e8%a8%97%e3%81%ae%e3%82%b3%e3%83%88%e3%81%ae%e9%88%b4%e4%ba%a4%e6%8f%9b%e6%89%80': '神託のコトの鈴交換所',
    'test-encoded%20event': 'テストイベント＆限定'
};
const testGroupMap = {};
const testQuestMap = {};

// searchform.js と同じ LEADER_CONSTANTS
const LEADER_CONSTANTS = {
    ALL_ATTR_IDS: [1, 2, 3, 4, 5, 6, 7, 8],
    ATTR_SLUG_TO_ID: {
        fire: 1, water: 2, wood: 3, light: 4,
        dark: 5, void: 6, heaven: 7, rainbow: 8
    },
    SPECIES_SLUG_TO_ID: {
        god: 1, demon: 2, hero: 3, dragon: 4,
        beast: 5, spirit: 6, artifact: 7, yokai: 8
    },
    BUFF_TYPE_MAP: {
        hp: { ty: 'fixed', stat: 'hp', matchBy: 'vals_key', ignoreTarget: false },
        atk: { ty: 'fixed', stat: 'atk', matchBy: 'vals_key', ignoreTarget: false },
        status_resistance: { ty: 'fixed', stat: null, matchBy: 'vals_key', ignoreTarget: false },
        crit_rate: { ty: 'fixed', stat: 'crit_rate', matchBy: 'vals_key', ignoreTarget: false },
        crit_damage: { ty: 'fixed', stat: 'crit_damage', matchBy: 'vals_key', ignoreTarget: false },
        damage_reduction: { ty: 'fixed', stat: 'mitigation', matchBy: 'vals_key', ignoreTarget: false },
        exp_up: { ty: 'exp_up', stat: 'exp', matchBy: 'ty', ignoreTarget: true },
        over_healing: { ty: 'over_healing', stat: 'over_heal', matchBy: 'ty', ignoreTarget: false },
        converged: { ty: 'converged', stat: 'converged', matchBy: 'ty', ignoreTarget: false },
        corruption: { ty: 'corruption', stat: 'corruption_rate', matchBy: 'ty_or_vals', ignoreTarget: false },
        over_attack: { ty: 'over_attack', stat: 'over_atk', matchBy: 'ty', ignoreTarget: false },
        random_crit: { ty: 'random_crit', stat: 'rand_crit', matchBy: 'ty', ignoreTarget: false },
        damage_cut: { ty: 'damage_cut', stat: 'corruption_rate', matchBy: 'ty', ignoreTarget: false },
        combo_buff: { ty: 'combo_buff', stat: null, matchBy: 'ty', ignoreTarget: false },
        reflection: { ty: 'reflection', stat: null, matchBy: 'ty', ignoreTarget: false }
    }
};

// 軽量サンドボックスで search-engine.js を読み込む
const sandbox = {
    console,
    Intl,
    Set,
    WeakSet,
    Map,
    URL,
    URLSearchParams,
    encodeURIComponent,
    decodeURIComponent,
    setTimeout,
    clearTimeout,
    KOTO_EVENT_MAP: testEventMap,
    KOTO_GROUP_MAP: testGroupMap,
    KOTO_SUITABLE_QUEST_MAP: testQuestMap,
    document: {
        addEventListener() {},
        getElementById() { return null; },
        querySelector() { return null; },
        querySelectorAll() { return []; },
        body: { classList: { contains() { return false; } } }
    },
    window: {
        location: { hostname: 'localhost', origin: 'https://www.kotodaman-db.com', pathname: '/', search: '', href: 'https://www.kotodaman-db.com/' },
        history: { replaceState() {} },
        addEventListener() {},
        KOTO_EVENT_MAP: testEventMap,
        KOTO_GROUP_MAP: testGroupMap,
        KOTO_SUITABLE_QUEST_MAP: testQuestMap,
        LEADER_CONSTANTS
    }
};
sandbox.window.window = sandbox.window;
sandbox.self = sandbox.window;

for (const relPath of ENGINE_MODULE_FILES) {
    const absPath = path.join(DIR, relPath);
    vm.runInNewContext(fs.readFileSync(absPath, 'utf8'), sandbox, { filename: relPath });
}
const core = sandbox.window.KotoSearchCore;
assert.ok(core, 'window.KotoSearchCore should be exported');

// =========================================================
// リファレンス実装（最適化前の従来ロジック）
// =========================================================
const ATTR_MAP_REF = {
    1: 'fire', 2: 'water', 3: 'wood', 4: 'light',
    5: 'dark', 6: 'void', 7: 'heaven', 8: 'rainbow'
};
const SPECIES_MAP_REF = {
    1: 'god', 2: 'demon', 3: 'hero', 4: 'dragon',
    5: 'beast', 6: 'spirit', 7: 'artifact', 8: 'yokai'
};

function refFullyDecode(str) {
    let prev = String(str || '');
    try {
        let decoded = decodeURIComponent(prev);
        while (decoded !== prev) {
            prev = decoded;
            decoded = decodeURIComponent(prev);
        }
    } catch (e) {}
    return prev;
}

function refNormalizeForSearch(v) {
    try {
        const value = String(v || '').normalize('NFKC').toLowerCase().trim();
        if (value === '&' || value === '＆') return value;
        return value.replace(/[&＆]/g, '');
    } catch (e) {
        const value = String(v || '').toLowerCase().trim();
        if (value === '&' || value === '＆') return value;
        return value.replace(/[&＆]/g, '');
    }
}

function refSafeIncludes(array, searchElement) {
    if (!array || !Array.isArray(array)) return false;
    const decodedSearch = refFullyDecode(searchElement);
    const normSearch = refNormalizeForSearch(decodedSearch);
    const rawSearch = String(searchElement || '').toLowerCase().trim();

    return array.some(item => {
        const decodedItem = refFullyDecode(item);
        const normItem = refNormalizeForSearch(decodedItem);
        const rawItem = String(item || '').toLowerCase().trim();
        return normItem === normSearch || rawItem === rawSearch;
    });
}

function refCountMatchedValues(searchValues, charValues) {
    const safeSearchValues = Array.isArray(searchValues) ? searchValues : (searchValues ? [searchValues] : []);
    const safeCharValues = Array.isArray(charValues) ? charValues : (charValues ? [charValues] : []);
    const uniqueSearchValues = Array.from(new Set(safeSearchValues.filter(v => v !== null && v !== undefined && String(v).trim() !== '')));
    if (uniqueSearchValues.length === 0 || safeCharValues.length === 0) return 0;
    return uniqueSearchValues.reduce((count, sv) => count + (refSafeIncludes(safeCharValues, sv) ? 1 : 0), 0);
}

function refCheckRelationCondition(checkedValues, charValues, relation) {
    if (checkedValues.length === 0) return true;
    const safeCharValues = Array.isArray(charValues) ? charValues : (charValues ? [charValues] : []);
    if (relation === 'AND') {
        return checkedValues.every(val => refSafeIncludes(safeCharValues, val));
    }
    return checkedValues.some(val => refSafeIncludes(safeCharValues, val));
}

function refNormalizeTraitTagValue(value) {
    const normalizedValue = String(value || '').trim();
    if (!normalizedValue) return '';
    if (normalizedValue === 'give_trait') return normalizedValue;
    return normalizedValue.replace(/^trait_/, '');
}

function refFilterAndSort(characters, state, sortKey = 'name_ruby', sortOrder = 'ASC') {
    const keyword = refNormalizeForSearch(state.rawKeyword);
    const keywordTerms = keyword ? keyword.split(/\s+/u).filter(Boolean) : [];
    const searchChar = refNormalizeForSearch(state.rawSearchChar);
    const searchCv = refNormalizeForSearch(state.rawSearchCv);
    const hasCharSearch = Boolean(searchChar);
    const hasGimmickSearch = state.checkedGimmicks.length > 0;

    const charCounts = new Map();
    const gimmickCounts = new Map();

    const hits = characters.filter(char => {
        if (state.checkedAttrs.length > 0) {
            const mainSlug = ATTR_MAP_REF[char.attr] || '';
            const subSlugs = (char.sub_attrs || []).map(a => ATTR_MAP_REF[a] || '');
            if (state.subAttrToggle === 'OR') {
                if (!refCheckRelationCondition(state.checkedAttrs, [mainSlug, ...subSlugs], state.relAttr)) return false;
            } else {
                if (!refCheckRelationCondition(state.checkedAttrs, [mainSlug], state.relAttr)) return false;
            }
        }

        const charAllEvents = [
            ...(char.events || []),
            ...(char['sub-event'] || char.sub_event || []),
            ...(char.gerilla_root || char.guerilla_root || [])
        ];

        if (keywordTerms.length > 0) {
            const eventNamesJp = charAllEvents.map(slug => {
                const decoded = refFullyDecode(slug);
                return testEventMap[slug] || testEventMap[decoded] || decoded;
            });
            const keywordTargets = [
                char.name,
                char.name_ruby,
                ...eventNamesJp,
                ...(Array.isArray(char.group_jp) ? char.group_jp : []),
                ...(Array.isArray(char.gimmick_jp) ? char.gimmick_jp : []),
                ...(Array.isArray(char.trait1_jp) ? char.trait1_jp : []),
                ...(Array.isArray(char.trait2_jp) ? char.trait2_jp : []),
                ...(Array.isArray(char.blessing_jp) ? char.blessing_jp : []),
                ...(Array.isArray(char.leader_status_resistance_jp) ? char.leader_status_resistance_jp : []),
                ...(state.includeTraitStatusResistance && Array.isArray(char.trait_status_resistance_jp) ? char.trait_status_resistance_jp : [])
            ];

            const hasKeywordMatch = keywordTerms.every(term => {
                const normTerm = refNormalizeForSearch(term);
                const rawTerm = String(term || '').normalize('NFKC').toLowerCase().trim();
                return keywordTargets.some(value => {
                    const normValue = refNormalizeForSearch(value);
                    if (normValue.includes(normTerm)) return true;
                    if ((rawTerm === '&' || rawTerm === '＆') && String(value || '').normalize('NFKC').toLowerCase().trim().includes(rawTerm)) {
                        return true;
                    }
                    return false;
                });
            });
            if (!hasKeywordMatch) return false;
        }

        if (searchCv) {
            if (!char.cv || !refNormalizeForSearch(char.cv).includes(searchCv)) return false;
        }

        if (searchChar) {
            const targetChars = Array.from(new Set(searchChar)).filter(c => c.trim() !== '' && c !== ',' && c !== '、');
            if (targetChars.length > 0) {
                const charVals = char.chars ? char.chars.map(c => c.val) : [];
                const matchedCount = refCountMatchedValues(targetChars, charVals);
                charCounts.set(char.id, matchedCount);
                if (matchedCount === 0) return false;
            }
        }

        if (!refCheckRelationCondition(state.checkedSpecies, SPECIES_MAP_REF[char.spe] || '', state.relSpecies)) return false;
        if (!refCheckRelationCondition(state.checkedRarities, char.rar_t, state.relRarity)) return false;
        if (!refCheckRelationCondition(state.checkedGroups, char.group_en, state.relGroup)) return false;
        if (!refCheckRelationCondition(state.checkedEvents, charAllEvents, state.relEvent)) return false;
        if (!refCheckRelationCondition(state.checkedQuests, char.quests, state.relQuest)) return false;
        if (!refCheckRelationCondition(state.checkedGimmicks, char.gimmick_en, state.relGimmick)) return false;
        if (state.checkedGimmicks.length > 0) {
            gimmickCounts.set(char.id, refCountMatchedValues(state.checkedGimmicks, char.gimmick_en));
        }
        if (!refCheckRelationCondition(state.checkedAcqs, char.acq, state.relAcq)) return false;
        if (!refCheckRelationCondition(state.checkedAxises, char.axis, state.relAxis)) return false;

        if (state.checkedPriorities.length > 0) {
            const priStr = char.pri ? String(char.pri) : '';
            if (!state.checkedPriorities.includes(priStr)) return false;
        }

        if (state.checkedSkillTags.length > 0) {
            if (state.checkedSkillScopes.length === 0) return false;
            const checkSkill = tag => {
                const s = ` ${tag} `;
                return (state.checkedSkillScopes.includes('waza') && char.waza_t && char.waza_t.includes(s)) ||
                    (state.checkedSkillScopes.includes('sugo') && char.sugo_t && char.sugo_t.includes(s)) ||
                    (state.checkedSkillScopes.includes('kotowaza') && char.koto_t && char.koto_t.includes(s));
            };
            const ok = state.relSkillTags === 'AND' ? state.checkedSkillTags.every(checkSkill) : state.checkedSkillTags.some(checkSkill);
            if (!ok) return false;
        }

        if (state.checkedTraitTags.length > 0) {
            if (state.checkedTraitScopes.length === 0) return false;
            const checkTrait = tag => {
                const nt = refNormalizeTraitTagValue(tag);
                if (!nt) return false;
                return (state.checkedTraitScopes.includes('t1') && refSafeIncludes(char.trait1_en, nt)) ||
                    (state.checkedTraitScopes.includes('t2') && refSafeIncludes(char.trait2_en, nt)) ||
                    (state.checkedTraitScopes.includes('blessing') && refSafeIncludes(char.blessing_en, nt));
            };
            const ok = state.relTraitTags === 'AND' ? state.checkedTraitTags.every(checkTrait) : state.checkedTraitTags.some(checkTrait);
            if (!ok) return false;
        }

        if (state.leaderConditions.length > 0) {
            if (!char.leader || char.leader.length === 0) return false;
            const ok = state.leaderConditions.some(cond => char.leader.some(ldr => core.matchLeaderEffect(ldr, cond)));
            if (!ok) return false;
        }

        return true;
    });

    const getRefSortValue = (c, k) => {
        switch (k) {
            case 'buff_board': return c.bd_buff && c.bd_buff.length > 5 ? Number(c.bd_buff) : 0;
            case 'buff_hand': return c.hnd_buff && c.hnd_buff.length > 5 ? Number(c.hnd_buff) : 0;
            case 'debuff': return c.debuf && c.debuf.length > 5 ? Number(c.debuf) : 0;
            case 'firepower_index': return Number(c.firepower_index) || 0;
            case 'healingpower_index': return Number(c.healingpower_index) || 0;
            default: return c[k];
        }
    };

    hits.sort((a, b) => {
        if (hasCharSearch) {
            const sA = charCounts.get(a.id) || 0;
            const sB = charCounts.get(b.id) || 0;
            if (sA !== sB) return sB - sA;
        }
        if (hasGimmickSearch) {
            const sA = gimmickCounts.get(a.id) || 0;
            const sB = gimmickCounts.get(b.id) || 0;
            if (sA !== sB) return sB - sA;
        }
        let valA = getRefSortValue(a, sortKey);
        let valB = getRefSortValue(b, sortKey);
        if (valA === undefined || valA === null) valA = '';
        if (valB === undefined || valB === null) valB = '';
        let diff = 0;
        if (typeof valA === 'number' && typeof valB === 'number') {
            diff = sortOrder === 'ASC' ? valA - valB : valB - valA;
        } else {
            diff = String(valA).localeCompare(String(valB), 'ja');
            if (sortOrder === 'DESC') diff = -diff;
        }
        if (diff === 0) {
            if (sortKey === 'name_ruby') {
                const dA = String(a.date || '');
                const dB = String(b.date || '');
                if (dA < dB) return 1;
                if (dA > dB) return -1;
                return 0;
            }
            return String(a.name_ruby || '').localeCompare(String(b.name_ruby || ''), 'ja');
        }
        return diff;
    });

    return { hits, charCounts, gimmickCounts };
}

function makeState(overrides = {}) {
    return {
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
        leaderConditions: [],
        ...overrides
    };
}

// テスト用合成キャラを1件追加（&検索・二重エンコードイベント・個別状態異常耐性の検証用）
const testDataset = rawCharacters.map(c => JSON.parse(JSON.stringify(c)));
testDataset.push({
    id: '999901',
    thumb_url: 'https://www.kotodaman-db.com/wp-content/uploads/2025/12/sample.png',
    name: 'テスト・アルファ＆ベータ',
    name_ruby: 'てすとあるふぁあんどべーた',
    chars: [{ val: 'て', attr: 1, unlock: 'def' }, { val: '＆', attr: 2, unlock: 'scopy' }],
    attr: 1,
    sub_attrs: [2],
    spe: 1,
    group_en: ['test-group'],
    group_jp: ['テストＧ＆Ｐ'],
    events: ['test-encoded%2520event'],
    'sub-event': [],
    gerilla_root: [],
    quests: ['test-quest'],
    rar_t: ['6'],
    date: '2026-01-01',
    cv: 'テスト声優',
    acq: 'ガチャ',
    hp99: 1000, atk99: 500, hp120: 2000, atk120: 800,
    pri: 2,
    bd_buff: [0, 0, 0, 0, 0, 0],
    hnd_buff: [0, 0, 0, 0, 0, 0],
    debuf: [0, 0, 0, 0, 0, 0],
    firepower_index: 99999,
    healingpower_index: 0,
    gimmick_en: ['wall', 'shield'],
    gimmick_jp: ['ウォールブレイカー', 'シールドブレイカー'],
    trait_status_resistance_en: ['poison'],
    trait_status_resistance_jp: ['毒耐性'],
    leader_status_resistance_en: [],
    leader_status_resistance_jp: [],
    leader: [],
    ls_hp: 100,
    ls_atk: 200,
    axis: ['axis_i'],
    waza_t: ' type_attack_single ',
    sugo_t: ' type_atk_buff ',
    koto_t: '',
    trait1_en: ['damage_correction_oneself', 'give_trait'],
    trait1_jp: ['自身の威力UP'],
    trait2_en: [],
    trait2_jp: [],
    blessing_en: ['status_up_atk'],
    blessing_jp: ['ATKUP']
});

// =========================================================
// 1. プリインデックス実行
// =========================================================
const refDataset = testDataset.map(c => JSON.parse(JSON.stringify(c)));
const tPre0 = performance.now();
core.prepareSearchIndex(testDataset, { eventMap: testEventMap });
const preIndexMs = performance.now() - tPre0;

// =========================================================
// 2. 等価性テストケース
// =========================================================
const cases = [
    { name: '空条件（全件 + name_ruby ASC）', state: makeState(), sortKey: 'name_ruby', sortOrder: 'ASC' },
    { name: '全件 name_ruby DESC', state: makeState(), sortKey: 'name_ruby', sortOrder: 'DESC' },
    { name: '全件 hp120 DESC（第2ソート name_ruby ASC）', state: makeState(), sortKey: 'hp120', sortOrder: 'DESC' },
    { name: '全件 firepower_index DESC', state: makeState(), sortKey: 'firepower_index', sortOrder: 'DESC' },
    { name: '全件 date DESC', state: makeState(), sortKey: 'date', sortOrder: 'DESC' },
    { name: 'フリーワード単一「あ」', state: makeState({ rawKeyword: 'あ' }) },
    { name: 'フリーワード「しん」', state: makeState({ rawKeyword: 'しん' }) },
    { name: 'フリーワード複数AND「言霊祭 攻撃」', state: makeState({ rawKeyword: '言霊祭 攻撃' }) },
    { name: 'フリーワード「ウォール」', state: makeState({ rawKeyword: 'ウォール' }) },
    { name: 'フリーワード全角半角正規化「gp」', state: makeState({ rawKeyword: 'ＧＰ' }) },
    { name: 'フリーワード「&」単体検索', state: makeState({ rawKeyword: '&' }) },
    { name: 'フリーワード「＆」単体検索', state: makeState({ rawKeyword: '＆' }) },
    { name: 'フリーワード 個別特性耐性OFF「毒耐性」', state: makeState({ rawKeyword: '毒耐性', includeTraitStatusResistance: false }) },
    { name: 'フリーワード 個別特性耐性ON「毒耐性」', state: makeState({ rawKeyword: '毒耐性', includeTraitStatusResistance: true }) },
    { name: '使用可能文字「い」', state: makeState({ rawSearchChar: 'い' }) },
    { name: '使用可能文字「あいう」', state: makeState({ rawSearchChar: 'あいう' }) },
    { name: '使用可能文字「あいうえお」', state: makeState({ rawSearchChar: 'あいうえお' }) },
    { name: '使用可能文字 区切り文字混在「あ,い、あ う」', state: makeState({ rawSearchChar: 'あ,い、あ う' }) },
    { name: '使用可能文字 該当なし「ゐ」', state: makeState({ rawSearchChar: 'ゐ' }) },
    { name: '属性 火+水 OR（副属性含む）', state: makeState({ checkedAttrs: ['fire', 'water'], relAttr: 'OR', subAttrToggle: 'OR' }) },
    { name: '属性 水 OR（副属性含まない）', state: makeState({ checkedAttrs: ['water'], relAttr: 'OR', subAttrToggle: 'AND' }) },
    { name: '属性 火+水 AND（副属性含む）', state: makeState({ checkedAttrs: ['fire', 'water'], relAttr: 'AND', subAttrToggle: 'OR' }) },
    { name: '種族 神/魔 OR', state: makeState({ checkedSpecies: ['god', 'demon'], relSpecies: 'OR' }) },
    { name: 'イベント 言霊祭', state: makeState({ checkedEvents: ['%e8%a8%80%e9%9c%8a%e7%a5%ad'] }) },
    { name: 'イベント 二重エンコードテスト', state: makeState({ checkedEvents: ['test-encoded event'] }) },
    { name: 'ギミック wall+shield OR（一致数ランキング）', state: makeState({ checkedGimmicks: ['wall', 'shield'], relGimmick: 'OR' }) },
    { name: 'ギミック wall+shield AND', state: makeState({ checkedGimmicks: ['wall', 'shield'], relGimmick: 'AND' }) },
    { name: '文字軸 axis_i', state: makeState({ checkedAxises: ['axis_i'] }) },
    { name: '入手方法 ガチャ', state: makeState({ checkedAcqs: ['ガチャ'] }) },
    { name: '行動順 2', state: makeState({ checkedPriorities: ['2'] }) },
    { name: 'CV部分一致「すみれ」', state: makeState({ rawSearchCv: 'すみれ' }) },
    { name: 'わざタグ（waza/sugoのみ）AND', state: makeState({ checkedSkillTags: ['type_attack_single', 'type_atk_buff'], checkedSkillScopes: ['waza', 'sugo'], relSkillTags: 'AND' }) },
    { name: 'わざタグ スコープ空', state: makeState({ checkedSkillTags: ['type_attack_single'], checkedSkillScopes: [] }) },
    { name: 'とくせいタグ trait_プレフィックス＆give_trait', state: makeState({ checkedTraitTags: ['trait_damage_correction_oneself', 'give_trait'], relTraitTags: 'AND' }) },
    { name: 'とくせいタグ 祝福スコープのみ', state: makeState({ checkedTraitTags: ['trait_status_up_atk'], checkedTraitScopes: ['blessing'] }) },
    {
        name: 'リーダー検索 HP UP >= 100 (attr: fire)',
        state: makeState({
            leaderConditions: [{
                buffType: 'fixed', buffStat: 'hp', buffValue: 100, perUnit: false,
                target: { type: 'attr', slugs: [1] },
                raw: { type: 'hp', statusResistance: '' }
            }]
        })
    },
    {
        name: 'リーダー検索 状態異常耐性(全体) all',
        state: makeState({
            leaderConditions: [{
                buffType: 'fixed', buffStat: null, buffValue: 0, perUnit: false,
                target: { type: 'all', slugs: [] },
                raw: { type: 'status_resistance', statusResistance: '' }
            }]
        })
    }
];

let passed = 0;
for (const tc of cases) {
    const sortKey = tc.sortKey || 'name_ruby';
    const sortOrder = tc.sortOrder || 'ASC';

    const refRes = refFilterAndSort(refDataset, tc.state, sortKey, sortOrder);

    sandbox.window._shouldRankByCharMatch = Boolean(core.normalizeForSearch(tc.state.rawSearchChar));
    sandbox.window._shouldRankByGimmickMatch = tc.state.checkedGimmicks.length > 0;
    const newHits = core.filterCharacterList(testDataset, tc.state);
    core.sortCharacters(newHits, sortKey, sortOrder);

    const refIds = refRes.hits.map(c => String(c.id));
    const newIds = newHits.map(c => String(c.id));

    assert.deepStrictEqual(newIds, refIds, `[MISMATCH] ${tc.name}: IDs or sort order differ`);

    if (tc.state.rawSearchChar && Array.from(new Set(core.normalizeForSearch(tc.state.rawSearchChar))).some(c => c.trim() !== '' && c !== ',' && c !== '、')) {
        for (const c of newHits) {
            assert.strictEqual(c._charMatchCount, refRes.charCounts.get(c.id), `[MISMATCH] ${tc.name}: _charMatchCount for id=${c.id}`);
        }
    }
    if (tc.state.checkedGimmicks.length > 0) {
        for (const c of newHits) {
            assert.strictEqual(c._gimmickMatchCount, refRes.gimmickCounts.get(c.id), `[MISMATCH] ${tc.name}: _gimmickMatchCount for id=${c.id}`);
        }
    }

    // buildRenderItems 整合性確認
    const renderItems = core.buildRenderItems(newHits, {
        activeCharMatchKey: sandbox.window._shouldRankByCharMatch ? 'char' : null,
        shouldRankByGimmick: sandbox.window._shouldRankByGimmickMatch
    });
    const renderedCharItems = renderItems.filter(it => it.type === 'char');
    assert.strictEqual(renderedCharItems.length, newHits.length, `[MISMATCH] ${tc.name}: buildRenderItems char count`);

    passed++;
}

// =========================================================
// 3. セキュリティ & HTMLキャッシュテスト
// =========================================================
const xssChar = {
    id: '888"><script>alert(1)</script>',
    thumb_url: 'javascript:alert(1)',
    name: '<img src=x onerror=alert(1)>・悪意キャラ',
    name_ruby: 'あくい"><script>alert(2)</script>',
    chars: [{ val: '<b onmouseover=alert(3)>あ</b>', attr: 1, unlock: 'def' }],
    attr: 1,
    sub_attrs: [],
    spe: 1,
    group_en: ['g"><svg onload=alert(4)>'],
    group_jp: ['<b>グループ</b>'],
    events: ['ev" onclick="alert(5)'],
    quests: ['q<script>'],
    gimmick_en: ['w"'],
    gimmick_jp: ['<script>gimmick</script>'],
    cv: '"><img src=x onerror=alert(6)>',
    acq: '<u>ガチャ</u>',
    date: '2026"><script>',
    rar: 6,
    rar_d: '<script>evil</script>',
    hp99: 100, atk99: 100, hp120: 200, atk120: 200,
    ls_hp: '50"<script>', ls_atk: '50',
    bd_buff: [0, 0, 0, 0, 0, 0], hnd_buff: [0, 0, 0, 0, 0, 0], debuf: [0, 0, 0, 0, 0, 0],
    firepower_index: 100, healingpower_index: 0,
    axis: ['<script>axis</script>']
};
const xssHtml = core.createCharacterRowHtml(xssChar, { bypassCache: true });
assert.ok(!xssHtml.includes('<script'), 'XSS: raw <script> tag must be escaped');
assert.ok(!xssHtml.includes('<img'), 'XSS: raw <img> tag must be escaped');
assert.ok(!xssHtml.includes('<svg'), 'XSS: raw <svg> tag must be escaped');
assert.ok(!xssHtml.includes('<b>'), 'XSS: raw <b> tag must be escaped');
assert.ok(!xssHtml.includes('<u>'), 'XSS: raw <u> tag must be escaped');
assert.ok(!xssHtml.includes('javascript:alert'), 'XSS: javascript: URL must be blocked');
assert.ok(!xssHtml.includes('" onclick='), 'XSS: raw onclick attribute must be escaped');
assert.ok(!xssHtml.includes('" onerror='), 'XSS: raw onerror attribute must be escaped');
assert.ok(!xssHtml.includes('" onmouseover='), 'XSS: raw onmouseover attribute must be escaped');
assert.ok(xssHtml.includes('&lt;script&gt;'), 'XSS: escaped &lt;script&gt; text should be preserved safely');

assert.strictEqual(core.sanitizeThumbUrl('https://www.kotodaman-db.com/a.png'), 'https://www.kotodaman-db.com/a.png');
assert.strictEqual(core.sanitizeThumbUrl('/wp-content/uploads/a.png'), '/wp-content/uploads/a.png');
assert.strictEqual(core.sanitizeThumbUrl('//evil.example/a.png'), '');
assert.strictEqual(core.sanitizeThumbUrl('javascript:alert(1)'), '');
assert.strictEqual(core.sanitizeThumbUrl('data:text/html,<script>alert(1)</script>'), '');

assert.strictEqual(core.ALLOWED_SORT_KEYS.has('hp120'), true);
assert.strictEqual(core.ALLOWED_SORT_KEYS.has('rarity'), true);
assert.strictEqual(core.ALLOWED_SORT_KEYS.has('__proto__'), false);
assert.strictEqual(core.ALLOWED_SORT_KEYS.has('constructor'), false);

// レアリティ表記・HTML出力・ソートテスト
assert.strictEqual(core.formatRarityLabel({ rar: 6, rar_d: 'special' }), 'スペシャル（★６）');
assert.strictEqual(core.formatRarityLabel({ rar: 6, rar_d: 'legend' }), 'レジェンド（★６）');
assert.strictEqual(core.formatRarityLabel({ rar: 6, rar_d: 'grand' }), 'グランド（★６）');
assert.strictEqual(core.formatRarityLabel({ rar: 6, rar_d: 'dream' }), 'ドリーム（★６）');
assert.strictEqual(core.formatRarityLabel({ rar: 6, rar_d: 'miracle' }), 'ミラクル（★６）');
assert.strictEqual(core.formatRarityLabel({ rar: 6, rar_d: 'none' }), '★６');
assert.strictEqual(core.formatRarityLabel({ rar: 4, rar_d: 'none' }), '★４');
assert.strictEqual(core.formatRarityLabel({ rar: 3, rar_d: '' }), '★３');
assert.strictEqual(core.formatRarityLabel({ rar: 0, rar_d: 'none' }), '');

const specialRowHtml = core.createCharacterRowHtml({ id: '9991', name: 'テストスペシャル', rar: 6, rar_d: 'special' }, { bypassCache: true });
assert.ok(specialRowHtml.includes('<td class="td-rarity col-rarity"><a href="#" class="js-quick-filter" data-name="tx_rarity[]" data-value="special">スペシャル（★６）</a></td>'));
const normalStar4RowHtml = core.createCharacterRowHtml({ id: '9992', name: 'テスト★4', rar: 4, rar_d: 'none' }, { bypassCache: true });
assert.ok(normalStar4RowHtml.includes('<td class="td-rarity col-rarity"><a href="#" class="js-quick-filter" data-name="tx_rarity[]" data-value="4">★４</a></td>'));

const raritySortedDesc = core.sortCharacters([
    { id: '1', name_ruby: 'あ', rar: 4, rar_d: 'none' },
    { id: '2', name_ruby: 'い', rar: 6, rar_d: 'none' },
    { id: '3', name_ruby: 'う', rar: 6, rar_d: 'special' },
    { id: '4', name_ruby: 'え', rar: 6, rar_d: 'grand' },
    { id: '5', name_ruby: 'お', rar: 5, rar_d: 'none' }
], 'rarity', 'DESC').map(c => c.id);
assert.deepStrictEqual(raritySortedDesc, ['4', '3', '2', '5', '1']);

// キャッシュ・lazy画像チェック
const sampleChar = testDataset[0];
sampleChar._rowHtml = null;
const firstHtml = core.createCharacterRowHtml(sampleChar);
const secondHtml = core.createCharacterRowHtml(sampleChar);
assert.strictEqual(firstHtml, secondHtml, 'Row HTML cache should return identical string');
if (sampleChar.thumb_url) {
    assert.ok(firstHtml.includes('loading="lazy"'), 'Thumb img should include loading="lazy"');
    assert.ok(firstHtml.includes('decoding="async"'), 'Thumb img should include decoding="async"');
}

// =========================================================
// 3b. 新リーダー検索仕様テスト
// =========================================================
const leaderTestChars = [
    {
        id: 'L1',
        name: '火水AND＋状態異常テスト',
        name_ruby: 'えるいち',
        leader: [
            {
                ty: 'fixed',
                cond: [[{ ty: 'combo', vals: [6], tgts: [] }]],
                lm_wave: 0,
                per_unit: false,
                effs: [
                    { tgts: [{ ty: 'attr', slgs: [1, 2] }], vals: { hp: 150, atk: 250, crit_rate: 20 } },
                    { tgts: [{ ty: 'all', slgs: '' }], vals: { sleep: 80 } }
                ],
                oth_val: 0
            }
        ]
    },
    {
        id: 'L2',
        name: '火のみ＋allクリティカル＋exp_up',
        name_ruby: 'えるに',
        leader: [
            {
                ty: 'fixed',
                cond: [[{ ty: 'chara_num', vals: [], tgts: [{ ty: 'attr', slgs: [1], ttl: false, num: 4 }] }]],
                lm_wave: 0,
                per_unit: false,
                effs: [
                    { tgts: [{ ty: 'attr', slgs: [1] }], vals: { hp: 100, atk: 200 } },
                    { tgts: [{ ty: 'all', slgs: '' }], vals: { crit_rate: 30, burn: 100 } }
                ],
                oth_val: 0
            },
            {
                ty: 'exp_up',
                cond: [],
                lm_wave: 0,
                per_unit: false,
                effs: [],
                oth_val: 100
            }
        ]
    },
    {
        id: 'L3',
        name: '全属性AND（8属性＋all）＋同時攻撃テスト',
        name_ruby: 'えるさん',
        leader: [
            {
                ty: 'fixed',
                cond: [[{ ty: 'cooperate', vals: [], tgts: [{ ty: 'species', slgs: [1] }] }]],
                lm_wave: 0,
                per_unit: false,
                effs: [
                    { tgts: [{ ty: 'attr', slgs: [1, 2, 3, 4, 5, 6, 7, 8] }], vals: { hp: 120, atk: 300 } },
                    { tgts: [{ ty: 'all', slgs: '' }, { ty: 'attr', slgs: [3] }], vals: { poison: 50 } }
                ],
                oth_val: 0
            }
        ]
    }
];
core.prepareSearchIndex(leaderTestChars, { eventMap: testEventMap });

// 1) 未入力項目（target.active === false）は対象で絞らない
assert.deepStrictEqual(
    core.filterCharacterList(leaderTestChars, makeState({
        leaderConditions: [{
            isNewLeaderQuery: true,
            target: { active: false, type: 'attr', slugs: [], relation: 'OR', isAll: false },
            hp: 120, atk: null, statuses: [], others: [], conditions: []
        }]
    })).map(c => c.id),
    ['L1', 'L3'],
    'NewLeader: inactive target should not filter by target'
);

// 2) 状態異常の % 未入力・0入力（minVal=0）は >0 でヒット、100入力は >=100 でヒット
assert.deepStrictEqual(
    core.filterCharacterList(leaderTestChars, makeState({
        leaderConditions: [{
            isNewLeaderQuery: true,
            target: { active: false, type: 'attr', slugs: [], relation: 'OR', isAll: false },
            hp: null, atk: null, statuses: [{ status: 'sleep', minVal: 0 }], others: [], conditions: []
        }]
    })).map(c => c.id),
    ['L1'],
    'NewLeader: status with minVal=0 (empty or 0 input) should match characters with >0 resistance'
);
assert.deepStrictEqual(
    core.filterCharacterList(leaderTestChars, makeState({
        leaderConditions: [{
            isNewLeaderQuery: true,
            target: { active: false, type: 'attr', slugs: [], relation: 'OR', isAll: false },
            hp: null, atk: null, statuses: [{ status: 'sleep', minVal: 100 }], others: [], conditions: []
        }]
    })).map(c => c.id),
    [],
    'NewLeader: status with minVal=100 should exclude 80%'
);

// 3) 状態異常は target=火(1) のとき all対象も許容するが、その他効果(crit_rate)は指定対象のみ
assert.deepStrictEqual(
    core.filterCharacterList(leaderTestChars, makeState({
        leaderConditions: [{
            isNewLeaderQuery: true,
            target: { active: true, type: 'attr', slugs: [1], relation: 'OR', isAll: false },
            hp: null, atk: null, statuses: [{ status: 'burn', minVal: 0 }], others: [], conditions: []
        }]
    })).map(c => c.id),
    ['L2'],
    'NewLeader: status resistance allows all fallback when specific target is selected'
);
assert.deepStrictEqual(
    core.filterCharacterList(leaderTestChars, makeState({
        leaderConditions: [{
            isNewLeaderQuery: true,
            target: { active: true, type: 'attr', slugs: [1], relation: 'OR', isAll: false },
            hp: null, atk: null, statuses: [], others: [{ type: 'crit_rate', minVal: 20 }], conditions: []
        }]
    })).map(c => c.id),
    ['L1'],
    'NewLeader: other effects (crit_rate) must only match specified target (not all fallback)'
);

// 4) exp_up は対象をとらない（対象に火や種族が指定されていても対象不問でヒット）
assert.deepStrictEqual(
    core.filterCharacterList(leaderTestChars, makeState({
        leaderConditions: [{
            isNewLeaderQuery: true,
            target: { active: true, type: 'species', slugs: [8], relation: 'OR', isAll: false },
            hp: null, atk: null, statuses: [], others: [{ type: 'exp_up', minVal: 100 }], conditions: []
        }]
    })).map(c => c.id),
    ['L2'],
    'NewLeader: exp_up must ignore target selection'
);

// 5) 対象「all」は全属性ANDと同じ扱い
assert.deepStrictEqual(
    core.filterCharacterList(leaderTestChars, makeState({
        leaderConditions: [{
            isNewLeaderQuery: true,
            target: { active: true, type: 'attr', slugs: [1, 2, 3, 4, 5, 6, 7, 8], relation: 'AND', isAll: true },
            hp: 100, atk: null, statuses: [], others: [], conditions: []
        }]
    })).map(c => c.id),
    ['L3'],
    'NewLeader: target=all behaves like all 8 attributes selected with AND'
);

// 6) 対象の OR / AND 切り替え
assert.deepStrictEqual(
    core.filterCharacterList(leaderTestChars, makeState({
        leaderConditions: [{
            isNewLeaderQuery: true,
            target: { active: true, type: 'attr', slugs: [1, 2], relation: 'OR', isAll: false },
            hp: 100, atk: null, statuses: [], others: [], conditions: []
        }]
    })).map(c => c.id),
    ['L1', 'L2', 'L3'],
    'NewLeader: target OR should match any selected attr'
);
assert.deepStrictEqual(
    core.filterCharacterList(leaderTestChars, makeState({
        leaderConditions: [{
            isNewLeaderQuery: true,
            target: { active: true, type: 'attr', slugs: [1, 2], relation: 'AND', isAll: false },
            hp: 100, atk: null, statuses: [], others: [], conditions: []
        }]
    })).map(c => c.id),
    ['L1', 'L3'],
    'NewLeader: target AND should require all selected attrs to receive the effect'
);

// 7) 実データでの per_unit ×12（1564 キュウセイ: HP300, ATK360, remodel240） & exp_up（4275 ムオン: 140）
assert.ok(
    core.filterCharacterList(testDataset, makeState({
        leaderConditions: [{
            isNewLeaderQuery: true,
            target: { active: false, type: 'attr', slugs: [], relation: 'OR', isAll: false },
            hp: 300, atk: 360, statuses: [{ status: 'remodel', minVal: 200 }], others: [], conditions: []
        }]
    })).some(c => String(c.id) === '1564'),
    'NewLeader: per_unit x12 values should match real character 1564'
);
assert.ok(
    core.filterCharacterList(testDataset, makeState({
        leaderConditions: [{
            isNewLeaderQuery: true,
            target: { active: true, type: 'attr', slugs: [1], relation: 'OR', isAll: false },
            hp: null, atk: null, statuses: [], others: [{ type: 'exp_up', minVal: 140 }], conditions: []
        }]
    })).some(c => String(c.id) === '4275'),
    'NewLeader: exp_up with target active should still match real character 4275'
);

// 8) 追加条件（<= 比較、タイプのみ選択時、同時攻撃対象）
assert.deepStrictEqual(
    core.filterCharacterList(leaderTestChars, makeState({
        leaderConditions: [{
            isNewLeaderQuery: true,
            target: { active: false, type: 'attr', slugs: [], relation: 'OR', isAll: false },
            hp: null, atk: null, statuses: [], others: [],
            conditions: [{ type: 'combo', targetType: '', targetSlugs: [], numVal: 10, textVal: '' }]
        }]
    })).map(c => c.id),
    ['L1'],
    'NewLeader: combo condition <= 10 should match 6-combo character'
);
assert.deepStrictEqual(
    core.filterCharacterList(leaderTestChars, makeState({
        leaderConditions: [{
            isNewLeaderQuery: true,
            target: { active: false, type: 'attr', slugs: [], relation: 'OR', isAll: false },
            hp: null, atk: null, statuses: [], others: [],
            conditions: [{ type: 'combo', targetType: '', targetSlugs: [], numVal: 5, textVal: '' }]
        }]
    })).map(c => c.id),
    [],
    'NewLeader: combo condition <= 5 should exclude 6-combo character'
);
assert.deepStrictEqual(
    core.filterCharacterList(leaderTestChars, makeState({
        leaderConditions: [{
            isNewLeaderQuery: true,
            target: { active: false, type: 'attr', slugs: [], relation: 'OR', isAll: false },
            hp: null, atk: null, statuses: [], others: [],
            conditions: [{ type: 'chara_num', targetType: 'attr', targetSlugs: [1], numVal: 4, textVal: '' }]
        }]
    })).map(c => c.id),
    ['L2'],
    'NewLeader: chara_num condition with target and num <= 4 should match L2'
);
assert.deepStrictEqual(
    core.filterCharacterList(leaderTestChars, makeState({
        leaderConditions: [{
            isNewLeaderQuery: true,
            target: { active: false, type: 'attr', slugs: [], relation: 'OR', isAll: false },
            hp: null, atk: null, statuses: [], others: [],
            conditions: [{ type: 'cooperate', targetType: '', targetSlugs: [], numVal: null, textVal: '' }]
        }]
    })).map(c => c.id),
    ['L3'],
    'NewLeader: cooperate type-only condition should match L3'
);

// 9) 状態異常100以上丸め・編成条件（属性少なくとも1マッチ、属性検索時は種族条件無視、種族検索時は種族条件一致）
const condStatusTestChars = [
    {
        id: 'CS_ATTR_FIRE',
        name: '火編成炎上耐性100',
        name_ruby: 'かへんせい',
        leader: [{
            ty: 'fixed',
            cond: [[{ ty: 'chara_num', vals: [], tgts: [{ ty: 'attr', slgs: [1], ttl: true, num: 8 }] }]],
            effs: [{ tgts: [{ ty: 'all', slgs: '' }], vals: { burn: 100 } }]
        }]
    },
    {
        id: 'CS_ATTR_DARK',
        name: '闇編成炎上耐性100',
        name_ruby: 'やみへんせい',
        leader: [{
            ty: 'fixed',
            cond: [[{ ty: 'chara_num', vals: [], tgts: [{ ty: 'attr', slgs: [5], ttl: true, num: 8 }] }]],
            effs: [{ tgts: [{ ty: 'all', slgs: '' }], vals: { burn: 100 } }]
        }]
    },
    {
        id: 'CS_SPECIES_ONLY',
        name: '物種族編成炎上耐性100',
        name_ruby: 'ぶつしゅぞく',
        leader: [{
            ty: 'fixed',
            cond: [[{ ty: 'chara_num', vals: [], tgts: [{ ty: 'species', slgs: [7], ttl: false, num: 6 }] }]],
            effs: [{ tgts: [{ ty: 'all', slgs: '' }], vals: { burn: 100 } }]
        }]
    },
    {
        id: 'CS_BOTH_FIRE_GOD',
        name: '火＋神編成炎上耐性100',
        name_ruby: 'ひかみへんせい',
        leader: [{
            ty: 'fixed',
            cond: [[{ ty: 'chara_num', vals: [], tgts: [{ ty: 'attr', slgs: [1], ttl: false, num: 10 }, { ty: 'species', slgs: [1], ttl: false, num: 4 }] }]],
            effs: [{ tgts: [{ ty: 'all', slgs: '' }], vals: { burn: 100 } }]
        }]
    },
    {
        id: 'CS_NO_COND',
        name: '無条件全体炎上耐性100',
        name_ruby: 'むじょうけん',
        leader: [{
            ty: 'fixed',
            cond: [],
            effs: [{ tgts: [{ ty: 'all', slgs: '' }], vals: { burn: 100 } }]
        }]
    }
];
core.prepareSearchIndex(condStatusTestChars, { eventMap: testEventMap });

// 9a) 状態異常 100 以上（例: 150）の入力は内部で 100 として扱う
assert.deepStrictEqual(
    core.filterCharacterList(condStatusTestChars, makeState({
        leaderConditions: [{
            isNewLeaderQuery: true,
            target: { active: false, type: 'attr', slugs: [], relation: 'AND', isAll: false },
            hp: null, atk: null, statuses: [{ status: 'burn', minVal: 150 }], others: [], conditions: []
        }]
    })).map(c => c.id),
    ['CS_ATTR_FIRE', 'CS_ATTR_DARK', 'CS_SPECIES_ONLY', 'CS_BOTH_FIRE_GOD', 'CS_NO_COND'],
    'NewLeader: status minVal >= 100 should clamp internally to 100'
);

// 9b) 属性検索（火 AND 水）: 属性条件は少なくとも1属性マッチが必要、種族条件は無視される
assert.deepStrictEqual(
    core.filterCharacterList(condStatusTestChars, makeState({
        leaderConditions: [{
            isNewLeaderQuery: true,
            target: { active: true, type: 'attr', slugs: [1, 2], relation: 'AND', isAll: false },
            hp: null, atk: null, statuses: [{ status: 'burn', minVal: 100 }], others: [], conditions: []
        }]
    })).map(c => c.id),
    ['CS_ATTR_FIRE', 'CS_SPECIES_ONLY', 'CS_BOTH_FIRE_GOD', 'CS_NO_COND'],
    'NewLeader: attr search requires >=1 matching attr cond and ignores species cond'
);

// 9c) 属性検索（光）: 属性条件を持たない種族条件・無条件のみヒットし、火/闇条件は除外される
assert.deepStrictEqual(
    core.filterCharacterList(condStatusTestChars, makeState({
        leaderConditions: [{
            isNewLeaderQuery: true,
            target: { active: true, type: 'attr', slugs: [4], relation: 'AND', isAll: false },
            hp: null, atk: null, statuses: [{ status: 'burn', minVal: 100 }], others: [], conditions: []
        }]
    })).map(c => c.id),
    ['CS_SPECIES_ONLY', 'CS_NO_COND'],
    'NewLeader: attr=light should exclude fire/dark conds while allowing species-only and unconditioned all'
);

// 9d) 種族検索（物）: 物条件・属性のみ条件・無条件がヒットし、神条件は除外される
assert.deepStrictEqual(
    core.filterCharacterList(condStatusTestChars, makeState({
        leaderConditions: [{
            isNewLeaderQuery: true,
            target: { active: true, type: 'species', slugs: [7], relation: 'AND', isAll: false },
            hp: null, atk: null, statuses: [{ status: 'burn', minVal: 100 }], others: [], conditions: []
        }]
    })).map(c => c.id),
    ['CS_ATTR_FIRE', 'CS_ATTR_DARK', 'CS_SPECIES_ONLY', 'CS_NO_COND'],
    'NewLeader: species search should match matching species cond and ignore attr-only cond'
);

// 10) リーダーとくせいサマリー列（formatLeaderSummaryHtml & td出力 & その他効果除外 & XSS対策）
const summarySample = {
    id: 'LS1',
    name: 'サマリーテスト',
    leader: [
        {
            ty: 'fixed',
            effs: [
                {
                    tgts: [{ ty: 'attr', slgs: [4] }, { ty: 'species', slgs: [5] }],
                    vals: { atk: 100, poison: 100, crit_rate: 50, mitigation: 20 }
                }
            ]
        },
        {
            ty: 'exp_up',
            effs: [],
            oth_val: 100
        },
        {
            ty: 'damage_cut',
            effs: [{ tgts: [{ ty: 'species', slgs: [1] }], vals: { corruption_rate: 1500 } }]
        }
    ]
};
const summaryHtml = core.formatLeaderSummaryHtml(summarySample);
assert.ok(summaryHtml.includes('光・獣'), 'Leader summary should include target 光・獣');
assert.ok(summaryHtml.includes('ATK100 毒100'), 'Leader summary should include ATK100 毒100');
assert.ok(!summaryHtml.includes('50') && !summaryHtml.includes('20') && !summaryHtml.includes('1500'), 'Leader summary should ignore other effects');

const onlyOtherChar = {
    id: 'LS2',
    name: 'その他のみ',
    leader: [
        { ty: 'exp_up', effs: [], oth_val: 140 },
        { ty: 'fixed', effs: [{ tgts: [{ ty: 'attr', slgs: [1] }], vals: { crit_rate: 30 } }] }
    ]
};
assert.strictEqual(core.formatLeaderSummaryHtml(onlyOtherChar), '<span class="text-muted">-</span>', 'Leader summary should return muted dash when only other effects exist');

const xssSummaryChar = {
    id: 'LS3',
    name: 'XSSサマリー',
    leader: [
        { ty: 'fixed', effs: [{ tgts: [{ ty: 'group', slgs: ['<script>alert(1)</script>'] }], vals: { hp: 100 } }] }
    ]
};
const xssSummaryHtml = core.formatLeaderSummaryHtml(xssSummaryChar);
assert.ok(!xssSummaryHtml.includes('<script>'), 'Leader summary must escape HTML in group names');
assert.ok(xssSummaryHtml.includes('&lt;script&gt;alert(1)&lt;/script&gt;'), 'Leader summary should safely escape group name');

const summaryRowHtml = core.createCharacterRowHtml(summarySample, { bypassCache: true });
assert.ok(summaryRowHtml.includes('<td class="td-ls-summary col-ls-summary">'), 'Row HTML should render td-ls-summary col-ls-summary');
assert.ok(summaryRowHtml.indexOf('col-ls-atk') < summaryRowHtml.indexOf('col-ls-summary'), 'col-ls-summary should be placed after col-ls-atk');

console.log('[PASS] All new leader search specification assertions passed!');

// =========================================================
// 3c. URLパラメータ構築・短縮・複数フォーム・トグル競合回避テスト
// =========================================================
class MockFormData {
    constructor(form) {
        this._entries = Array.isArray(form?._entries) ? form._entries.slice() : [];
    }
    entries() { return this._entries[Symbol.iterator](); }
    get(key) {
        const hit = this._entries.find(([k]) => k === key);
        return hit ? hit[1] : null;
    }
    getAll(key) {
        return this._entries.filter(([k]) => k === key).map(([, v]) => v);
    }
}

function createMockForm(entries, toggles = [], extraRows = {}) {
    return {
        nodeType: 1,
        isConnected: true,
        _entries: entries,
        querySelectorAll(selector) {
            if (selector === 'input.ios-toggle-checkbox[name]') return toggles;
            if (selector === '.js-leader-cond-item') return extraRows.condItems || [];
            if (selector === '.js-leader-status-row') return extraRows.statusRows || [];
            if (selector === '.js-leader-other-row') return extraRows.otherRows || [];
            return [];
        }
    };
}

sandbox.FormData = MockFormData;

// 1) デフォルト値短縮（全チェックscope・デフォルトOR/ANDトグル・未選択リーダー対象を除外）
const defaultOnlyForm = createMockForm(
    [
        ['post_type', 'character'],
        ['s', ''],
        ['search_char', ''],
        ['search_char_relation', 'AND'],
        ['tx_attr_relation', 'OR'],
        ['tx_attr_sub', 'OR'],
        ['string_match_target', 'OR'],
        ['scope_skill[]', 'waza'],
        ['scope_skill[]', 'sugo'],
        ['scope_skill[]', 'kotowaza'],
        ['scope_trait[]', 't1'],
        ['scope_trait[]', 't2'],
        ['scope_trait[]', 'blessing'],
        ['leader_target_type', 'attribute']
    ],
    [
        { name: 'search_char_relation', checked: true },
        { name: 'tx_attr_relation', checked: false },
        { name: 'tx_attr_sub', checked: false },
        { name: 'string_match_target', checked: false }
    ]
);
const defaultParams = core.buildSearchParams(defaultOnlyForm);
assert.strictEqual(defaultParams.toString(), '', 'Default-only form should shorten query to empty string for /character/');

// 2) フリーワード・詳細フィルター・非デフォルトトグル・部分scopeの反映
const filteredForm = createMockForm(
    [
        ['s', 'ウタイ'],
        ['tx_attr[]', 'fire'],
        ['tx_attr[]', 'water'],
        ['tx_attr_relation', 'OR'], // hiddenが誤って残っていてもcheckbox=true(AND)を正とする
        ['tx_attr_relation', 'AND'],
        ['scope_skill[]', 'sugo'],
        ['scope_trait[]', 't1'],
        ['scope_trait[]', 't2'],
        ['scope_trait[]', 'blessing']
    ],
    [
        { name: 'tx_attr_relation', checked: true },
        { name: 'search_char_relation', checked: true }
    ]
);
const filteredParams = core.buildSearchParams(filteredForm);
assert.strictEqual(filteredParams.has('post_type'), false, 'post_type should be omitted in /character/ URLs');
assert.strictEqual(filteredParams.get('s'), 'ウタイ');
assert.strictEqual(filteredParams.get('attr'), 'fire,water');
assert.strictEqual(filteredParams.get('attr_rel'), 'AND');
assert.strictEqual(filteredParams.get('skill_scope'), 'sugo');
assert.strictEqual(filteredParams.has('trait_scope'), false, 'Default full scope_trait[] should be omitted');
assert.strictEqual(filteredParams.has('char_rel'), false, 'Default AND search_char_relation should be omitted');
assert.strictEqual(
    filteredParams.toString(),
    's=%E3%82%A6%E3%82%BF%E3%82%A4&attr=fire,water&skill_scope=sugo&attr_rel=AND',
    'buildSearchParams.toString() should keep literal commas for list values'
);

// 3) トグルOFF戻し時にhiddenの古い値が残っていてもcheckbox=false(OR)が優先されURLから除外される
const toggledBackForm = createMockForm(
    [
        ['tx_attr[]', 'fire'],
        ['tx_attr_relation', 'AND'] // 万一hiddenの値がANDのままでもcheckbox=falseならOR扱い
    ],
    [
        { name: 'tx_attr_relation', checked: false }
    ]
);
const toggledBackParams = core.buildSearchParams(toggledBackForm);
assert.strictEqual(toggledBackParams.has('attr_rel'), false, 'Unchecked toggle should evaluate as default OR and be omitted');

// 4) 複数フォーム存在時にアクティブフォーム（2個目）を優先解決する
const firstForm = createMockForm([['s', '']]);
const secondForm = createMockForm([['s', 'ツラミ'], ['tx_attr[]', 'light']]);
sandbox.document.getElementById = (id) => (id === 'searchform' ? firstForm : null);
sandbox.window.getActiveSearchForm = () => secondForm;
assert.strictEqual(core.resolveActiveSearchForm(), secondForm, 'resolveActiveSearchForm should prioritize active second form');
const activeParams = core.buildSearchParams();
assert.strictEqual(activeParams.get('s'), 'ツラミ', 'buildSearchParams should read from active form');
assert.strictEqual(activeParams.get('attr'), 'light');
sandbox.window.getActiveSearchForm = undefined;
sandbox.document.getElementById = () => null;

// 5) searchform.js の buildKotoSearchParams との等価性・submit捕捉・search-engine.js ハンドラ確認
const SEARCHFORM_PATH = path.join(DIR, 'searchform.js');
const searchformDocListeners = [];
const searchformSandbox = {
    console,
    Set,
    Map,
    URLSearchParams,
    FormData: MockFormData,
    setTimeout,
    clearTimeout,
    document: {
        addEventListener(type, handler, useCapture) {
            searchformDocListeners.push({ type, handler, useCapture: Boolean(useCapture) });
        },
        getElementById() { return null; },
        querySelector() { return null; },
        querySelectorAll() { return []; },
        body: { classList: { add() {}, remove() {}, contains() { return false; } }, style: {} }
    },
    window: { location: { hostname: 'localhost', href: '' } }
};
searchformSandbox.window.window = searchformSandbox.window;
vm.runInNewContext(fs.readFileSync(SEARCHFORM_PATH, 'utf8'), searchformSandbox, { filename: 'searchform.js' });
assert.strictEqual(
    searchformSandbox.window.buildKotoSearchParams(defaultOnlyForm).toString(),
    defaultParams.toString(),
    'searchform.js buildKotoSearchParams should match search-engine.js for default-only form'
);
assert.strictEqual(
    searchformSandbox.window.buildKotoSearchParams(filteredForm).toString(),
    filteredParams.toString(),
    'searchform.js buildKotoSearchParams should match search-engine.js for filtered form'
);

const submitCaptureEntry = searchformDocListeners.find(
    (entry) => entry.type === 'submit' && entry.useCapture === true
);
assert.ok(submitCaptureEntry, 'searchform.js should register a capture-phase document submit listener');

// 5-0) searchform.js: リーダー対象デフォルトAND・100以上丸め・100ボタン押下動作
const leaderDefaultAndForm = createMockForm(
    [
        ['leader_target_type', 'attribute'],
        ['leader_target_attr[]', 'fire'],
        ['leader_target_relation', 'AND']
    ],
    [{ name: 'leader_target_relation', checked: true }]
);
assert.strictEqual(
    searchformSandbox.window.buildKotoSearchParams(leaderDefaultAndForm).toString(),
    'l_attr=fire',
    'leader_target_relation=AND and redundant leader_target_type should be omitted'
);
const leaderOrForm = createMockForm(
    [
        ['leader_target_type', 'attribute'],
        ['leader_target_attr[]', 'fire'],
        ['leader_target_relation', 'OR']
    ],
    [{ name: 'leader_target_relation', checked: false }]
);
assert.strictEqual(
    searchformSandbox.window.buildKotoSearchParams(leaderOrForm).toString(),
    'l_attr=fire&l_rel=OR',
    'leader_target_relation=OR should be preserved as l_rel=OR'
);

const mockStatusInput = { value: '150' };
const mockStatusRow = {
    querySelector(sel) {
        if (sel === 'select[name="leader_status_type[]"]') return { value: 'burn' };
        if (sel === 'input[name="leader_status_val[]"]') return mockStatusInput;
        return null;
    }
};
const mockLeaderForm = {
    nodeType: 1,
    isConnected: true,
    querySelector(sel) {
        if (sel === '.js-leader-main-box') {
            return {
                querySelector(subSel) {
                    if (subSel === 'select[name="leader_target_type"]') return { value: 'attribute' };
                    if (subSel === 'input[type="checkbox"][name="leader_target_relation"]') return null;
                    return null;
                },
                querySelectorAll(subSel) {
                    if (subSel === '.js-leader-status-row') return [mockStatusRow];
                    return [];
                }
            };
        }
        return null;
    }
};
const collectedLeader = searchformSandbox.window.collectLeaderSearchConditions(mockLeaderForm);
assert.strictEqual(collectedLeader.length, 1);
assert.strictEqual(collectedLeader[0].target.relation, 'AND', 'collectLeaderSearchConditions should default target relation to AND');
assert.strictEqual(collectedLeader[0].statuses[0].minVal, 100, 'collectLeaderSearchConditions should clamp status minVal >= 100 to 100');

const domLoadedEntry = searchformDocListeners.find((entry) => entry.type === 'DOMContentLoaded');
assert.ok(domLoadedEntry, 'searchform.js should register DOMContentLoaded listener');
domLoadedEntry.handler();
const clickEntry = searchformDocListeners.find((entry) => entry.type === 'click');
assert.ok(clickEntry, 'searchform.js should register click delegation listener');
let filterRequestedBy100Btn = false;
searchformSandbox.window.requestFilterCharacters = () => { filterRequestedBy100Btn = true; };
mockStatusInput.value = '';
clickEntry.handler({
    target: {
        closest(sel) {
            if (sel === '.js-leader-status-100-btn') {
                return {
                    closest(parentSel) {
                        if (parentSel === '.js-search-form') return mockLeaderForm;
                        if (parentSel === '.js-leader-status-row') return mockStatusRow;
                        return null;
                    }
                };
            }
            return null;
        }
    }
});
assert.strictEqual(mockStatusInput.value, '100', 'Clicking 100 button should set leader_status_val[] to 100');
assert.strictEqual(filterRequestedBy100Btn, true, 'Clicking 100 button should trigger filter request');
searchformSandbox.window.requestFilterCharacters = undefined;

// 5-0b) searchform.js: 条件クリアボタン（performReset）でフリーワード/文字切り替えと入力欄表示が整合すること
{
    const resetDocListeners = [];
    const makeClassList = (initial = []) => {
        const set = new Set(initial);
        return {
            add(c) { set.add(c); },
            remove(c) { set.delete(c); },
            toggle(c, force) {
                if (force === undefined) {
                    if (set.has(c)) { set.delete(c); return false; }
                    set.add(c); return true;
                }
                if (force) set.add(c); else set.delete(c);
                return Boolean(force);
            },
            contains(c) { return set.has(c); }
        };
    };
    const freewordEl = { type: 'text', name: 's', value: '', style: { display: 'none' } };
    const mojiEl = { type: 'text', name: 'search_char', value: 'あ', style: { display: 'block' } };
    const labelOff = { classList: makeClassList([]) };
    const labelOn = { classList: makeClassList(['active']) };
    const hiddenEl = { type: 'hidden', name: 'string_match_target', value: 'OR', disabled: true };
    const toggleWrapper = {
        querySelectorAll(sel) { return sel === '.ios-toggle-label-text' ? [labelOff, labelOn] : []; },
        querySelector(sel) { return sel === 'input[type="hidden"]' ? hiddenEl : null; }
    };
    const toggleEl = {
        type: 'checkbox',
        name: 'string_match_target',
        checked: true,
        indeterminate: false,
        classList: makeClassList(['ios-toggle-checkbox']),
        closest(sel) { return sel === '.ios-toggle-wrapper' ? toggleWrapper : null; },
        addEventListener() {}
    };
    const resetForm = {
        nodeType: 1,
        isConnected: true,
        addEventListener() {},
        querySelectorAll(sel) {
            if (sel === 'input[type="text"], input[type="number"]') return [freewordEl, mojiEl];
            if (sel === 'input[type="checkbox"]') return [toggleEl];
            if (sel === 'input[name="string_match_target"][type="checkbox"]') return [toggleEl];
            if (sel === '.js-freeword-search') return [freewordEl];
            if (sel === '.js-search-char-input') return [mojiEl];
            return [];
        },
        querySelector() { return null; }
    };
    let resetClickHandler = null;
    const resetBtn = {
        closest(sel) { return sel === '.js-search-form' ? resetForm : null; },
        addEventListener(type, fn) { if (type === 'click') resetClickHandler = fn; }
    };
    const resetSandbox = {
        console, Set, Map, URLSearchParams, FormData: MockFormData, setTimeout, clearTimeout,
        document: {
            addEventListener(type, handler) { resetDocListeners.push({ type, handler }); },
            getElementById() { return null; },
            querySelector() { return null; },
            querySelectorAll(sel) {
                if (sel === '.js-reset-search-btn, .js-modal-reset-search-btn') return [resetBtn];
                if (sel === '.js-search-form') return [resetForm];
                return [];
            },
            body: { classList: makeClassList(), style: {} }
        },
        window: { location: { hostname: 'localhost', href: '' } }
    };
    resetSandbox.window.window = resetSandbox.window;
    vm.runInNewContext(fs.readFileSync(SEARCHFORM_PATH, 'utf8'), resetSandbox, { filename: 'searchform.js' });
    const resetDomLoaded = resetDocListeners.find(entry => entry.type === 'DOMContentLoaded');
    assert.ok(resetDomLoaded);
    resetDomLoaded.handler();
    assert.strictEqual(freewordEl.style.display, 'none', 'Initially in moji mode, freeword input should be hidden');
    assert.strictEqual(mojiEl.style.display, 'block', 'Initially in moji mode, moji input should be visible');
    assert.ok(resetClickHandler, 'Reset button should register click handler');

    resetClickHandler({ currentTarget: resetBtn });
    assert.strictEqual(toggleEl.checked, false, 'performReset should reset string_match_target to unchecked (freeword)');
    assert.strictEqual(hiddenEl.disabled, false, 'performReset should re-enable hidden OR input');
    assert.strictEqual(labelOff.classList.contains('active'), true, 'performReset should activate freeword label');
    assert.strictEqual(labelOn.classList.contains('active'), false, 'performReset should deactivate moji label');
    assert.strictEqual(freewordEl.value, '');
    assert.strictEqual(mojiEl.value, '');
    assert.strictEqual(freewordEl.style.display, 'block', 'performReset should switch visible input back to freeword');
    assert.strictEqual(mojiEl.style.display, 'none', 'performReset should hide moji input');
}

// 5a) capture リスナーが .js-search-form の submit を捕捉して短縮URLへ遷移させる
const jsSearchFormTarget = {
    ...filteredForm,
    classList: { contains: (cls) => cls === 'js-search-form' }
};
let fallbackSubmitPrevented = false;
let fallbackPropagationStopped = false;
searchformSandbox.window.location.href = '';
submitCaptureEntry.handler({
    target: jsSearchFormTarget,
    preventDefault() { fallbackSubmitPrevented = true; },
    stopImmediatePropagation() { fallbackPropagationStopped = true; }
});
assert.strictEqual(fallbackSubmitPrevented, true, 'Search submission should prevent native form navigation');
assert.strictEqual(fallbackPropagationStopped, true, 'Search submission should stop immediate propagation');
assert.strictEqual(
    searchformSandbox.window.location.href,
    '/character/?s=%E3%82%A6%E3%82%BF%E3%82%A4&attr=fire,water&skill_scope=sugo&attr_rel=AND',
    'Search submission fallback should preserve active filters in its short URL'
);

// 5b) .js-search-form が無い #searchform フォールバックも捕捉する
const idFallbackFormTarget = {
    ...defaultOnlyForm,
    id: 'searchform',
    classList: { contains: () => false }
};
let idFallbackPrevented = false;
searchformSandbox.window.location.href = '';
submitCaptureEntry.handler({
    target: idFallbackFormTarget,
    preventDefault() { idFallbackPrevented = true; },
    stopImmediatePropagation() {}
});
assert.strictEqual(idFallbackPrevented, true, '#searchform fallback should also be intercepted');
assert.strictEqual(
    searchformSandbox.window.location.href,
    '/character/',
    '#searchform fallback should navigate to clean /character/ without query string'
);

// 5c) 無関係なフォームの submit には干渉しない
let unrelatedPrevented = false;
searchformSandbox.window.location.href = 'unchanged';
submitCaptureEntry.handler({
    target: { nodeType: 1, id: 'other-form', classList: { contains: () => false } },
    preventDefault() { unrelatedPrevented = true; },
    stopImmediatePropagation() {}
});
assert.strictEqual(unrelatedPrevented, false, 'Unrelated forms should not be intercepted');
assert.strictEqual(searchformSandbox.window.location.href, 'unchanged');

// 5d) handleKotoCharacterSearchSubmit がある場合は遷移せずハンドラに委譲する
let handledSearchForm = null;
searchformSandbox.window.location.href = 'unchanged';
searchformSandbox.window.handleKotoCharacterSearchSubmit = (form) => { handledSearchForm = form; };
submitCaptureEntry.handler({
    target: jsSearchFormTarget,
    preventDefault() {},
    stopImmediatePropagation() {}
});
assert.strictEqual(handledSearchForm, jsSearchFormTarget, 'Search result submission should use the search engine handler');
assert.strictEqual(searchformSandbox.window.location.href, 'unchanged');

// 6) search-engine.js 本体の handleKotoCharacterSearchSubmit 検証（検索結果ページ外/内）
const savedSandboxLocation = { ...sandbox.window.location };
const savedSandboxGetElementById = sandbox.document.getElementById;
const savedSetActiveSearchForm = sandbox.window.setActiveSearchForm;

try {
    let recordedActiveForm = null;
    sandbox.window.setActiveSearchForm = (form) => { recordedActiveForm = form; };
    sandbox.document.getElementById = () => null;
    sandbox.window.location.pathname = '/other/';
    sandbox.window.location.search = '';
    sandbox.window.location.href = 'https://www.kotodaman-db.com/other/';

    sandbox.window.handleKotoCharacterSearchSubmit(filteredForm);
    assert.strictEqual(recordedActiveForm, filteredForm, 'handleKotoCharacterSearchSubmit should update active form');
    assert.strictEqual(
        sandbox.window.location.href,
        '/character/?s=%E3%82%A6%E3%82%BF%E3%82%A4&attr=fire,water&skill_scope=sugo&attr_rel=AND',
        'handleKotoCharacterSearchSubmit outside search page should redirect with shortened params'
    );

    sandbox.window.location.pathname = '/character/';
    sandbox.window.location.search = '';
    sandbox.window.location.href = 'https://www.kotodaman-db.com/character/';
    sandbox.window.handleKotoCharacterSearchSubmit(defaultOnlyForm);
    assert.strictEqual(
        sandbox.window.location.href,
        'https://www.kotodaman-db.com/character/',
        'handleKotoCharacterSearchSubmit on search page before load should defer without redirecting'
    );
} finally {
    sandbox.window.location.hostname = savedSandboxLocation.hostname;
    sandbox.window.location.origin = savedSandboxLocation.origin;
    sandbox.window.location.pathname = savedSandboxLocation.pathname;
    sandbox.window.location.search = savedSandboxLocation.search;
    sandbox.window.location.href = savedSandboxLocation.href;
    sandbox.document.getElementById = savedSandboxGetElementById;
    sandbox.window.setActiveSearchForm = savedSetActiveSearchForm;
}

// 6b) 階層タクソノミー検索のURL短縮（親のみ出力）・復元・SSR初期同期テスト
{
    const makeTreeClassList = (initial = []) => {
        const set = new Set(initial);
        return {
            add(c) { set.add(c); },
            remove(c) { set.delete(c); },
            contains(c) { return set.has(c); }
        };
    };

    const makeTreeCheckbox = ({ name = '', value = '', checked = false, disabled = false, isParent = false }) => ({
        tagName: 'INPUT',
        type: 'checkbox',
        name,
        value,
        checked,
        disabled,
        indeterminate: false,
        classList: makeTreeClassList(isParent ? ['js-parent-checkbox'] : []),
        _summary: null,
        _details: null,
        closest(sel) {
            if (sel === 'summary') return this._summary;
            if (sel === 'details') return this._details;
            return null;
        },
        dispatchEvent() {}
    });

    const linkTreeNode = (parentCb, childCheckboxes, containerClass = 'term-children-container') => {
        const childContainer = {
            _class: containerClass,
            querySelectorAll(sel) {
                if (sel === 'input[type="checkbox"]') return childCheckboxes;
                return [];
            }
        };
        const details = {
            open: false,
            parentElement: null,
            querySelector(sel) {
                if (sel === '.tag-children, .term-children-container') return childContainer;
                return null;
            },
            closest(sel) {
                return sel === 'details' ? this : null;
            }
        };
        const summary = {
            closest(sel) {
                return sel === 'details' ? details : null;
            }
        };
        parentCb._summary = summary;
        parentCb._details = details;
        return { details, summary, childContainer };
    };

    const makeTreeMockForm = (checkboxes, extraQueries = {}) => {
        const buildEntries = () => checkboxes
            .filter(cb => cb.checked && !cb.disabled && cb.name)
            .map(cb => [cb.name, cb.value]);
        return {
            nodeType: 1,
            isConnected: true,
            get _entries() { return buildEntries(); },
            querySelectorAll(sel) {
                if (sel === 'input.js-parent-checkbox') {
                    return checkboxes.filter(cb => cb.classList.contains('js-parent-checkbox'));
                }
                if (sel === '.js-parent-checkbox') {
                    return checkboxes.filter(cb => cb.classList.contains('js-parent-checkbox'));
                }
                if (sel === 'input[type="checkbox"]') {
                    return checkboxes;
                }
                if (sel === 'input, select') {
                    return checkboxes;
                }
                if (sel === 'input.ios-toggle-checkbox[name]') return [];
                if (sel === '.js-leader-cond-item') return extraQueries.condItems || [];
                if (sel === '.js-leader-status-row') return [];
                if (sel === '.js-leader-other-row') return [];
                return [];
            },
            querySelector() { return null; }
        };
    };

    // 1) 2階層ツリー（tx_group[]）: 親＋全子チェック時は親のみ出力
    const grpParent = makeTreeCheckbox({ name: 'tx_group[]', value: 'parent', checked: true, isParent: true });
    const grpChild1 = makeTreeCheckbox({ name: 'tx_group[]', value: 'child1', checked: true });
    const grpChild2 = makeTreeCheckbox({ name: 'tx_group[]', value: 'child2', checked: true });
    linkTreeNode(grpParent, [grpChild1, grpChild2]);
    const twoLevelForm = makeTreeMockForm([grpParent, grpChild1, grpChild2]);
    assert.strictEqual(
        core.buildSearchParams(twoLevelForm).toString(),
        'group=parent',
        'url-sync.js should compact fully selected 2-level tx_group[] tree to parent only'
    );
    assert.strictEqual(
        searchformSandbox.window.buildKotoSearchParams(twoLevelForm).toString(),
        'group=parent',
        'searchform.js should compact fully selected 2-level tx_group[] tree to parent only'
    );

    // 2) 3階層ツリー（tx_event[]）: 祖父母＋親＋孫すべてチェック時は祖父母のみ出力
    const evGrand = makeTreeCheckbox({ name: 'tx_event[]', value: 'grandparent', checked: true, isParent: true });
    const evParent1 = makeTreeCheckbox({ name: 'tx_event[]', value: 'parent1', checked: true, isParent: true });
    const evParent2 = makeTreeCheckbox({ name: 'tx_event[]', value: 'parent2', checked: true, isParent: true });
    const evChild1 = makeTreeCheckbox({ name: 'tx_event[]', value: 'child1', checked: true });
    const evChild2 = makeTreeCheckbox({ name: 'tx_event[]', value: 'child2', checked: true });
    const evChild3 = makeTreeCheckbox({ name: 'tx_event[]', value: 'child3', checked: true });
    const evChild4 = makeTreeCheckbox({ name: 'tx_event[]', value: 'child4', checked: true });
    linkTreeNode(evParent1, [evChild1, evChild2]);
    linkTreeNode(evParent2, [evChild3, evChild4]);
    linkTreeNode(evGrand, [evParent1, evChild1, evChild2, evParent2, evChild3, evChild4]);
    const threeLevelForm = makeTreeMockForm([evGrand, evParent1, evChild1, evChild2, evParent2, evChild3, evChild4]);
    assert.strictEqual(
        core.buildSearchParams(threeLevelForm).toString(),
        'event=grandparent',
        'url-sync.js should compact fully selected 3-level tx_event[] tree to grandparent only'
    );
    assert.strictEqual(
        searchformSandbox.window.buildKotoSearchParams(threeLevelForm).toString(),
        'event=grandparent',
        'searchform.js should compact fully selected 3-level tx_event[] tree to grandparent only'
    );

    // 3) 部分選択（3階層）: 祖父母 indeterminate・親1フルチェック・親2は子3のみチェック → parent1,child3
    evGrand.checked = false;
    evGrand.indeterminate = true;
    evParent2.checked = false;
    evParent2.indeterminate = true;
    evChild4.checked = false;
    assert.strictEqual(
        core.buildSearchParams(threeLevelForm).toString(),
        'event=parent1,child3',
        'url-sync.js should output only top-most fully checked parent and individual checked leaf'
    );
    assert.strictEqual(
        searchformSandbox.window.buildKotoSearchParams(threeLevelForm).toString(),
        'event=parent1,child3',
        'searchform.js should output only top-most fully checked parent and individual checked leaf'
    );

    // 4) parent_sync => false（tx_gimmick[]、.js-parent-checkbox なし）: 親子とも維持
    const gimParent = makeTreeCheckbox({ name: 'tx_gimmick[]', value: 'parent', checked: true, isParent: false });
    const gimChild = makeTreeCheckbox({ name: 'tx_gimmick[]', value: 'child', checked: true, isParent: false });
    linkTreeNode(gimParent, [gimChild]);
    const gimmickForm = makeTreeMockForm([gimParent, gimChild]);
    assert.strictEqual(
        core.buildSearchParams(gimmickForm).toString(),
        'gimmick=parent,child',
        'url-sync.js must not compact tx_gimmick[] without .js-parent-checkbox'
    );
    assert.strictEqual(
        searchformSandbox.window.buildKotoSearchParams(gimmickForm).toString(),
        'gimmick=parent,child',
        'searchform.js must not compact tx_gimmick[] without .js-parent-checkbox'
    );

    // 5) .tag-accordion-group（tx_skill_tags[]、親 .js-parent-checkbox に name なし）: 子タグを省略しない
    const skillParent = makeTreeCheckbox({ name: '', value: '', checked: true, isParent: true });
    const skillChild1 = makeTreeCheckbox({ name: 'tx_skill_tags[]', value: 'type_atk_buff', checked: true });
    const skillChild2 = makeTreeCheckbox({ name: 'tx_skill_tags[]', value: 'type_def_buff', checked: true });
    linkTreeNode(skillParent, [skillChild1, skillChild2], 'tag-children');
    const skillForm = makeTreeMockForm([skillParent, skillChild1, skillChild2]);
    assert.strictEqual(
        core.buildSearchParams(skillForm).toString(),
        'skill=type_atk_buff,type_def_buff',
        'url-sync.js must not omit skill tags under nameless .js-parent-checkbox'
    );
    assert.strictEqual(
        searchformSandbox.window.buildKotoSearchParams(skillForm).toString(),
        'skill=type_atk_buff,type_def_buff',
        'searchform.js must not omit skill tags under nameless .js-parent-checkbox'
    );

    // 6) リーダー対象・追加条件グループ（leader_target_group[], leader_cond_0_group[]）と tx_group[] の非干渉
    const normalGrpParent = makeTreeCheckbox({ name: 'tx_group[]', value: 'parent', checked: false, isParent: true });
    const normalGrpChild = makeTreeCheckbox({ name: 'tx_group[]', value: 'child1', checked: true });
    linkTreeNode(normalGrpParent, [normalGrpChild]);

    const ldrGrpParent = makeTreeCheckbox({ name: 'leader_target_group[]', value: 'parent', checked: true, isParent: true });
    const ldrGrpChild1 = makeTreeCheckbox({ name: 'leader_target_group[]', value: 'child1', checked: true });
    const ldrGrpChild2 = makeTreeCheckbox({ name: 'leader_target_group[]', value: 'child2', checked: true });
    linkTreeNode(ldrGrpParent, [ldrGrpChild1, ldrGrpChild2]);

    const lcGrpParent = makeTreeCheckbox({ name: 'leader_cond_0_group[]', value: 'parent', checked: true, isParent: true });
    const lcGrpChild1 = makeTreeCheckbox({ name: 'leader_cond_0_group[]', value: 'child1', checked: true });
    const lcGrpChild2 = makeTreeCheckbox({ name: 'leader_cond_0_group[]', value: 'child2', checked: true });
    linkTreeNode(lcGrpParent, [lcGrpChild1, lcGrpChild2]);

    const leaderCondItem = {
        getAttribute(attr) { return attr === 'data-cond-index' ? '0' : null; },
        querySelector(sel) {
            if (sel === '.js-leader-cond-type-select') return { value: 'chara_num' };
            return null;
        }
    };
    const leaderGroupForm = makeTreeMockForm(
        [normalGrpParent, normalGrpChild, ldrGrpParent, ldrGrpChild1, ldrGrpChild2, lcGrpParent, lcGrpChild1, lcGrpChild2],
        { condItems: [leaderCondItem] }
    );
    leaderGroupForm._entriesList = [];
    const origGetEntries = Object.getOwnPropertyDescriptor(leaderGroupForm, '_entries').get;
    Object.defineProperty(leaderGroupForm, '_entries', {
        get() {
            return [
                ...origGetEntries.call(this),
                ['leader_target_type', 'affiliation'],
                ['leader_cond_0_type', 'chara_num'],
                ['leader_cond_0_target', 'affiliation']
            ];
        }
    });
    assert.strictEqual(
        core.buildSearchParams(leaderGroupForm).toString(),
        'group=child1&l_grp=parent&lc0=chara_num&lc0_grp=parent',
        'url-sync.js should compact leader_target_group[] and leader_cond_0_group[] independently from tx_group[]'
    );
    assert.strictEqual(
        searchformSandbox.window.buildKotoSearchParams(leaderGroupForm).toString(),
        'group=child1&l_grp=parent&lc0=chara_num&lc0_grp=parent',
        'searchform.js should compact leader_target_group[] and leader_cond_0_group[] independently from tx_group[]'
    );

    // 7) URL復元往復テスト（core.restoreSingleFormFromUrl・syncCheckboxHierarchy 未定義フォールバック）
    const restoreParent = makeTreeCheckbox({ name: 'tx_group[]', value: 'parent', checked: false, isParent: true });
    const restoreChild1 = makeTreeCheckbox({ name: 'tx_group[]', value: 'child1', checked: false });
    const restoreChild2 = makeTreeCheckbox({ name: 'tx_group[]', value: 'child2', checked: false });
    linkTreeNode(restoreParent, [restoreChild1, restoreChild2]);
    const restoreForm = makeTreeMockForm([restoreParent, restoreChild1, restoreChild2]);
    const savedSyncHierarchy = sandbox.window.syncCheckboxHierarchy;
    const savedSyncAllParents = sandbox.window.syncAllParentCheckboxes;
    sandbox.window.syncCheckboxHierarchy = undefined;
    sandbox.window.syncAllParentCheckboxes = undefined;
    try {
        core.restoreSingleFormFromUrl(restoreForm, '?group=parent');
    } finally {
        sandbox.window.syncCheckboxHierarchy = savedSyncHierarchy;
        sandbox.window.syncAllParentCheckboxes = savedSyncAllParents;
    }
    assert.strictEqual(restoreParent.checked, true, 'restoreSingleFormFromUrl should check parent checkbox');
    assert.strictEqual(restoreChild1.checked, true, 'restoreSingleFormFromUrl fallback should expand child1');
    assert.strictEqual(restoreChild2.checked, true, 'restoreSingleFormFromUrl fallback should expand child2');
    assert.strictEqual(
        core.buildSearchParams(restoreForm).toString(),
        'group=parent',
        'Round-trip buildSearchParams after restoring ?group=parent should remain group=parent'
    );

    // 8) SSR初期同期テスト（searchform.js DOMContentLoaded で親のみ checked の場合、子孫へ伝播し親チェックを維持）
    const ssrParent = makeTreeCheckbox({ name: 'tx_group[]', value: 'parent', checked: true, isParent: true });
    const ssrChild1 = makeTreeCheckbox({ name: 'tx_group[]', value: 'child1', checked: false });
    const ssrChild2 = makeTreeCheckbox({ name: 'tx_group[]', value: 'child2', checked: false });
    linkTreeNode(ssrParent, [ssrChild1, ssrChild2]);
    const ssrDocListeners = [];
    const ssrSandbox = {
        console, Set, Map, URLSearchParams, FormData: MockFormData, setTimeout, clearTimeout,
        document: {
            addEventListener(type, handler) { ssrDocListeners.push({ type, handler }); },
            getElementById() { return null; },
            querySelector() { return null; },
            querySelectorAll(sel) {
                if (sel === '.js-parent-checkbox:checked') {
                    return [ssrParent, ssrChild1, ssrChild2].filter(cb => cb.classList.contains('js-parent-checkbox') && cb.checked);
                }
                if (sel === '.js-parent-checkbox') {
                    return [ssrParent, ssrChild1, ssrChild2].filter(cb => cb.classList.contains('js-parent-checkbox'));
                }
                return [];
            },
            body: { classList: makeTreeClassList(), style: {} }
        },
        window: { location: { hostname: 'localhost', href: '' } }
    };
    ssrSandbox.window.window = ssrSandbox.window;
    vm.runInNewContext(fs.readFileSync(SEARCHFORM_PATH, 'utf8'), ssrSandbox, { filename: 'searchform.js' });
    const ssrDomLoaded = ssrDocListeners.find(entry => entry.type === 'DOMContentLoaded');
    assert.ok(ssrDomLoaded, 'SSR sync test should find DOMContentLoaded listener');
    ssrDomLoaded.handler();
    assert.strictEqual(ssrParent.checked, true, 'SSR initial sync should keep parent checked');
    assert.strictEqual(ssrParent.indeterminate, false, 'SSR initial sync should clear indeterminate on parent');
    assert.strictEqual(ssrChild1.checked, true, 'SSR initial sync should propagate checked state to child1');
    assert.strictEqual(ssrChild2.checked, true, 'SSR initial sync should propagate checked state to child2');
}

console.log('[PASS] All URL shortening, toggle, and multi-form assertions passed!');

// 7) GA4 検索分析イベント回帰テスト（test-search-analytics.js）
require('./test-search-analytics.js').runSearchAnalyticsTests();

// =========================================================
// 4. パフォーマンスベンチマーク
// =========================================================
function measure(label, fn, runs = 10) {
    fn();
    const t0 = performance.now();
    let res;
    for (let i = 0; i < runs; i++) res = fn();
    const avg = (performance.now() - t0) / runs;
    console.log(`  ${label.padEnd(42)}: ${avg.toFixed(3)} ms (result: ${res})`);
}

console.log(`\n[PASS] All ${passed} parity cases + security + cache assertions passed!`);
console.log('\n--- Benchmark (Node.js / ' + testDataset.length + ' chars) ---');
console.log(`  ${'Pre-index build (once on load)'.padEnd(42)}: ${preIndexMs.toFixed(3)} ms`);
measure('Freeword "あ"', () => core.filterCharacterList(testDataset, makeState({ rawKeyword: 'あ' })).length);
measure('Freeword "言霊祭 攻撃"', () => core.filterCharacterList(testDataset, makeState({ rawKeyword: '言霊祭 攻撃' })).length);
measure('SearchChar "あいうえお"', () => core.filterCharacterList(testDataset, makeState({ rawSearchChar: 'あいうえお' })).length);
measure('Sort all by name_ruby ASC', () => {
    const copy = testDataset.slice();
    core.sortCharacters(copy, 'name_ruby', 'ASC');
    return copy.length;
});
measure('Sort all by hp120 DESC', () => {
    const copy = testDataset.slice();
    core.sortCharacters(copy, 'hp120', 'DESC');
    return copy.length;
});
measure('Initial 60 row HTML generation', () => {
    testDataset.slice(0, 60).forEach(c => { c._rowHtml = null; });
    return testDataset.slice(0, 60).map(c => core.createCharacterRowHtml(c)).join('').length;
}, 5);
