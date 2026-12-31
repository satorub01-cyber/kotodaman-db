<?php
// =================================================================
//  コトダマン キャラクター詳細用 共通関数群
// =================================================================

/**
 * カスタムフィールド一括取得のキャッシュ関数
 * （get_field の個別呼び出しを減らして軽量化するため）
 *
 * @param int|null $post_id 投稿ID
 * @return array 取得したカスタムフィールドの配列
 */
function koto_get_post_fields($post_id = null)
{
    if (!$post_id) {
        $post_id = get_the_ID();
    }
    if (!$post_id) return [];

    static $fields_cache = [];
    if (!isset($fields_cache[$post_id])) {
        $fields_cache[$post_id] = get_fields($post_id) ?: [];
    }
    return $fields_cache[$post_id];
}

/**
 * キャッシュされたカスタムフィールドから指定キーの値を取得する
 *
 * @param string $field_key フィールドのキー名
 * @param int|null $post_id 投稿ID
 * @return mixed フィールドの値、存在しない場合はnull
 */
function koto_get_field_cached($field_key, $post_id = null)
{
    $fields = koto_get_post_fields($post_id);
    return isset($fields[$field_key]) ? $fields[$field_key] : null;
}

/**
 * キャラクターの代表所属グループ名を取得する
 *
 * @param int|null $post_id 投稿ID
 * @param string $default 未設定時のデフォルト表示名
 * @return string 代表グループ名
 */
function koto_get_primary_affiliation_name($post_id = null, $default = 'グループ条件')
{
    if (!$post_id) {
        $post_id = get_the_ID();
    }
    $affiliation_obj = $post_id ? koto_get_field_cached('affiliation', $post_id) : null;
    if (empty($affiliation_obj) && $post_id && function_exists('get_the_terms')) {
        $terms = get_the_terms($post_id, 'affiliation');
        if ($terms && !is_wp_error($terms)) {
            $affiliation_obj = $terms;
        }
    }

    $term_objs = [];
    if (!empty($affiliation_obj)) {
        $raw_list = is_array($affiliation_obj) ? $affiliation_obj : [$affiliation_obj];
        foreach ($raw_list as $aff) {
            if (is_wp_error($aff)) {
                continue;
            }
            if (is_object($aff) && isset($aff->name)) {
                $term_objs[] = $aff;
            } elseif (is_array($aff)) {
                if (!empty($aff['term_id']) && function_exists('get_term')) {
                    $t = get_term((int) $aff['term_id'], 'affiliation');
                    if ($t && !is_wp_error($t) && isset($t->name)) {
                        $term_objs[] = $t;
                        continue;
                    }
                }
                if (isset($aff['name'])) {
                    $term_objs[] = (object) [
                        'name'   => $aff['name'],
                        'slug'   => $aff['slug'] ?? '',
                        'parent' => $aff['parent'] ?? 0,
                    ];
                }
            } elseif (is_numeric($aff) && function_exists('get_term')) {
                $t = get_term((int) $aff, 'affiliation');
                if ($t && !is_wp_error($t) && isset($t->name)) {
                    $term_objs[] = $t;
                }
            }
        }
    }

    if (empty($term_objs)) {
        return $default;
    }

    $primary = function_exists('get_primary_affiliation_obj')
        ? get_primary_affiliation_obj($term_objs)
        : $term_objs[0];

    if (is_object($primary) && isset($primary->name) && trim((string) $primary->name) !== '') {
        return (string) $primary->name;
    }

    return $default;
}

/**
 * すごわざ発動条件ループ（sugo_cond_loop）を表示用テキストへ整形する共通ヘルパー
 *
 * @param array|null $sugo_cond_loop sugo_cond_loop 配列
 * @param string $style 'card'（すごわざカード青タグ用）または 'list'（祝福・とくせいカード行表示用）
 * @return string 整形済みテキスト
 */
function koto_format_sugo_cond_items($sugo_cond_loop, $style = 'list')
{
    $parts = [];
    if (!empty($sugo_cond_loop) && is_array($sugo_cond_loop)) {
        foreach ($sugo_cond_loop as $cond) {
            if (!is_array($cond)) {
                continue;
            }
            $type = $cond['sugo_cond_type'] ?? '';
            $val  = $cond['sugo_cond_val'] ?? '';

            switch ($type) {
                case 'char_count':
                    $parts[] = "{$val}文字以上";
                    break;
                case 'combo':
                    $parts[] = "{$val}コンボ以上";
                    break;
                case 'theme':
                    $parts[] = "テーマ「{$val}」";
                    break;
                case 'start_char':
                case 'end_char':
                case 'char_contain':
                    $formatted_vals = array_values(array_filter(array_map('trim', explode(',', (string) $val)), static function ($v) {
                        return $v !== '';
                    }));
                    if (empty($formatted_vals)) {
                        $quoted = "「{$val}」";
                    } else {
                        $quoted = implode('', array_map(static function ($v) {
                            return "「{$v}」";
                        }, $formatted_vals));
                    }
                    $prefix = ($style === 'card') ? '文字' : '';
                    if ($type === 'start_char') {
                        $suffix = ($style === 'card') ? 'で始まる' : 'から始まる';
                    } elseif ($type === 'end_char') {
                        $suffix = 'で終わる';
                    } else {
                        $suffix = 'を含む';
                    }
                    $parts[] = $prefix . $quoted . $suffix;
                    break;
            }
        }
    }

    if ($style === 'card') {
        return !empty($parts) ? implode(' <span class="cond-and"> </span> ', $parts) : '';
    }

    return !empty($parts) ? implode('、', $parts) : '条件';
}

/**
 * 1. 倍率詳細表のHTML生成
 *
 * @param array|null $table_group 倍率表のグループデータ
 * @param int|string|null $target_break_lv 対象の突破レベル
 * @param bool $show_break_col 突破数の列を表示するかどうか
 * @return string 生成されたHTML
 */
function get_koto_multiplier_table_html($table_group, $target_break_lv = null, $show_break_col = false)
{
    if (empty($table_group) || empty($table_group['use_maltiplier_table'])) {
        return '';
    }

    $rows = $table_group['maltiplier_table'];
    if (empty($rows)) return '';

    // 表示行フィルタリング
    $display_rows = [];
    foreach ($rows as $row) {
        $row_break = isset($row['break_count']) ? $row['break_count'] : '';
        if ($target_break_lv !== null && $row_break !== '') {
            if ((int)$row_break !== (int)$target_break_lv) continue;
        }
        $display_rows[] = $row;
    }

    if (empty($display_rows)) return '';

    // ヘッダー作成
    $type = $table_group['multi_cond_type']; // enemy, moji, both, target
    $headers = [];
    if ($show_break_col) $headers[] = '凸数';
    if ($type === 'enemy' || $type === 'both') $headers[] = '敵の数';
    if ($type === 'moji' || $type === 'both')  $headers[] = '文字数';
    if ($type === 'target') $headers[] = '対象';
    $headers[] = '倍率・補正';

    ob_start();
?>
    <div class="skill-multiplier-table mt-bottom-style">
        <div class="mt-title">▼ 倍率詳細</div>
        <table>
            <thead>
                <tr>
                    <?php foreach ($headers as $th): ?>
                        <th><?php echo esc_html($th); ?></th>
                    <?php endforeach; ?>
                </tr>
            </thead>
            <tbody>
                <?php foreach ($display_rows as $row):
                    $rate_val = isset($row['rate']) ? $row['rate'] : '';
                    if ($rate_val === '') $rate_val = '(未入力)';
                ?>
                    <tr>
                        <?php if ($show_break_col):
                            $bk = isset($row['break_count']) ? $row['break_count'] : '';
                            $bk_text = ($bk !== '') ? $bk . '凸' : '-';
                        ?>
                            <td class="mt-break"><?php echo esc_html($bk_text); ?></td>
                        <?php endif; ?>

                        <?php if ($type === 'enemy' || $type === 'both'): ?>
                            <td><?php echo esc_html($row['enemy_count']); ?>体</td>
                        <?php endif; ?>

                        <?php if ($type === 'moji' || $type === 'both'): ?>
                            <td><?php echo esc_html($row['moji_count']); ?>文字</td>
                        <?php endif; ?>

                        <?php if ($type === 'target'):
                            $target_label = '';
                            if (!empty($table_group['advantage_target']) && function_exists('get_koto_target_label')) {
                                $target_label = str_replace('の味方', '', get_koto_target_label($table_group['advantage_target']));
                            }
                            if (!$target_label) $target_label = '特定対象';
                        ?>
                            <td><?php echo esc_html($target_label); ?></td>
                        <?php endif; ?>

                        <td class="mt-rate"><?php echo esc_html($rate_val); ?></td>
                    </tr>
                <?php endforeach; ?>
            </tbody>
        </table>
    </div>
<?php
    return ob_get_clean();
}

/**
 * 2. 文字追加情報の取得関数
 *
 * @param string $trait_slug とくせいのスラッグ（unlock_place と照合）
 * @return array [追加文字テキスト, グループ条件テキスト] の配列
 */
function get_koto_add_moji_html($trait_slug)
{
    // 投稿IDを取得できるよう、関数内で呼び出すか引数で渡すのが一般的ですが、get_fieldは現在の投稿を参照します
    $moji_loop = koto_get_field_cached('available_moji_loop');
    $html_parts = [];
    $all_grp_cond_chars = [];
    $grp_html_parts = [];
    if ($moji_loop) {
        foreach ($moji_loop as $m) {
            // 変数を毎回初期化（前回のループの値が残らないように）
            $current_row_chars = [];
            $pt_html = '';

            if (isset($m['unlock_place']) && $m['unlock_place'] === $trait_slug) {
                $attr = isset($m['moji_attr']) ? $m['moji_attr'] : null;
                $slug = (is_object($attr) && isset($attr->slug)) ? $attr->slug : 'none';
                $chars = isset($m['available_moji']) ? $m['available_moji'] : null;
                $chars_array = [];
                if (is_array($chars)) $chars_array = $chars;
                elseif (is_object($chars)) $chars_array = [$chars];
                switch ($m['moji_group_cond']) {
                    case true:
                        foreach ($chars_array as $c_obj) {
                            if (isset($c_obj->name)) {
                                $all_grp_cond_chars[] = '<span class="char-font attr-' . esc_attr($slug) . '">' . esc_html($c_obj->name) . '</span>';
                            }
                        }
                        break;
                    case false:
                        if ($trait_slug === 'blessing' && !empty($m['unlock_need_point'])) {
                            $pt_html = "<span class='blessing-pt'>({$m['unlock_need_point']}pt)</span>";
                        }

                        foreach ($chars_array as $c_obj) {
                            if (isset($c_obj->name)) {
                                $current_row_chars[] = '<span class="char-font attr-' . esc_attr($slug) . '">' . esc_html($c_obj->name) . '</span>';
                            }
                        }
                        break;
                }
                if (!empty($current_row_chars)) {
                    $html_parts[] = implode('・', $current_row_chars) . $pt_html;
                }
            }
        }
        if (!empty($all_grp_cond_chars)) {
            $affiliation_obj = koto_get_field_cached('affiliation');
            $affiliation_names = [];
            if ($affiliation_obj) {
                $aff_array = is_array($affiliation_obj) ? $affiliation_obj : [$affiliation_obj];
                foreach ($aff_array as $aff) {
                    if (is_object($aff) && isset($aff->name)) {
                        $affiliation_names[] = $aff->name;
                    } elseif (is_array($aff) && isset($aff['name'])) {
                        $affiliation_names[] = $aff['name'];
                    } elseif (is_numeric($aff)) {
                        $t = get_term($aff, 'affiliation');
                        if ($t && !is_wp_error($t)) {
                            $affiliation_names[] = $t->name;
                        }
                    }
                }
            }
            $affiliation_name = !empty($affiliation_names) ? implode('・', $affiliation_names) : 'グループ条件';
            $grp_html_parts[] = 'デッキ内に「' . esc_html($affiliation_name) . '」の味方がいるとき、文字' . implode('・', $all_grp_cond_chars) . 'を追加';
        }
    }
    if (!empty($html_parts) || !empty($grp_html_parts)) {
        $moji_prefix = !empty($html_parts) ? '追加文字：' : '';
        return [$moji_prefix . implode('・', $html_parts), implode('<br>', $grp_html_parts)];
    }
    return ['', ''];
}

/**
 * 3. 汎用とくせいテキスト生成関数
 *
 * @param array|null $row とくせいの行データ
 * @return string 生成されたとくせいテキスト
 */
