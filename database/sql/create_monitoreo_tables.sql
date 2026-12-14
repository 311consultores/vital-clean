-- Monitoreo de uso (equivalente interno a Hotjar, portado del mismo diseño
-- usado en CRM-FDR): cómo se usa el sistema y dónde falla. Panel exclusivo
-- de ADMIN en /operaciones/monitoreo. Todo se purga solo a los 30 días
-- (comando `app:purgar-monitoreo`, programado a diario en routes/console.php).
--
-- Alternativa recomendada: en Terminal (cPanel), `php artisan migrate --force`
-- aplica esta misma migración de forma segura e idempotente.

CREATE TABLE IF NOT EXISTS `mon_sesiones` (
  `id` varchar(40) NOT NULL,
  `usuario_id` bigint(20) unsigned NOT NULL,
  `usuario_nombre` varchar(120) DEFAULT NULL,
  `rol` varchar(20) DEFAULT NULL,
  `inicio` datetime NOT NULL,
  `fin` datetime NOT NULL,
  `dispositivo` varchar(10) DEFAULT NULL,
  `navegador` varchar(60) DEFAULT NULL,
  `pantalla` varchar(20) DEFAULT NULL,
  `paginas` int(10) unsigned NOT NULL DEFAULT 0,
  `clics` int(10) unsigned NOT NULL DEFAULT 0,
  `rage` int(10) unsigned NOT NULL DEFAULT 0,
  `muertos` int(10) unsigned NOT NULL DEFAULT 0,
  `errores_js` int(10) unsigned NOT NULL DEFAULT 0,
  `errores_red` int(10) unsigned NOT NULL DEFAULT 0,
  `errores_uso` int(10) unsigned NOT NULL DEFAULT 0,
  PRIMARY KEY (`id`),
  KEY `idx_mon_ses_inicio` (`inicio`),
  KEY `idx_mon_ses_usuario` (`usuario_id`,`inicio`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `mon_eventos` (
  `id` bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  `sesion_id` varchar(40) NOT NULL,
  `pv` int(10) unsigned NOT NULL DEFAULT 1,
  `tipo` varchar(14) NOT NULL,
  `pagina` varchar(60) DEFAULT NULL,
  `dispositivo` varchar(10) DEFAULT NULL,
  `ts` bigint(20) unsigned NOT NULL,
  `x` smallint(6) DEFAULT NULL,
  `y` int(11) DEFAULT NULL,
  `sel` varchar(160) DEFAULT NULL,
  `txt` varchar(60) DEFAULT NULL,
  `clave` varchar(190) DEFAULT NULL,
  `estado` int(11) DEFAULT NULL,
  `ms` int(11) DEFAULT NULL,
  `detalle` varchar(500) DEFAULT NULL,
  `creado_en` datetime NOT NULL DEFAULT current_timestamp(),
  PRIMARY KEY (`id`),
  KEY `idx_mon_ev_sesion` (`sesion_id`,`ts`),
  KEY `idx_mon_ev_tipo` (`tipo`,`creado_en`),
  KEY `idx_mon_ev_pagina` (`pagina`,`tipo`,`creado_en`),
  KEY `idx_mon_ev_clave` (`clave`(120),`creado_en`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `mon_rrweb` (
  `id` bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  `sesion_id` varchar(40) NOT NULL,
  `pv` int(10) unsigned NOT NULL,
  `seq` int(10) unsigned NOT NULL,
  `pagina` varchar(60) DEFAULT NULL,
  `datos` mediumblob NOT NULL,
  `creado_en` datetime NOT NULL DEFAULT current_timestamp(),
  PRIMARY KEY (`id`),
  KEY `idx_mon_rr_sesion` (`sesion_id`,`pv`,`seq`),
  KEY `idx_mon_rr_fecha` (`creado_en`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
