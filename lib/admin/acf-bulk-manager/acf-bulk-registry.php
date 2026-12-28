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
