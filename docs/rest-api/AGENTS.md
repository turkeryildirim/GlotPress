# AGENTS.md — the GlotPress REST API

Instructions for AI agents working on the REST API under `glotpress/v1`. The repo root
[AGENTS.md](../../AGENTS.md) holds the plugin-wide conventions — WordPress coding
standards, the PHP 7.4 floor, the develop base branch, the build and lint commands.
Read that first; this file covers only the REST layer.

The other two documents in this directory are the product: [README.md](README.md) is the
human-facing documentation and [openapi.yaml](openapi.yaml) is the machine-readable
contract. None of the three documents keeps counts, change history or the order things
were built in — git carries the history, the code carries the state, and every document
describes the API as it is now.

## Scope

The REST API exposes GlotPress's own data model over JSON: projects, translation sets,
originals, translations, glossaries, glossary entries, locales, permissions
and the calling user's editor settings. It serves clients that cannot drive the HTML
editor — translation tooling, import/export pipelines, dashboards.

Out of scope, deliberately:

- **Users.** WordPress owns them. There are no `/users/*` routes; identity is
  `/wp/v2/users/me` on WordPress 4.7 and later. The WordPress users API can resolve
  `user_id` values subject to its own access rules.
- **The legacy `/api/` routes and the HTML pages.** They stay untouched and alive. Some
  REST endpoints intentionally hand work to them (see the export rules below).
- **The core `/batch` endpoint.** The per-resource batch routes cover the bulk cases.

Shape conventions the whole API keeps:

- Flat collections scoped by query arguments (`/translation-sets?project_id=5`), never
  deep paths; only numeric IDs are addressable.
- Computed sub-resources stay nested on their item: `/projects/{id}/branch`,
  `/projects/{id}/strings`, `/locales/{slug}/projects`, `/translation-sets/{id}/import`.
- Success bodies are bare objects or arrays — no envelope.
- Reads are public, except `GET /settings` and `GET /permissions`, which need an
  authenticated caller; every write needs a logged-in caller with the matching GlotPress
  right.

## Where things are

| What | Where |
| --- | --- |
| Controllers | `gp-includes/rest/class-gp-rest-<resource>-controller.php`, one per resource. `loader.php` loads them on `rest_api_init`. Register routes through `gp_rest_register_route()`, never `register_rest_route()` directly, so the legacy argument rules apply where they are needed. |
| Compat layer | `GP_REST_Controller_Base` (`class-gp-rest-controller-base.php`) is the parent of `GP_REST_Controller` on every WordPress version; it supplies the schema and collection methods that `WP_REST_Controller` provides on newer releases, so one code path is under test. `rest-compat.php` holds the legacy argument validator: `gp_rest_use_legacy_args()` turns it on for WordPress before 5.7 (the check the `gp_rest_use_legacy_args` filter can override), and `gp_rest_register_route()` wraps each endpoint with it. The validator also answers `400 rest_invalid_json` for a malformed JSON body, as newer core does. |
| Shared behaviour | `GP_REST_Controller` (`gp-includes/rest/class-gp-rest-controller.php`). See the helper list below. |
| Error vocabulary | `gp-includes/rest/rest-errors.php`: `gp_rest_error_registry()` maps every code to its status; `gp_rest_error()` is the only error constructor. |
| Human docs | `docs/rest-api/README.md` — one section per endpoint: arguments, examples, status tables, the legacy differences. |
| Machine contract | `docs/rest-api/openapi.yaml` — generated, never hand-edited. |
| Contract generator | `bin/openapi-generate.py` — run against a live WordPress (see Commands). |
| Endpoint tests | `tests/phpunit/testcases/tests_rest/test_rest_<resource>.php`, one file per controller, plus `test_rest_contract.php` for the wire-level and OpenAPI drift assertions. |
| Test base class | `GP_UnitTestCase_REST` (`tests/phpunit/lib/testcase-rest.php`): `dispatch()` for response objects, `serve()` for a full `WP_REST_Server::serve_request()` pass over a `Spy_REST_Server`, `assertStatus()`, `assertErrorCode()`, `assertJsonContentType()`. |
| Live smoke environment | `bin/integration/` on the `rest-api-integration` branch: `setup.sh --reset` reseeds WordPress, `smoke.sh` walks every endpoint over real HTTP. |

