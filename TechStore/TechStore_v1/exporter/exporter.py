#!/usr/bin/env python3
# -*- coding: utf-8 -*-
"""
EXPORTADOR PROMETHEUS + PANEL DE CONTROL DE ESCENARIOS E-COMMERCE
Proyecto Grupal: Observabilidad de la Gestión de Pedidos E-commerce
Curso: Introducción a la Telemática — Grupo #3
Integrantes:
  1. Carlos Daniel López Hernández (096-19-5203) - Desarrollador / Developer
  2. Victor Javier Castillo (092-19-7011) - DBA
  3. Oscar Geovany Ortíz Barillas (092-17-6969) - Desarrollador
  4. Emmanuel Alexander Ajsivinac Yoc (092-20-7654) - Implementador y Líder de Requerimiento de Software
"""

import json
import os
import threading
import time
import urllib.parse
import urllib.request
from http.server import BaseHTTPRequestHandler, ThreadingHTTPServer

PORT = int(os.environ.get("EXPORTER_PORT", "9101"))
XAMPP_STATE_FILE = os.environ.get("XAMPP_STATE_FILE", "/app/xampp_storage/state.json")
PORTAL_URL = os.environ.get("PORTAL_URL", "http://portal-web:80")

# Integrantes oficiales del Grupo #3 según las presentaciones del proyecto
TEAM_MEMBERS = [
    {
        "nombre": "Carlos Daniel López Hernández",
        "carne": "096-19-5203",
        "usuario": "carlos.lopez",
        "email": "clopez@telematica.edu.gt",
        "rol": "Desarrollador / Developer",
        "rol_grafana": "Admin",
        "carril_principal": "Infraestructura Docker / Sistema E-commerce",
        "descripcion": "Especialista en infraestructura web, gestión de servidores, seguridad, despliegue con contenedores Docker y comercio electrónico."
    },
    {
        "nombre": "Victor Javier Castillo",
        "carne": "092-19-7011",
        "usuario": "victor.castillo",
        "email": "vcastillo@telematica.edu.gt",
        "rol": "DBA (Administrador de Base de Datos)",
        "rol_grafana": "Admin",
        "carril_principal": "Sistema E-commerce (Inventario y Datos)",
        "descripcion": "Especialista en mantenimiento, seguridad y optimización de arquitecturas de bases de datos con habilidades analíticas orientadas al negocio."
    },
    {
        "nombre": "Oscar Geovany Ortíz Barillas",
        "carne": "092-17-6969",
        "usuario": "oscar.ortiz",
        "email": "oortiz@telematica.edu.gt",
        "rol": "Desarrollador",
        "rol_grafana": "Editor",
        "carril_principal": "Cliente & Sistema E-commerce",
        "descripcion": "Experiencia en el ciclo completo de construcción de software (móvil/web), diseño de soluciones y soporte de lógica de negocio."
    },
    {
        "nombre": "Emmanuel Alexander Ajsivinac Yoc",
        "carne": "092-20-7654",
        "usuario": "emmanuel.ajsivinac",
        "email": "eajsivinac@telematica.edu.gt",
        "rol": "Implementador y Líder de Requerimiento de Software",
        "rol_grafana": "Editor",
        "carril_principal": "Almacén / Logística & QA Operativo",
        "descripcion": "Encargado de velar que la implementación cumpla con lo esperado por el cliente (QA, Assessment, Certificación y Pase a producción)."
    }
]

