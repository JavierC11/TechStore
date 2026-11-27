<?php
/**
 * Tech Store — Motor de Test, Benchmark y Generación de Datos Aleatorios en Tiempo Real
 * -------------------------------------------------------------------------------------
 * Inserta clientes, pedidos reales con productos del catálogo, movimientos de inventario,
 * tráfico HTTP sintético/real (códigos 2xx/4xx/5xx y latencias) y sincroniza deltas con
 * el microservicio ecommerce-exporter (:9101) para que los cambios se reflejen en vivo en:
 *   1) Los 27 Semáforos del Panel de Administración y las tarjetas/gráficas de ventas.
 *   2) Prometheus TSDB (métricas pulso_*, techstore_* y ecommerce_kpi_*).
 *   3) Los tableros de Grafana (Semáforos de Endpoints, Tech Store + MySQL y KPIs K01–K10).
 */

declare(strict_types=1);

require_once __DIR__ . '/monitor.php';

function benchmark_exporter_post(string $path, array $payload = []): ?array
{
    $expo = monitor_env('EXPORTER_URL', 'http://ecommerce-exporter:9101');
    $url  = $expo . $path;
    $body = json_encode($payload, JSON_UNESCAPED_UNICODE);

    if (function_exists('curl_init')) {
        $ch = curl_init($url);
        curl_setopt_array($ch, [
            CURLOPT_POST           => true,
            CURLOPT_POSTFIELDS     => $body,
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_TIMEOUT        => 3,
            CURLOPT_CONNECTTIMEOUT => 1,
            CURLOPT_HTTPHEADER     => ['Content-Type: application/json', 'X-Monitor-Probe: 1'],
        ]);
        $raw  = curl_exec($ch);
        $code = (int)curl_getinfo($ch, CURLINFO_HTTP_CODE);
        curl_close($ch);
        if ($code >= 200 && $code < 300 && is_string($raw)) {
            return json_decode($raw, true) ?: null;
        }
        return null;
    }

    $ctx = stream_context_create([
        'http' => [
            'method'  => 'POST',
            'timeout' => 3,
            'header'  => "Content-Type: application/json\r\nX-Monitor-Probe: 1\r\n",
            'content' => $body,
        ],
    ]);
    $raw = @file_get_contents($url, false, $ctx);
    return is_string($raw) ? (json_decode($raw, true) ?: null) : null;
}

function benchmark_exporter_status(): ?array
{
    $expo = monitor_env('EXPORTER_URL', 'http://ecommerce-exporter:9101');
    $url  = $expo . '/api/status';
    if (function_exists('curl_init')) {
        $ch = curl_init($url);
        curl_setopt_array($ch, [
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_TIMEOUT        => 2,
            CURLOPT_CONNECTTIMEOUT => 1,
            CURLOPT_HTTPHEADER     => ['X-Monitor-Probe: 1'],
        ]);
        $raw  = curl_exec($ch);
        $code = (int)curl_getinfo($ch, CURLINFO_HTTP_CODE);
        curl_close($ch);
        if ($code === 200 && is_string($raw)) {
            return json_decode($raw, true) ?: null;
        }
        return null;
    }
    $raw = @file_get_contents($url);
    return is_string($raw) ? (json_decode($raw, true) ?: null) : null;
}