function get_koto_trait_text_from_row($row)
{
    // ステータスマップ定義
    if (empty($row)) return '';
    $status_map = ['poison' => '毒', 'sleep' => '睡眠', 'curse' => '呪い', 'confusion' => '混乱', 'pollution' => '汚染', 'burn' => '炎上', 'remodel' => '改造', 'weakness' => '衰弱', 'mutation' => '変異', 'erasure' => '消去', 'all' => '全て'];
    // 1. 発動条件
    $cond_parts = [];
    $cond_loop = isset($row['condition_type_loop']) ? $row['condition_type_loop'] : null;

    if ($cond_loop && is_array($cond_loop)) {
        foreach ($cond_loop as $cond_item) {
            $c_type = $cond_item['condition_type'];
            $c_val    = $cond_item['condition_value'];
            $c_attrs  = isset($cond_item['condition_attr']) ? $cond_item['condition_attr'] : null;
            $c_groups = isset($cond_item['condition_group']) ? $cond_item['condition_group'] : null;

            if ($c_type && $c_type !== 'none') {
                switch ($c_type) {
                    case 'comb':
                        // 「～コンボ以上」
                        if ($c_val) $cond_parts[] = "{$c_val}コンボ以上";
                        break;

                    case 'hpcond':
                        // 「HP〇〇%以上/以下」
                        if ($c_val) {
                            $hp_detail = isset($cond_item['hp_cond_detail']) ? $cond_item['hp_cond_detail'] : 'more';
                            if ((float)$c_val >= 100 && $hp_detail !== 'less') {
                                $cond_parts[] = 'HPMAX';
                            } else {
                                $hp_label = '以上';
                                if ($hp_detail === 'less') {
                                    $hp_label = '以下';
                                } elseif ($hp_detail === 'just') {
                                    $hp_label = '';
                                }
                                $cond_parts[] = "HP{$c_val}%{$hp_label}";
                            }
                        }
                        break;

                    case 'attr':
                        // 「〇〇属性」
                        if ($c_attrs) {
                            $names = wp_list_pluck($c_attrs, 'name');
                            $cond_parts[] = implode('・', $names) . "属性";
                        }
                        break;

                    case 'group':
                        // 「デッキ内に〇〇がいる」
                        if ($c_groups) {
                            // ★追加: melody特例処理
                            $is_melody = false;
                            $check_groups = is_array($c_groups) ? $c_groups : [$c_groups];
                            foreach ($check_groups as $g) {
                                $g_slug = is_object($g) ? ($g->slug ?? '') : ($g['slug'] ?? '');
                                if ($g_slug === 'melody') {
                                    $is_melody = true;
                                    break;
                                }
                            }

                            if ($is_melody) {
                                $cond_parts[] = "デッキ内に「全の戦律」または「斬・砲・突・重・超・打の戦律」がいる";
                            } else {
                                $names = wp_list_pluck($c_groups, 'name');
                                $names = array_map(function ($item) {
                                    return "「{$item}」";
                                }, $names);
                                $cond_parts[] = "デッキ内に" . implode('・', $names) . "がいる";
                            }
                        }
                        break;

                    case 'moji_count':
                        $cond_val = $c_val ? $c_val : '（未入力）';
                        $cond_parts[] = "{$cond_val}文字以上";
                        break;

                    case 'theme':
                        // 「テーマ『〇〇』の言葉を作った」
                        if ($c_val) $cond_parts[] = "テーマ「{$c_val}」の言葉を作った";
                        break;

                    case 'char':
                        // 「文字『〇〇』」
                        if ($c_val) {
                            $clean_val = str_replace(array("\r", "\n"), '', $c_val);
                            $cond_parts[] = "文字「{$clean_val}」";
                        }
                        break;

                    case 'raid_battle':
                        // 「大討伐」
                        $cond_parts[] = "大討伐";
                        break;

                    case 'attacked':
                        // 「敵からの攻撃を受けた」
                        $cond_parts[] = "敵からの攻撃を受けた";
                        break;

                    case 'fuku_count':
                        // 「福〇〇以上」
                         $cond_parts[] = $c_val>=99 ? "満福" : "福{$c_val}以上";
                        break;

                    case 'other':
                        // 自由入力
                        if ($c_val) $cond_parts[] = $c_val;
                        break;
                }
            }
        }
    }

    // -----------------------------------------------------------
    // 文末の自動判定ロジック
    // -----------------------------------------------------------
    $cond_text = '';

    if (!empty($cond_parts)) {
        // 条件を「かつ」でつなぐ
        $joined = implode('かつ', $cond_parts);

        // 最後の1文字を取得
        $last_char = mb_substr($joined, -1);

        // 「の」が必要な文字リスト
        $nouns = ['上', '下', '伐', 'み', 'き', '%', '回', '体', '性', '字', '」','福','X'];

        if (in_array($last_char, $nouns)) {
            $cond_text = $joined . 'の時';
        } else {
            // 動詞系（受けた、いる、作った 等）
            $cond_text = $joined . '時';
        }
    }
    // 2. メイン効果
    $type = $row['trait_type'];
    $effect_text = '';

    $target_label = '';
    if (isset($row['target_field_group']) && function_exists('get_koto_target_label')) {
        $target_label = get_koto_target_label($row['target_field_group']);
    }
    $target_prefix = $target_label ? $target_label . 'の' : '';

    // 数値と単位
    $rate = isset($row['trait_rate']) ? $row['trait_rate'] : '';
    $rate_type = isset($row['rate_type']) ? $row['rate_type'] : '';
    $unit = ($rate_type === 'fixed') ? '' : '%';

    $per_unit_text = '';
    if (!empty($row['per_unit_tf'])) {
        $unit_target = '';
        if (isset($row['deck_ally_field_group']) && function_exists('get_koto_target_label')) {
            $unit_target = get_koto_target_label($row['deck_ally_field_group']);
            $unit_target = str_replace('の味方', '', $unit_target);
        }
        if (!$unit_target) $unit_target = '味方';
        $per_unit_text = "デッキ内の{$unit_target}1体につき";
    }

    $turn_val = $row['draw_triat_turn'] ?? ($row['draw_trait_turn'] ?? '');
    $turn_text = $turn_val ? "{$turn_val}ターンの間、" : "";

    // ギミックターム解決ヘルパー（WP_Term / ID / 配列のいずれにも対応）
    $resolve_gimmick_term = static function ($raw_gimmick) {
        $candidate = $raw_gimmick;
        if (is_array($candidate)) {
            $candidate = reset($candidate);
        }
        if (is_object($candidate) && isset($candidate->slug, $candidate->name)) {
            return $candidate;
        }
        if (is_numeric($candidate) && (int) $candidate > 0 && function_exists('get_term')) {
            $term = get_term((int) $candidate, 'gimmick');
            if ($term && !is_wp_error($term) && isset($term->slug, $term->name)) {
                return $term;
            }
        }
        return null;
    };

    switch ($type) {
        case 'gimmick':
            $term = $resolve_gimmick_term($row['gimmick'] ?? null);
            if ($term) {
                $gimmick_url = 'https://kotodaman-db.com/gimmick/' . esc_attr($term->slug);
                $effect_text = '<a href="' . $gimmick_url . '">' . esc_html($term->name) . '</a>';

                $super_txts = [];
                if (!empty($row['super_gimmick_healing'])) $super_txts[] = "回復量: {$row['super_gimmick_healing']}";
                if (strpos($term->name, 'ビリビリ') !== false) {
                    if (!empty($super_txts)) $effect_text .= " (" . implode(' / ', $super_txts) . ")";
                }
            }
            break;

        case 'damage_correction':
            $sub = $row['damage_correction'];
            $prefix = $per_unit_text ? $per_unit_text : '';

            if ($sub === 'oneself') {
                $oneself_target = $target_label !== '' ? $target_label : '自身';
                $effect_text = "{$prefix}{$oneself_target}の威力{$rate}%UP";
            } elseif ($sub === 'killer') $effect_text = "{$target_label}キラー{$rate}%";
            elseif ($sub === 'break_limit') {
                $limit = $row['limit_break_rate'];
                $effect_text = "{$prefix}自身のダメージ上限を+{$limit}";
            } elseif ($sub === 'single_shot') {
                $limit_txt = $row['limit_break_rate'] ? "ダメージ上限を+{$row['limit_break_rate']}" : '';
                $rate_txt = $rate > 0 ? "ダメージ{$rate}%UP" : '';
                $panctuation = ($rate_txt && $limit_txt) ? '、' : '';
                $effect_text = "{$target_prefix}単体単発攻撃の{$rate_txt}{$panctuation}{$limit_txt}";
            } elseif ($sub === 'week_killer') {
                $effect_text = "{$prefix}自身が弱点を突いた時のダメージ{$rate}%UP";
            }
            break;

        case 'status_up':
            $sub = $row['status_up'];
            $prefix = $per_unit_text ? $per_unit_text : '';
            if ($sub !== 'mitigation') {
                if (!str_contains($target_prefix, '自身')) {
                    $target_prefix = 'デッキ内の' . $target_prefix;
                }
            }
            if ($sub === 'resistance') {
                $res = $row['resistance'];
                if ($res === 'all') {
                    $res_name = '全ての状態異常';
                } else {
                    $res_name = isset($status_map[$res]) ? $status_map[$res] : $res;
                }
                $effect_text = "{$target_prefix}{$prefix}{$res_name}耐性{$rate}{$unit}";
            } elseif ($sub === 'dodge') {
                $effect_text = "{$target_prefix}心眼回避{$rate}{$unit}";
            } elseif ($sub === 'mitigation') {
                $target_prefix = str_replace('の', '', $target_prefix);
                $effect_text = "{$prefix}{$target_prefix}から受けるダメージを{$rate}{$unit}軽減";
            } elseif ($sub === 'critical_rate') {
                $effect_text = "{$target_prefix}{$prefix}クリティカル率{$rate}{$unit}UP";
            } elseif ($sub === 'critical_damage') {
                $effect_text = "{$target_prefix}{$prefix}クリティカル時のダメージ{$rate}{$unit}UP";
            } elseif ($sub === 'healing_effect') {
                $effect_text = "{$target_prefix}{$prefix}回復効果を{$rate}{$unit}UP";
            } else {
                $param = strtoupper($sub);
                $effect_text = "{$prefix}{$target_prefix}{$param}{$rate}{$unit}UP";
            }
            break;
        case 'on_play_eff':
            $turn_text = '';
        case 'draw_eff':
            $timing = ($type === 'draw_eff') ? 'ドロー時' : '実体化時';
            $sub = ($type === 'draw_eff') ? $row['draw_eff'] : $row['on_play_eff'];

            $target_type_val = $row['target_field_group']['target_type'] ?? '';
            $target_simple = str_replace('の味方', '', $target_label);
            if ($target_simple === '自身') {
                $target_simple = '自身';
            } elseif (empty($target_simple)) {
                $target_simple = ($target_type_val === 'group') ? '対象グループ未設定の味方' : '自身';
            } else {
                $target_simple = "{$target_simple}の味方";
            }

            $prefix = $per_unit_text ? $per_unit_text : '';

            if (strpos((string) $sub, 'buff') !== false || strpos((string) $sub, 'debuff') !== false) {
                $stat = (strpos((string) $sub, 'atk') !== false) ? 'atk' : ((strpos((string) $sub, 'crit') !== false) ? 'crit' : 'def');
                $dir  = (strpos((string) $sub, 'debuff') !== false) ? 'debuff' : 'buff';
                $icon_html = koto_get_buff_icon_html($stat, $dir, $rate);
                $effect_text = "{$timing}、{$prefix}{$target_simple}に{$turn_text}{$icon_html}";
            } elseif ($sub === 'healling') {
                $effect_text = "{$timing}、HPを{$rate}{$unit}回復";
            } elseif ($sub === 'status_healing') {
                $res = isset($row['resistance']) ? $row['resistance'] : '';
                $res_name = isset($status_map[$res]) ? $status_map[$res] : $res;
                $effect_text = "{$timing}、手札と盤面の{$target_simple}の{$res_name}状態を回復";
            } elseif ($sub === 'self_harm') {
                $effect_text = "{$timing}、最大HPの{$rate}%のダメージを受ける";
            }
            break;

        case 'core_gimmick':
            $core = $row['core_gimmick'];
            $core_map = ['healing_core' => 'ヒール', 'attack_core' => 'アタック', 'super_attack_core' => 'スーパーアタック', 'attack_buff_core' => 'アタックバフ'];
            $core_name = isset($core_map[$core]) ? $core_map[$core] : $core;
            if ($core === 'super_attack_core') {
                $effect_text = "{$core_name}ギミック ";
                $c1 = $row['need_combo_first'];
                $c2 = $row['need_combo_second'];
                $c3 = $row['need_combo_third'];
                $c4 = $row['need_combo_forth'];
                // if ($c1) $effect_text .= "【{$c1}｜{$c2}｜{$c3}｜{$c4}】コンボで自身のATKを【1｜2｜3｜4】段階バフ";
                if ($c1) {
                    $effect_text .= "自身を含むコンボ数に応じて以下のように自身を強化"
                        . "<ul style=\"list-style: none;\">"
                        . "<li>{$c1}コンボ：" . koto_get_buff_icon_html('atk', 'buff', 1) . "</li>"
                        . "<li>{$c2}コンボ：" . koto_get_buff_icon_html('atk', 'buff', 2) . "</li>"
                        . "<li>{$c3}コンボ：" . koto_get_buff_icon_html('atk', 'buff', 3) . "</li>"
                        . "<li>{$c4}コンボ：" . koto_get_buff_icon_html('atk', 'buff', 4) . "</li>"
                        . "</ul>";
                }
            } else {
                $need = $row['need_combo'];
                if ($core === 'healing_core') $effect_text = "自身を含む言葉で{$need}コンボ以上するとHPを{$rate}回復";
                if ($core === 'attack_core') $effect_text = "自身を含む言葉で{$need}コンボ以上すると敵全体に{$rate}の無属性ダメージ";
                if ($core === 'attack_buff_core') $effect_text = "自身を含む言葉で{$need}コンボ以上すると自身に" . koto_get_buff_icon_html('atk', 'buff', $rate);
            }
            break;

        case 'after_attack':
            $sub = $row['after_attack'];
            switch ($sub) {
                case 'reflection':
                    $effect_text = "敵ターン終了時、敵全体に自身が受けた合計ダメージの{$rate}倍の無属性ダメージを与える";
                    break;
                case 'counter':
                    $effect_text = "攻撃を受けたとき{$rate}%の確率でわざを発動";
                    break;
                case 'sugo_counter':
                    $effect_text = "攻撃を受けたとき{$rate}%の確率ですごわざを発動";
                    break;
                case 'absolute_counter':
                    $waza_rate = 100 - $rate;
                    $effect_text = "攻撃を受けたとき{$rate}%の確率ですごわざを、{$waza_rate}%の確率でわざを発動";
                    break;
                case 'corruption':
                    empty($turn_text) ? '（未入力）' : $turn_text;
                    $effect_text = "わざ、すごわざ、コトわざで攻撃時、各ターゲットに腐敗（敵の行動時、このキャラがこのターン与えた合計ダメージの{$rate}%分の固定ダメージを与える効果）を{$turn_text}ターン付与する";
                    break;
            }
            break;

        case 'unique_buff':
            $sub = $row['unique_buff'];
            switch ($sub) {
                case 'gimmick_count':
                    $effect_text = "実体化時に盤面に存在するギミック1個につき自身に" . koto_get_buff_icon_html('atk', 'buff', $rate);
                    break;
                case 'block_break':
                    $effect_text = "実体化している間に、ブロックギミックが1個破壊されるごとに自身に" . koto_get_buff_icon_html('atk', 'buff', $rate);
                    break;
                case 'passed_turn':
                    $max_buff = $rate * 4;
                    $effect_text = "ドロー時、または自身が手札にいる場合はターン開始時に1ターンの間、自身に経過ターン数×" . koto_get_buff_icon_html('atk', 'buff', $rate) . "（最大" . koto_get_buff_icon_html('atk', 'buff', $max_buff) . "）。（例：０→１→２→３→４→３→２→１→０→……）";
                    break;
            }
            break;


        case 'new_traits':
            $sub = $row['new_traits'];
            $new_map = ['support' => '応援', 'see_through' => '看破', 'assistance' => '援護', 'resonance' => '共鳴', 'poke' => '牽制'];
            $name = isset($new_map[$sub]) ? $new_map[$sub] : $sub;
            $limit = $row['limit_break_rate'] ?? '';

            if ($sub === 'see_through') {
                $effect_text = "{$name}：敵全体に1ターンの間、" . koto_get_buff_icon_html('def', 'debuff', $rate) . "、受けるダメージの上限+{$limit}を付与";
            } elseif ($sub === 'support') {
                $effect_text = "{$name}：盤面の{$target_label}に" . koto_get_buff_icon_html('atk', 'buff', $rate);
            } elseif ($sub === 'assistance') {
                $effect_text = "{$name}：{$target_label}がすごわざを発動したとき、このコトダマンが盤面、手札にいないならわざを発動する";
            } elseif ($sub === 'resonance') {
                $resonance_parts = [];
                if (!empty($rate)) {
                    $resonance_parts[] = "威力{$rate}%UP";
                }
                if (!empty($limit)) {
                    $resonance_parts[] = "ダメージ上限+{$limit}";
                }
                if (!empty($row['resonance_crit_rate'])) {
                    $resonance_parts[] = "クリティカル率{$row['resonance_crit_rate']}%UP";
                }
                if (!empty($row['resonance_crit_damage'])) {
                    $resonance_parts[] = "クリティカル威力{$row['resonance_crit_damage']}%UP";
                }
                if (!empty($resonance_parts)) {
                    $effect_text = "{$name}：自身と同じ文字のコトダマンが実体化している場合、これらのコトダマンの" . implode('+', $resonance_parts);
                }
            } elseif ($sub === 'poke') {
                $effect_text = "{$name}：敵全体に{$turn_text}" . koto_get_buff_icon_html('def', 'debuff', $rate);
            }
            break;

        case 'mode_shift':
            $rel = $row['relation_ship'] ?? '';
            $forms = $row['related_form'] ?? [];
            $current_post_id = (int)get_the_ID();
            $is_blessing_row = !empty($row['_is_blessing']) || isset($row['pt_pattern']);
            $target_ids = [];
            $self_ids = [];

            if (!empty($forms)) {
                $forms_arr = is_array($forms) ? $forms : [$forms];
                foreach ($forms_arr as $f) {
                    $f_id = is_object($f) ? (int)($f->ID ?? 0) : (is_numeric($f) ? (int)$f : 0);
                    if ($f_id > 0 && get_post_type($f_id) === 'character') {
                        if ($f_id !== $current_post_id) {
                            $target_ids[] = $f_id;
                        } else {
                            $self_ids[] = $f_id;
                        }
                    }
                }
            }

            // related_form が空の場合のみ、same_character から他形態をフォールバック取得
            // （related_form に自身のみが設定されている場合は、自身がシフト先であるため same_character で上書きしない）
            if (empty($target_ids) && empty($self_ids) && $rel !== 'another_image') {
                $same_chars = koto_get_field_cached('same_character', $current_post_id);
                if (!empty($same_chars)) {
                    $same_arr = is_array($same_chars) ? $same_chars : [$same_chars];
                    foreach ($same_arr as $sc) {
                        $sc_id = is_object($sc) ? (int)($sc->ID ?? 0) : (is_numeric($sc) ? (int)$sc : 0);
                        if ($sc_id > 0 && get_post_type($sc_id) === 'character') {
                            if ($sc_id !== $current_post_id) {
                                $target_ids[] = $sc_id;
                            } else {
                                $self_ids[] = $sc_id;
                            }
                        }
                    }
                }
            }

            // 祝福（または related_form に自身のみが設定されている場合）は、モードシフト先が自身であっても表示する
            if (empty($target_ids) && (!empty($self_ids) || $is_blessing_row) && $current_post_id > 0) {
                $target_ids[] = $current_post_id;
            }

            $names = [];
            foreach (array_values(array_unique($target_ids)) as $tid) {
                $permalink = get_permalink($tid);
                $title = get_the_title($tid);
                if ($title) {
                    $names[] = '<a href="' . esc_url($permalink) . '">' . esc_html($title) . '</a>';
                }
            }
            $joined_names = implode('・', $names);

            if ($rel === 'another_image') {
                $another_name = koto_get_field_cached('another_image_name', $current_post_id);
                $joined_names = $another_name ? esc_html($another_name) : $joined_names;
                $effect_text = $joined_names !== '' ? "モードシフト先：{$joined_names}" : "モードシフト";
            } elseif ($rel === 'before_transform') {
                $effect_text = $joined_names !== '' ? "変身先：{$joined_names}" : "変身";
            } elseif ($rel === 'after_transform') {
                $effect_text = $joined_names !== '' ? "変身前：{$joined_names}" : "変身（変身後）";
            } else {
                // 'mode_shift' または未選択時のデフォルト
                $effect_text = $joined_names !== '' ? "モードシフト先：{$joined_names}" : "モードシフト";
            }
            break;

        case 'other_traits':
            $sub = $row['other_traits'];
            if ($sub === 'combo_plus' || $sub === 'comb_plus') $effect_text = "コンボ＋{$rate}";
            elseif ($sub === 'other') $effect_text = $row['other_text'];
            elseif ($sub === 'penetration') $effect_text = "バリア貫通{$rate}{$unit}";
            elseif ($sub === 'over_healing') {
                $target_prefix = str_replace('の', 'に', $target_prefix);
                $effect_text = "{$target_prefix}オーバーヒールを付与";
            } elseif ($sub === 'exp_up') $effect_text = "獲得経験値{$rate}{$unit}UP";
            elseif ($sub === 'pressure_break') {
                $limit = $row['limit_break_rate'];
                $effect_text = "重圧のダメージ上限を+{$limit}";
            } elseif ($sub === 'ignore_disad') {
                $effect_text = "不利属性に対して与えるダメージ、不利属性から受けるダメージが等倍になる";
            } elseif ($sub === 'kokusen') {
                $effect_text = "黒閃：オーバークリティカルが発生するたび、自身にとくせい「ドロー時、2ターンの間、自身に" . koto_get_buff_icon_html('atk', 'buff', 1) . "」「ダメージ上限+500000」を付与する（累積可能）";
            } elseif ($sub === 'kyouwa') {
                $effect_text = "協和：オーバークリティカルが発生するたび、自身にとくせい「ドロー時、2ターンの間、自身に" . koto_get_buff_icon_html('crit', 'buff', 1) . "」「弱点を突いた時のダメージ10%UP」「自身の文字が「む・お・ん」のとき威力5%UP」を付与する（累積可能）";
            } elseif ($sub === 'weak_discover') {
                $effect_text = "このキャラを編成すると弱点が見えるようになる";
            } elseif($sub === 'reward_up'){
                $effect_text = "とくせい報酬が2枠追加され、EXボーナス報酬（10枠）の発生率が5%UPする";
            }
            break;

        case 'add_moji':
            $add_moji = str_replace(',', '・', $row['add_moji']);
            $effect_text = "文字変換「" . esc_html($add_moji) . "」";
            break;
    }

    if (!empty($row['attack_limit_count'])) {
        $effect_text .= " ({$row['attack_limit_count']}回まで)";
    }

    // =========================================================
    // ★追加：追加文字の取得処理 (番号指定 ＆ 自動判定 両対応)
    // =========================================================
    $found_chars_html = [];
    $all_moji_data = koto_get_field_cached('available_moji_loop'); // 基本データの文字リストを取得

    if ($all_moji_data) {
        // -------------------------------------------------
        // パターンA：番号指定がある場合 (例: "1, 3")
        // -------------------------------------------------
        $raw_indices = isset($row['super_gimmick_moji_index']) ? $row['super_gimmick_moji_index'] : '';

        if (!empty($raw_indices)) {
            $indices = [];
            // カンマ区切りを分解
            if (is_array($raw_indices)) {
                $indices = $raw_indices;
            } else {
                $parts = explode(',', (string)$raw_indices);
                foreach ($parts as $p) {
                    $val = (int)trim($p);
                    if ($val > 0) $indices[] = $val;
                }
            }

            // 指定番号の行を取得
            foreach ($indices as $char_index) {
                $target_key = $char_index - 1; // 配列は0始まりなので-1
                if (isset($all_moji_data[$target_key])) {
                    $m_row = $all_moji_data[$target_key];
                    // 文字HTML生成
                    $chars = isset($m_row['available_moji']) ? $m_row['available_moji'] : null;
                    $attr = isset($m_row['moji_attr']) ? $m_row['moji_attr'] : null;
                    $slug = (is_object($attr) && isset($attr->slug)) ? $attr->slug : 'none';

                    if ($chars) {
                        $chars_arr = is_array($chars) ? $chars : [$chars];
                        foreach ($chars_arr as $c) {
                            $found_chars_html[] = '<span class="char-font attr-' . esc_attr($slug) . '">' . esc_html($c->name) . '</span>';
                        }
                    }
                }
            }
        }
        // -------------------------------------------------
        // パターンB：番号がない場合 (自動判定)
        // -------------------------------------------------
        else {
            $target_unlock_key = '';

            // 1. ギミック名判定 (スーパーコピー/チェンジ)
            if ($row['trait_type'] === 'gimmick' && !empty($row['gimmick'])) {
                $gimmick_term = $resolve_gimmick_term($row['gimmick']);
                $gimmick_name = $gimmick_term ? $gimmick_term->name : '';
                if (strpos($gimmick_name, 'スーパーコピー') !== false) {
                    $target_unlock_key = 'super_copy';
                } elseif (strpos($gimmick_name, 'スーパーチェンジ') !== false) {
                    $target_unlock_key = 'super_change';
                }
            }
            // 2. その他テキスト判定 (祝福とくせい等)
            elseif (isset($row['other_traits']) && $row['other_traits'] === 'other' && !empty($row['other_text'])) {
                $target_unlock_key = $row['other_text'];
            }

            // キーに一致する行を探す
            if ($target_unlock_key) {
                foreach ($all_moji_data as $m_row) {
                    if (isset($m_row['unlock_place']) && $m_row['unlock_place'] === $target_unlock_key) {
                        // 文字HTML生成
                        $chars = isset($m_row['available_moji']) ? $m_row['available_moji'] : null;
                        $attr = isset($m_row['moji_attr']) ? $m_row['moji_attr'] : null;
                        $slug = (is_object($attr) && isset($attr->slug)) ? $attr->slug : 'none';

                        if ($chars) {
                            $chars_arr = is_array($chars) ? $chars : [$chars];
                            foreach ($chars_arr as $c) {
                                $found_chars_html[] = '<span class="char-font attr-' . esc_attr($slug) . '">' . esc_html($c->name) . '</span>';
                            }
                        }
                    }
                }
            }
        }
    }

    // -------------------------------------------------
    // 結果を結合して表示
    // -------------------------------------------------
    if (!empty($found_chars_html)) {
        // 重複削除して結合
        $unique_chars = array_unique($found_chars_html);
        $suffix = '<span class="added-moji-note"> (追加文字：' . implode('・', $unique_chars) . ')</span>';

        // 効果テキストの後ろに追加
        $effect_text .= $suffix;
    }

    // =========================================================
    // ★追加：他者への付与 (whose_trait) の処理
    // =========================================================

    // 1. まず「条件」と「効果」を結合して、本来のテキストを完成させる
    $final_text = $effect_text;
    if ($cond_text && $effect_text) {
        $final_text = $cond_text . '、' . $effect_text;
    }

    // 2. 付与対象 (whose_trait) が設定されているかチェック
    if ($final_text && !empty($row['whose_trait']) && function_exists('get_koto_target_label')) {
        // グループからラベル（例：火属性、自身）を取得
        $whose_label = get_koto_target_label($row['whose_trait']);

        // 対象が「自身」以外の場合のみ、特別な書き方に変換
        if ($whose_label && $whose_label !== '自身') {
            if (strpos($whose_label, 'の味方') !== false) {
                $target_name = $whose_label; // すでに「の味方」が含まれている場合はそのまま
            } else {
                $target_name = $whose_label . 'の味方'; // そうでない場合は「の味方」を付ける
            }
            if (empty($target_name)) $target_name = '全キャラ';

            // テキストをラップする
            $final_text = "とくせい「{$final_text}」をデッキ内の{$target_name}に付与";
        }
    }

    return koto_replace_icons($final_text);
}

