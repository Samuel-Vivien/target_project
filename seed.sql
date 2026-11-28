-- Sample data from target_mock_XAMPP.sql, including manager accounts.
-- Import once after schema.sql into empty tables; stop on the first error.
USE target_mock;
SET NAMES utf8mb4;
START TRANSACTION;

INSERT INTO `categories` (`category_id`, `category_name`) VALUES
(1, 'Electronics'),
(2, 'Grocery'),
(3, 'Clothing'),
(4, 'Home'),
(5, 'Toys');


INSERT INTO `districts` (`district_id`, `district_name`) VALUES
(2, 'Southeast Louisiana'),
(1, 'Southwest Louisiana');


INSERT INTO `stores` (`store_id`, `store_name`, `city`, `state`, `district_id`) VALUES
(1, 'Target Baton Rouge', 'Baton Rouge', 'Louisiana', 1),
(2, 'Target Lafayette', 'Lafayette', 'Louisiana', 1),
(3, 'Target New Orleans', 'New Orleans', 'Louisiana', 2);


INSERT INTO `customers` (`customer_id`, `first_name`, `last_name`, `email`, `phone`, `created_at`) VALUES
(1, 'John', 'Smith', 'john.smith@example.com', '225-555-1001', '2026-09-24 17:24:00'),
(2, 'Emily', 'Johnson', 'emily.johnson@example.com', '337-555-1002', '2026-09-24 17:24:00'),
(3, 'Michael', 'Brown', 'michael.brown@example.com', '504-555-1003', '2026-09-24 17:24:00'),
(4, 'bob', 'smith', 'bobs@gmail.com', '111-111-1111', '2026-09-29 19:05:07');


INSERT INTO `products` (`product_id`, `category_id`, `product_name`, `description`, `price`) VALUES
(1, 1, 'Wireless Headphones', 'Bluetooth wireless headphones', 59.99),
(2, 2, 'Orange Juice', '52 oz orange juice', 4.29),
(3, 3, 'Mens T-Shirt', 'Basic cotton t-shirt', 12.99),
(4, 4, 'Desk Lamp', 'LED adjustable desk lamp', 24.99),
(5, 5, 'Building Block Set', '500 piece building set', 34.99),
(6, 1, 'Gaming Mouse', 'Wireless RGB Gaming Mouse', 90.00);


INSERT INTO `suppliers` (`supplier_id`, `supplier_name`, `contact_name`, `email`, `phone`, `city`, `state`, `active`) VALUES
(1, 'Tech Distribution LLC', 'Robert James', 'sales@techdistribution.example', '225-555-2001', 'Baton Rouge', 'Louisiana', 1),
(2, 'Gulf Coast Foods', 'Maria Lopez', 'orders@gulfcoastfoods.example', '504-555-2002', 'New Orleans', 'Louisiana', 1),
(3, 'Southern Home Supply', 'David Wilson', 'sales@southernhome.example', '337-555-2003', 'Lafayette', 'Louisiana', 1);


INSERT INTO `supplier_products` (`supplier_id`, `product_id`, `supplier_sku`, `unit_cost`, `lead_time_days`) VALUES
(1, 1, 'TECH-HEAD-001', 31.50, 5),
(1, 6, 'TECH-MOUSE-006', 18.00, 4),
(2, 2, 'GCF-OJ-002', 2.25, 2),
(3, 4, 'SHS-LAMP-004', 14.50, 7);


INSERT INTO `inventory` (`inventory_id`, `store_id`, `product_id`, `quantity`) VALUES
(1, 1, 1, 25),
(2, 1, 2, 40),
(3, 1, 3, 15),
(4, 2, 1, 10),
(5, 2, 2, 35),
(6, 2, 4, 8),
(7, 3, 1, 18),
(8, 3, 3, 22),
(9, 3, 5, 20),
(10, 1, 6, 20),
(12, 2, 6, 38);


INSERT INTO `orders` (`order_id`, `customer_id`, `store_id`, `order_date`, `status`, `total_amount`) VALUES
(1, 3, 1, '2026-09-24 12:41:58', 'Completed', 59.98),
(2, 4, 2, '2026-09-29 14:05:40', 'Completed', 3600.00);


INSERT INTO `order_items` (`order_item_id`, `order_id`, `product_id`, `quantity`, `unit_price`) VALUES
(1, 1, 6, 2, 29.99),
(2, 2, 6, 40, 90.00);


INSERT INTO `shipments` (`shipment_id`, `supplier_id`, `store_id`, `planned_date`, `received_date`, `status`, `tracking_number`) VALUES
(1, 2, 1, '2026-11-17', NULL, 'Planned', '84901hfi2f32'),
(2, 2, 1, '2026-11-10', NULL, 'Planned', '1232132132');


INSERT INTO `users` (`user_id`, `username`, `password_hash`, `role`, `store_id`, `district_id`, `active`, `created_at`) VALUES
(1, 'lafayette_manager', '$2y$10$PiBx5pMv3p89WYtIu7Z.kOt95q/OYU12CTYTZ2NIkCpKz2h5CRyzC', 'store_manager', 2, NULL, 1, '2026-11-28 15:19:28'),
(2, 'batonrouge_manager', '$2y$10$bVOVxm449C/GKe43UhFnp.ULOIUmmwAoOzfWdrQbb0IMLvBcKW6Gy', 'store_manager', 1, NULL, 1, '2026-11-28 15:19:55'),
(3, 'neworleans_manager', '$2y$10$bnKB4hGK55abXLrjzBi5Te3Y2ZB0v51TVNuCpbeMjyaLb0E7rp7Q2', 'store_manager', 3, NULL, 1, '2026-11-28 15:20:11'),
(4, 'southwest_manager', '$2y$10$oGXsTWfpSgQ6PGUz2lDa6.UxFV1StTngmFOJ33lmUTEpd6D.bRtYy', 'division_manager', NULL, 1, 1, '2026-11-28 15:20:29'),
(5, 'southeast_manager', '$2y$10$GUtUtP7q0IZ7tkur9/EiAuc59P3RZ9oRfM.mjxeWiCbYx4xhs3.vu', 'division_manager', NULL, 2, 1, '2026-11-28 15:20:45');


COMMIT;
