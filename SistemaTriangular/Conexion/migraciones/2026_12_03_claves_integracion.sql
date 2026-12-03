-- =====================================================================================================
-- Claves de integración por cliente (3/12/2026)
--
-- Desde la ficha del cliente (pestaña Integraciones) se genera una clave para que otro sistema
-- (WePoint) cree envíos a nombre del cliente, sin que el cliente tenga que crear usuario y contraseña.
-- La clave vive en usuarios_token igual que los tokens de /auth, pero de ella se guarda solo el
-- SHA-256 (TokenHash), nunca el texto. Cada clave cuelga de un usuario técnico NIVEL=5 del cliente
-- (ACTIVO=0: no puede entrar a plataforma ni al sistema).
--
-- CORRER ANTES de desplegar la API y el sistema (develop → dinter6_triangularcopia, main → dinter6_triangular):
-- la API ya busca TokenHash al validar cualquier token.
-- =====================================================================================================

ALTER TABLE usuarios_token
  ADD COLUMN TokenHash CHAR(64) NULL AFTER Token,
  ADD COLUMN Nombre VARCHAR(60) NULL,
  ADD COLUMN Prefijo VARCHAR(16) NULL,
  ADD COLUMN idCliente INT NULL,
  ADD COLUMN CreadoPor VARCHAR(60) NULL,
  ADD COLUMN AutorizadoPor VARCHAR(120) NULL,
  ADD COLUMN UltimoUso DATETIME NULL,
  ADD COLUMN FechaRevocado DATETIME NULL,
  ADD COLUMN RevocadoPor VARCHAR(60) NULL,
  ADD UNIQUE KEY uk_usuarios_token_hash (TokenHash),
  ADD KEY idx_usuarios_token_token (Token),
  ADD KEY idx_usuarios_token_cliente (idCliente);

-- CONTROL: tienen que aparecer las columnas nuevas
SHOW COLUMNS FROM usuarios_token;
