<?php
/**
 * API de Chat en Tiempo Real (Plaza de Lorencia)
 */

declare(strict_types=1);
header('Content-Type: application/json; charset=utf-8');
require_once __DIR__ . '/../includes/db.php';

$pdo = Database::getConnection();
$c = $DB_TABLES['chat'];

if (!$pdo) {
    echo json_encode([
        'ok'    => false,
        'error' => 'No disponible: revisa la conexión y el mapeo de tablas en config.php. Ejecuta database/portal_tables.sql para crear las tablas del portal.'
    ]);
    exit;
}

$method = $_SERVER['REQUEST_METHOD'] ?? 'GET';

if ($method === 'POST') {
    if (empty($_SESSION['mu_user'])) {
        echo json_encode(['ok' => false, 'error' => 'Debes iniciar sesión para escribir en el chat.']);
        exit;
    }

    $msg = trim((string)($_POST['message'] ?? ''));
    if ($msg === '') {
        echo json_encode(['ok' => false, 'error' => 'Escribe un mensaje.']);
        exit;
    }

    if (mb_strlen($msg) > 220) {
        $msg = mb_substr($msg, 0, 220);
    }

    try {
        $sql = "INSERT INTO [{$c['table']}] ([{$c['username']}], [{$c['message']}], [{$c['created_at']}])
                VALUES (:user, :msg, GETDATE())";
        $stmt = $pdo->prepare($sql);
        $stmt->execute([
            ':user' => $_SESSION['mu_user'],
            ':msg'  => $msg
        ]);
        echo json_encode(['ok' => true]);
    } catch (Throwable $e) {
        echo json_encode(['ok' => false, 'error' => 'No se pudo enviar. Ejecuta database/portal_tables.sql.']);
    }
    exit;
}

// GET: obtener últimos 30 mensajes
try {
    $sql = "SELECT TOP 30
                [{$c['id']}] AS id,
                [{$c['username']}] AS username,
                [{$c['message']}] AS message,
                CONVERT(VARCHAR(5), [{$c['created_at']}], 108) AS time_str
            FROM [{$c['table']}]
            ORDER BY [{$c['id']}] DESC";
    $stmt = $pdo->query($sql);
    $rows = array_reverse($stmt->fetchAll());
    echo json_encode(['ok' => true, 'messages' => $rows]);
} catch (Throwable $e) {
    echo json_encode([
        'ok'    => false,
        'error' => 'No disponible: revisa la conexión y el mapeo de tablas en config.php. Ejecuta database/portal_tables.sql para crear las tablas del portal.'
    ]);
}
