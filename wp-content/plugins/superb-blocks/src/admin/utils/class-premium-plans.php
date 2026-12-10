<?php

namespace SuperbAddons\Admin\Utils;

defined('ABSPATH') || exit();

use Exception;
use SuperbAddons\Config\Capabilities;
use SuperbAddons\Data\Controllers\DomainShiftController;
use SuperbAddons\Data\Controllers\RestController;

/**
 * What the Premium page shows: the two plans to buy, their prices, what each of them and
 * the free plugin include, and the other SuperbThemes plugins and themes.
 *
 * The amounts are the USD prices of the pricing table on superbthemes.com. The page asks
 * the SuperbThemes service for the current ones when an administrator opens it and keeps
 * the answer for a few hours. The prices in this file are shown until there is an answer,
 * and whenever the service cannot be reached. Checkout shows the buyer's own currency and
 * taxes, so the page says "Prices in USD".
 */
class PremiumPlans
{
    const PLAN_ADDONS = 'superb-addons';
    const PLAN_BUNDLE = 'premium';

    const TERM_YEARLY = 'yearly';
    const TERM_LIFETIME = 'lifetime';

    // Takes item, type and websites and sends the buyer on to checkout.
    const CHECKOUT_URL = 'https://superbthemes.com/get-superbthemes/';
    // The customer's account: license key and the premium plugin download.
    const ACCOUNT_URL = 'https://superbthemes.com/license-key/';
    const PLUGINS_URL = 'https://superbthemes.com/plugins/';
    const THEMES_URL = 'https://superbthemes.com/wordpress-themes/';

    const GROUP_MAIN = 'main';
    const GROUP_UTILITY = 'utility';

    // The anchor of the themes card on the Premium page, next to the plugins' "plugin-{slug}".
    const THEMES_ANCHOR = 'plugin-themes';

    // Where the service answers with the current prices.
    const PRICES_ENDPOINT = 'addons-status/prices';
    const PRICES_TRANSIENT = 'superbaddons_plan_prices';
    // An answer is kept for three hours. Without an answer the next request waits an hour.
    const PRICES_LIFETIME = 10800;
    const PRICES_RETRY_AFTER = 3600;
    // The page is being built while the request runs, so it gets a short wait.
    const PRICES_TIMEOUT = 5;
    // Limits for an answer to be taken: more tiers or higher amounts than these are not prices of these plans.
    const PRICES_MAX_TIERS = 8;
    const PRICES_MAX_AMOUNT = 100000;
    const PRICES_MAX_WEBSITES = 1000000;
    const PRICES_MAX_BYTES = 16384;

    private static $Prices = null;

    /**
     * @return int[] Number of websites a license can cover, smallest first.
     */
    public static function GetWebsiteTiers()
    {
        $prices = self::GetPrices();
        return array_keys($prices[self::PLAN_BUNDLE][self::TERM_YEARLY]);
    }

    public static function GetTerms()
    {
        return array(self::TERM_YEARLY, self::TERM_LIFETIME);
    }

    public static function GetPlanIds()
    {
        return array(self::PLAN_ADDONS, self::PLAN_BUNDLE);
    }

    /**
     * plan => term => websites => sell price, list price, saving in percent.
     * A list price of 0 means there is no higher regular price to show.
     */
    public static function GetPrices()
    {
        if (self::$Prices === null) {
            $current = self::GetCurrentPrices();
            self::$Prices = $current !== false ? $current : self::GetBundledPrices();
        }
        return self::$Prices;
    }

    /**
     * The prices the service answered with, false without a usable answer.
     */
    private static function GetCurrentPrices()
    {
        $stored = get_transient(self::PRICES_TRANSIENT);
        if (is_array($stored) && array_key_exists('plans', $stored)) {
            // 'plans' is false while waiting to ask again.
            return self::ReadServicePrices($stored['plans']);
        }

        // Only an administrator's visit asks the service: the Premium page is theirs.
        if (!is_admin() || !current_user_can(Capabilities::ADMIN)) {
            return false;
        }

        $plans = self::RequestServicePrices();
        $prices = self::ReadServicePrices($plans);
        if ($prices === false) {
            set_transient(self::PRICES_TRANSIENT, array('plans' => false), self::PRICES_RETRY_AFTER);
            return false;
        }

        // Kept in the service's shape, rebuilt from the amounts that were accepted: nothing else of the answer is stored.
        $accepted = array('single' => $prices[self::PLAN_ADDONS], 'premium' => $prices[self::PLAN_BUNDLE]);
        set_transient(self::PRICES_TRANSIENT, array('plans' => $accepted), self::PRICES_LIFETIME);
        return $prices;
    }

