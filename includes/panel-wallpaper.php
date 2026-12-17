<?php
/**
 * Per-user dashboard wallpaper. Username is the exact panel login.
 */

function ghazal_panel_wallpaper($username) {
    static $map = [
        '5011' => [
            'class' => 'lg-moon-5011',
            'css' => '/assets/css/teacher/moon-5011.css?v=m1',
        ],
    ];
    $key = strtolower(trim((string)$username));
    return $map[$key] ?? null;
}
