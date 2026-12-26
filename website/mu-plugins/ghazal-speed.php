<?php
/**
 * Plugin Name: Ghazal Speed
 * Description: Dequeue unused front-end assets, externalize 275KB hero SVG, and lazy-load below-fold images without breaking Digits login.
 * Version: 1.1.0
 */
defined('ABSPATH') || exit;

function ghazal_speed_is_commerce() {
    if (function_exists('is_cart') && (is_cart() || is_checkout() || is_account_page())) {
        return true;
    }
    if (function_exists('is_woocommerce') && is_woocommerce()) {
        return true;
    }
    return false;
}

function ghazal_speed_is_digits_auth() {
    if (isset($_GET['login']) || isset($_GET['signup']) || isset($_GET['register'])) {
        return true;
    }
    $uri = (string) ($_SERVER['REQUEST_URI'] ?? '');
    if (preg_match('/[?&](login|signup|register)=/i', $uri)) {
        return true;
    }
    if (preg_match('#/(my-account|account)(/|$)#i', $uri)) {
        return true;
    }
    $action = (string) ($_REQUEST['action'] ?? '');
    if ($action !== '' && strpos($action, 'digits') === 0) {
        return true;
    }
    return false;
}

function ghazal_speed_dequeue_misc() {
    if (is_admin()) {
        return;
    }
    global $wp_scripts;
    if (isset($wp_scripts->registered) && is_array($wp_scripts->registered)) {
        foreach ($wp_scripts->registered as $handle => $obj) {
            $src = isset($obj->src) ? (string) $obj->src : '';
            if ($src && strpos($src, 'themes/shokrino/assets/js/jquery.min.js') !== false) {
                wp_dequeue_script($handle);
                wp_deregister_script($handle);
            }
        }
    }
    if (!ghazal_speed_is_commerce() && !ghazal_speed_is_digits_auth()) {
        foreach ([
            'woocommerce-layout', 'woocommerce-smallscreen', 'woocommerce-general',
            'woocommerce-inline', 'wc-blocks-style', 'wc-blocks-vendors-style',
        ] as $h) {
            wp_dequeue_style($h);
        }
        foreach ([
            'woocommerce', 'wc-add-to-cart', 'wc-cart-fragments', 'sourcebuster-js',
            'wc-order-attribution',
        ] as $h) {
            wp_dequeue_script($h);
        }
    }
    remove_action('wp_head', 'print_emoji_detection_script', 7);
    remove_action('wp_print_styles', 'print_emoji_styles');
    wp_dequeue_script('wp-embed');
}

add_action('wp_enqueue_scripts', 'ghazal_speed_dequeue_misc', 99999);

add_action('template_redirect', static function () {
    if (is_admin() || wp_doing_ajax() || ghazal_speed_is_digits_auth()) {
        return;
    }
    ob_start(static function ($html) {
        if (!is_string($html) || $html === '') {
            return $html;
        }
        $html = preg_replace('#<script type="text/template" id="digits_country_list_template">.*?</script>#si', '', $html);
        $html = preg_replace('#<div id="digits_country_list_wrapper"></div>#si', '', $html);

        // Replace 275KB inline Freepik SVG with static cached SVG image (cuts homepage HTML by >55%)
        if (strpos($html, 'id="freepik_stories-education"') !== false) {
            $svg_img = '<img src="/wp-content/uploads/ghazal-hero-education.svg" alt="آموزشگاه زبان غزال شهرری" width="750" height="500" decoding="async" fetchpriority="high" style="width:100%;height:auto;max-width:750px;display:block;margin:0 auto;">';
            $html = preg_replace('#<svg\b[^>]*id="freepik_stories-education"[^>]*>.*?</svg>#si', $svg_img, $html, 1);
        }

        // Add loading="lazy" decoding="async" to below-the-fold images (keep first 3 eager for LCP)
        $img_idx = 0;
        $html = preg_replace_callback('#<img\b[^>]*>#i', static function ($m) use (&$img_idx) {
            $img_idx++;
            $tag = $m[0];
            if ($img_idx <= 3) {
                return $tag;
            }
            if (stripos($tag, 'loading=') === false) {
                $tag = preg_replace('/<img\b/i', '<img loading="lazy"', $tag, 1);
            }
            if (stripos($tag, 'decoding=') === false) {
                $tag = preg_replace('/<img\b/i', '<img decoding="async"', $tag, 1);
            }
            return $tag;
        }, $html);

        return $html;
    });
}, 2);
