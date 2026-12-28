<?php
/**
 * 一時移行ツール: HP依存攻撃フィールド 旧形式 → 新形式（最大/最小分離）データ移行
 *
 * 「キャラクター > 検索用JSON生成」画面下部（koto_json_reform_admin_extra_sections フック）に
 * Dry-Run プレビュー＆本番実行セクションを表示します。
 * 移行完了後は functions.php の require_once 1行を外すだけで完全撤去できます。
 */

if (!defined('ABSPATH') && !defined('KOTO_MIGRATE_HP_ALLOW_STANDALONE')) exit;

/**
 * 1つの詳細行（sugo_detail_loop 内の1要素・field_xxxx キー形式）を分類し、必要なら変換後の行を返す。
 *
 * @param array<string, mixed> $row 詳細行生配列
 * @param array<string, string> $keys attack_type / hit_count / waza_value / waza_value_last / waza_value_min / waza_value_last_min のフィールドキー対応表
 * @return array{status: string, reason: string, row: array<string, mixed>, before: array<string, mixed>, after: array<string, mixed>}
 */
function koto_migrate_hp_classify_detail_row($row, $keys)
{
    $k_atk_type = $keys['attack_type'] ?? '';
    $k_hit      = $keys['hit_count'] ?? '';
    $k_val      = $keys['waza_value'] ?? '';
    $k_val_last = $keys['waza_value_last'] ?? '';
    $k_val_min  = $keys['waza_value_min'] ?? '';
    $k_val_lmin = $keys['waza_value_last_min'] ?? '';

    $raw_types = $k_atk_type !== '' ? ($row[$k_atk_type] ?? []) : [];
    $type_list = [];
    if (is_array($raw_types)) {
        foreach ($raw_types as $t_item) {
            $type_list[] = is_array($t_item) ? (string) ($t_item['value'] ?? '') : (string) $t_item;
        }
    } elseif ($raw_types !== '') {
        $type_list[] = (string) $raw_types;
    }

    $is_hp = in_array('hp_up', $type_list, true) || in_array('hp_down', $type_list, true);
    if (!$is_hp) {
        return ['status' => 'not_hp', 'reason' => '', 'row' => $row, 'before' => [], 'after' => []];
    }

    $hit_raw   = $k_hit !== '' ? ($row[$k_hit] ?? '') : '';
    $hit_count = is_numeric($hit_raw) ? (int) $hit_raw : 1;
    $val_raw   = $k_val !== '' ? trim((string) ($row[$k_val] ?? '')) : '';
    $last_raw  = $k_val_last !== '' ? trim((string) ($row[$k_val_last] ?? '')) : '';
    $min_raw   = $k_val_min !== '' ? trim((string) ($row[$k_val_min] ?? '')) : '';
    $lmin_raw  = $k_val_lmin !== '' ? trim((string) ($row[$k_val_lmin] ?? '')) : '';

    $before = [
        'hit_count'           => $hit_raw === '' ? '1' : (string) $hit_raw,
        'waza_value_min'      => $min_raw,
        'waza_value'          => $val_raw,
        'waza_value_last_min' => $lmin_raw,
        'waza_value_last'     => $last_raw,
    ];

    // 1. 移行済み（waza_value_min に正の値が入っている）
    if ($min_raw !== '' && is_numeric($min_raw) && (float) $min_raw > 0) {
        return [
            'status' => 'already_migrated',
            'reason' => '最小倍率（waza_value_min）が既に入力済み',
            'row'    => $row,
            'before' => $before,
            'after'  => $before,
        ];
    }

    // 2. イレギュラー（要手動確認）
    if ($hit_count > 1) {
        return [
            'status' => 'manual_check',
            'reason' => "既に連撃（{$hit_count}回）が設定されているため手動確認が必要",
            'row'    => $row,
            'before' => $before,
            'after'  => $before,
        ];
    }
    if ($last_raw === '' || !is_numeric($last_raw) || (float) $last_raw <= 0) {
        return [
            'status' => 'manual_check',
            'reason' => '旧最大倍率（waza_value_last）が空または0以下のため手動確認が必要',
            'row'    => $row,
            'before' => $before,
            'after'  => $before,
        ];
    }
    if ($val_raw === '' || !is_numeric($val_raw) || (float) $val_raw <= 0) {
        return [
            'status' => 'manual_check',
            'reason' => '旧最小倍率（waza_value）が空または0以下のため手動確認が必要',
            'row'    => $row,
            'before' => $before,
            'after'  => $before,
        ];
    }

    // 3. 自動移行対象（旧単発HP依存: waza_value=最小, waza_value_last=最大）
    $updated_row = $row;
    $updated_row[$k_val_min]  = $val_raw;
    $updated_row[$k_val]      = $last_raw;
    $updated_row[$k_val_last] = '';

    $after = [
        'hit_count'           => $before['hit_count'],
        'waza_value_min'      => $val_raw,
        'waza_value'          => $last_raw,
        'waza_value_last_min' => $lmin_raw,
        'waza_value_last'     => '',
    ];

    return [
        'status' => 'ready',
        'reason' => '旧単発HP依存 → 最大/最小分離',
        'row'    => $updated_row,
        'before' => $before,
        'after'  => $after,
    ];
}

