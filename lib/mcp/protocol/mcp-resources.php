<?php
if (!defined('ABSPATH')) exit;

/**
 * コトダマンDB MCP リソース・プロンプト・ガイド配信モジュール
 *
 * MCP Resources (kotodaman://guide/...), MCP Prompts、
 * 外部AI向けワークフローガイドおよび運用指示テキストの配信を提供します。
 */

function koto_mcp_instructions_text()
{
    return implode("\n", [
        'コトダマンDB キャラクター下書き作成MCPサーバーです。スクリーンショットからキャラクター情報を読み取り、WordPressの下書き（draft）を作成・更新します（自動公開は行いません）。',
        '',
        '【スクリーンショットの読み取り・運用ルール】',
        '1. 外部チャットAI（Claude / Muse / ChatGPT等）の場合：ユーザーがチャットに添付したスクリーンショット画像（複数枚可）から直接情報を読み取ってください。',
        '2. ローカルCLIエージェントの場合：複数枚またはZIPが渡されたら `php lib/mcp/tools/prepare_screenshots.php <入力パス>` で生成した `contact_sheet.jpg` 1枚のみを読み取ってください。',
        '3. 画面に存在しない値や判別不能な値は絶対に推測で埋めず、空欄にするか人間に確認を求めてください。',
        '',
        '【最短・省トークン作成手順】',
        'Step 0 (重複確認): 原則として下書き作成前に `search_character(name: "キャラ名")` で既存キャラ（同名・別バージョン）の有無を確認する。',
        'Step 1 (スキーマ確認): 不明なフィールド仕様がある場合のみ `get_field_schema` を呼ぶ（フィールド規則と `workflow_guide` が返却されます）。',
        'Step 2 (データ構築・ターム自動解決):',
        '  - `basic_fields` には基本データ（必須: `name_ruby`, `attribute`, `species`, `rarity`）を入れ、HPとATKの超化（`hp_chouka`, `atk_chouka`）およびLv.99基礎ステータス（`lv_99_hp`, `lv_99_atk`）も含めてください（画面の「+〇〇」表示または超化欄から読み取って設定）。これらは日本語名（例: `"attribute": "水"`, `"species": "神"`, `"rarity": "なし"`, `"affiliation": ["エヴァンゲリオン"]`, `"available_moji_loop": [{"available_moji": "い"}]`）で直接指定でき、サーバー側でタームIDに自動解決されるため、不要な `get_terms` の連発は避けてください（未知のグループ名等を検索する時のみ `get_terms(taxonomy: "affiliation", search: "キーワード")` を使用）。',
        '  - `name_ruby`【必須】: キャラ名のひらがな読みのみを指定し、`()` / `（）` 内の文字列は含めない（例: `シンジ(決戦)` → `"しんじ"`）。`&` は全角 `＆`、伸ばし棒 `ー` はそのまま、`ヴ` はカタカナで入力する（例: `アルセーヌ&ソロモン` → `"あるせーぬ＆そろもん"`、`ヴェルドラ` → `"ヴぇるどら"`）。',
        '  - `rarity`【必須】: ★6通常キャラは `"なし"`、特殊枠は `"スペシャル"`, `"レジェンド"`, `"グランド"`。★5以下は `"5"` 等。',
        '  - ★5以下キャラクターのステータス運用ルール: コトダマンの★5以下は最大レベルがLv.90等のため、画面表示の最大レベル時（Lv.90等）の基礎HP・基礎ATKを `lv_99_hp` / `lv_99_atk` に入力してください。また昇華が存在しないため必ず `no_lv120_flag: true` を指定してください（`status_auto_tf: false`、Lv.120ステータスは省略）。',
        '  - `status_auto_tf`【重要・Lv.120手動入力フラグ】: **Lv.120の画像またはLv.120のパラメータ（`lv_120_hp` / `lv_120_atk`）が渡された場合のみ `true`** に設定してください。Lv.99のステータスのみが渡された場合（Lv.120数値が未入力の場合）は自動計算させるため **必ず `false` または省略** してください。',
        '  - `event` / `sub_event` / `guerilla_root`: 【ユーザー指定により付与】推測や画像単体で勝手に付与せず、原則としてユーザーからの指定があった場合のみ付与してください（指定がない場合は省略または空配列 `[]`）。付与時は日本語名（例: `["エヴァンゲリオンコラボ第3弾"]`）で指定可能。既存確認は `get_terms(taxonomy: "event", search: "キーワード")` を使用。入手区分別のイベント階層基準・周年紐付けストーリー・雛形作成ルール（タイトルに「雛形」の2文字を含める）はリソース `kotodaman://guide/character-entry`（`documents/mcp/character-entry-guide.md`）を参照してください。',
        '  - `available_moji_loop`【最重要・見落とし厳禁】: **初期使用可能文字（最大6文字）のみを指定し、画面に表示されている濁音・半濁音（「こ」と「ご」、「は」と「ば」と「ぱ」等）や小文字（ぁ/ぃ/ぅ/ぇ/ぉ/ゃ/ゅ/ょ）を1つも見落とさずすべて含めてください**。コトダマンDBでは清音と濁音・半濁音・小文字はそれぞれ独立した別文字タームとして扱われるため、「こ」だけ入れて「ご」を落とすミスに厳重注意してください（とくせい1・2や祝福の追加文字は `auto_input` 側で自動生成されるためここには含めない）。',
        '  - `same_character`【グループ関連キャラの絶対ルール】: モードシフト・変身・トークン等で同一グループとなるキャラは、**①必ず自身も含めること**、**②同じグループ全員で完全に同じ順番に入力すること**（例: AがBにモードシフトしトークンCを生み出す場合、A・B・C全員に `[AのID, BのID, CのID]` の順で入力）。`create_draft` 時点で自身のIDが未確定の場合は自身の位置に `"self"` を指定するか、全員の下書き作成後に `update_draft` で全員同じ配列を設定してください。',
        '  - 【後追い直接更新パイプライン（`relation_patches`・複数形態の標準手順）】: 複数キャラを同時作成できないため、①まず A・B・C 各キャラを通常の `create_draft` で作成（Aのすごわざ・とくせい文言から空のトークン/モードシフト骨格行が生成される）→ ②全 `post_id` 確定後、各キャラに `preview_draft(post_id)` → `update_draft` で `basic_fields.same_character` と **`relation_patches`**（`sugowaza_tokens` / `trait_mode_shifts` / `blessing_mode_shifts` / `ex_blessing_mode_shifts`）を送り、既存の攻撃・ギミック・祝福行を壊さずに `related_token` / `related_form` / `relation_ship` だけを直接入力してください（行インデックスは `get_draft` の `computed.sugowaza_tokens` / `computed.trait_mode_shifts` / `blessing` で確認可能。単一行なら省略自動特定も可）。',
        '  - 【絵違いモードシフト（`another_image`）のルール】: ゲーム内テキスト上では絵違いを見分けられないため、**ユーザーから「絵違いで〇〇という名前のキャラがいます」等と明示的に指示された場合のみ**、`basic_fields.another_image_name` に絵違いキャラ名を設定し、祝福・EX祝福側で `relation_ship: "another_image"`（`items` の `type: "mode_shift"` または `relation_patches`）を設定してください（推測禁止・とくせい1/2では不可）。',
        '  - 【変身後キャラクターのルール】: 変身後キャラクターのゲーム内とくせい欄には、通常「変身」に関する文言は表示されません。変身後キャラには `same_character` に変身前・変身後を同順で設定してください（必要に応じて `relation_patches.trait_mode_shifts` 等で `relation_ship: "after_transform"` を追加することも可能です）。',
        '  - `auto_input` には、わざ・すごわざ・とくせい・リーダー・祝福（`auto_input_blessing` / `auto_input_ex_blessing`）・コトワザ（`auto_input_kotowaza`）のゲーム内説明文（または構造化オブジェクト）を渡す。',
        '  - 【コトワザ自動入力（`auto_input_kotowaza`）のルール（最大5件: 0凸〜4凸）】:',
        '    - **0凸〜4凸の発動条件・効果を連番の配列形式** `[{"condition": "...", "effect": "..."}, ...]` で指定します（オブジェクト `{"levels": [...]}` / `{"0": {...}}` / JSON文字列も許容）。',
        '    - **重要**: インデックス `0〜4` がそのまま `0凸〜4凸` に対応し、条件・効果ともに空の行は詰められるため、必ず `0凸` から途切れなく連番で入力してください（飛び番にしないこと）。',
        '    - 倍率が推測値の場合は `basic_fields.koto_magnification_estimate_tf: true` を明示してください。詳細はリソース `kotodaman://guide/kotowaza`（`documents/mcp/kotowaza-guide.md`）を参照してください。',
        '  - 【祝福・EX祝福の自動入力ルール（重要: 上限最大8項目）】:',
        '    - `auto_input_blessing`（通常祝福）および `auto_input_ex_blessing`（EX祝福）は、以下の2つの形式で指定できます（最大8項目まで）：',
        '      1. 【新形式（推奨）】トークン・自由入力混在の並び順配列形式（`items`）：',
        '         `{"items": [{"type": "token", "token": "hp_up"}, {"type": "token", "token": "attr_killer", "target": "火"}, {"type": "token", "token": "gimmick_super_change", "point": 150}, {"type": "free", "point": "20", "text": "ドロー時に味方のATKを少し強化"}]}`',
        '         ※非レベル制（`point_pattern: "single"`）のトークン（特にギミック耐性・スーパーギミック耐性）は、必要ポイントがキャラにより異なる（20 / 60 / 70 / 150 / 200 等）ため、画面表示の必要ポイントが20以外の場合は必ず `point` を指定してください（省略時は20pt）。',
        '         ※利用可能トークン一覧、テンプレート構成、入力スキーマの詳細は `get_blessing_schema` ツール（またはリソース `kotodaman://schema/blessing`）で取得できます。',
        '      2. 【旧形式】テンプレート＋個別行形式：',
        '         `{"template": "pattern_1", "attrs": ["火", "水"], "species": ["神", "魔"], "rows": [{"point": "20", "text": "ドロー時に味方のATKを少し強化"}]}`',
        '    - 【最重要】`free`（旧形式の `rows`）は非レベル制専用です。HP/ATK基礎値UP、各種キラー、属性軽減などのレベル制とくせいは、必ずテンプレートまたはトークンで指定してください（`free` で point 省略時は非レベル制 single/20pt になるため、レベル制を free で入れてはいけません）。',
        '    - `attrs` と `species` はキャラ自身の属性・種族ではなく、**キラー対象の属性・種族（配列形式、2つ以上可）** を指定します。',
        '    - `get_place` に基づくタイプ判定：',
        '      1. 通常のガチャキャラ（`get_place: "gacha"`）：原則としてタイプ1（`template` + `attrs` + `species`）または新形式 `items` を使用します。タイプ1とタイプ2（`rows`：非レベル制の個別祝福とくせい）の両方を持つキャラでユーザーから事前指定がない場合は、**まずタイプ1のみを入力して下書きを作成し、タイプ2の入力有無をユーザーへ確認**してください。',
        '      2. 降臨キャラ等（`get_place: "other"`）：タイプ2（`rows` または新形式 `items`）を使用します。',
        '    - `update_draft` 時の更新・追記の使い分け：省略時デフォルトは `replace_existing: false`（既存の祝福・スキル行を残して末尾に追記）です。既存行を追記ではなく上書き（置換・入れ直し）したい場合は、必ず **`"replace_existing": true`** を明示指定してください。',
        '    - スクリーンショットの祝福アイコンの並び順と `template` 名の対応関係は `kotodaman://guide/character-draft`（`documents/mcp/character-draft-guide.md`）の対応表を参照してください。',
        '  - 【監査メタデータ・人間確認フラグ】:',
        '    - `evidence`: OCRテキスト抽出箇所の根拠や確信度等を構造化したオブジェクト（最大16KB）。`preview_draft` 時に渡すと `_koto_mcp_audit` に記録されます。',
        '    - `human_approved`: 入手方法など疑問点について人間（ユーザー）の確認・承認を得たことを示すフラグ。確認完了後に `true` を渡してください。',
        'Step 3 (`preview_draft` 一括実行): 抽出した `character_name`, `basic_fields`, `auto_input` を一度で `preview_draft` に渡し、`preview_hash` を取得する（※`validate` はキャッシュせず検証のみを行うツールです。作成フローでは必ず `preview_draft` を使用してください）。',
        'Step 4 (`create_draft` / `update_draft` 最小引数実行): 直前の `preview_draft` 成功後、`create_draft` には `preview_hash` と `idempotency_key` の2項目のみ（`update_draft` は加えて `post_id`）を渡す。サーバー側の30分キャッシュから入力一式が自動復元されるため、`basic_fields` や `auto_input` を重複送信しないでください。',
        '',
        '【test_mode の重要な注意（非ドライラン・デバッグ専用）】',
        '- `test_mode: true` は開発・デバッグ専用のフラグです（通常運用時は常に false または省略）。',
        '- 【警告】`test_mode: true` はドライラン（保存抑止）ではありません！`create_draft` や `update_draft` に指定しても実際に投稿が作成・更新されます。保存を伴わない事前検証には必ず `preview_draft` または `validate` を使用してください。',
        '',
        '【エラー時の対応】',
        '- `VALIDATION_FAILED` を受けた場合は、エラー箇所（`missing_fields` / `invalid_fields`）のみを最大3回まで読み直して修正し、3回で解決しない場合は処理を停止して人間に確認を求めてください。',
    ]);
}

