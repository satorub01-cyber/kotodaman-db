<?php
if (!defined('ABSPATH')) exit;

/**
 * 自動入力・MCPのテスト（詳細ログ出力）モード判定。初期値は false。
 *
 * @return bool テストモードが有効な場合 true。
 */
function koto_is_auto_input_test_mode()
{
    if (!empty($GLOBALS['koto_auto_input_test_mode'])) {
        return true;
    }
    if (defined('KOTO_AUTO_INPUT_TEST_MODE') && KOTO_AUTO_INPUT_TEST_MODE) {
        return true;
    }
    if (function_exists('koto_mcp_is_test_mode') && koto_mcp_is_test_mode()) {
        return true;
    }
    $env = getenv('KOTO_MCP_TEST_MODE');
    return $env === '1' || strtolower((string) $env) === 'true';
}

// =================================================================
// 1. CSV読み込み用関数と種別グループ化
// =================================================================
/**
 * 対応表CSVを読み込み、ヘッダーをキーにした連想配列の行リストを返す。
 *
 * @param string $csv_path 読み込むCSVファイルの絶対パス。
 * @return array<int, array<string, string>> CSVの各行データ。ファイル未存在時は空配列。
 */
function koto_load_csv_dictionary($csv_path)
{
    $csv_data = [];
    if (file_exists($csv_path)) {
        $file = fopen($csv_path, 'r');
        $headers = fgetcsv($file);
        // BOM削除
        if ($headers && isset($headers[0])) {
            $headers[0] = preg_replace('/^\xEF\xBB\xBF/', '', $headers[0]);
        }
        while (($row = fgetcsv($file)) !== FALSE) {
            if (count($headers) == count($row)) {
                $csv_data[] = array_combine($headers, $row);
            }
        }
        fclose($file);
    }
    return $csv_data;
}

/**
 * CSV行配列を「種別」列ごとにグルーピングする。
 *
 * @param array<int, array<string, mixed>> $csv_data koto_load_csv_dictionary の戻り値。
 * @return array<string, array<int, array<string, mixed>>> 種別名をキーにした行配列。
 */
function koto_group_csv_by_type($csv_data)
{
    $grouped = [];
    foreach ($csv_data as $row) {
        $type = $row['種別'] ?? '';
        if ($type) {
            $grouped[$type][] = $row;
        }
    }
    return $grouped;
}

// =================================================================
// 2. 正規表現パターンの生成関数とマッチング
// =================================================================
/**
 * CSVテンプレート文言から、プレースホルダを含む正規表現パターンを生成する。
 *
 * @param string $template テンプレート文字列（{$val} 形式の変数を含む）。
 * @param array<int, string> $seen_vars 既出変数名の追跡用配列（参照渡し）。
 * @param string $match_mode マッチ方式（exact|prefix|suffix|partial）。
 * @return string preg_match で利用する正規表現。
 */
function koto_generate_regex_pattern($template, &$seen_vars, $match_mode = 'exact')
{
    $parts = preg_split('/(\{\$[a-zA-Z0-9_]+\})/', $template, -1, PREG_SPLIT_DELIM_CAPTURE);
    $pattern = '';

    if (is_array($parts)) {
        foreach ($parts as $part) {
            if (preg_match('/^\{\$([a-zA-Z0-9_]+)\}$/', $part, $m)) {
                $var_name = $m[1];
                if (!in_array($var_name, $seen_vars, true)) {
                    if (strpos($var_name, 'val') === 0) {
                        $pattern .= '(?P<' . $var_name . '>[0-9０-９]+)';
                    } elseif (strpos($var_name, 'leader_text') !== false || strpos($var_name, 'laeder_text') !== false) {
                        $pattern .= '(?P<' . $var_name . '>.+?)'; // リーダー文言はすべて許容
                    } elseif (strpos($var_name, 'attr') === 0 || strpos($var_name, 'species') === 0) {
                        // 属性・種族プレースホルダが助詞（が・を・に・で・へ）を跨いで後続の「無属性」等に誤マッチするのを防ぐ
                        $pattern .= '(?P<' . $var_name . '>[^、。\n×xX%％がをにでへ]+?)';
                    } elseif (strpos($var_name, 'token_target') === 0 || strpos($var_name, 'related_form') === 0) {
                        // キャラ参照プレースホルダ（IDタグ【1234】含む）が別の「」を跨がないよう制御
                        $pattern .= '(?P<' . $var_name . '>[^、。\n×xX%％「」]+?)';
                    } elseif (strpos($var_name, 'mitigation_prefix') === 0) {
                        // prefixマッチモードでも1文字（「軽」「大」等）で途中停止しないよう軽減フレーズ全体をキャプチャする
                        $pattern .= '(?P<' . $var_name . '>(?:を|が)?(?:大きく)?軽減)';
                    } elseif ($var_name === 'sugowaza_condition') {
                        // すごわざ条件は「い、う」を含む・4文字以上、または2文字以上10コンボ以上等の読点やネスト鉤括弧を含むため「。」・改行のみ除外
                        $pattern .= '(?P<' . $var_name . '>[^。\n]+?)';
                    } else {
                        // 【修正】×や%を跨いで強引にマッチングするのを防ぐ
                        $pattern .= '(?P<' . $var_name . '>[^、。\n×xX%％]+?)';
                    }
                    $seen_vars[] = $var_name;
                } else {
                    $pattern .= '(?P=' . $var_name . ')';
                }
            } else {
                // プレースホルダ以外のテキストをエスケープ
                $escaped = preg_quote($part, '/');
                // CSV内に意図して記述された正規表現構文（.*? や .*）を復元
                $escaped = str_replace('\.\*\?', '.*?', $escaped);
                $escaped = str_replace('\.\*', '.*', $escaped);

                $pattern .= $escaped;
            }
        }
    }

    if ($match_mode === 'exact') return '/^' . $pattern . '$/u';
    if ($match_mode === 'prefix') return '/^' . $pattern . '/u';
    if ($match_mode === 'suffix') return '/' . $pattern . '$/u';
    return '/' . $pattern . '/u';
}

/**
 * CSVテンプレートマッチ処理のオプションをデフォルト付きで正規化する。
 *
 * @param array<string, mixed> $options {
 *   @type null|array $no_match_return  文言に一致する行が無いときの戻り値（既定: null）
 *   @type null|array $empty_acf_return  マッチしたがACF行が空のときの acf_data（既定: [[]]）
 *   @type string     $match_strategy   一致候補の採用戦略（'first'|'longest'、既定: 'first'）
 * }
 * @return array<string, mixed> 正規化済みオプション。
 */
function koto_normalize_csv_match_options($options = [])
{
    $defaults = [
        'no_match_return' => null,
        'empty_acf_return' => [[]],
        'match_strategy' => 'first',
    ];
    return array_merge($defaults, $options);
}

/**
 * koto_match_csv_template の戻り値が「マッチあり」かどうか。
 * no_match_return に [] を指定した場合も区別できる。
 *
 * @param mixed $result koto_match_csv_template の戻り値。
 * @return bool matched_text キーを持つ配列なら true。
 */
function koto_is_csv_template_match($result)
{
    return is_array($result) && array_key_exists('matched_text', $result);
}

/**
 * 生成したACF行配列を、empty_acf_return の方針に合わせて仕上げる。
 *
 * @param array<int, mixed> $acf_rows ACF行候補の配列。
 * @param mixed $empty_acf_return 有効行が無かった場合の戻り値。
 * @return mixed 有効行配列、または empty_acf_return。
 */
function koto_finalize_match_acf_data($acf_rows, $empty_acf_return)
{
    $non_empty_rows = [];
    foreach ($acf_rows as $row) {
        if (is_array($row) && !empty($row)) {
            $non_empty_rows[] = $row;
        }
    }
    if (empty($non_empty_rows)) {
        return $empty_acf_return;
    }
    return $non_empty_rows;
}

/**
 * シフト属性ごとに結果配列を複製し、各要素へ sugo_shift_attr を付与する。
 *
 * @param array<int, array<string, mixed>> $results 変換済み結果。
 * @param array<int, int|string> $shift_attr_ids シフト属性のタームID配列。
 * @return array<int, array<string, mixed>> 複製済み結果。
 */
function koto_duplicate_results_for_shift_attrs($results, $shift_attr_ids)
{
    if (empty($shift_attr_ids)) {
        return $results;
    }

    $duplicated_results = [];

    foreach ($shift_attr_ids as $shift_attr_id) {
        $shift_attr_id = (int) $shift_attr_id;
        if ($shift_attr_id <= 0) {
            continue;
        }

        foreach ($results as $result) {
            if (!is_array($result) || !isset($result['sugo_detail_loop']) || !is_array($result['sugo_detail_loop'])) {
                continue;
            }

            $result_copy = $result;
            $result_copy['sugo_shift_attr'] = $shift_attr_id;

            foreach ($result_copy['sugo_detail_loop'] as $detail_index => $sugo_detail) {
                if (!is_array($sugo_detail)) {
                    continue;
                }

                $waza_type = isset($sugo_detail['waza_type']) ? $sugo_detail['waza_type'] : null;
                $waza_target = $result_copy['sugo_detail_loop'][$detail_index]['waza_target_detail'] ?? null;
                $waza_target_attr = $result_copy['sugo_detail_loop'][$detail_index]['target_detail_attr'] ?? null;

                // waza_typeの値に応じて更新するキーを分岐
                if ($waza_type === 'attack' || $waza_type === 'command') {
                    $result_copy['sugo_detail_loop'][$detail_index]['attack_attr'] = $shift_attr_id;
                } elseif (empty($waza_target) && empty($waza_target_attr)) {
                    $result_copy['sugo_detail_loop'][$detail_index]['waza_target_detail'] = 'attr';
                    $result_copy['sugo_detail_loop'][$detail_index]['target_detail_attr'] = $shift_attr_id;
                }
            }

            $duplicated_results[] = $result_copy;
        }
    }

    return $duplicated_results;
}
/**
 * リーダーACFのJSON構造に基づく、nameキーからフィールドキーへの変換マッピング定義を取得します。
 *
 * @return array フィールド名とフィールドキーのマッピング配列（階層構造を含む）
 */
