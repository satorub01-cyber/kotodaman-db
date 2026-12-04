<?php
/*
Template Name: キャラクター一覧表
*/

// ▼▼▼ 追加・修正ポイント ▼▼▼
// 検索経由で来た場合、メインクエリ ($wp_query) には既に検索結果が入っています。
// それを優先して利用するようにします。
global $wp_query;
$the_query = $wp_query; // デフォルトはメインクエリ

// もし検索じゃなくて普通に一覧ページを開いたときは、独自クエリを作る準備
if (!is_search() && !isset($_GET['tx_attr'])) {
    // 必要であればここで初期化
}
// ▲▲▲ 追加・修正ポイント終わり ▲▲▲
?>
<?php
// Add 'is-search-page' class to body if it's a character search result page
if (function_exists('koto_is_character_search_page') ? koto_is_character_search_page() : is_post_type_archive('character')) {
    add_filter('body_class', function($classes) {
        return array_merge($classes, ['is-search-page']);
    });
}
get_header();
?>
<div class="koto-archive-container">

    <header class="archive-header">
        <h1 class="archive-title">検索結果</h1>
    </header>

    <div class="character-search-box">
        <?php get_search_form(); ?>
    </div>
    <?php
    // ★設定読み込み (chara-list-functions.php で定義)
    $config = koto_get_column_config();

    // ▼▼▼ 差し替え：JS用ソートリンク生成ヘルパー ▼▼▼
    $get_sort_link = function ($key, $label) {
        // 初期状態は薄い下向き矢印
        $arrow_html = '<span class="sort-arrow faint">▼</span>';
        $safe_key = esc_attr($key);

        // href="#" でページ遷移を防ぎ、JS操作用のクラス「js-sort-link」と、ソート対象の「data-sort-key」を付与
        return "<a href='#' class='sort-link js-sort-link' data-sort-key='{$safe_key}'>{$label}{$arrow_html}</a>";
    };
    // ▲▲▲ 差し替えここまで ▲▲▲
    ?>

    <?php
    $column_categories = function_exists('koto_get_column_category_labels')
        ? koto_get_column_category_labels()
        : [
            'basic'       => '基本情報',
            'status'      => 'ステータス・火力',
            'leader_buff' => 'リーダー・バフ',
            'acquisition' => '所属・入手・クエスト',
        ];
    $grouped_columns = [];
    foreach ($column_categories as $cat_key => $cat_label) {
        $grouped_columns[$cat_key] = [];
    }
    foreach ($config as $key => $col) {
        // アイコンと名前は非表示にできないようにスキップ
        if ($key === 'icon' || $key === 'name') continue;
        $cat_key = $col['category'] ?? 'basic';
        if (!isset($column_categories[$cat_key])) {
            $cat_key = 'basic';
        }
        $grouped_columns[$cat_key][$key] = $col;
    }
    // 基本情報カテゴリはIDを末尾に寄せて主要列を探しやすくする
    if (isset($grouped_columns['basic']['id'])) {
        $id_col = $grouped_columns['basic']['id'];
        unset($grouped_columns['basic']['id']);
        $grouped_columns['basic']['id'] = $id_col;
    }
    ?>

    <details class="column-config-box" id="koto-column-config-box" open>
        <summary class="config-summary">
            <span class="config-summary-main">
                <span class="config-summary-title">表示列の設定</span>
                <span class="config-count-badge" id="koto-col-visible-count"></span>
            </span>
            <span class="config-summary-toggle" aria-hidden="true"></span>
        </summary>
        <div class="config-content">
            <div class="config-toolbar">
                <span class="config-help-text">押して表示／非表示を切替（破線枠＋「自動」は検索条件に連動して表示中）</span>
                <button type="button" class="config-reset-btn js-column-reset-btn">初期設定に戻す</button>
            </div>
            <div class="config-categories">
                <?php foreach ($column_categories as $cat_key => $cat_label): ?>
                    <?php if (empty($grouped_columns[$cat_key])) continue; ?>
                    <div class="config-category-group" data-category="<?php echo esc_attr($cat_key); ?>">
                        <div class="config-category-title"><?php echo esc_html($cat_label); ?></div>
                        <div class="config-chip-list">
                            <?php foreach ($grouped_columns[$cat_key] as $key => $col): ?>
                                <?php
                                $txt_label = $col['txt_label'] ?? strip_tags($col['label']);
                                $is_default_show = !empty($col['show']);
                                $is_checked = $is_default_show ? 'checked' : '';
                                ?>
                                <label class="col-toggle-chip<?php echo $is_default_show ? ' is-checked' : ''; ?>" data-col-class="<?php echo esc_attr($col['class']); ?>">
                                    <input type="checkbox" class="col-toggle"
                                        data-target="<?php echo esc_attr($col['class']); ?>"
                                        data-col-key="<?php echo esc_attr($key); ?>"
                                        data-col-category="<?php echo esc_attr($cat_key); ?>"
                                        data-default-show="<?php echo $is_default_show ? '1' : '0'; ?>"
                                        <?php echo $is_checked; ?>>
                                    <span class="col-toggle-chip-label"><?php echo esc_html($txt_label); ?></span>
                                </label>
                            <?php endforeach; ?>
                        </div>
                    </div>
                <?php endforeach; ?>
            </div>
        </div>
    </details>
    <script>
        try {
            if (localStorage.getItem('koto_column_panel_open') === '0') {
                var kotoColBox = document.getElementById('koto-column-config-box');
                if (kotoColBox) kotoColBox.open = false;
            }
        } catch (e) {}
    </script>

    <div class="search-hit-info" style="margin-bottom: 10px; font-weight: bold;">
        該当件数: <span id="hit-count-num">0</span> 件
    </div>

    <p class="scroll-hint-text">表は横にスクロールできます ➡</p>

    <div class="koto-table-wrapper">
        <table class="koto-chara-table">
            <thead>
                <tr>
                    <?php foreach ($config as $key => $col): ?>
                        <th class="<?php echo esc_attr(($col['header_class'] ?? '') . ' ' . $col['class']); ?>">
                            <?php
                            if (!empty($col['sort'])) {
                                // ソート可能な列
                                echo $get_sort_link($col['sort'], $col['label']);
                            } else {
                                // ソート不可の列
                                echo $col['label'];
                            }
                            ?>
                        </th>
                    <?php endforeach; ?>
                </tr>
            </thead>
            <tbody id="chara-list-body">
            </tbody>
        </table>
    </div>

    <div id="koto-load-more-wrap" class="koto-load-more-wrap is-hidden">
        <div id="koto-load-more-sentinel" class="koto-load-more-sentinel" aria-hidden="true"></div>
        <div class="koto-load-more-actions">
            <button type="button" id="koto-load-more-btn" class="koto-load-more-btn">さらに表示</button>
            <button type="button" id="koto-show-all-btn" class="koto-show-all-btn">すべて表示</button>
        </div>
    </div>

    <div id="loading-spinner" style="display:none; text-align:center; padding: 20px;">
        <span class="loading-dots">読み込み中</span>
    </div>
