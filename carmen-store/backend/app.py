import hmac
import io
import os
import re
import secrets
from datetime import datetime, timedelta, timezone
from decimal import Decimal, ROUND_HALF_UP
from pathlib import Path

import bcrypt
import pymysql
from flask import Flask, g, jsonify, request
from PIL import Image, UnidentifiedImageError
from pymysql.cursors import DictCursor


ROOT = Path(__file__).resolve().parents[1]
MANILA = timezone(timedelta(hours=8))
MAX_IMAGE_BYTES = 2 * 1024 * 1024
ALLOWED_ORIGINS = {"http://localhost", "http://127.0.0.1"}
SESSION_PATH = Path(os.getenv("CARMEN_SESSION_PATH", r"C:\xampp\tmp"))
UPLOAD_DIR = Path(os.getenv("CARMEN_UPLOAD_DIR", str(ROOT / "uploads" / "products")))

DB_CONFIG = {
    "host": os.getenv("DB_HOST", "127.0.0.1"),
    "port": int(os.getenv("DB_PORT", "3306")),
    "user": os.getenv("DB_USER", "root"),
    "password": os.getenv("DB_PASS", ""),
    "database": os.getenv("DB_NAME", "carmen_store"),
    "charset": "utf8mb4",
    "cursorclass": DictCursor,
    "autocommit": False,
}

app = Flask(__name__)


class ApiError(Exception):
    def __init__(self, message, status=422):
        super().__init__(message)
        self.message = message
        self.status = status


def fail(message, status=422):
    raise ApiError(message, status)


def get_db():
    if "db" not in g:
        g.db = pymysql.connect(**DB_CONFIG)
        with g.db.cursor() as cursor:
            cursor.execute("SET time_zone = '+08:00'")
    return g.db


@app.teardown_appcontext
def close_db(_error):
    conn = g.pop("db", None)
    if conn is not None:
        conn.close()


def parse_php_session(raw):
    session = {}
    uid = re.search(r"(?:^|;)uid\|i:(-?\d+);", raw)
    csrf = re.search(r"(?:^|;)csrf\|s:\d+:\"([^\"]*)\";", raw)
    if uid:
        session["uid"] = int(uid.group(1))
    if csrf:
        session["csrf"] = csrf.group(1)
    return session


def read_php_session():
    sid = request.cookies.get("carmen_sid", "")
    if not re.fullmatch(r"[A-Za-z0-9,-]+", sid):
        return {}
    path = SESSION_PATH / f"sess_{sid}"
    try:
        raw = path.read_text(encoding="utf-8")
    except (FileNotFoundError, PermissionError, UnicodeDecodeError):
        return {}
    return parse_php_session(raw)


def auth_user():
    session = read_php_session()
    uid = session.get("uid")
    if not uid:
        fail("Please log in again.", 401)
    with get_db().cursor() as cursor:
        cursor.execute(
            "SELECT id, full_name, username, email, role, status, created_at "
            "FROM users WHERE id = %s",
            (uid,),
        )
        row = cursor.fetchone()
    if not row or row["status"] != "active":
        fail("Please log in again.", 401)
    return row


def require_csrf():
    if request.method != "POST":
        return
    session = read_php_session()
    expected = session.get("csrf", "")
    supplied = request.headers.get("X-CSRF-Token", "")
    if not expected or not hmac.compare_digest(expected, supplied):
        fail("Session expired. Refresh the page and try again.", 419)


def safe_float(value):
    if value is None:
        return 0.0
    try:
        return float(value)
    except (TypeError, ValueError):
        return 0.0


def safe_int(value):
    if value is None:
        return 0
    try:
        return int(float(value))
    except (TypeError, ValueError, OverflowError):
        return 0


def text(value):
    return "" if value is None else str(value)


def round_money(value):
    return Decimal(str(value)).quantize(Decimal("0.01"), rounding=ROUND_HALF_UP)


def code(prefix, number):
    return f"{prefix}-{int(number):03d}"


def num_id(value):
    digits = re.sub(r"\D", "", text(value))
    return int(digits) if digits else 0


def iso_datetime(value):
    if isinstance(value, datetime):
        if value.tzinfo is None:
            value = value.replace(tzinfo=MANILA)
        return value.isoformat()
    return str(value)