/**
 * 4. わざ・すごわざ・コトワザのHTMLボディ生成 (タブUI対応・構造分離版)
 *
 * @param array|null $group_data スキルのグループデータ
 * @param array|null $condition_data 発動条件のデータ
 * @param string $skill_type スキルの種類（waza, sugo, kotowaza など）
 * @param int|float $attack 火力計算用のATK値
 * @return string 生成されたHTML
 */
function get_koto_sugowaza_html($group_data, $condition_data = null, $skill_type = '', $attack = 0)
{
    ob_start();
    $post_id = get_the_ID();

    // =========================================================
    // A. 発動条件 (青タグ) - ロジック部
    // =========================================================
    $or_texts = [];

    if (!empty($condition_data) && is_array($condition_data)) {
        foreach ($condition_data as $pattern) {
            $conditions = isset($pattern['sugo_cond_loop']) ? $pattern['sugo_cond_loop'] : null;
            $line_text = koto_format_sugo_cond_items($conditions, 'card');

            $place = !empty($pattern['get_palce']) ? $pattern['get_palce'] : (!empty($pattern['get_place']) ? $pattern['get_place'] : 'default');
            $blessing_suffix = '';

            if ($place === 'blessing') {
                $pt = isset($pattern['need_blessing_point']) ? $pattern['need_blessing_point'] : '';
                $pt_text = $pt ? "(pt:{$pt})" : "";
                $blessing_suffix = '<span class="blessing-note">※祝福で解放' . esc_html($pt_text) . '</span>';
            } elseif ($place === 'ex_blessing' || $place === 'ex-blessing') {
                $pt = isset($pattern['need_blessing_point']) ? $pattern['need_blessing_point'] : '';
                $pt_text = $pt ? "(pt:{$pt})" : "";
                $blessing_suffix = '<span class="blessing-note ex-blessing-note">※EX祝福で解放' . esc_html($pt_text) . '</span>';
            } elseif ($place === 'trait1' || $place === 'trait2') {
                $trait_label = ($place === 'trait2') ? 'とくせい2' : 'とくせい1';
                $aff_name = koto_get_primary_affiliation_name($post_id, '');
                $note_text = ($aff_name !== '')
                    ? "※「{$aff_name}」編成時({$trait_label})"
                    : "※グループ条件({$trait_label})";
                $blessing_suffix = '<span class="blessing-note trait-sugo-note">' . esc_html($note_text) . '</span>';
            }

            if ($line_text !== '') {
                $or_texts[] = koto_replace_icons($line_text) . $blessing_suffix;
            }
        }
    }

    // =========================================================
    // B. 効果リスト (赤タグ) - ロジック部
    // =========================================================
    $target_field = ($skill_type === 'kotowaza') ? 'koto_shift_type' : 'sugo_shift_type';
    $shift_type = koto_get_field_cached($target_field);
    $is_shift_mode = (!empty($shift_type) && $shift_type !== 'none');

    $tab_data = [];
    $normal_effects = [];
    $unique_prefix = uniqid($skill_type . '_');
    $at_rate_array = [];

    if ($group_data && is_array($group_data)) {
        $grouped_data = [];
        foreach ($group_data as $group) {
            $header_text = '通常';
            $is_shift = false;

            if ($is_shift_mode) {
                switch ($shift_type) {
                    case 'attr':
                        $shift_attr = isset($group['sugo_shift_attr']) ? $group['sugo_shift_attr'] : null;
                        if ($shift_attr) {
                            $t_arr = is_array($shift_attr) ? $shift_attr : [$shift_attr];
                            $names = wp_list_pluck($t_arr, 'name');
                            $header_text = implode('・', $names) . '属性';
                            $is_shift = true;
                        }
                        break;
                    case 'moji':
                        $shift_moji = isset($group['sugo_shift_moji']) ? $group['sugo_shift_moji'] : null;
                        if ($shift_moji) {
                            $t_arr = is_array($shift_moji) ? $shift_moji : [$shift_moji];
                            $names = array_map(function ($t) {
                                return "「{$t->name}」";
                            }, $t_arr);
                            $header_text = implode('', $names);
                            $is_shift = true;
                        }
                        break;
                    case 'attacked':
                        $shift_val = isset($group['sugo_shift_attacked']) ? $group['sugo_shift_attacked'] : '';
                        if ($shift_val) {
                            $header_text = "{$shift_val}回以上被弾時";
                            $is_shift = true;
                        }
                        break;
                    case 'random':
                        $shift_val = isset($group['random_count']) ? $group['random_count'] : '';
                        if ($shift_val) {
                            $header_text = "ランダム[{$shift_val}]";
                            $is_shift = true;
                        }
                        break;
                }
            }

            $key = $header_text;
            if (!isset($grouped_data[$key])) {
                $grouped_data[$key] = ['text' => $header_text, 'is_shift' => $is_shift, 'items' => []];
            }

            $parent_conds_list = [];
            $cond_loop = isset($group['waza_add_cond_loop']) ? $group['waza_add_cond_loop'] : [];

            if ($cond_loop && is_array($cond_loop)) {
                foreach ($cond_loop as $c_row) {
                    $parent_conds_list[] = [
                        'type' => $c_row['condition_type'] ?? '',
                        'val'  => $c_row['condition_value'] ?? '',
                        'attr' => $c_row['condition_attr'] ?? null,
                        'aff'  => $c_row['condition_affiliation'] ?? null,
                        'species' => $c_row['condition_species'] ?? null,
                        'character' => $c_row['condition_character'] ?? null,
                        'hp'   => $c_row['hp_cond_detail'] ?? 'more',
                        'target_cond_detail' => $c_row['target_cond_detail'] ?? null
                    ];
                }
            }

            $details = !empty($group['sugo_detail_loop']) ? $group['sugo_detail_loop'] : (!empty($group['waza_detail_loop']) ? $group['waza_detail_loop'] : []);
            if ($details) {
                foreach ($details as $item) {
                    $item['_parent_cond'] = $parent_conds_list;
                    $grouped_data[$key]['items'][] = $item;
                }
            }
        }

        $group_idx = 0;
        $heal_rate_array = [];
        foreach ($grouped_data as $group_info) {
            $items = $group_info['items'];
            if (empty($items)) continue;

            $current_group_effects = [];
            $temp_group_effects = []; //シフト用の一時的な効果リスト（統合用）
            $effect_counter = 1;

            // ★ グループ(タブ)ごとの火力計算配列
            $current_group_at_rate_array = [];
            $current_group_heal_rate_array = [];

            foreach ($items as $item) {
                // 条件テキスト生成
                $cond_text_parts = [];
                $p_conds = isset($item['_parent_cond']) ? $item['_parent_cond'] : [];

                if ($p_conds && is_array($p_conds)) {
                    foreach ($p_conds as $p_cond) {
                        if (empty($p_cond['type']) || $p_cond['type'] === 'none') continue;

                        $cv = $p_cond['val'];
                        $part_text = "";

                        switch ($p_cond['type']) {
                            case 'char':
                                $part_text = "自身が「{$cv}」の時";
                                break;
                            case 'moji_count':
                                $part_text = "{$cv}文字以上の時";
                                break;
                            case 'comb':
                                $part_text = "{$cv}コンボ以上の時";
                                break;
                            case 'theme':
                                $part_text = "「{$cv}」テーマのことばを作った時";
                                break;
                            case 'hpcond':
                                if ((float)$cv >= 100 && $p_cond['hp'] !== 'less') {
                                    $part_text = 'HPMAXの時';
                                } else {
                                    $hp_label = ($p_cond['hp'] === 'less') ? '以下' : '以上';
                                    $part_text = "HP{$cv}%{$hp_label}の時";
                                }
                                break;
                            case 'attr':
                                $attr_name = $cv;
                                if (!empty($p_cond['attr'])) {
                                    $objs = $p_cond['attr'];
                                    $names = is_array($objs) ? wp_list_pluck($objs, 'name') : (is_object($objs) ? [$objs->name] : []);
                                    if (!empty($names)) $attr_name = implode('・', $names);
                                }
                                if ($p_cond['target_cond_detail'] === 'deck') {
                                    $part_text = "デッキ内に{$attr_name}属性のコトダマンが{$cv}体以上いる時";
                                } else {
                                    $part_text = "同時に{$attr_name}属性のコトダマンがわざ・すごわざを発動した時";
                                }
                                break;
                            case 'species':
                                $spe_name = $cv;
                                if (!empty($p_cond['species'])) {
                                    $objs = $p_cond['species'];
                                    $names = is_array($objs) ? wp_list_pluck($objs, 'name') : (is_object($objs) ? [$objs->name] : []);
                                    if (!empty($names)) $spe_name = implode('・', $names);
                                }
                                if ($p_cond['target_cond_detail'] === 'deck') {
                                    $part_text = "デッキ内に{$spe_name}種族のコトダマンが{$cv}体以上いる時";
                                } else {
                                    $part_text = "同時に{$spe_name}種族のコトダマンがわざ・すごわざを発動した時";
                                }
                                break;
                            case 'group':
                                $grp_name = $cv;
                                $is_melody = false;
                                if (!empty($p_cond['aff'])) {
                                    $objs = $p_cond['aff'];
                                    $check_objs = is_array($objs) ? $objs : [$objs];
                                    foreach ($check_objs as $o) {
                                        $o_slug = is_object($o) ? ($o->slug ?? '') : ($o['slug'] ?? '');
                                        if ($o_slug === 'melody') {
                                            $is_melody = true;
                                            break;
                                        }
                                    }
                                    $names = is_array($objs) ? wp_list_pluck($objs, 'name') : (is_object($objs) ? [$objs->name] : []);
                                    if (!empty($names)) $grp_name = implode('・', $names);
                                }
                                if ($p_cond['target_cond_detail'] === 'deck') {
                                    $part_text = $is_melody ? "デッキ内に「全の戦律」または「斬・砲・突・重・超・打の戦律」のコトダマンが{$cv}体以上いる時" : "デッキ内に「{$grp_name}」のコトダマンが{$cv}体以上いる時";
                                } else {
                                    $part_text = $is_melody ? "同時に「全の戦律」または「斬・砲・突・重・超・打の戦律」のコトダマンがわざ・すごわざを発動した時" : "同時に「{$grp_name}」のコトダマンがわざ・すごわざを発動した時";
                                }
                                break;
                            case 'character':
                                $char_name = $cv;
                                if (!empty($p_cond['character'])) {
                                    $id = $p_cond['character'][0];
                                    $cond_char_name = get_the_title($id);
                                    $cond_chara_url = home_url('/character/' . $id);
                                    $char_name = '<a href="' . esc_url($cond_chara_url) . '">' . esc_html($cond_char_name) . '</a>';
                                }
                                if ($p_cond['target_cond_detail'] === 'deck') {
                                    $part_text = "デッキ内に{$char_name}がいる時";
                                } else {
                                    $part_text = "同時に{$char_name}がわざ・すごわざを発動した時";
                                }
                                break;
                            case 'attacked':
                                $part_text = "敵からの攻撃を{$cv}回受けた時";
                                break;
                            case 'other':
                                $part_text = "{$cv}の時";
                                break;
                        }
                        if ($part_text) $cond_text_parts[] = $part_text;
                    }
                }

                $cond_text = !empty($cond_text_parts) ? implode('、または', $cond_text_parts) . '、' : '';

                // 効果テキスト生成
                $effect_text = "";
                $eff_type   = isset($item['waza_type']) ? $item['waza_type'] : '';
                $target_key = isset($item['waza_target']) ? $item['waza_target'] : '';
                $target_map = ['single_oppo' => '敵単体', 'all_oppo' => '敵全体', 'random_oppo' => 'ランダムな敵', 'all_ally' => '味方全体', 'limited_ally' => '味方', 'hand_ally' => '手札の味方全員', 'limited_hand' => '手札の味方', 'self' => '自身'];
                $base_target_name = isset($target_map[$target_key]) ? $target_map[$target_key] : '';

                $detail_type = isset($item['waza_target_detail']) ? $item['waza_target_detail'] : 'none';
                $detail_text = "";
                if ($target_key === 'limited_ally' || $target_key === 'limited_hand') {
                    if ($detail_type !== 'none') {
                        $suffix = ($detail_type === 'group') ? 'group' : $detail_type;
                        $target_field_name = 'target_detail_' . $suffix;
                        $terms = isset($item[$target_field_name]) ? $item[$target_field_name] : null;
                        $joined_names = '';
                        if ($terms) {
                            $term_array = is_array($terms) ? $terms : [$terms];
                            $names_list = wp_list_pluck($term_array, 'name');
                            if ($detail_type === 'group') {
                                $names_list = array_map(function ($n) {
                                    return "「{$n}」";
                                }, $names_list);
                            }
                            $joined_names = implode('・', $names_list);
                        } elseif ($detail_type === 'other') {
                            $joined_names = isset($item['target_detail_other']) ? $item['target_detail_other'] : '';
                        }
                        switch ($detail_type) {
                            case 'attr':
                                $detail_text = "{$joined_names}属性の";
                                break;
                            case 'species':
                                $detail_text = "{$joined_names}種族の";
                                break;
                            case 'group':
                                $detail_text = "{$joined_names}に属する";
                                break;
                            case 'other':
                                $detail_text = "{$joined_names}の";
                                break;
                        }
                    }
                }
                $target_name = $detail_text . $base_target_name;

                $eff_val = isset($item['waza_value']) ? $item['waza_value'] : '（未入力）';
                if (trim((string)$eff_val) === '') $eff_val = '（未入力）';
                $turn_count = isset($item['turn_count']) ? $item['turn_count'] : '';
                $turn_text = $turn_count ? "{$turn_count}ターンの間、" : "";
                $eff_attr_obj = isset($item['attack_attr']) ? $item['attack_attr'] : null;
                $attack_attr = (is_object($eff_attr_obj)) ? $eff_attr_obj->name : '未入力';
                $target_status_key = isset($item['target_status']) ? $item['target_status'] : '';
                $s_map = ['poison' => '毒', 'sleep' => '睡眠', 'curse' => '呪い', 'confusion' => '混乱', 'pollution' => '汚染', 'burn' => '炎上', 'remodel' => '改造', 'weakness' => '衰弱', 'mutation' => '変異', 'erasure' => '消去', 'all' => '全て'];
                $st_name = isset($s_map[$target_status_key]) ? $s_map[$target_status_key] : $target_status_key;

                if (!empty($eff_type)) {
                    switch ($eff_type) {
                        case 'attack':
                        case 'converged_attack':
                            $raw_types = isset($item['attack_type']) ? $item['attack_type'] : [];
                            $saidai_text = '';
                            $hp_mod = '';
                            if (!is_array($raw_types)) $raw_types = [$raw_types];
                            foreach ($raw_types as $raw) {
                                if ($raw !== 'normal' && $raw !== 'target') $saidai_text = '最大';
                                break;
                            }
                            $modifiers = [];
                            $is_converged = false;
                            $is_target_adv = false;
                            $needs_link = false;
                            $at_type_suffix = [];
                            $rate_range_flag = false;

                            foreach ($raw_types as $t) {
                                if ($t === 'converged' || $eff_type === 'converged_attack') {
                                    $is_converged = true;
                                    $needs_link = true;
                                } elseif ($t === 'moji') {
                                    $modifiers[] = '文字数';
                                    $needs_link = true;
                                    $at_type_suffix['depend'] = 'に応じた';
                                } elseif ($t === 'fuku') {
                                    $modifiers[] = '福';
                                    $at_type_suffix['depend'] = 'に応じた';
                                } elseif ($t === 'target') {
                                    $is_target_adv = true;
                                    $at_type_suffix['depend'] = 'に応じた';
                                } elseif (strpos($t, 'hp') !== false) {
                                    $rate_range_flag = true;
                                    if (strpos($t, 'up') !== false) {
                                        $hp_mod = '残りHPが多いほど威力が上昇する';
                                    } elseif (strpos($t, 'down') !== false) {
                                        $hp_mod = '残りHPが少ないほど威力が上昇する';
                                    }
                                    $saidai_text = '';
                                }
                            }

                            $atk_noun = $is_converged ? "収束攻撃" : "攻撃";
                            $mod_text = "";
                            if (!empty($modifiers)) {
                                // 「文字数・福」のように繋ぐ
                                $base_list = implode('・', $modifiers);
                                // 「に応じた」を付与
                                $mod_text = $base_list . ($at_type_suffix['depend'] ?? '');
                            }

                            // 最後にHPの文言を合体させる
                            if (!empty($hp_mod)) {
                                // 前に文字数などがあればスペースで区切る
                                $mod_text .= ($mod_text ? '、' : '') . $hp_mod;
                            }
                            if ($is_target_adv) {
                                $adv_label = "対象";
                                if (!empty($item['advantage_target']) && function_exists('get_koto_target_label')) {
                                    $t_label = str_replace('の味方', '', get_koto_target_label($item['advantage_target']));
                                    if ($t_label) $adv_label = $t_label;
                                }
                                $target_adv_text = "（{$adv_label}へは{$item['advantage_rate']}倍の）";
                                $mod_text = $mod_text ? "{$mod_text}、{$target_adv_text}" : $target_adv_text;
                            }

                            $attr_text = "{$attack_attr}属性";
                            $is_omni = !empty($item['omni_advantage']);
                            $omni_text = $is_omni ? "全属性に有利な" : "";
                            $hit_count = isset($item['hit_count']) ? (int)$item['hit_count'] : 1;
                            if ($hit_count < 1) $hit_count = 1;

                            // 計算用に文字列化される前の数値を保持しておく
                            $raw_eff_val = (isset($item['waza_value']) && is_numeric($item['waza_value'])) ? (float)$item['waza_value'] : 0.0;
                            $str_val_last = isset($item['waza_value_last']) ? trim((string)$item['waza_value_last']) : '';
                            $raw_val_last = is_numeric($str_val_last) ? (float)$str_val_last : 0.0;

                            $str_val_min = isset($item['waza_value_min']) ? trim((string)$item['waza_value_min']) : '';
                            $raw_val_min = is_numeric($str_val_min) ? (float)$str_val_min : 0.0;

                            $str_val_last_min = isset($item['waza_value_last_min']) ? trim((string)$item['waza_value_last_min']) : '';
                            $raw_val_last_min = is_numeric($str_val_last_min) ? (float)$str_val_last_min : 0.0;

                            if ($rate_range_flag) {
                                // 未移行旧データ（単発HP依存: waza_value=最小, waza_value_last=最大）の後方互換判定
                                if ($hit_count <= 1 && $raw_val_min <= 0 && $raw_val_last > 0) {
                                    $disp_min = $eff_val;
                                    $disp_max = $str_val_last;
                                    $disp_min_last = '';
                                    $disp_max_last = '';
                                    $calc_max = $raw_val_last;
                                    $calc_max_last = 0.0;
                                } else {
                                    $disp_min = ($raw_val_min > 0) ? $str_val_min : '（未入力）';
                                    $disp_max = $eff_val;
                                    $disp_min_last = ($raw_val_last_min > 0) ? $str_val_last_min : '';
                                    $disp_max_last = ($raw_val_last > 0) ? $str_val_last : '';
                                    $calc_max = $raw_eff_val;
                                    $calc_max_last = $raw_val_last;
                                }

                                if ($hit_count <= 1) {
                                    $range_expr = "{$disp_min}～{$disp_max}";
                                    $current_group_at_rate_array[] = ['rate' => $calc_max, 'hit_count' => 1];
                                } else {
                                    $loop = $hit_count - 1;
                                    $min_expr = ($disp_min_last !== '')
                                        ? "（{$disp_min}×{$loop}＋{$disp_min_last}）"
                                        : "（{$disp_min}×{$hit_count}）";
                                    $max_expr = ($disp_max_last !== '')
                                        ? "（{$disp_max}×{$loop}＋{$disp_max_last}）"
                                        : "（{$disp_max}×{$hit_count}）";
                                    $range_expr = "{$min_expr}～{$max_expr}";
                                    if ($calc_max_last > 0) {
                                        $current_group_at_rate_array[] = ['rate' => $calc_max, 'hit_count' => $loop];
                                        $current_group_at_rate_array[] = ['rate' => $calc_max_last, 'hit_count' => 1];
                                    } else {
                                        $current_group_at_rate_array[] = ['rate' => $calc_max, 'hit_count' => $hit_count];
                                    }
                                }
                                $base_phrase = "{$range_expr}倍の{$omni_text}{$mod_text}{$attr_text}{$atk_noun}";
                            } else {
                                if ($hit_count > 1) {
                                    if ($raw_val_last > 0) {
                                        $loop = $hit_count - 1;
                                        $eff_val = "（{$eff_val}×{$loop}＋{$str_val_last}）";
                                        $current_group_at_rate_array[] = ['rate' => $raw_eff_val, 'hit_count' => $loop];
                                        $current_group_at_rate_array[] = ['rate' => $raw_val_last, 'hit_count' => 1];
                                    } else {
                                        $eff_val = "（{$eff_val}×{$hit_count}）";
                                        $current_group_at_rate_array[] = ['rate' => $raw_eff_val, 'hit_count' => $hit_count];
                                    }
                                } else {
                                    $current_group_at_rate_array[] = ['rate' => $raw_eff_val, 'hit_count' => 1];
                                }
                                $base_phrase = "{$saidai_text}{$eff_val}倍の{$omni_text}{$mod_text}{$attr_text}{$atk_noun}";
                            }

                            $effect_text = "{$target_name}に{$base_phrase}";

                            if ($needs_link) {
                                $anchor_id = '';
                                if ($skill_type === 'waza') $anchor_id = '#rate-table-waza';
                                elseif ($skill_type === 'sugo') $anchor_id = '#rate-table-sugo';
                                elseif ($skill_type === 'kotowaza') $anchor_id = '#rate-table-kotowaza';
                                if ($anchor_id) $effect_text .= ' <a href="' . $anchor_id . '" class="detail-ref-link">（詳細はこちら）</a>';
                            }
                            break;

                        case 'colorfull_attack':
                            $order_names = [];
                            if (!empty($item['color_sequence']) && is_array($item['color_sequence'])) {
                                foreach ($item['color_sequence'] as $slug) {
                                    $t = get_term_by('slug', $slug, 'attribute');
                                    if ($t && !is_wp_error($t)) $order_names[] = $t->name;
                                }
                            } elseif (!empty($item['colorfull_attack_attr']) && is_array($item['colorfull_attack_attr'])) {
                                foreach ($item['colorfull_attack_attr'] as $o) {
                                    if (is_object($o)) $order_names[] = $o->name;
                                }
                            }
                            $order_text = implode('・', $order_names);
                            $effect_text = "{$target_name}に{$eff_val}倍の{$order_text}属性の各一回攻撃";
                            $current_group_at_rate_array[] = ['rate' => (float)$eff_val, 'hit_count' => count($order_names)];
                            break;
                        case 'coop_attack':
                            $coop_grp = isset($item['coop_target']) ? $item['coop_target'] : null;
                            $grp_name = '（未設定）';
                            if ($coop_grp) {
                                if (is_array($coop_grp)) {
                                    $names = wp_list_pluck($coop_grp, 'name');
                                    $grp_name = '「' . implode('・', $names) . '」';
                                } elseif (is_object($coop_grp) && isset($coop_grp->name)) {
                                    $grp_name = "「{$coop_grp->name}」";
                                }
                            }
                            $is_omni = !empty($item['omni_advantage']);
                            $omni_text = $is_omni ? "全属性に有利な" : "";
                            $effect_text = "わざ・すごわざを発動した{$grp_name}と同じ属性で、{$target_name}に{$eff_val}倍の{$omni_text}攻撃";
                            $current_group_at_rate_array[] = ['rate' => (float)$eff_val, 'hit_count' => 3];
                            break;
                        case 'command':
                            $effect_text = "わざ・すごわざを発動した味方が敵単体に{$eff_val}倍の{$attack_attr}属性攻撃";
                            $at_rate_array[] = ['rate' => (float)$eff_val, 'hit_count' => 3];
                            break;
                        case 'waza_command':
                            $effect_text = "わざ・すごわざを発動した味方がわざを発動";
                            break;
                        case 'token':
                            $tokens = isset($item['related_token']) ? $item['related_token'] : [];
                            $t_names = [];
                            if ($tokens && is_array($tokens)) {
                                foreach ($tokens as $t) $t_names[] = get_the_title($t->ID);
                            }
                            $t_str = implode('・', $t_names);
                            $t_url = home_url('/character/' . ($tokens[0]->ID ?? ''));
                            $effect_text = "<a href='{$t_url}'>{$t_str}</a>を生成する";
                            break;
                        case 'pressure':
                            $debuffs = isset($item['pressure_debuff_count']) ? $item['pressure_debuff_count'] : '';
                            $debuffs = str_replace(',', '、', $debuffs);
                            $debuff_icon = koto_get_buff_icon_html('def', 'debuff', $debuffs);
                            $effect_text = "{$target_name}に重圧{$eff_val}（敵ターン開始時に{$debuff_icon}）を付与";
                            break;
                        case 'impersonation':
                            $effect_text = "ひとつ前の味方のすごわざを発動";
                            break;
                        case 'heal':
                            $is_moji_healing = $item['is_moji_healing'] ?? false;
                            $max_prefix = $is_moji_healing ? '文字数に応じて、最大' : '';
                            $effect_text = "HPを{$max_prefix}ATK×{$eff_val}回復";
                            $raw_eff_val = isset($item['waza_value']) ? (float)$item['waza_value'] : 0;
                            $current_group_heal_rate_array[] = ['rate' => $raw_eff_val, 'hit_count' => 1];
                            break;
                        case 'atk_buff':
                        case 'atk_debuff':
                        case 'def_buff':
                        case 'def_debuff':
                        case 'crit_rate_buff':
                            $stat = (strpos($eff_type, 'atk') !== false) ? 'atk' : ((strpos($eff_type, 'crit_rate') !== false) ? 'crit' : 'def');
                            $dir  = (strpos($eff_type, 'debuff') === false) ? 'buff' : 'debuff';
                            $icon_html = koto_get_buff_icon_html($stat, $dir, $eff_val);
                            if (strpos($target_name, '手札') !== false || strpos($target_name, '敵') !== false) {
                                $effect_text = "{$target_name}に{$turn_text}{$icon_html}";
                            } else {
                                $effect_text = "{$target_name}に{$icon_html}";
                            }
                            break;
                        case 'taunt':
                            $taunt_rate = $eff_val * 25;
                            $effect_text = "{$target_name}が敵の単体攻撃で{$taunt_rate}%狙われるようになる";
                            break;
                        case 'barrier':
                            $effect_text = "{$target_name}に1回ダメージを無効化するバリアを展開";
                            break;
                        case 'status_barrier':
                            $effect_text = "{$target_name}に{$turn_text}{$st_name}を無効化するバリアを展開";
                            break;
                        case 'battle_field':
                            $field_text = [];
                            if (!empty($item['battle_field_loop']) && is_array($item['battle_field_loop'])) {
                                foreach ($item['battle_field_loop'] as $field_item) {
                                    $category = $field_item['battle_field_target'];
                                    $value = $field_item['battle_field_value'];
                                    $raw_val_type = $field_item['battle_field_value_type'];
                                    switch ($raw_val_type) {
                                        case 'crit_damage':
                                            $val_type = "クリティカルダメージ";
                                            break;
                                        case 'crit_rate':
                                            $val_type = "クリティカル率";
                                            break;
                                        default:
                                            $val_type = "キラー補正";
                                            break;
                                    }
                                    $suffix = '';
                                    $raw_targets = null;
                                    switch ($category) {
                                        case 'attribute':
                                            $raw_targets = $field_item['battle_field_attr'];
                                            $suffix = '属性';
                                            break;
                                        case 'species':
                                            $raw_targets = $field_item['battle_field_species'];
                                            $suffix = '種族';
                                            break;
                                        case 'affiliation':
                                            $raw_targets = $field_item['battle_field_affiliation'];
                                            break;
                                        case 'moji':
                                            $raw_targets = $field_item['battle_field_moji'];
                                            break;
                                    }
                                    $names = [];
                                    if ($raw_targets) {
                                        if (is_array($raw_targets)) $names = wp_list_pluck($raw_targets, 'name');
                                        elseif (is_object($raw_targets)) $names = [$raw_targets->name];
                                    }
                                    if (!empty($names)) {
                                        $disp = ($category === 'group' || $category === 'moji') ? implode('', array_map(function ($n) {
                                            return "「{$n}」";
                                        }, $names)) : implode('・', $names) . $suffix;
                                        $field_text[] = "{$disp}の{$val_type}{$value}%UP";
                                    }
                                }
                            }
                            $d_text = implode('、', $field_text);
                            $effect_text = "{$turn_text}" . ($d_text ? "{$d_text}のフィールドを展開" : "フィールドを展開");
                            break;
                    }
                }

                if (!empty($item['moji_exhaust'])) $effect_text .= "、使用した文字はクエスト終了まで使用不能になる";

                $cond_text = koto_replace_icons($cond_text);
                $effect_text = koto_replace_icons($effect_text);

                if ($effect_text) {
                    $key = empty($cond_text) ? 'base' : $cond_text;
                    if ($is_shift_mode) {
                        // 同じ条件の効果を統合するため、一時配列に格納
                        $temp_group_effects[$key][] = $effect_text;
                    } else {
                        // 従来用の配列に格納
                        $normal_effects[$key][] = $effect_text;
                    }
                }
            }

            // シフトモード用の一時配列を「＋」で連結して成形
            if ($is_shift_mode && !empty($temp_group_effects)) {
                foreach ($temp_group_effects as $cond_key => $effects) {
                    $c_text = ($cond_key === 'base') ? '' : $cond_key;
                    $combined_effect = implode('＋', $effects);
                    $current_group_effects[] = [
                        'num'    => $effect_counter,
                        'cond'   => $c_text,
                        'effect' => $combined_effect
                    ];
                    $effect_counter++;
                }
            }

            // ★ グループごとの火力計算
            $group_at_rate_html = '';
            $group_at_sum = 0;
            if ($current_group_at_rate_array) {
                $at_rate_parts = [];
                foreach ($current_group_at_rate_array as $item) {
                    $firepower = floor($item['rate'] * $attack);
                    if ($item['hit_count'] > 1) {
                        $at_rate_parts[] = number_format($firepower) . "<span class='simple-firerate-times'>×</span>" . $item['hit_count'];
                    } else {
                        $at_rate_parts[] = number_format($firepower);
                    }
                    $group_at_sum += $firepower * $item['hit_count'];
                }
                $group_at_rate_html = implode('<span class="simple-firerate-plus">＋</span>', $at_rate_parts);
            }

            // ★ グループごとの回復計算
            $group_heal_sum = 0;
            if ($current_group_heal_rate_array) {
                foreach ($current_group_heal_rate_array as $item) {
                    $healingpower = floor($item['rate'] * $attack);
                    $group_heal_sum += $healingpower * $item['hit_count'];
                }
            }

            // グループの処理が完了したら、タブのデータ配列に追加
            if ($is_shift_mode && !empty($current_group_effects)) {
                $tab_data[] = [
                    'id'      => $unique_prefix . '-panel-' . $group_idx,
                    'label'   => koto_replace_icons(esc_html($group_info['text'])),
                    'effects' => $current_group_effects,
                    'at_rate_html' => $group_at_rate_html,
                    'at_sum' => $group_at_sum,
                    'heal_sum' => $group_heal_sum
                ];
            } else {
                $at_rate_array = array_merge($at_rate_array, $current_group_at_rate_array);
                $heal_rate_array = array_merge($heal_rate_array, $current_group_heal_rate_array);
            }
            $group_idx++;
        }
    }

    $at_rate_html = '';
    $at_sum__rate_html = 0;
    if ($at_rate_array) {
        $at_rate_parts = [];
        foreach ($at_rate_array as $item) {
            $firepower = floor($item['rate'] * $attack);
            if ($item['hit_count'] > 1) {
                $at_rate_parts[] = number_format($firepower) . "<span class='simple-firerate-times'>×</span>" . $item['hit_count'];
            } else {
                $at_rate_parts[] = number_format($firepower);
            }
            $at_sum__rate_html += $firepower * $item['hit_count'];
        }
        $at_rate_html = implode('<span class="simple-firerate-plus">＋</span>', $at_rate_parts);
    }

    $healing_rate_html = 0;
    if (!empty($heal_rate_array)) {
        foreach ($heal_rate_array as $item) {
            $healingpower = floor($item['rate'] * $attack);
            $healing_rate_html += $healingpower * $item['hit_count'];
        }
    }

    // =========================================================
    // C. 実際のHTML出力部 (ビュー)
    // =========================================================
?>

    <?php /* 発動条件の出力 */ ?>
    <?php if (!empty($or_texts)): ?>
        <div class="skill-row">
            <span class="label-tag tag-cond">条件</span>
            <div class="skill-text-block">
                <?php foreach ($or_texts as $line): ?>
                    <div class="condition-line">
                        <span class="skill-text"><?php echo $line; ?></span>
                    </div>
                <?php endforeach; ?>
            </div>
        </div>
    <?php endif; ?>

    <?php /* 効果リストの出力 */ ?>
    <?php if ($group_data && is_array($group_data)): ?>
        <div class="skill-row">
            <span class="label-tag tag-effect">効果</span>
            <div class="skill-text-block">

                <?php if ($is_shift_mode && !empty($tab_data)): ?>
                    <div class="sugo-tab-container">

                        <ul class="sugo-tab-buttons">
                            <?php foreach ($tab_data as $index => $tab): ?>
                                <?php $active_class = ($index === 0) ? 'is-active' : ''; ?>
                                <li class="tab-btn <?php echo esc_attr($active_class); ?>" data-panel="<?php echo esc_attr($tab['id']); ?>">
                                    <?php echo $tab['label']; ?>
                                </li>
                            <?php endforeach; ?>
                        </ul>

                        <div class="sugo-tab-contents">
                            <?php foreach ($tab_data as $index => $tab): ?>
                                <?php $active_class = ($index === 0) ? 'is-active' : ''; ?>
                                <div class="tab-panel <?php echo esc_attr($active_class); ?>" id="<?php echo esc_attr($tab['id']); ?>">
                                    <?php foreach ($tab['effects'] as $eff): ?>
                                        <div class="skill-effect-line shift-effect">
                                            <span class="effect-num">(<?php echo esc_html($eff['num']); ?>) </span>
                                            <?php echo $eff['cond'] . $eff['effect']; ?>
                                        </div>
                                    <?php endforeach; ?>

                                    <?php if (!empty($tab['at_rate_html'])): ?>
                                        <div class="simple-firerate-container">
                                            <div class="simple-firerate-title">単純火力指数</div>
                                            <div class="simple-firerate-formula"><?php echo $tab['at_rate_html']; ?></div>
                                            <div class="simple-firerate-total"><span class="simple-firerate-equal">＝</span><?php echo number_format($tab['at_sum']); ?></div>
                                            <div class="simple-firerate-note">※バフ・デバフ・キラー等は考慮していません</div>
                                        </div>
                                    <?php endif; ?>
                                    <?php if (!empty($tab['heal_sum']) && $tab['heal_sum'] > 0): ?>
                                        <div class="simple-healingrate-container">
                                            <div class="simple-healingrate-title">単純回復指数</div>
                                            <div class="simple-healingrate-total"><?php echo number_format($tab['heal_sum']); ?></div>
                                            <div class="simple-healingrate-note">※バフ・威力補正等は考慮していません</div>
                                        </div>
                                    <?php endif; ?>
                                </div>
                            <?php endforeach; ?>
                        </div>

                    </div>
                <?php else: ?>
                    <?php if (!empty($normal_effects)): ?>
                        <?php $counter = 1; ?>
                        <?php foreach ($normal_effects as $cond_key => $effects): ?>
                            <?php
                            $cond_key = koto_replace_icons($cond_key);
                            $combined = koto_replace_icons(implode('＋', $effects));
                            ?>
                            <div class="skill-effect-line">
                                <span class="effect-num">(<?php echo $counter; ?>) </span>
                                <?php if ($cond_key !== 'base'): ?>
                                    <span class="skill-sub-cond-text"><?php echo $cond_key; ?></span>
                                <?php endif; ?>
                                <?php echo $combined; ?>
                            </div>
                            <?php $counter++; ?>
                        <?php endforeach; ?>
                    <?php endif; ?>
                    <?php if ($at_rate_html): ?>
                        <div class="simple-firerate-container">
                            <div class="simple-firerate-title">単純火力指数</div>
                            <div class="simple-firerate-formula"><?php echo $at_rate_html; ?></div>
                            <div class="simple-firerate-total"><span class="simple-firerate-equal">＝</span><?php echo number_format($at_sum__rate_html); ?></div>
                            <div class="simple-firerate-note">※バフ・デバフ・キラー等は考慮していません</div>
                        </div>
                    <?php endif; ?>
                    <?php if ($healing_rate_html > 0): ?>
                        <div class="simple-healingrate-container">
                            <div class="simple-healingrate-title">単純回復指数</div>
                            <div class="simple-healingrate-total"><?php echo number_format($healing_rate_html); ?></div>
                            <div class="simple-healingrate-note">※バフ・威力補正等は考慮していません</div>
                        </div>
                    <?php endif; ?>
                <?php endif; ?>
            </div>
        </div>
    <?php endif; ?>

    <?php return ob_get_clean(); ?>
<?php
}
/**
 * 5. リーダーとくせいHTML生成関数 (新規作成)
 *
 * @param int|null $post_id 投稿ID
 * @param bool $is_back_count 要素数も返すかどうかのフラグ
 * @return string|array 生成されたHTML文字列、または ['content' => HTML, 'count' => 数] の配列
 */
