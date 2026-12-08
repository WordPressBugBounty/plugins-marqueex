<?php
namespace Wpxero\Marqueex\Utils;

// Exit if accessed directly.
if (!defined('ABSPATH')) {
    exit;
}

/**
 * Small HTML helpers shared by blocks and Elementor widgets.
 *
 * @package marqueex
 */
class Markup {

    /**
     * Take every focusable element in $html out of the tab order.
     *
     * A seamless marquee renders its content twice; the second copy is
     * aria-hidden so screen readers announce each item once. Its links must
     * also be skipped by the keyboard — a focusable element inside
     * aria-hidden is announced as nothing (WCAG 4.1.2). `inert` would do both,
     * but the copy is visible and mouse users must still be able to click it.
     *
     * The attribute string is never rewritten, only prefixed. It holds
     * user text (aria-label, title, alt…) that esc_attr() leaves with spaces
     * and `=` intact, so any regex that edits it can match inside a value,
     * eat a closing quote and turn the next attribute's value into markup
     * (stored XSS). An existing tabindex is left in place: when an attribute
     * is repeated the HTML parser keeps the first one, which is ours.
     *
     * @param string $html Already-escaped markup for the duplicate track.
     * @return string
     */
    public static function unfocusable($html) {
        return (string) preg_replace_callback(
            '/<(a|button|input|select|textarea|iframe|summary)\b([^>]*)>/i',
            static function ($m) {
                return '<' . $m[1] . ' tabindex="-1"' . $m[2] . '>';
            },
            (string) $html
        );
    }

    /**
     * Validate an HTML tag name against an allowlist.
     *
     * Elementor does not enforce a SELECT control's options on save, and
     * block attributes without an enum accept any string, so a stored "tag"
     * can be `img src=x onerror=…`. esc_attr()/esc_html() do not make such a
     * value safe in tag-name position; only an allowlist does. Print the
     * result with tag_escape() as a second guard.
     *
     * @param mixed    $tag     Stored value.
     * @param string[] $allowed Lower-case tag names the control offers.
     * @param string   $default Returned when $tag is not allowed.
     * @return string
     */
    public static function html_tag($tag, array $allowed, $default = 'div') {
        $tag = is_string($tag) ? strtolower(trim($tag)) : '';
        return in_array($tag, $allowed, true) ? $tag : $default;
    }
}