    /**
     * @return array|false The 'plans' part of the service's answer
     */
    private static function RequestServicePrices()
    {
        try {
            // One request to the service address in use. RemoteGet looks for another address when a
            // request fails, which the prices are not worth: the ones in this file are shown instead.
            $remote = DomainShiftController::RemoteArgs(self::PRICES_ENDPOINT);
            $response = wp_remote_get($remote['url'], array(
                'timeout' => self::PRICES_TIMEOUT,
                'headers' => $remote['headers'],
                // The list is about a kilobyte. A longer answer is cut off and then not read as a list.
                'limit_response_size' => self::PRICES_MAX_BYTES,
            ));
            if (!RestController::IsAcceptableConnection($response)) {
                return false;
            }

            $data = json_decode(wp_remote_retrieve_body($response), true);
            if (!is_array($data) || !isset($data['plans']) || !is_array($data['plans'])) {
                return false;
            }
            // The page prints the amounts as US dollars.
            if (!isset($data['currency']) || $data['currency'] !== 'USD') {
                return false;
            }

            return $data['plans'];
        } catch (Exception $ex) {
            return false;
        }
    }

    /**
     * Turns the service's answer into the shape of GetPrices(). The answer is taken as a whole or
     * not at all: a missing plan or term, or one amount that cannot be a price, and the prices in
     * this file are shown instead.
     *
     * @param mixed $plans 'single' (one product) and 'premium' (everything) => term => websites => sell, list, save
     * @return array|false
     */
    private static function ReadServicePrices($plans)
    {
        if (!is_array($plans)) {
            return false;
        }

        $service_plans = array('single' => self::PLAN_ADDONS, 'premium' => self::PLAN_BUNDLE);
        $prices = array();
        $tiers = null;
        foreach ($service_plans as $service_plan => $plan) {
            foreach (self::GetTerms() as $term) {
                if (!isset($plans[$service_plan][$term]) || !is_array($plans[$service_plan][$term])) {
                    return false;
                }
                if (empty($plans[$service_plan][$term]) || count($plans[$service_plan][$term]) > self::PRICES_MAX_TIERS) {
                    return false;
                }

                $block = array();
                foreach ($plans[$service_plan][$term] as $websites => $price) {
                    if ((string) (int) $websites !== (string) $websites || $websites < 1 || $websites > self::PRICES_MAX_WEBSITES) {
                        return false;
                    }
                    $entry = self::ReadServicePrice($price);
                    if ($entry === false) {
                        return false;
                    }
                    $block[(int) $websites] = $entry;
                }
                ksort($block, SORT_NUMERIC);

                // One websites control serves both plans and both terms, so they offer the same tiers.
                if ($tiers === null) {
                    $tiers = array_keys($block);
                } elseif ($tiers !== array_keys($block)) {
                    return false;
                }

                $prices[$plan][$term] = $block;
            }
        }

        return $prices;
    }

    /**
     * @return array|false sell, list (0 without a higher regular price) and save in percent
     */
    private static function ReadServicePrice($price)
    {
        if (!is_array($price) || !isset($price['sell']) || !is_numeric($price['sell'])) {
            return false;
        }
        $sell = round((float) $price['sell'], 2);
        if ($sell <= 0 || $sell > self::PRICES_MAX_AMOUNT) {
            return false;
        }

        $list = isset($price['list']) && is_numeric($price['list']) ? round((float) $price['list'], 2) : 0;
        if ($list > self::PRICES_MAX_AMOUNT) {
            return false;
        }
        if ($list <= $sell) {
            return array('sell' => $sell, 'list' => 0, 'save' => 0);
        }

        // The website rounds its savings its own way, so its number is kept when it is a percentage.
        $save = isset($price['save']) && is_numeric($price['save']) ? (int) $price['save'] : 0;
        if ($save < 1 || $save > 99) {
            $save = (int) floor(($list - $sell) / $list * 100);
        }

        return array('sell' => $sell, 'list' => $list, 'save' => $save);
    }

