# Putting The Spiritual Shop online

This guide works for Hostinger shared hosting (hPanel) and for cPanel hosting. You do not need Node, a VPS or the command line: the React pages are already built.

**You need:** a domain on your hosting account, `the-spiritual-shop-website.zip`, and later your Cashfree keys (Razorpay is optional).

## 1. Set the PHP version

The website needs **PHP 8.2 or newer**.

- **Hostinger:** hPanel → Websites → Manage → Advanced → PHP Configuration → choose 8.2 or newer.
- **cPanel:** Select PHP Version (or MultiPHP Manager) → choose 8.2 or newer.

These PHP extensions must be on: `pdo_mysql`, `mbstring`, `openssl`, `curl`, `fileinfo`, `gd`. They usually are. The installer checks each one and tells you if any is missing.

To upload large PDFs or audio, raise `upload_max_filesize` and `post_max_size` in PHP options, for example to 64M.

## 2. Turn on SSL

- **Hostinger:** hPanel → Security → SSL → install the free certificate.
- **cPanel:** SSL/TLS Status → Run AutoSSL.

Wait until `https://yourdomain.com` opens without a warning. Do this before installing, because payments need https.

## 3. Create the database

**Hostinger:** hPanel → Databases → Management. Enter a database name, a username and a strong password, then Create.

**cPanel:** Manage My Databases (MySQL Databases).
1. Create a database.
2. Create a user with a strong password.
3. Under "Add User to Database", choose both and tick **All Privileges**.

Write down the **full** names, including the prefix (for example `u123456_shop`). The server name is normally `localhost`. Leave the database empty: the installer creates the tables.

## 4. Upload the files

There are two ways. Choose one.

### A. From GitHub, with automatic updates (Hostinger)

Every push to the `main` branch then goes live by itself.

1. hPanel → Websites → Add Website → **Custom PHP/HTML website**. Do not choose Node.js.
2. Open the website → Manage → Advanced → **Git** → Connect with GitHub, and allow the repository `newTheSpiritualShop`.
3. Fill in:

| Field | Value |
|---|---|
| Branch | `main` |
| Source directory | `website` |
| Root directory | `public_html` |

4. Press Deploy, and check that **Auto-deployment** is on.

**Each deployment deletes files in `public_html` that are not in GitHub.** Move an older website out first. Your settings, uploads and private files are safe because the installer keeps them in `public_html-data`, beside `public_html`. Step 2 of the installer shows this folder. If it warns "Do not connect this website to GitHub updates", turn Auto-deployment off and use way B.

Never edit files directly in `public_html`: the next update replaces them.

### B. With the zip file (Hostinger or cPanel)

1. Open File Manager and go to `public_html`. If it holds an older website, take a backup first and move those files out.
2. Upload `the-spiritual-shop-website.zip`.
3. Right-click it → Extract, into `public_html` itself.
4. Check that `index.php`, `app` and `install` are directly inside `public_html`, not inside another folder.
5. Turn on "Show hidden files" and check that `.htaccess` is there. **Without it the inner pages will not open and private folders are not protected.**
6. Delete the zip from the server.

### File permissions

Folders `755`, files `644`. The folder `public_html-data` must be writable by PHP, and `755` is normally enough. If the installer could not create it, the folders `config`, `storage` and `uploads` inside `public_html` are used instead. Never use `777`.

## 5. Run the installer

Open `https://yourdomain.com/install` and follow the seven steps:

1. Welcome
2. Server requirements check
3. Database details from step 3 above
4. Website name, https address, phone and email. Here you can include sample products and demo pandits
5. Your administrator account
6. Database import
7. Finished

Payment keys and email are added afterwards in the admin. The demo pandit password is shown **once**, on the last page.

The installer then locks itself. You may also delete the `install` folder. To force https on every page, open `.htaccess` and remove the `#` from the two marked lines.

**Keep a private copy of `public_html-data/config/config.php`.** It holds the key that decrypts your saved payment and email secrets. If you lose it, you must type those secrets again.

## 6. Open the Admin Dashboard

`https://yourdomain.com/admin/login`, with the email and password from the installer.

The dashboard lists what is still to be done. Start with **Website settings → Store and contact**: add your business address, public email and WhatsApp number.

## 7. Cashfree credentials

