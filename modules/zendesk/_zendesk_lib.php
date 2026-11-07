<?php
/**
 * _zendesk_lib.php — Conector Zendesk: mapeo de campos, sincronización de
 * estructura (crece columnas en `tickets`) e import (upsert por ticket_id).
 */
declare(strict_types=1);

/**
 * Normaliza un nombre de delegación a una de las 7 OFICIALES de Querétaro
 * (devuelve el nombre canónico tal como está en cat_delegacion). Cualquier otro
 * valor (ULID suelto, "X", nombre de colonia…) devuelve null, para NO crear
 * delegaciones basura en el catálogo.
 */
function zd_deleg_canon(?string $s): ?string {
    $s = trim((string)$s);
    if ($s === '') return null;
    $k = mb_strtoupper($s, 'UTF-8');
    $k = strtr($k, ['Á'=>'A','É'=>'E','Í'=>'I','Ó'=>'O','Ú'=>'U','Ü'=>'U','Ñ'=>'N']);
    $k = preg_replace('/\s+/', ' ', trim($k));
    static $map = [
        'CAYETANO RUBIO'             => 'CAYETANO RUBIO',
        'VILLA CAYETANO RUBIO'       => 'CAYETANO RUBIO',
        'CENTRO HISTORICO'           => 'CENTRO HISTORICO',
        'EPIGMENIO GONZALEZ'         => 'EPIGMENIO GONZÁLEZ',
        'FELIPE CARRILLO PUERTO'     => 'FELIPE CARRILLO PUERTO',
        'FELIX OSORES SOTOMAYOR'     => 'FELIX OSORES SOTOMAYOR',
        'JOSEFA VERGARA Y HERNANDEZ' => 'JOSEFA VERGARA Y HERNÁNDEZ',
        'SANTA ROSA JAUREGUI'        => 'SANTA ROSA JÁUREGUI',
    ];
    return $map[$k] ?? null;
}

/**
 * Extrae un teléfono MX (10 dígitos) del texto, TOLERANDO separadores
 * (espacios, guiones, puntos, paréntesis) y prefijo de país (+52 / 52 / 521).
 * Zendesk no llena el campo "Teléfono"; el ciudadano lo escribe en el
 * mensaje/descripción en cualquier formato:
 *     524422233117 · +524422233117 · 4422233117 · (442)2233117 · 4422-233-117
 *
 * Devuelve ['tel'=>'4422233117', 'conf'=>1|2|3, 'origen'=>'...'] o null.
 * Confianza:
 *   3 (alta)  = hay palabra de contacto cerca (tel/cel/whatsapp…) O prefijo +52
 *   2 (media) = 10 dígitos corridos, sin separadores ni otra pista
 *   1 (baja)  = reconstruido de una ristra con separadores, sin más contexto
 *               (podría ser una fecha/CP pegados; conviene revisarlo)
 * Recorre TODOS los candidatos y se queda con el de mayor confianza.
 */
function zd_extraer_telefono_detalle(string ...$textos): ?array {
    $kw = '/tel[eé]?|cel|whats|n[uú]mero|contacto|llam|comunic|m[oó]vil/i';
    $best = null;
    foreach ($textos as $t) {
        if ($t === '') continue;
        // ristra telefónica: arranca en dígito o '(', tolera dígitos/separadores, cierra en dígito
        // nota: el punto NO es separador (evita pegar coordenadas tipo "20.60545435")
        if (!preg_match_all('/\+?[\d(][\d()\- ]{8,18}\d/', $t, $m, PREG_OFFSET_CAPTURE)) continue;
        foreach ($m[0] as [$raw, $off]) {
            $n  = preg_replace('/\D+/', '', $raw);   // solo dígitos
            $cc = false;
            if (strlen($n) === 13 && str_starts_with($n, '521'))    { $n = substr($n, 3); $cc = true; } // +521 (histórico)
            elseif (strlen($n) === 12 && str_starts_with($n, '52')) { $n = substr($n, 2); $cc = true; } // +52
            elseif (strlen($n) === 11 && $n[0] === '1')             { $n = substr($n, 1); }              // 1 + 10
            if (strlen($n) !== 10 || $n[0] === '0' || $n[0] === '1') continue; // lada inválida

            $tuvo_sep = (bool)preg_match('/\D/', $raw);                 // tenía separadores
            $ini  = max(0, $off - 28);
            $prev = strtr(strtolower(substr($t, $ini, $off - $ini)),
                          ['á'=>'a','é'=>'e','í'=>'i','ó'=>'o','ú'=>'u']);
            $tuvo_kw = (bool)preg_match($kw, $prev);                    // palabra de contacto cerca

            if ($tuvo_kw)        $cur = ['tel'=>$n, 'conf'=>3, 'origen'=>'palabra de contacto cerca'];
            elseif ($cc)         $cur = ['tel'=>$n, 'conf'=>3, 'origen'=>'prefijo de país (+52)'];
            elseif (!$tuvo_sep)  $cur = ['tel'=>$n, 'conf'=>2, 'origen'=>'10 dígitos corridos'];
            else                 $cur = ['tel'=>$n, 'conf'=>1, 'origen'=>'reconstruido de separadores'];

            if ($best === null || $cur['conf'] > $best['conf']) $best = $cur;
            if ($best['conf'] === 3) return $best;                     // ya no mejora
        }
    }
    return $best;
}

/** Igual que _detalle pero devuelve solo los 10 dígitos (o null). Compat. */
function zd_extraer_telefono(string ...$textos): ?string {
    return zd_extraer_telefono_detalle(...$textos)['tel'] ?? null;
}

