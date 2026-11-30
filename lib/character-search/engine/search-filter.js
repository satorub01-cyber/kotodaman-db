// =========================================================
// コトダマンDB 検索エンジン：インデックス構築・状態収集・フィルタリング
// =========================================================
(function (win) {
    'use strict';

    const KotoEngine = win.KotoSearchEngine;
    const { ATTR_MAP, SPECIES_MAP } = KotoEngine.constants;
    const { getEventMap } = KotoEngine.maps;
    const U = KotoEngine.utils;
    const L = KotoEngine.leader;

    // ロード時に1回だけ全キャラの検索用インデックスを構築する
    function prepareSearchIndex(characters, maps) {
        if (!Array.isArray(characters)) return [];
        const eventMap = (maps && maps.eventMap) || getEventMap();

        for (let i = 0; i < characters.length; i++) {
            const char = characters[i];
            const charAllEvents = [
                ...(char.events || []),
                ...(char['sub-event'] || char.sub_event || []),
                ...(char.gerilla_root || char.guerilla_root || [])
            ];
            const eventNamesJp = new Array(charAllEvents.length);
            for (let j = 0; j < charAllEvents.length; j++) {
                const slug = charAllEvents[j];
                const decoded = U.fullyDecode(slug);
                eventNamesJp[j] = eventMap[slug] || eventMap[decoded] || decoded;
            }

            const baseTargets = [
                char.name,
                char.name_ruby,
                ...eventNamesJp,
                ...(Array.isArray(char.group_jp) ? char.group_jp : []),
                ...(Array.isArray(char.gimmick_jp) ? char.gimmick_jp : []),
                ...(Array.isArray(char.trait1_jp) ? char.trait1_jp : []),
                ...(Array.isArray(char.trait2_jp) ? char.trait2_jp : []),
                ...(Array.isArray(char.blessing_jp) ? char.blessing_jp : []),
                ...(Array.isArray(char.leader_status_resistance_jp) ? char.leader_status_resistance_jp : [])
            ];
            const traitResistTargets = Array.isArray(char.trait_status_resistance_jp) ? char.trait_status_resistance_jp : [];

            char._kwBase = baseTargets.map(U.normalizeForSearch).join('\n');
            char._kwTraitResist = traitResistTargets.map(U.normalizeForSearch).join('\n');
            char._hasAmpBase = baseTargets.some(v => {
                const raw = U.normalizeRawForSearch(v);
                return raw.includes('&') || raw.includes('＆');
            });
            char._hasAmpTrait = traitResistTargets.some(v => {
                const raw = U.normalizeRawForSearch(v);
                return raw.includes('&') || raw.includes('＆');
            });
            char._cvNorm = char.cv ? U.normalizeForSearch(char.cv) : '';
            char._charSet = U.buildNormalizedSet(Array.isArray(char.chars) ? char.chars.map(c => c && c.val) : []);

            const attrMainSlug = ATTR_MAP[char.attr] ? ATTR_MAP[char.attr].slug : '';
            const attrSubSlugs = Array.isArray(char.sub_attrs)
                ? char.sub_attrs.map(a => ATTR_MAP[a] ? ATTR_MAP[a].slug : '')
                : [];
            char._attrMainSet = U.buildNormalizedSet(attrMainSlug ? [attrMainSlug] : []);
            char._attrCombinedSet = U.buildNormalizedSet([attrMainSlug, ...attrSubSlugs]);

            const speciesSlug = SPECIES_MAP[char.spe] ? SPECIES_MAP[char.spe].slug : '';
            char._speciesSet = U.buildNormalizedSet(speciesSlug ? [speciesSlug] : []);
            char._rarSet = U.buildNormalizedSet(char.rar_t);
            char._groupSet = U.buildNormalizedSet(char.group_en);
            char._eventSet = U.buildNormalizedSet(charAllEvents);
            char._questSet = U.buildNormalizedSet(char.quests);
            char._gimmickSet = U.buildNormalizedSet(char.gimmick_en);
            char._acqSet = U.buildNormalizedSet(char.acq);
            char._axisSet = U.buildNormalizedSet(char.axis);
            char._trait1Set = U.buildNormalizedSet(char.trait1_en);
            char._trait2Set = U.buildNormalizedSet(char.trait2_en);
            char._blessingSet = U.buildNormalizedSet(char.blessing_en);
            char._priStr = char.pri ? String(char.pri) : '';
            char._rowHtml = null;
        }

        // name_ruby の日本語ロケール順位を事前計算（同値には同一ランクを付与して第2ソートと完全一致させる）
        const uniqueRubies = Array.from(new Set(characters.map(c => String(c.name_ruby ?? ''))));
        uniqueRubies.sort(U.compareJa);
        const rubyRankMap = new Map();
        let rank = 0;
        for (let i = 0; i < uniqueRubies.length; i++) {
            if (i > 0 && U.compareJa(uniqueRubies[i - 1], uniqueRubies[i]) !== 0) {
                rank++;
            }
            rubyRankMap.set(uniqueRubies[i], rank);
        }
        for (let i = 0; i < characters.length; i++) {
            characters[i]._rubyRank = rubyRankMap.get(String(characters[i].name_ruby ?? ''));
        }

        return characters;
    }

    function collectSearchState(targetForm) {
        const form = U.resolveActiveSearchForm(targetForm);
        const scope = form || document;
        const sInput = scope.querySelector('input[name="s"]') || document.getElementById('s');
        const charInput = scope.querySelector('input[name="search_char"]');
        const cvInput = scope.querySelector('input[name="tx_cv"]');

        const hasSkillScopeInputs = Boolean(scope.querySelector && scope.querySelector('input[name="scope_skill[]"]'));
        const hasTraitScopeInputs = Boolean(scope.querySelector && scope.querySelector('input[name="scope_trait[]"]'));

        return {
            searchMode: U.getRelationValue('string_match_target', 'OR', scope) === 'AND' ? 'char' : 'freeword',
            rawKeyword: sInput ? sInput.value : '',
            includeTraitStatusResistance: Boolean(scope.querySelector('input[name="include_trait_status_resistance"]:checked')),
            rawSearchChar: charInput ? charInput.value : '',
            rawSearchCv: cvInput ? cvInput.value : '',
            checkedAxises: U.getCheckedValues('input[name="tx_axis[]"]:checked', scope),
            checkedAttrs: U.getCheckedValues('input[name="tx_attr[]"]:checked', scope),
            checkedSpecies: U.getCheckedValues('input[name="tx_species[]"]:checked', scope),
            checkedRarities: U.getCheckedValues('input[name="tx_rarity[]"]:checked', scope),
            checkedGroups: U.getCheckedValues('input[name="tx_group[]"]:checked', scope),
            checkedEvents: U.getCheckedValues('input[name="tx_event[]"]:checked', scope),
            checkedQuests: U.getCheckedValues('input[name="tx_quest[]"]:checked', scope),
            checkedGimmicks: U.getCheckedValues('input[name="tx_gimmick[]"]:checked', scope),
            checkedPriorities: U.getCheckedValues('input[name="tx_priority[]"]:checked', scope),
            checkedAcqs: U.getCheckedValues('input[name="tx_acq[]"]:checked', scope),
            checkedSkillTags: U.getCheckedValues('input[name="tx_skill_tags[]"]:checked', scope),
            checkedSkillScopes: U.getCheckedValues('input[name="scope_skill[]"]:checked', scope),
            hasSkillScopeInputs,
            checkedTraitTags: U.getCheckedValues('input[name="tx_trait_tags[]"]:checked', scope),
            checkedTraitScopes: U.getCheckedValues('input[name="scope_trait[]"]:checked', scope),
            hasTraitScopeInputs,
            relAxis: U.getRelationValue('tx_axis_relation', 'OR', scope),
            relGroup: U.getRelationValue('tx_group_relation', 'OR', scope),
            relEvent: U.getRelationValue('tx_event_relation', 'OR', scope),
            relQuest: U.getRelationValue('tx_quest_relation', 'OR', scope),
            relGimmick: U.getRelationValue('tx_gimmick_relation', 'OR', scope),
            relAcq: U.getRelationValue('tx_acq_relation', 'OR', scope),
            relAttr: U.getRelationValue('tx_attr_relation', 'OR', scope),
            subAttrToggle: U.getRelationValue('tx_attr_sub', 'OR', scope),
            relSpecies: U.getRelationValue('tx_species_relation', 'OR', scope),
            relRarity: U.getRelationValue('tx_rarity_relation', 'OR', scope),
            relSkillTags: U.getRelationValue('tx_skill_tags_relation', 'OR', scope),
            relTraitTags: U.getRelationValue('tx_trait_tags_relation', 'OR', scope),
            relChar: U.getRelationValue('search_char_relation', 'AND', scope),
            leaderConditions: win.collectLeaderSearchConditions ? win.collectLeaderSearchConditions(form) : []
        };
    }

    function filterCharacterList(characters, state) {
        if (!Array.isArray(characters) || characters.length === 0) return [];
        if (characters[0]._kwBase === undefined) {
            prepareSearchIndex(characters);
        }

        const keyword = U.normalizeForSearch(state.rawKeyword);
        const keywordTerms = keyword ? keyword.split(/\s+/u).filter(Boolean) : [];
        const parsedKeywordTerms = keywordTerms.map(term => {
            const normTerm = U.normalizeForSearch(term);
            const rawTerm = U.normalizeRawForSearch(term);
            return {
                normTerm,
                isAmpOnly: rawTerm === '&' || rawTerm === '＆'
            };
        });
        const includeTraitStatusResistance = Boolean(state.includeTraitStatusResistance);

        const searchChar = U.normalizeForSearch(state.rawSearchChar);
        const targetChars = searchChar
            ? Array.from(new Set(searchChar)).filter(c => c.trim() !== '' && c !== ',' && c !== '、')
            : [];
        const uniqueTargetCharTokens = targetChars.length > 0
            ? U.prepareSearchTokens(Array.from(new Set(targetChars.filter(v => v !== null && v !== undefined && String(v).trim() !== ''))))
            : [];

        const searchCv = U.normalizeForSearch(state.rawSearchCv);

        const attrTokens = U.prepareSearchTokens(state.checkedAttrs);
        const speciesTokens = U.prepareSearchTokens(state.checkedSpecies);
        const rarityTokens = U.prepareSearchTokens(state.checkedRarities);
        const groupTokens = U.prepareSearchTokens(state.checkedGroups);
        const eventTokens = U.prepareSearchTokens(state.checkedEvents);
        const questTokens = U.prepareSearchTokens(state.checkedQuests);
        const gimmickTokens = U.prepareSearchTokens(state.checkedGimmicks);
        const uniqueGimmickTokens = gimmickTokens.length > 0
            ? U.prepareSearchTokens(Array.from(new Set(state.checkedGimmicks.filter(v => v !== null && v !== undefined && String(v).trim() !== ''))))
            : [];
        const acqTokens = U.prepareSearchTokens(state.checkedAcqs);
        const axisTokens = U.prepareSearchTokens(state.checkedAxises);
        const prioritySet = state.checkedPriorities && state.checkedPriorities.length > 0
            ? new Set(state.checkedPriorities)
            : null;

        const checkedSkillTags = state.checkedSkillTags || [];
        const checkedSkillScopes = state.checkedSkillScopes || [];
        const hasSkillTags = checkedSkillTags.length > 0;
        const hasSkillScopes = checkedSkillScopes.length > 0;
        const hasScopeWaza = checkedSkillScopes.includes('waza');
        const hasScopeSugo = checkedSkillScopes.includes('sugo');
        const hasScopeKoto = checkedSkillScopes.includes('kotowaza');
        const skillTagNeedles = hasSkillTags ? checkedSkillTags.map(tag => ` ${tag} `) : [];

        const checkedTraitTags = state.checkedTraitTags || [];
        const checkedTraitScopes = state.checkedTraitScopes || [];
        const hasTraitTags = checkedTraitTags.length > 0;
        const hasTraitScopes = checkedTraitScopes.length > 0;
        const hasScopeT1 = checkedTraitScopes.includes('t1');
        const hasScopeT2 = checkedTraitScopes.includes('t2');
        const hasScopeBlessing = checkedTraitScopes.includes('blessing');
        const traitTagTokens = hasTraitTags
            ? checkedTraitTags.map(tag => {
                const nt = U.normalizeTraitTagValue(tag);
                return nt ? U.prepareSearchToken(nt) : null;
            })
            : [];

        const leaderConditions = Array.isArray(state.leaderConditions) ? state.leaderConditions : [];
        const hasLeaderSearch = leaderConditions.length > 0;

        return characters.filter(char => {
            // 属性フィルター
            if (attrTokens.length > 0) {
                const targetAttrSet = state.subAttrToggle === 'OR' ? char._attrCombinedSet : char._attrMainSet;
                if (!U.checkRelationWithSet(attrTokens, targetAttrSet, state.relAttr)) return false;
            }

            // フリーワード検索
            if (parsedKeywordTerms.length > 0) {
                for (let i = 0; i < parsedKeywordTerms.length; i++) {
                    const t = parsedKeywordTerms[i];
                    let matched = char._kwBase.includes(t.normTerm);
                    if (!matched && includeTraitStatusResistance) {
                        matched = char._kwTraitResist.includes(t.normTerm);
                    }
                    if (!matched && t.isAmpOnly) {
                        matched = char._hasAmpBase || (includeTraitStatusResistance && char._hasAmpTrait);
                    }
                    if (!matched) return false;
                }
            }

            // CV
            if (searchCv) {
                if (!char._cvNorm || !char._cvNorm.includes(searchCv)) return false;
            }

            // 使用可能文字
            if (uniqueTargetCharTokens.length > 0) {
                const matchedCount = U.countMatchedTokensInSet(uniqueTargetCharTokens, char._charSet);
                U.setMatchCount(char, 'char', matchedCount);
                char._charMatchCount = matchedCount; // 互換用: マッチ数を保存
                if (matchedCount === 0) return false;
            }

            // 各種タグ・タクソノミー
            if (speciesTokens.length > 0 && !U.checkRelationWithSet(speciesTokens, char._speciesSet, state.relSpecies)) return false;
            if (rarityTokens.length > 0 && !U.checkRelationWithSet(rarityTokens, char._rarSet, state.relRarity)) return false;
            if (groupTokens.length > 0 && !U.checkRelationWithSet(groupTokens, char._groupSet, state.relGroup)) return false;
            if (eventTokens.length > 0 && !U.checkRelationWithSet(eventTokens, char._eventSet, state.relEvent)) return false;
            if (questTokens.length > 0 && !U.checkRelationWithSet(questTokens, char._questSet, state.relQuest)) return false;
            if (gimmickTokens.length > 0) {
                if (!U.checkRelationWithSet(gimmickTokens, char._gimmickSet, state.relGimmick)) return false;
                const matchedGimmickCount = U.countMatchedTokensInSet(uniqueGimmickTokens, char._gimmickSet);
                U.setMatchCount(char, 'gimmick', matchedGimmickCount);
                char._gimmickMatchCount = matchedGimmickCount;
            }
            if (acqTokens.length > 0 && !U.checkRelationWithSet(acqTokens, char._acqSet, state.relAcq)) return false;
            if (axisTokens.length > 0 && !U.checkRelationWithSet(axisTokens, char._axisSet, state.relAxis)) return false;

            if (prioritySet) {
                if (!prioritySet.has(char._priStr)) return false;
            }

            // わざ・すごわざ・コトワザ
            if (hasSkillTags) {
                if (!hasSkillScopes) return false;
                let hasMatch = state.relSkillTags === 'AND';
                for (let i = 0; i < skillTagNeedles.length; i++) {
                    const s = skillTagNeedles[i];
                    const m = (hasScopeWaza && char.waza_t && char.waza_t.includes(s)) ||
                        (hasScopeSugo && char.sugo_t && char.sugo_t.includes(s)) ||
                        (hasScopeKoto && char.koto_t && char.koto_t.includes(s));
                    if (state.relSkillTags === 'AND') {
                        if (!m) { hasMatch = false; break; }
                    } else {
                        if (m) { hasMatch = true; break; }
                    }
                }
                if (!hasMatch) return false;
            }

            // とくせい・祝福
            if (hasTraitTags) {
                if (!hasTraitScopes) return false;
                let hasMatch = state.relTraitTags === 'AND';
                for (let i = 0; i < traitTagTokens.length; i++) {
                    const token = traitTagTokens[i];
                    const m = token ? (
                        (hasScopeT1 && U.matchTokenInSet(char._trait1Set, token)) ||
                        (hasScopeT2 && U.matchTokenInSet(char._trait2Set, token)) ||
                        (hasScopeBlessing && U.matchTokenInSet(char._blessingSet, token))
                    ) : false;
                    if (state.relTraitTags === 'AND') {
                        if (!m) { hasMatch = false; break; }
                    } else {
                        if (m) { hasMatch = true; break; }
                    }
                }
                if (!hasMatch) return false;
            }

            // リーダー検索
            if (hasLeaderSearch) {
                if (!char.leader || char.leader.length === 0) return false;

                const matchAnyCondition = leaderConditions.some(condition => {
                    if (condition && condition.isNewLeaderQuery) {
                        return L.matchLeaderCharacter(char, condition);
                    }
                    return char.leader.some(ldrEff => L.matchLeaderEffect(ldrEff, condition));
                });

                if (!matchAnyCondition) return false;
            }

            return true;
        });
    }

    KotoEngine.filter = {
        prepareSearchIndex,
        collectSearchState,
        filterCharacterList
    };
})(window);
