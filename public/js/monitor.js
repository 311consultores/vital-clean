// Monitoreo de uso del sistema (equivalente interno a Hotjar, portado del
// mismo diseño que usa CRM-FDR): registra la sesión de cada usuario para ver
// cómo se usa el sistema y dónde falla.
//   - grabación de la pantalla (rrweb) con los campos de texto enmascarados
//   - clics (mapa de calor), clics de enojo (rage), clics sin respuesta
//   - profundidad de scroll y tiempo activo por página
//   - errores de JavaScript, errores y lentitud de las llamadas al servidor
//   - acciones que modifican datos (para detectar malas prácticas)
// Lo carga layouts/app.blade.php en cada pantalla autenticada. No corre en
// el login ni en el propio panel de monitoreo (ver window.__VC_MONITOREO_OFF__).
(function () {
    'use strict';
    if (window.top !== window.self) return;
    if (window.__VC_MONITOREO_OFF__) return;
    if (window.__VC_MONITOR__) return;
    window.__VC_MONITOR__ = true;

    const usuarioId = window.__VC_USUARIO__ ? window.__VC_USUARIO__.id : null;
    if (!usuarioId) return;
    const csrf = (document.querySelector('meta[name="csrf-token"]') || {}).content || '';

    const API = '/api/monitor/lote';
    const LIMITE_RR = 7000; // eventos de grabación por página
    const MAX_GRABACION_MS = 25 * 60 * 1000;
    const IDLE_SESION_MS = 30 * 60 * 1000;
    const ahora = () => Date.now();
    const f0 = window.fetch.bind(window);
    const uid = () => (window.crypto && crypto.randomUUID ? crypto.randomUUID().replace(/-/g, '').slice(0, 24) : ahora().toString(36) + Math.random().toString(36).slice(2, 12));

    // ---- sesión (por pestaña, caduca a los 30 min sin actividad) y página vista ----
    // La sesión es de UN usuario: si en la misma pestaña se entra con otra
    // cuenta se abre una sesión nueva (si no, el servidor rechaza el lote
    // con 403 "sesion_ajena").
    let sid, pv = 1;
    try {
        const g = JSON.parse(sessionStorage.getItem('mon_s') || 'null');
        if (g && g.u === usuarioId && ahora() - g.ult < IDLE_SESION_MS) { sid = g.id; pv = g.pv + 1; } else sid = uid();
        sessionStorage.setItem('mon_s', JSON.stringify({ id: sid, pv, ult: ahora(), u: usuarioId }));
    } catch (e) { sid = uid(); }
    const tocarSesion = () => { try { sessionStorage.setItem('mon_s', JSON.stringify({ id: sid, pv, ult: ahora(), u: usuarioId })); } catch (e) {} };

    const pagina = window.__VC_RUTA__ || 'desconocida';
    const disp = () => (window.innerWidth <= 700 ? 'movil' : 'escritorio');
    const dispositivo = disp();
    const ua = navigator.userAgent;
    const so = /iPhone|iPad/.test(ua) ? 'iOS' : /Android/.test(ua) ? 'Android' : /Windows/.test(ua) ? 'Windows' : /Mac OS/.test(ua) ? 'macOS' : /Linux/.test(ua) ? 'Linux' : 'otro';
    const nav = /Edg\//.test(ua) ? 'Edge' : /Firefox\//.test(ua) ? 'Firefox' : /Chrome\//.test(ua) ? 'Chrome' : /Safari\//.test(ua) ? 'Safari' : 'otro';
    const navegador = `${nav} · ${so}`;
    const pantalla = `${screen.width}x${screen.height}`;

    const ev = [];
    let rr = [];
    let seq = 0, totalRr = 0, mut = 0, red = 0, maxScroll = 0;
    const t0 = ahora();
    let activoSeg = 0, ultimaActividad = 0;

    const reg = (tipo, extra) => { ev.push(Object.assign({ tipo, ts: ahora() }, extra || {})); };
    const corto = (s, n) => String(s == null ? '' : s).replace(/\s+/g, ' ').trim().slice(0, n);
    const alto = () => Math.max(document.documentElement.scrollHeight, document.body ? document.body.scrollHeight : 0, 1);
    const ancho = () => Math.max(document.documentElement.scrollWidth, window.innerWidth, 1);

    reg('pv', { detalle: `${window.innerWidth}x${window.innerHeight}`, txt: corto(document.title, 60) });

    // ---- selector corto y etiqueta del elemento (sin datos de clientes) ----
    function selector(el) {
        const partes = [];
        let n = el;
        for (let i = 0; i < 3 && n && n.nodeType === 1 && n !== document.body; i++) {
            let s = n.tagName.toLowerCase();
            if (n.id && !/\d{3,}/.test(n.id)) { partes.unshift(s + '#' + n.id); break; }
            const cls = Array.from(n.classList).filter((c) => !/^(activo|activa|mostrar|selected|on|hecho|cerrada)$/.test(c) && !/\d/.test(c)).slice(0, 2);
            if (cls.length) s += '.' + cls.join('.');
            partes.unshift(s);
            n = n.parentElement;
        }
        return partes.join(' > ').slice(0, 160);
    }
    const INTERACTIVO = 'button,a[href],[role=button],summary,select,input,label,textarea,.card,[onclick]';
    function etiqueta(el) {
        const b = el.closest && el.closest('button,a[href],[role=button],summary,.btn');
        if (!b || b.closest('.mon-oculto')) return '';
        return corto(b.getAttribute('aria-label') || b.title || b.textContent, 40).replace(/\d{4,}/g, '#');
    }

    // ---- contadores para detectar clics sin respuesta ----
    try { new MutationObserver(() => { mut++; }).observe(document.documentElement, { childList: true, subtree: true, attributes: true, characterData: true }); } catch (e) {}
    const wo = window.open;
    window.open = function () { red++; return wo.apply(this, arguments); };

    // ---- clics: mapa de calor, clics de enojo, clics muertos ----
    let recientes = [];
    document.addEventListener('click', (e) => {
        const el = e.target && e.target.nodeType === 1 ? e.target : e.target && e.target.parentElement;
        if (!el) return;
        actividad();
        const x = Math.max(0, Math.min(1000, Math.round((e.pageX / ancho()) * 1000)));
        const y = Math.max(0, Math.round(e.pageY));
        const datos = { x, y, sel: selector(el), txt: etiqueta(el), detalle: String(ancho()) };
        reg('clic', datos);
        const t = ahora();
        recientes = recientes.filter((c) => t - c.t < 1000);
        recientes.push({ t, px: e.pageX, py: e.pageY });
        const cerca = recientes.filter((c) => Math.abs(c.px - e.pageX) < 40 && Math.abs(c.py - e.pageY) < 40);
        if (cerca.length >= 3) { reg('rage', datos); recientes = []; }
        // Clic muerto: elemento que parece accionable y no provocó nada.
        let interactivo = el.closest(INTERACTIVO);
        let cursor = '';
        try { cursor = getComputedStyle(el).cursor; } catch (er) {}
        if (interactivo && interactivo.matches('input,select,textarea,label')) interactivo = null;
        if ((interactivo || cursor === 'pointer') && !(interactivo && interactivo.disabled)) {
            const m0 = mut, r0 = red, h0 = location.href;
            setTimeout(() => { if (mut === m0 && red === r0 && location.href === h0 && !document.hidden) reg('muerto', datos); }, 700);
        }
    }, true);

    // ---- scroll y tiempo activo ----
    function calcularScroll() {
        const p = Math.round(((window.scrollY + window.innerHeight) / alto()) * 100);
        if (p > maxScroll) maxScroll = Math.min(100, p);
    }
    let tScroll = 0;
    window.addEventListener('scroll', () => { actividad(); if (ahora() - tScroll > 250) { tScroll = ahora(); calcularScroll(); } }, { passive: true });
    function actividad() { ultimaActividad = ahora(); }
    ['mousemove', 'keydown', 'touchstart', 'wheel'].forEach((n) => window.addEventListener(n, actividad, { passive: true, capture: true }));
    setInterval(() => { if (!document.hidden && ahora() - ultimaActividad < 5000) activoSeg++; }, 1000);
    calcularScroll();

    // ---- errores de JavaScript ----
    window.addEventListener('error', (e) => {
        if (!e.message) return;
        const donde = (e.filename || '').split('/').pop() + ':' + e.lineno + ':' + e.colno;
        reg('error_js', { clave: corto(e.message, 190), detalle: corto(donde + ' ' + ((e.error && e.error.stack) || ''), 480) });
    });
    window.addEventListener('unhandledrejection', (e) => {
        const r = e.reason;
        reg('error_js', { clave: corto('Promesa rechazada: ' + ((r && r.message) || r), 190), detalle: corto((r && r.stack) || '', 480) });
    });

    // ---- llamadas al servidor: errores, lentitud y acciones que modifican datos ----
    function normalizar(url) {
        let p;
        try { p = new URL(url, location.origin).pathname; } catch (e) { p = String(url).split('?')[0]; }
        return p.replace(/\/\d+/g, '/:id');
    }
    window.fetch = async function (input, init) {
        const url = typeof input === 'string' ? input : (input && input.url) || '';
        if (url.indexOf('/api/monitor/') !== -1) return f0(input, init);
        const metodo = ((init && init.method) || (input && input.method) || 'GET').toUpperCase();
        const ruta = normalizar(url);
        const inicio = ahora();
        red++;
        try {
            const r = await f0(input, init);
            const ms = ahora() - inicio;
            if (r.status >= 400) {
                reg('error_red', { clave: `${metodo} ${ruta} ${r.status}`, estado: r.status, ms });
            } else {
                if (metodo !== 'GET') reg('accion', { clave: `${metodo} ${ruta}`, estado: r.status, ms });
                if (ms > 3000) reg('lento', { clave: `${metodo} ${ruta}`, ms });
            }
            return r;
        } catch (err) {
            reg('error_red', { clave: `${metodo} ${ruta} sin_respuesta`, estado: 0, ms: ahora() - inicio, detalle: corto((err && err.message) || err, 120) });
            throw err;
        }
    };

    // ---- envíos de formularios clásicos (la mayoría de las acciones en esta
    // app son <form method=POST>, no fetch) ----
    document.addEventListener('submit', (e) => {
        const form = e.target;
        if (!form || form.tagName !== 'FORM' || form.classList.contains('mon-oculto')) return;
        const metodoOculto = form.querySelector('input[name="_method"]');
        const metodo = (metodoOculto ? metodoOculto.value : form.method || 'GET').toUpperCase();
        if (metodo === 'GET') return;
        reg('accion', { clave: `${metodo} ${normalizar(form.action || location.href)}` });
    }, true);

    // ---- grabación de pantalla (rrweb, campos enmascarados) ----
    let detener = null;
    function iniciarGrabacion() {
        if (!window.rrweb || !window.rrweb.record) return;
        try {
            detener = window.rrweb.record({
                emit(e) {
                    if (totalRr >= LIMITE_RR || ahora() - t0 > MAX_GRABACION_MS) { if (detener) { detener(); detener = null; } return; }
                    totalRr++; rr.push(e);
                },
                maskAllInputs: true,
                blockClass: 'mon-oculto',
                inlineStylesheet: true,
                slimDOMOptions: 'all',
                sampling: { mousemove: 80, scroll: 150, input: 'last' },
                checkoutEveryNms: 5 * 60 * 1000,
            });
        } catch (e) {}
    }
    const s = document.createElement('script');
    s.src = '/vendor/rrweb.min.js';
    s.async = true;
    s.onload = iniciarGrabacion;
    document.head.appendChild(s);

    // ---- envío por lotes ----
    let apagado = false;
    function enviar(salida) {
        if (apagado) return;
        calcularScroll();
        if (salida) {
            reg('scroll', { estado: maxScroll });
            reg('salida', { ms: Math.min(ahora() - t0, 2147483000), estado: activoSeg });
        }
        if (!ev.length && !rr.length) return;
        const cuerpo = JSON.stringify({ sid, pv, pagina, disp: dispositivo, nav: navegador, pan: pantalla, seq: seq++, ev: ev.splice(0), rr: rr.splice(0) });
        tocarSesion();
        f0(API, { method: 'POST', headers: { 'Content-Type': 'application/json', 'X-CSRF-TOKEN': csrf }, body: cuerpo, keepalive: cuerpo.length < 60000, credentials: 'same-origin' })
            .then((r) => r.json()).then((j) => { if (j && j.off) { apagado = true; if (detener) { detener(); detener = null; } } }).catch(() => {});
    }
    setInterval(() => enviar(false), 4000);
    document.addEventListener('visibilitychange', () => { if (document.hidden) enviar(true); });
    window.addEventListener('pagehide', () => enviar(true));
})();
