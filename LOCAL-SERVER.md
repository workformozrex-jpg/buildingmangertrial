# Run The Corporate Canvas on your own computer or office server

This sets up everything on one computer with **Docker**:

| Part | What it does |
|------|--------------|
| `web` | Website + app (Nginx), on port **8080** |
| `app` | Laravel API (PHP 8.3) |
| `scheduler` | Automatic rent invoices at 06:00 and reminders at 06:30 every day |
| `db` | MySQL 8 database |
| `mailpit` | Catches emails while you test, so nobody gets a real email by mistake |
| `phpmyadmin` | Optional screen to look inside the database |

Your data (database, uploaded leases, IDs, bills, photos) is kept in Docker volumes, so it
survives restarts, rebuilds and updates.

---

## 1. What you need

- A computer that stays on during office hours: Windows 10/11, macOS, or Linux.
  4 GB RAM minimum (8 GB better) and about 10 GB of free disk space.
- **Docker Desktop** (Windows / Mac): <https://www.docker.com/products/docker-desktop/>.
  On Windows, accept the WSL 2 option during install and restart when it asks.
  On Linux, install Docker Engine and the Compose plugin instead.
- Internet for the first start (it downloads PHP, MySQL, Node and the Laravel packages).
- This project's code: download the ZIP from GitHub (**Code → Download ZIP**) and unzip it,
  or `git clone https://github.com/workformozrex-jpg/buildingmangertrial.git`.

## 2. Start it

**Windows:** open Docker Desktop and wait until it shows *Engine running*.
Then double-click **`start.bat`** in the project folder.

**Mac / Linux:** start Docker, then in a terminal in the project folder:

```bash
./start.sh
```

The first start takes 5–15 minutes. Later starts take a few seconds. The script:

1. creates `.env` from `.env.example` with new random database passwords,
2. builds and starts everything (`docker compose up -d --build`),
3. creates the database tables, the first logins and a sample building,
4. prints the addresses to open.

Open **http://localhost:8080**. The website is at the front. Click **Login**, or go to `/login`.

| Email | Password | Access |
|-------|----------|--------|
| `admin@example.com` | `password` | Admin |
| `accountant@example.com` | `password` | Accountant |
| `ca@example.com` | `password` | CA (read-only) |
| `tenant@example.com` | `password` | Tenant portal |

Each login is asked to choose a new password the first time it signs in. Before going live,
delete the sample logins and the sample building ("Sample Tower") from the app.

## 3. Open it from other computers and phones in the office

1. Find this computer's address on the office network:
   - Windows: `ipconfig` → *IPv4 Address*, e.g. `192.168.1.20`.
   - Mac: System Settings → Wi-Fi → Details. Linux: `hostname -I`.
2. On other devices on the same Wi-Fi or LAN, open `http://192.168.1.20:8080`.
3. **Windows firewall:** the first time, Windows may ask whether to allow Docker. Choose
   **Private networks**. If other computers can't connect, allow the port in an
   administrator PowerShell:
   ```powershell
   New-NetFirewallRule -DisplayName "Corporate Canvas 8080" -Direction Inbound -Protocol TCP -LocalPort 8080 -Action Allow -Profile Private
   ```
4. **Keep the address fixed:** in your Wi-Fi router, reserve the IP for this computer
   (often called *DHCP reservation* or *static lease*). Otherwise the address can change
   after a restart.
5. Put the same address in `.env` so links in emails work:
   ```dotenv
   FRONTEND_URL=http://192.168.1.20:8080
   ```
   Then run `start.bat` / `./start.sh` again.

To use port 80, so that people type just `http://192.168.1.20`: set `WEB_PORT=80` and
`FRONTEND_URL=http://192.168.1.20` in `.env`, then start again.

## 4. Emails

By default **no email leaves this computer**. Invoices, reminders and login details are caught
by Mailpit, which you can view at **http://localhost:8025**. Use this to test.

To send real emails, sign in as admin and open **Settings → Emails → Mail server**:

1. Email provider: **Titan / GoDaddy Professional Email** (for mail you read at
   `secureserver.titan.email` or `app.titan.email`). This fills in `smtp.titan.email`, port 465, SSL.
2. Email address and password: the same ones you use to sign in to webmail.
3. Sender name, for example *Corporate Canvas Accounts*.
4. **Send test email**, check the inbox, then tick **Send the app's emails through this mailbox** and **Save**.