/** Obtiene en tiempo real todos los indicadores del panel administrativo + K01–K10. */
function benchmark_live_stats(PDO $pdo): array
{
    $totalProd  = (int)$pdo->query("SELECT COUNT(*) FROM `productos` WHERE `activo`=1")->fetchColumn();
    $sinStock   = (int)$pdo->query("SELECT COUNT(*) FROM `productos` WHERE `stock`=0 AND `activo`=1")->fetchColumn();
    $stockBajo  = (int)$pdo->query("SELECT COUNT(*) FROM `productos` WHERE `stock`>0 AND `stock`<=`stock_minimo` AND `activo`=1")->fetchColumn();
    $totalStock = (int)$pdo->query("SELECT COALESCE(SUM(`stock`),0) FROM `productos` WHERE `activo`=1")->fetchColumn();
    $valorInv   = (float)$pdo->query("SELECT COALESCE(SUM(`stock` * `precio`),0) FROM `productos` WHERE `activo`=1")->fetchColumn();

    $pedRows      = $pdo->query("SELECT `estado`, `canal`, `pago`, `totales_json` FROM `pedidos`")->fetchAll();
    $totalPed     = count($pedRows);
    $ventasTot    = 0.0;
    $ventasCont   = 0;
    $pedPorEstado = [];
    $pedPorCanal  = [];
    $pedPorPago   = [];
    $entregadosOk = 0;
    $cancelados   = 0;

    foreach ($pedRows as $pr) {
        $st = $pr['estado'] ?? 'Borrador';
        $pedPorEstado[$st] = ($pedPorEstado[$st] ?? 0) + 1;

        $cn = $pr['canal'] ?? 'Tienda Web';
        $pedPorCanal[$cn] = ($pedPorCanal[$cn] ?? 0) + 1;

        $pg = $pr['pago'] ?? 'Tarjeta crédito/débito';
        $pedPorPago[$pg] = ($pedPorPago[$pg] ?? 0) + 1;

        $tData = json_decode($pr['totales_json'] ?? '[]', true) ?: [];
        $monto = (float)($tData['total'] ?? 0.0);

        if ($st !== 'Cancelado') {
            $ventasTot += $monto;
            $ventasCont++;
        } else {
            $cancelados++;
        }
        if ($st === 'Entregado') {
            $entregadosOk++;
        }
    }

    $activosPed   = max(0, $totalPed - $cancelados);
    $ticketMedio  = $ventasCont > 0 ? round($ventasTot / $ventasCont, 2) : 0.0;
    $tasaEntregas = $activosPed > 0 ? round(($entregadosOk / $activosPed) * 100, 1) : 0.0;

    $bitRows = $pdo->query("SELECT `ts`, `user`, `action`, `detail` FROM `bitacora` ORDER BY `id` DESC LIMIT 6")->fetchAll();

    $expStatus = benchmark_exporter_status();
    $kpis      = $expStatus['metrics'] ?? null;

    return [
        'ok'             => true,
        'ts'             => date('c'),
        'total_prod'     => $totalProd,
        'sin_stock'      => $sinStock,
        'stock_bajo'     => $stockBajo,
        'total_stock'    => $totalStock,
        'valor_inv'      => round($valorInv, 2),
        'total_ped'      => $totalPed,
        'activos_ped'    => $activosPed,
        'entregados_ok'  => $entregadosOk,
        'cancelados'     => $cancelados,
        'ventas_tot'     => round($ventasTot, 2),
        'ticket_medio'   => $ticketMedio,
        'tasa_entregas'  => $tasaEntregas,
        'ped_por_estado' => $pedPorEstado,
        'ped_por_canal'  => $pedPorCanal,
        'ped_por_pago'   => $pedPorPago,
        'bitacora'       => $bitRows,
        'kpis'           => $kpis,
    ];
}

