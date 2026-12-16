<?php
// Configuración de Base de Datos SQL Server (PDO sqlsrv)
define('DB_HOST', 'localhost'); // O IP de tu SQL Server, ej: 127.0.0.1\SQLEXPRESS
define('DB_NAME', 'MuOnline');
define('DB_USER', 'sa');
define('DB_PASS', 'Rti6uewb');

// Configuración Económica RMT
define('POINTS_PER_USD', 10);       // $1 USD = 10 Puntos
define('MARKET_FEE_PERCENT', 10);   // 10% comisión del servidor por venta
define('ESCROW_HOURS', 24);         // 24 horas de retención antes de poder retirar
define('OFFER_DURATION_DAYS', 3);   // 3 días de duración en el mercado
define('MIN_WITHDRAW_POINTS', 100); // Mínimo 100 puntos ($10 USD) para retirar
define('MAX_CHARS_PER_ACC', 5);     // Máximo de personajes por cuenta en Season 6

// Cuentas de Administrador (usuarios autorizados para aprobar donaciones y retiros)
define('ADMIN_ACCOUNTS', ['admin', 'admin']);

// Configuración de Seguridad de Contraseñas de MuOnline
// Opciones: 'PLAIN' (texto plano, común en Season 6), 'MD5' (si usas MD5 en MuOnline)
define('PASSWORD_MODE', 'PLAIN');

session_start();
?>
