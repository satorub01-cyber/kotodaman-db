---
type: spec
title: コトダマンDB データ構造・検索タグ仕様書
description: _spec_json スキーマ、all_characters_search.json の trait 検索 canonical slug 定義、火力計算・解析関数仕様メモ。
tags: [spec, spec-json, search-tags, canonical-slug, koto-calc]
status: draft
---

> [!NOTE]
> **本書の読み方（現行仕様と初期メモの区分）**:
> * システム全体の最新ファイル構成・変更連動チェックリストは **[codebase-map.md](codebase-map.md)**（正本）を参照してください。
> * 本書の「`# all_characters_search.json の trait検索 schema`」および「`# _spec_jsonの構造`」は `lib/koto-calc.php`・`lib/character-search/koto-json-reformer.php` と連動する現行仕様リファレンスです。
> * 冒頭の「`# サイトと各ファイルの構成`」および末尾の「`# 検索機能の実装方針`」には初期開発時のメモが残っています。

# サイトと各ファイルの構成
- トップページ /
  - page-db-top.php
- 倍率計算ページ /magnification-calc/
  - キャラデータ入力時に、倍率を調査するためのページ
  - 倍率を入れればダメージ計算もできる
  - page-simple-calc.php
- 倍率未調査キャラ一覧 /mgn-blank-charas/
  - page-missing-info.php
- グループ一覧 /affiliation-list/
  - ユーザー向けの検索用
  - page-term-list.php
- イベント一覧 /event-list/
  - ユーザー向けの検索用
  - page-term-list.php
- プライバシーポリシー /policy/
  - SEO対策
- _spec_json確認用ページ（非公開） /json-displayer/
  - fanction.phpの717~730行目
  - 本文にショートコード[debug_koto_json id="1234"]と書く
- 検索結果ページプレビュー（非公開） /character-list/
  - page-character-list.php
  - このページは必要ないかも
- イベント・キャラ一覧（非公開） /event-date/
  - page-event-date-list.php
- 検索バー
  - searchform.php
- 検索結果ページ
  - search-chacter.php　これがページの枠組み
  - chara-list-functions.php　これが表の部分を作る
  - style-character-search.css
- キャラページ
  - single-character.php
  - style-character-detail.css

# その他ファイルの役割
## /lib
- koto-calc.php
  - _spec_json生成ロジック、保存処理
  - 各種search-tags生成、保存処理
  - 基本の火力指数計算処理
- koto-display.php
  - EXスキル以外の、表示用の文言をACFフィールドから生成
- koto-modal-displayer.php
  - 協力を呼び掛けるためのモーダルを出す
- koto-search.php
  - 検索するためのクエリを作成
  - 並べ替え処理
- editor.php
  - 親ターム選択ロジック
- functions.php
  - 雑多な機能

# 命名規則

## spec_json
わざやとくせいの数値は[value]で、条件の値は[val]

## 属性
  - fire,water,wood,light,dark,void,heaven,rainbow
  - indexは左から1,2,3,4,5,6,7,8
## 種族
  - god,demon,hero,dragon,beast,spirit,artifact,yokai
  - indexは左から1,2,3,4,5,6,7,8
## 優先度   
  1. フィールド
  2. バフ/デバフ
  3. 回復
  4. 全体攻撃
  5. 単体攻撃
## ギミック
|value|label|
|---|---|
|シールド|shield|
|トゲ |needle|
|チェンジ|change|
|弱体|weakening|
|ウォール|wall|
|ビリビリ|shock|
|ヒール|healing|
|コピー|copy|
|フリーズ|freezing|
|地雷|landmine|
|スマッシュ|smash|
|バルーン|balloon|
- スーパーはsuper_(label)


## 状態異常
|value|label|
|---|---|
|poison|毒|
|sleep|睡眠|
|curse|呪い|
|confusion|混乱|
|pollution|汚染|
|burn|炎上|
|remodel|改造|
|weakness|衰弱|
|mutation|変異|
|erasure|消去|
|all|全て|
## わざタイプ
|value|label|
|---|---|
|attack 攻撃
|colorfull_attack|カラフル攻撃|
|coop_attack|連携攻撃|
|command|号令|
|waza_command|大号令|
|heal|回復|
|atk_buff|攻撃バフ(UP)|
|atk_debuff|攻撃デバフ(DOWN)|
|def_buff|防御バフ(UP)|
|def_debuff|防御デバフ(DOWN)|
|pressure|重圧|
|taunt|ターゲット集中|
|barrier|無敵バリア|
|status_barrier|状態異常バリア|
|battle_field|フィールド|
|token|トークン生成|
|impersonation|ものまね|
## 攻撃タイプ
|value|label|
|---|---|
|normal|通常|
|converged|収束|
|moji|文字数上昇|
|fuku|福上昇|
|target|対象により変化|
|hp_up|hpが多いほど威力の上がる攻撃|
|hp_down|hpが少ないほど威力の上がる攻撃|
## 攻撃ゲーム内prefix
|value|label|
|---|---|
|strong|強力|
|very_strong|超強力|
|super_strong|超絶強力|
|most_strong|爆絶強力|
|none|自動入力を使用しない|
## 対象タイプ
|value|label|
|---|---|
|self|自身|
|all|パーティー内全員|
|attr|属性|
|species|種族|
|group|グループ|
|other|その他|

