<?php
require_once __DIR__ . '/api/conexion.php';
$conexion->close();
?>
<!doctype html>
<html lang="es">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>NetMap · Auditoría</title>
    <link rel="stylesheet" href="assets/css/netmap_global.css">
    <style>
        body { margin:0; font-family:Inter,system-ui,sans-serif; }
        main { width:min(1440px,94%); margin:28px auto 60px; }
        .heading { display:flex; justify-content:space-between; align-items:end; gap:16px; flex-wrap:wrap; margin-bottom:20px; }
        .heading h1 { margin:0 0 6px; font-size:1.7rem; }
        .muted { margin:0; color:var(--netmap-muted); }
        .panel { padding:18px; border:1px solid var(--netmap-border); border-radius:14px; background:var(--netmap-surface); }
        .filters { display:grid; grid-template-columns:minmax(220px,2fr) repeat(4,minmax(130px,1fr)); gap:9px; margin-bottom:14px; }
        .filters input,.filters select { min-width:0; width:100%; box-sizing:border-box; padding:10px 11px; border:1px solid var(--netmap-border); border-radius:9px; background:var(--netmap-bg); color:var(--netmap-text); font:inherit; }
        .summary { margin:0 0 12px; color:var(--netmap-muted); font-size:.84rem; }
        .table-wrap { overflow-x:auto; }
        table { width:100%; border-collapse:collapse; min-width:850px; }
        th,td { padding:11px 10px; border-bottom:1px solid var(--netmap-border); text-align:left; vertical-align:top; font-size:.86rem; }
        th { color:var(--netmap-muted); font-weight:650; white-space:nowrap; }
        td.detail { min-width:300px; white-space:normal; }
        .pill { display:inline-block; padding:4px 7px; border-radius:6px; background:var(--netmap-bg); border:1px solid var(--netmap-border); font-size:.74rem; white-space:nowrap; }
        .empty { display:none; padding:25px; color:var(--netmap-muted); text-align:center; }
        .empty.visible { display:block; }
        @media(max-width:900px){ .filters { grid-template-columns:repeat(2,minmax(0,1fr)); } .filters input { grid-column:1/-1; } }
        @media(max-width:520px){ .filters { grid-template-columns:1fr; } .filters input { grid-column:auto; } }
    </style>
</head>
<body>
<header class="app-header"><strong>◈ NetMap</strong><span>Historial de auditoría</span><a href="index.php">← Volver al panel</a></header>
<main>
    <div class="heading">
        <div><h1>Auditoría del sistema</h1><p class="muted">Consulta quién realizó cada cambio, cuándo ocurrió y qué registro fue afectado.</p></div>
        <button type="button" id="reloadAudit">Actualizar</button>
    </div>
    <section class="panel">
        <div class="filters" aria-label="Filtros de auditoría">
            <input type="search" id="auditSearch" placeholder="Buscar usuario, descripción o ID">
            <select id="auditAction"><option value="">Todas las acciones</option><option value="INSERCION">Inserciones</option><option value="MODIFICACION">Modificaciones</option><option value="ELIMINACION">Eliminaciones</option></select>
            <select id="auditEntity"><option value="">Todas las entidades</option><option>EQUIPO</option><option>PUERTO</option><option>ENLACE</option><option>SEDE</option><option>PISO</option><option>USUARIO</option><option>ROL</option></select>
            <input type="date" id="auditFrom" aria-label="Desde">
            <input type="date" id="auditTo" aria-label="Hasta">
        </div>
        <p class="summary" id="auditSummary" role="status" aria-live="polite">Cargando registros…</p>
        <div class="table-wrap">
            <table>
                <thead><tr><th>Fecha y hora</th><th>Usuario</th><th>Acción</th><th>Entidad</th><th>ID afectado</th><th>Detalle del cambio</th></tr></thead>
                <tbody id="auditBody"><tr><td colspan="6">Cargando…</td></tr></tbody>
            </table>
        </div>
        <div class="empty" id="auditEmpty">No hay registros que coincidan con los filtros.</div>
    </section>
</main>
<script>
(() => {
    const $ = selector => document.querySelector(selector);
    let records = [];
    const escapeHtml = value => String(value ?? '').replace(/[&<>"']/g, char => ({'&':'&amp;','<':'&lt;','>':'&gt;','"':'&quot;',"'":'&#39;'}[char]));
    const normalize = value => String(value ?? '').toLocaleLowerCase('es').normalize('NFD').replace(/[\u0300-\u036f]/g, '');
    function render() {
        const query = normalize($('#auditSearch').value);
        const action = $('#auditAction').value;
        const entity = $('#auditEntity').value;
        const from = $('#auditFrom').value;
        const to = $('#auditTo').value;
        const visible = records.filter(item => {
            const haystack = normalize([item.usuario,item.descripcion_cambio,item.id_registro_afectado,item.entidad_afectada].join(' '));
            const date = String(item.fecha_hora || '').slice(0,10);
            return (!query || haystack.includes(query)) &&
                (!action || item.tipo_accion === action) &&
                (!entity || item.entidad_afectada === entity) &&
                (!from || date >= from) && (!to || date <= to);
        });
        $('#auditBody').innerHTML = visible.length ? visible.map(item => `
            <tr>
                <td>${escapeHtml(item.fecha_hora || '—')}</td>
                <td>${escapeHtml(item.usuario || 'Sistema')}</td>
                <td><span class="pill">${escapeHtml(item.tipo_accion)}</span></td>
                <td>${escapeHtml(item.entidad_afectada)}</td>
                <td>${escapeHtml(item.id_registro_afectado)}</td>
                <td class="detail">${escapeHtml(item.descripcion_cambio)}</td>
            </tr>`).join('') : '<tr><td colspan="6">Sin resultados.</td></tr>';
        $('#auditEmpty').classList.toggle('visible', visible.length === 0);
        $('#auditSummary').textContent = 'Mostrando ' + visible.length + ' de ' + records.length + ' eventos (máximo 500 recientes).';
    }
    async function load() {
        $('#auditSummary').textContent = 'Cargando registros…';
        try {
            const response = await fetch('api/obtener_auditoria.php', {headers:{Accept:'application/json'}});
            const data = await response.json();
            if (!response.ok || data.estado !== 'ok') throw new Error(data.mensaje || 'No se pudo cargar la auditoría.');
            records = data.registros || [];
            render();
        } catch (error) {
            $('#auditBody').innerHTML = '<tr><td colspan="6">' + escapeHtml(error.message) + '</td></tr>';
            $('#auditSummary').textContent = 'No se pudo cargar el historial.';
        }
    }
    ['auditSearch','auditAction','auditEntity','auditFrom','auditTo'].forEach(id => {
        const control = $('#' + id);
        control.addEventListener(id === 'auditSearch' ? 'input' : 'change', render);
    });
    $('#reloadAudit').addEventListener('click', load);
    load();
})();
</script>
<script src="assets/js/netmap_global.js" defer></script>
</body>
</html>
