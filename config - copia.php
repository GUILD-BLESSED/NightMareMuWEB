<?php
/**
 * Archivo de Configuración Principal - Portal MuOnline Season 6 Episodio 3
 * Compatible con PHP 8.5 y SQL Server 2019 (PDO_SQLSRV / SQLSRV)
 */

declare(strict_types=1);

if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

// =========================================================================
// 1. CONEXIÓN A SQL SERVER 2019
// =========================================================================
define('DB_HOST', '127.0.0.1');
define('DB_PORT', '1433');
define('DB_NAME', 'MuOnline');
define('DB_USER', 'sa');
define('DB_PASS', 'Rti6uewb');
// 'pdo_sqlsrv' (recomendado para PHP 8.5) o 'sqlsrv'
define('DB_DRIVER', 'pdo_sqlsrv');
// Desactivar validación estricta de certificado SSL local en SQL Server 2019
define('DB_TRUST_CERT', true);

// =========================================================================
// 2. INFORMACIÓN GENERAL Y PARÁMETROS DEL SERVIDOR
// =========================================================================
$SERVER_CONFIG = [
    'name'          => 'MU NIGHTMARE',
    'season'        => 'Season 6 Episodio 3',
    'hero_eyebrow'  => 'TU LEYENDA COMIENZA AQUÍ',
    'hero_title'    => 'EL DESTINO DE MU',
    'hero_subtitle' => 'Regresa a un mundo de aventuras, alianzas y batallas épicas. Forja tu leyenda en Season 6 Episodio 3.',
    'exp'           => '500x',
    'drop'          => '20x',
    'max_resets'    => '300',
    'max_points'    => '65000',
    'download_url'  => 'https://mega.nz/file/tu-enlace-cliente-s6ep3',
    'download_size' => '1.45 GB (Cliente Completo + Audio)',
    'discord_url'   => 'https://discord.gg/tu-servidor',
];

// =========================================================================
// 3. ADMINISTRADORES DEL PORTAL / DETECCIÓN GM (ESTILO MUCORE /admincp)
// =========================================================================
$ADMIN_CONFIG = [
    // Cuentas permitidas explícitamente (opcional si detecta GM en BD)
    'admin_accounts'    => ['admin', 'Admin', 'ADMIN', 'GameMaster'],
    // Clave maestra opcional para /admincp
    'master_key'        => 'AdminMu2026*',
    // Detectar automáticamente cuentas que tengan un personaje GM (CtlCode >= 8 o >= 32 según tus files)
    'detect_char_gm'    => true,
    'gm_min_ctl_code'   => 8,
    // También revisar si MEMB_INFO tiene columna de privilegio/GM (opcional, ej. 'ctl1_code' o 'IsGM')
    'gm_account_col'    => '',
    'gm_account_values' => ['1', '8', '16', '24', '32'],
];

// =========================================================================
// 4. MÓDULOS HABILITADOS AL INICIAR SESIÓN (EDITABLE)
// =========================================================================
$USER_MODULES = [
    [
        'key'         => 'webshop',
        'title'       => 'WebShop',
        'tag'         => 'TIENDA',
        'description' => 'Tienda de ítems, sets, alas y consumibles Season 6 Ep 3 (estructura base lista para tus ítems).',
        'badge'       => 'LISTO PARA CONFIGURAR',
    ],
    [
        'key'         => 'taller',
        'title'       => 'Taller',
        'tag'         => 'FORJA / TALLER',
        'description' => 'Herramientas de taller, mejoras, opciones o servicios especiales de personaje.',
        'badge'       => 'LISTO PARA CONFIGURAR',
    ],
    [
        'key'         => 'repartir_puntos',
        'title'       => 'Repartir Puntos',
        'tag'         => 'STATS',
        'description' => 'Asigna puntos de Fuerza, Agilidad, Vitalidad, Energía y Comando (límite configurado en 65,000).',
        'badge'       => 'LISTO PARA CONECTAR',
    ],
    [
        'key'         => 'comprar_vip',
        'title'       => 'Comprar VIP',
        'tag'         => 'MEMBRESÍA',
        'description' => 'Activa o extiende planes VIP con bonificación de experiencia, drop y beneficios en el servidor.',
        'badge'       => 'LISTO PARA CONFIGURAR',
    ],
    [
        'key'         => 'comprar_coins',
        'title'       => 'Comprar Coins',
        'tag'         => 'CRÉDITOS / BINANCE',
        'description' => 'Recarga WCoinC / GoblinPoints / Coins mediante Binance Pay o transferencia USDT.',
        'badge'       => 'BINANCE HABILITADO',
    ],
];

