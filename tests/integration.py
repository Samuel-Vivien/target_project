"""Run against disposable MariaDB databases; never writes to target_mock.

Requires XAMPP PHP/MySQL and Python 3. Run: python tests/integration.py
The only SQL fixture is target_mock_XAMPP.sql (schema and sample data together).
"""
from pathlib import Path
import http.cookiejar
import os
import re
import socket
import subprocess
import tempfile
import time
import urllib.error
import urllib.parse
import urllib.request
import uuid

ROOT = Path(__file__).resolve().parents[1]
PHP = os.environ.get("PHP_BIN", r"C:\xampp\php\php.exe")
MYSQL = os.environ.get("MYSQL_BIN", r"C:\xampp\mysql\bin\mysql.exe")
DB = "target_integration_" + uuid.uuid4().hex[:12]


def sql(statement, database=None):
    args = [MYSQL, "-u", "root", "--batch", "--skip-column-names"]
    if database:
        args.append(database)
    result = subprocess.run(args, input=statement, text=True, capture_output=True)
    if result.returncode:
        raise AssertionError(result.stderr)
    return result.stdout.strip()


def check(condition, message):
    if not condition:
        raise AssertionError(message)


class NoRedirect(urllib.request.HTTPRedirectHandler):
    def redirect_request(self, *args):
        return None


class Client:
    def __init__(self, base):
        self.base = base
        self.opener = urllib.request.build_opener(
            urllib.request.HTTPCookieProcessor(http.cookiejar.CookieJar()), NoRedirect()
        )

    def request(self, path, data=None):
        body = urllib.parse.urlencode(data).encode() if data is not None else None
        try:
            response = self.opener.open(self.base + path, body)
        except urllib.error.HTTPError as error:
            response = error
        text = response.read().decode("utf-8")
        check(not re.search(r"(?:Fatal error|Warning|Deprecated|Parse error):", text), path + ": PHP error")
        return response.status, response.headers, text

    def token(self, path):
        status, _, body = self.request(path)
        check(status == 200, path + ": expected page, got " + str(status))
        return re.search(r'name="csrf_token"\s+value="([^"]+)"', body)[1]

    def login(self, username):
        token = self.token("auth/login.php")
        status, headers, _ = self.request("auth/login.php", {
            "csrf_token": token, "username": username, "password": "Integration-only-123!"
        })
        check(status == 302 and "index.php" in headers["Location"], "Login failed: " + username)


