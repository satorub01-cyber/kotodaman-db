---
type: guide
title: キャラクター検索 GA4分析設計・探索レポート運用ガイド
description: character_searchキーイベント・サブイベント仕様、GA4カスタム定義登録手順、および「使われがち／未使用検索」を発見するための目的別探索レポート作成レシピ。
tags: [analytics, ga4, character-search, report, guide]
status: stable
---

# キャラクター検索 GA4分析設計・探索レポート運用ガイド

本書は、コトダマンDBのキャラクター検索における **GA4計測イベント仕様**、**GA4管理画面の初期設定手順**、および **目的別の探索レポート作成・分析方法** をまとめた実務マニュアルです。

主な実装箇所:
* イベント生成・送信・重複抑止・ソート/列計測: [search-analytics.js](../lib/character-search/engine/search-analytics.js) / [search-engine.js](../lib/character-search/search-engine.js)
* モーダル操作区分・他ページ遷移マーカー・リセット連携: [searchform.js](../lib/character-search/searchform.js)
* 表示列設定UI・開閉記憶・列計測トリガー: [search-character.php](../lib/character-search/search-character.php) / [chara-list-functions.php](../lib/character-search/chara-list-functions.php)
* 自動検証テスト: [test-search-analytics.js](../lib/character-search/test-search-analytics.js)

---

## 1. イベント設計の全体像と役割分担

GA4（管理画面の標準レポート・探索レポート）の仕様制限（**フラットパラメータのみ対応**・**1値100文字上限**・**カスタムディメンション上限50個**）を踏まえ、6つのイベントに役割を分離しています。

```mermaid
flowchart TD
    subgraph Triggers ["発火トリガー（重複抑止付き）"]
        T1["詳細モーダル 絞り込むボタン (modal_apply)"]
        T2["詳細モーダル 閉じる・背景クリックで変更あり (modal_close)"]
        T3["検索ボタン押下・Enter送信 (submit)"]
        T4["検索結果ページ リアルタイム入力 1.8秒停止後 (live_input)"]
        T5["他ページからの検索フォーム遷移着地 (nav_landing)"]
    end

    subgraph Engine ["search-engine.js (全25種抽出・重複抑止)"]
        Payload["buildSearchAnalyticsPayload()"]
        Dedup["直前シグネチャ比較（同一条件スキップ）"]
    end

    subgraph Events ["GA4送信イベント"]
        E1["character_search (キーイベント・1検索=1回)"]
        E2["character_search_filter (使用フィルタ項目ごとに1回)"]
        E3["moji_search (使用可能文字のユニーク1文字ごとに1回)"]
    end

    T1 --> Payload
    T2 --> Payload
    T3 --> Payload
    T4 --> Payload
    T5 --> Payload
    Payload --> Dedup
    Dedup --> E1
    Dedup --> E2
    Dedup --> E3

    Sort["テーブルヘッダー ソートクリック"] --> E4["character_search_sort (ソート操作ごとに1回)"]
    ColToggle["表示列チップON/OFF・初期設定に戻す"] --> E5["character_search_column_toggle (列操作ごとに1回)"]
    ColState["検索結果ページ訪問時 localStorageカスタム設定"] --> E6["character_search_column_state (1セッション1回・変更列のみ)"]
```

### 各イベントの役割

| イベント名 | キーイベント設定 | 発火単位 | 主な分析用途 |
| :--- | :---: | :--- | :--- |
| **`character_search`** | **ON（推奨）** | 1回の検索確定 = 1回 | 検索総数、検索の入口、使用カテゴリ・組み合わせ、条件数、ヒット件数、0件検索率 |
| **`character_search_filter`** | OFF | 使用したフィルター項目（全25種）ごとに1回 | **どの検索項目が使われがちか／未使用かの横断ランキング**、項目別の頻出値・タグ傾向、AND検索比率 |
| **`character_search_sort`** | OFF | ソートクリックごとに1回 | どのソート項目（火力指数・HP/ATK・実装日等）が使われがちか／未使用かのランキング |
| **`moji_search`** | OFF | 使用可能文字のユニーク1文字ごとに1回（1検索あたり最大10文字） | 単一文字（`い`・`う`・`ん` 等）ごとの需要ランキング・新降臨週のトレンド把握 |
| **`character_search_column_toggle`** | OFF | 列チップのON/OFF・リセットごとに1回 | **どの非表示列がよく追加され、どのデフォルト列がよく隠されるか**（操作ベース分析） |
| **`character_search_column_state`** | OFF | 1セッション初回・デフォルト変更列ごとに1回 | **`localStorage` に保存して継続的に使い続けている定番列**の把握（定着ベース分析） |