## わざの対象
|value|label|
|---|---|
|single_oppo|敵単体|
|all_oppo|敵全体|
|random_oppo|ランダムな敵|
|all_ally|味方全体|
|limited_ally|味方(条件付き)|
|hand_ally|手札の味方全員|
|limited_hand|手札の味方(条件付き)|
|self|自身|

## 条件タイプ
|value|label|
|---|---|
|none|なし|
|char|文字指定|
|moji_count|文字数条件|
|comb|コンボ数|
|theme|テーマ指定|
|attr|属性指定|
|species|種族指定|
|hpcond|HP条件|
|group|グループ条件|
|raid_battle|大討伐|
|attacked|敵からの攻撃を受けたとき|
|fuku_count|福|
|other|その他|

## target_field_groupの「対象」
|value|label|
|---|---|
|self|自身|
|all|パーティー内全員|
|attr|属性|
|species|種族|
|group|グループ|
|other|その他|

## すごわざ条件タイプ
|value|label|
|---|---|
|char_count|文字数|
|combo|コンボ数|
|theme|テーマ指定|
|start_char|頭文字指定|
|end_char|末尾指定|
|char_contain|含まれる文字指定|

### わざシフト条件タイプ
|value|label|
|---|---|
|none|なし|
|attr|属性|
|moji|文字|
|attacked|殴られた回数|
|random|ランダム|
## リーダーとくせいタイプ
|value|label|
|---|---|
|fixed|固定値|
|per_unit|キャラ数に応じた倍率|
|exp_up|プレイヤー経験値UP|
|over_healing|オーバーヒール|
|over_attack|攻撃回数に応じたバフ|
|converged|収束付与|
|corruption|腐敗|
|random_crit|乱打クリティカル|

## リーダーとくせい条件タイプ
|value|label|
|---|---|
|chara_num|キャラ編成指定|
|moji_count|文字数|
|combo|コンボ数|
|theme|テーマ指定|
|moji_contain|含まれる文字指定|
|cooperate|同時攻撃|
|wave_count|WAVEが進むごとに|

## とくせいタイプ
|value|label|
|---|---|
|gimmick|ギミック対策|
|damage_correction|火力系補正|
|status_up|ステータスアップ、状態異常耐性、ダメージ軽減、心眼回避|
|draw_eff|ドロー時効果|
|on_play_eff|実体化時効果|
|core_gimmick|コアギミック|
|after_attack|ダメージ与える系|
|new_traits|新とくせい（応援、共鳴など）|
|mode_shift|モードシフト、変身|
|other_traits|その他|

### 火力補正系
|value|label|
|---|---|
|oneself|自身の威力up|
|killer|キラー|
|break_limit|上限解放|
|single_shot|単体単発|
|week_killer|弱点威力|

### ステータスアップ系
|value|label|
|---|---|
|atk|ATKアップ|
|hp|HPアップ|
|mitigation|ダメージ軽減|
|resistance|状態異常耐性|
|dodge|心眼回避|
|critical_rate|クリティカル率|
|critical_damage|クリティカルダメージ|
|healing_effect|回復効果|

### ドロー系
|value|label|
|---|---|
|atk_buff|攻撃バフ|
|def_buff|防御バフ|
|healling|回復|
|status_healing|状態異常回復|

### 実体化時効果
|value|label|
|---|---|
|atk_buff|攻撃バフ|
|def_buff|防御バフ|

### コアギミック
|value|label|
|---|---|
|healing_core|ヒールコア|
|attack_core|アタックコア|
|attack_buff_core|アタックバフコア|
|super_attack_core|スーパーアタックコア|

### 新とくせい
|value|label|
|---|---|
|support|応援|
|see_through|看破|
|assistance|援護|
|resonance|共鳴|
|crit_resonance|クリティカル共鳴(spec_jsonのみに実装)|
|poke|牽制|

### ダメージ与える系
|value|label|
|---|---|
|reflection|反射|
|counter|わざ反撃|
|sugo_counter|すごわざ反撃|
|corruption|腐敗|

### 変身、モードシフトの種類（relation_ship）
|value|label|
|---|---|
|mode_shift|モードシフト|
|before_transform|変身前|
|after_transform|変身後|

### その他のとくせい
|value|label|
|---|---|
|combo_plus|コンボ＋|
|penetration|バリア貫通|
|over_healing|オーバーヒール|
|exp_up|経験値up|
|pressure_break|重圧の上限解放|
|other|その他|

# all_characters_search.json の trait検索 schema

## trait系フィールド
|キー|型|役割|
|---|---|---|
|trait1_en|string[]|trait1 の canonical slug 一覧|
|trait1_jp|string[]|trait1 の日本語ラベル一覧|
|trait2_en|string[]|trait2 の canonical slug 一覧|
|trait2_jp|string[]|trait2 の日本語ラベル一覧|
|blessing_en|string[]|blessing の canonical slug 一覧|
|blessing_jp|string[]|blessing の日本語ラベル一覧|

- `t1_t` / `t2_t` / `bles_t` は廃止
- `_en[i]` と `_jp[i]` は同じ trait を指す
- parent slug と child slug を同じ配列に含める
- `give_trait` は `whose !== self` の trait があるとき追加する