    /**
     * The prices on the day this version was released.
     */
    private static function GetBundledPrices()
    {
        return array(
            self::PLAN_ADDONS => array(
                self::TERM_YEARLY => array(
                    1 => array('sell' => 29, 'list' => 39, 'save' => 25),
                    3 => array('sell' => 39, 'list' => 59, 'save' => 34),
                    50 => array('sell' => 49, 'list' => 79, 'save' => 38),
                    1000 => array('sell' => 99, 'list' => 159, 'save' => 38),
                ),
                self::TERM_LIFETIME => array(
                    1 => array('sell' => 59, 'list' => 79, 'save' => 25),
                    3 => array('sell' => 79, 'list' => 119, 'save' => 34),
                    50 => array('sell' => 99, 'list' => 159, 'save' => 38),
                    1000 => array('sell' => 199, 'list' => 319, 'save' => 38),
                ),
            ),
            self::PLAN_BUNDLE => array(
                self::TERM_YEARLY => array(
                    1 => array('sell' => 59, 'list' => 99, 'save' => 40),
                    3 => array('sell' => 79, 'list' => 139, 'save' => 43),
                    50 => array('sell' => 99, 'list' => 199, 'save' => 50),
                    1000 => array('sell' => 199, 'list' => 399, 'save' => 50),
                ),
                self::TERM_LIFETIME => array(
                    1 => array('sell' => 129, 'list' => 215, 'save' => 40),
                    3 => array('sell' => 149, 'list' => 249, 'save' => 40),
                    50 => array('sell' => 229, 'list' => 459, 'save' => 50),
                    1000 => array('sell' => 449, 'list' => 899, 'save' => 50),
                ),
            ),
        );
    }

    public static function FormatPrice($amount)
    {
        // Whole dollars without decimals, anything else with cents.
        $decimals = floor($amount) == $amount ? 0 : 2;
        return '$' . number_format_i18n($amount, $decimals);
    }

    public static function FormatSaving($percent)
    {
        /* translators: %s: discount in percent, for example 25 */
        return sprintf(__('Save %s%%', 'superb-blocks'), number_format_i18n($percent));
    }

    public static function FormatWebsites($websites)
    {
        /* translators: %s: number of websites a license covers */
        return sprintf(_n('%s website', '%s websites', $websites, 'superb-blocks'), number_format_i18n($websites));
    }

    public static function GetCheckoutUrl($plan, $term, $websites)
    {
        $url = add_query_arg(
            array(
                'item' => $plan,
                'type' => $term,
                'websites' => $websites,
            ),
            self::CHECKOUT_URL
        );
        return AdminLinkUtil::GetLink(AdminLinkSource::PREMIUM_PAGE, array('url' => $url));
    }

    /**
     * One choice of plan, term and websites, ready to print: texts and the checkout link.
     */
    public static function GetOffer($plan, $term, $websites)
    {
        $prices = self::GetPrices();
        if (!isset($prices[$plan][$term][$websites])) {
            $tiers = self::GetWebsiteTiers();
            $plan = self::PLAN_ADDONS;
            $term = self::TERM_YEARLY;
            $websites = $tiers[0];
        }
        $price = $prices[$plan][$term][$websites];
        return array(
            'sell' => self::FormatPrice($price['sell']),
            // Empty without a higher regular price: the card then shows the price alone.
            'list' => $price['list'] > 0 ? self::FormatPrice($price['list']) : '',
            'save' => $price['save'] > 0 ? self::FormatSaving($price['save']) : '',
            'url' => self::GetCheckoutUrl($plan, $term, $websites),
        );
    }

    /**
     * Every offer, for the script that follows the term and websites controls.
     * plan => term => websites => offer
     */
    public static function GetOffers()
    {
        $offers = array();
        foreach (self::GetPrices() as $plan => $terms) {
            foreach ($terms as $term => $tiers) {
                foreach (array_keys($tiers) as $websites) {
                    // String keys: the script reads the value of the websites select.
                    $offers[$plan][$term][(string) $websites] = self::GetOffer($plan, $term, $websites);
                }
            }
        }
        return $offers;
    }

