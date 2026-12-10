<?php

namespace SuperbAddons\Admin\Pages;

defined('ABSPATH') || exit();

use SuperbAddons\Admin\Controllers\DashboardController;
use SuperbAddons\Admin\Utils\AdminLinkSource;
use SuperbAddons\Admin\Utils\AdminLinkUtil;
use SuperbAddons\Admin\Utils\PremiumPlans;
use SuperbAddons\Data\Controllers\KeyController;
use SuperbAddons\Data\Utils\KeyType;

/**
 * The Premium page. It is only in the menu while the premium plugin is not active,
 * and shows one of two things:
 *
 * - no paid license on this site: the plans, what they add, and the checkout buttons;
 * - a paid license without the premium plugin: the steps to install that plugin.
 *
 * Once the premium plugin is active, its own page takes this page's place.
 */
class PremiumPage
{
    const STATE_SALES = 'sales';
    const STATE_SETUP = 'setup';

    // The premium plugin's main file, in whatever folder it was installed to.
    const PREMIUM_PLUGIN_FILE = 'superb-helper-pro.php';

    private $State;
    private $KeyHasIssue = false;

    public function __construct()
    {
        $this->State = self::GetState();
        $this->KeyHasIssue = self::HasPaidKey() && !KeyController::HasValidKey();

        if ($this->State === self::STATE_SETUP) {
            $this->RenderSetup();
            return;
        }
        $this->RenderSales();
    }

    public static function IsPremiumPluginActive()
    {
        return defined('SUPERBHELPERPRO_VERSION');
    }

    // A license that was bought: free-level keys have no premium plugin to install.
    private static function HasPaidKey()
    {
        if (!KeyController::HasRegisteredKey()) {
            return false;
        }
        $status = KeyController::GetKeyStatus();
        return isset($status['type']) && in_array($status['type'], array(KeyType::PREMIUM, KeyType::ADDONS, KeyType::STANDARD), true);
    }

    public static function GetState()
    {
        if (self::HasPaidKey() && KeyController::HasValidKey()) {
            return self::STATE_SETUP;
        }
        return self::STATE_SALES;
    }

    /**
     * The premium plugin's file relative to the plugins folder when it is installed
     * but not active, false otherwise.
     */
    public static function GetInstalledPremiumPlugin()
    {
        if (!function_exists('get_plugins')) {
            require_once ABSPATH . 'wp-admin/includes/plugin.php';
        }
        foreach (array_keys(get_plugins()) as $plugin_file) {
            if (basename($plugin_file) === self::PREMIUM_PLUGIN_FILE) {
                return $plugin_file;
            }
        }
        return false;
    }

    private function GetSettingsLicenseUrl()
    {
        return admin_url('admin.php?page=' . DashboardController::SETTINGS . '#license');
    }

    private function GetAccountUrl()
    {
        return AdminLinkUtil::GetLink(AdminLinkSource::PREMIUM_PAGE, array('url' => PremiumPlans::ACCOUNT_URL));
    }

    private function GetSupportUrl()
    {
        return AdminLinkUtil::GetLink(AdminLinkSource::PREMIUM_PAGE, array('url' => 'https://superbthemes.com/contact/'));
    }

    /* -------------------------------------------------------------------------
     * Plans and checkout
     * ---------------------------------------------------------------------- */

