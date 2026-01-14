-- Create the medical_records table if it doesn't exist
CREATE TABLE IF NOT EXISTS `medical_records` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `patient_id` int(11) NOT NULL,
  `doctor_id` int(11) NOT NULL,
  `visit_date` date NOT NULL,
  `diagnosis` text NOT NULL,
  `treatment` text NOT NULL,
  `medication` text,
  `notes` text,
  `created_at` datetime NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `updated_at` datetime DEFAULT NULL,
  PRIMARY KEY (`id`),
  KEY `fk_medical_records_patient` (`patient_id`),
  KEY `fk_medical_records_doctor` (`doctor_id`),
  CONSTRAINT `fk_medical_records_patient` FOREIGN KEY (`patient_id`) REFERENCES `patients` (`id`) ON DELETE CASCADE,
  CONSTRAINT `fk_medical_records_doctor` FOREIGN KEY (`doctor_id`) REFERENCES `doctors` (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- Add some sample medical records if none exist
-- This will only run if there are no records in the table
INSERT INTO `medical_records` (`patient_id`, `doctor_id`, `visit_date`, `diagnosis`, `treatment`, `medication`, `notes`, `created_at`)
SELECT 
    p.id AS patient_id, 
    d.id AS doctor_id, 
    '2023-01-15' AS visit_date, 
    'Common cold with mild fever' AS diagnosis, 
    'Rest and increased fluid intake' AS treatment, 
    'Paracetamol 500mg as needed for fever' AS medication, 
    'Patient advised to return if symptoms worsen' AS notes, 
    NOW() AS created_at
FROM 
    patients p, doctors d 
WHERE 
    p.id = (SELECT MIN(id) FROM patients) 
    AND d.id = (SELECT MIN(id) FROM doctors) 
    AND NOT EXISTS (SELECT 1 FROM medical_records LIMIT 1);

-- Add a second sample record for the same patient
INSERT INTO `medical_records` (`patient_id`, `doctor_id`, `visit_date`, `diagnosis`, `treatment`, `medication`, `notes`, `created_at`)
SELECT 
    p.id AS patient_id, 
    d.id AS doctor_id, 
    '2023-03-20' AS visit_date, 
    'Seasonal allergies' AS diagnosis, 
    'Avoid allergens, use air purifier' AS treatment, 
    'Cetirizine 10mg daily' AS medication, 
    'Follow-up in 2 weeks if symptoms persist' AS notes, 
    NOW() AS created_at
FROM 
    patients p, doctors d 
WHERE 
    p.id = (SELECT MIN(id) FROM patients) 
    AND d.id = (SELECT MIN(id) FROM doctors) 
    AND EXISTS (SELECT 1 FROM medical_records LIMIT 1)
    AND NOT EXISTS (SELECT 1 FROM medical_records LIMIT 1, 1); 