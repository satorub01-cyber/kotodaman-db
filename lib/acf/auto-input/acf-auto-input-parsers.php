<?php
if (!defined('ABSPATH')) exit;
require_once __DIR__ . '/acf-auto-input-helpers.php';
require_once __DIR__ . '/acf-auto-input-blessing.php';

/**
 * とくせい文言を解析し、条件部と効果部を結合したACF行配列を返す。
 *
 * @param string $text とくせい入力文言。
 * @param array<string, array<int, array<string, mixed>>> $grouped_csv 種別グループ済みCSV。
 * @param string $input_key 入力欄識別キー。
 * @return array<int, array<string, mixed>> とくせいループに投入する行配列。
 */
function koto_parse_trait($text, $grouped_csv, $input_key = '')
{
    $parts = koto_split_by_circled_numbers($text);

    $results = [];
    foreach ($parts as $part) {
        $remaining_text = $part;
        $conditions = [];

        $condition_rows = $grouped_csv['とくせい条件'] ?? [];
        $condition_match_options = [
            'no_match_return' => null,
            'empty_acf_return' => null,
        ];
        while (true) {
            // とくせい条件は文の前半部分なので「前方一致」でマッチさせる
            $match = koto_match_csv_template(
                $remaining_text,
                $condition_rows,
                $input_key,
                'prefix',
                $condition_match_options
            );
            if (!koto_is_csv_template_match($match)) {
                break;
            }
            if ($match['acf_data'] !== null) {
                foreach (koto_ensure_acf_data_list($match['acf_data']) as $acf_item) {
                    if (empty($acf_item)) {
                        continue;
                    }
                    if (isset($acf_item['condition_type_loop']) && is_array($acf_item['condition_type_loop'])) {
                        foreach ($acf_item['condition_type_loop'] as $cond_item) {
                            $conditions[] = $cond_item;
                        }
                    } else {
                        $conditions[] = $acf_item;
                    }
                }
            }
            // 条件がなくても文言がマッチしていれば前方テキストを削る
            $remaining_text = trim(mb_substr($remaining_text, mb_strlen($match['matched_text'])));
        }

        $trait_rows = $grouped_csv['とくせい'] ?? [];
        $effect_data = [];
        $effect_rows = [];

        // 複合ギミック（2つ以上のギミック効果を含む文言）を分解・照合する
        if (function_exists('koto_split_compound_gimmick_clauses')) {
            $compound_clauses = koto_split_compound_gimmick_clauses($remaining_text);
            if (count($compound_clauses) >= 2) {
                $all_matched = true;
                $compound_effect_rows = [];
                foreach ($compound_clauses as $clause) {
                    $clause_match = koto_match_csv_template($clause, $trait_rows, $input_key, 'exact');
                    if (!koto_is_csv_template_match($clause_match)) {
                        $all_matched = false;
                        break;
                    }
                    foreach (koto_ensure_acf_data_list($clause_match['acf_data']) as $row) {
                        if (is_array($row) && !empty($row)) {
                            $compound_effect_rows[] = $row;
                        }
                    }
                }
                if ($all_matched && !empty($compound_effect_rows)) {
                    $effect_rows = $compound_effect_rows;
                }
            }
        }

        // 複数サブ属性の連結文字変換（「サブ属性として火属性の文字「れ」・水属性の文字「か」…を追加する」）を個別照合
        if (empty($effect_rows) && function_exists('koto_split_multi_sub_attr_moji_clauses')) {
            $sub_attr_clauses = koto_split_multi_sub_attr_moji_clauses($remaining_text);
            if (count($sub_attr_clauses) >= 2) {
                $all_sub_matched = true;
                $sub_attr_effect_rows = [];
                foreach ($sub_attr_clauses as $clause) {
                    $clause_match = koto_match_csv_template($clause, $trait_rows, $input_key, 'exact');
                    if (!koto_is_csv_template_match($clause_match)) {
                        $all_sub_matched = false;
                        break;
                    }
                    foreach (koto_ensure_acf_data_list($clause_match['acf_data']) as $row) {
                        if (is_array($row) && !empty($row)) {
                            $sub_attr_effect_rows[] = $row;
                        }
                    }
                }
                if ($all_sub_matched && !empty($sub_attr_effect_rows)) {
                    $effect_rows = $sub_attr_effect_rows;
                }
            }
        }

        // まず完全一致を優先し、条件の消し残りがある場合のみ最長後方一致で照合する
        if (empty($effect_rows)) {
            $match = koto_match_csv_template($remaining_text, $trait_rows, $input_key, 'exact');
            if (!koto_is_csv_template_match($match)) {
                $match = koto_match_csv_template($remaining_text, $trait_rows, $input_key, 'suffix', [
                    'match_strategy' => 'longest',
                ]);
            }
            $effect_rows = koto_is_csv_template_match($match)
                ? koto_ensure_acf_data_list($match['acf_data'])
                : [];
        }

        foreach ($effect_rows as $effect_data) {
            if (!is_array($effect_data) || empty($effect_data)) {
                continue;
            }
            if (isset($effect_data['gimmick_prefix'])) {
                unset($effect_data['gimmick_prefix']);
            }
            if (
                ($input_key === 'auto_input_trait1' || $input_key === 'auto_input_trait2')
                && ($effect_data['trait_type'] ?? '') === 'sugowaza_condition'
                && !empty($effect_data['sugowaza_condition'])
            ) {
                $cond_raw = (string) $effect_data['sugowaza_condition'];
                $cond_preprocessed = koto_preprocess_text($cond_raw, 'すごわざ発動条件');
                $cond_rows = koto_parse_sugowaza_condition($cond_preprocessed, $grouped_csv, 'auto_input_sugowaza_condition');
                $target_place = ($input_key === 'auto_input_trait2') ? 'trait2' : 'trait1';
                $valid_cond_rows = [];
                foreach ($cond_rows as $c_row) {
                    if (is_array($c_row) && !empty($c_row['sugo_cond_loop'])) {
                        $c_row['get_palce'] = $target_place;
                        $c_row['_target_repeater'] = 'sugowaza_condition';
                        $valid_cond_rows[] = $c_row;
                    }
                }
                if (!empty($valid_cond_rows)) {
                    foreach ($valid_cond_rows as $vc_row) {
                        $results[] = $vc_row;
                    }
                } elseif (function_exists('koto_record_auto_input_message')) {
                    koto_record_auto_input_message('warnings', $input_key, [
                        sprintf('%s のすごわざ発動条件を解析できませんでした: %s', $input_key, $cond_raw),
                    ]);
                }
                continue;
            }
            if (!empty($conditions)) {
                if (isset($effect_data['condition_type_loop']) && is_array($effect_data['condition_type_loop'])) {
                    $effect_data['condition_type_loop'] = array_merge($effect_data['condition_type_loop'], $conditions);
                } else {
                    $effect_data['condition_type_loop'] = $conditions;
                }
            }
            if (!empty($effect_data['need_combos']) && is_array($effect_data['need_combos'])) {
                $need_combos = $effect_data['need_combos'];
                $effect_data['need_combo_first']  = $need_combos[0] ?? null;
                $effect_data['need_combo_second'] = $need_combos[1] ?? null;
                $effect_data['need_combo_third']  = $need_combos[2] ?? null;
                $effect_data['need_combo_forth'] = $need_combos[3] ?? null;

                unset($effect_data['need_combos']);
            }
            $results[] = $effect_data;
        }
    }

    return $results;
}

/**
 * わざ文言をCSVテンプレートに照合し、ACF行配列へ変換する。
 *
 * @param string $text わざ入力文言。
 * @param array<string, array<int, array<string, mixed>>> $grouped_csv 種別グループ済みCSV。
 * @param string $input_key 入力欄識別キー。
 * @return array<int, array<string, mixed>> わざループに投入する行配列。
 */