# Escenarios predefinidos oficiales con los 10 KPIs (K01 a K10)
SCENARIOS = {
    "caso_demostrativo": {
        "nombre": "Caso Demostrativo Oficial (Lámina 12 / Matriz K01–K10)",
        "descripcion": "Valores oficiales de la presentación: K01=128 (Verde), K02=96.88% (Amarillo), K03=95.69% (Amarillo), K04=99.10% (Verde), K05=6.25% (Verde), K06=Q 1,874.12 (Verde), K07=96.36% (Verde), K08=37.0 min (Amarillo), K09=94.29% (Amarillo), K10=3.23 h (Verde).",
        "p1_solicitudes_registradas": 128,
        "p2_solicitudes_evaluadas": 128,
        "p2_solicitudes_datos_validos": 124,  # 124/128 = 96.88%
        "p3_base_validas": 116,
        "p3_solicitudes_con_stock": 111,      # 111/116 = 95.69%
        "p4_solicitudes_elegibles": 111,
        "p4_pedidos_creados": 110,           # 110/111 = 99.10%
        "checkout_iniciados": 112,
        "checkout_abandonados": 7,           # 7/112 = 6.25%
        "monto_facturado_quetzales": 206153.20,
        "pedidos_con_monto": 110,            # 206153.20 / 110 = Q 1,874.12
        "p5_liquidaciones_plazo_vencido": 110,
        "p5_liquidaciones_en_plazo": 106,    # 106/110 = 96.36%
        "p6_pedidos_empacados": 105,
        "p6_tiempo_preparacion_empaque_minutos_suma": 3885.0,  # 3885/105 = 37.0 min
        "p7_despachos_plazo_vencido": 105,
        "p7_despachos_en_plazo": 99,         # 99/105 = 94.29%
        "despachos_lead_time_count": 99,
        "tiempo_order_to_dispatch_horas_suma": 319.77  # 319.77/99 = 3.23 h
    },
    "operacion_optima": {
        "nombre": "Operación Óptima (Todos los 10 KPIs K01–K10 en VERDE)",
        "descripcion": "Demanda >= 100, formularios >= 98%, stock >= 97%, pedidos creados >= 99%, abandono <= 20%, ticket >= Q 250, liquidaciones >= 95%, empaque <= 30m, despacho >= 95%, lead time <= 4h.",
        "p1_solicitudes_registradas": 145,
        "p2_solicitudes_evaluadas": 145,
        "p2_solicitudes_datos_validos": 143,  # 98.62%
        "p3_base_validas": 143,
        "p3_solicitudes_con_stock": 140,      # 97.90%
        "p4_solicitudes_elegibles": 140,
        "p4_pedidos_creados": 139,           # 99.28%
        "checkout_iniciados": 140,
        "checkout_abandonados": 8,           # 5.71%
        "monto_facturado_quetzales": 325400.00,
        "pedidos_con_monto": 139,            # Q 2,341.00
        "p5_liquidaciones_plazo_vencido": 139,
        "p5_liquidaciones_en_plazo": 136,    # 97.84%
        "p6_pedidos_empacados": 135,
        "p6_tiempo_preparacion_empaque_minutos_suma": 2970.0,  # 22.0 min
        "p7_despachos_plazo_vencido": 135,
        "p7_despachos_en_plazo": 132,        # 97.77%
        "despachos_lead_time_count": 132,
        "tiempo_order_to_dispatch_horas_suma": 316.8   # 2.40 h
    },
    "quiebre_stock_critico": {
        "nombre": "Alerta Crítica: Quiebre de Stock y Cuello de Botella (ROJO)",
        "descripcion": "Rotura de stock en P3 (< 90% ROJO), abandono alto (> 30% ROJO), atraso de empaque en P6 (> 45 min ROJO) e incumplimiento de despacho en P7 (< 85% ROJO).",
        "p1_solicitudes_registradas": 115,
        "p2_solicitudes_evaluadas": 115,
        "p2_solicitudes_datos_validos": 112,
        "p3_base_validas": 112,
        "p3_solicitudes_con_stock": 95,       # 84.82% ROJO
        "p4_solicitudes_elegibles": 95,
        "p4_pedidos_creados": 92,
        "checkout_iniciados": 95,
        "checkout_abandonados": 31,          # 32.63% ROJO
        "monto_facturado_quetzales": 98400.00,
        "pedidos_con_monto": 92,
        "p5_liquidaciones_plazo_vencido": 92,
        "p5_liquidaciones_en_plazo": 75,     # 81.52% ROJO
        "p6_pedidos_empacados": 80,
        "p6_tiempo_preparacion_empaque_minutos_suma": 3880.0,  # 48.5 min ROJO
        "p7_despachos_plazo_vencido": 80,
        "p7_despachos_en_plazo": 62,         # 77.50% ROJO
        "despachos_lead_time_count": 62,
        "tiempo_order_to_dispatch_horas_suma": 341.0   # 5.50 h AMARILLO
    },
    "alerta_cliente_validacion": {
        "nombre": "Alerta en Captación, Validación y Abandono (ROJO)",
        "descripcion": "Caída de solicitudes diarias (< 70 ROJO), alta tasa de errores en formulario (< 95% ROJO), abandono elevado y ticket bajo (< Q 150 ROJO).",
        "p1_solicitudes_registradas": 64,    # 64 ROJO
        "p2_solicitudes_evaluadas": 64,
        "p2_solicitudes_datos_validos": 57,  # 89.06% ROJO
        "p3_base_validas": 57,
        "p3_solicitudes_con_stock": 56,
        "p4_solicitudes_elegibles": 56,
        "p4_pedidos_creados": 56,
        "checkout_iniciados": 56,
        "checkout_abandonados": 19,          # 33.92% ROJO
        "monto_facturado_quetzales": 7280.00,
        "pedidos_con_monto": 56,             # Q 130.00 ROJO
        "p5_liquidaciones_plazo_vencido": 55,
        "p5_liquidaciones_en_plazo": 54,
        "p6_pedidos_empacados": 54,
        "p6_tiempo_preparacion_empaque_minutos_suma": 1404.0,  # 26.0 min
        "p7_despachos_plazo_vencido": 54,
        "p7_despachos_en_plazo": 53,
        "despachos_lead_time_count": 53,
        "tiempo_order_to_dispatch_horas_suma": 169.6   # 3.20 h
    }
}

STATE = {
    "active_scenario": "caso_demostrativo",
    "custom_data": dict(SCENARIOS["caso_demostrativo"]),
    "scrapes_total": 0,
    "started_at": time.time()
}


