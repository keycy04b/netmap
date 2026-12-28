(() => {
    'use strict';

    const moduleKey = new URLSearchParams(location.search).get('modulo') === 'fibra' ? 'fibra' : 'red';
    window.netmapModuleKey = moduleKey;
    document.body.classList.toggle('fiber-module', moduleKey === 'fibra');
    window.netmapModuleUrl = path => {
        const url = new URL(path, location.href);
        if (moduleKey === 'fibra' && url.origin === location.origin) {
            url.searchParams.set('modulo', 'fibra');
        }
        return url.pathname + url.search + url.hash;
    };

    const links = [
        ['Inicio', 'index.php'],
        ['Topología', 'topologia.php'],
        ['Inventario', 'equipos_lista.php'],
        ['Registrar', 'equipos_agregar.php'],
        ['Editar puertos', 'equipos_editar_puertos.php'],
        ['Ubicaciones', 'ubicaciones.php'],
        ['Tipos y presets', 'ajustes_presets.html'],
        ['Mis módulos', 'modulos.php'],
        ['Notificaciones', 'auditoria_usuario.php'],
        ['Mi cuenta', 'cuenta.php']
    ];

    const init = () => {
        let nav = document.querySelector('.netmap-nav');

        if (!nav) {
            nav = document.querySelector('header') || document.createElement('nav');
            nav.className = 'netmap-nav';
            nav.setAttribute('aria-label', 'Navegación principal');

            if (!nav.parentElement) {
                document.body.prepend(nav);
            }
        }

        const currentPage = location.pathname.split('/').pop() || 'index.php';

        nav.innerHTML =
            '<a class="brand" href="' + window.netmapModuleUrl('index.php') + '">◈ NetMap</a>' +
            links.map(([label, url]) => {
                const active = currentPage === url ? ' aria-current="page"' : '';
                const target = ['modulos.php', 'auditoria_usuario.php', 'cuenta.php'].includes(url)
                    ? url
                    : window.netmapModuleUrl(url);
                return '<a href="' + target + '"' + active + '>' + label + '</a>';
            }).join('') +
            '<span class="spacer"></span>' +
            '<button type="button" id="netmapThemeToggle">☾ Modo oscuro</button>' +
            '<form class="netmap-logout" method="post" action="logout.php">' +
            '<input type="hidden" name="csrf_token" value="">' +
            '<button type="submit">Salir</button>' +
            '</form>';

        const logoutForm = nav.querySelector('.netmap-logout');
        logoutForm.addEventListener('submit', async event => {
            event.preventDefault();
            const button = logoutForm.querySelector('button');
            button.disabled = true;
            button.textContent = 'Cerrando…';
            try {
                const response = await fetch(window.netmapModuleUrl('api/logout_token.php'), {
                    headers: {Accept: 'application/json'}
                });
                const result = await response.json();
                if (!response.ok || result.estado !== 'ok' || !result.csrf_token) {
                    throw new Error(result.mensaje || 'No se pudo validar el cierre de sesión.');
                }
                logoutForm.elements.csrf_token.value = result.csrf_token;
                HTMLFormElement.prototype.submit.call(logoutForm);
            } catch (error) {
                button.disabled = false;
                button.textContent = 'Salir';
                alert(error.message);
            }
        });

        const key = 'netmap-theme';

        const apply = dark => {
            document.documentElement.classList.toggle('netmap-dark', dark);
            document.body.classList.toggle('theme-light', !dark);

            const button = document.getElementById('netmapThemeToggle');
            if (button) {
                button.textContent = dark ? '☀ Modo claro' : '☾ Modo oscuro';
                button.setAttribute('aria-pressed', String(dark));
            }
        };

        let dark = true;

        try {
            const savedTheme = localStorage.getItem(key);
            if (savedTheme !== null) {
                dark = savedTheme === 'dark';
            }
        } catch (_) {}

        apply(dark);

        document.getElementById('netmapThemeToggle')?.addEventListener('click', () => {
            dark = !document.documentElement.classList.contains('netmap-dark');
            apply(dark);

            try {
                localStorage.setItem(key, dark ? 'dark' : 'light');
            } catch (_) {}
        });

        document.addEventListener('input', event => {
            const field = event.target;
            if (!field.matches('[name="observaciones"], #observaciones')) return;
            const match = field.value.match(/\S/u);
            if (!match) return;
            const offset = match.index;
            const first = Array.from(field.value.slice(offset))[0];
            const upper = first.toLocaleUpperCase('es');
            if (first === upper) return;
            const start = field.selectionStart;
            const end = field.selectionEnd;
            field.value = field.value.slice(0, offset) + upper + field.value.slice(offset + first.length);
            field.setSelectionRange(start, end);
        });
    };

    if (document.readyState === 'loading') {
        document.addEventListener('DOMContentLoaded', init);
    } else {
        init();
    }
})();
