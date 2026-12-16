<?php
declare(strict_types=1);
if (session_status() !== PHP_SESSION_ACTIVE) {
    @session_start();
}

require_once __DIR__ . '/includes/db.php';
if (file_exists(__DIR__ . '/includes/item_catalog.php')) {
    require_once __DIR__ . '/includes/item_catalog.php';
}
require_once __DIR__ . '/includes/workshop_helper.php';

if (!isPortalModuleEnabled('forja')) {
    http_response_code(404);
    exit('La Forja no está disponible.');
}

$pdo = Database::getConnection();
$cfg = $pdo ? wsEnsureConfig($pdo) : wsDefaultConfig();

$accountId = wsGetAccountId();
$csrfToken = $_SESSION['ws_csrf_token'] ??= bin2hex(random_bytes(32));

$characters = ($pdo && $accountId !== '') ? wsGetAccountCharacters($pdo, $accountId) : [];
$selectedChar = '';
if (!empty($_POST['character_name']) && in_array((string)$_POST['character_name'], $characters, true)) {
    $selectedChar = (string)$_POST['character_name'];
} elseif (!empty($_GET['char']) && in_array((string)$_GET['char'], $characters, true)) {
    $selectedChar = (string)$_GET['char'];
} elseif (!empty($characters)) {
    $selectedChar = $characters[0];
}

$catalogMap = [];
if (function_exists('getMuItemCatalog')) {
    foreach (getMuItemCatalog() as $ci) {
        $sec = (int)($ci['sec'] ?? 0);
        $idx = (int)($ci['idx'] ?? 0);
        $catalogMap["{$sec}:{$idx}"] = $ci;
    }
}

$notice = '';
$error  = '';

if (!empty($_SESSION['ws_flash']) && is_array($_SESSION['ws_flash'])) {
    $notice = (string)($_SESSION['ws_flash']['notice'] ?? '');
    $error = (string)($_SESSION['ws_flash']['error'] ?? '');
    unset($_SESSION['ws_flash']);
}

if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['workshop_action'] ?? '') === 'apply_upgrade') {
    if ($accountId === '') {
        $error = 'Debes iniciar sesión para usar la Forja.';
    } elseif (!hash_equals($csrfToken, (string)($_POST['csrf_token'] ?? ''))) {
        $error = 'La sesión del formulario expiró. Recarga la página e inténtalo de nuevo.';
    } elseif (!$pdo) {
        $error = 'No hay conexión activa con SQL Server.';
    } else {
        $slotIdx = (int)($_POST['slot_index'] ?? -1);
        $req = [
            'target_level'  => (int)($_POST['target_level'] ?? 0),
            'target_option' => (int)($_POST['target_option'] ?? 0),
            'add_luck'      => !empty($_POST['add_luck']) ? 1 : 0,
            'add_skill'     => !empty($_POST['add_skill']) ? 1 : 0,
            'target_exc'    => is_array($_POST['target_exc'] ?? null) ? $_POST['target_exc'] : [],
        ];
        $res = wsApplyUpgradeTransaction($pdo, $accountId, $selectedChar, $slotIdx, $cfg, $req);
        if ($res['ok']) {
            $_SESSION['ws_flash'] = ['notice' => $res['message']];
        } else {
            $_SESSION['ws_flash'] = ['error' => $res['message']];
        }
        header('Location: workshop.php?char=' . rawurlencode($selectedChar));
        exit;
    }
}

$balances = ($pdo && $accountId !== '') ? wsGetAllCashBalances($pdo, $accountId) : ['WCoinC' => 0, 'WCoinP' => 0];
$activeCoin = $cfg['coin_type'] ?? 'WCoinC';
$activeBalance = $balances[$activeCoin] ?? 0;

$inventoryItems = ($pdo && $selectedChar !== '')
    ? wsGetCharacterInventoryItems($pdo, $selectedChar, $catalogMap)
    : [];
