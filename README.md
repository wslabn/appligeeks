# AppliGeeks

Website for AppliGeeks, an IT services company offering business phone services, remote workforce solutions, support services, and application development.

A single-page static site (plain HTML, CSS and a little JavaScript) with two small PHP endpoints for the contact form and the "call me back" button.

## Project layout

| Path | Purpose |
|---|---|
| `index.html` | The whole site |
| `css/styles.css` | Styles |
| `js/main.js` | Mobile menu, contact form and call-back dialog |
| `assets/img/` | Optimized WebP images and the logo |
| `contact.php` | Contact form endpoint. Sends email through PHPMailer |
| `call.php` | "Call me back" endpoint. Places a Twilio call to the visitor |
| `config.example.php` | Template for the private settings file |
| `.htaccess` | Blocks web access to secrets, dotfiles and `vendor/` |
| `scripts/deploy.sh` | Uploads the site to the live server over SSH |
| `composer.json` | PHP dependencies (PHPMailer, Twilio SDK) |

## Local development

Requires PHP 8.0 or newer and [Composer](https://getcomposer.org/).

```
composer install
cp config.example.php config.php    # then fill in the values
php -S localhost:8000
```

Open `http://localhost:8000`. To view it from another computer on your network, use `php -S 0.0.0.0:8000`.

`php -S` ignores `.htaccess`, so the file protections only apply on the real server. Submitting the forms locally sends real email and places real calls if `config.php` has live credentials.

## Configuration

Private settings live in `config.php`. It is ignored by git, blocked from web access by `.htaccess`, and never uploaded by the deploy script. Create it by hand on each machine and set `chmod 600`.

`config.example.php` lists every setting:

- **`smtp`**: mail server login, sender, and the address that receives contact messages. Use an app password, not the account password.
- **`twilio`**: account SID, API key (or auth token), the Twilio number that places calls, and the TwiML URL played when the call connects. An API key is preferred over the main auth token.
- **`call_limits`** (optional): overrides for the call-back rate limits.

Never commit real credentials. If any are ever exposed, rotate them.

## How the forms are protected

Both endpoints accept POST only and return JSON. Each checks the request origin, a hidden honeypot field, and a minimum fill time.

- **Contact form (`contact.php`)**: validates name, email and message, strips header-injection characters, and allows 5 messages per hour per IP.
- **Call me back (`call.php`)**: accepts only valid 10-digit US numbers (no N11, premium or special codes). Limits are 1 call per number per hour, 3 per IP per hour, and 50 per day overall. Every call costs money, so the limits fail closed.

Errors are written to the server log. Visitors only see a generic message.

## Deploying

Deployment uses rsync over SSH with a key, like the other Namecheap sites.

1. One time: copy `scripts/deploy.env.example` to `scripts/deploy.env` and fill in the cPanel user, server, SSH port, key path, site folder and allowed branch. This file is never committed.
2. Run `composer install --no-dev --optimize-autoloader` so `vendor/` is ready. The server does not need Composer.
3. Commit your changes, then run `scripts/deploy.sh --dry-run` to preview.
4. Run `scripts/deploy.sh` and confirm.
5. One time on the server: create `config.php` and run `chmod 600 config.php`. Then check that `/config.php` returns 403 or 404 in a browser.

The script sends only committed files plus `vendor/`. It never uploads `config.php` or the README, and it never deletes anything on the server.

## Notes

- Remote support downloads link to Zoho Assist. If the deployment link is regenerated in Zoho, update the link in `index.html`.
- The client login link points to the PC Repair Tracker portal at `pcrt.appligeeks.com`.
- The old Bootstrap template version of this site is not part of this repository.
