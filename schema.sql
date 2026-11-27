-- ------------------------------------------------------------------
-- target_mock schema
--
-- Creates the database and the 11 tables the PHP pages query.
-- Written for MariaDB 10.4+ / MySQL 8 (the XAMPP default).
--
-- Run it with phpMyAdmin (Import tab) or from a terminal:
--   /Applications/XAMPP/xamppfiles/bin/mysql -u root < schema.sql
--
-- Tables use InnoDB because customer_orders/create.php relies on
-- transactions and SELECT ... FOR UPDATE row locks.
-- "IF NOT EXISTS" makes the script safe to re-run: it never drops
-- or overwrites a table that already exists.
-- ------------------------------------------------------------------

CREATE DATABASE IF NOT EXISTS target_mock
    CHARACTER SET utf8mb4
    COLLATE utf8mb4_unicode_ci;

USE target_mock;


-- ---------------------------- Catalog -----------------------------

CREATE TABLE IF NOT EXISTS categories (
    category_id     INT UNSIGNED  NOT NULL AUTO_INCREMENT,
    category_name   VARCHAR(100)  NOT NULL,
    PRIMARY KEY (category_id),
    UNIQUE KEY uq_categories_name (category_name)
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS products (
    product_id      INT UNSIGNED   NOT NULL AUTO_INCREMENT,
    category_id     INT UNSIGNED   NOT NULL,
    product_name    VARCHAR(150)   NOT NULL,
    description     TEXT           NULL,
    price           DECIMAL(10,2)  NOT NULL,
    PRIMARY KEY (product_id),
    CONSTRAINT fk_products_category
        FOREIGN KEY (category_id) REFERENCES categories (category_id)
        ON UPDATE CASCADE ON DELETE RESTRICT,
    CONSTRAINT chk_products_price CHECK (price >= 0)
) ENGINE=InnoDB;


-- ------------------------- Stores & stock -------------------------

CREATE TABLE IF NOT EXISTS stores (
    store_id        INT UNSIGNED  NOT NULL AUTO_INCREMENT,
    store_name      VARCHAR(100)  NOT NULL,
    city            VARCHAR(100)  NOT NULL,
    state           CHAR(2)       NOT NULL,
    PRIMARY KEY (store_id)
) ENGINE=InnoDB;

-- One row per product per store. The unique key is what makes
-- inventory/add.php report "The product may already exist at this store."
CREATE TABLE IF NOT EXISTS inventory (
    inventory_id    INT UNSIGNED  NOT NULL AUTO_INCREMENT,
    store_id        INT UNSIGNED  NOT NULL,
    product_id      INT UNSIGNED  NOT NULL,
    quantity        INT           NOT NULL DEFAULT 0,
    PRIMARY KEY (inventory_id),
    UNIQUE KEY uq_inventory_store_product (store_id, product_id),
    CONSTRAINT fk_inventory_store
        FOREIGN KEY (store_id) REFERENCES stores (store_id)
        ON UPDATE CASCADE ON DELETE CASCADE,
    CONSTRAINT fk_inventory_product
        FOREIGN KEY (product_id) REFERENCES products (product_id)
        ON UPDATE CASCADE ON DELETE CASCADE,
    CONSTRAINT chk_inventory_quantity CHECK (quantity >= 0)
) ENGINE=InnoDB;


-- ------------------------------ Sales -----------------------------

-- The unique email is what makes customers/add.php report
-- "The email may already exist."
CREATE TABLE IF NOT EXISTS customers (
    customer_id     INT UNSIGNED  NOT NULL AUTO_INCREMENT,
    first_name      VARCHAR(50)   NOT NULL,
    last_name       VARCHAR(50)   NOT NULL,
    email           VARCHAR(255)  NOT NULL,
    phone           VARCHAR(20)   NULL,
    created_at      DATETIME      NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (customer_id),
    UNIQUE KEY uq_customers_email (email)
) ENGINE=InnoDB;

-- order_date is not sent by customer_orders/create.php, so it needs the
-- CURRENT_TIMESTAMP default. total_amount is stored by the PHP code even
-- though it can be calculated from order_items (a deliberate redundancy).
CREATE TABLE IF NOT EXISTS orders (
    order_id        INT UNSIGNED   NOT NULL AUTO_INCREMENT,
    customer_id     INT UNSIGNED   NOT NULL,
    store_id        INT UNSIGNED   NOT NULL,
    order_date      DATETIME       NOT NULL DEFAULT CURRENT_TIMESTAMP,
    status          VARCHAR(20)    NOT NULL DEFAULT 'Completed',
    total_amount    DECIMAL(10,2)  NOT NULL DEFAULT 0.00,
    PRIMARY KEY (order_id),
    KEY idx_orders_date (order_date),
    CONSTRAINT fk_orders_customer
        FOREIGN KEY (customer_id) REFERENCES customers (customer_id)
        ON UPDATE CASCADE ON DELETE RESTRICT,
    CONSTRAINT fk_orders_store
        FOREIGN KEY (store_id) REFERENCES stores (store_id)
        ON UPDATE CASCADE ON DELETE RESTRICT,
    CONSTRAINT chk_orders_total CHECK (total_amount >= 0)
) ENGINE=InnoDB;

-- unit_price is the price at the time of sale, so later catalog price
-- changes do not rewrite past orders. Products that appear in an order
-- cannot be deleted (RESTRICT) so sales history stays intact.
CREATE TABLE IF NOT EXISTS order_items (
    order_item_id   INT UNSIGNED   NOT NULL AUTO_INCREMENT,
    order_id        INT UNSIGNED   NOT NULL,
    product_id      INT UNSIGNED   NOT NULL,
    quantity        INT UNSIGNED   NOT NULL,
    unit_price      DECIMAL(10,2)  NOT NULL,
    PRIMARY KEY (order_item_id),
    UNIQUE KEY uq_order_items_order_product (order_id, product_id),
    CONSTRAINT fk_order_items_order
        FOREIGN KEY (order_id) REFERENCES orders (order_id)
        ON UPDATE CASCADE ON DELETE CASCADE,
    CONSTRAINT fk_order_items_product
        FOREIGN KEY (product_id) REFERENCES products (product_id)
        ON UPDATE CASCADE ON DELETE RESTRICT,
    CONSTRAINT chk_order_items_quantity CHECK (quantity > 0),
    CONSTRAINT chk_order_items_price CHECK (unit_price >= 0)
) ENGINE=InnoDB;


-- ----------------------------- Supply -----------------------------

CREATE TABLE IF NOT EXISTS suppliers (
    supplier_id     INT UNSIGNED  NOT NULL AUTO_INCREMENT,
    supplier_name   VARCHAR(150)  NOT NULL,
    contact_name    VARCHAR(100)  NULL,
    email           VARCHAR(255)  NULL,
    phone           VARCHAR(20)   NULL,
    city            VARCHAR(100)  NULL,
    state           CHAR(2)       NULL,
    active          BOOLEAN       NOT NULL DEFAULT TRUE,
    PRIMARY KEY (supplier_id)
) ENGINE=InnoDB;

-- Which products each supplier sells, and at what cost to us.
CREATE TABLE IF NOT EXISTS supplier_products (
    supplier_id     INT UNSIGNED   NOT NULL,
    product_id      INT UNSIGNED   NOT NULL,
    unit_cost       DECIMAL(10,2)  NOT NULL,
    PRIMARY KEY (supplier_id, product_id),
    CONSTRAINT fk_supplier_products_supplier
        FOREIGN KEY (supplier_id) REFERENCES suppliers (supplier_id)
        ON UPDATE CASCADE ON DELETE CASCADE,
    CONSTRAINT fk_supplier_products_product
        FOREIGN KEY (product_id) REFERENCES products (product_id)
        ON UPDATE CASCADE ON DELETE CASCADE,
    CONSTRAINT chk_supplier_products_cost CHECK (unit_cost >= 0)
) ENGINE=InnoDB;

-- received_date stays NULL until the shipment is received.
CREATE TABLE IF NOT EXISTS shipments (
    shipment_id     INT UNSIGNED  NOT NULL AUTO_INCREMENT,
    supplier_id     INT UNSIGNED  NOT NULL,
    store_id        INT UNSIGNED  NOT NULL,
    planned_date    DATE          NOT NULL,
    received_date   DATE          NULL,
    status          VARCHAR(20)   NOT NULL DEFAULT 'Planned',
    tracking_number VARCHAR(50)   NULL,
    PRIMARY KEY (shipment_id),
    KEY idx_shipments_planned (planned_date),
    CONSTRAINT fk_shipments_supplier
        FOREIGN KEY (supplier_id) REFERENCES suppliers (supplier_id)
        ON UPDATE CASCADE ON DELETE RESTRICT,
    CONSTRAINT fk_shipments_store
        FOREIGN KEY (store_id) REFERENCES stores (store_id)
        ON UPDATE CASCADE ON DELETE RESTRICT
) ENGINE=InnoDB;

-- unit_cost is copied from supplier_products when the item is added, so the
-- shipment keeps the cost that applied at that time. The unique key is what
-- makes shipments/add_item.php report "It may already exist in this shipment."
CREATE TABLE IF NOT EXISTS shipment_items (
    shipment_item_id INT UNSIGNED   NOT NULL AUTO_INCREMENT,
    shipment_id      INT UNSIGNED   NOT NULL,
    product_id       INT UNSIGNED   NOT NULL,
    quantity_planned INT UNSIGNED   NOT NULL,
    unit_cost        DECIMAL(10,2)  NOT NULL,
    PRIMARY KEY (shipment_item_id),
    UNIQUE KEY uq_shipment_items_shipment_product (shipment_id, product_id),
    CONSTRAINT fk_shipment_items_shipment
        FOREIGN KEY (shipment_id) REFERENCES shipments (shipment_id)
        ON UPDATE CASCADE ON DELETE CASCADE,
    CONSTRAINT fk_shipment_items_product
        FOREIGN KEY (product_id) REFERENCES products (product_id)
        ON UPDATE CASCADE ON DELETE RESTRICT,
    CONSTRAINT chk_shipment_items_quantity CHECK (quantity_planned > 0),
    CONSTRAINT chk_shipment_items_cost CHECK (unit_cost >= 0)
) ENGINE=InnoDB;
