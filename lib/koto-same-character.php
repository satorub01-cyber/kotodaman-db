<?php
/**
 * 同キャラクター判定・インデックス管理モジュール
 *
 * - name_ruby と same_character_name の統合・双方向判定
 * - 単体キャラの Union-Find による推移的エイリアス（同キャラの同キャラ）
 * - event タクソノミー slug='collaboration' 直下子タームによるコラボ作品別分離
 * - 専用複数行 postmeta (_koto_same_char_key) とバージョン付き Transient キャッシュによる高速取得
 *
 * PHPメモリ上限（256MB）対策として get_posts(['posts_per_page' => -1]) や LIKE 全件走査を行わず、
 * チャンクSQL（LIMIT 500）および IN 完全一致＋LIMIT 15 で処理する。
 */

if (!defined('ABSPATH')) exit;

if (!defined('KOTO_SAME_CHAR_META_KEY')) {
    define('KOTO_SAME_CHAR_META_KEY', '_koto_same_char_key');
}
if (!defined('KOTO_SAME_CHAR_COLLAB_ROOT_SLUG')) {
    define('KOTO_SAME_CHAR_COLLAB_ROOT_SLUG', 'collaboration');
}
if (!defined('KOTO_SAME_CHAR_ALIAS_OPTION')) {
    define('KOTO_SAME_CHAR_ALIAS_OPTION', 'koto_same_char_alias_map');
}
if (!defined('KOTO_SAME_CHAR_CACHE_VER_OPTION')) {
    define('KOTO_SAME_CHAR_CACHE_VER_OPTION', 'koto_same_char_cache_ver');
}
if (!defined('KOTO_SAME_CHAR_INDEX_STATS_OPTION')) {
    define('KOTO_SAME_CHAR_INDEX_STATS_OPTION', 'koto_same_char_index_stats');
}

// =================================================================
// 1. 純粋ロジック関数（WP DB 非依存・単体テスト可能）
// =================================================================

/**
 * トークン前後の半角・全角空白および改行を除去する
 *
 * @param mixed $str 対象文字列
 * @return string トリム後文字列
 */
function koto_same_char_trim_token($str)
{
    $cleaned = preg_replace('/^[\s\x{3000}]+|[\s\x{3000}]+$/u', '', (string) $str);
    return $cleaned === null ? trim((string) $str) : $cleaned;
}

/**
 * name_ruby を「＆」「&」区切りで分割・正規化して返す
 *
 * @param mixed $raw 生の name_ruby 値（文字列または配列）
 * @return string[]
 */
function koto_same_char_parse_name_ruby($raw)
{
    $str = is_array($raw) ? implode('＆', $raw) : (string) $raw;
    if (koto_same_char_trim_token($str) === '') {
        return [];
    }

    $parts = preg_split('/[＆&]+/u', $str);
    if (!is_array($parts)) {
        return [];
    }

    $result = [];
    foreach ($parts as $part) {
        $token = koto_same_char_trim_token($part);
        if ($token !== '') {
            $result[] = $token;
        }
    }

    return array_values(array_unique($result));
}

/**
 * 値にタッグ区切り（＆ / &）が含まれるか判定する
 *
 * @param mixed $raw 生の name_ruby または same_character_name 値
 * @return bool
 */
function koto_same_char_has_tag_separator($raw)
{
    $str = is_array($raw) ? implode("\n", $raw) : (string) $raw;
    return preg_match('/[＆&]/u', $str) === 1;
}

/**
 * same_character_name を「＆」「&」「,」「、」「改行」区切りで分割・正規化して返す
 *
 * @param mixed $raw 生の same_character_name 値（文字列または配列）
 * @return string[]
 */
function koto_same_char_parse_same_character_name($raw)
{
    $str = is_array($raw) ? implode("\n", $raw) : (string) $raw;
    if (koto_same_char_trim_token($str) === '') {
        return [];
    }

    $parts = preg_split('/[＆&,、\r\n]+/u', $str);
    if (!is_array($parts)) {
        return [];
    }

    $result = [];
    foreach ($parts as $part) {
        $token = koto_same_char_trim_token($part);
        if ($token !== '') {
            $result[] = $token;
        }
    }

    return array_values(array_unique($result));
}

/**
 * event ターム行一覧から collaboration 直下の子ターム（作品ID）への逆引きツリーを構築する
 *
 * @param int $root_id collaboration 親タームの term_id
 * @param array<int, array{term_id:int|string, parent:int|string}> $term_rows
 * @return array{root_id:int, term_to_work:array<int, int>}
 */
function koto_same_char_build_collab_tree_from_rows($root_id, array $term_rows)
{
    $root_id = (int) $root_id;
    if ($root_id <= 0) {
        return [
            'root_id'      => 0,
            'term_to_work' => [],
        ];
    }

    $parent_map = [];
    foreach ($term_rows as $row) {
        $tid = (int) ($row['term_id'] ?? 0);
        $pid = (int) ($row['parent'] ?? 0);
        if ($tid > 0) {
            $parent_map[$tid] = $pid;
        }
    }

    $term_to_work = [];
    foreach ($parent_map as $tid => $pid) {
        if ($tid === $root_id) {
            continue;
        }

        $curr = $tid;
        $visited = [];
        $work_id = 0;

        while ($curr > 0 && isset($parent_map[$curr])) {
            if (isset($visited[$curr])) {
                // 循環参照ガード
                break;
            }
            $visited[$curr] = true;

            $p = $parent_map[$curr];
            if ($p === $root_id) {
                $work_id = $curr;
                break;
            }
            $curr = $p;
        }

        if ($work_id > 0) {
            $term_to_work[$tid] = $work_id;
        }
    }

    return [
        'root_id'      => $root_id,
        'term_to_work' => $term_to_work,
    ];
}

/**
 * タームID配列とコラボツリーから作品ID配列を解決する
 * - 作品IDが見つかった場合: 昇順ソート・重複除去した作品ID配列
 * - 子作品はなく collaboration ルート自身のみ直接付与されている場合: [0]（collab:0）
 * - いずれでもない場合: []（orig）
 *
 * @param int[] $term_ids
 * @param array{root_id?:int, term_to_work?:array<int, int>} $tree
 * @return int[]
 */
