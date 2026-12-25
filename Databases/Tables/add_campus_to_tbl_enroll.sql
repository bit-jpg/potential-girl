-- Migration: add `campus` to tbl_enroll (Harrison Campus / Naguilian Campus).
--
-- Run this once against an existing database. Fresh installs do not need
-- it: inquiriesschoolportaldb.sql already creates tbl_enroll with the
-- campus column (right after `strand`, alongside school_year,
-- grade_level and strand).
--
-- Existing rows are filled with the column default ('Harrison Campus');
-- correct any of them that belong to Naguilian Campus afterwards:
--   UPDATE tbl_enroll SET campus = 'Naguilian Campus' WHERE enrollment_id = ?;
--
-- MariaDB syntax (ADD COLUMN IF NOT EXISTS) is used so re-running this
-- file on an up-to-date database is harmless. A future enrollment form
-- must supply a campus value on INSERT.

ALTER TABLE `tbl_enroll`
  ADD COLUMN IF NOT EXISTS `campus` enum('Harrison Campus','Naguilian Campus') NOT NULL DEFAULT 'Harrison Campus' AFTER `strand`;
