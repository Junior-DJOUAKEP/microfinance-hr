<h1 align="center">👥 MicroFinance HR</h1>

<p align="center">
  <b>Human Resources Information System (HRIS) & staff records archiving for multi-branch companies</b><br>
  Staff files · Careers · Leave & permissions · Org charts · HR letters · Automatic backups
</p>

<p align="center">
  <img src="https://img.shields.io/badge/PHP-8+-777BB4?style=flat-square&logo=php&logoColor=white" />
  <img src="https://img.shields.io/badge/MySQL-MariaDB-4479A1?style=flat-square&logo=mysql&logoColor=white" />
  <img src="https://img.shields.io/badge/Bootstrap-5-7952B3?style=flat-square&logo=bootstrap&logoColor=white" />
  <img src="https://img.shields.io/badge/Runs%20on-XAMPP-FB7A24?style=flat-square&logo=xampp&logoColor=white" />
  <img src="https://img.shields.io/badge/Version-1.2.1-4D5191?style=flat-square" />
  <img src="https://img.shields.io/badge/UI-French-lightgrey?style=flat-square" />
</p>

<p align="center">
  <img src="screenshots/dashboard.png" alt="Dashboard" width="90%">
</p>

---

## 📌 Overview

**MicroFinance HR** is a complete HR management application built for companies with a **head office and several branches**, such as microfinance institutions, banks and SMEs. It digitises every staff file and follows each employee's whole career, from hiring to retirement. It also automates leave calculation, permissions, official letters and org charts.

The application runs **fully offline** on a local server (XAMPP). Other computers on the office network can reach it from a browser. All libraries are bundled.

> This repository is a **demo version** with generic branding. The optional demo data is entirely fictitious.

---

## ✨ Key Features

### 🗂️ Staff records & archiving
- A complete employee profile covering identity, contacts, emergency contact, job, contract, CNPS number and diplomas
- Staff types: **employee, probation period, academic or professional intern, field collector**
- **Unlimited scanned documents** in 4 categories (*Staff file, Account opening, Bank loan, Other*), with more than 30 formats accepted
- A **file checklist** for each staff type, with a completeness rate and alerts for incomplete files
- Auto-generated staff IDs (`MFH-AKW-2019-0005`)

### 📈 Career management
- A **full career timeline**: hiring, confirmation, promotions, transfers and position changes, with effective dates
- **Positions created on the fly**, with job descriptions that can be written or imported and keep their version history
- **Departures** (resignation, dismissal, retirement…) with an exit checklist
- **Retirement forecast** with alerts 12 months in advance

### 🏖️ Leave & permissions
- **Automatic annual leave calculation**: 1.5 working days per month, a seniority bonus, and an eligibility rule after 2 years as a confirmed employee
- **Special leave** (maternity, sick leave, exceptional leave) that is not deducted from the balance
- **Permissions** counted in hours, with a yearly cap
- **Public holidays** handled automatically, with Good Friday and Ascension computed for each year
- An absence calendar, plus **printable decisions** with logo and signatory

### 🏢 Organisation
- Branches organised by **region (the 10 regions of Cameroon) and city**, plus a head office
- **Interactive org charts** (general, head office or per branch), with zoom, vacant-position display and printing
- HR statistics by branch, status, gender, age and seniority

### 📝 HR documents
- **Letter templates** (certificates, decisions…) filled in automatically with the employee's data
- Printable staff sheets, leave decisions and lists

### 🔐 Users & security
| Profile | Rights |
|---|---|
| **Super admin** | Everything, plus users, backups and restore, recycle bin, audit log, system settings |
| **HR** | All staff management, documents, leave, letters, departures, positions, import, HR settings |
| **Management** | Read and print only |

- Hashed passwords, CSRF protection, login throttling and session timeout
- A **recycle bin** (soft delete with restore) and a full **audit log**
- The login page remembers the last user on the computer and shows their photo

### 🛠️ Maintenance
- **Scheduled automatic backups** (daily, weekly, monthly, every X hours or calendar dates) with a copy to a USB or external drive
- Full ZIP or SQL restore
- **Integrity checks**: missing files, orphan files, database optimisation
- **Excel / CSV / JSON import** of staff, with a downloadable template
- **White-label ready**: change the name, logo and company details in one place

---

## 🖼️ Screenshots

| Login | Employee profile |
|---|---|
| <img src="screenshots/login.png" width="100%"> | <img src="screenshots/profile.png" width="100%"> |

| Staff list |
|---|
| <img src="screenshots/personnel.png" width="100%"> |

---

## 🚀 Installation (XAMPP – Windows)

1. Clone this repository into `C:\xampp\htdocs\`:
   ```bash
   cd C:\xampp\htdocs
   git clone https://github.com/Junior-DJOUAKEP/microfinance-hr.git
   ```
2. Start **Apache** and **MySQL** from the XAMPP control panel.
3. Open **http://localhost/microfinance-hr/** and the **installation wizard** appears.
4. Enter the database settings (default: `localhost`, `root`, empty password), then create the **Super admin** account. Tick **"données de démonstration"** to load 3 branches and 10 fictitious employees.
5. After installation, **delete or rename the `install/` folder**.

### Access from other computers on the network
Find the server's IP with `ipconfig` (e.g. `192.168.1.10`), allow Apache (port 80) in the Windows firewall, then open `http://192.168.1.10/microfinance-hr/` from any computer on the network.

### Recommended `php.ini` settings
```ini
upload_max_filesize = 25M
post_max_size = 30M
max_execution_time = 300
memory_limit = 256M
```

---

## 🎨 Customise for a client

| What | Where |
|---|---|
| App name & copyright | `config/app.php` (`APP_CLIENT`, `APP_NAME`) |
| Logo (screen + printouts) | `assets/img/logo.png` |
| Company details & staff ID prefix | *Maintenance → Paramètres* (Super admin) |
| Leave rules, holidays, retirement age | *Maintenance → Paramètres* |

---

## 🧱 Tech Stack

| Layer | Technology |
|---|---|
| Backend | PHP 8 (PDO, strict types) |
| Database | MySQL / MariaDB |
| Frontend | Bootstrap 5, Bootstrap Icons, vanilla JS |
| Charts | Chart.js |
| Excel import/export | SimpleXLSX, SimpleXLS, SimpleXLSXGen |

```
microfinance-hr/
├── config/      app.php (branding) + database.php (created by the installer, git-ignored)
├── includes/    shared functions, HR business logic, backups, templates
├── lib/         Excel readers/writers
├── assets/      CSS, JS, logo, bundled vendor libraries
├── storage/     archived documents (protected, served through PHP)
├── backups/     ZIP backups (protected)
├── install/     installation wizard (delete after install)
└── *.php        pages (dashboard, staff, leave, org chart, statistics...)
```

---

## 👨‍💻 Author

**Ing. Junior DJOUAKEP DIEKEP** · Computer Engineer & Web Developer, Douala, Cameroon

[![GitHub](https://img.shields.io/badge/GitHub-Junior--DJOUAKEP-181717?style=flat-square&logo=github)](https://github.com/Junior-DJOUAKEP)
[![LinkedIn](https://img.shields.io/badge/LinkedIn-Junior%20DJOUAKEP-0A66C2?style=flat-square&logo=linkedin)](https://www.linkedin.com/in/junior-djouakep-diekep-6233591b2)

💼 *Need an HR system for your company? Get in touch.*

---

© 2027 Junior DJOUAKEP DIEKEP. All rights reserved. This code is published as a portfolio demonstration.