function koto_same_char_resolve_work_ids_from_tree(array $term_ids, array $tree)
{
    $root_id = (int) ($tree['root_id'] ?? 0);
    $term_to_work = $tree['term_to_work'] ?? [];

    $work_ids = [];
    $has_root_direct = false;

    foreach ($term_ids as $raw_tid) {
        $tid = (int) $raw_tid;
        if ($tid <= 0) {
            continue;
        }

        if (isset($term_to_work[$tid])) {
            $work_ids[] = (int) $term_to_work[$tid];
        } elseif ($root_id > 0 && $tid === $root_id) {
            $has_root_direct = true;
        }
    }

    if (!empty($work_ids)) {
        $work_ids = array_values(array_unique($work_ids));
        sort($work_ids, SORT_NUMERIC);
        return $work_ids;
    }

    if ($has_root_direct) {
        return [0];
    }

    return [];
}

/**
 * 作品ID配列からスコーププレフィックス配列を生成する
 *
 * @param int[] $work_ids
 * @return string[]
 */
function koto_same_char_scopes_from_work_ids(array $work_ids)
{
    if (empty($work_ids)) {
        return ['orig'];
    }

    $scopes = [];
    foreach ($work_ids as $wid) {
        $scopes[] = 'collab:' . (int) $wid;
    }

    $scopes = array_values(array_unique($scopes));
    sort($scopes, SORT_STRING);
    return $scopes;
}

/**
 * same_character_name トークンを通常トークンと強制オリジナル（orig:〇〇）トークンに分離する
 *
 * 大文字小文字無視・半角/全角コロン対応・コロン前後空白許容。コロン以降が空のものは無視する。
 *
 * @param string[] $alias_parts
 * @return array{normal:string[], orig:string[]}
 */
function koto_same_char_split_alias_tokens(array $alias_parts)
{
    $normal = [];
    $orig = [];

    foreach ($alias_parts as $raw_token) {
        $token = koto_same_char_trim_token($raw_token);
        if ($token === '') {
            continue;
        }

        if (preg_match('/^orig\s*[:：]\s*(.*)$/iu', $token, $matches)) {
            $orig_token = koto_same_char_trim_token($matches[1]);
            if ($orig_token !== '') {
                $orig[] = $orig_token;
            }
        } else {
            $normal[] = $token;
        }
    }

    return [
        'normal' => array_values(array_unique($normal)),
        'orig'   => array_values(array_unique($orig)),
    ];
}

/**
 * name_ruby / same_character_name パーツと作品IDからインデックスキー一覧を生成する
 *
 * same_character_name に `orig:〇〇` が含まれる場合、そのトークンは event スコープに関係なく
 * `orig:〇〇` として登録し、コラボキャラの name_ruby 側に同名が含まれていればコラボ側キーを抑止する。
 *
 * @param string[] $ruby_parts
 * @param string[] $alias_parts
 * @param int[] $work_ids
 * @return string[] ソート・重複除去済みキー配列
 */
function koto_same_char_build_post_keys(array $ruby_parts, array $alias_parts, array $work_ids)
{
    $split_aliases = koto_same_char_split_alias_tokens($alias_parts);
    $normal_aliases = $split_aliases['normal'];
    $orig_aliases = $split_aliases['orig'];
    $orig_set = array_fill_keys($orig_aliases, true);

    $scopes = koto_same_char_scopes_from_work_ids($work_ids);
    $is_collab = !empty($work_ids);
    $keys = [];

    if ($is_collab) {
        $scoped_ruby = array_filter($ruby_parts, static function ($t) use ($orig_set) {
            return !isset($orig_set[$t]);
        });
        $scoped_tokens = array_values(array_unique(array_merge($scoped_ruby, $normal_aliases)));
        foreach ($scopes as $scope) {
            foreach ($scoped_tokens as $token) {
                $token = koto_same_char_trim_token($token);
                if ($token === '') {
                    continue;
                }
                $keys[] = $scope . ':' . $token;
            }
        }
        foreach ($orig_aliases as $orig_token) {
            $keys[] = 'orig:' . $orig_token;
        }
    } else {
        $all_tokens = array_values(array_unique(array_merge($ruby_parts, $normal_aliases, $orig_aliases)));
        foreach ($all_tokens as $token) {
            $token = koto_same_char_trim_token($token);
            if ($token === '') {
                continue;
            }
            $keys[] = 'orig:' . $token;
        }
    }

    $keys = array_values(array_unique($keys));
    sort($keys, SORT_STRING);
    return $keys;
}

/**
 * Union-Find を使い、単体キャラの name_ruby と same_character_name から
 * スコープ別の同義語グループ逆引きマップを構築する
 *
 * タッグキャラ（count(ruby_parts) !== 1 または is_tag === true）は連鎖爆発防止のためリンク生成元にはしない。
 *
 * @param array<int, array{ruby_parts:string[], alias_parts:string[], scopes:string[], is_tag?:bool}> $rows
 * @return array<string, string[]> 各キーから同義語グループ全体（ソート済）へのマップ
 */
