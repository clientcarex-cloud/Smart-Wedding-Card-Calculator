# 💌 Smart Wedding Cards Calculator

Mobile-friendly PHP app to count wedding invitation cards and guests per function.

- Anyone can register with **name, mobile number and a 4–6 digit PIN**.
- Add member groups: `Fahad Friends | 20 | Manja Yes (0) | Sanchak Yes (5) | Shadi Yes (10) | Valima Yes (20)`
- **Each member group = 1 card.** Per function you see cards (groups invited) and guests (sum of counts).
- **Shared lists + QR invite:** every account owns a list. Hosts show a QR code (📲 Invite);
  people scan it → login/register → they join that list automatically.
- **Roles:** 👑 Owner · ⭐ Host (can edit, go live) · 👀 Viewer (watches live). Owner manages roles in 👥 Members.
- **Live:** every change appears on everyone's screen within ~1–2 s. 🔴 Go Live shows a LIVE badge,
  watcher count and a running "X updated Y" ticker.
- **Built for 500+ groups:** one-line rows, search, filters (invited / not invited per function), sort,
  📋 paste many lines or load a CSV (re-import updates existing names), ☑️ select many → change functions or delete.
- Table view, share summary, CSV export, print.

## Requirements
PHP 8.1+ with `pdo_sqlite` (enabled on almost every host). No MySQL needed —
data is stored in `data/wedding.sqlite`, created automatically.

## Run locally
```bash
PHP_CLI_SERVER_WORKERS=4 php -S localhost:8080 router.php
```
Open http://localhost:8080

## Deploy (cPanel / any Apache host)
1. Upload all files to `public_html` (or a subfolder).
2. Make sure the `data/` folder is writable by PHP (chmod 775).
3. `data/.htaccess` and `inc/.htaccess` block web access to the database and code.
   On Nginx, add: `location ~ ^/(data|inc)/ { deny all; }`
4. Use HTTPS so PINs are sent securely.

## Security
PINs are hashed (bcrypt), CSRF protection on every form, 5 wrong PINs lock the
account for 15 minutes, every user only sees their own groups.

## Live updates
Live sync uses lightweight polling of `api.php?a=sync` (every 1.5 s while live, 4 s otherwise;
paused when the tab is hidden). It works on any shared host — no WebSocket server needed.
The QR code is drawn in the browser with qrcodejs (loaded from cdnjs).

## Where data is stored (safe across deploys) 🗄️
The database is kept in a folder **next to** the app folder, not inside it:

```
public_html/            ← app files (safe to replace on every deploy)
wedding-cards-data/     ← database + backups (never touched by uploads)
```

So you can delete and re-upload the whole app folder on each update without losing anything.
Do **not** upload or delete `wedding-cards-data/`. Run `php tools/backup.php where` to see the exact path.
If the parent folder is not writable, the app falls back to `data/` inside the app — in that case
never overwrite `data/` when deploying. A database found in the old `data/` location is moved over automatically.

## Backups 🛟
Backups are automatic:

- **Daily:** the first visit each day saves a full copy to `data/backups/` (no cron job needed).
- **Before upgrades:** a copy is saved before the app changes the database structure.
- **Kept for 14 days**, and the newest 5 are always kept.
- The data folder (including backups) cannot be downloaded from the website.

Manage backups from the command line (on your Mac, or SSH / cPanel Terminal on the host):

```bash
php tools/backup.php            # back up right now
php tools/backup.php list       # see all backups with user/group counts
php tools/backup.php restore 3  # restore backup #3 (current data is backed up first)
```

Backups sit on the same disk as the app, so also download `wedding-cards-data/backups/`
to another place from time to time, e.g. weekly from cPanel File Manager.

Timezone for backup names is set in `inc/bootstrap.php` (`APP_TIMEZONE`, default Asia/Kolkata).