    /**
     * What the card of a plan to buy lists: only what the plan adds to the one below it. The card
     * names that smaller plan in a line above the list (PremiumPage::RenderPlanCard), so it is not
     * a row here. The Free card has its own list, GetFreeFeatures().
     *
     * @return array[] Each with 'label', and 'strong' for the row to set apart
     */
    public static function GetPlanFeatures($plan)
    {
        if ($plan === self::PLAN_BUNDLE) {
            // Themes lead the list: they are what many buyers of this plan come for.
            $features = array(
                array('label' => __('All 60+ premium themes', 'superb-blocks'), 'strong' => true),
            );
            foreach (self::GetPlugins(self::GROUP_MAIN) as $plugin) {
                $features[] = array('label' => $plugin['name']);
            }
            $features[] = array('label' => sprintf(
                /* translators: %s: number of plugins */
                _n('%s more premium plugin', '%s more premium plugins', count(self::GetPlugins(self::GROUP_UTILITY)), 'superb-blocks'),
                number_format_i18n(count(self::GetPlugins(self::GROUP_UTILITY)))
            ));
            $features[] = array('label' => __('Priority feature requests', 'superb-blocks'));
            return $features;
        }

        return array(
            array('label' => __('Multi-step forms and smart popup triggers', 'superb-blocks')),
            array('label' => __('Every premium pattern and page design', 'superb-blocks')),
            array('label' => __('Carousel autoplay and evergreen countdowns', 'superb-blocks')),
            array('label' => __('Buy Now buttons and product bundles', 'superb-blocks')),
            array('label' => __('Advanced responsive and visibility controls', 'superb-blocks')),
            array('label' => __('Dynamic content from custom fields', 'superb-blocks')),
            array('label' => __('Custom CSS targeting, export and import', 'superb-blocks')),
            array('label' => __('Premium updates and support', 'superb-blocks')),
        );
    }

    /**
     * What the Free card lists: what this plugin does without a license. Nothing here is
     * something a plan adds.
     *
     * @return array[] Each with 'label'
     */
    public static function GetFreeFeatures()
    {
        return array(
            array('label' => __('15+ blocks: sliders, popups, countdowns and more', 'superb-blocks')),
            array('label' => __('Forms with submissions, emails and integrations', 'superb-blocks')),
            array('label' => __('Free patterns and page designs', 'superb-blocks')),
            array('label' => __('Theme Designer', 'superb-blocks')),
            array('label' => __('Animations, responsive controls and conditions', 'superb-blocks')),
            array('label' => __('Custom CSS', 'superb-blocks')),
        );
    }

