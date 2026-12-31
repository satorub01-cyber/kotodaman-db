<?php
/**
 * コトダマンDB MCP 関連キャラ機能（same_character / すごわざトークン / モードシフト・変身）統合テスト
 *
 * 実行方法:
 *   php lib/mcp/tests/test-mcp-relations.php
 */

if (php_sapi_name() !== 'cli') {
    exit("CLI only.\n");
}

$wp_load = '/var/www/html/wp-load.php';
if (!file_exists($wp_load)) {
    $wp_load = dirname(__DIR__, 6) . '/wp-load.php';
}
require_once $wp_load;
require_once ABSPATH . 'wp-admin/includes/user.php';

$pass_count = 0;
$fail_count = 0;

function koto_rel_assert($condition, $label)
{
    global $pass_count, $fail_count;
    if ($condition) {
        $pass_count++;
        echo "  [PASS] {$label}\n";
    } else {
        $fail_count++;
        echo "  [FAIL] {$label}\n";
    }
}

$cleanup_users = [];
$cleanup_posts = [];
$cleanup_clients = [];

register_shutdown_function(function () use (&$cleanup_users, &$cleanup_posts, &$cleanup_clients) {
    wp_set_current_user(0);
    unset($_SERVER['HTTP_AUTHORIZATION']);
    foreach ($cleanup_posts as $pid) {
        wp_delete_post((int) $pid, true);
    }
    foreach ($cleanup_clients as $cid) {
        koto_mcp_delete_static_oauth_client($cid);
        koto_mcp_storage_delete('koto_mcp_client_' . $cid);
        delete_transient('koto_mcp_client_' . $cid);
    }
    foreach ($cleanup_users as $uid) {
        koto_mcp_revoke_user_tokens((int) $uid);
        wp_delete_user((int) $uid);
    }
});

$suffix = substr(bin2hex(random_bytes(4)), 0, 8);
$user_id = wp_insert_user([
    'user_login' => 'koto_rel_tester_' . $suffix,
    'user_pass'  => wp_generate_password(20),
    'user_email' => 'koto_rel_tester_' . $suffix . '@example.test',
    'role'       => 'subscriber',
]);
if (is_wp_error($user_id)) {
    exit("テストユーザー作成失敗\n");
}
$cleanup_users[] = $user_id;
update_user_meta($user_id, '_koto_mcp_approved', '1');

$client = koto_mcp_create_static_oauth_client(
    'Relations Test Client ' . $suffix,
    ['https://example.com/callback'],
    true,
    'validate preview create'
);
$cid = (string) ($client['client_id'] ?? '');
$cleanup_clients[] = $cid;

$tok_res = koto_mcp_issue_token($user_id, 'validate preview create', $cid, null, koto_mcp_server_url());
$token = ($tok_res instanceof WP_REST_Response) ? (string) ($tok_res->get_data()['access_token'] ?? '') : '';
$_SERVER['HTTP_AUTHORIZATION'] = 'Bearer ' . $token;

$mk_req = static function () use ($token) {
    $r = new WP_REST_Request('POST', '/kotodaman/v1/mcp');
    $r->set_header('Authorization', 'Bearer ' . $token);
    return $r;
};

echo "========================================================\n";
echo "MCP same_character / トークン / モードシフト・変身 統合テスト\n";
echo "========================================================\n\n";

// ------------------------------------------------------------
// シナリオ 1: A・B・C の作成と create_draft 時の "self" 解決
// ------------------------------------------------------------
echo "=== シナリオ 1: A・B・C 作成 & create_draft same_character \"self\" 解決 ===\n";

$base_fields = [
    'name_ruby' => 'てすとえー',
    'attribute' => '火',
    'species'   => '神',
    'rarity'    => 'なし',
];

$prev_a = koto_mcp_call_tool('preview_draft', [
    'character_name' => 'MCPテスト形態A_' . $suffix,
    'basic_fields'   => $base_fields,
], $mk_req());
koto_rel_assert(!is_wp_error($prev_a) && !empty($prev_a['preview_hash']), 'キャラAの preview_draft が成功する');

$create_a = koto_mcp_call_tool('create_draft', [
    'preview_hash'    => $prev_a['preview_hash'],
    'idempotency_key' => 'rel-a-' . $suffix,
], $mk_req());
$id_a = is_array($create_a) ? (int) ($create_a['post_id'] ?? 0) : 0;
if ($id_a > 0) $cleanup_posts[] = $id_a;
koto_rel_assert($id_a > 0, 'キャラAの下書きが作成される (ID: ' . $id_a . ')');

// キャラBを same_character: [A_id, "self"] で作成
$prev_b = koto_mcp_call_tool('preview_draft', [
    'character_name' => 'MCPテスト形態B_' . $suffix,
    'basic_fields'   => array_merge($base_fields, [
        'name_ruby'      => 'てすとびー',
        'same_character' => [$id_a, 'self'],
    ]),
], $mk_req());
koto_rel_assert(!is_wp_error($prev_b) && !empty($prev_b['preview_hash']), 'キャラBの same_character: [A, "self"] の preview_draft が成功する');
koto_rel_assert(!empty($prev_b['warnings']), 'キャラAの same_character 未設定リマインド警告が出る');

$create_b = koto_mcp_call_tool('create_draft', [
    'preview_hash'    => $prev_b['preview_hash'],
    'idempotency_key' => 'rel-b-' . $suffix,
], $mk_req());
$id_b = is_array($create_b) ? (int) ($create_b['post_id'] ?? 0) : 0;
if ($id_b > 0) $cleanup_posts[] = $id_b;
koto_rel_assert($id_b > 0, 'キャラBの下書きが作成される (ID: ' . $id_b . ')');

$draft_b_init = koto_mcp_call_tool('get_draft', ['post_id' => $id_b], $mk_req());
koto_rel_assert(($draft_b_init['basic_fields']['same_character'] ?? []) === [$id_a, $id_b], 'キャラB作成時に "self" が自身のIDへ置換され [A, B] 順で保存される');

$draft_a_untouched = koto_mcp_call_tool('get_draft', ['post_id' => $id_a], $mk_req());
koto_rel_assert(($draft_a_untouched['basic_fields']['same_character'] ?? null) === [], 'キャラB保存時にキャラAの same_character は自動書き換えされない');

// トークンCを作成
$prev_c = koto_mcp_call_tool('preview_draft', [
    'character_name' => 'MCPテストトークンC_' . $suffix,
    'basic_fields'   => array_merge($base_fields, [
        'name_ruby'      => 'てすとしー',
        'no_lv120_flag'  => true,
    ]),
], $mk_req());
$create_c = koto_mcp_call_tool('create_draft', [
    'preview_hash'    => $prev_c['preview_hash'],
    'idempotency_key' => 'rel-c-' . $suffix,
], $mk_req());
$id_c = is_array($create_c) ? (int) ($create_c['post_id'] ?? 0) : 0;
if ($id_c > 0) $cleanup_posts[] = $id_c;
koto_rel_assert($id_c > 0, 'トークンCの下書きが作成される (ID: ' . $id_c . ')');

// ------------------------------------------------------------
// シナリオ 2: A・B・C の相互紐付け（テキスト記法・構造化入力・祝福・EX祝福）
// ------------------------------------------------------------
echo "\n=== シナリオ 2: すごわざトークン・モードシフト・変身・same_character 更新 ===\n";

// Aを更新（テキスト記法でトークンC生成＋Bへモードシフト＋same_character [A, B, C]）
$prev_a2 = koto_mcp_call_tool('preview_draft', [
    'post_id'          => $id_a,
    'replace_existing' => true,
    'basic_fields'     => [
        'same_character' => [$id_a, $id_b, $id_c],
    ],
    'auto_input'       => [
        'auto_input_sugowaza' => sprintf('敵単体に超絶強力な火属性攻撃+トークンコトダマン「MCPテストトークンC_%s」[%d]を生成し、ドロー候補に加わる', $suffix, $id_c),
        'auto_input_trait2'   => sprintf('詳細画面で「MCPテスト形態B_%s」[%d]に切り替えてデッキに編成できる', $suffix, $id_b),
    ],
], $mk_req());
koto_rel_assert(!is_wp_error($prev_a2) && !empty($prev_a2['preview_hash']), 'キャラAのテキスト記法（トークン＋モードシフト＋same_character）の preview_draft が成功する');
$has_mismatch_warn = false;
foreach (($prev_a2['warnings'] ?? []) as $w) {
    if (strpos($w, '順序・構成の不一致') !== false) {
        $has_mismatch_warn = true;
    }
}
koto_rel_assert($has_mismatch_warn, 'キャラBの same_character ([A, B]) との不一致が警告出力される');

