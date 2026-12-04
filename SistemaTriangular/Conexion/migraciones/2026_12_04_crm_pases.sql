-- =====================================================================================================
-- CRM en su propio dominio: pases de un solo uso para entrar desde el sistema (4/12/2026)
--
-- El botón "CRM" del sistema (SistemaTriangular/crm_pase.php) genera un pase al azar, guarda su SHA-256 acá
-- (vence en 60 segundos) y manda al CRM a /entrar.php?pase=...; el CRM lo canjea una sola vez y abre su sesión.
-- Correr en las dos bases (dinter6_triangularcopia y dinter6_triangular) antes del deploy.
-- =====================================================================================================

CREATE TABLE IF NOT EXISTS crm_pases (
    Hash        CHAR(64) NOT NULL PRIMARY KEY,
    idUsuario   INT NOT NULL,
    Creado      DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    Expira      DATETIME NOT NULL,
    Usado       DATETIME NULL,
    KEY idx_expira (Expira)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- CONTROL
SHOW COLUMNS FROM crm_pases;
