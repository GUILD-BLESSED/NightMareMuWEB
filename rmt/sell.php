<?php
require_once 'includes/db.php';
requireLogin();

$user = $_SESSION['rmt_user'];
$msg = '';
$err = '';

// Publicar Ítem desde Banco Web
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['publish_item'])) {
    $bankId = (int)$_POST['bank_id'];
    $price = round((float)$_POST['price_points'], 2);

    if ($price < 1) {
        $err = "El precio mínimo es 1 punto.";
    } else {
        $stmt = $pdo->prepare("SELECT * FROM RMT_WebBank WHERE BankID = ? AND AccountID = ?");
        $stmt->execute([$bankId, $user]);
        $item = $stmt->fetch();

        if (!$item) {
            $err = "Ítem no encontrado en tu Banco Web.";
        } else {
            try {
                $pdo->beginTransaction();

                $pdo->prepare("DELETE FROM RMT_WebBank WHERE BankID = ?")->execute([$bankId]);

                $stmtIns = $pdo->prepare("INSERT INTO RMT_Market (SellerAccount, ListingType, ItemHex, ItemName, ItemSerial, PricePoints, DateExpires) VALUES (?, 'ITEM', ?, ?, ?, ?, DATEADD(day, ?, GETDATE()))");
                $stmtIns->execute([$user, $item['ItemHex'], $item['ItemName'], $item['ItemSerial'], $price, OFFER_DURATION_DAYS]);

                $pdo->commit();
                $msg = "¡Ítem publicado en el Mercado por {$price} puntos! (Duración: " . OFFER_DURATION_DAYS . " días).";
            } catch (Exception $e) {
                $pdo->rollBack();
                $err = $e->getMessage();
            }
        }
    }
}

// Publicar Personaje (Héroe)
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['publish_char'])) {
    $charName = trim($_POST['char_name']);
    $price = round((float)$_POST['char_price'], 2);

    if (isAccountOnline($pdo, $user)) {
        $err = "Debes estar desconectado del juego para publicar un personaje.";
    } elseif ($price < 10) {
        $err = "El precio mínimo para publicar un personaje es 10 puntos ($1 USD).";
    } else {
        // Verificar que pertenezca al usuario y no esté en guild
        $stmtC = $pdo->prepare("SELECT Name, cLevel, ResetCount FROM Character WHERE Name = ? AND AccountID = ?");
        $stmtC->execute([$charName, $user]);
        $char = $stmtC->fetch();

        $stmtG = $pdo->prepare("SELECT G_Name FROM GuildMember WHERE Name = ?");
        $stmtG->execute([$charName]);

        if (!$char) {
            $err = "Personaje no válido.";
        } elseif ($stmtG->fetch()) {
            $err = "El personaje debe salir de su Guild antes de ponerse en venta.";
        } else {
            try {
                $pdo->beginTransaction();

                // Desvincular temporalmente de AccountID (poner en cuenta escrow '_RMT_HOLD_')
                $pdo->prepare("UPDATE Character SET AccountID = '_RMT_HOLD_' WHERE Name = ?")->execute([$charName]);

                // Limpiar slot en AccountCharacter
                $stmtAc = $pdo->prepare("SELECT * FROM AccountCharacter WHERE Id = ?");
                $stmtAc->execute([$user]);
                $ac = $stmtAc->fetch();
                if ($ac) {
                    for ($i = 1; $i <= 5; $i++) {
                        if ($ac["GameID{$i}"] === $charName) {
                            $pdo->prepare("UPDATE AccountCharacter SET GameID{$i} = NULL WHERE Id = ?")->execute([$user]);
                        }
                    }
                }

                $desc = "Héroe: {$charName} (Lvl {$char['cLevel']} / Resets: {$char['ResetCount']})";
                $stmtIns = $pdo->prepare("INSERT INTO RMT_Market (SellerAccount, ListingType, ItemName, CharacterName, PricePoints, DateExpires) VALUES (?, 'CHARACTER', ?, ?, ?, DATEADD(day, ?, GETDATE()))");
                $stmtIns->execute([$user, $desc, $charName, $price, OFFER_DURATION_DAYS]);

                $pdo->commit();
                $msg = "¡Personaje {$charName} puesto en venta por {$price} puntos!";
            } catch (Exception $e) {
                $pdo->rollBack();
                $err = $e->getMessage();
            }
        }
    }
}

$bankItems = $pdo->prepare("SELECT * FROM RMT_WebBank WHERE AccountID = ?");
$bankItems->execute([$user]);
$myBank = $bankItems->fetchAll();

$charsStmt = $pdo->prepare("SELECT Name, cLevel, ResetCount FROM Character WHERE AccountID = ?");
$charsStmt->execute([$user]);
$myChars = $charsStmt->fetchAll();

$preselectBankId = (int)($_GET['bank_id'] ?? 0);
include 'includes/header.php';
?>
<?php if ($msg): ?><div class="alert alert-success"><?= htmlspecialchars($msg) ?></div><?php endif; ?>
<?php if ($err): ?><div class="alert alert-error"><?= htmlspecialchars($err) ?></div><?php endif; ?>

<div style="display:grid; grid-template-columns: 1fr 1fr; gap:20px;">
    <div class="card">
        <h2>⚔️ Vender Ítem del Banco Web</h2>
        <p style="color:#94a3b8; font-size:0.9rem; margin-bottom:12px;">Comisión del servidor al vender: <strong><?= MARKET_FEE_PERCENT ?>%</strong>. Si no se vende en <?= OFFER_DURATION_DAYS ?> días, regresa a tu Banco Web.</p>
        <form method="POST">
            <label>Selecciona el Ítem</label>
            <select name="bank_id" required>
                <option value="">-- Elige un ítem de tu Banco Web --</option>
                <?php foreach ($myBank as $b): ?>
                    <option value="<?= $b['BankID'] ?>" <?= $b['BankID']==$preselectBankId?'selected':'' ?>>
                        <?= htmlspecialchars($b['ItemName']) ?> (Serial: <?= $b['ItemSerial'] ?>)
                    </option>
                <?php endforeach; ?>
            </select>
            <label>Precio en Puntos (10 pts = $1 USD)</label>
            <input type="number" step="1" min="1" name="price_points" placeholder="Ej: 150" required>
            <button type="submit" name="publish_item" class="btn">Publicar Ítem en el Mercado</button>
        </form>
    </div>

    <div class="card">
        <h2>🧙 Vender Personaje Completo (Héroe)</h2>
        <p style="color:#94a3b8; font-size:0.9rem; margin-bottom:12px;">Se vende con todo su inventario y equipo puesto. No debe pertenecer a una Guild.</p>
        <form method="POST">
            <label>Selecciona tu Personaje</label>
            <select name="char_name" required>
                <option value="">-- Elige un personaje --</option>
                <?php foreach ($myChars as $c): ?>
                    <option value="<?= htmlspecialchars($c['Name']) ?>">
                        <?= htmlspecialchars($c['Name']) ?> (Lvl <?= $c['cLevel'] ?> | Resets: <?= $c['ResetCount'] ?>)
                    </option>
                <?php endforeach; ?>
            </select>
            <label>Precio en Puntos (10 pts = $1 USD)</label>
            <input type="number" step="1" min="10" name="char_price" placeholder="Ej: 500" required>
            <button type="submit" name="publish_char" class="btn">Publicar Personaje</button>
        </form>
    </div>
</div>
<?php include 'includes/footer.php'; ?>
