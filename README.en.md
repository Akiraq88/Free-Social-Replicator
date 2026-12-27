# Free Social Replicator (FSR)

[Español](README.md) | **English**

![License: GPL v2](https://img.shields.io/badge/License-GPLv2-blue.svg)
![WordPress Version](https://img.shields.io/badge/WordPress-5.8%2B-21759B.svg)
![PHP Version](https://img.shields.io/badge/PHP-7.4%2B-777BB4.svg)
![Meta Graph API](https://img.shields.io/badge/Meta%20Graph%20API-v25.0-0081FB.svg)
[![CI](https://github.com/Akiraq88/Free-Social-Replicator/actions/workflows/ci.yml/badge.svg)](https://github.com/Akiraq88/Free-Social-Replicator/actions/workflows/ci.yml)

Free & open-source WordPress plugin that automatically replicates your posts and Custom Post Types to **Facebook Pages** and **Instagram Professional** accounts via the official **Meta Graph API** — with zero third-party SaaS fees or limits.

---

## Key Features

- **Direct Meta Graph API integration**: no Zapier, Make, or Buffer required.
- **Server-side image cards (GD + FreeType)**: generates `1080×1350` (4:5 portrait), `1080×1080` (square), and `1080×1920` (9:16 Stories) JPEG cards with bundled **Poppins** fonts, logo positioning, gradient opacity control, and live palette preview in Settings.
- **Zero-cost Meta API customization**:
  - Automatic **first comment link** on Facebook photo posts for better organic reach.
  - **Native Meta scheduling** (`scheduled_publish_time` on Facebook when delay ≥ 10 min).
  - **Facebook & Instagram Stories (9:16)** and automatic **Instagram Carousels** from post galleries.
  - **Synced deletion** on Facebook when a post moves to draft/trash.
  - **Custom Post Types (CPTs)** support and per-post Metabox overrides (title, captions, FB mode).
  - Dynamic caption variables: `{titulo}`, `{resumen}`, `{enlace}`, `{categoria}`, `{hashtags}`, `{tags}`, `{autor}`, `{fecha}`, plus per-category hashtag mapping.
  - Cached **basic engagement Insights** inside the post Metabox.
- **PHP & WordPress Security**:
  - Token encrypted at rest (`libsodium` / AES-256-CBC + HMAC-SHA256) or provided via `FSR_META_TOKEN` in `wp-config.php`.
  - Optional `FSR_META_APP_ID` / `FSR_META_APP_SECRET` constants to inspect real token expiry via `/debug_token` and warn 7 days in advance.
  - Bearer-only `Authorization` header, strict numeric ID & path validation, atomic `add_option()` locks, Apache 2.4 `.htaccess` protection in `uploads/fsr/`, and weekly retention cleanup.

---

## Requirements

- **PHP** 7.4+ (CI lint matrix covers PHP 7.4, 8.0, 8.1, 8.2, 8.3, and 8.4).
- **PHP extensions**: `GD` with FreeType (`imagettftext`), `cURL`, `OpenSSL` (and optionally `sodium`).
- **WordPress** 5.8+.

---

## Installation & Setup

1. Download `free-social-replicator.zip` from [Releases](https://github.com/Akiraq88/Free-Social-Replicator/releases) and upload it under **Plugins > Add New > Upload Plugin**.
2. Activate the plugin and open **Settings > Social Replicator**.
3. Follow the step-by-step Meta App guide in [`docs/guia-meta-graph.md`](docs/guia-meta-graph.md) (Spanish) to get your Page ID and long-lived Page Access Token.
4. Keep **Dry Run** enabled while verifying card generation and clicking **Test Meta Connection**, then disable it when ready.

Optional hardened constants for `wp-config.php`:

```php
define( 'FSR_META_TOKEN', 'your_page_access_token' );
define( 'FSR_META_APP_ID', 'your_app_id' );
define( 'FSR_META_APP_SECRET', 'your_app_secret' );
```

---

## License

GPLv2 or later. Bundled Poppins fonts are licensed under **SIL Open Font License 1.1**.
