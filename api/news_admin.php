<?php
/**
 * API del Gestor de Noticias (Crear, Editar, Eliminar en WEB_NEWS)
 */

declare(strict_types=1);
header('Content-Type: application/json; charset=utf-8');
require_once __DIR__ . '/../includes/db.php';

$action = $_POST['action'] ?? '';

// Autenticación rápida mediante Clave Maestra si aún no está logueado como admin
if ($action === 'admin_key_login') {
    $key = (string)($_POST['master_key'] ?? '');
    if ($key !== '' && hash_equals((string)$ADMIN_CONFIG['master_key'], $key)) {
        $_SESSION['is_portal_admin'] = true;
        if (empty($_SESSION['mu_user'])) {
            $_SESSION['mu_user'] = 'Admin';
        }
        echo json_encode(['ok' => true, 'message' => 'Acceso administrativo concedido.']);
    } else {
        echo json_encode(['ok' => false, 'message' => 'Clave maestra incorrecta.']);
    }
    exit;
}

if (!isPortalAdmin()) {
    echo json_encode(['ok' => false, 'message' => 'Acceso denegado. Inicia sesión con una cuenta autorizada.']);
    exit;
}

$pdo = Database::getConnection();
if (!$pdo) {
    echo json_encode(['ok' => false, 'message' => 'Sin conexión a SQL Server 2019.']);
    exit;
}

$n = $DB_TABLES['news'];

if ($action === 'create') {
    $title    = trim((string)($_POST['title'] ?? ''));
    $category = trim((string)($_POST['category'] ?? 'ANUNCIO'));
    $content  = trim((string)($_POST['content'] ?? ''));
    $author   = trim((string)($_POST['author'] ?? ($_SESSION['mu_user'] ?? 'Admin')));

    if ($title === '' || $content === '') {
        echo json_encode(['ok' => false, 'message' => 'El título y el contenido de la noticia son obligatorios.']);
        exit;
    }

    try {
        $sql = "INSERT INTO [{$n['table']}] ([{$n['title']}], [{$n['category']}], [{$n['content']}], [{$n['author']}], [{$n['created_at']}])
                VALUES (:title, :cat, :content, :author, GETDATE())";
        $stmt = $pdo->prepare($sql);
        $stmt->execute([
            ':title'   => $title,
            ':cat'     => $category !== '' ? $category : 'ANUNCIO',
            ':content' => $content,
            ':author'  => $author !== '' ? $author : 'Admin',
        ]);
        echo json_encode(['ok' => true, 'message' => 'Noticia publicada correctamente.']);
    } catch (Throwable $e) {
        echo json_encode(['ok' => false, 'message' => 'Error SQL al publicar: ' . $e->getMessage()]);
    }
    exit;
}

if ($action === 'update') {
    $id       = (int)($_POST['id'] ?? 0);
    $title    = trim((string)($_POST['title'] ?? ''));
    $category = trim((string)($_POST['category'] ?? 'ANUNCIO'));
    $content  = trim((string)($_POST['content'] ?? ''));
    $author   = trim((string)($_POST['author'] ?? 'Admin'));

    if ($id <= 0 || $title === '' || $content === '') {
        echo json_encode(['ok' => false, 'message' => 'Datos incompletos para actualizar la noticia.']);
        exit;
    }

    try {
        $sql = "UPDATE [{$n['table']}]
                SET [{$n['title']}] = :title,
                    [{$n['category']}] = :cat,
                    [{$n['content']}] = :content,
                    [{$n['author']}] = :author
                WHERE [{$n['id']}] = :id";
        $stmt = $pdo->prepare($sql);
        $stmt->execute([
            ':title'   => $title,
            ':cat'     => $category !== '' ? $category : 'ANUNCIO',
            ':content' => $content,
            ':author'  => $author !== '' ? $author : 'Admin',
            ':id'      => $id,
        ]);
        echo json_encode(['ok' => true, 'message' => 'Noticia actualizada correctamente.']);
    } catch (Throwable $e) {
        echo json_encode(['ok' => false, 'message' => 'Error SQL al actualizar: ' . $e->getMessage()]);
    }
    exit;
}

if ($action === 'delete') {
    $id = (int)($_POST['id'] ?? 0);
    if ($id <= 0) {
        echo json_encode(['ok' => false, 'message' => 'ID de noticia inválido.']);
        exit;
    }

    try {
        $sql = "DELETE FROM [{$n['table']}] WHERE [{$n['id']}] = :id";
        $stmt = $pdo->prepare($sql);
        $stmt->execute([':id' => $id]);
        echo json_encode(['ok' => true, 'message' => 'Noticia eliminada.']);
    } catch (Throwable $e) {
        echo json_encode(['ok' => false, 'message' => 'Error SQL al eliminar: ' . $e->getMessage()]);
    }
    exit;
}

echo json_encode(['ok' => false, 'message' => 'Acción no reconocida.']);
