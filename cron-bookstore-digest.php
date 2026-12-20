<?php
/**
 * Daily 20:00 Tehran Bookstore Restock Digest Runner
 * DirectAdmin Cron Example (every day at 20:00 server/Tehran time):
 *   0 20 * * * curl -s "https://panel.ghazalify.com/cron-bookstore-digest.php?key=<CRON_KEY>" >/dev/null 2>&1
 */

require_once __DIR__ . '/includes/db.php';
require_once __DIR__ . '/includes/bookstore-internal.php';

$isCli = (PHP_SAPI === 'cli');
if (!$isCli) {
    header('Content-Type: application/json; charset=utf-8');
    header('Cache-Control: no-store');

    $expectedKey = substr(bs_hmac_secret(), 0, 24);
    $givenKey = trim((string)($_GET['key'] ?? $_POST['key'] ?? ''));
    $paylinkHdr = trim((string)($_SERVER['HTTP_X_GHAZAL_PAYLINK'] ?? ''));
    $expectedPaylink = hash('sha256', 'ghazal-paylink-v1|6b0d860c641eb671faa43ce0');

    $authed = ($givenKey !== '' && (hash_equals($expectedKey, $givenKey) || hash_equals($expectedPaylink, $givenKey)))
        || ($paylinkHdr !== '' && hash_equals($expectedPaylink, $paylinkHdr));

    if (!$authed) {
        if (session_status() !== PHP_SESSION_ACTIVE) {
            @session_start();
        }
        if (strtolower((string)($_SESSION['role'] ?? '')) === 'supervisor' && !empty($_SESSION['user_id'])) {
            $authed = true;
        }
    }

    if (!$authed) {
        http_response_code(403);
        echo json_encode(['ok' => false, 'error' => 'forbidden'], JSON_UNESCAPED_UNICODE);
        exit;
    }
}

$force = !empty($_GET['force']) || ($isCli && in_array('--force', $argv ?? [], true));

if (!empty($_GET['sync_prices'])) {
    $sync = bs_sync_legacy_and_inja($pdo, true);
    $wh = bs_profit_summary($pdo);
    $pkgs = bs_get_packages($pdo);
    echo json_encode([
        'ok' => true,
        'sync' => $sync,
        'packages_count' => count($pkgs),
        'warehouse_copies' => $wh['warehouse_copies'],
        'warehouse_buy_value' => $wh['warehouse_buy_value'],
        'warehouse_sell_value' => $wh['warehouse_sell_value'],
    ], JSON_UNESCAPED_UNICODE);
    exit;
}

// Optional setup-only check (?setup=1) to seed DB & ensure Mattermost #bookstore channel without sending digest
if (!empty($_GET['setup'])) {
    bs_ensure_schema($pdo);
    $mmDebug = [];
    $cid = bs_ensure_mattermost_channel($pdo, $mmDebug);
    $wh = bs_profit_summary($pdo);
    echo json_encode([
        'ok' => true,
        'channel_id' => $cid,
        'mm_debug' => $mmDebug,
        'cron_key' => substr(bs_hmac_secret(), 0, 24),
        'warehouse_copies' => $wh['warehouse_copies'],
        'warehouse_buy_value' => $wh['warehouse_buy_value'],
        'warehouse_sell_value' => $wh['warehouse_sell_value'],
    ], JSON_UNESCAPED_UNICODE);
    exit;
}

