<?php
declare(strict_types=1);
require_once __DIR__ . '/../includes/db.php';

header('Content-Type: application/json; charset=utf-8');

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    http_response_code(405);
    echo json_encode(['ok' => false, 'message' => 'Método no permitido.']);
    exit;
}

$action = trim((string)($_POST['action'] ?? ''));

if ($action === 'logout') {
    $_SESSION = [];
    if (ini_get('session.use_cookies')) {
        $params = session_get_cookie_params();
        setcookie(
            session_name(),
            '',
            time() - 42000,
            $params['path'],
            $params['domain'],
            (bool)$params['secure'],
            (bool)$params['httponly']
        );
    }
    session_destroy();
    echo json_encode(['ok' => true, 'message' => 'Sesión cerrada.']);
    exit;
}

$pdo = Database::getConnection();
if (!$pdo) {
    echo json_encode(['ok' => false, 'message' => 'No hay conexión a SQL Server 2019. Revisa config.php y el driver pdo_sqlsrv.']);
    exit;
}

$acc = $DB_TABLES['accounts'];

if ($action === 'login') {
    $user = trim((string)($_POST['username'] ?? ''));
    $pass = (string)($_POST['password'] ?? '');

    if ($user === '' || $pass === '') {
        echo json_encode(['ok' => false, 'message' => 'Completa cuenta y contraseña.']);
        exit;
    }

    try {
        $sql = "SELECT [{$acc['id']}] AS id, [{$acc['password']}] AS pwd, [{$acc['bloc_code']}] AS bloc
                FROM [{$acc['table']}]
                WHERE [{$acc['id']}] = :user";
        $stmt = $pdo->prepare($sql);
        $stmt->execute([':user' => $user]);
        $row = $stmt->fetch();

        if (!$row) {
            echo json_encode(['ok' => false, 'message' => 'La cuenta no existe.']);
            exit;
        }

        if ((int)($row['bloc'] ?? 0) === 1) {
            echo json_encode(['ok' => false, 'message' => 'Esta cuenta se encuentra bloqueada.']);
            exit;
        }

        $storedPwd = (string)($row['pwd'] ?? '');
        $mode      = $acc['pwd_mode'] ?? 'plain';
        $validPass = match ($mode) {
            'md5'    => hash_equals(strtolower($storedPwd), md5($pass)),
            'sha256' => hash_equals(strtolower($storedPwd), hash('sha256', $pass)),
            default  => hash_equals($storedPwd, $pass),
        };

        if (!$validPass) {
            echo json_encode(['ok' => false, 'message' => 'Contraseña incorrecta.']);
            exit;
        }

        session_regenerate_id(true);
        $_SESSION['mu_user']         = (string)$row['id'];
        $_SESSION['is_portal_admin'] = isAccountGM((string)$row['id']);

        echo json_encode(['ok' => true, 'message' => 'Sesión iniciada como ' . $row['id'] . '.']);
    } catch (Throwable $e) {
        echo json_encode(['ok' => false, 'message' => 'Error al verificar credenciales en SQL Server.']);
    }
    exit;
}

if ($action === 'register') {
    $user  = trim((string)($_POST['username'] ?? ''));
    $email = trim((string)($_POST['email'] ?? ''));
    $pass  = (string)($_POST['password'] ?? '');

    if (!preg_match('/^[a-zA-Z0-9_]{4,10}$/', $user)) {
        echo json_encode(['ok' => false, 'message' => 'La cuenta debe tener entre 4 y 10 caracteres alfanuméricos.']);
        exit;
    }
    if (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
        echo json_encode(['ok' => false, 'message' => 'Ingresa un correo electrónico válido.']);
        exit;
    }
    if (strlen($pass) < 6 || strlen($pass) > 12) {
        echo json_encode(['ok' => false, 'message' => 'La contraseña debe tener entre 6 y 12 caracteres.']);
        exit;
    }

    try {
        $checkSql = "SELECT TOP 1 1 FROM [{$acc['table']}] WHERE [{$acc['id']}] = :user";
        $checkStmt = $pdo->prepare($checkSql);
        $checkStmt->execute([':user' => $user]);
        if ($checkStmt->fetchColumn() !== false) {
            echo json_encode(['ok' => false, 'message' => 'Ese nombre de cuenta ya está registrado.']);
            exit;
        }

        $mode = $acc['pwd_mode'] ?? 'plain';
        $savePwd = match ($mode) {
            'md5'    => md5($pass),
            'sha256' => hash('sha256', $pass),
            default  => $pass,
        };

        $insertSql = "INSERT INTO [{$acc['table']}]
                        ([{$acc['id']}], [{$acc['password']}], [{$acc['name']}], [{$acc['email']}], [{$acc['sno_numb']}], [{$acc['bloc_code']}], [{$acc['ctl1_code']}])
                      VALUES
                        (:user, :pwd, :name, :email, '1111111111111', '0', '1')";
        $insStmt = $pdo->prepare($insertSql);
        $insStmt->execute([
            ':user'  => $user,
            ':pwd'   => $savePwd,
            ':name'  => $user,
            ':email' => mb_substr($email, 0, 50),
        ]);

        session_regenerate_id(true);
        $_SESSION['mu_user']         = $user;
        $_SESSION['is_portal_admin'] = isAccountGM($user);

        echo json_encode(['ok' => true, 'message' => 'Cuenta creada con éxito. Iniciando sesión...']);
    } catch (Throwable $e) {
        echo json_encode(['ok' => false, 'message' => 'No se pudo registrar la cuenta en SQL Server. Revisa las columnas de MEMB_INFO en config.php.']);
    }
    exit;
}

echo json_encode(['ok' => false, 'message' => 'Acción no reconocida.']);
