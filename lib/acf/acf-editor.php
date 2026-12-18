<?php
if (!defined('ABSPATH')) exit;
require_once __DIR__ . '/acf-auto-input.php';
// =================================================================
// DBエディタへのリンクをアドミンバーに追加
// =================================================================
add_action('admin_bar_menu', 'koto_acf_editor_admin_bar_link', 100);
function koto_acf_editor_admin_bar_link($wp_admin_bar)
{
    if (!current_user_can('edit_posts')) {
        return;
    }

    $post_id = 0;
    if (is_singular('character')) {
        $post_id = get_the_ID();
    } elseif (is_admin() && isset($_GET['post']) && isset($_GET['action']) && $_GET['action'] === 'edit') {
        $post = get_post($_GET['post']);
        if ($post && $post->post_type === 'character') {
            $post_id = $post->ID;
        }
    }

    if ($post_id) {
        $editor_url = admin_url('admin.php?page=koto-acf-editor&edit_post_id=' . $post_id . '&acf_group=group_69204fa4dd82e');
        $wp_admin_bar->add_node([
            'id'    => 'koto-acf-editor-link',
            'title' => '<span class="ab-icon dashicons dashicons-edit-page" style="top: 2px; position: relative;"></span><span class="ab-label">DBエディタ</span>',
            'href'  => $editor_url,
            'meta' => ['target' => '_blank'],
        ]);
    }
}

// スマホでもDBエディタリンクをアドミンバーに表示させるためのCSS
add_action('wp_print_styles', 'koto_acf_editor_admin_bar_style');
add_action('admin_print_styles', 'koto_acf_editor_admin_bar_style');
function koto_acf_editor_admin_bar_style()
{
    if (is_admin_bar_showing()) {
        echo '<style>
            @media screen and (max-width: 782px) {
                #wpadminbar #wp-admin-bar-koto-acf-editor-link {
                    display: block !important;
                }
            }
        </style>';
    }
}

/**
 * DBエディタで現在選択されている左側の編集対象投稿IDを取得する。
 *
 * @return int 投稿ID（未選択時は 0）。
 */
function koto_acf_editor_get_current_edit_post_id()
{
    if (!empty($_GET['field_editor_edit_post']) && is_array($_GET['field_editor_edit_post'])) {
        return intval($_GET['field_editor_edit_post'][0]);
    }
    if (!empty($_GET['edit_post_id'])) {
        return intval($_GET['edit_post_id']);
    }
    return 0;
}

/**
 * キャラクター投稿に設定されている所属グループ（affiliation）の ID・名称配列を取得する。
 *
 * @param int $post_id 投稿ID。
 * @return array<int, array{id: int, name: string}> 所属ターム情報の配列。
 */
function koto_acf_editor_get_post_affiliation_items($post_id)
{
    $post_id = (int) $post_id;
    if ($post_id <= 0) {
        return [];
    }

    $items = [];
    $seen_ids = [];
    $aff_terms = wp_get_object_terms($post_id, 'affiliation');
    if (!is_wp_error($aff_terms) && !empty($aff_terms)) {
        foreach ($aff_terms as $aff_term) {
            $tid = (int) $aff_term->term_id;
            if ($tid > 0 && !isset($seen_ids[$tid])) {
                $seen_ids[$tid] = true;
                $items[] = [
                    'id'   => $tid,
                    'name' => (string) $aff_term->name,
                ];
            }
        }
    }

    if (empty($items) && function_exists('get_field')) {
        $acf_aff = get_field('affiliation', $post_id, false);
        if (!empty($acf_aff)) {
            foreach ((array) $acf_aff as $aid) {
                $tid = (int) $aid;
                if ($tid > 0 && !isset($seen_ids[$tid])) {
                    $term = get_term($tid, 'affiliation');
                    if ($term && !is_wp_error($term)) {
                        $seen_ids[$tid] = true;
                        $items[] = [
                            'id'   => (int) $term->term_id,
                            'name' => (string) $term->name,
                        ];
                    }
                }
            }
        }
    }

    return $items;
}

/**
 * 祝福トークン一覧にアイコン画像URL・ギミック・スーパー情報を付与して取得するヘルパー。
 *
 * @return array<string, array<string, mixed>>
 */
function koto_get_blessing_tokens_with_icons()
{
    $token_registry = function_exists('koto_get_blessing_token_registry') ? koto_get_blessing_token_registry() : [];
    $blessing_tokens = [];
    foreach ($token_registry as $t_key => $t_def) {
        $icon_url = '';
        $is_gimmick = !empty($t_def['is_gimmick']);
        $is_super = !empty($t_def['is_super']);
        if ($is_gimmick) {
            $term = function_exists('koto_resolve_blessing_gimmick_term')
                ? koto_resolve_blessing_gimmick_term($t_def)
                : (!empty($t_def['gimmick_id']) && function_exists('get_term') ? get_term((int) $t_def['gimmick_id'], 'gimmick') : null);
            if ($term && !is_wp_error($term) && function_exists('get_field')) {
                $icon_id = get_field('term_icon', $term);
                if ($icon_id && function_exists('wp_get_attachment_image_url')) {
                    $icon_url = wp_get_attachment_image_url($icon_id, 'thumbnail') ?: '';
                }
            }
        }
        $pt_pattern = $t_def['pt_pattern'] ?? 'default';
        $default_point = ($pt_pattern === 'single') ? (string) ($t_def['need_point'] ?? '20') : '';
        $blessing_tokens[$t_key] = [
            'key'           => $t_key,
            'label'         => $t_def['label'] ?? $t_key,
            'target_type'   => $t_def['target_type'] ?? 'self',
            'pt_pattern'    => $pt_pattern,
            'default_point' => $default_point,
            'is_gimmick'    => $is_gimmick,
            'is_super'      => $is_super,
            'icon_url'      => $icon_url,
        ];
    }
    return $blessing_tokens;
}

add_action('admin_menu', 'koto_acf_editor_menu');
function koto_acf_editor_menu()
{
    $page_hook = add_menu_page(
        'DBエディタ',
        'DBエディタ',
        'edit_posts',
        'koto-acf-editor',
        'koto_acf_editor_page_html',
        'dashicons-edit-page',
        30
    );

    add_action('load-' . $page_hook, 'koto_acf_editor_handle_actions');
    add_action('admin_enqueue_scripts', function ($hook) use ($page_hook) {
        if ($hook !== $page_hook) return;

        // ★追加: ACFのリピーター内で画像やエディタを正常に動かすための、WP標準スクリプトを強制ロード
        if (function_exists('acf_enqueue_scripts')) acf_enqueue_scripts();
        $theme_uri = get_stylesheet_directory_uri();
        wp_enqueue_style('acf-editor-style', $theme_uri . '/lib/acf/acf-editor.css', [], time());
        wp_enqueue_script('acf-editor-script', $theme_uri . '/lib/acf/acf-editor.js', ['jquery', 'acf-input'], time(), true);
        wp_enqueue_script('acf-auto-input-script', $theme_uri . '/lib/acf/acf-auto-input.js', ['jquery', 'jquery-ui-sortable'], time(), true);

        $site_host = strtolower((string) wp_parse_url(home_url('/'), PHP_URL_HOST));
        $is_local = (wp_get_environment_type() === 'local')
            || (defined('WP_DEBUG') && WP_DEBUG)
            || ($site_host !== '' && (
                $site_host === 'localhost'
                || $site_host === '127.0.0.1'
                || str_ends_with($site_host, '.local')
                || str_ends_with($site_host, '.test')
            ));

        wp_localize_script('acf-auto-input-script', 'AppDebugConfig', [
            'isLocal'        => $is_local,
            'ajaxUrl'        => admin_url('admin-ajax.php'),
            'autoInputNonce' => wp_create_nonce('koto_auto_input_nonce'),
        ]);

        // 祝福トークン・テンプレート・属性・種族の設定データをフロントエンドへ渡す
        $blessing_tokens_for_js = koto_get_blessing_tokens_with_icons();
        $csv_path_for_tpl = get_stylesheet_directory() . '/lib/ゲーム内文言ーACF-対応表.csv';
        $blessing_template_choices = function_exists('koto_get_blessing_template_choices') ? koto_get_blessing_template_choices() : [];
        $blessing_templates_for_js = [];
        if (function_exists('koto_load_csv_dictionary')) {
            foreach (koto_load_csv_dictionary($csv_path_for_tpl) as $csv_r) {
                if (($csv_r['種別'] ?? '') === '祝福テンプレート' && !empty($csv_r['文言'])) {
                    $tpl_k = trim((string) $csv_r['文言']);
                    $tpl_def = trim((string) ($csv_r['ACFに入力するJSON'] ?? ''));
                    $blessing_templates_for_js[$tpl_k] = [
                        'key'   => $tpl_k,
                        'label' => $blessing_template_choices[$tpl_k] ?? ($tpl_k . ($tpl_def !== '' ? " ({$tpl_def})" : '')),
                        'def'   => $tpl_def,
                    ];
                }
            }
        }
        $current_edit_post_id = koto_acf_editor_get_current_edit_post_id();
        $default_affiliations_for_js = koto_acf_editor_get_post_affiliation_items($current_edit_post_id);
        wp_localize_script('acf-auto-input-script', 'KotoBlessingConfig', [
            'tokens'              => $blessing_tokens_for_js,
            'templates'           => $blessing_templates_for_js,
            'attrs'               => ['火', '水', '木', '光', '闇', '冥', '天'],
            'species'             => ['神', '魔', '英', '龍', '獣', '霊', '物', '妖'],
            'defaultAffiliations' => $default_affiliations_for_js,
            'maxItems'            => 8,
        ]);
    });
}

// DBエディタのブラウザタブに編集中のキャラ名を表示
add_filter('admin_title', 'koto_acf_editor_dynamic_admin_title', 10, 2);
function koto_acf_editor_dynamic_admin_title($admin_title, $title)
{
    if (isset($_GET['page']) && $_GET['page'] === 'koto-acf-editor') {
        $edit_post_id = koto_acf_editor_get_current_edit_post_id();

        if ($edit_post_id) {
            $post_title = get_the_title($edit_post_id);
            if ($post_title) {
                // 先ほど作成した関数で短縮名を取得
                $short_title = koto_get_short_character_name($post_title);
                return $short_title . ' | ' . $admin_title;
            }
        }
    }
    return $admin_title;
}

// =================================================================
// 祝福テンプレートの選択肢・表示ラベル管理
// =================================================================
/**
 * 祝福テンプレートの選択肢一覧（キー => 表示ラベル）を取得する。
 *
 * CSV（lib/ゲーム内文言ーACF-対応表.csv）の「祝福テンプレート」行を元に、
 * わかりやすい人間向け表示名と定義トークンを組み合わせた表示ラベルを生成します。
 *
 * //要チェック: テンプレートの日本語ラベル表記や並び順の調整はここで行えます。
 *
 * @return array<string, string> テンプレートキー => 表示ラベル
 */