def js_user(user):
    return {
        "fullName": user["full_name"],
        "username": user["username"],
        "email": user["email"],
        "role": user["role"],
        "createdAt": iso_datetime(user["created_at"]),
    }


def fmt_product(row):
    return {
        "id": code("PRD", row["id"]),
        "name": row["name"],
        "category": row["category"],
        "cost": float(row["cost"]),
        "selling": float(row["selling"]),
        "stock": int(row["stock"]),
        "min": int(row["min_stock"]),
        "barcode": row["barcode"],
        "emoji": row["emoji"],
        "image": f"uploads/products/{row['image']}" if row["image"] else None,
    }


def fmt_sale(row, items):
    return {
        "id": f"CS-{1000 + int(row['id'])}",
        "date": iso_datetime(row["created_at"]),
        "items": items,
        "subtotal": float(row["subtotal"]),
        "discount": float(row["discount"]),
        "total": float(row["total"]),
        "payment": row["payment"],
        "cashTendered": float(row["cash_tendered"]),
        "change": float(row["change_given"]),
        "customerId": code("CUS", row["customer_id"]) if row["customer_id"] else None,
        "customerName": row["customer_name"] or "Walk-in Customer",
        "balance": float(row["balance"]),
        "cashier": row["cashier"] or "Store staff",
    }


def load_data():
    conn = get_db()
    with conn.cursor() as cursor:
        cursor.execute("SELECT * FROM products ORDER BY id")
        products = [fmt_product(row) for row in cursor.fetchall()]

        cursor.execute("SELECT * FROM customers ORDER BY id")
        customers = [
            {"id": code("CUS", row["id"]), "name": row["name"], "phone": row["phone"]}
            for row in cursor.fetchall()
        ]

        cursor.execute(
            "SELECT s.*, u.full_name AS cashier, c.name AS customer_name "
            "FROM sales s "
            "LEFT JOIN users u ON u.id = s.user_id "
            "LEFT JOIN customers c ON c.id = s.customer_id "
            "WHERE s.voided_at IS NULL "
            "AND (s.created_at >= NOW() - INTERVAL 400 DAY "
            "OR (s.payment = 'Credit' AND s.balance > 0)) "
            "ORDER BY s.created_at DESC, s.id DESC"
        )
        rows = cursor.fetchall()

        item_map = {}
        if rows:
            ids = ",".join(str(int(row["id"])) for row in rows)
            cursor.execute(
                f"SELECT * FROM sale_items WHERE sale_id IN ({ids}) ORDER BY id"
            )
            for item in cursor.fetchall():
                item_map.setdefault(item["sale_id"], []).append(
                    {
                        "productId": (
                            code("PRD", item["product_id"])
                            if item["product_id"]
                            else None
                        ),
                        "name": item["name"],
                        "qty": int(item["qty"]),
                        "price": float(item["price"]),
                    }
                )

    sales = [
        fmt_sale(row, item_map.get(row["id"], []))
        for row in rows
    ]
    return {"products": products, "customers": customers, "sales": sales, "payments": []}


def product_save(payload, user):
    if user["role"] != "Administrator":
        fail("Only administrators can add or edit products.", 403)

    name = text(payload.get("name")).strip()[:120]
    if not name:
        fail("Product name is required.")

    cost = round_money(safe_float(payload.get("cost")))
    selling = round_money(safe_float(payload.get("selling")))
    stock = safe_int(payload.get("stock"))
    minimum = safe_int(payload.get("min"))
    if cost < 0 or selling < 0 or stock < 0 or minimum < 0:
        fail("Prices and stock cannot be negative.")

    category = text(payload.get("category")).strip()[:50] or "Other"
    emoji = text(payload.get("emoji")).strip()[:16] or "📦"
    barcode = text(payload.get("barcode")).strip()[:60]
    values = (name, category, cost, selling, stock, minimum, barcode, emoji)

    conn = get_db()
    with conn.cursor() as cursor:
        raw_id = payload.get("id")
        if raw_id:
            product_id = num_id(raw_id)
            cursor.execute(
                "UPDATE products SET name=%s, category=%s, cost=%s, selling=%s, "
                "stock=%s, min_stock=%s, barcode=%s, emoji=%s WHERE id=%s",
                (*values, product_id),
            )
        else:
            cursor.execute(
                "INSERT INTO products "
                "(name, category, cost, selling, stock, min_stock, barcode, emoji) "
                "VALUES (%s,%s,%s,%s,%s,%s,%s,%s)",
                values,
            )
            product_id = cursor.lastrowid
    conn.commit()
    return {"ok": True, "id": code("PRD", product_id)}


