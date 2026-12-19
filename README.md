# Nakhoda

Nakhoda is an agency workspace for insurance and takaful teams. A leader publishes the agency’s approved knowledge; an agent can ask a question against it, practise a fictional sales conversation, review a recording, or track clients. Platform administrators manage agencies, manual subscriptions and access in a separate console. This is a training and agency-management product, not an automated prospect-contact service.

**Start here:** [what is live and what is not proved](docs/progress.md) · [next session](docs/SESSION-HANDOFF.md) · [documentation map](docs/README.md).

## How the project fits together

| Area | Responsibility |
| --- | --- |
| [Backend](backend/) | Laravel API, cookie-based Sanctum sessions, agency and role boundaries, knowledge publishing and retrieval, queues, billing and access records. PostgreSQL with pgvector stores relational and retrieval data. |
| [Frontend](frontend/) | One Next.js app serves agent, leader and platform-admin workflows. Browser calls use the same-origin API proxy; server-side AI calls have separate authorization and funding checks. |
| [Contracts](contracts/) and [design system](design-system/MASTER.md) | Shared cross-app contracts and UI conventions. Read the app-specific instructions before changing either side of an API. |

For requirements, see the [product brief](docs/prd.md). For why a particular implementation or provider was chosen, use the [decision index](docs/adr.md); for the released state use [progress](docs/progress.md), not the original build plan.

## Local development

Use PHP 8.4, Composer, Node.js 22/npm and Docker Compose (PostgreSQL/pgvector). Start from the repository root. The commands below assume a **new, disposable local checkout**: before migrating or seeding, check that the backend environment points to the local Compose database, never a shared or production database.

```sh
cd backend
cp .env.example .env
docker compose up -d
composer install
php artisan key:generate
php artisan migrate --seed
php artisan serve --port=8000
```

In another terminal, from the repository root:

```sh
cd frontend
cp .env.local.example .env.local
npm ci
npm run dev
```

The [local seeder](backend/database/seeders/DatabaseSeeder.php) defines synthetic accounts for development. Starting the two web servers does not configure external providers or run queued work. For tests, release gates and procedures, see the [development workflow](docs/development-workflow.md) and [runbooks](docs/README.md). Keep environment files, real credentials and agency data out of Git.
