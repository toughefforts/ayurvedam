<div align="center">

# 🌿 AyurVedam — Holistic Hospital & Clinic Management System

[![Live Website](https://img.shields.io/badge/🌐%20Visit%20Live%20Website-ayurvedam.free.je-0f6b5b?style=for-the-badge&logoColor=white)](https://ayurvedam.free.je/)
[![PHP](https://img.shields.io/badge/PHP-8.2+-777BB4?style=for-the-badge&logo=php&logoColor=white)](https://www.php.net/)
[![MySQL](https://img.shields.io/badge/MySQL-MariaDB-4479A1?style=for-the-badge&logo=mysql&logoColor=white)](https://www.mysql.com/)
[![Apache](https://img.shields.io/badge/Apache-.htaccess-D22128?style=for-the-badge&logo=apache&logoColor=white)](https://httpd.apache.org/)

<p>
  <a href="https://ayurvedam.free.je/">
    <img src="https://img.shields.io/badge/🚀%20Open%20Live%20Demo-Click%20Here-16a34a?style=flat-square" alt="Open Live Demo">
  </a>
  <a href="#-project-architecture--codebase-map">
    <img src="https://img.shields.io/badge/📁%20Codebase-Full%20Architecture-0284c7?style=flat-square" alt="Codebase Architecture">
  </a>
  <a href="#-core-portals--features">
    <img src="https://img.shields.io/badge/🏥%20Panels-Admin%20%7C%20Reception%20%7C%20Patient-7c3aed?style=flat-square" alt="Panels">
  </a>
  <a href="#-database-schema-26-tables">
    <img src="https://img.shields.io/badge/🗄️%20Database-26%20Tables-0f766e?style=flat-square" alt="Database">
  </a>
  <a href="#-security-architecture">
    <img src="https://img.shields.io/badge/🔒%20Security-CSRF%20%2B%20Prepared%20SQL-d97706?style=flat-square" alt="Security">
  </a>
</p>

**AyurVedam** is a full-stack Ayurvedic and multi-specialty hospital management web application built with **PHP 8+**, **MySQL/MariaDB**, **Apache (`mod_rewrite`)**, and **PHPMailer**. It unifies a public hospital portal with three authenticated operational dashboards: **Admin Panel**, **Reception Panel**, and **Patient Panel**.

</div>

---

## 🔗 Quick Links

| Resource | Link |
|---|---|
| 🌐 **Live Website** | [![Launch](https://img.shields.io/badge/Launch%20Site-https%3A%2F%2Fayurvedam.free.je%2F-0f6b5b?style=for-the-badge)](https://ayurvedam.free.je/) |
| 🩺 **Book Appointment** | [![Book](https://img.shields.io/badge/Book%20Appointment-%2Fappointment-0284c7?style=for-the-badge)](https://ayurvedam.free.je/appointment) |
| 🧠 **Mental Wellness** | [![Wellness](https://img.shields.io/badge/Mental%20Wellness-%2Fmental__wellness-7c3aed?style=for-the-badge)](https://ayurvedam.free.je/mental_wellness) |
| ❤️ **Donation Portal** | [![Donate](https://img.shields.io/badge/Become%20a%20Donor-%2Fbecome__a__donor-dc2626?style=for-the-badge)](https://ayurvedam.free.je/become_a_donor) |

---

## 📁 Project Architecture & Codebase Map

```text
ayurvedam/
├── index.php                     # Public landing page (includes header, navbar, body, footer)
├── admin_panel.php               # Main Admin Dashboard (lazy-loaded & prefetched sections)
├── reception_panel.php           # Main Reception Desk Dashboard
├── .htaccess                     # Clean URLs, directory protection, and HTTP security headers
├── .env.example                  # Environment variable template (DB, Admin, Reception, SMTP)
├── HOSTING_GUIDE.md              # Step-by-step hosting guide (Hostinger/cPanel, InfinityFree, VPS)
│
├── auth/                         # Authentication & Account Recovery
│   ├── login.php                 # Patient login
│   ├── register.php              # Patient registration with ID proof upload & CAPTCHA
│   ├── logout.php                # Patient logout
│   ├── forgot_password.php       # Password reset flow
│   ├── send_otp.php              # OTP email dispatch
│   ├── verify_otp.php            # OTP verification
│   ├── reception_login.php       # Reception staff login
│   └── reception_logout.php      # Reception staff logout
│
├── dashboard/                    # Patient Portal
│   └── patient_dashboard.php     # Patient overview, appointments, reports, prescriptions, billing & profile edit
│
├── admin_management/             # Admin User & Access Control Module
│   ├── admin_management.php      # Module controller & UI renderer
│   └── add_admin.php, edit_admins.php, delete_admins.php, view_admins.php, search_admins.php, active_admins.php
│
├── patient_management/           # Patient Records & Approval Module (Admin + Reception)
│   ├── patient_management.php    # Module controller & UI renderer
│   └── add_patients.php, edit_patients.php, delete_patients.php, view_patients.php, search_patients.php,
│       pending_patients.php, approved_patients.php, rejected_patients.php, patient_analytics.php
│
├── doctor_management/            # Doctor Directory & Scheduling Module (Admin + Reception)
│   ├── doctor_management.php     # Module controller & UI renderer
│   ├── image_helpers.php         # Doctor image path & fallback resolution
│   └── add_doctors.php, edit_doctors.php, delete_doctors.php, view_doctors.php, search_doctors.php, doctor_analytics.php
│
├── appointments/                 # Public Booking & Appointment Management
│   ├── appointment.php           # Public/patient appointment booking form
│   └── appointment_management/   # add_appointments.php, view_appointments.php, search_appointments.php,
│                                 # pending_appointments.php, confirmed_appointments.php, cancelled_appointments.php,
│                                 # delete_appointment.php, appointment_analytics.php, appointment_management.php
│
├── others/                       # Shared Operational Modules
│   ├── site_modules.php          # Blog, Wellness, Departments, Donation Desk, Hospital Content & Settings CRUD
│   ├── messages.php              # Contact inquiry inbox, status filtering, and email reply system
│   ├── activity_logs.php         # Login & admin activity audit viewer
│   ├── file_manager.php          # Admin workspace file browser & editor
│   ├── secure_upload.php         # Secure file upload helper
│   └── report_management/        # add_reports.php, edit_reports.php, delete_reports.php, view_reports.php,
│                                 # download_reports.php, handle_reports.php, pending_reports.php, completed_reports.php,
│                                 # rejected_reports.php, search_reports.php, report_analytics.php, report_management.php
│
├── department/                   # Specialty Department & Clinical Team Pages
│   └── ayurveda.php, cardiology.php, emergency.php, naturopathy.php, neurology.php, orthopedics.php,
│       panchakarma.php, pediatrics.php, physiotherapy.php, senior_doctors.php, junior_doctors.php, team.php, therapists.php
│
├── hospital/                     # Institutional Information Pages
│   └── about.php, contact.php, diet_experts.php, doctors.php, history.php, mission.php, services.php, visiting_consultants.php
│
├── donation/                     # Blood & Organ Donation Flows
│   └── become_a_donor.php, donation_form.php, terms_blood.php, terms_organ.php
│
├── wellness/                     # Mental Wellness Programs
│   └── mental_wellness.php       # Dynamic Mental Wellness treatments page
│
├── inquiry/                      # Contact Inquiry Endpoints
│   └── index.php, inquiry.php, reply_inquiry.php, search.php
│
├── misc/                         # Additional Public Pages
│   └── certifications.php, departments.php
│
├── config/                       # Configuration Loaders
│   ├── config.php                # Base URL & app_root() / app_url() helpers
│   ├── db.php                    # MySQLi connection (utf8mb4)
│   ├── mail.php                  # SMTP settings loaded from .env
│   └── reception.php             # Reception credentials config loaded from .env
│
├── includes/                     # Core Shared Helpers & Layout Partials
│   ├── env.php                   # .env parser (AyurVedamEnv)
│   ├── session.php               # Hardened session configuration
│   ├── csrf.php                  # CSRF token helpers
│   ├── captcha.php               # Form CAPTCHA generator & validator
│   ├── admin_auth.php            # Admin authentication, schema bootstrap & alert dispatch
│   ├── reception_auth.php        # Reception authentication & session guards
│   ├── input_validation.php      # Input sanitization & validation
│   ├── upload_validation.php     # File extension, MIME & size validation
│   ├── mailer.php                # PHPMailer wrapper
│   ├── error_logger.php          # Structured error logging
│   ├── performance_monitor.php   # Request timing/performance monitor
│   └── header.php, navbar.php, body.php, footer.php
│
├── mail/                         # Bundled PHPMailer Library
│   └── Exception.php, PHPMailer.php, SMTP.php
│
├── database/                     # Database Schema & Public Seed Data
│   └── ayurvedam.sql             # Sanitized 26-table schema + public content/image seed data
│
└── assets/                       # Frontend Assets
    ├── css/                      # Modular stylesheets (admin/, appointment/, global/, others/, pages/, reception/)
    ├── js/                       # Modular scripts (admin/, global/, pages/)
    └── images/                   # Hospital, doctor, blog, certification, department & treatment media
```

---

## 🏥 Core Portals & Features

### 1. 🛡️ Admin Panel (`admin_panel.php`)
- **Zero-Wait Prefetched Navigation**: Uses hover/focus (`pointerenter`, `focusin`) and `requestIdleCallback` background prefetching (`assets/js/admin/admin-panel.js`) so clicking any card or sidebar item opens immediately.
- **Core Operations**: Full CRUD, search, status filtering, and analytics for **Patients**, **Doctors**, **Appointments**, **Diagnostic Reports**, and **Admin Team Access**.
- **Site Content & Settings (`others/site_modules.php`)**:
  - 📰 **Blog Management** — Add, Edit (auto-populated dropdown & row-click edit), Image Upload (`assets/images/blog/`), Publish/Draft toggle, and Remove.
  - 🌿 **Wellness Programs** — Add, Edit, Search, and Remove `Mental Wellness` and department treatments.
  - 🏥 **Departments** — Add, Edit, Activate/Deactivate, and Remove departments.
  - ❤️ **Donation Desk** — Review Blood Donations & Organ Pledges and update verification status.
  - 🏢 **Hospital Content** — Manage Services, About Us / Mission / History, and Patient Testimonials.
  - ⚙️ **Website Settings** — Configure hospital contact details, branding, social URLs, and maintenance mode.
- **Audit & Tools**: **Activity Logs**, **Contact Messages Inbox** (with email replies), and **File Manager**.

### 2. 🛎️ Reception Panel (`reception_panel.php`)
- Dedicated reception workspace with background section prefetching.
- Manage **Pending Patient Approvals** (with automated approval/rejection emails), **Appointment Requests**, **Doctor Availability**, **Diagnostic Reports**, **Departments**, **Donation Desk**, **Messages**, and **Reception Activity Logs**.

### 3. 🧑‍⚕️ Patient Panel (`dashboard/patient_dashboard.php`)
- **Overview & Stats**: Displays total appointments, reports, doctors visited, and prescriptions.
- **Appointments & Records**: Upcoming visit highlight, full appointment timeline, full-width 5-column **Recent Reports** table, **Current Medicines**, and **Billing Overview**.
- **Interactive Tools**: Live topbar search filtering, notification bell scroll-to-panel, direct **Book Appointment** links, and an inline CSRF-protected **Edit Profile** form.

### 4. 🌍 Public Website (`index.php` & Department/Hospital Pages)
- Responsive home page (`includes/body.php`) featuring department showcase, **Health Tips Blog Slider** (filtered to `published` posts), hospital services, patient video testimonials, and contact/inquiry forms.
- Dedicated pages for 9+ medical & Ayurvedic departments, **Mental Wellness**, **Blood & Organ Donation**, **Emergency Care**, and **Certifications**.

---

## 🗄️ Database Schema (26 Tables)

Defined in `database/ayurvedam.sql` (sanitized for safe public distribution — contains all table structures and public image/content seed data, with **zero** user credentials, password hashes, or patient PII):

- **Users & Access**: `admin_users`, `reception_users`, `patients`, `tokens`, `login_logs`, `admin_activity_logs`
- **Clinical Operations**: `doctors`, `therapists`, `departments`, `appointments`, `reports`, `treatments`
- **Donations & Inquiries**: `blood_donations`, `organ_donations`, `donation_details`, `inquiries`
- **Public Content & Config**: `blog_posts`, `services`, `about_us`, `history`, `certifications`, `home_features`, `team`, `testimonials`, `emergency_details`, `site_settings`

---

## 🔒 Security Architecture

- **Credential Isolation**: All database, admin, reception, and SMTP credentials are stored in `.env` (excluded via `.gitignore` and blocked from web access by `.htaccess`).
- **SQL Injection Protection**: Uses `mysqli_prepare` parameterized queries across authentication, CRUD, and dashboard modules.
- **CSRF & Session Hardening**: Validates CSRF tokens (`hash_equals`) on state-changing `POST` requests and enforces `HttpOnly`, `SameSite`, and optional HTTPS `Secure` cookies.
- **Upload & Directory Protection**: `.htaccess` blocks direct HTTP access to `config/`, `includes/`, `mail/`, `logs/`, `tmp/`, `uploads/identity_proofs/`, `uploads/appointment_documents/`, and management sub-modules, and disables PHP execution inside `uploads/` and `assets/`.
- **Security Headers**: Sets `X-Content-Type-Options: nosniff`, `X-Frame-Options: SAMEORIGIN`, and `Referrer-Policy: strict-origin-when-cross-origin`.

---

## ⚙️ Local Setup (XAMPP)

1. **Clone the repository** into your XAMPP `htdocs` folder:
   ```bash
   git clone https://github.com/toughefforts/ayurvedam.git
   ```
2. **Create `.env`** from `.env.example` and configure your local database and SMTP credentials.
3. **Import the Database**:
   - Open `http://localhost/phpmyadmin` and create a database named `ayurvedam`.
   - Import `database/ayurvedam.sql`.
4. **Run**:
   - Start **Apache** and **MySQL** in XAMPP Control Panel.
   - Open `http://localhost/ayurvedam/`.

> For live server deployment (Hostinger/cPanel, InfinityFree, or Ubuntu VPS), see [HOSTING_GUIDE.md](HOSTING_GUIDE.md).
