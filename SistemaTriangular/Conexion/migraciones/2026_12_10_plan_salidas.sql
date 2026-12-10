-- Plan de Salidas (Logística → Plan de Salidas), 10/12/2026.
-- Calendario semanal de salidas: qué recorrido sale cada día de la semana, a qué hora y qué localidades pisa.
-- De acá sale la fecha prometida de cada envío (Etapa 2 de Indicadores: OTIF y OTD) y la hora programada
-- de salida (PPC). Las reglas están en Logistica/Proceso/php/plan_salidas_lib.php:
--   Flex: antes del corte (13:00) el mismo día; después, el día hábil siguiente.
--   Simple a Córdoba Capital: el día hábil siguiente al alta, a cualquier hora.
--   Simple al interior: la próxima salida de un recorrido que pisa la localidad.
--   Sin salida planificada: tope de 72 h.
-- Se corre en dinter6_triangularcopia (sandbox) y, cuando pase a main, en dinter6_triangular.
-- La precarga desde las salidas reales se hace desde la pantalla (botón "Precargar"), no desde acá.

CREATE TABLE IF NOT EXISTS plan_salidas (
  id INT NOT NULL AUTO_INCREMENT,
  Recorrido INT NOT NULL COMMENT 'Recorridos.Numero',
  DiaSemana TINYINT NOT NULL COMMENT '1 = lunes … 7 = domingo',
  HoraSalida TIME NULL COMMENT 'hora programada de salida',
  Activo TINYINT(1) NOT NULL DEFAULT 1,
  Origen VARCHAR(12) NOT NULL DEFAULT 'manual' COMMENT 'precarga | manual',
  Semanas TINYINT NULL COMMENT 'precarga: en cuántas de las 8 semanas salió ese día',
  ActualizadoPor VARCHAR(60) NULL,
  Actualizado DATETIME NULL,
  PRIMARY KEY (id),
  UNIQUE KEY uq_recorrido_dia (Recorrido, DiaSemana)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

CREATE TABLE IF NOT EXISTS plan_salidas_localidades (
  Recorrido INT NOT NULL COMMENT 'Recorridos.Numero',
  idLocalidad INT NOT NULL COMMENT 'Localidades.id',
  Origen VARCHAR(12) NOT NULL DEFAULT 'manual' COMMENT 'precarga | manual',
  Envios INT NULL COMMENT 'precarga: envíos entregados por ese recorrido en esa localidad en 8 semanas',
  ActualizadoPor VARCHAR(60) NULL,
  Actualizado DATETIME NULL,
  PRIMARY KEY (Recorrido, idLocalidad),
  KEY idx_localidad (idLocalidad)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

-- Excepciones por fecha: feriado (no sale nadie), un recorrido que no sale o una salida extra.
CREATE TABLE IF NOT EXISTS plan_salidas_excepciones (
  id INT NOT NULL AUTO_INCREMENT,
  Fecha DATE NOT NULL,
  Tipo VARCHAR(10) NOT NULL COMMENT 'feriado | no_sale | sale',
  Recorrido INT NULL COMMENT 'NULL en feriado',
  HoraSalida TIME NULL,
  Nota VARCHAR(150) NULL,
  Usuario VARCHAR(60) NULL,
  Creado DATETIME NULL,
  PRIMARY KEY (id),
  KEY idx_fecha (Fecha)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

CREATE TABLE IF NOT EXISTS plan_salidas_config (
  Clave VARCHAR(40) NOT NULL,
  Valor VARCHAR(60) NOT NULL,
  Descripcion VARCHAR(200) NULL,
  ActualizadoPor VARCHAR(60) NULL,
  Actualizado DATETIME NULL,
  PRIMARY KEY (Clave)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

INSERT IGNORE INTO plan_salidas_config (Clave, Valor, Descripcion) VALUES
('sabado_habil', '1', 'El sábado cuenta como día de entrega (1) o el día siguiente salta al lunes (0)'),
('corte_flex', '13:00', 'Flex que entra antes de esta hora se promete el mismo día; después, el día hábil siguiente'),
('tope_horas', '72', 'Interior sin salida planificada: fecha prometida = alta + estas horas'),
('interior_mismo_dia', '0', 'Interior: la salida del mismo día del alta cuenta (1) o se toma desde el día siguiente (0)');

-- Menú Logística > Plan de Salidas: mismos roles que ya ven Logística > Recorridos.
INSERT INTO usuarios_permisos (nombre, slug, seccion, es_sistema, Eliminado)
SELECT 'Plan de Salidas', 'logistica_plan_de_salidas', 'Logistica', 0, 0
WHERE NOT EXISTS (SELECT 1 FROM usuarios_permisos WHERE slug = 'logistica_plan_de_salidas');
UPDATE usuarios_permisos SET Eliminado = 0 WHERE slug = 'logistica_plan_de_salidas';
INSERT INTO usuarios_rol_permiso (rol_id, permiso_id)
SELECT DISTINCT rp.rol_id, k.id
FROM usuarios_rol_permiso rp
JOIN usuarios_permisos s ON s.id = rp.permiso_id AND s.slug = 'logistica_recorridos'
JOIN usuarios_permisos k ON k.slug = 'logistica_plan_de_salidas'
WHERE NOT EXISTS (SELECT 1 FROM usuarios_rol_permiso x WHERE x.rol_id = rp.rol_id AND x.permiso_id = k.id);

-- CONTROL
SELECT Clave, Valor FROM plan_salidas_config;
SELECT p.slug, COUNT(rp.rol_id) AS roles FROM usuarios_permisos p LEFT JOIN usuarios_rol_permiso rp ON rp.permiso_id = p.id
WHERE p.slug IN ('logistica_recorridos', 'logistica_plan_de_salidas') GROUP BY p.slug;
