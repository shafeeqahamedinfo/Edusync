# EduSync: Integrated Smart Academic Management, Secure Attendance and Interactive Classroom System

EduSync is a modern, enterprise-grade, **single responsive educational management web application** built using **PHP 8+**, **MySQL 8+**, **Bootstrap 5**, **Chart.js**, and HTML5 web APIs. It delivers an integrated ecosystem covering **Academic Hierarchy**, **Dynamic QR Attendance with Browser GPS Geofencing**, **Interactive Classroom Presentation Synchronization**, **Live Q&A & Instant Polling**, **Assignments & Coursework Grading**, **Study Materials Repository**, **Continuous Internal Evaluation (CIE) Marks Calculation**, and **Deterministic Academic Analytics**.

---

## 1. Architectural Highlights

* **Single Responsive Web Application:** Strictly a website-only application that seamlessly adapts across **Desktop (1920x1080 / 1366x768)**, **Laptops**, **Tablets (768x1024)**, and **Mobile Browsers (iOS Safari & Android Chrome)**.
* **Role-Based Access Control (RBAC):** Unified authentication directing users to dedicated, role-tailored dashboards (`Admin`, `Faculty`, `Student`) from a centralized database.
* **Cryptographic Dynamic QR Attendance:** Rotating session tokens with configurable expiration (30s, 60s, 120s) preventing replay attacks and screen recording sharing.
* **Spherical Haversine GPS Geofencing:** Client coordinates obtained via `navigator.geolocation` verified server-side against classroom GPS latitude/longitude and permitted radius meters.
* **Real-Time Presentation Theatre:** Bi-directional slide synchronization between faculty presenter and student audience with sub-second polling fallbacks, pause state, and auto-end transitions.
* **In-Class Interactive Engagement:** Live student questions with faculty answers, live multiple-choice polls with instant Chart.js percentage tallying, and post-lecture 5-star feedback ratings.
* **Continuous Internal Evaluation (CIE):** Automated calculation of internal test components, model exams, attendance marks, and assignments into official institutional grades.
* **Deterministic Academic Performance Analytics:** Empirical weighted formula (`15% Attendance + 55% Internal Marks + 30% Assignments`) categorizing students into transparent performance tiers (*Excellent*, *Good*, *Average*, *Needs Improvement*).

---

## 2. Default Demo Credentials

The database installer seeds ready-to-test accounts protected by **Bcrypt** password hashing:

| Role | Username / Identifier | Password | Access Level & Description |
| :--- | :--- | :--- | :--- |
| **Admin** | `admin` | `admin123` | Institutional Superintendent: Full control over departments, sections, subjects, faculty, students, classrooms, timetables, and audit logs. |
| **Faculty** | `faculty` *(or `EMP101`)* | `faculty123` | Dr. Alan Turing: Start dynamic QR attendance, broadcast live slides, create polls, grade assignments, upload materials, enter marks. |
| **Faculty (2)** | `ada` *(or `EMP102`)* | `faculty123` | Prof. Ada Lovelace: Associate Professor in Computer Science. |
| **Student** | `student` *(or `REG2026001`)* | `student123` | Alex Johnson: Scan dynamic QR with GPS, view synchronized slides, ask questions, vote in polls, submit assignments, view marks. |
| **Student (2)** | `REG2026002` | `student123` | Sophia Martinez: Enrolled student in CSE-A. |
| **Student (3)** | `REG2026003` | `student123` | Liam Chen: Enrolled student in CSE-A. |

> **Tip:** The login page (`/edu/login.php`) includes **1-Click Quick Demo Chips** to prefill and authenticate as Admin, Faculty, or Student with a single click.

---

## 3. Technology Stack

