(() => {
    'use strict';

    let dialog = null;
    let resolveSelection = null;

    function finishSelection(value) {
        if (!resolveSelection || !dialog) return;
        const resolve = resolveSelection;
        resolveSelection = null;
        dialog.close();
        resolve(value);
    }

    function createDialog() {
        const element = document.createElement('dialog');
        element.className = 'netmap-speed-dialog';
        element.setAttribute('aria-labelledby', 'linkSpeedTitle');
        element.innerHTML = `
            <form class="netmap-speed-picker-form">
                <h2 id="linkSpeedTitle">Velocidad del enlace</h2>
                <p>Selecciona una de las velocidades disponibles.</p>
                <label for="linkSpeedSelect">Velocidad</label>
                <select id="linkSpeedSelect" name="velocidad_mbps">
                    <option value="10">10 Mbps</option>
                    <option value="100">100 Mbps</option>
                    <option value="1000" selected>1000 Mbps</option>
                </select>
                <div class="netmap-speed-actions">
                    <button type="button" data-cancel-speed>Cancelar</button>
                    <button type="submit" class="primary">Usar velocidad</button>
                </div>
            </form>`;
        document.body.appendChild(element);

        element.querySelector('form').addEventListener('submit', event => {
            event.preventDefault();
            const selected = element.querySelector('select').value;
            finishSelection(selected === '' ? 'unset' : Number(selected));
        });
        element.querySelector('[data-cancel-speed]').addEventListener('click', () => finishSelection(null));
        element.addEventListener('cancel', event => {
            event.preventDefault();
            finishSelection(null);
        });

        return element;
    }

    window.NetmapLinkSpeedPicker = {
        choose(settings = {}) {
            if (resolveSelection) return Promise.resolve(null);
            dialog ||= createDialog();
            const title = settings.title || 'Velocidad del enlace';
            const label = settings.label || 'Selecciona una de las velocidades disponibles.';
            const select = dialog.querySelector('select');
            dialog.querySelector('h2').textContent = title;
            dialog.querySelector('p').textContent = label;
            select.innerHTML = (settings.allowUnset ? '<option value="">Sin especificar</option>' : '') +
                '<option value="10">10 Mbps</option><option value="100">100 Mbps</option>' +
                '<option value="1000">1000 Mbps</option>';
            select.value = settings.initial == null
                ? (settings.allowUnset ? '' : '1000')
                : String(settings.initial);
            if (!select.value) select.value = settings.allowUnset ? '' : '1000';
            return new Promise(resolve => {
                resolveSelection = resolve;
                dialog.showModal();
                dialog.querySelector('select').focus();
            });
        }
    };
})();
