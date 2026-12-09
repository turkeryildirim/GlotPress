# GlotPress REST API — development notes

Design notes for the `glotpress/v1` REST API. End-user documentation is in
[README.md](README.md).

## Architecture

| File | Responsibility |
| --- | --- |
| `glotpress.php` | Defines `GP_REST_NAMESPACE` |
| `gp-includes/rest/loader.php` | Registers the `rest_api_init` hook; `require_once`s controllers inside the callback |
| `gp-includes/rest/rest-errors.php` | The error-code registry and `gp_rest_error()`, the only error constructor |
| `gp-includes/rest/class-gp-rest-controller.php` | Base controller: pagination, authorisation, the shared serialisation and error helpers |
| `gp-includes/rest/class-gp-rest-*.php` | Per-resource controllers |

Controllers are loaded **inside** the `rest_api_init` callback, never at plugin bootstrap.
WordPress 4.7 introduced `WP_REST_Controller`; GlotPress supports 4.6, so loading a class
that extends it at bootstrap time would be a fatal error on 4.6. Loading on `rest_api_init`
is safe because that hook does not exist before 4.7.

The base controller carries every concern more than one endpoint shares:

- `gp_rest_error_registry()` / `gp_rest_error()` — the error vocabulary, with the HTTP
  status defined centrally (see the registry section below).
- `check_authenticated()` / `check_permission()` — the WordPress-authenticates,
  GlotPress-authorises split; every `permission_callback` starts from these.
- `can_view_original()` — the single hidden-original rule (`priority -2` is visible to
  project writers only) used by the originals, translations, meta and locale-projects
  endpoints, so visibility cannot drift between resources.
- `split_references()`, `nullable_string()` — serialisation helpers the originals,
  translations and locales responses share.
- `add_pagination_headers()` / `get_pagination_route()` — `X-WP-Total`, `X-WP-TotalPages`
  and the RFC 5988 `Link` header; nested collections override `get_pagination_route()`.
- `without_param_defaults()` — strips the create-only argument defaults from a PATCH
  argument list, so WordPress cannot inject a default for an unsent key and overwrite a
  stored value.
- `export_file_response()` — the `{ url, format, filename }` body both export-file
  endpoints return.
- `import_format_keys()` — the format list both import endpoints accept.

## Error code registry

Codes are stable and part of the public contract. `snake_case`, prefixed `glotpress_`.

| Code | Status | Meaning |
| --- | --- | --- |
| `glotpress_project_not_found` | 404 | No project with that ID |
| `glotpress_translation_set_not_found` | 404 | No translation set with that ID |
| `glotpress_translation_not_found` | 404 | No translation with that ID |
| `glotpress_original_not_found` | 404 | No original with that ID |
| `glotpress_glossary_not_found` | 404 | No glossary with that ID |
| `glotpress_glossary_entry_not_found` | 404 | No glossary entry with that ID |
| `glotpress_locale_not_found` | 404 | No locale with that slug |
| `glotpress_user_not_found` | 404 | No WordPress user with that ID, when creating a permission |
| `glotpress_permission_not_found` | 404 | No permission with that ID |
| `glotpress_forbidden` | 403 | Authenticated, but lacks the GlotPress permission |
| `glotpress_invalid_pagination` | 400 | `page` and `offset` sent together |
| `glotpress_invalid_format` | 400 | Unknown export format |
| `glotpress_invalid_locale` | 400 | The `locale` filter names a locale that does not exist |
| `glotpress_invalid_status` | 400 | Unknown translation status or invalid transition |
| `glotpress_invalid_priority` | 400 | Priority outside `-2..1` |
| `glotpress_cannot_create_locale_glossary` | 403 | Locale glossary creation not permitted |
| `glotpress_import_failed` | 422 | Import content could not be parsed |
| `glotpress_duplicate_glossary` | 409 | A glossary already exists for that set |
| `glotpress_glossary_storage_failed` | 500 | The glossary could not be stored or deleted |
| `glotpress_meta_storage_failed` | 500 | `gp_update_meta()` could not store the meta value |
| `glotpress_invalid_translation` | 422 | The translation failed GlotPress's blocking checks |
| `glotpress_duplicate_translation` | 409 | An identical translation already exists, or the content was declined |
| `glotpress_translation_storage_failed` | 500 | The translation could not be stored |
| `glotpress_warning_not_found` | 404 | The translation has no warning with that key |
| `glotpress_duplicate_glossary_entry` | 409 | An identical glossary entry already exists in the glossary |
| `glotpress_glossary_entry_storage_failed` | 500 | The glossary entry could not be stored |
| `glotpress_project_has_children` | 409 | The project has sub-projects, originals or translations; send `force=true` |
| `glotpress_project_storage_failed` | 500 | The project could not be stored or deleted |
| `glotpress_invalid_project` | 422 | The project failed the model's validation |
| `glotpress_duplicate_translation_set` | 409 | The project and locale already have a set with this slug |
| `glotpress_translation_set_storage_failed` | 500 | The translation set could not be stored or deleted |
| `glotpress_original_storage_failed` | 500 | The original could not be stored |
| `glotpress_duplicate_permission` | 409 | The user already has this permission |
| `glotpress_permission_storage_failed` | 500 | The permission could not be stored or deleted |

WordPress core codes are reused, never redefined: `rest_no_route`, `rest_invalid_param`,
`rest_missing_callback_param`, `rest_invalid_json`, `rest_forbidden`.

The registry is implemented in `gp-includes/rest/rest-errors.php`: `gp_rest_error_registry()`
maps every code to its status, and `gp_rest_error( $code, $message, $data )` is the only
constructor the controllers use. `status` is filled centrally instead of being repeated at
each call site, and resource-scoped `glotpress_{resource}_not_found` codes resolve to `404`
by naming convention. Adding a new error means adding it to the registry first.

## Test coverage policy

Every endpoint has tests for its happy path and for every applicable row of the sad-path
matrix. Each endpoint section below records which test covers which case, so coverage is
checkable in review rather than asserted.

The happy path is a wire-level contract, so the coverage extends past the body:

- every collection asserts `X-WP-Total`, `X-WP-TotalPages` and the RFC 5988 `Link` header
  (`test_get_items_sends_the_link_header` per collection, plus the nested-path test for
  `/locales/{slug}/projects`), including that a `Link` URL keeps the request's filters;
- every create asserts `201` and its `Location` header;
- `GP_Test_REST_Contract` serves requests through `WP_REST_Server::serve_request()` on a
  `Spy_REST_Server` — the code a real HTTP request runs — and asserts the JSON
  `Content-Type`, the status and the pagination headers that go over the wire. The
  content type is asserted there rather than per endpoint because the server applies it to
  every response alike; the served body is also compared against the dispatched response so
  the dispatch-level tests stay trustworthy as wire proxies;
- every documented argument is exercised by at least one filter test per endpoint.

Sad-path matrix (see the task plan for the full definitions): S1 anonymous → 401,
S2 authenticated without permission → 403, S3 IDOR → 403, S4 missing required argument,
S5 wrong type / out of enum, S6 malformed JSON, S7 unknown ID → 404, S8 unknown route,
S9 page=0, S10 per_page above cap, S11 page+offset, S12 unknown `_fields`, S13 hidden
original leak, S14 invalid format, S15 unparseable import, S16 wrong format for payload,
S17 duplicate resource, S18 status=current without approve, S19 invalid status,
S20 model validation failure, S21 delete with dependents, S22 read-after-write.

## Local test environment

`wp-env` does not work on this host: it runs rootless podman, and the container cannot write to
`/var/www/html` (`Permission denied` on `wp-cli.yml`). The working setup is a MariaDB container
plus the standard WordPress test library:

```bash
docker run -d --name gp-tests-mysql \
  -e MYSQL_ROOT_PASSWORD=root -e MYSQL_DATABASE=gp_tests \
  -p 3307:3306 mariadb:10.11

export WP_TESTS_DIR=/tmp/opencode/wordpress-tests-lib
bash tests/phpunit/bin/install-wp-tests.sh gp_tests root root 127.0.0.1:3307 latest

vendor/bin/phpunit                       # 1284 tests
vendor/bin/phpunit --group locales       # 501 tests
```

Two host quirks to be aware of:

- The Fedora `mysql`/`mysqladmin` client is the MariaDB one and requires TLS by default, which
  the server does not offer. `bin/install-wp-tests.sh` calls `mysqladmin` directly, so a shim
  that adds `--skip-ssl` is needed in `PATH`.
- `install-wp-tests.sh` writes `ABSPATH` without a trailing slash when `WP_CORE_DIR` is set
  without one, which makes the bootstrap fail to include `wp-settings.php`. Use a trailing
  slash in `WP_CORE_DIR`, or fix `wp-tests-config.php` afterwards.

## Endpoint notes

Endpoints are documented here as they are implemented.

### The OpenAPI contract (`openapi.yaml`)

`docs/rest-api/openapi.yaml` is the machine-readable version of this document: OpenAPI
3.0.3, every route, argument, request body, response schema, header and error code. It is
generated, not hand-maintained:

1. the live route index (`/wp-json/glotpress/v1`) supplies the routes, methods and
   arguments — the same source `WP_REST_Server` dispatches against;
2. each route's `OPTIONS` response supplies the item schemas, converted from the
   draft-04 shape WordPress serves to OpenAPI 3 (`type: [x, null]` becomes
   `nullable: true`; the `warnings` union becomes a `oneOf`; argument-level `required`
   flags inside nested schemas are dropped);
3. this README supplies the curated parts — each endpoint's summary and its status-code
   table, which becomes the per-operation error responses with the `Error` schema.

`GP_Test_REST_Contract::test_openapi_document_matches_the_registered_routes` is the drift
guard: it walks the registered routes, converts the patterns to path templates with the
same one-line regex the generator uses, and asserts the paths and methods sections of the
document match exactly, in registration order, with one `operationId:` per (route, method)
pair. Adding or removing a route without regenerating the document fails the suite.
Regenerate with the generator against a running integration environment after every
endpoint change.

### `GET /formats` (SYS-02)

- **Purpose and consumer:** lets a client discover which `format` values the export endpoints
  accept, instead of hardcoding GlotPress's format list.
- **Permission:** none, public. `permission_callback` is `__return_true`.
- **Arguments:** `page`, `per_page`, `offset` from `GP_REST_Controller::get_collection_params()`.
- **Response fields:** `key` (string), `name` (string), `extension` (string),
  `alt_extensions` (string[]). All non-nullable.
- **Status codes:** `200`; `400 glotpress_invalid_pagination`; `400 rest_invalid_param`;
  `404 rest_no_route` for an unknown child route or an unsupported method.
- **Differences from legacy:** none. The endpoint is new; the legacy surface only exposed
  formats through the export route's `format` argument.
- **Design note:** the item list is assembled from `GP::$formats`, so a plugin that registers a
  format gets it here automatically.

Test coverage map (`GP_Test_REST_Formats_Controller`):

| Test | Case |
| --- | --- |
| `test_get_items_returns_all_registered_formats` | happy path, full list |
| `test_get_items_returns_documented_fields` | happy path, field types |
| `test_get_items_maps_format_properties` | happy path, value mapping |
| `test_get_items_sends_pagination_headers` | happy path, `X-WP-Total` |
| `test_get_items_sends_the_link_header` | happy path, RFC 5988 `Link`, backwards links on the last page |
| `test_get_items_respects_per_page` | happy path, `per_page` |
| `test_get_items_respects_offset` | happy path, `offset` |
| `test_get_items_rejects_page_and_offset_together` | S11 |
| `test_get_items_rejects_per_page_above_maximum` | S10 |
| `test_get_items_rejects_page_below_minimum` | S9 |
| `test_get_items_rejects_non_integer_per_page` | S5 |
| `test_unknown_route_returns_rest_no_route` | S8 |
| `test_unsupported_method_returns_rest_no_route` | S8 |
| `test_options_lists_the_route` | discoverability |
| `test_schema_documents_properties` | schema |

No auth rows apply: the endpoint is public, so S1/S2 do not exist for it.

### `GET /locales`, `GET /locales/{slug}` (LOC-01, LOC-02)

- **Purpose and consumer:** lets a client enumerate selectable locales and look up a single one
  by slug, instead of shipping a copy of GlotPress's locale table.
- **Permission:** none, public. `permission_callback` is `__return_true`.
- **Arguments:** `page`, `per_page`, `offset` from `GP_REST_Controller::get_collection_params()`,
  plus `in_use` (boolean, default `false`). `in_use` maps to
  `GP_Translation_Set::existing_locales()`, the same query the legacy locales page uses.
- **Response fields:** 16 fields mirroring `GP_Locale`; see the end-user documentation for the
  table. String fields are cast, `nplurals` is cast to `int`, and every optional code is emitted
  as `null` rather than omitted, so the shape is stable across locales.
- **Status codes:** `200`; `400 glotpress_invalid_pagination`; `400 rest_invalid_param`;
  `404 glotpress_locale_not_found`; `404 rest_no_route`.
- **Differences from legacy:** the legacy `/glotpress/locales/` page lists only locales that
  already have a translation set. This endpoint lists all of them by default and offers
  `in_use=true` for the legacy behaviour.
- **Design note — ordering:** locales live in a static registry keyed by slug, so there is no
  database order to inherit. `GP_Route_Locale::sort_locales()` sorts by `english_name`, so the
  controller does the same via `GP_REST_Locales_Controller::compare_locales()` and adds the slug
  as a tie breaker. Without the tie breaker two locales sharing an English name could swap order
  between requests, which would make pagination skip or repeat items.
- **Design note — test isolation:** `GP_UnitTestCase::clean_up_global_scope()` empties
  `GP_Locales::$locales` before every test, and `GP_Locales::instance()` will not rebuild an
  existing `$GLOBALS['gp_locales']`. `GP_UnitTestCase_REST::setUp()` therefore unsets the global
  and rebuilds the registry; without it every locale lookup silently returns nothing and the
  tests pass against an empty registry.
