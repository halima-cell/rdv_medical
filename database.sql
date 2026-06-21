-- ============================================================
--  BASE DE DONNÉES — Système de Réservation de Rendez-vous Médicaux
--  Technologie : MySQL 8 / MariaDB
-- ============================================================

CREATE DATABASE IF NOT EXISTS rdv_medical
  CHARACTER SET utf8mb4
  COLLATE utf8mb4_unicode_ci;

USE rdv_medical;

SET FOREIGN_KEY_CHECKS = 0;
DROP TABLE IF EXISTS appointments;
DROP TABLE IF EXISTS doctors;
DROP TABLE IF EXISTS patients;
DROP TABLE IF EXISTS specialties;
DROP TABLE IF EXISTS users;
SET FOREIGN_KEY_CHECKS = 1;

-- ============================================================
-- TABLE 1 : USERS
-- ============================================================
CREATE TABLE users (
    id           BIGINT        UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    first_name   VARCHAR(100)  NOT NULL,
    last_name    VARCHAR(100)  NOT NULL,
    email        VARCHAR(150)  NOT NULL UNIQUE,
    phone        VARCHAR(20)   NOT NULL,
    password     VARCHAR(255)  NOT NULL,
    role         ENUM('admin','doctor','patient') NOT NULL DEFAULT 'patient',
    status       ENUM('active','inactive')        NOT NULL DEFAULT 'active',
    created_at   TIMESTAMP     NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at   TIMESTAMP     NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
);

-- ============================================================
-- TABLE 2 : SPECIALTIES
-- ============================================================
CREATE TABLE specialties (
    id           BIGINT        UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    name         VARCHAR(100)  NOT NULL UNIQUE,
    description  TEXT,
    created_at   TIMESTAMP     NOT NULL DEFAULT CURRENT_TIMESTAMP
);

-- ============================================================
-- TABLE 3 : DOCTORS
-- verification_status : un médecin inscrit lui-même démarre à 'pending'
-- et n'est visible publiquement / ne peut se connecter qu'une fois
-- approuvé par l'administrateur (verification_status = 'approved').
-- ============================================================
CREATE TABLE doctors (
    id                   BIGINT          UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    user_id              BIGINT          UNSIGNED NOT NULL,
    specialty_id         BIGINT          UNSIGNED NOT NULL,
    license_number       VARCHAR(100)    NOT NULL UNIQUE,
    experience_years     INT             UNSIGNED NOT NULL DEFAULT 0,
    consultation_fee     DECIMAL(10,2)   NOT NULL DEFAULT 0.00,
    biography            TEXT,
    photo                VARCHAR(255),
    verification_status  ENUM('pending','approved','rejected') NOT NULL DEFAULT 'pending',
    rejection_reason     TEXT,
    created_at           TIMESTAMP       NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at           TIMESTAMP       NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,

    CONSTRAINT fk_doctors_user
        FOREIGN KEY (user_id) REFERENCES users(id)
        ON DELETE CASCADE ON UPDATE CASCADE,

    CONSTRAINT fk_doctors_specialty
        FOREIGN KEY (specialty_id) REFERENCES specialties(id)
        ON DELETE RESTRICT ON UPDATE CASCADE
);

-- ============================================================
-- TABLE 4 : PATIENTS
-- ============================================================
CREATE TABLE patients (
    id                  BIGINT       UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    user_id             BIGINT       UNSIGNED NOT NULL,
    birth_date          DATE,
    gender              ENUM('male','female','other'),
    blood_group         ENUM('A+','A-','B+','B-','AB+','AB-','O+','O-'),
    emergency_contact   VARCHAR(150),
    address             TEXT,
    created_at          TIMESTAMP    NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at          TIMESTAMP    NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,

    CONSTRAINT fk_patients_user
        FOREIGN KEY (user_id) REFERENCES users(id)
        ON DELETE CASCADE ON UPDATE CASCADE
);

-- ============================================================
-- TABLE 5 : APPOINTMENTS
-- ============================================================
CREATE TABLE appointments (
    id                  BIGINT      UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    doctor_id           BIGINT      UNSIGNED NOT NULL,
    patient_id          BIGINT      UNSIGNED NOT NULL,
    appointment_date    DATE        NOT NULL,
    start_time          TIME        NOT NULL,
    end_time            TIME        NOT NULL,
    status              ENUM('pending','confirmed','completed','cancelled','no_show') NOT NULL DEFAULT 'pending',
    reason              TEXT,
    notes               TEXT,
    cancelled_by        ENUM('patient','doctor','admin'),
    created_at          TIMESTAMP   NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at          TIMESTAMP   NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,

    CONSTRAINT fk_appointments_doctor
        FOREIGN KEY (doctor_id) REFERENCES doctors(id)
        ON DELETE CASCADE ON UPDATE CASCADE,

    CONSTRAINT fk_appointments_patient
        FOREIGN KEY (patient_id) REFERENCES patients(id)
        ON DELETE CASCADE ON UPDATE CASCADE,

    CONSTRAINT uq_doctor_slot UNIQUE (doctor_id, appointment_date, start_time)
);

-- ============================================================
-- INDEX
-- ============================================================
CREATE INDEX idx_appointments_doctor_date ON appointments(doctor_id, appointment_date);
CREATE INDEX idx_appointments_patient     ON appointments(patient_id);
CREATE INDEX idx_appointments_status      ON appointments(status);
CREATE INDEX idx_doctors_specialty        ON doctors(specialty_id);
CREATE INDEX idx_doctors_verification     ON doctors(verification_status);
CREATE INDEX idx_users_role               ON users(role);
CREATE INDEX idx_users_email              ON users(email);

