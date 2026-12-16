================================================================================
PORTAL WEB MUONLINE SEASON 6 EPISODIO 3 (PHP 8.5 + SQL SERVER 2019)
================================================================================

1. ESTRUCTURA DEL PROYECTO
   - config.php                 -> Configuración de SQL Server 2019, rates, Binance,
                                   mapeo de tablas y claves de administrador ($ADMIN_CONFIG).
   - index.php                  -> Página principal con estética Dark Royal Blue.
   - admin_noticias.php         -> Panel Administrador de Noticias (Crear, Editar, Eliminar).
   - includes/db.php            -> Conexión PDO_SQLSRV y consultas de Rankings/Noticias.
   - api/auth.php               -> Inicio de sesión y registro en MEMB_INFO.
   - api/chat.php               -> Chat global en tiempo real (Plaza de Lorencia).
   - api/news_admin.php         -> Backend AJAX para publicar/editar/borrar noticias.
   - database/portal_tables.sql -> Script SQL para crear WEB_NEWS y WEB_CHAT en MuOnline.
   - database/portal_modules.sql -> Configuración de módulos del Panel de Jugador.
   - workshop.php                -> Taller de mejoras para inventario Season 6 Ep. 3.
   - database/workshop_tables.sql -> Configuración de costos y límites del Taller.
   - assets/css/style.css       -> Estilos visuales completos.
   - assets/js/app.js           -> Lógica AJAX para login, registro, chat y Binance.

2. ACCESO AL GESTOR DE NOTICIAS (admin_noticias.php)
   - Puedes entrar desde el botón "Admin Noticias" en la barra superior o entrando a:
     http://127.0.0.1/TU_CARPETA/admin_noticias.php
   - Formas de acceso configuradas en `config.php` (`$ADMIN_CONFIG`):
     a) Iniciando sesión con una cuenta incluida en `admin_accounts` (por defecto: `admin` o `GameMaster`).
     b) Ingresando la clave maestra (`master_key`, por defecto: `AdminMu2026*`).

3. INSTALACIÓN Y USO DEL TALLER
   - Ejecuta `database/workshop_tables.sql` en la base de datos MuOnline antes de activar el Taller.
   - Inicia sesión en el portal y abre Panel de Jugador > Taller. El acceso es exclusivo para la cuenta autenticada.
   - Elige un personaje y un ítem del inventario. Se puede subir el nivel hasta +13, aumentar Life, agregar Luck/Skill y seleccionar opciones Excellent.
   - La cuenta debe estar desconectada del juego para modificar el inventario.
   - Configura moneda (WCoinC/WCoinP), precios por mejora, límites y estado desde AdminCP > Precios del Taller.
   - El inventario debe usar el formato Season 6 Episodio 3 de 16 bytes por slot; el saldo se toma de `CashShopData`.

4. ADMINISTRAR LOS MÓDULOS DEL PORTAL
   - Ejecuta `database/portal_modules.sql` en la base de datos MuOnline.
   - Entra a AdminCP > Módulos del Portal para activar o desactivar WebShop, Forja, Repartir Puntos, Comprar VIP y Comprar Coins.
   - Al desactivar un módulo, desaparece del Panel de Jugador y sus páginas/API quedan bloqueadas. Al activarlo vuelve a estar disponible.
