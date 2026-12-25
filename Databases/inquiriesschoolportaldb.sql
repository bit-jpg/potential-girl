-- phpMyAdmin SQL Dump
-- version 5.2.1
-- https://www.phpmyadmin.net/
--
-- Host: 127.0.0.1
-- Generation Time: Dec 25, 2026 at 02:43 PM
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

-- --------------------------------------------------------

--
-- Table structure for table `tbl_admin`
--

CREATE TABLE `tbl_admin` (
  `admin_id` int(10) UNSIGNED NOT NULL,
  `lname` varchar(100) NOT NULL,
  `fname` varchar(100) NOT NULL,
  `mname` varchar(100) DEFAULT NULL,
  `suffix` varchar(20) DEFAULT NULL,
  `contact_no` varchar(25) NOT NULL,
  `email` varchar(150) NOT NULL,
  `username` varchar(60) NOT NULL,
  `password_hash` varchar(255) NOT NULL,
  `role` enum('registrar','super_admin','staff') NOT NULL DEFAULT 'staff',
  `status` enum('active','inactive') NOT NULL DEFAULT 'active',
  `last_login` datetime DEFAULT NULL,
  `created_at` timestamp NOT NULL DEFAULT current_timestamp(),
  `updated_at` timestamp NOT NULL DEFAULT current_timestamp() ON UPDATE current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- --------------------------------------------------------

--
-- Table structure for table `tbl_enroll`
--

CREATE TABLE `tbl_enroll` (
  `enrollment_id` int(10) UNSIGNED NOT NULL,
  `student_id` int(10) UNSIGNED NOT NULL,
  `date_enrolled` date NOT NULL,
  `school_year` varchar(20) NOT NULL,
  `grade_level` varchar(20) NOT NULL,
  `strand` varchar(50) NOT NULL,
  `campus` enum('Harrison Campus','Naguilian Campus') NOT NULL DEFAULT 'Harrison Campus',
  `enrollment_status` enum('pending','enrolled','cancelled') NOT NULL DEFAULT 'pending',
  `handled_by_admin_id` int(10) UNSIGNED DEFAULT NULL,
  `created_at` timestamp NOT NULL DEFAULT current_timestamp(),
  `updated_at` timestamp NOT NULL DEFAULT current_timestamp() ON UPDATE current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- --------------------------------------------------------

--
-- Table structure for table `tbl_students`
--

CREATE TABLE `tbl_students` (
  `student_id` int(10) UNSIGNED NOT NULL,
  `id_no` varchar(32) NOT NULL,
  `lname` varchar(100) NOT NULL,
  `fname` varchar(100) NOT NULL,
  `mname` varchar(100) DEFAULT NULL,
  `suffix` varchar(20) DEFAULT NULL,
  `birth_date` date NOT NULL,
  `contact_no` varchar(25) NOT NULL,
  `email` varchar(150) DEFAULT NULL,
  `created_at` timestamp NOT NULL DEFAULT current_timestamp(),
  `updated_at` timestamp NOT NULL DEFAULT current_timestamp() ON UPDATE current_timestamp()
) ;

--
-- Dumping data for table `tbl_students`
--

INSERT INTO `tbl_students` (`student_id`, `id_no`, `lname`, `fname`, `mname`, `suffix`, `birth_date`, `contact_no`, `email`, `created_at`, `updated_at`) VALUES
(5, '100108', 'Bautista', 'Rusty', 'Ordonia', NULL, '2008-10-01', '09677600511', 'hunterbautista86@gmail.com', '2026-12-24 17:40:51', '2026-12-24 17:40:51'),
(8, '040109', 'Banay', 'Lanz Eljay Van', 'Ramos', NULL, '2009-04-01', '09158462526', 'banaylanz8@gmail.com', '2026-12-24 17:54:16', '2026-12-24 17:54:16'),
(9, '111408', 'Guina-ao', 'Jayden', 'Lopez', NULL, '2008-11-14', '9602746500', 'jayden2008guinaao@gmail.com', '2026-12-24 18:12:58', '2026-12-24 18:12:58'),
(10, '090108', 'Lademora', 'Gleason John', 'Novilla', NULL, '2008-09-01', '09300718679', 'gleasonlademora@gmail.com', '2026-12-24 18:15:06', '2026-12-24 18:15:06');

-- --------------------------------------------------------

--
-- Table structure for table `tbl_student_accounts`
--

CREATE TABLE `tbl_student_accounts` (
  `account_id` int(10) UNSIGNED NOT NULL,
  `student_id` int(10) UNSIGNED NOT NULL,
  `username` varchar(60) NOT NULL,
  `password_hash` varchar(255) NOT NULL,
  `status` enum('active','pending','suspended') NOT NULL DEFAULT 'pending',
  `last_login` datetime DEFAULT NULL,
  `created_at` timestamp NOT NULL DEFAULT current_timestamp(),
  `updated_at` timestamp NOT NULL DEFAULT current_timestamp() ON UPDATE current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

--
-- Dumping data for table `tbl_student_accounts`
--

INSERT INTO `tbl_student_accounts` (`account_id`, `student_id`, `username`, `password_hash`, `status`, `last_login`, `created_at`, `updated_at`) VALUES
(4, 5, 'Haunzer', '$2y$10$8G3tcPfjawQ6ZLs1xas62e52jznd2WH/mmZj4pEatOpiT2eYFnCbW', 'pending', '2026-12-25 21:16:13', '2026-12-24 17:40:51', '2026-12-25 13:16:13'),
(7, 8, 'Akumathe', '$2y$10$vefniL50T.ObzKCVlSlG6u.2vOLJu6vVjC2liXuDYe2bMx4gyDESS', 'pending', '2026-12-25 01:54:58', '2026-12-24 17:54:16', '2026-12-24 17:54:58'),
(8, 9, 'Lmao', '$2y$10$OJTYvPSzsK2w.ipq2Nw.kuN5IpIHYy4nhtX1twp3PWPtqNZVlQeB.', 'pending', '2026-12-25 02:13:46', '2026-12-24 18:12:58', '2026-12-24 18:13:46'),
(9, 10, 'Kaname', '$2y$10$yhyeLJYT56WT6BQMZneBMu65dt1DXQE8gZH9WKYd18cP0xnrYCuOS', 'pending', '2026-12-25 21:14:57', '2026-12-24 18:15:06', '2026-12-25 13:14:57');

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
  MODIFY `admin_id` int(10) UNSIGNED NOT NULL AUTO_INCREMENT;

--
-- AUTO_INCREMENT for table `tbl_enroll`
--
ALTER TABLE `tbl_enroll`
  MODIFY `enrollment_id` int(10) UNSIGNED NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=2;

--
-- AUTO_INCREMENT for table `tbl_students`
--
ALTER TABLE `tbl_students`
  MODIFY `student_id` int(10) UNSIGNED NOT NULL AUTO_INCREMENT;

--
-- AUTO_INCREMENT for table `tbl_student_accounts`
--
ALTER TABLE `tbl_student_accounts`
  MODIFY `account_id` int(10) UNSIGNED NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=10;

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
/*!40101 SET COLLATION_CONNECTION=@OLD_COLLATION_CONNECTION */;