function koto_mcp_workflow_guide_data()
{
    return [
        'summary' => 'スクリーンショットからキャラクター下書き（draft）を作成する標準手順とフィールド規則',
        'test_mode_warning' => 'test_modeはデバッグ専用フラグです。create_draft/update_draftに付けても保存は抑止されません（ドライランではありません）。保存を伴わない検証はpreview_draftまたはvalidateを使用してください。',
        'screenshot_handling' => [
            'external_chat_ai' => 'チャット画面に添付されたスクリーンショット画像（複数枚可）から直接文字・数値を読み取る。画面にない値は推測しない。',
            'local_cli_agent' => 'php lib/mcp/tools/prepare_screenshots.php <zip_or_dir> を実行し、生成された contact_sheet.jpg 1枚のみを read_file で読み取る。',
        ],
        'steps' => [
            '0_search_character' => '下書き作成前に search_character(name) で既存キャラクターの有無（重複）を事前確認する。',
            '1_extract' => 'スクリーンショットから character_name, basic_fields（必須: name_ruby, attribute, species, rarity）, auto_input（スキル・とくせい文言）を抽出する。',
            '2_term_resolution' => 'attribute, species, rarity, affiliation, available_moji_loop は日本語名（例: "水", "神", "なし", [{"available_moji": "い"}]）で指定可能（サーバー側でタームIDに自動解決）。未知の所属グループ等を確認する場合のみ get_terms(taxonomy, search) を使う。event/sub_event/guerilla_rootはユーザー指定により付与する。',
            '3_preview' => 'preview_draft に全データを一括送信し、valid: true と preview_hash を確認する（validate はキャッシュを行わない検証専用）。',
            '4_create_or_update' => 'create_draft には preview_hash と idempotency_key のみ（update_draft は加えて post_id）を渡す。30分キャッシュから自動復元されるため basic_fields / auto_input の再送は不要。',
        ],
        'key_field_rules' => [
            'name_ruby' => '【必須】ひらがな読みのみ。カッコ () / （） 内の文字列は含めない（例: シンジ(決戦) -> しんじ）。& は全角 ＆、伸ばし棒 ー は維持、ヴ はカタカナで入力（例: アルセーヌ&ソロモン -> あるせーぬ＆そろもん、ヴェルドラ -> ヴぇるどら）。',
            'attribute / species / rarity' => '【必須】属性・種族・レアリティ。★6通常は "なし"、特殊枠は "スペシャル" / "レジェンド" / "グランド"、★5以下は数字（"5" 等）。',
            'lv_99_hp / lv_99_atk' => 'Lv.99時点のHP/ATK基礎値。★5以下のキャラクターは画面表示の最大レベル時（Lv.90等）の基礎値をここに入力する（運用ルール）。',
            'status_auto_tf / no_lv120_flag' => '【重要】status_auto_tf は「Lv.120手動入力フラグ」です。Lv.120の画像または lv_120_hp / lv_120_atk が渡された場合のみ true にし、Lv.99画像のみの場合は必ず false（または省略）にして自動計算させてください。★5以下やトークンなど昇華のないキャラは必ず no_lv120_flag: true（status_auto_tf: false）。',
            'hp_chouka / atk_chouka' => 'HPとATKの超化（コエダマ）pt（数値）。スクリーンショットの+〇〇表示または超化欄から読み取って basic_fields に含める。',
            'available_moji_loop' => '【最重要・見落とし厳禁】初期使用可能文字のみを指定する（例: [{"available_moji": "こ"}, {"available_moji": "ご"}]）。画面上の「こ」と「ご」などの濁音・半濁音（か≠が、こ≠ご、は≠ば≠ぱ）およびア行・ヤ行の小文字はそれぞれ独立した別文字タームのため、1つも漏らさずすべて区別して入力すること。とくせい・祝福の追加文字は含めない。',
            'event / sub_event / guerilla_root' => '【ユーザー指定により付与】推測で付与せずユーザー指定時のみ付与する（指定なし時は省略または空配列 []）。イベント・コラボの階層基準、周年紐付けストーリー対応表、雛形タイトル規約（タイトルに「雛形」を含める）の詳細は kotodaman://guide/character-entry を参照。',
            'same_character' => '【必須ルール】①必ず自身も含めること（create_draft時は自身の位置に "self" 指定、または全キャラ作成後に update_draft で全員の投稿IDを指定）、②同じグループ全員で完全に同じ順番に入力すること（例: A→Bモードシフト+トークンCなら、A・B・C全員が [AのID, BのID, CのID] の順で入力）。他キャラは自動書き換えされないため各キャラへ設定すること。',
            'relation_patches' => '【後追い直接反映パイプライン】複数キャラを同時作成できないため、全キャラの下書き作成後に update_draft / preview_draft(post_id) へ relation_patches ({sugowaza_tokens, trait_mode_shifts, blessing_mode_shifts, ex_blessing_mode_shifts}) を渡すことで、既存の攻撃・ギミック・祝福行を壊さずに related_token / related_form / relation_ship のみを直接入力できる。',
            'another_image (絵違い)' => 'テキスト上では絵違いを見分けられないため、ユーザーから「絵違いで〇〇という名前のキャラがいる」等と明示指示があった場合のみ basic_fields.another_image_name と祝福/EX祝福の relation_ship: "another_image" を設定すること（推測禁止）。',
            'after_transform (変身後)' => '変身後キャラクターのゲーム内とくせい欄には変身文言は出ない。same_character に変身前・変身後を同順で設定し、必要時のみ relation_patches / 構造化入力で after_transform を追加する。',
            'auto_input_blessing / auto_input_ex_blessing' => '【上限最大8項目】新形式 {"items": [...]}（token / free / mode_shift 混在可）または旧形式 {"template": "...", "attrs": [...], "species": [...], "rows": [...]}。重要: ギミック耐性等の非レベル制トークン（point_pattern: single）は画面表示の必要ポイントが20以外（60, 70, 150, 200 等）の場合、token 項目に "point" を必ず明示指定すること（省略時20）。また free は非レベル制専用（レベル制とくせいに使用不可）。update_draft時のデフォルト（replace_existing: false）は追記、上書き（入れ直し）は replace_existing: true を明示指定。',
            'auto_input_kotowaza' => '【最大5件: 0凸〜4凸】配列 [{"condition": "...", "effect": "..."}, ...]（{"levels": [...]} や JSON文字列も許容）。配列インデックス 0〜4 が 0凸〜4凸 に対応するため必ず 0凸から連番で入力すること（飛び番禁止）。倍率未確定時は basic_fields.koto_magnification_estimate_tf: true を指定。詳細: kotodaman://guide/kotowaza。',
            'evidence / human_approved' => 'evidence: OCR抽出根拠オブジェクト（16KB上限、preview_draftで渡す）。human_approved: 入手方法など人間確認承認済みフラグ。',
        ],
        'error_recovery' => 'VALIDATION_FAILED 時は該当項目のみ最大3回まで再確認し、解決しない場合は停止して人間に確認を求める。自動公開は行わない。',
    ];
}

