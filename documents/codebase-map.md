---
type: map
title: コトダマンDB コードマップ＆システムアーキテクチャ
description: テーマ全体のシステム構成図、ディレクトリ・ファイル責務マップ、機能追加時の変更連動チェックリスト。
tags: [architecture, codebase-map, checklist, workflow]
status: stable
---

# コトダマンDB コードマップ＆システムアーキテクチャ（AI時短リファレンス）

> [!NOTE]
> * ドキュメント全体の入口・OKF更新方針は **[documents/index.md](index.md)** を参照してください。
> * `_spec_json` スキーマ・歴史的タイポ・祝福キー規則は **[spec.md](spec.md)**、各ファイル固有の制約・背景メモは該当 PHP ファイル内のコメントを参照してください。


本書は、コトダマンDB（`cocoon-child-master`）の全体アーキテクチャ、データフロー、ファイル責務、および機能追加時の「変更連動チェックリスト」を網羅したリファレンスマニュアルです。
AIエージェントおよび開発者が、手探りのファイル探索（grep / find の繰り返し）を行わず、最小の手数で目的のコードへ到達・編集できるようにすることを目的としています。

---

## 1. システムアーキテクチャ＆データフロー

コトダマンDBは、**ACF/MCP等によるデータ入力** → **`koto-calc.php` による構造化（`_spec_json` 生成）** → **検索用JSON平坦化 / 詳細画面描画** というパイプラインで構築されています。

### ① 全体データフロー図

```mermaid
flowchart TD
    subgraph DataInput ["1. データ登録・編集レイヤー"]
        ACF_UI["ACF通常編集画面<br/>(wp-admin)"]
        ACF_Custom["DBエディタ画面<br/>(lib/acf/acf-editor.php)"]
        AutoInput["文言自動入力 Ajax<br/>(lib/acf/auto-input/)"]
        MCP_Server["MCPサーバー (AIスクショ入力)<br/>(lib/mcp/)"]
    end

    subgraph DataProcessing ["2. 計算・構造化レイヤー (核)"]
        SaveHook["acf/save_post フック<br/>(on_save_character_specs)"]
        KotoCalc["lib/koto-calc.php<br/>get_character_spec_data()"]
        DamageCalc["lib/koto-damage-rate-calc.php<br/>火力指数計算"]
        SpecJSON[("ポストメタ: _spec_json<br/>(キャラクター全スペックJSON)")]
    end

    subgraph SearchLayer ["3. 検索インデックス・エンジンレイヤー"]
        JsonReformer["lib/character-search/koto-json-reformer.php<br/>koto_format_character_search_row()"]
        SearchJSON[("all_characters_search.json<br/>(平坦化された検索用キャッシュ)")]
        SearchEngine["lib/character-search/search-engine.js<br/>(クライアントサイド高速検索エンジン)"]
        SearchForm["lib/character-search/searchform-content.php<br/>(階層型検索モーダルUI)"]
    end

    subgraph DisplayLayer ["4. フロント表示レイヤー"]
        SingleChara["single-character.php<br/>(キャラ詳細個別ページ)"]
        KotoDisplay["lib/koto-display.php<br/>(カード・すごわざ・祝福HTML生成)"]
        ModalDisplay["lib/koto-modal-displayer.php<br/>(協力者募集モーダル)"]
        DBTop["page-db-top.php<br/>(DBトップページ)"]
    end

    %% データ入力から保存へ
    ACF_UI --> SaveHook
    ACF_Custom --> SaveHook
    AutoInput --> ACF_Custom
    MCP_Server --> ACF_Custom
    MCP_Server --> SaveHook

    %% 保存処理と構造化
    SaveHook --> KotoCalc
    KotoCalc --> DamageCalc
    DamageCalc --> KotoCalc
    KotoCalc -->|保存| SpecJSON

    %% 検索用JSON生成
    SpecJSON --> JsonReformer
    JsonReformer -->|出力・更新| SearchJSON
    SearchJSON --> SearchEngine
    SearchForm --> SearchEngine

    %% 詳細表示
    SpecJSON --> SingleChara
    SpecJSON --> KotoDisplay
    KotoDisplay --> SingleChara
```

