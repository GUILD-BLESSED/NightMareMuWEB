<?php
require_once 'includes/db.php';
requireLogin();

$user = $_SESSION['rmt_user'];
$msg = '';
$err = '';

// Verificar si el usuario está desconectado antes de mover ítems
$online = isAccountOnline($pdo, $user);

// Leer baúl desde SQL Server (CONVERT(VARCHAR(MAX), Items, 2) devuelve el string Hex exacto)
$stmtWh = $pdo->prepare("SELECT CONVERT(VARCHAR(MAX), Items, 2) AS HexItems, Money FROM warehouse WHERE AccountID = ?");
$stmtWh->execute([$user]);
$whRow = $stmtWh->fetch();

$whHex = $whRow ? strtoupper($whRow['HexItems']) : '';
$itemSize = detectWarehouseItemSize(strlen($whHex));
$totalSlots = ($whHex !== '') ? intdiv(strlen($whHex), $itemSize) : 0;

// Acción 1: Mover del Baúl del Juego -> Banco Web
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['to_web_slot'])) {
    $slot = (int)$_POST['to_web_slot'];
    if ($online) {
        $err = "⚠️ Debes salir del juego y esperar 1 minuto antes de mover ítems.";
    } elseif ($slot >= 0 && $slot < $totalSlots) {
        $itemHex = substr($whHex, $slot * $itemSize, $itemSize);
        $decoded = decodeMuItem($itemHex);
        if (!$decoded) {
            $err = "El slot seleccionado está vacío.";
        } else {
            try {
                $pdo->beginTransaction();

                // Reemplazar slot por FF...FF en el baúl
                $emptyHex = str_repeat('F', $itemSize);
                $newWhHex = substr_replace($whHex, $emptyHex, $slot * $itemSize, $itemSize);

                $stmtUpd = $pdo->prepare("UPDATE warehouse SET Items = CONVERT(VARBINARY(MAX), ?, 2) WHERE AccountID = ?");
                $stmtUpd->execute([$newWhHex, $user]);

                // Insertar en Banco Web
                $stmtIns = $pdo->prepare("INSERT INTO RMT_WebBank (AccountID, ItemHex, ItemName, ItemCategory, ItemIndex, ItemLevel, ItemSerial) VALUES (?, ?, ?, ?, ?, ?, ?)");
                $stmtIns->execute([$user, $itemHex, $decoded['name'], $decoded['category'], $decoded['index'], $decoded['level'], $decoded['serial']]);

                $pdo->commit();
                $msg = "Ítem trasladado al Banco Web correctamente.";
                $whHex = $newWhHex; // Actualizar vista
            } catch (Exception $e) {
                $pdo->rollBack();
                $err = "Error al mover ítem: " . $e->getMessage();
            }
        }
    }
}

// Acción 2: Mover del Banco Web -> Baúl del Juego
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['to_game_bankid'])) {
    $bankId = (int)$_POST['to_game_bankid'];
    if ($online) {
        $err = "⚠️ Debes salir del juego antes de enviar ítems a tu baúl.";
    } elseif ($whHex === '') {
        $err = "Aún no has abierto tu baúl dentro del juego al menos una vez.";
    } else {
        $stmtBank = $pdo->prepare("SELECT * FROM RMT_WebBank WHERE BankID = ? AND AccountID = ?");
        $stmtBank->execute([$bankId, $user]);
        $bankItem = $stmtBank->fetch();

        if ($bankItem) {
            // Buscar primer slot vacío en el baúl
            $emptySlot = -1;
            $emptyPattern = str_repeat('F', $itemSize);
            for ($i = 0; $i < $totalSlots; $i++) {
                if (substr($whHex, $i * $itemSize, $itemSize) === $emptyPattern) {
                    $emptySlot = $i;
                    break;
                }
            }

            if ($emptySlot === -1) {
                $err = "Tu baúl dentro del juego está lleno. Libera espacio primero.";
            } else {
                try {
                    $pdo->beginTransaction();

                    // Ajustar tamaño del hex si hiciera falta
                    $itemHex = str_pad(substr($bankItem['ItemHex'], 0, $itemSize), $itemSize, 'F');
                    $newWhHex = substr_replace($whHex, $itemHex, $emptySlot * $itemSize, $itemSize);

                    $pdo->prepare("UPDATE warehouse SET Items = CONVERT(VARBINARY(MAX), ?, 2) WHERE AccountID = ?")->execute([$newWhHex, $user]);
                    $pdo->prepare("DELETE FROM RMT_WebBank WHERE BankID = ?")->execute([$bankId]);

                    $pdo->commit();
                    $msg = "Ítem enviado a tu baúl del juego (Casilla #" . ($emptySlot + 1) . ").";
                    $whHex = $newWhHex;
                } catch (Exception $e) {
                    $pdo->rollBack();
                    $err = "Error al devolver ítem: " . $e->getMessage();
                }
            }
        }
    }
}

