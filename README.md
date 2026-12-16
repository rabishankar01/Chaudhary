# Digital Public Library & Book Exchange System

A college-project web app: share, donate, borrow and exchange books, with built-in chat, notifications, WhatsApp click-to-chat and an admin panel.
**Stack:** PHP 8 · MySQL/MariaDB · HTML/CSS/JavaScript · PHP sessions. No paid services, no Composer, no frameworks.

## Run it on your computer (XAMPP / WAMP / Laragon)
1. Copy this folder into `htdocs` (XAMPP) or `www`. Start **Apache** and **MySQL**.
2. Open phpMyAdmin → **Import** → choose `schema.sql` (creates the `digital_library` database).
3. Edit `config/config.php`: DB password and, if the folder is not the web root, `base_url` (e.g. `/digital-library`).
4. Create your first super administrator (terminal in the project folder):
   `php install.php "Your Name" you@example.com "YourPassword123"` — then delete `install.php`.
5. Visit `http://localhost/digital-library/`. Register users; with `dev_mode => true` the verification / reset links are shown on screen (no mail server needed).
6. Make sure `uploads/` and `cache/` are writable. Enable the PHP extensions `gd`, `fileinfo`, `mbstring`, `pdo_mysql` (all on by default in XAMPP).

Quick test without Apache: `php -S localhost:8080` in the project folder. Automated check: `python3 tests/smoke_test.py http://localhost:8080` (needs `pip install requests pillow` and the `mysql` CLI).

## Pages
| Page | Purpose |
|---|---|
| `index.php`, `register.php`, `login.php`, `verify.php`, `forgot.php`, `reset.php` | public + authentication |
| `dashboard.php` | personal stats, notifications, new books |
| `explore.php`, `details.php` | search / filters / pagination, book page, WhatsApp, report |
| `upload.php`, `library.php` | create / edit / delete listings (cover preview + progress bar, optional PDF/EPUB) |
| `requests.php?type=borrow\|donate\|exchange` | whole request workflow for owners and requesters |
| `actions.php` | all state-changing actions (transactions, permission checks) |
| `messages.php` + `api/chat.php` | chat |
| `notifications.php` + `api/notifications.php` | notification history + bell dropdown |
| `profile.php` | profile, avatar, password |
| `admin/index.php` | statistics, users, books, reports, activity, categories, settings, audit log |

## How the main features work
* **Borrow:** request → owner *accepts* (book becomes `reserved`, rival pending requests are auto-declined) → owner *marks handed over* (`borrowed`, due date = today + loan days) → borrower *I returned it* → owner *confirms return* (book `available`). Overdue is shown on the requests page; a reminder notification is created 2 days before the due date.
* **Race conditions:** acceptance runs inside a DB transaction with `SELECT … FOR UPDATE` on the book rows, so two simultaneous accepts cannot both win (covered by the smoke test).
* **Donate:** request → accept (reserved) → owner *marks as donated* (`donated`, history kept).
* **Exchange:** requester offers one of their own available books → accept reserves **both** books → each side confirms → ownership is swapped and both books become available again.
* **Chat:** one conversation per pair of users (never duplicated). “Message owner” opens it with the book attached; the book card (cover, title, author, condition, status, type, link) is shown inside the message. Text + image messages, timestamps, ✓/✓✓ read marks, unread badge in the sidebar, online/offline (active in the last 3 minutes), older-message paging, polling every 3 s.
* **WhatsApp:** a green “Connect on WhatsApp” button on book cards, the book page and the requests page (owner and requester can reach each other). It opens `https://wa.me/<phone>?text=<prefilled message with the book title>`; nothing is sent automatically. Admin can switch it off globally; owners can hide it per listing.
* **Caching:** categories, settings and public statistics are cached in `cache/*.json` and cleared whenever a book is uploaded, edited, deleted, borrowed, returned or exchanged. **Book availability is never cached** (listings are read live) so a borrowed book cannot show as available. Cover images are recompressed to ≤900 px JPEG, lazy-loaded and browser-cached via `.htaccess`. Private data (messages, notifications) is sent with `Cache-Control: private, no-store`.
* **Security:** prepared statements everywhere, `password_hash`, CSRF token on every POST (and chat API), output escaping with `e()`, tags stripped from user text, session regeneration on login, HttpOnly + SameSite cookies, login rate limit (8 failures / 10 min / IP), chat send limit (30/min), upload validation by real MIME type + GD re-encoding, `uploads/` blocks script execution, PDF/EPUB served only through `download.php` for logged-in users, role checks on every admin page/action, audit log for admin actions.

## About your existing chat app
You asked to build from scratch, so the chat here is native (`conversations` + `messages` tables). To merge your old chat later, map its users to `users.id`, import its messages into `messages`, and keep `api/chat.php` as the single backend.

## Honest limits (good to mention in your viva)
* Chat uses AJAX polling, not WebSockets (simplest for free PHP hosting).
* One `requests` table with a `type` column covers borrow / donation / exchange instead of three tables.
* Phone numbers are not verified by SMS; WhatsApp uses the number the owner typed in their profile.
* Emails use PHP `mail()`; on localhost use `dev_mode` links. For real email configure SMTP (e.g. PHPMailer + Gmail app password).
* Set `dev_mode` to `false` and use HTTPS before putting it on the internet.
