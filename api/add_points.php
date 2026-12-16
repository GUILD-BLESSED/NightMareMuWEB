<?php
declare(strict_types=1);
require_once __DIR__ . '/../includes/db.php';

header('Content-Type: application/json; charset=utf-8');

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    http_response_code(405);
    echo json_encode(['ok' => false, 'message' => 'Método no permitido.']);
    exit;
}

if (!isPortalModuleEnabled('repartir_puntos')) {
    http_response_code(403);
    echo json_encode(['ok' => false, 'message' => 'El módulo Repartir Puntos está desactivado.']);
    exit;
}

$loggedUser = trim((string)($_SESSION['mu_user'] ?? ''));
if ($loggedUser === '') {
    http_response_code(401);
    echo json_encode(['ok' => false, 'message' => 'Debes iniciar sesión para repartir puntos.']);
    exit;
}

$charName = trim((string)($_POST['character'] ?? ''));
$addStr   = max(0, (int)($_POST['strength'] ?? 0));
$addAgi   = max(0, (int)($_POST['dexterity'] ?? 0));
$addVit   = max(0, (int)($_POST['vitality'] ?? 0));
$addEne   = max(0, (int)($_POST['energy'] ?? 0));
$addCmd   = max(0, (int)($_POST['leadership'] ?? 0));

if ($charName === '') {
    echo json_encode(['ok' => false, 'message' => 'Selecciona un personaje válido.']);
    exit;
}

$totalToAdd = $addStr + $addAgi + $addVit + $addEne + $addCmd;
if ($totalToAdd <= 0) {
    echo json_encode(['ok' => false, 'message' => 'Ingresa al menos 1 punto para repartir.']);
    exit;
}

$pdo = Database::getConnection();
if (!$pdo) {
    echo json_encode(['ok' => false, 'message' => 'Sin conexión a SQL Server 2019.']);
    exit;
}

$maxStat = (int)($SERVER_CONFIG['max_points'] ?? 65000);
$c       = $DB_TABLES['characters'];

// Verificar si la cuenta está conectada en el juego (evita sobrescritura por GameServer)
if (!empty($ADD_POINTS_CONFIG['check_online'])) {
    $msTable = (string)($ADD_POINTS_CONFIG['memb_stat_table'] ?? 'MEMB_STAT');
    $msAcc   = (string)($ADD_POINTS_CONFIG['memb_stat_acc_col'] ?? 'memb___id');
    $msFlag  = (string)($ADD_POINTS_CONFIG['memb_stat_flag_col'] ?? 'ConnectStat');
    try {
        $stOnline = $pdo->prepare("SELECT TOP 1 [{$msFlag}] FROM [{$msTable}] WHERE [{$msAcc}] = :acc");
        $stOnline->execute([':acc' => $loggedUser]);
        $onlineVal = $stOnline->fetchColumn();
        if ($onlineVal !== false && (int)$onlineVal === 1) {
            echo json_encode([
                'ok' => false,
                'message' => 'Tu cuenta está conectada dentro del juego. Desconéctate del personaje antes de repartir puntos para que el servidor los guarde.'
            ]);
            exit;
        }
    } catch (Throwable $e) {
        // Si no existe MEMB_STAT, continúa sin bloquear
    }
}

try {
    $pdo->beginTransaction();

    $sqlSelect = "SELECT TOP 1
                    [{$c['name']}] AS name,
                    [{$c['class']}] AS class_id,
                    ISNULL([{$c['level_up_pt']}], 0) AS points,
                    ISNULL([{$c['strength']}], 0) AS strength,
                    ISNULL([{$c['dexterity']}], 0) AS dexterity,
                    ISNULL([{$c['vitality']}], 0) AS vitality,
                    ISNULL([{$c['energy']}], 0) AS energy,
                    ISNULL([{$c['leadership']}], 0) AS leadership
                  FROM [{$c['table']}] WITH (UPDLOCK, ROWLOCK)
                  WHERE [{$c['account_id']}] = :acc AND [{$c['name']}] = :char";

    $stmt = $pdo->prepare($sqlSelect);
    $stmt->execute([
        ':acc'  => $loggedUser,
        ':char' => $charName,
    ]);
    $row = $stmt->fetch();

    if (!$row) {
        $pdo->rollBack();
        echo json_encode(['ok' => false, 'message' => 'El personaje no pertenece a tu cuenta.']);
        exit;
    }

    $freePoints = (int)$row['points'];
    $classId    = (int)$row['class_id'];
    $dlClasses  = array_map('intval', $ADD_POINTS_CONFIG['leadership_classes'] ?? [64, 65, 66]);

    if ($addCmd > 0 && !in_array($classId, $dlClasses, true)) {
        $pdo->rollBack();
        echo json_encode(['ok' => false, 'message' => 'Solo Dark Lord / Lord Emperor puede asignar puntos a Comando.']);
        exit;
    }

    if ($totalToAdd > $freePoints) {
        $pdo->rollBack();
        echo json_encode([
            'ok' => false,
            'message' => "No tienes suficientes puntos libres (disponibles: {$freePoints}, intentas repartir: {$totalToAdd})."
        ]);
        exit;
    }

    $curStr = (int)$row['strength'];
    $curAgi = (int)$row['dexterity'];
    $curVit = (int)$row['vitality'];
    $curEne = (int)$row['energy'];
    $curCmd = (int)$row['leadership'];

    $newStr = $curStr + $addStr;
    $newAgi = $curAgi + $addAgi;
    $newVit = $curVit + $addVit;
    $newEne = $curEne + $addEne;
    $newCmd = $curCmd + $addCmd;
    $newPts = $freePoints - $totalToAdd;

    if ($newStr > $maxStat || $newAgi > $maxStat || $newVit > $maxStat || $newEne > $maxStat || $newCmd > $maxStat) {
        $pdo->rollBack();
        echo json_encode([
            'ok' => false,
            'message' => "Ningún stat puede superar el límite máximo del servidor ({$maxStat} puntos)."
        ]);
        exit;
    }

    $sqlUpdate = "UPDATE [{$c['table']}]
                  SET [{$c['strength']}]    = :str,
                      [{$c['dexterity']}]   = :agi,
                      [{$c['vitality']}]    = :vit,
                      [{$c['energy']}]      = :ene,
                      [{$c['leadership']}]  = :cmd,
                      [{$c['level_up_pt']}] = :pts
                  WHERE [{$c['account_id']}] = :acc AND [{$c['name']}] = :char";

    $upStmt = $pdo->prepare($sqlUpdate);
    $upStmt->execute([
        ':str'  => $newStr,
        ':agi'  => $newAgi,
        ':vit'  => $newVit,
        ':ene'  => $newEne,
        ':cmd'  => $newCmd,
        ':pts'  => $newPts,
        ':acc'  => $loggedUser,
        ':char' => $charName,
    ]);

    $pdo->commit();

    echo json_encode([
        'ok' => true,
        'message' => "¡Puntos asignados con éxito a {$charName}! Puntos restantes: {$newPts}.",
        'character' => [
            'name'       => $charName,
            'points'     => $newPts,
            'strength'   => $newStr,
            'dexterity'  => $newAgi,
            'vitality'   => $newVit,
            'energy'     => $newEne,
            'leadership' => $newCmd,
        ],
    ]);
} catch (Throwable $e) {
    if ($pdo->inTransaction()) {
        $pdo->rollBack();
    }
    echo json_encode([
        'ok' => false,
        'message' => 'Error al actualizar stats en SQL Server (verifica si tus columnas Strength/Dexterity/Vitality/Energy son INT o SMALLINT si pasas de 32,767).'
    ]);
}
