<?php
declare(strict_types=1);
/**
 * Sección para AdminCP: ajusta los costos del módulo Taller en WEB_WORKSHOP_CONFIG.
 * Requiere $pdo (PDO) y wsEnsureConfig() / wsSaveConfig() de includes/workshop_helper.php.
 */

$wsAdminNotice = '';
$wsAdminError  = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['admin_action'] ?? '') === 'save_workshop_config') {
    if (!hash_equals((string)$adminCsrfTokenForWorkshop, (string)($_POST['csrf_token'] ?? ''))) {
        $wsAdminError = 'La sesión del formulario expiró. Recarga el panel e inténtalo de nuevo.';
    } elseif (!$pdo) {
        $wsAdminError = 'No hay conexión activa con SQL Server.';
    } else {
        try {
            $ok = wsSaveConfig($pdo, $_POST);
            if ($ok) {
                $wsAdminNotice = 'Configuración y precios del Taller guardados correctamente en WEB_WORKSHOP_CONFIG.';
            } else {
                $wsAdminError = 'No se pudo guardar la configuración del Taller.';
            }
        } catch (Throwable $e) {
            $wsAdminError = 'Error al guardar configuración del Taller: ' . $e->getMessage();
        }
    }
}

$wsCfg = $pdo ? wsEnsureConfig($pdo) : wsDefaultConfig();
?>
<div class="panel-box" id="admin-workshop-panel">
    <div class="panel-kicker">ADMINISTRACIÓN &bull; TALLER DE MEJORAS</div>
    <h2 class="panel-title" style="margin-bottom: 16px;">PRECIOS Y LÍMITES DEL TALLER</h2>

    <?php if ($wsAdminNotice !== ''): ?>
        <div class="news-box-notice" style="border-color: rgba(52,211,153,0.5); color: #6ee7b7; margin-bottom: 14px;">
            <?= htmlspecialchars($wsAdminNotice) ?>
        </div>
    <?php endif; ?>
    <?php if ($wsAdminError !== ''): ?>
        <div class="news-box-notice" style="border-color: rgba(248,113,113,0.5); color: #fca5a5; margin-bottom: 14px;">
            <?= htmlspecialchars($wsAdminError) ?>
        </div>
    <?php endif; ?>

    <form method="POST">
        <input type="hidden" name="admin_action" value="save_workshop_config">
        <input type="hidden" name="tab" value="workshop">
        <input type="hidden" name="csrf_token" value="<?= htmlspecialchars($adminCsrfTokenForWorkshop) ?>">

        <div class="form-row-2">
            <div class="form-group">
                <label class="form-label" for="ws_coin_type">Moneda de Cobro (CashShopData)</label>
                <select id="ws_coin_type" name="coin_type" class="form-input">
                    <option value="WCoinC" <?= ($wsCfg['coin_type'] ?? 'WCoinC') === 'WCoinC' ? 'selected' : '' ?>>WCoinC</option>
                    <option value="WCoinP" <?= ($wsCfg['coin_type'] ?? 'WCoinC') === 'WCoinP' ? 'selected' : '' ?>>WCoinP</option>
                </select>
            </div>
            <div class="form-group">
                <label class="form-label" for="ws_max_level">Nivel Máximo en Web (0..13)</label>
                <input class="form-input" type="number" id="ws_max_level" name="max_level" min="0" max="13"
                       value="<?= (int)($wsCfg['max_level'] ?? 13) ?>">
            </div>
        </div>

        <div class="form-row-2">
            <div class="form-group">
                <label class="form-label" for="ws_price_per_level">Costo por Nivel (+1)</label>
                <input class="form-input" type="number" id="ws_price_per_level" name="price_per_level" min="0"
                       value="<?= (int)($wsCfg['price_per_level'] ?? 15) ?>">
            </div>
            <div class="form-group">
                <label class="form-label" for="ws_price_per_option">Costo por Opción Life</label>
                <input class="form-input" type="number" id="ws_price_per_option" name="price_per_option" min="0"
                       value="<?= (int)($wsCfg['price_per_option'] ?? 10) ?>">
            </div>
        </div>

        <div class="form-row-3">
            <div class="form-group">
                <label class="form-label" for="ws_price_luck">Costo Luck</label>
                <input class="form-input" type="number" id="ws_price_luck" name="price_luck" min="0"
                       value="<?= (int)($wsCfg['price_luck'] ?? 30) ?>">
            </div>
            <div class="form-group">
                <label class="form-label" for="ws_price_skill">Costo Skill</label>
                <input class="form-input" type="number" id="ws_price_skill" name="price_skill" min="0"
                       value="<?= (int)($wsCfg['price_skill'] ?? 30) ?>">
            </div>
            <div class="form-group">
                <label class="form-label" for="ws_price_per_exc">Costo por Opción Exc</label>
                <input class="form-input" type="number" id="ws_price_per_exc" name="price_per_exc" min="0"
                       value="<?= (int)($wsCfg['price_per_exc'] ?? 40) ?>">
            </div>
        </div>

        <div class="form-row-2">
            <div class="form-group">
                <label class="form-label" for="ws_max_option">Máximo Opción Life (0..7)</label>
                <input class="form-input" type="number" id="ws_max_option" name="max_option" min="0" max="7"
                       value="<?= (int)($wsCfg['max_option'] ?? 7) ?>">
            </div>
            <div class="form-group">
                <label class="form-label" for="ws_max_exc_opts">Máximo Opciones Exc (0..6)</label>
                <input class="form-input" type="number" id="ws_max_exc_opts" name="max_exc_opts" min="0" max="6"
                       value="<?= (int)($wsCfg['max_exc_opts'] ?? 6) ?>">
            </div>
        </div>

        <div style="display:flex; gap:18px; flex-wrap:wrap; margin-bottom:14px; font-size:0.85rem;">
            <label><input type="checkbox" name="allow_luck" value="1" <?= !empty($wsCfg['allow_luck']) ? 'checked' : '' ?>> Permitir agregar Luck</label>
            <label><input type="checkbox" name="allow_skill" value="1" <?= !empty($wsCfg['allow_skill']) ? 'checked' : '' ?>> Permitir agregar Skill</label>
            <label><input type="checkbox" name="is_active" value="1" <?= !empty($wsCfg['is_active']) ? 'checked' : '' ?>> Taller Activo</label>
        </div>

        <button type="submit" class="btn-full-white">GUARDAR PRECIOS DEL TALLER</button>
    </form>
</div>
