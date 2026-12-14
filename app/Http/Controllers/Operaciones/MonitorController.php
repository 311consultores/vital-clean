<?php

namespace App\Http\Controllers\Operaciones;

use App\Http\Controllers\Controller;
use Carbon\Carbon;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\View\View;

/**
 * Monitoreo de uso (equivalente interno a Hotjar), portado del mismo diseño
 * que ya usa CRM-FDR (migración 011): registra sesión, clics, scroll,
 * errores y acciones de cada usuario para ver cómo se usa el sistema y
 * dónde falla. Todo se purga solo a los 30 días
 * (ver app/Console/Commands/PurgarMonitoreo.php).
 *
 * Ingesta (`lote`): cualquier usuario autenticado, solo puede escribir en
 * su propia sesión. Consulta (el resto): solo ADMIN (role:ADMIN en
 * routes/web.php) — ni siquiera OPERADOR la ve, igual que en CRM-FDR
 * (ahí tampoco la ven gerente ni director_general).
 */
class MonitorController extends Controller
{
    public const DIAS_RETENCION = 30;

    protected const TIPOS = ['pv', 'clic', 'rage', 'muerto', 'scroll', 'error_js', 'error_red', 'accion', 'lento', 'salida'];

    protected const NOMBRE_PAGINA = [
        'operaciones.dashboard' => 'Panel de Operaciones',
        'operaciones.ordenes.show' => 'Detalle de Folio',
        'operaciones.clientes.index' => 'Clientes',
        'operaciones.clientes.create' => 'Nuevo Cliente',
        'operaciones.clientes.edit' => 'Editar Cliente',
        'operaciones.servicios.index' => 'Servicios',
        'operaciones.servicios.create' => 'Nuevo Servicio',
        'operaciones.servicios.edit' => 'Editar Servicio',
        'operaciones.tarifas.index' => 'Tarifarios',
        'operaciones.tarifas.create' => 'Nueva Tarifa',
        'operaciones.tarifas.edit' => 'Editar Tarifa',
        'operaciones.usuarios.index' => 'Usuarios',
        'operaciones.usuarios.create' => 'Nuevo Usuario',
        'operaciones.usuarios.edit' => 'Editar Usuario',
        'operaciones.monitoreo.panel' => 'Monitoreo de Uso',
        'planta.buscar' => 'Auditoría de Planta',
        'planta.conteo' => 'Conteo de Planta',
        'produccion.buscar' => 'Control de Producción',
        'produccion.detalle' => 'Detalle de Producción',
        'entrega.buscar' => 'Cierre de Entrega',
        'entrega.remision' => 'Nota de Remisión',
        'vendedor.home' => 'Inicio Vendedor',
        'vendedor.recoleccion.create' => 'Nuevo Pedido',
        'vendedor.recoleccion.resumen' => 'Resumen de Pedido',
        'vendedor.recoleccion.exito' => 'Pedido Creado',
        'vendedor.pedidos.index' => 'Mis Pedidos',
        'vendedor.pedidos.show' => 'Detalle de Pedido',
        'instalar-app' => 'Instalar la App',
    ];

    protected const ACCIONES = [
        'POST /vendedor/recoleccion' => 'Levantar pedido',
        'POST /vendedor/recoleccion/confirmar' => 'Confirmar pedido (firma)',
        'POST /planta' => 'Iniciar auditoría de planta',
        'POST /planta/:id/conteo' => 'Guardar conteo de planta',
        'POST /produccion' => 'Iniciar producción',
        'POST /produccion/:id' => 'Guardar avance de producción',
        'POST /entrega' => 'Buscar folio para entrega',
        'POST /entrega/:id' => 'Confirmar entrega',
        'POST /operaciones/clientes' => 'Crear cliente',
        'PUT /operaciones/clientes/:id' => 'Editar cliente',
        'DELETE /operaciones/clientes/:id' => 'Eliminar cliente',
        'POST /operaciones/servicios' => 'Crear servicio',
        'PUT /operaciones/servicios/:id' => 'Editar servicio',
        'DELETE /operaciones/servicios/:id' => 'Eliminar servicio',
        'POST /operaciones/tarifas' => 'Crear tarifa',
        'PUT /operaciones/tarifas/:id' => 'Editar tarifa',
        'DELETE /operaciones/tarifas/:id' => 'Eliminar tarifa',
        'POST /operaciones/usuarios' => 'Crear usuario',
        'PUT /operaciones/usuarios/:id' => 'Editar usuario',
        'DELETE /operaciones/usuarios/:id' => 'Eliminar usuario',
    ];