def delete_product_image(name):
    if name and re.fullmatch(r"[a-f0-9]+\.(jpg|png|gif|webp)", name):
        try:
            (UPLOAD_DIR / name).unlink()
        except FileNotFoundError:
            pass


def save_product_image(upload, old_name):
    data = upload.read(MAX_IMAGE_BYTES + 1)
    if len(data) > MAX_IMAGE_BYTES:
        fail("That image is too large. The limit is 2 MB.")
    try:
        with Image.open(io.BytesIO(data)) as image:
            image.verify()
            image_format = image.format
    except (UnidentifiedImageError, OSError):
        fail("Use a JPG, PNG, WebP or GIF image.")

    extension = {
        "JPEG": "jpg",
        "PNG": "png",
        "GIF": "gif",
        "WEBP": "webp",
    }.get(image_format)
    if not extension:
        fail("Use a JPG, PNG, WebP or GIF image.")

    UPLOAD_DIR.mkdir(parents=True, exist_ok=True)
    filename = f"{secrets.token_hex(10)}.{extension}"
    path = UPLOAD_DIR / filename
    try:
        path.write_bytes(data)
    except OSError as error:
        raise ApiError(
            "Could not save the image. Make sure the uploads/products folder is writable."
        ) from error

    try:
        conn = get_db()
        with conn.cursor() as cursor:
            cursor.execute(
                "UPDATE products SET image=%s WHERE id=%s",
                (filename, num_id(request.args.get("id", ""))),
            )
        conn.commit()
    except Exception:
        try:
            path.unlink()
        except FileNotFoundError:
            pass
        raise

    delete_product_image(old_name)
    return filename


def product_image(user):
    if user["role"] != "Administrator":
        fail("Only administrators can change product photos.", 403)
    product_id = num_id(request.args.get("id", ""))
    with get_db().cursor() as cursor:
        cursor.execute("SELECT image FROM products WHERE id=%s", (product_id,))
        row = cursor.fetchone()
    if not row:
        fail("Product not found.", 404)
    upload = request.files.get("image")
    if not upload:
        fail("Choose an image file.")
    save_product_image(upload, row["image"])
    return {"ok": True}


def restock(payload):
    quantity = safe_int(payload.get("qty"))
    if quantity <= 0 or quantity > 100000:
        fail("Enter a valid whole-number quantity.")
    conn = get_db()
    with conn.cursor() as cursor:
        cursor.execute(
            "UPDATE products SET stock = stock + %s WHERE id=%s",
            (quantity, num_id(payload.get("id"))),
        )
        if cursor.rowcount == 0:
            fail("Product not found.", 404)
    conn.commit()
    return {"ok": True}


def customer_save(payload):
    name = text(payload.get("name")).strip()[:100]
    if not name:
        fail("Customer name is required.")
    phone = text(payload.get("phone")).strip()[:40]
    conn = get_db()
    with conn.cursor() as cursor:
        cursor.execute(
            "INSERT INTO customers (name, phone) VALUES (%s,%s)",
            (name, phone),
        )
    conn.commit()
    return {"ok": True}


