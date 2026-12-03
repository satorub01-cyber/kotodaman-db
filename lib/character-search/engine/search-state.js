// =========================================================
// コトダマンDB 検索エンジン：定数・外部マップ・共有状態
// =========================================================
(function (win) {
    'use strict';

    const KotoEngine = win.KotoSearchEngine = win.KotoSearchEngine || {};

    const JSON_URL = win.KOTO_SEARCH_JSON_URL || '/wp-content/themes/cocoon-child-master/lib/character-search/all_characters_search.json';
    const IS_LOCAL_HOST = ['localhost', '127.0.0.1'].includes(win.location.hostname);
    const getSearchIcon = (filename) => IS_LOCAL_HOST ? '' : `/wp-content/uploads/2025/12/${filename}`;

    const RENDER_CHUNK_SIZE = 60;
    const INPUT_DEBOUNCE_MS = 200;
    const GA_LIVE_INPUT_DEBOUNCE_MS = 1800;
    const GA_MAX_PARAM_LENGTH = 100;
    const GA_MAX_MOJI_EVENTS = 10;
    const GA_PENDING_NAV_STORAGE_KEY = 'koto_pending_search_analytics';
    const GA_PENDING_NAV_TTL_MS = 30000;
    const GA_COLUMN_STATE_SENT_KEY = 'koto_ga_column_state_sent';

    const CHAR_NAME_DISP_REGEX = /^(?:(?![^・]*[\(（])(?!(?:[\u30A0-\u30FF]+)・)(?:[^・]+)・(.+)|(.+))$/u;
    const JA_COLLATOR = (typeof Intl !== 'undefined' && typeof Intl.Collator === 'function') ? new Intl.Collator('ja') : null;

    const ALLOWED_SORT_KEYS = new Set([
        'id', 'name_ruby', 'attr', 'spe', 'rarity', 'hp99', 'atk99', 'hp120', 'atk120',
        'ls_hp', 'ls_atk', 'buff_board', 'buff_hand', 'debuff', 'date',
        'firepower_index', 'healingpower_index'
    ]);

    const DEFAULT_RARITY_DETAIL_MAP = {
        special: 'スペシャル',
        legend: 'レジェンド',
        grand: 'グランド',
        dream: 'ドリーム',
        miracle: 'ミラクル'
    };

    const RARITY_DETAIL_SORT_RANK = {
        none: 0,
        special: 1,
        miracle: 2,
        dream: 3,
        legend: 4,
        grand: 5
    };

    // 属性・種族マップ
    const ATTR_MAP = {
        1: { slug: 'fire', name: '火', icon: getSearchIcon('icon-fire-150x150.png.webp') },
        2: { slug: 'water', name: '水', icon: getSearchIcon('icon-water-150x150.png.webp') },
        3: { slug: 'wood', name: '木', icon: getSearchIcon('icon-wood-150x150.png.webp') },
        4: { slug: 'light', name: '光', icon: getSearchIcon('icon-light-150x150.png.webp') },
        5: { slug: 'dark', name: '闇', icon: getSearchIcon('icon-dark-150x150.png.webp') },
        6: { slug: 'void', name: '冥', icon: getSearchIcon('icon-void-150x150.png.webp') },
        7: { slug: 'heaven', name: '天', icon: getSearchIcon('icon-heaven-150x150.png.webp') },
        8: { slug: 'rainbow', name: '虹', icon: getSearchIcon('icon-rainbow-150x150.png.webp') }
    };

    const SPECIES_MAP = {
        1: { slug: 'god', name: '神', icon: getSearchIcon('icon-god-150x150.png.webp') },
        2: { slug: 'demon', name: '魔', icon: getSearchIcon('icon-demon-150x150.png.webp') },
        3: { slug: 'hero', name: '英', icon: getSearchIcon('icon-hero-150x150.png.webp') },
        4: { slug: 'dragon', name: '龍', icon: getSearchIcon('icon-dragon-150x150.png.webp') },
        5: { slug: 'beast', name: '獣', icon: getSearchIcon('icon-beast-150x150.png.webp') },
        6: { slug: 'spirit', name: '霊', icon: getSearchIcon('icon-spirit-150x150.png.webp') },
        7: { slug: 'artifact', name: '物', icon: getSearchIcon('icon-artifact-150x150.png.webp') },
        8: { slug: 'yokai', name: '妖', icon: getSearchIcon('icon-yokai-150x150.png.webp') }
    };

    const AXIS_MAP = {
        'axis_i': 'い軸',
        'axis_u': 'う軸',
        'axis_youon': 'やゆよ軸',
        'char_small_yuyo': '小文字ゆよ',
        'char_connector': 'つなぎ文字'
    };

    const LEADER_STATUS_NAME_MAP = {
        poison: '毒',
        sleep: '睡眠',
        curse: '呪い',
        confusion: '混乱',
        pollution: '汚染',
        burn: '炎上',
        remodel: '改造',
        weakness: '衰弱',
        mutation: '変異',
        erasure: '消去',
        all: '全状態異常'
    };

    const LEADER_STATUS_KEYS = [
        'poison', 'sleep', 'curse', 'confusion', 'pollution',
        'burn', 'remodel', 'weakness', 'mutation', 'erasure'
    ];

    // URL短縮・デフォルト値定義
    const DEFAULT_PARAMS = {
        'search_char_relation': 'AND',
        'tx_axis_relation': 'OR',
        'tx_attr_relation': 'OR',
        'tx_attr_sub': 'OR',
        'tx_species_relation': 'OR',
        'tx_acq_relation': 'OR',
        'tx_group_relation': 'OR',
        'tx_event_relation': 'OR',
        'tx_gimmick_relation': 'OR',
        'tx_rarity_relation': 'OR',
        'tx_skill_tags_relation': 'OR',
        'tx_trait_tags_relation': 'OR',
        'string_match_target': 'OR',
        'include_trait_status_resistance': '', // デフォルト値は空（チェックなし）
        'tx_quest_relation': 'OR',
        'leader_target_relation': 'AND'
    };

    const DEFAULT_SCOPE_SKILL = ['waza', 'sugo', 'kotowaza'];
    const DEFAULT_SCOPE_TRAIT = ['t1', 't2', 'blessing'];
    const SEARCH_PATH = '/character/'; // 検索結果ページのパス（投稿タイプアーカイブ）

    // フォームname → 短縮URLキー変換マップ（単一値・トグル）
    const FORM_TO_SHORT_SCALAR_MAP = {
        's': 's',
        'search_char': 'char',
        'tx_cv': 'cv',
        'include_trait_status_resistance': 't_res',
        'string_match_target': 'char_mode',
        'search_char_relation': 'char_rel',
        'tx_axis_relation': 'axis_rel',
        'tx_attr_relation': 'attr_rel',
        'tx_attr_sub': 'attr_sub',
        'tx_species_relation': 'species_rel',
        'tx_acq_relation': 'acq_rel',
        'tx_group_relation': 'group_rel',
        'tx_event_relation': 'event_rel',
        'tx_quest_relation': 'quest_rel',
        'tx_gimmick_relation': 'gimmick_rel',
        'tx_rarity_relation': 'rarity_rel',
        'tx_skill_tags_relation': 'skill_rel',
        'tx_trait_tags_relation': 'trait_rel',
        'leader_target_relation': 'l_rel',
        'leader_hp_val': 'l_hp',
        'leader_atk_val': 'l_atk'
    };

    // フォームname → 短縮URLキー変換マップ（カンマ区切り配列）
    const FORM_TO_SHORT_ARRAY_MAP = {
        'tx_axis[]': 'axis',
        'tx_attr[]': 'attr',
        'tx_species[]': 'species',
        'tx_acq[]': 'acq',
        'tx_group[]': 'group',
        'tx_event[]': 'event',
        'tx_quest[]': 'quest',
        'tx_gimmick[]': 'gimmick',
        'tx_rarity[]': 'rarity',
        'tx_priority[]': 'pri',
        'tx_skill_tags[]': 'skill',
        'scope_skill[]': 'skill_scope',
        'tx_trait_tags[]': 'trait',
        'scope_trait[]': 'trait_scope'
    };

    const GA_CATEGORY_ORDER = ['bar', 'basic', 'waza', 'trait', 'leader'];
    const GA_OR_DEFAULT_FILTER_KEYS = new Set([
        'axis', 'attr', 'species', 'acq', 'group', 'event', 'quest',
        'gimmick', 'rarity', 'skill_tags', 'trait_tags'
    ]);

    // 外部マップ参照ヘルパー
    const getGroupMap = () => (typeof KOTO_GROUP_MAP !== 'undefined' && KOTO_GROUP_MAP) ? KOTO_GROUP_MAP : (win.KOTO_GROUP_MAP || {});
    const getEventMap = () => (typeof KOTO_EVENT_MAP !== 'undefined' && KOTO_EVENT_MAP) ? KOTO_EVENT_MAP : (win.KOTO_EVENT_MAP || {});
    const getQuestMap = () => (typeof KOTO_SUITABLE_QUEST_MAP !== 'undefined' && KOTO_SUITABLE_QUEST_MAP) ? KOTO_SUITABLE_QUEST_MAP : (win.KOTO_SUITABLE_QUEST_MAP || {});
    const getRarityMap = () => (typeof KOTO_RARITY_MAP !== 'undefined' && KOTO_RARITY_MAP) ? KOTO_RARITY_MAP : (win.KOTO_RARITY_MAP || {});

    KotoEngine.constants = {
        JSON_URL,
        IS_LOCAL_HOST,
        getSearchIcon,
        RENDER_CHUNK_SIZE,
        INPUT_DEBOUNCE_MS,
        GA_LIVE_INPUT_DEBOUNCE_MS,
        GA_MAX_PARAM_LENGTH,
        GA_MAX_MOJI_EVENTS,
        GA_PENDING_NAV_STORAGE_KEY,
        GA_PENDING_NAV_TTL_MS,
        GA_COLUMN_STATE_SENT_KEY,
        CHAR_NAME_DISP_REGEX,
        JA_COLLATOR,
        ALLOWED_SORT_KEYS,
        DEFAULT_RARITY_DETAIL_MAP,
        RARITY_DETAIL_SORT_RANK,
        ATTR_MAP,
        SPECIES_MAP,
        AXIS_MAP,
        LEADER_STATUS_NAME_MAP,
        LEADER_STATUS_KEYS,
        DEFAULT_PARAMS,
        DEFAULT_SCOPE_SKILL,
        DEFAULT_SCOPE_TRAIT,
        SEARCH_PATH,
        FORM_TO_SHORT_SCALAR_MAP,
        FORM_TO_SHORT_ARRAY_MAP,
        GA_CATEGORY_ORDER,
        GA_OR_DEFAULT_FILTER_KEYS
    };

    KotoEngine.maps = {
        getGroupMap,
        getEventMap,
        getQuestMap,
        getRarityMap
    };

    // 共有ランタイム状態
    KotoEngine.state = {
        allCharacters: [],
        filteredCharacters: [],
        currentSortKey: 'name_ruby',
        currentSortOrder: 'ASC',
        urlUpdateDebounceTimer: null,
        filterDebounceTimer: null,
        gaLiveInputTimer: null,
        hasDeferredLiveInput: false,
        pendingPreloadSearchTrigger: null,
        lastSentSearchSignature: '',
        currentHighlightContext: null,
        pendingModalFilter: false,
        pendingModalForm: null,
        hasUserInteractedBeforeLoad: false,
        isCharactersLoaded: false,
        isRestoringFromUrl: false,
        composingInputs: new Set(),
        currentRenderItems: [],
        renderedItemIndex: 0,
        renderedCharCount: 0,
        totalRenderCharCount: 0,
        loadMoreObserver: null,
        isInitialLoad: true
    };
})(window);
