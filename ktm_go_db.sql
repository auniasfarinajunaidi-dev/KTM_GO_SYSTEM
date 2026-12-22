-- phpMyAdmin SQL Dump
-- version 5.2.1
-- https://www.phpmyadmin.net/
--
-- Host: 127.0.0.1
-- Generation Time: Dec 19, 2026 at 08:35 AM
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
-- Database: `ktm_go_db`
--

-- --------------------------------------------------------

--
-- Table structure for table `activity_logs`
--

CREATE TABLE `activity_logs` (
  `log_id` int(11) NOT NULL,
  `user_id` int(11) DEFAULT NULL,
  `user_role` enum('user','admin','system') NOT NULL DEFAULT 'user',
  `action_type` varchar(50) NOT NULL,
  `description` text NOT NULL,
  `ip_address` varchar(45) DEFAULT NULL,
  `created_at` timestamp NOT NULL DEFAULT current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

--
-- Dumping data for table `activity_logs`
--

INSERT INTO `activity_logs` (`log_id`, `user_id`, `user_role`, `action_type`, `description`, `ip_address`, `created_at`) VALUES
(1, 2, 'user', 'LOGIN', 'Signed into KTM GO account.', '::1', '2026-12-19 06:57:29'),
(2, 1, 'admin', 'LOGIN', 'Signed into KTM GO account.', '::1', '2026-12-19 07:09:16'),
(3, 1, 'admin', 'LOGOUT', 'Signed out of KTM GO account.', '::1', '2026-12-19 07:15:39');

-- --------------------------------------------------------

--
-- Table structure for table `bookings`
--

CREATE TABLE `bookings` (
  `bookings_id` int(11) NOT NULL,
  `bookings_user_id` int(11) NOT NULL,
  `bookings_schedule_id` int(11) NOT NULL,
  `bookings_booking_date` timestamp NOT NULL DEFAULT current_timestamp(),
  `bookings_quantity` int(11) NOT NULL,
  `bookings_total_price` decimal(10,2) NOT NULL,
  `bookings_status` enum('pending','confirmed','cancelled','refund_requested','refunded') DEFAULT 'pending',
  `bookings_cancel_reason` varchar(255) DEFAULT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

--
-- Dumping data for table `bookings`
--

INSERT INTO `bookings` (`bookings_id`, `bookings_user_id`, `bookings_schedule_id`, `bookings_booking_date`, `bookings_quantity`, `bookings_total_price`, `bookings_status`, `bookings_cancel_reason`) VALUES
(1, 2, 2, '2026-12-12 19:33:02', 1, 79.00, 'confirmed', NULL),
(2, 2, 3, '2026-12-12 20:05:16', 2, 72.00, 'refunded', 'Booked wrong date or time'),
(5, 2, 1, '2026-12-12 20:56:19', 1, 59.00, 'confirmed', NULL);

-- --------------------------------------------------------

--
-- Table structure for table `booking_passengers`
--

CREATE TABLE `booking_passengers` (
  `bp_id` int(11) NOT NULL,
  `bp_booking_id` int(11) NOT NULL,
  `bp_schedule_id` int(11) NOT NULL,
  `bp_seat_number` varchar(10) NOT NULL,
  `bp_passenger_name` varchar(150) NOT NULL,
  `bp_passenger_ic` varchar(30) NOT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

--
-- Dumping data for table `booking_passengers`
--

INSERT INTO `booking_passengers` (`bp_id`, `bp_booking_id`, `bp_schedule_id`, `bp_seat_number`, `bp_passenger_name`, `bp_passenger_ic`) VALUES
(1, 2, 3, 'A-05A', 'alisya maisarah', '1234567890'),
(2, 2, 3, 'A-05B', 'nabil ahmad ilias', '1234567980'),
(5, 5, 0, 'A-05A', 'alisya maisarah', '071226110062');

-- --------------------------------------------------------

--
-- Table structure for table `lost_found_items`
--

CREATE TABLE `lost_found_items` (
  `lf_id` int(11) NOT NULL,
  `lf_user_id` int(11) DEFAULT NULL,
  `lf_booking_id` int(11) DEFAULT NULL,
  `lf_type` enum('lost','found') NOT NULL DEFAULT 'lost',
  `lf_item_name` varchar(120) NOT NULL,
  `lf_category` varchar(60) NOT NULL,
  `lf_description` text NOT NULL,
  `lf_train_info` varchar(150) DEFAULT NULL,
  `lf_seat_coach` varchar(50) DEFAULT NULL,
  `lf_incident_date` date DEFAULT NULL,
  `lf_contact_phone` varchar(30) DEFAULT NULL,
  `lf_status` enum('reported','searching','found_at_station','claim_pending','returned') NOT NULL DEFAULT 'reported',
  `lf_claim_note` text DEFAULT NULL,
  `lf_created_at` timestamp NOT NULL DEFAULT current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

--
-- Dumping data for table `lost_found_items`
--

INSERT INTO `lost_found_items` (`lf_id`, `lf_user_id`, `lf_booking_id`, `lf_type`, `lf_item_name`, `lf_category`, `lf_description`, `lf_train_info`, `lf_seat_coach`, `lf_incident_date`, `lf_contact_phone`, `lf_status`, `lf_claim_note`, `lf_created_at`) VALUES
(1, NULL, NULL, 'found', 'Black Herschel Backpack', 'Bag / Luggage', 'Found on overhead luggage rack after arrival at KL Sentral. Contains notebook and charger.', 'ETS Platinum 9321 (BTW -> KLS)', 'Coach B - Seat 04A', '2026-12-13', NULL, 'found_at_station', NULL, '2026-12-13 14:53:14'),
(2, NULL, NULL, 'found', 'Apple AirPods Pro (White Case)', 'Electronics', 'Found near power outlet under window seat. Kept safely at Ipoh Station Customer Service counter.', 'ETS Gold 9104 (KLS -> IPH)', 'Coach A - Seat 02D', '2026-12-13', NULL, 'found_at_station', NULL, '2026-12-13 14:53:14');

-- --------------------------------------------------------

--
-- Table structure for table `payments`
--

CREATE TABLE `payments` (
  `payments_id` int(11) NOT NULL,
  `payments_booking_id` int(11) NOT NULL,
  `payments_amount` decimal(10,2) NOT NULL,
  `payments_method` varchar(50) DEFAULT NULL,
  `payments_transaction_id` varchar(100) DEFAULT NULL,
  `payments_payment_date` timestamp NOT NULL DEFAULT current_timestamp(),
  `payments_status` enum('pending','successful','failed','refunded') DEFAULT 'pending'
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

--
-- Dumping data for table `payments`
--

INSERT INTO `payments` (`payments_id`, `payments_booking_id`, `payments_amount`, `payments_method`, `payments_transaction_id`, `payments_payment_date`, `payments_status`) VALUES
(1, 1, 79.00, 'Touch \'n Go eWallet', 'TXN-6B1DA16E1869B', '2026-12-12 19:33:02', 'successful'),
(2, 2, 72.00, 'Touch \'n Go eWallet', 'TXN-6B1DA8FC8D72F', '2026-12-12 20:05:16', 'refunded'),
(5, 5, 59.00, 'Credit / Debit Card', 'TXN-20261212-5C740C', '2026-12-12 20:56:19', 'successful');

-- --------------------------------------------------------

--
-- Table structure for table `railpoints`
--

CREATE TABLE `railpoints` (
  `railpoints_id` int(11) NOT NULL,
  `railpoints_user_id` int(11) NOT NULL,
  `railpoints_points` int(11) NOT NULL DEFAULT 0,
  `railpoints_type` enum('earned','redeemed') NOT NULL,
  `railpoints_description` varchar(255) DEFAULT NULL,
  `railpoints_created_at` timestamp NOT NULL DEFAULT current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

--
-- Dumping data for table `railpoints`
--

INSERT INTO `railpoints` (`railpoints_id`, `railpoints_user_id`, `railpoints_points`, `railpoints_type`, `railpoints_description`, `railpoints_created_at`) VALUES
(1, 2, 790, 'earned', 'Earned from Booking #1 (KLS to BWH)', '2026-12-12 19:33:02'),
(2, 2, 720, 'earned', 'Earned from Booking #2 (KLS to IPH)', '2026-12-12 20:05:16'),
(3, 2, 1200, 'redeemed', 'Redeemed: Business Class Seat Upgrade', '2026-12-12 20:08:26'),
(6, 2, 590, 'earned', 'Ticket Purchase (#KTM-00005)', '2026-12-12 20:56:19'),
(7, 2, 50, 'earned', 'Daily Spin Bonus: +50 RailPoints', '2026-12-13 15:36:31');

-- --------------------------------------------------------

--
-- Table structure for table `rewards`
--

CREATE TABLE `rewards` (
  `rewards_id` int(11) NOT NULL,
  `rewards_name` varchar(100) NOT NULL,
  `rewards_description` text DEFAULT NULL,
  `rewards_points_required` int(11) NOT NULL,
  `rewards_quantity` int(11) DEFAULT 0,
  `rewards_status` enum('available','unavailable') DEFAULT 'available'
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

--
-- Dumping data for table `rewards`
--

INSERT INTO `rewards` (`rewards_id`, `rewards_name`, `rewards_description`, `rewards_points_required`, `rewards_quantity`, `rewards_status`) VALUES
(1, 'RM 5 ETS Ticket Voucher', 'Enjoy RM 5 instant discount on your next ETS Gold or Platinum booking.', 300, 50, 'available'),
(2, 'Free Coffee & Pastry at KL Sentral', 'Redeem a complimentary hot coffee and croissant at KTM GO Lounge, KL Sentral.', 500, 30, 'available'),
(3, 'Business Class Seat Upgrade', 'Upgrade one standard ETS seat to Business Class for a more spacious journey.', 1200, 14, 'available'),
(4, 'RM 20 Intercity Family Pass', 'Get RM 20 off when booking 2 or more KTM Intercity tickets in a single transaction.', 1500, 25, 'available');

-- --------------------------------------------------------

--
-- Table structure for table `schedules`
--

CREATE TABLE `schedules` (
  `schedules_id` int(11) NOT NULL,
  `schedules_train_id` int(11) NOT NULL,
  `schedules_departure_station` int(11) NOT NULL,
  `schedules_arrival_station` int(11) NOT NULL,
  `schedules_departure_time` datetime NOT NULL,
  `schedules_arrival_time` datetime NOT NULL,
  `schedules_ticket_price` decimal(10,2) NOT NULL,
  `schedules_status` enum('available','cancelled') DEFAULT 'available'
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

--
-- Dumping data for table `schedules`
--

INSERT INTO `schedules` (`schedules_id`, `schedules_train_id`, `schedules_departure_station`, `schedules_arrival_station`, `schedules_departure_time`, `schedules_arrival_time`, `schedules_ticket_price`, `schedules_status`) VALUES
(1, 1, 1, 2, '2026-12-14 08:30:00', '2026-12-14 12:45:00', 59.00, 'available'),
(2, 2, 1, 2, '2026-12-14 14:15:00', '2026-12-14 18:10:00', 79.00, 'available'),
(3, 1, 1, 3, '2026-12-14 09:00:00', '2026-12-14 11:25:00', 36.00, 'available'),
(4, 3, 1, 4, '2026-12-14 10:00:00', '2026-12-14 15:30:00', 45.00, 'available'),
(5, 2, 2, 1, '2026-12-14 16:00:00', '2026-12-14 20:05:00', 79.00, 'available');

-- --------------------------------------------------------

--
-- Table structure for table `stations`
--

CREATE TABLE `stations` (
  `stations_id` int(11) NOT NULL,
  `stations_name` varchar(100) NOT NULL,
  `stations_code` varchar(20) DEFAULT NULL,
  `stations_location` varchar(255) DEFAULT NULL,
  `stations_state` varchar(100) DEFAULT NULL,
  `stations_status` enum('active','inactive') DEFAULT 'active'
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

--
-- Dumping data for table `stations`
--

INSERT INTO `stations` (`stations_id`, `stations_name`, `stations_code`, `stations_location`, `stations_state`, `stations_status`) VALUES
(1, 'KL Sentral', 'KLS', 'Brickfields, Kuala Lumpur', 'Kuala Lumpur', 'active'),
(2, 'Butterworth', 'BWH', 'Penang Sentral, Butterworth', 'Pulau Pinang', 'active'),
(3, 'Ipoh', 'IPH', 'Jalan Panglima Bukit Gantang Wahab', 'Perak', 'active'),
(4, 'JB Sentral', 'JBS', 'Bukit Chagar, Johor Bahru', 'Johor', 'active'),
(5, 'Padang Besar', 'PBR', 'Padang Besar', 'Perlis', 'active'),
(6, 'Gemas', 'GMS', 'Gemas', 'Negeri Sembilan', 'active');

-- --------------------------------------------------------

--
-- Table structure for table `trains`
--

CREATE TABLE `trains` (
  `trains_id` int(11) NOT NULL,
  `trains_name` varchar(100) NOT NULL,
  `trains_type` varchar(50) DEFAULT NULL,
  `trains_capacity` int(11) DEFAULT NULL,
  `trains_status` enum('active','inactive','maintenance') DEFAULT 'active'
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

--
-- Dumping data for table `trains`
--

INSERT INTO `trains` (`trains_id`, `trains_name`, `trains_type`, `trains_capacity`, `trains_status`) VALUES
(1, 'ETS Gold 9022', 'ETS', 312, 'active'),
(2, 'ETS Platinum 9174', 'ETS', 312, 'active'),
(3, 'Ekspres Selatan 41', 'Intercity', 240, 'active');

-- --------------------------------------------------------

--
-- Table structure for table `users`
--

CREATE TABLE `users` (
  `users_id` int(11) NOT NULL,
  `users_full_name` varchar(100) NOT NULL,
  `users_username` varchar(50) NOT NULL,
  `users_email` varchar(100) NOT NULL,
  `users_password` varchar(255) NOT NULL,
  `users_phone_number` varchar(15) DEFAULT NULL,
  `users_ic_number` varchar(20) DEFAULT NULL,
  `users_gender` varchar(10) DEFAULT NULL,
  `users_date_of_birth` date DEFAULT NULL,
  `users_address` text DEFAULT NULL,
  `users_profile_picture` varchar(255) DEFAULT NULL,
  `users_role` enum('admin','user') DEFAULT 'user',
  `users_status` enum('active','inactive') DEFAULT 'active',
  `users_created_at` timestamp NOT NULL DEFAULT current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

--
-- Dumping data for table `users`
--

INSERT INTO `users` (`users_id`, `users_full_name`, `users_username`, `users_email`, `users_password`, `users_phone_number`, `users_ic_number`, `users_gender`, `users_date_of_birth`, `users_address`, `users_profile_picture`, `users_role`, `users_status`, `users_created_at`) VALUES
(1, 'NUR AUNI ASFARINA JUNAIDI', 'aunirina13', 'auniasfarinajunaidi@gmail.com', '$2y$10$mRUir5ZfakJy/6uP/OO.heoaLYokbklFbNynFV/3dAS3uyRP4q1Fe', '01125766417', '050713110062', NULL, NULL, NULL, NULL, 'admin', 'active', '2026-12-12 17:03:56'),
(2, 'alisya maisarah', 'alisyamysarah', 'alisyamaisarah@gmail.com', '$2y$10$s56TQyjb2y.Btsh7byzQjelx7u9SWFz7medaC7Rcv0QKuT./dmSDC', '0132351345', '071226110062', NULL, NULL, NULL, NULL, 'user', 'active', '2026-12-12 18:36:17');

-- --------------------------------------------------------

--
-- Table structure for table `user_badges`
--

CREATE TABLE `user_badges` (
  `user_badges_id` int(11) NOT NULL,
  `user_badges_user_id` int(11) NOT NULL,
  `user_badges_name` varchar(100) NOT NULL,
  `user_badges_description` text DEFAULT NULL,
  `user_badges_date_earned` timestamp NOT NULL DEFAULT current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

--
-- Dumping data for table `user_badges`
--

INSERT INTO `user_badges` (`user_badges_id`, `user_badges_user_id`, `user_badges_name`, `user_badges_description`, `user_badges_date_earned`) VALUES
(1, 2, 'First Journey Explorer', 'Completed your first train ticket booking on KTM GO.', '2026-12-12 19:33:46'),
(2, 2, 'Smart Reward Redeemer', 'Redeemed your first exclusive reward using RailPoints.', '2026-12-12 20:08:26');

-- --------------------------------------------------------

--
-- Table structure for table `user_vouchers`
--

CREATE TABLE `user_vouchers` (
  `uv_id` int(11) NOT NULL,
  `uv_user_id` int(11) NOT NULL,
  `uv_reward_id` int(11) NOT NULL,
  `uv_title` varchar(150) NOT NULL,
  `uv_code` varchar(30) NOT NULL,
  `uv_discount_amount` decimal(10,2) NOT NULL DEFAULT 5.00,
  `uv_status` enum('active','used') NOT NULL DEFAULT 'active',
  `uv_created_at` timestamp NOT NULL DEFAULT current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

--
-- Indexes for dumped tables
--

--
-- Indexes for table `activity_logs`
--
ALTER TABLE `activity_logs`
  ADD PRIMARY KEY (`log_id`),
  ADD KEY `user_id` (`user_id`);

--
-- Indexes for table `bookings`
--
ALTER TABLE `bookings`
  ADD PRIMARY KEY (`bookings_id`),
  ADD KEY `fk_bookings_user` (`bookings_user_id`),
  ADD KEY `fk_bookings_schedule` (`bookings_schedule_id`);

--
-- Indexes for table `booking_passengers`
--
ALTER TABLE `booking_passengers`
  ADD PRIMARY KEY (`bp_id`),
  ADD KEY `bp_booking_id` (`bp_booking_id`),
  ADD KEY `bp_schedule_id` (`bp_schedule_id`);

--
-- Indexes for table `lost_found_items`
--
ALTER TABLE `lost_found_items`
  ADD PRIMARY KEY (`lf_id`);

--
-- Indexes for table `payments`
--
ALTER TABLE `payments`
  ADD PRIMARY KEY (`payments_id`),
  ADD KEY `fk_payments_booking` (`payments_booking_id`);

--
-- Indexes for table `railpoints`
--
ALTER TABLE `railpoints`
  ADD PRIMARY KEY (`railpoints_id`),
  ADD KEY `fk_railpoints_user` (`railpoints_user_id`);

--
-- Indexes for table `rewards`
--
ALTER TABLE `rewards`
  ADD PRIMARY KEY (`rewards_id`);

--
-- Indexes for table `schedules`
--
ALTER TABLE `schedules`
  ADD PRIMARY KEY (`schedules_id`),
  ADD KEY `fk_schedules_train` (`schedules_train_id`),
  ADD KEY `fk_schedules_departure` (`schedules_departure_station`),
  ADD KEY `fk_schedules_arrival` (`schedules_arrival_station`);

--
-- Indexes for table `stations`
--
ALTER TABLE `stations`
  ADD PRIMARY KEY (`stations_id`);

--
-- Indexes for table `trains`
--
ALTER TABLE `trains`
  ADD PRIMARY KEY (`trains_id`);

--
-- Indexes for table `users`
--
ALTER TABLE `users`
  ADD PRIMARY KEY (`users_id`),
  ADD UNIQUE KEY `users_username` (`users_username`),
  ADD UNIQUE KEY `users_email` (`users_email`);

--
-- Indexes for table `user_badges`
--
ALTER TABLE `user_badges`
  ADD PRIMARY KEY (`user_badges_id`),
  ADD KEY `fk_user_badges_user` (`user_badges_user_id`);

--
-- Indexes for table `user_vouchers`
--
ALTER TABLE `user_vouchers`
  ADD PRIMARY KEY (`uv_id`),
  ADD UNIQUE KEY `uv_code` (`uv_code`),
  ADD KEY `uv_user_id` (`uv_user_id`);

--
-- AUTO_INCREMENT for dumped tables
--

--
-- AUTO_INCREMENT for table `activity_logs`
--
ALTER TABLE `activity_logs`
  MODIFY `log_id` int(11) NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=4;

--
-- AUTO_INCREMENT for table `bookings`
--
ALTER TABLE `bookings`
  MODIFY `bookings_id` int(11) NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=6;

--
-- AUTO_INCREMENT for table `booking_passengers`
--
ALTER TABLE `booking_passengers`
  MODIFY `bp_id` int(11) NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=6;

--
-- AUTO_INCREMENT for table `lost_found_items`
--
ALTER TABLE `lost_found_items`
  MODIFY `lf_id` int(11) NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=3;

--
-- AUTO_INCREMENT for table `payments`
--
ALTER TABLE `payments`
  MODIFY `payments_id` int(11) NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=6;

--
-- AUTO_INCREMENT for table `railpoints`
--
ALTER TABLE `railpoints`
  MODIFY `railpoints_id` int(11) NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=8;

--
-- AUTO_INCREMENT for table `rewards`
--
ALTER TABLE `rewards`
  MODIFY `rewards_id` int(11) NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=5;

--
-- AUTO_INCREMENT for table `schedules`
--
ALTER TABLE `schedules`
  MODIFY `schedules_id` int(11) NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=6;

--
-- AUTO_INCREMENT for table `stations`
--
ALTER TABLE `stations`
  MODIFY `stations_id` int(11) NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=7;

--
-- AUTO_INCREMENT for table `trains`
--
ALTER TABLE `trains`
  MODIFY `trains_id` int(11) NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=4;

--
-- AUTO_INCREMENT for table `users`
--
ALTER TABLE `users`
  MODIFY `users_id` int(11) NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=3;

--
-- AUTO_INCREMENT for table `user_badges`
--
ALTER TABLE `user_badges`
  MODIFY `user_badges_id` int(11) NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=3;

--
-- AUTO_INCREMENT for table `user_vouchers`
--
ALTER TABLE `user_vouchers`
  MODIFY `uv_id` int(11) NOT NULL AUTO_INCREMENT;

--
-- Constraints for dumped tables
--

--
-- Constraints for table `activity_logs`
--
ALTER TABLE `activity_logs`
  ADD CONSTRAINT `activity_logs_ibfk_1` FOREIGN KEY (`user_id`) REFERENCES `users` (`users_id`) ON DELETE SET NULL;

--
-- Constraints for table `bookings`
--
ALTER TABLE `bookings`
  ADD CONSTRAINT `fk_bookings_schedule` FOREIGN KEY (`bookings_schedule_id`) REFERENCES `schedules` (`schedules_id`),
  ADD CONSTRAINT `fk_bookings_user` FOREIGN KEY (`bookings_user_id`) REFERENCES `users` (`users_id`);

--
-- Constraints for table `payments`
--
ALTER TABLE `payments`
  ADD CONSTRAINT `fk_payments_booking` FOREIGN KEY (`payments_booking_id`) REFERENCES `bookings` (`bookings_id`);

--
-- Constraints for table `railpoints`
--
ALTER TABLE `railpoints`
  ADD CONSTRAINT `fk_railpoints_user` FOREIGN KEY (`railpoints_user_id`) REFERENCES `users` (`users_id`);

--
-- Constraints for table `schedules`
--
ALTER TABLE `schedules`
  ADD CONSTRAINT `fk_schedules_arrival` FOREIGN KEY (`schedules_arrival_station`) REFERENCES `stations` (`stations_id`),
  ADD CONSTRAINT `fk_schedules_departure` FOREIGN KEY (`schedules_departure_station`) REFERENCES `stations` (`stations_id`),
  ADD CONSTRAINT `fk_schedules_train` FOREIGN KEY (`schedules_train_id`) REFERENCES `trains` (`trains_id`);

--
-- Constraints for table `user_badges`
--
ALTER TABLE `user_badges`
  ADD CONSTRAINT `fk_user_badges_user` FOREIGN KEY (`user_badges_user_id`) REFERENCES `users` (`users_id`);
COMMIT;

/*!40101 SET CHARACTER_SET_CLIENT=@OLD_CHARACTER_SET_CLIENT */;
/*!40101 SET CHARACTER_SET_RESULTS=@OLD_CHARACTER_SET_RESULTS */;
/*!40101 SET COLLATION_CONNECTION=@OLD_COLLATION_CONNECTION */;
