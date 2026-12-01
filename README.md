# CONNEX — LBS1 Salzburg

**The digital learning and connecting platform for LBS1 Salzburg.**

CONNEX is a school-focused digital platform designed to bring students together, provide access to learning resources, and make everyday school life easier through a central online space.

The platform aims to combine learning, communication, personal profiles and school-related information in one place.

> **Always Online.**

## About

CONNEX is being developed as a digital platform for the community of Landesberufsschule 1 Salzburg (LBS1).

The goal is to create a place where students can:

- Access learning materials
- Connect with other students
- Communicate and chat
- Manage their profiles
- Stay informed
- Access useful school-related resources

## Features

### Account System
- Login
- Registration
- Password recovery
- Account management

### Community — MyLBS
- Friends system
- Add and remove friends
- Chat
- Personal profiles
- User settings

### Learning
- Learning materials
- Digital resources
- Class-related learning content

### Administration
- Admin overview
- Platform settings
- Administrative tools

### Feedback
- Feedback system for users

### App on your phone
- Installable as an app (PWA) on Android, iOS and desktop — home-screen icon, full screen, no browser bar
- Native-style mobile layout: app bar on top, tab bar at the bottom, full-screen chat
- Works offline (shows the last loaded pages or an offline screen)
- Dark mode (automatic or manual)

## Run it locally

You need **PHP 8.1+** (with the `sqlite3` or `pdo_sqlite` extension). No database server needed — CONNEX creates a SQLite file automatically.

**Windows:** double-click `start-local.bat` (or run `start-local.bat 8080` for another port).
If PHP is missing: `winget install PHP.PHP.8.4` and `winget install Microsoft.VCRedist.2015+.x64`.

**macOS / Linux:**

```bash
./start-local.sh
```

Then open <http://localhost:8000>. **The first account you register becomes admin.**

## Deploy on a server

On a fresh Debian 12+ / Ubuntu 22.04+ server:

```bash
git clone https://github.com/theandulino/connex.git
cd connex
sudo bash install.sh --domain connex.example.at --email you@example.at
# Next to other websites on the same server (own port, existing sites untouched):
sudo bash install.sh --domain 1.2.3.4 --port 8080
```

The installer sets up nginx (or `--webserver apache`), PHP-FPM, SQLite (or `--db mysql`), a free HTTPS certificate, daily backups to `/var/backups/connex` and secure file permissions. Run `sudo bash install.sh --help` for all options.

Update later (keeps database, uploads and `.env`):

```bash
sudo bash /var/www/connex/install.sh update
```

> HTTPS is required for installing the app on phones. GitHub Pages can't run PHP, so the full platform needs a PHP host.

Before going live, fill in the highlighted placeholders in `web/legal/impressum/` and `web/legal/datenschutz/`.

## Documentation

The full documentation (German) is in [`docs/`](docs/README.md): production server and automatic deployment,
architecture, database, configuration, every feature and every file.

Live: **<https://lbs1-salzburg.connex.schule>** — every commit on `main` is installed there automatically within ~10 minutes
(see [docs/server.md](docs/server.md)).

What changed in which version: [CHANGELOG.md](CHANGELOG.md) (also in the app under Hilfe → Was ist neu).

## Configuration

Copy `.env.example` to `.env`. Important keys: `APP_URL`, `DB_DRIVER` (`sqlite` / `mysql`), `MAIL_FROM` and `SMTP2GO_API_KEY` (password-reset e-mails). All keys: [docs/konfiguration.md](docs/konfiguration.md).
Admins can set an announcement banner, open/close registration and require a school code under **Bereiche → Administration → Einstellungen**.

## Project Structure

```text
web/                          ← document root
├── index.html                landing page
├── manifest.webmanifest      app manifest (PWA)
├── sw.js                     service worker (offline + install)
├── includes/                 config, database, auth, layout (not public)
├── data/                     SQLite database + uploads (not public)
├── api/                      JSON API (likes, chat, badges, downloads)
├── account/                  login, register, forgot-password, feedback, logout
├── home/                     feed
│   └── app/                  "Bereiche" hub
│       ├── assets/           learning materials
│       ├── lernhilfe/        study rooms via video call
│       ├── admin/            overview, settings
│       └── mylbs/            profile, friends (add/remove/chat), mylessons, settings
├── assets/                   css, js, icons, lesson-material by class
└── legal/                    Impressum, Datenschutz, Nutzungsbedingungen, Verantwortliche
install.sh                    server installer
start-local.bat / .sh         local dev server
```

## Technology

- PHP 8.1+ (no framework, no Composer)
- SQLite or MySQL/MariaDB
- HTML5, CSS3, vanilla JavaScript
- Progressive Web App (manifest + service worker)

## Project Status

CONNEX is a school project and under active development.

## Vision

CONNEX is intended to make digital school life more connected.

Learning, communication and information should be accessible in one central platform — designed around the students and their school community.

---

**CONNEX**  
*LBS1 Salzburg*  
*Always Online.*
