<?php
/**
 * 管理画面設定 & ユーザー権限管理
 *
 * 管理画面のロール権限、UI調整用アセット（CSS/JS）、ユーザー一覧カラム拡張、管理画面テーマ変更などを定義します。
 */

if (!defined('ABSPATH')) exit;

/**
 * 1. 管理画面のモバイル用ビューポート設定
 *
 * @return void
 */
add_action('admin_head', function () {
    echo '<meta name="viewport" content="width=device-width, initial-scale=1, maximum-scale=5, user-scalable=yes">';
}, 1);

/**
 * 2. 管理画面用アセット（CSS / JS）の読み込み
 *
 * @param string $hook 現在の管理画面ページフック
 * @return void
 */
add_action('admin_enqueue_scripts', function ($hook) {
    $theme_dir = get_stylesheet_directory();
    $theme_uri = get_stylesheet_directory_uri();

    // 管理画面UI調整・スマホ対応CSS
    $css_path = $theme_dir . '/lib/admin/admin-tweaks.css';
    if (file_exists($css_path)) {
        wp_enqueue_style(
            'koto-admin-tweaks-style',
            $theme_uri . '/lib/admin/admin-tweaks.css',
            [],
            filemtime($css_path)
        );
    }

    // ACF行複製・ショートカット操作JS
    $js_path = $theme_dir . '/lib/admin/admin-tweaks.js';
    if (file_exists($js_path)) {
        wp_enqueue_script(
            'koto-admin-tweaks-script',
            $theme_uri . '/lib/admin/admin-tweaks.js',
            ['jquery'],
            filemtime($js_path),
            true
        );
    }

    // 親テーマ/カスタムAJAXスクリプトの登録・読み込み
    wp_enqueue_script('custom-ajax-script', get_template_directory_uri() . '/js/custom-ajax.js', ['jquery'], null, true);

    // ローカル環境かどうかの判定（WP環境タイプ、WP_DEBUG、サイトホスト等から総合判定）
    $site_host = strtolower((string) wp_parse_url(home_url('/'), PHP_URL_HOST));
    $is_local = (wp_get_environment_type() === 'local')
        || (defined('WP_DEBUG') && WP_DEBUG)
        || ($site_host !== '' && (
            $site_host === 'localhost'
            || $site_host === '127.0.0.1'
            || str_ends_with($site_host, '.local')
            || str_ends_with($site_host, '.test')
        ));

    $debug_config = [
        'isLocal' => $is_local,
        'ajaxUrl' => admin_url('admin-ajax.php'),
    ];

    wp_localize_script('custom-ajax-script', 'AppDebugConfig', $debug_config);
    if (wp_script_is('koto-admin-tweaks-script', 'enqueued') || wp_script_is('koto-admin-tweaks-script', 'registered')) {
        wp_localize_script('koto-admin-tweaks-script', 'AppDebugConfig', $debug_config);
    }
});

/**
 * 3. 寄稿者（contributor）ロールへの権限付与
 *
 * 記事編集、公開済み記事編集、タクソノミー管理、画像アップロード権限を追加します。
 *
 * @return void
 */
function add_extended_caps_to_contributor()
{
    $role = get_role('contributor');
    if (!$role) {
        return;
    }

    $capabilities_to_add = [
        'manage_categories',    // タクソノミー（カテゴリー・タグ）の追加・管理
        'edit_published_posts', // 公開済みの自分の記事を編集（更新）する権限
        'edit_posts',           // 下書き・レビュー待ちの自分の記事を編集する権限
        'upload_files',         // 画像アップロード権限
    ];

    foreach ($capabilities_to_add as $cap) {
        if (!$role->has_cap($cap)) {
            $role->add_cap($cap);
        }
    }
}
add_action('init', 'add_extended_caps_to_contributor');

/**
 * 4. 特定タクソノミー（event, affiliation, suitable_quest）の権限設定を上書き
 *
 * @param array $args タクソノミー登録引数
 * @param string $taxonomy タクソノミースラッグ
 * @return array 変更されたタクソノミー登録引数
 */
