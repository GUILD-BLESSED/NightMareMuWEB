<?php
declare(strict_types=1);
require_once __DIR__ . '/includes/db.php';

$isAdmin    = isPortalAdmin();
$loggedUser = $_SESSION['mu_user'] ?? null;
$newsList   = $isAdmin ? getLatestNews(50) : ['data' => []];
?>
<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Gestor de Noticias — <?= htmlspecialchars($SERVER_CONFIG['name']) ?></title>
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Cinzel:wght@500;600;700&family=Inter:wght@400;500;600;700&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="assets/css/style.css">
    <style>
        .admin-layout {
            display: grid;
            grid-template-columns: 1fr 1.25fr;
            gap: 28px;
            align-items: start;
        }
        .form-select, .form-textarea {
            width: 100%;
            padding: 13px 15px;
            background: rgba(7, 13, 30, 0.75);
            border: 1px solid var(--border-subtle);
            color: #ffffff;
            font-size: 0.92rem;
            font-family: var(--font-sans);
            outline: none;
            transition: border-color 0.2s ease;
        }
        .form-select:focus, .form-textarea:focus {
            border-color: #7ea3ff;
        }
        .form-textarea {
            min-height: 150px;
            resize: vertical;
            line-height: 1.55;
        }
        .news-admin-item {
            border: 1px solid var(--border-subtle);
            background: rgba(7, 13, 30, 0.65);
            padding: 20px;
            margin-bottom: 14px;
        }
        .news-admin-top {
            display: flex;
            justify-content: space-between;
            align-items: flex-start;
            gap: 12px;
            margin-bottom: 10px;
        }
        .news-admin-badge {
            display: inline-block;
            font-size: 0.68rem;
            font-weight: 700;
            letter-spacing: 0.14em;
            text-transform: uppercase;
            color: #84a8ff;
            border: 1px solid rgba(132, 168, 255, 0.35);
            padding: 3px 8px;
            margin-bottom: 6px;
        }
        .news-admin-actions {
            display: flex;
            gap: 8px;
            flex-shrink: 0;
        }
        .btn-mini {
            padding: 6px 12px;
            font-size: 0.72rem;
            font-weight: 600;
            letter-spacing: 0.1em;
            text-transform: uppercase;
            border: 1px solid var(--border-strong);
            background: rgba(255,255,255,0.05);
            color: #fff;
            cursor: pointer;
        }
        .btn-mini:hover {
            background: #fff;
            color: #091126;
        }
        .btn-mini.danger {
            border-color: rgba(248, 113, 113, 0.45);
            color: #fca5a5;
        }
        .btn-mini.danger:hover {
            background: #ef4444;
            color: #fff;
            border-color: #ef4444;
        }
        .btn-secondary-outline {
            width: 100%;
            margin-top: 10px;
            padding: 12px 18px;
            background: transparent;
            border: 1px solid var(--border-strong);
            color: #cbd8f8;
            font-size: 0.76rem;
            font-weight: 600;
            letter-spacing: 0.14em;
            text-transform: uppercase;
            cursor: pointer;
        }
        .btn-secondary-outline:hover {
            border-color: #fff;
            color: #fff;
        }
        @media (max-width: 960px) {
            .admin-layout {
                grid-template-columns: 1fr;
            }
        }
    </style>
