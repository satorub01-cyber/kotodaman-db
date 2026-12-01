<?php
/**
 * Template Name: 編集協力のご案内 (collaboration-page)
 * Description: コトダマンDB 編集協力者（AI作成下書きのチェック・攻撃/回復倍率調査）募集およびチェッカー登録専用固定ページテンプレート
 */

if (!defined('ABSPATH')) {
    exit;
}

if (!function_exists('koto_mcp_render_collaboration_portal')) {
    $mcp_collab_path = get_stylesheet_directory() . '/lib/mcp/portal/mcp-collaboration-page.php';
    if (file_exists($mcp_collab_path)) {
        require_once $mcp_collab_path;
    }
}

if (function_exists('koto_mcp_collab_enqueue_assets')) {
    koto_mcp_collab_enqueue_assets();
}

get_header();

if (function_exists('cocoon_template_part') && function_exists('is_page_breadcrumbs_position_main_top') && is_page_breadcrumbs_position_main_top()) {
    cocoon_template_part('tmp/breadcrumbs-page');
}
?>

<div class="koto-collab-page-shell">
    <?php if (have_posts()) : ?>
        <?php while (have_posts()) : the_post(); ?>
            <?php
            $page_title = trim((string) get_the_title());
            if (function_exists('koto_mcp_render_collaboration_portal')) :
            ?>
                <article id="post-<?php the_ID(); ?>" <?php post_class('article koto-collab-article'); ?>>
                    <?php
                    echo koto_mcp_render_collaboration_portal([
                        'is_template' => true,
                        'page_title'  => $page_title !== '' ? $page_title : 'コトダマンDB 編集協力のご案内',
                    ]);
                    ?>
                </article>
            <?php endif; ?>
        <?php endwhile; ?>
    <?php endif; ?>
</div>

<?php
if (function_exists('cocoon_template_part') && function_exists('is_page_breadcrumbs_position_main_bottom') && is_page_breadcrumbs_position_main_bottom()) {
    cocoon_template_part('tmp/breadcrumbs-page');
}

if (function_exists('cocoon_template_part')) {
    cocoon_template_part('tmp/main-scroll');
}

get_footer();