?>
<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Forja de Mejoras — <?= htmlspecialchars((string)($SERVER_CONFIG['name'] ?? 'MuOnline')) ?></title>
    <link rel="stylesheet" href="assets/css/style.css">
    <style>
        .ws-container { max-width: 1240px; margin: 32px auto; padding: 0 20px; }
        .ws-topbar { display: flex; flex-wrap: wrap; justify-content: space-between; align-items: center; gap: 16px; margin-bottom: 22px; }
        .ws-wallets { display: flex; gap: 12px; flex-wrap: wrap; }
        .ws-wallet-box { background: rgba(14, 25, 54, 0.85); border: 1px solid var(--border-strong); padding: 10px 16px; }
        .ws-wallet-box strong { color: #93c5fd; font-size: 0.78rem; text-transform: uppercase; letter-spacing: 0.08em; display: block; }
        .ws-wallet-box span { font-size: 1.05rem; font-weight: 700; color: #fff; }
        .ws-layout { display: grid; grid-template-columns: 1.4fr 1fr; gap: 22px; align-items: start; }
        .ws-inv-grid { display: grid; grid-template-columns: repeat(auto-fill, minmax(150px, 1fr)); gap: 12px; }
        .ws-item-card {
            background: rgba(9, 17, 38, 0.9);
            border: 1px solid var(--border-subtle);
            padding: 12px;
            cursor: pointer;
            transition: border-color 0.15s ease, transform 0.15s ease;
        }
        .ws-item-card:hover { border-color: #60a5fa; transform: translateY(-1px); }
        .ws-item-card.selected { border-color: #ffffff; background: rgba(30, 58, 138, 0.45); }
        .ws-item-card img { width: 52px; height: 52px; object-fit: contain; display: block; margin: 0 auto 8px; }
        .ws-item-title { font-size: 0.85rem; font-weight: 700; color: #fff; text-align: center; margin-bottom: 4px; }
        .ws-item-meta { font-size: 0.74rem; color: var(--text-muted); text-align: center; line-height: 1.35; }
        .ws-modal-panel { background: rgba(12, 22, 48, 0.95); border: 1px solid var(--border-strong); padding: 20px; }
        .ws-field { margin-bottom: 14px; }
        .ws-field label { display: block; font-size: 0.8rem; font-weight: 600; color: #dbeafe; margin-bottom: 6px; }
        .ws-cost-box { background: rgba(7, 13, 30, 0.85); border: 1px solid var(--border-subtle); padding: 14px; margin: 16px 0; }
        .ws-cost-total { font-size: 1.15rem; font-weight: 700; color: #6ee7b7; margin-top: 6px; }
        .ws-exc-grid { display: grid; grid-template-columns: repeat(2, minmax(0, 1fr)); gap: 8px; }
        .ws-exc-grid label { display: flex; align-items: center; gap: 8px; margin: 0; }
        @media (max-width: 920px) { .ws-layout { grid-template-columns: 1fr; } }
    </style>
</head>
<body>
    <header class="navbar">
        <div class="container navbar-inner">
            <a href="index.php" class="brand">
                <span class="brand-logo">M</span>
                <div class="brand-text">
                    <span class="brand-title"><?= htmlspecialchars((string)($SERVER_CONFIG['name'] ?? 'MuOnline')) ?></span>
                    <span class="brand-sub">Forja de Ítems</span>
                </div>
            </a>
            <div class="nav-actions">
                <a href="index.php" class="btn-nav-login">&larr; Volver al Inicio</a>
                <?php if ($accountId !== ''): ?>
                    <span class="btn-nav-login"><?= htmlspecialchars($accountId) ?></span>
                <?php else: ?>
                    <a href="index.php#cuenta" class="btn-nav-login">Iniciar sesión</a>
                <?php endif; ?>
            </div>
        </div>
    </header>

    <main class="ws-container">
        <div class="ws-topbar">
            <div>
                <div class="eyebrow">MEJORAS DE EQUIPO</div>
                <h1 class="section-title">FORJA DE ÍTEMS (MÁXIMO +<?= (int)$cfg['max_level'] ?>)</h1>
            </div>
            <div class="ws-wallets">
                <div class="ws-wallet-box">
                    <strong>Saldo WCoinC</strong>
                    <span><?= number_format((int)$balances['WCoinC']) ?></span>
                </div>
                <div class="ws-wallet-box">
                    <strong>Saldo WCoinP</strong>
                    <span><?= number_format((int)$balances['WCoinP']) ?></span>
                </div>
            </div>
        </div>

        <?php if ($notice !== ''): ?>
            <div class="news-box-notice" style="border-color: rgba(52,211,153,0.5); color: #6ee7b7; margin-bottom: 18px;">
                <?= htmlspecialchars($notice) ?>
            </div>
        <?php endif; ?>
        <?php if ($error !== ''): ?>
            <div class="news-box-notice" style="border-color: rgba(248,113,113,0.5); color: #fca5a5; margin-bottom: 18px;">
                <?= htmlspecialchars($error) ?>
            </div>
        <?php endif; ?>

        <div class="panel-box" style="margin-bottom: 20px;">
            <form method="GET" style="display:flex; flex-wrap:wrap; gap:12px; align-items:end;">
                <div style="min-width: 220px;">
                    <label class="form-label" for="char_sel">Personaje (Inventario)</label>
                    <select id="char_sel" name="char" class="form-input">
                        <?php if (empty($characters)): ?>
                            <option value="">Sin personajes encontrados</option>
                        <?php else: ?>
                            <?php foreach ($characters as $cName): ?>
                                <option value="<?= htmlspecialchars($cName) ?>" <?= $cName === $selectedChar ? 'selected' : '' ?>>
                                    <?= htmlspecialchars($cName) ?>
                                </option>
                            <?php endforeach; ?>
                        <?php endif; ?>
                    </select>
                </div>

                <div>
                    <button type="submit" class="btn-copy" style="padding: 10px 16px;">Cargar Inventario</button>
                </div>
            </form>
        </div>

        <div class="ws-layout">
            <section class="panel-box">
                <div class="panel-kicker">INVENTARIO DE <?= htmlspecialchars($selectedChar !== '' ? $selectedChar : 'PERSONAJE') ?></div>
                <h2 class="panel-title" style="margin-bottom: 14px;">SELECCIONA UN ÍTEM (<?= count($inventoryItems) ?>)</h2>

                <?php if ($accountId === ''): ?>
                    <div class="news-box-notice">Inicia sesión en el portal para cargar tus personajes y su inventario.</div>
                <?php elseif (empty($inventoryItems)): ?>
                    <div class="news-box-notice">No se encontraron ítems ocupados en el inventario de este personaje.</div>
                <?php else: ?>
                    <div class="ws-inv-grid" id="wsInventoryGrid">
                        <?php foreach ($inventoryItems as $it): ?>
                            <div class="ws-item-card"
                                 data-slot="<?= (int)$it['slot'] ?>"
                                 data-name="<?= htmlspecialchars((string)$it['name']) ?>"
                                 data-level="<?= (int)$it['level'] ?>"
                                 data-option="<?= (int)$it['option_life'] ?>"
                                 data-luck="<?= (int)$it['luck'] ?>"
                                 data-skill="<?= (int)$it['skill'] ?>"
                                 data-exc="<?= (int)$it['exc_count'] ?>"
                                 data-exc-bits="<?= htmlspecialchars(implode(',', $it['exc_bits'])) ?>">
                                <img src="<?= htmlspecialchars((string)$it['image']) ?>"
                                     onerror="this.onerror=null;this.src='assets/img/items/_default.svg';"
                                     alt="<?= htmlspecialchars((string)$it['name']) ?>">
                                <div class="ws-item-title">
                                    <?= htmlspecialchars((string)$it['name']) ?>
                                    <?php if ((int)$it['level'] > 0): ?>
                                        <span style="color:#93c5fd;">+<?= (int)$it['level'] ?></span>
                                    <?php endif; ?>
                                </div>
                                <div class="ws-item-meta">
                                    Slot #<?= (int)$it['slot'] ?><br>
                                    Opt/Life: +<?= (int)$it['option_life'] * 4 ?> (<?= (int)$it['option_life'] ?>)<br>
                                    <?= (int)$it['luck'] ? 'Luck ' : '' ?><?= (int)$it['skill'] ? 'Skill ' : '' ?>Exc: <?= (int)$it['exc_count'] ?>/<?= (int)$cfg['max_exc_opts'] ?>
                                </div>
                            </div>
                        <?php endforeach; ?>
                    </div>
                <?php endif; ?>
            </section>

            <aside class="ws-modal-panel" id="wsUpgradeBox">
                <div class="panel-kicker">OPCIONES DE LA FORJA</div>
                <h2 class="panel-title" id="wsSelectedTitle" style="margin-bottom: 12px;">Elige un ítem del inventario</h2>
                <p style="font-size:0.82rem; color:var(--text-muted); margin-bottom:16px;">
                    El nivel máximo permitido en el Forja es <strong>+<?= (int)$cfg['max_level'] ?></strong> (niveles superiores se suben en Chaos Goblin dentro del juego). Cobro en <strong><?= htmlspecialchars($activeCoin) ?></strong> (Saldo: <strong><?= number_format((int)$activeBalance) ?></strong>).
                </p>

                <form method="POST" id="wsUpgradeForm">
                    <input type="hidden" name="workshop_action" value="apply_upgrade">
                    <input type="hidden" name="csrf_token" value="<?= htmlspecialchars($csrfToken) ?>">
                    <input type="hidden" name="character_name" value="<?= htmlspecialchars($selectedChar) ?>">
                    <input type="hidden" name="slot_index" id="wsSlotInput" value="">

                    <div class="ws-field">
                        <label for="wsTargetLevel">Subir Nivel del Ítem (Máx. +<?= (int)$cfg['max_level'] ?> — <?= (int)$cfg['price_per_level'] ?> <?= htmlspecialchars($activeCoin) ?>/nivel)</label>
                        <select id="wsTargetLevel" name="target_level" class="form-input" disabled>
                            <?php for ($l = 0; $l <= (int)$cfg['max_level']; $l++): ?>
                                <option value="<?= $l ?>">+<?= $l ?></option>
                            <?php endfor; ?>
                        </select>
                    </div>

                    <div class="ws-field">
                        <label for="wsTargetOption">Opción Life (Máx. <?= (int)$cfg['max_option'] ?> — <?= (int)$cfg['price_per_option'] ?> <?= htmlspecialchars($activeCoin) ?>/nivel)</label>
                        <select id="wsTargetOption" name="target_option" class="form-input" disabled>
                            <?php for ($o = 0; $o <= (int)$cfg['max_option']; $o++): ?>
                                <option value="<?= $o ?>">Nivel <?= $o ?> (+<?= $o * 4 ?>)</option>
                            <?php endfor; ?>
                        </select>
                    </div>

                    <div class="ws-field">
                        <label>Opciones Excellent (Máx. <?= (int)$cfg['max_exc_opts'] ?> — <?= (int)$cfg['price_per_exc'] ?> <?= htmlspecialchars($activeCoin) ?>/opción)</label>
                        <div class="ws-exc-grid" id="wsExcOptions">
                            <?php for ($e = 1; $e <= 6; $e++): ?>
                                <label><input type="checkbox" name="target_exc[]" value="<?= $e ?>" disabled> Excellent <?= $e ?></label>
                            <?php endfor; ?>
                        </div>
                    </div>

                    <div class="ws-field" style="display:flex; gap:18px; flex-wrap:wrap;">
                        <label style="display:inline-flex; align-items:center; gap:6px; cursor:pointer;">
                            <input type="checkbox" id="wsAddLuck" name="add_luck" value="1" disabled>
                            <span>Agregar Luck (<?= (int)$cfg['price_luck'] ?> <?= htmlspecialchars($activeCoin) ?>)</span>
                        </label>
                        <label style="display:inline-flex; align-items:center; gap:6px; cursor:pointer;">
                            <input type="checkbox" id="wsAddSkill" name="add_skill" value="1" disabled>
                            <span>Agregar Skill (<?= (int)$cfg['price_skill'] ?> <?= htmlspecialchars($activeCoin) ?>)</span>
                        </label>
                    </div>

                    <div class="ws-cost-box">
                        <div style="font-size:0.82rem; color:#cbd5e1;" id="wsBreakdownText">Selecciona un ítem para calcular el costo.</div>
                        <div class="ws-cost-total" id="wsTotalCostText">Total: 0 <?= htmlspecialchars($activeCoin) ?></div>
                    </div>

                    <button type="submit" id="wsSubmitBtn" class="btn-full-white" disabled>APLICAR MEJORAS EN LA FORJA</button>
                </form>
            </aside>
        </div>
    </main>

    <script>
    (function() {
        const cfg = {
            coinType: <?= json_encode((string)$activeCoin) ?>,
            balance: <?= (int)$activeBalance ?>,
            maxLevel: <?= (int)$cfg['max_level'] ?>,
            pricePerLevel: <?= (int)$cfg['price_per_level'] ?>,
            maxOption: <?= (int)$cfg['max_option'] ?>,
            pricePerOption: <?= (int)$cfg['price_per_option'] ?>,
            allowLuck: <?= !empty($cfg['allow_luck']) ? 'true' : 'false' ?>,
            priceLuck: <?= (int)$cfg['price_luck'] ?>,
            allowSkill: <?= !empty($cfg['allow_skill']) ? 'true' : 'false' ?>,
            priceSkill: <?= (int)$cfg['price_skill'] ?>,
            maxExc: <?= (int)$cfg['max_exc_opts'] ?>,
            pricePerExc: <?= (int)$cfg['price_per_exc'] ?>
        };

        const cards = document.querySelectorAll('.ws-item-card');
        const slotInput = document.getElementById('wsSlotInput');
        const titleEl = document.getElementById('wsSelectedTitle');
        const lvlSel = document.getElementById('wsTargetLevel');
        const optSel = document.getElementById('wsTargetOption');
        const excChecks = Array.from(document.querySelectorAll('input[name="target_exc[]"]'));
        const luckChk = document.getElementById('wsAddLuck');
        const skillChk = document.getElementById('wsAddSkill');
        const submitBtn = document.getElementById('wsSubmitBtn');
        const breakdownEl = document.getElementById('wsBreakdownText');
        const totalEl = document.getElementById('wsTotalCostText');

        let curItem = null;

        function populateSelectRange(sel, currentVal, maxVal, formatter) {
            sel.innerHTML = '';
            const start = Math.min(currentVal, maxVal);
            for (let i = start; i <= maxVal; i++) {
                const op = document.createElement('option');
                op.value = String(i);
                op.textContent = formatter(i) + (i === currentVal ? ' (Actual)' : '');
                if (i === currentVal) op.selected = true;
                sel.appendChild(op);
            }
            sel.disabled = false;
        }

        function recalc() {
            if (!curItem) return;
            const tLvl = parseInt(lvlSel.value || '0', 10);
            const tOpt = parseInt(optSel.value || '0', 10);
            const lvlSteps = Math.max(0, tLvl - curItem.level);
            const optSteps = Math.max(0, tOpt - curItem.option);
            const selectedExc = excChecks.filter(el => el.checked).map(el => parseInt(el.value, 10));
            const addedExc = selectedExc.filter(bit => !curItem.excBits.includes(bit));
            const excSteps = addedExc.length;
            excChecks.forEach(check => {
                const bit = parseInt(check.value, 10);
                check.disabled = curItem.excBits.includes(bit)
                    || (curItem.excBits.length + addedExc.length >= cfg.maxExc && !check.checked);
            });
            const addLuck = (cfg.allowLuck && curItem.luck === 0 && luckChk.checked) ? 1 : 0;
            const addSkill = (cfg.allowSkill && curItem.skill === 0 && skillChk.checked) ? 1 : 0;

            const costLvl = lvlSteps * cfg.pricePerLevel;
            const costOpt = optSteps * cfg.pricePerOption;
            const costExc = excSteps * cfg.pricePerExc;
            const costLuck = addLuck * cfg.priceLuck;
            const costSkill = addSkill * cfg.priceSkill;

            const total = costLvl + costOpt + costExc + costLuck + costSkill;

            const parts = [];
            if (lvlSteps > 0) parts.push(`Nivel +${lvlSteps} (${costLvl})`);
            if (optSteps > 0) parts.push(`Life +${optSteps} (${costOpt})`);
            if (excSteps > 0) parts.push(`Exc +${excSteps} (${costExc})`);
            if (addLuck > 0) parts.push(`Luck (${costLuck})`);
            if (addSkill > 0) parts.push(`Skill (${costSkill})`);

            breakdownEl.textContent = parts.length > 0
                ? 'Desglose: ' + parts.join(' + ')
                : 'Sin cambios seleccionados aún.';

            totalEl.textContent = `Total: ${total.toLocaleString()} ${cfg.coinType} (Saldo disponible: ${cfg.balance.toLocaleString()})`;
            totalEl.style.color = (total > 0 && total <= cfg.balance) ? '#6ee7b7' : (total > cfg.balance ? '#f87171' : '#cbd5e1');

            const hasChanges = lvlSteps > 0 || optSteps > 0 || excSteps > 0 || addLuck > 0 || addSkill > 0;
            submitBtn.disabled = !(hasChanges && total <= cfg.balance);
        }

        cards.forEach(card => {
            card.addEventListener('click', () => {
                cards.forEach(c => c.classList.remove('selected'));
                card.classList.add('selected');

                curItem = {
                    slot: parseInt(card.dataset.slot || '0', 10),
                    name: card.dataset.name || 'Ítem',
                    level: parseInt(card.dataset.level || '0', 10),
                    option: parseInt(card.dataset.option || '0', 10),
                    luck: parseInt(card.dataset.luck || '0', 10),
                    skill: parseInt(card.dataset.skill || '0', 10),
                    exc: parseInt(card.dataset.exc || '0', 10),
                    excBits: (card.dataset.excBits || '').split(',').filter(Boolean).map(Number)
                };

                slotInput.value = String(curItem.slot);
                titleEl.textContent = `${curItem.name} (Slot #${curItem.slot})`;

                populateSelectRange(lvlSel, curItem.level, cfg.maxLevel, v => `+${v}`);
                populateSelectRange(optSel, curItem.option, cfg.maxOption, v => `Nivel ${v} (+${v * 4})`);
                luckChk.disabled = !cfg.allowLuck || curItem.luck > 0;
                luckChk.checked = false;

                skillChk.disabled = !cfg.allowSkill || curItem.skill > 0;
                skillChk.checked = false;

                excChecks.forEach(check => {
                    const bit = parseInt(check.value, 10);
                    check.checked = curItem.excBits.includes(bit);
                    check.disabled = check.checked || curItem.excBits.length >= cfg.maxExc;
                });
                recalc();
            });
        });

        [lvlSel, optSel, luckChk, skillChk, ...excChecks].forEach(el => {
            el.addEventListener('change', recalc);
        });
    })();
    </script>
</body>
</html>