    /**
     * What Premium adds to this plugin, one tile each. The wording follows the premium
     * touchpoints in the editor (upsell-content-data.js), so both tell the same story.
     *
     * @return array[] Each with 'icon', 'title' and 'text'
     */
    public static function GetAddonsFeatures()
    {
        return array(
            array(
                'icon' => 'icon-multistepform.svg',
                'title' => __('Multi-Step Forms', 'superb-blocks'),
                'text' => __('Split long forms into steps with a progress indicator, step validation and an optional review step.', 'superb-blocks'),
            ),
            array(
                'icon' => 'icon-popup.svg',
                'title' => __('Smart Popups', 'superb-blocks'),
                'text' => __('Open popups on scroll depth or exit intent, and decide how often each visitor sees them.', 'superb-blocks'),
            ),
            array(
                'icon' => 'purple-paint-brush.svg',
                'title' => __('Premium Designs', 'superb-blocks'),
                'text' => __('Every premium pattern and page design, in the Design Library and in the Theme Designer.', 'superb-blocks'),
            ),
            array(
                'icon' => 'icon-carousel.svg',
                'title' => __('Carousel Autoplay', 'superb-blocks'),
                'text' => __('Autoplay, infinite loop, and fade, flip, zoom and card transitions.', 'superb-blocks'),
            ),
            array(
                'icon' => 'icon-countdown.svg',
                'title' => __('Evergreen Countdowns', 'superb-blocks'),
                'text' => __('Timers that start when each visitor arrives. Made for limited-time offers.', 'superb-blocks'),
            ),
            array(
                'icon' => 'purple-shopping-cart-simple.svg',
                'title' => __('Buy Now & Bundles', 'superb-blocks'),
                'text' => __('Send WooCommerce shoppers straight to checkout, and sell several products with one button.', 'superb-blocks'),
            ),
            array(
                'icon' => 'devices-duotone.svg',
                'title' => __('Responsive Layouts', 'superb-blocks'),
                'text' => __('Set max width, block spacing, flex layout and column counts for each device.', 'superb-blocks'),
            ),
            array(
                'icon' => 'target-duotone.svg',
                'title' => __('Advanced Conditions', 'superb-blocks'),
                'text' => __('Show or hide blocks by schedule, WooCommerce data, country, referrer, cookies and more.', 'superb-blocks'),
            ),
            array(
                'icon' => 'brackets-curly-duotone.svg',
                'title' => __('Dynamic Content', 'superb-blocks'),
                'text' => __('Pull custom fields, ACF values, user data and URL parameters into text and links.', 'superb-blocks'),
            ),
            array(
                'icon' => 'pushpin-duotone.svg',
                'title' => __('Smart Sticky Blocks', 'superb-blocks'),
                'text' => __('Smooth transitions, hide on scroll down, and stacking for sticky blocks that overlap.', 'superb-blocks'),
            ),
            array(
                'icon' => 'sneaker-move-duotone.svg',
                'title' => __('Hover & Click Animations', 'superb-blocks'),
                'text' => __('Play a block animation when a visitor hovers over the block or clicks it.', 'superb-blocks'),
            ),
            array(
                'icon' => 'dashboard-custom-css.svg',
                'title' => __('Advanced Custom CSS', 'superb-blocks'),
                'text' => __('Load CSS only on the pages, post types or templates you pick, and export or import your CSS.', 'superb-blocks'),
            ),
        );
    }

