<?php
/**
 * 管理者専用「ACF一括管理」管理画面UI
 *
 * 「キャラクター > ACF一括管理」にサブメニューを追加する（manage_options 専用）。
 */

if (!defined('ABSPATH')) exit;

add_action('admin_menu', 'koto_acf_bulk_add_admin_page');
function koto_acf_bulk_add_admin_page()
{
    $hook = add_submenu_page(
        'edit.php?post_type=character',
        'ACF一括管理',
        'ACF一括管理',
        'manage_options',
        'koto-acf-bulk-manager',
        'koto_render_acf_bulk_manager_page'
    );

    add_action('admin_enqueue_scripts', static function ($current_hook) use ($hook) {
        if ($current_hook !== $hook) {
            return;
        }
        $base_dir = __DIR__;
        $base_uri = get_stylesheet_directory_uri() . '/lib/admin/acf-bulk-manager';
        $css_path = $base_dir . '/acf-bulk-admin.css';
        $js_path  = $base_dir . '/acf-bulk-admin.js';

        if (file_exists($css_path)) {
            wp_enqueue_style(
                'koto-acf-bulk-admin',
                $base_uri . '/acf-bulk-admin.css',
                [],
                (string) filemtime($css_path)
            );
        }
        if (file_exists($js_path)) {
            wp_enqueue_script(
                'koto-acf-bulk-admin',
                $base_uri . '/acf-bulk-admin.js',
                [],
                (string) filemtime($js_path),
                true
            );
        }
    });
}

/**
 * POST 送信された conditional_logic ビルダー配列を name ベース抽象配列へ正規化する。
 *
 * @param mixed $raw_cond $_POST['cond_logic'] 等
 * @return array<int, array<int, array<string, string>>>
 */
function koto_acf_bulk_parse_posted_cond_logic($raw_cond)
{
    if (!is_array($raw_cond)) {
        return [];
    }
    $allowed_ops = ['==', '!=', '>', '<', '!=empty', '==empty'];
    $out = [];
    foreach ($raw_cond as $or_group) {
        if (!is_array($or_group)) continue;
        $rules = [];
        foreach ($or_group as $rule) {
            if (!is_array($rule)) continue;
            $fname = sanitize_key((string) ($rule['field_name'] ?? ''));
            $op = (string) ($rule['operator'] ?? '==');
            if ($fname === '' || !in_array($op, $allowed_ops, true)) {
                continue;
            }
            $item = [
                'field_name' => $fname,
                'operator'   => $op,
            ];
            if (!in_array($op, ['!=empty', '==empty'], true)) {
                $item['value'] = sanitize_text_field(wp_unslash((string) ($rule['value'] ?? '')));
            }
            $rules[] = $item;
        }
        if (!empty($rules)) {
            $out[] = $rules;
        }
    }
    return $out;
}

/**
 * 結果ログ・警告・保存ステータスを共通HTMLで出力する。
 *
 * @param array<string, mixed>|null $result 実行結果
 * @return void
 */
function koto_acf_bulk_render_result_panel($result)
{
    if (!is_array($result)) {
        return;
    }
    $is_dry = !empty($result['dry_run']);
    $ok = !empty($result['ok']);
    $title = (string) ($result['title'] ?? '処理結果');
    $logs = is_array($result['logs'] ?? null) ? $result['logs'] : [];
    $warnings = is_array($result['warnings'] ?? null) ? $result['warnings'] : [];
    $errors = is_array($result['errors'] ?? null) ? $result['errors'] : [];
    $saved = is_array($result['saved'] ?? null) ? $result['saved'] : [];
    $backup_dir = (string) ($result['backup_dir'] ?? '');

    $box_class = $ok ? ($is_dry ? 'koto-abm-result koto-abm-result-dry' : 'koto-abm-result koto-abm-result-ok') : 'koto-abm-result koto-abm-result-err';
    echo '<div class="' . esc_attr($box_class) . '">';
    echo '<h3>' . esc_html($title) . ($is_dry ? '（Dry-Run プレビュー：保存されていません）' : '') . '</h3>';

    if (!empty($errors)) {
        echo '<div class="koto-abm-alert koto-abm-alert-err"><strong>エラー:</strong><ul>';
        foreach ($errors as $err) {
            echo '<li>' . esc_html($err) . '</li>';
        }
        echo '</ul></div>';
    }
    if (!empty($warnings)) {
        echo '<div class="koto-abm-alert koto-abm-alert-warn"><strong>注意・保護スキップ:</strong><ul>';
        foreach ($warnings as $w) {
            echo '<li>' . esc_html($w) . '</li>';
        }
        echo '</ul></div>';
    }
    if (!empty($logs)) {
        echo '<p class="koto-abm-result-meta">検出・適用アクション: ' . intval(count($logs)) . '件</p>';
        echo '<ul class="koto-abm-log-list">';
        foreach ($logs as $log) {
            echo '<li>' . esc_html($log) . '</li>';
        }
        echo '</ul>';
    } else {
        echo '<p class="koto-abm-result-meta">変更対象はありませんでした。</p>';
    }
    if (!$is_dry && !empty($saved)) {
        echo '<p class="koto-abm-result-meta"><strong>DB＋acf-json 更新完了:</strong> ' . esc_html(implode(', ', $saved)) . '</p>';
    }
    if (!$is_dry && $backup_dir !== '') {
        echo '<p class="koto-abm-result-meta"><strong>自動バックアップ保存先:</strong> <code>' . esc_html($backup_dir) . '</code></p>';
    }
    echo '</div>';
}

