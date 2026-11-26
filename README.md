# 💌 Smart Wedding Cards Calculator

Mobile-friendly PHP app to count wedding invitation cards and guests per function.

- Anyone can register with **name, mobile number and a 4–6 digit PIN**.
- Add member groups: `Fahad Friends | 20 | Manja Yes (0) | Sanchak Yes (5) | Shadi Yes (10) | Valima Yes (20)`
- **Each member group = 1 card.** Per function you see cards (groups invited) and guests (sum of counts).
- Card view + table view, search, share summary, CSV export, print.

## Requirements
PHP 8.1+ with `pdo_sqlite` (enabled on almost every host). No MySQL needed —
data is stored in `data/wedding.sqlite`, created automatically.

## Run locally
```bash
php -S localhost:8080 router.php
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