> [!NOTE]
> **なぜイベントを分けているのか？**
> * **`character_search` と `character_search_filter` の分離**: 1つのイベントに `filter_attr`, `filter_gimmick`, ... と25個のパラメータを並べると、GA4探索レポートで「全検索項目の利用回数ランキング」を1枚の表にできず、カスタムディメンション枠（上限50）も圧迫します。親（1検索=1回）と子（1項目=1回）に分けることで、**キーイベント件数を汚さず**、かつ **`filter_key` 別イベント数 ÷ `character_search` 総数 ＝ 各検索項目の正確な利用率（%）** を算出できます。
> * **`moji_search` を残して `search-engine.js` に統合した理由**: 複数文字入力（例: `あいう`）をGA4管理画面の探索レポートだけで後から1文字ずつ分解してランキング化することはできないため、単一文字需要の分析用に残しています。旧実装の `searchform.js` 300msデバウンス送信（IME変換中誤送信・多重計上の原因）は廃止し、`character_search` と同期・カタカナ→ひらがな統一のうえ1文字1回に一本化しています。追加のカスタムディメンション消費は0個です。
> * **`character_search_column_toggle` と `character_search_column_state` の2層計測**: 表示列設定は `localStorage` に保存されて次回も引き継がれるため、クリック操作だけだと「一度ONにしてずっと表示し続けているヘビーユーザーの定番列」が2日目以降カウントされません。操作イベントと1セッション1回の定着イベントを共通パラメータで併用することで、瞬間操作と継続利用の両方を過不足なく測れます。

### 発火タイミングとノイズ防止ルール

1. **本番ホスト限定**: `window.location.hostname === 'www.kotodaman-db.com'` のみ `gtag()` へ送信します（さらに `functions.php` でログイン中ユーザーのGA4タグ出力が抑止されています）。
2. **他ページからの遷移 (`nav_landing`)**: トップページやキャラ詳細ページ等から検索実行して遷移する際、有効な検索条件がある場合のみ `sessionStorage` に30秒有効・遷移先クエリ付きのマーカーを保存し、検索結果ページ着地時にクエリ一致を確認して初回絞り込み完了時に1回だけ計測します。**ブックマークやSNS共有URLからの直接訪問やF5リロードでは発火しません**。
3. **リアルタイム入力 (`live_input`)**: 検索結果ページのモーダル外入力は、画面描画（200ms）とは別に **1,800ms 停止後**に確定送信します（IME変換中・モーダル開放中は送信しません）。
4. **同一条件の重複抑止**: 直前に送信した検索条件と完全一致する場合は再送信しません（例: リアルタイム入力で確定送信された直後に「検索」ボタンを押しても二重計上されない）。条件クリア（リセット）や手動での全条件解除、または別条件（リーダー追加条件の数値・文字変更を含む）への変更後に再検索した場合は計測されます。
5. **表示列の定着イベント抑止**: `character_search_column_state` は `sessionStorage`（`koto_ga_column_state_sent`）により1セッション1回のみ発火し、かつデフォルト表示と異なる列（`retained_show` / `retained_hide`）だけを送るためデフォルト列のノイズが発生しません。

---

## 2. GA4管理画面の初期設定手順

コード反映後、GA4管理画面で以下のカスタム定義を登録してください。

> [!IMPORTANT]
> * カスタムディメンション／指標は **登録した時点以降のデータ** に反映されます（過去分には遡及されません）。登録からレポート反映まで通常 **24〜48時間** かかります。
> * 新規消費枠は **カスタムディメンション最大19個（既存 `search_char` 流用時は18個）・カスタム指標4個** です（GA4無料版上限は各50個）。

### 手順①: キーイベントの確認
1. GA4左メニュー **管理 > データの表示 > イベント**（または **キーイベント**）を開く。
2. **`character_search` のみ**「キーイベントとしてマークを付ける」が ON になっていることを確認する。
3. `character_search_filter` / `character_search_sort` / `moji_search` / `character_search_column_toggle` / `character_search_column_state` は **OFF のまま** にする（ONにすると検索1回で複数件のキーイベントが計上されてしまいます）。

### 手順②: カスタムディメンションの登録（管理 > データの表示 > カスタム定義 > カスタムディメンションを作成）

範囲はすべて **「イベント」** を選択してください。`search_term` はGA4標準パラメータのため新規登録不要です。