function koto_get_blessing_template_choices()
{
    // //要チェック: 祝福テンプレートの表示名マップ（CSVの「祝福テンプレート」の文言キーと連動）
    $name_map = [
        'only_core'        => '基本4枠（HP+属性K+種族K+軽減）',
        'spe2_atkup'       => 'ガチャ標準（種族K2+ATKUP）',
        'attr30_atk_up'    => '属性キラー30%+ATKUP',
        'spe2_attr30'      => '種族K2+属性キラー30%',
        'comb_plus'        => '属性K2+コンボ+1',
        'colab_special'    => 'コラボスペシャル（属性K3+種族K+グループバフ+属性30%K）',
        'original_special' => 'オリジナルスペシャル（種族K2+グループバフ）',
        'twin_attr_atk_up' => 'W属性（属性K2+ATKUP）',
        'twin_attr_attr30' => 'W属性・W種族（属性K2+種族K2+属性30%K）',
        'spe2_perunit'     => '種族K2＋ATKUP（ユニット依存）',
    ];

    $csv_path = get_stylesheet_directory() . '/lib/ゲーム内文言ーACF-対応表.csv';
    $choices = [];
    if (function_exists('koto_load_csv_dictionary')) {
        foreach (koto_load_csv_dictionary($csv_path) as $csv_r) {
            if (($csv_r['種別'] ?? '') === '祝福テンプレート' && !empty($csv_r['文言'])) {
                $tpl_k = trim((string) $csv_r['文言']);
                $tpl_def = trim((string) ($csv_r['ACFに入力するJSON'] ?? ''));
                $name = $name_map[$tpl_k] ?? $tpl_k;
                $choices[$tpl_k] = $name . ($tpl_def !== '' ? " ({$tpl_def})" : '');
            }
        }
    }

    // CSV未ロード時のフォールバック定義
    if (empty($choices)) {
        $choices = [
            'only_core'        => '基本4枠（HP+属性K+種族K+軽減） ({hp_up,attr_killer1,species_killer1,attr_mitigation1})',
            'spe2_atkup'       => 'ガチャ標準（種族K2+ATKUP） ({hp_up,attr_killer1,species_killer1,attr_mitigation1,species_killer2,atk_up})',
            'attr30_atk_up'    => '属性キラー30%+ATKUP ({hp_up,attr_killer1,species_killer1,attr_mitigation1,attr_30_killer2,atk_up})',
            'spe2_attr30'      => '種族K2+属性キラー30% ({hp_up,attr_killer1,species_killer1,attr_mitigation1,species_killer2,attr_30_killer2})',
            'comb_plus'        => '属性K2+コンボ+1 ({hp_up,attr_killer1,species_killer1,attr_mitigation1,attr_killer2,comb_plus})',
            'colab_special'    => 'コラボスペシャル（属性K3+種族K+グループバフ+属性30%K） ({attr_killer1,attr_killer2,attr_killer3,species_killer1,group_draw_buff,attr_30_killer4})',
            'original_special' => 'オリジナルスペシャル（種族K2+グループバフ） ({hp_up,attr_killer1,species_killer1,attr_mitigation1,species_killer2,group_draw_buff})',
            'twin_attr_atk_up' => 'W属性（属性K2+ATKUP） ({hp_up,attr_killer1,species_killer1,attr_mitigation1,attr_killer2,atk_up})',
            'twin_attr_attr30' => 'W属性・W種族（属性K2+種族K2+属性30%K） ({hp_up,attr_killer1,attr_killer2,species_killer1,species_killer2,attr_30_killer2})',
            'spe2_perunit'     => '種族K2＋ATKUP（ユニット依存） ({hp_up,attr_killer1,species_killer1,attr_mitigation1,species_killer2,atk_up_per_unit})',
        ];
    }

    return $choices;
}
// =================================================================
// ACF関係フィールドの検索クエリをカスタマイズ（下書き対応＆権限絞り込み）
// =================================================================
add_filter('acf/fields/relationship/query/key=field_editor_edit_post', 'koto_acf_relationship_query_custom', 10, 3);
add_filter('acf/fields/relationship/query/key=field_editor_source_post', 'koto_acf_relationship_query_custom', 10, 3);
add_filter('acf/fields/relationship/query/key=field_editor_search_template', 'koto_acf_relationship_query_custom', 10, 3);


/**
 * ACFのrelationshipフィールドの検索条件を調整する。
 *
 * 下書きなども検索対象に含め、権限がない場合は自分の投稿に絞り込む。
 * 検索語が数字なら投稿IDの完全一致検索へ切り替える。
 *
 * @param array $args 検索クエリ引数。
 * @param array $field フィールド定義。
 * @param mixed $post_id 現在の投稿ID。
 * @return array
 */
function koto_acf_relationship_query_custom($args, $field, $post_id)
{
    // 1. 下書きのキャラも検索結果に出るようにする（非公開は権限保持者のみ）
    $allowed_statuses = ['publish', 'draft', 'pending'];
    if (current_user_can('read_private_posts')) {
        $allowed_statuses[] = 'private';
    }
    $args['post_status'] = $allowed_statuses;

    // 左側（編集先）で「下書きのみ」絞り込みが指定されている場合
    if (
        isset($field['key']) && $field['key'] === 'field_editor_edit_post'
        && isset($_POST['koto_draft_only']) && (string) wp_unslash($_POST['koto_draft_only']) === '1'
    ) {
        $args['post_status'] = ['draft'];
    }

    // 2. 左側（編集先）の検索で、他人の記事を編集できない権限の場合は自分の記事（checker は AI-assistant 含む）に絞る
    if ($field['key'] === 'field_editor_edit_post' && !current_user_can('edit_others_posts')) {
        if (function_exists('koto_user_is_checker') && koto_user_is_checker()) {
            $allowed_authors = array_values(array_unique(array_filter([
                get_current_user_id(),
                function_exists('koto_get_ai_assistant_user_id') ? koto_get_ai_assistant_user_id() : 0,
            ])));
            $args['author__in'] = !empty($allowed_authors) ? $allowed_authors : [get_current_user_id()];
        } else {
            $args['author'] = get_current_user_id();
        }
    }
    // ★追加: 検索キーワードが数字（ID）だった場合、ID検索に切り替える
    if (!empty($args['s']) && is_numeric($args['s'])) {
        $args['p'] = intval($args['s']); // IDでの完全一致検索をセット
        unset($args['s']); // 通常のタイトルあいまい検索を解除
    }

    return $args;
}
// =================================================================
// ACF関係フィールドをシステムに仮登録する（AJAX検索を機能させるため）
// =================================================================
add_action('acf/init', function () {
    acf_add_local_field([
        'key'           => 'field_editor_edit_post',
        'label'         => 'Edit Post',
        'name'          => 'edit_post_id',
        'type'          => 'relationship',
        'post_type'     => ['character'],
        'filters'       => ['search', 'taxonomy'],
        'elements'      => ['featured_image'],
        'return_format' => 'id',
    ]);
    acf_add_local_field([
        'key'           => 'field_editor_source_post',
        'label'         => 'Source Post',
        'name'          => 'source_post_id',
        'type'          => 'relationship',
        'post_type'     => ['character'],
        'filters'       => ['search', 'taxonomy'],
        'elements'      => ['featured_image'],
        'return_format' => 'id',
    ]);
    acf_add_local_field([
        'key'           => 'field_editor_search_template',
        'label'         => 'Search Template',
        'name'          => 'search_template_id',
        'type'          => 'relationship',
        'post_type'     => ['character'],
        'filters'       => ['search'],
        'elements'      => ['featured_image'],
        'return_format' => 'id',
    ]);
});

// =================================================================
// DBに誤って保存されたWP_TermやWP_PostオブジェクトをIDに変換してエラーを防ぐ
// =================================================================
add_filter('acf/load_value/type=taxonomy', 'koto_sanitize_acf_object_value', 5, 3);
add_filter('acf/update_value/type=taxonomy', 'koto_sanitize_acf_object_value', 5, 3);
add_filter('acf/load_value/type=relationship', 'koto_sanitize_acf_object_value', 5, 3);
add_filter('acf/update_value/type=relationship', 'koto_sanitize_acf_object_value', 5, 3);
add_filter('acf/load_value/type=post_object', 'koto_sanitize_acf_object_value', 5, 3);
add_filter('acf/update_value/type=post_object', 'koto_sanitize_acf_object_value', 5, 3);

function koto_sanitize_acf_object_value($value, $post_id, $field)
{
    if (empty($value)) return $value;

    if (is_array($value)) {
        foreach ($value as $k => $v) {
            if (is_object($v)) {
                if (isset($v->term_id)) {
                    $value[$k] = (int) $v->term_id;
                } elseif (isset($v->ID)) {
                    $value[$k] = (int) $v->ID;
                }
            }
        }
    } elseif (is_object($value)) {
        if (isset($value->term_id)) {
            $value = (int) $value->term_id;
        } elseif (isset($value->ID)) {
            $value = (int) $value->ID;
        }
    }

    return $value;
}

// =================================================================
// ACFリピーター等の行データを、フィールドキーではなくフィールド名をキーにした配列に変換する
// （異なるフィールドへコピーした際に値が消えるのを防ぐため）
// =================================================================
if (!function_exists('koto_acf_convert_to_name_keys')) {
    function koto_acf_convert_to_name_keys($data, $field)
    {
        if (!is_array($data) || empty($field['sub_fields'])) {
            return $data;
        }

        $sub_fields_by_key = [];
        $sub_fields_by_name = [];
        foreach ($field['sub_fields'] as $sub) {
            $sub_fields_by_key[$sub['key']] = $sub;
            $sub_fields_by_name[$sub['name']] = $sub;
        }

        $converted = [];
        foreach ($data as $k => $v) {
            $sub_field = null;
            $new_key = $k;

            if (isset($sub_fields_by_key[$k])) {
                $sub_field = $sub_fields_by_key[$k];
                $new_key = $sub_field['name'];
            } elseif (isset($sub_fields_by_name[$k])) {
                $sub_field = $sub_fields_by_name[$k];
            }

            if ($sub_field && is_array($v)) {
                if ($sub_field['type'] === 'repeater' || $sub_field['type'] === 'flexible_content') {
                    $converted_list = [];
                    foreach ($v as $row_index => $row_data) {
                        $converted_list[$row_index] = koto_acf_convert_to_name_keys($row_data, $sub_field);
                    }
                    $converted[$new_key] = $converted_list;
                } elseif ($sub_field['type'] === 'group') {
                    $converted[$new_key] = koto_acf_convert_to_name_keys($v, $sub_field);
                } else {
                    $converted[$new_key] = $v;
                }
            } else {
                $converted[$new_key] = $v;
            }
        }
        return $converted;
    }
}

/**
 * 投稿の要確認フラグ（_koto_mcp_needs_review）を解除し、操作ユーザーの実績を記録する。
 * フラグが立っていた場合のみ処理し、1記事につき1回まで実績を加算する。
 *
 * @param int $post_id 投稿ID。
 * @param int $user_id 操作ユーザーID（省略時は現在ログインユーザー）。
 * @return bool フラグを実際に下げた場合 true。
 */
function koto_mcp_mark_post_reviewed($post_id, $user_id = 0)
{
    $post_id = (int) $post_id;
    if ($post_id <= 0 || !get_post_meta($post_id, '_koto_mcp_needs_review', true)) {
        return false;
    }

    $user_id = (int) $user_id > 0 ? (int) $user_id : get_current_user_id();
    delete_post_meta($post_id, '_koto_mcp_needs_review');

    $audit = get_post_meta($post_id, '_koto_mcp_audit', true);
    if (!is_array($audit)) {
        $audit = [];
    }
    $audit['reviewed_at'] = current_time('mysql');
    $audit['reviewed_by'] = $user_id;
    update_post_meta($post_id, '_koto_mcp_audit', $audit);

    if ($user_id > 0 && function_exists('koto_record_user_check_achievement')) {
        koto_record_user_check_achievement($user_id, $post_id);
    }

    return true;
}

/**
 * 引用・複製元となるキャラクター投稿を現在のユーザーが参照可能か検証する。
 *
 * @param int  $post_id
 * @param bool $allow_templates 雛型コピー元の許可フラグ
 * @return bool
 */
function koto_acf_editor_can_read_source_post($post_id, $allow_templates = false)
{
    $post_id = intval($post_id);
    if ($post_id <= 0 || !current_user_can('edit_posts')) {
        return false;
    }

    $post = get_post($post_id);
    if (!($post instanceof WP_Post) || $post->post_type !== 'character') {
        return false;
    }

    if ($post->post_status === 'trash') {
        return false;
    }

    if ($post->post_status === 'publish' && $post->post_password === '') {
        return true;
    }

    if (current_user_can('edit_post', $post->ID)) {
        return true;
    }

    if ($allow_templates) {
        $template_ids = [2947, 2023, 2637, 2638, 3845, 4603, 5294, 3683];
        $is_tpl = in_array((int) $post->ID, $template_ids, true)
            || (function_exists('koto_mcp_is_protected_template_post') && koto_mcp_is_protected_template_post($post))
            || (mb_strpos((string) $post->post_title, '雛型', 0, 'UTF-8') !== false || mb_strpos((string) $post->post_title, '雛形', 0, 'UTF-8') !== false);
        if ($is_tpl && $post->post_status !== 'private') {
            return true;
        }
    }

    return false;
}

