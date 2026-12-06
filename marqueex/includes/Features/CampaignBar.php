<?php

namespace Wpxero\Marqueex\Features;

use Wpxero\Marqueex\Core\BlockRender;
use Wpxero\Marqueex\Core\Settings;
use Wpxero\Marqueex\Traits\Singleton;

if (!defined('ABSPATH')) {
    exit;
}

/**
 * Campaign Bar: a scrolling announcement bar at the top of every page.
 *
 * Set up on MarqueeX → Campaign Bar (`bar` in the settings). It renders
 * through the News Ticker block, so it shares that block's markup, styles,
 * reduced-motion handling and accessible duplicate track.
 *
 * MarqueeX Pro adds scheduling, a live countdown, targeting and a close
 * button through these hooks; the free plugin implements none of them:
 *
 *  - filter `marqueex/bar/should_render` (bool $render, array $bar)
 *  - filter `marqueex/bar/attributes`    (array $attributes, array $bar) on the <aside>
 *  - filter `marqueex/bar/html`          (string $html, array $bar)
 *  - action `marqueex/bar/after_track`   (array $bar) prints inside the bar, after the marquee
 *  - action `marqueex/bar/enqueue`       (array $bar) the bar renders on this request
 *  - filter `marqueex/settings/bar_campaign` in Core\Settings (stores `bar.campaign`)
 */
class CampaignBar {
    use Singleton;

    /** Block the bar renders through. */
    const BLOCK = 'marqueex/news-ticker';

    /** Id of the bar element. */
    const ID = 'marqueex-bar';

    /** Inline-only style handle carrying the bar's CSS. */
    const STYLE_HANDLE = 'marqueex-bar';

    /**
     * Pixels a second per step of the bar's Speed (10–100): Medium (30) is
     * 60 px/s, easy to read and one pixel a frame on a 60 Hz screen. The
     * News Ticker block moves 5 px/s per step, so the bar passes it a
     * fraction (block_speed()). The admin preview (BarStrip) uses this rate.
     */
    const PX_PER_STEP = 2;