| 優先度 | ディメンション名（表示名例） | イベントパラメータ | 対象イベント | 説明・値の例 |
| :---: | :--- | :--- | :--- | :--- |
| 必須 | 検索フィルタ項目 | `filter_key` | `character_search_filter` | 全25種の検索項目キー（`attr`, `gimmick`, `skill_tags`, `leader_status` 等） |
| 必須 | 検索フィルタ分類 | `filter_category` | `character_search_filter` | 領域分類（`bar` / `basic` / `waza` / `trait` / `leader`） |
| 必須 | 検索フィルタ値 | `filter_value` | `character_search_filter` | 選択値・タグのソート済みCSV（100文字上限。例: `fire,water`, `atk_buff`） |
| 必須 | 検索フィルタ結合条件 | `filter_relation` | `character_search_filter` | `OR` / `AND` / `exclude_sub` / `none` |
| 必須 | 使用フィルタ一覧 | `used_filters` | `character_search` | 1検索で使われた `filter_key` のCSV（組み合わせ分析用） |
| 必須 | 主検索カテゴリ | `primary_category` | `character_search` | 単一領域なら領域名、併用なら `multi` |
| 必須 | 使用カテゴリ一覧 | `used_categories` | `character_search` | 使用した領域のCSV（例: `bar,basic,waza`） |
| 必須 | 検索発火トリガー | `search_trigger` | `character_search`, `moji_search` | `modal_apply` / `modal_close` / `submit` / `live_input` / `nav_landing` |
| 必須 | 0件検索フラグ | `is_zero_result` | `character_search` | ヒット0件なら `true`、1件以上なら `false` |
| 必須 | 使用可能文字 | `search_char` | `character_search`, `moji_search` | 検索文字（既存登録済みならそのまま流用） |
| 必須 | ソート項目 | `sort_key` | `character_search_sort` | 全17種のソートキー（`firepower_index`, `hp120`, `date` 等） |
| 必須 | 表示列キー | `column_key` | `character_search_column_toggle`, `character_search_column_state` | 全27種の列キー（`power`, `heal`, `ls_summary`, `date` 等。リセット時は `all`） |
| 必須 | 表示列操作種別 | `column_action` | `character_search_column_toggle`, `character_search_column_state` | `show` / `hide` / `reset` / `retained_show` / `retained_hide` |
| 推奨 | 表示列カテゴリ | `column_category` | `character_search_column_toggle`, `character_search_column_state` | `basic` / `status` / `leader_buff` / `acquisition`（リセット時は `all`） |
| 推奨 | 検索バーモード | `search_mode` | `character_search` | 上部トグル状態（`freeword` / `char`） |
| 推奨 | AND検索使用フラグ | `has_and_relation` | `character_search` | デフォルトOR項目をANDへ変更した検索なら `true` |
| 推奨 | ソート順 | `sort_order` | `character_search_sort` | `ASC` / `DESC` |
| 任意 | デフォルト表示列フラグ | `is_default_visible` | `character_search_column_toggle`, `character_search_column_state` | 初期表示列なら `true`、初期非表示列なら `false` |
| 任意 | ソート時フィルタ有無 | `has_active_filter` | `character_search_sort` | 絞り込み中なら `true`、全件表示中なら `false` |

### 手順③: カスタム指標の登録（管理 > データの表示 > カスタム定義 > カスタム指標を作成）

範囲はすべて **「イベント」**、測定単位は **「標準」** を選択してください。

| 優先度 | 指標名（表示名例） | イベントパラメータ | 対象イベント | 説明 |
| :---: | :--- | :--- | :--- | :--- |
| 必須 | 検索ヒット件数 | `result_count` | `character_search`, `character_search_sort` | 絞り込み結果のキャラクター数 |
| 必須 | 検索フィルタ数 | `filter_count` | `character_search` | 1検索で併用された検索項目数（1, 2, 3...） |
| 推奨 | フィルタ選択値数 | `filter_value_count` | `character_search_filter` | 1フィルタ内で選ばれた値・文字・条件の個数 |
| 推奨 | 手動表示列数 | `visible_column_count` | `character_search_column_toggle`, `character_search_column_state` | 操作／訪問時点で手動ONになっている列の合計数 |

---

## 3. 目的別 GA4 探索レポート作成レシピ＆分析方法

GA4左メニュー **探索 > 自由形式** で、1つの探索ブックの中に目的別のタブ（以下9レシピ）をまとめて作っておくと、定期的なサイト改善レビューが非常にスムーズになります。

---

### レポート①: どの検索が使われがちか／使われていないか（全25項目ランキング）

