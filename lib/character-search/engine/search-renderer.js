// =========================================================
// コトダマンDB 検索エンジン：行HTML生成・ハイライト・段階描画・動的列制御
// =========================================================
(function (win) {
    'use strict';

    const KotoEngine = win.KotoSearchEngine;
    const C = KotoEngine.constants;
    const S = KotoEngine.state;
    const { getGroupMap, getEventMap, getQuestMap } = KotoEngine.maps;
    const U = KotoEngine.utils;

    function formatLeaderSummaryHtml(char) {
        const leaders = Array.isArray(char?.leader) ? char.leader : [];
        if (leaders.length === 0) return '<span class="text-muted">-</span>';

        const groupMap = getGroupMap();
        const lines = [];

        for (let i = 0; i < leaders.length; i++) {
            const ldr = leaders[i];
            if (!ldr || (ldr.ty !== 'fixed' && ldr.ty !== 'per_unit')) continue;

            const effs = Array.isArray(ldr.effs) ? ldr.effs : [];
            for (let j = 0; j < effs.length; j++) {
                const eff = effs[j];
                const vals = eff?.vals;
                if (!vals || typeof vals !== 'object') continue;

                // HP・ATK・状態異常のみを抽出（その他効果は無視）
                const statParts = [];
                if (Number(vals.hp) > 0) statParts.push(`HP${vals.hp}`);
                if (Number(vals.atk) > 0) statParts.push(`ATK${vals.atk}`);
                for (const [statusKey, statusLabel] of Object.entries(C.LEADER_STATUS_NAME_MAP)) {
                    if (Number(vals[statusKey]) > 0) {
                        statParts.push(`${statusLabel}${vals[statusKey]}`);
                    }
                }
                if (statParts.length === 0) continue;

                // 対象ラベルの構築（具体対象があればそれを優先、なければ all → 全）
                const tgts = Array.isArray(eff.tgts) ? eff.tgts : [];
                const concreteLabels = [];
                let hasAllTarget = false;

                for (let k = 0; k < tgts.length; k++) {
                    const t = tgts[k];
                    if (!t) continue;
                    if (t.ty === 'all') {
                        hasAllTarget = true;
                        continue;
                    }
                    const slgs = Array.isArray(t.slgs) ? t.slgs : [];
                    for (let m = 0; m < slgs.length; m++) {
                        const slug = slgs[m];
                        if (t.ty === 'attr' && C.ATTR_MAP[slug]) {
                            concreteLabels.push(C.ATTR_MAP[slug].name);
                        } else if (t.ty === 'species' && C.SPECIES_MAP[slug]) {
                            concreteLabels.push(C.SPECIES_MAP[slug].name);
                        } else if (t.ty === 'group' && slug) {
                            let decoded = String(slug);
                            try { decoded = decodeURIComponent(decoded); } catch (e) { }
                            concreteLabels.push(groupMap[slug] || groupMap[decoded] || decoded);
                        }
                    }
                }

                const uniqueLabels = Array.from(new Set(concreteLabels));
                const targetText = uniqueLabels.length > 0
                    ? uniqueLabels.join('・')
                    : (hasAllTarget ? '全' : '');

                const targetHtml = targetText ? `<span class="ls-summary-target">${U.escapeHtml(targetText)}</span>` : '';
                const statsHtml = `<span class="ls-summary-vals">${U.escapeHtml(statParts.join(' '))}</span>`;
                lines.push(`<div class="ls-summary-line">${targetHtml}${statsHtml}</div>`);
            }
        }

        if (lines.length === 0) return '<span class="text-muted">-</span>';
        return lines.join('');
    }

    // 1キャラ分の行(<tr>)生成関数
    function createCharacterRowHtml(char, options) {
        const bypassCache = Boolean(options && options.bypassCache);
        if (!bypassCache && char._rowHtml) {
            return char._rowHtml;
        }

        const rawId = String(char.id ?? '');
        const safeId = U.escapeHtml(rawId);
        const link = `/character/${encodeURIComponent(rawId)}`;
        const rawName = String(char.name || '');
        const match = rawName.match(C.CHAR_NAME_DISP_REGEX);
        const dispName = U.escapeHtml(match ? (match[1] || match[2]) : rawName);
        const safeName = U.escapeHtml(rawName);
        const safeNameRuby = U.escapeHtml(char.name_ruby || '');

        const safeThumbUrl = U.sanitizeThumbUrl(char.thumb_url);
        const thumbHtml = safeThumbUrl
            ? `<img src="${U.escapeHtml(safeThumbUrl)}" class="chara-thumb" alt="${safeName}" loading="lazy" decoding="async" width="52" height="52">`
            : `<div class="no-img"></div>`;

        let charsHtml = '';
        if (char.chars && char.chars.length > 0) {
            charsHtml = char.chars.map(c => {
                const attrSlug = C.ATTR_MAP[c.attr] ? C.ATTR_MAP[c.attr].slug : 'none';
                let suffix = '';
                if (c.unlock === 'scopy') suffix = '<span class="char-suffix">(Sコ)</span>';
                if (c.unlock === 'schange') suffix = '<span class="char-suffix">(Sチ)</span>';
                if (c.unlock === 'sboth') suffix = '<span class="char-suffix">(Sコ・Sチ)</span>';

                const safeCharVal = U.escapeHtml(c.val);
                return `<a href="#" class="char-link-item js-quick-filter" data-name="search_char" data-value="${safeCharVal}"><span class="char-font attr-${attrSlug}">${safeCharVal}</span>${suffix}</a>`;
            }).join('');
        }

        const attrData = C.ATTR_MAP[char.attr] || { slug: 'none', name: '不明', icon: '' };
        let attrHtml = attrData.icon
            ? `<a href="#" class="js-quick-filter" data-name="tx_attr[]" data-value="${attrData.slug}"><img src="${attrData.icon}" class="attr-icon-img" alt="${attrData.name}"></a>`
            : `<a href="#" class="js-quick-filter" data-name="tx_attr[]" data-value="${attrData.slug}"><span class="attr-text attr-${attrData.slug}">${attrData.name}</span></a>`;

        if (char.sub_attrs && char.sub_attrs.length > 0) {
            char.sub_attrs.forEach(subId => {
                const subData = C.ATTR_MAP[subId];
                if (subData) {
                    attrHtml += subData.icon
                        ? `<img src="${subData.icon}" class="attr-icon-img koto-icon-small" alt="${subData.name}">`
                        : `<span class="attr-text attr-${subData.slug} koto-icon-small">${subData.name}</span>`;
                }
            });
        }

        const speciesData = C.SPECIES_MAP[char.spe] || { slug: 'none', name: '不明', icon: '' };
        const speciesHtml = speciesData.icon
            ? `<a href="#" class="js-quick-filter" data-name="tx_species[]" data-value="${speciesData.slug}"><img src="${speciesData.icon}" class="species-icon-img" alt="${speciesData.name}"></a>`
            : `<a href="#" class="js-quick-filter" data-name="tx_species[]" data-value="${speciesData.slug}"><span class="attr-text attr-${speciesData.slug}">${speciesData.name}</span></a>`;

        const rarityLabel = U.formatRarityLabel(char);
        const rarDetail = String(char.rar_d || '').trim();
        const rarNum = Number(char.rar);
        const rarityFilterValue = (rarDetail && rarDetail !== 'none')
            ? rarDetail
            : (Number.isFinite(rarNum) && rarNum > 0 ? String(rarNum) : '');
        const rarityHtml = rarityLabel
            ? (rarityFilterValue
                ? `<a href="#" class="js-quick-filter" data-name="tx_rarity[]" data-value="${U.escapeHtml(rarityFilterValue)}">${U.escapeHtml(rarityLabel)}</a>`
                : U.escapeHtml(rarityLabel))
            : '<span class="text-muted">-</span>';

        let gimmickHtml = '';
        const gimmickEnValues = Array.isArray(char.gimmick_en) ? char.gimmick_en : [];
        const gimmickJpValues = Array.isArray(char.gimmick_jp) ? char.gimmick_jp : [];
        if (gimmickJpValues.length > 0) {
            gimmickHtml = gimmickJpValues.map((name, index) => {
                const slug = gimmickEnValues[index] || '';
                return `<a href="#" class="js-quick-filter" data-name="tx_gimmick[]" data-value="${U.escapeHtml(slug)}"><span class="badge-gimmick">${U.escapeHtml(name)}</span></a>`;
            }).join('');
        }

        const valHp99 = U.formatNumber(char.hp99);
        const valAtk99 = U.formatNumber(char.atk99);
        const valHp120 = U.formatNumber(char.hp120);
        const valAtk120 = U.formatNumber(char.atk120);
        const lsHp = char.ls_hp && char.ls_hp != '0' ? `${U.escapeHtml(char.ls_hp)}%` : '<span class="text-muted">-</span>';
        const lsAtk = char.ls_atk && char.ls_atk != '0' ? `${U.escapeHtml(char.ls_atk)}%` : '<span class="text-muted">-</span>';
        const lsSummaryHtml = formatLeaderSummaryHtml(char);

        const buffBoard = U.getBuffDispHTML(char.bd_buff);
        const buffHand = U.getBuffDispHTML(char.hnd_buff);
        const debuff = U.getBuffDispHTML(char.debuf);

        const groupMap = getGroupMap();
        const eventMap = getEventMap();
        const questMap = getQuestMap();

        // グループ
        let groupHtml = '<span class="text-muted">-</span>';
        const groupEnValues = Array.isArray(char.group_en) ? char.group_en : [];
        const groupJpValues = Array.isArray(char.group_jp) ? char.group_jp : [];
        if (groupEnValues.length > 0) {
            groupHtml = groupEnValues.map((slug, index) => {
                let decoded = slug;
                try { decoded = decodeURIComponent(slug); } catch (e) { }
                const label = groupJpValues[index] || groupMap[decoded] || decoded;
                return `<a href="#" class="js-quick-filter" data-name="tx_group[]" data-value="${U.escapeHtml(slug)}">${U.escapeHtml(label)}</a>`;
            }).join('<br>');
        }

        // イベント
        let eventHtml = '<span class="text-muted">-</span>';
        if (char.events && char.events.length > 0) {
            eventHtml = char.events.map(slug => {
                let decoded = slug;
                try { decoded = decodeURIComponent(slug); } catch (e) { }
                const label = eventMap[slug] || eventMap[decoded] || decoded;
                return `<a href="#" class="js-quick-filter" data-name="tx_event[]" data-value="${U.escapeHtml(slug)}">${U.escapeHtml(label)}</a>`;
            }).join('<br>');
        }

        // その他入手方法
        let subEventHtml = '<span class="text-muted">-</span>';
        const charSubEvents = char['sub-event'] || char.sub_event || [];
        if (charSubEvents && charSubEvents.length > 0) {
            subEventHtml = charSubEvents.map(slug => {
                let decoded = slug;
                try { decoded = decodeURIComponent(slug); } catch (e) { }
                const label = eventMap[slug] || eventMap[decoded] || decoded;
                return `<a href="#" class="js-quick-filter" data-name="tx_event[]" data-value="${U.escapeHtml(slug)}">${U.escapeHtml(label)}</a>`;
            }).join('<br>');
        }

        // 強襲元
        let guerillaRootHtml = '<span class="text-muted">-</span>';
        const charGuerillaRoots = char.gerilla_root || char.guerilla_root || [];
        if (charGuerillaRoots && charGuerillaRoots.length > 0) {
            guerillaRootHtml = charGuerillaRoots.map(slug => {
                let decoded = slug;
                try { decoded = decodeURIComponent(slug); } catch (e) { }
                const label = eventMap[slug] || eventMap[decoded] || decoded;
                return `<a href="#" class="js-quick-filter" data-name="tx_event[]" data-value="${U.escapeHtml(slug)}">${U.escapeHtml(label)}</a>`;
            }).join('<br>');
        }

        let charAxisHtml = '';
        if (char.axis && Array.isArray(char.axis)) {
            charAxisHtml = char.axis.map(axis => U.escapeHtml(C.AXIS_MAP[axis] || axis)).join('、');
        } else if (char.axis) {
            charAxisHtml = U.escapeHtml(C.AXIS_MAP[char.axis] || char.axis);
        }

        // 適正クエスト
        let suitableQuestHtml = '<span class="text-muted">-</span>';
        if (char.quests && char.quests.length > 0) {
            suitableQuestHtml = char.quests.map(slug => {
                let decoded = slug;
                try { decoded = decodeURIComponent(slug); } catch (e) { }
                return `<a href="#" class="js-quick-filter" data-name="tx_quest[]" data-value="${U.escapeHtml(slug)}">${U.escapeHtml(questMap[decoded] || decoded)}</a>`;
            }).join('<br>');
        }

        const safeCv = U.escapeHtml(char.cv || '-');
        const safeAcq = U.escapeHtml(char.acq || '-');
        const safeDate = U.escapeHtml(char.date || '-');

        const html = `
    <tr data-id="${safeId}">
        <td class="td-icon col-icon"><a href="${link}" target="_blank" rel="noopener noreferrer">${thumbHtml}</a></td>
        <td class="td-id col-id">${safeId}</td>
        <td class="td-name col-name"><a href="${link}" class="chara-link" target="_blank" rel="noopener noreferrer">${dispName}</a><div class="name-ruby">${safeNameRuby}</div></td>

        <td class="td-moji col-moji"><div class="char-list">${charsHtml}</div></td>
        <td class="td-moji-axis col-moji-axis"><div class="char-list">${charAxisHtml}</div></td>
        <td class="td-attr col-attr"><div class="attr-box-row">${attrHtml}</div></td>
        <td class="td-species col-species">${speciesHtml}</td>
        <td class="td-rarity col-rarity">${rarityHtml}</td>
        <td class="td-group col-group">${groupHtml}</td>
        <td class="td-event col-event">${eventHtml}</td>
        <td class="td-sub-event col-sub-event">${subEventHtml}</td>
        <td class="td-guerilla-root col-guerilla-root">${guerillaRootHtml}</td>
        <td class="td-suitable-quest col-quest">${suitableQuestHtml}</td>
        <td class="td-stat hp-val col-hp99">${valHp99}</td>
        <td class="td-stat atk-val col-atk99">${valAtk99}</td>
        <td class="td-stat hp-val-120 col-hp120">${valHp120}</td>
        <td class="td-stat atk-val-120 col-atk120">${valAtk120}</td>

        <td class="td-stat ls-val col-ls-hp">${lsHp}</td>
        <td class="td-stat ls-val col-ls-atk">${lsAtk}</td>
        <td class="td-ls-summary col-ls-summary">${lsSummaryHtml}</td>

        <td class="td-buff buff-cell col-buff-board">${buffBoard}</td>
        <td class="td-buff buff-cell col-buff-hand">${buffHand}</td>
        <td class="td-debuff debuff-cell col-debuff">${debuff}</td>

        <td class="td-gimmick col-gimmick"><div class="gimmick-list">${gimmickHtml}</div></td>
        <td class="td-cv col-cv"><a href="#" class="js-quick-filter" data-name="tx_cv" data-value="${safeCv}">${safeCv}</a></td>
        <td class="td-acq col-acq">${safeAcq}</td>
        <td class="td-date col-date">${safeDate}</td>
        <td class="td-power col-power">${U.formatNumber(char.firepower_index)}</td>
        <td class="td-heal col-heal">${U.formatNumber(char.healingpower_index)}</td>
    </tr>
    `;

        if (!bypassCache) {
            char._rowHtml = html;
        }
        return html;
    }

    /**
     * 検索状態から文字・ギミック一致ハイライト用コンテキストを構築する純粋関数
     * @param {Object} state - collectSearchState() の戻り値
     * @returns {Object}
     */
    function buildSearchHighlightContext(state) {
        const s = state || {};
        const charNormSet = new Set();
        const charRawSet = new Set();

        const searchChar = U.normalizeForSearch(s.rawSearchChar || '');
        if (searchChar) {
            const targetChars = Array.from(new Set(Array.from(searchChar)))
                .filter(c => c.trim() !== '' && c !== ',' && c !== '、');
            targetChars.forEach(c => {
                const token = U.prepareSearchToken(c);
                if (token.norm) {
                    charNormSet.add(token.norm);
                    charNormSet.add(U.toHiraganaForMatch(token.norm));
                }
                if (token.raw) {
                    charRawSet.add(token.raw);
                    charRawSet.add(U.toHiraganaForMatch(token.raw));
                }
            });
        }

        const gimmickNormSet = new Set();
        const gimmickRawSet = new Set();
        const checkedGimmicks = Array.isArray(s.checkedGimmicks) ? s.checkedGimmicks : [];
        checkedGimmicks.forEach(g => {
            if (g == null || String(g).trim() === '') return;
            const token = U.prepareSearchToken(g);
            if (token.norm) gimmickNormSet.add(token.norm);
            if (token.raw) gimmickRawSet.add(token.raw);
        });

        const keyword = U.normalizeForSearch(s.rawKeyword || '');
        const keywordTerms = keyword
            ? keyword.split(/\s+/u).filter(t => t && t !== '&' && t !== '＆')
            : [];

        const hasCharHighlight = charNormSet.size > 0 || charRawSet.size > 0;
        const hasGimmickHighlight = gimmickNormSet.size > 0 || gimmickRawSet.size > 0 || keywordTerms.length > 0;

        return {
            charNormSet,
            charRawSet,
            gimmickNormSet,
            gimmickRawSet,
            keywordTerms,
            hasCharHighlight,
            hasGimmickHighlight,
            hasAnyHighlight: hasCharHighlight || hasGimmickHighlight
        };
    }

    function isCharHighlighted(charVal, ctx) {
        if (!ctx || !ctx.hasCharHighlight || charVal == null) return false;
        const token = U.prepareSearchToken(charVal);
        const hiraNorm = U.toHiraganaForMatch(token.norm);
        const hiraRaw = U.toHiraganaForMatch(token.raw);
        return ctx.charNormSet.has(token.norm) ||
            ctx.charNormSet.has(hiraNorm) ||
            ctx.charRawSet.has(token.raw) ||
            ctx.charRawSet.has(hiraRaw);
    }

    function isGimmickHighlighted(slug, jpName, ctx) {
        if (!ctx || !ctx.hasGimmickHighlight) return false;
        if (slug != null && String(slug).trim() !== '') {
            const token = U.prepareSearchToken(slug);
            if (ctx.gimmickNormSet.has(token.norm) || ctx.gimmickRawSet.has(token.raw)) {
                return true;
            }
        }
        // フリーワード照合は実検索インデックス（char._kwBase の gimmick_jp）と一致させ、英語スラッグへの誤反応を防ぐ
        if (ctx.keywordTerms.length > 0) {
            const normJp = U.normalizeForSearch(jpName || '');
            if (normJp) {
                for (let i = 0; i < ctx.keywordTerms.length; i++) {
                    if (normJp.includes(ctx.keywordTerms[i])) {
                        return true;
                    }
                }
            }
        }
        return false;
    }

    /**
     * 描画済み行要素（<tr> 配列または NodeList）に文字・ギミックの一致ハイライトクラスを適用する
     * （_rowHtml キャッシュを破壊せず新規チャンク行のみを高速処理）
     */
    function applySearchHighlightsToRows(rows, ctx) {
        if (!rows || !rows.length || !ctx || !ctx.hasAnyHighlight) return;

        for (let i = 0; i < rows.length; i++) {
            const row = rows[i];
            if (!row || typeof row.querySelectorAll !== 'function') continue;

            if (ctx.hasCharHighlight) {
                const charLinks = row.querySelectorAll('.td-moji .char-link-item');
                for (let j = 0; j < charLinks.length; j++) {
                    const el = charLinks[j];
                    const val = el.dataset ? el.dataset.value : (el.getAttribute ? el.getAttribute('data-value') : '');
                    if (isCharHighlighted(val, ctx)) {
                        el.classList.add('is-search-match');
                    }
                }
            }

            if (ctx.hasGimmickHighlight) {
                const gimmickLinks = row.querySelectorAll('.td-gimmick .js-quick-filter');
                for (let j = 0; j < gimmickLinks.length; j++) {
                    const link = gimmickLinks[j];
                    const slug = link.dataset ? link.dataset.value : (link.getAttribute ? link.getAttribute('data-value') : '');
                    const badge = link.querySelector ? link.querySelector('.badge-gimmick') : null;
                    const jpName = badge ? badge.textContent : link.textContent;
                    if (isGimmickHighlighted(slug, jpName, ctx)) {
                        link.classList.add('is-search-match');
                        if (badge && badge.classList) {
                            badge.classList.add('is-search-match');
                        }
                    }
                }
            }
        }
    }

    function buildRenderItems(chars, options) {
        if (!Array.isArray(chars) || chars.length === 0) return [];
        const activeCharMatchKey = (options && options.activeCharMatchKey !== undefined)
            ? options.activeCharMatchKey
            : U.getActiveCharMatchKey();
        const shouldRankByGimmick = (options && options.shouldRankByGimmick !== undefined)
            ? options.shouldRankByGimmick
            : Boolean(win._shouldRankByGimmickMatch);

        const groupKey = activeCharMatchKey ? activeCharMatchKey : (shouldRankByGimmick ? 'gimmick' : null);
        if (!groupKey) {
            return chars.map(char => ({ type: 'char', char }));
        }

        const groups = new Map();
        for (let i = 0; i < chars.length; i++) {
            const c = chars[i];
            const count = U.getMatchCount(c, groupKey) || 0;
            let bucket = groups.get(count);
            if (!bucket) {
                bucket = [];
                groups.set(count, bucket);
            }
            bucket.push(c);
        }

        const sortedCounts = Array.from(groups.keys()).sort((a, b) => b - a);
        const items = [];
        for (let i = 0; i < sortedCounts.length; i++) {
            const count = sortedCounts[i];
            const sectionChars = groups.get(count);
            const headerText = activeCharMatchKey
                ? `${count}文字含むキャラクター (${sectionChars.length}件)`
                : `${count}件のギミック一致キャラクター (${sectionChars.length}件)`;
            items.push({ type: 'section', text: headerText });
            for (let j = 0; j < sectionChars.length; j++) {
                items.push({ type: 'char', char: sectionChars[j] });
            }
        }
        return items;
    }

    function disconnectLoadMoreObserver() {
        if (S.loadMoreObserver) {
            S.loadMoreObserver.disconnect();
            S.loadMoreObserver = null;
        }
    }

    function updateLoadMoreControls() {
        const wrap = document.getElementById('koto-load-more-wrap');
        const loadMoreBtn = document.getElementById('koto-load-more-btn');
        const sentinel = document.getElementById('koto-load-more-sentinel');
        const remaining = S.totalRenderCharCount - S.renderedCharCount;

        if (!wrap) return;

        if (remaining <= 0 || S.renderedItemIndex >= S.currentRenderItems.length) {
            wrap.classList.add('is-hidden');
            disconnectLoadMoreObserver();
            return;
        }

        wrap.classList.remove('is-hidden');
        if (loadMoreBtn) {
            loadMoreBtn.textContent = `さらに表示（残り ${remaining} 件）`;
        }

        if (sentinel && typeof IntersectionObserver === 'function' && !S.loadMoreObserver) {
            S.loadMoreObserver = new IntersectionObserver(entries => {
                for (let i = 0; i < entries.length; i++) {
                    if (entries[i].isIntersecting) {
                        appendNextRenderChunk(C.RENDER_CHUNK_SIZE);
                        break;
                    }
                }
            }, { rootMargin: '300px 0px' });
            S.loadMoreObserver.observe(sentinel);
        }
    }

    function appendNextRenderChunk(charLimit) {
        const tbody = document.getElementById('chara-list-body');
        if (!tbody || S.renderedItemIndex >= S.currentRenderItems.length) {
            updateLoadMoreControls();
            return;
        }

        const limit = typeof charLimit === 'number' ? charLimit : C.RENDER_CHUNK_SIZE;
        const parts = [];
        let addedChars = 0;

        while (S.renderedItemIndex < S.currentRenderItems.length && addedChars < limit) {
            const item = S.currentRenderItems[S.renderedItemIndex];
            if (item.type === 'section') {
                parts.push(`<tr class="section-header"><td colspan="100%">${U.escapeHtml(item.text)}</td></tr>`);
            } else {
                parts.push(createCharacterRowHtml(item.char));
                addedChars++;
                S.renderedCharCount++;
            }
            S.renderedItemIndex++;
        }

        if (parts.length > 0) {
            const startIndex = tbody.children ? tbody.children.length : 0;
            const html = parts.join('');
            if (startIndex === 0) {
                tbody.innerHTML = html;
            } else {
                tbody.insertAdjacentHTML('beforeend', html);
            }

            if (S.currentHighlightContext && S.currentHighlightContext.hasAnyHighlight && tbody.children) {
                const addedRows = [];
                for (let i = startIndex; i < tbody.children.length; i++) {
                    addedRows.push(tbody.children[i]);
                }
                applySearchHighlightsToRows(addedRows, S.currentHighlightContext);
            }
        }

        updateLoadMoreControls();
    }

    // 動的な列表示切り替えロジック（テーブル1要素へのCSSクラス切替）
    function updateDynamicColumns(targetForm) {
        if (typeof kotoColumnConfig === 'undefined') return;
        const searchForm = U.resolveActiveSearchForm(targetForm);
        const table = document.querySelector('.koto-chara-table');
        if (!searchForm || !table) return;

        const activeFilter = new Set();
        const formElements = searchForm.querySelectorAll('input, select');

        formElements.forEach(el => {
            if (el.type === 'hidden') return;
            if (el.type === 'checkbox' || el.type === 'radio') {
                if (el.checked) activeFilter.add(el.name);
            } else if (el.type === 'number') {
                if (el.value.trim() !== '' && Number(el.value) > 0) activeFilter.add(el.name);
            } else if (el.type === 'text' || el.tagName === 'SELECT') {
                if (el.value.trim() !== '') activeFilter.add(el.name);
            }
        });

        if (typeof win.collectLeaderSearchConditions === 'function' && win.collectLeaderSearchConditions(searchForm).length > 0) {
            activeFilter.add('leader_search_active');
        }

        Object.values(kotoColumnConfig).forEach(config => {
            if (config.related_filters && Array.isArray(config.related_filters) && config.related_filters.length > 0 && config.class) {
                const isFilterActive = config.related_filters.some(filterName => {
                    const baseName = filterName.replace(/\[\]$/, '');
                    return activeFilter.has(filterName) || activeFilter.has(baseName) || activeFilter.has(baseName + '[]');
                });
                const isSuppressed = typeof win.isAutoColumnSuppressed === 'function' && win.isAutoColumnSuppressed(config.class);

                table.classList.toggle('active-' + config.class, isFilterActive && !isSuppressed);
            }
        });

        if (typeof win.syncColumnChipStates === 'function') {
            win.syncColumnChipStates();
        }
    }

    function renderTable(chars, targetForm) {
        const tbody = document.getElementById('chara-list-body');
        const spinner = document.getElementById('loading-spinner');

        const hitCountElements = document.querySelectorAll('#hit-count-num');
        hitCountElements.forEach(el => {
            el.textContent = chars.length;
        });

        disconnectLoadMoreObserver();

        if (!tbody) {
            if (spinner) spinner.style.display = 'none';
            return;
        }

        if (chars.length === 0) {
            S.currentRenderItems = [];
            S.renderedItemIndex = 0;
            S.renderedCharCount = 0;
            S.totalRenderCharCount = 0;
            tbody.innerHTML = '<tr><td colspan="100%" class="no-data">条件に一致するキャラクターが見つかりませんでした。</td></tr>';
            updateLoadMoreControls();
        } else {
            S.currentRenderItems = buildRenderItems(chars);
            S.renderedItemIndex = 0;
            S.renderedCharCount = 0;
            S.totalRenderCharCount = chars.length;
            tbody.innerHTML = '';
            appendNextRenderChunk(C.RENDER_CHUNK_SIZE);
        }

        if (spinner) spinner.style.display = 'none';

        try {
            if (typeof win.applyCurrentColumnSettings === 'function') {
                win.applyCurrentColumnSettings();
            }
            updateDynamicColumns(targetForm);
        } catch (err) {
            console.warn('列表示設定の更新中にエラーが発生しました:', err);
        }
    }

    KotoEngine.renderer = {
        formatLeaderSummaryHtml,
        createCharacterRowHtml,
        buildSearchHighlightContext,
        isCharHighlighted,
        isGimmickHighlighted,
        applySearchHighlightsToRows,
        buildRenderItems,
        disconnectLoadMoreObserver,
        updateLoadMoreControls,
        appendNextRenderChunk,
        updateDynamicColumns,
        renderTable
    };
})(window);