function override_event_affiliation_caps($args, $taxonomy)
{
    $target_taxonomies = ['event', 'affiliation', 'suitable_quest'];

    if (in_array($taxonomy, $target_taxonomies, true)) {
        $cap_suffix = 'custom_event_aff_terms';

        $args['capabilities'] = [
            'manage_terms' => 'manage_' . $cap_suffix,
            'edit_terms'   => 'edit_' . $cap_suffix,
            'delete_terms' => 'delete_' . $cap_suffix,
            'assign_terms' => 'assign_' . $cap_suffix,
        ];
    }
    return $args;
}
add_filter('register_taxonomy_args', 'override_event_affiliation_caps', 20, 2);

/**
 * 5. 対象ロールへのカスタムタクソノミー権限の配布
 *
 * 管理者、編集者、投稿者にカスタム権限を付与し、削除権限を適切に制御します。
 *
 * @return void
 */
function grant_custom_caps_to_roles()
{
    $roles_to_modify = ['administrator', 'editor', 'author', 'checker'];
    $cap_suffix = 'custom_event_aff_terms';

    foreach ($roles_to_modify as $role_slug) {
        $role = get_role($role_slug);
        if ($role) {
            $role->add_cap('manage_' . $cap_suffix);
            $role->add_cap('edit_' . $cap_suffix);
            $role->add_cap('assign_' . $cap_suffix);

            if ($role_slug === 'administrator' || $role_slug === 'editor') {
                $role->add_cap('delete_' . $cap_suffix);
            } else {
                $role->remove_cap('manage_categories');
            }
        }
    }
}
add_action('admin_init', 'grant_custom_caps_to_roles');

/**
 * 6. ユーザー一覧テーブルにユーザーID列を追加
 *
 * @param array $columns ユーザー一覧テーブルのカラム配列
 * @return array ID列が追加されたカラム配列
 */
add_filter('manage_users_columns', function ($columns) {
    $columns['user_id'] = 'ID';
    return $columns;
});

/**
 * 7. 管理画面のダッシュボード上部（admin_notices）にランダムカラー変更ボタンを設置
 *
 * 投稿者以上（administrator / editor / author）および checker にのみ表示・実行を許可する。
 * テーマ色変更以外の処理を介入させないため、管理権限は付与せず admin-post.php への
 * POST 専用エンドポイント＋厳密な Nonce 検証・入力値非依存の admin_color 更新に限定する。
 */

/**
 * 指定ユーザー（省略時は現在のユーザー）がランダムカラー変更ボタンを利用できるか判定する。
 *
 * @param int|WP_User|null $user ユーザーID、WP_User、または null（現在ユーザー）。
 * @return bool
 */
function koto_user_can_change_random_admin_color($user = null)
{
    if ($user === null) {
        if (!is_user_logged_in()) {
            return false;
        }
        $user = wp_get_current_user();
    } elseif (is_numeric($user)) {
        $user = get_userdata((int) $user);
    }

    if (!$user instanceof WP_User || !$user->exists()) {
        return false;
    }

    $roles = (array) $user->roles;
    return user_can($user, 'manage_options')
        || user_can($user, 'edit_others_posts')
        || in_array('author', $roles, true)
        || in_array('checker', $roles, true);
}

/**
 * 管理画面の通知領域にランダムカラー変更フォームを表示する。
 *
 * @return void
 */
function add_random_color_theme_button()
{
    if (!koto_user_can_change_random_admin_color()) {
        return;
    }

    echo '<div class="notice notice-info is-dismissible koto-random-color-notice">';
    echo '<form method="post" action="' . esc_url(admin_url('admin-post.php')) . '">';
    echo '<input type="hidden" name="action" value="set_random_admin_color">';
    wp_nonce_field('random_color_nonce', '_koto_random_color_nonce');
    echo '<p>🎨 <button type="submit" class="button button-primary">管理者の管理画面のテーマ色をランダムに変える</button></p>';
    echo '</form>';
    echo '</div>';
}
add_action('admin_notices', 'add_random_color_theme_button');

/**
 * 8. ランダムカラーテーマ変更ボタン押下時の処理（admin-post.php POST 専用）
 *
 * @return void
 */
