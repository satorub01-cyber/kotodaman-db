<?php
/**
 * 管理者専用 ACF一括管理ツール ローダー
 *
 * わざ系・とくせい系の重複リピーターに対し、非破壊・和集合マージを前提とした
 * サブフィールド同期／一括追加／一括更新UIを提供します。
 */

if (!defined('ABSPATH')) exit;

if (is_admin() || (defined('WP_CLI') && WP_CLI)) {
    require_once __DIR__ . '/acf-bulk-registry.php';
    require_once __DIR__ . '/acf-bulk-admin.php';
}
