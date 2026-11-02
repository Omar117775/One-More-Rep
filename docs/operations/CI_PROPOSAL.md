# CI proposal (OWNER APPROVAL REQUIRED)

Proposal only. It is intentionally NOT in `.github/workflows/`. Enabling it adds a CI vendor dependency and uses GitHub-hosted runner minutes; the owner must approve before the file is added. The PostgreSQL job depends on the PG integration suite env vars (see `docs/EXECUTION_STATE.md`, gate 1b); confirm the variable names and the test DB guard before enabling.

```yaml
name: ci
on:
  pull_request:
  push:
    branches: [main]

jobs:
  backend-sqlite:
    runs-on: ubuntu-latest
    defaults: { run: { working-directory: backend } }
    steps:
      - uses: actions/checkout@v4
      - uses: shivammathur/setup-php@v2
        with: { php-version: '8.4', extensions: 'mbstring, pdo_sqlite', coverage: none }
      - run: cp .env.example .env && composer install --no-interaction --prefer-dist
      - run: php artisan key:generate
      - run: vendor/bin/pint --test
      - run: php artisan test --compact

  backend-postgres:
    runs-on: ubuntu-latest
    defaults: { run: { working-directory: backend } }
    services:
      postgres:
        image: postgres:16
        env: { POSTGRES_PASSWORD: ci_only_password, POSTGRES_DB: omr_test }
        ports: ['5432:5432']
        options: >-
          --health-cmd "pg_isready -U postgres" --health-interval 5s --health-timeout 5s --health-retries 10
    env:
      DB_TEST_HOST: 127.0.0.1
      DB_TEST_DATABASE: omr_test
      DB_TEST_USERNAME: postgres
      DB_TEST_PASSWORD: ci_only_password
    steps:
      - uses: actions/checkout@v4
      - uses: shivammathur/setup-php@v2
        with: { php-version: '8.4', extensions: 'mbstring, pdo_pgsql', coverage: none }
      - run: cp .env.example .env && composer install --no-interaction --prefer-dist
      - run: php artisan key:generate
      - run: php artisan test --compact --testsuite=Integration

  mobile:
    runs-on: ubuntu-latest
    defaults: { run: { working-directory: mobile } }
    steps:
      - uses: actions/checkout@v4
      - uses: subosito/flutter-action@v2
        with: { channel: stable, cache: true }
      - run: flutter pub get
      - run: dart format --set-exit-if-changed lib test
      - run: flutter analyze
      - run: flutter test

  android-debug:
    runs-on: ubuntu-latest
    needs: mobile
    defaults: { run: { working-directory: mobile } }
    steps:
      - uses: actions/checkout@v4
      - uses: actions/setup-java@v4
        with: { distribution: temurin, java-version: '17' }
      - uses: subosito/flutter-action@v2
        with: { channel: stable, cache: true }
      - run: flutter pub get
      - run: flutter build apk --debug
```

Notes: no repository secrets are required; the PostgreSQL password is a throwaway CI value. Pin action versions by SHA once approved. Do not add deploy steps without a separate approval.