function handle_random_admin_color_change()
{
    if (strtoupper((string) ($_SERVER['REQUEST_METHOD'] ?? '')) !== 'POST') {
        wp_die('不正なリクエストメソッドです。', 'method_not_allowed', ['response' => 405]);
    }

    if (!koto_user_can_change_random_admin_color()) {
        wp_die('この操作を行う権限がありません。', 'permission_denied', ['response' => 403]);
    }

    $nonce = isset($_POST['_koto_random_color_nonce'])
        ? sanitize_text_field(wp_unslash((string) $_POST['_koto_random_color_nonce']))
        : '';
    if ($nonce === '' || !wp_verify_nonce($nonce, 'random_color_nonce')) {
        wp_die('セキュリティエラーが発生しました。', 'invalid_nonce', ['response' => 403]);
    }

    // 入力パラメータは一切参照せず、固定ホワイトリストから admin_color のみを更新する
    $schemes = ['fresh', 'light', 'blue', 'coffee', 'ectoplasm', 'midnight', 'ocean', 'sunrise'];
    $scheme_max_index = count($schemes) - 1;
    $user_id = get_current_user_id();

    if ($user_id > 0) {
        update_user_meta($user_id, 'admin_color', $schemes[random_int(0, $scheme_max_index)]);
    }

    $admin_user = get_userdata(1);
    if ($admin_user instanceof WP_User && $admin_user->exists() && user_can($admin_user, 'manage_options')) {
        update_user_meta(1, 'admin_color', $schemes[random_int(0, $scheme_max_index)]);
    }

    // リダイレクト先は管理画面配下に厳格限定し、アクション系クエリパラメータを除去する
    $redirect_url = admin_url();
    $referer = wp_get_referer();
    if (is_string($referer) && $referer !== '') {
        $admin_parts = wp_parse_url(admin_url());
        $ref_parts   = wp_parse_url($referer);
        $admin_host  = strtolower((string) ($admin_parts['host'] ?? ''));
        $ref_host    = strtolower((string) ($ref_parts['host'] ?? ''));
        $admin_path  = (string) ($admin_parts['path'] ?? '/wp-admin/');
        $ref_path    = (string) ($ref_parts['path'] ?? '');

        if (
            $admin_host !== ''
            && $ref_host === $admin_host
            && str_starts_with($ref_path, $admin_path)
            && !str_ends_with($ref_path, '/admin-post.php')
        ) {
            $redirect_url = remove_query_arg(
                ['action', '_wpnonce', '_koto_random_color_nonce', 'run_update_index', 'force_calc_id'],
                $referer
            );
        }
    }

    wp_safe_redirect($redirect_url);
    exit;
}
add_action('admin_post_set_random_admin_color', 'handle_random_admin_color_change');

/**
 * 9. checker ロール定義・AI-assistant 投稿権限・チェック実績管理・標準編集画面制限
 */

/**
 * AI-assistant アカウントのユーザーIDを取得する。
 *
 * @return int ユーザーID（未存在時は 0）。
 */
function koto_get_ai_assistant_user_id()
{
    $user = get_user_by('login', 'AI-assistant');
    return ($user instanceof WP_User && $user->exists()) ? (int) $user->ID : 0;
}

/**
 * 指定ユーザー（省略時は現在のユーザー）が checker ロール相当か判定する。
 * 上位権限（administrator / editor 等）を併有するユーザーは対象外。
 *
 * @param int|WP_User|null $user ユーザーID、WP_User、または null（現在ユーザー）。
 * @return bool
 */
function koto_user_is_checker($user = null)
{
    if ($user === null) {
        $user = wp_get_current_user();
    } elseif (is_numeric($user)) {
        $user = get_userdata((int) $user);
    }

    if (!$user instanceof WP_User || !$user->exists()) {
        return false;
    }

    $roles = (array) $user->roles;
    if (!in_array('checker', $roles, true)) {
        return false;
    }

    if (array_intersect(['administrator', 'editor'], $roles) || !empty($user->allcaps['edit_others_posts'])) {
        return false;
    }

    return true;
}

/**
 * ユーザーがチェック完了（フラグ下げ）した投稿ID配列を取得する。
 *
 * @param int $user_id ユーザーID。
 * @return array<int, int>
 */
function koto_user_get_checked_post_ids($user_id)
{
    $user_id = (int) $user_id;
    if ($user_id <= 0) {
        return [];
    }

    $raw = get_user_meta($user_id, '_koto_checked_post_ids', true);
    if (!is_array($raw)) {
        return [];
    }

    $ids = [];
    foreach ($raw as $val) {
        $pid = (int) $val;
        if ($pid > 0) {
            $ids[$pid] = $pid;
        }
    }

    return array_values($ids);
}

