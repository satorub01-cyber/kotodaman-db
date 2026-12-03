<?php
// =========================================================
// iPhone風トグルスイッチを出力する共通関数（CSS＆JS内包版）
// =========================================================
function render_ios_toggle($name, $current_val = 'OR', $label_off = 'OR', $label_on = 'AND', $width = 40, $has_frame = true, $checkbox_class = '')
{
    static $assets_outputted = false;

    $is_on = ($current_val === 'AND');
    $active_off = !$is_on ? 'active' : '';
    $active_on = $is_on ? 'active' : '';
    $capsule_class = $has_frame ? ' ios-toggle-capsule' : '';

    // スイッチの比率計算
    $height = round($width * 0.56); // 高さを横幅の約56%に
    $padding = 2; // ノブの余白
    $knob_size = $height - ($padding * 2); // ノブの直径
    $translate_x = $width - $knob_size - ($padding * 2); // 移動距離

    // JavaScriptで使うセレクタのクラス名
    // `ios-toggle-container-minimal` は `ios-toggle-wrapper` に変更
    // `ios-toggle-wrapper` は常に存在し、`ios-toggle-capsule` が外枠のスタイルを定義する
    $wrapper_class = 'ios-toggle-wrapper';
    $js_selector_class = '.' . $wrapper_class;

    // CSS変数名も変更
    $css_var_prefix = '--sw-';

    ob_start();

    if (!$assets_outputted) {
?>
        <style>
            .ios-toggle-wrapper {
                display: inline-flex;
                align-items: center;
                gap: 8px;
                font-size: 14px;
                vertical-align: middle;
                box-sizing: border-box;
            }

            /* 外枠（カプセル型）のスタイル */
            .ios-toggle-wrapper.ios-toggle-capsule {
                background-color: #fff;
                border: 1px solid #ccc;
                border-radius: 4px;
                padding: 4px 8px;
            }

            .ios-toggle-label-text {
                cursor: pointer;
                transition: color 0.2s, font-weight 0.2s;
                user-select: none;
            }

            .ios-toggle-label-text.active {
                color: #2271b1;
                font-weight: bold;
            }

            .ios-toggle-label-text:not(.active) {
                color: #777;
            }

            .ios-toggle-switch-dynamic {
                position: relative;
                display: inline-block;
                width: var(<?php echo $css_var_prefix; ?>width);
                height: var(<?php echo $css_var_prefix; ?>height);
            }

            .ios-toggle-switch-dynamic input {
                opacity: 0;
                width: 0;
                height: 0;
                position: absolute;
            }

            .ios-toggle-slider-dynamic {
                position: absolute;
                cursor: pointer;
                top: 0;
                left: 0;
                right: 0;
                bottom: 0;
                background-color: #e5e5ea;
                transition: .3s;
                border-radius: var(<?php echo $css_var_prefix; ?>height);
            }

            .ios-toggle-slider-dynamic:before {
                position: absolute;
                content: "";
                height: var(<?php echo $css_var_prefix; ?>knob);
                width: var(<?php echo $css_var_prefix; ?>knob);
                left: var(<?php echo $css_var_prefix; ?>pad);
                bottom: var(<?php echo $css_var_prefix; ?>pad);
                background-color: white;
                transition: .3s;
                border-radius: 50%;
                box-shadow: 0 1px 2px rgba(0, 0, 0, 0.1);
            }

            .ios-toggle-checkbox:checked+.ios-toggle-slider-dynamic {
                background-color: #2271b1;
            }

            .ios-toggle-checkbox:checked+.ios-toggle-slider-dynamic:before {
                transform: translateX(var(<?php echo $css_var_prefix; ?>translate));
            }
        </style>
        <script>
            document.addEventListener('DOMContentLoaded', function() {
                // トグルスイッチの状態に合わせてラベルとHidden要素を更新する共通関数
                const updateLabels = function(checkbox) {
                    const container = checkbox.closest('<?php echo $js_selector_class; ?>');
                    if (container) {
                        const labels = container.querySelectorAll('.ios-toggle-label-text');
                        const isChecked = checkbox.checked;
                        labels[0].classList.toggle('active', !isChecked);
                        labels[1].classList.toggle('active', isChecked);

                        // チェックされている時は hidden(OR) を無効化してURLパラメータのダブりを防ぐ
                        const hiddenInput = container.querySelector('input[type="hidden"]');
                        if (hiddenInput) {
                            hiddenInput.disabled = isChecked;
                        }
                    }
                };

                // 文字クリックとスイッチを連動させる共通処理
                document.body.addEventListener('change', function(e) {
                    if (e.target.classList.contains('ios-toggle-checkbox')) {
                        updateLabels(e.target);
                    }
                });

                document.body.addEventListener('click', function(e) {
                    const label = e.target.closest('.ios-toggle-label-text');
                    if (!label) return;

                    const container = label.closest('<?php echo $js_selector_class; ?>');
                    const checkbox = container.querySelector('.ios-toggle-checkbox');
                    const labels = container.querySelectorAll('.ios-toggle-label-text');
                    const isFirstLabel = (label === labels[0]);

                    if ((isFirstLabel && checkbox.checked) || (!isFirstLabel && !checkbox.checked)) {
                        checkbox.checked = !checkbox.checked;
                        checkbox.dispatchEvent(new Event('change', {
                            bubbles: true
                        }));
                    }
                });

                // フォームリセット時（条件クリア時）にラベルのスタイルを追従させる
                document.body.addEventListener('reset', function(e) {
                    setTimeout(() => {
                        const toggles = e.target.querySelectorAll('.ios-toggle-checkbox');
                        toggles.forEach(checkbox => updateLabels(checkbox));
                    }, 0); // DOMの状態がリセットされた直後に実行
                });

                // 初期表示時にも hidden の disabled 状態をセットする
                const initialToggles = document.querySelectorAll('.ios-toggle-checkbox');
                initialToggles.forEach(checkbox => { // `closest` は `ios-toggle-wrapper` を探すように変更
                    const hiddenInput = checkbox.closest('<?php echo $js_selector_class; ?>').querySelector('input[type="hidden"]');
                    if (hiddenInput) hiddenInput.disabled = checkbox.checked;
                });
            });
        </script>
    <?php
        $assets_outputted = true;
    }
    // `ios-toggle-container-minimal` を `ios-toggle-wrapper` に変更し、`ios-toggle-capsule` を条件付きで追加
    ?>
    <span class="<?php echo $wrapper_class . $capsule_class; ?>" style="
        <?php echo $css_var_prefix; ?>width: <?php echo $width; ?>px;
        <?php echo $css_var_prefix; ?>height: <?php echo $height; ?>px;
        <?php echo $css_var_prefix; ?>knob: <?php echo $knob_size; ?>px;
        <?php echo $css_var_prefix; ?>pad: <?php echo $padding; ?>px;
        <?php echo $css_var_prefix; ?>translate: <?php echo $translate_x; ?>px;">
        <span class="ios-toggle-label-text <?php echo $active_off; ?>"><?php echo esc_html($label_off); ?></span>
        <label class="ios-toggle-switch-dynamic">
            <input type="hidden" name="<?php echo esc_attr($name); ?>" value="OR">
            <input type="checkbox" class="ios-toggle-checkbox <?php echo esc_attr($checkbox_class); ?>" name="<?php echo esc_attr($name); ?>" value="AND" <?php checked($is_on, true); ?>>
            <span class="ios-toggle-slider-dynamic"></span>
        </label>
        <span class="ios-toggle-label-text <?php echo $active_on; ?>"><?php echo esc_html($label_on); ?></span>
    </span>
<?php
    return ob_get_clean();
}
// シンプルなチェックボックスでrender_ios_toggleを利用するための関数
function render_simple_relation_toggle($name, $initial = 'OR')
{
    $norm_params = function_exists('koto_get_normalized_search_params') ? koto_get_normalized_search_params() : $_GET;
    $relation = isset($norm_params["{$name}_relation"]) ? $norm_params["{$name}_relation"] : $initial;
    if (function_exists('render_ios_toggle')) {
        echo render_ios_toggle("{$name}_relation", $relation, 'OR', 'AND', 40, false); // 外枠なしで呼び出す
    }
}
// =================================================================
// コトダマンDB 検索機能拡張ロジック
// =================================================================