function get_koto_leader_skill_html($post_id = null, $is_back_count = false)
{
    if (!$post_id) $post_id = get_the_ID();
    $ls_patterns = koto_get_field_cached('ls_loop', $post_id);

    if (empty($ls_patterns)) return '';

    $status_map = ['poison' => '毒', 'sleep' => '睡眠', 'curse' => '呪い', 'confusion' => '混乱', 'pollution' => '汚染', 'burn' => '炎上', 'remodel' => '改造', 'weakness' => '衰弱', 'mutation' => '変異', 'erasure' => '消去', 'all' => '全て'];

    $ls_text = [];
    $count = 1;

    foreach ($ls_patterns as $pattern) {
        // 1. 対象キャラ文
        $target_parts = [];
        if (!empty($pattern['ls_target_chara_loop'])) {
            foreach ($pattern['ls_target_chara_loop'] as $target_row) {
                if (function_exists('get_koto_target_label')) {
                    $label = get_koto_target_label($target_row['target_field_group']);
                    if ($label) $target_parts[] = $label;
                }
            }
        }
        $target_raw = implode('・', $target_parts);
        $target_text = !empty($target_raw) ? '<span class="ls-target">' . esc_html($target_raw) . '</span>は' : '<span class="ls-target">味方全体</span>は';

        // 2. 条件文
        $or_parts = [];
        $wave_parts = '';
        if (!empty($pattern['ls_cond_pattern_loop'])) {
            foreach ($pattern['ls_cond_pattern_loop'] as $cond_pat) {
                $and_parts = [];
                if (!empty($cond_pat['ls_cond_loop'])) {
                    foreach ($cond_pat['ls_cond_loop'] as $cond) {
                        $type = $cond['ls_cond_type'];
                        $val  = $cond['ls_cond_val'];
                        switch ($type) {
                            case 'combo':
                                if ($val) $and_parts[] = "{$val}コンボ以上の時";
                                break;
                            case 'moji_count':
                                if ($val) $and_parts[] = "{$val}文字以上の時";
                                break;
                            case 'theme':
                                if ($val) $and_parts[] = "テーマ「{$val}」の言葉を作ると";
                                break;
                            case 'moji_contain':
                                if ($val) {
                                    $normalized_val = str_replace('，', ',', $val);
                                    $chars = array_filter(array_map('trim', explode(',', $normalized_val)));
                                    $joined_text = implode('・', $chars);
                                    if ($joined_text) $and_parts[] = (count($chars) > 1) ? "「{$joined_text}」のいずれかを含む言葉を作ると" : "「{$joined_text}」を含む言葉を作ると";
                                }
                                break;
                            case 'chara_num':
                                if (!empty($cond['ls_party_cond_loop'])) {
                                    $party_parts = [];
                                    foreach ($cond['ls_party_cond_loop'] as $p_cond) {
                                        if (function_exists('get_koto_target_label')) {
                                            $p_label = get_koto_target_label($p_cond['target_field_group']);
                                            $p_num   = $p_cond['need_chara_num'];
                                            $is_total = !empty($p_cond['total_tf']);
                                            if ($p_label && $p_num) {
                                                if ($is_total) {
                                                    $party_parts[] = "{$p_label}が合計{$p_num}体以上";
                                                } else {
                                                    $suffix = (mb_strpos($p_label, '・') !== false) ? '各' : '';
                                                    $party_parts[] = "{$p_label}が{$suffix}{$p_num}体以上";
                                                }
                                            }
                                        }
                                    }
                                    if (!empty($party_parts)) $and_parts[] = "デッキに" . implode('、', $party_parts) . "いると";
                                }
                                break;
                            case 'wave_count':
                                $and_parts[] = "WAVEが進むごとに";
                                $limit_wave = isset($pattern['limit_wave_count']) ? $pattern['limit_wave_count'] : '';
                                if ($limit_wave) $wave_parts = "({$limit_wave}WAVEまで)";
                                break;
                            case 'cooperate':
                                $cooperater = [];
                                if (!empty($cond['cooperate_target_loop'])) {
                                    foreach ($cond['cooperate_target_loop'] as $target_obj) {
                                        $cooperater[] = get_koto_target_label($target_obj);
                                    }
                                }
                                $cooperater_text = implode('と', $cooperater) . 'の味方';
                                $and_parts[] = "{$cooperater_text}が同時に文字を作った時";
                                break;
                        }
                    }
                }
                if (!empty($and_parts)) $or_parts[] = implode('、', $and_parts);
            }
        }
        $condition_text = !empty($or_parts) ? implode(' または ', $or_parts) . '、' : '';

        // 3. 効果文
        $effect_parts = [];
        $ls_type = $pattern['ls_type'];
        $effect_text = '';
        $turn_count = $pattern['turn_count'] ? "{$pattern['turn_count']}ターン" : '';
        // 変数の初期化
        $s_rate = '（未入力）';
        $s_type = '';

        if ($ls_type === 'exp_up') {
            $mag = $pattern['exp_magnification'];
            if ($mag) $effect_parts[] = "獲得経験値{$mag}%UP";
            $target_text = '';
        } elseif ($ls_type === 'converged') {
            $conv_rate_1 = $pattern['converge_rate_1'] ? $pattern['converge_rate_1'] : '(未入力)';
            $conv_rate_2 = $pattern['converge_rate_2'] ? $pattern['converge_rate_2'] : '(未入力)';
            if (!empty($conv_rate_1) && !empty($conv_rate_2)) {
                $adjusted_target_text = str_replace('は', '', $target_text);
                $target_text = '';
                $effect_parts[] = "{$adjusted_target_text}の全体攻撃に収束効果を付与<br>一体：{$conv_rate_1}倍、二体：{$conv_rate_2}倍";
            }
        } elseif ($ls_type === 'corruption') {
            if (!empty($pattern['ls_status_loop'])) {
                foreach ($pattern['ls_status_loop'] as $status) {
                    $s_type = $status['ls_status'];
                    $s_rate = isset($status['rate']) && $status['rate'] !== '' ? $status['rate'] : '（未入力）';
                }
            }
            $adjusted_target_text = str_replace('は', '', $target_text);
            $effect_parts[] = "{$adjusted_target_text}がわざ・すごわざ・コトわざでダメージを与えた時、腐敗{$s_rate}%を{$turn_count}付与";
            $target_text = '';
        } elseif ($ls_type === 'over_healing') {
            $effect_parts[] = "HP上限を超えて回復した時、超過した分だけ固定ダメージ";
        } elseif ($ls_type === 'over_attack') {
            $buff_count = $pattern['buff_count'];
            $adjusted_target_text = str_replace('は', '', $target_text);
            $effect_parts[] = "{$adjusted_target_text}の攻撃回数を記録する。１０回を超えると記録回数を１０回消費して以下の効果を発動する <br> 次のターン開始時、2ターンの間、手札の{$adjusted_target_text}に" . koto_get_buff_icon_html('atk', 'buff', $buff_count) . " <br> この効果は１ターンに一度しか発動しない";
            $target_text = '';
        } elseif ($ls_type === 'random_crit') {
            if (!empty($pattern['ls_status_loop'])) {
                foreach ($pattern['ls_status_loop'] as $status) {
                    $s_type = $status['ls_status'];
                    $s_rate = isset($status['rate']) && $status['rate'] !== '' ? $status['rate'] : '（未入力）';
                }
            }
            $adjusted_target_text = str_replace('は', '', $target_text);
            $effect_parts[] = "{$adjusted_target_text}の乱打のクリティカル率{$s_rate}%UP";
            $target_text = '';
        } elseif ($ls_type === 'damage_cut') {
            if (!empty($pattern['ls_status_loop'])) {
                foreach ($pattern['ls_status_loop'] as $status) {
                    $s_type = $status['ls_status'];
                    $s_rate = isset($status['rate']) && $status['rate'] !== '' ? $status['rate'] : '（未入力）';
                }
            }
            $adjusted_target_text = str_replace('は', '', $target_text);
            $effect_parts[] = "{$adjusted_target_text}の受ける{$s_rate}以下のダメージを無効化";
            $target_text = '';
        } elseif ($ls_type === 'combo_buff') {
            if (!empty($pattern['ls_status_loop'])) {
                foreach ($pattern['ls_status_loop'] as $status) {
                    $s_type = $status['ls_status'];
                    $s_rate = isset($status['rate']) && $status['rate'] !== '' ? $status['rate'] : '（未入力）';
                }
            }
            $adjusted_target_text = str_replace('は', '', $target_text);
            $effect_parts[] = "コンボ数に応じて手札の{$adjusted_target_text}に次のターン開始時" . koto_get_buff_icon_html('atk', 'buff', '') . " <br> 8コンボ以上で" . koto_get_buff_icon_html('atk', 'buff', 2) . "、4コンボごとにバフ数が1ずつ増加する";
            $target_text = '';
        } elseif ($ls_type === 'reflection') {
            if (!empty($pattern['ls_status_loop'])) {
                foreach ($pattern['ls_status_loop'] as $status) {
                    $s_type = $status['ls_status'];
                    $s_rate = isset($status['rate']) && $status['rate'] !== '' ? $status['rate'] : '（未入力）';
                }
            }
            $adjusted_target_text = str_replace('は', '', $target_text);
            $effect_parts[] = "敵ターン終了時、敵全体に{$adjusted_target_text}が受けた合計ダメージの{$s_rate}倍の無属性ダメージを与える";
            $target_text = '';
        } elseif ($ls_type === 'per_unit') {
            if (!empty($pattern['per_unit_loop'])) {
                foreach ($pattern['per_unit_loop'] as $pu_row) {
                    $p_label = '味方';
                    if (function_exists('get_koto_target_label')) {
                        $p_label = str_replace(['の味方'], '', get_koto_target_label($pu_row['target_field_group']));
                    }
                    if ($p_label === '味方全体') $p_label = '全キャラ';
                    if (!empty($pu_row['ls_status_loop'])) {
                        foreach ($pu_row['ls_status_loop'] as $status) {
                            $s_type = $status['ls_status'];
                            $s_rate = isset($status['rate']) && $status['rate'] !== '' ? $status['rate'] : '（未入力）';
                            if ($s_rate !== '') {
                                switch ($s_type) {
                                    case 'hp':
                                        $effect_parts[] = "HPをデッキ内の{$p_label}×{$s_rate}%UP";
                                        break;
                                    case 'atk':
                                        $effect_parts[] = "ATKをデッキ内の{$p_label}×{$s_rate}%UP";
                                        break;
                                    case 'mitigation':
                                        $effect_parts[] = "受けるダメージをデッキ内の{$p_label}×{$s_rate}%軽減";
                                        break;
                                    case 'resistance':
                                        $r_type  = isset($status['resist_status']) ? $status['resist_status'] : '';
                                        $r_label = isset($status_map[$r_type]) ? $status_map[$r_type] : $r_type;
                                        $effect_parts[] = "{$r_label}耐性をデッキ内の{$p_label}×{$s_rate}%";
                                        break;
                                    case 'crit_rate':
                                        $effect_parts[] = "クリティカル率をデッキ内の{$p_label}×{$s_rate}%UP";
                                        break;
                                    case 'crit_damage':
                                        $effect_parts[] = "クリティカルダメージをデッキ内の{$p_label}×{$s_rate}%UP";
                                        break;
                                }
                            }
                        }
                    }
                }
            }
        } else { // fixed
            if (!empty($pattern['ls_status_loop'])) {
                foreach ($pattern['ls_status_loop'] as $status) {
                    $s_type = $status['ls_status'];
                    $s_rate = isset($status['rate']) && $status['rate'] !== '' ? $status['rate'] : '（未入力）';
                    if ($s_rate !== '') {
                        switch ($s_type) {
                            case 'hp':
                                $effect_parts[] = "HP{$s_rate}%UP";
                                break;
                            case 'atk':
                                $effect_parts[] = "ATK{$s_rate}%UP";
                                break;
                            case 'mitigation':
                                $effect_parts[] = "受けるダメージを{$s_rate}%軽減";
                                break;
                            case 'resistance':
                                $r_type  = isset($status['resist_status']) ? $status['resist_status'] : '';
                                $r_label = isset($status_map[$r_type]) ? $status_map[$r_type] : $r_type;
                                $effect_parts[] = "{$r_label}耐性{$s_rate}%";
                                break;
                            case 'crit_rate':
                                $effect_parts[] = "クリティカル率を{$s_rate}%UP";
                                break;
                            case 'crit_damage':
                                $effect_parts[] = "クリティカルダメージを{$s_rate}%UP";
                                break;
                        }
                    }
                }
            }
        }
        if (empty($effect_text)) $effect_text = implode('、', $effect_parts);
        $ls_text[] = '<div class="leader-effect-line"><span class ="effect-num">（' . $count . '）</span>' . $condition_text . $target_text . $effect_text . $wave_parts . '</div>';
        $count++;
    }
    if ($is_back_count) {
        return ['content' => koto_replace_icons(implode('', $ls_text)), 'count' => $count];
    }
    return koto_replace_icons(implode('', $ls_text));
}