function koto_parse_waza($text, $grouped_csv, $input_key = '')
{
    $waza_rows = $grouped_csv['わざ'] ?? [];
    $waza_condition_rows = $grouped_csv['わざ条件'] ?? [];
    $waza_shift_rows = $grouped_csv['わざシフトタイプ'] ?? [];
    $results = [];
    $malti_table = [];
    $temp_shift_row = [];

    // シフトタイプの判定
    $shift_type = koto_match_csv_template($text, $waza_shift_rows, $input_key, 'prefix');
    $shift_type_value = '';
    $shift_attr_ids = [];

    if (koto_is_csv_template_match($shift_type)) {
        $text = trim(mb_substr($text, mb_strlen($shift_type['matched_text'])));
        $shift_type_rows = koto_ensure_acf_data_list($shift_type['acf_data']);
        foreach ($shift_type_rows as $shift_type_row) {
            if (!is_array($shift_type_row)) {
                continue;
            }
            $shift_type_value = $shift_type_row['sugo_shift_type'] ?? $shift_type_row['koto_shift_type'] ?? '';
            if ($shift_type_value !== '') {
                break;
            }
        }
        if ($shift_type_value === 'attr') {
            foreach ($shift_type_rows as $shift_type_row) {
                if (!is_array($shift_type_row)) {
                    continue;
                }

                $raw_attrs = $shift_type_row['sugo_shift_attrs'] ?? $shift_type_row['koto_shift_attrs'] ?? null;
                if ($raw_attrs === null || $raw_attrs === '') {
                    continue;
                }

                if (is_array($raw_attrs)) {
                    $raw_values = $raw_attrs;
                } else {
                    $raw_values = [];
                    // 文字列の場合、全角スペースや括弧などのノイズを完全に無視して数字（ID）のみを抽出する
                    if (preg_match_all('/\d+/', (string) $raw_attrs, $matches)) {
                        $raw_values = $matches[0];
                    }
                }

                foreach ((array) $raw_values as $raw_value) {
                    // オブジェクト由来の連想配列が混入していた場合のケア
                    if (is_array($raw_value) && isset($raw_value['term_id'])) {
                        $raw_value = $raw_value['term_id'];
                    }

                    // 確実に整数型にキャストする
                    $term_id = (int) $raw_value;

                    // IDが0以下（変換失敗・空文字など）の場合は除外して安全な値のみ格納
                    if ($term_id > 0) {
                        $shift_attr_ids[] = $term_id;
                    }
                }
            }
        }
    }

    // 初期設定データの格納（シフト判定がある場合のみ追加）
    if (koto_is_csv_template_match($shift_type)) {
        $shift_rows = koto_ensure_acf_data_list($shift_type['acf_data']);
        foreach ($shift_rows as $shift_row) {
            if (!is_array($shift_row) || empty($shift_row) || isset($shift_row['is_normal_field']) === false) {
                continue;
            }

            if ($input_key === 'kotowaza') {
                $shift_row['koto_shift_type'] = $shift_row['sugo_shift_type'] ?? ($shift_row['koto_shift_type'] ?? '');
                unset($shift_row['sugo_shift_type']);
            }

            $temp_shift_row = $shift_row;
        }
    }

    $parent_parts = koto_split_by_circled_numbers($text);

    foreach ($parent_parts as $part) {
        $remaining_text = $part;
        $conditions = [];
        $all_effects = [];

        // わざ追加条件の抽出（先頭の「、」「または」等を除去しながらヒットしなくなるまでループ）
        while (mb_strlen($remaining_text, 'UTF-8') > 0) {
            $prev_len = mb_strlen($remaining_text, 'UTF-8');
            $remaining_text = preg_replace('/^(?:[・\s、,]+|(?:または|もしくは)[・\s、,]*)+/u', '', $remaining_text);
            if ($remaining_text === '') {
                break;
            }

            $match = koto_match_csv_template(
                $remaining_text,
                $waza_condition_rows,
                $input_key,
                'prefix'
            );
            if (!koto_is_csv_template_match($match)) {
                break;
            }

            if ($match['acf_data'] !== null) {
                foreach (koto_ensure_acf_data_list($match['acf_data']) as $acf_item) {
                    if (empty($acf_item)) {
                        continue;
                    }
                    if (isset($acf_item['condition_type_loop']) && is_array($acf_item['condition_type_loop'])) {
                        foreach ($acf_item['condition_type_loop'] as $cond_item) {
                            $conditions[] = $cond_item;
                        }
                    } else {
                        $conditions[] = $acf_item;
                    }
                }
            }
            $remaining_text = trim(mb_substr($remaining_text, mb_strlen($match['matched_text'])));
            if (mb_strlen($remaining_text, 'UTF-8') >= $prev_len) {
                break;
            }
        }
        // 条件抽出後に先頭に残った「の場合、」「の時、」「、」等を除去
        if (!empty($conditions)) {
            $remaining_text = preg_replace('/^(?:の場合|の時|のとき|場合|時|とき|で)?[・\s、,]+/u', '', $remaining_text);
        }

        // わざ効果の抽出（全角＋にも対応、「、さらに」も＋と同様に行分割として扱う）
        // + や「、さらに」で分割された各効果部分を処理（1つのgroup_loopで複数の効果を統合）
        $child_parts = preg_split('/(?:\+|、さらに)/u', $remaining_text);

        foreach ($child_parts as $child_part) {
            $child_part = preg_replace('/^[、,\s]+/u', '', (string) $child_part);
            $child_part = preg_replace('/[、,\s]+$/u', '', $child_part);
            if ($child_part === '') {
                continue;
            }

            $match = koto_match_csv_template($child_part, $waza_rows, $input_key);
            if (koto_is_csv_template_match($match)) {
                $effect_rows = koto_ensure_acf_data_list($match['acf_data']);
                foreach ($effect_rows as $effect_data) {
                    if (!is_array($effect_data) || empty($effect_data)) {
                        continue;
                    }
                    $all_effects[] = $effect_data;
                }
            }
        }

        // 1つの丸数字区分 = 1つのgroup_loop行にまとめる（効果が1件以上ある場合のみ追加）
        if (!empty($all_effects)) {
            $parsed_part = [
                'waza_add_cond_loop' => $conditions,
                'sugo_detail_loop' => $all_effects,
            ];

            // シフト条件の階層調整
            $normalized_conditions = [];
            foreach ($parsed_part['waza_add_cond_loop'] as $cond_item) {
                if (!is_array($cond_item) || empty($cond_item)) {
                    continue;
                }

                if (array_key_exists('sugo_shift_moji', $cond_item)) {
                    $parsed_part['sugo_shift_moji'] = $cond_item['sugo_shift_moji'];
                    unset($cond_item['sugo_shift_moji']);
                }
                if (array_key_exists('sugo_shift_attacked', $cond_item)) {
                    $parsed_part['sugo_shift_attacked'] = $cond_item['sugo_shift_attacked'];
                    unset($cond_item['sugo_shift_attacked']);
                }

                if (!empty($cond_item)) {
                    $normalized_conditions[] = $cond_item;
                }
            }
            $parsed_part['waza_add_cond_loop'] = $normalized_conditions;

            // 空データ行は追加しない
            if (empty($parsed_part['waza_add_cond_loop']) && empty($parsed_part['sugo_detail_loop'])) {
                continue;
            }

            $results[] = $parsed_part;
        }
    }

    // 倍率テーブルの追加
    foreach ($results as $result) {
        if (isset($result['sugo_detail_loop'])) {
            foreach ($result['sugo_detail_loop'] as $sugo_detail) {
                $attack_type = $sugo_detail['attack_type'] ?? [];
                $moji_flag = in_array('moji', $attack_type, true);
                $converged_flag = in_array('converged', $attack_type, true);
                $moji_heal_flag = !empty($sugo_detail['is_moji_healing']);

                if ($moji_flag && $converged_flag) {
                    $malti_table = koto_get_maltiplyer_table('moji_converged');
                    break 2;
                } else if ($moji_flag && $moji_heal_flag) {
                    $malti_table = koto_get_maltiplyer_table('moji_heal');
                    break 2;
                } else if ($moji_flag) {
                    $target = $sugo_detail['waza_target'] ?? '';
                    if (strpos($target, 'single') !== false) {
                        $malti_table = koto_get_maltiplyer_table('moji_single');
                        break 2;
                    } else {
                        $malti_table = koto_get_maltiplyer_table('moji_all');
                        break 2;
                    }
                } else if ($converged_flag) {
                    $malti_table = koto_get_maltiplyer_table('converged');
                    break 2;
                }
            }
        }
    }


    if ($shift_type_value === 'random') {
        foreach ($results as $result_index => &$result) {
            if (!is_array($result)) {
                continue;
            }

            $result['random_count'] = (int) ($result_index + 1);
        }
        unset($result);
    }

    // 属性シフト時の複製処理
    if ($shift_type_value === 'attr') {
        $results = koto_duplicate_results_for_shift_attrs($results, $shift_attr_ids);
        if (empty($temp_shift_row)) {
            $shift_field_key = ($input_key === 'kotowaza') ? 'koto_shift_type' : 'sugo_shift_type';
            $temp_shift_row = [
                'is_normal_field' => true,
                $shift_field_key  => 'attr',
            ];
        }
    }
    if (!empty($malti_table)) {
        $results[] = $malti_table;
    }
    if (!empty($temp_shift_row)) {
        $temp_shift_row['is_normal_field'] = true;
        $results[] = $temp_shift_row;
    }

    return $results;
}
/**
 * すごわざ発動条件の文言を解析し、ACF行配列を返す。
 *
 * @param string $text 入力文言。
 * @param array<string, array<int, array<string, mixed>>> $grouped_csv 種別グループ済みCSV。
 * @param string $input_key 入力欄識別キー。
 * @return array<int, array<string, mixed>> すごわざ条件フィールドへ投入する行配列。
 */
