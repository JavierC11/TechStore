/* =========================================================
   DigyFenix | Pulso — Logística (PROTOTIPO)
   Flota, rutas, reglas de capacidad y acciones de despacho.
   Requiere data.js (almacenamiento y utilidades).

   Regla central: una ruta NO puede superar la capacidad del
   vehículo ni en peso (kg) ni en volumen (m³).
   ========================================================= */

const PLAZO_DESPACHO_H = 8;   // compromiso operativo del Avance 1 (K07): despachar dentro de 8 h de la creación

/* Pedidos que Logística puede asignar a una ruta.
   Cuando exista el módulo de Bodega, normalmente se limitará a "En empaque". */
const ESTADOS_ASIGNABLES = ["Pendiente de despacho", "En liquidación", "En empaque"];

/* Peso (kg) y volumen (m³) por unidad de cada producto */
const DIMENSIONES = {
  "ELE-001": [0.35, 0.002], "ELE-002": [0.25, 0.001], "ELE-003": [0.50, 0.0015], "ELE-004": [0.20, 0.001],
  "ELE-005": [1.10, 0.006], "ELE-006": [0.30, 0.002], "ELE-007": [1.20, 0.008],
  "HOG-001": [1.00, 0.010], "HOG-002": [3.20, 0.025], "HOG-003": [3.80, 0.030], "HOG-004": [4.50, 0.030],
  "HOG-005": [6.50, 0.120], "HOG-006": [1.50, 0.040],
  "OFI-001": [14.0, 0.350], "OFI-002": [18.0, 0.250], "OFI-003": [2.50, 0.004], "OFI-004": [32.0, 0.550], "OFI-005": [0.40, 0.002],
  "ACC-001": [0.90, 0.020], "ACC-002": [0.40, 0.008], "ACC-003": [0.15, 0.001], "ACC-004": [0.20, 0.002], "ACC-005": [0.15, 0.001],
};

const PILOTOS = ["Carlos Ramos", "Edwin Tzoc", "Jorge Alvarado", "Marvin Sicán", "Luis Cabrera"];
const TIPOS_VEHICULO = { "Moto": "#f4b63d", "Pickup": "#22b8cf", "Panel": "#8b7cf6", "Camión liviano": "#2fc986", "Camión mediano": "#f97316" };
const ESTADOS_VEHICULO = { "Disponible": "#2fc986", "En ruta": "#22b8cf", "Mantenimiento": "#ef5b66" };
const ESTADOS_RUTA = { "Planificada": "#f4b63d", "Despachada": "#2fc986", "Cancelada": "#ef5b66" };

/* Capacidades de DEMOSTRACIÓN (escaladas al catálogo de ejemplo). Se editan en la pantalla Flota. */
const VEHICULOS_SEED = [
  { id: "VEH-01", nombre: "Moto de reparto",      tipo: "Moto",           placa: "M-452CHT", capKg: 10,  capM3: 0.06, pilotoHabitual: "Edwin Tzoc",     estado: "Disponible" },
  { id: "VEH-02", nombre: "Pickup Toyota Hilux",  tipo: "Pickup",         placa: "P-318KDM", capKg: 60,  capM3: 0.6,  pilotoHabitual: "Carlos Ramos",   estado: "Disponible" },
  { id: "VEH-03", nombre: "Panel Hyundai H100",   tipo: "Panel",          placa: "C-773BLT", capKg: 110, capM3: 1.5,  pilotoHabitual: "Jorge Alvarado", estado: "Disponible" },
  { id: "VEH-04", nombre: "Camión Isuzu NKR",     tipo: "Camión liviano", placa: "C-912FQR", capKg: 250, capM3: 4,    pilotoHabitual: "Marvin Sicán",   estado: "En ruta" },
  { id: "VEH-05", nombre: "Camión Hino 300",      tipo: "Camión mediano", placa: "C-455HMN", capKg: 500, capM3: 8,    pilotoHabitual: "Luis Cabrera",   estado: "Mantenimiento" },
];

/* ---------- Utilidades ---------- */
const jclone = (o) => JSON.parse(JSON.stringify(o));
const r1 = (n) => Math.round(n * 10) / 10;
const r2l = (n) => Math.round(n * 100) / 100;
const r3 = (n) => Math.round(n * 1000) / 1000;
const fmtKg = (n) => Number(n || 0).toLocaleString("en-US", { minimumFractionDigits: 1, maximumFractionDigits: 1 }) + " kg";
const fmtM3 = (n) => Number(n || 0).toLocaleString("en-US", { minimumFractionDigits: 2, maximumFractionDigits: 2 }) + " m³";