def sale_create(payload, user):
    lines = payload.get("items")
    if not isinstance(lines, list) or not lines:
        fail("Add at least one product to the cart.")

    payment = "Credit" if payload.get("payment") == "Credit" else "Cash"
    quantities = {}
    for line in lines:
        if not isinstance(line, dict):
            fail("Invalid cart item.")
        product_id = num_id(line.get("id"))
        quantity = safe_int(line.get("qty"))
        if product_id <= 0 or quantity <= 0:
            fail("Invalid cart item.")
        quantities[product_id] = quantities.get(product_id, 0) + quantity

    customer_id = None
    customer = None
    if payment == "Credit":
        customer_id = num_id(payload.get("customerId"))
        with get_db().cursor() as cursor:
            cursor.execute("SELECT name FROM customers WHERE id=%s", (customer_id,))
            customer = cursor.fetchone()
        if not customer:
            fail("Please select a registered customer.")

    conn = get_db()
    conn.begin()
    try:
        subtotal = Decimal("0")
        rows = []
        with conn.cursor() as cursor:
            for product_id in sorted(quantities):
                cursor.execute(
                    "SELECT * FROM products WHERE id=%s FOR UPDATE",
                    (product_id,),
                )
                product = cursor.fetchone()
                quantity = quantities[product_id]
                if not product:
                    raise ApiError("A product in the cart no longer exists.")
                if int(product["stock"]) < quantity:
                    raise ApiError(
                        f"Insufficient stock for {product['name']}."
                    )
                subtotal += Decimal(str(product["selling"])) * quantity
                rows.append((product, quantity))

        subtotal = round_money(subtotal)
        discount = min(
            max(Decimal("0"), round_money(safe_float(payload.get("discount")))),
            subtotal,
        )
        total = round_money(subtotal - discount)
        if total <= 0:
            raise ApiError("Grand total must be greater than zero.")

        tender = Decimal("0")
        change = Decimal("0")
        if payment == "Cash":
            tender = round_money(safe_float(payload.get("cashTendered")))
            if tender < total:
                raise ApiError(
                    "Cash tendered is less than the grand total."
                )
            change = round_money(tender - total)

        with conn.cursor() as cursor:
            cursor.execute(
                "INSERT INTO sales "
                "(user_id, customer_id, payment, subtotal, discount, total, "
                "cash_tendered, change_given, balance) "
                "VALUES (%s,%s,%s,%s,%s,%s,%s,%s,%s)",
                (
                    user["id"],
                    customer_id,
                    payment,
                    subtotal,
                    discount,
                    total,
                    tender,
                    change,
                    total if payment == "Credit" else Decimal("0"),
                ),
            )
            sale_id = cursor.lastrowid

            output_items = []
            for product, quantity in rows:
                cursor.execute(
                    "INSERT INTO sale_items "
                    "(sale_id, product_id, name, qty, price) "
                    "VALUES (%s,%s,%s,%s,%s)",
                    (
                        sale_id,
                        product["id"],
                        product["name"],
                        quantity,
                        product["selling"],
                    ),
                )
                cursor.execute(
                    "UPDATE products SET stock=stock-%s WHERE id=%s",
                    (quantity, product["id"]),
                )
                output_items.append(
                    {
                        "productId": code("PRD", product["id"]),
                        "name": product["name"],
                        "qty": quantity,
                        "price": float(product["selling"]),
                    }
                )
        conn.commit()
    except Exception:
        conn.rollback()
        raise

    return {
        "id": f"CS-{1000 + sale_id}",
        "date": datetime.now(MANILA).isoformat(),
        "items": output_items,
        "subtotal": float(subtotal),
        "discount": float(discount),
        "total": float(total),
        "payment": payment,
        "cashTendered": float(tender),
        "change": float(change),
        "customerId": code("CUS", customer_id) if customer_id else None,
        "customerName": customer["name"] if customer else "Walk-in Customer",
        "balance": float(total) if payment == "Credit" else 0,
        "cashier": user["full_name"],
    }


def payment_create(payload, user):
    customer_id = num_id(payload.get("customerId"))
    amount = round_money(safe_float(payload.get("amount")))
    if amount <= 0:
        fail("Enter a payment amount above zero.")

    conn = get_db()
    conn.begin()
    try:
        with conn.cursor() as cursor:
            cursor.execute(
                "SELECT id, balance FROM sales "
                "WHERE customer_id=%s AND payment='Credit' "
                "AND voided_at IS NULL AND balance > 0 "
                "ORDER BY created_at, id FOR UPDATE",
                (customer_id,),
            )
            debts = cursor.fetchall()
        owed = round_money(
            sum((Decimal(str(row["balance"])) for row in debts), Decimal("0"))
        )
        if amount > owed:
            raise ApiError(
                f"Enter a valid amount up to ₱{owed:.2f}."
            )

        left = amount
        with conn.cursor() as cursor:
            for debt in debts:
                if left <= 0:
                    break
                paid = min(Decimal(str(debt["balance"])), left)
                balance = round_money(Decimal(str(debt["balance"])) - paid)
                cursor.execute(
                    "UPDATE sales SET balance=%s WHERE id=%s",
                    (balance, debt["id"]),
                )
                left = round_money(left - paid)

            cursor.execute(
                "INSERT INTO payments (customer_id, user_id, amount) "
                "VALUES (%s,%s,%s)",
                (customer_id, user["id"], amount),
            )
        conn.commit()
    except Exception:
        conn.rollback()
        raise
    return {"ok": True}