</div>
<?php get_footer(); ?>
<?php
$search_dir_path = get_stylesheet_directory() . '/lib/character-search';
$search_dir_uri = get_stylesheet_directory_uri() . '/lib/character-search';
$modules_manifest_path = $search_dir_path . '/engine/modules.json';
$default_engine_modules = [
    'engine/search-state.js',
    'engine/search-utils.js',
    'engine/leader-matcher.js',
    'engine/search-filter.js',
    'engine/search-sorter.js',
    'engine/search-renderer.js',
    'engine/url-sync.js',
    'engine/search-analytics.js',
    'search-engine.js',
];
$engine_modules = null;
if (file_exists($modules_manifest_path)) {
    $decoded_modules = json_decode((string) @file_get_contents($modules_manifest_path), true);
    if (is_array($decoded_modules) && !empty($decoded_modules)) {
        $engine_modules = $decoded_modules;
    }
}
if (!$engine_modules) {
    $engine_modules = $default_engine_modules;
}
$js_path = $search_dir_path . '/search-engine.js';
$version = file_exists($js_path) ? (@filemtime($js_path) ?: '1.0') : '1.0';
$json_path = $search_dir_path . '/all_characters_search.json';
$json_ver = file_exists($json_path) ? (@filemtime($json_path) ?: $version) : $version;
$base_json_url = function_exists('koto_json_generation_output_file_url')
    ? koto_json_generation_output_file_url('all_characters_search.json')
    : $search_dir_uri . '/all_characters_search.json';
$search_json_url = add_query_arg('v', $json_ver, $base_json_url);
$grp_map = koto_get_group_map();
$event_map = koto_get_event_map();
$suitable_quest_map = koto_get_suitable_quest_map();
$rarity_map = function_exists('koto_get_rarity_map') ? koto_get_rarity_map() : [];
$json_flags = JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT;
?>