    /**
     * The bar's own rules. Colours and sizes come in as custom properties
     * (css()). Sticky sits below the admin bar, which scrolls away on phones.
     *
     * Announcements fade out at the label and at whatever Pro prints after
     * the marquee (countdown, close button). The fades are masks on the
     * scrolling area, not overlays in the background colour, so they work on
     * a gradient too. --mqx-bar-dir points from the label's side to the
     * other: 90deg, or 270deg on right-to-left sites.
     *
     * A keyboard user who tabs to a link stops the bar, so the link stays
     * where they can read it (the block's script brings it into view first).
     * `overflow:clip` keeps the browser from scrolling the marquee to the
     * link, which would shift the loop for good.
     *
     * Right to left, the block's stylesheet lays the marquee out left to right
     * (row-reverse) while moving it right, which opens a growing gap. The bar
     * keeps the natural right-to-left order: label on the right, the copy
     * of the track to the left of it.
     */
    const BASE_CSS = '#marqueex-bar{position:relative;z-index:9990;display:flex;align-items:stretch;box-sizing:border-box;width:100%;min-height:var(--mqx-bar-height);margin:0;padding:0;background:var(--mqx-bar-fill,var(--mqx-bar-bg));color:var(--mqx-bar-color);font-size:var(--mqx-bar-size);line-height:1.35}'
        . '#marqueex-bar.is-sticky{position:sticky;top:var(--wp-admin--admin-bar--height,0px)}'
        . '@media screen and (max-width:600px){#marqueex-bar.is-sticky{top:0}}'
        . '#marqueex-bar .marqueex-bar__marquee{display:flex;flex:1 1 auto;min-width:0}'
        . '#marqueex-bar .marqueex-marquee-block{flex:1 1 auto;min-width:0;min-height:var(--mqx-bar-height);margin:0;overflow:hidden;overflow:clip;border-radius:0;background:none;box-shadow:none;color:inherit;font-size:inherit;line-height:inherit}'
        . '[dir="rtl"] #marqueex-bar{--mqx-bar-dir:270deg}'
        . '[dir="rtl"] #marqueex-bar .marqueex-marquee-block,[dir="rtl"] #marqueex-bar .marqueex-marquee-track-wrapper,[dir="rtl"] #marqueex-bar .marqueex-marquee-track{flex-direction:row}'
        // The block's focus ring is a fixed blue; on the bar's own colours the text colour always shows.
        . '#marqueex-bar .marqueex-marquee-block:focus-within{outline:none;box-shadow:none}'
        . '#marqueex-bar .marqueex-title-link:focus{outline:none}'
        . '#marqueex-bar .marqueex-title-link:focus-visible{outline:2px solid currentColor;outline-offset:3px;border-radius:2px}'
        . '#marqueex-bar .marqueex-marquee-block:focus-within .marqueex-marquee-track{animation-play-state:paused}'
        // Full height: a mask also clips what is painted outside its box, focus rings included.
        . '#marqueex-bar .marqueex-marquee-track-wrapper{flex:1 1 0;align-self:stretch;min-width:0;max-height:none}'
        . '#marqueex-bar .has-label .marqueex-marquee-track-wrapper{-webkit-mask-image:linear-gradient(var(--mqx-bar-dir,90deg),transparent,#000 20px);mask-image:linear-gradient(var(--mqx-bar-dir,90deg),transparent,#000 20px)}'
        . '#marqueex-bar .marqueex-bar__marquee:not(:last-child) .marqueex-marquee-track-wrapper{-webkit-mask-image:linear-gradient(var(--mqx-bar-dir,90deg),#000 calc(100% - 20px),transparent);mask-image:linear-gradient(var(--mqx-bar-dir,90deg),#000 calc(100% - 20px),transparent)}'
        . '#marqueex-bar .marqueex-bar__marquee:not(:last-child) .has-label .marqueex-marquee-track-wrapper{-webkit-mask-image:linear-gradient(var(--mqx-bar-dir,90deg),transparent,#000 20px,#000 calc(100% - 20px),transparent);mask-image:linear-gradient(var(--mqx-bar-dir,90deg),transparent,#000 20px,#000 calc(100% - 20px),transparent)}'
        // The Elementor widgets' common.css styles these class names without
        // scoping (label padding and radius, link size); reset what it sets.
        . '#marqueex-bar .marqueex-ticker-label{width:auto;height:auto;margin:0;padding:0 14px;border:0;border-radius:0;overflow:visible;transform:none;box-shadow:none;background:var(--mqx-bar-accent);color:var(--mqx-bar-accent-text)}'
        . '#marqueex-bar .marqueex-ticker-label::before,#marqueex-bar .marqueex-ticker-label::after{content:none}'
        . '@media screen and (max-width:600px){#marqueex-bar .marqueex-ticker-label{padding:0 10px}}'
        . '#marqueex-bar .marqueex-title-link,#marqueex-bar .marqueex-title-link:hover,#marqueex-bar .marqueex-title-link:focus{color:inherit;font-size:inherit;font-weight:inherit;line-height:inherit;transform:none}'
        . '#marqueex-bar .marqueex-title-link{text-decoration:underline;text-decoration-thickness:1px;text-underline-offset:3px}'
        . '#marqueex-bar .marqueex-title-link:hover{text-decoration-thickness:2px}'
        . '#marqueex-bar .marqueex-separator{color:inherit;opacity:.55}'
        . '#marqueex-bar .marqueex-bar__plain{align-self:center;margin:0;padding:0 16px}';

    /** @var bool|null */
    private $will_render = null;

    /** @var bool */
    private $printed = false;

    /** @var bool */
    private $body_opened = false;

    private function __construct() {
        // After GutenbergIntegration::skip_unused_block_styles() (100), which
        // drops the styles of blocks the page content does not use.
        add_action('wp_enqueue_scripts', [$this, 'enqueue'], 110);
        add_action('wp_body_open', [$this, 'print_at_body_open'], 5);
        // For themes that never call wp_body_open().
        add_action('wp_footer', [$this, 'print_in_footer'], 5);
    }

    /**
     * Stored bar settings.
     *
     * @return array
     */
    public static function settings() {
        $bar = Settings::get('bar', []);

        return is_array($bar) ? $bar : [];
    }

    /**
     * Items with text, in the shape the News Ticker block takes.
     *
     * @param array $bar
     * @return array[]
     */
    public static function items(array $bar) {
        $items = [];
        foreach ((isset($bar['items']) && is_array($bar['items'])) ? $bar['items'] : [] as $item) {
            if (!is_array($item) || '' === trim((string) ($item['text'] ?? ''))) {
                continue;
            }
            $items[] = [
                'text'       => (string) $item['text'],
                'url'        => (string) ($item['url'] ?? ''),
                'isExternal' => !empty($item['isExternal']),
                'nofollow'   => !empty($item['nofollow']),
            ];
        }

        return $items;
    }