function cargaPedido(p) {
  let kg = 0, m3 = 0;
  (p.items || []).forEach((i) => { const d = DIMENSIONES[i.sku] || [0, 0]; kg += d[0] * i.cantidad; m3 += d[1] * i.cantidad; });
  return { kg: r3(kg), m3: r3(m3) };
}

/* Plazo de despacho: 8 h desde la creación del pedido (indicador K07) */
/* El plazo corre desde que el pedido fue creado; en pedidos de la tienda web, desde que Contact Center lo aprobó */
function msRestantes(p) { return new Date(p.fechaAprobacion || p.fecha).getTime() + PLAZO_DESPACHO_H * 3600000 - Date.now(); }
function fmtDuracion(ms) {
  const m = Math.floor(Math.abs(ms) / 60000), d = Math.floor(m / 1440), h = Math.floor((m % 1440) / 60), mm = m % 60;
  return d ? `${d} d ${h} h` : h ? `${h} h ${p2(mm)} min` : `${mm} min`;
}
function etiquetaPlazo(p) {
  const ms = msRestantes(p);
  if (ms < 0) return { txt: "Vencido hace " + fmtDuracion(ms), color: "#ef5b66", nivel: "bad" };
  if (ms < 3 * 3600000) return { txt: "Vence en " + fmtDuracion(ms), color: "#f4b63d", nivel: "warn" };
  return { txt: "A tiempo · " + fmtDuracion(ms), color: "#2fc986", nivel: "ok" };
}

/* ---------- Almacenamiento ---------- */
function getVehiculos() {
  if (!DB.vehiculos) {
    DB.vehiculos = leerLS(KEYS.vehiculos);
    if (!DB.vehiculos) { DB.vehiculos = jclone(VEHICULOS_SEED); guardarLS(KEYS.vehiculos, DB.vehiculos); }
  }
  return DB.vehiculos;
}
function guardarVehiculos() { guardarLS(KEYS.vehiculos, getVehiculos()); }
function getVehiculo(id) { return getVehiculos().find((v) => v.id === id) || null; }
function saveVehiculo(v) {
  const lista = getVehiculos();
  if (!v.id) v.id = "VEH-" + String(lista.reduce((m, x) => Math.max(m, Number(x.id.slice(4)) || 0), 0) + 1).padStart(2, "0");
  const i = lista.findIndex((x) => x.id === v.id);
  if (i >= 0) lista[i] = v; else lista.push(v);
  guardarVehiculos();
  return v;
}

function getRutas() {
  if (!DB.rutas) {
    DB.rutas = leerLS(KEYS.rutas);
    if (!DB.rutas) { DB.rutas = []; sembrarRutas(); guardarLS(KEYS.rutas, DB.rutas); }
  }
  return DB.rutas;
}
function guardarRutas() { guardarLS(KEYS.rutas, getRutas()); }
function getRuta(id) { return getRutas().find((r) => r.id === id) || null; }
function rutaPlanificada(vehId) { return getRutas().find((r) => r.vehiculoId === vehId && r.estado === "Planificada") || null; }
function nextRutaId() {
  return "RUT-" + String(getRutas().reduce((m, r) => Math.max(m, Number(r.id.slice(4)) || 0), 0) + 1).padStart(4, "0");
}

function cargaRuta(ruta) {
  let kg = 0, m3 = 0;
  ruta.pedidos.forEach((id) => { const p = getPedido(id); if (p) { const c = cargaPedido(p); kg += c.kg; m3 += c.m3; } });
  return { kg: r3(kg), m3: r3(m3) };
}
function pedidosPorAsignar() {
  return getPedidos().filter((p) => ESTADOS_ASIGNABLES.includes(p.estado) && !p.rutaId);
}

