# The Spiritual Shop

Online shop, digital downloads and Pandit booking in one website. The pages are a React app built with Vite. PHP 8.2+ and MySQL/MariaDB handle logins, payments, bookings and data. The server needs no Node and no Composer.

- **To go live:** follow [DEPLOYMENT-GUIDE.md](DEPLOYMENT-GUIDE.md)
- **To upload:** `the-spiritual-shop-website.zip`
- **Website files:** the `website` folder (same files as the zip)
- **Page source code (React):** the `frontend` folder. It is not uploaded to the server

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

## Changing the pages (for a developer)

This needs [Node.js](https://nodejs.org) 22 or newer on your own computer, not on the server.

1. In the `frontend` folder run `npm install` once.
2. Edit the files in `frontend/src`:
   - `pages/shop.jsx`: public website, login and registration
   - `pages/account.jsx`: customer and pandit panels
   - `pages/admin.jsx`: admin panel
   - `core.jsx`: shared parts such as forms, product cards and tables
3. Run `npm run build`. The new files go into `website/assets/app`.
4. On the server, replace the whole `assets/app` folder.

A new field for a public, customer or pandit page must also be added to `FIELDS` in `website/app/Core/Page.php`. Fields not listed there are never sent to the browser.

## Security

- Payment and email secrets are encrypted in the database and shown masked. The key is in `config/config.php` of the data folder (see below), so keep a private backup of that file.
- `app`, `config`, `database` and `storage` are blocked from the web by `.htaccess`.
- Passwords are hashed. Logins are rate limited. Every form has a CSRF check. Admin changes go to the Audit log.

## Folder map

Inside `website`:

| Folder | Holds |
|---|---|
| `app` | Controllers, services, routes, page data for React (`Core/Page.php`) |
| `assets` | CSS, fonts, pictures. `assets/app` is the built React app |
| `config` | Settings file, written by the installer |
| `database/schema.sql` | Table structure, for reference or manual import |
| `install` | The installer |
| `storage` | Private files: digital products, documents, logs |
| `uploads` | Public pictures added in the admin |
| `cron.php` | Optional job every 10 minutes |

On a server, the installer keeps `config`, `storage` and `uploads` in a folder beside the website folder (`public_html-data`), so an update from GitHub never deletes them. `app/paths.php` decides this. An update does not change the database: a change to `database/schema.sql` must also be run on the live database.