    /**
     * Whether the bar shows on this request. Decided once, at
     * wp_enqueue_scripts, when conditional tags work.
     *
     * @return bool
     */
    public function will_render() {
        if (null !== $this->will_render) {
            return $this->will_render;
        }

        $bar    = self::settings();
        $render = !empty($bar['enabled'])
            && self::items($bar)
            && !is_admin()
            && !is_feed()
            && !is_embed();

        if ($render) {
            /**
             * Filter whether the Campaign Bar renders on this request.
             *
             * @param bool  $render
             * @param array $bar    Bar settings.
             */
            $render = (bool) apply_filters('marqueex/bar/should_render', true, $bar);
        }

        $this->will_render = $render;

        return $render;
    }

    /**
     * Put the bar's styles in <head>. Left to the block, they would print
     * late — the bar renders after wp_head — and the bar would flash
     * unstyled.
     */
    public function enqueue() {
        if (!$this->will_render()) {
            return;
        }

        $bar = self::settings();

        if (BlockRender::ensure_registered(self::BLOCK)) {
            foreach (BlockRender::style_handles(self::BLOCK) as $handle) {
                wp_enqueue_style($handle);
            }
        }

        wp_register_style(self::STYLE_HANDLE, false, [], MARQUEEX_VERSION);
        wp_enqueue_style(self::STYLE_HANDLE);
        wp_add_inline_style(self::STYLE_HANDLE, $this->css($bar));

        /**
         * The Campaign Bar renders on this request.
         *
         * @param array $bar Bar settings.
         */
        do_action('marqueex/bar/enqueue', $bar);
    }

    /**
     * Print the bar as the first thing in <body>.
     */
    public function print_at_body_open() {
        $this->body_opened = true;
        $this->output();
    }

    /**
     * Themes without wp_body_open(): print in the footer and move the bar to
     * the top of <body>.
     */
    public function print_in_footer() {
        if ($this->body_opened || $this->printed) {
            return;
        }

        if ($this->output()) {
            wp_print_inline_script_tag('(function(){var b=document.getElementById("' . self::ID . '");if(b&&document.body){document.body.insertBefore(b,document.body.firstChild);}}());');
        }
    }

    /**
     * @return bool Whether the bar was printed.
     */
    private function output() {
        if ($this->printed || !$this->will_render()) {
            return false;
        }
        $this->printed = true;

        echo $this->html(self::settings()); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Built from escaped parts and the News Ticker block's own escaped render.

        return true;
    }

    /**
     * The bar's markup.
     *
     * @param array $bar
     * @return string
     */
    public function html(array $bar) {
        $items   = self::items($bar);
        $marquee = BlockRender::render(self::BLOCK, $this->block_attributes($bar, $items));

        if ('' === $marquee) {
            $marquee = '<p class="marqueex-bar__plain">' . esc_html(implode(' · ', wp_list_pluck($items, 'text'))) . '</p>';
        } else {
            // The <aside> is the landmark; drop the block's own region role
            // and "News Ticker" label so it is not announced twice.
            $marquee = preg_replace_callback(
                '/^\s*<div\b[^>]*>/',
                static function ($tag) {
                    return preg_replace('/\s(?:role="region"|aria-label="[^"]*")/', '', $tag[0]);
                },
                $marquee,
                1
            );
        }

        $attributes = [
            'id'         => self::ID,
            'class'      => 'marqueex-bar' . (!empty($bar['sticky']) ? ' is-sticky' : ''),
            'aria-label' => __('Announcement', 'marqueex'),
        ];

        /**
         * Filter the attributes of the Campaign Bar's <aside>.
         *
         * @param array $attributes Name => value. True prints a bare attribute; false or null skips it.
         * @param array $bar        Bar settings.
         */
        $attributes = (array) apply_filters('marqueex/bar/attributes', $attributes, $bar);

        ob_start();
        /**
         * Print inside the Campaign Bar, after the marquee.
         *
         * @param array $bar Bar settings.
         */
        do_action('marqueex/bar/after_track', $bar);
        $after = (string) ob_get_clean();

        $html = '<aside' . self::attributes_html($attributes) . '><div class="marqueex-bar__marquee">' . $marquee . '</div>' . $after . '</aside>';

        /**
         * Filter the Campaign Bar's markup.
         *
         * @param string $html
         * @param array  $bar  Bar settings.
         */
        return (string) apply_filters('marqueex/bar/html', $html, $bar);
    }