---

## 2. ディレクトリ＆ファイル責務マップ

### ① 計算・データ構造化（コアロジック）
| ファイルパス | 責務・主要関数 | 備考 |
| :--- | :--- | :--- |
| `lib/koto-calc.php` | **最重要ファイル**。`get_character_spec_data($post_id)` によりACFの全データを読み込み、わざ・すごわざ・リーダー・とくせい・祝福・EX祝福・火力指数を解析して構造化配列を返却。`on_save_character_specs()` で `_spec_json` に保存。 | 新規ステータスやタグ追加時は必ずここを修正 |
| `lib/koto-damage-rate-calc.php` | わざ・すごわざの火力指数（ATK倍率・キラー・バフデバフ）を算出する計算エンジン。 | `koto-calc.php` から呼び出し |
| `lib/koto-variables.php` | 属性、種族、状態異常、とくせい検索タグの日本語名マッピング（`koto_get_trait_search_label_map()`）等の定数定義。 | 検索タグ新設時にラベルを追記 |
| `lib/koto-helpers.php` | 全域で使われる共通ユーティリティ（文字列処理、配列整形等）。 | |
| `lib/koto-same-character.php` | 同キャラクター判定・インデックス管理。`name_ruby` ＋ `same_character_name` 統合、単体キャラ Union-Find 推移エイリアス（タッグ連鎖爆発防止）、`event` スラッグ `collaboration` 直下子タームIDによるコラボ作品別分離、`_koto_same_char_key` とバージョン付き Transient キャッシュの同期・一括構築（チャンクSQL `LIMIT 500`）。 | `functions.php`・`koto-calc.php`・`single-character.php`・`koto-json-reformer.php` と連携 |

### ② キャラクター検索モジュール（`lib/character-search/`）
| ファイルパス | 責務・主要関数 | 備考 |
| :--- | :--- | :--- |
| `koto-json-reformer.php` | `_spec_json` から検索用JSON（`all_characters_search.json`）の行データ（`waza_t`, `sugo_t`, `trait1_en`/`jp`, `blessing_en`/`jp` 等）へ平坦化・正規化する関数群。 | 検索タグ正規化 `koto_normalize_trait_search_slug()` を含む |
| `search-engine.js` | クライアントサイド検索エンジンのエントリ・オーケストレーター（イベント登録、検索実行制御、`window.KotoSearchCore` 公開）。実ロジックは `engine/` 配下の各モジュールへ分割。 | 読み込み順の正本は `engine/modules.json` |
| `engine/*.js` | 検索エンジン分割モジュール群（`search-state.js`, `search-utils.js`, `leader-matcher.js`, `search-filter.js`, `search-sorter.js`, `search-renderer.js`, `url-sync.js`, `search-analytics.js`）。 | `modules.json` で順列管理。`url-sync.js` が短縮URL双方向変換を担当 |
| `chara-list-functions.php` | 検索結果テーブルの列定義（`koto_get_column_config()`）や、表示項目トグルチェックボックスの生成。 | 新規列追加時はここへ設定追加 |
| `searchform-content.php` | 検索モーダルのHTMLマークアップ（属性、種族、状態異常、階層型とくせいチェックボックス等）。 | チェックボックス追加時はここ（`action="/character/"`） |
| `searchform.js` / `.css` | 検索モーダルのUI制御（階層チェックボックスのTri-State連動、タブ切り替え、開閉アニメーション、短縮URL生成・他ページ検索遷移時のGA4着地マーカー保存）。 | |
| `test-search-engine.js` | `search-engine.js` の回帰・等価性・XSS・性能検証用 Node.js テストスクリプト。 | 検索改修時に実行 |
| `test-search-analytics.js` | GA4検索分析イベントおよび短縮URL・後方互換復元の単独実行可能 Node.js テスト。 | `all_characters_search.json` 不要で実行可能 |
| `koto-search.php` | `/character/` 検索ルーティング（公開クエリ変数衝突抑止・メインクエリ軽量化）、新旧URL正規化・短縮URL構築（`koto_build_character_search_url`）、旧URL `/?post_type=character` からの301リダイレクト、SEO制御（クエリなし `index` / 検索クエリあり `noindex, follow`）。 | |
| `koto-taxonomy-sync.php` | タクソノミーターム変更時に `_spec_json` 内の該当キーを連動更新するフック。 | |

