# The Corporate Canvas — Laravel + React + MySQL

*Your Perfect Workspace.* Office building management: buildings, tenants, rent, invoices and maintenance.

A web app to manage office buildings: buildings → offices → tenants, rent and electricity records,
security deposits, lease documents, automatic monthly rent invoices with reminders, maintenance
expenses with tags, a vendor / employee directory with ID uploads, and a dashboard.

The project has two parts in one frontend:

- **Public website** — `/` Home, `/offices` Available offices (live from the app, with photos), `/offices/:id`, `/about`, `/contact`. **Login** in the header goes to `/login`.
- **The app** — `/login`, then `/dashboard` for staff or `/portal` for tenants.

```
building-manager/
├── database/schema.sql      MySQL 8 schema (same tables as the Laravel migrations)
├── backend/                 Laravel 11 API (files to copy into a fresh Laravel project)
└── frontend/                React 18 + Vite single-page app
```

---


> **Quickest way to run it on your own computer or office server:** see [LOCAL-SERVER.md](LOCAL-SERVER.md).
> Install Docker Desktop, then double-click `start.bat` (Windows) or run `./start.sh` (Mac/Linux).
> It sets up MySQL, the Laravel API, the daily invoice scheduler, the website and app on `http://localhost:8080`,
> plus a test mailbox and backup/restore scripts. The manual steps below are for setting it up without Docker.

## Automated tests

Run `bash tests/run.sh` for the build, PHPUnit, JavaScript and Chromium checks. See [TESTING.md](TESTING.md) for setup, individual suites and the isolated database.

## 1. Requirements

- PHP 8.2+ with `pdo_mysql`, `mbstring`, `gd` (for PDF), `zip` (for the Word rent agreement), `fileinfo`
- Composer 2
- MySQL 8 (or MariaDB 10.6+)
- Node.js 18+ and npm

## 2. Backend (Laravel API)

```bash
# 1. Create a fresh Laravel 11 project next to this folder
composer create-project laravel/laravel bm-api "^11.0"
cd bm-api

# 2. Add API token auth (Sanctum) and the PDF library
php artisan install:api          # answer "no" if it asks to run migrations now
composer require barryvdh/laravel-dompdf phpoffice/phpword

# 3. Copy this project's backend files over it (overwrite when asked)
cp -r ../building-manager/backend/* .
```

Edit `.env`:

```dotenv
APP_NAME="The Corporate Canvas"
APP_TIMEZONE=Asia/Kolkata

DB_CONNECTION=mysql
DB_HOST=127.0.0.1
DB_PORT=3306
DB_DATABASE=building_manager
DB_USERNAME=root
DB_PASSWORD=your_password

# Invoices and reminders are emailed. Use "log" while testing (emails go to storage/logs/laravel.log).
MAIL_MAILER=smtp
MAIL_HOST=smtp.gmail.com
MAIL_PORT=587
MAIL_USERNAME=you@yourdomain.com
MAIL_PASSWORD=app_password
MAIL_ENCRYPTION=tls
MAIL_FROM_ADDRESS=accounts@yourdomain.com
MAIL_FROM_NAME="Your Company"
```

Create the database and tables:

```bash
mysql -u root -p -e "CREATE DATABASE building_manager CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci"
php artisan migrate --seed
php artisan storage:link         # makes uploaded office photos visible to the website
php artisan serve                # API on http://127.0.0.1:8000
```

`--seed` creates the admin login, 16 default expense tags and one **sample building**
(“Sample Tower”) with a tenant, a vendor and an employee so the screens are not empty.
Delete the sample building's tenant and offices from the app before going live, or run
`php artisan migrate:fresh` and seed only the admin by removing the sample block from `DatabaseSeeder.php`.

> **Migrations or schema.sql?** Use the migrations (above). `database/schema.sql` is the same
> structure in plain SQL, for review or for setting the database up by hand; don't use both.
> It creates the same admin login.

**Logins created by `--seed`** (each must choose a new password at first sign-in):

| Email | Password | Access |
|-------|----------|--------|
| `admin@example.com` | `password` | Admin |
| `accountant@example.com` | `password` | Accountant |
| `ca@example.com` | `password` | CA (read-only) |
| `tenant@example.com` | `password` | Tenant portal for the sample tenant |

Delete the sample logins (Settings → Logins & access) before going live.

Add to `.env`:

```dotenv
FRONTEND_URL=https://thecorporatecanvas.com   # where the website + app are served (used in emailed links)
APP_URL=https://api.thecorporatecanvas.com    # the API's own address (used in office photo links)
WEBSITE_SHOW_RENT=false                       # true = show asking rent on the website
WEBSITE_STATUSES=available                    # add ,in_process to also list "Available soon" offices
```

### Automatic invoices and reminders

Three scheduled jobs run every day (see `routes/console.php`; times and days are changed in Settings → Emails):

| Time  | Command                     | What it does |
|-------|-----------------------------|--------------|
| 06:00 | `php artisan invoices:generate` | Creates the month's rent invoice for every active lease whose invoice day has arrived (pro-rata for part months, escalation applied, unpaid electricity added). Never invoices a lease twice for one month. Emails it if the building has auto-send on, otherwise keeps it as a Draft. |
| 06:30 | `php artisan rent:reminders`    | Marks overdue invoices, then emails tenants 5 days and 1 day before the due date, on the due date, and 1, 7 and 15 days after the grace period (managers copied at 15 days). Each reminder is sent once. |
| 07:00 | `php artisan lease:notices`     | Rent increase intimations and lease-ending renewal notices, by default 60 days before the escalation date / lease end. |

On the server add **one** cron entry so Laravel's scheduler runs:

```cron
* * * * * cd /path/to/bm-api && php artisan schedule:run >> /dev/null 2>&1
```

To test without waiting: `php artisan invoices:generate --date=2027-01-01`, or click
**Run invoice generation now** on the dashboard (admin / accountant).

## 3. Website + app frontend (React)

Website text and contact details (phone, WhatsApp, email, address, locations, features, amenities) are in
`frontend/src/site/siteConfig.js` — edit them there.

```bash
cd building-manager/frontend
npm install
npm run dev                      # http://localhost:5173  (calls the API through /api)
```

For production:

```bash
cp .env.example .env             # set VITE_API_URL=https://api.yourdomain.com/api
npm run build                    # static files in dist/ — serve with nginx / Apache
```

### Putting the website and app online on your own server

The website, the app and the API all run on **one server under one domain** (no Vercel or other host needed):

- `https://thecorporatecanvas.com/` → the website and app (the built React files)
- `https://thecorporatecanvas.com/api/...` → the Laravel API
- `https://thecorporatecanvas.com/storage/...` → uploaded office photos

1. On the server (Ubuntu with PHP 8.2, MySQL 8, Nginx, Node 18), set up the API as in step 2 above, in `/var/www/bm-api`.
   In its `.env` set `APP_URL=https://thecorporatecanvas.com` and `FRONTEND_URL=https://thecorporatecanvas.com`.
2. Build the website and app: `cd frontend && npm install && npm run build` (leave `VITE_API_URL` empty), then copy `frontend/dist` to `/var/www/bm-site`.
3. Use this Nginx site config (then add HTTPS with `sudo certbot --nginx`):

```nginx
server {
    listen 80;
    server_name thecorporatecanvas.com www.thecorporatecanvas.com;
    client_max_body_size 25M;            # photo and document uploads

    # Laravel API and uploaded files
    location ~ ^/(api|storage|up)(/|$) {
        root /var/www/bm-api/public;
        try_files $uri /index.php?$query_string;
    }
    location ~ \.php$ {
        root /var/www/bm-api/public;
        include fastcgi_params;
        fastcgi_param SCRIPT_FILENAME $realpath_root$fastcgi_script_name;
        fastcgi_pass unix:/run/php/php8.2-fpm.sock;
    }

    # Website + app (every other address loads the React page)
    location / {
        root /var/www/bm-site;
        try_files $uri /index.html;
    }
}
```

4. Point your domain's DNS to the server. Because everything is on one domain, no CORS setup is needed.

To update later: `git pull`, `php artisan migrate`, then rebuild the frontend (step 2). Serve `dist/` with a fallback to `index.html`
so page refreshes work (nginx: `try_files $uri /index.html;`).

---

## 4. What's in the app