function koto_mcp_resources_list()
{
    return [
        [
            'uri' => 'kotodaman://guide/character-draft',
            'name' => 'コトダマンDB キャラクター下書き作成・運用ガイド',
            'description' => 'スクリーンショットの読み取り方法、basic_fields / auto_input の分類、最短4ステップ手順、禁止事項の完全ガイド（Markdown）',
            'mimeType' => 'text/markdown',
        ],
        [
            'uri' => 'kotodaman://guide/character-entry',
            'name' => 'キャラクター登録基準ガイド（イベント・コラボ・紐付けストーリー・ひらがな・雛形）',
            'description' => 'イベント・コラボの階層基準（ガチャ/降臨/大討伐等）、周年紐付けストーリー対応表、name_ruby表記ルール（＆/ー/ヴ）、雛形タイトル規約（Markdown）',
            'mimeType' => 'text/markdown',
        ],
        [
            'uri' => 'kotodaman://guide/kotowaza',
            'name' => 'コトワザ自動入力（auto_input_kotowaza）ガイド',
            'description' => 'コトワザ（0凸〜4凸）の入力スキーマ、発動条件・効果文言ルール、koto_magnification_estimate_tf の扱い、実戦JSONサンプル（Markdown）',
            'mimeType' => 'text/markdown',
        ],
        [
            'uri' => 'kotodaman://guide/field-manual',
            'name' => 'ACFフィールド別読み取りマニュアル',
            'description' => 'スクリーンショット上のどの箇所を根拠に各フィールドを読み取るかの定義一覧（JSON）',
            'mimeType' => 'application/json',
        ],
        [
            'uri' => 'kotodaman://schema/blessing',
            'name' => '祝福・EX祝福スキーマ＆トークン辞書',
            'description' => 'auto_input_blessing / auto_input_ex_blessing の入力スキーマ、利用可能トークン一覧、テンプレート構成一覧（JSON）',
            'mimeType' => 'application/json',
        ],
    ];
}

