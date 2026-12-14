USE etivacc;
-- Starter antigen catalog from the thesis forecasting benchmark.
-- Descriptions are general identifiers, not clinical schedules or prescribing instructions.
-- Minimum stock is a configurable prototype default (50 doses), not a facility-verified threshold.
INSERT INTO vaccines(code,name,diseases_covered,presentation,doses_per_vial,minimum_stock,alert_days) VALUES
('PENTA','Pentavalent vaccine','Diphtheria, pertussis, tetanus, hepatitis B, and Haemophilus influenzae type b (Hib) disease','Configure per supplied product',NULL,50,30),
('PCV','Pneumococcal conjugate vaccine','Pneumococcal disease, including pneumonia, meningitis, and bloodstream infection','Configure per supplied product',NULL,50,30),
('OPV','Oral polio vaccine','Poliomyelitis (polio)','Oral drops; configure product presentation',NULL,50,30),
('IPV','Inactivated polio vaccine','Poliomyelitis (polio)','Injectable; configure product presentation',NULL,50,30),
('MMR','Measles, mumps, and rubella vaccine','Measles, mumps, and rubella','Configure per supplied product',NULL,50,30),
('MR','Measles-rubella vaccine','Measles and rubella','Configure per supplied product',NULL,50,30),
('BCG','Bacille Calmette-Guérin vaccine','Tuberculosis, particularly severe forms in children','Configure per supplied product',NULL,50,30),
('TD','Tetanus-diphtheria vaccine','Tetanus and diphtheria','Configure per supplied product',NULL,50,30),
('RV','Rotavirus vaccine','Rotavirus gastroenteritis and severe diarrheal disease','Oral; configure product presentation',NULL,50,30)
ON DUPLICATE KEY UPDATE name=VALUES(name), diseases_covered=VALUES(diseases_covered);