/* ---------- Regla de capacidad ---------- */
function cabe(veh, ruta, pedido, extra) {
  const usado = ruta ? cargaRuta(ruta) : { kg: 0, m3: 0 };
  const base = extra || { kg: 0, m3: 0 };                       // carga ya simulada (asignación en lote)
  const c = cargaPedido(pedido);
  const libreKg = r3(veh.capKg - usado.kg - base.kg), libreM3 = r3(veh.capM3 - usado.m3 - base.m3);
  const okKg = c.kg <= libreKg + 1e-9, okM3 = c.m3 <= libreM3 + 1e-9;
  const partes = [];
  if (!okKg) partes.push(`peso (+${r1(c.kg - libreKg)} kg)`);
  if (!okM3) partes.push(`volumen (+${r2l(c.m3 - libreM3)} m³)`);
  return { ok: okKg && okM3, okKg, okM3, carga: c, usado, libreKg, libreM3, motivo: partes.length ? "Excede " + partes.join(" y ") : "" };
}

/* ---------- Acciones ---------- */
/* Estado de preparación en Bodega: Pendiente | En picking | Cargada */
function estadoCarga(r) { return (r && r.carga && r.carga.estado) || "Pendiente"; }
function asignarPedido(pedidoId, vehId, quien) {
  const p = getPedido(pedidoId), v = getVehiculo(vehId);
  if (!p) return { ok: false, error: "El pedido no existe." };
  if (!ESTADOS_ASIGNABLES.includes(p.estado)) return { ok: false, error: `${p.id} está en «${p.estado}» y no se puede asignar.` };
  if (p.rutaId) return { ok: false, error: `${p.id} ya está en la ruta ${p.rutaId}.` };
  if (!v) return { ok: false, error: "El vehículo no existe." };
  if (v.estado !== "Disponible") return { ok: false, error: `${v.nombre} no está disponible (${v.estado}).` };
  let ruta = rutaPlanificada(v.id);
  if (ruta && estadoCarga(ruta) !== "Pendiente") return { ok: false, error: `${v.nombre}: Bodega ya inició la preparación de la ruta ${ruta.id}; no se pueden agregar pedidos.` };
  const c = cabe(v, ruta, p);
  if (!c.ok) return { ok: false, error: `${p.id} no cabe en ${v.nombre}: ${c.motivo}.`, capacidad: c };
  if (!ruta) {
    ruta = { id: nextRutaId(), vehiculoId: v.id, piloto: v.pilotoHabitual || "", pedidos: [], estado: "Planificada",
      fecha: new Date().toISOString(), creadaPor: quien || "", despachadaEn: null };
    getRutas().push(ruta);
  }
  ruta.pedidos.push(p.id);
  p.rutaId = ruta.id; p.actualizado = new Date().toISOString();
  guardarRutas(); savePedido(p);
  return { ok: true, ruta };
}

function quitarPedido(rutaId, pedidoId) {
  const r = getRuta(rutaId), p = getPedido(pedidoId);
  if (!r || r.estado !== "Planificada") return { ok: false, error: "Solo se pueden quitar pedidos de una ruta planificada." };
  if (estadoCarga(r) !== "Pendiente") return { ok: false, error: "Bodega ya inició la preparación de esta ruta; no se pueden quitar pedidos." };
  r.pedidos = r.pedidos.filter((x) => x !== pedidoId);
  if (p) { delete p.rutaId; p.actualizado = new Date().toISOString(); savePedido(p); }
  if (!r.pedidos.length) DB.rutas = getRutas().filter((x) => x.id !== r.id);   // una ruta vacía no tiene sentido
  guardarRutas();
  return { ok: true };
}

function moverParada(rutaId, pedidoId, delta) {
  const r = getRuta(rutaId);
  if (!r || r.estado !== "Planificada" || estadoCarga(r) === "Cargada") return false;
  const i = r.pedidos.indexOf(pedidoId), j = i + delta;
  if (i < 0 || j < 0 || j >= r.pedidos.length) return false;
  [r.pedidos[i], r.pedidos[j]] = [r.pedidos[j], r.pedidos[i]];
  guardarRutas();
  return true;
}

function cambiarPiloto(rutaId, piloto) {
  const r = getRuta(rutaId);
  if (!r || r.estado !== "Planificada") return;
  r.piloto = piloto; guardarRutas();
}

