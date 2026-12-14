<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Monitoreo de uso (equivalente interno a Hotjar, portado del mismo
 * diseño usado en CRM-FDR): cómo se usa el sistema y dónde falla.
 * Todo se purga solo a los 30 días (Console\Commands\PurgarMonitoreo).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('mon_sesiones', function (Blueprint $table) {
            $table->string('id', 40)->primary();
            $table->unsignedBigInteger('usuario_id');
            $table->string('usuario_nombre', 120)->nullable();
            $table->string('rol', 20)->nullable();
            $table->dateTime('inicio');
            $table->dateTime('fin');
            $table->string('dispositivo', 10)->nullable();
            $table->string('navegador', 60)->nullable();
            $table->string('pantalla', 20)->nullable();
            $table->unsignedInteger('paginas')->default(0);
            $table->unsignedInteger('clics')->default(0);
            $table->unsignedInteger('rage')->default(0);
            $table->unsignedInteger('muertos')->default(0);
            $table->unsignedInteger('errores_js')->default(0);
            $table->unsignedInteger('errores_red')->default(0);
            $table->unsignedInteger('errores_uso')->default(0);

            $table->index('inicio', 'idx_mon_ses_inicio');
            $table->index(['usuario_id', 'inicio'], 'idx_mon_ses_usuario');
        });

        Schema::create('mon_eventos', function (Blueprint $table) {
            $table->id();
            $table->string('sesion_id', 40);
            $table->unsignedInteger('pv')->default(1);
            $table->string('tipo', 14);
            $table->string('pagina', 60)->nullable();
            $table->string('dispositivo', 10)->nullable();
            $table->unsignedBigInteger('ts');
            $table->smallInteger('x')->nullable();
            $table->integer('y')->nullable();
            $table->string('sel', 160)->nullable();
            $table->string('txt', 60)->nullable();
            $table->string('clave', 190)->nullable();
            $table->integer('estado')->nullable();
            $table->integer('ms')->nullable();
            $table->string('detalle', 500)->nullable();
            $table->dateTime('creado_en')->useCurrent();

            $table->index(['sesion_id', 'ts'], 'idx_mon_ev_sesion');
            $table->index(['tipo', 'creado_en'], 'idx_mon_ev_tipo');
            $table->index(['pagina', 'tipo', 'creado_en'], 'idx_mon_ev_pagina');
        });

        // clave(120) requiere SQL crudo: Blueprint no soporta índices con
        // prefijo de longitud sobre una columna VARCHAR(190). sqlite (usado
        // en los tests) tampoco soporta esta sintaxis.
        if (Schema::getConnection()->getDriverName() === 'mysql') {
            DB::statement('ALTER TABLE mon_eventos ADD INDEX idx_mon_ev_clave (clave(120), creado_en)');
        }

        Schema::create('mon_rrweb', function (Blueprint $table) {
            $table->id();
            $table->string('sesion_id', 40);
            $table->unsignedInteger('pv');
            $table->unsignedInteger('seq');
            $table->string('pagina', 60)->nullable();
            $table->binary('datos'); // gzip crudo; ampliado a MEDIUMBLOB abajo
            $table->dateTime('creado_en')->useCurrent();

            $table->index(['sesion_id', 'pv', 'seq'], 'idx_mon_rr_sesion');
            $table->index('creado_en', 'idx_mon_rr_fecha');
        });

        // Blueprint no tiene un tipo MEDIUMBLOB (BLOB normal tope en 64 KB;
        // un lote de grabación puede llegar a los 3 MB que valida el
        // controlador), así que se amplía con SQL crudo.
        if (Schema::getConnection()->getDriverName() === 'mysql') {
            DB::statement('ALTER TABLE mon_rrweb MODIFY datos MEDIUMBLOB NOT NULL');
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('mon_rrweb');
        Schema::dropIfExists('mon_eventos');
        Schema::dropIfExists('mon_sesiones');
    }
};
