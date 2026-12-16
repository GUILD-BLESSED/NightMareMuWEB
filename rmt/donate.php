<?php
require_once 'includes/db.php';
requireLogin();

$user = $_SESSION['rmt_user'];
$msg = '';
$err = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $usd = round((float)$_POST['amount_usd'], 2);
    $method = trim($_POST['payment_method']);
    $ref = trim($_POST['reference']);
    $creator = trim($_POST['creator_code']);

    if ($usd < 1 || empty($ref)) {
        $err = "Ingresa un monto válido (mínimo $1 USD) y el número de referencia.";
    } else {
        $points = $usd * POINTS_PER_USD;
        if (!empty($creator)) {
            $points = round($points * 1.05, 2); // +5% bono código de creador
        }

        $stmt = $pdo->prepare("INSERT INTO RMT_Donations (AccountID, AmountUSD, PointsToCredit, PaymentMethod, ReferenceNumber, CreatorCode) VALUES (?, ?, ?, ?, ?, ?)");
        $stmt->execute([$user, $usd, $points, $method, $ref, $creator ?: null]);
        $msg = "Comprobante enviado. Un administrador verificará tu pago y acreditará {$points} puntos.";
    }
}

$history = $pdo->prepare("SELECT * FROM RMT_Donations WHERE AccountID = ? ORDER BY DonationID DESC");
$history->execute([$user]);
$donations = $history->fetchAll();

include 'includes/header.php';
?>
<?php if ($msg): ?><div class="alert alert-success"><?= htmlspecialchars($msg) ?></div><?php endif; ?>
<?php if ($err): ?><div class="alert alert-error"><?= htmlspecialchars($err) ?></div><?php endif; ?>

<div class="card">
    <h2>💎 Donar y Conseguir Puntos ($1 USD = <?= POINTS_PER_USD ?> Puntos)</h2>
    <div class="alert alert-warn">
        <strong>Métodos Oficiales del Servidor:</strong><br>
        &bull; <strong>Binance Pay ID:</strong> 123456789 (Configura tus datos reales en <code>donate.php</code>)<br>
        &bull; <strong>Pago Móvil (Venezuela):</strong> Banco 0102 | Tel: 0412-0000000 | CI: V-12345678
    </div>
    <form method="POST">
        <label>Monto Donado en USD ($)</label>
        <input type="number" step="0.5" min="1" name="amount_usd" placeholder="Ej: 10" required>

        <label>Método de Pago Utilizado</label>
        <select name="payment_method">
            <option value="Binance Pay">Binance Pay (USDT)</option>
            <option value="Pago Movil">Pago Móvil (Bs)</option>
            <option value="Transferencia">Transferencia Bancaria</option>
        </select>

        <label>Número de Referencia / ID de Orden</label>
        <input type="text" name="reference" placeholder="Últimos dígitos o ID de transacción" required>

        <label>Código de Creador (Opcional: +5% puntos extra)</label>
        <input type="text" name="creator_code" placeholder="Ej: STREAMER1">

        <button type="submit" class="btn">Reportar Pago</button>
    </form>
</div>

<div class="card">
    <h2>Historial de Donaciones</h2>
    <table>
        <thead><tr><th>Fecha</th><th>Monto</th><th>Puntos</th><th>Método</th><th>Referencia</th><th>Estado</th></tr></thead>
        <tbody>
            <?php foreach ($donations as $d): ?>
            <tr>
                <td><?= date('d/m/Y H:i', strtotime($d['DateSubmitted'])) ?></td>
                <td>$<?= number_format($d['AmountUSD'], 2) ?></td>
                <td><?= number_format($d['PointsToCredit'], 2) ?> pts</td>
                <td><?= htmlspecialchars($d['PaymentMethod']) ?></td>
                <td><?= htmlspecialchars($d['ReferenceNumber']) ?></td>
                <td>
                    <?php if ($d['Status']==0): ?><span class="badge badge-gold">Pendiente</span>
                    <?php elseif ($d['Status']==1): ?><span class="badge badge-green">Aprobado</span>
                    <?php else: ?><span class="badge" style="background:#dc2626;">Rechazado</span><?php endif; ?>
                </td>
            </tr>
            <?php endforeach; ?>
        </tbody>
    </table>
</div>
<?php include 'includes/footer.php'; ?>
