-- phpMyAdmin SQL Dump
-- version 5.2.1
-- https://www.phpmyadmin.net/
--
-- Host: 127.0.0.1
-- Generation Time: Dec 18, 2026 at 03:15 AM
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
-- Database: `db_sistem_kasir`
--

-- --------------------------------------------------------

--
-- Table structure for table `tb_categories`
--

CREATE TABLE `tb_categories` (
  `id` bigint(20) UNSIGNED NOT NULL,
  `nama_kategori` varchar(100) NOT NULL,
  `slug` varchar(100) NOT NULL,
  `created_at` timestamp NULL DEFAULT current_timestamp(),
  `updated_at` timestamp NULL DEFAULT current_timestamp() ON UPDATE current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

--
-- Dumping data for table `tb_categories`
--

INSERT INTO `tb_categories` (`id`, `nama_kategori`, `slug`, `created_at`, `updated_at`) VALUES
(1, 'Makanan & Snack', 'makanan-snack', '2026-12-17 12:22:28', '2026-12-17 12:22:28'),
(2, 'Minuman', 'minuman', '2026-12-17 12:22:28', '2026-12-17 12:22:28'),
(3, 'Sembako', 'sembako', '2026-12-17 12:22:28', '2026-12-17 12:22:28');

-- --------------------------------------------------------

--
-- Table structure for table `tb_products`
--

CREATE TABLE `tb_products` (
  `id` bigint(20) UNSIGNED NOT NULL,
  `category_id` bigint(20) UNSIGNED NOT NULL,
  `unit_id` bigint(20) UNSIGNED NOT NULL,
  `barcode` varchar(100) NOT NULL,
  `nama_produk` varchar(255) NOT NULL,
  `harga_jual` decimal(15,2) NOT NULL DEFAULT 0.00,
  `stok` int(11) NOT NULL DEFAULT 0,
  `stok_minimal` int(11) NOT NULL DEFAULT 5,
  `foto` varchar(255) DEFAULT NULL,
  `created_at` timestamp NULL DEFAULT current_timestamp(),
  `updated_at` timestamp NULL DEFAULT current_timestamp() ON UPDATE current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

--
-- Dumping data for table `tb_products`
--

INSERT INTO `tb_products` (`id`, `category_id`, `unit_id`, `barcode`, `nama_produk`, `harga_jual`, `stok`, `stok_minimal`, `foto`, `created_at`, `updated_at`) VALUES
(1, 2, 2, '8997035563414', 'pocari sweat', 1.00, 100, 5, NULL, '2026-12-17 05:23:45', '2026-12-17 05:57:42');

-- --------------------------------------------------------

--
-- Table structure for table `tb_settings`
--

CREATE TABLE `tb_settings` (
  `id` bigint(20) UNSIGNED NOT NULL,
  `nama_toko` varchar(255) NOT NULL DEFAULT 'POS Minimarket Modern',
  `alamat` text DEFAULT NULL,
  `telepon` varchar(50) DEFAULT NULL,
  `footer_nota` text DEFAULT NULL,
  `created_at` timestamp NULL DEFAULT current_timestamp(),
  `updated_at` timestamp NULL DEFAULT current_timestamp() ON UPDATE current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

--
-- Dumping data for table `tb_settings`
--

INSERT INTO `tb_settings` (`id`, `nama_toko`, `alamat`, `telepon`, `footer_nota`, `created_at`, `updated_at`) VALUES
(1, 'POS Minimarket Modern', 'Jl. Merdeka No. 123, Jakarta Central', '0812-3456-7890', 'Terima kasih telah berbelanja di toko kami!', '2026-12-17 12:22:28', '2026-12-17 12:22:28');

-- --------------------------------------------------------

--
-- Table structure for table `tb_transactions`
--

CREATE TABLE `tb_transactions` (
  `id` bigint(20) UNSIGNED NOT NULL,
  `no_nota` varchar(100) NOT NULL,
  `user_id` bigint(20) UNSIGNED NOT NULL,
  `total_harga` decimal(15,2) NOT NULL DEFAULT 0.00,
  `bayar` decimal(15,2) NOT NULL DEFAULT 0.00,
  `kembali` decimal(15,2) NOT NULL DEFAULT 0.00,
  `metode_pembayaran` enum('cash','qris','transfer','gopay','shopeepay') NOT NULL DEFAULT 'cash',
  `status_pembayaran` enum('paid','pending','failed','expired') NOT NULL DEFAULT 'paid',
  `snap_token` varchar(255) DEFAULT NULL,
  `payment_data` text DEFAULT NULL,
  `catatan` text DEFAULT NULL,
  `created_at` timestamp NULL DEFAULT current_timestamp(),
  `updated_at` timestamp NULL DEFAULT current_timestamp() ON UPDATE current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

--
-- Dumping data for table `tb_transactions`
--

INSERT INTO `tb_transactions` (`id`, `no_nota`, `user_id`, `total_harga`, `bayar`, `kembali`, `metode_pembayaran`, `status_pembayaran`, `snap_token`, `payment_data`, `catatan`, `created_at`, `updated_at`) VALUES
(6, 'INV-04801D51-BD14-401F-BA02-8469F2745253', 1, 1.00, 0.00, 0.00, 'qris', 'failed', NULL, NULL, NULL, '2026-12-17 05:58:08', '2026-12-17 05:58:08'),
(7, 'INV-8A9C0337-8C97-43A2-8F4E-1C21A1D8C730', 1, 1.00, 0.00, 0.00, 'gopay', 'failed', NULL, NULL, NULL, '2026-12-17 05:58:52', '2026-12-17 05:58:53'),
(8, 'INV-876C2DF4-F7F1-4AF0-8957-F4A8D7774695', 1, 1.00, 0.00, 0.00, 'shopeepay', 'failed', NULL, NULL, NULL, '2026-12-17 05:59:03', '2026-12-17 05:59:04'),
(9, 'INV-FFE6DE66-5A47-4125-A4CE-2FB6D6D03526', 1, 1.00, 0.00, 0.00, 'qris', 'pending', NULL, NULL, NULL, '2026-12-17 06:18:26', '2026-12-17 06:18:26'),
(10, 'INV-7B4C5176-35CE-4873-8DB0-A5AFD549A8F3', 1, 2.00, 0.00, 0.00, 'qris', 'pending', NULL, NULL, NULL, '2026-12-17 06:19:33', '2026-12-17 06:19:33'),
(11, 'INV-DA8B7145-FBA1-4281-9B05-1B95CF164360', 1, 1.00, 0.00, 0.00, 'gopay', 'pending', NULL, NULL, NULL, '2026-12-17 06:20:59', '2026-12-17 06:20:59'),
(12, 'INV-2A35C705-0CAF-4E76-9C0A-14CF90217C39', 1, 1.00, 0.00, 0.00, 'qris', 'pending', NULL, NULL, NULL, '2026-12-17 06:21:04', '2026-12-17 06:21:04'),
(13, 'INV-EF699E01-D33B-435F-97A0-F920544618B5', 1, 1.00, 0.00, 0.00, 'qris', 'pending', NULL, NULL, NULL, '2026-12-17 06:22:11', '2026-12-17 06:22:11'),
(14, 'INV-31706771-20D5-4BB4-BBA9-8A85690B808C', 1, 1.00, 0.00, 0.00, 'qris', 'pending', NULL, NULL, NULL, '2026-12-17 06:22:21', '2026-12-17 06:22:21'),
(15, 'INV-0FD5153A-98B8-45C5-AD54-C85B44B4FD93', 1, 1.00, 0.00, 0.00, 'qris', 'pending', NULL, NULL, NULL, '2026-12-17 06:23:00', '2026-12-17 06:23:00'),
(16, 'INV-2E2032F5-1D0A-40AC-8800-39B581A3C754', 1, 1.00, 0.00, 0.00, 'gopay', 'pending', NULL, NULL, NULL, '2026-12-17 06:23:27', '2026-12-17 06:23:27'),
(17, 'INV-00745B98-27DB-45DB-8A51-EE56271C1A18', 1, 1.00, 0.00, 0.00, 'qris', 'pending', NULL, NULL, NULL, '2026-12-17 06:23:32', '2026-12-17 06:23:32'),
(18, 'INV-9CA43FC6-3608-47B9-B8A6-B2EA5DED7E4B', 1, 1.00, 0.00, 0.00, 'qris', 'failed', NULL, NULL, NULL, '2026-12-17 06:25:42', '2026-12-17 06:25:42'),
(19, 'INV-1DA93897-BF0C-469E-B520-CDFB2D345018', 1, 1.00, 0.00, 0.00, 'gopay', 'pending', NULL, NULL, NULL, '2026-12-17 06:25:52', '2026-12-17 06:25:52'),
(20, 'INV-D01533FA-715F-4A3F-AF32-A5951B672C4E', 1, 1.00, 0.00, 0.00, 'qris', 'failed', NULL, NULL, NULL, '2026-12-17 06:25:57', '2026-12-17 06:25:58'),
(21, 'INV-0FDF3315-95E3-4F76-86C4-888B882FA90D', 1, 1.00, 0.00, 0.00, 'gopay', 'pending', NULL, NULL, NULL, '2026-12-17 06:26:06', '2026-12-17 06:26:06'),
(22, 'INV-331FA600-D9A2-43FA-B353-D1090ADF1BB5', 1, 1.00, 0.00, 0.00, 'shopeepay', 'pending', NULL, '{\"redirect_url\":\"https:\\/\\/app.midtrans.com\\/snap\\/v2\\/vtweb\\/5a5bd4d6-2b60-4bdd-ae66-8b4ceb1fa54a\"}', NULL, '2026-12-17 06:26:16', '2026-12-17 06:26:16');

-- --------------------------------------------------------

--
-- Table structure for table `tb_transaction_details`
--

CREATE TABLE `tb_transaction_details` (
  `id` bigint(20) UNSIGNED NOT NULL,
  `transaction_id` bigint(20) UNSIGNED NOT NULL,
  `product_id` bigint(20) UNSIGNED NOT NULL,
  `harga_satuan` decimal(15,2) NOT NULL,
  `jumlah` int(11) NOT NULL,
  `subtotal` decimal(15,2) NOT NULL,
  `created_at` timestamp NULL DEFAULT current_timestamp(),
  `updated_at` timestamp NULL DEFAULT current_timestamp() ON UPDATE current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

--
-- Dumping data for table `tb_transaction_details`
--

INSERT INTO `tb_transaction_details` (`id`, `transaction_id`, `product_id`, `harga_satuan`, `jumlah`, `subtotal`, `created_at`, `updated_at`) VALUES
(6, 6, 1, 1.00, 1, 1.00, '2026-12-17 05:58:08', '2026-12-17 05:58:08'),
(7, 7, 1, 1.00, 1, 1.00, '2026-12-17 05:58:52', '2026-12-17 05:58:52'),
(8, 8, 1, 1.00, 1, 1.00, '2026-12-17 05:59:03', '2026-12-17 05:59:03'),
(9, 9, 1, 1.00, 1, 1.00, '2026-12-17 06:18:26', '2026-12-17 06:18:26'),
(10, 10, 1, 1.00, 2, 2.00, '2026-12-17 06:19:33', '2026-12-17 06:19:33'),
(11, 11, 1, 1.00, 1, 1.00, '2026-12-17 06:20:59', '2026-12-17 06:20:59'),
(12, 12, 1, 1.00, 1, 1.00, '2026-12-17 06:21:04', '2026-12-17 06:21:04'),
(13, 13, 1, 1.00, 1, 1.00, '2026-12-17 06:22:11', '2026-12-17 06:22:11'),
(14, 14, 1, 1.00, 1, 1.00, '2026-12-17 06:22:21', '2026-12-17 06:22:21'),
(15, 15, 1, 1.00, 1, 1.00, '2026-12-17 06:23:00', '2026-12-17 06:23:00'),
(16, 16, 1, 1.00, 1, 1.00, '2026-12-17 06:23:27', '2026-12-17 06:23:27'),
(17, 17, 1, 1.00, 1, 1.00, '2026-12-17 06:23:32', '2026-12-17 06:23:32'),
(18, 18, 1, 1.00, 1, 1.00, '2026-12-17 06:25:42', '2026-12-17 06:25:42'),
(19, 19, 1, 1.00, 1, 1.00, '2026-12-17 06:25:52', '2026-12-17 06:25:52'),
(20, 20, 1, 1.00, 1, 1.00, '2026-12-17 06:25:57', '2026-12-17 06:25:57'),
(21, 21, 1, 1.00, 1, 1.00, '2026-12-17 06:26:06', '2026-12-17 06:26:06'),
(22, 22, 1, 1.00, 1, 1.00, '2026-12-17 06:26:16', '2026-12-17 06:26:16');

-- --------------------------------------------------------

--
-- Table structure for table `tb_units`
--

CREATE TABLE `tb_units` (
  `id` bigint(20) UNSIGNED NOT NULL,
  `nama_satuan` varchar(50) NOT NULL,
  `created_at` timestamp NULL DEFAULT current_timestamp(),
  `updated_at` timestamp NULL DEFAULT current_timestamp() ON UPDATE current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

--
-- Dumping data for table `tb_units`
--

INSERT INTO `tb_units` (`id`, `nama_satuan`, `created_at`, `updated_at`) VALUES
(1, 'Pcs', '2026-12-17 12:22:28', '2026-12-17 12:22:28'),
(2, 'Botol', '2026-12-17 12:22:28', '2026-12-17 12:22:28'),
(3, 'Kg', '2026-12-17 12:22:28', '2026-12-17 12:22:28'),
(4, 'Pack', '2026-12-17 12:22:28', '2026-12-17 12:22:28'),
(5, 'Box', '2026-12-17 12:22:28', '2026-12-17 12:22:28');

-- --------------------------------------------------------

--
-- Table structure for table `tb_users`
--

CREATE TABLE `tb_users` (
  `id` bigint(20) UNSIGNED NOT NULL,
  `name` varchar(255) NOT NULL,
  `username` varchar(255) NOT NULL,
  `password` varchar(255) NOT NULL,
  `role` enum('admin','kasir') NOT NULL DEFAULT 'kasir',
  `remember_token` varchar(100) DEFAULT NULL,
  `created_at` timestamp NULL DEFAULT current_timestamp(),
  `updated_at` timestamp NULL DEFAULT current_timestamp() ON UPDATE current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

--
-- Dumping data for table `tb_users`
--

INSERT INTO `tb_users` (`id`, `name`, `username`, `password`, `role`, `remember_token`, `created_at`, `updated_at`) VALUES
(1, 'admin', 'admin', '$2y$12$Ib6s97nb0ltmsyJvkyxuwOXUBBKtT/79Wp4AzG5C2cFgfaCcIDOmm', 'admin', NULL, '2026-12-17 05:23:07', '2026-12-17 05:23:07');

--
-- Indexes for dumped tables
--

--
-- Indexes for table `tb_categories`
--
ALTER TABLE `tb_categories`
  ADD PRIMARY KEY (`id`),
  ADD UNIQUE KEY `slug` (`slug`);

--
-- Indexes for table `tb_products`
--
ALTER TABLE `tb_products`
  ADD PRIMARY KEY (`id`),
  ADD UNIQUE KEY `barcode` (`barcode`),
  ADD KEY `idx_barcode` (`barcode`),
  ADD KEY `fk_tb_products_category` (`category_id`),
  ADD KEY `fk_tb_products_unit` (`unit_id`);

--
-- Indexes for table `tb_settings`
--
ALTER TABLE `tb_settings`
  ADD PRIMARY KEY (`id`);

--
-- Indexes for table `tb_transactions`
--
ALTER TABLE `tb_transactions`
  ADD PRIMARY KEY (`id`),
  ADD UNIQUE KEY `no_nota` (`no_nota`),
  ADD KEY `idx_no_nota` (`no_nota`),
  ADD KEY `fk_tb_transactions_user` (`user_id`);

--
-- Indexes for table `tb_transaction_details`
--
ALTER TABLE `tb_transaction_details`
  ADD PRIMARY KEY (`id`),
  ADD KEY `fk_tb_details_transaction` (`transaction_id`),
  ADD KEY `fk_tb_details_product` (`product_id`);

--
-- Indexes for table `tb_units`
--
ALTER TABLE `tb_units`
  ADD PRIMARY KEY (`id`);

--
-- Indexes for table `tb_users`
--
ALTER TABLE `tb_users`
  ADD PRIMARY KEY (`id`),
  ADD UNIQUE KEY `username` (`username`);

--
-- AUTO_INCREMENT for dumped tables
--

--
-- AUTO_INCREMENT for table `tb_categories`
--
ALTER TABLE `tb_categories`
  MODIFY `id` bigint(20) UNSIGNED NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=4;

--
-- AUTO_INCREMENT for table `tb_products`
--
ALTER TABLE `tb_products`
  MODIFY `id` bigint(20) UNSIGNED NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=2;

--
-- AUTO_INCREMENT for table `tb_settings`
--
ALTER TABLE `tb_settings`
  MODIFY `id` bigint(20) UNSIGNED NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=2;

--
-- AUTO_INCREMENT for table `tb_transactions`
--
ALTER TABLE `tb_transactions`
  MODIFY `id` bigint(20) UNSIGNED NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=23;

--
-- AUTO_INCREMENT for table `tb_transaction_details`
--
ALTER TABLE `tb_transaction_details`
  MODIFY `id` bigint(20) UNSIGNED NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=23;

--
-- AUTO_INCREMENT for table `tb_units`
--
ALTER TABLE `tb_units`
  MODIFY `id` bigint(20) UNSIGNED NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=6;

--
-- AUTO_INCREMENT for table `tb_users`
--
ALTER TABLE `tb_users`
  MODIFY `id` bigint(20) UNSIGNED NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=2;

--
-- Constraints for dumped tables
--

--
-- Constraints for table `tb_products`
--
ALTER TABLE `tb_products`
  ADD CONSTRAINT `fk_tb_products_category` FOREIGN KEY (`category_id`) REFERENCES `tb_categories` (`id`) ON DELETE CASCADE,
  ADD CONSTRAINT `fk_tb_products_unit` FOREIGN KEY (`unit_id`) REFERENCES `tb_units` (`id`) ON DELETE CASCADE;

--
-- Constraints for table `tb_transactions`
--
ALTER TABLE `tb_transactions`
  ADD CONSTRAINT `fk_tb_transactions_user` FOREIGN KEY (`user_id`) REFERENCES `tb_users` (`id`);

--
-- Constraints for table `tb_transaction_details`
--
ALTER TABLE `tb_transaction_details`
  ADD CONSTRAINT `fk_tb_details_product` FOREIGN KEY (`product_id`) REFERENCES `tb_products` (`id`),
  ADD CONSTRAINT `fk_tb_details_transaction` FOREIGN KEY (`transaction_id`) REFERENCES `tb_transactions` (`id`) ON DELETE CASCADE;
COMMIT;

/*!40101 SET CHARACTER_SET_CLIENT=@OLD_CHARACTER_SET_CLIENT */;
/*!40101 SET CHARACTER_SET_RESULTS=@OLD_CHARACTER_SET_RESULTS */;
/*!40101 SET COLLATION_CONNECTION=@OLD_COLLATION_CONNECTION */;
