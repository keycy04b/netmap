<?php require_once __DIR__ . '/includes/require_red_module.php'; ?>
<!doctype html>
<html lang="es">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>NetMap · Sugerencias de imágenes</title>
    <link rel="stylesheet" href="assets/css/netmap_global.css?v=<?= filemtime(__DIR__ . '/assets/css/netmap_global.css') ?>">
    <style>
        body { margin:0; padding:16px; font:14px/1.45 system-ui,-apple-system,"Segoe UI",sans-serif; }
        main { max-width:1100px; margin:auto; }
        .suggestion-grid { display:grid; grid-template-columns:repeat(auto-fill,minmax(170px,1fr)); gap:12px; }
        .suggestion-card { display:grid; gap:8px; padding:12px; border:1px solid #dce3ec; border-radius:12px; background:#fff; color:#172033; text-align:left; }
        .suggestion-card img { width:100%; height:130px; object-fit:contain; }
        .suggestion-card span { font-size:.8rem; font-weight:700; }
        .suggestion-card small { color:#64748b; }
        .empty { color:#64748b; }
        html.netmap-dark .suggestion-card { background:#18263a; color:#edf3fb; border-color:#40516a; }
        html.netmap-dark .suggestion-card small { color:#b6c4d6; }
    </style>
</head>
<body class="<?= $netmapModuleKey === 'fibra' ? 'fiber-module' : '' ?>">
<main>
    <p id="suggestionMessage" class="empty" role="status" aria-live="polite">Cargando imágenes sugeridas…</p>
    <div id="suggestionGrid" class="suggestion-grid"></div>
</main>
<script>
(() => {
    const typeId = new URLSearchParams(location.search).get('tipo') || '';
    const moduleKey = new URLSearchParams(location.search).get('modulo') === 'fibra' ? 'fibra' : 'red';
    const moduleUrl = path => {
        const url = new URL(path, location.href);
        if (moduleKey === 'fibra') url.searchParams.set('modulo', 'fibra');
        return url.pathname + url.search + url.hash;
    };
    const message = document.getElementById('suggestionMessage');
    const grid = document.getElementById('suggestionGrid');
    const esc = value => String(value ?? '').replace(/[&<>"']/g, char => ({
        '&':'&amp;','<':'&lt;','>':'&gt;','"':'&quot;',"'":'&#39;'
    }[char]));
    fetch(moduleUrl('api/gestionar_imagenes_sugeridas.php' + (typeId ? '?tipo=' + encodeURIComponent(typeId) : '')), {
        headers: {Accept:'application/json'}
    }).then(async response => {
        const data = await response.json();
        if (!response.ok || data.estado !== 'ok') throw new Error(data.mensaje || 'No se pudieron cargar las sugerencias.');
        grid.innerHTML = (data.imagenes || []).map(image =>
            `<button type="button" class="suggestion-card" data-image="${esc(image.ruta_imagen)}">
                <img src="${esc(image.ruta_imagen)}" alt="">
                <span>${esc(image.nombre_imagen)}</span>
                <small>${esc(image.nombre_tipo)}</small>
            </button>`
        ).join('');
        message.textContent = grid.childElementCount ? 'Elige una imagen para aplicarla al equipo.' : 'Todavía no hay imágenes personalizadas para este tipo de equipo.';
    }).catch(error => { message.textContent = error.message; });
    grid.addEventListener('click', event => {
        const card = event.target.closest('[data-image]');
        if (!card) return;
        if (window.parent === window) {
            message.textContent = 'Abre esta página desde el formulario de registro para seleccionar una imagen.';
            return;
        }
        window.parent.postMessage({type:'netmap:image-suggestion-selected',icon:card.dataset.image},window.location.origin);
    });
})();
</script>
</body>
</html>
