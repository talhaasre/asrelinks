# AsreLinks: a self-hosted Linktree alternative in PHP + MySQL

**AsreLinks** gives you one short link, like `yourdomain.com/your-name`, that opens a
mobile-friendly page with all your links: WhatsApp, website, Instagram, menus,
catalogues, maps, offers and more. Every visit and click is counted, and each
page gets a QR code for print.

Use it just for yourself, or switch on sign-up and run your own link-in-bio
service: visitors create a free account, confirm their email and manage their
own pages, while you see and manage every account as the admin.

It is plain PHP and MySQL with no build step and no Composer, so it runs on
cheap shared hosting (Hostinger, cPanel, Namecheap, Bluehost...) as well as on
any VPS. Install it with a web installer in about five minutes, then manage
everything from a simple admin panel.

![Link page in dark, light and gradient themes](docs/screenshots/themes.png)

## Features

- **Your own link-in-bio service (optional):** free sign-up with email confirmation and password reset by email, and a landing page with a "claim your link" box. Each member gets one profile page (you can allow more) with up to 20 links (you can change it, also per member). Members only ever see their own page and its stats. Users can delete their own account.
- **Admin dashboard:** accounts, pages, links, views and clicks across the whole site, a 14-day chart, top pages and the newest sign-ups. The Users screen shows every account with its page, links, views and clicks, and lets you set its own limits, confirm its email, block it or delete it.
- **Unlimited link pages**, each at its own short link (`/sunrise-bakery`), with a profile picture or logo, cover banner, bio and a share button.
- **Four kinds of items:** buttons (with an optional thumbnail), large featured cards with an image, a row of social icons, and section headings.
- **40+ app icons in their own colours:** WhatsApp, Instagram, Facebook, Messenger, YouTube, TikTok, X, Threads, Telegram, Snapchat, LinkedIn, Pinterest, Signal, Discord, WeChat, LINE, Viber, Spotify, Google Maps and more. Paste a link and the right icon appears, or use the "quick add" buttons. Prefer a calmer look? Switch a page to icons that match its theme.
- **Automatic image optimisation:** uploads are resized for their spot (logo, cover, thumbnail, card), turned the right way up and saved as WebP, so a 6 MB phone photo usually becomes well under 300 KB. Hidden photo data such as GPS location is removed.
- **Themes:** dark, light or gradient, any accent colour, and rounded, pill or square buttons. Highlight a button to make it stand out.
- **Scheduling:** show a link from a start time and hide it after an end time, which is handy for limited offers.
- **Click stats:** views, clicks, click rate, clicks per link, where visitors came from, devices and a day-by-day table. Bots and link previews are not counted.
- **QR code** for every page, downloadable as a print-ready PNG.
- **Home page:** show any link page at your domain's root address.
- **Secure by default:** CSRF tokens, sign-in rate limiting, safe image uploads stored outside the web root, no open redirects and a strict Content-Security-Policy. See [SECURITY.md](SECURITY.md).
- **Private:** no third-party scripts, fonts or trackers on your pages. Visitor IPs are kept for one day only.

## Screenshots

| Admin dashboard | Users (admin) |
| --- | --- |
| ![Admin dashboard](docs/screenshots/admin-dashboard.png) | ![Users](docs/screenshots/admin-users.png) |

| Sign-up landing page | One member, with their limits |
| --- | --- |
| ![Landing page](docs/screenshots/landing.png) | ![Member details](docs/screenshots/admin-user.png) |

| Links of a page, with its QR code | Click stats |
| --- | --- |
| ![Links of a page](docs/screenshots/admin-editor.png) | ![Stats](docs/screenshots/admin-stats.png) |

| Adding a link | All pages |
| --- | --- |
| ![Adding a link](docs/screenshots/admin-link.png) | ![All pages](docs/screenshots/admin-pages.png) |

## Requirements

- PHP 7.4 or newer (PHP 8.x recommended) with the `pdo_mysql`, `fileinfo` and `mbstring` extensions. Most hosts have these on by default.
- MySQL 5.7+ or MariaDB 10.3+.
- Apache or LiteSpeed with `mod_rewrite` (standard on shared hosting). For Nginx, see below.

## Install on shared hosting (Hostinger, cPanel)