    /**
     * News Ticker attributes for the bar.
     *
     * @param array   $bar
     * @param array[] $items
     * @return array
     */
    private function block_attributes(array $bar, array $items) {
        $defaults = Settings::default_bar();
        $options  = (isset($bar['options']) && is_array($bar['options'])) ? $bar['options'] : [];
        $label    = (isset($bar['label']) && is_array($bar['label'])) ? $bar['label'] : [];
        $text     = trim((string) ($label['text'] ?? ''));

        return [
            'contentType' => 'custom',
            'items'       => $items,
            'options'     => [
                'speed'        => self::block_speed($options['speed'] ?? $defaults['options']['speed']),
                'reverse'      => !empty($options['reverse']),
                'pauseOnHover' => !empty($options['pauseOnHover']),
                'itemSpacing'  => (float) ($options['itemSpacing'] ?? $defaults['options']['itemSpacing']),
            ],
            'label'       => [
                'show' => !empty($label['show']) && '' !== $text,
                'text' => $text,
                'tag'  => 'span',
            ],
            'separator'   => [
                'type' => 'text',
                'text' => (string) ($bar['separator'] ?? $defaults['separator']),
            ],
        ];
    }

    /**
     * The News Ticker speed that moves the bar at PX_PER_STEP.
     *
     * @param mixed $speed The bar's Speed setting, 10–100.
     * @return float
     */
    public static function block_speed($speed) {
        $speed = max(10, min(100, (int) $speed));

        return round($speed * self::PX_PER_STEP / 5, 2);
    }

    /**
     * Inline CSS: the bar's colours and sizes, then its rules.
     *
     * --mqx-bar-bg is the background colour, or where a gradient starts (the
     * label's side); --mqx-bar-bg-end is the colour at the other end, under
     * MarqueeX Pro's countdown and close button. --mqx-bar-fill is set only
     * for a gradient.
     *
     * @param array $bar
     * @return string
     */
    private function css(array $bar) {
        $defaults   = Settings::default_bar()['style'];
        $style      = (isset($bar['style']) && is_array($bar['style'])) ? $bar['style'] : [];
        $background = Settings::sanitize_color($style['background'] ?? '', $defaults['background']);
        $accent     = Settings::sanitize_color($style['accent'] ?? '', $defaults['accent']);
        $end        = self::gradient_end($style);

        return sprintf(
            '#%1$s{--mqx-bar-bg:%2$s;--mqx-bar-bg-end:%3$s;%4$s--mqx-bar-color:%5$s;--mqx-bar-accent:%6$s;--mqx-bar-accent-text:%7$s;--mqx-bar-size:%8$dpx;--mqx-bar-height:%9$dpx}',
            self::ID,
            $background,
            '' !== $end ? $end : $background,
            '' !== $end ? '--mqx-bar-fill:linear-gradient(var(--mqx-bar-dir,90deg),' . $background . ',' . $end . ');' : '',
            Settings::sanitize_color($style['color'] ?? '', $defaults['color']),
            $accent,
            self::readable_on($accent),
            max(10, min(32, (int) ($style['fontSize'] ?? $defaults['fontSize']))),
            max(24, min(120, (int) ($style['height'] ?? $defaults['height'])))
        ) . self::BASE_CSS;
    }

    /**
     * Where the background gradient ends, or '' for a plain background.
     *
     * @param array $style The bar's `style` settings.
     * @return string Sanitized hex colour, or ''.
     */
    public static function gradient_end(array $style) {
        return empty($style['gradient']) ? '' : Settings::sanitize_color($style['gradientTo'] ?? '', '');
    }

    /**
     * Dark or white text, whichever reads better on a background colour.
     *
     * @param string $hex Sanitized hex colour.
     * @return string
     */
    public static function readable_on($hex) {
        $hex = ltrim($hex, '#');
        if (strlen($hex) <= 4) {
            $hex = $hex[0] . $hex[0] . $hex[1] . $hex[1] . $hex[2] . $hex[2];
        }

        $channel = static function ($value) {
            $value = hexdec($value) / 255;

            return $value <= 0.03928 ? $value / 12.92 : pow(($value + 0.055) / 1.055, 2.4);
        };

        $luminance = 0.2126 * $channel(substr($hex, 0, 2))
            + 0.7152 * $channel(substr($hex, 2, 2))
            + 0.0722 * $channel(substr($hex, 4, 2));

        // Where the contrast with black and with white is equal.
        return $luminance > 0.179 ? '#0f172a' : '#ffffff';
    }

    /**
     * @param array $attributes
     * @return string
     */
    private static function attributes_html(array $attributes) {
        $html = '';
        foreach ($attributes as $name => $value) {
            $name = preg_replace('/[^a-zA-Z0-9_:.-]/', '', (string) $name);
            if ('' === $name || null === $value || false === $value) {
                continue;
            }
            $html .= true === $value ? ' ' . $name : ' ' . $name . '="' . esc_attr((string) $value) . '"';
        }

        return $html;
    }
}
