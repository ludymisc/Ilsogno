## Quick Migrate Guide

```bash
git clone https://github.com/ludymisc/Ilsogno
cd ilsogno-app

composer install
npm install
npm run build

cp .env.example .env
php artisan key:generate
```