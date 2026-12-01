<?php
/**
 * Sala de Mando · endpoint de datos (JSON).
 * Devuelve:
 *   - delegaciones: FeatureCollection (delegaciones_geo) con 3 métricas por
 *     delegación: demanda (tickets+DIF), inversión (obra ejercida) y
 *     rentabilidad (voto PAN % agregado de las secciones que caen dentro).
 *   - trips: muestra de recorridos reales de Qrobici (polilínea RECORRIDO
 *     decodificada) como paths [[lng,lat],...] para la capa de estelas.
 *   - kpis: totales para los contadores de la escena.
 * Reutiliza las funciones de ejecutivo/lib.php. Cacheado 30 min y resiliente:
 * si el remoto de Qrobici falla, igual regresa delegaciones + kpis.
 */
declare(strict_types=1);
require_once __DIR__ . '/config.php';                 // guard: require_module('salademando')
require_once __DIR__ . '/../ejecutivo/lib.php';       // ej_pdo, ej_matriz, ej_electoral, ej_deleg_punto, ej_bbox_qro, ej_delegaciones

header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store');

$cache = sys_get_temp_dir() . '/salademando_v3.json';
if (!isset($_GET['fresh']) && is_file($cache) && (time() - filemtime($cache)) < 1800) {
    readfile($cache);
    exit;
}

/** Centroide aproximado (promedio del primer anillo) de una geometría GeoJSON. */
function sdm_centroide(array $geom): ?array {
    $ring = null;
    if (($geom['type'] ?? '') === 'Polygon')            $ring = $geom['coordinates'][0] ?? null;
    elseif (($geom['type'] ?? '') === 'MultiPolygon')   $ring = $geom['coordinates'][0][0] ?? null;
    if (!$ring) return null;
    $sx = 0.0; $sy = 0.0; $n = 0;
    foreach ($ring as $pt) { $sx += (float)$pt[0]; $sy += (float)$pt[1]; $n++; }
    return $n ? [$sy / $n, $sx / $n] : null;          // [lat, lng]
}

try {
    $pdo    = ej_pdo();
    $matriz = ej_matriz($pdo);
    $kpis   = ej_kpis($pdo);
} catch (Throwable $e) {
    http_response_code(500);
    echo json_encode(['error' => 'No se pudo leer la base del portal.']);
    exit;
}

// --- Rentabilidad electoral (voto PAN %) agregada por delegación ------------
$rent = [];   // nombre => ['num'=>Σ(pan·val), 'den'=>Σ val]
try {
    $elec = ej_electoral($pdo);
    foreach ($elec['geo']['features'] as $f) {
        $s    = (int)($f['properties']['s'] ?? 0);
        $info = $elec['sec'][$s] ?? null;
        if (!$info || $info['pan'] === null) continue;
        $c = sdm_centroide($f['geometry'] ?? []);
        if (!$c) continue;
        $d = ej_deleg_punto($pdo, $c[0], $c[1]);
        if (!$d) continue;
        $val = (float)($info['val'] ?? 0);
        if ($val <= 0) continue;
        $rent[$d]['num'] = ($rent[$d]['num'] ?? 0) + (float)$info['pan'] * $val;
        $rent[$d]['den'] = ($rent[$d]['den'] ?? 0) + $val;
    }
} catch (Throwable $e) { /* rentabilidad opcional */ }

// --- Delegaciones (polígonos + 3 métricas) ----------------------------------
$features = [];
try {
    foreach ($pdo->query("SELECT nombre, geojson FROM delegaciones_geo ORDER BY nombre") as $row) {
        $g = json_decode((string)$row['geojson'], true);
        if (!is_array($g)) continue;
        $nombre    = (string)$row['nombre'];
        $m         = $matriz[$nombre] ?? null;
        $demanda   = $m ? ((int)$m['tickets'] + (int)$m['dif']) : 0;
        $inversion = $m ? (float)$m['inv'] : 0.0;
        $r         = $rent[$nombre] ?? null;
        $rentab    = ($r && $r['den'] > 0) ? round($r['num'] / $r['den'], 1) : 0.0;
        $features[] = [
            'type'       => 'Feature',
            'geometry'   => $g,
            'properties' => [
                'nombre'       => $nombre,
                'demanda'      => $demanda,
                'inversion'    => round($inversion),
                'rentabilidad' => $rentab,
                'tickets'      => $m ? (int)$m['tickets'] : 0,
                'dif'          => $m ? (int)$m['dif'] : 0,
                'obras'        => $m ? (int)$m['obras'] : 0,
            ],
        ];
    }
} catch (Throwable $e) { /* sin delegaciones no hay escena */ }

