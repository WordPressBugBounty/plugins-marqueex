<?php

namespace Wpxero\Marqueex\Core;

use Wpxero\Marqueex\Admin\ReviewRequest;

if (!defined('ABSPATH')) {
    exit;
}

/**
 * Time-boxed Pro offers: one coupon, real windows.
 *
 * An offer is only ever shown inside a window with real dates:
 *
 *  - welcome:  the WELCOME_DAYS after this site's first marquee went live
 *              (ReviewRequest::first_use()), so it reaches people who have
 *              actually used the plugin, while they are still building.
 *  - seasonal: Black Friday → Cyber Monday, and Holiday & New Year, computed
 *              every year in the site's timezone.
 *
 * Every surface that mentions the offer gets its wording from here. It says
 * "limited-time offer" — true, since every window ends — and never names a
 * date or claims the coupon expires: the coupon itself is managed in
 * Freemius. The dashboard banner's countdown shows how long the offer stays
 * on this dashboard.
 *
 * Nothing here renders outside MarqueeX's own screens, the block/Elementor
 * editor panels and the plugin row — see Core\Upsell and Admin\Enqueue.
 */
class Offer {

    /** Freemius coupon code. */
    const COUPON = 'UNLOCKPRO';

    /** Discount the coupon gives, in percent. */
    const PERCENT = 20;

    /** Length of the welcome window, in days after first use. */
    const WELCOME_DAYS = 7;

    /** User meta: id of the offer whose banner this user dismissed. */
    const DISMISS_META = 'marqueex_offer_dismissed';

    /**
     * Current time. Filterable so the windows can be exercised without
     * changing the system clock.
     *
     * @return int Unix timestamp.
     */
    public static function now() {
        return (int) apply_filters('marqueex/offer/now', time());
    }

    /**
     * The offer running right now, or null.
     *
     * Never returned to a site that has Pro unlocked or has already paid.
     * When two windows overlap, the one that ends later wins: its end is the
     * true date the offer leaves the dashboard.
     *
     * @return array|null {
     *     @type string $id      Stable id, e.g. 'welcome', 'holiday-2026'.
     *     @type string $kind    'welcome' | 'seasonal'.
     *     @type string $title   Human name of the offer.
     *     @type int    $starts  Window start (Unix).
     *     @type int    $ends    Window end (Unix).
     *     @type string $coupon  Coupon code.
     *     @type int    $percent Discount in percent.
     * }
     */
    public static function current() {
        static $cache = [];

        $now = self::now();
        if (array_key_exists($now, $cache)) {
            return $cache[$now];
        }

        $cache[$now] = null;

        if (!Upsell::should_show() || Upsell::has_license()) {
            return null;
        }

        $active = [];

        foreach (self::windows($now) as $window) {
            if ($now >= $window['start'] && $now <= $window['end']) {
                $active[] = $window;
            }
        }

        if (!$active) {
            return null;
        }

        usort($active, static function ($a, $b) {
            return $b['end'] <=> $a['end'];
        });

        $window = $active[0];

        $cache[$now] = [
            'id'      => (string) $window['id'],
            'kind'    => (string) $window['kind'],
            'title'   => (string) $window['title'],
            'starts'  => (int) $window['start'],
            'ends'    => (int) $window['end'],
            'coupon'  => self::COUPON,
            'percent' => self::PERCENT,
        ];

        return $cache[$now];
    }

