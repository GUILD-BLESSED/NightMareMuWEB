<?php
declare(strict_types=1);
require_once __DIR__ . '/../includes/db.php';
require_once __DIR__ . '/../includes/item_catalog.php';
require_once __DIR__ . '/../includes/item_hex.php';
require_once __DIR__ . '/../includes/workshop_helper.php';

$n = $DB_TABLES['news'];
$a = $DB_TABLES['accounts'];
$pdo = Database::getConnection();

$error = '';
$notice = '';

if (isset($_GET['logout'])) {
    unset($_SESSION['admincp_auth'], $_SESSION['admincp_user'], $_SESSION['is_portal_admin']);
    header('Location: index.php');
    exit;
}

if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['action'] ?? '') === 'admincp_login') {
    $accInput  = trim((string)($_POST['username'] ?? ''));
    $passInput = (string)($_POST['password'] ?? '');
    $keyInput  = trim((string)($_POST['master_key'] ?? ''));

    $validAccount = false;
    $masterConfigured = !empty($ADMIN_CONFIG['master_key']);
    $validMaster = ($keyInput !== '' && $masterConfigured && hash_equals((string)$ADMIN_CONFIG['master_key'], $keyInput));

    if ($accInput !== '') {
        if ($pdo) {
            try {
                $sql = "SELECT [{$a['id']}], [{$a['password']}]
                        FROM [{$a['table']}]
                        WHERE [{$a['id']}] = :u";
                $stmt = $pdo->prepare($sql);
                $stmt->execute([':u' => $accInput]);
                $row = $stmt->fetch();

                if ($row) {
                    $stored = (string)($row[$a['password']] ?? '');
                    $mode   = $a['pwd_mode'] ?? 'plain';
                    $passOk = match ($mode) {
                        'md5'    => hash_equals(strtolower($stored), md5($passInput)),
                        'sha256' => hash_equals(strtolower($stored), hash('sha256', $passInput)),
                        default  => hash_equals($stored, $passInput),
                    };

                    if ($passOk && isAccountGM($accInput)) {
                        $validAccount = true;
                    } elseif ($passOk && !isAccountGM($accInput)) {
                        $error = 'La cuenta existe y la contraseña es correcta, pero NO tiene rango GM/Administrador (verifica CtlCode = 32).';
                    } else {
                        $error = 'Contraseña incorrecta para la cuenta de administrador.';
                    }
                } else {
                    $error = 'La cuenta no existe en ' . $a['table'] . '.';
                }
            } catch (Throwable $e) {
                $error = 'Error al consultar ' . $a['table'] . ' en SQL Server: ' . $e->getMessage();
            }
        } elseif ($validMaster) {
            $validAccount = true;
        } else {
            $error = 'Sin conexión a SQL Server. Ingresa una Clave Maestra válida si trabajas sin BD.';
        }
    } elseif ($keyInput !== '') {
        if ($validMaster) {
            $accInput = $ADMIN_CONFIG['admin_accounts'][0] ?? 'GameMaster';
            $validAccount = true;
        } else {
            $error = 'La Clave Maestra ingresada no es válida.';
        }
    } else {
        $error = 'Ingresa una cuenta GM/Administrador y su contraseña (o una Clave Maestra válida).';
    }

    if ($validAccount) {
        $_SESSION['admincp_auth']    = true;
        $_SESSION['admincp_user']    = $accInput !== '' ? $accInput : 'GameMaster';
        $_SESSION['is_portal_admin'] = true;
        header('Location: index.php');
        exit;
    }
}

$isAuthed  = isPortalAdmin();
$adminUser = (string)($_SESSION['admincp_user'] ?? ($_SESSION['mu_user'] ?? 'GM'));
$requestedTab = (string)($_GET['tab'] ?? ($_POST['tab'] ?? 'news'));
$activeTab = in_array($requestedTab, ['news', 'webshop', 'workshop', 'modules'], true) ? $requestedTab : 'news';
$adminCsrfToken = $_SESSION['admincp_csrf_token'] ??= bin2hex(random_bytes(32));

$catalog = getMuItemCatalog();
$catalogByKey = [];
foreach ($catalog as $ci) {
    $catalogByKey[$ci['key']] = $ci;
}

/**
 * Resuelve la imagen de un ítem: prioridad a archivo subido en el formulario,
 * luego a selector de galería existente, luego a ruta manual si se ingresó.
 */