function despacharRuta(rutaId, quien) {
  const r = getRuta(rutaId);
  if (!r) return { ok: false, error: "La ruta no existe." };
  if (r.estado !== "Planificada") return { ok: false, error: "Solo se puede despachar una ruta planificada." };
  if (!r.pedidos.length) return { ok: false, error: "La ruta no tiene pedidos." };
  if (!r.piloto) return { ok: false, error: "Asigna un piloto antes de despachar." };
  if (estadoCarga(r) !== "Cargada") return { ok: false, error: "Bodega aún no confirma la carga de esta ruta." };
  const v = getVehiculo(r.vehiculoId);
  if (!v || v.estado !== "Disponible") return { ok: false, error: "El vehículo ya no está disponible." };
  const ahora = new Date();
  r.estado = "Despachada"; r.despachadaEn = ahora.toISOString(); r.despachadaPor = quien || "";
  r.pedidos.forEach((id) => {
    const p = getPedido(id); if (!p) return;
    p.estado = "Enviado"; p.fechaEnvio = ahora.toISOString();
    p.enPlazo = ahora.getTime() <= new Date(p.fechaAprobacion || p.fecha).getTime() + PLAZO_DESPACHO_H * 3600000;
    p.actualizado = ahora.toISOString(); savePedido(p);
  });
  v.estado = "En ruta"; guardarVehiculos(); guardarRutas();
  return { ok: true, ruta: r };
}

function cancelarRuta(rutaId) {
  const r = getRuta(rutaId);
  if (!r || r.estado !== "Planificada") return { ok: false, error: "Solo se puede cancelar una ruta planificada." };
  r.pedidos.forEach((id) => { const p = getPedido(id); if (p) { delete p.rutaId; p.actualizado = new Date().toISOString(); savePedido(p); } });
  if (estadoCarga(r) === "Cargada") {   // la mercadería ya salió de estanterías: regresa al inventario
    lineasPicking(r).forEach((l) => moverStock(l.sku, l.cant, "Entrada", `Ruta ${r.id} cancelada`, "Sistema", r.id));
  }
  delete r.carga;
  r.pedidos = []; r.estado = "Cancelada"; r.canceladaEn = new Date().toISOString();
  guardarRutas();
  return { ok: true };
}

function marcarRegreso(vehId) {
  const v = getVehiculo(vehId);
  if (!v || v.estado !== "En ruta") return false;
  v.estado = "Disponible"; guardarVehiculos();
  return true;
}

/* ---------- Sugerencia automática ----------
   Ordena por urgencia (urgentes y plazo más corto primero) y coloca cada pedido en el
   vehículo donde cabe, prefiriendo rutas que ya van al mismo departamento y las más llenas. */
function ordenUrgencia(a, b) {
  return (b.prioridad === "Urgente") - (a.prioridad === "Urgente") || msRestantes(a) - msRestantes(b);
}
function sugerirAsignacion() {
  const vehs = getVehiculos().filter((v) => v.estado === "Disponible").map((v) => {
    const ruta = rutaPlanificada(v.id);
    const usado = ruta ? cargaRuta(ruta) : { kg: 0, m3: 0 };
    const deptos = new Set(ruta ? ruta.pedidos.map((id) => (getPedido(id) || { entrega: {} }).entrega.departamento) : []);
    return { v, kg: usado.kg, m3: usado.m3, deptos, nuevos: [] };
  });
  const sin = [];
  pedidosPorAsignar().sort(ordenUrgencia).forEach((p) => {
    const c = cargaPedido(p);
    const cand = vehs.filter((x) => c.kg <= x.v.capKg - x.kg + 1e-9 && c.m3 <= x.v.capM3 - x.m3 + 1e-9);
    if (!cand.length) { sin.push(p); return; }
    cand.sort((a, b) => {
      const sa = (a.deptos.has(p.entrega.departamento) ? 0 : 1), sb = (b.deptos.has(p.entrega.departamento) ? 0 : 1);
      if (sa !== sb) return sa - sb;
      const ua = (a.kg + a.m3) > 0 ? 0 : 1, ub = (b.kg + b.m3) > 0 ? 0 : 1;      // primero los que ya llevan carga
      if (ua !== ub) return ua - ub;
      return a.v.capKg - b.v.capKg;                                                // luego el más pequeño que alcance
    });
    const x = cand[0];
    x.kg += c.kg; x.m3 += c.m3; x.deptos.add(p.entrega.departamento); x.nuevos.push(p.id);
  });
  return { plan: vehs.filter((x) => x.nuevos.length), sin };
}

