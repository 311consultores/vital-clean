@php
    // TCPDF (a diferencia de Dompdf) no soporta bien float/border-radius ni
    // hojas de estilo externas: todo va con tablas clásicas y estilos en
    // línea, que es lo que su motor de HTML interpreta de forma confiable.
    //
    // El logo se incrusta como PNG en base64 (TCPDF sí soporta "data:" en
    // <img src="...">), igual que antes con Dompdf.
    $logoBase64 = base64_encode(file_get_contents(resource_path('images/logo-nota-pdf.png')));
@endphp
<table cellpadding="0" cellspacing="0" style="width:100%;">
    <tr>
        <td style="width:46px;"><img src="data:image/png;base64,{{ $logoBase64 }}" width="36"></td>
        <td>
            <p style="font-size:20px;font-weight:bold;color:#1B1A4B;margin:0;">VITAL CLEAN</p>
            <p style="color:#6b7280;font-size:11px;margin:2px 0 0;">Nota de Remisión — Sistema de Gestión Operativa</p>
        </td>
    </tr>
</table>

<p style="margin:14px 0 2px;"><b>Folio:</b> {{ $orden->folio_display }}</p>
<p style="margin:2px 0;"><b>Cliente:</b> {{ $orden->cliente->nombre_comercial }}</p>
<p style="margin:2px 0;"><b>Estatus:</b> {{ $orden->estatus_orden }}</p>
<p style="margin:2px 0;"><b>Fecha de recolección:</b> {{ $orden->fecha_recoleccion?->horaLocal()->format('d/m/Y') }}</p>
@if ($orden->fecha_entrega_prog)
    <p style="margin:2px 0;"><b>Entrega comprometida:</b> {{ $orden->fecha_entrega_prog->format('d/m/Y') }}</p>
@endif

@if ($orden->padre)
    <table cellpadding="6" style="width:100%;margin-top:10px;">
        <tr><td style="background-color:#f3f4f6;font-size:10px;color:#374151;">
            Esta nota ampara mercancía derivada de una entrega parcial del folio
            <b>{{ $orden->padre->folio_display }}</b> del {{ $orden->padre->fecha_recoleccion->horaLocal()->format('d/m/Y') }}.
        </td></tr>
    </table>
@endif
@if ($orden->subnotas->isNotEmpty())
    <table cellpadding="6" style="width:100%;margin-top:10px;">
        <tr><td style="background-color:#f3f4f6;font-size:10px;color:#374151;">
            Mercancía pendiente de esta nota, amparada en:
            {{ $orden->subnotas->map(fn ($s) => $s->folio_display)->implode(', ') }}.
        </td></tr>
    </table>
@endif

<table border="1" cellpadding="6" style="width:100%;margin-top:14px;">
    <thead>
        <tr style="background-color:#26437D;color:#ffffff;">
            <th>Prenda</th>
            <th>Recibido</th>
            <th>Entregado</th>
            <th>Diferencia</th>
        </tr>
    </thead>
    <tbody>
        @foreach ($orden->detalle as $linea)
            @php
                $recibido = $linea->cantidad_entrada;
                $entregado = $linea->cantidad_salida ?? $linea->cantidad_entrada;
            @endphp
            <tr>
                <td>
                    {{ $linea->servicio->descripcion }}
                    @if ($linea->condicion_prenda === 'nueva')
                        <span style="background-color:#17A9E0;color:#ffffff;font-size:9px;">Nueva</span>
                    @elseif ($linea->condicion_prenda === 'usada')
                        <span style="background-color:#6b7280;color:#ffffff;font-size:9px;">Usada</span>
                    @endif
                    @if ($linea->es_desmanche)
                        <span style="background-color:#F39C12;color:#ffffff;font-size:9px;">Desmanche</span>
                    @endif
                </td>
                <td>{{ $recibido }}</td>
                <td>{{ $entregado }}</td>
                <td>{{ $recibido - $entregado }}</td>
            </tr>
        @endforeach
    </tbody>
</table>

@php $totalPiezas = $orden->detalle->sum(fn ($l) => $l->cantidad_salida ?? $l->cantidad_entrada); @endphp
<p style="text-align:right;font-size:13px;margin-top:10px;"><b>Total de piezas: {{ $totalPiezas }}</b></p>

@php $incidencias = $orden->detalle->pluck('incidencias')->flatten(); @endphp
@if ($incidencias->isNotEmpty())
    <table border="1" cellpadding="6" style="width:100%;margin-top:18px;">
        <thead>
            <tr style="background-color:#26437D;color:#ffffff;"><th colspan="2">Incidencias Reportadas</th></tr>
        </thead>
        <tbody>
            @foreach ($orden->detalle as $linea)
                @foreach ($linea->incidencias as $incidencia)
                    <tr>
                        <td style="width:40%;">{{ $linea->servicio->descripcion }}</td>
                        <td style="width:60%;">{{ $incidencia->comentario ?? 'Sin descripción' }}</td>
                    </tr>
                @endforeach
            @endforeach
        </tbody>
    </table>
@endif

<p style="margin-top:30px;font-size:9px;color:#9ca3af;">Generado el {{ now()->horaLocal()->format('d/m/Y H:i') }} — Lavandería Vital Clean.</p>