/**
 * Markdown 先頭の YAML frontmatter ブロック（--- ... ---）のみを除去する。
 * 本文途中の水平線（---）は除去しない。
 *
 * @param string $markdown
 * @return string
 */
function koto_mcp_strip_yaml_frontmatter($markdown)
{
    $markdown = (string) $markdown;
    if (preg_match('/\A(?:\xEF\xBB\xBF)?---[ \t]*\r?\n.*?\r?\n---[ \t]*(?:\r?\n|\z)/s', $markdown, $matches)) {
        return ltrim(substr($markdown, strlen($matches[0])), "\r\n");
    }
    return $markdown;
}

function koto_mcp_read_resource($uri)
{
    if ($uri === 'kotodaman://guide/character-draft') {
        $guide_path = get_stylesheet_directory() . '/documents/mcp/character-draft-guide.md';
        $text = file_exists($guide_path) ? koto_mcp_strip_yaml_frontmatter((string) file_get_contents($guide_path)) : koto_mcp_instructions_text();
        return [
            'contents' => [
                [
                    'uri' => $uri,
                    'mimeType' => 'text/markdown',
                    'text' => $text,
                ],
            ],
        ];
    }
    if ($uri === 'kotodaman://guide/character-entry') {
        $guide_path = get_stylesheet_directory() . '/documents/mcp/character-entry-guide.md';
        $text = file_exists($guide_path)
            ? koto_mcp_strip_yaml_frontmatter((string) file_get_contents($guide_path))
            : 'イベント・コラボの基準、周年紐付けストーリー、キャラ名（ひらがな: 全角＆・伸ばし棒ー・カタカナヴ）、雛形タイトル規約（タイトルに「雛形」の2文字を含める）のガイドファイルが未配置です。';
        return [
            'contents' => [
                [
                    'uri' => $uri,
                    'mimeType' => 'text/markdown',
                    'text' => $text,
                ],
            ],
        ];
    }
    if ($uri === 'kotodaman://guide/kotowaza') {
        $guide_path = get_stylesheet_directory() . '/documents/mcp/kotowaza-guide.md';
        $text = file_exists($guide_path)
            ? koto_mcp_strip_yaml_frontmatter((string) file_get_contents($guide_path))
            : 'コトワザ自動入力（auto_input_kotowaza）は 0凸〜4凸 の {"condition": "...", "effect": "..."} 配列（最大5件）で指定してください。';
        return [
            'contents' => [
                [
                    'uri' => $uri,
                    'mimeType' => 'text/markdown',
                    'text' => $text,
                ],
            ],
        ];
    }
    if ($uri === 'kotodaman://guide/field-manual') {
        return [
            'contents' => [
                [
                    'uri' => $uri,
                    'mimeType' => 'application/json',
                    'text' => wp_json_encode(koto_mcp_field_manuals(), JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT),
                ],
            ],
        ];
    }
    if ($uri === 'kotodaman://schema/blessing' || $uri === 'koto://blessing-schema') {
        $data = function_exists('koto_mcp_blessing_schema') ? koto_mcp_blessing_schema(true) : [];
        return [
            'contents' => [
                [
                    'uri' => $uri,
                    'mimeType' => 'application/json',
                    'text' => wp_json_encode($data, JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT),
                ],
            ],
        ];
    }
    return new WP_Error('RESOURCE_NOT_FOUND', 'Requested resource was not found.', ['status' => 404]);
}

