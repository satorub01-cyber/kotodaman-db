<?php
// =================================================================
//  ★Step 0: マスター設定 (ここですべてを管理する)
// =================================================================
function koto_get_column_category_labels()
{
    return [
        'basic'       => '基本情報',
        'status'      => 'ステータス・火力',
        'leader_buff' => 'リーダー・バフ',
        'acquisition' => '所属・入手・クエスト',
    ];
}

function koto_get_column_config()
{
    return [
        'icon' => [
            'label' => 'アイコン',
            'class' => 'col-icon',
            'sort'  => null,
            'show'  => true,
            'header_class' => 'th-icon',
            'related_filters' => []
        ],
        'id'   => [
            'label' => 'ID',
            'class' => 'col-id',
            'category' => 'basic',
            'sort'  => 'id',
            'show'  => false,
            'header_class' => 'th-id',
            'related_filters' => []
        ],
        'name' => [
            'label' => 'キャラ名',
            'class' => 'col-name',
            'sort'  => 'name_ruby',
            'type'  => 'CHAR',
            'show'  => true,
            'header_class' => 'th-name',
            'related_filters' => []
        ],
        'moji' => [
            'label' => '文字',
            'class' => 'col-moji',
            'category' => 'basic',
            'sort'  => null,
            'show'  => true,
            'header_class' => 'th-moji',
            'related_filters' => ['search_char']
        ],
        'moji_axis' => [
            'label' => '文字軸',
            'class' => 'col-moji-axis',
            'category' => 'basic',
            'sort'  => null,
            'show'  => false,
            'header_class' => 'th-moji-axis',
            'related_filters' => ['tx_axis[]']
        ],
        'attr' => [
            'label' => '属性',
            'class' => 'col-attr',
            'category' => 'basic',
            'sort'  => 'attr',
            'meta'  => '_sort_attr_index',
            'type'  => 'NUMERIC',
            'show'  => false,
            'header_class' => 'th-attr',
            'related_filters' => ['tx_attr[]']
        ],
        'species' => [
            'label' => '種族',
            'class' => 'col-species',
            'category' => 'basic',
            'sort'  => 'spe',
            'meta'  => '_sort_species_index',
            'type'  => 'NUMERIC',
            'show'  => false,
            'header_class' => 'th-species',
            'related_filters' => ['tx_species[]']
        ],
        'rarity' => [
            'label' => 'レアリティ',
            'class' => 'col-rarity',
            'category' => 'basic',
            'sort'  => 'rarity',
            'type'  => 'NUMERIC',
            'show'  => false,
            'header_class' => 'th-rarity',
            'related_filters' => ['tx_rarity[]']
        ],
        'group' => [
            'label' => 'グループ',
            'class' => 'col-group',
            'category' => 'acquisition',
            'sort'  => null,
            'show'  => false, // 基本は隠しておく
            'header_class' => 'th-group',
            'related_filters' => ['tx_group', 'tx_group[]'] // グループ検索と連動！
        ],
        'event' => [
            'label' => 'イベント',
            'class' => 'col-event',
            'category' => 'acquisition',
            'sort'  => null,
            'show'  => false, // 基本は隠しておく
            'header_class' => 'th-event',
            'related_filters' => ['tx_event', 'tx_event[]'] // イベント検索と連動！
        ],
        'sub_event' => [
            'label' => 'その他入手方法',
            'class' => 'col-sub-event',
            'category' => 'acquisition',
            'sort'  => null,
            'show'  => false,
            'header_class' => 'th-sub-event',
            'related_filters' => ['tx_event', 'tx_event[]']
        ],
        'guerilla_root' => [
            'label' => '強襲元',
            'class' => 'col-guerilla-root',
            'category' => 'acquisition',
            'sort'  => null,
            'show'  => false,
            'header_class' => 'th-guerilla-root',
            'related_filters' => ['tx_event', 'tx_event[]']
        ],
        'quest' => [
            'label' => '適正クエスト',
            'class' => 'col-quest',
            'category' => 'acquisition',
            'sort'  => null,
            'show'  => false,
            'header_class' => 'th-quest',
            'related_filters' => ['tx_quest', 'tx_quest[]'] // 適正クエスト検索と連動！
        ],
        'hp99' => [
            'label' => 'HP<span class="th-sub">99</span>',
            'txt_label' => 'HP(99)',
            'class' => 'col-hp99',
            'category' => 'status',
            'sort'  => 'hp99',
            'meta'  => '99_hp',
            'type'  => 'NUMERIC',
            'show'  => false,
            'header_class' => 'th-stat',
            'related_filters' => []
        ],
        'atk99' => [
            'label' => 'ATK<span class="th-sub">99</span>',
            'txt_label' => 'ATK(99)',
            'class' => 'col-atk99',
            'category' => 'status',
            'sort'  => 'atk99',
            'meta'  => '99_atk',
            'type'  => 'NUMERIC',
            'show'  => false,
            'header_class' => 'th-stat',
            'related_filters' => []
        ],
        'hp120' => [
            'label' => 'HP<span class="th-sub">120</span>',
            'txt_label' => 'HP(120)',
            'class' => 'col-hp120',
            'category' => 'status',
            'sort'  => 'hp120',
            'meta'  => '120_hp',
            'type'  => 'NUMERIC',
            'show'  => true,
            'header_class' => 'th-stat th-120',
            'related_filters' => []
        ],
        'atk120' => [
            'label' => 'ATK<span class="th-sub">120</span>',
            'txt_label' => 'ATK(120)',
            'class' => 'col-atk120',
            'category' => 'status',
            'sort'  => 'atk120',
            'meta'  => '120_atk',
            'type'  => 'NUMERIC',
            'show'  => true,
            'header_class' => 'th-stat th-120',
            'related_filters' => []
        ],
        'ls_hp' => [
            'label' => 'L HP', // 以前のコードに合わせて「最大」は外でつけるか、ここでつけるか。search-character.phpで調整済み
            'txt_label' => 'L HP',
            'class' => 'col-ls-hp',
            'category' => 'leader_buff',
            'sort'  => 'ls_hp',
            'meta'  => 'max_ls_hp',
            'type'  => 'NUMERIC',
            'show'  => false,
            'header_class' => 'th-stat',
            'related_filters' => ['leader_hp_val']
        ],
        'ls_atk' => [
            'label' => 'L ATK',
            'txt_label' => 'L ATK',
            'class' => 'col-ls-atk',
            'category' => 'leader_buff',
            'sort'  => 'ls_atk',
            'meta'  => 'max_ls_atk',
            'type'  => 'NUMERIC',
            'show'  => false,
            'header_class' => 'th-stat',
            'related_filters' => ['leader_atk_val']
        ],
        'ls_summary' => [
            'label' => 'Lサマリー',
            'txt_label' => 'リーダーサマリー',
            'class' => 'col-ls-summary',
            'category' => 'leader_buff',
            'sort'  => null,
            'show'  => false,
            'header_class' => 'th-ls-summary',
            'related_filters' => ['leader_search_active', 'leader_hp_val', 'leader_atk_val', 'leader_status_type[]']
        ],
        'buff_board' => [
            'label' => '盤バフ', // 短めに
            'txt_label' => '盤面バフ',
            'class' => 'col-buff-board',
            'category' => 'leader_buff',
            'sort'  => 'buff_board',
            'meta'  => 'buff_count_board_lv5',
            'type'  => 'NUMERIC',
            'show'  => false,
            'header_class' => 'th-buff',
            'related_filters' => []
        ],
        'buff_hand' => [
            'label' => '手バフ', // 短めに
            'txt_label' => '手札バフ',
            'class' => 'col-buff-hand',
            'category' => 'leader_buff',
            'sort'  => 'buff_hand',
            'meta'  => 'buff_count_hand_lv5',
            'type'  => 'NUMERIC',
            'show'  => false,
            'header_class' => 'th-buff',
            'related_filters' => []
        ],
        'debuff' => [
            'label' => 'デバフ',
            'class' => 'col-debuff',
            'category' => 'leader_buff',
            'sort'  => 'debuff',
            'meta'  => 'debuff_count_lv5',
            'type'  => 'NUMERIC',
            'show'  => false,
            'header_class' => 'th-debuff',
            'related_filters' => []
        ],
        'gimmick' => [
            'label' => 'ギミック',
            'class' => 'col-gimmick',
            'category' => 'basic',
            'sort'  => null,
            'meta'  => 'gimmick',
            'type'  => 'TEXT',
            'show'  => true,
            'header_class' => 'th-gimmick',
            'related_filters' => ['tx_gimmick[]']
        ],
        'cv' => [
            'label' => 'CV',
            'class' => 'col-cv',
            'category' => 'basic',
            'sort'  => null,
            'show'  => false,
            'header_class' => 'th-cv',
            'related_filters' => ['tx_cv']
        ],
        'acq' => [
            'label' => '入手',
            'class' => 'col-acq',
            'category' => 'acquisition',
            'sort'  => null,
            'show'  => false,
            'header_class' => 'th-acq',
            'related_filters' => []
        ],
        'date' => [
            'label' => '実装日',
            'class' => 'col-date',
            'category' => 'basic',
            'sort'  => 'date',
            'meta'  => 'impl_date',
            'type'  => 'DATE',
            'show'  => true,
            'header_class' => 'th-date',
            'related_filters' => []
        ],
        'power' => [
            'label' => '火力指数',
            'class' => 'col-power',
            'category' => 'status',
            'sort'  => 'firepower_index',
            'meta'  => 'firepower_index',
            'type'  => 'NUMERIC',
            'show'  => false,
            'header_class' => 'th-power',
            'related_filters' => []
        ],
        'heal' => [
            'label' => '回復指数',
            'class' => 'col-heal',
            'category' => 'status',
            'sort'  => 'healingpower_index',
            'meta'  => 'healingpower_index',
            'type'  => 'NUMERIC',
            'show'  => false,
            'header_class' => 'th-heal',
            'related_filters' => []
        ],
    ];
}