## canonical slug 一覧
- `give_trait`
- `damage_correction`
- `damage_correction_oneself`
- `damage_correction_killer`
- `damage_correction_break_limit`
- `damage_correction_single_shot`
- `damage_correction_single_shot_killer`
- `damage_correction_single_shot_limit_break`
- `damage_correction_week_killer`
- `status_up`
- `status_up_atk`
- `status_up_hp`
- `status_up_critical_rate`
- `status_up_critical_damage`
- `status_up_resistance`
- `status_up_healing_effect`
- `status_up_mitigation`
- `status_up_dodge`
- `draw_eff`
- `draw_eff_atk_buff`
- `draw_eff_def_buff`
- `draw_eff_healing`
- `draw_eff_status_healing`
- `on_play_eff`
- `on_play_eff_atk_buff`
- `on_play_eff_def_buff`
- `new_traits`
- `new_traits_support`
- `new_traits_see_through`
- `new_traits_assistance`
- `new_traits_resonance_atk`
- `new_traits_resonance_crit`
- `new_traits_poke`
- `after_attack`
- `after_attack_counter`
- `after_attack_sugo_counter`
- `after_attack_corruption`
- `after_attack_reflection`
- `mode_shift`
- `mode_shift_mode_shift`
- `mode_shift_transform`
- `other`
- `other_combo_plus`
- `other_combo_plus_1`
- `other_combo_plus_2`
- `other_penetration`
- `other_over_healing`
- `other_exp_up`
- `other_pressure_break`
- `other_other`

## 正規化ルール
- 基本は詳細検索checkboxの `trait_*` から先頭の `trait_` を落とした値を canonical slug とする
- `other_traits` は外向き schema では `other` 系へ寄せる
- `new_traits.resonance` はクリティカル共鳴なら `new_traits_resonance_crit`、それ以外は `new_traits_resonance_atk`
- `mode_shift` は `shift_relation`（フォールバック: `relation_ship`）が `mode_shift` または `another_image` なら `mode_shift_mode_shift`、`before_transform` / `after_transform`（または `transform` を含む場合）なら `mode_shift_transform`
- `draw_eff.healling` は schema では `draw_eff_healing` に正規化する
- `single_shot` は `value` / `trait_rate` がある場合に `*_single_shot_killer`、`limit_break` / `limit_break_rate` がある場合に `*_single_shot_limit_break` も併せて出力する

### 検索用JSON（`all_characters_search.json`）の追加出力キー（`koto_get_flat_char_data`）
`trait1_en/jp`・`trait2_en/jp`・`blessing_en/jp` に加え、以下の主要検索キーが出力されます。
- イベント・クエスト: `event`, `sub_event`（互換: `sub-event`）, `guerilla_root`（互換: `gerilla_root`）, `quests`
- ギミック・耐性: `gimmick_en` / `gimmick_jp`, `trait_status_resistance_en` / `trait_status_resistance_jp`, `leader_status_resistance_en` / `leader_status_resistance_jp`
- 火力・回復指数・日本語タグ: `firepower_index`, `healingpower_index`, `jp_t`, `axis`, `waza_t`, `sugo_t`, `koto_t`
 
# _spec_jsonの構造

## 更新パイプラインと主要キー構造
* **更新フロー**: 投稿保存時（`acf/save_post` フックの `on_save_character_specs`）に `get_character_spec_data($post_id)`（`lib/koto-calc.php`）で解析され、ポストメタ `_spec_json` に JSON 文字列として保存されます。
* **参照元**: キャラ詳細ページ（`single-character.php`）や検索用 JSON 生成（`koto-json-reformer.php`）はこの `_spec_json` を高速参照します。

```json
{
  "post_id": 1234,
  "name": "キャラクター名",
  "name_ruby": "キャラクターめい",
  "is_break_fuku": false,
  "chars": [
    {
      "char": "あ",
      "row_index": 1,
      "moji_group_cond": false,
      "need_point": 0
    }
  ],
  "waza": { "variations": { "timelines": [ ... ] } },
  "sugowaza": { "variations": { "timelines": [ ... ] } },
  "kotowaza": { ... },
  "first_trait": [ ... ],
  "second_trait": [ ... ],
  "blessing": [ ... ],
  "ex_blessing": [ ... ],
  "leader": {
    "conditions": [
      [ {"target": "attribute", "val": "fire"} ]
    ],
    "effects": [ ... ]
  },
  "search_tags": [ "trait_...", "sugo_..." ],
  "firepower": { ... }
}
```

## 歴史的タイポと必須フォールバック
ACF フィールド定義の歴史的経緯により、以下のキー名タイポが存在します。コード上では必ずフォールバックを取得してください。

| 概念 | ACF 上のフィールドキー名 | 推奨フォールバック取得コード |
| :--- | :--- | :--- |
| **解放場所** | **`get_palce`**（place のタイポ） | `$place = $row['get_palce'] ?? ($row['get_place'] ?? 'default');` |
| **とくせいターン数** | **`draw_triat_turn`**（trait のタイポ） | `$turn = $row['draw_triat_turn'] ?? ($row['draw_trait_turn'] ?? ($row['turn_count'] ?? ''));` |

## 祝福・EX祝福・とくせいのすごわざ条件解放キー名規則と表示・検索仕様
| 区分 | 解放場所キー名 (`get_place` / ACF: `get_palce`) | とくせいリピーター名 | 必要ポイントフィールド名 |
| :--- | :--- | :--- | :--- |
| **通常祝福** | `blessing` | `blessing_trait_loop` | `need_blessing_point` |
| **EX祝福** | `ex_blessing`（※ハイフン `ex-blessing` も許容） | `blessing_ex_trait_loop` | `need_blessing_point`（**共通**） |
| **とくせい1（グループ条件）** | `trait1` | `first_trait_loop`（※`_spec_json` の `trait1.contents` には含めない） | なし（`_spec_json` の `need_point` は `0`） |
| **とくせい2（グループ条件）** | `trait2` | `second_trait_loop`（※`_spec_json` の `trait2.contents` には含めない） | なし（`_spec_json` の `need_point` は `0`） |

