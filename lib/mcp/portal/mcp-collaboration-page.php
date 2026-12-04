<?php
/**
 * 協力者募集ページ＆チェッカーアカウント登録モジュール
 *
 * - 固定ページテンプレート（collaboration-page.php）およびショートコード [koto_collaborate_portal] の共通描画
 * - メール認証付きセルフユーザー登録（認証完了と同時に checker ロールとして作成）
 * - AI作成下書きのチェック・公開、攻撃・回復倍率調査への導線および実績・広告非表示ステータス表示
 */

if (!defined('ABSPATH')) {
    exit;
}

/**
 * 協力者登録フォーム・認証トークンの有効期限（秒）
 */
if (!defined('KOTO_MCP_REG_TOKEN_TTL')) {
    define('KOTO_MCP_REG_TOKEN_TTL', DAY_IN_SECONDS);
}

/**
 * ポータル用のスタイルをエンキューする（<head>内事前読み込み・冪等）
 */
function koto_mcp_collab_enqueue_assets(): void {
    $theme_uri = get_stylesheet_directory_uri();
    $mcp_dir   = __DIR__;
    $css_ver   = file_exists($mcp_dir . '/mcp-collaboration.css') ? (string) filemtime($mcp_dir . '/mcp-collaboration.css') : '1.0.0';

    $deps = [];
    if (wp_style_is('cocoon-child-style', 'registered')) {
        $deps[] = 'cocoon-child-style';
    } elseif (wp_style_is('cocoon-style', 'registered')) {
        $deps[] = 'cocoon-style';
    }

    wp_enqueue_style(
        'koto-mcp-collaboration',
        $theme_uri . '/lib/mcp/portal/mcp-collaboration.css',
        $deps,
        $css_ver
    );
}

add_action('wp_enqueue_scripts', function (): void {
    if (is_page_template('collaboration-page.php')) {
        koto_mcp_collab_enqueue_assets();
        return;
    }
    if (is_singular()) {
        $post_id = get_queried_object_id();
        if ($post_id > 0) {
            $content = (string) get_post_field('post_content', $post_id);
            if ($content !== '' && has_shortcode($content, 'koto_collaborate_portal')) {
                koto_mcp_collab_enqueue_assets();
            }
        }
    }
}, 99);

/**
 * クライアントIPアドレス取得（レート制限用）
 */
function koto_mcp_collab_client_ip(): string {
    $ip = isset($_SERVER['REMOTE_ADDR']) ? (string) $_SERVER['REMOTE_ADDR'] : '127.0.0.1';
    return preg_replace('/[^0-9a-fA-F:.,]/', '', $ip) ?: '127.0.0.1';
}

/**
 * 現在のポータルURL（固定ページ表示中ならそのページのパーマリンク）を取得する
 */
function koto_mcp_collab_current_url(): string {
    if (function_exists('is_page') && is_page()) {
        $qid = get_queried_object_id();
        if ($qid > 0) {
            $permalink = get_permalink($qid);
            if (is_string($permalink) && $permalink !== '') {
                return remove_query_arg(['koto_reg_notice', 'koto_reg_verify'], $permalink);
            }
        }
    }
    return koto_mcp_collaborate_page_url();
}

/**
 * 同一サイト内の安全なリダイレクト先URLを決定する
 */
function koto_mcp_collab_resolve_return_url(string $candidate = ''): string {
    $fallback = koto_mcp_collab_current_url();
    $candidate = trim($candidate);
    if ($candidate === '') {
        return $fallback;
    }
    $validated = wp_validate_redirect($candidate, $fallback);
    return remove_query_arg(['koto_reg_notice', 'koto_reg_verify'], $validated);
}

/**
 * メール認証トークンをストレージへ保存し認証メールを送信する
 *
 * @param array $input [
 *   'username'         => string,
 *   'email'            => string,
 *   'display_name'     => string,
 *   'password'         => string,
 *   'password_confirm' => string,
 *   'website_url'      => string, // ハニーポット（空であること）
 *   'client_ip'        => string, // 任意（レート制限識別）
 *   'skip_rate_limit'  => bool,   // CLIテスト等での明示スキップ用
 *   'skip_mail'        => bool,   // CLIテスト用（trueでwp_mail送信を抑止しtokenを返す）
 * ]
 * @return array|WP_Error
 */