/**
 * ユーザーのチェック実績件数を取得する。
 *
 * @param int $user_id ユーザーID。
 * @return int
 */
function koto_user_get_checked_count($user_id)
{
    return count(koto_user_get_checked_post_ids($user_id));
}

/**
 * ユーザーのチェック実績を記録する（1記事につき1回まで）。
 * ロールを問わず全ユーザーに対して記録する。
 *
 * @param int $user_id ユーザーID。
 * @param int $post_id 投稿ID。
 * @return bool 新規に1件追加された場合 true、重複・無効時は false。
 */
function koto_record_user_check_achievement($user_id, $post_id)
{
    $user_id = (int) $user_id;
    $post_id = (int) $post_id;
    if ($user_id <= 0 || $post_id <= 0 || !get_userdata($user_id)) {
        return false;
    }

    $ids = koto_user_get_checked_post_ids($user_id);
    if (in_array($post_id, $ids, true)) {
        return false;
    }

    $ids[] = $post_id;
    update_user_meta($user_id, '_koto_checked_post_ids', $ids);
    update_user_meta($user_id, '_koto_checked_count', count($ids));
    return true;
}

/**
 * checker ロールを登録・権限同期する。
 *
 * @return void
 */
function koto_register_checker_role()
{
    $caps = [
        'read'                          => true,
        'edit_posts'                    => true,
        'edit_published_posts'          => true,
        'publish_posts'                 => true,
        'delete_posts'                  => true,
        'delete_published_posts'        => true,
        'upload_files'                  => true,
        'manage_custom_event_aff_terms' => true,
        'edit_custom_event_aff_terms'   => true,
        'assign_custom_event_aff_terms' => true,
    ];

    $role = get_role('checker');
    if (!$role) {
        add_role('checker', 'チェッカー', $caps);
        return;
    }

    foreach ($caps as $cap => $grant) {
        if ($grant && !$role->has_cap($cap)) {
            $role->add_cap($cap);
        }
    }

    foreach (['edit_others_posts', 'delete_others_posts', 'delete_custom_event_aff_terms', 'manage_categories', 'manage_options'] as $deny_cap) {
        if ($role->has_cap($deny_cap)) {
            $role->remove_cap($deny_cap);
        }
    }
}
add_action('init', 'koto_register_checker_role', 5);

/**
 * checker に対して AI-assistant 作者の投稿の編集・公開を許可し、削除および他ユーザー投稿を制限する。
 */
add_filter('map_meta_cap', function ($caps, $cap, $user_id, $args) {
    if (!in_array($cap, ['edit_post', 'publish_post', 'read_post', 'delete_post'], true)) {
        return $caps;
    }

    $post_id = isset($args[0]) ? (int) $args[0] : 0;
    if ($post_id <= 0 || !koto_user_is_checker($user_id)) {
        return $caps;
    }

    $post = get_post($post_id);
    if (!$post instanceof WP_Post) {
        return $caps;
    }

    if ((int) $post->post_author === (int) $user_id) {
        return $caps;
    }

    $ai_id = koto_get_ai_assistant_user_id();
    if ($ai_id > 0 && (int) $post->post_author === $ai_id) {
        if ($cap === 'delete_post') {
            return ['do_not_allow'];
        }
        if ($post->post_status === 'private' || (function_exists('koto_mcp_is_protected_template_post') && koto_mcp_is_protected_template_post($post))) {
            return ['do_not_allow'];
        }
        return $cap === 'publish_post' ? ['publish_posts'] : ['edit_posts'];
    }

    if (in_array($cap, ['edit_post', 'publish_post', 'delete_post'], true)) {
        return ['do_not_allow'];
    }

    return $caps;
}, 20, 4);

/**
 * checker が AI-assistant 等の投稿を更新・公開しても post_author を元の作者のまま維持する。
 */
add_filter('wp_insert_post_data', function ($data, $postarr) {
    $post_id = !empty($postarr['ID']) ? (int) $postarr['ID'] : 0;
    if ($post_id <= 0 || !koto_user_is_checker()) {
        return $data;
    }

    $existing = get_post($post_id);
    if ($existing instanceof WP_Post && (int) $existing->post_author !== get_current_user_id()) {
        $data['post_author'] = (int) $existing->post_author;
    }

    return $data;
}, 20, 2);