- **Design note — pagination route:** the controller overrides
  `get_pagination_route()` because the locale-projects collection is nested, and the override
  must return the flat base for `/locales` itself. The contract test for the `Link` header
  caught the first version pointing `/locales`' links at `/locales//projects` — a route that
  does not exist. The request's own route (does it end in `/projects`?) decides which of the
  two collections is being paginated.

Test coverage map (`GP_Test_REST_Locales_Controller`):

| Test | Case |
| --- | --- |
| `test_get_items_returns_all_locales` | happy path, full collection |
| `test_get_items_defaults_to_ten_per_page` | happy path, default pagination |
| `test_get_items_are_sorted_by_english_name` | happy path, ordering contract |
| `test_get_items_paginate` | happy path, `page` |
| `test_get_items_sends_the_link_header` | happy path, RFC 5988 `Link`, filters preserved |
| `test_get_items_in_use_only_returns_locales_with_sets` | happy path, `in_use=true` |
| `test_get_items_in_use_defaults_to_false` | happy path, `in_use` default |
| `test_get_items_rejects_invalid_in_use` | S5 |
| `test_get_items_rejects_page_and_offset_together` | S11 |
| `test_get_items_rejects_per_page_above_maximum` | S10 |
| `test_get_item_returns_the_locale` | happy path, single item |
| `test_get_item_returns_documented_fields` | happy path, field types |
| `test_get_item_links_to_self` | happy path, `_links.self` |
| `test_get_item_unknown_slug_returns_not_found` | S7 |
| `test_get_item_unknown_sub_route_returns_rest_no_route` | S8 |
| `test_unsupported_method_returns_rest_no_route` | S8 |
| `test_options_documents_the_schema` | discoverability, schema |

No auth rows apply: both endpoints are public, so S1/S2 do not exist for them.



### `GET /projects`, `GET /projects/{id}` (PRJ-01, PRJ-02)

- **Purpose and consumer:** lets a client discover the project tree and read one project
  without scraping the UI, and without the legacy endpoint's restriction to top level
  projects.
- **Permission:** none, public. `permission_callback` is `__return_true`.
- **Arguments:** the standard pagination set plus `parent_project_id`, `path`, `locale`,
  `search` and `active`. `path` is a filter rather than a path segment: numeric IDs are the
  only addressable identifiers, which is why path-based lookups survive as a query argument.
- **Response fields:** `id` (int), `name`, `slug`, `path`, `description`,
  `source_url_template` (string), `parent_project_id` (int or null), `active` (bool).
  `active` is exposed as a boolean even though the column is `0`/`1`; the legacy `/api/`
  surface returns the raw integer.
- **Status codes:** `200`; `400 glotpress_invalid_locale`; `400 glotpress_invalid_pagination`;
  `400 rest_invalid_param`; `404 glotpress_project_not_found`; `404 rest_no_route`.
- **Differences from legacy:** the legacy `/api/projects` returns top level projects only
  (`GP_Project::top_level()`). This collection returns everything by default;
  `parent_project_id=0` restores the legacy set. There was no legacy single-project route.
- **Design note — ordering:** `ORDER BY path ASC, id ASC`. The legacy routes order by `name`
  in some places and by `active DESC, id ASC` in others, neither of which is stable across a
  full flat list; `path` is the natural ordering key and the ID tie breaker keeps pagination
  deterministic.
- **Design note — ID 0:** `GP_Project::get(0)` returns the internal locale glossary project.
  Exposing it would let clients read a synthetic row and mutate real glossaries through a
  project route, so `get_project()` treats anything below 1 as not found. The single route
  therefore answers `404 glotpress_project_not_found` for `/projects/0`, not a project.
- **Design note — search:** `search` is escaped with `$wpdb->esc_like()`, so a caller sending
  `%` searches for a literal percent sign instead of matching every row.
- **Design note — locale filter:** an unknown locale is a `400` rather than an empty
  collection, so a typo is reported instead of looking like "this locale has no projects".
  The filter is a subquery on `gp_translation_sets`, which is the same source the legacy
  locales page uses.

Test coverage map (`GP_Test_REST_Projects_Controller`):

| Test | Case |
| --- | --- |
| `test_get_items_returns_all_projects` | happy path, children included |
| `test_get_items_filters_by_top_level` | `parent_project_id=0` legacy behaviour |
| `test_get_items_filters_by_parent_project_id` | `parent_project_id` filter |
| `test_get_items_filters_by_path` | `path` filter |
| `test_get_items_filters_by_locale` | `locale` filter |
| `test_get_items_rejects_unknown_locale` | S5, unknown locale |
| `test_get_items_filters_by_search` | `search` filter |
| `test_get_items_search_escapes_wildcards` | S5, LIKE escaping |
| `test_get_items_filters_by_active` | `active` filter, both values |
| `test_get_items_are_ordered_by_path` | ordering contract |
| `test_get_items_sends_pagination_headers` | `X-WP-Total`, `X-WP-TotalPages` |
| `test_get_items_sends_the_link_header` | happy path, RFC 5988 `Link`, filters preserved |
| `test_get_items_paginate` | happy path, `page` |
| `test_get_items_respects_offset` | happy path, `offset` |
| `test_get_items_rejects_page_and_offset_together` | S11 |
| `test_get_items_rejects_per_page_above_maximum` | S10 |
| `test_get_items_rejects_invalid_active` | S5 |
| `test_get_items_rejects_negative_parent_project_id` | S5 |
| `test_get_item_returns_the_project` | happy path, single item |
| `test_get_item_returns_documented_fields` | happy path, field types |
| `test_get_item_reports_the_parent` | happy path, `parent_project_id` and `up` |
| `test_get_item_links_to_self` | happy path, `_links` |
| `test_get_item_unknown_id_returns_not_found` | S7 |
| `test_get_item_zero_id_returns_not_found` | S7, ID 0 |
| `test_get_item_non_numeric_id_returns_rest_no_route` | S8 |
| `test_get_item_unknown_sub_route_returns_rest_no_route` | S8 |
| `test_unsupported_method_returns_rest_no_route` | S8 |
| `test_options_documents_the_schema` | discoverability, schema |

No auth rows apply: both endpoints are public, so S1/S2 do not exist for them.

### `GET /translation-sets`, `GET /translation-sets/{id}` (TS-01, TS-02)

- **Purpose and consumer:** lets a client list the sets of a project and read progress
  numbers without parsing the project page, and without the legacy endpoint's nesting.
- **Permission:** none, public. `permission_callback` is `__return_true`.
- **Arguments:** the standard pagination set plus `project_id`, `locale` and `slug`. All
  three are filters; sets are addressed by numeric ID only.
- **Response fields:** `id`, `project_id`, the seven counts, `percent_translated` (all ints),
  `name`, `slug`, `locale`, `wp_locale` (string or null) and `last_modified` (string or null).
- **Status codes:** `200`; `400 glotpress_invalid_locale`; `400 glotpress_invalid_pagination`;
  `400 rest_invalid_param`; `404 glotpress_translation_set_not_found`; `404 rest_no_route`.
- **Difference from legacy:** `last_modified` is `null` instead of `false` when the set has no
  current translations. The legacy payload also returned the raw row plus whatever the route
  had populated; this endpoint always returns the full documented set of fields.
- **Design note — counts on both routes:** counts cost a handful of aggregate queries per set,
  cached in `translation_set_status_breakdown`. They are included in the collection as well as
  the item because a set list exists to show progress; making clients refetch each set for its
  counts would multiply the request count for no benefit. `GP_Translation_Set` caches the
  breakdown, so a page of sets costs one breakdown per set, not per count.
- **Design note — visibility:** every count funnels through `update_status_breakdown()`, which
  picks `total` or `public` depending on `GP_Permission::current_user_can( 'write', 'project',
  project_id )`. `percent_translated()` makes the same choice for the denominator. Both are
  therefore correct for the caller, and the REST layer adds nothing of its own.
- **Design note — ordering:** `ORDER BY project_id ASC, name ASC, id ASC`. The legacy
  `by_project_id()` order (`name ASC`) is preserved inside a project, and grouping by project
  keeps a global list readable. The ID tie breaker keeps pagination deterministic when two
  sets share a name.

Test coverage map (`GP_Test_REST_Translation_Sets_Controller`):

| Test | Case |
| --- | --- |
| `test_get_items_returns_sets` | happy path |
| `test_get_items_filters_by_project_id` | `project_id` filter |
| `test_get_items_filters_by_locale` | `locale` filter |
| `test_get_items_filters_by_slug` | `slug` filter |
| `test_get_items_rejects_unknown_locale` | S5, unknown locale |
| `test_get_items_are_ordered` | ordering contract |
| `test_get_items_sends_pagination_headers` | `X-WP-Total`, `X-WP-TotalPages` |
| `test_get_items_sends_the_link_header` | happy path, RFC 5988 `Link`, filters preserved |
| `test_get_items_respects_offset` | happy path, `offset` |
| `test_get_items_rejects_page_and_offset_together` | S11 |
| `test_get_items_rejects_per_page_above_maximum` | S10 |
| `test_get_items_rejects_invalid_project_id` | S5 |
| `test_get_item_returns_the_set` | happy path, single item |
| `test_get_item_returns_documented_fields` | happy path, field types |
| `test_get_item_counts_reflect_translations` | happy path, counts and percentage |
| `test_get_item_last_modified_is_null_without_translations` | happy path, null `last_modified` |
| `test_get_item_links` | happy path, `_links` |
| `test_get_item_unknown_id_returns_not_found` | S7 |
| `test_get_item_zero_id_returns_not_found` | S7, ID 0 |
| `test_get_item_non_numeric_id_returns_rest_no_route` | S8 |
| `test_unsupported_method_returns_rest_no_route` | S8 |
| `test_options_documents_the_schema` | discoverability, schema |

No auth rows apply: both endpoints are public, so S1/S2 do not exist for them.

### Integration seed fix

The smoke suite caught a real bug in the integration fixtures: `bin/integration/seed.php`
created originals with `status => 'active'`, but GlotPress stores the sign in the status
(`+active`, `-obsolete`). Every count query filters on `+active`, so the seeded project looked
empty. The seed now uses `+active`; the counts endpoint is what surfaced it.

### `GET /originals`, `GET /originals/{id}` (ORG-01, ORG-02)

- **Purpose and consumer:** lets a client read the source strings of a project without the
  translation rows, for tooling such as consistency checks or glossary scaffolding.
- **Permission:** none, public, with a visibility rule for hidden strings (below).
- **Arguments:** `project_id` is **required** and validated as a project; an unknown project is
  a `404 glotpress_project_not_found` rather than an empty collection, because the argument is
  the scope of the query and a typo should be visible. `status`, `priority[]` and `term` are
  optional filters.
- **Response fields:** `id`, `project_id`, `priority` (int), `context`, `plural`, `comment`
  (string or null), `singular`, `date_added`, `status`, `references` (string[]).
- **Status codes:** `200`; `400 rest_missing_callback_param`; `400
  glotpress_invalid_pagination`; `400 rest_invalid_param`; `404 glotpress_project_not_found`;
  `404 glotpress_original_not_found`; `404 rest_no_route`.
- **Design note — status sign:** the database stores `+active`/`-obsolete`. A `+` in a query
  string decodes to a space, so the API accepts and returns the sign-free `active`/`obsolete`
  and translates at the boundary (`status_to_stored()`/`status_from_stored()`).
- **Design note — hidden strings:** `priority = -2` means "hidden from translation".
  `can_view()` and the collection's `WHERE` both gate on
  `GP_Permission::current_user_can( 'write', 'project', project_id )`. A hidden original is
  reported as a `404`, not a `403`, so an unauthorised caller cannot enumerate hidden IDs, and
  the filtered total is what `X-WP-Total` reports.
- **Design note — references:** stored as a whitespace separated string; the same split the
  translation layer applies (`preg_split( '/\s+/', … )`) turns it into an array.
- **Design note — term:** `term` is escaped with `$wpdb->esc_like()` and matched against
  `singular`, `plural` and `context`, mirroring what the editor's search covers. It is not
  matched against translations, which would leak other locales' strings.

Test coverage map (`GP_Test_REST_Originals_Controller`):

| Test | Case |
| --- | --- |
| `test_get_items_returns_originals` | happy path, project scoping |
| `test_get_items_requires_project_id` | S4 |
| `test_get_items_unknown_project_returns_not_found` | S7, project |
| `test_get_items_filters_by_status` | `status` filter, both values |
| `test_get_items_filters_by_priority` | `priority[]` filter |
| `test_get_items_filters_by_term` | `term` across singular, plural, context |
| `test_get_items_term_escapes_wildcards` | S5, LIKE escaping |
| `test_get_items_hides_hidden_originals` | S2/S13, anonymous |
| `test_get_items_shows_hidden_originals_to_writers` | S2 inverse, writer |
| `test_get_items_sends_pagination_headers` | `X-WP-Total` reflects the filter |
| `test_get_items_sends_the_link_header` | happy path, RFC 5988 `Link`, filters preserved |
| `test_get_items_rejects_invalid_status` | S5 |
| `test_get_items_rejects_invalid_priority` | S5 |
| `test_get_items_rejects_page_and_offset_together` | S11 |
| `test_get_item_returns_the_original` | happy path, single item |
| `test_get_item_returns_documented_fields` | happy path, field types, references split |
| `test_get_item_hidden_returns_not_found_to_anonymous` | S13 |
| `test_get_item_hidden_is_visible_to_writers` | S13 inverse |
| `test_get_item_links` | happy path, `_links` |
| `test_get_item_unknown_id_returns_not_found` | S7 |
| `test_get_item_zero_id_returns_not_found` | S7 |
| `test_unsupported_method_returns_rest_no_route` | S8 |
| `test_options_documents_the_schema` | discoverability, schema |