/**
 * 6. 祝福 / EX祝福 / とくせい1・2用：すごわざ条件解放リスト取得関数
 *
 * @param int|null $post_id 投稿ID
 * @param string $target_place 解放場所（'blessing', 'ex_blessing', 'trait1', 'trait2'）
 * @return array 条件追加のテキスト配列
 */
function get_koto_blessing_sugo_list($post_id = null, $target_place = 'blessing')
{
    if (!$post_id) $post_id = get_the_ID();
    $cond_rows = koto_get_field_cached('sugowaza_condition', $post_id);
    $results = [];

    if ($cond_rows) {
        $is_trait_target = in_array($target_place, ['trait1', 'trait2', 'first_trait', 'second_trait'], true);
        foreach ($cond_rows as $row) {
            // ACF上の歴史的タイポ 'get_palce' フォールバック、および EX祝福のハイフン表記 'ex-blessing' を許容
            $place = !empty($row['get_palce']) ? $row['get_palce'] : (!empty($row['get_place']) ? $row['get_place'] : 'default');
            $is_target = false;
            if ($target_place === 'blessing') {
                $is_target = ($place === 'blessing');
            } elseif ($target_place === 'ex_blessing' || $target_place === 'ex-blessing') {
                $is_target = ($place === 'ex_blessing' || $place === 'ex-blessing');
            } elseif ($target_place === 'trait1' || $target_place === 'first_trait') {
                $is_target = ($place === 'trait1');
            } elseif ($target_place === 'trait2' || $target_place === 'second_trait') {
                $is_target = ($place === 'trait2');
            }

            if ($is_target) {
                $loop = isset($row['sugo_cond_loop']) ? $row['sugo_cond_loop'] : [];
                $cond_str = koto_format_sugo_cond_items($loop, 'list');

                if ($is_trait_target) {
                    $aff_name = koto_get_primary_affiliation_name($post_id, 'グループ条件');
                    $results[] = 'デッキ内に「' . esc_html($aff_name) . '」の味方がいるとき、すごわざ条件追加：' . esc_html($cond_str);
                } else {
                    $pt = isset($row['need_blessing_point']) ? $row['need_blessing_point'] : '';
                    $pt_html = $pt ? "<span class='blessing-pt'>(" . esc_html($pt) . "pt)</span>" : "";
                    $results[] = 'すごわざ条件追加：' . esc_html($cond_str) . ($pt_html ? ' ' . $pt_html : '');
                }
            }
        }
    }
    return $results;
}