-- ============================================================
-- VUES
-- ============================================================
CREATE OR REPLACE VIEW v_doctors_full AS
    SELECT d.id AS doctor_id, u.first_name, u.last_name, u.email, u.phone, u.status,
           s.name AS specialty, d.license_number, d.experience_years,
           d.consultation_fee, d.biography, d.photo, d.verification_status
    FROM doctors d
    JOIN users u ON d.user_id = u.id
    JOIN specialties s ON d.specialty_id = s.id;

CREATE OR REPLACE VIEW v_appointments_full AS
    SELECT a.id AS appointment_id, a.appointment_date, a.start_time, a.end_time,
           a.status, a.reason, a.notes, a.created_at,
           d.id AS doctor_id, ud.first_name AS doctor_first_name, ud.last_name AS doctor_last_name,
           s.name AS specialty,
           p.id AS patient_id, up.first_name AS patient_first_name, up.last_name AS patient_last_name, up.phone AS patient_phone
    FROM appointments a
    JOIN doctors d ON a.doctor_id = d.id JOIN users ud ON d.user_id = ud.id
    JOIN specialties s ON d.specialty_id = s.id
    JOIN patients p ON a.patient_id = p.id JOIN users up ON p.user_id = up.id;

-- ============================================================
-- DONNÉES — Spécialités (10)
-- ============================================================
INSERT INTO specialties (name, description) VALUES
('Cardiologie',       'Maladies du cœur et du système cardiovasculaire'),
('Dentisterie',       'Soins dentaires et bucco-dentaires'),
('Dermatologie',      'Maladies de la peau, des ongles et des cheveux'),
('Ophtalmologie',     'Maladies des yeux et de la vision'),
('Pédiatrie',         'Médecine des enfants et adolescents'),
('Médecine générale', 'Médecine de premier recours'),
('Neurologie',        'Maladies du système nerveux'),
('Gynécologie',       'Santé de la femme'),
('Orthopédie',        'Os, articulations, muscles et tendons'),
('ORL',               'Oreilles, nez et gorge');

-- ============================================================
-- ADMINISTRATEUR — mot de passe : Admin@1234
-- ============================================================
INSERT INTO users (first_name, last_name, email, phone, password, role, status) VALUES
('Super', 'Admin', 'admin@rdvmedical.tn', '+21612345678',
 '$2y$12$tcH2eEoxw84XIOhGc1JxxuVN9uRFQs6bg5smZ8LuNB3BqW.8tJKOK',
 'admin', 'active');

