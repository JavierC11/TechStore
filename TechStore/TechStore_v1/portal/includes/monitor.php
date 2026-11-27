<?php
/**
 * Tech Store — Módulo de Monitoreo de Endpoints y Semáforos
 * ---------------------------------------------------------------------------
 * Ofrece tres capacidades que comparten el mismo modelo de semáforo
 * (0 = VERDE · 1 = ÁMBAR · 2 = ROJO):
 *
 *   1) Sondeo ACTIVO (synthetic checks): consulta cada endpoint fundamental del
 *      sitio y de la plataforma de observabilidad, mide latencia, código HTTP y
 *      valida el contenido de la respuesta.
 *   2) Telemetría de tráfico REAL: cada petición que atiende el portal queda
 *      registrada (endpoint, código HTTP, duración) para calcular tasa de
 *      errores, latencia promedio / P95 e intentos de login fallidos.
 *   3) Exposición para Prometheus (métricas techstore_*) y JSON para el panel
 *      de administración (api.php?action=health).
 *
 * Consumido por: config/db.php (registro de tráfico), api.php (health y
 * métricas) y admin.php (semáforos visuales).
 */

declare(strict_types=1);

const MONITOR_VERDE = 0;
const MONITOR_AMBAR = 1;
const MONITOR_ROJO  = 2;

/** Segundos que se reutiliza el resultado del sondeo (evita saturar con varios consumidores). */
const MONITOR_CACHE_TTL = 4;

function monitor_env(string $key, string $default): string
{
    $v = getenv($key);
    return ($v !== false && $v !== '') ? rtrim($v, '/') : $default;
}

/** Las peticiones del propio monitor o de exportadores internos no se contabilizan como tráfico de usuarios ni disparan sub-sondeos. */
function monitor_is_probe(): bool
{
    if (isset($_SERVER['HTTP_X_MONITOR_PROBE'])) {
        return true;
    }
    $ua = (string)($_SERVER['HTTP_USER_AGENT'] ?? '');
    return stripos($ua, 'EcommerceExporter/') !== false || stripos($ua, 'TechStore-Monitor/') !== false;
}

/* =========================================================================
 * 1. REGISTRO DE TRÁFICO REAL
 * ========================================================================= */

/** Nombre normalizado del endpoint atendido (null = no se registra). */
function monitor_endpoint_label(): ?string
{
    $script = basename((string)($_SERVER['SCRIPT_NAME'] ?? ''));
    if ($script === '' || substr($script, -4) !== '.php') {
        return null;
    }
    if ($script === 'api.php') {
        $a = $_GET['action'] ?? $_POST['action'] ?? '';
        $a = is_string($a) ? preg_replace('/[^a-z_]/', '', strtolower($a)) : '';
        if (in_array($a, ['prometheus', 'metrics', 'health', 'benchmark', 'admin_live', 'reset_demo'], true)) {
            return null; // el monitoreo y el generador de benchmark no se miden a sí mismos
        }
        return '/api.php' . ($a !== '' ? ':' . $a : '');
    }
    return '/' . substr($script, 0, -4);
}

/** Registra al finalizar cada petición HTTP real (código, duración y endpoint). */
function monitor_begin(): void
{
    static $iniciado = false;
    if ($iniciado) {
        return;
    }
    $iniciado = true;
    if (PHP_SAPI === 'cli' || monitor_is_probe()) {
        return;
    }
    $label = monitor_endpoint_label();
    if ($label === null) {
        return;
    }
    $inicio = (float)($_SERVER['REQUEST_TIME_FLOAT'] ?? microtime(true));
    register_shutdown_function(static function () use ($label, $inicio): void {
        try {
            $status = http_response_code();
            $status = is_int($status) ? $status : 200;
            $err = error_get_last();
            if ($err !== null && in_array($err['type'], [E_ERROR, E_PARSE, E_CORE_ERROR, E_COMPILE_ERROR], true)) {
                $status = 500;
            }
            $ms = round((microtime(true) - $inicio) * 1000, 2);
            monitor_record($label, $status, $ms);
        } catch (Throwable $e) {
            // El monitoreo jamás debe afectar la respuesta al usuario.
        }
    });
}

