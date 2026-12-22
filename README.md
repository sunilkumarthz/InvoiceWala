# InvoiceWala

InvoiceWala is a self-hosted invoicing app for freelancers and small agencies in India. It makes invoices, proforma invoices and GST tax invoices as PDFs, tracks time on projects, and turns that time into invoices. A Windows desktop timer records your hours and sends them to the website. The website is built with Laravel and the desktop app with Tauri.

## Who it is for

- You bill clients every month, with or without GST, and want the invoices on your own server.
- You run more than one business from one login, for example a GST-registered firm and a personal profile without GST.
- You bill by the hour or on a monthly fee, and want tracked time to become an invoice without retyping it.
- You send a proforma first and a final invoice after payment.

## Features

- **My Businesses** are the "Billed by" profiles. Each one has its own address, state, GSTIN or PAN, logo, signature, bank details, default notes and terms, footer line, number format and default layout.
- **Clients** are the "Billed to" parties. Each one has an address, state, GSTIN, phone and email.
- **Invoices** come in three types: Invoice, Proforma Invoice and Tax Invoice. They have line items, an optional PO number, a due date and a status (draft, sent, paid or cancelled).
- **Two layouts:**
  - *Modern* has the logo at the top, the details in bordered boxes, a signature block and a dark footer bar.
  - *Classic* is a plain ruled table with HSN/SAC, Qty, Rate and tax columns, and the jurisdiction line in the footer.
- **GST:** turn on "This is a GST invoice" and set a GST % and Cess % for each item.
  - When the business state matches the place of supply, the tax is split into CGST and SGST.
  - Otherwise the full tax is charged as IGST.
  - You can round the total off to the nearest rupee.
- **Output:** the app shows a browser preview. You can print, download the PDF, or open the PDF in a new tab.
- **Shortcuts:** you can duplicate any invoice. A proforma converts to a final invoice and keeps the same number.
- **Invoice list:** filter by business, client, type, status (including overdue and unpaid) or date. Export the filtered list to CSV.
- **Media** is the image library for logos, signatures and stamps. Drag in several images at once, then rename, search or delete them. An image that a business uses cannot be deleted. Images copied into `public/uploads` by hand show up in the library automatically.
- **Projects and time:** log time on the website or with the desktop timer. The Time page shows a week or month report and exports it to CSV.
- **Bill time:** on a project, **Bill unbilled time** turns tracked time into a draft invoice.
  - Each project has a **billing cycle start day**. Day 1 bills calendar months. Day 24 bills the 24th to the 23rd of the next month.
  - The page opens on the cycle that holds the oldest unbilled time. The arrows move one cycle back or forward. You can also pick any From and To dates.
  - Each line shows the tracked hours. You can change the hours to bill, for example to round them off, and the totals update as you type.
  - Billed time is linked to the invoice. It never shows on a later bill and can no longer be edited. Deleting the invoice makes it unbilled again.
  - If time in the period changes after you open the page, for example when the desktop timer syncs, the invoice is not created. Check the lines again, then create it.
- **Weekly report:** on the Time page, **Weekly report** shows the hours and tasks of each week between a From and a To date.
  - Weeks start on the From date, not on Monday: a report from a Wednesday has Wednesday to Tuesday weeks. The last week ends on the To date, so it can be shorter.
  - The same task on the same project is one line with its total hours. The project and billing filters work as on the Time page.
  - **Export CSV** gives one row per week (dates, hours, billable hours, entries and the task list), then a total row. A report covers at most 53 weeks.