### `GET /translations`, `GET /translations/{id}` (TR-01, TR-02)

- **Purpose and consumer:** gives a client the editor's row model as JSON — translation plus
  its original — so external tooling can read translations without scraping HTML or parsing
  an exported PO file.
- **Permission:** none, public, plus the hidden-string rule (below).
- **Arguments:** `translation_set_id` is **required**; an unknown set is `404
  glotpress_translation_set_not_found`. The rest are filters: `status`, `original_id`,
  `user_id`, `term` + `term_scope`, `priority[]`, `warnings`, `with_context`, `with_comment`,
  `with_plural` and `before_date_added`. The set is the only required scope because, without a
  project/locale/slug path, an unscoped translation query would scan the table.
- **Response fields:** see the end-user documentation. `translations` is a list sized by the
  locale's `nplurals`; `row_id` is kept for editor compatibility but `id` is canonical.
- **Status codes:** `200`; `400 rest_missing_callback_param`; `400
  glotpress_invalid_pagination`; `400 rest_invalid_param`; `404
  glotpress_translation_set_not_found`; `404 glotpress_translation_not_found`; `404
  rest_no_route`.
- **Difference from legacy:** there was no JSON translations collection. The row shape mirrors
  `GP_Translation::for_translation()`, which is what the editor consumes, so warnings, flags
  and the user summary already have a familiar meaning.
- **Design note — one query, not two:** the collection JOINs `gp_originals` so each row carries
  the source string, priority and status the response needs. Fetching originals one by one
  would be N+1; `for_translation()` cannot be reused unchanged because it pages the *originals*
  (INNER JOIN from originals) and drops originals without a translation, while this endpoint
  lists translations and must report their total.
- **Design note — obsolete originals:** the collection adds `o.status = '+active'`, matching
  the editor and the counts, so an obsolete source string does not appear as if it were live.
- **Design note — term scopes:** `term_scope` accepts the same names as the editor
  (`any`, `originals`, `translations`, `context`, `references`, `both`), and `term_fields()`
  maps them to the same columns `for_translation()` searches, so filtering here and filtering
  in the UI agree. The `translations`, `both` and `any` scopes search **every** plural
  form, `translation_0` … `translation_5`, not just the first two — a term that only appears
  in a later plural form is still found.
- **Design note — hidden strings:** identical to originals. `can_view()` gates the item route
  and the collection's `WHERE` adds `o.priority > -2` for callers without `write` on the
  project, so a hidden string's translation is a `404` and never enters `X-WP-Total`.
- **Design note — set cache:** `prepare_row_for_response()` memoises translation sets in
  `$set_cache` so a page of rows for one set resolves the locale once instead of once per row.
- **Design note — user summaries:** only `id`, `user_login`, `display_name` and
  `user_nicename` are exposed. The editor needs nothing else, and email addresses must not
  leak through a public endpoint.

Test coverage map (`GP_Test_REST_Translations_Controller`):

| Test | Case |
| --- | --- |
| `test_get_items_returns_translations` | happy path, set scoping |
| `test_get_items_requires_translation_set_id` | S4 |
| `test_get_items_unknown_set_returns_not_found` | S7, set |
| `test_get_items_filters_by_status` | `status` filter |
| `test_get_items_rejects_invalid_status` | S5 |
| `test_get_items_filters_by_original_id` | `original_id` filter |
| `test_get_items_filters_by_user_id` | `user_id` filter |
| `test_get_items_filters_by_term` | `term`, default scope |
| `test_get_items_term_scope_originals` | `term_scope=originals` |
| `test_get_items_rejects_invalid_term_scope` | S5 |
| `test_get_items_term_escapes_wildcards` | S5, LIKE escaping |
| `test_get_items_filters_by_priority` | `priority[]` filter |
| `test_get_items_with_context_comment_and_plural` | `with_context`, `with_comment`, `with_plural` |
| `test_get_items_filters_by_warnings` | `warnings` true and false |
| `test_get_items_hides_hidden_originals` | S13, anonymous |
| `test_get_items_shows_hidden_originals_to_writers` | S13 inverse |
| `test_get_items_sends_pagination_headers` | `X-WP-Total` reflects the filter |
| `test_get_items_sends_the_link_header` | happy path, RFC 5988 `Link`, filters preserved |
| `test_get_items_rejects_page_and_offset_together` | S11 |
| `test_get_item_returns_the_translation` | happy path, joined original |
| `test_get_item_returns_documented_fields` | happy path, field types |
| `test_get_item_summarises_the_author` | user summary, no email |
| `test_get_item_reports_the_priority_flag` | `flags` |
| `test_get_item_hidden_returns_not_found_to_anonymous` | S13 |
| `test_get_item_hidden_is_visible_to_writers` | S13 inverse |
| `test_get_item_links` | happy path, `_links` |
| `test_get_item_unknown_id_returns_not_found` | S7 |
| `test_get_item_zero_id_returns_not_found` | S7 |
| `test_unsupported_method_returns_rest_no_route` | S8 |
| `test_options_documents_the_schema` | discoverability, schema |

### `GET /projects/{id}/strings` (TR-08)

- **Purpose and consumer:** the editor's filter toolbar over REST, addressable at a project
  instead of a single set. A client resolves a plugin once and walks every category —
  `translated`, `untranslated`, `waiting`, `fuzzy`, `warnings`, `all` — across the whole
  sub-project tree, or narrows to one set with `translation_set_id` after resolving the set
  ids. The rows reuse the translation row shape, so a waiting row is approved with
  `PATCH /translations/{id}` and an untranslated row submits with `POST /translations`
  using the `original_id` and `translation_set_id` it carries.
- **Permission:** none, public. Hidden strings are disclosed only to writers of the
  **addressed** project — the one route segment the caller chose — which keeps one
  permission check per request instead of one per sub-project.
- **Arguments:** `locale` (required, validated against the registry), `set` (default
  `default`), `translation_set_id` (optional narrowing; the set must be one of the tree's
  sets for that locale and slug, otherwise `400 rest_invalid_param`), `filter` (enum frozen
  to the toolbar's categories). The scoping is a query argument rather than a deep path
  (`/projects/{id}/sub-projects/{sub}/translation-sets/{set}`) because the plan's convention
  is "collections are flat, scoped by arguments" and WordPress core scopes sub-collections
  the same way (`?parent=`); a sub-project is itself a project and is addressed directly.
- **Response fields:** the `GET /translations/{id}` shape. An untranslated row has `null`
  `id`, `status`, `user_id`, `row_id` and `date_added` — the serializer is null-aware for
  exactly these fields, which the shared schema documents with nullable types.
- **Status codes:** `200`; `400 glotpress_invalid_pagination`; `400 rest_invalid_param`
  (unknown locale, unknown filter, a set outside the scope); `404 glotpress_project_not_found`;
  `404 glotpress_translation_set_not_found` (no set of that locale+slug in the tree, or an
  unknown `translation_set_id`).
- **Design note — the categories are the toolbar's queries:** `translated`/`waiting`/`fuzzy`
  are `t.status` filters; `warnings` is `warnings=yes` over every status but rejected/old,
  which is exactly the link the toolbar builds; `untranslated` and `all` join from the
  originals side with the `rejected`/`old` exclusion `GP_Translation::for_translation()`
  uses, so an original whose only translations are rejected or old stays untranslated here
  and in `GP_Translation_Set::untranslated_count()` — the two cannot disagree.
- **Design note — two scoping bugs avoided:** the `untranslated`/`all` LEFT join must scope
  `o.project_id` to the listed sets' projects — without it every original in the database
  with no translation in those sets would read as untranslated of this project. And an
  untranslated row names its set in `translation_set_id` (resolved from the original's own
  project), because the join leaves the set column null.
- **Design note — the export gap this closes:** the legacy route accepts
  `filters[status]=untranslated`, but the REST export enum is `current_or_untranslated` plus
  `GP_Translation::$statuses`, which has no `untranslated`. This endpoint provides the
  category instead of widening the export enum, which stays faithful to the file formats.

Test coverage map (`GP_Test_REST_Translations_Controller`, strings tests):

| Test | Case |
| `test_get_project_strings_spans_the_sub_projects` | happy path, tree span, per-row set id |
| `test_get_project_strings_untranslated_rows` | happy path, null translation fields |
| `test_get_project_strings_untranslated_ignores_rejected_and_old` | rejected/old exclusion |
| `test_get_project_strings_filters_by_status` | `translated`, `waiting`, `fuzzy` |
| `test_get_project_strings_filters_by_warnings` | `warnings` |
| `test_get_project_strings_scoped_to_a_child_project` | sub-project addressing |
| `test_get_project_strings_scoped_to_one_translation_set` | `translation_set_id` narrowing, both categories |
| `test_get_project_strings_unknown_translation_set_returns_not_found` | S7 |
| `test_get_project_strings_rejects_a_set_outside_the_scope` | S5, cross-scope negative, other-locale set |
| `test_get_project_strings_hides_hidden_originals_from_strangers` | S13, addressed-project rule |
| `test_get_project_strings_rows_are_actionable` | S22, PATCH a waiting row, POST an untranslated row |
| `test_get_project_strings_sends_the_link_header` | RFC 5988 `Link`, filters preserved |
| `test_get_project_strings_unknown_project_returns_not_found` | S7 |
| `test_get_project_strings_unknown_locale_is_rejected` | S5 |
| `test_get_project_strings_unknown_set_slug_returns_not_found` | S7 |
| `test_get_project_strings_rejects_an_unknown_filter` | S5 |
| `test_get_project_strings_rejects_page_and_offset_together` | S11 |
| `test_get_project_strings_unsupported_method_returns_rest_no_route` | S8 |
| `test_get_project_strings_options_document_the_arguments` | discoverability, enum |

### `GET /glossaries`, `GET /glossaries/{id}` (GLS-01, GLS-02)

- **Purpose and consumer:** lets tooling read glossaries without the legacy
  `/{project}/{locale}/{set}/glossary` HTML path, which the REST API deliberately does not
  reproduce (only numeric IDs are addressable).
- **Permission:** none, public. `permission_callback` is `__return_true`.
- **Arguments:** the standard pagination set plus `translation_set_id`, `locale`, `scope` and
  `effective`. `scope` is explicit because a locale glossary lives on a translation set with
  `project_id = 0`, so it cannot be derived from the set.
- **Response fields:** `id`, `translation_set_id` (ints) and `description` (string).
- **Status codes:** `200`; `400 glotpress_invalid_locale`; `400 glotpress_invalid_pagination`;
  `400 rest_invalid_param`; `404 glotpress_translation_set_not_found`; `404
  glotpress_glossary_not_found`; `404 rest_no_route`.
- **Design note — effective:** `effective=true` calls
  `GP_Glossary::by_set_or_parent_project()`, the exact helper the editor's glossary tab uses,
  so "the glossary in effect" cannot drift from the UI. It returns a zero-or-one element list
  rather than a bare object so a client can parse every `/glossaries` response the same way.
  Requirements are checked explicitly (`translation_set_id` missing → `400 rest_invalid_param`)
  because the dependency is conditional and the argument cannot be marked `required`.
- **Design note — one glossary per set:** the database does not enforce uniqueness, but
  `by_set_id()` uses `LIMIT 1` and the UI refuses to create a second one. The collection does
  not deduplicate: if a legacy row duplicates a set, both are returned so the data problem is
  visible rather than silently hidden.
- **Design note — ordering:** `ORDER BY g.id ASC`. A glossary has no name or natural sort key,
  so the ID is the only stable order and it keeps pagination deterministic.

Test coverage map (`GP_Test_REST_Glossaries_Controller`):

| Test | Case |
| --- | --- |
| `test_get_items_returns_glossaries` | happy path |
| `test_get_items_filters_by_translation_set_id` | `translation_set_id` filter |
| `test_get_items_unknown_translation_set_returns_not_found` | S7, set |
| `test_get_items_filters_by_locale` | `locale` filter |
| `test_get_items_rejects_unknown_locale` | S5 |
| `test_get_items_filters_by_locale_scope` | `scope=locale` |
| `test_get_items_filters_by_project_scope` | `scope=project` |
| `test_get_items_rejects_invalid_scope` | S5 |
| `test_get_items_effective_falls_back_to_the_parent_project` | `effective=true`, parent project |
| `test_get_items_effective_prefers_the_set_glossary` | `effective=true`, own glossary |
| `test_get_items_effective_is_empty_without_a_glossary` | `effective=true`, none |
| `test_get_items_effective_requires_translation_set_id` | S4, conditional requirement |
| `test_get_items_sends_pagination_headers` | `X-WP-Total`, `X-WP-TotalPages` |
| `test_get_items_sends_the_link_header` | happy path, RFC 5988 `Link`, filters preserved |
| `test_get_items_rejects_page_and_offset_together` | S11 |
| `test_get_item_returns_the_glossary` | happy path, single item |
| `test_get_item_returns_documented_fields` | happy path, field types |
| `test_get_item_links` | happy path, `_links` |
| `test_get_item_unknown_id_returns_not_found` | S7 |
| `test_get_item_zero_id_returns_not_found` | S7 |
| `test_get_item_non_numeric_id_returns_rest_no_route` | S8 |
| `test_unsupported_method_returns_rest_no_route` | S8 |
| `test_options_documents_the_schema` | discoverability, schema |

No auth rows apply: both endpoints are public, so S1/S2 do not exist for them.

### `GET /glossary-entries`, `GET /glossary-entries/{id}` (GLE-01, GLE-02)

- **Purpose and consumer:** lets tooling read glossary entries and, crucially, the merged view
  the translation editor uses, without the legacy project/locale/set path.
- **Permission:** none, public. `permission_callback` is `__return_true`.
- **Arguments:** `glossary_id` **or** (`translation_set_id` + `extended=true`), plus `term`
  and the standard pagination set. `term` is an exact, case-insensitive match, matching
  `GP_Glossary_Entry::by_glossary_id_and_term()`; it is not a substring search.
- **Response fields:** `id`, `glossary_id` (ints), `term`, `part_of_speech`, `translation`,
  `comment` (strings) and `date_modified` (string or null).
- **Status codes:** `200`; `400 glotpress_invalid_pagination`; `400 rest_invalid_param`; `404
  glotpress_glossary_not_found`; `404 glotpress_translation_set_not_found`; `404
  glotpress_glossary_entry_not_found`; `404 rest_no_route`.
- **Design note — two listing modes:** the endpoint accepts either a `glossary_id` or the
  editor's merged view. Mixing them is rejected instead of silently ignored, because an
  extended listing can span two glossaries and a `glossary_id` would then be wrong about the
  result. Both halves of the pair are validated explicitly (`rest_invalid_param`), since
  neither can be marked `required`.
- **Design note — extended:** reproduces the legacy `extended=1` flow: project glossary
  (via `by_set_or_parent_project()`), then `by_locale_and_set_slug()`, merged with
  `GP_Glossary::merge_entries()` so a locale entry that duplicates a project entry is dropped.
  The locale glossary is skipped when it is the same row as the project glossary, which
  happens for a locale set.
- **Design note — ordering and paging:** the merged list has no single SQL query, so it is
  sorted and paginated in PHP by `usort()` + `array_slice()`. The comparator is
  case-insensitive on term, then part of speech, then ID — the same shape as the single
  glossary's `ORDER BY term, part_of_speech, id` — so both modes page consistently.
- **Design note — editor fields:** `last_edited_by`, `user_login` and `user_display_name` are
  excluded from the payload. The legacy API attached them only for the HTML view; exposing
  them here would disclose user activity for no functional gain.

Test coverage map (`GP_Test_REST_Glossary_Entries_Controller`):

| Test | Case |
| --- | --- |
| `test_get_items_returns_entries` | happy path, glossary scoping |
| `test_get_items_requires_glossary_id` | S4, missing scope |
| `test_get_items_unknown_glossary_returns_not_found` | S7, glossary |
| `test_get_items_filters_by_term_case_insensitively` | `term` exact match |
| `test_get_items_returns_every_part_of_speech_for_a_term` | `term` with several parts of speech |
| `test_get_items_are_ordered` | ordering contract |
| `test_get_items_sends_pagination_headers` | `X-WP-Total`, `X-WP-TotalPages` |
| `test_get_items_sends_the_link_header` | happy path, RFC 5988 `Link`, filters preserved |
| `test_get_items_rejects_page_and_offset_together` | S11 |
| `test_get_items_rejects_translation_set_id_without_extended` | S5, inconsistent scope |
| `test_get_items_rejects_extended_without_translation_set_id` | S5, inconsistent scope |
| `test_get_items_extended_unknown_set_returns_not_found` | S7, set |
| `test_get_items_extended_uses_the_parent_project_glossary` | `extended=true`, parent project |
| `test_get_items_extended_merges_the_locale_glossary` | `extended=true`, merge and dedupe |
| `test_get_item_returns_the_entry` | happy path, single item |
| `test_get_item_returns_documented_fields` | happy path, field types, editor fields absent |
| `test_get_item_links` | happy path, `_links` |
| `test_get_item_unknown_id_returns_not_found` | S7 |
| `test_get_item_zero_id_returns_not_found` | S7 |
| `test_get_item_non_numeric_id_returns_rest_no_route` | S8 |
| `test_unsupported_method_returns_rest_no_route` | S8 |
| `test_options_documents_the_schema` | discoverability, schema |

No auth rows apply: both endpoints are public, so S1/S2 do not exist for them.

### `GET /locales/{slug}/projects` (LOC-03)

- **Purpose and consumer:** the locale overview as data — which projects are translated in a
  locale and how far along each one is, without scraping the locale HTML page.
- **Permission:** none, public. `permission_callback` is `__return_true`.
- **Arguments:** `set` (translation set slug, default `default`) plus the standard pagination
  set.
- **Response fields:** one row per active project that has a set in the locale with the
  requested slug: `project` (the same eight fields as `GET /projects/{id}`), `set` (`id`,
  `name`, `slug`, `locale`) and the four counts.
- **Status codes:** `200`; `400 glotpress_invalid_pagination`; `400 rest_invalid_param`;
  `404 glotpress_locale_not_found`; `404 glotpress_translation_set_not_found`.
- **Design note — flat rows, no rollups:** the legacy locale page groups sub projects under
  parents and adds a child's counts to the parent's totals when the child has no row of its
  own, and drops active children of inactive parents as orphans. Those semantics live in the
  template layer and are hard to express or paginate. The endpoint returns one row per
  project with the set's own counts, ordered by `path` (which sorts parents before their
  children), and lets the client build whatever tree it needs from `parent_project_id` and
  `path`. Agreed with the product owner during implementation.