function koto_acf_editor_handle_actions()
{
    $current_url = admin_url('admin.php?page=koto-acf-editor');
    // A. 雛型・既存キャラの複製
    if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['acf_action']) && $_POST['acf_action'] === 'copy_template') {
        if (!current_user_can('edit_posts')) {
            wp_die('この操作を行う権限がありません。', 'permission_denied', ['response' => 403]);
        }
        check_admin_referer('koto_acf_copy_template');
        $search_temp_id = 0;
        // こちらも $_POST の実際のキー名から取得する
        if (!empty($_POST['field_editor_search_template']) && is_array($_POST['field_editor_search_template'])) {
            $search_temp_id = intval($_POST['field_editor_search_template'][0]);
        }
        $template_id = $search_temp_id ? $search_temp_id : intval($_POST['template_id'] ?? 0);
        $target_group = sanitize_text_field(wp_unslash((string) ($_POST['target_group'] ?? '')));
        if ($template_id && koto_acf_editor_can_read_source_post($template_id, true)) {
            $template_post = get_post($template_id);
            if ($template_post instanceof WP_Post) {
                // 投稿を作成（強制的に下書き）
                $new_post_id = wp_insert_post([
                    'post_title'  => $template_post->post_title . '（コピー）',
                    'post_status' => 'draft',
                    'post_type'   => $template_post->post_type,
                ]);

                if ($new_post_id && !is_wp_error($new_post_id)) {
                    // 1. メタデータのコピー（データの破損を防ぐため maybe_unserialize を挟む）
                    $meta_data = get_post_meta($template_id);
                    foreach ($meta_data as $key => $values) {
                        foreach ($values as $value) {
                            add_post_meta($new_post_id, $key, maybe_unserialize($value));
                        }
                    }

                    // 2. タクソノミー（ターム情報）のコピー
                    $taxonomies = get_object_taxonomies($template_post->post_type);
                    foreach ($taxonomies as $taxonomy) {
                        $terms = wp_get_object_terms($template_id, $taxonomy, ['fields' => 'ids']);
                        if (!empty($terms) && !is_wp_error($terms)) {
                            wp_set_object_terms($new_post_id, $terms, $taxonomy);
                        }
                    }

                    wp_safe_redirect(add_query_arg(['edit_post_id' => $new_post_id, 'acf_group' => $target_group], $current_url));
                    exit;
                }
            }
        }
    }

    // B. フィールド全体の上書きコピペ処理
    if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['acf_action']) && $_POST['acf_action'] === 'import_single_field') {
        check_admin_referer('koto_acf_import_single_field');
        $target_post_id   = intval($_POST['target_post_id'] ?? 0);
        $source_post_id   = intval($_POST['source_post_id'] ?? 0);
        $source_field_key = sanitize_text_field(wp_unslash((string) ($_POST['source_field_key'] ?? $_POST['field_key'] ?? '')));
        $target_field_raw = sanitize_text_field(wp_unslash((string) ($_POST['target_field_key'] ?? $source_field_key)));
        $field_label      = sanitize_text_field(wp_unslash((string) ($_POST['field_label'] ?? '')));

        $target_field_key = $target_field_raw;
        if (strpos($target_field_raw, 'field_') !== 0 && function_exists('acf_get_field')) {
            $f_obj = acf_get_field($target_field_raw);
            if ($f_obj && isset($f_obj['key'])) {
                $target_field_key = $f_obj['key'];
            }
        }

        $target_post = $target_post_id ? get_post($target_post_id) : null;
        if (
            $target_post instanceof WP_Post
            && $target_post->post_type === 'character'
            && koto_acf_editor_can_read_source_post($source_post_id)
            && $source_field_key
            && $target_field_key
            && current_user_can('edit_post', $target_post_id)
        ) {
            $source_field_obj = function_exists('acf_get_field') ? acf_get_field($source_field_key) : null;
            $value = get_field($source_field_key, $source_post_id, false);

            if ($source_field_key !== $target_field_key && function_exists('koto_acf_convert_to_name_keys') && is_array($value)) {
                if ($source_field_obj && $source_field_obj['type'] === 'repeater') {
                    $converted_value = [];
                    foreach ($value as $row) {
                        $converted_value[] = koto_acf_convert_to_name_keys($row, $source_field_obj);
                    }
                    $value = $converted_value;
                }
            }

            update_field($target_field_key, $value, $target_post_id);

            $redirect_url = add_query_arg([
                'edit_post_id'   => $target_post_id,
                'acf_group'      => sanitize_text_field(wp_unslash((string) ($_GET['acf_group'] ?? ''))),
                'source_post_id' => $source_post_id,
                'source_group'   => sanitize_text_field(wp_unslash((string) ($_GET['source_group'] ?? ''))),
                'imported_field' => urlencode($field_label)
            ], $current_url);
            wp_safe_redirect($redirect_url);
            exit;
        }
    }

    // C. リピーターの「特定の1行」だけを末尾に追加コピペする処理
    if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['acf_action']) && $_POST['acf_action'] === 'import_single_row') {
        check_admin_referer('koto_acf_import_single_row');
        $target_post_id   = intval($_POST['target_post_id'] ?? 0);
        $source_post_id   = intval($_POST['source_post_id'] ?? 0);
        $source_field_key = sanitize_text_field(wp_unslash((string) ($_POST['source_field_key'] ?? $_POST['field_key'] ?? '')));
        $target_field_raw = sanitize_text_field(wp_unslash((string) ($_POST['target_field_key'] ?? $source_field_key)));
        $row_index        = intval($_POST['row_index'] ?? 0);
        $field_label      = sanitize_text_field(wp_unslash((string) ($_POST['field_label'] ?? '')));

        $target_field_key = $target_field_raw;
        if (strpos($target_field_raw, 'field_') !== 0 && function_exists('acf_get_field')) {
            $f_obj = acf_get_field($target_field_raw);
            if ($f_obj && isset($f_obj['key'])) {
                $target_field_key = $f_obj['key'];
            }
        }

        $target_post = $target_post_id ? get_post($target_post_id) : null;
        if (
            $target_post instanceof WP_Post
            && $target_post->post_type === 'character'
            && koto_acf_editor_can_read_source_post($source_post_id)
            && $source_field_key
            && $target_field_key
            && current_user_can('edit_post', $target_post_id)
        ) {
            $source_field_obj = function_exists('acf_get_field') ? acf_get_field($source_field_key) : null;
            // ソースの特定行を取得
            $source_data = get_field($source_field_key, $source_post_id, false);
            $row_data = isset($source_data[$row_index]) ? $source_data[$row_index] : null;

            if ($row_data) {
                if ($source_field_key !== $target_field_key && function_exists('koto_acf_convert_to_name_keys')) {
                    $row_data = koto_acf_convert_to_name_keys($row_data, $source_field_obj);
                }

                // ターゲットの既存データを取得（無い場合は空配列にする）
                $target_data = get_field($target_field_key, $target_post_id, false);
                if (!is_array($target_data)) {
                    $target_data = [];
                }
                // 末尾に行を追加
                $target_data[] = $row_data;
                update_field($target_field_key, $target_data, $target_post_id);
            }

            $redirect_url = add_query_arg([
                'edit_post_id'   => $target_post_id,
                'acf_group'      => sanitize_text_field(wp_unslash((string) ($_GET['acf_group'] ?? ''))),
                'source_post_id' => $source_post_id,
                'source_group'   => sanitize_text_field(wp_unslash((string) ($_GET['source_group'] ?? ''))),
                'imported_row'   => urlencode($field_label . ' の 行' . ($row_index + 1))
            ], $current_url);
            wp_safe_redirect($redirect_url);
            exit;
        }
    }
    // --- 追加: 複数行の一括追加コピペ処理 ---
    if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['acf_action']) && $_POST['acf_action'] === 'import_multiple_rows') {
        check_admin_referer('koto_acf_import_multiple_rows');
        $target_post_id = intval($_POST['target_post_id'] ?? 0);
        $source_post_id = intval($_POST['source_post_id'] ?? 0);
        $copy_items_json = wp_unslash((string) ($_POST['copy_items_json'] ?? ''));
        $copy_items = json_decode($copy_items_json, true);

        $target_post = $target_post_id ? get_post($target_post_id) : null;
        if (
            $target_post instanceof WP_Post
            && $target_post->post_type === 'character'
            && koto_acf_editor_can_read_source_post($source_post_id)
            && is_array($copy_items)
            && current_user_can('edit_post', $target_post_id)
        ) {
            $fields_to_update = [];
            foreach ($copy_items as $item) {
                if (
                    !is_array($item)
                    || empty($item['field_key'])
                    || !is_string($item['field_key'])
                    || !isset($item['row_index'])
                ) {
                    continue;
                }
                $src_key = sanitize_text_field($item['field_key']);
                $tgt_key_raw = (!empty($item['target_field_key']) && is_string($item['target_field_key']))
                    ? sanitize_text_field($item['target_field_key'])
                    : $src_key;

                $tgt_key = $tgt_key_raw;
                if (strpos($tgt_key_raw, 'field_') !== 0 && function_exists('acf_get_field')) {
                    $f_obj = acf_get_field($tgt_key_raw);
                    if ($f_obj && isset($f_obj['key'])) {
                        $tgt_key = $f_obj['key'];
                    }
                }

                $row_idx = intval($item['row_index']);
                if ($src_key === '' || $tgt_key === '' || $row_idx < 0) {
                    continue;
                }
                $fields_to_update[$src_key][$tgt_key][] = $row_idx;
            }

            foreach ($fields_to_update as $src_key => $targets) {
                $source_field_obj = function_exists('acf_get_field') ? acf_get_field($src_key) : null;
                $source_data = get_field($src_key, $source_post_id, false);

                foreach ($targets as $tgt_key => $row_indices) {
                    $target_data = get_field($tgt_key, $target_post_id, false);
                    if (!is_array($target_data)) $target_data = [];

                    foreach ($row_indices as $row_index) {
                        if (isset($source_data[$row_index])) {
                            $row_data = $source_data[$row_index];

                            if ($src_key !== $tgt_key && function_exists('koto_acf_convert_to_name_keys')) {
                                $row_data = koto_acf_convert_to_name_keys($row_data, $source_field_obj);
                            }

                            $target_data[] = $row_data;
                        }
                    }
                    update_field($tgt_key, $target_data, $target_post_id);
                }
            }
            $redirect_url = add_query_arg([
                'edit_post_id' => $target_post_id,
                'acf_group' => sanitize_text_field(wp_unslash((string) ($_GET['acf_group'] ?? ''))),
                'source_post_id' => $source_post_id,
                'source_group' => sanitize_text_field(wp_unslash((string) ($_GET['source_group'] ?? ''))),
                'imported_multiple' => count($copy_items)
            ], $current_url);
            wp_safe_redirect($redirect_url);
            exit;
        }
    }

    // D. MCPレビュー確認完了アクション
    if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['acf_action']) && $_POST['acf_action'] === 'dismiss_mcp_review') {
        $post_id = intval($_POST['edit_post_id'] ?? 0);
        check_admin_referer('koto_mcp_dismiss_review_' . $post_id);
        if ($post_id && current_user_can('edit_post', $post_id)) {
            koto_mcp_mark_post_reviewed($post_id, get_current_user_id());
            $redirect_url = add_query_arg([
                'edit_post_id' => $post_id,
                'acf_group'    => sanitize_text_field($_GET['acf_group'] ?? 'group_69204fa4dd82e'),
                'mcp_reviewed' => 1,
            ], $current_url);
            wp_safe_redirect($redirect_url);
            exit;
        }
    }

    // E. カスタムステータス・アイキャッチ保存
    add_action('acf/save_post', function ($post_id) {
        $saved_post = get_post($post_id);
        if (!($saved_post instanceof WP_Post) || $saved_post->post_type !== 'character') {
            return;
        }

        $is_protected = function_exists('koto_mcp_is_protected_template_post')
            ? koto_mcp_is_protected_template_post($saved_post)
            : ((int) $saved_post->ID === 3683 || mb_strpos((string) $saved_post->post_title, '雛型', 0, 'UTF-8') !== false || mb_strpos((string) $saved_post->post_title, '雛形', 0, 'UTF-8') !== false);

        if (!$is_protected && isset($_POST['custom_post_status']) && in_array($_POST['custom_post_status'], ['draft', 'publish'], true)) {
            $new_status = sanitize_key((string) $_POST['custom_post_status']);
            if ($new_status === 'publish' && !current_user_can('publish_post', $post_id)) {
                return;
            }
            if (!current_user_can('edit_post', $post_id)) {
                return;
            }
            wp_update_post(['ID' => $post_id, 'post_status' => $new_status]);
            if ($new_status === 'publish') {
                koto_mcp_mark_post_reviewed($post_id, get_current_user_id());
            }
        }

        // 指定のフォールバック画像URL
        $fallback_url = 'https://www.kotodaman-db.com/wp-content/uploads/2026/02/%E7%84%A1%E9%A1%8C51_20260205005357-768x640.png';

        $image_val = get_field('character_image', $post_id);
        $attach_id = 0;

        // 取得値がIDならそのまま、URLなら添付IDを探す
        if (!empty($image_val)) {
            if (is_numeric($image_val)) {
                $attach_id = (int)$image_val;
            } else {
                $attach_id = attachment_url_to_postid($image_val);
            }
        }

        if ($attach_id) {
            set_post_thumbnail($post_id, $attach_id);
            // フィールドにIDを確実に保存
            update_field('character_image', $attach_id, $post_id);
        } else {
            $post_title = get_the_title($post_id);
            if (!empty(strpos($post_title, '雛'))) {
                // フォールバック画像が既にメディアにあればそれを利用
                $fallback_attach = attachment_url_to_postid($fallback_url);
                if (!$fallback_attach) {
                    // メディアに無ければサイドロードして登録する
                    require_once ABSPATH . 'wp-admin/includes/file.php';
                    require_once ABSPATH . 'wp-admin/includes/media.php';
                    require_once ABSPATH . 'wp-admin/includes/image.php';

                    $tmp = download_url($fallback_url);
                    if (!is_wp_error($tmp)) {
                        $file_array = [
                            'name'     => basename($fallback_url),
                            'tmp_name' => $tmp,
                        ];
                        $sideload_id = media_handle_sideload($file_array, $post_id);
                        if (!is_wp_error($sideload_id)) {
                            $fallback_attach = $sideload_id;
                        } else {
                            @unlink($tmp);
                            $fallback_attach = 0;
                        }
                    }
                }

                if (!empty($fallback_attach)) {
                    set_post_thumbnail($post_id, $fallback_attach);
                    update_field('character_image', $fallback_attach, $post_id);
                } else {
                    // 最終手段: サムネイル削除し、フィールドにURLを直接保存
                    delete_post_thumbnail($post_id);
                    update_field('character_image', $fallback_url, $post_id);
                }
            }
        }
    }, 20);

    if (function_exists('acf_form_head')) acf_form_head();
}

