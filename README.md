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

## License

The Laravel framework is open-sourced software licensed under the [MIT license](https://opensource.org/licenses/MIT).

## Persyaratan Import Data Domba (XLSX/CSV)

- Pastikan ekstensi PHP `zip` aktif di `php.ini` (`extension=zip`) untuk membaca dan membuat berkas `.xlsx`.
- Atur batas unggahan di `php.ini`:
  - `upload_max_filesize = 10M`
  - `post_max_size = 12M`
- Jalankan queue worker agar job impor diproses: `php artisan queue:work`
- Pastikan `DB_QUEUE_RETRY_AFTER=600` di `.env` agar job impor dengan `timeout = 300` detik tidak diambil ulang oleh worker lain saat masih berjalan.

## Deploy ke Railway (Docker)

`Dockerfile` stage terakhir (`production`) dibangun Railway lewat [railway.json](railway.json). Satu container menjalankan nginx, PHP-FPM, queue worker, dan scheduler (supervisord). `docker-compose.yml` tetap untuk lokal (`target: runtime` dan `web`).

1. Buat project Railway, tambahkan service **MySQL** dan service dari repo ini.
2. Variabel service aplikasi:
   - `APP_KEY` (wajib; buat dengan `php artisan key:generate --show`)
   - `APP_URL` (domain Railway)
   - Database, pilih salah satu: `DB_URL=${{MySQL.MYSQL_URL}}`, atau isi `DB_HOST`/`DB_PORT`/`DB_DATABASE`/`DB_USERNAME`/`DB_PASSWORD` dari variabel MySQL. Bila keduanya kosong, entrypoint memetakan `MYSQLHOST`, `MYSQLPORT`, `MYSQLDATABASE`, `MYSQLUSER`, `MYSQLPASSWORD` otomatis.
   - Opsional: `SANCTUM_TOKEN_HARI_ADMIN`, `SANCTUM_TOKEN_HARI_PETERNAK`, `RUN_MIGRATIONS=false` (migrasi otomatis aktif secara default).
3. Buat akun admin pertama sekali saja lewat Railway shell (`UserSeeder` sengaja menolak berjalan di production):
   ```bash
   php artisan tinker --execute 'App\Models\User::forceCreate(["nama"=>"Admin","email"=>"admin@domain.com","password"=>"GantiPasswordKuat123","role"=>"admin","status"=>"aktif"]);'
   ```
4. Health check: `/up`. Log aplikasi ke stderr (terbaca di Railway Logs).

Catatan: jalankan **satu replica** (migrasi, queue worker, dan file impor sementara berada di container yang sama).