/**
 * checker 向けの character 投稿編集リンクを DBエディタへ差し替える。
 */
add_filter('get_edit_post_link', function ($link, $post_id, $context) {
    if (!koto_user_is_checker()) {
        return $link;
    }

    $post = get_post($post_id);
    if (!$post instanceof WP_Post || $post->post_type !== 'character') {
        return $link;
    }

    if (!current_user_can('edit_post', $post->ID)) {
        return $link;
    }

    $editor_url = admin_url('admin.php?page=koto-acf-editor&edit_post_id=' . $post->ID . '&acf_group=group_69204fa4dd82e');
    return $context === 'display' ? esc_url($editor_url) : $editor_url;
}, 20, 3);

/**
 * checker が character の標準編集画面（post.php / post-new.php）へアクセスした場合は DBエディタへリダイレクトする。
 */
add_action('load-post.php', function () {
    if (!koto_user_is_checker()) {
        return;
    }

    $post_id = isset($_GET['post']) ? (int) $_GET['post'] : 0;
    if ($post_id > 0 && get_post_type($post_id) === 'character') {
        $editor_url = admin_url('admin.php?page=koto-acf-editor&edit_post_id=' . $post_id . '&acf_group=group_69204fa4dd82e');
        wp_safe_redirect($editor_url);
        exit;
    }
});

add_action('load-post-new.php', function () {
    if (!koto_user_is_checker()) {
        return;
    }

    $post_type = isset($_GET['post_type']) ? sanitize_key((string) $_GET['post_type']) : 'post';
    if ($post_type === 'character') {
        wp_safe_redirect(admin_url('admin.php?page=koto-acf-editor'));
        exit;
    }
});

/**
 * checker に対してキャラクター標準「新規追加」サブメニューを非表示にする。
 */
add_action('admin_menu', function () {
    if (!koto_user_is_checker()) {
        return;
    }

    remove_submenu_page('edit.php?post_type=character', 'post-new.php?post_type=character');
}, 999);

/**
 * 10. checker ロールによるキャラクター公開時の管理者通知メール送信
 */

/**
 * 管理者権限（administrator ロール）アカウントの通知先メールアドレス一覧を取得する。
 *
 * @return array<int, string> 重複除外済みの有効なメールアドレス配列。
 */
function koto_get_administrator_notification_emails()
{
    $admins = get_users([
        'role'   => 'administrator',
        'fields' => ['ID', 'user_email'],
    ]);

    $emails = [];
    if (is_array($admins)) {
        foreach ($admins as $admin) {
            if (!is_object($admin) || empty($admin->user_email)) {
                continue;
            }
            $email = sanitize_email((string) $admin->user_email);
            if ($email !== '' && is_email($email)) {
                $email_key = strtolower($email);
                if (!isset($emails[$email_key])) {
                    $emails[$email_key] = $email;
                }
            }
        }
    }

    return array_values($emails);
}

/**
 * checker ロールのユーザーがキャラクター（character）を公開した際、
 * 管理者権限アカウント（administrator ロール）全員に通知メールを送信する。
 *
 * - 公開への遷移時（下書き・レビュー待ち・新規作成など -> publish）のみ送信する
 * - checker 自身の投稿および checker が公開操作した AI-assistant 下書きの双方を対象とする
 *
 * @param string  $new_status 遷移後の投稿ステータス。
 * @param string  $old_status 遷移前の投稿ステータス。
 * @param WP_Post $post       対象投稿オブジェクト。
 * @return void
 */