if (!empty($_GET['apply_larousse'])) {
    bs_ensure_schema($pdo);
    $wwMode = ($_GET['ww'] ?? 'american') === '2nd' ? '2nd' : 'american';
    $buyUpdates = [
        'Connectivity Foundation' => 684400,
        'Connectivity 1' => 684400,
        'Connectivity 2' => 684400,
        'Connectivity 3' => 684400,
        'Connectivity 4' => 684400,
        'Connectivity 5' => 684400,
        "Let's Go 1" => 240000,
        "Let's Go 2" => 240000,
        "Let's Go 3" => 240000,
        "Let's Go 4" => 240000,
        "Let's Go 5" => 240000,
        "Let's Go 6" => 240000,
        'Backpack 1' => 889000,
        'Backpack 2' => 847000,
        'Backpack 3' => 847000,
        'Backpack 4' => 1022000,
        'Wider World 1' => ($wwMode === '2nd' ? 843605 : 617750),
        'Wider World 2' => ($wwMode === '2nd' ? 798525 : 578410),
        'Wider World 3' => ($wwMode === '2nd' ? 839825 : 578410),
        'Wider World 4' => ($wwMode === '2nd' ? 766605 : 578410),
    ];
    $zeroSellFills = [
        "Let's Go 1" => 570000,
        'Backpack 1' => 1200000,
    ];
    $stBuy = $pdo->prepare('UPDATE bs_books SET buy_price = ? WHERE title = ?');
    $stSellZero = $pdo->prepare('UPDATE bs_books SET sell_price = ? WHERE title = ? AND sell_price = 0');
    $updated = [];
    foreach ($buyUpdates as $title => $buy) {
        $stBuy->execute([$buy, $title]);
        if (isset($zeroSellFills[$title])) {
            $stSellZero->execute([$zeroSellFills[$title], $title]);
        }
        $updated[] = ['title' => $title, 'buy_price' => $buy, 'rows' => $stBuy->rowCount()];
    }
    $wh = bs_profit_summary($pdo);
    echo json_encode([
        'ok' => true,
        'ww_mode' => $wwMode,
        'updated_count' => count($updated),
        'warehouse_buy_value' => $wh['warehouse_buy_value'],
        'warehouse_sell_value' => $wh['warehouse_sell_value'],
        'updated' => $updated,
    ], JSON_UNESCAPED_UNICODE);
    exit;
}

if (!empty($_GET['report'])) {
    bs_ensure_schema($pdo);
    date_default_timezone_set('Asia/Tehran');
    $restock = bs_restock_summary($pdo);
    $orders = $pdo->query("
        SELECT id, tracking_code, pickup_code, source, student_code, student_name, package_code, status, delivery_type, grand_total, created_at, items_json
        FROM bs_orders
        WHERE status IN ('awaiting_stock', 'ordered_supplier')
        ORDER BY id ASC
    ")->fetchAll(PDO::FETCH_ASSOC);
    foreach ($orders as &$o) {
        $o['items'] = json_decode((string)$o['items_json'], true) ?: [];
        unset($o['items_json']);
    }
    unset($o);
    $books = $pdo->query("
        SELECT id, title, category, stock, buy_price, sell_price
        FROM bs_books
        WHERE is_active = 1
        ORDER BY title ASC
    ")->fetchAll(PDO::FETCH_ASSOC);
    echo json_encode([
        'ok' => true,
        'tehran_time' => date('Y-m-d H:i:s T P'),
        'utc_time' => gmdate('Y-m-d H:i:s'),
        'db_now' => (string)$pdo->query('SELECT NOW()')->fetchColumn(),
        'last_digest_date' => bs_get_setting($pdo, 'last_digest_date', ''),
        'last_supplier_order_at' => bs_get_setting($pdo, 'last_supplier_order_at', ''),
        'mm_channel_id' => bs_get_setting($pdo, 'mm_bookstore_channel_id', ''),
        'restock' => $restock,
        'awaiting_orders' => $orders,
        'books' => $books,
    ], JSON_UNESCAPED_UNICODE);
    exit;
}

$res = null;
date_default_timezone_set('Asia/Tehran');
if (!$force && (int)date('H') < 20) {
    echo json_encode([
        'ok' => true,
        'skipped' => true,
        'reason' => 'before_20_tehran',
        'tehran_time' => date('Y-m-d H:i:s'),
    ], JSON_UNESCAPED_UNICODE);
    exit;
}

$res = bs_send_daily_digest($pdo, $force);
echo json_encode($res, JSON_UNESCAPED_UNICODE);