* **Frontend:**
  * HTML5 Semantic Architecture (Accessible, Mobile-First)
  * CSS3 with custom CSS tokens, glassmorphism, responsive sidebar, and touch-friendly controls (`assets/css/style.css`, `dashboard.css`, `responsive.css`)
  * JavaScript ES6+ (Modular controllers, no heavy frameworks required)
  * **Bootstrap 5.3.3** (Responsive grid, modal dialogs, nav tabs, tooltips)
  * **Bootstrap Icons 1.11.3**
  * **Chart.js 4.4.1** (Attendance charts, academic analytics, live poll distribution, radar competency charts)
  * **QRCode.js** (Dynamic QR code generation on the client)
  * **HTML5-QRCode 2.3.8** (In-browser camera QR code scanning)
* **Backend:**
  * **PHP 8.2+** with PDO (PHP Data Objects)
  * RESTful JSON API endpoints
  * Secure session management with role-based route guard middleware
  * `password_hash()` with `PASSWORD_BCRYPT`
  * Upload validation and file sanitization
* **Database:**
  * **MySQL 8.0+ / MariaDB 10.4+** (`edusync_db`)
  * UTF-8 Unicode (`utf8mb4_unicode_ci`)
  * 31 relational tables with foreign key cascades, unique constraints, and B-Tree indexes.

---

## 4. Directory & File Structure

