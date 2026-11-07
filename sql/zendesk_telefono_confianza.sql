-- Grado de confianza del teléfono extraído del texto del ticket.
--   3 = alta  (palabra de contacto cerca, o prefijo de país +52)
--   2 = media (10 dígitos corridos, sin separadores ni otra pista)
--   1 = baja  (reconstruido de una ristra con separadores, sin más contexto)
--   NULL      (teléfono tal cual lo mandó Zendesk, no lo extrajimos nosotros)
-- Lo llena zd_extraer_telefono_detalle() en el import en vivo y el backfill.
-- Idempotente: solo agrega la columna si no existe.
SET @ddl := IF(
  (SELECT COUNT(*) FROM information_schema.COLUMNS
     WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'tickets'
       AND COLUMN_NAME = 'zd_telefono_confianza') = 0,
  'ALTER TABLE tickets ADD COLUMN zd_telefono_confianza TINYINT UNSIGNED NULL
     COMMENT ''3=alta 2=media 1=baja; NULL=tal cual de Zendesk''',
  'SELECT 1');
PREPARE s FROM @ddl; EXECUTE s; DEALLOCATE PREPARE s;
