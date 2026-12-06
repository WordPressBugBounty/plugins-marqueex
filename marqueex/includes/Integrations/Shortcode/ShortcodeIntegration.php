<?php

namespace Wpxero\Marqueex\Integrations\Shortcode;

use Wpxero\Marqueex\Traits\Singleton;
use Wpxero\Marqueex\Core\Settings;
use Wpxero\Marqueex\Core\BlockRender;

if (!defined('ABSPATH')) {
    exit;
}

/**
 * Shortcode Integration Class
 */
class ShortcodeIntegration {
    use Singleton;

    /**
     * Constructor
     */
    private function __construct() {
        add_action('init', [$this, 'init']);
    }

    /**
     * Initialize Shortcode integration
     */
    public function init() {
        // Check if integration is enabled
        $shortcode_enabled = Settings::get('builder_support.shortcode.enabled', true);

        if (!$shortcode_enabled) {
            return;
        }

        // Register shortcodes
        add_shortcode('marqueex_slider', [$this, 'render_slider_shortcode']);
        add_shortcode('marqueex_ticker', [$this, 'render_ticker_shortcode']);
        add_shortcode('marqueex_infinite', [$this, 'render_infinite_shortcode']);

        // Add shortcode documentation
        add_action('admin_footer', [$this, 'add_shortcode_documentation']);
    }

    /**
     * [marqueex_slider] — a Text Marquee.
     *
     * The shortcodes used to print bare legacy markup that no stylesheet or
     * script targets, so they rendered as static text. Each one now renders the
     * matching block, which brings its own styles, view script, reduced-motion
     * handling and accessible duplicate track.
     *
     * @param array|string $atts
     * @param string|null  $content
     * @return string
     */
    public function render_slider_shortcode($atts, $content = null) {
        $atts = shortcode_atts([
            'speed'          => '30',
            'direction'      => 'left',
            'pause_on_hover' => 'true',
            'gap'            => '',
            'class'          => '',
            'id'             => '',
        ], $atts, 'marqueex_slider');

        return $this->render_as_block('marqueex/text-marquee', 'text_marquee', $atts, $content);
    }

    /**
     * [marqueex_ticker] — a News Ticker with a label.
     *
     * @param array|string $atts
     * @param string|null  $content
     * @return string
     */
    public function render_ticker_shortcode($atts, $content = null) {
        $atts = shortcode_atts([
            'speed'          => '30',
            'direction'      => 'left',
            'pause_on_hover' => 'true',
            'label'          => 'BREAKING',
            'show_label'     => 'true',
            'gap'            => '',
            'class'          => '',
            'id'             => '',
        ], $atts, 'marqueex_ticker');

        return $this->render_as_block('marqueex/news-ticker', 'news_ticker', $atts, $content);
    }

    /**
     * [marqueex_infinite] — a continuous strip of items with a configurable gap.
     *
     * Rendered as a Text Marquee: the Infinite Slider block is built from inner
     * blocks, which a shortcode's text content cannot express.
     *
     * @param array|string $atts
     * @param string|null  $content
     * @return string
     */
    public function render_infinite_shortcode($atts, $content = null) {
        $atts = shortcode_atts([
            'speed'          => '30',
            'direction'      => 'left',
            'pause_on_hover' => 'true',
            'gap'            => '20',
            'class'          => '',
            'id'             => '',
        ], $atts, 'marqueex_infinite');

        return $this->render_as_block('marqueex/text-marquee', 'infinite_slider', $atts, $content);
    }