#### 分析目的
* ユーザーが**頻繁に使う主力検索機能**と、**ほとんど／一度も使われていない検索機能**を定量的に把握する。
* 検索UIの配置優先度（主力項目は検索バー直下やタブ先頭へ、未使用項目は折りたたみ・ラベル見直し・簡略化）を判断する。

#### 探索レポート設定手順（タブ名例: `1_検索項目ランキング`）
* **手法**: 自由形式（テーブルまたは横棒グラフ）
* **変数 > ディメンション**: `イベント名`, `検索フィルタ分類 (filter_category)`, `検索フィルタ項目 (filter_key)`
* **変数 > 指標**: `イベント数`, `総ユーザー数`, `フィルタ選択値数 (filter_value_count)`
* **タブの設定**:
  * **行**: `検索フィルタ分類`、`検索フィルタ項目`（2段ネスト、またはランキング優先なら `検索フィルタ項目` 単独）
  * **値**: `イベント数`、`総ユーザー数`
  * **表示する行数**: `50`（全25種が1画面に収まるようにする）
  * **フィルタ**: `イベント名` **完全一致** `character_search_filter`
  * **並び替え**: `イベント数` 降順

#### 読み解き方・改善アクション
1. **利用率（%）の計算**:
   別タブまたは同シートのサマリーで `character_search` の総イベント数を確認し、**`各 filter_key のイベント数 ÷ character_search 総イベント数 × 100`** を算出します（例: 総検索10,000回中 `gimmick` が4,500回なら利用率45%）。
2. **未使用検索の特定**:
   レポートに出現した `filter_key` を、第4章の **全25種カタログ** と突き合わせます。**表に出てこない（=0回）または利用率1%未満の項目**が「使われていない検索」です。
3. **改善アクションの分岐**:
   * **上位だが詳細モーダルの奥にある項目** → クイックフィルター化やアコーディオンの初期展開を検討。
   * **ほとんど使われていない項目** → ①機能が知られていない／ラベルが分かりにくい（UI改善）、②実用ニーズが薄い（折りたたみ・優先度低下）、のどちらかを判断する。

---

### レポート②: 各フィルター内の「よく使われる値・タグ」ドリルダウン分析

#### 分析目的
* わざタグ（20種超）、とくせいタグ（40種超）、ギミック、リーダー状態異常耐性、リーダー追加条件などの**具体的な選択肢レベルで人気項目と死蔵項目**を把握する。
* 検索フォーム内のチェックボックス並び順の最適化や、よく探される効果・ギミックの特集コンテンツ企画に活かす。

#### 探索レポート設定手順（タブ名例: `2_タグ値ドリルダウン`）
* **手法**: 自由形式
* **変数 > ディメンション**: `イベント名`, `検索フィルタ項目 (filter_key)`, `検索フィルタ値 (filter_value)`
* **変数 > 指標**: `イベント数`, `総ユーザー数`
* **タブの設定**:
  * **行**: `検索フィルタ値`
  * **値**: `イベント数`、`総ユーザー数`
  * **表示する行数**: `50`
  * **フィルタ**:
    1. `イベント名` **完全一致** `character_search_filter`
    2. `検索フィルタ項目` **完全一致** 見たい項目キー（例: `skill_tags` / `trait_tags` / `gimmick` / `leader_status` / `leader_cond` / `quest` 等を都度切り替え）

#### 読み解き方・改善アクション
* **`skill_tags` / `trait_tags`**: 上位に来るタグ（例: `atk_buff`, `damage_correction_killer` 等）がユーザーの実戦ニーズ。逆に登録があるのに一切出ないタグは名称の分かりにくさやUI階層の見直し候補。
* **`leader_status` / `leader_cond`**: 「状態異常耐性100%ばかり検索されている」「追加条件は `chara_num` と `moji_count` が大半で他はほぼ0」といった実態が分かり、リーダー検索UIのデフォルト値やプリセットボタン拡充に活かせる。
* **`gimmick` / `quest` / `event`**: 時期ごとの注目降臨・コラボを反映するため、直近7日〜30日で比較するとトレンドが掴みやすい。

---

### レポート③: 検索の組み合わせパターン＆複雑さ分析

#### 分析目的
* ユーザーが「単発検索」と「複合検索（複数条件の掛け合わせ）」をどの比率で使っているか、**定番の組み合わせパターン**は何かを把握する。
* 定番組み合わせ（例: `attr,gimmick` や `attr,gimmick,search_char`）の操作手数を減らすUI設計に役立てる。

