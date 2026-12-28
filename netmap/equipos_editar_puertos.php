<?php
// NetMap - Editor de equipo y gestión individual de puertos.
require_once __DIR__ . '/api/conexion.php';
require_once __DIR__ . '/includes/require_red_module.php';
header('Content-Type: text/html; charset=utf-8');
$moduleQuery = $netmapModuleKey === 'fibra' ? '?modulo=fibra' : '';
$equipos = [];
$sql = "SELECT e.id_equipo, e.nombre_equipo, e.marca, e.modelo, e.serial, e.direccion_ip,
               e.observaciones, e.id_piso, e.id_tipo_equipo, e.icono,
               t.nombre_tipo, t.ruta_icono, p.numero_piso, p.id_sede, s.nombre_sede
        FROM equipos e
        LEFT JOIN tipos_equipo t ON t.id_tipo_equipo=e.id_tipo_equipo
        LEFT JOIN pisos p ON p.id_piso=e.id_piso
        LEFT JOIN sedes s ON s.id_sede=p.id_sede
        WHERE t.id_modulo = ?
        ORDER BY e.nombre_equipo";
if ($stmt = $conexion->prepare($sql)) { $stmt->bind_param('i', $netmapModuleId); $stmt->execute(); $r=$stmt->get_result(); while ($row = $r->fetch_assoc()) $equipos[] = $row; }
$tipos=[]; if ($stmt=$conexion->prepare("SELECT id_tipo_equipo,nombre_tipo,ruta_icono FROM tipos_equipo WHERE id_modulo=? ORDER BY nombre_tipo")) { $stmt->bind_param('i',$netmapModuleId); $stmt->execute(); $r=$stmt->get_result(); while($x=$r->fetch_assoc()) $tipos[]=$x; }
$sedes=[]; if ($r=$conexion->query("SELECT id_sede,nombre_sede FROM sedes ORDER BY nombre_sede")) while($x=$r->fetch_assoc()) $sedes[]=$x;
$pisos=[]; if ($r=$conexion->query("SELECT id_piso,id_sede,numero_piso FROM pisos ORDER BY id_sede,numero_piso")) while($x=$r->fetch_assoc()) $pisos[]=$x;
$conexion->close();
?>
<!doctype html>
<html lang="es">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width,initial-scale=1">
    <title>NetMap · Editar equipo · <?= htmlspecialchars($netmapModuleKey === 'fibra' ? 'Fibra' : 'Red', ENT_QUOTES, 'UTF-8') ?></title>
    <link rel="stylesheet" href="assets/css/registro_visual.css">
    <link rel="stylesheet" href="assets/css/registro_visual_mejoras.css">
    <link rel="stylesheet" href="assets/css/equipos_editar_puertos.css">
    <link rel="stylesheet" href="assets/css/netmap_global.css?v=<?= filemtime(__DIR__ . '/assets/css/netmap_global.css') ?>">
    <script src="assets/js/netmap_global.js?v=<?= filemtime(__DIR__ . '/assets/js/netmap_global.js') ?>" defer></script>
    <script src="assets/js/link_speed_picker.js?v=<?= filemtime(__DIR__ . '/assets/js/link_speed_picker.js') ?>" defer></script>
</head>
<body class="<?= $netmapModuleKey === 'fibra' ? 'fiber-module' : '' ?>">
<header class="app-header">
    <strong>◈ NetMap</strong>
    <span>Edición de equipo y puertos</span>
    <a href="equipos_lista.php<?= $moduleQuery ?>">← Volver al listado</a>