/* ---------- Datos de demostración de rutas ---------- */
function sembrarRutas() {
  const veh = getVehiculos();
  const peds = getPedidos();
  const enviados = peds.filter((p) => p.estado === "Enviado" && !p.rutaId).sort((a, b) => new Date(a.fecha) - new Date(b.fecha));
  const ciclo = ["VEH-03", "VEH-02", "VEH-04"];
  let n = 1, i = 0;
  const hist = [];
  while (i < enviados.length) {
    const v = veh.find((x) => x.id === ciclo[(n - 1) % ciclo.length]);
    const grupo = [];
    let kg = 0, m3 = 0;
    while (i < enviados.length && grupo.length < 4) {
      const c = cargaPedido(enviados[i]);
      if (kg + c.kg > v.capKg || m3 + c.m3 > v.capM3) break;
      if (grupo.length && new Date(enviados[i].fecha) - new Date(grupo[0].fecha) > 3 * 3600000) break;   // solo se agrupan pedidos creados con pocas horas de diferencia
      grupo.push(enviados[i]); kg += c.kg; m3 += c.m3; i++;
    }
    if (!grupo.length) { i++; continue; }                         // no cabe ni solo: queda sin ruta
    hist.push({ v, grupo });
    n++;
  }
  hist.forEach((h, k) => {
    const ultimo = h.grupo[h.grupo.length - 1];
    const sal = new Date(new Date(ultimo.fecha).getTime() + (1 + ((k * 53) % 100) / 100 * 4.5) * 3600000);   // sale entre 1 y 5.5 h después del último pedido
    const esUltima = k === hist.length - 1;
    const salida = esUltima ? new Date(Date.now() - 90 * 60000) : sal;
    const ruta = { id: "RUT-" + String(k + 1).padStart(4, "0"), vehiculoId: esUltima ? "VEH-04" : h.v.id,
      piloto: (esUltima ? veh.find((x) => x.id === "VEH-04") : h.v).pilotoHabitual, pedidos: h.grupo.map((p) => p.id),
      estado: "Despachada", fecha: new Date(salida.getTime() - 3600000).toISOString(), creadaPor: "Coordinador Logística",
      despachadaEn: salida.toISOString(), despachadaPor: "Coordinador Logística" };
    DB.rutas.push(ruta);
    h.grupo.forEach((p) => { p.rutaId = ruta.id; p.fechaEnvio = sal.toISOString(); p.enPlazo = sal.getTime() <= new Date(p.fecha).getTime() + PLAZO_DESPACHO_H * 3600000; });
  });
  // Una ruta planificada en la Pickup, con los pedidos pendientes más antiguos que quepan
  const pick = veh.find((x) => x.id === "VEH-02");
  const ruta = { id: "RUT-" + String(DB.rutas.length + 1).padStart(4, "0"), vehiculoId: pick.id, piloto: pick.pilotoHabitual, pedidos: [],
    estado: "Planificada", fecha: new Date().toISOString(), creadaPor: "Coordinador Logística", despachadaEn: null };
  let kg = 0, m3 = 0;
  peds.filter((p) => p.estado === "Pendiente de despacho" && !p.rutaId).sort((a, b) => new Date(a.fecha) - new Date(b.fecha)).forEach((p) => {
    if (ruta.pedidos.length >= 3) return;
    const c = cargaPedido(p);
    if (kg + c.kg <= pick.capKg && m3 + c.m3 <= pick.capM3) { ruta.pedidos.push(p.id); p.rutaId = ruta.id; kg += c.kg; m3 += c.m3; }
  });
  if (ruta.pedidos.length) DB.rutas.push(ruta);
  guardarLS(KEYS.pedidos, peds);
}

/* ---------- Medidor de capacidad (HTML) ---------- */
function gaugeHTML(etiqueta, usado, cap, unidad, dec) {
  const pct = cap > 0 ? (usado / cap) * 100 : 0;
  const nivel = pct >= 100 - 1e-9 ? "bad" : pct >= 80 ? "warn" : "ok";
  const f = (n) => Number(n).toLocaleString("en-US", { minimumFractionDigits: dec, maximumFractionDigits: dec });
  return `<div class="gauge" data-lv="${nivel}"><div class="g-h"><span>${etiqueta}</span><b>${f(usado)} / ${f(cap)} ${unidad} · ${Math.round(pct)} %</b></div>` +
    `<div class="g-bar"><i style="width:${Math.min(100, pct)}%"></i></div></div>`;
}
const ICONO_CAMION = '<svg viewBox="0 0 24 24"><path d="M1 6h13v10H1z"/><path d="M14 9h4l3 3v4h-7z"/><circle cx="6" cy="18" r="2"/><circle cx="17" cy="18" r="2"/></svg>';


