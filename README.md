# RM Boutique

RM Boutique is a Laravel 12 website and operations system for gown rentals,
reservations, custom-made gowns, alterations, customer records, rental payments,
and returns. It requires PHP 8.2 or newer and MySQL 8.0.

## Local setup

1. Install PHP 8.2+, Composer, and MySQL 8.0. Enable PHP's `pdo_mysql` and
   `fileinfo` extensions.
2. From the project directory, install dependencies and create your local
   environment file:

   ```powershell
   composer install
   Copy-Item .env.example .env
   php artisan key:generate
   ```

   Run `php artisan storage:link` to make uploaded gown photos publicly
   accessible on the website.

3. Create the database `db_boutique` in MySQL, then set `DB_HOST`, `DB_PORT`,
   `DB_DATABASE`, `DB_USERNAME`, and `DB_PASSWORD` in `.env`. Use a database
   account with permission to create and modify tables; do not commit `.env`.
4. Run database migrations and start Laravel:

   ```powershell
   php artisan migrate
   php artisan serve
   ```

5. Open <http://127.0.0.1:8000>.

The migrations add gown inventory, role and account-status fields, rental
schedule/return records, and payment records. Existing users and reservations
are retained. The initial catalogue uses the gown entries previously displayed
on the website; verify their prices and sizes against the boutique's actual
inventory before using them for live bookings.

Admins can upload JPG, PNG, or WebP gown photos (up to 5 MB) when adding or
editing inventory. Photos are stored on Laravel's public disk and shown in the
website collection and staff inventory. Color labels and swatches are no longer
used by the gown forms or public catalogue.

Tailoring and alteration requests show an on-page confirmation after submission.
Customers can enter an optional GCash transaction reference if they have already
paid.

Gown reservations can include an optional GCash transaction reference. Staff
and admins can review that reference in the reservation list before changing a
reservation from pending to confirmed.

## Owner, staff, and customer access

Create the first owner/admin account from the project directory after migrating:

```powershell
php artisan boutique:make-admin owner@example.com
```

The command prompts for the owner's name and a new password without saving
credentials in source control. If the email already belongs to a customer
account, the command can promote that account. Sign in at `/auth`; staff and
admins are sent to `/staff`. An admin can add staff and other administrators
from **Team**. Public registration only creates customer accounts.

- **Admin:** full access to inventory, customers, reservations, payments,
  returns, reports, and team access.
- **Staff:** operational access to customers, reservations, deposits/payments,
  service requests, and rental returns. Inventory is read-only.
- **Customer:** browse active inventory, request rentals/tailoring/alterations,
  and view their own requests.

The `/staff` workspace supports gown and customer CRUD, walk-in reservation
entry and updates, payment/receipt tracking, rental release and return
inspection, service-request progress, and daily/weekly/monthly or custom-period
reports. Cancelling reservations, archiving gowns, and disabling accounts
preserve their related records. Gown availability is checked against active
reservation and rental date ranges. A reservation can include multiple gowns;
walk-in customer records do not need a customer login, and a customer can later
activate one by registering with the same email address and verifying it with
the emailed code.
Staff and admins can reply to alteration and custom-tailoring requests; pending
requests are approved when the reply is sent. Replies appear in the customer's
account and are emailed to their verified address.

Customers can start gown reservations at `/reservations`; custom tailoring and
alterations each have their own request page. To display the boutique's GCash
QR code on all three pages, add the official QR image at
`public/images/gcash-qr.png`. Until that image is added, the pages show a
placeholder and advise customers to wait for staff payment instructions.
After a request is submitted, an on-page confirmation is displayed. Customers
who have already paid can provide their GCash transaction reference with the
request.

## Email verification and updates

During registration, customers choose their own password and enter a
six-digit code sent to their email. The account is created only after the code
is verified; codes expire after 10 minutes and allow up to five attempts.
Customers with an existing unverified login can sign in and request a new code
from their account page. Verified customers receive email updates when a
request is pending, moves in progress, or is completed/returned.
Customers can request a password reset from the sign-in page. The reset email
contains a link that expires after 60 minutes and can only be used once.

For local development, Gmail SMTP requires 2-Step Verification and a Google
App Password. Set `MAIL_MAILER=smtp`, `MAIL_SCHEME=smtp`,
`MAIL_HOST=smtp.gmail.com`, `MAIL_PORT=587`, `MAIL_USERNAME`,
`MAIL_PASSWORD`, and `MAIL_FROM_ADDRESS` in the local `.env`; keep `.env` out of
source control. Also set `APP_URL` to the public website URL so account emails
use the right site address.

Render Free web services block outbound SMTP ports 25, 465, and 587, so Gmail
SMTP cannot send from this deployment. The Render blueprint uses Resend's HTTPS
API instead. Create a Resend API key, verify a sender domain for production,
and set `RESEND_KEY` and `MAIL_FROM_ADDRESS` in the Render service environment.
Resend's onboarding sender is for testing to your own account; production
customer emails require a verified sender domain. Set `MAIL_MAILER=resend`.
After changing local mail settings, run `php artisan config:clear`.

For Apache/XAMPP, point the site's document root to this project's `public`
directory; do not serve the project root. Back up the database before applying
schema changes to a live installation.

## Tests

```powershell
php artisan test
```