/** GET autenticado a Zendesk (Basic: email/token : api_token). */
function zd_get(string $url, string $user, string $token): array {
    $ch = curl_init($url);
    curl_setopt_array($ch, [
        CURLOPT_USERPWD        => $user . ':' . $token,
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_HTTPHEADER     => ['Content-Type: application/json'],
        // Mantener por debajo del FcgidIOTimeout de MAMP (def. 40s): si Zendesk
        // tarda, fallamos limpio con un error legible en vez de que Apache mate
        // el worker PHP ("incomplete headers"). NOSIGNAL evita cuelgues de DNS.
        CURLOPT_TIMEOUT        => 25,
        CURLOPT_CONNECTTIMEOUT => 8,
        CURLOPT_NOSIGNAL       => 1,
        CURLOPT_ACCEPT_ENCODING => '',   // habilita gzip: payloads de 1000 tickets bajan mucho más rápido
    ]);
    $body   = curl_exec($ch);
    $status = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
    $errno  = curl_errno($ch);
    $err    = curl_error($ch);
    curl_close($ch);
    if ($body === false) throw new RuntimeException("cURL($errno): " . ($err ?: 'sin detalle') . " · URL " . preg_replace('/\?.*/', '', $url));
    return [$status, (string)$body];
}

/** Normaliza el subdominio: acepta "municipioqueretaro", "https://municipioqueretaro"
 *  o "https://municipioqueretaro.zendesk.com" y devuelve solo "municipioqueretaro". */
function zd_sub(array $api): string {
    $s = (string)($api['subdomain'] ?? '');
    $s = preg_replace('#^https?://#i', '', $s);          // quita esquema
    $s = preg_replace('#\.zendesk\.com.*$#i', '', $s);   // quita dominio/ruta si los pusieron
    return trim($s, "/ \t");
}

/** Busca tickets en la Search API. Devuelve [resultados, error, total, query]. */
function zd_buscar(array $api, string $desde, string $hasta, string $tag, int $limite): array {
    $partes = ['type:ticket'];
    if ($tag !== '')   $partes[] = 'tags:' . $tag;
    if ($desde !== '') $partes[] = 'created>=' . $desde;
    if ($hasta !== '') $partes[] = 'created<=' . $hasta;
    $query = implode(' ', $partes);
    $url = 'https://' . zd_sub($api) . '.zendesk.com/api/v2/search.json?query='
         . urlencode($query) . '&sort_by=created_at&sort_order=desc';
    $res = []; $err = ''; $total = 0; $pages = 0;
    try {
        while ($url && count($res) < $limite && $pages < 60) {
            $pages++;
            [$status, $body] = zd_get($url, $api['user'] ?? '', $api['token'] ?? '');
            if ($status !== 200) { $err = "HTTP $status. " . substr($body, 0, 300); break; }
            $data = json_decode($body, true);
            if (!is_array($data)) { $err = 'Respuesta no es JSON válido.'; break; }
            $total = $data['count'] ?? $total;
            foreach (($data['results'] ?? []) as $r) { $res[] = $r; if (count($res) >= $limite) break; }
            $url = $data['next_page'] ?? null;
        }
    } catch (Throwable $e) { $err = $e->getMessage(); }
    return [$res, $err, $total, $query];
}

/**
 * Exportación INCREMENTAL de tickets (sin el límite de 1000 de la Search API).
 * Pagina por cursor de tiempo: pasa $url = next_page de la página previa, o ''
 * para arrancar desde $startTs (unix). Devuelve la página parseada.
 *   ['tickets'=>[], 'next'=>url|null, 'end_time'=>int, 'fin'=>bool, 'count'=>int]
 *   o ['rate_limited'=>true] / ['error'=>msg]
 */
function zd_incremental(array $api, string $url, int $startTs = 0): array {
    if ($url === '') {
        $url = 'https://' . zd_sub($api) . '.zendesk.com/api/v2/incremental/tickets.json?start_time=' . max(0, $startTs);
    }
    try {
        [$status, $body] = zd_get($url, $api['user'] ?? '', $api['token'] ?? '');
    } catch (Throwable $e) { return ['error' => $e->getMessage()]; }
    if ($status === 429) return ['rate_limited' => true];
    if ($status !== 200) return ['error' => "HTTP $status: " . substr($body, 0, 200)];
    $d = json_decode($body, true);
    if (!is_array($d)) return ['error' => 'Respuesta no es JSON válido.'];
    return [
        'tickets'  => $d['tickets'] ?? [],
        'next'     => $d['next_page'] ?? null,
        'end_time' => (int)($d['end_time'] ?? 0),
        'fin'      => !empty($d['end_of_stream']),
        'count'    => (int)($d['count'] ?? 0),
    ];
}