function koto_mcp_collab_submit_registration(array $input) {
    // 1. ハニーポットチェック
    $honeypot = trim((string) ($input['website_url'] ?? ''));
    if ($honeypot !== '') {
        return new WP_Error('koto_reg_spam', '登録リクエストを受け付けられませんでした。');
    }

    // 2. レート制限（1IPあたり10分間に5回まで）
    $skip_rl = !empty($input['skip_rate_limit']);
    if (!$skip_rl) {
        $ip = trim((string) ($input['client_ip'] ?? koto_mcp_collab_client_ip()));
        $rl_key = 'koto_mcp_reg_rl_' . md5($ip);
        $count = (int) get_transient($rl_key);
        if ($count >= 5) {
            return new WP_Error('koto_reg_rate_limited', '短時間に連続して登録申請が行われました。10分ほど待ってから再度お試しください。');
        }
        set_transient($rl_key, $count + 1, 10 * MINUTE_IN_SECONDS);
    }

    // 3. 入力サニタイズ＆バリデーション
    $username_raw     = trim((string) ($input['username'] ?? ''));
    $username         = sanitize_user($username_raw, true);
    $email            = sanitize_email(trim((string) ($input['email'] ?? '')));
    $display_name     = sanitize_text_field(trim((string) ($input['display_name'] ?? '')));
    $password         = (string) ($input['password'] ?? '');
    $password_confirm = (string) ($input['password_confirm'] ?? '');

    if ($username === '' || strlen($username) < 3 || strlen($username) > 60 || $username !== $username_raw || !validate_username($username)) {
        return new WP_Error('koto_reg_invalid_username', 'ユーザー名は半角英数字・アンダースコア等で3〜60文字以内で入力してください。');
    }
    if (!is_email($email)) {
        return new WP_Error('koto_reg_invalid_email', '有効なメールアドレスを入力してください。');
    }
    if (strlen($password) < 8) {
        return new WP_Error('koto_reg_weak_password', 'パスワードは8文字以上で入力してください。');
    }
    if ($password_confirm !== '' && !hash_equals($password, $password_confirm)) {
        return new WP_Error('koto_reg_password_mismatch', '確認用パスワードが一致しません。');
    }

    if (username_exists($username)) {
        return new WP_Error('koto_reg_username_exists', 'このユーザー名は既に使用されています。');
    }
    if (email_exists($email)) {
        return new WP_Error('koto_reg_email_exists', 'このメールアドレスは既に登録されています。');
    }

    if ($display_name === '') {
        $display_name = $username;
    }

    // 4. 認証トークン生成・ハッシュ化パスワード保存（ユーザー未作成状態で保留）
    $token = bin2hex(random_bytes(24));
    $token_hash = hash('sha256', $token);
    $now = time();
    $expires_at = $now + KOTO_MCP_REG_TOKEN_TTL;

    $pending_payload = [
        'username'     => $username,
        'email'        => $email,
        'display_name' => $display_name,
        'pass_hash'    => wp_hash_password($password),
        'created_at'   => $now,
        'expires_at'   => $expires_at,
    ];

    $storage_key = 'koto_mcp_pending_reg_' . $token_hash;
    if (function_exists('koto_mcp_storage_put')) {
        koto_mcp_storage_put($storage_key, $pending_payload, 'no');
    } else {
        update_option($storage_key, $pending_payload, false);
    }

    if (function_exists('koto_mcp_maybe_cleanup_expired_options')) {
        koto_mcp_maybe_cleanup_expired_options();
    }

    $base_portal_url = !empty($input['return_url'])
        ? koto_mcp_collab_resolve_return_url((string) $input['return_url'])
        : koto_mcp_collab_current_url();
    $verify_url = add_query_arg(
        ['koto_reg_verify' => $token],
        $base_portal_url
    );

    if (empty($input['skip_mail'])) {
        $site_name = get_bloginfo('name');
        $subject = sprintf('[%s] メールアドレス認証（編集協力アカウント登録）', $site_name);
        $message = sprintf(
            "%s 様\n\n"
            . "「%s」への編集協力アカウント登録を受け付けました。\n"
            . "以下のリンクを24時間以内にクリックしてメールアドレスの認証を完了してください。\n\n"
            . "%s\n\n"
            . "※このリンクを開くまでアカウントは作成されません。\n"
            . "※心当たりがない場合は、このメールを破棄してください。\n",
            $display_name,
            $site_name,
            $verify_url
        );
        wp_mail($email, $subject, $message);
    }

    return [
        'status'     => 'pending_verification',
        'email'      => $email,
        'username'   => $username,
        'expires_at' => $expires_at,
        'verify_url' => $verify_url,
        'token'      => $token,
    ];
}