    /** Acciones que conviene revisar cuando se repiten: [umbral por persona y día, descripción]. */
    protected const SENSIBLES = [
        'DELETE /operaciones/clientes/:id' => [2, 'clientes eliminados'],
        'DELETE /operaciones/servicios/:id' => [3, 'servicios eliminados'],
        'DELETE /operaciones/tarifas/:id' => [3, 'tarifas eliminadas'],
        'DELETE /operaciones/usuarios/:id' => [2, 'usuarios eliminados'],
    ];

    protected const SEVERIDAD_ORDEN = ['alta' => 0, 'media' => 1, 'info' => 2];

    // -------------------------------------------------------------------
    // Panel (vista)
    // -------------------------------------------------------------------
    public function panel(): View
    {
        return view('operaciones.monitoreo');
    }

    // -------------------------------------------------------------------
    // Ingesta (cualquier usuario autenticado, solo su propia sesión)
    // -------------------------------------------------------------------
    public function lote(Request $request): JsonResponse
    {
        if (! config('monitoreo.activo', true)) {
            return response()->json(['ok' => true, 'off' => true]);
        }

        $sid = (string) $request->input('sid', '');
        if (! preg_match('/^[A-Za-z0-9]{8,40}$/', $sid)) {
            return response()->json(['error' => 'sesion_invalida'], 400);
        }

        $pv = $this->entero($request->input('pv'), 1, 100000) ?? 1;
        $pagina = $this->cortar($request->input('pagina'), 60) ?? '';
        $disp = $request->input('disp') === 'movil' ? 'movil' : 'escritorio';
        $eventos = collect($request->input('ev', []))
            ->filter(fn ($e) => is_array($e) && in_array($e['tipo'] ?? null, self::TIPOS, true))
            ->take(300)
            ->values();

        $usuario = $request->user();

        $existente = DB::table('mon_sesiones')->where('id', $sid)->first();
        if ($existente && (int) $existente->usuario_id !== $usuario->id_usuario) {
            return response()->json(['error' => 'sesion_ajena'], 403);
        }

        DB::transaction(function () use ($sid, $usuario, $disp, $request, $existente, $pagina, $eventos, $pv) {
            if (! $existente) {
                DB::table('mon_sesiones')->insertOrIgnore([
                    'id' => $sid,
                    'usuario_id' => $usuario->id_usuario,
                    'usuario_nombre' => $this->cortar($usuario->nombre_completo ?? $usuario->username, 120),
                    'rol' => $this->cortar($usuario->rol, 20),
                    'inicio' => now(),
                    'fin' => now(),
                    'dispositivo' => $disp,
                    'navegador' => $this->cortar($request->input('nav'), 60),
                    'pantalla' => $this->cortar($request->input('pan'), 20),
                ]);
            }

            $cont = ['paginas' => 0, 'clics' => 0, 'rage' => 0, 'muertos' => 0, 'errores_js' => 0, 'errores_red' => 0, 'errores_uso' => 0];
            $filas = [];
            foreach ($eventos as $e) {
                $estado = array_key_exists('estado', $e) ? $this->entero($e['estado'], -1, 2147483000) : null;
                switch ($e['tipo']) {
                    case 'pv': $cont['paginas']++;
                        break;
                    case 'clic': $cont['clics']++;
                        break;
                    case 'rage': $cont['rage']++;
                        break;
                    case 'muerto': $cont['muertos']++;
                        break;
                    case 'error_js': $cont['errores_js']++;
                        break;
                    case 'error_red':
                        if ($estado !== null && $estado >= 400 && $estado < 500) {
                            $cont['errores_uso']++;
                        } else {
                            $cont['errores_red']++;
                        }
                        break;
                }
                $filas[] = [
                    'sesion_id' => $sid,
                    'pv' => $pv,
                    'tipo' => $e['tipo'],
                    'pagina' => $pagina,
                    'dispositivo' => $disp,
                    'ts' => $this->entero($e['ts'] ?? null, 0, 9_000_000_000_000_000) ?? (int) (microtime(true) * 1000),
                    'x' => isset($e['x']) ? $this->entero($e['x'], 0, 1000) : null,
                    'y' => isset($e['y']) ? $this->entero($e['y'], 0, 1_000_000) : null,
                    'sel' => $this->cortar($e['sel'] ?? null, 160),
                    'txt' => $this->cortar($e['txt'] ?? null, 60),
                    'clave' => $this->cortar($e['clave'] ?? null, 190),
                    'estado' => $estado,
                    'ms' => isset($e['ms']) ? $this->entero($e['ms'], 0, 2147483000) : null,
                    'detalle' => $this->cortar($e['detalle'] ?? null, 500),
                    'creado_en' => now(),
                ];
            }

            // La salida y el scroll máximo de una página se reemplazan, no se acumulan.
            if ($eventos->contains(fn ($e) => $e['tipo'] === 'salida')) {
                DB::table('mon_eventos')->where('sesion_id', $sid)->where('pv', $pv)
                    ->whereIn('tipo', ['salida', 'scroll'])->delete();
            }
            if ($filas) {
                DB::table('mon_eventos')->insert($filas);
            }

            DB::table('mon_sesiones')->where('id', $sid)->update([
                'fin' => now(),
                'paginas' => DB::raw('paginas + '.$cont['paginas']),
                'clics' => DB::raw('clics + '.$cont['clics']),
                'rage' => DB::raw('rage + '.$cont['rage']),
                'muertos' => DB::raw('muertos + '.$cont['muertos']),
                'errores_js' => DB::raw('errores_js + '.$cont['errores_js']),
                'errores_red' => DB::raw('errores_red + '.$cont['errores_red']),
                'errores_uso' => DB::raw('errores_uso + '.$cont['errores_uso']),
            ]);

            $rr = $request->input('rr', []);
            if (is_array($rr) && count($rr)) {
                $raw = json_encode($rr);
                if ($raw !== false && strlen($raw) <= 3_000_000) {
                    DB::table('mon_rrweb')->insert([
                        'sesion_id' => $sid,
                        'pv' => $pv,
                        'seq' => $this->entero($request->input('seq'), 0, 1_000_000) ?? 0,
                        'pagina' => $pagina,
                        'datos' => gzencode($raw, 6),
                        'creado_en' => now(),
                    ]);
                }
            }
        });

        return response()->json(['ok' => true]);
    }