    /**
     * Every window that could be open around $now: this site's welcome
     * window plus the seasonal windows of this year and last (the New Year
     * window starts in one year and ends in the next).
     *
     * @param int $now Unix timestamp.
     * @return array[] Each: id, kind, title, start, end.
     */
    public static function windows($now) {
        $windows = [];

        $first_use = ReviewRequest::get_instance()->first_use();
        if ($first_use) {
            $windows[] = [
                'id'    => 'welcome',
                'kind'  => 'welcome',
                'title' => __('Welcome offer', 'marqueex'),
                'start' => $first_use,
                'end'   => $first_use + (self::WELCOME_DAYS * DAY_IN_SECONDS),
            ];
        }

        $tz   = wp_timezone();
        $year = (int) wp_date('Y', $now, $tz);

        foreach ([$year - 1, $year] as $y) {
            try {
                // Black Friday is the day after the fourth Thursday — not the
                // fourth Friday, which is a week early when November starts on
                // a Friday.
                $black_friday = (new \DateTimeImmutable("fourth thursday of november {$y}", $tz))->modify('+1 day');

                $windows[] = [
                    'id'    => 'bfcm-' . $y,
                    'kind'  => 'seasonal',
                    'title' => __('Black Friday sale', 'marqueex'),
                    // Monday of Thanksgiving week → end of Cyber Monday.
                    'start' => $black_friday->modify('-4 days')->setTime(0, 0, 0)->getTimestamp(),
                    'end'   => $black_friday->modify('+3 days')->setTime(23, 59, 59)->getTimestamp(),
                ];

                $windows[] = [
                    'id'    => 'holiday-' . $y,
                    'kind'  => 'seasonal',
                    'title' => __('Holiday sale', 'marqueex'),
                    'start' => (new \DateTimeImmutable("{$y}-12-20 00:00:00", $tz))->getTimestamp(),
                    'end'   => (new \DateTimeImmutable(($y + 1) . '-01-05 23:59:59', $tz))->getTimestamp(),
                ];
            } catch (\Exception $e) {
                continue;
            }
        }

        /**
         * Filter the offer windows.
         *
         * @param array[] $windows Each: id, kind ('welcome'|'seasonal'), title, start, end (Unix).
         * @param int     $now     Current Unix time.
         */
        $windows = apply_filters('marqueex/offer/windows', $windows, $now);

        return array_values(array_filter((array) $windows, static function ($w) {
            return is_array($w) && isset($w['id'], $w['start'], $w['end']) && (int) $w['end'] > (int) $w['start'];
        }));
    }

    /**
     * Line under a call to action while an offer runs.
     *
     * @param array $offer
     * @return string
     */
    public static function meta_line(array $offer) {
        return sprintf(
            /* translators: 1: discount in percent, 2: coupon code. */
            __('Limited-time offer · %1$d%% off with code %2$s', 'marqueex'),
            $offer['percent'],
            $offer['coupon']
        );
    }

    /**
     * Whole days left in the window, at least 1 while it is open.
     *
     * @param array $offer
     * @return int
     */
    public static function days_left(array $offer) {
        return max(1, (int) ceil(($offer['ends'] - self::now()) / DAY_IN_SECONDS));
    }

    /**
     * Whether a user has dismissed the banner for this offer.
     *
     * Dismissal is per offer id, so closing the welcome banner does not hide
     * a later seasonal one. It only hides the banner — locked cards still
     * carry the offer line while the window is open.
     *
     * @param string $offer_id
     * @param int    $user_id  Defaults to the current user.
     * @return bool
     */
    public static function is_dismissed($offer_id, $user_id = 0) {
        $user_id = $user_id ? $user_id : get_current_user_id();
        if (!$user_id) {
            return false;
        }

        return (string) get_user_meta($user_id, self::DISMISS_META, true) === (string) $offer_id;
    }

    /**
     * Dismiss an offer's banner for a user.
     *
     * @param string $offer_id
     * @param int    $user_id  Defaults to the current user.
     * @return bool
     */
    public static function dismiss($offer_id, $user_id = 0) {
        $user_id = $user_id ? $user_id : get_current_user_id();
        if (!$user_id || '' === (string) $offer_id) {
            return false;
        }

        if (self::is_dismissed($offer_id, $user_id)) {
            return true;
        }

        return (bool) update_user_meta($user_id, self::DISMISS_META, sanitize_key($offer_id));
    }

    /**
     * The current offer as the admin and editor scripts consume it.
     *
     * @param string $source Attribution slug for the offer's own CTA.
     * @return array|null
     */
    public static function to_js($source = 'offer-banner') {
        $offer = self::current();
        if (!$offer) {
            return null;
        }

        return [
            'id'        => $offer['id'],
            'kind'      => $offer['kind'],
            'title'     => $offer['title'],
            'coupon'    => $offer['coupon'],
            'percent'   => $offer['percent'],
            // Milliseconds, with the server's "now" so the countdown can
            // correct for a client clock that is off.
            'ends'      => $offer['ends'] * 1000,
            'now'       => self::now() * 1000,
            'daysLeft'  => self::days_left($offer),
            'metaLine'  => self::meta_line($offer),
            'dismissed' => self::is_dismissed($offer['id']),
            'url'       => Upsell::url($source),
        ];
    }
}