$upd_a2 = koto_mcp_call_tool('update_draft', [
    'post_id'         => $id_a,
    'preview_hash'    => $prev_a2['preview_hash'],
    'idempotency_key' => 'rel-a-upd1-' . $suffix,
], $mk_req());
koto_rel_assert(!is_wp_error($upd_a2) && (int) ($upd_a2['post_id'] ?? 0) === $id_a, 'キャラAの update_draft（テキスト記法）が成功する');

$draft_a2 = koto_mcp_call_tool('get_draft', ['post_id' => $id_a], $mk_req());
koto_rel_assert(($draft_a2['basic_fields']['same_character'] ?? []) === [$id_a, $id_b, $id_c], 'キャラAの same_character が [A, B, C] 順で保存される');
koto_rel_assert(($draft_a2['computed']['sugowaza_tokens'][0]['related_token'] ?? []) === [$id_c], 'キャラAのすごわざトークン生成に C の投稿ID が保存され get_draft で取得できる');
koto_rel_assert(
    ($draft_a2['computed']['trait_mode_shifts'][0]['slot'] ?? '') === 'trait2'
    && ($draft_a2['computed']['trait_mode_shifts'][0]['relation_ship'] ?? '') === 'mode_shift'
    && ($draft_a2['computed']['trait_mode_shifts'][0]['related_form'] ?? []) === [$id_b],
    'キャラAのとくせい2モードシフトに B の投稿ID が保存され get_draft で取得できる'
);

// Aを構造化入力で上書き（シフト2グループにトークン＋とくせい1に変身前）
$prev_a3 = koto_mcp_call_tool('preview_draft', [
    'post_id'          => $id_a,
    'replace_existing' => true,
    'auto_input'       => [
        'auto_input_sugowaza' => [
            'text'   => '自身の文字に応じて効果が変化する①「あ」の時、敵単体に爆絶強力な火属性攻撃②「い」の時、敵単体に爆絶強力な火属性攻撃',
            'tokens' => [
                ['related_token' => [$id_c], 'group_index' => 0],
                ['related_token' => [$id_c], 'group_index' => 1],
            ],
        ],
        'auto_input_trait1' => [
            'text'       => 'チェンジマスの効果を受けない',
            'mode_shift' => [
                'relation_ship' => 'before_transform',
                'related_form'  => [$id_b],
            ],
        ],
    ],
], $mk_req());
koto_rel_assert(!is_wp_error($prev_a3) && !empty($prev_a3['preview_hash']), 'キャラAの構造化入力（シフトトークン＋変身前）の preview_draft が成功する');
$upd_a3 = koto_mcp_call_tool('update_draft', [
    'post_id'         => $id_a,
    'preview_hash'    => $prev_a3['preview_hash'],
    'idempotency_key' => 'rel-a-upd2-' . $suffix,
], $mk_req());
koto_rel_assert(!is_wp_error($upd_a3), 'キャラAの update_draft（構造化入力）が成功する');

$draft_a3 = koto_mcp_call_tool('get_draft', ['post_id' => $id_a], $mk_req());
koto_rel_assert(
    count($draft_a3['computed']['sugowaza_tokens'] ?? []) === 2
    && ($draft_a3['computed']['sugowaza_tokens'][0]['group_index'] ?? -1) === 0
    && ($draft_a3['computed']['sugowaza_tokens'][1]['group_index'] ?? -1) === 1,
    '構造化入力でシフト各グループ(0, 1)へトークンCが保存される'
);
$found_t1_before = false;
foreach (($draft_a3['computed']['trait_mode_shifts'] ?? []) as $tms) {
    if (($tms['slot'] ?? '') === 'trait1' && ($tms['relation_ship'] ?? '') === 'before_transform' && ($tms['related_form'] ?? []) === [$id_b]) {
        $found_t1_before = true;
    }
}
koto_rel_assert($found_t1_before, '構造化入力でとくせい1に before_transform (related_form=[B]) が保存される');

// Bを更新（変身後＋祝福の絵違いモードシフト＋EX祝福のモードシフト＋same_character [A, B, C]）
$prev_b2 = koto_mcp_call_tool('preview_draft', [
    'post_id'          => $id_b,
    'replace_existing' => true,
    'basic_fields'     => [
        'same_character' => [$id_a, 'self', $id_c],
    ],
    'auto_input'       => [
        'auto_input_trait2'      => [
            'mode_shift' => [
                'relation_ship' => 'after_transform',
                'related_form'  => [$id_a],
            ],
        ],
        'auto_input_blessing'    => [
            'items' => [
                ['type' => 'token', 'token' => 'hp_up'],
                ['type' => 'mode_shift', 'point' => 20, 'relation_ship' => 'another_image', 'related_form' => ['self']],
            ],
        ],
        'auto_input_ex_blessing' => [
            'items' => [
                ['type' => 'mode_shift', 'point' => 20, 'relation_ship' => 'mode_shift', 'related_form' => [$id_a]],
            ],
        ],
    ],
], $mk_req());
koto_rel_assert(!is_wp_error($prev_b2) && !empty($prev_b2['preview_hash']), 'キャラB（変身後＋祝福絵違い＋EX祝福モードシフト＋same_character）の preview_draft が成功する');
$upd_b2 = koto_mcp_call_tool('update_draft', [
    'post_id'         => $id_b,
    'preview_hash'    => $prev_b2['preview_hash'],
    'idempotency_key' => 'rel-b-upd1-' . $suffix,
], $mk_req());
koto_rel_assert(!is_wp_error($upd_b2), 'キャラBの update_draft が成功する');

$draft_b2 = koto_mcp_call_tool('get_draft', ['post_id' => $id_b], $mk_req());
koto_rel_assert(($draft_b2['basic_fields']['same_character'] ?? []) === [$id_a, $id_b, $id_c], 'キャラBの same_character が [A, B, C] 順で保存される');
koto_rel_assert(
    ($draft_b2['computed']['trait_mode_shifts'][0]['relation_ship'] ?? '') === 'after_transform'
    && ($draft_b2['computed']['trait_mode_shifts'][0]['related_form'] ?? []) === [$id_a],
    'キャラBのとくせい2に after_transform (related_form=[A]) が保存される'
);
koto_rel_assert(
    ($draft_b2['blessing'][1]['type'] ?? '') === 'mode_shift'
    && ($draft_b2['blessing'][1]['relation_ship'] ?? '') === 'another_image'
    && ($draft_b2['blessing'][1]['related_form'] ?? []) === [$id_b],
    'キャラBの祝福に絵違いモードシフト (another_image, related_form=[B]) が保存され get_draft で抽出される'
);
koto_rel_assert(
    ($draft_b2['ex_blessing'][0]['type'] ?? '') === 'mode_shift'
    && ($draft_b2['ex_blessing'][0]['relation_ship'] ?? '') === 'mode_shift'
    && ($draft_b2['ex_blessing'][0]['related_form'] ?? []) === [$id_a],
    'キャラBのEX祝福にモードシフト (mode_shift, related_form=[A]) が保存され get_draft で抽出される'
);

// Cにも [A, B, C] を設定後、全員一致で警告ゼロを確認
$prev_c2 = koto_mcp_call_tool('preview_draft', [
    'post_id'      => $id_c,
    'basic_fields' => [
        'same_character' => [$id_a, $id_b, $id_c],
    ],
], $mk_req());
koto_rel_assert(!is_wp_error($prev_c2) && empty($prev_c2['warnings']), 'A・Bと同じ順番 [A, B, C] をCに指定すると順序不一致・未設定警告が出ない');
$upd_c2 = koto_mcp_call_tool('update_draft', [
    'post_id'         => $id_c,
    'preview_hash'    => $prev_c2['preview_hash'],
    'idempotency_key' => 'rel-c-upd1-' . $suffix,
], $mk_req());
koto_rel_assert(!is_wp_error($upd_c2), 'キャラCの update_draft が成功する');

// ------------------------------------------------------------
// シナリオ 3: バリデーション異常系・スキーマ確認
// ------------------------------------------------------------
echo "\n=== シナリオ 3: 異常系バリデーション & スキーマ確認 ===\n";

// 3-1. create_draft で "self" なしの same_character はエラー
$err_no_self_create = koto_mcp_call_tool('validate', [
    'character_name' => 'エラーテスト_' . $suffix,
    'basic_fields'   => array_merge($base_fields, [
        'same_character' => [$id_a, $id_b],
    ]),
], $mk_req());
koto_rel_assert(
    is_wp_error($err_no_self_create)
    && ($err_no_self_create->get_error_data()['invalid_fields'][0]['reason'] ?? '') === 'self_not_included',
    'create_draft 時に "self" を含まない same_character が self_not_included で拒否される'
);