/**
 * URLデコードを再帰的に適用する（最大5回）。
 */
function koto_search_fully_decode($str)
{
    $prev = is_scalar($str) ? (string) $str : '';
    for ($i = 0; $i < 5; $i++) {
        $decoded = rawurldecode($prev);
        if ($decoded === $prev) {
            break;
        }
        $prev = $decoded;
    }
    return $prev;
}

/**
 * 検索URL短縮キーと内部パラメータ名の対応表・デフォルト値定義を取得する。
 */
function koto_get_search_param_mappings()
{
    return [
        'scalar' => [
            's'                               => 's',
            'search_char'                     => 'char',
            'tx_cv'                           => 'cv',
            'include_trait_status_resistance' => 't_res',
            'string_match_target'             => 'char_mode',
            'search_char_relation'            => 'char_rel',
            'tx_axis_relation'                => 'axis_rel',
            'tx_attr_relation'                => 'attr_rel',
            'tx_attr_sub'                     => 'attr_sub',
            'tx_species_relation'             => 'species_rel',
            'tx_acq_relation'                 => 'acq_rel',
            'tx_group_relation'               => 'group_rel',
            'tx_event_relation'               => 'event_rel',
            'tx_quest_relation'               => 'quest_rel',
            'tx_gimmick_relation'             => 'gimmick_rel',
            'tx_rarity_relation'              => 'rarity_rel',
            'tx_skill_tags_relation'          => 'skill_rel',
            'tx_trait_tags_relation'          => 'trait_rel',
            'leader_target_relation'          => 'l_rel',
            'leader_hp_val'                   => 'l_hp',
            'leader_atk_val'                  => 'l_atk',
        ],
        'array' => [
            'tx_axis'       => 'axis',
            'tx_attr'       => 'attr',
            'tx_species'    => 'species',
            'tx_acq'        => 'acq',
            'tx_group'      => 'group',
            'tx_event'      => 'event',
            'tx_quest'      => 'quest',
            'tx_gimmick'    => 'gimmick',
            'tx_rarity'     => 'rarity',
            'tx_priority'   => 'pri',
            'tx_skill_tags' => 'skill',
            'scope_skill'   => 'skill_scope',
            'tx_trait_tags' => 'trait',
            'scope_trait'   => 'trait_scope',
        ],
        'defaults' => [
            'search_char_relation'            => 'AND',
            'tx_axis_relation'                => 'OR',
            'tx_attr_relation'                => 'OR',
            'tx_attr_sub'                     => 'OR',
            'tx_species_relation'             => 'OR',
            'tx_acq_relation'                 => 'OR',
            'tx_group_relation'               => 'OR',
            'tx_event_relation'               => 'OR',
            'tx_quest_relation'               => 'OR',
            'tx_gimmick_relation'             => 'OR',
            'tx_rarity_relation'              => 'OR',
            'tx_skill_tags_relation'          => 'OR',
            'tx_trait_tags_relation'          => 'OR',
            'string_match_target'             => 'OR',
            'include_trait_status_resistance' => '',
            'leader_target_relation'          => 'AND',
        ],
        'default_scope_skill' => ['waza', 'sugo', 'kotowaza'],
        'default_scope_trait' => ['t1', 't2', 'blessing'],
    ];
}

/**
 * 短縮URLパラメータおよび旧URLパラメータの両方を安全な正規化配列へ変換する。
 *
 * @param array $raw_get wp_unslash($_GET) 等のクエリ配列
 * @return array 内部正規化キー（tx_attr => [...], leader_status_type => [...] 等）の配列
 */
