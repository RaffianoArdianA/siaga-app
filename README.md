# SiagaPosko

Needs: XAMPP (PHP 8.2+), Composer, Git.

1. Start MySQL in XAMPP and create a database named `logistik`.
2. Run:

```
git clone https://github.com/USERNAME/REPO.git
cd REPO
composer install
copy .env.example .env
php artisan key:generate
php artisan migrate:fresh --seed
php artisan serve
```

3. Open http://localhost:8000/app.html

Accounts (password `password123`): petugas1, petugas2,
relawan1, relawan2, koor1, koor2, admin, pimpinan

Note: `migrate:fresh` erases the data in the database.
