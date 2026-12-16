<?php
/**
 * API Transaccional del WebShop (Season 6 Episodio 3 / SQL Server 2019)
 * - Verifica sesión activa del jugador
 * - Verifica que la cuenta no esté conectada en el juego (MEMB_STAT.ConnectStat = 0)
 * - Valida opciones y recargos contra WEB_SHOP_ITEMS en servidor (nunca confía en precio del cliente)
 * - Descuenta saldo en CashShopData (WCoinC / WCoinP / GoblinPoint) en transacción SQL
 * - Coloca el ítem de 16 bytes (32 HEX) en espacio libre del inventario principal (slots 12..75)
 * - Registra la compra en WEB_SHOP_LOGS
 */

declare(strict_types=1);
require_once __DIR__ . '/../includes/db.php';
require_once __DIR__ . '/../includes/item_hex.php';

header('Content-Type: application/json; charset=utf-8');

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    http_response_code(405);
    echo json_encode(['ok' => false, 'message' => 'Método no permitido.']);
    exit;
}

if (!isPortalModuleEnabled('webshop')) {
    http_response_code(403);
    echo json_encode(['ok' => false, 'message' => 'El WebShop está desactivado.']);
    exit;
}

$accountId = trim((string)($_SESSION['mu_user'] ?? ''));
if ($accountId === '') {
    http_response_code(401);
    echo json_encode(['ok' => false, 'message' => 'Debes iniciar sesión para comprar en el WebShop.']);
    exit;
}

$pdo = Database::getConnection();
if (!$pdo) {
    echo json_encode(['ok' => false, 'message' => 'Sin conexión a SQL Server 2019.']);
    exit;
}

$itemId   = (int)($_POST['item_id'] ?? 0);
$charName = trim((string)($_POST['character'] ?? ''));

if ($itemId <= 0 || $charName === '') {
    echo json_encode(['ok' => false, 'message' => 'Selecciona un ítem y un personaje destino.']);
    exit;
}

// Verificar si la cuenta está conectada en el juego
global $ADD_POINTS_CONFIG, $COINS_VIP_CONFIG, $DB_TABLES;
if (!empty($ADD_POINTS_CONFIG['check_online'])) {
    $stTable = $ADD_POINTS_CONFIG['memb_stat_table'] ?? 'MEMB_STAT';
    $stAcc   = $ADD_POINTS_CONFIG['memb_stat_acc_col'] ?? 'memb___id';
    $stFlag  = $ADD_POINTS_CONFIG['memb_stat_flag_col'] ?? 'ConnectStat';
    try {
        $stmtSt = $pdo->prepare("SELECT TOP 1 [{$stFlag}] FROM [{$stTable}] WHERE [{$stAcc}] = :acc");
        $stmtSt->execute([':acc' => $accountId]);
        $connStat = $stmtSt->fetchColumn();
        if ($connStat !== false && (int)$connStat === 1) {
            echo json_encode(['ok' => false, 'message' => 'Desconecta tu cuenta del juego antes de comprar o recibir ítems en el inventario.']);
            exit;
        }
    } catch (Throwable $e) {
        // Ignora si no existe MEMB_STAT
    }
}

$c = $DB_TABLES['characters'];
$coinTable  = $COINS_VIP_CONFIG['coins_table'] ?? 'CashShopData';
$coinAccCol = $COINS_VIP_CONFIG['coins_account_col'] ?? 'AccountID';