function resolveShopItemImage(array $post, string $fallbackPath = '', ?string &$uploadErr = null): string
{
    $uploadDir = realpath(__DIR__ . '/../assets/img/items');
    if ($uploadDir === false) {
        $uploadDir = __DIR__ . '/../assets/img/items';
        @mkdir($uploadDir, 0775, true);
    }

    if (!empty($_FILES['item_image_file']) && ($_FILES['item_image_file']['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_NO_FILE) {
        $errCode = (int)$_FILES['item_image_file']['error'];
        if ($errCode !== UPLOAD_ERR_OK) {
            $uploadErr = 'Error al subir la imagen (código ' . $errCode . ').';
            return $fallbackPath;
        }

        $tmpName = (string)($_FILES['item_image_file']['tmp_name'] ?? '');
        $origName = (string)($_FILES['item_image_file']['name'] ?? 'item');
        $ext = strtolower(pathinfo($origName, PATHINFO_EXTENSION));
        $allowed = ['png', 'jpg', 'jpeg', 'webp', 'gif', 'svg'];
        if (!in_array($ext, $allowed, true)) {
            $uploadErr = 'Formato no permitido. Usa PNG, JPG, WEBP, GIF o SVG.';
            return $fallbackPath;
        }

        $safeBase = preg_replace('/[^a-zA-Z0-9_-]+/', '_', pathinfo($origName, PATHINFO_FILENAME));
        $safeBase = trim((string)$safeBase, '_');
        if ($safeBase === '') {
            $safeBase = 'item';
        }
        $fileName = $safeBase . '_' . substr(md5(uniqid('', true)), 0, 6) . '.' . $ext;
        $destPath = rtrim($uploadDir, DIRECTORY_SEPARATOR) . DIRECTORY_SEPARATOR . $fileName;

        if (move_uploaded_file($tmpName, $destPath)) {
            return 'assets/img/items/' . $fileName;
        }
        $uploadErr = 'No se pudo mover la imagen a assets/img/items/. Revisa permisos de carpeta.';
        return $fallbackPath;
    }

    $pickedGallery = trim((string)($post['gallery_image'] ?? ''));
    if ($pickedGallery !== '') {
        $cleanRel = str_replace('\\', '/', $pickedGallery);
        if (str_starts_with($cleanRel, 'assets/img/items/') && !str_contains($cleanRel, '..')) {
            return $cleanRel;
        }
    }

    $manualPath = trim((string)($post['image_path'] ?? ''));
    if ($manualPath !== '') {
        $cleanMan = str_replace('\\', '/', $manualPath);
        if (!str_contains($cleanMan, '..')) {
            return $cleanMan;
        }
    }

    return $fallbackPath;
}

// Acciones de Noticias
if ($isAuthed && $_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['news_action'])) {
    if (!$pdo) {
        $error = 'No hay conexión activa con SQL Server 2019.';
    } else {
        $act = $_POST['news_action'];
        try {
            if ($act === 'create') {
                $title    = trim((string)($_POST['title'] ?? ''));
                $category = trim((string)($_POST['category'] ?? 'EVENTO'));
                $content  = trim((string)($_POST['content'] ?? ''));
                $author   = trim((string)($_POST['author'] ?? $adminUser));

                if ($title === '' || $content === '') {
                    $error = 'El título y el contenido son obligatorios.';
                } else {
                    $sql = "INSERT INTO [{$n['table']}]
                                ([{$n['title']}], [{$n['category']}], [{$n['content']}], [{$n['author']}], [{$n['created_at']}])
                            VALUES
                                (:title, :category, :content, :author, GETDATE())";
                    $stmt = $pdo->prepare($sql);
                    $stmt->execute([
                        ':title'    => mb_substr($title, 0, 120),
                        ':category' => mb_substr($category !== '' ? $category : 'EVENTO', 0, 30),
                        ':content'  => $content,
                        ':author'   => mb_substr($author !== '' ? $author : $adminUser, 0, 20),
                    ]);
                    $notice = 'Noticia publicada correctamente.';
                }
            } elseif ($act === 'update') {
                $id       = (int)($_POST['id'] ?? 0);
                $title    = trim((string)($_POST['title'] ?? ''));
                $category = trim((string)($_POST['category'] ?? 'EVENTO'));
                $content  = trim((string)($_POST['content'] ?? ''));

                if ($id <= 0 || $title === '' || $content === '') {
                    $error = 'Datos inválidos para actualizar la noticia.';
                } else {
                    $sql = "UPDATE [{$n['table']}]
                            SET [{$n['title']}] = :title,
                                [{$n['category']}] = :category,
                                [{$n['content']}] = :content
                            WHERE [{$n['id']}] = :id";
                    $stmt = $pdo->prepare($sql);
                    $stmt->execute([
                        ':id'       => $id,
                        ':title'    => mb_substr($title, 0, 120),
                        ':category' => mb_substr($category !== '' ? $category : 'EVENTO', 0, 30),
                        ':content'  => $content,
                    ]);
                    $notice = "Noticia #{$id} actualizada.";
                }
            } elseif ($act === 'delete') {
                $id = (int)($_POST['id'] ?? 0);
                if ($id > 0) {
                    $sql = "DELETE FROM [{$n['table']}] WHERE [{$n['id']}] = :id";
                    $stmt = $pdo->prepare($sql);
                    $stmt->execute([':id' => $id]);
                    $notice = "Noticia #{$id} eliminada.";
                }
            }
        } catch (Throwable $e) {
            $error = 'Error al ejecutar en SQL Server (' . $n['table'] . '): ' . $e->getMessage();
        }
    }
}

// Acciones de WebShop en AdminCP
if ($isAuthed && $_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['shop_action'])) {
    $activeTab = 'webshop';
    if (!$pdo) {
        $error = 'No hay conexión activa con SQL Server 2019.';
    } else {
        $sAct = (string)$_POST['shop_action'];
        try {
            if ($sAct === 'save_item') {
                $editId = (int)($_POST['item_id'] ?? 0);
                $existingRow = null;
                if ($editId > 0) {
                    $stEx = $pdo->prepare("SELECT TOP 1 * FROM [dbo].[WEB_SHOP_ITEMS] WHERE [id] = :id");
                    $stEx->execute([':id' => $editId]);
                    $existingRow = $stEx->fetch() ?: null;
                }

                $catKey = trim((string)($_POST['catalog_key'] ?? ''));
                $catMeta = $catalogByKey[$catKey] ?? null;

                $itemSec  = $catMeta ? (int)$catMeta['sec'] : max(0, min(255, (int)($_POST['item_sec'] ?? 0)));
                $itemIdx  = $catMeta ? (int)$catMeta['idx'] : max(0, min(511, (int)($_POST['item_idx'] ?? 0)));
                $itemName = trim((string)($_POST['item_name'] ?? ''));
                if ($itemName === '' && $catMeta) {
                    $itemName = (string)$catMeta['name'];
                }

                $category = trim((string)($_POST['category'] ?? ($catMeta['sec_name'] ?? 'GENERAL')));
                $optType  = (string)($_POST['opt_type'] ?? ($catMeta['opt_type'] ?? 'misc'));
                if (!in_array($optType, ['weapon', 'set', 'shield', 'wing', 'jewelry', 'misc'], true)) {
                    $optType = 'misc';
                }

                $widthX   = max(1, min(8, (int)($_POST['width_x'] ?? ($catMeta['x'] ?? 1))));
                $heightY  = max(1, min(8, (int)($_POST['height_y'] ?? ($catMeta['y'] ?? 1))));
                $baseDur  = max(1, min(255, (int)($_POST['base_dur'] ?? ($catMeta['dur'] ?? 1))));
                $hasSkill = !empty($_POST['has_skill_avail']) ? 1 : (int)($catMeta['skill'] ?? 0);
                $is380Av  = !empty($_POST['is_380_avail']) ? 1 : (int)($catMeta['is_380'] ?? 0);

                $uploadErr = null;
                $fallbackImg = (string)($existingRow['image_path'] ?? '');
                $imgPath = resolveShopItemImage($_POST, $fallbackImg, $uploadErr);
                if ($uploadErr !== null) {
                    $error = $uploadErr;
                }

                $coinType = (string)($_POST['coin_type'] ?? 'WCoinC');
                if (!in_array($coinType, ['WCoinC', 'WCoinP', 'GoblinPoint'], true)) {
                    $coinType = 'WCoinC';
                }

                $basePrice      = max(0, (int)($_POST['base_price'] ?? 100));
                $maxLevel       = max(0, min(15, (int)($_POST['max_level'] ?? 15)));
                $pricePerLevel  = max(0, (int)($_POST['price_per_level'] ?? 10));
                $maxOption      = max(0, min(7, (int)($_POST['max_option'] ?? 7)));
                $pricePerOption = max(0, (int)($_POST['price_per_option'] ?? 10));
                $allowLuck      = !empty($_POST['allow_luck']) ? 1 : 0;
                $priceLuck      = max(0, (int)($_POST['price_luck'] ?? 25));
                $allowSkill     = !empty($_POST['allow_skill']) ? 1 : 0;
                $priceSkill     = max(0, (int)($_POST['price_skill'] ?? 25));
                $maxExcOpts     = max(0, min(6, (int)($_POST['max_exc_opts'] ?? 6)));
                $pricePerExc    = max(0, (int)($_POST['price_per_exc'] ?? 30));
                $allowAncient   = !empty($_POST['allow_ancient']) ? 1 : 0;
                $priceAncient   = max(0, (int)($_POST['price_ancient'] ?? 100));
                $allowHarmony   = !empty($_POST['allow_harmony']) ? 1 : 0;
                $priceHarmony   = max(0, (int)($_POST['price_harmony'] ?? 40));
                $allowOpt380    = !empty($_POST['allow_opt380']) ? 1 : 0;
                $priceOpt380    = max(0, (int)($_POST['price_opt380'] ?? 50));
                $maxSockets     = max(0, min(5, (int)($_POST['max_sockets'] ?? 0)));
                $pricePerSocket = max(0, (int)($_POST['price_per_socket'] ?? 35));
                $isActive       = !empty($_POST['is_active']) ? 1 : 0;

                if ($itemName === '') {
                    $error = 'Debes indicar el nombre del ítem o elegir uno del catálogo.';
                } else {
                    $params = [
                        ':sec'      => $itemSec,
                        ':idx'      => $itemIdx,
                        ':name'     => mb_substr($itemName, 0, 100),
                        ':cat'      => mb_substr($category !== '' ? $category : 'GENERAL', 0, 40),
                        ':otype'    => $optType,
                        ':wx'       => $widthX,
                        ':hy'       => $heightY,
                        ':dur'      => $baseDur,
                        ':hskill'   => $hasSkill,
                        ':i380'     => $is380Av,
                        ':img'      => mb_substr($imgPath, 0, 255),
                        ':ctype'    => $coinType,
                        ':bprice'   => $basePrice,
                        ':mlvl'     => $maxLevel,
                        ':plvl'     => $pricePerLevel,
                        ':mopt'     => $maxOption,
                        ':popt'     => $pricePerOption,
                        ':aluck'    => $allowLuck,
                        ':pluck'    => $priceLuck,
                        ':askill'   => $allowSkill,
                        ':pskill'   => $priceSkill,
                        ':mexc'     => $maxExcOpts,
                        ':pexc'     => $pricePerExc,
                        ':aanc'     => $allowAncient,
                        ':panc'     => $priceAncient,
                        ':aharm'    => $allowHarmony,
                        ':pharm'    => $priceHarmony,
                        ':a380'     => $allowOpt380,
                        ':p380'     => $priceOpt380,
                        ':msock'    => $maxSockets,
                        ':psock'    => $pricePerSocket,
                        ':act'      => $isActive,
                    ];

                    if ($editId > 0 && $existingRow) {
                        $params[':id'] = $editId;
                        $sqlSave = "UPDATE [dbo].[WEB_SHOP_ITEMS] SET
                                        [item_sec] = :sec, [item_idx] = :idx, [item_name] = :name,
                                        [category] = :cat, [opt_type] = :otype, [width_x] = :wx, [height_y] = :hy,
                                        [base_dur] = :dur, [has_skill_avail] = :hskill, [is_380_avail] = :i380,
                                        [image_path] = :img, [coin_type] = :ctype, [base_price] = :bprice,
                                        [max_level] = :mlvl, [price_per_level] = :plvl,
                                        [max_option] = :mopt, [price_per_option] = :popt,
                                        [allow_luck] = :aluck, [price_luck] = :pluck,
                                        [allow_skill] = :askill, [price_skill] = :pskill,
                                        [max_exc_opts] = :mexc, [price_per_exc] = :pexc,
                                        [allow_ancient] = :aanc, [price_ancient] = :panc,
                                        [allow_harmony] = :aharm, [price_harmony] = :pharm,
                                        [allow_opt380] = :a380, [price_opt380] = :p380,
                                        [max_sockets] = :msock, [price_per_socket] = :psock,
                                        [is_active] = :act
                                    WHERE [id] = :id";
                        $pdo->prepare($sqlSave)->execute($params);
                        $notice = "Ítem #{$editId} ({$itemName}) actualizado en el WebShop.";
                    } else {
                        $sqlSave = "INSERT INTO [dbo].[WEB_SHOP_ITEMS]
                                        ([item_sec], [item_idx], [item_name], [category], [opt_type], [width_x], [height_y],
                                         [base_dur], [has_skill_avail], [is_380_avail], [image_path], [coin_type], [base_price],
                                         [max_level], [price_per_level], [max_option], [price_per_option],
                                         [allow_luck], [price_luck], [allow_skill], [price_skill],
                                         [max_exc_opts], [price_per_exc], [allow_ancient], [price_ancient],
                                         [allow_harmony], [price_harmony], [allow_opt380], [price_opt380],
                                         [max_sockets], [price_per_socket], [is_active])
                                    VALUES
                                        (:sec, :idx, :name, :cat, :otype, :wx, :hy,
                                         :dur, :hskill, :i380, :img, :ctype, :bprice,
                                         :mlvl, :plvl, :mopt, :popt,
                                         :aluck, :pluck, :askill, :pskill,
                                         :mexc, :pexc, :aanc, :panc,
                                         :aharm, :pharm, :a380, :p380,
                                         :msock, :psock, :act)";
                        $pdo->prepare($sqlSave)->execute($params);
                        $notice = "Ítem '{$itemName}' agregado al WebShop.";
                    }
                }
            } elseif ($sAct === 'toggle_item') {
                $id = (int)($_POST['id'] ?? 0);
                if ($id > 0) {
                    $pdo->prepare("UPDATE [dbo].[WEB_SHOP_ITEMS] SET [is_active] = CASE WHEN [is_active] = 1 THEN 0 ELSE 1 END WHERE [id] = :id")
                        ->execute([':id' => $id]);
                    $notice = "Estado del ítem #{$id} actualizado.";
                }
            } elseif ($sAct === 'delete_item') {
                $id = (int)($_POST['id'] ?? 0);
                if ($id > 0) {
                    $pdo->prepare("DELETE FROM [dbo].[WEB_SHOP_ITEMS] WHERE [id] = :id")->execute([':id' => $id]);
                    $notice = "Ítem #{$id} eliminado del WebShop.";
                }
            }
        } catch (Throwable $e) {
            $error = 'Error en WEB_SHOP_ITEMS: ' . $e->getMessage();
        }
    }
}

