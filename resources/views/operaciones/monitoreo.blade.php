@extends('layouts.app')

@section('title', 'Vital Clean — Monitoreo de Uso')

@section('content')
    <div class="page-header"><h1>Monitoreo de Uso</h1></div>

    <link rel="stylesheet" href="{{ asset('vendor/rrweb.min.css') }}">

    <style>
        .mon-tabs { display: flex; gap: .5rem; overflow-x: auto; margin-bottom: 1rem; }
        .mon-tab { padding: .5rem 1rem; border-radius: 999px; border: 1.5px solid #d1d5db; background: #fff; color: var(--texto); font-size: .85rem; font-weight: 600; cursor: pointer; white-space: nowrap; }
        .mon-tab.activa { background: var(--azul); border-color: var(--azul); color: #fff; }
        .mon-filtros { display: flex; flex-wrap: wrap; gap: .5rem; align-items: center; margin-bottom: 1rem; }
        .mon-chip { padding: .4rem .8rem; border-radius: 999px; border: 1.5px solid #d1d5db; background: #fff; color: var(--texto); font-size: .8rem; font-weight: 600; cursor: pointer; }
        .mon-chip.activa { background: var(--texto); border-color: var(--texto); color: #fff; }
        .mon-filtros select, .mon-filtros input[type=date] { padding: .4rem .6rem; border-radius: .5rem; border: 1.5px solid #d1d5db; font-size: .85rem; }
        .mon-tarjetas { display: grid; grid-template-columns: repeat(auto-fit, minmax(160px, 1fr)); gap: .75rem; margin-bottom: 1.25rem; }
        .mon-tarjeta { background: #fff; border: 1px solid #e5e7eb; border-radius: .85rem; padding: .9rem 1rem; }
        .mon-tarjeta .t { font-size: .68rem; text-transform: uppercase; letter-spacing: .05em; color: #6b7280; font-weight: 700; }
        .mon-tarjeta .v { font-size: 1.5rem; font-weight: 800; margin-top: .2rem; }
        .mon-tarjeta .s { font-size: .75rem; color: #6b7280; margin-top: .1rem; }
        .mon-tarjeta.mal .v { color: var(--rojo); }
        .mon-sec { font-size: .95rem; margin: 1.25rem 0 .5rem; color: var(--azul); }
        .mon-pill { display: inline-block; padding: .1rem .55rem; border-radius: 999px; font-size: .68rem; font-weight: 700; background: #eee; color: #444; margin-right: .2rem; white-space: nowrap; }
        .mon-pill.alta { background: #fdecea; color: var(--rojo); }
        .mon-pill.media { background: #fef3cd; color: #8a5a0a; }
        .mon-pill.info { background: #dcebf8; color: #1d5a8c; }
        .mon-pill.cat { background: #efe9e2; color: #4b4238; }
        .mon-hallazgo { background: #fff; border: 1px solid #e5e7eb; border-radius: .75rem; padding: .75rem .9rem; display: grid; grid-template-columns: 1fr auto; gap: .3rem .9rem; margin-bottom: .6rem; align-items: start; }
        .mon-hallazgo .tit { font-weight: 600; font-size: .9rem; }
        .mon-hallazgo .det { font-size: .78rem; color: #6b7280; margin-top: .1rem; word-break: break-word; }
        .mon-hallazgo .meta { font-size: .75rem; color: #6b7280; margin-top: .2rem; }
        .mon-barra { height: .5rem; border-radius: 999px; background: var(--azul); min-width: 2px; }
        .mon-vacio { padding: 1.3rem 1rem; color: #6b7280; font-size: .85rem; text-align: center; }
        .mon-aviso { font-size: .75rem; color: #6b7280; background: #efe9e2; border-radius: .6rem; padding: .6rem .8rem; margin-top: .5rem; }
        .mon-click { cursor: pointer; }
        .mon-click:hover td { background: #faf6f2; }
        .mon-mono { font-family: ui-monospace, Consolas, monospace; font-size: .72rem; word-break: break-word; }

        .mon-modal-fondo { display: none; position: fixed; inset: 0; background: rgba(0,0,0,.6); z-index: 100; overflow: auto; padding: 1.25rem .85rem; }
        .mon-modal-fondo.mostrar { display: block; }
        .mon-modal { background: var(--gris-claro); border-radius: 1rem; max-width: 1180px; margin: 0 auto; padding: 1rem; }
        .mon-re-cab { display: flex; align-items: center; gap: .6rem; margin-bottom: .6rem; flex-wrap: wrap; }
        .mon-re-cab h3 { margin: 0; font-size: .95rem; }
        .mon-re-cab .sub { color: #6b7280; font-size: .78rem; }
        .mon-re-pv { display: flex; gap: .4rem; flex-wrap: wrap; margin-bottom: .6rem; }
        .mon-re-cuerpo { display: grid; grid-template-columns: minmax(0,1fr) 320px; gap: .85rem; align-items: start; }
        .mon-re-stage { background: #fff; border: 1px solid #e5e7eb; border-radius: .6rem; overflow: hidden; position: relative; min-height: 200px; }
        .mon-re-stage .replayer-wrapper { transform-origin: top left; }
        .mon-re-msg { padding: 2.5rem 1.25rem; text-align: center; color: #6b7280; font-size: .8rem; }
        .mon-re-controles { display: flex; align-items: center; gap: .6rem; margin-top: .6rem; }
        .mon-re-controles input[type=range] { flex: 1; }
        .mon-re-tiempo { font-family: ui-monospace, Consolas, monospace; font-size: .72rem; color: #6b7280; min-width: 92px; text-align: right; }
        .mon-re-lista { background: #fff; border: 1px solid #e5e7eb; border-radius: .6rem; max-height: 560px; overflow: auto; }
        .mon-re-ev { display: grid; grid-template-columns: 44px 1fr; gap: .5rem; padding: .4rem .6rem; border-bottom: 1px solid #f3f4f6; font-size: .72rem; cursor: pointer; }
        .mon-re-ev:hover { background: #faf6f2; }
        .mon-re-ev.mal { background: #fff3f0; } .mon-re-ev.aviso { background: #fff9ec; }

        .mon-mapa-layout { display: grid; grid-template-columns: minmax(0,1fr) 300px; gap: .85rem; align-items: start; }
        .mon-mapa-marco { background: #fff; border: 1px solid #e5e7eb; border-radius: .6rem; overflow: hidden; position: relative; }
        .mon-mapa-interno { position: relative; transform-origin: top left; }
        .mon-mapa-interno iframe { border: 0; display: block; background: #fff; }
        .mon-mapa-interno canvas { position: absolute; left: 0; top: 0; pointer-events: none; }
        .mon-prof-fila { display: grid; grid-template-columns: 44px 1fr 40px; gap: .5rem; align-items: center; font-size: .72rem; margin-bottom: .3rem; }
        .mon-prof-pista { height: .5rem; border-radius: 999px; background: #e6e8ec; overflow: hidden; } .mon-prof-pista > i { display: block; height: 100%; background: var(--azul); }
        .mon-panel-lado { background: #fff; border: 1px solid #e5e7eb; border-radius: .75rem; padding: .85rem; margin-bottom: .75rem; }
        .mon-panel-lado h3 { margin: 0 0 .5rem; font-size: .8rem; }
        @media (max-width: 860px) {
            .mon-re-cuerpo, .mon-mapa-layout { grid-template-columns: 1fr; }
        }
    </style>

    <div class="mon-tabs" id="monTabs"></div>
    <div class="mon-filtros" id="monFiltros"></div>
    <section id="monVista"></section>
    <div class="mon-modal-fondo" id="monModal"><div class="mon-modal" id="monReCuerpo"></div></div>

    <script src="{{ asset('vendor/rrweb.min.js') }}"></script>
    <script>
    (function () {
        const RUTAS = {
            resumen: "{{ route('operaciones.monitoreo.resumen') }}",
            sesiones: "{{ route('operaciones.monitoreo.sesiones') }}",
            sesion: "{{ url('/operaciones/monitoreo/sesiones') }}",
            mapa: "{{ route('operaciones.monitoreo.mapa') }}",
            errores: "{{ route('operaciones.monitoreo.errores') }}",
            acciones: "{{ route('operaciones.monitoreo.acciones') }}",
        };
        @php
            $__monPaginas = [
                ['operaciones.dashboard', 'Panel de Operaciones'],
                ['planta.buscar', 'Auditoría de Planta'],
                ['produccion.buscar', 'Control de Producción'],
                ['entrega.buscar', 'Cierre de Entrega'],
                ['vendedor.home', 'Inicio Vendedor'],
                ['vendedor.recoleccion.create', 'Nuevo Pedido'],
                ['vendedor.pedidos.index', 'Mis Pedidos'],
                ['operaciones.clientes.index', 'Clientes'],
                ['operaciones.usuarios.index', 'Usuarios'],
            ];
            $__monUrlPagina = collect($__monPaginas)->mapWithKeys(fn ($p) => [$p[0] => route($p[0])]);
        @endphp
        const PAGINAS = @json($__monPaginas);
        const URL_PAGINA = @json($__monUrlPagina);

        const $ = (id) => document.getElementById(id);
        const esc = (s) => String(s == null ? '' : s).replace(/[&<>"']/g, (c) => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c]));
        const api = (u) => fetch(u, { credentials: 'same-origin' });

        const p2 = (n) => String(n).padStart(2, '0');
        const ymd = (d) => `${d.getFullYear()}-${p2(d.getMonth() + 1)}-${p2(d.getDate())}`;
        const sumar = (d, n) => { const x = new Date(d); x.setDate(x.getDate() + n); return x; };
        const dur = (s) => { s = Math.round(s || 0); if (s < 60) return `${s} s`; const m = Math.floor(s / 60); return m < 60 ? `${m} min ${s % 60} s` : `${Math.floor(m / 60)} h ${m % 60} min`; };
        const cuando = (f) => new Date(f.replace(' ', 'T')).toLocaleString('es-MX', { day: '2-digit', month: 'short', hour: '2-digit', minute: '2-digit' });
        const num = (n) => Number(n || 0).toLocaleString('es-MX');

        const PRESETS = [['hoy', 'Hoy'], ['7', '7 días'], ['30', '30 días']];
        function rangoPreset(k) {
            const hoy = new Date();
            if (k === 'hoy') return { desde: ymd(hoy), hasta: ymd(hoy) };
            if (k === '7') return { desde: ymd(sumar(hoy, -6)), hasta: ymd(hoy) };
            return { desde: ymd(sumar(hoy, -29)), hasta: ymd(hoy) };
        }
        const E = { tab: 'resumen', preset: '7', con: '', usuario: '', errTipo: 'js', mapaPag: PAGINAS[0][0], mapaDisp: 'escritorio' };
        Object.assign(E, rangoPreset('7'));
        const qs = () => `desde=${encodeURIComponent(E.desde)}&hasta=${encodeURIComponent(E.hasta)}`;

        const TABS = [['resumen', 'Resumen'], ['sesiones', 'Sesiones grabadas'], ['mapa', 'Mapas de calor'], ['errores', 'Errores'], ['acciones', 'Acciones']];
        const CAT = { error: 'Error', uso: 'Uso', ux: 'Experiencia', rendimiento: 'Rendimiento', control: 'Control' };
        const SEV = { alta: 'Alto', media: 'Medio', info: 'Info' };

        function pintarTabs() {
            $('monTabs').innerHTML = TABS.map(([k, t]) => `<button type="button" class="mon-tab ${E.tab === k ? 'activa' : ''}" data-tab="${k}">${t}</button>`).join('');
            $('monTabs').querySelectorAll('[data-tab]').forEach((b) => b.addEventListener('click', () => { E.tab = b.dataset.tab; if (E.tab !== 'sesiones') E.usuario = ''; render(); }));
        }
        function pintarFiltros() {
            $('monFiltros').innerHTML = `
                ${PRESETS.map(([k, t]) => `<button type="button" class="mon-chip ${E.preset === k ? 'activa' : ''}" data-preset="${k}">${t}</button>`).join('')}
                <input type="date" id="fDesde" value="${E.desde.slice(0, 10)}"><span style="color:#6b7280">a</span><input type="date" id="fHasta" value="${E.hasta.slice(0, 10)}">`;
            $('monFiltros').querySelectorAll('[data-preset]').forEach((b) => b.addEventListener('click', () => { E.preset = b.dataset.preset; Object.assign(E, rangoPreset(E.preset)); render(); }));
            const cambio = () => { E.preset = 'custom'; E.desde = $('fDesde').value || E.desde; E.hasta = $('fHasta').value || E.hasta; render(); };
            $('fDesde').addEventListener('change', cambio); $('fHasta').addEventListener('change', cambio);
        }
        async function render() {
            pintarTabs(); pintarFiltros();
            $('monVista').innerHTML = `<div class="mon-vacio">Cargando…</div>`;
            try {
                if (E.tab === 'resumen') await vistaResumen();
                else if (E.tab === 'sesiones') await vistaSesiones();
                else if (E.tab === 'mapa') await vistaMapa();
                else if (E.tab === 'errores') await vistaErrores();
                else await vistaAcciones();
            } catch (e) {
                $('monVista').innerHTML = `<div class="mon-vacio">No se pudo cargar. Intenta de nuevo.</div>`;
            }
        }

        // ---------- Resumen ----------
        async function vistaResumen() {
            const r = await api(`${RUTAS.resumen}?${qs()}`);
            const d = await r.json();
            if (!r.ok) { $('monVista').innerHTML = `<div class="mon-vacio">No se pudo cargar el resumen.</div>`; return; }
            const t = d.totales;
            const maxV = Math.max(1, ...d.uso.map((u) => u.vistas));
            $('monVista').innerHTML = `
                <div class="mon-tarjetas">
                    <div class="mon-tarjeta"><div class="t">Sesiones</div><div class="v">${num(t.sesiones)}</div><div class="s">${num(t.usuarios)} persona(s)</div></div>
                    <div class="mon-tarjeta"><div class="t">Tiempo activo</div><div class="v">${dur(t.activoPromedioSeg)}</div><div class="s">promedio por sesión</div></div>
                    <div class="mon-tarjeta"><div class="t">Páginas vistas</div><div class="v">${num(t.paginas)}</div><div class="s">${num(t.clics)} clics</div></div>
                    <div class="mon-tarjeta ${t.errores_js + t.errores_red ? 'mal' : ''}"><div class="t">Errores del sistema</div><div class="v">${num(t.errores_js + t.errores_red)}</div><div class="s">${num(t.errores_js)} de JavaScript · ${num(t.errores_red)} del servidor</div></div>
                    <div class="mon-tarjeta"><div class="t">Acciones rechazadas</div><div class="v">${num(t.errores_uso)}</div><div class="s">el sistema dijo que no</div></div>
                    <div class="mon-tarjeta ${t.rage ? 'mal' : ''}"><div class="t">Clics de enojo</div><div class="v">${num(t.rage)}</div><div class="s">varios clics seguidos</div></div>
                    <div class="mon-tarjeta"><div class="t">Clics sin respuesta</div><div class="v">${num(t.muertos)}</div><div class="s">botones que no hicieron nada</div></div>
                </div>

                <h2 class="mon-sec">Hallazgos (${d.hallazgos.length})</h2>
                ${d.hallazgos.map((h) => `<div class="mon-hallazgo"><div><div class="tit"><span class="mon-pill ${h.severidad}">${SEV[h.severidad]}</span><span class="mon-pill cat">${CAT[h.categoria]}</span>${esc(h.titulo)}</div><div class="det">${esc(h.detalle)}</div><div class="meta">${num(h.veces)} vez/veces · ${num(h.usuarios)} persona(s)</div></div>${h.sesion ? `<button type="button" class="btn btn-sm btn-secondary" data-ver="${esc(h.sesion)}">Ver sesión</button>` : ''}</div>`).join('') || `<div class="mon-vacio">Sin hallazgos en este periodo.</div>`}

                <h2 class="mon-sec">Uso por módulo</h2>
                <div style="overflow-x:auto;"><table class="data-table"><thead><tr><th>Módulo</th><th>Vistas</th><th>Sesiones</th><th>Tiempo activo prom.</th><th style="width:26%"></th></tr></thead><tbody>
                    ${d.uso.map((u) => `<tr><td>${esc(u.nombre)}</td><td>${num(u.vistas)}</td><td>${num(u.sesiones)}</td><td>${dur(u.activoSeg)}</td><td><div class="mon-barra" style="width:${Math.round((u.vistas / maxV) * 100)}%"></div></td></tr>`).join('') || `<tr><td colspan="5" class="mon-vacio">Sin datos todavía.</td></tr>`}
                </tbody></table></div>

                <h2 class="mon-sec">Personas</h2>
                <div style="overflow-x:auto;"><table class="data-table"><thead><tr><th>Persona</th><th>Rol</th><th>Sesiones</th><th>Páginas</th><th>Errores</th><th>Rechazos</th><th>Fricción</th><th>Última vez</th></tr></thead><tbody>
                    ${d.usuarios.map((u) => `<tr class="mon-click" data-usuario="${u.id}"><td>${esc(u.nombre)}</td><td>${esc(u.rol)}</td><td>${u.sesiones}</td><td>${u.paginas}</td><td>${u.errores}</td><td>${u.erroresUso}</td><td>${u.friccion}</td><td>${cuando(u.ultima)}</td></tr>`).join('') || `<tr><td colspan="8" class="mon-vacio">Sin datos todavía.</td></tr>`}
                </tbody></table></div>
                <div class="mon-aviso">Las grabaciones enmascaran todo lo que se escribe en campos de texto. Aun así muestran lo que aparezca en pantalla: no las compartas fuera del equipo. Todo se borra solo a los 30 días.</div>`;
            $('monVista').querySelectorAll('[data-ver]').forEach((b) => b.addEventListener('click', () => abrirReplay(b.dataset.ver)));
            $('monVista').querySelectorAll('[data-usuario]').forEach((tr) => tr.addEventListener('click', () => { E.tab = 'sesiones'; E.usuario = tr.dataset.usuario; render(); }));
        }

        // ---------- Sesiones ----------
        async function vistaSesiones() {
            const r = await api(`${RUTAS.sesiones}?${qs()}${E.con ? '&con=' + E.con : ''}${E.usuario ? '&usuario=' + E.usuario : ''}`);
            const d = await r.json();
            const OPC = [['', 'Todas'], ['errores', 'Con errores'], ['uso', 'Con acciones rechazadas'], ['rage', 'Con clics de enojo'], ['muerto', 'Con clics sin respuesta']];
            $('monVista').innerHTML = `
                <div style="display:flex;gap:.5rem;align-items:center;margin-bottom:.9rem;flex-wrap:wrap;">
                    <select id="selCon" style="padding:.4rem .6rem;border-radius:.5rem;border:1.5px solid #d1d5db;">${OPC.map(([v, t]) => `<option value="${v}" ${E.con === v ? 'selected' : ''}>${t}</option>`).join('')}</select>
                    ${E.usuario ? `<button type="button" class="btn btn-sm btn-secondary" id="quitarUsuario">Quitar filtro de persona ✕</button>` : ''}
                    <span style="font-size:.78rem;color:#6b7280;">${d.sesiones.length} sesión(es)</span>
                </div>
                <div style="overflow-x:auto;"><table class="data-table"><thead><tr><th>Inicio</th><th>Persona</th><th>Dispositivo</th><th>Duración</th><th>Activo</th><th>Páginas</th><th>Señales</th></tr></thead><tbody>
                    ${d.sesiones.map((s) => `<tr class="mon-click" data-id="${esc(s.id)}"><td>${cuando(s.inicio)}</td><td>${esc(s.usuario)}<div style="font-size:.68rem;color:#6b7280">${esc(s.rol)}</div></td><td>${esc(s.dispositivo === 'movil' ? 'Móvil' : 'Escritorio')}<div style="font-size:.68rem;color:#6b7280">${esc(s.navegador)}</div></td><td>${dur(s.duracion)}</td><td>${dur(s.activo)}</td><td>${s.paginas}</td><td>${s.erroresJs + s.erroresRed ? `<span class="mon-pill alta">${s.erroresJs + s.erroresRed} error(es)</span>` : ''}${s.erroresUso ? `<span class="mon-pill media">${s.erroresUso} rechazo(s)</span>` : ''}${s.rage ? `<span class="mon-pill media">${s.rage} enojo</span>` : ''}${s.muertos ? `<span class="mon-pill info">${s.muertos} sin respuesta</span>` : ''}${!s.grabaciones ? `<span class="mon-pill">sin grabación</span>` : ''}</td></tr>`).join('') || `<tr><td colspan="7" class="mon-vacio">Sin sesiones en este periodo.</td></tr>`}
                </tbody></table></div>`;
            $('selCon').addEventListener('change', () => { E.con = $('selCon').value; vistaSesiones(); });
            if ($('quitarUsuario')) $('quitarUsuario').addEventListener('click', () => { E.usuario = ''; vistaSesiones(); });
            $('monVista').querySelectorAll('tr.mon-click').forEach((tr) => tr.addEventListener('click', () => abrirReplay(tr.dataset.id)));
        }

        // ---------- Reproductor de sesiones ----------
        let reproductor = null, reTimer = null;
        function cerrarReplay() {
            clearInterval(reTimer); reTimer = null;
            if (reproductor) { try { reproductor.pause(); } catch (e) {} reproductor = null; }
            $('monModal').classList.remove('mostrar'); $('monReCuerpo').innerHTML = '';
            document.body.style.overflow = '';
        }
        $('monModal').addEventListener('click', (e) => { if (e.target.id === 'monModal') cerrarReplay(); });
        document.addEventListener('keydown', (e) => { if (e.key === 'Escape') cerrarReplay(); });

        const ETIQ = {
            pv: (e) => `Abrió ${esc(e.nombrePagina)}`,
            clic: (e) => `Clic${e.txt ? ': «' + esc(e.txt) + '»' : ''} <span style="color:#6b7280">${esc(e.sel || '')}</span>`,
            rage: () => 'Clics de enojo (varios seguidos)',
            muerto: (e) => `Clic sin respuesta${e.txt ? ': «' + esc(e.txt) + '»' : ''}`,
            error_js: (e) => `Error de JavaScript: ${esc(e.clave)}`,
            error_red: (e) => `Error de red: ${esc(e.clave)}`,
            accion: (e) => esc(e.accion || e.clave),
            lento: (e) => `Respuesta lenta (${((e.ms || 0) / 1000).toFixed(1)} s): ${esc(e.clave)}`,
            salida: () => 'Salió de la página',
        };
        async function abrirReplay(id) {
            $('monModal').classList.add('mostrar'); document.body.style.overflow = 'hidden';
            $('monReCuerpo').innerHTML = `<div class="mon-re-msg">Cargando sesión…</div>`;
            const r = await api(`${RUTAS.sesion}/${encodeURIComponent(id)}`);
            if (!r.ok) { $('monReCuerpo').innerHTML = `<div class="mon-re-msg">No se encontró la sesión (quizá ya se purgó).</div>`; return; }
            const d = await r.json();
            const pvs = [];
            d.eventos.filter((e) => e.tipo === 'pv').forEach((e) => { if (!pvs.find((p) => p.pv === e.pv)) pvs.push({ pv: e.pv, nombre: e.nombrePagina, ts: e.ts }); });
            const s = d.sesion;
            $('monReCuerpo').innerHTML = `
                <div class="mon-re-cab"><h3>${esc(s.usuario)} <span class="mon-pill cat">${esc(s.rol)}</span></h3><span class="sub">${cuando(s.inicio)} · ${s.dispositivo === 'movil' ? 'Móvil' : 'Escritorio'} · ${esc(s.navegador)}</span><button type="button" class="btn btn-sm btn-secondary" id="reCerrar" style="margin-left:auto;">Cerrar ✕</button></div>
                <div class="mon-re-pv" id="rePv"></div>
                <div class="mon-re-cuerpo">
                    <div><div class="mon-re-stage" id="reStage"></div>
                        <div class="mon-re-controles"><button type="button" class="btn btn-sm btn-secondary" id="rePlay">Pausa</button><input type="range" id="reBarra" min="0" max="1" value="0"><select id="reVel"><option value="1">1×</option><option value="2">2×</option><option value="4">4×</option><option value="8">8×</option></select><span class="mon-re-tiempo" id="reTiempo">0:00</span></div>
                    </div>
                    <div class="mon-re-lista" id="reLista"></div>
                </div>`;
            $('reCerrar').addEventListener('click', cerrarReplay);
            $('rePv').innerHTML = pvs.map((p) => `<button type="button" class="mon-chip" data-pv="${p.pv}">${p.pv} · ${esc(p.nombre)}${d.grabados.includes(p.pv) ? '' : ' (sin video)'}</button>`).join('');
            $('rePv').querySelectorAll('[data-pv]').forEach((b) => b.addEventListener('click', () => cargarPv(id, Number(b.dataset.pv), d)));
            if (pvs.length) cargarPv(id, pvs.find((p) => d.grabados.includes(p.pv)) ? pvs.find((p) => d.grabados.includes(p.pv)).pv : pvs[0].pv, d);
            else $('reStage').innerHTML = `<div class="mon-re-msg">La sesión no tiene páginas registradas.</div>`;
        }
        async function cargarPv(id, pv, d) {
            clearInterval(reTimer);
            if (reproductor) { try { reproductor.pause(); } catch (e) {} reproductor = null; }
            $('rePv').querySelectorAll('[data-pv]').forEach((b) => b.classList.toggle('activa', Number(b.dataset.pv) === pv));
            const evs = d.eventos.filter((e) => e.pv === pv);
            const stage = $('reStage');
            stage.innerHTML = `<div class="mon-re-msg">Cargando grabación…</div>`;
            let grab = [];
            if (d.grabados.includes(pv)) {
                const r = await api(`${RUTAS.sesion}/${encodeURIComponent(id)}/grabacion?pv=${pv}`);
                grab = r.ok ? (await r.json()).eventos : [];
            }
            const t0 = grab.length ? grab[0].timestamp : (evs[0] ? evs[0].ts : 0);
            $('reLista').innerHTML = evs.map((e) => `<div class="mon-re-ev ${e.tipo === 'error_js' || e.tipo === 'error_red' || e.tipo === 'rage' ? 'mal' : e.tipo === 'muerto' || e.tipo === 'lento' ? 'aviso' : ''}" data-off="${Math.max(0, e.ts - t0)}"><span>${((Math.max(0, e.ts - t0)) / 1000).toFixed(0)}s</span><span>${(ETIQ[e.tipo] || (() => esc(e.tipo)))(e)}</span></div>`).join('') || `<div class="mon-re-msg">Sin eventos.</div>`;
            if (!grab.length || grab.length < 2 || !window.rrweb) {
                stage.innerHTML = `<div class="mon-re-msg">${d.grabados.includes(pv) ? 'La grabación de esta página está incompleta.' : 'No hay video de esta página (solo la lista de eventos).'}</div>`;
                return;
            }
            stage.innerHTML = '';
            reproductor = new rrweb.Replayer(grab, { root: stage, skipInactive: true, showWarning: false, mouseTail: { strokeStyle: '#26437D', lineWidth: 2 } });
            const ajustar = (dim) => {
                const w = stage.querySelector('.replayer-wrapper');
                if (!w || !dim) return;
                const k = Math.min(stage.clientWidth / dim.width, 1);
                w.style.transform = `scale(${k})`;
                stage.style.height = Math.round(dim.height * k) + 'px';
            };
            reproductor.on('resize', ajustar);
            const meta = reproductor.getMetaData();
            const barra = $('reBarra'); barra.max = String(meta.totalTime); barra.value = '0';
            let jugando = true;
            const btn = $('rePlay');
            const mmss = (ms) => `${Math.floor(ms / 60000)}:${p2(Math.floor((ms % 60000) / 1000))}`;
            reproductor.play(0);
            btn.textContent = 'Pausa';
            btn.onclick = () => { if (jugando) { reproductor.pause(); jugando = false; btn.textContent = 'Reproducir'; } else { reproductor.play(reproductor.getCurrentTime()); jugando = true; btn.textContent = 'Pausa'; } };
            barra.oninput = () => { const t = Number(barra.value); if (jugando) reproductor.play(t); else reproductor.pause(t); };
            $('reVel').onchange = () => reproductor.setConfig({ speed: Number($('reVel').value) });
            reproductor.on('finish', () => { jugando = false; btn.textContent = 'Reproducir'; });
            reTimer = setInterval(() => { if (!reproductor) return; const t = reproductor.getCurrentTime(); barra.value = String(t); $('reTiempo').textContent = `${mmss(t)} / ${mmss(meta.totalTime)}`; }, 250);
            $('reLista').querySelectorAll('.mon-re-ev').forEach((el) => el.addEventListener('click', () => {
                const off = Math.max(0, Number(el.dataset.off) - 1500);
                reproductor.play(off); jugando = true; btn.textContent = 'Pausa';
            }));
        }

        // ---------- Mapas de calor ----------
        async function vistaMapa() {
            $('monVista').innerHTML = `
                <div style="display:flex;gap:.5rem;flex-wrap:wrap;margin-bottom:.9rem;align-items:center;">
                    <select id="mPag" style="padding:.4rem .6rem;border-radius:.5rem;border:1.5px solid #d1d5db;">${PAGINAS.map(([v, t]) => `<option value="${v}" ${E.mapaPag === v ? 'selected' : ''}>${t}</option>`).join('')}</select>
                    <button type="button" class="mon-chip ${E.mapaDisp === 'escritorio' ? 'activa' : ''}" data-disp="escritorio">Escritorio</button>
                    <button type="button" class="mon-chip ${E.mapaDisp === 'movil' ? 'activa' : ''}" data-disp="movil">Móvil</button>
                </div>
                <div class="mon-mapa-layout"><div class="mon-mapa-marco" id="mapaMarco"><div class="mon-vacio">Cargando…</div></div><div id="mapaLado"></div></div>`;
            $('mPag').addEventListener('change', () => { E.mapaPag = $('mPag').value; vistaMapa(); });
            $('monVista').querySelectorAll('[data-disp]').forEach((b) => b.addEventListener('click', () => { E.mapaDisp = b.dataset.disp; vistaMapa(); }));
            const r = await api(`${RUTAS.mapa}?${qs()}&pagina=${E.mapaPag}&disp=${E.mapaDisp}`);
            const d = await r.json();
            const t = d.totales;
            $('mapaLado').innerHTML = `
                <div class="mon-panel-lado"><h3>Resumen de la página</h3>
                    <div style="display:grid;grid-template-columns:1fr 1fr;gap:.5rem;font-size:.78rem;">
                        <div><b style="font-size:1.2rem">${num(t.vistas)}</b><br>vistas</div><div><b style="font-size:1.2rem">${num(t.clics)}</b><br>clics</div>
                        <div><b style="font-size:1.2rem;color:var(--rojo)">${num(t.rage)}</b><br>de enojo</div><div><b style="font-size:1.2rem">${num(t.muertos)}</b><br>sin respuesta</div></div></div>
                <div class="mon-panel-lado"><h3>Lo más clicado</h3>
                    ${d.top.map((x) => `<div style="display:flex;justify-content:space-between;gap:.5rem;font-size:.72rem;padding:.2rem 0;border-bottom:1px solid #f3f4f6;"><span class="mon-mono">${x.txt ? esc(x.txt) + ' · ' : ''}${esc(x.sel)}</span><b>${x.n}</b></div>`).join('') || `<div class="mon-vacio" style="padding:.5rem">Sin clics.</div>`}</div>
                <div class="mon-panel-lado"><h3>Hasta dónde llegan</h3>
                    ${d.profundidad.map((p) => `<div class="mon-prof-fila"><span>${p.pct}%</span><div class="mon-prof-pista"><i style="width:${p.visitas}%"></i></div><b>${p.visitas}%</b></div>`).join('')}
                    <div style="font-size:.68rem;color:#6b7280;margin-top:.3rem;">Porcentaje de visitas que bajaron hasta ese punto.</div></div>`;
            const marco = $('mapaMarco');
            const W = E.mapaDisp === 'movil' ? 390 : 1280;
            const escala = Math.min(1, (marco.clientWidth || 800) / W);
            marco.innerHTML = `<div class="mon-mapa-interno" id="mapaInt" style="width:${W}px;transform:scale(${escala});"><iframe id="mapaFrame" src="${URL_PAGINA[E.mapaPag]}" style="width:${W}px;height:800px"></iframe><canvas id="mapaCanvas"></canvas></div>`;
            marco.style.height = `${Math.round(800 * escala)}px`;
            const frame = $('mapaFrame');
            frame.addEventListener('load', () => setTimeout(() => {
                const canvas = $('mapaCanvas');
                if (!canvas) return; // el usuario ya cambió de pestaña
                let alto = 800;
                try { alto = Math.min(6000, Math.max(700, frame.contentDocument.documentElement.scrollHeight)); } catch (e) {}
                frame.style.height = alto + 'px';
                marco.style.height = Math.round(alto * escala) + 'px';
                dibujarCalor(canvas, d.clics, W, alto);
            }, 1800));
        }
        function dibujarCalor(cv, puntos, W, H) {
            cv.width = W; cv.height = H;
            if (!puntos.length) return;
            const g = cv.getContext('2d');
            const R = 30;
            puntos.forEach(([x, y]) => {
                const px = (x / 1000) * W;
                const grad = g.createRadialGradient(px, y, 0, px, y, R);
                grad.addColorStop(0, 'rgba(0,0,0,0.14)'); grad.addColorStop(1, 'rgba(0,0,0,0)');
                g.fillStyle = grad; g.fillRect(px - R, y - R, R * 2, R * 2);
            });
            const paleta = document.createElement('canvas'); paleta.width = 256; paleta.height = 1;
            const pg = paleta.getContext('2d'); const lg = pg.createLinearGradient(0, 0, 256, 0);
            lg.addColorStop(0.25, 'rgb(0,0,255)'); lg.addColorStop(0.55, 'rgb(0,255,0)'); lg.addColorStop(0.85, 'rgb(255,255,0)'); lg.addColorStop(1, 'rgb(255,0,0)');
            pg.fillStyle = lg; pg.fillRect(0, 0, 256, 1);
            const col = pg.getImageData(0, 0, 256, 1).data;
            const img = g.getImageData(0, 0, W, H); const px = img.data;
            for (let i = 3; i < px.length; i += 4) {
                const a = px[i];
                if (a) { const o = Math.min(255, a * 3) * 4; px[i - 3] = col[o]; px[i - 2] = col[o + 1]; px[i - 1] = col[o + 2]; px[i] = Math.min(200, a * 2.5); }
            }
            g.putImageData(img, 0, 0);
        }

        // ---------- Errores ----------
        async function vistaErrores() {
            const r = await api(`${RUTAS.errores}?${qs()}&tipo=${E.errTipo}`);
            const d = await r.json();
            const T = [['js', 'Errores de JavaScript'], ['servidor', 'Fallas del servidor'], ['uso', 'Acciones rechazadas']];
            $('monVista').innerHTML = `
                <div style="display:flex;gap:.5rem;margin-bottom:.9rem;flex-wrap:wrap;">${T.map(([k, t]) => `<button type="button" class="mon-chip ${E.errTipo === k ? 'activa' : ''}" data-err="${k}">${t}</button>`).join('')}</div>
                <div style="overflow-x:auto;"><table class="data-table"><thead><tr><th>${E.errTipo === 'js' ? 'Mensaje' : 'Llamada'}</th><th>Módulo</th><th>Veces</th><th>Personas</th><th>Último</th><th></th></tr></thead><tbody>
                    ${d.errores.map((e) => `<tr><td><span class="mon-mono">${esc(e.clave)}</span>${e.detalle && E.errTipo === 'js' ? `<div class="mon-mono" style="color:#6b7280">${esc(e.detalle)}</div>` : ''}</td><td>${esc(e.nombrePagina)}</td><td>${e.veces}</td><td>${e.usuarios}</td><td>${cuando(e.ultimo)}</td><td><button type="button" class="btn btn-sm btn-secondary" data-ver="${esc(e.sesion)}">Ver sesión</button></td></tr>`).join('') || `<tr><td colspan="6" class="mon-vacio">Sin registros en este periodo.</td></tr>`}
                </tbody></table></div>`;
            $('monVista').querySelectorAll('[data-err]').forEach((b) => b.addEventListener('click', () => { E.errTipo = b.dataset.err; vistaErrores(); }));
            $('monVista').querySelectorAll('[data-ver]').forEach((b) => b.addEventListener('click', () => abrirReplay(b.dataset.ver)));
        }

        // ---------- Acciones ----------
        async function vistaAcciones() {
            const r = await api(`${RUTAS.acciones}?${qs()}`);
            const d = await r.json();
            $('monVista').innerHTML = `
                <h2 class="mon-sec" style="margin-top:0">Qué se hace en el sistema</h2>
                <div style="overflow-x:auto;"><table class="data-table"><thead><tr><th>Acción</th><th>Veces</th><th>Personas</th><th></th></tr></thead><tbody>
                    ${d.acciones.map((a) => `<tr><td>${esc(a.nombre)}</td><td>${a.veces}</td><td>${a.personas}</td><td>${a.sensible ? '<span class="mon-pill media">Revisar si se repite</span>' : ''}</td></tr>`).join('') || `<tr><td colspan="4" class="mon-vacio">Sin acciones registradas.</td></tr>`}
                </tbody></table></div>
                <h2 class="mon-sec">Quién lo hace</h2>
                <div style="overflow-x:auto;"><table class="data-table"><thead><tr><th>Persona</th><th>Rol</th><th>Acciones</th><th>Detalle</th></tr></thead><tbody>
                    ${d.personas.map((p) => `<tr><td>${esc(p.nombre)}</td><td>${esc(p.rol)}</td><td>${p.total}</td><td style="font-size:.72rem;color:#6b7280">${Object.entries(p.acciones).sort((a, b) => b[1] - a[1]).map(([k, v]) => `${esc(k)}: ${v}`).join(' · ')}</td></tr>`).join('') || `<tr><td colspan="4" class="mon-vacio">Sin datos todavía.</td></tr>`}
                </tbody></table></div>`;
        }

        render();
    })();
    </script>
@endsection
