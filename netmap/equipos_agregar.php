<?php
// NetMap: registro de equipos, iconos, grupos de puertos y enlaces.
require_once __DIR__ . '/includes/require_red_module.php';
$modoInsertado = isset($_GET['embed']) && $_GET['embed'] === '1';
$moduleQuery = $netmapModuleKey === 'fibra' ? '?modulo=fibra' : '';
?>
<!doctype html>
<html lang="es">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>NetMap · Registrar equipos de <?= htmlspecialchars($netmapModuleKey === 'fibra' ? 'Fibra' : 'Red', ENT_QUOTES, 'UTF-8') ?></title>
    <link rel="stylesheet" href="assets/css/registro_visual.css">
    <link rel="stylesheet" href="assets/css/registro_visual_mejoras.css">
    <link rel="stylesheet" href="assets/css/registro_visual_ajustes_fase2.css">
    <link rel="stylesheet" href="assets/css/ajustes_sugerencias.css">
    <link rel="stylesheet" href="assets/css/ajustes_fase_siguiente.css">
    <link rel="stylesheet" href="assets/css/netmap_global.css?v=<?= filemtime(__DIR__ . '/assets/css/netmap_global.css') ?>">
    <script src="assets/js/netmap_global.js?v=<?= filemtime(__DIR__ . '/assets/js/netmap_global.js') ?>" defer></script>
    <script src="assets/js/link_speed_picker.js?v=<?= filemtime(__DIR__ . '/assets/js/link_speed_picker.js') ?>" defer></script>
    <script src="assets/js/registro_visual.js?v=<?= filemtime(__DIR__ . '/assets/js/registro_visual.js') ?>" defer></script>
    <style>
        .is-embedded .netmap-nav,
        .is-embedded .app-header,
        .is-embedded .floating-navigation { display: none !important; }
        .is-embedded .page { width: 100%; max-width: none; margin: 0; padding: 12px; }
        .is-embedded .page-heading { margin-bottom: 10px; }
        .is-embedded .page-heading h1 { font-size: 19px; }
        .is-embedded .page-heading p { font-size: 12px; }
        .is-embedded .selection-toolbar { margin: 10px 0; }
        .is-embedded .bottom { position: sticky; bottom: 0; z-index: 15; padding: 10px; margin: 10px -12px 0; background: rgba(8, 15, 29, .96); border-top: 1px solid #334155; }
    </style>
</head>
<body class="<?= trim(($netmapModuleKey === 'fibra' ? 'fiber-module ' : '') . ($modoInsertado ? 'is-embedded' : '')) ?>">
<header class="app-header">
    <strong>◈ NetMap</strong>
    <span>Registro de equipos</span>
    <a href="equipos_lista.php<?= $moduleQuery ?>">← Volver al listado</a>
</header>

<main class="page">
    <section class="page-heading">
        <div>
            <h1>Registrar equipos · <?= $netmapModuleKey === 'fibra' ? 'Fibra' : 'Red' ?></h1>
            <p>Completa los datos, elige el icono y configura los puertos.</p>
        </div>
    </section>

    <form id="form-lote" novalidate>
        <div id="contenedor-tarjetas" class="cards"></div>

        <div class="bottom">
            <button type="button" id="btn-add-card">＋ Añadir otro equipo</button>
            <span id="formStatus" aria-live="polite">Cargando catálogos…</span>
            <button type="submit" class="primary" id="btnSave">Guardar equipos y enlaces</button>
        </div>
    </form>

    <section id="existingPanel" class="existing-panel">
        <h2>Equipos existentes y enlaces</h2>
        <div class="searchrow">
            <input id="existingSearch" type="search" placeholder="Nombre, serial, IP, marca o modelo">
            <select id="existingSite">
                <option value="">Todas las sedes</option>
            </select>
            <select id="existingFloor">
                <option value="">Todos los pisos</option>
            </select>
            <select id="existingStateFilter" aria-label="Filtrar puertos por estado">
                <option value="all">Todos los estados</option>
                <option value="available">Disponible</option>
                <option value="occupied">Ocupado / enlazado</option>
                <option value="reserved">Reservado</option>
                <option value="damaged">Dañado</option>
            </select>
            <button type="button" id="searchExisting">Buscar</button>
        </div>
        <p class="muted">Selecciona uno o varios equipos. Puedes enlazar puertos de equipos nuevos con equipos existentes o conectar entre sí equipos que ya estaban registrados. También puedes guardar un equipo nuevo sin crear enlaces.</p>
        <div id="existingResults" aria-live="polite"></div>
        <div id="existingPorts" class="existing-ports"></div>
    </section>
</main>
<div class="floating-navigation" aria-label="Navegación rápida">
    <button type="button" id="scrollToEditor" title="Subir al editor" aria-label="Subir al editor">↑</button>
    <button type="button" id="scrollToPorts" title="Bajar a equipos existentes" aria-label="Bajar a equipos existentes">↓</button>
</div>
<nav class="floating-actions" id="floatingActions" aria-label="Acciones flotantes">
    <button type="button" id="floatToggleView">▦ Vista conjunta</button>
    <button type="button" id="floatLinkMode" data-action="link-mode">↔ Enlazar</button>
    <button type="button" id="floatStateMode" data-action="state-mode">● Cambiar estado</button>
    <button type="button" id="floatLinkSpeedMode" data-action="link-speed-mode" aria-pressed="false">⚡ Velocidad de enlaces</button>
    <button type="button" id="floatExistingPair">⇄ Enlazar existentes</button>
</nav>
<div class="suggestions-overlay" id="suggestionsOverlay" hidden>
    <section class="suggestions-dialog" role="dialog" aria-modal="true" aria-labelledby="suggestionsTitle">
        <header class="suggestions-dialog-head">
            <div><strong id="suggestionsTitle">Sugerencias de imágenes</strong><span>Selecciona una imagen para este equipo.</span></div>
            <button type="button" id="closeSuggestions" aria-label="Cerrar sugerencias">×</button>
        </header>
        <iframe id="suggestionsFrame" title="Sugerencias personalizadas de imágenes" src="about:blank"></iframe>
    </section>
</div>
<div id="toast" role="status" aria-live="polite"></div>
</body>
</html>