def compute_kpis(d):
    p1 = float(d.get("p1_solicitudes_registradas", 128))
    p2_eval = max(float(d.get("p2_solicitudes_evaluadas", 128)), 1.0)
    p2_val = float(d.get("p2_solicitudes_datos_validos", 124))
    p2_inv = max(p2_eval - p2_val, 0.0)

    p3_base = float(d.get("p3_base_validas", 116))
    p3_stock = float(d.get("p3_solicitudes_con_stock", 111))
    p3_nostock = max(p3_base - p3_stock, 0.0)

    p4_eleg = max(float(d.get("p4_solicitudes_elegibles", 111)), 1.0)
    p4_creados = float(d.get("p4_pedidos_creados", 110))
    p4_fallidos = max(p4_eleg - p4_creados, 0.0)

    # K05: Tasa de abandono en checkout (%)
    checkout_ini = max(float(d.get("checkout_iniciados", 112)), 1.0)
    checkout_abn = float(d.get("checkout_abandonados", 7))
    k05 = (checkout_abn / checkout_ini) * 100.0

    # K06: Ticket promedio de compra (Q)
    monto_fact = float(d.get("monto_facturado_quetzales", 206153.20))
    ped_monto_ref = max(float(d.get("pedidos_con_monto", p4_creados)), 1.0)
    k06 = monto_fact / ped_monto_ref

    # K07: Liquidaciones a tiempo (<= 60 min) (%)
    p5_venc = max(float(d.get("p5_liquidaciones_plazo_vencido", 110)), 1.0)
    p5_ok = float(d.get("p5_liquidaciones_en_plazo", 106))
    p5_tarde = max(p5_venc - p5_ok, 0.0)
    k07 = (p5_ok / p5_venc) * 100.0

    # K08: Tiempo medio de empaque (min)
    p6_emp = max(float(d.get("p6_pedidos_empacados", 105)), 1.0)
    p6_min_sum = float(d.get("p6_tiempo_preparacion_empaque_minutos_suma", 3885.0))
    k08 = p6_min_sum / p6_emp

    # K09: Cumplimiento de despacho en plazo (<= 8h) (%)
    p7_venc = max(float(d.get("p7_despachos_plazo_vencido", 105)), 1.0)
    p7_ok = float(d.get("p7_despachos_en_plazo", 99))
    p7_tarde = max(p7_venc - p7_ok, 0.0)
    k09 = (p7_ok / p7_venc) * 100.0

    # K10: Lead Time Order-to-Dispatch (horas)
    desp_lead_count = max(float(d.get("despachos_lead_time_count", 99)), 1.0)
    horas_lead_sum = float(d.get("tiempo_order_to_dispatch_horas_suma", 319.77))
    k10 = horas_lead_sum / desp_lead_count

    k01 = p1
    k02 = (p2_val / p2_eval) * 100.0
    k03 = (p3_stock / max(p3_base, 1.0)) * 100.0
    k04 = (p4_creados / p4_eleg) * 100.0

    # Semáforos (2 = VERDE, 1 = AMARILLO, 0 = ROJO)
    sem_k01 = 2 if k01 >= 100.0 else (1 if k01 >= 70.0 else 0)
    sem_k02 = 2 if k02 >= 98.0 else (1 if k02 >= 95.0 else 0)
    sem_k03 = 2 if k03 >= 97.0 else (1 if k03 >= 90.0 else 0)
    sem_k04 = 2 if k04 >= 99.0 else (1 if k04 >= 97.0 else 0)
    sem_k05 = 2 if k05 <= 20.0 else (1 if k05 <= 30.0 else 0)
    sem_k06 = 2 if k06 >= 250.0 else (1 if k06 >= 150.0 else 0)
    sem_k07 = 2 if k07 >= 95.0 else (1 if k07 >= 85.0 else 0)
    sem_k08 = 2 if k08 <= 30.0 else (1 if k08 <= 45.0 else 0)
    sem_k09 = 2 if k09 >= 95.0 else (1 if k09 >= 85.0 else 0)
    sem_k10 = 2 if k10 <= 4.0 else (1 if k10 <= 6.0 else 0)

    return {
        "p1": p1,
        "p2_eval": p2_eval,
        "p2_val": p2_val,
        "p2_inv": p2_inv,
        "p3_base": p3_base,
        "p3_stock": p3_stock,
        "p3_nostock": p3_nostock,
        "p4_eleg": p4_eleg,
        "p4_creados": p4_creados,
        "p4_fallidos": p4_fallidos,
        "checkout_ini": checkout_ini,
        "checkout_abn": checkout_abn,
        "monto_fact": monto_fact,
        "ped_monto_ref": ped_monto_ref,
        "p5_venc": p5_venc,
        "p5_ok": p5_ok,
        "p5_tarde": p5_tarde,
        "p6_emp": p6_emp,
        "p6_min_sum": p6_min_sum,
        "p7_venc": p7_venc,
        "p7_ok": p7_ok,
        "p7_tarde": p7_tarde,
        "desp_lead_count": desp_lead_count,
        "horas_lead_sum": horas_lead_sum,
        "k01": k01,
        "k02": k02,
        "k03": k03,
        "k04": k04,
        "k05": k05,
        "k06": k06,
        "k07": k07,
        "k08": k08,
        "k09": k09,
        "k10": k10,
        "sem_k01": sem_k01,
        "sem_k02": sem_k02,
        "sem_k03": sem_k03,
        "sem_k04": sem_k04,
        "sem_k05": sem_k05,
        "sem_k06": sem_k06,
        "sem_k07": sem_k07,
        "sem_k08": sem_k08,
        "sem_k09": sem_k09,
        "sem_k10": sem_k10,
    }


def read_portal_mysql_metrics():
    """Lee métricas en vivo desde el portal de cómputo MySQL Tech Store si está disponible."""
    try:
        url = f"{PORTAL_URL}/api.php?action=prometheus"
        req = urllib.request.Request(url, headers={"User-Agent": "EcommerceExporter/3.0", "X-Monitor-Probe": "1"})
        with urllib.request.urlopen(req, timeout=2.5) as resp:
            if resp.status == 200:
                text = resp.read().decode("utf-8")
                res = {}
                for line in text.splitlines():
                    line = line.strip()
                    if not line or line.startswith("#"):
                        continue
                    parts = line.split()
                    if len(parts) >= 2:
                        k = parts[0]
                        try:
                            v = float(parts[-1])
                            res[k] = v
                        except ValueError:
                            pass
                return res
    except Exception:
        return None