function koto_normalize_search_query_params(array $raw_get)
{
    $maps = koto_get_search_param_mappings();

    $sanitize_one = static function ($v, $preserve_inner_space = false): string {
        $s = sanitize_text_field((string) $v);
        if (!$preserve_inner_space) {
            $s = trim($s);
        }
        return mb_substr($s, 0, 200, 'UTF-8');
    };

    $extract_comma_list = static function ($raw_val) use ($sanitize_one): array {
        $chunks = is_array($raw_val) ? $raw_val : [$raw_val];
        $items = [];
        foreach ($chunks as $chunk) {
            if (!is_scalar($chunk)) {
                continue;
            }
            $parts = explode(',', (string) $chunk);
            foreach ($parts as $part) {
                // WPの日本語タームスラッグ（%e8%a8%80...）や旧URL二重エンコードが
                // sanitize_text_field() の %xx 除去で消えないよう先にデコードする
                $decoded = koto_search_fully_decode($part);
                $clean = $sanitize_one($decoded);
                if ($clean !== '') {
                    $items[] = $clean;
                    if (count($items) >= 100) {
                        break 2;
                    }
                }
            }
        }
        return $items;
    };

    $clean = [];

    // 1. 単一値・トグル（短縮キー優先、旧キー互換）
    foreach ($maps['scalar'] as $canonical_key => $short_key) {
        $raw_val = null;
        if (array_key_exists($short_key, $raw_get)) {
            $raw_val = $raw_get[$short_key];
        } elseif (array_key_exists($canonical_key, $raw_get)) {
            $raw_val = $raw_get[$canonical_key];
        }
        if ($raw_val === null) {
            continue;
        }
        if (is_array($raw_val)) {
            $raw_val = reset($raw_val);
        }
        if (is_scalar($raw_val)) {
            $val = $sanitize_one($raw_val, $canonical_key === 's');
            if (trim($val) !== '') {
                $clean[$canonical_key] = $val;
            }
        }
    }

    foreach (['sort' => 'sort_key', 'order' => 'sort_order'] as $short_k => $canon_k) {
        $raw_val = $raw_get[$short_k] ?? $raw_get[$canon_k] ?? null;
        if (is_array($raw_val)) {
            $raw_val = reset($raw_val);
        }
        if ($raw_val !== null && is_scalar($raw_val)) {
            $val = $sanitize_one($raw_val);
            if ($val !== '') {
                $clean[$canon_k] = $val;
            }
        }
    }

    // 2. カンマ区切り配列（短縮キー・旧キー両対応）
    foreach ($maps['array'] as $canonical_key => $short_key) {
        $raw_val = null;
        if (array_key_exists($short_key, $raw_get)) {
            $raw_val = $raw_get[$short_key];
        } elseif (array_key_exists($canonical_key, $raw_get)) {
            $raw_val = $raw_get[$canonical_key];
        } elseif (array_key_exists($canonical_key . '[]', $raw_get)) {
            $raw_val = $raw_get[$canonical_key . '[]'];
        }
        if ($raw_val !== null) {
            $items = $extract_comma_list($raw_val);
            if (!empty($items)) {
                $clean[$canonical_key] = $items;
            }
        }
    }

    // 3. リーダー対象
    if (isset($raw_get['l_tgt']) && is_scalar($raw_get['l_tgt']) && trim((string) $raw_get['l_tgt']) === 'all') {
        $clean['leader_target_type'] = 'all';
    } elseif (array_key_exists('l_attr', $raw_get)) {
        $items = $extract_comma_list($raw_get['l_attr']);
        if (!empty($items)) {
            $clean['leader_target_type'] = 'attribute';
            $clean['leader_target_attr'] = $items;
        }
    } elseif (array_key_exists('l_spe', $raw_get)) {
        $items = $extract_comma_list($raw_get['l_spe']);
        if (!empty($items)) {
            $clean['leader_target_type'] = 'species';
            $clean['leader_target_species'] = $items;
        }
    } elseif (array_key_exists('l_grp', $raw_get)) {
        $items = $extract_comma_list($raw_get['l_grp']);
        if (!empty($items)) {
            $clean['leader_target_type'] = 'affiliation';
            $clean['leader_target_group'] = $items;
        }
    } else {
        if (isset($raw_get['leader_target_type']) && is_scalar($raw_get['leader_target_type'])) {
            $lt = $sanitize_one($raw_get['leader_target_type']);
            if ($lt !== '') {
                $clean['leader_target_type'] = $lt;
            }
        }
        foreach (['leader_target_attr', 'leader_target_species', 'leader_target_group'] as $lk) {
            $raw_val = $raw_get[$lk] ?? $raw_get[$lk . '[]'] ?? null;
            if ($raw_val !== null) {
                $items = $extract_comma_list($raw_val);
                if (!empty($items)) {
                    $clean[$lk] = $items;
                }
            }
        }
    }

    // 4. リーダー状態異常耐性・その他効果
    if (array_key_exists('l_st', $raw_get)) {
        $st_types = [];
        $st_vals = [];
        foreach ($extract_comma_list($raw_get['l_st']) as $pair_str) {
            $colon_pos = strpos($pair_str, ':');
            $st_type = $colon_pos !== false ? trim(substr($pair_str, 0, $colon_pos)) : trim($pair_str);
            $st_val  = $colon_pos !== false ? trim(substr($pair_str, $colon_pos + 1)) : '';
            if ($st_type !== '') {
                $st_types[] = $st_type;
                $st_vals[]  = $st_val;
            }
        }
        if (!empty($st_types)) {
            $clean['leader_status_type'] = $st_types;
            $clean['leader_status_val']  = $st_vals;
        }
    } else {
        $raw_st_types = $raw_get['leader_status_type'] ?? $raw_get['leader_status_type[]'] ?? null;
        $raw_st_vals  = $raw_get['leader_status_val'] ?? $raw_get['leader_status_val[]'] ?? [];
        if ($raw_st_types !== null) {
            $types_arr = is_array($raw_st_types) ? array_values($raw_st_types) : [$raw_st_types];
            $vals_arr  = is_array($raw_st_vals) ? array_values($raw_st_vals) : [$raw_st_vals];
            $st_types = [];
            $st_vals  = [];
            foreach ($types_arr as $idx => $t) {
                if (!is_scalar($t)) {
                    continue;
                }
                $ct = $sanitize_one($t);
                if ($ct !== '') {
                    $st_types[] = $ct;
                    $cv_raw = $vals_arr[$idx] ?? '';
                    $st_vals[] = is_scalar($cv_raw) ? $sanitize_one($cv_raw) : '';
                    if (count($st_types) >= 50) {
                        break;
                    }
                }
            }
            if (!empty($st_types)) {
                $clean['leader_status_type'] = $st_types;
                $clean['leader_status_val']  = $st_vals;
            }
        }
    }

    if (array_key_exists('l_oth', $raw_get)) {
        $ot_types = [];
        $ot_vals = [];
        foreach ($extract_comma_list($raw_get['l_oth']) as $pair_str) {
            $colon_pos = strpos($pair_str, ':');
            $ot_type = $colon_pos !== false ? trim(substr($pair_str, 0, $colon_pos)) : trim($pair_str);
            $ot_val  = $colon_pos !== false ? trim(substr($pair_str, $colon_pos + 1)) : '';
            if ($ot_type !== '') {
                $ot_types[] = $ot_type;
                $ot_vals[]  = $ot_val;
            }
        }
        if (!empty($ot_types)) {
            $clean['leader_other_type'] = $ot_types;
            $clean['leader_other_val']  = $ot_vals;
        }
    } else {
        $raw_ot_types = $raw_get['leader_other_type'] ?? $raw_get['leader_other_type[]'] ?? null;
        $raw_ot_vals  = $raw_get['leader_other_val'] ?? $raw_get['leader_other_val[]'] ?? [];
        if ($raw_ot_types !== null) {
            $types_arr = is_array($raw_ot_types) ? array_values($raw_ot_types) : [$raw_ot_types];
            $vals_arr  = is_array($raw_ot_vals) ? array_values($raw_ot_vals) : [$raw_ot_vals];
            $ot_types = [];
            $ot_vals  = [];
            foreach ($types_arr as $idx => $t) {
                if (!is_scalar($t)) {
                    continue;
                }
                $ct = $sanitize_one($t);
                if ($ct !== '') {
                    $ot_types[] = $ct;
                    $cv_raw = $vals_arr[$idx] ?? '';
                    $ot_vals[] = is_scalar($cv_raw) ? $sanitize_one($cv_raw) : '';
                    if (count($ot_types) >= 50) {
                        break;
                    }
                }
            }
            if (!empty($ot_types)) {
                $clean['leader_other_type'] = $ot_types;
                $clean['leader_other_val']  = $ot_vals;
            }
        }
    }

    // 5. リーダー追加条件（短縮: lc0..lc20、旧: leader_cond_0_*..leader_cond_20_*）
    $short_cond_indices = [];
    foreach ($raw_get as $k => $v) {
        if (preg_match('/^lc(\d+)$/', (string) $k, $m)) {
            $idx = (int) $m[1];
            if ($idx >= 0 && $idx <= 20) {
                $short_cond_indices[] = $idx;
            }
        }
    }
    if (!empty($short_cond_indices)) {
        sort($short_cond_indices);
        foreach ($short_cond_indices as $idx) {
            $raw_type = $raw_get["lc{$idx}"] ?? '';
            if (!is_scalar($raw_type)) {
                continue;
            }
            $c_type = $sanitize_one($raw_type);
            if ($c_type === '') {
                continue;
            }
            $prefix = "leader_cond_{$idx}_";
            $clean["{$prefix}type"] = $c_type;

            if (array_key_exists("lc{$idx}_attr", $raw_get)) {
                $items = $extract_comma_list($raw_get["lc{$idx}_attr"]);
                $clean["{$prefix}target"] = 'attribute';
                if (!empty($items)) {
                    $clean["{$prefix}attr"] = $items;
                }
            } elseif (array_key_exists("lc{$idx}_spe", $raw_get)) {
                $items = $extract_comma_list($raw_get["lc{$idx}_spe"]);
                $clean["{$prefix}target"] = 'species';
                if (!empty($items)) {
                    $clean["{$prefix}species"] = $items;
                }
            } elseif (array_key_exists("lc{$idx}_grp", $raw_get)) {
                $items = $extract_comma_list($raw_get["lc{$idx}_grp"]);
                $clean["{$prefix}target"] = 'affiliation';
                if (!empty($items)) {
                    $clean["{$prefix}group"] = $items;
                }
            } elseif (isset($raw_get["lc{$idx}_tgt"]) && is_scalar($raw_get["lc{$idx}_tgt"])) {
                $c_tgt = $sanitize_one($raw_get["lc{$idx}_tgt"]);
                if ($c_tgt !== '') {
                    $clean["{$prefix}target"] = $c_tgt;
                }
            }

            if (isset($raw_get["lc{$idx}_v"]) && is_scalar($raw_get["lc{$idx}_v"])) {
                $c_val = $sanitize_one($raw_get["lc{$idx}_v"]);
                if ($c_val !== '') {
                    $clean["{$prefix}val"] = $c_val;
                }
            }
            if (isset($raw_get["lc{$idx}_txt"]) && is_scalar($raw_get["lc{$idx}_txt"])) {
                $c_txt = $sanitize_one($raw_get["lc{$idx}_txt"]);
                if ($c_txt !== '') {
                    $clean["{$prefix}text"] = $c_txt;
                }
            }
        }
    } else {
        $cond_key_count = 0;
        foreach ($raw_get as $k => $val) {
            $k_str = preg_replace('/\[\]$/', '', (string) $k);
            if (preg_match('/^leader_cond_(\d+)_(type|target|attr|species|group|val|text)$/', $k_str, $m)) {
                $cond_idx = (int) $m[1];
                $field = $m[2];
                if ($cond_idx < 0 || $cond_idx > 20 || $cond_key_count >= 60) {
                    continue;
                }
                $cond_key_count++;
                if (in_array($field, ['attr', 'species', 'group'], true)) {
                    $items = $extract_comma_list($val);
                    if (!empty($items)) {
                        $clean[$k_str] = $items;
                    }
                } elseif (is_scalar($val)) {
                    $sv = $sanitize_one($val);
                    if ($sv !== '') {
                        $clean[$k_str] = $sv;
                    }
                }
            }
        }
    }

    return $clean;
}

