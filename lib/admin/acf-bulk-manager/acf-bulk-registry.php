<?php
/**
 * ACF一括管理ツール コアエンジン（非破壊・和集合マージ）
 *
 * 純粋配列変換ロジックを分離し、WordPress/DB未起動環境での単体テストにも対応する。
 */

if (!defined('ABSPATH') && !defined('KOTO_ACF_BULK_ALLOW_STANDALONE')) exit;

/**
 * 対象グループ（わざ系 / とくせい系）とサブ構造の定義を返す。
 *
 * @return array<string, array<string, mixed>>
 */
function koto_acf_bulk_get_families()
{
    return [
        'skill' => [
            'label'       => 'わざ・すごわざ・コトわざ系',
            'description' => 'わざ・すごわざ・コトわざの3箇所（コトわざは3階層構造）を横断管理します。',
            'targets'     => [
                'waza' => [
                    'label'     => 'わざ',
                    'group_key' => 'group_6937900895bf1',
                    'variant'   => 'waza',
                ],
                'sugo' => [
                    'label'     => 'すごわざ',
                    'group_key' => 'group_6937900895bf1',
                    'variant'   => 'sugo',
                ],
                'koto' => [
                    'label'     => 'コトわざ',
                    'group_key' => 'group_693790bd6b499',
                    'variant'   => 'koto',
                ],
            ],
            'structures'  => [
                'sugo_detail_loop' => [
                    'label' => '効果詳細ループ (sugo_detail_loop)',
                    'paths' => [
                        'waza' => ['waza_group_loop', 'sugo_detail_loop'],
                        'sugo' => ['sugowaza_group_loop', 'sugo_detail_loop'],
                        'koto' => ['kotowaza_loop_v2', 'kotowaza_group_loop', 'sugo_detail_loop'],
                    ],
                    'protected_fields' => [
                        'is_moji_healing' => [
                            'allowed_targets' => ['sugo'],
                            'reason'          => 'すごわざ固有（文字数回復フラグ）のため保護。他箇所へ同期する場合は手動確認してください。',
                        ],
                    ],
                ],
                'waza_add_cond_loop' => [
                    'label' => '追加発動条件ループ (waza_add_cond_loop)',
                    'paths' => [
                        'waza' => ['waza_group_loop', 'waza_add_cond_loop'],
                        'sugo' => ['sugowaza_group_loop', 'waza_add_cond_loop'],
                        'koto' => ['kotowaza_loop_v2', 'kotowaza_group_loop', 'waza_add_cond_loop'],
                    ],
                    'protected_fields' => [],
                ],
                'battle_field_loop' => [
                    'label' => 'フィールド詳細ループ (battle_field_loop)',
                    'paths' => [
                        'waza' => ['waza_group_loop', 'sugo_detail_loop', 'battle_field_loop'],
                        'sugo' => ['sugowaza_group_loop', 'sugo_detail_loop', 'battle_field_loop'],
                        'koto' => ['kotowaza_loop_v2', 'kotowaza_group_loop', 'sugo_detail_loop', 'battle_field_loop'],
                    ],
                    'protected_fields' => [],
                ],
                'maltiplier_table' => [
                    'label' => '倍率表ループ (maltiplier_table)',
                    'paths' => [
                        'waza' => ['waza_maltiplier_table_group', 'maltiplier_table'],
                        'sugo' => ['sugowaza_maltiplier_table_group', 'maltiplier_table'],
                        'koto' => ['kotowaza_maltiplier_table_group', 'maltiplier_table'],
                    ],
                    'protected_fields' => [
                        'break_count' => [
                            'allowed_targets' => ['koto'],
                            'reason'          => 'コトわざ倍率表固有（凸数）のため保護。他箇所へのコピー・削除を禁止しています。',
                        ],
                    ],
                ],
            ],
        ],
        'trait' => [
            'label'       => 'とくせい系（6箇所）',
            'description' => 'とくせい1・2・祝福・EX祝福・EXスキル付与とくせい・ミラクルリーダーとくせいを横断管理します。',
            'targets'     => [
                'first_trait' => [
                    'label'     => 'とくせい1',
                    'group_key' => 'group_693790ee221c3',
                    'variant'   => 'normal',
                ],
                'second_trait' => [
                    'label'     => 'とくせい2',
                    'group_key' => 'group_693790ee221c3',
                    'variant'   => 'normal',
                ],
                'blessing_trait' => [
                    'label'     => '祝福とくせい',
                    'group_key' => 'group_693971a11a6b2',
                    'variant'   => 'blessing',
                ],
                'blessing_ex_trait' => [
                    'label'     => 'EX祝福とくせい',
                    'group_key' => 'group_6a4f2651659aa',
                    'variant'   => 'blessing',
                ],
                'ex_trait' => [
                    'label'     => 'EXスキル付与とくせい',
                    'group_key' => 'group_693c070768756',
                    'variant'   => 'normal',
                ],
                'miracle_leader' => [
                    'label'     => 'ミラクルリーダーとくせい',
                    'group_key' => 'group_69d4b6b256263',
                    'variant'   => 'normal',
                ],
            ],
            'structures'  => [
                'trait_main' => [
                    'label' => 'とくせい本体ループ',
                    'paths' => [
                        'first_trait'       => ['first_trait_loop'],
                        'second_trait'      => ['second_trait_loop'],
                        'blessing_trait'    => ['blessing_trait_loop'],
                        'blessing_ex_trait' => ['blessing_ex_trait_loop'],
                        'ex_trait'          => ['ex_trait_loop'],
                        'miracle_leader'    => ['miracle_leader_loop'],
                    ],
                    'protected_fields' => [
                        'pt_pattern' => [
                            'allowed_variants' => ['blessing'],
                            'reason'           => '祝福系固有フィールド（通常系には同期しない・保護）',
                        ],
                        'need_point' => [
                            'allowed_variants' => ['blessing'],
                            'reason'           => '祝福系固有フィールド（通常系には同期しない・保護）',
                        ],
                        'blessing_level_value' => [
                            'allowed_variants' => ['blessing'],
                            'reason'           => '祝福系固有フィールド（通常系には同期しない・保護）',
                        ],
                        'min_value' => [
                            'allowed_variants' => ['blessing'],
                            'reason'           => '祝福系固有フィールド（通常系には同期しない・保護）',
                        ],
                        'max_value' => [
                            'allowed_variants' => ['blessing'],
                            'reason'           => '祝福系固有フィールド（通常系には同期しない・保護）',
                        ],
                        'blessing_value' => [
                            'allowed_variants' => ['blessing'],
                            'reason'           => '祝福系固有フィールド（通常系には同期しない・保護）',
                        ],
                        'trait_rate' => [
                            'allowed_variants' => ['normal'],
                            'reason'           => '通常とくせい系固有フィールド（祝福系には同期しない・保護）',
                        ],
                        'add_moji' => [
                            'allowed_targets' => ['miracle_leader'],
                            'reason'          => 'ミラクルリーダー固有フィールド（他箇所から削除せず保護）',
                        ],
                    ],
                ],
                'condition_type_loop' => [
                    'label' => 'とくせい発動条件ループ (condition_type_loop)',
                    'paths' => [
                        'first_trait'       => ['first_trait_loop', 'condition_type_loop'],
                        'second_trait'      => ['second_trait_loop', 'condition_type_loop'],
                        'blessing_trait'    => ['blessing_trait_loop', 'condition_type_loop'],
                        'blessing_ex_trait' => ['blessing_ex_trait_loop', 'condition_type_loop'],
                        'ex_trait'          => ['ex_trait_loop', 'condition_type_loop'],
                        'miracle_leader'    => ['miracle_leader_loop', 'condition_type_loop'],
                    ],
                    'protected_fields' => [],
                ],
            ],
        ],
    ];
}

/**
 * 特定サブフィールドが対象ターゲットに対して保護（同期・書込対象外）されているか判定する。
 *
 * @param array<string, mixed> $family_def グループ定義
 * @param array<string, mixed> $structure_def サブ構造定義
 * @param string $field_name サブフィールド名
 * @param string $target_id ターゲットID
 * @return array{protected: bool, allowed: bool, reason: string}
 */
function koto_acf_bulk_get_field_protection($family_def, $structure_def, $field_name, $target_id)
{
    $rules = $structure_def['protected_fields'] ?? [];
    if (!isset($rules[$field_name])) {
        return ['protected' => false, 'allowed' => true, 'reason' => ''];
    }

    $rule = $rules[$field_name];
    $reason = (string) ($rule['reason'] ?? '構造固有フィールドのため保護');
    $target_variant = (string) ($family_def['targets'][$target_id]['variant'] ?? '');

    if (isset($rule['allowed_targets']) && is_array($rule['allowed_targets'])) {
        $allowed = in_array($target_id, $rule['allowed_targets'], true);
        return ['protected' => true, 'allowed' => $allowed, 'reason' => $reason];
    }

    if (isset($rule['allowed_variants']) && is_array($rule['allowed_variants'])) {
        $allowed = in_array($target_variant, $rule['allowed_variants'], true);
        return ['protected' => true, 'allowed' => $allowed, 'reason' => $reason];
    }

    return ['protected' => true, 'allowed' => false, 'reason' => $reason];
}

/**
 * テーマの acf-json ディレクトリパスを返す。
 *
 * @return string
 */
function koto_acf_bulk_get_json_dir()
{
    if (function_exists('get_stylesheet_directory')) {
        return rtrim(get_stylesheet_directory(), '/\\') . '/acf-json';
    }
    return dirname(__DIR__, 3) . '/acf-json';
}

/**
 * 対象グループ群の acf-json をメモリに1回ずつロードする。
 *
 * @param array<int, string> $group_keys グループキー配列
 * @param string|null $json_dir acf-json ディレクトリ
 * @return array<string, array<string, mixed>>
 */
function koto_acf_bulk_load_groups($group_keys, $json_dir = null)
{
    $dir = $json_dir !== null ? rtrim($json_dir, '/\\') : koto_acf_bulk_get_json_dir();
    $loaded = [];
    foreach (array_values(array_unique($group_keys)) as $g_key) {
        $path = $dir . '/' . $g_key . '.json';
        if (!is_file($path)) {
            continue;
        }
        $raw = file_get_contents($path);
        if ($raw === false) {
            continue;
        }
        $decoded = json_decode($raw, true);
        if (is_array($decoded) && !empty($decoded['key'])) {
            $loaded[$g_key] = $decoded;
        }
    }
    return $loaded;
}

/**
 * 全 acf-json から既存の field_xxxx キー集合を収集する（衝突防止用）。
 *
 * @param array<string, array<string, mixed>>|null $groups ロード済みグループ配列
 * @param string|null $json_dir acf-json ディレクトリ
 * @return array<string, bool>
 */
function koto_acf_bulk_collect_all_keys($groups = null, $json_dir = null)
{
    $used = [];
    $walk = static function ($nodes) use (&$walk, &$used) {
        if (!is_array($nodes)) return;
        foreach ($nodes as $node) {
            if (!is_array($node)) continue;
            if (!empty($node['key']) && is_string($node['key'])) {
                $used[$node['key']] = true;
            }
            if (!empty($node['sub_fields']) && is_array($node['sub_fields'])) {
                $walk($node['sub_fields']);
            }
        }
    };

    if (is_array($groups)) {
        foreach ($groups as $g) {
            if (!empty($g['fields'])) {
                $walk($g['fields']);
            }
        }
    }

    $dir = $json_dir !== null ? rtrim($json_dir, '/\\') : koto_acf_bulk_get_json_dir();
    if (is_dir($dir)) {
        $files = glob($dir . '/group_*.json') ?: [];
        foreach ($files as $file) {
            $g_key = basename($file, '.json');
            if (is_array($groups) && isset($groups[$g_key])) {
                continue;
            }
            $raw = file_get_contents($file);
            if ($raw === false) continue;
            $decoded = json_decode($raw, true);
            if (is_array($decoded) && !empty($decoded['fields'])) {
                $walk($decoded['fields']);
            }
        }
    }

    return $used;
}

/**
 * 既存キーと衝突しない新規 field_xxxx キーを生成する。
 *
 * @param array<string, bool> $used_keys 参照渡しで使用済み集合を更新する
 * @return string
 */
function koto_acf_bulk_generate_unique_key(&$used_keys)
{
    do {
        $candidate = 'field_' . substr(bin2hex(random_bytes(8)), 0, 13);
    } while (isset($used_keys[$candidate]));
    $used_keys[$candidate] = true;
    return $candidate;
}

/**
 * グループ配列内の指定パスにあるコンテナフィールド（repeater/group）への参照を返す。
 *
 * @param array<string, mixed> $group グループ配列（参照渡し）
 * @param array<int, string> $path フィールド名パス
 * @return array<string, mixed>|null 参照、見つからない場合 null
 */
function &koto_acf_bulk_resolve_container_ref(&$group, $path)
{
    $null = null;
    if (empty($group['fields']) || !is_array($group['fields']) || empty($path)) {
        return $null;
    }

    $list =& $group['fields'];
    $last_idx = count($path) - 1;
    foreach ($path as $depth => $segment) {
        $found_idx = null;
        foreach ($list as $idx => $fld) {
            if (is_array($fld) && ($fld['name'] ?? '') === $segment) {
                $found_idx = $idx;
                break;
            }
        }
        if ($found_idx === null) {
            return $null;
        }
        if ($depth === $last_idx) {
            return $list[$found_idx];
        }
        if (!isset($list[$found_idx]['sub_fields']) || !is_array($list[$found_idx]['sub_fields'])) {
            return $null;
        }
        $list =& $list[$found_idx]['sub_fields'];
    }
    return $null;
}

