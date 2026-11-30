// =========================================================
// コトダマンDB 検索エンジン：リーダー検索（対象＋補正＋条件照合）
// =========================================================
(function (win) {
    'use strict';

    const KotoEngine = win.KotoSearchEngine;
    const { LEADER_STATUS_KEYS } = KotoEngine.constants;
    const { normalizeForSearch, safeIncludes } = KotoEngine.utils;

    /**
     * 単一のリーダー効果(eff)が指定の単一ターゲット(type, slug)を対象に含むか判定する
     */
    function effCoversSingleTarget(eff, targetType, slug, options) {
        const tgts = Array.isArray(eff?.tgts) ? eff.tgts : [];
        if (tgts.length === 0) return false;

        const allowAllFallback = Boolean(options && options.allowAllFallback);
        const isAllQuery = Boolean(options && options.isAllQuery);

        if (allowAllFallback || isAllQuery) {
            if (tgts.some(t => t && t.ty === 'all')) {
                return true;
            }
        }

        return tgts.some(t => {
            if (!t || t.ty !== targetType || !Array.isArray(t.slgs) || t.slgs.length === 0) {
                return false;
            }
            if (targetType === 'group') {
                return safeIncludes(t.slgs, slug);
            }
            return t.slgs.includes(Number(slug)) || t.slgs.includes(slug);
        });
    }

    /**
     * キャラのリーダー効果群全体に対して、対象条件と効果述語を組み合わせて判定する
     */
    function checkEffectWithTarget(leaders, targetCond, effectPredicate, options) {
        const allowAllFallback = Boolean(options && options.allowAllFallback);
        const ignoreTarget = Boolean(options && options.ignoreTarget);

        if (!targetCond || !targetCond.active || ignoreTarget) {
            return leaders.some(ldr => {
                const effs = Array.isArray(ldr?.effs) ? ldr.effs : [];
                if (effs.length === 0) {
                    return effectPredicate(ldr, null);
                }
                return effs.some(eff => effectPredicate(ldr, eff));
            });
        }

        const slugs = Array.isArray(targetCond.slugs) ? targetCond.slugs : [];
        if (slugs.length === 0) return false;

        const matchSlug = (slug) => leaders.some(ldr =>
            (Array.isArray(ldr?.effs) ? ldr.effs : []).some(eff =>
                effectPredicate(ldr, eff) &&
                effCoversSingleTarget(eff, targetCond.type, slug, {
                    allowAllFallback,
                    isAllQuery: Boolean(targetCond.isAll)
                })
            )
        );

        if (targetCond.relation === 'AND') {
            return slugs.every(matchSlug);
        }
        return slugs.some(matchSlug);
    }

    /**
     * 状態異常耐性の all 対象効果について、編成条件(chara_num)の対象制約を満たすか判定する
     * - 検索対象種別（例: 属性検索時の属性条件）が編成条件にあれば、少なくとも1つ一致を要求する
     * - 異なる種別の編成条件（例: 属性検索時の種族条件）は制約しない
     */
    function doesLeaderStatusCondMatchTarget(ldr, targetCond) {
        if (!targetCond || !targetCond.active) return true;
        const slugs = Array.isArray(targetCond.slugs) ? targetCond.slugs : [];
        if (slugs.length === 0) return false;

        const condGroups = Array.isArray(ldr?.cond) ? ldr.cond : [];
        if (condGroups.length === 0) return true;

        return condGroups.some(group => {
            const condList = Array.isArray(group) ? group : [group];
            const groupCondSlugs = [];
            for (let i = 0; i < condList.length; i++) {
                const c = condList[i];
                if (!c || c.ty !== 'chara_num' || !Array.isArray(c.tgts)) continue;
                for (let j = 0; j < c.tgts.length; j++) {
                    const ct = c.tgts[j];
                    if (!ct || ct.ty !== targetCond.type || !Array.isArray(ct.slgs) || ct.slgs.length === 0) {
                        continue;
                    }
                    for (let k = 0; k < ct.slgs.length; k++) {
                        groupCondSlugs.push(ct.slgs[k]);
                    }
                }
            }

            if (groupCondSlugs.length === 0) return true;

            if (targetCond.type === 'group') {
                return slugs.some(s => safeIncludes(groupCondSlugs, s));
            }
            return slugs.some(s => groupCondSlugs.includes(Number(s)) || groupCondSlugs.includes(s));
        });
    }

    /**
     * 状態異常耐性効果を対象条件と組み合わせて判定する
     */
    function checkStatusEffectWithTarget(leaders, targetCond, effectPredicate) {
        if (!targetCond || !targetCond.active) {
            return checkEffectWithTarget(leaders, targetCond, effectPredicate, { allowAllFallback: false, ignoreTarget: false });
        }

        const matchedAllEff = leaders.some(ldr => {
            const effs = Array.isArray(ldr?.effs) ? ldr.effs : [];
            return effs.some(eff => {
                if (!effectPredicate(ldr, eff)) return false;
                const tgts = Array.isArray(eff?.tgts) ? eff.tgts : [];
                const hasAllTarget = tgts.some(t => t && t.ty === 'all');
                return hasAllTarget && doesLeaderStatusCondMatchTarget(ldr, targetCond);
            });
        });
        if (matchedAllEff) return true;

        return checkEffectWithTarget(leaders, targetCond, effectPredicate, { allowAllFallback: false, ignoreTarget: false });
    }

    /**
     * 状態異常耐性の効果値を取得する
     */
    function getLeaderStatusResistanceValue(vals, statusKey) {
        if (!vals || typeof vals !== 'object') return 0;
        if (statusKey === 'all') {
            if (vals.all !== undefined && vals.all !== null && vals.all !== '') {
                return Number(vals.all) || 0;
            }
            const allValues = LEADER_STATUS_KEYS.map(k => Number(vals[k] || 0));
            if (allValues.every(v => v > 0)) {
                return Math.min(...allValues);
            }
            return 0;
        }
        const direct = Number(vals[statusKey] || 0);
        if (direct > 0) return direct;
        return Number(vals.all || 0);
    }

    /**
     * 追加条件の1項目が、キャラ側の条件要素(c)に一致するか判定する
     */
    function matchSingleLeaderCondItem(c, ldr, condQuery) {
        if (!c || c.ty !== condQuery.type) return false;

        const tgts = Array.isArray(c.tgts) ? c.tgts : [];
        const hasTargetSlugs = Array.isArray(condQuery.targetSlugs) && condQuery.targetSlugs.length > 0;
        const hasNumVal = condQuery.numVal !== null && condQuery.numVal !== undefined && Number(condQuery.numVal) > 0;
        const textVal = String(condQuery.textVal || '').trim();

        if (hasTargetSlugs) {
            const matchingTgts = tgts.filter(ct => {
                if (!ct || ct.ty !== condQuery.targetType || !Array.isArray(ct.slgs) || ct.slgs.length === 0) {
                    return false;
                }
                return condQuery.targetSlugs.some(s =>
                    condQuery.targetType === 'group'
                        ? safeIncludes(ct.slgs, s)
                        : (ct.slgs.includes(Number(s)) || ct.slgs.includes(s))
                );
            });
            if (matchingTgts.length === 0) return false;
            if (hasNumVal && condQuery.type === 'chara_num') {
                return matchingTgts.some(ct => Number(ct.num) > 0 && Number(ct.num) <= Number(condQuery.numVal));
            }
            return true;
        }

        if (hasNumVal) {
            const maxAllowed = Number(condQuery.numVal);
            if (condQuery.type === 'chara_num') {
                return tgts.some(ct => Number(ct?.num) > 0 && Number(ct.num) <= maxAllowed);
            }
            if (condQuery.type === 'wave_count') {
                const valsMatch = Array.isArray(c.vals) && c.vals.some(v => Number(v) > 0 && Number(v) <= maxAllowed);
                const lmMatch = Number(ldr?.lm_wave) > 0 && Number(ldr.lm_wave) <= maxAllowed;
                return valsMatch || lmMatch;
            }
            return Array.isArray(c.vals) && c.vals.some(v => Number(v) > 0 && Number(v) <= maxAllowed);
        }

        if (textVal !== '') {
            const normText = normalizeForSearch(textVal);
            return Array.isArray(c.vals) && c.vals.some(v => normalizeForSearch(v).includes(normText));
        }

        return true;
    }

    /**
     * 新UIのリーダー検索クエリがキャラクターにマッチするか判定する
     * @param {Object} char - キャラクターデータ
     * @param {Object} query - collectLeaderSearchConditions() が返す新クエリオブジェクト
     * @returns {boolean}
     */
    function matchLeaderCharacter(char, query) {
        const leaders = Array.isArray(char?.leader) ? char.leader : [];
        if (leaders.length === 0 || !query) return false;

        const targetCond = query.target || { active: false };
        const hasHp = query.hp !== null && query.hp !== undefined && Number(query.hp) > 0;
        const hasAtk = query.atk !== null && query.atk !== undefined && Number(query.atk) > 0;
        const statuses = Array.isArray(query.statuses) ? query.statuses : [];
        const others = Array.isArray(query.others) ? query.others : [];
        const conditions = Array.isArray(query.conditions) ? query.conditions : [];

        // 1. HP
        if (hasHp) {
            const minHp = Number(query.hp);
            const ok = checkEffectWithTarget(
                leaders,
                targetCond,
                (ldr, eff) => (ldr.ty === 'fixed' || ldr.ty === 'per_unit') && Number(eff?.vals?.hp || 0) >= minHp,
                { allowAllFallback: false, ignoreTarget: false }
            );
            if (!ok) return false;
        }

        // 2. ATK
        if (hasAtk) {
            const minAtk = Number(query.atk);
            const ok = checkEffectWithTarget(
                leaders,
                targetCond,
                (ldr, eff) => (ldr.ty === 'fixed' || ldr.ty === 'per_unit') && Number(eff?.vals?.atk || 0) >= minAtk,
                { allowAllFallback: false, ignoreTarget: false }
            );
            if (!ok) return false;
        }

        // 3. 状態異常耐性（100以上は内部で100に丸め、all対象時は編成条件の対象制約を適用）
        for (let i = 0; i < statuses.length; i++) {
            const st = statuses[i];
            const rawMinVal = Number(st.minVal || 0);
            const minVal = rawMinVal > 0 ? Math.min(rawMinVal, 100) : 0;
            const ok = checkStatusEffectWithTarget(
                leaders,
                targetCond,
                (ldr, eff) => {
                    if (ldr.ty !== 'fixed' && ldr.ty !== 'per_unit') return false;
                    const val = getLeaderStatusResistanceValue(eff?.vals, st.status);
                    return minVal > 0 ? val >= minVal : val > 0;
                }
            );
            if (!ok) return false;
        }

        // 4. その他効果（exp_up は対象不問、それ以外は指定対象のみ）
        const buffMap = (typeof win !== 'undefined' && win.LEADER_CONSTANTS?.BUFF_TYPE_MAP) || {};
        for (let i = 0; i < others.length; i++) {
            const oth = others[i];
            const map = buffMap[oth.type];
            if (!map) return false;

            const minVal = Number(oth.minVal || 0);
            const ok = checkEffectWithTarget(
                leaders,
                targetCond,
                (ldr, eff) => {
                    const vals = eff?.vals || {};
                    if (map.matchBy === 'vals_key') {
                        if (ldr.ty !== 'fixed' && ldr.ty !== 'per_unit') return false;
                        const v = map.stat === 'crit_damage'
                            ? Number(vals.crit_damage ?? vals.critical_damage ?? 0)
                            : Number(vals[map.stat] || 0);
                        return minVal > 0 ? v >= minVal : v > 0;
                    }
                    if (map.matchBy === 'ty_or_vals') {
                        const v = Number(vals[map.stat] ?? ldr.oth_val ?? 0);
                        if (ldr.ty === map.ty) return minVal > 0 ? v >= minVal : true;
                        const valNum = Number(vals[map.stat] || 0);
                        if (valNum > 0) return minVal > 0 ? valNum >= minVal : true;
                        return false;
                    }
                    if (ldr.ty !== map.ty) return false;
                    if (minVal > 0) {
                        const v = Number((map.stat ? vals[map.stat] : undefined) ?? ldr.oth_val ?? 0);
                        return v >= minVal;
                    }
                    return true;
                },
                { allowAllFallback: false, ignoreTarget: Boolean(map.ignoreTarget) }
            );
            if (!ok) return false;
        }

        // 5. 対象のみが選択されていて効果が1つも入力されていない場合
        const hasAnyEffectFilter = hasHp || hasAtk || statuses.length > 0 || others.length > 0;
        if (!hasAnyEffectFilter && targetCond.active) {
            const ok = checkEffectWithTarget(
                leaders,
                targetCond,
                (ldr, eff) => Boolean(eff),
                { allowAllFallback: false, ignoreTarget: false }
            );
            if (!ok) return false;
        }

        // 6. 追加条件
        for (let i = 0; i < conditions.length; i++) {
            const condQuery = conditions[i];
            const matchedCond = leaders.some(ldr => {
                const condGroups = Array.isArray(ldr?.cond) ? ldr.cond : [];
                return condGroups.some(group => {
                    const condList = Array.isArray(group) ? group : [group];
                    return condList.some(c => matchSingleLeaderCondItem(c, ldr, condQuery));
                });
            });
            if (!matchedCond) return false;
        }

        return true;
    }

    /**
     * リーダー効果の対象（tgts）が検索条件にマッチするか判定
     * @param {Array} tgts - ldrEff.effs[0].tgts（対象配列）
     * @param {Object} searchTarget - 検索条件のtarget
     * @returns {boolean}
     */
    function matchLeaderTarget(tgts, searchTarget) {
        if (!tgts || tgts.length === 0) {
            return false;
        }

        // 検索条件が"all"の場合、tgtsに"all"が含まれていればOK
        if (searchTarget.type === 'all') {
            return tgts.some(t => t.ty === 'all');
        }

        // 検索条件と一致するtgtを探す
        return tgts.some(tgt => {
            if (tgt.ty !== searchTarget.type) {
                return false;
            }
            if (!tgt.slgs || tgt.slgs.length === 0) {
                return false;
            }
            // searchTarget.slugs が tgt.slgs の一部と一致すればOK（OR条件）
            return searchTarget.slugs.some(slug => tgt.slgs.includes(slug));
        });
    }

    /**
     * リーダー効果が検索条件にマッチするか判定（単一効果オブジェクト向け互換関数）
     * @param {Object} ldrEff - char.leader[] の1要素
     * @param {Object} condition - リーダー検索条件オブジェクト
     * @returns {boolean}
     */
    function matchLeaderEffect(ldrEff, condition) {
        const map = win.LEADER_CONSTANTS?.BUFF_TYPE_MAP?.[condition.raw?.type];

        if (condition.raw?.type && map) {
            if (map.matchBy === 'vals_key') {
                if (ldrEff.ty !== 'fixed' && ldrEff.ty !== 'per_unit') {
                    return false;
                }

                const vals = ldrEff.effs?.[0]?.vals;
                let statValue = null;
                if (map.stat === null) {
                    const specificStatus = condition.raw?.statusResistance;
                    if (specificStatus && vals) {
                        statValue = vals[specificStatus];
                    } else {
                        for (const key of LEADER_STATUS_KEYS) {
                            if (vals && vals[key]) {
                                statValue = vals[key];
                                break;
                            }
                        }
                    }
                } else {
                    statValue = vals?.[map.stat];
                }

                if (!vals || !statValue) {
                    return false;
                }

                if (condition.buffValue > 0 && statValue < condition.buffValue) {
                    return false;
                }
            } else {
                if (ldrEff.ty !== map.ty) {
                    return false;
                }
            }
        }

        const tgts = ldrEff.effs?.[0]?.tgts;

        if (map?.matchBy === 'vals_key') {
            if (!matchLeaderTarget(tgts, condition.target)) {
                return false;
            }
        } else if (map?.matchBy === 'ty') {
            if (tgts && tgts.length > 0) {
                if (!matchLeaderTarget(tgts, condition.target)) {
                    return false;
                }
            }
        } else {
            if (!matchLeaderTarget(tgts, condition.target)) {
                return false;
            }
        }

        return true;
    }

    KotoEngine.leader = {
        effCoversSingleTarget,
        checkEffectWithTarget,
        doesLeaderStatusCondMatchTarget,
        checkStatusEffectWithTarget,
        getLeaderStatusResistanceValue,
        matchSingleLeaderCondItem,
        matchLeaderCharacter,
        matchLeaderEffect,
        matchLeaderTarget
    };
})(window);
