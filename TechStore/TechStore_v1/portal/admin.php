<?php
/**
 * Tech Store — Panel de Administración General & Observabilidad Prometheus + Grafana
 * Gestiona catálogo de cómputo, CMS, usuarios, roles y métricas de telemetría en tiempo real.
 */
require_once __DIR__ . '/config/db.php';

$pdo = getPDO();

// 1. Métricas de Telemetría sincronizadas con Prometheus y Grafana
$totalProd    = 0;
$sinStock     = 0;
$stockBajo    = 0;
$totalStock   = 0;
$valorInv     = 0.0;
$totalPed     = 0;
$ventasTot    = 0.0;
$ticketMedio  = 0.0;
$tasaEntregas = 0.0;
$pedPorEstado = [];
$pedPorCanal  = [];
$pedPorPago   = [];
$rutasActivas = 0;
$flotaDisp    = 0;
$entregadosOk = 0;
$cancelados   = 0;

if ($pdo) {
    try {
        $totalProd    = (int)$pdo->query("SELECT COUNT(*) FROM `productos` WHERE `activo`=1")->fetchColumn();
        $sinStock     = (int)$pdo->query("SELECT COUNT(*) FROM `productos` WHERE `stock`=0 AND `activo`=1")->fetchColumn();
        $stockBajo    = (int)$pdo->query("SELECT COUNT(*) FROM `productos` WHERE `stock`>0 AND `stock`<=`stock_minimo` AND `activo`=1")->fetchColumn();
        $totalStock   = (int)$pdo->query("SELECT COALESCE(SUM(`stock`),0) FROM `productos` WHERE `activo`=1")->fetchColumn();
        $valorInv     = (float)$pdo->query("SELECT COALESCE(SUM(`stock` * `precio`),0) FROM `productos` WHERE `activo`=1")->fetchColumn();

        $pedRows = $pdo->query("SELECT `estado`, `canal`, `pago`, `totales_json` FROM `pedidos`")->fetchAll();
        $totalPed = count($pedRows);
        $ventasCont = 0;

        foreach ($pedRows as $pr) {
            $st = $pr['estado'] ?? 'Borrador';
            $pedPorEstado[$st] = ($pedPorEstado[$st] ?? 0) + 1;

            $cn = $pr['canal'] ?? 'Teléfono';
            $pedPorCanal[$cn] = ($pedPorCanal[$cn] ?? 0) + 1;

            $pg = $pr['pago'] ?? 'Contra entrega';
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
        $ticketMedio  = $ventasCont > 0 ? round($ventasTot / $ventasCont, 2) : 0.0;
        $tasaEntregas = ($totalPed - $cancelados) > 0 ? round(($entregadosOk / ($totalPed - $cancelados)) * 100, 1) : 0.0;

        $rutasActivas = (int)$pdo->query("SELECT COUNT(*) FROM `rutas` WHERE `estado` != 'Completada'")->fetchColumn();
        $flotaDisp    = (int)$pdo->query("SELECT COUNT(*) FROM `vehiculos` WHERE `estado` = 'Disponible'")->fetchColumn();
    } catch (Throwable $e) {}
}

$pageTitle  = 'Administración & Observabilidad';
$pageStyles = <<<'CSS'
  .proof-box {
    margin-top: 16px; padding: 14px 18px; border-radius: 10px;
    background: #eff6ff; border: 1px solid #bfdbfe; color: #1e40af; font-size: 13px; line-height: 1.55;
  }
  .proof-box b { color: #1e3a8a; }
  .kpi-table-box {
    margin-top: 20px; padding: 18px 20px; border-radius: 10px; background: #ffffff;
    border: 1px solid var(--border);
  }
  .kpi-table-box table { width: 100%; border-collapse: collapse; font-size: 13px; }
  .kpi-table-box th { text-align: left; padding: 10px 12px; background: #f8fafc; color: #475569; font-weight: 700; border-bottom: 2px solid #e2e8f0; font-size: 11.5px; text-transform: uppercase; letter-spacing: .5px; }
  .kpi-table-box td { padding: 9px 12px; border-bottom: 1px solid #f1f5f9; vertical-align: middle; }
  .badge-sem { display: inline-flex; align-items: center; gap: 5px; padding: 2px 8px; border-radius: 999px; font-weight: 700; font-size: 11.5px; }
  .badge-sem.verde { background: #f0fdf4; color: #166534; border: 1px solid #bbf7d0; }
  .badge-sem.amarillo { background: #fefce8; color: #854d0e; border: 1px solid #fef08a; }
  .badge-sem.rojo { background: #fef2f2; color: #991b1b; border: 1px solid #fecaca; }
  .telemetry-banner {
    background: #ffffff; border: 1px solid var(--border); border-radius: 12px;
    padding: 20px 24px; margin-bottom: 24px; box-shadow: var(--shadow-sm);
  }
  .telemetry-header {
    display: flex; align-items: center; justify-content: space-between; gap: 16px;
    flex-wrap: wrap; margin-bottom: 18px; padding-bottom: 14px; border-bottom: 1px solid var(--border);
  }
  .telemetry-title { display: flex; align-items: center; gap: 12px; }
  .telemetry-title h2 { margin: 0; font-size: 18px; font-weight: 700; color: #0f172a; }
  .telemetry-badges { display: flex; gap: 10px; flex-wrap: wrap; align-items: center; }
  .telemetry-actions { display: flex; gap: 10px; flex-wrap: wrap; }

  .kpis { display: grid; grid-template-columns: repeat(4, minmax(0, 1fr)); gap: 14px; margin-bottom: 20px; }
  .kpi {
    padding: 18px 20px; display: flex; flex-direction: column; gap: 4px;
    background: #ffffff; border: 1px solid var(--border); border-radius: 10px;
    box-shadow: var(--shadow-sm);
  }
  .kpi .lbl { font-size: 12px; color: var(--muted); font-weight: 600; text-transform: uppercase; letter-spacing: .5px; }
  .kpi .val { font-size: 26px; font-weight: 800; letter-spacing: -.6px; color: #0f172a; font-variant-numeric: tabular-nums; }
  .kpi .sub { font-size: 12.5px; color: var(--faint); }
  .kpi.highlight { border-left: 4px solid var(--primary); }
  .kpi.success { border-left: 4px solid var(--ok); }
  .kpi.warn { border-left: 4px solid var(--warn); }
  .kpi.purple { border-left: 4px solid var(--violet); }

  .chart-grid { display: grid; grid-template-columns: 1fr 1fr; gap: 16px; margin-bottom: 24px; }
  .chart-card {
    background: #ffffff; border: 1px solid var(--border); border-radius: 10px;
    padding: 18px 20px; box-shadow: var(--shadow-sm);
  }
  .chart-card h3 { margin: 0 0 14px; font-size: 15px; font-weight: 700; color: #0f172a; display: flex; justify-content: space-between; align-items: center; }
  .chart-card h3 span { font-size: 12px; font-weight: 500; color: var(--muted); }

  .bar-row { margin-bottom: 11px; }
  .bar-labels { display: flex; justify-content: space-between; font-size: 13px; margin-bottom: 4px; color: #334155; }
  .bar-labels b { color: #0f172a; }
  .bar-track { height: 9px; border-radius: 6px; background: #e2e8f0; overflow: hidden; }
  .bar-fill { height: 100%; border-radius: 6px; }

  .targets-table { width: 100%; border-collapse: collapse; font-size: 13px; margin-top: 10px; }
  .targets-table th { background: #f8fafc; color: var(--muted); font-weight: 600; text-align: left; padding: 8px 12px; border-bottom: 1px solid var(--border); }
  .targets-table td { padding: 9px 12px; border-bottom: 1px solid var(--border); color: #1e293b; }
  .targets-table tr:hover td { background: #f8fafc; }

  .sec-h { display: flex; align-items: center; justify-content: space-between; margin: 28px 0 14px; }
  .sec-h h2 { margin: 0; font-size: 14px; text-transform: uppercase; letter-spacing: 0.8px; color: var(--muted); font-weight: 700; }

  .subgrid { display: grid; grid-template-columns: repeat(auto-fill, minmax(280px, 1fr)); gap: 16px; margin-bottom: 28px; }
  .subcard {
    position: relative; display: flex; flex-direction: column; gap: 10px; padding: 20px;
    border-radius: 10px; text-decoration: none; overflow: hidden;
    background: #ffffff; border: 1px solid var(--border); box-shadow: var(--shadow-sm);
    transition: transform .15s, border-color .15s, box-shadow .15s;
  }
  .subcard:hover { transform: translateY(-3px); border-color: #cbd5e1; box-shadow: var(--shadow-md); }
  .subcard .top-r { display: flex; align-items: center; justify-content: space-between; gap: 10px; }
  .subcard .ic {
    width: 42px; height: 42px; border-radius: 8px; display: grid; place-items: center;
    background: var(--primary-light); border: 1px solid var(--primary-border);
  }
  .subcard .ic svg { width: 22px; height: 22px; stroke: var(--primary); fill: none; stroke-width: 2; stroke-linecap: round; stroke-linejoin: round; }
  .subcard h3 { margin: 2px 0 0; font-size: 16px; font-weight: 700; color: #0f172a; }
  .subcard p { margin: 0; color: var(--muted); font-size: 13.5px; line-height: 1.5; }
  .subcard .go { margin-top: auto; padding-top: 8px; display: flex; align-items: center; justify-content: space-between; font-size: 13px; font-weight: 600; color: var(--primary); }

  .cols { display: grid; grid-template-columns: 1.1fr 0.9fr; gap: 18px; margin-top: 10px; }
  .role-row { display: flex; align-items: center; justify-content: space-between; gap: 12px; padding: 10px 0; border-bottom: 1px solid #f1f5f9; }
  .role-row:last-child { border-bottom: 0; }
  .role-row b { display: block; font-size: 14px; color: #0f172a; }
  .role-row span { font-size: 12px; color: var(--muted); }
  .audit-item { display: flex; gap: 12px; padding: 10px 0; border-bottom: 1px solid #f1f5f9; font-size: 13px; }
  .audit-item:last-child { border-bottom: 0; }
  .audit-item .t { color: var(--faint); font-size: 11.5px; white-space: nowrap; }

  @media (max-width: 980px) {
    .kpis { grid-template-columns: repeat(2, 1fr); }
    .chart-grid { grid-template-columns: 1fr; }
    .cols { grid-template-columns: 1fr; }
  }

  /* ===== Semáforos de endpoints y servicios (estilo Portal Ejecutivo) ===== */
  .sem-panel { background:#ffffff; border:1px solid #e2e8f0; border-radius:18px; padding:26px 28px 24px; margin-bottom:24px; box-shadow:0 4px 20px rgba(15,23,42,.04); }
  .sem-head { display:flex; justify-content:space-between; align-items:flex-start; gap:18px; flex-wrap:wrap; }
  .sem-eyebrow { font-size:11.5px; font-weight:800; letter-spacing:1.4px; text-transform:uppercase; color:#0d9488; }
  .sem-head h2 { margin:4px 0 8px; font-size:25px; font-weight:800; color:#0f172a; letter-spacing:-.5px; }
  .sem-legend { display:flex; gap:18px; flex-wrap:wrap; font-size:13px; color:#64748b; align-items:center; }
  .sem-legend i { display:inline-block; width:9px; height:9px; border-radius:50%; margin-right:6px; vertical-align:middle; }
  .sem-legend .r i { background:#e5243b; } .sem-legend .a i { background:#ff9f1a; } .sem-legend .g i { background:#4f9d1c; }
  .sem-tools { display:flex; gap:10px; align-items:center; flex-wrap:wrap; }
  .sem-select { height:38px; padding:0 12px; border-radius:10px; border:1px solid #e2e8f0; background:#ffffff; color:#0f172a; font-size:13px; font-weight:600; font-family:inherit; cursor:pointer; box-shadow:0 1px 2px rgba(15,23,42,.04); }
  .sem-select:focus { outline:none; border-color:#0d9488; }
  .sem-btn { background:#0f1f3d; color:#fff; border:0; border-radius:10px; height:38px; padding:0 18px; font-weight:700; font-size:13px; cursor:pointer; font-family:inherit; display:inline-flex; align-items:center; gap:7px; transition:background .15s, transform .15s; }
  .sem-btn:hover { background:#1b3263; transform:translateY(-1px); }
  .sem-btn.sim-active { background:#b45309; }
  .sem-btn.ghost { background:#fff; color:#0f1f3d; border:1px solid #cbd5e1; text-decoration:none; }
  .sem-btn.ghost:hover { background:#f1f5f9; }
  .sem-stamp-bar { display:flex; justify-content:space-between; align-items:center; gap:12px; flex-wrap:wrap; margin-top:12px; padding-top:10px; border-top:1px solid #f1f5f9; font-size:12.5px; color:#64748b; }
  .sem-stamp { display:inline-flex; align-items:center; gap:7px; }
  .sem-stamp .pulse { width:8px; height:8px; border-radius:50%; background:#4f9d1c; box-shadow:0 0 0 0 rgba(79,157,28,.6); animation:semPulse 2s infinite; }
  .sem-sim-banner { display:none; align-items:center; justify-content:space-between; gap:12px; margin-top:14px; padding:10px 16px; border-radius:10px; background:#fffbeb; border:1px solid #fde68a; color:#92400e; font-size:13px; font-weight:600; }
  .sem-sim-banner.show { display:flex; }
  @keyframes semPulse { 70% { box-shadow:0 0 0 8px rgba(79,157,28,0); } 100% { box-shadow:0 0 0 0 rgba(79,157,28,0); } }

  .sem-summary { display:grid; grid-template-columns:repeat(4, minmax(0,1fr)); gap:14px; margin:18px 0 8px; }
  .sem-kpi { padding:18px 20px; border:1px solid #eef2f6; border-radius:16px; background:#ffffff; box-shadow:0 2px 10px rgba(15,23,42,.03); }
  .sem-kpi .l { font-size:13px; color:#64748b; font-weight:500; }
  .sem-kpi .v { font-size:32px; font-weight:800; color:#0f172a; letter-spacing:-.8px; line-height:1.15; margin:6px 0 6px; font-variant-numeric:tabular-nums; }
  .sem-kpi .s { font-size:12.5px; color:#64748b; }
  .sem-kpi.n0 .v { color:#0f172a; } .sem-kpi.n1 .v { color:#b45309; } .sem-kpi.n2 .v { color:#be123c; }
  .sem-global { display:inline-flex; align-items:center; gap:6px; padding:4px 12px; border-radius:999px; font-weight:700; font-size:12px; }

  .sem-group-h { display:flex; align-items:baseline; justify-content:space-between; gap:12px; margin:26px 0 12px; padding-bottom:8px; border-bottom:1px solid #eef2f7; flex-wrap:wrap; }
  .sem-group-h h3 { margin:0; font-size:15.5px; font-weight:800; color:#0f172a; }
  .sem-group-h span { font-size:12.5px; color:#64748b; }
  .sem-list { display:grid; grid-template-columns:1fr; gap:12px; }
  .sem-list.cols-2 { grid-template-columns:repeat(2, minmax(0, 1fr)); }
  .sem-card { display:flex; align-items:center; gap:18px; padding:14px 22px 14px 16px; border:1px solid #e6ebf2; border-radius:16px; background:#ffffff; transition:border-color .18s, background .18s, box-shadow .18s, transform .15s; }
  .sem-card:hover { border-color:#5eead4; background:linear-gradient(90deg, #f0fdfa 0%, #ffffff 55%); box-shadow:0 6px 18px rgba(15,23,42,.06); transform:translateY(-1px); }
  .sem-card.featured { border-color:#5eead4; background:linear-gradient(90deg, #f0fdfa 0%, #f7fffe 100%); }
  .sem-card.n1 { border-color:#fcd34d; background:linear-gradient(90deg, #fffbeb 0%, #ffffff 60%); }
  .sem-card.n2 { border-color:#fda4af; background:linear-gradient(90deg, #fff1f2 0%, #ffffff 60%); }
  .sem-light { flex:none; width:46px; padding:8px 0; border-radius:14px; background:#23262b; display:flex; flex-direction:column; align-items:center; gap:6px; border:2px solid #363a42; box-shadow:inset 0 2px 5px rgba(0,0,0,.55), 0 2px 6px rgba(15,23,42,.15); }
  .sem-light span { width:24px; height:24px; border-radius:50%; background:#3b3f47; box-shadow:inset 0 2px 4px rgba(0,0,0,.45); transition:background .25s, box-shadow .25s; }
  .sem-light span.r.on { background:#ef233c; box-shadow:0 0 14px 3px rgba(239,35,60,.65), inset 0 -2px 4px rgba(0,0,0,.2); animation:semBlink 1.1s infinite; }
  .sem-light span.a.on { background:#ff9f1c; box-shadow:0 0 14px 3px rgba(255,159,28,.6), inset 0 -2px 4px rgba(0,0,0,.2); }
  .sem-light span.g.on { background:#52b718; box-shadow:0 0 12px 2px rgba(82,183,24,.55), inset 0 -2px 4px rgba(0,0,0,.2); }
  @keyframes semBlink { 50% { opacity:.6; } }
  .sem-info { flex:1; min-width:0; }
  .sem-info b { display:block; font-size:15px; font-weight:800; color:#0f172a; letter-spacing:-.15px; }
  .sem-info small { display:block; margin-top:3px; font-size:12.5px; color:#64748b; line-height:1.45; }
  .sem-info small code { background:#f1f5f9; padding:1px 7px; border-radius:6px; font-size:11.5px; color:#1e293b; font-weight:600; }
  .sem-spark { display:block; margin-top:5px; }
  .sem-right { display:flex; align-items:center; gap:14px; flex:none; margin-left:auto; }
  .sem-right strong { font-size:15.5px; font-weight:800; color:#0f172a; white-space:nowrap; font-variant-numeric:tabular-nums; text-align:right; }
  .sem-pill { display:inline-flex; align-items:center; justify-content:center; padding:6px 14px; border-radius:999px; font-size:12px; font-weight:800; white-space:nowrap; min-width:126px; }
  .sem-pill.p0 { background:#e3f5dc; color:#2b6cb0; color:#276717; }
  .sem-pill.p1 { background:#fef0d6; color:#975a06; }
  .sem-pill.p2 { background:#fde2e6; color:#a61b2b; }
  .sem-global.p0 { background:#e3f5dc; color:#276717; } .sem-global.p1 { background:#fef0d6; color:#975a06; } .sem-global.p2 { background:#fde2e6; color:#a61b2b; }
  .sem-top { width:100%; border-collapse:collapse; font-size:13px; margin-top:10px; border:1px solid #eef2f7; border-radius:12px; overflow:hidden; }
  .sem-top th { text-align:left; font-size:11.5px; text-transform:uppercase; letter-spacing:.5px; color:#64748b; padding:9px 12px; background:#f8fafc; border-bottom:1px solid #e2e8f0; }
  .sem-top td { padding:9px 12px; border-bottom:1px solid #f1f5f9; }
  .sem-empty { padding:26px; text-align:center; color:#64748b; border:1px dashed #cbd5e1; border-radius:12px; }
  @media (max-width: 980px) { .sem-summary { grid-template-columns:repeat(2, 1fr); } .sem-list.cols-2 { grid-template-columns:1fr; } .sem-right { flex-direction:column; align-items:flex-end; gap:6px; } }

  /* ===== Panel de Test / Benchmark en Tiempo Real ===== */
  .bench-panel { background:linear-gradient(180deg, #ffffff 0%, #f8fafc 100%); border:1px solid #cbd5e1; border-left:5px solid #2563eb; border-radius:16px; padding:22px 26px; margin-bottom:22px; box-shadow:0 4px 16px rgba(15,23,42,.05); }
  .bench-top { display:flex; align-items:flex-start; justify-content:space-between; gap:18px; flex-wrap:wrap; }
  .bench-eyebrow { font-size:11px; font-weight:800; letter-spacing:1.3px; text-transform:uppercase; color:#2563eb; display:inline-flex; align-items:center; gap:7px; }
  .bench-top h2 { margin:4px 0 6px; font-size:21px; font-weight:800; color:#0f172a; letter-spacing:-.4px; }
  .bench-top p { margin:0; font-size:13px; color:#475569; max-width:660px; line-height:1.5; }
  .bench-controls { display:flex; gap:10px; align-items:center; flex-wrap:wrap; margin-top:16px; padding-top:14px; border-top:1px solid #e2e8f0; }
  .bench-run-btn { background:#2563eb; color:#ffffff; border:0; border-radius:10px; height:40px; padding:0 20px; font-weight:800; font-size:13.5px; cursor:pointer; font-family:inherit; display:inline-flex; align-items:center; gap:8px; box-shadow:0 4px 12px rgba(37,99,235,.25); transition:background .15s, transform .15s; }
  .bench-run-btn:hover:not(:disabled) { background:#1d4ed8; transform:translateY(-1px); }
  .bench-run-btn:disabled { opacity:.65; cursor:wait; }
  .bench-auto-btn { background:#0f1f3d; color:#ffffff; border:0; border-radius:10px; height:40px; padding:0 16px; font-weight:700; font-size:13px; cursor:pointer; font-family:inherit; display:inline-flex; align-items:center; gap:7px; transition:background .15s; }
  .bench-auto-btn.active { background:#15803d; animation:benchGlow 1.6s infinite; }
  @keyframes benchGlow { 50% { box-shadow:0 0 0 5px rgba(21,128,61,.25); } }
  .bench-reset-btn { background:#ffffff; color:#334155; border:1px solid #cbd5e1; border-radius:10px; height:40px; padding:0 14px; font-weight:700; font-size:13px; cursor:pointer; font-family:inherit; transition:background .15s; }
  .bench-reset-btn:hover:not(:disabled) { background:#fee2e2; color:#991b1b; border-color:#fca5a5; }
  .bench-feed { display:none; margin-top:16px; padding:16px 18px; border-radius:12px; background:#ffffff; border:1px solid #e2e8f0; }
  .bench-feed.show { display:block; }
  .bench-chips { display:flex; gap:10px; flex-wrap:wrap; margin-bottom:12px; align-items:center; }
  .bench-chip { padding:5px 12px; border-radius:999px; font-size:12px; font-weight:700; background:#eff6ff; color:#1e40af; border:1px solid #bfdbfe; }
  .bench-chip.ok { background:#f0fdf4; color:#166534; border-color:#bbf7d0; }
  .bench-chip.warn { background:#fffbeb; color:#92400e; border-color:#fde68a; }
  .bench-chip.err { background:#fef2f2; color:#991b1b; border-color:#fecaca; }
  .bench-orders-tbl { width:100%; border-collapse:collapse; font-size:12.5px; }
  .bench-orders-tbl th { text-align:left; padding:7px 10px; background:#f8fafc; color:#475569; font-size:11px; text-transform:uppercase; letter-spacing:.5px; border-bottom:1px solid #e2e8f0; }
  .bench-orders-tbl td { padding:7px 10px; border-bottom:1px solid #f1f5f9; color:#1e293b; }
  .kpi-flash { animation:kpiPop .65s ease; }
  @keyframes kpiPop { 0% { background:#eff6ff; } 100% { background:#ffffff; } }
CSS;
require_once __DIR__ . '/includes/header.php';
?>
  <main class="wrap">
    <div class="page-title">
      <div>
        <div class="eyebrow">Panel de Control General</div>
        <h1>Administración del Sistema · Tech Store</h1>
        <p>Control centralizado de catálogo de cómputo, CMS, usuarios, bitácora y telemetría en tiempo real con Prometheus & Grafana.</p>
      </div>
      <div class="actions" id="quick-actions"></div>
    </div>

    <!-- MOTOR DE TEST Y BENCHMARK EN TIEMPO REAL -->
    <section class="bench-panel" id="bench-panel">
      <div class="bench-top">
        <div>
          <div class="bench-eyebrow">⚡ Generador de carga y transacciones reales</div>
          <h2>Test y Benchmark en Vivo (Web + Semáforos + Prometheus + Grafana)</h2>
          <p>Genera clientes, pedidos aleatorios con descuento real de stock en MySQL, peticiones HTTP (2xx/4xx/5xx) y eventos de seguridad para comprobar en tiempo real cómo reaccionan los semáforos, Prometheus y los tableros de Grafana.</p>
        </div>
        <div style="display:flex;gap:8px;flex-wrap:wrap">
          <a class="sem-btn ghost" href="http://localhost:3000/d/portal-computo-mysql-g3" target="_blank" rel="noopener noreferrer">Grafana Tienda ↗</a>
          <a class="sem-btn ghost" href="http://localhost:3000/d/ecommerce-grupo3-k01-k07" target="_blank" rel="noopener noreferrer">Grafana K01–K10 ↗</a>
        </div>
      </div>
      <div class="bench-controls">
        <select class="sem-select" id="bench-profile" aria-label="Perfil de prueba o benchmark">
          <option value="aleatorio">🎲 Tráfico y Pedidos Aleatorios (Realista)</option>
          <option value="normal">🚀 Ráfaga Comercial Óptima (Todo en Verde)</option>
          <option value="estres">⚠️ Estrés Moderado / Latencia y 4xx (Dispara Ámbar)</option>
          <option value="critico">🔥 Sobrecarga Crítica / Quiebre Stock y 5xx (Dispara Rojo)</option>
        </select>
        <select class="sem-select" id="bench-count" aria-label="Cantidad de pedidos a insertar">
          <option value="5">5 pedidos + ~25 req HTTP</option>
          <option value="8" selected>8 pedidos + ~35 req HTTP</option>
          <option value="15">15 pedidos + ~65 req HTTP</option>
          <option value="25">25 pedidos + ~110 req HTTP</option>
        </select>
        <button class="bench-run-btn" type="button" id="bench-run">⚡ Ejecutar Test / Benchmark</button>
        <button class="bench-auto-btn" type="button" id="bench-auto" title="Inyecta ráfagas automáticas cada 6 segundos para ver las gráficas moverse en vivo">🔁 Auto-Test (cada 6 s)</button>
        <button class="bench-reset-btn" type="button" id="bench-reset" title="Restaura los 35 pedidos iniciales, el inventario base, los semáforos y la matriz K01-K10">♻️ Restaurar datos base</button>
        <span id="bench-status" style="font-size:12.5px;color:#475569;font-weight:600;margin-left:auto">Listo para ejecutar prueba en tiempo real</span>
      </div>
      <div class="bench-feed" id="bench-feed">
        <div class="bench-chips" id="bench-chips"></div>
        <div style="overflow-x:auto">
          <table class="bench-orders-tbl">
            <thead>
              <tr>
                <th>Pedido</th>
                <th>Cliente generado</th>
                <th>Equipos de cómputo</th>
                <th>Canal / Pago</th>
                <th>Estado</th>
                <th>Total (GTQ)</th>
              </tr>
            </thead>
            <tbody id="bench-orders-body"></tbody>
          </table>
        </div>
      </div>
    </section>

    <!-- SEMÁFOROS DE ENDPOINTS Y SERVICIOS (sondeo activo + tráfico real) -->
    <section class="sem-panel" id="sem-panel" aria-live="polite">
      <div class="sem-head">
        <div>
          <div class="sem-eyebrow">Indicadores críticos · Observabilidad de endpoints</div>
          <h2>Semáforo de negocio y endpoints</h2>
          <div class="sem-legend">
            <span class="r"><i></i>Rojo: fuera de umbral crítico</span>
            <span class="a"><i></i>Ámbar: requiere atención</span>
            <span class="g"><i></i>Verde: operación normal</span>
          </div>
        </div>
        <div class="sem-tools">
          <select class="sem-select" id="sem-filter" aria-label="Filtrar por capa o canal">
            <option value="all">Todos los canales</option>
            <option value="web">Tienda en línea</option>
            <option value="modulos">Módulos y login</option>
            <option value="datos">APIs REST y MySQL</option>
            <option value="obs">Observabilidad Docker</option>
            <option value="trafico">Tráfico y seguridad</option>
            <option value="alerts">⚠️ Solo alertas (Ámbar / Rojo)</option>
          </select>
          <select class="sem-select" id="sem-layout" aria-label="Diseño de tarjetas">
            <option value="1">Vista lista ejecutiva</option>
            <option value="2">Vista 2 columnas</option>
          </select>
          <button class="sem-btn" type="button" id="sem-sim" title="Alternar entre datos reales en vivo y simulación de incidentes para demostración">Simular datos</button>
          <button class="sem-btn ghost" type="button" id="sem-refresh">Actualizar</button>
          <a class="sem-btn ghost" href="http://localhost:3000/d/techstore-endpoints-semaforos" target="_blank" rel="noopener noreferrer">Grafana Semáforos ↗</a>
        </div>
      </div>
      <div class="sem-sim-banner" id="sem-sim-banner">
        <span id="sem-sim-text">Modo demostración activo.</span>
        <button class="sem-btn ghost" type="button" id="sem-sim-reset" style="height:30px;padding:0 12px;font-size:12px">Volver a monitoreo real</button>
      </div>
      <div class="sem-summary" id="sem-summary"></div>
      <div id="sem-groups"><div class="sem-empty">Consultando el estado en vivo de todos los endpoints…</div></div>
      <div class="sem-stamp-bar">
        <span class="sem-stamp"><span class="pulse"></span><span id="sem-stamp">Consultando endpoints…</span></span>
        <span>Fuente Prometheus: <code>http://localhost:8085/api.php?action=prometheus</code> · Alertas: <a href="http://localhost:9090/alerts" target="_blank" rel="noopener noreferrer" style="color:#0d9488;font-weight:700">localhost:9090/alerts ↗</a></span>
      </div>
    </section>

    <!-- SECCIÓN DE OBSERVABILIDAD & TELEMETRÍA PROMETHEUS + GRAFANA -->
    <section class="telemetry-banner">
      <div class="telemetry-header">
        <div class="telemetry-title">
          <span style="font-size:24px">📊</span>
          <div>
            <h2>Telemetría en Vivo (Prometheus + Grafana + MySQL)</h2>
            <span style="font-size:12.5px;color:var(--muted)">Datos extraídos en tiempo real del scraper y base de datos relacional InnoDB</span>
          </div>
        </div>
        <div class="telemetry-badges">
          <span class="badge" style="--c:#16a34a">● Scrape Activo (10s)</span>
          <span class="badge" style="--c:#2563eb">● Grafana Dashboard Vinculado</span>
          <span class="badge" style="--c:#0284c7">● MySQL 3307 Conectado</span>
        </div>
        <div class="telemetry-actions">
          <a class="btn primary sm" href="http://localhost:3000/d/portal-computo-mysql-g3" target="_blank" rel="noopener noreferrer" title="Abrir tablero interactivo de Tech Store en Grafana">
            <span>💻 Tablero Tech Store (3000) ↗</span>
          </a>
          <a class="btn sm" href="http://localhost:3000/d/ecommerce-grupo3-k01-k07" target="_blank" rel="noopener noreferrer" title="Abrir tablero de los 10 KPIs oficiales en Grafana">
            <span>🚦 Matriz K01–K10 (3000) ↗</span>
          </a>
          <a class="btn sm" href="http://localhost:9101" target="_blank" rel="noopener noreferrer" title="Simulador interactivo de escenarios de negocio">
            <span>🎛️ Simulador (9101) ↗</span>
          </a>
          <a class="btn sm" href="http://localhost:9090" target="_blank" rel="noopener noreferrer" title="Consultar métricas en servidor Prometheus">
            <span>Prometheus (9090) ↗</span>
          </a>
          <a class="btn sm" href="api.php?action=metrics" target="_blank" rel="noopener noreferrer" title="Inspeccionar endpoint en formato Prometheus text/plain">
            <span>Métricas RAW ↗</span>
          </a>
        </div>
      </div>

      <!-- Cuadro Explicativo: Evidencia de Conexión E-commerce -> Prometheus -> Grafana -->
      <div class="proof-box">
        <strong>🔍 ¿Cómo comprobar que Grafana está leyendo la tienda Tech Store en tiempo real?</strong><br>
        1. <b>Sincronización Automática:</b> El servidor Prometheus raspa el endpoint <code>http://portal-web:80/api.php?action=prometheus</code> cada 15 segundos en la red interna de Docker.<br>
        2. <b>Datos Idénticos:</b> El monto de <b id="proof-ventas">Q <?= number_format($ventasTot, 2) ?></b> en ventas y los <b id="proof-pedidos"><?= $totalPed ?> pedidos</b> mostrados abajo son leídos directamente por Grafana desde la métrica <code>pulso_ventas_quetzales_total</code>.<br>
        3. <b>Prueba en Vivo para la Exposición:</b> Abre <a href="tienda" target="_blank" style="text-decoration:underline;font-weight:700">Tech Store en otra pestaña</a>, agrega un producto al carrito y completa la orden. En 10-15 segundos verás el nuevo pedido reflejado automáticamente en Grafana sin reiniciar nada.<br>
        4. <b>Prueba de Caída:</b> Si pausas el contenedor <code>portal-db</code> en Docker Desktop, el panel de Grafana cambia inmediatamente a <span style="color:#b91c1c;font-weight:700">🔴 PORTAL DESCONECTADO (MySQL Down)</span>.
      </div>

      <!-- 4 KPIs Clave de Telemetría -->
      <div class="kpis" style="margin-top:16px" id="live-kpis-cards">
        <div class="kpi highlight" id="card-ventas">
          <span class="lbl">Ventas Totales (GTQ)</span>
          <span class="val" style="color:#2563eb" id="val-ventas">Q <?= number_format($ventasTot, 2) ?></span>
          <span class="sub" id="sub-ventas">Total acumulado en <?= $totalPed ?> pedidos</span>
        </div>
        <div class="kpi purple" id="card-ticket">
          <span class="lbl">Ticket Promedio</span>
          <span class="val" style="color:#7c3aed" id="val-ticket">Q <?= number_format($ticketMedio, 2) ?></span>
          <span class="sub">Valor medio por pedido procesado</span>
        </div>
        <div class="kpi success" id="card-otif">
          <span class="lbl">Efectividad Operativa (OTIF)</span>
          <span class="val" style="color:#16a34a" id="val-otif"><?= number_format($tasaEntregas, 1) ?>%</span>
          <span class="sub" id="sub-otif"><?= $entregadosOk ?> entregas exitosas / <?= $totalPed - $cancelados ?> activos</span>
        </div>
        <div class="kpi warn" id="card-inv">
          <span class="lbl">Inventario en Bodega</span>
          <span class="val" style="color:#d97706" id="val-inv">Q <?= number_format($valorInv, 2) ?></span>
          <span class="sub" id="sub-inv"><?= $totalStock ?> unidades físicas · <?= $sinStock ?> agotados</span>
        </div>
      </div>

      <!-- TABLA OFICIAL DE LOS 10 KPIS DEL PROYECTO (LÁMINA 12) -->
      <div class="kpi-table-box">
        <div style="display:flex;justify-content:space-between;align-items:center;margin-bottom:12px;flex-wrap:wrap;gap:8px">
          <div>
            <h3 style="margin:0;font-size:15px;color:#0f172a;font-weight:700">Matriz Oficial de Indicadores de Negocio (KPIs K01 a K10)</h3>
            <span style="font-size:12px;color:var(--muted)">Estructura formal según la presentación del proyecto para la exposición</span>
          </div>
          <a class="btn sm primary" href="http://localhost:3000/d/ecommerce-grupo3-k01-k07" target="_blank">Ver Gráficas en Grafana ↗</a>
        </div>
        <table>
          <thead>
            <tr>
              <th>ID</th>
              <th>Indicador</th>
              <th>Fórmula</th>
              <th>Meta</th>
              <th>Valor Demo</th>
              <th>Semáforo</th>
            </tr>
          </thead>
          <tbody id="kpi-matrix-body">
            <tr>
              <td><b>K01</b></td>
              <td>Volumen diario de solicitudes</td>
              <td>N° solicitudes registradas / día</td>
              <td>&ge; 100</td>
              <td><b>128</b></td>
              <td><span class="badge-sem verde">● VERDE</span></td>
            </tr>
            <tr>
              <td><b>K02</b></td>
              <td>Calidad de datos del cliente</td>
              <td>(Válidas / Evaluadas) × 100</td>
              <td>&ge; 98%</td>
              <td><b>96.88%</b></td>
              <td><span class="badge-sem amarillo">● AMARILLO</span></td>
            </tr>
            <tr>
              <td><b>K03</b></td>
              <td>Disponibilidad de stock</td>
              <td>(Con stock / Válidas) × 100</td>
              <td>&ge; 97%</td>
              <td><b>95.69%</b></td>
              <td><span class="badge-sem amarillo">● AMARILLO</span></td>
            </tr>
            <tr>
              <td><b>K04</b></td>
              <td>Efectividad de creación de pedidos</td>
              <td>(Pedidos creados / Elegibles) × 100</td>
              <td>&ge; 99%</td>
              <td><b>99.10%</b></td>
              <td><span class="badge-sem verde">● VERDE</span></td>
            </tr>
            <tr>
              <td><b>K05</b></td>
              <td>Tasa de abandono en checkout (<i>Nuevo</i>)</td>
              <td>(Abandonados / Iniciados) × 100</td>
              <td>&le; 20%</td>
              <td><b>6.25%</b></td>
              <td><span class="badge-sem verde">● VERDE</span></td>
            </tr>
            <tr>
              <td><b>K06</b></td>
              <td>Ticket promedio de compra (<i>Nuevo</i>)</td>
              <td>Monto facturado / Pedidos creados</td>
              <td>&ge; Q 250</td>
              <td><b>Q 1,874.12</b></td>
              <td><span class="badge-sem verde">● VERDE</span></td>
            </tr>
            <tr>
              <td><b>K07</b></td>
              <td>Liquidaciones a tiempo</td>
              <td>(En &le; 60 min / Vencidos) × 100</td>
              <td>&ge; 95%</td>
              <td><b>96.36%</b></td>
              <td><span class="badge-sem verde">● VERDE</span></td>
            </tr>
            <tr>
              <td><b>K08</b></td>
              <td>Tiempo medio de empaque</td>
              <td>&sum; minutos / Empacados</td>
              <td>&le; 30 min</td>
              <td><b>37.0 min</b></td>
              <td><span class="badge-sem amarillo">● AMARILLO</span></td>
            </tr>
            <tr>
              <td><b>K09</b></td>
              <td>Cumplimiento de despacho en plazo</td>
              <td>(Despachados &le; 8 h / Total) × 100</td>
              <td>&ge; 95%</td>
              <td><b>94.29%</b></td>
              <td><span class="badge-sem amarillo">● AMARILLO</span></td>
            </tr>
            <tr>
              <td><b>K10</b></td>
              <td>Lead Time Order-to-Dispatch (<i>Nuevo</i>)</td>
              <td>&sum; horas total / Despachados</td>
              <td>&le; 4 h</td>
              <td><b>3.23 h</b></td>
              <td><span class="badge-sem verde">● VERDE</span></td>
            </tr>
          </tbody>
        </table>
      </div>

      <!-- Gráficos de Telemetría de Pedidos e Inventario -->
      <div class="chart-grid">
        <!-- Ciclo del Pedido -->
        <div class="chart-card">
          <h3>
            <span>Ciclo del Pedido (Distribución por Fase)</span>
            <span id="ciclo-total-lbl"><?= $totalPed ?> pedidos totales</span>
          </h3>
          <div id="ciclo-pedido-bars">
          <?php
          $coloresEstado = [
              'Entregado'            => '#16a34a',
              'En ruta'              => '#2563eb',
              'Preparando en bodega' => '#f59e0b',
              'Aprobado'             => '#7c3aed',
              'Por Aprobar'          => '#0284c7',
              'Borrador'             => '#64748b',
              'Cancelado'            => '#ef4444',
          ];
          foreach ($pedPorEstado as $est => $cant):
              $pct = $totalPed > 0 ? round(($cant / $totalPed) * 100, 1) : 0;
              $col = $coloresEstado[$est] ?? '#64748b';
          ?>
          <div class="bar-row">
            <div class="bar-labels">
              <span><?= htmlspecialchars($est) ?></span>
              <b><?= $cant ?> pedido<?= $cant !== 1 ? 's' : '' ?> (<?= $pct ?>%)</b>
            </div>
            <div class="bar-track">
              <div class="bar-fill" style="width:<?= $pct ?>%;background:<?= $col ?>"></div>
            </div>
          </div>
          <?php endforeach; ?>
          </div>
        </div>

        <!-- Canales, Pagos e Infraestructura -->
        <div class="chart-card">
          <h3>
            <span>Canales de Venta & Métodos de Pago</span>
            <span>Prometheus Scrape Status (5s)</span>
          </h3>
          <div style="display:grid;grid-template-columns:1fr 1fr;gap:12px;margin-bottom:14px">
            <div style="background:#f8fafc;padding:10px 12px;border-radius:8px;border:1px solid #e2e8f0">
              <span style="font-size:11.5px;color:var(--muted);font-weight:600;text-transform:uppercase">Canales de Venta</span>
              <div id="canales-venta-list">
              <?php foreach ($pedPorCanal as $cn => $cant): ?>
              <div style="display:flex;justify-content:space-between;font-size:12.5px;margin-top:4px">
                <span><?= htmlspecialchars($cn) ?></span>
                <b><?= $cant ?></b>
              </div>
              <?php endforeach; ?>
              </div>
            </div>
            <div style="background:#f8fafc;padding:10px 12px;border-radius:8px;border:1px solid #e2e8f0">
              <span style="font-size:11.5px;color:var(--muted);font-weight:600;text-transform:uppercase">Formas de Pago</span>
              <div id="formas-pago-list">
              <?php foreach ($pedPorPago as $pg => $cant): ?>
              <div style="display:flex;justify-content:space-between;font-size:12.5px;margin-top:4px">
                <span><?= htmlspecialchars($pg) ?></span>
                <b><?= $cant ?></b>
              </div>
              <?php endforeach; ?>
              </div>
            </div>
          </div>

          <span style="font-size:12px;font-weight:700;color:var(--muted);text-transform:uppercase;letter-spacing:.5px">Servicios Monitoreados en Red Docker</span>
          <table class="targets-table">
            <thead>
              <tr><th>Componente</th><th>Instancia / Puerto</th><th>Estado</th></tr>
            </thead>
            <tbody>
              <tr>
                <td><b>portal-pulso-mysql</b></td>
                <td>portal-web:80 (Host: 8085)</td>
                <td><span class="badge" style="--c:#16a34a">● UP (100%)</span></td>
              </tr>
              <tr>
                <td><b>ecommerce-exporter</b></td>
                <td>ecommerce-exporter:9101</td>
                <td><span class="badge" style="--c:#16a34a">● UP (100%)</span></td>
              </tr>
              <tr>
                <td><b>grafana-server</b></td>
                <td>grafana:3000</td>
                <td><span class="badge" style="--c:#16a34a">● UP (100%)</span></td>
              </tr>
              <tr>
                <td><b>prometheus-server</b></td>
                <td>localhost:9090</td>
                <td><span class="badge" style="--c:#16a34a">● UP (100%)</span></td>
              </tr>
            </tbody>
          </table>
        </div>
      </div>
    </section>

    <!-- ACCESOS A SUBMÓDULOS DE ADMINISTRACIÓN -->
    <div class="sec-h"><h2>Módulos y herramientas administrativas</h2></div>
    <section class="subgrid" id="subgrid"></section>

    <!-- COLUMNAS DE USUARIOS Y AUDITORÍA -->
    <section class="cols">
      <div class="panel">
        <div class="panel-h"><h2>Distribución de usuarios por rol</h2><span class="sub" id="roles-sub"></span></div>
        <div class="panel-b" id="roles-box"></div>
      </div>
      <div class="panel">
        <div class="panel-h"><h2>Actividad reciente y auditoría</h2><a class="sub" href="adm-bitacora" style="text-decoration:none;color:var(--primary);font-weight:600">Ver bitácora completa →</a></div>
        <div class="panel-b" id="audit-box"></div>
      </div>
    </section>
  </main>

  <script>
    const s = requireModulo("admin");
    if (s) {
      pintarShell(s, [{ t: "Administración" }]);

      const users = Object.entries(getUsers()).map(([u, v]) => ({ username: u, ...v }));
      const roles = getRoles();
      const activos = users.filter((u) => u.active !== false).length;
      const totalPerms = TODOS_LOS_PERMISOS.length;
      const auditList = getAudit();

      const qa = document.getElementById("quick-actions");
      qa.innerHTML =
        `<button class="btn primary" type="button" onclick="document.getElementById('bench-run').click()"><svg viewBox="0 0 24 24"><polygon points="13 2 3 14 12 14 11 22 21 10 12 10 13 2"/></svg>Ejecutar Benchmark</button>` +
        `<a class="btn" href="adm-productos"><svg viewBox="0 0 24 24"><path d="M12 5v14"/><path d="M5 12h14"/></svg>Subir producto</a>` +
        `<a class="btn" href="adm-pagina">Personalizar página</a>` +
        (can("admin.usuarios.crear") ? `<a class="btn" href="adm-usuarios?nuevo=1">Nuevo usuario</a>` : "") +
        (can("admin.roles.ver") ? `<a class="btn" href="adm-roles">Configurar roles</a>` : "");

      const subs = submodulosVisibles("admin");
      document.getElementById("subgrid").innerHTML = subs.map((sm) =>
        `<a class="subcard" href="${esc(sm.href)}">` +
          `<div class="top-r"><div class="ic"><svg viewBox="0 0 24 24">${sm.icono}</svg></div><span class="badge" style="--c:#2563eb">${esc(sm.etiqueta)}</span></div>` +
          `<h3>${esc(sm.nombre)}</h3>` +
          `<p>${esc(sm.desc)}</p>` +
          `<div class="go"><span>Abrir submódulo</span><span>→</span></div>` +
        `</a>`
      ).join("");

      document.getElementById("roles-sub").textContent = `${Object.keys(roles).length} perfiles`;
      document.getElementById("roles-box").innerHTML = Object.entries(roles).map(([nombre, r]) => {
        const cnt = users.filter((u) => u.role === nombre).length;
        return `<div class="role-row">` +
          `<div><b>${esc(nombre)}</b><span>${esc((r.modulos || []).map((m) => MODULOS[m]?.nombre || m).join(" · ") || "Sin módulos")} · ${(r.permisos || []).length} permisos</span></div>` +
          `<span class="badge plain" style="--c:#2563eb">${cnt} usuario${cnt === 1 ? "" : "s"}</span>` +
        `</div>`;
      }).join("");

      const ult = auditList.slice(0, 6);
      document.getElementById("audit-box").innerHTML = ult.length
        ? ult.map((a) => `<div class="audit-item"><div style="flex:1"><b>${esc(a.action)}</b> · <span style="color:var(--muted)">${esc(a.user)}</span><div style="color:var(--muted);font-size:12.5px">${esc(a.detail)}</div></div><span class="t">${fmtFecha(a.ts)}</span></div>`).join("")
        : `<p style="color:var(--muted);margin:0">Aún no hay eventos registrados en esta sesión.</p>`;
    }
  </script>
  <script>
  /* Semáforos de endpoints: consulta api.php?action=health cada 10 s y soporta filtro + modo demostración */
  (function () {
    const REFRESCO_MS = 10000;
    const MAX_HIST = 24;
    const hist = {};
    let lastData = null;
    let simMode = 0; // 0 = real en vivo, 1 = escenario con ámbar, 2 = escenario con incidente rojo
    const $ = (id) => document.getElementById(id);
    const escH = (s) => String(s ?? '').replace(/[&<>"']/g, (c) => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c]));
    const COLOR = ['#52b718', '#ff9f1c', '#ef233c'];

    function luz(n) {
      return '<div class="sem-light" aria-hidden="true">' +
        '<span class="r' + (n === 2 ? ' on' : '') + '"></span>' +
        '<span class="a' + (n === 1 ? ' on' : '') + '"></span>' +
        '<span class="g' + (n === 0 ? ' on' : '') + '"></span></div>';
    }

    function spark(id, n) {
      const h = hist[id];
      if (!h || h.length < 2) return '';
      const w = 120, ht = 18, max = Math.max.apply(null, h.concat([1]));
      const pts = h.map((v, i) => (i * (w / (MAX_HIST - 1))).toFixed(1) + ',' + (ht - 2 - (v / max) * (ht - 4)).toFixed(1)).join(' ');
      return '<svg class="sem-spark" width="' + w + '" height="' + ht + '" viewBox="0 0 ' + w + ' ' + ht + '" aria-label="Tendencia de latencia">' +
        '<polyline fill="none" stroke="' + COLOR[n] + '" stroke-width="1.7" stroke-linejoin="round" points="' + pts + '"/></svg>';
    }

    function aplicarSimulacion(src) {
      if (!simMode || !src) return src;
      const d = JSON.parse(JSON.stringify(src));
      d.items.forEach((it) => {
        if (simMode === 1) {
          if (it.id === 'checkout') { it.nivel = 1; it.valor = '1,480 ms'; it.estado = 'Requiere atención'; it.detalle = 'HTTP 200 en 1480 ms · pico de demanda en cierre de compra'; }
          if (it.id === 'api_snapshot') { it.nivel = 1; it.valor = '940 ms'; it.estado = 'Respuesta lenta'; it.detalle = 'HTTP 200 en 940 ms · consulta pesada de catálogo'; }
          if (it.id === 'login_fallidos') { it.nivel = 1; it.valor = '7 intentos'; it.estado = 'Monitorear riesgo'; it.detalle = 'Patrón de fricción en credenciales (umbral ámbar ≥ 5)'; }
        } else if (simMode === 2) {
          if (it.id === 'checkout') { it.nivel = 2; it.valor = 'HTTP 503'; it.estado = 'Fuera de umbral'; it.detalle = 'Servicio temporalmente no disponible en cierre de orden'; }
          if (it.id === 'mysql') { it.nivel = 2; it.valor = '920 ms'; it.estado = 'Latencia crítica'; it.detalle = ' Saturación de pool InnoDB (límite crítico 800 ms)'; }
          if (it.id === 'api_snapshot') { it.nivel = 1; it.valor = '1,120 ms'; it.estado = 'Requiere atención'; it.detalle = 'HTTP 200 en 1120 ms · degradación por base de datos'; }
          if (it.id === 'login_fallidos') { it.nivel = 2; it.valor = '14 intentos'; it.estado = 'Posible ataque'; it.detalle = 'Supera el umbral crítico de 10 intentos fallidos en 15 min'; }
          if (it.id === 'trafico_5xx') { it.nivel = 2; it.valor = '6.8 %'; it.estado = 'Tasa crítica'; it.detalle = 'Supera el límite máximo permitido de 5 % de errores 5xx'; }
        }
      });
      const c = [0, 0, 0];
      let mx = 0;
      d.items.forEach((it) => { c[it.nivel]++; if (it.nivel > mx) mx = it.nivel; });
      d.resumen.verdes = c[0]; d.resumen.ambar = c[1]; d.resumen.rojos = c[2];
      d.global.nivel = mx;
      d.global.texto = ['Operación normal', 'Requiere atención', 'Incidente crítico'][mx];
      if (simMode === 1) d.trafico.login_fallidos_15m = 7;
      if (simMode === 2) d.trafico.login_fallidos_15m = 14;
      return d;
    }

    function tarjeta(it, idx) {
      const ruta = it.ruta ? '<code>' + escH(it.ruta) + '</code> · ' : '';
      const feat = (idx === 0 && it.nivel === 0) ? ' featured' : '';
      return '<article class="sem-card n' + it.nivel + feat + '" title="' + escH(it.umbral || '') + '">' + luz(it.nivel) +
        '<div class="sem-info"><b>' + escH(it.nombre) + '</b>' +
        '<small>Responsable: ' + escH(it.resp) + ' · ' + ruta + escH(it.detalle) + '</small>' +
        (it.latencia_ms !== null ? spark(it.id, it.nivel) : '') + '</div>' +
        '<div class="sem-right"><strong>' + escH(it.valor) + '</strong><span class="sem-pill p' + it.nivel + '">' + escH(it.estado) + '</span></div></article>';
    }

    function render(rawData) {
      const d = aplicarSimulacion(rawData);
      if (!d) return;
      const r = d.resumen, g = d.global, tf = d.trafico || {};
      const filtro = $('sem-filter').value;
      const colsCls = $('sem-layout').value === '2' ? ' cols-2' : '';

      if (!simMode) {
        (d.items || []).forEach((it) => {
          if (it.latencia_ms === null) return;
          (hist[it.id] = hist[it.id] || []).push(Number(it.latencia_ms));
          if (hist[it.id].length > MAX_HIST) hist[it.id].shift();
        });
      }

      const fallosLogin = Number(tf.login_fallidos_15m || 0);
      $('sem-summary').innerHTML =
        '<div class="sem-kpi n' + (r.rojos ? 2 : r.ambar ? 1 : 0) + '"><div class="l">Endpoints operativos</div><div class="v">' + r.verdes + ' / ' + r.total + '</div>' +
          '<span class="sem-global p' + g.nivel + '">● ' + escH(g.texto) + '</span></div>' +
        '<div class="sem-kpi ' + (r.ambar ? 'n1' : '') + '"><div class="l">En ámbar (atención)</div><div class="v">' + r.ambar + '</div><div class="s">Seguimiento preventivo de latencia o riesgo</div></div>' +
        '<div class="sem-kpi ' + (r.rojos ? 'n2' : '') + '"><div class="l">En rojo (críticos)</div><div class="v">' + r.rojos + '</div><div class="s">' + (r.rojos ? 'Requieren intervención inmediata' : 'Dentro del umbral operativo') + '</div></div>' +
        '<div class="sem-kpi ' + (fallosLogin >= 10 ? 'n2' : fallosLogin >= 5 ? 'n1' : '') + '"><div class="l">Credenciales incorrectas (15m)</div><div class="v">' + fallosLogin + '</div><div class="s">Latencia media de endpoints: <b>' + Math.round(r.latencia_prom_ms) + ' ms</b></div></div>';

      let html = '';
      (d.grupos || []).forEach((gr) => {
        if (filtro !== 'all' && filtro !== 'alerts' && gr.id !== filtro) return;
        let items = (d.items || []).filter((i) => i.grupo === gr.id);
        if (filtro === 'alerts') items = items.filter((i) => i.nivel > 0);
        if (!items.length) return;
        const okCnt = items.filter((i) => i.nivel === 0).length;
        html += '<div class="sem-group-h"><div><h3>' + escH(gr.titulo) + '</h3><span>' + escH(gr.subtitulo) + '</span></div><span><b>' + okCnt + '/' + items.length + '</b> en verde</span></div>' +
                '<div class="sem-list' + colsCls + '">' + items.map(tarjeta).join('') + '</div>';
        if (gr.id === 'trafico' && tf.top && tf.top.length && filtro !== 'alerts') {
          html += '<table class="sem-top"><thead><tr><th>Endpoint con mayor tráfico real (últimos 5 min)</th><th>Peticiones</th><th>Errores 5xx</th><th>Latencia media</th></tr></thead><tbody>' +
            tf.top.map((t) => '<tr><td><code>' + escH(t.endpoint) + '</code></td><td><b>' + t.solicitudes + '</b></td><td>' + t.errores_5xx + '</td><td>' + t.lat_prom_ms + ' ms</td></tr>').join('') +
            '</tbody></table>';
        }
      });
      $('sem-groups').innerHTML = html || '<div class="sem-empty">🎉 Ningún endpoint presenta alertas en ámbar o rojo en este momento.</div>';
      const hora = new Date(d.generado).toLocaleTimeString('es-GT');
      $('sem-stamp').textContent = (simMode ? 'Modo simulación de demo · ' : 'Monitoreo en vivo · ') + 'Actualizado ' + hora + ' · 21 sondas en ' + Math.round(d.duracion_ms) + ' ms (auto-refresco 10 s)';
    }

    function actualizarBannerSim() {
      const btn = $('sem-sim'), ban = $('sem-sim-banner'), txt = $('sem-sim-text');
      btn.classList.toggle('sim-active', simMode > 0);
      ban.classList.toggle('show', simMode > 0);
      if (simMode === 1) {
        btn.textContent = 'Simulando: Ámbar (1/2)';
        txt.textContent = '🟡 Simulación activa (Escenario Ámbar): se muestra degradación preventiva en /checkout, /api.php?action=snapshot e intentos de login. Tus métricas reales en Prometheus siguen intactas.';
      } else if (simMode === 2) {
        btn.textContent = 'Simulando: Rojo (2/2)';
        txt.textContent = '🔴 Simulación activa (Escenario Crítico Rojo): se muestra caída HTTP 503 en /checkout, saturación MySQL y alerta de seguridad.';
      } else {
        btn.textContent = 'Simular datos';
      }
      if (lastData) render(lastData);
    }

    let cargando = false;
    async function cargar(fresco) {
      if (cargando) return;
      cargando = true;
      try {
        const res = await fetch('api.php?action=health' + (fresco ? '&fresh=1' : ''), { cache: 'no-store' });
        if (!res.ok) throw new Error('HTTP ' + res.status);
        lastData = await res.json();
        render(lastData);
      } catch (e) {
        $('sem-stamp').textContent = 'Sin conexión con el monitor (' + e.message + ')';
        if (!$('sem-groups').querySelector('.sem-card')) {
          $('sem-groups').innerHTML = '<div class="sem-empty">No fue posible consultar los semáforos. Verifica que el contenedor portal-web esté activo.</div>';
        }
      } finally {
        cargando = false;
      }
    }

    $('sem-refresh').addEventListener('click', () => cargar(true));
    $('sem-filter').addEventListener('change', () => render(lastData));
    $('sem-layout').addEventListener('change', () => render(lastData));
    $('sem-sim').addEventListener('click', () => { simMode = (simMode + 1) % 3; actualizarBannerSim(); });
    $('sem-sim-reset').addEventListener('click', () => { simMode = 0; actualizarBannerSim(); });
    window.__updateSemaphores = function (healthObj) {
      if (healthObj && healthObj.resumen) {
        simMode = 0;
        $('sem-sim').classList.remove('sim-active');
        $('sem-sim').textContent = 'Simular datos';
        $('sem-sim-banner').classList.remove('show');
        lastData = healthObj;
        render(lastData);
      } else {
        cargar(true);
      }
    };
    cargar(true);
    setInterval(() => { if (!simMode) cargar(false); }, REFRESCO_MS);
  })();
  </script>
  <script>
  /* Motor de Test y Benchmark en Vivo: inyecta órdenes/tráfico real y refresca toda la vista + Prometheus/Grafana */
  (function () {
    const $ = (id) => document.getElementById(id);
    const escH = (s) => String(s ?? '').replace(/[&<>"']/g, (c) => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c]));
    const fmtQ = (n) => 'Q ' + Number(n || 0).toLocaleString('en-US', { minimumFractionDigits: 2, maximumFractionDigits: 2 });
    const COLORES_ESTADO = {
      'Entregado': '#16a34a', 'En ruta': '#2563eb', 'Preparando en bodega': '#f59e0b',
      'Aprobado': '#7c3aed', 'Por Aprobar': '#0284c7', 'Borrador': '#64748b', 'Cancelado': '#ef4444'
    };

    function badgeKpi(sem) {
      if (sem === 2) return '<span class="badge-sem verde">● VERDE</span>';
      if (sem === 1) return '<span class="badge-sem amarillo">● AMARILLO</span>';
      return '<span class="badge-sem rojo">● ROJO</span>';
    }

    function pintarLiveStats(lv, animar) {
      if (!lv || !lv.ok) return;
      $('val-ventas').textContent = fmtQ(lv.ventas_tot);
      $('sub-ventas').textContent = 'Total acumulado en ' + lv.total_ped + ' pedidos';
      $('proof-ventas').textContent = fmtQ(lv.ventas_tot);
      $('proof-pedidos').textContent = lv.total_ped + ' pedidos';
      $('val-ticket').textContent = fmtQ(lv.ticket_medio);
      $('val-otif').textContent = Number(lv.tasa_entregas || 0).toFixed(1) + '%';
      $('sub-otif').textContent = lv.entregados_ok + ' entregas exitosas / ' + lv.activos_ped + ' activos';
      $('val-inv').textContent = fmtQ(lv.valor_inv);
      $('sub-inv').textContent = lv.total_stock + ' unidades físicas · ' + lv.sin_stock + ' agotados';

      if (animar) {
        ['card-ventas', 'card-ticket', 'card-otif', 'card-inv'].forEach((cid) => {
          const el = $(cid);
          if (!el) return;
          el.classList.remove('kpi-flash');
          void el.offsetWidth;
          el.classList.add('kpi-flash');
        });
      }

      // Actualizar barras de Ciclo del Pedido
      $('ciclo-total-lbl').textContent = lv.total_ped + ' pedidos totales';
      const estados = Object.entries(lv.ped_por_estado || {});
      $('ciclo-pedido-bars').innerHTML = estados.map(([est, cant]) => {
        const pct = lv.total_ped > 0 ? ((cant / lv.total_ped) * 100).toFixed(1) : '0.0';
        const col = COLORES_ESTADO[est] || '#64748b';
        return '<div class="bar-row"><div class="bar-labels"><span>' + escH(est) + '</span><b>' + cant + ' pedido' + (cant !== 1 ? 's' : '') + ' (' + pct + '%)</b></div>' +
               '<div class="bar-track"><div class="bar-fill" style="width:' + pct + '%;background:' + col + '"></div></div></div>';
      }).join('');

      // Actualizar Canales y Pagos
      $('canales-venta-list').innerHTML = Object.entries(lv.ped_por_canal || {}).map(([cn, cant]) =>
        '<div style="display:flex;justify-content:space-between;font-size:12.5px;margin-top:4px"><span>' + escH(cn) + '</span><b>' + cant + '</b></div>'
      ).join('');
      $('formas-pago-list').innerHTML = Object.entries(lv.ped_por_pago || {}).map(([pg, cant]) =>
        '<div style="display:flex;justify-content:space-between;font-size:12.5px;margin-top:4px"><span>' + escH(pg) + '</span><b>' + cant + '</b></div>'
      ).join('');

      // Actualizar Matriz K01-K10 si el exporter respondió
      if (lv.kpis && $('kpi-matrix-body')) {
        const k = lv.kpis;
        const rows = [
          ['K01', 'Volumen diario de solicitudes', 'N° solicitudes registradas / día', '≥ 100', Math.round(k.k01), k.sem_k01],
          ['K02', 'Calidad de datos del cliente', '(Válidas / Evaluadas) × 100', '≥ 98%', Number(k.k02).toFixed(2) + '%', k.sem_k02],
          ['K03', 'Disponibilidad de stock', '(Con stock / Válidas) × 100', '≥ 97%', Number(k.k03).toFixed(2) + '%', k.sem_k03],
          ['K04', 'Efectividad de creación de pedidos', '(Pedidos creados / Elegibles) × 100', '≥ 99%', Number(k.k04).toFixed(2) + '%', k.sem_k04],
          ['K05', 'Tasa de abandono en checkout (<i>Nuevo</i>)', '(Abandonados / Iniciados) × 100', '≤ 20%', Number(k.k05).toFixed(2) + '%', k.sem_k05],
          ['K06', 'Ticket promedio de compra (<i>Nuevo</i>)', 'Monto facturado / Pedidos creados', '≥ Q 250', fmtQ(k.k06), k.sem_k06],
          ['K07', 'Liquidaciones a tiempo', '(En ≤ 60 min / Vencidos) × 100', '≥ 95%', Number(k.k07).toFixed(2) + '%', k.sem_k07],
          ['K08', 'Tiempo medio de empaque', '∑ minutos / Empacados', '≤ 30 min', Number(k.k08).toFixed(1) + ' min', k.sem_k08],
          ['K09', 'Cumplimiento de despacho en plazo', '(Despachados ≤ 8 h / Total) × 100', '≥ 95%', Number(k.k09).toFixed(2) + '%', k.sem_k09],
          ['K10', 'Lead Time Order-to-Dispatch (<i>Nuevo</i>)', '∑ horas total / Despachados', '≤ 4 h', Number(k.k10).toFixed(2) + ' h', k.sem_k10]
        ];
        $('kpi-matrix-body').innerHTML = rows.map((r) =>
          '<tr><td><b>' + r[0] + '</b></td><td>' + r[1] + '</td><td>' + r[2] + '</td><td>' + r[3] + '</td><td><b>' + escH(r[4]) + '</b></td><td>' + badgeKpi(r[5]) + '</td></tr>'
        ).join('');
      }

      // Actualizar Bitácora reciente desde MySQL
      if (Array.isArray(lv.bitacora) && lv.bitacora.length && $('audit-box')) {
        $('audit-box').innerHTML = lv.bitacora.map((a) =>
          '<div class="audit-item"><div style="flex:1"><b>' + escH(a.action) + '</b> · <span style="color:var(--muted)">' + escH(a.user) + '</span>' +
          '<div style="color:var(--muted);font-size:12.5px">' + escH(a.detail) + '</div></div><span class="t">' + escH(a.ts) + '</span></div>'
        ).join('');
      }
    }

    let ejecutando = false;
    let autoTimer = null;

    async function ejecutarBenchmark() {
      if (ejecutando) return;
      ejecutando = true;
      const btn = $('bench-run');
      const prevTxt = btn.textContent;
      btn.disabled = true;
      btn.textContent = '⏳ Inyectando pedidos y tráfico…';
      $('bench-status').textContent = 'Ejecutando prueba contra MySQL, Exporter y Semáforos…';

      try {
        const profile = $('bench-profile').value;
        const count = Number($('bench-count').value || 8);
        const res = await fetch('api.php?action=benchmark', {
          method: 'POST',
          headers: { 'Content-Type': 'application/json' },
          body: JSON.stringify({ action: 'benchmark', profile: profile, count: count })
        });
        const data = await res.json();
        if (!data || !data.ok) throw new Error((data && data.error) || 'Error en benchmark');

        const lt = data.lote;
        $('bench-feed').classList.add('show');
        $('bench-chips').innerHTML =
          '<span class="bench-chip ok">✓ +' + lt.pedidos_creados + ' pedidos reales en MySQL</span>' +
          '<span class="bench-chip">+' + fmtQ(lt.monto_gtq) + ' facturados</span>' +
          '<span class="bench-chip">+' + lt.unidades_vendidas + ' equipos descontados de stock</span>' +
          '<span class="bench-chip">+' + lt.peticiones_http + ' peticiones HTTP</span>' +
          (lt.errores_4xx ? '<span class="bench-chip warn">' + lt.errores_4xx + ' respuestas 4xx</span>' : '') +
          (lt.errores_5xx ? '<span class="bench-chip err">' + lt.errores_5xx + ' errores 5xx</span>' : '') +
          (lt.logins_fallidos ? '<span class="bench-chip warn">' + lt.logins_fallidos + ' logins fallidos</span>' : '') +
          '<span style="font-size:12px;color:#64748b;margin-left:auto">Completado en ' + data.duracion_ms + ' ms · Prometheus sincroniza en ≤ 5 s</span>';

        $('bench-orders-body').innerHTML = (lt.ordenes || []).slice(0, 8).map((o) =>
          '<tr><td><b>' + escH(o.id) + '</b></td><td>' + escH(o.cliente) + '</td><td>' + escH(o.producto) + '</td>' +
          '<td>' + escH(o.canal) + ' · ' + escH(o.pago) + '</td><td><b>' + escH(o.estado) + '</b></td><td><b>' + fmtQ(o.total_gtq) + '</b></td></tr>'
        ).join('');

        pintarLiveStats(data.live, true);
        if (typeof window.__updateSemaphores === 'function') {
          window.__updateSemaphores(data.health);
        }
        $('bench-status').textContent = 'Última ráfaga (' + profile.toUpperCase() + '): +' + lt.pedidos_creados + ' pedidos · ' + new Date().toLocaleTimeString('es-GT');
      } catch (err) {
        $('bench-status').textContent = 'Error al ejecutar benchmark: ' + err.message;
      } finally {
        btn.disabled = false;
        btn.textContent = prevTxt;
        ejecutando = false;
      }
    }

    async function restaurarBase() {
      if (ejecutando) return;
      if (autoTimer) toggleAuto();
      ejecutando = true;
      $('bench-reset').disabled = true;
      $('bench-status').textContent = 'Restaurando catálogo, 35 pedidos base, semáforos y KPIs K01–K10…';
      try {
        const res = await fetch('api.php?action=reset_demo', { method: 'POST' });
        const data = await res.json();
        if (data && data.ok) {
          $('bench-feed').classList.remove('show');
          pintarLiveStats(data.live, true);
          if (typeof window.__updateSemaphores === 'function') {
            window.__updateSemaphores(data.health);
          }
          $('bench-status').textContent = '✓ Estado base restaurado (MySQL + Semáforos + Grafana K01–K10)';
        }
      } catch (e) {
        $('bench-status').textContent = 'Error al restaurar: ' + e.message;
      } finally {
        $('bench-reset').disabled = false;
        ejecutando = false;
      }
    }

    function toggleAuto() {
      const btn = $('bench-auto');
      if (autoTimer) {
        clearInterval(autoTimer);
        autoTimer = null;
        btn.classList.remove('active');
        btn.textContent = '🔁 Auto-Test (cada 6 s)';
        $('bench-status').textContent = 'Auto-Test detenido';
      } else {
        btn.classList.add('active');
        btn.textContent = '⏹ Detener Auto-Test (Activo)';
        ejecutarBenchmark();
        autoTimer = setInterval(ejecutarBenchmark, 6000);
      }
    }

    $('bench-run').addEventListener('click', ejecutarBenchmark);
    $('bench-auto').addEventListener('click', toggleAuto);
    $('bench-reset').addEventListener('click', restaurarBase);

    // Sincronización periódica en segundo plano cada 8 s (por si entran compras desde /tienda)
    setInterval(async () => {
      if (ejecutando) return;
      try {
        const r = await fetch('api.php?action=admin_live', { cache: 'no-store' });
        if (r.ok) pintarLiveStats(await r.json(), false);
      } catch (e) {}
    }, 8000);
  })();
  </script>
<?php require_once __DIR__ . '/includes/footer.php'; ?>
