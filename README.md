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

## Fill .env

APP_NAME=Laravel
APP_ENV=local
APP_KEY=
APP_DEBUG=true
APP_URL=http://localhost:8000

in this part : 
DB_CONNECTION=
# DB_HOST=127.0.0.1
# DB_PORT=
# DB_DATABASE=
# DB_USERNAME=
# DB_PASSWORD=