Helpers every controller inherits from the base class — reuse these before writing a
new one:

- `check_authenticated()` / `check_permission()`: the authentication/authorisation
  split. `validate_locale()`: the shared locale-argument validator.
- `can_view_original()`: the hidden-original rule per row. `hidden_originals_sql()`: the
  same rule as an `AND` fragment for queries; keep the two in step.
- `get_project_or_error()`, `get_translation_set_or_error()`: load or answer the
  `glotpress_*_not_found` error. `not_found_error( $resource, $message )`,
  `forbidden_error()`, `invalid_locale_error()`, `invalid_param_error()`.
- `get_pagination()`, `add_pagination_headers()`, `get_pagination_route()` (override when
  a route is nested), `without_param_defaults()` for PATCH argument lists.
- `split_references()`, `nullable_string()`, `prepare_project_summary()` for row
  serialisation.
- Imports and exports: `import_format_keys()`; `validate_uploaded_file()` for the
  multipart endpoints; `with_temp_file()` writes request text to a temporary file, runs a
  callback and deletes the file in a `finally` block; `absolute_url()` and
  `export_file_response()` for the `export-file` pairs.

## Commands

```bash
# Unit suite (this host — wp-env does not work under rootless podman). Select test
# classes with --filter and the class name: the class names differ from the file names,
# so a file path does not select anything.
WP_TESTS_DIR=/tmp/opencode/wordpress-tests-lib vendor/bin/phpunit
WP_TESTS_DIR=/tmp/opencode/wordpress-tests-lib vendor/bin/phpunit --filter GP_Test_REST_Contract
WP_TESTS_DIR=/tmp/opencode/wordpress-tests-lib vendor/bin/phpunit --group locales

# Lint — the gate; the REST layer itself is warning-free, keep it that way:
composer lint

# Live environment (integration branch):
bin/integration/setup.sh --reset
bin/integration/smoke.sh

# Regenerate the OpenAPI contract after any route change:
python3 bin/openapi-generate.py http://localhost:8088
```

Test-environment quirks on this host, because they cost hours if rediscovered:

- The suite needs the MariaDB container (`docker run -d --name gp-tests-mysql …
  mariadb:10.11`) and `tests/phpunit/bin/install-wp-tests.sh`; the Fedora
  `mysql`/`mysqladmin` clients force TLS and need a `--skip-ssl` shim in `PATH`.
- `install-wp-tests.sh` writes `ABSPATH` without a trailing slash when `WP_CORE_DIR`
  lacks one — use a trailing slash or the bootstrap cannot include `wp-settings.php`.
- Never run PHPUnit in parallel: the runs share one test database and corrupt it. Use one
  run at a time, with a lock if several agents share the host.
- There is no CI job for an old WordPress version: the test bootstrap of WordPress before
  5.9 refuses PHPUnit 9. The legacy argument validator is therefore tested on modern
  WordPress by forcing it through the `gp_rest_use_legacy_args` filter.

**What the drift guard covers.** `GP_Test_REST_Contract` compares the registered routes with
`openapi.yaml`: every path and method, the operation IDs, and — for each operation — the
argument names, `required`, `type`, `enum`, `default`, `minimum`, `maximum`, `minItems`,
`maxItems` and the array `items` and object `properties` types, read from the path and query
parameters or the request body schema, wherever the generator places each argument. It
also checks that every error code in a README status table is registered (or a core code)
with the status the table gives. It does not check descriptions, summaries, response
schemas or which error codes an operation lists, so those need a regeneration and a read
of the diff.

Branches: code, tests and documentation live on `rest-api-v1`; `rest-api-integration`
carries only the smoke environment and merges `rest-api-v1` in.

## Contract rules that must not drift

**Authentication and authorisation.** WordPress authenticates (cookie plus `X-WP-Nonce`,
Application Passwords on WordPress 5.6 and later, or an authentication plugin); GlotPress authorises through
`GP_Permission::current_user_can()`, so the `gp_pre_can_user`/`gp_can_user` filters keep
working. Unauthenticated callers get `401 rest_forbidden`; authenticated callers without
the right get `403 glotpress_forbidden`. `/settings` follows the WordPress convention
instead and answers `401 rest_not_logged_in`. A `403` never confirms a resource exists —
hidden and missing resources both answer `404`.