try {
    // 1. Obtener ítem de WEB_SHOP_ITEMS
    $stmtItem = $pdo->prepare("SELECT TOP 1 * FROM [dbo].[WEB_SHOP_ITEMS] WHERE [id] = :id AND [is_active] = 1");
    $stmtItem->execute([':id' => $itemId]);
    $itemRow = $stmtItem->fetch();

    if (!$itemRow) {
        echo json_encode(['ok' => false, 'message' => 'El ítem seleccionado no existe o está desactivado.']);
        exit;
    }

    $coinType = (string)($itemRow['coin_type'] ?? 'WCoinC');
    $coinCol = match ($coinType) {
        'WCoinP'      => (string)($COINS_VIP_CONFIG['wpoint_col'] ?? 'WCoinP'),
        'GoblinPoint' => (string)($COINS_VIP_CONFIG['goblin_col'] ?? 'GoblinPoint'),
        default       => (string)($COINS_VIP_CONFIG['wcoin_col'] ?? 'WCoinC'),
    };
    if ($coinCol === '') {
        $coinCol = 'WCoinC';
    }

    // 2. Calcular precio y normalizar opciones
    $excRaw = $_POST['exc'] ?? [];
    if (!is_array($excRaw)) {
        $excRaw = [];
    }

    $calc = calculateWebShopItemPrice($itemRow, [
        'level'   => $_POST['level'] ?? 0,
        'option'  => $_POST['option'] ?? 0,
        'luck'    => $_POST['luck'] ?? 0,
        'skill'   => $_POST['skill'] ?? 0,
        'exc'     => $excRaw,
        'ancient' => $_POST['ancient'] ?? 0,
        'harmony' => $_POST['harmony'] ?? 0,
        'opt380'  => $_POST['opt380'] ?? 0,
        'sockets' => $_POST['sockets'] ?? 0,
    ]);

    $totalPrice = (int)$calc['total_price'];
    $normOpts   = $calc['normalized'];

    $pdo->beginTransaction();

    // 3. Verificar personaje pertenece a la cuenta y leer Inventory en HEX
    $sqlChar = "SELECT TOP 1
                    [{$c['name']}] AS char_name,
                    master.sys.fn_varbintohexstr([Inventory]) AS inv_hex
                FROM [{$c['table']}] WITH (UPDLOCK, ROWLOCK)
                WHERE [{$c['name']}] = :cname AND [{$c['account_id']}] = :acc";
    $stmtChar = $pdo->prepare($sqlChar);
    $stmtChar->execute([
        ':cname' => $charName,
        ':acc'   => $accountId,
    ]);
    $charRow = $stmtChar->fetch();

    if (!$charRow) {
        $pdo->rollBack();
        echo json_encode(['ok' => false, 'message' => 'El personaje no pertenece a tu cuenta.']);
        exit;
    }

    $rawInvHex = (string)($charRow['inv_hex'] ?? '');
    if (str_starts_with(strtolower($rawInvHex), '0x')) {
        $rawInvHex = substr($rawInvHex, 2);
    }
    $rawInvHex = strtoupper($rawInvHex);

    if (strlen($rawInvHex) < 76 * 32) {
        $pdo->rollBack();
        echo json_encode(['ok' => false, 'message' => 'El campo Inventory del personaje no tiene longitud válida de Season 6.']);
        exit;
    }

    // 4. Verificar saldo del jugador
    $sqlBal = "SELECT TOP 1 ISNULL([{$coinCol}], 0) AS bal
               FROM [{$coinTable}] WITH (UPDLOCK, ROWLOCK)
               WHERE [{$coinAccCol}] = :acc";
    $stmtBal = $pdo->prepare($sqlBal);
    $stmtBal->execute([':acc' => $accountId]);
    $balRow = $stmtBal->fetch();
    $currentBalance = $balRow ? (int)$balRow['bal'] : 0;

    if ($currentBalance < $totalPrice) {
        $pdo->rollBack();
        echo json_encode([
            'ok' => false,
            'message' => "Saldo insuficiente en {$coinType}. Tienes {$currentBalance} y el ítem cuesta {$totalPrice}."
        ]);
        exit;
    }

    // 5. Generar hex del ítem (16 bytes) y ubicar en inventario principal (slots 12..75)
    $serialInt = getNextWebShopSerial($pdo);
    $itemHex16 = buildItemHex16($itemRow, $normOpts, $serialInt);

    $placed = placeItemInMainInventory(
        $rawInvHex,
        (int)($itemRow['width_x'] ?? 1),
        (int)($itemRow['height_y'] ?? 1),
        $itemHex16
    );

    if (!$placed) {
        $pdo->rollBack();
        echo json_encode([
            'ok' => false,
            'message' => "No hay espacio libre suficiente ({$itemRow['width_x']}x{$itemRow['height_y']}) en el inventario principal del personaje {$charName}."
        ]);
        exit;
    }

    // 6. Descontar coins (si no existe fila en CashShopData cuando totalPrice == 0, igual procede)
    if ($totalPrice > 0) {
        if ($balRow) {
            $stmtDed = $pdo->prepare("UPDATE [{$coinTable}] SET [{$coinCol}] = ISNULL([{$coinCol}], 0) - :price WHERE [{$coinAccCol}] = :acc");
            $stmtDed->execute([
                ':price' => $totalPrice,
                ':acc'   => $accountId,
            ]);
        } else {
            $pdo->rollBack();
            echo json_encode(['ok' => false, 'message' => "No se encontró registro de saldo en {$coinTable} para tu cuenta."]);
            exit;
        }
    }

    // 7. Actualizar columna VARBINARY Inventory usando CONVERT(VARBINARY(MAX), '0x...', 1)
    $newInvLiteral = '0x' . $placed['hex'];
    $sqlUpdInv = "UPDATE [{$c['table']}]
                  SET [Inventory] = CONVERT(VARBINARY(MAX), :hexval, 1)
                  WHERE [{$c['name']}] = :cname AND [{$c['account_id']}] = :acc";
    $stmtUpd = $pdo->prepare($sqlUpdInv);
    $stmtUpd->execute([
        ':hexval' => $newInvLiteral,
        ':cname'  => $charName,
        ':acc'    => $accountId,
    ]);

    // 8. Registrar log de compra
    try {
        $stmtLog = $pdo->prepare(
            "INSERT INTO [dbo].[WEB_SHOP_LOGS]
                ([account_id], [character_name], [item_id], [item_name], [coin_type], [total_price], [item_hex], [inv_slot], [created_at])
             VALUES
                (:acc, :cname, :iid, :iname, :ctype, :price, :ihex, :slot, GETDATE())"
        );
        $stmtLog->execute([
            ':acc'   => $accountId,
            ':cname' => $charName,
            ':iid'   => (int)$itemRow['id'],
            ':iname' => (string)$itemRow['item_name'],
            ':ctype' => $coinType,
            ':price' => $totalPrice,
            ':ihex'  => $itemHex16,
            ':slot'  => (int)$placed['slot'],
        ]);
    } catch (Throwable $e) {
        // No bloquear si WEB_SHOP_LOGS aún no se creó
    }

    $pdo->commit();

    $newBalance = max(0, $currentBalance - $totalPrice);

    echo json_encode([
        'ok'         => true,
        'message'    => "¡Compra exitosa! '{$itemRow['item_name']}' (+{$normOpts['level']}) enviado al inventario de {$charName} (Slot #{$placed['slot']}).",
        'coin_type'  => $coinType,
        'new_balance'=> $newBalance,
        'item_hex'   => $itemHex16,
        'slot'       => $placed['slot'],
    ]);
} catch (Throwable $e) {
    if ($pdo->inTransaction()) {
        $pdo->rollBack();
    }
    echo json_encode(['ok' => false, 'message' => 'Error en la transacción del WebShop en SQL Server.']);
}