def generate_prometheus_metrics():
    STATE["scrapes_total"] += 1
    m = compute_kpis(STATE["custom_data"])
    lines = []

    # 1. Integrantes del Grupo #3
    lines.append("# HELP ecommerce_equipo_integrante_info Integrantes oficiales del Grupo #3 - Introduccion a la Telematica")
    lines.append("# TYPE ecommerce_equipo_integrante_info gauge")
    for idx, member in enumerate(TEAM_MEMBERS, start=1):
        lines.append(
            f'ecommerce_equipo_integrante_info{{orden="{idx}",nombre="{member["nombre"]}",'
            f'carne="{member["carne"]}",usuario_grafana="{member["usuario"]}",'
            f'email="{member["email"]}",rol="{member["rol"]}",'
            f'rol_grafana="{member["rol_grafana"]}",carril="{member["carril_principal"]}",'
            f'grupo="Grupo #3",curso="Introduccion a la Telematica"}} 1'
        )

    # 2. Escenario Activo
    lines.append("# HELP ecommerce_escenario_activo_info Escenario de simulacion actualmente activo en el exportador")
    lines.append("# TYPE ecommerce_escenario_activo_info gauge")
    for key, sc in SCENARIOS.items():
        val = 1 if STATE["active_scenario"] == key else 0
        lines.append(f'ecommerce_escenario_activo_info{{escenario="{key}",nombre="{sc["nombre"]}"}} {val}')

    # 3. Puntos de Medición Base
    lines.append("# HELP ecommerce_p1_solicitudes_registradas_total P1: Solicitudes registradas")
    lines.append("# TYPE ecommerce_p1_solicitudes_registradas_total gauge")
    lines.append(f'ecommerce_p1_solicitudes_registradas_total{{punto="P1",carril="Cliente"}} {m["p1"]}')

    lines.append("# HELP ecommerce_p2_solicitudes_evaluadas_total P2: Solicitudes evaluadas")
    lines.append("# TYPE ecommerce_p2_solicitudes_evaluadas_total gauge")
    lines.append(f'ecommerce_p2_solicitudes_evaluadas_total{{punto="P2",carril="Sistema E-commerce"}} {m["p2_eval"]}')

    lines.append("# HELP ecommerce_p2_solicitudes_datos_validos_total P2: Solicitudes con datos validos")
    lines.append("# TYPE ecommerce_p2_solicitudes_datos_validos_total gauge")
    lines.append(f'ecommerce_p2_solicitudes_datos_validos_total{{punto="P2",carril="Sistema E-commerce"}} {m["p2_val"]}')

    lines.append("# HELP ecommerce_p3_solicitudes_con_stock_total P3: Solicitudes con stock disponible")
    lines.append("# TYPE ecommerce_p3_solicitudes_con_stock_total gauge")
    lines.append(f'ecommerce_p3_solicitudes_con_stock_total{{punto="P3",carril="Sistema E-commerce"}} {m["p3_stock"]}')

    lines.append("# HELP ecommerce_p4_pedidos_creados_total P4: Pedidos creados")
    lines.append("# TYPE ecommerce_p4_pedidos_creados_total gauge")
    lines.append(f'ecommerce_p4_pedidos_creados_total{{punto="P4",carril="Sistema E-commerce"}} {m["p4_creados"]}')

    lines.append("# HELP ecommerce_checkout_iniciados_total Total de checkouts iniciados")
    lines.append("# TYPE ecommerce_checkout_iniciados_total gauge")
    lines.append(f'ecommerce_checkout_iniciados_total {m["checkout_ini"]}')

    lines.append("# HELP ecommerce_checkout_abandonados_total Total de checkouts abandonados")
    lines.append("# TYPE ecommerce_checkout_abandonados_total gauge")
    lines.append(f'ecommerce_checkout_abandonados_total {m["checkout_abn"]}')

    lines.append("# HELP ecommerce_monto_facturado_quetzales_total Monto total facturado en Quetzales")
    lines.append("# TYPE ecommerce_monto_facturado_quetzales_total gauge")
    lines.append(f'ecommerce_monto_facturado_quetzales_total {m["monto_fact"]}')

    lines.append("# HELP ecommerce_p5_liquidaciones_en_plazo_total P5: Liquidaciones preparadas en plazo (<= 60 min)")
    lines.append("# TYPE ecommerce_p5_liquidaciones_en_plazo_total gauge")
    lines.append(f'ecommerce_p5_liquidaciones_en_plazo_total{{punto="P5",carril="Almacen / Logistica"}} {m["p5_ok"]}')

    lines.append("# HELP ecommerce_p6_pedidos_empacados_total P6: Pedidos empacados")
    lines.append("# TYPE ecommerce_p6_pedidos_empacados_total gauge")
    lines.append(f'ecommerce_p6_pedidos_empacados_total{{punto="P6",carril="Almacen / Logistica"}} {m["p6_emp"]}')

    lines.append("# HELP ecommerce_p7_despachos_en_plazo_total P7: Pedidos despachados en plazo (<= 8h)")
    lines.append("# TYPE ecommerce_p7_despachos_en_plazo_total gauge")
    lines.append(f'ecommerce_p7_despachos_en_plazo_total{{punto="P7",carril="Almacen / Logistica"}} {m["p7_ok"]}')

    # Métricas de fricción, quiebres de stock y cuellos de botella (Panel Desglose de Fricciones)
    lines.append("# HELP ecommerce_p2_solicitudes_datos_invalidos_total P2: Solicitudes rechazadas por datos invalidos")
    lines.append("# TYPE ecommerce_p2_solicitudes_datos_invalidos_total gauge")
    lines.append(f'ecommerce_p2_solicitudes_datos_invalidos_total{{punto="P2",carril="Sistema E-commerce"}} {m["p2_inv"]}')

    lines.append("# HELP ecommerce_p3_solicitudes_sin_stock_total P3: Solicitudes rechazadas por falta de stock")
    lines.append("# TYPE ecommerce_p3_solicitudes_sin_stock_total gauge")
    lines.append(f'ecommerce_p3_solicitudes_sin_stock_total{{punto="P3",carril="Sistema E-commerce"}} {m["p3_nostock"]}')

    lines.append("# HELP ecommerce_p4_pedidos_fallidos_creacion_total P4: Solicitudes elegibles no convertidas en pedido")
    lines.append("# TYPE ecommerce_p4_pedidos_fallidos_creacion_total gauge")
    lines.append(f'ecommerce_p4_pedidos_fallidos_creacion_total{{punto="P4",carril="Sistema E-commerce"}} {m["p4_fallidos"]}')

    lines.append("# HELP ecommerce_p5_liquidaciones_fuera_plazo_total P5: Liquidaciones fuera de plazo (> 60 min)")
    lines.append("# TYPE ecommerce_p5_liquidaciones_fuera_plazo_total gauge")
    lines.append(f'ecommerce_p5_liquidaciones_fuera_plazo_total{{punto="P5",carril="Almacen / Logistica"}} {m["p5_tarde"]}')

    lines.append("# HELP ecommerce_p7_despachos_fuera_plazo_total P7: Despachos fuera de plazo (> 8 horas)")
    lines.append("# TYPE ecommerce_p7_despachos_fuera_plazo_total gauge")
    lines.append(f'ecommerce_p7_despachos_fuera_plazo_total{{punto="P7",carril="Almacen / Logistica"}} {m["p7_tarde"]}')

    # Compatibilidad con consultas históricas de Grafana (alias para paneles K01-K07)
    lines.append(f'ecommerce_kpi_k05_liquidaciones_en_plazo_pct{{kpi="K07_alias",carril="Almacen / Logistica",meta=">= 95%",unidad="%"}} {m["k07"]:.4f}')
    lines.append(f'ecommerce_kpi_k07_cumplimiento_despacho_plazo_pct{{kpi="K09_alias",carril="Almacen / Logistica",meta=">= 95%",unidad="%"}} {m["k09"]:.4f}')
    lines.append(f'ecommerce_kpi_k06_tiempo_promedio_empaque_min{{kpi="K08_alias",carril="Almacen / Logistica",meta="<= 30 min",unidad="min"}} {m["k08"]:.4f}')

    # 4. Los 10 Indicadores Clave de Observabilidad de Negocio (K01 a K10)
    lines.append("# HELP ecommerce_kpi_k01_volumen_diario_solicitudes K01: Volumen diario de solicitudes (Meta >= 100)")
    lines.append("# TYPE ecommerce_kpi_k01_volumen_diario_solicitudes gauge")
    lines.append(f'ecommerce_kpi_k01_volumen_diario_solicitudes{{kpi="K01",carril="Cliente",meta=">= 100",unidad="solicitudes/dia"}} {m["k01"]:.4f}')

    lines.append("# HELP ecommerce_kpi_k02_porcentaje_datos_validos K02: Calidad de datos del cliente (Meta >= 98%)")
    lines.append("# TYPE ecommerce_kpi_k02_porcentaje_datos_validos gauge")
    lines.append(f'ecommerce_kpi_k02_porcentaje_datos_validos{{kpi="K02",carril="Sistema E-commerce",meta=">= 98%",unidad="%"}} {m["k02"]:.4f}')

    lines.append("# HELP ecommerce_kpi_k03_disponibilidad_stock_pct K03: Disponibilidad de stock (Meta >= 97%)")
    lines.append("# TYPE ecommerce_kpi_k03_disponibilidad_stock_pct gauge")
    lines.append(f'ecommerce_kpi_k03_disponibilidad_stock_pct{{kpi="K03",carril="Sistema E-commerce",meta=">= 97%",unidad="%"}} {m["k03"]:.4f}')

    lines.append("# HELP ecommerce_kpi_k04_efectividad_creacion_pedidos_pct K04: Efectividad de creacion de pedidos (Meta >= 99%)")
    lines.append("# TYPE ecommerce_kpi_k04_efectividad_creacion_pedidos_pct gauge")
    lines.append(f'ecommerce_kpi_k04_efectividad_creacion_pedidos_pct{{kpi="K04",carril="Sistema E-commerce",meta=">= 99%",unidad="%"}} {m["k04"]:.4f}')

    lines.append("# HELP ecommerce_kpi_k05_tasa_abandono_checkout_pct K05 (Nuevo): Tasa de abandono en checkout (Meta <= 20%)")
    lines.append("# TYPE ecommerce_kpi_k05_tasa_abandono_checkout_pct gauge")
    lines.append(f'ecommerce_kpi_k05_tasa_abandono_checkout_pct{{kpi="K05",carril="Cliente / E-commerce",meta="<= 20%",unidad="%"}} {m["k05"]:.4f}')

    lines.append("# HELP ecommerce_kpi_k06_ticket_promedio_compra_quetzales K06 (Nuevo): Ticket promedio de compra (Meta >= Q 250)")
    lines.append("# TYPE ecommerce_kpi_k06_ticket_promedio_compra_quetzales gauge")
    lines.append(f'ecommerce_kpi_k06_ticket_promedio_compra_quetzales{{kpi="K06",carril="Sistema E-commerce",meta=">= Q 250",unidad="GTQ"}} {m["k06"]:.2f}')

    lines.append("# HELP ecommerce_kpi_k07_liquidaciones_en_plazo_pct K07: Liquidaciones a tiempo <= 60 min (Meta >= 95%)")
    lines.append("# TYPE ecommerce_kpi_k07_liquidaciones_en_plazo_pct gauge")
    lines.append(f'ecommerce_kpi_k07_liquidaciones_en_plazo_pct{{kpi="K07",carril="Almacen / Logistica",meta=">= 95%",unidad="%"}} {m["k07"]:.4f}')

    lines.append("# HELP ecommerce_kpi_k08_tiempo_promedio_empaque_min K08: Tiempo medio de empaque (Meta <= 30 min)")
    lines.append("# TYPE ecommerce_kpi_k08_tiempo_promedio_empaque_min gauge")
    lines.append(f'ecommerce_kpi_k08_tiempo_promedio_empaque_min{{kpi="K08",carril="Almacen / Logistica",meta="<= 30 min",unidad="min"}} {m["k08"]:.4f}')

    lines.append("# HELP ecommerce_kpi_k09_cumplimiento_despacho_plazo_pct K09: Cumplimiento de despacho en plazo <= 8h (Meta >= 95%)")
    lines.append("# TYPE ecommerce_kpi_k09_cumplimiento_despacho_plazo_pct gauge")
    lines.append(f'ecommerce_kpi_k09_cumplimiento_despacho_plazo_pct{{kpi="K09",carril="Almacen / Logistica",meta=">= 95%",unidad="%"}} {m["k09"]:.4f}')

    lines.append("# HELP ecommerce_kpi_k10_lead_time_order_dispatch_horas K10 (Nuevo): Lead Time Order-to-Dispatch (Meta <= 4 h)")
    lines.append("# TYPE ecommerce_kpi_k10_lead_time_order_dispatch_horas gauge")
    lines.append(f'ecommerce_kpi_k10_lead_time_order_dispatch_horas{{kpi="K10",carril="Almacen / Logistica",meta="<= 4 h",unidad="horas"}} {m["k10"]:.4f}')

    # 5. Estado de Semáforo por KPI (2 = VERDE, 1 = AMARILLO, 0 = ROJO)
    lines.append("# HELP ecommerce_kpi_semaforo_estado Estado del semaforo del KPI (2=VERDE, 1=AMARILLO, 0=ROJO)")
    lines.append("# TYPE ecommerce_kpi_semaforo_estado gauge")
    kpi_meta_rows = [
        ("K01", "P1", "Cliente", "Volumen diario de solicitudes", ">= 100", f'{int(m["p1"])} solicitudes', m["sem_k01"], "Revisar campanas y captacion de demanda"),
        ("K02", "P2", "Sistema E-commerce", "Calidad de datos del cliente", ">= 98%", f'{int(m["p2_val"])}/{int(m["p2_eval"])} ({m["k02"]:.2f}%)', m["sem_k02"], "Mejorar validacion de formularios de envio"),
        ("K03", "P3", "Sistema E-commerce", "Disponibilidad de stock", ">= 97%", f'{int(m["p3_stock"])}/{int(m["p3_base"])} ({m["k03"]:.2f}%)', m["sem_k03"], "Revisar punto de reorden y abastecimiento"),
        ("K04", "P4", "Sistema E-commerce", "Efectividad de creacion de pedidos", ">= 99%", f'{int(m["p4_creados"])}/{int(m["p4_eleg"])} ({m["k04"]:.2f}%)', m["sem_k04"], "Auditar pasarela y transacciones de pedido"),
        ("K05", "P5", "Cliente / E-commerce", "Tasa de abandono en checkout", "<= 20%", f'{int(m["checkout_abn"])}/{int(m["checkout_ini"])} ({m["k05"]:.2f}%)', m["sem_k05"], "Optimizar pasos de checkout y metodos de pago"),
        ("K06", "P6", "Sistema E-commerce", "Ticket promedio de compra", ">= Q 250", f'Q {m["k06"]:,.2f} ({int(m["ped_monto_ref"])} ped)', m["sem_k06"], "Promover venta cruzada y bundles de hardware"),
        ("K07", "P7", "Almacen / Logistica", "Liquidaciones a tiempo", ">= 95%", f'{int(m["p5_ok"])}/{int(m["p5_venc"])} ({m["k07"]:.2f}%)', m["sem_k07"], "Agilizar emision y liquidacion en <= 60 min"),
        ("K08", "P8", "Almacen / Logistica", "Tiempo medio de empaque", "<= 30 min", f'{m["k08"]:.1f} min ({int(m["p6_emp"])} ped)', m["sem_k08"], "Reforzar personal en estacion de empaque"),
        ("K09", "P9", "Almacen / Logistica", "Cumplimiento de despacho en plazo", ">= 95%", f'{int(m["p7_ok"])}/{int(m["p7_venc"])} ({m["k09"]:.2f}%)', m["sem_k09"], "Reforzar salidas de unidades de transporte"),
        ("K10", "P10", "Almacen / Logistica", "Lead Time Order-to-Dispatch", "<= 4 h", f'{m["k10"]:.2f} h ({int(m["desp_lead_count"])} ped)', m["sem_k10"], "Optimizar ciclo total entre compra y despacho")
    ]
    for kpi, pto, carril, nombre, meta, detalle, sem, accion in kpi_meta_rows:
        color_txt = "VERDE" if sem == 2 else ("AMARILLO" if sem == 1 else "ROJO")
        lines.append(
            f'ecommerce_kpi_semaforo_estado{{kpi="{kpi}",punto="{pto}",carril="{carril}",'
            f'indicador="{nombre}",meta="{meta}",muestra="{detalle}",'
            f'color="{color_txt}",accion_negocio="{accion}"}} {sem}'
        )

    # 6. Telemetría Real de Tech Store MySQL
    portal = read_portal_mysql_metrics()
    if portal:
        lines.append("# HELP techstore_mysql_enlace_activo Enlace activo hacia MySQL Tech Store")
        lines.append("# TYPE techstore_mysql_enlace_activo gauge")
        lines.append(f'techstore_mysql_enlace_activo {portal.get("pulso_mysql_up", 1.0)}')

        if "pulso_ventas_quetzales_total" in portal:
            lines.append("# HELP techstore_ventas_quetzales_total Ventas totales acumuladas de Tech Store (GTQ)")
            lines.append("# TYPE techstore_ventas_quetzales_total gauge")
            lines.append(f'techstore_ventas_quetzales_total {portal["pulso_ventas_quetzales_total"]}')

        if "pulso_pedidos_registrados" in portal:
            lines.append("# HELP techstore_pedidos_total Total de pedidos en MySQL Tech Store")
            lines.append("# TYPE techstore_pedidos_total gauge")
            lines.append(f'techstore_pedidos_total {portal["pulso_pedidos_registrados"]}')

        if "pulso_disponibilidad_stock_porcentaje" in portal:
            lines.append("# HELP techstore_disponibilidad_stock_pct Disponibilidad de stock real en Tech Store (%)")
            lines.append("# TYPE techstore_disponibilidad_stock_pct gauge")
            lines.append(f'techstore_disponibilidad_stock_pct {portal["pulso_disponibilidad_stock_porcentaje"]}')

        if "pulso_productos_sin_stock_total" in portal:
            lines.append("# HELP techstore_productos_sin_stock Total de productos agotados en Tech Store")
            lines.append("# TYPE techstore_productos_sin_stock gauge")
            lines.append(f'techstore_productos_sin_stock {portal["pulso_productos_sin_stock_total"]}')

    lines.append("# HELP ecommerce_exporter_scrapes_total Total de lecturas realizadas por Prometheus")
    lines.append("# TYPE ecommerce_exporter_scrapes_total counter")
    lines.append(f'ecommerce_exporter_scrapes_total {STATE["scrapes_total"]}')

    return "\n".join(lines) + "\n"


