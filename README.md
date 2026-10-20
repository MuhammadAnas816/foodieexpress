# 🍔 FoodieExpress - Online Food Delivery & Restaurant Management System

FoodieExpress is a full-featured PHP & MySQL online food ordering platform with multi-role access (Customers, Restaurant Owners, and Platform Administrators).

---

## 🚀 Features

### 👤 Customer Experience
- Browse restaurant catalog by cuisine and location.
- Interactive food menu with category filtering.
- Dynamic cart, address management, and checkout.
- Order tracking with live status updates (Pending, Confirmed, Preparing, Out for Delivery, Delivered).
- Order review and rating system.

### 🍳 Restaurant Owner Portal (`/owner/`)
- Dedicated portal for restaurant managers to view their incoming kitchen orders.
- Real-time status transitions: *Confirm Order*, *Start Preparing*, *Food Ready & Out for Delivery*.
- Customer contact integration with direct phone calling.
- Menu management: Add new dishes and toggle items as *Available* or *Sold Out*.

### 🛠️ Platform Admin Panel (`/admin/`)
- Comprehensive dashboard with business analytics and total revenue stats.
- Restaurant management: Add/edit restaurants, set delivery fees, and toggle active status.
- Global order management across all restaurants.
- Category and review moderation.

---

## 🛠️ Technology Stack
- **Backend:** PHP 8+ (PDO, Secure Authentication, Prepared Statements, Session Protection, CSRF Tokens)
- **Database:** MySQL / MariaDB (InnoDB, Foreign Key Constraints)
- **Frontend:** Responsive HTML5, CSS3, JavaScript
- **Deployment:** Compatible with Apache, XAMPP, and Shared/cPanel Hosting (e.g. InfinityFree, Hostinger)

---

## 📦 Setup & Installation

1. **Clone the repository:**
   ```bash
   git clone <repository-url>
   ```

2. **Import the Database:**
   - Create a MySQL database (e.g., `foodieexpress_db`).
   - Import the schema from `foodieexpress_db.sql` via phpMyAdmin or MySQL CLI:
     ```bash
     mysql -u root -p foodieexpress_db < foodieexpress_db.sql
     ```

3. **Configure Database Connection:**
   - Open `config/database.php` and set your database credentials:
     ```php
     $host = "127.0.0.1";
     $dbname = "foodieexpress_db";
     $username = "root";
     $password = "";
     ```

4. **Run the Application:**
   - Start Apache and MySQL in XAMPP.
   - Open your browser at `http://localhost/foodieexpress/`.

---

## 🔑 Default Roles & Accounts

| Role | Email | Password | Access |
| :--- | :--- | :--- | :--- |
| **Admin** | `muhammadanas22727@gmail.com` | *(configured in setup)* | Full Admin Dashboard (`/admin/`) |
| **Owner** | `owner@burgerpalace.com` | `Owner1234` | Kitchen & Orders Portal (`/owner/`) |
| **Customer** | *(Register new via `/register.php`)* | - | Ordering & Tracking (`/dashboard.php`) |

---

## 📄 License
This project is open source and available under the [MIT License](LICENSE).