function koto_same_char_build_alias_groups_from_rows(array $rows)
{
    $parent = [];

    $find = static function ($x) use (&$parent) {
        if (!isset($parent[$x])) {
            $parent[$x] = $x;
            return $x;
        }
        $root = $x;
        while ($parent[$root] !== $root) {
            $root = $parent[$root];
        }
        // 経路圧縮
        $curr = $x;
        while ($parent[$curr] !== $root) {
            $next = $parent[$curr];
            $parent[$curr] = $root;
            $curr = $next;
        }
        return $root;
    };

    $union = static function ($a, $b) use (&$parent, $find) {
        $ra = $find($a);
        $rb = $find($b);
        if ($ra !== $rb) {
            if (strcmp($ra, $rb) <= 0) {
                $parent[$rb] = $ra;
            } else {
                $parent[$ra] = $rb;
            }
        }
    };

    foreach ($rows as $row) {
        $ruby_parts = $row['ruby_parts'] ?? [];
        $alias_parts = $row['alias_parts'] ?? [];
        $scopes = $row['scopes'] ?? [];
        $is_tag = !empty($row['is_tag']);

        if ($is_tag || count($ruby_parts) !== 1 || empty($alias_parts) || empty($scopes)) {
            continue;
        }

        $split_aliases = koto_same_char_split_alias_tokens($alias_parts);
        $normal_aliases = $split_aliases['normal'];
        $orig_aliases = $split_aliases['orig'];
        $orig_set = array_fill_keys($orig_aliases, true);
        $base_token = $ruby_parts[0];

        foreach ($scopes as $scope) {
            if ($scope === 'orig') {
                $base_key = 'orig:' . $base_token;
                $all_aliases = array_values(array_unique(array_merge($normal_aliases, $orig_aliases)));
                foreach ($all_aliases as $alias_token) {
                    if ($alias_token === '' || $alias_token === $base_token) {
                        continue;
                    }
                    $union($base_key, 'orig:' . $alias_token);
                }
            } else {
                if (!isset($orig_set[$base_token])) {
                    $base_key = $scope . ':' . $base_token;
                    foreach ($normal_aliases as $alias_token) {
                        if ($alias_token === '' || $alias_token === $base_token) {
                            continue;
                        }
                        $union($base_key, $scope . ':' . $alias_token);
                    }
                } else {
                    $base_key = 'orig:' . $base_token;
                    foreach ($orig_aliases as $orig_token) {
                        if ($orig_token === '' || $orig_token === $base_token) {
                            continue;
                        }
                        $union($base_key, 'orig:' . $orig_token);
                    }
                }
            }
        }
    }

    if (empty($parent)) {
        return [];
    }

    $components = [];
    foreach (array_keys($parent) as $member) {
        $root = $find($member);
        $components[$root][] = $member;
    }

    $groups = [];
    foreach ($components as $members) {
        if (count($members) < 2) {
            continue;
        }
        sort($members, SORT_STRING);
        foreach ($members as $member) {
            $groups[$member] = $members;
        }
    }

    ksort($groups, SORT_STRING);
    return $groups;
}

/**
 * 生キー配列を同義語マップで展開して返す
 *
 * @param string[] $keys
 * @param array<string, string[]> $alias_groups
 * @return string[]
 */
function koto_same_char_expand_keys_with_aliases(array $keys, array $alias_groups)
{
    $expanded = [];
    foreach ($keys as $key) {
        $key = (string) $key;
        if ($key === '') {
            continue;
        }
        $expanded[$key] = true;
        if (isset($alias_groups[$key]) && is_array($alias_groups[$key])) {
            foreach ($alias_groups[$key] as $alias_key) {
                $expanded[(string) $alias_key] = true;
            }
        }
    }

    $result = array_keys($expanded);
    sort($result, SORT_STRING);
    return $result;
}

// =================================================================
// 2. WordPress / DB 連携関数
// =================================================================

/**
 * 保護対象テンプレート記事ID一覧を取得する
 *
 * @return int[]
 */
function koto_same_char_get_protected_post_ids()
{
    if (function_exists('koto_mcp_template_post_ids')) {
        return array_values(array_unique(array_map('intval', (array) koto_mcp_template_post_ids())));
    }
    return [2947, 2023, 2637, 2638, 3845, 4603, 5294, 3683];
}

/**
 * 投稿が保護対象（テンプレートID・雛型/雛形タイトル）か判定する
 *
 * @param int|WP_Post|null $post
 * @return bool
 */
function koto_same_char_is_protected_post($post)
{
    if (function_exists('koto_mcp_is_protected_template_post')) {
        return (bool) koto_mcp_is_protected_template_post($post);
    }

    $id = 0;
    if (is_numeric($post)) {
        $id = (int) $post;
    } elseif ($post instanceof WP_Post || (is_object($post) && isset($post->ID))) {
        $id = (int) $post->ID;
    }
    if ($id > 0 && in_array($id, koto_same_char_get_protected_post_ids(), true)) {
        return true;
    }

    if (is_numeric($post) && function_exists('get_post')) {
        $post = get_post((int) $post);
    }
    if ($post instanceof WP_Post || (is_object($post) && isset($post->post_title))) {
        $title = (string) $post->post_title;
        if (mb_strpos($title, '雛型', 0, 'UTF-8') !== false || mb_strpos($title, '雛形', 0, 'UTF-8') !== false) {
            return true;
        }
    }

    return false;
}

/**
 * event タクソノミーのコラボ作品ツリーを1リクエスト内キャッシュ付きで取得する
 *
 * @param bool $force_refresh true の場合 DB から再読み込みする
 * @return array{root_id:int, term_to_work:array<int, int>}
 */
function koto_same_char_get_event_collab_tree($force_refresh = false)
{
    static $cache = null;
    if (!$force_refresh && is_array($cache)) {
        return $cache;
    }

    global $wpdb;
    $root_term = get_term_by('slug', KOTO_SAME_CHAR_COLLAB_ROOT_SLUG, 'event');
    if (!$root_term || is_wp_error($root_term)) {
        $cache = [
            'root_id'      => 0,
            'term_to_work' => [],
        ];
        return $cache;
    }

    $rows = $wpdb->get_results(
        "SELECT t.term_id, tt.parent
         FROM {$wpdb->terms} t
         INNER JOIN {$wpdb->term_taxonomy} tt ON t.term_id = tt.term_id
         WHERE tt.taxonomy = 'event'",
        ARRAY_A
    );

    $cache = koto_same_char_build_collab_tree_from_rows((int) $root_term->term_id, is_array($rows) ? $rows : []);
    return $cache;
}

/**
 * 投稿に紐づくコラボ作品ID配列を解決する
 *
 * @param int $post_id
 * @param array{root_id:int, term_to_work:array<int, int>}|null $tree
 * @return int[]
 */
