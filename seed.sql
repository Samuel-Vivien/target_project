-- ------------------------------------------------------------------
-- target_mock sample data
--
-- Load AFTER schema.sql, into an empty database:
--   /Applications/XAMPP/xamppfiles/bin/mysql -u root < seed.sql
-- or phpMyAdmin > target_mock > Import.
--
-- Same data as the page preview (_preview/pages-preview.html).
-- IDs are explicit so the foreign keys line up. Everything runs in one
-- transaction: if any row fails (for example because the data was already
-- loaded and the IDs exist), nothing is committed and existing data is
-- left untouched.
-- ------------------------------------------------------------------

USE target_mock;

START TRANSACTION;

-- categories (5 rows)
INSERT INTO categories (category_id, category_name) VALUES
    (1, 'Electronics'),
    (2, 'Grocery'),
    (3, 'Home'),
    (4, 'Clothing'),
    (5, 'Toys');

-- products (8 rows)
INSERT INTO products (product_id, category_id, product_name, description, price) VALUES
    (1, 1, 'Wireless Earbuds', 'Bluetooth earbuds with charging case', 49.99),
    (2, 2, 'Whole Milk (1 gal)', NULL, 4.29),
    (3, 3, 'Bath Towel Set', 'Set of 4 cotton towels', 24.99),
    (4, 4, 'Crew Neck T-Shirt', 'Unisex, assorted colors', 8.00),
    (5, 5, 'Building Blocks (500 pc)', NULL, 29.99),
    (6, 3, '12-Cup Coffee Maker', 'Programmable drip coffee maker', 39.99),
    (7, 1, 'Bluetooth Speaker', 'Portable, water resistant', 59.99),
    (8, 2, 'Peanut Butter (16 oz)', NULL, 3.49);

-- stores (4 rows)
INSERT INTO stores (store_id, store_name, city, state) VALUES
    (1, 'Lafayette North', 'Lafayette', 'LA'),
    (2, 'Baton Rouge Siegen', 'Baton Rouge', 'LA'),
    (3, 'Lake Charles', 'Lake Charles', 'LA'),
    (4, 'New Orleans Central', 'New Orleans', 'LA');

-- inventory (10 rows)
INSERT INTO inventory (inventory_id, store_id, product_id, quantity) VALUES
    (1, 1, 1, 22),
    (2, 1, 2, 4),
    (3, 1, 3, 12),
    (4, 1, 6, 7),
    (5, 2, 1, 3),
    (6, 2, 5, 18),
    (7, 2, 7, 9),
    (8, 3, 2, 40),
    (9, 3, 8, 0),
    (10, 4, 4, 31);

-- customers (5 rows)
INSERT INTO customers (customer_id, first_name, last_name, email, phone, created_at) VALUES
    (1, 'Emma', 'Landry', 'emma.landry@example.com', '337-555-0142', '2026-10-03 09:12:44'),
    (2, 'Noah', 'Hebert', 'noah.hebert@example.com', NULL, '2026-10-11 16:40:02'),
    (3, 'Ava', 'Broussard', 'ava.b@example.com', '225-555-0188', '2026-10-19 11:05:37'),
    (4, 'Liam', 'Guidry', 'lguidry@example.com', '337-555-0107', '2026-11-02 13:22:10'),
    (5, 'Olivia', 'Thibodeaux', 'olivia.t@example.com', NULL, '2026-11-14 18:47:55');

-- orders (4 rows)
INSERT INTO orders (order_id, customer_id, store_id, order_date, status, total_amount) VALUES
    (1, 1, 1, '2026-11-20 10:15:03', 'Completed', 99.98),
    (2, 3, 2, '2026-11-22 15:41:29', 'Completed', 59.99),
    (3, 2, 3, '2026-11-24 08:03:51', 'Completed', 12.87),
    (4, 4, 1, '2026-11-26 17:26:14', 'Completed', 74.97);

-- order_items (4 rows)
INSERT INTO order_items (order_id, product_id, quantity, unit_price) VALUES
    (1, 1, 2, 49.99),
    (2, 7, 1, 59.99),
    (3, 2, 3, 4.29),
    (4, 3, 3, 24.99);

-- suppliers (4 rows)
INSERT INTO suppliers (supplier_id, supplier_name, contact_name, email, phone, city, state, active) VALUES
    (1, 'Gulf Coast Electronics', 'Marcus Dupre', 'orders@gulfcoast-elec.example', '504-555-0110', 'New Orleans', 'LA', 1),
    (2, 'Acadiana Foods Co.', 'Renee Fontenot', 'renee@acadianafoods.example', '337-555-0133', 'Lafayette', 'LA', 1),
    (3, 'Bayou Home Goods', NULL, 'sales@bayouhome.example', NULL, 'Baton Rouge', 'LA', 1),
    (4, 'Pelican Toys Inc.', 'Dana Mouton', NULL, '985-555-0175', 'Houma', 'LA', 0);

-- supplier_products (7 rows)
INSERT INTO supplier_products (supplier_id, product_id, unit_cost) VALUES
    (1, 1, 28.00),
    (1, 7, 34.50),
    (2, 2, 2.10),
    (2, 8, 1.65),
    (3, 3, 12.50),
    (3, 6, 22.00),
    (4, 5, 15.75);

-- shipments (3 rows)
INSERT INTO shipments (shipment_id, supplier_id, store_id, planned_date, received_date, status, tracking_number) VALUES
    (1, 2, 3, '2026-11-20', '2026-11-21', 'Received', 'AF-20261120-03'),
    (2, 1, 2, '2026-12-01', NULL, 'Planned', '1Z999AA10123456784'),
    (3, 3, 1, '2026-12-05', NULL, 'Planned', NULL);

-- shipment_items (4 rows)
INSERT INTO shipment_items (shipment_item_id, shipment_id, product_id, quantity_planned, unit_cost) VALUES
    (1, 1, 2, 60, 2.10),
    (2, 1, 8, 48, 1.65),
    (3, 2, 1, 30, 28.00),
    (4, 2, 7, 20, 34.50);

COMMIT;
