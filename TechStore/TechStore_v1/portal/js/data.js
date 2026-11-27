/* =========================================================
   DigyFenix | Pulso — Datos, Catálogo, Clientes, Pedidos y Stock
   Sincronizado con MySQL (config/db.php + api.php).
   ========================================================= */

const _SNAP = window.__PULSO_DB__ || {};
const _CFG  = (_SNAP && _SNAP.config) ? _SNAP.config : {};

const IVA = (Number(_CFG.iva_porcentaje) > 0 ? Number(_CFG.iva_porcentaje) : 12) / 100;
const MONEDA = "Q";

const CANALES = ["Teléfono", "WhatsApp", "Tienda web", "Correo", "Mostrador"];
const PAGOS = ["Contra entrega", "Transferencia bancaria", "Tarjeta (enlace de pago)", "Crédito empresarial"];
const PRIORIDADES = ["Normal", "Alta", "Urgente"];
const FRANJAS = ["Mañana (8:00 – 12:00)", "Tarde (13:00 – 17:00)", "Día completo (8:00 – 17:00)"];

const ESTADOS = {
  "Por aprobar":           { color: "#a78bfa", orden: 0 },
  "Borrador":              { color: "#94a3b8", orden: 1 },
  "Pendiente de despacho": { color: "#f4b63d", orden: 2 },
  "En preparación":        { color: "#38bdf8", orden: 3 },
  "En ruta":               { color: "#fb923c", orden: 4 },
  "Entregado":             { color: "#2fc986", orden: 5 },
  "Cancelado":             { color: "#ef5b66", orden: 6 },
};
const ESTADOS_EDITABLES  = ["Borrador", "Pendiente de despacho"];
const ESTADOS_DESCUENTAN = ["Por aprobar", "Pendiente de despacho", "En preparación", "En ruta", "Entregado"];

const UBICACIONES = {
  "Guatemala":      ["Guatemala", "Mixco", "Villa Nueva", "Santa Catarina Pinula", "San Miguel Petapa", "Villa Canales", "Amatitlán", "Chinautla"],
  "Sacatepéquez":   ["Antigua Guatemala", "San Lucas Sacatepéquez", "Ciudad Vieja", "Jocotenango", "Sumpango"],
  "Escuintla":      ["Escuintla", "Santa Lucía Cotzumalguapa", "Palín", "Puerto San José"],
  "Quetzaltenango": ["Quetzaltenango", "Coatepeque", "Salcajá", "La Esperanza"],
  "Alta Verapaz":   ["Cobán", "San Pedro Carchá", "San Juan Chamelco"],
  "Chimaltenango":  ["Chimaltenango", "Tecpán Guatemala", "El Tejar", "Patzicía"],
  "Suchitepéquez":  ["Mazatenango", "Cuyotenango", "San Antonio Suchitepéquez"],
  "Izabal":         ["Puerto Barrios", "Morales", "Livingston"],
  "Petén":          ["Flores", "San Benito", "Melchor de Mencos"],
  "Jutiapa":        ["Jutiapa", "Asunción Mita", "El Progreso"],
};

const CATEGORIAS_DEFAULT = {
  "Hogar y cocina":   { color: "#f97316", icono: '<path d="M3 10.5L12 3l9 7.5"/><path d="M5 9v11h14V9"/><path d="M9 20v-6h6v6"/>' },
  "Electrónica":      { color: "#22b8cf", icono: '<rect x="3" y="4" width="18" height="12" rx="2"/><path d="M8 20h8"/><path d="M12 16v4"/>' },
  "Oficina":          { color: "#8b7cf6", icono: '<rect x="4" y="3" width="16" height="18" rx="2"/><path d="M8 7h8"/><path d="M8 11h8"/><path d="M8 15h5"/>' },
  "Herramientas":     { color: "#f4b63d", icono: '<path d="M14.7 6.3a4 4 0 0 0-5.4 5.4l-6 6a2 2 0 0 0 2.8 2.8l6-6a4 4 0 0 0 5.4-5.4l-2.6 2.6-2.8-2.8 2.6-2.6z"/>' },
  "Cuidado personal": { color: "#2fc986", icono: '<path d="M12 21s-7-4.5-7-10a4 4 0 0 1 7-2.6A4 4 0 0 1 19 11c0 5.5-7 10-7 10z"/>' },
};

const CATEGORIAS = (_SNAP.connected && _SNAP.categorias && Object.keys(_SNAP.categorias).length)
  ? { ...CATEGORIAS_DEFAULT, ..._SNAP.categorias }
  : CATEGORIAS_DEFAULT;