#### 探索レポート設定手順（タブ名例: `3_組み合わせ分析`）
* **手法**: 自由形式
* **変数 > ディメンション**: `イベント名`, `主検索カテゴリ (primary_category)`, `使用カテゴリ一覧 (used_categories)`, `使用フィルタ一覧 (used_filters)`
* **変数 > 指標**: `イベント数`, `総ユーザー数`, `検索フィルタ数 (filter_count)`
* **タブの設定**:
  * **行**: `使用フィルタ一覧`（または俯瞰したいときは `主検索カテゴリ` / `使用カテゴリ一覧`）
  * **値**: `イベント数`、`総ユーザー数`
  * **フィルタ**: `イベント名` **完全一致** `character_search`

#### 読み解き方・改善アクション
* **`primary_category` で全体像を掴む**: `multi`（複数タブ横断）の比率が高ければタブ切替のしやすさが重要、`bar`（フリーワード/文字のみ）が大半なら詳細モーダルへの気づき導線強化が課題。
* **`used_filters` 上位10パターン**: 例として `attr,gimmick` が圧倒的1位なら、「属性＋ギミック」を1画面で最短タップできる導線が最もUX改善効果が高い。
* **平均使用フィルタ数**: `検索フィルタ数 (filter_count)` の合計 ÷ `イベント数` で「1検索あたり平均何条件指定しているか」を把握できる。

---

### レポート④: 0件検索（見つからなかったニーズ・データ不備）の発見

#### 分析目的
* ヒット件数0件になった検索条件を抽出し、**①データベース未入力・タグ付け漏れ・表記ゆれ**、**②検索ロジックの厳しすぎる条件**、**③ゲーム内にまだ存在しない希少性能への需要**を発見する。

#### 探索レポート設定手順（タブ名例: `4_0件検索分析`）
* **手法**: 自由形式
* **変数 > ディメンション**: `イベント名`, `0件検索フラグ (is_zero_result)`, `使用フィルタ一覧 (used_filters)`, `検索語句 (search_term)`, `使用可能文字 (search_char)`
* **変数 > 指標**: `イベント数`, `総ユーザー数`
* **タブの設定（全体率を見る場合）**:
  * **行**: `0件検索フラグ`
  * **値**: `イベント数`
  * **フィルタ**: `イベント名` **完全一致** `character_search`
* **タブの設定（0件の内訳を見る場合）**:
  * **行**: `使用フィルタ一覧`、`検索語句`（または `使用可能文字`）
  * **値**: `イベント数`
  * **フィルタ**:
    1. `イベント名` **完全一致** `character_search`
    2. `0件検索フラグ` **完全一致** `true`

#### 読み解き方・改善アクション
* **フリーワード (`search_term`) の0件上位**: ユーザーが入力する通称・略称・漢字表記ゆれがヒットしていないサイン（例: キャラ通称やギミック俗称）。検索インデックスやプレースホルダーの改善ネタになる。
* **詳細フィルター組み合わせの0件上位**: 特定タグの組み合わせで本当は該当キャラがいるのに0件になっている場合、データ入力漏れや `koto-calc.php` のタグ抽出漏れの早期発見につながる。

---

### レポート⑤: 高度オプション（AND検索・副属性除外・スコープ変更）の利用率分析

#### 分析目的
* AND/OR切替トグル、副属性「含まない」、検索対象スコープ（わざ/すごわざ/コトワザ、とくせい1/2/祝福）、個別とくせい耐性チェックなど、**上級者向けオプションが実際に使われているか**を検証する。

#### 探索レポート設定手順（タブ名例: `5_AND・高度オプション`）
* **手法**: 自由形式
* **変数 > ディメンション**: `イベント名`, `検索フィルタ項目 (filter_key)`, `検索フィルタ結合条件 (filter_relation)`
* **変数 > 指標**: `イベント数`, `総ユーザー数`
* **タブの設定**:
  * **行**: `検索フィルタ項目`
  * **列**: `検索フィルタ結合条件`
  * **値**: `イベント数`
  * **フィルタ**: `イベント名` **完全一致** `character_search_filter`

#### 読み解き方・改善アクション
* **`gimmick` や `attr` で `AND` が過半数を占める場合**: デフォルトを `OR` から `AND` にする検討材料になる。
* **`attr_sub_exclude` / `skill_scope` / `trait_scope` / `trait_status_res_kw` が極端に少ない場合**: 普段は折りたたむ・説明文を分かりやすくする等のUI整理の根拠になる。

---

### レポート⑥: 検索の入口・操作スタイル分析（トリガー × モード）