> [!NOTE]
> **検索URL仕様（`/character/` ＋ 短縮クエリ）**:
> * ベースURLは `/character/`（クエリなし＝`index, follow`、検索・ソートクエリあり＝`noindex, follow`）。旧 `/?post_type=character&...` は 301、タクソノミーURL（`/attribute/fire/` 等）は 302 で短縮URLへリダイレクト。
> * 配列パラメータはカンマ区切り（`attr=fire,heaven`, `species`, `rarity`, `gimmick`, `group`, `event`, `quest`, `acq`, `axis`, `pri`, `skill`, `skill_scope`, `trait`, `trait_scope`）、AND/OR切替は `*_rel`（`attr_rel=AND` 等）、単一値は `s`, `char`, `char_mode`, `cv`, `t_res`、ソートは `sort` / `order`。
> * 親子連動タクソノミー（`group`, `event`, `quest`, `l_grp`, `lcN_grp`）は親チェックボックスが完全選択されている場合に子孫スラッグをURLから省略し、復元時・SSR初期同期時およびOGP画像生成フィルタ（`lib/ogp/ogp-search.php`）で親から子孫を展開する（`parent_sync => false` の `gimmick`/`rarity` や名前なし親の `skill`/`trait` は対象外）。
> * リーダー検索は `l_tgt=all` / `l_attr` / `l_spe` / `l_grp`, `l_rel`, `l_hp`, `l_atk`, `l_st=burn:100,sleep`, `l_oth=crit_rate:50,exp_up`, 追加条件 `lc0=chara_num&lc0_spe=god&lc0_v=4`（`_attr` / `_spe` / `_grp` / `_tgt` / `_v` / `_txt`）へ短縮。読み取り側（`url-sync.js` / `koto-search.php` / `ogp-endpoint.php`）は旧 `tx_*`・`leader_*` 形式も後方互換で解釈する。

### ③ ACF自動入力モジュール（`lib/acf/auto-input/`）
| ファイルパス | 責務・主要関数 | 備考 |
| :--- | :--- | :--- |
| `acf-auto-input-ajax.php` | 自動入力のAjaxエンドポイント（`wp_ajax_koto_auto_input_parse`）。 | 入力受取・レスポンス返却 |
| `acf-auto-input-blessing.php` | 祝福・EX祝福のゲーム内文言を解析し、文字追加・すごわざ条件追加・とくせい行を構築。 | `AUTO_INPUT_GUIDELINES.md` 参照 |
| `acf-auto-input-blessing.php` | 祝福・EX祝福のゲーム内文言を解析し、文字追加・すごわざ条件追加・とくせい行を構築。 | `documents/blessing-token-guide.md` 参照 |
| `acf-auto-input-parsers.php` | 通常わざ・すごわざ・リーダー・通常とくせいの文言パースエンジン。 | 句点分割・丸数字分割・正規表現 |
| `acf-auto-input-helpers.php` | CSV対応表のロード、文言正規化（全角半角、濁点等）、類似度判定。 | |
| `acf-auto-input-wp-acf.php` | 解析結果の配列を ACF PRO の `field_xxxxxx` キー形式に変換し、DB保存・下書き保存を実行。 | サブフィールド競合防止の要 |
| `AUTO_INPUT_GUIDELINES.md` | 自動入力の文言解析仕様、シフトタイプ、CSVマッピング記法マニュアル。 | ルール変更時に必読 |
| `documents/blessing-token-guide.md` | 祝福トークン定義、レアリティ値、所属連動、逆抽出CLIマニュアル。 | トークン追加時に必読 |
| `lib/ゲーム内文言ーACF-対応表.csv` | ゲーム内文言とACFフィールド値のマッピングマスターデータ。 | |