- **Design note — counts:** `waiting_count()`, `current_count()`, `fuzzy_count()` and
  `all_count()` are the `GP_Translation_Set` methods the editor and the project page use, so
  the numbers cannot drift from the UI. They honour the hidden-original rule (anonymous
  callers get the public counts) and are cached per set by
  `update_status_breakdown()`, so a page costs one breakdown per set, not per count.
- **Design note — active projects only:** the JOIN filters `p.active = 1`, like the legacy
  page. An inactive project is invisible here even if it has sets.
- **Design note — 404 on a missing set:** when the locale has no set with the requested slug
  the endpoint answers `404 glotpress_translation_set_not_found`. The legacy page had an
  asymmetry (an empty page for `default`, a 404 for a named slug); the REST version is
  uniform: the set named in the request does not exist in that locale.
- **Design note — two queries, not N+1:** the sets page is one JOIN query; the projects of
  the page are fetched with one `IN (...)` query, mirroring the pattern in
  `GP_Translation::for_translation()`, rather than one `GP_Project::get()` per row.

Test coverage map (`GP_Test_REST_Locales_Controller`, locale projects tests):

| Test | Case |
| --- | --- |
| `test_get_locale_projects_lists_projects` | happy path, locale scoping, row shape |
| `test_get_locale_projects_reports_counts` | happy path, per-status counts, `all_count` |
| `test_get_locale_projects_excludes_hidden_originals_from_counts` | S13, counts |
| `test_get_locale_projects_orders_by_project_path` | ordering contract |
| `test_get_locale_projects_omits_inactive_projects` | active filter |
| `test_get_locale_projects_filters_by_set_slug` | `set` filter |
| `test_get_locale_projects_sends_pagination_headers` | `X-WP-Total`, `X-WP-TotalPages` |
| `test_get_locale_projects_links` | happy path, `_links` |
| `test_get_locale_projects_unknown_locale_returns_not_found` | S7, locale |
| `test_get_locale_projects_unknown_set_slug_returns_not_found` | S7, set |
| `test_get_locale_projects_rejects_page_and_offset_together` | S11 |
| `test_get_locale_projects_options_documents_the_schema` | discoverability, schema |

No auth rows apply: the endpoint is public, so S1/S2 do not exist for it.

### `GET /locales/{slug}/projects/progress` (LOC-04)

- **Purpose and consumer:** the locale page's project cards as data — a whole plugin's
  counts with its sub-projects' sets added together — plus the ordering the
  translate.wordpress.org `?filter=percent-completed` view applies. One request answers
  "the plugins with the most waiting strings" (`order_by=waiting`) and "the projects
  between 50% and 99%, most complete first" (`order_by=percent&percent_min=50&percent_max=99`),
  where a client otherwise pages the whole locale and re-sorts it itself.
- **Permission:** none, public. The counts come from `GP_Translation_Set`'s count methods,
  which already apply the hidden-original rule per caller, so the rollups do too.
- **Arguments:** `set` (default `default`), `project_id` (optional scope: rows are the
  active **children** of that project, the family listing; without it, the active
  top-level projects), `order_by` (`percent`, `translated`, `untranslated`, `waiting`,
  `fuzzy`, `warnings`), `order` (`desc` default), `percent_min`/`percent_max` (0–100
  inclusive; a crossed band is a `400 rest_invalid_param`).
