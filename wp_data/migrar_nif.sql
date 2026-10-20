-- =====================================================================
-- Ebacca: unificación del CIF/NIF en billing_nif
-- Idempotente: se puede ejecutar varias veces sin duplicar ni pisar datos.
-- Prefijo de tablas: wpcq_
-- =====================================================================

-- ---------------------------------------------------------------------
-- 1. Rellenar billing_nif vacíos con el valor de afreg_additional_1249
-- ---------------------------------------------------------------------
UPDATE wpcq_usermeta b
JOIN wpcq_usermeta a ON a.user_id = b.user_id AND a.meta_key = 'afreg_additional_1249'
SET b.meta_value = TRIM(a.meta_value)
WHERE b.meta_key = 'billing_nif'
  AND (b.meta_value = '' OR b.meta_value IS NULL)
  AND TRIM(a.meta_value) <> '';

-- ---------------------------------------------------------------------
-- 2. Crear billing_nif desde afreg_additional_1249 donde no existe
-- ---------------------------------------------------------------------
INSERT INTO wpcq_usermeta (user_id, meta_key, meta_value)
SELECT a.user_id, 'billing_nif', TRIM(a.meta_value)
FROM wpcq_usermeta a
WHERE a.meta_key = 'afreg_additional_1249'
  AND TRIM(a.meta_value) <> ''
  AND NOT EXISTS (SELECT 1 FROM wpcq_usermeta b WHERE b.user_id = a.user_id AND b.meta_key = 'billing_nif');

-- ---------------------------------------------------------------------
-- 3. Rellenar o crear billing_nif desde nifcifvat (Ultimate Member, huérfano)
--    Va después de afreg para que afreg tenga prioridad.
-- ---------------------------------------------------------------------
UPDATE wpcq_usermeta b
JOIN wpcq_usermeta m ON m.user_id = b.user_id AND m.meta_key = 'nifcifvat'
SET b.meta_value = TRIM(m.meta_value)
WHERE b.meta_key = 'billing_nif'
  AND (b.meta_value = '' OR b.meta_value IS NULL)
  AND TRIM(m.meta_value) <> '';

INSERT INTO wpcq_usermeta (user_id, meta_key, meta_value)
SELECT m.user_id, 'billing_nif', TRIM(m.meta_value)
FROM wpcq_usermeta m
WHERE m.meta_key = 'nifcifvat'
  AND TRIM(m.meta_value) <> ''
  AND NOT EXISTS (SELECT 1 FROM wpcq_usermeta b WHERE b.user_id = m.user_id AND b.meta_key = 'billing_nif');

-- ---------------------------------------------------------------------
-- 4. Corrección de la errata del ID 609 (Promo Bears)
--    Solo actúa si todavía tiene el valor erróneo.
-- ---------------------------------------------------------------------
UPDATE wpcq_usermeta
SET meta_value = 'NL852327808B01'
WHERE user_id = 609
  AND meta_key IN ('billing_nif', 'afreg_additional_1249', '_wc_billing/apg/nif')
  AND REPLACE(meta_value, ' ', '') IN ('NL858327808B01', 'NL852327808B01')
  AND meta_value <> 'NL852327808B01';

-- ---------------------------------------------------------------------
-- 5. Mandar a la papelera la página borrador "Registro old" (ID 1378),
--    que usaba el shortcode [wc_reg_form_ped], ya eliminado del tema.
--    (Equivale a: wp post delete 1378, sin --force)
-- ---------------------------------------------------------------------
UPDATE wpcq_posts
SET post_status = 'trash'
WHERE ID = 1378 AND post_type = 'page' AND post_status = 'draft';

-- =====================================================================
-- VERIFICACIÓN: las dos consultas deben devolver 0 filas
-- =====================================================================

-- A) Usuarios con NIF en algún meta antiguo pero sin billing_nif
SELECT u.ID, u.user_email
FROM wpcq_users u
WHERE EXISTS (
        SELECT 1 FROM wpcq_usermeta x
        WHERE x.user_id = u.ID
          AND x.meta_key IN ('afreg_additional_1249', 'nifcifvat', '_wc_billing/apg/nif')
          AND TRIM(x.meta_value) <> '')
  AND NOT EXISTS (
        SELECT 1 FROM wpcq_usermeta b
        WHERE b.user_id = u.ID AND b.meta_key = 'billing_nif' AND TRIM(b.meta_value) <> '');

-- B) Conflictos: billing_nif distinto de otro meta (ignorando espacios, guiones y mayúsculas)
SELECT b.user_id, o.meta_key, o.meta_value AS otro_valor, b.meta_value AS billing_nif
FROM wpcq_usermeta b
JOIN wpcq_usermeta o ON o.user_id = b.user_id
  AND o.meta_key IN ('afreg_additional_1249', 'nifcifvat', '_wc_billing/apg/nif')
WHERE b.meta_key = 'billing_nif'
  AND TRIM(o.meta_value) <> '' AND TRIM(b.meta_value) <> ''
  AND UPPER(REPLACE(REPLACE(o.meta_value, ' ', ''), '-', ''))
   <> UPPER(REPLACE(REPLACE(b.meta_value, ' ', ''), '-', ''));