function koto_parse_sugowaza_condition($text, $grouped_csv, $input_key = '')
{
    $condition_rows = $grouped_csv['すごわざ発動条件'] ?? [];
    $results = [];

    // 条件文字の置換と分割
    $parts = koto_split_by_circled_numbers($text);
    $ommited_cond_types = ['m', 'c', 't', 's', 'e', 'i'];
    $full_cond_types = ['文字', 'コンボ', 'のことば', 'からはじまる', 'でおわる', 'を含む'];
    $parts = str_replace($ommited_cond_types, $full_cond_types, $parts);

    $match_options = [
        'no_match_return' => null,
        'empty_acf_return' => [[]],
    ];

    foreach ($parts as $part) {
        $remaining_text = trim((string)$part);
        $child_rows = [];

        while ($remaining_text !== '') {
            // 無限ループ防止用の文字数記録
            $previous_length = mb_strlen($remaining_text, 'UTF-8');

            $match = koto_match_csv_template(
                $remaining_text,
                $condition_rows,
                $input_key,
                'prefix',
                $match_options
            );

            // マッチしなくなったらループを抜けて次のpartへ
            if (!koto_is_csv_template_match($match)) {
                break;
            }

            if ($match['acf_data'] !== null) {
                $acf_rows = koto_ensure_acf_data_list($match['acf_data']);

                foreach ($acf_rows as $row) {
                    if (!is_array($row) || empty($row)) {
                        continue;
                    }

                    // 階層構造（condition_type_loop）をフラット化して抽出
                    if (isset($row['condition_type_loop']) && is_array($row['condition_type_loop'])) {
                        foreach ($row['condition_type_loop'] as $cond_item) {
                            if (is_array($cond_item) && !empty($cond_item)) {
                                $child_rows[] = $cond_item;
                            }
                        }
                    } else {
                        $child_rows[] = $row;
                    }
                }
            }

            $matched_text = $match['matched_text'] ?? '';
            $matched_len = mb_strlen($matched_text, 'UTF-8');

            // 無限ループ防止: マッチ文字列長が0の場合
            if ($matched_len === 0) {
                break;
            }

            // 処理済みテキストを削る
            $remaining_text = trim(mb_substr($remaining_text, $matched_len, null, 'UTF-8'));

            // 無限ループ防止: テキストが減っていない場合
            if (mb_strlen($remaining_text, 'UTF-8') >= $previous_length) {
                break;
            }
        }
        $results[]['sugo_cond_loop'] = $child_rows;
    }
    return $results;
}
function koto_get_maltiplyer_table($type = 'default')
{
    $result = [
        'use_maltiplier_table' => true,
        'multi_cond_type' => 'default',
        'maltiplier_table' => []
    ];
    switch ($type):
        case 'moji_converged':
            $result['multi_cond_type'] = 'both';
            $result['maltiplier_table'] = [
                ['moji_count' => 4, 'enemy_count' => 1, 'rate' => 8.16],
                ['moji_count' => 5, 'enemy_count' => 1, 'rate' => 9.6],
                ['moji_count' => 6, 'enemy_count' => 1, 'rate' => 10.88],
                ['moji_count' => 7, 'enemy_count' => 1, 'rate' => 12.0],
                ['moji_count' => 4, 'enemy_count' => 2, 'rate' => 6.63],
                ['moji_count' => 5, 'enemy_count' => 2, 'rate' => 7.8],
                ['moji_count' => 6, 'enemy_count' => 2, 'rate' => 8.84],
                ['moji_count' => 7, 'enemy_count' => 2, 'rate' => 9.75],
                ['moji_count' => 4, 'enemy_count' => 3, 'rate' => 5.1],
                ['moji_count' => 5, 'enemy_count' => 3, 'rate' => 6.0],
                ['moji_count' => 6, 'enemy_count' => 3, 'rate' => 6.8],
                ['moji_count' => 7, 'enemy_count' => 3, 'rate' => 7.5],
            ];
            break;
        case 'moji_heal':
            $result['multi_cond_type'] = 'moji';
            $result['maltiplier_table'] = [
                ['moji_count' => 4, 'rate' => 0.8],
                ['moji_count' => 5, 'rate' => 1.6],
                ['moji_count' => 6, 'rate' => 1.8],
                ['moji_count' => 7, 'rate' => 2.3],
            ];
            break;
        case 'moji_single':
            $result['multi_cond_type'] = 'moji';
            $result['maltiplier_table'] = [
                ['moji_count' => 4, 'rate' => 6],
                ['moji_count' => 5, 'rate' => 7.5],
                ['moji_count' => 6, 'rate' => 9.5],
                ['moji_count' => 7, 'rate' => 11.5],
            ];
            break;
        case 'moji_all':
            $result['multi_cond_type'] = 'moji';
            $result['maltiplier_table'] = [
                ['moji_count' => 4, 'rate' => 5.1],
                ['moji_count' => 5, 'rate' => 6.6],
                ['moji_count' => 6, 'rate' => 7.9],
                ['moji_count' => 7, 'rate' => 9.5],
            ];
            break;
        case 'converged':
            $result['multi_cond_type'] = 'enemy_count';
            $result['maltiplier_table'] = [
                ['enemy_count' => 1, 'rate' => 9],
                ['enemy_count' => 2, 'rate' => 7.5],
                ['enemy_count' => 3, 'rate' => 6],
            ];
            break;
        default:
            break;
    endswitch;
    return $result;
}

/**
 * コトわざ自動入力データを正規化された配列（0〜4凸の condition / effect の連想配列リスト）に変換する。
 *
 * 許容形式:
 * - 正規配列: [ ['condition' => '...', 'effect' => '...'], ... ]
 * - オブジェクトラッパー: ['levels' => [...]] / ['kotowaza' => [...]]
 * - インデックスマップ: ['0' => [...], '1' => [...]] / ['0凸' => [...], ...]
 * - 上記いずれかの JSON 文字列
 *
 * @param mixed $input 入力データ。
 * @return array<int, array{condition: string, effect: string}>|null 正規化後の配列。解釈不能な形式は null。
 */
function koto_normalize_kotowaza_input($input)
{
    if (is_string($input)) {
        $trimmed = trim($input);
        if ($trimmed === '') {
            return [];
        }
        if ($trimmed[0] !== '[' && $trimmed[0] !== '{') {
            return null;
        }
        $decoded = json_decode($trimmed, true);
        if (json_last_error() !== JSON_ERROR_NONE || !is_array($decoded)) {
            return null;
        }
        $input = $decoded;
    }

    if (!is_array($input)) {
        return null;
    }

    if (array_key_exists('levels', $input)) {
        if (!is_array($input['levels'])) {
            return null;
        }
        $input = $input['levels'];
    } elseif (array_key_exists('kotowaza', $input)) {
        if (!is_array($input['kotowaza'])) {
            return null;
        }
        $input = $input['kotowaza'];
    }

    if (empty($input)) {
        return [];
    }

    $is_list = array_keys($input) === range(0, count($input) - 1);
    $ordered_rows = [];
    if ($is_list) {
        $ordered_rows = $input;
    } elseif (array_key_exists('condition', $input) || array_key_exists('effect', $input)) {
        $ordered_rows = [$input];
    } else {
        $indexed = [];
        foreach ($input as $k => $v) {
            $ks = (string) $k;
            if (preg_match('/^([0-4])(?:凸)?$/u', $ks, $m)) {
                $indexed[(int) $m[1]] = $v;
            } else {
                return null;
            }
        }
        ksort($indexed, SORT_NUMERIC);
        $ordered_rows = array_values($indexed);
    }

    $normalized = [];
    foreach ($ordered_rows as $row) {
        if (!is_array($row)) {
            return null;
        }
        $cond = $row['condition'] ?? '';
        $eff = $row['effect'] ?? '';
        if ((!is_string($cond) && !is_numeric($cond) && $cond !== null) || (!is_string($eff) && !is_numeric($eff) && $eff !== null)) {
            return null;
        }
        $normalized[] = [
            'condition' => trim((string) ($cond ?? '')),
            'effect'    => trim((string) ($eff ?? '')),
        ];
    }

    return $normalized;
}

/**
 * コトわざの入力データ（配列または互換形式）を解析し、ACF行配列を返す。
 * koto_parse_waza および koto_parse_sugowaza_condition を内部で呼び出して処理を行います。
 *
 * @param array|string $texts コトわざ入力データ（0〜4凸のcondition, effectを含む連想配列の配列、またはJSON文字列等）。
 * @param array<string, array<int, array<string, mixed>>> $grouped_csv 種別グループ済みCSV。
 * @param string $input_key 入力欄識別キー。
 * @return array<int, array<string, mixed>> コトわざフィールドへ投入する行配列。
 */