- **Response fields:** the project object (the same eight fields as LOC-03's row), the
  locale and set slug echoed, and the rolled-up `current`, `untranslated`, `waiting`,
  `fuzzy`, `warnings`, `changesrequested`, `all` counts plus `percent_translated`.
- **Status codes:** `200`; `400 glotpress_invalid_pagination`; `400 rest_invalid_param`;
  `404 glotpress_locale_not_found`; `404 glotpress_project_not_found` (scope);
  `404 glotpress_translation_set_not_found` (no set of that slug in the locale, the LOC-03
  rule).
- **Design note — the rollup is the locale page's:** the walk from each set's project up
  to the row anchor (a direct child of the scope, or a top-level project) and the count
  accumulation are `GP_Route_Locale::single()`'s group logic, with its orphan rule kept:
  sets under an inactive ancestor are dropped, as the locale page drops orphan projects.
  The scope project's own set is not one of its children and is skipped.
- **Design note — LOC-03 stays flat, this rolls up:** the flat endpoint deliberately kept
  one row per set because a rolled-up row would make row identity ambiguous. Here the row
  set is fixed — one row per project — so the rollup cannot destabilise pagination; the
  two endpoints answer different questions (per-set detail vs per-project progress).
- **Design note — percent:** `floor(current / all * 100)` on the rolled-up sums, the same
  formula `GP_Translation_Set::percent_translated()` uses per set. Rows tie-break by
  `path`, so pages are stable whatever the ordering.

Test coverage map (`GP_Test_REST_Locales_Controller`, progress tests):

| Test | Case |
| `test_get_locale_projects_progress_rolls_up_counts` | happy path, sub-project rollup, percent |
| `test_get_locale_projects_progress_row_shape_and_links` | happy path, fields, `_links` |
| `test_get_locale_projects_progress_orders_by_waiting` | `order_by` both directions |
| `test_get_locale_projects_progress_orders_by_percent_by_default` | default ordering |
| `test_get_locale_projects_progress_percent_band` | band inclusive, totals reflect it |
| `test_get_locale_projects_progress_scopes_to_a_parent_project` | `project_id` scope, family's own set skipped |
| `test_get_locale_projects_progress_omits_inactive_projects` | active filter, orphan rule |
| `test_get_locale_projects_progress_counts_respect_hidden_originals` | S13, public vs writer counts |
| `test_get_locale_projects_progress_sends_the_link_header` | RFC 5988 `Link`, scope and band preserved |
| `test_get_locale_projects_progress_unknown_locale_returns_not_found` | S7, locale |
| `test_get_locale_projects_progress_unknown_set_slug_returns_not_found` | S7, set |
| `test_get_locale_projects_progress_unknown_scope_returns_not_found` | S7, scope project |
| `test_get_locale_projects_progress_rejects_invalid_ordering` | S5, `order_by` and `order` |
| `test_get_locale_projects_progress_rejects_a_crossed_band` | S5, band bounds and crossing |
| `test_get_locale_projects_progress_rejects_page_and_offset_together` | S11 |
| `test_get_locale_projects_progress_options_documents_the_schema` | discoverability, args, schema |

No auth rows apply: the endpoint is public, so S1/S2 do not exist for it.

### Verified plan decisions (read phase close-out)

- **SYS-01 dropped:** `/wp-json/glotpress/v1` auto-indexes (verified against the integration
  environment — it returns the namespace, every route with its arguments, and `_links`), so a
  separate namespace index endpoint would only duplicate the core index. The endpoint is not
  implemented and the route table stays one shorter than the original 59.
- **USR-01, USR-02, USR-03 dropped:** WordPress owns users. `/wp/v2/users/me` already turns a
  credential into a user ID, and GlotPress has no user resource of its own to manage — the
  legacy profile endpoints would only re-expose WordPress data. The users controller, its
  routes, tests and documentation were removed; a client resolves `user_id` values through the
  WordPress users API. The spec is 54 endpoints.
- **TS-06 dropped:** `GET /translation-sets/{id}` already returns every count (`current`,
  `waiting`, `fuzzy`, `changesrequested`, `untranslated`, `warnings`, `all`) plus
  `percent_translated` and `last_modified`. A stats-only sub-route would repeat the same
  numbers with no added value. Agreed with the product owner.
- **PRJ-06 dropped:** the only non-redundant form — a project-wide aggregate over all of a
  project's sets — was not wanted, and a per-set breakdown already exists as
  `GET /translation-sets?project_id={id}`. Agreed with the product owner.
- **Locale ordering** (`GET /locales`): sorts by `english_name`, slug as tiebreaker — the
  legacy page's order, made total so pagination is stable.

With SYS-01, TS-06 and PRJ-06 dropped and the three user endpoints removed (WordPress owns
users; clients use `/wp/v2/users/me`), the read API was 23 `GET` endpoints. The wp-translator
review then added two reads it needed — the project strings collection (TR-08) and the
rolled-up, orderable project progress listing (LOC-04) — so the read API is 25 `GET`
endpoints and the whole spec is 56 endpoints.

### `GET /meta`, `PUT /meta` (SYS-03, SYS-04)

- **Purpose and consumer:** the `gp_meta` table over HTTP. GlotPress itself never reads it;
  the `gp_get_meta()`/`gp_update_meta()` helpers are a public API for plugins to attach
  key/value data to GlotPress objects. The REST pair gives the same surface to tooling that
  cannot load the plugin — reading what a plugin stored, and storing its own annotations.
- **Permission:** reads are public for public objects; the hidden-original rule applies (the
  meta of a hidden original, or of a translation of one, is a `404` to callers who cannot
  write to the project, because the object itself is). Writes require the object's own write
  right: `write` on the project for `project`, `original`, `translation`, `translation_set`;
  `approve` on the set for `glossary`, `glossary_entry`. Both were agreed with the product
  owner during implementation.
- **Arguments:** `object_type` is an enum of the six GlotPress things — the types with a
  `$meta_object_type`, so a row is always tied to something GlotPress can load and authorise.
  A type a plugin invents is rejected (`400 rest_invalid_param`); such plugins already use the
  PHP API. `value` is scalar-only (`string`, `integer`, `number`, `boolean`), per the plan's
  "restricting is safer": an open schema would let a caller push arbitrary structures through
  `maybe_serialize()`. Richer values stay possible through the PHP API.
- **Response fields:** GET returns the meta map as a JSON object (`{}` when empty — a plain
  PHP array would encode as `[]`); a value can be any JSON type because the PHP API also
  stores arrays and objects. PUT returns `{ key, value }`, echoing the **sanitized** key so
  the caller learns the name the value is actually stored under.
- **Status codes:** `200`; `400 rest_missing_callback_param`; `400 rest_invalid_param`;
  `404 glotpress_{type}_not_found`; `401 rest_forbidden`; `403 glotpress_forbidden`; `500
  glotpress_meta_storage_failed`.
- **Design note — write endpoint shape:** only `PUT` is registered. The plan names PUT and
  upsert semantics (same request, created or replaced) map to PUT rather than POST; a POST to
  `/meta` is a `404 rest_no_route`, consistent with every other method/route mismatch.
- **Design note — permission callback:** the write permission is checked in a real
  `permission_callback`, not in the callback after `__return_true`. The callback runs before
  argument validation, so it defers to validation when the arguments do not identify an
  object: a `400 rest_invalid_param` beats a speculative 404. The loaded object is memoised,
  so the callback and the handler share one database read.
- **Design note — hidden rule in the write check:** for `original` and `translation` the
  permission callback applies the read rule first, so a caller who cannot even see a hidden
  original gets a `404`, never a `403` that would confirm the ID exists. The rule is the
  original's own: `current_user_can( 'write', 'project', <project_id> )`.
- **Design note — key sanitisation:** `gp_sanitize_meta_key()` strips everything but
  `[A-Za-z0-9_]`, and a key that sanitises to nothing (`'!!!'`) is rejected with `400
  rest_invalid_param` rather than stored under an empty key.
- **Design note — meta is public:** the read endpoint has no per-key access control: for any
  object the caller may read, every key is returned. This is the deliberate contract of the
  existing `gp_meta` API, and both the README and the endpoint docs say so. Secrets do not
  belong in meta; plugins that must store private data keep it outside this table.
- **Design note — failure path:** `gp_update_meta()` returning `false` (the insert or update
  failed) surfaces as `500 glotpress_meta_storage_failed`, the only 5xx in the API so far.

Test coverage map (`GP_Test_REST_Meta_Controller`):

| Test | Case |
| --- | --- |
| `test_get_items_returns_the_meta_map` | happy path, map shape |
| `test_get_items_returns_an_empty_object_without_meta` | `{}` vs missing |
| `test_get_items_serves_every_object_type` | happy path, all six types |
| `test_get_items_hidden_original_meta_returns_not_found` | S13, anonymous |
| `test_get_items_hidden_original_meta_is_visible_to_writers` | S13 inverse |
| `test_get_items_hidden_translation_meta_returns_not_found` | S13, translation of hidden |
| `test_get_items_unknown_object_returns_not_found` | S7 |
| `test_get_items_missing_object_type_returns_missing_param` | S4 |
| `test_get_items_missing_object_id_returns_missing_param` | S4 |
| `test_get_items_rejects_unknown_object_type` | S5 |
| `test_get_items_rejects_zero_object_id` | S5 |
| `test_put_item_stores_a_value` | happy path, storage round trip |
| `test_put_item_updates_an_existing_value` | upsert replaces |
| `test_put_item_sanitizes_the_key` | key sanitisation contract |
| `test_put_item_allows_project_writers_for_project_scoped_types` | S2, per-type write right |
| `test_put_item_allows_validators_for_glossary_types` | S2, per-type write right |
| `test_put_item_requires_authentication` | S1 |
| `test_put_item_forbids_users_without_the_permission` | S2 |
| `test_put_item_forbids_validators_for_project_scoped_types` | S2, cross-type negative |
| `test_put_item_hidden_original_is_not_found_for_strangers` | S13, no 403 leak |
| `test_put_item_unknown_object_returns_not_found` | S7 |
| `test_put_item_missing_key_returns_missing_param` | S4 |
| `test_put_item_missing_value_returns_missing_param` | S4 |
| `test_put_item_rejects_non_scalar_values` | S5, value restriction |
| `test_put_item_rejects_a_key_without_usable_characters` | S5, key restriction |
| `test_unsupported_method_returns_rest_no_route` | S8, PUT-only |
| `test_options_documents_the_schema` | discoverability, both endpoints' args |

### `GET /settings`, `PATCH /settings` (USR-04, USR-05)

- **Purpose and consumer:** the editor's per-user preferences over HTTP, so a client can
  mirror or pre-configure the translation editor experience.
- **Permission:** authentication only (`check_authentication()`), like the legacy settings
  page, which requires a login but no GlotPress right.
- **Arguments:** the three settings the editor reads — `per_page`, `default_sort` (`by`,
  `how`) and `timezone` — agreed with the product owner. The settings page also offers a
  date format and 24-hour time; they stay UI-only for v1 so the contract stays at the three
  planned keys.
- **Response fields:** the effective settings, not the raw options: `per_page` falls back to
  15, `default_sort` to `priority`/`desc`, `timezone` to the site choice — the same values
  the settings form preselects.
- **Status codes:** `200`; `400 rest_invalid_param`; `401 rest_not_logged_in`.
- **Design note — validation:** `default_sort.by` is validated against
  `gp_get_sort_by_fields()` and `how` against `asc`/`desc`, so a plugin that filters the sort
  fields automatically extends the enum. `timezone` must survive `gp_sanitize_timezone()`
  unchanged, or be the empty string that means "follow the site".
- **Design note — follow-the-site:** like the legacy form, a timezone that is empty or equals
  `gp_get_site_timezone_choice()` is *deleted* rather than stored, so the user keeps
  following the site when the site changes; the legacy comment calls this out and the REST
  pair preserves it. `per_page` is bounded below by 1 — the legacy form stored anything.
- **Design note — partial PATCH:** only sent keys change, and a sent `default_sort` merges
  with the stored keys, matching what a form round-trip does for the user.
- **Design note — PATCH only:** the update route registers `PATCH` alone; `POST /settings`
  is a `404 rest_no_route`, consistent with the meta endpoint being `PUT`-only.

Test coverage map (`GP_Test_REST_Settings_Controller`):

| Test | Case |
| --- | --- |
| `test_get_item_returns_the_defaults` | happy path, effective defaults |
| `test_get_item_returns_the_stored_settings` | happy path, stored values |
| `test_get_item_links` | happy path, `_links` |
| `test_patch_item_updates_every_setting` | happy path, storage round trip |
| `test_patch_item_is_partial` | partial update contract |
| `test_patch_item_merges_default_sort_keys` | partial `default_sort` |
| `test_patch_item_empty_timezone_follows_the_site` | follow-the-site semantics |
| `test_patch_item_site_timezone_is_not_stored` | follow-the-site semantics |
| `test_patch_item_rejects_unknown_sort_by` | S5 |
| `test_patch_item_rejects_unknown_sort_how` | S5 |
| `test_patch_item_rejects_unknown_timezone` | S5 |
| `test_patch_item_rejects_invalid_per_page` | S5 |
| `test_get_item_requires_authentication` | S1 |
| `test_patch_item_requires_authentication` | S1 |
| `test_unsupported_method_returns_rest_no_route` | S8, PATCH-only |
| `test_options_documents_the_schema` | discoverability, update args |

### `POST /translations`, `PATCH /translations/{id}` (TR-03, TR-07)

- **Purpose and consumer:** the translator loop over HTTP — submit a suggestion, then
  approve, reject or re-flag it — without the editor's HTML routes.
- **Permission:** submit needs `edit` on the set, which GlotPress grants to every logged-in
  user (`gp_allow_everyone_to_translate`), and `status=current` additionally needs
  `approve/set` or `write/project`, matching the plan. PATCH keeps the legacy
  `set_status` gate: the author of a waiting suggestion may withdraw or re-flag it, judging
  any translation needs `approve/translation`, which the advanced-permissions chain maps to
  the validator right for the set. The plan's "edit/set" shorthand was a summary of exactly
  these rules.
- **Arguments:** POST takes `original_id`, `translation_set_id`, `translations[]` (strings,
  one per plural form, empty string for untranslated forms) and `status` (`waiting` default,
  `current` for approvers). PATCH takes `status` only, from `current`, `waiting`,
  `rejected`, `fuzzy`, `changesrequested` — not `old`, which only approving sets.
- **Response fields:** the same row shape as `GET /translations/{id}`; POST answers `201`
  with `Location`.
- **Status codes:** `201`; `200`; `400 rest_missing_callback_param`; `400
  rest_invalid_param`; `401 rest_forbidden`; `403 glotpress_forbidden`; `404
  glotpress_{set,original,translation}_not_found`; `409 glotpress_duplicate_translation`;
  `422 glotpress_invalid_translation`; `500 glotpress_translation_storage_failed`.
- **Design note — new endpoint added:** the agreed 56-endpoint spec had no way to *submit* a
  translation — TR-03..TR-06 are PATCH/DELETE/batch/discard — so the API could read and judge
  but never write new text except through a PO import. Agreed with the product owner:
  `POST /translations` is the single-row submit, and the import endpoints stay bulk-only,
  mirroring the editor/import-screen split in the UI. The spec is now 57 endpoints.
- **Design note — submissions never update rows:** the product owner confirmed the legacy
  data model: a text change is a new row, never an edit of the old one, so the history stays
  visible — approving supersedes the previous current row as `old`. Consequently PATCH is
  status-only, and a `translations` argument on PATCH is loudly rejected with a pointer to
  POST rather than silently ignored.
- **Design note — faithful to `translations_post()`:** the submit flow runs the same checks
  in the same order: blocking errors first (`GP::$translation_errors`), then the identical
  current/waiting/fuzzy refusal, then the declined-content refusal
  (`GP_Translation_Set::get_blocked_suggestion_reason()`), then the row is created as
  `waiting` and `set_status()` applies the target — so approving runs
  `set_as_current()` with its supersede logic and cache cleaning. One deliberate omission:
  the editor silently approves an identical *waiting* row when its author re-saves it; the
  API answers `409` instead, because approving is a separate, explicit call.
- **Design note — the duplicate comparison:** the legacy pads the forms to `nplurals` and
  compares loosely, so a stored empty string matches a padded null. The endpoint normalizes
  both sides with `strval()` and compares strictly — same outcome, no loose comparison.
- **Design note — 409/422:** duplicates and declined content answer `409
  glotpress_duplicate_translation`, a distinct status from validation failures; a submission
  that fails the blocking checks answers `422 glotpress_invalid_translation` with the
  messages in `data.messages`, mirroring `glotpress_import_failed`'s 422 for content the
  parsers reject.
- **Design note — PATCH permission callback:** the gate needs the row and the requested
  status, so it runs as a real `permission_callback` that defers to validation when the
  status argument is unusable and memoises nothing the callback re-checks cheaply;
  `can_set_status()` runs again inside the handler so the
  `gp_pre_can_set_translation_status` filter stays decisive.

Test coverage map (`GP_Test_REST_Translations_Controller`, write tests):

| Test | Case |
| --- | --- |
| `test_post_item_submits_a_translation` | happy path, `201`, `Location`, row shape |
| `test_post_item_stores_the_plural_forms` | happy path, plural forms |
| `test_post_item_allows_a_validator_to_store_current` | S2, approve path, supersede to `old` |
| `test_post_item_recalculates_warnings` | warnings stored on the row |
| `test_post_item_allows_resubmitting_withdrawn_suggestions` | withdrawn-own exception |
| `test_post_item_requires_authentication` | S1 |
| `test_post_item_rejects_approving_without_the_right` | S2, `status=current` gate |
| `test_post_item_unknown_set_returns_not_found` | S7, set |
| `test_post_item_unknown_original_returns_not_found` | S7, original |
| `test_post_item_rejects_an_original_of_another_project` | S5, set/original mismatch |
| `test_post_item_hidden_original_is_not_found_for_strangers` | S13 |
| `test_post_item_hidden_original_is_submittable_by_writers` | S13 inverse |
| `test_post_item_rejects_empty_translations` | S5 |
| `test_post_item_rejects_missing_arguments` | S4 |
| `test_post_item_rejects_an_unknown_status` | S5, enum |
| `test_post_item_rejects_blocking_errors` | S9, 422 |
| `test_post_item_rejects_identical_current_translations` | S10, 409 |
| `test_post_item_rejects_identical_waiting_translations` | S10, 409 |
| `test_post_item_rejects_resubmitting_declined_content` | S10, 409 |
| `test_patch_item_approves_a_translation` | happy path, supersede, `user_last_modified` |
| `test_patch_item_rejects_a_translation` | happy path, reject |
| `test_patch_item_allows_the_author_to_withdraw_their_suggestion` | S2, own-waiting exception |
| `test_patch_item_moves_a_translation_to_fuzzy` | happy path, fuzzy |
| `test_patch_item_requires_authentication` | S1 |
| `test_patch_item_forbids_users_without_the_right` | S2 |
| `test_patch_item_forbids_the_author_from_approving_their_own_suggestion` | S2, approval still gated |
| `test_patch_item_unknown_id_returns_not_found` | S7 |
| `test_patch_item_rejects_missing_status` | S4 |
| `test_patch_item_rejects_status_old` | S5, `old` excluded |
| `test_patch_item_rejects_the_translations_argument` | S5, pointer to POST |
| `test_patch_item_rejects_approving_a_translation_with_errors` | S9, 422 on approve |
| `test_write_options_document_the_arguments` | discoverability, both endpoints' args |

### `POST /translations/batch`, `DELETE /translations/{id}/warnings/{key}` (TR-05, TR-06)

- **Purpose and consumer:** the reviewer's toolbar — approve a page of suggestions in one
  call, and clear a warning flag — without scraping the editor.
- **Permission:** the batch needs `approve` on the set, the legacy bulk route's gate, which
  validator permissions satisfy. Discarding a warning keeps the legacy
  `can_approve_translation_or_forbidden` gate: the author of a waiting suggestion may manage
  its warnings, anyone else needs `approve/translation`.
- **Arguments:** the batch takes `translation_set_id`, `action`
  (`approve`, `reject`, `changesrequested`, `fuzzy`, `copy-original`) and `ids[]` —
  translation IDs or the editor's row IDs (`original_id-translation_id`, with an empty
  translation part for untranslated originals, which is how `copy-original` addresses
  them), per the plan's "accept both, document one". `set-priority` is deliberately absent:
  priorities belong to originals, and the originals write endpoints own them. The warning
  route takes the warning key in the path.
