<?php
require_once 'includes/db.php';
if (!isAdmin()) {
    die("Acceso denegado.");
}

$msg = '';

// Aprobar / Rechazar Donación
if (isset($_POST['donation_action'])) {
    $donId = (int)$_POST['donation_id'];
    $act = $_POST['donation_action'];

    $stmt = $pdo->prepare("SELECT * FROM RMT_Donations WHERE DonationID = ? AND Status = 0");
    $stmt->execute([$donId]);
    $don = $stmt->fetch();

    if ($don) {
        if ($act === 'approve') {
            $pdo->prepare("UPDATE MEMB_INFO SET RMT_Points = RMT_Points + ? WHERE memb___id = ?")->execute([$don['PointsToCredit'], $don['AccountID']]);
            $pdo->prepare("UPDATE RMT_Donations SET Status = 1, DateProcessed = GETDATE() WHERE DonationID = ?")->execute([$donId]);
            $msg = "Donación #{$donId} aprobada y puntos acreditados.";
        } else {
            $pdo->prepare("UPDATE RMT_Donations SET Status = 2, DateProcessed = GETDATE() WHERE DonationID = ?")->execute([$donId]);
            $msg = "Donación #{$donId} rechazada.";
        }
    }
}

// Marcar Retiro como Pagado o Rechazar (devolviendo puntos)
if (isset($_POST['withdraw_action'])) {
    $wId = (int)$_POST['withdraw_id'];
    $act = $_POST['withdraw_action'];

    $stmt = $pdo->prepare("SELECT * FROM RMT_Withdrawals WHERE WithdrawID = ? AND Status = 0");
    $stmt->execute([$wId]);
    $wit = $stmt->fetch();

    if ($wit) {
        if ($act === 'pay') {
            $pdo->prepare("UPDATE RMT_Withdrawals SET Status = 1, DatePaid = GETDATE() WHERE WithdrawID = ?")->execute([$wId]);
            $msg = "Retiro #{$wId} marcado como PAGADO.";
        } else {
            $pdo->prepare("UPDATE MEMB_INFO SET RMT_Withdrawable = RMT_Withdrawable + ? WHERE memb___id = ?")->execute([$wit['PointsWithdrawn'], $wit['AccountID']]);
            $pdo->prepare("UPDATE RMT_Withdrawals SET Status = 2, DatePaid = GETDATE() WHERE WithdrawID = ?")->execute([$wId]);
            $msg = "Retiro #{$wId} rechazado y puntos devueltos al jugador.";
        }
    }
}

// Ejecutar liberación manual de Escrow (24h cumplidas) y ofertas expiradas
if (isset($_POST['run_cron'])) {
    require_once 'cron/process_rmt.php';
    $msg = "Tareas de liberación de Escrow (24h) y ofertas expiradas ejecutadas.";
}

$pendingDonations = $pdo->query("SELECT * FROM RMT_Donations WHERE Status = 0 ORDER BY DonationID ASC")->fetchAll();
$pendingWithdrawals = $pdo->query("SELECT * FROM RMT_Withdrawals WHERE Status = 0 ORDER BY WithdrawID ASC")->fetchAll();

include 'includes/header.php';
?>
<?php if ($msg): ?><div class="alert alert-success"><?= htmlspecialchars($msg) ?></div><?php endif; ?>

<div class="card">
    <h2>⚙️ Panel de Administración RMT</h2>
    <form method="POST">
        <button type="submit" name="run_cron" class="btn">🔄 Procesar Liberaciones de 24h y Ofertas Expiradas Ahora</button>
    </form>
</div>

<div class="card">
    <h2>1. Donaciones Pendientes de Verificación</h2>
    <table>
        <thead><tr><th>Cuenta</th><th>Monto USD</th><th>Puntos</th><th>Método</th><th>Referencia</th><th>Acción</th></tr></thead>
        <tbody>
            <?php foreach ($pendingDonations as $d): ?>
            <tr>
                <td><?= htmlspecialchars($d['AccountID']) ?></td>
                <td>$<?= number_format($d['AmountUSD'], 2) ?></td>
                <td><?= number_format($d['PointsToCredit'], 2) ?></td>
                <td><?= htmlspecialchars($d['PaymentMethod']) ?></td>
                <td><?= htmlspecialchars($d['ReferenceNumber']) ?></td>
                <td>
                    <form method="POST" style="display:inline;">
                        <input type="hidden" name="donation_id" value="<?= $d['DonationID'] ?>">
                        <button type="submit" name="donation_action" value="approve" class="btn btn-sm btn-success">Aprobar</button>
                        <button type="submit" name="donation_action" value="reject" class="btn btn-sm btn-danger">Rechazar</button>
                    </form>
                </td>
            </tr>
            <?php endforeach; ?>
        </tbody>
    </table>
</div>

<div class="card">
    <h2>2. Solicitudes de Retiro Pendientes</h2>
    <table>
        <thead><tr><th>Cuenta</th><th>Monto USD</th><th>Método</th><th>Datos de Pago</th><th>Acción</th></tr></thead>
        <tbody>
            <?php foreach ($pendingWithdrawals as $w): ?>
            <tr>
                <td><?= htmlspecialchars($w['AccountID']) ?></td>
                <td><strong>$<?= number_format($w['AmountUSD'], 2) ?></strong> (<?= $w['PointsWithdrawn'] ?> pts)</td>
                <td><?= htmlspecialchars($w['PaymentMethod']) ?></td>
                <td><?= nl2br(htmlspecialchars($w['PaymentDetails'])) ?></td>
                <td>
                    <form method="POST" style="display:inline;">
                        <input type="hidden" name="withdraw_id" value="<?= $w['WithdrawID'] ?>">
                        <button type="submit" name="withdraw_action" value="pay" class="btn btn-sm btn-success">Marcar Pagado</button>
                        <button type="submit" name="withdraw_action" value="reject" class="btn btn-sm btn-danger">Rechazar</button>
                    </form>
                </td>
            </tr>
            <?php endforeach; ?>
        </tbody>
    </table>
</div>
<?php include 'includes/footer.php'; ?>
