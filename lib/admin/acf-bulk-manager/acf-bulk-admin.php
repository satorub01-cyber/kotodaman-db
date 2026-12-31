<?php
/**
 * 管理者専用「ACF一括管理」管理画面UI
 *
 * 管理画面左サイドバー（DBエディタ直下）に独立メニュー「ACF一括管理」を追加する（manage_options 専用）。
 * 3タブ構成: フィールド編集（ACF標準UI） / 同期・差分マトリクス / プリセット
 */

if (!defined('ABSPATH')) exit;

/**
 * リクエストパラメータから現在のタブ・グループ・サブ構造・表示ベース箇所を解決する。
 *
 * @return array{tab: string, family_id: string, structure_id: string, base_target: string, families: array<string, mixed>, family_def: array<string, mixed>, structure_def: array<string, mixed>}
 */
function koto_acf_bulk_resolve_context()
{
    $allowed_tabs = ['edit', 'sync', 'preset'];
    $tab = isset($_REQUEST['tab']) ? sanitize_key(wp_unslash((string) $_REQUEST['tab'])) : 'edit';
    if (!in_array($tab, $allowed_tabs, true)) {
        $tab = 'edit';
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

    $default_base = koto_acf_bulk_get_default_base_target($family_id);
    $base_target = isset($_REQUEST['base_target']) ? sanitize_key(wp_unslash((string) $_REQUEST['base_target'])) : $default_base;
    if (!isset($structure_def['paths'][$base_target])) {
        $base_target = isset($structure_def['paths'][$default_base])
            ? $default_base
            : (string) array_key_first($structure_def['paths']);
    }

    return [
        'tab'           => $tab,
        'family_id'     => $family_id,
        'structure_id'  => $structure_id,
        'base_target'   => $base_target,
        'families'      => $families,
        'family_def'    => $family_def,
        'structure_def' => $structure_def,
    ];
}

add_action('admin_menu', 'koto_acf_bulk_add_admin_page');
function koto_acf_bulk_add_admin_page()
{
    $hook = add_menu_page(
        'ACF一括管理',
        'ACF一括管理',
        'manage_options',
        'koto-acf-bulk-manager',
        'koto_render_acf_bulk_manager_page',
        'dashicons-forms',
        31
    );

    add_action('load-' . $hook, 'koto_acf_bulk_on_load_page');

    add_action('admin_enqueue_scripts', static function ($current_hook) use ($hook) {
        if ($current_hook !== $hook) {
            return;
        }
        $base_dir = __DIR__;
        $base_uri = get_stylesheet_directory_uri() . '/lib/admin/acf-bulk-manager';
        $css_path = $base_dir . '/acf-bulk-admin.css';
        $js_path  = $base_dir . '/acf-bulk-admin.js';

        if (file_exists($css_path)) {
            $css_deps = wp_style_is('acf-field-group', 'enqueued') ? ['acf-field-group'] : [];
            wp_enqueue_style(
                'koto-acf-bulk-admin',
                $base_uri . '/acf-bulk-admin.css',
                $css_deps,
                (string) filemtime($css_path)
            );
        }
        if (file_exists($js_path)) {
            $js_deps = ['jquery'];
            if (wp_script_is('acf-field-group', 'enqueued')) {
                $js_deps[] = 'acf-field-group';
            }
            wp_enqueue_script(
                'koto-acf-bulk-admin',
                $base_uri . '/acf-bulk-admin.js',
                $js_deps,
                (string) filemtime($js_path),
                true
            );
        }
    }, 20);
}

/**
 * ページロード時の初期化（edit タブ時に ACF 標準UI アセットをロード）。
 *
 * @return void
 */
function koto_acf_bulk_on_load_page()
{
    $ctx = koto_acf_bulk_resolve_context();
    if ($ctx['tab'] !== 'edit' || !function_exists('acf_enqueue_scripts')) {
        return;
    }

    add_filter('admin_body_class', static function ($classes) {
        return $classes . ' acf-admin-page acf-internal-post-type acf-admin-single-field-group koto-abm-native-acf';
    });

    acf_enqueue_scripts();

    add_action('acf/input/admin_enqueue_scripts', 'koto_acf_bulk_enqueue_native_acf_assets');
}

/**
 * ACF PRO 標準フィールドグループ編集UIの CSS/JS・ローカライズデータを読み込む。
 *
 * @return void
 */
function koto_acf_bulk_enqueue_native_acf_assets()
{
    wp_dequeue_script('autosave');
    wp_enqueue_script('jquery-ui-sortable');
    wp_enqueue_style('acf-field-group');
    wp_enqueue_script('acf-field-group');

    if (wp_style_is('acf-pro-field-group', 'registered')) {
        wp_enqueue_style('acf-pro-field-group');
    }
    if (wp_script_is('acf-pro-field-group', 'registered')) {
        wp_enqueue_script('acf-pro-field-group');
    }

    if (function_exists('acf_localize_text')) {
        acf_localize_text([
            'The string "field_" may not be used at the start of a field name' => esc_html__('The string "field_" may not be used at the start of a field name', 'acf'),
            'This field cannot be moved until its changes have been saved'     => esc_html__('This field cannot be moved until its changes have been saved', 'acf'),
            'Field group title is required'                                    => esc_html__('Field group title is required', 'acf'),
            'Move field group to trash?'                                       => esc_html__('Move field group to trash?', 'acf'),
            'No toggle fields available'                                       => esc_html__('No toggle fields available', 'acf'),
            'Move Custom Field'                                                => esc_html__('Move Custom Field', 'acf'),
            'Field moved to other group'                                       => esc_html__('Field moved to other group', 'acf'),
            'Field groups linked successfully.'                                => esc_html__('Field groups linked successfully.', 'acf'),
            'Checked'                                                          => esc_html__('Checked', 'acf'),
            '(no label)'                                                       => esc_html__('(no label)', 'acf'),
            '(this field)'                                                     => esc_html__('(this field)', 'acf'),
            'copy'                                                             => esc_html__('copy', 'acf'),
            'or'                                                               => esc_html__('or', 'acf'),
            'Show this field group if'                                         => esc_html__('Show this field group if', 'acf'),
            'Null'                                                             => esc_html__('Null', 'acf'),
            'PRO Only'                                                         => esc_html__('PRO Only', 'acf'),
            'Has any value'                                                    => esc_html__('Has any value', 'acf'),
            'Has no value'                                                     => esc_html__('Has no value', 'acf'),
            'Value is equal to'                                                => esc_html__('Value is equal to', 'acf'),
            'Value is not equal to'                                            => esc_html__('Value is not equal to', 'acf'),
            'Value matches pattern'                                            => esc_html__('Value matches pattern', 'acf'),
            'Value contains'                                                   => esc_html__('Value contains', 'acf'),
            'Value is greater than'                                            => esc_html__('Value is greater than', 'acf'),
            'Value is less than'                                               => esc_html__('Value is less than', 'acf'),
            'Selection is greater than'                                        => esc_html__('Selection is greater than', 'acf'),
            'Selection is less than'                                           => esc_html__('Selection is less than', 'acf'),
            'Relationship is equal to'                                         => esc_html__('Relationship is equal to', 'acf'),
            'Relationship is not equal to'                                     => esc_html__('Relationship is not equal to', 'acf'),
            'Relationships contain'                                            => esc_html__('Relationships contain', 'acf'),
            'Relationships do not contain'                                     => esc_html__('Relationships do not contain', 'acf'),
            'Post is equal to'                                                 => esc_html__('Post is equal to', 'acf'),
            'Post is not equal to'                                             => esc_html__('Post is not equal to', 'acf'),
            'Posts contain'                                                    => esc_html__('Posts contain', 'acf'),
            'Posts do not contain'                                             => esc_html__('Posts do not contain', 'acf'),
            'Has any post selected'                                            => esc_html__('Has any post selected', 'acf'),
            'Has no post selected'                                             => esc_html__('Has no post selected', 'acf'),
            'Has any relationship selected'                                    => esc_html__('Has any relationship selected', 'acf'),
            'Has no relationship selected'                                     => esc_html__('Has no relationship selected', 'acf'),
            'Page is equal to'                                                 => esc_html__('Page is equal to', 'acf'),
            'Page is not equal to'                                             => esc_html__('Page is not equal to', 'acf'),
            'Pages contain'                                                    => esc_html__('Pages contain', 'acf'),
            'Pages do not contain'                                             => esc_html__('Pages do not contain', 'acf'),
            'Has any page selected'                                            => esc_html__('Has any page selected', 'acf'),
            'Has no page selected'                                             => esc_html__('Has no page selected', 'acf'),
            'User is equal to'                                                 => esc_html__('User is equal to', 'acf'),
            'User is not equal to'                                             => esc_html__('User is not equal to', 'acf'),
            'Users contain'                                                    => esc_html__('Users contain', 'acf'),
            'Users do not contain'                                             => esc_html__('Users do not contain', 'acf'),
            'Has any user selected'                                            => esc_html__('Has any user selected', 'acf'),
            'Has no user selected'                                             => esc_html__('Has no user selected', 'acf'),
            'Term is equal to'                                                 => esc_html__('Term is equal to', 'acf'),
            'Term is not equal to'                                             => esc_html__('Term is not equal to', 'acf'),
            'Terms contain'                                                    => esc_html__('Terms contain', 'acf'),
            'Terms do not contain'                                             => esc_html__('Terms do not contain', 'acf'),
            'Has any term selected'                                            => esc_html__('Has any term selected', 'acf'),
            'Has no term selected'                                             => esc_html__('Has no term selected', 'acf'),
            'Type to search...'                                                => esc_html__('Type to search...', 'acf'),
            'This Field'                                                       => esc_html__('This Field', 'acf'),
        ]);
    }

    if (function_exists('acf_localize_data')) {
        acf_localize_data([
            'fieldTypes'          => function_exists('acf_get_field_types_info') ? acf_get_field_types_info() : [],
            'fieldCategoriesL10n' => function_exists('acf_get_field_categories_i18n') ? acf_get_field_categories_i18n() : [],
            'PROUpgradeURL'       => function_exists('acf_add_url_utm_tags') ? acf_add_url_utm_tags('https://www.advancedcustomfields.com/pro/', 'ACF upgrade', 'field-type-selection') : '',
            'PROFieldTypes'       => function_exists('acf_get_pro_field_types') ? acf_get_pro_field_types() : [],
            'PROLocationTypes'    => [
                'block'        => esc_html__('Block', 'acf'),
                'options_page' => esc_html__('Options Page', 'acf'),
            ],
        ]);
    }

    do_action('acf/field_group/admin_enqueue_scripts');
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

    $ctx = koto_acf_bulk_resolve_context();
    $tab = $ctx['tab'];
    $family_id = $ctx['family_id'];
    $structure_id = $ctx['structure_id'];
    $base_target = $ctx['base_target'];
    $families = $ctx['families'];
    $family_def = $ctx['family_def'];
    $structure_def = $ctx['structure_def'];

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

        if ($action === 'native_bulk_edit') {
            $tab = 'edit';
            $target_ids_raw = isset($_POST['edit_target_ids']) && is_array($_POST['edit_target_ids']) ? wp_unslash($_POST['edit_target_ids']) : [];
            $target_ids = array_values(array_filter(array_map('sanitize_key', $target_ids_raw)));
            $sync_choices_union = !empty($_POST['sync_choices_union']);
            $sync_order = !empty($_POST['sync_order']);
            $allow_delete = !empty($_POST['allow_delete']);
            $order_raw = isset($_POST['koto_abm_field_order']) ? wp_unslash((string) $_POST['koto_abm_field_order']) : '[]';
            $ordered_entries = json_decode($order_raw, true);
            if (!is_array($ordered_entries)) {
                $ordered_entries = [];
            }
            $raw_acf_fields = isset($_POST['acf_fields']) && is_array($_POST['acf_fields']) ? wp_unslash($_POST['acf_fields']) : [];
            $delete_raw = isset($_POST['_acf_delete_fields']) ? wp_unslash((string) $_POST['_acf_delete_fields']) : '';

            $base_group_key = $family_def['targets'][$base_target]['group_key'];
            $base_group_copy = $groups[$base_group_key] ?? [];
            $base_container = !empty($base_group_copy) ? koto_acf_bulk_resolve_container_ref($base_group_copy, $structure_def['paths'][$base_target]) : null;
            $base_sub_fields = (is_array($base_container) && !empty($base_container['sub_fields']) && is_array($base_container['sub_fields']))
                ? $base_container['sub_fields']
                : [];

            if (empty($target_ids)) {
                $action_result = [
                    'title'    => 'ACF標準UI 一括反映',
                    'dry_run'  => $is_dry_run,
                    'ok'       => false,
                    'logs'     => [],
                    'warnings' => ['書き込み先を1箇所以上チェックしてください。'],
                    'errors'   => [],
                ];
            } else {
                $changeset = koto_acf_bulk_build_native_changeset($raw_acf_fields, $base_sub_fields, $ordered_entries, $delete_raw);
                $res = koto_acf_bulk_apply_native_editor_changes(
                    $groups,
                    $family_id,
                    $structure_id,
                    $base_target,
                    $target_ids,
                    $changeset,
                    [
                        'sync_choices_union' => $sync_choices_union,
                        'sync_order'         => $sync_order,
                        'allow_delete'       => $allow_delete,
                    ]
                );
                $save_res = ['ok' => true, 'backup_dir' => '', 'saved' => [], 'errors' => []];
                if (!$is_dry_run && !empty($res['changed_group_keys'])) {
                    $save_res = koto_acf_bulk_save_groups_to_db_and_json($res['groups'], $res['changed_group_keys']);
                    if ($save_res['ok']) {
                        $groups = koto_acf_bulk_load_groups($all_group_keys);
                    }
                }
                $action_result = [
                    'title'      => 'ACF標準UI 一括反映',
                    'dry_run'    => $is_dry_run,
                    'ok'         => $save_res['ok'],
                    'logs'       => $res['logs'],
                    'warnings'   => $res['warnings'],
                    'errors'     => $save_res['errors'],
                    'saved'      => $save_res['saved'],
                    'backup_dir' => $save_res['backup_dir'],
                ];
            }
        } elseif ($action === 'union_sync') {
            $tab = 'sync';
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
        } elseif ($action === 'hp_preset') {
            $tab = 'preset';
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
        }
    }

    // 最新の状態からマトリクス・バッジ件数を構築
    $matrix = koto_acf_bulk_build_matrix($family_id, $structure_id, $groups);
    $diff_count = 0;
    foreach ($matrix['union_names'] as $fn) {
        $row = $matrix['fields'][$fn];
        if (!empty($row['missing_in']) || !empty($row['has_choice_diff'])) {
            $diff_count++;
        }
    }

    $skill_matrix = koto_acf_bulk_build_matrix('skill', 'sugo_detail_loop', $groups);
    $hp_min_ready = isset($skill_matrix['fields']['waza_value_min']) && empty($skill_matrix['fields']['waza_value_min']['missing_in']);
    $hp_last_min_ready = isset($skill_matrix['fields']['waza_value_last_min']) && empty($skill_matrix['fields']['waza_value_last_min']['missing_in']);
    $hp_preset_done = ($hp_min_ready && $hp_last_min_ready);

    $page_url = admin_url('admin.php?page=koto-acf-bulk-manager');
    $json_page_url = admin_url('edit.php?post_type=character&page=koto-json-reform');
    $base_switch_url_tpl = add_query_arg([
        'family'    => $family_id,
        'structure' => $structure_id,
        'tab'       => 'edit',
    ], $page_url);

    // edit タブ用のネイティブフィールド準備
    $native_meta = [
        'existing_keys'       => [],
        'protected_keys'      => [],
        'base_switch_base_url'=> $base_switch_url_tpl,
    ];
    $prepared_fields = [];
    $base_group_key = $family_def['targets'][$base_target]['group_key'];
    if ($tab === 'edit') {
        $base_group_copy = $groups[$base_group_key] ?? [];
        $base_container = !empty($base_group_copy) ? koto_acf_bulk_resolve_container_ref($base_group_copy, $structure_def['paths'][$base_target]) : null;
        $raw_subs = (is_array($base_container) && !empty($base_container['sub_fields']) && is_array($base_container['sub_fields']))
            ? $base_container['sub_fields']
            : [];
        $prepared_fields = koto_acf_bulk_prepare_fields_for_native_editor($raw_subs, 0);

        foreach ($raw_subs as $sf) {
            if (!is_array($sf)) continue;
            $sk = (string) ($sf['key'] ?? '');
            $sn = (string) ($sf['name'] ?? '');
            if ($sk === '') continue;
            $native_meta['existing_keys'][] = $sk;
            if ($sn !== '') {
                $prot = koto_acf_bulk_get_field_protection($family_def, $structure_def, $sn, $base_target);
                if ($prot['protected']) {
                    $native_meta['protected_keys'][$sk] = $prot['reason'];
                }
            }
        }
    }

    $tab_items = [
        'edit'   => ['label' => 'フィールド編集（ACF標準UI）', 'badge' => '', 'badge_cls' => ''],
        'sync'   => [
            'label'     => '同期・差分マトリクス',
            'badge'     => $diff_count > 0 ? '差分 ' . $diff_count : '一致',
            'badge_cls' => $diff_count > 0 ? 'koto-abm-badge-warn' : 'koto-abm-badge-ok',
        ],
        'preset' => [
            'label'     => 'プリセット',
            'badge'     => $hp_preset_done ? '追加済み' : '未適用',
            'badge_cls' => $hp_preset_done ? 'koto-abm-badge-ok' : 'koto-abm-badge-warn',
        ],
    ];
    ?>
    <div class="wrap koto-abm-wrap" data-tab="<?php echo esc_attr($tab); ?>" data-native-meta="<?php echo esc_attr(wp_json_encode($native_meta, JSON_UNESCAPED_UNICODE)); ?>">
        <div class="koto-abm-header">
            <div class="koto-abm-header-main">
                <h1>ACF一括管理</h1>
                <span class="koto-abm-header-sub">管理者専用・バックアップ先: <code>uploads/koto-acf-backups/</code></span>
            </div>
            <a class="button" href="<?php echo esc_url($json_page_url); ?>">検索用JSON生成ページ</a>
        </div>

        <!-- 共通1行コンテキストバー -->
        <div class="koto-abm-context-bar">
            <div class="koto-abm-family-tabs">
                <?php foreach ($families as $fid => $fdef): ?>
                    <?php
                    $first_st = array_key_first($fdef['structures']);
                    $fam_url = add_query_arg([
                        'family'    => $fid,
                        'structure' => $first_st,
                        'tab'       => $tab,
                    ], $page_url);
                    $active_cls = ($fid === $family_id) ? 'is-active' : '';
                    ?>
                    <a class="koto-abm-tab koto-abm-nav-confirm <?php echo esc_attr($active_cls); ?>" href="<?php echo esc_url($fam_url); ?>">
                        <?php echo esc_html($fdef['label']); ?>
                    </a>
                <?php endforeach; ?>
            </div>
            <form method="get" action="<?php echo esc_url(admin_url('admin.php')); ?>" class="koto-abm-structure-form">
                <input type="hidden" name="page" value="koto-acf-bulk-manager">
                <input type="hidden" name="family" value="<?php echo esc_attr($family_id); ?>">
                <input type="hidden" name="tab" value="<?php echo esc_attr($tab); ?>">
                <label for="koto-abm-structure-select">サブ構造:</label>
                <select id="koto-abm-structure-select" name="structure">
                    <?php foreach ($family_def['structures'] as $sid => $sdef): ?>
                        <option value="<?php echo esc_attr($sid); ?>" <?php selected($sid, $structure_id); ?>>
                            <?php echo esc_html($sdef['label']); ?>
                        </option>
                    <?php endforeach; ?>
                </select>
                <button type="submit" class="button">切替</button>
            </form>
        </div>

        <!-- 3タブナビゲーション -->
        <nav class="koto-abm-main-tabs" aria-label="ACF一括管理タブ">
            <?php foreach ($tab_items as $tk => $titem): ?>
                <?php
                $t_url = add_query_arg([
                    'family'    => $family_id,
                    'structure' => $structure_id,
                    'tab'       => $tk,
                ], $page_url);
                $t_active = ($tk === $tab) ? 'is-active' : '';
                ?>
                <a class="koto-abm-main-tab koto-abm-nav-confirm <?php echo esc_attr($t_active); ?>" href="<?php echo esc_url($t_url); ?>">
                    <span><?php echo esc_html($titem['label']); ?></span>
                    <?php if ($titem['badge'] !== ''): ?>
                        <span class="koto-abm-badge <?php echo esc_attr($titem['badge_cls']); ?>"><?php echo esc_html($titem['badge']); ?></span>
                    <?php endif; ?>
                </a>
            <?php endforeach; ?>
        </nav>

        <?php koto_acf_bulk_render_result_panel($action_result); ?>

        <?php if ($tab === 'edit'): ?>
            <?php if (!function_exists('acf_get_view') || !function_exists('acf_form_data')): ?>
                <div class="koto-abm-card">
                    <div class="koto-abm-alert koto-abm-alert-err">ACF PRO が有効になっていないため、標準UIを読み込めません。</div>
                </div>
            <?php else: ?>
                <form id="post" method="post" action="" class="koto-abm-native-form">
                    <?php wp_nonce_field('koto_acf_bulk_action', 'koto_acf_bulk_nonce'); ?>
                    <input type="hidden" name="koto_abm_action" value="native_bulk_edit">
                    <input type="hidden" name="tab" value="edit">
                    <input type="hidden" name="family" value="<?php echo esc_attr($family_id); ?>">
                    <input type="hidden" name="structure" value="<?php echo esc_attr($structure_id); ?>">
                    <input type="hidden" name="base_target" value="<?php echo esc_attr($base_target); ?>">
                    <input type="hidden" id="koto-abm-field-order" name="koto_abm_field_order" value="[]">
                    <input type="hidden" id="koto-abm-exec-mode" name="exec_mode" value="dry_run">

                    <!-- ACF fieldGroupManager.onSubmit による空タイトルブロックを回避 -->
                    <div class="acf-title-wrap acf-hidden">
                        <input type="hidden" id="title" value="koto-acf-bulk-manager">
                    </div>
                    <?php
                    acf_form_data([
                        'screen'        => 'field_group',
                        'post_id'       => 0,
                        'delete_fields' => 0,
                        'validation'    => 0,
                    ]);
                    ?>

                    <!-- 上部操作バー -->
                    <div class="koto-abm-card koto-abm-edit-controls">
                        <div class="koto-abm-edit-controls-top">
                            <div class="koto-abm-base-picker">
                                <label for="koto-abm-base-target-select">表示ベース箇所:</label>
                                <select id="koto-abm-base-target-select">
                                    <?php foreach ($matrix['targets'] as $tid => $tinfo): ?>
                                        <option value="<?php echo esc_attr($tid); ?>" <?php selected($tid, $base_target); ?>>
                                            <?php echo esc_html($tinfo['label']); ?>
                                        </option>
                                    <?php endforeach; ?>
                                </select>
                                <span class="koto-abm-note-inline">表示中の内容から新規追加・編集した項目だけを一括反映します。</span>
                            </div>
                            <div class="koto-abm-top-actions">
                                <button type="submit" class="button button-secondary koto-abm-submit-mode" data-exec-mode="dry_run">Dry-Run で差分確認</button>
                                <button type="submit" class="button button-primary koto-abm-submit-mode koto-abm-confirm-apply" data-exec-mode="apply" data-confirm-msg="ACF標準UIで変更・追加した項目を選択した書き込み先へ適用し、バックアップ作成のうえ DB と acf-json へ即時反映します。よろしいですか？">DB＋acf-json に一括適用</button>
                            </div>
                        </div>

                        <div class="koto-abm-target-row">
                            <span class="koto-abm-label">書き込み先:</span>
                            <div class="koto-abm-target-buttons">
                                <button type="button" class="button button-small koto-abm-select-targets" data-scope="all" data-container="edit-targets">全選択</button>
                                <?php if ($family_id === 'trait'): ?>
                                    <button type="button" class="button button-small koto-abm-select-targets" data-scope="normal" data-container="edit-targets">通常系4箇所のみ</button>
                                    <button type="button" class="button button-small koto-abm-select-targets" data-scope="blessing" data-container="edit-targets">祝福系2箇所のみ</button>
                                <?php endif; ?>
                                <button type="button" class="button button-small koto-abm-select-targets" data-scope="none" data-container="edit-targets">解除</button>
                            </div>
                            <div class="koto-abm-target-checks" id="edit-targets">
                                <?php foreach ($matrix['targets'] as $tid => $tinfo): ?>
                                    <label class="koto-abm-checkbox-inline">
                                        <input type="checkbox" name="edit_target_ids[]" value="<?php echo esc_attr($tid); ?>" data-variant="<?php echo esc_attr($tinfo['variant']); ?>" checked>
                                        <?php echo esc_html($tinfo['label']); ?>
                                    </label>
                                <?php endforeach; ?>
                            </div>
                        </div>

                        <div class="koto-abm-options-row">
                            <label class="koto-abm-checkbox-inline">
                                <input type="checkbox" name="sync_choices_union" value="1">
                                選択肢は既存を消さない和集合マージにする
                            </label>
                            <label class="koto-abm-checkbox-inline">
                                <input type="checkbox" name="sync_order" value="1">
                                既存フィールドの並び順変更も他箇所へ同期する
                            </label>
                            <label class="koto-abm-checkbox-inline koto-abm-opt-danger">
                                <input type="checkbox" id="koto-abm-allow-delete" name="allow_delete" value="1">
                                既存フィールドの削除を許可する（固有保護項目は常時削除不可）
                            </label>
                        </div>
                    </div>

                    <!-- ACF標準フィールドエディタ -->
                    <?php
                    $GLOBALS['field_group'] = [
                        'ID'     => 0,
                        'key'    => $base_group_key,
                        'title'  => 'ACF Bulk Manager',
                        'active' => true,
                    ];
                    ?>
                    <div id="acf-field-group-fields" class="postbox koto-abm-acf-box show-field-keys show-field-settings-tabs">
                        <div class="postbox-header">
                            <h2 class="hndle">
                                <?php echo esc_html($matrix['targets'][$base_target]['label'] . ' / ' . $structure_def['label']); ?>
                                （<?php echo intval(count($prepared_fields)); ?>件）
                            </h2>
                        </div>
                        <div class="inside">
                            <?php
                            acf_get_view('acf-field-group/fields', [
                                'fields' => $prepared_fields,
                                'parent' => 0,
                            ]);
                            ?>
                        </div>
                    </div>

                    <div class="koto-abm-bottom-actions">
                        <button type="submit" class="button button-secondary koto-abm-submit-mode" data-exec-mode="dry_run">Dry-Run で差分確認</button>
                        <button type="submit" class="button button-primary koto-abm-submit-mode koto-abm-confirm-apply" data-exec-mode="apply" data-confirm-msg="ACF標準UIで変更・追加した項目を選択した書き込み先へ適用し、バックアップ作成のうえ DB と acf-json へ即時反映します。よろしいですか？">DB＋acf-json に一括適用</button>
                    </div>
                </form>
            <?php endif; ?>

        <?php elseif ($tab === 'sync'): ?>
            <div class="koto-abm-card">
                <h2>フィールド横断マトリクス ＆ 不足フィールド同期（非破壊・和集合）</h2>
                <p class="koto-abm-hint">どれかの箇所にだけ存在する項目を不足箇所へコピーします。<strong>既存フィールドや固有保護項目（祝福専用・通常専用・コトわざ固有など）は絶対に削除・上書きされません。</strong></p>

                <form method="post" action="">
                    <?php wp_nonce_field('koto_acf_bulk_action', 'koto_acf_bulk_nonce'); ?>
                    <input type="hidden" name="tab" value="sync">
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

        <?php elseif ($tab === 'preset'): ?>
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
                    <input type="hidden" name="tab" value="preset">
                    <input type="hidden" name="family" value="<?php echo esc_attr($family_id); ?>">
                    <input type="hidden" name="structure" value="<?php echo esc_attr($structure_id); ?>">
                    <input type="hidden" name="koto_abm_action" value="hp_preset">
                    <button type="submit" name="exec_mode" value="dry_run" class="button button-secondary">Dry-Run プレビュー</button>
                    <button type="submit" name="exec_mode" value="apply" class="button button-primary koto-abm-confirm-apply" data-confirm-msg="わざ・すごわざ・コトわざの3箇所にHP依存最小倍率フィールドを適用し、DBとacf-jsonへ即時反映します。バックアップは自動作成されます。よろしいですか？">DB＋acf-json に一括適用</button>
                </form>
            </div>
        <?php endif; ?>
    </div>
    <?php
}