/**
 * コンテナの sub_fields 内の key <-> name マップを作成する。
 *
 * @param array<int, array<string, mixed>> $sub_fields サブフィールド配列
 * @return array{key_to_name: array<string, string>, name_to_key: array<string, string>, name_to_idx: array<string, int>}
 */
function koto_acf_bulk_build_sibling_maps($sub_fields)
{
    $key_to_name = [];
    $name_to_key = [];
    $name_to_idx = [];
    foreach ($sub_fields as $idx => $sf) {
        if (!is_array($sf)) continue;
        $k = (string) ($sf['key'] ?? '');
        $n = (string) ($sf['name'] ?? '');
        if ($k !== '' && $n !== '') {
            $key_to_name[$k] = $n;
            $name_to_key[$n] = $k;
            $name_to_idx[$n] = $idx;
        }
    }
    return [
        'key_to_name' => $key_to_name,
        'name_to_key' => $name_to_key,
        'name_to_idx' => $name_to_idx,
    ];
}

/**
 * conditional_logic を brothers の key -> name で抽象化する。
 *
 * @param mixed $cond_logic ACF conditional_logic 値
 * @param array<string, string> $key_to_name 兄弟 key => name マップ
 * @return array{logic: array<int, array<int, array<string, mixed>>>, unresolved: array<int, string>}
 */
function koto_acf_bulk_abstract_conditional_logic($cond_logic, $key_to_name)
{
    if (!is_array($cond_logic) || empty($cond_logic)) {
        return ['logic' => [], 'unresolved' => []];
    }
    $result = [];
    $unresolved = [];
    foreach ($cond_logic as $or_group) {
        if (!is_array($or_group)) continue;
        $out_group = [];
        foreach ($or_group as $rule) {
            if (!is_array($rule) || empty($rule['field'])) continue;
            $ref_key = (string) $rule['field'];
            if (isset($key_to_name[$ref_key])) {
                $new_rule = $rule;
                $new_rule['field_name'] = $key_to_name[$ref_key];
                unset($new_rule['field']);
                $out_group[] = $new_rule;
            } else {
                $unresolved[] = $ref_key;
            }
        }
        if (!empty($out_group)) {
            $result[] = $out_group;
        }
    }
    return ['logic' => $result, 'unresolved' => array_values(array_unique($unresolved))];
}

/**
 * name ベース抽象 conditional_logic を書き込み先の field_xxxx キーへ解決する。
 *
 * @param array<int, array<int, array<string, mixed>>> $abstract_logic 抽象ルール配列
 * @param array<string, string> $name_to_key 書き込み先兄弟 name => key マップ
 * @return array{logic: array<int, array<int, array<string, mixed>>>|int, missing: array<int, string>}
 */
function koto_acf_bulk_resolve_conditional_logic($abstract_logic, $name_to_key)
{
    if (!is_array($abstract_logic) || empty($abstract_logic)) {
        return ['logic' => 0, 'missing' => []];
    }
    $resolved = [];
    $missing = [];
    foreach ($abstract_logic as $or_group) {
        if (!is_array($or_group)) continue;
        $out_group = [];
        foreach ($or_group as $rule) {
            if (!is_array($rule)) continue;
            $fname = (string) ($rule['field_name'] ?? '');
            if ($fname === '') {
                continue;
            }
            if (!isset($name_to_key[$fname])) {
                $missing[] = $fname;
                continue;
            }
            $out_rule = [
                'field'    => $name_to_key[$fname],
                'operator' => (string) ($rule['operator'] ?? '=='),
            ];
            if (array_key_exists('value', $rule) && !in_array($out_rule['operator'], ['!=empty', '==empty'], true)) {
                $out_rule['value'] = (string) $rule['value'];
            }
            $out_group[] = $out_rule;
        }
        if (!empty($out_group)) {
            $resolved[] = $out_group;
        }
    }
    if (empty($resolved)) {
        return ['logic' => 0, 'missing' => array_values(array_unique($missing))];
    }
    return ['logic' => $resolved, 'missing' => array_values(array_unique($missing))];
}

/**
 * 抽象 conditional_logic が無い（または条件なし）場合に 0 を返すヘルパー。
 *
 * @param mixed $cond_logic 既存 conditional_logic
 * @param array<string, string> $src_key_to_name 元リピーターの key => name
 * @param array<string, string> $dst_name_to_key 先リピーターの name => key
 * @return array{logic: array<int, array<int, array<string, mixed>>>|int, missing: array<int, string>, unresolved: array<int, string>}
 */
function koto_acf_bulk_remap_conditional_logic($cond_logic, $src_key_to_name, $dst_name_to_key)
{
    $abs = koto_acf_bulk_abstract_conditional_logic($cond_logic, $src_key_to_name);
    $res = koto_acf_bulk_resolve_conditional_logic($abs['logic'], $dst_name_to_key);
    return [
        'logic'      => $res['logic'],
        'missing'    => $res['missing'],
        'unresolved' => $abs['unresolved'],
    ];
}

/**
 * サブフィールドをネスト階層ごとディープクローンし、新規 key・parent_repeater・conditional_logic を張り替える。
 *
 * @param array<string, mixed> $src_field コピー元サブフィールド
 * @param string $dst_parent_key 書き込み先コンテナの key
 * @param string $dst_parent_type 書き込み先コンテナの type（'repeater' または 'group'）
 * @param array<string, string> $src_sibling_k2n コピー元コンテナの key => name マップ
 * @param array<string, string> $dst_sibling_n2k 書き込み先コンテナの name => key マップ
 * @param array<string, bool> $used_keys 参照渡しの使用済みキー集合
 * @param array<int, string> $warnings 参照渡しの警告配列
 * @return array<string, mixed>
 */
function koto_acf_bulk_clone_field_deep($src_field, $dst_parent_key, $dst_parent_type, $src_sibling_k2n, $dst_sibling_n2k, &$used_keys, &$warnings)
{
    $clone = $src_field;
    unset($clone['ID'], $clone['parent'], $clone['prefix'], $clone['_name'], $clone['_valid']);

    $new_key = koto_acf_bulk_generate_unique_key($used_keys);
    $clone['key'] = $new_key;

    if ($dst_parent_type === 'repeater') {
        $clone['parent_repeater'] = $dst_parent_key;
    } else {
        unset($clone['parent_repeater']);
    }

    // conditional_logic の張り替え
    if (!empty($src_field['conditional_logic']) && is_array($src_field['conditional_logic'])) {
        $remapped = koto_acf_bulk_remap_conditional_logic($src_field['conditional_logic'], $src_sibling_k2n, $dst_sibling_n2k);
        $clone['conditional_logic'] = $remapped['logic'];
        $fname = (string) ($src_field['name'] ?? $new_key);
        if (!empty($remapped['unresolved'])) {
            $warnings[] = "「{$fname}」の表示条件に同一リピーター外のキー参照があります（" . implode(', ', $remapped['unresolved']) . '）';
        }
        if (!empty($remapped['missing'])) {
            $warnings[] = "「{$fname}」の表示条件で参照先フィールドが書き込み先に未存在のためスキップしました（" . implode(', ', $remapped['missing']) . '）';
        }
    } else {
        $clone['conditional_logic'] = 0;
    }

    // 内部 sub_fields（group / repeater 等）の再帰クローン
    if (!empty($src_field['sub_fields']) && is_array($src_field['sub_fields'])) {
        $child_type = (string) ($src_field['type'] ?? 'group');
        $inner_k2n = [];
        $inner_n2k = [];
        $cloned_subs = [];

        // 第1パス：子キーを先に全採番し、子兄弟の conditional_logic 解決マップを作る
        $temp_map = [];
        foreach ($src_field['sub_fields'] as $idx => $child) {
            if (!is_array($child)) continue;
            $old_ck = (string) ($child['key'] ?? '');
            $cn = (string) ($child['name'] ?? '');
            $new_ck = koto_acf_bulk_generate_unique_key($used_keys);
            $temp_map[$idx] = $new_ck;
            if ($old_ck !== '' && $cn !== '') {
                $inner_k2n[$old_ck] = $cn;
                $inner_n2k[$cn] = $new_ck;
            }
        }

        // 第2パス：再帰クローンし、事前採番したキーを適用
        foreach ($src_field['sub_fields'] as $idx => $child) {
            if (!is_array($child)) continue;
            $child_clone = koto_acf_bulk_clone_field_deep($child, $new_key, $child_type, $inner_k2n, $inner_n2k, $used_keys, $warnings);
            $child_clone['key'] = $temp_map[$idx];
            if (!empty($child['sub_fields']) && is_array($child['sub_fields'])) {
                $child_grand_type = (string) ($child['type'] ?? 'group');
                foreach ($child_clone['sub_fields'] as $gi => $grand) {
                    if ($child_grand_type === 'repeater') {
                        $child_clone['sub_fields'][$gi]['parent_repeater'] = $child_clone['key'];
                    } else {
                        unset($child_clone['sub_fields'][$gi]['parent_repeater']);
                    }
                }
            }
            $cloned_subs[] = $child_clone;
        }
        $clone['sub_fields'] = $cloned_subs;
    }

    return $clone;
}

/**
 * サブフィールドの挿入位置を決定して非破壊で配列へ挿入する。
 *
 * @param array<int, array<string, mixed>> $sub_fields 既存サブフィールド配列
 * @param array<string, mixed> $new_field 挿入するフィールド
 * @param string $mode 'end' | 'start' | 'before' | 'after'
 * @param string $anchor_name アンカーとなる兄弟フィールド名
 * @return array<int, array<string, mixed>>
 */
function koto_acf_bulk_insert_subfield($sub_fields, $new_field, $mode = 'end', $anchor_name = '')
{
    $list = array_values($sub_fields);

    if ($mode === 'start') {
        $insert_idx = 0;
        // 先頭に accordion / tab がある場合はその直後に入れる
        foreach ($list as $idx => $sf) {
            if (is_array($sf) && in_array($sf['type'] ?? '', ['accordion', 'tab'], true) && empty($sf['name'])) {
                $insert_idx = $idx + 1;
                break;
            }
            break;
        }
        array_splice($list, $insert_idx, 0, [$new_field]);
        return $list;
    }

    if (($mode === 'before' || $mode === 'after') && $anchor_name !== '') {
        foreach ($list as $idx => $sf) {
            if (is_array($sf) && ($sf['name'] ?? '') === $anchor_name) {
                $insert_idx = ($mode === 'after') ? $idx + 1 : $idx;
                array_splice($list, $insert_idx, 0, [$new_field]);
                return $list;
            }
        }
    }

    $list[] = $new_field;
    return $list;
}

/**
 * choices 配列を和集合マージする（既存値を失わず新規キーを追加）。
 *
 * @param array<string, string> $base_choices 既存選択肢
 * @param array<string, string> $add_choices 追加選択肢
 * @return array<string, string>
 */
function koto_acf_bulk_merge_choices($base_choices, $add_choices)
{
    $merged = is_array($base_choices) ? $base_choices : [];
    if (is_array($add_choices)) {
        foreach ($add_choices as $val => $label) {
            $k = (string) $val;
            if (!array_key_exists($k, $merged)) {
                $merged[$k] = (string) $label;
            }
        }
    }
    return $merged;
}

/**
 * テキストエリア入力（1行1項目 `value : label` または `value`）を choices 配列へ変換する。
 *
 * @param string $text 入力テキスト
 * @return array<string, string>
 */
function koto_acf_bulk_parse_choices_text($text)
{
    $choices = [];
    $lines = preg_split('/\r\n|\r|\n/', (string) $text) ?: [];
    foreach ($lines as $line) {
        $trimmed = trim($line);
        if ($trimmed === '') continue;
        $pos = strpos($trimmed, ':');
        if ($pos !== false) {
            $val = trim(substr($trimmed, 0, $pos));
            $label = trim(substr($trimmed, $pos + 1));
            if ($val !== '') {
                $choices[$val] = ($label !== '') ? $label : $val;
            }
        } else {
            $choices[$trimmed] = $trimmed;
        }
    }
    return $choices;
}

/**
 * choices 配列を `value : label` 改行テキストへ変換する。
 *
 * @param array<string, string>|null $choices 選択肢配列
 * @return string
 */
function koto_acf_bulk_format_choices_text($choices)
{
    if (!is_array($choices) || empty($choices)) {
        return '';
    }
    $lines = [];
    foreach ($choices as $k => $v) {
        $lines[] = ((string) $k === (string) $v) ? (string) $k : "{$k} : {$v}";
    }
    return implode("\n", $lines);
}

/**
 * 選択したグループ×サブ構造の横断フィールドマトリクスを構築する。
 *
 * @param string $family_id 'skill' | 'trait'
 * @param string $structure_id サブ構造ID
 * @param array<string, array<string, mixed>> $groups ロード済みグループ配列
 * @return array<string, mixed>
 */