// 3-2. update_draft で自身のIDを含まない same_character はエラー
$err_no_self_update = koto_mcp_call_tool('validate', [
    'post_id'      => $id_a,
    'basic_fields' => [
        'same_character' => [$id_b, $id_c],
    ],
], $mk_req());
koto_rel_assert(
    is_wp_error($err_no_self_update)
    && ($err_no_self_update->get_error_data()['invalid_fields'][0]['reason'] ?? '') === 'self_not_included',
    'update_draft 時に自身の post_id を含まない same_character が self_not_included で拒否される'
);

// 3-3. 存在しない投稿IDは unknown_character
$err_unknown = koto_mcp_call_tool('validate', [
    'post_id'      => $id_a,
    'basic_fields' => [
        'same_character' => [$id_a, 999999999],
    ],
], $mk_req());
koto_rel_assert(
    is_wp_error($err_unknown)
    && ($err_unknown->get_error_data()['invalid_fields'][0]['reason'] ?? '') === 'unknown_character',
    '存在しない投稿IDを含む same_character が unknown_character で拒否される'
);

// 3-4. 保護記事ID (3683) は protected_template
$err_protected = koto_mcp_call_tool('validate', [
    'post_id'      => $id_a,
    'basic_fields' => [
        'same_character' => [$id_a, 3683],
    ],
], $mk_req());
koto_rel_assert(
    is_wp_error($err_protected)
    && ($err_protected->get_error_data()['invalid_fields'][0]['reason'] ?? '') === 'protected_template',
    '保護記事ID (3683) を含む same_character が protected_template で拒否される'
);

// 3-5. とくせい1で another_image は拒否
$err_trait_another = koto_mcp_call_tool('validate', [
    'post_id'    => $id_a,
    'auto_input' => [
        'auto_input_trait1' => [
            'mode_shift' => [
                'relation_ship' => 'another_image',
                'related_form'  => [$id_a],
            ],
        ],
    ],
], $mk_req());
koto_rel_assert(
    is_wp_error($err_trait_another)
    && ($err_trait_another->get_error_data()['invalid_fields'][0]['reason'] ?? '') === 'invalid_choice',
    'とくせい1で another_image を指定すると invalid_choice で拒否される'
);

// 3-6. すごわざトークンに存在しない明示IDを指定すると拒否
$err_bad_token = koto_mcp_call_tool('validate', [
    'post_id'    => $id_a,
    'auto_input' => [
        'auto_input_sugowaza' => '敵単体に超絶強力な火属性攻撃+トークンコトダマン「ダミー」[999999999]を生成し、ドロー候補に加わる',
    ],
], $mk_req());
koto_rel_assert(
    is_wp_error($err_bad_token)
    && ($err_bad_token->get_error_data()['invalid_fields'][0]['reason'] ?? '') === 'unknown_character',
    'すごわざトークンに存在しない明示IDを指定すると unknown_character で拒否される'
);

// 3-7. キャラ名自動解決（一意一致）がテキスト記法で動作する
$name_resolve = koto_mcp_call_tool('validate', [
    'post_id'    => $id_a,
    'test_mode'  => true,
    'auto_input' => [
        'auto_input_sugowaza' => sprintf('敵単体に超絶強力な火属性攻撃+トークンコトダマン「MCPテストトークンC_%s」を生成し、ドロー候補に加わる', $suffix),
        'auto_input_trait2'   => sprintf('詳細画面で「MCPテスト形態B_%s」に切り替えてデッキに編成できる', $suffix),
    ],
], $mk_req());
koto_rel_assert(
    !is_wp_error($name_resolve)
    && ($name_resolve['parsed_acf']['auto_input_sugowaza'][0]['sugo_detail_loop'][1]['related_token'] ?? []) === [$id_c]
    && ($name_resolve['parsed_acf']['auto_input_trait2'][0]['related_form'] ?? []) === [$id_b],
    'IDタグなしのキャラ名テキスト記法でもDB一意一致時に自動で投稿ID解決される'
);

// 3-8. get_blessing_schema に mode_shift 項目が含まれる
$b_schema = koto_mcp_call_tool('get_blessing_schema', [], $mk_req());
$one_of = $b_schema['schema']['oneOf'][0]['properties']['items']['items']['oneOf'] ?? [];
$has_ms_schema = false;
foreach ($one_of as $branch) {
    if (in_array('mode_shift', (array) ($branch['properties']['type']['enum'] ?? []), true)) {
        $has_ms_schema = true;
    }
}
koto_rel_assert($has_ms_schema, 'get_blessing_schema の items.oneOf に mode_shift スキーマが含まれる');

// ------------------------------------------------------------
// シナリオ 4: relation_patches 2段階直接パッチパイプライン（非破壊検証＋絵違い警告＋異常系）
// ------------------------------------------------------------
echo "\n=== シナリオ 4: relation_patches 後追い直接更新パイプライン ===\n";

// 4-1. まず未作成の別形態・トークン名を含む通常テキストのまま新規下書きDを作成（空の骨格行が生成される）
$prev_d = koto_mcp_call_tool('preview_draft', [
    'character_name' => 'MCPテスト2段階D_' . $suffix,
    'basic_fields'   => array_merge($base_fields, ['name_ruby' => 'てすとでぃー']),
    'auto_input'     => [
        'auto_input_sugowaza' => '敵単体に超絶強力な火属性攻撃+トークンコトダマン「未作成トークンZ」を生成し、ドロー候補に加わる',
        'auto_input_trait2'   => '①チェンジマスの効果を受けない②詳細画面で「未作成形態E」に切り替えてデッキに編成できる',
        'auto_input_blessing' => [
            'items' => [
                ['type' => 'token', 'token' => 'hp_up'],
                ['type' => 'mode_shift', 'point' => 20, 'relation_ship' => 'mode_shift', 'related_form' => []],
            ],
        ],
    ],
], $mk_req());
koto_rel_assert(!is_wp_error($prev_d) && !empty($prev_d['preview_hash']), '未作成キャラ参照テキストのままでキャラDの preview_draft が成功する');
$create_d = koto_mcp_call_tool('create_draft', [
    'preview_hash'    => $prev_d['preview_hash'],
    'idempotency_key' => 'rel-d-create-' . $suffix,
], $mk_req());
$id_d = is_array($create_d) ? (int) ($create_d['post_id'] ?? 0) : 0;
if ($id_d > 0) $cleanup_posts[] = $id_d;
koto_rel_assert($id_d > 0, 'キャラDの下書きが作成される (ID: ' . $id_d . ')');

$draft_d_before = koto_mcp_call_tool('get_draft', ['post_id' => $id_d], $mk_req());
koto_rel_assert(
    ($draft_d_before['computed']['sugowaza_tokens'][0]['group_index'] ?? -1) === 0
    && ($draft_d_before['computed']['sugowaza_tokens'][0]['detail_index'] ?? -1) === 1
    && ($draft_d_before['computed']['sugowaza_tokens'][0]['related_token'] ?? null) === [],
    'get_draft で空のすごわざトークン骨格行の group_index=0, detail_index=1 が取得できる'
);
koto_rel_assert(
    ($draft_d_before['computed']['trait_mode_shifts'][0]['slot'] ?? '') === 'trait2'
    && ($draft_d_before['computed']['trait_mode_shifts'][0]['row_index'] ?? -1) === 1
    && ($draft_d_before['computed']['trait_mode_shifts'][0]['related_form'] ?? null) === [],
    'get_draft で空のとくせい2モードシフト骨格行の row_index=1 が取得できる'
);
koto_rel_assert(
    ($draft_d_before['blessing'][1]['row_index'] ?? -1) === 1
    && ($draft_d_before['blessing'][1]['type'] ?? '') === 'mode_shift',
    'get_draft で祝福 mode_shift 行の row_index=1 が取得できる'
);