/**
 * わざ/すごわざ（2階層）またはコトわざ（3階層）の生フィールド配列をスキャン＆非破壊変換する。
 *
 * @param array<int, array<string, mixed>> $raw_rows get_field($top_key, $post_id, false) の値
 * @param array<string, mixed> $key_map ['depth' => 2|3, 'group_loop' => string, 'detail_loop' => string, 'fields' => [...]]
 * @param string $skill_label 表示ラベル（わざ / すごわざ / コトわざ）
 * @return array{changed: bool, rows: array<int, array<string, mixed>>, items: array<int, array<string, mixed>>}
 */
function koto_migrate_hp_transform_top_field($raw_rows, $key_map, $skill_label)
{
    $changed = false;
    $items = [];
    if (!is_array($raw_rows) || empty($raw_rows)) {
        return ['changed' => false, 'rows' => $raw_rows, 'items' => []];
    }

    $depth = (int) ($key_map['depth'] ?? 2);
    $k_group = (string) ($key_map['group_loop'] ?? '');
    $k_detail = (string) ($key_map['detail_loop'] ?? '');
    $fields = is_array($key_map['fields'] ?? null) ? $key_map['fields'] : [];

    $process_groups = static function (&$groups_arr, $location_prefix) use (&$changed, &$items, $k_detail, $fields) {
        if (!is_array($groups_arr)) return;
        foreach ($groups_arr as $g_idx => &$g_row) {
            if (!is_array($g_row) || empty($g_row[$k_detail]) || !is_array($g_row[$k_detail])) {
                continue;
            }
            foreach ($g_row[$k_detail] as $d_idx => &$d_row) {
                if (!is_array($d_row)) continue;
                $res = koto_migrate_hp_classify_detail_row($d_row, $fields);
                if ($res['status'] === 'not_hp') {
                    continue;
                }
                if ($res['status'] === 'ready') {
                    $d_row = $res['row'];
                    $changed = true;
                }
                $items[] = [
                    'location' => "{$location_prefix} / グループ" . ($g_idx + 1) . ' / 効果' . ($d_idx + 1),
                    'status'   => $res['status'],
                    'reason'   => $res['reason'],
                    'before'   => $res['before'],
                    'after'    => $res['after'],
                ];
            }
            unset($d_row);
        }
        unset($g_row);
    };

    if ($depth === 3 && $k_group !== '') {
        foreach ($raw_rows as $k_idx => &$k_row) {
            if (!is_array($k_row) || empty($k_row[$k_group]) || !is_array($k_row[$k_group])) {
                continue;
            }
            $process_groups($k_row[$k_group], "{$skill_label}[凸" . $k_idx . ']');
        }
        unset($k_row);
    } else {
        $process_groups($raw_rows, $skill_label);
    }

    return [
        'changed' => $changed,
        'rows'    => $raw_rows,
        'items'   => $items,
    ];
}