/**
 * 現在の $_GET を正規化した検索パラメータ配列として取得する。
 */
function koto_get_normalized_search_params()
{
    return koto_normalize_search_query_params(wp_unslash($_GET));
}

/**
 * タクソノミータームのチェック判定（エンコード済みスラッグ・デコード済みスラッグ両対応）。
 */
function koto_is_search_term_checked($term_slug, array $selected_values)
{
    if (empty($selected_values)) {
        return false;
    }
    $decoded_slug = koto_search_fully_decode((string) $term_slug);
    foreach ($selected_values as $val) {
        if (!is_scalar($val)) {
            continue;
        }
        $s = (string) $val;
        if ($s === (string) $term_slug || koto_search_fully_decode($s) === $decoded_slug) {
            return true;
        }
    }
    return false;
}

/**
 * 1. 階層構造付きチェックボックスリストを出力 (所属・イベント用)
 */
function render_frontend_term_tree($taxonomy, $name_attr, $args = [])
{
    $defaults = [
        'open_all'      => false,
        'show_relation' => true,
        'and_or'        => 'OR',
        'parent_sync'   => true
    ];
    $config = array_merge($defaults, $args);

    $terms = get_terms([
        'taxonomy'   => $taxonomy,
        'hide_empty' => false,
        'parent'     => 0,
    ]);

    if (empty($terms) || is_wp_error($terms)) return;

    $norm_params = koto_get_normalized_search_params();
    $relation_val = isset($norm_params[$name_attr . '_relation']) ? $norm_params[$name_attr . '_relation'] : $config['and_or'];
    $selected_vals = isset($norm_params[$name_attr]) && is_array($norm_params[$name_attr]) ? $norm_params[$name_attr] : [];

    echo '<div class="custom-term-selector-ui" data-tax="' . esc_attr($taxonomy) . '">';

    // 絞り込み検索窓
    echo '<input type="text" class="term-tree-search" placeholder="絞り込み検索..." />';

    // AND/OR 切り替えスイッチ (iPhone風トグル関数を呼び出す)
    if ($config['show_relation']) {
        echo render_ios_toggle($name_attr . '_relation', $relation_val, 'OR', 'AND');
    }

    echo '<div class="term-tree-list">';

    // 再帰関数の定義
    $walker = function ($terms, $walker_func) use ($name_attr, $taxonomy, $config, $selected_vals) {
        echo '<ul class="term-children-container">';
        foreach ($terms as $term) {
            $children = get_terms([
                'taxonomy'   => $taxonomy,
                'hide_empty' => false,
                'parent'     => $term->term_id,
            ]);

            $checked = koto_is_search_term_checked($term->slug, $selected_vals) ? 'checked' : '';

            echo '<li class="term-tree-item">';

            $has_children = !empty($children);
            $open_attr = $config['open_all'] ? 'open' : '';

            if ($has_children) {
                echo '<details ' . $open_attr . '>';
                echo '<summary class="term-summary">';
            }

            $checkbox_class = ($has_children && $config['parent_sync']) ? 'class="js-parent-checkbox"' : '';

            echo '<label class="term-label">';
            echo '<input type="checkbox" ' . $checkbox_class . ' name="' . esc_attr($name_attr) . '[]" value="' . esc_attr($term->slug) . '" ' . $checked . '>';
            echo '<span class="term-name">' . esc_html($term->name) . '</span>';
            echo '</label>';

            if ($has_children) {
                echo '</summary>';
                $walker_func($children, $walker_func);
                echo '</details>';
            }

            echo '</li>';
        }
        echo '</ul>';
    };

    $walker($terms, $walker);

    echo '</div>';
    echo '</div>';
}