function koto_parse_kotowaza($texts, $grouped_csv, $input_key = '')
{
    $results = [];
    $malti_table = [];
    $temp_shift_row = [];

    $normalized_texts = koto_normalize_kotowaza_input($texts);
    if (!is_array($normalized_texts) || empty($normalized_texts)) {
        return [];
    }

    foreach ($normalized_texts as $index => $data) {
        $condition_text = $data['condition'] ?? '';
        $effect_text = $data['effect'] ?? '';

        // 条件・効果ともに空の凸数（未入力の行）はスキップ
        if ($condition_text === '' && $effect_text === '') {
            continue;
        }

        $parsed_condition = [];
        $parsed_effect = [];

        // 1. 条件のパース（sugo_cond_loop が空の空振りグループは除外）
        if ($condition_text !== '') {
            $preprocessed_cond = koto_preprocess_text($condition_text, 'すごわざ発動条件');
            $raw_parsed_cond = koto_parse_sugowaza_condition($preprocessed_cond, $grouped_csv, 'kotowaza');
            if (is_array($raw_parsed_cond)) {
                foreach ($raw_parsed_cond as $cond_group) {
                    if (is_array($cond_group) && !empty($cond_group['sugo_cond_loop'])) {
                        $parsed_condition[] = $cond_group;
                    }
                }
            }
        }

        // 2. 効果のパース
        if ($effect_text !== '') {
            $preprocessed_effect = koto_preprocess_text($effect_text, 'わざ');
            $waza_result = koto_parse_waza($preprocessed_effect, $grouped_csv, 'kotowaza');

            if (!empty($waza_result)) {
                foreach ($waza_result as $wr) {
                    if (isset($wr['use_maltiplier_table'])) {
                        // 倍率テーブル
                        $malti_table = $wr;
                    } elseif (isset($wr['is_normal_field'])) {
                        // シフトタイプなどの通常フィールド
                        $temp_shift_row = $wr;
                    } else {
                        // わざ効果ループを抽出
                        $parsed_effect[] = $wr;
                    }
                }
            }
        }

        // 条件・効果のいずれも有効にパースできなかった場合は空行を追加しない
        if (empty($parsed_condition) && empty($parsed_effect)) {
            continue;
        }

        // 3. 要求された形式で配列にまとめる
        $results[] = [
            'kotowaza_condition'  => $parsed_condition,
            'kotowaza_group_loop' => $parsed_effect,
        ];
    }

    // シフトタイプおよび乗算テーブルを配列の末尾に追加
    // (koto_update_character_post_with_acf 側で自動的に適切に処理されます)
    if (!empty($malti_table)) {
        $results[] = $malti_table;
    }
    if (!empty($temp_shift_row)) {
        $results[] = $temp_shift_row;
    }


    return $results;
}

/**
 * ミラクルリーダーとくせい（「〇〇」を付与する形式）の内部効果文言を解析し、
 * miracle_leader_loop 用の行配列を構築する。
 *
 * @param string $inner_text 「」内の付与効果文言。
 * @param array<int, array<string, mixed>> $targets 抽出済みの対象配列（ls_target_chara_loop形式）。
 * @param string $inline_target 「」直前に書かれた全体・自身指定（味方全体/デッキ内全員/自身）。
 * @param array<string, array<int, array<string, mixed>>> $grouped_csv 種別グループ済みCSV。
 * @param string $input_key 入力欄識別キー。
 * @return array<int, array<string, mixed>> miracle_leader_loop 用の行配列。
 */
function koto_parse_miracle_leader_inner_traits($inner_text, $targets, $inline_target, $grouped_csv, $input_key = '')
{
    $inner_text = trim((string) $inner_text);
    if ($inner_text === '') {
        return [];
    }

    $leader_effect_rows = $grouped_csv['リーダー効果'] ?? [];
    $parsed_traits = [];

    // 1. リーダー効果CSV内のミラクル用定義（trait_type を持つ行）で完全一致を試行
    $leader_match = koto_match_csv_template($inner_text, $leader_effect_rows, $input_key, 'exact');
    if (koto_is_csv_template_match($leader_match)) {
        foreach (koto_ensure_acf_data_list($leader_match['acf_data']) as $row) {
            if (is_array($row) && isset($row['trait_type'])) {
                $parsed_traits[] = $row;
            }
        }
    }

    // 2. 未一致の場合は通常のとくせいパーサーへ委譲して汎用対応する
    if (empty($parsed_traits)) {
        $prep_inner = koto_preprocess_text($inner_text, 'とくせい');
        $trait_res = koto_parse_trait($prep_inner, $grouped_csv, '');
        if (empty($trait_res) && strpos($prep_inner, '%') !== false) {
            // リーダーとくせい前処理で「UP」が除去されている場合の復元フォールバック
            $restored_inner = preg_replace('/([0-9]+%)(?!UP)/u', '$1UP', $prep_inner);
            if ($restored_inner !== null && $restored_inner !== $prep_inner) {
                $trait_res = koto_parse_trait($restored_inner, $grouped_csv, '');
            }
        }
        if (!empty($trait_res)) {
            foreach ($trait_res as $row) {
                if (is_array($row) && isset($row['trait_type'])) {
                    $parsed_traits[] = $row;
                }
            }
        }
    }

    if (empty($parsed_traits)) {
        return [];
    }

    // 付与先（whose_trait）の解決
    $whose_groups = [];
    foreach ($targets as $t) {
        if (isset($t['target_field_group']) && is_array($t['target_field_group']) && !empty($t['target_field_group'])) {
            $whose_groups[] = $t['target_field_group'];
        }
    }
    if (empty($whose_groups)) {
        if ($inline_target === '味方全体' || $inline_target === 'デッキ内全員') {
            $whose_groups[] = ['target_type' => 'all'];
        } elseif ($inline_target === '自身') {
            $whose_groups[] = ['target_type' => 'self'];
        } else {
            $whose_groups[] = [];
        }
    }

    $miracle_rows = [];
    foreach ($parsed_traits as $trait_row) {
        foreach ($whose_groups as $whose_group) {
            $row_copy = $trait_row;
            if (!empty($whose_group) && empty($row_copy['whose_trait'])) {
                $row_copy['whose_trait'] = $whose_group;
            }
            $row_copy['_target_repeater'] = 'miracle_leader_loop';
            $miracle_rows[] = $row_copy;
        }
    }

    return $miracle_rows;
}

/**
 * リーダーとくせいの入力文言を解析し、ACF行配列（ls_loop / miracle_leader_loop の要素）を返す。
 *
 * @param string $text 入力文言。
 * @param array<string, array<int, array<string, mixed>>> $grouped_csv 種別グループ済みCSV。
 * @param string $input_key 入力欄識別キー。
 * @return array<int, array<string, mixed>> リーダーとくせいフィールド（ls_loop）へ投入する行配列。
 */