function koto_acf_bulk_build_matrix($family_id, $structure_id, $groups)
{
    $families = koto_acf_bulk_get_families();
    if (!isset($families[$family_id]['structures'][$structure_id])) {
        return ['targets' => [], 'fields' => [], 'union_names' => []];
    }

    $family_def = $families[$family_id];
    $structure_def = $family_def['structures'][$structure_id];
    $targets_info = [];
    $field_rows = [];
    $all_names_ordered = [];

    foreach ($structure_def['paths'] as $tid => $path) {
        $g_key = $family_def['targets'][$tid]['group_key'];
        if (!isset($groups[$g_key])) {
            $targets_info[$tid] = [
                'id'        => $tid,
                'label'     => $family_def['targets'][$tid]['label'],
                'variant'   => $family_def['targets'][$tid]['variant'],
                'group_key' => $g_key,
                'found'     => false,
                'fields'    => [],
            ];
            continue;
        }
        $g_copy = $groups[$g_key];
        $container = koto_acf_bulk_resolve_container_ref($g_copy, $path);
        $subs = (is_array($container) && !empty($container['sub_fields']) && is_array($container['sub_fields']))
            ? $container['sub_fields']
            : [];
        $maps = koto_acf_bulk_build_sibling_maps($subs);
        $targets_info[$tid] = [
            'id'           => $tid,
            'label'        => $family_def['targets'][$tid]['label'],
            'variant'      => $family_def['targets'][$tid]['variant'],
            'group_key'    => $g_key,
            'found'        => is_array($container),
            'container_key'=> is_array($container) ? (string) ($container['key'] ?? '') : '',
            'key_to_name'  => $maps['key_to_name'],
            'name_to_key'  => $maps['name_to_key'],
            'sub_count'    => count($subs),
        ];

        $prev_named = '';
        foreach ($subs as $sf) {
            if (!is_array($sf)) continue;
            $fname = (string) ($sf['name'] ?? '');
            if ($fname === '') continue;

            if (!isset($field_rows[$fname])) {
                $all_names_ordered[] = $fname;
                $field_rows[$fname] = [
                    'name'            => $fname,
                    'label'           => (string) ($sf['label'] ?? ''),
                    'type'            => (string) ($sf['type'] ?? ''),
                    'instructions'    => (string) ($sf['instructions'] ?? ''),
                    'default_value'   => $sf['default_value'] ?? '',
                    'present_in'      => [],
                    'missing_in'      => [],
                    'blocked_in'      => [],
                    'protected'       => false,
                    'protect_reason'  => '',
                    'choices_union'   => [],
                    'has_choice_diff' => false,
                    'anchor_by_src'   => [],
                    'sample_cond'     => [],
                    'sample_field'    => $sf,
                ];
            }

            $field_rows[$fname]['present_in'][$tid] = $sf;
            $field_rows[$fname]['anchor_by_src'][$tid] = $prev_named;
            if (!empty($sf['choices']) && is_array($sf['choices'])) {
                $field_rows[$fname]['choices_union'] = koto_acf_bulk_merge_choices(
                    $field_rows[$fname]['choices_union'],
                    $sf['choices']
                );
            }
            if (empty($field_rows[$fname]['sample_cond']) && !empty($sf['conditional_logic']) && is_array($sf['conditional_logic'])) {
                $abs = koto_acf_bulk_abstract_conditional_logic($sf['conditional_logic'], $maps['key_to_name']);
                $field_rows[$fname]['sample_cond'] = $abs['logic'];
            }
            $prev_named = $fname;
        }
    }

    $target_ids = array_keys($structure_def['paths']);
    foreach ($all_names_ordered as $fname) {
        $row =& $field_rows[$fname];
        $choice_snapshots = [];
        foreach ($target_ids as $tid) {
            $prot = koto_acf_bulk_get_field_protection($family_def, $structure_def, $fname, $tid);
            if ($prot['protected']) {
                $row['protected'] = true;
                $row['protect_reason'] = $prot['reason'];
            }
            if (!isset($row['present_in'][$tid])) {
                if ($prot['allowed']) {
                    $row['missing_in'][] = $tid;
                } else {
                    $row['blocked_in'][] = $tid;
                }
            } else {
                $sf_choices = $row['present_in'][$tid]['choices'] ?? null;
                if (is_array($sf_choices)) {
                    $choice_snapshots[$tid] = json_encode($sf_choices, JSON_UNESCAPED_UNICODE);
                }
            }
        }
        if (count(array_unique($choice_snapshots)) > 1) {
            $row['has_choice_diff'] = true;
        }
    }
    unset($row);

    return [
        'family_id'    => $family_id,
        'structure_id' => $structure_id,
        'targets'      => $targets_info,
        'fields'       => $field_rows,
        'union_names'  => $all_names_ordered,
    ];
}

/**
 * 不足フィールドを非破壊で他箇所へ同期する（和集合マージ・保護項目を絶対維持）。
 *
 * @param array<string, array<string, mixed>> $groups ロード済みグループ配列（非破壊コピーを返却）
 * @param string $family_id 'skill' | 'trait'
 * @param string $structure_id サブ構造ID
 * @param array<int, string> $field_names 同期対象のフィールド名一覧
 * @param bool $sync_choices_union true の場合、対象フィールドの choices も全箇所和集合で統一する
 * @param array<string, bool>|null $used_keys_override 単体テスト用使用済みキー集合
 * @return array{groups: array<string, array<string, mixed>>, changed_group_keys: array<int, string>, logs: array<int, string>, warnings: array<int, string>}
 */
function koto_acf_bulk_apply_union_sync($groups, $family_id, $structure_id, $field_names, $sync_choices_union = false, $used_keys_override = null)
{
    $families = koto_acf_bulk_get_families();
    $logs = [];
    $warnings = [];
    $changed_keys = [];

    if (!isset($families[$family_id]['structures'][$structure_id])) {
        return ['groups' => $groups, 'changed_group_keys' => [], 'logs' => [], 'warnings' => ['無効なグループまたはサブ構造です。']];
    }

    $family_def = $families[$family_id];
    $structure_def = $family_def['structures'][$structure_id];
    $matrix = koto_acf_bulk_build_matrix($family_id, $structure_id, $groups);
    $used_keys = is_array($used_keys_override) ? $used_keys_override : koto_acf_bulk_collect_all_keys($groups);

    foreach (array_values(array_unique($field_names)) as $fname) {
        if (!isset($matrix['fields'][$fname])) {
            continue;
        }
        $row = $matrix['fields'][$fname];
        $present_tids = array_keys($row['present_in']);
        if (empty($present_tids)) {
            continue;
        }
        $src_tid = $present_tids[0];
        $src_field = $row['present_in'][$src_tid];
        $src_g_key = $family_def['targets'][$src_tid]['group_key'];
        $src_anchor = (string) ($row['anchor_by_src'][$src_tid] ?? '');
        $src_k2n = $matrix['targets'][$src_tid]['key_to_name'] ?? [];

        // 1. 不足箇所への非破壊追加
        foreach ($row['missing_in'] as $dst_tid) {
            $prot = koto_acf_bulk_get_field_protection($family_def, $structure_def, $fname, $dst_tid);
            if (!$prot['allowed']) {
                $warnings[] = "[保護スキップ] {$family_def['targets'][$dst_tid]['label']}: 「{$fname}」は {$prot['reason']}";
                continue;
            }
            $dst_g_key = $family_def['targets'][$dst_tid]['group_key'];
            $dst_path = $structure_def['paths'][$dst_tid];
            $dst_container =& koto_acf_bulk_resolve_container_ref($groups[$dst_g_key], $dst_path);
            if (!is_array($dst_container) || !isset($dst_container['sub_fields']) || !is_array($dst_container['sub_fields'])) {
                $warnings[] = "[スキップ] {$family_def['targets'][$dst_tid]['label']} のコンテナ解決に失敗しました。";
                continue;
            }

            $dst_maps = koto_acf_bulk_build_sibling_maps($dst_container['sub_fields']);
            if (isset($dst_maps['name_to_idx'][$fname])) {
                continue;
            }

            $dst_parent_key = (string) ($dst_container['key'] ?? '');
            $dst_parent_type = (string) ($dst_container['type'] ?? 'repeater');
            $clone = koto_acf_bulk_clone_field_deep(
                $src_field,
                $dst_parent_key,
                $dst_parent_type,
                $src_k2n,
                $dst_maps['name_to_key'],
                $used_keys,
                $warnings
            );

            $insert_mode = ($src_anchor !== '') ? 'after' : 'end';
            $dst_container['sub_fields'] = koto_acf_bulk_insert_subfield(
                $dst_container['sub_fields'],
                $clone,
                $insert_mode,
                $src_anchor
            );
            unset($dst_container);

            $changed_keys[$dst_g_key] = true;
            $pos_label = ($src_anchor !== '') ? "「{$src_anchor}」の直後" : '末尾';
            $logs[] = "[追加] {$family_def['targets'][$dst_tid]['label']} ← 「{$fname}」（元: {$family_def['targets'][$src_tid]['label']} / 位置: {$pos_label} / 新キー: {$clone['key']}）";
        }

        // 2. choices の和集合統一（任意・非破壊）
        if ($sync_choices_union && !empty($row['choices_union']) && $row['has_choice_diff']) {
            foreach ($present_tids as $tid) {
                $g_key = $family_def['targets'][$tid]['group_key'];
                $path = $structure_def['paths'][$tid];
                $container =& koto_acf_bulk_resolve_container_ref($groups[$g_key], $path);
                if (!is_array($container) || empty($container['sub_fields'])) {
                    continue;
                }
                foreach ($container['sub_fields'] as $idx => $sf) {
                    if (is_array($sf) && ($sf['name'] ?? '') === $fname) {
                        $old_choices = is_array($sf['choices'] ?? null) ? $sf['choices'] : [];
                        $new_choices = koto_acf_bulk_merge_choices($old_choices, $row['choices_union']);
                        if ($new_choices !== $old_choices) {
                            $added = array_diff_key($new_choices, $old_choices);
                            $container['sub_fields'][$idx]['choices'] = $new_choices;
                            $changed_keys[$g_key] = true;
                            $logs[] = "[選択肢マージ] {$family_def['targets'][$tid]['label']}「{$fname}」へ追加: " . implode(', ', array_keys($added));
                        }
                        break;
                    }
                }
                unset($container);
            }
        }
    }

    return [
        'groups'             => $groups,
        'changed_group_keys' => array_keys($changed_keys),
        'logs'               => $logs,
        'warnings'           => $warnings,
    ];
}

/**
 * 新規サブフィールドを複数ターゲットへ非破壊一括追加する。
 *
 * @param array<string, array<string, mixed>> $groups ロード済みグループ配列
 * @param string $family_id 'skill' | 'trait'
 * @param string $structure_id サブ構造ID
 * @param array<int, string> $target_ids 書き込み先ターゲットID配列
 * @param array<string, mixed> $spec 新規フィールド定義仕様
 * @param array<string, bool>|null $used_keys_override 単体テスト用使用済みキー集合
 * @return array{groups: array<string, array<string, mixed>>, changed_group_keys: array<int, string>, logs: array<int, string>, warnings: array<int, string>}
 */