/**
 * 登録完了メールに記載するログインURLを取得する（サイト内HTMLには出力しない）
 *
 * - 本番のログインURL変更プラグインが wp_login_url() を書き換える場合はそのURLを返す
 * - KOTO_CUSTOM_LOGIN_URL 定数が定義されている場合はそれを優先する
 * - デフォルトの wp-login.php のままの場合は誤露出防止のため空文字を返す
 */
function koto_mcp_collab_get_email_login_url(string $redirect = ''): string {
    if (defined('KOTO_CUSTOM_LOGIN_URL') && is_string(KOTO_CUSTOM_LOGIN_URL) && trim(KOTO_CUSTOM_LOGIN_URL) !== '') {
        $custom_url = trim(KOTO_CUSTOM_LOGIN_URL);
        return $redirect !== '' ? add_query_arg('redirect_to', $redirect, $custom_url) : $custom_url;
    }

    $login_url = wp_login_url($redirect);
    // //要チェック 本番の登録完了メールに変更後のログインURLが記載されるか確認（wp_login_url() が wp-login.php のまま返る場合は wp-config.php 等で KOTO_CUSTOM_LOGIN_URL を定義する）
    if (!is_string($login_url) || $login_url === '' || strpos($login_url, 'wp-login.php') !== false) {
        return '';
    }

    return $login_url;
}

/**
 * 認証完了後にチェッカーアカウントへ登録完了メールを送信する
 */
function koto_mcp_collab_send_welcome_email(string $email, string $display_name, string $username): bool {
    if (!is_email($email)) {
        return false;
    }

    $site_name     = get_bloginfo('name');
    $portal_url    = koto_mcp_collab_current_url();
    $login_url     = koto_mcp_collab_get_email_login_url($portal_url);
    $db_editor_url = admin_url('admin.php?page=koto-acf-editor');
    $discord_url   = 'https://discord.gg/cmjGCXe6u5';

    $subject = sprintf('[%s] チェッカーアカウント登録完了のお知らせ', $site_name);
    $login_block = $login_url !== ''
        ? sprintf("■ ログインURL（ブックマークをおすすめします）\n%s\n\n", $login_url)
        : '';

    $message = sprintf(
        "%s 様\n\n"
        . "「%s」のチェッカーアカウント登録が完了しました。\n"
        . "編集へのご協力ありがとうございます！\n\n"
        . "■ ユーザー名\n%s\n\n"
        . "%s"
        . "■ 作業ページ\n"
        . "・編集協力ページ: %s\n"
        . "・DBエディタ（ログイン後に利用可）: %s\n\n"
        . "※ セキュリティのため、ログインページへのリンクはサイト内に掲載しておりません。\n"
        . "※ 本メールに記載されたログインURLは大切に保管してください。\n"
        . "※ メールを紛失された場合は、運営Discordサーバー（%s）までお問い合わせください。\n",
        $display_name !== '' ? $display_name : $username,
        $site_name,
        $username,
        $login_block,
        $portal_url,
        $db_editor_url,
        $discord_url
    );

    return (bool) wp_mail($email, $subject, $message);
}

/**
 * メール認証トークンを検証し、WordPressユーザー（checker）を作成する
 *
 * @param string $token
 * @param array  $options [
 *   'send_welcome_mail' => bool, // true のとき登録完了メールを送信
 * ]
 * @return array|WP_Error
 */