    /**
     * The premium plugins of SuperbThemes, in the order of the Plugins page on the website.
     * Superb Addons Premium itself is not in this list.
     *
     * @param string|false $group GROUP_MAIN or GROUP_UTILITY, false for all
     * @return array[]
     */
    public static function GetPlugins($group = false)
    {
        $plugins = array(
            array(
                'slug' => 'superb-translate',
                'group' => self::GROUP_MAIN,
                'icon' => 'superb-translate.svg',
                'name' => __('Superb Translate', 'superb-blocks'),
                'short' => __('Translate your site with AI or by hand.', 'superb-blocks'),
                'text' => __('Translate your WordPress site with AI or by hand. Multilingual, SEO-friendly pages with translated URLs and a language switcher.', 'superb-blocks'),
                'url' => 'https://superbthemes.com/plugins/superb-translate/',
            ),
            array(
                'slug' => 'superb-ai-chatbot',
                'group' => self::GROUP_MAIN,
                'icon' => 'superb-ai-chatbot.svg',
                'name' => __('Superb AI Chatbot', 'superb-blocks'),
                'short' => __('Answer visitor questions around the clock.', 'superb-blocks'),
                'text' => __('Answer visitor questions 24/7 with a chatbot that learns from your pages, documents and FAQs. With or without AI.', 'superb-blocks'),
                'url' => 'https://superbthemes.com/plugins/ai-chatbot/',
            ),
            array(
                'slug' => 'superb-ai-rank-tracker',
                'group' => self::GROUP_MAIN,
                'icon' => 'ai-rank-tracker.svg',
                'name' => __('Superb AI Rank Tracker', 'superb-blocks'),
                'short' => __('See how AI assistants mention your site.', 'superb-blocks'),
                'text' => __('Track your website in ChatGPT, Claude, Gemini and Perplexity. Monitor mentions and see how you rank against competitors.', 'superb-blocks'),
                'url' => 'https://superbthemes.com/plugins/ai-rank-tracker/',
            ),
            array(
                'slug' => 'superb-ab-testing',
                'group' => self::GROUP_MAIN,
                'icon' => 'superb-ab-testing.svg',
                'name' => __('Superb A/B Testing', 'superb-blocks'),
                'short' => __('Test headlines, buttons and whole pages.', 'superb-blocks'),
                'text' => __('Test headlines, buttons and whole pages to find out what makes visitors click, sign up and buy.', 'superb-blocks'),
                'url' => 'https://superbthemes.com/plugins/a-b-testing/',
            ),
            array(
                'slug' => 'superb-lead-finder',
                'group' => self::GROUP_MAIN,
                'icon' => 'superb-lead-finder.svg',
                'name' => __('Superb Lead Finder', 'superb-blocks'),
                'short' => __('Find creators, blogs and partners in your niche.', 'superb-blocks'),
                'text' => __('Find creators, blogs and potential partners in your niche, and collect their contact details in WordPress.', 'superb-blocks'),
                'url' => 'https://superbthemes.com/plugins/lead-finder/',
            ),
            array(
                'slug' => 'superb-login-as-user',
                'group' => self::GROUP_UTILITY,
                'icon' => 'superb-login-as-user.svg',
                'name' => __('Superb Login As User', 'superb-blocks'),
                'short' => __('Log in as any user in one click.', 'superb-blocks'),
                'url' => 'https://superbthemes.com/plugins/log-in-as-user/',
            ),
            array(
                'slug' => 'coupon-reveal-button',
                'group' => self::GROUP_UTILITY,
                'icon' => 'coupon-reveal-button.svg',
                'name' => __('Reveal Buttons', 'superb-blocks'),
                'short' => __('Reveal buttons for coupons and bonuses.', 'superb-blocks'),
                'url' => 'https://superbthemes.com/plugins/reveal-buttons/',
            ),
            array(
                'slug' => 'superb-social-share-and-follow-buttons',
                'group' => self::GROUP_UTILITY,
                'icon' => 'superb-social-share-and-follow-buttons.svg',
                'name' => __('Social Share & Follow Buttons', 'superb-blocks'),
                'short' => __('Sharing and follow buttons for 25+ networks.', 'superb-blocks'),
                'url' => 'https://superbthemes.com/plugins/social-media-share-and-follow-buttons/',
            ),
            array(
                'slug' => 'superb-recent-posts-with-thumbnail-images',
                'group' => self::GROUP_UTILITY,
                'icon' => 'superb-recent-posts-with-thumbnail-images.svg',
                'name' => __('Recent Posts with Thumbnails', 'superb-blocks'),
                'short' => __('A recent posts widget with images.', 'superb-blocks'),
                'url' => 'https://superbthemes.com/plugins/recent-posts/',
            ),
            array(
                'slug' => 'superb-tables',
                'group' => self::GROUP_UTILITY,
                'icon' => 'superb-tables.svg',
                'name' => __('Superb Tables', 'superb-blocks'),
                'short' => __('Responsive tables, inserted with a shortcode.', 'superb-blocks'),
                'url' => 'https://superbthemes.com/plugins/superb-tables/',
            ),
        );

        if ($group === false) {
            return $plugins;
        }

        $filtered = array();
        foreach ($plugins as $plugin) {
            if ($plugin['group'] === $group) {
                $filtered[] = $plugin;
            }
        }
        return $filtered;
    }

    /**
     * The premium themes, presented like one of the plugins: on the dashboard and first on the
     * Premium page.
     *
     * @return array Same keys as an entry of GetPlugins()
     */
    public static function GetThemes()
    {
        return array(
            'slug' => 'themes',
            'group' => self::GROUP_MAIN,
            'icon' => 'themes.svg',
            'name' => __('60+ Premium Themes', 'superb-blocks'),
            'short' => __('Block and classic themes for any kind of site.', 'superb-blocks'),
            'text' => __('Every premium theme we make, with 200+ child themes. Block and classic themes for blogs, businesses, shops and magazines.', 'superb-blocks'),
            'url' => self::THEMES_URL,
        );
    }

    public static function GetPluginIconUrl($plugin)
    {
        return SUPERBADDONS_ASSETS_PATH . '/img/plugins/' . $plugin['icon'];
    }

