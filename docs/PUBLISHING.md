# Publishing Guide

How to publish **Laravel Nimbbl** to GitHub and Packagist for public use.

**Author:** Pratik Sahu · pratiksahu1535@gmail.com  
**Repository:** https://github.com/Pratiksahu2003/nimbbl

---

## Package Identity

| Field | Value |
|-------|-------|
| Composer name | `pratiksahu/laravel-nimbbl` |
| Namespace | `Nimbbl\Laravel\` |
| License | MIT |
| Author | Pratik Sahu |
| Email | pratiksahu1535@gmail.com |

---

## Pre-publish Checklist

- [x] `composer.json` — name, author, license, keywords, support URLs
- [x] `README.md` — installation, features, author info
- [x] `LICENSE` — MIT with copyright
- [x] `CHANGELOG.md` — version history
- [x] `docs/` — implementation guides
- [ ] Git tag `v1.0.0`
- [ ] GitHub release
- [ ] Packagist submission

---

## Step 1 — Push to GitHub

```bash
cd C:\Users\NXTGN\Desktop\nimbbl

git add .
git commit -m "Release v1.0.0: Laravel Nimbbl payment gateway package"
git tag v1.0.0
git push origin main
git push origin v1.0.0
```

Ensure these files are **not** committed:

- `vendor/`
- `.env`
- `composer.lock` (optional for libraries — many packages exclude it)

---

## Step 2 — Create GitHub Release

1. Go to https://github.com/Pratiksahu2003/nimbbl/releases
2. Click **Draft a new release**
3. Tag: `v1.0.0`
4. Title: `v1.0.0 — Initial Release`
5. Description: copy from `CHANGELOG.md`
6. Publish release

---

## Step 3 — Submit to Packagist

1. Create account at https://packagist.org
2. Click **Submit**
3. Enter repository URL:

```
https://github.com/Pratiksahu2003/nimbbl
```

4. Packagist reads `composer.json` automatically
5. Enable **GitHub Hook** for auto-updates on new tags

After approval, users install with:

```bash
composer require pratiksahu/laravel-nimbbl
```

---

## Step 4 — Verify Installation

In a fresh Laravel app:

```bash
composer require pratiksahu/laravel-nimbbl
php artisan vendor:publish --tag=nimbbl-config
php artisan migrate
```

```bash
php artisan tinker
>>> Nimbbl::merchantToken();
```

---

## Versioning

Follow [Semantic Versioning](https://semver.org/):

| Change | Version bump |
|--------|--------------|
| Bug fix | PATCH — `1.0.1` |
| New feature (backward compatible) | MINOR — `1.1.0` |
| Breaking change | MAJOR — `2.0.0` |

Update `CHANGELOG.md` and create a new Git tag for each release.

---

## README Badges (after Packagist)

Add to README once published:

```markdown
[![Latest Version on Packagist](https://img.shields.io/packagist/v/pratiksahu/laravel-nimbbl.svg)](https://packagist.org/packages/pratiksahu/laravel-nimbbl)
[![Total Downloads](https://img.shields.io/packagist/dt/pratiksahu/laravel-nimbbl.svg)](https://packagist.org/packages/pratiksahu/laravel-nimbbl)
```

---

## Support Channels

List these in your GitHub repo **About** section:

- Documentation: `README.md` + `docs/`
- Issues: https://github.com/Pratiksahu2003/nimbbl/issues
- Email: pratiksahu1535@gmail.com
- Nimbbl official: https://docs.nimbbl.tech/

---

## Legal Note

This package is a community Laravel wrapper for Nimbbl APIs. It is not officially affiliated with Nimbbl Technologies. Nimbbl is a trademark of its respective owner. Use the official [Nimbbl PHP SDK](https://github.com/nimbbl-tech/nimbbl-php-sdk) under the hood.