-- ============================================================
-- 25 MÉDECINS — mot de passe pour tous : Test@1234
-- 20 approuvés (visibles), 3 en attente, 2 rejetés (pour démo admin)
-- ============================================================
INSERT INTO users (first_name, last_name, email, phone, password, role, status) VALUES
('Karim','Ben Ali','karim.benali@medirdv.tn','+21620100001','$2y$12$W7masg6EJofSg3mPDyvUXOxIC0kqk35kKqPyae/C2ecOvXcfz9RnW','doctor','active'),
('Sami','Trabelsi','sami.trabelsi@medirdv.tn','+21620100002','$2y$12$W7masg6EJofSg3mPDyvUXOxIC0kqk35kKqPyae/C2ecOvXcfz9RnW','doctor','active'),
('Nadia','Gharbi','nadia.gharbi@medirdv.tn','+21620100003','$2y$12$W7masg6EJofSg3mPDyvUXOxIC0kqk35kKqPyae/C2ecOvXcfz9RnW','doctor','active'),
('Youssef','Mansour','youssef.mansour@medirdv.tn','+21620100004','$2y$12$W7masg6EJofSg3mPDyvUXOxIC0kqk35kKqPyae/C2ecOvXcfz9RnW','doctor','active'),
('Salma','Khelifi','salma.khelifi@medirdv.tn','+21620100005','$2y$12$W7masg6EJofSg3mPDyvUXOxIC0kqk35kKqPyae/C2ecOvXcfz9RnW','doctor','active'),
('Mehdi','Bouazizi','mehdi.bouazizi@medirdv.tn','+21620100006','$2y$12$W7masg6EJofSg3mPDyvUXOxIC0kqk35kKqPyae/C2ecOvXcfz9RnW','doctor','active'),
('Amel','Sassi','amel.sassi@medirdv.tn','+21620100007','$2y$12$W7masg6EJofSg3mPDyvUXOxIC0kqk35kKqPyae/C2ecOvXcfz9RnW','doctor','active'),
('Hichem','Jlassi','hichem.jlassi@medirdv.tn','+21620100008','$2y$12$W7masg6EJofSg3mPDyvUXOxIC0kqk35kKqPyae/C2ecOvXcfz9RnW','doctor','active'),
('Rim','Aouadi','rim.aouadi@medirdv.tn','+21620100009','$2y$12$W7masg6EJofSg3mPDyvUXOxIC0kqk35kKqPyae/C2ecOvXcfz9RnW','doctor','active'),
('Walid','Cherif','walid.cherif@medirdv.tn','+21620100010','$2y$12$W7masg6EJofSg3mPDyvUXOxIC0kqk35kKqPyae/C2ecOvXcfz9RnW','doctor','active'),
('Ines','Mejri','ines.mejri@medirdv.tn','+21620100011','$2y$12$W7masg6EJofSg3mPDyvUXOxIC0kqk35kKqPyae/C2ecOvXcfz9RnW','doctor','active'),
('Bilel','Hammami','bilel.hammami@medirdv.tn','+21620100012','$2y$12$W7masg6EJofSg3mPDyvUXOxIC0kqk35kKqPyae/C2ecOvXcfz9RnW','doctor','active'),
('Lobna','Zribi','lobna.zribi@medirdv.tn','+21620100013','$2y$12$W7masg6EJofSg3mPDyvUXOxIC0kqk35kKqPyae/C2ecOvXcfz9RnW','doctor','active'),
('Fares','Belhaj','fares.belhaj@medirdv.tn','+21620100014','$2y$12$W7masg6EJofSg3mPDyvUXOxIC0kqk35kKqPyae/C2ecOvXcfz9RnW','doctor','active'),
('Sonia','Maaloul','sonia.maaloul@medirdv.tn','+21620100015','$2y$12$W7masg6EJofSg3mPDyvUXOxIC0kqk35kKqPyae/C2ecOvXcfz9RnW','doctor','active'),
('Anis','Khemiri','anis.khemiri@medirdv.tn','+21620100016','$2y$12$W7masg6EJofSg3mPDyvUXOxIC0kqk35kKqPyae/C2ecOvXcfz9RnW','doctor','active'),
('Mouna','Charfi','mouna.charfi@medirdv.tn','+21620100017','$2y$12$W7masg6EJofSg3mPDyvUXOxIC0kqk35kKqPyae/C2ecOvXcfz9RnW','doctor','active'),
('Tarek','Slimani','tarek.slimani@medirdv.tn','+21620100018','$2y$12$W7masg6EJofSg3mPDyvUXOxIC0kqk35kKqPyae/C2ecOvXcfz9RnW','doctor','active'),
('Dorra','Ferchichi','dorra.ferchichi@medirdv.tn','+21620100019','$2y$12$W7masg6EJofSg3mPDyvUXOxIC0kqk35kKqPyae/C2ecOvXcfz9RnW','doctor','active'),
('Nizar','Dridi','nizar.dridi@medirdv.tn','+21620100020','$2y$12$W7masg6EJofSg3mPDyvUXOxIC0kqk35kKqPyae/C2ecOvXcfz9RnW','doctor','active'),
('Houda','Brahmi','houda.brahmi@medirdv.tn','+21620100021','$2y$12$W7masg6EJofSg3mPDyvUXOxIC0kqk35kKqPyae/C2ecOvXcfz9RnW','doctor','active'),
('Skander','Fendri','skander.fendri@medirdv.tn','+21620100022','$2y$12$W7masg6EJofSg3mPDyvUXOxIC0kqk35kKqPyae/C2ecOvXcfz9RnW','doctor','active'),
('Aida','Bouallegue','aida.bouallegue@medirdv.tn','+21620100023','$2y$12$W7masg6EJofSg3mPDyvUXOxIC0kqk35kKqPyae/C2ecOvXcfz9RnW','doctor','inactive'),
('Ramzi','Hadj','ramzi.hadj@medirdv.tn','+21620100024','$2y$12$W7masg6EJofSg3mPDyvUXOxIC0kqk35kKqPyae/C2ecOvXcfz9RnW','doctor','active'),
('Olfa','Yahyaoui','olfa.yahyaoui@medirdv.tn','+21620100025','$2y$12$W7masg6EJofSg3mPDyvUXOxIC0kqk35kKqPyae/C2ecOvXcfz9RnW','doctor','active'),

-- Médecin de démo "doctor@test.com" (approuvé, pour tests rapides)
('Doctor','Demo','doctor@test.com','+21620100099','$2y$12$W7masg6EJofSg3mPDyvUXOxIC0kqk35kKqPyae/C2ecOvXcfz9RnW','doctor','active');

