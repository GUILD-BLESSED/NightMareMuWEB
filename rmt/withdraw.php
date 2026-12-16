<?php
require_once 'includes/db.php';
requireLogin();

$user = $_SESSION['rmt_user'];
$msg = '';
$err = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $pts = round((float)$_POST['points'], 2);
    $method = trim($_POST['method']);
    $details = trim($_POST['details']);

    $uData = getUserData($pdo, $user);

    if ($pts < MIN_WITHDRAW_POINTS) {
        $err = "El retiro mínimo es de " . MIN_WITHDRAW_POINTS . " puntos ($" . (MIN_WITHDRAW_POINTS / POINTS_PER_USD) . " USD).";
    } elseif ($pts > (float)$uData['RMT_Withdrawable']) {
        $err = "No tienes suficientes puntos retirables disponibles.";
    } elseif (empty($details)) {
        $err = "Debes especificar los datos de tu cuenta para recibir el pago.";
    } else {
        try {
            $pdo->beginTransaction();

            $usd = round($pts / POINTS_PER_USD, 2);
            $pdo->prepare("UPDATE MEMB_INFO SET RMT_Withdrawable = RMT_Withdrawable - ? WHERE memb___id = ?")->execute([$pts, $user]);

            $stmt = $pdo->prepare("INSERT INTO RMT_Withdrawals (AccountID, PointsWithdrawn, AmountUSD, PaymentMethod, PaymentDetails) VALUES (?, ?, ?, ?, ?)");
            $stmt->execute([$user, $pts, $usd, $method, $details]);

            $pdo->commit();
            $msg = "Solicitud de retiro por \${$usd} USD enviada. Estado: Pendiente.";
        } catch (Exception $e) {
            $pdo->rollBack();
            $err = $e->getMessage();
        }
    }
}

$hist = $pdo->prepare("SELECT * FROM RMT_Withdrawals WHERE AccountID = ? ORDER BY WithdrawID DESC");
$hist->execute([$user]);
$withdrawals = $hist->fetchAll();

include 'includes/header.php';
?>
<?php if ($msg): ?><div class="alert alert-success"><?= htmlspecialchars($msg) ?></div><?php endif; ?>
<?php if ($err): ?><div class="alert alert-error"><?= htmlspecialchars($err) ?></div><?php endif; ?>

<div class="card">
    <h2>💵 Retirar Ganancias en Dólares</h2>
    <p style="color:#94a3b8; margin-bottom:15px;">
        Solo puedes retirar puntos obtenidos por ventas una vez cumplidas las <strong><?= ESCROW_HOURS ?> horas de seguridad</strong>.<br>
        Mínimo de retiro: <strong><?= MIN_WITHDRAW_POINTS ?> puntos ($<?= MIN_WITHDRAW_POINTS / POINTS_PER_USD ?> USD)</strong>.
    </p>
    <form method="POST">
        <label>Cantidad de Puntos a Retirar</label>
        <input type="number" step="10" min="<?= MIN_WITHDRAW_POINTS ?>" name="points" placeholder="Ej: 100" required>

        <label>Método de Cobro</label>
        <select name="method">
            <option value="Binance Pay">Binance Pay / USDT (TRC20/BEP20)</option>
            <option value="Pago Movil">Pago Móvil (Venezuela)</option>
            <option value="Transferencia Bancaria">Transferencia Bancaria</option>
        </select>

        <label>Datos de Pago (Correo Binance, Pay ID, o Banco/Teléfono/Cédula)</label>
        <textarea name="details" rows="3" placeholder="Escribe con exactitud tus datos para recibir el pago..." required></textarea>

        <button type="submit" class="btn">Solicitar Retiro</button>
    </form>
</div>

<div class="card">
    <h2>Mis Retiros</h2>
    <table>
        <thead><tr><th>Fecha</th><th>Puntos</th><th>Monto USD</th><th>Método</th><th>Estado</th></tr></thead>
        <tbody>
            <?php foreach ($withdrawals as $w): ?>
            <tr>
                <td><?= date('d/m/Y H:i', strtotime($w['DateRequested'])) ?></td>
                <td><?= number_format($w['PointsWithdrawn'], 2) ?> pts</td>
                <td><strong>$<?= number_format($w['AmountUSD'], 2) ?></strong></td>
                <td><?= htmlspecialchars($w['PaymentMethod']) ?></td>
                <td>
                    <?php if ($w['Status']==0): ?><span class="badge badge-gold">Pendiente</span>
                    <?php elseif ($w['Status']==1): ?><span class="badge badge-green">Pagado</span>
                    <?php else: ?><span class="badge" style="background:#dc2626;">Rechazado</span><?php endif; ?>
                </td>
            </tr>
            <?php endforeach; ?>
        </tbody>
    </table>
</div>
<?php include 'includes/footer.php'; ?>
