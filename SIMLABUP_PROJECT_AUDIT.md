# SIMLABUP — Complete Project Audit & UI/UX Technical Documentation

> **Status:** Read-only audit completed. **No source code, CSS, routes, dependencies, or database records were modified during this audit.**
> **Browser Testing Note:** Live browser automation / screenshot capture was **not available** in this environment. All desktop, tablet, and mobile responsive findings below are strictly derived from static code inspection of the PHP templates, `assets/css/app.css`, and `assets/js/app.js`. No screenshots were fabricated.
> **Security Note:** No secrets, passwords, API tokens, OAuth client secrets, or `.env` values are included in this document.

---

## 1. Executive Summary

**SIMLAB UP** (*Sistem Informasi Manajemen Laboratorium Universitas Pancasila*) is a **server-rendered PHP 8.2+ monolithic web application** with zero build step and zero Composer/npm dependencies. It serves four academic roles (**Admin Lab**, **Dosen Pengampu**, **Asprak / Aslab**, and **Praktikan**) using a shared layout shell (`includes/layout.php`), a centralized CSS design system (`assets/css/app.css`), and vanilla JavaScript modules (`assets/js/app.js`).

Key verified characteristics:
- **Database:** SQLite via PDO by default (with automatic non-destructive migrations in `config/database.php`), plus an equivalent MySQL/MariaDB schema (`database/schema_mysql.sql`) and migration script (`database/migrate_singkatan_repo.sql`).
- **Styling:** Custom hand-authored CSS design system (`assets/css/app.css`, ~3,274 lines) using CSS custom properties (`:root`), **not** Tailwind CSS or Bootstrap.
- **External Frontend Libraries:** Google Fonts (`Inter`, `JetBrains Mono`) and **Chart.js `4.4.3`** loaded via jsDelivr CDN on `asprak/grading.php` and `asprak/github_monitor.php`. All UI icons are inline SVGs rendered via `render_svg_icon()` in `includes/layout.php`.
- **Integrations:** GitHub OAuth 2.0, Google OAuth 2.0 (Gmail matching), GitHub REST API (auto-provisioning private org repos, collaborator invites, commit sync, auto-fork, repo archiving, code similarity check), GitHub Webhook (`api/github_webhook.php`), and optional Discord/Telegram webhook notifications (`includes/notifier.php`).
- **i18n:** Lightweight session/cookie translation system (`lang/id.php` default, `lang/en.php`).

---

## 2. Technology Stack

| Layer | Technology / Library | Actual Version / Detail | Source |
|---|---|---|---|
| **Backend Runtime** | PHP | **8.2.4** (CLI verified; ZTS Visual C++ 2019 x64) | `php -v` |
| **PHP Extensions** | `pdo_sqlite`, `pdo_mysql`, `mysqli`, `curl`, `gd`, `mbstring`, `intl`, `fileinfo`, `json`, `openssl`, `zip`, `exif` | Active in PHP 8.2.4 | `php -m` |
| **Frontend Framework** | None (Server-Rendered PHP Templates) | Vanilla PHP + HTML5 | All `*.php` pages |
| **CSS Framework** | Custom CSS Design System (CSS Variables) | No Tailwind / No Bootstrap (`assets/css/app.css`) | `assets/css/app.css` |
| **JavaScript** | Vanilla ES6/ES5 IIFE modules | No bundler, no React/Vue/jQuery | `assets/js/app.js` |
| **Charts** | Chart.js (CDN) | **4.4.3** (`chart.umd.min.js`) | `asprak/grading.php`, `asprak/github_monitor.php` |
| **Fonts** | Google Fonts CDN | `Inter` (400–800), `JetBrains Mono` (500–600) | `assets/css/app.css` |
| **Icons** | Inline SVG sprite function | `render_svg_icon(string $name)` (no Lucide/FA package) | `includes/layout.php` |
| **Database** | SQLite (default) / MySQL-MariaDB ready | PDO (`config/database.php`, `database/schema_mysql.sql`) | `config/database.php` |
| **Authentication** | PHP Sessions + `password_verify()` + CSRF tokens + OAuth 2.0 | Custom session handler stored in `database/sessions` | `includes/auth.php`, `auth_*.php` |
| **API Architecture** | Form POST + JSON AJAX endpoints + Webhook POST | No REST framework | `api/*.php`, `asprak/github_monitor.php` |
| **Build Tools / Pkg Mgr** | None | No `composer.json`, `package.json`, Vite, or Webpack | Verified in directory tree |