/**
 * 2. フラットなチェックボックスリストを出力 (属性・種族用)
 * @param string $taxonomy タクソノミー名
 * @param string $name_attr inputのname属性
 * @param bool $icon_only trueの場合、テキストを隠してアイコンのみのCSSクラスを付与
 */
function render_simple_checkbox_list($taxonomy, $name_attr, $icon_only = false, $exclude_slugs = [])
{
    $terms = get_terms([
        'taxonomy' => $taxonomy,
        'hide_empty' => false,
    ]);

    if (empty($terms) || is_wp_error($terms)) return;

    $exclude_slugs = is_array($exclude_slugs) ? $exclude_slugs : [];
    $norm_params = koto_get_normalized_search_params();
    $selected_vals = isset($norm_params[$name_attr]) && is_array($norm_params[$name_attr]) ? $norm_params[$name_attr] : [];

    // アイコンのみモードなら専用クラス、そうでなければ通常クラス
    $container_class = $icon_only ? 'icon-only-list' : 'simple-checkbox-list';
    $label_class     = $icon_only ? 'icon-only-label' : 'simple-term-label';
    $text_class      = $icon_only ? 'term-text-hidden' : 'term-text';

    echo '<div class="' . $container_class . '">';
    foreach ($terms as $term) {
        if (!empty($exclude_slugs) && in_array($term->slug, $exclude_slugs, true)) {
            continue;
        }
        $checked = koto_is_search_term_checked($term->slug, $selected_vals) ? 'checked' : '';

        $icon = '';
        if (function_exists('get_term_icon_html')) {
            $icon = get_term_icon_html($term, 'search-term-icon');
        }

        $display_name = esc_html($term->name);
        if (strpos($icon, '<img') === false) {
            $display_content = $icon;
        } else {
            $display_content = $icon . '<span class="' . $text_class . '">' . $display_name . '</span>';
        }

        echo '<label class="' . $label_class . '">';
        echo '<input type="checkbox" name="' . esc_attr($name_attr) . '[]" value="' . esc_attr($term->slug) . '" ' . $checked . '>';
        echo $display_content;
        echo '</label>';
    }
    echo '</div>';
}

/**
 * 正規化または短縮形式のパラメータ配列から、短縮クエリ文字列（先頭 ? なし）を構築する。
 */
