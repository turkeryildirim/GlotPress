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
originals, translations, glossaries, glossary entries, locales, permissions, object meta
and the calling user's editor settings. It serves clients that cannot drive the HTML
editor — translation tooling, import/export pipelines, dashboards.

Out of scope, deliberately:

- **Users.** WordPress owns them. There are no `/users/*` routes; identity is
  `/wp/v2/users/me`, and every `user_id` a client sees resolves through the WordPress
  users API.
- **The legacy `/api/` routes and the HTML pages.** They stay untouched and alive. Some
  REST endpoints intentionally hand work to them (see the export rules below).
- **The core `/batch` endpoint.** The per-resource batch routes cover the bulk cases.

Shape conventions the whole API keeps:

- Flat collections scoped by query arguments (`/translation-sets?project_id=5`), never
  deep paths; only numeric IDs are addressable.
- Computed sub-resources stay nested on their item: `/projects/{id}/branch`,
  `/projects/{id}/strings`, `/locales/{slug}/projects`, `/translation-sets/{id}/import`.
- Success bodies are bare objects or arrays — no envelope.
- Public reads; every write needs a logged-in caller with the matching GlotPress right.

## Where things are

| What | Where |
| --- | --- |
| Controllers | `gp-includes/rest/class-gp-rest-<resource>-controller.php`, one per resource. `loader.php` requires them and registers routes inside the `rest_api_init` callback — never at bootstrap, because `WP_REST_Controller` does not exist on WordPress 4.6. |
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
- `can_view_original()`: the single hidden-original rule.
- `not_found_error( $resource, $message )`, `forbidden_error()`,
  `invalid_locale_error()`, `invalid_param_error()`.
- `get_pagination()`, `add_pagination_headers()`, `get_pagination_route()` (override when
  a route is nested), `without_param_defaults()` for PATCH argument lists.
- `split_references()`, `nullable_string()` for row serialisation;
  `import_format_keys()`, `export_file_response()` for the import/export pairs.

## Commands

```bash
# Unit suite (this host — wp-env does not work under rootless podman):
WP_TESTS_DIR=/tmp/opencode/wordpress-tests-lib vendor/bin/phpunit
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
- Run PHPUnit sequentially. Parallel runs corrupt the shared test database.

Branches: code, tests and documentation live on `rest-api-v1`; `rest-api-integration`
carries only the smoke environment and merges `rest-api-v1` in.

## Contract rules that must not drift

**Authentication and authorisation.** WordPress authenticates (cookie plus `X-WP-Nonce`,
Application Passwords, any auth plugin); GlotPress authorises through
`GP_Permission::current_user_can()`, so the `gp_pre_can_user`/`gp_can_user` filters keep
working. Unauthenticated callers get `401 rest_forbidden`; authenticated callers without
the right get `403 glotpress_forbidden`. `/settings` follows the WordPress convention
instead and answers `401 rest_not_logged_in`. A `403` never confirms a resource exists —
hidden and missing resources both answer `404`.

**Errors.** Codes are stable and part of the public contract: `glotpress_`-prefixed
snake_case, plus reused WordPress core codes (`rest_no_route`, `rest_invalid_param`,
`rest_missing_callback_param`, `rest_forbidden`). The status of every code is defined in
`gp_rest_error_registry()` and nowhere else — a new code is added there first. Missing
resources answer `glotpress_<resource>_not_found`.

**Pagination.** Collections report `X-WP-Total` and `X-WP-TotalPages` always, and the
RFC 5988 `Link` header (`first`/`prev`/`next`/`last`) when addressed by `page`. `Link`
URLs keep the request's filters. `per_page` defaults to 10, caps at 100. `page` and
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
- `GET /meta` is public for every readable object. That is the contract: plugins must
  not store secrets, tokens or personal data in GlotPress meta.

**Writes.**

- `POST /translations` always creates a new row — history is the point. An identical
  current/waiting/fuzzy translation, or one identical to content that was rejected,
  answers `409 glotpress_duplicate_translation`. Approving supersedes the previous
  current row as `old`.
- `PATCH /translations/{id}` moves a status and nothing else; changing the text is a
  new `POST`. The gate is the legacy `set_status` gate: the author of a waiting row may
  withdraw or re-flag it, judging needs the approve right.
- Update endpoints change only the sent keys. Argument lists reused from a create
  endpoint go through `without_param_defaults()` — WordPress would inject a create-only
  default for an unsent key and overwrite stored values.
- `POST /projects` needs `write` on the parent (global write or admin for top level);
  moving a project also needs `write` on the new parent and refuses moves under itself
  or its own sub-tree. `DELETE /projects/{id}` is guarded by
  `409 glotpress_project_has_children` with the counts in `data` unless `force=true`.
- A set glossary needs the approve right on the set. A locale glossary needs the
  validator right for the locale alone — `gp_can_create_locale_glossary()` — and when
  that right is missing the answer is `403 glotpress_cannot_create_locale_glossary`
  for everyone, administrators included; a missing right is never silently skipped.
  Glossary entry writes need the approve right on the set.
- `POST /translation-sets/batch` creates sets from `locales[]` or `sets[]` and never
  removes anything.
- Permissions: the `action` enum is frozen to the actions the codebase actually checks
  (`read`, `write`, `approve`, `delete`, `edit`, `import-waiting`, `admin`);
  `object_type` and `object_id` are sent together or not at all; a duplicate grant is a
  `409`.
- Discarding a warning removes the key from every plural form, and fires the legacy
  `gp_warning_discarded` action.

**Imports and exports.**

- Every import/export direction has two endpoints — a JSON `content` body and a
  multipart `*-file` upload — so every REST response stays JSON. Importable formats
  exclude `php`, which is export-only.
- The import gates mirror the legacy forms: importing translations with
  `status=current` needs the approve right, `status=waiting` needs `import-waiting`;
  originals imports need `write` on the project.
- Exports are public, like the legacy downloads. `export-file` answers
  `{ url, format, filename }` where `url` points at the legacy non-REST download route —
  that coupling is the design: the download keeps the legacy route's permission checks,
  and renaming or removing those routes means changing `export-file` with them.

**Settings.** Only the three editor settings are exposed (`per_page`, `default_sort`,
`timezone`). The PATCH is partial, a sent `default_sort` merges with the stored keys,
and a timezone equal to the site's is deleted rather than stored, so the user keeps
following the site.

## Adding or changing an endpoint

1. Implement in the resource controller; reuse the base helpers listed above. Reads are
   `__return_true`, writes get a real `permission_callback` that starts from
   `check_authenticated()`.
2. Register the item schema on the route (`get_item_schema`) — the OpenAPI generator
   reads it from there.
3. Tests in the controller's `test_rest_<resource>.php`: the happy path at the wire
   level (status, the headers the endpoint sets, pagination where it applies) and every
   failure path the endpoint documents.
4. Document it in `README.md` — arguments, an example, the status table, the legacy
   differences.
5. Regenerate `openapi.yaml` with `bin/openapi-generate.py`; the drift-guard test in
   `test_rest_contract.php` fails the suite until the document matches the routes.
6. Run the full suite and `composer lint`, reset and run the smoke environment on the
   integration branch, and commit code, tests and documentation together on
   `rest-api-v1`.