---

## 3. Project Architecture

SIMLAB UP follows a **flat page-controller architecture** organized by role directory:
1. Every authenticated page starts with `require_once __DIR__ . '/../includes/layout.php';` (or `includes/layout.php` at root).
2. `includes/layout.php` pulls in `includes/auth.php` (which loads `config/env.php`, sets `Asia/Jakarta` timezone, configures session storage, DB connection, CSRF, flash messages, upload helpers, and RBAC guards) and `includes/github.php`.
3. Each page executes its own `POST` actions (protected by `verify_csrf()`), runs prepared PDO queries, calls `render_header($title, $user, $activeHref, $subtitle)`, outputs HTML, and finishes with `render_footer()`.
4. `render_footer()` injects the mobile bottom nav bar, global modals (`#sigModal`, `#simlabConfirmModal`, `#filePreviewModal`), `window.SIMLAB_I18N` translations, and loads `assets/js/app.js`.

---

## 4. Important File Structure

```text
project-web-asprak/
├── .env / .env.example          # Environment configuration (values excluded)
├── index.php                    # Root redirect to login or role dashboard
├── login.php                    # Split-screen login + OAuth + 4 demo quick-login cards
├── logout.php                   # Session destroy & redirect
├── profile.php                  # User profile (read-only for non-admin), password & GitHub sync
├── portfolio.php                # Asprak teaching portfolio (all-semester / active, printable PDF)
├── download.php                 # Legacy authorized file download endpoint
├── lang_switch.php              # ID / EN language toggle handler
├── semester_switch.php          # Global semester switcher handler
├── auth_github.php              # GitHub OAuth initiator
├── auth_github_callback.php     # GitHub OAuth callback (match-only, no auto-register)
├── auth_google_login.php        # Google OAuth initiator
├── auth_google_callback.php     # Google OAuth callback (verified email match)
│
├── admin/
│   ├── dashboard.php            # Admin lab overview & KPIs
│   ├── semesters.php            # Create/edit/activate academic semesters
│   ├── users.php                # User CRUD, edit, reset password, CSV import, GitHub Top Languages
│   ├── courses.php              # Courses (with singkatan_repo), class creation, multi-asprak plotting
│   ├── attendance_recap.php     # Cross-class P1–P14 attendance matrix + edit + CSV export
│   └── enrollments.php          # Enroll students (single, multi-select, CSV), filter & export CSV
│
├── dosen/
│   ├── dashboard.php            # Lecturer overview
│   ├── modules.php              # Read-only monitoring of sessions, modules, and assignments
│   └── validation.php           # Grade weights, final grade approval/revision, BAP verification
│
├── asprak/
│   ├── dashboard.php            # Lab Assistant overview (Ringkasan Tugas)
│   ├── classroom.php            # Full CRUD for sessions, modules, and Classroom assignments
│   ├── sessions.php             # Open session (Asprak GPS + signature), token, validate student attendance
│   ├── attendance_recap.php     # Attendance matrix (P1–P14), edit with audit log, CSV export
│   ├── grading.php              # Grade Classroom tasks & module reports + Doughnut Chart (Chart.js)
│   └── github_monitor.php       # GitHub org monitor, sync/batch_sync, archive, CSV export, latency Bar Chart, similarity check & heatmap
│
├── praktikan/
│   ├── dashboard.php            # Student overview + 4-step guide + open session banner
│   ├── attendance.php           # 4-step attendance form (Token, Selfie, GPS, Signature) / Izin-Sakit
│   ├── submissions.php          # Assignment list cards + lab modules & starter repos
│   ├── assignment_detail.php    # Google Classroom-style detail + Auto-Create Private Org Repo + submit/resubmit/unsubmit
│   ├── detail_tugas.php         # Redirect alias -> assignment_detail.php
│   └── grades.php               # Transparent breakdown of scores & Dosen validation status
│
├── api/
│   ├── github_webhook.php       # GitHub push webhook (HMAC SHA-256, updates commit & logs to sync_logs)
│   └── preview_file.php         # Authorized inline/download file preview endpoint (anti-path-traversal)
│
├── config/
│   ├── env.php                  # Pure-PHP .env loader + APP_TIMEZONE (Asia/Jakarta)
│   ├── database.php             # PDO factory (SQLite default / MySQL ready) + auto-migrations
│   ├── github_api.php           # GitHub REST API client, repo naming, org repo creation, fork, archive, similarity
│   ├── github_oauth.php         # GitHub OAuth config (dynamic HTTP_HOST redirect URI)
│   └── google_oauth.php         # Google OAuth config (dynamic HTTP_HOST redirect URI)
│
├── includes/
│   ├── auth.php                 # Session, RBAC, CSRF, flash, semester/asprak helpers, file/selfie/signature uploads
│   ├── layout.php               # render_header(), render_footer(), sidebar, topbar, bottom nav, global modals, SVG icons
│   ├── github.php               # validate_github_repo(), profile sync, language chips, avatar renderer
│   ├── grading.php              # Weighted final grade calculation
│   ├── attendance_recap_view.php# Shared P1–P14 recap matrix renderer (Admin & Asprak)
│   ├── i18n.php                 # Translation helpers t(), l(), language switcher
│   └── notifier.php             # Optional Discord / Telegram webhook notifier (short timeout)
│
├── lang/
│   ├── id.php                   # Indonesian translation array (default)
│   └── en.php                   # English translation array
│
├── database/
│   ├── schema_mysql.sql         # Full MySQL/MariaDB schema
│   └── migrate_singkatan_repo.sql # ALTER TABLE + backfill for courses.singkatan_repo
│
└── assets/
    ├── css/app.css              # Complete design system & responsive rules (~3,274 lines)
    ├── js/app.js                # Selfie, Signature, GPS, Readiness, Drawer, Confirm & Preview Modals (~701 lines)
    └── img/                     # simlab-logo.png, simlab-logo-light.png, simlab-icon.png, campus-up.jpg
```