    private function RenderSales()
    {
        $default_term = PremiumPlans::TERM_YEARLY;
        $tiers = PremiumPlans::GetWebsiteTiers();
        $default_websites = $tiers[0];
?>
        <div class="sba-premium" data-sba-premium data-state="<?php echo esc_attr(self::STATE_SALES); ?>" data-term="<?php echo esc_attr($default_term); ?>">

            <?php $this->RenderKeyIssue(); ?>
            <?php $this->RenderFreeKeyNotice(); ?>

            <header class="sba-premium-hero">
                <span class="sba-premium-eyebrow">
                    <?php $this->CrownIcon(); ?>
                    <?php echo esc_html__('Superb Addons Premium', 'superb-blocks'); ?>
                </span>
                <h1 class="sba-premium-hero-title">
                    <?php
                    echo wp_kses(
                        sprintf(
                            /* translators: %s: the plugin name, Superb Addons */
                            __('Unlock everything in %s', 'superb-blocks'),
                            '<span class="sba-premium-gradient-text">Superb Addons</span>'
                        ),
                        array('span' => array('class' => true))
                    );
                    ?>
                </h1>
                <p class="sba-premium-hero-text"><?php echo esc_html__('Multi-step forms, smart popups, premium designs and advanced controls on every block. Or go all in with SuperbThemes Premium and get every theme and plugin we make.', 'superb-blocks'); ?></p>
                <ul class="sba-premium-trust">
                    <li>
                        <span class="sba-premium-stars" aria-hidden="true">
                            <?php for ($i = 0; $i < 5; $i++) : ?>
                                <svg width="16" height="16" viewBox="0 0 256 256" fill="currentColor"><path d="M234.29,114.85l-45,38.83L203,211.75a16.4,16.4,0,0,1-24.5,17.82L128,198.49,77.47,229.57A16.4,16.4,0,0,1,53,211.75l13.76-58.07-45-38.83A16.46,16.46,0,0,1,31.08,86l59-4.76,22.76-55.08a16.36,16.36,0,0,1,30.27,0l22.75,55.08,59,4.76a16.46,16.46,0,0,1,9.37,28.86Z"></path></svg>
                            <?php endfor; ?>
                        </span>
                        <?php echo esc_html__('Rated 4.9 out of 5', 'superb-blocks'); ?>
                    </li>
                    <li>
                        <?php $this->ShieldIcon(); ?>
                        <?php echo esc_html__('14-day money-back guarantee', 'superb-blocks'); ?>
                    </li>
                    <li>
                        <svg width="18" height="18" viewBox="0 0 256 256" fill="currentColor" aria-hidden="true"><path d="M117.25,157.92a60,60,0,1,0-66.5,0A95.83,95.83,0,0,0,3.53,195.63a8,8,0,1,0,13.4,8.74,80,80,0,0,1,134.14,0,8,8,0,0,0,13.4-8.74A95.83,95.83,0,0,0,117.25,157.92ZM40,108a44,44,0,1,1,44,44A44.05,44.05,0,0,1,40,108Zm210.14,98.7a8,8,0,0,1-11.07-2.33A79.83,79.83,0,0,0,172,168a8,8,0,0,1,0-16,44,44,0,1,0-16.34-84.87,8,8,0,1,1-5.94-14.85,60,60,0,0,1,55.53,105.64,95.83,95.83,0,0,1,47.22,37.71A8,8,0,0,1,250.14,206.7Z"></path></svg>
                        <?php echo esc_html__('1+ million users', 'superb-blocks'); ?>
                    </li>
                </ul>
            </header>

            <section class="sba-premium-pricing" id="plans" aria-label="<?php echo esc_attr__('Plans', 'superb-blocks'); ?>">

                <?php $this->RenderCheckoutBanner(); ?>

                <div class="sba-premium-controls">
                    <div class="sba-premium-control">
                        <span class="sba-premium-control-label" id="sba-premium-term-label"><?php echo esc_html__('Term', 'superb-blocks'); ?></span>
                        <div class="sba-premium-segmented" role="radiogroup" aria-labelledby="sba-premium-term-label">
                            <label class="sba-premium-segment">
                                <input type="radio" name="sba-premium-term" value="<?php echo esc_attr(PremiumPlans::TERM_YEARLY); ?>" checked />
                                <span><?php echo esc_html__('Yearly', 'superb-blocks'); ?></span>
                            </label>
                            <label class="sba-premium-segment">
                                <input type="radio" name="sba-premium-term" value="<?php echo esc_attr(PremiumPlans::TERM_LIFETIME); ?>" />
                                <span><?php echo esc_html__('Lifetime', 'superb-blocks'); ?></span>
                            </label>
                        </div>
                    </div>
                    <div class="sba-premium-control">
                        <label class="sba-premium-control-label" for="sba-premium-websites"><?php echo esc_html__('Websites', 'superb-blocks'); ?></label>
                        <div class="sba-premium-select">
                            <select id="sba-premium-websites">
                                <?php foreach ($tiers as $websites) : ?>
                                    <option value="<?php echo esc_attr($websites); ?>" <?php selected($websites, $default_websites); ?>><?php echo esc_html(PremiumPlans::FormatWebsites($websites)); ?></option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                    </div>
                </div>

                <div class="sba-premium-plans">
                    <?php
                    $this->RenderFreeCard();
                    $this->RenderPlanCard(
                        PremiumPlans::PLAN_ADDONS,
                        __('Superb Addons Premium', 'superb-blocks'),
                        __('Every premium feature of this plugin.', 'superb-blocks'),
                        __('Get Started', 'superb-blocks'),
                        $default_term,
                        $default_websites
                    );
                    $this->RenderPlanCard(
                        PremiumPlans::PLAN_BUNDLE,
                        __('SuperbThemes Premium', 'superb-blocks'),
                        __('Every theme and plugin we make.', 'superb-blocks'),
                        __('Get Premium', 'superb-blocks'),
                        $default_term,
                        $default_websites
                    );
                    ?>
                </div>

                <?php // Said again where the choice is made: the one in the header is three screens up by now. ?>
                <p class="sba-premium-pricing-guarantee">
                    <?php $this->ShieldIcon(); ?>
                    <?php echo esc_html__('14-day money-back guarantee', 'superb-blocks'); ?>
                </p>
                <p class="sba-premium-pricing-note">
                    <?php echo esc_html__('Prices in USD. Checkout opens in a new tab on superbthemes.com and shows your local currency and any taxes.', 'superb-blocks'); ?>
                </p>
                <p class="sba-premium-pricing-key">
                    <?php echo esc_html__('Already purchased?', 'superb-blocks'); ?>
                    <button type="button" class="sba-premium-link" data-sba-open-license><?php echo esc_html__('Enter your license key', 'superb-blocks'); ?></button>
                </p>

                <?php $this->RenderCompareTable($default_term, $default_websites); ?>
            </section>

            <section class="sba-premium-section" id="features">
                <div class="sba-premium-section-head">
                    <h2 class="sba-premium-section-title"><?php echo esc_html__('What Premium adds to Superb Addons', 'superb-blocks'); ?></h2>
                    <p class="sba-premium-section-text"><?php echo esc_html__('Everything you use today stays free. Premium adds the advanced options on top.', 'superb-blocks'); ?></p>
                </div>
                <div class="sba-premium-feature-grid">
                    <?php foreach (PremiumPlans::GetAddonsFeatures() as $feature) : ?>
                        <div class="sba-premium-feature">
                            <img class="sba-premium-feature-icon" src="<?php echo esc_url(SUPERBADDONS_ASSETS_PATH . '/img/' . $feature['icon']); ?>" alt="" aria-hidden="true" width="28" height="28" />
                            <h3 class="sba-premium-feature-title"><?php echo esc_html($feature['title']); ?></h3>
                            <p class="sba-premium-feature-text"><?php echo esc_html($feature['text']); ?></p>
                        </div>
                    <?php endforeach; ?>
                </div>
                <p class="sba-premium-section-more"><?php echo esc_html__('Also included: collapsible mobile submenus, submenu styles, copy-to-clipboard reveal buttons, extra sorting for recent posts, and toggles that start open.', 'superb-blocks'); ?></p>
                <?php // The plans stay the main way on; the website shows each feature at work for whoever wants to see more first. ?>
                <div class="sba-premium-section-actions">
                    <a class="sba-premium-cta sba-premium-cta--inline" href="#plans"><?php echo esc_html__('See Plans', 'superb-blocks'); ?></a>
                    <a class="sba-premium-link" href="<?php echo esc_url(AdminLinkUtil::GetLink(AdminLinkSource::PREMIUM_PAGE)); ?>" target="_blank" rel="noopener" data-sba-learn-more>
                        <?php echo esc_html__('Learn more on our website', 'superb-blocks'); ?>
                        <span class="screen-reader-text"><?php echo esc_html__('(opens in a new tab)', 'superb-blocks'); ?></span>
                        <?php $this->ExternalIcon(); ?>
                    </a>
                </div>
            </section>

            <section class="sba-premium-section sba-premium-section--tinted" id="plugins">
                <div class="sba-premium-section-head">
                    <span class="sba-premium-chip">
                        <?php $this->CrownIcon(); ?>
                        <?php echo esc_html__('SuperbThemes Premium', 'superb-blocks'); ?>
                    </span>
                    <h2 class="sba-premium-section-title"><?php echo esc_html__('One license, every theme and plugin', 'superb-blocks'); ?></h2>
                    <p class="sba-premium-section-text"><?php echo esc_html__('SuperbThemes Premium includes Superb Addons Premium and everything else we make.', 'superb-blocks'); ?></p>
                </div>
                <div class="sba-premium-plugin-grid">
                    <?php $themes = PremiumPlans::GetThemes(); ?>
                    <div class="sba-premium-plugin sba-premium-plugin--wide" id="<?php echo esc_attr(PremiumPlans::THEMES_ANCHOR); ?>">
                        <img class="sba-premium-plugin-icon" src="<?php echo esc_url(PremiumPlans::GetPluginIconUrl($themes)); ?>" alt="" aria-hidden="true" width="32" height="32" />
                        <div class="sba-premium-plugin-body">
                            <h3 class="sba-premium-plugin-name"><?php echo esc_html($themes['name']); ?></h3>
                            <p class="sba-premium-plugin-text"><?php echo esc_html($themes['text']); ?></p>
                        </div>
                        <a class="sba-premium-plugin-link" href="<?php echo esc_url(PremiumPlans::GetPluginUrl($themes, AdminLinkSource::PREMIUM_PAGE)); ?>" target="_blank" rel="noopener">
                            <?php echo esc_html__('Browse themes', 'superb-blocks'); ?>
                            <span class="screen-reader-text"><?php echo esc_html__('(opens in a new tab)', 'superb-blocks'); ?></span>
                            <?php $this->ExternalIcon(); ?>
                        </a>
                    </div>
                    <?php foreach (PremiumPlans::GetPlugins(PremiumPlans::GROUP_MAIN) as $plugin) : ?>
                        <div class="sba-premium-plugin" id="plugin-<?php echo esc_attr($plugin['slug']); ?>">
                            <img class="sba-premium-plugin-icon" src="<?php echo esc_url(PremiumPlans::GetPluginIconUrl($plugin)); ?>" alt="" aria-hidden="true" width="32" height="32" />
                            <h3 class="sba-premium-plugin-name"><?php echo esc_html($plugin['name']); ?></h3>
                            <p class="sba-premium-plugin-text"><?php echo esc_html($plugin['text']); ?></p>
                            <a class="sba-premium-plugin-link" href="<?php echo esc_url(PremiumPlans::GetPluginUrl($plugin, AdminLinkSource::PREMIUM_PAGE)); ?>" target="_blank" rel="noopener">
                                <?php echo esc_html__('Learn more', 'superb-blocks'); ?>
                                <span class="screen-reader-text"><?php
                                                                    /* translators: %s: plugin name */
                                                                    echo esc_html(sprintf(__('about %s (opens in a new tab)', 'superb-blocks'), $plugin['name']));
                                                                    ?></span>
                                <?php $this->ExternalIcon(); ?>
                            </a>
                        </div>
                    <?php endforeach; ?>
                    <div class="sba-premium-plugin sba-premium-plugin--more">
                        <h3 class="sba-premium-plugin-name"><?php echo esc_html__('And there is more', 'superb-blocks'); ?></h3>
                        <ul class="sba-premium-more-list">
                            <?php foreach (PremiumPlans::GetPlugins(PremiumPlans::GROUP_UTILITY) as $plugin) : ?>
                                <li>
                                    <img src="<?php echo esc_url(PremiumPlans::GetPluginIconUrl($plugin)); ?>" alt="" aria-hidden="true" width="20" height="20" />
                                    <?php echo esc_html($plugin['name']); ?>
                                </li>
                            <?php endforeach; ?>
                        </ul>
                    </div>
                </div>
                <div class="sba-premium-section-actions">
                    <a class="sba-premium-cta sba-premium-cta--inline" href="#plans"><?php echo esc_html__('See Plans', 'superb-blocks'); ?></a>
                </div>
            </section>

            <section class="sba-premium-section" id="how-it-works">
                <div class="sba-premium-section-head">
                    <h2 class="sba-premium-section-title"><?php echo esc_html__('Up and running in three steps', 'superb-blocks'); ?></h2>
                </div>
                <ol class="sba-premium-steps">
                    <li class="sba-premium-step">
                        <span class="sba-premium-step-number" aria-hidden="true">1</span>
                        <h3 class="sba-premium-step-title"><?php echo esc_html__('Choose a plan', 'superb-blocks'); ?></h3>
                        <p class="sba-premium-step-text"><?php echo esc_html__('Checkout opens in a new tab. This page stays open and waits for you.', 'superb-blocks'); ?></p>
                    </li>
                    <li class="sba-premium-step">
                        <span class="sba-premium-step-number" aria-hidden="true">2</span>
                        <h3 class="sba-premium-step-title"><?php echo esc_html__('Enter your license key', 'superb-blocks'); ?></h3>
                        <p class="sba-premium-step-text"><?php echo esc_html__('It arrives by email and is in your SuperbThemes account. Paste it here when you come back.', 'superb-blocks'); ?></p>
                    </li>
                    <li class="sba-premium-step">
                        <span class="sba-premium-step-number" aria-hidden="true">3</span>
                        <h3 class="sba-premium-step-title"><?php echo esc_html__('Install the premium plugin', 'superb-blocks'); ?></h3>
                        <p class="sba-premium-step-text"><?php echo esc_html__('Download it from your account and upload it to this site. We show you where to click.', 'superb-blocks'); ?></p>
                    </li>
                </ol>
                <div class="sba-premium-section-actions">
                    <a class="sba-premium-cta sba-premium-cta--inline" href="#plans"><?php echo esc_html__('Choose Your Plan', 'superb-blocks'); ?></a>
                    <button type="button" class="sba-premium-link" data-sba-open-license><?php echo esc_html__('I already have a license key', 'superb-blocks'); ?></button>
                </div>
            </section>

            <?php $this->RenderLicenseDialog(); ?>
        </div>
    <?php
    }