// プレビュー表示用ヘルパー
if (!function_exists('koto_acf_render_preview_html')) {
    function koto_acf_render_preview_html($value, $depth = 0)
    {
        if (empty($value) && $value !== '0' && $value !== 0) return '<span style="color:#aaa;">データなし</span>';
        if (is_array($value)) {
            if (isset($value['url']) && isset($value['title'])) return '🖼️ ' . esc_html($value['title']);
            if (isset($value['term_id']) && isset($value['name'])) return esc_html($value['name']);

            $items = [];
            foreach ($value as $k => $v) {
                if (is_string($k) && strpos($k, 'field_') === 0) continue;
                $rendered = koto_acf_render_preview_html($v, $depth + 1);
                if ($rendered !== '<span style="color:#aaa;">データなし</span>' && $rendered !== '') {

                    // ★修正: 英語のフィールド名($k)から、日本語のラベルを取得する
                    $key_text = '';
                    if (is_numeric($k)) {
                        $key_text = '行' . ($k + 1);
                    } else {
                        $f_obj = function_exists('acf_get_field') ? acf_get_field($k) : false;
                        // ラベルが取得できればラベルを、できなければ元のフィールド名を表示
                        $key_text = ($f_obj && isset($f_obj['label'])) ? esc_html($f_obj['label']) : esc_html($k);
                    }

                    $items[] = "<div style='margin-bottom:3px;'><strong style='color:#555;'>{$key_text}:</strong> {$rendered}</div>";
                }
            }
            if (empty($items)) return '<span style="color:#aaa;">データなし</span>';
            $margin = $depth > 0 ? 'margin-left: 10px; border-left: 2px solid #ddd; padding-left: 8px;' : '';
            return '<div style="' . $margin . '">' . implode('', $items) . '</div>';
        } elseif (is_object($value)) {
            if (isset($value->name)) return esc_html($value->name);
            if (isset($value->post_title)) return esc_html($value->post_title);
            return 'Object';
        } else {
            return esc_html(wp_trim_words((string)$value, 15));
        }
    }
}

