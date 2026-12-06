<?php

namespace Wpxero\Marqueex\Core;

if (!defined('ABSPATH')) {
    exit;
}

/**
 * Render a MarqueeX block from PHP, outside post content.
 *
 * Used by the shortcodes and the Campaign Bar, so they share the blocks'
 * markup, stylesheets, view scripts, reduced-motion handling and accessible
 * duplicate track instead of keeping copies of their own.
 */
class BlockRender {

    /**
     * Render a block from plain attributes.
     *
     * @param string $block_name e.g. 'marqueex/news-ticker'.
     * @param array  $attrs      Block attributes.
     * @return string Markup, or '' when the block is not available.
     */
    public static function render($block_name, array $attrs) {
        if (!self::ensure_registered($block_name)) {
            return '';
        }

        return (string) render_block([
            'blockName'    => $block_name,
            'attrs'        => $attrs,
            'innerBlocks'  => [],
            'innerHTML'    => '',
            'innerContent' => [],
        ]);
    }

    /**
     * Make sure a MarqueeX block type is registered before rendering it.
     *
     * GutenbergIntegration registers only the blocks switched on for the
     * block editor. A block switched off there (or the whole integration) is
     * still needed by the shortcodes and the Campaign Bar, so it is
     * registered here, on demand — but never on admin screens, where
     * registering it would put a block the user switched off back into the
     * editor's inserter.
     *
     * @param string $block_name
     * @return bool Whether the block can be rendered.
     */
    public static function ensure_registered($block_name) {
        $registry = \WP_Block_Type_Registry::get_instance();
        if ($registry->is_registered($block_name)) {
            return true;
        }

        if (strpos($block_name, 'marqueex/') !== 0 || (is_admin() && !wp_doing_ajax())) {
            return false;
        }

        $dir = MARQUEEX_DIR_PATH . 'dist/' . sanitize_key(substr($block_name, strlen('marqueex/')));
        if (!is_file($dir . '/block.json')) {
            return false;
        }

        return (bool) register_block_type($dir);
    }

    /**
     * Stylesheet handles of a registered block.
     *
     * @param string $block_name
     * @return string[]
     */
    public static function style_handles($block_name) {
        $type = \WP_Block_Type_Registry::get_instance()->get_registered($block_name);
        if (!$type) {
            return [];
        }

        // style_handles arrived in WordPress 6.1; 6.0 has a single `style`.
        $handles = isset($type->style_handles) ? $type->style_handles : ($type->style ?? []);

        return array_values(array_filter((array) $handles, 'is_string'));
    }
}
