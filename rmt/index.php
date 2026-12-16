<?php
require_once 'includes/db.php';
$msg = '';
$err = '';

// Procesar compra
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['buy_market_id'])) {
    requireLogin();
    $marketId = (int)$_POST['buy_market_id'];
    $buyer = $_SESSION['rmt_user'];

    try {
        $pdo->beginTransaction();

        $stmt = $pdo->prepare("SELECT * FROM RMT_Market WITH (UPDLOCK) WHERE MarketID = ? AND Status = 0");
        $stmt->execute([$marketId]);
        $offer = $stmt->fetch();

        if (!$offer) {
            throw new Exception("La oferta ya no está disponible.");
        }
        if (strtolower($offer['SellerAccount']) === strtolower($buyer)) {
            throw new Exception("No puedes comprar tu propia publicación.");
        }

        $buyerData = getUserData($pdo, $buyer);
        $price = (float)$offer['PricePoints'];

        if ($buyerData['RMT_Points'] < $price) {
            throw new Exception("No tienes suficientes puntos. Necesitas {$price} pts.");
        }

        // Si es personaje, verificar espacio en la cuenta del comprador y desconexión
        if ($offer['ListingType'] === 'CHARACTER') {
            if (isAccountOnline($pdo, $buyer)) {
                throw new Exception("Debes desconectarte del juego antes de comprar un personaje.");
            }
            $stmtChars = $pdo->prepare("SELECT COUNT(*) AS total FROM Character WHERE AccountID = ?");
            $stmtChars->execute([$buyer]);
            if ((int)$stmtChars->fetch()['total'] >= MAX_CHARS_PER_ACC) {
                throw new Exception("No tienes espacio libre de personajes en tu cuenta (Máx " . MAX_CHARS_PER_ACC . ").");
            }

            // Buscar slot libre en AccountCharacter (GameID1..GameID5)
            $stmtAc = $pdo->prepare("SELECT * FROM AccountCharacter WHERE Id = ?");
            $stmtAc->execute([$buyer]);
            $acRow = $stmtAc->fetch();
            $freeSlot = null;
            if ($acRow) {
                for ($i = 1; $i <= 5; $i++) {
                    if (empty($acRow["GameID{$i}"])) {
                        $freeSlot = "GameID{$i}";
                        break;
                    }
                }
            }
            if (!$freeSlot) {
                throw new Exception("No hay casilla libre en AccountCharacter para recibir el héroe.");
            }

            // Transferir personaje en Character y AccountCharacter
            $pdo->prepare("UPDATE Character SET AccountID = ? WHERE Name = ?")->execute([$buyer, $offer['CharacterName']]);
            $pdo->prepare("UPDATE AccountCharacter SET {$freeSlot} = ? WHERE Id = ?")->execute([$offer['CharacterName'], $buyer]);
        } else {
            // Transferir ítem/joya al Banco Web del comprador
            $decoded = decodeMuItem($offer['ItemHex']);
            $cat = $decoded ? $decoded['category'] : 0;
            $idx = $decoded ? $decoded['index'] : 0;
            $lvl = $decoded ? $decoded['level'] : 0;

            $stmtIns = $pdo->prepare("INSERT INTO RMT_WebBank (AccountID, ItemHex, ItemName, ItemCategory, ItemIndex, ItemLevel, ItemSerial) VALUES (?, ?, ?, ?, ?, ?, ?)");
            $stmtIns->execute([$buyer, $offer['ItemHex'], $offer['ItemName'], $cat, $idx, $lvl, $offer['ItemSerial'] ?? '00000000']);
        }

        // Descontar puntos al comprador
        $pdo->prepare("UPDATE MEMB_INFO SET RMT_Points = RMT_Points - ? WHERE memb___id = ?")->execute([$price, $buyer]);

        // Calcular comisión (10%) y enviar el 90% a Escrow (RMT_Pending) del vendedor
        $fee = round($price * (MARKET_FEE_PERCENT / 100), 2);
        $net = round($price - $fee, 2);

        $pdo->prepare("UPDATE MEMB_INFO SET RMT_Pending = RMT_Pending + ? WHERE memb___id = ?")->execute([$net, $offer['SellerAccount']]);

        // Marcar oferta como vendida
        $pdo->prepare("UPDATE RMT_Market SET Status = 1, BuyerAccount = ?, DateSold = GETDATE() WHERE MarketID = ?")->execute([$buyer, $marketId]);

        // Registrar log de Escrow (24h)
        $stmtLog = $pdo->prepare("INSERT INTO RMT_EscrowLogs (MarketID, SellerAccount, BuyerAccount, GrossPoints, FeePoints, NetPoints, ReleaseDate) VALUES (?, ?, ?, ?, ?, ?, DATEADD(hour, ?, GETDATE()))");
        $stmtLog->execute([$marketId, $offer['SellerAccount'], $buyer, $price, $fee, $net, ESCROW_HOURS]);

        $pdo->commit();
        $msg = "¡Compra exitosa! El artículo fue enviado a tu Banco Web (o lista de personajes).";
    } catch (Exception $e) {
        $pdo->rollBack();
        $err = $e->getMessage();
    }
}