function koto_parse_leader_trait($text, $grouped_csv, $input_key = '')
{
    $condition_rows = $grouped_csv['リーダー条件'] ?? [];
    $target_rows    = $grouped_csv['リーダー対象'] ?? [];
    $effect_rows    = $grouped_csv['リーダー効果'] ?? [];
    $per_unit_rows  = $grouped_csv['リーダーキャラ数'] ?? [];
    $results = [];

    // 丸数字や改行等で文言を大枠に分割
    $parts = koto_split_by_circled_numbers($text);

    foreach ($parts as $part) {
        $remaining_text = trim((string)$part);
        if ($remaining_text === '') {
            continue;
        }

        // ls_loop 1行分のダミー構造（max_ls_hp等は除外）
        $leader_dummy = [
            'ls_type'              => "",
            'ls_cond_pattern_loop' => [],
            'limit_wave_count'     => "",
            'ls_target_chara_loop' => [],
            'ls_status_loop'       => [],
            'exp_magnification'    => "",
            'per_unit_loop'        => [],
            'buff_count'           => "",
            'converge_rate_2'      => "",
            'converge_rate_1'      => "",
            'turn_count'           => "",
        ];

        // ----------------------------------------------------
        // パターンA: 「×」が含まれる場合（キャラ数倍率処理）
        // ----------------------------------------------------
        if (mb_strpos($remaining_text, '×') !== false) {
            $conditions = [];
            $targets = [];
            $per_units = [];
            $limit_wave = "";

            // 1. 条件の抽出ループ（パターンBと共通化し leader_text の復活も対応）
            while (mb_strlen($remaining_text) > 0) {
                $prev_len = mb_strlen($remaining_text);
                $remaining_text = preg_replace('/^[・\s、,]+/u', '', $remaining_text);

                $match = koto_match_csv_template($remaining_text, $condition_rows, $input_key, 'prefix');
                if (koto_is_csv_template_match($match)) {
                    $acf_rows = koto_ensure_acf_data_list($match['acf_data']);
                    foreach ($acf_rows as $row) {
                        if (isset($row['limit_wave_count'])) {
                            $limit_wave = $row['limit_wave_count'];
                        }
                        if (isset($row['ls_cond_pattern_loop'])) {
                            $conditions = array_merge($conditions, $row['ls_cond_pattern_loop']);
                        } elseif (isset($row['ls_cond_loop'])) {
                            $conditions = array_merge($conditions, $row['ls_cond_loop']);
                        } else {
                            $cond_item = $row;
                            unset($cond_item['limit_wave_count']);

                            if (!empty($cond_item)) {
                                $merged = false;
                                if (isset($cond_item['ls_cond_type'])) {
                                    foreach ($conditions as &$existing_cond) {
                                        if (isset($existing_cond['ls_cond_type']) && $existing_cond['ls_cond_type'] === $cond_item['ls_cond_type']) {
                                            foreach ($cond_item as $k => $v) {
                                                if ($k === 'ls_cond_type' || $k === 'ls_cond_val') continue;
                                                if (is_array($v) && isset($existing_cond[$k]) && is_array($existing_cond[$k])) {
                                                    $existing_cond[$k] = array_merge($existing_cond[$k], $v);
                                                } else {
                                                    $existing_cond[$k] = $v;
                                                }
                                            }
                                            $merged = true;
                                            break;
                                        }
                                    }
                                }
                                if (!$merged) {
                                    $conditions[] = $cond_item;
                                }
                            }
                        }
                    }
                    $remaining_text = trim(mb_substr($remaining_text, mb_strlen($match['matched_text'])));

                    // leader_text の復活処理
                    if (!empty($match['matches']['leader_text'])) {
                        $remaining_text = $match['matches']['leader_text'] . '、' . $remaining_text;
                    } elseif (!empty($match['matches']['laeder_text'])) {
                        $remaining_text = $match['matches']['laeder_text'] . '、' . $remaining_text;
                    }
                } else {
                    break;
                }
                if (mb_strlen($remaining_text) >= $prev_len) break;
            }

            // 2. 対象の抽出ループ（文頭の「デッキ内全員の」等を消費するためパターンBと共通化）
            while (mb_strlen($remaining_text) > 0) {
                $prev_len = mb_strlen($remaining_text);
                $remaining_text = preg_replace('/^[・\s、,]+/u', '', $remaining_text);

                $match = koto_match_csv_template($remaining_text, $target_rows, $input_key, 'prefix');
                if (koto_is_csv_template_match($match)) {
                    $acf_rows = koto_ensure_acf_data_list($match['acf_data']);
                    foreach ($acf_rows as $row) {
                        if (isset($row['ls_target_chara_loop'])) {
                            $targets = array_merge($targets, $row['ls_target_chara_loop']);
                        } elseif (isset($row['target_field_group'])) {
                            $targets[] = $row;
                        } else {
                            $targets[] = ['target_field_group' => $row];
                        }
                    }
                    $remaining_text = trim(mb_substr($remaining_text, mb_strlen($match['matched_text'])));
                } else {
                    break;
                }
                if (mb_strlen($remaining_text) >= $prev_len) break;
            }

            // 3. キャラ数倍率(per_unit)の抽出ループ
            while (mb_strlen($remaining_text) > 0) {
                $prev_len = mb_strlen($remaining_text);
                $remaining_text = preg_replace('/^[・\s、,]+/u', '', $remaining_text);

                $match = koto_match_csv_template($remaining_text, $per_unit_rows, $input_key, 'prefix');
                if (koto_is_csv_template_match($match)) {
                    $acf_rows = koto_ensure_acf_data_list($match['acf_data']);
                    foreach ($acf_rows as $row) {
                        if (isset($row['limit_wave_count'])) {
                            $limit_wave = $row['limit_wave_count'];
                            unset($row['limit_wave_count']);
                        }

                        $pu_item = [];
                        if (isset($row['per_unit_loop'])) {
                            $per_units = array_merge($per_units, $row['per_unit_loop']);
                        } else {
                            // CSVがネスト済みの場合とフラットな場合の両方に対応
                            if (isset($row['target_field_group'])) {
                                $pu_item['target_field_group'] = $row['target_field_group'];
                            } else {
                                $target_group = [];
                                foreach (['target_type', 'target_attr', 'target_species', 'target_group', 'target_other'] as $tk) {
                                    if (isset($row[$tk])) {
                                        $target_group[$tk] = $row[$tk];
                                    }
                                }
                                if (!empty($target_group)) {
                                    $pu_item['target_field_group'] = $target_group;
                                }
                            }

                            if (isset($row['ls_status_loop'])) {
                                $pu_item['ls_status_loop'] = $row['ls_status_loop'];
                            } else {
                                $status_item = [];
                                foreach (['ls_status', 'resist_status', 'rate'] as $sk) {
                                    if (isset($row[$sk])) {
                                        $status_item[$sk] = $row[$sk];
                                    }
                                }
                                if (!empty($status_item)) {
                                    $pu_item['ls_status_loop'] = [$status_item];
                                }
                            }

                            // 同一の target_field_group（例：冥属性）ならステータスをマージする
                            $merged = false;
                            if (isset($pu_item['target_field_group'])) {
                                foreach ($per_units as &$existing_pu) {
                                    if (isset($existing_pu['target_field_group']) && $existing_pu['target_field_group'] === $pu_item['target_field_group']) {
                                        if (isset($pu_item['ls_status_loop'])) {
                                            if (!isset($existing_pu['ls_status_loop'])) $existing_pu['ls_status_loop'] = [];
                                            $existing_pu['ls_status_loop'] = array_merge($existing_pu['ls_status_loop'], $pu_item['ls_status_loop']);
                                        }
                                        $merged = true;
                                        break;
                                    }
                                }
                            }
                            if (!$merged && !empty($pu_item)) {
                                $per_units[] = $pu_item;
                            }
                        }
                    }
                    $remaining_text = trim(mb_substr($remaining_text, mb_strlen($match['matched_text'])));
                } else {
                    break;
                }
                if (mb_strlen($remaining_text) >= $prev_len) break;
            }

            // 行データの構築
            $row_data = $leader_dummy;
            $row_data['ls_type'] = 'per_unit';
            if ($limit_wave !== "") {
                $row_data['limit_wave_count'] = $limit_wave;
            }
            if (!empty($conditions)) {
                $row_data['ls_cond_pattern_loop'] = [
                    [
                        'ls_cond_loop' => $conditions
                    ]
                ];
            }
            if (!empty($targets)) {
                $row_data['ls_target_chara_loop'] = $targets;
            }
            if (!empty($per_units)) {
                $row_data['per_unit_loop'] = $per_units;
            }

            $cleaned_row = koto_remove_empty_keys_recursive($row_data);
            if (!empty($cleaned_row)) {
                $results[] = $cleaned_row;
            }
            $remaining_text = preg_replace('/^[・\s、,。]+/u', '', $remaining_text);
            if ($remaining_text === '') {
                continue;
            }
        }

        // ----------------------------------------------------
        // パターンB: 通常の固定値等の処理（条件 → 対象 → 効果）
        // ----------------------------------------------------
        $last_targets = [];
        while (mb_strlen($remaining_text) > 0) {
            $prev_pattern_b_len = mb_strlen($remaining_text);
            $remaining_text = preg_replace('/^[・\s、,。]+/u', '', $remaining_text);
            if ($remaining_text === '') {
                break;
            }

            $conditions = [];
            $targets = [];
            $limit_wave = "";

            // 1. 条件の抽出ループ
            while (mb_strlen($remaining_text) > 0) {
                $prev_len = mb_strlen($remaining_text);
                // 【修正】先頭に残った「、」や「,」も削る
                $remaining_text = preg_replace('/^[・\s、,。]+/u', '', $remaining_text);

                $match = koto_match_csv_template($remaining_text, $condition_rows, $input_key, 'prefix');
                if (koto_is_csv_template_match($match)) {
                    $acf_rows = koto_ensure_acf_data_list($match['acf_data']);
                    foreach ($acf_rows as $row) {
                        if (isset($row['limit_wave_count'])) {
                            $limit_wave = $row['limit_wave_count'];
                        }
                        if (isset($row['ls_cond_pattern_loop'])) {
                            $conditions = array_merge($conditions, $row['ls_cond_pattern_loop']);
                        } elseif (isset($row['ls_cond_loop'])) {
                            $conditions = array_merge($conditions, $row['ls_cond_loop']);
                        } else {
                            $cond_item = $row;
                            unset($cond_item['limit_wave_count']);

                            if (!empty($cond_item)) {
                                // 【修正】同一の ls_cond_type がすでにある場合はマージする（編成条件を1つのANDにまとめる）
                                $merged = false;
                                if (isset($cond_item['ls_cond_type'])) {
                                    foreach ($conditions as &$existing_cond) {
                                        if (isset($existing_cond['ls_cond_type']) && $existing_cond['ls_cond_type'] === $cond_item['ls_cond_type']) {
                                            foreach ($cond_item as $k => $v) {
                                                if ($k === 'ls_cond_type' || $k === 'ls_cond_val') continue;
                                                // リピーター配列(ls_party_cond_loop等)ならマージする
                                                if (is_array($v) && isset($existing_cond[$k]) && is_array($existing_cond[$k])) {
                                                    $existing_cond[$k] = array_merge($existing_cond[$k], $v);
                                                } else {
                                                    $existing_cond[$k] = $v;
                                                }
                                            }
                                            $merged = true;
                                            break;
                                        }
                                    }
                                }
                                if (!$merged) {
                                    $conditions[] = $cond_item;
                                }
                            }
                        }
                    }
                    $remaining_text = trim(mb_substr($remaining_text, mb_strlen($match['matched_text'])));

                    // leader_text (または typoの laeder_text) があれば、対象・効果処理にかけるため残りの文の先頭に戻す
                    if (!empty($match['matches']['leader_text'])) {
                        $remaining_text = $match['matches']['leader_text'] . '、' . $remaining_text;
                    } elseif (!empty($match['matches']['laeder_text'])) {
                        $remaining_text = $match['matches']['laeder_text'] . '、' . $remaining_text;
                    }
                } else {
                    break;
                }
                if (mb_strlen($remaining_text) >= $prev_len) break;
            }

            // 2. 対象の抽出ループ
            $has_explicit_target = false;
            while (mb_strlen($remaining_text) > 0) {
                $prev_len = mb_strlen($remaining_text);
                // 【修正】先頭の「、」や「,」を削る
                $remaining_text = preg_replace('/^[・\s、,]+/u', '', $remaining_text);

                // 対象なしの「『効果』を付与する」が先頭にある場合は「『所属』」として誤消費しない
                if (preg_match('/^「(?:[^「」]|「[^」]*」)+」を付与(?:する|し)?/u', $remaining_text)) {
                    break;
                }

                $match = koto_match_csv_template($remaining_text, $target_rows, $input_key, 'prefix');
                if (koto_is_csv_template_match($match)) {
                    $has_explicit_target = true;
                    $acf_rows = koto_ensure_acf_data_list($match['acf_data']);
                    foreach ($acf_rows as $row) {
                        if (isset($row['ls_target_chara_loop'])) {
                            $targets = array_merge($targets, $row['ls_target_chara_loop']);
                        } elseif (isset($row['target_field_group'])) {
                            $targets[] = $row;
                        } else {
                            $targets[] = ['target_field_group' => $row];
                        }
                    }
                    $remaining_text = trim(mb_substr($remaining_text, mb_strlen($match['matched_text'])));
                } else {
                    break;
                }
                if (mb_strlen($remaining_text) >= $prev_len) break;
            }

            // 直前に対象が抽出されていて今回対象が省略されている場合は引き継ぐ
            if ($has_explicit_target) {
                $last_targets = $targets;
            } elseif (empty($targets) && !empty($last_targets)) {
                $targets = $last_targets;
            }

            // 2.5. ミラクルリーダーとくせい（「対象に「〇〇」を付与する」形式）の検知・変換
            if (preg_match('/^(?:(味方全体|デッキ内全員|自身))?(?:に)?「((?:[^「」]|「[^」]*」)+)」を付与(?:する|し)?/u', $remaining_text, $miracle_match)) {
                $inline_target = $miracle_match[1] ?? '';
                $inner_text = $miracle_match[2] ?? '';
                $miracle_rows = koto_parse_miracle_leader_inner_traits($inner_text, $targets, $inline_target, $grouped_csv, $input_key);
                if (!empty($miracle_rows)) {
                    foreach ($miracle_rows as $m_row) {
                        $results[] = $m_row;
                    }
                    $remaining_text = trim(mb_substr($remaining_text, mb_strlen($miracle_match[0])));
                    $remaining_text = preg_replace('/^[・\s、,]+/u', '', $remaining_text);
                    if (mb_strlen($remaining_text) >= $prev_pattern_b_len) {
                        break;
                    }
                    continue;
                }
            }

            // 3. 効果の抽出ループ（ls_type ごとに仕分ける）
            $effects_by_type = [];
            while (mb_strlen($remaining_text) > 0) {
                $prev_len = mb_strlen($remaining_text);
                // 【修正】先頭の「、」や「,」を削る
                $remaining_text = preg_replace('/^[・\s、,]+/u', '', $remaining_text);

                $match = koto_match_csv_template($remaining_text, $effect_rows, $input_key, 'prefix');
                if (koto_is_csv_template_match($match)) {
                    $acf_rows = koto_ensure_acf_data_list($match['acf_data']);
                    foreach ($acf_rows as $row) {
                        $type = !empty($row['ls_type']) ? $row['ls_type'] : 'fixed';
                        unset($row['ls_type']);

                        if (isset($row['ls_status']) || isset($row['resist_status']) || isset($row['rate'])) {
                            $status_item = [];
                            if (isset($row['ls_status'])) {
                                $status_item['ls_status'] = $row['ls_status'];
                                unset($row['ls_status']);
                            }
                            if (isset($row['resist_status'])) {
                                $status_item['resist_status'] = $row['resist_status'];
                                unset($row['resist_status']);
                            }
                            if (isset($row['rate'])) {
                                $status_item['rate'] = $row['rate'];
                                unset($row['rate']);
                            }

                            if (!isset($row['ls_status_loop'])) {
                                $row['ls_status_loop'] = [];
                            }
                            $row['ls_status_loop'][] = $status_item;
                        }

                        if (!isset($effects_by_type[$type])) {
                            $effects_by_type[$type] = [];
                        }
                        $effects_by_type[$type][] = $row;
                    }
                    $remaining_text = trim(mb_substr($remaining_text, mb_strlen($match['matched_text'])));
                } else {
                    break;
                }
                if (mb_strlen($remaining_text) >= $prev_len) break;
            }

            // 効果が1つもヒットしなかったが条件・明示された対象が存在する場合の救済処理
            if (empty($effects_by_type) && (!empty($conditions) || $has_explicit_target)) {
                $effects_by_type['fixed'] = [];
            }

            // 何も抽出できなかった場合は無限ループ防止のため終了
            if (empty($effects_by_type) && empty($conditions) && !$has_explicit_target) {
                break;
            }

            // 4. 仕分けた ls_type ごとに行データを構築・マージ
            foreach ($effects_by_type as $type => $effects) {
                $row_data = $leader_dummy;
                $row_data['ls_type'] = $type;

                if ($limit_wave !== "") {
                    $row_data['limit_wave_count'] = $limit_wave;
                }
                if (!empty($conditions)) {
                    $row_data['ls_cond_pattern_loop'] = [
                        [
                            'ls_cond_loop' => $conditions
                        ]
                    ];
                }
                if (!empty($targets)) {
                    $row_data['ls_target_chara_loop'] = $targets;
                }

                // 同一 type 内の複数の効果（HPとATKなど）をマージしていく
                foreach ($effects as $effect) {
                    foreach ($effect as $k => $v) {
                        if (is_array($v) && isset($row_data[$k]) && is_array($row_data[$k])) {
                            $row_data[$k] = array_merge($row_data[$k], $v);
                        } else {
                            $row_data[$k] = $v;
                        }
                    }
                }

                $cleaned_row = koto_remove_empty_keys_recursive($row_data);
                if (!empty($cleaned_row)) {
                    $results[] = $cleaned_row;
                }
            }

            $remaining_text = preg_replace('/^[・\s、,]+/u', '', $remaining_text);
            if (mb_strlen($remaining_text) >= $prev_pattern_b_len) {
                break;
            }
        }
    }
    $ls_loop_map = koto_leader_get_field_map()['ls_loop']['_sub'];
    $converted_results = [];
    foreach ($results as $res_row) {
        if (isset($res_row['trait_type']) || ($res_row['_target_repeater'] ?? '') === 'miracle_leader_loop') {
            $converted_results[] = $res_row;
        } else {
            $converted_results[] = koto_leader_convert_keys($res_row, $ls_loop_map);
        }
    }

    return $converted_results;
}

