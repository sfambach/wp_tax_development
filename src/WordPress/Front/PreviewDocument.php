<?php declare(strict_types=1);

namespace TaxmodDevelopment\WordPress\Front;

/** The post as it would look, as a document of its own in the theme's styles: never indexed, never cached. */
final class PreviewDocument
{
    public static function send(string $title, string $markup): never
    {
        // admin-post runs under WP_ADMIN without a screen: the admin bar, already set up on admin_init, would read the screen on
        // wp_footer and warn eight times (Earth 29.12.2026: «Attempt to read property base on null»); show_admin_bar() comes too late.
        show_admin_bar(false);
        remove_action('wp_footer', 'wp_admin_bar_render', 1000);
        remove_action('wp_body_open', 'wp_admin_bar_render', 0);
        remove_action('wp_head', 'wp_admin_bar_header');
        remove_action('wp_head', '_admin_bar_bump_cb');
        // The emoji styles are printed the deprecated way in this context; the document needs no emoji script.
        remove_action('wp_head', 'print_emoji_detection_script', 7);
        remove_action('wp_print_styles', 'print_emoji_styles');
        remove_action('admin_print_styles', 'print_emoji_styles');
        nocache_headers();
        header('X-Robots-Tag: noindex, nofollow');
        echo '<!DOCTYPE html><html ' . get_language_attributes() . '><head><meta charset="' . esc_attr(get_bloginfo('charset')) . '"><meta name="robots" content="noindex,nofollow"><title>'
            . esc_html($title) . '</title>';
        wp_head();
        // The blocks are rendered by WordPress itself (do_blocks escapes as the post would).
        echo '</head><body class="single"><main class="wp-site-blocks"><article class="entry-content"><h1>' . esc_html($title) . '</h1>' . do_blocks($markup) . '</article></main>';
        wp_footer();
        echo '</body></html>';
        exit;
    }
}