    /**
     * Render a shortcode through a registered MarqueeX block.
     *
     * @param string      $block_name Block to render.
     * @param string      $element    Key under builder_support.shortcode.elements.
     * @param array       $atts       Normalised shortcode attributes.
     * @param string|null $content    Enclosed content; items are separated by "|".
     * @return string
     */
    private function render_as_block($block_name, $element, array $atts, $content) {
        if (!Settings::get('builder_support.shortcode.elements.' . $element, true)) {
            return '';
        }

        $items = $this->parse_items((string) $content);
        if (empty($items)) {
            return '';
        }

        // The block may be switched off for the block editor; BlockRender
        // registers it on demand. Plain text only if it is not built at all.
        if (!BlockRender::ensure_registered($block_name)) {
            return $this->wrap($atts, '<div class="marqueex-shortcode-fallback">' . esc_html(implode(' · ', wp_list_pluck($items, 'text'))) . '</div>');
        }

        $direction = strtolower((string) $atts['direction']);
        $options   = [
            'speed'        => max(10, min(100, absint($atts['speed']))),
            'reverse'      => in_array($direction, ['right', 'down'], true),
            'pauseOnHover' => $this->truthy($atts['pause_on_hover']),
        ];

        if ('' !== $atts['gap']) {
            // The shortcode takes pixels; the blocks space items in rem.
            $options['itemSpacing'] = round(max(0, (float) $atts['gap']) / 16, 3);
        }

        $attrs = [
            'contentType' => 'custom',
            'items'       => $items,
            'options'     => $options,
        ];

        if ('marqueex/text-marquee' === $block_name) {
            $attrs['options']['vertical'] = in_array($direction, ['up', 'down'], true);
        }

        if ('marqueex/news-ticker' === $block_name) {
            $show = $this->truthy($atts['show_label']);
            $attrs['label'] = [
                'show' => $show,
                'text' => sanitize_text_field($atts['label']),
                'tag'  => 'span',
            ];
        }

        return $this->wrap($atts, BlockRender::render($block_name, $attrs));
    }

    /**
     * Split enclosed content into marquee items.
     *
     * Items are separated by "|". An item that is a single link keeps its URL.
     *
     * @param string $content
     * @return array<int, array{text: string, url: string, isExternal: bool, nofollow: bool}>
     */
    private function parse_items($content) {
        $content = do_shortcode($content);
        $items   = [];

        foreach (explode('|', $content) as $piece) {
            $url = '';
            if (preg_match('/<a\s[^>]*href=(["\'])(.*?)\1/i', $piece, $match)) {
                $url = esc_url_raw($match[2]);
            }

            $text = trim(preg_replace('/\s+/u', ' ', wp_strip_all_tags($piece)));
            if ('' === $text) {
                continue;
            }

            $items[] = [
                'text'       => $text,
                'url'        => $url,
                'isExternal' => false,
                'nofollow'   => false,
            ];
        }

        return $items;
    }

    /**
     * Keep the shortcode's own class/id attributes on a wrapper.
     *
     * @param array  $atts
     * @param string $html
     * @return string
     */
    private function wrap(array $atts, $html) {
        if ('' === $atts['class'] && '' === $atts['id']) {
            return $html;
        }

        $classes = array_filter(array_map('sanitize_html_class', preg_split('/\s+/', (string) $atts['class'])));

        return sprintf(
            '<div%s%s>%s</div>',
            '' !== $atts['id'] ? ' id="' . esc_attr($atts['id']) . '"' : '',
            $classes ? ' class="' . esc_attr(implode(' ', $classes)) . '"' : '',
            $html
        );
    }

    /**
     * @param mixed $value Shortcode attribute value.
     * @return bool
     */
    private function truthy($value) {
        return in_array(strtolower(trim((string) $value)), ['1', 'true', 'yes', 'on'], true);
    }

