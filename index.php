<?php
declare(strict_types=1);
require_once __DIR__ . '/includes/db.php';
require_once __DIR__ . '/includes/item_hex.php';

$topChars   = getTopCharacters(10);
$topGuilds  = getTopGuilds(10);
$newsList   = getLatestNews(4);
$loggedUser = $_SESSION['mu_user'] ?? null;
$portalModules = getPortalModules();
$moduleStatus = array_column($portalModules, 'is_active', 'key');
$visibleModules = array_values(array_filter($portalModules, static fn(array $module): bool => $module['is_active']));
$myChars    = $loggedUser ? getAccountCharacters((string)$loggedUser) : [];
$walletVip  = $loggedUser ? getAccountCoinsAndVip((string)$loggedUser) : null;
$shopItemsRes = $loggedUser && !empty($moduleStatus['webshop']) ? getWebShopItems(true) : ['data' => []];
$shopItems = $shopItemsRes['data'] ?? [];

// Generar operación matemática simple (suma o resta con resultado >= 0) para verificación en registro
if (!isset($_SESSION['reg_captcha_answer']) || ($_SERVER['REQUEST_METHOD'] === 'GET' && isset($_GET['refresh_captcha']))) {
    $isAdd = (random_int(0, 1) === 1);
    if ($isAdd) {
        $numA = random_int(2, 15);
        $numB = random_int(1, 12);
        $_SESSION['reg_captcha_question'] = "{$numA} + {$numB}";
        $_SESSION['reg_captcha_answer']   = $numA + $numB;
    } else {
        $numA = random_int(6, 20);
        $numB = random_int(1, $numA - 1);
        $_SESSION['reg_captcha_question'] = "{$numA} - {$numB}";
        $_SESSION['reg_captcha_answer']   = $numA - $numB;
    }
}
$captchaQuestion = (string)($_SESSION['reg_captcha_question'] ?? '5 + 3');
$captchaExpected = (int)($_SESSION['reg_captcha_answer'] ?? 8);
?>
<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title><?= htmlspecialchars($SERVER_CONFIG['name']) ?> — <?= htmlspecialchars($SERVER_CONFIG['season']) ?></title>
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Cinzel:wght@500;600;700&family=Inter:wght@400;500;600;700&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="assets/css/style.css">
</head>
<body>

    <!-- NAVBAR SUPERIOR -->
    <header class="navbar">
        <div class="container navbar-inner">
            <a href="#inicio" class="brand">
                <span class="brand-logo">M</span>
                <div class="brand-text">
                    <span class="brand-title"><?= htmlspecialchars($SERVER_CONFIG['name']) ?></span>
                    <span class="brand-sub"><?= htmlspecialchars($SERVER_CONFIG['season']) ?></span>
                </div>
            </a>

            <nav class="nav-links">
                <?php if ($loggedUser): ?>
                    <a href="#panel-jugador">Mi Panel</a>
                <?php endif; ?>
                <a href="#noticias">Noticias</a>
                <a href="#rankings">Rankings</a>
                <a href="#descargas">Descargas</a>
                <a href="#comunidad">Comunidad</a>
                <a href="#donaciones">Donaciones</a>
                <a href="rmt/" title="Mercado RMT">RMT</a>
            </nav>

            <div class="nav-actions">
                <a href="rmt/" class="btn-nav-login" title="Ir al Módulo RMT">RMT</a>
                <?php if (isPortalAdmin()): ?><a href="admincp/" class="btn-nav-login" title="AdminCP">AdminCP</a><?php endif; ?>
                <?php if ($loggedUser): ?>
                    <a href="#panel-jugador" class="btn-nav-login">👤 <?= htmlspecialchars($loggedUser) ?></a>
                    <button type="button" id="logoutBtn" class="btn-nav-login">Salir</button>
                <?php else: ?>
                    <a href="#cuenta" class="btn-nav-login">Ingresar &rarr;</a>
                <?php endif; ?>
            </div>
        </div>
    </header>

    <!-- HERO SECTION -->
    <section id="inicio" class="hero">
        <div class="container">
            <div class="hero-grid">
                <div>
                    <div class="eyebrow"><?= htmlspecialchars($SERVER_CONFIG['hero_eyebrow']) ?></div>
                    <h1 class="hero-title"><?= nl2br(htmlspecialchars($SERVER_CONFIG['hero_title'])) ?></h1>
                    <p class="hero-desc"><?= htmlspecialchars($SERVER_CONFIG['hero_subtitle']) ?></p>

                    <div class="hero-buttons">
                        <?php if ($loggedUser): ?>
                            <a href="#panel-jugador" class="btn-primary-white">
                                IR A MI PANEL &rarr;
                            </a>
                        <?php else: ?>
                            <a href="#descargas" class="btn-primary-white">
                                DESCARGAR JUEGO &darr;
                            </a>
                        <?php endif; ?>
                        <a href="rmt/" class="btn-ghost-arrow">
                            IR AL RMT &rarr;
                        </a>
                        <a href="#servidor" class="btn-ghost-arrow">
                            CONOCER EL SERVIDOR &rarr;
                        </a>
                    </div>
                </div>

                <div class="hero-watermark">
                    <div class="watermark-box">
                        <span class="watermark-mu">MU</span>
                        <div class="watermark-meta">
                            SEASON<br>6 EP 3
                        </div>
                    </div>
                </div>
            </div>

            <div class="hero-bottom-tag">
                CONTINENTE DE MU &bull; TEMPORADA 6
            </div>
        </div>
    </section>

    <!-- PANEL HABILITADO AL INICIAR SESIÓN -->
    <?php if ($loggedUser): ?>
    <section id="panel-jugador" class="section">
        <div class="container">
            <div class="section-header-split">
                <div>
                    <div class="eyebrow">SESIÓN ACTIVA</div>
                    <h2 class="section-title">PANEL DE<br>JUGADOR</h2>
                </div>
                <p class="section-subtitle-right">
                    Selecciona una opción para configurar o usar sus funciones más adelante.
                </p>
            </div>

            <div class="user-hub-banner">
                <div>
                    <div class="user-hub-welcome">Cuenta: <?= htmlspecialchars((string)$loggedUser) ?></div>
                    <div class="user-hub-meta">
                        Personajes detectados: <strong style="color:#fff;"><?= count($myChars) ?></strong> &bull;
                        Máximo de puntos: <strong style="color:#84a8ff;"><?= htmlspecialchars($SERVER_CONFIG['max_points']) ?></strong>
                    </div>
                </div>
                <div style="display:flex; gap:10px; align-items:center; flex-wrap:wrap;">
                    <a href="rmt/" class="btn-nav-login">Abrir Módulo RMT &rarr;</a>
                    <button type="button" id="logoutBtnHub" class="btn-nav-login" data-logout>Cerrar Sesión</button>
                </div>
            </div>

                        <?php if ($walletVip): ?>
            <div class="wallet-vip-panel">
                <div class="wallet-vip-top">
                    <div>
                        <div class="panel-kicker">BILLETERA Y MEMBRESÍA DE LA CUENTA</div>
                        <h3 class="panel-title">SALDO DE COINS &amp; ESTADO VIP</h3>
                    </div>
                    <span class="badge-live"><?= htmlspecialchars((string)$walletVip['vip_type_label']) ?></span>
                </div>

                <div class="wallet-vip-grid">
                    <div class="wallet-metric-box">
                        <div class="wallet-metric-label">SALDO WCOIN</div>
                        <div class="wallet-metric-val"><?= number_format((int)$walletVip['wcoin']) ?></div>
                        <div class="wallet-metric-sub">Columna: <?= htmlspecialchars((string)$COINS_VIP_CONFIG['wcoin_col']) ?></div>
                    </div>

                    <div class="wallet-metric-box">
                        <div class="wallet-metric-label">SALDO WPOINT</div>
                        <div class="wallet-metric-val"><?= number_format((int)$walletVip['wpoint']) ?></div>
                        <div class="wallet-metric-sub">Columna: <?= htmlspecialchars((string)$COINS_VIP_CONFIG['wpoint_col']) ?></div>
                    </div>

                    <div class="wallet-metric-box">
                        <div class="wallet-metric-label">GOBLIN POINT</div>
                        <div class="wallet-metric-val"><?= number_format((int)$walletVip['goblin']) ?></div>
                        <div class="wallet-metric-sub">Columna: <?= htmlspecialchars((string)$COINS_VIP_CONFIG['goblin_col']) ?></div>
                    </div>

                    <div class="wallet-metric-box">
                        <div class="wallet-metric-label">TIPO DE VIP</div>
                        <div class="wallet-metric-val" style="font-size:1.1rem;"><?= htmlspecialchars((string)$walletVip['vip_type_label']) ?></div>
                        <div class="wallet-metric-sub">Nivel / Código: <?= htmlspecialchars((string)$walletVip['vip_raw_type']) ?></div>
                    </div>

                    <div class="wallet-metric-box">
                        <div class="wallet-metric-label">TIEMPO RESTANTE VIP</div>
                        <div class="wallet-metric-val" style="font-size:1.05rem;"><?= htmlspecialchars((string)$walletVip['vip_remaining']) ?></div>
                        <div class="wallet-metric-sub">
                            <?= $walletVip['vip_expire_raw'] ? htmlspecialchars((string)$walletVip['vip_expire_raw']) : 'Sin fecha' ?>
                        </div>
                    </div>
                </div>

                <?php if (!empty($walletVip['notes'])): ?>
                    <div class="news-box-notice" style="margin-top:16px;">
                        <?= htmlspecialchars(implode(' | ', $walletVip['notes'])) ?> — Ajusta los nombres de tabla y columna en <strong>$COINS_VIP_CONFIG</strong> dentro de <strong>config.php</strong>.
                    </div>
                <?php endif; ?>
            </div>
            <?php endif; ?>

            <div class="modules-grid">
                <?php foreach ($visibleModules as $mod): ?>
                    <div class="module-card">
                        <div>
                            <div class="module-tag"><?= htmlspecialchars($mod['tag']) ?></div>
                            <h3 class="module-title"><?= htmlspecialchars($mod['title']) ?></h3>
                            <p class="module-desc"><?= htmlspecialchars($mod['description']) ?></p>
                        </div>
                        <div class="module-footer-row">
                            <span class="module-status-pill"><?= htmlspecialchars($mod['badge']) ?></span>
                            <?php if ($mod['key'] === 'forja'): ?>
                                <a class="btn-module-open" href="workshop.php">Abrir &rarr;</a>
                            <?php else: ?>
                                <button type="button"
                                        class="btn-module-open"
                                        data-open-module="<?= htmlspecialchars($mod['key']) ?>"
                                        data-module-title="<?= htmlspecialchars($mod['title']) ?>"
                                        data-module-desc="<?= htmlspecialchars($mod['description']) ?>">
                                    Abrir &rarr;
                                </button>
                            <?php endif; ?>
                        </div>
                    </div>
                <?php endforeach; ?>
            </div>

            <div id="moduleWorkspace" class="module-workspace">
                <div class="panel-header" style="margin-bottom:16px;">
                    <div>
                        <div class="panel-kicker">MÓDULO SELECCIONADO</div>
                        <h3 class="panel-title" id="wsTitle">Módulo</h3>
                    </div>
                    <button type="button" id="closeWorkspaceBtn" class="btn-nav-login">Cerrar &times;</button>
                </div>
                <p id="wsDesc" style="font-size:0.9rem; color:#c9d6f7; margin-bottom:18px;"></p>

                <!-- CONTENIDO MÓDULO: REPARTIR PUNTOS -->
                <?php if (!empty($moduleStatus['repartir_puntos'])): ?>
                <div id="modPanel_repartir_puntos" class="module-subpanel" style="display:none;">
                    <?php if (empty($myChars)): ?>
                        <div class="news-box-notice">
                            No se encontraron personajes en tu cuenta <strong><?= htmlspecialchars((string)$loggedUser) ?></strong>. Crea un personaje dentro del juego primero.
                        </div>
                    <?php else: ?>
                        <form id="addPointsForm" class="points-allocator-box" autocomplete="off">
                            <div class="points-top-controls">
                                <div class="form-group" style="margin-bottom:0; min-width:260px; flex:1;">
                                    <label class="form-label" for="apCharacter">Selecciona tu Personaje</label>
                                    <select id="apCharacter" name="character" class="form-input">
                                        <?php foreach ($myChars as $mc): ?>
                                            <?php
                                                $cId = (int)$mc['class_id'];
                                                $cName = $MU_CLASSES[$cId] ?? ('Clase ' . $cId);
                                                $isDl = in_array($cId, [64, 65, 66], true) ? '1' : '0';
                                            ?>
                                            <option value="<?= htmlspecialchars((string)$mc['name']) ?>"
                                                    data-points="<?= (int)$mc['points'] ?>"
                                                    data-str="<?= (int)$mc['strength'] ?>"
                                                    data-agi="<?= (int)$mc['dexterity'] ?>"
                                                    data-vit="<?= (int)$mc['vitality'] ?>"
                                                    data-ene="<?= (int)$mc['energy'] ?>"
                                                    data-cmd="<?= (int)$mc['leadership'] ?>"
                                                    data-is-dl="<?= $isDl ?>"
                                                    data-class-name="<?= htmlspecialchars($cName) ?>">
                                                <?= htmlspecialchars((string)$mc['name']) ?> — <?= htmlspecialchars($cName) ?> (Lvl <?= (int)$mc['clevel'] ?> | RR <?= (int)$mc['resets'] ?>)
                                            </option>
                                        <?php endforeach; ?>
                                    </select>
                                </div>

                                <div class="points-summary-pills">
                                    <div class="pts-pill">
                                        <span>CLASE</span>
                                        <strong id="apCharClass" style="font-size:0.98rem; color:#dce6ff;">—</strong>
                                    </div>
                                    <div class="pts-pill">
                                        <span>PUNTOS LIBRES</span>
                                        <strong id="apFreePoints">0</strong>
                                    </div>
                                    <div class="pts-pill">
                                        <span>A REPARTIR</span>
                                        <strong id="apTotalToAdd" style="color:#84a8ff;">0</strong>
                                    </div>
                                    <div class="pts-pill">
                                        <span>RESTANTES</span>
                                        <strong id="apRemainingPoints" style="color:var(--success);">0</strong>
                                    </div>
                                </div>
                            </div>

                            <div class="stats-allocator-grid">
                                <div class="stat-alloc-card">
                                    <div class="stat-alloc-head">
                                        <span>FUERZA (STR)</span>
                                        <small>Actual: <strong id="curStr">0</strong></small>
                                    </div>
                                    <div class="stat-alloc-input-row">
                                        <input type="number" min="0" max="<?= (int)$SERVER_CONFIG['max_points'] ?>" value="0" name="strength" id="inStr" class="form-input ap-stat-input">
                                        <button type="button" class="btn-quick-pts" data-target="inStr" data-add="100">+100</button>
                                        <button type="button" class="btn-quick-pts" data-target="inStr" data-add="1000">+1K</button>
                                        <button type="button" class="btn-quick-pts" data-target="inStr" data-max="1">MAX</button>
                                    </div>
                                    <div class="stat-alloc-preview">Nuevo total: <strong id="prevStr">0</strong></div>
                                </div>

                                <div class="stat-alloc-card">
                                    <div class="stat-alloc-head">
                                        <span>AGILIDAD (AGI)</span>
                                        <small>Actual: <strong id="curAgi">0</strong></small>
                                    </div>
                                    <div class="stat-alloc-input-row">
                                        <input type="number" min="0" max="<?= (int)$SERVER_CONFIG['max_points'] ?>" value="0" name="dexterity" id="inAgi" class="form-input ap-stat-input">
                                        <button type="button" class="btn-quick-pts" data-target="inAgi" data-add="100">+100</button>
                                        <button type="button" class="btn-quick-pts" data-target="inAgi" data-add="1000">+1K</button>
                                        <button type="button" class="btn-quick-pts" data-target="inAgi" data-max="1">MAX</button>
                                    </div>
                                    <div class="stat-alloc-preview">Nuevo total: <strong id="prevAgi">0</strong></div>
                                </div>

                                <div class="stat-alloc-card">
                                    <div class="stat-alloc-head">
                                        <span>VITALIDAD (VIT)</span>
                                        <small>Actual: <strong id="curVit">0</strong></small>
                                    </div>
                                    <div class="stat-alloc-input-row">
                                        <input type="number" min="0" max="<?= (int)$SERVER_CONFIG['max_points'] ?>" value="0" name="vitality" id="inVit" class="form-input ap-stat-input">
                                        <button type="button" class="btn-quick-pts" data-target="inVit" data-add="100">+100</button>
                                        <button type="button" class="btn-quick-pts" data-target="inVit" data-add="1000">+1K</button>
                                        <button type="button" class="btn-quick-pts" data-target="inVit" data-max="1">MAX</button>
                                    </div>
                                    <div class="stat-alloc-preview">Nuevo total: <strong id="prevVit">0</strong></div>
                                </div>

                                <div class="stat-alloc-card">
                                    <div class="stat-alloc-head">
                                        <span>ENERGÍA (ENE)</span>
                                        <small>Actual: <strong id="curEne">0</strong></small>
                                    </div>
                                    <div class="stat-alloc-input-row">
                                        <input type="number" min="0" max="<?= (int)$SERVER_CONFIG['max_points'] ?>" value="0" name="energy" id="inEne" class="form-input ap-stat-input">
                                        <button type="button" class="btn-quick-pts" data-target="inEne" data-add="100">+100</button>
                                        <button type="button" class="btn-quick-pts" data-target="inEne" data-add="1000">+1K</button>
                                        <button type="button" class="btn-quick-pts" data-target="inEne" data-max="1">MAX</button>
                                    </div>
                                    <div class="stat-alloc-preview">Nuevo total: <strong id="prevEne">0</strong></div>
                                </div>

                                <div class="stat-alloc-card" id="cmdCardBox">
                                    <div class="stat-alloc-head">
                                        <span>COMANDO (CMD)</span>
                                        <small>Actual: <strong id="curCmd">0</strong></small>
                                    </div>
                                    <div class="stat-alloc-input-row">
                                        <input type="number" min="0" max="<?= (int)$SERVER_CONFIG['max_points'] ?>" value="0" name="leadership" id="inCmd" class="form-input ap-stat-input">
                                        <button type="button" class="btn-quick-pts" data-target="inCmd" data-add="100">+100</button>
                                        <button type="button" class="btn-quick-pts" data-target="inCmd" data-add="1000">+1K</button>
                                        <button type="button" class="btn-quick-pts" data-target="inCmd" data-max="1">MAX</button>
                                    </div>
                                    <div class="stat-alloc-preview" id="cmdNote">Solo Dark Lord / Lord Emperor: <strong id="prevCmd">0</strong></div>
                                </div>
                            </div>

                            <div style="display:flex; flex-wrap:wrap; gap:12px; align-items:center; justify-content:space-between; margin-top:20px;">
                                <button type="button" id="apResetInputsBtn" class="btn-nav-login">Limpiar Casillas</button>
                                <button type="submit" id="apSubmitBtn" class="btn-primary-white">APLICAR PUNTOS AL PERSONAJE &rarr;</button>
                            </div>

                            <div id="apFeedback" class="form-feedback" style="margin-top:14px;"></div>
                        </form>
                    <?php endif; ?>
                </div>
                <?php endif; ?>

                <!-- CONTENIDO MÓDULO: WEBSHOP -->
                <?php if (!empty($moduleStatus['webshop'])): ?>
                <div id="modPanel_webshop" class="module-subpanel" style="display:none;">
                    <?php if (empty($myChars)): ?>
                        <div class="news-box-notice">
                            No tienes personajes creados en tu cuenta <strong><?= htmlspecialchars((string)$loggedUser) ?></strong>. Crea uno dentro del juego para recibir ítems.
                        </div>
                    <?php elseif (empty($shopItems)): ?>
                        <div class="news-box-notice">
                            Aún no hay ítems activos en el WebShop. Configúralos desde <strong>AdminCP &rarr; Gestor WebShop</strong> (y asegúrate de haber ejecutado <code>database/webshop_tables.sql</code>).
                        </div>
                    <?php else: ?>
                        <div class="ws-toolbar">
                            <input type="text" id="wsSearchInput" class="form-input" placeholder="Buscar ítem por nombre o categoría..." style="max-width:300px;">
                            <select id="wsCategoryFilter" class="form-input" style="max-width:220px;">
                                <option value="">Todas las categorías</option>
                                <?php
                                    $cats = [];
                                    foreach ($shopItems as $si) {
                                        $cName = trim((string)($si['category'] ?? 'GENERAL'));
                                        if ($cName !== '' && !in_array($cName, $cats, true)) {
                                            $cats[] = $cName;
                                        }
                                    }
                                    foreach ($cats as $cName):
                                ?>
                                    <option value="<?= htmlspecialchars($cName) ?>"><?= htmlspecialchars($cName) ?></option>
                                <?php endforeach; ?>
                            </select>
                            <div class="ws-wallet-mini">
                                WCoinC: <strong id="wsBalWCoinC"><?= number_format((int)($walletVip['wcoin'] ?? 0)) ?></strong> &bull;
                                WCoinP: <strong id="wsBalWCoinP"><?= number_format((int)($walletVip['wpoint'] ?? 0)) ?></strong> &bull;
                                Goblin: <strong id="wsBalGoblinPoint"><?= number_format((int)($walletVip['goblin'] ?? 0)) ?></strong>
                            </div>
                        </div>

                        <div class="ws-layout">
                            <div class="ws-catalog-grid" id="wsCatalogGrid">
                                <?php foreach ($shopItems as $si): ?>
                                    <?php
                                        $ip = trim((string)($si['image_path'] ?? ''));
                                        $src = ($ip !== '') ? ltrim($ip, '/') : 'assets/img/items/_default.svg';
                                        $itemJson = htmlspecialchars(json_encode([
                                            'id'               => (int)$si['id'],
                                            'sec'              => (int)$si['item_sec'],
                                            'idx'              => (int)$si['item_idx'],
                                            'name'             => (string)$si['item_name'],
                                            'category'         => (string)$si['category'],
                                            'opt_type'         => (string)$si['opt_type'],
                                            'x'                => (int)$si['width_x'],
                                            'y'                => (int)$si['height_y'],
                                            'img'              => $src,
                                            'coin_type'        => (string)$si['coin_type'],
                                            'base_price'       => (int)$si['base_price'],
                                            'max_level'        => (int)$si['max_level'],
                                            'price_per_level'  => (int)$si['price_per_level'],
                                            'max_option'       => (int)$si['max_option'],
                                            'price_per_option' => (int)$si['price_per_option'],
                                            'allow_luck'       => (int)$si['allow_luck'],
                                            'price_luck'       => (int)$si['price_luck'],
                                            'allow_skill'      => (int)$si['allow_skill'] && (int)$si['has_skill_avail'],
                                            'price_skill'      => (int)$si['price_skill'],
                                            'max_exc_opts'     => (int)$si['max_exc_opts'],
                                            'price_per_exc'    => (int)$si['price_per_exc'],
                                            'allow_ancient'    => (int)$si['allow_ancient'],
                                            'price_ancient'    => (int)$si['price_ancient'],
                                            'allow_harmony'    => (int)$si['allow_harmony'],
                                            'price_harmony'    => (int)$si['price_harmony'],
                                            'allow_opt380'     => (int)$si['allow_opt380'] && (int)$si['is_380_avail'],
                                            'price_opt380'     => (int)$si['price_opt380'],
                                            'max_sockets'      => (int)$si['max_sockets'],
                                            'price_per_socket' => (int)$si['price_per_socket'],
                                        ], JSON_UNESCAPED_UNICODE), ENT_QUOTES, 'UTF-8');
                                    ?>
                                    <div class="ws-item-card"
                                         data-name="<?= htmlspecialchars(strtolower((string)$si['item_name'])) ?>"
                                         data-cat="<?= htmlspecialchars((string)$si['category']) ?>"
                                         data-item="<?= $itemJson ?>">
                                        <div class="ws-item-img-wrap">
                                            <img src="<?= htmlspecialchars($src) ?>"
                                                 onerror="this.onerror=null;this.src='assets/img/items/_default.svg';"
                                                 alt="<?= htmlspecialchars((string)$si['item_name']) ?>">
                                        </div>
                                        <div class="ws-item-name"><?= htmlspecialchars((string)$si['item_name']) ?></div>
                                        <div class="ws-item-meta">
                                            [<?= (int)$si['item_sec'] ?>:<?= (int)$si['item_idx'] ?>] &bull; <?= (int)$si['width_x'] ?>x<?= (int)$si['height_y'] ?>
                                        </div>
                                        <div class="ws-item-price">
                                            <?= number_format((int)$si['base_price']) ?> <?= htmlspecialchars((string)$si['coin_type']) ?>
                                        </div>
                                        <button type="button" class="btn-module-open ws-select-btn" style="width:100%;">Personalizar &rarr;</button>
                                    </div>
                                <?php endforeach; ?>
                            </div>

                            <div class="ws-customizer-box" id="wsCustomizerBox">
                                <div class="ws-cust-head">
                                    <img id="wsCustImg" src="assets/img/items/_default.svg"
                                         onerror="this.onerror=null;this.src='assets/img/items/_default.svg';"
                                         alt="" class="ws-cust-thumb">
                                    <div>
                                        <div class="panel-kicker" id="wsCustCode">SELECCIONA UN ÍTEM</div>
                                        <h4 class="panel-title" id="wsCustName" style="font-size:1.1rem;">—</h4>
                                    </div>
                                </div>

                                <form id="webshopBuyForm" autocomplete="off">
                                    <input type="hidden" name="item_id" id="wsItemId" value="">

                                    <div class="form-group">
                                        <label class="form-label" for="wsCharSelect">Personaje Destino (desconectado del juego)</label>
                                        <select name="character" id="wsCharSelect" class="form-input">
                                            <?php foreach ($myChars as $mc): ?>
                                                <option value="<?= htmlspecialchars((string)$mc['name']) ?>">
                                                    <?= htmlspecialchars((string)$mc['name']) ?> (Lvl <?= (int)$mc['clevel'] ?> | RR <?= (int)$mc['resets'] ?>)
                                                </option>
                                            <?php endforeach; ?>
                                        </select>
                                    </div>

                                    <div class="form-row-2">
                                        <div class="form-group" id="wsGrpLevel">
                                            <label class="form-label" for="wsLevel">Nivel (+0..15)</label>
                                            <select name="level" id="wsLevel" class="form-input"></select>
                                        </div>
                                        <div class="form-group" id="wsGrpOption">
                                            <label class="form-label" for="wsOption">Option (+0..28)</label>
                                            <select name="option" id="wsOption" class="form-input"></select>
                                        </div>
                                    </div>

                                    <div class="form-row-2">
                                        <div class="form-group" id="wsGrpSockets">
                                            <label class="form-label" for="wsSockets">Sockets (FF Vacíos)</label>
                                            <select name="sockets" id="wsSockets" class="form-input"></select>
                                        </div>
                                        <div class="form-group" id="wsGrpAncient">
                                            <label class="form-label" for="wsAncient">Set Ancient</label>
                                            <select name="ancient" id="wsAncient" class="form-input">
                                                <option value="0">Sin Ancient</option>
                                                <option value="5">Ancient Tier 1 (+5)</option>
                                                <option value="6">Ancient Tier 2 (+6)</option>
                                            </select>
                                        </div>
                                    </div>

                                    <div class="ws-checks-grid">
                                        <label id="wsLblLuck"><input type="checkbox" name="luck" id="wsLuck" value="1"> Luck</label>
                                        <label id="wsLblSkill"><input type="checkbox" name="skill" id="wsSkill" value="1"> Skill</label>
                                        <label id="wsLblHarmony"><input type="checkbox" name="harmony" id="wsHarmony" value="1"> Harmony</label>
                                        <label id="wsLblOpt380"><input type="checkbox" name="opt380" id="wsOpt380" value="1"> Opción 380</label>
                                    </div>

                                    <div id="wsExcWrap" class="form-group" style="margin-top:12px;">
                                        <label class="form-label">Opciones Excellent (<span id="wsExcMaxLbl">0</span> máx.)</label>
                                        <div class="ws-checks-grid" id="wsExcList"></div>
                                    </div>

                                    <div class="ws-total-bar">
                                        <span>TOTAL A PAGAR:</span>
                                        <strong id="wsTotalPrice">0 WCoinC</strong>
                                    </div>

                                    <button type="submit" id="wsBuyBtn" class="btn-full-white" disabled>COMPRAR Y ENVIAR AL INVENTARIO &rarr;</button>
                                    <div id="wsFeedback" class="form-feedback"></div>
                                </form>
                            </div>
                        </div>
                    <?php endif; ?>
                </div>
                <?php endif; ?>

                <!-- CONTENIDO GENÉRICO PARA LOS DEMÁS MÓDULOS AÚN POR CONFIGURAR -->
                <?php if (!empty($moduleStatus['comprar_vip']) || !empty($moduleStatus['comprar_coins'])): ?>
                <div id="modPanel_placeholder" class="module-subpanel" style="display:none;">
                    <div class="news-box-notice">
                        Este módulo ya está enlazado en tu panel. Cuando me indiques sus reglas o ítems, lo activamos igual que Repartir Puntos.
                    </div>
                </div>
                <?php endif; ?>

                <?php if (!empty($myChars)): ?>
                    <div style="font-size:0.78rem; text-transform:uppercase; letter-spacing:0.12em; color:var(--text-muted); margin:22px 0 10px;">
                        Estado actual de personajes en tu cuenta (<?= htmlspecialchars((string)$loggedUser) ?>)
                    </div>
                    <div style="overflow-x:auto;">
                        <table class="mu-table" id="myCharsTable">
                            <thead>
                                <tr>
                                    <th>Personaje</th>
                                    <th>Clase</th>
                                    <th>Nivel</th>
                                    <th>Resets</th>
                                    <th>Puntos Libres</th>
                                    <th>FUE</th>
                                    <th>AGI</th>
                                    <th>VIT</th>
                                    <th>ENE</th>
                                    <th>CMD</th>
                                </tr>
                            </thead>
                            <tbody>
                                <?php foreach ($myChars as $mc): ?>
                                    <?php $rowClassId = (int)$mc['class_id']; ?>
                                    <tr data-char-row="<?= htmlspecialchars((string)$mc['name']) ?>">
                                        <td class="char-name"><?= htmlspecialchars((string)$mc['name']) ?></td>
                                        <td class="class-pill"><?= htmlspecialchars($MU_CLASSES[$rowClassId] ?? ('Clase ' . $rowClassId)) ?></td>
                                        <td><?= (int)$mc['clevel'] ?></td>
                                        <td><?= (int)$mc['resets'] ?></td>
                                        <td class="rank-num" data-col="points"><?= (int)$mc['points'] ?></td>
                                        <td data-col="str"><?= (int)$mc['strength'] ?></td>
                                        <td data-col="agi"><?= (int)$mc['dexterity'] ?></td>
                                        <td data-col="vit"><?= (int)$mc['vitality'] ?></td>
                                        <td data-col="ene"><?= (int)$mc['energy'] ?></td>
                                        <td data-col="cmd"><?= (int)$mc['leadership'] ?></td>
                                    </tr>
                                <?php endforeach; ?>
                            </tbody>
                        </table>
                    </div>
                <?php endif; ?>
            </div>
        </div>
    </section>
    <?php endif; ?>

    <!-- INFORMACIÓN DEL SERVIDOR ("UN MUNDO POR CONQUISTAR") -->
    <section id="servidor" class="section">
        <div class="container">
            <div class="section-header-split">
                <div>
                    <div class="eyebrow"><?= htmlspecialchars($SERVER_CONFIG['season']) ?></div>
                    <h2 class="section-title">UN MUNDO<br>POR CONQUISTAR</h2>
                </div>
                <p class="section-subtitle-right">
                    Crea tu personaje, reúne a tu guild y conquista el continente. 
                    <!-- Los parámetros de juego se configuran directamente desde <strong>config.php</strong>. -->
                </p>
            </div>

            <!-- 4 Tarjetas de Rates -->
            <div class="stats-grid-4">
                <div class="stat-card">
                    <div class="stat-icon">&#9889;</div>
                    <div class="stat-label">EXPERIENCIA</div>
                    <div class="stat-value"><?= htmlspecialchars($SERVER_CONFIG['exp']) ?></div>
                </div>
                <div class="stat-card">
                    <div class="stat-icon">&#9670;</div>
                    <div class="stat-label">TASA DE DROP</div>
                    <div class="stat-value"><?= htmlspecialchars($SERVER_CONFIG['drop']) ?></div>
                </div>
                <div class="stat-card">
                    <div class="stat-icon">&#8635;</div>
                    <div class="stat-label">LÍMITE DE RESETS</div>
                    <div class="stat-value"><?= htmlspecialchars($SERVER_CONFIG['max_resets']) ?></div>
                </div>
                <div class="stat-card">
                    <div class="stat-icon">&#10022;</div>
                    <div class="stat-label">MÁXIMO DE PUNTOS</div>
                    <div class="stat-value"><?= htmlspecialchars($SERVER_CONFIG['max_points']) ?></div>
                </div>
            </div>

            <!-- 3 Pilares del Juego -->
            <div class="pillars-grid-3">
                <div class="pillar-card">
                    <div class="pillar-step">01 / COMBATE</div>
                    <div class="pillar-diamond"></div>
                    <h3 class="pillar-title">FORJA TU CAMINO</h3>
                    <p class="pillar-desc">Elige tu clase, domina nuevas habilidades y demuestra tu fuerza en cada batalla.</p>
                </div>
                <div class="pillar-card">
                    <div class="pillar-step">02 / COMUNIDAD</div>
                    <div class="pillar-diamond"></div>
                    <h3 class="pillar-title">LUCHA EN EQUIPO</h3>
                    <p class="pillar-desc">Forma un guild, crea alianzas y pelea junto a tus amigos por la gloria del castillo.</p>
                </div>
                <div class="pillar-card">
                    <div class="pillar-step">03 / LEYENDA</div>
                    <div class="pillar-diamond"></div>
                    <h3 class="pillar-title">DEJA TU LEGADO</h3>
                    <p class="pillar-desc">Sube en los rankings y conviértete en una leyenda del continente de MU.</p>
                </div>
            </div>
        </div>
    </section>

    <!-- NOTICIAS ("ÚLTIMAS NOTICIAS") -->
    <section id="noticias" class="section">
        <div class="container">
            <div class="section-header-split">
                <div>
                    <div class="eyebrow">DESDE EL CONTINENTE</div>
                    <h2 class="section-title">ÚLTIMAS<br>NOTICIAS</h2>
                </div>
                <div style="display:flex; flex-direction:column; align-items:flex-end; gap:12px;">
                    <p class="section-subtitle-right">
                        Anuncios, eventos y novedades de la comunidad.
                    </p>
                    <?php if (isPortalAdmin()): ?>
                        <a href="admincp/" class="btn-nav-login">Administrar Noticias (AdminCP) &rarr;</a>
                    <?php endif; ?>
                </div>
            </div>

            <?php if (isset($newsList['error'])): ?>
                <div class="news-box-notice">
                    <?= htmlspecialchars($newsList['error']) ?>
                </div>
            <?php elseif (empty($newsList['data'])): ?>
                <div class="news-box-notice">
                    Aún no hay noticias publicadas en la tabla <strong><?= htmlspecialchars($DB_TABLES['news']['table']) ?></strong>.
                </div>
            <?php else: ?>
                <div class="news-grid">
                    <?php foreach ($newsList['data'] as $item): ?>
                        <article class="news-card">
                            <div class="news-meta">
                                <span><?= htmlspecialchars($item['category']) ?></span>
                                <span><?= htmlspecialchars($item['created_at']) ?></span>
                            </div>
                            <h3><?= htmlspecialchars($item['title']) ?></h3>
                            <p><?= nl2br(htmlspecialchars($item['content'])) ?></p>
                        </article>
                    <?php endforeach; ?>
                </div>
            <?php endif; ?>
        </div>
    </section>

    <!-- RANKINGS ("HALL OF LEGENDS") -->
    <section id="rankings" class="section">
        <div class="container">
            <div class="section-header-split">
                <div>
                    <div class="eyebrow">LOS MÁS DESTACADOS</div>
                    <h2 class="section-title">HALL OF<br>LEGENDS</h2>
                </div>
                <p class="section-subtitle-right">
                    La gloria del continente se mide en batalla. ¿Tu nombre estará aquí?
                </p>
            </div>

            <div class="rankings-grid">
                <!-- TOP PERSONAJES -->
                <div class="panel-box">
                    <div class="panel-header">
                        <div>
                            <div class="panel-kicker">CLASIFICACIÓN</div>
                            <h3 class="panel-title">TOP PERSONAJES</h3>
                        </div>
                        <span class="badge-live">ACTUAL</span>
                    </div>

                    <?php if (isset($topChars['error'])): ?>
                        <div class="news-box-notice"><?= htmlspecialchars($topChars['error']) ?></div>
                    <?php else: ?>
                        <div style="overflow-x:auto;">
                            <table class="mu-table">
                                <thead>
                                    <tr>
                                        <th>#</th>
                                        <th>PERSONAJE</th>
                                        <th>NIVEL</th>
                                        <th>RESETS</th>
                                        <th>CLASE</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    <?php if (empty($topChars['data'])): ?>
                                        <tr><td colspan="5">No hay personajes registrados aún.</td></tr>
                                    <?php else: ?>
                                        <?php foreach ($topChars['data'] as $idx => $char): ?>
                                            <?php $classId = (int)$char['class_id']; ?>
                                            <tr>
                                                <td class="rank-num"><?= $idx + 1 ?></td>
                                                <td class="char-name"><?= htmlspecialchars((string)$char['name']) ?></td>
                                                <td><?= (int)$char['clevel'] ?></td>
                                                <td><?= (int)$char['resets'] ?></td>
                                                <td class="class-pill"><?= htmlspecialchars($MU_CLASSES[$classId] ?? ('Clase ' . $classId)) ?></td>
                                            </tr>
                                        <?php endforeach; ?>
                                    <?php endif; ?>
                                </tbody>
                            </table>
                        </div>
                    <?php endif; ?>
                </div>

                <!-- TOP GUILDS -->
                <div class="panel-box">
                    <div class="panel-header">
                        <div>
                            <div class="panel-kicker">GUERREROS UNIDOS</div>
                            <h3 class="panel-title">TOP GUILDS</h3>
                        </div>
                        <span class="badge-live">ACTUAL</span>
                    </div>

                    <?php if (isset($topGuilds['error'])): ?>
                        <div class="news-box-notice"><?= htmlspecialchars($topGuilds['error']) ?></div>
                    <?php else: ?>
                        <div style="overflow-x:auto;">
                            <table class="mu-table">
                                <thead>
                                    <tr>
                                        <th>#</th>
                                        <th>GUILD</th>
                                        <th>PUNTOS</th>
                                        <th>MIEMBROS</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    <?php if (empty($topGuilds['data'])): ?>
                                        <tr><td colspan="4">Aún no hay guilds creados en el servidor.</td></tr>
                                    <?php else: ?>
                                        <?php foreach ($topGuilds['data'] as $idx => $g): ?>
                                            <tr>
                                                <td class="rank-num"><?= $idx + 1 ?></td>
                                                <td class="char-name"><?= htmlspecialchars((string)$g['guild_name']) ?></td>
                                                <td><?= (int)$g['score'] ?></td>
                                                <td><?= (int)$g['members'] ?></td>
                                            </tr>
                                        <?php endforeach; ?>
                                    <?php endif; ?>
                                </tbody>
                            </table>
                        </div>
                    <?php endif; ?>
                </div>
            </div>
        </div>
    </section>

    <?php if (!$loggedUser): ?>
    <!-- INICIO DE SESIÓN Y REGISTRO ("ENTRA EN LEYENDA") -->
    <section id="cuenta" class="section">
        <div class="container">
            <div class="section-header-split">
                <div>
                    <div class="eyebrow">TU AVENTURA EMPIEZA AQUÍ</div>
                    <h2 class="section-title">ENTRA EN<br>LEYENDA</h2>
                </div>
                <p class="section-subtitle-right">
                    Registra una cuenta o inicia sesión para conversar con la comunidad y acceder a tu panel.
                </p>
            </div>

            <div class="auth-grid">
                <!-- INICIAR SESIÓN -->
                <div class="panel-box">
                    <div class="panel-kicker">YA TIENES CUENTA</div>
                    <h3 class="panel-title" style="margin-bottom: 22px;">INICIAR SESIÓN</h3>

                    <form id="loginForm" autocomplete="off">
                        <div class="form-group">
                            <label class="form-label" for="login_user">Cuenta</label>
                            <input class="form-input" type="text" id="login_user" name="username" maxlength="10" required placeholder="Usuario de juego">
                        </div>
                        <div class="form-group">
                            <label class="form-label" for="login_pass">Contraseña</label>
                            <input class="form-input" type="password" id="login_pass" name="password" maxlength="10" required placeholder="••••••••">
                        </div>
                        <button type="submit" class="btn-full-white">ENTRAR &rarr;</button>
                        <div id="loginFeedback" class="form-feedback"></div>
                    </form>
                </div>

                <!-- CREAR CUENTA -->
                <div class="panel-box">
                    <div class="panel-kicker">NUEVO EN EL CONTINENTE</div>
                    <h3 class="panel-title" style="margin-bottom: 22px;">CREAR CUENTA</h3>

                    <form id="registerForm" autocomplete="off">
                        <div class="form-group">
                            <label class="form-label" for="reg_user">Cuenta</label>
                            <input class="form-input" type="text" id="reg_user" name="username" minlength="4" maxlength="10" required placeholder="4 a 10 caracteres">
                        </div>
                        <div class="form-group">
                            <label class="form-label" for="reg_email">Correo electrónico</label>
                            <input class="form-input" type="email" id="reg_email" name="email" required placeholder="jugador@correo.com">
                        </div>
                        <div class="form-group">
                            <label class="form-label" for="reg_pass">Contraseña (máx. 10 caracteres)</label>
                            <input class="form-input" type="password" id="reg_pass" name="password" minlength="4" maxlength="10" required placeholder="••••••••">
                        </div>
                        <div class="form-group">
                            <label class="form-label" for="reg_pass_confirm">Repetir contraseña</label>
                            <input class="form-input" type="password" id="reg_pass_confirm" name="password_confirm" minlength="4" maxlength="10" required placeholder="••••••••">
                        </div>
                        <div class="form-group">
                            <label class="form-label" for="reg_captcha">Verificación humana: ¿Cuánto es <span id="regCaptchaExpr" style="color:#8eb0ff; font-weight:700;"><?= htmlspecialchars($captchaQuestion) ?></span>?</label>
                            <div style="display:flex; gap:10px; align-items:center;">
                                <input class="form-input" type="number" id="reg_captcha" name="captcha_answer" required placeholder="Escribe el resultado" style="margin-bottom:0; flex:1;">
                                <button type="button" id="refreshCaptchaBtn" class="btn-nav-login" title="Nueva operación">↻</button>
                            </div>
                        </div>
                        <button type="submit" class="btn-full-white">REGISTRARME &rarr;</button>
                        <div id="registerFeedback" class="form-feedback"></div>
                    </form>
                </div>
            </div>

            <p class="auth-footnote">
                <!-- La creación de cuentas utiliza el mapeo configurado en <strong>config.php</strong> (tabla <code><?= htmlspecialchars($DB_TABLES['accounts']['table']) ?></code>). -->
            </p>
        </div>
    </section>
    <?php endif; ?>

    <!-- CHAT EN TIEMPO REAL ("EL CHAT DEL SERVIDOR") -->
    <section id="comunidad" class="section">
        <div class="container">
            <div class="chat-layout">
                <div>
                    <div class="eyebrow">LA COMUNIDAD DE MU</div>
                    <h2 class="section-title" style="margin-bottom: 18px;">EL CHAT<br>DEL SERVIDOR</h2>
                    <p class="section-subtitle-right">
                        Comparte consejos, busca compañeros de party, negocia ítems y conversa en tiempo real con otros aventureros.
                    </p>
                </div>

                <div class="panel-box">
                    <div class="panel-header">
                        <div>
                            <div class="panel-kicker">&#9679; CHAT GLOBAL</div>
                            <h3 class="panel-title">PLAZA DE LORENCIA</h3>
                        </div>
                        <span class="badge-live">EN VIVO</span>
                    </div>

                    <div id="chatMessages" class="chat-messages">
                        <div class="chat-msg-item">Cargando mensajes de la Plaza de Lorencia...</div>
                    </div>

                    <?php if ($loggedUser): ?>
                        <form id="chatForm" class="chat-form">
                            <input type="text" id="chatInput" class="form-input" maxlength="220" placeholder="Escribe un mensaje como <?= htmlspecialchars((string)$loggedUser) ?>...">
                            <button type="submit" class="btn-primary-white" style="padding: 12px 20px;">ENVIAR</button>
                        </form>
                    <?php else: ?>
                        <div class="chat-locked-bar">
                            Inicia sesión para participar en el chat. <a href="#cuenta">Ir a mi cuenta &rarr;</a>
                        </div>
                    <?php endif; ?>
                </div>
            </div>
        </div>
    </section>

    <!-- DESCARGAS ("EL CONTINENTE TE LLAMA") -->
    <section id="descargas" class="section">
        <div class="container">
            <div class="download-layout">
                <div class="download-art">
                    <div class="download-art-sun"></div>
                    <div class="download-art-hill"></div>
                    <div class="download-art-caption">
                        CLIENTE OFICIAL &bull; <?= htmlspecialchars($SERVER_CONFIG['season']) ?>
                    </div>
                </div>

                <div>
                    <div class="eyebrow">PREPARA TU EQUIPO</div>
                    <h2 class="section-title" style="margin-bottom: 18px;">EL CONTINENTE<br>TE LLAMA</h2>
                    <p class="section-subtitle-right" style="margin-bottom: 28px;">
                        Descarga el cliente oficial del servidor y prepárate para vivir la aventura. Incluye launcher auto-update y soporte para Windows 10/11.
                    </p>

                    <a href="<?= htmlspecialchars($SERVER_CONFIG['download_url']) ?>" target="_blank" rel="noopener" class="btn-primary-white">
                        DESCARGAR CLIENTE OFICIAL &darr;
                    </a>

                    <p class="auth-footnote">
                        Tamaño estimado: <?= htmlspecialchars($SERVER_CONFIG['download_size']) ?> &bull; 
                        <!-- Configura el enlace directo en <strong>config.php</strong>. -->
                    </p>
                </div>
            </div>
        </div>
    </section>

    <!-- DONACIONES MEDIANTE BINANCE ("AYÚDANOS A MANTENER MU") -->
    <section id="donaciones" class="section">
        <div class="container">
            <div class="donation-layout">
                <div>
                    <div class="eyebrow">APOYA EL PROYECTO</div>
                    <h2 class="section-title" style="margin-bottom: 18px;">AYÚDANOS A<br>MANTENER MU</h2>
                    <p class="section-subtitle-right">
                        Tu apoyo ayuda a mantener el servidor en línea 24/7, mejorar la protección anticheat y crear nuevos eventos semanales.
                    </p>
                </div>

                <div class="binance-box">
                    <div class="panel-kicker">DONACIONES CON BINANCE</div>
                    <h3 class="panel-title" style="margin-bottom: 10px;">APOYA AL SERVIDOR</h3>
                    <p style="font-size: 0.85rem; color: var(--text-muted); margin-bottom: 14px;">
                        Red aceptada: <strong style="color:#fff;"><?= htmlspecialchars($DONATION_CONFIG['network']) ?></strong> &bull; Tasa: <strong style="color:#8eb0ff;"><?= htmlspecialchars($DONATION_CONFIG['rate_info']) ?></strong>
                    </p>

                    <div class="binance-row">
                        <div>
                            <div style="font-size:0.7rem; letter-spacing:0.14em; color:var(--text-muted);">BINANCE PAY ID</div>
                            <div class="binance-code"><?= htmlspecialchars($DONATION_CONFIG['binance_id']) ?></div>
                        </div>
                        <button type="button" class="btn-copy" data-copy="<?= htmlspecialchars($DONATION_CONFIG['binance_id']) ?>">COPIAR ID</button>
                    </div>

                    <div class="binance-row">
                        <div>
                            <div style="font-size:0.7rem; letter-spacing:0.14em; color:var(--text-muted);">WALLET USDT (TRC20 / BEP20)</div>
                            <div class="binance-code"><?= htmlspecialchars($DONATION_CONFIG['wallet_usdt']) ?></div>
                        </div>
                        <button type="button" class="btn-copy" data-copy="<?= htmlspecialchars($DONATION_CONFIG['wallet_usdt']) ?>">COPIAR WALLET</button>
                    </div>

                    <div class="packages-mini">
                        <?php foreach ($DONATION_CONFIG['packages'] as $pkg): ?>
                            <div class="pkg-item">
                                <strong><?= htmlspecialchars($pkg['name']) ?> — $<?= htmlspecialchars($pkg['usdt']) ?> USDT</strong>
                                <span>Recibes: <?= htmlspecialchars($pkg['coins']) ?></span>
                            </div>
                        <?php endforeach; ?>
                    </div>

                    <p style="font-size: 0.78rem; color: var(--text-muted); line-height: 1.5;">
                        Confirma cuidadosamente la red antes de enviar. Tras realizar tu transferencia en Binance, envía el comprobante y tu nombre de cuenta al soporte oficial para acreditar tus créditos.
                    </p>
                </div>
            </div>
        </div>
    </section>

    <!-- FOOTER -->
    <footer class="footer">
        <div class="container footer-inner">
            <div class="brand">
                <span class="brand-logo" style="font-size:1.35rem;">M</span>
                <div class="brand-text">
                    <span class="brand-title" style="font-size:0.8rem;"><?= htmlspecialchars($SERVER_CONFIG['name']) ?></span>
                    <span class="brand-sub"><?= htmlspecialchars($SERVER_CONFIG['season']) ?></span>
                </div>
            </div>
            <div>
                &copy; <?= date('Y') ?> <?= htmlspecialchars($SERVER_CONFIG['name']) ?>. Una aventura creada por y para la comunidad.
            </div>
        </div>
    </footer>

    <script>
        window.MU_MAX_POINTS = <?= (int)$SERVER_CONFIG['max_points'] ?>;
        window.MU_REG_CAPTCHA = {
            question: <?= json_encode($captchaQuestion, JSON_UNESCAPED_UNICODE) ?>,
            expected: <?= $captchaExpected ?>
        };

        (function () {
            function generateLocalCaptcha() {
                const isAdd = Math.random() >= 0.5;
                let expr = '';
                let ans = 0;
                if (isAdd) {
                    const a = Math.floor(Math.random() * 14) + 2;
                    const b = Math.floor(Math.random() * 12) + 1;
                    expr = `${a} + ${b}`;
                    ans = a + b;
                } else {
                    const a = Math.floor(Math.random() * 15) + 6;
                    const b = Math.floor(Math.random() * (a - 1)) + 1;
                    expr = `${a} - ${b}`;
                    ans = a - b;
                }
                window.MU_REG_CAPTCHA = { question: expr, expected: ans };
                const exprEl = document.getElementById('regCaptchaExpr');
                const inputEl = document.getElementById('reg_captcha');
                if (exprEl) exprEl.textContent = expr;
                if (inputEl) inputEl.value = '';
            }

            const refreshBtn = document.getElementById('refreshCaptchaBtn');
            if (refreshBtn) {
                refreshBtn.addEventListener('click', generateLocalCaptcha);
            }

            const regForm = document.getElementById('registerForm');
            if (regForm) {
                regForm.addEventListener('submit', function (e) {
                    const passEl = document.getElementById('reg_pass');
                    const confirmEl = document.getElementById('reg_pass_confirm');
                    const capEl = document.getElementById('reg_captcha');
                    const fbEl = document.getElementById('registerFeedback');

                    const p1 = passEl ? passEl.value : '';
                    const p2 = confirmEl ? confirmEl.value : '';
                    const capVal = capEl ? parseInt(capEl.value, 10) : NaN;
                    const expected = window.MU_REG_CAPTCHA ? parseInt(window.MU_REG_CAPTCHA.expected, 10) : NaN;

                    if (p1.length > 10 || p2.length > 10) {
                        e.preventDefault();
                        e.stopImmediatePropagation();
                        if (fbEl) fbEl.textContent = 'La contraseña no puede superar los 10 caracteres.';
                        return;
                    }

                    if (p1 !== p2) {
                        e.preventDefault();
                        e.stopImmediatePropagation();
                        if (fbEl) fbEl.textContent = 'Las contraseñas no coinciden.';
                        if (confirmEl) confirmEl.focus();
                        return;
                    }

                    if (Number.isNaN(capVal) || capVal !== expected) {
                        e.preventDefault();
                        e.stopImmediatePropagation();
                        if (fbEl) fbEl.textContent = 'Respuesta de verificación incorrecta. Intenta de nuevo.';
                        generateLocalCaptcha();
                        if (capEl) capEl.focus();
                        return;
                    }
                }, true);
            }
        })();
    </script>
    <script src="assets/js/app.js"></script>
</body>
</html>
