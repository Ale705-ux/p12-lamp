<?php
/* API en JSON que consulta la página cada pocos segundos para actualizarse sin recargar.
   GET  api.php          -> estado actual (métricas y base de datos)
   POST api.php?visita=1 -> registra una visita nueva y devuelve el estado */
require __DIR__ . '/lib.php';
header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store');
$t0 = microtime(true);
if (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST' && isset($_GET['visita'])) {
    try { if ($pdo = db()) registrar_visita($pdo); } catch (Throwable $e) {}
}
$db = datos_db();
echo json_encode([
    'hora'     => date('H:i:s'),
    'fecha'    => date('d/m/Y'),
    'metricas' => metricas(),
    'db'       => $db,
    'ms'       => round((microtime(true) - $t0) * 1000, 2),
], JSON_UNESCAPED_UNICODE);