function koto_notify_admins_on_checker_character_publish($new_status, $old_status, $post)
{
    static $notified_post_ids = [];

    if ($new_status !== 'publish' || $old_status === 'publish' || !$post instanceof WP_Post) {
        return;
    }

    if ($post->post_type !== 'character') {
        return;
    }

    $post_id = (int) $post->ID;
    if ($post_id <= 0 || wp_is_post_revision($post_id) || wp_is_post_autosave($post_id)) {
        return;
    }

    if (isset($notified_post_ids[$post_id])) {
        return;
    }

    // 公開操作を行ったユーザーを特定（予約投稿の自動公開時は投稿作成者を参照）
    $actor_id = get_current_user_id();
    if ($actor_id <= 0 && $old_status === 'future') {
        $actor_id = (int) $post->post_author;
    }

    if ($actor_id <= 0 || !koto_user_is_checker($actor_id)) {
        return;
    }

    $checker_user = get_userdata($actor_id);
    if (!$checker_user instanceof WP_User || !$checker_user->exists()) {
        return;
    }

    $recipients = koto_get_administrator_notification_emails();
    if (empty($recipients)) {
        return;
    }

    $notified_post_ids[$post_id] = true;

    $site_name = wp_specialchars_decode((string) get_bloginfo('name'), ENT_QUOTES);
    if ($site_name === '') {
        $site_name = 'コトダマンDB';
    }

    $post_title = html_entity_decode(wp_strip_all_tags((string) $post->post_title), ENT_QUOTES, 'UTF-8');
    $post_title = trim($post_title);
    if ($post_title === '') {
        $post_title = '（タイトル未設定）';
    }

    $checker_name = $checker_user->display_name !== '' ? $checker_user->display_name : $checker_user->user_login;
    $checker_label = sprintf('%s（ユーザー名: %s / ID: %d）', $checker_name, $checker_user->user_login, (int) $checker_user->ID);

    $author_id = (int) $post->post_author;
    $author_user = $author_id > 0 ? get_userdata($author_id) : false;
    $author_label = '不明';
    if ($author_user instanceof WP_User && $author_user->exists()) {
        $author_name = $author_user->display_name !== '' ? $author_user->display_name : $author_user->user_login;
        $author_label = sprintf('%s（ユーザー名: %s / ID: %d）', $author_name, $author_user->user_login, (int) $author_user->ID);
    }

    $publish_type = ($author_id === (int) $checker_user->ID)
        ? 'チェッカー自身の投稿を公開'
        : '他作者（AI-assistant 等）の下書きを公開';

    $permalink = get_permalink($post_id);
    $editor_url = admin_url('admin.php?page=koto-acf-editor&edit_post_id=' . $post_id . '&acf_group=group_69204fa4dd82e');
    $wp_edit_url = admin_url('post.php?post=' . $post_id . '&action=edit');

    $subject = sprintf('[%s] チェッカーによりキャラが公開されました: %s', $site_name, $post_title);
    $message = sprintf(
        "管理者各位\n\n"
        . "checker ロールのユーザーによってキャラクター記事が公開されました。\n\n"
        . "【公開キャラクター情報】\n"
        . "・キャラ名: %s\n"
        . "・投稿ID: %d\n"
        . "・公開種別: %s\n"
        . "・公開操作者: %s\n"
        . "・記事作成者: %s\n"
        . "・公開日時: %s\n\n"
        . "【確認用リンク】\n"
        . "・公開ページ: %s\n"
        . "・DBエディタ: %s\n"
        . "・WordPress編集画面: %s\n\n"
        . "※本メールは送信専用です。\n",
        $post_title,
        $post_id,
        $publish_type,
        $checker_label,
        $author_label,
        wp_date('Y-m-d H:i:s'),
        is_string($permalink) && $permalink !== '' ? $permalink : '（取得不可）',
        $editor_url,
        $wp_edit_url
    );

    $headers = ['Content-Type: text/plain; charset=UTF-8'];
    foreach ($recipients as $to_email) {
        wp_mail($to_email, $subject, $message, $headers);
    }
}
add_action('transition_post_status', 'koto_notify_admins_on_checker_character_publish', 20, 3);

/**
 * 11. 配信者モード（サイト表示時の上部バー・管理画面サイドバーの表示制限）
 */

/**
 * 指定ユーザー（省略時は現在のユーザー）が配信者モードを切り替えられるか判定する。
 *
 * @param int|WP_User|null $user ユーザーID、WP_User、または null（現在ユーザー）。
 * @return bool
 */
function koto_user_can_toggle_streamer_mode($user = null)
{
    if ($user === null) {
        if (!is_user_logged_in()) {
            return false;
        }
        $user = wp_get_current_user();
    } elseif (is_numeric($user)) {
        $user = get_userdata((int) $user);
    }

    if (!$user instanceof WP_User || !$user->exists()) {
        return false;
    }

    return user_can($user, 'read');
}

