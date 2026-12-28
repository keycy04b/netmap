(() => {
    'use strict';

    const $ = (selector, root = document) => root.querySelector(selector);
    const moduleUrl = path => window.netmapModuleUrl ? window.netmapModuleUrl(path) : path;
    const state = {
        equipos: [],
        enlaces: [],
        zoom: 1,
        drag: null,
        saveTimer: null,
        inspectPinned: new Set(),
        linkGroups: new Map(),
        linkView: 'detailed',
        suppressClickNodeId: null,
        linkMode: false,
        linkSourceId: null
    };

    const stage = $('#mapStage');
    const viewport = $('#mapViewport');
    const nodesBox = $('#mapNodes');
    const linksSvg = $('#mapLinks');

    const escapeHtml = value => String(value ?? '').replace(/[&<>"']/g, char => ({
        '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;'
    }[char]));
    const floorDisplay = value => /^piso\b/i.test(String(value || '')) ? String(value) : 'Piso ' + (value || '—');
    const mediumKey = link => String(link.medio_origen || link.medio_destino || '').toUpperCase().includes('FIBRA') ? 'fiber' : 'ethernet';
    const mediumLabel = medium => medium === 'fiber' ? 'Fibra óptica' : 'Ethernet';
    const speedLabel = link => {
        const members = Array.isArray(link.members) ? link.members : [link];
        const speeds = [...new Set(members.map(item => Number(item.velocidad_mbps)).filter(value => [10,100,1000].includes(value)))];
        return speeds.length ? speeds.map(speed => speed + ' Mbps').join(' / ') : 'Velocidad sin registrar';
    };
    const pairKey = link => [Number(link.id_equipo_origen), Number(link.id_equipo_destino)].sort((a, b) => a - b).join(':');

    function parseInspectKey(key) {
        const separator = key.indexOf(':');
        return [key.slice(0, separator), key.slice(separator + 1)];
    }

    function findInspectElement(type, id) {
        const value = String(id);
        if (type === 'node') return nodesBox.querySelector('.topo-node[data-id="' + value + '"]');
        if (type === 'link') return linksSvg.querySelector('[data-link-id="' + value + '"]');
        return [...stage.querySelectorAll('[data-inspect-key]')].find(element => element.dataset.inspectKey === value) || null;
    }

    function status(message) {
        $('#topologyStatus').textContent = message;
    }

    function filteredEquipment() {
        const site = $('#filterSite').value;
        const floor = $('#filterFloor').value;
        return state.equipos.filter(item =>
            (!site || String(item.id_sede) === site) &&
            (!floor || String(item.id_piso) === floor)
        );
    }

    function filteredLinks(visibleIds) {
        return state.enlaces.filter(link =>
            visibleIds.has(Number(link.id_equipo_origen)) &&
            visibleIds.has(Number(link.id_equipo_destino))
        );
    }

    function groupLinksByPair(links) {
        const groups = new Map();
        links.forEach(link => {
            const medium = mediumKey(link);
            const key = 'pair:' + pairKey(link) + ':' + medium;
            if (!groups.has(key)) {
                groups.set(key, {
                    groupKey: key,
                    medium,
                    id_equipo_origen: Number(link.id_equipo_origen),
                    id_equipo_destino: Number(link.id_equipo_destino),
                    members: []
                });
            }
            groups.get(key).members.push(link);
        });
        state.linkGroups = groups;
        return [...groups.values()];
    }

    function groupLinksByEquipment(links) {
        const groups = new Map();
        links.forEach(link => {
            const medium = mediumKey(link);
            [Number(link.id_equipo_origen), Number(link.id_equipo_destino)].forEach(equipmentId => {
                const key = 'equipment:' + equipmentId + ':' + medium;
                if (!groups.has(key)) groups.set(key, {groupKey:key, equipmentId, medium, members:[]});
                groups.get(key).members.push(link);
            });
        });
        state.linkGroups = groups;
        return groups;
    }

    function prepareLinkView(links) {
        if (state.linkView === 'pair') return groupLinksByPair(links);
        if (state.linkView === 'equipment') {
            groupLinksByEquipment(links);
            return [];
        }
        state.linkGroups.clear();
        return links;
    }

    async function loadTopology() {
        status('Consultando equipos y enlaces…');
        try {
            const response = await fetch(moduleUrl('api/obtener_topologia.php'), {
                headers: { Accept: 'application/json' },
                cache: 'no-store'
            });
            const data = await response.json();
            if (!response.ok || data.estado !== 'ok') {
                throw new Error(data.mensaje || 'No se pudo cargar la topología.');
            }
            state.equipos = Array.isArray(data.equipos) ? data.equipos : [];
            state.enlaces = Array.isArray(data.enlaces) ? data.enlaces : [];
            populateFilters();
            renderTopology();
            status('Inventario actualizado.');
        } catch (error) {
            status('Error: ' + error.message);
        }
    }

    function populateFilters() {
        const siteSelect = $('#filterSite');
        const floorSelect = $('#filterFloor');
        const oldSite = siteSelect.value;
        const oldFloor = floorSelect.value;
        const sites = new Map();
        const floors = new Map();

        state.equipos.forEach(item => {
            if (item.id_sede) sites.set(String(item.id_sede), item.nombre_sede || 'Sede');
            if (item.id_piso) floors.set(String(item.id_piso), {
                name: item.numero_piso || 'Piso',
                site: String(item.id_sede || '')
            });
        });

        siteSelect.innerHTML = '<option value="">Todas las sedes</option>' +
            [...sites.entries()].map(([id, name]) =>
                '<option value="' + escapeHtml(id) + '">' + escapeHtml(name) + '</option>'
            ).join('');
        if (sites.has(oldSite)) siteSelect.value = oldSite;

        const visibleFloors = [...floors.entries()].filter(([, floor]) =>
            !siteSelect.value || floor.site === siteSelect.value
        );
        floorSelect.innerHTML = '<option value="">Todos los pisos</option>' +
            visibleFloors.map(([id, floor]) =>
                '<option value="' + escapeHtml(id) + '">' + escapeHtml(floor.name) + '</option>'
            ).join('');
        if (visibleFloors.some(([id]) => id === oldFloor)) floorSelect.value = oldFloor;
    }

    function renderTopology() {
        const equipment = filteredEquipment();
        const ids = new Set(equipment.map(item => Number(item.id_equipo)));
        const links = filteredLinks(ids);
        const totalPorts = equipment.reduce((sum, item) => sum + Number(item.total_puertos || 0), 0);
        const linkedPorts = equipment.reduce((sum, item) => sum + Number(item.puertos_enlazados || 0), 0);

        $('#topologySummary').innerHTML =
            '<span><strong>' + equipment.length + '</strong> equipos visibles</span>' +
            '<span><strong>' + links.length + '</strong> enlaces</span>' +
            '<span><strong>' + totalPorts + '</strong> puertos registrados</span>' +
            '<span><strong>' + linkedPorts + '</strong> puertos enlazados</span>';

        $('#mapEmpty').hidden = equipment.length !== 0;
        const linksToDraw = prepareLinkView(links);
        const equipmentGroups = state.linkView === 'equipment' ? state.linkGroups : null;

        nodesBox.replaceChildren();
        viewport.querySelectorAll('.topology-inspector').forEach(panel => panel.remove());
        equipment.forEach(item => {
            const summaries = equipmentGroups
                ? [...equipmentGroups.values()].filter(group => group.equipmentId === Number(item.id_equipo))
                : [];
            nodesBox.appendChild(createNode(item, summaries));
        });
        sizeStage(equipment);
        drawLinks(linksToDraw);
        state.inspectPinned.forEach(key => {
            const [type, id] = parseInspectKey(key);
            const element = findInspectElement(type, id);
            if (element) {
                element.classList.add('inspect-pinned', 'inspect-active');
                showInspector(type, id, true);
            }
        });
        updateInspectButton();
    }

    function createNode(item, summaries = []) {
        const node = document.createElement('article');
        node.className = 'topo-node';
        node.dataset.id = item.id_equipo;
        node.style.left = Math.max(25, Number(item.posicion_x) || 0) + 'px';
        node.style.top = Math.max(25, Number(item.posicion_y) || 0) + 'px';

        const validIcon = value => {
            const icon = String(value || '');
            return /^(https?:\/\/|assets\/|\/|\.\/|\.\.\/)/i.test(icon) ? icon : '';
        };
        const iconCandidates = [...new Set([validIcon(item.icono_mostrar), validIcon(item.ruta_icono)].filter(Boolean))];
        const nodeInfo = [item.nombre_mostrar, item.nombre_tipo, item.direccion_ip || 'Sin IP',
            (item.nombre_sede || 'Sede sin asignar') + ' · ' + floorDisplay(item.numero_piso)].join(' · ');
        node.setAttribute('aria-label', nodeInfo);
        node.innerHTML =
            '<div class="topo-node-visual"><img src="' + escapeHtml(iconCandidates[0] || '') + '" alt=""></div>' +
            (summaries.length ? '<div class="topo-node-link-summaries">' + summaries.map(group =>
                '<button type="button" aria-label="' + escapeHtml(mediumLabel(group.medium) + ' · ' + group.members.length + ' enlaces') +
                '" title="' + escapeHtml(mediumLabel(group.medium) + ' · ' + group.members.length + ' enlaces') +
                '" class="topo-node-link-summary ' + group.medium + '" data-inspect-key="' +
                escapeHtml(group.groupKey) + '"><i></i></button>'
            ).join('') + '</div>' : '');
        const iconImage = $('.topo-node-visual img', node);
        let nextIcon = 1;
        iconImage.addEventListener('error', () => {
            if (nextIcon < iconCandidates.length) {
                iconImage.src = iconCandidates[nextIcon++];
            } else {
                iconImage.hidden = true;
            }
        });
        if (!iconCandidates.length) iconImage.hidden = true;

        node.addEventListener('pointerdown', beginDrag);
        node.addEventListener('mouseenter', event => setInspectHover('node', Number(item.id_equipo), true, event));
        node.addEventListener('mouseleave', () => setInspectHover('node', Number(item.id_equipo), false));
        node.addEventListener('click', event => {
            if (state.suppressClickNodeId === Number(item.id_equipo)) {
                state.suppressClickNodeId = null;
                event.stopPropagation();
                return;
            }
            if (state.linkMode) { event.stopPropagation(); chooseCanvasLinkNode(Number(item.id_equipo)); return; }
            toggleInspect('node', Number(item.id_equipo), node);
        });
        node.querySelectorAll('.topo-node-link-summary').forEach(button => {
            const key = button.dataset.inspectKey;
            button.addEventListener('pointerdown', event => event.stopPropagation());
            button.addEventListener('mouseenter', () => setInspectHover('group', key, true));
            button.addEventListener('mouseleave', () => setInspectHover('group', key, false));
            button.addEventListener('click', event => {
                event.stopPropagation();
                toggleInspect('group', key, button);
            });
        });
        node.addEventListener('dblclick', () => {
            window.location.href = moduleUrl('equipos_editar_puertos.php?id=' + encodeURIComponent(item.id_equipo));
        });
        node.title = nodeInfo + ' · Pasa el cursor para ver detalles · Clic para fijar · Doble clic para editar';
        return node;
    }

    function sizeStage(equipment) {
        const liveNodes = [...nodesBox.querySelectorAll('.topo-node')];
        const maxX = liveNodes.reduce((max, node) => Math.max(max, (parseFloat(node.style.left) || 0) + 80), 0);
        const maxY = liveNodes.reduce((max, node) => Math.max(max, (parseFloat(node.style.top) || 0) + 80), 0);
        const width = Math.max(viewport.clientWidth, maxX + 140, 1200);
        const height = Math.max(viewport.clientHeight, maxY + 140, 900);
        stage.style.width = width + 'px';
        stage.style.height = height + 'px';
        linksSvg.setAttribute('width', width);
        linksSvg.setAttribute('height', height);
        linksSvg.setAttribute('viewBox', '0 0 ' + width + ' ' + height);
    }

    function drawLinks(links) {
        linksSvg.replaceChildren();
        const NS = 'http://www.w3.org/2000/svg';
        const nodes = new Map([...nodesBox.querySelectorAll('.topo-node')].map(node =>
            [Number(node.dataset.id), node]
        ));

        const verticalLaneIndexes = new Map();
        const verticalLaneCounts = new Map();
        const incidentEdges = new Map();
        links.forEach(link => {
            const origin = nodes.get(Number(link.id_equipo_origen));
            const destination = nodes.get(Number(link.id_equipo_destino));
            if (!origin || !destination) return;
            const edgeKey = link.groupKey || String(link.id_enlace);
            [Number(link.id_equipo_origen), Number(link.id_equipo_destino)].forEach(id => {
                if (!incidentEdges.has(id)) incidentEdges.set(id, []);
                incidentEdges.get(id).push(edgeKey);
            });
            const aLeft = parseFloat(origin.style.left) || 0;
            const bLeft = parseFloat(destination.style.left) || 0;
            if (Math.abs(aLeft - bLeft) >= 80) return;
            const key = String(Math.round(Math.max(aLeft, bLeft) / 10));
            verticalLaneIndexes.set(edgeKey, verticalLaneCounts.get(key) || 0);
            verticalLaneCounts.set(key, (verticalLaneCounts.get(key) || 0) + 1);
        });
        const endpointOffsets = new Map();
        incidentEdges.forEach((edgeKeys, equipmentId) => {
            const node = nodes.get(equipmentId);
            if (!node) return;
            const widthLimit = Math.max(0, (node.offsetWidth || 72) / 2 - 10);
            const heightLimit = Math.max(0, (node.offsetHeight || 72) / 2 - 10);
            const widthStep = edgeKeys.length > 1 ? Math.min(12, widthLimit * 2 / (edgeKeys.length - 1)) : 0;
            const heightStep = edgeKeys.length > 1 ? Math.min(10, heightLimit * 2 / (edgeKeys.length - 1)) : 0;
            edgeKeys.forEach((edgeKey, index) => {
                if (!endpointOffsets.has(edgeKey)) endpointOffsets.set(edgeKey, new Map());
                endpointOffsets.get(edgeKey).set(equipmentId, {
                    x: (index - (edgeKeys.length - 1) / 2) * widthStep,
                    y: (index - (edgeKeys.length - 1) / 2) * heightStep
                });
            });
        });
        const requiredWidth = links.reduce((max, link) => {
            const origin = nodes.get(Number(link.id_equipo_origen));
            const destination = nodes.get(Number(link.id_equipo_destino));
            if (!origin || !destination) return max;
            const aLeft = parseFloat(origin.style.left) || 0;
            const bLeft = parseFloat(destination.style.left) || 0;
            if (Math.abs(aLeft - bLeft) >= 80) return max;
            const edgeKey = link.groupKey || String(link.id_enlace);
            const lane = verticalLaneIndexes.get(edgeKey) || 0;
            return Math.max(max, Math.max(aLeft, bLeft) + 125 + lane * 24);
        }, parseFloat(stage.style.width) || viewport.clientWidth);
        if (requiredWidth > (parseFloat(stage.style.width) || 0)) {
            stage.style.width = requiredWidth + 'px';
            linksSvg.setAttribute('width', String(requiredWidth));
            linksSvg.setAttribute('viewBox', '0 0 ' + requiredWidth + ' ' + (parseFloat(stage.style.height) || viewport.clientHeight));
        }

        const pairCounts = new Map();
        const pairTotals = new Map();
        links.forEach(link => pairTotals.set(pairKey(link), (pairTotals.get(pairKey(link)) || 0) + 1));
        links.forEach(link => {
            const edgePair = pairKey(link);
            const laneIndex = pairCounts.get(edgePair) || 0;
            pairCounts.set(edgePair, laneIndex + 1);
            const laneOffset = (laneIndex - (pairTotals.get(edgePair) - 1) / 2) * 20;
            const origin = nodes.get(Number(link.id_equipo_origen));
            const destination = nodes.get(Number(link.id_equipo_destino));
            if (!origin || !destination) return;

            const a = {
                left: parseFloat(origin.style.left) || 0,
                top: parseFloat(origin.style.top) || 0
            };
            const b = {
                left: parseFloat(destination.style.left) || 0,
                top: parseFloat(destination.style.top) || 0
            };
            let x1, y1, x2, y2, pathData, labelX, labelY;
            let startEquipmentId, endEquipmentId;
            let startPortLabelX, startPortLabelY, startPortLabelAnchor;
            let endPortLabelX, endPortLabelY, endPortLabelAnchor;
            const edgeKey = link.groupKey || String(link.id_enlace);
            const originOffset = endpointOffsets.get(edgeKey)?.get(Number(link.id_equipo_origen)) || {x:0,y:0};
            const destinationOffset = endpointOffsets.get(edgeKey)?.get(Number(link.id_equipo_destino)) || {x:0,y:0};

            if (Math.abs(a.left - b.left) < 80) {
                const upper = a.top <= b.top ? { node: origin, pos: a } : { node: destination, pos: b };
                const lower = upper.node === origin ? { node: destination, pos: b } : { node: origin, pos: a };
                const upperId = Number(upper.node.dataset.id);
                const lowerId = Number(lower.node.dataset.id);
                const upperOffset = endpointOffsets.get(edgeKey)?.get(upperId) || {x:0};
                const lowerOffset = endpointOffsets.get(edgeKey)?.get(lowerId) || {x:0};
                x1 = upper.pos.left + (upper.node.offsetWidth || 72) / 2 + upperOffset.x;
                y1 = upper.pos.top + (upper.node.offsetHeight || 72);
                x2 = lower.pos.left + (lower.node.offsetWidth || 72) / 2 + lowerOffset.x;
                y2 = lower.pos.top;
                const routeLane = verticalLaneIndexes.get(edgeKey) || 0;
                const laneX = Math.max(a.left, b.left) + 105 + routeLane * 24;
                pathData = 'M ' + x1 + ' ' + y1 + ' H ' + laneX + ' V ' + y2 + ' H ' + x2;
                labelX = laneX;
                labelY = (y1 + y2) / 2 - 9 - routeLane * 12;
                startEquipmentId = upperId;
                endEquipmentId = lowerId;
                const startOffset = Math.min(18, Math.abs(laneX - x1) / 2);
                const endOffset = Math.min(18, Math.abs(laneX - x2) / 2);
                startPortLabelX = x1 + Math.sign(laneX - x1) * startOffset;
                startPortLabelY = y1;
                startPortLabelAnchor = 'middle';
                endPortLabelX = x2 + Math.sign(laneX - x2) * endOffset;
                endPortLabelY = y2;
                endPortLabelAnchor = 'middle';
            } else {
                const aIsLeft = a.left < b.left;
                x1 = aIsLeft ? a.left + (origin.offsetWidth || 72) : a.left;
                x2 = aIsLeft ? b.left : b.left + (destination.offsetWidth || 72);
                y1 = a.top + (origin.offsetHeight || 72) / 2 + originOffset.y;
                y2 = b.top + (destination.offsetHeight || 72) / 2 + destinationOffset.y;
                const midX = (x1 + x2) / 2 + laneOffset;
                pathData = 'M ' + x1 + ' ' + y1 + ' H ' + midX + ' V ' + y2 + ' H ' + x2;
                labelX = midX;
                labelY = (y1 + y2) / 2 - 9;
                startEquipmentId = aIsLeft ? Number(link.id_equipo_origen) : Number(link.id_equipo_destino);
                endEquipmentId = aIsLeft ? Number(link.id_equipo_destino) : Number(link.id_equipo_origen);
                const startOffset = Math.min(18, Math.abs(midX - x1) / 2);
                const endOffset = Math.min(18, Math.abs(midX - x2) / 2);
                startPortLabelX = x1 + Math.sign(midX - x1) * startOffset;
                startPortLabelY = y1;
                startPortLabelAnchor = 'middle';
                endPortLabelX = x2 + Math.sign(midX - x2) * endOffset;
                endPortLabelY = y2;
                endPortLabelAnchor = 'middle';
            }

            const medium = link.medium || mediumKey(link);
            const path = document.createElementNS(NS, 'path');
            path.setAttribute('d', pathData);
            path.setAttribute('class', medium);
            if (link.groupKey) {
                path.dataset.inspectKey = link.groupKey;
                path.addEventListener('mouseenter', () => setInspectHover('group', link.groupKey, true));
                path.addEventListener('mouseleave', () => setInspectHover('group', link.groupKey, false));
                path.addEventListener('click', event => { event.stopPropagation(); toggleInspect('group', link.groupKey, path); });
            } else {
                path.dataset.linkId = String(link.id_enlace);
                path.addEventListener('mouseenter', () => setInspectHover('link', Number(link.id_enlace), true));
                path.addEventListener('mouseleave', () => setInspectHover('link', Number(link.id_enlace), false));
                path.addEventListener('click', event => { event.stopPropagation(); toggleInspect('link', Number(link.id_enlace), path); });
            }
            path.style.pointerEvents = 'stroke';
            linksSvg.appendChild(path);

            // La velocidad se conserva en las tarjetas y en el inspector del enlace,
            // pero no se dibuja sobre las líneas de la topología.
            if (link.members) {
                const label = document.createElementNS(NS, 'text');
                label.setAttribute('x', String(labelX));
                label.setAttribute('y', String(labelY));
                label.setAttribute('text-anchor', 'middle');
                label.textContent = mediumLabel(medium) +
                    (link.members.length > 1 ? ' ×' + link.members.length : '');
                linksSvg.appendChild(label);
            }

            if (!link.groupKey && !link.members) {
                const addPortLabel = (x, y, port, anchor) => {
                    const portLabel = document.createElementNS(NS, 'text');
                    portLabel.setAttribute('class', 'link-port-label');
                    portLabel.setAttribute('x', String(x));
                    portLabel.setAttribute('y', String(y));
                    portLabel.setAttribute('text-anchor', anchor);
                    portLabel.setAttribute('dominant-baseline', 'middle');
                    portLabel.textContent = 'P' + port;
                    linksSvg.appendChild(portLabel);
                };
                const portForEquipment = equipmentId =>
                    Number(link.id_equipo_origen) === equipmentId ? link.puerto_origen : link.puerto_destino;
                addPortLabel(startPortLabelX, startPortLabelY, portForEquipment(startEquipmentId), startPortLabelAnchor);
                addPortLabel(endPortLabelX, endPortLabelY, portForEquipment(endEquipmentId), endPortLabelAnchor);
            }
        });
    }

    function inspector(key, pinned) {
        if (pinned) {
            let panel = [...viewport.querySelectorAll('.topology-inspector-pinned')]
                .find(candidate => candidate.dataset.key === key);
            if (!panel) {
                panel = document.createElement('aside');
                panel.className = 'topology-inspector topology-inspector-pinned';
                panel.dataset.key = key;
                panel.setAttribute('role', 'status');
                viewport.appendChild(panel);
            }
            const hoverPanel = document.getElementById('topologyHoverInspector');
            if (hoverPanel?.dataset.key === key) {
                hoverPanel.remove();
            }
            return panel;
        }
        let panel = document.getElementById('topologyHoverInspector');
        if (!panel) {
            panel = document.createElement('aside');
            panel.id = 'topologyHoverInspector';
            panel.className = 'topology-inspector';
            panel.setAttribute('role', 'status');
            viewport.appendChild(panel);
        }
        return panel;
    }

    function showInspector(type, id, pinned = false) {
        const key = type + ':' + id;
        const isPinned = pinned || state.inspectPinned.has(key);
        const panel = inspector(key, isPinned);
        let title = '', rows = [];
        if (type === 'node') {
            const item = state.equipos.find(value => Number(value.id_equipo) === Number(id));
            if (!item) return;
            title = item.nombre_mostrar || 'Equipo';
            rows = [
                ['IP', item.direccion_ip || 'Sin IP'],
                ['Tipo', item.nombre_tipo || '—'],
                ['Ubicación', (item.nombre_sede || 'Sin sede') + ' · ' + floorDisplay(item.numero_piso)],
                ['Puertos', Number(item.total_puertos || 0)],
                ['Enlazados', Number(item.puertos_enlazados || 0)],
                ['Dañados', Number(item.puertos_danados || 0)],
                ['Alcance', item.alcances_puertos || 'Sin datos'],
                ['Medio físico', item.medios_puertos || 'Sin datos']
            ];
        } else if (type === 'group') {
            const group = state.linkGroups.get(String(id));
            if (!group) return;
            title = mediumLabel(group.medium) + ' · ' + group.members.length +
                (group.members.length === 1 ? ' enlace' : ' enlaces');
            rows = group.members.map((link, index) => {
                const source = state.equipos.find(value => Number(value.id_equipo) === Number(link.id_equipo_origen));
                const target = state.equipos.find(value => Number(value.id_equipo) === Number(link.id_equipo_destino));
                return ['Enlace ' + (index + 1), (source?.nombre_mostrar || 'Equipo #' + link.id_equipo_origen) +
                    ' · Puerto ' + link.puerto_origen + ' ↔ ' +
                    (target?.nombre_mostrar || 'Equipo #' + link.id_equipo_destino) +
                    ' · Puerto ' + link.puerto_destino + ' · ' + speedLabel(link)];
            });
        } else {
            const link = state.enlaces.find(value => Number(value.id_enlace) === Number(id));
            if (!link) return;
            const source = state.equipos.find(value => Number(value.id_equipo) === Number(link.id_equipo_origen));
            const target = state.equipos.find(value => Number(value.id_equipo) === Number(link.id_equipo_destino));
            title = 'Enlace #' + id;
            rows = [
                ['Origen', source?.nombre_mostrar || ('Equipo #' + link.id_equipo_origen)],
                ['Puerto origen', link.puerto_origen],
                ['Destino', target?.nombre_mostrar || ('Equipo #' + link.id_equipo_destino)],
                ['Puerto destino', link.puerto_destino],
                ['Medio', link.medio_origen || link.medio_destino || '—'],
                ['Conexión', (link.medio_origen || '') === 'FIBRA' || (link.medio_destino || '') === 'FIBRA' ? 'Fibra óptica' : 'Ethernet'],
                ['Velocidad', speedLabel(link)]
            ];
        }
        panel.innerHTML = '<strong>' + escapeHtml(title) + (isPinned ? ' · Fijado' : '') + '</strong>' +
            rows.map(([label, value]) => '<div><span>' + escapeHtml(label) + '</span><b>' + escapeHtml(value) + '</b></div>').join('');
        panel.hidden = false;
        panel.dataset.key = key;
        positionInspector(type, id, panel);
    }

    function positionInspector(type, id, panel) {
        if (!panel) return;
        const anchor = findInspectElement(type, id);
        if (!anchor) {
            panel.hidden = true;
            return;
        }
        const rect = anchor.getBoundingClientRect();
        const width = panel.offsetWidth;
        const height = panel.offsetHeight;
        const viewportRect = viewport.getBoundingClientRect();
        const originX = viewportRect.left + viewport.clientLeft;
        const originY = viewportRect.top + viewport.clientTop;
        const minLeft = viewport.scrollLeft + 8;
        const maxLeft = Math.max(minLeft, viewport.scrollLeft + viewport.clientWidth - width - 8);
        const minTop = viewport.scrollTop + 8;
        const maxTop = Math.max(minTop, viewport.scrollTop + viewport.clientHeight - height - 8);
        let left = rect.left - originX + viewport.scrollLeft + rect.width / 2 - width / 2;
        let top = rect.top - originY + viewport.scrollTop - height - 10;
        if (top < minTop) top = rect.bottom - originY + viewport.scrollTop + 10;
        panel.style.left = Math.max(minLeft, Math.min(maxLeft, left)) + 'px';
        panel.style.top = Math.max(minTop, Math.min(maxTop, top)) + 'px';
    }

    function repositionInspectors() {
        viewport.querySelectorAll('.topology-inspector:not([hidden])').forEach(panel => {
            const [type, id] = parseInspectKey(panel.dataset.key || ':');
            positionInspector(type, id, panel);
        });
    }

    function hideInspector(type, id) {
        const key = type + ':' + id;
        if (state.inspectPinned.has(key)) return;
        const panel = document.getElementById('topologyHoverInspector');
        if (!panel || panel.dataset.key !== key) return;
        panel.hidden = true;
    }

    function setInspectHover(type, id, active) {
        const element = findInspectElement(type, id);
        if (!element) return;
        element.classList.toggle('inspect-hover', active);
        element.classList.toggle('inspect-active', active || state.inspectPinned.has(type + ':' + id));
        if (active) showInspector(type, id, state.inspectPinned.has(type + ':' + id));
        else hideInspector(type, id);
    }
    function toggleInspect(type, id, element) {
        const key = type + ':' + id;
        if (state.inspectPinned.has(key)) {
            state.inspectPinned.delete(key);
            element.classList.remove('inspect-pinned');
            element.classList.toggle('inspect-active', element.classList.contains('inspect-hover'));
            viewport.querySelectorAll('.topology-inspector-pinned').forEach(panel => {
                if (panel.dataset.key === key) panel.remove();
            });
            if (element.classList.contains('inspect-hover')) showInspector(type, id);
            else hideInspector(type, id);
        } else {
            state.inspectPinned.add(key);
            element.classList.add('inspect-pinned', 'inspect-active');
            showInspector(type, id, true);
        }
        updateInspectButton();
    }

    function updateInspectButton() {
        $('#btnClearSelection').hidden = state.inspectPinned.size === 0;
    }

    function clearInspectSelection() {
        state.inspectPinned.clear();
        document.querySelectorAll('.inspect-pinned').forEach(element => element.classList.remove('inspect-pinned', 'inspect-active'));
        viewport.querySelectorAll('.topology-inspector-pinned').forEach(panel => panel.remove());
        const hoverPanel = document.getElementById('topologyHoverInspector');
        if (hoverPanel) hoverPanel.hidden = true;
        updateInspectButton();
    }
    function chooseCanvasLinkNode(id) {
        if (!state.linkSourceId) { state.linkSourceId = id; nodesBox.querySelector('.topo-node[data-id="' + id + '"]')?.classList.add('link-source'); status('Origen seleccionado. Ahora elige el equipo destino.'); return; }
        if (state.linkSourceId === id) { status('El origen y el destino deben ser equipos distintos.'); return; }
        const pending = { ids: [state.linkSourceId, id], type: $('#canvasLinkType').value };
        state.linkMode = false; state.linkSourceId = null;
        nodesBox.querySelectorAll('.topo-node').forEach(node => node.classList.remove('link-source'));
        $('#btnCancelCanvasLink').hidden = true;
        openRegistration('existing-link', pending);
        status('Selecciona los puertos en «Equipos existentes» y guarda el enlace.');
    }
    function startCanvasLinkMode() { state.linkMode = true; state.linkSourceId = null; nodesBox.querySelectorAll('.topo-node').forEach(node => node.classList.remove('link-source')); $('#btnCancelCanvasLink').hidden = false; status('Selecciona equipo origen y luego equipo destino.'); }
    function cancelCanvasLinkMode() { state.linkMode = false; state.linkSourceId = null; nodesBox.querySelectorAll('.topo-node').forEach(node => node.classList.remove('link-source')); $('#btnCancelCanvasLink').hidden = true; status('Selección cancelada.'); }
    function nodeCenter(node) {
        const left = parseFloat(node.style.left) || 0;
        const top = parseFloat(node.style.top) || 0;
        const width = node.offsetWidth || 238;
        const height = node.offsetHeight || 112;
        return { x: left + width / 2, y: top + height / 2 };
    }

    function beginDrag(event) {
        if (event.button !== 0 || state.linkMode || event.target.closest('.topo-node-link-summary')) return;
        const node = event.currentTarget;
        const rect = node.getBoundingClientRect();
        const stageRect = stage.getBoundingClientRect();
        state.drag = {
            node,
            pointerId: event.pointerId,
            startX: event.clientX,
            startY: event.clientY,
            moved: false,
            offsetX: (event.clientX - rect.left) / state.zoom,
            offsetY: (event.clientY - rect.top) / state.zoom,
            stageLeft: stageRect.left,
            stageTop: stageRect.top
        };
        node.classList.add('is-dragging');
        node.setPointerCapture(event.pointerId);
        node.addEventListener('pointermove', moveDrag);
        node.addEventListener('pointerup', endDrag, { once: true });
        node.addEventListener('pointercancel', endDrag, { once: true });
    }

    function moveDrag(event) {
        if (!state.drag || event.pointerId !== state.drag.pointerId) return;
        if (!state.drag.moved && Math.hypot(event.clientX - state.drag.startX, event.clientY - state.drag.startY) < 4) return;
        state.drag.moved = true;
        const node = state.drag.node;
        const stageRect = stage.getBoundingClientRect();
        const x = Math.max(20, (event.clientX - stageRect.left) / state.zoom - state.drag.offsetX);
        const y = Math.max(20, (event.clientY - stageRect.top) / state.zoom - state.drag.offsetY);
        node.style.left = x + 'px';
        node.style.top = y + 'px';
        drawLinks(prepareLinkView(filteredLinks(new Set(filteredEquipment().map(item => Number(item.id_equipo))))));
    }

    async function endDrag(event) {
        if (!state.drag || event.pointerId !== state.drag.pointerId) return;
        const node = state.drag.node;
        node.classList.remove('is-dragging');
        node.removeEventListener('pointermove', moveDrag);
        const moved = state.drag.moved;
        state.drag = null;
        if (!moved) return;
        if (event.type === 'pointerup') {
            const draggedId = Number(node.dataset.id);
            state.suppressClickNodeId = draggedId;
            window.setTimeout(() => {
                if (state.suppressClickNodeId === draggedId) state.suppressClickNodeId = null;
            }, 250);
        }
        await saveVisiblePositions();
        status('Posición actualizada.');
    }

    function autoArrange() {
        const equipment = filteredEquipment();
        if (!equipment.length) {
            status('No hay equipos visibles para organizar.');
            return;
        }

        const ids = equipment.map(item => Number(item.id_equipo));
        const links = filteredLinks(new Set(ids));
        const adjacency = new Map(ids.map(id => [id, new Set()]));
        links.forEach(link => {
            const source = Number(link.id_equipo_origen);
            const target = Number(link.id_equipo_destino);
            adjacency.get(source)?.add(target);
            adjacency.get(target)?.add(source);
        });
        const byId = new Map(equipment.map(item => [Number(item.id_equipo), item]));
        const nodeElements = new Map([...nodesBox.querySelectorAll('.topo-node')].map(node =>
            [Number(node.dataset.id), node]
        ));
        const nameOf = id => String(byId.get(id)?.nombre_mostrar || id);
        const remaining = new Set(ids);
        const components = [];

        while (remaining.size) {
            const root = [...remaining].sort((a, b) =>
                adjacency.get(b).size - adjacency.get(a).size || nameOf(a).localeCompare(nameOf(b), 'es')
            )[0];
            const visited = new Set([root]);
            const layers = [];
            let current = [root];
            while (current.length) {
                layers.push(current);
                current.forEach(id => remaining.delete(id));
                const next = new Set();
                current.forEach(id => adjacency.get(id).forEach(peer => {
                    if (!visited.has(peer)) {
                        visited.add(peer);
                        next.add(peer);
                    }
                }));
                current = [...next].sort((a, b) => nameOf(a).localeCompare(nameOf(b), 'es'));
            }

            for (let pass = 0; pass < 6; pass++) {
                const forward = pass % 2 === 0;
                const start = forward ? 1 : layers.length - 2;
                const end = forward ? layers.length : -1;
                const step = forward ? 1 : -1;
                for (let layerIndex = start; layerIndex !== end; layerIndex += step) {
                    const neighborIndex = layerIndex - step;
                    const positions = new Map(layers[neighborIndex].map((id, index) => [id, index]));
                    layers[layerIndex].sort((a, b) => {
                        const score = id => {
                            const indexes = [...adjacency.get(id)]
                                .filter(peer => positions.has(peer))
                                .map(peer => positions.get(peer));
                            return indexes.length ? indexes.reduce((sum, index) => sum + index, 0) / indexes.length : Infinity;
                        };
                        return score(a) - score(b) || nameOf(a).localeCompare(nameOf(b), 'es');
                    });
                }
            }
            components.push(layers);
        }

        const maxNodeWidth = Math.max(72, ...[...nodeElements.values()].map(node => node.offsetWidth || 72));
        const maxNodeHeight = Math.max(72, ...[...nodeElements.values()].map(node => node.offsetHeight || 72));
        const layerById = new Map();
        components.forEach((layers, componentIndex) => layers.forEach((layer, layerIndex) =>
            layer.forEach(id => layerById.set(id, componentIndex + ':' + layerIndex))
        ));
        const sameLayerRouteCounts = new Map();
        links.forEach(link => {
            const source = Number(link.id_equipo_origen);
            const target = Number(link.id_equipo_destino);
            const layer = layerById.get(source);
            if (layer !== layerById.get(target)) return;
            sameLayerRouteCounts.set(layer, (sameLayerRouteCounts.get(layer) || 0) + 1);
        });
        const maxSameLayerEdges = Math.max(1, ...sameLayerRouteCounts.values());
        const horizontalGap = maxNodeWidth + 110 + (maxSameLayerEdges - 1) * 24;
        const verticalGap = maxNodeHeight + 70;
        let componentTop = 55;
        components.forEach(layers => {
            const maxRows = Math.max(1, ...layers.map(layer => layer.length));
            let x = 55;
            layers.forEach(layer => {
                const layerWidth = Math.max(maxNodeWidth, ...layer.map(id => nodeElements.get(id)?.offsetWidth || maxNodeWidth));
                layer.forEach((id, rowIndex) => {
                    const node = nodeElements.get(id);
                    if (!node) return;
                    node.style.left = x + 'px';
                    node.style.top = (componentTop + rowIndex * verticalGap + (maxRows - layer.length) * verticalGap / 2) + 'px';
                });
                x += layerWidth + horizontalGap;
            });
            componentTop += maxRows * verticalGap + 100;
        });

        sizeStage(equipment);
        drawLinks(prepareLinkView(links));
        saveVisiblePositions().then(() => status('Equipos organizados y distribución guardada.'));
    }

    async function saveVisiblePositions() {
        const positions = [...nodesBox.querySelectorAll('.topo-node')].map(node => ({
            id_equipo: Number(node.dataset.id),
            x: Math.round(parseFloat(node.style.left) || 0),
            y: Math.round(parseFloat(node.style.top) || 0)
        }));
        if (!positions.length) return;

        try {
            const response = await fetch(moduleUrl('api/guardar_posiciones_topologia.php'), {
                method: 'POST',
                headers: { 'Content-Type': 'application/json', Accept: 'application/json' },
                body: JSON.stringify({ posiciones: positions })
            });
            const result = await response.json();
            if (!response.ok || result.estado !== 'ok') {
                throw new Error(result.mensaje || 'No se pudo guardar la distribución.');
            }
            positions.forEach(position => {
                const equipment = state.equipos.find(item => Number(item.id_equipo) === position.id_equipo);
                if (equipment) {
                    equipment.posicion_x = position.x;
                    equipment.posicion_y = position.y;
                }
            });
        } catch (error) {
            status('No se pudo guardar la distribución: ' + error.message);
            throw error;
        }
    }

    function setZoom(nextZoom) {
        state.zoom = Math.min(2.5, Math.max(.25, nextZoom));
        nodesBox.style.transform = 'scale(' + state.zoom + ')';
        nodesBox.style.transformOrigin = 'top left';
        linksSvg.style.transform = 'scale(' + state.zoom + ')';
        linksSvg.style.transformOrigin = 'top left';
        $('#btnZoomReset').textContent = Math.round(state.zoom * 100) + '%';
        repositionInspectors();
    }

    function setLinkView(view) {
        state.linkView = view;
        $('#btnDetailedLinks').setAttribute('aria-pressed', String(view === 'detailed'));
        $('#btnPairLinks').setAttribute('aria-pressed', String(view === 'pair'));
        $('#btnEquipmentLinks').setAttribute('aria-pressed', String(view === 'equipment'));
        renderTopology();
    }

    function centerMap() {
        viewport.scrollTo({
            left: Math.max(0, (stage.scrollWidth - viewport.clientWidth) / 2),
            top: Math.max(0, (stage.scrollHeight - viewport.clientHeight) / 2),
            behavior: 'smooth'
        });
    }

    function openRegistration(mode = 'new', linkData = null) {
        $('#registrationOverlay').hidden = false;
        const frame = $('#registrationFrame');
        if (frame.src === 'about:blank' || !frame.src.includes('equipos_agregar.php')) {
            frame.src = moduleUrl('equipos_agregar.php?embed=1' + (mode === 'existing-link' ? '&mode=existing-link' : ''));
        }
        document.body.classList.add('modal-open');
        $('#registrationModeNote').hidden = mode !== 'existing-link';
        if (mode === 'existing-link') { frame.onload = () => frame.contentWindow.postMessage({type:'netmap:preselect-existing-link',equipmentIds:linkData.ids,medium:linkData.type},window.location.origin); } else { frame.onload = null; }
    }

    function closeRegistration(reload = false) {
        $('#registrationOverlay').hidden = true;
        document.body.classList.remove('modal-open');
        if (reload) {
            $('#registrationFrame').src = 'about:blank';
            loadTopology();
        }
    }

    async function exportSvg() {
        const equipment = filteredEquipment();
        const view = state.linkView;
        const zoom = state.zoom;
        const linkMarkup = linksSvg.innerHTML;
        const livePosition = new Map([...nodesBox.querySelectorAll('.topo-node')].map(node => [
            Number(node.dataset.id),
            { x: parseFloat(node.style.left) || 0, y: parseFloat(node.style.top) || 0 }
        ]));
        const width = Math.max(1200, parseFloat(stage.style.width) || viewport.clientWidth);
        const height = Math.max(900, parseFloat(stage.style.height) || viewport.clientHeight);
        const lightTheme = document.body.classList.contains('theme-light');
        const nodeFill = lightTheme ? '#ffffff' : '#142239';
        const nodeStroke = lightTheme ? '#cbd5e1' : '#3b536f';
        let nodeMarkup;
        try {
            nodeMarkup = await Promise.all(equipment.map(async item => {
                const live = livePosition.get(Number(item.id_equipo)) || {
                    x: Number(item.posicion_x) || 0,
                    y: Number(item.posicion_y) || 0
                };
                const node = nodesBox.querySelector('.topo-node[data-id="' + Number(item.id_equipo) + '"]');
                const image = node && $('.topo-node-visual img', node);
                let icon = '';
                if (image && !image.hidden && (image.currentSrc || image.src)) {
                    const response = await fetch(image.currentSrc || image.src);
                    if (!response.ok) throw new Error('No se pudo cargar una imagen de equipo para la exportación.');
                    const imageBlob = await response.blob();
                    icon = await new Promise((resolve, reject) => {
                        const reader = new FileReader();
                        reader.onload = () => resolve(String(reader.result || ''));
                        reader.onerror = () => reject(reader.error || new Error('No se pudo preparar una imagen de equipo.'));
                        reader.readAsDataURL(imageBlob);
                    });
                }
                const title = escapeHtml(item.nombre_mostrar);
                const summaries = view === 'equipment' && node
                    ? [...node.querySelectorAll('.topo-node-link-summary')]
                    : [];
                const summaryMarkup = summaries.map((summary, index) => {
                    const markerX = 61 + index * 14;
                    const fiber = summary.classList.contains('fiber');
                    const color = fiber ? '#ef4444' : '#2563eb';
                    const dash = fiber ? ' stroke-dasharray="3 2"' : '';
                    return '<circle cx="' + markerX + '" cy="68" r="7.5" fill="' + (lightTheme ? '#f1f5f9' : '#1d2c43') +
                        '" stroke="' + nodeStroke + '"/><path d="M ' + (markerX - 4.5) + ' 68 H ' + (markerX + 4.5) +
                        '" fill="none" stroke="' + color + '" stroke-width="2"' + dash + '/>';
                }).join('');
                return '<g transform="translate(' + live.x + ' ' + live.y + ')">' +
                    '<title>' + title + '</title><circle cx="36" cy="36" r="35" fill="' + nodeFill + '" stroke="' + nodeStroke + '"/>' +
                    (icon ? '<image href="' + escapeHtml(icon) + '" x="10" y="10" width="52" height="52" preserveAspectRatio="xMidYMid meet"/>' : '') +
                    summaryMarkup + '</g>';
            })).then(markup => markup.join(''));
        } catch (error) {
            status('No se pudo exportar el SVG: ' + error.message);
            return;
        }
        const textFill = lightTheme ? '#172033' : '#dbeafe';
        const textStroke = lightTheme ? '#ffffff' : '#08111f';
        const background = lightTheme ? '#eef2f7' : '#080f1d';
        const gridColor = lightTheme ? '#cbd5e1' : '#26364e';
        const svg = '<svg xmlns="http://www.w3.org/2000/svg" width="' + Math.ceil(width * zoom) +
            '" height="' + Math.ceil(height * zoom) + '" viewBox="0 0 ' + width + ' ' + height + '">' +
            '<style>.map-links path{fill:none;stroke-width:3.5;stroke-linecap:round;stroke-linejoin:round}.map-links path.fiber{stroke:#ef4444;stroke-dasharray:8 6}.map-links path.ethernet{stroke:#2563eb}.map-links text{fill:' +
            textFill + ';stroke:' + textStroke + ';stroke-width:4px;paint-order:stroke;font:11px monospace}.map-links text.link-port-label{fill:' +
            (lightTheme ? '#075985' : '#fef08a') + ';stroke:' + textStroke + ';stroke-width:3px;font-size:10px;font-weight:800}</style>' +
            '<rect width="' + width + '" height="' + height + '" fill="' + background + '"/>' +
            '<defs><pattern id="grid" width="24" height="24" patternUnits="userSpaceOnUse">' +
            '<circle cx="1" cy="1" r="1" fill="' + gridColor + '"/></pattern></defs>' +
            '<rect width="' + width + '" height="' + height + '" fill="url(#grid)"/>' +
            '<g class="map-links">' + linkMarkup + '</g>' + nodeMarkup + '</svg>';
        const blob = new Blob([svg], { type: 'image/svg+xml;charset=utf-8' });
        const url = URL.createObjectURL(blob);
        const anchor = document.createElement('a');
        anchor.href = url;
        anchor.download = 'netmap-topologia.svg';
        anchor.click();
        window.setTimeout(() => URL.revokeObjectURL(url), 1000);
        status('Imagen SVG preparada.');
    }

    $('#btnNewEquipment').addEventListener('click', () => openRegistration());
    $('#btnCanvasLink').addEventListener('click', startCanvasLinkMode);
    $('#btnCancelCanvasLink').addEventListener('click', cancelCanvasLinkMode);
    $('#btnEmptyRegister').addEventListener('click', () => openRegistration());
    $('#btnCloseRegistration').addEventListener('click', () => closeRegistration(false));
    $('#registrationOverlay').addEventListener('click', event => {
        if (event.target === $('#registrationOverlay')) closeRegistration(false);
    });
    $('#btnAutoArrange').addEventListener('click', autoArrange);
    $('#btnDetailedLinks').addEventListener('click', () => setLinkView('detailed'));
    $('#btnPairLinks').addEventListener('click', () => setLinkView('pair'));
    $('#btnEquipmentLinks').addEventListener('click', () => setLinkView('equipment'));
    $('#btnSaveLayout').addEventListener('click', () =>
        saveVisiblePositions().then(() => status('Distribución guardada.')).catch(() => {})
    );
    $('#btnZoomIn').addEventListener('click', () => setZoom(state.zoom + .1));
    $('#btnZoomOut').addEventListener('click', () => setZoom(state.zoom - .1));
    $('#btnZoomReset').addEventListener('click', () => setZoom(1));
    $('#btnCenter').addEventListener('click', centerMap);
    $('#btnClearSelection').addEventListener('click', clearInspectSelection);
    $('#btnRefresh').addEventListener('click', loadTopology);
    $('#btnExportSvg').addEventListener('click', exportSvg);
    $('#btnExportPdf').addEventListener('click', () => window.print());
    $('#filterSite').addEventListener('change', () => {
        populateFilters();
        renderTopology();
    });
    $('#filterFloor').addEventListener('change', renderTopology);

    window.addEventListener('message', event => {
        if (event.origin !== window.location.origin) return;
        if (event.data?.type === 'netmap:registro-guardado') {
            closeRegistration(true);
            status(event.data.mensaje || 'Registro guardado. Inventario actualizado.');
        }
    });

    window.addEventListener('resize', () => {
        sizeStage(filteredEquipment());
        drawLinks(prepareLinkView(filteredLinks(new Set(filteredEquipment().map(item => Number(item.id_equipo))))));
        repositionInspectors();
    });
    viewport.addEventListener('scroll', () => {
        repositionInspectors();
    });

    loadTopology();
})();