* **詳細画面表示**:
  * 祝福・EX祝福カードは `get_koto_blessing_card_html()`（`lib/koto-display.php`）で共通描画します。
  * とくせい1・2由来のすごわざ条件追加は常にグループ条件付きとして扱い、すごわざカード側（`get_koto_sugowaza_html()`）では `※「{代表グループ名}」編成時(とくせい1|とくせい2)` 注記（未設定時 `※グループ条件(とくせい1|とくせい2)`）、とくせい1・2カード側（`get_koto_trait_sugo_list()`）では追加文字直後・通常とくせい行の前に `デッキ内に「{代表グループ名}」の味方がいるとき、すごわざ条件追加：{条件}` 形式で描画します。代表グループ名は `koto_get_primary_affiliation_name()`（内部で `get_primary_affiliation_obj()`）で取得します。
  * 祝福・EX祝福・とくせい1・2の条件文言整形は共通ヘルパー `koto_format_sugo_cond_items()`（`lib/koto-display.php`）で行い、カンマ区切り複数文字（例: `あ,い`）も `「あ」「い」` 形式へ統一します。
* **検索用 JSON**: `koto-json-reformer.php` では親カテゴリのタグは持たせず子タグのみ保持し、祝福タグ（`blessing_en` / `blessing_jp`）は通常祝福と EX 祝福をマージして収集します（祝福トークン詳細は [blessing-token-guide.md](blessing-token-guide.md) 参照）。

## 概要
  |キー|型|要素数|データの役割|未実装?|
  |---|---|---|---|---|
  |id|int||キャラの投稿ID||
  |name|string||キャラ名||
  |_val_99_hp/atk|int||lv99時のHP/攻撃力||
  |_val_120_hp/atk|int||lv120時のHP/攻撃力||
  |talent_hp/atk|int||才能開花MAXで増加するHP/攻撃力||
  |is_no_lv120|bool||trueなら昇華なし(低レア、トークンなど)||
  |rarity|int||星の数||
  |rarity_detail|str||none,specialなど||
  |max_lavel|int||レアリティごと自動設定(★6は99) ※実コード上のキー名は `max_lavel`（タイポ）||
  |release_date|日付||実装日||
  |event|連想配列|任意|実装イベント||
  |sub_event / sub-event|連想配列|任意|サブイベント||
  |guerilla_root / gerilla_root|連想配列|任意|ゲリラ等ルート||
  |suitable_quest|連想配列|任意|適正クエスト||
  |attribute|str||属性||
  |sub_attributes|str|任意|サブ属性|
  |species|str||種族|
  |groups|連想配列|任意|グループ||
  |┣slug|str||グループのタームスラッグ||
  |┗name|str||グループのタームラベル||
  |waza|連想配列||わざタイムライン||
  |sugowaza|連想配列||すごわざタイムライン||
  |kotowaza|連想配列|5|ことわざタイムライン||
  |priority|int||すごわざ発動の順番|
  |trait1|連想配列|任意|とくせい１||
  |trait2|連想配列|任意|とくせい２||
  |blessing|連想配列|0~8|祝福とくせい||
  |ex_blessing|連想配列|0~8|EX祝福とくせい||
  |leader|連想配列||リーダーとくせい||
  |miracle_leader|連想配列|任意|ミラクルリーダーとくせい||
  |EX_skill|連想配列||EXスキル詳細||
  |charge_skill|連想配列||チャージスキル詳細||
  |corrections|json|任意|火力指数計算に必要な火力補正の配列||
  |chars|json|1~6|使える文字||
  |buff_counts_board|int|6|すごわざのみと、すごわざ＋各凸での盤面バフ||
  |buff_counts_hand|int|6|すごわざのみと、すごわざ＋各凸での手札バフ||
  |debuff_counts|int|6|すごわざのみと、すごわざ＋各凸でのデバフ||
  |name_ruby|str||キャラ名(並べ替え用)||
  |same_character_name|str||同キャラ判定用の追加名義（`＆`/`&` は複数人タッグ扱いで推移連結しない。`,`/`、`/改行は別名義として推移連結。`orig:〇〇` 接頭辞で強制的に `orig` スコープ扱い）||
  |same_char_is_collab|bool||`event` の `collaboration` 配下（コラボキャラ）判定||
  |same_char_work_ids|int[]||`collaboration` 直下の子タームID配列（直接付与のみは `[0]`、オリジナルは `[]`）||
  |cv|str||声優名||
  |acquisition|str||ガチャ産かその他||
  |max_ls_hp|int||最大リーダーhp倍率(並べ替え用)||
  |max_ls_atk|int||最大リーダーatk倍率(並べ替え用)||
  |firepower_index|int/配列||すごわざの火力指数（`simple_firepower_calc()` 結果）||
  |healingpower_index|int/配列||すごわざの回復指数（`simple_healingpower_calc()` 結果）||
  |is_estimate|bool||すごわざ倍率が未調査ならtrue||
  |is_koto_estimate|bool||ことわざ倍率が一部未調査ならtrue||
  |pre_evo_name|str||進化前の名前||
  |another_image_name|str||絵違いの名前||
  |is_break_fuku|bool||言塊突破・福があればtrue||
  |fuku_break|bool||言塊突破・福があればtrue（互換キー）||
  