/**
 * ACF一括管理ページのメイン描画関数。
 *
 * @return void
 */
function koto_render_acf_bulk_manager_page()
{
    if (!current_user_can('manage_options')) {
        wp_die('このページにアクセスする権限がありません。');
    }

    $families = koto_acf_bulk_get_families();
    $family_id = isset($_REQUEST['family']) ? sanitize_key(wp_unslash((string) $_REQUEST['family'])) : 'skill';
    if (!isset($families[$family_id])) {
        $family_id = 'skill';
    }
    $family_def = $families[$family_id];
    $structure_keys = array_keys($family_def['structures']);
    $structure_id = isset($_REQUEST['structure']) ? sanitize_key(wp_unslash((string) $_REQUEST['structure'])) : $structure_keys[0];
    if (!isset($family_def['structures'][$structure_id])) {
        $structure_id = $structure_keys[0];
    }
    $structure_def = $family_def['structures'][$structure_id];

    // 対象グループキーを集めて一括ロード
    $all_group_keys = [];
    foreach ($families as $f_def) {
        foreach ($f_def['targets'] as $t_def) {
            $all_group_keys[] = $t_def['group_key'];
        }
    }
    $groups = koto_acf_bulk_load_groups($all_group_keys);

    $action_result = null;

    // POSTアクション処理
    if (isset($_POST['koto_abm_action']) && check_admin_referer('koto_acf_bulk_action', 'koto_acf_bulk_nonce')) {
        $action = sanitize_key(wp_unslash((string) $_POST['koto_abm_action']));
        $exec_mode = sanitize_key(wp_unslash((string) ($_POST['exec_mode'] ?? 'dry_run')));
        $is_dry_run = ($exec_mode !== 'apply');

        if ($action === 'hp_preset') {
            $res = koto_acf_bulk_apply_hp_attack_preset_to_groups($groups);
            $save_res = ['ok' => true, 'backup_dir' => '', 'saved' => [], 'errors' => []];
            if (!$is_dry_run && !empty($res['changed_group_keys'])) {
                $save_res = koto_acf_bulk_save_groups_to_db_and_json($res['groups'], $res['changed_group_keys']);
                if ($save_res['ok']) {
                    $groups = koto_acf_bulk_load_groups($all_group_keys);
                }
            }
            $action_result = [
                'title'      => 'HP依存攻撃 最小倍率フィールド一括セットアップ',
                'dry_run'    => $is_dry_run,
                'ok'         => $save_res['ok'],
                'logs'       => $res['logs'],
                'warnings'   => $res['warnings'],
                'errors'     => $save_res['errors'],
                'saved'      => $save_res['saved'],
                'backup_dir' => $save_res['backup_dir'],
            ];
        } elseif ($action === 'union_sync') {
            $sync_fields_raw = isset($_POST['sync_fields']) && is_array($_POST['sync_fields']) ? wp_unslash($_POST['sync_fields']) : [];
            $sync_fields = array_values(array_filter(array_map('sanitize_text_field', $sync_fields_raw)));
            $sync_choices = !empty($_POST['sync_choices_union']);

            if (empty($sync_fields)) {
                $action_result = [
                    'title'    => '不足フィールド同期（非破壊・和集合）',
                    'dry_run'  => $is_dry_run,
                    'ok'       => false,
                    'logs'     => [],
                    'warnings' => ['同期対象のフィールドに1つ以上チェックを入れてください。'],
                    'errors'   => [],
                ];
            } else {
                $res = koto_acf_bulk_apply_union_sync($groups, $family_id, $structure_id, $sync_fields, $sync_choices);
                $save_res = ['ok' => true, 'backup_dir' => '', 'saved' => [], 'errors' => []];
                if (!$is_dry_run && !empty($res['changed_group_keys'])) {
                    $save_res = koto_acf_bulk_save_groups_to_db_and_json($res['groups'], $res['changed_group_keys']);
                    if ($save_res['ok']) {
                        $groups = koto_acf_bulk_load_groups($all_group_keys);
                    }
                }
                $action_result = [
                    'title'      => '不足フィールド同期（非破壊・和集合）',
                    'dry_run'    => $is_dry_run,
                    'ok'         => $save_res['ok'],
                    'logs'       => $res['logs'],
                    'warnings'   => $res['warnings'],
                    'errors'     => $save_res['errors'],
                    'saved'      => $save_res['saved'],
                    'backup_dir' => $save_res['backup_dir'],
                ];
            }
        } elseif ($action === 'add_field') {
            $target_ids_raw = isset($_POST['target_ids']) && is_array($_POST['target_ids']) ? wp_unslash($_POST['target_ids']) : [];
            $target_ids = array_values(array_filter(array_map('sanitize_key', $target_ids_raw)));
            $spec = [
                'name'              => trim(wp_unslash((string) ($_POST['new_name'] ?? ''))),
                'label'             => trim(wp_unslash((string) ($_POST['new_label'] ?? ''))),
                'type'              => sanitize_key(wp_unslash((string) ($_POST['new_type'] ?? 'text'))),
                'instructions'      => wp_unslash((string) ($_POST['new_instructions'] ?? '')),
                'default_value'     => wp_unslash((string) ($_POST['new_default_value'] ?? '')),
                'insert_mode'       => sanitize_key(wp_unslash((string) ($_POST['new_insert_mode'] ?? 'end'))),
                'anchor_name'       => sanitize_text_field(wp_unslash((string) ($_POST['new_anchor_name'] ?? ''))),
                'choices'           => koto_acf_bulk_parse_choices_text(wp_unslash((string) ($_POST['new_choices'] ?? ''))),
                'multiple'          => !empty($_POST['new_multiple']),
                'return_format'     => sanitize_key(wp_unslash((string) ($_POST['new_return_format'] ?? 'value'))),
                'taxonomy'          => sanitize_key(wp_unslash((string) ($_POST['new_taxonomy'] ?? 'attribute'))),
                'field_type'        => sanitize_key(wp_unslash((string) ($_POST['new_field_type'] ?? 'checkbox'))),
                'conditional_logic' => koto_acf_bulk_parse_posted_cond_logic($_POST['new_cond'] ?? []),
            ];

            if (empty($target_ids)) {
                $action_result = [
                    'title'    => 'サブフィールド新規一括追加',
                    'dry_run'  => $is_dry_run,
                    'ok'       => false,
                    'logs'     => [],
                    'warnings' => ['書き込み先を1箇所以上チェックしてください。'],
                    'errors'   => [],
                ];
            } else {
                $res = koto_acf_bulk_apply_add_field($groups, $family_id, $structure_id, $target_ids, $spec);
                $save_res = ['ok' => true, 'backup_dir' => '', 'saved' => [], 'errors' => []];
                if (!$is_dry_run && !empty($res['changed_group_keys'])) {
                    $save_res = koto_acf_bulk_save_groups_to_db_and_json($res['groups'], $res['changed_group_keys']);
                    if ($save_res['ok']) {
                        $groups = koto_acf_bulk_load_groups($all_group_keys);
                    }
                }
                $action_result = [
                    'title'      => 'サブフィールド新規一括追加',
                    'dry_run'    => $is_dry_run,
                    'ok'         => $save_res['ok'] && !empty($res['logs']),
                    'logs'       => $res['logs'],
                    'warnings'   => $res['warnings'],
                    'errors'     => $save_res['errors'],
                    'saved'      => $save_res['saved'],
                    'backup_dir' => $save_res['backup_dir'],
                ];
            }
        } elseif ($action === 'update_field') {
            $target_ids_raw = isset($_POST['upd_target_ids']) && is_array($_POST['upd_target_ids']) ? wp_unslash($_POST['upd_target_ids']) : [];
            $target_ids = array_values(array_filter(array_map('sanitize_key', $target_ids_raw)));
            $field_name = sanitize_text_field(wp_unslash((string) ($_POST['upd_field_name'] ?? '')));
            $updates = [
                'update_label'        => !empty($_POST['upd_do_label']),
                'label'               => wp_unslash((string) ($_POST['upd_label'] ?? '')),
                'update_instructions' => !empty($_POST['upd_do_instructions']),
                'instructions'        => wp_unslash((string) ($_POST['upd_instructions'] ?? '')),
                'update_choices'      => !empty($_POST['upd_do_choices']),
                'choices_mode'        => sanitize_key(wp_unslash((string) ($_POST['upd_choices_mode'] ?? 'merge'))),
                'choices'             => koto_acf_bulk_parse_choices_text(wp_unslash((string) ($_POST['upd_choices'] ?? ''))),
                'update_cond'         => !empty($_POST['upd_do_cond']),
                'conditional_logic'   => koto_acf_bulk_parse_posted_cond_logic($_POST['upd_cond'] ?? []),
            ];

            if (empty($target_ids) || $field_name === '') {
                $action_result = [
                    'title'    => '既存サブフィールド一括更新',
                    'dry_run'  => $is_dry_run,
                    'ok'       => false,
                    'logs'     => [],
                    'warnings' => ['更新対象フィールドと書き込み先を指定してください。'],
                    'errors'   => [],
                ];
            } else {
                $res = koto_acf_bulk_apply_update_field($groups, $family_id, $structure_id, $target_ids, $field_name, $updates);
                $save_res = ['ok' => true, 'backup_dir' => '', 'saved' => [], 'errors' => []];
                if (!$is_dry_run && !empty($res['changed_group_keys'])) {
                    $save_res = koto_acf_bulk_save_groups_to_db_and_json($res['groups'], $res['changed_group_keys']);
                    if ($save_res['ok']) {
                        $groups = koto_acf_bulk_load_groups($all_group_keys);
                    }
                }
                $action_result = [
                    'title'      => '既存サブフィールド一括更新',
                    'dry_run'    => $is_dry_run,
                    'ok'         => $save_res['ok'],
                    'logs'       => $res['logs'],
                    'warnings'   => $res['warnings'],
                    'errors'     => $save_res['errors'],
                    'saved'      => $save_res['saved'],
                    'backup_dir' => $save_res['backup_dir'],
                ];
            }
        }
    }

    // 最新の状態からマトリクスを構築
    $matrix = koto_acf_bulk_build_matrix($family_id, $structure_id, $groups);
    $skill_matrix = koto_acf_bulk_build_matrix('skill', 'sugo_detail_loop', $groups);
    $hp_min_ready = isset($skill_matrix['fields']['waza_value_min']) && empty($skill_matrix['fields']['waza_value_min']['missing_in']);
    $hp_last_min_ready = isset($skill_matrix['fields']['waza_value_last_min']) && empty($skill_matrix['fields']['waza_value_last_min']['missing_in']);
    $hp_preset_done = ($hp_min_ready && $hp_last_min_ready);

    // JS用の既存フィールドメタデータ
    $fields_js_payload = [];
    foreach ($matrix['union_names'] as $fn) {
        $row = $matrix['fields'][$fn];
        $allowed_targets = [];
        foreach (array_keys($matrix['targets']) as $tid) {
            $prot = koto_acf_bulk_get_field_protection($family_def, $structure_def, $fn, $tid);
            if ($prot['allowed']) {
                $allowed_targets[] = $tid;
            }
        }
        $fields_js_payload[$fn] = [
            'name'            => $fn,
            'label'           => $row['label'],
            'type'            => $row['type'],
            'instructions'    => $row['instructions'],
            'choices_text'    => koto_acf_bulk_format_choices_text($row['choices_union']),
            'has_choices'     => in_array($row['type'], ['select', 'checkbox', 'radio'], true),
            'sample_cond'     => $row['sample_cond'],
            'protected'       => $row['protected'],
            'protect_reason'  => $row['protect_reason'],
            'allowed_targets' => $allowed_targets,
        ];
    }

    $sibling_options = [];
    foreach ($matrix['union_names'] as $fn) {
        $sibling_options[$fn] = $matrix['fields'][$fn]['label'] . ' (' . $fn . ')';
    }
    $page_url = admin_url('edit.php?post_type=character&page=koto-acf-bulk-manager');
    $json_page_url = admin_url('edit.php?post_type=character&page=koto-json-reform');
    ?>
    <div class="wrap koto-abm-wrap" data-fields-json="<?php echo esc_attr(wp_json_encode($fields_js_payload, JSON_UNESCAPED_UNICODE)); ?>" data-siblings-json="<?php echo esc_attr(wp_json_encode($sibling_options, JSON_UNESCAPED_UNICODE)); ?>">
        <div class="koto-abm-header">
            <div>
                <h1>ACF一括管理（管理者専用）</h1>
                <p class="koto-abm-lead">わざ系・とくせい系の重複リピーターに対し、<strong>既存フィールド・固有キーを絶対に失わない非破壊・和集合マージ</strong>で同期・追加・更新を行い、バックアップ作成のうえ DB と <code>acf-json</code> へ同時反映します。</p>
            </div>
            <div class="koto-abm-header-note">
                バックアップ先: <code>uploads/koto-acf-backups/</code><br>
                データ移行: <a href="<?php echo esc_url($json_page_url); ?>">検索用JSON生成ページ</a>
            </div>
        </div>

        <?php koto_acf_bulk_render_result_panel($action_result); ?>

        <!-- グループ・サブ構造選択 -->
        <div class="koto-abm-card koto-abm-selector-card">
            <div class="koto-abm-family-tabs">
                <?php foreach ($families as $fid => $fdef): ?>
                    <?php
                    $first_st = array_key_first($fdef['structures']);
                    $tab_url = add_query_arg(['family' => $fid, 'structure' => $first_st], $page_url);
                    $active_cls = ($fid === $family_id) ? 'is-active' : '';
                    ?>
                    <a class="koto-abm-tab <?php echo esc_attr($active_cls); ?>" href="<?php echo esc_url($tab_url); ?>">
                        <?php echo esc_html($fdef['label']); ?>
                    </a>
                <?php endforeach; ?>
            </div>
            <form method="get" action="<?php echo esc_url(admin_url('edit.php')); ?>" class="koto-abm-structure-form">
                <input type="hidden" name="post_type" value="character">
                <input type="hidden" name="page" value="koto-acf-bulk-manager">
                <input type="hidden" name="family" value="<?php echo esc_attr($family_id); ?>">
                <label for="koto-abm-structure-select">対象サブ構造:</label>
                <select id="koto-abm-structure-select" name="structure">
                    <?php foreach ($family_def['structures'] as $sid => $sdef): ?>
                        <option value="<?php echo esc_attr($sid); ?>" <?php selected($sid, $structure_id); ?>>
                            <?php echo esc_html($sdef['label']); ?>
                        </option>
                    <?php endforeach; ?>
                </select>
                <button type="submit" class="button">切替</button>
                <span class="koto-abm-desc"><?php echo esc_html($family_def['description']); ?></span>
            </form>
        </div>

        <!-- HP依存攻撃 最小倍率フィールド 一括セットアッププリセット -->
        <div class="koto-abm-card koto-abm-preset-card">
            <div class="koto-abm-preset-head">
                <div>
                    <h2>HP依存攻撃 最小倍率フィールド一括セットアップ</h2>
                    <p>わざ・すごわざ・コトわざの3箇所（<code>sugo_detail_loop</code>）に <code>waza_value_min</code> / <code>waza_value_last_min</code> を非破壊追加し、既存の <code>waza_value_last</code> の表示条件を <code>hit_count &gt; 1</code> のみに統一します。</p>
                </div>
                <span class="koto-abm-badge <?php echo $hp_preset_done ? 'koto-abm-badge-ok' : 'koto-abm-badge-warn'; ?>">
                    <?php echo $hp_preset_done ? '追加済み' : '未適用'; ?>
                </span>
            </div>
            <form method="post" action="" class="koto-abm-inline-form">
                <?php wp_nonce_field('koto_acf_bulk_action', 'koto_acf_bulk_nonce'); ?>
                <input type="hidden" name="family" value="<?php echo esc_attr($family_id); ?>">
                <input type="hidden" name="structure" value="<?php echo esc_attr($structure_id); ?>">
                <input type="hidden" name="koto_abm_action" value="hp_preset">
                <button type="submit" name="exec_mode" value="dry_run" class="button button-secondary">Dry-Run プレビュー</button>
                <button type="submit" name="exec_mode" value="apply" class="button button-primary koto-abm-confirm-apply" data-confirm-msg="わざ・すごわざ・コトわざの3箇所にHP依存最小倍率フィールドを適用し、DBとacf-jsonへ即時反映します。バックアップは自動作成されます。よろしいですか？">DB＋acf-json に一括適用</button>
            </form>
        </div>

        <!-- セクション1: フィールド横断マトリクス＆不足フィールド同期 -->
        <div class="koto-abm-card">
            <h2>1. フィールド横断マトリクス ＆ 不足フィールド同期（非破壊・和集合）</h2>
            <p class="koto-abm-hint">どれかの箇所にだけ存在する項目を不足箇所へコピーします。<strong>既存フィールドや固有保護項目（祝福専用・通常専用・コトわざ固有など）は絶対に削除・上書きされません。</strong></p>

            <form method="post" action="">
                <?php wp_nonce_field('koto_acf_bulk_action', 'koto_acf_bulk_nonce'); ?>
                <input type="hidden" name="family" value="<?php echo esc_attr($family_id); ?>">
                <input type="hidden" name="structure" value="<?php echo esc_attr($structure_id); ?>">
                <input type="hidden" name="koto_abm_action" value="union_sync">

                <div class="koto-abm-table-toolbar">
                    <button type="button" class="button koto-abm-check-diff-fields">差分あり項目をすべて選択</button>
                    <button type="button" class="button koto-abm-uncheck-all-sync">選択解除</button>
                    <label class="koto-abm-checkbox-inline">
                        <input type="checkbox" name="sync_choices_union" value="1" checked>
                        選択肢（<code>choices</code>）の差分も全箇所の和集合で統一する（既存選択肢は削除しません）
                    </label>
                </div>

                <div class="koto-abm-table-scroll">
                    <table class="widefat koto-abm-matrix-table">
                        <thead>
                            <tr>
                                <th class="col-check">同期</th>
                                <th>フィールド名 (name)</th>
                                <th>ラベル / 型</th>
                                <?php foreach ($matrix['targets'] as $tid => $tinfo): ?>
                                    <th class="col-target"><?php echo esc_html($tinfo['label']); ?></th>
                                <?php endforeach; ?>
                                <th>差分・保護メモ</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php foreach ($matrix['union_names'] as $fname): ?>
                                <?php
                                $row = $matrix['fields'][$fname];
                                $has_missing = !empty($row['missing_in']);
                                $has_diff = ($has_missing || $row['has_choice_diff']);
                                $can_sync = ($has_missing || $row['has_choice_diff']);
                                $tr_class = $has_missing ? 'is-missing-row' : ($row['has_choice_diff'] ? 'is-choice-diff' : '');
                                ?>
                                <tr class="<?php echo esc_attr($tr_class); ?>">
                                    <td class="col-check">
                                        <?php if ($can_sync): ?>
                                            <input type="checkbox" class="koto-abm-sync-cb" name="sync_fields[]" value="<?php echo esc_attr($fname); ?>" data-has-diff="1">
                                        <?php else: ?>
                                            <span class="koto-abm-muted">-</span>
                                        <?php endif; ?>
                                    </td>
                                    <td><code><?php echo esc_html($fname); ?></code></td>
                                    <td>
                                        <?php echo esc_html($row['label']); ?>
                                        <span class="koto-abm-type-tag"><?php echo esc_html($row['type']); ?></span>
                                    </td>
                                    <?php foreach ($matrix['targets'] as $tid => $tinfo): ?>
                                        <td class="col-target">
                                            <?php if (isset($row['present_in'][$tid])): ?>
                                                <span class="koto-abm-cell-ok">○</span>
                                            <?php elseif (in_array($tid, $row['blocked_in'], true)): ?>
                                                <span class="koto-abm-cell-prot" title="<?php echo esc_attr($row['protect_reason']); ?>">保護</span>
                                            <?php else: ?>
                                                <span class="koto-abm-cell-miss">不足</span>
                                            <?php endif; ?>
                                        </td>
                                    <?php endforeach; ?>
                                    <td class="col-note">
                                        <?php if ($has_missing): ?>
                                            <span class="koto-abm-badge koto-abm-badge-warn">不足 <?php echo intval(count($row['missing_in'])); ?>箇所</span>
                                        <?php endif; ?>
                                        <?php if ($row['has_choice_diff']): ?>
                                            <span class="koto-abm-badge koto-abm-badge-info">選択肢差あり</span>
                                        <?php endif; ?>
                                        <?php if ($row['protected']): ?>
                                            <span class="koto-abm-badge koto-abm-badge-prot">固有保護</span>
                                            <span class="koto-abm-note-text"><?php echo esc_html($row['protect_reason']); ?></span>
                                        <?php endif; ?>
                                        <?php if (!$has_missing && !$row['has_choice_diff'] && !$row['protected']): ?>
                                            <span class="koto-abm-muted">一致</span>
                                        <?php endif; ?>
                                    </td>
                                </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>

                <div class="koto-abm-actions">
                    <button type="submit" name="exec_mode" value="dry_run" class="button button-secondary">Dry-Run で差分確認</button>
                    <button type="submit" name="exec_mode" value="apply" class="button button-primary koto-abm-confirm-apply" data-confirm-msg="選択した項目の不足箇所への追加（およびチェック時は選択肢の和集合マージ）をDBとacf-jsonへ即時反映します。よろしいですか？">選択項目を非破壊同期（DB＋acf-json）</button>
                </div>
            </form>
        </div>

        <!-- セクション2: サブフィールド新規一括追加 -->
        <div class="koto-abm-card">
            <h2>2. サブフィールド新規一括追加</h2>
            <p class="koto-abm-hint">指定した書き込み先へ新しいサブフィールドを一括追加します。表示条件の参照先は兄弟フィールド名から各箇所固有の <code>field_xxxx</code> キーへ自動変換されます。</p>

            <form method="post" action="" class="koto-abm-form">
                <?php wp_nonce_field('koto_acf_bulk_action', 'koto_acf_bulk_nonce'); ?>
                <input type="hidden" name="family" value="<?php echo esc_attr($family_id); ?>">
                <input type="hidden" name="structure" value="<?php echo esc_attr($structure_id); ?>">
                <input type="hidden" name="koto_abm_action" value="add_field">

                <div class="koto-abm-field-row">
                    <span class="koto-abm-label">書き込み先</span>
                    <div class="koto-abm-control">
                        <div class="koto-abm-target-buttons">
                            <button type="button" class="button koto-abm-select-targets" data-scope="all" data-container="add-targets">全選択</button>
                            <?php if ($family_id === 'trait'): ?>
                                <button type="button" class="button koto-abm-select-targets" data-scope="normal" data-container="add-targets">通常系4箇所のみ</button>
                                <button type="button" class="button koto-abm-select-targets" data-scope="blessing" data-container="add-targets">祝福系2箇所のみ</button>
                            <?php endif; ?>
                            <button type="button" class="button koto-abm-select-targets" data-scope="none" data-container="add-targets">解除</button>
                        </div>
                        <div class="koto-abm-target-checks" id="add-targets">
                            <?php foreach ($matrix['targets'] as $tid => $tinfo): ?>
                                <label class="koto-abm-checkbox-inline">
                                    <input type="checkbox" name="target_ids[]" value="<?php echo esc_attr($tid); ?>" data-variant="<?php echo esc_attr($tinfo['variant']); ?>" checked>
                                    <?php echo esc_html($tinfo['label']); ?>
                                </label>
                            <?php endforeach; ?>
                        </div>
                    </div>
                </div>

                <div class="koto-abm-grid-2">
                    <div class="koto-abm-field-row">
                        <label class="koto-abm-label" for="new_name">フィールド名 (name)</label>
                        <input id="new_name" name="new_name" type="text" class="regular-text" placeholder="例: waza_value_min" required pattern="[a-zA-Z_][a-zA-Z0-9_]*">
                    </div>
                    <div class="koto-abm-field-row">
                        <label class="koto-abm-label" for="new_label">ラベル (label)</label>
                        <input id="new_label" name="new_label" type="text" class="regular-text" placeholder="例: 最小倍率（HP依存）" required>
                    </div>
                    <div class="koto-abm-field-row">
                        <label class="koto-abm-label" for="new_type">フィールド型 (type)</label>
                        <select id="new_type" name="new_type" class="koto-abm-type-select" data-prefix="new">
                            <option value="text">text（テキスト）</option>
                            <option value="number">number（数値）</option>
                            <option value="textarea">textarea（複数行テキスト）</option>
                            <option value="select">select（プルダウン）</option>
                            <option value="checkbox">checkbox（チェックボックス）</option>
                            <option value="radio">radio（ラジオボタン）</option>
                            <option value="true_false">true_false（真偽値）</option>
                            <option value="taxonomy">taxonomy（タクソノミー）</option>
                        </select>
                    </div>
                    <div class="koto-abm-field-row">
                        <label class="koto-abm-label" for="new_default_value">初期値</label>
                        <input id="new_default_value" name="new_default_value" type="text" class="regular-text" value="">
                    </div>
                </div>

                <div class="koto-abm-field-row">
                    <label class="koto-abm-label" for="new_instructions">説明文 (instructions)</label>
                    <textarea id="new_instructions" name="new_instructions" rows="2" class="large-text"></textarea>
                </div>

                <div class="koto-abm-grid-2">
                    <div class="koto-abm-field-row">
                        <label class="koto-abm-label" for="new_insert_mode">挿入位置</label>
                        <select id="new_insert_mode" name="new_insert_mode">
                            <option value="end">末尾に追加</option>
                            <option value="start">先頭（アコーディオン直後）に追加</option>
                            <option value="before">指定フィールドの直前</option>
                            <option value="after">指定フィールドの直後</option>
                        </select>
                    </div>
                    <div class="koto-abm-field-row">
                        <label class="koto-abm-label" for="new_anchor_name">基準フィールド（直前／直後選択時）</label>
                        <select id="new_anchor_name" name="new_anchor_name">
                            <option value="">（指定なし）</option>
                            <?php foreach ($sibling_options as $fn => $flabel): ?>
                                <option value="<?php echo esc_attr($fn); ?>"><?php echo esc_html($flabel); ?></option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                </div>

                <div class="koto-abm-type-extra is-hidden" data-for-prefix="new" data-types="select,checkbox,radio">
                    <div class="koto-abm-field-row">
                        <label class="koto-abm-label" for="new_choices">選択肢 (1行1項目: <code>value : label</code>)</label>
                        <textarea id="new_choices" name="new_choices" rows="4" class="large-text" placeholder="hp_up : 残りHPが多いほど上昇&#10;hp_down : 残りHPが少ないほど上昇"></textarea>
                    </div>
                    <div class="koto-abm-grid-2">
                        <div class="koto-abm-field-row">
                            <label class="koto-abm-label" for="new_return_format">返り値形式</label>
                            <select id="new_return_format" name="new_return_format">
                                <option value="value">value</option>
                                <option value="label">label</option>
                                <option value="array">array</option>
                            </select>
                        </div>
                        <div class="koto-abm-field-row">
                            <label class="koto-abm-checkbox-inline">
                                <input type="checkbox" name="new_multiple" value="1">
                                複数選択を許可（select時）
                            </label>
                        </div>
                    </div>
                </div>

                <div class="koto-abm-type-extra is-hidden" data-for-prefix="new" data-types="taxonomy">
                    <div class="koto-abm-grid-2">
                        <div class="koto-abm-field-row">
                            <label class="koto-abm-label" for="new_taxonomy">タクソノミースラッグ</label>
                            <input id="new_taxonomy" name="new_taxonomy" type="text" class="regular-text" value="attribute">
                        </div>
                        <div class="koto-abm-field-row">
                            <label class="koto-abm-label" for="new_field_type">入力形式</label>
                            <select id="new_field_type" name="new_field_type">
                                <option value="checkbox">checkbox</option>
                                <option value="multi_select">multi_select</option>
                                <option value="select">select</option>
                                <option value="radio">radio</option>
                            </select>
                        </div>
                    </div>
                </div>

                <div class="koto-abm-field-row">
                    <span class="koto-abm-label">表示条件 (OR × AND)</span>
                    <div class="koto-abm-control">
                        <div class="koto-abm-cond-builder" id="new-cond-builder" data-input-name="new_cond"></div>
                        <button type="button" class="button koto-abm-add-or-group" data-builder="new-cond-builder">+ 条件グループ（OR）を追加</button>
                    </div>
                </div>

                <div class="koto-abm-actions">
                    <button type="submit" name="exec_mode" value="dry_run" class="button button-secondary">Dry-Run で追加内容確認</button>
                    <button type="submit" name="exec_mode" value="apply" class="button button-primary koto-abm-confirm-apply" data-confirm-msg="選択した書き込み先へ新規サブフィールドを追加し、DBとacf-jsonへ即時反映します。よろしいですか？">一括追加を実行（DB＋acf-json）</button>
                </div>
            </form>
        </div>

        <!-- セクション3: 既存サブフィールドの一括更新 -->
        <div class="koto-abm-card">
            <h2>3. 既存サブフィールドの一括更新（チェックした属性のみ更新）</h2>
            <p class="koto-abm-hint">チェックを入れた属性だけを複数箇所へ反映します。選択肢（<code>choices</code>）はデフォルトで<strong>非破壊マージ（既存選択肢を残して追加）</strong>です。</p>

            <form method="post" action="" class="koto-abm-form">
                <?php wp_nonce_field('koto_acf_bulk_action', 'koto_acf_bulk_nonce'); ?>
                <input type="hidden" name="family" value="<?php echo esc_attr($family_id); ?>">
                <input type="hidden" name="structure" value="<?php echo esc_attr($structure_id); ?>">
                <input type="hidden" name="koto_abm_action" value="update_field">

                <div class="koto-abm-field-row">
                    <label class="koto-abm-label" for="upd_field_name">更新対象フィールド</label>
                    <select id="upd_field_name" name="upd_field_name" class="regular-text" required>
                        <option value="">-- 選択してください --</option>
                        <?php foreach ($sibling_options as $fn => $flabel): ?>
                            <option value="<?php echo esc_attr($fn); ?>"><?php echo esc_html($flabel); ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>

                <div class="koto-abm-alert koto-abm-alert-warn is-hidden" id="upd-protect-notice"></div>

                <div class="koto-abm-field-row">
                    <span class="koto-abm-label">書き込み先</span>
                    <div class="koto-abm-control">
                        <div class="koto-abm-target-buttons">
                            <button type="button" class="button koto-abm-select-targets" data-scope="all" data-container="upd-targets">全選択</button>
                            <?php if ($family_id === 'trait'): ?>
                                <button type="button" class="button koto-abm-select-targets" data-scope="normal" data-container="upd-targets">通常系4箇所のみ</button>
                                <button type="button" class="button koto-abm-select-targets" data-scope="blessing" data-container="upd-targets">祝福系2箇所のみ</button>
                            <?php endif; ?>
                            <button type="button" class="button koto-abm-select-targets" data-scope="none" data-container="upd-targets">解除</button>
                        </div>
                        <div class="koto-abm-target-checks" id="upd-targets">
                            <?php foreach ($matrix['targets'] as $tid => $tinfo): ?>
                                <label class="koto-abm-checkbox-inline">
                                    <input type="checkbox" name="upd_target_ids[]" value="<?php echo esc_attr($tid); ?>" data-variant="<?php echo esc_attr($tinfo['variant']); ?>" checked>
                                    <?php echo esc_html($tinfo['label']); ?>
                                </label>
                            <?php endforeach; ?>
                        </div>
                    </div>
                </div>

                <div class="koto-abm-update-block">
                    <label class="koto-abm-update-toggle">
                        <input type="checkbox" name="upd_do_label" value="1"> ラベルを更新
                    </label>
                    <input type="text" id="upd_label" name="upd_label" class="regular-text" placeholder="新しいラベル">
                </div>

                <div class="koto-abm-update-block">
                    <label class="koto-abm-update-toggle">
                        <input type="checkbox" name="upd_do_instructions" value="1"> 説明文を更新
                    </label>
                    <textarea id="upd_instructions" name="upd_instructions" rows="2" class="large-text"></textarea>
                </div>

                <div class="koto-abm-update-block">
                    <label class="koto-abm-update-toggle">
                        <input type="checkbox" name="upd_do_choices" value="1"> 選択肢 (choices) を更新
                    </label>
                    <div class="koto-abm-radio-row">
                        <label><input type="radio" name="upd_choices_mode" value="merge" checked> 非破壊マージ（既存全選択肢を保持＋入力値を追加）</label>
                        <label><input type="radio" name="upd_choices_mode" value="replace"> 入力値で置換（注意：未記載の選択肢は消えます）</label>
                    </div>
                    <textarea id="upd_choices" name="upd_choices" rows="5" class="large-text" placeholder="value : label"></textarea>
                </div>

                <div class="koto-abm-update-block">
                    <label class="koto-abm-update-toggle">
                        <input type="checkbox" name="upd_do_cond" value="1"> 表示条件 (conditional_logic) を更新
                    </label>
                    <div class="koto-abm-cond-builder" id="upd-cond-builder" data-input-name="upd_cond"></div>
                    <button type="button" class="button koto-abm-add-or-group" data-builder="upd-cond-builder">+ 条件グループ（OR）を追加</button>
                </div>

                <div class="koto-abm-actions">
                    <button type="submit" name="exec_mode" value="dry_run" class="button button-secondary">Dry-Run で更新内容確認</button>
                    <button type="submit" name="exec_mode" value="apply" class="button button-primary koto-abm-confirm-apply" data-confirm-msg="チェックした属性を選択箇所へ一括更新し、DBとacf-jsonへ即時反映します。よろしいですか？">一括更新を実行（DB＋acf-json）</button>
                </div>
            </form>
        </div>
    </div>
    <?php
}
