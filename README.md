<div align="center">

# 🌿 AyurVedam — Holistic Hospital & Clinic Management Portal

[![Live Website](https://img.shields.io/badge/🌐%20Visit%20Live%20Website-ayurvedam.free.je-0f6b5b?style=for-the-badge&logoColor=white)](https://ayurvedam.free.je/)
[![PHP](https://img.shields.io/badge/PHP-8.2+-777BB4?style=for-the-badge&logo=php&logoColor=white)](https://www.php.net/)
[![MySQL](https://img.shields.io/badge/MySQL-MariaDB-4479A1?style=for-the-badge&logo=mysql&logoColor=white)](https://www.mysql.com/)
[![Apache](https://img.shields.io/badge/Apache-.htaccess-D22128?style=for-the-badge&logo=apache&logoColor=white)](https://httpd.apache.org/)

<p>
  <a href="https://ayurvedam.free.je/">
    <img src="https://img.shields.io/badge/🚀%20Open%20Live%20Demo-Click%20Here-16a34a?style=flat-square" alt="Open Live Demo">
  </a>
  <a href="#-core-panels">
    <img src="https://img.shields.io/badge/🏥%20Panels-Admin%20%7C%20Reception%20%7C%20Patient-0284c7?style=flat-square" alt="Panels">
  </a>
  <a href="#-security--architecture">
    <img src="https://img.shields.io/badge/🔒%20Security-CSRF%20%2B%20Prepared%20SQL-d97706?style=flat-square" alt="Security">
  </a>
  <a href="#-quick-local-setup">
    <img src="https://img.shields.io/badge/⚙️%20Setup-XAMPP%20%2F%20cPanel-7c3aed?style=flat-square" alt="Setup">
  </a>
</p>

**AyurVedam** is a full-stack Ayurvedic & multi-specialty hospital management web application with dedicated **Admin**, **Reception**, and **Patient** portals, appointment scheduling, diagnostic report tracking, wellness & blog publishing, and blood/organ donation workflows.

</div>

---

## 🔗 Quick Access

| Resource | Action |
|---|---|
| 🌐 **Live Website** | [![Launch](https://img.shields.io/badge/Launch%20Site-https%3A%2F%2Fayurvedam.free.je%2F-0f6b5b?style=for-the-badge)](https://ayurvedam.free.je/) |
| 🩺 **Appointment Booking** | [![Book](https://img.shields.io/badge/Book%20Appointment-%2Fappointment-0284c7?style=for-the-badge)](https://ayurvedam.free.je/appointment) |
| 🧠 **Mental Wellness** | [![Wellness](https://img.shields.io/badge/Mental%20Wellness-%2Fmental__wellness-7c3aed?style=for-the-badge)](https://ayurvedam.free.je/mental_wellness) |

---

## 🏥 Core Panels

### 1. 🛡️ Admin Panel (`admin_panel.php`)
- **Zero-wait Prefetched Workspaces**: Hover & idle background prefetching for instant section switching.
- **Core Management**: Patients, Doctors, Appointments, Medical Reports, Team Access, Activity Logs, Contact Messages, and File Manager.
- **Site Content & Configuration (`others/site_modules.php`)**:
  - 📰 **Blog Management** — Add, Edit (auto-populated dropdown + row edit), Image Upload, Publish/Draft toggle, and Remove.
  - 🌿 **Wellness Programs** — Manage Mental Wellness and department treatment programs.
  - 🏥 **Departments** — Create, Edit, Activate/Deactivate, and Remove medical departments.
  - ❤️ **Donation Desk** — Review Blood Donation & Organ Donation requests and update status.
  - 🏢 **Hospital Content** — Manage Services, About Us / Mission, and Patient Testimonials.
  - ⚙️ **Website Settings** — Configure branding, contact numbers, social links, and maintenance mode.

### 2. 🛎️ Reception Panel (`reception_panel.php`)
- Patient registration approvals & ID verification.
- Appointment queue management (pending, confirmed, cancelled) with email alerts.
- Doctor availability, diagnostic report updates, inquiry replies, departments, donation desk, and reception login logs.

### 3. 🧑‍⚕️ Patient Panel (`dashboard/patient_dashboard.php`)
- Upcoming appointment highlight, full visit timeline, diagnostic reports table, prescriptions, and billing overview.
- Live dashboard search, notification jump-to-panel, direct **Book Appointment** link, and CSRF-protected **Edit Profile** form.

---

## 🔒 Security & Architecture

- **Environment Isolation**: Credentials (`DB_*`, `ADMIN_*`, `RECEPTION_*`, `MAIL_SMTP_*`) live strictly in `.env` (excluded via `.gitignore` and blocked from HTTP access by `.htaccess`).
- **Database Safety**: Prepared statements (`mysqli_prepare`) across dynamic queries and sanitized schema dump (`database/ayurvedam.sql` with zero user credentials or PII).
- **Request Protection**: CSRF token verification (`hash_equals`) on state-changing `POST` actions, `HttpOnly` / `SameSite` session cookies, and Apache security headers (`X-Content-Type-Options`, `X-Frame-Options`, `Referrer-Policy`).

---

## ⚙️ Quick Local Setup (XAMPP)

1. **Clone the repository** into `htdocs`:
   ```bash
   git clone https://github.com/toughefforts/ayurvedam.git
   ```
2. **Create `.env`** from `.env.example` and configure your local MySQL & SMTP values.
3. **Import Database**:
   - Create a database named `ayurvedam` in phpMyAdmin.
   - Import `database/ayurvedam.sql`.
4. **Launch**:
   - Start **Apache** and **MySQL** in XAMPP.
   - Visit `http://localhost/ayurvedam/`.