// Listar ítems actuales en el Baúl
$warehouseItems = [];
for ($i = 0; $i < $totalSlots; $i++) {
    $hex = substr($whHex, $i * $itemSize, $itemSize);
    $dec = decodeMuItem($hex);
    if ($dec) {
        $dec['slot'] = $i;
        $warehouseItems[] = $dec;
    }
}

// Listar ítems en el Banco Web
$stmtWebBank = $pdo->prepare("SELECT * FROM RMT_WebBank WHERE AccountID = ? ORDER BY BankID DESC");
$stmtWebBank->execute([$user]);
$webBankItems = $stmtWebBank->fetchAll();

include 'includes/header.php';
?>
<?php if ($online): ?>
    <div class="alert alert-warn">🔴 Tu cuenta está CONECTADA en el juego. Desconéctate para mover ítems entre el baúl y el Banco Web.</div>
<?php endif; ?>
<?php if ($msg): ?><div class="alert alert-success"><?= htmlspecialchars($msg) ?></div><?php endif; ?>
<?php if ($err): ?><div class="alert alert-error"><?= htmlspecialchars($err) ?></div><?php endif; ?>

<div style="display:grid; grid-template-columns: 1fr 1fr; gap:20px;">
    <div class="card">
        <h2>📦 Tu Baúl en el Juego (<?= $itemSize / 2 ?> Bytes detectados)</h2>
        <table>
            <thead><tr><th>Slot</th><th>Ítem</th><th>Acción</th></tr></thead>
            <tbody>
                <?php if (empty($warehouseItems)): ?>
                    <tr><td colspan="3" style="color:#64748b;">No se encontraron ítems en tu baúl.</td></tr>
                <?php else: ?>
                    <?php foreach ($warehouseItems as $wi): ?>
                    <tr>
                        <td>#<?= $wi['slot'] + 1 ?></td>
                        <td><?= htmlspecialchars($wi['name']) ?><br><small style="color:#64748b;">Serial: <?= $wi['serial'] ?></small></td>
                        <td>
                            <form method="POST">
                                <input type="hidden" name="to_web_slot" value="<?= $wi['slot'] ?>">
                                <button type="submit" class="btn btn-sm" <?= $online?'disabled':'' ?>>Pasar al Banco Web ➔</button>
                            </form>
                        </td>
                    </tr>
                    <?php endforeach; ?>
                <?php endif; ?>
            </tbody>
        </table>
    </div>

    <div class="card">
        <h2>🏦 Tu Banco Web (Listo para Vender)</h2>
        <table>
            <thead><tr><th>Ítem</th><th>Acciones</th></tr></thead>
            <tbody>
                <?php if (empty($webBankItems)): ?>
                    <tr><td colspan="2" style="color:#64748b;">Tu Banco Web está vacío.</td></tr>
                <?php else: ?>
                    <?php foreach ($webBankItems as $wb): ?>
                    <tr>
                        <td><strong><?= htmlspecialchars($wb['ItemName']) ?></strong><br><small style="color:#64748b;">Serial: <?= $wb['ItemSerial'] ?></small></td>
                        <td>
                            <a href="sell.php?bank_id=<?= $wb['BankID'] ?>" class="btn btn-sm btn-success">Vender</a>
                            <form method="POST" style="display:inline;">
                                <input type="hidden" name="to_game_bankid" value="<?= $wb['BankID'] ?>">
                                <button type="submit" class="btn btn-sm" <?= $online?'disabled':'' ?>>⬅ Al Baúl</button>
                            </form>
                        </td>
                    </tr>
                    <?php endforeach; ?>
                <?php endif; ?>
            </tbody>
        </table>
    </div>
</div>
<?php include 'includes/footer.php'; ?>