### ④ 専用DBエディタ（`lib/acf/`）
| ファイルパス | 責務・主要関数 | 備考 |
| :--- | :--- | :--- |
| `acf-editor.php` | コトダマンDB専用のACF編集画面テンプレート。文字入力欄、わざ・すごわざタブ、とくせい・祝福リピーターUIを描画。 | |
| `acf-editor.js` / `.css` | 専用エディタのDOM制御、ショートカット（並べ替え/行追加）、`beforeunload` 自動保存。 | |
| `acf-auto-input.js` | 専用エディタ上の「自動入力」ボタン、文言貼り付けモーダル、Ajax送信・フォーム反映。 | |

### ⑤ MCPサーバー（`lib/mcp/`）
| ファイルパス | 責務・主要関数 | 備考 |
| :--- | :--- | :--- |
| `loader.php` | MCP全モジュール統一ローダー（`functions.php` から読み込み）。 | `auth/` → `protocol/` → `portal/` |
| `auth/mcp-core.php`, `mcp-auth.php`, `mcp-oauth.php` | コア基盤、Bearer/App Password認証、OAuth 2.1（CIMD / DCR / Static Confidential Client / RFC 8707 `aud` / SEP-835）。 | 保護記事ID・準備中画像URLの正本 |
| `protocol/server.php` | Model Context Protocol（MCP）JSON-RPC 2.0 サーバー（`2025-11-25` ネゴシエーション、バッチ、CORS/Origin、エラー変換）。 | 全10ツール配信 |
| `protocol/mcp-tools.php` | MCPツールのディスパッチ（`preview_draft`, `create_draft`, `update_draft`, `validate`, `search_character`, `get_blessing_schema` 等・Annotations・`get_terms` ページング）。 | |
| `protocol/mcp-schema.php` | ACFフィールドスキーマ動的生成、祝福・EX祝福スキーマ＆トークン辞書生成（`koto_mcp_blessing_schema`）。 | |
| `protocol/mcp-draft.php` | 下書き（Draft）の生成・更新・バリデーションロジック、雛型記事保護チェック。 | |
| `protocol/mcp-resources.php` | MCPクライアント向けドキュメント・スキーマ（`kotodaman://guide/...`）の配信。 | |
| `protocol/post-mcp.php` | REST API 全8ルート（`/mcp/openapi.json`, `/mcp/schema`, `/mcp/terms`, `/mcp/characters/search`, `/mcp/draft/preview`, `/mcp/character-draft`, `/mcp/draft/{id}`）。 | |
| `portal/mcp-admin.php` | 管理画面「ユーザー > MCP利用者管理」（`_koto_mcp_approved` 承認・剥奪、Static Client発行管理）。 | ロール昇降格は廃止済み |
| `portal/mcp-collaboration-page.php` | 協力者ポータル共通描画（`collaboration-page.php` および `[koto_collaborate_portal]`）、メール認証付き `checker` 登録、チェック・倍率調査導線（`.css`）。 | `checker` 登録・チェック実績と連動 |
| `tools/prepare_screenshots.php` | スクショ画像の一括トリミング・タイル結合スクリプト（`contact_sheet.jpg` 生成）。 | |
| `tests/test-mcp-*.php` | 権限・OAuthリフレッシュ・互換拡張テストスクリプト群。 | |

### ⑥ フロント表示レイヤー
| ファイルパス | 責務・主要関数 | 備考 |
| :--- | :--- | :--- |
| `single-character.php` | キャラクター個別詳細ページ。基本情報、わざ・すごわざ・とくせい・祝福カードのレイアウト。 | |
| `lib/koto-display.php` | `_spec_json` を元にすごわざHTML（`get_koto_sugowaza_html`）や祝福カードHTML（`get_koto_blessing_card_html`）を生成。 | 表示系マークアップの集約先 |
| `lib/koto-modal-displayer.php` | 未ログイン閲覧者向けに情報提供・作業協力のお願い（未入力一覧・Discord参加）モーダルをフッター（`wp_footer`）に出力。 | 協力者募集専用モーダル |
| `style-character-detail.css` | キャラクター詳細ページの専用スタイルシート（インラインスタイル禁止）。 | |
| `style-character-search.css` | キャラクター検索画面の専用スタイルシート。 | |

