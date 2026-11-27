# 💌 Smart Wedding Cards Calculator

Mobile-friendly PHP app to count wedding invitation cards and guests per function.

- Anyone can register with **name, mobile number and a 4–6 digit PIN**.
- Add member groups: `Fahad Friends | 20 | Manja Yes (0) | Sanchak Yes (5) | Shadi Yes (10) | Valima Yes (20)`
- **Each member group = 1 card** by default; set 💌 Cards in the group popup when one group needs more. Per function you see cards (cards of the groups invited) and guests (sum of counts).
- **Shared lists + QR invite:** every account owns a list. Hosts show a QR code (📲 Invite);
  people scan it → login/register → they join that list automatically.
- **Permissions:** the 👑 Owner decides, per member, who can ✏️ add / edit groups, 🖨️ print & export CSV and
  🔴 go live (☰ Menu → 👥 Members & Permissions). Everyone else watches live. New members start with none.
- **Live:** every change appears on everyone's screen within ~1–2 s. 🔴 Go Live shows a LIVE badge,
  watcher count and a running "X updated Y" ticker.
  While live, the host's open Add / Edit popup is shown on every watcher's screen as they type.
- **Built for 500+ groups:** one-line rows, search, filters (invited / not invited per function), sort,
  📋 paste many lines or load a CSV (re-import updates existing names), ☑️ select many → change functions or delete.
- Table view, share summary, CSV export, print.

## 🖨️ Printed cards vs 📱 Digital invites
The shop is split in two (big switch at the top of both pages):
- **Printed Cards** (`shop`): each design has a format — flat, folded (book), **gatefold** (two doors) or **box** —
  plus finishing badges (gold foil, laser-cut, metal name plate, envelope…). Every card can be **turned all the way
  round in 3D**, opened, zoomed into, and its matching envelope shown; the gold foil catches the light as it turns.
  The 3D model updates live as the customer types their wording.
  Admins can add **real photos** (labelled: cover, inside, envelope…) and a **360° photo spin** (24–36 turntable
  photos named 01.jpg, 02.jpg …; upload in batches of 20 if the host limits uploads) in Admin → Catalog.
- **Digital Invites** (`digital`): nine animated templates with live demos (`invite?demo=pearl` …). Guests tap a
  wax seal, doors swing open to a music box and falling petals, they scratch to reveal the date, see a live
  countdown, the programme timeline with maps & add-to-calendar, dress code / travel / stay / gifts, photos and RSVP —
  in English, اردو or हिन्दी. The editor has a full-screen preview before publishing.

## ✍️ Edit right on the card (`details`)
No form: the user taps any line of the live card and types. Dates and dinner times open a picker, the Hijri date fills
itself (±1 day fix), Enter jumps to the next line, each line offers smart suggestions, and ↶ Undo is always there.
Bride / groom side and **English / اردو** are one tap — switching swaps the wording that was left as suggested.
Everything saves to the account as you type, and the same wording is shown live on every design.
**Ready cards** (Nikah and Vidai, English and Urdu) fill the whole card in one tap. Two matching printed designs:
**Noor Ivory** (Allah calligraphy, line roses, wildflower, ornate Valima box) and **Gulab Mint** (الله medallion,
white roses, maroon tulip scrolls, boxed title).

## 🛍️ Card shop, free e-invites & Super Admin
- **Card shop** (`shop.php`, open to everyone): browse designs by function / style, search, sort.
  Open a design → type names → **✨ Smart wording** writes the invitation (Islamic, Hindu, Christian, Sikh,
  Modern, Formal; 🎲 for another version) → **live preview** as you type → try other colours →
  choose quantity (bulk prices drop automatically; **🧮 Use my guest list** fills the exact card count) →
  delivery details → order. No online payment: you confirm price & proof on WhatsApp.
- **My Orders** (`orders.php`): status timeline (placed → confirmed → proof → printing → shipped → delivered),
  your message from the team, cancel while not yet confirmed.
- **Free online invitation** (`einvite.php`): same editor, publish free, share on WhatsApp / link / QR.
  Guests get a page with an envelope opening, countdown, map, add-to-calendar and **RSVP**; you see replies and guest totals.
