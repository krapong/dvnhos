-- Read-only extraction: patients with recorded HD services, not an active HD cohort.
-- Verified source path: clinic_hd_service -> clinic_ckd_member -> clinicmember -> patient.
-- HEX makes UTF-8 JSON independent of the Windows terminal code page.
SELECT HEX(CONVERT(JSON_OBJECT(
  'hn', p.hn,
  'full_name', CONCAT_WS('', p.pname, p.fname, CONCAT(' ', p.lname)),
  'sex_code', p.sex,
  'age_years_at_extraction', TIMESTAMPDIFF(YEAR, NULLIF(p.birthday, '0000-00-00'), CURRENT_DATE()),
  'death_flag_source', p.death,
  'hd_service_count', h.service_count,
  'first_hd_service_date', h.first_service_date,
  'last_hd_service_date', h.last_service_date
) USING utf8mb4)) AS patient_json_hex
FROM (
  SELECT m.hn, COUNT(*) AS service_count,
         MIN(s.service_date) AS first_service_date,
         MAX(s.service_date) AS last_service_date
  FROM clinic_hd_service s
  JOIN clinic_ckd_member c ON c.clinic_ckd_member_id = s.clinic_ckd_member_id
  JOIN clinicmember m ON m.clinicmember_id = c.clinicmember_id
  GROUP BY m.hn
) h
JOIN patient p ON p.hn = h.hn
ORDER BY p.hn;
