<?php
/**
 * Sala de Mando · config (shim homologado al portal).
 * Módulo de solo lectura: cruza delegaciones_geo + matriz + electoral + Qrobici
 * remoto para un gemelo digital 3D. Guard: require_module('salademando').
 */
declare(strict_types=1);

if (PHP_SAPI !== 'cli') {
    require_once __DIR__ . '/../../core/guard.php';
    require_module('salademando');
}

$__c = require __DIR__ . '/../../config/config.php';

return [
    'db'           => $__c['db'],
    'zona_horaria' => 'America/Mexico_City',
];