function koto_leader_get_field_map()
{
    return [
        'max_ls_hp'  => 'field_6930525abfd59',
        'max_ls_atk' => 'field_69305287bfd5a',
        'ls_loop'    => [
            '_key'  => 'field_692d150d17187',
            '_type' => 'repeater',
            '_sub'  => [
                'ls_type'              => 'field_692e408c77f14',
                'ls_cond_pattern_loop' => [
                    '_key'  => 'field_692e362d0a783',
                    '_type' => 'repeater',
                    '_sub'  => [
                        'ls_cond_loop' => [
                            '_key'  => 'field_692e362d0a784',
                            '_type' => 'repeater',
                            '_sub'  => [
                                'ls_cond_type'          => 'field_692e362d0a785',
                                'ls_cond_val'           => 'field_692e362d0a786',
                                'cooperate_target_loop' => [
                                    '_key'  => 'field_695a6d7b57e1e',
                                    '_type' => 'repeater',
                                    '_sub'  => [
                                        'target_type'    => 'field_695a6dbe57e2a',
                                        'target_attr'    => 'field_695a6e0857e2b',
                                        'target_species' => 'field_695a6e9c57e2c',
                                        'target_group'   => 'field_695a6ebc57e2d',
                                        'target_moji'    => 'field_695a6ede57e2e',
                                        'target_other'   => 'field_695a6f0b57e2f',
                                    ]
                                ],
                                'ls_party_cond_loop'    => [
                                    '_key'  => 'field_692e3d1661c26',
                                    '_type' => 'repeater',
                                    '_sub'  => [
                                        'target_field_group' => [
                                            '_key'  => 'field_692e398eda978',
                                            '_type' => 'group',
                                            '_sub'  => [
                                                'target_type'    => 'field_692e391e46b7c',
                                                'target_attr'    => 'field_692e392a46b7d',
                                                'target_species' => 'field_692e393746b7e',
                                                'target_group'   => 'field_692e393c46b7f',
                                                'target_other'   => 'field_692e394046b80',
                                            ]
                                        ],
                                        'total_tf'           => 'field_69397a0d36b02',
                                        'need_chara_num'     => 'field_692e3d7e61c27',
                                    ]
                                ]
                            ]
                        ]
                    ]
                ],
                'limit_wave_count'     => 'field_69397ea941c19',
                'ls_target_chara_loop' => [
                    '_key'  => 'field_692e44b23917e',
                    '_type' => 'repeater',
                    '_sub'  => [
                        'target_field_group' => [
                            '_key'  => 'field_692e3e94d3452',
                            '_type' => 'group',
                            '_sub'  => [
                                'target_type'    => 'field_692e3e94d3456',
                                'target_attr'    => 'field_692e3e94d3457',
                                'target_species' => 'field_692e3e94d3458',
                                'target_group'   => 'field_692e3e94d3459',
                                'target_other'   => 'field_692e3e94d345a',
                            ]
                        ]
                    ]
                ],
                'ls_status_loop'       => [
                    '_key'  => 'field_692e3f0bd345b',
                    '_type' => 'repeater',
                    '_sub'  => [
                        'ls_status'     => 'field_692e3f3dd345c',
                        'resist_status' => 'field_692e3ffdd345e',
                        'rate'          => 'field_692e3fa6d345d',
                    ]
                ],
                'exp_magnification'    => 'field_6930502e9eecf',
                'per_unit_loop'        => [
                    '_key'  => 'field_6932d699370cc',
                    '_type' => 'repeater',
                    '_sub'  => [
                        'target_field_group' => [
                            '_key'  => 'field_6932d6c0370cd',
                            '_type' => 'group',
                            '_sub'  => [
                                'target_type'    => 'field_6932d6c1370d1',
                                'target_attr'    => 'field_6932d6c1370d2',
                                'target_species' => 'field_6932d6c1370d3',
                                'target_group'   => 'field_6932d6c1370d4',
                                'target_other'   => 'field_6932d6c1370d5',
                            ]
                        ],
                        'ls_status_loop'     => [
                            '_key'  => 'field_6932d6e0370d6',
                            '_type' => 'repeater',
                            '_sub'  => [
                                'ls_status'     => 'field_6932d6e0370d7',
                                'resist_status' => 'field_6932d6e0370d8',
                                'rate'          => 'field_6932d6e0370d9',
                            ]
                        ]
                    ]
                ],
                'buff_count'           => 'field_695625916cd65',
                'converge_rate_2'      => 'field_697d82db57ffd',
                'converge_rate_1'      => 'field_697d830b57ffe',
                'turn_count'           => 'field_699c42fccd008',
            ]
        ]
    ];
}

/**
 * nameベースのリーダー多次元連想配列を、ACF保存用（update_fieldなど）のフィールドキーベースの配列に変換します。
 *
 * @param array      $data 変換対象となる、nameキーで構成されたデータの配列
 * @param array|null $map  再帰処理用のマッピング配列（初回呼び出し時はnull）
 * @return array キーがフィールドキーに変換された配列
 */
function koto_leader_convert_keys($data, $map = null)
{
    if (! is_array($data)) return $data;
    if ($map === null) $map = koto_leader_get_field_map();

    $converted = [];
    foreach ($data as $key => $value) {
        // ▼ 追加: 連番インデックス（Repeaterの各行）はキーを維持し、中身だけを変換対象にする
        if (is_int($key)) {
            $converted[$key] = koto_leader_convert_keys($value, $map);
            continue;
        }

        if (! isset($map[$key])) {
            continue;
        }

        $mapping = $map[$key];

        if (is_array($mapping) && isset($mapping['_key'])) {
            $field_key = $mapping['_key'];
            $type      = $mapping['_type'];
            $sub_map   = $mapping['_sub'];

            // Repeaterの場合、インデックスごとに再帰処理
            if ($type === 'repeater' && is_array($value)) {
                $converted[$field_key] = [];
                foreach ($value as $index => $row) {
                    if (is_array($row)) {
                        $converted[$field_key][$index] = koto_leader_convert_keys($row, $sub_map);
                    }
                }
                // Groupの場合、その階層を対象に再帰処理
            } elseif ($type === 'group' && is_array($value)) {
                $converted[$field_key] = koto_leader_convert_keys($value, $sub_map);
            } else {
                $converted[$field_key] = $value;
            }
        } else {
            // 最下層のテキストやセレクト等のフィールド
            $field_key = $mapping;
            $converted[$field_key] = $value;
        }
    }

    return $converted;
}


/**
 * 配列から再帰的に空の文字列や空の配列を削除します。
 * （false や 0 などの有意な値は残します）
 *
 * @param array $array 処理対象の配列
 * @return array 空の要素が削除された配列
 */
function koto_remove_empty_keys_recursive($array)
{
    foreach ($array as $key => &$value) {
        if (is_array($value)) {
            $value = koto_remove_empty_keys_recursive($value);
            if (empty($value)) {
                unset($array[$key]);
            }
        } else {
            // 空文字やnullは削除、0 や false は残す
            if ($value === "" || $value === null) {
                unset($array[$key]);
            }
        }
    }
    return $array;
}


/**
 * 入力文言をCSVテンプレート群と照合し、最初に一致した1行をACFデータ化して返す。
 *
 * @param string $text 判定対象の文言。
 * @param array<int, array<string, mixed>> $csv_rows 種別で絞ったCSV行配列。
 * @param string $input_key 入力欄の識別キー（trait1/trait2/blessing など）。
 * @param string $match_mode マッチ方式（exact|prefix|suffix|partial）。
 * @param array<string, mixed> $options no_match_return / empty_acf_return を指定するオプション。
 * @return array<string, mixed>|mixed マッチ時は acf_data と matched_text を含む配列、未マッチ時は no_match_return。
 */
function koto_match_csv_template($text, $csv_rows, $input_key = '', $match_mode = 'exact', $options = [])
{
    $options = koto_normalize_csv_match_options($options);
    $use_longest = (($options['match_strategy'] ?? 'first') === 'longest');
    $best_row = null;
    $best_matches = null;
    $best_len = -1;

    foreach ($csv_rows as $row) {
        if (empty($row['文言'])) continue;

        $seen_vars = [];
        $pattern = koto_generate_regex_pattern($row['文言'], $seen_vars, $match_mode);

        if (preg_match($pattern, $text, $matches)) {
            if ($use_longest) {
                $matched_len = mb_strlen((string) ($matches[0] ?? ''), 'UTF-8');
                if ($matched_len > $best_len) {
                    $best_len = $matched_len;
                    $best_row = $row;
                    $best_matches = $matches;
                }
                continue;
            }
            $best_row = $row;
            $best_matches = $matches;
            break;
        }
    }

    if ($best_row === null || $best_matches === null) {
        return $options['no_match_return'];
    }

    // auto-input-追加必須: 新しい入力キー固有のマッチ結果加工が必要な場合はここへ追加
    if ($input_key === 'auto_input_trait1') {
        $best_matches['trait_num'] = 'first_trait';
    } elseif ($input_key === 'auto_input_trait2') {
        $best_matches['trait_num'] = 'second_trait';
    } elseif ($input_key === 'auto_input_blessing' || $input_key === 'auto_input_ex_blessing') {
        $best_matches['trait_num'] = 'blessing';
    }

    // 文言がマッチした時点でこの行を採用（JSONが空・不正でも後続行へ進まない）
    $acf_rows = koto_apply_variables_to_json_rows($best_row['ACFに入力するJSON'] ?? '', $best_matches, $input_key);
    return [
        'acf_data' => koto_finalize_match_acf_data($acf_rows, $options['empty_acf_return']),
        'matched_text' => $best_matches[0],
        'matches' => $best_matches, // 抽出した変数の配列をそのまま返す
    ];
}

// =================================================================
// 3. JSONへの変数適用＆特殊処理関数 (確実に引き継ぐ)
// =================================================================

/**
 * CSVの「ACFに入力するJSON」列で | 区切りの複数JSONを分割する。
 * fgetcsv 後はオブジェクト間が }"|{ になる（CSV上は ""|""）。
 *
 * @param string $json_template CSV上のJSONテンプレート文字列。
 * @return array<int, string> 分割済みJSON文字列の配列。
 */
function koto_split_json_templates_by_pipe($json_template)
{
    $json_template = trim((string) $json_template);
    if ($json_template === '') {
        return [];
    }

    // fgetcsv 後の不要なダブルクォーテーションを削除
    // CSV上で ""|""{ のようになっていると |"{ として読み込まれる
    $json_template = str_replace('}"|"{', '}|{', $json_template);

    $parts = preg_split('/\s*\|\s*(?=\{)/u', $json_template);
    if ($parts === false || count($parts) === 0) {
        return [trim($json_template, ' "')];
    }

    // 各パートの先頭と末尾に残る可能性のある空白やダブルクォーテーションを削除
    $parts = array_map(function ($part) {
        return trim($part, ' "');
    }, $parts);

    return array_values(array_filter($parts, function ($part) {
        return $part !== '';
    }));
}

/**
 * マッチ結果の acf_data を行の配列に正規化する（単一連想配列 or 複数行）。
 *
 * @param mixed $acf_data koto_match_csv_template の acf_data。
 * @return array<int, array<string, mixed>> 行配列に正規化した結果。
 */