/**
 * 6-1. とくせい1 / とくせい2用：すごわざ条件解放リスト取得関数
 *
 * @param int|null $post_id 投稿ID
 * @param string $target_place 解放場所（'trait1' または 'trait2'）
 * @return array 条件追加のテキスト配列
 */
function get_koto_trait_sugo_list($post_id = null, $target_place = 'trait1')
{
    return get_koto_blessing_sugo_list($post_id, $target_place);
}

/**
 * 6-2. EX祝福とくせい用：すごわざ条件解放リスト取得関数
 *
 * @param int|null $post_id 投稿ID
 * @return array 条件追加のテキスト配列
 */
function get_koto_ex_blessing_sugo_list($post_id = null)
{
    return get_koto_blessing_sugo_list($post_id, 'ex_blessing');
}

/**
 * 6-3. 祝福 / EX祝福カードのHTML一括生成関数
 *
 * @param array|null $blessing_loop 祝福とくせいループデータ
 * @param bool $is_ex EX祝福かどうか（true: EX祝福, false: 通常祝福）
 * @param int|null $post_id 投稿ID
 * @return string 生成されたカードHTML（表示項目がない場合は空文字列）
 */
function get_koto_blessing_card_html($blessing_loop, $is_ex = false, $post_id = null)
{
    if (!$post_id) $post_id = get_the_ID();
    $has_blessing_data = ($blessing_loop && is_array($blessing_loop));

    // 1. 文字追加情報の取得（通常祝福のみ）
    $add_moji_blessing = '';
    if (!$is_ex && function_exists('get_koto_add_moji_html')) {
        $moji_res = get_koto_add_moji_html('blessing');
        $add_moji_blessing = $moji_res[0] ?? '';
    }

    // 2. すごわざ条件解放情報の取得
    if ($is_ex) {
        $add_sugo_list = function_exists('get_koto_ex_blessing_sugo_list') ? get_koto_ex_blessing_sugo_list($post_id) : [];
    } else {
        $add_sugo_list = function_exists('get_koto_blessing_sugo_list') ? get_koto_blessing_sugo_list($post_id) : [];
    }

    if (!$has_blessing_data && !$add_moji_blessing && empty($add_sugo_list)) {
        return '';
    }

    $badge_class = $is_ex ? 'badge-ex-blessing' : 'badge-blessing';
    $badge_label = $is_ex ? 'EX祝福とくせい' : '祝福とくせい';

    ob_start();
    $i = 1;

    // A. 文字追加の表示
    if ($add_moji_blessing):
    ?>
        <div class="skill-effect-line blessing-effect-line">
            <span class="effect-num">(<?php echo $i; ?>) </span>
            <?php echo $add_moji_blessing; ?>
        </div>
    <?php
        $i++;
    endif;

    // B. すごわざ条件追加の表示
    if (!empty($add_sugo_list)):
        foreach ($add_sugo_list as $line):
    ?>
            <div class="skill-effect-line blessing-effect-line">
                <span class="effect-num">(<?php echo $i; ?>) </span>
                <?php echo $line; ?>
            </div>
    <?php
            $i++;
        endforeach;
    endif;

    // C. 祝福とくせいループの表示
    if ($has_blessing_data):
        foreach ($blessing_loop as $row):
            $levels_data = [];
            $t_type = $row['trait_type'] ?? '';
            $pt_pattern = (!empty($row['pt_pattern'])) ? $row['pt_pattern'] : 'default';
            if (in_array($t_type, ['mode_shift', 'gimmick', 'add_moji'], true)) {
                $pt_pattern = 'single';
            }
            $points = [];

            if ($pt_pattern === 'default') {
                $points = [1, 2, 3, 4, 5, 7, 9, 12, 15, 20];
            } elseif ($pt_pattern === 'single') {
                $raw_pt = isset($row['need_point']) ? $row['need_point'] : '';
                $points = [$raw_pt];
            } elseif ($pt_pattern === 'csv') {
                $raw_pt = isset($row['need_point']) ? $row['need_point'] : '';
                $points = $raw_pt !== '' ? array_map('trim', explode(',', $raw_pt)) : [];
            }

            $values = [];
            $lv_count = count($points);

            if ($pt_pattern === 'single') {
                $val = isset($row['blessing_value']) ? $row['blessing_value'] : '';
                $values[] = $val;
            } else {
                $calc_type = isset($row['blessing_level_value']) ? $row['blessing_level_value'] : 'csv';
                if ($calc_type === 'min_max') {
                    $min = isset($row['min_value']) ? (float)$row['min_value'] : 0;
                    $max = isset($row['max_value']) ? (float)$row['max_value'] : 0;
                    $gaps = $lv_count - 1;

                    if ($gaps > 0) {
                        $diff = $max - $min;
                        if ($diff % $gaps === 0) {
                            $step = $diff / $gaps;
                            for ($k = 0; $k < $lv_count; $k++) $values[] = $min + ($step * $k);
                        } elseif ($gaps > 0) {
                            $val = $min;
                            $values[] = $val;
                            $base_step = floor($diff / $gaps);
                            $remainder = $diff % $gaps;
                            for ($k = 0; $k < $gaps; $k++) {
                                $step = $base_step + ($k < $remainder ? 1 : 0);
                                $val += $step;
                                $values[] = $val;
                            }
                        } else {
                            $step_float = $diff / $gaps;
                            for ($k = 0; $k < $lv_count; $k++) $values[] = round($min + ($step_float * $k));
                        }
                    } else {
                        $values[] = $min;
                    }
                } else {
                    $raw_val = isset($row['blessing_value']) ? $row['blessing_value'] : '';
                    if ($raw_val === '200!') {
                        $raw_val = '200,225,250,275,300,330,360,390,420,450';
                    }
                    $values = $raw_val !== '' ? array_map('trim', explode(',', $raw_val)) : [];
                }
            }

            foreach ($points as $k => $pt) {
                $val = isset($values[$k]) ? $values[$k] : '';
                $temp_row = $row;
                $temp_row['trait_rate'] = $val;
                $temp_row['_is_blessing'] = true;

                $generated_text = function_exists('get_koto_trait_text_from_row') ? get_koto_trait_text_from_row($temp_row) : '';
                $lv_label = ($pt_pattern === 'single') ? '' : ($k + 1);

                $levels_data[] = [
                    'blessing_level' => $lv_label,
                    'need_point'     => $pt,
                    'generated_text' => $generated_text
                ];
            }

            if (empty($levels_data)) continue;

            $first_lv = $levels_data[0];
            $rest_lvs = array_slice($levels_data, 1);
            $has_rest = !empty($rest_lvs);

            $text_first   = $first_lv['generated_text'];
            $pt_first     = $first_lv['need_point'];
            $lv_num_first = $first_lv['blessing_level'];

            if ($text_first):
    ?>
                <div class="skill-effect-line blessing-effect-line">
                    <div class="blessing-acc-row">
                        <span class="effect-num blessing-effect-num">(<?php echo $i; ?>)</span>
                        <div class="blessing-accordion-wrapper">
                            <div class="blessing-acc-header <?php echo $has_rest ? 'is-toggle' : ''; ?>">
                                <span class="blessing-level-item">
                                    <?php if ($lv_num_first): ?>
                                        <span class="blessing-lv-label">Lv.<?php echo $lv_num_first; ?></span>
                                    <?php endif; ?>
                                    <?php if ($pt_first): ?>
                                        <span class="blessing-pt-label">(<?php echo $pt_first; ?>pt)</span>
                                    <?php endif; ?>
                                    <?php echo ($lv_num_first || $pt_first) ? ': ' : ''; ?><?php echo $text_first; ?>
                                </span>
                                <?php if ($has_rest): ?><span class="acc-icon">▼</span><?php endif; ?>
                            </div>
                            <?php if ($has_rest): ?>
                                <div class="blessing-acc-body">
                                    <?php foreach ($rest_lvs as $lv_row): ?>
                                        <div class="blessing-level-item">
                                            <?php if ($lv_row['blessing_level']): ?>
                                                <span class="blessing-lv-label">Lv.<?php echo $lv_row['blessing_level']; ?></span>
                                            <?php endif; ?>
                                            <?php if ($lv_row['need_point']): ?>
                                                <span class="blessing-pt-label">(<?php echo $lv_row['need_point']; ?>pt)</span>
                                            <?php endif; ?>
                                            <?php echo ($lv_row['blessing_level'] || $lv_row['need_point']) ? ': ' : ''; ?><?php echo $lv_row['generated_text']; ?>
                                        </div>
                                    <?php endforeach; ?>
                                </div>
                            <?php endif; ?>
                        </div>
                    </div>
                </div>
    <?php
                $i++;
            endif;
        endforeach;
    endif;

    $inner_lines_html = ob_get_clean();
    if (trim($inner_lines_html) === '') {
        return '';
    }

    ob_start();
    ?>
    <div class="skill-card card-blessing">
        <div class="skill-badge-area">
            <span class="skill-badge <?php echo esc_attr($badge_class); ?>"><?php echo esc_html($badge_label); ?></span>
        </div>
        <div class="skill-text-area">
            <div class="skill-row">
                <span class="label-tag tag-effect">効果</span>
                <div class="skill-text-block">
                    <?php echo $inner_lines_html; ?>
                </div>
            </div>
        </div>
    </div>
    <?php
    return ob_get_clean();
}