INSERT INTO doctors (user_id, specialty_id, license_number, experience_years, consultation_fee, biography, verification_status) VALUES
((SELECT id FROM users WHERE email='karim.benali@medirdv.tn'),     1,  'LIC-2026-001', 12, 80.00, 'Cardiologue expérimenté, spécialisé dans le suivi des maladies cardiovasculaires chroniques.', 'approved'),
((SELECT id FROM users WHERE email='sami.trabelsi@medirdv.tn'),    6,  'LIC-2026-002', 8,  50.00, 'Médecin généraliste à l''écoute, pour toute la famille.', 'approved'),
((SELECT id FROM users WHERE email='nadia.gharbi@medirdv.tn'),     2,  'LIC-2026-003', 15, 70.00, 'Dentiste passionnée, soins doux et modernes.', 'approved'),
((SELECT id FROM users WHERE email='youssef.mansour@medirdv.tn'),  3,  'LIC-2026-004', 6,  60.00, 'Dermatologue spécialisé en dermatologie esthétique et médicale.', 'approved'),
((SELECT id FROM users WHERE email='salma.khelifi@medirdv.tn'),    4,  'LIC-2026-005', 10, 65.00, 'Ophtalmologue, dépistage et chirurgie de la cataracte.', 'approved'),
((SELECT id FROM users WHERE email='mehdi.bouazizi@medirdv.tn'),   5,  'LIC-2026-006', 9,  55.00, 'Pédiatre dévoué au bien-être des enfants de 0 à 16 ans.', 'approved'),
((SELECT id FROM users WHERE email='amel.sassi@medirdv.tn'),       7,  'LIC-2026-007', 14, 90.00, 'Neurologue, prise en charge des migraines et troubles neurologiques.', 'approved'),
((SELECT id FROM users WHERE email='hichem.jlassi@medirdv.tn'),    8,  'LIC-2026-008', 11, 75.00, 'Gynécologue-obstétricien, suivi de grossesse et santé féminine.', 'approved'),
((SELECT id FROM users WHERE email='rim.aouadi@medirdv.tn'),       9,  'LIC-2026-009', 7,  60.00, 'Orthopédiste, traitement des troubles musculo-squelettiques.', 'approved'),
((SELECT id FROM users WHERE email='walid.cherif@medirdv.tn'),     10, 'LIC-2026-010', 13, 55.00, 'Spécialiste ORL, troubles de l''audition et de la gorge.', 'approved'),
((SELECT id FROM users WHERE email='ines.mejri@medirdv.tn'),       1,  'LIC-2026-011', 5,  75.00, 'Cardiologue, spécialiste en échographie cardiaque.', 'approved'),
((SELECT id FROM users WHERE email='bilel.hammami@medirdv.tn'),    6,  'LIC-2026-012', 18, 45.00, 'Médecin généraliste, plus de 18 ans d''expérience clinique.', 'approved'),
((SELECT id FROM users WHERE email='lobna.zribi@medirdv.tn'),      2,  'LIC-2026-013', 9,  65.00, 'Dentiste, orthodontie et soins esthétiques.', 'approved'),
((SELECT id FROM users WHERE email='fares.belhaj@medirdv.tn'),     3,  'LIC-2026-014', 4,  55.00, 'Dermatologue, traitement de l''acné et des affections cutanées.', 'approved'),
((SELECT id FROM users WHERE email='sonia.maaloul@medirdv.tn'),    4,  'LIC-2026-015', 16, 70.00, 'Ophtalmologue, chirurgie réfractive au laser.', 'approved'),
((SELECT id FROM users WHERE email='anis.khemiri@medirdv.tn'),     5,  'LIC-2026-016', 8,  50.00, 'Pédiatre, suivi vaccinal et croissance de l''enfant.', 'approved'),
((SELECT id FROM users WHERE email='mouna.charfi@medirdv.tn'),     7,  'LIC-2026-017', 20, 95.00, 'Neurologue senior, expert en épilepsie et troubles du sommeil.', 'approved'),
((SELECT id FROM users WHERE email='tarek.slimani@medirdv.tn'),    8,  'LIC-2026-018', 12, 80.00, 'Gynécologue, fertilité et contraception.', 'approved'),
((SELECT id FROM users WHERE email='dorra.ferchichi@medirdv.tn'),  9,  'LIC-2026-019', 6,  58.00, 'Orthopédiste pédiatrique et adulte.', 'approved'),
((SELECT id FROM users WHERE email='nizar.dridi@medirdv.tn'),      10, 'LIC-2026-020', 10, 52.00, 'ORL, chirurgie des sinus et apnée du sommeil.', 'approved'),

-- En attente de validation admin (verification_status='pending')
((SELECT id FROM users WHERE email='houda.brahmi@medirdv.tn'),     1,  'LIC-2026-021', 3,  70.00, 'Jeune cardiologue, récemment diplômée.', 'pending'),
((SELECT id FROM users WHERE email='skander.fendri@medirdv.tn'),   6,  'LIC-2026-022', 2,  45.00, 'Médecin généraliste, vient de terminer son internat.', 'pending'),
((SELECT id FROM users WHERE email='ramzi.hadj@medirdv.tn'),       9,  'LIC-2026-023', 4,  60.00, 'Orthopédiste, spécialisation sportive.', 'pending'),

-- Rejetés (pour démo admin)
((SELECT id FROM users WHERE email='aida.bouallegue@medirdv.tn'),  3,  'LIC-2026-024', 1,  40.00, 'Dermatologue.', 'rejected'),
((SELECT id FROM users WHERE email='olfa.yahyaoui@medirdv.tn'),    2,  'LIC-2026-025', 1,  35.00, 'Dentiste.', 'rejected'),

-- Médecin démo
((SELECT id FROM users WHERE email='doctor@test.com'), 6, 'LIC-DEMO-001', 8, 50.00, 'Compte de démonstration médecin généraliste.', 'approved');

-- Mettre les rejetés en compte inactif (cohérence avec le statut user)
UPDATE users SET status='inactive' WHERE email IN ('aida.bouallegue@medirdv.tn','olfa.yahyaoui@medirdv.tn');