</header>
<main class="page">
    <section class="page-heading">
        <div>
            <h1 id="pageTitle">Editar equipo</h1>
            <p>Modifica sus datos y cambia el estado de cada puerto desde el listado.</p>
        </div>
    </section>

    <details class="existing-link-menu" id="existingLinkMenu">
        <summary>↔ Enlazar equipos existentes</summary>
        <section class="panel existing-link-panel" id="existingLinkPanel">
            <h2>Enlazar con equipos existentes</h2>
            <p class="muted">Selecciona un puerto disponible de este equipo y después un puerto disponible del equipo destino.</p>
            <div class="search-picker">
                <input id="targetEquipmentSearch" type="search" autocomplete="off" placeholder="Buscar equipos por nombre, serial, IP, marca o modelo" aria-controls="targetEquipmentResults" disabled>
                <div id="targetEquipmentResults" class="search-results" role="listbox" aria-label="Equipos existentes para enlazar"></div>
            </div>
            <details class="picker-filter-disclosure">
                <summary>Filtros por sede, piso y tipo</summary>
                <div class="picker-filters">
                    <select id="targetSiteFilter" aria-label="Filtrar equipos destino por sede" disabled><option value="">Todas las sedes</option></select>
                    <select id="targetFloorFilter" aria-label="Filtrar equipos destino por piso" disabled><option value="">Todos los pisos</option></select>
                    <select id="targetTypeFilter" aria-label="Filtrar equipos destino por tipo" disabled><option value="">Todos los tipos</option></select>
                </div>
            </details>
            <div id="targetEquipmentPorts"></div>
            <p id="linkMessage" class="message" role="status" aria-live="polite">Selecciona primero el equipo que vas a editar.</p>
        </section>
    </details>

    <section class="panel equipment-picker">
        <h2>Equipo que deseas editar</h2>
        <div class="search-picker">
            <input id="equipmentSearch" type="search" autocomplete="off" placeholder="Nombre, serial, IP, marca o modelo" aria-controls="equipmentResults">
            <div id="equipmentResults" class="search-results" role="listbox" aria-label="Equipos para editar"></div>
        </div>
        <details class="picker-filter-disclosure">
            <summary>Filtros opcionales</summary>
            <div class="picker-filters">
                <select id="equipmentSiteFilter" aria-label="Filtrar por sede"><option value="">Todas las sedes</option></select>
                <select id="equipmentFloorFilter" aria-label="Filtrar por piso"><option value="">Todos los pisos</option></select>
                <select id="equipmentTypeFilter" aria-label="Filtrar por tipo"><option value="">Todos los tipos</option></select>
            </div>
        </details>
        <p id="selectedEquipment" class="muted" aria-live="polite">Selecciona un equipo para editar sus datos y puertos.</p>
    </section>

    <div id="editor" hidden>
        <form id="formEquipo" class="device-card">
            <div class="cardhead"><span id="cardTitle">Datos del equipo</span></div>
            <input type="hidden" name="id_equipo">
            <div class="cardbody">
                <div class="fields">
                    <div class="field"><label for="sede">Sede *</label><select id="sede" required></select></div>
                    <div class="field"><label for="piso">Piso *</label><select name="id_piso" id="piso" required></select></div>
                    <div class="field"><label for="editType">Tipo de equipo *</label><select name="id_tipo_equipo" id="editType" required></select></div>
                    <div class="field"><label>Nombre del equipo *</label><input name="nombre_equipo" required maxlength="150"></div>
                    <div class="field"><label>Marca *</label><input name="marca" required maxlength="100"></div>
                    <div class="field"><label>Modelo *</label><input name="modelo" required maxlength="100"></div>
                    <div class="field"><label>Serial *</label><input name="serial" required maxlength="120"></div>
                    <div class="field"><label>Dirección IP *</label><input name="direccion_ip" required maxlength="45" placeholder="IPv4 o IPv6"></div>
                    <div class="identity-summary">
                        <strong>Ubicación:</strong> <span id="identityLocation">Sede · Piso</span>
                        <span>·</span><strong>Equipo:</strong> <span id="identityName">Equipo</span>
                        <span>·</span><strong>Alcance/medio:</strong> <span id="identityMedia">—</span>
                    </div>
                    <div class="icon-editor">
                        <div class="icon-preview">
                            <img id="deviceIcon" alt="Icono del equipo">
                            <span id="devicePlaceholder" class="icon-placeholder" aria-hidden="true">◈</span>
                        </div>
                        <div class="icon-tools">
                            <strong>Icono del equipo</strong>
                            <div class="icon-actions">
                                <button type="button" id="useDefaultImage">Predeterminado</button>
                                <button type="button" id="chooseEditImage">Subir archivo</button>
                                <button type="button" id="toggleEditSuggestions">Sugerencias</button>
                                <input type="file" id="editIconFile" accept="image/png,image/jpeg,image/webp,image/gif" hidden>
                            </div>
                            <div class="icon-url-row">
                                <input type="url" id="editImageUrl" maxlength="255" placeholder="Pega una URL web o una ruta local (assets/icons/...)" aria-label="URL o ruta del icono">
                                <button type="button" id="applyEditImageUrl">Usar URL</button>
                            </div>
                            <div id="editImageDrop" class="icon-drop" tabindex="0" role="group" aria-label="Arrastra o pega una imagen">Arrastra y suelta una imagen aquí, o cópiala y pégala en esta zona.</div>
                            <div id="editImageSuggestions" class="icon-suggestions" hidden></div>
                            <p id="editImageMessage" class="message" role="status" aria-live="polite"></p>
                        </div>
                        <input type="hidden" name="icono" id="iconoPath">
                    </div>
                    <div class="field w4"><label>Observaciones<textarea name="observaciones" rows="2" maxlength="2000" placeholder="Notas del equipo"></textarea></label></div>
                </div>
                <section class="preview">
                    <div class="previewhead">
                        <span>Vista previa del equipo</span>
                        <span id="identityMediaShort" class="identity-short">Puertos</span>
                        <span id="portCount" class="total">0 puertos</span>
                    </div>
                    <div class="rack"><div id="miniPorts" class="groups"></div></div>
                    <div class="legend">
                        <span><i style="background:#22c55e"></i>Disponible</span>
                        <span><i style="background:#2563eb"></i>Ocupado / enlazado</span>
                        <span><i style="background:#f59e0b"></i>Reservado</span>
                        <span><i style="background:#dc2626"></i>Dañado</span>
                    </div>
                    <div class="group-settings port-groups-editor">
                        <div class="group-settings-head">
                            <strong>Configuración de grupos de puertos</strong>
                            <button type="button" id="addPortGroup">＋ Añadir grupo</button>
                        </div>
                        <div id="portGroupsEditor"></div>
                    </div>
                </section>
            </div>
            <div class="bottom">
                <button type="submit" class="primary">Guardar datos y puertos</button>
                <span id="saveMessage" class="message" role="status" aria-live="polite"></span>
            </div>
        </form>

        <section class="panel ports-panel" id="portsAnchor">
            <h2>Puertos del equipo</h2>
            <div class="ports-filters">
                <input id="portsSearch" type="search" placeholder="Buscar puerto, estado, destino, tipo o medio" aria-label="Buscar en los puertos">
                <select id="portsStateFilter" aria-label="Filtrar por estado">
                    <option value="">Todos los estados</option>
                    <option value="available">Disponible</option>
                    <option value="linked">Enlazado</option>
                    <option value="occupied">Ocupado sin enlace</option>
                    <option value="reserved">Reservado</option>
                    <option value="damaged">Dañado</option>
                </select>
                <select id="portsMediumFilter" aria-label="Filtrar por medio">
                    <option value="">Todos los medios</option><option value="UTP">Ethernet / UTP</option><option value="FIBRA">Fibra óptica</option>
                </select>
                <select id="portsReachFilter" aria-label="Filtrar por alcance">
                    <option value="">Todos los alcances</option><option value="LAN">LAN</option><option value="WAN">WAN</option>
                </select>
            </div>
            <div class="table-wrap">
                <table>
                    <thead><tr><th>Puerto</th><th>Tipo</th><th>Alcance</th><th>Medio físico</th><th>Estado</th><th>Equipo destino</th><th>Puerto destino</th><th>Velocidad del enlace</th><th>Creación</th><th>Actualización</th><th>Acciones</th></tr></thead>
                    <tbody id="portsBody"><tr><td colspan="11">Selecciona un equipo.</td></tr></tbody>
                </table>
            </div>
        </section>

    </div>