/**
 * バフ・デバフアイコンHTMLを生成する
 *
 * @param string          $stat      ステータス種別 ('atk' | 'def' | 'deff' | 'crit' | 'crit_rate')
 * @param string          $direction 増減方向 ('buff' | 'debuff')
 * @param int|string|null $value     段階数など（空文字・nullの場合はアイコンのみ出力）
 * @return string 生成されたHTML
 */
function koto_get_buff_icon_html($stat, $direction = 'buff', $value = '')
{
    $stat_key = strtolower((string) $stat);
    $stat_map = [
        'atk'       => ['slug' => 'atk',  'label' => 'ATK'],
        'def'       => ['slug' => 'deff', 'label' => 'DEF'],
        'deff'      => ['slug' => 'deff', 'label' => 'DEF'],
        'crit'      => ['slug' => 'crit', 'label' => 'クリティカル率'],
        'crit_rate' => ['slug' => 'crit', 'label' => 'クリティカル率'],
    ];
    if (!isset($stat_map[$stat_key])) {
        return '';
    }

    $dir_key   = (strtolower((string) $direction) === 'debuff') ? 'debuff' : 'buff';
    $dir_label = ($dir_key === 'debuff') ? 'デバフ' : 'バフ';

    $slug  = $stat_map[$stat_key]['slug'];
    $label = $stat_map[$stat_key]['label'] . $dir_label;
    static $upload_base_url = null;
    if ($upload_base_url === null) {
        $upload_dir = function_exists('wp_upload_dir') ? wp_upload_dir() : [];
        $upload_base_url = !empty($upload_dir['baseurl'])
            ? rtrim($upload_dir['baseurl'], '/')
            : 'https://www.kotodaman-db.com/wp-content/uploads';
    }
    $url = $upload_base_url . '/2026/12/icon-' . $slug . '-' . $dir_key . '.png';

    $img_tag = '<img src="' . esc_url($url) . '" alt="' . esc_attr($label) . '" class="buff-icon-img" width="29" height="29" loading="lazy">';

    $val_str = ($value === null) ? '' : trim((string) $value);
    if ($val_str === '') {
        return '<span class="buff-icon-token">' . $img_tag . '</span>';
    }

    // 全角数字を半角数字に正規化
    $val_str = mb_convert_kana($val_str, 'n', 'UTF-8');
    return '<span class="buff-icon-token">' . $img_tag . '<span class="buff-icon-count">×' . esc_html($val_str) . '</span></span>';
}