## 詳細
### chars
  |キー|型|要素数|データの役割|未実装?|
  |---|---|---|---|---|
  |val|str||ひらがな||
  |slug|str||タクソノミーのスラッグ||
  |unlock|str||初期かとくせい1/2か祝福とくせいか||
  |attr|str||この文字の属性||
  |moji_group_cond|bool||グループ編成条件付き文字かどうか||
  |need_point|int||祝福解放時の必要ポイント（unlock_need_point）||
  |row_index|int||available_moji_loopの行番号（1始まり）||
### waza
  |キー|型|要素数|データの役割|未実装?|
  |---|---|---|---|---|
  |name|str||わざの名前||
  |variations|連想配列|任意|本体（わざのタイムライン）_parse_skill_groups_to_data参照||
  |scaling|連想配列|任意|倍率表の内容|||
#### variations
詳細は_parse_skill_groups_to_data参照  
#### scailing
詳細は$get_scaling_datas参照  
  |キー|型|要素数|データの役割|未実装?|
  |---|---|---|---|---|
  |type|str||収束か文字数か||
  |row|連想配列|2|倍率とその条件||
  |┣rate|float||倍率||
  |┗cond|連想配列|2|条件||
  |&ensp; ┣enemy|int||敵数||
  |&ensp; ┗moji|int||文字数||


### sugowaza
  |キー|型|要素数|データの役割|未実装?|
  |---|---|---|---|---|
  |name|str||わざの名前||
  |condition|連想配列|or条件の数|すごわざ発動条件_parse_activation_condition参照||
  |shift_type|str||わざシフト条件タイプ||
  |variations|連想配列|任意|本体（すごわざのタイムライン）_parse_skill_groups_to_data参照||
  |scaling|連想配列|任意|倍率表の内容（$get_scaling_datas参照）|||
#### variations
詳細は_parse_skill_groups_to_data参照  
概要はwaza参照
#### scailing
詳細は$get_scaling_datas参照  
概要はwaza参照

### kotowaza
  ['kotowaza'][0]から[4]まである
  |キー|型|要素数|データの役割|未実装?|
  |---|---|---|---|---|
  |level|int||凸数||
  |condition|連想配列|or条件の数|ことわざ発動条件_parse_activation_condition参照||
  |shift_type|str||シフト条件の種類||
  |variations|連想配列|任意|本体（ことわざのタイムライン）_parse_skill_groups_to_data参照||
  |scaling|連想配列|任意|倍率表の内容（$get_scaling_datas参照）|||
#### variations
詳細は_parse_skill_groups_to_data参照  
概要はwaza参照
#### scailing
詳細は$get_scaling_datas参照  
概要はwaza参照  

### traits
連想配列
**削除予定**
### trait1/2
  |キー|型|要素数|データの役割|未実装?|
  |---|---|---|---|---|
  |name|str||とくせい名||
  |contens|連想配列|任意|とくせい内容_parse_leader_skill_data参照||
### blessing
連想配列_parse_leader_skill_data参照
<!-- DONEヘルパー関数を参照させる部分はキーと型、軽い役割だけ表にしておく -->
### leader
連想配列_parse_leader_skill_data参照
### corrections
連想配列_calculate_correction_values参照

## 注釈
- get_character_spec_data内では$dataとして扱われる

# 検索用タグ
## search_tags
  |タグ名|どんなキャラか|実装済み?|
  |---|---|---|
　|char_connector|いうん所持|
  |char_small_yuyo|ゅょ所持|
  |axis_i|い以外のい軸|
  |axis_u|う以外のう軸|
  |axis_youon|ゅょ以外のゃゅょ軸|

## waza/sugo/koto_search_tags(_凸数)
  |タグ名|説明|未実装？|
  |---|---|---|
  |type_(わざタイプのvalue)|||
  |type_attack|なにかしらのダメージを与える行動||
  |attack_type_(攻撃タイプのvalue)|収束、文字数上昇など||
  |type_attack_single|単体単発攻撃||
  |type_attack_single_multi|単体連続攻撃||
  |type_attack_all|全体単発攻撃||
  |type_attack_all_multi|全体連続攻撃||
  |type_attack_random|乱打攻撃||
  |type__omni_advantage|全属性有利||

## trait_search_tags_1/2
  |タグ名|どんなキャラか|未実装?|
  |---|---|---|
  |give_trait|最近増えてる、ドロバフや火力補正の付与||
  |trait_(とくせいタイプのvalue)|||
  |trait_(とくせいタイプのvalue)_(サブタイプのvalue)|||
- 共鳴はresonance_critとresonance_atk


## 注釈
- get_character_spec_data内で$dataの中身として生成
- 保存時に_spec_dataから削除し別枠で保存
- 今後は拡大せず、カスタムテーブルも作成しない

