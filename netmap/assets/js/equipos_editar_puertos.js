(() => {
  'use strict';
  const $ = (s, root=document) => root.querySelector(s);
  const moduleUrl = path => window.netmapModuleUrl ? window.netmapModuleUrl(path) : path;
  const isFiberModule = window.netmapModuleKey === 'fibra';
  const data = window.NETMAP_EDIT_DATA || {equipos:[],tipos:[],sedes:[],pisos:[]};
  const equipmentSearch = $('#equipmentSearch'), editor = $('#editor'), form = $('#formEquipo');
  const esc = v => String(v ?? '').replace(/[&<>"']/g, c => ({'&':'&amp;','<':'&lt;','>':'&gt;','"':'&quot;',"'":'&#39;'}[c]));
  const floorLabel = value => /^piso\b/i.test(String(value || '')) ? String(value) : `Piso ${value || '—'}`;
  const options = (items, id, label, selected='') => items.map(x => `<option value="${esc(x[id])}" ${String(x[id])===String(selected)?'selected':''}>${esc(x[label])}</option>`).join('');
  let currentId = null, ports = [], draftGroups = [], usingTypeDefault = false;
  let originalFormSnapshot = null, originalDraftGroups = [];
  let showEquipmentResults = false, showTargetEquipmentResults = false;
  let selectedTarget = null, pendingEditPort = null;
  function fillCatalogs(item) {
    $('[name="id_tipo_equipo"]').innerHTML = options(data.tipos,'id_tipo_equipo','nombre_tipo',item.id_tipo_equipo);
    $('#sede').innerHTML = options(data.sedes,'id_sede','nombre_sede',item.id_sede);
    fillFloors(item.id_sede,item.id_piso);
  }
  function fillFloors(siteId, selected='') {
    const floors=data.pisos.filter(p=>String(p.id_sede)===String(siteId));
    $('#piso').innerHTML='<option value="">Seleccionar piso…</option>'+options(floors,'id_piso','numero_piso',selected);
  }
  function displayDeviceIcon(path) {
    const icon = $('#deviceIcon');
    const placeholder = $('#devicePlaceholder');
    if (!path) {
      icon.style.display = 'none';
      placeholder.style.display = 'grid';
      return;
    }
    icon.onload = () => { icon.style.display = 'block'; placeholder.style.display = 'none'; };
    icon.onerror = () => { icon.style.display = 'none'; placeholder.style.display = 'grid'; };
    icon.src = path;
    icon.style.display = 'block';
    placeholder.style.display = 'none';
  }
  $('#sede').addEventListener('change',()=>{fillFloors($('#sede').value);updateEquipmentSummary();});
  $('#piso').addEventListener('change',updateEquipmentSummary);
  async function loadEquipment(id) {
    const requestedId=Number(id)||null;
    if(currentId&&requestedId===currentId)return;
    const unsavedChanges=getSaveChangeSummary();
    if(currentId&&unsavedChanges.count){
      const summary=unsavedChanges;
      const details=summary.lines.slice(0,8).map(line=>`• ${line}`).join('\n');
      const extra=summary.count>8?`\n• …y ${summary.count-8} cambios más.`:'';
      if(!confirm(`Hay ${summary.count} cambios sin guardar.\n\n${details}${extra}\n\n¿Cambiar de equipo y descartar estos cambios?`)){
        const current=data.equipos.find(item=>Number(item.id_equipo)===currentId);
        equipmentSearch.value=current?.nombre_equipo||current?.nombre_tipo||'';
        return;
      }
    }
    currentId=requestedId; editor.hidden=!currentId;
    $('#editFloatingNavigation').hidden=!currentId;
    ['#targetEquipmentSearch','#targetSiteFilter','#targetFloorFilter','#targetTypeFilter'].forEach(selector=>$(selector).disabled=!currentId);
    selectedTarget=null;pendingEditPort=null;
    $('#targetEquipmentSearch').value='';$('#targetEquipmentPorts').innerHTML='';
    $('#linkMessage').textContent=currentId?'':'Selecciona primero el equipo que vas a editar.';
    ports=[];draftGroups=[];originalFormSnapshot=null;originalDraftGroups=[];
    if(!currentId){$('#selectedEquipment').textContent='Selecciona un equipo para editar sus datos y puertos.';return;}
    const item=data.equipos.find(e=>Number(e.id_equipo)===currentId); if(!item)return;
    $('#selectedEquipment').textContent='Equipo seleccionado: '+(item.nombre_equipo||item.nombre_tipo)+' · '+(item.nombre_sede||'Sin sede')+' · '+floorLabel(item.numero_piso);
    $('#pageTitle').textContent='Editar: '+(item.nombre_equipo||item.nombre_tipo);
    $('#cardTitle').textContent='Datos de '+(item.nombre_equipo||item.nombre_tipo);
    equipmentSearch.value=item.nombre_equipo||item.nombre_tipo||'';
    for(const [key,val] of Object.entries(item)){const input=form.elements[key];if(input)input.value=val??'';}
    form.elements.id_equipo.value=currentId; fillCatalogs(item);
    usingTypeDefault = !item.icono || item.icono === item.ruta_icono;
    form.elements.icono.value = item.icono || item.ruta_icono || '';
    $('#editImageUrl').value = '';
    displayDeviceIcon(item.icono || item.ruta_icono || '');
    $('#editImageSuggestions').hidden = true;
    $('#editImageMessage').textContent = '';
    updateEquipmentSummary();
    await loadPorts(true);
    originalFormSnapshot=captureFormSnapshot();
    originalDraftGroups=cloneDraftGroups(draftGroups);
  }
  async function loadEditImageSuggestions() {
    const typeId = Number(form.elements.id_tipo_equipo.value);
    const box = $('#editImageSuggestions');
    if (!typeId) {
      $('#editImageMessage').textContent = 'Selecciona primero el tipo de equipo.';
      return;
    }
    box.hidden = false;
    box.innerHTML = '<span class="muted">Cargando sugerencias…</span>';
    try {
      const response = await fetch(moduleUrl(`api/gestionar_imagenes_sugeridas.php?tipo=${typeId}`), {
        headers: {Accept:'application/json'}
      });
      const text = await response.text();
      let result;
      try { result = JSON.parse(text); }
      catch { throw new Error(`El servidor devolvió una respuesta inválida (HTTP ${response.status}).`); }
      if (!response.ok || result.estado === 'error') throw new Error(result.mensaje || 'No se pudieron cargar las sugerencias.');
      const images = Array.isArray(result.imagenes) ? result.imagenes : [];
      box.innerHTML = images.length ? images.map(image => `
        <button type="button" data-suggested-icon="${esc(image.ruta_imagen)}" title="${esc(image.nombre_imagen)}">
          <img src="${esc(image.ruta_imagen)}" alt="">
          <span>${esc(image.nombre_imagen)}</span>
        </button>`).join('') : '<span class="muted">No hay sugerencias para este tipo.</span>';
      $('#editImageMessage').textContent = '';
    } catch (error) {
      box.innerHTML = `<span class="muted">${esc(error.message)}</span>`;
      $('#editImageMessage').textContent = error.message;
    }
  }
  async function uploadEditImage(file) {
    if (!file) return;
    if (!/^image\/(png|jpeg|webp|gif)$/.test(file.type) || file.size > 3 * 1024 * 1024) {
      $('#editImageMessage').textContent = 'Elige una imagen PNG, JPG, WEBP o GIF de máximo 3 MB.';
      return;
    }
    const button = $('#chooseEditImage');
    button.disabled = true;
    $('#editImageMessage').textContent = 'Subiendo imagen…';
    try {
      const formData = new FormData();
      formData.append('icono', file);
      const response = await fetch(moduleUrl('api/subir_icono.php'), {method:'POST', body:formData});
      const text = await response.text();
      let result;
      try { result = JSON.parse(text); }
      catch { throw new Error(`El servidor devolvió una respuesta inválida (HTTP ${response.status}).`); }
      if (!response.ok || result.estado !== 'ok' || !result.ruta) {
        throw new Error(result.mensaje || 'No se pudo subir la imagen.');
      }
      form.elements.icono.value = result.ruta;
      usingTypeDefault = false;
      $('#editImageUrl').value = '';
      displayDeviceIcon(result.ruta);
      $('#editImageMessage').textContent = result.mensaje || 'Imagen aplicada al equipo.';
      $('#editImageSuggestions').hidden = true;
    } catch (error) {
      $('#editImageMessage').textContent = error.message;
    } finally {
      button.disabled = false;
      $('#editIconFile').value = '';
    }
  }
  function applyEditImageUrl() {
    const value = $('#editImageUrl').value.trim();
    let url;
    try { url = new URL(value); }
    catch { url = null; }
    if (!url || !['http:', 'https:'].includes(url.protocol) || url.username || url.password || value.length > 255) {
      $('#editImageMessage').textContent = 'Pega una URL http(s) válida de hasta 255 caracteres.';
      return;
    }
    form.elements.icono.value = value;
    usingTypeDefault = false;
    displayDeviceIcon(value);
    $('#editImageSuggestions').hidden = true;
    $('#editImageMessage').textContent = 'URL aplicada. Guarda los datos para conservarla.';
  }
  $('#chooseEditImage').addEventListener('click', () => $('#editIconFile').click());
  $('#editIconFile').addEventListener('change', event => uploadEditImage(event.currentTarget.files[0]));
  $('#applyEditImageUrl').addEventListener('click', applyEditImageUrl);
  $('#editImageUrl').addEventListener('keydown', event => {
    if (event.key === 'Enter') {
      event.preventDefault();
      applyEditImageUrl();
    }
  });
  document.addEventListener('paste', event => {
    const imageItem = [...(event.clipboardData?.items || [])].find(item => item.type.startsWith('image/'));
    if (!imageItem || !currentId) return;
    event.preventDefault();
    uploadEditImage(imageItem.getAsFile());
  });
  $('#editImageDrop').addEventListener('dragover', event => {
    event.preventDefault();
    $('#editImageDrop').classList.add('is-over');
  });
  $('#editImageDrop').addEventListener('dragleave', () => $('#editImageDrop').classList.remove('is-over'));
  $('#editImageDrop').addEventListener('drop', event => {
    event.preventDefault();
    $('#editImageDrop').classList.remove('is-over');
    uploadEditImage(event.dataTransfer.files[0]);
  });
  $('#useDefaultImage').addEventListener('click', () => {
    const type = data.tipos.find(item => Number(item.id_tipo_equipo) === Number(form.elements.id_tipo_equipo.value));
    if (!type?.ruta_icono) {
      $('#editImageMessage').textContent = 'Este tipo no tiene una imagen predeterminada configurada.';
      return;
    }
    form.elements.icono.value = type.ruta_icono;
    usingTypeDefault = true;
    $('#editImageUrl').value = '';
    displayDeviceIcon(type.ruta_icono);
    $('#editImageMessage').textContent = 'Imagen predeterminada aplicada. Guarda los datos para conservarla.';
    $('#editImageSuggestions').hidden = true;
  });
  $('#toggleEditSuggestions').addEventListener('click', () => {
    const box = $('#editImageSuggestions');
    if (box.hidden) loadEditImageSuggestions();
    else box.hidden = true;
  });
  $('#editImageSuggestions').addEventListener('click', event => {
    const button = event.target.closest('[data-suggested-icon]');
    if (!button) return;
    const path = button.dataset.suggestedIcon;
    form.elements.icono.value = path;
    usingTypeDefault = false;
    $('#editImageUrl').value = '';
    displayDeviceIcon(path);
    $('#editImageSuggestions').hidden = true;
    $('#editImageMessage').textContent = 'Sugerencia aplicada. Guarda los datos para conservarla.';
  });
  form.elements.id_tipo_equipo.addEventListener('change', () => {
    if (usingTypeDefault) {
      const type = data.tipos.find(item => Number(item.id_tipo_equipo) === Number(form.elements.id_tipo_equipo.value));
      form.elements.icono.value = type?.ruta_icono || '';
      displayDeviceIcon(form.elements.icono.value);
    }
    updateEquipmentSummary();
    if (!$('#editImageSuggestions').hidden) loadEditImageSuggestions();
  });
  function populatePickerFilters(prefix,render) {
    const siteSelector=`#${prefix}SiteFilter`,floorSelector=`#${prefix}FloorFilter`,typeSelector=`#${prefix}TypeFilter`;
    const sites=new Map(),floors=new Map(),types=new Map();
    data.equipos.forEach(item=>{
      if(item.id_sede)sites.set(String(item.id_sede),item.nombre_sede||'Sede');
      if(item.id_piso)floors.set(String(item.id_piso),{label:floorLabel(item.numero_piso),site:String(item.id_sede||'')});
      if(item.id_tipo_equipo)types.set(String(item.id_tipo_equipo),item.nombre_tipo||'Tipo');
    });
    const fill=(selector,placeholder,items)=>{$(selector).innerHTML=`<option value="">${placeholder}</option>`+[...items].map(([id,label])=>`<option value="${esc(id)}">${esc(typeof label==='string'?label:label.label)}</option>`).join('');};
    fill(siteSelector,'Todas las sedes',sites);
    fill(typeSelector,'Todos los tipos',types);
    fillFloorsForSite(floorSelector,null,'Todos los pisos',floors);
    $(siteSelector).addEventListener('change',()=>{
      fillFloorsForSite(floorSelector,$(siteSelector).value,'Todos los pisos',floors);
      render();
    });
    [floorSelector,typeSelector].forEach(selector=>$(selector).addEventListener('change',render));
  }
  function fillFloorsForSite(selector,site,placeholder,floors) {
    const available=[...floors.entries()].filter(([,floor])=>!site||floor.site===String(site));
    const selected=$(selector).value;
    $(selector).innerHTML=`<option value="">${placeholder}</option>`+available.map(([id,floor])=>`<option value="${esc(id)}">${esc(floor.label)}</option>`).join('');
    if(available.some(([id])=>id===selected))$(selector).value=selected;
  }
  function equipmentMatches(item,query,siteSelector,floorSelector,typeSelector) {
    const haystack=[item.nombre_equipo,item.nombre_tipo,item.marca,item.modelo,item.serial,item.direccion_ip,item.nombre_sede,item.numero_piso].join(' ').toLowerCase();
    return (!query||haystack.includes(query))&&
      (!$(siteSelector).value||String(item.id_sede)=== $(siteSelector).value)&&
      (!$(floorSelector).value||String(item.id_piso)===$(floorSelector).value)&&
      (!$(typeSelector).value||String(item.id_tipo_equipo)===$(typeSelector).value);
  }
  function renderEquipmentSearch() {
    const query=equipmentSearch.value.trim().toLowerCase();
    const matches=data.equipos.filter(item=>equipmentMatches(item,query,'#equipmentSiteFilter','#equipmentFloorFilter','#equipmentTypeFilter')).slice(0,15);
    $('#equipmentResults').innerHTML=matches.map(item=>`<button type="button" class="result" role="option" data-action="edit-equipment" data-id="${item.id_equipo}"><b>${esc(item.nombre_equipo||item.nombre_tipo)}</b><span>${esc([item.marca,item.modelo,item.direccion_ip,item.nombre_sede,floorLabel(item.numero_piso)].filter(Boolean).join(' · '))}</span></button>`).join('')||'<p class="muted">No hay equipos que coincidan con los filtros.</p>';
    $('#equipmentResults').classList.toggle('is-open',showEquipmentResults);
  }
  $('#equipmentResults').addEventListener('click',event=>{
    const button=event.target.closest('[data-action="edit-equipment"]');
    if(button){showEquipmentResults=false;$('#equipmentResults').classList.remove('is-open');loadEquipment(button.dataset.id);}
  });
  $('#equipmentResults').addEventListener('mousedown',event=>{if(event.target.closest('button'))event.preventDefault();});
  equipmentSearch.addEventListener('focus',()=>{showEquipmentResults=true;renderEquipmentSearch();});
  equipmentSearch.addEventListener('blur',()=>setTimeout(()=>{
    if(!$('#equipmentResults').contains(document.activeElement)){showEquipmentResults=false;$('#equipmentResults').classList.remove('is-open');}
  },150));
  equipmentSearch.addEventListener('input',()=>{showEquipmentResults=true;renderEquipmentSearch();});
  equipmentSearch.addEventListener('keydown',event=>{
    if(event.key==='Enter'){
      const first=$('#equipmentResults [data-action="edit-equipment"]');
      if(first){event.preventDefault();loadEquipment(first.dataset.id);}
    }
  });
  async function loadPorts(resetGroups=false){
    const body=$('#portsBody');body.innerHTML='<tr><td colspan="11">Cargando puertos…</td></tr>';
    try{
      const res=await fetch(moduleUrl(`api/obtener_puertos_equipo.php?id_equipo=${currentId}`),{headers:{Accept:'application/json'}});
      const json=await res.json();
      if(!res.ok||!Array.isArray(json))throw new Error(json.mensaje||'Respuesta de puertos inválida.');
      ports=json;
      if(resetGroups)draftGroups=groupPortSets(ports).map((groupPorts,index)=>({
        id:Number(groupPorts[0].grupo_puerto)||index+1,
        medio:String(groupPorts[0].medio||groupPorts[0].tipo_puerto||'UTP').toUpperCase().includes('FIBRA')?'FIBRA':'UTP',
        alcance:String(groupPorts[0].alcance||'LAN').toUpperCase(),
        cantidad:groupPorts.length,
        secciones:Math.max(1,Number(groupPorts[0].secciones_fisicas)||1)
      }));
      renderPorts();renderMiniPorts();renderPortGroupEditor();updateEquipmentSummary();
    }
    catch(e){body.innerHTML=`<tr><td colspan="11">${esc(e.message)}. Verifica la API de puertos.</td></tr>`;}
  }
  function stateClass(p){if(Number(p.esta_enlazado)===1||p.equipo_destino)return 'linked';const s=String(p.estado||'').toUpperCase();if(s==='RESERVADO')return 'reserved';if(s==='DANADO'||s==='DAÑADO')return 'damaged';if(s==='NO_DISPONIBLE')return 'occupied';return 'available';}
  function stateLabel(port){return ({linked:'ENLAZADO',occupied:'OCUPADO (SIN ENLACE)',reserved:'RESERVADO',damaged:'DAÑADO',available:'DISPONIBLE'})[stateClass(port)];}
  function isLinked(port){return Number(port.esta_enlazado)===1||Boolean(port.equipo_destino);}
  function matchesPortFilters(port){
    const query=$('#portsSearch').value.trim().toLowerCase();
    const medium=String(port.medio||port.tipo_puerto||'UTP').toUpperCase().includes('FIBRA')?'FIBRA':'UTP';
    const haystack=[port.numero_puerto,port.tipo_puerto,port.alcance,port.medio,port.estado,stateLabel(port),port.equipo_destino,port.puerto_destino].join(' ').toLowerCase();
    return (!query||haystack.includes(query))&&
      (!$('#portsStateFilter').value||stateClass(port)===$('#portsStateFilter').value)&&
      (!$('#portsMediumFilter').value||medium===$('#portsMediumFilter').value)&&
      (!$('#portsReachFilter').value||String(port.alcance||'LAN').toUpperCase()===$('#portsReachFilter').value);
  }
  function renderPorts(){
    const body=$('#portsBody');
    if(!ports.length){body.innerHTML='<tr><td colspan="11">Este equipo no tiene puertos registrados.</td></tr>';return;}
    const visiblePorts=ports.filter(matchesPortFilters);
    if(!visiblePorts.length){body.innerHTML='<tr><td colspan="11">No hay puertos que coincidan con los filtros.</td></tr>';return;}
    body.innerHTML=visiblePorts.map(port=>{
      const cls=stateClass(port),linked=isLinked(port);
      const statusOptions=[['DISPONIBLE','Disponible'],['NO_DISPONIBLE','Ocupado'],['RESERVADO','Reservado'],['DANADO','Dañado']];
      const optionsMarkup=statusOptions.map(([value,label])=>`<button type="button" data-action="set-state" data-id="${esc(port.id_puerto)}" data-state="${value}" ${linked&&value!=='NO_DISPONIBLE'?'disabled':''}>${label}</button>`).join('');
      const speedEdit=linked&&Number(port.id_enlace)>0?`<button type="button" data-action="edit-speed" data-id="${esc(port.id_enlace)}" data-speed="${esc(port.velocidad_mbps??'')}">Editar velocidad</button>`:'';
      return `<tr>
        <td><b>${esc(port.numero_puerto)}</b></td>
        <td>${esc(port.tipo_puerto||'RED')}</td>
        <td>${esc(port.alcance||'LAN')}</td>
        <td>${String(port.medio||'UTP').toUpperCase().includes('FIBRA')?'Fibra óptica':'Ethernet / UTP'}</td>
        <td><span class="status ${cls}">${stateLabel(port)}</span></td>
        <td>${esc(port.equipo_destino||'—')}</td>
        <td>${esc(port.puerto_destino||'—')}</td>
        <td>${port.velocidad_mbps?`${esc(port.velocidad_mbps)} Mbps`:'—'} ${speedEdit}</td>
        <td>${esc(port.fecha_creacion||'—')}</td>
        <td>${esc(port.fecha_actualizacion||'—')}</td>
        <td class="actions"><div class="state-action"><button type="button" data-action="state-menu" aria-expanded="false">Cambiar estado</button><div class="state-options" hidden>${optionsMarkup}</div></div>${linked?`<button type="button" class="danger" data-action="unlink" data-id="${esc(port.id_puerto)}">Quitar enlace</button>`:''}</td>
      </tr>`;
    }).join('');
  }
  ['portsSearch','portsStateFilter','portsMediumFilter','portsReachFilter'].forEach(id=>{
    $(`#${id}`).addEventListener(id==='portsSearch'?'input':'change',renderPorts);
  });
  function groupPortSets(portList) {
    const groups = new Map();
    portList.forEach(port => {
      const groupId = Number(port.grupo_puerto) || 1;
      if (!groups.has(groupId)) groups.set(groupId, []);
      groups.get(groupId).push(port);
    });
    return [...groups.entries()]
      .sort(([a], [b]) => a - b)
      .map(([, groupPorts]) => groupPorts.sort((a, b) => Number(a.numero_puerto) - Number(b.numero_puerto)));
  }
  function renderPortGroup(groupPorts,config=null,action=''){
    const first=groupPorts[0]||{};
    const medio=isFiberModule?'FIBRA':(config?.medio||first.medio||first.tipo_puerto||'UTP');
    const alcance=config?.alcance||first.alcance||'LAN';
    const isFiber=String(medio).toUpperCase().includes('FIBRA');
    const medium=isFiber?'fiber':'utp',mediumLabel=isFiber?'Fibra óptica':'Ethernet / UTP';
    const sectionCount=Math.max(1,Math.min(groupPorts.length,isFiberModule?Math.ceil(groupPorts.length/12):Number(config?.secciones||first.secciones_fisicas)||1));
    const base = Math.floor(groupPorts.length / sectionCount);
    const extra = groupPorts.length % sectionCount;
    let offset = 0;
    const sections = [];
    for (let index = 0; index < sectionCount; index++) {
      const amount = isFiberModule ? Math.min(12, groupPorts.length - offset) : base + (index < extra ? 1 : 0);
      const sectionPorts = groupPorts.slice(offset, offset + amount);
      offset += amount;
      if (!sectionPorts.length) continue;
      const firstRow = isFiberModule ? sectionPorts.length : Math.ceil(sectionPorts.length / 2);
      const rows = [sectionPorts.slice(0, firstRow)];
      if (!isFiberModule && sectionPorts.length - firstRow > 0) rows.push(sectionPorts.slice(firstRow));
      const rowMarkup=rows.filter(row=>row.length).map(row=>
        `<div class="prow">${row.map(port=>{
          const portState=stateClass(port),canLink=action&&port.id_puerto&&!isLinked(port)&&portState==='available'&&
            (action!=='source'||!configurationChanged());
          const disabled=action&&!canLink?'disabled':'';
          const groupId=Number(config?.id||port.grupo_puerto||1);
          const dataAction=action==='source'?'link-source':action==='target'?'link-target':'';
          return `<button type="button" ${disabled} ${dataAction?`data-action="${dataAction}" data-port-id="${esc(port.id_puerto)}" data-medium="${esc(medio)}"`:''} title="Puerto ${esc(port.numero_puerto)} · ${stateLabel(port)}" class="port ${portState}${pendingEditPort?.id===Number(port.id_puerto)?' link-source-selected':''}"><span>${esc(port.numero_puerto)}</span><i class="dot"></i></button>`;
        }).join('')}</div>`
      ).join('');
      sections.push(`<div class="section" aria-label="Sección de puertos">${rowMarkup}</div>`);
    }
    return `<section class="group medium-${medium}">
      <div class="gtitle"><span>${esc(alcance)} · ${mediumLabel}</span><small>${groupPorts.length} puertos</small></div>
      <div class="sections">${sections.join('')}</div>
    </section>`;
  }
  function draftPortSets(){
    const existing=new Map(groupPortSets(ports).map(groupPorts=>[Number(groupPorts[0].grupo_puerto),groupPorts]));
    let number=1;
    return draftGroups.map(group=>{
      const old=existing.get(Number(group.id))||[];
      const groupPorts=Array.from({length:Number(group.cantidad)},(_,index)=>{
        const previous=old[index]||{};
        return {...previous,numero_puerto:number++,grupo_puerto:group.id,medio:group.medio,alcance:group.alcance,secciones_fisicas:group.secciones,estado:previous.estado||'DISPONIBLE'};
      });
      return {group,groupPorts};
    });
  }
  function renderMiniPorts(){
    const groups=draftPortSets();
    $('#miniPorts').innerHTML=groups.map(({group,groupPorts})=>renderPortGroup(groupPorts,group,'source')).join('');
    $('#portCount').textContent=`${groups.reduce((sum,item)=>sum+item.groupPorts.length,0)} puertos`;
  }
  function renderPortGroupEditor(){
    const container=$('#portGroupsEditor');
    container.innerHTML=`<div class="port-groups-list">${draftGroups.map((group,index)=>`
      <section class="port-group-edit" data-group-id="${esc(group.id)}">
        <div class="port-group-edit-head"><strong>Grupo ${index+1} · ${group.medio==='FIBRA'?'Fibra óptica':'Ethernet / UTP'}</strong><button type="button" data-action="remove-group" data-group-id="${esc(group.id)}" ${draftGroups.length===1?'disabled':''}>Eliminar grupo</button></div>
        <div class="port-group-fields">
          <label>Alcance<select data-action="group-field" data-field="alcance" data-group-id="${esc(group.id)}"><option value="LAN" ${group.alcance==='LAN'?'selected':''}>LAN</option><option value="WAN" ${group.alcance==='WAN'?'selected':''}>WAN</option></select></label>
          ${isFiberModule
            ? `<label>Medio físico<strong>Fibra óptica</strong></label>
               <label>Puertos<strong>${Number(group.secciones)*12} · 12 por sección</strong></label>
               <label>Secciones físicas (12 puertos cada una)<input type="number" min="1" max="42" step="1" value="${esc(group.secciones)}" data-action="group-field" data-field="secciones" data-group-id="${esc(group.id)}"></label>`
            : `<label>Medio físico<select data-action="group-field" data-field="medio" data-group-id="${esc(group.id)}"><option value="UTP" ${group.medio==='UTP'?'selected':''}>Ethernet / UTP</option><option value="FIBRA" ${group.medio==='FIBRA'?'selected':''}>Fibra óptica</option></select></label>
               <label>Cantidad de puertos<input type="number" min="1" max="128" value="${esc(group.cantidad)}" data-action="group-field" data-field="cantidad" data-group-id="${esc(group.id)}"></label>
               <label>Secciones físicas<input type="number" min="1" max="${esc(group.cantidad)}" value="${esc(group.secciones)}" data-action="group-field" data-field="secciones" data-group-id="${esc(group.id)}"></label>`}
        </div>
      </section>`).join('')}</div>`;
  }
  function updatePortConfiguration(renderEditor=true){
    if(renderEditor)renderPortGroupEditor();
    renderMiniPorts();
    renderPorts();
    updateEquipmentSummary();
    if(!renderEditor){
      draftGroups.forEach((group,index)=>{
        const card=$(`#portGroupsEditor [data-group-id="${group.id}"]`);
        if(!card)return;
        card.querySelector('.port-group-edit-head strong').textContent=`Grupo ${index+1} · ${group.medio==='FIBRA'?'Fibra óptica':'Ethernet / UTP'}`;
        const sections=card.querySelector('[data-field="secciones"]');
        sections.max=String(isFiberModule?42:group.cantidad);
        sections.value=String(group.secciones);
      });
    }
  }
  function updateEquipmentSummary(){
    const site=$('#sede').selectedOptions[0]?.textContent||'Sede';
    const floor=$('#piso').selectedOptions[0]?.textContent||'Piso';
    const name=form.elements.nombre_equipo.value.trim()||form.elements.id_tipo_equipo.selectedOptions[0]?.textContent||'Equipo';
    const media=[...new Set(draftGroups.map(group=>`${group.alcance} · ${group.medio==='FIBRA'?'Fibra':'Ethernet'}`))].join(' / ')||'Sin puertos';
    $('#identityLocation').textContent=`${site} · ${floor}`;
    $('#identityName').textContent=name;
    $('#identityMedia').textContent=media;
    $('#identityMediaShort').textContent=media;
    $('#cardTitle').textContent=`${name} · ${site} · ${floor}`;
  }
  async function loadTargetEquipment(id){
    const item=data.equipos.find(equipment=>Number(equipment.id_equipo)===Number(id));
    if(!item)return;
    selectedTarget={item,ports:[],loading:true};
    $('#targetEquipmentSearch').value=item.nombre_equipo||item.nombre_tipo||'';
    showTargetEquipmentResults=false;
    $('#targetEquipmentResults').classList.remove('is-open');
    $('#linkMessage').textContent='Cargando puertos del equipo destino…';
    renderTargetEquipmentPorts();
    try{
      const response=await fetch(moduleUrl(`api/obtener_puertos_enlace.php?id_equipo=${Number(id)}`),{headers:{Accept:'application/json'}});
      const result=await response.json();
      if(!response.ok||!Array.isArray(result))throw new Error(result.mensaje||'No se pudieron cargar los puertos del equipo destino.');
      selectedTarget.ports=result;selectedTarget.loading=false;
      $('#linkMessage').textContent='Selecciona un puerto disponible de cada equipo para crear el enlace.';
      renderTargetEquipmentPorts();
    }catch(error){
      selectedTarget=null;renderTargetEquipmentPorts();$('#linkMessage').textContent=error.message;
    }
  }
  function renderTargetEquipmentPorts(){
    const box=$('#targetEquipmentPorts');
    if(!selectedTarget){box.innerHTML='';return;}
    if(selectedTarget.loading){
      box.innerHTML=`<article class="target-equipment-card"><strong>${esc(selectedTarget.item.nombre_equipo||selectedTarget.item.nombre_tipo)} · Cargando puertos…</strong></article>`;
      return;
    }
    const groups=groupPortSets(selectedTarget.ports);
    box.innerHTML=`<article class="target-equipment-card">
      <header class="target-equipment-head">
        <div><strong>${esc(selectedTarget.item.nombre_equipo||selectedTarget.item.nombre_tipo)}</strong><small>${esc([selectedTarget.item.nombre_sede,floorLabel(selectedTarget.item.numero_piso),selectedTarget.item.direccion_ip].filter(Boolean).join(' · '))}</small></div>
        <button type="button" data-action="clear-target">Quitar equipo</button>
      </header>
      <div class="groups">${groups.map(groupPorts=>renderPortGroup(groupPorts,null,'target')).join('')||'<p class="muted">Este equipo no tiene puertos.</p>'}</div>
    </article>`;
  }
  async function refreshTargetPorts(){
    if(!selectedTarget)return;
    const id=Number(selectedTarget.item.id_equipo);
    const response=await fetch(moduleUrl(`api/obtener_puertos_enlace.php?id_equipo=${id}`),{headers:{Accept:'application/json'}});
    const result=await response.json();
    if(!response.ok||!Array.isArray(result))throw new Error(result.mensaje||'No se pudieron actualizar los puertos del equipo destino.');
    selectedTarget.ports=result;selectedTarget.loading=false;renderTargetEquipmentPorts();
  }
  function renderTargetEquipmentSearch(){
    const query=$('#targetEquipmentSearch').value.trim().toLowerCase();
    const matches=data.equipos.filter(item=>Number(item.id_equipo)!==currentId&&
      equipmentMatches(item,query,'#targetSiteFilter','#targetFloorFilter','#targetTypeFilter')
    ).slice(0,15);
    $('#targetEquipmentResults').innerHTML=matches.map(item=>`
      <button type="button" class="result" role="option" data-action="select-link-target" data-id="${esc(item.id_equipo)}">
        <b>${esc(item.nombre_equipo||item.nombre_tipo)}</b>
        <span>${esc([item.marca,item.modelo,item.direccion_ip,item.nombre_sede,floorLabel(item.numero_piso)].filter(Boolean).join(' · '))}</span>
      </button>`).join('')||'<p class="muted">No hay equipos que coincidan con la búsqueda.</p>';
    $('#targetEquipmentResults').classList.toggle('is-open',showTargetEquipmentResults);
  }
  const targetEquipmentSearch=$('#targetEquipmentSearch');
  targetEquipmentSearch.addEventListener('focus',()=>{showTargetEquipmentResults=true;renderTargetEquipmentSearch();});
  targetEquipmentSearch.addEventListener('input',()=>{showTargetEquipmentResults=true;renderTargetEquipmentSearch();});
  targetEquipmentSearch.addEventListener('blur',()=>setTimeout(()=>{
    if(!$('#targetEquipmentResults').contains(document.activeElement)){showTargetEquipmentResults=false;$('#targetEquipmentResults').classList.remove('is-open');}
  },150));
  targetEquipmentSearch.addEventListener('keydown',event=>{
    if(event.key==='Enter'){
      const first=$('#targetEquipmentResults [data-action="select-link-target"]');
      if(first){event.preventDefault();loadTargetEquipment(first.dataset.id);}
    }
  });
  $('#targetEquipmentResults').addEventListener('mousedown',event=>{if(event.target.closest('button'))event.preventDefault();});
  $('#targetEquipmentResults').addEventListener('click',event=>{
    const button=event.target.closest('[data-action="select-link-target"]');
    if(button)loadTargetEquipment(button.dataset.id);
  });
  $('#targetEquipmentPorts').addEventListener('click',async event=>{
    const clear=event.target.closest('[data-action="clear-target"]');
    if(clear){selectedTarget=null;pendingEditPort=null;renderTargetEquipmentPorts();renderMiniPorts();$('#linkMessage').textContent='';return;}
    const button=event.target.closest('[data-action="link-target"]');
    if(!button)return;
    if(configurationChanged()){
      $('#linkMessage').textContent='Guarda primero los cambios de grupos de puertos antes de crear enlaces.';
      return;
    }
    if(!pendingEditPort){
      $('#linkMessage').textContent='Selecciona primero un puerto disponible del equipo que estás editando.';
      return;
    }
    const sourceFiber=String(pendingEditPort.medium).toUpperCase().includes('FIBRA');
    const targetFiber=String(button.dataset.medium).toUpperCase().includes('FIBRA');
    if(sourceFiber!==targetFiber){
      $('#linkMessage').textContent='Los medios físicos deben coincidir: no se puede enlazar Ethernet directamente con fibra óptica.';
      return;
    }
    const speedMbps=await window.NetmapLinkSpeedPicker.choose();
    if(speedMbps===null)return;
    try{
      const result=await post(moduleUrl('api/guardar_enlace_existente.php'),{
        id_puerto_origen:pendingEditPort.id,
        id_puerto_destino:Number(button.dataset.portId),
        velocidad_mbps:speedMbps
      });
      pendingEditPort=null;
      await Promise.all([loadPorts(false),refreshTargetPorts()]);
      $('#linkMessage').textContent=result.mensaje;
    }catch(error){$('#linkMessage').textContent=error.message;}
  });
  $('#miniPorts').addEventListener('click',event=>{
    const button=event.target.closest('[data-action="link-source"]');
    if(!button)return;
    if(configurationChanged()){
      $('#linkMessage').textContent='Guarda primero los cambios de grupos de puertos antes de crear enlaces.';
      return;
    }
    pendingEditPort={id:Number(button.dataset.portId),medium:button.dataset.medium};
    $('#linkMessage').textContent=selectedTarget?'Puerto de origen elegido. Ahora selecciona un puerto destino disponible.':'Puerto de origen elegido. Busca un equipo y selecciona su puerto destino.';
    renderMiniPorts();
  });
  function confirmPortRemoval(groupId,fromIndex,newQuantity,removingGroup=false){
    const group=groupPortSets(ports).find(items=>Number(items[0].grupo_puerto)===Number(groupId))||[];
    const removed=removingGroup?group:group.slice(fromIndex);
    if(!removed.length)return true;
    const linked=removed.filter(isLinked);
    const portNumbers=removed.map(port=>port.numero_puerto);
    const range=portNumbers.length>1?`${portNumbers[0]}–${portNumbers[portNumbers.length-1]}`:String(portNumbers[0]);
    const linkWarning=linked.length?`\\n${linked.length} de esos puertos tienen enlaces que se eliminarán al guardar.`:'';
    const detail=removingGroup?'eliminar el grupo completo':`reducir el grupo a ${newQuantity} puertos`;
    return confirm(`Vas a ${detail}. Se quitarán ${removed.length} puertos (${range}).${linkWarning}\\n¿Continuar?`);
  }
  function configurationChanged(){
    const current=groupPortSets(ports);
    if(current.length!==draftGroups.length)return true;
    return draftGroups.some((group,index)=>{
      const old=current[index]?.[0];
      return !old||Number(old.grupo_puerto)!==Number(group.id)||
        current[index].length!==Number(group.cantidad)||
        String(old.alcance||'LAN').toUpperCase()!==group.alcance||
        (String(old.medio||old.tipo_puerto||'UTP').toUpperCase().includes('FIBRA')?'FIBRA':'UTP')!==group.medio||
        Math.max(1,Number(old.secciones_fisicas)||1)!==Number(group.secciones);
    });
  }
  function captureFormSnapshot(){
    const snapshot={};
    for(const [name,value] of new FormData(form)){
      if(name!=='id_equipo')snapshot[name]=String(value);
    }
    snapshot.sede=String($('#sede').value||'');
    return snapshot;
  }
  function cloneDraftGroups(groups){
    return groups.map(group=>({
      id:Number(group.id),medio:String(group.medio),alcance:String(group.alcance),
      cantidad:Number(group.cantidad),secciones:Number(group.secciones)
    }));
  }
  function displayFieldValue(name,value){
    if(!value)return '(vacío)';
    if(name==='icono')return 'imagen seleccionada';
    const catalog={
      sede:data.sedes.find(item=>String(item.id_sede)===String(value))?.nombre_sede,
      id_piso:data.pisos.find(item=>String(item.id_piso)===String(value))?.numero_piso,
      id_tipo_equipo:data.tipos.find(item=>String(item.id_tipo_equipo)===String(value))?.nombre_tipo
    };
    const label=catalog[name]||String(value).replace(/\s+/g,' ').trim();
    return label.length>48?`${label.slice(0,45)}…`:label;
  }
  function getSaveChangeSummary(){
    if(!originalFormSnapshot)return {count:0,lines:[]};
    const changes=[];
    const currentForm=captureFormSnapshot();
    const fieldLabels={
      sede:'Sede',id_piso:'Piso',id_tipo_equipo:'Tipo de equipo',nombre_equipo:'Nombre',
      marca:'Marca',modelo:'Modelo',serial:'Serial',direccion_ip:'Dirección IP',
      observaciones:'Observaciones',icono:'Imagen'
    };
    Object.keys({...originalFormSnapshot,...currentForm}).forEach(name=>{
      if(originalFormSnapshot[name]===currentForm[name])return;
      const label=fieldLabels[name]||name;
      if(name==='icono'){
        changes.push(`${label}: cambiada`);
        return;
      }
      changes.push(`${label}: ${displayFieldValue(name,originalFormSnapshot[name])} → ${displayFieldValue(name,currentForm[name])}`);
    });

    const originalById=new Map(originalDraftGroups.map((group,index)=>[group.id,{group,index}]));
    const currentById=new Map(draftGroups.map((group,index)=>[Number(group.id),{group,index}]));
    const groupFields=[
      ['alcance','alcance'],['medio','medio físico'],['cantidad','cantidad de puertos'],['secciones','secciones']
    ];
    draftGroups.forEach((group,index)=>{
      const current={...group,id:Number(group.id)};
      const previous=originalById.get(current.id);
      if(!previous){
        changes.push(`Agregar grupo ${index+1} (${current.cantidad} puertos)`);
        return;
      }
      groupFields.forEach(([field,label])=>{
        const before=previous.group[field],after=current[field];
        if(String(before)===String(after))return;
        const beforeValue=field==='medio'?(before==='FIBRA'?'Fibra óptica':'Ethernet / UTP'):before;
        const afterValue=field==='medio'?(after==='FIBRA'?'Fibra óptica':'Ethernet / UTP'):after;
        changes.push(`Grupo ${index+1} · ${label}: ${beforeValue} → ${afterValue}`);
      });
    });
    originalDraftGroups.forEach((group,index)=>{
      if(!currentById.has(Number(group.id)))changes.push(`Eliminar grupo ${index+1} (${group.cantidad} puertos)`);
    });
    return {count:changes.length,lines:changes};
  }
  window.addEventListener('beforeunload',event=>{
    if(!getSaveChangeSummary().count)return;
    event.preventDefault();
    event.returnValue='';
  });
  function groupFieldChange(target){
    const groupId=Number(target.dataset.groupId),group=draftGroups.find(item=>Number(item.id)===groupId);
    if(!group)return;
    const field=target.dataset.field,oldValue=group[field];
    if(isFiberModule&&field==='secciones'){
      const sections=Number(target.value),quantity=sections*12;
      if(!Number.isInteger(sections)||sections<1||sections>42){target.value=oldValue;return;}
      if(quantity<Number(group.cantidad)&&!confirmPortRemoval(groupId,quantity,quantity)){
        target.value=oldValue;return;
      }
      if(quantity<Number(group.cantidad)){
        const existing=groupPortSets(ports).find(items=>Number(items[0].grupo_puerto)===groupId)||[];
        if(pendingEditPort&&existing.slice(quantity).some(port=>Number(port.id_puerto)===pendingEditPort.id))pendingEditPort=null;
      }
      group.medio='FIBRA';
      group.secciones=sections;
      group.cantidad=quantity;
    }else if(field==='cantidad'){
      const quantity=Number(target.value);
      if(!Number.isInteger(quantity)||quantity<1||quantity>128){target.value=oldValue;return;}
      if(quantity<Number(oldValue)&&!confirmPortRemoval(groupId,quantity,quantity)){
        target.value=oldValue;return;
      }
      group.cantidad=quantity;
      if(Number(group.secciones)>quantity)group.secciones=quantity;
    }else if(field==='secciones'){
      const sections=Number(target.value);
      if(!Number.isInteger(sections)||sections<1||sections>Number(group.cantidad)){target.value=oldValue;return;}
      group.secciones=sections;
    }else if(field==='medio'||field==='alcance'){
      group[field]=String(target.value).toUpperCase();
    }
    updatePortConfiguration(false);
  }
  $('#portGroupsEditor').addEventListener('change',event=>{
    if(event.target.matches('[data-action="group-field"]'))groupFieldChange(event.target);
  });
  $('#portGroupsEditor').addEventListener('click',event=>{
    const button=event.target.closest('[data-action="remove-group"]');
    if(!button)return;
    if(draftGroups.length<=1)return;
    const groupId=Number(button.dataset.groupId);
    const group=draftGroups.find(item=>Number(item.id)===groupId);
    if(!group||!confirmPortRemoval(groupId,0,0,true))return;
    draftGroups=draftGroups.filter(item=>Number(item.id)!==groupId);
    updatePortConfiguration();
  });
  $('#addPortGroup').addEventListener('click',()=>{
    const id=Math.max(0,...draftGroups.map(group=>Number(group.id)||0))+1;
    draftGroups.push({id,medio:isFiberModule?'FIBRA':'UTP',alcance:'LAN',cantidad:isFiberModule?12:8,secciones:1});
    updatePortConfiguration();
  });
  $('#portsBody').addEventListener('click',async event=>{
    const button=event.target.closest('button[data-action]');
    if(!button)return;
    const action=button.dataset.action,id=Number(button.dataset.id);
    if(action==='state-menu'){
      const options=button.nextElementSibling,open=options.hidden;
      $('#portsBody').querySelectorAll('.state-options').forEach(menu=>menu.hidden=true);
      $('#portsBody').querySelectorAll('[data-action="state-menu"]').forEach(toggle=>toggle.setAttribute('aria-expanded','false'));
      options.hidden=!open;button.setAttribute('aria-expanded',String(open));return;
    }
    try{
      if(action==='set-state'){
        const port=ports.find(item=>Number(item.id_puerto)===id);
        if(!port)return;
        if(isLinked(port)&&button.dataset.state!=='NO_DISPONIBLE'){alert('Primero quita el enlace de este puerto para asignarle otro estado.');return;}
        await post(moduleUrl('api/cambiar_estado_puerto.php'),{id_puerto:id,estado:button.dataset.state});
      }else if(action==='unlink'){
        if(!confirm('¿Eliminar el enlace guardado y liberar ambos puertos?'))return;
        await post(moduleUrl('api/eliminar_enlace_puerto.php'),{id_puerto:id});
      }else if(action==='edit-speed'){
        const speedMbps=await window.NetmapLinkSpeedPicker.choose({
          title:'Editar velocidad del enlace',
          label:'Selecciona la nueva velocidad para este enlace.',
          initial:Number(button.dataset.speed)||1000
        });
        if(speedMbps===null)return;
        await post(moduleUrl('api/actualizar_velocidad_enlace.php'),{id_enlace:id,velocidad_mbps:speedMbps});
        $('#linkMessage').textContent=`Velocidad del enlace actualizada a ${speedMbps} Mbps.`;
      }
      $('#portsBody').querySelectorAll('.state-options').forEach(menu=>menu.hidden=true);
      await loadPorts();
    }catch(error){alert(error.message);}
  });
  document.addEventListener('click',event=>{
    if(event.target.closest('#portsBody .state-action'))return;
    $('#portsBody').querySelectorAll('.state-options').forEach(menu=>menu.hidden=true);
    $('#portsBody').querySelectorAll('[data-action="state-menu"]').forEach(button=>button.setAttribute('aria-expanded','false'));
  });
  async function post(url,payload){
    const response=await fetch(url,{method:'POST',headers:{'Content-Type':'application/json',Accept:'application/json'},body:JSON.stringify(payload)});
    const text=await response.text();
    let result;
    try{result=JSON.parse(text);}catch{throw new Error(`El servidor devolvió una respuesta inválida (HTTP ${response.status}).`);}
    if(!response.ok||result.estado!=='ok'){
      const error=new Error(result.mensaje||'La operación falló.');
      error.status=response.status;error.data=result;throw error;
    }
    return result;
  }
  form.addEventListener('input',e=>{
    if(e.target.name==='serial'){const pos=e.target.selectionStart;e.target.value=e.target.value.toUpperCase();e.target.setSelectionRange(pos,pos);}
    else if(['nombre_equipo','marca','modelo'].includes(e.target.name)&&e.target.value){const pos=e.target.selectionStart;e.target.value=e.target.value.charAt(0).toUpperCase()+e.target.value.slice(1);e.target.setSelectionRange(pos,pos);}
    updateEquipmentSummary();
  });
  form.addEventListener('submit',async e=>{
    e.preventDefault();
    const changeSummary=getSaveChangeSummary();
    if(!changeSummary.count){
      $('#saveMessage').textContent='No hay cambios por guardar.';
      return;
    }
    const visibleChanges=changeSummary.lines.slice(0,12).map(line=>`• ${line}`).join('\n');
    const additionalChanges=changeSummary.count>12?`\n• …y ${changeSummary.count-12} cambios más.`:'';
    if(!confirm(`Se aplicarán ${changeSummary.count} cambios:\n\n${visibleChanges}${additionalChanges}\n\n¿Deseas guardar estos cambios?`)){
      $('#saveMessage').textContent='Guardado cancelado. No se aplicaron cambios.';
      return;
    }
    const payload=Object.fromEntries(new FormData(form));
    payload.id_equipo=Number(payload.id_equipo);payload.id_tipo_equipo=Number(payload.id_tipo_equipo);payload.id_piso=Number(payload.id_piso);
    payload.serial=String(payload.serial||'').toUpperCase();
    for(const key of ['nombre_equipo','marca','modelo'])if(payload[key])payload[key]=payload[key].charAt(0).toUpperCase()+payload[key].slice(1);
    payload.grupos_puertos=draftGroups.map(group=>({
      id:Number(group.id),cantidad:Number(group.cantidad),secciones:Number(group.secciones),
      alcance:group.alcance,medio:group.medio
    }));
    payload.enlaces_confirmados=[];
    const saveButton=form.querySelector('button[type="submit"]');
    saveButton.disabled=true;
    $('#saveMessage').textContent='Guardando datos y grupos de puertos…';
    try{
      let result;
      for(let attempt=0;attempt<3;attempt++){
        try{result=await post(moduleUrl('api/actualizar_equipo_edicion.php'),payload);break;}
        catch(error){
          const affected=error.data?.enlaces_afectados;
          if(error.status!==409||!Array.isArray(affected)||!affected.length||attempt===2)throw error;
          const details=affected.map(link=>`• ${link.equipo}, puerto ${link.puerto}: ${link.motivo}`).join('\\n');
          if(!confirm(`${error.message}\\n\\n${details}\\n\\n¿Confirmas eliminar estos enlaces y guardar los cambios?`)) {
            $('#saveMessage').textContent='Cambios cancelados.';
            return;
          }
          payload.enlaces_confirmados=affected.map(link=>Number(link.id));
        }
      }
      $('#saveMessage').textContent=`${result.mensaje||'Guardado correctamente.'} Se aplicaron ${changeSummary.count} cambios.`;
      const old=data.equipos.find(item=>Number(item.id_equipo)===currentId);
      const {grupos_puertos,enlaces_confirmados,...equipmentFields}=payload;
      Object.assign(old,equipmentFields,{
        id_sede:Number($('#sede').value),
        nombre_sede:$('#sede').selectedOptions[0]?.textContent||'',
        numero_piso:$('#piso').selectedOptions[0]?.textContent||'',
        ruta_icono:data.tipos.find(item=>Number(item.id_tipo_equipo)===Number(payload.id_tipo_equipo))?.ruta_icono||''
      });
      $('#pageTitle').textContent='Editar: '+payload.nombre_equipo;
      $('#selectedEquipment').textContent=`Equipo seleccionado: ${payload.nombre_equipo} · ${$('#sede').selectedOptions[0]?.textContent||'Sin sede'} · ${floorLabel($('#piso').selectedOptions[0]?.textContent)}`;
      selectedTarget=null;pendingEditPort=null;
      $('#targetEquipmentSearch').value='';
      $('#targetEquipmentPorts').innerHTML='';
      $('#linkMessage').textContent='';
      originalFormSnapshot=captureFormSnapshot();
      originalDraftGroups=cloneDraftGroups(draftGroups);
      await loadPorts(true);
      originalDraftGroups=cloneDraftGroups(draftGroups);
    }catch(error){$('#saveMessage').textContent=error.message;alert(error.message);}
    finally{saveButton.disabled=false;}
  });
  $('#editScrollPorts').addEventListener('click',()=>$('#portsAnchor').scrollIntoView({behavior:'smooth',block:'start'}));
  $('#editScrollState').addEventListener('click',()=>{
    $('#portsAnchor').scrollIntoView({behavior:'smooth',block:'start'});
    const stateButtons=[...$('#portsBody').querySelectorAll('[data-action="state-menu"]')];
    const target=stateButtons.find(button=>{
      const number=button.closest('tr')?.cells[0]?.textContent.trim();
      const port=ports.find(item=>String(item.numero_puerto)===number);
      return port&&!isLinked(port);
    })||stateButtons[0];
    if(target)window.setTimeout(()=>{if(target.isConnected){target.click();target.focus();}},350);
  });
  $('#editScrollTop').addEventListener('click',()=>$('#editor').scrollIntoView({behavior:'smooth',block:'start'}));
  $('#editScrollLinks').addEventListener('click',()=>{
    $('#existingLinkMenu').open=true;
    $('#existingLinkMenu').scrollIntoView({behavior:'smooth',block:'start'});
  });
  populatePickerFilters('equipment',renderEquipmentSearch);
  populatePickerFilters('target',renderTargetEquipmentSearch);
  renderEquipmentSearch();
  // Respeta el equipo enviado desde el listado mediante ?id=...
  const initialId = Number(data.equipoInicial) || 0;
  if (initialId && data.equipos.some(item => Number(item.id_equipo) === initialId)) {
    loadEquipment(initialId);
  }
})();