// 4-2. auto_input を再送せず、relation_patches だけで既存骨格行へ直接IDを流し込む（＋絵違い明示指定）
$prev_d_patch = koto_mcp_call_tool('preview_draft', [
    'post_id'      => $id_d,
    'basic_fields' => [
        'same_character'     => [$id_d, $id_b, $id_c],
        'another_image_name' => '絵違いテストD',
    ],
    'relation_patches' => [
        'sugowaza_tokens' => [
            ['group_index' => 0, 'detail_index' => 1, 'related_token' => [$id_c]],
        ],
        'trait_mode_shifts' => [
            ['slot' => 'trait2', 'row_index' => 1, 'related_form' => [$id_b]],
        ],
        'blessing_mode_shifts' => [
            ['row_index' => 1, 'relation_ship' => 'another_image', 'related_form' => []],
        ],
    ],
], $mk_req());
koto_rel_assert(!is_wp_error($prev_d_patch) && !empty($prev_d_patch['preview_hash']), 'relation_patches による後追い直接パッチの preview_draft が成功する');
$upd_d_patch = koto_mcp_call_tool('update_draft', [
    'post_id'         => $id_d,
    'preview_hash'    => $prev_d_patch['preview_hash'],
    'idempotency_key' => 'rel-d-patch1-' . $suffix,
], $mk_req());
koto_rel_assert(!is_wp_error($upd_d_patch), 'relation_patches の update_draft が preview_hash キャッシュ復元で成功する');

// 既存の攻撃行・ギミック行・hp_up祝福行が一切壊れておらず、対象行のみが直接更新されていることをACF実値で検証
$sugo_after = get_field('sugowaza_group_loop', $id_d);
$t2_after = get_field('second_trait_loop', $id_d);
$draft_d_after = koto_mcp_call_tool('get_draft', ['post_id' => $id_d], $mk_req());
koto_rel_assert(
    count($sugo_after[0]['sugo_detail_loop'] ?? []) === 2
    && ($sugo_after[0]['sugo_detail_loop'][0]['waza_type'] ?? '') === 'attack'
    && ($draft_d_after['computed']['sugowaza_tokens'][0]['related_token'] ?? []) === [$id_c],
    'relation_patches 後も既存のすごわざ攻撃行[0]が非破壊で維持され、トークン行[1]のみにCが直接反映される'
);
koto_rel_assert(
    count($t2_after ?? []) === 2
    && ($t2_after[0]['trait_type'] ?? '') === 'gimmick'
    && ($draft_d_after['computed']['trait_mode_shifts'][0]['related_form'] ?? []) === [$id_b],
    'relation_patches 後も既存のとくせい2ギミック行[0]が非破壊で維持され、モードシフト行[1]のみにBが直接反映される'
);
koto_rel_assert(
    ($draft_d_after['blessing'][0]['token'] ?? '') === 'hp_up'
    && ($draft_d_after['blessing'][1]['relation_ship'] ?? '') === 'another_image'
    && ($draft_d_after['basic_fields']['another_image_name'] ?? '') === '絵違いテストD',
    'relation_patches 後も祝福 hp_up[0] が非破壊で維持され、絵違いモードシフト[1]と another_image_name が反映される'
);

// 4-3. detail_index / row_index 省略時の自動特定（単一行ならそのまま更新）
$prev_d_auto = koto_mcp_call_tool('preview_draft', [
    'post_id'          => $id_d,
    'relation_patches' => [
        'sugowaza_tokens'   => [['group_index' => 0, 'related_token' => [$id_b]]],
        'trait_mode_shifts' => [['slot' => 'trait2', 'related_form' => [$id_a]]],
    ],
], $mk_req());
$upd_d_auto = !is_wp_error($prev_d_auto) ? koto_mcp_call_tool('update_draft', [
    'post_id'         => $id_d,
    'preview_hash'    => $prev_d_auto['preview_hash'],
    'idempotency_key' => 'rel-d-patch2-' . $suffix,
], $mk_req()) : $prev_d_auto;
$draft_d_auto = koto_mcp_call_tool('get_draft', ['post_id' => $id_d], $mk_req());
koto_rel_assert(
    !is_wp_error($upd_d_auto)
    && ($draft_d_auto['computed']['sugowaza_tokens'][0]['related_token'] ?? []) === [$id_b]
    && ($draft_d_auto['computed']['trait_mode_shifts'][0]['related_form'] ?? []) === [$id_a],
    'detail_index / row_index 省略時でも単一該当行を自動特定して直接上書きできる'
);

// 4-4. 絵違いモードシフト指定時に another_image_name が未設定なら警告が出る
$warn_no_ano = koto_mcp_call_tool('validate', [
    'post_id'          => $id_a,
    'relation_patches' => [
        'blessing_mode_shifts' => [
            ['relation_ship' => 'another_image', 'related_form' => [], 'point' => 20],
        ],
    ],
], $mk_req());
$has_ano_warn = false;
if (!is_wp_error($warn_no_ano)) {
    foreach (($warn_no_ano['warnings'] ?? []) as $w) {
        if (strpos($w, 'another_image_name') !== false) {
            $has_ano_warn = true;
        }
    }
}
koto_rel_assert(!is_wp_error($warn_no_ano) && $has_ano_warn, '絵違い(another_image)指定時に another_image_name 未設定警告が出る');

// 4-5. 異常系: create_draft（post_idなし）での relation_patches 拒否 & 攻撃行への誤パッチ拒否
$err_rp_create = koto_mcp_call_tool('validate', [
    'character_name'   => 'RPエラー_' . $suffix,
    'basic_fields'     => $base_fields,
    'relation_patches' => ['sugowaza_tokens' => [['related_token' => [$id_c]]]],
], $mk_req());
koto_rel_assert(
    is_wp_error($err_rp_create)
    && ($err_rp_create->get_error_data()['invalid_fields'][0]['reason'] ?? '') === 'not_supported_on_create',
    'post_id 未指定での relation_patches が not_supported_on_create で拒否される'
);

$err_rp_mismatch = koto_mcp_call_tool('validate', [
    'post_id'          => $id_d,
    'relation_patches' => [
        'sugowaza_tokens' => [
            ['group_index' => 0, 'detail_index' => 0, 'related_token' => [$id_c]],
        ],
    ],
], $mk_req());
koto_rel_assert(
    is_wp_error($err_rp_mismatch)
    && ($err_rp_mismatch->get_error_data()['invalid_fields'][0]['reason'] ?? '') === 'target_row_type_mismatch',
    'waza_type=attack の行(detail_index=0)に対するトークンパッチが target_row_type_mismatch で安全に拒否される'
);

// ------------------------------------------------------------
// シナリオ 5: ギミック特性祝福のポイント20以外（スキーマ・作成・抽出・異常系）
// ------------------------------------------------------------
echo "\n=== シナリオ 5: ギミック特性祝福のポイント20以外（MCP E2E） ===\n";

$b_schema_pt = koto_mcp_call_tool('get_blessing_schema', ['include_gimmicks' => true], $mk_req());
$token_schema_has_point = false;
foreach (($b_schema_pt['schema']['oneOf'][0]['properties']['items']['items']['oneOf'] ?? []) as $item_schema) {
    if (($item_schema['properties']['type']['enum'][0] ?? '') === 'token' && isset($item_schema['properties']['point'])) {
        $token_schema_has_point = true;
    }
}
koto_rel_assert($token_schema_has_point, 'get_blessing_schema の token スキーマに point プロパティが含まれる');

$gimmick_desc_fixed = true;
$atk_up_is_level = false;
foreach (($b_schema_pt['tokens'] ?? []) as $tok_meta) {
    if (!empty($tok_meta['is_gimmick'])) {
        if (strpos((string) ($tok_meta['description'] ?? ''), '（200pt）') !== false || strpos((string) ($tok_meta['description'] ?? ''), '、200pt）') !== false) {
            $gimmick_desc_fixed = false;
        }
    }
    if (($tok_meta['key'] ?? '') === 'atk_up' && ($tok_meta['point_pattern'] ?? '') === 'level') {
        $atk_up_is_level = true;
    }
}
koto_rel_assert($gimmick_desc_fixed, 'get_blessing_schema のギミックトークン説明に200pt固定誤記がない');
koto_rel_assert($atk_up_is_level, 'get_blessing_schema の atk_up の point_pattern が level として出力される');

$prev_e = koto_mcp_call_tool('preview_draft', [
    'character_name' => 'テストギミック祝福E_' . $suffix,
    'basic_fields'   => $base_fields,
    'auto_input'     => [
        'auto_input_blessing' => [
            'items' => [
                ['type' => 'token', 'token' => 'hp_up'],
                ['type' => 'token', 'token' => 'gimmick_change', 'point' => 150],
                ['type' => 'token', 'token' => 'gimmick_super_change', 'point' => '200'],
                ['type' => 'token', 'token' => 'gimmick_wall', 'point' => 60],
                ['type' => 'token', 'token' => 'gimmick_shield'],
            ],
        ],
        'auto_input_ex_blessing' => [
            'items' => [
                ['type' => 'token', 'token' => 'gimmick_super_wall', 'point' => 70],
                ['type' => 'free', 'point' => 150, 'text' => 'スーパーチェンジガード'],
            ],
        ],
    ],
], $mk_req());
koto_rel_assert(!is_wp_error($prev_e) && !empty($prev_e['valid']), 'ギミック特性祝福（ポイント20以外）の preview_draft が成功する');

