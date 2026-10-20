SELECT u.ID, u.user_email,
  a.meta_value AS afreg_1249,
  b.meta_value AS billing_nif,
  l.meta_value AS apg_legacy,
  m.meta_value AS um_nifcifvat
FROM wpcq_users u
LEFT JOIN wpcq_usermeta a ON a.user_id=u.ID AND a.meta_key='afreg_additional_1249'
LEFT JOIN wpcq_usermeta b ON b.user_id=u.ID AND b.meta_key='billing_nif'
LEFT JOIN wpcq_usermeta l ON l.user_id=u.ID AND l.meta_key='_wc_billing/apg/nif'
LEFT JOIN wpcq_usermeta m ON m.user_id=u.ID AND m.meta_key='nifcifvat'
WHERE COALESCE(a.meta_value,b.meta_value,l.meta_value,m.meta_value) IS NOT NULL
  AND COALESCE(a.meta_value,b.meta_value,l.meta_value,m.meta_value) <> ''
ORDER BY u.ID;