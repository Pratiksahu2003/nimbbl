# Changelog

All notable changes to this project will be documented in this file.

The format is based on [Keep a Changelog](https://keepachangelog.com/en/1.1.0/),
and this project adheres to [Semantic Versioning](https://semver.org/spec/v2.0.0.html).

## [1.0.0] - 2026-06-24

### Added

- Laravel service provider with auto-discovery
- Nimbbl API v3 integration via official `nimbbl/nimbbl-sdk`
- Cached merchant token management
- `Nimbbl` facade and `NimbblManager` dependency injection
- Standard Checkout credential helper
- Built-in webhook and callback routes with signature verification
- Laravel events: `NimbblWebhookReceived`, `NimbblPaymentCallbackReceived`
- Database tables: `nimbbl_payments`, `nimbbl_payment_logs`
- Automatic payment recording and user activity audit logs
- Config publishing and migration support
- Full implementation documentation in `docs/`

### Author

- **Pratik Sahu** — pratiksahu1535@gmail.com

[1.0.0]: https://github.com/Pratiksahu2003/nimbbl/releases/tag/v1.0.0
