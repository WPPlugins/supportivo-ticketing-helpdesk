# Supportivo Core

> Professional client support dashboard plugin for WordPress.

Supportivo turns any WordPress site into a branded client support portal. Clients submit tickets, upload files, and track support hours — all from a clean frontend portal.

**Plugin:** `supportivo-core`  
**Version:** 1.0.1  
**Author:** [Codiji](https://getsupportivo.com)  
**License:** Commercial (Free + PRO via Freemius)

---

## Features

### Free
- Full ticket system (categories, priority, status, messages)
- File attachments (secure storage outside /uploads)
- Support Hours tracking (manual)
- Email notifications
- Client profile page
- Greek + English out of the box
- Setup wizard

### PRO
- WooCommerce support hour packages
- Staff Management (supportivo_agent role, CSV import/export)
- Business templates (Developer, Designer, Accountant, Digital Agency)
- Custom ticket templates
- Hours expiry management

---

## Requirements

- WordPress 6.0+ (tested up to WordPress 7.0)
- PHP 7.4+ (tested up to PHP 8.5)
- WooCommerce (optional, for PRO packages)

---

## Installation

1. Upload `supportivo-core/` to `/wp-content/plugins/`
2. Activate via WordPress admin → Plugins
3. Follow the Setup Wizard

---

## Companion Theme

This plugin works standalone but is designed to be used with the **Supportivo Portal** theme (`supportivo-portal`) which provides a fully styled frontend portal with Tailwind CSS.

All templates are overrideable via child theme at `your-theme/supportivo/{template}.php`.

---

## Documentation

- [Architecture](docs coming soon at getsupportivo.com)
- [Hooks & Filters](docs coming soon at getsupportivo.com)
- [Roadmap](docs coming soon at getsupportivo.com)

---

## Development

```bash
# Clone
git clone https://github.com/codiji26/supportivo-core.git

# Place in WordPress plugins folder
cp -r supportivo-core /path/to/wordpress/wp-content/plugins/
```

### Key files
- `supportivo-core.php` — bootstrap
- `includes/class-supportivo-licensing.php` — Freemius + `supportivo_is_pro()`
- `includes/class-supportivo.php` — main class
- `includes/installers/class-supportivo-setup-wizard.php` — setup wizard

---

## License

Commercial plugin. Free version available on WordPress.org.  
PRO version via [getsupportivo.com](https://getsupportivo.com).  
Powered by [Freemius](https://freemius.com).
