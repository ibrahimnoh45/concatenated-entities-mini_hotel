-- phpMyAdmin SQL Dump
-- version 5.2.1
-- https://www.phpmyadmin.net/
--
-- Host: 127.0.0.1
-- Generation Time: Dec 15, 2026 at 05:37 PM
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
-- Database: `mini_hotel`
--

-- --------------------------------------------------------

--
-- Table structure for table `bookings`
--

CREATE TABLE `bookings` (
  `booking_id` int(11) NOT NULL,
  `user_id` int(11) DEFAULT NULL,
  `room_id` int(11) DEFAULT NULL,
  `check_in_d` date DEFAULT NULL,
  `check_out_d` date DEFAULT NULL,
  `total_price` decimal(10,2) DEFAULT NULL,
  `status` enum('reserved','confirmed','completed','canceled') DEFAULT 'reserved'
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

--
-- Dumping data for table `bookings`
--

INSERT INTO `bookings` (`booking_id`, `user_id`, `room_id`, `check_in_d`, `check_out_d`, `total_price`, `status`) VALUES
(1, 2, 6, '2026-12-13', '2026-12-16', 600.00, 'canceled'),
(2, 2, 1, '2026-12-13', '2026-12-16', 150.00, 'canceled'),
(3, 2, 6, '2026-12-13', '2026-12-16', 600.00, 'canceled'),
(4, 3, 6, '2026-12-13', '2026-12-17', 800.00, 'canceled'),
(5, 3, 4, '2026-12-13', '2026-12-18', 400.00, 'canceled'),
(6, 3, 1, '2026-12-13', '2026-12-17', 200.00, 'canceled'),
(7, 2, 3, '2026-12-14', '2026-12-18', 320.00, 'canceled'),
(8, 2, 5, '2026-12-14', '2026-12-16', 240.00, 'canceled'),
(9, 2, 1, '2026-12-14', '2026-12-18', 200.00, 'canceled'),
(10, 2, 1, '2026-12-15', '2026-12-25', 500.00, 'canceled');

-- --------------------------------------------------------

--
-- Table structure for table `rooms`
--

CREATE TABLE `rooms` (
  `room_id` int(11) NOT NULL,
  `type_id` int(11) DEFAULT NULL,
  `room_number` varchar(10) DEFAULT NULL,
  `floor` int(11) DEFAULT NULL,
  `status` varchar(30) DEFAULT 'available'
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

--
-- Dumping data for table `rooms`
--

INSERT INTO `rooms` (`room_id`, `type_id`, `room_number`, `floor`, `status`) VALUES
(1, 1, '101', 1, 'available'),
(2, 1, '102', 1, 'available'),
(3, 2, '201', 2, 'available'),
(4, 2, '202', 2, 'available'),
(5, 3, '301', 3, 'available'),
(6, 4, '401', 4, 'available'),
(7, 5, '103', 1, 'available');

-- --------------------------------------------------------

--
-- Table structure for table `room_types`
--

CREATE TABLE `room_types` (
  `type_id` int(11) NOT NULL,
  `type_name` varchar(50) DEFAULT NULL,
  `base_rate` decimal(10,2) DEFAULT NULL,
  `max_capacity` int(11) DEFAULT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

--
-- Dumping data for table `room_types`
--

INSERT INTO `room_types` (`type_id`, `type_name`, `base_rate`, `max_capacity`) VALUES
(1, 'single', 50.00, 1),
(2, 'Double', 80.00, 2),
(3, 'Family', 120.00, 4),
(4, 'Suite', 200.00, 3),
(5, 'single premium', 80.00, 1),
(6, 'mmm', 300.00, 8);

-- --------------------------------------------------------

--
-- Table structure for table `users`
--

CREATE TABLE `users` (
  `user_id` int(11) NOT NULL,
  `full_name` varchar(100) DEFAULT NULL,
  `username` varchar(60) NOT NULL,
  `password` varchar(255) NOT NULL,
  `role` enum('admin','user') DEFAULT 'user',
  `phone` varchar(20) DEFAULT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

--
-- Dumping data for table `users`
--

INSERT INTO `users` (`user_id`, `full_name`, `username`, `password`, `role`, `phone`) VALUES
(1, 'muhammad maher', 'abu maher', '$2y$10$.4yaV2i4k2orvVeuv5fa0OXImfFfTYRr/COKAldF2u870LIcJ/mW.', 'user', '0796847943'),
(2, 'ibrahim hamed', 'ibrahim', '$2y$10$uZJfdBQ0EzXBxHMcd3LyoO8c/ojHZuV9oiPAxbLJt7OFn1VkpxZ2m', 'user', NULL),
(3, 'admin account', 'admin', '$2y$10$99PqguufkkNoHG9G7RAPc.tuJsOdn1geksFAi8lxv.1R/ydD93PR2', 'admin', NULL),
(6, 'abu tawfiq', 'baraa', '$2y$10$dfxGXP/bHCvoOETXqYlhd.G.0gYySQ2jiX20ZWuY8chG6JzKxLt2y', 'user', '1231245512');

--
-- Indexes for dumped tables
--

--
-- Indexes for table `bookings`
--
ALTER TABLE `bookings`
  ADD PRIMARY KEY (`booking_id`),
  ADD KEY `user_id` (`user_id`),
  ADD KEY `room_id` (`room_id`);

--
-- Indexes for table `rooms`
--
ALTER TABLE `rooms`
  ADD PRIMARY KEY (`room_id`),
  ADD UNIQUE KEY `room_number` (`room_number`),
  ADD KEY `type_id` (`type_id`);

--
-- Indexes for table `room_types`
--
ALTER TABLE `room_types`
  ADD PRIMARY KEY (`type_id`);

--
-- Indexes for table `users`
--
ALTER TABLE `users`
  ADD PRIMARY KEY (`user_id`),
  ADD UNIQUE KEY `username` (`username`);

--
-- AUTO_INCREMENT for dumped tables
--

--
-- AUTO_INCREMENT for table `bookings`
--
ALTER TABLE `bookings`
  MODIFY `booking_id` int(11) NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=11;

--
-- AUTO_INCREMENT for table `rooms`
--
ALTER TABLE `rooms`
  MODIFY `room_id` int(11) NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=8;

--
-- AUTO_INCREMENT for table `room_types`
--
ALTER TABLE `room_types`
  MODIFY `type_id` int(11) NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=7;

--
-- AUTO_INCREMENT for table `users`
--
ALTER TABLE `users`
  MODIFY `user_id` int(11) NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=7;

--
-- Constraints for dumped tables
--

--
-- Constraints for table `bookings`
--
ALTER TABLE `bookings`
  ADD CONSTRAINT `bookings_ibfk_1` FOREIGN KEY (`user_id`) REFERENCES `users` (`user_id`),
  ADD CONSTRAINT `bookings_ibfk_2` FOREIGN KEY (`room_id`) REFERENCES `rooms` (`room_id`);

--
-- Constraints for table `rooms`
--
ALTER TABLE `rooms`
  ADD CONSTRAINT `rooms_ibfk_1` FOREIGN KEY (`type_id`) REFERENCES `room_types` (`type_id`);
COMMIT;

/*!40101 SET CHARACTER_SET_CLIENT=@OLD_CHARACTER_SET_CLIENT */;
/*!40101 SET CHARACTER_SET_RESULTS=@OLD_CHARACTER_SET_RESULTS */;
/*!40101 SET COLLATION_CONNECTION=@OLD_COLLATION_CONNECTION */;
