# Machinga Census – Backend API

PHP + MySQL API for the **Machinga Census** Android app, which records small street traders (Machinga)
in Tanzania offline first. The phone saves records locally and uploads them here when it has internet.

## Endpoints

| Endpoint | Method | Auth | What it does |
|---|---|---|---|
| `health.php` | GET | none | Server + database check |
| `upload.php` | POST multipart | `X-API-KEY` header | Save/update one trader + JPEG photo (max 2 MB) |
| `traders.php` | GET | `X-API-KEY` header | List traders as JSON, or `?uuid=` for one |
| `list.php` | GET | admin login (or localhost) | HTML table of traders with search |
| `docs/` | GET | none | **Swagger UI**: live API testing |

Rules the server enforces:
- Every field is validated again on the server (PDO prepared statements only).
- **No duplicates:** the phone's `uuid` is unique. Sending it again updates that row.
- **Last write wins:** a row is only replaced if the incoming `updated_at` is newer.

## Run locally (XAMPP)

1. Copy this folder to `C:\xampp\htdocs\machinga` (Linux: `/opt/lampp/htdocs/machinga`).
2. Start Apache + MySQL. In phpMyAdmin, **Import** `schema.sql`.
3. Open http://localhost/machinga/health.php, then http://localhost/machinga/docs/.

Defaults for local use only: DB user `root`, empty password, API key `change-me-123`.

## Deploy on AWS

See [deploy/AWS.md](deploy/AWS.md) (EC2 + Docker + automatic HTTPS with Caddy).

## Configuration (environment variables)

`DB_HOST`, `DB_PORT`, `DB_NAME`, `DB_USER`, `DB_PASS`, `API_KEY`, `ADMIN_USER`, `ADMIN_PASS`.
With Docker these come from `deploy/.env` (copy `deploy/.env.example`). Never commit `.env`.

## Tests

```bash
tests/api_test.sh http://localhost/machinga/ change-me-123
tests/api_test.sh https://<your-domain>/machinga/ <API_KEY>
```
