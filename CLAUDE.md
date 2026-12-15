# JobBoardWP – notes for Claude and contributors

WordPress plugin (`jobboardwp.php`, PHP ≥ 7.2). Main code lives in `includes/`; the `JB()` singleton
(`includes/class-jb.php`) lazily creates services such as `JB()->common()->job()`, `JB()->options()`,
`JB()->install()`, `JB()->ajax()->jobs()`. Jobs are the `jb-job` post type (statuses `jb-expired`, `jb-preview`;
taxonomies `jb-job-type`, `jb-job-category`); employers get the `jb_employer` role.

## Tests

Integration tests run PHPUnit 9.6 with the official WordPress test suite (`WP_UnitTestCase`) against a
real WordPress + MySQL in Docker (`wp-env`). Each test runs in a DB transaction that is rolled back.

Requirements: Docker running, Node ≥ 22.13, `npm install` done once (provides `wp-env`).

```sh
npm run test:php:setup                          # once: start the tests environment, install PHPUnit in it
npm run test:php                                # run all tests; exit code ≠ 0 on failure
npm run test:php -- --filter JB_Core_InstallTest # a single class / test
npm run test:php -- --group security            # a group
npm run test:php -- --group known-bug           # confirmed, not yet fixed bugs (excluded by default)
npm run test:env:stop                           # stop containers (test:env:destroy removes them)
```

- The tests environment is configured in `.wp-env.tests.json` (ports 8891/8892, so it can run next to the
  Ultimate Member one on 8889/8890) and is separate from any dev site. Running PHPUnit wipes and reinstalls
  its database; do not point it at data you care about.
- Local overrides (PHP version, ports): `.wp-env.tests.override.json` (git-ignored).
- PHPUnit + Yoast Polyfills are installed **inside the container** from `tests/phpunit/composer.json`, so
  they always match the container PHP. Do not add them to the root `composer.json`.
- CI: `.github/workflows/phpunit.yml` runs the same commands on PHP 7.4 and PHP 8.4 with the latest WP.

### Layout

- `tests/phpunit/bootstrap.php` – loads the WP test suite, loads the plugin as `jobboardwp/jobboardwp.php`,
  runs the activation (`JB()->install()->activation()`: version, default settings, roles/caps, default job
  types) once per run, then reloads `wp_roles()` (`add_cap()` doesn't refresh loaded `WP_Role` objects).
- `tests/phpunit/includes/class-jb-unittestcase.php` – base class `JB_UnitTestCase`: `create_employer()`,
  `create_job()` (`meta` shortcut for `meta_input`), `set_request()` (POST data + `jb-frontend-nonce`),
  `call_ajax()` (runs an AJAX handler, returns the decoded JSON or -1). `set_up()` clears the in-memory
  `JB()->options()->options` cache and the request superglobals.
- `tests/phpunit/tests/<area>/<Name>Test.php` – tests; class names `JB_<Area>_<Name>Test`.

### Gotchas

- AJAX handlers are only hooked when `jb\ajax\Init` is created, which JB does on AJAX requests. Call the
  handler methods directly (`JB()->ajax()->jobs()->delete_job()`); to test hook registration create a new
  `jb\ajax\Init` (WP restores hooks after every test).
- `jb\ajax\Jobs::init_variables()` (per page) runs on `wp_loaded`; call it after `set_request()`.
- The WP test suite deletes all terms after each test class, so the default job types from the bootstrap
  activation are gone in later classes: create the terms you need in the test.

### Rules

- New logic or a bug fix comes with a test in the same change. A bug fix starts with a failing test.
- Extend `JB_UnitTestCase`, not `WP_UnitTestCase`. Use factories and the helpers; no hard-coded IDs.
- Combinations (roles × settings × expected result) go into a `@dataProvider` with named cases.
- Use `set_up()` / `tear_down()` (snake_case, from the polyfills), not `setUp()`.
- Tag security-relevant tests with `@group security`.
- A confirmed bug that is not fixed in the same change gets a failing test tagged `@group known-bug`
  (excluded by default in `phpunit.xml.dist`). The fix removes the tag.
- Keep the suite fast: no external HTTP, no `sleep()`.
- Code must stay PHP 7.2 compatible (`phpcs.xml` has PHPCompatibilityWP); tests need PHP ≥ 7.4.

## Coding standards

`vendor/bin/phpcs --standard=phpcs.xml <files>` (WordPress Coding Standards).