---

## 5. Complete Page Inventory

### A. Public & Shared Pages

| Page | Route | Roles | Purpose & Main Sections | Key Actions / Forms |
|---|---|---|---|---|
| Login | `login.php` | Public | Split-screen login: left campus photo + navy overlay + SIMLAB UP logo + 4 feature tiles; right login card | Email/NIM + password form, show/hide password, GitHub OAuth button, Google OAuth button, **4 Demo Quick-Login Cards**, ID/EN toggle |
| Profil & GitHub | `profile.php` | All | Account details (read-only for Praktikan/Asprak/Dosen), password change, GitHub account linking & Top Languages | Connect/resync/disconnect GitHub, change own password |
| Portofolio Asprak | `portfolio.php` | Asprak, Admin, Dosen | Teaching portfolio combining GitHub stats & cross-semester DB accumulation | Filter (`Semua Semester` / `Semester Aktif`), Asprak selector (Admin/Dosen), Copy CV Summary, Print PDF (`@media print`) |

### B. Asprak / Aslab Pages (Primary Redesign Focus)

| Page | Route | Main UI Sections & Interactive Elements | Data & Known Notes |
|---|---|---|---|
| **Ringkasan Tugas** | `asprak/dashboard.php` | Hero welcome banner, KPI stat cards, open sessions / pending validation summaries, quick actions | Scoped by Global Semester Switcher & multi-asprak pivot `class_asprak` |
| **Kelola Tugas & Modul** | `asprak/classroom.php` | Class selector, tabs (`assignments`, `modules`, `sessions`), CRUD forms with file upload, link, deadline, lock toggle (`data-confirm-check`) | Exclusive write access for Asprak; uses global confirm modal on delete/lock |
| **Presensi, TTD & Validasi** | `asprak/sessions.php` | Class selector, Open Session form (date, module, **GPS widget**, **Signature canvas**, BAP summary), session list table, attendance validation table (selfie/signature/proof modal preview, approve/reject/manual input) | Uses `data-geo-widget`, `data-signature-pad`, `openSigModal()`, `openFilePreview()` |
| **Rekap & Edit Absensi** | `asprak/attendance_recap.php` | Shared view (`includes/attendance_recap_view.php`): P1–P14 matrix per class, inline edit with audit logging (`attendance_logs`), optional proof upload, CSV export | Scrollable horizontally on mobile |
| **Koreksi & Penilaian** | `asprak/grading.php` | Class/Assignment/Module filter bar, **Chart.js Doughnut Chart** (*Distribusi Status Pengumpulan & Penilaian*, 4 buckets with count + %), Classroom grading table, module report grading table (pretest/practice/report/feedback), final exam (*responsi*) & submit-to-Dosen table | Inline grading forms inside wide tables require horizontal scroll on mobile |
| **Monitor GitHub** | `asprak/github_monitor.php` | Action bar (Compare 2 Repos, Class Heatmap Matrix, Open Org), 4 sync stat tiles, **Chart.js Bar Chart** (avg latency from latest 200 `sync_logs`), **Student GitHub Submissions** scrollable sticky-header table (live search, visibility filter, semester filter, Batch Sync progress bar, Export CSV, Archive button), **All Org Repos** scrollable sticky-header table, **Recent `sync_logs`** table, 2 modals (2-repo comparison & class heatmap matrix) | Uses AJAX POST (`sync_single_ajax`, `check_similarity`, `check_similarity_matrix`) |

