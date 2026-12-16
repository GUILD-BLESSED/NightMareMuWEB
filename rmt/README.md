# Sistema RMT Independiente para MuOnline (PHP + SQL Server)

Este paquete replica el ecosistema RMT seguro de Mu Tiburón y funciona de manera **100% independiente** (solo requiere apuntar a tu base de datos `MuOnline`).

## Características Incluidas
1. **Detección Automática de Baúl (16 Bytes o 32 Bytes):** No necesitas saber el tamaño hexadecimal de tu `warehouse`; el sistema calcula automáticamente la longitud del binario `Items` en SQL Server.
2. **Protección Anti-Dupe:** Verifica en `MEMB_STAT` que la cuenta esté desconectada (`ConnectStat = 0`) antes de mover ítems o personajes.
3. **Banco Web Bidireccional:** Extrae ítems del baúl del juego hacia la web y permite devolverlos a cualquier casilla libre del baúl.
4. **Mercado P2P (Ítems y Personajes):**
   - Publicación por 3 días con retorno automático si no se vende.
   - Comisión automática del **10%** para el servidor.
   - Retención de seguridad (**Escrow 24 horas**) antes de habilitar el retiro en dólares.
5. **Sistema de Donaciones y Retiros:**
   - Conversión `$1 USD = 10 Puntos`.
   - Mínimo de retiro de `100 puntos ($10 USD)` hacia Binance Pay, Pago Móvil o Transferencia.
   - Panel Administrativo (`admin.php`) para aprobar recargas y marcar retiros como pagados.

## Pasos de Instalación
1. **Base de Datos:** Abre **SQL Server Management Studio (SSMS)**, carga el archivo `install_rmt.sql` y ejecútalo sobre tu base de datos `MuOnline`.
2. **Configuración:** Edita `config/config.php` con el usuario/contraseña de tu SQL Server (`sa`) y coloca el nombre de tu cuenta administradora en `ADMIN_ACCOUNTS`.
3. **Despliegue Web:** Copia la carpeta `mu_rmt_system` dentro de `htdocs` (XAMPP) o la raíz de tu servidor web (ej. `http://tuserver.com/rmt/`).
4. **Tarea Programada (Cron):** Configura el Programador de Tareas de Windows para ejecutar `php.exe C:\xampp\htdocs\rmt\cron\process_rmt.php` cada 30 minutos (también puedes ejecutarlo manualmente con un botón desde `admin.php`).