function koto_same_char_resolve_post_work_ids($post_id, ?array $tree = null)
{
    $post_id = (int) $post_id;
    if ($post_id <= 0) {
        return [];
    }

    $tree = $tree ?? koto_same_char_get_event_collab_tree();
    if (empty($tree['root_id'])) {
        return [];
    }

    $term_ids = wp_get_object_terms($post_id, 'event', ['fields' => 'ids']);
    if (is_wp_error($term_ids) || !is_array($term_ids)) {
        $term_ids = [];
    }

    // ACF の save_terms 同期前の一瞬に備えたフォールバック
    if (empty($term_ids)) {
        $raw_event_meta = get_post_meta($post_id, 'event', true);
        if (is_array($raw_event_meta)) {
            $term_ids = array_map('intval', $raw_event_meta);
        } elseif (is_numeric($raw_event_meta)) {
            $term_ids = [(int) $raw_event_meta];
        }
    }

    return koto_same_char_resolve_work_ids_from_tree($term_ids, $tree);
}

/**
 * 同キャラ表示キャッシュの現在のバージョン番号を取得する
 *
 * @return int
 */
function koto_same_char_get_cache_version()
{
    $ver = (int) get_option(KOTO_SAME_CHAR_CACHE_VER_OPTION, 1);
    return max(1, $ver);
}

/**
 * 同キャラ表示キャッシュのバージョン番号を進めて O(1) で全無効化する
 *
 * @return int 新バージョン番号
 */
function koto_same_char_bump_cache_version()
{
    $next = koto_same_char_get_cache_version() + 1;
    update_option(KOTO_SAME_CHAR_CACHE_VER_OPTION, $next, true);
    return $next;
}

/**
 * リクエスト内静的キャッシュ用のエイリアスマップ保存・取得ヘルパー
 *
 * @param array<string, string[]>|null $set_value 値を上書きする場合に指定
 * @param bool $clear true の場合クリア
 * @return array<string, string[]>|null
 */
function koto_same_char_alias_static_cache($set_value = null, $clear = false)
{
    static $cache = null;
    if ($clear) {
        $cache = null;
        return null;
    }
    if (is_array($set_value)) {
        $cache = $set_value;
    }
    return $cache;
}

/**
 * 同義語グループ逆引きマップを取得する
 *
 * @param bool $force_refresh true の場合 option から再取得（または未生成なら再構築）
 * @return array<string, string[]>
 */
function koto_same_char_get_alias_map($force_refresh = false)
{
    if (!$force_refresh) {
        $cached = koto_same_char_alias_static_cache();
        if (is_array($cached)) {
            return $cached;
        }
    }

    $opt = get_option(KOTO_SAME_CHAR_ALIAS_OPTION, null);
    if (is_array($opt) && isset($opt['groups']) && is_array($opt['groups'])) {
        koto_same_char_alias_static_cache($opt['groups']);
        return $opt['groups'];
    }

    return koto_same_char_rebuild_alias_map();
}

/**
 * same_character_name が入力された全公開キャラから同義語マップを再構築して option に保存する
 *
 * @return array<string, string[]>
 */
function koto_same_char_rebuild_alias_map()
{
    global $wpdb;

    $protected_ids = koto_same_char_get_protected_post_ids();
    $like_hinagata_1 = '%' . $wpdb->esc_like('雛型') . '%';
    $like_hinagata_2 = '%' . $wpdb->esc_like('雛形') . '%';

    $exclude_sql = '';
    $params = [];
    if (!empty($protected_ids)) {
        $placeholders = implode(',', array_fill(0, count($protected_ids), '%d'));
        $exclude_sql = " AND p.ID NOT IN ({$placeholders})";
        $params = array_merge($params, $protected_ids);
    }
    $params[] = $like_hinagata_1;
    $params[] = $like_hinagata_2;

    $sql = $wpdb->prepare(
        "SELECT
            p.ID AS post_id,
            pm_ruby.meta_value AS name_ruby,
            pm_alias.meta_value AS same_character_name
         FROM {$wpdb->posts} p
         INNER JOIN {$wpdb->postmeta} pm_alias
           ON pm_alias.post_id = p.ID
           AND pm_alias.meta_key = 'same_character_name'
           AND TRIM(pm_alias.meta_value) != ''
         LEFT JOIN {$wpdb->postmeta} pm_ruby
           ON pm_ruby.post_id = p.ID
           AND pm_ruby.meta_key = 'name_ruby'
         WHERE p.post_type = 'character'
           AND p.post_status = 'publish'
           {$exclude_sql}
           AND p.post_title NOT LIKE %s
           AND p.post_title NOT LIKE %s",
        $params
    );

    $db_rows = $wpdb->get_results($sql, ARRAY_A);
    $groups = [];

    if (!empty($db_rows) && is_array($db_rows)) {
        $post_ids = [];
        $grouped_meta = [];
        foreach ($db_rows as $r) {
            $pid = (int) ($r['post_id'] ?? 0);
            if ($pid <= 0) {
                continue;
            }
            $post_ids[$pid] = true;
            if (!isset($grouped_meta[$pid])) {
                $grouped_meta[$pid] = [
                    'ruby'  => [],
                    'alias' => [],
                ];
            }
            if (isset($r['name_ruby']) && $r['name_ruby'] !== '') {
                $grouped_meta[$pid]['ruby'][] = (string) $r['name_ruby'];
            }
            if (isset($r['same_character_name']) && $r['same_character_name'] !== '') {
                $grouped_meta[$pid]['alias'][] = (string) $r['same_character_name'];
            }
        }

        $target_ids = array_keys($post_ids);
        $tree = koto_same_char_get_event_collab_tree();
        $post_event_terms = [];

        if (!empty($target_ids) && !empty($tree['root_id'])) {
            $chunks = array_chunk($target_ids, 500);
            foreach ($chunks as $chunk) {
                $id_placeholders = implode(',', array_fill(0, count($chunk), '%d'));
                $term_rows = $wpdb->get_results(
                    $wpdb->prepare(
                        "SELECT tr.object_id, tt.term_id
                         FROM {$wpdb->term_relationships} tr
                         INNER JOIN {$wpdb->term_taxonomy} tt
                           ON tr.term_taxonomy_id = tt.term_taxonomy_id
                         WHERE tt.taxonomy = 'event'
                           AND tr.object_id IN ({$id_placeholders})",
                        $chunk
                    ),
                    ARRAY_A
                );
                if (is_array($term_rows)) {
                    foreach ($term_rows as $tr) {
                        $oid = (int) $tr['object_id'];
                        $post_event_terms[$oid][] = (int) $tr['term_id'];
                    }
                }
            }
        }

        $union_rows = [];
        foreach ($grouped_meta as $pid => $meta) {
            $ruby_raw = implode('＆', array_values(array_unique($meta['ruby'])));
            $alias_raw = implode("\n", array_values(array_unique($meta['alias'])));

            $ruby_parts = koto_same_char_parse_name_ruby($ruby_raw);
            $alias_parts = koto_same_char_parse_same_character_name($alias_raw);
            $is_tag = koto_same_char_has_tag_separator($alias_raw);
            if ($is_tag || count($ruby_parts) !== 1 || empty($alias_parts)) {
                continue;
            }

            $tids = $post_event_terms[$pid] ?? [];
            if (empty($tids) && !empty($tree['root_id'])) {
                $raw_ev = get_post_meta($pid, 'event', true);
                if (is_array($raw_ev)) {
                    $tids = array_map('intval', $raw_ev);
                } elseif (is_numeric($raw_ev)) {
                    $tids = [(int) $raw_ev];
                }
            }

            $work_ids = koto_same_char_resolve_work_ids_from_tree($tids, $tree);
            $scopes = koto_same_char_scopes_from_work_ids($work_ids);

            $union_rows[] = [
                'ruby_parts'  => $ruby_parts,
                'alias_parts' => $alias_parts,
                'scopes'      => $scopes,
                'is_tag'      => $is_tag,
            ];
        }

        $groups = koto_same_char_build_alias_groups_from_rows($union_rows);
    }

    update_option(
        KOTO_SAME_CHAR_ALIAS_OPTION,
        [
            'groups'     => $groups,
            'updated_at' => time(),
        ],
        false
    );

    koto_same_char_alias_static_cache($groups);
    return $groups;
}

