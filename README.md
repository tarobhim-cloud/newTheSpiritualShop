# The Spiritual Shop

Online shop, digital downloads and Pandit booking in one website. PHP 8.2+, MySQL/MariaDB, no Node, no Composer.

- **To go live:** follow [DEPLOYMENT-GUIDE.md](DEPLOYMENT-GUIDE.md)
- **To upload:** `the-spiritual-shop-website.zip`
- **Source code:** the `website` folder (same files as the zip)

## Who logs in where

| Who | Address | Can do |
|---|---|---|
| Customer | `/login` | Orders, invoices, downloads, bookings, refunds, addresses, wishlist, support |
| Pandit | `/pandit/login` | Services and charges, calendar, booking requests, earnings, payouts, documents |
| Administrator | `/admin/login` | Everything |

## Everyday work in the admin

**Add a product.** Catalogue → Add new product. Choose the type: physical, digital, or service. For a digital product, upload the file and set the download limit and validity. The file is stored privately and only a paying customer can download it. For many products at once, use Import products (CSV).

**Categories.** Add as many levels as you like under Categories.

**Orders.** Open an order to change its status, add courier and tracking details, print the invoice or start a refund. An order becomes *Paid* only after the gateway confirms it, never by hand or from the customer's browser.

**Pandits.** New applications wait under Pandits. Check the documents, then approve. Customers can book only approved pandits.

**Bookings.** The customer pays, the pandit accepts or suggests another time, and the booking is then completed. A slot is held for 30 minutes during payment, so two people cannot book it.

**Commission and payouts.** Set rules under Commission rules. Payouts are records only: you transfer the money yourself and then enter the reference. The website never sends money to a pandit.

**Refunds.** Approving a refund sends it to Cashfree or Razorpay. It shows as Refunded after the gateway confirms.

**Homepage and policies.** Under Website: banners, sections, pages and FAQ.

## Security

- Payment and email secrets are encrypted in the database and shown masked. The key is in `config/config.php`, so keep a private backup of that file.
- `app`, `config`, `database` and `storage` are blocked from the web by `.htaccess`.
- Passwords are hashed. Logins are rate limited. Every form has a CSRF check. Admin changes go to the Audit log.

## Folder map

| Folder | Holds |
|---|---|
| `app` | Controllers, services, page templates, routes |
| `assets` | CSS, scripts, fonts, pictures |
| `config` | Created by the installer |
| `database/schema.sql` | Table structure, for reference or manual import |
| `install` | The installer |
| `storage` | Private files: digital products, documents, logs |
| `uploads` | Public pictures added in the admin |
| `cron.php` | Optional job every 10 minutes |