$editingNews = null;
$allNews = [];
$editingShopItem = null;
$allShopItems = [];
$galleryImages = listItemImages();

if ($isAuthed && $pdo) {
    try {
        if (isset($_GET['edit'])) {
            $editId = (int)$_GET['edit'];
            if ($editId > 0) {
                $stmt = $pdo->prepare("SELECT [{$n['id']}] AS id, [{$n['title']}] AS title, [{$n['category']}] AS category, [{$n['content']}] AS content, [{$n['author']}] AS author FROM [{$n['table']}] WHERE [{$n['id']}] = :id");
                $stmt->execute([':id' => $editId]);
                $editingNews = $stmt->fetch() ?: null;
            }
        }
        $stmtAll = $pdo->query("SELECT TOP 50 [{$n['id']}] AS id, [{$n['title']}] AS title, [{$n['category']}] AS category, [{$n['content']}] AS content, [{$n['author']}] AS author, CONVERT(VARCHAR(16), [{$n['created_at']}], 120) AS created_at FROM [{$n['table']}] ORDER BY [{$n['id']}] DESC");
        $allNews = $stmtAll->fetchAll();
    } catch (Throwable $e) {
        if ($activeTab === 'news') {
            $error = $error ?: ('Error al leer ' . $n['table'] . ': ' . $e->getMessage());
        }
    }

    try {
        if (isset($_GET['edit_shop'])) {
            $activeTab = 'webshop';
            $sid = (int)$_GET['edit_shop'];
            if ($sid > 0) {
                $stEdit = $pdo->prepare("SELECT TOP 1 * FROM [dbo].[WEB_SHOP_ITEMS] WHERE [id] = :id");
                $stEdit->execute([':id' => $sid]);
                $editingShopItem = $stEdit->fetch() ?: null;
            }
        }
        $allShopItems = $pdo->query("SELECT * FROM [dbo].[WEB_SHOP_ITEMS] ORDER BY [id] DESC")->fetchAll();
    } catch (Throwable $e) {
        if ($activeTab === 'webshop') {
            $error = $error ?: ('Error al leer WEB_SHOP_ITEMS: ' . $e->getMessage());
        }
    }
}