```text
c:/xampp/htdocs/edu/
│
├── index.php                      # Public Landing Page & Feature Showcase
├── login.php                      # Unified Multi-Role Login with 1-Click Demo Chips
├── register.php                   # Student Self-Registration Portal
├── logout.php                     # Session Termination & Redirection
│
├── admin/                         # Administrator Portal (15 Pages)
│   ├── dashboard.php              # Institutional KPIs & Overview Analytics
│   ├── departments.php            # Department Management (CRUD)
│   ├── sections.php               # Section Allocation & Term Mapping
│   ├── subjects.php               # Course Catalog & Credit Schemes
│   ├── classrooms.php             # Physical Classrooms with GPS Coordinates & Allowed Radius
│   ├── timetable.php              # Weekly Master Scheduling Engine
│   ├── faculty.php                # Faculty Directory & Subject Allocations
│   ├── students.php               # Student Directory & Section Enrollment
│   ├── attendance.php             # Campus Attendance Monitor & Audit Trail
│   ├── presentations.php          # Presentation Library & Session History
│   ├── assignments.php            # Institutional Coursework Oversight
│   ├── materials.php              # Repository of Study Materials
│   ├── marks.php                  # Continuous Internal Evaluation Oversight
│   ├── reports.php                # Exportable Attendance & Academic Performance Reports
│   └── settings.php               # Institutional Configurations & Geofence Defaults
│
├── faculty/                       # Faculty Console (11 Pages)
│   ├── dashboard.php              # Today's Classes, Classrooms, and Quick Actions
│   ├── start-attendance.php       # Dynamic Rotating QR Generator with Timer
│   ├── attendance.php             # Attendance Records, Percentages, and Manual Overrides
│   ├── presentation.php           # Presentation Deck Upload & Slide Management
│   ├── start-classroom.php        # Live Presentation Broadcast Console (6-Digit Code + Controls)
│   ├── questions.php              # Classroom Q&A Moderation Console
│   ├── polls.php                  # Interactive Poll Creator & Real-Time Results
│   ├── assignments.php            # Assignment Builder & Submission Grading Portal
│   ├── materials.php              # Study Material Upload Catalog
│   ├── marks.php                  # CIE Mark Entry Sheet with Auto-Totaling
│   └── reports.php                # Subject & Section Performance Analytics
│
├── student/                       # Student Academic Portal (12 Pages)
│   ├── dashboard.php              # Profile Summary, Today's Timetable, Live Classroom Alert
│   ├── profile.php                # Academic Info, Contact Update & Password Change
│   ├── timetable.php              # Weekly Class Schedule Matrix & Day Filters
│   ├── scan-attendance.php        # Camera QR Scanner with Browser GPS Verification
│   ├── attendance.php             # Subject-Wise Attendance Breakdown & 75% Eligibility Status
│   ├── join-classroom.php         # 6-Digit Classroom Code Entry & 1-Click Live Join
│   ├── classroom.php              # Synchronized Presentation Theatre, Live Q&A, Poll Voting
│   ├── feedback.php               # Post-Lecture 5-Star Rating & Lecture Feedback
│   ├── assignments.php            # Coursework Deadlines, Problem Set Download & Solution Upload
│   ├── materials.php              # Searchable Handout Repository with Unit Filtering
│   ├── marks.php                  # Semester CIE Internal Scorecard & Grade Legend
│   └── performance.php            # Competency Radar Chart & Deterministic Classification Tier
│
├── api/                           # RESTful JSON API Endpoints (25+ Modules)
│   ├── auth/                      # login.php, logout.php
│   ├── attendance/                # create-session.php, mark.php, refresh-token.php, end-session.php
│   ├── presentation/              # upload.php, start-session.php, join-session.php, change-slide.php, get-state.php
│   ├── questions/                 # create.php, list.php, answer.php, delete.php
│   ├── polls/                     # create.php, vote.php, results.php, end.php
│   ├── assignments/               # create.php, submit.php, grade.php, list.php, submissions.php
│   ├── materials/                 # upload.php, list.php, delete.php
│   ├── marks/                     # save.php, get.php, student.php
│   ├── students/                  # create.php, update.php, delete.php, list.php
│   ├── faculty/                   # create.php, update.php, delete.php, list.php
│   ├── departments/               # create.php, update.php, delete.php
│   ├── sections/                  # create.php, update.php, delete.php
│   ├── subjects/                  # create.php, update.php, delete.php
│   ├── classrooms/                # create.php, update.php, delete.php
│   ├── timetable/                 # create.php, delete.php
│   ├── feedback/                  # submit.php, list.php
│   ├── reports/                   # analytics.php, export-attendance.php
│   └── settings/                  # save.php
│
├── config/
│   └── database.php               # PDO Database Singleton & Uniform jsonResponse Helper
│
├── middleware/
│   ├── auth.php                   # Secure Session Verification & Helpers
│   └── role.php                   # Strict Role-Based Route Guards (`Admin`, `Faculty`, `Student`)
│
├── services/
│   ├── QRService.php              # Token Generation, Payload Encoding & Cryptographic Check
│   ├── GeoFenceService.php        # Spherical Haversine Distance Formula (Meters)
│   ├── AttendanceService.php      # Dynamic QR Session Lifecycle & Multi-Step Anti-Replay
│   └── PresentationService.php    # Session State, 6-Digit Codes, Slide Tracking & Participant Heartbeats
│
├── includes/
│   ├── header.php                 # HTML Head, Bootstrap & CSS Tokens
│   ├── navbar.php                 # App Header, Notifications Dropdown & Profile Actions
│   ├── sidebar.php                # Responsive Role-Based Navigation
│   └── footer.php                 # Modal Containers, Scripts & Layout Closer
│
├── database/
│   ├── schema.sql                 # Complete 31-Table Relational Schema
│   ├── seed.sql                   # Initial Master Data Seed
│   └── setup.php                  # Web / CLI One-Click Database Installer & Password Seeder
│
└── uploads/
    ├── presentations/             # Uploaded Lecture Presentation Files (PPT, PPTX, PDF)
    ├── assignments/               # Instructor Handouts & Problem Sets
    ├── materials/                 # Student Handouts, Notes & Reference Guides
    └── submissions/               # Student Assignment Solution Uploads
```

---

## 5. Detailed Core Workflows

### 5.1 Dynamic QR Attendance with GPS Geofencing

```text
[ Faculty Console ]                               [ Student Smartphone / Browser ]
        │                                                         │
1. Select Subject & Room                                          │
2. Choose QR Timer (30s / 60s / 120s)                             │
3. Click "Start Attendance Session"                               │
        │                                                         │
   [ QR Generated ]                                               │
   Payload: Session ID + Rotating Secure Token                     │
   Displays on Projector / Screen                                 │
        │                                                         │
        └────────────────────── Scans QR ─────────────────────────┤
                                                                  │
                                                       4. Requests GPS Location
                                                          (navigator.geolocation)
                                                                  │
                                                       5. Submits Payload + GPS
                                                          to /api/attendance/mark.php
                                                                  │
                                                          [ Server Validation ]
                                                          ├─ Session active?
                                                          ├─ Token expired?
                                                          ├─ Student enrolled?
                                                          ├─ Haversine Distance <= Room Radius?
                                                          └─ Duplicate check (already marked?)
                                                                  │
                                                          [ Saved to MySQL ]
                                                          Status: "Present"
                                                          Audit logged with meter precision
```

