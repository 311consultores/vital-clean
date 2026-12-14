<?php

return [
    // Interruptor de emergencia: en false, el endpoint de ingesta rechaza
    // todo lote sin tocar la base de datos (el tracker en el cliente sigue
    // corriendo, pero deja de tener a dónde enviar).
    'activo' => env('MONITOREO_ACTIVO', true),
];
