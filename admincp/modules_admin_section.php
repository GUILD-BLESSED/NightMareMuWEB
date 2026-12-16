<?php
declare(strict_types=1);

$modulesAdminNotice = '';
$modulesAdminError = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['admin_action'] ?? '') === 'update_portal_module') {
    if (!hash_equals((string)$adminCsrfToken, (string)($_POST['csrf_token'] ?? ''))) {
        $modulesAdminError = 'La sesión del formulario expiró. Recarga el panel e inténtalo de nuevo.';
    } elseif (!$pdo) {
        $modulesAdminError = 'No hay conexión activa con SQL Server.';
    } else {
        $moduleKey = (string)($_POST['module_key'] ?? '');
        $activeInput = (string)($_POST['is_active'] ?? '');
        if (!in_array($activeInput, ['0', '1'], true)) {
            $modulesAdminError = 'El estado enviado para el módulo no es válido.';
        } else {
            try {
                savePortalModuleStatus($pdo, $moduleKey, $activeInput === '1');
                $modulesAdminNotice = 'Estado del módulo actualizado correctamente.';
            } catch (Throwable $e) {
                $modulesAdminError = 'No se pudo guardar el módulo. Verifica que ejecutaste database/portal_modules.sql. Detalle: ' . $e->getMessage();
            }
        }
    }
}

$modules = getPortalModules($pdo);
$modulesTableError = '';
if ($pdo) {
    try {
        $pdo->query("SELECT TOP 0 [module_key], [is_active] FROM [dbo].[WEB_PORTAL_MODULES]");
    } catch (Throwable $e) {
        $modulesTableError = 'Antes de administrar los módulos, ejecuta database/portal_modules.sql en la base de datos MuOnline.';
    }
} else {
    $modulesTableError = 'No hay conexión con SQL Server. Revisa la configuración de base de datos.';
}
?>
<div class="panel-box" id="admin-portal-modules">
    <div class="panel-kicker">ADMINISTRACIÓN &bull; PANEL DE JUGADOR</div>
    <h2 class="panel-title" style="margin-bottom: 12px;">MÓDULOS DEL PORTAL</h2>
    <p class="module-desc" style="margin-bottom: 18px;">
        Activa un módulo para agregarlo al Panel de Jugador. Al desactivarlo, se quita de la página y se bloquea su acceso directo.
    </p>

    <?php if ($modulesAdminNotice !== ''): ?>
        <div class="news-box-notice" style="border-color: rgba(52,211,153,0.5); color: #6ee7b7; margin-bottom: 14px;">
            <?= htmlspecialchars($modulesAdminNotice) ?>
        </div>
    <?php endif; ?>
    <?php if ($modulesAdminError !== ''): ?>
        <div class="news-box-notice" style="border-color: rgba(248,113,113,0.5); color: #fca5a5; margin-bottom: 14px;">
            <?= htmlspecialchars($modulesAdminError) ?>
        </div>
    <?php endif; ?>
    <?php if ($modulesTableError !== ''): ?>
        <div class="news-box-notice" style="border-color: rgba(248,191,36,0.5); color: #fcd34d; margin-bottom: 14px;">
            <?= htmlspecialchars($modulesTableError) ?>
        </div>
    <?php endif; ?>

    <div style="overflow-x:auto;">
        <table class="mu-table">
            <thead>
                <tr>
                    <th>Módulo</th>
                    <th>Descripción</th>
                    <th>Estado</th>
                    <th>Acción</th>
                </tr>
            </thead>
            <tbody>
                <?php foreach ($modules as $module): ?>
                    <tr>
                        <td><strong><?= htmlspecialchars($module['title']) ?></strong></td>
                        <td><?= htmlspecialchars($module['description']) ?></td>
                        <td><?= $module['is_active'] ? 'ACTIVO' : 'DESACTIVADO' ?></td>
                        <td>
                            <form method="POST">
                                <input type="hidden" name="tab" value="modules">
                                <input type="hidden" name="admin_action" value="update_portal_module">
                                <input type="hidden" name="csrf_token" value="<?= htmlspecialchars($adminCsrfToken) ?>">
                                <input type="hidden" name="module_key" value="<?= htmlspecialchars($module['key']) ?>">
                                <input type="hidden" name="is_active" value="<?= $module['is_active'] ? '0' : '1' ?>">
                                <button type="submit" class="btn-copy" <?= $modulesTableError !== '' ? 'disabled' : '' ?>>
                                    <?= $module['is_active'] ? 'Desactivar' : 'Activar' ?>
                                </button>
                            </form>
                        </td>
                    </tr>
                <?php endforeach; ?>
            </tbody>
        </table>
    </div>
</div>