$create_e = !is_wp_error($prev_e) ? koto_mcp_call_tool('create_draft', [
    'preview_hash'    => $prev_e['preview_hash'] ?? '',
    'idempotency_key' => 'rel-e-gimmick-pt-' . $suffix,
], $mk_req()) : $prev_e;
$id_e = is_array($create_e) ? (int) ($create_e['post_id'] ?? 0) : 0;
if ($id_e > 0) {
    $cleanup_posts[] = $id_e;
}
koto_rel_assert($id_e > 0, 'ギミック特性祝福（ポイント20以外）の create_draft が成功する');

$draft_e = $id_e > 0 ? koto_mcp_call_tool('get_draft', ['post_id' => $id_e], $mk_req()) : [];
$saved_b = $id_e > 0 ? get_field('blessing_trait_loop', $id_e) : [];
$saved_ex = $id_e > 0 ? get_field('blessing_ex_trait_loop', $id_e) : [];

koto_rel_assert(
    is_array($saved_b)
    && count($saved_b) === 5
    && (string) ($saved_b[1]['need_point'] ?? '') === '150'
    && (string) ($saved_b[2]['need_point'] ?? '') === '200'
    && (string) ($saved_b[3]['need_point'] ?? '') === '60'
    && (string) ($saved_b[4]['need_point'] ?? '') === '20',
    '通常祝福のギミック行が 150 / 200 / 60 / 20(省略時) でACF保存される'
);
koto_rel_assert(
    is_array($saved_ex)
    && count($saved_ex) === 2
    && (string) ($saved_ex[0]['need_point'] ?? '') === '70'
    && (string) ($saved_ex[1]['need_point'] ?? '') === '150',
    'EX祝福のギミック行（token / free正式日本語名）が 70 / 150 でACF保存される'
);
$expected_change_term = get_term_by('slug', 'change', 'gimmick');
$expected_super_change_term = get_term_by('slug', 'super_change', 'gimmick');
$expected_super_wall_term = get_term_by('slug', 'super_wall', 'gimmick');
$expected_change_id = ($expected_change_term && !is_wp_error($expected_change_term)) ? (int) $expected_change_term->term_id : 0;
$expected_super_change_id = ($expected_super_change_term && !is_wp_error($expected_super_change_term)) ? (int) $expected_super_change_term->term_id : 0;
$expected_super_wall_id = ($expected_super_wall_term && !is_wp_error($expected_super_wall_term)) ? (int) $expected_super_wall_term->term_id : 0;

koto_rel_assert(
    !is_wp_error($draft_e)
    && !isset($draft_e['blessing'][0]['point'])
    && ($draft_e['blessing'][1]['token'] ?? '') === 'gimmick_change'
    && ($draft_e['blessing'][1]['point'] ?? 0) === 150
    && ($draft_e['blessing'][1]['gimmick_id'] ?? 0) === $expected_change_id
    && strpos((string) ($draft_e['blessing'][1]['text'] ?? ''), '<a') === false
    && ($draft_e['blessing'][2]['token'] ?? '') === 'gimmick_super_change'
    && ($draft_e['blessing'][2]['point'] ?? 0) === 200
    && ($draft_e['blessing'][2]['gimmick_id'] ?? 0) === $expected_super_change_id
    && ($draft_e['blessing'][3]['token'] ?? '') === 'gimmick_wall'
    && ($draft_e['blessing'][3]['point'] ?? 0) === 60
    && ($draft_e['blessing'][4]['token'] ?? '') === 'gimmick_shield'
    && ($draft_e['blessing'][4]['point'] ?? 0) === 20
    && ($draft_e['ex_blessing'][0]['token'] ?? '') === 'gimmick_super_wall'
    && ($draft_e['ex_blessing'][0]['point'] ?? 0) === 70
    && ($draft_e['ex_blessing'][0]['gimmick_id'] ?? 0) === $expected_super_wall_id
    && ($draft_e['ex_blessing'][1]['token'] ?? '') === 'gimmick_super_change'
    && ($draft_e['ex_blessing'][1]['point'] ?? 0) === 150
    && ($draft_e['ex_blessing'][1]['gimmick_id'] ?? 0) === $expected_super_change_id,
    'get_draft で通常祝福・EX祝福のギミックトークン・gimmick_id・ポイント（150/200/60/20/70）が正確に返る'
);

// 破損ギミックID（別環境の不正ID等）が残存する行でも get_draft で unresolved_gimmick_id として判別可能
$b_fdef_e = koto_get_top_level_character_acf_field('blessing_trait_loop');
if ($id_e > 0 && is_array($b_fdef_e) && !empty($b_fdef_e['key'])) {
    $broken_rows = koto_convert_acf_rows_to_field_keys([
        ['trait_type' => 'gimmick', 'pt_pattern' => 'single', 'need_point' => '150', 'gimmick' => [999999]],
    ], $b_fdef_e);
    update_field($b_fdef_e['key'], $broken_rows, $id_e);
    clean_post_cache($id_e);
    acf_flush_value_cache($id_e);
    $draft_e_broken = koto_mcp_call_tool('get_draft', ['post_id' => $id_e], $mk_req());
    koto_rel_assert(
        !is_wp_error($draft_e_broken)
        && ($draft_e_broken['blessing'][0]['point'] ?? 0) === 150
        && ($draft_e_broken['blessing'][0]['unresolved_gimmick_id'] ?? 0) === 999999,
        '不正なギミックIDが残存する行でも get_draft で unresolved_gimmick_id として判別できる'
    );
}

$err_bad_pt = koto_mcp_call_tool('validate', [
    'character_name' => 'テスト不正pt_' . $suffix,
    'basic_fields'   => $base_fields,
    'auto_input'     => [
        'auto_input_blessing' => [
            'items' => [
                ['type' => 'token', 'token' => 'gimmick_change', 'point' => 'abc'],
            ],
        ],
    ],
], $mk_req());
koto_rel_assert(
    is_wp_error($err_bad_pt)
    && ($err_bad_pt->get_error_code() === 'VALIDATION_FAILED')
    && ($err_bad_pt->get_error_data()['invalid_fields'][0]['reason'] ?? '') === 'invalid_value',
    '不正な point 指定が VALIDATION_FAILED (invalid_value) で拒否される'
);

// =============================================================
echo "\n=== シナリオ 6: 2026-12-18 MCP投稿・読み戻し・エラー詳細・エディタ修正E2E ===\n";
// =============================================================

// 1. A1: クリティカル発生率 自身 vs デッキ内 & 威力UP(自身) + 属性ドローバフの非トークン化
$val_self_crit = koto_mcp_call_tool('validate', [
    'test_mode'      => true,
    'character_name' => 'テストA1対象_' . $suffix,
    'basic_fields'   => array_merge($base_fields, ['no_lv120_flag' => true]),
    'auto_input'     => [
        'auto_input_blessing' => [
            'items' => [
                ['type' => 'free', 'point' => 20, 'text' => '自身のクリティカル発生率が20%UP'],
                ['type' => 'free', 'point' => 20, 'text' => 'デッキ内のクリティカル発生率が20%UP'],
                ['type' => 'free', 'point' => 20, 'text' => '自身の文字が「び・む」の時、自身の威力が100%UP'],
                ['type' => 'free', 'point' => 200, 'text' => 'ドロー時に火属性のATKを少し強化を2ターン付与'],
            ],
        ],
    ],
], $mk_req());
$a1_rows = $val_self_crit['parsed_acf']['auto_input_blessing'] ?? [];
koto_rel_assert(
    !is_wp_error($val_self_crit)
    && ($a1_rows[0]['target_field_group']['target_type'] ?? '') === 'self'
    && ($a1_rows[1]['target_field_group']['target_type'] ?? '') === 'all'
    && ($a1_rows[2]['target_field_group']['target_type'] ?? '') === 'self'
    && ($val_self_crit['basic_fields']['no_lv120_flag'] ?? null) === true,
    'A1/A3: validate(test_mode) でクリティカル自身/デッキ内区別・威力UP自身・no_lv120_flag が返る'
);