### C. Praktikan Pages

| Page | Route | Main UI Sections & Interactive Elements |
|---|---|---|
| **Beranda Praktikan** | `praktikan/dashboard.php` | Hero banner, 4-step onboarding guide (dismissible via `localStorage`), open attendance alert banner, 4 KPI cards |
| **Absen (Selfie, TTD & GPS)** | `praktikan/attendance.php` | 4-step Hadir flow (Token chips/input, WebRTC Selfie camera + file fallback, GPS detector + manual room label, Signature canvas) + Izin/Sakit mode (reason + optional JPG/PNG/PDF proof ≤2MB), live readiness checklist (`0/4`→`4/4`), history table with modal previews |
| **Tugas & Modul Kelas** | `praktikan/submissions.php` | Class & status filter pills, stacked **Assignment list cards** (`.classroom-item-card` — now stacks vertically on mobile `<= 768px`), Lab Modules & Starter Repo table (`git clone` copy + file preview modal) |
| **Detail Tugas** | `praktikan/assignment_detail.php` (alias: `detail_tugas.php`) | 2-column Google Classroom layout: Left (instructions, deadline badge, assistant attachments with preview/copy); Right ("Tugas Anda" card with **Auto-Create Private Org Repo** button / repo link + collaborator badge + `git clone` copy, submission history, mode tabs `GitHub / File / Keduanya`, unsubmit/resubmit) |
| **Transparansi Nilai** | `praktikan/grades.php` | Component scores, weights, final grade chip, Dosen validation badge & note |

### D. Dosen & Admin Pages

- **Dosen:** `dosen/dashboard.php` (class overview), `dosen/modules.php` (strictly read-only monitoring of sessions, modules, and assignments), `dosen/validation.php` (edit weights, approve/request revision on final grades, verify BAP).
- **Admin:** `admin/dashboard.php` (lab overview), `admin/semesters.php` (semester CRUD & activation), `admin/users.php` (user CRUD, edit, quick password reset, CSV import + template download, GitHub Top Languages refresh), `admin/courses.php` (course CRUD with `singkatan_repo` / label **Singkatan Matkul**, auto-suggest JS, live preview, class creation, multi-asprak plotting), `admin/attendance_recap.php` (shared P1–P14 matrix), `admin/enrollments.php` (single, multi-select with search, CSV import, class filter, filtered CSV export).

---

## 6. Current Design System (`assets/css/app.css`)

| Token / Property | Verified Value | Usage |
|---|---|---|
| `--bg` | `#f4f7fc` | Main page background |
| `--surface` | `#ffffff` | Cards, sidebar, desktop topbar |
| `--surface-subtle` | `#f8fafd` | Filter bars, nested panels |
| `--brand-navy` | `#0f2f6b` | Primary brand, headings, primary buttons |
| `--accent` | `#133a82` | Interactive links, accents |
| `--accent-soft` | `#ebf2ff` | Active menu highlight, pastel icon boxes |
| `--gold` | `#f5b82e` | Active left strip (`4px`), wave accents, warning highlights |
| `--gold-soft` / `--gold-border` | `#fff8e6` / `#fde68a` | Info/success alert banners |
| `--success` / `--success-bg` | `#065f46` / `#ecfdf5` | GPS detected state, graded/approved badges (`--geo-dot.ok`: `#10b981`) |
| `--danger` / `--danger-bg` | `#b91c1c` / `#fef2f2` | Destructive actions, late/locked badges |
| `--border` | `#dce3ef` | Hairline borders & dividers |
| `--ink-muted` | `#64748b` | Secondary descriptions |
| `--radius-sm` / `--radius-md` | `12px` / `16px` | Inputs & buttons (`12px`), Cards (`16px`), Pills (`999px`) |
| `--shadow-sm` | `0 4px 16px rgba(15, 47, 107, 0.06)` | Soft elevated cards |
| Sidebar Width | `268px` (desktop), `290px` / `max 85vw` (mobile drawer) | Fixed left sidebar |
| Desktop Topbar Height | `74px` (sidebar top) / sticky mobile topbar `min-height: 62px` | Top header |