// =========================================================================
// 5. MAPEO DE TABLAS Y COLUMNAS DE LA BASE DE DATOS (EDITABLE)
// =========================================================================
$DB_TABLES = [
    'accounts' => [
        'table'        => 'MEMB_INFO',
        'id'           => 'memb___id',
        'password'     => 'memb__pwd',
        'name'         => 'memb_name',
        'email'        => 'mail_addr',
        'sno_numb'     => 'sno__numb',
        'bloc_code'    => 'bloc_code',
        'ctl1_code'    => 'ctl1_code',
        'pwd_mode'     => 'plain', // 'plain', 'md5', 'sha256'
    ],

    'characters' => [
        'table'        => 'Character',
        'account_id'   => 'AccountID',
        'name'         => 'Name',
        'level'        => 'cLevel',
        'resets'       => 'ResetCount',
        'master_reset' => 'MasterResetCount',
        'class'        => 'Class',
        'strength'     => 'Strength',
        'dexterity'    => 'Dexterity',
        'vitality'     => 'Vitality',
        'energy'       => 'Energy',
        'leadership'   => 'Leadership',
        'level_up_pt'  => 'LevelUpPoint',
        'pk_count'     => 'PkCount',
        'ctl_code'     => 'CtlCode',
        'hide_gm'      => true,
    ],

    'guilds' => [
        'table'        => 'Guild',
        'name'         => 'G_Name',
        'score'        => 'G_Score',
        'master'       => 'G_Master',
        'mark'         => 'G_Mark',
    ],

    'guild_members' => [
        'table'        => 'GuildMember',
        'guild_name'   => 'G_Name',
        'char_name'    => 'Name',
        'status'       => 'G_Status',
    ],

    'news' => [
        'table'        => 'WEB_NEWS',
        'id'           => 'id',
        'title'        => 'title',
        'category'     => 'category',
        'content'      => 'content',
        'author'       => 'author',
        'created_at'   => 'created_at',
    ],

    'chat' => [
        'table'        => 'WEB_CHAT',
        'id'           => 'id',
        'username'     => 'username',
        'message'      => 'message',
        'created_at'   => 'created_at',
    ],
];

// =========================================================================
// 6. CONFIGURACIÓN DE DONACIONES POR BINANCE
// =========================================================================
$DONATION_CONFIG = [
    'enabled'       => true,
    'binance_id'    => '482910384',
    'wallet_usdt'   => 'TX9kLmPqR7vW2nB5cZ8jF4hD1sA6gY3eQp',
    'network'       => 'TRC20 (Tron) / BEP20 (BSC) / Binance Pay',
    'coin_name'     => 'WCoinC / GoblinPoints',
    'rate_info'     => '1 USDT = 100 WCoinC (+15% Bonus)',
    'support_link'  => 'https://discord.gg/tu-servidor',
    'packages'      => [
        ['name' => 'Pack Iniciador', 'usdt' => '5.00',  'coins' => '500 WCoinC'],
        ['name' => 'Pack Guerrero',  'usdt' => '10.00', 'coins' => '1,100 WCoinC'],
        ['name' => 'Pack Leyenda',   'usdt' => '25.00', 'coins' => '3,000 WCoinC'],
        ['name' => 'Pack Emperador', 'usdt' => '50.00', 'coins' => '6,500 WCoinC'],
    ],
];

// =========================================================================
// 7. NOMBRES DE CLASES SEASON 6 EPISODIO 3
// =========================================================================
$MU_CLASSES = [
    0  => 'Dark Wizard',
    1  => 'Soul Master',
    2  => 'Grand Master',
    16 => 'Dark Knight',
    17 => 'Blade Knight',
    18 => 'Blade Master',
    32 => 'Fairy Elf',
    33 => 'Muse Elf',
    34 => 'High Elf',
    48 => 'Magic Gladiator',
    49 => 'Duel Master',
    50 => 'Duel Master',
    64 => 'Dark Lord',
    65 => 'Lord Emperor',
    66 => 'Lord Emperor',
    80 => 'Summoner',
    81 => 'Bloody Summoner',
    82 => 'Dimension Master',
    96 => 'Rage Fighter',
    97 => 'Fist Master',
    98 => 'Fist Master',
];
