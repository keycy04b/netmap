(() => {
    'use strict';

    const $ = (selector, root = document) => root.querySelector(selector);
    const moduleUrl = path => window.netmapModuleUrl ? window.netmapModuleUrl(path) : path;
    const isFiberModule = window.netmapModuleKey === 'fibra';
    const esc = value => String(value ?? '').replace(/[&<>"']/g, char => ({
        '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;'
    }[char]));
    let types = [];
    let selectedImage = null;
    let selectedImageUrl = '';
    let previewUrl = '';
    let imageSuggestionsAvailable = false;
    if (isFiberModule) {
        document.body.classList.add('fiber-module');
        const presetForm = $('#presetForm');
        const medium = presetForm.elements.medio;
        const quantity = presetForm.elements.cantidad;
        const sections = presetForm.elements.secciones;
        medium.value = 'FIBRA';
        medium.disabled = true;
        quantity.min = '12';
        quantity.max = '504';
        quantity.step = '12';
        quantity.value = '24';
        sections.disabled = true;
        sections.value = '2';
        quantity.addEventListener('input', () => {
            const count = Number(quantity.value);
            sections.value = Number.isInteger(count) && count >= 12 && count <= 504 && count % 12 === 0
                ? String(count / 12)
                : '';
        });
        const backLink = document.querySelector('header a[href="equipos_agregar.php"]');
        if (backLink) backLink.href = moduleUrl('equipos_agregar.php');
    }

    async function request(url, options = {}) {
        const response = await fetch(moduleUrl(url), options);
        const body = await response.text();
        let data;
        try { data = JSON.parse(body); }
        catch { throw new Error(`El servidor devolvió una respuesta inválida (HTTP ${response.status}).`); }
        if (!response.ok || data.estado === 'error') throw new Error(data.mensaje || 'La operación no se pudo completar.');
        return data;
    }

    function defaultTypeIcon(name) {
        const type = String(name || '').toLowerCase();
        if (/comput|laptop|pc/.test(type)) return 'assets/icons/computer.svg';
        if (/router|enrutador/.test(type)) return 'assets/icons/router.svg';
        if (/servidor|server/.test(type)) return 'assets/icons/server.svg';
        if (/tel[eé]fono/.test(type)) return 'assets/icons/phone.svg';
        if (/switch|swiche|conmutador/.test(type)) return 'assets/icons/switch.svg';
        return 'assets/icons/network.svg';
    }

    function setImageAvailability(available) {
        imageSuggestionsAvailable = available;
        $('#chooseImage').disabled = !available;
        $('#imageFile').disabled = !available;
        $('#imageForm select[name="id_tipo_equipo"]').disabled = !available;
        $('#imageForm input[name="nombre_imagen"]').disabled = !available;
        $('#imageUrl').disabled = !available;
        $('#applyImageUrl').disabled = !available;
        $('#saveImage').disabled = !available || (!selectedImage && !selectedImageUrl);
        $('#imageDrop').classList.toggle('is-disabled', !available);
        $('#imageDrop').setAttribute('aria-disabled', String(!available));
    }

    function updateTypeOptions() {
        ['#presetForm select[name="id_tipo_equipo"]', '#imageForm select[name="id_tipo_equipo"]'].forEach(selector => {
            const select = $(selector);
            if (!select) return;
            const previous = select.value;
            select.innerHTML = '<option value="">Selecciona un tipo</option>' +
                types.map(type => `<option value="${esc(type.id_tipo_equipo)}">${esc(type.nombre_tipo)}</option>`).join('');
            if (types.some(type => String(type.id_tipo_equipo) === previous)) select.value = previous;
        });
    }

    async function loadTypes() {
        const data = await request('api/gestionar_tipos_equipo.php', {headers:{Accept:'application/json'}});
        if (!Array.isArray(data.tipos)) throw new Error('La respuesta de tipos no es válida.');
        types = data.tipos;
        updateTypeOptions();
        $('#typeRows').innerHTML = types.length ? types.map(type => `
            <article class="setting-card type-card">
                <img src="${esc(type.ruta_icono || defaultTypeIcon(type.nombre_tipo))}" data-fallback="${defaultTypeIcon(type.nombre_tipo)}" alt="">
                <div class="type-card-copy"><h3>${esc(type.nombre_tipo)}</h3><p>${esc(type.ruta_icono || 'Sin icono predeterminado')}</p></div>
                <div class="setting-card-actions">
                    <button type="button" data-edit-type="${type.id_tipo_equipo}" data-name="${esc(type.nombre_tipo)}" data-icon="${esc(type.ruta_icono || '')}">Editar</button>
                    <button type="button" class="delete" data-delete-type="${type.id_tipo_equipo}">Eliminar</button>
                </div>
            </article>`).join('') : '<p class="muted">No hay tipos de equipo registrados.</p>';
        $('#typeRows').querySelectorAll('img').forEach(image => image.addEventListener('error', () => {
            image.onerror = null;
            image.src = image.dataset.fallback;
        }));
        try { await loadImages(); }
        catch (error) {
            setImageAvailability(false);
            $('#imageRows').innerHTML = '<p class="muted">No hay imágenes disponibles hasta cargar la lista.</p>';
            $('#imageMessage').textContent = error.message;
        }
    }

    async function loadPresets() {
        const data = await request('api/gestionar_presets_puertos.php', {headers:{Accept:'application/json'}});
        if (!Array.isArray(data.presets)) throw new Error('La respuesta de presets no es válida.');
        $('#presetRows').innerHTML = data.presets.length ? data.presets.map(preset => `
            <article class="setting-card preset-card">
                <h3>${esc(preset.nombre_tipo)}</h3>
                <div class="preset-meta">
                    <span>${esc(preset.alcance)}</span><span>${esc(preset.medio)}</span>
                    <span>${Number(preset.cantidad)} puertos</span><span>${Number(preset.secciones)} ${Number(preset.secciones) === 1 ? 'grupo' : 'grupos'}</span>
                </div>
                <div class="setting-card-actions"><button type="button" class="delete" data-delete-preset="${preset.id_sugerencia}">Eliminar</button></div>
            </article>`).join('') : '<p class="muted">No hay presets configurados.</p>';
    }

    async function loadImages() {
        const data = await request('api/gestionar_imagenes_sugeridas.php', {headers:{Accept:'application/json'}});
        if (!Array.isArray(data.imagenes)) throw new Error('La respuesta de imágenes sugeridas no es válida.');
        setImageAvailability(true);
        const groups = new Map(types.map(type => [String(type.id_tipo_equipo), {name:type.nombre_tipo, images:[]}]));
        data.imagenes.forEach(image => {
            const key = String(image.id_tipo_equipo);
            if (!groups.has(key)) groups.set(key, {name:image.nombre_tipo, images:[]});
            groups.get(key).images.push(image);
        });
        $('#imageRows').innerHTML = groups.size ? [...groups.entries()].map(([id, group]) => `
            <section class="image-type-group">
                <h3>${esc(group.name)}</h3>
                <div class="image-type-grid">${group.images.length ? group.images.map(image => `
                    <article class="setting-card image-card">
                        <img src="${esc(image.ruta_imagen)}" alt="">
                        <strong>${esc(image.nombre_imagen)}</strong>
                        <button type="button" class="delete" data-delete-image="${image.id_imagen}">Eliminar</button>
                    </article>`).join('') : '<p class="muted">Aún no hay imágenes personalizadas para este tipo.</p>'}</div>
            </section>`).join('') : '<p class="muted">Agrega primero un tipo de equipo.</p>';
    }

    $('#typeForm').addEventListener('submit', async event => {
        event.preventDefault();
        const data = Object.fromEntries(new FormData(event.currentTarget));
        try {
            const result = await request('api/gestionar_tipos_equipo.php', {
                method:'POST', headers:{'Content-Type':'application/json','Accept':'application/json'}, body:JSON.stringify(data)
            });
            $('#typeMessage').textContent = result.mensaje;
            event.currentTarget.reset();
            await loadTypes();
        } catch (error) { $('#typeMessage').textContent = error.message; }
    });

    $('#typeRows').addEventListener('click', async event => {
        const edit = event.target.closest('[data-edit-type]');
        if (edit) {
            const name = prompt('Nombre del tipo:', edit.dataset.name);
            if (name === null) return;
            const icon = prompt('Ruta del icono predeterminado:', edit.dataset.icon);
            if (icon === null) return;
            try {
                const result = await request('api/gestionar_tipos_equipo.php', {
                    method:'POST', headers:{'Content-Type':'application/json','Accept':'application/json'},
                    body:JSON.stringify({id_tipo_equipo:Number(edit.dataset.editType),nombre_tipo:name,ruta_icono:icon})
                });
                $('#typeMessage').textContent = result.mensaje;
                await loadTypes();
            } catch (error) { $('#typeMessage').textContent = error.message; }
            return;
        }
        const remove = event.target.closest('[data-delete-type]');
        if (!remove || !confirm('¿Eliminar este tipo? Solo es posible si no tiene equipos asociados.')) return;
        try {
            const result = await request('api/gestionar_tipos_equipo.php', {
                method:'DELETE', headers:{'Content-Type':'application/json','Accept':'application/json'},
                body:JSON.stringify({id_tipo_equipo:Number(remove.dataset.deleteType)})
            });
            $('#typeMessage').textContent = result.mensaje;
            await loadTypes();
        } catch (error) { $('#typeMessage').textContent = error.message; }
    });

    $('#presetForm').addEventListener('submit', async event => {
        event.preventDefault();
        const data = Object.fromEntries(new FormData(event.currentTarget));
        if (isFiberModule) {
            data.medio = 'FIBRA';
            const quantity = Number(data.cantidad);
            if (!Number.isInteger(quantity) || quantity < 12 || quantity > 504 || quantity % 12 !== 0) {
                $('#presetMessage').textContent = 'En Fibra la cantidad debe ser múltiplo de 12 (máximo 504).';
                return;
            }
            data.secciones = String(quantity / 12);
        }
        try {
            const result = await request('api/gestionar_presets_puertos.php', {
                method:'POST', headers:{'Content-Type':'application/json','Accept':'application/json'}, body:JSON.stringify(data)
            });
            $('#presetMessage').textContent = result.mensaje;
            await loadPresets();
        } catch (error) { $('#presetMessage').textContent = error.message; }
    });

    $('#presetRows').addEventListener('click', async event => {
        const button = event.target.closest('[data-delete-preset]');
        if (!button || !confirm('¿Eliminar este preset?')) return;
        try {
            const result = await request('api/gestionar_presets_puertos.php', {
                method:'DELETE', headers:{'Content-Type':'application/json','Accept':'application/json'},
                body:JSON.stringify({id_sugerencia:Number(button.dataset.deletePreset)})
            });
            $('#presetMessage').textContent = result.mensaje;
            await loadPresets();
        } catch (error) { $('#presetMessage').textContent = error.message; }
    });

    const fileInput = $('#imageFile');
    const drop = $('#imageDrop');
    function setImage(file) {
        if (!imageSuggestionsAvailable || !file) return;
        if (!/^image\/(png|jpeg|webp|gif)$/.test(file.type) || file.size > 3 * 1024 * 1024) {
            selectedImage = null;
            selectedImageUrl = '';
            fileInput.value = '';
            $('#imageUrl').value = '';
            $('#imagePreview').hidden = true;
            $('#saveImage').disabled = true;
            if (previewUrl) URL.revokeObjectURL(previewUrl);
            previewUrl = '';
            $('#imageMessage').textContent = 'Elige una imagen PNG, JPG, WEBP o GIF de máximo 3 MB.';
            return;
        }
        selectedImage = file;
        selectedImageUrl = '';
        $('#imageUrl').value = '';
        if (previewUrl) URL.revokeObjectURL(previewUrl);
        previewUrl = URL.createObjectURL(file);
        $('#imagePreview').src = previewUrl;
        $('#imagePreview').hidden = false;
        $('#saveImage').disabled = !imageSuggestionsAvailable;
        $('#imageMessage').textContent = file.name;
    }
    function setImageUrl() {
        const value = $('#imageUrl').value.trim();
        let parsed;
        try { parsed = new URL(value); }
        catch { parsed = null; }
        if (!parsed || !['http:', 'https:'].includes(parsed.protocol) || parsed.username || parsed.password || value.length > 255) {
            $('#imageMessage').textContent = 'Pega una URL http(s) válida de hasta 255 caracteres.';
            return;
        }
        selectedImage = null;
        selectedImageUrl = value;
        fileInput.value = '';
        if (previewUrl) URL.revokeObjectURL(previewUrl);
        previewUrl = '';
        $('#imagePreview').src = value;
        $('#imagePreview').hidden = false;
        $('#saveImage').disabled = !imageSuggestionsAvailable;
        $('#imageMessage').textContent = 'URL lista para guardar como sugerencia.';
    }
    $('#chooseImage').addEventListener('click', event => {
        event.stopPropagation();
        if (imageSuggestionsAvailable) fileInput.click();
    });
    drop.addEventListener('click', event => {
        if (!event.target.closest('button')) drop.focus();
    });
    fileInput.addEventListener('change', () => setImage(fileInput.files[0]));
    drop.addEventListener('dragover', event => { event.preventDefault(); drop.classList.add('is-over'); });
    drop.addEventListener('dragleave', () => drop.classList.remove('is-over'));
    drop.addEventListener('drop', event => {
        event.preventDefault();
        drop.classList.remove('is-over');
        setImage(event.dataTransfer.files[0]);
    });
    $('#applyImageUrl').addEventListener('click', setImageUrl);
    $('#imageUrl').addEventListener('keydown', event => {
        if (event.key === 'Enter') {
            event.preventDefault();
            setImageUrl();
        }
    });
    $('#imageUrl').addEventListener('paste', event => {
        if ([...(event.clipboardData?.items || [])].some(item => item.type.startsWith('image/'))) return;
        setTimeout(setImageUrl, 0);
    });
    document.addEventListener('paste', event => {
        const imageItem = [...(event.clipboardData?.items || [])].find(item => item.type.startsWith('image/'));
        if (!imageItem || !imageSuggestionsAvailable) return;
        event.preventDefault();
        setImage(imageItem.getAsFile());
    });
    $('#imageForm').addEventListener('submit', async event => {
        event.preventDefault();
        const form = event.currentTarget;
        const imageFile = selectedImage;
        const imageUrl = selectedImageUrl;
        if (!imageFile && !imageUrl) return;
        const typeId = form.elements.id_tipo_equipo.value;
        if (!typeId) { $('#imageMessage').textContent = 'Selecciona un tipo de equipo.'; return; }
        const name = form.elements.nombre_imagen.value.trim() ||
            (imageFile ? imageFile.name.replace(/\.[^.]+$/, '') : 'Imagen desde URL');
        const saveButton = $('#saveImage');
        saveButton.disabled = true;
        $('#imageMessage').textContent = 'Subiendo imagen…';
        try {
            let imagePath = imageUrl;
            if (imageFile) {
                const upload = new FormData();
                upload.append('icono', imageFile);
                const uploaded = await request('api/subir_icono.php', {method:'POST',body:upload});
                imagePath = uploaded.ruta;
            }
            const saved = await request('api/gestionar_imagenes_sugeridas.php', {
                method:'POST', headers:{'Content-Type':'application/json','Accept':'application/json'},
                body:JSON.stringify({id_tipo_equipo:Number(typeId),nombre_imagen:name,ruta_imagen:imagePath})
            });
            $('#imageMessage').textContent = saved.mensaje;
            form.elements.nombre_imagen.value = '';
            $('#imageUrl').value = '';
            fileInput.value = '';
            selectedImage = null;
            selectedImageUrl = '';
            $('#imagePreview').hidden = true;
            $('#saveImage').disabled = true;
            if (previewUrl) URL.revokeObjectURL(previewUrl);
            previewUrl = '';
            await loadImages();
        } catch (error) {
            $('#imageMessage').textContent = error.message;
            saveButton.disabled = !imageSuggestionsAvailable || (!selectedImage && !selectedImageUrl);
        }
    });
    $('#imageRows').addEventListener('click', async event => {
        const button = event.target.closest('[data-delete-image]');
        if (!button || !confirm('¿Quitar esta imagen de las sugerencias?')) return;
        try {
            const result = await request('api/gestionar_imagenes_sugeridas.php', {
                method:'DELETE', headers:{'Content-Type':'application/json','Accept':'application/json'},
                body:JSON.stringify({id_imagen:Number(button.dataset.deleteImage)})
            });
            $('#imageMessage').textContent = result.mensaje;
            await loadImages();
        } catch (error) { $('#imageMessage').textContent = error.message; }
    });

    loadTypes().catch(error => { $('#typeRows').innerHTML = `<p class="muted">${esc(error.message)}</p>`; });
    loadPresets().catch(error => { $('#presetRows').innerHTML = `<p class="muted">${esc(error.message)}</p>`; });
})();