/* Precios base sin IVA (en Quetzales) */
const PRODUCTOS_DEFAULT = [
  { sku: "DF-101", nombre: "Cafetera programable 12 tazas",           categoria: "Hogar y cocina",   precio: 345.00, stock: 38, kg: 2.4, m3: 0.018 },
  { sku: "DF-102", nombre: "Licuadora vaso de vidrio 1.5 L",          categoria: "Hogar y cocina",   precio: 420.00, stock: 29, kg: 3.6, m3: 0.022 },
  { sku: "DF-103", nombre: "Freidora de aire digital 4.5 L",          categoria: "Hogar y cocina",   precio: 695.00, stock: 19, kg: 4.8, m3: 0.038 },
  { sku: "DF-104", nombre: "Batería de cocina antiadherente 10 pzas", categoria: "Hogar y cocina",   precio: 880.00, stock: 14, kg: 7.5, m3: 0.065 },
  { sku: "DF-105", nombre: "Hervidor eléctrico acero 1.7 L",          categoria: "Hogar y cocina",   precio: 215.00, stock: 44, kg: 1.2, m3: 0.012 },
  { sku: "DF-106", nombre: "Horno tostador compacto 18 L",            categoria: "Hogar y cocina",   precio: 540.00, stock: 7,  kg: 5.4, m3: 0.045 },
  { sku: "DF-107", nombre: "Juego de cuchillos en bloque 6 pzas",     categoria: "Hogar y cocina",   precio: 290.00, stock: 31, kg: 2.1, m3: 0.014 },

  { sku: "DF-201", nombre: "Audífonos inalámbricos con cancelación",  categoria: "Electrónica",      precio: 520.00, stock: 25, kg: 0.4, m3: 0.004 },
  { sku: "DF-202", nombre: "Bocina portátil impermeable BT",          categoria: "Electrónica",      precio: 385.00, stock: 33, kg: 0.9, m3: 0.006 },
  { sku: "DF-203", nombre: "Monitor LED 24\" Full HD IPS",            categoria: "Electrónica",      precio: 1290.00, stock: 12, kg: 4.9, m3: 0.048 },
  { sku: "DF-204", nombre: "Teclado y mouse inalámbricos",            categoria: "Electrónica",      precio: 265.00, stock: 40, kg: 0.9, m3: 0.008 },
  { sku: "DF-205", nombre: "Cámara web Full HD con micrófono",        categoria: "Electrónica",      precio: 340.00, stock: 22, kg: 0.3, m3: 0.003 },
  { sku: "DF-206", nombre: "Regleta supresora de picos 6 tomas",      categoria: "Electrónica",      precio: 145.00, stock: 62, kg: 0.6, m3: 0.005 },
  { sku: "DF-207", nombre: "Disco sólido externo 1 TB USB-C",         categoria: "Electrónica",      precio: 760.00, stock: 9,  kg: 0.2, m3: 0.002 },

  { sku: "DF-301", nombre: "Silla ergonómica respaldo de malla",      categoria: "Oficina",          precio: 1180.00, stock: 11, kg: 14.5, m3: 0.140 },
  { sku: "DF-302", nombre: "Lámpara de escritorio LED regulable",     categoria: "Oficina",          precio: 195.00, stock: 36, kg: 1.1, m3: 0.010 },
  { sku: "DF-303", nombre: "Destructora de papel 8 hojas",            categoria: "Oficina",          precio: 610.00, stock: 8,  kg: 4.6, m3: 0.036 },
  { sku: "DF-304", nombre: "Pizarra acrílica magnética 90×60 cm",     categoria: "Oficina",          precio: 310.00, stock: 18, kg: 3.2, m3: 0.028 },

  { sku: "DF-401", nombre: "Taladro percutor inalámbrico 20 V",       categoria: "Herramientas",     precio: 845.00, stock: 15, kg: 3.4, m3: 0.024 },
  { sku: "DF-402", nombre: "Caja de herramientas 108 piezas",         categoria: "Herramientas",     precio: 690.00, stock: 17, kg: 6.8, m3: 0.032 },
  { sku: "DF-403", nombre: "Linterna recargable de alto alcance",     categoria: "Herramientas",     precio: 175.00, stock: 0,  kg: 0.4, m3: 0.004 },

  { sku: "DF-501", nombre: "Secadora de cabello iónica 2000 W",       categoria: "Cuidado personal", precio: 330.00, stock: 27, kg: 0.9, m3: 0.009 },
  { sku: "DF-502", nombre: "Báscula digital de baño cristal templado", categoria: "Cuidado personal", precio: 185.00, stock: 5,  kg: 1.8, m3: 0.010 },
];

const PRODUCTOS = (_SNAP.connected && Array.isArray(_SNAP.productos) && _SNAP.productos.length)
  ? _SNAP.productos.map((p) => ({ ...p }))
  : PRODUCTOS_DEFAULT.map((p) => ({ ...p }));

// Asegurar que toda categoría referenciada por productos exista en CATEGORIAS
PRODUCTOS.forEach((p) => {
  if (!CATEGORIAS[p.categoria]) {
    CATEGORIAS[p.categoria] = { color: "#22b8cf", icono: '<rect x="3" y="4" width="18" height="12" rx="2"/><path d="M8 20h8"/><path d="M12 16v4"/>' };
  }
});