// 2. A2: validate で basic_fields.affiliation から group_draw_buff を自動解決し警告ゼロ
$aff_terms = get_terms(['taxonomy' => 'affiliation', 'hide_empty' => false, 'number' => 1]);
$aff_term = (!is_wp_error($aff_terms) && !empty($aff_terms)) ? $aff_terms[0] : null;
if ($aff_term) {
    $val_gdb_ok = koto_mcp_call_tool('validate', [
        'test_mode'      => true,
        'character_name' => 'テストA2所属解決_' . $suffix,
        'basic_fields'   => array_merge($base_fields, ['affiliation' => [$aff_term->name]]),
        'auto_input'     => [
            'auto_input_blessing' => [
                'items' => [
                    ['type' => 'token', 'token' => 'group_draw_buff'],
                ],
            ],
        ],
    ], $mk_req());
    $gdb_warnings_text = implode("\n", (array) ($val_gdb_ok['warnings'] ?? []));
    $gdb_parsed_row = $val_gdb_ok['parsed_acf']['auto_input_blessing'][0] ?? [];
    koto_rel_assert(
        !is_wp_error($val_gdb_ok)
        && in_array((int) $aff_term->term_id, array_map('intval', (array) ($gdb_parsed_row['target_field_group']['target_group'] ?? [])), true)
        && ($gdb_parsed_row['draw_trait_turn'] ?? '') === '2'
        && strpos($gdb_warnings_text, '未設定') === false,
        'A2/A4: validate で basic_fields.affiliation から group_draw_buff の対象グループが解決され警告が出ず draw_trait_turn が返る'
    );
}

$val_gdb_unset = koto_mcp_call_tool('validate', [
    'test_mode'      => true,
    'character_name' => 'テストA2未設定_' . $suffix,
    'basic_fields'   => $base_fields,
    'auto_input'     => [
        'auto_input_blessing' => [
            'items' => [['type' => 'token', 'token' => 'group_draw_buff']],
        ],
    ],
], $mk_req());
$gdb_unset_warn = implode("\n", (array) ($val_gdb_unset['warnings'] ?? []));
koto_rel_assert(
    !is_wp_error($val_gdb_unset) && strpos($gdb_unset_warn, '未設定') !== false,
    'A2: 所属が本当に未設定のときのみ group_draw_buff の未設定警告が出る'
);

// 3. E2E create + update + get_draft: A1/A2/A3/A4/U1/U3
$prev_f = koto_mcp_call_tool('preview_draft', [
    'character_name' => 'テスト総合読み戻し_' . $suffix,
    'basic_fields'   => array_merge($base_fields, [
        'affiliation'   => $aff_term ? [$aff_term->name] : [],
        'no_lv120_flag' => true,
        'available_moji_loop' => [
            ['available_moji' => ['あ'], 'unlock_place' => 'default'],
        ],
    ]),
    'auto_input'     => [
        'auto_input_trait1' => 'サブ属性として火属性の文字「れ」・水属性の文字「か」・木属性の文字「て」を追加する',
        'auto_input_blessing' => [
            'items' => array_values(array_filter([
                ['type' => 'token', 'token' => 'hp_up'],
                ['type' => 'token', 'token' => 'attr_mitigation', 'target' => '火'],
                ['type' => 'token', 'token' => 'comb_plus'],
                ['type' => 'token', 'token' => 'gimmick_change', 'point' => 40],
                $aff_term ? ['type' => 'token', 'token' => 'group_draw_buff'] : null,
                ['type' => 'free',  'point' => 20, 'text' => '自身の文字が「び・む」の時、自身の威力が100%UP'],
                ['type' => 'free',  'point' => 200, 'text' => 'ドロー時に火属性のATKを少し強化を2ターン付与'],
            ])),
        ],
        'auto_input_ex_blessing' => [
            'items' => [
                ['type' => 'free', 'point' => 1, 'text' => '自身のすごわざ発動条件に「2文字以上10コンボ以上」を追加する'],
            ],
        ],
    ],
], $mk_req());
koto_rel_assert(!is_wp_error($prev_f) && !empty($prev_f['preview_hash']), 'A1-A5総合キャラクターの preview_draft が成功する');

$crt_f = koto_mcp_call_tool('create_draft', [
    'preview_hash'    => $prev_f['preview_hash'] ?? '',
    'idempotency_key' => 'koto_rel_f_' . $suffix,
], $mk_req());
$id_f = is_array($crt_f) ? (int) ($crt_f['post_id'] ?? 0) : 0;
if ($id_f > 0) {
    $cleanup_posts[] = $id_f;
}
koto_rel_assert($id_f > 0, "A1-A5総合キャラクターの下書きが作成される (ID: {$id_f})");

// get_draft で各症状の解消を検証
$draft_f = koto_mcp_call_tool('get_draft', ['post_id' => $id_f], $mk_req());
$bl_f = $draft_f['blessing'] ?? [];
$ex_f = $draft_f['ex_blessing'] ?? [];
$hp_item = $bl_f[0] ?? [];
$mit_item = $bl_f[1] ?? [];
$comb_item = $bl_f[2] ?? [];
$gim_item = $bl_f[3] ?? [];
$gdb_idx = $aff_term ? 4 : -1;
$gdb_item = $gdb_idx >= 0 ? ($bl_f[$gdb_idx] ?? []) : null;
$pow_item = $bl_f[$aff_term ? 5 : 4] ?? [];
$attr_draw_item = $bl_f[$aff_term ? 6 : 5] ?? [];

koto_rel_assert(
    ($hp_item['token'] ?? '') === 'hp_up' && strpos((string) ($hp_item['text'] ?? ''), '200〜450') !== false && strpos((string) ($hp_item['text'] ?? ''), '200!') === false,
    'A4: get_draft で hp_up の text が 200! ではなく 200〜450 表記になる'
);
koto_rel_assert(
    ($mit_item['token'] ?? '') === 'attr_mitigation' && strpos((string) ($mit_item['text'] ?? ''), '火属性') !== false,
    'A4: get_draft で attr_mitigation の text に対象属性名が含まれる'
);
koto_rel_assert(
    ($comb_item['token'] ?? '') === 'comb_plus' && strpos((string) ($comb_item['text'] ?? ''), 'コンボ＋1') !== false,
    'A3: get_draft で comb_plus が token=comb_plus / text=コンボ＋1 として判別できる'
);
koto_rel_assert(
    ($gim_item['token'] ?? '') === 'gimmick_change' && ($gim_item['gimmick_id'] ?? 0) > 0,
    'U3: gimmick_change が保存後に gimmick_id / token として正常復元される'
);
if ($aff_term && is_array($gdb_item)) {
    koto_rel_assert(
        ($gdb_item['token'] ?? '') === 'group_draw_buff'
        && ($gdb_item['target'] ?? '') === $aff_term->name
        && strpos((string) ($gdb_item['text'] ?? ''), "「{$aff_term->name}」の味方") !== false,
        'A2: get_draft で group_draw_buff の対象グループ(target)と「所属名」の味方 text が返る'
    );
}
koto_rel_assert(
    strpos((string) ($pow_item['text'] ?? ''), '自身の威力100%UP') !== false,
    'A1: 自身の文字条件付き威力UPの get_draft text に「自身」が入る'
);
koto_rel_assert(
    ($attr_draw_item['type'] ?? '') === 'free' && strpos((string) ($attr_draw_item['text'] ?? ''), '火属性') !== false,
    'A1: 属性対象ドローバフが group_draw_buff にならず free + 属性名付き text で返る'
);
koto_rel_assert(
    ($ex_f[0]['type'] ?? '') === 'sugo_cond' && ($ex_f[0]['point'] ?? 0) === 1 && strpos((string) ($ex_f[0]['text'] ?? ''), '2文字以上') !== false,
    'A3: EX祝福のすごわざ発動条件追加が get_draft.ex_blessing から sugo_cond として読み戻せる'
);
koto_rel_assert(
    ($draft_f['basic_fields']['no_lv120_flag'] ?? null) === true,
    'A3: no_lv120_flag が get_draft.basic_fields に返る'
);

// U1: available_moji_loop 更新時に first_trait 由来の追加文字が消えないことを確認
$prev_moji_upd = koto_mcp_call_tool('preview_draft', [
    'post_id'      => $id_f,
    'basic_fields' => [
        'available_moji_loop' => [
            ['available_moji' => ['い'], 'unlock_place' => 'default'],
        ],
    ],
], $mk_req());
$upd_moji_res = koto_mcp_call_tool('update_draft', [
    'post_id'         => $id_f,
    'preview_hash'    => $prev_moji_upd['preview_hash'] ?? '',
    'idempotency_key' => 'koto_rel_u1_' . $suffix,
], $mk_req());
$after_moji = koto_mcp_extract_existing_draft_data($id_f)['basic_fields']['available_moji_loop'] ?? [];
$after_places = array_map(static fn($r) => (string) ($r['unlock_place'] ?? ''), (array) $after_moji);
koto_rel_assert(
    !is_wp_error($upd_moji_res)
    && in_array('default', $after_places, true)
    && in_array('first_trait', $after_places, true),
    'U1: update_draft で default の available_moji_loop を更新しても first_trait 由来の追加文字行が保持される'
);

