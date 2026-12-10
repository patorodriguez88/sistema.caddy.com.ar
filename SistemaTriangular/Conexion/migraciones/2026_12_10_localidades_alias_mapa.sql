-- Plan de Salidas, segunda parte (10/12/2026): nombres de localidad que llegan mal y mapa del interior.
-- 1) localidades_alias: un nombre como llega en los envíos ("IIA", "Colón", "Punilla") vinculado a una localidad
--    de Logística → Localidades. Lo usa la fecha prometida (plan_salidas_lib.php → ps_mapa_localidades).
-- 2) Localidades.Lat / Lng: para el mapa del interior. Se completan solas la primera vez que se abre el mapa
--    (Geocoding de Google con la key de servidor).
-- Se corre en dinter6_triangularcopia (sandbox) y, cuando pase a main, en dinter6_triangular.

CREATE TABLE IF NOT EXISTS localidades_alias (
  Alias VARCHAR(80) NOT NULL COMMENT 'nombre normalizado: minúsculas, sin acentos ni signos',
  Texto VARCHAR(120) NOT NULL COMMENT 'cómo llegaba escrito',
  idLocalidad INT NOT NULL COMMENT 'Localidades.id',
  Usuario VARCHAR(60) NULL,
  Creado DATETIME NULL,
  PRIMARY KEY (Alias),
  KEY idx_localidad (idLocalidad)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

ALTER TABLE Localidades
  ADD COLUMN IF NOT EXISTS Lat DECIMAL(10,7) NULL,
  ADD COLUMN IF NOT EXISTS Lng DECIMAL(10,7) NULL;

-- CONTROL
SELECT COUNT(*) AS alias FROM localidades_alias;
SELECT COUNT(*) AS localidades, SUM(Lat IS NOT NULL) AS con_coordenadas FROM Localidades;