**Visual Inconsistency Note:** Some inline styles (`style="..."`) remain inside individual PHP pages (notably `asprak/grading.php` Doughnut summary cards, `praktikan/assignment_detail.php` repo panel, `asprak/github_monitor.php` modal widths), and older button/alert classes mix `#08275b` / `#1266c5` / `#f5b51b` in SVG fills with the updated `:root` tokens `#0f2f6b` / `#133a82` / `#f5b82e`.

---

## 7. Desktop UI Analysis (`> 768px`)

- **Shell:** Fixed left white sidebar (`268px`) with crisp navy/gold bottom wave SVG, grouped navigation labels, active pill (`#ebf2ff` + `4px` gold left indicator), bottom profile card (`#f0f5ff` background with `Profil` and `Keluar` buttons).
- **Header:** Clean white bar with page title/subtitle left, Global Semester Switcher dropdown, `ID | EN` pill toggle, and role badge right.
- **Content Area:** Centered container (`max-width: 1340px`, `padding: 20px 28px 44px`).
- **Well-designed elements:** Hero welcome banners, 4-column KPI stat cards, split-screen login with seamless wave separator, scrollable sticky-header tables in `github_monitor.php`, custom confirm & preview modals.

---

## 8. Mobile UI Analysis (`<= 768px`)

- **Top Header:** Sticky navy gradient bar (`#061b40` → `#08275b` → `#1266c5`) with thin gold bottom wave SVG, hamburger button left, centered `simlab-logo-light.png`, `ID | EN` toggle right. Semester switcher dropdown and desktop title/subtitle are hidden on mobile to prevent crowding.
- **Sidebar Drawer:** Slides in from left (`transform: translateX(0)`) with `×` close button, profile card, full menu list, `Akun & Integrasi`, `Keluar`, and blurred dark backdrop (`#sidebarBackdrop`).
- **Bottom Navigation:** Fixed at bottom with `env(safe-area-inset-bottom)` support. Renders first **4 role nav items + `Profil` = 5 items total**. Active item uses navy gradient pill with white icon & text.
- **Content Padding:** `14px 14px 96px` (extra bottom clearance for fixed nav bar).
- **Form Inputs:** Font size forced to `16px` under `768px` to prevent iOS Safari auto-zoom.

---

## 9. Tablet UI Analysis (`769px` – `1120px`)

- At `<= 1120px`, `.stats-grid` drops from 4 columns to 2 columns, `.grid-2` / `.grid-3` collapse to 1 column, and the login page hides the left showcase panel and shows a compact `.auth-mobile-banner`.
- At `<= 960px`, `.classroom-detail-grid` collapses from `1.55fr 1fr` to 1 column.
- At `<= 900px`, `.sync-stats-grid` drops to 2 columns and `.charts-grid` collapses to 1 column.

---

## 10. Responsive Behavior Matrix (Static Code Assessment)

*(No live browser viewport testing was performed; classification is based on CSS media queries and HTML structure.)*

| Component | Status | Notes |
|---|---|---|
| Sidebar & Mobile Drawer | **A. Responsive** | Fixed on desktop (`>768px`), slide-in drawer + backdrop on mobile (`<=768px`) |
| Mobile Header & Bottom Nav | **A. Responsive** | Dedicated navy/gold mobile header & 5-item bottom nav (`<=768px`) |
| Praktikan Assignment Cards | **A. Responsive** | Stacks cleanly as vertical column on mobile (`.classroom-item-row`) |
| KPI Stats & Form Grids | **A. Responsive** | 4→2→1 cols (`stats-grid`), 2→1 cols (`form-row`, `grid-2`) |
| GitHub Monitor Tables | **A. Responsive** | Scrollable `max-height: 520px` with sticky headers + horizontal scroll |
| Wide Grading / Recap Tables | **B. Partially Responsive** | Wrapped in `.table-responsive` (horizontal scroll), but inline forms inside `<td>` (`min-width: 260px–340px`) require heavy sideways scrolling on `375px–430px` phones |
| Mobile Semester Switcher | **B. Partially Responsive** | Hidden in mobile topbar to save space; currently **not relocated** inside the mobile drawer |
| Login Page (`100dvh`) | **A. Responsive** | No-scroll split screen on desktop; scrollable single card on `<1120px` |

