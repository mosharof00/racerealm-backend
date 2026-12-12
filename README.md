# Race Realm backend and admin

Laravel provides the mobile REST API and hosts the existing React/Inertia admin site. Participant and Organizer workflows use the native app.

## Local development

Use PHP 8.5 with Composer, Node 24 and SQLite. Work with a synthetic database and keep environment files local.

```sh
composer install
npm ci
cp .env.example .env
touch database/database.sqlite
php artisan key:generate
php artisan jwt:secret
php artisan migrate --seed
npm run build
php artisan serve --host=127.0.0.1 --port=8775
```

Set `APP_URL=http://127.0.0.1:8775` for direct local use. Set `INITIAL_ADMIN_EMAIL` and `INITIAL_ADMIN_PASSWORD` in the local environment to provision an initial admin with `php artisan db:seed --class=UserSeeder`. The password must have at least 12 characters. The normal database seed creates roles and reference data. For automated verification run `php artisan test --compact`.

For the native timer integration test, set `RACE_REALM_DEMO_PASSWORD` in your local environment and run `php artisan db:seed --class=LocalRaceDemoSeeder`. The fixture creates separate Android and iOS test events and synthetic accounts on the `racerealm.test` domain.

Keep development on `mosharof_dev`. Reserve merges to `main` for approved changes.