/**
 * 指定キーに紐づくキャラクター（および追加指定ID）の Transient キャッシュをピンポイント削除する
 *
 * @param string[] $keys
 * @param int[] $extra_post_ids
 * @return void
 */
function koto_same_char_invalidate_transients_for_keys(array $keys, array $extra_post_ids = [])
{
    global $wpdb;

    $ver = koto_same_char_get_cache_version();
    $post_ids = [];
    foreach ($extra_post_ids as $eid) {
        $eid = (int) $eid;
        if ($eid > 0) {
            $post_ids[$eid] = true;
        }
    }

    $keys = array_values(array_unique(array_filter(array_map('strval', $keys), static function ($k) {
        return $k !== '';
    })));

    if (!empty($keys)) {
        foreach (array_chunk($keys, 200) as $chunk) {
            $placeholders = implode(',', array_fill(0, count($chunk), '%s'));
            $params = array_merge([KOTO_SAME_CHAR_META_KEY], $chunk);
            $matched = $wpdb->get_col(
                $wpdb->prepare(
                    "SELECT DISTINCT post_id
                     FROM {$wpdb->postmeta}
                     WHERE meta_key = %s
                       AND meta_value IN ({$placeholders})",
                    $params
                )
            );
            if (is_array($matched)) {
                foreach ($matched as $mid) {
                    $mid = (int) $mid;
                    if ($mid > 0) {
                        $post_ids[$mid] = true;
                    }
                }
            }
        }
    }

    foreach (array_keys($post_ids) as $pid) {
        delete_transient('koto_same_chars_v' . $ver . '_' . $pid);
    }
}

/**
 * 1キャラクター分の _koto_same_char_key を同期し、関連する全キャラのキャッシュを無効化する
 *
 * @param int $post_id
 * @param bool $force_delete true の場合インデックスを削除（削除直前フック用）
 * @return void
 */
function koto_same_char_sync_post($post_id, $force_delete = false)
{
    $post_id = (int) $post_id;
    if ($post_id <= 0) {
        return;
    }
    if (wp_is_post_revision($post_id) || wp_is_post_autosave($post_id)) {
        return;
    }

    $post = get_post($post_id);
    if (!($post instanceof WP_Post) || $post->post_type !== 'character') {
        return;
    }

    $old_keys = get_post_meta($post_id, KOTO_SAME_CHAR_META_KEY, false);
    $old_keys = is_array($old_keys) ? array_values(array_unique(array_map('strval', $old_keys))) : [];
    sort($old_keys, SORT_STRING);

    $old_alias_map = koto_same_char_get_alias_map();
    $old_expanded = koto_same_char_expand_keys_with_aliases($old_keys, $old_alias_map);

    $is_indexable = !$force_delete
        && $post->post_status === 'publish'
        && !koto_same_char_is_protected_post($post);

    $new_keys = [];
    $has_alias_input = false;

    if ($is_indexable) {
        $ruby_raw = get_post_meta($post_id, 'name_ruby', true);
        $alias_raw = get_post_meta($post_id, 'same_character_name', true);
        $ruby_parts = koto_same_char_parse_name_ruby($ruby_raw);
        $alias_parts = koto_same_char_parse_same_character_name($alias_raw);
        $has_alias_input = !empty($alias_parts);

        $work_ids = koto_same_char_resolve_post_work_ids($post_id);
        $new_keys = koto_same_char_build_post_keys($ruby_parts, $alias_parts, $work_ids);
    }

    // キーに差分がある場合のみ postmeta を書き換える
    if ($old_keys !== $new_keys) {
        delete_post_meta($post_id, KOTO_SAME_CHAR_META_KEY);
        foreach ($new_keys as $k) {
            add_post_meta($post_id, KOTO_SAME_CHAR_META_KEY, $k, false);
        }
    }

    // 単体キャラの別名定義が関与する可能性があればエイリアスマップを再構築
    $touched_alias = $has_alias_input;
    if (!$touched_alias) {
        foreach ($old_keys as $ok) {
            if (isset($old_alias_map[$ok])) {
                $touched_alias = true;
                break;
            }
        }
    }

    $new_alias_map = $touched_alias ? koto_same_char_rebuild_alias_map() : $old_alias_map;
    $new_expanded = koto_same_char_expand_keys_with_aliases($new_keys, $new_alias_map);

    $affected_keys = array_merge($old_expanded, $new_expanded);

    // エイリアスマップ自体に変化があったキーも無効化対象に追加
    if ($touched_alias) {
        $all_alias_keys = array_unique(array_merge(array_keys($old_alias_map), array_keys($new_alias_map)));
        foreach ($all_alias_keys as $ak) {
            $old_members = $old_alias_map[$ak] ?? null;
            $new_members = $new_alias_map[$ak] ?? null;
            if ($old_members !== $new_members) {
                $affected_keys[] = $ak;
                if (is_array($old_members)) {
                    $affected_keys = array_merge($affected_keys, $old_members);
                }
                if (is_array($new_members)) {
                    $affected_keys = array_merge($affected_keys, $new_members);
                }
            }
        }
    }

    koto_same_char_invalidate_transients_for_keys($affected_keys, [$post_id]);
}

