SELECT TABLE_NAME FROM information_schema.TABLES
WHERE TABLE_SCHEMA=DATABASE() AND
(TABLE_NAME LIKE '%dial%' OR TABLE_NAME LIKE '%renal%' OR TABLE_NAME LIKE '%kidney%'
 OR TABLE_NAME LIKE '%ckd%' OR TABLE_NAME LIKE '%hd%' OR TABLE_NAME LIKE '%capd%'
 OR TABLE_NAME LIKE '%procedure%' OR TABLE_NAME IN ('iptoprt','icd9cm','nondrugitems','opitemrece','ovstdiag','iptdiag'))
ORDER BY TABLE_NAME;
SELECT TABLE_NAME,COLUMN_NAME,DATA_TYPE FROM information_schema.COLUMNS
WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME IN
('clinic_ckd_member','clinic_ckd_gfr_type','clinic_hd_asm','clinic_hd_dmis_claim',
'ovstdiag','iptdiag','opitemrece','nondrugitems','icd9cm','iptoprt','ovstprocedure','patient')
ORDER BY TABLE_NAME,ORDINAL_POSITION;