// --- Viajes Qrobici (muestra de recorridos reales) --------------------------
$trips = [];
try {
    require_once __DIR__ . '/../qrobici/lib_polyline.php';   // qrb_polyline_decode
    @ini_set('memory_limit', '256M');
    [$minLat, $maxLat, $minLng, $maxLng] = ej_bbox_qro();
    $cfg = require __DIR__ . '/../../config/config.php';
    $qd  = $cfg['modulos']['qrobici']['db'];
    $dsn = sprintf('mysql:host=%s;port=%d;dbname=%s;charset=%s', $qd['host'], (int)$qd['port'], $qd['name'], $qd['charset'] ?? 'utf8mb4');
    $q   = new PDO($dsn, $qd['user'], $qd['pass'], [
        PDO::ATTR_ERRMODE                   => PDO::ERRMODE_EXCEPTION,
        PDO::ATTR_TIMEOUT                   => 8,
        PDO::MYSQL_ATTR_USE_BUFFERED_QUERY  => false,
    ]);
    $st = $q->query("SELECT RECORRIDO FROM dwh_viajes
                      WHERE RECORRIDO IS NOT NULL AND RECORRIDO<>'' AND UPPER(RECORRIDO)<>'NULL'
                      LIMIT 6000");
    $MAX_TRIPS = 650; $MAX_PTS = 36;
    foreach ($st as $row) {
        $line = qrb_polyline_decode((string)$row['RECORRIDO']);
        $n = count($line);
        if ($n < 4) continue;
        $step = (int)max(1, floor($n / $MAX_PTS));
        $path = [];
        for ($i = 0; $i < $n; $i += $step) {
            $p = $line[$i];
            if ($p[0] >= $minLat && $p[0] <= $maxLat && $p[1] >= $minLng && $p[1] <= $maxLng)
                $path[] = [round($p[1], 5), round($p[0], 5)];   // [lng, lat]
        }
        if (count($path) < 4) continue;
        $trips[] = $path;
        if (count($trips) >= $MAX_TRIPS) break;
    }
} catch (Throwable $e) { /* trips opcional: la escena 3D funciona sin ellos */ }

// --- WiFi gratuito (puntos ubicados, capa de luces) ------------------------
$wifi = [];
try {
    foreach ($pdo->query("SELECT nombre, delegacion_geo, lng, lat FROM wifi_puntos
                          WHERE activo=1 AND lat IS NOT NULL AND lng IS NOT NULL") as $r)
        $wifi[] = [
            'n' => (string)$r['nombre'],
            'd' => $r['delegacion_geo'],
            'p' => [round((float)$r['lng'], 6), round((float)$r['lat'], 6)],   // [lng, lat]
        ];
} catch (Throwable $e) { /* capa opcional */ }

$payload = [
    'generado'     => date('c'),
    'delegaciones' => ['type' => 'FeatureCollection', 'features' => $features],
    'trips'        => $trips,
    'wifi'         => $wifi,
    'kpis'         => [
        'reportes'  => (int)($kpis['zendesk']['n'] ?? 0),
        'dif'       => (int)($kpis['dif']['n'] ?? 0),
        'inversion' => (float)($kpis['obras']['inv'] ?? 0),
        'obras'     => (int)($kpis['obras']['n'] ?? 0),
        'viajes'    => count($trips),
        'wifi'      => count($wifi),
    ],
];

$json = json_encode($payload, JSON_UNESCAPED_UNICODE);
if ($features) @file_put_contents($cache, $json);   // solo cachea si hubo escena
echo $json;