---

## 11. Functionality Inventory

- **Authentication:** Local email/NIM + password (`password_verify`), CSRF on all POSTs, GitHub OAuth (`auth_github.php` / `auth_github_callback.php`, match-only), Google OAuth (`auth_google_login.php` / `auth_google_callback.php`, verified email match-only), and **4 quick-login demo cards** on `login.php` (must be preserved during redesign).
- **Dashboard & Semester Scoping:** Role-specific KPI cards filtered by `$_SESSION['selected_semester_id']` (`int` or `'all'`).
- **Attendance (Praktikan & Asprak):** Session creation requires Asprak GPS + signature (`asprak/sessions.php`). Student `hadir` submission requires token + WebRTC selfie (or file upload fallback) + GPS (or room label) + digital signature (`praktikan/attendance.php`). `izin`/`sakit` requires reason + optional proof (JPG/PNG/PDF ≤2MB). Asprak validates (`approved`/`rejected`/`pending`) with audit logging to `attendance_logs`.
- **Classroom Assignments & Grading:** Asprak CRUD (`asprak/classroom.php`), Praktikan multi-option submit/resubmit/unsubmit (`praktikan/assignment_detail.php`), weighted score calculation (`includes/grading.php`), Dosen validation & lock (`dosen/validation.php`).
- **GitHub Integration:**
  - Auto-provision **private** repo in `GITHUB_ORG_NAME` (`simlab-informatika`) using `<ta>-<singkatan_matkul>-<modul>-<nim>-<NamaPascalCase>` and invite student with `push` permission (`createStudentAssignmentRepo()`).
  - Repo validation allows private repos **only** under `GITHUB_ORG_NAME` (verified using `GITHUB_ORG_TOKEN`); personal repos must be public.
  - Commit sync (`single_sync` & `batch_sync`), auto-fork, permanent archive (`PATCH archived: true`), CSV export (UTF-8 BOM), 2-repo similarity check, class heatmap similarity matrix (max 10 repos), and real-time push webhook (`api/github_webhook.php`) with optional Discord/Telegram notification.
- **Profile & Portfolio:** Non-admin profile fields are locked read-only; users can change their password and connect/sync GitHub. Portfolio aggregates cross-semester teaching stats with print-friendly CSS.

---

## 12. Backend and Database Overview

### Main Tables (`config/database.php` & `database/schema_mysql.sql`)

| Table | Key Columns | Relationships |
|---|---|---|
| `users` | `id`, `nim_nip` (UNIQUE), `name`, `email` (UNIQUE), `password_hash`, `role`, `department`, `is_active`, `github_*` | Referenced by classes, enrollments, submissions, attendances |
| `semesters` | `id`, `name`, `academic_year`, `term`, `is_active` | Parent of `courses` |
| `courses` | `id`, `code` (UNIQUE), `name`, `singkatan_repo` (UNIQUE nullable), `sks`, `semester_id` | FK → `semesters.id` |
| `classes` | `id`, `course_id`, `class_name`, `room`, `schedule_day`, `schedule_time`, `dosen_id`, `asprak_id`, `weight_*` | FK → `courses`, `users` |
| `class_asprak` | `id`, `class_id`, `asprak_id`, `is_lead` | Many-to-many pivot (`classes` ↔ `users`) |
| `enrollments` | `id`, `class_id`, `praktikan_id`, `responsi_score`, `final_score`, `final_grade`, `validation_status`, `validated_at` | FK → `classes`, `users` |
| `modules` | `id`, `class_id`, `meeting_no`, `title`, `description`, `file_path`, `original_filename`, `starter_repo_url`, `deadline` | FK → `classes`, `users` |
| `sessions` | `id`, `class_id`, `module_id`, `session_date`, `token`, `is_open`, `bap_summary`, `bap_status`, `asprak_signature_path`, `asprak_latitude/longitude` | FK → `classes`, `modules`, `users` |
| `attendances` | `id`, `session_id`, `praktikan_id`, `status`, `signature_path`, `selfie_path`, `proof_path`, `latitude/longitude`, `validation_status`, `edited_by` | FK → `sessions`, `users` |
| `attendance_logs` | `id`, `attendance_id`, `session_id`, `praktikan_id`, `old_status`, `new_status`, `changed_by`, `changed_at` | Audit trail |
| `submissions` | `id`, `module_id`, `praktikan_id`, `file_path`, `repo_*`, `pretest_score`, `practice_score`, `report_score`, `status` | Module-level reports |
| `assignments` | `id`, `class_id`, `session_id`, `module_id`, `title`, `description`, `attachment_*`, `deadline`, `allowed_submission_type`, `status`, `is_locked` | Classroom tasks |
| `assignment_submissions` | `id`, `assignment_id`, `praktikan_id`, `submission_type`, `file_path`, `repo_*`, `org_repo_full_name`, `org_repo_url`, `collaborator_status`, `is_archived`, `score`, `status` | Classroom turn-ins |
| `sync_logs` | `id`, `submission_id`, `triggered_by`, `action_type`, `http_status`, `duration_ms`, `status`, `message`, `created_at` | API/webhook latency metrics |