### 5.2 Real-Time Classroom Presentation & Slide Synchronization

```text
[ Faculty Presenter ]                             [ Student Viewers (Connected via 6-digit Code) ]
        │                                                         │
1. Select Deck (e.g., Web Architecture)                          │
2. Click "Start Live Classroom"                                   │
   6-Digit Code Generated (e.g. 583214)                           │
   QR Code for Direct Join                                        │
        │                                                         │
        └─────────────────── Joins with Code ─────────────────────┤
                                                                  │
                                                       Live slide viewer renders
                                                       Polls state every 1.5s
                                                                  │
3. Faculty changes slide:                                         │
   Slide 1 ──> Slide 2                                            │
        │                                                         │
        └──────────────── Real-time sync update ─────────────────>│
                                                       Student viewer flips to Slide 2
                                                       without page reload
                                                                  │
                                                       4. Student clicks "Ask Question"
                                                          Submits query to Faculty console
                                                                  │
5. Faculty views & replies                                        │
   Student receives instructor response in live Q&A feed          │
                                                                  │
6. Faculty creates & launches Poll                                │
        │                                                         │
        └───────────────── Instant Poll Modal ───────────────────>│
                                                       Student votes on choice
                                                       Modal closes; results tally
                                                                  │
7. Faculty clicks "End Presentation"                              │
        │                                                         │
        └──────────────── State: "ended" ────────────────────────>│
                                                       Student prompt: "Classroom Ended"
                                                       Redirects to 5-Star Feedback Form
```

---

## 6. Mathematical & Security Implementations

### 6.1 Spherical Haversine Geofencing Formula

To calculate the exact physical distance between the student's browser and the classroom center:

$$\Delta\text{lat} = \text{lat}_2 - \text{lat}_1$$
$$\Delta\text{lon} = \text{lon}_2 - \text{lon}_1$$
$$a = \sin^2\left(\frac{\Delta\text{lat}}{2}\right) + \cos(\text{lat}_1) \cdot \cos(\text{lat}_2) \cdot \sin^2\left(\frac{\Delta\text{lon}}{2}\right)$$
$$c = 2 \cdot \text{atan2}\left(\sqrt{a}, \sqrt{1 - a}\right)$$
$$d = R \cdot c \quad (R = 6,371,000 \text{ meters})$$

If $d \le \text{Classroom Radius}$, attendance is accepted; otherwise, it is rejected with distance discrepancy feedback.

### 6.2 Deterministic Academic Performance Metric

$$\text{Composite Score} = (0.15 \times \text{Attendance \%}) + (0.55 \times \text{Internal Marks \%}) + (0.30 \times \text{Assignments \%})$$

* **Excellent:** $\ge 85\%$
* **Good:** $70\% \text{ to } 84.9\%$
* **Average:** $50\% \text{ to } 69.9\%$
* **Needs Improvement:** $< 50\%$

---

## 7. Installation & Deployment Guide

### Prerequisites

* **XAMPP / WampServer / LAMP Stack** with:
  * **Apache 2.4+**
  * **PHP 8.0 or newer** (with `pdo_mysql`, `mbstring`, `fileinfo` enabled)
  * **MySQL 8.0+ or MariaDB 10.4+**

### Step-by-Step Setup

1. **Place Code in Web Directory:**
   Copy the `edu` folder into your Apache document root:
   ```text
   C:\xampp\htdocs\edu\
   ```