$offers = $pdo->query("SELECT * FROM RMT_Market WHERE Status = 0 AND DateExpires > GETDATE() ORDER BY MarketID DESC")->fetchAll();
include 'includes/header.php';
?>
<?php if ($msg): ?><div class="alert alert-success"><?= htmlspecialchars($msg) ?></div><?php endif; ?>
<?php if ($err): ?><div class="alert alert-error"><?= htmlspecialchars($err) ?></div><?php endif; ?>

<div class="card">
    <h2>🛒 Mercado Oficial P2P (Compra y Venta Segura)</h2>
    <p style="color:#94a3b8; margin-bottom:15px;">Compra ítems, joyas y héroes con tus puntos. Lo comprado llega directo a tu Banco Web.</p>
    <table>
        <thead>
            <tr>
                <th>Tipo</th>
                <th>Artículo / Personaje</th>
                <th>Vendedor</th>
                <th>Expira</th>
                <th>Precio</th>
                <th>Acción</th>
            </tr>
        </thead>
        <tbody>
            <?php if (empty($offers)): ?>
                <tr><td colspan="6" style="text-align:center; color:#64748b;">No hay publicaciones activas en este momento.</td></tr>
            <?php else: ?>
                <?php foreach ($offers as $o): ?>
                <tr>
                    <td><span class="badge badge-blue"><?= htmlspecialchars($o['ListingType']) ?></span></td>
                    <td>
                        <strong><?= htmlspecialchars($o['ItemName']) ?></strong>
                        <?php if ($o['ItemHex']): ?>
                            <br><small style="color:#64748b; font-family:monospace;">Serial: <?= htmlspecialchars($o['ItemSerial']) ?></small>
                        <?php endif; ?>
                    </td>
                    <td><?= htmlspecialchars($o['SellerAccount']) ?></td>
                    <td><?= date('d/m H:i', strtotime($o['DateExpires'])) ?></td>
                    <td>
                        <strong style="color:#f5b942;"><?= number_format($o['PricePoints'], 2) ?> pts</strong>
                        <br><small style="color:#94a3b8;">($<?= number_format($o['PricePoints'] / POINTS_PER_USD, 2) ?> USD)</small>
                    </td>
                    <td>
                        <?php if (isLoggedIn() && strtolower($o['SellerAccount']) !== strtolower($_SESSION['rmt_user'])): ?>
                            <form method="POST" onsubmit="return confirm('¿Confirmas comprar este artículo por <?= $o['PricePoints'] ?> puntos?');">
                                <input type="hidden" name="buy_market_id" value="<?= $o['MarketID'] ?>">
                                <button type="submit" class="btn btn-sm">Comprar</button>
                            </form>
                        <?php elseif (!isLoggedIn()): ?>
                            <a href="login.php" class="btn btn-sm">Entrar</a>
                        <?php else: ?>
                            <span class="badge badge-gold">Tu oferta</span>
                        <?php endif; ?>
                    </td>
                </tr>
                <?php endforeach; ?>
            <?php endif; ?>
        </tbody>
    </table>
</div>
<?php include 'includes/footer.php'; ?>