-- ============================================================
-- 30 PATIENTS — mot de passe pour tous : Test@1234
-- ============================================================
INSERT INTO users (first_name, last_name, email, phone, password, role, status) VALUES
('Amira','Hammami','patient@test.com','+21622700001','$2y$12$W7masg6EJofSg3mPDyvUXOxIC0kqk35kKqPyae/C2ecOvXcfz9RnW','patient','active'),
('Mohamed','Trabelsi','mohamed.trabelsi@gmail.com','+21622700002','$2y$12$W7masg6EJofSg3mPDyvUXOxIC0kqk35kKqPyae/C2ecOvXcfz9RnW','patient','active'),
('Fatma','Belkahia','fatma.belkahia@gmail.com','+21622700003','$2y$12$W7masg6EJofSg3mPDyvUXOxIC0kqk35kKqPyae/C2ecOvXcfz9RnW','patient','active'),
('Ali','Gharsalli','ali.gharsalli@gmail.com','+21622700004','$2y$12$W7masg6EJofSg3mPDyvUXOxIC0kqk35kKqPyae/C2ecOvXcfz9RnW','patient','active'),
('Hela','Maatoug','hela.maatoug@gmail.com','+21622700005','$2y$12$W7masg6EJofSg3mPDyvUXOxIC0kqk35kKqPyae/C2ecOvXcfz9RnW','patient','active'),
('Khalil','Sahli','khalil.sahli@gmail.com','+21622700006','$2y$12$W7masg6EJofSg3mPDyvUXOxIC0kqk35kKqPyae/C2ecOvXcfz9RnW','patient','active'),
('Nour','Abidi','nour.abidi@gmail.com','+21622700007','$2y$12$W7masg6EJofSg3mPDyvUXOxIC0kqk35kKqPyae/C2ecOvXcfz9RnW','patient','active'),
('Marwen','Jendoubi','marwen.jendoubi@gmail.com','+21622700008','$2y$12$W7masg6EJofSg3mPDyvUXOxIC0kqk35kKqPyae/C2ecOvXcfz9RnW','patient','active'),
('Syrine','Hentati','syrine.hentati@gmail.com','+21622700009','$2y$12$W7masg6EJofSg3mPDyvUXOxIC0kqk35kKqPyae/C2ecOvXcfz9RnW','patient','active'),
('Mahdi','Frioui','mahdi.frioui@gmail.com','+21622700010','$2y$12$W7masg6EJofSg3mPDyvUXOxIC0kqk35kKqPyae/C2ecOvXcfz9RnW','patient','active'),
('Wafa','Saadaoui','wafa.saadaoui@gmail.com','+21622700011','$2y$12$W7masg6EJofSg3mPDyvUXOxIC0kqk35kKqPyae/C2ecOvXcfz9RnW','patient','active'),
('Zied','Lahmar','zied.lahmar@gmail.com','+21622700012','$2y$12$W7masg6EJofSg3mPDyvUXOxIC0kqk35kKqPyae/C2ecOvXcfz9RnW','patient','active'),
('Rania','Boukadida','rania.boukadida@gmail.com','+21622700013','$2y$12$W7masg6EJofSg3mPDyvUXOxIC0kqk35kKqPyae/C2ecOvXcfz9RnW','patient','active'),
('Hamza','Romdhane','hamza.romdhane@gmail.com','+21622700014','$2y$12$W7masg6EJofSg3mPDyvUXOxIC0kqk35kKqPyae/C2ecOvXcfz9RnW','patient','active'),
('Ghofrane','Tlili','ghofrane.tlili@gmail.com','+21622700015','$2y$12$W7masg6EJofSg3mPDyvUXOxIC0kqk35kKqPyae/C2ecOvXcfz9RnW','patient','active'),
('Aymen','Kallel','aymen.kallel@gmail.com','+21622700016','$2y$12$W7masg6EJofSg3mPDyvUXOxIC0kqk35kKqPyae/C2ecOvXcfz9RnW','patient','active'),
('Imen','Naffati','imen.naffati@gmail.com','+21622700017','$2y$12$W7masg6EJofSg3mPDyvUXOxIC0kqk35kKqPyae/C2ecOvXcfz9RnW','patient','active'),
('Oussama','Bayoudh','oussama.bayoudh@gmail.com','+21622700018','$2y$12$W7masg6EJofSg3mPDyvUXOxIC0kqk35kKqPyae/C2ecOvXcfz9RnW','patient','active'),
('Sabrine','Chaabane','sabrine.chaabane@gmail.com','+21622700019','$2y$12$W7masg6EJofSg3mPDyvUXOxIC0kqk35kKqPyae/C2ecOvXcfz9RnW','patient','active'),
('Bechir','Ouali','bechir.ouali@gmail.com','+21622700020','$2y$12$W7masg6EJofSg3mPDyvUXOxIC0kqk35kKqPyae/C2ecOvXcfz9RnW','patient','active'),
('Yosra','Mhamdi','yosra.mhamdi@gmail.com','+21622700021','$2y$12$W7masg6EJofSg3mPDyvUXOxIC0kqk35kKqPyae/C2ecOvXcfz9RnW','patient','active'),
('Firas','Bechir','firas.bechir@gmail.com','+21622700022','$2y$12$W7masg6EJofSg3mPDyvUXOxIC0kqk35kKqPyae/C2ecOvXcfz9RnW','patient','active'),
('Asma','Rezgui','asma.rezgui@gmail.com','+21622700023','$2y$12$W7masg6EJofSg3mPDyvUXOxIC0kqk35kKqPyae/C2ecOvXcfz9RnW','patient','active'),
('Chedly','Mejdoub','chedly.mejdoub@gmail.com','+21622700024','$2y$12$W7masg6EJofSg3mPDyvUXOxIC0kqk35kKqPyae/C2ecOvXcfz9RnW','patient','active'),
('Lamia','Sfar','lamia.sfar@gmail.com','+21622700025','$2y$12$W7masg6EJofSg3mPDyvUXOxIC0kqk35kKqPyae/C2ecOvXcfz9RnW','patient','active'),
('Anouar','Toumi','anouar.toumi@gmail.com','+21622700026','$2y$12$W7masg6EJofSg3mPDyvUXOxIC0kqk35kKqPyae/C2ecOvXcfz9RnW','patient','active'),
('Meriem','Bouzid','meriem.bouzid@gmail.com','+21622700027','$2y$12$W7masg6EJofSg3mPDyvUXOxIC0kqk35kKqPyae/C2ecOvXcfz9RnW','patient','active'),
('Sofiene','Lasram','sofiene.lasram@gmail.com','+21622700028','$2y$12$W7masg6EJofSg3mPDyvUXOxIC0kqk35kKqPyae/C2ecOvXcfz9RnW','patient','active'),
('Emna','Karoui','emna.karoui@gmail.com','+21622700029','$2y$12$W7masg6EJofSg3mPDyvUXOxIC0kqk35kKqPyae/C2ecOvXcfz9RnW','patient','active'),
('Jihed','Mabrouk','jihed.mabrouk@gmail.com','+21622700030','$2y$12$W7masg6EJofSg3mPDyvUXOxIC0kqk35kKqPyae/C2ecOvXcfz9RnW','patient','active');