function monitor_create_schema(PDO $pdo): void
{
    $pdo->exec("
        CREATE TABLE IF NOT EXISTS `monitor_requests` (
            `id` BIGINT AUTO_INCREMENT PRIMARY KEY,
            `ts` DATETIME NOT NULL,
            `endpoint` VARCHAR(80) NOT NULL,
            `status` SMALLINT NOT NULL,
            `duration_ms` DECIMAL(10,2) NOT NULL,
            KEY `idx_mon_ts` (`ts`),
            KEY `idx_mon_ep_ts` (`endpoint`, `ts`)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
    ");
    $pdo->exec("
        CREATE TABLE IF NOT EXISTS `monitor_totals` (
            `endpoint` VARCHAR(80) NOT NULL,
            `status_class` VARCHAR(4) NOT NULL,
            `total` BIGINT NOT NULL DEFAULT 0,
            `sum_ms` DOUBLE NOT NULL DEFAULT 0,
            PRIMARY KEY (`endpoint`, `status_class`)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
    ");
    $pdo->exec("
        CREATE TABLE IF NOT EXISTS `monitor_events` (
            `id` BIGINT AUTO_INCREMENT PRIMARY KEY,
            `ts` DATETIME NOT NULL,
            `nombre` VARCHAR(60) NOT NULL,
            KEY `idx_mev_nombre_ts` (`nombre`, `ts`)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
    ");
}

/** Garantiza las tablas del monitor y reintenta si el volumen fue recreado. */
function monitor_with_schema(PDO $pdo, callable $fn): void
{
    $flag = rtrim(sys_get_temp_dir(), '/\\') . DIRECTORY_SEPARATOR . 'techstore_monitor_schema_v1';
    if (!is_file($flag)) {
        monitor_create_schema($pdo);
        @file_put_contents($flag, '1');
    }
    try {
        $fn($pdo);
    } catch (PDOException $e) {
        if ((string)$e->getCode() === '42S02') { // tabla inexistente
            monitor_create_schema($pdo);
            @file_put_contents($flag, '1');
            $fn($pdo);
            return;
        }
        throw $e;
    }
}

function monitor_record(string $endpoint, int $status, float $ms): void
{
    $pdo = getPDO();
    if (!$pdo) {
        return;
    }
    if ($status < 100 || $status > 599) {
        $status = 200;
    }
    monitor_with_schema($pdo, static function (PDO $pdo) use ($endpoint, $status, $ms): void {
        $pdo->prepare('INSERT INTO `monitor_requests` (`ts`, `endpoint`, `status`, `duration_ms`) VALUES (?, ?, ?, ?)')
            ->execute([date('Y-m-d H:i:s'), $endpoint, $status, $ms]);
        $pdo->prepare('INSERT INTO `monitor_totals` (`endpoint`, `status_class`, `total`, `sum_ms`) VALUES (?, ?, 1, ?)
                       ON DUPLICATE KEY UPDATE `total` = `total` + 1, `sum_ms` = `sum_ms` + VALUES(`sum_ms`)')
            ->execute([$endpoint, intdiv($status, 100) . 'xx', $ms]);
        if (mt_rand(1, 200) === 1) { // depuración periódica: se conservan 24 horas de detalle
            $limite = date('Y-m-d H:i:s', time() - 86400);
            $pdo->prepare('DELETE FROM `monitor_requests` WHERE `ts` < ?')->execute([$limite]);
            $pdo->prepare('DELETE FROM `monitor_events` WHERE `ts` < ?')->execute([$limite]);
        }
    });
}

/** Evento de negocio/seguridad (login_ok, login_fail, ...). */
function monitor_event(string $nombre): void
{
    try {
        $pdo = getPDO();
        if (!$pdo) {
            return;
        }
        $nombre = substr(preg_replace('/[^a-z0-9_]/', '', strtolower($nombre)), 0, 50);
        monitor_with_schema($pdo, static function (PDO $pdo) use ($nombre): void {
            $pdo->prepare('INSERT INTO `monitor_events` (`ts`, `nombre`) VALUES (?, ?)')
                ->execute([date('Y-m-d H:i:s'), $nombre]);
            $pdo->prepare('INSERT INTO `monitor_totals` (`endpoint`, `status_class`, `total`, `sum_ms`) VALUES (?, \'evt\', 1, 0)
                           ON DUPLICATE KEY UPDATE `total` = `total` + 1')
                ->execute(['evt:' . $nombre]);
        });
    } catch (Throwable $e) {
        // silencioso
    }
}

/* =========================================================================
 * 2. DEFINICIÓN DE ENDPOINTS MONITOREADOS
 * ========================================================================= */

function monitor_grupos(): array
{
    return [
        ['id' => 'web',      'titulo' => '1. Endpoints de Tienda en Línea (Cliente)',         'subtitulo' => 'Catálogo público, carrito, checkout, cuenta y seguimiento de pedidos'],
        ['id' => 'modulos',  'titulo' => '2. Autenticación y Módulos Operativos',             'subtitulo' => 'Login, centro de operaciones, administración, contact center, bodega, logística y comercial'],
        ['id' => 'datos',    'titulo' => '3. APIs REST, Base de Datos MySQL y Telemetría',    'subtitulo' => 'Servicios JSON consumidos por el frontend, motor relacional InnoDB y endpoint OpenMetrics'],
        ['id' => 'obs',      'titulo' => '4. Plataforma de Observabilidad (Docker)',          'subtitulo' => 'Prometheus TSDB, targets activos, Grafana, Exporter K01–K10 y Node Exporter'],
        ['id' => 'trafico',  'titulo' => '5. Semáforo de Tráfico Real y Seguridad',           'subtitulo' => 'Peticiones reales atendidas, errores HTTP 4xx/5xx, latencia P95 e intentos fallidos de login'],
    ];
}

function monitor_definiciones(): array
{
    $self = monitor_env('MONITOR_SELF_URL', 'http://127.0.0.1');
    $prom = monitor_env('PROMETHEUS_URL', 'http://prometheus:9090');
    $graf = monitor_env('GRAFANA_URL', 'http://grafana:3000');
    $expo = monitor_env('EXPORTER_URL', 'http://ecommerce-exporter:9101');
    $node = monitor_env('NODE_EXPORTER_URL', 'http://node-exporter:9100');

    $web = ['warn' => 1200, 'crit' => 3500];
    $api = ['warn' => 800,  'crit' => 2500];
    $inf = ['warn' => 800,  'crit' => 3000];
    $bd  = ['warn' => 150,  'crit' => 800];

    $postTargets = static function (array $r, string $body): ?array {
        $j = json_decode($body, true);
        if (!is_array($j) || !isset($j['data']['activeTargets']) || !is_array($j['data']['activeTargets'])) {
            return [MONITOR_ROJO, 'Respuesta inválida', 'Prometheus no devolvió la lista de targets'];
        }
        $total = 0;
        $caidos = [];
        $critico = false;
        foreach ($j['data']['activeTargets'] as $t) {
            $total++;
            if (($t['health'] ?? '') !== 'up') {
                $job = (string)($t['labels']['job'] ?? '?');
                $caidos[] = $job;
                if (in_array($job, ['portal-pulso-mysql', 'ecommerce-pedidos'], true)) {
                    $critico = true;
                }
            }
        }
        $up = $total - count($caidos);
        if (!$caidos) {
            return [MONITOR_VERDE, 'Dentro de meta', "{$up} de {$total} targets en estado UP", "{$up}/{$total} UP"];
        }
        return [
            $critico ? MONITOR_ROJO : MONITOR_AMBAR,
            $critico ? 'Target crítico caído' : 'Target degradado',
            "{$up} de {$total} targets en UP · caídos: " . implode(', ', $caidos),
            "{$up}/{$total} UP",
        ];
    };

    return [
        // ---- 1. Tienda en línea (E-commerce público) --------------------------
        ['id' => 'tienda',      'grupo' => 'web', 'capa' => 'tienda', 'tipo' => 'http', 'nombre' => 'Tienda en línea (catálogo)',
         'ruta' => '/tienda', 'url' => $self . '/tienda', 'codes' => [200], 'umbral' => $web,
         'resp' => 'Oscar Ortíz · Desarrollador', 'desc' => 'Catálogo público de equipos de cómputo'],
        ['id' => 'carrito',     'grupo' => 'web', 'capa' => 'tienda', 'tipo' => 'http', 'nombre' => 'Carrito de compras',
         'ruta' => '/carrito', 'url' => $self . '/carrito', 'codes' => [200], 'umbral' => $web,
         'resp' => 'Oscar Ortíz · Desarrollador', 'desc' => 'Validación de ítems, subtotales e IVA'],
        ['id' => 'checkout',    'grupo' => 'web', 'capa' => 'tienda', 'tipo' => 'http', 'nombre' => 'Checkout (cierre de compra)',
         'ruta' => '/checkout', 'url' => $self . '/checkout', 'codes' => [200], 'umbral' => $web,
         'resp' => 'Oscar Ortíz · Desarrollador', 'desc' => 'Paso crítico de conversión y registro de orden'],
        ['id' => 'cuenta',      'grupo' => 'web', 'capa' => 'tienda', 'tipo' => 'http', 'nombre' => 'Mi cuenta de cliente',
         'ruta' => '/cuenta', 'url' => $self . '/cuenta', 'codes' => [200], 'umbral' => $web,
         'resp' => 'Oscar Ortíz · Desarrollador', 'desc' => 'Perfil, NIT y direcciones del comprador'],
        ['id' => 'mis_pedidos', 'grupo' => 'web', 'capa' => 'tienda', 'tipo' => 'http', 'nombre' => 'Seguimiento de mis pedidos',
         'ruta' => '/mis-pedidos', 'url' => $self . '/mis-pedidos', 'codes' => [200], 'umbral' => $web,
         'resp' => 'Oscar Ortíz · Desarrollador', 'desc' => 'Consulta de estatus de entrega para clientes'],

        // ---- 2. Autenticación y módulos operativos ----------------------------
        ['id' => 'login',          'grupo' => 'modulos', 'capa' => 'autenticacion', 'tipo' => 'http', 'nombre' => 'Portal de inicio de sesión',
         'ruta' => '/login', 'url' => $self . '/login', 'codes' => [200], 'umbral' => $web,
         'resp' => 'Carlos López · Desarrollador', 'desc' => 'Autenticación de usuarios y roles del sistema'],
        ['id' => 'inicio',         'grupo' => 'modulos', 'capa' => 'operacion', 'tipo' => 'http', 'nombre' => 'Centro de operaciones (Inicio)',
         'ruta' => '/inicio', 'url' => $self . '/inicio', 'codes' => [200], 'umbral' => $web,
         'resp' => 'Carlos López · Desarrollador', 'desc' => 'Selector principal de módulos al iniciar sesión'],
        ['id' => 'admin',          'grupo' => 'modulos', 'capa' => 'operacion', 'tipo' => 'http', 'nombre' => 'Panel de administración',
         'ruta' => '/admin', 'url' => $self . '/admin', 'codes' => [200], 'umbral' => $web,
         'resp' => 'Carlos López · Desarrollador', 'desc' => 'Gestión de catálogo, usuarios, roles y telemetría'],
        ['id' => 'contact_center', 'grupo' => 'modulos', 'capa' => 'operacion', 'tipo' => 'http', 'nombre' => 'Módulo Contact Center',
         'ruta' => '/contact-center', 'url' => $self . '/contact-center', 'codes' => [200], 'umbral' => $web,
         'resp' => 'Emmanuel Ajsivinac · QA Lead', 'desc' => 'Validación de datos y aprobación de pedidos'],
        ['id' => 'bodega',         'grupo' => 'modulos', 'capa' => 'operacion', 'tipo' => 'http', 'nombre' => 'Módulo Bodega y Picking',
         'ruta' => '/bodega', 'url' => $self . '/bodega', 'codes' => [200], 'umbral' => $web,
         'resp' => 'Victor Castillo · DBA', 'desc' => 'Control de existencias, empaque y despacho'],
        ['id' => 'logistica',      'grupo' => 'modulos', 'capa' => 'operacion', 'tipo' => 'http', 'nombre' => 'Módulo Logística y Rutas',
         'ruta' => '/logistica', 'url' => $self . '/logistica', 'codes' => [200], 'umbral' => $web,
         'resp' => 'Emmanuel Ajsivinac · QA Lead', 'desc' => 'Planificación de flota y rutas de reparto'],
        ['id' => 'comercial',      'grupo' => 'modulos', 'capa' => 'operacion', 'tipo' => 'http', 'nombre' => 'Módulo Comercial y Ventas',
         'ruta' => '/comercial', 'url' => $self . '/comercial', 'codes' => [200], 'umbral' => $web,
         'resp' => 'Oscar Ortíz · Desarrollador', 'desc' => 'Tablero comercial, facturación y metas'],

        // ---- 3. APIs REST, MySQL y métricas -----------------------------------
        ['id' => 'mysql',        'grupo' => 'datos', 'capa' => 'datos', 'tipo' => 'db', 'nombre' => 'Base de datos MySQL (portal-db)',
         'ruta' => 'mysql://portal-db:3306', 'umbral' => $bd,
         'resp' => 'Victor Castillo · DBA', 'desc' => 'Conexión PDO y consulta real sobre InnoDB'],
        ['id' => 'api_status',   'grupo' => 'datos', 'capa' => 'api', 'tipo' => 'http', 'nombre' => 'API REST · Estado del sistema',
         'ruta' => '/api.php?action=status', 'url' => $self . '/api.php?action=status', 'codes' => [200],
         'contiene' => '"ok":true', 'umbral' => $api,
         'resp' => 'Carlos López · Desarrollador', 'desc' => 'Verificación JSON de conteos y salud MySQL'],
        ['id' => 'api_snapshot', 'grupo' => 'datos', 'capa' => 'api', 'tipo' => 'http', 'nombre' => 'API REST · Snapshot de catálogo y pedidos',
         'ruta' => '/api.php?action=snapshot', 'url' => $self . '/api.php?action=snapshot', 'codes' => [200],
         'contiene' => '"connected":true', 'umbral' => $api,
         'resp' => 'Victor Castillo · DBA', 'desc' => 'Hidrata productos, stock, pedidos y usuarios en el sitio'],
        ['id' => 'api_metrics',  'grupo' => 'datos', 'capa' => 'datos', 'tipo' => 'http', 'nombre' => 'Endpoint OpenMetrics (Prometheus)',
         'ruta' => '/api.php?action=prometheus', 'url' => $self . '/api.php?action=prometheus', 'codes' => [200],
         'contiene' => 'pulso_mysql_up 1', 'umbral' => $api,
         'resp' => 'Victor Castillo · DBA', 'desc' => 'Fuente raspada por Prometheus cada 15 segundos'],

        // ---- 4. Plataforma de observabilidad ----------------------------------
        ['id' => 'prometheus',   'grupo' => 'obs', 'capa' => 'observabilidad', 'tipo' => 'http', 'nombre' => 'Servidor Prometheus TSDB',
         'ruta' => $prom . '/-/healthy', 'url' => $prom . '/-/healthy', 'codes' => [200], 'umbral' => $inf,
         'resp' => 'Emmanuel Ajsivinac · QA Lead', 'desc' => 'Motor de series temporales y evaluación PromQL'],
        ['id' => 'prom_targets', 'grupo' => 'obs', 'capa' => 'observabilidad', 'tipo' => 'http', 'nombre' => 'Targets activos en Prometheus',
         'ruta' => $prom . '/api/v1/targets', 'url' => $prom . '/api/v1/targets?state=active', 'codes' => [200], 'umbral' => $inf,
         'post' => $postTargets,
         'resp' => 'Emmanuel Ajsivinac · QA Lead', 'desc' => 'Salud de los 5 objetivos monitoreados en Docker'],
        ['id' => 'grafana',      'grupo' => 'obs', 'capa' => 'observabilidad', 'tipo' => 'http', 'nombre' => 'Servidor Grafana Dashboards',
         'ruta' => $graf . '/api/health', 'url' => $graf . '/api/health', 'codes' => [200],
         'regex' => '/"database"\s*:\s*"ok"/', 'umbral' => $inf,
         'resp' => 'Emmanuel Ajsivinac · QA Lead', 'desc' => 'Portal visual de KPIs K01–K10 y semáforos'],
        ['id' => 'exporter',     'grupo' => 'obs', 'capa' => 'observabilidad', 'tipo' => 'http', 'nombre' => 'Exporter de KPIs K01–K10',
         'ruta' => $expo . '/metrics', 'url' => $expo . '/metrics', 'codes' => [200],
         'contiene' => 'ecommerce_', 'umbral' => $inf,
         'resp' => 'Carlos López · Desarrollador', 'desc' => 'Microservicio Python con matriz de negocio'],
        ['id' => 'node',         'grupo' => 'obs', 'capa' => 'observabilidad', 'tipo' => 'http', 'nombre' => 'Node Exporter (infraestructura host)',
         'ruta' => $node . '/metrics', 'url' => $node . '/metrics', 'codes' => [200],
         'contiene' => 'node_', 'umbral' => $inf,
         'resp' => 'Emmanuel Ajsivinac · QA Lead', 'desc' => 'Telemetría de CPU, memoria RAM, disco y red'],
    ];
}

/* =========================================================================
 * 3. SONDEO ACTIVO
 * ========================================================================= */

/** Ejecuta todas las peticiones HTTP en paralelo (curl_multi) y devuelve código, tiempo y cuerpo. */
function monitor_http_multi(array $defs): array
{
    $targets = [];
    foreach ($defs as $d) {
        if ($d['tipo'] === 'http') {
            $targets[$d['id']] = $d['url'];
        }
    }
    $out = [];
    if (!$targets) {
        return $out;
    }

    if (!function_exists('curl_multi_init')) {
        $ctx = stream_context_create(['http' => ['method' => 'GET', 'timeout' => 4, 'ignore_errors' => true,
                                                 'header' => "X-Monitor-Probe: 1\r\nUser-Agent: TechStore-Monitor/1.0\r\n"]]);
        foreach ($targets as $id => $url) {
            $t = microtime(true);
            $body = @file_get_contents($url, false, $ctx);
            $code = 0;
            if (isset($http_response_header[0]) && preg_match('#HTTP/\S+\s+(\d{3})#', $http_response_header[0], $m)) {
                $code = (int)$m[1];
            }
            $out[$id] = ['code' => $code, 'ms' => (microtime(true) - $t) * 1000, 'body' => (string)$body,
                         'err' => $code === 0 ? 'No fue posible conectar con el servicio' : ''];
        }
        return $out;
    }

    // Ejecutar en lotes de 4 conexiones concurrentes para no saturar los workers iniciales de Apache mpm_prefork
    // y garantizar que el tiempo medido refleje la latencia real de cada endpoint sin cola artificial.
    foreach (array_chunk($targets, 4, true) as $lote) {
        $mh = curl_multi_init();
        $hs = [];
        foreach ($lote as $id => $url) {
            $ch = curl_init($url);
            curl_setopt_array($ch, [
                CURLOPT_RETURNTRANSFER => true,
                CURLOPT_TIMEOUT        => 4,
                CURLOPT_CONNECTTIMEOUT => 2,
                CURLOPT_FOLLOWLOCATION => false,
                CURLOPT_NOSIGNAL       => true,
                CURLOPT_HTTPHEADER     => ['X-Monitor-Probe: 1', 'Accept: */*'],
                CURLOPT_USERAGENT      => 'TechStore-Monitor/1.0',
            ]);
            curl_multi_add_handle($mh, $ch);
            $hs[$id] = $ch;
        }
        $running = 0;
        do {
            $st = curl_multi_exec($mh, $running);
            if ($running > 0) {
                curl_multi_select($mh, 0.2);
            }
        } while ($running > 0 && $st === CURLM_OK);

        foreach ($hs as $id => $ch) {
            $info = curl_getinfo($ch);
            $out[$id] = [
                'code' => (int)($info['http_code'] ?? 0),
                'ms'   => (float)($info['total_time'] ?? 0) * 1000,
                'body' => (string)curl_multi_getcontent($ch),
                'err'  => curl_error($ch),
            ];
            curl_multi_remove_handle($mh, $ch);
            curl_close($ch);
        }
        curl_multi_close($mh);
    }
    return $out;
}

/** Devuelve [nivel, estado, detalle] para una respuesta HTTP. */
function monitor_evaluar(array $d, int $code, float $ms, string $body, string $err): array
{
    $ms = round($ms, 1);
    $warn = (int)$d['umbral']['warn'];
    $crit = (int)$d['umbral']['crit'];

    if ($code === 0) {
        return [MONITOR_ROJO, 'Sin respuesta', $err !== '' ? $err : 'No fue posible conectar con el servicio'];
    }
    if ($code >= 500) {
        return [MONITOR_ROJO, 'Error del servidor', "HTTP {$code} en {$ms} ms"];
    }
    if (!in_array($code, $d['codes'], true)) {
        return $code >= 400
            ? [MONITOR_ROJO, 'Respuesta inesperada', "HTTP {$code} (se esperaba " . implode('/', $d['codes']) . ")"]
            : [MONITOR_AMBAR, 'Redirección inesperada', "HTTP {$code} en {$ms} ms"];
    }
    if (!empty($d['contiene']) && stripos($body, (string)$d['contiene']) === false) {
        return [MONITOR_ROJO, 'Contenido inválido', 'La respuesta no contiene la firma esperada'];
    }
    if (!empty($d['regex']) && !preg_match((string)$d['regex'], $body)) {
        return [MONITOR_ROJO, 'Contenido inválido', 'La respuesta no confirma el estado saludable'];
    }
    if ($ms >= $crit) {
        return [MONITOR_ROJO, 'Latencia crítica', "HTTP {$code} en {$ms} ms (límite {$crit} ms)"];
    }
    if ($ms >= $warn) {
        return [MONITOR_AMBAR, 'Respuesta lenta', "HTTP {$code} en {$ms} ms (alerta desde {$warn} ms)"];
    }
    return [MONITOR_VERDE, 'Operación normal', "HTTP {$code} en {$ms} ms"];
}

function monitor_check_db(array $d): array
{
    $warn = (int)$d['umbral']['warn'];
    $crit = (int)$d['umbral']['crit'];
    $pdo = getPDO();
    if (!$pdo) {
        return ['ms' => null, 'nivel' => MONITOR_ROJO, 'estado' => 'Sin conexión', 'detalle' => 'No fue posible conectar con MySQL', 'valor' => 'DOWN'];
    }
    try {
        $t = microtime(true);
        $pdo->query('SELECT 1')->fetchColumn();
        $n = (int)$pdo->query('SELECT COUNT(*) FROM `productos` WHERE `activo` = 1')->fetchColumn();
        $ms = round((microtime(true) - $t) * 1000, 1);
    } catch (Throwable $e) {
        return ['ms' => null, 'nivel' => MONITOR_ROJO, 'estado' => 'Consulta fallida', 'detalle' => 'Error SQL: ' . $e->getMessage(), 'valor' => 'ERROR'];
    }
    if ($ms >= $crit) {
        return ['ms' => $ms, 'nivel' => MONITOR_ROJO, 'estado' => 'Latencia crítica', 'detalle' => "Consulta en {$ms} ms (límite {$crit} ms)", 'valor' => round($ms) . ' ms'];
    }
    if ($ms >= $warn) {
        return ['ms' => $ms, 'nivel' => MONITOR_AMBAR, 'estado' => 'Respuesta lenta', 'detalle' => "Consulta en {$ms} ms (alerta desde {$warn} ms)", 'valor' => round($ms) . ' ms'];
    }
    return ['ms' => $ms, 'nivel' => MONITOR_VERDE, 'estado' => 'Operación normal', 'detalle' => "Consulta en {$ms} ms · {$n} productos activos", 'valor' => round($ms) . ' ms'];
}

/* =========================================================================
 * 4. ESTADÍSTICAS DE TRÁFICO REAL
 * ========================================================================= */

function monitor_traffic_stats(): array
{
    $base = [
        'disponible' => false, 'ventana_min' => 5, 'solicitudes' => 0, 'por_min' => 0.0,
        'errores_5xx' => 0, 'errores_4xx' => 0, 'tasa_5xx' => 0.0, 'tasa_4xx' => 0.0,
        'lat_prom_ms' => 0.0, 'lat_p95_ms' => 0.0,
        'login_fallidos_15m' => 0, 'login_ok_15m' => 0, 'top' => [],
    ];
    try {
        $pdo = getPDO();
        if (!$pdo) {
            return $base;
        }
        monitor_with_schema($pdo, static function (PDO $pdo) use (&$base): void {
            $desde = date('Y-m-d H:i:s', time() - 300);
            $st = $pdo->prepare('SELECT COUNT(*) AS n,
                                        COALESCE(SUM(`status` >= 500), 0) AS e5,
                                        COALESCE(SUM(`status` >= 400 AND `status` < 500), 0) AS e4,
                                        COALESCE(AVG(`duration_ms`), 0) AS av
                                 FROM `monitor_requests` WHERE `ts` >= ?');
            $st->execute([$desde]);
            $r = $st->fetch();
            $n = (int)$r['n'];

            $p95 = 0.0;
            if ($n > 0) {
                $q = $pdo->prepare('SELECT `duration_ms` FROM `monitor_requests` WHERE `ts` >= ? ORDER BY `duration_ms` ASC LIMIT 20000');
                $q->execute([$desde]);
                $vals = $q->fetchAll(PDO::FETCH_COLUMN);
                if ($vals) {
                    $p95 = (float)$vals[max(0, (int)ceil(count($vals) * 0.95) - 1)];
                }
            }

            $top = [];
            $q = $pdo->prepare('SELECT `endpoint`, COUNT(*) AS n, COALESCE(SUM(`status` >= 500), 0) AS e5, AVG(`duration_ms`) AS av
                                FROM `monitor_requests` WHERE `ts` >= ? GROUP BY `endpoint` ORDER BY n DESC LIMIT 8');
            $q->execute([$desde]);
            foreach ($q->fetchAll() as $row) {
                $top[] = ['endpoint' => $row['endpoint'], 'solicitudes' => (int)$row['n'],
                          'errores_5xx' => (int)$row['e5'], 'lat_prom_ms' => round((float)$row['av'], 1)];
            }

            $ev = ['login_fail' => 0, 'login_ok' => 0];
            $q = $pdo->prepare('SELECT `nombre`, COUNT(*) AS n FROM `monitor_events` WHERE `ts` >= ? GROUP BY `nombre`');
            $q->execute([date('Y-m-d H:i:s', time() - 900)]);
            foreach ($q->fetchAll() as $row) {
                $ev[$row['nombre']] = (int)$row['n'];
            }

            $base = [
                'disponible' => true, 'ventana_min' => 5, 'solicitudes' => $n, 'por_min' => round($n / 5, 2),
                'errores_5xx' => (int)$r['e5'], 'errores_4xx' => (int)$r['e4'],
                'tasa_5xx' => $n > 0 ? round(((int)$r['e5'] / $n) * 100, 2) : 0.0,
                'tasa_4xx' => $n > 0 ? round(((int)$r['e4'] / $n) * 100, 2) : 0.0,
                'lat_prom_ms' => round((float)$r['av'], 1), 'lat_p95_ms' => round($p95, 1),
                'login_fallidos_15m' => $ev['login_fail'], 'login_ok_15m' => $ev['login_ok'], 'top' => $top,
            ];
        });
    } catch (Throwable $e) {
        // se devuelve lo disponible
    }
    return $base;
}

function monitor_nivel_por_umbral(float $valor, float $warn, float $crit): int
{
    return $valor >= $crit ? MONITOR_ROJO : ($valor >= $warn ? MONITOR_AMBAR : MONITOR_VERDE);
}

function monitor_items_trafico(array $s): array
{
    if (!$s['disponible']) {
        return [];
    }
    $n = $s['solicitudes'];
    $suficiente = $n >= 5;
    $mk = static function (string $id, string $nombre, string $desc, string $resp, int $nivel, string $estado, string $valor, string $detalle, string $umbral, ?float $num): array {
        return ['id' => $id, 'grupo' => 'trafico', 'capa' => 'trafico', 'tipo' => 'trafico', 'nombre' => $nombre,
                'ruta' => null, 'desc' => $desc, 'resp' => $resp, 'nivel' => $nivel, 'estado' => $estado,
                'valor' => $valor, 'detalle' => $detalle, 'umbral' => $umbral, 'http' => null,
                'latencia_ms' => null, 'valor_num' => $num];
    };

    $nv5 = $suficiente ? monitor_nivel_por_umbral($s['tasa_5xx'], 1.0, 5.0) : MONITOR_VERDE;
    $nv4 = $suficiente ? monitor_nivel_por_umbral($s['tasa_4xx'], 10.0, 30.0) : MONITOR_VERDE;
    $nvA = $suficiente ? monitor_nivel_por_umbral($s['lat_prom_ms'], 1000, 3000) : MONITOR_VERDE;
    $nvP = $suficiente ? monitor_nivel_por_umbral($s['lat_p95_ms'], 2000, 5000) : MONITOR_VERDE;
    $nvL = monitor_nivel_por_umbral((float)$s['login_fallidos_15m'], 5, 10);
    $muestra = $suficiente ? '' : ' · muestra insuficiente (< 5 solicitudes)';

    return [
        $mk('trafico_volumen', 'Volumen de solicitudes (5 min)', 'Peticiones reales atendidas por el portal', 'Carlos López · Desarrollador',
            MONITOR_VERDE, $n > 0 ? 'Tráfico activo' : 'Sin tráfico reciente', "{$n} solicitudes",
            'Promedio de ' . $s['por_min'] . ' solicitudes por minuto', 'Informativo', (float)$n),
        $mk('trafico_5xx', 'Errores del servidor (HTTP 5xx)', 'Fallos internos sobre el total de solicitudes', 'Emmanuel Ajsivinac · QA Lead',
            $nv5, $nv5 === 0 ? 'Operación normal' : ($nv5 === 1 ? 'Requiere atención' : 'Tasa crítica'), $s['tasa_5xx'] . ' %',
            "{$s['errores_5xx']} errores de {$n} solicitudes" . $muestra, 'Verde < 1 % · Ámbar ≥ 1 % · Rojo ≥ 5 %', (float)$s['tasa_5xx']),
        $mk('trafico_4xx', 'Errores del cliente (HTTP 4xx)', 'Rutas inexistentes o solicitudes rechazadas', 'Oscar Ortíz · Desarrollador',
            $nv4, $nv4 === 0 ? 'Operación normal' : ($nv4 === 1 ? 'Requiere atención' : 'Tasa crítica'), $s['tasa_4xx'] . ' %',
            "{$s['errores_4xx']} solicitudes con 4xx de {$n}" . $muestra, 'Verde < 10 % · Ámbar ≥ 10 % · Rojo ≥ 30 %', (float)$s['tasa_4xx']),
        $mk('trafico_lat_avg', 'Latencia promedio de respuesta', 'Tiempo medio de atención de las peticiones', 'Carlos López · Desarrollador',
            $nvA, $nvA === 0 ? 'Operación normal' : ($nvA === 1 ? 'Respuesta lenta' : 'Latencia crítica'), round($s['lat_prom_ms']) . ' ms',
            'Promedio de los últimos 5 minutos' . $muestra, 'Verde < 1000 ms · Ámbar ≥ 1000 ms · Rojo ≥ 3000 ms', (float)$s['lat_prom_ms']),
        $mk('trafico_lat_p95', 'Latencia P95 de respuesta', '95 % de las peticiones responde en menos de este tiempo', 'Victor Castillo · DBA',
            $nvP, $nvP === 0 ? 'Operación normal' : ($nvP === 1 ? 'Respuesta lenta' : 'Latencia crítica'), round($s['lat_p95_ms']) . ' ms',
            'Percentil 95 de los últimos 5 minutos' . $muestra, 'Verde < 2000 ms · Ámbar ≥ 2000 ms · Rojo ≥ 5000 ms', (float)$s['lat_p95_ms']),
        $mk('login_fallidos', 'Intentos de login fallidos (15 min)', 'Indicador de fricción o posible fuerza bruta', 'Carlos López · Desarrollador',
            $nvL, $nvL === 0 ? 'Operación normal' : ($nvL === 1 ? 'Monitorear riesgo' : 'Posible ataque'), $s['login_fallidos_15m'] . ' intentos',
            $s['login_ok_15m'] . ' inicios de sesión exitosos en el mismo periodo', 'Verde < 5 · Ámbar ≥ 5 · Rojo ≥ 10', (float)$s['login_fallidos_15m']),
    ];
}

/* =========================================================================
 * 5. CONSOLIDACIÓN
 * ========================================================================= */

function monitor_collect(bool $fresh = false): array
{
    $cache = rtrim(sys_get_temp_dir(), '/\\') . DIRECTORY_SEPARATOR . 'techstore_monitor_cache.json';
    if (!$fresh && is_file($cache) && (time() - (int)@filemtime($cache)) < MONITOR_CACHE_TTL) {
        $raw = @file_get_contents($cache);
        $j = $raw ? json_decode($raw, true) : null;
        if (is_array($j)) {
            return $j;
        }
    }

    $t0 = microtime(true);
    $defs = monitor_definiciones();
    $http = monitor_http_multi($defs);
    $items = [];

    foreach ($defs as $d) {
        $codigo = null;
        if ($d['tipo'] === 'db') {
            $r = monitor_check_db($d);
            $nivel = $r['nivel']; $estado = $r['estado']; $detalle = $r['detalle'];
            $valor = $r['valor']; $ms = $r['ms'];
        } else {
            $r = $http[$d['id']] ?? ['code' => 0, 'ms' => 0.0, 'body' => '', 'err' => 'Sin datos del sondeo'];
            [$nivel, $estado, $detalle] = monitor_evaluar($d, $r['code'], (float)$r['ms'], $r['body'], $r['err']);
            $codigo = $r['code'];
            $ms = round((float)$r['ms'], 1);
            $valor = $r['code'] === 0 ? 'Sin respuesta' : round($ms) . ' ms';
            if (isset($d['post']) && $r['code'] >= 200 && $r['code'] < 400 && $nivel < MONITOR_ROJO) {
                $p = ($d['post'])($r, $r['body']);
                if (is_array($p) && $p[0] >= $nivel) {
                    $nivel = $p[0]; $estado = $p[1]; $detalle = $p[2];
                    if (isset($p[3])) {
                        $valor = $p[3];
                    }
                }
            }
        }
        $um = $d['umbral'];
        $items[] = [
            'id' => $d['id'], 'grupo' => $d['grupo'], 'capa' => $d['capa'], 'tipo' => $d['tipo'],
            'nombre' => $d['nombre'], 'ruta' => $d['ruta'], 'desc' => $d['desc'], 'resp' => $d['resp'],
            'nivel' => $nivel, 'estado' => $estado, 'valor' => $valor, 'detalle' => $detalle,
            'umbral' => "Verde < {$um['warn']} ms · Ámbar ≥ {$um['warn']} ms · Rojo ≥ {$um['crit']} ms",
            'http' => $codigo, 'latencia_ms' => $ms, 'valor_num' => $ms,
        ];
    }

    $stats = monitor_traffic_stats();
    foreach (monitor_items_trafico($stats) as $it) {
        $items[] = $it;
    }

    $cuenta = [0, 0, 0];
    $sumLat = 0.0;
    $nLat = 0;
    $max = MONITOR_VERDE;
    foreach ($items as $it) {
        $cuenta[$it['nivel']]++;
        $max = max($max, $it['nivel']);
        if ($it['latencia_ms'] !== null) {
            $sumLat += (float)$it['latencia_ms'];
            $nLat++;
        }
    }

    $res = [
        'ok'          => true,
        'generado'    => date('c'),
        'duracion_ms' => round((microtime(true) - $t0) * 1000, 1),
        'global'      => [
            'nivel' => $max,
            'texto' => [MONITOR_VERDE => 'Operación normal', MONITOR_AMBAR => 'Requiere atención', MONITOR_ROJO => 'Incidente crítico'][$max],
        ],
        'resumen'     => [
            'total' => count($items), 'verdes' => $cuenta[0], 'ambar' => $cuenta[1], 'rojos' => $cuenta[2],
            'latencia_prom_ms' => $nLat > 0 ? round($sumLat / $nLat, 1) : 0.0,
        ],
        'grupos'      => monitor_grupos(),
        'items'       => $items,
        'trafico'     => $stats,
    ];
    @file_put_contents($cache, json_encode($res, JSON_UNESCAPED_UNICODE), LOCK_EX);
    return $res;
}

/* =========================================================================
 * 6. EXPOSICIÓN PARA PROMETHEUS
 * ========================================================================= */

function monitor_label(string $v): string
{
    return str_replace(['\\', '"', "\n"], ['\\\\', '\\"', '\\n'], $v);
}

function monitor_prometheus_text(): string
{
    if (monitor_is_probe()) {
        return ''; // evita recursión: el sondeo consulta este mismo endpoint
    }
    try {
        $d = monitor_collect();
    } catch (Throwable $e) {
        return '';
    }
    $o = [];
    $lbl = static fn(array $it): string => sprintf(
        'id="%s",nombre="%s",endpoint="%s",capa="%s",grupo="%s"',
        monitor_label($it['id']), monitor_label($it['nombre']), monitor_label((string)($it['ruta'] ?? '')),
        monitor_label($it['capa']), monitor_label($it['grupo'])
    );
    $probes = array_values(array_filter($d['items'], static fn($i) => $i['tipo'] !== 'trafico'));

    $o[] = '# HELP techstore_endpoint_up Endpoint operativo (1 = verde o ambar, 0 = rojo)';
    $o[] = '# TYPE techstore_endpoint_up gauge';
    foreach ($probes as $i) {
        $o[] = 'techstore_endpoint_up{' . $lbl($i) . '} ' . ($i['nivel'] < MONITOR_ROJO ? 1 : 0);
    }
    $o[] = '# HELP techstore_endpoint_semaforo Semaforo del endpoint (0 = verde, 1 = ambar, 2 = rojo)';
    $o[] = '# TYPE techstore_endpoint_semaforo gauge';
    foreach ($d['items'] as $i) {
        $o[] = 'techstore_endpoint_semaforo{' . $lbl($i) . '} ' . $i['nivel'];
    }
    $o[] = '# HELP techstore_endpoint_latency_ms Latencia del ultimo sondeo del endpoint en milisegundos';
    $o[] = '# TYPE techstore_endpoint_latency_ms gauge';
    foreach ($probes as $i) {
        if ($i['latencia_ms'] !== null) {
            $o[] = 'techstore_endpoint_latency_ms{' . $lbl($i) . '} ' . $i['latencia_ms'];
        }
    }
    $o[] = '# HELP techstore_endpoint_http_status Codigo HTTP devuelto por el ultimo sondeo (0 = sin respuesta)';
    $o[] = '# TYPE techstore_endpoint_http_status gauge';
    foreach ($probes as $i) {
        if ($i['http'] !== null) {
            $o[] = 'techstore_endpoint_http_status{' . $lbl($i) . '} ' . $i['http'];
        }
    }
    $o[] = '# HELP techstore_semaforo_global Semaforo global del sitio (maximo de todos los semaforos)';
    $o[] = '# TYPE techstore_semaforo_global gauge';
    $o[] = 'techstore_semaforo_global ' . $d['global']['nivel'];
    $o[] = '# HELP techstore_semaforos_total Cantidad de semaforos por nivel';
    $o[] = '# TYPE techstore_semaforos_total gauge';
    $o[] = 'techstore_semaforos_total{nivel="verde"} ' . $d['resumen']['verdes'];
    $o[] = 'techstore_semaforos_total{nivel="ambar"} ' . $d['resumen']['ambar'];
    $o[] = 'techstore_semaforos_total{nivel="rojo"} ' . $d['resumen']['rojos'];
    $o[] = '# HELP techstore_monitor_check_duration_ms Duracion total del ciclo de sondeo';
    $o[] = '# TYPE techstore_monitor_check_duration_ms gauge';
    $o[] = 'techstore_monitor_check_duration_ms ' . $d['duracion_ms'];

    $t = $d['trafico'];
    if ($t['disponible']) {
        $g = [
            ['techstore_http_requests_5m', 'Solicitudes reales atendidas en los ultimos 5 minutos', $t['solicitudes']],
            ['techstore_http_error_rate_5m_percent', 'Porcentaje de respuestas HTTP 5xx en 5 minutos', $t['tasa_5xx']],
            ['techstore_http_client_error_rate_5m_percent', 'Porcentaje de respuestas HTTP 4xx en 5 minutos', $t['tasa_4xx']],
            ['techstore_http_latency_avg_ms_5m', 'Latencia promedio de respuesta en 5 minutos (ms)', $t['lat_prom_ms']],
            ['techstore_http_latency_p95_ms_5m', 'Latencia P95 de respuesta en 5 minutos (ms)', $t['lat_p95_ms']],
            ['techstore_login_fallidos_15m', 'Intentos de login fallidos en 15 minutos', $t['login_fallidos_15m']],
            ['techstore_login_exitosos_15m', 'Inicios de sesion exitosos en 15 minutos', $t['login_ok_15m']],
        ];
        foreach ($g as [$nombre, $ayuda, $valor]) {
            $o[] = "# HELP {$nombre} {$ayuda}";
            $o[] = "# TYPE {$nombre} gauge";
            $o[] = "{$nombre} {$valor}";
        }

        try {
            $pdo = getPDO();
            if ($pdo) {
                $rows = $pdo->query("SELECT `endpoint`, `status_class`, `total`, `sum_ms` FROM `monitor_totals` ORDER BY `endpoint`, `status_class`")->fetchAll();
                $o[] = '# HELP techstore_http_requests_total Peticiones HTTP reales atendidas por endpoint y clase de estado';
                $o[] = '# TYPE techstore_http_requests_total counter';
                $suma = [];
                $cant = [];
                $ev = [];
                foreach ($rows as $r) {
                    if (strncmp($r['endpoint'], 'evt:', 4) === 0) {
                        $ev[substr($r['endpoint'], 4)] = (int)$r['total'];
                        continue;
                    }
                    $e = monitor_label($r['endpoint']);
                    $o[] = 'techstore_http_requests_total{endpoint="' . $e . '",status="' . monitor_label($r['status_class']) . '"} ' . (int)$r['total'];
                    $suma[$e] = ($suma[$e] ?? 0.0) + (float)$r['sum_ms'];
                    $cant[$e] = ($cant[$e] ?? 0) + (int)$r['total'];
                }
                $o[] = '# HELP techstore_http_request_duration_ms_sum Suma acumulada de duracion de peticiones (ms)';
                $o[] = '# TYPE techstore_http_request_duration_ms_sum counter';
                foreach ($suma as $e => $v) {
                    $o[] = 'techstore_http_request_duration_ms_sum{endpoint="' . $e . '"} ' . round($v, 2);
                }
                $o[] = '# HELP techstore_http_request_duration_ms_count Cantidad de peticiones medidas';
                $o[] = '# TYPE techstore_http_request_duration_ms_count counter';
                foreach ($cant as $e => $v) {
                    $o[] = 'techstore_http_request_duration_ms_count{endpoint="' . $e . '"} ' . $v;
                }
                $o[] = '# HELP techstore_eventos_total Eventos acumulados de negocio y seguridad';
                $o[] = '# TYPE techstore_eventos_total counter';
                foreach ($ev as $n => $v) {
                    $o[] = 'techstore_eventos_total{evento="' . monitor_label($n) . '"} ' . $v;
                }
            }
        } catch (Throwable $e) {
            // sin acumulados
        }
    }
    return implode("\n", $o) . "\n";
}