    protected function cortar($v, int $n): ?string
    {
        return $v === null ? null : mb_substr((string) $v, 0, $n);
    }

    protected function entero($v, int $min, int $max): ?int
    {
        if ($v === null || ! is_numeric($v)) {
            return null;
        }

        return max($min, min($max, (int) round((float) $v)));
    }

    // -------------------------------------------------------------------
    // Consulta (ADMIN, ver role:ADMIN en routes/web.php)
    // -------------------------------------------------------------------
    protected function rango(Request $request): array
    {
        $hasta = $request->query('hasta');
        $desde = $request->query('desde');
        $formato = '/^\d{4}-\d{2}-\d{2}(\s\d{2}:\d{2})?$/';

        $fin = ($hasta && preg_match($formato, $hasta))
            ? (strlen($hasta) === 10 ? Carbon::parse($hasta.' 00:00:00')->addDay() : Carbon::parse($hasta.':00'))
            : now()->addMinute();
        $ini = ($desde && preg_match($formato, $desde))
            ? Carbon::parse(strlen($desde) === 10 ? $desde.' 00:00:00' : $desde.':00')
            : now()->subDays(7);

        return [$ini->format('Y-m-d H:i:s'), $fin->format('Y-m-d H:i:s')];
    }

    protected function nombrePagina(?string $p): string
    {
        return self::NOMBRE_PAGINA[$p] ?? ($p ?: '—');
    }