INSERT INTO patients (user_id, birth_date, gender, blood_group, emergency_contact, address) VALUES
((SELECT id FROM users WHERE email='patient@test.com'),'1990-05-15','female','O+','Mohamed Hammami - +21698111222','Tunis, Tunisie'),
((SELECT id FROM users WHERE email='mohamed.trabelsi@gmail.com'),'1985-03-22','male','A+','Salma Trabelsi - +21698111223','Ariana, Tunisie'),
((SELECT id FROM users WHERE email='fatma.belkahia@gmail.com'),'1993-11-08','female','B-','Karim Belkahia - +21698111224','Sousse, Tunisie'),
((SELECT id FROM users WHERE email='ali.gharsalli@gmail.com'),'1978-07-30','male','AB+','Nadia Gharsalli - +21698111225','Sfax, Tunisie'),
((SELECT id FROM users WHERE email='hela.maatoug@gmail.com'),'2000-01-12','female','O-','Sami Maatoug - +21698111226','Tunis, Tunisie'),
((SELECT id FROM users WHERE email='khalil.sahli@gmail.com'),'1995-09-25','male','A-','Amel Sahli - +21698111227','Nabeul, Tunisie'),
((SELECT id FROM users WHERE email='nour.abidi@gmail.com'),'1988-04-17','female','B+','Walid Abidi - +21698111228','Bizerte, Tunisie'),
((SELECT id FROM users WHERE email='marwen.jendoubi@gmail.com'),'1992-12-03','male','O+','Ines Jendoubi - +21698111229','Tunis, Tunisie'),
((SELECT id FROM users WHERE email='syrine.hentati@gmail.com'),'1997-06-20','female','AB-','Bilel Hentati - +21698111230','Monastir, Tunisie'),
((SELECT id FROM users WHERE email='mahdi.frioui@gmail.com'),'1982-02-14','male','A+','Lobna Frioui - +21698111231','Gabès, Tunisie'),
((SELECT id FROM users WHERE email='wafa.saadaoui@gmail.com'),'1991-10-09','female','O+','Fares Saadaoui - +21698111232','Tunis, Tunisie'),
((SELECT id FROM users WHERE email='zied.lahmar@gmail.com'),'1986-08-27','male','B+','Sonia Lahmar - +21698111233','Kairouan, Tunisie'),
((SELECT id FROM users WHERE email='rania.boukadida@gmail.com'),'1999-05-05','female','A-','Anis Boukadida - +21698111234','Ariana, Tunisie'),
((SELECT id FROM users WHERE email='hamza.romdhane@gmail.com'),'1994-03-18','male','AB+','Mouna Romdhane - +21698111235','Tunis, Tunisie'),
((SELECT id FROM users WHERE email='ghofrane.tlili@gmail.com'),'1987-11-29','female','O-','Tarek Tlili - +21698111236','Sousse, Tunisie'),
((SELECT id FROM users WHERE email='aymen.kallel@gmail.com'),'1996-07-07','male','B-','Dorra Kallel - +21698111237','Sfax, Tunisie'),
((SELECT id FROM users WHERE email='imen.naffati@gmail.com'),'1983-09-15','female','A+','Nizar Naffati - +21698111238','Tunis, Tunisie'),
((SELECT id FROM users WHERE email='oussama.bayoudh@gmail.com'),'1998-01-23','male','O+','Houda Bayoudh - +21698111239','Bizerte, Tunisie'),
((SELECT id FROM users WHERE email='sabrine.chaabane@gmail.com'),'1990-04-11','female','AB-','Skander Chaabane - +21698111240','Tunis, Tunisie'),
((SELECT id FROM users WHERE email='bechir.ouali@gmail.com'),'1979-12-19','male','A-','Aida Ouali - +21698111241','Nabeul, Tunisie'),
((SELECT id FROM users WHERE email='yosra.mhamdi@gmail.com'),'2001-06-02','female','B+','Ramzi Mhamdi - +21698111242','Tunis, Tunisie'),
((SELECT id FROM users WHERE email='firas.bechir@gmail.com'),'1989-08-14','male','O-','Olfa Bechir - +21698111243','Sousse, Tunisie'),
((SELECT id FROM users WHERE email='asma.rezgui@gmail.com'),'1993-02-28','female','A+','Yassine Rezgui - +21698111244','Monastir, Tunisie'),
((SELECT id FROM users WHERE email='chedly.mejdoub@gmail.com'),'1984-10-06','male','AB+','Rim Mejdoub - +21698111245','Gabès, Tunisie'),
((SELECT id FROM users WHERE email='lamia.sfar@gmail.com'),'1995-05-31','female','O+','Walid Sfar - +21698111246','Tunis, Tunisie'),
((SELECT id FROM users WHERE email='anouar.toumi@gmail.com'),'1980-03-09','male','B-','Hela Toumi - +21698111247','Ariana, Tunisie'),
((SELECT id FROM users WHERE email='meriem.bouzid@gmail.com'),'1997-09-21','female','A-','Mehdi Bouzid - +21698111248','Tunis, Tunisie'),
((SELECT id FROM users WHERE email='sofiene.lasram@gmail.com'),'1986-11-16','male','AB-','Salma Lasram - +21698111249','Sfax, Tunisie'),
((SELECT id FROM users WHERE email='emna.karoui@gmail.com'),'1992-07-04','female','O-','Karim Karoui - +21698111250','Sousse, Tunisie'),
((SELECT id FROM users WHERE email='jihed.mabrouk@gmail.com'),'1991-04-26','male','B+','Hend Mabrouk - +21698111251','Tunis, Tunisie');