    /**
     * Add shortcode documentation to admin
     */
    public function add_shortcode_documentation() {
        $screen = get_current_screen();

        // Only show on post edit screens
        if (!$screen || !in_array($screen->base, ['post', 'post-new'])) {
            return;
        }

        // The help opens in a jQuery UI dialog; WordPress doesn't load it by default.
        // Footer scripts and late styles have not printed yet at admin_footer.
        wp_enqueue_script('jquery-ui-dialog');
        wp_enqueue_style('wp-jquery-ui-dialog');

?>
        <div id="marqueex-shortcode-help" style="display: none;">
            <div class="marqueex-shortcode-docs">
                <h3><?php esc_html_e('MarqueeX Shortcodes', 'marqueex'); ?></h3>

                <h4><?php esc_html_e('Marquee Slider', 'marqueex'); ?></h4>
                <code>[marqueex_slider speed="30" direction="left" pause_on_hover="true"]Your content here[/marqueex_slider]</code>

                <h4><?php esc_html_e('News Ticker', 'marqueex'); ?></h4>
                <code>[marqueex_ticker speed="30" direction="left" label="BREAKING" show_label="true"]Your news content here[/marqueex_ticker]</code>

                <h4><?php esc_html_e('Infinite Slider', 'marqueex'); ?></h4>
                <code>[marqueex_infinite speed="30" direction="left" gap="20"]Your slider content here[/marqueex_infinite]</code>

                <p><strong><?php esc_html_e('Parameters:', 'marqueex'); ?></strong></p>
                <ul>
                    <li><strong>speed:</strong> <?php esc_html_e('Animation speed (10-100)', 'marqueex'); ?></li>
                    <li><strong>direction:</strong> <?php esc_html_e('left or right (up and down for marqueex_slider)', 'marqueex'); ?></li>
                    <li><strong>pause_on_hover:</strong> <?php esc_html_e('true or false', 'marqueex'); ?></li>
                    <li><strong>label:</strong> <?php esc_html_e('Label text for ticker (default: BREAKING)', 'marqueex'); ?></li>
                    <li><strong>show_label:</strong> <?php esc_html_e('Show/hide label (true or false)', 'marqueex'); ?></li>
                    <li><strong>gap:</strong> <?php esc_html_e('Gap between items in pixels', 'marqueex'); ?></li>
                    <li><strong>|</strong> <?php esc_html_e('Separate items in the content with a vertical bar. A link around an item is kept.', 'marqueex'); ?></li>
                    <li><strong>class:</strong> <?php esc_html_e('Additional CSS classes', 'marqueex'); ?></li>
                    <li><strong>id:</strong> <?php esc_html_e('Custom ID attribute', 'marqueex'); ?></li>
                </ul>
            </div>
        </div>

        <script>
            jQuery(document).ready(function($) {
                // Add shortcode button to toolbar
                if ($('#ed_toolbar').length) {
                    $('#ed_toolbar').append('<input type="button" id="marqueex_shortcodes" class="ed_button" value="MarqueeX" title="Insert MarqueeX Shortcodes" />');

                    $('#marqueex_shortcodes').click(function() {
                        $('#marqueex-shortcode-help').dialog({
                            title: 'MarqueeX Shortcodes',
                            width: 600,
                            height: 500,
                            modal: true
                        });
                    });
                }
            });
        </script>
<?php
    }

    /**
     * Get shortcode examples
     */
    public function get_shortcode_examples() {
        return [
            'slider' => [
                'shortcode' => '[marqueex_slider speed="30" direction="left"]Your marquee content here[/marqueex_slider]',
                'description' => __('Basic marquee slider with customizable speed and direction.', 'marqueex'),
            ],
            'ticker' => [
                'shortcode' => '[marqueex_ticker label="BREAKING" show_label="true"]Breaking news content here[/marqueex_ticker]',
                'description' => __('News ticker with optional label and customizable settings.', 'marqueex'),
            ],
            'infinite' => [
                'shortcode' => '[marqueex_infinite gap="20" pause_on_hover="true"]Slider item 1 | Slider item 2 | Slider item 3[/marqueex_infinite]',
                'description' => __('Infinite slider with configurable gap and hover pause.', 'marqueex'),
            ],
        ];
    }

    /**
     * Get integration status
     */
    public function get_status() {
        return [
            'active' => true,
            'shortcodes_registered' => true,
            'shortcodes' => [
                'marqueex_slider' => shortcode_exists('marqueex_slider'),
                'marqueex_ticker' => shortcode_exists('marqueex_ticker'),
                'marqueex_infinite' => shortcode_exists('marqueex_infinite'),
            ],
        ];
    }
}