    /**
     * The plan every site here is on. It has the rows of the cards next to it, so the three line
     * up, but nothing to press: there is nothing to buy and nothing to switch to.
     */
    private function RenderFreeCard()
    {
    ?>
        <article class="sba-premium-plan sba-premium-plan--free">
            <div class="sba-premium-plan-main">
                <div class="sba-premium-plan-head">
                    <span class="sba-premium-plan-icon" aria-hidden="true">
                        <img src="<?php echo esc_url(SUPERBADDONS_ASSETS_PATH . '/img/icon-superb.svg'); ?>" alt="" width="26" height="26" />
                    </span>
                    <div>
                        <h2 class="sba-premium-plan-name"><?php echo esc_html__('Superb Addons', 'superb-blocks'); ?></h2>
                        <p class="sba-premium-plan-tagline"><?php echo esc_html__('The plugin as you use it today.', 'superb-blocks'); ?></p>
                    </div>
                </div>
                <?php // The word where the other cards have an amount. It is the plan's name in their "Everything in Free" line and in the comparison. ?>
                <div class="sba-premium-plan-price">
                    <span class="sba-premium-plan-amount"><?php echo esc_html__('Free', 'superb-blocks'); ?></span>
                </div>
                <?php // The room the other cards give their regular price. ?>
                <p class="sba-premium-plan-anchor sba-premium-plan-anchor--none" aria-hidden="true">&nbsp;</p>
                <p class="sba-premium-plan-status">
                    <span class="sba-premium-plan-current">
                        <?php $this->CheckIcon(); ?>
                        <?php echo esc_html__('Your current plan', 'superb-blocks'); ?>
                    </span>
                </p>
                <p class="sba-premium-plan-covers"><?php echo esc_html__('No purchase needed', 'superb-blocks'); ?></p>
            </div>
            <div class="sba-premium-plan-list">
                <p class="sba-premium-plan-includes" id="sba-premium-plan-includes-free"><?php echo esc_html__('What you already have:', 'superb-blocks'); ?></p>
                <ul class="sba-premium-plan-features" aria-labelledby="sba-premium-plan-includes-free">
                    <?php foreach (PremiumPlans::GetFreeFeatures() as $feature) : ?>
                        <li>
                            <?php $this->CheckIcon(); ?>
                            <span><?php echo esc_html($feature['label']); ?></span>
                        </li>
                    <?php endforeach; ?>
                </ul>
            </div>
        </article>
    <?php
    }