### ⑦ 補助・管理系ツール（`lib/`）
| ファイルパス | 責務・主要関数 | 備考 |
| :--- | :--- | :--- |
| `lib/image-setter/` | キャラクター画像紐付けツール（進化後、進化前、絵違い、アイキャッチ）。Ajaxページネーション `LIMIT 60`。 | 準備中画像除外・`_thumbnail_id` 連動の正本 |
| `lib/term-setter/` | タクソノミー（所属、グループ等）一括設定ツール。 | |
| `lib/missing-info-characters.php` | 画像や情報が未設定のキャラクターを抽出・一覧表示する管理機能。 | |
| `lib/media-functions.php` | 画像アタッチメントの未紐付け判定、アイキャッチ更新補助。 | 未使用画像3フィールド定義の正本 |
| `lib/admin/acf-bulk-manager/` | 管理者専用トップレベルメニュー「ACF一括管理」（DBエディタ直下、`manage_options` 専用、`loader.php`, `acf-bulk-registry.php`, `acf-bulk-admin.php` / `.css` / `.js`）。3タブ構成（ACF標準UIでのフィールド編集・同期／差分マトリクス・プリセット）で、わざ系（3箇所）・とくせい系（6箇所）への非破壊一括反映・和集合マージ・固有保護に対応。 | バックアップを `uploads/koto-acf-backups/` へ作成後、DB＋`acf-json` 同時反映 |
| `lib/ogp/` | X(Twitter)等SNS向けOGPサムネイル動的生成＆管理画面「メディア > サムネ生成 (OGP/YT)」モジュール（`loader.php`, `ogp-search.php`, `ogp-image.php`, `ogp-endpoint.php`, `ogp-hooks.php`, `ogp-admin.php` / `.css` / `.js`）。 | `6:5`画像最適化・レアリティ優先ソート・`1200×630` / `1280×720`対応 |

---

## 3. 定番タスク別「変更連動チェックリスト」（AI最速変更手順）

AIが特定の機能変更や追加を指示された際、手探りせず以下の順序でファイルを編集してください。

### 【タスクA】キャラクターに新規フィールド（ステータス・タクソノミー等）を追加する場合
連動するファイルは **6箇所** です：

```mermaid
flowchart LR
    F1["1. single-character.php<br/>(詳細画面マークアップ)"] --> F2["2. lib/koto-calc.php<br/>(_spec_json生成にキー追加)"]
    F2 --> F3["3. koto-json-reformer.php<br/>(検索JSON行に項目追加)"]
    F3 --> F4["4. chara-list-functions.php<br/>(列定義 config に追加)"]
    F4 --> F5["5. search-engine.js<br/>(filter判定・td描画・動的列)"]
    F5 --> F6["6. koto-taxonomy-sync.php<br/>(ターム変更連動※タクソノミー時)"]
```

1. **詳細画面（`single-character.php`）**:
   - 既存の項目（例: 「実装イベント」）のマークアップ（`<dl class="spec-row"><dt>...</dt><dd>...</dd></dl>`）を踏襲。未設定時は `if (!empty($val)):` で非表示。
2. **スペック生成（`lib/koto-calc.php`）**:
   - `get_character_spec_data($post_id)` の `$data` 配列に初期値キーを追加。
   - ACFから値を取得して格納（ハイフン/アンダースコア両対応）。
3. **検索用JSON整形（`lib/character-search/koto-json-reformer.php`）**:
   - `koto_format_character_search_row($spec)` で `$spec` から取り出し、行配列へ追加。
4. **検索テーブル列定義（`lib/character-search/chara-list-functions.php`）**:
   - `koto_get_column_config()` に列定義を追加（`label`, `class`, `related_filters => ['tx_xxx', 'tx_xxx[]']`, `show => false`）。