# spec_json以外のメタデータ
## 並べ替え用
|名前|型|役割|
|---|---|---|
|firepower_index||火力指数の、検索ページでの|
|buff_count_board_lv(0~5)|int|盤面バフ|
|buff_count_hand_lv(0~5)|int|手札バフ|
|debuff_count_lv(0~5)|int|デバフ|
|99/120/talent/max_hp/atk|int|hp/atk|
|_sort_attr_index|int|属性|
|_sort_species_index|int|種族|
|impl_date|str(mySQLでのdate型)|実装日|
|name_ruby|str|キャラ名（ACFで作ってるfield）|
|max_ls_hp/atk|str（ACFのfield）|リーダーとくせいのmax倍率|
||||
## サーチタグ
|名前|型|役割|
|---|---|---|
|_waza_tags_str|str|簡易わざ/とくせい検索用|
|_sugo_tags_str|str|簡易わざ/とくせい検索用|
|_kotowaza_tags_str|str|簡易わざ/とくせい検索用|
|_kotowaza_tags_str_(0~4)|str|簡易わざ/とくせい検索用|
|_trait_tags_str_1|str|簡易わざ/とくせい検索用|
|_trait_tags_str_2|str|簡易わざ/とくせい検索用|
|_trait_tags_str_blessing|str|簡易わざ/とくせい検索用|

## 同キャラクター判定インデックス（`lib/koto-same-character.php`）
|保存先|種別|役割・仕様|
|---|---|---|
|`_koto_same_char_key`|postmeta（複数行）|`orig:{token}` / `collab:{work_term_id}:{token}` 形式の生判定キー。`name_ruby`（`＆`/`&` 区切り）と `same_character_name`（`＆`/`&`/`,`/`、`/改行区切り）を統合して保存。`event` スラッグ `collaboration` 直下子ターム（孫以降も親を辿って解決）でコラボ作品別に完全分離し、ルート直接付与のみは `collab:0` としてオリジナル（`orig`）と分離。`same_character_name` で `orig:〇〇`（全角コロン・大文字小文字許容）と指定したトークンは強制的に `orig` スコープとなり、コラボキャラの `name_ruby` に同名が含まれていればコラボ側キーを抑止する。|
|`koto_same_char_alias_map`|option（`autoload = 'no'`）|単体キャラ（`name_ruby` 分割後1パーツ、かつ `same_character_name` に `＆`/`&` を含まない）の `name_ruby` と `same_character_name`（単一値または `,`/`、`/改行区切り）を同一スコープ内で Union-Find 連結した同義語グループ逆引きマップ（`＆`/`&` を含むタッグ指定は連鎖爆発防止のためリンク生成元に含めないが、検索時のキー展開対象にはなる）。|
|`koto_same_char_cache_ver`|option（`autoload = 'yes'`）|Transient キャッシュキー `koto_same_chars_v{$ver}_{$post_id}` の全体バージョン番号。ターム構造変更・一括再構築時にインクリメントして O(1) 無効化。|
|`koto_same_char_index_stats`|option（`autoload = 'no'`）|一括構築統計（構築日時・処理キャラ数・登録キー数・同義語キー数・実行時間・ピークメモリ）。|

# 関数の概要
|関数名|引数|型|戻り値|型|副作用|
|---|---|---|---|---|---|
| get_character_spec_data|post_id|int|_spec_json|連想配列||
|$calc_lv120_stat|$val_99|int| $chouka_val|int||
|$collect_skill_tags|ACFの外枠のループ, 追加したい部分|json,配列|なし||わざ、すごわざのサーチタグ生成|
|$get_scaling_data|投稿ID,waza/sugowaza/kotowaza|int,str|状態と倍率をまとめた連想配列|連想配列||
|$calc_skill_buffs|_spec_json['sugowaza']['variations']|左の項目|バフ、デバフの総数|連想配列|なし|
|on_save_character_specs|投稿id|int|||各種メタデータの保存|
|_update_buff_search_meta|投稿id,spec_data|int,spec_data|||バフ検索用のメタデータ保存|
|_calculate_firepower_index|spec_data|spec_data|最大火力指数|int|なし|
|_calc_firepower_timeline|spec_data|spec_data|火力指数自動計算用配列|連想配列|なし| <!-- TODO_calc_firepower_timelineの作成 -->
|_calculate_correction_values|spec_data||火力補正値まとめ|連想配列|なし|
|$get_cond_text||||||
|_parse_trait_loop_to_data|ACFのとくせいループ,祝福か|連想配列,bool|spec_data[trait][contents]|連想配列|なし|
|parse_target_group|対象選択フィールドグループ|連想配列|崩したもの|連想配列|なし|
|_parse_activation_condition|とくせい/わざの発動条件ループ|連想配列|条件の連想配列|連想配列|なし|
|_parse_sugo_condition|ACFのすごわざ発動条件のgroup_loop|連想配列|条件の連想配列|連想配列|なし|
|_parse_leader_skill_data|ACFのリーダーとくせいループ|連想配列||連想配列|なし|
|parse_ls_eff|ACFのls_statusloop|連想配列||連想配列|なし|
|split_str_comma|任意の文字列|str|文字列の配列|配列|なし|
|_parse_skill_groups_to_data|ACFのループ,シフトタイプ|連想配列,str|わざの連想配列|連想配列|なし|
|_parse_ex_skill|ACFの配列|連想配列|exスキル内容|連想配列|なし|
|_parse_charge_skill|ACFの配列|連想配列|chargeスキル内容|連想配列|なし|
|||||||
|||||||
|||||||