    private function RenderPlanCard($plan, $name, $tagline, $cta_label, $term, $websites)
    {
        $offer = PremiumPlans::GetOffer($plan, $term, $websites);
        $is_bundle = $plan === PremiumPlans::PLAN_BUNDLE;
    ?>
        <article class="sba-premium-plan<?php echo $is_bundle ? ' sba-premium-plan--featured' : ''; ?>" data-sba-plan="<?php echo esc_attr($plan); ?>">
            <?php if ($is_bundle) : ?>
                <span class="sba-premium-plan-tag">
                    <?php echo esc_html__('Popular', 'superb-blocks'); ?>
                    <svg width="14" height="14" viewBox="0 0 256 256" fill="currentColor" aria-hidden="true"><path d="M208,144a80,80,0,0,1-160,0c0-30.57,14.42-58.26,31-80l33,32,26.27-72C159.86,41.92,208,88.15,208,144Z" opacity="0.3"></path><path d="M183.89,153.34a57.6,57.6,0,0,1-46.56,46.55A8.75,8.75,0,0,1,136,200a8,8,0,0,1-1.32-15.89c16.57-2.79,30.63-16.85,33.44-33.45a8,8,0,0,1,15.78,2.68ZM216,144a88,88,0,0,1-176,0c0-27.92,11-56.47,32.66-84.85a8,8,0,0,1,11.93-.89l24.12,23.41,22-60.41a8,8,0,0,1,12.63-3.41C165.21,36,216,84.55,216,144Zm-16,0c0-46.09-35.79-85.92-58.21-106.33L119.52,98.74a8,8,0,0,1-13.09,3L80.06,76.16C64.09,99.21,56,122,56,144a72,72,0,0,0,144,0Z"></path></svg>
                </span>
            <?php endif; ?>
            <div class="sba-premium-plan-head">
                <span class="sba-premium-plan-icon" aria-hidden="true">
                    <?php if ($is_bundle) : ?>
                        <?php $this->CrownIcon(26); ?>
                    <?php else : ?>
                        <img src="<?php echo esc_url(SUPERBADDONS_ASSETS_PATH . '/img/icon-superb.svg'); ?>" alt="" width="26" height="26" />
                    <?php endif; ?>
                </span>
                <div>
                    <h2 class="sba-premium-plan-name"><?php echo esc_html($name); ?></h2>
                    <p class="sba-premium-plan-tagline"><?php echo esc_html($tagline); ?></p>
                </div>
            </div>
            <div class="sba-premium-plan-price">
                <span class="sba-premium-plan-amount" data-sba-offer="sell"><?php echo esc_html($offer['sell']); ?></span>
                <span class="sba-premium-plan-period">
                    <span data-sba-term="<?php echo esc_attr(PremiumPlans::TERM_YEARLY); ?>"><?php echo esc_html__('per year', 'superb-blocks'); ?></span>
                    <span data-sba-term="<?php echo esc_attr(PremiumPlans::TERM_LIFETIME); ?>"><?php echo esc_html__('one-time payment', 'superb-blocks'); ?></span>
                </span>
            </div>
            <?php // Kept in the card without a regular price, so the card keeps its height and the script can bring it back. ?>
            <p class="sba-premium-plan-anchor<?php echo $offer['list'] === '' ? ' sba-premium-plan-anchor--none' : ''; ?>">
                <?php
                echo wp_kses(
                    sprintf(
                        /* translators: %s: the regular price, for example $39 */
                        __('Normally %s', 'superb-blocks'),
                        '<del data-sba-offer="list">' . esc_html($offer['list']) . '</del>'
                    ),
                    array('del' => array('data-sba-offer' => true))
                );
                ?>
                <span class="sba-premium-plan-save" data-sba-offer="save"><?php echo esc_html($offer['save']); ?></span>
            </p>
            <a class="sba-premium-cta" href="<?php echo esc_url($offer['url']); ?>" target="_blank" rel="noopener" data-sba-checkout="<?php echo esc_attr($plan); ?>">
                <span><?php echo esc_html($cta_label); ?></span>
                <span class="screen-reader-text"><?php echo esc_html__('(opens checkout in a new tab)', 'superb-blocks'); ?></span>
                <?php $this->ExternalIcon(); ?>
            </a>
            <p class="sba-premium-plan-covers">
                <?php
                echo wp_kses(
                    sprintf(
                        /* translators: %s: number of websites, for example "1 website" */
                        __('License for %s', 'superb-blocks'),
                        '<span data-sba-websites>' . esc_html(PremiumPlans::FormatWebsites($websites)) . '</span>'
                    ),
                    array('span' => array('data-sba-websites' => true))
                );
                ?>
            </p>
            <?php // What the plan builds on, above the list of what it adds. ?>
            <p class="sba-premium-plan-includes" id="<?php echo esc_attr('sba-premium-plan-includes-' . $plan); ?>">
                <?php
                if ($is_bundle) {
                    echo wp_kses(
                        sprintf(
                            /* translators: %s: name of the smaller plan, Superb Addons Premium */
                            __('Everything in %s, plus:', 'superb-blocks'),
                            '<strong>' . esc_html__('Superb Addons Premium', 'superb-blocks') . '</strong>'
                        ),
                        array('strong' => array())
                    );
                } else {
                    echo wp_kses(
                        sprintf(
                            /* translators: %s: name of the plan without a price, Free */
                            __('Everything in %s, plus:', 'superb-blocks'),
                            '<strong>' . esc_html__('Free', 'superb-blocks') . '</strong>'
                        ),
                        array('strong' => array())
                    );
                }
                ?>
            </p>
            <ul class="sba-premium-plan-features" aria-labelledby="<?php echo esc_attr('sba-premium-plan-includes-' . $plan); ?>">
                <?php foreach (PremiumPlans::GetPlanFeatures($plan) as $feature) : ?>
                    <li class="<?php echo !empty($feature['strong']) ? 'sba-premium-plan-feature--strong' : ''; ?>">
                        <?php $this->CheckIcon(); ?>
                        <span><?php echo esc_html($feature['label']); ?></span>
                    </li>
                <?php endforeach; ?>
            </ul>
        </article>
    <?php
    }

