<?php

namespace SuperbAddons\Admin\Utils;

defined('ABSPATH') || exit();

use SuperbAddons\Commerce\CommerceController;
use SuperbAddons\Config\Capabilities;
use SuperbAddons\Data\Controllers\RestController;
use SuperbAddons\Gutenberg\Form\FormController;
use SuperbAddons\Gutenberg\Form\FormRegistry;

/**
 * Tells an administrator when visitors who are not logged in can't reach the plugin's public REST routes, which
 * forms and Add to Cart buttons need (a security plugin or a firewall set to block the REST API for them).
 *
 * The check runs in the administrator's browser (source_blocks/utils/visitor-rest-check.js): one request without
 * cookies to the public form nonce route, the request a visitor's browser makes before a form is sent. This class
 * gives the script the address to check and the message to show. It registers no route, takes no input, stores
 * nothing, makes no request and prints nothing on pages that visitors see.
 */
class VisitorRestCheck
{
    const SCRIPT_GLOBAL = 'superbVisitorRestCheck';

    /**
     * The message names settings of security plugins, so only administrators get it.
     */
    public static function IsAvailable()
    {
        return current_user_can(Capabilities::ADMIN);
    }

    /**
     * Whether the plugin's own screens show the message: a site with a form. In the editor the message sits on
     * the Form and Add to Cart blocks themselves.
     */
    public static function SiteHasForms()
    {
        $registry = FormRegistry::GetAll();
        return !empty($registry);
    }

    /**
     * The data for the script, or null for a user who doesn't get the message.
     *
     * @return array|null
     */
    public static function GetData()
    {
        if (!self::IsAvailable()) {
            return null;
        }
        return array(
            'url' => esc_url_raw(\get_rest_url(null, RestController::REST_NAMESPACE . FormController::NONCE_ROUTE)),
            'title' => self::GetTitle(),
            'message' => self::GetMessage(),
            'recheck' => __('Check again', 'superb-blocks'),
            'checking' => __('Checking', 'superb-blocks'),
            'okText' => __('Visitors can reach forms and Add to Cart buttons', 'superb-blocks'),
            'unknownText' => __('Could not be checked from this browser', 'superb-blocks'),
        );
    }

    /**
     * The inline script that hands the data to the check, or an empty string.
     */
    public static function GetInlineScript()
    {
        $data = self::GetData();
        if ($data === null) {
            return '';
        }
        return 'window.' . self::SCRIPT_GLOBAL . ' = ' . wp_json_encode($data, JSON_HEX_TAG) . ';';
    }

    public static function GetTitle()
    {
        return __('Forms and Add to Cart buttons do not work for visitors right now.', 'superb-blocks');
    }

    /**
     * What to change: the setting of each known plugin that explains the result, or a general line.
     */
    public static function GetMessage()
    {
        $lines = array();
        foreach (self::GetCauses() as $cause) {
            if ($cause === 'aios') {
                $lines[] = __('All-In-One Security is set to stop REST API access for visitors who are not logged in. Under WP Security > Firewall > PHP rules > WP REST API, switch on "superbaddons" in the list "Whitelist REST routes".', 'superb-blocks');
            } elseif ($cause === 'disable-rest-api') {
                $lines[] = sprintf(
                    /* translators: %s: a list of REST routes, like "/superbaddons/form/nonce, /superbaddons/form/submit" */
                    __('The Disable REST API plugin blocks the REST API for visitors who are not logged in. Under Settings > Disable REST API, choose "Unauthenticated" and allow these routes: %s.', 'superb-blocks'),
                    implode(', ', self::GetVisitorRoutes())
                );
            }
        }
        if (empty($lines)) {
            $lines[] = __('Requests from visitors who are not logged in are blocked on this site, as seen from this browser. A security plugin or a firewall usually does this: allow the REST routes that start with "superbaddons" for visitors who are not logged in.', 'superb-blocks');
        }
        return implode(' ', $lines);
    }

    /**
     * The routes a visitor's browser uses: the form's two, and the Add to Cart button's two with WooCommerce.
     * Every other route of the plugin is for logged-in users and needs no exception.
     *
     * @return string[]
     */
    public static function GetVisitorRoutes()
    {
        $routes = array(FormController::NONCE_ROUTE, FormController::SUBMIT_ROUTE);
        if (CommerceController::IsWcActive()) {
            $routes[] = CommerceController::NONCE_ROUTE;
            $routes[] = CommerceController::ADD_ROUTE;
        }
        $full = array();
        foreach ($routes as $route) {
            $full[] = '/' . RestController::REST_NAMESPACE . $route;
        }
        return $full;
    }

    /**
     * The known plugins whose settings stop the REST API for visitors on this site. Their settings are only read.
     *
     * @return string[] Any of 'aios', 'disable-rest-api'.
     */
    public static function GetCauses()
    {
        $causes = array();

        // All-In-One Security: "Disallow unauthorized REST requests", with a list of namespaces that stay open
        if (class_exists('AIO_WP_Security')) {
            $configs = get_option('aio_wp_security_configs');
            if (is_array($configs) && isset($configs['aiowps_disallow_unauthorized_rest_requests']) && '1' == $configs['aiowps_disallow_unauthorized_rest_requests']) {
                $open = isset($configs['aios_whitelisted_rest_routes']) && is_array($configs['aios_whitelisted_rest_routes']) ? $configs['aios_whitelisted_rest_routes'] : array();
                if (!in_array(RestController::REST_NAMESPACE, $open, true)) {
                    $causes[] = 'aios';
                }
            }
        }

        // Disable REST API: blocks every route for visitors unless the route is on its allow list
        if (class_exists('Disable_REST_API')) {
            $causes[] = 'disable-rest-api';
        }

        return $causes;
    }

    /**
     * The message for the plugin's own screens. It starts hidden; the script shows it when the check finds
     * visitors blocked.
     */
    public static function RenderNotice()
    {
        if (!self::IsAvailable() || !self::SiteHasForms()) {
            return;
        }
?>
        <div class="spbaddons-license-issue-wrapper spbaddons-visitor-rest-notice" hidden>
            <?php printf('<img src="%s" alt="%s"/>', esc_url(SUPERBADDONS_ASSETS_PATH . '/img/color-warning-octagon.svg'), esc_attr__("Issue Detected", "superb-blocks")); ?>
            <p><?php echo esc_html(self::GetTitle()); ?></p>
            <p class="spbaddons-visitor-rest-notice-text"><?php echo esc_html(self::GetMessage()); ?></p>
            <button type="button" class="superbaddons-element-button spbaddons-visitor-rest-recheck"><?php esc_html_e('Check again', 'superb-blocks'); ?></button>
        </div>
<?php
    }
}
