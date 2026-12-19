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

## Finish capture API

The mobile app sends a locally saved UUID as `run_key` when starting a race. Retrying that key returns the same active start and roster. A different keyed start is rejected while the race is active. The app sends the same key when ending the race, so retries cannot end a different run.

Send finishes to `POST /api/v1/events/{slug}/race/finish-captures` with the run key and a list of captures. Each capture has a client-generated UUID `operation_id`, integer `elapsed_ms`, and optional `attendee_id`. An identical replay returns the stored result. A conflicting batch is rejected without saving any part of that batch.

The participant response includes active run details and unassigned finishes. Assign one with `PATCH /api/v1/events/{slug}/race/finish-captures/{operation_id}` and the run key and attendee ID. Assignment preserves the capture time. A new race start invalidates the previous run key for writes. A completed race accepts replay of existing captures and assignment of existing No Bib times. The mobile outbox should sync new captures before ending the race.

## Prepared timing

A signed-in Organizer opens `POST /api/v1/events/{slug}/race/timing-plan` with a device UUID, selected attendee IDs, and the expected phone count. Other phones download the same plan from that endpoint using their own device UUIDs. This stores the start list and phone slots before race day.

Each phone submits the common `run_key` and `started_at_ms` to `POST /api/v1/events/{slug}/race/timing-start` with its device UUID on reconnection. The first accepted request activates the race. A different start time for the same key is rejected. Prepared finish and assignment requests include the registered `device_id`. The first synced finish is official when two phones capture one bib, and the alternate capture is retained.

Secondary phones submit `POST /api/v1/events/{slug}/race/timing-ready` after syncing. The lead phone can stop the race once every other phone has finished syncing. Use the run and device UUIDs for those requests.