    private function RenderCompareTable($term, $websites)
    {
        $addons_offer = PremiumPlans::GetOffer(PremiumPlans::PLAN_ADDONS, $term, $websites);
        $bundle_offer = PremiumPlans::GetOffer(PremiumPlans::PLAN_BUNDLE, $term, $websites);
    ?>
        <?php // Open from the start: the comparison is part of the offer. It can still be folded away. ?>
        <details class="sba-premium-compare" open>
            <summary>
                <span class="sba-premium-compare-heading">
                    <span class="sba-premium-compare-title"><?php echo esc_html__('Compare free and premium', 'superb-blocks'); ?></span>
                    <span class="sba-premium-compare-sub"><?php echo esc_html__('Every feature, plugin and theme, side by side', 'superb-blocks'); ?></span>
                </span>
                <span class="sba-premium-compare-toggle">
                    <span class="sba-premium-compare-show"><?php echo esc_html__('Show details', 'superb-blocks'); ?></span>
                    <span class="sba-premium-compare-hide"><?php echo esc_html__('Hide details', 'superb-blocks'); ?></span>
                    <svg width="14" height="14" viewBox="0 0 256 256" fill="currentColor" aria-hidden="true"><path d="M213.66,101.66l-80,80a8,8,0,0,1-11.32,0l-80-80A8,8,0,0,1,53.66,90.34L128,164.69l74.34-74.35a8,8,0,0,1,11.32,11.32Z"></path></svg>
                </span>
            </summary>
            <div class="sba-premium-compare-wrap">
                <table class="sba-premium-compare-table">
                    <thead>
                        <tr>
                            <th scope="col"><span class="screen-reader-text"><?php echo esc_html__('Feature', 'superb-blocks'); ?></span></th>
                            <th scope="col"><?php echo esc_html__('Free', 'superb-blocks'); ?><span class="sba-premium-compare-current"><?php echo esc_html__('Your plan', 'superb-blocks'); ?></span></th>
                            <th scope="col"><?php echo esc_html__('Superb Addons Premium', 'superb-blocks'); ?></th>
                            <th scope="col" class="sba-premium-compare-featured"><?php echo esc_html__('SuperbThemes Premium', 'superb-blocks'); ?></th>
                        </tr>
                    </thead>
                    <?php // One body per group, so a group's heading belongs to its own rows only. ?>
                    <?php $compare_body_open = false; ?>
                    <?php foreach (PremiumPlans::GetCompareRows() as $row) : ?>
                        <?php if (isset($row['group']) || !$compare_body_open) : ?>
                            <?php if ($compare_body_open) : ?>
                                </tbody>
                            <?php endif; ?>
                            <tbody>
                            <?php $compare_body_open = true; ?>
                        <?php endif; ?>
                            <?php if (isset($row['group'])) : ?>
                                <tr class="sba-premium-compare-group">
                                    <th scope="rowgroup">
                                        <?php echo esc_html($row['group']); ?>
                                        <?php if (!empty($row['note'])) : ?>
                                            <span class="sba-premium-compare-group-note"><?php echo esc_html($row['note']); ?></span>
                                        <?php endif; ?>
                                    </th>
                                    <td><?php $this->CompareChip(isset($row['free']) ? $row['free'] : ''); ?></td>
                                    <td><?php $this->CompareChip(isset($row['addons']) ? $row['addons'] : ''); ?></td>
                                    <td class="sba-premium-compare-featured"><?php $this->CompareChip(isset($row['bundle']) ? $row['bundle'] : ''); ?></td>
                                </tr>
                            <?php else : ?>
                                <tr>
                                    <th scope="row">
                                        <?php echo esc_html($row['label']); ?>
                                        <?php if (!empty($row['desc'])) : ?>
                                            <span class="sba-premium-compare-desc"><?php echo esc_html($row['desc']); ?></span>
                                        <?php endif; ?>
                                    </th>
                                    <td><?php $this->CompareCell($row['free']); ?></td>
                                    <td><?php $this->CompareCell($row['addons']); ?></td>
                                    <td class="sba-premium-compare-featured"><?php $this->CompareCell($row['bundle']); ?></td>
                                </tr>
                            <?php endif; ?>
                    <?php endforeach; ?>
                    <?php if ($compare_body_open) : ?>
                        </tbody>
                    <?php endif; ?>
                    <tfoot>
                        <tr>
                            <th scope="row"><span class="screen-reader-text"><?php echo esc_html__('Choose a plan', 'superb-blocks'); ?></span></th>
                            <td></td>
                            <td data-sba-plan="<?php echo esc_attr(PremiumPlans::PLAN_ADDONS); ?>">
                                <a class="sba-premium-cta sba-premium-cta--small sba-premium-cta--outline" href="<?php echo esc_url($addons_offer['url']); ?>" target="_blank" rel="noopener" data-sba-checkout="<?php echo esc_attr(PremiumPlans::PLAN_ADDONS); ?>">
                                    <span><?php echo esc_html__('Get Started', 'superb-blocks'); ?></span>
                                    <span class="screen-reader-text"><?php echo esc_html__('(opens checkout in a new tab)', 'superb-blocks'); ?></span>
                                    <?php $this->ExternalIcon(); ?>
                                </a>
                            </td>
                            <td class="sba-premium-compare-featured" data-sba-plan="<?php echo esc_attr(PremiumPlans::PLAN_BUNDLE); ?>">
                                <a class="sba-premium-cta sba-premium-cta--small" href="<?php echo esc_url($bundle_offer['url']); ?>" target="_blank" rel="noopener" data-sba-checkout="<?php echo esc_attr(PremiumPlans::PLAN_BUNDLE); ?>">
                                    <span><?php echo esc_html__('Get Premium', 'superb-blocks'); ?></span>
                                    <span class="screen-reader-text"><?php echo esc_html__('(opens checkout in a new tab)', 'superb-blocks'); ?></span>
                                    <?php $this->ExternalIcon(); ?>
                                </a>
                            </td>
                        </tr>
                    </tfoot>
                </table>
            </div>
        </details>
    <?php
    }

    private function CompareCell($cell)
    {
        if ($cell === true) {
            $this->CheckIcon();
            echo '<span class="screen-reader-text">' . esc_html__('Included', 'superb-blocks') . '</span>';
            return;
        }
        if ($cell === false || $cell === '') {
            echo '<span class="sba-premium-compare-none" aria-hidden="true">&ndash;</span>';
            echo '<span class="screen-reader-text">' . esc_html__('Not included', 'superb-blocks') . '</span>';
            return;
        }
        echo '<span class="sba-premium-compare-value">' . esc_html($cell) . '</span>';
    }

    private function CompareChip($text)
    {
        if ($text === '') {
            return;
        }
        echo '<span class="sba-premium-compare-chip">' . esc_html($text) . '</span>';
    }

    // Shown by the script after a checkout button was used: this page waits for the buyer.
    private function RenderCheckoutBanner()
    {
    ?>
        <div class="sba-premium-banner" data-sba-banner hidden>
            <span class="sba-premium-banner-pulse" aria-hidden="true"></span>
            <div class="sba-premium-banner-body">
                <strong class="sba-premium-banner-title"><?php echo esc_html__('Checkout is open in another tab', 'superb-blocks'); ?></strong>
                <span class="sba-premium-banner-text"><?php echo esc_html__('Finish your purchase there, then come back here to enter your license key.', 'superb-blocks'); ?></span>
            </div>
            <div class="sba-premium-banner-actions">
                <button type="button" class="sba-premium-cta sba-premium-cta--small" data-sba-open-license><?php echo esc_html__('Enter License Key', 'superb-blocks'); ?></button>
                <a class="sba-premium-link" href="#plans" target="_blank" rel="noopener" data-sba-reopen data-sba-checkout="reopen"><?php echo esc_html__('Reopen checkout', 'superb-blocks'); ?></a>
                <button type="button" class="sba-premium-banner-close" data-sba-dismiss aria-label="<?php echo esc_attr__('Dismiss', 'superb-blocks'); ?>">
                    <svg width="16" height="16" viewBox="0 0 24 24" fill="none" aria-hidden="true"><path d="M6 6l12 12M6 18L18 6" stroke="currentColor" stroke-width="2" stroke-linecap="round" /></svg>
                </button>
            </div>
        </div>
    <?php
    }

