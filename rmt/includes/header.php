<?php
require_once __DIR__ . '/db.php';
$currentUser = isLoggedIn() ? getUserData($pdo, $_SESSION['rmt_user']) : null;
$page = basename($_SERVER['PHP_SELF']);
?>
<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Mercado RMT - MuOnline</title>
    <link rel="stylesheet" href="assets/css/style.css">
</head>
<body>
<nav class="navbar">
    <div class="brand">⚔️ MU RMT MARKET</div>
    <div class="nav-links">
        <a href="index.php" class="<?= $page=='index.php'?'active':'' ?>">Mercado</a>
        <?php if (isLoggedIn()): ?>
            <a href="bank.php" class="<?= $page=='bank.php'?'active':'' ?>">Baúl y Banco Web</a>
            <a href="sell.php" class="<?= $page=='sell.php'?'active':'' ?>">Vender</a>
            <a href="donate.php" class="<?= $page=='donate.php'?'active':'' ?>">Donar ($)</a>
            <a href="withdraw.php" class="<?= $page=='withdraw.php'?'active':'' ?>">Retirar Ganancias</a>
            <?php if (isAdmin()): ?>
                <a href="admin.php" class="<?= $page=='admin.php'?'active':'' ?>" style="color:#ef4444;">[Admin]</a>
            <?php endif; ?>
            <a href="logout.php">Salir (<?= htmlspecialchars($currentUser['memb___id']) ?>)</a>
        <?php else: ?>
            <a href="login.php" class="btn btn-sm">Iniciar Sesión</a>
        <?php endif; ?>
    </div>
</nav>
<div class="container">
<?php if ($currentUser): ?>
    <div class="balance-bar">
        <div class="stat-card">
            <h4>Puntos para Comprar</h4>
            <div class="value"><?= number_format($currentUser['RMT_Points'], 2) ?> pts</div>
            <div class="sub">1 USD = <?= POINTS_PER_USD ?> Puntos</div>
        </div>
        <div class="stat-card">
            <h4>En Espera (Escrow 24h)</h4>
            <div class="value" style="color:#60a5fa;"><?= number_format($currentUser['RMT_Pending'], 2) ?> pts</div>
            <div class="sub">Seguridad anti-reclamos</div>
        </div>
        <div class="stat-card">
            <h4>Disponible para Retiro</h4>
            <div class="value" style="color:#4ade80;"><?= number_format($currentUser['RMT_Withdrawable'], 2) ?> pts</div>
            <div class="sub">Equivale a $<?= number_format($currentUser['RMT_Withdrawable'] / POINTS_PER_USD, 2) ?> USD</div>
        </div>
    </div>
<?php endif; ?>