def render_control_panel_html():
    m = compute_kpis(STATE["custom_data"])
    active_key = STATE["active_scenario"]

    def badge(sem):
        if sem == 2:
            return '<span style="background:#16a34a;color:#fff;padding:4px 10px;border-radius:999px;font-weight:700;font-size:12px;">🟢 VERDE</span>'
        if sem == 1:
            return '<span style="background:#d97706;color:#fff;padding:4px 10px;border-radius:999px;font-weight:700;font-size:12px;">🟡 AMARILLO</span>'
        return '<span style="background:#dc2626;color:#fff;padding:4px 10px;border-radius:999px;font-weight:700;font-size:12px;">🔴 ROJO</span>'

    team_cards = ""
    for member in TEAM_MEMBERS:
        team_cards += f"""
        <div style="background:#fff;border:1px solid #dce4ec;border-top:4px solid #2563eb;border-radius:10px;padding:14px;box-shadow:0 1px 3px rgba(0,0,0,0.05);">
            <div style="font-weight:800;color:#0f172a;font-size:15px;">{member["nombre"]}</div>
            <div style="color:#2563eb;font-weight:700;font-size:13px;margin:3px 0;">Carné: {member["carne"]} · {member["rol"]}</div>
            <div style="font-size:12px;color:#475569;margin-bottom:8px;">{member["descripcion"]}</div>
            <div style="background:#f1f5f9;padding:6px 10px;border-radius:6px;font-size:12px;">
                <strong>Usuario Grafana:</strong> <code>{member["usuario"]}</code> | <strong>Clave:</strong> <code>Telematica2026*</code> ({member["rol_grafana"]})
            </div>
        </div>
        """

    scenario_buttons = ""
    for key, sc in SCENARIOS.items():
        is_active = (key == active_key)
        border = "2px solid #2563eb" if is_active else "1px solid #cbd5e1"
        bg = "#eff6ff" if is_active else "#ffffff"
        scenario_buttons += f"""
        <form method="POST" action="/scenario" style="margin:0;">
            <input type="hidden" name="scenario" value="{key}">
            <button type="submit" style="width:100%;text-align:left;padding:12px 14px;border:{border};background:{bg};border-radius:10px;cursor:pointer;transition:background 0.2s;">
                <div style="font-weight:800;color:#0f172a;font-size:14px;">{"✅ " if is_active else ""}{sc["nombre"]}</div>
                <div style="font-size:12px;color:#475569;margin-top:4px;">{sc["descripcion"]}</div>
            </button>
        </form>
        """

    return f"""<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="utf-8">
    <title>Exportador Prometheus Tech Store | Grupo #3 Telemática</title>
    <style>
        body {{ font-family: -apple-system, BlinkMacSystemFont, "Segoe UI", Roboto, Arial, sans-serif; background: #f8fafc; color: #0f172a; margin: 0; padding: 0; }}
        .header {{ background: #ffffff; border-bottom: 1px solid #e2e8f0; padding: 18px 32px; display:flex; justify-content:space-between; align-items:center; flex-wrap:wrap; gap:16px; box-shadow: 0 1px 3px rgba(0,0,0,0.04); }}
        .container {{ max-width: 1280px; margin: 24px auto; padding: 0 20px; }}
        .btn-link {{ background:#2563eb; color:#fff; text-decoration:none; padding:8px 14px; border-radius:6px; font-weight:600; font-size:13px; display:inline-block; }}
        .btn-link.sec {{ background:#f1f5f9; color:#0f172a; border:1px solid #cbd5e1; }}
        table {{ width:100%; border-collapse:collapse; background:#fff; border-radius:10px; overflow:hidden; box-shadow:0 1px 3px rgba(0,0,0,0.05); border:1px solid #e2e8f0; }}
        th {{ background:#f1f5f9; color:#334155; text-align:left; padding:11px 14px; font-size:12.5px; font-weight:700; text-transform:uppercase; letter-spacing:0.5px; border-bottom:1px solid #cbd5e1; }}
        td {{ padding:11px 14px; border-bottom:1px solid #f1f5f9; font-size:13px; }}
    </style>
</head>
<body>
    <div class="header">
        <div>
            <div style="font-size:12px;text-transform:uppercase;letter-spacing:1px;color:#2563eb;font-weight:700;">Introducción a la Telemática · Grupo #3</div>
            <h1 style="margin:4px 0 0 0;font-size:22px;color:#0f172a;">Tech Store — Exportador Prometheus & Telemetría K01–K10</h1>
        </div>
        <div style="display:flex;gap:10px;flex-wrap:wrap;">
            <a class="btn-link" href="http://localhost:3000/d/portal-computo-mysql-g3" target="_blank">💻 Tablero Tech Store en Grafana (3000)</a>
            <a class="btn-link sec" href="http://localhost:8085/tienda" target="_blank">🛒 Ver Tienda en Línea (8085)</a>
            <a class="btn-link sec" href="http://localhost:9090" target="_blank">🔥 Prometheus (9090)</a>
            <a class="btn-link sec" href="/metrics" target="_blank">📄 Endpoint /metrics</a>
        </div>
    </div>
    <div class="container">
        <h2 style="color:#0f172a;margin-bottom:12px;font-size:18px;">👥 Integrantes del Grupo #3</h2>
        <div style="display:grid;grid-template-columns:repeat(auto-fit,minmax(280px,1fr));gap:14px;margin-bottom:26px;">
            {team_cards}
        </div>

        <h2 style="color:#0f172a;margin-bottom:12px;font-size:18px;">🎛️ Selector de Escenarios en Vivo (Alimenta Prometheus y Grafana cada 5s)</h2>
        <div style="display:grid;grid-template-columns:repeat(auto-fit,minmax(280px,1fr));gap:12px;margin-bottom:26px;">
            {scenario_buttons}
        </div>

        <h2 style="color:#0f172a;margin-bottom:12px;font-size:18px;">🚦 Estado Actual de los 10 KPIs de Negocio (K01 a K10)</h2>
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
            <tbody>
                <tr>
                    <td><strong>K01</strong></td>
                    <td><strong>Volumen diario de solicitudes</strong></td>
                    <td>N° solicitudes registradas / día</td>
                    <td>&ge; 100</td>
                    <td><strong>{int(m["k01"])}</strong></td>
                    <td>{badge(m["sem_k01"])}</td>
                </tr>
                <tr>
                    <td><strong>K02</strong></td>
                    <td><strong>Calidad de datos del cliente</strong></td>
                    <td>(Válidas / Evaluadas) × 100</td>
                    <td>&ge; 98%</td>
                    <td><strong>{m["k02"]:.2f}%</strong></td>
                    <td>{badge(m["sem_k02"])}</td>
                </tr>
                <tr>
                    <td><strong>K03</strong></td>
                    <td><strong>Disponibilidad de stock</strong></td>
                    <td>(Con stock / Válidas) × 100</td>
                    <td>&ge; 97%</td>
                    <td><strong>{m["k03"]:.2f}%</strong></td>
                    <td>{badge(m["sem_k03"])}</td>
                </tr>
                <tr>
                    <td><strong>K04</strong></td>
                    <td><strong>Efectividad de creación de pedidos</strong></td>
                    <td>(Pedidos creados / Elegibles) × 100</td>
                    <td>&ge; 99%</td>
                    <td><strong>{m["k04"]:.2f}%</strong></td>
                    <td>{badge(m["sem_k04"])}</td>
                </tr>
                <tr>
                    <td><strong>K05</strong></td>
                    <td><strong>Tasa de abandono en checkout (Nuevo)</strong></td>
                    <td>(Abandonados / Iniciados) × 100</td>
                    <td>&le; 20%</td>
                    <td><strong>{m["k05"]:.2f}%</strong></td>
                    <td>{badge(m["sem_k05"])}</td>
                </tr>
                <tr>
                    <td><strong>K06</strong></td>
                    <td><strong>Ticket promedio de compra (Nuevo)</strong></td>
                    <td>Monto facturado / Pedidos creados</td>
                    <td>&ge; Q 250</td>
                    <td><strong>Q {m["k06"]:,.2f}</strong></td>
                    <td>{badge(m["sem_k06"])}</td>
                </tr>
                <tr>
                    <td><strong>K07</strong></td>
                    <td><strong>Liquidaciones a tiempo</strong></td>
                    <td>(En &le; 60 min / Vencidos) × 100</td>
                    <td>&ge; 95%</td>
                    <td><strong>{m["k07"]:.2f}%</strong></td>
                    <td>{badge(m["sem_k07"])}</td>
                </tr>
                <tr>
                    <td><strong>K08</strong></td>
                    <td><strong>Tiempo medio de empaque</strong></td>
                    <td>&sum; minutos / Empacados</td>
                    <td>&le; 30 min</td>
                    <td><strong>{m["k08"]:.1f} min</strong></td>
                    <td>{badge(m["sem_k08"])}</td>
                </tr>
                <tr>
                    <td><strong>K09</strong></td>
                    <td><strong>Cumplimiento de despacho en plazo</strong></td>
                    <td>(Despachados &le; 8 h / Total) × 100</td>
                    <td>&ge; 95%</td>
                    <td><strong>{m["k09"]:.2f}%</strong></td>
                    <td>{badge(m["sem_k09"])}</td>
                </tr>
                <tr>
                    <td><strong>K10</strong></td>
                    <td><strong>Lead Time Order-to-Dispatch (Nuevo)</strong></td>
                    <td>&sum; horas total / Despachados</td>
                    <td>&le; 4 h</td>
                    <td><strong>{m["k10"]:.2f} h</strong></td>
                    <td>{badge(m["sem_k10"])}</td>
                </tr>
            </tbody>
        </table>
    </div>
</body>
</html>"""