-- ============================================================
-- 55 RENDEZ-VOUS de démonstration — répartis sur passé/futur
-- ============================================================
INSERT INTO appointments (doctor_id, patient_id, appointment_date, start_time, end_time, status, reason, notes) VALUES
-- RDV à venir (confirmés / en attente)
(1,1,DATE_ADD(CURDATE(),INTERVAL 2 DAY),'09:00:00','09:30:00','confirmed','Contrôle annuel cardiaque',NULL),
(2,1,DATE_ADD(CURDATE(),INTERVAL 5 DAY),'14:30:00','15:00:00','pending','Consultation générale, fatigue persistante',NULL),
(3,2,DATE_ADD(CURDATE(),INTERVAL 1 DAY),'10:00:00','10:30:00','confirmed','Détartrage',NULL),
(4,3,DATE_ADD(CURDATE(),INTERVAL 3 DAY),'11:00:00','11:30:00','pending','Tache cutanée à examiner',NULL),
(5,4,DATE_ADD(CURDATE(),INTERVAL 4 DAY),'09:30:00','10:00:00','confirmed','Contrôle de la vue annuel',NULL),
(6,5,DATE_ADD(CURDATE(),INTERVAL 1 DAY),'15:00:00','15:30:00','confirmed','Vaccination enfant',NULL),
(7,6,DATE_ADD(CURDATE(),INTERVAL 6 DAY),'08:30:00','09:00:00','pending','Migraines fréquentes',NULL),
(8,7,DATE_ADD(CURDATE(),INTERVAL 2 DAY),'16:00:00','16:30:00','confirmed','Suivi de grossesse - 2e trimestre',NULL),
(9,8,DATE_ADD(CURDATE(),INTERVAL 7 DAY),'10:30:00','11:00:00','pending','Douleur au genou',NULL),
(10,9,DATE_ADD(CURDATE(),INTERVAL 3 DAY),'09:00:00','09:30:00','confirmed','Douleur à la gorge persistante',NULL),
(11,10,DATE_ADD(CURDATE(),INTERVAL 5 DAY),'14:00:00','14:30:00','pending','Palpitations occasionnelles',NULL),
(12,11,DATE_ADD(CURDATE(),INTERVAL 1 DAY),'11:30:00','12:00:00','confirmed','Renouvellement ordonnance',NULL),
(13,12,DATE_ADD(CURDATE(),INTERVAL 4 DAY),'15:30:00','16:00:00','confirmed','Contrôle dentaire de routine',NULL),
(14,13,DATE_ADD(CURDATE(),INTERVAL 2 DAY),'09:00:00','09:30:00','pending','Eruption cutanée bras',NULL),
(15,14,DATE_ADD(CURDATE(),INTERVAL 6 DAY),'10:00:00','10:30:00','confirmed','Sécheresse oculaire',NULL),
(16,15,DATE_ADD(CURDATE(),INTERVAL 3 DAY),'14:30:00','15:00:00','pending','Contrôle pédiatrique 6 mois',NULL),
(17,16,DATE_ADD(CURDATE(),INTERVAL 1 DAY),'08:00:00','08:30:00','confirmed','Troubles du sommeil',NULL),
(18,17,DATE_ADD(CURDATE(),INTERVAL 5 DAY),'16:30:00','17:00:00','pending','Consultation gynécologique annuelle',NULL),
(19,18,DATE_ADD(CURDATE(),INTERVAL 2 DAY),'11:00:00','11:30:00','confirmed','Douleur lombaire',NULL),
(20,19,DATE_ADD(CURDATE(),INTERVAL 4 DAY),'09:30:00','10:00:00','pending','Bourdonnement oreille droite',NULL),
(1,20,DATE_ADD(CURDATE(),INTERVAL 7 DAY),'10:00:00','10:30:00','pending','Bilan cardiaque préventif',NULL),
(2,21,DATE_ADD(CURDATE(),INTERVAL 3 DAY),'15:00:00','15:30:00','confirmed','Grippe saisonnière',NULL),
(3,22,DATE_ADD(CURDATE(),INTERVAL 6 DAY),'09:00:00','09:30:00','pending','Carie suspectée',NULL),
(4,23,DATE_ADD(CURDATE(),INTERVAL 1 DAY),'14:00:00','14:30:00','confirmed','Acné persistante',NULL),
(5,24,DATE_ADD(CURDATE(),INTERVAL 5 DAY),'11:30:00','12:00:00','pending','Vision trouble depuis 1 semaine',NULL),

