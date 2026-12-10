# Richiamo Coffee UNIMAS – Web Ordering System

Campus coffee pre-order and pickup web application built with PHP, MySQL (PDO), HTML/CSS, and JavaScript.

# Richiamo Coffee UNIMAS – Web Ordering System

## 1. Local Setup (XAMPP)

1. Start **Apache** and **MySQL** in the XAMPP Control Panel.
2. Clone this repository into `C:\xampp\htdocs\`:
   ```bash
   cd C:\xampp\htdocs
   git clone https://github.com/reseldarb09/richiamo-unimas.git
   ```
3. Open phpMyAdmin (http://localhost/phpmyadmin), create a database named `richiamo_unimas`
   (collation `utf8mb4_unicode_ci`), select it, then import `database.sql`.
4. Copy `config.example.php` to `config.php` and fill in your own DB, Billplz sandbox and SMTP details.
   **Never commit `config.php`** (it is in `.gitignore`).
5. Open http://localhost/richiamo-unimas/index.php

> Pickup slots in the seed data are created relative to import time, so they expire.
> Re-run the slot INSERT in `database.sql` if the checkout shows no slots.

## 2. Test Accounts (password: `Test@123`)

| Role     | Email                   |
|----------|-------------------------|
| Customer | aina@siswa.unimas.my    |
| Barista  | barista@richiamo.my     |
| Admin    | admin@richiamo.my       |

## 3. File Locations

- **Customer pages** go in `customer/`: `login.php`, `register.php`, `menu.php`, `cart.php`, `orders.php`, `profile.php`, `logout.php`
- **Barista pages** go in `barista/`: `queue.php`, `stock.php`
- **Admin pages** go in `admin/`: `dashboard.php`, `products.php`, `reports.php`, `users.php`

## 4. Coding Rules

- Start every page with `require_once __DIR__ . '/../includes/header.php';`
  and end with `require_once __DIR__ . '/../includes/footer.php';`
- On Barista and Admin pages, set `$wideLayout = true;` **before** requiring `header.php`.
- Use prepared statements (PDO/mysqli) for every query, and `htmlspecialchars()` for all output.
- Never hard-code secrets; read them from `config.php`.

Use the existing $pdo connection with prepared statements — do not create a new database connection.

Escape all output with e($var) and protect restricted pages with requireRole('customer'), requireRole('barista'), or requireRole('admin').