    public static function GetPluginUrl($plugin, $source)
    {
        return AdminLinkUtil::GetLink($source, array('url' => $plugin['url']));
    }

    /**
     * Rows of the comparison table. A row with 'group' is a section heading; its cells hold
     * the one-glance summary per column, and 'note' is a line under the heading. Cell values:
     * true = included, false = not included, a string = that text.
     *
     * @return array[]
     */
    public static function GetCompareRows()
    {
        $plugins = self::GetPlugins();
        // Superb Addons Premium counts as one of the plugins.
        $plugin_total = count($plugins) + 1;

        $rows = array();

        // This plugin's own features come as four groups. In each, the rows that need no license
        // stand first, each with what it covers, and the rows a plan adds follow.
        $everything = __('Everything', 'superb-blocks');
        $free_designs = __('Free designs', 'superb-blocks');
        $all_designs = __('All designs', 'superb-blocks');
        $sections = array(
            array(
                'group' => __('Forms', 'superb-blocks'),
                'note' => __('Features other form plugins charge for', 'superb-blocks'),
                'chip' => __('All but multi-step', 'superb-blocks'),
                'free' => array(
                    array(__('Form builder with 20 field types', 'superb-blocks'), __('File uploads, signatures, ratings, calculated fields and more', 'superb-blocks')),
                    array(__('Conditional logic', 'superb-blocks'), __('Show or hide fields based on what the visitor answers', 'superb-blocks')),
                    array(__('Submissions saved in WordPress', 'superb-blocks'), __('With CSV and ZIP export', 'superb-blocks')),
                    array(__('Notification and confirmation emails', 'superb-blocks'), __('To you and to the visitor, with your own subject and message', 'superb-blocks')),
                    array(__('Integrations', 'superb-blocks'), __('Mailchimp, Brevo, Google Sheets, Slack and webhooks', 'superb-blocks')),
                    array(__('Spam protection', 'superb-blocks'), __('Honeypot, hCaptcha, reCAPTCHA and Cloudflare Turnstile', 'superb-blocks')),
                    array(__('Access by user role and automatic data retention', 'superb-blocks')),
                ),
                'premium' => array(
                    __('Multi-step forms', 'superb-blocks'),
                ),
            ),
            array(
                'group' => __('Blocks', 'superb-blocks'),
                'chip' => __('15+ blocks', 'superb-blocks'),
                'free' => array(
                    array(__('15+ blocks', 'superb-blocks'), __('Toggle, Table of Contents, Google Maps, Progress Bar, Ratings and more', 'superb-blocks')),
                    array(__('Popups', 'superb-blocks'), __('Open on page load, after a delay or from a button', 'superb-blocks')),
                    array(__('Carousels and sliders', 'superb-blocks'), __('With arrows, dots and adaptive height', 'superb-blocks')),
                    array(__('Countdowns to a date and time', 'superb-blocks')),
                    array(__('Add to Cart buttons for WooCommerce', 'superb-blocks'), __('With variation, quantity selector and coupon', 'superb-blocks')),
                ),
                'premium' => array(
                    __('Popup triggers on scroll depth and exit intent', 'superb-blocks'),
                    __('Carousel autoplay, loop and transition effects', 'superb-blocks'),
                    __('Evergreen countdowns', 'superb-blocks'),
                    __('Buy Now buttons and product bundles', 'superb-blocks'),
                ),
            ),
            array(
                'group' => __('Editor enhancements', 'superb-blocks'),
                'chip' => __('Free features', 'superb-blocks'),
                'free' => array(
                    array(__('Animations', 'superb-blocks'), __('Entrance animations on scroll, typing text and counting numbers', 'superb-blocks')),
                    array(__('Responsive controls', 'superb-blocks'), __('Visibility, padding, margin, font size and text alignment per device', 'superb-blocks')),
                    array(__('Conditions', 'superb-blocks'), __('By login state, user role, post type, author, category and tag', 'superb-blocks')),
                    array(__('Dynamic content', 'superb-blocks'), __('Post, author, site and user details in text and links', 'superb-blocks')),
                    array(__('Sticky blocks', 'superb-blocks'), __('Stick to the top or bottom, per device', 'superb-blocks')),
                    array(__('Custom CSS', 'superb-blocks'), __('Managed in one place and delivered minified', 'superb-blocks')),
                    array(__('Navigation block options', 'superb-blocks'), __('Overlay menu alignment and Card submenus', 'superb-blocks')),
                    array(__('Stacking order, drop caps and extra social icons', 'superb-blocks')),
                ),
                'premium' => array(
                    __('Animations on hover and click', 'superb-blocks'),
                    __('Max width, spacing, flex layout and columns per device', 'superb-blocks'),
                    __('Conditions by schedule, WooCommerce data, country and more', 'superb-blocks'),
                    __('Dynamic content from custom fields, ACF and visitor data', 'superb-blocks'),
                    __('Sticky block transitions, hide on scroll and stacking', 'superb-blocks'),
                    __('Custom CSS targeting, export and import', 'superb-blocks'),
                    __('Collapsible mobile submenus and submenu styles', 'superb-blocks'),
                ),
            ),
        );
        foreach ($sections as $section) {
            $group_row = array('group' => $section['group'], 'free' => $section['chip'], 'addons' => $everything, 'bundle' => $everything);
            if (isset($section['note'])) {
                $group_row['note'] = $section['note'];
            }
            $rows[] = $group_row;
            foreach ($section['free'] as $free_row) {
                $row = array('label' => $free_row[0], 'free' => true, 'addons' => true, 'bundle' => true);
                if (isset($free_row[1])) {
                    $row['desc'] = $free_row[1];
                }
                $rows[] = $row;
            }
            foreach ($section['premium'] as $label) {
                $rows[] = array('label' => $label, 'free' => false, 'addons' => true, 'bundle' => true);
            }
        }

        $rows[] = array('group' => __('Designs', 'superb-blocks'), 'free' => $free_designs, 'addons' => $all_designs, 'bundle' => $all_designs);
        $rows[] = array('label' => __('Design Library', 'superb-blocks'), 'desc' => __('Patterns and full pages to insert in the editor', 'superb-blocks'), 'free' => $free_designs, 'addons' => $all_designs, 'bundle' => $all_designs);
        $rows[] = array('label' => __('Theme Designer', 'superb-blocks'), 'desc' => __('Headers, footers and page templates for any block theme', 'superb-blocks'), 'free' => $free_designs, 'addons' => $all_designs, 'bundle' => $all_designs);

        $rows[] = array('group' => __('Themes', 'superb-blocks'), 'free' => '', 'addons' => '', 'bundle' => __('All 60+', 'superb-blocks'));
        $rows[] = array('label' => __('Premium themes', 'superb-blocks'), 'free' => false, 'addons' => false, 'bundle' => __('All 60+', 'superb-blocks'));
        $rows[] = array('label' => __('Child themes', 'superb-blocks'), 'free' => false, 'addons' => false, 'bundle' => __('All 200+', 'superb-blocks'));

        $rows[] = array(
            'group' => __('Plugins', 'superb-blocks'),
            'free' => '',
            /* translators: %s: number of plugins */
            'addons' => sprintf(__('1 of %s', 'superb-blocks'), number_format_i18n($plugin_total)),
            /* translators: %s: number of plugins */
            'bundle' => sprintf(__('All %s', 'superb-blocks'), number_format_i18n($plugin_total)),
        );
        $rows[] = array('label' => __('Superb Addons Premium', 'superb-blocks'), 'free' => false, 'addons' => true, 'bundle' => true);
        foreach ($plugins as $plugin) {
            $rows[] = array('label' => $plugin['name'], 'desc' => $plugin['short'], 'free' => false, 'addons' => false, 'bundle' => true);
        }

        $rows[] = array('group' => __('Updates & support', 'superb-blocks'));
        $rows[] = array('label' => __('Premium updates', 'superb-blocks'), 'free' => false, 'addons' => true, 'bundle' => true);
        $rows[] = array('label' => __('Premium support', 'superb-blocks'), 'free' => false, 'addons' => true, 'bundle' => true);
        $rows[] = array('label' => __('Priority feature requests', 'superb-blocks'), 'free' => false, 'addons' => false, 'bundle' => true);

        return $rows;
    }
}