// 4. U2 & U3(calc/display) & C1-C3
$koto_cond_field = acf_get_field('field_693fc27858641');
koto_rel_assert(
    is_array($koto_cond_field) && ($koto_cond_field['collapsed'] ?? '') === 'field_693fc27858642',
    'U2: コトわざ OR 条件 sugo_cond_loop(field_693fc27858641) の collapsed が field_693fc27858642 に補正される'
);

$chg_term = get_term_by('name', 'チェンジガード', 'gimmick');
$legacy_text = $chg_term ? get_koto_trait_text_from_row(['trait_type' => 'gimmick', 'gimmick' => [(int) $chg_term->term_id]]) : '';
koto_rel_assert(
    $chg_term && strpos($legacy_text, 'チェンジガード') !== false,
    'U3: get_koto_trait_text_from_row が配列形式のレガシー gimmick 値でも空表示にならず表示できる'
);

// C1: 祝福エラーの項目番号・内容詳細
$err_c1_token = koto_mcp_call_tool('validate', [
    'character_name' => 'テストC1_' . $suffix,
    'basic_fields'   => $base_fields,
    'auto_input'     => [
        'auto_input_blessing' => [
            'items' => [['type' => 'token', 'token' => 'unknown_xyz_tok']],
        ],
    ],
], $mk_req());
$c1_msg = $err_c1_token->get_error_data()['invalid_fields'][0]['message'] ?? '';
koto_rel_assert(
    is_wp_error($err_c1_token)
    && $err_c1_token->get_error_code() === 'VALIDATION_FAILED'
    && strpos($c1_msg, '1番目') !== false
    && strpos($c1_msg, 'unknown_xyz_tok') !== false,
    'C1: 未登録の祝福トークンで項目番号(1番目)とトークン名を含む詳細エラーが返る'
);

$err_c1_free = koto_mcp_call_tool('validate', [
    'character_name' => 'テストC1free_' . $suffix,
    'basic_fields'   => $base_fields,
    'auto_input'     => [
        'auto_input_ex_blessing' => [
            'items' => [['type' => 'free', 'point' => 1, 'text' => '解析不能な未知テキスト123']],
        ],
    ],
], $mk_req());
$c1_free_msg = $err_c1_free->get_error_data()['invalid_fields'][0]['message'] ?? '';
koto_rel_assert(
    is_wp_error($err_c1_free)
    && $err_c1_free->get_error_code() === 'VALIDATION_FAILED'
    && strpos($c1_free_msg, '1番目') !== false
    && strpos($c1_free_msg, '解析不能な未知テキスト123') !== false,
    'C1: 祝福 free の未解析文言で項目番号(1番目)と該当文言を含む詳細エラーが返る'
);

// C2: auto_input_kotowaza に文字列を渡すと INVALID_PARAMS ではなく VALIDATION_FAILED
$err_c2_koto = koto_mcp_call_tool('validate', [
    'character_name' => 'テストC2_' . $suffix,
    'basic_fields'   => $base_fields,
    'auto_input'     => [
        'auto_input_kotowaza' => '2文字以上で敵単体に強力な攻撃',
    ],
], $mk_req());
koto_rel_assert(
    is_wp_error($err_c2_koto)
    && $err_c2_koto->get_error_code() === 'VALIDATION_FAILED'
    && ($err_c2_koto->get_error_data()['invalid_fields'][0]['field'] ?? '') === 'auto_input.auto_input_kotowaza',
    'C2: auto_input_kotowaza に文字列を渡すと JSON-RPC エラーではなく理由付き VALIDATION_FAILED が返る'
);

// C3: 誤配置 replace_existing
$err_c3_rep = koto_mcp_call_tool('validate', [
    'character_name' => 'テストC3_' . $suffix,
    'basic_fields'   => $base_fields,
    'auto_input'     => [
        'auto_input_blessing' => [
            'replace_existing' => true,
            'items'            => [['type' => 'token', 'token' => 'hp_up']],
        ],
    ],
], $mk_req());
koto_rel_assert(
    is_wp_error($err_c3_rep)
    && $err_c3_rep->get_error_code() === 'VALIDATION_FAILED'
    && ($err_c3_rep->get_error_data()['invalid_fields'][0]['reason'] ?? '') === 'misplaced_parameter',
    'C3: 祝福オブジェクト内の誤配置 replace_existing が VALIDATION_FAILED (misplaced_parameter) で検出される'
);

// 5. バリア貫通（とくせい・祝福・EX祝福 + get_draft -> replace_existing 往復）
// シナリオ1〜6で同一ユーザーの分間リクエスト上限(60回)に達するのを防ぐためテストカウンタをリセット
delete_transient('koto_mcp_rate_' . $user_id);
$val_pen = koto_mcp_call_tool('validate', [
    'test_mode'      => true,
    'character_name' => 'テストバリア貫通_' . $suffix,
    'basic_fields'   => $base_fields,
    'auto_input'     => [
        'auto_input_trait1'      => '①バリア貫通75%',
        'auto_input_blessing'    => [
            'items' => [
                ['type' => 'free', 'point' => 20, 'text' => 'バリア貫通75%'],
                ['type' => 'free', 'text' => 'バリア貫通50%'],
            ],
        ],
        'auto_input_ex_blessing' => [
            'items' => [
                ['type' => 'free', 'point' => 1, 'text' => 'バリア貫通75%'],
            ],
        ],
    ],
], $mk_req());
koto_rel_assert(
    !is_wp_error($val_pen)
    && empty($val_pen['warnings'])
    && ($val_pen['parsed_acf']['auto_input_trait1'][0]['other_traits'] ?? '') === 'penetration'
    && ($val_pen['parsed_acf']['auto_input_trait1'][0]['trait_rate'] ?? null) === 75
    && ($val_pen['parsed_acf']['auto_input_blessing'][0]['other_traits'] ?? '') === 'penetration'
    && ($val_pen['parsed_acf']['auto_input_blessing'][0]['blessing_value'] ?? '') === '75'
    && ($val_pen['parsed_acf']['auto_input_blessing'][1]['blessing_value'] ?? '') === '50'
    && ($val_pen['parsed_acf']['auto_input_ex_blessing'][0]['other_traits'] ?? '') === 'penetration'
    && ($val_pen['parsed_acf']['auto_input_ex_blessing'][0]['blessing_value'] ?? '') === '75',
    'バリア貫通: validate(test_mode) でとくせい・祝福・EX祝福すべて警告なしで penetration として解析される'
);

$prev_pen = koto_mcp_call_tool('preview_draft', [
    'character_name' => 'テストバリア貫通保存_' . $suffix,
    'basic_fields'   => $base_fields,
    'auto_input'     => [
        'auto_input_trait1'      => '①バリア貫通75%',
        'auto_input_blessing'    => [
            'items' => [
                ['type' => 'token', 'token' => 'hp_up'],
                ['type' => 'free', 'point' => 20, 'text' => 'バリア貫通75%'],
            ],
        ],
        'auto_input_ex_blessing' => [
            'items' => [
                ['type' => 'free', 'point' => 1, 'text' => 'バリア貫通75%'],
            ],
        ],
    ],
], $mk_req());
$crt_pen = koto_mcp_call_tool('create_draft', [
    'preview_hash'    => $prev_pen['preview_hash'] ?? '',
    'idempotency_key' => 'koto_rel_pen_' . $suffix,
], $mk_req());
$id_pen = is_array($crt_pen) ? (int) ($crt_pen['post_id'] ?? 0) : 0;
if ($id_pen > 0) {
    $cleanup_posts[] = $id_pen;
}
$draft_pen = $id_pen > 0 ? koto_mcp_call_tool('get_draft', ['post_id' => $id_pen], $mk_req()) : null;
koto_rel_assert(
    is_array($draft_pen)
    && ($draft_pen['blessing'][1]['type'] ?? '') === 'free'
    && ($draft_pen['blessing'][1]['point'] ?? 0) === 20
    && ($draft_pen['blessing'][1]['text'] ?? '') === 'バリア貫通75%'
    && ($draft_pen['ex_blessing'][0]['type'] ?? '') === 'free'
    && ($draft_pen['ex_blessing'][0]['point'] ?? 0) === 1
    && ($draft_pen['ex_blessing'][0]['text'] ?? '') === 'バリア貫通75%',
    'バリア貫通: create_draft後の get_draft で祝福・EX祝福ともに {"type":"free","point":...,"text":"バリア貫通75%"} で判別できる'
);