if (defined('ABSPATH')) {
    /**
     * ACFフィールド定義ツリーから移行に必要な field_xxxxxx キー一式を解決する。
     *
     * @return array{ready: bool, missing: array<int, string>, targets: array<string, array<string, mixed>>}
     */
    function koto_migrate_hp_resolve_acf_keys()
    {
        if (!function_exists('koto_get_top_level_character_acf_field')) {
            $wp_acf_helper = get_stylesheet_directory() . '/lib/acf/auto-input/acf-auto-input-wp-acf.php';
            if (is_file($wp_acf_helper)) {
                require_once $wp_acf_helper;
            }
        }
        if (!function_exists('koto_get_top_level_character_acf_field')) {
            return ['ready' => false, 'missing' => ['koto_get_top_level_character_acf_field() が見つかりません'], 'targets' => []];
        }

        $find_sub = static function ($subs, $name) {
            if (!is_array($subs)) return null;
            foreach ($subs as $sf) {
                if (is_array($sf) && ($sf['name'] ?? '') === $name) {
                    return $sf;
                }
            }
            return null;
        };

        $defs = [
            'waza' => ['top' => 'waza_group_loop', 'depth' => 2, 'label' => 'わざ'],
            'sugo' => ['top' => 'sugowaza_group_loop', 'depth' => 2, 'label' => 'すごわざ'],
            'koto' => ['top' => 'kotowaza_loop_v2', 'depth' => 3, 'label' => 'コトわざ'],
        ];
        $need_fields = ['attack_type', 'hit_count', 'waza_value', 'waza_value_last', 'waza_value_min', 'waza_value_last_min'];
        $targets = [];
        $missing = [];

        foreach ($defs as $id => $def) {
            $top = koto_get_top_level_character_acf_field($def['top']);
            if (!$top || empty($top['key'])) {
                $missing[] = "{$def['label']}: {$def['top']}";
                continue;
            }
            $group_key = '';
            if ($def['depth'] === 3) {
                $grp = $find_sub($top['sub_fields'] ?? [], 'kotowaza_group_loop');
                if (!$grp || empty($grp['key'])) {
                    $missing[] = "{$def['label']}: kotowaza_group_loop";
                    continue;
                }
                $group_key = (string) $grp['key'];
                $detail = $find_sub($grp['sub_fields'] ?? [], 'sugo_detail_loop');
            } else {
                $detail = $find_sub($top['sub_fields'] ?? [], 'sugo_detail_loop');
            }
            if (!$detail || empty($detail['key'])) {
                $missing[] = "{$def['label']}: sugo_detail_loop";
                continue;
            }

            $field_keys = [];
            foreach ($need_fields as $fn) {
                $sf = $find_sub($detail['sub_fields'] ?? [], $fn);
                if (!$sf || empty($sf['key'])) {
                    $missing[] = "{$def['label']}: {$fn}";
                } else {
                    $field_keys[$fn] = (string) $sf['key'];
                }
            }

            $targets[$id] = [
                'label'       => $def['label'],
                'top_key'     => (string) $top['key'],
                'depth'       => $def['depth'],
                'group_loop'  => $group_key,
                'detail_loop' => (string) $detail['key'],
                'fields'      => $field_keys,
            ];
        }

        return [
            'ready'   => empty($missing) && count($targets) === 3,
            'missing' => $missing,
            'targets' => $targets,
        ];
    }

    /**
     * SQLで hp_up / hp_down を持つキャラクターIDのみ省メモリ抽出する（保護記事は除外）。
     *
     * @return array<int, int>
     */
    function koto_migrate_hp_find_candidate_post_ids()
    {
        global $wpdb;
        $sql = "
            SELECT DISTINCT p.ID
            FROM {$wpdb->posts} p
            INNER JOIN {$wpdb->postmeta} pm ON p.ID = pm.post_id
            WHERE p.post_type = 'character'
              AND p.post_status IN ('publish', 'draft', 'pending', 'private', 'future')
              AND (pm.meta_value LIKE '%hp_up%' OR pm.meta_value LIKE '%hp_down%')
            ORDER BY p.ID ASC
        ";
        $raw_ids = $wpdb->get_col($sql);
        $ids = [];
        if (is_array($raw_ids)) {
            foreach ($raw_ids as $raw_id) {
                $pid = (int) $raw_id;
                if ($pid <= 0) continue;
                if (function_exists('koto_mcp_is_protected_template_post') && koto_mcp_is_protected_template_post($pid)) {
                    continue;
                }
                $ids[] = $pid;
            }
        }
        return $ids;
    }

    add_action('admin_enqueue_scripts', function ($hook) {
        if ($hook !== 'character_page_koto-json-reform') {
            return;
        }
        $css_path = __DIR__ . '/migrate-hp-attack-fields.css';
        if (file_exists($css_path)) {
            wp_enqueue_style(
                'koto-migrate-hp-attack',
                get_stylesheet_directory_uri() . '/lib/migrations/migrate-hp-attack-fields.css',
                [],
                (string) filemtime($css_path)
            );
        }
    });

    add_action('koto_json_reform_admin_extra_sections', 'koto_render_migrate_hp_attack_section');

    function koto_render_migrate_hp_attack_section()
    {
        if (!current_user_can('manage_options')) {
            return;
        }

        $key_info = koto_migrate_hp_resolve_acf_keys();
        $bulk_url = admin_url('edit.php?post_type=character&page=koto-acf-bulk-manager&family=skill&structure=sugo_detail_loop');
        $report = null;

        if (isset($_POST['koto_migrate_hp_mode']) && check_admin_referer('koto_migrate_hp_attack_action', 'koto_migrate_hp_attack_nonce')) {
            $mode = sanitize_key(wp_unslash((string) $_POST['koto_migrate_hp_mode']));
            $is_dry_run = ($mode !== 'execute');

            if (!$key_info['ready']) {
                $report = [
                    'error' => '新フィールド（waza_value_min / waza_value_last_min）がまだACFに揃っていないため実行できません。',
                ];
            } else {
                global $wpdb;
                $start_ts = microtime(true);
                $post_ids = koto_migrate_hp_find_candidate_post_ids();
                $counts = [
                    'candidates'       => count($post_ids),
                    'updated_posts'    => 0,
                    'ready_rows'       => 0,
                    'migrated_rows'    => 0,
                    'already_migrated' => 0,
                    'manual_check'     => 0,
                ];
                $rows_log = [];
                $processed = 0;

                foreach ($post_ids as $post_id) {
                    $post_title = get_the_title($post_id);
                    $post_changed = false;
                    $updates_for_post = [];

                    foreach ($key_info['targets'] as $t_cfg) {
                        $raw_val = get_field($t_cfg['top_key'], $post_id, false);
                        $res = koto_migrate_hp_transform_top_field($raw_val, $t_cfg, $t_cfg['label']);
                        if (!empty($res['items'])) {
                            foreach ($res['items'] as $item) {
                                if ($item['status'] === 'ready') {
                                    $counts['ready_rows']++;
                                } elseif ($item['status'] === 'already_migrated') {
                                    $counts['already_migrated']++;
                                } elseif ($item['status'] === 'manual_check') {
                                    $counts['manual_check']++;
                                }
                                $rows_log[] = array_merge($item, [
                                    'post_id'    => $post_id,
                                    'post_title' => $post_title,
                                ]);
                            }
                        }
                        if ($res['changed']) {
                            $post_changed = true;
                            $updates_for_post[$t_cfg['top_key']] = $res['rows'];
                        }
                    }

                    if ($post_changed && !$is_dry_run) {
                        clean_post_cache($post_id);
                        if (function_exists('acf_flush_value_cache')) {
                            acf_flush_value_cache($post_id);
                        }
                        foreach ($updates_for_post as $top_key => $updated_rows) {
                            update_field($top_key, $updated_rows, $post_id);
                        }
                        clean_post_cache($post_id);
                        if (function_exists('acf_flush_value_cache')) {
                            acf_flush_value_cache($post_id);
                        }
                        if (function_exists('on_save_character_specs')) {
                            on_save_character_specs($post_id);
                        }
                        $counts['updated_posts']++;
                        $counts['migrated_rows'] += count(array_filter($rows_log, static function ($r) use ($post_id) {
                            return $r['post_id'] === $post_id && $r['status'] === 'ready';
                        }));
                    }

                    $processed++;
                    if ($processed % 20 === 0 && isset($wpdb) && method_exists($wpdb, 'flush')) {
                        $wpdb->flush();
                    }
                }

                $report = [
                    'dry_run'     => $is_dry_run,
                    'counts'      => $counts,
                    'rows'        => $rows_log,
                    'elapsed_sec' => microtime(true) - $start_ts,
                    'peak_memory' => memory_get_peak_usage(true),
                ];
            }
        }

        ?>
        <hr class="koto-mhp-divider">
        <section class="koto-mhp-section">
            <h2>HP依存攻撃フィールド データ移行ツール（一時移行用）</h2>
            <p class="koto-mhp-lead">
                旧形式（単発HP依存: <code>waza_value</code>＝最小倍率 / <code>waza_value_last</code>＝最大倍率）で入力されているキャラクターデータを、新形式（<code>waza_value_min</code>＝最小 / <code>waza_value</code>＝最大 / <code>waza_value_last</code>＝空欄）へ安全に移行します。<br>
                移行完了後は <code>functions.php</code> の <code>migrate-hp-attack-fields.php</code> 読み込み行をコメントアウトまたは削除するだけで撤去できます。
            </p>

            <?php if (!$key_info['ready']): ?>
                <div class="koto-mhp-alert koto-mhp-alert-warn">
                    <strong>ACF事前準備が未完了です。</strong>
                    先に「<a href="<?php echo esc_url($bulk_url); ?>">キャラクター &gt; ACF一括管理</a>」ページから「HP依存攻撃 最小倍率フィールド一括セットアップ」を適用してください。
                    <?php if (!empty($key_info['missing'])): ?>
                        <p class="koto-mhp-missing-list">未検出項目: <?php echo esc_html(implode(' / ', $key_info['missing'])); ?></p>
                    <?php endif; ?>
                </div>
            <?php else: ?>
                <div class="koto-mhp-alert koto-mhp-alert-ok">
                    ACFフィールド確認済み（わざ・すごわざ・コトわざの3箇所すべてで <code>waza_value_min</code> / <code>waza_value_last_min</code> を検出しました）。
                </div>
            <?php endif; ?>

            <form method="post" action="" class="koto-mhp-form">
                <?php wp_nonce_field('koto_migrate_hp_attack_action', 'koto_migrate_hp_attack_nonce'); ?>
                <button type="submit" name="koto_migrate_hp_mode" value="dry_run" class="button button-secondary" <?php disabled(!$key_info['ready']); ?>>
                    Dry-Run（対象キャラを確認・DB変更なし）
                </button>
                <button type="submit" name="koto_migrate_hp_mode" value="execute" class="button button-primary" <?php disabled(!$key_info['ready']); ?>>
                    本番移行を実行（自動移行対象のみ更新）
                </button>
            </form>

            <?php if (is_array($report)): ?>
                <?php if (!empty($report['error'])): ?>
                    <div class="koto-mhp-alert koto-mhp-alert-err"><?php echo esc_html($report['error']); ?></div>
                <?php else: ?>
                    <?php $c = $report['counts']; ?>
                    <div class="koto-mhp-result <?php echo $report['dry_run'] ? 'is-dry' : 'is-done'; ?>">
                        <h3><?php echo $report['dry_run'] ? 'Dry-Run 診断結果（DBは変更されていません）' : '移行実行結果'; ?></h3>
                        <ul class="koto-mhp-summary">
                            <li>候補キャラ数（SQL抽出）: <strong><?php echo intval($c['candidates']); ?>件</strong></li>
                            <li>自動移行対象行: <strong><?php echo intval($c['ready_rows']); ?>行</strong><?php if (!$report['dry_run']): ?>（更新キャラ: <?php echo intval($c['updated_posts']); ?>件）<?php endif; ?></li>
                            <li>移行済みスキップ: <strong><?php echo intval($c['already_migrated']); ?>行</strong></li>
                            <li>要手動確認（自動変更せずスキップ）: <strong><?php echo intval($c['manual_check']); ?>行</strong></li>
                            <li>実行時間: <?php echo esc_html(number_format((float) $report['elapsed_sec'], 2)); ?>秒 / ピークメモリ: <?php echo esc_html(size_format((int) $report['peak_memory'])); ?></li>
                        </ul>

                        <?php if (!$report['dry_run'] && $c['updated_posts'] > 0): ?>
                            <p class="koto-mhp-note">更新したキャラの <code>_spec_json</code> と <code>firepower_index</code> は再計算済みです。検索結果一覧へ反映する場合は、本ページ上部の「全件を手動で再生成する」ボタンを押してください。</p>
                        <?php endif; ?>

                        <?php if (!empty($report['rows'])): ?>
                            <div class="koto-mhp-table-scroll">
                                <table class="widefat koto-mhp-table">
                                    <thead>
                                        <tr>
                                            <th>状態</th>
                                            <th>キャラクター</th>
                                            <th>対象箇所</th>
                                            <th>移行前 (min / max / last_min / last)</th>
                                            <th>移行後 (min / max / last_min / last)</th>
                                            <th>メモ・理由</th>
                                        </tr>
                                    </thead>
                                    <tbody>
                                        <?php foreach ($report['rows'] as $row): ?>
                                            <?php
                                            $st = (string) $row['status'];
                                            $st_label = ($st === 'ready') ? '自動移行' : (($st === 'already_migrated') ? '移行済み' : '要手動確認');
                                            $st_cls = ($st === 'ready') ? 'is-ready' : (($st === 'already_migrated') ? 'is-skip' : 'is-manual');
                                            $b = $row['before'];
                                            $a = $row['after'];
                                            $edit_url = admin_url('admin.php?page=koto-acf-editor&post_id=' . intval($row['post_id']));
                                            ?>
                                            <tr class="<?php echo esc_attr($st_cls); ?>">
                                                <td><span class="koto-mhp-badge <?php echo esc_attr($st_cls); ?>"><?php echo esc_html($st_label); ?></span></td>
                                                <td>
                                                    <a href="<?php echo esc_url($edit_url); ?>" target="_blank" rel="noopener noreferrer">
                                                        <?php echo esc_html($row['post_title']); ?> (#<?php echo intval($row['post_id']); ?>)
                                                    </a>
                                                </td>
                                                <td><?php echo esc_html($row['location']); ?></td>
                                                <td><code><?php echo esc_html("{$b['waza_value_min']} / {$b['waza_value']} / {$b['waza_value_last_min']} / {$b['waza_value_last']} (回:{$b['hit_count']})"); ?></code></td>
                                                <td><code><?php echo esc_html("{$a['waza_value_min']} / {$a['waza_value']} / {$a['waza_value_last_min']} / {$a['waza_value_last']}"); ?></code></td>
                                                <td><?php echo esc_html($row['reason']); ?></td>
                                            </tr>
                                        <?php endforeach; ?>
                                    </tbody>
                                </table>
                            </div>
                        <?php endif; ?>
                    </div>
                <?php endif; ?>
            <?php endif; ?>
        </section>
        <?php
    }
}