If the test cannot connect, choose port **587** with **STARTTLS** (some networks block 465). EU-hosted
Titan accounts use `smtp0101.titan.email` (choose *Titan — EU-hosted*). The password is stored
encrypted with the app key; emails sent by the app do not show in webmail's Sent folder, so keep
**Send me a copy of every email** ticked to have a copy in your inbox.

You can also set the server in `.env` instead (used while the Settings mail server is off). For example, Gmail or Google Workspace with an
[app password](https://myaccount.google.com/apppasswords):

```dotenv
MAIL_HOST=smtp.gmail.com
MAIL_PORT=587
MAIL_SCHEME=smtp
MAIL_ENCRYPTION=tls
MAIL_USERNAME=accounts@yourdomain.com
MAIL_PASSWORD=your-16-letter-app-password
MAIL_FROM_ADDRESS=accounts@yourdomain.com
MAIL_FROM_NAME="The Corporate Canvas"
```

Then run `docker compose up -d` to apply the change.

## 5. Automatic invoices and reminders

The `scheduler` container runs them every day at 06:00 and 06:30 India time. They only run
while the computer and Docker are on. If the computer was off at 06:00, the invoices are
created at 06:00 the next day: each invoice checks its own invoice day, so none are skipped,
they are only a day late.

To run them now (for example after the computer was off):

```bash
docker compose exec app php artisan invoices:generate
docker compose exec app php artisan rent:reminders
```

## 6. Start automatically when the computer turns on

- **Docker Desktop:** Settings → General → tick **Start Docker Desktop when you sign in**.
- The containers are set to `restart: unless-stopped`, so they come back by themselves once
  Docker is running.
- On Windows, Docker Desktop starts only after someone signs in. For a dedicated office PC,
  turn on automatic sign-in, or use a Linux machine where Docker starts at boot.
- Also turn off sleep: Windows Settings → System → Power → *Sleep: Never* when plugged in.

## 7. Backups (do this)

```bash
backup.bat          # Windows
./backup.sh         # Mac / Linux
```

This saves to `backups/<date-time>/`:

- `database.sql` (or `.sql.gz`): all records.
- `files.tar.gz`: uploaded leases, IDs, bills, office photos, **and the app key**. Without
  the app key, the encrypted ID numbers can't be read, so always keep both files together.

Copy the `backups` folder to another drive, Google Drive or OneDrive regularly. On Windows you
can run `backup.bat` every night with **Task Scheduler** → Create Basic Task → Daily → Start a
program → `backup.bat`, with *Start in* set to the project folder.

**Restore** (this replaces everything currently in the app):

```bash
restore.bat backups\2026-12-08_1900        # Windows
./restore.sh backups/2026-12-08_1900       # Mac / Linux
```

## 8. Update to a new version

Download the new code, or `git pull`, into the same folder. Keep your `.env` file. Then run
`start.bat` / `./start.sh` again. It rebuilds the app and applies any database changes; your
data stays.

## 9. Useful commands

Run these in the project folder.

| Task | Command |
|------|---------|
| Is everything running? | `docker compose ps` |
| Stop (data is kept) | `docker compose stop` |
| Start again | `docker compose start` |
| See errors | `docker compose logs -f app` (or `web`, `scheduler`, `db`) |
| Laravel log files | `docker compose exec app ls storage/logs` |
| Database screen | `docker compose --profile tools up -d`, then http://localhost:8081 (log in with `canvas` and `DB_PASSWORD` from `.env`) |
| Reset an admin password | `docker compose exec app php artisan tinker --execute="App\Models\User::where('email','admin@example.com')->update(['password'=>bcrypt('NewPass123'),'must_change_password'=>true]);"` |
| **Delete everything** (all data!) | `docker compose down -v` |

## 10. Problems

- **"port is already allocated"**: something else uses port 8080. Set `WEB_PORT=8090` (and
  `FRONTEND_URL`) in `.env` and start again. For Mailpit, set `MAILPIT_PORT`.
- **The page says 502 Bad Gateway**: the API is still starting or failed. Check with
  `docker compose logs app`. On the first start, wait a minute for the database.
- **Changed the database passwords in `.env` after the first start**: MySQL keeps the
  passwords it was created with. Put the old ones back, or delete the database and start
  over with `docker compose down -v` (this deletes all data).
- **Office photos don't show on the website**: check that the photos were uploaded in the
  app (Office → Photos) and that the office is marked *Show on website*.

## Reaching the app from outside the office

Don't open the port on your router to the internet. If you need access from outside the
office, use a private network tool such as **Tailscale** (free for small teams), or move to
a hosted server with HTTPS. The README section *Self-hosting on a server* covers that.