server = None
try:
    dump = (ROOT / "target_mock_XAMPP.sql").read_text(encoding="utf-8")
    # Keep this fixture database-neutral; never redirect an import to the working DB.
    check(not re.search(r"^\s*(?:USE\b|(?:CREATE|DROP|ALTER)\s+DATABASE\b)", dump, re.I | re.M),
          "SQL fixture must not select or manage databases")
    sql("CREATE DATABASE " + DB + " CHARACTER SET utf8mb4 COLLATE utf8mb4_general_ci")
    sql(dump, DB)

    expected_tables = {
        "categories", "customers", "districts", "inventory", "orders", "order_items",
        "products", "shipments", "shipment_items", "stores", "suppliers", "supplier_products", "users"
    }
    check(set(sql("SHOW TABLES", DB).splitlines()) == expected_tables, "Incomplete SQL fixture")
    check(sql(f"SELECT COUNT(*) FROM information_schema.TABLES WHERE TABLE_SCHEMA='{DB}' AND ENGINE='InnoDB'") == "13",
          "All application tables must support transactions and foreign keys")
    for table, columns in [("inventory", "store_id,product_id"), ("shipment_items", "shipment_id,product_id")]:
        indexes = sql(f"SELECT GROUP_CONCAT(COLUMN_NAME ORDER BY SEQ_IN_INDEX) FROM information_schema.STATISTICS "
                      f"WHERE TABLE_SCHEMA='{DB}' AND TABLE_NAME='{table}' AND NON_UNIQUE=0 GROUP BY INDEX_NAME")
        check(columns in indexes.splitlines(), "Missing unique item index: " + table)
    check(sql(f"SELECT COUNT(*) FROM information_schema.REFERENTIAL_CONSTRAINTS WHERE CONSTRAINT_SCHEMA='{DB}' AND TABLE_NAME='users'") == "2",
          "Manager assignment foreign keys missing")
    check(sql("SELECT COUNT(*) FROM users", DB) == "6", "Manager and admin sample accounts missing")
    print("PASS: standalone XAMPP import, transactional tables, unique item indexes, and manager accounts")

    hashed = subprocess.check_output([PHP, "-r", "echo password_hash('Integration-only-123!', PASSWORD_DEFAULT);"], text=True)
    sql("UPDATE users SET password_hash = '" + hashed + "'", DB)

    with socket.socket() as sock:
        sock.bind(("127.0.0.1", 0))
        port = sock.getsockname()[1]
    base = f"http://127.0.0.1:{port}/"
    with tempfile.TemporaryDirectory(prefix="target-integration-") as session_dir:
        env = dict(os.environ, TARGET_DB_NAME=DB)
        with tempfile.TemporaryFile() as log:
            server = subprocess.Popen(
                [PHP, "-d", "session.save_path=" + session_dir, "-d", "display_errors=1", "-S", f"127.0.0.1:{port}", "-t", str(ROOT)],
                cwd=ROOT, env=env, stdout=log, stderr=log,
                creationflags=subprocess.CREATE_NO_WINDOW if os.name == "nt" else 0,
            )
            guest = Client(base)
            for _ in range(50):
                try:
                    guest.request("auth/login.php")
                    break
                except urllib.error.URLError:
                    time.sleep(.1)
            pages = ["index.php", "inventory/view.php", "inventory/add.php", "inventory/edit.php?id=4",
                     "products/view.php", "products/add.php", "products/edit.php?id=1",
                     "suppliers/view.php", "suppliers/add.php", "suppliers/edit.php?id=1",
                     "customers/view.php", "customers/add.php", "customer_orders/view.php", "customer_orders/create.php",
                     "stores/view.php", "shipments/view.php", "shipments/create.php",
                     "reports/inventory.php", "reports/sales.php", "reports/purchasing.php"]
            for page in pages:
                status, headers, _ = guest.request(page)
                check(status == 302 and headers["Location"] == "/auth/login.php", "Guest access: " + page)
            for user in ["lafayette_manager", "southwest_manager", "southeast_manager", "admin"]:
                client = Client(base)
                client.login(user)
                for page in pages:
                    if "edit.php?id=4" in page and user == "southeast_manager":
                        continue
                    check(client.request(page)[0] == 200, user + " cannot render " + page)
                body = client.request("stores/view.php")[2]
                check(("Target New Orleans" in body) == (user in ("southeast_manager", "admin")), "District leakage")
                check(("Target Baton Rouge" in body) == (user in ("southwest_manager", "admin")), "Store leakage")
                if user == "admin":
                    check("Target Lafayette" in body, "Admin cannot see every store")
                    check(client.request("shipments/details.php?id=1")[0] == 200, "Admin cannot open a store's shipment")
                    check(client.request("inventory/edit.php?id=1")[0] == 200, "Admin cannot edit a store's inventory")
                    check("Admin (all stores)" in client.request("index.php")[2], "Admin role label missing")
            print("PASS: anonymous protection, login, all main pages, store, division and admin scopes")

            sql("UPDATE shipments SET planned_date=NULL WHERE shipment_id=1", DB)
            division = Client(base)
            division.login("southwest_manager")
            check(division.request("index.php")[0] == 200, "Nullable planned date breaks dashboard")
            sql("UPDATE users SET active=0 WHERE username='southwest_manager'", DB)
            check(division.request("index.php")[0] == 302, "Deactivated session retained access")

            manager = Client(base)
            manager.login("lafayette_manager")
            check(manager.request("inventory/edit.php?id=1")[0] == 404, "Cross-store inventory access")
            check(manager.request("shipments/details.php?id=1")[0] == 404, "Cross-store shipment access")
            check(manager.request("inventory/edit.php?id=4", {"quantity": 8})[0] == 403, "Missing CSRF accepted")
            token = manager.token("inventory/add.php")

            # SQL syntax in inputs must remain data, never alter the query or bypass login.
            attacker = Client(base)
            attack_token = attacker.token("auth/login.php")
            for payload in ["' OR 1=1 -- ", "lafayette_manager' #", "' UNION SELECT 1,2,3 -- "]:
                status, _, body = attacker.request("auth/login.php", {
                    "csrf_token": attack_token, "username": payload, "password": "wrong"
                })
                check(status == 200 and "Invalid username or password" in body, "SQL login bypass")
                check(attacker.request("index.php")[0] == 302, "Injection created a session")
                query = urllib.parse.urlencode({"q": payload})
                status, _, body = manager.request("inventory/view.php?" + query)
                check(status == 200 and "No inventory matches" in body, "Search injection widened results")

            for path in ["inventory/edit.php", "products/edit.php", "suppliers/edit.php", "shipments/details.php"]:
                status, _, _ = manager.request(path + "?" + urllib.parse.urlencode({"id": "1 OR 1=1"}))
                check(status == 400, "Malformed ID accepted: " + path)
            check(manager.request("products/delete.php", {"csrf_token": token, "id": "7; DROP TABLE users"})[0] == 400,
                  "Delete ID injection accepted")
            for path in ["inventory/view.php?q[]=bad", "inventory/view.php?status[]=bad", "reports/sales.php?from[]=bad"]:
                check(manager.request(path)[0] == 400, "Array input not rejected: " + path)
            bad_product = {"csrf_token": token, "product_name": "Invalid price", "description": "", "price": "1 OR 1=1", "category_id": 1}
            check(manager.request("products/add.php", bad_product)[0] == 400, "Malformed numeric input accepted")

            # Quotes and SQL-like text are valid text; parameter binding must preserve them.
            literal = "O'Brien'; DROP TABLE users; --"
            manager.request("products/add.php", {
                "csrf_token": token, "product_name": literal, "description": "Literal quote test",
                "price": "1.25", "category_id": 1
            })
            stored = sql("SELECT HEX(product_name) FROM products WHERE description='Literal quote test'", DB)
            check(stored == literal.encode().hex().upper(), "Bound text was altered or executed")
            check(sql("SELECT COUNT(*) FROM users", DB) == "6", "Injection damaged users table")
            print("PASS: SQL injection attempts in login, search, IDs, and prices; literal quotes preserved")

            check(manager.request("inventory/add.php", {"csrf_token": token, "store_id": 1, "product_id": 5, "quantity": 1})[0] == 403, "Cross-store inventory write")
            original = sql("SELECT quantity FROM inventory WHERE inventory_id=4", DB)
            manager.request("inventory/edit.php?id=4", {"csrf_token": token, "quantity": "1.5"})
            check(sql("SELECT quantity FROM inventory WHERE inventory_id=4", DB) == original, "Fractional stock accepted")

            status, headers, _ = manager.request("shipments/create.php", {
                "csrf_token": token, "supplier_id": 1, "store_id": 2, "planned_date": "2026-12-01", "tracking_number": "integration"
            })
            check(status == 303, "Shipment create")
            shipment = int(re.search(r'id=(\d+)', headers["Location"])[1])
            status, _, _ = manager.request(f"shipments/add_item.php?shipment_id={shipment}", {
                "csrf_token": token, "product_id": 1, "quantity": 5
            })
            check(status == 303, "Shipment item create")
            item = sql(f"SELECT shipment_item_id FROM shipment_items WHERE shipment_id={shipment}", DB)
            check(manager.request(f"shipments/receive.php?id={shipment}")[0] == 200, "Receive form")
            before = int(sql("SELECT quantity FROM inventory WHERE store_id=2 AND product_id=1", DB))
            receipt = {"csrf_token": token, "received[" + item + "]": 3}
            check(manager.request(f"shipments/receive.php?id={shipment}", receipt)[0] == 303, "Partial receipt")
            manager.request(f"shipments/receive.php?id={shipment}", receipt)
            check(int(sql("SELECT quantity FROM inventory WHERE store_id=2 AND product_id=1", DB)) == before + 3, "Receipt applied twice")
            check(sql(f"SELECT quantity_received FROM shipment_items WHERE shipment_id={shipment}", DB) == "3", "Actual receipt lost")
            check("$94.50" in manager.request("reports/purchasing.php")[2], "Report ignored actual received quantities")
            print("PASS: CSRF, cross-store rejection, quantity validation, partial receipt, duplicate receipt prevention")

            sql("UPDATE supplier_products SET supplier_sku='KEEP-SKU', lead_time_days=9 WHERE supplier_id=1 AND product_id=1", DB)
            data = {"csrf_token": token, "supplier_name": "Tech Distribution LLC", "state": "Louisiana", "active": 1,
                    "cost[1]": "32.00", "cost[6]": "18.00"}
            check(manager.request("suppliers/edit.php?id=1", data)[0] == 200, "Supplier edit")
            check(sql("SELECT state FROM suppliers WHERE supplier_id=1", DB) == "Louisiana", "Full state name rejected")
            check(sql("SELECT supplier_sku,lead_time_days,unit_cost FROM supplier_products WHERE supplier_id=1 AND product_id=1", DB) == "KEEP-SKU\t9\t32.00", "Supplier metadata lost")
            sql("UPDATE supplier_products SET unit_cost=NULL WHERE supplier_id=1 AND product_id=1", DB)
            data["cost[1]"] = ""
            manager.request("suppliers/edit.php?id=1", data)
            check(sql("SELECT supplier_sku FROM supplier_products WHERE supplier_id=1 AND product_id=1", DB) == "KEEP-SKU", "Unpriced product lost")
            check(manager.request("reports/purchasing.php")[0] == 200, "Nullable costs break reports")
            check(manager.request("suppliers/delete.php?id=1")[0] == 405, "GET delete allowed")
            manager.request("suppliers/delete.php", {"csrf_token": token, "id": 1})
            check(sql("SELECT COUNT(*) FROM supplier_products WHERE supplier_id=1", DB) == "2", "Failed delete lost price list")
            sql("INSERT INTO suppliers(supplier_name) VALUES ('Disposable supplier')", DB)
            supplier_id = sql("SELECT supplier_id FROM suppliers WHERE supplier_name='Disposable supplier'", DB)
            sql(f"INSERT INTO supplier_products(supplier_id,product_id,unit_cost) VALUES ({supplier_id},1,1)", DB)
            manager.request("suppliers/delete.php", {"csrf_token": token, "id": supplier_id})
            check(sql(f"SELECT COUNT(*) FROM suppliers WHERE supplier_id={supplier_id}", DB) == "0", "Supplier delete incompatible with restrictive foreign key")
            manager.request("auth/logout.php", {"csrf_token": token})
            check(manager.request("index.php")[0] == 302, "Logout failed")
            print("PASS: full state names, nullable costs, SKU/lead-time preservation, delete rollback, logout")

            server.terminate()
            server.wait(timeout=10)
            server = None
            log.seek(0)
            output = log.read().decode("utf-8", errors="replace")
            check(not re.search(r"PHP (Warning|Fatal error|Deprecated|Parse error)", output), "PHP server logged an error")
finally:
    if server:
        server.terminate()
        server.wait(timeout=10)
    # Names are generated here; the working target_mock database is never dropped.
    for database in [DB]:
        check(re.fullmatch(r"target_integration_[a-f0-9]{12}", database), "Unsafe test database name")
        sql("DROP DATABASE IF EXISTS " + database)
