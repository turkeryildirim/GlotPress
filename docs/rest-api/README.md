# GlotPress REST API

The GlotPress REST API exposes projects, translation sets, translations, originals,
glossaries, locales, users and permissions over HTTP as JSON.

- **Base URL:** `<site-url>/wp-json/glotpress/v1`
- **Namespace:** `glotpress/v1`
- **Content type:** `application/json`

> **Status:** in development. This document grows with the implementation; endpoints are
> listed in the index only once they are implemented and tested.

## Authentication

The REST API uses WordPress authentication. GlotPress does not add an authentication layer
of its own — WordPress authenticates the request, GlotPress then authorises it.

Supported by WordPress out of the box:

| Method | Use case |
| --- | --- |
| Cookie + `X-WP-Nonce` | Requests from a browser session already logged in to WordPress |
| Application Passwords (HTTP Basic) | Scripts, CLI tools and external services |
| Any WordPress authentication plugin | Whatever that plugin supports |

Anonymous requests are allowed on endpoints that GlotPress treats as public. Every write
endpoint requires a logged-in user with the matching GlotPress permission.

### 401 vs 403

The two are deliberately different:

| Status | Code | Meaning |
| --- | --- | --- |
| `401` | `rest_forbidden` | You are not authenticated. Log in and retry. |
| `403` | `glotpress_forbidden` | You are authenticated but lack the GlotPress permission for this object. |

A `403` never reveals whether the object exists, so it cannot be used to enumerate IDs.

## Permissions

GlotPress permissions are stored in its own table, not in WordPress roles. A permission row
combines a user, an action, an object type and an object ID.

Actions: `read`, `write`, `approve`, `delete`, `import-waiting`, `admin`.

Object types: `project`, `translation-set`, `translation`, `glossary`.

A row with `action = admin` grants every action on every object. A row with `object_id = null`
grants the action on every object of that type.

Each endpoint below states the permission it requires.

## Pagination

Every collection endpoint accepts:

| Argument | Type | Default | Description |
| --- | --- | --- | --- |
| `page` | integer | `1` | Page number, 1-based |
| `per_page` | integer | `10` | Items per page, maximum `100` |
| `offset` | integer | — | Number of items to skip |

`page` and `offset` cannot be combined; sending both returns
`400 glotpress_invalid_pagination`.

Responses carry three headers:

| Header | Content |
| --- | --- |
| `X-WP-Total` | Total number of matching items |
| `X-WP-TotalPages` | Total number of pages at the current `per_page` |
| `Link` | RFC 5988 links to `first`, `prev`, `next`, `last` where they exist |

## Response shape

Success responses contain the resource or the array of resources directly. There is no
envelope and no `data` wrapper:

```json
[
  { "id": 1, "name": "Plugins", "slug": "plugins" },
  { "id": 2, "name": "Themes", "slug": "themes" }
]
```

Item responses include `_links` with a `self` link, and collections include `collection`.

## Errors

Errors use the WordPress error shape:

```json
{
  "code": "glotpress_project_not_found",
  "message": "Invalid project ID.",
  "data": { "status": 404 }
}
```

Error codes are stable. The full registry is in [dev-notes.md](dev-notes.md).

## Endpoint index

Endpoints are documented here as they are implemented. Each entry lists arguments, an
example request, an example response, the status codes it can return, and the permission it
requires.

### `GET /formats`

Lists the file formats GlotPress can export and import.

**Permission:** none. The endpoint is public.

**Arguments**

| Argument | Type | Default | Description |
| --- | --- | --- | --- |
| `page` | integer | `1` | Page number |
| `per_page` | integer | `10` | Items per page, maximum `100` |
| `offset` | integer | — | Items to skip |

**Example**

```bash
curl https://example.com/wp-json/glotpress/v1/formats
```

```json
[
  {
    "key": "po",
    "name": "Portable Object Message Catalog (.po/.pot)",
    "extension": "po",
    "alt_extensions": []
  },
  {
    "key": "mo",
    "name": "Machine Object Message Catalog (.mo)",
    "extension": "mo",
    "alt_extensions": []
  }
]
```

**Fields**

| Field | Type | Description |
| --- | --- | --- |
| `key` | string | Identifier used as the `format` argument of the export endpoints |
| `name` | string | Human readable name |
| `extension` | string | File extension produced when exporting |
| `alt_extensions` | string[] | Additional extensions recognised on import |

**Status codes**

| Status | Code | When |
| --- | --- | --- |
| `200` | — | Success |
| `400` | `glotpress_invalid_pagination` | `page` and `offset` sent together |
| `400` | `rest_invalid_param` | An argument has the wrong type or is out of range |

**Differences from the legacy `/api/` surface:** none — this endpoint is new. The legacy
surface exposed formats only through the export route's `format` argument.