function koto_ensure_acf_data_list($acf_data)
{
    if ($acf_data === null) {
        return [];
    }
    if (!is_array($acf_data) || empty($acf_data)) {
        return [];
    }
    if (isset($acf_data[0]) && is_array($acf_data[0])) {
        return $acf_data;
    }
    return [$acf_data];
}

/**
 * JSONテンプレート内のプレースホルダ起点の乗除算式を数値へ変換する。
 * 許可する演算子は * と / のみで、式は左から順に評価する。
 *
 * @param string $json_template JSONテンプレート。
 * @param array<string, mixed> $matches プレースホルダの値。
 * @return string 計算できた式を数値へ置換したJSONテンプレート。
 */
function koto_resolve_numeric_expressions($json_template, $matches)
{
    $expression_pattern = '/"(\$[a-zA-Z0-9_]+(?:\s*[\*\/]\s*(?:\$[a-zA-Z0-9_]+|-?(?:[0-9]+(?:\.[0-9]+)?|\.[0-9]+)))+)"/';

    return preg_replace_callback($expression_pattern, function ($expression_match) use ($matches) {
        $expression = $expression_match[1];
        preg_match_all('/\$([a-zA-Z0-9_]+)|(-?(?:[0-9]+(?:\.[0-9]+)?|\.[0-9]+))|([\*\/])/', $expression, $tokens, PREG_SET_ORDER);

        if (empty($tokens) || !isset($tokens[0][1]) || $tokens[0][1] === '') {
            return $expression_match[0];
        }

        $first_name = $tokens[0][1];
        if (!array_key_exists($first_name, $matches) || !is_numeric($matches[$first_name])) {
            return $expression_match[0];
        }

        $result = (float) $matches[$first_name];
        for ($index = 1; $index < count($tokens); $index += 2) {
            if (!isset($tokens[$index][3], $tokens[$index + 1])) {
                return $expression_match[0];
            }

            $operator = $tokens[$index][3];
            $operand_tokens = $tokens[$index + 1];
            if ($operand_tokens[1] !== '') {
                $operand_name = $operand_tokens[1];
                $operand = $matches[$operand_name] ?? null;
            } else {
                $operand = $operand_tokens[2];
            }

            if (!is_numeric($operand) || ($operator === '/' && (float) $operand == 0.0)) {
                return $expression_match[0];
            }

            $result = $operator === '*'
                ? $result * (float) $operand
                : $result / (float) $operand;
        }

        if (is_finite($result) && floor($result) == $result) {
            return (string) (int) $result;
        }
        return (string) $result;
    }, $json_template);
}

/**
 * テンプレート（| 区切り可）に変数を適用し、デコード済み行の配列を返す。
 *
 * @param string $json_template JSONテンプレート文字列（| 区切り可）。
 * @param array<string, mixed> $matches 正規表現マッチ結果。
 * @param string $input_key 入力欄の識別キー。
 * @return array<int, array<string, mixed>> 1行以上のACFデータ配列。
 */
function koto_apply_variables_to_json_rows($json_template, $matches, $input_key = '')
{
    $json_template = trim((string) $json_template);
    if ($json_template === '') {
        return [[]];
    }

    $parts = koto_split_json_templates_by_pipe($json_template);
    if (empty($parts)) {
        return [[]];
    }

    $rows = [];
    foreach ($parts as $part) {
        $decoded = koto_apply_variables_to_json($part, $matches, $input_key);
        $rows[] = is_array($decoded) ? $decoded : [];
    }
    return $rows;
}

/**
 * JSONテンプレート内のプレースホルダを実値へ置換し、必要な型変換・ターム解決を施して配列化する。
 *
 * @param string $json_template CSVに定義したJSONテンプレート。
 * @param array<string, mixed> $matches 正規表現マッチ結果（プレースホルダ値の元）。
 * @param string $input_key 入力欄の識別キー（フィールドキー変換時に使用）。
 * @return array<string, mixed>|null JSONデコード成功時は配列、失敗時は null。
 */
