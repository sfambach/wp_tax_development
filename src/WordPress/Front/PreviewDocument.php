<?php declare(strict_types=1);

namespace TaxmodDevelopment\WordPress\Front;

/** The post as it would look, as a document of its own in the theme's styles: never indexed, never cached. */
final class PreviewDocument
{
    public static function send(string $title, string $markup): never
    {
        // No screen here: the admin bar would read it and warn (Earth 29.12.2026: «Attempt to read property base on null»).
        show_admin_bar(false);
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