function koto_mcp_collab_verify_registration(string $token, array $options = []) {
    $token = trim($token);
    if ($token === '' || !preg_match('/^[a-f0-9]{32,128}$/i', $token)) {
        return new WP_Error('koto_reg_invalid_token', '認証トークンの形式が不正です。');
    }

    $token_hash = hash('sha256', $token);
    $storage_key = 'koto_mcp_pending_reg_' . $token_hash;

    // 使い捨て: 読み出しと同時に削除を試み、二重作成を防ぐ
    $pending = function_exists('koto_mcp_storage_get')
        ? koto_mcp_storage_get($storage_key, null)
        : get_option($storage_key, null);

    if (function_exists('koto_mcp_storage_delete')) {
        koto_mcp_storage_delete($storage_key);
    } else {
        delete_option($storage_key);
    }

    if (!is_array($pending) || empty($pending['username']) || empty($pending['email']) || empty($pending['pass_hash'])) {
        return new WP_Error('koto_reg_token_not_found', '認証リンクが無効か、既に使用済みです。');
    }

    $expires_at = (int) ($pending['expires_at'] ?? 0);
    if ($expires_at > 0 && time() > $expires_at) {
        return new WP_Error('koto_reg_token_expired', '認証リンクの有効期限（24時間）が切れています。再度ご登録ください。');
    }

    $username     = (string) $pending['username'];
    $email        = (string) $pending['email'];
    $display_name = (string) ($pending['display_name'] ?? $username);
    $pass_hash    = (string) $pending['pass_hash'];

    if (username_exists($username) || email_exists($email)) {
        return new WP_Error('koto_reg_already_registered', 'このユーザー名またはメールアドレスは既に登録済みです。');
    }

    if (function_exists('koto_register_checker_role')) {
        koto_register_checker_role();
    }

    // checker ロールとしてユーザー作成（承認不要）
    $user_id = wp_insert_user([
        'user_login'   => $username,
        'user_pass'    => wp_generate_password(32, true, true),
        'user_email'   => $email,
        'display_name' => $display_name,
        'role'         => 'checker',
    ]);

    if (is_wp_error($user_id)) {
        return $user_id;
    }

    // 保存していたハッシュ化パスワードをそのまま設定（平文パスワード非保存）
    global $wpdb;
    $wpdb->update(
        $wpdb->users,
        ['user_pass' => $pass_hash],
        ['ID' => (int) $user_id],
        ['%s'],
        ['%d']
    );
    clean_user_cache((int) $user_id);

    update_user_meta((int) $user_id, '_koto_email_verified', 1);
    update_user_meta((int) $user_id, '_koto_email_verified_at', current_time('mysql'));

    $welcome_mail_sent = false;
    if (!empty($options['send_welcome_mail'])) {
        $welcome_mail_sent = koto_mcp_collab_send_welcome_email($email, $display_name, $username);
    }

    return [
        'status'            => 'verified',
        'user_id'           => (int) $user_id,
        'username'          => $username,
        'email'             => $email,
        'display_name'      => $display_name,
        'role'              => 'checker',
        'welcome_mail_sent' => $welcome_mail_sent,
    ];
}

/**
 * フラッシュ通知用の短いトークンをtransient保存
 */
function koto_mcp_collab_store_notice(string $type, string $message, array $extra = []): string {
    $key = bin2hex(random_bytes(8));
    set_transient('koto_mcp_collab_notice_' . $key, array_merge([
        'type'    => $type === 'success' ? 'success' : 'error',
        'message' => $message,
    ], $extra), 5 * MINUTE_IN_SECONDS);
    return $key;
}

/**
 * template_redirect でフォーム送信とメール認証GETを受け付ける
 */
add_action('template_redirect', function (): void {
    // 1. メール認証GET (?koto_reg_verify=...)
    if (isset($_GET['koto_reg_verify'])) {
        $token = sanitize_text_field(wp_unslash((string) $_GET['koto_reg_verify']));
        $result = koto_mcp_collab_verify_registration($token, ['send_welcome_mail' => true]);
        if (is_wp_error($result)) {
            $nk = koto_mcp_collab_store_notice('error', $result->get_error_message());
        } else {
            $auto_logged_in = false;
            $uid = (int) ($result['user_id'] ?? 0);
            if ($uid > 0 && !is_user_logged_in()) {
                $user_obj = get_userdata($uid);
                if ($user_obj instanceof WP_User && $user_obj->exists()) {
                    wp_set_current_user($uid);
                    wp_set_auth_cookie($uid, false, is_ssl());
                    do_action('wp_login', $user_obj->user_login, $user_obj);
                    $auto_logged_in = true;
                }
            }

            if ($auto_logged_in) {
                $msg = 'メールアドレスの認証が完了し、チェッカーアカウント（' . $result['username'] . '）を作成してログインしました。登録完了メールをお送りしましたので、次回以降のログインにお役立てください。';
            } else {
                $msg = 'メールアドレスの認証が完了し、チェッカーアカウント（' . $result['username'] . '）を作成しました。登録完了メールをお送りしましたので、メール内の案内からログインしてご利用ください。';
            }
            $nk = koto_mcp_collab_store_notice('success', $msg);
        }
        $redirect = add_query_arg('koto_reg_notice', $nk, koto_mcp_collab_current_url());
        wp_safe_redirect($redirect);
        exit;
    }

    // 2. 新規登録POST
    if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['koto_collab_reg_submit'])) {
        $return_url = koto_mcp_collab_resolve_return_url(
            isset($_POST['koto_reg_return_url']) ? wp_unslash((string) $_POST['koto_reg_return_url']) : ''
        );
        $nonce = isset($_POST['koto_collab_reg_nonce']) ? sanitize_text_field(wp_unslash((string) $_POST['koto_collab_reg_nonce'])) : '';
        if (!wp_verify_nonce($nonce, 'koto_collab_register')) {
            $nk = koto_mcp_collab_store_notice('error', 'セキュリティチェックに失敗しました。ページを再読み込みしてもう一度お試しください。');
            wp_safe_redirect(add_query_arg('koto_reg_notice', $nk, $return_url));
            exit;
        }

        $result = koto_mcp_collab_submit_registration([
            'username'         => wp_unslash((string) ($_POST['koto_reg_username'] ?? '')),
            'email'            => wp_unslash((string) ($_POST['koto_reg_email'] ?? '')),
            'display_name'     => wp_unslash((string) ($_POST['koto_reg_display_name'] ?? '')),
            'password'         => (string) ($_POST['koto_reg_password'] ?? ''),
            'password_confirm' => (string) ($_POST['koto_reg_password_confirm'] ?? ''),
            'website_url'      => wp_unslash((string) ($_POST['website_url'] ?? '')),
            'return_url'       => $return_url,
        ]);

        if (is_wp_error($result)) {
            $nk = koto_mcp_collab_store_notice('error', $result->get_error_message());
        } else {
            $nk = koto_mcp_collab_store_notice(
                'success',
                sprintf(
                    '確認メールを %s 宛に送信しました。24時間以内にメール内のリンクを開いて登録を完了してください。',
                    $result['email']
                )
            );
        }

        wp_safe_redirect(add_query_arg('koto_reg_notice', $nk, $return_url));
        exit;
    }
});

