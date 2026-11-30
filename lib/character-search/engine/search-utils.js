// =========================================================
// コトダマンDB 検索エンジン：共通ユーティリティ（正規化・エスケープ・フォーム/トークン補助）
// =========================================================
(function (win) {
    'use strict';

    const KotoEngine = win.KotoSearchEngine;
    const C = KotoEngine.constants;
    const { getRarityMap } = KotoEngine.maps;

    function toFullWidthDigits(val) {
        return String(val).replace(/[0-9]/g, ch => String.fromCharCode(ch.charCodeAt(0) + 0xFEE0));
    }

    function formatRarityLabel(char) {
        if (!char) return '';
        const rarNum = Number(char.rar);
        const hasStar = Number.isFinite(rarNum) && rarNum > 0;
        const starText = hasStar ? `★${toFullWidthDigits(rarNum)}` : '';
        const rarDetail = String(char.rar_d || '').trim();
        if (rarDetail && rarDetail !== 'none') {
            const rarityMap = getRarityMap();
            const detailLabel = rarityMap[rarDetail] || C.DEFAULT_RARITY_DETAIL_MAP[rarDetail] || rarDetail;
            return starText ? `${detailLabel}（${starText}）` : detailLabel;
        }
        return starText;
    }

    function getRaritySortValue(char) {
        const rarNum = Number(char && char.rar) || 0;
        const rarDetail = String((char && char.rar_d) || '').trim();
        let detailRank = 0;
        if (rarDetail && rarDetail !== 'none') {
            detailRank = Object.prototype.hasOwnProperty.call(C.RARITY_DETAIL_SORT_RANK, rarDetail)
                ? C.RARITY_DETAIL_SORT_RANK[rarDetail]
                : 1;
        }
        return rarNum * 100 + detailRank;
    }

    function escapeHtml(value) {
        if (value === null || value === undefined) return '';
        return String(value)
            .replace(/&/g, '&amp;')
            .replace(/</g, '&lt;')
            .replace(/>/g, '&gt;')
            .replace(/"/g, '&quot;')
            .replace(/'/g, '&#39;');
    }

    function sanitizeThumbUrl(url) {
        if (!url || typeof url !== 'string') return '';
        const trimmed = url.trim();
        if (/^https?:\/\//i.test(trimmed) || /^\/(?!\/)/.test(trimmed)) {
            return trimmed;
        }
        return '';
    }

    function escapeCssAttrValue(value) {
        const str = String(value ?? '');
        if (typeof CSS !== 'undefined' && typeof CSS.escape === 'function') {
            return CSS.escape(str);
        }
        return str.replace(/["\\\]\[]/g, '\\$&');
    }

    function formatNumber(num) {
        if (!num || num === 0 || num === '0') return '<span class="text-muted">-</span>';
        return escapeHtml(Number(num).toLocaleString());
    }

    const normalizeRawForSearch = (v) => {
        try {
            return String(v || '').normalize('NFKC').toLowerCase().trim();
        } catch (e) {
            return String(v || '').toLowerCase().trim();
        }
    };

    // 全角/半角や互換文字を検索用に正規化して小文字化するユーティリティ
    // 通常の読み仮名比較では `&` / `＆` を無視するが、入力が `&` だけのときはリテラル検索として扱う
    const normalizeForSearch = (v) => {
        const value = normalizeRawForSearch(v);
        if (value === '&' || value === '＆') return value;
        return value.replace(/[&＆]/g, '');
    };

    function toHiraganaForMatch(value) {
        return String(value == null ? '' : value)
            .replace(/[\u30A1-\u30F6]/g, ch => String.fromCharCode(ch.charCodeAt(0) - 0x60));
    }

    function compareJa(a, b) {
        if (C.JA_COLLATOR) {
            return C.JA_COLLATOR.compare(a, b);
        }
        return a.localeCompare(b, 'ja');
    }

    function getBuffDispHTML(buffArray) {
        if (!buffArray || buffArray.length < 6) return '<span class="text-muted">0</span>';
        const min = buffArray;
        const max = buffArray;
        if (max === 0) return '<span class="text-muted">0</span>';
        if (min === max) return `<span class="bd-val">${escapeHtml(max)}</span>`;
        return `<span class="bd-val">${escapeHtml(min)}➡${escapeHtml(max)}</span>`;
    }

    // 配列が等しいかチェック
    function arraysEqual(a, b) {
        if (a.length !== b.length) return false;
        for (let i = 0; i < a.length; i++) {
            if (a[i] !== b[i]) return false;
        }
        return true;
    }

    // 現在操作対象の検索フォームを解決する（複数フォーム競合防止）
    function resolveActiveSearchForm(preferredForm) {
        if (preferredForm && preferredForm.nodeType === 1) {
            return preferredForm;
        }
        if (typeof win !== 'undefined' && typeof win.getActiveSearchForm === 'function') {
            const activeForm = win.getActiveSearchForm();
            if (activeForm) return activeForm;
        }
        if (typeof document !== 'undefined') {
            return document.querySelector('.character-search-box .js-search-form')
                || document.getElementById('searchform')
                || document.querySelector('.js-search-form')
                || null;
        }
        return null;
    }

    function isSearchModalOpen() {
        return Boolean(document.body && document.body.classList && document.body.classList.contains('is-modal-active'));
    }

    // チェックされた値を配列で取得（対象フォームにスコープ限定）
    const getCheckedValues = (selector, root = document) => Array.from((root || document).querySelectorAll(selector)).map(cb => cb.value);

    // ラジオボタンの値を取得（トグルスイッチのフォールバック対応版）
    const getRadioValue = (name, defaultVal, root = document) => {
        const checked = (root || document).querySelector(`input[name="${name}"]:checked`);
        return checked ? checked.value : defaultVal;
    };

    // トグルスイッチ（チェックボックス）のAND/OR判定を取得するヘルパー（対象フォームにスコープ限定）
    function getRelationValue(name, defaultVal, root = document) {
        const scope = root || document;
        const checkbox = scope.querySelector(`input[type="checkbox"][name="${name}"]`);
        if (checkbox) return checkbox.checked ? 'AND' : 'OR';

        const radio = scope.querySelector(`input[type="radio"][name="${name}"]:checked`);
        return radio ? radio.value : defaultVal;
    }

    // URLエンコードを再帰的に完全デコードするユーティリティ（二重エンコード・大文字小文字対応）
    const fullyDecode = (str) => {
        let prev = String(str || '');
        try {
            let decoded = decodeURIComponent(prev);
            while (decoded !== prev) {
                prev = decoded;
                decoded = decodeURIComponent(prev);
            }
        } catch (e) { }
        return prev;
    };

    const safeIncludes = (array, searchElement) => {
        if (!array || !Array.isArray(array)) return false;
        const decodedSearch = fullyDecode(searchElement);
        const normSearch = normalizeForSearch(decodedSearch);
        const rawSearch = String(searchElement || '').toLowerCase().trim();

        return array.some(item => {
            const decodedItem = fullyDecode(item);
            const normItem = normalizeForSearch(decodedItem);
            const rawItem = String(item || '').toLowerCase().trim();

            return normItem === normSearch || rawItem === rawSearch;
        });
    };

    const countMatchedValues = (searchValues, charValues) => {
        const safeSearchValues = Array.isArray(searchValues) ? searchValues : (searchValues ? [searchValues] : []);
        const safeCharValues = Array.isArray(charValues) ? charValues : (charValues ? [charValues] : []);

        const uniqueSearchValues = Array.from(new Set(safeSearchValues.filter(value => value !== null && value !== undefined && String(value).trim() !== '')));
        if (uniqueSearchValues.length === 0 || safeCharValues.length === 0) return 0;

        return uniqueSearchValues.reduce((count, searchValue) => {
            return count + (safeIncludes(safeCharValues, searchValue) ? 1 : 0);
        }, 0);
    };

    const setMatchCount = (char, key, count) => {
        if (!char._searchMatchCounts) {
            char._searchMatchCounts = {};
        }
        char._searchMatchCounts[key] = count;
    };

    const getMatchCount = (char, key) => {
        const storedCount = char._searchMatchCounts?.[key];
        if (typeof storedCount === 'number') return storedCount;

        if (key === 'char' && typeof char._charMatchCount === 'number') return char._charMatchCount;
        if (key === 'gimmick' && typeof char._gimmickMatchCount === 'number') return char._gimmickMatchCount;

        return 0;
    };

    const getActiveCharMatchKey = () => {
        if (win._shouldRankByCharMatch) return 'char';
        return null;
    };

    const getActiveGimmickMatchKey = () => {
        if (win._shouldRankByGimmickMatch) return 'gimmick';
        return null;
    };

    const normalizeTraitTagValue = (value) => {
        const normalizedValue = String(value || '').trim();
        if (!normalizedValue) return '';
        if (normalizedValue === 'give_trait') return normalizedValue;
        return normalizedValue.replace(/^trait_/, '');
    };

    const prepareSearchToken = (val) => {
        const decoded = fullyDecode(val);
        return {
            norm: normalizeForSearch(decoded),
            raw: String(val || '').toLowerCase().trim()
        };
    };

    const prepareSearchTokens = (values) => {
        const safeValues = Array.isArray(values) ? values : (values ? [values] : []);
        return safeValues.map(prepareSearchToken);
    };

    const buildNormalizedSet = (values) => {
        const normSet = new Set();
        const rawSet = new Set();
        const safeValues = Array.isArray(values) ? values : (values ? [values] : []);
        for (let i = 0; i < safeValues.length; i++) {
            const item = safeValues[i];
            const decodedItem = fullyDecode(item);
            normSet.add(normalizeForSearch(decodedItem));
            rawSet.add(String(item || '').toLowerCase().trim());
        }
        return { normSet, rawSet };
    };

    const matchTokenInSet = (setObj, token) => {
        if (!setObj || setObj.rawSet.size === 0) return false;
        return setObj.normSet.has(token.norm) || setObj.rawSet.has(token.raw);
    };

    const checkRelationWithSet = (tokens, setObj, relation) => {
        if (!tokens || tokens.length === 0) return true;
        if (!setObj || setObj.rawSet.size === 0) return false;
        if (relation === 'AND') {
            for (let i = 0; i < tokens.length; i++) {
                if (!matchTokenInSet(setObj, tokens[i])) return false;
            }
            return true;
        }
        for (let i = 0; i < tokens.length; i++) {
            if (matchTokenInSet(setObj, tokens[i])) return true;
        }
        return false;
    };

    const countMatchedTokensInSet = (uniqueTokens, setObj) => {
        if (!uniqueTokens || uniqueTokens.length === 0 || !setObj || setObj.rawSet.size === 0) return 0;
        let count = 0;
        for (let i = 0; i < uniqueTokens.length; i++) {
            if (matchTokenInSet(setObj, uniqueTokens[i])) count++;
        }
        return count;
    };

    // 汎用的なAND/ORトグルを含む判定関数
    function checkRelationCondition(checkedValues, charValues, relation) {
        if (checkedValues.length === 0) return true;

        const safeCharValues = Array.isArray(charValues) ? charValues : (charValues ? [charValues] : []);

        if (relation === 'AND') {
            return checkedValues.every(val => safeIncludes(safeCharValues, val));
        } else {
            return checkedValues.some(val => safeIncludes(safeCharValues, val));
        }
    }

    KotoEngine.utils = {
        toFullWidthDigits,
        formatRarityLabel,
        getRaritySortValue,
        escapeHtml,
        sanitizeThumbUrl,
        escapeCssAttrValue,
        formatNumber,
        normalizeRawForSearch,
        normalizeForSearch,
        toHiraganaForMatch,
        compareJa,
        getBuffDispHTML,
        arraysEqual,
        resolveActiveSearchForm,
        isSearchModalOpen,
        getCheckedValues,
        getRadioValue,
        getRelationValue,
        fullyDecode,
        safeIncludes,
        countMatchedValues,
        setMatchCount,
        getMatchCount,
        getActiveCharMatchKey,
        getActiveGimmickMatchKey,
        normalizeTraitTagValue,
        prepareSearchToken,
        prepareSearchTokens,
        buildNormalizedSet,
        matchTokenInSet,
        checkRelationWithSet,
        countMatchedTokensInSet,
        checkRelationCondition
    };
})(window);
