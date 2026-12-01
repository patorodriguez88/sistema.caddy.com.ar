-- =====================================================================================================
-- Envíos pendientes con el teléfono de la ficha en vez del que mandó el remitente (1/12/2026)
--
-- Hasta el fix 41375a62, al aceptar la Preventa se copiaba Clientes.Celular de la ficha al envío
-- (TransClientes.TelefonoDestino) e ignoraba el teléfono que venía en el pedido (PreVenta.Celular/Telefono).
-- Caso: envíos de Momentos con el celular de operaciones de Misas (351 355-1999).
--
-- Corrige SOLO envíos vivos (no entregados, no devueltos, no eliminados) desde el 1/10/2026, cuando el
-- pedido trajo un teléfono y es distinto. Se comparan los últimos 6 dígitos: el mismo número escrito
-- "54 351...", "0351 15..." o "351..." no cuenta como distinto (con 10 dígitos el 0/15 daba falsos positivos). También pasa el teléfono a Ventas.Celular del mismo pedido.
--
-- Correr por pasos en phpMyAdmin: 1 (mirar), 2 (backup), 3 (corregir), 4 (control).
-- Primero en dinter6_triangularcopia (sandbox) y después en dinter6_triangular (producción).
-- =====================================================================================================


-- ---------- 1. VISTA PREVIA: qué se va a cambiar ----------
SELECT tc.id, tc.Fecha, tc.RazonSocial AS Remitente, tc.ClienteDestino, tc.CodigoSeguimiento,
       tc.TelefonoDestino AS TelefonoActual, pv.TelPedido AS TelefonoNuevo, tc.Recorrido, tc.Retirado
FROM TransClientes tc
JOIN (
    -- Mismo criterio que AgregarRepoVentaWeb.php: Celular si tiene 8+ dígitos, si no Telefono ("S/N" no cuenta)
    SELECT p.CodigoSeguimiento,
           TRIM(IF(LENGTH(REGEXP_REPLACE(COALESCE(p.Celular,''), '[^0-9]', '')) >= 8, p.Celular, p.Telefono)) AS TelPedido
    FROM PreVenta p
    JOIN (SELECT CodigoSeguimiento, MAX(id) AS id FROM PreVenta
          WHERE CodigoSeguimiento <> ''
            AND (LENGTH(REGEXP_REPLACE(COALESCE(Celular,''), '[^0-9]', '')) >= 8
                 OR LENGTH(REGEXP_REPLACE(COALESCE(Telefono,''), '[^0-9]', '')) >= 8)
          GROUP BY CodigoSeguimiento) u ON u.id = p.id
) pv ON pv.CodigoSeguimiento = tc.CodigoSeguimiento
WHERE tc.Eliminado = 0 AND tc.Entregado = 0 AND tc.Devuelto = 0
  AND tc.Fecha >= '2026-10-01'
  AND RIGHT(REGEXP_REPLACE(pv.TelPedido, '[^0-9]', ''), 6) <> RIGHT(REGEXP_REPLACE(COALESCE(tc.TelefonoDestino,''), '[^0-9]', ''), 6)
ORDER BY tc.Fecha, tc.id;

-- Aparte, SOLO PARA MIRAR: envíos vivos donde el propio pedido trae el celular de Misas. Estos no se
-- pueden corregir desde acá (el dato malo viene de origen): hay que pedirle a Misas el teléfono real.
SELECT tc.id, tc.Fecha, tc.RazonSocial AS Remitente, tc.ClienteDestino, tc.CodigoSeguimiento, tc.TelefonoDestino
FROM TransClientes tc
WHERE tc.Eliminado = 0 AND tc.Entregado = 0 AND tc.Devuelto = 0
  AND tc.Fecha >= '2026-10-01'
  AND RIGHT(REGEXP_REPLACE(COALESCE(tc.TelefonoDestino,''), '[^0-9]', ''), 10) = '3513551999'
ORDER BY tc.Fecha, tc.id;


-- ---------- 2. BACKUP de lo que se va a tocar ----------
CREATE TABLE bk_20261201_telefono_destino AS
SELECT tc.id AS idTransClientes, tc.CodigoSeguimiento, tc.TelefonoDestino AS TelefonoAnterior, pv.TelPedido AS TelefonoNuevo
FROM TransClientes tc
JOIN (
    -- Mismo criterio que AgregarRepoVentaWeb.php: Celular si tiene 8+ dígitos, si no Telefono ("S/N" no cuenta)
    SELECT p.CodigoSeguimiento,
           TRIM(IF(LENGTH(REGEXP_REPLACE(COALESCE(p.Celular,''), '[^0-9]', '')) >= 8, p.Celular, p.Telefono)) AS TelPedido
    FROM PreVenta p
    JOIN (SELECT CodigoSeguimiento, MAX(id) AS id FROM PreVenta
          WHERE CodigoSeguimiento <> ''
            AND (LENGTH(REGEXP_REPLACE(COALESCE(Celular,''), '[^0-9]', '')) >= 8
                 OR LENGTH(REGEXP_REPLACE(COALESCE(Telefono,''), '[^0-9]', '')) >= 8)
          GROUP BY CodigoSeguimiento) u ON u.id = p.id
) pv ON pv.CodigoSeguimiento = tc.CodigoSeguimiento
WHERE tc.Eliminado = 0 AND tc.Entregado = 0 AND tc.Devuelto = 0
  AND tc.Fecha >= '2026-10-01'
  AND RIGHT(REGEXP_REPLACE(pv.TelPedido, '[^0-9]', ''), 6) <> RIGHT(REGEXP_REPLACE(COALESCE(tc.TelefonoDestino,''), '[^0-9]', ''), 6);

SELECT COUNT(*) AS filas_en_backup FROM bk_20261201_telefono_destino;   -- tiene que dar lo mismo que el paso 1


-- ---------- 3. CORRECCIÓN (solo lo que quedó en el backup) ----------
UPDATE TransClientes tc
JOIN bk_20261201_telefono_destino b ON b.idTransClientes = tc.id
SET tc.TelefonoDestino = b.TelefonoNuevo
WHERE tc.Entregado = 0 AND tc.Devuelto = 0 AND tc.Eliminado = 0;

UPDATE Ventas v
JOIN bk_20261201_telefono_destino b ON b.CodigoSeguimiento = v.NumPedido
SET v.Celular = b.TelefonoNuevo
WHERE v.Eliminado = 0;


-- ---------- 4. CONTROL: tiene que dar 0 ----------
SELECT COUNT(*) AS pendientes_sin_corregir
FROM TransClientes tc
JOIN bk_20261201_telefono_destino b ON b.idTransClientes = tc.id
WHERE tc.Entregado = 0 AND tc.Devuelto = 0 AND tc.Eliminado = 0
  AND tc.TelefonoDestino <> b.TelefonoNuevo;


-- ---------- VOLVER ATRÁS (solo si hiciera falta) ----------
-- UPDATE TransClientes tc JOIN bk_20261201_telefono_destino b ON b.idTransClientes = tc.id
--   SET tc.TelefonoDestino = b.TelefonoAnterior;
-- (Ventas.Celular quedaba igual a TransClientes.TelefonoDestino: mismo valor anterior)
-- UPDATE Ventas v JOIN bk_20261201_telefono_destino b ON b.CodigoSeguimiento = v.NumPedido
--   SET v.Celular = b.TelefonoAnterior WHERE v.Eliminado = 0;