1. **Download** the latest code: click **Code → Download ZIP** on this page (or grab a release).
2. **Create a database.** In your hosting panel, create a MySQL database and a user with a password, and give the user all rights on it. On Hostinger this is *hPanel → Databases → MySQL Databases*. Note the database name, user and password.
3. **Upload the files.** Open *File Manager*, go to `public_html` (or a subdomain's folder, such as `public_html/links`), upload the ZIP and extract it. Make sure files like `index.php` and `.htaccess` sit directly in that folder, not in a `asrelinks-main` subfolder.
4. **Run the installer.** Visit `https://yourdomain.com/install.php`. It checks your server, asks for the database details, your site address and an admin username and password, then sets everything up.
5. **Sign in** at `https://yourdomain.com/admin/` and create your first page.

Run the installer right after uploading, because until it has run, anyone who opens `install.php` could set up the site. After a successful install it locks itself, and you can delete `install.php` if you like.

### Where your config and images are stored

The installer keeps the config file and every uploaded image in a `private` folder **next to `public_html`**, never inside it. They can't be downloaded from the web, and uploading a new version of AsreLinks over the old files never touches them. This works for a main domain, a subfolder and a subdomain folder:

```
domains/yourdomain.com/
├── private/                    <- outside the web root
│   ├── asrelinks-config.php
│   └── asrelinks-uploads/      <- every uploaded image
└── public_html/
    └── links/                  <- AsreLinks (e.g. links.yourdomain.com)
```

The file names start with `asrelinks-`, so they can share a `private` folder that another app already uses. Only if the host doesn't let PHP write there does the installer fall back to `config/config.php` and `storage/uploads/` inside the app (both blocked by `.htaccess`); in that case keep those two when you upgrade.

## Running it as a service for other people

1. In the installer, tick **Let visitors sign up** (or later, in *Settings → Sign-up*).
2. In *Settings*, set **Send account emails from** to an address on your own domain, such as `no-reply@yourdomain.com`, and click **Send me a test email**. Sign-up confirmations and password resets use PHP's `mail()`, which Hostinger and most shared hosts support. Creating that mailbox in your hosting panel helps keep emails out of spam.
3. Choose how many pages each user may create (1 by default), how many links each page may have (20 by default), and whether users may switch off the footer credit. You can give a single member different limits on the Users screen.

Your home address then shows a landing page where visitors claim a link like `yourdomain.com/their-name`. Pages of blocked accounts, and of accounts that have not confirmed their email, stay offline.

## Install by hand

If the installer can't write the config file (some hosts lock the folders), copy
`config/config.sample.php` to `config/config.php` (or to
`../private/asrelinks-config.php`) and fill in your database details. Then visit
`/install.php`: it sees your config, creates the tables and asks only for the
admin account.

## Nginx

There is no `.htaccess` on Nginx, so add rules like these to your server block:

```nginx
location ~ ^/(app|config|storage)(/|$) { deny all; }
location ~ /\.(?!well-known) { deny all; }
location = /dev-router.php { deny all; }

location / {
    try_files $uri $uri/ @asrelinks;
}
location @asrelinks {
    rewrite "^/([A-Za-z0-9][A-Za-z0-9-]*[A-Za-z0-9])/?$" /page.php?s=$1 last;
    rewrite "^/([A-Za-z0-9][A-Za-z0-9-]*[A-Za-z0-9])/go/([0-9]+)/?$" /page.php?s=$1&go=$2 last;
}
```

## Run it locally

```bash
php -S localhost:8000 dev-router.php
```

Then open `http://localhost:8000/install.php`. You need a local MySQL or MariaDB database, for example from XAMPP, MAMP or Docker.

## How it works

| Address | What it does |
| --- | --- |
| `/<slug>` | Shows the link page (`page.php`). |
| `/<slug>/go/<id>` | Counts the click, then redirects to that link. The destination is read from the database, never from the address. |
| `/media.php?f=...` | Serves uploaded images, after checking they are real images. |
| `/admin/` | Members go straight to their own page. The admin gets the Dashboard, all pages, Users and Settings. |
| `/admin/signup.php` | Free sign-up, when it is switched on. |
| `/install.php` | The one-time installer. |

```
app/        PHP code: bootstrap, helpers, link logic, database schema, admin layout
admin/      admin screens: pages and links, stats, settings, sign-in
assets/     admin stylesheet and the QR code library
config/     config.sample.php (your real config.php is git-ignored)
storage/    uploads, when no private folder outside the web root is available
docs/       screenshots for this README
```

All tables share a prefix (`lp_` by default), so AsreLinks can live in a database you already use.

## Upgrading

Upload the new files over the old ones, but keep your config file and the `storage/uploads` folder if you use them. Your pages, links and stats stay in the database, and any database changes run by themselves on the next visit.

Upgrading from 1.0: your existing admin becomes the super-admin and keeps all pages. Add your email in *Settings → Your account* so you can reset your password by email.

## FAQ

**Can I use my own domain or a subdomain?** Yes. Install it at the root of any domain or subdomain, such as `links.yourbrand.com`, or in a subfolder such as `yourdomain.com/go`.

**Can I remove the footer credit?** Pages show "Powered by Asresoft.com" at the bottom by default. You can untick "Show the footer credit" on a page, or change the text in *Settings*. Keeping it is a nice way to support the project.

**Is there a limit on pages or links?** Not for the admin. Members get 1 page with up to 20 links by default; change both in *Settings*, or for one member on the Users screen.

**Why are my own visits not counted?** Visits from search engines, link previews (WhatsApp, Facebook, Telegram), command-line tools and headless browsers are skipped, so the numbers reflect real people.

## Contributing

Issues and pull requests are welcome. Please keep it dependency-free, so it keeps working on basic shared hosting.

## License

[MIT](LICENSE). App logos come from [Simple Icons](https://simpleicons.org) (CC0); the brand names and logos belong to their owners. The bundled QR code library (`assets/qrcode-generator-1.4.4.js`) is by Kazuhiko Arase, also under the MIT license.

Powered by [Asresoft.com](https://asresoft.com). Made by [Talha Asre](https://github.com/talhaasre).