/**
 * 全公開キャラクターの同キャラ判定インデックスをチャンクSQL（500件単位）で再構築する
 *
 * @return array{
 *   success:bool,
 *   processed:int,
 *   keys_written:int,
 *   alias_keys:int,
 *   elapsed_sec:float,
 *   peak_memory:int,
 *   built_at:int,
 *   error?:string
 * }
 */
function koto_same_char_rebuild_all_index()
{
    $lock_key = 'koto_same_char_rebuild_lock';
    if (get_transient($lock_key)) {
        return [
            'success'      => false,
            'processed'    => 0,
            'keys_written' => 0,
            'alias_keys'   => 0,
            'elapsed_sec'  => 0.0,
            'peak_memory'  => memory_get_peak_usage(true),
            'built_at'     => 0,
            'error'        => '同キャラ判定インデックスの再構築がすでに実行中です。完了後に再度お試しください。',
        ];
    }

    set_transient($lock_key, 1, 5 * MINUTE_IN_SECONDS);
    $start_time = microtime(true);

    try {
        global $wpdb;

        $tree = koto_same_char_get_event_collab_tree(true);
        $protected_ids = koto_same_char_get_protected_post_ids();
        $protected_map = array_fill_keys($protected_ids, true);

        $chunk_size = 500;
        $last_id = 0;
        $processed = 0;
        $keys_written = 0;

        while (true) {
            $posts = $wpdb->get_results(
                $wpdb->prepare(
                    "SELECT ID, post_title
                     FROM {$wpdb->posts}
                     WHERE post_type = 'character'
                       AND post_status = 'publish'
                       AND ID > %d
                     ORDER BY ID ASC
                     LIMIT %d",
                    $last_id,
                    $chunk_size
                ),
                ARRAY_A
            );

            if (empty($posts) || !is_array($posts)) {
                break;
            }

            $chunk_ids = [];
            $indexable_ids = [];

            foreach ($posts as $p) {
                $pid = (int) ($p['ID'] ?? 0);
                if ($pid <= 0) {
                    continue;
                }
                $last_id = $pid;
                $chunk_ids[] = $pid;

                $title = (string) ($p['post_title'] ?? '');
                $is_protected = isset($protected_map[$pid])
                    || mb_strpos($title, '雛型', 0, 'UTF-8') !== false
                    || mb_strpos($title, '雛形', 0, 'UTF-8') !== false;

                if (!$is_protected) {
                    $indexable_ids[] = $pid;
                }
            }

            if (!empty($chunk_ids)) {
                $del_placeholders = implode(',', array_fill(0, count($chunk_ids), '%d'));
                $del_params = array_merge([KOTO_SAME_CHAR_META_KEY], $chunk_ids);
                $wpdb->query(
                    $wpdb->prepare(
                        "DELETE FROM {$wpdb->postmeta}
                         WHERE meta_key = %s
                           AND post_id IN ({$del_placeholders})",
                        $del_params
                    )
                );
            }

            if (!empty($indexable_ids)) {
                $id_placeholders = implode(',', array_fill(0, count($indexable_ids), '%d'));

                // 1クエリでチャンク全件の name_ruby / same_character_name を取得
                $meta_rows = $wpdb->get_results(
                    $wpdb->prepare(
                        "SELECT post_id, meta_key, meta_value
                         FROM {$wpdb->postmeta}
                         WHERE post_id IN ({$id_placeholders})
                           AND meta_key IN ('name_ruby', 'same_character_name')",
                        $indexable_ids
                    ),
                    ARRAY_A
                );

                $meta_by_post = [];
                if (is_array($meta_rows)) {
                    foreach ($meta_rows as $mr) {
                        $pid = (int) $mr['post_id'];
                        $mk = (string) $mr['meta_key'];
                        $mv = (string) $mr['meta_value'];
                        if (!isset($meta_by_post[$pid][$mk])) {
                            $meta_by_post[$pid][$mk] = $mv;
                        }
                    }
                }

                // 1クエリでチャンク全件の event タクソノミー term_id を取得
                $terms_by_post = [];
                if (!empty($tree['root_id'])) {
                    $term_rows = $wpdb->get_results(
                        $wpdb->prepare(
                            "SELECT tr.object_id, tt.term_id
                             FROM {$wpdb->term_relationships} tr
                             INNER JOIN {$wpdb->term_taxonomy} tt
                               ON tr.term_taxonomy_id = tt.term_taxonomy_id
                             WHERE tt.taxonomy = 'event'
                               AND tr.object_id IN ({$id_placeholders})",
                            $indexable_ids
                        ),
                        ARRAY_A
                    );
                    if (is_array($term_rows)) {
                        foreach ($term_rows as $tr) {
                            $oid = (int) $tr['object_id'];
                            $terms_by_post[$oid][] = (int) $tr['term_id'];
                        }
                    }

                    // event ターム未付与のIDのみ生 postmeta 'event' をフォールバック参照
                    $missing_event_ids = [];
                    foreach ($indexable_ids as $iid) {
                        if (empty($terms_by_post[$iid])) {
                            $missing_event_ids[] = $iid;
                        }
                    }
                    if (!empty($missing_event_ids)) {
                        $miss_placeholders = implode(',', array_fill(0, count($missing_event_ids), '%d'));
                        $ev_meta_rows = $wpdb->get_results(
                            $wpdb->prepare(
                                "SELECT post_id, meta_value
                                 FROM {$wpdb->postmeta}
                                 WHERE post_id IN ({$miss_placeholders})
                                   AND meta_key = 'event'",
                                $missing_event_ids
                            ),
                            ARRAY_A
                        );
                        if (is_array($ev_meta_rows)) {
                            foreach ($ev_meta_rows as $emr) {
                                $oid = (int) $emr['post_id'];
                                $val = maybe_unserialize($emr['meta_value']);
                                if (is_array($val)) {
                                    $terms_by_post[$oid] = array_map('intval', $val);
                                } elseif (is_numeric($val)) {
                                    $terms_by_post[$oid] = [(int) $val];
                                }
                            }
                        }
                    }
                }

                // マルチロー INSERT 用に行を組み立て
                $insert_rows = [];
                foreach ($indexable_ids as $pid) {
                    $ruby_parts = koto_same_char_parse_name_ruby($meta_by_post[$pid]['name_ruby'] ?? '');
                    $alias_parts = koto_same_char_parse_same_character_name($meta_by_post[$pid]['same_character_name'] ?? '');
                    $work_ids = koto_same_char_resolve_work_ids_from_tree($terms_by_post[$pid] ?? [], $tree);
                    $keys = koto_same_char_build_post_keys($ruby_parts, $alias_parts, $work_ids);

                    foreach ($keys as $k) {
                        $insert_rows[] = [$pid, KOTO_SAME_CHAR_META_KEY, $k];
                    }
                    $processed++;
                }

                if (!empty($insert_rows)) {
                    foreach (array_chunk($insert_rows, 1000) as $batch) {
                        $value_clauses = [];
                        $value_params = [];
                        foreach ($batch as $row) {
                            $value_clauses[] = '(%d, %s, %s)';
                            $value_params[] = $row[0];
                            $value_params[] = $row[1];
                            $value_params[] = $row[2];
                        }
                        $wpdb->query(
                            $wpdb->prepare(
                                "INSERT INTO {$wpdb->postmeta} (post_id, meta_key, meta_value) VALUES " . implode(', ', $value_clauses),
                                $value_params
                            )
                        );
                        $keys_written += count($batch);
                    }
                }
            }

            if (function_exists('wp_cache_flush_runtime')) {
                wp_cache_flush_runtime();
            }

            if (count($posts) < $chunk_size) {
                break;
            }
        }

        // 非公開・ゴミ箱・削除済み・保護対象に残存する古いキーを1SQLでクリーンアップ
        $like_hinagata_1 = '%' . $wpdb->esc_like('雛型') . '%';
        $like_hinagata_2 = '%' . $wpdb->esc_like('雛形') . '%';
        $cleanup_params = [KOTO_SAME_CHAR_META_KEY];
        $protected_sql = '';
        if (!empty($protected_ids)) {
            $p_placeholders = implode(',', array_fill(0, count($protected_ids), '%d'));
            $protected_sql = " OR p.ID IN ({$p_placeholders})";
            $cleanup_params = array_merge($cleanup_params, $protected_ids);
        }
        $cleanup_params[] = $like_hinagata_1;
        $cleanup_params[] = $like_hinagata_2;

        $wpdb->query(
            $wpdb->prepare(
                "DELETE pm
                 FROM {$wpdb->postmeta} pm
                 LEFT JOIN {$wpdb->posts} p ON p.ID = pm.post_id
                 WHERE pm.meta_key = %s
                   AND (
                       p.ID IS NULL
                       OR p.post_type != 'character'
                       OR p.post_status != 'publish'
                       {$protected_sql}
                       OR p.post_title LIKE %s
                       OR p.post_title LIKE %s
                   )",
                $cleanup_params
            )
        );

        $alias_groups = koto_same_char_rebuild_alias_map();
        koto_same_char_bump_cache_version();

        $stats = [
            'success'      => true,
            'processed'    => $processed,
            'keys_written' => $keys_written,
            'alias_keys'   => count($alias_groups),
            'elapsed_sec'  => round(microtime(true) - $start_time, 3),
            'peak_memory'  => memory_get_peak_usage(true),
            'built_at'     => time(),
        ];

        update_option(KOTO_SAME_CHAR_INDEX_STATS_OPTION, $stats, false);
        return $stats;
    } catch (Throwable $e) {
        return [
            'success'      => false,
            'processed'    => 0,
            'keys_written' => 0,
            'alias_keys'   => 0,
            'elapsed_sec'  => round(microtime(true) - $start_time, 3),
            'peak_memory'  => memory_get_peak_usage(true),
            'built_at'     => 0,
            'error'        => $e->getMessage(),
        ];
    } finally {
        delete_transient($lock_key);
    }
}