    // Opened by the script: when the buyer comes back from checkout, and from the "license key" links.
    private function RenderLicenseDialog()
    {
    ?>
        <div class="sba-premium-dialog" data-sba-dialog hidden>
            <div class="sba-premium-dialog-backdrop" data-sba-dialog-close></div>
            <div class="sba-premium-dialog-panel" role="dialog" aria-modal="true" aria-labelledby="sba-premium-dialog-title" tabindex="-1">
                <button type="button" class="sba-premium-dialog-close" data-sba-dialog-close aria-label="<?php echo esc_attr__('Close', 'superb-blocks'); ?>">
                    <svg width="18" height="18" viewBox="0 0 24 24" fill="none" aria-hidden="true"><path d="M6 6l12 12M6 18L18 6" stroke="currentColor" stroke-width="2" stroke-linecap="round" /></svg>
                </button>

                <div class="sba-premium-dialog-view" data-sba-view="form">
                    <span class="sba-premium-dialog-icon" aria-hidden="true"><?php $this->CrownIcon(28); ?></span>
                    <h2 class="sba-premium-dialog-title" id="sba-premium-dialog-title">
                        <span data-sba-mode="return"><?php echo esc_html__('Welcome back! Did your purchase go through?', 'superb-blocks'); ?></span>
                        <span data-sba-mode="manual"><?php echo esc_html__('Enter your license key', 'superb-blocks'); ?></span>
                    </h2>
                    <p class="sba-premium-dialog-text"><?php echo esc_html__('Your license key is in your order confirmation email and on the License page of your SuperbThemes account.', 'superb-blocks'); ?></p>

                    <form class="sba-premium-dialog-form" data-sba-license-form novalidate>
                        <label class="sba-premium-dialog-label" for="sba-premium-license-input"><?php echo esc_html__('License key', 'superb-blocks'); ?></label>
                        <input class="sba-premium-dialog-input" id="sba-premium-license-input" type="text" inputmode="text" autocomplete="off" autocapitalize="characters" spellcheck="false" placeholder="XXXXX-XXXXX-XXXXX-XXXXX" aria-describedby="sba-premium-license-error" />
                        <p class="sba-premium-dialog-error" id="sba-premium-license-error" role="alert" hidden></p>
                        <button type="submit" class="sba-premium-cta sba-premium-cta--block" data-sba-license-submit disabled>
                            <span class="sba-premium-cta-label"><?php echo esc_html__('Activate License', 'superb-blocks'); ?></span>
                            <span class="sba-premium-cta-busy" aria-hidden="true"></span>
                        </button>
                    </form>

                    <p class="sba-premium-dialog-next">
                        <svg width="16" height="16" viewBox="0 0 256 256" fill="currentColor" aria-hidden="true"><path d="M128,24A104,104,0,1,0,232,128,104.11,104.11,0,0,0,128,24Zm0,192a88,88,0,1,1,88-88A88.1,88.1,0,0,1,128,216Zm16-40a8,8,0,0,1-8,8,16,16,0,0,1-16-16V128a8,8,0,0,1,0-16,16,16,0,0,1,16,16v40A8,8,0,0,1,144,176ZM112,84a12,12,0,1,1,12,12A12,12,0,0,1,112,84Z"></path></svg>
                        <?php echo esc_html__('Next, we help you install the SuperbThemes Premium plugin.', 'superb-blocks'); ?>
                    </p>

                    <div class="sba-premium-dialog-footer">
                        <button type="button" class="sba-premium-link sba-premium-link--muted" data-sba-not-yet>
                            <span data-sba-mode="return"><?php echo esc_html__('I have not purchased yet', 'superb-blocks'); ?></span>
                            <span data-sba-mode="manual"><?php echo esc_html__('Cancel', 'superb-blocks'); ?></span>
                        </button>
                        <a class="sba-premium-link" href="<?php echo esc_url($this->GetAccountUrl()); ?>" target="_blank" rel="noopener">
                            <?php echo esc_html__('Open my account', 'superb-blocks'); ?>
                            <span class="screen-reader-text"><?php echo esc_html__('(opens in a new tab)', 'superb-blocks'); ?></span>
                            <?php $this->ExternalIcon(); ?>
                        </a>
                    </div>
                </div>

                <div class="sba-premium-dialog-view" data-sba-view="done" hidden>
                    <span class="sba-premium-dialog-icon sba-premium-dialog-icon--success" aria-hidden="true">
                        <svg width="30" height="30" viewBox="0 0 24 24" fill="none"><path d="M5 12.5l4.5 4.5L19 7.5" stroke="currentColor" stroke-width="2.5" stroke-linecap="round" stroke-linejoin="round" /></svg>
                    </span>
                    <h2 class="sba-premium-dialog-title"><?php echo esc_html__('License activated', 'superb-blocks'); ?></h2>
                    <p class="sba-premium-dialog-text" role="status"><?php echo esc_html__('One moment while we get your next step ready.', 'superb-blocks'); ?></p>
                </div>
            </div>
        </div>
    <?php
    }

    // A paid key that stopped working: the license settings say why and what to do.
    private function RenderKeyIssue()
    {
        if (!$this->KeyHasIssue) {
            return;
        }
    ?>
        <div class="sba-premium-notice">
            <img src="<?php echo esc_url(SUPERBADDONS_ASSETS_PATH . '/img/color-warning-octagon.svg'); ?>" alt="" aria-hidden="true" width="24" height="24" />
            <p><?php echo esc_html__('There is a problem with the license key on this site, so premium features are locked.', 'superb-blocks'); ?></p>
            <a class="superbaddons-element-button superbaddons-element-m0" href="<?php echo esc_url($this->GetSettingsLicenseUrl()); ?>"><?php echo esc_html__('Check License', 'superb-blocks'); ?></a>
        </div>
    <?php
    }

    // A free license key is accepted by the dialog, but this page stays as it is. The script shows
    // this once, right after such a key was added there, so the page does not come back unexplained.
    private function RenderFreeKeyNotice()
    {
        if (!KeyController::HasRegisteredKey() || self::HasPaidKey()) {
            return;
        }
    ?>
        <div class="sba-premium-notice sba-premium-notice--info" data-sba-free-key role="status" hidden>
            <svg width="22" height="22" viewBox="0 0 256 256" fill="currentColor" aria-hidden="true"><path d="M128,24A104,104,0,1,0,232,128,104.11,104.11,0,0,0,128,24Zm0,192a88,88,0,1,1,88-88A88.1,88.1,0,0,1,128,216Zm16-40a8,8,0,0,1-8,8,16,16,0,0,1-16-16V128a8,8,0,0,1,0-16,16,16,0,0,1,16,16v40A8,8,0,0,1,144,176ZM112,84a12,12,0,1,1,12,12A12,12,0,0,1,112,84Z"></path></svg>
            <p><?php echo esc_html__('That license key was added, but it is a free license and does not include premium features. The key for a purchase is in your order confirmation email.', 'superb-blocks'); ?></p>
            <button type="button" class="superbaddons-element-button superbaddons-element-m0" data-sba-open-license><?php echo esc_html__('Enter Another Key', 'superb-blocks'); ?></button>
        </div>
    <?php
    }

    /* -------------------------------------------------------------------------
     * License active, premium plugin missing
     * ---------------------------------------------------------------------- */

