<?php

namespace Wpxero\Marqueex\Admin;

use Wpxero\Marqueex\Traits\Singleton;

if (!defined('ABSPATH')) {
    exit;
}

/**
 * How much published content uses MarqueeX — for the dashboard's "Live on"
 * tile.
 *
 * The count is a LIKE scan over post_content and `_elementor_data`, which is
 * not something to run on every admin request on a large site. It is only
 * computed when the MarqueeX screen is opened, cached for 12 hours, and
 * invalidated whenever a post is saved or deleted so the number moves when
 * the user adds their first marquee.
 */
class Usage {
    use Singleton;

    const TRANSIENT = 'marqueex_usage_counts';

    private function __construct() {
        add_action('save_post', [$this, 'flush']);
        add_action('deleted_post', [$this, 'flush']);
    }

    /**
     * Drop the cached count.
     */
    public function flush() {
        delete_transient(self::TRANSIENT);
    }

    /**
     * Published content that uses MarqueeX, in total and per element.
     *
     * `elements.<builder>.<key>` holds `count` (published posts using it) and
     * `posts` (up to five `{title, edit}` for the Elements screen's "switching
     * this off affects…" warning). Shortcodes are counted under the block they
     * render through, because switching that block off turns them into plain
     * text.
     *
     * @return array{pages:int, builders:array<string,int>, elements:array<string,array<string,array{count:int,posts:array}>>}
     */
    public static function counts() {
        $cached = get_transient(self::TRANSIENT);
        if (is_array($cached) && isset($cached['pages'], $cached['elements'])) {
            return $cached;
        }

        global $wpdb;

        // Every check is a LIKE needle per element. Block comments always have a
        // space after the name, which keeps `infinite-slider` from matching
        // `infinite-slider-item`; widget types are matched with their closing quote.
        $checks = [];
        foreach (self::element_keys() as $builder => $keys) {
            foreach ($keys as $key) {
                $slug = str_replace('_', '-', $key);
                if ($builder === 'gutenberg') {
                    $needles = ['content' => ['<!-- wp:marqueex/' . $slug . ' ']];
                    if ($key === 'text_marquee') {
                        $needles['content'][] = '[marqueex_slider';
                        $needles['content'][] = '[marqueex_infinite';
                    } elseif ($key === 'news_ticker') {
                        $needles['content'][] = '[marqueex_ticker';
                    }
                } else {
                    $needles = ['meta' => ['"widgetType":"marqueex-' . $slug . '"']];
                }
                $checks[$builder . '|' . $key] = $needles;
            }
        }

        $columns = [];
        $params  = [];
        foreach (array_values($checks) as $i => $needles) {
            $ors = [];
            foreach ($needles['content'] ?? [] as $needle) {
                $ors[]    = 'p.post_content LIKE %s';
                $params[] = '%' . $wpdb->esc_like($needle) . '%';
            }
            foreach ($needles['meta'] ?? [] as $needle) {
                $ors[]    = 'm.meta_value LIKE %s';
                $params[] = '%' . $wpdb->esc_like($needle) . '%';
            }
            $columns[] = 'MAX(' . implode(' OR ', $ors) . ') AS c' . $i;
        }

        $params[] = '%' . $wpdb->esc_like('<!-- wp:marqueex/') . '%';
        $params[] = '%' . $wpdb->esc_like('[marqueex_') . '%';
        $params[] = '%' . $wpdb->esc_like('"widgetType":"marqueex-') . '%';

        // One row per published post that uses MarqueeX at all, with a 0/1 flag
        // per element. No revisions / auto-drafts / menu items.
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQLPlaceholders.UnfinishedPrepare -- cached in a transient above; the column list is built only from %s placeholders.
        $rows = $wpdb->get_results(
            $wpdb->prepare(
                'SELECT p.ID, p.post_title, ' . implode(', ', $columns) . "
                 FROM {$wpdb->posts} p
                 LEFT JOIN {$wpdb->postmeta} m
                   ON m.post_id = p.ID AND m.meta_key = '_elementor_data'
                 WHERE p.post_status = 'publish'
                   AND p.post_type NOT IN ('revision', 'nav_menu_item')
                   AND (p.post_content LIKE %s OR p.post_content LIKE %s OR m.meta_value LIKE %s)
                 GROUP BY p.ID, p.post_title
                 ORDER BY p.post_modified DESC",
                $params
            ),
            ARRAY_A
        );
        $rows = is_array($rows) ? $rows : [];

        $elements = [];
        $builders = [];
        foreach (array_keys($checks) as $i => $id) {
            list($builder, $key) = explode('|', $id);
            $elements[$builder][$key] = ['count' => 0, 'posts' => []];
            $builders[$builder] = 0;
        }

        foreach ($rows as $row) {
            $in_builder = [];
            foreach (array_keys($checks) as $i => $id) {
                if (empty($row['c' . $i])) {
                    continue;
                }
                list($builder, $key) = explode('|', $id);
                $in_builder[$builder] = true;

                $entry = &$elements[$builder][$key];
                $entry['count']++;
                if (count($entry['posts']) < 5) {
                    $title = trim(wp_strip_all_tags((string) $row['post_title']));
                    $entry['posts'][] = [
                        'title' => $title !== '' ? $title : __('(no title)', 'marqueex'),
                        'edit'  => (string) get_edit_post_link((int) $row['ID'], 'raw'),
                    ];
                }
                unset($entry);
            }
            foreach (array_keys($in_builder) as $builder) {
                $builders[$builder]++;
            }
        }

        $counts = [
            'pages'    => count($rows),
            'builders' => $builders,
            'elements' => $elements,
        ];
        set_transient(self::TRANSIENT, $counts, 12 * HOUR_IN_SECONDS);

        return $counts;
    }

    /**
     * Element keys per builder whose switch is on the Elements screen.
     *
     * @return array<string, string[]>
     */
    private static function element_keys() {
        $defaults = \Wpxero\Marqueex\Core\Settings::get_instance()->get_default_settings();
        $keys     = [];
        foreach (['gutenberg', 'elementor'] as $builder) {
            $keys[$builder] = array_keys($defaults['builder_support'][$builder]['elements'] ?? []);
        }

        return $keys;
    }
}