function koto_acf_bulk_apply_add_field($groups, $family_id, $structure_id, $target_ids, $spec, $used_keys_override = null)
{
    $families = koto_acf_bulk_get_families();
    $logs = [];
    $warnings = [];
    $changed_keys = [];

    $fname = trim((string) ($spec['name'] ?? ''));
    $label = trim((string) ($spec['label'] ?? ''));
    $type = trim((string) ($spec['type'] ?? 'text'));
    $allowed_types = ['text', 'number', 'textarea', 'select', 'checkbox', 'radio', 'true_false', 'taxonomy'];

    if ($fname === '' || !preg_match('/^[a-zA-Z_][a-zA-Z0-9_]*$/', $fname)) {
        return ['groups' => $groups, 'changed_group_keys' => [], 'logs' => [], 'warnings' => ['フィールド名（name）は半角英数字とアンダースコアで指定してください。']];
    }
    if ($label === '') {
        return ['groups' => $groups, 'changed_group_keys' => [], 'logs' => [], 'warnings' => ['ラベル（label）を入力してください。']];
    }
    if (!in_array($type, $allowed_types, true)) {
        return ['groups' => $groups, 'changed_group_keys' => [], 'logs' => [], 'warnings' => ['サポートされていないフィールド型です。']];
    }
    if (!isset($families[$family_id]['structures'][$structure_id])) {
        return ['groups' => $groups, 'changed_group_keys' => [], 'logs' => [], 'warnings' => ['無効なグループまたはサブ構造です。']];
    }

    $family_def = $families[$family_id];
    $structure_def = $family_def['structures'][$structure_id];
    $used_keys = is_array($used_keys_override) ? $used_keys_override : koto_acf_bulk_collect_all_keys($groups);

    $insert_mode = (string) ($spec['insert_mode'] ?? 'end');
    $anchor_name = (string) ($spec['anchor_name'] ?? '');
    $abstract_cond = is_array($spec['conditional_logic'] ?? null) ? $spec['conditional_logic'] : [];

    foreach (array_values(array_unique($target_ids)) as $tid) {
        if (!isset($structure_def['paths'][$tid])) {
            continue;
        }
        $prot = koto_acf_bulk_get_field_protection($family_def, $structure_def, $fname, $tid);
        if (!$prot['allowed']) {
            $warnings[] = "[保護スキップ] {$family_def['targets'][$tid]['label']}: 「{$fname}」は {$prot['reason']}";
            continue;
        }

        $g_key = $family_def['targets'][$tid]['group_key'];
        if (!isset($groups[$g_key])) {
            $warnings[] = "[スキップ] {$family_def['targets'][$tid]['label']} のJSONが読み込まれていません。";
            continue;
        }
        $container =& koto_acf_bulk_resolve_container_ref($groups[$g_key], $structure_def['paths'][$tid]);
        if (!is_array($container) || !isset($container['sub_fields']) || !is_array($container['sub_fields'])) {
            $warnings[] = "[スキップ] {$family_def['targets'][$tid]['label']} のコンテナ解決に失敗しました。";
            continue;
        }

        $maps = koto_acf_bulk_build_sibling_maps($container['sub_fields']);
        if (isset($maps['name_to_idx'][$fname])) {
            $warnings[] = "[既存スキップ] {$family_def['targets'][$tid]['label']} には既に「{$fname}」が存在するためスキップしました。";
            unset($container);
            continue;
        }

        $new_key = koto_acf_bulk_generate_unique_key($used_keys);
        $resolved_cond = koto_acf_bulk_resolve_conditional_logic($abstract_cond, $maps['name_to_key']);
        if (!empty($resolved_cond['missing'])) {
            $warnings[] = "[条件注意] {$family_def['targets'][$tid]['label']}「{$fname}」: 参照先フィールドが見つからないため該当条件をスキップ（" . implode(', ', $resolved_cond['missing']) . '）';
        }

        $field = [
            'key'               => $new_key,
            'label'             => $label,
            'name'              => $fname,
            'aria-label'        => '',
            'type'              => $type,
            'instructions'      => (string) ($spec['instructions'] ?? ''),
            'required'          => 0,
            'conditional_logic' => $resolved_cond['logic'],
            'wrapper'           => ['width' => '', 'class' => '', 'id' => ''],
            'default_value'     => $spec['default_value'] ?? '',
            'allow_in_bindings' => 0,
        ];

        if (($container['type'] ?? 'repeater') === 'repeater') {
            $field['parent_repeater'] = (string) ($container['key'] ?? '');
        }

        if ($type === 'text') {
            $field['maxlength'] = '';
            $field['placeholder'] = '';
            $field['prepend'] = '';
            $field['append'] = '';
        } elseif ($type === 'number') {
            $field['min'] = '';
            $field['max'] = '';
            $field['placeholder'] = '';
            $field['step'] = '';
            $field['prepend'] = '';
            $field['append'] = '';
        } elseif ($type === 'textarea') {
            $field['maxlength'] = '';
            $field['rows'] = '';
            $field['placeholder'] = '';
            $field['new_lines'] = '';
        } elseif (in_array($type, ['select', 'checkbox', 'radio'], true)) {
            $field['choices'] = is_array($spec['choices'] ?? null) ? $spec['choices'] : [];
            $field['return_format'] = (string) ($spec['return_format'] ?? 'value');
            if ($type === 'select') {
                $field['multiple'] = !empty($spec['multiple']) ? 1 : 0;
                $field['allow_null'] = 0;
                $field['ui'] = 0;
                $field['ajax'] = 0;
                $field['placeholder'] = '';
            } elseif ($type === 'checkbox') {
                $field['allow_custom'] = 0;
                $field['save_custom'] = 0;
                $field['layout'] = 'vertical';
                $field['toggle'] = 0;
                $field['default_value'] = [];
            } elseif ($type === 'radio') {
                $field['allow_null'] = 0;
                $field['other_choice'] = 0;
                $field['save_other_choice'] = 0;
                $field['layout'] = 'vertical';
            }
        } elseif ($type === 'true_false') {
            $field['message'] = '';
            $field['default_value'] = !empty($spec['default_value']) ? 1 : 0;
            $field['ui'] = 0;
            $field['ui_on_text'] = '';
            $field['ui_off_text'] = '';
        } elseif ($type === 'taxonomy') {
            $field['taxonomy'] = (string) ($spec['taxonomy'] ?? 'attribute');
            $field['field_type'] = (string) ($spec['field_type'] ?? 'checkbox');
            $field['add_term'] = 0;
            $field['save_terms'] = 0;
            $field['load_terms'] = 0;
            $field['return_format'] = (string) ($spec['return_format'] ?? 'object');
            $field['multiple'] = !empty($spec['multiple']) ? 1 : 0;
            $field['allow_null'] = 0;
            $field['bidirectional'] = 0;
        }

        $container['sub_fields'] = koto_acf_bulk_insert_subfield(
            $container['sub_fields'],
            $field,
            $insert_mode,
            $anchor_name
        );
        unset($container);

        $changed_keys[$g_key] = true;
        $logs[] = "[新規追加] {$family_def['targets'][$tid]['label']} ← 「{$fname}」（{$label} / {$type} / キー: {$new_key}）";
    }

    return [
        'groups'             => $groups,
        'changed_group_keys' => array_keys($changed_keys),
        'logs'               => $logs,
        'warnings'           => $warnings,
    ];
}

/**
 * 既存サブフィールドの指定プロパティのみを複数ターゲットへ一括更新する（非破壊）。
 *
 * @param array<string, array<string, mixed>> $groups ロード済みグループ配列
 * @param string $family_id 'skill' | 'trait'
 * @param string $structure_id サブ構造ID
 * @param array<int, string> $target_ids 書き込み先ターゲットID配列
 * @param string $field_name 更新対象サブフィールド名
 * @param array<string, mixed> $updates 更新内容（update_label, label, update_instructions, instructions, update_choices, choices_mode, choices, update_cond, conditional_logic）
 * @return array{groups: array<string, array<string, mixed>>, changed_group_keys: array<int, string>, logs: array<int, string>, warnings: array<int, string>}
 */
function koto_acf_bulk_apply_update_field($groups, $family_id, $structure_id, $target_ids, $field_name, $updates)
{
    $families = koto_acf_bulk_get_families();
    $logs = [];
    $warnings = [];
    $changed_keys = [];

    if ($field_name === '' || !isset($families[$family_id]['structures'][$structure_id])) {
        return ['groups' => $groups, 'changed_group_keys' => [], 'logs' => [], 'warnings' => ['更新対象フィールドまたは構造が無効です。']];
    }

    $family_def = $families[$family_id];
    $structure_def = $family_def['structures'][$structure_id];

    // choices 非破壊マージ用に、全箇所の既存選択肢和集合も事前に作る
    $matrix = koto_acf_bulk_build_matrix($family_id, $structure_id, $groups);
    $all_existing_choices = $matrix['fields'][$field_name]['choices_union'] ?? [];

    foreach (array_values(array_unique($target_ids)) as $tid) {
        if (!isset($structure_def['paths'][$tid])) {
            continue;
        }
        $prot = koto_acf_bulk_get_field_protection($family_def, $structure_def, $field_name, $tid);
        if (!$prot['allowed']) {
            $warnings[] = "[保護スキップ] {$family_def['targets'][$tid]['label']}: 「{$field_name}」は {$prot['reason']}";
            continue;
        }

        $g_key = $family_def['targets'][$tid]['group_key'];
        if (!isset($groups[$g_key])) {
            continue;
        }
        $container =& koto_acf_bulk_resolve_container_ref($groups[$g_key], $structure_def['paths'][$tid]);
        if (!is_array($container) || empty($container['sub_fields'])) {
            continue;
        }

        $maps = koto_acf_bulk_build_sibling_maps($container['sub_fields']);
        if (!isset($maps['name_to_idx'][$field_name])) {
            $warnings[] = "[未定義スキップ] {$family_def['targets'][$tid]['label']} に「{$field_name}」が存在しません。先に不足フィールド同期または新規追加を行ってください。";
            unset($container);
            continue;
        }

        $idx = $maps['name_to_idx'][$field_name];
        $cur = $container['sub_fields'][$idx];
        $diff_notes = [];

        if (!empty($updates['update_label']) && isset($updates['label'])) {
            $new_label = (string) $updates['label'];
            if (($cur['label'] ?? '') !== $new_label) {
                $cur['label'] = $new_label;
                $diff_notes[] = "ラベル→{$new_label}";
            }
        }

        if (!empty($updates['update_instructions']) && array_key_exists('instructions', $updates)) {
            $new_inst = (string) $updates['instructions'];
            if (($cur['instructions'] ?? '') !== $new_inst) {
                $cur['instructions'] = $new_inst;
                $diff_notes[] = '説明文更新';
            }
        }

        if (!empty($updates['update_choices']) && is_array($updates['choices'] ?? null)) {
            $mode = (string) ($updates['choices_mode'] ?? 'merge');
            $old_choices = is_array($cur['choices'] ?? null) ? $cur['choices'] : [];
            if ($mode === 'replace') {
                $new_choices = $updates['choices'];
            } else {
                // 非破壊マージ（全箇所既存和集合＋入力値）
                $new_choices = koto_acf_bulk_merge_choices($old_choices, $all_existing_choices);
                $new_choices = koto_acf_bulk_merge_choices($new_choices, $updates['choices']);
            }
            if ($new_choices !== $old_choices) {
                $cur['choices'] = $new_choices;
                $diff_notes[] = ($mode === 'replace') ? '選択肢置換' : '選択肢マージ';
            }
        }

        if (!empty($updates['update_cond'])) {
            $abstract_cond = is_array($updates['conditional_logic'] ?? null) ? $updates['conditional_logic'] : [];
            $resolved = koto_acf_bulk_resolve_conditional_logic($abstract_cond, $maps['name_to_key']);
            if (!empty($resolved['missing'])) {
                $warnings[] = "[条件注意] {$family_def['targets'][$tid]['label']}「{$field_name}」: 参照先フィールドが見つからないため該当条件をスキップ（" . implode(', ', $resolved['missing']) . '）';
            }
            if (($cur['conditional_logic'] ?? 0) !== $resolved['logic']) {
                $cur['conditional_logic'] = $resolved['logic'];
                $diff_notes[] = '表示条件更新';
            }
        }

        if (!empty($diff_notes)) {
            $container['sub_fields'][$idx] = $cur;
            $changed_keys[$g_key] = true;
            $logs[] = "[更新] {$family_def['targets'][$tid]['label']}「{$field_name}」: " . implode(' / ', $diff_notes);
        } else {
            $logs[] = "[変更なし] {$family_def['targets'][$tid]['label']}「{$field_name}」";
        }
        unset($container);
    }

    return [
        'groups'             => $groups,
        'changed_group_keys' => array_keys($changed_keys),
        'logs'               => $logs,
        'warnings'           => $warnings,
    ];
}

/**
 * HP依存攻撃 最小倍率フィールド（waza_value_min / waza_value_last_min）一括セットアップの純粋変換関数。
 *
 * @param array<string, array<string, mixed>> $groups ロード済みグループ配列
 * @param array<string, bool>|null $used_keys_override 単体テスト用使用済みキー集合
 * @return array{groups: array<string, array<string, mixed>>, changed_group_keys: array<int, string>, logs: array<int, string>, warnings: array<int, string>}
 */