#### 分析目的
* ユーザーが「どのページから検索を開始しているか」「詳細モーダルを『絞り込む』ボタンで閉じているか、✕/背景タップで閉じているか」「フリーワードと文字モードのどちらを主に使うか」を把握し、検索体験の摩擦を減らす。

#### 探索レポート設定手順（タブ名例: `6_入口と操作スタイル`）
* **手法**: 自由形式
* **変数 > ディメンション**: `イベント名`, `検索発火トリガー (search_trigger)`, `検索バーモード (search_mode)`
* **変数 > 指標**: `イベント数`, `総ユーザー数`
* **タブの設定**:
  * **行**: `検索発火トリガー`
  * **列**: `検索バーモード`
  * **値**: `イベント数`
  * **フィルタ**: `イベント名` **完全一致** `character_search`

#### 読み解き方・改善アクション
* **`nav_landing` が多い**: トップページや個別キャラページに置かれた検索フォームが主要導線。他ページ上での検索バーの見やすさ・初期表示速度が重要。
* **`modal_close` が `modal_apply` より多い**: 「絞り込む」ボタンまでスクロールせず✕や背景タップで閉じている（現在の閉鎖時自動適用仕様が役立っている証拠）。
* **`live_input` vs `submit`**: リアルタイム検索で完結する人が多いか、検索ボタンを押す人が多いかで、ボタン視認性やデバウンス体感の調整判断ができる。

---

### レポート⑦: ソート機能の利用状況＆未使用ソート発見

#### 分析目的
* 検索結果一覧の並び替え項目（全17種）のうち、ユーザーが本当に重視する指標（火力指数・ATK120・HP120・実装日・レアリティ等）と、使われていないソート項目を特定する。

#### 探索レポート設定手順（タブ名例: `7_ソート利用状況`）
* **手法**: 自由形式
* **変数 > ディメンション**: `イベント名`, `ソート項目 (sort_key)`, `ソート順 (sort_order)`, `ソート時フィルタ有無 (has_active_filter)`
* **変数 > 指標**: `イベント数`, `総ユーザー数`
* **タブの設定**:
  * **行**: `ソート項目`
  * **列**: `ソート順`（または `ソート時フィルタ有無`）
  * **値**: `イベント数`、`総ユーザー数`
  * **フィルタ**: `イベント名` **完全一致** `character_search_sort`

#### 読み解き方・改善アクション
* **上位ソート項目**: 初期表示列の優先度アップ、スマホ表示時の見やすさ改善の対象。
* **第4章の全17種カタログに載っているのに出現しない項目**: デフォルト列に隠れて気づかれていないか、ニーズが薄いかを確認する。

---

### レポート⑧: 単一文字の需要ランキング（`moji_search` トレンド分析）

#### 分析目的
* 「い」「う」「ん」などの定番文字だけでなく、**新降臨・コラボ期間中に急上昇する盤面需要文字**を把握し、攻略情報・記事制作・SNS投稿に活かす。

#### 探索レポート設定手順（タブ名例: `8_文字需要ランキング`）
* **手法**: 自由形式
* **変数 > ディメンション**: `イベント名`, `使用可能文字 (search_char)`
* **変数 > 指標**: `イベント数`, `総ユーザー数`
* **タブの設定**:
  * **行**: `使用可能文字`
  * **値**: `イベント数`、`総ユーザー数`
  * **表示する行数**: `50`
  * **フィルタ**: `イベント名` **完全一致** `moji_search`
  * **期間比較**: 「比較」をONにして前週比・前月比を見ると、新クエスト由来の急上昇文字が一目で分かる。

---

### レポート⑨: どの表示列が使われがちか／隠されがちか（操作＆継続定着分析）

#### 分析目的
* ユーザーが**手動で追加表示（ON）しがちな列**と、逆に**デフォルト表示なのに隠されがち（OFF）な列**、さらに**`localStorage` に保存して継続的に使い続けているヘビーユーザーの定番列**を把握する。
* デフォルト表示列（`chara-list-functions.php` の `'show' => true`）の入れ替えや、カテゴリ配置・スマホ初期表示の最適化根拠を得る。

#### 探索レポート設定手順（タブ名例: `9_表示列利用状況`）
* **手法**: 自由形式
* **変数 > ディメンション**: `イベント名`, `表示列カテゴリ (column_category)`, `表示列キー (column_key)`, `表示列操作種別 (column_action)`, `デフォルト表示列フラグ (is_default_visible)`
* **変数 > 指標**: `イベント数`, `総ユーザー数`, `手動表示列数 (visible_column_count)`
* **タブの設定**:
  * **行**: `表示列カテゴリ`、`表示列キー`
  * **列**: `表示列操作種別`（`show` / `hide` / `retained_show` / `retained_hide` / `reset` が横並びで比較できる！）
  * **値**: `総ユーザー数`、`イベント数`（継続定着を見る際は `総ユーザー数` 基準が歪みにくく推奨）
  * **表示する行数**: `50`
  * **フィルタ**: `イベント名` **正規表現に一致** `^(character_search_column_toggle|character_search_column_state)$`

