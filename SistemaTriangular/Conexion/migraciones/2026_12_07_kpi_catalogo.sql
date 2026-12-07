-- =====================================================================================================
-- Catálogo único de indicadores (KPI) de Caddy TMS y WePoint WMS (7/12/2026)
--
-- Un solo lugar con la sigla, el nombre, la fórmula, el objetivo y los límites del semáforo de cada indicador.
-- Lo leen la pantalla Home → Indicadores (cálculo y semáforo) y, más adelante, el CRM y WePoint.
-- Siglas y decisiones: doc "Indicadores Caddy TMS y WePoint WMS" + tarea de Asana 1217080387846384.
--
-- Semáforo: Sentido 'mayor' (más es mejor) → verde si valor >= Verde, amarillo si >= Amarillo, si no rojo.
--           Sentido 'menor' (menos es mejor) → verde si valor <= Verde, amarillo si <= Amarillo, si no rojo.
--           Sin límites (NULL) → se muestra el valor sin color (indicadores "según operación").
-- Estado 'activo' = se calcula hoy; 'pendiente' = falta registrar el dato (Etapa 2) o es de WMS (Etapa 3).
--
-- Correr en las dos bases (develop → dinter6_triangularcopia, main → dinter6_triangular).
-- =====================================================================================================

CREATE TABLE IF NOT EXISTS kpi_catalogo (
    id          INT AUTO_INCREMENT PRIMARY KEY,
    Sigla       VARCHAR(10)  NOT NULL,
    Nombre      VARCHAR(80)  NOT NULL,
    NombreEn    VARCHAR(80)  NULL,
    Formula     VARCHAR(255) NOT NULL,
    Unidad      ENUM('%', '$', 'num', 'km', 'h') NOT NULL DEFAULT '%',
    Sentido     ENUM('mayor', 'menor') NOT NULL DEFAULT 'mayor',
    Objetivo    VARCHAR(40)  NULL COMMENT 'texto para mostrar: "≥ 95%", "Bajar mes a mes"',
    Verde       DECIMAL(12, 2) NULL,
    Amarillo    DECIMAL(12, 2) NULL,
    Duenio      VARCHAR(80)  NULL,
    Sistema     ENUM('TMS', 'WMS') NOT NULL DEFAULT 'TMS',
    Grupo       VARCHAR(40)  NOT NULL DEFAULT 'Entregas',
    Estado      ENUM('activo', 'pendiente') NOT NULL DEFAULT 'activo',
    Nota        VARCHAR(255) NULL COMMENT 'qué falta para calcularlo, o una aclaración',
    Orden       INT NOT NULL DEFAULT 0,
    Actualizado DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    ActualizadoPor VARCHAR(60) NULL,
    UNIQUE KEY uk_sigla (Sigla)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

INSERT IGNORE INTO kpi_catalogo (Orden, Sistema, Grupo, Sigla, Nombre, NombreEn, Formula, Unidad, Sentido, Objetivo, Verde, Amarillo, Duenio, Estado, Nota) VALUES
(10, 'TMS', 'Entregas', 'FDR',  'Entregas fallidas', 'Failed Delivery Rate', 'Visitas no concretadas / visitas totales × 100', '%', 'menor', '≤ 2%', 2, 5, 'Ruteo y Coordinación', 'activo', NULL),
(20, 'TMS', 'Entregas', 'OTD',  'Entregas a tiempo', 'On Time Delivery', 'Entregas hasta la fecha prometida / entregas con fecha prometida × 100', '%', 'mayor', '≥ 95%', 95, 90, 'Ruteo y Coordinación', 'activo', 'Solo cuenta envíos con fecha prometida cargada (Etapa 2: en todos)'),
(30, 'TMS', 'Entregas', 'OTIF', 'A tiempo y completo', 'On Time In Full', 'Envíos entregados a tiempo con todos sus bultos / envíos × 100', '%', 'mayor', '≥ 95%', 95, 90, 'Micaela', 'pendiente', 'Etapa 2: registrar bultos entregados contra enviados'),
(40, 'TMS', 'Rutas', 'PPC',  'Cumplimiento del plan', 'Plan Compliance', 'Rutas que salen hasta las 15:30 / rutas × 100', '%', 'mayor', '≥ 95%', 95, 85, 'Ruteo y Coordinación', 'activo', 'Por ahora: salida hasta las 15:30. Etapa 2: hora programada por recorrido (Dinter) y "entrega todo lo asignado sin reasignar"'),
(50, 'TMS', 'Rutas', 'RP',   'Productividad por ruta', 'Route Productivity', 'Envíos entregados / rutas hechas', 'num', 'mayor', 'Según operación', NULL, NULL, 'Ruteo', 'activo', NULL),
(60, 'TMS', 'Rutas', 'KPE',  'Km por entrega', 'Kilometers Per Delivery', 'Km recorridos / envíos entregados', 'km', 'menor', 'Bajar mes a mes', NULL, NULL, 'Ruteo', 'activo', NULL),
(70, 'TMS', 'Rutas', 'DPH',  'Entregas por hora', 'Deliveries Per Hour', 'Entregas / horas en ruta (salida a regreso)', 'num', 'mayor', 'Según operación', NULL, NULL, 'Ruteo', 'activo', NULL),
(80, 'TMS', 'Rutas', 'VUR',  'Uso de capacidad del vehículo', 'Vehicle Utilization Rate', 'Capacidad usada / capacidad disponible × 100', '%', 'mayor', '≥ 80%', 80, 70, 'Ruteo', 'pendiente', 'Etapa 2: medidas o bultos por envío y capacidad por vehículo'),
(90, 'TMS', 'Transportistas externos', 'SC',  'Cumplimiento del transportista', 'Supplier Compliance', 'Servicios entregados / servicios visitados × 100', '%', 'mayor', '≥ 95%', 95, 90, 'Gestión de Externos', 'activo', NULL),
(100,'TMS', 'Transportistas externos', 'IR',  'Incidencias del transportista', 'Incident Rate', 'Servicios con incidencia (no entregado o devuelto) / servicios × 100', '%', 'menor', '≤ 2%', 2, 5, 'Gestión de Externos', 'activo', NULL),
(110,'TMS', 'Transportistas externos', 'CPS', 'Costo por servicio', 'Cost Per Service', 'Costo pagado al transportista / servicios liquidados', '$', 'menor', 'En $, contra la tarifa', NULL, NULL, 'Gestión de Externos', 'activo', NULL),
(120,'TMS', 'Transportistas externos', 'CPO', 'Costo por envío', 'Cost Per Order', 'Costo pagado al transportista / envíos transportados', '$', 'menor', 'En $, contra la tarifa', NULL, NULL, 'Gestión de Externos', 'activo', NULL),
(130,'TMS', 'Transportistas externos', 'DLR', 'Daños y pérdidas', 'Damage & Loss Rate', 'Envíos dañados o perdidos / envíos × 100', '%', 'menor', '≤ 1%', 1, 2, 'Gestión de Externos', 'pendiente', 'Etapa 2: estado o incidencia "Dañado / Extraviado"'),
(210,'WMS', 'Depósito (WePoint)', 'DTS', 'Recepción a stock', 'Dock to Stock', 'Horas desde que llega la mercadería hasta que queda posicionada', 'h', 'menor', '≤ 24 h', 24, 48, 'WePoint', 'pendiente', 'Etapa 3 (WePoint)'),
(220,'WMS', 'Depósito (WePoint)', 'IRA', 'Exactitud de inventario', 'Inventory Record Accuracy', 'Posiciones sin diferencia / posiciones contadas × 100', '%', 'mayor', '≥ 98%', 98, 95, 'WePoint', 'pendiente', 'Etapa 3 (WePoint)'),
(230,'WMS', 'Depósito (WePoint)', 'OPA', 'Exactitud de picking', 'Order Picking Accuracy', 'Pedidos preparados sin error / pedidos preparados × 100', '%', 'mayor', '≥ 99,5%', 99.5, 98, 'WePoint', 'pendiente', 'Etapa 3 (WePoint)'),
(240,'WMS', 'Depósito (WePoint)', 'PPH', 'Productividad de picking', 'Picks Per Hour', 'Líneas preparadas / horas de picking', 'num', 'mayor', 'Según operación', NULL, NULL, 'WePoint', 'pendiente', 'Etapa 3 (WePoint)'),
(250,'WMS', 'Depósito (WePoint)', 'OCT', 'Tiempo de ciclo del pedido', 'Order Cycle Time', 'Horas desde que entra el pedido hasta que sale del depósito', 'h', 'menor', 'Según el corte', NULL, NULL, 'WePoint', 'pendiente', 'Etapa 3 (WePoint)'),
(260,'WMS', 'Depósito (WePoint)', 'OTS', 'Despacho a tiempo', 'On Time Shipping', 'Pedidos despachados antes del corte / pedidos × 100', '%', 'mayor', '≥ 98%', 98, 95, 'WePoint', 'pendiente', 'Etapa 3 (WePoint)'),
(270,'WMS', 'Depósito (WePoint)', 'SUR', 'Ocupación del depósito', 'Storage Utilization Rate', 'Posiciones ocupadas / posiciones disponibles × 100', '%', 'menor', '75–85%', 85, 92, 'WePoint', 'pendiente', 'Etapa 3 (WePoint)');

-- Menú Home > Indicadores: mismos roles que ya ven Panel 1 o Panel Admin.
INSERT INTO usuarios_permisos (nombre, slug, seccion, es_sistema, Eliminado)
SELECT 'Indicadores', 'home_indicadores', 'Home', 0, 0
WHERE NOT EXISTS (SELECT 1 FROM usuarios_permisos WHERE slug = 'home_indicadores');
UPDATE usuarios_permisos SET Eliminado = 0 WHERE slug = 'home_indicadores';
INSERT INTO usuarios_rol_permiso (rol_id, permiso_id)
SELECT DISTINCT rp.rol_id, k.id
FROM usuarios_rol_permiso rp
JOIN usuarios_permisos s ON s.id = rp.permiso_id AND s.slug IN ('home_panel_1', 'home_panel_admin')
JOIN usuarios_permisos k ON k.slug = 'home_indicadores'
WHERE NOT EXISTS (SELECT 1 FROM usuarios_rol_permiso x WHERE x.rol_id = rp.rol_id AND x.permiso_id = k.id);

-- CONTROL
SELECT Sistema, Estado, COUNT(*) FROM kpi_catalogo GROUP BY Sistema, Estado;
SELECT p.slug, COUNT(rp.rol_id) AS roles FROM usuarios_permisos p LEFT JOIN usuarios_rol_permiso rp ON rp.permiso_id = p.id
WHERE p.slug = 'home_indicadores' GROUP BY p.slug;