function koto_build_character_search_query_string(array $params)
{
    $maps = koto_get_search_param_mappings();
    $canon = koto_normalize_search_query_params($params);
    $parts = [];

    $encode_list = static function (array $items): string {
        $encoded = [];
        foreach ($items as $item) {
            $dec = trim(koto_search_fully_decode((string) $item));
            if ($dec !== '') {
                $encoded[] = rawurlencode($dec);
            }
        }
        return implode(',', $encoded);
    };

    if (isset($canon['s']) && trim((string) $canon['s']) !== '') {
        $parts[] = 's=' . rawurlencode((string) $canon['s']);
    }

    foreach (['search_char', 'tx_cv', 'include_trait_status_resistance'] as $sc_key) {
        if (!isset($canon[$sc_key])) {
            continue;
        }
        $val = trim((string) $canon[$sc_key]);
        if ($val === '' || (isset($maps['defaults'][$sc_key]) && $val === $maps['defaults'][$sc_key])) {
            continue;
        }
        $short_k = $maps['scalar'][$sc_key];
        $parts[] = rawurlencode($short_k) . '=' . rawurlencode($val);
    }

    foreach ($maps['array'] as $canon_key => $short_key) {
        if (empty($canon[$canon_key]) || !is_array($canon[$canon_key])) {
            continue;
        }
        $vals = array_values(array_filter(array_map('strval', $canon[$canon_key]), static fn($v) => trim($v) !== ''));
        if (empty($vals)) {
            continue;
        }
        if ($canon_key === 'scope_skill') {
            $sorted_cur = $vals;
            $sorted_def = $maps['default_scope_skill'];
            sort($sorted_cur);
            sort($sorted_def);
            if ($sorted_cur === $sorted_def) {
                continue;
            }
        } elseif ($canon_key === 'scope_trait') {
            $sorted_cur = $vals;
            $sorted_def = $maps['default_scope_trait'];
            sort($sorted_cur);
            sort($sorted_def);
            if ($sorted_cur === $sorted_def) {
                continue;
            }
        }
        $joined = $encode_list($vals);
        if ($joined !== '') {
            $parts[] = rawurlencode($short_key) . '=' . $joined;
        }
    }

    foreach ($maps['defaults'] as $toggle_key => $def_val) {
        if ($toggle_key === 'include_trait_status_resistance' || $toggle_key === 'leader_target_relation') {
            continue;
        }
        if (!isset($canon[$toggle_key])) {
            continue;
        }
        $val = trim((string) $canon[$toggle_key]);
        if ($val !== '' && $val !== $def_val) {
            $short_k = $maps['scalar'][$toggle_key];
            $parts[] = rawurlencode($short_k) . '=' . rawurlencode($val);
        }
    }

    // リーダー検索
    $lt_attrs = $canon['leader_target_attr'] ?? [];
    $lt_spes  = $canon['leader_target_species'] ?? [];
    $lt_grps  = $canon['leader_target_group'] ?? [];
    $lt_type  = $canon['leader_target_type'] ?? '';
    if ($lt_type === '') {
        if (!empty($lt_attrs)) {
            $lt_type = 'attribute';
        } elseif (!empty($lt_spes)) {
            $lt_type = 'species';
        } elseif (!empty($lt_grps)) {
            $lt_type = 'affiliation';
        }
    }
    if ($lt_type === 'all') {
        $parts[] = 'l_tgt=all';
    } elseif ($lt_type === 'attribute' && !empty($lt_attrs)) {
        $parts[] = 'l_attr=' . $encode_list($lt_attrs);
    } elseif ($lt_type === 'species' && !empty($lt_spes)) {
        $parts[] = 'l_spe=' . $encode_list($lt_spes);
    } elseif ($lt_type === 'affiliation' && !empty($lt_grps)) {
        $parts[] = 'l_grp=' . $encode_list($lt_grps);
    }

    if (isset($canon['leader_target_relation']) && $canon['leader_target_relation'] !== $maps['defaults']['leader_target_relation']) {
        $parts[] = 'l_rel=' . rawurlencode((string) $canon['leader_target_relation']);
    }
    if (isset($canon['leader_hp_val']) && trim((string) $canon['leader_hp_val']) !== '') {
        $parts[] = 'l_hp=' . rawurlencode(trim((string) $canon['leader_hp_val']));
    }
    if (isset($canon['leader_atk_val']) && trim((string) $canon['leader_atk_val']) !== '') {
        $parts[] = 'l_atk=' . rawurlencode(trim((string) $canon['leader_atk_val']));
    }

    if (!empty($canon['leader_status_type']) && is_array($canon['leader_status_type'])) {
        $st_vals = isset($canon['leader_status_val']) && is_array($canon['leader_status_val']) ? $canon['leader_status_val'] : [];
        $st_pairs = [];
        foreach ($canon['leader_status_type'] as $idx => $st_t) {
            $st_t = trim((string) $st_t);
            if ($st_t === '') {
                continue;
            }
            $st_v = isset($st_vals[$idx]) ? trim((string) $st_vals[$idx]) : '';
            $st_pairs[] = $st_v !== '' ? (rawurlencode($st_t) . ':' . rawurlencode($st_v)) : rawurlencode($st_t);
        }
        if (!empty($st_pairs)) {
            $parts[] = 'l_st=' . implode(',', $st_pairs);
        }
    }

    if (!empty($canon['leader_other_type']) && is_array($canon['leader_other_type'])) {
        $ot_vals = isset($canon['leader_other_val']) && is_array($canon['leader_other_val']) ? $canon['leader_other_val'] : [];
        $ot_pairs = [];
        foreach ($canon['leader_other_type'] as $idx => $ot_t) {
            $ot_t = trim((string) $ot_t);
            if ($ot_t === '') {
                continue;
            }
            $ot_v = isset($ot_vals[$idx]) ? trim((string) $ot_vals[$idx]) : '';
            $ot_pairs[] = $ot_v !== '' ? (rawurlencode($ot_t) . ':' . rawurlencode($ot_v)) : rawurlencode($ot_t);
        }
        if (!empty($ot_pairs)) {
            $parts[] = 'l_oth=' . implode(',', $ot_pairs);
        }
    }

    $cond_indices = [];
    foreach ($canon as $k => $v) {
        if (preg_match('/^leader_cond_(\d+)_type$/', (string) $k, $m) && trim((string) $v) !== '') {
            $cond_indices[] = (int) $m[1];
        }
    }
    sort($cond_indices);
    $out_idx = 0;
    foreach ($cond_indices as $idx) {
        $prefix = "leader_cond_{$idx}_";
        $c_type = trim((string) ($canon["{$prefix}type"] ?? ''));
        if ($c_type === '') {
            continue;
        }
        $parts[] = "lc{$out_idx}=" . rawurlencode($c_type);

        if ($c_type === 'chara_num' || $c_type === 'cooperate') {
            $c_attrs = $canon["{$prefix}attr"] ?? [];
            $c_spes  = $canon["{$prefix}species"] ?? [];
            $c_grps  = $canon["{$prefix}group"] ?? [];
            $c_tgt   = trim((string) ($canon["{$prefix}target"] ?? ''));
            $resolved_tgt = $c_tgt !== ''
                ? $c_tgt
                : (!empty($c_attrs) ? 'attribute' : (!empty($c_spes) ? 'species' : (!empty($c_grps) ? 'affiliation' : '')));

            if ($resolved_tgt === 'attribute') {
                if (!empty($c_attrs)) {
                    $parts[] = "lc{$out_idx}_attr=" . $encode_list($c_attrs);
                } elseif ($c_tgt !== '') {
                    $parts[] = "lc{$out_idx}_tgt=attribute";
                }
            } elseif ($resolved_tgt === 'species') {
                if (!empty($c_spes)) {
                    $parts[] = "lc{$out_idx}_spe=" . $encode_list($c_spes);
                } elseif ($c_tgt !== '') {
                    $parts[] = "lc{$out_idx}_tgt=species";
                }
            } elseif ($resolved_tgt === 'affiliation') {
                if (!empty($c_grps)) {
                    $parts[] = "lc{$out_idx}_grp=" . $encode_list($c_grps);
                } elseif ($c_tgt !== '') {
                    $parts[] = "lc{$out_idx}_tgt=affiliation";
                }
            }
        }

        if (in_array($c_type, ['chara_num', 'moji_count', 'combo', 'wave_count'], true) && isset($canon["{$prefix}val"]) && trim((string) $canon["{$prefix}val"]) !== '') {
            $parts[] = "lc{$out_idx}_v=" . rawurlencode(trim((string) $canon["{$prefix}val"]));
        }
        if (in_array($c_type, ['theme', 'moji_contain'], true) && isset($canon["{$prefix}text"]) && trim((string) $canon["{$prefix}text"]) !== '') {
            $parts[] = "lc{$out_idx}_txt=" . rawurlencode(trim((string) $canon["{$prefix}text"]));
        }
        $out_idx++;
    }

    if (isset($canon['sort_key']) && $canon['sort_key'] !== '' && $canon['sort_key'] !== 'name_ruby') {
        $parts[] = 'sort=' . rawurlencode((string) $canon['sort_key']);
        $order = strtoupper((string) ($canon['sort_order'] ?? 'ASC')) === 'DESC' ? 'DESC' : 'ASC';
        $parts[] = 'order=' . $order;
    }

    return implode('&', $parts);
}