/**
 * すごわざの構造化入力（テキスト＋トークン生成配列）を正規化する。
 *
 * 許容形式:
 * - {"text": "...", "tokens": [{"related_token": [1566], "group_index": 0}]}
 * - {"text": "...", "related_token": [1566]} / {"tokens": [1566, 1569]}
 * - 上記のJSON文字列
 *
 * @param mixed $input 入力データ。
 * @return array{text: string, tokens: array<int, array{related_token: mixed, group_index: int|null}>}|null
 */
function koto_normalize_sugowaza_structured_input($input)
{
    if (is_string($input)) {
        $trimmed = trim($input);
        if ($trimmed === '' || $trimmed[0] !== '{') {
            return null;
        }
        $decoded = json_decode($trimmed, true);
        if (json_last_error() !== JSON_ERROR_NONE || !is_array($decoded)) {
            return null;
        }
        $input = $decoded;
    }

    if (!is_array($input)) {
        return null;
    }

    $has_known = array_key_exists('text', $input)
        || array_key_exists('tokens', $input)
        || array_key_exists('related_token', $input)
        || array_key_exists('token', $input)
        || array_key_exists('token_id', $input)
        || array_key_exists('token_ids', $input);
    if (!$has_known) {
        return null;
    }

    $text = '';
    if (array_key_exists('text', $input) && $input['text'] !== null) {
        if (!is_string($input['text'])) {
            return null;
        }
        $text = trim($input['text']);
    }

    $tokens = [];
    foreach (['related_token', 'token', 'token_id', 'token_ids'] as $single_key) {
        if (array_key_exists($single_key, $input) && $input[$single_key] !== null && $input[$single_key] !== '' && $input[$single_key] !== []) {
            $tokens[] = [
                'related_token' => $input[$single_key],
                'group_index'   => isset($input['group_index']) && is_numeric($input['group_index']) ? max(0, (int) $input['group_index']) : null,
            ];
        }
    }

    if (array_key_exists('tokens', $input) && $input['tokens'] !== null) {
        if (!is_array($input['tokens'])) {
            return null;
        }
        foreach ($input['tokens'] as $tok_item) {
            if (is_array($tok_item)) {
                $raw_ref = $tok_item['related_token']
                    ?? ($tok_item['token']
                    ?? ($tok_item['token_id']
                    ?? ($tok_item['token_ids']
                    ?? ($tok_item['post_id']
                    ?? ($tok_item['post_ids']
                    ?? ($tok_item['id'] ?? null))))));
                if ($raw_ref === null || $raw_ref === '' || $raw_ref === []) {
                    return null;
                }
                $grp_idx = null;
                if (array_key_exists('group_index', $tok_item) && $tok_item['group_index'] !== null && $tok_item['group_index'] !== '') {
                    if (!is_numeric($tok_item['group_index']) || (int) $tok_item['group_index'] < 0) {
                        return null;
                    }
                    $grp_idx = (int) $tok_item['group_index'];
                }
                $tokens[] = [
                    'related_token' => $raw_ref,
                    'group_index'   => $grp_idx,
                ];
            } elseif (is_int($tok_item) || (is_string($tok_item) && trim($tok_item) !== '')) {
                $tokens[] = [
                    'related_token' => $tok_item,
                    'group_index'   => null,
                ];
            } else {
                return null;
            }
        }
    }

    return [
        'text'   => $text,
        'tokens' => $tokens,
    ];
}