- **Response fields:** the batch returns `{ action, translation_set_id, results[] }`, one
  entry per input ID (`input` echo, `id`, `row_id` where known, `result`, `status` where
  applicable, `translation_id` for copies). The warning route returns the updated
  translation row.
- **Status codes:** `200`; `400 rest_missing_callback_param`; `400 rest_invalid_param`;
  `401 rest_forbidden`; `403 glotpress_forbidden`; `404
  glotpress_{set,translation}_not_found`; `404 glotpress_warning_not_found`; `500
  glotpress_translation_storage_failed`.
- **Design note — per-ID results:** the legacy route silently drops row IDs outside the set
  and reports only aggregate counts ("5 approved, 2 refused"). A REST client cannot map an
  aggregate back to its IDs, so the endpoint reports every ID with its own outcome; the
  results vocabulary covers everything the legacy counted plus what it dropped silently
  (`out_of_scope`, `not_found`, `invalid`).
- **Design note — key-only warnings:** agreed with the product owner: warnings are stored
  per plural form, but a caller seeing the same key on several forms wants them all gone, so
  the route addresses the key and discards it everywhere. The legacy hook
  `gp_warning_discarded` still fires with the same payload, so listeners keep working.
- **Design note — copy-original:** the flow is `_bulk_copy_original()`'s: first form gets the
  singular, the others the plural; originals with any current, waiting, fuzzy or
  changes-requested translation are skipped; the copy is created as `waiting` and then
  `set_status('current')` — a copy that cannot be approved stays a suggestion. The
  status actions all go through `GP_Translation::set_status()`, so superseding, demotions and
  cache cleaning are the editor's code paths, and an approval whose row has blocking errors
  is `refused` with the row left alone.
- **Design note — hidden originals:** the batch applies the same non-disclosure rule as the
  item routes: a translation of a hidden original is `out_of_scope` for callers who cannot
  write to the project, rather than a 404 per ID, because the ID was already named by the
  caller — the result only says the batch did not touch it.

Test coverage map (`GP_Test_REST_Translations_Controller`, batch and warning tests):

| Test | Case |
| --- | --- |
| `test_delete_warning_discards_the_warning` | happy path, persisted |
| `test_delete_warning_discards_only_the_key` | other keys survive |
| `test_delete_warning_discards_the_key_from_every_form` | all-forms contract |
| `test_delete_warning_fires_the_hook` | `gp_warning_discarded` compatibility |
| `test_delete_warning_allows_the_author_of_a_waiting_suggestion` | S2, own-waiting exception |
| `test_delete_warning_requires_authentication` | S1 |
| `test_delete_warning_forbids_users_without_the_right` | S2 |
| `test_delete_warning_unknown_key_returns_not_found` | S7, warning |
| `test_delete_warning_unknown_translation_returns_not_found` | S7, translation |
| `test_delete_warning_unsupported_method_returns_rest_no_route` | S8, DELETE-only |
| `test_batch_approves_translations` | happy path, result shape |
| `test_batch_accepts_row_ids` | row ID inputs |
| `test_batch_rejects_and_requests_changes` | `reject`, `changesrequested` |
| `test_batch_reports_out_of_scope_ids` | set scoping, untouched |
| `test_batch_reports_hidden_translations_as_out_of_scope` | S13 in batch form |
| `test_batch_reports_unknown_and_invalid_ids` | `not_found`, `invalid` |
| `test_batch_reports_refused_approvals` | S9 in batch form, others still run |
| `test_batch_copy_original_copies_untranslated_originals` | happy path, copy |
| `test_batch_copy_original_skips_translated_originals` | `skipped` |
| `test_batch_copy_original_reports_failed_copies` | `failed`, blocking errors |
| `test_batch_requires_authentication` | S1 |
| `test_batch_forbids_users_without_the_right` | S2 |
| `test_batch_unknown_set_returns_not_found` | S7 |
| `test_batch_rejects_an_unknown_action` | S5, enum without `set-priority` |
| `test_batch_requires_ids` | S4, required and non-empty |
| `test_batch_options_document_the_arguments` | discoverability |

### `DELETE /translations/{id}` (TR-04)

- **Purpose and consumer:** row cleanup for validators — removing spam or corrupt suggestions
  entirely, which the UI never could.
- **Permission:** `approve/translation`, the strictest single-translation gate the legacy
  has, mapped to the validator right by the advanced-permissions chain. The own-waiting
  exception of the status endpoints deliberately does not apply: withdrawing your own
  suggestion is `PATCH` with `rejected`, which keeps the row, while deleting destroys
  history — a right worth keeping separate.
- **Arguments:** the translation ID in the path.
- **Response fields:** none; `204`.
- **Status codes:** `204`; `401 rest_forbidden`; `403 glotpress_forbidden`; `404
  glotpress_translation_not_found`; `500 glotpress_translation_storage_failed`.
- **Design note — cache and hook:** the deletion runs `GP_Translation::delete()`, whose
  `after_delete()` fires the legacy `gp_translation_deleted` action, and then cleans the
  translation set's cached counts with `gp_clean_translation_set_cache()`, which a status
  change does through `set_status()` but a raw delete would skip.

Test coverage map (`GP_Test_REST_Translations_Controller`, delete tests):

| Test | Case |
| --- | --- |
| `test_delete_item_deletes_a_translation` | happy path, `204`, gone, counts refreshed |
| `test_delete_item_fires_the_hook` | `gp_translation_deleted` compatibility |
| `test_delete_item_requires_authentication` | S1 |
| `test_delete_item_forbids_users_without_the_right` | S2 |
| `test_delete_item_forbids_the_author_of_a_waiting_suggestion` | S2, withdraw vs delete |
| `test_delete_item_unknown_id_returns_not_found` | S7 |
| `test_delete_item_hidden_translation_returns_not_found_for_strangers` | S13 |

### `POST /glossary-entries`, `PATCH /glossary-entries/{id}`, `DELETE /glossary-entries/{id}` (GLE-03, GLE-04, GLE-05)

- **Purpose and consumer:** glossary maintenance without the HTML form — adding terms,
  fixing translations and removing stale entries.
- **Permission:** the legacy gate for all three flows: `approve` on the glossary's own
  translation set (the set the glossary row names, not a parent project's), which validator
  permissions grant.
- **Arguments:** create takes `glossary_id`, `term` (required), `translation`, `comment`
  (default `""`) and `part_of_speech` (default `noun`, enum from
  `GP_Glossary_Entry->parts_of_speech`). PATCH takes the same four content fields, all
  optional — only sent keys change — and no `glossary_id`, because the legacy edit flow
  explicitly keeps an entry in its glossary.
- **Response fields:** the same entry shape as `GET /glossary-entries/{id}`; create answers
  `201` with `Location`; delete answers `204`.
- **Status codes:** `201`; `200`; `204`; `400 rest_missing_callback_param`; `400
  rest_invalid_param`; `401 rest_forbidden`; `403 glotpress_forbidden`; `404
  glotpress_{glossary,glossary_entry}_not_found`; `409
  glotpress_duplicate_glossary_entry`; `500 glotpress_glossary_entry_storage_failed`.
- **Design note — validation:** the create and update endpoints reuse the model's own rules.
  `term` is checked in the argument validation with `gp_is_ascii_string()` — the exact
  function `consisting_only_of_ASCII_characters` registers — so an empty or unprintable term
  is a `400 rest_invalid_param` rather than a storage failure, and the part of speech enum
  comes from the model's list.
- **Design note — duplicates:** like the legacy add flow, an entry with the same term,
  translation and part of speech in the same glossary is refused with `409
  glotpress_duplicate_glossary_entry`. The legacy edit flow does not re-check duplicates on
  update, and neither does PATCH.
- **Design note — last editor:** the caller becomes `last_edited_by` and `date_modified` is
  refreshed by the model, but the editor-only fields stay excluded from every response, as on
  the read endpoints.

Test coverage map (`GP_Test_REST_Glossary_Entries_Controller`, write tests):

| Test | Case |
| --- | --- |
| `test_post_item_adds_an_entry` | happy path, `201`, `Location`, editor fields absent |
| `test_post_item_defaults` | defaults: `noun`, empty translation and comment |
| `test_post_item_rejects_identical_entries` | S10, 409 |
| `test_post_item_requires_authentication` | S1 |
| `test_post_item_forbids_users_without_the_right` | S2 |
| `test_post_item_unknown_glossary_returns_not_found` | S7, glossary |
| `test_post_item_rejects_missing_arguments` | S4 |
| `test_post_item_rejects_an_unknown_part_of_speech` | S5 |
| `test_post_item_rejects_invalid_terms` | S5, empty and unprintable |
| `test_patch_item_updates_only_the_sent_keys` | happy path, partial update, last editor |
| `test_patch_item_keeps_the_entry_in_its_glossary` | `glossary_id` is not an argument |
| `test_patch_item_requires_authentication` | S1 |
| `test_patch_item_forbids_users_without_the_right` | S2 |
| `test_patch_item_unknown_id_returns_not_found` | S7 |
| `test_patch_item_rejects_an_unknown_part_of_speech` | S5 |
| `test_delete_item_deletes_an_entry` | happy path, `204`, gone |
| `test_delete_item_requires_authentication` | S1 |
| `test_delete_item_forbids_users_without_the_right` | S2 |
| `test_delete_item_unknown_id_returns_not_found` | S7 |
| `test_write_options_document_the_arguments` | discoverability, PATCH without `glossary_id` |

### `POST /glossary-entries/import`, `POST /glossary-entries/import-file`, `GET /glossary-entries/export`, `GET /glossary-entries/export-file` (GLE-06, GLE-06F, GLE-07, GLE-07F)

- **Purpose and consumer:** moving glossaries in and out — seeding terms from a CAT tool,
  feeding a translation memory, backing a glossary up.
- **Permission:** import needs the `approve` right on the glossary's set, the legacy import
  screen's gate. Exports are public, like the legacy CSV download.
- **Arguments:** the import endpoint takes `glossary_id` + `content` (the CSV text); the
  file endpoint takes `glossary_id` + a multipart `file`, validated against
  `WP_REST_Request::get_file_params()` because WordPress does not merge multipart fields
  into the body parameters. Exports take `glossary_id`.
- **Response fields:** the import report is `{ glossary_id, imported, invalid, existing,
  errors[] }`, with every invalid row identified as `{ term, row }` — the legacy capped the
  list at ten because the message reached the next page through a cookie; a REST body has no
  such limit. `export` returns the whole glossary, ordered by term, in the item shape.
  `export-file` returns `{ url, format, filename }` pointing at the legacy download route,
  never streaming a body.
- **Status codes:** `200`; `400 rest_missing_callback_param`; `400 rest_invalid_param`;
  `401 rest_forbidden`; `403 glotpress_forbidden`; `404 glotpress_glossary_not_found`;
  `422 glotpress_import_failed`; `500 glotpress_glossary_entry_storage_failed` (temp file
  could not be written).
- **Design note — one parser:** the CSV reading moved from the legacy route into
  `GP_Glossary_Entry::import_entries_from_csv()`, which returns structured results
  (`added`, `invalid[]`, `existing`); the legacy route formats the same cookie messages
  from that structure, so the UI is byte-identical while the REST endpoints format the
  report. The formula-escaping helpers moved to the model with it, and the route delegates.
  One deliberate change: rows with more than four columns are now reported as invalid with
  their term, where the legacy mangled them into garbage that failed validation with a
  mangled identifier — same outcome, honest message.
- **Design note — direct file operations:** the parser and the temp-file handling use
  `fopen`/`fputcsv`/`unlink` like the legacy code they replace; `WP_Filesystem` is not
  loaded for REST requests and credential plumbing for a request-scoped temp file would be
  disproportionate. Marked with `phpcs:ignore` comments.
- **Design note — the download URL:** per the plan's export rules, `export-file` returns the
  legacy route's URL: `/projects/{path}/{locale}/{set}/glossary/-export` for project
  glossaries (verified live), `/languages/{locale}/{set}/glossary/-export` for locale
  glossaries (verified live). If those routes are ever removed, `export-file` must switch
  to streaming.
- **Design note — no flush:** the legacy import form's flush option (delete everything
  first) is not in the v1 contract the plan pinned; deleting entries is the
  `DELETE /glossary-entries/{id}` loop, and a bulk flush can be added later if needed.

Test coverage map (`GP_Test_REST_Glossary_Entries_Controller`, import and export tests):