const CLIENTES_SEED = [
  {
    id: "CLI-0001", nombre: "Ana Lucía Morales Pérez", tipo: "Individual", nit: "4829103-7",
    telefono: "5512-8840", email: "ana.morales@gmail.com",
    entrega: { contacto: "Ana Lucía Morales Pérez", telefono: "5512-8840", departamento: "Guatemala", municipio: "Guatemala", zona: "10", direccion: "6a Avenida 12-45, Edificio Reforma Of. 402", referencia: "Frente a la parada del Transmetro, recepción en planta baja" },
    facturacion: { nombre: "Ana Lucía Morales Pérez", nit: "4829103-7", direccion: "6a Avenida 12-45, zona 10, Guatemala", email: "ana.morales@gmail.com" },
    creadoEn: "2026-02-14T15:20:00Z",
  },
  {
    id: "CLI-0002", nombre: "Comercializadora El Quetzal, S.A.", tipo: "Empresa", nit: "7745120-K",
    telefono: "2367-9100", email: "compras@elquetzal.com.gt",
    entrega: { contacto: "Ing. Roberto Castañeda (Bodega)", telefono: "5489-3301", departamento: "Guatemala", municipio: "Villa Nueva", zona: "2", direccion: "Km 17.5 Carretera al Pacífico, Complejo Industrial Sur, Bodega 8", referencia: "Garita azul, anunciarse con recepción de mercadería" },
    facturacion: { nombre: "Comercializadora El Quetzal, S.A.", nit: "7745120-K", direccion: "12 Calle 1-25, Géminis 10 Torre Norte Of. 1104, zona 10, Guatemala", email: "facturacion@elquetzal.com.gt" },
    creadoEn: "2026-01-22T10:05:00Z",
  },
  {
    id: "CLI-0003", nombre: "Juan Carlos Méndez Estrada", tipo: "Individual", nit: "3190482-5",
    telefono: "4218-7765", email: "jcmendez@outlook.com",
    entrega: { contacto: "Juan Carlos Méndez", telefono: "4218-7765", departamento: "Guatemala", municipio: "Mixco", zona: "4", direccion: "Condominio Bosques de San Nicolás, Casa 34", referencia: "Portón gris, llamar al llegar a garita" },
    facturacion: { nombre: "Juan Carlos Méndez Estrada", nit: "3190482-5", direccion: "Condominio Bosques de San Nicolás, Casa 34, zona 4, Mixco", email: "jcmendez@outlook.com" },
    creadoEn: "2026-03-03T17:40:00Z",
  },
  {
    id: "CLI-0004", nombre: "Ferretería y Suministros La Reforma, S.A.", tipo: "Empresa", nit: "9021845-3",
    telefono: "2251-4400", email: "pedidos@ferreteriareforma.gt",
    entrega: { contacto: "Héctor Samayoa", telefono: "5890-1122", departamento: "Guatemala", municipio: "Guatemala", zona: "9", direccion: "7a Avenida 14-19", referencia: "Portón metálico lateral sobre la 14 calle" },
    facturacion: { nombre: "Ferretería y Suministros La Reforma, S.A.", nit: "9021845-3", direccion: "7a Avenida 14-19, zona 9, Guatemala", email: "contabilidad@ferreteriareforma.gt" },
    creadoEn: "2026-01-11T09:00:00Z",
  },
  {
    id: "CLI-0005", nombre: "María Fernanda Cabrera Orantes", tipo: "Individual", nit: "6350219-1",
    telefono: "5701-9934", email: "mfcabrera@yahoo.com",
    entrega: { contacto: "María Fernanda Cabrera", telefono: "5701-9934", departamento: "Sacatepéquez", municipio: "Antigua Guatemala", zona: "", direccion: "4a Calle Oriente N.º 28", referencia: "Casa amarilla de esquina, portón de madera" },
    facturacion: { nombre: "María Fernanda Cabrera Orantes", nit: "6350219-1", direccion: "4a Calle Oriente N.º 28, Antigua Guatemala", email: "mfcabrera@yahoo.com" },
    creadoEn: "2026-03-19T14:15:00Z",
  },
  {
    id: "CLI-0006", nombre: "Café y Pastelería Los Altos", tipo: "Empresa", nit: "5510394-8",
    telefono: "7761-2280", email: "administracion@cafelosaltos.gt",
    entrega: { contacto: "Gabriela Quemé", telefono: "4602-8811", departamento: "Quetzaltenango", municipio: "Quetzaltenango", zona: "3", direccion: "14 Avenida 4-32", referencia: "A media cuadra del Parque Benito Juárez" },
    facturacion: { nombre: "Inversiones Gastronómicas de Occidente, S.A.", nit: "5510394-8", direccion: "14 Avenida 4-32, zona 3, Quetzaltenango", email: "facturas@cafelosaltos.gt" },
    creadoEn: "2026-02-01T11:30:00Z",
  },
  {
    id: "CLI-0007", nombre: "Luis Pedro Alvarado Girón", tipo: "Individual", nit: "CF",
    telefono: "3345-6090", email: "lpalvarado@gmail.com",
    entrega: { contacto: "Luis Pedro Alvarado", telefono: "3345-6090", departamento: "Guatemala", municipio: "Santa Catarina Pinula", zona: "1", direccion: "Residenciales Las Luces, Km 13.5 Carretera a El Salvador, Lote 19", referencia: "Garita principal, indicar visita a familia Alvarado" },
    facturacion: { nombre: "Consumidor Final", nit: "CF", direccion: "Ciudad", email: "lpalvarado@gmail.com" },
    creadoEn: "2026-04-01T16:00:00Z",
  },
  {
    id: "CLI-0008", nombre: "Clínica Dental Sonrisa Clara", tipo: "Empresa", nit: "8412760-9",
    telefono: "2334-5520", email: "recepcion@sonrisaclara.gt",
    entrega: { contacto: "Dra. Claudia Santizo", telefono: "5219-4408", departamento: "Guatemala", municipio: "Guatemala", zona: "14", direccion: "5a Avenida 15-45, Centro Empresarial Torre II, Clínica 605", referencia: "Subir por elevadores pares al sexto nivel" },
    facturacion: { nombre: "Servicios Odontológicos Santizo, S.A.", nit: "8412760-9", direccion: "5a Avenida 15-45, zona 14, Guatemala", email: "contabilidad@sonrisaclara.gt" },
    creadoEn: "2026-02-18T13:10:00Z",
  },
  {
    id: "CLI-0009", nombre: "Estuardo Javier Pineda Choc", tipo: "Individual", nit: "2984710-4",
    telefono: "4812-3095", email: "epineda@gmail.com",
    entrega: { contacto: "Estuardo Pineda", telefono: "4812-3095", departamento: "Escuintla", municipio: "Escuintla", zona: "1", direccion: "4a Avenida 6-18, Colonia El Recreo", referencia: "Casa de dos niveles color crema, frente a tienda La Bendición" },
    facturacion: { nombre: "Estuardo Javier Pineda Choc", nit: "2984710-4", direccion: "4a Avenida 6-18, zona 1, Escuintla", email: "epineda@gmail.com" },
    creadoEn: "2026-03-25T18:05:00Z",
  },
  {
    id: "CLI-0010", nombre: "Hotel Posada del Bosquecito, S.A.", tipo: "Empresa", nit: "6198430-2",
    telefono: "7951-0840", email: "compras@posadadelbosquecito.com",
    entrega: { contacto: "Erwin Caal (Mantenimiento)", telefono: "5540-7712", departamento: "Alta Verapaz", municipio: "Cobán", zona: "2", direccion: "3a Calle 5-90", referencia: "Portón de servicio al costado del parqueo" },
    facturacion: { nombre: "Hotel Posada del Bosquecito, S.A.", nit: "6198430-2", direccion: "3a Calle 5-90, zona 2, Cobán, Alta Verapaz", email: "facturas@posadadelbosquecito.com" },
    creadoEn: "2026-03-08T09:45:00Z",
  },
  {
    id: "CLI-0011", nombre: "Paola Beatriz Barrios Rodas", tipo: "Individual", nit: "5478123-6",
    telefono: "3091-2240", email: "paola.barrios@gmail.com",
    entrega: { contacto: "Paola Barrios", telefono: "3091-2240", departamento: "Guatemala", municipio: "Guatemala", zona: "15", direccion: "20 Calle 2-40, Vista Hermosa II, Apartamento 5B", referencia: "Edificio Terracota, dejar con conserje si no responde" },
    facturacion: { nombre: "Paola Beatriz Barrios Rodas", nit: "5478123-6", direccion: "20 Calle 2-40, zona 15, Guatemala", email: "paola.barrios@gmail.com" },
    creadoEn: "2026-04-04T12:30:00Z",
  },
  {
    id: "CLI-0012", nombre: "Despacho Contable Orozco & Asociados", tipo: "Empresa", nit: "4401928-1",
    telefono: "2230-1188", email: "info@orozcoasociados.gt",
    entrega: { contacto: "Licda. Miriam Orozco", telefono: "5110-6674", departamento: "Guatemala", municipio: "Guatemala", zona: "4", direccion: "Ruta 2, 4-63, Edificio Cuatro Grados, Oficina 304", referencia: "Frente a plazuela, timbre 304" },
    facturacion: { nombre: "Orozco & Asociados Contadores Públicos, S.A.", nit: "4401928-1", direccion: "Ruta 2, 4-63, zona 4, Guatemala", email: "administracion@orozcoasociados.gt" },
    creadoEn: "2026-02-27T16:50:00Z",
  },
  {
    id: "CLI-0013", nombre: "Carlos Humberto Xiloj Tzul", tipo: "Individual", nit: "7123904-8",
    telefono: "4509-8821", email: "cxiloj@gmail.com",
    entrega: { contacto: "Carlos Xiloj", telefono: "4509-8821", departamento: "Chimaltenango", municipio: "Chimaltenango", zona: "2", direccion: "2a Calle 7-55", referencia: "A una cuadra de los Bomberos Voluntarios" },
    facturacion: { nombre: "Carlos Humberto Xiloj Tzul", nit: "7123904-8", direccion: "2a Calle 7-55, zona 2, Chimaltenango", email: "cxiloj@gmail.com" },
    creadoEn: "2026-03-30T15:00:00Z",
  },
  {
    id: "CLI-0014", nombre: "Colegio Bilingüe Monte Verde", tipo: "Empresa", nit: "3891045-K",
    telefono: "6634-9000", email: "compras@colegiomonteverde.edu.gt",
    entrega: { contacto: "Prof. Byron Velásquez", telefono: "5923-7014", departamento: "Guatemala", municipio: "San Miguel Petapa", zona: "7", direccion: "Avenida Principal 10-00, Prados de Villa Hermosa", referencia: "Entrada por portón 2 de proveeduría, horario de 7:30 a 14:30" },
    facturacion: { nombre: "Centro Educativo Monte Verde, S.A.", nit: "3891045-K", direccion: "Avenida Principal 10-00, zona 7, San Miguel Petapa", email: "tesoreria@colegiomonteverde.edu.gt" },
    creadoEn: "2026-01-29T08:20:00Z",
  },
];

