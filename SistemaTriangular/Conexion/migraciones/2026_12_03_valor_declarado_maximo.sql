-- =====================================================================================================
-- Valor declarado máximo + pantalla Datos → Variables (3/12/2026)
--
-- Admin → Seguros sumaba envíos con valores declarados fuera de escala (errores de carga). Ahora los envíos
-- con valor declarado mayor a ValorDeclaradoMaximo quedan "A revisar" y no se suman. Se cambia desde
-- Datos → Variables.
-- Correr en las dos bases (develop → dinter6_triangularcopia, main → dinter6_triangular).
-- =====================================================================================================

INSERT INTO Variables (Nombre, Valor, Observaciones, Usuario)
SELECT 'ValorDeclaradoMaximo', 5000000,
       'Valor declarado máximo por envío. En Admin → Seguros, los envíos que lo superan quedan "A revisar" y no se suman al total a asegurar. 0 = sin límite.',
       'sistema'
WHERE NOT EXISTS (SELECT 1 FROM Variables WHERE Nombre = 'ValorDeclaradoMaximo');

-- Menú Datos > Variables: mismos roles que ya ven Admin > Seguros.
INSERT INTO usuarios_permisos (nombre, slug, seccion, es_sistema, Eliminado)
SELECT 'Variables', 'datos_variables', 'Datos', 0, 0
WHERE NOT EXISTS (SELECT 1 FROM usuarios_permisos WHERE slug = 'datos_variables');
UPDATE usuarios_permisos SET Eliminado = 0 WHERE slug = 'datos_variables';
INSERT INTO usuarios_rol_permiso (rol_id, permiso_id)
SELECT DISTINCT rp.rol_id, v.id
FROM usuarios_rol_permiso rp
JOIN usuarios_permisos s ON s.id = rp.permiso_id AND s.slug = 'admin_seguros'
JOIN usuarios_permisos v ON v.slug = 'datos_variables'
WHERE NOT EXISTS (SELECT 1 FROM usuarios_rol_permiso x WHERE x.rol_id = rp.rol_id AND x.permiso_id = v.id);

-- CONTROL
SELECT Nombre, Valor FROM Variables WHERE Nombre IN ('ValorDeclaradoMaximo', 'MontoMinimoSeguro');
SELECT p.slug, COUNT(rp.rol_id) AS roles FROM usuarios_permisos p LEFT JOIN usuarios_rol_permiso rp ON rp.permiso_id = p.id
WHERE p.slug IN ('admin_seguros', 'datos_variables') GROUP BY p.slug;