#### 読み解き方・改善アクション
* **`show` と `retained_show` がともに多い非表示列**（例: `power` 火力指数、`ls_summary` リーダーサマリー等）: 多くのユーザーが毎回ONにして使っている人気列。**デフォルト表示（`'show' => true`）への昇格候補**。
* **`hide` と `retained_hide` が多いデフォルト列**: ユーザーにとって不要または邪魔になっている列。**デフォルト非表示（`'show' => false`）への降格候補**。
* **第4章の全27種 `column_key` カタログにあるのに `show` / `retained_show` がほぼ0の列**: 検索結果テーブルでほとんど参照されていない列。UI上の優先度下げや列統合の検討材料になる。
* **`reset` が多い場合**: ユーザーが列を増やしすぎて戻したくなっているサイン。

---

### 定期レビュー運用サイクルの目安

| 頻度 | 見るべきレポート | 主な確認内容 |
| :--- | :--- | :--- |
| **週次**（新ガチャ・新降臨後） | レポート②・④・⑧ | 新規ギミック／クエスト／文字の急上昇トレンド、新キャラ追加直後の0件検索・データ入力漏れチェック |
| **月次** | レポート①・③・⑦・⑨ | 全25検索項目・全17ソート項目・全27表示列の利用率推移、定番組み合わせの変化 |
| **四半期** | レポート①・⑤・⑥・⑨ | 未使用機能の整理・UIレイアウト見直し、デフォルト設定（AND/OR・初期表示列の昇格/降格）の最適化 |

---

## 4. 全25種 `filter_key`・全17種 `sort_key`・全27種 `column_key` 完全カタログ（未使用チェック表）

レポート①・⑦・⑨の結果と以下の一覧を突き合わせることで、**一度も使われていない項目（0回）**を漏れなく洗い出せます。

### 全25種 `filter_key` 一覧

| # | `filter_category` | `filter_key` | 対応するUI項目 | `filter_value` の形式 |
| :-: | :--- | :--- | :--- | :--- |
| 1 | `bar` | `freeword` | フリーワード入力（`s`） | 入力文字列（100文字上限） |
| 2 | `bar` | `search_char` | 使用可能文字入力（`search_char`） | ひらがな正規化済みユニーク文字結合 |
| 3 | `basic` | `trait_status_res_kw` | 個別とくせい由来状態異常耐性も含める | `enabled` |
| 4 | `basic` | `axis` | 文字の軸（イ軸/ウ軸/ゃゅょ軸/つなげ文字/小さいゆよ） | ソート済みCSV（`axis_i` 等） |
| 5 | `basic` | `attr` | 属性 | ソート済みCSV（`fire,water` 等） |
| 6 | `basic` | `attr_sub_exclude` | 副属性「含まない」トグル | `exclude` |
| 7 | `basic` | `species` | 種族 | ソート済みCSV（`god,demon` 等） |
| 8 | `basic` | `acq` | 入手方法（ガチャ/その他） | ソート済みCSV |
| 9 | `basic` | `group` | 所属・グループ | URLデコード・ソート済みCSV |
| 10 | `basic` | `event` | 実装イベント | URLデコード・ソート済みCSV |
| 11 | `basic` | `quest` | 適正クエスト | URLデコード・ソート済みCSV |
| 12 | `basic` | `gimmick` | ギミック耐性 | URLデコード・ソート済みCSV |
| 13 | `basic` | `rarity` | レアリティ | URLデコード・ソート済みCSV |
| 14 | `basic` | `cv` | 声優名 | 入力文字列（100文字上限） |
| 15 | `waza` | `priority` | 行動順（1〜5） | ソート済みCSV（`1,2` 等） |
| 16 | `waza` | `skill_scope` | わざ検索対象スコープ変更（全3種以外） | ソート済みCSV（全外し時は `empty`） |
| 17 | `waza` | `skill_tags` | わざ・すごわざ・コトワザタグ | `type_` 除去ソート済みCSV |
| 18 | `trait` | `trait_scope` | とくせい検索対象スコープ変更（全3種以外） | ソート済みCSV（全外し時は `empty`） |
| 19 | `trait` | `trait_tags` | とくせい・祝福タグ | `trait_` 除去ソート済みCSV |
| 20 | `leader` | `leader_target` | リーダー対象（属性/種族/グループ/すべて） | `all` または `attr:fire,water` 等 |
| 21 | `leader` | `leader_hp` | リーダーHP補正 | 数値文字列（`60` 等） |
| 22 | `leader` | `leader_atk` | リーダーATK補正 | 数値文字列（`200` 等） |
| 23 | `leader` | `leader_status` | リーダー状態異常耐性 | `poison:100,sleep` 等ソート済みCSV |
| 24 | `leader` | `leader_other` | リーダーその他効果 | `crit_rate:50,exp_up` 等ソート済みCSV |
| 25 | `leader` | `leader_cond` | リーダー追加条件 | 条件タイプソート済みCSV（`chara_num` 等） |

