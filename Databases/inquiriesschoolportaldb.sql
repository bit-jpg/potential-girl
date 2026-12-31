-- phpMyAdmin SQL Dump
-- version 5.2.1
-- https://www.phpmyadmin.net/
--
-- Host: 127.0.0.1
-- Generation Time: Dec 27, 2026 at 07:12 PM
-- Server version: 10.4.32-MariaDB
-- PHP Version: 8.2.12

SET SQL_MODE = "NO_AUTO_VALUE_ON_ZERO";
START TRANSACTION;
SET time_zone = "+00:00";


/*!40101 SET @OLD_CHARACTER_SET_CLIENT=@@CHARACTER_SET_CLIENT */;
/*!40101 SET @OLD_CHARACTER_SET_RESULTS=@@CHARACTER_SET_RESULTS */;
/*!40101 SET @OLD_COLLATION_CONNECTION=@@COLLATION_CONNECTION */;
/*!40101 SET NAMES utf8mb4 */;

--
-- Database: `inquiriesschoolportaldb`
--

-- ========================================================

--
-- Table structure for table `tbl_admin`
--
-- Creation: Dec 27, 2026 at 05:41 PM
-- Last update: Dec 27, 2026 at 05:42 PM
--

CREATE TABLE `tbl_admin` (
  `admin_id` int(10) UNSIGNED NOT NULL COMMENT 'Primary key for this admin account',
  `lname` varchar(100) NOT NULL COMMENT 'Last name',
  `fname` varchar(100) NOT NULL COMMENT 'First name',
  `mname` varchar(100) DEFAULT NULL COMMENT 'Middle name. NULL when blank',
  `suffix` varchar(20) DEFAULT NULL COMMENT 'Name suffix such as Jr., Sr., II, III, or IV. NULL when none',
  `contact_no` varchar(25) NOT NULL COMMENT 'Contact phone number',
  `email` varchar(150) NOT NULL COMMENT 'Sign in identifier. Unique across admin accounts',
  `username` varchar(60) NOT NULL COMMENT 'Sign in name. Unique across admin accounts',
  `password_hash` varchar(255) NOT NULL COMMENT 'Password hash from password_hash(). Plaintext is never stored',
  `role` enum('registrar','super_admin','staff','faculty','accounting') NOT NULL DEFAULT 'staff' COMMENT 'Access role. Values follow resources/php_scripts/admin_roles.php',
  `department` enum('shs','college','both') DEFAULT NULL COMMENT 'Faculty only: level or levels whose sections they handle (SHS, College, or both). NULL for other roles',
  `num_sections` smallint(5) UNSIGNED DEFAULT NULL COMMENT 'Faculty only: number of sections they handle. NULL for other roles',
  `assigned_sections` varchar(500) DEFAULT NULL COMMENT 'Faculty only: section names separated by commas. NULL for other roles',
  `subject_mode` enum('same','different') DEFAULT NULL COMMENT 'Faculty only: same subject in all sections, or a different subject per section. NULL for other roles',
  `subjects` varchar(500) DEFAULT NULL COMMENT 'Faculty only: subjects handled, separated by commas. One subject when subject_mode is same, else one per section in assigned_sections order. NULL for other roles',
  `status` enum('active','inactive') NOT NULL DEFAULT 'active' COMMENT 'Account state. Inactive accounts cannot sign in and lose live sessions',
  `session_version` int(10) UNSIGNED NOT NULL DEFAULT 1 COMMENT 'Bumped on suspension to force sign out on the next request',
  `last_login` datetime DEFAULT NULL COMMENT 'Most recent successful sign in time. NULL if never',
  `created_at` timestamp NOT NULL DEFAULT current_timestamp() COMMENT 'Row creation time',
  `updated_at` timestamp NOT NULL DEFAULT current_timestamp() ON UPDATE current_timestamp() COMMENT 'Row last update time, maintained by the database'
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci COMMENT='Admin panel accounts for every role';

--
-- RELATIONSHIPS FOR TABLE `tbl_admin`:
--

-- ========================================================

--
-- Table structure for table `tbl_enroll`
--
-- Creation: Dec 25, 2026 at 01:41 PM
--

CREATE TABLE `tbl_enroll` (
  `enrollment_id` int(10) UNSIGNED NOT NULL COMMENT 'Primary key for this enrollment row',
  `student_id` int(10) UNSIGNED NOT NULL COMMENT 'Enrolled student. References tbl_students',
  `date_enrolled` date NOT NULL COMMENT 'Date the enrollment was encoded',
  `school_year` varchar(20) NOT NULL COMMENT 'School year for this enrollment. Unique together with student_id',
  `grade_level` varchar(20) NOT NULL COMMENT 'Grade level or year level for this enrollment',
  `strand` varchar(50) NOT NULL COMMENT 'SHS strand or college program for this enrollment',
  `campus` enum('Harrison Campus','Naguilian Campus') NOT NULL DEFAULT 'Harrison Campus' COMMENT 'Campus where this enrollment belongs',
  `enrollment_status` enum('pending','enrolled','cancelled') NOT NULL DEFAULT 'pending' COMMENT 'Workflow state: pending, enrolled, or cancelled',
  `handled_by_admin_id` int(10) UNSIGNED DEFAULT NULL COMMENT 'Admin who last handled this enrollment. NULL until handled. References tbl_admin',
  `created_at` timestamp NOT NULL DEFAULT current_timestamp() COMMENT 'Row creation time',
  `updated_at` timestamp NOT NULL DEFAULT current_timestamp() ON UPDATE current_timestamp() COMMENT 'Row last update time, maintained by the database'
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci COMMENT='One enrollment row per student per school year';

--
-- RELATIONSHIPS FOR TABLE `tbl_enroll`:
--   `handled_by_admin_id` references tbl_admin (admin_id)
--   `student_id` references tbl_students (student_id)
--

-- ========================================================

--
-- Table structure for table `tbl_students`
--
-- Creation: Dec 22, 2026 at 07:20 AM
--

CREATE TABLE `tbl_students` (
  `student_id` int(10) UNSIGNED NOT NULL COMMENT 'Primary key for this student record',
  `id_no` varchar(32) NOT NULL COMMENT 'Permanent student number. Unique',
  `lname` varchar(100) NOT NULL COMMENT 'Last name',
  `fname` varchar(100) NOT NULL COMMENT 'First name',
  `mname` varchar(100) DEFAULT NULL COMMENT 'Middle name. NULL when blank',
  `suffix` varchar(20) DEFAULT NULL COMMENT 'Name suffix such as Jr., Sr., II, III, or IV. NULL when none',
  `birth_date` date NOT NULL COMMENT 'Student birth date',
  `contact_no` varchar(25) NOT NULL COMMENT 'Student contact phone number',
  `email` varchar(150) DEFAULT NULL COMMENT 'Student email address, optional. Unique when present',
  `created_at` timestamp NOT NULL DEFAULT current_timestamp() COMMENT 'Row creation time',
  `updated_at` timestamp NOT NULL DEFAULT current_timestamp() ON UPDATE current_timestamp() COMMENT 'Row last update time, maintained by the database'
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci COMMENT='Student identity records created at registration';

--
-- RELATIONSHIPS FOR TABLE `tbl_students`:
--

-- ========================================================

--
-- Table structure for table `tbl_student_accounts`
--
-- Creation: Dec 22, 2026 at 07:20 AM
--

CREATE TABLE `tbl_student_accounts` (
  `account_id` int(10) UNSIGNED NOT NULL COMMENT 'Primary key for this portal account',
  `student_id` int(10) UNSIGNED NOT NULL COMMENT 'Owner student record. References tbl_students, one account per student',
  `username` varchar(60) NOT NULL COMMENT 'Portal sign in name. Unique',
  `password_hash` varchar(255) NOT NULL COMMENT 'Password hash from password_hash(). Plaintext is never stored',
  `status` enum('active','pending','suspended') NOT NULL DEFAULT 'pending' COMMENT 'Account state: pending until promoted, then active, or suspended',
  `last_login` datetime DEFAULT NULL COMMENT 'Most recent successful sign in time. NULL if never',
  `created_at` timestamp NOT NULL DEFAULT current_timestamp() COMMENT 'Row creation time',
  `updated_at` timestamp NOT NULL DEFAULT current_timestamp() ON UPDATE current_timestamp() COMMENT 'Row last update time, maintained by the database'
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci COMMENT='Student portal login accounts, one per student';

--
-- RELATIONSHIPS FOR TABLE `tbl_student_accounts`:
--   `student_id` references tbl_students (student_id)
--


--
-- Indexes for dumped tables
--


--
-- Indexes for table `tbl_admin`
--
ALTER TABLE `tbl_admin`
  ADD PRIMARY KEY (`admin_id`),
  ADD UNIQUE KEY `email` (`email`),
  ADD UNIQUE KEY `username` (`username`);

--
-- Indexes for table `tbl_enroll`
--
ALTER TABLE `tbl_enroll`
  ADD PRIMARY KEY (`enrollment_id`),
  ADD UNIQUE KEY `uq_enroll_student_year` (`student_id`,`school_year`),
  ADD KEY `fk_enroll_admin` (`handled_by_admin_id`);

--
-- Indexes for table `tbl_students`
--
ALTER TABLE `tbl_students`
  ADD PRIMARY KEY (`student_id`),
  ADD UNIQUE KEY `id_no` (`id_no`),
  ADD UNIQUE KEY `email` (`email`);

--
-- Indexes for table `tbl_student_accounts`
--
ALTER TABLE `tbl_student_accounts`
  ADD PRIMARY KEY (`account_id`),
  ADD UNIQUE KEY `student_id` (`student_id`),
  ADD UNIQUE KEY `username` (`username`);

--
-- AUTO_INCREMENT for dumped tables
--


--
-- AUTO_INCREMENT for table `tbl_admin`
--
ALTER TABLE `tbl_admin`
  MODIFY `admin_id` int(10) UNSIGNED NOT NULL AUTO_INCREMENT COMMENT 'Primary key for this admin account';

--
-- AUTO_INCREMENT for table `tbl_enroll`
--
ALTER TABLE `tbl_enroll`
  MODIFY `enrollment_id` int(10) UNSIGNED NOT NULL AUTO_INCREMENT COMMENT 'Primary key for this enrollment row';

--
-- AUTO_INCREMENT for table `tbl_students`
--
ALTER TABLE `tbl_students`
  MODIFY `student_id` int(10) UNSIGNED NOT NULL AUTO_INCREMENT COMMENT 'Primary key for this student record';

--
-- AUTO_INCREMENT for table `tbl_student_accounts`
--
ALTER TABLE `tbl_student_accounts`
  MODIFY `account_id` int(10) UNSIGNED NOT NULL AUTO_INCREMENT COMMENT 'Primary key for this portal account';

--
-- Constraints for dumped tables
--


--
-- Constraints for table `tbl_enroll`
--
ALTER TABLE `tbl_enroll`
  ADD CONSTRAINT `fk_enroll_admin` FOREIGN KEY (`handled_by_admin_id`) REFERENCES `tbl_admin` (`admin_id`) ON DELETE SET NULL ON UPDATE CASCADE,
  ADD CONSTRAINT `fk_enroll_student` FOREIGN KEY (`student_id`) REFERENCES `tbl_students` (`student_id`) ON DELETE CASCADE ON UPDATE CASCADE;

--
-- Constraints for table `tbl_student_accounts`
--
ALTER TABLE `tbl_student_accounts`
  ADD CONSTRAINT `fk_student_accounts_student` FOREIGN KEY (`student_id`) REFERENCES `tbl_students` (`student_id`) ON DELETE CASCADE ON UPDATE CASCADE;
COMMIT;

/*!40101 SET CHARACTER_SET_CLIENT=@OLD_CHARACTER_SET_CLIENT */;
/*!40101 SET CHARACTER_SET_RESULTS=@OLD_CHARACTER_SET_RESULTS */;
/*!40101 SET @OLD_COLLATION_CONNECTION=@@COLLATION_CONNECTION */;