// get_draft.blessing をそのまま replace_existing=true で preview -> update しても落ちず警告ゼロで往復できる
$prev_pen_rep = koto_mcp_call_tool('preview_draft', [
    'post_id'          => $id_pen,
    'replace_existing' => true,
    'auto_input'       => [
        'auto_input_blessing' => ['items' => $draft_pen['blessing'] ?? []],
    ],
], $mk_req());
$upd_pen_rep = koto_mcp_call_tool('update_draft', [
    'post_id'          => $id_pen,
    'replace_existing' => true,
    'preview_hash'     => $prev_pen_rep['preview_hash'] ?? '',
    'idempotency_key'  => 'koto_rel_pen_rep_' . $suffix,
], $mk_req());
$draft_pen_after = $id_pen > 0 ? koto_mcp_call_tool('get_draft', ['post_id' => $id_pen], $mk_req()) : null;
koto_rel_assert(
    !is_wp_error($prev_pen_rep)
    && empty($prev_pen_rep['warnings'])
    && ($prev_pen_rep['parsed_counts']['auto_input_blessing'] ?? 0) === 2
    && !is_wp_error($upd_pen_rep)
    && count($draft_pen_after['blessing'] ?? []) === 2
    && ($draft_pen_after['blessing'][1]['text'] ?? '') === 'バリア貫通75%',
    'バリア貫通: get_draft.blessing を replace_existing=true で再投入しても警告ゼロ・件数欠落なしで往復保存できる'
);

// とくせい1由来のすごわざ発動条件追加: 作成・読み戻し・replace_existingスコープ分離
$prev_tsugo = koto_mcp_call_tool('preview_draft', [
    'character_name' => 'テストとくせいすごわざ条件_' . $suffix,
    'basic_fields'   => $base_fields,
    'auto_input'     => [
        'auto_input_sugowaza_condition' => '4文字以上',
        'auto_input_trait1'             => 'デッキ内に自身以外の「チェンソーマン」がいる場合、自身のすごわざ発動条件に「2文字以上9コンボ以上」を追加する',
        'auto_input_blessing'           => [
            'items' => [['type' => 'free', 'point' => 20, 'text' => '自身のすごわざ発動条件に「いきもののことば」を追加する']],
        ],
        'auto_input_ex_blessing'        => [
            'items' => [['type' => 'free', 'point' => 1, 'text' => '自身のすごわざ発動条件に「3文字以上」を追加する']],
        ],
    ],
], $mk_req());
$crt_tsugo = koto_mcp_call_tool('create_draft', [
    'preview_hash'    => $prev_tsugo['preview_hash'] ?? '',
    'idempotency_key' => 'koto_rel_tsugo_' . $suffix,
], $mk_req());
$id_tsugo = is_array($crt_tsugo) ? (int) ($crt_tsugo['post_id'] ?? 0) : 0;
if ($id_tsugo > 0) {
    $cleanup_posts[] = $id_tsugo;
}
$draft_tsugo = $id_tsugo > 0 ? koto_mcp_call_tool('get_draft', ['post_id' => $id_tsugo], $mk_req()) : null;
$tsugo_items = $draft_tsugo['computed']['trait_sugo_conditions'] ?? [];
koto_rel_assert(
    is_array($tsugo_items)
    && count($tsugo_items) === 1
    && ($tsugo_items[0]['slot'] ?? '') === 'trait1'
    && ($tsugo_items[0]['conditions'][0]['sugo_cond_type'] ?? '') === 'char_count'
    && ($tsugo_items[0]['conditions'][0]['sugo_cond_val'] ?? '') === '2'
    && ($tsugo_items[0]['conditions'][1]['sugo_cond_type'] ?? '') === 'combo'
    && ($tsugo_items[0]['conditions'][1]['sugo_cond_val'] ?? '') === '9'
    && strpos((string) ($tsugo_items[0]['text'] ?? ''), 'すごわざ条件追加：2文字以上、9コンボ以上') !== false,
    'とくせいすごわざ条件: get_draft.computed.trait_sugo_conditions に trait1 の conditions/text が読み戻せる'
);

// default の replace_existing=true 更新で trait1 行が消えないことを確認
$prev_tsugo_def = koto_mcp_call_tool('preview_draft', [
    'post_id'          => $id_tsugo,
    'replace_existing' => true,
    'auto_input'       => [
        'auto_input_sugowaza_condition' => '5文字以上',
    ],
], $mk_req());
$upd_tsugo_def = koto_mcp_call_tool('update_draft', [
    'post_id'          => $id_tsugo,
    'replace_existing' => true,
    'preview_hash'     => $prev_tsugo_def['preview_hash'] ?? '',
    'idempotency_key'  => 'koto_rel_tsugo_def_' . $suffix,
], $mk_req());
$draft_tsugo_def = $id_tsugo > 0 ? koto_mcp_call_tool('get_draft', ['post_id' => $id_tsugo], $mk_req()) : null;
koto_rel_assert(
    !is_wp_error($upd_tsugo_def)
    && count($draft_tsugo_def['computed']['trait_sugo_conditions'] ?? []) === 1
    && ($draft_tsugo_def['computed']['trait_sugo_conditions'][0]['slot'] ?? '') === 'trait1',
    'とくせいすごわざ条件: auto_input_sugowaza_condition の replace_existing=true 更新でも trait1 行が保持される'
);

// trait1 の replace_existing=true 更新で trait1 のみ置換され default / blessing / ex_blessing が保持されることを確認
$prev_tsugo_t1 = koto_mcp_call_tool('preview_draft', [
    'post_id'          => $id_tsugo,
    'replace_existing' => true,
    'auto_input'       => [
        'auto_input_trait1' => 'デッキ内に自身以外の「チェンソーマン」がいるとき、自身のすごわざ発動条件に「10コンボ以上」を追加',
    ],
], $mk_req());
$upd_tsugo_t1 = koto_mcp_call_tool('update_draft', [
    'post_id'          => $id_tsugo,
    'replace_existing' => true,
    'preview_hash'     => $prev_tsugo_t1['preview_hash'] ?? '',
    'idempotency_key'  => 'koto_rel_tsugo_t1_' . $suffix,
], $mk_req());
$draft_tsugo_t1 = $id_tsugo > 0 ? koto_mcp_call_tool('get_draft', ['post_id' => $id_tsugo], $mk_req()) : null;
$raw_sugo_after_t1 = $id_tsugo > 0 ? get_field('field_6921a084af93c', $id_tsugo, false) : [];
$places_after_t1 = [];
$place_counts_after_t1 = [];
$pts_empty_for_non_blessing = true;
foreach ((array) $raw_sugo_after_t1 as $sr) {
    $sr_place = $sr['field_695e77f85bf44'] ?? ($sr['get_palce'] ?? ($sr['get_place'] ?? 'default'));
    $places_after_t1[] = $sr_place;
    $place_counts_after_t1[$sr_place] = ($place_counts_after_t1[$sr_place] ?? 0) + 1;
    if ($sr_place === 'default' || $sr_place === 'trait1') {
        $sr_pt = (string) ($sr['field_695e783d5bf45'] ?? ($sr['need_blessing_point'] ?? ''));
        if ($sr_pt !== '') {
            $pts_empty_for_non_blessing = false;
        }
    }
}
koto_rel_assert(
    !is_wp_error($upd_tsugo_t1)
    && count($draft_tsugo_t1['computed']['trait_sugo_conditions'] ?? []) === 1
    && ($draft_tsugo_t1['computed']['trait_sugo_conditions'][0]['conditions'][0]['sugo_cond_type'] ?? '') === 'combo'
    && ($draft_tsugo_t1['computed']['trait_sugo_conditions'][0]['conditions'][0]['sugo_cond_val'] ?? '') === '10'
    && ($place_counts_after_t1['default'] ?? 0) === 1
    && ($place_counts_after_t1['blessing'] ?? 0) === 1
    && ($place_counts_after_t1['ex_blessing'] ?? 0) === 1
    && ($place_counts_after_t1['trait1'] ?? 0) === 1
    && $pts_empty_for_non_blessing,
    'とくせいすごわざ条件: auto_input_trait1 の replace_existing=true 更新で trait1 のみ置換され default/blessing/ex_blessing が各1件保持され非祝福行のptが空になる'
);

echo "\n========================================================\n";
echo sprintf("結果: %d passed / %d failed\n", $pass_count, $fail_count);
echo "========================================================\n";
exit($fail_count === 0 ? 0 : 1);