// =================================================================
//  ★Step 1: 共通ヘルパー (HTML生成用)
// =================================================================
if (!function_exists('koto_get_term_html_helper')) {
    function koto_get_term_html_helper($slug, $taxonomy, $type, $is_small = false, $prefix = '')
    {
        if (!$slug) return '';
        $term = get_term_by('slug', $slug, $taxonomy);
        if (!$term || is_wp_error($term)) return '';

        $class_name = 'koto-icon';
        if ($type === 'attr') $class_name = 'attr-icon-img';
        if ($type === 'species') $class_name = 'species-icon-img';
        if ($is_small) $class_name .= ' koto-icon-small';

        $html_content = function_exists('get_term_icon_html') ? get_term_icon_html($term, $class_name) : $term->name;

        // 画像タグを含まない場合（テキスト表示）の処理
        if (strpos($html_content, '<img') === false) {
            if ($type === 'gimmick') $html_content = "<span class='badge-gimmick'>{$term->name}</span>";
            elseif ($type === 'attr') $html_content = "<span class='attr-text attr-{$slug}'>{$prefix}{$term->name}</span>";
        } else {
            if ($prefix) $html_content = "<span class='icon-prefix'>{$prefix}</span>" . $html_content;
        }
        return "<a href='" . get_term_link($term) . "' class='term-link-wrapper'>{$html_content}</a>";
    }
}

if (!function_exists('koto_get_rarity_map')) {
    /**
     * レアリティタクソノミーのスラッグと表示名の対応表を取得する
     *
     * @return array<string, string>
     */
    function koto_get_rarity_map()
    {
        $rarity_terms = get_terms(['taxonomy' => 'rarity', 'hide_empty' => false]);
        $rarity_map = [];
        if (!is_wp_error($rarity_terms)) {
            foreach ($rarity_terms as $t) {
                $rarity_map[$t->slug] = $t->name;
            }
        }
        return $rarity_map;
    }
}

// =================================================================
//  ★Step 2: 検索処理はsearch-engine.jsで実装済みのため不要
// =================================================================