/** Inyecta un lote realista de tráfico HTTP, clientes, pedidos y movimientos de inventario. */
function benchmark_run(PDO $pdo, string $profile = 'aleatorio', int $count = 8): array
{
    $t0 = microtime(true);
    $allowedProfiles = ['aleatorio', 'normal', 'estres', 'critico'];
    if (!in_array($profile, $allowedProfiles, true)) {
        $profile = 'aleatorio';
    }
    $count = max(1, min(30, $count));

    $nombres = [
        ' Alejandro Méndez', 'María Fernanda López', 'Roberto Castellanos', 'Lucía Marroquín',
        'Jorge Luis Cabrera', 'Gabriela Asturias', 'Fernando Solares', 'Daniela Estrada',
        'Héctor Villatoro', 'Paola Monterroso', 'Ricardo Barrios', 'Valeria Cifuentes',
        'Estuardo Samayoa', 'Claudia Santizo', 'Pablo JoséGirón', 'Andrea Echeverría',
    ];
    $empresas = [
        'Inversiones Digitales S.A.', 'Soluciones Cloud GT', 'Corporación Altamira',
        'Grupo Tecnológico Centroamericano', 'Consultores Asociados S.A.', 'Redes y Sistemas GT',
    ];
    $zonas = [
        ['depto' => 'Guatemala', 'muni' => 'Guatemala', 'dir' => 'Av. Reforma 12-45 Zona 10, Edif. Reforma Obelisco'],
        ['depto' => 'Guatemala', 'muni' => 'Guatemala', 'dir' => '5a Av. 15-45 Zona 14, Centro Empresarial'],
        ['depto' => 'Guatemala', 'muni' => 'Guatemala', 'dir' => 'Vía 5 4-20 Zona 4, Distrito Tecnológico'],
        ['depto' => 'Guatemala', 'muni' => 'Santa Catarina Pinula', 'dir' => 'Km 14.5 Carretera a El Salvador, Plaza Concepción'],
        ['depto' => 'Guatemala', 'muni' => 'Mixco', 'dir' => 'Blvd. San Cristóbal 8-30 Zona 8 de Mixco'],
        ['depto' => 'Sacatepéquez', 'muni' => 'Antigua Guatemala', 'dir' => '4a Calle Oriente N.º 28, La Antigua'],
        ['depto' => 'Quetzaltenango', 'muni' => 'Quetzaltenango', 'dir' => '14 Av. 3-40 Zona 3, Xela'],
    ];
    $canales  = ['Tienda Web', 'Tienda Web', 'Tienda Web', 'WhatsApp', 'Teléfono', 'Corporativo B2B'];
    $pagos    = ['Tarjeta crédito/débito', 'Tarjeta crédito/débito', 'Transferencia ACH', 'Visacuotas', 'Contra entrega'];
    $franjas  = ['Matutina (08:00 - 12:00)', 'Vespertina (13:00 - 17:00)', 'Express (< 4 horas)'];

    // Obtener catálogo actual de MySQL
    $prods = $pdo->query("SELECT `sku`, `nombre`, `categoria`, `precio`, `stock`, `stock_minimo`, `kg`, `m3` FROM `productos` WHERE `activo`=1")->fetchAll();
    if (!$prods) {
        return ['ok' => false, 'error' => 'No hay productos activos en el catálogo para generar pedidos.'];
    }

    // Secuencia correlativa de pedidos y clientes
    $seqRow = $pdo->query("SELECT `valor` FROM `configuracion_sitio` WHERE `clave`='seq_pedidos'")->fetchColumn();
    $maxNum = (int)$pdo->query("SELECT COALESCE(MAX(CAST(SUBSTRING(`id`, 5) AS UNSIGNED)), 55) FROM `pedidos` WHERE `id` LIKE 'PED-%'")->fetchColumn();
    $seq    = max((int)$seqRow, $maxNum);

    $maxCli = (int)$pdo->query("SELECT COALESCE(MAX(CAST(SUBSTRING(`id`, 5) AS UNSIGNED)), 20) FROM `clientes` WHERE `id` LIKE 'CLI-%'")->fetchColumn();

    $stmtCli = $pdo->prepare("
        INSERT INTO `clientes` (`id`, `nombre`, `tipo`, `nit`, `telefono`, `email`, `entrega_json`, `facturacion_json`, `creado_en`)
        VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?)
    ");
    $stmtPed = $pdo->prepare("
        INSERT INTO `pedidos` (
            `id`, `estado`, `fecha`, `cliente_id`, `cliente_json`, `entrega_json`, `facturacion_json`,
            `items_json`, `envio`, `totales_json`, `canal`, `pago`, `prioridad`, `franja`,
            `fecha_entrega`, `obs_cliente`, `notas_internas`, `creado_por`, `actualizado`
        ) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)
    ");
    $stmtUpdStock = $pdo->prepare("UPDATE `productos` SET `stock` = ? WHERE `sku` = ?");
    $stmtMov = $pdo->prepare("
        INSERT IGNORE INTO `movimientos_inventario` (`id`, `ts`, `sku`, `tipo`, `delta`, `stock_antes`, `stock_despues`, `motivo`, `ref`, `usuario`)
        VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?)
    ");

    $nowStr       = date('Y-m-d H:i:s');
    $hoyFecha     = date('Y-m-d');
    $creados      = [];
    $montoTotal   = 0.0;
    $unidadesVend = 0;
    $agotadosProv = 0;

    for ($i = 0; $i < $count; $i++) {
        $seq++;
        $maxCli++;
        $pedId = sprintf('PED-%04d', $seq);
        $cliId = sprintf('CLI-%04d', $maxCli);

        $esEmpresa = (mt_rand(1, 100) <= 28);
        $nomCli    = $esEmpresa
            ? $empresas[array_rand($empresas)]
            : trim($nombres[array_rand($nombres)]);
        $tipoCli   = $esEmpresa ? 'Corporativo' : 'Individual';
        $nit       = (string)mt_rand(1000000, 9999999) . '-' . mt_rand(0, 9);
        $tel       = '+502 ' . mt_rand(3000, 5999) . '-' . mt_rand(1000, 9999);
        $slugMail  = strtolower(preg_replace('/[^a-z0-9]+/i', '.', iconv('UTF-8', 'ASCII//TRANSLIT//IGNORE', $nomCli) ?: 'cliente'));
        $email     = trim($slugMail, '.') . mt_rand(10, 99) . '@cliente.gt';
        $ubic      = $zonas[array_rand($zonas)];

        $entrega = [
            'contacto'     => $nomCli,
            'telefono'     => $tel,
            'departamento' => $ubic['depto'],
            'municipio'    => $ubic['muni'],
            'direccion'    => $ubic['dir'],
            'referencia'   => 'Generado por Benchmark en vivo',
        ];
        $facturacion = [
            'nit'    => $nit,
            'nombre' => $nomCli,
            'correo' => $email,
        ];

        $stmtCli->execute([
            $cliId, $nomCli, $tipoCli, $nit, $tel, $email,
            json_encode($entrega, JSON_UNESCAPED_UNICODE),
            json_encode($facturacion, JSON_UNESCAPED_UNICODE),
            $nowStr,
        ]);

        // Seleccionar entre 1 y 3 productos para la orden
        $numItems = mt_rand(1, min(3, count($prods)));
        $idxs     = (array)array_rand($prods, $numItems);
        $items    = [];
        $subTotal = 0.0;
        $pesoTot  = 0.0;
        $volTot   = 0.0;

        foreach ($idxs as $pIdx) {
            $pr   = &$prods[$pIdx];
            $cant = mt_rand(1, 2);
            $antes = (int)$pr['stock'];

            if ($profile === 'normal') {
                // En ráfaga saludable reabastecemos automáticamente si iba a quedar en 0
                if ($antes < $cant + 2) {
                    $rep = 12;
                    $stmtUpdStock->execute([$antes + $rep, $pr['sku']]);
                    $stmtMov->execute([
                        'MOV-B-' . uniqid(), $nowStr, $pr['sku'], 'entrada', $rep,
                        $antes, $antes + $rep, 'Reposición automática Benchmark', $pedId, 'benchmark',
                    ]);
                    $antes += $rep;
                    $pr['stock'] = $antes;
                }
                $despues = max(1, $antes - $cant);
            } elseif ($profile === 'critico' && $agotadosProv < 2 && $antes > 0) {
                // En modo crítico forzamos quiebre de stock real en 1-2 artículos
                $cant    = max(1, min($antes, 3));
                $despues = 0;
                $agotadosProv++;
            } else {
                $despues = max(0, $antes - $cant);
            }

            if ($despues !== $antes) {
                $stmtUpdStock->execute([$despues, $pr['sku']]);
                $stmtMov->execute([
                    'MOV-' . uniqid() . '-' . $i, $nowStr, $pr['sku'], 'salida', -($antes - $despues),
                    $antes, $despues, 'Venta Benchmark E-commerce', $pedId, 'benchmark',
                ]);
                $pr['stock'] = $despues;
            }

            $precio = (float)$pr['precio'];
            $linea  = round($precio * $cant, 2);
            $subTotal += $linea;
            $pesoTot  += (float)$pr['kg'] * $cant;
            $volTot   += (float)$pr['m3'] * $cant;
            $unidadesVend += $cant;

            $items[] = [
                'sku'       => $pr['sku'],
                'nombre'    => $pr['nombre'],
                'categoria' => $pr['categoria'],
                'precio'    => $precio,
                'cantidad'  => $cant,
                'subtotal'  => $linea,
                'kg'        => (float)$pr['kg'],
                'm3'        => (float)$pr['m3'],
            ];
            unset($pr);
        }

        // Estado del pedido según el perfil de prueba
        if ($profile === 'normal') {
            $poolEstados = ['Entregado', 'Entregado', 'Entregado', 'En ruta', 'Aprobado'];
        } elseif ($profile === 'estres') {
            $poolEstados = ['Preparando en bodega', 'Preparando en bodega', 'Por Aprobar', 'En ruta', 'Entregado'];
        } elseif ($profile === 'critico') {
            $poolEstados = ['Preparando en bodega', 'Por Aprobar', 'Cancelado', 'Preparando en bodega', 'En ruta'];
        } else {
            $poolEstados = ['Entregado', 'Entregado', 'En ruta', 'Preparando en bodega', 'Aprobado', 'Por Aprobar'];
        }
        $estado = $poolEstados[array_rand($poolEstados)];
        $canal  = $canales[array_rand($canales)];
        $pago   = $pagos[array_rand($pagos)];
        $envio  = $subTotal >= 500 ? 0.0 : 35.0;
        $iva    = round($subTotal * 0.12, 2);
        $total  = round($subTotal + $envio, 2);

        if ($estado !== 'Cancelado') {
            $montoTotal += $total;
        }

        $totales = [
            'subtotal' => round($subTotal, 2),
            'descuento'=> 0.0,
            'iva'      => $iva,
            'envio'    => $envio,
            'total'    => $total,
            'kg'       => round($pesoTot, 2),
            'm3'       => round($volTot, 3),
        ];

        $cliSnap = ['id' => $cliId, 'nombre' => $nomCli, 'nit' => $nit, 'telefono' => $tel, 'email' => $email, 'tipo' => $tipoCli];
        $stmtPed->execute([
            $pedId, $estado, $nowStr, $cliId,
            json_encode($cliSnap, JSON_UNESCAPED_UNICODE),
            json_encode($entrega, JSON_UNESCAPED_UNICODE),
            json_encode($facturacion, JSON_UNESCAPED_UNICODE),
            json_encode($items, JSON_UNESCAPED_UNICODE),
            $envio,
            json_encode($totales, JSON_UNESCAPED_UNICODE),
            $canal, $pago,
            ($total >= 12000 ? 'Alta' : 'Normal'),
            $franjas[array_rand($franjas)],
            $hoyFecha,
            'Orden generada desde Motor de Benchmark',
            'Perfil de prueba: ' . strtoupper($profile),
            'benchmark',
            $nowStr,
        ]);

        $creados[] = [
            'id'        => $pedId,
            'cliente'   => $nomCli,
            'producto'  => $items[0]['nombre'] . (count($items) > 1 ? ' (+' . (count($items) - 1) . ' más)' : ''),
            'unidades'  => array_sum(array_column($items, 'cantidad')),
            'canal'     => $canal,
            'pago'      => $pago,
            'estado'    => $estado,
            'total_gtq' => $total,
        ];
    }

    // Actualizar secuencia correlativa
    $pdo->prepare("INSERT INTO `configuracion_sitio` (`clave`, `valor`, `descripcion`) VALUES ('seq_pedidos', ?, 'Secuencia correlativa') ON DUPLICATE KEY UPDATE `valor` = VALUES(`valor`)")
        ->execute([(string)$seq]);

    // 2. Inyectar telemetría de peticiones HTTP y eventos de seguridad acorde al perfil
    $endpointsPool = ['/tienda', '/tienda', '/t-carrito', '/t-checkout', '/api.php:sync', '/api.php:snapshot', '/login', '/admin', '/bodega', '/logistica'];
    $httpCount     = 0;
    $err4xx        = 0;
    $err5xx        = 0;
    $loginFails    = 0;
    $loginOks      = 0;

    if ($profile === 'normal') {
        $reqBurst   = $count * 5;
        $loginOks   = mt_rand(2, 4);
        $loginFails = 0;
    } elseif ($profile === 'estres') {
        $reqBurst   = $count * 5;
        $loginOks   = 2;
        $loginFails = 6; // Dispara ÁMBAR en login_fallidos (>= 5)
    } elseif ($profile === 'critico') {
        $reqBurst   = $count * 6;
        $loginOks   = 1;
        $loginFails = 11; // Dispara ROJO en login_fallidos (>= 10)
    } else {
        $reqBurst   = $count * 4;
        $loginOks   = mt_rand(1, 3);
        $loginFails = mt_rand(0, 2);
    }

    for ($r = 0; $r < $reqBurst; $r++) {
        $ep = $endpointsPool[array_rand($endpointsPool)];
        $roll = mt_rand(1, 100);
        if ($profile === 'normal') {
            $status = 200;
            $ms     = round(mt_rand(140, 620) / 10, 1); // 14 - 62 ms
        } elseif ($profile === 'estres') {
            $status = ($roll <= 16) ? 404 : 200;
            $ms     = round(mt_rand(11800, 24500) / 10, 1); // 1180 - 2450 ms (Ámbar)
        } elseif ($profile === 'critico') {
            $status = ($roll <= 14) ? 503 : (($roll <= 28) ? 429 : 200);
            $ms     = round(mt_rand(33500, 56500) / 10, 1); // 3350 - 5650 ms (Rojo)
        } else {
            $status = ($roll <= 2) ? 500 : (($roll <= 6) ? 404 : 200);
            $ms     = round(mt_rand(180, 950) / 10, 1); // 18 - 95 ms
        }
        if ($status >= 500) $err5xx++;
        elseif ($status >= 400) $err4xx++;
        monitor_record($ep, $status, $ms);
        $httpCount++;
    }

    for ($lf = 0; $lf < $loginFails; $lf++) {
        monitor_event('login_fail');
    }
    for ($lo = 0; $lo < $loginOks; $lo++) {
        monitor_event('login_ok');
    }

    // 3. Registrar evento en bitácora administrativa
    $detalleBit = sprintf(
        'Benchmark [%s]: +%d pedidos (Q %s), %d peticiones HTTP (%d 4xx, %d 5xx)',
        strtoupper($profile), $count, number_format($montoTotal, 2), $httpCount, $err4xx, $err5xx
    );
    $pdo->prepare("INSERT INTO `bitacora` (`ts`, `user`, `action`, `detail`) VALUES (?, ?, ?, ?)")
        ->execute([$nowStr, 'admin', 'benchmark', $detalleBit]);

    // 4. Sincronizar deltas reales hacia ecommerce-exporter (:9101) para que K01–K10 reaccionen en Grafana y Web
    if ($profile === 'normal') {
        $sol = $count + 1;
        $deltas = [
            'p1_solicitudes_registradas'                  => $sol,
            'p2_solicitudes_evaluadas'                    => $sol,
            'p2_solicitudes_datos_validos'                => $sol,
            'p3_base_validas'                             => $sol,
            'p3_solicitudes_con_stock'                    => $sol,
            'p4_solicitudes_elegibles'                    => $count,
            'p4_pedidos_creados'                          => $count,
            'checkout_iniciados'                          => $sol,
            'checkout_abandonados'                        => 0,
            'monto_facturado_quetzales'                   => round($montoTotal, 2),
            'pedidos_con_monto'                           => $count,
            'p5_liquidaciones_plazo_vencido'              => $count,
            'p5_liquidaciones_en_plazo'                   => $count,
            'p6_pedidos_empacados'                        => $count,
            'p6_tiempo_preparacion_empaque_minutos_suma'  => $count * 21.0,
            'p7_despachos_plazo_vencido'                  => $count,
            'p7_despachos_en_plazo'                       => $count,
            'despachos_lead_time_count'                   => $count,
            'tiempo_order_to_dispatch_horas_suma'         => $count * 2.3,
        ];
    } elseif ($profile === 'estres') {
        $sol = $count + 3;
        $val = $count + 1;
        $deltas = [
            'p1_solicitudes_registradas'                  => $sol,
            'p2_solicitudes_evaluadas'                    => $sol,
            'p2_solicitudes_datos_validos'                => $val,
            'p3_base_validas'                             => $val,
            'p3_solicitudes_con_stock'                    => $count,
            'p4_solicitudes_elegibles'                    => $count,
            'p4_pedidos_creados'                          => $count,
            'checkout_iniciados'                          => $sol,
            'checkout_abandonados'                        => 3,
            'monto_facturado_quetzales'                   => round($montoTotal, 2),
            'pedidos_con_monto'                           => max(1, $count),
            'p5_liquidaciones_plazo_vencido'              => $count,
            'p5_liquidaciones_en_plazo'                   => max(0, $count - 1),
            'p6_pedidos_empacados'                        => $count,
            'p6_tiempo_preparacion_empaque_minutos_suma'  => $count * 41.5,
            'p7_despachos_plazo_vencido'                  => $count,
            'p7_despachos_en_plazo'                       => max(0, $count - 1),
            'despachos_lead_time_count'                   => $count,
            'tiempo_order_to_dispatch_horas_suma'         => $count * 4.6,
        ];
    } elseif ($profile === 'critico') {
        $sol = $count + 6;
        $val = $count + 2;
        $stk = max(1, $count - 2);
        $deltas = [
            'p1_solicitudes_registradas'                  => $sol,
            'p2_solicitudes_evaluadas'                    => $sol,
            'p2_solicitudes_datos_validos'                => $val,
            'p3_base_validas'                             => $val,
            'p3_solicitudes_con_stock'                    => $stk,
            'p4_solicitudes_elegibles'                    => $stk,
            'p4_pedidos_creados'                          => max(1, $stk - 1),
            'checkout_iniciados'                          => $sol,
            'checkout_abandonados'                        => 6,
            'monto_facturado_quetzales'                   => round($montoTotal, 2),
            'pedidos_con_monto'                           => max(1, $count),
            'p5_liquidaciones_plazo_vencido'              => $count,
            'p5_liquidaciones_en_plazo'                   => max(0, $count - 3),
            'p6_pedidos_empacados'                        => $count,
            'p6_tiempo_preparacion_empaque_minutos_suma'  => $count * 54.0,
            'p7_despachos_plazo_vencido'                  => $count,
            'p7_despachos_en_plazo'                       => max(0, $count - 3),
            'despachos_lead_time_count'                   => $count,
            'tiempo_order_to_dispatch_horas_suma'         => $count * 6.4,
        ];
    } else {
        $sol = $count + mt_rand(1, 2);
        $val = $sol - mt_rand(0, 1);
        $deltas = [
            'p1_solicitudes_registradas'                  => $sol,
            'p2_solicitudes_evaluadas'                    => $sol,
            'p2_solicitudes_datos_validos'                => $val,
            'p3_base_validas'                             => $val,
            'p3_solicitudes_con_stock'                    => $count,
            'p4_solicitudes_elegibles'                    => $count,
            'p4_pedidos_creados'                          => $count,
            'checkout_iniciados'                          => $sol,
            'checkout_abandonados'                        => mt_rand(0, 1),
            'monto_facturado_quetzales'                   => round($montoTotal, 2),
            'pedidos_con_monto'                           => $count,
            'p5_liquidaciones_plazo_vencido'              => $count,
            'p5_liquidaciones_en_plazo'                   => $count,
            'p6_pedidos_empacados'                        => $count,
            'p6_tiempo_preparacion_empaque_minutos_suma'  => $count * mt_rand(24, 34),
            'p7_despachos_plazo_vencido'                  => $count,
            'p7_despachos_en_plazo'                       => $count,
            'despachos_lead_time_count'                   => $count,
            'tiempo_order_to_dispatch_horas_suma'         => round($count * (mt_rand(25, 38) / 10), 2),
        ];
    }
    benchmark_exporter_post('/api/benchmark', ['deltas' => $deltas]);

    // Invalidar caché del monitor para lectura inmediata
    $cache = rtrim(sys_get_temp_dir(), '/\\') . DIRECTORY_SEPARATOR . 'techstore_monitor_cache.json';
    @unlink($cache);

    return [
        'ok'            => true,
        'perfil'        => $profile,
        'duracion_ms'   => round((microtime(true) - $t0) * 1000, 1),
        'lote'          => [
            'pedidos_creados'   => count($creados),
            'unidades_vendidas' => $unidadesVend,
            'monto_gtq'         => round($montoTotal, 2),
            'peticiones_http'   => $httpCount,
            'errores_4xx'       => $err4xx,
            'errores_5xx'       => $err5xx,
            'logins_fallidos'   => $loginFails,
            'ordenes'           => $creados,
        ],
        'live'          => benchmark_live_stats($pdo),
        'health'        => monitor_collect(true),
    ];
}
