// =========================================================
// コトダマンDB 検索エンジン：ソートロジック・ソートUI更新
// =========================================================
(function (win) {
    'use strict';

    const KotoEngine = win.KotoSearchEngine;
    const S = KotoEngine.state;
    const U = KotoEngine.utils;

    // 特殊なキー（バフ・デバフの配列など）から比較用の数値を安全に取り出すヘルパー
    function getSortValue(char, key) {
        switch (key) {
            case 'rarity': return U.getRaritySortValue(char);
            case 'buff_board': return char.bd_buff && char.bd_buff.length > 5 ? Number(char.bd_buff) : 0;
            case 'buff_hand': return char.hnd_buff && char.hnd_buff.length > 5 ? Number(char.hnd_buff) : 0;
            case 'debuff': return char.debuf && char.debuf.length > 5 ? Number(char.debuf) : 0;
            case 'firepower_index': return Number(char.firepower_index) || 0;
            case 'healingpower_index': return Number(char.healingpower_index) || 0;
            default: return char[key];
        }
    }

    // 配列を並び替える関数（第0ソート：一致数、第1ソート、第2ソート対応）
    function sortCharacters(chars, sortKey, sortOrder) {
        const activeSortKey = sortKey || S.currentSortKey;
        const activeSortOrder = sortOrder || S.currentSortOrder;

        return chars.sort((a, b) => {
            // 第0ソート：文字検索の一致数（降順）
            const activeCharMatchKey = U.getActiveCharMatchKey();
            if (activeCharMatchKey) {
                const scoreA = U.getMatchCount(a, activeCharMatchKey);
                const scoreB = U.getMatchCount(b, activeCharMatchKey);
                if (scoreA !== scoreB) {
                    return scoreB - scoreA;
                }
            }

            // 第0ソート：ギミック検索の一致数（降順）
            if (win._shouldRankByGimmickMatch) {
                const scoreA = U.getMatchCount(a, 'gimmick');
                const scoreB = U.getMatchCount(b, 'gimmick');
                if (scoreA !== scoreB) {
                    return scoreB - scoreA;
                }
            }

            // 1. 第1ソートキーでの比較
            let diff = 0;
            if (activeSortKey === 'name_ruby' && a._rubyRank !== undefined && b._rubyRank !== undefined) {
                diff = a._rubyRank - b._rubyRank;
                if (activeSortOrder === 'DESC') {
                    diff = -diff;
                }
            } else {
                let valA = getSortValue(a, activeSortKey);
                let valB = getSortValue(b, activeSortKey);

                if (valA === undefined || valA === null) valA = '';
                if (valB === undefined || valB === null) valB = '';

                if (typeof valA === 'number' && typeof valB === 'number') {
                    diff = activeSortOrder === 'ASC' ? valA - valB : valB - valA;
                } else {
                    diff = U.compareJa(String(valA), String(valB));
                    if (activeSortOrder === 'DESC') {
                        diff = -diff;
                    }
                }
            }

            // 2. 第1ソートで全く同じ値（diff === 0）だった場合の第2ソート処理
            if (diff === 0) {
                if (activeSortKey === 'name_ruby') {
                    // 【A】メインが名前順の場合 ➡ 第2ソートは「実装日（新しい順）」
                    const dateA = String(a.date || '');
                    const dateB = String(b.date || '');
                    if (dateA < dateB) return 1;
                    if (dateA > dateB) return -1;
                    return 0;
                } else {
                    // 【B】HPやATKなど、それ以外の並び替え時 ➡ 第2ソートは「名前順（あいうえお順）」
                    if (a._rubyRank !== undefined && b._rubyRank !== undefined) {
                        return a._rubyRank - b._rubyRank;
                    }
                    const nameA = String(a.name_ruby || '');
                    const nameB = String(b.name_ruby || '');
                    return U.compareJa(nameA, nameB);
                }
            }

            return diff;
        });
    }

    // ヘッダーのUI（矢印の向きや太字）を更新する関数
    function updateSortUI() {
        document.querySelectorAll('.js-sort-link').forEach(link => {
            const arrow = link.querySelector('.sort-arrow');
            if (link.dataset.sortKey === S.currentSortKey) {
                link.classList.add('is-active');
                arrow.classList.remove('faint');
                arrow.classList.add('active');
                arrow.textContent = S.currentSortOrder === 'ASC' ? '▲' : '▼';
            } else {
                link.classList.remove('is-active');
                arrow.classList.remove('active');
                arrow.classList.add('faint');
                arrow.textContent = '▼';
            }
        });
    }

    KotoEngine.sorter = {
        getSortValue,
        sortCharacters,
        updateSortUI
    };
})(window);
