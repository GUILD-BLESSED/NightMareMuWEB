<?php
require_once __DIR__ . '/../config/config.php';

try {
    $dsn = "sqlsrv:Server=" . DB_HOST . ";Database=" . DB_NAME . ";TrustServerCertificate=true";
    $pdo = new PDO($dsn, DB_USER, DB_PASS, [
        PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
        PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC
    ]);
} catch (PDOException $e) {
    die("<div style='background:#2b0909;color:#ff8080;padding:20px;font-family:sans-serif;'>
         <h3>Error de Conexión a SQL Server</h3>
         <p>Verifica los datos en <code>config/config.php</code> y que el driver <code>pdo_sqlsrv</code> esté activo.</p>
         <small>" . htmlspecialchars($e->getMessage()) . "</small></div>");
}

function isLoggedIn() {
    return isset($_SESSION['rmt_user']);
}

function requireLogin() {
    if (!isLoggedIn()) {
        header("Location: login.php");
        exit;
    }
}

function isAdmin() {
    return isLoggedIn() && in_array(strtolower($_SESSION['rmt_user']), array_map('strtolower', ADMIN_ACCOUNTS));
}

function getUserData($pdo, $accountId) {
    $stmt = $pdo->prepare("SELECT memb___id, memb_name, RMT_Points, RMT_Pending, RMT_Withdrawable FROM MEMB_INFO WHERE memb___id = ?");
    $stmt->execute([$accountId]);
    return $stmt->fetch();
}

function isAccountOnline($pdo, $accountId) {
    $stmt = $pdo->prepare("SELECT ConnectStat FROM MEMB_STAT WHERE memb___id = ?");
    $stmt->execute([$accountId]);
    $row = $stmt->fetch();
    return ($row && (int)$row['ConnectStat'] === 1);
}

/**
 * Auto-detecta si el baúl (warehouse) usa 16 Bytes (32 chars hex) o 32 Bytes (64 chars hex)
 * En Season 6 standard, el baúl tiene 120 slots:
 * - 120 slots * 16 bytes = 1920 bytes (3840 chars hex)
 * - 120 slots * 32 bytes = 3840 bytes (7680 chars hex)
 */
function detectWarehouseItemSize($hexLength) {
    if ($hexLength >= 7680) {
        return 64; // 32 Bytes por ítem
    }
    return 32; // 16 Bytes por ítem (Season 6 estándar)
}

/**
 * Decodificador básico de Hexadecimal de Ítem MuOnline (Season 6)
 */
function decodeMuItem($hex) {
    $hex = strtoupper(trim($hex));
    $len = strlen($hex);
    if ($len < 32 || substr($hex, 0, 32) === str_repeat('F', 32)) {
        return null; // Slot vacío
    }

    $index = hexdec(substr($hex, 0, 2));
    $optByte = hexdec(substr($hex, 2, 2));
    $durability = hexdec(substr($hex, 4, 2));
    $serial = substr($hex, 6, 8);
    $excByte = hexdec(substr($hex, 14, 2));
    $catByte = hexdec(substr($hex, 18, 2));

    $category = ($catByte >> 4) & 0x0F;
    if (($optByte & 128) == 128) {
        $index += 256;
    }

    $level = ($optByte >> 3) & 0x0F;
    $hasSkill = (($optByte >> 7) & 1) ? true : false;
    $hasLuck = (($optByte >> 2) & 1) ? true : false;
    $isExc = ($excByte > 0);

    static $itemNames = null;
    if ($itemNames === null) {
        $dictFile = __DIR__ . '/items_data.php';
        $itemNames = file_exists($dictFile) ? (require $dictFile) : [];
    }

    $key = "{$category}_{$index}";
    $baseName = $itemNames[$key] ?? "Item [Cat:{$category} ID:{$index}]";

    // En Season 6, joyas estándar (cat 14) y wings/capes (cat 12) no suelen llevar "Excellent " en su nombre base
    $allowExc = ($category < 12);
    $prefix = ($isExc && $allowExc) ? "Excellent " : "";
    $lvlStr = ($level > 0 && $category <= 12) ? " +{$level}" : "";
    $fullName = $prefix . $baseName . $lvlStr;

    return [
        'hex' => $hex,
        'category' => $category,
        'index' => $index,
        'level' => $level,
        'serial' => $serial,
        'is_exc' => $isExc,
        'name' => $fullName
    ];
}
?>
