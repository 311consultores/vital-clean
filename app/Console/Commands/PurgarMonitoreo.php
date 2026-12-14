<?php

namespace App\Console\Commands;

use App\Http\Controllers\Operaciones\MonitorController;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

#[Signature('app:purgar-monitoreo')]
#[Description('Borra las sesiones de monitoreo de uso (y sus eventos/grabaciones) con más de 30 días')]
class PurgarMonitoreo extends Command
{
    public function handle(): int
    {
        $limite = Carbon::now()->subDays(MonitorController::DIAS_RETENCION);

        $idsVencidos = DB::table('mon_sesiones')
            ->where('inicio', '<', $limite)
            ->pluck('id');

        if ($idsVencidos->isEmpty()) {
            $this->info('Nada que purgar.');

            return self::SUCCESS;
        }

        foreach ($idsVencidos->chunk(500) as $lote) {
            DB::table('mon_rrweb')->whereIn('sesion_id', $lote)->delete();
            DB::table('mon_eventos')->whereIn('sesion_id', $lote)->delete();
            DB::table('mon_sesiones')->whereIn('id', $lote)->delete();
        }

        $this->info("Purgadas {$idsVencidos->count()} sesiones de monitoreo anteriores a {$limite->toDateString()}.");

        return self::SUCCESS;
    }
}