- **🛡️ Master Super Admin** (`admin.php`): overview (users, lists, orders, revenue, e-invites, RSVPs, 14-day chart),
  users (search, **👁️ View as** — see the app exactly as that user does, read-only and invisible to them —
  block / unblock, make admin, set a new PIN), orders (status, final price, note to customer, CSV export),
  **catalog listing** (add / edit / hide designs: price, MRP, min qty, bulk prices, paper, size, photo, bestseller),
  e-invites (disable abusive ones) and an **audit log** of every admin action, including each View as.

**Make yourself super admin** (once, after registering in the app):
```bash
php tools/admin.php grant 98XXXXXXXX
```
`php tools/admin.php list` shows admins; after that you can promote others from the admin panel.
Uploaded design photos are kept in `wedding-cards-data/uploads/` (outside the app folder, like backups).

## Requirements
- PHP 8.1+ with `pdo_mysql` (enabled on almost every host)
- MySQL 5.7+ or MariaDB 10.3+

## Deploy (cPanel / any host)
1. **cPanel → MySQL Databases:** create a database and a user, then **add the user to the database
   with All Privileges**.
2. Upload all app files to `public_html` (or a subfolder).
3. Open your site — you'll see **Database Setup**. Enter the database name, user and password
   (host is usually `localhost`). The app creates its tables and you're done.
   - If an old SQLite database from the earlier version is found, it is imported automatically.
4. Use HTTPS so PINs are sent securely.

**Updating later:** just upload the new files over the old ones (or replace the app folder).
Your data lives in MySQL and is never touched by uploads.

## Run locally (Mac)
```bash
brew services start mariadb
mariadb -u root -e "CREATE DATABASE wedding_cards CHARACTER SET utf8mb4; CREATE USER 'wedding'@'localhost' IDENTIFIED BY 'choose-a-password'; GRANT ALL ON wedding_cards.* TO 'wedding'@'localhost';"
PHP_CLI_SERVER_WORKERS=4 php -S localhost:8080 router.php
```
Open http://localhost:8080 and complete Database Setup with those details.

## Security
PINs are hashed (bcrypt), CSRF protection on every form, 5 wrong PINs lock the
account for 15 minutes, every user only sees their own groups.

## Live updates
Live sync uses lightweight polling of `api.php?a=sync` (every 1.5 s while live, 4 s otherwise;
paused when the tab is hidden). It works on any shared host — no WebSocket server needed.
The QR code is drawn in the browser with qrcodejs (loaded from cdnjs).

## Where data is stored 🗄️
| What | Where | Touched by uploads? |
|---|---|---|
| All app data (users, lists, groups) | **MySQL database** | Never |
| Database settings | `wedding-cards-config.php` **next to** the app folder (or `config.php` inside it if the parent folder isn't writable) | No (outside the app folder) |
| Backups | `wedding-cards-data/backups/` next to the app folder | No |

```
public_html/                ← app files (safe to replace on every deploy)
wedding-cards-config.php    ← MySQL settings, written by setup
wedding-cards-data/backups/ ← daily backups
```

Run `php tools/backup.php where` to see the exact locations. Setup is locked once settings exist;
to change the database, delete the settings file and open the site again.
If MySQL is ever unreachable, visitors see a friendly "your data is safe" page instead of an error.

## Backups 🛟
- **Daily:** the first visit each day saves a full compressed copy (`.sql.gz`) — no cron job needed.
- **Kept for 14 days**, and the newest 5 are always kept.
- Backups cannot be downloaded from the website.

Manage backups from the command line (on your Mac, or SSH / cPanel Terminal on the host):

```bash
php tools/backup.php            # back up right now
php tools/backup.php list       # see all backups with user/group counts
php tools/backup.php restore 3  # restore backup #3 (current data is backed up first, all-or-nothing)
php tools/backup.php where      # show database, settings and backup locations
```

Most hosts also back up MySQL themselves (cPanel → Backup), and you can export the database
any time from **phpMyAdmin → Export**. Keep a copy somewhere else from time to time.

Timezone is set in `inc/bootstrap.php` (`APP_TIMEZONE`, default Asia/Kolkata).