**Errors.** Codes are stable and part of the public contract: `glotpress_`-prefixed
snake_case, plus reused WordPress core codes (`rest_no_route`, `rest_invalid_param`,
`rest_missing_callback_param`, `rest_forbidden`, `rest_invalid_json`). The status of every
code is defined in `gp_rest_error_registry()` and nowhere else — a new code is added there
first. Missing resources answer `glotpress_<resource>_not_found`, which matches by pattern
instead of by registry entry. Controllers build errors only through `gp_rest_error()`; a
code that is neither registered nor a `not_found` code triggers `_doing_it_wrong()` and
answers `500`. `GP_Test_REST_Errors` pins both directions: every code a controller uses is
registered, and every registered code is used. Remove a code from the registry when its
last use goes, and document each new code in the README's status tables, which the
contract test checks against the registry.

**Pagination.** Collections report `X-WP-Total` and `X-WP-TotalPages` always, and the
RFC 5988 `Link` header (`first`/`prev`/`next`/`last`) when the request is paged by `page`, which
is the default — never when it uses `offset`. `prev` is omitted on page 1 and clamped to the last page
beyond the end. `Link` URLs keep the request's filters. `per_page` defaults to 10, caps at 100. `page` and
`offset` together are a `400 glotpress_invalid_pagination`.

**Hidden originals.** Originals with priority `-2` are invisible to callers who cannot
write to the project: omitted from collections and counts, and `404` on item routes.
The rule lives in `can_view_original()` and is judged per endpoint on the project the
caller addressed.

**Reads.**

- Locales and formats are static registries, not database tables; `GET /locales?in_use`
  reproduces the legacy "only locales with a set" behaviour on request.
- `GET /locales/{slug}/projects` returns one flat row per project with a set — no
  rollups. The rollup is a different resource: `GET /locales/{slug}/projects/progress`
  adds a project's sub-tree together, orders by any count and filters by an inclusive
  percent band; both must stay consistent with `GP_Route_Locale::single()`.
- `GET /projects/{id}/strings` is the editor's filter toolbar over REST: the
  `translated`/`untranslated`/`waiting`/`fuzzy`/`warnings`/`all` values map one to one
  onto the queries `GP_Translation::for_translation()` runs for the toolbar links, so
  the rows and `GP_Translation_Set`'s counts cannot disagree. `untranslated` means no
  translation that is not `rejected` or `old`. `translation_set_id` narrows the
  collection to one set.
- Translation rows carry a `user` summary — id, login, display name, nicename — and
  never an email address or a role. The same privacy rule holds everywhere a user is
  serialized.
- Glossary entries never expose the editor-only fields (`last_edited_by`,
  `user_login`, `user_display_name`).

**Writes.**

- `POST /translations` always creates a new row — history is the point. An identical
  current/waiting/fuzzy translation, or one identical to content that was rejected,
  answers `409 glotpress_duplicate_translation`. Approving supersedes the previous
  current row as `old`.
- A `POST /translations` for an original the caller may not see answers
  `404 glotpress_original_not_found` before any other check, even when the original
  belongs to another project; a visible original of another project is
  `400 rest_invalid_param`.
- `before_date_added` keeps its name because it mirrors the legacy
  `GP_Translation::for_translation()` filter, whose meaning is "added after".
- The batch routes take at most 100 `ids`; more is `400 rest_invalid_param`.
- `PATCH /translations/{id}` moves a status and nothing else; changing the text is a
  new `POST`. Its `translations` argument exists only to be rejected with
  `400 rest_invalid_param`. The gate is the legacy `set_status` gate: the author of a waiting row may
  withdraw or re-flag it, judging needs the approve right.
- Update endpoints change only the sent keys. Argument lists reused from a create
  endpoint go through `without_param_defaults()` — WordPress would inject a create-only
  default for an unsent key and overwrite stored values.