### Key API / Action Endpoints
- `api/github_webhook.php` — POST JSON webhook (`ping`, `push`), validates `X-Hub-Signature-256`.
- `api/preview_file.php` — GET `?type=...&id=...&download=0|1` with strict RBAC & path traversal protection.
- `asprak/github_monitor.php` — POST AJAX actions: `sync_single_ajax`, `check_similarity`, `check_similarity_matrix`; GET `?export=csv`.

---

## 13. Critical Interactive Components (Do Not Break IDs/Bindings)

| Component | Required HTML Attributes / IDs | JS Initializer (`assets/js/app.js`) |
|---|---|---|
| Selfie Camera | `[data-selfie-widget]`, `[data-selfie-video]`, `[data-selfie-preview]`, `[data-selfie-input]`, `[data-selfie-file]`, `[data-selfie-start]`, `[data-selfie-capture]`, `[data-selfie-retake]`, `[data-selfie-status]` | `initSelfieWidgets()` |
| Signature Pad | `[data-signature-pad]`, `canvas`, `input[type="hidden"]`, `[data-sig-clear]`, `.signature-placeholder`, `data-sig-required="1"` | `initSignaturePads()` |
| GPS Detector | `[data-geo-widget]`, `[data-geo-lat]`, `[data-geo-lng]`, `[data-geo-acc]`, `[data-geo-label]`, `[data-geo-status]`, `.geo-dot`, `[data-geo-map]`, `[data-geo-btn]` | `initGeolocationWidgets()` |
| Readiness Checklist | `[data-attendance-form]`, `#tokenInput`, `[data-ready="token\|selfie\|geo\|sig"]`, `[data-submit-label]` | `initAttendanceReadiness()` |
| Mobile Drawer | `#appSidebar`, `#sidebarBackdrop`, `toggleMobileSidebar()` | Global handler |
| Confirm Modal | `#simlabConfirmModal`, `#simlabConfirmTitle`, `#simlabConfirmMessage`, `#simlabConfirmOk`, `#simlabConfirmCancel`, `[data-confirm]`, `[data-confirm-check]` | `initConfirmModalSystem()` |
| File Preview Modal | `#filePreviewModal`, `#filePreviewTitle`, `#filePreviewBody`, `#filePreviewDownload`, `[data-preview-url]` | `initFilePreviewLinks()` |
| Copy Buttons | `[data-copy-text]`, `[data-copied-label]` | `initCopyButtons()` |
| Charts | `#gradingStatusDoughnutChart` (`asprak/grading.php`), `#latencyBarChart` (`asprak/github_monitor.php`) | Inline Chart.js scripts |
| Live Filters | `#subSearchInput`, `#subVisibilityFilter`, `#subSemesterFilter`, `#orgSearchInput`, `#orgVisibilityFilter` | Inline JS in `asprak/github_monitor.php` |
| Course Auto-Suggest | `#addCourseName`, `#addCourseSingkatan`, `#addCourseRepoPreview`, `#editCourseName`, `#editCourseSingkatan`, `#editCourseRepoPreview` | Inline JS in `admin/courses.php` |

---

## 14. Existing UI/UX Problems