-- RDV terminés (historique passé)
(1,2,DATE_SUB(CURDATE(),INTERVAL 15 DAY),'09:00:00','09:30:00','completed','Douleur thoracique','ECG normal, pas d''anomalie détectée. Contrôle dans 6 mois.'),
(2,3,DATE_SUB(CURDATE(),INTERVAL 20 DAY),'10:30:00','11:00:00','completed','Fièvre persistante','Prescription antibiotique 7 jours. Amélioration attendue.'),
(3,1,DATE_SUB(CURDATE(),INTERVAL 10 DAY),'11:00:00','11:30:00','completed','Détartrage','Détartrage effectué, bonne hygiène dentaire constatée.'),
(4,4,DATE_SUB(CURDATE(),INTERVAL 25 DAY),'14:30:00','15:00:00','completed','Eczéma','Crème prescrite, contrôle dans 2 semaines.'),
(5,5,DATE_SUB(CURDATE(),INTERVAL 12 DAY),'09:30:00','10:00:00','completed','Contrôle de la vue','Légère myopie détectée, lunettes prescrites.'),
(6,6,DATE_SUB(CURDATE(),INTERVAL 8 DAY),'15:00:00','15:30:00','completed','Suivi croissance','Croissance normale, prochain RDV dans 3 mois.'),
(7,7,DATE_SUB(CURDATE(),INTERVAL 30 DAY),'08:30:00','09:00:00','completed','Maux de tête chroniques','IRM prescrite pour investigation complémentaire.'),
(8,8,DATE_SUB(CURDATE(),INTERVAL 18 DAY),'16:00:00','16:30:00','completed','Suivi grossesse 1er trimestre','Tout est normal, échographie programmée.'),
(9,9,DATE_SUB(CURDATE(),INTERVAL 22 DAY),'10:30:00','11:00:00','completed','Entorse cheville','Repos 2 semaines, kinésithérapie recommandée.'),
(10,10,DATE_SUB(CURDATE(),INTERVAL 14 DAY),'09:00:00','09:30:00','completed','Sinusite','Traitement antibiotique, amélioration en 5 jours.'),
(11,11,DATE_SUB(CURDATE(),INTERVAL 9 DAY),'14:00:00','14:30:00','completed','Arythmie légère','Holter ECG 24h prescrit pour surveillance.'),
(12,12,DATE_SUB(CURDATE(),INTERVAL 16 DAY),'11:30:00','12:00:00','completed','Consultation de routine','Bilan général satisfaisant.'),
(13,13,DATE_SUB(CURDATE(),INTERVAL 28 DAY),'15:30:00','16:00:00','completed','Carie molaire','Plombage effectué avec succès.'),
(14,14,DATE_SUB(CURDATE(),INTERVAL 11 DAY),'09:00:00','09:30:00','completed','Dermatite contact','Identification allergène, crème apaisante prescrite.'),
(15,15,DATE_SUB(CURDATE(),INTERVAL 19 DAY),'10:00:00','10:30:00','completed','Conjonctivite','Collyre prescrit, guérison en 1 semaine.'),
(16,16,DATE_SUB(CURDATE(),INTERVAL 7 DAY),'14:30:00','15:00:00','completed','Contrôle pédiatrique','Tout va bien, vaccins à jour.'),
(17,17,DATE_SUB(CURDATE(),INTERVAL 24 DAY),'08:00:00','08:30:00','completed','Anxiété et troubles du sommeil','Orientation vers spécialiste du sommeil.'),
(18,18,DATE_SUB(CURDATE(),INTERVAL 13 DAY),'16:30:00','17:00:00','completed','Consultation gynécologique','Frottis effectué, résultats normaux.'),
(19,19,DATE_SUB(CURDATE(),INTERVAL 21 DAY),'11:00:00','11:30:00','completed','Lombalgie chronique','Séances de kinésithérapie prescrites.'),
(20,20,DATE_SUB(CURDATE(),INTERVAL 17 DAY),'09:30:00','10:00:00','completed','Perte auditive légère','Audiogramme réalisé, appareillage non nécessaire.'),

-- RDV annulés
(1,3,DATE_SUB(CURDATE(),INTERVAL 5 DAY),'10:00:00','10:30:00','cancelled','Contrôle de routine',NULL),
(3,5,DATE_SUB(CURDATE(),INTERVAL 6 DAY),'11:00:00','11:30:00','cancelled','Détartrage',NULL),
(5,7,DATE_SUB(CURDATE(),INTERVAL 4 DAY),'09:00:00','09:30:00','cancelled','Contrôle visuel',NULL),
(8,9,DATE_SUB(CURDATE(),INTERVAL 3 DAY),'15:00:00','15:30:00','cancelled','Suivi gynécologique',NULL),
(12,2,DATE_SUB(CURDATE(),INTERVAL 8 DAY),'14:00:00','14:30:00','cancelled','Consultation générale',NULL),

-- RDV avec absence patient
(2,4,DATE_SUB(CURDATE(),INTERVAL 9 DAY),'10:30:00','11:00:00','no_show','Consultation générale',NULL),
(6,10,DATE_SUB(CURDATE(),INTERVAL 12 DAY),'15:30:00','16:00:00','no_show','Suivi enfant',NULL),
(14,6,DATE_SUB(CURDATE(),INTERVAL 14 DAY),'09:30:00','10:00:00','no_show','Contrôle peau',NULL),
(17,8,DATE_SUB(CURDATE(),INTERVAL 16 DAY),'08:30:00','09:00:00','no_show','Troubles du sommeil',NULL),

-- Quelques RDV supplémentaires pour les comptes démo
(1,1,DATE_SUB(CURDATE(),INTERVAL 35 DAY),'09:00:00','09:30:00','completed','Bilan cardiaque initial','Premier bilan complet, tout est normal.'),
(2,1,DATE_SUB(CURDATE(),INTERVAL 40 DAY),'14:00:00','14:30:00','completed','Consultation initiale','Dossier médical créé, bonne santé générale.');

-- ============================================================
-- FIN DU SCRIPT
-- ============================================================