/**
 * すごわざ構造化入力をパースし、sugowaza_group_loop へトークン生成行を統合する。
 *
 * @param array{text: string, tokens: array<int, array{related_token: mixed, group_index: int|null}>} $norm
 * @param array<string, array<int, array<string, mixed>>> $grouped_csv
 * @param string $input_key
 * @param array<string, mixed> $context
 * @return array<int, array<string, mixed>>
 */
function koto_parse_sugowaza_structured(array $norm, $grouped_csv, $input_key = 'auto_input_sugowaza', array $context = [])
{
    $results = [];
    if ($norm['text'] !== '') {
        $prep = koto_preprocess_text($norm['text'], 'わざ');
        $results = koto_parse_waza($prep, $grouped_csv, $input_key);
    }

    if (empty($norm['tokens'])) {
        return $results;
    }

    // 通常グループ行（sugo_detail_loopを持つ行）と末尾メタ行（maltiplier_table / is_normal_field）を分離
    $group_rows = [];
    $meta_rows = [];
    foreach ($results as $r) {
        if (is_array($r) && isset($r['sugo_detail_loop']) && is_array($r['sugo_detail_loop'])) {
            $group_rows[] = $r;
        } else {
            $meta_rows[] = $r;
        }
    }

    foreach ($norm['tokens'] as $tok_entry) {
        $resolved = koto_resolve_character_post_references($tok_entry['related_token'], [
            'allow_self'  => false,
            'field_label' => 'すごわざトークン（related_token）',
        ]);
        if (!empty($resolved['warnings'])) {
            koto_record_auto_input_message('warnings', $input_key, $resolved['warnings']);
        }
        if (!empty($resolved['errors'])) {
            koto_record_auto_input_message('errors', $input_key, $resolved['errors']);
        }
        $detail_row = [
            'waza_type'     => 'token',
            'related_token' => $resolved['ids'],
        ];
        $target_idx = $tok_entry['group_index'] !== null ? (int) $tok_entry['group_index'] : 0;
        if (isset($group_rows[$target_idx])) {
            $group_rows[$target_idx]['sugo_detail_loop'][] = $detail_row;
        } else {
            $group_rows[] = [
                'waza_add_cond_loop' => [],
                'sugo_detail_loop'   => [$detail_row],
            ];
        }
    }

    return array_merge($group_rows, $meta_rows);
}

/**
 * とくせい1・2の構造化入力（テキスト＋モードシフト/変身オブジェクト配列）を正規化する。
 *
 * 許容形式:
 * - {"text": "...", "mode_shift": {"relation_ship": "before_transform", "related_form": [2125], "condition": "..."}}
 * - {"text": "...", "mode_shifts": [{...}, ...]}
 * - {"relation_ship": "after_transform", "related_form": [2124]}
 * - 上記のJSON文字列
 *
 * @param mixed $input 入力データ。
 * @return array{text: string, mode_shifts: array<int, array{relation_ship: string, related_form: mixed, condition: string}>}|null
 */
function koto_normalize_trait_structured_input($input)
{
    if (is_string($input)) {
        $trimmed = trim($input);
        if ($trimmed === '' || $trimmed[0] !== '{') {
            return null;
        }
        $decoded = json_decode($trimmed, true);
        if (json_last_error() !== JSON_ERROR_NONE || !is_array($decoded)) {
            return null;
        }
        $input = $decoded;
    }

    if (!is_array($input)) {
        return null;
    }

    $has_known = array_key_exists('text', $input)
        || array_key_exists('mode_shift', $input)
        || array_key_exists('mode_shifts', $input)
        || array_key_exists('relation_ship', $input)
        || array_key_exists('relationship', $input)
        || array_key_exists('related_form', $input);
    if (!$has_known) {
        return null;
    }

    $text = '';
    if (array_key_exists('text', $input) && $input['text'] !== null) {
        if (!is_string($input['text'])) {
            return null;
        }
        $text = trim($input['text']);
    }

    $raw_entries = [];
    if (array_key_exists('mode_shift', $input) && $input['mode_shift'] !== null) {
        if (!is_array($input['mode_shift'])) {
            return null;
        }
        $is_list = !empty($input['mode_shift']) && array_keys($input['mode_shift']) === range(0, count($input['mode_shift']) - 1);
        if ($is_list) {
            $raw_entries = array_merge($raw_entries, $input['mode_shift']);
        } else {
            $raw_entries[] = $input['mode_shift'];
        }
    }
    if (array_key_exists('mode_shifts', $input) && $input['mode_shifts'] !== null) {
        if (!is_array($input['mode_shifts'])) {
            return null;
        }
        $raw_entries = array_merge($raw_entries, $input['mode_shifts']);
    }
    if (array_key_exists('relation_ship', $input) || array_key_exists('relationship', $input) || array_key_exists('related_form', $input)) {
        $raw_entries[] = [
            'relation_ship' => $input['relation_ship'] ?? ($input['relationship'] ?? 'mode_shift'),
            'related_form'  => $input['related_form'] ?? ($input['related_forms'] ?? ($input['form'] ?? ($input['forms'] ?? []))),
            'condition'     => $input['condition'] ?? '',
        ];
    }

    $mode_shifts = [];
    foreach ($raw_entries as $entry) {
        if (!is_array($entry)) {
            return null;
        }
        $rel = trim((string) ($entry['relation_ship'] ?? ($entry['relationship'] ?? 'mode_shift')));
        if ($rel === '') {
            $rel = 'mode_shift';
        }
        $rf = $entry['related_form']
            ?? ($entry['related_forms']
            ?? ($entry['form']
            ?? ($entry['forms']
            ?? ($entry['post_id']
            ?? ($entry['post_ids'] ?? [])))));
        $cond = '';
        if (array_key_exists('condition', $entry) && $entry['condition'] !== null) {
            if (!is_string($entry['condition'])) {
                return null;
            }
            $cond = trim($entry['condition']);
        }
        $mode_shifts[] = [
            'relation_ship' => $rel,
            'related_form'  => $rf,
            'condition'     => $cond,
        ];
    }

    return [
        'text'        => $text,
        'mode_shifts' => $mode_shifts,
    ];
}