/**
 * 指定ユーザー（省略時は現在のユーザー）で配信者モードが有効か判定する。
 *
 * @param int|null $user_id ユーザーID（省略時は現在ユーザー）。
 * @return bool
 */
function koto_is_streamer_mode($user_id = null)
{
    if ($user_id === null) {
        if (!is_user_logged_in()) {
            return false;
        }
        $user_id = get_current_user_id();
    } else {
        $user_id = (int) $user_id;
    }

    if ($user_id <= 0) {
        return false;
    }

    return get_user_meta($user_id, '_koto_streamer_mode', true) === '1';
}

/**
 * ダッシュボードに「配信者モード」切り替えウィジェットを登録する。
 *
 * @return void
 */
function koto_register_streamer_mode_dashboard_widget()
{
    if (!koto_user_can_toggle_streamer_mode()) {
        return;
    }

    wp_add_dashboard_widget(
        'koto_streamer_mode_widget',
        '配信者モード',
        'koto_render_streamer_mode_dashboard_widget'
    );
}
add_action('wp_dashboard_setup', 'koto_register_streamer_mode_dashboard_widget');

/**
 * 配信者モード有効時、ダッシュボードのウィジェットを「配信者モード」のみに制限する。
 *
 * @return void
 */
function koto_filter_streamer_mode_dashboard_widgets()
{
    if (!is_admin() || !koto_is_streamer_mode()) {
        return;
    }

    remove_action('welcome_panel', 'wp_welcome_panel');

    global $wp_meta_boxes;
    if (!isset($wp_meta_boxes['dashboard']) || !is_array($wp_meta_boxes['dashboard'])) {
        return;
    }

    foreach ($wp_meta_boxes['dashboard'] as $context => $priorities) {
        if (!is_array($priorities)) {
            continue;
        }
        foreach ($priorities as $priority => $boxes) {
            if (!is_array($boxes)) {
                continue;
            }
            foreach ($boxes as $widget_id => $box) {
                if ($widget_id !== 'koto_streamer_mode_widget') {
                    unset($wp_meta_boxes['dashboard'][$context][$priority][$widget_id]);
                }
            }
        }
    }
}
add_action('wp_dashboard_setup', 'koto_filter_streamer_mode_dashboard_widgets', 9999);

/**
 * ダッシュボードの「配信者モード」ウィジェットを描画する。
 *
 * @return void
 */
function koto_render_streamer_mode_dashboard_widget()
{
    $is_enabled = koto_is_streamer_mode();
    $next_value = $is_enabled ? '0' : '1';
    $status_label = $is_enabled ? 'ON' : 'OFF';
    $status_class = $is_enabled ? 'is-on' : 'is-off';
    $button_label = $is_enabled ? '配信者モードをOFFにする' : '配信者モードをONにする';
    $button_class = $is_enabled ? 'button button-secondary' : 'button button-primary';

    echo '<div class="koto-streamer-mode-widget">';
    echo '<p class="koto-streamer-mode-status-row">';
    echo '現在の状態: <span class="koto-streamer-mode-badge ' . esc_attr($status_class) . '">' . esc_html($status_label) . '</span>';
    echo '</p>';
    echo '<p class="description">ONにすると、サイト表示時の上部バーは「コトダマンDB」のダッシュボードリンクのみ、管理画面のサイドバーは「ダッシュボード」と「DBエディタ」のみ、ダッシュボードは本ウィジェットのみを表示します。</p>';
    echo '<form method="post" action="' . esc_url(admin_url('admin-post.php')) . '" class="koto-streamer-mode-form">';
    echo '<input type="hidden" name="action" value="koto_toggle_streamer_mode">';
    echo '<input type="hidden" name="streamer_mode" value="' . esc_attr($next_value) . '">';
    wp_nonce_field('koto_streamer_mode_nonce', '_koto_streamer_mode_nonce');
    echo '<button type="submit" class="' . esc_attr($button_class) . '">' . esc_html($button_label) . '</button>';
    echo '</form>';
    echo '</div>';
}

/**
 * 配信者モードON/OFF切り替え処理（admin-post.php POST 専用）。
 *
 * @return void
 */