/** Guarda los errores por ticket de una importación en zendesk_import_errores. */
function zd_log_errores(PDO $pdo, array $errs, string $origen): void {
    if (!$errs) return;
    try {
        $pdo->exec("CREATE TABLE IF NOT EXISTS zendesk_import_errores (
            id           INT UNSIGNED NOT NULL AUTO_INCREMENT,
            ejecutado_en TIMESTAMP    NOT NULL DEFAULT CURRENT_TIMESTAMP,
            ticket_id    VARCHAR(30)  NULL,
            mensaje      TEXT         NULL,
            origen       VARCHAR(20)  NULL,
            PRIMARY KEY (id), KEY idx_fecha (ejecutado_en)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
        $st = $pdo->prepare("INSERT INTO zendesk_import_errores (ticket_id,mensaje,origen) VALUES (?,?,?)");
        foreach ($errs as $e) {
            $tid = null; $msg = (string)$e;
            if (preg_match('/^#(\S+):\s*(.*)$/s', (string)$e, $m)) { $tid = $m[1]; $msg = $m[2]; }
            $st->execute([$tid, mb_substr($msg, 0, 1000), $origen]);
        }
    } catch (Throwable $e) { /* el visor de errores no debe romper el import */ }
}

/** Carga el mapeo activo (guardar=1) desde la tabla zendesk_mapeo. */
function zd_cargar_mapeo(PDO $pdo): array {
    try {
        return $pdo->query("SELECT campo_id,nombre,columna,tipo,estandar,guardar
                              FROM zendesk_mapeo WHERE guardar=1 ORDER BY orden")->fetchAll(PDO::FETCH_ASSOC);
    } catch (Throwable $e) { return []; }
}

/** Columnas que YA existen en `tickets`. */
function zd_columnas_tickets(PDO $pdo): array {
    $c = $pdo->query("SELECT COLUMN_NAME FROM information_schema.COLUMNS
                       WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME='tickets'")->fetchAll(PDO::FETCH_COLUMN);
    return array_map('strtolower', $c);
}

/** Tipo SQL para una columna nueva según el tipo lógico del mapeo. */
function zd_sql_tipo(string $tipo): string {
    switch ($tipo) {
        case 'textolargo': return 'TEXT NULL';
        case 'fecha':      return 'DATETIME NULL';
        case 'decimal':    return 'DECIMAL(14,4) NULL';
        case 'entero':     return 'BIGINT NULL';
        default:           return 'VARCHAR(255) NULL';
    }
}

/**
 * Sincroniza la estructura: agrega a `tickets` las columnas del mapeo que
 * falten (los campos 'geo' usan latitud/longitud existentes). Idempotente.
 * Devuelve [agregadas[], ya_existian_n].
 */
function zd_sincronizar_estructura(PDO $pdo, array $mapeo): array {
    $existentes = zd_columnas_tickets($pdo);
    $agregadas = [];

    // columnas de servicio del conector
    $servicio = [
        'zd_raw'         => 'LONGTEXT NULL',
        'zd_importado_en'=> 'DATETIME NULL',
    ];
    foreach ($servicio as $col => $def) {
        if (!in_array($col, $existentes, true)) {
            $pdo->exec("ALTER TABLE tickets ADD COLUMN `$col` $def");
            $existentes[] = $col; $agregadas[] = $col;
        }
    }

    foreach ($mapeo as $m) {
        if ($m['tipo'] === 'geo') continue;                 // usa latitud/longitud existentes
        $col = strtolower($m['columna']);
        if ($col === '' || in_array($col, $existentes, true)) continue;
        if (!preg_match('/^[a-z0-9_]{1,64}$/', $col)) continue;  // nombre seguro
        $pdo->exec("ALTER TABLE tickets ADD COLUMN `$col` " . zd_sql_tipo($m['tipo']));
        $existentes[] = $col; $agregadas[] = $col;
    }

    // Auto-ensanche: campos 'textolargo' que ya existen como VARCHAR -> TEXT
    // (evita "Data too long" cuando un campo creció de tamaño en Zendesk).
    $tipo_actual = [];
    $rs = $pdo->query("SELECT LOWER(COLUMN_NAME) c, LOWER(DATA_TYPE) d
                       FROM information_schema.COLUMNS
                       WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME='tickets'");
    foreach ($rs as $r) $tipo_actual[$r['c']] = $r['d'];
    foreach ($mapeo as $m) {
        if ($m['tipo'] !== 'textolargo') continue;
        $col = strtolower($m['columna']);
        if (!preg_match('/^[a-z0-9_]{1,64}$/', $col)) continue;
        if (!isset($tipo_actual[$col])) continue;
        if (!in_array($tipo_actual[$col], ['text','mediumtext','longtext','tinytext'], true)) {
            $pdo->exec("ALTER TABLE tickets MODIFY `$col` TEXT NULL");
            $agregadas[] = $col . ' (→TEXT)';
        }
    }
    return [$agregadas, count($existentes)];
}

/** Lee un custom field del ticket por id. */
function zd_cf(array $ticket, string $id) {
    foreach (($ticket['custom_fields'] ?? []) as $f) {
        if ((string)$f['id'] === $id) return $f['value'];
    }
    return null;
}

/** Valor de un campo estándar del ticket. */
function zd_std(array $ticket, string $campo_id) {
    switch ($campo_id) {
        case 'std_id':          return $ticket['id'] ?? null;
        case 'std_created_at':  return $ticket['created_at'] ?? null;
        case 'std_updated_at':  return $ticket['updated_at'] ?? null;
        case 'std_subject':     return $ticket['subject'] ?? ($ticket['raw_subject'] ?? null);
        case 'std_description': return $ticket['description'] ?? null;
        case 'std_status':      return $ticket['status'] ?? null;
        case 'std_priority':    return $ticket['priority'] ?? null;
        case 'std_tags':        return isset($ticket['tags']) ? implode(',', (array)$ticket['tags']) : null;
    }
    return null;
}

/** Normaliza una fecha ISO de Zendesk a 'Y-m-d H:i:s' (o null). */
function zd_fecha($v): ?string {
    if (!$v) return null;
    $t = strtotime((string)$v);
    return $t ? date('Y-m-d H:i:s', $t) : null;
}

/**
 * Busca (o crea) una fila de catálogo por nombre y devuelve su id.
 * $tabla debe ser un catálogo controlado (cat_*). Cachea por request.
 */
function zd_get_or_create(PDO $pdo, string $tabla, ?string $nombre, array $extra = []): ?int {
    static $cache = [];
    static $ok = ['cat_estado','cat_prioridad','cat_canal','cat_canal_origen','cat_grupo','cat_tipo_servicio','cat_delegacion'];
    if (!in_array($tabla, $ok, true)) return null;
    $nombre = trim((string)$nombre);
    if ($nombre === '') return null;
    $key = $tabla . '|' . mb_strtolower($nombre);
    if (isset($cache[$key])) return $cache[$key];
    try {
        $st = $pdo->prepare("SELECT id FROM `$tabla` WHERE nombre = ? LIMIT 1");
        $st->execute([$nombre]);
        $id = $st->fetchColumn();
        if ($id === false) {
            $cols  = array_merge(['nombre' => $nombre], $extra);
            $names = array_keys($cols);
            $ph    = array_map(fn($c) => ':' . $c, $names);
            $ins = $pdo->prepare("INSERT INTO `$tabla` (`" . implode('`,`', $names) . "`) VALUES (" . implode(',', $ph) . ")");
            $p = []; foreach ($cols as $k => $v) $p[':' . $k] = $v;
            $ins->execute($p);
            $id = (int)$pdo->lastInsertId();
        }
        return $cache[$key] = (int)$id;
    } catch (Throwable $e) { return null; }
}

/** Status de Zendesk -> id de cat_estado (con flags es_cerrado/es_resuelto). */
function zd_estado_id(PDO $pdo, ?string $status): ?int {
    if (!$status) return null;
    $d = [
        'new'     => ['Nuevo', 0, 0],
        'open'    => ['Abierto', 0, 0],
        'pending' => ['Pendiente de Información', 0, 0],
        'hold'    => ['En proceso cuadrilla', 0, 0],
        'solved'  => ['Resuelto', 1, 1],
        'closed'  => ['Resuelto', 1, 1],
    ][strtolower($status)] ?? [ucfirst($status), 0, 0];
    return zd_get_or_create($pdo, 'cat_estado', $d[0], ['es_cerrado' => $d[1], 'es_resuelto' => $d[2]]);
}

/** Priority de Zendesk -> id de cat_prioridad. */
function zd_prioridad_id(PDO $pdo, ?string $p): ?int {
    if (!$p) return null;
    $d = ['low' => 'Normal', 'normal' => 'Normal', 'high' => 'High', 'urgent' => 'Urgent'][strtolower($p)] ?? ucfirst($p);
    return zd_get_or_create($pdo, 'cat_prioridad', $d);
}

/**
 * Metadatos de Zendesk para resolver etiquetas (igual que la vista que generaba
 * el CSV): nombres de grupos y opciones (value => label) de los campos tipo lista.
 * Se trae UNA vez por import. Si una llamada falla, ese mapa queda vacío y se usa
 * el valor crudo como respaldo.
 */
function zd_meta(array $api): array {
    $meta = ['grupos' => [], 'opc' => []];
    if (empty($api['subdomain'])) return $meta;

    // Cache en disco (1 h) para no re-pedir grupos/opciones en cada ventana del backfill.
    // v2: las opciones ahora guardan la hoja del dropdown jerárquico (sin "Categoría::").
    $cacheFile = sys_get_temp_dir() . '/zd_meta_v2_' . md5((string)$api['subdomain']) . '.json';
    if (is_file($cacheFile) && (time() - filemtime($cacheFile)) < 3600) {
        $c = json_decode((string)@file_get_contents($cacheFile), true);
        if (is_array($c) && isset($c['grupos'])) return $c;
    }

    $base = 'https://' . zd_sub($api) . '.zendesk.com/api/v2/';
    $u = $api['user'] ?? ''; $t = $api['token'] ?? '';

    // Grupos (group_id -> nombre, p.ej. "Aseo Público")
    try {
        $url = $base . 'groups.json?page[size]=100';
        $guard = 0;
        while ($url && $guard++ < 20) {
            [$s, $b] = zd_get($url, $u, $t);
            if ($s !== 200) break;
            $d = json_decode($b, true);
            foreach (($d['groups'] ?? []) as $g) $meta['grupos'][(string)$g['id']] = $g['name'];
            $url = $d['next_page'] ?? ($d['links']['next'] ?? null);
        }
    } catch (Throwable $e) {}

    // Opciones de los campos lista que nos interesan (value -> label)
    $campos = ['30954708072347','30954716982683','30874463523099','31657758911387','32061554573851'];
    foreach ($campos as $fid) {
        try {
            [$s, $b] = zd_get($base . 'ticket_fields/' . $fid . '.json', $u, $t);
            if ($s !== 200) continue;
            $d = json_decode($b, true);
            $map = [];
            foreach (($d['ticket_field']['custom_field_options'] ?? []) as $o) {
                // Los dropdowns jerárquicos de Zendesk traen la ruta completa
                // "Categoría::Subcategoría"; nos quedamos con la hoja.
                $nm = (string)$o['name'];
                if (($pp = mb_strrpos($nm, '::')) !== false) $nm = trim(mb_substr($nm, $pp + 2));
                $map[(string)$o['value']] = $nm;
            }
            if ($map) $meta['opc'][$fid] = $map;
        } catch (Throwable $e) {}
    }
    @file_put_contents($cacheFile, json_encode($meta));
    return $meta;
}

/**
 * Catálogo de colonias/delegaciones (objetos personalizados de Zendesk).
 * Traduce el ULID que llega en el ticket a su nombre legible.
 * Devuelve ['col'=>[ulid=>['nombre','deleg']], 'deleg'=>[ulid=>nombre]].
 * Cachea por request. Si las tablas no existen aún, regresa mapas vacíos
 * (el importador sigue funcionando con el respaldo anterior).
 */
function zd_colonias_map(PDO $pdo): array {
    static $cache = null;
    if ($cache !== null) return $cache;
    $cache = ['col' => [], 'deleg' => []];
    try {
        $rs = $pdo->query("SELECT colonia_ulid, nombre, delegacion_nombre FROM zendesk_colonias");
        foreach ($rs as $r) {
            $cache['col'][$r['colonia_ulid']] = ['nombre' => $r['nombre'], 'deleg' => $r['delegacion_nombre']];
        }
        $rd = $pdo->query("SELECT delegacion_ulid, nombre FROM zendesk_delegaciones");
        foreach ($rd as $r) {
            $cache['deleg'][$r['delegacion_ulid']] = $r['nombre'];
        }
    } catch (Throwable $e) {
        // tablas aún no importadas; se queda vacío
    }
    return $cache;
}

/**
 * Convierte un ticket de Zendesk en una fila para `tickets` según el mapeo,
 * y RESUELVE los catálogos (estado/prioridad/canal/grupo/servicio…) para que
 * los dashboards y mapas reflejen los tickets importados.
 * Maneja el campo 'geo' (parsea "lat,long" a latitud/longitud/coordenadas_raw).
 */
function zd_ticket_a_fila(PDO $pdo, array $ticket, array $mapeo, array $meta = []): array {
    $row = [];
    // Formulario de Zendesk (campo de nivel ticket, no viene del mapeo de custom fields).
    if (isset($ticket['ticket_form_id']) && $ticket['ticket_form_id'] !== null) {
        $row['ticket_form_id'] = (int)$ticket['ticket_form_id'];
    }
    // Resuelve el valor de un campo lista a su etiqueta legible (o el valor crudo).
    $label = function (string $fid, $val) use ($meta) {
        if (!is_string($val) || $val === '') return null;
        return $meta['opc'][$fid][$val] ?? $val;
    };
    foreach ($mapeo as $m) {
        $val = ((int)$m['estandar'] === 1) ? zd_std($ticket, $m['campo_id']) : zd_cf($ticket, $m['campo_id']);

        if ($m['tipo'] === 'geo') {
            if (is_string($val) && preg_match('/(-?\d+\.\d+)\s*,\s*(-?\d+\.\d+)/', $val, $mm)) {
                $row['latitud']  = (float)$mm[1];
                $row['longitud'] = (float)$mm[2];
                $row['coordenadas_raw'] = $val;
            }
            continue;
        }
        if ($val === null || $val === '') { continue; }     // en blanco si no trae dato

        $col = $m['columna'];
        if ($m['tipo'] === 'fecha') {
            $val = zd_fecha($val);
            if ($col === 'fecha_creacion' && $val) $val = substr($val, 0, 10); // columna DATE
        } elseif (is_array($val)) {
            $val = implode(',', $val);
        }
        if ($val !== null && $val !== '') $row[$col] = $val;
    }
    // ---- Resolución a catálogos (con etiquetas legibles, como la vista del CSV) ----
    $eid = zd_estado_id($pdo, $ticket['status'] ?? null);
    if ($eid)  $row['estado_id'] = $eid;
    $pid = zd_prioridad_id($pdo, $ticket['priority'] ?? null);
    if ($pid)  $row['prioridad_id'] = $pid;
    $canal = $ticket['via']['channel'] ?? null;
    if ($canal) $row['canal_id'] = zd_get_or_create($pdo, 'cat_canal', ucfirst((string)$canal));

    // Canal origen (campo lista "Origen")
    $origen = $label('32061554573851', zd_cf($ticket, '32061554573851'));
    if ($origen) $row['canal_origen_id'] = zd_get_or_create($pdo, 'cat_canal_origen', $origen);

    // Tipo de servicio (campo lista "Servicio")
    $servicio = $label('30874463523099', zd_cf($ticket, '30874463523099'));
    if ($servicio) $row['tipo_servicio_id'] = zd_get_or_create($pdo, 'cat_tipo_servicio', $servicio);

    // Grupo: el departamento real, por group_id -> nombre (ej. "Aseo Público").
    // Respaldo: servicio o trámite si el ticket no trae grupo.
    $gname = null;
    $gid = $ticket['group_id'] ?? null;
    if ($gid !== null && isset($meta['grupos'][(string)$gid])) $gname = $meta['grupos'][(string)$gid];
    if (!$gname) $gname = $servicio ?: $label('31657758911387', zd_cf($ticket, '31657758911387'));
    if ($gname) $row['grupo_id'] = zd_get_or_create($pdo, 'cat_grupo', $gname);

    // Catálogo de colonias/delegaciones (objetos personalizados): ULID -> nombre.
    $cmap = zd_colonias_map($pdo);

    // Delegación: el campo es una relación a objeto -> llega como ULID.
    // Traduce con el catálogo; si no está, intenta las opciones del campo.
    $dUlid = zd_cf($ticket, '30954708072347');
    $deleg = (is_string($dUlid) && isset($cmap['deleg'][$dUlid]))
        ? $cmap['deleg'][$dUlid]
        : $label('30954708072347', $dUlid);

    // Colonia: igual, ULID -> nombre legible vía catálogo.
    $cUlid = zd_cf($ticket, '30954716982683');
    $col = null;
    if (is_string($cUlid) && isset($cmap['col'][$cUlid])) {
        $col = $cmap['col'][$cUlid]['nombre'];
        if (!$deleg && !empty($cmap['col'][$cUlid]['deleg'])) $deleg = $cmap['col'][$cUlid]['deleg']; // deriva delegación de la colonia
    } else {
        $col = $label('30954716982683', $cUlid);   // respaldo: etiqueta del campo o crudo
    }

    // Normaliza a las 7 delegaciones OFICIALES de Querétaro. Si no coincide
    // (ULID suelto, "X", una colonia, etc.) se deja sin delegación en vez de
    // crear basura en cat_delegacion.
    $deleg = zd_deleg_canon($deleg);
    if ($deleg) $row['delegacion_id'] = zd_get_or_create($pdo, 'cat_delegacion', $deleg);
    if (is_string($col) && $col !== '') $row['colonia'] = $col;

    // Fecha estimada -> fecha_estimada (para SLA / vencidos)
    $fe = zd_cf($ticket, '30278458271131');
    if ($fe) { $d = zd_fecha($fe); if ($d) $row['fecha_estimada'] = substr($d, 0, 10); }

    // ---- Campos de servicio del conector ----
    $row['ticket_id']       = (int)($ticket['id'] ?? 0);
    if (empty($row['fecha_creacion'])) $row['fecha_creacion'] = substr((string)zd_fecha($ticket['created_at'] ?? 'now'), 0, 10);
    $row['fuente_archivo']  = 'zendesk-api';
    $row['zd_raw']          = json_encode($ticket, JSON_UNESCAPED_UNICODE);
    $row['zd_importado_en'] = date('Y-m-d H:i:s');

    // Teléfono: Zendesk NO llena el campo "Teléfono"; el ciudadano lo escribe en
    // el mensaje/descripción. Si viene vacío, intenta extraerlo del texto (barato)
    // y guarda además el grado de confianza (zd_telefono_confianza).
    if (empty($row['zd_telefono'])) {
        $det = zd_extraer_telefono_detalle(
            (string)($row['zd_primer_mensaje'] ?? ''),
            (string)($row['zd_descripcion'] ?? '')
        );
        if ($det !== null) {
            $row['zd_telefono']           = $det['tel'];
            $row['zd_telefono_confianza'] = $det['conf'];
        }
    }
    return $row;
}

/** Longitud máxima de cada columna string de `tickets` (cache por request). */
function zd_col_limites(PDO $pdo): array {
    static $lim = null;
    if ($lim !== null) return $lim;
    $lim = [];
    try {
        $rs = $pdo->query("SELECT LOWER(COLUMN_NAME) c, CHARACTER_MAXIMUM_LENGTH m
                           FROM information_schema.COLUMNS
                           WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME='tickets'
                             AND CHARACTER_MAXIMUM_LENGTH IS NOT NULL");
        foreach ($rs as $r) $lim[$r['c']] = (int)$r['m'];
    } catch (Throwable $e) {}
    return $lim;
}

/** Upsert de una fila en `tickets` (por ticket_id). Devuelve true si OK. */
function zd_upsert(PDO $pdo, array $row): bool {
    if (empty($row['ticket_id'])) return false;
    // Salvaguarda: trunca strings que excedan el tamaño de su columna,
    // así un solo campo largo nunca rechaza el ticket completo (1406).
    $lim = zd_col_limites($pdo);
    foreach ($row as $k => $v) {
        if (is_string($v)) {
            $max = $lim[strtolower($k)] ?? 0;
            if ($max > 0 && mb_strlen($v) > $max) $row[$k] = mb_substr($v, 0, $max);
        }
    }
    $cols = array_keys($row);
    $ph   = array_map(fn($c) => ':' . $c, $cols);
    $set  = [];
    foreach ($cols as $c) { if ($c !== 'ticket_id') $set[] = "`$c`=VALUES(`$c`)"; }
    $sql = 'INSERT INTO tickets (`' . implode('`,`', $cols) . '`) VALUES (' . implode(',', $ph) . ')'
         . ' ON DUPLICATE KEY UPDATE ' . implode(',', $set);
    $st = $pdo->prepare($sql);
    $params = [];
    foreach ($row as $k => $v) { $params[':' . $k] = $v; }
    return $st->execute($params);
}

/**
 * Importa un arreglo de tickets de Zendesk a `tickets`.
 * Trae UNA vez los metadatos (grupos + opciones de campos) para resolver
 * etiquetas legibles. Devuelve [insertados/actualizados_ok, errores[]].
 */
/**
 * Asigna la sección electoral (tickets.seccion_id) a los tickets nuevos.
 * Precálculo para el reporte "por sección": así NO se hace ST_Contains en cada
 * carga del dashboard. Crea la columna si falta. Corre en READ COMMITTED para
 * que el índice espacial funcione. No rompe el import si algo falla.
 */
/**
 * Construye/refresca `secciones_bbox`: el rectángulo (min/max lng/lat) de cada
 * sección, con índices B-tree. Es el prefiltro que evita el producto cartesiano
 * del cruce espacial. Idempotente y barato (1 fila por polígono).
 */
function zd_construir_bbox_secciones(PDO $pdo): void {
    $pdo->exec("CREATE TABLE IF NOT EXISTS secciones_bbox (
        seccion_id INT NOT NULL PRIMARY KEY,
        minlng DECIMAL(12,8) NULL, minlat DECIMAL(12,8) NULL,
        maxlng DECIMAL(12,8) NULL, maxlat DECIMAL(12,8) NULL,
        KEY idx_bbox_lng (minlng, maxlng),
        KEY idx_bbox_lat (minlat, maxlat)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
    $nGeo = (int)$pdo->query("SELECT COUNT(*) FROM secciones_geo")->fetchColumn();
    $nBox = (int)$pdo->query("SELECT COUNT(*) FROM secciones_bbox")->fetchColumn();
    if ($nGeo > 0 && $nBox === $nGeo) return;   // ya está al día
    $pdo->exec("TRUNCATE TABLE secciones_bbox");
    // El envelope (MBR) es un polígono; sus vértices 1 y 3 son las esquinas opuestas.
    $pdo->exec("
        INSERT INTO secciones_bbox (seccion_id, minlng, minlat, maxlng, maxlat)
        SELECT z.seccion_id,
               ST_X(ST_PointN(ST_ExteriorRing(z.env),1)),
               ST_Y(ST_PointN(ST_ExteriorRing(z.env),1)),
               ST_X(ST_PointN(ST_ExteriorRing(z.env),3)),
               ST_Y(ST_PointN(ST_ExteriorRing(z.env),3))
          FROM (SELECT seccion_id, ST_Envelope(ST_GeomFromWKB(ST_AsWKB(geom),0)) AS env
                  FROM secciones_geo) z
         WHERE z.env IS NOT NULL
    ");
}

/** Asegura la columna `tickets.ticket_form_id` (formulario de Zendesk). */
function zd_asegurar_form_id(PDO $pdo): void {
    static $ok = false;
    if ($ok) return;
    try {
        $cols = $pdo->query("SHOW COLUMNS FROM tickets")->fetchAll(PDO::FETCH_COLUMN);
        if (!in_array('ticket_form_id', $cols, true)) {
            $pdo->exec("ALTER TABLE tickets ADD COLUMN ticket_form_id BIGINT UNSIGNED NULL,
                        ADD INDEX idx_tickets_form (ticket_form_id), ALGORITHM=INPLACE, LOCK=NONE");
        }
        $ok = true;
    } catch (Throwable $e) { /* si no hay permiso, el importador simplemente no la llena */ }
}

function zd_asignar_secciones(PDO $pdo, ?int $ticketId = null): void {
    // $ticketId: si se pasa, SOLO cruza ese ticket (punto, barato) — para el
    // webhook, que corre por ticket. Sin él, barre todos los seccion_id NULL:
    // solo para el cierre de un sync grande, nunca por webhook.
    static $listo = null;     // null=sin revisar · false=no aplica · true=listo
    $scope = $ticketId !== null ? ' AND t.ticket_id = ' . (int)$ticketId : '';
    try {
        if ($listo === null) {
            $listo = false;
            $haySecGeo = (int)$pdo->query("SELECT COUNT(*) FROM information_schema.tables
                           WHERE table_schema=DATABASE() AND table_name='secciones_geo'")->fetchColumn();
            if (!$haySecGeo) return;                       // sin tablas IEEQ no hay nada que cruzar
            $cols = $pdo->query("SHOW COLUMNS FROM tickets")->fetchAll(PDO::FETCH_COLUMN);
            if (!in_array('seccion_id', $cols, true)) {
                $pdo->exec("ALTER TABLE tickets ADD COLUMN seccion_id INT NULL,
                            ADD INDEX idx_tickets_seccion (seccion_id), ALGORITHM=INPLACE, LOCK=NONE");
            }
            $pdo->exec("SET SESSION TRANSACTION ISOLATION LEVEL READ COMMITTED");
            $listo = true;
        }
        if (!$listo) return;

        // Camino RÁPIDO: prefiltro por bounding-box (índice B-tree) → solo se evalúa
        // ST_Contains contra el puñado de polígonos cuyo rectángulo contiene el punto.
        $bboxOk = false;
        try { zd_construir_bbox_secciones($pdo); $bboxOk = true; } catch (Throwable $e) { /* usaremos el fallback */ }

        if ($bboxOk) {
            try {
                $pdo->exec("
                    UPDATE tickets t
                      JOIN secciones_bbox b
                        ON t.longitud BETWEEN b.minlng AND b.maxlng
                       AND t.latitud  BETWEEN b.minlat AND b.maxlat
                      JOIN secciones_geo sg ON sg.seccion_id = b.seccion_id
                      SET t.seccion_id = b.seccion_id
                     WHERE t.seccion_id IS NULL AND t.latitud IS NOT NULL AND t.longitud IS NOT NULL{$scope}
                       AND ST_Contains(ST_GeomFromWKB(ST_AsWKB(sg.geom),0),
                                       ST_GeomFromText(CONCAT('POINT(',t.longitud,' ',t.latitud,')'),0))
                ");
                return;
            } catch (Throwable $e) { /* cae al método directo */ }
        }

        // SIN bbox NO hacemos el cruce directo: el `JOIN secciones_geo ON ST_Contains`
        // es un producto cartesiano contra MILES de polígonos y congela la BD
        // (lo vimos tardar >60 min). Se omite y lo reintenta el cron geográfico
        // cuando el bbox esté disponible.
        error_log('[portal][zendesk] secciones: bbox no disponible, se omite el cruce (evita cartesiano)');
    } catch (Throwable $e) { /* no rompemos el import */ }
}

/**
 * Deriva la delegación por GEOMETRÍA para tickets con coordenadas pero sin
 * delegación (point-in-polygon contra delegaciones_geo, los 7 límites oficiales
 * del KMZ). Mapea el nombre del KMZ al del catálogo con zd_deleg_canon. Corre
 * bajo READ COMMITTED; son solo 7 polígonos, así que no necesita prefiltro.
 * Best-effort: no rompe el import. Pensada para correr UNA vez al final del sync.
 */
/**
 * Deriva la delegación por geometría para tickets con coords pero sin delegación.
 *
 * $ticketId: si se pasa, SOLO evalúa ese ticket (búsqueda puntual por ticket_id,
 * instantánea) — úsalo en el webhook, que corre por cada ticket. Sin él, barre
 * TODOS los tickets sin delegación: solo para el cierre de un sync grande
 * (cron/descarga/rango), nunca por ticket, porque el ST_Contains sin prefiltro
 * sobre toda la tabla y en cada webhook abría muchísimas conexiones pesadas.
 */
function zd_asignar_delegaciones(PDO $pdo, ?int $ticketId = null): void {
    static $ready = null;   // null=sin revisar · false=no aplica · true=listo
    static $pares = [];     // geo_id => cat_delegacion_id
    try {
        if ($ready === null) {
            $ready = false;
            $hay = (int)$pdo->query("SELECT COUNT(*) FROM information_schema.tables
                      WHERE table_schema=DATABASE() AND table_name='delegaciones_geo'")->fetchColumn();
            if (!$hay) return;
            $cat = [];
            foreach ($pdo->query("SELECT id,nombre FROM cat_delegacion") as $r) { $cat[$r['nombre']] = (int)$r['id']; }
            foreach ($pdo->query("SELECT id,nombre FROM delegaciones_geo") as $g) {
                $canon = zd_deleg_canon($g['nombre']);
                if ($canon && isset($cat[$canon])) $pares[(int)$g['id']] = $cat[$canon];
            }
            if (!$pares) return;
            $pdo->exec("SET SESSION TRANSACTION ISOLATION LEVEL READ COMMITTED");
            $ready = true;
        }
        if (!$ready) return;

        $scope = $ticketId !== null ? ' AND t.ticket_id = :tid' : '';
        $upd = $pdo->prepare("
            UPDATE tickets t JOIN delegaciones_geo g ON g.id = :gid
               SET t.delegacion_id = :cid
             WHERE t.delegacion_id IS NULL AND t.latitud IS NOT NULL AND t.longitud IS NOT NULL{$scope}
               AND ST_Contains(ST_GeomFromWKB(ST_AsWKB(g.geom),0),
                               ST_GeomFromText(CONCAT('POINT(',t.longitud,' ',t.latitud,')'),0))
        ");
        foreach ($pares as $gid => $cid) {
            $args = [':gid' => $gid, ':cid' => $cid];
            if ($ticketId !== null) $args[':tid'] = $ticketId;
            try { $upd->execute($args); } catch (Throwable $e) { /* sigue */ }
        }
    } catch (Throwable $e) { /* no rompemos el import */ }
}

function zd_importar(PDO $pdo, array $api, array $tickets, array $mapeo): array {
    zd_asegurar_form_id($pdo);      // columna del formulario de Zendesk
    $meta = zd_meta($api);
    $ok = 0; $err = [];
    foreach ($tickets as $t) {
        try {
            if (zd_upsert($pdo, zd_ticket_a_fila($pdo, $t, $mapeo, $meta))) $ok++;
        } catch (Throwable $e) {
            $err[] = '#' . ($t['id'] ?? '?') . ': ' . $e->getMessage();
        }
    }
    // NOTA: el cruce espacial (seccion_id) ya NO se hace aquí por página, porque
    // sobre un backlog grande se volvía un producto cartesiano lentísimo y mataba
    // el worker (FastCGI) o "colgaba" el CLI. Ahora se corre UNA sola vez al final
    // del sync vía zd_asignar_secciones() (en cron_import.php y en ajax_asignar).
    return [$ok, $err];
}

/**
 * Importación incremental de un rango [$desde, $hasta] por cursor (sin tope de
 * 1000). Reutilizable desde el cron CLI y desde el endpoint HTTP del scheduler.
 * Como usa la Incremental Export API (por updated_at), re-trae los tickets que
 * cambiaron en la ventana -> actualiza estatus de los que se movieron.
 * Devuelve un resumen asociativo (o ['error'=>...] si no puede arrancar).
 */
function zd_importar_rango(PDO $pdo, array $api, string $desde, string $hasta, string $origen = 'cron'): array {
    if (empty($api['subdomain']) || empty($api['user']) || empty($api['token'])) return ['error' => 'Faltan credenciales de la API de Zendesk.'];
    $mapeo = zd_cargar_mapeo($pdo);
    if (!$mapeo) return ['error' => 'No hay mapeo de campos (importa sql/zendesk_mapeo.sql).'];
    zd_sincronizar_estructura($pdo, $mapeo);

    $ts = strtotime($desde . ' 00:00:00');
    $cursor = ''; $pagina = 0; $totOk = 0; $totFetch = 0; $totErr = 0; $rate = 0;
    while (true) {
        $r = zd_incremental($api, $cursor, $ts);
        if (!empty($r['rate_limited'])) { if (++$rate > 30) break; sleep(20); continue; }
        $rate = 0;
        if (!empty($r['error'])) { $totErr++; break; }
        $pagina++;
        $tickets = $r['tickets'];
        [$ok, $errs] = zd_importar($pdo, $api, $tickets, $mapeo);
        zd_log($pdo, ['desde'=>$desde,'hasta'=>$hasta,'tag'=>'','traidos'=>count($tickets),
            'guardados'=>$ok,'errores'=>count($errs),'tope'=>0,'origen'=>$origen,'usuario_id'=>null]);
        zd_log_errores($pdo, $errs, $origen);
        $totOk += $ok; $totFetch += count($tickets); $totErr += count($errs);
        if (!empty($r['fin']) || empty($r['next'])) break;
        if ($pagina >= 5000) break;
        $cursor = (string)$r['next'];
        sleep(2);
    }
    @set_time_limit(0);
    // El cruce espacial (sección/delegación) ya NO corre aquí: es pesado y
    // bloqueaba la BD. Lo hace un cron geográfico aparte (cron_geo.php), cada X.
    return ['desde'=>$desde,'hasta'=>$hasta,'guardados'=>$totOk,'traidos'=>$totFetch,'errores'=>$totErr,'paginas'=>$pagina];
}

/** Crea (si no existe) la tabla de bitácora y registra una ejecución de import. */
function zd_log(PDO $pdo, array $d): void {
    try {
        $pdo->exec("CREATE TABLE IF NOT EXISTS zendesk_import_log (
            id           INT UNSIGNED NOT NULL AUTO_INCREMENT,
            ejecutado_en TIMESTAMP    NOT NULL DEFAULT CURRENT_TIMESTAMP,
            `desde`      DATE         NULL,
            `hasta`      DATE         NULL,
            tag          VARCHAR(120) NULL,
            traidos      INT          NOT NULL DEFAULT 0,
            guardados    INT          NOT NULL DEFAULT 0,
            errores      INT          NOT NULL DEFAULT 0,
            tope         TINYINT(1)   NOT NULL DEFAULT 0,
            origen       VARCHAR(20)  NOT NULL DEFAULT 'manual',
            usuario_id   INT UNSIGNED NULL,
            PRIMARY KEY (id), KEY idx_fecha (ejecutado_en)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
        $st = $pdo->prepare("INSERT INTO zendesk_import_log
            (`desde`,`hasta`,tag,traidos,guardados,errores,tope,origen,usuario_id)
            VALUES (:de,:ha,:tg,:tr,:gu,:er,:to,:or,:us)");
        $st->execute([
            ':de' => ($d['desde'] ?? '') ?: null,
            ':ha' => ($d['hasta'] ?? '') ?: null,
            ':tg' => ($d['tag']   ?? '') ?: null,
            ':tr' => (int)($d['traidos']   ?? 0),
            ':gu' => (int)($d['guardados'] ?? 0),
            ':er' => (int)($d['errores']   ?? 0),
            ':to' => !empty($d['tope']) ? 1 : 0,
            ':or' => $d['origen'] ?? 'manual',
            ':us' => $d['usuario_id'] ?? null,
        ]);
    } catch (Throwable $e) { /* la bitácora no debe romper el import */ }
}