# 関数の詳細仕様
## 内部データ管理用
### get_character_spec_data
下記の様々な関数を利用して、spec_jsonを作る
### $collect_skiil_tags
ACFのデータを直接受け取り、そこからわざや攻撃のタイプだけを取り出して検索タグ化する
### $get_scaling_data
投稿IDとワザの種類を受け取り、中でget_fieldして倍率表の内容を網羅する  
戻り値
```
$scaling (
    [type] => enemy/moji(str)
    [rows]=>(
        [rate]=>倍率(float)
        [cond]=>(
            [enemy]=>敵数(int)
            [moji]=>文字数(int)
        )
    )
)
```
### $calc_skill_buffs
_spec_jsonのわざvariationsについてforeachを回して、盤面バフ、手札バフ、デバフの理論上の最大を追加条件や対象を無視して計算する  
デバフについては対象を敵のみに絞っている　 
戻り値  
```
[
    'board' => 盤面int,
    'hand' => 手札int,
    'debuff' => デバフint
]
```
### on_save_charater_specs
spec_dataからsearchtagsを削除したものと、サーチタグと、並べ替え用メタデータを保存する  
サーチタグは半角スペースで囲んで、implodeして一つのstrとして保存
### _calculate_firepower_index
TODOcorrectionsの作り方を見たら戻る
### _calculation_correction_values
TODOspec_dataのとくせいとリーダーとくせいの作り方を見たら戻る
### parse_target_group
ACFの対象選択フィールドグループから以下のような連想配列を作る
otherの場合slugは空白で、nameに文章を入れる
```
$result=[
    [type]=>対象タイプstr
    [obj]=>[ //以下の連想配列の配列
        [slug]=>スラッグstr
        [name]=>名前str
    ]
]
```
### split_str_comma
受け取った文字列の、と,でexplodeし、空白を除去した配列を返す
### _parse_trait_loop_to_data
ACFのループからとくせいの中身を取り出し、データを解析する。
戻り値
 - 祝福の場合[levels]があり、[value]にはlv1の値を採用
 - [rate_type]が一意に決まる[type],[sub_type]の場合は自動でadjustする
 - target_infoは[target_info][type]によりswitchすることで無駄な取得を避ける
 - 各タイプにおいて、サブタイプによっては値のあるフィールドに値があるかを参照するため、サブタイプの追加に強い
 - ただしnew_traitsはサブタイプで分岐する
戻り値は以下の連想配列の配列
```
[ 
    [type]=>とくせいタイプstr
    [sub_type]=>とくせいサブタイプstr
    [rate_type]=>parcentage/fixed(str)
    [value]=>とくせいの値float
    [levels]=>(　//祝福の場合のみ
        [lv]=>祝福レベルint
        [value]=>とくせいの値float
        [point]=>必要累計ポイント数int
    )
    [whose]=>誰の？str
    [super_heal]=>スーパーヒール回復値(int)
    [limit_break]=>上限解放値(int)
    [turn_count]=>ドロバフ、看破、牽制、腐敗などのターン数(int) ※turnキーにも同値を保持
    [attack_limit_count]=>回数制限「X回まで」(int, 設定時のみ)
    [moji_index]=>追加文字の行番号指定配列(int[], 設定時のみ)
    [target_info]=>(
        parse_target_groupの戻り値
    )
    [per_unit]=>キャラ数依存かどうかbool
    [unit_target]=>( //per_unitがtrueの場合のみ
        parse_target_groupの戻り値
    )
    [conditions]=>[　//以下の連想配列の配列
        [type]=>条件タイプstr
        [val]=>[値1,値2,...] //数値は自動でintに変換される
        [hp_deatil]=>more/less/just(str)
        [cond_target]=>[
            parse_target_groupの戻り値
        ]
    ]
]

```

### _parse_trait_condition
ACFのとくせいの条件/わざ追加条件ループフィールドを受け取り、jsonを作成  
戻り値は以下の連想配列の配列
```
[
    [type]=>条件タイプstr
    [val]=>[値1,値2,...] //数値は自動でintに変換される
    [hp_deatil]=>more/less/just(str)
    [cond_target]=>[
        parse_target_groupの戻り値
    ]
]
```

### _parse_sugo_condition
ACFのすごわざ条件のgroup_loopを受け取り、すごわざ/ことわざ発動条件を解析する
```
[　//以下の連想配列の配列
    ['get_place']=>default/blessing/ex_blessing(str)
    ['need_point']=>必要祝福ポイントint
    ['conditions']=>[
        [type]=>すごわざ条件タイプstr
        [val]=>[値1,値2,...] //数値は自動でintに変換される
    ]
]
```

### _parse_leader_skill_data
ACFのリーダーとくせいループを受け取り、jsonを成型する  
戻り値は以下の連想配列の配列
```
[
    [type]=>リーダーとくせいタイプstr
    [conditions]=>[ //2次元配列: 外側がOR条件パターン(ls_cond_pattern_loop)、内側がAND条件(ls_cond_loop)
        [
            [
                [type]=>リーダーとくせい条件タイプstr
                [val]=>[値1,値2,...] //数値は自動でintに変換される
                [cond_targets]=>[　//以下の連想配列の配列
                    [type]=>対象タイプstr
                    [obj]=>[ //以下の連想配列の配列
                        [slug]=>スラッグstr
                        [name]=>名前str
                    ]
                    [total_tf]=>編成条件が、「合計〇体」かどうかbool
                    [need_num]=>編成必要数int
                ]
            ]
        ]
    ]
    [limit_wave]=>上限wave(int)
    [per_unit]=>キャラ数依存かどうかbool
    [main_eff]=>[ //以下の連想配列の配列
        [targets]=>[ //以下の連想配列の配列
            parse_target_groupの戻り値
        ]
        [value_raws]=>[ //以下の連想配列の配列
            [status]=>補正対象値str
            [resist]=>状態異常str
            [value]=>補正値float
        ]
    ]
    [exp]=>経験値補正値float
    [buff_count]=>バフ数int
    [converge_rate]=>[
        conv_2=>二体の時float,
        conv_1=>一体の時float
        ]
    [turn_count]=>ターン数int
]
```

