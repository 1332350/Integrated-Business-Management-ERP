<p align="center"><a href="https://laravel.com" target="_blank"><img src="https://raw.githubusercontent.com/laravel/art/master/logo-lockup/5%20SVG/2%20CMYK/1%20Full%20Color/laravel-logolockup-cmyk-red.svg" width="400" alt="Laravel Logo"></a></p>

<p align="center">
<a href="https://github.com/laravel/framework/actions"><img src="https://github.com/laravel/framework/workflows/tests/badge.svg" alt="Build Status"></a>
<a href="https://packagist.org/packages/laravel/framework"><img src="https://img.shields.io/packagist/dt/laravel/framework" alt="Total Downloads"></a>
<a href="https://packagist.org/packages/laravel/framework"><img src="https://img.shields.io/packagist/v/laravel/framework" alt="Latest Stable Version"></a>
<a href="https://packagist.org/packages/laravel/framework"><img src="https://img.shields.io/packagist/l/laravel/framework" alt="License"></a>
</p>

## About Laravel

Laravel is a web application framework with expressive, elegant syntax. We believe development must be an enjoyable and creative experience to be truly fulfilling. Laravel takes the pain out of development by easing common tasks used in many web projects, such as:

- [Simple, fast routing engine](https://laravel.com/docs/routing).
- [Powerful dependency injection container](https://laravel.com/docs/container).
- Multiple back-ends for [session](https://laravel.com/docs/session) and [cache](https://laravel.com/docs/cache) storage.
- Expressive, intuitive [database ORM](https://laravel.com/docs/eloquent).
- Database agnostic [schema migrations](https://laravel.com/docs/migrations).
- [Robust background job processing](https://laravel.com/docs/queues).
- [Real-time event broadcasting](https://laravel.com/docs/broadcasting).

Laravel is accessible, powerful, and provides tools required for large, robust applications.

## Learning Laravel

Laravel has the most extensive and thorough [documentation](https://laravel.com/docs) and video tutorial library of all modern web application frameworks, making it a breeze to get started with the framework.

In addition, [Laracasts](https://laracasts.com) contains thousands of video tutorials on a range of topics including Laravel, modern PHP, unit testing, and JavaScript. Boost your skills by digging into our comprehensive video library.

You can also watch bite-sized lessons with real-world projects on [Laravel Learn](https://laravel.com/learn), where you will be guided through building a Laravel application from scratch while learning PHP fundamentals.

## Agentic Development

Laravel's predictable structure and conventions make it ideal for AI coding agents like Claude Code, Cursor, and GitHub Copilot. Install [Laravel Boost](https://laravel.com/docs/ai) to supercharge your AI workflow:

```bash
composer require laravel/boost --dev

php artisan boost:install
```

Boost provides your agent 15+ tools and skills that help agents build Laravel applications while following best practices.

## Contributing

Thank you for considering contributing to the Laravel framework! The contribution guide can be found in the [Laravel documentation](https://laravel.com/docs/contributions).

## Code of Conduct

In order to ensure that the Laravel community is welcoming to all, please review and abide by the [Code of Conduct](https://laravel.com/docs/contributions#code-of-conduct).

## Security Vulnerabilities

If you discover a security vulnerability within Laravel, please send an e-mail to Taylor Otwell via [taylor@laravel.com](mailto:taylor@laravel.com). All security vulnerabilities will be promptly addressed.

## ERP Module 01: Company and Branch Management

The module provides an administrator-only company profile, branch and warehouse management, and a dashboard. Administrators can sign in at `/login`; there is no public registration.

### Initial setup

1. Configure `DB_CONNECTION=pgsql` and the PostgreSQL values in the ignored `.env`. For an IPv4-only Codespace, use the exact hostname, port, and username shown under Supabase **Connect → Session pooler**. `DB_HOST` must contain only the hostname, not an `https://` project URL. Keep `DB_SSLMODE=require`.
2. After confirming the Supabase connection and reviewing pending migrations, apply additive migrations with `php artisan migrate`.
3. Create or promote an administrator with `php artisan erp:make-admin admin@example.com --name="ERP Administrator"`. The command prompts for a password and confirmation without echoing either; passwords must be at least 12 characters.
4. Sign in at `/login`, create the company profile, then seed the initial branches and warehouse with `php artisan db:seed --class=CompanyBranchSeeder`. This is idempotent and creates Head Office (`HO`), Shop 01 (`SHOP01`), Shop 02 (`SHOP02`), and Central Warehouse (`WH01`) under Head Office without overwriting existing location details.
5. Run `php artisan storage:link` to serve uploaded company logos, and `npm run build` to compile the Bootstrap interface.

Company settings are maintained as one company profile from the dashboard. Branch and warehouse codes are normalized to uppercase and unique. Branches with warehouses cannot be deleted; deactivate them instead. Future transaction tables should use restrictive foreign keys to branches/warehouses so transaction history cannot be orphaned.

Run the module tests with `php artisan test --filter=CompanyBranchManagementTest`. Tests use the configured in-memory SQLite test database and do not require Supabase credentials.

## License

The Laravel framework is open-sourced software licensed under the [MIT license](https://opensource.org/licenses/MIT).