1. In the Cashfree Merchant Dashboard, open Payment Gateway → Developers → API Keys. Use the **Test** keys first.
2. In your admin, open **Payment gateway**. Enter the App ID and Secret Key, set the mode to *Test (sandbox)*, tick "Accept payments with Cashfree Payments", and press **Save and test connection**.
3. Cashfree must also approve your website domain before live payments work. Check this in their dashboard.

### Cashfree webhook URL

Copy the Webhook URL from the same admin page. It looks like this:

`https://yourdomain.com/webhooks/cashfree`

In Cashfree, open Developers → Webhooks and add it for payment success, payment failed, user dropped and refund status events. Add it in **both** the Test and the Live section.

### Razorpay (optional)

Enter the Key ID and Key Secret in the Razorpay box. In Razorpay → Webhooks, add `https://yourdomain.com/webhooks/razorpay` with a secret you make up, for `payment.captured`, `payment.failed`, `order.paid`, `refund.processed` and `refund.failed`. Type the same secret in your admin.

### Going live

1. Make one full test purchase, one test booking and one test refund in sandbox mode.
2. Replace the test keys with live keys and change the mode to Live.
3. Buy something cheap with real money, then refund it from the admin.

## 8. Email (SMTP)

Create a mailbox such as `orders@yourdomain.com` in your hosting panel. Then open **Website settings → Email and alerts**:

| | Hostinger | cPanel |
|---|---|---|
| Server | `smtp.hostinger.com` | `mail.yourdomain.com` |
| Port and encryption | 465, SSL | 465, SSL |
| Username | the full email address | the full email address |

Save, then send a test email from the same page. If it lands in spam, add the SPF and DKIM records your host provides.

## 9. Supabase (copies of every form)

1. In Supabase, open the project **The Spiritual Shop**. Copy the Project URL (Project Settings → Data API) and the **publishable** key (Project Settings → API Keys, starts with `sb_publishable_`). Do not use the secret key.
2. In your admin, open **Website settings → Supabase**. Enter both, tick "Save a copy of every form in Supabase", and press **Save and test connection**.
3. See the entries in Supabase under Table Editor → `form_submissions`.

Copied forms: contact, newsletter, customer and pandit registration, pandit booking, order, support request and review. Passwords, uploaded documents and bank details are never sent. If Supabase is unavailable, the form still works and the copy is sent later.

The website still needs its MySQL database. Supabase holds a copy: editing a row there does not change the website.

## 10. Cron job (recommended)

Every 10 minutes, this releases unpaid stock and booking slots, rechecks waiting payments, and retries emails and Supabase copies.

- **Hostinger:** Advanced → Cron Jobs. **cPanel:** Cron Jobs.
- Command: `php /home/USER/public_html/cron.php`, with your real path.

If your host only allows web addresses, use the link with the token on the Email and alerts page.

## 11. Before you announce the website

- [ ] Replace sample products, prices, stock and pictures with your own
- [ ] Remove what is left in **Website settings → Sample data** (this also removes the demo pandits)
- [ ] Read every policy under **Pages and policies**. They are drafts: have them checked for your business
- [ ] Set shipping charges, GST and delivery PIN codes
- [ ] Add and approve real pandits, and set commission rules
- [ ] Switch the payment mode to Live
- [ ] Submit `https://yourdomain.com/sitemap.xml` in Google Search Console

## If something goes wrong

| What you see | What to do |
|---|---|
| Home page opens but other pages show 404 | `.htaccess` is missing, or mod_rewrite is off. Upload `.htaccess` again |
| 500 error or blank page | Check the PHP version. Then read `public_html-data/storage/logs/php-error.log` in File Manager |
| White page, or an old look after an update | The folder `assets/app` is missing or incomplete. Upload the whole folder again, then reload with Ctrl+F5 |
| "Could not connect" in the installer | Use the full database and user names with prefix, and check the user has All Privileges |
| Images do not upload | Set `public_html-data` and the folders in it to 755, and raise the PHP upload limit |
| Paid, but the order still says Pending | Open the payment in admin and press the button to check it with the gateway. Then check the webhook URL |
| Emails do not arrive | Send a test from Email and alerts. The error is shown there |

**Backups:** once a week, download the database (phpMyAdmin → Export) and the folder `public_html-data`.
