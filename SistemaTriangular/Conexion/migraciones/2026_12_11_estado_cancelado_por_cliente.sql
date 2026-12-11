-- ============================================================================
-- Estado "Cancelado por el cliente" en Seguimiento.
-- Generado 2026-12-11.
--
-- Lo graba la API (POST /anular, api.caddy.com.ar/clases/anulacion.class.php) cuando el cliente
-- cancela un envío que ya salió: lo tiene un repartidor en un recorrido en curso o ya tuvo una
-- visita. El envío no se borra: vuelve al depósito (Recorrido 80), el repartidor recibe el aviso en
-- la app y el viaje se cobra.
--
-- Mostrar = 1 (lo ve el destinatario en el seguimiento) y Webhook = 1: cron_webhook_estados se lo
-- avisa a los clientes con webhook de estados (Tienda Nube, Mercado Libre, Wepoint…).
-- Sin avisos por mail/WhatsApp (Notificacion_origen/destino = 0): el que cancela ya lo sabe.
--
-- El texto se copia a Seguimiento.Estado y TransClientes.Estado. Idempotente. Se puede correr antes
-- o después del código (sin la fila, la API registra el estado igual pero sin webhook).
-- ============================================================================

INSERT INTO `Estados` (`Estado`, `Slug`, `Mostrar`, `Visitas`, `Webhook`, `Notificacion_origen`, `Notificacion_destino`)
SELECT 'Cancelado por el cliente', 'cancelled_by_sender', 1, 0, 1, 0, 0
WHERE NOT EXISTS (SELECT 1 FROM `Estados` WHERE `Slug` = 'cancelled_by_sender');

-- Verificación
SELECT id, Estado, Slug, Mostrar, Visitas, Webhook FROM Estados WHERE Slug = 'cancelled_by_sender';