### parse_ls_eff
ACFのループから、リーダーとくせいの補正対象ステータス、はじく状態異常、補正値を成型する
```
$result=[ //以下の連想配列の配列
    [status]=>補正対象ステータスstr
    [resist]=>はじく状態異常str
    [value]=>補正値float
]
```
### _parse_skill_groups_to_data
ACFのループと受け取ったシフト条件から、わざの効果とシフト条件、追加条件を解析
```
$result=[ //以下の連想配列の配列
    [shift_value]=[]シフト条件strの配列
    [timelines]=[ //以下の連想配列の配列
        [type]=>わざタイプstr
        [attack_type]=>[]攻撃タイプstrの配列
        [at_type_target]=>[
                [type]=>対象タイプstr
                [obj]=>[ //以下の連想配列の配列
                    [slug]=>スラッグstr
                    [name]=>名前str
                ]
        ]
        [killer_rate]=>上昇する対象への倍率float
        [target]=>[
            [main]=>わざの対象str
            [type]=>対象タイプstr
            [obj]=>[ //以下の連想配列の配列
                [slug]=>スラッグstr
                [name]=>名前str
            ]
        ]
        [color_order]=>[]strの配列
        [value]=>バフの値、倍率など（HP依存攻撃時も最大倍率）float
        [value_min]=>HP依存攻撃の通常段最小倍率float
        [value_last]=>連撃の最終段倍率（HP依存連撃時も最終段最大倍率）float
        [value_last_min]=>HP依存連撃の最終段最小倍率float
        [hit_count]=>攻撃回数int
        [is_moji_healing]=>文字数回復bool
        [resist_status]=>防ぐ状態異常str
        [token_id]=>トークンのid(str)
        [moji_exhaust]=>文字失効bool
        [omni_advantage]=>全属性有利bool
        [element]=>攻撃属性slug（str）
        [turn_count]=>ターン数int
        [pressure_debuff]=>重圧デバフintの配列
        [bt_field_eff]=>[ //以下の連想配列の配列
            [target]=>[
                [type]=>対象タイプstr
                [obj]=>[ //以下の連想配列の配列
                    [slug]=>スラッグstr
                    [name]=>名前str
                ]
            ]
            [value_type]=>フィールド補正タイプstr
            [value]=>フィールド補正値int
        ]
        [conditions]=>[ //以下の連想配列の配列
            [type]=>条件タイプstr
            [val]=>[値1,値2,...] //数値は自動でintに変換される
            [hp_deatil]=>more/less/just(str)
            [cond_target]=>[
                parse_target_groupの戻り値
            ]
        ]
    ]
]
```
### _parse_ex_skill
投稿idから、EXスキルの構造を取得
```
$result=[
    [name]=>EXスキル名str
    [skill_kind]=>EXスキルタイプstr
    [add_eff]=>[
        [type]=>付属効果タイプstr
        [target]=>対象str
        [value]=>値int
        [turn_count]=>ターン数int
    ]
    [add_traits]=>[ //以下の連想配列の配列
      _parse_trait_loop_to_dataの戻り値
    ]
    [search_priority]=>[
        parse_target_groupの戻り値
    ]
]
```
### _parse_charge_skill
投稿idからチャージスキルの詳細を作成
```
$result=[
    [name]=>チャージスキル名str
    [need_charge]=>必要チャージint
    [effect]=>[ //以下の連想配列の配列
        [type]=>効果タイプstr
        [target]=>[
            [main]=>わざ対象str
            [type]=>対象タイプstr
            [obj]=>[ //以下の連想配列の配列
                [slug]=>スラッグstr
                [name]=>名前str
            ]
        ]
        [target_status]=>[]対象状態異常strの配列
        [value]=>値int
        [turn_count]=>ターン数
    ]
]
```

## 検索ロジック用

# 検索機能の実装方針
- _spec_jsonからカスタムテーブルを生成するのではなく、検索用に_spec_jsonのわざ、とくせい部分を二層までのフラットな構造に要約する
- フラット構造のjsonにサーチタグも入れる
- サーバー側ではなく、スマホ側で検索させる
- サーチタグたちは現在spec_jsonの外にあるが、全キャラ分の検索用jsonに統合する
- タグと検索用のフラット化したjsonを全キャラ分統合したjsonファイルを作成する
- フラット構造の作り方
  1. 基本的には、情報は捨てない
  2. 階層を浅く
  3. 文字数を減らす
  4. 検索に必要ない情報は捨てる 
- フラット構造を作る前に、UIを検討し、ほしい機能を協力者と相談する
- 紙とペンでjson構造を考える
**イメージ**
```
{
  "id": 1234,
  "name": "アイ",
  "search_ls": [
    {
      "atk": 200,
      "hp": 100,
      "attrs": ["light", "dark"],
      "needs": 0,             // 無条件
      "is_coop": false
    },
    {
      "atk": 300,
      "hp": 100,
      "attrs": ["light"],
      "needs": 10,            // 10体編成条件
      "is_coop": true         // 連携
    }
  ],
  "traits": ["god_buff", "super_heal", "shield_break"]
}
```

---

## 関連ドキュメント

* [ドキュメント索引](index.md)
* [システムアーキテクチャ＆コードマップ](codebase-map.md)
* [祝福トークン作成・運用ガイドライン](blessing-token-guide.md)
