# Running the Building Manager tests

Run `bash tests/run.sh` from the repository root. The script builds the frontend, runs the JavaScript and browser tests, creates an isolated Laravel application, applies migrations to a new MySQL database, runs PHPUnit and exercises the real API through Chromium. Any failed step returns a nonzero exit code. The GitHub Actions jobs run independently so a failure in one layer still leaves results for the others.

## Prerequisites

- Use Bash on Linux, macOS or WSL2. On Windows, enable Docker Desktop integration for the WSL distribution and install the command-line tools inside WSL.
- Use PHP 8.3 or 8.4 with PDO MySQL, mbstring, XML/DOM, fileinfo, GD, ZIP, intl and bcmath. Install Composer 2, unzip, Node.js 24, npm and Docker.
- Leave loopback ports 18080 and 18081 free. The browser runner refuses to reuse an existing server. The database container gets a random loopback port.
- The initial run downloads dependencies, a database image and Chromium. On a minimal Linux machine run `cd frontend && npm ci && npx playwright install --with-deps --only-shell chromium` first. To use an existing Chromium binary, set `PLAYWRIGHT_CHROMIUM_EXECUTABLE_PATH` to its absolute path.

No app server, configured mail server, Docker Compose project, database dump or production credentials are needed.

## Commands

| From the repository root | What runs |
| --- | --- |
| `bash tests/run.sh` | All layers with MySQL 8.0 |
| `bash tests/run.sh api` | Migrations, unit and API tests only |
| `bash tests/run.sh api --filter PaymentTest` | A single PHPUnit class |
| `bash tests/run.sh api --order-by=random --random-order-seed=885` | Repeatable test-order check |
| `BM_TEST_ENGINE=mysql84 bash tests/run.sh api` | MySQL 8.4 |
| `BM_TEST_ENGINE=mariadb bash tests/run.sh api` | MariaDB 11.8 |
| `bash tests/run.sh web` | Production build, Node tests and Chromium with simulated API responses |
| `bash tests/run.sh live` | Build, migrations, sample seeder and Chromium with the real API |
| `cd frontend && npm test` | Fast frontend rerun after installing dependencies and Chromium |

The frontend commands that use the main runner refresh `frontend/node_modules` with `npm ci` and regenerate `frontend/dist`. The browser tests exercise Vite on localhost. The production build is a separate compilation check.

## Data isolation

The runner installs a pinned Laravel 11.6.1 project skeleton in a temporary directory. It copies the application directories over that skeleton and uses the dependencies in `tests/api/composer.lock`, including framework 11.57.2. Sanctum migrations come from the locked package. No local app environment file or cached Laravel configuration is copied. The runner generates a key, uses in-memory mail, sessions and cache, and sets Asia/Kolkata time. PHP feature tests use transactions and a fixed clock. Browser tests use the sample seeder on this disposable database. Live tests change the temporary passwords of different sample users and run once each on a fresh database.

Default runs start a new database container without project mounts and remove it on exit. The runner checks for an empty schema before running migrations. It never runs `migrate:fresh`, drops tables or calls the app's backup or restore scripts.

For an isolated server provisioned by a test worker, set `BM_TEST_PORT` to its **nonstandard loopback port**. This skips Docker. The worker must provide an empty `building_manager_test` database and a user named `bm_test` with password `bm_test`, limited to this database. The runner rejects port 3306 and populated schemas. The worker owns cleanup and must supply a fresh database each time. Never use this option with a business database.

## Results and troubleshooting

The runner writes JUnit XML to `test-results/` for the selected layers. Failed browser tests retain a screenshot and trace there. Open one with `cd frontend && npx playwright show-trace /absolute/path/to/trace.zip`. Treat traces as private because they can include test sessions. GitHub Actions uploads each job's results for seven days on pushes, pull requests and manual runs. Set required status checks in branch protection if your team wants to enforce them.

- If an API test fails, rerun it with `--filter` and inspect the first database or validation error. Several tests create invoices in their setup.
- If the default database fails to start, confirm Docker can pull the configured image and bind a random local port. A failed run leaves the project database untouched.
- When the application changes runtime versions, update both the project skeleton version in the runner and the test lock. Review `composer audit --locked` from `tests/api` before changing the framework. The Laravel 11 lock reproduces this application for local tests only. Composer reported advisories on this branch. Do not copy this lock into a production build.

## Adding coverage

Use `tests/api/Unit` for pure calculations and `tests/api/Feature` for SQL, API responses, mail and file handling. Extend `Tests\TestCase` for feature tests. Its fixtures create one building, tenant, lease and occupied office. Always use the generated IDs. Add browser tests with deterministic responses under `frontend/tests/browser`. Put cross-layer scenarios in `frontend/tests/live` and avoid relying on the previous test's state. The live scenarios use separate seeded identities. Prefer adding an independent fixture if a new test requires another first login.