| Test | Case |
| --- | --- |
| `test_import_items_adds_entries` | happy path, report, last editor |
| `test_import_items_reports_invalid_and_existing_rows` | report vocabulary |
| `test_import_items_unescapes_formula_values` | CSV escaping round-trip |
| `test_import_items_skips_blank_lines_and_reports_extra_columns` | blank lines, extra columns |
| `test_import_items_rejects_a_header_for_another_locale` | S9, 422 |
| `test_import_items_requires_authentication` | S1 |
| `test_import_items_forbids_users_without_the_right` | S2 |
| `test_import_items_unknown_glossary_returns_not_found` | S7 |
| `test_import_items_rejects_missing_content` | S4 |
| `test_import_items_from_file_uses_the_same_parser` | happy path, multipart |
| `test_import_items_from_file_requires_a_file` | S5 |
| `test_export_items_returns_every_entry` | happy path, ordering, item shape |
| `test_export_items_unknown_glossary_returns_not_found` | S7 |
| `test_export_file_item_returns_the_project_download_url` | happy path, project URL |
| `test_export_file_item_returns_the_locale_download_url` | happy path, languages URL |
| `test_export_file_item_unknown_glossary_returns_not_found` | S7 |
| `test_import_export_options_document_the_arguments` | discoverability |

The legacy cookie-message formatting is covered unchanged by
`GP_Test_Route_Glossary_Entry_Csv`, which asserts the exact strings after the refactor.

### `POST /projects`, `PATCH /projects/{id}`, `DELETE /projects/{id}`, `POST /projects/{id}/branch` (PRJ-03, PRJ-04, PRJ-05, PRJ-07)

- **Purpose and consumer:** project management over HTTP — creating the project tree,
  editing metadata, branching releases and removing dead projects.
- **Permission:** create needs `write` on the parent — a top-level project has no parent,
  so it needs a global `write` or `admin`, which is what `user_can()` falls back to for a
  null object, exactly as the plan noted. Update needs `write` on the project plus, for a
  move, `write` on the new parent. Delete needs `delete` on the project. Branch needs
  `write` on both the source and the target parent, the legacy branch gate.
- **Arguments:** create takes `name` (required) and the five editable fields with
  defaults; PATCH takes the five editable fields without defaults — only sent keys change,
  and an argument carrying a default would rewrite its field on every update. `force`
  guards the delete cascade; branch takes `name` (required), `slug`, and description /
  source URL template defaulting to the source's, like the legacy form's prefill.
- **Response fields:** the item shape of `GET /projects/{id}`; create and branch answer
  `201` with `Location`; delete answers `204`.
- **Status codes:** `201`; `200`; `204`; `400 rest_missing_callback_param`; `400
  rest_invalid_param`; `401 rest_forbidden`; `403 glotpress_forbidden`; `404
  glotpress_project_not_found`; `409 glotpress_project_has_children`; `422
  glotpress_invalid_project`; `500 glotpress_project_storage_failed`.
- **Design note — the force guard:** agreed with the product owner. `GP_Project::delete()`
  cascades through sub-projects, sets, translations, originals, glossaries and permissions,
  so a plain DELETE would be a one-call tree wipe. `force=false` refuses with `409
  glotpress_project_has_children` when the project has sub-projects, originals or
  translations, and `data.counts` names how much of each; `force=true` confirms. The
  legacy's protection was a confirmation page, which an API caller does not have.
- **Design note — argument defaults split:** the editable fields carry their defaults only
  on the create endpoint. A PATCH must see an unsent argument as absent, or the default
  would overwrite the stored value — caught by a test where every PATCH silently reset the
  slug, re-derived from the name on save.
- **Design note — path recomputation:** the update saves with no arguments, which runs
  `GP_Project::after_save()` → `update_path()`, so the path follows slug and parent changes
  exactly like the legacy edit. The move rules are the legacy edit flow's:
  `is_self_or_ancestor_of()` refuses cycles, and the new parent needs `write`.
- **Design note — branch:** the copy is `duplicate_project_contents_from()` itself —
  originals, sets, translations and glossaries for the root, then every sub-project with
  the hierarchy preserved. The new project inherits the source's `active`, and the
  description and source URL template default to the source's, mirroring the prefilled
  legacy form.

Test coverage map (`GP_Test_REST_Projects_Controller`, write tests):

| Test | Case |
| --- | --- |
| `test_post_item_creates_a_project` | happy path, `201`, slug and path derived |
| `test_post_item_creates_a_sub_project` | happy path, parent path |
| `test_post_item_allows_a_writer_of_the_parent` | S2, write-on-parent |
| `test_post_item_requires_authentication` | S1 |
| `test_post_item_forbids_a_writer_of_another_project` | S2 |
| `test_post_item_forbids_project_writers_from_top_level` | S2, top-level needs a global right |
| `test_post_item_unknown_parent_returns_not_found` | S7 |
| `test_post_item_rejects_missing_name` | S4 |
| `test_patch_item_updates_only_the_sent_keys` | happy path, partial update |
| `test_patch_item_recomputes_the_path_on_slug_change` | path recomputation |
| `test_patch_item_moves_a_project_under_a_new_parent` | happy path, move + write on both |
| `test_patch_item_rejects_moving_under_itself` | S5, cycle |
| `test_patch_item_rejects_moving_under_a_sub_project` | S5, cycle |
| `test_patch_item_forbids_moving_without_write_on_the_new_parent` | S2, move gate |
| `test_patch_item_requires_authentication` | S1 |
| `test_patch_item_forbids_users_without_the_right` | S2 |
| `test_patch_item_unknown_id_returns_not_found` | S7 |
| `test_patch_item_unknown_parent_returns_not_found` | S7 |
| `test_delete_item_deletes_an_empty_project` | happy path, `204` without force |
| `test_delete_item_with_force_cascades` | happy path, the full cascade |
| `test_delete_item_without_force_reports_the_cascade` | S10, 409 + counts, nothing deleted |
| `test_delete_item_requires_authentication` | S1 |
| `test_delete_item_forbids_users_without_the_right` | S2, write does not include delete |
| `test_delete_item_unknown_id_returns_not_found` | S7 |
| `test_branch_item_copies_the_source_contents` | happy path, contents and hierarchy |
| `test_branch_item_defaults_to_the_source_values` | prefill defaults, inherited active |
| `test_branch_item_requires_authentication` | S1 |
| `test_branch_item_forbids_a_writer_of_the_target_parent_only` | S2, both rights needed |
| `test_branch_item_forbids_a_writer_of_the_source_only` | S2, both rights needed |
| `test_branch_item_unknown_source_returns_not_found` | S7 |
| `test_branch_item_unknown_parent_returns_not_found` | S7 |
| `test_branch_item_rejects_missing_name` | S4 |
| `test_write_options_document_the_arguments` | discoverability, all three writes |
| `test_branch_options_document_the_arguments` | discoverability |

### `POST /translation-sets`, `PATCH /translation-sets/{id}`, `DELETE /translation-sets/{id}` (TS-03, TS-04, TS-05)

- **Purpose and consumer:** creating and managing a project's locale sets — the first step
  before translations can be submitted for a locale.
- **Permission:** create needs `write` on the target project; edit needs `write` on the
  set's current project (the legacy edit flow's rule, "independent of any project supplied
  in the request"); delete needs `delete` on that project.
- **Arguments:** create takes `project_id` and `locale` (required), `name` (defaults to the
  locale's English name) and `slug` (defaults to `default`, the legacy form's prefill).
  PATCH takes `name` and `slug` only, without defaults, so an unsent argument never touches
  the field — the set's project and locale are fixed, per the plan's argument list, unlike
  the legacy form which could move a set between projects.
- **Response fields:** the item shape of `GET /translation-sets/{id}`; create answers `201`
  with `Location`; delete answers `204`.
- **Status codes:** `201`; `200`; `204`; `400 rest_missing_callback_param`; `400
  rest_invalid_param`; `401 rest_forbidden`; `403 glotpress_forbidden`; `404
  glotpress_{project,translation_set}_not_found`; `409
  glotpress_duplicate_translation_set`; `500 glotpress_translation_set_storage_failed`.
- **Design note — locale validation:** the `locale` argument is checked against
  `GP_Locales::by_slug()`. Core wraps a custom argument-validation error into
  `400 rest_invalid_param` with the detail under `data.params`, which is the shape the test
  pins; the read filters' `glotpress_invalid_locale` stays the code for value checks the
  controllers build themselves.
- **Design note — duplicates:** `(project_id, slug, locale)` is the table's unique key.
  Create and slug-changing updates pre-check it and answer `409
  glotpress_duplicate_translation_set` instead of letting the insert fail as a 500, and the
  update check excludes the set itself so re-sending its own slug is fine.
- **Design note — no force flag:** the plan gives the delete no `force`, unlike project
  deletion. A set is scoped to one locale of one project; deleting it removes exactly its
  own translations, glossary and permissions — data that cannot belong to anything else.

Test coverage map (`GP_Test_REST_Translation_Sets_Controller`, write tests):

| Test | Case |
| --- | --- |
| `test_post_item_creates_a_set` | happy path, `201`, name and slug defaults |
| `test_post_item_honours_the_sent_name_and_slug` | sent values win |
| `test_post_item_rejects_duplicate_sets` | S10, 409 |
| `test_post_item_requires_authentication` | S1 |
| `test_post_item_forbids_users_without_the_right` | S2, a validator is not a writer |
| `test_post_item_unknown_project_returns_not_found` | S7 |
| `test_post_item_rejects_unknown_locales` | S5, core-shaped params detail |
| `test_patch_item_updates_only_the_sent_keys` | happy path, partial update |
| `test_patch_item_rejects_slug_collisions` | S10, 409 excluding itself |
| `test_patch_item_requires_authentication` | S1 |
| `test_patch_item_forbids_users_without_the_right` | S2 |
| `test_patch_item_unknown_id_returns_not_found` | S7 |
| `test_delete_item_deletes_the_set_and_its_contents` | happy path, translations and glossary gone |
| `test_delete_item_requires_authentication` | S1 |
| `test_delete_item_forbids_users_without_the_right` | S2, write does not include delete |
| `test_delete_item_unknown_id_returns_not_found` | S7 |
| `test_write_options_document_the_arguments` | discoverability, PATCH pins project and locale |

### `POST /glossaries`, `PATCH /glossaries/{id}`, `DELETE /glossaries/{id}` (GLS-03, GLS-04, GLS-05)

- **Purpose and consumer:** creating the container the glossary entries live in — per set,
  or once per locale — and retiring it.
- **Permission:** create for a set needs `approve` on that set, the legacy add form's gate;
  the locale glossary needs `gp_can_create_locale_glossary()`'s validator right for the
  locale, answered as the plan's `403 glotpress_cannot_create_locale_glossary`. Edit needs
  `approve` on the glossary's set; delete needs `delete` on it — the legacy routes' gates.
- **Arguments:** `translation_set_id` **or** (`locale` + `scope=locale`), plus
  `description`. The modes are validated explicitly and cannot be combined, like the
  glossary entries' scope pair. PATCH takes `description` only; the glossary cannot move
  between sets.
- **Response fields:** the item shape of `GET /glossaries/{id}`; create answers `201` with
  `Location`; delete answers `204`.
- **Status codes:** `201`; `200`; `204`; `400 rest_invalid_param`; `401 rest_forbidden`;
  `403 glotpress_forbidden`; `403 glotpress_cannot_create_locale_glossary`; `404
  glotpress_{translation_set,glossary}_not_found`; `409 glotpress_duplicate_glossary`; `500
  glotpress_glossary_storage_failed`.
- **Design note — the locale glossary's set:** the second mode resolves or creates the
  virtual locale set (`project_id = 0`, slug `default`, name from the locale's English
  name), exactly as `glossary_create_post()` does, then attaches the glossary to it. The
  locale is validated against the registry first, so the virtual set is never created for
  a locale that does not exist.
- **Design note — duplicates:** both modes answer `409 glotpress_duplicate_glossary` when
  the target set already has a glossary. The legacy locale flow silently redirected
  instead; the REST version reports, consistently with the per-set form.
- **Design note — the delete gate:** the legacy delete route checks the `delete` action on
  the set, unlike the entries' `approve` — deleting a whole glossary is a management
  action, and the plan's `delete/set` shorthand is exactly that gate.

Test coverage map (`GP_Test_REST_Glossaries_Controller`, write tests):

| Test | Case |
| --- | --- |
| `test_post_item_creates_a_glossary` | happy path, `201`, per set |
| `test_post_item_creates_a_locale_glossary` | happy path, virtual locale set created |
| `test_post_item_rejects_a_duplicate_locale_glossary` | S10, 409 |
| `test_post_item_rejects_both_modes` | S5, mutually exclusive |
| `test_post_item_rejects_a_scope_without_a_locale` | S5 |
| `test_post_item_requires_authentication` | S1 |
| `test_post_item_forbids_users_without_the_right` | S2 |
| `test_post_item_forbids_project_validators_from_locale_glossaries` | S2, the locale's own validator right |
| `test_post_item_unknown_set_returns_not_found` | S7 |
| `test_patch_item_updates_the_description` | happy path, persisted |
| `test_patch_item_requires_authentication` | S1 |
| `test_patch_item_forbids_users_without_the_right` | S2 |
| `test_patch_item_unknown_id_returns_not_found` | S7 |
| `test_delete_item_deletes_the_glossary_and_its_entries` | happy path, entries cascade |
| `test_delete_item_requires_authentication` | S1 |
| `test_delete_item_forbids_users_without_the_right` | S2, approve does not include delete |
| `test_delete_item_unknown_id_returns_not_found` | S7 |
| `test_write_options_document_the_arguments` | discoverability |

### `PATCH /originals/{id}`, `POST /originals/batch` (ORG-03, ORG-04)

- **Purpose and consumer:** steering reviewers' attention — raising the strings that
  matter, hiding the ones that should not be translated.
- **Permission:** the `write` right on the original's project for both endpoints, the
  legacy bulk gate. The item route applies the hidden rule like the reads: a hidden
  original is a `404` to callers without that right, and a writer changing a hidden
  original's priority is the inverse case.
- **Arguments:** `priority`, validated against `GP_Original::$priorities` — the enum is
  built from the model's list so the values and the editor's dropdown cannot drift. The
  batch takes `project_id`, `ids[]` (plain original IDs) and the same `priority`.
