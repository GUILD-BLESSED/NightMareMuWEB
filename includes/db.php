<?php
/**
 * Capa de Conexión a SQL Server 2019 y Detección de GM / Admin (PHP 8.5)
 */

declare(strict_types=1);
require_once __DIR__ . '/../config.php';

class Database
{
    private static ?PDO $pdo = null;
    private static ?string $lastError = null;

    public static function getConnection(): ?PDO
    {
        if (self::$pdo !== null) {
            return self::$pdo;
        }

        try {
            $trust = DB_TRUST_CERT ? ';TrustServerCertificate=Yes' : '';
            $dsn = sprintf(
                'sqlsrv:Server=%s,%s;Database=%s%s',
                DB_HOST,
                DB_PORT,
                DB_NAME,
                $trust
            );

            self::$pdo = new PDO($dsn, DB_USER, DB_PASS, [
                PDO::ATTR_ERRMODE            => PDO::ERRMODE_EXCEPTION,
                PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
                PDO::SQLSRV_ATTR_ENCODING    => PDO::SQLSRV_ENCODING_UTF8,
            ]);

            return self::$pdo;
        } catch (Throwable $e) {
            self::$lastError = $e->getMessage();
            return null;
        }
    }

    public static function getLastError(): ?string
    {
        return self::$lastError;
    }
}

/**
 * Verifica si una cuenta pertenece a un GM o administrador configurado.
 */
function isAccountGM(?string $accountId): bool
{
    global $ADMIN_CONFIG, $DB_TABLES;

    if ($accountId === null || trim($accountId) === '') {
        return false;
    }

    $accountId = trim($accountId);

    foreach ($ADMIN_CONFIG['admin_accounts'] as $adm) {
        if (strcasecmp($accountId, (string)$adm) === 0) {
            return true;
        }
    }

    $pdo = Database::getConnection();
    if (!$pdo) {
        return false;
    }

    // 1. Revisar personajes de la cuenta con CtlCode >= gm_min_ctl_code
    if (!empty($ADMIN_CONFIG['detect_char_gm'])) {
        $c = $DB_TABLES['characters'];
        $minCtl = (int)($ADMIN_CONFIG['gm_min_ctl_code'] ?? 8);
        try {
            $sql = "SELECT TOP 1 1
                    FROM [{$c['table']}]
                    WHERE [{$c['account_id']}] = :acc
                      AND [{$c['ctl_code']}] >= :ctl";
            $stmt = $pdo->prepare($sql);
            $stmt->execute([
                ':acc' => $accountId,
                ':ctl' => $minCtl,
            ]);
            if ($stmt->fetchColumn() !== false) {
                return true;
            }
        } catch (Throwable $e) {
            // Ignora si no existe la columna o tabla
        }
    }

    // 2. Revisar columna opcional en MEMB_INFO si se configuró gm_account_col
    $gmCol = trim((string)($ADMIN_CONFIG['gm_account_col'] ?? ''));
    if ($gmCol !== '') {
        $a = $DB_TABLES['accounts'];
        $allowedVals = $ADMIN_CONFIG['gm_account_values'] ?? ['1'];
        try {
            $sql = "SELECT TOP 1 [{$gmCol}]
                    FROM [{$a['table']}]
                    WHERE [{$a['id']}] = :acc";
            $stmt = $pdo->prepare($sql);
            $stmt->execute([':acc' => $accountId]);
            $val = $stmt->fetchColumn();
            if ($val !== false && in_array((string)$val, array_map('strval', $allowedVals), true)) {
                return true;
            }
        } catch (Throwable $e) {
            // Ignora si no existe la columna
        }
    }

    return false;
}

/**
 * Verifica si la sesión actual tiene privilegios de AdminCP / GM.
 */
function isPortalAdmin(): bool
{
    if (!empty($_SESSION['admincp_auth'])) {
        return true;
    }

    if (!empty($_SESSION['is_portal_admin'])) {
        return true;
    }

    $user = $_SESSION['mu_user'] ?? '';
    if ($user !== '' && isAccountGM((string)$user)) {
        return true;
    }

    return false;
}

/**
 * Devuelve los módulos conocidos y su estado persistido en WEB_PORTAL_MODULES.
 * Si la tabla aún no existe, conserva los módulos activos por compatibilidad y
 * registra el error para que el administrador pueda completar la migración.
 */