2. **Verify Database Configuration:**
   Inspect [config/database.php](file:///c:/xampp/htdocs/edu/config/database.php):
   ```php
   define('DB_HOST', '127.0.0.1');
   define('DB_PORT', '3306');
   define('DB_NAME', 'edusync_db');
   define('DB_USER', 'root');
   define('DB_PASS', '');
   ```

3. **Initialize Database & Seed Data:**
   Open your browser and navigate to the automated setup installer:
   ```text
   http://localhost/edu/database/setup.php
   ```
   Or run directly via command line:
   ```bash
   php C:\xampp\htdocs\edu\database\setup.php
   ```
   *This automatically creates all 31 tables, foreign key constraints, default departments, classrooms with GPS coordinates, subjects, timetables, and demo users.*

4. **Verify Upload Directories:**
   Confirm that write permissions are present on:
   * `uploads/presentations/`
   * `uploads/assignments/`
   * `uploads/materials/`
   * `uploads/submissions/`

5. **Launch Application:**
   Open:
   ```text
   http://localhost/edu/
   ```
   Sign in with any of the demo accounts provided in Section 2.

---

## 8. Verification & Testing Checklist

| Step | Action | Expected Result |
| :---: | :--- | :--- |
| **1** | Open `http://localhost/edu/login.php` and click **"Student"** demo chip. | Automatically signs in as Alex Johnson (`REG2026001`) and redirects to `/edu/student/dashboard.php`. |
| **2** | Navigate to `/edu/student/scan-attendance.php`. | Camera scanner initializes with video viewfinder. Displays GPS requirement notice. |
| **3** | Sign in as Faculty (`faculty` / `faculty123`) in another browser/incognito window. | Accesses `/edu/faculty/dashboard.php`. |
| **4** | Faculty opens `/edu/faculty/start-attendance.php`, selects CS501 and clicks "Start Dynamic QR Attendance". | Rotating QR code generates with live 60-second countdown timer. |
| **5** | Student scans QR or pastes payload. | Real-time GPS verification runs. Attendance recorded as **"Present"** with distance in meters. Re-submitting triggers **"Already marked"** protection. |
| **6** | Faculty opens `/edu/faculty/start-classroom.php` and starts live classroom. | 6-digit classroom code (e.g. `424704`) and QR join code are created. |
| **7** | Student joins live classroom via `/edu/student/join-classroom.php`. | Live presentation theatre opens. Current slide synchronizes automatically. |
| **8** | Faculty changes slide on presenter screen. | Student screen flips to the new slide within 1.5 seconds without page reload. |
| **9** | Student clicks "Ask Question" and submits inquiry. | Question appears instantly in Faculty console. Faculty can post answer back to student. |
| **10** | Faculty creates a multiple-choice poll. | Active poll modal pops up on student screen immediately. Student votes, and Chart.js bar chart tallies percentage in real-time. |
| **11** | Faculty clicks "End Presentation". | Student theatre displays session conclusion notice and redirects to 5-Star feedback rating. |
| **12** | Student visits `/edu/student/performance.php`. | Radar Chart & CIE Breakdown render with composite score ($90.3\%$) and **"Excellent"** tier classification. |
| **13** | Admin logs in (`admin` / `admin123`) and opens `/edu/admin/dashboard.php`. | Complete institutional KPIs, Chart.js attendance charts, department breakdown, and recent audit logs are displayed. |

---

## 9. Security Best Practices Implemented

* **Password Protection:** Cryptographic `password_hash()` utilizing the Bcrypt algorithm with secure salt. Plain-text passwords are never stored.
* **SQL Injection Immunity:** All database queries utilize PDO prepared statements with strict parameter binding.
* **XSS Prevention:** All user-supplied output rendered via `htmlspecialchars($string, ENT_QUOTES, 'UTF-8')`.
* **Session Security:** Strict role-based route guard middleware preventing unauthorized access between Student, Faculty, and Admin endpoints.
* **File Upload Hardening:** Strict MIME type and extension validation preventing malicious executable uploads.
* **Audit Trail Logging:** Security events, attendance registrations, and grading actions recorded in `audit_logs` table with IP and timestamp telemetry.