/**
 * キャラクター検索URL（/character/?...）を構築する。
 */
function koto_build_character_search_url($params = [])
{
    $query = is_array($params) ? koto_build_character_search_query_string($params) : '';
    return home_url('/character/') . ($query !== '' ? '?' . $query : '');
}

/**
 * home_url からの相対リクエストパス（例: '/character/', '/'）を取得する。
 */
function koto_get_relative_request_path()
{
    $req_uri = isset($_SERVER['REQUEST_URI']) ? (string) $_SERVER['REQUEST_URI'] : '/';
    $req_path = (string) parse_url($req_uri, PHP_URL_PATH);
    $home_path = rtrim((string) parse_url(home_url('/'), PHP_URL_PATH), '/');
    if ($home_path !== '' && str_starts_with($req_path, $home_path)) {
        $req_path = substr($req_path, strlen($home_path));
    }
    return $req_path === '' ? '/' : $req_path;
}

/**
 * 現在のリクエストがキャラクター一覧・検索ページかどうか判定する。
 */
function koto_is_character_search_page()
{
    if (is_admin() || is_singular()) {
        return false;
    }
    if (is_post_type_archive('character')) {
        return true;
    }
    if (is_search()) {
        $pt = get_query_var('post_type');
        if (is_array($pt)) {
            $pt = reset($pt);
        }
        if (empty($pt) && isset($_GET['post_type']) && is_scalar($_GET['post_type'])) {
            $pt = (string) $_GET['post_type'];
        }
        return $pt === 'character';
    }
    return false;
}

/**
 * キャラクター検索・ソート用のクエリパラメータが付与されているか判定する（noindex 切り替え用）。
 */
function koto_has_active_character_search_query(?array $raw_get = null)
{
    $raw_get = $raw_get ?? wp_unslash($_GET);
    if (empty($raw_get) || !is_array($raw_get)) {
        return false;
    }
    if (koto_build_character_search_query_string($raw_get) !== '') {
        return true;
    }
    $canon = koto_normalize_search_query_params($raw_get);
    return !empty($canon) || array_key_exists('s', $raw_get) || array_key_exists('sort', $raw_get) || array_key_exists('sort_key', $raw_get);
}

/**
 * /character/ アクセス時に species / event / gimmick / rarity / s 等の公開クエリ変数が
 * WP_Query のタクソノミー検索やSQL全文検索へ誤解釈されるのを防ぎ、常に投稿タイプアーカイブとして扱う。
 */
function koto_prepare_character_archive_request($query_vars)
{
    if (is_admin() || !is_array($query_vars)) {
        return $query_vars;
    }
    if (!empty($_GET['koto_ogp']) || !empty($_GET['rest_route']) || !empty($query_vars['feed']) || !empty($query_vars['rest_route'])) {
        return $query_vars;
    }

    $rel_path = koto_get_relative_request_path();
    if ($rel_path === '/character' || $rel_path === '/character/') {
        return ['post_type' => 'character'];
    }

    return $query_vars;
}
add_filter('request', 'koto_prepare_character_archive_request', 5);

/**
 * /character/ のメインクエリを最小限（1件・カウント省略・メタ/タームキャッシュ省略）に軽量化する。
 * ※ 実際のキャラクター一覧描画はクライアントサイドJS（all_characters_search.json）で行う。
 */
function koto_optimize_character_archive_query($query)
{
    if (!is_admin() && $query->is_main_query() && $query->is_post_type_archive('character') && !$query->is_feed()) {
        $query->set('posts_per_page', 1);
        $query->set('no_found_rows', true);
        $query->set('update_post_meta_cache', false);
        $query->set('update_post_term_cache', false);
    }
}
add_action('pre_get_posts', 'koto_optimize_character_archive_query');

/**
 * 旧検索URL（/?post_type=character...）の 301 リダイレクト、およびタクソノミーURLからの 302 リダイレクト。
 * ※ WordPress標準の redirect_canonical (優先度10) より前に実行し、species/gimmick/rarity 等の
 *    タクソノミー経由2段階リダイレクトや %5B%5D の破損を防ぐ。
 */
