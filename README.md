# DejaBrew

Coffee ordering system. PHP + PDO + MySQL/MariaDB (XAMPP).

## Setup
1. Start Apache and MySQL in XAMPP.
2. In phpMyAdmin, import `database/dejabrew.sql` (it creates the `dejabrew` database).
3. Check `includes/config.php` (host, port, user, password, database name).
4. Put the folder in `htdocs`, then open `http://localhost/dejabrew-system/`.
5. Staff accounts are added directly to the `users` table (role = staff). Customers sign up from `signup.php`.

## Features
- Sign up and login (password_hash / password_verify), login attempt limit
- Sessions, role-protected pages (customer / staff), logout
- CRUD: products (add, view, edit, archive, delete permanently), categories, cart, orders
- Prepared statements (PDO), htmlspecialchars-style escaping, CSRF token on staff forms