/**
 * 指定キャラクターの同キャラクター投稿ID一覧を取得する（高速キャッシュ＋IN完全一致SQL1発）
 *
 * @param int $post_id
 * @param int $limit 最大件数（デフォルト 15）
 * @param array|null $all_fields single-character.php で取得済みの ACF 配列（フォールバック用）
 * @return int[]
 */
function koto_get_same_character_ids($post_id, $limit = 15, $all_fields = null)
{
    $post_id = (int) $post_id;
    $limit = max(1, (int) $limit);
    if ($post_id <= 0) {
        return [];
    }

    $ver = koto_same_char_get_cache_version();
    $cache_key = 'koto_same_chars_v' . $ver . '_' . $post_id;
    $cached = get_transient($cache_key);
    if (is_array($cached)) {
        return array_slice(array_map('intval', $cached), 0, $limit);
    }

    // 初回未構築状態の安全フォールバック（ロック付き1回だけ構築）
    if (empty(get_option(KOTO_SAME_CHAR_INDEX_STATS_OPTION)) && !get_transient('koto_same_char_rebuild_lock')) {
        koto_same_char_rebuild_all_index();
        $ver = koto_same_char_get_cache_version();
        $cache_key = 'koto_same_chars_v' . $ver . '_' . $post_id;
    }

    $raw_keys = get_post_meta($post_id, KOTO_SAME_CHAR_META_KEY, false);
    $raw_keys = is_array($raw_keys) ? array_values(array_unique(array_map('strval', $raw_keys))) : [];

    // 個別記事が未インデックスだった場合はオンザフライでキーを算出
    if (empty($raw_keys)) {
        $ruby_raw = (is_array($all_fields) && array_key_exists('name_ruby', $all_fields))
            ? $all_fields['name_ruby']
            : get_post_meta($post_id, 'name_ruby', true);
        $alias_raw = (is_array($all_fields) && array_key_exists('same_character_name', $all_fields))
            ? $all_fields['same_character_name']
            : get_post_meta($post_id, 'same_character_name', true);

        $ruby_parts = koto_same_char_parse_name_ruby($ruby_raw);
        $alias_parts = koto_same_char_parse_same_character_name($alias_raw);
        $work_ids = koto_same_char_resolve_post_work_ids($post_id);
        $raw_keys = koto_same_char_build_post_keys($ruby_parts, $alias_parts, $work_ids);
    }

    if (empty($raw_keys)) {
        set_transient($cache_key, [], DAY_IN_SECONDS);
        return [];
    }

    $alias_map = koto_same_char_get_alias_map();
    $lookup_keys = koto_same_char_expand_keys_with_aliases($raw_keys, $alias_map);
    if (empty($lookup_keys)) {
        set_transient($cache_key, [], DAY_IN_SECONDS);
        return [];
    }

    global $wpdb;

    $exclude_ids = koto_same_char_get_protected_post_ids();
    $exclude_ids[] = $post_id;
    $exclude_ids = array_values(array_unique(array_map('intval', $exclude_ids)));

    $key_placeholders = implode(',', array_fill(0, count($lookup_keys), '%s'));
    $exclude_placeholders = implode(',', array_fill(0, count($exclude_ids), '%d'));
    $like_hinagata_1 = '%' . $wpdb->esc_like('雛型') . '%';
    $like_hinagata_2 = '%' . $wpdb->esc_like('雛形') . '%';

    $params = array_merge(
        [KOTO_SAME_CHAR_META_KEY],
        $lookup_keys,
        $exclude_ids,
        [$like_hinagata_1, $like_hinagata_2, $limit]
    );

    $sql = $wpdb->prepare(
        "SELECT p.ID
         FROM {$wpdb->posts} p
         INNER JOIN (
             SELECT DISTINCT post_id
             FROM {$wpdb->postmeta}
             WHERE meta_key = %s
               AND meta_value IN ({$key_placeholders})
         ) matched ON matched.post_id = p.ID
         LEFT JOIN {$wpdb->postmeta} pm_date
           ON pm_date.post_id = p.ID AND pm_date.meta_key = 'impl_date'
         WHERE p.post_type = 'character'
           AND p.post_status = 'publish'
           AND p.ID NOT IN ({$exclude_placeholders})
           AND p.post_title NOT LIKE %s
           AND p.post_title NOT LIKE %s
         GROUP BY p.ID
         ORDER BY MIN(COALESCE(NULLIF(pm_date.meta_value, ''), '9999-12-31')) ASC, p.ID ASC
         LIMIT %d",
        $params
    );

    $ids = $wpdb->get_col($sql);
    $ids = is_array($ids) ? array_values(array_map('intval', $ids)) : [];

    // 既定の15件以上を取得した場合のみキャッシュ（小さいlimit要求でキャッシュを欠けさせない）
    if ($limit >= 15) {
        set_transient($cache_key, $ids, DAY_IN_SECONDS);
    }

    return $ids;
}