add_action('template_redirect', 'koto_unified_search_redirect', 5);
function koto_unified_search_redirect()
{
    if (is_admin() || is_feed() || !empty($_GET['koto_ogp']) || !empty($_GET['rest_route'])) {
        return;
    }

    // 1. 旧検索URL（/?post_type=character...）→ /character/?... (301)
    // ※ タクソノミー判定より先に評価し、/?post_type=character&species=god 等も単一301で正規化する
    // ※ 下書きプレビュー（?post_type=character&p=123&preview=true 等）や個別投稿は除外
    $rel_path = koto_get_relative_request_path();
    if (
        $rel_path === '/'
        && isset($_GET['post_type'])
        && is_scalar($_GET['post_type'])
        && $_GET['post_type'] === 'character'
        && !is_singular()
        && !is_preview()
        && empty($_GET['p'])
        && empty($_GET['preview'])
        && empty($_GET['preview_id'])
        && empty($_GET['page_id'])
        && empty($_GET['attachment_id'])
        && empty($_GET['name'])
        && empty($_GET['character'])
    ) {
        wp_safe_redirect(koto_build_character_search_url(wp_unslash($_GET)), 301);
        exit;
    }

    // 2. タクソノミーアーカイブ → /character/?... (302)
    if (is_tax() || is_category() || is_tag()) {
        $term = get_queried_object();

        $taxonomy_map = [
            'affiliation'    => ['canon' => 'tx_group',    'short' => 'group'],
            'attribute'      => ['canon' => 'tx_attr',     'short' => 'attr'],
            'species'        => ['canon' => 'tx_species',  'short' => 'species'],
            'event'          => ['canon' => 'tx_event',    'short' => 'event'],
            'gimmick'        => ['canon' => 'tx_gimmick',  'short' => 'gimmick'],
            'rarity'         => ['canon' => 'tx_rarity',   'short' => 'rarity'],
            'available_moji' => ['canon' => 'search_char', 'short' => 'char'],
            'suitable_quest' => ['canon' => 'tx_quest',    'short' => 'quest'],
        ];

        if (!$term || !isset($term->taxonomy, $term->slug) || !isset($taxonomy_map[$term->taxonomy])) {
            return;
        }

        $url_params = wp_unslash($_GET);
        $target_map = $taxonomy_map[$term->taxonomy];
        unset($url_params[$target_map['short']], $url_params[$target_map['canon']]);
        if ($term->taxonomy === 'available_moji') {
            $url_params[$target_map['canon']] = $term->name;
        } else {
            $url_params[$target_map['canon']] = [$term->slug];
        }

        wp_safe_redirect(koto_build_character_search_url($url_params), 302);
        exit;
    }

    // 3. /character?...（末尾スラッシュなし＋クエリ付き）または /character/page/N/ → 正規URLへ 301
    if (is_post_type_archive('character')) {
        if (($rel_path === '/character' && !empty($_GET)) || (int) get_query_var('paged') > 1) {
            wp_safe_redirect(koto_build_character_search_url(wp_unslash($_GET)), 301);
            exit;
        }
    }
}

/**
 * WordPress標準の redirect_canonical によるカンマ・コロンの再エンコード（%2C / %3A）を防止する。
 */
add_filter('redirect_canonical', 'disable_canonical_redirect_for_koto_search', 10, 2);
function disable_canonical_redirect_for_koto_search($redirect_url, $requested_url)
{
    if (stripos($requested_url, '%5b%5d=') !== false || strpos($requested_url, '[]=') !== false) {
        return false;
    }
    if (koto_is_character_search_page() && !empty($_GET) && koto_get_relative_request_path() === '/character/') {
        return false;
    }
    return $redirect_url;
}

/**
 * /character/ の SEO インデックス制御:
 * - クエリパラメータなし（/character/）: index, follow（全キャラ一覧・検索ハブとしてインデックス許可）
 * - 検索・ソートクエリあり（/character/?attr=...）: noindex, follow（重複・クロールバジェット浪費防止）
 */
add_filter('wp_robots', function ($robots) {
    if (!get_option('blog_public') || !koto_is_character_search_page()) {
        return $robots;
    }
    $robots = is_array($robots) ? $robots : [];
    if (koto_has_active_character_search_query()) {
        unset($robots['index']);
        $robots['noindex'] = true;
        $robots['follow']  = true;
    } else {
        unset($robots['noindex']);
        $robots['follow'] = true;
    }
    return $robots;
}, 20);

add_filter('is_noindex_page', function ($is_noindex) {
    if (!koto_is_character_search_page()) {
        return $is_noindex;
    }
    return koto_has_active_character_search_query();
}, 20);

/**
 * 検索結果からパスワード保護ページを除外する
 *
 * @param string $where SQL WHERE句
 * @param WP_Query $query クエリオブジェクト
 * @return string 変更されたWHERE句
 */
function exclude_password_protected_from_search($where, $query)
{
    global $wpdb;

    if (!is_admin() && ($query->is_search() || $query->is_post_type_archive('character')) && $query->is_main_query()) {
        $where .= " AND {$wpdb->posts}.post_password = '' ";
    }

    return $where;
}
add_filter('posts_where', 'exclude_password_protected_from_search', 10, 2);

/**
 * キャラクター一覧・検索ページのテンプレート振り分け設定
 *
 * @param string $template 読み込まれるテンプレートファイルパス
 * @return string 決定されたテンプレートファイルパス
 */
function koto_custom_search_template($template)
{
    if (koto_is_character_search_page()) {
        $new_template = locate_template(['/lib/character-search/search-character.php']);
        if ($new_template) return $new_template;
    }
    return $template;
}
add_filter('template_include', 'koto_custom_search_template');

/**
 * キャラクター検索フォームのCSSとJSを読み込む
 *
 * @return void
 */
function enqueue_character_search_assets()
{
    $theme_dir = get_stylesheet_directory();
    $theme_uri = get_stylesheet_directory_uri();
    $css_path  = $theme_dir . '/lib/character-search/searchform.css';
    $js_path   = $theme_dir . '/lib/character-search/searchform.js';
    $css_ver   = file_exists($css_path) ? @filemtime($css_path) : false;
    $js_ver    = file_exists($js_path) ? @filemtime($js_path) : false;

    wp_enqueue_style('character-search-style', $theme_uri . '/lib/character-search/searchform.css', array(), $css_ver);
    wp_enqueue_script('character-search-script', $theme_uri . '/lib/character-search/searchform.js', array(), $js_ver, true);
}
add_action('wp_enqueue_scripts', 'enqueue_character_search_assets');

