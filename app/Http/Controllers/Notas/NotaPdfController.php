<?php

namespace App\Http\Controllers\Notas;

use App\Http\Controllers\Controller;
use App\Models\NotaRemision;
use Illuminate\Http\Response;
use TCPDF;

/**
 * PDF de la nota de remisión, para compartir con el cliente por WhatsApp
 * (ver App\Support\WhatsApp). La ruta es pública pero exige URL firmada
 * (middleware 'signed'): el cliente externo no tiene cuenta en el sistema,
 * así que no puede autenticarse, pero tampoco queremos que cualquiera
 * adivine folios consecutivos y descargue notas ajenas.
 *
 * El PDF nunca muestra precios (para ningún rol): el precio se informa al
 * cliente por su factura, no por esta nota de remisión.
 *
 * Se usa TCPDF en vez de Dompdf porque Dompdf depende de la extensión
 * ext-dom, que el hosting de producción no tiene instalada en ninguna
 * versión de PHP 8.3+ (solo en la 8.2, y el proyecto requiere PHP ^8.3).
 * TCPDF no necesita ext-dom, así que evita bajar la versión de PHP de
 * todo el sitio solo por esta pantalla.
 */
class NotaPdfController extends Controller
{
    public function show(NotaRemision $orden): Response
    {
        $orden->load('cliente', 'detalle.servicio', 'detalle.incidencias', 'padre', 'subnotas');

        $html = view('notas.pdf', compact('orden'))->render();

        $pdf = new TCPDF('P', 'mm', 'LETTER', true, 'UTF-8', false);
        $pdf->SetCreator('Vital Clean');
        $pdf->SetAuthor('Vital Clean');
        $pdf->SetTitle('Nota '.$orden->folio_display);
        $pdf->setPrintHeader(false);
        $pdf->setPrintFooter(false);
        $pdf->SetMargins(12, 12, 12);
        $pdf->SetAutoPageBreak(true, 12);
        $pdf->AddPage();
        $pdf->writeHTML($html, true, false, true, false, '');

        $nombreArchivo = 'nota-'.$orden->folio_display.'.pdf';

        return new Response($pdf->Output($nombreArchivo, 'S'), 200, [
            'Content-Type' => 'application/pdf',
            'Content-Disposition' => 'inline; filename="'.$nombreArchivo.'"',
        ]);
    }
}