| Area | Features |
|------|----------|
| **Buildings** | Add / edit buildings (parent record). Each shows offices available / occupied / in process, occupancy %, monthly rent roll, outstanding rent, maintenance spend. Building documents (tax, insurance, NOC). |
| **Offices** | Unit, floor, area, rent, ₹/sq ft, CAM, meter no. Status: Available, In process, Occupied, Notice period, Under maintenance — changed from the list, with full history. List view and colour-coded floor view. |
| **Tenants** | Profile + lease (dates, rent, CAM, GST, due day, invoice day, grace days, escalation, TDS, lock-in, notice). Rent records ledger with payments, electricity bills (readings × rate), security deposit with deductions and refund, lease document uploads, next rent date with reminder button. |
| **Invoices** | Auto-generated monthly, numbered `CODE/2026-27/0001` (restarts every April). GST split CGST/SGST or IGST. PDF with amount in words and bank details. Draft → Sent → Partly paid / Paid / Overdue → Cancelled. Record payments (with TDS), one-off invoices, reminders. |
| **Maintenance** | Bills with multiple tags, vendor (who did the work), office, GST, bills uploaded. Pay a bill in full or in **parts** — each payment says who paid it: a building bank account, or a partner from their own pocket (it goes on that partner's ledger). Status Unpaid / Partly paid / Paid, with the amount still due. Filter by tag / date / building; totals by tag. Tags editable in Settings. |
| **Company profile** | Settings → **Company profile**: legal name, registered office, GSTIN, state code, PAN, CIN, UDYAM, bank details, stamp/signature image, invoice prefix and the last invoice number used this financial year, who signs the invoice email, and the authorised signatories for rent agreements. |
| **Invoice format** | Tax invoice in the company's format (as in Tally): company and buyer blocks, invoice no. and date, particulars (e.g. “Rent A 22 / Ground Floor Office No. 1 / Rent for the Period / From 01.12.2026 To 31.12.2026”), HSN/SAC, CGST + SGST (or IGST) lines, amount in words, HSN-wise tax summary, tax in words, PAN, declaration, bank details, stamp and “Authorised Signatory”. One number series for all buildings: **Inv/26-27/12/061** (financial year / month / running number, restarting every April). |
| **Electricity invoice** | Electricity is billed on its **own tax invoice** with GST (default 18%, set per building), raised in the monthly run together with the rent invoice — or any time with **Raise electricity invoice now** on the tenant's Electricity tab. Bills are never below the lease's minimum monthly electricity charge. |
| **Invoice email** | One email per tenant with all invoices issued together, in the company's wording: subject “Rent Invoice for December 2026 & Electricity Invoice for November 2026”, payment / screenshot / TDS-certificate request, disclaimer and signature (“Warm Regards, Mahak (Account Department) CORPORATE CANVAS PRIVATE LIMITED”), each invoice attached as a PDF. |
| **Rent agreement** | **Rent agreement (Word)** on the tenant page downloads the company's agreement (`backend/resources/templates/rent_agreement.docx`) filled with the tenant, offices, rent and words, deposit and token, lease period, lock-in, notice, escalation, electricity rate and minimum, head-lease details of the building and the company's signatories. Anything not entered yet is left as a blank line. Print, sign, notarise, and upload the scan as **Signed / notarised rent agreement**. Tenants without it are marked **Agreement pending** (tenant list filter, tenant page, dashboard). To change the wording, edit the .docx and keep the `${PLACEHOLDERS}`. |
| **Formats** | Settings → **Emails** holds the email formats (invoice email, three rent reminders, rent increase intimation, lease renewal notice, login details); Settings → **Invoice & agreement formats** holds the fixed **invoice texts** (titles, declaration, optional terms, footer — with **See sample PDF**) and the **rent agreement**. Emails use `{{placeholders}}` (click a chip to insert it) with a live preview using sample details; **Use original wording** restores the default. For the rent agreement: **Download template**, change the wording in Word keeping the `${PLACEHOLDERS}`, then **Upload new template** — unknown placeholders are rejected, and **Use original** goes back to the built-in one. Saved in the `settings` table (`templates`) and `storage/app/templates/rent_agreement.docx`. |
| **Emails** | Settings → **Emails** (separate tab): the **schedule** (time invoices are created, whether they are emailed straight away; reminder days before the due date, on the due date and after the grace period; when managers are copied; rent increase intimation and lease-ending renewal notice — default **60 days (2 months) before**; renewal increase % for leases without escalation), every **email format** with when it goes out, the **rent increase and renewal notices coming up** (preview & send now), and the **log of every email** with **Send again**. A tenant's page has an **Emails** tab: email the latest invoice again, send a reminder, send the rent increase intimation or renewal notice (preview first), and that tenant's email history. Invoices have **Email again**. The daily job `lease:notices` sends the notices; each is sent once per escalation / lease end. |
| **Mail server** | Settings → Emails → **Mail server** (admin): choose the provider (Titan / GoDaddy Professional Email, GoDaddy Workspace, Microsoft 365, Gmail, or other), enter the mailbox and password, **Send test email**, then turn it on. Overrides the `MAIL_*` values in `.env`; the password is stored encrypted. Optional Reply-To and a copy of every email to yourself. |
| **Handover inventory** | Each tenant has a **Handover inventory** tab: handover date and a list of items (item, quantity, condition, remarks), with one-tap common items (ACs, workstations, chairs, lights, keys, access cards…). The list prints as **Annexure-A – Handover Inventory** in the rent agreement (8 blank numbered rows until items are entered). A custom agreement template keeps the table by putting `${INV_NO}`, `${INV_ITEM}`, `${INV_QTY}`, `${INV_COND}` and `${INV_REMARKS}` in one table row. |
| **Rent agreement generator** | A branded public page at `/rent-agreement-generator.html` (from `frontend/public`), linked from the website menu, the home page hero and a band below it, and the footer. Fill in the lessee, premises, rent, deposit and dates, list the handover inventory (any number of rows, with one-tap common items), and download the Word agreement with Annexure-A. Works in the browser; drafts are kept in the browser and can be saved / loaded as .json. |
| **Our companies** | Settings → **Companies** (admin): several company profiles, each with its own legal name, address, GSTIN, PAN, bank, stamp, logo, signatories and **its own invoice number series**. Each building is **owned by** one company (building form, or tick buildings on the company). Its invoices, invoice emails, reminders, notices and rent agreements are in that company's name. Invoices remember the company that issued them, so moving a building later does not change old invoices. The single company profile from earlier versions becomes the first (default) company. |
| **Expense approval** | Every expense lodged by a manager or accountant waits for an **admin to approve** it. The list shows who lodged it and when, and who approved (or rejected, with the reason) and when. Until approved it is not counted in totals, ledgers or reports and cannot be paid; a payment entered when lodging is recorded on approval. An admin's own entries are approved at once with their name and time. Approved expenses can be changed or deleted by an admin only. |
| **Part payments** | Every rent / electricity invoice, maintenance bill and deposit shows **"₹X paid in N parts · last dd-mm-yyyy"** under its status. Click it for the full history: date paid, amount, TDS, mode and reference, received into / paid from, **who entered it and when**, and what was still due after each part. |
| **First month pro-rata** | When a lease starts mid-month, the first invoice is monthly rent ÷ days in that month × days occupied (e.g. ₹300 ÷ 30 = ₹10 a day × 19 days = ₹190 from 12 Nov), with the working printed on the invoice line; full rent from the 1st of the next month. The tenant's Lease terms show the same calculation. |
| **Invoice numbers & email status** | Invoice numbers are unique **within each company** (each GSTIN keeps its own series), so two companies may both have `Inv/26-27/12/001`. Issuing and emailing are separate: an invoice is **Issued** (it has its number and is due) even if the email fails; the invoice list then shows **Email failed** with **Retry email**, which re-sends without raising a new invoice. |
| **Tenant contacts** | A main contact (invoices go to their email) plus any number of other contact persons (**+ Add contact person**: name, designation, phone, email). Tick **Copy on invoices** to send them a copy of invoices and reminders. |
| **Part payments** | Rent invoices, electricity bills, maintenance bills and security deposits can all be paid in parts — two, three or more times — each with its date, mode and reference (rent, electricity and bills also record which bank account or partner got or paid the money). Statuses: Unpaid / Partly paid / Paid, with what is still due. Electricity still due goes on the next rent invoice. |
| **Amounts** | Every money field takes whole rupees only, never negative (no paise, no minus sign), checked in the form and again on the server. Partner adjustments choose a direction instead of a minus sign. |
| **Vendor profile** | Vendors → a vendor → **Bills & work**: every bill from every building, the work done, total billed, paid and still to pay, split by building, and who paid each bill. Pay or pay the rest from there. |
| **Vendors & employees** | Carpenter, electrician, plumber etc. and staff, with phone, buildings served, rates, AMC dates, shift, salary (admin / accountant only), ID proof uploads (ID numbers encrypted and shown masked). |
| **Dashboard** | Outstanding, due in 7 days, collected this month, occupancy, maintenance, deposits held; upcoming rent grouped Overdue / Today / 7 days / 30 days; invoice list; 12-month collections chart; spend by tag; leases ending in 90 days; AMCs and documents expiring. |
| **Logins & roles** | See the table below. Admin creates logins under Settings → Logins & access, or from a tenant's **Portal login** tab. Passwords can be generated automatically, shown once, and emailed; new logins must choose their own password at first sign-in. Logins can be switched off or reset (signs the person out everywhere). |
| **Reports** | GST summary by month (taxable, CGST, SGST, IGST), collections and TDS, expenses; CSV downloads of the sales register, receipts & TDS and expenses for the CA (open in Excel, import into Tally). Defaults to the current financial year. |
| **Website & office photos** | Each office has **Photos** in the app (Buildings → building → Offices): upload up to 20 photos, set the cover, add captions. Offices marked **Available** with "Show on website" ticked appear on the website's Available offices page with their photos, type, area, seats, floor, furnishing, parking, amenities and description. When an office is let, it disappears from the website automatically. Enquiry buttons open WhatsApp, phone or email with the office details filled in. |
| **Companies** | A client with offices in several buildings is one **company** with one tenant record per building (each building keeps issuing its own GST invoices). The company page shows every premises, combined rent, outstanding and deposits, one statement of all invoices and payments, and its portal logins. Tenants list and Invoices can be filtered by company. A **company portal login** sees all premises, with a switcher. |
| **Move to another building** | On a tenant's page: pick the new building, offices and move date. The old lease ends the day before (last invoice pro-rata, offices back to Available), a new tenant record starts in the new building, the deposit is transferred (less any deductions), refunded or left, and the portal login moves across. Both records are grouped under the same company, so the full history stays together. If the old office's full-month invoice was already raised, you're told which one to cancel or adjust. |
| **Partners & ledgers** | Each building has **partners** with their **share %** (must add up to 100%) and one or more **company bank accounts** (Buildings → building → **Partners & ledger**). When you record rent, choose **Received into**: a company bank account, or a partner who took it personally. When you record an expense, choose **Paid from**: a bank account, or a partner who paid from their own pocket. **Building ledger**: every rupee in and out with the bank account or partner it went through, rent received, expenses, net profit, bank balances, and money not yet split. **Split profit**: pick a period, the app works out rent received minus expenses (editable, e.g. for GST still to pay), splits it by share and posts each partner's share to their ledger. Record **payouts** to partners and money **paid in** by partners. **Partner profile** (Partners page): details, share in each building, and a ledger with running balance — positive means the building owes the partner, negative means the partner holds building money. |
| **Tenant portal** | A tenant signs in and sees only their own invoices (view / download PDF), payments, electricity bills, deposit, lease documents and lease terms, plus how to pay. Draft invoices stay hidden until issued. |

### Who can do what

| | Admin | Manager (sub-admin) | Accountant | CA | Tenant |
|---|:-:|:-:|:-:|:-:|:-:|
| Buildings it can see | All | Assigned only | All | All | Own lease only |
| Add / edit buildings, tags | ✓ | | | | |
| Offices, tenants, leases, electricity, vendors | ✓ | ✓ | | | |
| Invoices, payments, deposits, expenses, uploads | ✓ | ✓ | ✓ | | |
| Cancel invoices, delete payments, run invoicing | ✓ | | ✓ | | |
| View everything (dashboard, ledgers, invoices) | ✓ | ✓ | ✓ | ✓ (read-only) | |
| Reports & CSV downloads | ✓ | ✓ (own buildings) | ✓ | ✓ | |
| Salaries & bank details | ✓ | | ✓ | ✓ | |
| Partner & building ledgers (view) | ✓ | | ✓ | ✓ | |
| Partner payouts, paid in, profit splits | ✓ | | ✓ | | |
| Partners, shares, bank accounts (set up) | ✓ | | | | |
| Create / reset logins | ✓ | | | | |
| Own portal: invoices, payments, deposit, documents | | | | | ✓ |

Every rule is checked by the API, not just hidden in the screens.

## 5. API overview

All under `/api`, token auth (`Authorization: Bearer <token>` from `POST /api/login`).

```
POST   /login                         GET  /me                POST /logout      POST /me/password
GET    /portal                        GET  /portal/invoices/{id}/pdf   GET /portal/documents/{id}/download   (tenant logins)
GET    /reports/gst-summary?from=&to=&building_id=   GET /reports/invoices.csv | payments.csv | expenses.csv
GET    /public/offices   GET /public/offices/{id}     (no login — the website's available offices)
GET|POST /offices/{id}/photos (multipart photos[])   PUT|DELETE /office-photos/{id}  (make_cover, caption)
GET    /dashboard?building_id=
GET    /buildings                     POST /buildings         GET|PUT|DELETE /buildings/{id}
GET    /buildings/{id}/offices        POST /buildings/{id}/offices
PUT    /offices/{id}                  DELETE /offices/{id}    GET  /offices/{id}/history
GET    /tenants?building_id=&status=  POST /tenants           GET|PUT|DELETE /tenants/{id}
POST   /tenants/{id}/electricity-bills   PUT|DELETE /electricity-bills/{id}
PUT    /tenants/{id}/deposit
GET    /invoices?status=&building_id=&tenant_id=&from=&to=&search=
POST   /invoices (one-off)            GET  /invoices/{id}     GET /invoices/{id}/pdf
POST   /invoices/{id}/send | /remind | /cancel | /payments
DELETE /payments/{id}                 POST /invoices/generate
GET    /expenses?building_id=&tag_id=&from=&to=   POST /expenses   PUT|DELETE /expenses/{id}
GET    /tags   POST /tags   PUT|DELETE /tags/{id}
GET    /contacts?type=vendor|employee&category=&building_id=   POST /contacts   PUT|DELETE /contacts/{id}
POST   /documents (multipart: documentable_type, documentable_id, doc_type, file, id_number?, expiry_date?)
GET    /documents/{id}/download       DELETE /documents/{id}
GET|POST /users   PUT|DELETE /users/{id}   POST /users/{id}/reset-password   (admin)
GET|POST /companies   GET|PUT|DELETE /companies/{id}   POST /companies/{id}/tenants   DELETE /companies/{id}/tenants/{tenant}
GET|POST /partners   GET|PUT|DELETE /partners/{id}?building_id=     (profile, shares, ledger)
PUT    /buildings/{id}/partners   (partners: [{partner_id, share_pct}], total 100)
GET    /buildings/{id}/money-sources   POST /buildings/{id}/bank-accounts   PUT|DELETE /bank-accounts/{id}
GET    /buildings/{id}/ledger?from=&to=   POST /buildings/{id}/partner-entries (paid_in|payout|adjustment)   DELETE /partner-entries/{id}
GET    /buildings/{id}/profit-preview?from=&to=   POST /buildings/{id}/profit-runs   DELETE /profit-runs/{id}
GET    /settings/company   PUT /settings/company   POST|DELETE /settings/company/signature
GET    /settings/templates   PUT|DELETE /settings/templates/{key}   GET /settings/invoice-preview
GET|POST|DELETE /settings/agreement-template
GET|PUT /settings/email-schedule   GET /emails?tenant_id=   POST /emails/{log}/resend
GET|POST /tenants/{id}/notices/{rent_increase|lease_expiry}   (preview / send now)
GET    /tenants/{id}/agreement             (filled rent agreement, .docx)
POST   /tenants/{id}/electricity-invoice   (raise the electricity invoice now; send=true to email it)
POST   /electricity-bills/{id}/payments   DELETE /electricity-payments/{id}
POST   /tenants/{id}/deposit/receipts      DELETE /deposit-receipts/{id}
POST   /expenses/{id}/payments (amount, paid_on, mode, bank_account_id | partner_id)   DELETE /expense-payments/{id}
GET    /contacts/{id}   (a vendor also returns bills, bill_totals and by_building)
(rent payments and bill payments take bank_account_id OR partner_id; blank = the building's default account)
POST   /tenants/{id}/move   (building_id, office_ids, move_date, monthly_rent, cam_charge, end_date, deposit_action, deductions, move_logins)
```

## 6. Not included yet (planned next phase)

- WhatsApp / SMS reminders (email only for now; `reminder_logs.channel` is ready for it)
- Online rent payment links (UPI / Razorpay) and a tenant self-service portal
- Late fees are stored on the lease and shown on it, but not added to invoices automatically
- Tally / accounting export (all lists can be filtered; add CSV export as needed)

## Tests

`bash tests/run.sh` runs the Laravel API tests on a throwaway MySQL database (Docker), the frontend unit tests and Chromium browser tests; see `TESTING.md`. `bash tests/run.sh api` runs only the backend tests. GitHub Actions runs the same on every push.
