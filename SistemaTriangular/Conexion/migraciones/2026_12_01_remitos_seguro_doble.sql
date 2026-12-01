-- =====================================================================================================
-- Remitos SIN FACTURAR con el valor declarado cobrado de más (1/12/2026)
--
-- Hasta el fix e405651a (main) / 17a96257 (develop), ConfirmarVenta.php sumaba al remito TODAS las líneas del
-- carrito, también las eliminadas. Al cambiar el valor declarado antes de confirmar, sure.php marca la línea
-- vieja Eliminado=1 y agrega otra → el seguro entraba dos veces en TransClientes.Debe y en Ctasctes.Debe.
--
-- Corrige SOLO remitos de 2026 que:
--   - no están facturados (los facturados van por nota de crédito, no se tocan acá);
--   - tienen como líneas eliminadas únicamente VALOR DECLARADO (Codigo 0000000164);
--   - su Debe es exactamente líneas vivas + líneas eliminadas (la huella de este bug) y distinto de las vivas.
-- El Debe pasa a ser la suma de las líneas vivas, en TransClientes y en su REMITO de Ctasctes (sin factura).
--
-- Correr por pasos en phpMyAdmin: 1 (mirar), 2 (backup), 3 (corregir), 4 (control).
-- Primero en dinter6_triangularcopia (sandbox) y después en dinter6_triangular (producción).
-- =====================================================================================================


-- ---------- 1. VISTA PREVIA ----------
SELECT t.id, t.Fecha, t.RazonSocial, t.CodigoSeguimiento, t.NumeroComprobante,
       t.Debe AS DebeActual, ROUND(v.vivo, 2) AS DebeCorrecto, ROUND(t.Debe - v.vivo, 2) AS DeMas,
       c.id AS idCtasctes, c.Debe AS DebeCtacte
FROM TransClientes t
JOIN (SELECT NumPedido,
             SUM(IF(Eliminado = 0, Total, 0)) AS vivo,
             SUM(IF(Eliminado = 1, Total, 0)) AS borrado,
             SUM(Eliminado = 1) AS borradas,
             SUM(Eliminado = 1 AND Codigo <> '0000000164') AS borradas_otras
      FROM Ventas WHERE FechaPedido >= '2026-01-01' GROUP BY NumPedido) v ON v.NumPedido = t.CodigoSeguimiento
LEFT JOIN Ctasctes c ON c.idTransClientes = t.id AND c.Eliminado = 0 AND c.TipoDeComprobante = 'REMITO'
                     AND IFNULL(c.idIvaVentas, 0) = 0 AND ABS(c.Debe - t.Debe) < 0.01
WHERE t.Eliminado = 0 AND t.TipoDeComprobante = 'Remito' AND t.Fecha >= '2026-01-01'
  AND IFNULL(t.Facturado, 0) = 0
  AND v.borradas > 0 AND v.borradas_otras = 0
  AND ABS(t.Debe - (v.vivo + v.borrado)) < 0.01
  AND ABS(t.Debe - v.vivo) >= 0.01
ORDER BY t.Fecha, t.id;


-- ---------- 2. BACKUP ----------
CREATE TABLE bk_20261201_remitos_seguro_doble AS
SELECT t.id AS idTransClientes, t.CodigoSeguimiento, t.Debe AS DebeAnterior, ROUND(v.vivo, 2) AS DebeNuevo,
       c.id AS idCtasctes, c.Debe AS DebeCtacteAnterior
FROM TransClientes t
JOIN (SELECT NumPedido,
             SUM(IF(Eliminado = 0, Total, 0)) AS vivo,
             SUM(IF(Eliminado = 1, Total, 0)) AS borrado,
             SUM(Eliminado = 1) AS borradas,
             SUM(Eliminado = 1 AND Codigo <> '0000000164') AS borradas_otras
      FROM Ventas WHERE FechaPedido >= '2026-01-01' GROUP BY NumPedido) v ON v.NumPedido = t.CodigoSeguimiento
LEFT JOIN Ctasctes c ON c.idTransClientes = t.id AND c.Eliminado = 0 AND c.TipoDeComprobante = 'REMITO'
                     AND IFNULL(c.idIvaVentas, 0) = 0 AND ABS(c.Debe - t.Debe) < 0.01
WHERE t.Eliminado = 0 AND t.TipoDeComprobante = 'Remito' AND t.Fecha >= '2026-01-01'
  AND IFNULL(t.Facturado, 0) = 0
  AND v.borradas > 0 AND v.borradas_otras = 0
  AND ABS(t.Debe - (v.vivo + v.borrado)) < 0.01
  AND ABS(t.Debe - v.vivo) >= 0.01;

SELECT COUNT(*) AS filas, SUM(idCtasctes IS NULL) AS sin_ctacte, ROUND(SUM(DebeAnterior - DebeNuevo), 2) AS total_de_mas
FROM bk_20261201_remitos_seguro_doble;   -- filas = las del paso 1; sin_ctacte debería ser 0


-- ---------- 3. CORRECCIÓN ----------
-- Repite las condiciones (sin facturar, Debe sin cambios desde el backup) por si algo se facturó en el medio.
UPDATE TransClientes t
JOIN bk_20261201_remitos_seguro_doble b ON b.idTransClientes = t.id
SET t.Debe = b.DebeNuevo
WHERE t.Eliminado = 0 AND IFNULL(t.Facturado, 0) = 0 AND ABS(t.Debe - b.DebeAnterior) < 0.01;

UPDATE Ctasctes c
JOIN bk_20261201_remitos_seguro_doble b ON b.idCtasctes = c.id
SET c.Debe = b.DebeNuevo
WHERE c.Eliminado = 0 AND IFNULL(c.idIvaVentas, 0) = 0 AND ABS(c.Debe - b.DebeCtacteAnterior) < 0.01;


-- ---------- 4. CONTROL: las dos columnas tienen que dar 0 ----------
SELECT SUM(ABS(t.Debe - b.DebeNuevo) >= 0.01) AS remitos_sin_corregir,
       SUM(b.idCtasctes IS NOT NULL AND ABS(c.Debe - b.DebeNuevo) >= 0.01) AS ctactes_sin_corregir
FROM bk_20261201_remitos_seguro_doble b
JOIN TransClientes t ON t.id = b.idTransClientes
LEFT JOIN Ctasctes c ON c.id = b.idCtasctes;


-- ---------- VOLVER ATRÁS (solo si hiciera falta) ----------
-- UPDATE TransClientes t JOIN bk_20261201_remitos_seguro_doble b ON b.idTransClientes = t.id SET t.Debe = b.DebeAnterior;
-- UPDATE Ctasctes c JOIN bk_20261201_remitos_seguro_doble b ON b.idCtasctes = c.id SET c.Debe = b.DebeCtacteAnterior;