$curEditImg = trim((string)($editingShopItem['image_path'] ?? ''));
$previewImgSrc = ($curEditImg !== '') ? ('../' . ltrim($curEditImg, '/')) : '../assets/img/items/_default.svg';
?>
<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>AdminCP — <?= htmlspecialchars($SERVER_CONFIG['name']) ?></title>
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Cinzel:wght@500;600;700&family=Inter:wght@400;500;600;700&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="../assets/css/style.css">
    <style>
        .admincp-wrap { max-width: 1220px; margin: 40px auto; padding: 0 24px; }
        .admincp-grid { display: grid; grid-template-columns: 1fr 1.35fr; gap: 24px; align-items: start; }
        .admincp-login-card { max-width: 480px; margin: 60px auto; }
        .admin-tabs { display: flex; gap: 10px; margin-bottom: 24px; flex-wrap: wrap; }
        .admin-tab-btn {
            padding: 10px 18px;
            border: 1px solid var(--border-strong);
            background: rgba(14, 25, 54, 0.65);
            color: #dce6ff;
            font-size: 0.78rem;
            font-weight: 700;
            letter-spacing: 0.12em;
            text-transform: uppercase;
            cursor: pointer;
        }
        .admin-tab-btn.active { background: var(--white-btn); color: var(--white-btn-text); }
        .form-row-2 { display: grid; grid-template-columns: 1fr 1fr; gap: 12px; }
        .form-row-3 { display: grid; grid-template-columns: repeat(3, 1fr); gap: 12px; }
        .img-picker-box {
            border: 1px solid var(--border-subtle);
            background: rgba(7, 13, 30, 0.75);
            padding: 14px;
            margin-bottom: 18px;
        }
        .img-preview-row { display: flex; align-items: center; gap: 14px; margin-bottom: 12px; }
        .img-preview-thumb {
            width: 68px; height: 68px; object-fit: contain;
            background: #091126; border: 1px solid var(--border-strong); padding: 4px;
        }
        .gallery-mini-grid {
            display: grid; grid-template-columns: repeat(auto-fill, minmax(64px, 1fr));
            gap: 8px; max-height: 150px; overflow-y: auto; margin-top: 10px;
        }
        .gallery-thumb-btn {
            border: 1px solid var(--border-subtle); background: #0a142e; padding: 4px;
            cursor: pointer; display: flex; flex-direction: column; align-items: center; gap: 2px;
        }
        .gallery-thumb-btn.selected { border-color: #ffffff; background: rgba(91, 140, 255, 0.25); }
        .gallery-thumb-btn img { width: 44px; height: 44px; object-fit: contain; }
        .gallery-thumb-btn span { font-size: 0.6rem; color: var(--text-muted); max-width: 58px; overflow: hidden; text-overflow: ellipsis; white-space: nowrap; }
        @media (max-width: 960px) {
            .admincp-grid, .form-row-2, .form-row-3 { grid-template-columns: 1fr; }
        }
    </style>
</head>
<body>
    <header class="navbar">
        <div class="container navbar-inner">
            <a href="../index.php" class="brand">
                <span class="brand-logo">M</span>
                <div class="brand-text">
                    <span class="brand-title"><?= htmlspecialchars($SERVER_CONFIG['name']) ?></span>
                    <span class="brand-sub">AdminCP / Panel GM</span>
                </div>
            </a>
            <div class="nav-actions">
                <a href="../index.php" class="btn-nav-login">&larr; Volver al Portal</a>
                <?php if ($isAuthed): ?>
                    <a href="index.php?logout=1" class="btn-nav-login">Salir AdminCP</a>
                <?php endif; ?>
            </div>
        </div>
    </header>

    <?php if (!$isAuthed): ?>
        <div class="admincp-login-card panel-box">
            <div class="panel-kicker">ACCESO RESTRINGIDO A GM / ADMINISTRADORES</div>
            <h1 class="panel-title" style="margin-bottom: 18px;">ADMINCP LOGIN</h1>

            <?php if ($error !== ''): ?>
                <div class="news-box-notice" style="border-color: rgba(248,113,113,0.5); color: #fca5a5; margin-bottom: 16px;">
                    <?= htmlspecialchars($error) ?>
                </div>
            <?php endif; ?>

            <form method="POST" autocomplete="off">
                <input type="hidden" name="action" value="admincp_login">
                <div class="form-group">
                    <label class="form-label" for="adm_user">Cuenta GM / Administrador</label>
                    <input class="form-input" type="text" id="adm_user" name="username" maxlength="10" placeholder="Ej: GameMaster o admin">
                </div>
                <div class="form-group">
                    <label class="form-label" for="adm_pass">Contraseña de la Cuenta</label>
                    <input class="form-input" type="password" id="adm_pass" name="password" maxlength="12" placeholder="••••••••">
                </div>
                <div class="form-group">
                    <label class="form-label" for="adm_key">Clave Maestra AdminCP (opcional)</label>
                    <input class="form-input" type="password" id="adm_key" name="master_key" placeholder="Clave maestra de config.php">
                </div>
                <button type="submit" class="btn-full-white">ENTRAR AL PANEL DE ADMINISTRACIÓN &rarr;</button>
            </form>
        </div>
    <?php else: ?>
        <div class="admincp-wrap">
            <div class="section-header-split" style="margin-bottom: 22px;">
                <div>
                    <div class="eyebrow">PANEL DE ADMINISTRACIÓN</div>
                    <h1 class="section-title">ADMINCP &bull; <?= htmlspecialchars(strtoupper(match ($activeTab) {
                        'workshop' => 'TALLER',
                        'webshop' => 'WEBSHOP',
                        'modules' => 'MÓDULOS',
                        default => 'NOTICIAS',
                    })) ?></h1>
                </div>
                <div class="news-box-notice" style="padding: 14px 18px;">
                    GM / Admin autenticado: <strong><?= htmlspecialchars($adminUser) ?></strong>
                </div>
            </div>

            <div class="admin-tabs">
                <a href="index.php?tab=news" class="admin-tab-btn <?= $activeTab === 'news' ? 'active' : '' ?>">Noticias del Portal</a>
                <a href="index.php?tab=webshop" class="admin-tab-btn <?= $activeTab === 'webshop' ? 'active' : '' ?>">Gestor WebShop (Ítems &amp; Imágenes)</a>
                <a href="index.php?tab=workshop" class="admin-tab-btn <?= $activeTab === 'workshop' ? 'active' : '' ?>">Precios del Taller</a>
                <a href="index.php?tab=modules" class="admin-tab-btn <?= $activeTab === 'modules' ? 'active' : '' ?>">Módulos del Portal</a>
            </div>

            <?php if ($notice !== ''): ?>
                <div class="news-box-notice" style="border-color: rgba(52,211,153,0.45); color: #6ee7b7; margin-bottom: 20px;">
                    <?= htmlspecialchars($notice) ?>
                </div>
            <?php endif; ?>
            <?php if ($error !== ''): ?>
                <div class="news-box-notice" style="border-color: rgba(248,113,113,0.5); color: #fca5a5; margin-bottom: 20px;">
                    <?= htmlspecialchars($error) ?>
                </div>
            <?php endif; ?>

            <?php if ($activeTab === 'news'): ?>
                <div class="admincp-grid">
                    <div class="panel-box">
                        <div class="panel-kicker"><?= $editingNews ? 'EDITAR NOTICIA #' . (int)$editingNews['id'] : 'NUEVA NOTICIA' ?></div>
                        <h2 class="panel-title" style="margin-bottom: 20px;">
                            <?= $editingNews ? 'MODIFICAR PUBLICACIÓN' : 'PUBLICAR NOTICIA' ?>
                        </h2>

                        <form method="POST">
                            <input type="hidden" name="tab" value="news">
                            <input type="hidden" name="news_action" value="<?= $editingNews ? 'update' : 'create' ?>">
                            <?php if ($editingNews): ?>
                                <input type="hidden" name="id" value="<?= (int)$editingNews['id'] ?>">
                            <?php endif; ?>

                            <div class="form-group">
                                <label class="form-label" for="title">Título</label>
                                <input class="form-input" type="text" id="title" name="title" maxlength="120" required
                                       value="<?= htmlspecialchars((string)($editingNews['title'] ?? '')) ?>">
                            </div>

                            <div class="form-group">
                                <label class="form-label" for="category">Categoría</label>
                                <input class="form-input" type="text" id="category" name="category" maxlength="30" required
                                       value="<?= htmlspecialchars((string)($editingNews['category'] ?? 'EVENTO')) ?>">
                            </div>

                            <div class="form-group">
                                <label class="form-label" for="author">Autor / GM</label>
                                <input class="form-input" type="text" id="author" name="author" maxlength="20"
                                       value="<?= htmlspecialchars((string)($editingNews['author'] ?? $adminUser)) ?>">
                            </div>

                            <div class="form-group">
                                <label class="form-label" for="content">Contenido</label>
                                <textarea class="form-input" id="content" name="content" rows="5" required><?= htmlspecialchars((string)($editingNews['content'] ?? '')) ?></textarea>
                            </div>

                            <button type="submit" class="btn-full-white">
                                <?= $editingNews ? 'GUARDAR CAMBIOS' : 'PUBLICAR NOTICIA' ?>
                            </button>
                        </form>
                    </div>

                    <div class="panel-box">
                        <div class="panel-kicker">BASE DE DATOS: <?= htmlspecialchars($n['table']) ?></div>
                        <h2 class="panel-title" style="margin-bottom: 20px;">NOTICIAS PUBLICADAS</h2>

                        <?php if (empty($allNews)): ?>
                            <div class="news-box-notice">No hay noticias registradas todavía.</div>
                        <?php else: ?>
                            <div style="overflow-x:auto;">
                                <table class="mu-table">
                                    <thead>
                                        <tr>
                                            <th>ID</th>
                                            <th>TÍTULO</th>
                                            <th>CATEGORÍA</th>
                                            <th>FECHA</th>
                                            <th>ACCIONES</th>
                                        </tr>
                                    </thead>
                                    <tbody>
                                        <?php foreach ($allNews as $row): ?>
                                            <tr>
                                                <td class="rank-num">#<?= (int)$row['id'] ?></td>
                                                <td class="char-name"><?= htmlspecialchars((string)$row['title']) ?></td>
                                                <td class="class-pill"><?= htmlspecialchars((string)$row['category']) ?></td>
                                                <td><?= htmlspecialchars((string)$row['created_at']) ?></td>
                                                <td style="white-space:nowrap; display:flex; gap:8px;">
                                                    <a href="index.php?tab=news&edit=<?= (int)$row['id'] ?>" class="btn-copy">Editar</a>
                                                    <form method="POST" style="display:inline;" onsubmit="return confirm('¿Eliminar esta noticia?');">
                                                        <input type="hidden" name="tab" value="news">
                                                        <input type="hidden" name="news_action" value="delete">
                                                        <input type="hidden" name="id" value="<?= (int)$row['id'] ?>">
                                                        <button type="submit" class="btn-copy">Borrar</button>
                                                    </form>
                                                </td>
                                            </tr>
                                        <?php endforeach; ?>
                                    </tbody>
                                </table>
                            </div>
                        <?php endif; ?>
                    </div>
                </div>
            <?php elseif ($activeTab === 'webshop'): ?>
                <div class="admincp-grid">
                    <div class="panel-box">
                        <div class="panel-kicker"><?= $editingShopItem ? 'EDITAR ÍTEM #' . (int)$editingShopItem['id'] : 'AGREGAR ÍTEM DESDE ITEM.TXT' ?></div>
                        <h2 class="panel-title" style="margin-bottom: 18px;">
                            <?= $editingShopItem ? 'MODIFICAR ÍTEM WEBSHOP' : 'NUEVO ÍTEM WEBSHOP' ?>
                        </h2>

                        <form method="POST" enctype="multipart/form-data" id="shopItemForm">
                            <input type="hidden" name="tab" value="webshop">
                            <input type="hidden" name="shop_action" value="save_item">
                            <input type="hidden" name="item_id" value="<?= (int)($editingShopItem['id'] ?? 0) ?>">

                            <div class="form-group">
                                <label class="form-label" for="catalog_key">Autocompletar desde tu Item.txt (<?= count($catalog) ?> ítems)</label>
                                <select id="catalog_key" name="catalog_key" class="form-input">
                                    <option value="">-- Seleccionar del Item.txt o escribir manual --</option>
                                    <?php foreach ($catalog as $ci): ?>
                                        <?php
                                            $selKey = ($editingShopItem && (int)$editingShopItem['item_sec'] === (int)$ci['sec'] && (int)$editingShopItem['item_idx'] === (int)$ci['idx']) ? 'selected' : '';
                                        ?>
                                        <option value="<?= htmlspecialchars($ci['key']) ?>"
                                                data-sec="<?= (int)$ci['sec'] ?>"
                                                data-idx="<?= (int)$ci['idx'] ?>"
                                                data-name="<?= htmlspecialchars($ci['name']) ?>"
                                                data-secname="<?= htmlspecialchars($ci['sec_name']) ?>"
                                                data-x="<?= (int)$ci['x'] ?>"
                                                data-y="<?= (int)$ci['y'] ?>"
                                                data-dur="<?= (int)$ci['dur'] ?>"
                                                data-skill="<?= (int)$ci['skill'] ?>"
                                                data-is380="<?= (int)$ci['is_380'] ?>"
                                                data-opttype="<?= htmlspecialchars($ci['opt_type']) ?>"
                                                <?= $selKey ?>>
                                            [<?= (int)$ci['sec'] ?>:<?= (int)$ci['idx'] ?>] <?= htmlspecialchars($ci['name']) ?> (<?= (int)$ci['x'] ?>x<?= (int)$ci['y'] ?>)
                                        </option>
                                    <?php endforeach; ?>
                                </select>
                            </div>

                            <div class="form-row-3">
                                <div class="form-group">
                                    <label class="form-label" for="item_sec">Sección (0..255)</label>
                                    <input class="form-input" type="number" id="item_sec" name="item_sec" min="0" max="255" required
                                           value="<?= (int)($editingShopItem['item_sec'] ?? 0) ?>">
                                </div>
                                <div class="form-group">
                                    <label class="form-label" for="item_idx">Index (0..511)</label>
                                    <input class="form-input" type="number" id="item_idx" name="item_idx" min="0" max="511" required
                                           value="<?= (int)($editingShopItem['item_idx'] ?? 0) ?>">
                                </div>
                                <div class="form-group">
                                    <label class="form-label" for="opt_type">Tipo Opciones</label>
                                    <?php $curOt = (string)($editingShopItem['opt_type'] ?? 'weapon'); ?>
                                    <select id="opt_type" name="opt_type" class="form-input">
                                        <option value="weapon" <?= $curOt === 'weapon' ? 'selected' : '' ?>>Arma (Weapon)</option>
                                        <option value="set" <?= $curOt === 'set' ? 'selected' : '' ?>>Set / Parte</option>
                                        <option value="shield" <?= $curOt === 'shield' ? 'selected' : '' ?>>Escudo</option>
                                        <option value="wing" <?= $curOt === 'wing' ? 'selected' : '' ?>>Ala / Capa</option>
                                        <option value="jewelry" <?= $curOt === 'jewelry' ? 'selected' : '' ?>>Ring / Pendant</option>
                                        <option value="misc" <?= $curOt === 'misc' ? 'selected' : '' ?>>Pet / Joya / Misc</option>
                                    </select>
                                </div>
                            </div>

                            <div class="form-row-2">
                                <div class="form-group">
                                    <label class="form-label" for="item_name">Nombre del Ítem</label>
                                    <input class="form-input" type="text" id="item_name" name="item_name" maxlength="100" required
                                           value="<?= htmlspecialchars((string)($editingShopItem['item_name'] ?? '')) ?>">
                                </div>
                                <div class="form-group">
                                    <label class="form-label" for="category">Categoría Visible</label>
                                    <input class="form-input" type="text" id="category" name="category" maxlength="40"
                                           value="<?= htmlspecialchars((string)($editingShopItem['category'] ?? 'ESPADAS')) ?>">
                                </div>
                            </div>

                            <div class="form-row-3">
                                <div class="form-group">
                                    <label class="form-label" for="width_x">Ancho X (1..8)</label>
                                    <input class="form-input" type="number" id="width_x" name="width_x" min="1" max="8"
                                           value="<?= (int)($editingShopItem['width_x'] ?? 1) ?>">
                                </div>
                                <div class="form-group">
                                    <label class="form-label" for="height_y">Alto Y (1..8)</label>
                                    <input class="form-input" type="number" id="height_y" name="height_y" min="1" max="8"
                                           value="<?= (int)($editingShopItem['height_y'] ?? 2) ?>">
                                </div>
                                <div class="form-group">
                                    <label class="form-label" for="base_dur">Durabilidad Base</label>
                                    <input class="form-input" type="number" id="base_dur" name="base_dur" min="1" max="255"
                                           value="<?= (int)($editingShopItem['base_dur'] ?? 255) ?>">
                                </div>
                            </div>

                            <!-- GESTOR DUAL DE IMAGEN: SUBIR ARCHIVO O ELEGIR DE GALERÍA LOCAL -->
                            <div class="img-picker-box">
                                <div class="panel-kicker" style="margin-bottom:8px;">IMAGEN DEL ÍTEM (SUBIR ARCHIVO O GALERÍA LOCAL)</div>
                                <div class="img-preview-row">
                                    <img id="shopImgPreview" src="<?= htmlspecialchars($previewImgSrc) ?>"
                                         onerror="this.onerror=null;this.src='../assets/img/items/_default.svg';"
                                         alt="Vista previa" class="img-preview-thumb">
                                    <div style="flex:1;">
                                        <div class="form-group" style="margin-bottom:8px;">
                                            <label class="form-label" for="item_image_file">1) Subir nueva imagen (PNG, JPG, WEBP, GIF)</label>
                                            <input type="file" id="item_image_file" name="item_image_file" accept=".png,.jpg,.jpeg,.webp,.gif,.svg" class="form-input" style="padding:7px;">
                                        </div>
                                        <div class="form-group" style="margin-bottom:0;">
                                            <label class="form-label" for="image_path">Ruta guardada en BD (se llena sola al subir o elegir)</label>
                                            <input type="text" id="image_path" name="image_path" class="form-input"
                                                   placeholder="assets/img/items/bone_blade.png"
                                                   value="<?= htmlspecialchars($curEditImg) ?>">
                                        </div>
                                    </div>
                                </div>

                                <label class="form-label" for="gallery_image">2) O elige una imagen ya existente en assets/img/items/</label>
                                <select id="gallery_image" name="gallery_image" class="form-input">
                                    <option value="">-- Mantener actual o usar subida --</option>
                                    <?php foreach ($galleryImages as $gImg): ?>
                                        <option value="<?= htmlspecialchars($gImg) ?>" <?= $curEditImg === $gImg ? 'selected' : '' ?>>
                                            <?= htmlspecialchars(basename($gImg)) ?> (<?= htmlspecialchars($gImg) ?>)
                                        </option>
                                    <?php endforeach; ?>
                                </select>

                                <?php if (!empty($galleryImages)): ?>
                                    <div class="gallery-mini-grid" id="galleryMiniGrid">
                                        <?php foreach ($galleryImages as $gImg): ?>
                                            <button type="button"
                                                    class="gallery-thumb-btn <?= $curEditImg === $gImg ? 'selected' : '' ?>"
                                                    data-img="<?= htmlspecialchars($gImg) ?>"
                                                    title="<?= htmlspecialchars($gImg) ?>">
                                                <img src="../<?= htmlspecialchars($gImg) ?>"
                                                     onerror="this.onerror=null;this.src='../assets/img/items/_default.svg';"
                                                     alt="">
                                                <span><?= htmlspecialchars(basename($gImg)) ?></span>
                                            </button>
                                        <?php endforeach; ?>
                                    </div>
                                <?php endif; ?>
                            </div>

                            <!-- MONEDA Y PRECIOS -->
                            <div class="form-row-2">
                                <div class="form-group">
                                    <label class="form-label" for="coin_type">Moneda de Cobro</label>
                                    <?php $curCoin = (string)($editingShopItem['coin_type'] ?? 'WCoinC'); ?>
                                    <select id="coin_type" name="coin_type" class="form-input">
                                        <option value="WCoinC" <?= $curCoin === 'WCoinC' ? 'selected' : '' ?>>WCoinC</option>
                                        <option value="WCoinP" <?= $curCoin === 'WCoinP' ? 'selected' : '' ?>>WCoinP</option>
                                        <option value="GoblinPoint" <?= $curCoin === 'GoblinPoint' ? 'selected' : '' ?>>GoblinPoint</option>
                                    </select>
                                </div>
                                <div class="form-group">
                                    <label class="form-label" for="base_price">Precio Base</label>
                                    <input class="form-input" type="number" id="base_price" name="base_price" min="0" required
                                           value="<?= (int)($editingShopItem['base_price'] ?? 150) ?>">
                                </div>
                            </div>

                            <div class="form-row-2">
                                <div class="form-group">
                                    <label class="form-label" for="max_level">Nivel Máximo (+0..15)</label>
                                    <input class="form-input" type="number" id="max_level" name="max_level" min="0" max="15"
                                           value="<?= (int)($editingShopItem['max_level'] ?? 15) ?>">
                                </div>
                                <div class="form-group">
                                    <label class="form-label" for="price_per_level">Costo por +1 Nivel</label>
                                    <input class="form-input" type="number" id="price_per_level" name="price_per_level" min="0"
                                           value="<?= (int)($editingShopItem['price_per_level'] ?? 10) ?>">
                                </div>
                            </div>

                            <div class="form-row-2">
                                <div class="form-group">
                                    <label class="form-label" for="max_option">Option Máxima (0..7)</label>
                                    <input class="form-input" type="number" id="max_option" name="max_option" min="0" max="7"
                                           value="<?= (int)($editingShopItem['max_option'] ?? 7) ?>">
                                </div>
                                <div class="form-group">
                                    <label class="form-label" for="price_per_option">Costo por Option</label>
                                    <input class="form-input" type="number" id="price_per_option" name="price_per_option" min="0"
                                           value="<?= (int)($editingShopItem['price_per_option'] ?? 10) ?>">
                                </div>
                            </div>

                            <div class="form-row-2">
                                <div class="form-group">
                                    <label class="form-label" for="max_exc_opts">Máx. Opciones Exc (0..6)</label>
                                    <input class="form-input" type="number" id="max_exc_opts" name="max_exc_opts" min="0" max="6"
                                           value="<?= (int)($editingShopItem['max_exc_opts'] ?? 6) ?>">
                                </div>
                                <div class="form-group">
                                    <label class="form-label" for="price_per_exc">Costo por Opción Exc</label>
                                    <input class="form-input" type="number" id="price_per_exc" name="price_per_exc" min="0"
                                           value="<?= (int)($editingShopItem['price_per_exc'] ?? 30) ?>">
                                </div>
                            </div>

                            <div class="form-row-3">
                                <div class="form-group">
                                    <label class="form-label" for="price_luck">Costo Luck</label>
                                    <input class="form-input" type="number" id="price_luck" name="price_luck" min="0"
                                           value="<?= (int)($editingShopItem['price_luck'] ?? 25) ?>">
                                </div>
                                <div class="form-group">
                                    <label class="form-label" for="price_skill">Costo Skill</label>
                                    <input class="form-input" type="number" id="price_skill" name="price_skill" min="0"
                                           value="<?= (int)($editingShopItem['price_skill'] ?? 25) ?>">
                                </div>
                                <div class="form-group">
                                    <label class="form-label" for="price_ancient">Costo Ancient</label>
                                    <input class="form-input" type="number" id="price_ancient" name="price_ancient" min="0"
                                           value="<?= (int)($editingShopItem['price_ancient'] ?? 100) ?>">
                                </div>
                            </div>

                            <div class="form-row-3">
                                <div class="form-group">
                                    <label class="form-label" for="price_harmony">Costo Harmony</label>
                                    <input class="form-input" type="number" id="price_harmony" name="price_harmony" min="0"
                                           value="<?= (int)($editingShopItem['price_harmony'] ?? 40) ?>">
                                </div>
                                <div class="form-group">
                                    <label class="form-label" for="price_opt380">Costo Opción 380</label>
                                    <input class="form-input" type="number" id="price_opt380" name="price_opt380" min="0"
                                           value="<?= (int)($editingShopItem['price_opt380'] ?? 50) ?>">
                                </div>
                                <div class="form-group">
                                    <label class="form-label" for="price_per_socket">Costo / Socket (0..5)</label>
                                    <input class="form-input" type="number" id="price_per_socket" name="price_per_socket" min="0"
                                           value="<?= (int)($editingShopItem['price_per_socket'] ?? 35) ?>">
                                </div>
                            </div>

                            <div class="form-group">
                                <label class="form-label" for="max_sockets">Sockets Máximos (0..5)</label>
                                <input class="form-input" type="number" id="max_sockets" name="max_sockets" min="0" max="5"
                                       value="<?= (int)($editingShopItem['max_sockets'] ?? 0) ?>">
                            </div>

                            <div style="display:grid; grid-template-columns: repeat(2, 1fr); gap:8px; margin-bottom:16px; font-size:0.84rem;">
                                <label><input type="checkbox" name="allow_luck" value="1" <?= !empty($editingShopItem['allow_luck']) || !$editingShopItem ? 'checked' : '' ?>> Permitir Luck</label>
                                <label><input type="checkbox" name="allow_skill" value="1" <?= !empty($editingShopItem['allow_skill']) || !$editingShopItem ? 'checked' : '' ?>> Permitir Skill</label>
                                <label><input type="checkbox" name="allow_ancient" value="1" <?= !empty($editingShopItem['allow_ancient']) ? 'checked' : '' ?>> Permitir Ancient</label>
                                <label><input type="checkbox" name="allow_harmony" value="1" <?= !empty($editingShopItem['allow_harmony']) ? 'checked' : '' ?>> Permitir Harmony</label>
                                <label><input type="checkbox" name="allow_opt380" value="1" <?= !empty($editingShopItem['allow_opt380']) ? 'checked' : '' ?>> Permitir Opción 380</label>
                                <label><input type="checkbox" name="is_active" value="1" <?= (!isset($editingShopItem['is_active']) || (int)$editingShopItem['is_active'] === 1) ? 'checked' : '' ?>> Ítem Activo en Tienda</label>
                            </div>

                            <input type="hidden" id="has_skill_avail" name="has_skill_avail" value="<?= (int)($editingShopItem['has_skill_avail'] ?? 1) ?>">
                            <input type="hidden" id="is_380_avail" name="is_380_avail" value="<?= (int)($editingShopItem['is_380_avail'] ?? 1) ?>">

                            <button type="submit" class="btn-full-white">
                                <?= $editingShopItem ? 'GUARDAR CAMBIOS DEL ÍTEM' : 'GUARDAR ÍTEM EN WEBSHOP' ?>
                            </button>
                            <?php if ($editingShopItem): ?>
                                <div style="margin-top:10px; text-align:center;">
                                    <a href="index.php?tab=webshop" class="btn-ghost-arrow">Cancelar edición</a>
                                </div>
                            <?php endif; ?>
                        </form>
                    </div>

                    <div class="panel-box">
                        <div class="panel-kicker">BASE DE DATOS: WEB_SHOP_ITEMS (<?= count($allShopItems) ?>)</div>
                        <h2 class="panel-title" style="margin-bottom: 18px;">ÍTEMS EN TIENDA</h2>

                        <?php if (empty($allShopItems)): ?>
                            <div class="news-box-notice">No hay ítems registrados en WEB_SHOP_ITEMS.</div>
                        <?php else: ?>
                            <div style="overflow-x:auto;">
                                <table class="mu-table">
                                    <thead>
                                        <tr>
                                            <th>ICONO</th>
                                            <th>ÍTEM</th>
                                            <th>SEC:IDX</th>
                                            <th>PRECIO</th>
                                            <th>ESTADO</th>
                                            <th>ACCIONES</th>
                                        </tr>
                                    </thead>
                                    <tbody>
                                        <?php foreach ($allShopItems as $si): ?>
                                            <?php
                                                $ip = trim((string)($si['image_path'] ?? ''));
                                                $src = ($ip !== '') ? ('../' . ltrim($ip, '/')) : '../assets/img/items/_default.svg';
                                            ?>
                                            <tr>
                                                <td>
                                                    <img src="<?= htmlspecialchars($src) ?>"
                                                         onerror="this.onerror=null;this.src='../assets/img/items/_default.svg';"
                                                         alt="" style="width:36px;height:36px;object-fit:contain;background:#091126;border:1px solid var(--border-subtle);">
                                                </td>
                                                <td class="char-name">
                                                    <?= htmlspecialchars((string)$si['item_name']) ?><br>
                                                    <small class="class-pill"><?= (int)$si['width_x'] ?>x<?= (int)$si['height_y'] ?> &bull; <?= htmlspecialchars((string)$si['category']) ?></small>
                                                </td>
                                                <td class="rank-num"><?= (int)$si['item_sec'] ?>:<?= (int)$si['item_idx'] ?></td>
                                                <td><?= number_format((int)$si['base_price']) ?> <?= htmlspecialchars((string)$si['coin_type']) ?></td>
                                                <td><?= ((int)$si['is_active'] === 1) ? 'ACTIVO' : 'PAUSADO' ?></td>
                                                <td style="white-space:nowrap; display:flex; gap:6px; flex-wrap:wrap;">
                                                    <a href="index.php?tab=webshop&edit_shop=<?= (int)$si['id'] ?>" class="btn-copy">Editar</a>
                                                    <form method="POST" style="display:inline;">
                                                        <input type="hidden" name="tab" value="webshop">
                                                        <input type="hidden" name="shop_action" value="toggle_item">
                                                        <input type="hidden" name="id" value="<?= (int)$si['id'] ?>">
                                                        <button type="submit" class="btn-copy"><?= ((int)$si['is_active'] === 1) ? 'Pausar' : 'Activar' ?></button>
                                                    </form>
                                                    <form method="POST" style="display:inline;" onsubmit="return confirm('¿Eliminar este ítem?');">
                                                        <input type="hidden" name="tab" value="webshop">
                                                        <input type="hidden" name="shop_action" value="delete_item">
                                                        <input type="hidden" name="id" value="<?= (int)$si['id'] ?>">
                                                        <button type="submit" class="btn-copy">Borrar</button>
                                                    </form>
                                                </td>
                                            </tr>
                                        <?php endforeach; ?>
                                    </tbody>
                                </table>
                            </div>
                        <?php endif; ?>
                    </div>
                </div>
            <?php elseif ($activeTab === 'modules'): ?>
                <?php include __DIR__ . '/modules_admin_section.php'; ?>
            <?php else: ?>
                <?php $adminCsrfTokenForWorkshop = $adminCsrfToken; include __DIR__ . '/workshop_admin_section.php'; ?>
            <?php endif; ?>
        </div>

        <script>
        (function() {
            const catSel = document.getElementById('catalog_key');
            if (catSel) {
                catSel.addEventListener('change', () => {
                    const opt = catSel.options[catSel.selectedIndex];
                    if (!opt || !opt.value) return;
                    const setVal = (id, v) => { const el = document.getElementById(id); if (el) el.value = v; };
                    setVal('item_sec', opt.dataset.sec || '0');
                    setVal('item_idx', opt.dataset.idx || '0');
                    setVal('item_name', opt.dataset.name || '');
                    setVal('category', opt.dataset.secname || 'GENERAL');
                    setVal('width_x', opt.dataset.x || '1');
                    setVal('height_y', opt.dataset.y || '1');
                    setVal('base_dur', opt.dataset.dur || '255');
                    setVal('opt_type', opt.dataset.opttype || 'misc');
                    setVal('has_skill_avail', opt.dataset.skill || '0');
                    setVal('is_380_avail', opt.dataset.is380 || '0');
                });
            }

            const prevImg = document.getElementById('shopImgPreview');
            const imgPathInp = document.getElementById('image_path');
            const galSel = document.getElementById('gallery_image');
            const fileInp = document.getElementById('item_image_file');

            function setPreviewFromRel(relPath) {
                if (!prevImg) return;
                if (!relPath) {
                    prevImg.src = '../assets/img/items/_default.svg';
                    return;
                }
                const clean = relPath.replace(/^\/+/, '');
                prevImg.src = '../' + clean;
            }

            if (galSel) {
                galSel.addEventListener('change', () => {
                    if (galSel.value) {
                        if (imgPathInp) imgPathInp.value = galSel.value;
                        setPreviewFromRel(galSel.value);
                    }
                    document.querySelectorAll('.gallery-thumb-btn').forEach(btn => {
                        btn.classList.toggle('selected', btn.dataset.img === galSel.value);
                    });
                });
            }

            document.querySelectorAll('.gallery-thumb-btn').forEach(btn => {
                btn.addEventListener('click', () => {
                    const rel = btn.dataset.img || '';
                    if (galSel) galSel.value = rel;
                    if (imgPathInp) imgPathInp.value = rel;
                    setPreviewFromRel(rel);
                    document.querySelectorAll('.gallery-thumb-btn').forEach(b => b.classList.toggle('selected', b === btn));
                });
            });

            if (fileInp && prevImg) {
                fileInp.addEventListener('change', () => {
                    const f = fileInp.files && fileInp.files[0];
                    if (f) {
                        prevImg.src = URL.createObjectURL(f);
                    }
                });
            }

            if (imgPathInp) {
                imgPathInp.addEventListener('input', () => setPreviewFromRel(imgPathInp.value.trim()));
            }
        })();
        </script>
    <?php endif; ?>
</body>
</html>