</head>
<body>

    <header class="navbar">
        <div class="container navbar-inner">
            <a href="index.php" class="brand">
                <span class="brand-logo">M</span>
                <div class="brand-text">
                    <span class="brand-title"><?= htmlspecialchars($SERVER_CONFIG['name']) ?></span>
                    <span class="brand-sub">PANEL DE ADMINISTRACIÓN</span>
                </div>
            </a>

            <nav class="nav-links">
                <a href="index.php#inicio">Inicio</a>
                <a href="index.php#noticias">Ver Noticias en Web</a>
                <a href="index.php#rankings">Rankings</a>
            </nav>

            <div class="nav-actions">
                <a href="index.php" class="btn-nav-login">&larr; Volver al Portal</a>
                <?php if ($isAdmin || $loggedUser): ?>
                    <button type="button" id="logoutBtn" class="btn-nav-login">Salir</button>
                <?php endif; ?>
            </div>
        </div>
    </header>

    <section class="section">
        <div class="container">
            <div class="section-header-split">
                <div>
                    <div class="eyebrow">ADMINISTRACIÓN DE CONTENIDO</div>
                    <h1 class="section-title">GESTOR DE<br>NOTICIAS</h1>
                </div>
                <p class="section-subtitle-right">
                    Publica anuncios oficiales, horarios de eventos, mantenimientos o actualizaciones directamente en <strong><?= htmlspecialchars($DB_TABLES['news']['table']) ?></strong>.
                </p>
            </div>

            <?php if (!$isAdmin): ?>
                <!-- ACCESO RESTRINGIDO -->
                <div class="auth-grid">
                    <div class="panel-box">
                        <div class="panel-kicker">OPCIÓN 1 • CLAVE MAESTRA</div>
                        <h3 class="panel-title" style="margin-bottom: 18px;">ACCESO DIRECTO ADMIN</h3>
                        <p style="font-size:0.86rem; color:var(--text-muted); margin-bottom:18px;">
                            Ingresa la clave maestra definida en <code>$ADMIN_CONFIG['master_key']</code> dentro de <strong>config.php</strong>.
                        </p>
                        <form id="adminKeyForm">
                            <div class="form-group">
                                <label class="form-label" for="master_key">Clave Maestra</label>
                                <input class="form-input" type="password" id="master_key" name="master_key" required placeholder="••••••••••••">
                            </div>
                            <button type="submit" class="btn-full-white">DESBLOQUEAR PANEL &rarr;</button>
                            <div id="adminKeyFeedback" class="form-feedback"></div>
                        </form>
                    </div>

                    <div class="panel-box">
                        <div class="panel-kicker">OPCIÓN 2 • CUENTA GAME MASTER</div>
                        <h3 class="panel-title" style="margin-bottom: 18px;">CUENTA AUTORIZADA</h3>
                        <p style="font-size:0.86rem; color:var(--text-muted); margin-bottom:20px;">
                            También puedes iniciar sesión en la página principal con cualquiera de las cuentas incluidas en <code>$ADMIN_CONFIG['admin_accounts']</code>:
                        </p>
                        <div class="news-box-notice" style="margin-bottom:20px;">
                            Cuentas autorizadas actuales:<br>
                            <strong style="color:#fff;"><?= htmlspecialchars(implode(', ', $ADMIN_CONFIG['admin_accounts'])) ?></strong>
                        </div>
                        <a href="index.php#cuenta" class="btn-primary-white" style="width:100%;">IR A INICIAR SESIÓN &rarr;</a>
                    </div>
                </div>
            <?php else: ?>
                <!-- PANEL CRUD DE NOTICIAS -->
                <div class="admin-layout">
                    <!-- FORMULARIO CREAR / EDITAR -->
                    <div class="panel-box">
                        <div class="panel-header">
                            <div>
                                <div class="panel-kicker" id="formModeKicker">NUEVA PUBLICACIÓN</div>
                                <h2 class="panel-title" id="formModeTitle">PUBLICAR NOTICIA</h2>
                            </div>
                            <span class="badge-live">CONECTADO</span>
                        </div>

                        <form id="newsCrudForm">
                            <input type="hidden" id="news_id" name="id" value="0">

                            <div class="form-group">
                                <label class="form-label" for="news_title">Título de la Noticia</label>
                                <input class="form-input" type="text" id="news_title" name="title" maxlength="150" required placeholder="Ej: ¡Apertura Castle Siege Domingo 20:00!">
                            </div>

                            <div class="form-group">
                                <label class="form-label" for="news_category">Categoría / Etiqueta</label>
                                <select class="form-select" id="news_category" name="category">
                                    <option value="ANUNCIO">ANUNCIO</option>
                                    <option value="EVENTOS">EVENTOS</option>
                                    <option value="LANZAMIENTO">LANZAMIENTO</option>
                                    <option value="ACTUALIZACIÓN">ACTUALIZACIÓN</option>
                                    <option value="MANTENIMIENTO">MANTENIMIENTO</option>
                                    <option value="PROMOCIÓN">PROMOCIÓN</option>
                                </select>
                            </div>

                            <div class="form-group">
                                <label class="form-label" for="news_author">Autor</label>
                                <input class="form-input" type="text" id="news_author" name="author" maxlength="50" value="<?= htmlspecialchars($loggedUser ?? 'Admin') ?>" required>
                            </div>

                            <div class="form-group">
                                <label class="form-label" for="news_content">Contenido de la Noticia</label>
                                <textarea class="form-textarea" id="news_content" name="content" required placeholder="Escribe aquí todos los detalles, horarios, recompensas o cambios del servidor..."></textarea>
                            </div>

                            <button type="submit" id="saveNewsBtn" class="btn-full-white">PUBLICAR NOTICIA &rarr;</button>
                            <button type="button" id="cancelEditBtn" class="btn-secondary-outline" style="display:none;">CANCELAR EDICIÓN</button>
                            <div id="newsCrudFeedback" class="form-feedback"></div>
                        </form>
                    </div>

                    <!-- LISTADO DE NOTICIAS PUBLICADAS -->
                    <div class="panel-box">
                        <div class="panel-header">
                            <div>
                                <div class="panel-kicker">BASE DE DATOS: <?= htmlspecialchars(DB_NAME) ?></div>
                                <h2 class="panel-title">NOTICIAS PUBLICADAS</h2>
                            </div>
                            <span class="badge-live"><?= isset($newsList['data']) ? count($newsList['data']) : 0 ?> TOTAL</span>
                        </div>

                        <?php if (isset($newsList['error'])): ?>
                            <div class="news-box-notice"><?= htmlspecialchars($newsList['error']) ?></div>
                        <?php elseif (empty($newsList['data'])): ?>
                            <div class="news-box-notice">No hay noticias registradas aún. Crea la primera usando el formulario de la izquierda.</div>
                        <?php else: ?>
                            <?php foreach ($newsList['data'] as $item): ?>
                                <div class="news-admin-item" id="news-row-<?= (int)$item['id'] ?>">
                                    <div class="news-admin-top">
                                        <div>
                                            <span class="news-admin-badge"><?= htmlspecialchars($item['category']) ?></span>
                                            <h3 style="font-family:var(--font-display); font-size:1.12rem; color:#fff; margin-bottom:4px;">
                                                <?= htmlspecialchars($item['title']) ?>
                                            </h3>
                                            <div style="font-size:0.75rem; color:var(--text-muted);">
                                                ID #<?= (int)$item['id'] ?> &bull; Por <?= htmlspecialchars($item['author']) ?> &bull; <?= htmlspecialchars($item['created_at']) ?>
                                            </div>
                                        </div>

                                        <div class="news-admin-actions">
                                            <button type="button"
                                                    class="btn-mini btn-edit-news"
                                                    data-id="<?= (int)$item['id'] ?>"
                                                    data-title="<?= htmlspecialchars($item['title'], ENT_QUOTES) ?>"
                                                    data-category="<?= htmlspecialchars($item['category'], ENT_QUOTES) ?>"
                                                    data-author="<?= htmlspecialchars($item['author'], ENT_QUOTES) ?>"
                                                    data-content="<?= htmlspecialchars($item['content'], ENT_QUOTES) ?>">
                                                Editar
                                            </button>
                                            <button type="button"
                                                    class="btn-mini danger btn-delete-news"
                                                    data-id="<?= (int)$item['id'] ?>">
                                                Eliminar
                                            </button>
                                        </div>
                                    </div>
                                    <p style="font-size:0.86rem; color:#c8d6f7; white-space:pre-line;"><?= htmlspecialchars($item['content']) ?></p>
                                </div>
                            <?php endforeach; ?>
                        <?php endif; ?>
                    </div>
                </div>
            <?php endif; ?>
        </div>
    </section>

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
                <a href="index.php" style="text-decoration:underline;">Volver al sitio público</a>
            </div>
        </div>
    </footer>

    <script src="assets/js/app.js"></script>
    <script>
    document.addEventListener('DOMContentLoaded', () => {
        // Acceso con clave maestra
        const adminKeyForm = document.getElementById('adminKeyForm');
        if (adminKeyForm) {
            adminKeyForm.addEventListener('submit', async (e) => {
                e.preventDefault();
                const fb = document.getElementById('adminKeyFeedback');
                fb.className = 'form-feedback';
                fb.textContent = 'Verificando clave...';

                const fd = new FormData(adminKeyForm);
                fd.append('action', 'admin_key_login');

                const res = await fetch('api/news_admin.php', { method: 'POST', body: fd });
                const data = await res.json();
                fb.textContent = data.message;
                fb.classList.add(data.ok ? 'ok' : 'err');
                if (data.ok) {
                    setTimeout(() => window.location.reload(), 600);
                }
            });
        }

        // Crear / Actualizar Noticia
        const newsForm = document.getElementById('newsCrudForm');
        const idInput = document.getElementById('news_id');
        const titleInput = document.getElementById('news_title');
        const catSelect = document.getElementById('news_category');
        const authorInput = document.getElementById('news_author');
        const contentInput = document.getElementById('news_content');
        const saveBtn = document.getElementById('saveNewsBtn');
        const cancelBtn = document.getElementById('cancelEditBtn');
        const modeKicker = document.getElementById('formModeKicker');
        const modeTitle = document.getElementById('formModeTitle');

        if (newsForm) {
            newsForm.addEventListener('submit', async (e) => {
                e.preventDefault();
                const fb = document.getElementById('newsCrudFeedback');
                fb.className = 'form-feedback';
                fb.textContent = 'Guardando en SQL Server...';

                const fd = new FormData(newsForm);
                const isEdit = parseInt(idInput.value, 10) > 0;
                fd.append('action', isEdit ? 'update' : 'create');

                const res = await fetch('api/news_admin.php', { method: 'POST', body: fd });
                const data = await res.json();
                fb.textContent = data.message;
                fb.classList.add(data.ok ? 'ok' : 'err');
                if (data.ok) {
                    setTimeout(() => window.location.reload(), 700);
                }
            });
        }

        // Cargar noticia en el formulario para editar
        document.querySelectorAll('.btn-edit-news').forEach(btn => {
            btn.addEventListener('click', () => {
                idInput.value = btn.dataset.id;
                titleInput.value = btn.dataset.title;
                catSelect.value = btn.dataset.category;
                authorInput.value = btn.dataset.author;
                contentInput.value = btn.dataset.content;

                modeKicker.textContent = 'EDITANDO NOTICIA #' + btn.dataset.id;
                modeTitle.textContent = 'MODIFICAR NOTICIA';
                saveBtn.innerHTML = 'GUARDAR CAMBIOS &rarr;';
                cancelBtn.style.display = 'block';
                newsForm.scrollIntoView({ behavior: 'smooth', block: 'center' });
            });
        });

        if (cancelBtn) {
            cancelBtn.addEventListener('click', () => {
                idInput.value = '0';
                newsForm.reset();
                modeKicker.textContent = 'NUEVA PUBLICACIÓN';
                modeTitle.textContent = 'PUBLICAR NOTICIA';
                saveBtn.innerHTML = 'PUBLICAR NOTICIA &rarr;';
                cancelBtn.style.display = 'none';
            });
        }

        // Eliminar noticia
        document.querySelectorAll('.btn-delete-news').forEach(btn => {
            btn.addEventListener('click', async () => {
                if (!confirm('¿Seguro que deseas eliminar esta noticia de forma permanente?')) return;
                const fd = new FormData();
                fd.append('action', 'delete');
                fd.append('id', btn.dataset.id);

                const res = await fetch('api/news_admin.php', { method: 'POST', body: fd });
                const data = await res.json();
                if (data.ok) {
                    const row = document.getElementById('news-row-' + btn.dataset.id);
                    if (row) row.remove();
                } else {
                    alert(data.message || 'No se pudo eliminar.');
                }
            });
        });
    });
    </script>
</body>
</html>
