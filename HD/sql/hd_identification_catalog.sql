SELECT TABLE_NAME,COLUMN_NAME,DATA_TYPE FROM information_schema.COLUMNS
WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME IN ('asm_hd','cm_ckd','cm_ckd_stage_type','clinic_ckd_member_visit','clinic_ckd_gfr_type_log','kidney_items','ovst','ipt','icd101','icd10_nhso','doctor_operation','ovst_oper')
ORDER BY TABLE_NAME,ORDINAL_POSITION;
SELECT code,name FROM icd9cm WHERE name REGEXP 'dialysis|hemodial|haemodial|hemofil|ฟอก|ล้างไต' OR REPLACE(code,'.','') IN ('3995','5498');
SELECT icode,name,icd9cm,nhso_adp_code,billcode,istatus FROM nondrugitems
WHERE name REGEXP 'dialysis|hemodial|haemodial|hemofil|ฟอกเลือด|ฟอกไต|ล้างไต' ORDER BY icode;
SELECT * FROM clinic_ckd_gfr_type;
SELECT clinic,name FROM clinic WHERE name REGEXP 'ไต|dial|renal|kidney|CKD|CAPD|PD';
SELECT TABLE_NAME FROM information_schema.TABLES WHERE TABLE_SCHEMA=DATABASE() AND (TABLE_NAME LIKE '%oper%' OR TABLE_NAME LIKE '%icd10%') ORDER BY TABLE_NAME;
