-- phpMyAdmin SQL Dump
-- version 5.2.2
-- https://www.phpmyadmin.net/
--
-- Host: 127.0.0.1:3306
-- Generation Time: Dec 29, 2026 at 07:44 AM
-- Server version: 12.3.4-MariaDB-log
-- PHP Version: 7.2.34

SET SQL_MODE = "NO_AUTO_VALUE_ON_ZERO";
START TRANSACTION;
SET time_zone = "+00:00";


/*!40101 SET @OLD_CHARACTER_SET_CLIENT=@@CHARACTER_SET_CLIENT */;
/*!40101 SET @OLD_CHARACTER_SET_RESULTS=@@CHARACTER_SET_RESULTS */;
/*!40101 SET @OLD_COLLATION_CONNECTION=@@COLLATION_CONNECTION */;
/*!40101 SET NAMES utf8mb4 */;

--
-- Database: `u181733893_meeting`
--

-- --------------------------------------------------------

--
-- Table structure for table `approval_notifications`
--

CREATE TABLE `approval_notifications` (
  `slot_id` int(10) UNSIGNED NOT NULL,
  `booking_version` int(10) UNSIGNED NOT NULL,
  `state` enum('pending','sent','failed') NOT NULL DEFAULT 'pending',
  `attempts` int(10) UNSIGNED NOT NULL DEFAULT 0,
  `last_attempt` datetime DEFAULT NULL,
  `sent_at` datetime DEFAULT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

--
-- Dumping data for table `approval_notifications`
--

INSERT INTO `approval_notifications` (`slot_id`, `booking_version`, `state`, `attempts`, `last_attempt`, `sent_at`) VALUES
(2, 1, 'sent', 1, '2026-12-29 07:18:39', '2026-12-29 07:18:39'),
(2, 3, 'sent', 1, '2026-12-29 07:27:25', '2026-12-29 07:27:25');

-- --------------------------------------------------------

--
-- Table structure for table `booking_request_receipts`
--

CREATE TABLE `booking_request_receipts` (
  `request_key` char(64) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
  `slot_id` int(10) UNSIGNED NOT NULL,
  `day` date NOT NULL,
  `start` time NOT NULL,
  `end` time NOT NULL,
  `created_at` timestamp NOT NULL DEFAULT current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_uca1400_ai_ci;

--
-- Dumping data for table `booking_request_receipts`
--

INSERT INTO `booking_request_receipts` (`request_key`, `slot_id`, `day`, `start`, `end`, `created_at`) VALUES
('d613e5cfb5fccdf3507023399428b09cb0c61e5229ef4e4fd2d2cfaeb048f737', 2, '2026-12-29', '11:45:00', '12:15:00', '2026-12-29 07:27:13'),
('dd1bed25a617a78dabad0c3bf6745968de534be00151a714ed7d28e379581d9e', 6, '2026-12-29', '10:30:00', '11:30:00', '2026-12-29 07:22:19'),
('fc71330d2e073189809a0b26b8173b2816aaaa3dccdfc20bd44ea3434b7237b8', 2, '2026-12-29', '11:45:00', '12:15:00', '2026-12-29 07:18:09');

-- --------------------------------------------------------

--
-- Table structure for table `meeting_settings`
--

CREATE TABLE `meeting_settings` (
  `setting_key` varchar(64) NOT NULL,
  `setting_value` varchar(254) NOT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- --------------------------------------------------------

--
-- Table structure for table `meeting_smtp_settings`
--

CREATE TABLE `meeting_smtp_settings` (
  `id` tinyint(3) UNSIGNED NOT NULL,
  `sender_email` varchar(254) NOT NULL,
  `sender_name` varchar(150) NOT NULL,
  `smtp_port` smallint(5) UNSIGNED NOT NULL DEFAULT 465,
  `password_encrypted` text NOT NULL,
  `revision` bigint(20) UNSIGNED NOT NULL DEFAULT 1,
  `last_test_at` datetime DEFAULT NULL,
  `last_test_token` char(32) DEFAULT NULL,
  `last_test_state` enum('pending','sent','failed') DEFAULT NULL,
  `last_test_error` varchar(32) DEFAULT NULL,
  `updated_at` timestamp NOT NULL DEFAULT current_timestamp() ON UPDATE current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

--
-- Dumping data for table `meeting_smtp_settings`
--

INSERT INTO `meeting_smtp_settings` (`id`, `sender_email`, `sender_name`, `smtp_port`, `password_encrypted`, `revision`, `last_test_at`, `last_test_token`, `last_test_state`, `last_test_error`, `updated_at`) VALUES
(1, 'info@igcc.digital', 'لجنة مكافحة الكسب غير المشروع', 465, 'iPRvc85Cz1rq7f2BpFzSUuVplssFAUZ0wWfjBdxRhMD+Ed7USilZkq/l', 2, '2026-12-21 11:43:03', 'd4d6a1bbfc389a3933423f1919a47662', 'sent', NULL, '2026-12-21 11:43:05');

-- --------------------------------------------------------

--
-- Table structure for table `schedule_days`
--

CREATE TABLE `schedule_days` (
  `day` date NOT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

--
-- Dumping data for table `schedule_days`
--

INSERT INTO `schedule_days` (`day`) VALUES
('2026-12-29');

-- --------------------------------------------------------

--
-- Table structure for table `schedule_mutex`
--

CREATE TABLE `schedule_mutex` (
  `id` int(11) NOT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

--
-- Dumping data for table `schedule_mutex`
--

INSERT INTO `schedule_mutex` (`id`) VALUES
(1);

-- --------------------------------------------------------

--
-- Table structure for table `slots`
--

CREATE TABLE `slots` (
  `id` int(10) UNSIGNED NOT NULL,
  `day` date NOT NULL,
  `start` time NOT NULL,
  `end` time NOT NULL,
  `status` enum('available','pending','approved') NOT NULL DEFAULT 'available',
  `name` varchar(150) DEFAULT NULL,
  `phone` varchar(30) DEFAULT NULL,
  `email` varchar(254) DEFAULT NULL,
  `reason` text DEFAULT NULL,
  `attachment` varchar(255) DEFAULT NULL,
  `booking_version` int(10) UNSIGNED NOT NULL DEFAULT 0,
  `interview_notes` text DEFAULT NULL,
  `attendance` enum('unknown','attended','absent') NOT NULL DEFAULT 'unknown'
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

--
-- Dumping data for table `slots`
--

INSERT INTO `slots` (`id`, `day`, `start`, `end`, `status`, `name`, `phone`, `email`, `reason`, `attachment`, `booking_version`, `interview_notes`, `attendance`) VALUES
(2, '2026-12-29', '11:45:00', '12:15:00', 'approved', 'سارة ممتاز الارناؤوط', '0938885630', 'sarah.arnaout02@gmail.com', '2213', NULL, 3, NULL, 'unknown'),
(6, '2026-12-29', '10:30:00', '10:36:00', 'approved', 'Sarah Arnaout', '0938885630', '', 'زيارة عمل', NULL, 1, 'طلب منهه اعادة الزيارة', 'attended'),
(7, '2026-12-29', '13:00:00', '14:00:00', 'available', NULL, NULL, NULL, NULL, NULL, 0, NULL, 'unknown');

-- --------------------------------------------------------

--
-- Table structure for table `users`
--

CREATE TABLE `users` (
  `id` int(10) UNSIGNED NOT NULL,
  `username` varchar(100) NOT NULL,
  `full_name` varchar(150) NOT NULL,
  `password_hash` varchar(255) NOT NULL,
  `role` enum('admin','user') NOT NULL DEFAULT 'user',
  `is_active` tinyint(1) NOT NULL DEFAULT 1,
  `last_login` datetime DEFAULT NULL,
  `created_at` timestamp NULL DEFAULT current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

--
-- Dumping data for table `users`
--

INSERT INTO `users` (`id`, `username`, `full_name`, `password_hash`, `role`, `is_active`, `last_login`, `created_at`) VALUES
(1, 'admin', 'مدير النظام', '$2y$10$K5kTfX6fxtOVD78k29qeL./GidxEhIHyjsqpCgqZZm5hoszKFWFAC', 'admin', 1, '2026-12-29 07:03:15', '2026-12-20 11:26:35');

-- --------------------------------------------------------

--
-- Table structure for table `visit_archive`
--

CREATE TABLE `visit_archive` (
  `id` int(10) UNSIGNED NOT NULL,
  `slot_id` int(10) UNSIGNED NOT NULL,
  `day` date NOT NULL,
  `start` time NOT NULL,
  `end` time NOT NULL,
  `name` varchar(150) DEFAULT NULL,
  `phone` varchar(30) DEFAULT NULL,
  `email` varchar(254) DEFAULT NULL,
  `reason` text DEFAULT NULL,
  `attachment` varchar(255) DEFAULT NULL,
  `rejected_at` timestamp NULL DEFAULT current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

--
-- Dumping data for table `visit_archive`
--

INSERT INTO `visit_archive` (`id`, `slot_id`, `day`, `start`, `end`, `name`, `phone`, `email`, `reason`, `attachment`, `rejected_at`) VALUES
(1, 2, '2026-12-29', '11:45:00', '12:15:00', 'ساره الارناؤوط', '0938885620', 'sarah.arnaout02@gmail.con', 'زيارة عمل', NULL, '2026-12-29 07:23:40');

-- --------------------------------------------------------

--
-- Table structure for table `weekly_rules`
--

CREATE TABLE `weekly_rules` (
  `effective` date NOT NULL,
  `weekdays` varchar(20) NOT NULL,
  `start_time` time NOT NULL,
  `end_time` time NOT NULL,
  `duration` smallint(5) UNSIGNED NOT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_uca1400_ai_ci;

--
-- Indexes for dumped tables
--

--
-- Indexes for table `approval_notifications`
--
ALTER TABLE `approval_notifications`
  ADD PRIMARY KEY (`slot_id`,`booking_version`);

--
-- Indexes for table `booking_request_receipts`
--
ALTER TABLE `booking_request_receipts`
  ADD PRIMARY KEY (`request_key`);

--
-- Indexes for table `meeting_settings`
--
ALTER TABLE `meeting_settings`
  ADD PRIMARY KEY (`setting_key`);

--
-- Indexes for table `meeting_smtp_settings`
--
ALTER TABLE `meeting_smtp_settings`
  ADD PRIMARY KEY (`id`);

--
-- Indexes for table `schedule_days`
--
ALTER TABLE `schedule_days`
  ADD PRIMARY KEY (`day`);

--
-- Indexes for table `schedule_mutex`
--
ALTER TABLE `schedule_mutex`
  ADD PRIMARY KEY (`id`);

--
-- Indexes for table `slots`
--
ALTER TABLE `slots`
  ADD PRIMARY KEY (`id`),
  ADD UNIQUE KEY `unique_slot` (`day`,`start`);

--
-- Indexes for table `users`
--
ALTER TABLE `users`
  ADD PRIMARY KEY (`id`),
  ADD UNIQUE KEY `username` (`username`);

--
-- Indexes for table `visit_archive`
--
ALTER TABLE `visit_archive`
  ADD PRIMARY KEY (`id`),
  ADD KEY `day` (`day`);

--
-- Indexes for table `weekly_rules`
--
ALTER TABLE `weekly_rules`
  ADD PRIMARY KEY (`effective`);

--
-- AUTO_INCREMENT for dumped tables
--

--
-- AUTO_INCREMENT for table `slots`
--
ALTER TABLE `slots`
  MODIFY `id` int(10) UNSIGNED NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=8;

--
-- AUTO_INCREMENT for table `users`
--
ALTER TABLE `users`
  MODIFY `id` int(10) UNSIGNED NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=2;

--
-- AUTO_INCREMENT for table `visit_archive`
--
ALTER TABLE `visit_archive`
  MODIFY `id` int(10) UNSIGNED NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=2;

--
-- Constraints for dumped tables
--

--
-- Constraints for table `slots`
--
ALTER TABLE `slots`
  ADD CONSTRAINT `1` FOREIGN KEY (`day`) REFERENCES `schedule_days` (`day`);
COMMIT;

/*!40101 SET CHARACTER_SET_CLIENT=@OLD_CHARACTER_SET_CLIENT */;
/*!40101 SET CHARACTER_SET_RESULTS=@OLD_CHARACTER_SET_RESULTS */;
/*!40101 SET COLLATION_CONNECTION=@OLD_COLLATION_CONNECTION */;