function koto_apply_variables_to_json($json_template, $matches, $input_key = '')
{
    $json_template = koto_resolve_numeric_expressions($json_template, $matches);
    $replacements = [];
    $unquote_keys = [];
    $flat_waza_target_fields = [];

    foreach ($matches as $key => $value) {
        if (!is_string($key)) {
            continue;
        }
        // ▼ ここに事前に決めた命名規則による特殊処理を書く ▼
        if (strpos($key, 'dot_camma_val') === 0) {
            $value = str_replace('・', ',', $value);
        } elseif (strpos($key, 'gimmick_name_super_guard') === 0) {
            $term = get_term_by('name', 'スーパー' . trim($value) . 'ガード', 'gimmick');
            if ($term) $value = $term->term_id;
        } elseif (strpos($key, 'gimmick_name_super_breaker') === 0) {
            $term = get_term_by('name', 'スーパー' . trim($value) . 'ブレイカー', 'gimmick');
            if ($term) $value = $term->term_id;
        } elseif (strpos($key, 'gimmick_name_guard') === 0) {
            $prefix = (!empty($matches['gimmick_prefix']) && strpos($matches['gimmick_prefix'], '大きくUP') !== false) ? 'スーパー' : '';
            $term = get_term_by('name', $prefix . trim($value) . 'ガード', 'gimmick');
            if ($term) $value = $term->term_id;
        } elseif (strpos($key, 'gimmick_name_breaker') === 0) {
            $prefix = (!empty($matches['gimmick_prefix']) && strpos($matches['gimmick_prefix'], '大きくUP') !== false) ? 'スーパー' : '';
            $term = get_term_by('name', $prefix . trim($value) . 'ブレイカー', 'gimmick');
            if ($term) $value = $term->term_id;
        } elseif (strpos($key, 'gimmick_name') === 0) {
            $prefix = (!empty($matches['gimmick_prefix']) && strpos($matches['gimmick_prefix'], '大きくUP') !== false) ? 'スーパー' : '';
            $term = get_term_by('name', $prefix . trim($value), 'gimmick');
            if ($term) $value = $term->term_id;
        } elseif (strpos($key, 'dot_separated_moji') === 0) {
            $mojis = preg_split('/[・\|]/u', $value);
            $mojis = array_map(function ($moji) {
                return str_replace(['「', '」'], '', $moji);
            }, $mojis);

            // available_mojiのnameからslugへの対応表
            $moji_slug_map = [
                'あ' => 'a',
                'ぁ' => 'xa',
                'い' => 'i',
                'ぃ' => 'xi',
                'う' => 'u',
                'ぅ' => 'xu',
                'え' => 'e',
                'ぇ' => 'xe',
                'お' => 'o',
                'ぉ' => 'xo',
                'か' => 'ka',
                'が' => 'ga',
                'き' => 'ki',
                'ぎ' => 'gi',
                'く' => 'ku',
                'ぐ' => 'gu',
                'け' => 'ke',
                'げ' => 'ge',
                'こ' => 'ko',
                'ご' => 'go',
                'さ' => 'sa',
                'ざ' => 'za',
                'し' => 'shi',
                'じ' => 'ji',
                'す' => 'su',
                'ず' => 'zu',
                'せ' => 'se',
                'ぜ' => 'ze',
                'そ' => 'so',
                'ぞ' => 'zo',
                'た' => 'ta',
                'だ' => 'da',
                'ち' => 'chi',
                'ぢ' => 'di',
                'つ' => 'tsu',
                'づ' => 'du',
                'っ' => 'xtsu',
                'て' => 'te',
                'で' => 'de',
                'と' => 'to',
                'ど' => 'do',
                'な' => 'na',
                'に' => 'ni',
                'ぬ' => 'nu',
                'ね' => 'ne',
                'の' => 'no',
                'は' => 'ha',
                'ば' => 'ba',
                'ぱ' => 'pa',
                'ひ' => 'hi',
                'び' => 'bi',
                'ぴ' => 'pi',
                'ふ' => 'fu',
                'ぶ' => 'bu',
                'ぷ' => 'pu',
                'へ' => 'he',
                'べ' => 'be',
                'ぺ' => 'pe',
                'ほ' => 'ho',
                'ぼ' => 'bo',
                'ぽ' => 'po',
                'ま' => 'ma',
                'み' => 'mi',
                'む' => 'mu',
                'め' => 'me',
                'も' => 'mo',
                'や' => 'ya',
                'ゃ' => 'xya',
                'ゆ' => 'yu',
                'ゅ' => 'xyu',
                'よ' => 'yo',
                'ょ' => 'xyo',
                'ら' => 'ra',
                'り' => 'ri',
                'る' => 'ru',
                'れ' => 're',
                'ろ' => 'ro',
                'わ' => 'wa',
                'を' => 'wo',
                'ん' => 'nn'
            ];

            // DBクエリのCollation問題を完全に回避するため、全タームを1回だけ取得してPHPで判定する
            static $all_moji_terms = null;
            if ($all_moji_terms === null) {
                $all_moji_terms = get_terms([
                    'taxonomy'   => 'available_moji',
                    'hide_empty' => false,
                ]);
            }

            $term_ids = [];
            foreach ($mojis as $moji) {
                $target_name = trim($moji);
                if (isset($moji_slug_map[$target_name])) {
                    $target_slug = $moji_slug_map[$target_name];

                    if (!is_wp_error($all_moji_terms)) {
                        foreach ($all_moji_terms as $t) {
                            // PHPの厳密比較 (===) でスラッグを判定
                            if ($t->slug === $target_slug) {
                                $term_ids[] = (int) $t->term_id;
                                break;
                            }
                        }
                    }
                }
            }

            // 【原因特定用】テストモード有効時のみ、実際にパースされたID配列をエラーログに書き出す
            if (koto_is_auto_input_test_mode()) {
                error_log('[dot_separated_moji Debug] Input: ' . $value . ' => Result IDs: ' . print_r($term_ids, true));
            }

            $value = $term_ids;
        } elseif (strpos($key, 'affiliation') === 0) {
            $attr_names = preg_split('/[・\|]/u', $value);
            $attr_ids = [];
            foreach ($attr_names as $name) {
                $term = get_term_by('name', trim($name), 'affiliation');
                if ($term) {
                    $attr_ids[] = $term->term_id;
                }
            }
            $value = $attr_ids;
        } elseif (strpos($key, 'attr') === 0) {
            $value = str_replace(['属性', '【', '】', '[', ']'], '', $value);
            $attr_names = preg_split('/[・|と]/u', $value);
            $attr_ids = [];
            foreach ($attr_names as $name) {
                $term = get_term_by('name', trim($name), 'attribute');
                if ($term && !is_wp_error($term)) {
                    $attr_ids[] = (int) $term->term_id;
                }
            }
            // 単一選択か複数選択かに関わらず、確実なIDの配列としてセットする
            if (strpos($key, 'single') !== false) {
                $value = !empty($attr_ids) ? [(int) $attr_ids[0]] : [];
            } else {
                $value = $attr_ids;
            }
        } elseif (strpos($key, 'species') === 0) {
            $value = str_replace('種族', '', $value);
            $attr_names = preg_split('/[・|と]/u', $value);
            $attr_ids = [];
            foreach ($attr_names as $name) {
                $term = get_term_by('name', trim($name), 'species');
                if ($term && !is_wp_error($term)) {
                    $attr_ids[] = (int) $term->term_id;
                }
            }
            // 単一選択か複数選択かに関わらず、確実なIDの配列としてセットする
            if (strpos($key, 'single') !== false) {
                $value = !empty($attr_ids) ? [(int) $attr_ids[0]] : [];
            } else {
                $value = $attr_ids;
            }
        } elseif (strpos($key, 'moji') === 0) {
            $value = str_replace('文字', '', $value);
            $attr_names = preg_split('/[・\|]/u', $value); //文字なので「と」では分けない
            $attr_ids = [];
            foreach ($attr_names as $name) {
                $target_name = trim($name);
                if ($target_name === '') continue;
                $matched = get_terms(['taxonomy' => 'available_moji', 'name' => $target_name, 'hide_empty' => false]);
                $tid = 0;
                if (is_array($matched) && !empty($matched)) {
                    foreach ($matched as $mt) {
                        if ($mt->name === $target_name) {
                            if (strpos((string) $mt->slug, '%') === false) {
                                $tid = (int) $mt->term_id;
                                break;
                            }
                            if ($tid === 0) $tid = (int) $mt->term_id;
                        }
                    }
                    if ($tid === 0) {
                        $tid = (int) $matched[0]->term_id;
                    }
                } else {
                    $term = get_term_by('slug', $target_name, 'available_moji') ?: get_term_by('name', $target_name, 'available_moji');
                    if ($term && !is_wp_error($term)) {
                        $tid = (int) $term->term_id;
                    }
                }
                if ($tid > 0) {
                    $attr_ids[] = $tid;
                }
            }
            $value = array_values(array_unique($attr_ids));
        } elseif (strpos($key, 'character_target') === 0 || strpos($key, 'whose_trait') === 0) {
            $target_type = 'self';
            $target_detail = '';
            if (strpos($value, '自身') !== false) {
                $target_type = 'self';
            } elseif ($value === '味方' || $value === '味方全体' || $value === '味方全員' || $value === 'デッキ内全員') {
                $target_type = 'all';
            } elseif (strpos($value, '属性') !== false) {
                $target_type = 'attr';
                $value = str_replace('属性', '', $value);
                $values = preg_split('/[・\|]/u', $value);
                $values = array_map(function ($v) {
                    $term = get_term_by('name', trim($v), 'attribute');
                    return $term ? (int) $term->term_id : 0;
                }, $values);
                $target_detail = ',"target_attr" : [' . implode(',', array_filter(array_map('intval', $values))) . ']';
            } elseif (strpos($value, '種族') !== false) {
                $target_type = 'species';
                $value = str_replace('種族', '', $value);
                $values = preg_split('/[・\|]/u', $value);
                $values = array_map(function ($v) {
                    $term = get_term_by('name', trim($v), 'species');
                    return $term ? (int) $term->term_id : 0;
                }, $values);
                $target_detail = ',"target_species" : [' . implode(',', array_filter(array_map('intval', $values))) . ']';
            } elseif (strpos($value, '「') !== false) {
                $target_type = 'group';
                $value = str_replace(['「', '」'], ['', ''], $value);
                $values = preg_split('/[・\|]/u', $value);
                $values = array_map(function ($v) {
                    $term = get_term_by('name', trim($v), 'affiliation');
                    return $term ? (int) $term->term_id : 0;
                }, $values);
                $target_detail = ',"target_group" : [' . implode(',', array_filter(array_map('intval', $values))) . ']';
            }
            $value = '{"target_type" :"' . $target_type . '"' . $target_detail . '}';
            $unquote_keys[] = $key;
        } elseif (strpos($key, 'resistance') === 0) {
            $trimmed_res = trim((string) $value);
            if (in_array($trimmed_res, ['全状態異常', '全ての状態異常', 'すべての状態異常', '全'], true)) {
                $value = 'all';
            } elseif (function_exists('koto_get_status_map')) {
                $status_map = koto_get_status_map();
                $mapped = array_search($trimmed_res, $status_map, true);
                if ($mapped !== false) {
                    $value = $mapped;
                }
            }
        } elseif (strpos($key, 'prefix') === 0) {
            $value = str_replace(['させる', 'する'], '', $value);
            $value = str_replace(['増加', '強化', '上昇', '軽減', 'UP'], '', $value);
            if (function_exists('koto_get_buff_prefix_map')) {
                $prefix_map = koto_get_buff_prefix_map();
                if (isset($prefix_map[$value])) {
                    $value = $prefix_map[$value];
                }
            }
        } elseif (strpos($key, 'dot_separated_val') === 0) {
            // 「・」で区切られた文字列をそのまま配列に
            $values = preg_split('/・/u', $value);
            $value = array_filter(array_map('trim', $values));
        } elseif (strpos($key, 'pipe_separated_val') === 0) {
            // |区切りの値を配列に
            $values = preg_split('/\|/u', $value);
            $value = array_filter(array_map('trim', $values));
        } elseif (strpos($key, 'heal_prefix') === 0) {
            // 超大きく、大きく、かなりなどの治癒フレーズを処理
            $value = str_replace(['超大きく', '大きく', 'かなり'], ['2', '1.2', '0.8'], $value);
        } elseif (strpos($key, 'mitigation_prefix') === 0) {
            // 助詞付き表記（を大きく軽減 / を軽減 / が軽減）を正規化してから軽減値を置換
            $value = preg_replace('/^(?:を|が)/u', '', trim((string) $value));
            $value = str_replace(['大きく軽減', '軽減'], ['50', '25'], $value);
        } elseif (strpos($key, 'command_prefix') === 0) {
            // 少量、多量、超多量などのコマンドフレーズを処理
            $value = str_replace(['爆絶多量', '超絶多量', '超多量', '多量', '少量'], ['5.25', '4.5', '4.5', '2.3', '1.0'], $value);
        } elseif (strpos($key, 'at_prefix') === 0) {
            // わざの倍率処理
            $value = str_replace(['爆絶強力', '超絶強力', '超強力', '強力'], ['most_strong', 'super_strong', 'very_strong', 'strong'], $value);
            if ($key === 'at_prefix') $key = 'at_prefix_slash';
            $per_hit_flag = strpos($key, '_per_hit') !== false;
            $at_key = str_replace('at_prefix_', '', $key);
            if ($per_hit_flag) {
                $at_key = preg_replace('/(?:^|_)per_hit\d*$/', '', $at_key);
                if ($at_key === '' || $at_key === null) {
                    $at_key = 'slash';
                }
            }
            if (function_exists('koto_get_attack_map')) {
                $multiplier_map = koto_get_attack_map($at_key);
                if (isset($multiplier_map[$value])) {
                    $value = $multiplier_map[$value];
                }
            }
            if ($per_hit_flag && is_numeric($value)) {
                // JSONテンプレート内の hit_count 指定（変数名または数値リテラル）を優先参照し、未指定時は matches の hit_count / val へフォールバック
                $raw_hit_count = null;
                if (preg_match('/"hit_count"\s*:\s*(?:"\$([a-zA-Z0-9_]+)"|"?([0-9０-９]+(?:\.[0-9０-９]+)?)"?)/u', $json_template, $hc_match)) {
                    if (!empty($hc_match[1])) {
                        $raw_hit_count = $matches[$hc_match[1]] ?? null;
                    } elseif (isset($hc_match[2]) && $hc_match[2] !== '') {
                        $raw_hit_count = $hc_match[2];
                    }
                }
                if ($raw_hit_count === null) {
                    $raw_hit_count = $matches['hit_count'] ?? ($matches['val'] ?? null);
                }
                if ($raw_hit_count !== null && $raw_hit_count !== '') {
                    $normalized_hit_count = mb_convert_kana((string) $raw_hit_count, 'n', 'UTF-8');
                    if (is_numeric($normalized_hit_count)) {
                        $hit_count = (float) $normalized_hit_count;
                        if ($hit_count > 0) {
                            $value = round((float) $value / $hit_count, 4);
                        }
                    }
                }
            }
        } elseif (strpos($key, 'at_target_up') === 0) {
            // 上昇、大きく上昇などを処理
            $value = str_replace(['大きく上昇', '上昇'], ['2.0', '1.5'], $value);
        } elseif (strpos($key, 'waza_target') === 0) {
            // 敵単体or敵全体、このターン攻撃する味方など
            $value = str_replace(['敵単体', '敵全体'], ['single_oppo', 'all_oppo'], $value);
        } elseif (strpos($key, 'waza_character_target') === 0) {
            // わざ系は Group ではなくフラットな target 系フィールドを使う
            $raw_target = trim((string) $value);
            $target_main = 'self';
            if (mb_strpos($raw_target, '手札の味方') === 0) {
                $target_main = 'hand_ally';
            } elseif (mb_strpos($raw_target, '手札の') === 0) {
                $target_main = 'limited_hand';
                $raw_target = mb_substr($raw_target, mb_strlen('手札の'));
            } elseif (mb_strpos($raw_target, '味方全体') !== false || mb_strpos($raw_target, '味方全員') !== false || $raw_target === '味方') {
                $target_main = 'all_ally';
            } elseif (strpos($raw_target, '自身') !== false) {
                $target_main = 'self';
            } else {
                $target_main = 'limited_ally';
            }

            $detail_type = 'none';
            $detail_attr_ids = [];
            $detail_species_ids = [];
            $detail_group_ids = [];
            $detail_other = '';

            if ($target_main === 'limited_ally' || $target_main === 'limited_hand') {
                if (strpos($raw_target, '属性') !== false) {
                    $raw_target = str_replace('属性', '', $raw_target);
                    $raw_target = str_replace(['の味方', 'のコトダマン'], '', $raw_target);
                    $attr_names = preg_split('/[・\|]/u', trim($raw_target));
                    foreach ((array) $attr_names as $name) {
                        $term = get_term_by('name', trim($name), 'attribute');
                        if ($term) {
                            $detail_attr_ids[] = $term->term_id;
                        }
                    }
                    if (!empty($detail_attr_ids)) {
                        $detail_type = 'attr';
                    }
                } elseif (strpos($raw_target, '種族') !== false) {
                    $raw_target = str_replace('種族', '', $raw_target);
                    $raw_target = str_replace(['の味方', 'のコトダマン'], '', $raw_target);
                    $species_names = preg_split('/[・\|]/u', trim($raw_target));
                    foreach ((array) $species_names as $name) {
                        $term = get_term_by('name', trim($name), 'species');
                        if ($term) {
                            $detail_species_ids[] = $term->term_id;
                        }
                    }
                    if (!empty($detail_species_ids)) {
                        $detail_type = 'species';
                    }
                } elseif (strpos($raw_target, '「') !== false && strpos($raw_target, '」') !== false) {
                    $raw_target = str_replace('「', '', $raw_target);
                    $raw_target = str_replace('」', '', $raw_target);
                    $raw_target = str_replace(['の味方', 'のコトダマン'], '', $raw_target);
                    $group_names = preg_split('/[・\|]/u', trim($raw_target));
                    foreach ((array) $group_names as $name) {
                        $term = get_term_by('name', trim($name), 'affiliation');
                        if ($term) {
                            $detail_group_ids[] = $term->term_id;
                        }
                    }
                    if (!empty($detail_group_ids)) {
                        $detail_type = 'group';
                    }
                } else {
                    $other = preg_replace('/^手札の/u', '', $raw_target);
                    $other = preg_replace('/(?:の)?味方(?:全体|全員)?$/u', '', $other);
                    $other = trim((string) $other);
                    if ($other !== '' && $other !== $raw_target) {
                        $detail_type = 'other';
                        $detail_other = $other;
                    }
                }
            }

            $flat_waza_target_fields = [
                'waza_target_detail' => $detail_type,
                'target_detail_attr' => $detail_attr_ids,
                'target_detail_species' => $detail_species_ids,
                'target_detail_group' => $detail_group_ids,
                'target_detail_other' => $detail_other,
            ];
            $value = $target_main;
        } elseif (strpos($key, 'dot_separated_fuku_val') === 0) {
            // 「・」で切ったうえで特殊処理（福条件付き値の並び）
            $values = preg_split('/・/u', $value);
            $value = array_filter(array_map('trim', $values));
        } elseif (strpos($key, 'characters') === 0) {
            if (preg_match('/[、,，・]/u', $value)) {
                $value = preg_replace('/[、，・]+/u', ',', $value);
                $value = preg_replace('/,+/u', ',', (string) $value);
                $value = trim((string) $value, ',');
            } else {
                // 区切り文字がない場合のみ1文字ずつ分割
                $value = implode(',', mb_str_split($value));
            }
        } elseif (strpos($key, 'token_target') === 0 || strpos($key, 'related_form') === 0) {
            $is_token_ref = (strpos($key, 'token_target') === 0);
            $resolved_ref = koto_resolve_character_post_references($value, [
                'allow_self' => !$is_token_ref,
                'field_label' => $is_token_ref ? 'トークン生成対象' : 'モードシフト・変身対象',
            ]);
            if (!empty($resolved_ref['warnings'])) {
                koto_record_auto_input_message('warnings', $input_key, $resolved_ref['warnings']);
            }
            if (!empty($resolved_ref['errors'])) {
                koto_record_auto_input_message('errors', $input_key, $resolved_ref['errors']);
            }
            $value = $resolved_ref['ids'];
        }

        if (in_array($key, $unquote_keys, true)) {
            $replacements[$key] = ['type' => 'raw_json', 'value' => (string) $value];
        } elseif (is_array($value)) {
            $normalized_items = [];
            foreach ($value as $item) {
                if (is_int($item) || is_float($item)) {
                    $normalized_items[] = $item;
                } elseif (is_string($item) && preg_match('/^-?(?:0|[1-9]\d*)(?:\.\d+)?$/', trim($item))) {
                    $trimmed_item = trim($item);
                    $normalized_items[] = strpos($trimmed_item, '.') !== false ? (float) $trimmed_item : (int) $trimmed_item;
                } else {
                    $normalized_items[] = (string) $item;
                }
            }
            $encoded_arr = wp_json_encode($normalized_items, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
            $unquote_keys[] = $key;
            $replacements[$key] = ['type' => 'raw_json', 'value' => is_string($encoded_arr) ? $encoded_arr : '[]'];
        } elseif (is_int($value) || is_float($value) || (is_string($value) && preg_match('/^-?(?:0|[1-9]\d*)(?:\.\d+)?$/', trim($value)))) {
            $unquote_keys[] = $key;
            $replacements[$key] = ['type' => 'raw_json', 'value' => is_string($value) ? trim($value) : (string) $value];
        } else {
            $encoded_str = wp_json_encode((string) $value, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
            $inner_str = (is_string($encoded_str) && strlen($encoded_str) >= 2) ? substr($encoded_str, 1, -1) : '';
            $replacements[$key] = ['type' => 'quoted_inner', 'value' => $inner_str];
        }
    }

    // $val が $val2 を壊さないよう、長いプレースホルダ名から置換
    uksort($replacements, function ($a, $b) {
        return strlen($b) - strlen($a);
    });
    $json_str = $json_template;
    foreach ($replacements as $key => $entry) {
        $val_str = $entry['value'];
        if (in_array($key, $unquote_keys, true)) {
            $json_str = str_replace('"$' . $key . '"', $val_str, $json_str);
        }
        $json_str = str_replace('$' . $key, $val_str, $json_str);
    }

    // --- デバッグ用ログ出力 ---
    $decoded = json_decode($json_str, true);
    if (json_last_error() !== JSON_ERROR_NONE) {
        $host = strtolower((string) wp_parse_url(home_url('/'), PHP_URL_HOST));
        if ($host === '' || strpos($host, 'kotodaman-db.com') === false) {
            error_log('[AutoInput Error] JSON Decode Failed: ' . json_last_error_msg() . ' / String: ' . $json_str);
        }
    } elseif (is_array($decoded)) {
        // Groupフィールドが誤って配列でラップされている場合に修正します。
        // これらはGroupフィールドであり、単一の連想配列であるべきです。
        $group_fields = ['target_field_group', 'field_69397ce6c85cb', 'field_693981d871588', 'deck_ally_field_group', 'whose_trait'];

        foreach ($group_fields as $field_name) {
            if (isset($decoded[$field_name]) && is_array($decoded[$field_name])) {
                $field_value = $decoded[$field_name];
                // 値が1行だけのリピーター形式 [ 0 => [ 'key' => 'value' ] ] になっているかチェックします。
                if (count($field_value) === 1 && isset($field_value[0]) && is_array($field_value[0])) {
                    // Groupフィールドの正しい形式（単一の連想配列）にアンラップします。
                    $decoded[$field_name] = $field_value[0];
                }
            }
        }

        if (!empty($flat_waza_target_fields)) {
            foreach ($flat_waza_target_fields as $extra_key => $extra_value) {
                if (!array_key_exists($extra_key, $decoded) || $decoded[$extra_key] === '' || $decoded[$extra_key] === [] || $decoded[$extra_key] === null) {
                    $decoded[$extra_key] = $extra_value;
                }
            }
        }

        $key_map = [];
        if ($input_key === 'auto_input_trait1') {
            $key_map = [
                'whose_trait' => [
                    'parent' => 'field_69397ce6c85cb',
                    'children' => [
                        'target_type'    => 'field_69397ce6c85d2',
                        'target_attr'    => 'field_69397ce6c85d3',
                        'target_species' => 'field_69397ce6c85d4',
                        'target_group'   => 'field_69397ce6c85d5',
                        'target_other'   => 'field_69397ce6c85d6'
                    ]
                ],
                'deck_ally_field_group' => [
                    'parent' => 'field_69397bdd6ca4b',
                    'children' => [
                        'target_type'    => 'field_69397bde6ca52',
                        'target_attr'    => 'field_69397bde6ca53',
                        'target_species' => 'field_69397bde6ca54',
                        'target_group'   => 'field_69397bde6ca55',
                        'target_other'   => 'field_69397bde6ca56'
                    ]
                ]
            ];
        } elseif ($input_key === 'auto_input_trait2') {
            $key_map = [
                'whose_trait' => [
                    'parent' => 'field_693981d871588',
                    'children' => [
                        'target_type'    => 'field_693981d871589',
                        'target_attr'    => 'field_693981d87158a',
                        'target_species' => 'field_693981d87158b',
                        'target_group'   => 'field_693981d87158c',
                        'target_other'   => 'field_693981d87158d'
                    ]
                ],
                'deck_ally_field_group' => [
                    'parent' => 'field_693981d871590',
                    'children' => [
                        'target_type'    => 'field_693981d871591',
                        'target_attr'    => 'field_693981d871592',
                        'target_species' => 'field_693981d871593',
                        'target_group'   => 'field_693981d871594',
                        'target_other'   => 'field_693981d871595'
                    ]
                ]
            ];
        } elseif ($input_key === 'auto_input_blessing') {
            $key_map = [
                'whose_trait' => [
                    'parent' => 'field_693981ff6d23e',
                    'children' => [
                        'target_type'    => 'field_693981ff6d23f',
                        'target_attr'    => 'field_693981ff6d240',
                        'target_species' => 'field_693981ff6d241',
                        'target_group'   => 'field_693981ff6d242',
                        'target_other'   => 'field_693981ff6d243'
                    ]
                ],
                'deck_ally_field_group' => [
                    'parent' => 'field_693981ff6d246',
                    'children' => [
                        'target_type'    => 'field_693981ff6d247',
                        'target_attr'    => 'field_693981ff6d248',
                        'target_species' => 'field_693981ff6d249',
                        'target_group'   => 'field_693981ff6d24a',
                        'target_other'   => 'field_693981ff6d24b'
                    ]
                ]
            ];
        } elseif ($input_key === 'auto_input_ex_blessing') {
            $key_map = [
                'whose_trait' => [
                    'parent' => 'field_6a4f2651a3472',
                    'children' => [
                        'target_type'    => 'field_6a4f26544143c',
                        'target_attr'    => 'field_6a4f265441472',
                        'target_species' => 'field_6a4f2654414a8',
                        'target_group'   => 'field_6a4f2654414dd',
                        'target_other'   => 'field_6a4f265441512'
                    ]
                ],
                'deck_ally_field_group' => [
                    'parent' => 'field_6a4f2651a36a9',
                    'children' => [
                        'target_type'    => 'field_6a4f2658551fe',
                        'target_attr'    => 'field_6a4f265855235',
                        'target_species' => 'field_6a4f26585526a',
                        'target_group'   => 'field_6a4f26585529f',
                        'target_other'   => 'field_6a4f2658552d5'
                    ]
                ]
            ];
        }

        // 定義したマップに従って、パース後の配列キーを安全に置換する
        foreach ($key_map as $group_name => $map) {
            if (isset($decoded[$group_name])) {
                $group_data = $decoded[$group_name];
                $new_group_data = [];

                if (is_array($group_data)) {
                    foreach ($group_data as $sub_key => $sub_val) {
                        if (isset($map['children'][$sub_key])) {
                            $new_group_data[$map['children'][$sub_key]] = $sub_val;
                        } else {
                            $new_group_data[$sub_key] = $sub_val;
                        }
                    }
                }

                $decoded[$map['parent']] = $new_group_data;
                unset($decoded[$group_name]);
            }
        }
    }

    // -------------------------

    return $decoded;
}

// =================================================================
// 4. 前処理と文言の分割
// =================================================================
/**
 * 種別に応じて、前処理で除去する文言一覧を返す。
 *
 * @param string $category 種別（日本語名 or waza/trait/leader/blessing）。
 * @return array<int, string> 該当種別で無視する文言の配列。
 */
function koto_get_ignore_texts_by_category($category = '')
{
    $category_map = [
        'waza' => 'わざ',
        'trait' => 'とくせい',
        'leader' => 'リーダーとくせい',
        'blessing' => '祝福',
    ];

    $normalized_category = $category_map[$category] ?? $category;

    $ignore_texts_by_category = [
        'わざ' => [
            'さらに',
            '追加で',
            // '【',
            // '】',
            '(汚染による効果を受けない)',
            '(味方のコトダマンのみ適用されます)',
            '(味方のコトダマンのみ適用される)',
            '(ターン開始時に重圧付与後の経過ターン数に応じた段階の被ダメージ増加状態を付与し、味方行動終了時に被ダメージ増加状態の段階と効果値に応じたダメージを与える効果)',
            '(一部攻撃を除く)',
            '【マネをする条件が満たされない場合は自身のわざが発動する】',
        ],
        'とくせい' => [
            'サブ属性を対象とするリーダーとくせい・とくせいの効果を受けることができる(受ける効果はメイン属性と重複しない)',
            '(福に応じて数値が変動)',
            '※濁音、半濁音、小文字も同じ文字とする',
            '(メイン属性のみを参照する)',
            '※この効果のダメージは小数点切り上げとなり、HPが必ず1残る',
            'このコトダマンを含むことばで指定コンボ達成した場合、達成段階に応じて効果が変化する。',
            '※同じとくせいを持ったコトダマンが複数いる場合、1ターンに2体まで発動する',
            'また、クエスト終了まで変身状態は維持される。',
            '※この効果は重複しません。',
            '※コンボ+の効果は重複せず、最も高い数値が加算されます',
        ],
        'すごわざ発動条件' => [
            '「',
            '」',
            '以上',
        ],
        'リーダーとくせい' => [
            '(メイン属性のみを参照する)',
            'UP',
            '各',
            '※赤文字の箇所は自身の福に応じて変動する',
            '【余剰分の攻撃回数は発 動後も引き継がれる】',
            '次のターン開始時に、手札の',
            '敵ターン終了時に',
            '(同じ効果のわざ·すこわざ· コトわざの場合、威力の上昇効果が高い方が優先される)',
        ],
        '祝福' => [],
    ];

    $category_ignore_texts = $ignore_texts_by_category[$normalized_category] ?? [];
    return $category_ignore_texts;
}

/**
 * CSV照合前の入力文言を正規化する（記号統一・空白除去・不要文言除去）。
 *
 * @param string $text 元の入力文言。
 * @param string $category 種別。除外文言の切り替えに使用。
 * @return string 前処理後の文言。
 */
function koto_preprocess_text($text, $category = '')
{
    // わざカテゴリの場合の句点「。」の正規化（文結合によるマッチ失敗を防ぐ）
    if ($category === 'わざ' || $category === 'waza') {
        // 条件を伴う「。さらに」「。また、」は独立パート（\n）として条件抽出へ渡す
        $text = preg_replace('/。(?:さらに|また(?:は)?)[、,]?(?=[^。\n]*?(?:の場合|の時|のとき))/u', "\n", $text);
        // 「。さらに」「。また、」等を効果連結（+）に変換
        $text = preg_replace('/。(?:さらに|また(?:は)?)[、,]?/u', '+', $text);
        // 残る「。」を改行（\n）に変換して文ごとのパート分割・トリムを可能にする
        $text = str_replace('。', "\n", $text);
        // 「〇属性〇回攻撃」を「〇属性の〇回攻撃」に正規化
        $text = preg_replace('/(属性)(各?[0-9０-９]+回攻撃)/u', '$1の$2', $text);
    }

    $ignore_texts = koto_get_ignore_texts_by_category($category);

    // 英数字とスペースを半角に
    $text = mb_convert_kana($text, 'as', 'UTF-8');

    // CSVのフォーマットに合わせるため、特定の記号を全角または半角に正規化
    $hankaku_to_zenkaku = [
        '[' => '【',
        ']' => '】',
        '｢' => '「',
        '｣' => '」',
        '･' => '・', // 半角中点を全角に
        '·' => '・', // 中点を全角に
    ];
    $zenkaku_to_hankaku = [
        '％' => '%',
        '（' => '(',
        '）' => ')',
        '＋' => '+',
        '－' => '-',
        '｜' => '|',
    ];
    $typo_corrections = [
        '味方のコトダマンのみ適用されます' => '味方のコトダマンのみ適用される',
        '味方のコトダマンのみ適用される' => '味方のコトダマンのみ適用される',
        'すこわざ' => 'すごわざ',
        'わさ' => 'わざ',
        'すごわさ' => 'すごわざ',
        'すこわさ' => 'すごわざ',
        '擊' => '撃',
        '<' => 'く',
        '＜' => 'く',
    ];
    $text = str_replace(array_keys($hankaku_to_zenkaku), array_values($hankaku_to_zenkaku), $text);
    $text = str_replace(array_keys($zenkaku_to_hankaku), array_values($zenkaku_to_hankaku), $text);
    $text = str_replace(array_keys($typo_corrections), array_values($typo_corrections), $text);

    // 改行コードを統一
    $text = str_replace(['\n', '\r', "\n", "\r"], "\n", $text);

    // すごわざ発動条件（コトわざ条件含む）のOR区切り表現（or / OR / または / もしくは）を改行へ正規化してパート分割可能にする
    if ($category === 'すごわざ発動条件') {
        // 1) 空白・改行で挟まれた or / OR（英字前後でも確実に分割）
        $text = preg_replace('/[、,，]*\s+or\s+[、,，]*/iu', "\n", $text);
        // 2) 空白なしの or / OR（英単語中の "or" 誤爆を避けつつ、日本語・数字・省略記法末尾からの連接に対応）
        $text = preg_replace('/([0-9][mc]|[^\x00-\x7F][tsei]|[^A-Za-z、,，])[、,，]*or(?![A-Za-z])[、,，]*/iu', "\${1}\n", $text);
        // 3) 日本語のOR接続詞（または / もしくは）
        $text = preg_replace('/[、,，\s]*(?:または|もしくは)[、,，\s]*/u', "\n", $text);
    }

    $text = str_replace(' ', '', $text);

    // 「キャラ名」【1234】 / 「キャラ名」【id:1234】 / 「キャラ名」【self】 のように閉じ鉤括弧直後にIDタグがある場合は内側へ正規化
    $text = preg_replace('/」【((?:id[:：])?(?:\d+(?:[,，]\d+)*|self))】/iu', '【$1】」', $text);

    // 腐敗の注釈文言を除去（「リーダーとくせい」の除外語「各」で「各敵」が壊れる前に実行、かつ「各」の有無両対応）
    $text = preg_replace('/\(敵の行動時、そのターンに.+?が(?:各)?敵にわざ・すごわざ・コトわざで与えた合計ダメージの[\d.]+%の値で固定ダメージを与える効果\)/u', '', $text);

    // すごわざ発動条件（コトわざ条件含む）の連続引用「こう」「ごう」や引用内の「い、う」を、括弧除去前にカンマ区切りへ保護する
    if ($category === 'すごわざ発動条件') {
        $text = preg_replace('/」[、,，・]?「/u', ',', $text);
        $text = preg_replace_callback('/「([^「」]+)」/u', static function ($m) {
            return '「' . preg_replace('/[、，・]+/u', ',', $m[1]) . '」';
        }, $text);
    }

    // 「、さらに」はdetail_loop行分割の役割を持つため消去せず保護する
    $text = str_replace('、さらに', '___TEMP_COMMA_SARANI___', $text);
    $text = trim(str_replace($ignore_texts, '', $text));
    $text = str_replace('___TEMP_COMMA_SARANI___', '、さらに', $text);

    // リーダーとくせい条件の属性列挙省略表記（例:「火・水・木・光・闇が2体以上」）を「火属性・水属性・…」へ補完
    if ($category === 'リーダーとくせい' || $category === 'leader') {
        $text = preg_replace_callback(
            '/((?:火|水|木|光|闇|天|冥)(?:属性)?(?:[・\|](?:火|水|木|光|闇|天|冥)(?:属性)?)*)(?=が(?:合計)?[0-9]+体)/u',
            static function ($m) {
                $parts = preg_split('/([・\|])/u', $m[1], -1, PREG_SPLIT_DELIM_CAPTURE);
                $out = '';
                foreach ($parts as $p) {
                    if ($p === '・' || $p === '|') {
                        $out .= $p;
                    } elseif ($p !== '') {
                        $out .= (mb_substr($p, -2, null, 'UTF-8') === '属性') ? $p : ($p . '属性');
                    }
                }
                return $out;
            },
            $text
        );
    }

    // とくせいの実体化時ATK強化の表記ゆれを既存テンプレート（「実体化時に〜のATKを/が〜」）へ正規化
    if ($category === 'とくせい' || $category === 'trait') {
        $text = preg_replace(
            '/(?:自身が)?実体化(?:した場合|した時|したとき|時に|時)、?(?:このターン攻撃する)?(?=[^、。\n]+?のATK[をが])/u',
            '実体化時に',
            $text
        );
    }

    return trim($text);
}

/**
 * 丸数字・改行・記号を区切りとして文言を分割する。
 *
 * @param string $text 分割対象の文言。
 * @return array<int, string> 空要素を除いた分割後の文言配列。
 */
function koto_split_by_circled_numbers($text)
{
    $parts = preg_split('/[①②③④⑤⑥⑦⑧⑨⑩\n\/／●■★]/u', $text, -1, PREG_SPLIT_NO_EMPTY);
    $result = [];
    foreach ($parts as $part) {
        $trimmed = trim($part);
        if (!empty($trimmed)) {
            $result[] = $trimmed;
        }
    }
    if (empty($result)) {
        $result[] = trim($text);
    }
    return $result;
}

/**
 * 1つの述語に複数のギミック名が「・」「|」「と」で並列された表現を、個別の標準ギミック文言へ展開する。
 *
 * 例:
 * - 「ウォール・シールドブロックへのダメージをUP」 -> 「ウォールブロックへのダメージをUP」「シールドブロックへのダメージをUP」
 * - 「チェンジ・コピーマスの効果を受けない」 -> 「チェンジマスの効果を受けない」「コピーマスの効果を受けない」
 *
 * @param string $clause 正規化済みの単一ギミック句。
 * @return array<int, string> 展開後のギミック文言配列。
 */
function koto_expand_shared_gimmick_clause($clause)
{
    $clause = trim((string) $clause);
    if ($clause === '') {
        return [];
    }

    $split_names = static function ($raw_names, $suffix_to_strip = '') {
        if (!preg_match('/(?:・|\||と)/u', $raw_names)) {
            return [];
        }
        $parts = preg_split('/(?:・|\||と)/u', $raw_names);
        $names = [];
        foreach ((array) $parts as $part) {
            $name = trim((string) $part);
            if ($suffix_to_strip !== '') {
                $name = preg_replace('/' . preg_quote($suffix_to_strip, '/') . '$/u', '', $name);
                $name = trim((string) $name);
            }
            if ($name !== '') {
                $names[] = $name;
            }
        }
        return count($names) >= 2 ? $names : [];
    };

    if (preg_match('/^(?P<names>[^、。\n×xX%％]+?)ブロック(?P<pred>(?:へのダメージ(?:を|が)?(?:超大きく|大きく|少し)?UP|から受けるダメージを(?:大きく)?軽減|からのダメージを防ぐ))$/u', $clause, $m)) {
        $names = $split_names($m['names'], 'ブロック');
        if (!empty($names)) {
            return array_map(static function ($n) use ($m) {
                return $n . 'ブロック' . $m['pred'];
            }, $names);
        }
    }

    if (preg_match('/^(?P<names>[^、。\n×xX%％]+?)マスの効果を受けない$/u', $clause, $m)) {
        $names = $split_names($m['names'], 'マス');
        if (!empty($names)) {
            return array_map(static function ($n) {
                return $n . 'マスの効果を受けない';
            }, $names);
        }
    }

    if (preg_match('/^(?P<names>[^、。\n×xX%％]+?)マスに入れた場合[、,]?(?P<names2>[^、。\n×xX%％]+?)マスの効果を受けず強化効果を付与$/u', $clause, $m)) {
        $names = $split_names($m['names'], 'マス');
        if (!empty($names)) {
            return array_map(static function ($n) {
                return $n . 'マスに入れた場合、' . $n . 'マスの効果を受けず強化効果を付与';
            }, $names);
        }
    }

    if (preg_match('/^(?P<cond>(?:福[0-9０-９]+|満福)で)(?P<names>[^、。\n×xX%％]+?)が解放$/u', $clause, $m)) {
        $names = $split_names($m['names']);
        if (!empty($names)) {
            return array_map(static function ($n) use ($m) {
                return $m['cond'] . $n . 'が解放';
            }, $names);
        }
    }

    return [$clause];
}

/**
 * 1つのとくせい文言に2つ以上のギミック効果が含まれる複合文言を、個別の標準ギミック文言配列へ分解する。
 *
 * - 「ウォールブロックへのダメージをUPし、コピーマスの効果を受けない」のような連結文言や、
 *   「ウォール・シールドブロックへのダメージをUP」のような並列文言を対象とする。
 * - 全文が余りなくギミック句として分解でき、かつ2件以上になる場合のみ配列を返す。
 * - 単一ギミック（スーパー化・レーザー・文字追加複合など）や非ギミック文言では空配列を返し、既存処理をそのまま維持する。
 *
 * @param string $text とくせい効果文言（条件除去後）。
 * @return array<int, string> 2件以上の標準ギミック文言配列。非該当時は空配列。
 */
function koto_split_compound_gimmick_clauses($text)
{
    $remaining = trim((string) $text);
    if ($remaining === '') {
        return [];
    }

    $rules = [
        // 1. スーパーチェンジ（文字追加複合）
        [
            'pattern' => '/^チェンジマスの効果を受けない[。.]?さらにチェンジマスがある場合[、,]?文字変換に「(?P<moji>[^」]+)」が追加(?:される|され)/u',
            'build'   => static function ($m) {
                return 'チェンジマスの効果を受けない。さらにチェンジマスがある場合、文字変換に「' . $m['moji'] . '」が追加される';
            },
        ],
        // 2. スーパーコピー（文字追加複合）
        [
            'pattern' => '/^コピーマスの効果を受けない[。.]?さらにコピーマスがある場合[、,]?文字変換に「(?P<moji>[^」]+)」が追加(?:される|され)/u',
            'build'   => static function ($m) {
                return 'コピーマスの効果を受けない。さらにコピーマスがある場合、文字変換に「' . $m['moji'] . '」が追加される';
            },
        ],
        // 3. スーパー弱体ガード
        [
            'pattern' => '/^弱体マスに入れた場合[、,]?弱体効果を受けず強化効果を付与(?:する|し)?/u',
            'build'   => static function () {
                return '弱体マスに入れた場合、弱体効果を受けず強化効果を付与';
            },
        ],
        // 4. スーパーマスガード汎用（地雷・バルーン等）
        [
            'pattern' => '/^(?P<name>[^、。\n×xX%％]+?)マスに入れた場合[、,]?(?P<name2>[^、。\n×xX%％]+?)マスの効果を受けず強化効果を付与(?:する|し)?/u',
            'build'   => static function ($m) {
                if ($m['name'] !== $m['name2'] && !preg_match('/(?:・|\||と)/u', $m['name'])) {
                    return null;
                }
                return $m['name'] . 'マスに入れた場合、' . $m['name2'] . 'マスの効果を受けず強化効果を付与';
            },
        ],
        // 5. スーパートゲガード
        [
            'pattern' => '/^トゲブロックから受けるダメージを軽減し[、,]?軽減した時に自身のATKを上昇(?:する|し)?/u',
            'build'   => static function () {
                return 'トゲブロックから受けるダメージを軽減し、軽減した時に自身のATKを上昇する';
            },
        ],
        // 6. スーパービリビリガード
        [
            'pattern' => '/^ビリビリブロックから受けるダメージを軽減し[、,]?HPを(?P<val>[0-9０-９]+)回復(?:する|し)?/u',
            'build'   => static function ($m) {
                return 'ビリビリブロックから受けるダメージを軽減し、HPを' . $m['val'] . '回復する';
            },
        ],
        // 7. レーザーガード（2種表記）
        [
            'pattern' => '/^レーザーブロックからのダメージを防ぎ[、,]?レーザーを遮断(?:する|し)?/u',
            'build'   => static function () {
                return 'レーザーブロックからのダメージを防ぎ、レーザーを遮断する';
            },
        ],
        [
            'pattern' => '/^レーザーブロックから受けるダメージを軽減し[、,]?レーザーを受け止め(?:る)?/u',
            'build'   => static function () {
                return 'レーザーブロックから受けるダメージを軽減し、レーザーを受け止める';
            },
        ],
        // 8. ブロックブレイカー
        [
            'pattern' => '/^(?P<name>[^、。\n×xX%％]+?)ブロックへのダメージ(?P<prefix>(?:を|が)?(?:超大きく|大きく|少し)?UP)(?:する|し)?/u',
            'build'   => static function ($m) {
                return $m['name'] . 'ブロックへのダメージ' . $m['prefix'];
            },
        ],
        // 9. ブロックダメージ軽減
        [
            'pattern' => '/^(?P<name>[^、。\n×xX%％]+?)ブロックから受けるダメージを(?P<prefix>大きく軽減|軽減)(?:する|し)?/u',
            'build'   => static function ($m) {
                return $m['name'] . 'ブロックから受けるダメージを' . $m['prefix'];
            },
        ],
        // 9b. ブロックダメージ防御
        [
            'pattern' => '/^(?P<name>[^、。\n×xX%％]+?)ブロックからのダメージを防(?:ぐ|ぎ|いで)/u',
            'build'   => static function ($m) {
                return $m['name'] . 'ブロックからのダメージを防ぐ';
            },
        ],
        // 10. マスガード
        [
            'pattern' => '/^(?P<name>[^、。\n×xX%％]+?)マスの効果を受け(?:ない|ず|ないで)/u',
            'build'   => static function ($m) {
                return $m['name'] . 'マスの効果を受けない';
            },
        ],
        // 11. 福解放
        [
            'pattern' => '/^(?P<cond>(?:福[0-9０-９]+|満福)で)(?P<name>[^、。\n×xX%％]+?)が解放(?:される|され|する)?/u',
            'build'   => static function ($m) {
                return $m['cond'] . $m['name'] . 'が解放';
            },
        ],
    ];

    $clauses = [];
    while ($remaining !== '') {
        $prev_len = mb_strlen($remaining, 'UTF-8');
        $matched_rule = false;

        foreach ($rules as $rule) {
            if (preg_match($rule['pattern'], $remaining, $m)) {
                $normalized = $rule['build']($m);
                if ($normalized === null || $normalized === '') {
                    continue;
                }
                foreach (koto_expand_shared_gimmick_clause($normalized) as $expanded) {
                    $clauses[] = $expanded;
                }
                $consumed_len = mb_strlen($m[0], 'UTF-8');
                $remaining = trim(mb_substr($remaining, $consumed_len, null, 'UTF-8'));
                $remaining = preg_replace('/^(?:[、,。・\|\s]+|(?:さらに|また(?:は)?)[、,・\s]*)+/u', '', $remaining);
                $remaining = trim((string) $remaining);
                $matched_rule = true;
                break;
            }
        }

        if (!$matched_rule || mb_strlen($remaining, 'UTF-8') >= $prev_len) {
            break;
        }
    }

    if ($remaining !== '' || count($clauses) < 2) {
        return [];
    }

    return $clauses;
}

/**
 * 複数サブ属性の連結文字変換（「サブ属性として火属性の文字「れ」・水属性の文字「か」…を追加する」）を個別文へ分解する。
 *
 * @param string $text とくせい効果本文。
 * @return array<int, string> 分解後の単一文言配列（2件未満の場合は空配列）。
 */
function koto_split_multi_sub_attr_moji_clauses($text)
{
    $trimmed = trim((string) $text);
    if (!preg_match('/^サブ属性として(.+?)を追加する[。]?$/u', $trimmed, $outer)) {
        return [];
    }

    $body = trim((string) $outer[1]);
    if ($body === '' || !preg_match_all('/[^「」、。\s・][^「」、。]*?属性の文字「[^」]+」/u', $body, $matches)) {
        return [];
    }

    $items = $matches[0];
    if (count($items) < 2 || implode('・', $items) !== $body) {
        return [];
    }

    return array_map(static function ($item) {
        return 'サブ属性として' . $item . 'を追加する';
    }, $items);
}

/**
 * 自動入力解析中に発生した警告・エラーをグローバル領域へ記録する。
 *
 * @param string $bucket 'warnings' または 'errors'。
 * @param string $input_key 入力キー（例: auto_input_sugowaza）。
 * @param array<int, mixed> $messages 記録するメッセージ配列。
 * @return void
 */
function koto_record_auto_input_message($bucket, $input_key, array $messages)
{
    if (empty($messages)) {
        return;
    }
    $global_key = $bucket === 'errors' ? 'koto_last_auto_input_errors' : 'koto_last_auto_input_warnings';
    if (!isset($GLOBALS[$global_key]) || !is_array($GLOBALS[$global_key])) {
        $GLOBALS[$global_key] = [];
    }
    $target_key = is_string($input_key) && $input_key !== '' ? $input_key : '_default';
    if (!isset($GLOBALS[$global_key][$target_key]) || !is_array($GLOBALS[$global_key][$target_key])) {
        $GLOBALS[$global_key][$target_key] = [];
    }
    foreach ($messages as $msg) {
        $GLOBALS[$global_key][$target_key][] = $msg;
    }
}

/**
 * 保護対象記事（雛型・雛形・特定保護ID）かどうかを判定する。
 *
 * @param int|WP_Post $post_or_id 投稿IDまたはWP_Post。
 * @return bool 保護対象なら true。
 */
function koto_is_protected_character_post($post_or_id)
{
    if (function_exists('koto_mcp_is_protected_template_post')) {
        return (bool) koto_mcp_is_protected_template_post($post_or_id);
    }
    $post = ($post_or_id instanceof WP_Post) ? $post_or_id : (function_exists('get_post') ? get_post((int) $post_or_id) : null);
    $pid = ($post instanceof WP_Post) ? (int) $post->ID : (int) $post_or_id;
    $protected_ids = [2947, 2023, 2637, 2638, 3845, 4603, 5294, 3683];
    if ($pid > 0 && in_array($pid, $protected_ids, true)) {
        return true;
    }
    if ($post instanceof WP_Post) {
        $title = (string) $post->post_title;
        if (mb_strpos($title, '雛型') !== false || mb_strpos($title, '雛形') !== false) {
            return true;
        }
    }
    return false;
}

/**
 * キャラクター参照（投稿ID、ID配列、[投稿ID]付きテキスト、"self"、キャラ名）を解決・検証する。
 *
 * @param mixed $raw 入力値（int|string|array）。
 * @param array<string, mixed> $options {
 *   @type bool   $allow_self   "self" プレースホルダを許容するか（デフォルト: false）
 *   @type int    $self_post_id 自身の投稿ID（指定時は "self" をこのIDに即時置換）
 *   @type string $field_label  メッセージ表示用ラベル
 *   @type bool   $strict_name  名前未解決時に warning ではなく error にするか（デフォルト: false）
 * }
 * @return array{ids: array<int, int|string>, errors: array<int, array{reason: string, message: string}>, warnings: array<int, string>}
 */
function koto_resolve_character_post_references($raw, array $options = [])
{
    global $wpdb;

    $allow_self = !empty($options['allow_self']);
    $self_post_id = isset($options['self_post_id']) ? (int) $options['self_post_id'] : 0;
    $field_label = isset($options['field_label']) && is_string($options['field_label']) && $options['field_label'] !== ''
        ? $options['field_label']
        : 'キャラクター参照';
    $strict_name = !empty($options['strict_name']);

    $ids = [];
    $errors = [];
    $warnings = [];

    if ($raw === null || $raw === '' || $raw === []) {
        return ['ids' => [], 'errors' => [], 'warnings' => []];
    }

    $items = is_array($raw) ? $raw : [$raw];
    $uid = function_exists('get_current_user_id') ? (int) get_current_user_id() : 0;

    $validate_explicit_id = static function ($cand_id) use (&$ids, &$errors, $field_label, $uid) {
        $pid = (int) $cand_id;
        if ($pid <= 0) {
            $errors[] = [
                'reason'  => 'invalid_type',
                'message' => sprintf('%s の投稿IDが不正です: %s', $field_label, (string) $cand_id),
            ];
            return;
        }
        if (koto_is_protected_character_post($pid)) {
            $errors[] = [
                'reason'  => 'protected_template',
                'message' => sprintf('%s に保護対象記事（雛型等: ID %d）は指定できません。', $field_label, $pid),
            ];
            return;
        }
        if (!function_exists('get_post')) {
            if (!in_array($pid, $ids, true)) {
                $ids[] = $pid;
            }
            return;
        }
        $post = get_post($pid);
        if (!($post instanceof WP_Post) || $post->post_type !== 'character' || in_array($post->post_status, ['trash', 'auto-draft'], true)) {
            $errors[] = [
                'reason'  => 'unknown_character',
                'message' => sprintf('%s に指定されたキャラクター投稿（ID: %d）が存在しません。', $field_label, $pid),
            ];
            return;
        }
        if (koto_is_protected_character_post($post)) {
            $errors[] = [
                'reason'  => 'protected_template',
                'message' => sprintf('%s に保護対象記事（%s / ID: %d）は指定できません。', $field_label, $post->post_title, $pid),
            ];
            return;
        }
        if ($post->post_status === 'private' && $uid > 0 && function_exists('user_can') && !user_can($uid, 'read_post', $pid)) {
            $errors[] = [
                'reason'  => 'forbidden',
                'message' => sprintf('%s に指定された非公開投稿（ID: %d）を参照できません。', $field_label, $pid),
            ];
            return;
        }
        if (!in_array($pid, $ids, true)) {
            $ids[] = $pid;
        }
    };

    $append_self = static function () use (&$ids, &$errors, $allow_self, $self_post_id, $field_label) {
        if (!$allow_self) {
            $errors[] = [
                'reason'  => 'invalid_value',
                'message' => sprintf('%s に "self" は指定できません。', $field_label),
            ];
            return;
        }
        $resolved = $self_post_id > 0 ? $self_post_id : 'self';
        if (!in_array($resolved, $ids, true)) {
            $ids[] = $resolved;
        }
    };

    foreach ($items as $item) {
        if ($item === null || $item === '') {
            continue;
        }
        if (is_bool($item) || (!is_int($item) && !is_string($item) && !is_float($item))) {
            $errors[] = [
                'reason'  => 'invalid_type',
                'message' => sprintf('%s の要素型が不正です。', $field_label),
            ];
            continue;
        }
        if (is_int($item) || (is_string($item) && preg_match('/^\d+$/', trim($item)))) {
            $validate_explicit_id((int) trim((string) $item));
            continue;
        }

        $str = trim((string) $item);
        if ($str === '') {
            continue;
        }
        if (strtolower($str) === 'self') {
            $append_self();
            continue;
        }

        // [1234] / 【1234】 / 【id:1234】 / 【1234,5678】 / 【self】 の明示タグを優先抽出
        if (preg_match_all('/(?:【|\[)\s*(?:id\s*[:：]\s*)?(\d+(?:\s*[,，]\s*\d+)*|self)\s*(?:】|\])/iu', $str, $tag_matches) && !empty($tag_matches[1])) {
            foreach ($tag_matches[1] as $tag_inner) {
                $tag_inner = trim((string) $tag_inner);
                if (strtolower($tag_inner) === 'self') {
                    $append_self();
                } else {
                    foreach (preg_split('/\s*[,，]\s*/u', $tag_inner, -1, PREG_SPLIT_NO_EMPTY) as $id_part) {
                        $validate_explicit_id((int) $id_part);
                    }
                }
            }
            continue;
        }

        // 純粋なカンマ区切りID列（例: "1566,1569"）
        if (preg_match('/^\d+(?:\s*[,，]\s*\d+)+$/u', $str)) {
            foreach (preg_split('/\s*[,，]\s*/u', $str, -1, PREG_SPLIT_NO_EMPTY) as $id_part) {
                $validate_explicit_id((int) $id_part);
            }
            continue;
        }

        // キャラ名による完全一致検索（SQL LIMIT 10、保護記事除外）
        $clean_name = trim(str_replace(['「', '」'], '', $str));
        if ($clean_name === '') {
            continue;
        }
        if (!isset($wpdb) || !($wpdb instanceof wpdb)) {
            $msg = sprintf('%s「%s」の投稿IDを解決できませんでした（[投稿ID] 形式で指定してください）。', $field_label, $clean_name);
            if ($strict_name) {
                $errors[] = ['reason' => 'unknown_character', 'message' => $msg];
            } else {
                $warnings[] = $msg;
            }
            continue;
        }

        $alt_name = function_exists('esc_html') ? esc_html($clean_name) : $clean_name;
        $rows = $wpdb->get_results($wpdb->prepare(
            "SELECT ID, post_title, post_status FROM {$wpdb->posts} WHERE post_type = 'character' AND post_status IN ('publish','draft','pending','private') AND (post_title = %s OR post_title = %s) ORDER BY ID ASC LIMIT 10",
            $clean_name,
            $alt_name
        ));

        $candidates = [];
        foreach ((array) $rows as $row) {
            $cand_pid = (int) ($row->ID ?? 0);
            if ($cand_pid <= 0) {
                continue;
            }
            if (koto_is_protected_character_post($cand_pid)) {
                continue;
            }
            $cand_title = (string) ($row->post_title ?? '');
            if (mb_strpos($cand_title, '雛型') !== false || mb_strpos($cand_title, '雛形') !== false) {
                continue;
            }
            if (($row->post_status ?? '') === 'private' && $uid > 0 && function_exists('user_can') && !user_can($uid, 'read_post', $cand_pid)) {
                continue;
            }
            $candidates[] = $row;
        }

        if (count($candidates) === 1) {
            $found_id = (int) $candidates[0]->ID;
            if (!in_array($found_id, $ids, true)) {
                $ids[] = $found_id;
            }
        } elseif (count($candidates) > 1) {
            $cand_desc = implode(', ', array_map(static function ($r) {
                return sprintf('%d(%s)', (int) $r->ID, (string) $r->post_status);
            }, $candidates));
            $msg = sprintf('%s「%s」に一致するキャラクターが複数見つかりました（候補ID: %s）。[%d] のように投稿IDで明示指定してください。', $field_label, $clean_name, $cand_desc, (int) $candidates[0]->ID);
            if ($strict_name) {
                $errors[] = ['reason' => 'ambiguous_character', 'message' => $msg];
            } else {
                $warnings[] = $msg;
            }
        } else {
            $msg = sprintf('%s「%s」に一致するキャラクター投稿が見つかりませんでした（未作成の場合は作成後に [投稿ID] 指定または update_draft で紐付けてください）。', $field_label, $clean_name);
            if ($strict_name) {
                $errors[] = ['reason' => 'unknown_character', 'message' => $msg];
            } else {
                $warnings[] = $msg;
            }
        }
    }

    return [
        'ids'      => $ids,
        'errors'   => $errors,
        'warnings' => $warnings,
    ];
}