- **Dashboard:** shows billing, payments received, outstanding amounts and GST for the financial year, plus a monthly chart.
- **Backups:** one command, or every night through the scheduler.
- **API:** the desktop timer and your own scripts use a token-protected JSON API (see [API v1](#api-v1)).

## Requirements

- **Website:** PHP 8.3 or newer and Composer. PHP needs the extensions Laravel uses (including `mbstring`, `openssl` and `fileinfo`), `dom` and `gd` for the PDFs, and `pdo_sqlite` or `pdo_mysql`. SQLite needs no database server. MySQL 8 also works.
- **Desktop timer:** Windows 10 or 11 with WebView2, Node.js 22.18 or newer, Rust (stable, through rustup) and the Microsoft C++ Build Tools that Tauri needs.

## Install the website

From the project folder:

```bash
composer install
cp .env.example .env
php artisan key:generate
php artisan migrate
```

`.env.example` lists every setting the app reads, with safe example values.

- **SQLite** (the default in `.env.example`): `php artisan migrate` offers to create `database/database.sqlite`. Answer yes.
- **MySQL:** create an empty database and a user for it. In `.env`, set `DB_CONNECTION=mysql`, then remove the `#` in front of the `DB_HOST`, `DB_PORT`, `DB_DATABASE`, `DB_USERNAME` and `DB_PASSWORD` lines and fill them in. Then run `php artisan migrate`.

Create the admin login from environment variables. No password is stored in the code.

```bash
ADMIN_EMAIL=you@example.com ADMIN_PASSWORD='your-password' php artisan db:seed
```

In Windows PowerShell:

```powershell
$env:ADMIN_EMAIL='you@example.com'; $env:ADMIN_PASSWORD='your-password'; php artisan db:seed
```

Start the app:

```bash
php artisan serve
```

It runs at `http://localhost:8000` (`APP_URL`). Sign in, then change the login email or password from **Account** when you like.

The app runs on India time (`APP_TIMEZONE=Asia/Kolkata`), so "today" on invoices matches the Indian date. Change it in `.env` if you work in another time zone.

### Serving it from Apache

To serve it from Apache (WAMP, for example) with the project folder as the web root, point the vhost at the project folder, set `APP_URL` to the vhost address and `ASSET_URL` to the same address followed by `/public`.

- The root `index.php` and root `.htaccess` route requests into `/public`.
- Only real files under `/public` are served directly. Every other request goes through Laravel, so `.env`, `vendor`, `storage` and the source code are never exposed.
- The session cookie uses `SESSION_PATH=/`.

## Install the desktop timer (Windows)

The `IW-Timer` folder holds the desktop time tracker.

```bash
cd IW-Timer
npm install
cp .env.example .env
```

In `IW-Timer/.env`, set `VITE_DEFAULT_SERVER_URL` to the address of your website. The app starts with it until a user saves another address under **Settings**. Without it, the app starts with `http://localhost:8000`. The value is read at build time, so rebuild after changing it.

Build the app:

```bat
build-desktop.bat
```

It writes `InvoiceWala.exe` (portable) and `InvoiceWala Setup.exe` (installer) into `IW-Timer`. `run-timer.bat` starts the built app.

### Connect it to the website

1. On the website, open **Account**. Under **Desktop Timer API Tokens**, enter a name for the computer and click **Generate New Token**. Copy the token: it is shown only once.
2. In the desktop app, open **Settings**. Enter the website address under **Server Base URL**, paste the token under **Personal Access Token (Bearer)** and save.
3. The status line shows **Connected & Authorized** when it works. Otherwise it says what is wrong, for example a wrong address or a rejected token.

### How the timer works

- Projects come from the website. Start a timer on a task, then pause or stop it.
- Tracked time is kept in a local database first, so the timer works offline. It is sent to the website at startup, every 5 minutes, after each pause or stop, and when the server comes back.
- When you are away from the computer, the timer pauses itself and takes the idle time off. It resumes when you are back. Set the idle time under **Settings**.
- An entry the website refuses shows in **History** with the reason. You can fix it, split it by day, move it to another project or discard it.
- The close button hides the app to the tray. The timer, the sync and the idle check keep running. Open it again from the InvoiceWala icon under **Show hidden icons** in the taskbar. Use **Quit InvoiceWala** in the tray menu to close it.
- Opening the app again while it runs brings the running window to the front. A second copy never starts.

## Using InvoiceWala

1. Add your business under **My Businesses**: address, state, GSTIN or PAN, logo, signature, bank details and the number format.
2. Add your clients under **Clients**. The client's state decides whether GST is split into CGST and SGST or charged as IGST.
3. Create an invoice, a proforma or a tax invoice. Check the preview, then print it or download the PDF.
4. For time-based work, add a project, track time on the website or with the desktop timer, then use **Bill unbilled time** on the project.
5. Mark invoices as sent or paid. The dashboard and the invoice list show what is still unpaid or overdue.

Saving an invoice also saves a copy of the business and client details on it. Later edits to a client do not change invoices that were already issued.

### Number format tokens

| Token | Output |
|---|---|
| `{N}` | 12 |
| `{NNN}` | 012 |
| `{FY}` | 26-27 |
| `{FYFULL}` | 2026-27 |
| `{YYYY}` | 2026 |
| `{MM}` | 10 |

For example, `AC-{N}/{FY}` gives `AC-12/26-27`. The suggested number is always editable. The counter advances only when the suggested number is used.

## API v1

The desktop timer uses this API, and you can call it from your own scripts.

- Base address: `<APP_URL>/api/v1`.
- Send the token from **Account** in the header `Authorization: Bearer <token>`, with `Accept: application/json`.
- Each token can make 120 requests a minute.
- A missing, wrong or revoked token gets `401`. Invalid input gets `422` with the errors per field.

```bash
curl -H "Authorization: Bearer <token>" -H "Accept: application/json" http://localhost:8000/api/v1/me
```

| Method and path | What it does |
|---|---|
| `GET /me` | The signed-in user. |
| `GET /projects` | Every project, archived ones included, with its client. |
| `GET /clients` | Clients as `{data: [{id, name}]}`, sorted by name. |
| `GET /businesses` | Businesses as `{data: [{id, name}]}`, sorted by id. The first one is the default for new invoices. |
| `GET /time-entries` | Time entries changed since a cursor. See below. |
| `POST /time-entries/sync` | Save, update or delete up to 500 time entries. See below. |
| `GET /invoices` | Invoices, newest first, as `{data, links, meta}`. Query: `search` (number or client name), `status` (`draft`, `sent`, `paid`, `cancelled` or `overdue`), `per_page` (1 to 100, default 10), `page`. |
| `POST /invoices` | Create an invoice. See below. |
| `PUT /invoices/{id}` | Change an invoice. See below. |

**Reading time entries.** `GET /time-entries` takes `since` (a date and time), `after_id` and `limit` (1 to 500, default 200). Without `since`, it returns the last 90 days and any timer still running. The answer's `meta` has `has_more`, `cursor` (`since` and `after_id` for the next call) and `server_time`. Deleted entries are included, so a client can remove its copy.

**Syncing time entries.** Send `{"entries": [...]}`. Each entry has a `uuid` that you choose, so sending it again updates the same entry:

```json
{
  "entries": [
    {
      "uuid": "6f1c2a7e-3b9d-4c55-9a0e-2f4b8d1e7c30",
      "project_id": 3,
      "task": "Homepage design",
      "notes": "First draft",
      "started_at": "2026-12-22T10:00:00+05:30",
      "ended_at": "2026-12-22T11:30:00+05:30",
      "billable": true
    }
  ]
}
```

- `project_id`, `task` (up to 255 characters) and `started_at` are required. `notes` can be up to 5,000 characters. Leave out `ended_at` for a timer that is still running. Add `"deleted": true` to delete an entry.
- One entry can be at most 24 hours long, and it cannot start in the future.
- Every entry gets its own result, so one bad entry does not block the rest: `saved`, `deleted`, `locked` (already invoiced: the server copy comes back and wins) or `rejected` (with `errors`).

**Creating an invoice.** `POST /invoices` takes:

- `invoice_number` (required, unique for that business), `total_amount` (required).
- `client_id`, or `client_name` of an existing client (case and extra spaces ignored). The API never creates clients: add them on the website with their address and GSTIN.
- `profile_id` for the business. Without it, the first business is used.
- `status` (`draft`, `sent`, `paid`, `cancelled`; default `draft`) and `due_date`.

**Changing an invoice.** `PUT /invoices/{id}` takes the same fields, all optional. The business cannot be changed through the API. On a GST invoice the client cannot be changed either, because the client's state sets the tax split: change it on the website.

## Backups

Run `php artisan app:backup` to make a backup. The scheduler also runs it every night at 02:00 and keeps the newest 14.

Backups are kept in `storage/app/backups/<date>/`. Each one holds the SQL dump, a copy of `public/uploads` and a copy of `.env`. The folder is never served by Apache and is ignored by git.

When `mysqldump` is not on the PATH (WAMP on Windows, for example), set `BACKUP_MYSQLDUMP` in `.env` to its full path. Change `BACKUP_KEEP` to keep more or fewer backups.

To restore a backup (the dump recreates the database it came from):

```bash
mysql -u <user> -p < storage/app/backups/<date>/<database>.sql
cp storage/app/backups/<date>/uploads/* public/uploads/
```

## Going live

1. Copy `.env.production.example` to `.env` and fill it in. Then run `php artisan key:generate`.
2. Install and build for production:

   ```bash
   composer install --no-dev --optimize-autoloader
   php artisan migrate --force
   php artisan config:cache && php artisan route:cache && php artisan view:cache && php artisan event:cache
   ```

3. Point the web server at the `public` folder. If it must point at the project folder, the root `.htaccess` keeps every other file private.
4. Serve the site over HTTPS only. With an `https://` `APP_URL`, links are generated as https and the browser is told to stay on https.
5. Run the scheduler every minute. It runs the nightly backup and cleanup.
   - Linux cron: `* * * * * cd /path/to/app && php artisan schedule:run >> /dev/null 2>&1`
   - Windows Task Scheduler: run `php artisan schedule:run` in the project folder every minute.
6. Make `storage` and `bootstrap/cache` writable by the web server user, and nothing else.
7. Create the login once on the command line: `ADMIN_EMAIL=you@example.com ADMIN_PASSWORD='a-strong-password' php artisan db:seed --force`. Once the config is cached, the seeder no longer reads these values from `.env`.
8. Copy the backups off the server regularly. A backup on the same disk does not survive a disk failure.

After each deploy, run `php artisan optimize:clear` and then the cache commands from step 2 again.

## Security

- Logins are throttled. Five wrong passwords lock that email for five minutes on that IP address, and one IP address is capped at twenty login requests a minute. Failed logins are logged.
- Changing the login email or password needs the current password. A new password signs out every other device.
- In production, passwords need at least 10 characters with letters and numbers.
- API tokens are stored only as a hash. Revoke a token from **Account** to disconnect that computer.
- Every response sends security headers, including a Content Security Policy that only allows this site's own files. Scripts run only from this site's files or from inline scripts that carry the page's one-time nonce, so injected scripts, `onclick="..."` handlers and `javascript:` links are blocked. Signed-in pages are never cached.
- The desktop app keeps its API token in the Windows Credential Manager (entry `api_token.com.wpsimplified.timekeeper`), not in a plain file. A token saved by an older version moves there on the first start. The app has its own Content Security Policy: only the scripts built into it run (no inline, injected or outside scripts, no `eval`). It may still connect to any http/https server, since you choose the server address.
- Logos and signatures must be PNG, JPG or WebP under 2 MB. SVG is refused, files get random names, and `public/uploads` cannot run scripts.
- The CSV export neutralises cells that start with `=`, `+`, `-` or `@`, so a client name cannot run a spreadsheet formula.
- Filters and searches accept only expected values. Anything else is ignored.
- `migrate:fresh`, `db:wipe` and similar commands are blocked when `APP_ENV=production`.
- When a session expires, the user goes back to the form with a message instead of a "419 Page Expired" error.

Found a security problem? Email hello@wpsimplified.in instead of opening a public issue.

## Development

- Website tests: `php artisan test`. They run on a separate in-memory SQLite database and never touch your real data. If they refuse to start, run `php artisan config:clear`.
- Code style: `vendor/bin/pint`.
- Desktop tests, in `IW-Timer`: `npm test`, then `npx tsc --noEmit -p tsconfig.json` for the type check.
- Desktop Rust tests, in `IW-Timer/src-tauri`: `cargo test`.
- Desktop dev mode: `IW-Timer\dev-desktop.bat` (`npm run tauri dev`). It starts the Vite dev server on port 5173 and opens the app, which reloads when you change the React code. It uses the same local data and token as the installed app (same app identifier), so it talks to the server saved in **Settings**: point it at a test site before you try things out.

## Credits

InvoiceWala is built on these open-source projects:

- [Laravel](https://laravel.com) and [Dompdf](https://github.com/dompdf/dompdf) (through [laravel-dompdf](https://github.com/barryvdh/laravel-dompdf)) for the website and the PDFs.
- [Bootstrap](https://getbootstrap.com) and [Bootstrap Icons](https://icons.getbootstrap.com) for the website's interface.
- [Tauri](https://tauri.app), [React](https://react.dev), [TanStack Query](https://tanstack.com/query), [Tailwind CSS](https://tailwindcss.com), [Lucide](https://lucide.dev) and [rusqlite](https://github.com/rusqlite/rusqlite) (SQLite) for the desktop timer.
- The fonts Noto Sans, Baloo 2 and Poppins, under the SIL Open Font License.

Each of them keeps its own license.

## License

InvoiceWala is released under the [MIT License](LICENSE). Copyright (c) 2026 WPSimplified.

## Contact

WPSimplified: hello@wpsimplified.in
