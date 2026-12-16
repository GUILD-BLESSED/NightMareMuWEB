<?php
require_once 'includes/db.php';
$error = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $user = trim($_POST['username'] ?? '');
    $pass = trim($_POST['password'] ?? '');

    if ($user && $pass) {
        $stmt = $pdo->prepare("SELECT memb___id, memb__pwd FROM MEMB_INFO WHERE memb___id = ?");
        $stmt->execute([$user]);
        $row = $stmt->fetch();

        if ($row) {
            $valid = false;
            if (PASSWORD_MODE === 'PLAIN' && $row['memb__pwd'] === $pass) {
                $valid = true;
            } elseif (PASSWORD_MODE === 'MD5') {
                // Verificación MD5 estándar de MuOnline si aplica
                $stmtMd5 = $pdo->prepare("SELECT dbo.fn_md5(?, ?) AS hash");
                $stmtMd5->execute([$pass, $user]);
                $md5Row = $stmtMd5->fetch();
                if ($md5Row && $md5Row['hash'] === $row['memb__pwd']) {
                    $valid = true;
                }
            }

            if ($valid) {
                $_SESSION['rmt_user'] = $row['memb___id'];
                header("Location: index.php");
                exit;
            }
        }
        $error = "Usuario o contraseña de MuOnline incorrectos.";
    } else {
        $error = "Completa todos los campos.";
    }
}
include 'includes/header.php';
?>
<div class="card" style="max-width:420px; margin:40px auto;">
    <h2>Acceso con Cuenta de MuOnline</h2>
    <?php if ($error): ?><div class="alert alert-error"><?= htmlspecialchars($error) ?></div><?php endif; ?>
    <form method="POST">
        <label>Usuario del Juego</label>
        <input type="text" name="username" maxlength="10" required>
        <label>Contraseña</label>
        <input type="password" name="password" maxlength="20" required>
        <button type="submit" class="btn" style="width:100%;">Entrar al Sistema RMT</button>
    </form>
</div>
<?php include 'includes/footer.php'; ?>