5. **検索エンジン＆フィルター（`lib/character-search/engine/`）**:
   - `search-filter.js`（`prepareSearchIndex` / `collectSearchState` / `filterCharacterList`）で対象プロパティを評価。
   - `search-renderer.js` の `createCharacterRowHtml` の `<td>` に出力（列順序を config と厳密一致）、`updateDynamicColumns()` の自動列表示連動を確認。
   - `url-sync.js` / `search-analytics.js` に必要に応じてパラメータ・計測項目を追加。
6. **タクソノミー同期（`lib/character-search/koto-taxonomy-sync.php`）**:
   - タクソノミーの場合、スラッグ変更時に `_spec_json` も同期更新されるよう配列に追加。

---

### 【タスクB】とくせい・スキルの検索項目（新規タグ・数値分け）を追加する場合
連動するファイルは **5箇所** です：

1. **仕様ドキュメント（`documents/spec.md`）**:
   - 正規化タグ一覧（canonical slug）に新設タグ（プレフィックス抜きのスラッグ。例: `other_combo_plus_1`）を追記。
2. **スペック生成・タグ抽出（`lib/koto-calc.php`）**:
   - とくせい解析ループでサブタイプや数値を判定し、`$target_tags` にタグ（例: `'trait_' . $t_type . '_combo_plus_1'`）を追加。
3. **検索用JSON正規化（`lib/character-search/koto-json-reformer.php`）**:
   - `koto_normalize_trait_search_slug($trait)` で同様に数値を判定し、正規化スラッグ（例: `$canonical_type . '_combo_plus_1'`）を `$slugs[]` に追加。
4. **日本語ラベル定義（`lib/koto-variables.php`）**:
   - `koto_get_trait_search_label_map()` にスラッグと日本語表示名（例: `'other_combo_plus_1' => 'コンボ＋1'`）を追記。
5. **検索フォームUI（`lib/character-search/searchform-content.php`）**:
   - 該当モーダル内の `.tag-children` にチェックボックス（例: `<input type="checkbox" name="tx_trait_tags[]" value="trait_other_combo_plus_1"> コンボ＋1`）を配置。親要素のTri-Stateに自動連動。

---

### 【タスクC】検索結果一覧テーブルに新規列・ソート項目を追加／表示制御する場合
連動するファイルは **3箇所** です：

1. **検索テーブル列定義（`lib/character-search/chara-list-functions.php`）**:
   - `koto_get_column_config()` に列定義を追加（`label`, `class`, `related_filters => ['tx_xxx', ...]`, `show => false` 等）。
   - 必要に応じて表示項目切り替え用チェックボックスの初期状態を設定。
2. **検索エンジン＆テーブル描画（`lib/character-search/engine/`）**:
   - `search-renderer.js` の `createCharacterRowHtml` の `<td>` に出力（列の出力順序を `koto_get_column_config()` の定義順と厳密一致させる）。
   - ソート対象にする場合は `search-sorter.js` の `getSortValue()` / `sortCharacters()` に比較ロジックを追加。
   - `search-renderer.js` の `updateDynamicColumns()` による自動列表示連動を確認。
3. **スタイルシート（`style-character-search.css`）**:
   - 追加した列の幅（`width` / `min-width`）、文字揃え（`text-align`）、レスポンシブ時の折り返しをスタイル定義。

---

### 【タスクD】キャラクター詳細ページに新規UIコンポーネント・カードを追加・改修する場合
連動するファイルは **4箇所** です：

1. **スペック生成・データパース（`lib/koto-calc.php`）**:
   - ACFから値を取得し、構造化して `_spec_json` に含める（必要に応じて）。
2. **HTML生成コンポーネント（`lib/koto-display.php`）**:
   - 表示用マークアップを生成するヘルパー関数（例: `get_koto_xxx_html()`）を実装。
3. **詳細ページテンプレート（`single-character.php`）**:
   - 適切なセクション（基本情報、わざ・すごわざ、とくせい、祝福等）に配置。未設定時の `if (!empty($val)):` ガードを徹底。
4. **専用スタイルシート（`style-character-detail.css`）**:
   - カードや要素のスタイルを定義（**インラインスタイル `style="..."` や `<style>` の直接記述は禁止**）。