    public function resumen(Request $request): JsonResponse
    {
        [$d, $h] = $this->rango($request);

        $t = DB::table('mon_sesiones')->whereBetween('inicio', [$d, $h])
            ->selectRaw('COUNT(*) AS sesiones, COUNT(DISTINCT usuario_id) AS usuarios, COALESCE(SUM(paginas),0) AS paginas,
                COALESCE(SUM(clics),0) AS clics, COALESCE(SUM(rage),0) AS rage, COALESCE(SUM(muertos),0) AS muertos,
                COALESCE(SUM(errores_js),0) AS errores_js, COALESCE(SUM(errores_red),0) AS errores_red, COALESCE(SUM(errores_uso),0) AS errores_uso')
            ->first();

        $act = DB::table('mon_eventos')->where('tipo', 'salida')->whereBetween('creado_en', [$d, $h])
            ->selectRaw('COALESCE(SUM(estado),0) AS activo, COUNT(DISTINCT sesion_id) AS ses')->first();

        $uso = DB::table('mon_eventos')->where('tipo', 'pv')->whereBetween('creado_en', [$d, $h])
            ->selectRaw('pagina, COUNT(*) AS vistas, COUNT(DISTINCT sesion_id) AS sesiones')
            ->groupBy('pagina')->orderByDesc('vistas')->get();

        $tiempos = DB::table('mon_eventos')->where('tipo', 'salida')->whereBetween('creado_en', [$d, $h])
            ->selectRaw('pagina, AVG(estado) AS activo')->groupBy('pagina')->get()->keyBy('pagina');

        $usuarios = DB::table('mon_sesiones')->whereBetween('inicio', [$d, $h])
            ->selectRaw('usuario_id, MAX(usuario_nombre) AS nombre, MAX(rol) AS rol, COUNT(*) AS sesiones, SUM(paginas) AS paginas,
                SUM(errores_js + errores_red) AS errores, SUM(errores_uso) AS errores_uso, SUM(rage + muertos) AS friccion, MAX(fin) AS ultima')
            ->groupBy('usuario_id')->orderByDesc('sesiones')->limit(30)->get();

        return response()->json([
            'desde' => $d, 'hasta' => $h,
            'totales' => [
                'sesiones' => (int) $t->sesiones, 'usuarios' => (int) $t->usuarios, 'paginas' => (int) $t->paginas,
                'clics' => (int) $t->clics, 'rage' => (int) $t->rage, 'muertos' => (int) $t->muertos,
                'errores_js' => (int) $t->errores_js, 'errores_red' => (int) $t->errores_red, 'errores_uso' => (int) $t->errores_uso,
                'activoPromedioSeg' => $act->ses ? (int) round($act->activo / $act->ses) : 0,
            ],
            'uso' => $uso->map(fn ($u) => [
                'pagina' => $u->pagina, 'nombre' => $this->nombrePagina($u->pagina), 'vistas' => (int) $u->vistas, 'sesiones' => (int) $u->sesiones,
                'activoSeg' => (int) round($tiempos->get($u->pagina)->activo ?? 0),
            ]),
            'usuarios' => $usuarios->map(fn ($u) => [
                'id' => $u->usuario_id, 'nombre' => $u->nombre, 'rol' => $u->rol, 'sesiones' => (int) $u->sesiones, 'paginas' => (int) $u->paginas,
                'errores' => (int) $u->errores, 'erroresUso' => (int) $u->errores_uso, 'friccion' => (int) $u->friccion, 'ultima' => $u->ultima,
            ]),
            'hallazgos' => $this->hallazgos($d, $h),
        ]);
    }

    protected function hallazgos(string $d, string $h): array
    {
        $out = [];
        $base = fn () => DB::table('mon_eventos as e')->join('mon_sesiones as s', 's.id', '=', 'e.sesion_id')
            ->whereBetween('e.creado_en', [$d, $h]);

        $js = (clone $base())->where('e.tipo', 'error_js')
            ->selectRaw('e.clave, e.pagina, COUNT(*) AS n, COUNT(DISTINCT s.usuario_id) AS u, MAX(e.sesion_id) AS sesion')
            ->groupBy('e.clave', 'e.pagina')->orderByDesc('n')->limit(15)->get();
        foreach ($js as $r) {
            $out[] = ['severidad' => 'alta', 'categoria' => 'error', 'titulo' => "Error de JavaScript en {$this->nombrePagina($r->pagina)}", 'detalle' => $r->clave, 'veces' => (int) $r->n, 'usuarios' => (int) $r->u, 'sesion' => $r->sesion];
        }

        $srv = (clone $base())->where('e.tipo', 'error_red')->where(fn ($q) => $q->where('e.estado', 0)->orWhere('e.estado', '>=', 500))
            ->selectRaw('e.clave, COUNT(*) AS n, COUNT(DISTINCT s.usuario_id) AS u, MAX(e.sesion_id) AS sesion')
            ->groupBy('e.clave')->orderByDesc('n')->limit(15)->get();
        foreach ($srv as $r) {
            $out[] = ['severidad' => 'alta', 'categoria' => 'error', 'titulo' => 'Falla del servidor', 'detalle' => $r->clave, 'veces' => (int) $r->n, 'usuarios' => (int) $r->u, 'sesion' => $r->sesion];
        }

        $uso = (clone $base())->where('e.tipo', 'error_red')->whereBetween('e.estado', [400, 499])
            ->selectRaw('e.clave, COUNT(*) AS n, COUNT(DISTINCT s.usuario_id) AS u, MAX(e.sesion_id) AS sesion')
            ->groupBy('e.clave')->orderByDesc('n')->limit(20)->get();
        foreach ($uso as $r) {
            if ($r->n < 2) {
                continue;
            }
            $out[] = ['severidad' => $r->n >= 5 ? 'media' : 'info', 'categoria' => 'uso', 'titulo' => 'El sistema rechazó una acción', 'detalle' => $r->clave, 'veces' => (int) $r->n, 'usuarios' => (int) $r->u, 'sesion' => $r->sesion];
        }

        $rage = (clone $base())->where('e.tipo', 'rage')
            ->selectRaw('e.pagina, e.sel, MAX(e.txt) AS txt, COUNT(*) AS n, COUNT(DISTINCT s.usuario_id) AS u, MAX(e.sesion_id) AS sesion')
            ->groupBy('e.pagina', 'e.sel')->orderByDesc('n')->limit(10)->get();
        foreach ($rage as $r) {
            $pref = $r->txt ? "«{$r->txt}» · " : '';
            $out[] = ['severidad' => 'media', 'categoria' => 'ux', 'titulo' => "Clics repetidos con enojo en {$this->nombrePagina($r->pagina)}", 'detalle' => "{$pref}{$r->sel}. Alguien hizo clic varias veces seguidas: no responde o no se entiende.", 'veces' => (int) $r->n, 'usuarios' => (int) $r->u, 'sesion' => $r->sesion];
        }

        $muerto = (clone $base())->where('e.tipo', 'muerto')
            ->selectRaw('e.pagina, e.sel, MAX(e.txt) AS txt, COUNT(*) AS n, COUNT(DISTINCT s.usuario_id) AS u, MAX(e.sesion_id) AS sesion')
            ->groupBy('e.pagina', 'e.sel')->havingRaw('COUNT(*) >= 3')->orderByDesc('n')->limit(10)->get();
        foreach ($muerto as $r) {
            $pref = $r->txt ? "«{$r->txt}» · " : '';
            $out[] = ['severidad' => 'info', 'categoria' => 'ux', 'titulo' => "Clics sin respuesta en {$this->nombrePagina($r->pagina)}", 'detalle' => "{$pref}{$r->sel}. Parece un botón pero no hizo nada.", 'veces' => (int) $r->n, 'usuarios' => (int) $r->u, 'sesion' => $r->sesion];
        }

        $lento = (clone $base())->where('e.tipo', 'lento')
            ->selectRaw('e.clave, COUNT(*) AS n, AVG(e.ms) AS ms, COUNT(DISTINCT s.usuario_id) AS u, MAX(e.sesion_id) AS sesion')
            ->groupBy('e.clave')->havingRaw('COUNT(*) >= 3')->orderByDesc('ms')->limit(8)->get();
        foreach ($lento as $r) {
            $out[] = ['severidad' => 'media', 'categoria' => 'rendimiento', 'titulo' => 'Llamada lenta al servidor', 'detalle' => sprintf('%s tarda %.1f s en promedio', $r->clave, $r->ms / 1000), 'veces' => (int) $r->n, 'usuarios' => (int) $r->u, 'sesion' => $r->sesion];
        }

        $claves = array_keys(self::SENSIBLES);
        if ($claves) {
            $sens = (clone $base())->where('e.tipo', 'accion')->whereIn('e.clave', $claves)
                ->selectRaw("s.usuario_nombre AS usuario, DATE_FORMAT(e.creado_en, '%Y-%m-%d') AS dia, e.clave, COUNT(*) AS n, MAX(e.sesion_id) AS sesion")
                ->groupBy('s.usuario_id', 's.usuario_nombre', 'dia', 'e.clave')->orderByDesc('n')->limit(60)->get();
            foreach ($sens as $r) {
                [$umbral, $texto] = self::SENSIBLES[$r->clave];
                if ($r->n >= $umbral) {
                    $out[] = ['severidad' => 'media', 'categoria' => 'control', 'titulo' => "Muchos {$texto} por una persona", 'detalle' => "{$r->usuario} · {$r->n} {$texto} el {$r->dia}", 'veces' => (int) $r->n, 'usuarios' => 1, 'sesion' => $r->sesion];
                }
            }
        }

        $muchos = (clone $base())->where('e.tipo', 'error_red')->whereBetween('e.estado', [400, 499])
            ->selectRaw('s.usuario_nombre AS usuario, COUNT(*) AS n, MAX(e.sesion_id) AS sesion')
            ->groupBy('s.usuario_id', 's.usuario_nombre')->havingRaw('COUNT(*) >= 10')->orderByDesc('n')->limit(5)->get();
        foreach ($muchos as $r) {
            $out[] = ['severidad' => 'info', 'categoria' => 'uso', 'titulo' => 'Persona con muchas acciones rechazadas', 'detalle' => "{$r->usuario} recibió {$r->n} rechazos del sistema. Puede necesitar capacitación.", 'veces' => (int) $r->n, 'usuarios' => 1, 'sesion' => $r->sesion];
        }

        usort($out, fn ($a, $b) => (self::SEVERIDAD_ORDEN[$a['severidad']] <=> self::SEVERIDAD_ORDEN[$b['severidad']]) ?: ($b['veces'] <=> $a['veces']));

        return $out;
    }

    public function sesiones(Request $request): JsonResponse
    {
        [$d, $h] = $this->rango($request);
        $q = DB::table('mon_sesiones as s')->whereBetween('s.inicio', [$d, $h]);

        $con = $request->query('con');
        if ($con === 'errores') {
            $q->whereRaw('(s.errores_js + s.errores_red) > 0');
        } elseif ($con === 'uso') {
            $q->where('s.errores_uso', '>', 0);
        } elseif ($con === 'rage') {
            $q->where('s.rage', '>', 0);
        } elseif ($con === 'muerto') {
            $q->where('s.muertos', '>', 0);
        }
        if ($request->filled('usuario')) {
            $q->where('s.usuario_id', (int) $request->query('usuario'));
        }

        $rows = $q->selectRaw('s.*, TIMESTAMPDIFF(SECOND, s.inicio, s.fin) AS duracion,
                (SELECT COALESCE(SUM(e.estado), 0) FROM mon_eventos e WHERE e.sesion_id = s.id AND e.tipo = "salida") AS activo,
                (SELECT COUNT(*) FROM mon_rrweb r WHERE r.sesion_id = s.id) AS grabaciones')
            ->orderByDesc('s.inicio')->limit(150)->get();

        return response()->json(['sesiones' => $rows->map(fn ($s) => [
            'id' => $s->id, 'usuarioId' => $s->usuario_id, 'usuario' => $s->usuario_nombre, 'rol' => $s->rol,
            'inicio' => $s->inicio, 'duracion' => (int) $s->duracion, 'activo' => (int) $s->activo,
            'dispositivo' => $s->dispositivo, 'navegador' => $s->navegador, 'paginas' => (int) $s->paginas, 'clics' => (int) $s->clics,
            'rage' => (int) $s->rage, 'muertos' => (int) $s->muertos, 'erroresJs' => (int) $s->errores_js, 'erroresRed' => (int) $s->errores_red,
            'erroresUso' => (int) $s->errores_uso, 'grabaciones' => (int) $s->grabaciones,
        ])]);
    }

    public function sesion(string $id): JsonResponse
    {
        $s = DB::table('mon_sesiones')->where('id', $id)->first();
        if (! $s) {
            return response()->json(['error' => 'sesion_no_encontrada'], 404);
        }

        $eventos = DB::table('mon_eventos')->where('sesion_id', $id)->where('tipo', '!=', 'scroll')
            ->orderBy('ts')->orderBy('id')->limit(4000)
            ->get(['pv', 'tipo', 'pagina', 'ts', 'x', 'y', 'sel', 'txt', 'clave', 'estado', 'ms', 'detalle']);
        $graba = DB::table('mon_rrweb')->where('sesion_id', $id)->selectRaw('pv, COUNT(*) AS n')->groupBy('pv')->pluck('pv');

        return response()->json([
            'sesion' => ['id' => $s->id, 'usuario' => $s->usuario_nombre, 'rol' => $s->rol, 'inicio' => $s->inicio, 'fin' => $s->fin, 'dispositivo' => $s->dispositivo, 'navegador' => $s->navegador, 'pantalla' => $s->pantalla],
            'grabados' => $graba->values(),
            'eventos' => $eventos->map(fn ($e) => (array) $e + ['nombrePagina' => $this->nombrePagina($e->pagina), 'accion' => self::ACCIONES[$e->clave] ?? null]),
        ]);
    }

    public function grabacion(Request $request, string $id): JsonResponse
    {
        $pv = (int) $request->query('pv', 1) ?: 1;
        $rows = DB::table('mon_rrweb')->where('sesion_id', $id)->where('pv', $pv)->orderBy('seq')->orderBy('id')->get(['datos']);

        $todos = [];
        foreach ($rows as $r) {
            $json = json_decode(gzdecode($r->datos), true) ?? [];
            $todos = array_merge($todos, $json);
        }
        usort($todos, fn ($a, $b) => $a['timestamp'] <=> $b['timestamp']);

        return response()->json(['eventos' => $todos]);
    }

    public function mapa(Request $request): JsonResponse
    {
        [$d, $h] = $this->rango($request);
        $pagina = $this->cortar($request->query('pagina'), 60);
        $disp = $request->query('disp') === 'movil' ? 'movil' : 'escritorio';
        if (! $pagina) {
            return response()->json(['error' => 'pagina_requerida'], 400);
        }

        $w = fn () => DB::table('mon_eventos')->where('pagina', $pagina)->where('dispositivo', $disp)->whereBetween('creado_en', [$d, $h]);

        $clics = (clone $w())->where('tipo', 'clic')->limit(30000)->get(['x', 'y']);
        $cnt = (clone $w())->selectRaw("
                SUM(tipo = 'clic') AS clics, SUM(tipo = 'rage') AS rage, SUM(tipo = 'muerto') AS muertos, SUM(tipo = 'pv') AS vistas,
                AVG(CASE WHEN tipo = 'clic' THEN CAST(detalle AS UNSIGNED) END) AS ancho")->first();
        $top = (clone $w())->where('tipo', 'clic')->selectRaw('sel, MAX(txt) AS txt, COUNT(*) AS n')->groupBy('sel')->orderByDesc('n')->limit(15)->get();
        $scroll = (clone $w())->where('tipo', 'scroll')->pluck('estado');

        $profundidad = [];
        for ($t = 10; $t <= 100; $t += 10) {
            $visitas = $scroll->count() ? (int) round(($scroll->filter(fn ($s) => $s >= $t)->count() / $scroll->count()) * 100) : 0;
            $profundidad[] = ['pct' => $t, 'visitas' => $visitas];
        }

        return response()->json([
            'clics' => $clics->map(fn ($c) => [$c->x, $c->y]),
            'totales' => ['clics' => (int) ($cnt->clics ?? 0), 'rage' => (int) ($cnt->rage ?? 0), 'muertos' => (int) ($cnt->muertos ?? 0), 'vistas' => (int) ($cnt->vistas ?? 0)],
            'anchoRef' => $cnt->ancho ? (int) round($cnt->ancho) : null,
            'top' => $top->map(fn ($t) => ['sel' => $t->sel, 'txt' => $t->txt, 'n' => (int) $t->n]),
            'profundidad' => $profundidad,
        ]);
    }

    public function errores(Request $request): JsonResponse
    {
        [$d, $h] = $this->rango($request);
        $tipo = $request->query('tipo', 'js');

        $q = DB::table('mon_eventos as e')->join('mon_sesiones as s', 's.id', '=', 'e.sesion_id')->whereBetween('e.creado_en', [$d, $h]);
        if ($tipo === 'js') {
            $q->where('e.tipo', 'error_js');
        } elseif ($tipo === 'servidor') {
            $q->where('e.tipo', 'error_red')->where(fn ($x) => $x->where('e.estado', 0)->orWhere('e.estado', '>=', 500));
        } else {
            $q->where('e.tipo', 'error_red')->whereBetween('e.estado', [400, 499]);
        }

        $rows = $q->selectRaw('e.clave, e.pagina, COUNT(*) AS n, COUNT(DISTINCT s.usuario_id) AS usuarios, MAX(e.creado_en) AS ultimo, MAX(e.sesion_id) AS sesion, MAX(e.detalle) AS detalle')
            ->groupBy('e.clave', 'e.pagina')->orderByDesc('n')->limit(100)->get();

        return response()->json(['errores' => $rows->map(fn ($r) => [
            'clave' => $r->clave, 'pagina' => $r->pagina, 'nombrePagina' => $this->nombrePagina($r->pagina), 'veces' => (int) $r->n,
            'usuarios' => (int) $r->usuarios, 'ultimo' => $r->ultimo, 'sesion' => $r->sesion, 'detalle' => $r->detalle,
        ])]);
    }

    public function acciones(Request $request): JsonResponse
    {
        [$d, $h] = $this->rango($request);
        $base = fn () => DB::table('mon_eventos as e')->join('mon_sesiones as s', 's.id', '=', 'e.sesion_id')->where('e.tipo', 'accion')->whereBetween('e.creado_en', [$d, $h]);

        $porAccion = (clone $base())->selectRaw('e.clave, COUNT(*) AS n, COUNT(DISTINCT s.usuario_id) AS personas')->groupBy('e.clave')->orderByDesc('n')->limit(40)->get();
        $porUsuario = (clone $base())->selectRaw('s.usuario_id AS id, MAX(s.usuario_nombre) AS nombre, MAX(s.rol) AS rol, e.clave, COUNT(*) AS n')
            ->groupBy('s.usuario_id', 'e.clave')->orderByDesc('n')->limit(300)->get();

        $personas = [];
        foreach ($porUsuario as $r) {
            $personas[$r->id] ??= ['id' => $r->id, 'nombre' => $r->nombre, 'rol' => $r->rol, 'total' => 0, 'acciones' => []];
            $personas[$r->id]['total'] += (int) $r->n;
            $nombreAccion = self::ACCIONES[$r->clave] ?? $r->clave;
            $personas[$r->id]['acciones'][$nombreAccion] = ($personas[$r->id]['acciones'][$nombreAccion] ?? 0) + (int) $r->n;
        }
        usort($personas, fn ($a, $b) => $b['total'] <=> $a['total']);

        return response()->json([
            'acciones' => $porAccion->map(fn ($a) => ['clave' => $a->clave, 'nombre' => self::ACCIONES[$a->clave] ?? $a->clave, 'veces' => (int) $a->n, 'personas' => (int) $a->personas, 'sensible' => isset(self::SENSIBLES[$a->clave])]),
            'personas' => array_values($personas),
        ]);
    }
}