### 全17種 `sort_key` 一覧

`id`, `name_ruby`, `attr`, `spe`, `rarity`, `hp99`, `atk99`, `hp120`, `atk120`, `ls_hp`, `ls_atk`, `buff_board`, `buff_hand`, `debuff`, `date`, `firepower_index`, `healingpower_index`

### 全27種 `column_key` 一覧（表示切替対象列）

| `column_category` | `column_key`（カッコ内は初期表示） |
| :--- | :--- |
| `basic`（基本情報・9列） | `moji`（ON）, `gimmick`（ON）, `date`（ON）, `moji_axis`（OFF）, `attr`（OFF）, `species`（OFF）, `rarity`（OFF）, `cv`（OFF）, `id`（OFF） |
| `status`（ステータス・火力・6列） | `hp120`（ON）, `atk120`（ON）, `hp99`（OFF）, `atk99`（OFF）, `power`（OFF）, `heal`（OFF） |
| `leader_buff`（リーダー・バフ・6列） | `ls_hp`（OFF）, `ls_atk`（OFF）, `ls_summary`（OFF）, `buff_board`（OFF）, `buff_hand`（OFF）, `debuff`（OFF） |
| `acquisition`（所属・入手・クエスト・6列） | `group`（OFF）, `event`（OFF）, `sub_event`（OFF）, `guerilla_root`（OFF）, `quest`（OFF）, `acq`（OFF） |

※ 固定表示の `icon`・`name` は切替対象外のため計測に含みません。リセット操作時は `column_key = 'all'`, `column_category = 'all'`, `column_action = 'reset'` で送信されます。

---

## 5. デバッグ検証・メンテナンス手順

### ローカル／ブラウザでの動作確認方法
1. 検索結果ページを開き、ブラウザの DevTools コンソールで以下を実行します：
   ```javascript
   window.KOTO_GA_DEBUG = true;
   ```
2. 検索・モーダル適用・ソート操作・表示列のON/OFFを行うと、コンソールに `[KotoGA4] character_search { ... }` の形式で送信ペイロードが出力されます（`www.kotodaman-db.com` 以外では実際の `gtag()` 送信は行われないため本番データを汚しません）。
3. 本番公開後の最終確認は、シークレットウィンドウ（未ログイン状態）＋ Chrome 拡張 **Google Analytics Debugger** を有効にして GA4 の **管理 > データの表示 > DebugView** で各イベントとパラメータ受信を確認してください。

### 自動テスト実行
```bash
node lib/character-search/test-search-analytics.js
```
※ `all_characters_search.json` があるローカル開発環境では `node lib/character-search/test-search-engine.js` 内からも自動実行されます。

### 新規検索フィルター・新規表示列を追加した時のメンテナンス
* **新規検索フィルター追加時**:
  1. [search-filter.js](../lib/character-search/engine/search-filter.js) の `collectSearchState()` および [search-analytics.js](../lib/character-search/engine/search-analytics.js) の `buildSearchAnalyticsPayload()` に新 `filter_key` を追加。
  2. [test-search-analytics.js](../lib/character-search/test-search-analytics.js) の全項目網羅テストに新 `filter_key` を追加して検証。
  3. 本書第4章の「全25種 `filter_key` 一覧」に追記（件数も更新）。
* **新規表示列追加時**:
  1. [chara-list-functions.php](../lib/character-search/chara-list-functions.php) の `koto_get_column_config()` に `'category'`（`basic` / `status` / `leader_buff` / `acquisition`）を必ず指定する（`search-character.php` が自動的にチップ描画とGA4列計測へ連動します）。
  2. 本書第4章の「全27種 `column_key` 一覧」に追記。