---

### 【タスクE】火力指数の計算ロジック（新キラー・倍率・バフ）を修正・拡張する場合
連動するファイルは **4箇所** です：

1. **火力計算エンジン（`lib/koto-damage-rate-calc.php`）**:
   - `calculate_character_firepower()` やキラー倍率・バフ計算ロジックに新しい係数や判定を追加。
2. **スペック生成・データ渡し（`lib/koto-calc.php`）**:
   - わざ・すごわざの解析結果から火力計算に必要なパラメータ（属性、キラー、ATK倍率等）を抽出し、計算エンジンに渡す。
   - 結果を `_spec_json` の `"firepower"` キーに格納。
3. **検索用JSON反映（`lib/character-search/koto-json-reformer.php`）**:
   - 検索テーブルで火力指数を表示・ソートする場合は、行データに火力値を平坦化して格納。
4. **詳細画面表示（`lib/koto-display.php` または `single-character.php`）**:
   - 火力指数バッジや詳細内訳の表示を更新。

---

### 【タスクF】管理・補助系ツール（画像紐付け・ターム一括設定等）を改修・新設する場合
連動するファイル・注意点：

1. **Ajaxエンドポイント（`lib/image-setter/image-setter-ajax.php` 等）**:
   - **PHPメモリ上限（256MB）枯渇対策**: `get_posts(['posts_per_page' => -1])` による全件取得は厳禁。SQLの `LIMIT 60` を設けた分割取得と、Ajaxによる追加読み込み（ページネーション）を徹底。
2. **メディア・メタ連動（`lib/media-functions.php`）**:
   - 進化後画像設定時は `_thumbnail_id`（アイキャッチ）も連動更新する。
3. **UI / CSS**:
   - サイト基本色（背景 `#f7ede3`、アクセント `#135e96`）に準拠し、インラインスタイルを避けて専用CSSに記述。

> [!NOTE]
> 文言自動入力（auto-input）の追加・改修は [AUTO_INPUT_GUIDELINES.md](../lib/acf/auto-input/AUTO_INPUT_GUIDELINES.md)、祝福トークン仕様は [blessing-token-guide.md](blessing-token-guide.md)、MCP下書き運用の拡張は [mcp/character-draft-guide.md](mcp/character-draft-guide.md) を参照してください。

---

## 4. 開発・デバッグ・時短用クイック検索コマンド集

AIが手探り探索を避け、最小ターンでコードを特定するためのコマンド集です。

### ① 関数の定義場所を1発で特定
```bash
grep -rn "function 関数名" lib/
```

### ② ACFフィールドキー（`field_xxxxxx`）の定義元JSONを検索
```bash
grep -rn "フィールド名" acf-json/
```

### ③ 特定の検索タグが使われている箇所を横断検索
```bash
grep -rn "canonical_slug" lib/character-search/ documents/spec.md
```

### ④ 構文チェック＆各種テスト
```bash
# PHPシンタックスチェック
php -l 対象ファイル.php

# フロントエンド検索エンジン回帰・性能テスト
node lib/character-search/test-search-engine.js

# GA4 検索分析イベント単体・結合テスト（all_characters_search.json 不要）
node lib/character-search/test-search-analytics.js

# ACF自動入力テスト（※auto_input関連の更新があるときのみ実行）
php lib/acf/test_auto_input.php "種別(とくせい等)" "ゲーム内文言"
php lib/acf/test_auto_input.php

# ドキュメント OKF 準拠チェック
python documents/check-okf.py
```

---

## 関連ドキュメント

* [ドキュメント索引（OKF入口・更新方針）](index.md)
* [データ構造・検索タグ仕様書（_spec_json・タイポ・祝福キー）](spec.md)
* [キャラクター検索 GA4分析設計・探索レポート運用ガイド](search-analytics-guide.md)
* [ローカル開発環境ガイド（DevContainer・Xdebug）](local-dev.md)
* [祝福トークン作成・運用ガイドライン](blessing-token-guide.md)
* [MCP 全体総覧](mcp/README.md) / [MCP ドキュメント索引](mcp/index.md)