- **Response fields:** the item shape for PATCH; the batch returns
  `{ project_id, priority, results[] }` with `ok`, `out_of_scope`, `not_found` and `error`
  per ID.
- **Status codes:** `200`; `400 rest_missing_callback_param`; `400 rest_invalid_param`;
  `401 rest_forbidden`; `403 glotpress_forbidden`; `404
  glotpress_{project,original}_not_found`; `500 glotpress_original_storage_failed`.
- **Design note — priority only:** the original's text and status come from imports, and
  the plan's argument list gives PATCH the priority alone. A caller needing new strings
  re-imports (`POST /projects/{id}/import-originals`), which is also how the strings
  became `obsolete`.
- **Design note — the batch is `_bulk_set_priority()`:** per-ID updates, one failure never
  stopping the rest, and IDs outside the project reported rather than silently dropped,
  like the translation batch.

Test coverage map (`GP_Test_REST_Originals_Controller`, write tests):

| Test | Case |
| --- | --- |
| `test_patch_item_changes_the_priority` | happy path, persisted |
| `test_patch_item_allows_writers_to_change_hidden_originals` | S13 inverse |
| `test_patch_item_requires_authentication` | S1 |
| `test_patch_item_forbids_users_without_the_right` | S2 |
| `test_patch_item_hidden_original_returns_not_found_for_strangers` | S13 |
| `test_patch_item_rejects_an_unknown_priority` | S5 |
| `test_patch_item_rejects_missing_priority` | S4 |
| `test_patch_item_unknown_id_returns_not_found` | S7 |
| `test_batch_sets_the_priority` | happy path, per-ID results |
| `test_batch_reports_out_of_scope_and_unknown_ids` | scoping |
| `test_batch_requires_authentication` | S1 |
| `test_batch_forbids_users_without_the_right` | S2 |
| `test_batch_unknown_project_returns_not_found` | S7 |
| `test_batch_rejects_an_unknown_priority` | S5 |
| `test_batch_requires_ids` | S4 |
| `test_batch_options_document_the_arguments` | discoverability |

### `POST /translation-sets/batch` (TS-07)

- **Purpose and consumer:** standing up a project's locales in one call — the bulk
  counterpart of `POST /translation-sets`.
- **Permission:** the `write` right on the project, the legacy mass-create gate.
- **Arguments:** `project_id` (required), then **either** `locales[]` (a set with slug
  `default` and the locale's English name per entry) **or** `sets[]` (explicit
  `{ locale, slug?, name? }` definitions) — mutually exclusive, like the other batch
  endpoints' pairs — plus `dry_run`.
- **Response fields:** `{ project_id, dry_run, results[] }`, one entry per request item
  with `locale`, `slug`, `name` and its result: `created` (+ the new set object),
  `would_create` (dry run), `exists` (+ `set_id` when one is known), `invalid_locale`,
  `error`.
- **Status codes:** `200`; `400 rest_missing_callback_param`; `400 rest_invalid_param`;
  `401 rest_forbidden`; `403 glotpress_forbidden`; `404 glotpress_project_not_found`.
- **Design note — explicit targets:** the legacy mass-create diffed against a donor
  project (`set_difference_from()`) and could also delete the extra sets. The plan's
  argument list gives this endpoint the target list explicitly, so the donor becomes a
  client-side step (`GET /translation-sets?project_id=…` → post the locales), and
  removing is always the explicit `DELETE /translation-sets/{id}`. Nothing is silently
  removed by a bulk call.
- **Design note — in-request duplicates:** a repeated entry is reported as `exists`
  within the same run — the created run records the new set's ID for the report, the dry
  run records only a marker, so a dry run's repeated entry has no `set_id`.

Test coverage map (`GP_Test_REST_Translation_Sets_Controller`, batch tests):

| Test | Case |
| --- | --- |
| `test_batch_creates_sets_for_locales` | happy path, per-set results, defaults |
| `test_batch_accepts_explicit_sets` | happy path, `sets[]` with slug and name |
| `test_batch_dry_run_previews_without_creating` | dry run, repeated entry without ID |
| `test_batch_reports_existing_and_invalid_entries` | `exists`, `invalid_locale` |
| `test_batch_reports_repeated_entries_as_existing` | in-request duplicate |
| `test_batch_rejects_both_forms` | S5, mutually exclusive |
| `test_batch_requires_locales_or_sets` | S4 |
| `test_batch_requires_authentication` | S1 |
| `test_batch_forbids_users_without_the_right` | S2 |
| `test_batch_unknown_project_returns_not_found` | S7 |
| `test_batch_options_document_the_arguments` | discoverability |

### `GET /permissions`, `POST /permissions`, `DELETE /permissions/{id}` (PRM-01, PRM-02, PRM-03)

- **Purpose and consumer:** rights management — appointing validators, granting project
  writers, and cleaning up what the UI's permissions page did, plus the global rows that
  previously needed the CLI.
- **Permission:** the gates follow the target. A GlotPress administrator
  (`current_user_can( 'admin' )`) manages any permission; a project writer manages the
  permissions that target their project — `project` rows naming it, validator rows whose
  `object_id` starts with the project ID, and `translation-set` rows of its sets — exactly
  what the legacy permissions page could do, just without being on that project's page.
  The global `admin` right and object-less permissions are administrators-only, per the
  plan's note that granting `admin` must require an admin.
- **Arguments:** the list filters by `user_id`, `action`, `object_type`, `object_id` and
  `project_id` — the project filter matches the project's own rows and its validator rows,
  which is what the legacy page showed. The grant takes `user_id`, `action` (enum frozen
  to the actions the codebase checks: `read`, `write`, `approve`, `delete`, `edit`,
  `import-waiting`, `admin`, verified against every `can()` call), and optional
  `object_type`/`object_id` — null objects are the wildcard rows, which is how the global
  `admin` right is stored.
- **Response fields:** `{ id, user_id, action, object_type, object_id }` with `object_*`
  nullable. There is no grantee link: the user endpoints were removed (WordPress owns
  users), so a client resolves `user_id` through `/wp/v2/users/{id}`.
- **Status codes:** `200`; `201`; `204`; `400 rest_missing_callback_param`; `400
  glotpress_invalid_pagination`; `400 rest_invalid_param`; `401 rest_forbidden`; `403
  glotpress_forbidden`; `404 glotpress_{user,project,translation_set,permission}_not_found`;
  `409 glotpress_duplicate_permission`; `500 glotpress_permission_storage_failed`.
- **Design note — one storage shape:** validator permissions are stored as
  `object_type = 'project|locale|set-slug'` and `object_id = 'project|locale|set'`; the
  REST grant takes exactly that composed form rather than a special argument set, so the
  read and write sides of the contract are one shape and the legacy `GP_Validator_Permission`
  helpers keep working on the rows.
- **Design note — duplicates:** the permissions table has no unique key, but a repeated
  identical grant only produces a dead row; the grant pre-checks and answers `409
  glotpress_duplicate_permission`.
- **Design note — no item read:** the plan gives the group a collection read and an item
  delete only; a single permission is identified by its row in the collection.

Test coverage map (`GP_Test_REST_Permissions_Controller`):

| Test | Case |
| --- | --- |
| `test_get_items_returns_every_permission_for_an_admin` | happy path, global list |
| `test_get_items_filters_the_collection` | `action`, `user_id` filters |
| `test_get_items_project_filter_returns_the_projects_rows` | project rows + validator rows, no leaks |
| `test_get_items_project_filter_allows_project_writers` | S2, the legacy page's gate |
| `test_get_items_project_filter_forbids_other_writers` | S2 |
| `test_get_items_requires_admin_without_a_project` | S2, global right |
| `test_get_items_requires_authentication` | S1 |
| `test_get_items_unknown_project_returns_not_found` | S7 |
| `test_post_item_grants_a_project_permission_as_an_admin` | happy path, works through the model |
| `test_post_item_grants_a_validator_permission_as_a_project_writer` | happy path, the legacy page's grant |
| `test_post_item_allows_project_writers_for_their_project_only` | S2, target scoping |
| `test_post_item_grants_admin_only_for_admins` | S2, global grant |
| `test_post_item_rejects_duplicates` | S10, 409 |
| `test_post_item_unknown_user_returns_not_found` | S7 |
| `test_post_item_rejects_missing_arguments` | S4 |
| `test_post_item_rejects_an_unknown_action` | S5, frozen enum |
| `test_delete_item_removes_the_permission` | happy path |
| `test_delete_item_allows_the_target_projects_writer` | S2, the legacy page's revoke |
| `test_delete_item_forbids_other_writers` | S2 |
| `test_delete_item_admin_rows_need_an_admin` | S2, global revoke |
| `test_delete_item_requires_authentication` | S1 |
| `test_delete_item_unknown_id_returns_not_found` | S7 |
| `test_options_documents_the_arguments` | discoverability |

### `POST /translation-sets/{id}/import`, `POST /translation-sets/{id}/import-file`, `GET /translation-sets/{id}/export`, `GET /translation-sets/{id}/export-file`, `POST /projects/{id}/import-originals`, `POST /projects/{id}/import-originals-file` (TS-08, TS-08F, TS-09, TS-09F, PRJ-08, PRJ-08F)

- **Purpose and consumer:** moving strings and translations in and out — seeding a project
  from a source file, syncing translations from a CAT tool, feeding a translation memory.
- **Permission:** the translations import keeps the legacy import form's rights —
  `approve/set` imports as `current`, `import-waiting/set` (or approve) as `waiting`, and
  the `status=current` attempt of a waiting-only importer is a 403, not a silent downgrade.
  The originals import needs `write/project`. Exports are public, like the legacy download.
- **Arguments:** the JSON endpoints take `format` (required, from `GP::$formats` minus the
  export-only `php`) and `content`; the file endpoints take an optional `format` and
  resolve it from the uploaded file's name through `gp_get_import_file_format()` when
  absent, like the legacy form. The export takes `status` (default
  `current_or_untranslated`, the export route's own default), the download a required
  `format` from the full `GP::$formats` list.
- **Response fields:** the translations import reports
  `{ translation_set_id, format, status, imported }`; the originals import reports
  `{ project_id, format, added, updated, fuzzied, obsoleted, errors }` — the legacy
  notice's counts, structured; `export` returns `{ context, singular, plural,
  translations[] }` per entry; `export-file` returns `{ url, format, filename }`.
- **Status codes:** `200`; `400 rest_missing_callback_param`; `400 rest_invalid_param`;
  `400 glotpress_invalid_format`; `401 rest_forbidden`; `403 glotpress_forbidden`; `404
  glotpress_{project,translation_set}_not_found`; `422 glotpress_import_failed`; `500
  glotpress_{project,translation_set}_storage_failed` (temp file could not be written).
- **Design note — parsers reused, never reimplemented:** per the plan's import rules, the
  JSON endpoints write `content` to a temp file and hand it to the format's own reader —
  `read_translations_from_file()` / `read_originals_from_file()` — and the importers are
  `GP_Translation_Set::import()` and `GP_Original::import_for_project()` themselves, so
  fuzzy-matching, obsoleting, error counting and plural handling cannot drift from the
  UI's imports. The file endpoints pass the uploaded file directly.
- **Design note — the download URL:** per the plan's export rules, `export-file` returns
  the legacy route's URL — `/projects/{path}/{locale}/{set}/export-translations` — with the
  `format` query argument, and the filename is composed exactly as the legacy export
  composes it, `gp_export_locale` and `gp_export_translations_filename` filters included,
  so plugins that rename exports keep working.
- **Design note — the JSON export:** `export` maps `GP_Translation::for_export()`'s
  entries, the same selection the download renders, so the JSON rendition and the file
  cannot disagree about what a set contains.

Test coverage map (`GP_Test_REST_Translation_Sets_Controller`, import and export tests;
`GP_Test_REST_Projects_Controller`, originals import tests):

| Test | Case |
| --- | --- |
| `test_import_items_imports_translations` | happy path, waiting, persisted |
| `test_import_items_imports_as_current_for_approvers` | happy path, current gate |
| `test_import_items_allows_waiting_importers_for_waiting_only` | S2, import-waiting right |
| `test_import_items_from_file_uses_the_same_parser` | happy path, multipart |
| `test_import_items_reports_zero_when_nothing_matches` | no matches is not an error |
| `test_import_items_rejects_unparseable_content` | S9, 422 |
| `test_import_items_requires_authentication` | S1 |
| `test_import_items_forbids_users_without_the_right` | S2 |
| `test_import_items_unknown_set_returns_not_found` | S7 |
| `test_import_items_rejects_an_unknown_format` | S5, enum |
| `test_import_items_rejects_an_unknown_status` | S5, enum |
| `test_import_items_from_file_requires_a_file` | S5 |
| `test_export_items_returns_the_entries` | happy path, plural forms |
| `test_export_items_status_filter` | `status`, the export route's default |
| `test_export_items_unknown_set_returns_not_found` | S7 |
| `test_export_file_item_returns_the_download_url` | happy path, filename and URL |
| `test_export_file_item_rejects_an_unknown_format` | S5 |
| `test_export_file_item_unknown_set_returns_not_found` | S7 |
| `test_import_export_options_document_the_arguments` | discoverability |
| `test_import_originals_adds_new_strings` | happy path, report |
| `test_import_originals_updates_and_obsoletes` | update and obsolete transitions |
| `test_import_originals_from_file_uses_the_same_parser` | happy path, multipart |
| `test_import_originals_rejects_unparseable_content` | S9, 422 |
| `test_import_originals_requires_authentication` | S1 |
| `test_import_originals_forbids_users_without_the_right` | S2 |
| `test_import_originals_unknown_project_returns_not_found` | S7 |
| `test_import_originals_rejects_an_unknown_format` | S5, enum |
| `test_import_originals_from_file_requires_a_file` | S5 |
| `test_import_originals_options_document_the_arguments` | discoverability |