function koto_acf_bulk_apply_hp_attack_preset_to_groups($groups, $used_keys_override = null)
{
    $all_logs = [];
    $all_warnings = [];
    $changed = [];
    $targets = ['waza', 'sugo', 'koto'];
    $used_keys = is_array($used_keys_override) ? $used_keys_override : koto_acf_bulk_collect_all_keys($groups);

    // 1. waza_value_min を waza_value の直前へ追加
    $res1 = koto_acf_bulk_apply_add_field($groups, 'skill', 'sugo_detail_loop', $targets, [
        'name'          => 'waza_value_min',
        'label'         => '最小倍率（HP依存）',
        'type'          => 'text',
        'instructions'  => '残りHPが多い/少ないほど威力が上昇する攻撃の最小倍率を入力（最大倍率は「数値・倍率」に入力）',
        'default_value' => '',
        'insert_mode'   => 'before',
        'anchor_name'   => 'waza_value',
        'conditional_logic' => [
            [['field_name' => 'attack_type', 'operator' => '==', 'value' => 'hp_up']],
            [['field_name' => 'attack_type', 'operator' => '==', 'value' => 'hp_down']],
        ],
    ], $used_keys);
    $groups = $res1['groups'];
    $all_logs = array_merge($all_logs, $res1['logs']);
    $all_warnings = array_merge($all_warnings, $res1['warnings']);
    foreach ($res1['changed_group_keys'] as $ck) $changed[$ck] = true;

    // 2. waza_value_last_min を waza_value_last の直前へ追加
    $used_keys = koto_acf_bulk_collect_all_keys($groups);
    $res2 = koto_acf_bulk_apply_add_field($groups, 'skill', 'sugo_detail_loop', $targets, [
        'name'          => 'waza_value_last_min',
        'label'         => '最終段の最小倍率（HP依存）',
        'type'          => 'text',
        'instructions'  => 'HP依存の連続攻撃で、最終段の最小倍率が通常段と異なる場合のみ入力（最大最終段は「最終段の倍率」に入力）',
        'default_value' => '',
        'insert_mode'   => 'before',
        'anchor_name'   => 'waza_value_last',
        'conditional_logic' => [
            [
                ['field_name' => 'attack_type', 'operator' => '==', 'value' => 'hp_up'],
                ['field_name' => 'hit_count', 'operator' => '>', 'value' => '1'],
            ],
            [
                ['field_name' => 'attack_type', 'operator' => '==', 'value' => 'hp_down'],
                ['field_name' => 'hit_count', 'operator' => '>', 'value' => '1'],
            ],
        ],
    ], $used_keys);
    $groups = $res2['groups'];
    $all_logs = array_merge($all_logs, $res2['logs']);
    $all_warnings = array_merge($all_warnings, $res2['warnings']);
    foreach ($res2['changed_group_keys'] as $ck) $changed[$ck] = true;

    // 3. 既存 waza_value の説明文を最大倍率基準へ統一
    $res3 = koto_acf_bulk_apply_update_field($groups, 'skill', 'sugo_detail_loop', $targets, 'waza_value', [
        'update_instructions' => true,
        'instructions'        => "■ 例 \r\n・3バフ/デバフ → 3 \r\n・500%の攻撃/回復 → 500 \r\n・収束攻撃 → 敵が1体の時の値 ※不明な場合は空欄でOK\r\n・連続攻撃 → 一回の攻撃の倍率\r\n・HP依存攻撃 → 最大倍率（最小倍率は「最小倍率（HP依存）」に入力）",
    ]);
    $groups = $res3['groups'];
    $all_logs = array_merge($all_logs, $res3['logs']);
    $all_warnings = array_merge($all_warnings, $res3['warnings']);
    foreach ($res3['changed_group_keys'] as $ck) $changed[$ck] = true;

    // 4. 既存 waza_value_last の conditional_logic を hit_count > 1 のみに統一＆説明文更新
    $res4 = koto_acf_bulk_apply_update_field($groups, 'skill', 'sugo_detail_loop', $targets, 'waza_value_last', [
        'update_instructions' => true,
        'instructions'        => "最終段の倍率が異なる場合のみ入力\r\n＊最終段まで等倍率の場合空欄\r\n＊HP依存の連続攻撃の場合は最終段の最大倍率（最小倍率は「最終段の最小倍率（HP依存）」に入力）",
        'update_cond'         => true,
        'conditional_logic'   => [
            [['field_name' => 'hit_count', 'operator' => '>', 'value' => '1']],
        ],
    ]);
    $groups = $res4['groups'];
    $all_logs = array_merge($all_logs, $res4['logs']);
    $all_warnings = array_merge($all_warnings, $res4['warnings']);
    foreach ($res4['changed_group_keys'] as $ck) $changed[$ck] = true;

    return [
        'groups'             => $groups,
        'changed_group_keys' => array_keys($changed),
        'logs'               => $all_logs,
        'warnings'           => $all_warnings,
    ];
}

/**
 * 変更前 acf-json を uploads/koto-acf-backups/YYYYMMDD-HHMMSS/ へバックアップ保存する。
 * （acf-json/ 内へ置くと ACF Local JSON ローダーが重複読込するため厳禁）
 *
 * @param array<int, string> $group_keys バックアップ対象グループキー
 * @return array{ok: bool, dir: string, files: array<int, string>, error: string}
 */
function koto_acf_bulk_backup_json_files($group_keys)
{
    if (!function_exists('wp_upload_dir')) {
        return ['ok' => false, 'dir' => '', 'files' => [], 'error' => 'wp_upload_dir() が利用できません。'];
    }
    $uploads = wp_upload_dir();
    $base_dir = rtrim((string) ($uploads['basedir'] ?? ''), '/\\') . '/koto-acf-backups';
    $stamp = gmdate('Ymd-His');
    $backup_dir = $base_dir . '/' . $stamp;

    if (!wp_mkdir_p($backup_dir)) {
        return ['ok' => false, 'dir' => $backup_dir, 'files' => [], 'error' => 'バックアップディレクトリの作成に失敗しました。'];
    }

    // 直アクセス遮断ファイルを自動配置
    if (!file_exists($base_dir . '/.htaccess')) {
        @file_put_contents($base_dir . '/.htaccess', "Order deny,allow\nDeny from all\n");
    }
    if (!file_exists($base_dir . '/index.php')) {
        @file_put_contents($base_dir . '/index.php', "<?php\n// Silence is golden.\n");
    }
    if (!file_exists($backup_dir . '/index.php')) {
        @file_put_contents($backup_dir . '/index.php', "<?php\n// Silence is golden.\n");
    }

    $json_dir = koto_acf_bulk_get_json_dir();
    $copied = [];
    foreach (array_values(array_unique($group_keys)) as $g_key) {
        $src = $json_dir . '/' . $g_key . '.json';
        if (!is_file($src)) continue;
        $dst = $backup_dir . '/' . $g_key . '.json';
        if (@copy($src, $dst)) {
            $copied[] = $dst;
        } else {
            return ['ok' => false, 'dir' => $backup_dir, 'files' => $copied, 'error' => "{$g_key}.json のバックアップに失敗しました。"];
        }
    }

    return ['ok' => true, 'dir' => $backup_dir, 'files' => $copied, 'error' => ''];
}

/**
 * 変更されたグループ群をバックアップのうえ DB（acf-field-group / acf-field）と acf-json の双方に反映する。
 *
 * @param array<string, array<string, mixed>> $groups 更新済みグループ配列
 * @param array<int, string> $changed_group_keys 変更があったグループキー一覧
 * @return array{ok: bool, backup_dir: string, saved: array<int, string>, errors: array<int, string>}
 */