function koto_acf_editor_page_html()
{
    $compatible_fields = [
        'first_trait_loop' => [
            ['name' => 'first_trait_loop', 'label' => 'とくせい1'],
            ['name' => 'second_trait_loop', 'label' => 'とくせい2'],
        ],
        'second_trait_loop' => [
            ['name' => 'first_trait_loop', 'label' => 'とくせい1'],
            ['name' => 'second_trait_loop', 'label' => 'とくせい2'],
        ],
        'waza_group_loop' => [
            ['name' => 'waza_group_loop', 'label' => 'わざ'],
            ['name' => 'sugowaza_group_loop', 'label' => 'すごわざ'],
        ],
        'sugowaza_group_loop' => [
            ['name' => 'waza_group_loop', 'label' => 'わざ'],
            ['name' => 'sugowaza_group_loop', 'label' => 'すごわざ'],
        ],
    ];

    $field_group_keys = [
        'group_69204fa4dd82e' => '基本データ',
        'group_6937900895bf1' => 'わざ、すごわざ',
        'group_693790bd6b499' => 'ことわざ',
        'group_693969515ca4d' => 'リーダーとくせい',
        'group_69d4b6b256263' => 'ミラクルリーダー',
        'group_693790ee221c3' => 'とくせい',
        'group_693971a11a6b2' => '祝福',
        'group_693c070768756' => 'EXスキル',
        'group_6a4f2651659aa' => 'EX祝福',
    ];
    $template_post_ids = [2947 => '', 2023 => '', 2637 => '', 2638 => '', 3845 => '', 4603 => '',5294 => '',];

    if (function_exists('acf_get_field_group')) {
        foreach ($field_group_keys as $key => $name) {
            if ($name === '') {
                $group = acf_get_field_group($key);
                $field_group_keys[$key] = $group ? $group['title'] : '未定義グループ';
            }
        }
    }
    foreach ($template_post_ids as $id => $name) {
        if ($name === '') {
            $title = get_the_title($id);
            $template_post_ids[$id] = $title ? $title : '未定義の投稿';
        }
    }

    // ★修正: ACFが実際に送信してくるキー（field_editor_***）からIDを抽出する
    // ★修正: ACFの検索から来た場合と、コピー後のリダイレクトで来た場合の両方に対応
    $edit_post_id = koto_acf_editor_get_current_edit_post_id();
    $edit_permission_denied = false;
    if ($edit_post_id > 0 && !current_user_can('edit_post', $edit_post_id)) {
        $edit_permission_denied = true;
        $edit_post_id = 0;
    }

    $edit_group = isset($_GET['acf_group']) ? sanitize_text_field($_GET['acf_group']) : '';

    $source_post_id = 0;
    if (!empty($_GET['field_editor_source_post']) && is_array($_GET['field_editor_source_post'])) {
        $source_post_id = intval($_GET['field_editor_source_post'][0]);
    } elseif (!empty($_GET['source_post_id'])) {
        $source_post_id = intval($_GET['source_post_id']);
    }
    if ($source_post_id && !koto_acf_editor_can_read_source_post($source_post_id)) {
        $source_post_id = 0;
    }

    $source_group = isset($_GET['source_group']) ? sanitize_text_field($_GET['source_group']) : '';

    $target_title = $edit_post_id ? get_the_title($edit_post_id) : '【未選択】';
    $source_title = $source_post_id ? get_the_title($source_post_id) : '【未選択】';
    $target_short_title = ($edit_post_id && function_exists('koto_get_short_character_name'))
        ? koto_get_short_character_name($target_title)
        : $target_title;
    $current_group_label = ($edit_group && isset($field_group_keys[$edit_group]))
        ? $field_group_keys[$edit_group]
        : '項目未選択';
    $edit_post_status = $edit_post_id ? get_post_status($edit_post_id) : '';
    $can_save_mobile = ($edit_post_id && $edit_group);
    $is_map_group = ($edit_group === 'group_6937900895bf1' || $edit_group === 'group_693790bd6b499');
    $edit_preview_link = '';
    if ($edit_post_id) {
        $edit_preview_link = ($edit_post_status === 'publish') ? get_permalink($edit_post_id) : get_preview_post_link($edit_post_id);
    }
    $source_preview_link = '';
    if ($source_post_id) {
        $s_status_top = get_post_status($source_post_id);
        $source_preview_link = ($s_status_top === 'publish') ? get_permalink($source_post_id) : get_preview_post_link($source_post_id);
    }
    if ($edit_post_status === 'publish') {
        $mobile_save_btn_label = '公開';
        $mobile_status_label = '公開済み';
        $mobile_status_class = 'is-publish';
    } elseif ($edit_post_status === 'draft') {
        $mobile_save_btn_label = '下書き';
        $mobile_status_label = '下書き';
        $mobile_status_class = 'is-draft';
    } else {
        $mobile_save_btn_label = '保存';
        $mobile_status_label = $edit_post_status ? $edit_post_status : '未選択';
        $mobile_status_class = 'is-other';
    }
?>

    <div class="wrap acf-editor-wrap" data-has-edit-post="<?php echo $edit_post_id ? '1' : '0'; ?>" data-has-source-post="<?php echo $source_post_id ? '1' : '0'; ?>">
        <!-- スマホ専用：上部固定コントロールバー（開閉対応・常時クイックリンク・右上単一保存ボタン・パネル切替） -->
        <div id="koto-mobile-top-bar" class="koto-mobile-top-bar">
            <div class="koto-mobile-top-row">
                <button type="button" id="koto-mobile-bar-toggle" class="koto-mobile-bar-toggle-btn" aria-expanded="true" aria-controls="koto-mobile-panel-tabs" title="上部バーを開閉">
                    <span class="koto-mobile-bar-toggle-icon" aria-hidden="true">▲</span>
                </button>
                <div class="koto-mobile-quick-links" aria-label="クイックリンク">
                    <?php if ($edit_preview_link) : ?>
                        <a href="<?php echo esc_url($edit_preview_link); ?>" target="_blank" class="button koto-mobile-quick-btn" title="編集中キャラの記事を別タブで確認">編集中</a>
                    <?php endif; ?>
                    <?php if ($source_preview_link) : ?>
                        <a href="<?php echo esc_url($source_preview_link); ?>" target="_blank" class="button koto-mobile-quick-btn" title="コピー元キャラの記事を別タブで確認">コピー元</a>
                    <?php endif; ?>
                    <a href="https://kotodaman-db.com/magnification-calc/" target="_blank" class="button koto-mobile-quick-btn" title="倍率計算ページを別タブで開く">倍率</a>
                    <?php if ($is_map_group) : ?>
                        <button type="button" id="koto-mobile-show-map-btn" class="button koto-mobile-quick-btn" title="マップ内容を確認">Map</button>
                    <?php endif; ?>
                </div>
                <div class="koto-mobile-bar-actions">
                    <div class="koto-mobile-save-dropdown">
                        <?php if ($can_save_mobile) : ?>
                            <button type="button" id="koto-mobile-save-trigger" class="button button-primary koto-mobile-save-trigger <?php echo esc_attr($mobile_status_class); ?>" aria-expanded="false" aria-haspopup="true">
                                <span class="koto-mobile-status-dot" aria-hidden="true"></span>
                                <span class="koto-mobile-save-text"><?php echo esc_html($mobile_save_btn_label); ?></span>
                                <span class="koto-mobile-save-caret" aria-hidden="true">▼</span>
                            </button>
                            <div id="koto-mobile-save-menu" class="koto-mobile-save-menu" role="menu" aria-hidden="true">
                                <div class="koto-mobile-save-menu-status">
                                    状態: <strong class="koto-status-text <?php echo esc_attr($mobile_status_class); ?>"><?php echo esc_html($mobile_status_label); ?></strong>
                                </div>
                                <button type="button" class="button button-primary koto-mobile-save-option" data-save-action="publish" role="menuitem">公開 / 更新</button>
                                <button type="button" class="button koto-mobile-save-option" data-save-action="draft" role="menuitem">下書き保存</button>
                            </div>
                        <?php else : ?>
                            <button type="button" class="button koto-mobile-save-trigger is-disabled" disabled>未選択</button>
                        <?php endif; ?>
                    </div>
                </div>
            </div>
            <div id="koto-mobile-panel-tabs" class="koto-mobile-panel-tabs" role="tablist" aria-label="編集ツール切替">
                <button type="button" class="koto-mobile-panel-tab" data-mobile-panel-target="group" aria-expanded="false">項目</button>
                <button type="button" class="koto-mobile-panel-tab" data-mobile-panel-target="character" aria-expanded="false">キャラ</button>
                <button type="button" class="koto-mobile-panel-tab" data-mobile-panel-target="template" aria-expanded="false">新規</button>
                <button type="button" class="koto-mobile-panel-tab" data-mobile-panel-target="auto-input" aria-expanded="false">自動入力</button>
                <button type="button" id="koto-mobile-copy-overlay-btn" class="koto-mobile-panel-tab koto-mobile-copy-overlay-btn <?php echo ($source_post_id && $source_group) ? 'has-source' : ''; ?>" aria-expanded="false" title="コピー元データ（コピーボタン）をオーバーレイ表示">📦コピー</button>
            </div>
        </div>
        <div id="koto-mobile-backdrop" class="koto-mobile-backdrop" aria-hidden="true"></div>

        <h1 class="wp-heading-inline koto-editor-page-title">コトダマンDB エディタ</h1>
        <?php if ($edit_permission_denied) : ?>
            <div class="notice notice-error">
                <p>指定された投稿を編集する権限がありません（自分の投稿または AI-assistant の投稿のみ編集できます）。</p>
            </div>
        <?php endif; ?>
        <div id="koto-sticky-bar" class="acf-sticky-actions koto-mobile-panel koto-mobile-panel-group" data-mobile-panel="group">
            <div class="koto-mobile-panel-bar">
                <strong>フィールド選択・確認</strong>
                <button type="button" class="button button-small koto-mobile-panel-close">× 閉じる</button>
            </div>
            <div class="koto-sticky-left">
                <div class="koto-sticky-site-links">
                    <strong class="koto-sticky-site-label">🌐 サイト確認:</strong>
                    <?php
                    if ($edit_post_id) {
                        $t_status = get_post_status($edit_post_id);
                        $t_link = ($t_status === 'publish') ? get_permalink($edit_post_id) : get_preview_post_link($edit_post_id);
                        echo '<a href="' . esc_url($t_link) . '" target="_blank" class="button koto-sticky-util-btn">📝 左(編集中)を見る</a>';
                    }
                    if ($source_post_id) {
                        $s_status = get_post_status($source_post_id);
                        $s_link = ($s_status === 'publish') ? get_permalink($source_post_id) : get_preview_post_link($source_post_id);
                        echo '<a href="' . esc_url($s_link) . '" target="_blank" class="button koto-sticky-util-btn">📦 右(コピー元)を見る</a>';
                    }
                    ?>
                </div>

                <div class="koto-sticky-tools">
                    <a href="https://kotodaman-db.com/magnification-calc/" target="_blank" class="button koto-sticky-util-btn">倍率計算</a>
                    <?php if ($edit_group === 'group_6937900895bf1' || $edit_group === 'group_693790bd6b499') : ?>
                        <!-- Map手動選択ドロップダウン -->
                        <select id="koto-manual-map-select" class="koto-manual-map-select">
                            <option value="">🗺️ Map手動選択...</option>
                            <optgroup label="全体攻撃">
                                <option value="allOppoMaps_0">ブラスト</option>
                                <option value="allOppoMaps_1">ストーム</option>
                            </optgroup>
                            <optgroup label="単体攻撃">
                                <option value="singleOppoMaps_0">ランス</option>
                                <option value="singleOppoMaps_1">クロー</option>
                                <option value="singleOppoMaps_2">スラッシュ</option>
                                <option value="singleOppoMaps_3">ショット</option>
                                <option value="singleOppoMaps_4">ブロー</option>
                            </optgroup>
                            <optgroup label="単体連撃">
                                <option value="singleOppoMaps_5">ブレイド</option>
                                <option value="singleOppoMaps_6">ナックル</option>
                            </optgroup>
                            <optgroup label="ランダム複数">
                                <option value="multiRandomMaps_0">ブラスター</option>
                                <option value="multiRandomMaps_1">ラッシュ</option>
                            </optgroup>
                        </select>
                        <button type="button" id="koto-lock-map-btn" class="button koto-sticky-util-btn" title="現在のマップを固定">🔒 マップ固定</button>
                        <button type="button" id="koto-show-map-btn" class="button koto-sticky-util-btn" title="マップ内容を表示">マップ内容確認</button>
                    <?php endif; ?>
                </div>
            </div>

            <div class="acf-sticky-group-tabs">
                <?php foreach ($field_group_keys as $key => $name): ?>
                    <button type="button" class="button group-switch-btn <?php echo ($edit_group === $key) ? 'button-primary' : ''; ?>" data-group="<?php echo esc_attr($key); ?>">
                        <?php echo esc_html($name); ?>
                    </button>
                <?php endforeach; ?>
            </div>

            <script>
                var kotoCurrentPostStatus = "<?php echo $edit_post_id ? esc_js(get_post_status($edit_post_id)) : ''; ?>";
            </script>
            <div class="koto-sticky-save-group">
                <?php if ($edit_post_id && $edit_group): ?>
                    <div class="koto-sticky-status-wrap">
                        <?php
                        $t_status = get_post_status($edit_post_id);
                        if ($t_status === 'publish') {
                            echo '<span class="koto-sticky-status-badge is-publish">公開済み</span>';
                        } elseif ($t_status === 'draft') {
                            echo '<span class="koto-sticky-status-badge is-draft">下書き</span>';
                        } else {
                            echo '<span class="koto-sticky-status-badge is-other">' . esc_html($t_status) . '</span>';
                        }
                        ?>
                    </div>
                    <div class="koto-sticky-save-btns">
                        <button type="button" class="button koto-sticky-draft-btn" id="btn_draft_sticky">下書き保存</button>
                        <button type="button" class="button button-primary button-large koto-sticky-publish-btn" id="btn_publish_sticky">公開 / 更新 </button>
                    </div>
                <?php else: ?>
                    <span class="koto-sticky-save-hint">※左のキャラを指定すると保存できます</span>
                <?php endif; ?>
            </div>
        </div>
        <div class="notice notice-info koto-editor-shortcuts-notice">
            <p class="koto-editor-shortcuts-text"><strong>⌨️ ショートカットキー一覧：</strong>
                <code class="koto-shortcut-key">Ctrl + S</code>: 公開/更新&emsp;|&emsp;
                <code class="koto-shortcut-key">Ctrl + Enter</code>: チェックした行を一括コピー&emsp;|&emsp;
                <code class="koto-shortcut-key">Ctrl + Shift + Alt + D</code>: フォーカス中の行を削除&emsp;|&emsp;
                <code class="koto-shortcut-key">Ctrl + Shift + Alt + T</code>: リピーター先頭へ
            </p>
        </div>

        <?php if (isset($_GET['imported_multiple'])) : ?>
            <div class="notice notice-success is-dismissible">
                <p><strong><?php echo intval($_GET['imported_multiple']); ?> 件</strong> の行データを一括で左へ追加コピーしました。</p>
            </div>
        <?php endif; ?>

        <div class="acf-editor-top-panel koto-top-selector-panel koto-mobile-panel koto-mobile-panel-character" data-mobile-panel="character">
            <div class="koto-mobile-panel-bar">
                <strong>編集キャラ・コピー元選択</strong>
                <button type="button" class="button button-small koto-mobile-panel-close">× 閉じる</button>
            </div>
            <form method="GET" action="" class="koto-sync-selector-form">
                <input type="hidden" name="page" value="koto-acf-editor">
                <div class="acf-sync-panel-flex">
                    <div class="acf-sync-col">
                        <div class="koto-editor-col-header">
                            <strong class="koto-editor-left-title">📝【左】編集・インポート先のキャラと項目:</strong>
                            <button type="button" id="koto-filter-draft-btn" class="button button-small koto-filter-draft-btn" aria-pressed="false" title="左側のキャラ候補を下書きのみに絞り込みます">
                                下書きのみ
                            </button>
                        </div>
                        <input type="hidden" name="edit_post_id" id="real_edit_post_id" value="<?php echo esc_attr($edit_post_id ? $edit_post_id : ''); ?>">

                        <div class="acf-field acf-field-relationship koto-selector-relationship" data-type="relationship" data-name="_dummy_edit_post_id" data-key="field_editor_edit_post">
                            <div class="acf-input">
                                <?php
                                acf_render_field([
                                    'type'          => 'relationship',
                                    'name'          => '_dummy_edit_post_id', // ★修正: ダミーの名前に変更
                                    'key'           => 'field_editor_edit_post', // 先ほどの権限フックと連動するキー
                                    'post_type'     => ['character'],
                                    'filters'       => ['search', 'taxonomy'], // 検索窓とタクソノミー絞り込みを表示
                                    'elements'      => ['featured_image'], // アイキャッチ画像を表示
                                    'return_format' => 'id',
                                    'value'         => $edit_post_id ? [$edit_post_id] : [],
                                ]);
                                ?>
                            </div>
                        </div>
                        <select name="acf_group" class="koto-selector-group-select">
                            <?php foreach ($field_group_keys as $key => $name) echo '<option value="' . esc_attr($key) . '" ' . selected($edit_group, $key, false) . '>' . esc_html($name) . '</option>'; ?>
                        </select>
                    </div>

                    <div class="acf-sync-arrow">
                        <span class="koto-sync-arrow-icon">⇔</span>
                    </div>

                    <div class="acf-sync-col koto-sync-col-source">
                        <details class="koto-source-selector-details" open>
                            <summary class="koto-source-selector-summary">
                                📦 コピー元キャラを選択<?php echo $source_post_id ? '（現在: ' . esc_html($source_title) . '）' : '（タップで展開）'; ?>
                            </summary>
                            <div class="koto-source-selector-inner">
                                <strong class="koto-editor-right-title">📦【右】コピー元のキャラと項目:</strong>
                                <input type="hidden" name="source_post_id" id="real_source_post_id" value="<?php echo esc_attr($source_post_id ? $source_post_id : ''); ?>">

                                <div class="acf-field acf-field-relationship koto-selector-relationship" data-type="relationship" data-name="_dummy_source_post_id" data-key="field_editor_source_post">
                                    <div class="acf-input">
                                        <?php
                                        acf_render_field([
                                            'type'          => 'relationship',
                                            'name'          => '_dummy_source_post_id', // ★修正: ダミーの名前に変更
                                            'key'           => 'field_editor_source_post',
                                            'post_type'     => ['character'],
                                            'filters'       => ['search', 'taxonomy'],
                                            'elements'      => ['featured_image'],
                                            'return_format' => 'id',
                                            'value'         => $source_post_id ? [$source_post_id] : [],
                                        ]);
                                        ?>
                                    </div>
                                </div>
                                <select name="source_group" class="koto-selector-group-select">
                                    <?php foreach ($field_group_keys as $key => $name) echo '<option value="' . esc_attr($key) . '" ' . selected($source_group, $key, false) . '>' . esc_html($name) . '</option>'; ?>
                                </select>
                            </div>
                        </details>
                    </div>
                </div>

                <div class="koto-sync-submit-wrap">
                    <button type="submit" class="button button-primary button-large koto-sync-submit-btn">この組み合わせで左右を同時に読み込む</button>
                </div>
            </form>
        </div>

        <?php if (isset($_GET['imported_field'])) : ?>
            <div class="notice notice-success is-dismissible">
                <p><strong>「<?php echo esc_html(urldecode($_GET['imported_field'])); ?>」</strong> の全体データを上書きコピーしました。</p>
            </div>
        <?php endif; ?>
        <?php if (isset($_GET['imported_row'])) : ?>
            <div class="notice notice-success is-dismissible">
                <p><strong>「<?php echo esc_html(urldecode($_GET['imported_row'])); ?>」</strong> のデータを末尾に追加コピーしました。</p>
            </div>
        <?php endif; ?>

        <div class="acf-editor-top-panel koto-template-panel koto-mobile-panel koto-mobile-panel-template" data-mobile-panel="template">
            <div class="koto-mobile-panel-bar">
                <strong>雛型から新規作成</strong>
                <button type="button" class="button button-small koto-mobile-panel-close">× 閉じる</button>
            </div>
            <form method="POST" action="" class="acf-template-form">
                <?php wp_nonce_field('koto_acf_copy_template'); ?>
                <input type="hidden" name="acf_action" value="copy_template">
                <strong>雛型から新規作成:</strong>
                <select name="template_id">
                    <option value="">-- 雛型を選択 --</option>
                    <?php foreach ($template_post_ids as $id => $name) echo '<option value="' . esc_attr($id) . '">' . esc_html($name) . '</option>'; ?>
                </select>
                <span class="koto-template-or-label">または任意のキャラを検索:</span>
                <input type="hidden" name="search_template_id" id="real_search_template_id" value="">

                <div class="acf-field acf-field-relationship koto-template-search-field" data-type="relationship" data-name="_dummy_search_template_id" data-key="field_editor_search_template">
                    <div class="acf-input">
                        <?php
                        acf_render_field([
                            'type'          => 'relationship',
                            'name'          => '_dummy_search_template_id', // ★修正: ダミーの名前に変更
                            'key'           => 'field_editor_search_template',
                            'post_type'     => ['character'],
                            'filters'       => ['search'],
                            'elements'      => ['featured_image'],
                            'return_format' => 'id',
                            'value'         => [],
                        ]);
                        ?>
                    </div>
                </div>

                <select name="target_group">
                    <?php foreach ($field_group_keys as $key => $name) echo '<option value="' . esc_attr($key) . '">' . esc_html($name) . '</option>'; ?>
                </select>
                <button type="submit" class="button button-secondary" onclick="return confirm('選択した雛型を複製して新しい下書きを作成しますか？');">複製して作成</button>
            </form>
        </div>
        <?php
        $sugowaza_condition_guide = "実装済み(以上と「」は省略可能) \n 例：4m、ただs4m、いうi4m、いきものt \n 文字:m、コンボ:c、テーマ:t、頭文字:s、語尾:e、含む:i";

        // //要チェック: エディタUIの祝福テンプレート選択肢と表示ラベル（CSVの「祝福テンプレート」と連動）
        $blessing_template_choices = function_exists('koto_get_blessing_template_choices') ? koto_get_blessing_template_choices() : [];
        $token_registry = function_exists('koto_get_blessing_token_registry') ? koto_get_blessing_token_registry() : [];
        $blessing_tokens_for_ui = function_exists('koto_get_blessing_tokens_with_icons') ? koto_get_blessing_tokens_with_icons() : [];
        $blessing_attr_options = ['火', '水', '木', '光', '闇', '冥', '天'];
        $blessing_species_options = ['神', '魔', '英', '龍', '獣', '霊', '物', '妖'];
        $is_edit_post_star5 = ($edit_post_id && function_exists('koto_is_blessing_star5_rarity')) ? koto_is_blessing_star5_rarity(null, $edit_post_id) : false;

        $render_blessing_auto_input_box = static function ($prefix) use ($blessing_template_choices, $token_registry, $blessing_tokens_for_ui, $blessing_attr_options, $blessing_species_options, $is_edit_post_star5) {
        ?>
            <div class="koto-blessing-auto-input-box" id="<?php echo esc_attr($prefix); ?>_auto_input_box" data-prefix="<?php echo esc_attr($prefix); ?>">
                <!-- レアリティ連動設定（★6 / ★5） -->
                <div class="koto-blessing-rarity-row">
                    <span class="koto-blessing-sub-label">キャラレア度：</span>
                    <select id="<?php echo esc_attr($prefix); ?>_rarity_select" class="koto-blessing-rarity-select">
                        <option value="" <?php selected(!$is_edit_post_star5); ?>>★6（通常：キラー10~20% / 15~25%）</option>
                        <option value="5" <?php selected($is_edit_post_star5); ?>>★5（キラー値 -5：5~15% / 10~20%）</option>
                    </select>
                </div>

                <!-- 1. テンプレート選択・展開セクション -->
                <div class="koto-blessing-section koto-blessing-tpl-section">
                    <div class="koto-blessing-section-header">
                        <span class="koto-blessing-sub-label">【テンプレートから一括セット】</span>
                    </div>
                    <div class="koto-blessing-tpl-controls">
                        <select id="<?php echo esc_attr($prefix); ?>_template_select" class="koto-blessing-template-select">
                            <option value="">-- テンプレートを選択 --</option>
                            <?php foreach ($blessing_template_choices as $tpl_val => $tpl_label) : ?>
                                <option value="<?php echo esc_attr($tpl_val); ?>"><?php echo esc_html($tpl_label); ?></option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <div class="koto-blessing-tpl-presets">
                        <span class="koto-blessing-preset-hint">展開時キラー対象プリセット：</span>
                        <div class="koto-blessing-preset-group">
                            <span>属性1:</span>
                            <select class="koto-blessing-preset-attr" id="<?php echo esc_attr($prefix); ?>_preset_attr1">
                                <option value="">--</option>
                                <?php foreach ($blessing_attr_options as $a) : ?>
                                    <option value="<?php echo esc_attr($a); ?>"><?php echo esc_html($a); ?></option>
                                <?php endforeach; ?>
                            </select>
                            <span>属性2:</span>
                            <select class="koto-blessing-preset-attr" id="<?php echo esc_attr($prefix); ?>_preset_attr2">
                                <option value="">--</option>
                                <?php foreach ($blessing_attr_options as $a) : ?>
                                    <option value="<?php echo esc_attr($a); ?>"><?php echo esc_html($a); ?></option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                        <div class="koto-blessing-preset-group">
                            <span>種族1:</span>
                            <select class="koto-blessing-preset-species" id="<?php echo esc_attr($prefix); ?>_preset_species1">
                                <option value="">--</option>
                                <?php foreach ($blessing_species_options as $s) : ?>
                                    <option value="<?php echo esc_attr($s); ?>"><?php echo esc_html($s); ?></option>
                                <?php endforeach; ?>
                            </select>
                            <span>種族2:</span>
                            <select class="koto-blessing-preset-species" id="<?php echo esc_attr($prefix); ?>_preset_species2">
                                <option value="">--</option>
                                <?php foreach ($blessing_species_options as $s) : ?>
                                    <option value="<?php echo esc_attr($s); ?>"><?php echo esc_html($s); ?></option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                    </div>
                    <div class="koto-blessing-tpl-actions">
                        <button type="button" class="button button-small koto-btn-apply-template" data-prefix="<?php echo esc_attr($prefix); ?>">テンプレートを展開してセット（置換）</button>
                        <button type="button" class="button button-small koto-btn-append-template" data-prefix="<?php echo esc_attr($prefix); ?>">末尾に追加</button>
                    </div>
                </div>

                <!-- 2. トークン選択＆追加セクション (Select2) -->
                <div class="koto-blessing-section koto-blessing-token-section">
                    <div class="koto-blessing-section-header">
                        <span class="koto-blessing-sub-label">【トークンを追加】</span>
                    </div>
                    <div class="koto-blessing-token-controls">
                        <select id="<?php echo esc_attr($prefix); ?>_token_select" class="koto-blessing-token-select">
                            <option value="">-- トークンを選択 --</option>
                            <?php foreach ($token_registry as $t_key => $t_def) : 
                                $t_info       = $blessing_tokens_for_ui[$t_key] ?? [];
                                $t_is_gimmick = !empty($t_info['is_gimmick']) ? '1' : '0';
                                $t_is_super   = !empty($t_info['is_super']) ? '1' : '0';
                                $t_icon_url   = $t_info['icon_url'] ?? '';
                            ?>
                                <option value="<?php echo esc_attr($t_key); ?>" 
                                    data-is-gimmick="<?php echo esc_attr($t_is_gimmick); ?>" 
                                    data-is-super="<?php echo esc_attr($t_is_super); ?>" 
                                    data-icon="<?php echo esc_url($t_icon_url); ?>">
                                    <?php echo esc_html(($t_def['label'] ?? $t_key) . " ({$t_key})"); ?>
                                </option>
                            <?php endforeach; ?>
                        </select>
                        <button type="button" class="button button-small koto-btn-add-token" data-prefix="<?php echo esc_attr($prefix); ?>">＋ トークンを追加</button>
                    </div>
                </div>

                <!-- 3. 自由入力追加セクション -->
                <div class="koto-blessing-section koto-blessing-free-section">
                    <div class="koto-blessing-section-header">
                        <span class="koto-blessing-sub-label">【自由入力を追加】</span>
                    </div>
                    <div class="koto-blessing-free-controls">
                        <input type="text" class="acf-auto-input-text koto-blessing-free-pt" id="<?php echo esc_attr($prefix); ?>_free_pt" placeholder="pt (例:20)">
                        <textarea class="acf-auto-input-text auto-resize koto-blessing-free-text" id="<?php echo esc_attr($prefix); ?>_free_text" placeholder="とくせい文言を入力（非レベル制として自動入力）" rows="1"></textarea>
                        <button type="button" class="button button-small koto-btn-add-free" data-prefix="<?php echo esc_attr($prefix); ?>">＋ 自由入力を追加</button>
                    </div>
                </div>

                <!-- 4. 祝福の並び（並び替え・削除・最大8項目） -->
                <div class="koto-blessing-section koto-blessing-list-section">
                    <div class="koto-blessing-list-header">
                        <span class="koto-blessing-sub-label">【祝福の並び】</span>
                        <span class="koto-blessing-counter-wrap"><span class="koto-blessing-count" id="<?php echo esc_attr($prefix); ?>_count">0</span> / 8 項目</span>
                    </div>
                    <div class="koto-blessing-items-list" id="<?php echo esc_attr($prefix); ?>_items_list" data-prefix="<?php echo esc_attr($prefix); ?>">
                        <!-- JSによってアイテムカードがここに追加されます -->
                    </div>
                    <div class="koto-blessing-list-footer">
                        <span class="koto-blessing-list-hint">※ドラッグまたは「▲」「▼」で並び替えできます（最大8項目）</span>
                        <button type="button" class="button-link-delete koto-btn-clear-items" data-prefix="<?php echo esc_attr($prefix); ?>">すべてクリア</button>
                    </div>
                </div>
            </div>
        <?php
        };
        ?>
        <template id="koto_blessing_group_field_template">
            <div class="acf-field acf-field-taxonomy koto-blessing-group-acf-field" data-type="taxonomy" data-name="_dummy_blessing_group___koto_idx__" data-key="field_693982016d26b">
                <div class="acf-input">
                    <?php
                    acf_render_field([
                        'type'          => 'taxonomy',
                        'key'           => 'field_693982016d26b',
                        'name'          => '_dummy_blessing_group___koto_idx__',
                        'prefix'        => 'koto_blessing_group___koto_idx__',
                        'taxonomy'      => 'affiliation',
                        'field_type'    => 'multi_select',
                        'return_format' => 'id',
                        'add_term'      => 0,
                        'save_terms'    => 0,
                        'load_terms'    => 0,
                        'allow_null'    => 1,
                        'value'         => [],
                    ]);
                    ?>
                </div>
            </div>
        </template>
        <div class="acf-auto-input-container koto-mobile-panel koto-mobile-panel-auto-input" data-mobile-panel="auto-input">
            <div class="koto-mobile-panel-bar">
                <strong>自動入力</strong>
                <button type="button" class="button button-small koto-mobile-panel-close">× 閉じる</button>
            </div>
            <div class="acf-auto-input-header">自動入力を使用する</div>
            <div class="acf-auto-input-content">
                <!-- auto-input-追加必須: 新しい自動入力欄のHTMLをここへ追加 -->
                <div class="acf-auto-input-row"><label for="auto_input_character_name" class="acf-auto-input-label">キャラ名：</label><input type="text" class="acf-auto-input-text" id="auto_input_character_name" placeholder="実装済み"></div>
                <div class="acf-auto-input-row"><label for="auto_input_waza_name" class="acf-auto-input-label">わざ名：</label><input type="text" class="acf-auto-input-text" id="auto_input_waza_name" placeholder="実装済み"></div>
                <div class="acf-auto-input-row"><label for="auto_input_waza" class="acf-auto-input-label">わざ内容：</label><textarea class="acf-auto-input-text auto-resize" id="auto_input_waza" placeholder="実装済み" rows="2" style="width: 100%;"></textarea></div>
                <div class="acf-auto-input-row"><label for="auto_input_sugowaza_name" class="acf-auto-input-label">すごわざ名：</label><input type="text" class="acf-auto-input-text" id="auto_input_sugowaza_name" placeholder="実装済み"></div>
                <div class="acf-auto-input-row"><label for="auto_input_sugowaza" class="acf-auto-input-label">すごわざ内容：</label><textarea class="acf-auto-input-text auto-resize" id="auto_input_sugowaza" placeholder="実装済み" rows="2" style="width: 100%;"></textarea></div>
                <div class="acf-auto-input-row"><label for="auto_input_sugowaza_condition" class="acf-auto-input-label">すごわざ条件：</label><textarea class="acf-auto-input-text auto-resize" id="auto_input_sugowaza_condition" placeholder="<?php echo esc_attr($sugowaza_condition_guide); ?>" rows="3" style="width: 100%;"></textarea></div>
                <div class="acf-auto-input-row"><label for="auto_input_leader" class="acf-auto-input-label">リーダーとくせい：</label><textarea class="acf-auto-input-text auto-resize" id="auto_input_leader" placeholder="実装済み" rows="2" style="width: 100%;"></textarea></div>
                <div class="acf-auto-input-row"><label for="auto_input_trait1" class="acf-auto-input-label">とくせい１内容：</label><textarea class="acf-auto-input-text auto-resize" id="auto_input_trait1" placeholder="実装済み" rows="2" style="width: 100%;"></textarea></div>
                <div class="acf-auto-input-row"><label for="auto_input_trait2" class="acf-auto-input-label">とくせい２内容：</label><textarea class="acf-auto-input-text auto-resize" id="auto_input_trait2" placeholder="実装済み" rows="2" style="width: 100%;"></textarea></div>
                <div class="acf-auto-input-row koto-blessing-outer-row">
                    <label class="acf-auto-input-label">祝福内容：</label>
                    <?php $render_blessing_auto_input_box('blessing'); ?>
                </div>
                <div class="acf-auto-input-row kotowaza-toggle-row">
                    <button type="button" class="button button-secondary button-large btn-kotowaza-toggle" id="btn_toggle_kotowaza">コトわざ自動入力欄を展開</button>
                    <button type="button" class="button button-secondary button-large btn-kotowaza-toggle" id="btn_toggle_ex_blessing">EX祝福自動入力欄を展開</button>
                </div>
                <div id="kotowaza_auto_input_area">
                    <?php for ($i = 0; $i <= 4; $i++): ?>
                        <div class="kotowaza-input-set">
                            <strong><?php echo $i; ?>凸</strong>
                            <div class="acf-auto-input-row">
                                <label for="auto_input_kotowaza_cond_<?php echo $i; ?>" class="acf-auto-input-label">条件：</label>
                                <textarea class="acf-auto-input-text auto-resize" id="auto_input_kotowaza_cond_<?php echo $i; ?>" rows="1"></textarea>
                            </div>
                            <div class="acf-auto-input-row">
                                <label for="auto_input_kotowaza_effect_<?php echo $i; ?>" class="acf-auto-input-label">効果：</label>
                                <textarea class="acf-auto-input-text auto-resize" id="auto_input_kotowaza_effect_<?php echo $i; ?>" rows="2"></textarea>
                            </div>
                        </div>
                    <?php endfor; ?>
                </div>
                <div id="ex_blessing_auto_input_area">
                    <div class="acf-auto-input-row koto-blessing-outer-row">
                        <label class="acf-auto-input-label">EX祝福内容：</label>
                        <?php $render_blessing_auto_input_box('ex_blessing'); ?>
                    </div>
                </div>
                <button type="button" class="button button-secondary" id="btn_auto_input_fill">これらの内容を自動入力</button>
                <button type="button" class="button button-secondary" id="btn_auto_input_make">これらの内容を自動入力して記事を作成</button>
            </div>
        </div>

        <?php if (isset($_GET['mcp_reviewed'])) : ?>
            <div class="notice notice-success is-dismissible">
                <p>MCP作成下書きの確認を完了に設定しました。</p>
            </div>
        <?php endif; ?>

        <?php if ($edit_post_id && (get_post_meta($edit_post_id, '_koto_mcp_generated', true) || get_post_meta($edit_post_id, '_koto_mcp_needs_review', true))) : ?>
            <?php
            $mcp_needs_review = (bool) get_post_meta($edit_post_id, '_koto_mcp_needs_review', true);
            $mcp_audit = get_post_meta($edit_post_id, '_koto_mcp_audit', true);
            $mcp_audit = is_array($mcp_audit) ? $mcp_audit : [];
            $mcp_warnings = !empty($mcp_audit['warnings']) && is_array($mcp_audit['warnings']) ? $mcp_audit['warnings'] : [];
            ?>
            <div class="koto-mcp-review-banner <?php echo $mcp_needs_review ? 'is-needs-review' : 'is-reviewed'; ?>">
                <div class="koto-mcp-banner-header">
                    <div class="koto-mcp-banner-title-area">
                        <span class="koto-mcp-badge <?php echo $mcp_needs_review ? 'badge-warning' : 'badge-success'; ?>">
                            <?php echo $mcp_needs_review ? '🤖 AIによるdraft（要確認）' : '🤖 AIによるdraft（確認済み）'; ?>
                        </span>
                        <?php if ($mcp_needs_review) : ?>
                            <span class="koto-mcp-meta-time">AIによるdraftです。内容の確認が必要です。</span>
                        <?php endif; ?>
                    </div>
                    <?php if ($mcp_needs_review && current_user_can('edit_post', $edit_post_id)) : ?>
                        <form method="POST" action="" class="koto-mcp-dismiss-form">
                            <input type="hidden" name="acf_action" value="dismiss_mcp_review">
                            <input type="hidden" name="edit_post_id" value="<?php echo esc_attr($edit_post_id); ?>">
                            <?php wp_nonce_field('koto_mcp_dismiss_review_' . $edit_post_id); ?>
                            <button type="submit" class="button button-primary">確認完了にする</button>
                        </form>
                    <?php endif; ?>
                </div>

                <?php if (!empty($mcp_warnings)) : ?>
                    <div class="koto-mcp-banner-warnings">
                        <strong class="koto-mcp-warning-title">⚠️ 自動入力の警告・未解析項目:</strong>
                        <ul class="koto-mcp-warning-list">
                            <?php foreach ($mcp_warnings as $w) : ?>
                                <li><?php echo esc_html($w); ?></li>
                            <?php endforeach; ?>
                        </ul>
                    </div>
                <?php endif; ?>
            </div>
        <?php endif; ?>

        <div class="acf-editor-columns">
            <div class="acf-editor-col-left">
                <div class="acf-editor-panel-header">
                    <h2 class="target-heading">📝【編集中・コピー先】</h2>
                    <?php if ($edit_post_id && $edit_group) : ?>
                        <p style="margin:5px 0 0 0;"><strong>対象:</strong> <?php echo esc_html($target_title); ?> <br><strong>項目:</strong> <?php echo esc_html($field_group_keys[$edit_group] ?? ''); ?></p>
                    <?php endif; ?>
                </div>

                <div class="acf-editor-main-form">
                    <?php if ($edit_post_id && $edit_group) : ?>
                        <div class="acf-editor-post-info">
                            <strong>現在の編集対象: <?php echo esc_html($target_title); ?></strong>
                        </div>
                        <?php
                        acf_form([
                            'post_id' => $edit_post_id,
                            'field_groups' => [$edit_group],
                            'post_title' => true,
                            'html_submit_button' => '
                                <input type="hidden" name="custom_post_status" id="custom_post_status" value="">
                                <input type="submit" id="acf_real_submit" class="acf-button button button-primary button-large" value="変更を保存" style="display:none;">
                            ',
                        ]);
                        ?>
                    <?php else: ?>
                        <p>IDとグループを指定して「表示」を押してください。</p>
                    <?php endif; ?>
                </div>
            </div>

            <div class="acf-editor-col-right" id="koto-editor-col-right">
                <div class="acf-editor-panel-header source-header">
                    <div class="koto-source-header-top">
                        <h2 class="source-heading">📦【データ取得元】</h2>
                        <button type="button" class="button button-small koto-mobile-overlay-close-btn">× 閉じる</button>
                    </div>
                    <?php if ($source_post_id && $source_group) : ?>
                        <p class="koto-panel-meta-line"><strong>対象:</strong> <?php echo esc_html($source_title); ?> <br><strong>項目:</strong> <?php echo esc_html($field_group_keys[$source_group] ?? ''); ?></p>
                    <?php endif; ?>
                </div>

                <div class="acf-editor-export-area">
                    <?php
                    if ($source_post_id && $source_group) :
                    ?>
                        <?php if ($edit_post_id) : ?>
                            <form id="multi-copy-form" class="koto-multi-copy-form" method="POST" action="">
                                <?php wp_nonce_field('koto_acf_import_multiple_rows'); ?>
                                <input type="hidden" name="acf_action" value="import_multiple_rows">
                                <input type="hidden" name="target_post_id" value="<?php echo esc_attr($edit_post_id); ?>">
                                <input type="hidden" name="source_post_id" value="<?php echo esc_attr($source_post_id); ?>">
                                <input type="hidden" name="copy_items_json" id="copy_items_json" value="">
                                <strong class="koto-multi-copy-title">☑ 複数チェックして一括コピー</strong><br>
                                <button type="button" id="btn_execute_multi_copy" class="button button-primary koto-multi-copy-btn">
                                    チェックした行をすべて左へコピー (Ctrl + Enter)
                                </button>
                            </form>
                        <?php endif; ?>

                        <?php
                        echo '<p><strong>コピー元キャラ: ' . esc_html($source_title) . '</strong></p>';
                        $fields = acf_get_fields($source_group);

                        if ($fields) :
                            // ========================================================
                            // 非リピーターフィールド（タクソノミー、関係など）のコピーボタン
                            // ========================================================
                            $copy_target_fields = [
                                'event','実装月（わかれば実装日）',
                                'waza_maltiplier_table_group',
                                'sugowaza_maltiplier_table_group',
                            ];
                            foreach ($fields as $field) :
                                if ($field['type'] === 'repeater') continue;
                                if (!in_array($field['name'], $copy_target_fields)) continue; // 対象フィールドのみ表示
                                $raw_val = get_field($field['key'], $source_post_id, false);
                                if (empty($raw_val)) continue; // 値がなければスキップ
                                
                                $formatted_val = get_field($field['key'], $source_post_id, true);
                                $preview = koto_acf_render_preview_html($formatted_val);
                        ?>
                                <div class="acf-single-copy-box" style="background:#f9f9f9; border:1px solid #ddd;">
                                    <div class="copy-box-info">
                                        <h4><?php echo esc_html($field['label']); ?> <span class="field-type-badge"><?php echo esc_html($field['type']); ?></span></h4>
                                        <?php if ($field['type'] === 'group') : ?>
                                            <details class="copy-preview-details">
                                                <summary style="cursor:pointer; color:#007cba;">詳細を展開して確認</summary>
                                                <div class="copy-preview" style="margin-top:8px;"><?php echo $preview; ?></div>
                                            </details>
                                        <?php else : ?>
                                            <div class="copy-preview"><?php echo $preview; ?></div>
                                        <?php endif; ?>
                                    </div>

                                    <div class="copy-box-action">
                                        <?php if ($edit_post_id) :
                                            $confirm_msg = "「{$field['label']}」をコピーして上書きします。\nよろしいですか？";
                                        ?>
                                            <form method="POST" action="" style="display:flex; gap:10px; align-items:center;">
                                                <?php wp_nonce_field('koto_acf_import_single_field'); ?>
                                                <input type="hidden" name="acf_action" value="import_single_field">
                                                <input type="hidden" name="target_post_id" value="<?php echo esc_attr($edit_post_id); ?>">
                                                <input type="hidden" name="source_post_id" value="<?php echo esc_attr($source_post_id); ?>">
                                                <input type="hidden" name="source_field_key" value="<?php echo esc_attr($field['key']); ?>">
                                                <input type="hidden" name="field_label" value="<?php echo esc_attr($field['label']); ?>">
                                                <input type="hidden" name="target_field_key" value="<?php echo esc_attr($field['key']); ?>">

                                                <button type="submit" class="button button-secondary" onclick="return confirm('<?php echo esc_js($confirm_msg); ?>');">
                                                    コピーして上書き
                                                </button>
                                            </form>
                                        <?php else : ?>
                                            <span style="color:#888; font-size:12px;">※左で編集先を選ぶとコピー可能</span>
                                        <?php endif; ?>
                                    </div>
                                </div>

                        <?php
                            endforeach;

                            // ========================================================
                            // リピーターフィールドのコピーボタン
                            // ========================================================
                            foreach ($fields as $field) :
                                if ($field['type'] !== 'repeater') continue;
                                $raw_val = get_field($field['key'], $source_post_id, false);
                                $formatted_val = get_field($field['key'], $source_post_id, true);
                                $preview = koto_acf_render_preview_html($formatted_val);
                        ?>
                                <div class="acf-single-copy-box">
                                    <div class="copy-box-info">
                                        <h4><?php echo esc_html($field['label']); ?> <span class="field-type-badge"><?php echo esc_html($field['type']); ?></span></h4>
                                        <?php if ($field['type'] !== 'repeater') : ?>
                                            <div class="copy-preview"><?php echo $preview; ?></div>
                                        <?php endif; ?>
                                    </div>

                                    <div class="copy-box-action">
                                        <?php if ($edit_post_id) :
                                            $confirm_msg = "【上書き警告】\n「{$field['label']}」の全体データを上書きコピーします。左側の既存データは消えます。\nよろしいですか？";
                                        ?>
                                            <form method="POST" action="" style="display:flex; gap:10px; align-items:center;">
                                                <?php wp_nonce_field('koto_acf_import_single_field'); ?>
                                                <input type="hidden" name="acf_action" value="import_single_field">
                                                <input type="hidden" name="target_post_id" value="<?php echo esc_attr($edit_post_id); ?>">
                                                <input type="hidden" name="source_post_id" value="<?php echo esc_attr($source_post_id); ?>">
                                                <input type="hidden" name="source_field_key" value="<?php echo esc_attr($field['key']); ?>">
                                                <input type="hidden" name="field_label" value="<?php echo esc_attr($field['label']); ?>">

                                                <?php if (isset($compatible_fields[$field['name']])) : ?>
                                                    <select name="target_field_key" style="font-size:12px; padding:0 24px 0 8px; min-height:28px;">
                                                        <?php foreach ($compatible_fields[$field['name']] as $comp) : ?>
                                                            <option value="<?php echo esc_attr($comp['name']); ?>" <?php selected($field['name'], $comp['name']); ?>>コピー先: <?php echo esc_html($comp['label']); ?></option>
                                                        <?php endforeach; ?>
                                                    </select>
                                                <?php else : ?>
                                                    <input type="hidden" name="target_field_key" value="<?php echo esc_attr($field['key']); ?>">
                                                <?php endif; ?>

                                                <button type="submit" class="button my-acf-copy-btn" onclick="return confirm('<?php echo esc_js($confirm_msg); ?>');">
                                                    全体を上書きコピー
                                                </button>
                                            </form>
                                        <?php else : ?>
                                            <span style="color:#888; font-size:12px;">※左で編集先を選ぶとコピー可能</span>
                                        <?php endif; ?>
                                    </div>

                                    <?php if ($field['type'] === 'repeater' && is_array($raw_val) && !empty($raw_val)) : ?>
                                        <div style="margin-top: 15px; border-top: 1px dashed #ccc; padding-top: 10px;">
                                            <strong style="font-size:12px; color:#555;">▼ 行ごとの追加コピー（左側の末尾に追加）</strong>

                                            <?php foreach ($raw_val as $row_index => $row_data) :
                                                $row_formatted = isset($formatted_val[$row_index]) ? $formatted_val[$row_index] : $row_data;
                                                $row_preview = koto_acf_render_preview_html($row_formatted);

                                                // ========================================================
                                                // ★ 行の概要（サマリー）テキストを生成するスケルトン
                                                // ========================================================
                                                $row_summary_text = '行 ' . ($row_index + 1) . ' のデータ'; // デフォルトの表示

                                                // リピーターフィールドの名前（英字キー）で分岐させます
                                                if ($field['name'] === 'your_repeater_name_1') {
                                                    // $row_formatted['サブフィールドの名前'] で中の値を取得できます
                                                    $val = isset($row_formatted['sub_field_name_1']) ? $row_formatted['sub_field_name_1'] : '未設定';
                                                    $row_summary_text = '▶ ' . esc_html($val);
                                                } elseif ($field['name'] === 'your_repeater_name_2') {
                                                    $val1 = isset($row_formatted['sub_field_1']) ? $row_formatted['sub_field_1'] : '';
                                                    $val2 = isset($row_formatted['sub_field_2']) ? $row_formatted['sub_field_2'] : '';
                                                    $row_summary_text = '▶ 属性: ' . esc_html($val1) . ' / 数値: ' . esc_html($val2);
                                                }
                                                // 必要に応じて elseif を増やしてください
                                                // ========================================================
                                            ?>
                                                <div style="margin-top:8px; background:#fff; border:1px solid #eee; border-radius:4px; overflow:hidden;">

                                                    <div style="display: flex; justify-content: space-between; align-items: center; padding: 8px 10px; background: #fdfdfd; border-bottom: 1px solid #eee;">
                                                        <label style="display:flex; align-items:center; gap:5px; cursor:pointer; margin:0;">
                                                            <input type="checkbox" class="multi-copy-check" data-field-key="<?php echo esc_attr($field['key']); ?>" data-row-index="<?php echo esc_attr($row_index); ?>">
                                                            <strong style="font-size: 12px; color: #135e96;">対象にする</strong>
                                                        </label>
                                                        <span style="flex-grow: 1; margin-left: 10px; font-size: 13px; font-weight: bold; color: #333; overflow: hidden; white-space: nowrap; text-overflow: ellipsis;">
                                                            <?php echo $row_summary_text; ?>
                                                        </span>
                                                    </div>

                                                    <details style="padding:0 10px 10px 10px;">
                                                        <summary style="font-size:12px; margin:10px 0 5px 0; cursor:pointer; color:#007cba; outline:none;">詳細を展開して確認</summary>

                                                        <div class="copy-preview" style="margin-bottom:8px; margin-top:8px;"><?php echo $row_preview; ?></div>

                                                        <?php if ($edit_post_id) :
                                                            $confirm_msg_row = "【追加コピー】\nこの行のデータを、左の投稿の末尾に追加します。\nよろしいですか？";
                                                        ?>
                                                            <form method="POST" action="" style="margin-top: 10px; display:flex; gap:10px; align-items:center;">
                                                                <?php wp_nonce_field('koto_acf_import_single_row'); ?>
                                                                <input type="hidden" name="acf_action" value="import_single_row">
                                                                <input type="hidden" name="target_post_id" value="<?php echo esc_attr($edit_post_id); ?>">
                                                                <input type="hidden" name="source_post_id" value="<?php echo esc_attr($source_post_id); ?>">
                                                                <input type="hidden" name="source_field_key" value="<?php echo esc_attr($field['key']); ?>">
                                                                <input type="hidden" name="row_index" value="<?php echo esc_attr($row_index); ?>">
                                                                <input type="hidden" name="field_label" value="<?php echo esc_attr($field['label']); ?>">

                                                                <?php if (isset($compatible_fields[$field['name']])) : ?>
                                                                    <select name="target_field_key" style="font-size:12px; padding:0 24px 0 8px; min-height:26px;">
                                                                        <?php foreach ($compatible_fields[$field['name']] as $comp) : ?>
                                                                            <option value="<?php echo esc_attr($comp['name']); ?>" <?php selected($field['name'], $comp['name']); ?>>追加先: <?php echo esc_html($comp['label']); ?></option>
                                                                        <?php endforeach; ?>
                                                                    </select>
                                                                <?php else : ?>
                                                                    <input type="hidden" name="target_field_key" value="<?php echo esc_attr($field['key']); ?>">
                                                                <?php endif; ?>

                                                                <button type="submit" class="button button-small" onclick="return confirm('<?php echo esc_js($confirm_msg_row); ?>');">
                                                                    この行を追加
                                                                </button>
                                                            </form>
                                                        <?php endif; ?>
                                                    </details>

                                                </div>
                                            <?php endforeach; ?>
                                        </div>
                                    <?php endif; ?>

                                </div>

                        <?php
                            endforeach;
                        else:
                            echo '<p>フィールドが見つかりません。</p>';
                        endif;
                    else :
                        ?>
                        <p>IDとグループを指定して「取得」を押すと、フィールドごとのコピーボタンが表示されます。</p>
                        <button type="button" class="button button-primary koto-mobile-open-source-selector-btn">キャラ選択でコピー元を選ぶ</button>
                    <?php endif; ?>
                </div>
            </div>
        </div>
    </div>
<?php
}

// コトわざ OR 条件分岐（kotowaza_condition -> sugo_cond_loop: field_693fc27858641）の collapsed キーが
// すごわざ側（field_6921a0d4af93d）を参照している不整合を補正し、自身の sugo_cond_type を表示する
add_filter('acf/load_field/key=field_693fc27858641', function ($field) {
    if (is_array($field)) {
        $field['collapsed'] = 'field_693fc27858642';
    }
    return $field;
});
