<?php
/**
 * Plugin Name: Ghazal Speed
 * Description: Dequeue unused front-end assets, externalize 275KB hero SVG, and lazy-load below-fold images without breaking Digits login.
 * Version: 1.3.1
 */
defined('ABSPATH') || exit;

// Exclude above-the-fold featured images from LiteSpeed JS lazy-load & preload LCP hero image
add_filter('litespeed_media_lazy_img_excludes', static function ($list) {
    if (!is_array($list)) {
        $list = [];
    }
    $list[] = 'wp-post-image';
    $list[] = 'post-thumbnail';
    $list[] = 'ghazal-hero-education.svg';
    return array_values(array_unique($list));
}, 99);

add_filter('wp_get_attachment_image_attributes', static function ($attr, $attachment, $size) {
    if (is_admin() || !is_singular(['post', 'page'])) {
        return $attr;
    }
    $thumb_id = (int) get_post_thumbnail_id();
    if ($thumb_id > 0 && isset($attachment->ID) && (int) $attachment->ID === $thumb_id) {
        $attr['loading'] = 'eager';
        $attr['fetchpriority'] = 'high';
        $attr['decoding'] = 'async';
        $attr['data-no-lazy'] = '1';
        $attr['class'] = trim((string) ($attr['class'] ?? '') . ' skip-lazy no-lazy');
    }
    return $attr;
}, 99, 3);

add_action('wp_head', static function () {
    if (is_admin() || !is_singular(['post', 'page'])) {
        return;
    }
    $thumb_id = (int) get_post_thumbnail_id();
    if ($thumb_id > 0) {
        $url = wp_get_attachment_image_url($thumb_id, 'large');
        if (!$url) {
            $url = wp_get_attachment_image_url($thumb_id, 'full');
        }
        if ($url) {
            echo '<link rel="preload" as="image" href="' . esc_url($url) . '" fetchpriority="high">' . "\n";
        }
    }
}, 2);

// Enable Rank Math sitemap caching + LiteSpeed public cache (1h) for XML sitemaps
add_filter('rank_math/sitemap/enable_caching', '__return_true', 999);

function ghazal_speed_is_sitemap_request() {
    $uri = (string) ($_SERVER['REQUEST_URI'] ?? '');
    return (bool) preg_match('#/(sitemap_index|[a-z0-9_-]+-sitemap[0-9]*)\.xml(\?|$)#i', $uri);
}

if (ghazal_speed_is_sitemap_request() && ($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'GET' && function_exists('header_register_callback')) {
    header_register_callback(static function () {
        if (function_exists('is_user_logged_in') && is_user_logged_in()) {
            return;
        }
        if (http_response_code() !== 200) {
            return;
        }
        header_remove('Cache-Control');
        header_remove('Pragma');
        header_remove('Expires');
        header_remove('X-LiteSpeed-Cache-Control');
        header('Cache-Control: public, max-age=1800', true);
        header('X-LiteSpeed-Cache-Control: public,max-age=3600', true);
    });
}

add_action('transition_post_status', static function ($new_status, $old_status) {
    if ($new_status === 'publish' || $old_status === 'publish') {
        do_action('litespeed_purge_url', home_url('/sitemap_index.xml'));
        do_action('litespeed_purge_url', home_url('/post-sitemap.xml'));
        do_action('litespeed_purge_url', home_url('/page-sitemap.xml'));
    }
}, 20, 2);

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
    if (is_admin() || wp_doing_ajax() || ghazal_speed_is_digits_auth() || ghazal_speed_is_sitemap_request()) {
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

        // Prevent Google from using repetitive footer boilerplate as SERP sitelink snippets
        $html = preg_replace('/<footer\b(?![^>]*\bdata-nosnippet\b)/i', '<footer data-nosnippet', $html);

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