    private function RenderSetup()
    {
        $installed_plugin = self::GetInstalledPremiumPlugin();
        $can_activate = $installed_plugin && current_user_can('activate_plugin', $installed_plugin);
        $can_install = current_user_can('install_plugins');
        $upload_url = is_multisite() ? network_admin_url('plugin-install.php?tab=upload') : admin_url('plugin-install.php?tab=upload');
    ?>
        <div class="sba-premium sba-premium--setup" data-sba-premium data-state="<?php echo esc_attr(self::STATE_SETUP); ?>">
            <header class="sba-premium-hero sba-premium-hero--setup">
                <span class="sba-premium-setup-badge" aria-hidden="true">
                    <svg width="30" height="30" viewBox="0 0 24 24" fill="none"><path d="M5 12.5l4.5 4.5L19 7.5" stroke="currentColor" stroke-width="2.5" stroke-linecap="round" stroke-linejoin="round" /></svg>
                </span>
                <span class="sba-premium-eyebrow sba-premium-eyebrow--success">
                    <?php
                    /* translators: %s: license type, for example "Premium License" */
                    echo esc_html(sprintf(__('%s active', 'superb-blocks'), KeyController::GetCurrentKeyTypeLabel()));
                    ?>
                </span>
                <?php if ($installed_plugin) : ?>
                    <h1 class="sba-premium-hero-title"><?php echo esc_html__('One step left: activate the premium plugin', 'superb-blocks'); ?></h1>
                    <p class="sba-premium-hero-text"><?php echo esc_html__('Your license key is active and the SuperbThemes Premium plugin is installed, but it is not active yet. Everything in your license unlocks as soon as it is.', 'superb-blocks'); ?></p>
                <?php else : ?>
                    <h1 class="sba-premium-hero-title"><?php echo esc_html__('One step left: install the premium plugin', 'superb-blocks'); ?></h1>
                    <p class="sba-premium-hero-text"><?php echo esc_html__('Your license key is active, but the SuperbThemes Premium plugin is not on this site yet. Everything in your license unlocks as soon as it is installed.', 'superb-blocks'); ?></p>
                <?php endif; ?>
            </header>

            <ol class="sba-premium-setup">
                <li class="sba-premium-setup-step sba-premium-setup-step--done">
                    <span class="sba-premium-setup-marker" aria-hidden="true">
                        <svg width="16" height="16" viewBox="0 0 24 24" fill="none"><path d="M5 12.5l4.5 4.5L19 7.5" stroke="currentColor" stroke-width="3" stroke-linecap="round" stroke-linejoin="round" /></svg>
                    </span>
                    <div class="sba-premium-setup-body">
                        <h2 class="sba-premium-setup-title"><?php echo esc_html__('License key added', 'superb-blocks'); ?></h2>
                        <p class="sba-premium-setup-text"><?php echo esc_html__('Done. You can manage it under Settings at any time.', 'superb-blocks'); ?></p>
                    </div>
                </li>

                <?php if ($installed_plugin) : ?>
                    <li class="sba-premium-setup-step sba-premium-setup-step--current">
                        <span class="sba-premium-setup-marker" aria-hidden="true">2</span>
                        <div class="sba-premium-setup-body">
                            <h2 class="sba-premium-setup-title"><?php echo esc_html__('Activate the SuperbThemes Premium plugin', 'superb-blocks'); ?></h2>
                            <p class="sba-premium-setup-text"><?php echo esc_html__('The plugin is already installed on this site. It only needs to be activated.', 'superb-blocks'); ?></p>
                            <?php if ($can_activate) : ?>
                                <a class="sba-premium-cta sba-premium-cta--inline" href="<?php echo esc_url(wp_nonce_url(admin_url('plugins.php?action=activate&plugin=' . rawurlencode($installed_plugin)), 'activate-plugin_' . $installed_plugin)); ?>"><?php echo esc_html__('Activate Plugin', 'superb-blocks'); ?></a>
                            <?php else : ?>
                                <p class="sba-premium-setup-hint"><?php echo esc_html__('Your account cannot activate plugins on this site. Ask an administrator to activate SuperbThemes Premium.', 'superb-blocks'); ?></p>
                            <?php endif; ?>
                        </div>
                    </li>
                <?php else : ?>
                    <li class="sba-premium-setup-step sba-premium-setup-step--current">
                        <span class="sba-premium-setup-marker" aria-hidden="true">2</span>
                        <div class="sba-premium-setup-body">
                            <h2 class="sba-premium-setup-title"><?php echo esc_html__('Download the plugin from your account', 'superb-blocks'); ?></h2>
                            <p class="sba-premium-setup-text"><?php echo esc_html__('Log in to your SuperbThemes account and download the SuperbThemes Premium plugin. It is a .zip file. Leave it zipped.', 'superb-blocks'); ?></p>
                            <a class="sba-premium-cta sba-premium-cta--inline" href="<?php echo esc_url($this->GetAccountUrl()); ?>" target="_blank" rel="noopener">
                                <span><?php echo esc_html__('Open My Account', 'superb-blocks'); ?></span>
                                <span class="screen-reader-text"><?php echo esc_html__('(opens in a new tab)', 'superb-blocks'); ?></span>
                                <?php $this->ExternalIcon(); ?>
                            </a>
                        </div>
                    </li>
                    <li class="sba-premium-setup-step">
                        <span class="sba-premium-setup-marker" aria-hidden="true">3</span>
                        <div class="sba-premium-setup-body">
                            <h2 class="sba-premium-setup-title"><?php echo esc_html__('Upload and activate it', 'superb-blocks'); ?></h2>
                            <?php if ($can_install) : ?>
                                <p class="sba-premium-setup-text"><?php echo esc_html__('On the upload page, click Choose File and pick the .zip file. Click Install Now, then Activate.', 'superb-blocks'); ?></p>
                                <a class="superbaddons-element-button superbaddons-element-m0" href="<?php echo esc_url($upload_url); ?>"><?php echo esc_html__('Open the Upload Page', 'superb-blocks'); ?></a>
                            <?php else : ?>
                                <p class="sba-premium-setup-text"><?php echo esc_html__('Plugins are uploaded under Plugins, Add Plugin, Upload Plugin.', 'superb-blocks'); ?></p>
                                <p class="sba-premium-setup-hint"><?php echo esc_html__('Your account cannot install plugins on this site. Ask an administrator or your hosting company to upload the file for you.', 'superb-blocks'); ?></p>
                            <?php endif; ?>
                        </div>
                    </li>
                <?php endif; ?>
            </ol>

            <?php if (!$installed_plugin) : ?>
                <div class="sba-premium-help">
                    <h2 class="sba-premium-help-title"><?php echo esc_html__('Something went wrong?', 'superb-blocks'); ?></h2>
                    <details>
                        <summary><?php echo esc_html__('The package could not be installed. The theme is missing the style.css stylesheet.', 'superb-blocks'); ?></summary>
                        <p><?php echo esc_html__('The file was uploaded under Appearance, Themes. It is a plugin: upload it under Plugins, Add Plugin, Upload Plugin instead.', 'superb-blocks'); ?></p>
                    </details>
                    <details>
                        <summary><?php echo esc_html__('I have a folder instead of a .zip file', 'superb-blocks'); ?></summary>
                        <p><?php echo esc_html__('Your browser unzipped the download. Compress the folder into a .zip file again, then upload that file.', 'superb-blocks'); ?></p>
                    </details>
                    <details>
                        <summary><?php echo esc_html__('The uploaded file exceeds the upload_max_filesize directive in php.ini', 'superb-blocks'); ?></summary>
                        <p><?php echo esc_html__('Your hosting company limits the size of uploads. Ask them to raise the limit, then upload the file again.', 'superb-blocks'); ?></p>
                    </details>
                </div>
            <?php endif; ?>

            <p class="sba-premium-setup-footer">
                <?php echo esc_html__('Need a hand?', 'superb-blocks'); ?>
                <a class="sba-premium-link" href="<?php echo esc_url($this->GetSupportUrl()); ?>" target="_blank" rel="noopener"><?php echo esc_html__('Contact support', 'superb-blocks'); ?></a>
                <span aria-hidden="true">&middot;</span>
                <a class="sba-premium-link" href="<?php echo esc_url($this->GetSettingsLicenseUrl()); ?>"><?php echo esc_html__('Manage license', 'superb-blocks'); ?></a>
            </p>
        </div>
    <?php
    }