- `POST /projects` needs `write` on the parent (global write or admin for top level);
  moving a project also needs `write` on the new parent and refuses moves under itself
  or its own sub-tree. A PATCH that sends the parent the project already has is not a
  move, so a writer of a top-level project can send `parent_project_id: null` back.
  `name` is required on POST and optional on PATCH; an empty name is
  `422 glotpress_invalid_project`. `DELETE /projects/{id}` is guarded by
  `409 glotpress_project_has_children` with the counts in `data` unless `force=true`.
  A translation set blocks deletion even when it has no translations.
- A set glossary needs the approve right on the set. A locale glossary needs the
  validator right for the locale alone — `gp_can_create_locale_glossary()` — and when
  that right is missing the answer is `403 glotpress_cannot_create_locale_glossary`; a
  missing right is never silently skipped. A GlotPress administrator holds the validator
  right implicitly, so administrators can create locale glossaries. Glossary entry
  writes need the approve right on the set.
- `POST /translation-sets/batch` creates sets from `locales[]` or `sets[]` and never
  removes anything.
- Permissions: the `action` enum is frozen to the actions the codebase actually checks
  (`read`, `write`, `approve`, `delete`, `edit`, `import-waiting`, `admin`);
  `object_type` and `object_id` are sent together or not at all; a duplicate grant is a
  `409`. Project writers may grant and revoke scoped validator `approve` permissions.
  Other grants and revocations require GlotPress `admin`. Permission rows are not public,
  so `DELETE /permissions/{id}` mirrors `GET /permissions`: a caller who could not see the
  row there (`can_view_permission()`) gets the same `404 glotpress_permission_not_found`
  as for a missing row, and only a caller who can see it but may not delete it gets
  `403 glotpress_forbidden`.
- An unknown locale in `POST /translation-sets` or `POST /glossaries` is
  `400 glotpress_invalid_locale`, the code the locale filters answer.
- Discarding a warning removes the key from every plural form, and fires the legacy
  `gp_warning_discarded` action.

**Imports and exports.**

- Every import/export direction has two endpoints — a JSON `content` body and a
  multipart `*-file` upload — so every REST response stays JSON. Importable formats
  exclude `php`, which is export-only.
- The import gates mirror the legacy forms: importing translations with
  `status=current` needs the approve right, `status=waiting` needs `import-waiting`;
  originals imports need `write` on the project.
- Exports are public, like the legacy downloads: the legacy export routes have no
  permission check. `export-file` answers `{ url, format, filename }` where `url` points at
  the legacy non-REST download route — that coupling is the design, and renaming or
  removing those routes means changing `export-file` with them. The URL is built from
  `gp_url()` with only the scheme and host prefixed (`absolute_url()`), never
  `home_url( gp_url() )`, which repeats the path of a subdirectory install. A test in each
  of the translation-set and glossary-entry suites pins the URL against the legacy
  router's pattern.

**Settings.** Only the three editor settings are exposed (`per_page`, `default_sort`,
`timezone`). The PATCH is partial, a sent `default_sort` merges with the stored keys,
and a timezone equal to the site's is deleted rather than stored, so the user keeps
following the site.

## Adding or changing an endpoint

1. Implement in the resource controller; reuse the base helpers listed above. Public
   reads use `__return_true`; `GET /settings` and `GET /permissions` and every write get a
   real `permission_callback` that starts from `check_authenticated()` (or
   `check_authentication()` for the self-scoped settings).
2. Register the item schema on the route with `'schema' => array( $this,
   'get_public_item_schema' )` — the OpenAPI generator reads it from there.
3. Tests in the controller's `test_rest_<resource>.php`: the happy path at the wire
   level (status, the headers the endpoint sets, pagination where it applies) and every
   failure path the endpoint documents.
4. Document it in `README.md` — arguments, an example, the status table, the legacy
   differences.
5. Update the README status tables first — the generator scrapes the error responses from
   them — then regenerate `openapi.yaml` with `bin/openapi-generate.py` against a live
   site that serves the current code (check an OPTIONS request for an argument you just
   changed; a stale opcache or a different mount serves old routes). The generator lists the
   accepted file formats of the multipart endpoints from the `format` enum of their JSON
   twins, so a format registered by a plugin needs no edit there.
6. Run the full suite and `composer lint`, reset and run the smoke environment on the
   integration branch, and commit code, tests and documentation together on
   `rest-api-v1`.
