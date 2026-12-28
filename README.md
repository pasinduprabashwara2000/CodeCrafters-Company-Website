# CodeCrafters

Website for **CodeCrafters** ([codecrafters.com.lk](https://codecrafters.com.lk)), a Sri Lankan software company offering custom software, web design, mobile apps, SEO and AI solutions.

The public pages are static HTML/CSS/JS. A small PHP + MySQL backend powers the contact form, job applications with ATS screening, AI chatbot, WhatsApp button, dynamic pricing, case studies, market SEO and an admin panel.

## Features

- **Service pages:** Software Development, Web Design, Website Maintenance, SEO, Mobile App, AI Solutions
- **Industry pages:** Finance, Education, Retail, Logistics
- **Our Work and Careers:** portfolio projects, case studies, open roles with CV application
- **AI chatbot:** Anthropic Claude API, proxied through PHP so the key never reaches the browser
- **WhatsApp chat button:** number and message managed from the admin panel
- **Editable pricing:** per-page pricing plans and plan examples stored in the database
- **Market SEO:** USA / UK / Australia SEO block injected into `<head>` at request time, plus a dynamic `sitemap.xml` with hreflang
- **ATS screening:** PDF/DOCX CV text extraction, per-role required and preferred keywords, 0-100 score, ranked list in Admin > Applications
- **Admin panel:** login with CSRF protection and rate-limited attempts

## Tech stack

HTML5, CSS3, vanilla JavaScript, PHP 8 (PDO), MySQL / MariaDB, Apache (`.htaccess`).

## Project structure

```
CodeCrafters/
├── index.html, *.html      Public pages (services, industries, work, careers)
├── css/                    Stylesheets (style.css + one per page)
├── js/                     Front-end scripts (chatbot, pricing/case-study loaders, WhatsApp, preloader)
├── img/                    Logos, tech icons, flags, client logos
├── api/                    JSON endpoints + PHP libraries
│   ├── config.php          Environment settings (DB, API key, limits)
│   ├── bootstrap.php       DB connection, sessions, CSRF, helpers
│   ├── chat.php            AI chatbot endpoint
│   ├── contact.php         Contact form
│   ├── jobs.php, apply.php    Open roles and CV applications
│   ├── ats-lib.php            CV text extraction and scoring
│   ├── vendor/pdfparser/      smalot/pdfparser 2.12.0 (LGPL-3.0)
│   ├── prices.php, projects.php, case-studies.php,
│   │   plan-examples.php, whatsapp.php
│   └── *-lib.php           Internal libraries (blocked from direct access)
├── uploads/cvs/            Private CV storage (blocked by .htaccess, must be writable)
├── admin/                  Admin panel (messages, projects, prices, examples,
│                           case studies, jobs, applications, chatbot, WhatsApp, market SEO)
├── database/
│   ├── codecrafters.sql                 Full schema + seed data (fresh install)
│   ├── upgrade-job-ats.sql              Adds job tables to an existing database
│   └── drop-old-internship-tables.sql   Optional: permanently removes old tables
├── sitemap.php             Dynamic sitemap (served as /sitemap.xml)
├── seo-render.php          Injects market SEO into static pages
└── robots.txt
```

## Getting started (local, XAMPP)

1. Copy the project into `htdocs` (e.g. `C:\xampp\htdocs\CodeCrafters`).
2. Start **Apache** and **MySQL** in XAMPP.
3. Create a database named `codecrafters` and import `database/codecrafters.sql` (phpMyAdmin → Import).
4. Edit `api/config.php` if your database credentials differ from the XAMPP defaults.
5. Open `http://localhost/CodeCrafters/`. The admin panel is at `http://localhost/CodeCrafters/admin/`.

## Configuration

All settings live in `api/config.php`:

| Key | Purpose |
| --- | --- |
| `db_host`, `db_name`, `db_user`, `db_pass` | MySQL connection |
| `notify_email`, `from_email` | Email notification for new contact messages (empty disables) |
| `contact_rate_limit` | Max contact submissions per IP per hour |
| `anthropic_api_key` | Claude API key for the chatbot (or set the `ANTHROPIC_API_KEY` environment variable) |
| `ai_rate_limit`, `ai_daily_limit` | Chatbot messages per IP per hour, and total per day (`0` = no cap) |

Chatbot name, greeting, model and on/off switch are managed in **Admin → Chatbot**. The chatbot stays disabled until an API key is set.

## Admin panel

Default login from the seed data:

- **Username:** `admin`
- **Password:** `ChangeMe!2026`

> **Change this password immediately** after first login (Admin → Account), especially before deploying.

## Deployment

1. Upload the project to your Apache + PHP 8 host.
2. Create the database and import `database/codecrafters.sql`.
3. Set production values in `api/config.php`, with a strong DB password and the Anthropic API key.
4. Change the default admin password.
5. Make sure `api/cache/` is writable by PHP (used for cached settings).
6. Serve over HTTPS. Session cookies are marked `Secure` automatically when HTTPS is on.
7. Set the site URL under **Admin → Market SEO** and submit `/sitemap.xml` to Google Search Console.

Notes:

- `sitemap.php` and `seo-render.php` expect Apache rewrites so that `/sitemap.xml` maps to `sitemap.php` and each page goes through `seo-render.php?p=<slug>`. Add these rules to a root `.htaccess` for your host.
- `api/.htaccess` and `admin/.htaccess` already block direct access to internal PHP files and prevent directory listing.

## Updating an existing database

1. Back up in phpMyAdmin (Export).
2. Import `database/upgrade-job-ats.sql`.
3. Optional: import `database/drop-old-internship-tables.sql` to permanently delete the old internship, certificate and exam data.

## Security notes

- Never commit a real API key or database password.
- CVs are personal data: keep `uploads/` blocked and delete applications you no longer need.
- Admin forms use CSRF tokens; login, contact and application endpoints are rate limited.

## License

All rights reserved © CodeCrafters. Bundled smalot/pdfparser is LGPL-3.0 (see `api/vendor/pdfparser/LICENSE.txt`).
# CodeCrafters-Company-Website
# CodeCrafters-Company-Website