    /* -------------------------------------------------------------------------
     * Icons
     * ---------------------------------------------------------------------- */

    private function CrownIcon($size = 18)
    {
    ?>
        <svg width="<?php echo esc_attr($size); ?>" height="<?php echo esc_attr($size); ?>" viewBox="0 0 32 32" fill="none" aria-hidden="true">
            <path opacity="0.2" d="M29.9726 10.8275L25.3476 25C25.3476 25 22.0001 23 16.0001 23C10.0001 23 6.65259 25 6.65259 25L2.02759 10.8288C1.9943 10.7324 1.99052 10.6283 2.01673 10.5298C2.04294 10.4312 2.09795 10.3427 2.17472 10.2756C2.25149 10.2085 2.34653 10.1658 2.44769 10.1531C2.54885 10.1403 2.65152 10.1579 2.74259 10.2038L9.41884 13.5313C9.53455 13.5891 9.66782 13.6011 9.79202 13.565C9.91622 13.5289 10.0222 13.4472 10.0888 13.3363L15.5601 4.25005C15.6061 4.17534 15.6704 4.11365 15.747 4.07087C15.8236 4.02808 15.9099 4.00562 15.9976 4.00562C16.0853 4.00562 16.1716 4.02808 16.2482 4.07087C16.3247 4.11365 16.3891 4.17534 16.4351 4.25005L21.9063 13.3425C21.9731 13.4529 22.0789 13.5342 22.2027 13.5703C22.3266 13.6064 22.4594 13.5947 22.5751 13.5375L29.2538 10.2075C29.3446 10.1612 29.447 10.143 29.5482 10.1552C29.6493 10.1674 29.7445 10.2094 29.8216 10.2759C29.8988 10.3425 29.9543 10.4305 29.9812 10.5287C30.0081 10.627 30.0051 10.731 29.9726 10.8275Z" fill="#FF9900" />
            <path d="M30.48 9.52371C30.2544 9.32702 29.9754 9.20181 29.6785 9.16397C29.3817 9.12614 29.0802 9.17739 28.8125 9.31121L22.5362 12.4362L17.2962 3.73246C17.1615 3.50912 16.9714 3.32437 16.7443 3.19612C16.5172 3.06788 16.2608 3.00049 16 3.00049C15.7392 3.00049 15.4828 3.06788 15.2557 3.19612C15.0286 3.32437 14.8384 3.50912 14.7037 3.73246L9.46375 12.44L3.19 9.31496C2.92292 9.18232 2.62262 9.13152 2.32678 9.16893C2.03094 9.20634 1.75274 9.33029 1.52709 9.52523C1.30143 9.72017 1.13839 9.97742 1.0584 10.2647C0.978416 10.552 0.985058 10.8565 1.07749 11.14L5.70249 25.31C5.749 25.4523 5.82688 25.5824 5.93039 25.6906C6.0339 25.7989 6.16039 25.8825 6.30054 25.9352C6.44068 25.988 6.59089 26.0087 6.74008 25.9957C6.88927 25.9826 7.03363 25.9363 7.16249 25.86C7.19374 25.8412 10.39 24 16 24C21.61 24 24.8062 25.8412 24.835 25.8587C24.9639 25.9357 25.1085 25.9827 25.2581 25.9962C25.4076 26.0097 25.5583 25.9893 25.6989 25.9366C25.8396 25.8839 25.9665 25.8002 26.0703 25.6917C26.1742 25.5832 26.2522 25.4527 26.2987 25.31L30.9237 11.1437C31.0188 10.8601 31.0274 10.5547 30.9484 10.2662C30.8694 9.9777 30.7063 9.71925 30.48 9.52371ZM24.75 23.6037C23.25 22.9675 20.26 22 16 22C11.74 22 8.74999 22.9675 7.24999 23.6037L3.33874 11.625L8.97249 14.4337C9.3135 14.6019 9.70513 14.6363 10.0702 14.5301C10.4353 14.4239 10.7474 14.1848 10.945 13.86L16 5.45746L21.055 13.8575C21.2528 14.1818 21.5646 14.4204 21.9294 14.5266C22.2941 14.6327 22.6853 14.5987 23.0262 14.4312L28.6612 11.625L24.75 23.6037Z" fill="#FF9900" />
        </svg>
    <?php
    }

    private function ShieldIcon()
    {
    ?>
        <svg class="sba-premium-shield" width="18" height="18" viewBox="0 0 256 256" fill="currentColor" aria-hidden="true">
            <path d="M208,40H48A16,16,0,0,0,32,56v56c0,52.72,25.52,84.67,46.93,102.19,23.06,18.86,46,25.26,47,25.53a8,8,0,0,0,4.2,0c1-.27,23.91-6.67,47-25.53C198.48,196.67,224,164.72,224,112V56A16,16,0,0,0,208,40Zm0,72c0,37.07-13.66,67.16-40.6,89.42A129.3,129.3,0,0,1,128,223.62a128.25,128.25,0,0,1-38.92-21.81C61.82,179.51,48,149.3,48,112l0-56,160,0ZM82.34,141.66a8,8,0,0,1,11.32-11.32L112,148.69l50.34-50.35a8,8,0,0,1,11.32,11.32l-56,56a8,8,0,0,1-11.32,0Z"></path>
        </svg>
    <?php
    }

    private function CheckIcon()
    {
    ?>
        <svg class="sba-premium-check" width="18" height="18" viewBox="0 0 24 24" fill="none" aria-hidden="true">
            <path d="M12 2a10 10 0 1 0 0 20 10 10 0 0 0 0-20Zm4.78 7.7l-5.6 6.8a1 1 0 0 1-1.5.05l-3-3.2a1 1 0 0 1 1.45-1.38l2.2 2.35 4.9-5.95a1 1 0 0 1 1.55 1.25Z" fill="currentColor" />
        </svg>
    <?php
    }

    private function ExternalIcon()
    {
    ?>
        <svg class="sba-premium-external" width="13" height="13" viewBox="0 0 24 24" fill="none" aria-hidden="true">
            <path d="M18 13v6a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2V8a2 2 0 0 1 2-2h6M15 3h6v6M10 14L21 3" stroke="currentColor" stroke-width="2.5" stroke-linecap="round" stroke-linejoin="round" />
        </svg>
<?php
    }
}