function getPortalModules(?PDO $pdo = null): array
{
    global $USER_MODULES;

    $modules = [];
    foreach ($USER_MODULES as $module) {
        $module['is_active'] = true;
        $modules[$module['key']] = $module;
    }

    $pdo ??= Database::getConnection();
    if (!$pdo) {
        return array_values($modules);
    }

    try {
        $stmt = $pdo->query("SELECT [module_key], [is_active] FROM [dbo].[WEB_PORTAL_MODULES]");
        foreach ($stmt->fetchAll() as $row) {
            $key = (string)($row['module_key'] ?? '');
            if (isset($modules[$key])) {
                $modules[$key]['is_active'] = (bool)$row['is_active'];
            }
        }
    } catch (Throwable $e) {
        error_log('No se pudo leer WEB_PORTAL_MODULES: ' . $e->getMessage());
    }

    return array_values($modules);
}

function isPortalModuleEnabled(string $moduleKey): bool
{
    foreach (getPortalModules() as $module) {
        if ($module['key'] === $moduleKey) {
            return (bool)$module['is_active'];
        }
    }

    return false;
}

function savePortalModuleStatus(PDO $pdo, string $moduleKey, bool $isActive): void
{
    global $USER_MODULES;

    $knownKeys = array_column($USER_MODULES, 'key');
    if (!in_array($moduleKey, $knownKeys, true)) {
        throw new InvalidArgumentException('El módulo seleccionado no está registrado en el portal.');
    }

    $stmt = $pdo->prepare("
        MERGE [dbo].[WEB_PORTAL_MODULES] WITH (HOLDLOCK) AS target
        USING (SELECT :module_key AS [module_key], :is_active AS [is_active]) AS source
        ON target.[module_key] = source.[module_key]
        WHEN MATCHED THEN
            UPDATE SET [is_active] = source.[is_active], [updated_at] = GETDATE()
        WHEN NOT MATCHED THEN
            INSERT ([module_key], [is_active], [updated_at])
            VALUES (source.[module_key], source.[is_active], GETDATE());
    ");
    $stmt->execute([
        ':module_key' => $moduleKey,
        ':is_active' => $isActive ? 1 : 0,
    ]);
}

function getTopCharacters(int $limit = 10): array
{
    global $DB_TABLES;
    $pdo = Database::getConnection();
    if (!$pdo) {
        return ['error' => 'Sin conexión a SQL Server 2019. Verifica config.php y el driver pdo_sqlsrv.'];
    }

    $c = $DB_TABLES['characters'];
    $whereGm = !empty($c['hide_gm']) ? "WHERE [{$c['ctl_code']}] < 8" : "";

    $sql = "SELECT TOP {$limit}
                [{$c['name']}] AS name,
                [{$c['level']}] AS clevel,
                [{$c['resets']}] AS resets,
                [{$c['class']}] AS class_id
            FROM [{$c['table']}]
            {$whereGm}
            ORDER BY [{$c['resets']}] DESC, [{$c['level']}] DESC";

    try {
        $stmt = $pdo->query($sql);
        return ['data' => $stmt->fetchAll()];
    } catch (Throwable $e) {
        return ['error' => 'Error al consultar personajes: revisa el mapeo de columnas en config.php.'];
    }
}

function getTopGuilds(int $limit = 10): array
{
    global $DB_TABLES;
    $pdo = Database::getConnection();
    if (!$pdo) {
        return ['error' => 'Sin conexión a SQL Server 2019.'];
    }

    $g  = $DB_TABLES['guilds'];
    $gm = $DB_TABLES['guild_members'];

    $sql = "SELECT TOP {$limit}
                g.[{$g['name']}] AS guild_name,
                ISNULL(g.[{$g['score']}], 0) AS score,
                g.[{$g['master']}] AS master,
                (SELECT COUNT(*) FROM [{$gm['table']}] m WHERE m.[{$gm['guild_name']}] = g.[{$g['name']}]) AS members
            FROM [{$g['table']}] g
            ORDER BY ISNULL(g.[{$g['score']}], 0) DESC, members DESC";

    try {
        $stmt = $pdo->query($sql);
        return ['data' => $stmt->fetchAll()];
    } catch (Throwable $e) {
        return ['error' => 'No disponible: revisa la tabla Guild en config.php.'];
    }
}

function getLatestNews(int $limit = 10): array
{
    global $DB_TABLES;
    $pdo = Database::getConnection();
    if (!$pdo) {
        return ['error' => 'No disponible: revisa la conexión y el mapeo de tablas en config.php. Ejecuta database/portal_tables.sql para crear las tablas del portal.'];
    }

    $n = $DB_TABLES['news'];
    $sql = "SELECT TOP {$limit}
                [{$n['id']}] AS id,
                [{$n['title']}] AS title,
                [{$n['category']}] AS category,
                [{$n['content']}] AS content,
                [{$n['author']}] AS author,
                CONVERT(VARCHAR(16), [{$n['created_at']}], 120) AS created_at
            FROM [{$n['table']}]
            ORDER BY [{$n['id']}] DESC";

    try {
        $stmt = $pdo->query($sql);
        return ['data' => $stmt->fetchAll()];
    } catch (Throwable $e) {
        return ['error' => 'No disponible: revisa la conexión y el mapeo de tablas en config.php. Ejecuta database/portal_tables.sql para crear las tablas del portal.'];
    }
}

function getAccountCharacters(string $accountId): array
{
    global $DB_TABLES;
    $pdo = Database::getConnection();
    if (!$pdo || $accountId === '') {
        return [];
    }

    $c = $DB_TABLES['characters'];
    try {
        $sql = "SELECT
                    [{$c['name']}] AS name,
                    [{$c['level']}] AS clevel,
                    [{$c['resets']}] AS resets,
                    [{$c['class']}] AS class_id,
                    [{$c['strength']}] AS strength,
                    [{$c['dexterity']}] AS dexterity,
                    [{$c['vitality']}] AS vitality,
                    [{$c['energy']}] AS energy,
                    [{$c['leadership']}] AS leadership,
                    [{$c['level_up_pt']}] AS points
                FROM [{$c['table']}]
                WHERE [{$c['account_id']}] = :acc";
        $stmt = $pdo->prepare($sql);
        $stmt->execute([':acc' => $accountId]);
        return $stmt->fetchAll();
    } catch (Throwable $e) {
        return [];
    }
}


/**
 * Formatea el tiempo restante de VIP a partir de DATETIME, fecha string o timestamp unix.
 */
function formatRemainingVipTime($rawExpire): string
{
    if ($rawExpire === null || $rawExpire === '') {
        return 'Sin vencimiento / No activo';
    }

    $targetTs = null;

    if (is_int($rawExpire) || (is_string($rawExpire) && ctype_digit(trim($rawExpire)))) {
        $num = (int)trim((string)$rawExpire);
        if ($num <= 0) {
            return 'Sin tiempo activo';
        }
        $targetTs = $num;
    } else {
        $str = trim((string)$rawExpire);
        if ($str === '' || $str === '0' || str_starts_with($str, '1900-01-01')) {
            return 'Sin tiempo activo';
        }
        $parsed = strtotime($str);
        if ($parsed === false || $parsed <= 0) {
            return $str;
        }
        $targetTs = $parsed;
    }

    $now = time();
    $diff = $targetTs - $now;
    if ($diff <= 0) {
        return 'Vencido';
    }

    $days  = intdiv($diff, 86400);
    $hours = intdiv($diff % 86400, 3600);
    $mins  = intdiv($diff % 3600, 60);

    $parts = [];
    if ($days > 0) {
        $parts[] = $days . ($days === 1 ? ' día' : ' días');
    }
    if ($hours > 0) {
        $parts[] = $hours . ($hours === 1 ? ' hora' : ' horas');
    }
    if ($days === 0 && $mins > 0) {
        $parts[] = $mins . ($mins === 1 ? ' minuto' : ' minutos');
    }
    if (empty($parts)) {
        $parts[] = 'Menos de 1 minuto';
    }

    return implode(', ', $parts);
}

/**
 * Obtiene WCoin, WPoint, Goblin Point, Tipo de VIP y Tiempo restante de VIP de la cuenta.
 */
function getAccountCoinsAndVip(string $accountId): array
{
    global $COINS_VIP_CONFIG;

    $result = [
        'wcoin'          => 0,
        'wpoint'         => 0,
        'goblin'         => 0,
        'vip_type_label' => $COINS_VIP_CONFIG['vip_types']['0'] ?? 'Sin VIP / Normal',
        'vip_raw_type'   => '0',
        'vip_remaining'  => 'Sin VIP activo',
        'vip_expire_raw' => null,
        'notes'          => [],
    ];

    if ($accountId === '') {
        return $result;
    }

    $pdo = Database::getConnection();
    if (!$pdo) {
        $result['notes'][] = 'Sin conexión a SQL Server 2019.';
        return $result;
    }

    // 1. Consultar Coins (WCoin, WPoint, Goblin Point)
    $cTable = trim((string)($COINS_VIP_CONFIG['coins_table'] ?? ''));
    $cAcc   = trim((string)($COINS_VIP_CONFIG['coins_account_col'] ?? ''));
    if ($cTable !== '' && $cAcc !== '') {
        $cols = [];
        if (!empty($COINS_VIP_CONFIG['wcoin_col'])) {
            $cols[] = "ISNULL([{$COINS_VIP_CONFIG['wcoin_col']}], 0) AS wcoin_val";
        }
        if (!empty($COINS_VIP_CONFIG['wpoint_col'])) {
            $cols[] = "ISNULL([{$COINS_VIP_CONFIG['wpoint_col']}], 0) AS wpoint_val";
        }
        if (!empty($COINS_VIP_CONFIG['goblin_col'])) {
            $cols[] = "ISNULL([{$COINS_VIP_CONFIG['goblin_col']}], 0) AS goblin_val";
        }

        if (!empty($cols)) {
            try {
                $sql = "SELECT TOP 1 " . implode(', ', $cols) . " FROM [{$cTable}] WHERE [{$cAcc}] = :acc";
                $stmt = $pdo->prepare($sql);
                $stmt->execute([':acc' => $accountId]);
                $row = $stmt->fetch();
                if ($row) {
                    if (isset($row['wcoin_val']))  $result['wcoin']  = (int)$row['wcoin_val'];
                    if (isset($row['wpoint_val'])) $result['wpoint'] = (int)$row['wpoint_val'];
                    if (isset($row['goblin_val'])) $result['goblin'] = (int)$row['goblin_val'];
                }
            } catch (Throwable $e) {
                $result['notes'][] = 'Revisa tabla/columnas de Coins en $COINS_VIP_CONFIG (' . $cTable . ').';
            }
        }
    }

    // 2. Consultar VIP (Tipo y Vencimiento / Tiempo restante)
    $vTable = trim((string)($COINS_VIP_CONFIG['vip_table'] ?? ''));
    $vAcc   = trim((string)($COINS_VIP_CONFIG['vip_account_col'] ?? ''));
    if ($vTable !== '' && $vAcc !== '') {
        $vCols = [];
        if (!empty($COINS_VIP_CONFIG['vip_type_col'])) {
            $vCols[] = "[{$COINS_VIP_CONFIG['vip_type_col']}] AS vip_type_val";
        }
        if (!empty($COINS_VIP_CONFIG['vip_expire_col'])) {
            $vCols[] = "[{$COINS_VIP_CONFIG['vip_expire_col']}] AS vip_expire_val";
        }

        if (!empty($vCols)) {
            try {
                $sql = "SELECT TOP 1 " . implode(', ', $vCols) . " FROM [{$vTable}] WHERE [{$vAcc}] = :acc";
                $stmt = $pdo->prepare($sql);
                $stmt->execute([':acc' => $accountId]);
                $vRow = $stmt->fetch();
                if ($vRow) {
                    if (array_key_exists('vip_type_val', $vRow) && $vRow['vip_type_val'] !== null) {
                        $rawType = trim((string)$vRow['vip_type_val']);
                        $result['vip_raw_type'] = $rawType;
                        $map = $COINS_VIP_CONFIG['vip_types'] ?? [];
                        if (isset($map[$rawType])) {
                            $result['vip_type_label'] = (string)$map[$rawType];
                        } elseif ($rawType !== '' && $rawType !== '0') {
                            $result['vip_type_label'] = 'VIP (' . $rawType . ')';
                        }
                    }

                    if (array_key_exists('vip_expire_val', $vRow)) {
                        $expVal = $vRow['vip_expire_val'];
                        if ($expVal instanceof DateTimeInterface) {
                            $expVal = $expVal->format('Y-m-d H:i:s');
                        }
                        $result['vip_expire_raw'] = $expVal;
                        if (($result['vip_raw_type'] ?? '0') === '0' && ($expVal === null || $expVal === '' || (string)$expVal === '0')) {
                            $result['vip_remaining'] = 'No aplica (Sin VIP)';
                        } else {
                            $result['vip_remaining'] = formatRemainingVipTime($expVal);
                        }
                    }
                }
            } catch (Throwable $e) {
                $result['notes'][] = 'Revisa tabla/columnas de VIP en $COINS_VIP_CONFIG (' . $vTable . ').';
            }
        }
    }

    return $result;
}

function getWebShopItems(bool $onlyActive = true): array
{
    $pdo = Database::getConnection();
    if (!$pdo) {
        return ['error' => 'Sin conexión a SQL Server 2019.'];
    }
    try {
        $where = $onlyActive ? "WHERE [is_active] = 1" : "";
        $sql = "SELECT * FROM [dbo].[WEB_SHOP_ITEMS] {$where} ORDER BY [id] DESC";
        $stmt = $pdo->query($sql);
        return ['data' => $stmt->fetchAll()];
    } catch (Throwable $e) {
        return ['error' => 'Tabla WEB_SHOP_ITEMS no encontrada. Ejecuta database/webshop_tables.sql en SQL Server.'];
    }
}