class ExporterHandler(BaseHTTPRequestHandler):
    def log_message(self, format, *args):
        pass

    def do_GET(self):
        parsed = urllib.parse.urlparse(self.path)
        if parsed.path == "/metrics":
            body = generate_prometheus_metrics().encode("utf-8")
            self.send_response(200)
            self.send_header("Content-Type", "text/plain; version=0.0.4; charset=utf-8")
            self.send_header("Content-Length", str(len(body)))
            self.end_headers()
            self.wfile.write(body)
        elif parsed.path == "/api/status":
            body = json.dumps({
                "scenario": STATE["active_scenario"],
                "metrics": compute_kpis(STATE["custom_data"]),
                "team": TEAM_MEMBERS
            }, ensure_ascii=False).encode("utf-8")
            self.send_response(200)
            self.send_header("Content-Type", "application/json; charset=utf-8")
            self.send_header("Content-Length", str(len(body)))
            self.end_headers()
            self.wfile.write(body)
        else:
            body = render_control_panel_html().encode("utf-8")
            self.send_response(200)
            self.send_header("Content-Type", "text/html; charset=utf-8")
            self.send_header("Content-Length", str(len(body)))
            self.end_headers()
            self.wfile.write(body)

    def do_POST(self):
        parsed = urllib.parse.urlparse(self.path)
        length = int(self.headers.get("Content-Length", "0"))
        raw_body = self.rfile.read(length).decode("utf-8") if length > 0 else ""
        params = urllib.parse.parse_qs(raw_body)

        if parsed.path == "/api/benchmark":
            try:
                payload = json.loads(raw_body) if raw_body else {}
                deltas = payload.get("deltas", {})
                cd = STATE["custom_data"]
                for k, v in deltas.items():
                    if k in cd:
                        cd[k] = max(0.0, float(cd[k]) + float(v))
                STATE["active_scenario"] = "caso_demostrativo"
                out = json.dumps({"ok": True, "metrics": compute_kpis(cd)}, ensure_ascii=False).encode("utf-8")
                self.send_response(200)
                self.send_header("Content-Type", "application/json; charset=utf-8")
                self.send_header("Content-Length", str(len(out)))
                self.end_headers()
                self.wfile.write(out)
                return
            except Exception as ex:
                err = json.dumps({"ok": False, "error": str(ex)}).encode("utf-8")
                self.send_response(500)
                self.send_header("Content-Type", "application/json; charset=utf-8")
                self.send_header("Content-Length", str(len(err)))
                self.end_headers()
                self.wfile.write(err)
                return

        if parsed.path == "/api/reset":
            STATE["active_scenario"] = "caso_demostrativo"
            STATE["custom_data"] = dict(SCENARIOS["caso_demostrativo"])
            out = json.dumps({"ok": True, "metrics": compute_kpis(STATE["custom_data"])}, ensure_ascii=False).encode("utf-8")
            self.send_response(200)
            self.send_header("Content-Type", "application/json; charset=utf-8")
            self.send_header("Content-Length", str(len(out)))
            self.end_headers()
            self.wfile.write(out)
            return

        if parsed.path == "/scenario":
            sc_name = params.get("scenario", ["caso_demostrativo"])[0]
            if sc_name in SCENARIOS:
                STATE["active_scenario"] = sc_name
                STATE["custom_data"] = dict(SCENARIOS[sc_name])

        self.send_response(303)
        self.send_header("Location", "/")
        self.end_headers()


def run_grafana_provisioning_async():
    try:
        setup_path = "/app/setup_users.py"
        if os.path.exists(setup_path):
            import runpy
            runpy.run_path(setup_path, run_name="__main__")
    except Exception as e:
        print(f"[Grupo #3 Exporter] Aviso en aprovisionamiento Grafana: {e}")


if __name__ == "__main__":
    threading.Thread(target=run_grafana_provisioning_async, daemon=True).start()
    server = ThreadingHTTPServer(("0.0.0.0", PORT), ExporterHandler)
    print(f"[Grupo #3 Exporter] Escuchando en http://0.0.0.0:{PORT} (/metrics y panel web K01-K10)")
    server.serve_forever()