function koto_handle_toggle_streamer_mode()
{
    if (strtoupper((string) ($_SERVER['REQUEST_METHOD'] ?? '')) !== 'POST') {
        wp_die('不正なリクエストメソッドです。', 'method_not_allowed', ['response' => 405]);
    }

    if (!koto_user_can_toggle_streamer_mode()) {
        wp_die('この操作を行う権限がありません。', 'permission_denied', ['response' => 403]);
    }

    $nonce = isset($_POST['_koto_streamer_mode_nonce'])
        ? sanitize_text_field(wp_unslash((string) $_POST['_koto_streamer_mode_nonce']))
        : '';
    if ($nonce === '' || !wp_verify_nonce($nonce, 'koto_streamer_mode_nonce')) {
        wp_die('セキュリティエラーが発生しました。', 'invalid_nonce', ['response' => 403]);
    }

    $raw_mode = isset($_POST['streamer_mode'])
        ? sanitize_text_field(wp_unslash((string) $_POST['streamer_mode']))
        : '0';
    $next_mode = ($raw_mode === '1') ? '1' : '0';

    $user_id = get_current_user_id();
    if ($user_id > 0) {
        update_user_meta($user_id, '_koto_streamer_mode', $next_mode);
    }

    wp_safe_redirect(admin_url('index.php'));
    exit;
}
add_action('admin_post_koto_toggle_streamer_mode', 'koto_handle_toggle_streamer_mode');

/**
 * 配信者モード有効時、サイト表示時の上部バーを「コトダマンDB」ダッシュボードリンクのみに制限する。
 *
 * @param WP_Admin_Bar $wp_admin_bar 管理バーインスタンス。
 * @return void
 */
function koto_filter_streamer_mode_admin_bar($wp_admin_bar)
{
    if (is_admin() || !is_admin_bar_showing() || !koto_is_streamer_mode()) {
        return;
    }

    if (!$wp_admin_bar instanceof WP_Admin_Bar) {
        return;
    }

    $nodes = $wp_admin_bar->get_nodes();
    if (is_array($nodes)) {
        foreach ($nodes as $node) {
            if (isset($node->id)) {
                $wp_admin_bar->remove_node($node->id);
            }
        }
    }

    $wp_admin_bar->add_node([
        'id'    => 'koto-streamer-dashboard',
        'title' => '<span class="ab-icon dashicons dashicons-dashboard"></span><span class="ab-label">コトダマンDB</span>',
        'href'  => admin_url(),
    ]);
}
add_action('admin_bar_menu', 'koto_filter_streamer_mode_admin_bar', 9999);

/**
 * 配信者モード有効時のフロントエンド上部バー用CSSを読み込む。
 *
 * @return void
 */
function koto_enqueue_streamer_mode_admin_bar_style()
{
    if (is_admin() || !is_admin_bar_showing() || !koto_is_streamer_mode()) {
        return;
    }

    $theme_dir = get_stylesheet_directory();
    $theme_uri = get_stylesheet_directory_uri();
    $css_rel = '/lib/admin/admin-bar-streamer.css';
    $css_path = $theme_dir . $css_rel;

    if (file_exists($css_path)) {
        wp_enqueue_style(
            'koto-streamer-admin-bar-style',
            $theme_uri . $css_rel,
            ['admin-bar'],
            filemtime($css_path)
        );
    }
}
add_action('wp_enqueue_scripts', 'koto_enqueue_streamer_mode_admin_bar_style', 100);

/**
 * 配信者モード有効時、管理画面のサイドバーを「ダッシュボード」と「DBエディタ」のみに制限する。
 *
 * @return void
 */
function koto_filter_streamer_mode_admin_menu()
{
    if (!is_admin() || !koto_is_streamer_mode()) {
        return;
    }

    global $menu;
    if (!is_array($menu)) {
        return;
    }

    $allowed_menu_slugs = ['index.php', 'koto-acf-editor'];

    foreach ($menu as $item) {
        if (!is_array($item) || !isset($item[2])) {
            continue;
        }
        $slug = (string) $item[2];
        if (!in_array($slug, $allowed_menu_slugs, true)) {
            remove_menu_page($slug);
        }
    }

    remove_submenu_page('index.php', 'update-core.php');
}
add_action('admin_menu', 'koto_filter_streamer_mode_admin_menu', 9999);


