-- =====================================================================
--  Módulo Sala de Mando — gemelo digital 3D cinematográfico de Querétaro.
--  Solo LEE (delegaciones_geo, matriz cruzada, electoral, qrobici remoto).
--  No crea tablas. Idempotente.
-- =====================================================================
SET NAMES utf8mb4;
USE portal_qro;

INSERT INTO modulos (clave, nombre, descripcion, icono, ruta, color, orden)
VALUES ('salademando', 'Sala de Mando',
        'Gemelo digital 3D de la ciudad · delegaciones en relieve + viajes Qrobici en vivo',
        'technology-3', 'modules/salademando/index.php', '#0b1733', 1)
ON DUPLICATE KEY UPDATE
  nombre = VALUES(nombre), descripcion = VALUES(descripcion), icono = VALUES(icono),
  ruta = VALUES(ruta), color = VALUES(color), orden = VALUES(orden);