def profile_save(payload, user):
    name = text(payload.get("fullName")).strip()
    email = text(payload.get("email")).strip()
    password = text(payload.get("password"))
    confirm = text(payload.get("confirm"))
    if not name or not re.fullmatch(r"[^@\s]+@[^@\s]+\.[^@\s]+", email):
        fail("Enter your name and a valid email address.")
    if password:
        if len(password) < 6:
            fail("Password must be at least 6 characters.")
        if password != confirm:
            fail("New passwords do not match.")

    conn = get_db()
    with conn.cursor() as cursor:
        cursor.execute(
            "SELECT 1 FROM users WHERE email=%s AND id<>%s",
            (email, user["id"]),
        )
        if cursor.fetchone():
            fail("That email is already being used.")

        if password:
            password_hash = bcrypt.hashpw(
                password.encode("utf-8"), bcrypt.gensalt(rounds=12)
            ).decode("utf-8")
            cursor.execute(
                "UPDATE users SET full_name=%s, email=%s, password_hash=%s "
                "WHERE id=%s",
                (name, email, password_hash, user["id"]),
            )
        else:
            cursor.execute(
                "UPDATE users SET full_name=%s, email=%s WHERE id=%s",
                (name, email, user["id"]),
            )
    conn.commit()
    user["full_name"] = name
    user["email"] = email
    return {"user": js_user(user)}


@app.after_request
def add_cors_headers(response):
    origin = request.headers.get("Origin")
    if origin in ALLOWED_ORIGINS:
        response.headers["Access-Control-Allow-Origin"] = origin
        response.headers["Vary"] = "Origin"
        response.headers["Access-Control-Allow-Credentials"] = "true"
        response.headers["Access-Control-Allow-Headers"] = (
            "Content-Type, X-CSRF-Token"
        )
        response.headers["Access-Control-Allow-Methods"] = "GET, POST, OPTIONS"
        response.headers["Access-Control-Max-Age"] = "3600"
    return response


@app.route("/api", methods=["GET", "POST", "OPTIONS"])
def api():
    if request.method == "OPTIONS":
        return "", 204

    user = auth_user()
    require_csrf()
    action = request.args.get("action", "")
    payload = request.get_json(silent=True) if request.method == "POST" else {}
    if not isinstance(payload, dict):
        payload = {}

    if action == "data":
        return jsonify(load_data())
    if action == "product_save":
        return jsonify(product_save(payload, user))
    if action == "product_image":
        return jsonify(product_image(user))
    if action == "restock":
        return jsonify(restock(payload))
    if action == "customer_save":
        return jsonify(customer_save(payload))
    if action == "sale_create":
        return jsonify(sale_create(payload, user))
    if action == "payment_create":
        return jsonify(payment_create(payload, user))
    if action == "profile_save":
        return jsonify(profile_save(payload, user))
    fail("Unknown action.", 404)


@app.errorhandler(ApiError)
def api_error(error):
    return jsonify({"error": error.message}), error.status


@app.errorhandler(pymysql.MySQLError)
def database_error(error):
    app.logger.exception("Database error: %s", error)
    return (
        jsonify(
            {
                "error": (
                    "Database error. Check that MySQL is running and "
                    "schema.sql is imported."
                )
            }
        ),
        500,
    )


@app.errorhandler(Exception)
def unexpected_error(error):
    app.logger.exception("Unexpected API error: %s", error)
    return jsonify({"error": "Unexpected server error."}), 500


if __name__ == "__main__":
    app.run(host="127.0.0.1", port=5000, debug=False)