// =================================================================
// 3. 自動同期・キャッシュ無効化フック
// =================================================================
if (function_exists('add_action')) {
    add_action('save_post_character', static function ($post_id) {
        koto_same_char_sync_post((int) $post_id);
    }, 30, 1);

    add_action('transition_post_status', static function ($new_status, $old_status, $post) {
        if (!($post instanceof WP_Post) || $post->post_type !== 'character') {
            return;
        }
        if ($new_status === 'publish' || $old_status === 'publish') {
            koto_same_char_sync_post((int) $post->ID);
        }
    }, 20, 3);

    add_action('before_delete_post', static function ($post_id) {
        if (get_post_type($post_id) !== 'character') {
            return;
        }
        koto_same_char_sync_post((int) $post_id, true);
    }, 10, 1);

    add_action('set_object_terms', static function ($object_id, $terms, $tt_ids, $taxonomy, $append, $old_tt_ids) {
        if ($taxonomy !== 'event') {
            return;
        }
        if (get_post_type($object_id) !== 'character') {
            return;
        }
        koto_same_char_sync_post((int) $object_id);
    }, 20, 6);

    add_action('created_term', static function ($term_id, $tt_id, $taxonomy) {
        if ($taxonomy === 'event') {
            koto_same_char_get_event_collab_tree(true);
        }
    }, 20, 3);

    add_action('edited_term', static function ($term_id, $tt_id, $taxonomy) {
        if ($taxonomy === 'event') {
            koto_same_char_get_event_collab_tree(true);
            koto_same_char_bump_cache_version();
        }
    }, 20, 3);

    add_action('delete_term', static function ($term_id, $tt_id, $taxonomy) {
        if ($taxonomy === 'event') {
            koto_same_char_get_event_collab_tree(true);
            koto_same_char_bump_cache_version();
        }
    }, 20, 3);
}
