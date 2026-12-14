# Expert Decision Systems Zimbabwe (XDS) — Website & Custom CMS

Full-stack website redesign, unified subscriber/admin authentication portal, and custom MySQL-backed Content Management System (CMS) for **Expert Decision Systems Zimbabwe (XDS)** — covering consumer & commercial credit bureau services, agricultural risk analytics, and E Check background authentication.

---

## Table of Contents

1. [System Overview & Architecture](#1-system-overview--architecture)
2. [Technology Stack](#2-technology-stack)
3. [Repository Structure](#3-repository-structure)
4. [Component Breakdown](#4-component-breakdown)
   - [4.1 Core Configuration, Layouts & SEO (`inc/`)](#41-core-configuration-layouts--seo-inc)
   - [4.2 AJAX & JSON API Endpoints (`inc/*/index.php`)](#42-ajax--json-api-endpoints-incindexphp)
   - [4.3 Public Website Pages](#43-public-website-pages)
   - [4.4 Unified Auth & Subscriber Portals (`portal/`, `credit-portal/`)](#44-unified-auth--subscriber-portals-portal-credit-portal)
   - [4.5 Custom Content Management System (`cms/`)](#45-custom-content-management-system-cms)
   - [4.6 Database Schema (`database/inungutech_xds.sql`)](#46-database-schema-databaseinungutech_xdssql)
   - [4.7 Frontend Assets, Scripts & Design System (`assets/`, `ref-images/`)](#47-frontend-assets-scripts--design-system-assets-ref-images)
5. [Security & Access Control](#5-security--access-control)
6. [Local Setup & Deployment Notes](#6-local-setup--deployment-notes)

---

## 1. System Overview & Architecture

The platform is a **modular, framework-free PHP 8+ & MySQL web application** built around folder-based clean URLs (`*/index.php`). It combines server-side rendered (SSR) SEO-optimized public pages with AJAX-powered interactive modules, a unified role-based sign-in portal, a Credit Service Portal for subscribers, and a full custom CMS for administrators and editors.

```mermaid
flowchart TD
    Visitor["Public Visitor / Browser"] --> PublicPages["Public SSR Pages\n(/, /about/, /products/*, /resources/*, /contact/)"]
    Visitor --> PortalLogin["Unified Portal Login\n(/portal/)"]

    PublicPages --> LayoutSEO["Shared Chrome & SEO\n(inc/layout/, inc/seo/)"]
    PublicPages --> PublicJS["Frontend JS & WebGL\n(main.js, hero-three.js)"]
    PublicJS --> PublicAPIs["Public JSON APIs\n(inc/articles/, inc/faqs/, inc/services/, inc/contact/)"]

    PortalLogin --> AuthAPI["Auth API\n(inc/auth/index.php)"]
    AuthAPI -->|role: credit_user| CreditPortal["Credit Service Portal\n(/credit-portal/)"]
    AuthAPI -->|role: admin or editor| CMS["Custom CMS Shell & Article Studio\n(/cms/*, cms.js)"]
    CreditPortal --> ContactAPI["Inquiry Endpoint\n(inc/contact/index.php)"]

    CMS --> CMSAPI["CMS Admin API\n(inc/cms/index.php)"]
    CMSAPI --> AssetsDisk["Local Media & Docs\n(assets/images/, assets/documents/)"]

    LayoutSEO --> CoreConfig["Core Bootstrap & Data Layer\n(inc/config/index.php)"]
    PublicAPIs --> CoreConfig
    AuthAPI --> CoreConfig
    CMSAPI --> CoreConfig

    CoreConfig --> MySQL[("MySQL Database\ninungutech_xds (13 tables)")]
    CoreConfig -.->|Offline Fallback| Defaults["Structured Defaults\n(inc/config/defaults.php)"]
```

### Key Architectural Principles

- **Folder-Based Routing:** Every route maps to a directory containing `index.php` (e.g., `/products/credit-information/` -> `products/credit-information/index.php`), dynamically resolving `BASE_PATH` relative to `DOCUMENT_ROOT` so the app works at root (`/`) or inside a subdirectory.
- **Filename-Only Asset Convention:** Database tables store **only filenames or relative slugs** (never full paths or domains). PHP constructs asset URLs at runtime via hardcoded constants (`ASSETS_SYSTEM_URL`, `ASSETS_IMAGES_URL`, `ASSETS_ARTICLES_URL`, `ASSETS_DOCUMENTS_URL`) and helper functions (`xds_system_asset()`, `xds_image_asset()`, `xds_article_asset()`, `xds_document_asset()`).
- **Graceful Database Fallback:** `xds_db()` attempts a TCP PDO connection first and falls back to the configured Unix socket (`/opt/lampp/var/mysql/mysql.sock`). If MySQL is offline, all public pages and read APIs automatically fall back to `inc/config/defaults.php`, which mirrors the seeded schema.
- **Unified Role-Based Access:** A single sign-in entry (`/portal/`) authenticates against `portal_users` and routes users by role: `admin` / `editor` -> `/cms/`, `credit_user` -> `/credit-portal/`. External background screening links out to the E Check portal (`https://www.xds.co.zw/echeck/`).

---

## 2. Technology Stack

| Layer | Technologies |
| :--- | :--- |
| **Backend** | PHP 8+ (`declare(strict_types=1)`), PDO (`pdo_mysql`), native PHP sessions |
| **Database** | MySQL / MariaDB (`InnoDB`, `utf8mb4_unicode_ci`, JSON columns) |
| **Styling** | Custom CSS3 design systems (`assets/css/style.css` & `assets/css/cms.css`), CSS Custom Properties, Light & Dark theme support (`data-theme` + `localStorage`) |
| **Client Scripts** | Vanilla ES6+ JavaScript (`main.js`, `hero-three.js`, `cms.js`) |
| **UI & Interactive Libraries (CDN)** | [Lucide Icons](https://lucide.dev/), [GSAP 3.12.5 + ScrollTrigger](https://gsap.com/), [Three.js 0.160.0](https://threejs.org/), [Flatpickr](https://flatpickr.js.org/), [Quill 2.0.3](https://quilljs.com/) (CMS Article Studio), Google Fonts (`Inter`, `Plus Jakarta Sans`) |

---

## 3. Repository Structure

```text
xds/
├── index.php                                   # Public Home page (Three.js hero carousel, services, latest articles)
├── about/
│   └── index.php                               # Unified About XDS & Why XDS page (#overview, #why-xds)
├── products/
│   ├── credit-information/index.php            # Credit Information Services + subscriber/report AJAX modals
│   ├── agricultural-services/index.php         # Agro Business Unit, diagram, 6 scoring pillars & alerts
│   └── authentication-services/index.php       # E Check screening checks & vetting partners
├── resources/
│   ├── articles/
│   │   ├── index.php                           # Articles & Insights directory with live AJAX search/filter
│   │   └── view/index.php                      # Single article reader (?slug=...) with share popover & related posts
│   ├── data-privacy/index.php                  # Information Security Policy (ISSP) & PDF download
│   └── faq/index.php                           # FAQ accordion with live AJAX search/category filter & FAQPage JSON-LD
├── contact/
│   └── index.php                               # Contact form (Flatpickr callback scheduler), office info & map
├── portal/
│   └── index.php                               # Unified Portal & CMS sign-in gateway
├── credit-portal/
│   └── index.php                               # Authenticated Credit Subscriber workspace, Paynow ordering & desk requests
├── payment/
│   └── return/index.php                        # Paynow return landing page & live payment receipt (?ref=...&token=...)
├── cms/
│   ├── index.php                               # CMS Dashboard (KPIs, quick editors, recent inquiries & audit log)
│   ├── home/index.php                          # Home page content editor
│   ├── about/index.php                         # About & Why XDS editor
│   ├── contact/index.php                       # Inquiries Inbox & Contact page settings editor
│   ├── billing/index.php                       # Billing & Paynow manager (Orders, Logs, Services & USD/ZiG Keys)
│   ├── settings/index.php                      # Global Site Settings, branding, portal URLs & footer links
│   ├── users/index.php                         # Portal & CMS user accounts manager (CRUD)
│   ├── articles/index.php                      # Legacy 302 redirect -> /cms/resources/articles/editor/
│   ├── products/
│   │   ├── credit-information/index.php        # Credit Information page editor
│   │   ├── agricultural-services/index.php     # Agricultural Services page editor
│   │   └── authentication-services/index.php   # Authentication (E Check) page editor
│   └── resources/
│       ├── articles/
│       │   ├── index.php                       # Articles list & status manager
│       │   └── editor/index.php                # Dedicated Quill Article Studio (create/edit + live SEO preview)
│       ├── data-privacy/index.php              # Data Privacy (ISSP) content & PDF upload editor
│       └── faq/index.php                       # FAQ manager (CRUD)
├── inc/
│   ├── config/
│   │   ├── index.php                           # Core bootstrap, PDO, path constants, helpers, CSRF, Paynow & role guards
│   │   ├── db.local.php                        # Local MySQL credential override (auto-loaded if present)
│   │   └── defaults.php                        # Structured offline fallback data mirroring seeded DB tables
│   ├── layout/
│   │   ├── header.php                          # Shared public <head>, navbar, portal popover & mobile drawer
│   │   └── footer.php                          # Shared public footer & conditional CDN/local JS loading
│   ├── seo/index.php                           # Meta/OG/Twitter/JSON-LD renderer + dynamic sitemap.xml & robots.txt
│   ├── cms/
│   │   ├── layout.php                          # Shared CMS shell renderer (xds_cms_render_shell)
│   │   └── index.php                           # Admin-authenticated CMS bootstrap, upload & CRUD API
│   ├── paynow/
│   │   ├── PaynowClient.php                    # Zero-dependency cURL + SHA-512 + Web/Express + pollurl client
│   │   ├── Service.php                         # Server-side pricing, order creation & idempotent payment finalizer
│   │   ├── checkout-modal.php                  # Reusable USD/ZiG public Paynow checkout modal partial
│   │   ├── initiate.php                        # POST (CSRF): creates order & initiates Paynow Web/Express checkout
│   │   ├── webhook.php                         # POST (Paynow resulturl): SHA-512 + pollurl verification (no CSRF)
│   │   └── status.php                          # GET (token/session guarded): live status & throttled poll sync
│   ├── auth/index.php                          # Unified login, logout & session status API
│   ├── contact/index.php                       # Contact & portal desk inquiry submission API
│   ├── articles/index.php                      # Public articles search/pagination/detail JSON API
│   ├── faqs/index.php                          # Public FAQ search/category JSON API
│   └── services/index.php                      # Public hydrated services JSON API
├── database/
│   └── inungutech_xds.sql                      # Complete MySQL schema (17 tables) & idempotent seed data
├── assets/
│   ├── css/
│   │   ├── style.css                           # Public site glassmorphic Light/Dark design system
│   │   └── cms.css                             # Portal login, Credit Portal & CMS SaaS workspace styles
│   ├── js/
│   │   ├── main.js                             # Public UI, theme, GSAP, 3D flip, Flatpickr, AJAX & Paynow checkout
│   │   ├── hero-three.js                       # Interactive Three.js 3D data network canvas
│   │   └── cms.js                              # Client-side CMS controller rendering 13 management views
│   ├── images/                                 # Page banners, partner logos, diagrams, system/ icons & articles/{slug}/
│   └── documents/policy/xds-information-security-policy/
│       └── xds-issp-2026.pdf                   # Downloadable XDS Information Security Policy PDF
└── ref-images/                                 # 14 visual reference screenshots used during redesign
```

---

## 4. Component Breakdown

### 4.1 Core Configuration, Layouts & SEO (`inc/`)

#### Core Bootstrap (`inc/config/index.php`)
Included once across all entry points (guarded by `XDS_CONFIG_LOADED`), this module provides seven foundational subsystems:
1. **Session & Cookie Bootstrap:** Starts PHP sessions with `httponly: true`, `samesite: 'Lax'`, and automatic HTTPS detection (`HTTPS`, port `443`, or `X-Forwarded-Proto`) for `secure`.
2. **Dynamic Path & Asset Constants:** Computes `ROOT_DIR`, `BASE_PATH`, `SITE_ORIGIN`, `BASE_URL`, `CANONICAL_ORIGIN` (`https://xds.co.zw`), and asset URL bases (`ASSETS_CSS_URL`, `ASSETS_JS_URL`, `ASSETS_IMAGES_URL`, `ASSETS_SYSTEM_URL`, `ASSETS_ARTICLES_URL`, `ASSETS_DOCUMENTS_URL`).
3. **Database Layer (`xds_db()`, `xds_db_connected()`):** Loads optional `inc/config/db.local.php`, otherwise reads `XDS_DB_HOST`, `XDS_DB_PORT`, `XDS_DB_NAME`, `XDS_DB_USER`, `XDS_DB_PASS`, and `XDS_DB_SOCKET`. Returns a singleton `PDO` instance (`ERRMODE_EXCEPTION`, `FETCH_ASSOC`, `EMULATE_PREPARES => false`, 3s timeout) trying TCP first and Unix socket second.
4. **URL, Asset & Escaping Helpers:** `xds_url()`, `xds_canonical()`, `xds_portal_href()`, `xds_is_external_url()`, `xds_system_asset()`, `xds_image_asset()`, `xds_article_asset()`, `xds_document_asset()`, `e()` (`htmlspecialchars` UTF-8), and `xds_decode_json()`.
5. **CSRF & JSON Helpers:** `xds_csrf_token()` (32-byte `random_bytes`), `xds_verify_csrf()` (`hash_equals`), and `xds_json_response()` (sets `no-store` cache headers and outputs UTF-8 JSON).
6. **Data Loaders with Fallback:**
   - `xds_fetch_single_table($table, $fallbackKey)` — allow-listed single-row loader merging DB results over `xds_defaults()`.
   - `xds_get_system()` — memoized global settings loader decoding `social_links_json` and `regional_links_json`.
   - `xds_get_articles($category, $search, $page, $perPage)` & `xds_get_article_by_slug($slug)` — filtered/paginated active articles with automatic in-memory fallback.
   - `xds_get_faqs($category, $search)` — filtered active FAQs with automatic fallback.
7. **Unified Auth & Audit Helpers:** `xds_current_user()`, `xds_is_logged_in()`, `xds_is_admin()`, `xds_redirect_for_role()`, `xds_require_login()`, `xds_require_admin()`, and `xds_log_cms_activity()`.

#### Local Overrides & Offline Defaults (`inc/config/db.local.php`, `inc/config/defaults.php`)
- `db.local.php` defines local `DB_*` constants when present and is auto-included before environment variable defaults.
- `defaults.php` provides `xds_defaults(string $key)` with complete fallback datasets for all 10 public-facing tables so the site remains fully renderable even without an active MySQL connection.

#### Public Layout Chrome (`inc/layout/header.php`, `inc/layout/footer.php`)
- **`header.php`:** Renders anti-FOUC inline theme initialization (`xds-theme` in `localStorage` or `prefers-color-scheme`), SEO tags, brand favicons, `window.XDS_CONFIG` (`basePath`, `csrfToken`), skip-to-content link, sticky desktop header with hover/click dropdown menus (`Products`, `Resources`), theme toggle, user-avatar portal popover (dynamically surfacing a `CMS Dashboard` shortcut when signed in as an admin/editor), and a responsive slide-out mobile drawer with collapsible accordions.
- **`footer.php`:** Renders the 4-column corporate footer (XDS summary + LinkedIn/X/Facebook links, Harare office address/phones/email/hours, full navigation index, Client Portals + regional sister sites: XDS Zimbabwe, South Africa, Nigeria, Ghana), legal links (`Data Privacy`, `Sitemap`, `Dispute & Support`), and loads Lucide, GSAP + ScrollTrigger, `main.js`, plus conditionally Flatpickr (`$loadFlatpickr`) and Three.js + `hero-three.js` (`$loadThree`).

#### SEO Engine, Sitemap & Robots (`inc/seo/index.php`)
- **`xds_seo_organization_schema()`:** Builds the `schema.org/FinancialService` JSON-LD block for XDS Zimbabwe (Harare address, operating hours, contact details, `sameAs` social links).
- **`xds_render_seo_tags()`:** Outputs `<title>`, meta description, `robots`, canonical `<link>`, Open Graph (`og:*`), Twitter Card (`summary_large_image`), and one or more JSON-LD `<script type="application/ld+json">` blocks.
- **Direct Endpoint Mode:** When requested directly (or routed via web server rewrite rules):
  - `inc/seo/index.php?type=sitemap` (default) generates an XML sitemap listing all 9 core public pages plus all active articles from `page_articles`.
  - `inc/seo/index.php?type=robots` generates `robots.txt`, disallowing `/inc/`, `/cms/`, `/portal/`, `/credit-portal/`, `/database/`, and `/ref-images/`, and advertising `Sitemap: https://xds.co.zw/sitemap.xml`.

#### CMS Layout Shell (`inc/cms/layout.php`)
- Exports `xds_cms_render_shell(string $viewKey, string $pageName, array $breadcrumbs)` which enforces `xds_require_admin()`, outputs `noindex, nofollow`, injects `window.XDS_CMS_CONFIG` (active view key, folder routes, API/logout URLs, CSRF token, user object, DB status), and renders the responsive sidebar (with real-time section search filter and inquiry/article/FAQ count badges), topbar breadcrumbs, quick actions (`View Site`, `New Article`, theme toggle), modal container, and toast stack.

---

### 4.2 AJAX & JSON API Endpoints (`inc/*/index.php`)

| Endpoint | Methods | Auth / CSRF | Responsibility |
| :--- | :--- | :--- | :--- |
| `inc/auth/index.php` | `POST`, `GET` | CSRF on `POST` | `POST` login against `portal_users` (with offline demo fallback if MySQL is down), bcrypt verification, `session_regenerate_id(true)`, CSRF token refresh, `last_login_at` update, CMS audit logging, and role-based `redirect_url`. Also handles `?action=logout` and `GET ?action=me`. |
| `inc/cms/index.php` | `GET`, `POST` | `admin` / `editor` + CSRF on `POST` (`admin` only for gateway keys) | `GET ?action=bootstrap` loads full CMS state (KPIs, all 8 singleton tables, articles, FAQs, latest 100 inquiries, portal users, latest 20 audit logs, and billing orders/transactions/services/masked Paynow settings). `POST` handles media uploads (`upload_asset`) and 21 CRUD/update actions across all managed tables. |
| `inc/paynow/initiate.php` | `POST` | CSRF + honeypot | Validates selected `billable_services` server-side (never trusting client prices), creates `service_orders` + `paynow_transactions`, initiates Paynow Hosted Web or Express Mobile (EcoCash/OneMoney/InnBucks) checkout in USD or ZiG. |
| `inc/paynow/webhook.php` | `POST` | SHA-512 + `pollurl` (no CSRF) | Paynow server-to-server `resulturl`: resolves currency from `paynow_transactions`, verifies SHA-512 hash, polls `poll_url` server-to-server, atomically finalizes order (`FOR UPDATE`), creates linked `in_review` inquiry on confirmed payment, and logs to `cms_activity_log`. |
| `inc/paynow/status.php` | `GET` | `receipt_token`, owning subscriber, or admin | Returns sanitized order/receipt status for `/payment/return/` and Express checkout polling, performing throttled server-side `poll_url` sync while pending. |
| `inc/contact/index.php` | `POST` | CSRF + honeypot (`website_url`) | Validates contact/modal/portal desk submissions, enforces Mon–Fri dates (`YYYY-MM-DD`) and `08:00`–`16:30` callback times, generates unique reference codes (`XDS-YYMMDD-XXXX`), captures `source_page`, IP, and User-Agent, and inserts into `contact_inquiries`. |
| `inc/articles/index.php` | `GET` | Public | Returns a single article (`?slug=...`) or filtered/paginated active articles (`?category=...&q=...&page=...&per_page=...`) with hydrated cover image URLs and view/canonical links. |
| `inc/faqs/index.php` | `GET` | Public | Returns active FAQs filtered by `?category=...` and keyword `?q=...`, plus available category list and match count. |
| `inc/services/index.php` | `GET` | Public | Exposes hydrated product data (`?type=all\|credit\|agricultural\|authentication`) including resolved banner, diagram, badge, and partner logo URLs. |

#### CMS API `POST` Actions (`inc/cms/index.php`)
- **Media Upload:** `upload_asset` — validates 8 MB max size and allowed extensions (`png`, `jpg`, `jpeg`, `webp`, `svg` for images; `pdf` for documents), routes files strictly to `assets/images/system/`, `assets/images/`, `assets/images/articles/{slug}/`, or `assets/documents/{purpose}/{doc_folder}/`, logs the upload, and returns **filename only** + preview URL.
- **Page Editors:** `save_system`, `save_home`, `save_about`, `save_credit`, `save_agricultural`, `save_authentication`, `save_privacy`, `save_contact`.
- **Articles CRUD:** `save_article` (auto-generates unique slug from title, auto-computes `meta_title` as `{title} | XDS Zimbabwe`, auto-extracts first paragraph <= 250 chars for `summary` & `meta_description`, renames `assets/images/articles/{oldSlug}` when slug changes) and `delete_article`.
- **FAQs CRUD:** `save_faq`, `delete_faq`.
- **Inquiries Workflow:** `update_inquiry_status` (`new` | `in_review` | `responded` | `archived`), `delete_inquiry`.
- **Portal Users CRUD:** `save_user` (bcrypt hashing, 8+ char password enforcement, prevents self-demotion or self-deactivation) and `delete_user` (prevents self-deletion).
- **Billing & Paynow:** `save_paynow_settings` (`admin` role only; AES-256-GCM encrypted at rest when `XDS_APP_KEY` is set), `save_billable_service`, `delete_billable_service`, `update_order_status`, `recheck_transaction`.

---

### 4.3 Public Website Pages

| Route | File | Data Source(s) | Key Components & Features |
| :--- | :--- | :--- | :--- |
| `/` | `index.php` | `site_system`, `page_home`, `page_articles` | Full-bleed hero with photographic backdrop + Three.js 3D network canvas (`#xds-hero-canvas`) and multi-slide business insights carousel; split intro & trust highlights; 3 interactive 3D hover/tap flip service cards; latest 3 articles; CTA banner; `FinancialService` + `WebSite` JSON-LD. |
| `/about/` | `about/index.php` | `site_system`, `page_about` | Unified About (`#overview`) & Why XDS (`#why-xds`) page: 4 footprint metric cards, 4 numbered bureau heritage milestones, Philosophy & People cards, and 4 compact 3D flip Key Value Driver cards. |
| `/products/credit-information/` | `products/credit-information/index.php` | `site_system`, `page_credit_services` | 3 offering columns (Credit Information Services, Commercial Reports, Collections & Tracing), partner tiles (UNTU, Yambukai), `Service` JSON-LD, and two AJAX inquiry modals: **Bureau Subscriber Sign Up** (`#credit-signup-modal`, with Flatpickr weekday picker) and **Request My Credit Report** (`#request-report-modal`). |
| `/products/agricultural-services/` | `products/agricultural-services/index.php` | `site_system`, `page_agricultural_services` | Agro Business Unit split layout with ecosystem diagram, 6 scoring pillar chips, 4 risk-protection cards (Agro Credit Scoring, Credit Exposure Reports, Double-Dip Alerts, Side-Marketing Alerts), `Service` JSON-LD. |
| `/products/authentication-services/` | `products/authentication-services/index.php` | `site_system`, `page_authentication_services` | E Check brand card linking to external screening portal, 4 verification check categories (Qualifications, Drivers License, Criminal Record, Credit Checks), 6 screening partner tiles, `Service` JSON-LD. |
| `/resources/articles/` | `resources/articles/index.php` | `site_system`, `page_articles` | Server-rendered article cards enhanced with debounced live AJAX search and category filter pills (`inc/articles/index.php`), quick-share buttons, and legacy `?slug=` 302 redirect to the reader view. |
| `/resources/articles/view/?slug=...` | `resources/articles/view/index.php` | `site_system`, `page_articles` | Dedicated article reader with HTTP 404 fallback, `Article` JSON-LD schema, article cover image promoted to `og:image` & `apple-touch-icon`, multi-channel share popover (Web Share API, Copy Link, WhatsApp, LinkedIn, X, Facebook), and 3 related articles. |
| `/resources/data-privacy/` | `resources/data-privacy/index.php` | `site_system`, `page_data_privacy` | Structured Information Security Policy (ISSP) presentation (Mission, Access Philosophy, Objectives, Scope) plus direct download button for the ISSP PDF (`assets/documents/policy/xds-information-security-policy/xds-issp-2026.pdf`). |
| `/resources/faq/` | `resources/faq/index.php` | `site_system`, `page_faq` | `FAQPage` JSON-LD schema, live AJAX search and category pills (`inc/faqs/index.php`), and single-open smooth-height accordion. |
| `/contact/` | `contact/index.php` | `site_system`, `page_contact` | AJAX enquiry form (`inc/contact/index.php`) with CSRF, honeypot, CMS-configurable topic dropdown, Flatpickr Mon–Fri date & `08:00`–`16:30` time pickers, Harare office card, Credit/E Check portal shortcuts, embedded Google Map, and `ContactPage` JSON-LD. |

---

### 4.4 Unified Auth & Subscriber Portals (`portal/`, `credit-portal/`)

- **Unified Portal Login (`portal/index.php`):**
  - Automatically redirects already-authenticated users via `xds_redirect_for_role()`.
  - Uses the Three.js 3D hero backdrop with a centered sign-in card, password visibility toggle, and theme toggle.
  - Submits credentials as JSON + `X-CSRF-Token` to `inc/auth/index.php` and follows the returned `redirect_url` (`/cms/` for `admin`/`editor`, `/credit-portal/` for `credit_user`).
  - Provides a direct button to the external **Authentication Service Portal (E Check)**.
- **Credit Service Portal (`credit-portal/index.php`):**
  - Guarded by `xds_require_login()` (redirects unauthenticated visitors to `/portal/`).
  - Displays subscriber KPI cards (bureau scale, data contributors, active role/organization, support hours) and live service modules loaded from `page_credit_services`.
  - Includes a pre-populated **Submit Bureau Desk Request** form (hidden subscriber name/email/organization, `source_page = 'credit-portal'`) posting directly to `inc/contact/index.php` so requests flow into the CMS Inquiries Inbox.
  - Shows a **Switch to CMS Portal** sidebar shortcut for authenticated `admin`/`editor` users previewing the subscriber portal.

---

### 4.5 Custom Content Management System (`cms/`)

All CMS routes require `admin` or `editor` session authentication (`xds_require_admin()`). Thirteen views share the folder-based PHP shell (`inc/cms/layout.php`) hydrated by `assets/js/cms.js` from `GET inc/cms/index.php?action=bootstrap`, while **Article Studio** runs as a dedicated rich-text editor page.

| CMS Route | View Key / Mode | Managed Table(s) | Capabilities |
| :--- | :--- | :--- | :--- |
| `/cms/` | `dashboard` | All tables + `cms_activity_log` | KPI cards (managed pages, published articles, FAQs, new inquiries, users), quick page editor links, recent inquiries preview, and audit activity feed. |
| `/cms/home/` | `home` | `page_home` | Edit hero image/copy, dynamic hero carousel slides repeater, intro section, 3D flip service cards (icons, highlights, badge uploads), CTA banner, and SEO metadata. |
| `/cms/about/` | `about` | `page_about` | Edit banner, overview copy, 4 footprint stat cards, history paragraphs, Philosophy & People sections, 4 Key Value Drivers (front/back flip copy), and SEO metadata. |
| `/cms/products/credit-information/` | `credit` | `page_credit_services` | Edit banner, overview, offerings & checklist items, CTA labels, partner tiles with logo uploads, and SEO metadata. |
| `/cms/products/agricultural-services/` | `agricultural` | `page_agricultural_services` | Edit banner & ecosystem diagram uploads, 3 narrative paragraphs, 6 scoring pillars, 4 risk-protection features, and SEO metadata. |
| `/cms/products/authentication-services/` | `authentication` | `page_authentication_services` | Edit banner & E Check badge uploads, overview, 4 verification check modules, screening partners with logo uploads, and SEO metadata. |
| `/cms/resources/data-privacy/` | `privacy` | `page_data_privacy` | Edit banner, ISSP mission/philosophy/objectives/scope sections, upload replacement ISSP PDF (`assets/documents/policy/...`), and SEO metadata. |
| `/cms/resources/articles/` | `articles` | `page_articles` | View all published/draft articles, filter/manage status, delete articles, and launch the dedicated Article Studio. |
| `/cms/resources/articles/editor/` | Standalone Studio | `page_articles` | **Quill 2.0.3** rich-text editor (`?id={id}` for edit or blank for new) with inline & cover image uploads into `assets/images/articles/{slug}/`, real-time slug generation, automatic read-time estimation (~200 wpm), and live Google/SEO snippet preview (auto meta title + first-paragraph summary capped at 250 chars). |
| `/cms/articles/` | Legacy Redirect | — | HTTP 302 redirect to `/cms/resources/articles/editor/` (preserving `?id=`). |
| `/cms/resources/faq/` | `faqs` | `page_faq` | Full FAQ CRUD (question, answer, category, Lucide `icon_key`, sort order, active status) via modal editor. |
| `/cms/contact/` | `inquiries` | `contact_inquiries`, `page_contact` | Two-tab workspace (persisted in `sessionStorage`): **Inquiries Inbox** (status filter pills, inline status transitions, full message modal with `mailto:` reply, delete) and **Harare Office & Contact Settings** (address, phones, hours, Google Map embed URL, enquiry dropdown topics, SEO). |
| `/cms/billing/` | `billing` | `service_orders`, `paynow_transactions`, `billable_services`, `paynow_settings` | Four-tab workspace (persisted in `sessionStorage`): **Orders** (status filters, fulfillment notes, receipt links), **Paynow Logs** (webhook JSON viewer, manual Paynow re-poll), **Billable Services** (USD/ZiG catalog CRUD scoped to Credit, Commercial, Agricultural & Bundles — E Check is separate and excluded), and **Gateway Keys** (`admin` role only; dual USD & ZiG merchant credentials + copyable webhook URL). |
| `/cms/settings/` | `system` | `site_system` | Global site name/tagline, system asset uploads (`logo_file`, `favicon_file`, `apple_touch_icon_file`), Credit & Auth portal URLs, footer contact details, social URLs, regional sister sites, and copyright text. |
| `/cms/users/` | `users` | `portal_users` | Create, edit, activate/disable, reset passwords, and delete `admin`, `editor`, and `credit_user` accounts (with self-lockout/self-deletion safeguards). |

---

### 4.6 Database Schema (`database/inungutech_xds.sql`)

The schema initializes database `inungutech_xds` (`utf8mb4_unicode_ci`, timezone `+02:00` CAT) with **17 InnoDB tables** and idempotent `ON DUPLICATE KEY UPDATE` seed records (plus an inline `INFORMATION_SCHEMA` migration guard for `page_home.hero_slides_json`):

| Category | Table | Cardinality | Purpose |
| :--- | :--- | :--- | :--- |
| **Global Config** | `site_system` | Singleton (`id = 1`) | Brand name/tagline, system icon filenames, contact numbers/address/hours, portal URLs, `social_links_json`, `regional_links_json`, copyright text. |
| **Public Pages** | `page_home` | Singleton (`id = 1`) | Hero defaults & `hero_slides_json`, intro block, `metrics_json`, `services_json`, CTA banner, SEO fields. |
| **Public Pages** | `page_about` | Singleton (`id = 1`) | Banner, overview, `history_paragraphs_json`, `footprint_stats_json`, Philosophy/People, `value_drivers_json`, SEO fields. |
| **Public Pages** | `page_credit_services` | Singleton (`id = 1`) | Banner, overview, `offerings_json`, modal CTA labels/anchors, `partners_json`, SEO fields. |
| **Public Pages** | `page_agricultural_services` | Singleton (`id = 1`) | Banner & diagram filenames, 3 agro paragraphs, `features_json`, `pillars_json`, SEO fields. |
| **Public Pages** | `page_authentication_services` | Singleton (`id = 1`) | Banner & E Check badge filenames, overview, `checks_json`, `partners_json`, SEO fields. |
| **Public Pages** | `page_data_privacy` | Singleton (`id = 1`) | Banner, ISSP mission/philosophy/objectives/scope content, `policy_doc_purpose`, `policy_doc_folder`, `policy_doc_file`, SEO fields. |
| **Public Pages** | `page_contact` | Singleton (`id = 1`) | Headings, Harare office address/phones/email/hours, `map_lat`, `map_lng`, `map_embed_url`, `inquiry_needs_json`, SEO fields. |
| **Collections** | `page_articles` | Multi-row (6 seeded) | Unique `slug`, `title`, auto `summary`, rich HTML `body_content`, `image_file`, `published_date`, `author`, `category`, `read_time_minutes`, `sort_order`, `is_active`, SEO fields. Indexed on `(is_active, sort_order, published_date)` and `category`. |
| **Collections** | `page_faq` | Multi-row (10 seeded) | `question`, `answer`, `category`, `icon_key`, `sort_order`, `is_active`, SEO fields. Indexed on `(is_active, sort_order)` and `category`. |
| **Operations** | `contact_inquiries` | Multi-row | Unique `reference_code`, sender fields, `need_category`, `preferred_date`, `preferred_time`, `message`, `source_page`, `ip_address`, `user_agent`, `status` ENUM (`new`, `in_review`, `responded`, `archived`), `created_at`. |
| **Auth & Audit** | `portal_users` | Multi-row (2 seeded) | `full_name`, unique `email`, bcrypt `password_hash`, `role` ENUM (`admin`, `editor`, `credit_user`), `organization`, `is_active`, `last_login_at`, timestamps. |
| **Auth & Audit** | `cms_activity_log` | Multi-row | Audit log recording `user_id`, `user_name`, `section`, `action`, `summary`, and `created_at` for CMS logins, logouts, media uploads, Paynow confirmations, and mutations. |
| **Billing & Paynow** | `paynow_settings` | Dual-row (`USD`, `ZiG`) | Paynow Zimbabwe `integration_id`, `integration_key` (optionally AES-256-GCM encrypted with `XDS_APP_KEY`), `merchant_email`, `mode` (`test`/`live`), and `is_active`. |
| **Billing & Paynow** | `billable_services` | Multi-row (5 seeded) | CMS-managed USD/ZiG bureau service SKUs (`credit`, `commercial`, `agricultural`, `bundle`; E Check excluded) with `target_audience` (`public`/`subscriber`/`both`). |
| **Billing & Paynow** | `service_orders` | Multi-row | Order header (`order_reference`, `receipt_token`, optional `portal_user_id` & `inquiry_id`, `currency`, `DECIMAL(14,2)` `total_amount`, `items_snapshot_json`, `status`, `fulfillment_notes`, `paid_at`). |
| **Billing & Paynow** | `paynow_transactions` | Multi-row | Gateway attempts linked to `service_orders`: `tx_reference`, `paynow_reference`, `channel` (`web`/`ecocash`/`onemoney`/`innbucks`), `payer_phone`, `poll_url`, `browser_url`, `instructions`, `innbucks_code`, `innbucks_expiry`, `status`, `verified_at`, `last_webhook_json`. |

---

### 4.7 Frontend Assets, Scripts & Design System (`assets/`, `ref-images/`)

- **`assets/css/style.css`:** Glassmorphic Light/Dark design system for the public website built around XDS brand tokens (`--xds-indigo: #252D9D`, `--xds-lime: #9AC93B`), translucent surfaces, 3D flip-card transforms, responsive grids, modals, and accessibility utilities.
- **`assets/css/cms.css`:** Clean SaaS dashboard stylesheet for `/portal/`, `/credit-portal/`, and `/cms/` using matching Indigo/Lime tokens and Light/Dark themes.
- **`assets/js/main.js`:** Bootstraps all public interactive behaviors on `DOMContentLoaded`:
  - Light/Dark theme persistence (`localStorage['xds-theme']` + `xds:themechange` event).
  - Sticky header state, hover/click dropdown menus, avatar portal popover, mobile drawer & accordions, and `Escape` key dismissal.
  - GSAP + ScrollTrigger one-time entrance animations for `.xds-scroll-card` (disabled when `prefers-reduced-motion: reduce`).
  - Click/keyboard (`Enter`/`Space`) toggling for 3D flip cards.
  - Accessible modal management (`data-modal-open` / `data-modal-close`).
  - Flatpickr weekday-only date pickers (disabling Sat/Sun) and `08:00`–`16:30` 15-minute interval time pickers.
  - Unified AJAX form submission (`[data-ajax-contact-form]`) with per-field validation feedback.
  - Live debounced AJAX filtering for Articles (`260ms`) and FAQs (`240ms`).
  - Hero business insights carousel (6.5s auto-advance, pauses on hover, focus, or hidden tab).
  - Article sharing (native Web Share API on touch devices + clipboard fallback + social popover).
- **`assets/js/hero-three.js`:** Renders a responsive Three.js WebGL 3D data constellation on `#xds-hero-canvas` (used on Home `/` and Portal Login `/portal/`): 44 mobile / 76 desktop nodes in Lime/Indigo/White, dynamic proximity connecting lines, wireframe icosahedron accent, pointer parallax, `ResizeObserver`, tab-visibility pause, `prefers-reduced-motion` guard, clean WebGL disposal on `beforeunload`, and graceful fallback to the underlying photographic hero if WebGL is unavailable.
- **`assets/js/cms.js`:** Single-file CMS frontend controller (`~1,700` lines) handling bootstrap state loading, sidebar filtering & live badge updates, asset upload widgets with instant previews, modal dialogs, toast notifications, and rendering/submission for all 12 shell-based CMS views.
- **Media & Document Layout (`assets/images/`, `assets/documents/`):**
  - `assets/images/system/` — `logo.png`, `favicon.png`, `apple-touch-icon.png`.
  - `assets/images/` — Hero photo (`hero-home.webp`), 7 page banners (`banner-*.webp`), `diagram-agricultural.webp`, `badge-echeck.png`, and 8 partner logos (`partner-*.png`).
  - `assets/images/articles/{slug}/` — Per-article folder holding `cover.webp` and any inline Quill images.
  - `assets/documents/policy/xds-information-security-policy/` — `xds-issp-2026.pdf`.
- **`ref-images/`:** Contains 14 reference screenshots from the website redesign process (excluded from search indexing via `robots.txt`).

---

## 5. Security & Access Control

- **Session Hardening:** `HttpOnly`, `SameSite=Lax`, and automatic HTTPS `Secure` flags on session cookies; `session_regenerate_id(true)` and CSRF token rotation on login; full cookie expiry on logout.
- **CSRF Protection:** 256-bit per-session token validated with `hash_equals()` via request body (`csrf_token`) or `X-CSRF-Token` header on login, contact submissions, and every CMS `POST` mutation.
- **SQL Injection & XSS Mitigation:** Prepared PDO statements with `ATTR_EMULATE_PREPARES => false` throughout; output escaped via `e()` (`ENT_QUOTES | ENT_SUBSTITUTE`, UTF-8); strict filename/slug sanitization on uploads and dynamic table allow-listing in `xds_fetch_single_table()`.
- **Spam & Upload Controls:** Hidden honeypot field (`website_url`) on public contact forms; 8 MB upload ceiling and strict extension allow-lists for images (`png`, `jpg`, `jpeg`, `webp`, `svg`) and documents (`pdf`).
- **Role Guards & Audit Logging:** `xds_require_login()` protects `/credit-portal/`, `xds_require_admin()` protects `/cms/*` and `inc/cms/index.php`, users cannot delete/demote/deactivate their own active admin session, and all CMS mutations are logged to `cms_activity_log`.

### Production Hardening Checklist

1. **Rotate Credentials:** Immediately change the seeded `portal_users` passwords (`admin@xds.co.zw`, `client@xds.co.zw` defined in `database/inungutech_xds.sql`) and replace local database credentials.
2. **Externalize DB Secrets:** Keep `inc/config/db.local.php` out of production version control (or configure via `XDS_DB_HOST`, `XDS_DB_PORT`, `XDS_DB_NAME`, `XDS_DB_USER`, `XDS_DB_PASS`, `XDS_DB_SOCKET` environment variables).
3. **Rich-Text Trust Boundary:** `resources/articles/view/index.php` renders `body_content` directly as HTML authored by authenticated `admin`/`editor` Quill users; add server-side HTML sanitization (e.g., HTML Purifier) if untrusted contributors are ever granted access.
4. **Restrict Sensitive Paths:** Block direct web access to `/database/`, `/ref-images/`, and `/inc/config/` at the Apache/Nginx level.

---

## 6. Local Setup & Deployment Notes

### Prerequisites

- **PHP 8.0+** with extensions: `pdo_mysql`, `mbstring`, `json`
- **MySQL 5.7+ / 8.0+** or **MariaDB**
- **Web Server:** Apache (XAMPP/LAMPP), Nginx + PHP-FPM, or PHP's built-in development server

### Setup Steps

1. **Import the Database:**
   ```bash
   mysql -u root -p < database/inungutech_xds.sql
   ```
   Create/grant the database user (`inungutech_admin` or your chosen user) privileges on `inungutech_xds`.

2. **Configure Database Connection:**
   Update `inc/config/db.local.php` (ignored/customized per environment) **or** set environment variables:
   - `XDS_DB_HOST` (default: `127.0.0.1`)
   - `XDS_DB_PORT` (default: `3306`)
   - `XDS_DB_NAME` (default: `inungutech_xds`)
   - `XDS_DB_USER` (default: `inungutech_admin`)
   - `XDS_DB_PASS`
   - `XDS_DB_SOCKET` (default: `/opt/lampp/var/mysql/mysql.sock`)

3. **Ensure Upload Directories Are Writable:**
   Grant the web server write permissions on `assets/images/` (including `system/` and `articles/`) and `assets/documents/` for CMS media/PDF uploads.

4. **Serve the Application:**
   Point your web server document root to the repository root (or a subfolder — `BASE_PATH` adapts automatically), or run locally with PHP:
   ```bash
   php -S 127.0.0.1:8080
   ```

5. **Optional Web Server Rewrite Rules (SEO & Pretty Article URLs):**
   No `.htaccess` is currently committed. In production, configure Apache/Nginx rewrites to map:
   - `/sitemap.xml` -> `/inc/seo/index.php?type=sitemap`
   - `/robots.txt` -> `/inc/seo/index.php?type=robots`
   - `/resources/articles/{slug}/` -> `/resources/articles/view/index.php?slug={slug}` (used as canonical/share URLs)