/* ---------- Picking (Bodega) ---------- */
const PASILLOS = { "Electrónica": "A", "Hogar": "B", "Oficina": "C", "Accesorios": "D" };
const STOCK_MINIMO = 10;
function ubicacionSku(sku) {
  const p = PRODUCTOS.find((x) => x.sku === sku); if (!p) return "—";
  const idx = PRODUCTOS.filter((x) => x.categoria === p.categoria).indexOf(p);
  return `${PASILLOS[p.categoria] || "Z"}-${String(idx + 1).padStart(2, "0")}-${(idx % 3) + 1}`;
}
/* Líneas consolidadas de una ruta, ordenadas por ubicación (recorrido de la bodega) */
function lineasPicking(r) {
  const m = {};
  r.pedidos.forEach((pid) => {
    const p = getPedido(pid); if (!p) return;
    p.items.forEach((i) => {
      const l = m[i.sku] || (m[i.sku] = { sku: i.sku, nombre: i.nombre, ubic: ubicacionSku(i.sku), cant: 0, pedidos: [] });
      l.cant += i.cantidad; l.pedidos.push({ id: p.id, cant: i.cantidad });
    });
  });
  return Object.values(m).sort((a, b) => a.ubic.localeCompare(b.ubic));
}
function stockDe(sku) { const p = PRODUCTOS.find((x) => x.sku === sku); return p ? p.stock : 0; }
function pickingCompleto(r) { return !!r.carga && lineasPicking(r).every((l) => (r.carga.picks[l.sku] || 0) === l.cant); }
function cargaCompleta(r) { return !!r.carga && r.pedidos.every((id) => (r.carga.cargados || []).includes(id)); }
function iniciarPicking(rutaId, quien) {
  const r = getRuta(rutaId);
  if (!r || r.estado !== "Planificada" || !r.pedidos.length) return { ok: false, error: "La ruta no está lista para preparar." };
  if (estadoCarga(r) !== "Pendiente") return { ok: true };
  r.carga = { estado: "En picking", picks: {}, cargados: [], inicio: new Date().toISOString(), por: quien || "" };
  r.pedidos.forEach((id) => { const p = getPedido(id); if (p && p.estado !== "En empaque") { p.estado = "En empaque"; p.actualizado = new Date().toISOString(); savePedido(p); } });
  guardarRutas(); return { ok: true };
}
function setPick(rutaId, sku, n) {
  const r = getRuta(rutaId); if (!r || estadoCarga(r) !== "En picking") return false;
  const l = lineasPicking(r).find((x) => x.sku === sku); if (!l) return false;
  r.carga.picks[sku] = Math.max(0, Math.min(l.cant, Math.floor(Number(n) || 0)));
  guardarRutas(); return true;
}
function marcarTodoPick(rutaId) {
  const r = getRuta(rutaId); if (!r || estadoCarga(r) !== "En picking") return false;
  lineasPicking(r).forEach((l) => { r.carga.picks[l.sku] = l.cant; }); guardarRutas(); return true;
}
function toggleCargado(rutaId, pedidoId) {
  const r = getRuta(rutaId); if (!r || estadoCarga(r) !== "En picking" || !pickingCompleto(r)) return false;
  const c = r.carga.cargados, i = c.indexOf(pedidoId);
  if (i >= 0) c.splice(i, 1); else c.push(pedidoId);
  guardarRutas(); return true;
}
function confirmarCarga(rutaId, quien) {
  const r = getRuta(rutaId);
  if (!r || estadoCarga(r) !== "En picking") return { ok: false, error: "La ruta no está en picking." };
  if (!pickingCompleto(r)) return { ok: false, error: "Falta completar el picking." };
  if (!cargaCompleta(r)) return { ok: false, error: "Falta marcar todos los pedidos como cargados." };
  const lineas = lineasPicking(r);
  const falta = lineas.filter((l) => stockDe(l.sku) < l.cant);
  if (falta.length) return { ok: false, error: "Stock insuficiente: " + falta.map((l) => `${l.sku} (hay ${stockDe(l.sku)}, se necesitan ${l.cant})`).join(", ") + ". Registra una entrada en Inventario." };
  lineas.forEach((l) => moverStock(l.sku, -l.cant, "Salida", `Carga de la ruta ${r.id}`, quien, r.id));
  r.carga.estado = "Cargada"; r.carga.fin = new Date().toISOString(); r.carga.confirmadaPor = quien || "";
  guardarRutas(); return { ok: true };
}