/**
 * ショートコード経路等で wpautop がタグ間に <p> や <br> を挿入しないよう整形する
 * （<pre> と <script> の中身は改変しない）
 */
function koto_mcp_collab_strip_intertag_whitespace(string $html): string {
    $preserved = [];
    $masked = preg_replace_callback(
        '/<(pre|script)\b[^>]*>.*?<\/\1>/is',
        function ($m) use (&$preserved) {
            $key = '___KOTO_PRESERVE_' . count($preserved) . '___';
            $preserved[$key] = $m[0];
            return $key;
        },
        $html
    );
    if (!is_string($masked)) {
        return $html;
    }
    $compact = preg_replace('/>\s+</', '><', trim($masked));
    if (!is_string($compact)) {
        $compact = $masked;
    }
    return strtr($compact, $preserved);
}

/**
 * 協力者ポータルHTMLを生成して返す（ページテンプレート / ショートコード共通）
 *
 * @param array $args [
 *   'is_template' => bool,
 *   'page_title'  => string,
 * ]
 * @return string
 */
function koto_mcp_render_collaboration_portal(array $args = []): string {
    koto_mcp_collab_enqueue_assets();

    $is_template = !empty($args['is_template']);
    $page_title  = trim((string) ($args['page_title'] ?? ''));
    if ($page_title === '') {
        $page_title = 'コトダマンDB 編集協力のご案内';
    }

    $notice = null;
    if (isset($_GET['koto_reg_notice'])) {
        $nk = sanitize_key((string) $_GET['koto_reg_notice']);
        $saved = get_transient('koto_mcp_collab_notice_' . $nk);
        if (is_array($saved) && !empty($saved['message'])) {
            $notice = $saved;
            delete_transient('koto_mcp_collab_notice_' . $nk);
        }
    }

    $is_logged_in = is_user_logged_in();
    $current_user = $is_logged_in ? wp_get_current_user() : null;
    $checked_count = ($current_user && function_exists('koto_user_get_checked_count'))
        ? koto_user_get_checked_count((int) $current_user->ID)
        : 0;
    $ads_hidden = ($current_user && function_exists('koto_user_can_hide_ads'))
        ? koto_user_can_hide_ads((int) $current_user->ID)
        : false;
    $is_checker_role = ($current_user && function_exists('koto_user_is_checker'))
        ? koto_user_is_checker($current_user)
        : false;

    $portal_url       = koto_mcp_collab_current_url();
    $db_editor_url    = admin_url('admin.php?page=koto-acf-editor');
    $draft_list_url   = admin_url('edit.php?post_type=character&post_status=draft');
    $blank_charas_url = home_url('/mgn-blank-charas/');
    $calc_url         = home_url('/magnification-calc/');
    $discord_url      = 'https://discord.gg/cmjGCXe6u5';

    $hero_tag    = $is_template ? 'h1' : 'h2';
    $section_tag = $is_template ? 'h2' : 'h3';
    $card_tag    = $is_template ? 'h3' : 'h4';
    $guide_tag   = $is_template ? 'h3' : 'h4';
    $wrap_class  = $is_template ? 'koto-collab-portal koto-collab-portal-template' : 'koto-collab-portal koto-collab-portal-shortcode';

    ob_start();
    ?>
    <div class="<?php echo esc_attr($wrap_class); ?>">
        <div class="koto-collab-hero">
            <p class="koto-collab-eyebrow">編集協力者募集中</p>
            <<?php echo $hero_tag; ?> class="koto-collab-hero-title"><?php echo esc_html($page_title); ?></<?php echo $hero_tag; ?>>
            <p class="koto-collab-hero-lead">コトダマンDBでは、掲載データの充実にご協力いただける方を募集しています。AIが作成したキャラクター下書きのチェック・公開や、攻撃・回復倍率の調査・情報提供など、ご自身のペースでできることからお気軽にご参加ください。</p>
            <div class="koto-collab-hero-highlights">
                <span class="koto-collab-pill">下書きチェック：無料登録ですぐ参加</span>
                <span class="koto-collab-pill is-accent">1件以上のチェック完了で広告非表示</span>
                <span class="koto-collab-pill">倍率調査・情報提供：登録不要</span>
            </div>
        </div>

        <?php if ($notice): ?>
            <div class="koto-collab-notice <?php echo $notice['type'] === 'success' ? 'koto-collab-notice-success' : 'koto-collab-notice-error'; ?>">
                <p class="koto-collab-notice-text"><?php echo esc_html($notice['message']); ?></p>
            </div>
        <?php endif; ?>

        <section class="koto-collab-section" id="koto-collab-overview">
            <<?php echo $section_tag; ?> class="koto-collab-section-title"><span class="koto-collab-step-num">1</span><span>募集している協力内容</span></<?php echo $section_tag; ?>>
            <div class="koto-collab-cards">
                <div class="koto-collab-card">
                    <div class="koto-collab-card-body">
                        <div class="koto-collab-card-meta">
                            <span class="koto-collab-card-badge">要アカウント登録（無料）</span>
                            <span class="koto-collab-card-badge is-perk">1件完了で広告非表示</span>
                        </div>
                        <<?php echo $card_tag; ?> class="koto-collab-card-title">AIが作成した下書きのチェック＆公開</<?php echo $card_tag; ?>>
                        <p class="koto-collab-card-text">AIが作成したキャラクター下書き（ステータス・わざ・すごわざ・とくせい・祝福など）をゲーム内データと見比べて確認・修正し、公開していただく作業です。1件以上のチェック完了で、ログイン中のサイト内広告が非表示になります。</p>
                        <p class="koto-collab-card-sublink"><a href="#koto-collab-check-guide">チェック作業の具体的な流れを見る ↓</a></p>
                    </div>
                    <div class="koto-collab-card-actions">
                        <?php if ($is_logged_in): ?>
                            <a class="koto-collab-btn" href="<?php echo esc_url($db_editor_url); ?>">DBエディタを開く</a>
                            <a class="koto-collab-btn koto-collab-btn-secondary" href="<?php echo esc_url($draft_list_url); ?>">下書きキャラ一覧を見る</a>
                        <?php else: ?>
                            <a class="koto-collab-btn" href="#koto-collab-register">チェッカー登録して始める</a>
                        <?php endif; ?>
                    </div>
                </div>
                <div class="koto-collab-card">
                    <div class="koto-collab-card-body">
                        <div class="koto-collab-card-meta">
                            <span class="koto-collab-card-badge is-open">アカウント登録不要</span>
                        </div>
                        <<?php echo $card_tag; ?> class="koto-collab-card-title">攻撃・回復倍率の調査＆情報提供</<?php echo $card_tag; ?>>
                        <p class="koto-collab-card-text">倍率がまだ入力されていないキャラクターについて、計算ツールを使った倍率の算出や、シンプルな環境でのスクリーンショット提供などからご参加いただけます。1キャラからのご報告も大歓迎です。</p>
                        <p class="koto-collab-card-sublink"><a href="#koto-collab-check-guide">倍率調査の進め方を見る ↓</a></p>
                    </div>
                    <div class="koto-collab-card-actions">
                        <a class="koto-collab-btn koto-collab-btn-secondary" href="<?php echo esc_url($blank_charas_url); ?>">倍率未調査キャラ一覧を見る</a>
                        <a class="koto-collab-btn" href="<?php echo esc_url($calc_url); ?>">簡易ダメージ・倍率計算機を使う</a>
                        <a class="koto-collab-btn koto-collab-btn-discord" href="<?php echo esc_url($discord_url); ?>" target="_blank" rel="noopener noreferrer">運営Discordで情報提供する</a>
                    </div>
                </div>
            </div>
        </section>

        <section class="koto-collab-section" id="koto-collab-register">
            <<?php echo $section_tag; ?> class="koto-collab-section-title"><span class="koto-collab-step-num">2</span><span>協力者（チェッカー）アカウント登録</span></<?php echo $section_tag; ?>>
            <?php if ($is_logged_in && $current_user): ?>
                <div class="koto-collab-logged-in-box">
                    <p>現在 <strong><?php echo esc_html($current_user->display_name); ?></strong>（ユーザー名: <code><?php echo esc_html($current_user->user_login); ?></code>）としてログイン中です。</p>
                    <div class="koto-collab-status-row">
                        <span class="koto-collab-status-badge">チェック実績: <?php echo esc_html((string) $checked_count); ?>件</span>
                        <?php if ($ads_hidden): ?>
                            <span class="koto-collab-status-badge is-ad-free">サイト内広告: 非表示（特典適用中）</span>
                        <?php elseif ($is_checker_role): ?>
                            <span class="koto-collab-status-badge is-ads-shown">サイト内広告: 表示中（あと1件チェック完了で非表示）</span>
                        <?php else: ?>
                            <span class="koto-collab-status-badge is-ads-shown">サイト内広告: 通常表示</span>
                        <?php endif; ?>
                    </div>
                    <div class="koto-collab-quick-actions">
                        <a class="koto-collab-btn" href="<?php echo esc_url($db_editor_url); ?>">DBエディタを開く</a>
                        <a class="koto-collab-btn koto-collab-btn-secondary" href="<?php echo esc_url($draft_list_url); ?>">下書きキャラ一覧</a>
                        <a class="koto-collab-btn koto-collab-btn-secondary" href="<?php echo esc_url($blank_charas_url); ?>">倍率未調査キャラ</a>
                        <a class="koto-collab-btn" href="<?php echo esc_url($calc_url); ?>">簡易ダメージ・倍率計算機</a>
                    </div>
                </div>
            <?php else: ?>
                <div class="koto-collab-register-panel">
                    <div class="koto-collab-login-bar">
                        <p class="koto-collab-login-bar-text">すでにチェッカー登録済みの方は、登録完了メールに記載されたログインURLからログインしてください（メールを紛失された場合は <a href="<?php echo esc_url($discord_url); ?>" target="_blank" rel="noopener noreferrer">運営Discord</a> までご連絡ください）。</p>
                    </div>
                    <p class="koto-collab-desc">下書きのチェック・公開を行うには、無料の協力者（チェッカー）アカウントが必要です。下のフォーム送信後に届く確認メール内のリンクを開くだけで登録と初回ログインが完了し、管理者の承認を待たずすぐにご参加いただけます。</p>
                    <form method="post" class="koto-collab-form" action="<?php echo esc_url($portal_url); ?>">
                        <?php wp_nonce_field('koto_collab_register', 'koto_collab_reg_nonce'); ?>
                        <input type="hidden" name="koto_reg_return_url" value="<?php echo esc_attr($portal_url); ?>">
                        <div class="koto-collab-form-grid">
                            <div class="koto-collab-form-row">
                                <label for="koto_reg_username">ユーザー名（必須・半角英数字3〜60文字）</label>
                                <input type="text" id="koto_reg_username" name="koto_reg_username" required minlength="3" maxlength="60" pattern="[A-Za-z0-9_.\-]+" autocomplete="username" placeholder="例: kotodaman_fan01">
                            </div>
                            <div class="koto-collab-form-row">
                                <label for="koto_reg_email">メールアドレス（必須・認証メール送信先）</label>
                                <input type="email" id="koto_reg_email" name="koto_reg_email" required autocomplete="email" placeholder="example@example.com">
                            </div>
                            <div class="koto-collab-form-row">
                                <label for="koto_reg_password">パスワード（必須・8文字以上）</label>
                                <input type="password" id="koto_reg_password" name="koto_reg_password" required minlength="8" autocomplete="new-password">
                            </div>
                            <div class="koto-collab-form-row">
                                <label for="koto_reg_password_confirm">パスワード確認（必須）</label>
                                <input type="password" id="koto_reg_password_confirm" name="koto_reg_password_confirm" required minlength="8" autocomplete="new-password">
                            </div>
                            <div class="koto-collab-form-row koto-collab-form-row-full">
                                <label for="koto_reg_display_name">表示名（任意・未入力時はユーザー名）</label>
                                <input type="text" id="koto_reg_display_name" name="koto_reg_display_name" maxlength="60" placeholder="例: 編集協力者">
                            </div>
                        </div>
                        <div class="koto-collab-hp-field" aria-hidden="true">
                            <label for="koto_reg_hp_url">Website</label>
                            <input type="text" id="koto_reg_hp_url" name="website_url" value="" tabindex="-1" autocomplete="off">
                        </div>
                        <ul class="koto-collab-hint-list">
                            <li>編集できるのは「AIが作成したキャラクター下書き・記事」および「ご自身が作成した記事」に限られます（他の協力者が作成した記事の編集やサイト設定の変更は行えません）。</li>
                            <li>セキュリティのため、サイト内にログインページへのリンクは置いておりません。認証完了時にお送りするメール内のログインURLをブックマークしてご利用ください。</li>
                            <li>ご協力への感謝として、1件以上チェックを完了していただくとログイン中はサイト内の広告が非表示になります。</li>
                        </ul>
                        <div class="koto-collab-form-actions">
                            <button type="submit" name="koto_collab_reg_submit" value="1" class="koto-collab-btn koto-collab-btn-submit">確認メールを送信して登録する</button>
                        </div>
                    </form>
                </div>
            <?php endif; ?>
        </section>

        <section class="koto-collab-section" id="koto-collab-check-guide">
            <<?php echo $section_tag; ?> class="koto-collab-section-title"><span class="koto-collab-step-num">3</span><span>チェック・倍率調査の手順</span></<?php echo $section_tag; ?>>
            <div class="koto-collab-guide-grid">
                <div class="koto-collab-guide-card">
                    <<?php echo $guide_tag; ?> class="koto-collab-guide-card-title">AI作成の下書きをチェック・公開する手順</<?php echo $guide_tag; ?>>
                    <ol class="koto-collab-steps">
                        <?php if ($is_logged_in): ?>
                            <li>ログイン後、管理画面の「<a href="<?php echo esc_url($draft_list_url); ?>">下書きキャラ一覧</a>」または「<a href="<?php echo esc_url($db_editor_url); ?>">DBエディタ</a>」を開きます。</li>
                        <?php else: ?>
                            <li>ログイン後、管理画面の「下書きキャラ一覧」または「DBエディタ」を開きます（ログインするとこのページ上部にショートカットボタンが表示されます）。</li>
                        <?php endif; ?>
                        <li>AIが作成した下書きを選び、ゲーム内の性能（ステータス・わざ・すごわざ・とくせい・祝福など）と入力内容に誤りや抜けがないか確認・修正します。</li>
                        <li>確認が終わったら、DBエディタ上部の「公開 / 更新」ボタンで公開する（または下書きのまま確認だけ終える場合は「確認完了にする」ボタンを押す）とチェック完了となります。</li>
                        <li>1件以上チェックを完了すると実績が記録され、ログイン中のサイト内広告が非表示になります（実績は1キャラにつき1回までカウントされます）。</li>
                    </ol>
                </div>
                <div class="koto-collab-guide-card">
                    <<?php echo $guide_tag; ?> class="koto-collab-guide-card-title">攻撃・回復倍率を調査・提供する手順</<?php echo $guide_tag; ?>>
                    <ol class="koto-collab-steps">
                        <li>「<a href="<?php echo esc_url($blank_charas_url); ?>">倍率未調査キャラ一覧</a>」から、倍率がまだ入力されていないキャラクターを探します。</li>
                        <li>ゲーム内でのダメージ数値やスクリーンショットをもとに、「<a href="<?php echo esc_url($calc_url); ?>">簡易ダメージ・倍率計算機</a>」で倍率を算出・検算します（計算のやり方は未調査キャラ一覧ページ内の解説動画も参考になります）。</li>
                        <li>算出した倍率や検証用のスクリーンショットは、<a href="<?php echo esc_url($discord_url); ?>" target="_blank" rel="noopener noreferrer">運営Discordサーバー</a>でご共有いただくか、アカウントをお持ちの方は DBエディタから直接ご入力ください。</li>
                    </ol>
                </div>
            </div>
        </section>
    </div>
    <?php
    return koto_mcp_collab_strip_intertag_whitespace((string) ob_get_clean());
}

/**
 * ショートコード [koto_collaborate_portal] レンダリング（後方互換維持）
 */
add_shortcode('koto_collaborate_portal', function (): string {
    return koto_mcp_render_collaboration_portal([
        'is_template' => false,
    ]);
});