function koto_mcp_prompts_list()
{
    return [
        [
            'name' => 'character_draft_from_screenshots',
            'description' => '添付されたスクリーンショットからコトダマンDBのキャラクター下書きを作成する標準プロンプト',
            'arguments' => [
                [
                    'name' => 'character_name_hint',
                    'description' => 'キャラクター名のヒント（省略可・画像から読み取る場合は不要）',
                    'required' => false,
                ],
            ],
        ],
    ];
}

function koto_mcp_get_prompt($name, $arguments = [])
{
    if ($name !== 'character_draft_from_screenshots') {
        return new WP_Error('PROMPT_NOT_FOUND', 'Requested prompt was not found.', ['status' => 404]);
    }
    $hint = is_array($arguments) && !empty($arguments['character_name_hint'])
        ? "\n対象キャラクター名ヒント: " . sanitize_text_field((string) $arguments['character_name_hint'])
        : '';
    return [
        'description' => 'スクリーンショットからキャラクター下書きを作成する手順指示',
        'messages' => [
            [
                'role' => 'user',
                'content' => [
                    'type' => 'text',
                    'text' => koto_mcp_instructions_text() . $hint . "\n\n添付されたスクリーンショットから情報を読み取り、`preview_draft` で検証した上で `create_draft` を実行し、作成された下書きの `edit_url` を提示してください。",
                ],
            ],
        ],
    ];
}
