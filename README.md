# Machinga Census – Backend API

PHP + MySQL API for the **Machinga Census** Android app, which records small street traders (Machinga)
in Tanzania offline first. The phone saves records locally and uploads them here when it has internet.

## Endpoints

| Endpoint | Method | Auth | What it does |
|---|---|---|---|
| `health.php` | GET | none | Server + database check |
| `login.php` | POST | phone + password | Returns a login key (token) and the user's role |
| `logout.php` | POST | `X-AUTH-TOKEN` header | Makes that key stop working |
| `officers.php` | GET / POST | supervisor login | List, create, disable officers; set their password |
| `upload.php` | POST multipart | `X-AUTH-TOKEN` header | Save/update one trader + JPEG photo (max 2 MB) |
| `delete.php` | POST | `X-AUTH-TOKEN` header | Delete one trader and its photo (officers: only their own) |
| `summary.php` | GET | supervisor login | Totals per day, area, business type and officer |
| `traders.php` | GET | `X-AUTH-TOKEN` header | List traders as JSON (officers: only their own), or `?uuid=` for one |
| `list.php` | GET | admin login (or localhost) | HTML table of traders with search |
| `docs/` | GET | none | **Swagger UI**: live API testing |

Rules the server enforces:
- Every field is validated again on the server (PDO prepared statements only).
- **No duplicates:** the phone's `uuid` is unique. Sending it again updates that row.
- **Last write wins:** a row is only replaced if the incoming `updated_at` is newer.

## Run locally (XAMPP)

1. Copy this folder to `C:\xampp\htdocs\machinga` (Linux: `/opt/lampp/htdocs/machinga`).
2. Start Apache + MySQL. In phpMyAdmin, **Import** `schema.sql`.
3. Create the first supervisor: `php tools/setup.php` (asks for phone, name, zone and password).
4. Open http://localhost/machinga/health.php, then http://localhost/machinga/docs/.

Defaults for local use only: DB user `root`, empty password.

## Deploy on AWS

See [deploy/AWS.md](deploy/AWS.md) (EC2 + Docker + automatic HTTPS with Caddy).

## Configuration (environment variables)

`DB_HOST`, `DB_PORT`, `DB_NAME`, `DB_USER`, `DB_PASS`, `ADMIN_USER`, `ADMIN_PASS`.
With Docker these come from `deploy/.env` (copy `deploy/.env.example`). Never commit `.env`.

## Tests

```bash
# Use a TEST database: it creates two test officers and some test traders
SUPERVISOR_PASS='...' tests/api_test.sh http://localhost/machinga/ <supervisor phone>
```