</main>
<div class="floating-navigation" id="editFloatingNavigation" hidden>
    <button type="button" id="editScrollTop">↑ Equipo</button>
    <button type="button" id="editScrollPorts">↓ Puertos</button>
    <button type="button" id="editScrollState">◉ Cambiar estado</button>
    <button type="button" id="editScrollLinks">↔ Enlaces</button>
</div>
<script>window.NETMAP_MODULE_KEY=<?= json_encode($netmapModuleKey) ?>;window.NETMAP_EDIT_DATA={equipoInicial:<?= isset($_GET['id']) ? (int)$_GET['id'] : 0 ?>,equipos:<?= json_encode($equipos,JSON_UNESCAPED_UNICODE|JSON_HEX_TAG|JSON_HEX_APOS|JSON_HEX_QUOT|JSON_HEX_AMP) ?>,tipos:<?= json_encode($tipos,JSON_UNESCAPED_UNICODE|JSON_HEX_TAG|JSON_HEX_APOS|JSON_HEX_QUOT|JSON_HEX_AMP) ?>,sedes:<?= json_encode($sedes,JSON_UNESCAPED_UNICODE|JSON_HEX_TAG|JSON_HEX_APOS|JSON_HEX_QUOT|JSON_HEX_AMP) ?>,pisos:<?= json_encode($pisos,JSON_UNESCAPED_UNICODE|JSON_HEX_TAG|JSON_HEX_APOS|JSON_HEX_QUOT|JSON_HEX_AMP) ?>};</script>
<script src="assets/js/equipos_editar_puertos.js?v=<?= filemtime(__DIR__ . '/assets/js/equipos_editar_puertos.js') ?>" defer></script>
</body>
</html>