/* ---------- Utilidades de formato y cálculo ---------- */
const round2 = (n) => Math.round((Number(n) + Number.EPSILON) * 100) / 100;
const conIva = (n) => round2(Number(n) * (1 + IVA));

function fmtQ(n) {
  const v = round2(Number(n) || 0);
  return MONEDA + " " + v.toLocaleString("es-GT", { minimumFractionDigits: 2, maximumFractionDigits: 2 });
}
function fmtFecha(iso) {
  if (!iso) return "—";
  const d = new Date(iso);
  return d.toLocaleDateString("es-GT", { day: "2-digit", month: "short", year: "numeric" }) +
    " · " + d.toLocaleTimeString("es-GT", { hour: "2-digit", minute: "2-digit" });
}
function fmtFechaCorta(iso) {
  if (!iso) return "—";
  return new Date(iso).toLocaleDateString("es-GT", { day: "2-digit", month: "short", year: "numeric" });
}
function fechaInput(d) {
  const x = d ? new Date(d) : new Date();
  const y = x.getFullYear();
  const m = String(x.getMonth() + 1).padStart(2, "0");
  const day = String(x.getDate()).padStart(2, "0");
  return `${y}-${m}-${day}`;
}
function esc(s) {
  return String(s ?? "").replace(/[&<>"']/g, (c) => ({ "&": "&amp;", "<": "&lt;", ">": "&gt;", '"': "&quot;", "'": "&#39;" }[c]));
}
function norm(s) {
  return String(s ?? "").toLowerCase().normalize("NFD").replace(/[\u0300-\u036f]/g, "");
}
function iniciales(nombre) {
  return String(nombre || "").trim().split(/\s+/).slice(0, 2).map((p) => p[0] || "").join("").toUpperCase() || "CL";
}
function soloDigitos(s) { return String(s || "").replace(/\D/g, ""); }
function fmtTel(s) {
  const d = soloDigitos(s).slice(0, 8);
  return d.length > 4 ? d.slice(0, 4) + "-" + d.slice(4) : d;
}

function totalLinea(it) {
  const cant = Math.max(0, Number(it.cantidad) || 0);
  const desc = Math.min(100, Math.max(0, Number(it.descuento) || 0));
  const bruto = round2(it.precio * cant);
  const rebaja = round2(bruto * (desc / 100));
  const sinIva = round2(bruto - rebaja);
  return { bruto, rebaja, sinIva, conIva: conIva(sinIva) };
}
function calcTotales(items, envio) {
  let subtotal = 0, descuento = 0, unidades = 0;
  for (const it of items) {
    const t = totalLinea(it);
    subtotal = round2(subtotal + t.bruto);
    descuento = round2(descuento + t.rebaja);
    unidades += Math.max(0, Number(it.cantidad) || 0);
  }
  const env = round2(Math.max(0, Number(envio) || 0));
  const base = round2(subtotal - descuento + env);
  const iva = round2(base * IVA);
  const total = round2(base + iva);
  return { lineas: items.length, unidades, subtotal, descuento, envio: env, base, iva, total };
}

/* ---------- Almacenamiento y semillas ---------- */
const LS_PEDIDOS   = "df_pedidos_v1";
const LS_CLIENTES  = "df_clientes_v1";
const LS_SEQ       = "df_seq_v1";
const LS_VEHICULOS = "df_vehiculos_v1";
const LS_RUTAS     = "df_rutas_v1";
const LS_STOCK     = "df_stock_v1";
const LS_MOVS      = "df_movs_v1";

function leerLS(k) { try { const r = localStorage.getItem(k); return r ? JSON.parse(r) : null; } catch { return null; } }
function guardarLS(k, v, skipSync) {
  try { localStorage.setItem(k, JSON.stringify(v)); } catch {}
  if (!skipSync && typeof window.pulsoSync === "function") {
    window.pulsoSync(k, v);
  }
}

// Hidratar caches locales desde MySQL cuando hay conexión activa
if (_SNAP && _SNAP.connected) {
  if (_SNAP.stockMap && Object.keys(_SNAP.stockMap).length) guardarLS(LS_STOCK, _SNAP.stockMap, true);
  if (Array.isArray(_SNAP.clientes) && _SNAP.clientes.length) guardarLS(LS_CLIENTES, _SNAP.clientes, true);
  if (Array.isArray(_SNAP.cuentas) && _SNAP.cuentas.length) guardarLS("df_cuentas_v1", _SNAP.cuentas, true);
  if (Array.isArray(_SNAP.pedidos) && _SNAP.pedidos.length) guardarLS(LS_PEDIDOS, _SNAP.pedidos, true);
  if (typeof _SNAP.seq === "number" && _SNAP.seq > 0) guardarLS(LS_SEQ, _SNAP.seq, true);
  if (Array.isArray(_SNAP.vehiculos) && _SNAP.vehiculos.length) guardarLS(LS_VEHICULOS, _SNAP.vehiculos, true);
  if (Array.isArray(_SNAP.rutas) && _SNAP.rutas.length) guardarLS(LS_RUTAS, _SNAP.rutas, true);
  if (Array.isArray(_SNAP.movs) && _SNAP.movs.length) guardarLS(LS_MOVS, _SNAP.movs, true);
  if (_SNAP.metas && typeof _SNAP.metas === "object") guardarLS("df_metas_v1", _SNAP.metas, true);
}

/* ---------- Stock vivo en bodega ---------- */
const STOCK_INICIAL = Object.fromEntries(PRODUCTOS.map((p) => [p.sku, p.stock]));

function getStockMap() {
  let m = leerLS(LS_STOCK);
  if (!m || typeof m !== "object") {
    m = { ...STOCK_INICIAL };
    guardarLS(LS_STOCK, m, true);
  } else {
    let changed = false;
    for (const p of PRODUCTOS) {
      if (typeof m[p.sku] !== "number") { m[p.sku] = p.stock; changed = true; }
    }
    if (changed) guardarLS(LS_STOCK, m, true);
  }
  return m;
}
function saveStockMap(m) {
  guardarLS(LS_STOCK, m);
  sincronizarStockProductos(m);
}
function sincronizarStockProductos(m) {
  const map = m || getStockMap();
  for (const p of PRODUCTOS) {
    if (typeof map[p.sku] === "number") p.stock = map[p.sku];
  }
}
sincronizarStockProductos();

function getMovimientos() { return leerLS(LS_MOVS) || []; }
function registrarMovimiento(mov) {
  const m = getStockMap();
  const actual = Number(m[mov.sku] ?? 0);
  const delta = Number(mov.delta) || 0;
  const nuevo = Math.max(0, actual + delta);
  m[mov.sku] = nuevo;
  saveStockMap(m);
  const s = typeof getSession === "function" ? getSession() : null;
  const lista = getMovimientos();
  const reg = {
    id: "MOV-" + Date.now() + "-" + Math.floor(Math.random() * 900 + 100),
    ts: new Date().toISOString(),
    sku: mov.sku,
    tipo: mov.tipo || (delta >= 0 ? "entrada" : "salida"),
    delta: nuevo - actual,
    stockAntes: actual,
    stockDespues: nuevo,
    motivo: mov.motivo || "",
    ref: mov.ref || "",
    usuario: mov.usuario || (s ? s.name : "Sistema"),
  };
  lista.unshift(reg);
  if (lista.length > 400) lista.length = 400;
  guardarLS(LS_MOVS, lista);
  if (typeof audit === "function") audit("inventario." + reg.tipo, `${reg.sku} (${reg.delta >= 0 ? "+" : ""}${reg.delta}) → ${reg.stockDespues}`);
  return reg;
}

function getClientes() {
  let c = leerLS(LS_CLIENTES);
  if (!Array.isArray(c) || !c.length) {
    c = JSON.parse(JSON.stringify(CLIENTES_SEED));
    guardarLS(LS_CLIENTES, c);
  }
  return c;
}
function getCliente(id) { return getClientes().find((c) => c.id === id) || null; }
function saveCliente(cli) {
  const lista = getClientes();
  if (!cli.id) {
    const max = lista.reduce((m, x) => Math.max(m, Number((x.id || "").split("-")[1]) || 0), 0);
    cli.id = "CLI-" + String(max + 1).padStart(4, "0");
    cli.creadoEn = new Date().toISOString();
    lista.unshift(cli);
  } else {
    const i = lista.findIndex((x) => x.id === cli.id);
    if (i >= 0) lista[i] = cli; else lista.unshift(cli);
  }
  guardarLS(LS_CLIENTES, lista);
  if (typeof audit === "function") audit("cliente.guardar", `${cli.id} · ${cli.nombre}`);
  return cli;
}

function seedPedidos() {
  const clis = getClientes();
  const ahora = Date.now();
  const h = (horas) => new Date(ahora - horas * 3600 * 1000).toISOString();
  const dFutura = (dias) => {
    const d = new Date(ahora + dias * 86400 * 1000);
    return fechaInput(d);
  };
  const armar = (num, cliIdx, estado, haceHoras, diasEnt, canal, pago, prio, envio, defs, obs, notas, extra) => {
    const c = clis[cliIdx % clis.length];
    const items = defs.map(([sku, cantidad, descuento]) => {
      const p = PRODUCTOS.find((x) => x.sku === sku) || PRODUCTOS[0];
      return { sku: p.sku, nombre: p.nombre, categoria: p.categoria, precio: p.precio, cantidad, descuento: descuento || 0 };
    });
    const f = h(haceHoras);
    return {
      id: `PED-2026-${String(num).padStart(4, "0")}`,
      estado,
      fecha: f,
      clienteId: c.id,
      cliente: { nombre: c.nombre, nit: c.nit, telefono: c.telefono, email: c.email, tipo: c.tipo },
      entrega: { ...c.entrega },
      facturacion: { ...c.facturacion },
      items,
      envio,
      totales: calcTotales(items, envio),
      canal,
      pago,
      prioridad: prio,
      franja: FRANJAS[num % FRANJAS.length],
      fechaEntrega: dFutura(diasEnt),
      obsCliente: obs || "",
      notasInternas: notas || "",
      creadoPor: canal === "Tienda web" ? "Tienda web (autoatención)" : (num % 2 === 0 ? "Diego Herrera" : "Valeria Morales"),
      actualizado: f,
      ...(extra || {}),
    };
  };

  const base = [
    armar(48, 0,  "Por aprobar",           1.2,  1, "Tienda web", "Tarjeta (enlace de pago)", "Alta",    0,  [["DF-103", 1, 0], ["DF-105", 1, 0]], "Llamar 15 minutos antes de llegar.", "Cliente frecuente · pago con tarjeta solicitado en tienda web"),
    armar(47, 4,  "Por aprobar",           2.6,  2, "Tienda web", "Transferencia bancaria",   "Normal", 45,  [["DF-201", 2, 0], ["DF-205", 1, 0]], "Dejar en recepción si no estoy.", ""),
    armar(46, 10, "Por aprobar",           4.0,  1, "Tienda web", "Contra entrega",           "Normal", 35,  [["DF-501", 1, 0], ["DF-302", 2, 0]], "Entregar por la tarde por favor.", ""),
    armar(45, 5,  "Por aprobar",           5.5,  3, "Tienda web", "Transferencia bancaria",   "Alta",   65,  [["DF-101", 3, 0], ["DF-102", 2, 0]], "Empacar bien para transporte a Xela.", "Solicita confirmación de cuenta bancaria por correo"),
    armar(44, 1,  "Pendiente de despacho", 3,    1, "Teléfono",   "Crédito empresarial",      "Urgente", 0,  [["DF-203", 4, 5], ["DF-204", 4, 5], ["DF-206", 6, 0]], "Entregar en bodega 8 antes de las 11:00.", "OC-88412 autorizada por gerencia"),
    armar(43, 2,  "Pendiente de despacho", 5,    1, "WhatsApp",   "Contra entrega",           "Normal", 35,  [["DF-103", 1, 0], ["DF-107", 1, 0]], "Avisar en garita.", ""),
    armar(42, 3,  "En preparación",        9,    1, "Teléfono",   "Crédito empresarial",      "Alta",    0,  [["DF-401", 5, 8], ["DF-402", 3, 5]], "Recibe Héctor Samayoa en portón lateral.", "Cliente mayorista", { picking: { "DF-401": 5, "DF-402": 2 } }),
    armar(41, 7,  "Pendiente de despacho", 14,   2, "Correo",     "Transferencia bancaria",   "Normal", 35,  [["DF-301", 2, 0], ["DF-302", 3, 0]], "Subir al sexto nivel por elevadores pares.", "Transferencia verificada #994102"),
    armar(40, 6,  "Borrador",              18,   3, "WhatsApp",   "Contra entrega",           "Normal", 35,  [["DF-202", 1, 0]], "", "Pendiente que el cliente confirme si agrega audífonos"),
    armar(39, 13, "En preparación",        22,   1, "Correo",     "Crédito empresarial",      "Alta",    0,  [["DF-304", 6, 10], ["DF-303", 2, 5], ["DF-206", 10, 0]], "Entregar en proveeduría antes de las 14:00.", "Contrato anual vigente", { picking: { "DF-304": 6, "DF-303": 2, "DF-206": 10 } }),
    armar(38, 11, "En ruta",               27,   0, "Teléfono",   "Transferencia bancaria",   "Normal", 25,  [["DF-207", 2, 0], ["DF-205", 2, 0]], "Timbre 304.", "Ruta metropolitana mañana", { rutaId: "RUT-2026-002", empacadoPor: "Marco Tulio Reyes" }),
    armar(37, 8,  "Pendiente de despacho", 31,   2, "WhatsApp",   "Contra entrega",           "Normal", 50,  [["DF-102", 1, 0], ["DF-105", 2, 0]], "", ""),
    armar(36, 9,  "En ruta",               46,   0, "Teléfono",   "Transferencia bancaria",   "Alta",   75,  [["DF-101", 4, 5], ["DF-501", 4, 5], ["DF-105", 4, 5]], "Portón de servicio al costado del parqueo.", "Envío departamental norte", { rutaId: "RUT-2026-001", empacadoPor: "Marco Tulio Reyes" }),
    armar(35, 0,  "Entregado",             54,  -1, "Tienda web", "Tarjeta (enlace de pago)", "Normal",  0,  [["DF-201", 1, 0], ["DF-302", 1, 0]], "Entregar en recepción.", "", { entregadoEn: h(30), recibidoPor: "Recepción Edificio Reforma" }),
    armar(34, 4,  "Entregado",             72,  -2, "WhatsApp",   "Contra entrega",           "Normal", 45,  [["DF-104", 1, 0]], "", "", { entregadoEn: h(49), recibidoPor: "María Fernanda Cabrera" }),
    armar(33, 5,  "Entregado",             95,  -3, "Teléfono",   "Transferencia bancaria",   "Normal", 60,  [["DF-101", 2, 0], ["DF-106", 1, 0], ["DF-102", 2, 5]], "", "", { entregadoEn: h(68), recibidoPor: "Gabriela Quemé" }),
    armar(32, 12, "Cancelado",             110, -3, "Teléfono",   "Contra entrega",           "Normal", 55,  [["DF-401", 1, 0]], "", "Cliente solicitó cancelar por cambio de presupuesto"),
    armar(31, 1,  "Entregado",             138, -4, "Correo",     "Crédito empresarial",      "Normal",  0,  [["DF-301", 5, 10], ["DF-203", 5, 10]], "Entregar en bodega 8.", "Proyecto ampliación oficinas", { entregadoEn: h(112), recibidoPor: "Ing. Roberto Castañeda" }),
  ];

  const canalesHist = ["Teléfono", "WhatsApp", "Tienda web", "Correo", "Mostrador"];
  const pagosHist = ["Contra entrega", "Transferencia bancaria", "Tarjeta (enlace de pago)", "Crédito empresarial"];
  const skus = PRODUCTOS.map((p) => p.sku);
  for (let n = 30; n >= 1; n--) {
    const cliIdx = (n * 3 + 1) % clis.length;
    const c = clis[cliIdx];
    const haceH = 150 + (30 - n) * 42;
    const canal = canalesHist[n % canalesHist.length];
    const pago = c.tipo === "Empresa" && n % 2 === 0 ? "Crédito empresarial" : pagosHist[n % 3];
    const estado = n === 19 || n === 7 ? "Cancelado" : "Entregado";
    const s1 = skus[(n * 2) % skus.length];
    const s2 = skus[(n * 5 + 3) % skus.length];
    const cant1 = (n % 3) + 1;
    const cant2 = ((n + 1) % 2) + 1;
    const defs = s1 === s2 ? [[s1, cant1 + 1, 0]] : [[s1, cant1, n % 4 === 0 ? 5 : 0], [s2, cant2, 0]];
    const envio = c.entrega.departamento === "Guatemala" ? (n % 3 === 0 ? 0 : 35) : 55;
    const aTiempo = n % 7 !== 0;
    const entH = haceH - (aTiempo ? 22 : 68);
    base.push(armar(
      n, cliIdx, estado, haceH, -Math.ceil(haceH / 24) + 1, canal, pago,
      n % 6 === 0 ? "Alta" : "Normal", envio, defs, "", "",
      estado === "Entregado" ? { entregadoEn: h(Math.max(4, entH)), recibidoPor: c.entrega.contacto, aTiempo } : {}
    ));
  }
  return base;
}

function getPedidos() {
  let p = leerLS(LS_PEDIDOS);
  if (!Array.isArray(p) || !p.length) {
    p = seedPedidos();
    guardarLS(LS_PEDIDOS, p);
    guardarLS(LS_SEQ, 48);
    guardarLS(LS_STOCK, getStockMap());
  }
  return p;
}
function getPedido(id) { return getPedidos().find((p) => p.id === id) || null; }

function mapaCantidades(pedido) {
  const m = {};
  if (!pedido || !ESTADOS_DESCUENTAN.includes(pedido.estado)) return m;
  for (const it of pedido.items || []) m[it.sku] = (m[it.sku] || 0) + (Number(it.cantidad) || 0);
  return m;
}

function savePedido(ped) {
  const lista = getPedidos();
  const i = lista.findIndex((x) => x.id === ped.id);
  const previo = i >= 0 ? lista[i] : null;

  const antes = mapaCantidades(previo);
  const despues = mapaCantidades(ped);
  const skus = new Set([...Object.keys(antes), ...Object.keys(despues)]);
  const sm = getStockMap();
  let stockCambio = false;
  for (const sku of skus) {
    const diff = (despues[sku] || 0) - (antes[sku] || 0);
    if (diff !== 0) {
      sm[sku] = Math.max(0, (Number(sm[sku]) || 0) - diff);
      stockCambio = true;
    }
  }
  if (stockCambio) saveStockMap(sm);

  if (i >= 0) lista[i] = ped; else lista.unshift(ped);
  guardarLS(LS_PEDIDOS, lista);
  if (typeof audit === "function") audit(previo ? "pedido.actualizar" : "pedido.crear", `${ped.id} · ${ped.estado} · ${fmtQ(ped.totales?.total || 0)}`);
  return ped;
}
function nextId() {
  const n = (Number(leerLS(LS_SEQ)) || 48) + 1;
  guardarLS(LS_SEQ, n);
  return `PED-2026-${String(n).padStart(4, "0")}`;
}
function resetDatosDemo() {
  [LS_PEDIDOS, LS_CLIENTES, LS_SEQ, LS_VEHICULOS, LS_RUTAS, LS_STOCK, LS_MOVS, "df_cuentas_v1", "df_carrito_v1", "df_metas_v1"].forEach((k) => localStorage.removeItem(k));
  for (const [sku, cant] of Object.entries(STOCK_INICIAL)) {
    const p = PRODUCTOS.find((x) => x.sku === sku);
    if (p) p.stock = cant;
  }
  try {
    fetch("api.php?action=reset_demo", { method: "POST" }).catch(() => {});
  } catch (e) {}
  if (typeof audit === "function") audit("sistema.reset", "Restauración de datos de demostración");
}
