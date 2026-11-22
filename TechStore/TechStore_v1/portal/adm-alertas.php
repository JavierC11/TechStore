<?php
$pageTitle  = 'Administración · Alertas';
$pageStyles = <<<'CSS'
  .cards { display: grid; grid-template-columns: repeat(4, minmax(0, 1fr)); gap: 12px; margin-bottom: 20px; }
  .card-s { padding: 14px 16px; }
  .card-s b { display: block; font-size: 24px; letter-spacing: -.5px; }
  .card-s span { font-size: 12px; color: var(--muted); }
  .bar { display: flex; gap: 12px; flex-wrap: wrap; align-items: center; margin-bottom: 14px; }
  .bar .search { flex: 1 1 260px; }
  @media (max-width: 960px) { .cards { grid-template-columns: repeat(2, 1fr); } }
CSS;
require_once __DIR__ . '/includes/header.php';
?>
  <main class="wrap">
    <div class="page-title">
      <div>
        <div class="eyebrow">Observabilidad</div>
        <h1>Alertas recibidas (Webhook Alertmanager)</h1>
        <p>Alertmanager envía notificaciones vía HTTP POST a este webhook cada vez que una alerta cambia de estado (firing / resolved).</p>
      </div>
      <div class="actions">
        <a class="btn" href="admin"><svg viewBox="0 0 24 24"><path d="M19 12H5"/><path d="M11 18l-6-6 6-6"/></svg>Administración</a>
        <button class="btn primary" type="button" id="btn-refresh">Actualizar</button>
      </div>
    </div>

    <section class="cards" id="stats">
      <div class="panel card-s"><b id="st-total">0</b><span>Total recibidas</span></div>
      <div class="panel card-s"><b id="st-firing" style="color:#ef4444">0</b><span>En disparo (firing)</span></div>
      <div class="panel card-s"><b id="st-resolved" style="color:#22c55e">0</b><span>Resueltas (resolved)</span></div>
      <div class="panel card-s"><b id="st-ultima" style="font-size:16px;line-height:28px">—</b><span>Última alerta</span></div>
    </section>

    <section class="panel">
      <div class="panel-h"><h2>Historial de alertas recientes</h2><span class="sub" id="cnt"></span></div>
      <div class="panel-b">
        <div class="bar">
          <div class="search">
            <svg viewBox="0 0 24 24"><circle cx="11" cy="11" r="7"/><path d="M21 21l-4.3-4.3"/></svg>
            <input class="inp" id="q" type="search" placeholder="Filtrar por alerta, estado, severidad o resumen…">
          </div>
        </div>
        <div class="tbl-wrap">
          <table class="tbl">
            <thead><tr><th>Fecha</th><th>Alerta</th><th>Estado</th><th>Severidad</th><th>Tipo monitoreo</th><th>Resumen</th></tr></thead>
            <tbody id="tbody"></tbody>
          </table>
        </div>
      </div>
    </section>
  </main>

  <script>
    const s = requireModulo("admin");
    if (s && !can("admin.bitacora.ver")) location.replace("admin");

    let _alertas = [];

    async function cargarAlertas() {
      try {
        const res = await fetch("api.php?action=alertas_recientes");
        if (!res.ok) return;
        const data = await res.json();
        if (data && data.ok && Array.isArray(data.alertas)) {
          _alertas = data.alertas;
          render();
        }
      } catch (e) {
        console.error("Error al cargar alertas:", e);
      }
    }

    function render() {
      const total = _alertas.length;
      const firing = _alertas.filter(a => a.estado === "firing").length;
      const resolved = _alertas.filter(a => a.estado === "resolved").length;
      const ult = _alertas.length > 0 ? (_alertas[0].alertname || "—") : "—";

      document.getElementById("st-total").textContent = total;
      document.getElementById("st-firing").textContent = firing;
      document.getElementById("st-resolved").textContent = resolved;
      document.getElementById("st-ultima").textContent = ult;

      const q = (document.getElementById("q").value || "").toLowerCase().trim();
      const filtradas = _alertas.filter(a => {
        if (!q) return true;
        const txt = `${a.alertname || ""} ${a.estado || ""} ${a.severidad || ""} ${a.tipo_monitoreo || ""} ${a.resumen || ""}`.toLowerCase();
        return txt.includes(q);
      });

      document.getElementById("cnt").textContent = `${filtradas.length} alerta${filtradas.length === 1 ? "" : "s"}`;

      const tbody = document.getElementById("tbody");
      if (!filtradas.length) {
        tbody.innerHTML = `<tr><td colspan="6" style="text-align:center;color:var(--muted);padding:28px">Sin alertas registradas aún.</td></tr>`;
        return;
      }

      tbody.innerHTML = filtradas.map(a => {
        const esFiring = a.estado === "firing";
        const badgeColor = esFiring ? "#ef4444" : "#22c55e";
        const badgeBg = esFiring ? "rgba(239,68,68,0.12)" : "rgba(34,197,94,0.12)";
        const estadoBadge = `<span class="badge" style="color:${badgeColor};background:${badgeBg};border:1px solid ${badgeColor}">${esc(a.estado)}</span>`;
        const sevBadge = a.severidad ? `<span class="badge plain">${esc(a.severidad)}</span>` : '<span style="color:var(--muted)">—</span>';
        const tipoBadge = a.tipo_monitoreo ? `<span class="badge plain" style="--c:#22b8cf">${esc(a.tipo_monitoreo)}</span>` : '<span style="color:var(--muted)">—</span>';
        const fechaStr = a.ts || (a.inicio || "—");

        return `<tr>
          <td class="sub">${esc(fechaStr)}</td>
          <td><b>${esc(a.alertname || "")}</b></td>
          <td>${estadoBadge}</td>
          <td>${sevBadge}</td>
          <td>${tipoBadge}</td>
          <td>${esc(a.resumen || "")}</td>
        </tr>`;
      }).join("");
    }

    if (s) {
      pintarShell(s, [{ t: "Administración", href: "admin" }, { t: "Alertas recibidas" }]);
      cargarAlertas();
      document.getElementById("btn-refresh").addEventListener("click", cargarAlertas);
      document.getElementById("q").addEventListener("input", render);
      setInterval(cargarAlertas, 15000);
    }
  </script>
<?php require_once __DIR__ . '/includes/footer.php'; ?>
