SET SQL_MODE = "NO_AUTO_VALUE_ON_ZERO";
START TRANSACTION;
SET time_zone = "+00:00";


CREATE TABLE `patients` (
  `id` int(11) NOT NULL,
  `user_id` int(11) DEFAULT NULL,
  `full_name` varchar(100) NOT NULL,
  `age` int(11) NOT NULL,
  `sex` enum('Male','Female','Other') NOT NULL,
  `contact_no` varchar(20) NOT NULL,
  `address` varchar(255) NOT NULL,
  `classification` enum('Emergency','Pregnant','PWD','Senior Citizen','Regular Patient') NOT NULL DEFAULT 'Regular Patient',
  `updated_at` timestamp NULL DEFAULT current_timestamp() ON UPDATE current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;


INSERT INTO `patients` (`id`, `user_id`, `full_name`, `age`, `sex`, `contact_no`, `address`, `classification`, `updated_at`) VALUES
(1, 1, 'Benj Ali O. Mansurate', 20, 'Male', '01823912', 'Bagong Silang, Sucat Muntinlupa', 'Regular Patient', '2026-11-25 14:21:22'),
(2, NULL, 'Renzo Nase', 19, 'Male', '812391983', 'Bagong Silang, Sucat, Muntinlupa', 'Emergency', '2026-11-25 13:02:27'),
(3, NULL, 'Renzo Nase', 19, 'Male', '1726381281', 'Bagong Silang, Sucat, Muntinlupa', 'Regular Patient', '2026-11-25 13:08:59'),
(4, NULL, 'Renzo Nase', 19, 'Male', '1726381281', 'Bagong Silang, Sucat, Muntinlupa', 'Regular Patient', '2026-11-25 13:09:07'),
(5, NULL, 'Renzo Nase', 19, 'Male', '1726381281', 'Bagong Silang, Sucat, Muntinlupa', 'Regular Patient', '2026-11-25 13:09:10');


CREATE TABLE `queue_entries` (
  `id` int(11) NOT NULL,
  `patient_id` int(11) NOT NULL,
  `queue_number` varchar(20) NOT NULL,
  `service_type` varchar(100) NOT NULL DEFAULT 'General Consultation',
  `appointment_date` date NOT NULL,
  `priority_level` tinyint(4) NOT NULL DEFAULT 5,
  `status` enum('Waiting','In Progress','Completed','Cancelled') NOT NULL DEFAULT 'Waiting',
  `created_at` timestamp NULL DEFAULT current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;


INSERT INTO `queue_entries` (`id`, `patient_id`, `queue_number`, `service_type`, `appointment_date`, `priority_level`, `status`, `created_at`) VALUES
(1, 1, 'Q-001', 'General Consultation', '2026-11-25', 5, 'Completed', '2026-11-25 12:57:17'),
(2, 2, 'Q-002', 'General Consultation', '2026-11-25', 1, 'Completed', '2026-11-25 13:02:27'),
(3, 3, 'Q-003', 'General Consultation', '2026-11-25', 5, 'Completed', '2026-11-25 13:08:59'),
(4, 4, 'Q-004', 'General Consultation', '2026-11-25', 5, 'Completed', '2026-11-25 13:09:07'),
(5, 5, 'Q-005', 'General Consultation', '2026-11-25', 5, 'Completed', '2026-11-25 13:09:10'),
(6, 1, 'Q-006', 'General Consultation', '2026-11-25', 5, 'Cancelled', '2026-11-25 13:40:34'),
(7, 1, 'Q-007', 'General Consultation', '2026-11-25', 4, 'Completed', '2026-11-25 13:42:18'),
(8, 1, 'Q-008', 'General Consultation', '2026-11-25', 4, 'Cancelled', '2026-11-25 13:48:16'),
(9, 1, 'Q-009', 'General Consultation', '2026-11-25', 4, 'Cancelled', '2026-11-25 13:54:39'),
(10, 1, 'Q-010', 'General Consultation', '2026-11-25', 4, 'Cancelled', '2026-11-25 14:03:46'),
(11, 1, 'Q-011', 'General Consultation', '2026-11-25', 4, 'Cancelled', '2026-11-25 14:04:01'),
(12, 1, 'Q-012', 'General Consultation', '2026-11-25', 4, 'Cancelled', '2026-11-25 14:04:15'),
(13, 1, 'Q-013', 'General Consultation', '2026-11-25', 4, 'Cancelled', '2026-11-25 14:04:21'),
(14, 1, 'Q-014', 'General Consultation', '2026-11-25', 4, 'Cancelled', '2026-11-25 14:06:38'),
(15, 1, 'Q-015', 'General Consultation', '2026-11-25', 4, 'Cancelled', '2026-11-25 14:06:44'),
(16, 1, 'Q-016', 'General Consultation', '2026-11-25', 4, 'Cancelled', '2026-11-25 14:08:57'),
(17, 1, 'Q-017', 'General Consultation', '2026-11-25', 5, 'Completed', '2026-11-25 14:22:03'),
(18, 1, 'Q-018', 'General Consultation', '2026-11-25', 5, 'Cancelled', '2026-11-25 14:22:11'),
(19, 1, 'Q-019', 'General Consultation', '2026-11-25', 5, 'Cancelled', '2026-11-25 14:25:20'),
(20, 1, 'Q-020', 'General Consultation', '2026-11-25', 5, 'Completed', '2026-11-25 14:25:46');


CREATE TABLE `users` (
  `id` int(11) NOT NULL,
  `full_name` varchar(100) NOT NULL,
  `email` varchar(120) NOT NULL,
  `password_hash` varchar(255) NOT NULL,
  `role` enum('patient','staff') NOT NULL DEFAULT 'patient',
  `created_at` timestamp NULL DEFAULT current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;


INSERT INTO `users` (`id`, `full_name`, `email`, `password_hash`, `role`, `created_at`) VALUES
(1, 'Benj Ali O. Mansurate', 'fafabie@example.com', '$2y$12$tI3NlKp8VeeywRaTDn1dgOPr0WW5Tn8Ovw2BoZBRFB9ELS66n5DJq', 'patient', '2026-11-25 12:49:02'),
(2, 'Carl Zeus C. Mendoza', 'nyxs@example.com', '$2y$12$qtjXjCWKqilEg4w2t8WQ0.GAROgAu8DDDoOPIfVbnc4ATpLLwpE5i', 'staff', '2026-11-25 13:00:11');

ALTER TABLE `patients`
  ADD PRIMARY KEY (`id`),
  ADD UNIQUE KEY `user_id` (`user_id`);

ALTER TABLE `queue_entries`
  ADD PRIMARY KEY (`id`),
  ADD KEY `patient_id` (`patient_id`);

ALTER TABLE `users`
  ADD PRIMARY KEY (`id`),
  ADD UNIQUE KEY `email` (`email`);


ALTER TABLE `patients`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=6;

ALTER TABLE `queue_entries`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=21;

ALTER TABLE `users`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=3;


ALTER TABLE `patients`
  ADD CONSTRAINT `patients_ibfk_1` FOREIGN KEY (`user_id`) REFERENCES `users` (`id`) ON DELETE SET NULL;

ALTER TABLE `queue_entries`
  ADD CONSTRAINT `queue_entries_ibfk_1` FOREIGN KEY (`patient_id`) REFERENCES `patients` (`id`) ON DELETE CASCADE;
COMMIT;