<script>
    window.KOTO_SEARCH_JSON_URL = <?php echo wp_json_encode($search_json_url, $json_flags); ?>;
    window.KOTO_GROUP_MAP = <?php echo wp_json_encode($grp_map, $json_flags); ?>;
    window.KOTO_EVENT_MAP = <?php echo wp_json_encode($event_map, $json_flags); ?>;
    window.KOTO_SUITABLE_QUEST_MAP = <?php echo wp_json_encode($suitable_quest_map, $json_flags); ?>;
    window.KOTO_RARITY_MAP = <?php echo wp_json_encode($rarity_map, $json_flags); ?>;
    var KOTO_GROUP_MAP = window.KOTO_GROUP_MAP;
    var KOTO_EVENT_MAP = window.KOTO_EVENT_MAP;
    var KOTO_SUITABLE_QUEST_MAP = window.KOTO_SUITABLE_QUEST_MAP;
    var KOTO_RARITY_MAP = window.KOTO_RARITY_MAP;
</script>
<?php foreach ($engine_modules as $module_rel_path): ?>
    <?php
    $module_rel_path = ltrim((string) $module_rel_path, '/');
    $module_file_path = $search_dir_path . '/' . $module_rel_path;
    $module_ver = file_exists($module_file_path) ? (@filemtime($module_file_path) ?: $version) : $version;
    ?>
    <script src="<?php echo esc_url($search_dir_uri . '/' . $module_rel_path . '?v=' . $module_ver); ?>"></script>