- **A. Visual:** Minor legacy color drift (`#08275b`/`#1266c5`/`#f5b51b` hardcoded in a few SVG paths and inline styles vs. `:root` tokens `#0f2f6b`/`#133a82`/`#f5b82e`). Inline `style="..."` blocks appear on several PHP views instead of utility classes.
- **B. Responsive:** Global Semester Switcher is hidden on mobile (`<= 768px`) without an equivalent selector inside the mobile drawer. Wide inline grading forms inside `asprak/grading.php` tables require horizontal scrolling on phones.
- **C. Usability:** Some secondary pages still have dense tables (e.g., `admin/users.php`, `asprak/attendance_recap.php`) where card-based mobile views would improve touch usability.
- **D. Technical Risks:** Single monolithic stylesheet (`assets/css/app.css` at ~3,274 lines) has duplicate media query blocks at different line ranges, making cascade overrides error-prone during redesign. Keep `app.css` edits organized at the token/component level or consolidate media queries carefully.

---

## 15. Recommended Redesign Strategy

1. **Preserve HTML contracts:** Keep all `id`, `name`, `data-*` attributes, and CSRF hidden inputs unchanged.
2. **Consolidate `assets/css/app.css`:** Merge duplicate `@media (max-width: 768px)` blocks and remove hardcoded hex colors in favor of `:root` variables.
3. **Add mobile semester switcher inside the drawer:** Render a compact semester `<select>` inside `#appSidebar` visible only on `<= 768px`.
4. **Upgrade dense grading rows on mobile:** Convert `asprak/grading.php` inline grading forms into responsive card/stacked rows below `768px`.
5. **Keep Charts & Modals unified:** Reuse `--brand-navy`, `--accent`, `--gold`, and `--success` tokens inside Chart.js configs.

---

## 16. Files Likely to Require UI Changes

- `assets/css/app.css`
- `includes/layout.php`
- `login.php` (visual polish only; preserve 4 demo cards & OAuth)
- `asprak/dashboard.php`, `asprak/classroom.php`, `asprak/sessions.php`, `asprak/grading.php`, `asprak/github_monitor.php`
- `praktikan/dashboard.php`, `praktikan/attendance.php`, `praktikan/submissions.php`, `praktikan/assignment_detail.php`, `praktikan/grades.php`
- `dosen/dashboard.php`, `dosen/modules.php`, `dosen/validation.php`
- `admin/dashboard.php`, `admin/courses.php`, `admin/users.php`, `admin/semesters.php`, `admin/enrollments.php`
- `profile.php`, `portfolio.php`

## 17. Files That Should Not Be Modified

- `config/database.php`, `config/env.php`, `config/github_api.php`, `config/github_oauth.php`, `config/google_oauth.php`
- `database/schema_mysql.sql`, `database/migrate_singkatan_repo.sql`
- `api/github_webhook.php`, `api/preview_file.php`
- `includes/auth.php`, `includes/github.php`, `includes/grading.php`, `includes/notifier.php`, `includes/i18n.php`
- `auth_github.php`, `auth_github_callback.php`, `auth_google_login.php`, `auth_google_callback.php`
- `download.php`, `logout.php`, `lang_switch.php`, `semester_switch.php`, `praktikan/detail_tugas.php`
- `.env`

## 18. Functionality Preservation Checklist

- [ ] Normal email/NIM + password login works with CSRF validation.
- [ ] All **4 demo quick-login cards** remain visible, clickable, and auto-fill existing credentials.
- [ ] GitHub OAuth & Google OAuth buttons remain functional (match-only, no auto-registration).
- [ ] Global Semester Switcher & `ID | EN` language switcher persist properly.
- [ ] Attendance Hadir (Selfie + GPS + Signature) and Izin/Sakit (reason + optional proof) submit cleanly on desktop & mobile.
- [ ] Asprak validation (`approved`/`rejected`/manual) logs to `attendance_logs`.
- [ ] Auto-create private org repo uses `<ta>-<singkatan_matkul>-<modul>-<nim>-<NamaPascalCase>` and invites student as `push` collaborator.
- [ ] Private org repo validation & commit sync use `GITHUB_ORG_TOKEN` without HTTP 404.
- [ ] `api/github_webhook.php` continues matching old and new `repo_full_name` values case-insensitively.
- [ ] `batch_sync`, CSV exports (UTF-8 BOM), `archive_repo`, 2-repo similarity check, and class heatmap matrix work without errors.
- [ ] Global confirmation modal (`#simlabConfirmModal`) and file preview modal (`#filePreviewModal`) remain functional without native `alert()`/`confirm()`.