/**
 * とくせい1・2の構造化入力をパースし、テキスト解析行とモードシフト/変身行を統合する。
 *
 * @param array{text: string, mode_shifts: array<int, array{relation_ship: string, related_form: mixed, condition: string}>} $norm
 * @param array<string, array<int, array<string, mixed>>> $grouped_csv
 * @param string $input_key
 * @param array<string, mixed> $context
 * @return array<int, array<string, mixed>>
 */
function koto_parse_trait_structured(array $norm, $grouped_csv, $input_key = 'auto_input_trait1', array $context = [])
{
    $results = [];
    if ($norm['text'] !== '') {
        $prep = koto_preprocess_text($norm['text'], 'とくせい');
        $results = koto_parse_trait($prep, $grouped_csv, $input_key);
    }

    $allowed_rels = ['mode_shift', 'before_transform', 'after_transform'];
    $self_post_id = isset($context['post_id']) ? (int) $context['post_id'] : 0;
    $condition_rows = $grouped_csv['とくせい条件'] ?? [];

    foreach ($norm['mode_shifts'] as $ms) {
        $rel = $ms['relation_ship'];
        if (!in_array($rel, $allowed_rels, true)) {
            koto_record_auto_input_message('errors', $input_key, [[
                'reason'  => 'invalid_choice',
                'message' => sprintf('%s の relation_ship が不正です: %s（許可値: mode_shift, before_transform, after_transform）', $input_key, $rel),
            ]]);
            continue;
        }

        $resolved = koto_resolve_character_post_references($ms['related_form'], [
            'allow_self'   => true,
            'self_post_id' => $self_post_id,
            'field_label'  => $input_key . '.related_form',
        ]);
        if (!empty($resolved['warnings'])) {
            koto_record_auto_input_message('warnings', $input_key, $resolved['warnings']);
        }
        if (!empty($resolved['errors'])) {
            koto_record_auto_input_message('errors', $input_key, $resolved['errors']);
        }

        $row = [
            'trait_type'    => 'mode_shift',
            'relation_ship' => $rel,
            'related_form'  => $resolved['ids'],
        ];

        if ($ms['condition'] !== '') {
            $rem_cond = koto_preprocess_text($ms['condition'], 'とくせい');
            $conds = [];
            while ($rem_cond !== '') {
                $prev_len = mb_strlen($rem_cond, 'UTF-8');
                $cm = koto_match_csv_template($rem_cond, $condition_rows, $input_key, 'prefix', [
                    'no_match_return'  => null,
                    'empty_acf_return' => null,
                ]);
                if (!koto_is_csv_template_match($cm)) {
                    break;
                }
                if ($cm['acf_data'] !== null) {
                    foreach (koto_ensure_acf_data_list($cm['acf_data']) as $acf_item) {
                        if (empty($acf_item)) continue;
                        if (isset($acf_item['condition_type_loop']) && is_array($acf_item['condition_type_loop'])) {
                            foreach ($acf_item['condition_type_loop'] as $ci) {
                                $conds[] = $ci;
                            }
                        } else {
                            $conds[] = $acf_item;
                        }
                    }
                }
                $rem_cond = trim(mb_substr($rem_cond, mb_strlen($cm['matched_text'])));
                if (mb_strlen($rem_cond, 'UTF-8') >= $prev_len) {
                    break;
                }
            }
            if (!empty($conds)) {
                $row['condition_type_loop'] = $conds;
            } elseif ($rem_cond !== '') {
                koto_record_auto_input_message('warnings', $input_key, [
                    sprintf('%s のモードシフト・変身条件を解析できませんでした: %s', $input_key, $ms['condition']),
                ]);
            }
        }

        $results[] = $row;
    }

    return $results;
}

// auto-input-追加必須: 新しい koto_parse_* 関数はこのファイルへ追加し、下の振り分けへ接続
/**
 * 種別ごとに適切なパーサーへ振り分け、入力文言をACFデータへ変換する。
 *
 * @param string|array<string, mixed> $text 入力文言または構造化配列。
 * @param string $type 種別名（とくせい/わざ/すごわざ条件/祝福/EX祝福/リーダーとくせい）。
 * @param array<string, array<int, array<string, mixed>>> $grouped_csv 種別グループ済みCSV。
 * @param string $input_key 入力欄識別キー。
 * @param array<string, mixed> $context 実行コンテキスト（レアリティ等）。
 * @return array<int, array<string, mixed>>|null 種別に対応した結果配列。未対応種別は null。
 */
function koto_parse_text_by_type($text, $type, $grouped_csv, $input_key = '', array $context = [])
{
    if ($type === '祝福' || $type === 'EX祝福') {
        $blessing_key = $input_key !== '' ? $input_key : ($type === 'EX祝福' ? 'auto_input_ex_blessing' : 'auto_input_blessing');
        return koto_parse_blessing($text, $grouped_csv, $blessing_key, $context);
    }
    if ($type === 'コトわざ') {
        return koto_parse_kotowaza($text, $grouped_csv, $input_key);
    }
    if ($type === 'わざ') {
        $norm_sugo = koto_normalize_sugowaza_structured_input($text);
        if ($norm_sugo !== null) {
            return koto_parse_sugowaza_structured($norm_sugo, $grouped_csv, $input_key, $context);
        }
    }
    if ($type === 'とくせい') {
        $norm_trait = koto_normalize_trait_structured_input($text);
        if ($norm_trait !== null) {
            return koto_parse_trait_structured($norm_trait, $grouped_csv, $input_key, $context);
        }
    }

    if (!is_array($text)) {
        $text = koto_preprocess_text($text, $type);
    }
    switch ($type) {
        case 'とくせい':
            return koto_parse_trait($text, $grouped_csv, $input_key);

        case 'わざ':
            return koto_parse_waza($text, $grouped_csv, $input_key);

        case 'すごわざ発動条件':
            return koto_parse_sugowaza_condition($text, $grouped_csv, $input_key);
        case 'コトわざ':
            return koto_parse_kotowaza($text, $grouped_csv, $input_key);
        case 'リーダーとくせい':
            return koto_parse_leader_trait($text, $grouped_csv, $input_key);
        default:
            return null;
    }
}

// =================================================================
// 6. 種別ごとにパースしてすべてをACF化する関数
// =================================================================
/**
 * 複数入力欄の文言をまとめて解析し、入力欄キーごとのACFデータを構築する。
 *
 * @param array<string, string|array> $inputs 入力欄キーと文言/データの連想配列。
 * @param array<string, array<int, array<string, mixed>>> $grouped_csv 種別グループ済みCSV。
 * @param array<string, mixed> $context 実行コンテキスト（'rarity', 'post_id' 等）。
 * @return array<string, array<int, array<string, mixed>>> 入力欄キーごとのACF行配列。
 */
function koto_build_acf_data_from_inputs($inputs, $grouped_csv, array $context = [])
{
    $acf_data = [];

    foreach ($inputs as $key => $text) {
        if (empty($text)) continue;
        // auto-input-追加必須: パース不要の通常フィールドはここへ追加
        // =========================================================
        // わざ名・すごわざ名はパース処理を通さず、そのまま通常フィールドとして登録
        // =========================================================
        if ($key === 'auto_input_waza_name') {
            $acf_data[$key] = [
                [
                    'is_normal_field' => true,
                    'waza_name' => $text // ※実際のACFの「わざ名」フィールド名に合わせてください
                ]
            ];
            continue;
        }
        if ($key === 'auto_input_sugowaza_name') {
            $acf_data[$key] = [
                [
                    'is_normal_field' => true,
                    'sugowaza_name' => $text // ※実際のACFの「すごわざ名」フィールド名に合わせてください
                ]
            ];
            continue;
        }

        // auto-input-追加必須: 新しい入力キーを既存または新規パーサーへ振り分け
        $type = '';
        if (strpos($key, 'trait') !== false) {
            $type = 'とくせい';
        } elseif (strpos($key, 'kotowaza') !== false) { // 'waza' よりも先に判定する
            $type = 'コトわざ';
        } elseif (strpos($key, 'waza') !== false && strpos($key, 'sugowaza_condition') === false) {
            $type = 'わざ';
        } elseif (strpos($key, 'sugowaza_condition') !== false) {
            $type = 'すごわざ発動条件';
        } elseif (strpos($key, 'blessing') !== false) {
            $type = '祝福';
        } elseif (strpos($key, 'leader') !== false) {
            $type = 'リーダーとくせい';
        }

        if ($type) {
            $parsed = koto_parse_text_by_type($text, $type, $grouped_csv, $key, $context);
            if (!empty($parsed)) {
                $acf_data[$key] = $parsed;
            }
        }
    }

    return $acf_data;
}