<?php endforeach; ?>
<script>
    document.addEventListener('DOMContentLoaded', function() {
        const table = document.querySelector('.koto-chara-table');
        const configBox = document.getElementById('koto-column-config-box');
        const visibleCountEl = document.getElementById('koto-col-visible-count');
        const resetBtn = document.querySelector('.js-column-reset-btn');
        const checkboxes = Array.from(document.querySelectorAll('.col-toggle'));
        const storageKey = 'koto_column_settings';
        const panelStorageKey = 'koto_column_panel_open';
        const suppressedAutoCols = new Set();

        window.isAutoColumnSuppressed = (targetClass) => Boolean(targetClass && suppressedAutoCols.has(targetClass));

        const refreshDynamicColumns = () => {
            if (window.KotoSearchEngine && window.KotoSearchEngine.renderer && typeof window.KotoSearchEngine.renderer.updateDynamicColumns === 'function') {
                window.KotoSearchEngine.renderer.updateDynamicColumns();
            }
        };

        const safeStorageGet = (key) => {
            try {
                return localStorage.getItem(key);
            } catch (e) {
                return null;
            }
        };
        const safeStorageSet = (key, val) => {
            try {
                localStorage.setItem(key, val);
            } catch (e) {
                // プライベートブラウジング等は無視
            }
        };
        const safeStorageRemove = (key) => {
            try {
                localStorage.removeItem(key);
            } catch (e) {
                // 無視
            }
        };

        // 指定クラスの列を表示/非表示にする関数（テーブル1要素のCSSクラス切替）
        const toggleColumn = (targetClass, isVisible) => {
            if (!table || !targetClass) return;
            table.classList.toggle('hide-' + targetClass, !isVisible);
        };

        // 現在の手動ON列数を取得
        const getManualVisibleCount = () => checkboxes.filter(cb => cb.checked).length;

        // チップ見た目（ON/OFF・検索連動自動表示）と表示列数バッジを同期
        const syncColumnChipStates = () => {
            let manualCount = 0;
            let autoOnlyCount = 0;

            checkboxes.forEach(cb => {
                const chip = cb.closest('.col-toggle-chip');
                const targetClass = cb.dataset.target;
                const isManualOn = cb.checked;
                const isAutoActive = Boolean(table && targetClass && table.classList.contains('active-' + targetClass));

                if (isManualOn) {
                    manualCount++;
                } else if (isAutoActive) {
                    autoOnlyCount++;
                }

                if (chip) {
                    chip.classList.toggle('is-checked', isManualOn);
                    chip.classList.toggle('is-auto-visible', !isManualOn && isAutoActive);
                }
            });

            if (visibleCountEl) {
                const baseText = `${manualCount} / ${checkboxes.length}列表示`;
                visibleCountEl.textContent = autoOnlyCount > 0 ? `${baseText}（+自動${autoOnlyCount}）` : baseText;
            }
        };

        window.syncColumnChipStates = syncColumnChipStates;

        // ★修正ポイント：search-engine.js からも呼び出せるように window オブジェクトに入れる
        window.applyCurrentColumnSettings = () => {
            checkboxes.forEach(cb => {
                toggleColumn(cb.dataset.target, cb.checked);
            });
            syncColumnChipStates();
        };

        // 開閉状態の記憶（初期復元は </details> 直後の同期スクリプトでCLS防止済み・非同期toggle重複も除外）
        if (configBox) {
            let lastPanelOpenState = configBox.open ? '1' : '0';
            configBox.addEventListener('toggle', function() {
                const nextState = configBox.open ? '1' : '0';
                if (nextState === lastPanelOpenState) return;
                lastPanelOpenState = nextState;
                safeStorageSet(panelStorageKey, nextState);
            });
        }

        // 現在の列設定エントリ一覧を生成（GA4分析用）
        const collectColumnEntries = () => checkboxes.map(cb => ({
            columnKey: cb.dataset.colKey || cb.dataset.target || '',
            columnCategory: cb.dataset.colCategory || 'basic',
            isVisible: cb.checked,
            isDefaultVisible: cb.dataset.defaultShow === '1'
        }));

        // 設定読み込み
        const loadSettings = () => {
            const saved = safeStorageGet(storageKey);
            if (saved) {
                try {
                    const hiddenCols = JSON.parse(saved);
                    if (Array.isArray(hiddenCols)) {
                        checkboxes.forEach(cb => {
                            const target = cb.dataset.target;
                            const isVisible = !hiddenCols.includes(target);
                            cb.checked = isVisible;
                            toggleColumn(target, isVisible);
                        });
                        syncColumnChipStates();
                        return;
                    }
                } catch (e) {
                    safeStorageRemove(storageKey);
                }
            }
            checkboxes.forEach(cb => {
                toggleColumn(cb.dataset.target, cb.checked);
            });
            syncColumnChipStates();
        };

        // 設定保存
        const saveSettings = () => {
            const hiddenCols = [];
            checkboxes.forEach(cb => {
                if (!cb.checked) hiddenCols.push(cb.dataset.target);
            });
            safeStorageSet(storageKey, JSON.stringify(hiddenCols));
        };

        // 初期設定に戻す
        if (resetBtn) {
            resetBtn.addEventListener('click', function() {
                suppressedAutoCols.clear();
                checkboxes.forEach(cb => {
                    const defaultShow = cb.dataset.defaultShow === '1';
                    cb.checked = defaultShow;
                    toggleColumn(cb.dataset.target, defaultShow);
                });
                safeStorageRemove(storageKey);
                refreshDynamicColumns();
                syncColumnChipStates();

                if (typeof window.sendGA4ColumnToggleEvent === 'function') {
                    window.sendGA4ColumnToggleEvent({
                        columnKey: 'all',
                        columnCategory: 'all',
                        action: 'reset',
                        isDefaultVisible: true,
                        visibleColumnCount: getManualVisibleCount()
                    });
                }
            });
        }

        // イベントリスナー登録
        checkboxes.forEach(cb => {
            cb.addEventListener('change', function() {
                const targetClass = this.dataset.target || '';
                const chip = this.closest('.col-toggle-chip');
                const wasAutoVisible = Boolean(chip && chip.classList.contains('is-auto-visible'));
                const wasAutoActive = Boolean(table && targetClass && table.classList.contains('active-' + targetClass));
                let action = this.checked ? 'show' : 'hide';

                if (wasAutoVisible && this.checked) {
                    // 自動表示中（手動OFF）のチップを押した場合は非表示（ページ滞在中の自動表示を抑止）
                    this.checked = false;
                    action = 'hide';
                    if (targetClass) {
                        suppressedAutoCols.add(targetClass);
                        if (table) table.classList.remove('active-' + targetClass);
                    }
                    toggleColumn(targetClass, false);
                    syncColumnChipStates();
                } else if (!this.checked) {
                    // 手動ON → 非表示（検索連動中であれば自動表示も抑止して確実に隠す）
                    if (targetClass && wasAutoActive) {
                        suppressedAutoCols.add(targetClass);
                        if (table) table.classList.remove('active-' + targetClass);
                    }
                    toggleColumn(targetClass, false);
                    saveSettings();
                    syncColumnChipStates();
                } else {
                    // 非表示 → 手動ON（抑止を解除し、現在の検索連動状態も同期）
                    if (targetClass) {
                        suppressedAutoCols.delete(targetClass);
                    }
                    toggleColumn(targetClass, true);
                    saveSettings();
                    refreshDynamicColumns();
                    syncColumnChipStates();
                }

                if (typeof window.sendGA4ColumnToggleEvent === 'function') {
                    window.sendGA4ColumnToggleEvent({
                        columnKey: this.dataset.colKey || targetClass,
                        columnCategory: this.dataset.colCategory || 'basic',
                        action: action,
                        isDefaultVisible: this.dataset.defaultShow === '1',
                        visibleColumnCount: getManualVisibleCount()
                    });
                }
            });
        });

        // 初期実行 + デフォルトから変更して定着利用している列を1セッション1回計測
        loadSettings();
        if (typeof window.sendGA4ColumnStateEvents === 'function') {
            window.sendGA4ColumnStateEvents(collectColumnEntries());
        }
    });
</script>