/**
 * アイコン画像の自動置換関数
 * テキスト内の属性・種族名をアイコンのimgタグに置換する
 *
 * @param string $buffer 置換対象のテキストバッファ
 * @return string 置換後のテキスト
 */
function koto_replace_icons($buffer)
{
    // ==========================================
    // 0. 除外（マスク）処理
    // ==========================================
    $ignore_words = [
        '植物・',
        '花火・',
        '生き物・',
        '黄泉津大神・',
        '主宰神・',
        '魔神・',
    ];

    $ignore_patterns = [
        '/<span\b[^>]*class=["\'][^"\']*\bbuff-icon-token\b[^"\']*["\'][^>]*>(?:<img\b[^>]*>)(?:<span\b[^>]*class=["\']buff-icon-count["\'][^>]*>.*?<\/span>)?<\/span>/us',
        '/<h1\b[^>]*>.*?<\/h1>/us',
        '/<([a-z0-9]+)\b[^>]*class=["\'][^"\']*(?:prev-post-title|next-post-title|entry-title|grid-char-name|tab-text|tab-link)[^"\']*["\'][^>]*>.*?<\/\1>/us',
        '/<title>.*?<\/title>/us',
        '/=["\'][^"\']*["\']/s',
    ];

    if (! empty($ignore_words)) {
        $ignore_regex_parts = array_map(function ($word) {
            return preg_quote($word, '/');
        }, $ignore_words);
        $ignore_patterns[] = '/' . implode('|', $ignore_regex_parts) . '/u';
    }

    /** @var array<string, string> $saved_masks */
    $saved_masks = [];
    foreach ($ignore_patterns as $pattern) {
        $buffer = preg_replace_callback($pattern, function (array $matches) use (&$saved_masks) {
            $placeholder = '##MASK_' . (string) count($saved_masks) . '##';
            $saved_masks[$placeholder] = $matches[0];
            return $placeholder;
        }, $buffer);
    }

    // ==========================================
    // 1. 属性の置換処理
    // ==========================================
    $slug_map = koto_get_attr_map() ?? [];
    $keys_regex = implode('|', array_keys($slug_map));
    $pattern_attr = '/(' . $keys_regex . ')(属性|・)/u';

    $buffer = preg_replace_callback($pattern_attr, function ($matches) use ($slug_map) {
        $element_name = $matches[1];
        $suffix       = $matches[2];

        if (! isset($slug_map[$element_name])) return $matches[0];

        $slug = $slug_map[$element_name];
        // 軽量版WebP (150x150) を指定
        $icon_url = 'https://www.kotodaman-db.com/wp-content/uploads/2025/12/icon-' . $slug . '-150x150.png.webp';

        // width/heightを指定してCLSを防止
        $img_tag = '<img src="' . $icon_url . '" alt="' . $element_name . '属性" class="attr-icon-img" width="29" height="29" loading="lazy">';

        return ($suffix === '・') ? $img_tag . '・' : $img_tag;
    }, $buffer);

    // ==========================================
    // 2. 種族の置換処理
    // ==========================================
    $slug_map_race = koto_get_species_map();
    $race_keys_regex = implode('|', array_keys($slug_map_race));
    $pattern_race = '/(' . $race_keys_regex . ')(種族|・)/u';

    $buffer = preg_replace_callback($pattern_race, function ($matches) use ($slug_map_race) {
        $name   = $matches[1];
        $suffix = $matches[2];

        if (! isset($slug_map_race[$name])) return $matches[0];

        $slug = $slug_map_race[$name];
        // 軽量版WebP (150x150) を指定
        $icon_url = 'https://www.kotodaman-db.com/wp-content/uploads/2025/12/icon-' . $slug . '-150x150.png.webp';

        $img_tag = '<img src="' . $icon_url . '" alt="' . $name . '種族" class="species-icon-img" width="29" height="29" loading="lazy">';

        return ($suffix === '・') ? $img_tag . '・' : $img_tag;
    }, $buffer);

    // ==========================================
    // 2-5. バフ・デバフの自動置換処理（自由記述フォールバック）
    // ==========================================
    $pattern_buff = '/(ATK|攻撃力|攻撃|アタック|DEF|防御力|防御|ディフェンス|クリティカル発生率|クリティカル率|クリ率|クリティカル)(?:を)?([0-9０-９]+)段階\s*(バフ|デバフ|UP|アップ|強化|上昇|DOWN|ダウン|低下|減少)(?:を付与する|を付与)?/iu';
    $buffer = preg_replace_callback($pattern_buff, function ($matches) {
        $raw_stat = $matches[1];
        $raw_val  = $matches[2];
        $raw_dir  = $matches[3];

        if (preg_match('/^(ATK|攻撃力|攻撃|アタック)$/iu', $raw_stat)) {
            $stat = 'atk';
        } elseif (preg_match('/^(DEF|防御力|防御|ディフェンス)$/iu', $raw_stat)) {
            $stat = 'def';
        } else {
            $stat = 'crit';
        }

        $dir = preg_match('/^(デバフ|DOWN|ダウン|低下|減少)$/iu', $raw_dir) ? 'debuff' : 'buff';
        return koto_get_buff_icon_html($stat, $dir, $raw_val);
    }, $buffer);

    // ==========================================
    // 3. マスク解除
    // ==========================================
    if (! empty($saved_masks)) {
        $buffer = str_replace(array_keys($saved_masks), array_values($saved_masks), $buffer);
    }

    return $buffer;
}

/**
 * 属性・種族アイコン 自動置換機能（出力バッファリング開始）
 *
 * @return void
 */
function global_replace_buffer_end()
{
    if (is_admin()) return;

    if (ob_get_length()) {
        ob_end_flush();
    }
}

// ページ送りにおいてキャラを実装日順に並べるためのカスタムフィルター
// 前後の記事取得時にカスタムフィールドのテーブルを結合
add_filter('get_previous_post_join', 'koto_adjacent_post_join');
add_filter('get_next_post_join',     'koto_adjacent_post_join');
function koto_adjacent_post_join($join)
{
    global $wpdb;
    if (is_singular('character')) {
        $join .= " INNER JOIN $wpdb->postmeta AS pm ON p.ID = pm.post_id AND pm.meta_key = '実装月（わかれば実装日）'";
    }
    return $join;
}

// 取得条件を実装日（と同日時の場合の投稿ID）の比較に変更
add_filter('get_previous_post_where', 'koto_adjacent_post_where_previous');
add_filter('get_next_post_where',     'koto_adjacent_post_where_next');

function koto_adjacent_post_where_previous($where)
{
    return build_koto_adjacent_post_where(true);
}

function koto_adjacent_post_where_next($where)
{
    return build_koto_adjacent_post_where(false);
}

function build_koto_adjacent_post_where($is_previous)
{
    global $wpdb, $post;

    if (! is_singular('character')) {
        return "";
    }

    $current_date = get_post_meta($post->ID, '実装月（わかれば実装日）', true);
    if (! $current_date) {
        return "";
    }

    $op    = $is_previous ? '<' : '>';
    $order = $is_previous ? '<' : '>';

    return $wpdb->prepare(
        "WHERE p.post_type = 'character' AND p.post_status = 'publish' 
        AND (pm.meta_value $op %s OR (pm.meta_value = %s AND p.ID $order %d))",
        $current_date,
        $current_date,
        $post->ID
    );
}

// 並び順を実装日順（同日なら投稿ID順）に変更
add_filter('get_previous_post_sort', 'koto_adjacent_post_sort_previous');
add_filter('get_next_post_sort',     'koto_adjacent_post_sort_next');

function koto_adjacent_post_sort_previous($sort)
{
    return is_singular('character') ? "ORDER BY pm.meta_value DESC, p.ID DESC LIMIT 1" : $sort;
}

function koto_adjacent_post_sort_next($sort)
{
    return is_singular('character') ? "ORDER BY pm.meta_value ASC, p.ID ASC LIMIT 1" : $sort;
}
