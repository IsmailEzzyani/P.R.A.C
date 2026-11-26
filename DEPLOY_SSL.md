# PRAC — SSL Certificate Setup (Let's Encrypt)

This guide explains how to obtain and install a free **Let's Encrypt** SSL
certificate for the PRAC website so it can be launched with real money over
HTTPS only.

## 1. Prerequisites

- A real domain name (e.g. `prac.com`) pointed at your server's public IP
  via an `A` record.
- A Linux server with Apache or Nginx (recommended for production).
  *(Laragon on Windows is fine for development, but production should run on
  a Linux VPS such as DigitalOcean, Hetzner, or AWS.)*
- Port 80 and 443 open in the firewall.

## 2. Install Certbot

### Ubuntu / Debian (Apache)

```bash
sudo apt update
sudo apt install certbot python3-certbot-apache -y
```

### Ubuntu / Debian (Nginx)

```bash
sudo apt install certbot python3-certbot-nginx -y
```

### CentOS / RHEL / AlmaLinux

```bash
sudo yum install epel-release -y
sudo yum install certbot python3-certbot-apache -y
```

## 3. Obtain the Certificate

```bash
sudo certbot --apache -d prac.com -d www.prac.com
```

Certbot will:

1. Verify domain ownership (HTTP-01 challenge).
2. Ask for an email address (used for expiry warnings).
3. Automatically edit the Apache/Nginx config to enable HTTPS.
4. Redirect all HTTP traffic to HTTPS.

## 4. Enable the HTTPS Redirect in PRAC

After certbot succeeds, two redirects are already active:

1. **Apache**: certbot adds the redirect to the virtual host config.
2. **Application**: `config.php` forces HTTPS + sends HSTS when
   `APP_ENV=production` is set in `.env`.
3. **`.htaccess`**: uncomment the "FORCE HTTPS" block in `.htaccess`
   as an extra safety net.

Also set the production environment variable in `.env`:

```env
APP_ENV=production
```

## 5. Auto-Renewal

Let's Encrypt certificates are valid for **90 days**. Certbot installs a
renewal timer automatically. Test it with:

```bash
sudo certbot renew --dry-run
```

Add a cron job as a fallback (runs twice a day):

```cron
0 3,15 * * * certbot renew --quiet --post-hook "systemctl reload apache2"
```

## 6. Verify

After installation, check the site with:
- <https://www.ssllabs.com/ssltest/> — should rate the site A or A+.
- Browser address bar should show the padlock icon.

## 7. Windows / Laragon (Development Only)

For local HTTPS testing with Laragon:

1. Laragon → **SSL** → **Self-signed SSL** (creates a local certificate).
2. Or use `mkcert` for a locally-trusted certificate:

```bash
mkcert -install
mkcert prac-siteweb-copy.test
```

> ⚠️ Self-signed certificates are **not** valid for production.
> Always use Let's Encrypt on the production server.