function koto_acf_bulk_save_groups_to_db_and_json($groups, $changed_group_keys)
{
    $changed_group_keys = array_values(array_unique($changed_group_keys));
    if (empty($changed_group_keys)) {
        return ['ok' => true, 'backup_dir' => '', 'saved' => [], 'errors' => []];
    }

    if (!function_exists('acf_import_field_group') || !function_exists('acf_disable_filters') || !function_exists('acf_enable_filters')) {
        return ['ok' => false, 'backup_dir' => '', 'saved' => [], 'errors' => ['ACF PRO API が利用できません。']];
    }

    // 大規模フィールドグループ（数百acf-field）のDB同期時のタイムアウトを防止
    if (function_exists('set_time_limit')) {
        @set_time_limit(0);
    }

    $backup = koto_acf_bulk_backup_json_files($changed_group_keys);
    if (!$backup['ok']) {
        return ['ok' => false, 'backup_dir' => $backup['dir'], 'saved' => [], 'errors' => [$backup['error']]];
    }

    $saved = [];
    $errors = [];
    $now = time();

    foreach ($changed_group_keys as $g_key) {
        if (!isset($groups[$g_key])) {
            continue;
        }
        $group_data = $groups[$g_key];

        // Local JSON フィルタを一時無効化し、DB上の既存 ID を確実に解決して二重作成を防止する
        $filters = acf_disable_filters();
        $db_group = function_exists('acf_get_field_group') ? acf_get_field_group($g_key) : null;
        $db_id = 0;
        if (is_array($db_group) && !empty($db_group['ID'])) {
            $db_id = (int) $db_group['ID'];
        } else {
            $found = get_posts([
                'post_type'      => 'acf-field-group',
                'name'           => $g_key,
                'posts_per_page' => 1,
                'post_status'    => 'any',
                'fields'         => 'ids',
            ]);
            if (!empty($found[0])) {
                $db_id = (int) $found[0];
            }
        }
        acf_enable_filters($filters);

        if ($db_id > 0) {
            $group_data['ID'] = $db_id;
        } else {
            unset($group_data['ID']);
        }
        $group_data['modified'] = $now;

        $imported = acf_import_field_group($group_data);
        if (!is_array($imported) || empty($imported['key'])) {
            $errors[] = "{$g_key} の DB インポートに失敗しました。";
            continue;
        }

        // acf_import_field_group 内では Local JSON が自動書き出しされないため明示的に同期出力する
        $json_ok = false;
        if (function_exists('acf_write_json_field_group')) {
            $export_group = $imported;
            if (function_exists('acf_get_fields')) {
                $f_state = acf_disable_filters();
                $export_group['fields'] = acf_get_fields($imported);
                acf_enable_filters($f_state);
            }
            $export_group['modified'] = $now;
            $json_ok = (bool) acf_write_json_field_group($export_group);
        }

        if (!$json_ok) {
            $fallback_data = $group_data;
            unset($fallback_data['ID']);
            $fallback_data['modified'] = $now;
            $json_path = koto_acf_bulk_get_json_dir() . '/' . $g_key . '.json';
            $encoded = function_exists('acf_json_encode')
                ? acf_json_encode($fallback_data)
                : json_encode($fallback_data, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
            if ($encoded !== false && file_put_contents($json_path, $encoded) !== false) {
                $json_ok = true;
            }
        }

        if (!$json_ok) {
            $errors[] = "{$g_key} は DB 更新済みですが acf-json 書き出しに失敗しました。";
        } else {
            $saved[] = $g_key;
        }
    }

    return [
        'ok'         => empty($errors),
        'backup_dir' => $backup['dir'],
        'saved'      => $saved,
        'errors'     => $errors,
    ];
}

// =================================================================
// ACF標準UI（ネイティブフィールドグループエディタ）統合エンジン
// =================================================================

/**
 * グループごとのデフォルト表示ベース箇所IDを返す。
 *
 * @param string $family_id 'skill' | 'trait'
 * @return string
 */
function koto_acf_bulk_get_default_base_target($family_id)
{
    if ($family_id === 'skill') {
        return 'sugo';
    }
    if ($family_id === 'trait') {
        return 'first_trait';
    }
    $families = koto_acf_bulk_get_families();
    if (!empty($families[$family_id]['targets'])) {
        return (string) array_key_first($families[$family_id]['targets']);
    }
    return '';
}

/**
 * acf-json 由来のサブフィールド配列を ACF 標準UI（acf-field-group/fields.php）向けに再帰準備する。
 *
 * 注意: acf_validate_field() は ID を int キャストするため、ID = key の設定は必ずその後に行う。
 *
 * @param array<int, array<string, mixed>> $sub_fields サブフィールド配列
 * @param int|string $parent_id 親フィールドID（トップレベルは 0）
 * @return array<int, array<string, mixed>>
 */
function koto_acf_bulk_prepare_fields_for_native_editor($sub_fields, $parent_id = 0)
{
    $prepared = [];
    if (!is_array($sub_fields)) {
        return $prepared;
    }

    foreach (array_values($sub_fields) as $idx => $sf) {
        if (!is_array($sf)) {
            continue;
        }
        $key = (string) ($sf['key'] ?? '');
        $orig_subs = (isset($sf['sub_fields']) && is_array($sf['sub_fields'])) ? $sf['sub_fields'] : null;

        if (function_exists('acf_validate_field')) {
            $sf = acf_validate_field($sf);
        }

        if ($key !== '') {
            $sf['key'] = $key;
            $sf['ID'] = $key;
        }
        $sf['parent'] = $parent_id;
        $sf['menu_order'] = $idx;

        if ($orig_subs !== null) {
            $sf['sub_fields'] = koto_acf_bulk_prepare_fields_for_native_editor($orig_subs, $sf['ID']);
        }

        $prepared[] = $sf;
    }

    return $prepared;
}

/**
 * conditional_logic 生配列を ACF 保存形式（0-indexed OR×AND 配列、空なら 0）へ整形する。
 *
 * @param mixed $raw_cond 生の conditional_logic 値
 * @return array<int, array<int, array<string, string>>>|int
 */
function koto_acf_bulk_clean_conditional_logic($raw_cond)
{
    if (!is_array($raw_cond) || empty($raw_cond)) {
        return 0;
    }

    $groups = [];
    foreach ($raw_cond as $or_group) {
        if (!is_array($or_group)) {
            continue;
        }
        $rules = [];
        foreach ($or_group as $rule) {
            if (!is_array($rule)) {
                continue;
            }
            $ref_field = (string) ($rule['field'] ?? '');
            $op = (string) ($rule['operator'] ?? '');
            if ($ref_field === '' || $op === '') {
                continue;
            }
            $clean_rule = [
                'field'    => $ref_field,
                'operator' => $op,
            ];
            if (!in_array($op, ['!=empty', '==empty'], true)) {
                $clean_rule['value'] = (string) ($rule['value'] ?? '');
            }
            $rules[] = $clean_rule;
        }
        if (!empty($rules)) {
            $groups[] = $rules;
        }
    }

    return empty($groups) ? 0 : $groups;
}

/**
 * ACF 標準UI から POST された生フィールド1件を ACF 標準パイプラインで正規化する（DBには書かない）。
 *
 * @param array<string, mixed> $raw_field unslash 済みの生フィールド配列
 * @return array{field: array<string, mixed>, orig_key: string, orig_parent: string, menu_order: int, save: string}
 */
function koto_acf_bulk_normalize_native_field($raw_field)
{
    $orig_key = (string) ($raw_field['key'] ?? '');
    $orig_parent = (string) ($raw_field['parent'] ?? '0');
    $menu_order = isset($raw_field['menu_order']) ? (int) $raw_field['menu_order'] : 0;
    $save = (string) ($raw_field['save'] ?? '');

    $field = $raw_field;
    unset($field['save']);

    $field['conditional_logic'] = koto_acf_bulk_clean_conditional_logic($field['conditional_logic'] ?? 0);

    if (function_exists('acf_validate_field') && function_exists('acf_parse_types') && function_exists('apply_filters')) {
        $field = acf_validate_field($field);
        $field = acf_parse_types($field);
        $field['conditional_logic'] = koto_acf_bulk_clean_conditional_logic($field['conditional_logic'] ?? 0);
        // 注: repeater / group の update_field フィルタは sub_fields を unset するため後段で復元する
        $field = apply_filters('acf/update_field', $field);
    } else {
        // スタンドアロンテスト環境用フォールバック
        $ftype = (string) ($field['type'] ?? 'text');
        if (in_array($ftype, ['select', 'checkbox', 'radio', 'button_group'], true)) {
            if (isset($field['choices']) && is_string($field['choices'])) {
                $field['choices'] = koto_acf_bulk_parse_choices_text($field['choices']);
            }
            if ($ftype === 'checkbox' && isset($field['default_value']) && is_string($field['default_value'])) {
                $parsed_def = koto_acf_bulk_parse_choices_text($field['default_value']);
                $field['default_value'] = array_values(array_keys($parsed_def));
            }
        }
        $int_keys = [
            'required', 'multiple', 'allow_null', 'ui', 'ajax',
            'allow_custom', 'save_custom', 'toggle', 'other_choice',
            'save_other_choice', 'add_term', 'save_terms', 'load_terms',
            'bidirectional', 'allow_in_bindings', 'open', 'multi_expand',
            'endpoint',
        ];
        foreach ($int_keys as $ik) {
            if (array_key_exists($ik, $field)) {
                $field[$ik] = (int) $field[$ik];
            }
        }
    }

    // 実行時一時キーを除去
    unset(
        $field['ID'],
        $field['parent'],
        $field['prefix'],
        $field['value'],
        $field['menu_order'],
        $field['id'],
        $field['class'],
        $field['_name'],
        $field['_prepare'],
        $field['_valid'],
        $field['save']
    );
    $field['key'] = $orig_key;

    return [
        'field'       => $field,
        'orig_key'    => $orig_key,
        'orig_parent' => $orig_parent,
        'menu_order'  => $menu_order,
        'save'        => $save,
    ];
}

/**
 * サブフィールド配列（ネスト含む）から key ベース索引を再帰構築する。
 *
 * @param array<int, array<string, mixed>> $sub_fields サブフィールド配列
 * @param string $parent_key 親キー（トップレベルは '0'）
 * @param array<string, array<string, mixed>> $by_key 参照渡し
 * @param array<string, string> $parent_by_key 参照渡し
 * @return void
 */
function koto_acf_bulk_index_subfields_by_key($sub_fields, $parent_key, &$by_key, &$parent_by_key)
{
    if (!is_array($sub_fields)) {
        return;
    }
    foreach ($sub_fields as $sf) {
        if (!is_array($sf)) continue;
        $k = (string) ($sf['key'] ?? '');
        if ($k !== '') {
            $by_key[$k] = $sf;
            $parent_by_key[$k] = $parent_key;
        }
        if (!empty($sf['sub_fields']) && is_array($sf['sub_fields'])) {
            koto_acf_bulk_index_subfields_by_key($sf['sub_fields'], $k, $by_key, $parent_by_key);
        }
    }
}

/**
 * サブフィールドツリー（編集後ベース）から key => name マップを再帰収集する。
 *
 * @param array<int, array<string, mixed>> $sub_fields サブフィールド配列
 * @param array<string, string> $map 参照渡し
 * @return void
 */
function koto_acf_bulk_collect_tree_key_to_name($sub_fields, &$map)
{
    if (!is_array($sub_fields)) {
        return;
    }
    foreach ($sub_fields as $sf) {
        if (!is_array($sf)) continue;
        $k = (string) ($sf['key'] ?? '');
        $n = (string) ($sf['name'] ?? '');
        if ($k !== '' && $n !== '') {
            $map[$k] = $n;
        }
        if (!empty($sf['sub_fields']) && is_array($sf['sub_fields'])) {
            koto_acf_bulk_collect_tree_key_to_name($sf['sub_fields'], $map);
        }
    }
}

/**
 * ネストコンテナ内の子 sub_fields に対し、編集・追加・削除を再帰マージする。
 *
 * @param array<int, array<string, mixed>> $orig_subs 元の sub_fields
 * @param string $parent_key 親フィールドキー
 * @param array<string, array<int, array<string, mixed>>> $children_by_parent 正規化済み子エントリ群
 * @param array<string, bool> $deleted_keys_map 削除キー集合
 * @param array<string, array<string, mixed>> $orig_all_by_key 元全フィールド索引
 * @param array<int, string> $warnings 参照渡し警告配列
 * @param bool $allow_nested_change_flag 参照渡し：子に変更があったか
 * @return array<int, array<string, mixed>>
 */
function koto_acf_bulk_rebuild_nested_subfields($orig_subs, $parent_key, $children_by_parent, $deleted_keys_map, $orig_all_by_key, &$warnings, &$allow_nested_change_flag)
{
    $no_name_types = ['accordion', 'tab', 'message'];
    $orig_list = is_array($orig_subs) ? array_values($orig_subs) : [];
    $saved_children = $children_by_parent[$parent_key] ?? [];
    $saved_by_key = [];
    foreach ($saved_children as $entry) {
        $saved_by_key[$entry['orig_key']] = $entry;
    }

    $result = [];
    $seen_keys = [];

    foreach ($orig_list as $child) {
        if (!is_array($child)) continue;
        $ck = (string) ($child['key'] ?? '');
        $cn = (string) ($child['name'] ?? '');
        $seen_keys[$ck] = true;

        if ($ck !== '' && isset($deleted_keys_map[$ck])) {
            $allow_nested_change_flag = true;
            continue;
        }

        $child_changed = false;
        $orig_grand_subs = (isset($child['sub_fields']) && is_array($child['sub_fields'])) ? $child['sub_fields'] : null;

        if ($ck !== '' && isset($saved_by_key[$ck])) {
            $new_child = $saved_by_key[$ck]['field'];
            $new_type = (string) ($new_child['type'] ?? '');
            $new_name = (string) ($new_child['name'] ?? '');
            if (!in_array($new_type, $no_name_types, true) && ($new_name === '' || !preg_match('/^[a-zA-Z_][a-zA-Z0-9_-]*$/', $new_name))) {
                $warnings[] = "ネスト内フィールド「{$ck}」の name（{$new_name}）が不正なため更新をスキップしました。";
                $new_child = $child;
            } elseif ($cn !== '' && $new_name !== $cn) {
                $warnings[] = "ネスト内「{$cn}」→「{$new_name}」へのフィールド名変更は不整合防止のためスキップし、元の「{$cn}」を維持しました。";
                $new_child['name'] = $cn;
            }
            $child_changed = true;
            $allow_nested_change_flag = true;
        } else {
            $new_child = $child;
        }

        // 孫階層の再帰処理
        $grand_changed = false;
        if ($orig_grand_subs !== null || ($ck !== '' && !empty($children_by_parent[$ck]))) {
            $rebuilt_grand = koto_acf_bulk_rebuild_nested_subfields(
                $orig_grand_subs ?? [],
                $ck,
                $children_by_parent,
                $deleted_keys_map,
                $orig_all_by_key,
                $warnings,
                $grand_changed
            );
            if ($orig_grand_subs !== null || $grand_changed || !empty($rebuilt_grand)) {
                $new_child['sub_fields'] = $rebuilt_grand;
            }
            if ($grand_changed) {
                $allow_nested_change_flag = true;
            }
        }

        $result[] = $new_child;
    }

    // 新規追加された子フィールド（menu_order 順）
    $new_children = [];
    foreach ($saved_children as $entry) {
        $ek = $entry['orig_key'];
        if (isset($seen_keys[$ek]) || isset($deleted_keys_map[$ek])) {
            continue;
        }
        $new_children[] = $entry;
    }
    usort($new_children, static function ($a, $b) {
        return $a['menu_order'] <=> $b['menu_order'];
    });
    foreach ($new_children as $entry) {
        $new_child = $entry['field'];
        $ek = $entry['orig_key'];
        $new_type = (string) ($new_child['type'] ?? '');
        $new_name = (string) ($new_child['name'] ?? '');
        if (!in_array($new_type, $no_name_types, true) && ($new_name === '' || !preg_match('/^[a-zA-Z_][a-zA-Z0-9_-]*$/', $new_name))) {
            $warnings[] = "ネスト内新規フィールド「{$ek}」の name（{$new_name}）が不正なため追加をスキップしました。";
            continue;
        }
        $grand_changed = false;
        if (!empty($children_by_parent[$ek])) {
            $new_child['sub_fields'] = koto_acf_bulk_rebuild_nested_subfields(
                [],
                $ek,
                $children_by_parent,
                $deleted_keys_map,
                $orig_all_by_key,
                $warnings,
                $grand_changed
            );
        }
        $result[] = $new_child;
        $allow_nested_change_flag = true;
    }

    return $result;
}

/**
 * ACF標準UIの POST データから、ベース箇所に対する差分チェンジセットを構築する。
 *
 * @param array<string, array<string, mixed>> $raw_acf_fields unslash 済み $_POST['acf_fields']
 * @param array<int, array<string, mixed>> $base_sub_fields 編集前ベース箇所の sub_fields
 * @param array<int, array<string, mixed>> $ordered_top_entries JS が記録したトップレベル順序 JSON デコード配列
 * @param string|array<int, string> $delete_raw $_POST['_acf_delete_fields']（'|' 区切り）
 * @return array<string, mixed>
 */
function koto_acf_bulk_build_native_changeset($raw_acf_fields, $base_sub_fields, $ordered_top_entries = [], $delete_raw = '')
{
    $no_name_types = ['accordion', 'tab', 'message'];
    $warnings = [];

    $orig_top_list = is_array($base_sub_fields) ? array_values($base_sub_fields) : [];
    $orig_top_by_key = [];
    foreach ($orig_top_list as $sf) {
        if (!is_array($sf)) continue;
        $k = (string) ($sf['key'] ?? '');
        if ($k !== '') {
            $orig_top_by_key[$k] = $sf;
        }
    }

    $orig_all_by_key = [];
    $orig_parent_by_key = [];
    koto_acf_bulk_index_subfields_by_key($orig_top_list, '0', $orig_all_by_key, $orig_parent_by_key);

    // 削除キー集合
    $deleted_keys_map = [];
    $del_tokens = is_array($delete_raw) ? $delete_raw : explode('|', (string) $delete_raw);
    foreach ($del_tokens as $tok) {
        $tok = trim((string) $tok);
        if ($tok !== '' && $tok !== '0' && $tok !== 'acfcloneindex') {
            $deleted_keys_map[$tok] = true;
        }
    }

    // 正規化＆親子分類
    $top_saved_by_key = [];
    $children_by_parent = [];

    if (is_array($raw_acf_fields)) {
        foreach ($raw_acf_fields as $raw_entry) {
            if (!is_array($raw_entry)) continue;
            $raw_key = (string) ($raw_entry['key'] ?? '');
            if ($raw_key === '' || $raw_key === 'acfcloneindex') {
                continue;
            }
            if (isset($deleted_keys_map[$raw_key])) {
                continue;
            }
            $raw_save = (string) ($raw_entry['save'] ?? '');
            $is_new_key = !isset($orig_all_by_key[$raw_key]);
            if ($raw_save !== 'settings' && !$is_new_key) {
                continue;
            }

            $norm = koto_acf_bulk_normalize_native_field($raw_entry);
            $p = $norm['orig_parent'];
            if ($p === '' || $p === '0') {
                $top_saved_by_key[$norm['orig_key']] = $norm;
            } else {
                $children_by_parent[$p][] = $norm;
            }
        }
    }

    // 順序配列の正規化
    $order_list = [];
    $order_index_by_key = [];
    if (is_array($ordered_top_entries)) {
        foreach (array_values($ordered_top_entries) as $oidx => $oe) {
            if (!is_array($oe)) continue;
            $ok = (string) ($oe['key'] ?? ($oe['id'] ?? ''));
            if ($ok === '' || $ok === 'acfcloneindex' || isset($deleted_keys_map[$ok])) {
                continue;
            }
            $order_list[] = [
                'key'    => $ok,
                'name'   => (string) ($oe['name'] ?? ''),
                'is_new' => !empty($oe['is_new']) || !isset($orig_top_by_key[$ok]),
            ];
            $order_index_by_key[$ok] = count($order_list) - 1;
        }
    }

    // 削除リスト（トップレベル既存のみ）
    $deleted = [];
    foreach (array_keys($deleted_keys_map) as $dk) {
        if (!isset($orig_top_by_key[$dk])) {
            continue;
        }
        $dname = (string) ($orig_top_by_key[$dk]['name'] ?? '');
        if ($dname === '') {
            $warnings[] = "無名フィールド（{$dk}）の削除は一括反映対象外です。";
            continue;
        }
        $deleted[] = [
            'orig_key' => $dk,
            'name'     => $dname,
        ];
    }

    // 既存トップレベルの更新チェック（親自身未編集でもネスト変更があれば含める）
    $updated = [];
    $effective_top_name_by_key = [];
    foreach ($orig_top_list as $sf) {
        if (!is_array($sf)) continue;
        $k = (string) ($sf['key'] ?? '');
        if ($k === '' || isset($deleted_keys_map[$k])) continue;
        $orig_name = (string) ($sf['name'] ?? '');
        $effective_top_name_by_key[$k] = $orig_name;

        $orig_subs = (isset($sf['sub_fields']) && is_array($sf['sub_fields'])) ? $sf['sub_fields'] : null;
        $nested_changed = false;
        $rebuilt_subs = null;
        if ($orig_subs !== null || !empty($children_by_parent[$k])) {
            $rebuilt_subs = koto_acf_bulk_rebuild_nested_subfields(
                $orig_subs ?? [],
                $k,
                $children_by_parent,
                $deleted_keys_map,
                $orig_all_by_key,
                $warnings,
                $nested_changed
            );
        }

        $parent_edited = isset($top_saved_by_key[$k]);
        if (!$parent_edited && !$nested_changed) {
            continue;
        }

        if ($orig_name === '') {
            $warnings[] = "無名フィールド（{$k}）の変更は他箇所との対応付けができないためスキップしました。";
            continue;
        }

        if ($parent_edited) {
            $new_field = $top_saved_by_key[$k]['field'];
            $new_type = (string) ($new_field['type'] ?? '');
            $new_name = (string) ($new_field['name'] ?? '');
            if (!in_array($new_type, $no_name_types, true) && ($new_name === '' || !preg_match('/^[a-zA-Z_][a-zA-Z0-9_-]*$/', $new_name))) {
                $warnings[] = "「{$orig_name}」の新しいフィールド名（{$new_name}）が不正なため更新をスキップしました。";
                continue;
            }
            if ($new_name !== $orig_name) {
                $warnings[] = "「{$orig_name}」→「{$new_name}」へのフィールド名(name)変更は既存データ不整合を防ぐためスキップし、元の「{$orig_name}」を維持しました。";
                $new_field['name'] = $orig_name;
            }
        } else {
            $new_field = $sf;
        }

        if ($nested_changed && $rebuilt_subs !== null) {
            $new_field['sub_fields'] = $rebuilt_subs;
        } elseif ($orig_subs !== null) {
            $new_field['sub_fields'] = $orig_subs;
        }

        $updated[] = [
            'orig_key'        => $k,
            'orig_name'       => $orig_name,
            'field'           => $new_field,
            'has_sub_changes' => $nested_changed,
        ];
    }

    // 新規トップレベルの追加（order_list 順、なければ menu_order 順）
    $new_top_entries = [];
    foreach ($top_saved_by_key as $ek => $norm) {
        if (isset($orig_top_by_key[$ek]) || isset($deleted_keys_map[$ek])) {
            continue;
        }
        $new_top_entries[] = $norm;
    }
    usort($new_top_entries, static function ($a, $b) use ($order_index_by_key) {
        $ia = $order_index_by_key[$a['orig_key']] ?? null;
        $ib = $order_index_by_key[$b['orig_key']] ?? null;
        if ($ia !== null && $ib !== null) return $ia <=> $ib;
        if ($ia !== null) return -1;
        if ($ib !== null) return 1;
        return $a['menu_order'] <=> $b['menu_order'];
    });

    $added = [];
    foreach ($new_top_entries as $norm) {
        $ek = $norm['orig_key'];
        $new_field = $norm['field'];
        $new_type = (string) ($new_field['type'] ?? 'text');
        $new_name = (string) ($new_field['name'] ?? '');
        if (!in_array($new_type, $no_name_types, true) && ($new_name === '' || !preg_match('/^[a-zA-Z_][a-zA-Z0-9_-]*$/', $new_name))) {
            $warnings[] = "新規フィールド（{$ek}）の name（{$new_name}）が不正なため追加をスキップしました。";
            continue;
        }
        if ($new_name !== '') {
            $effective_top_name_by_key[$ek] = $new_name;
        }

        // 新規コンテナ内の子サブフィールド構築
        if (!empty($children_by_parent[$ek])) {
            $dummy_flag = false;
            $new_field['sub_fields'] = koto_acf_bulk_rebuild_nested_subfields(
                [],
                $ek,
                $children_by_parent,
                $deleted_keys_map,
                $orig_all_by_key,
                $warnings,
                $dummy_flag
            );
        }

        // 挿入位置の算出（order_list 内の直前フィールドを参照）
        $insert_mode = 'end';
        $anchor_name = '';
        $fallback_anchor_name = '';
        if (isset($order_index_by_key[$ek])) {
            $pos = $order_index_by_key[$ek];
            $found_prev_named = '';
            $found_prev_existing = '';
            $found_next_existing = false;

            for ($i = $pos - 1; $i >= 0; $i--) {
                $pk = $order_list[$i]['key'];
                $pname = $effective_top_name_by_key[$pk] ?? $order_list[$i]['name'];
                if ($pname !== '' && $found_prev_named === '') {
                    $found_prev_named = $pname;
                }
                if (!$order_list[$i]['is_new'] && $pname !== '' && $found_prev_existing === '') {
                    $found_prev_existing = $pname;
                }
                if ($found_prev_named !== '' && $found_prev_existing !== '') {
                    break;
                }
            }
            for ($j = $pos + 1; $j < count($order_list); $j++) {
                if (!$order_list[$j]['is_new']) {
                    $found_next_existing = true;
                    break;
                }
            }

            if ($found_prev_named !== '') {
                $insert_mode = 'after';
                $anchor_name = $found_prev_named;
                $fallback_anchor_name = $found_prev_existing;
            } elseif ($found_next_existing) {
                $insert_mode = 'start';
            } else {
                $insert_mode = 'end';
            }
        }

        $added[] = [
            'orig_key'             => $ek,
            'field'                => $new_field,
            'insert_mode'          => $insert_mode,
            'anchor_name'          => $anchor_name,
            'fallback_anchor_name' => $fallback_anchor_name,
        ];
    }

    // 編集後ベース全体の key => name マップ（conditional_logic 解決用）
    $base_key_to_name = [];
    koto_acf_bulk_collect_tree_key_to_name($orig_top_list, $base_key_to_name);
    foreach ($updated as $u) {
        if (!empty($u['field']['sub_fields'])) {
            koto_acf_bulk_collect_tree_key_to_name($u['field']['sub_fields'], $base_key_to_name);
        }
    }
    foreach ($added as $a) {
        $an = (string) ($a['field']['name'] ?? '');
        if ($an !== '') {
            $base_key_to_name[$a['orig_key']] = $an;
        }
        if (!empty($a['field']['sub_fields'])) {
            koto_acf_bulk_collect_tree_key_to_name($a['field']['sub_fields'], $base_key_to_name);
        }
    }

    // 並び順リスト（同期用）
    $ordered_names = [];
    foreach ($order_list as $oe) {
        $oname = $effective_top_name_by_key[$oe['key']] ?? $oe['name'];
        if ($oname !== '') {
            $ordered_names[] = $oname;
        }
    }
    $ordered_names = array_values(array_unique($ordered_names));

    return [
        'added'            => $added,
        'updated'          => $updated,
        'deleted'          => $deleted,
        'ordered_names'    => $ordered_names,
        'base_key_to_name' => $base_key_to_name,
        'warnings'         => $warnings,
    ];
}

/**
 * 既存ターゲットフィールドに編集後ベースフィールドの属性をマージし、差分ラベル配列を返す。
 *
 * @param array<string, mixed> $cur_field ターゲット既存フィールド
 * @param array<string, mixed> $edited_field 編集後ベースフィールド
 * @param array<string, string> $dst_name_to_key ターゲット兄弟 name => key
 * @param array<string, string> $dst_parent_key_type ['key' => string, 'type' => string]
 * @param array<string, string> $base_k2n ベース key => name
 * @param bool $sync_choices_union choices を和集合マージするか
 * @param bool $has_sub_changes ネスト sub_fields に変更があるか
 * @param array<string, bool> $used_keys 参照渡し
 * @param array<int, string> $warnings 参照渡し
 * @param string $target_label ログ用ターゲット名
 * @return array{field: array<string, mixed>, diffs: array<int, string>}
 */
function koto_acf_bulk_merge_edited_field($cur_field, $edited_field, $dst_name_to_key, $dst_parent_key_type, $base_k2n, $sync_choices_union, $has_sub_changes, &$used_keys, &$warnings, $target_label)
{
    $fname = (string) ($cur_field['name'] ?? '');
    $orig_key = (string) ($cur_field['key'] ?? '');
    $orig_parent_repeater = $cur_field['parent_repeater'] ?? null;
    $orig_sub_fields = (isset($cur_field['sub_fields']) && is_array($cur_field['sub_fields'])) ? $cur_field['sub_fields'] : null;

    $merged = $edited_field;
    $merged['key'] = $orig_key;
    $merged['name'] = $fname;
    if (($dst_parent_key_type['type'] ?? 'repeater') === 'repeater') {
        $merged['parent_repeater'] = (string) ($dst_parent_key_type['key'] ?? '');
    } elseif ($orig_parent_repeater !== null) {
        $merged['parent_repeater'] = $orig_parent_repeater;
    } else {
        unset($merged['parent_repeater']);
    }

    // conditional_logic の張り替え
    if (!empty($edited_field['conditional_logic']) && is_array($edited_field['conditional_logic'])) {
        $remapped = koto_acf_bulk_remap_conditional_logic($edited_field['conditional_logic'], $base_k2n, $dst_name_to_key);
        $merged['conditional_logic'] = $remapped['logic'];
        if (!empty($remapped['unresolved'])) {
            $warnings[] = "[条件注意] {$target_label}「{$fname}」: 参照先キーが解決できません（" . implode(', ', $remapped['unresolved']) . '）';
        }
        if (!empty($remapped['missing'])) {
            $warnings[] = "[条件注意] {$target_label}「{$fname}」: 参照先フィールドが未存在のため該当条件をスキップ（" . implode(', ', $remapped['missing']) . '）';
        }
    } else {
        $merged['conditional_logic'] = 0;
    }

    // choices のマージ / 置換
    $ftype = (string) ($merged['type'] ?? '');
    if (in_array($ftype, ['select', 'checkbox', 'radio', 'button_group'], true)) {
        $old_choices = is_array($cur_field['choices'] ?? null) ? $cur_field['choices'] : [];
        $new_choices = is_array($edited_field['choices'] ?? null) ? $edited_field['choices'] : [];
        if ($sync_choices_union) {
            $merged['choices'] = koto_acf_bulk_merge_choices($old_choices, $new_choices);
        } else {
            $merged['choices'] = $new_choices;
        }
    }

    // ネスト sub_fields の保護・マージ
    $sub_diff = false;
    if (!$has_sub_changes) {
        if ($orig_sub_fields !== null) {
            $merged['sub_fields'] = $orig_sub_fields;
        } else {
            unset($merged['sub_fields']);
        }
    } elseif (isset($edited_field['sub_fields']) && is_array($edited_field['sub_fields'])) {
        $target_children = $orig_sub_fields ?? [];
        $target_child_maps = koto_acf_bulk_build_sibling_maps($target_children);
        $base_child_k2n = $base_k2n;
        $rebuilt_target_subs = [];

        $merged_child_names = [];
        foreach ($edited_field['sub_fields'] as $esf) {
            if (!is_array($esf)) continue;
            $ecn = (string) ($esf['name'] ?? '');
            if ($ecn !== '' && isset($target_child_maps['name_to_idx'][$ecn])) {
                $tidx = $target_child_maps['name_to_idx'][$ecn];
                $tchild = $target_children[$tidx];
                $merged_child_names[$ecn] = true;
                $sub_res = koto_acf_bulk_merge_edited_field(
                    $tchild,
                    $esf,
                    $target_child_maps['name_to_key'],
                    ['key' => $orig_key, 'type' => $ftype],
                    $base_child_k2n,
                    $sync_choices_union,
                    true,
                    $used_keys,
                    $warnings,
                    $target_label . ' > ' . $fname
                );
                if (!empty($sub_res['diffs'])) {
                    $sub_diff = true;
                }
                $rebuilt_target_subs[] = $sub_res['field'];
            } elseif ($ecn !== '') {
                $cloned_child = koto_acf_bulk_clone_field_deep(
                    $esf,
                    $orig_key,
                    $ftype,
                    $base_child_k2n,
                    $target_child_maps['name_to_key'],
                    $used_keys,
                    $warnings
                );
                $target_child_maps['name_to_key'][$ecn] = $cloned_child['key'];
                $merged_child_names[$ecn] = true;
                $rebuilt_target_subs[] = $cloned_child;
                $sub_diff = true;
            }
        }

        // ターゲットにのみ存在する子サブフィールドは非破壊維持
        foreach ($target_children as $tchild) {
            $tcn = (string) ($tchild['name'] ?? '');
            if ($tcn === '' || !isset($merged_child_names[$tcn])) {
                $rebuilt_target_subs[] = $tchild;
            }
        }
        $merged['sub_fields'] = $rebuilt_target_subs;
    }

    // 差分判定（人間が読みやすいプロパティラベルで集計）
    $prop_labels = [
        'label'             => 'ラベル',
        'type'              => '型',
        'instructions'      => '説明文',
        'default_value'     => '初期値',
        'required'          => '必須',
        'choices'           => '選択肢',
        'conditional_logic' => '表示条件',
        'placeholder'       => 'プレースホルダー',
        'wrapper'           => 'ラッパー',
        'return_format'     => '返り値形式',
        'multiple'          => '複数選択',
        'allow_null'        => 'Null許可',
        'ui'                => 'UI設定',
        'layout'            => 'レイアウト',
        'prepend'           => '前方テキスト',
        'append'            => '後方テキスト',
        'min'               => '最小値',
        'max'               => '最大値',
        'step'              => 'ステップ',
        'rows'              => '行数',
        'maxlength'         => '最大文字数',
        'taxonomy'          => 'タクソノミー',
        'field_type'        => '入力形式',
    ];
    $diffs = [];
    $all_compare_keys = array_unique(array_merge(array_keys($cur_field), array_keys($merged)));
    foreach ($all_compare_keys as $ck) {
        if (in_array($ck, ['key', 'name', 'parent_repeater', 'sub_fields', 'ID', 'parent', 'prefix', 'menu_order', '_name', '_valid', '_prepare'], true)) {
            continue;
        }
        $old_v = $cur_field[$ck] ?? null;
        $new_v = $merged[$ck] ?? null;
        if ($old_v !== $new_v) {
            // 空文字・未設定・0（conditional_logic等）の表記ゆれを吸収
            if ($ck === 'conditional_logic' && empty($old_v) && empty($new_v)) {
                continue;
            }
            if (($old_v === null || $old_v === '') && ($new_v === null || $new_v === '')) {
                continue;
            }
            $diffs[] = $prop_labels[$ck] ?? $ck;
        }
    }
    if ($sub_diff) {
        $diffs[] = 'サブフィールド';
    }

    return ['field' => $merged, 'diffs' => array_values(array_unique($diffs))];
}

/**
 * ACF標準UIの差分チェンジセットを、選択された全書き込み先へ非破壊ルールで一括適用する。
 *
 * @param array<string, array<string, mixed>> $groups ロード済みグループ配列
 * @param string $family_id 'skill' | 'trait'
 * @param string $structure_id サブ構造ID
 * @param string $base_target_id 表示ベース箇所ID
 * @param array<int, string> $target_ids 書き込み先ターゲットID配列
 * @param array<string, mixed> $changeset koto_acf_bulk_build_native_changeset() の返却値
 * @param array<string, mixed> $options sync_choices_union / sync_order / allow_delete
 * @param array<string, bool>|null $used_keys_override 単体テスト用使用済みキー集合
 * @return array{groups: array<string, array<string, mixed>>, changed_group_keys: array<int, string>, logs: array<int, string>, warnings: array<int, string>}
 */
function koto_acf_bulk_apply_native_editor_changes($groups, $family_id, $structure_id, $base_target_id, $target_ids, $changeset, $options = [], $used_keys_override = null)
{
    $families = koto_acf_bulk_get_families();
    $logs = [];
    $warnings = is_array($changeset['warnings'] ?? null) ? $changeset['warnings'] : [];
    $changed_keys = [];

    if (!isset($families[$family_id]['structures'][$structure_id])) {
        return ['groups' => $groups, 'changed_group_keys' => [], 'logs' => [], 'warnings' => array_merge($warnings, ['無効なグループまたはサブ構造です。'])];
    }

    $sync_choices_union = !empty($options['sync_choices_union']);
    $sync_order = !empty($options['sync_order']);
    $allow_delete = !empty($options['allow_delete']);

    $family_def = $families[$family_id];
    $structure_def = $family_def['structures'][$structure_id];
    $used_keys = is_array($used_keys_override) ? $used_keys_override : koto_acf_bulk_collect_all_keys($groups);
    $base_k2n = is_array($changeset['base_key_to_name'] ?? null) ? $changeset['base_key_to_name'] : [];

    $added_list = is_array($changeset['added'] ?? null) ? $changeset['added'] : [];
    $updated_list = is_array($changeset['updated'] ?? null) ? $changeset['updated'] : [];
    $deleted_list = is_array($changeset['deleted'] ?? null) ? $changeset['deleted'] : [];
    $ordered_names = is_array($changeset['ordered_names'] ?? null) ? $changeset['ordered_names'] : [];

    foreach (array_values(array_unique($target_ids)) as $tid) {
        if (!isset($structure_def['paths'][$tid])) {
            continue;
        }
        $target_label = (string) ($family_def['targets'][$tid]['label'] ?? $tid);
        $g_key = $family_def['targets'][$tid]['group_key'];
        if (!isset($groups[$g_key])) {
            $warnings[] = "[スキップ] {$target_label} のJSONが読み込まれていません。";
            continue;
        }
        $container =& koto_acf_bulk_resolve_container_ref($groups[$g_key], $structure_def['paths'][$tid]);
        if (!is_array($container) || !isset($container['sub_fields']) || !is_array($container['sub_fields'])) {
            $warnings[] = "[スキップ] {$target_label} のコンテナ解決に失敗しました。";
            continue;
        }

        $dst_parent_key = (string) ($container['key'] ?? '');
        $dst_parent_type = (string) ($container['type'] ?? 'repeater');
        $maps = koto_acf_bulk_build_sibling_maps($container['sub_fields']);

        // 1. 新規追加（条件ロジックは全追加後に再解決して新規同士の参照にも対応）
        $added_cond_pending = [];
        foreach ($added_list as $item) {
            $new_field = $item['field'];
            $fname = (string) ($new_field['name'] ?? '');
            if ($fname !== '') {
                $prot = koto_acf_bulk_get_field_protection($family_def, $structure_def, $fname, $tid);
                if (!$prot['allowed']) {
                    $warnings[] = "[固有保護スキップ] {$target_label}: 「{$fname}」は {$prot['reason']}";
                    continue;
                }
                if (isset($maps['name_to_idx'][$fname])) {
                    $warnings[] = "[既存スキップ] {$target_label} には既に「{$fname}」が存在するため追加をスキップしました。";
                    continue;
                }
            }

            $orig_cond = $new_field['conditional_logic'] ?? 0;
            $field_no_cond = $new_field;
            $field_no_cond['conditional_logic'] = 0;

            $clone = koto_acf_bulk_clone_field_deep(
                $field_no_cond,
                $dst_parent_key,
                $dst_parent_type,
                $base_k2n,
                $maps['name_to_key'],
                $used_keys,
                $warnings
            );

            $insert_mode = (string) ($item['insert_mode'] ?? 'end');
            $anchor_name = (string) ($item['anchor_name'] ?? '');
            $fallback_anchor = (string) ($item['fallback_anchor_name'] ?? '');
            if ($insert_mode === 'after' && $anchor_name !== '' && !isset($maps['name_to_idx'][$anchor_name])) {
                if ($fallback_anchor !== '' && isset($maps['name_to_idx'][$fallback_anchor])) {
                    $anchor_name = $fallback_anchor;
                } else {
                    $insert_mode = 'end';
                    $anchor_name = '';
                }
            }

            $container['sub_fields'] = koto_acf_bulk_insert_subfield(
                $container['sub_fields'],
                $clone,
                $insert_mode,
                $anchor_name
            );
            $maps = koto_acf_bulk_build_sibling_maps($container['sub_fields']);
            if (!empty($orig_cond) && is_array($orig_cond)) {
                $added_cond_pending[] = [
                    'key'       => $clone['key'],
                    'name'      => $fname !== '' ? $fname : $clone['key'],
                    'orig_cond' => $orig_cond,
                ];
            }

            $changed_keys[$g_key] = true;
            $pos_label = ($insert_mode === 'after' && $anchor_name !== '')
                ? "「{$anchor_name}」の直後"
                : ($insert_mode === 'start' ? '先頭' : '末尾');
            $logs[] = "[追加] {$target_label} ← 「" . ($fname !== '' ? $fname : $new_field['label']) . "」（位置: {$pos_label} / 新キー: {$clone['key']}）";
        }

        // 新規追加フィールドの conditional_logic を全追加完了後のマップで解決
        foreach ($added_cond_pending as $pend) {
            $remapped = koto_acf_bulk_remap_conditional_logic($pend['orig_cond'], $base_k2n, $maps['name_to_key']);
            if (!empty($remapped['unresolved'])) {
                $warnings[] = "[条件注意] {$target_label}「{$pend['name']}」: 参照先キーが解決できません（" . implode(', ', $remapped['unresolved']) . '）';
            }
            if (!empty($remapped['missing'])) {
                $warnings[] = "[条件注意] {$target_label}「{$pend['name']}」: 参照先フィールドが未存在のため該当条件をスキップ（" . implode(', ', $remapped['missing']) . '）';
            }
            foreach ($container['sub_fields'] as $idx => $sf) {
                if (is_array($sf) && ($sf['key'] ?? '') === $pend['key']) {
                    $container['sub_fields'][$idx]['conditional_logic'] = $remapped['logic'];
                    break;
                }
            }
        }

        // 2. 既存更新
        foreach ($updated_list as $upd) {
            $orig_name = (string) ($upd['orig_name'] ?? '');
            $prot = koto_acf_bulk_get_field_protection($family_def, $structure_def, $orig_name, $tid);
            if (!$prot['allowed']) {
                $warnings[] = "[固有保護スキップ] {$target_label}: 「{$orig_name}」は {$prot['reason']}";
                continue;
            }
            if (!isset($maps['name_to_idx'][$orig_name])) {
                $warnings[] = "[未定義スキップ] {$target_label} に「{$orig_name}」が存在しないため更新をスキップしました。";
                continue;
            }

            $idx = $maps['name_to_idx'][$orig_name];
            $cur = $container['sub_fields'][$idx];
            $merge_res = koto_acf_bulk_merge_edited_field(
                $cur,
                $upd['field'],
                $maps['name_to_key'],
                ['key' => $dst_parent_key, 'type' => $dst_parent_type],
                $base_k2n,
                $sync_choices_union,
                !empty($upd['has_sub_changes']),
                $used_keys,
                $warnings,
                $target_label
            );

            if (!empty($merge_res['diffs'])) {
                $container['sub_fields'][$idx] = $merge_res['field'];
                $changed_keys[$g_key] = true;
                $logs[] = "[更新] {$target_label}「{$orig_name}」: " . implode(' / ', $merge_res['diffs']);
            }
        }

        // 3. 削除（デフォルト無効・固有保護項目は常時保護）
        foreach ($deleted_list as $del) {
            $del_name = (string) ($del['name'] ?? '');
            if ($del_name === '') continue;

            if (!$allow_delete) {
                $warnings[] = "[削除保護] {$target_label}「{$del_name}」: 「既存フィールドの削除を許可する」がOFFのため削除をスキップしました。";
                continue;
            }

            $prot = koto_acf_bulk_get_field_protection($family_def, $structure_def, $del_name, $tid);
            if ($prot['protected']) {
                $warnings[] = "[固有保護] {$target_label}「{$del_name}」: 固有保護フィールドのため削除できません（{$prot['reason']}）。";
                continue;
            }

            $found_del = false;
            foreach ($container['sub_fields'] as $idx => $sf) {
                if (is_array($sf) && ($sf['name'] ?? '') === $del_name) {
                    array_splice($container['sub_fields'], $idx, 1);
                    $found_del = true;
                    break;
                }
            }
            if ($found_del) {
                $changed_keys[$g_key] = true;
                $logs[] = "[削除] {$target_label}「{$del_name}」";
            }
        }

        // 4. 並び替え（チェックON時のみ・保護項目／固有項目／無名項目は元位置維持）
        if ($sync_order && !empty($ordered_names)) {
            $rank_map = array_flip(array_values($ordered_names));
            $slots = [];
            $movable = [];
            $before_seq = [];

            foreach ($container['sub_fields'] as $idx => $sf) {
                if (!is_array($sf)) continue;
                $fn = (string) ($sf['name'] ?? '');
                $before_seq[] = $fn;
                if ($fn === '' || !isset($rank_map[$fn])) {
                    continue;
                }
                $prot = koto_acf_bulk_get_field_protection($family_def, $structure_def, $fn, $tid);
                if ($prot['protected']) {
                    continue;
                }
                $slots[] = $idx;
                $movable[] = ['name' => $fn, 'rank' => $rank_map[$fn], 'field' => $sf, 'orig_pos' => count($movable)];
            }

            if (count($movable) >= 2) {
                usort($movable, static function ($a, $b) {
                    if ($a['rank'] === $b['rank']) {
                        return $a['orig_pos'] <=> $b['orig_pos'];
                    }
                    return $a['rank'] <=> $b['rank'];
                });
                $reordered = $container['sub_fields'];
                foreach ($slots as $si => $slot_idx) {
                    $reordered[$slot_idx] = $movable[$si]['field'];
                }
                $after_seq = [];
                foreach ($reordered as $sf) {
                    $after_seq[] = is_array($sf) ? (string) ($sf['name'] ?? '') : '';
                }
                if ($after_seq !== $before_seq) {
                    $container['sub_fields'] = $reordered;
                    $changed_keys[$g_key] = true;
                    $logs[] = "[並び替え] {$target_label} の共通フィールド順序をベース箇所へ同期しました（固有・保護・無名項目は位置維持）。";
                }
            }
        }

        unset($container);
    }

    return [
        'groups'             => $groups,
        'changed_group_keys' => array_keys($changed_keys),
        'logs'               => $logs,
        'warnings'           => array_values(array_unique($warnings)),
    ];
}
