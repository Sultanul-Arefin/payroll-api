# Asset module

Company asset register. Assets have a category, tag, purchase/warranty data, a condition and a
status. An admin assigns an asset to an employee and later takes it back; every assignment is
kept as history. The employee gets a bell notification when an asset is assigned or returned.

## Install

1. Copy this folder to `Modules/Asset`.
2. Add to `modules_statuses.json`: `"Asset": true`
3. `composer dump-autoload`
4. `php artisan migrate --path=Modules/Asset/Database/Migrations`
5. `php artisan optimize:clear`

Config: `Modules/Asset/Config/config.php` (`manager_role_ids`, `warranty_alert_days`).
Default: only `role_id = 1` (Admin) can manage assets.

## Rules the backend enforces
- Everything is scoped by `company_id`.
- Only an `available` asset can be assigned; an asset has at most one open assignment
  (row-locked, so two admins cannot assign the same asset twice).
- An asset that is assigned cannot be deleted, and its status cannot be changed by hand;
  return it first. `status_after` on return: `available | maintenance | retired | lost`.
- Return date cannot be before the assignment date; dates cannot be in the future.
- Asset tag must be unique inside the company (soft-deleted assets do not block reuse).
- A category with assets cannot be deleted.

## API (all under `/api/v1`, `auth:sanctum`)

### Any logged-in user
| Method | URL | Notes |
|---|---|---|
| GET | `/my-assets` | `{ current: [...], history: [...] }` for the logged-in user |

### Admin
| Method | URL | Notes |
|---|---|---|
| GET | `/admin/assets/summary` | `{ total, by_status{...}, warranty_expiring }` |
| GET | `/admin/assets` | `?status= &category_id= &assigned_to=<user id> &warranty=expiring\|expired &search= &rows= &page=` |
| POST | `/admin/assets` | Create (body below) |
| GET | `/admin/assets/{id}` | Asset + `history` (all assignments) |
| PUT | `/admin/assets/{id}` | Update (same body as create) |
| DELETE | `/admin/assets/{id}` | Soft delete (422 if assigned) |
| POST | `/admin/assets/{id}/assign` | `user_id, assigned_at, condition_on_assign?, assign_note?` |
| POST | `/admin/assets/{id}/return` | `returned_at, condition_on_return, status_after, return_note?` |
| GET | `/admin/assets/employee/{userId}` | What one employee holds now + history (for off-boarding) |
| GET | `/admin/asset-categories` | `[{id, name, assets_count}]` |
| POST | `/admin/asset-categories` | `{ name }` |
| PUT | `/admin/asset-categories/{id}` | `{ name }` |
| DELETE | `/admin/asset-categories/{id}` | 422 if it still has assets |

### Create / update body
```json
{
  "name": "Dell Latitude 5420",
  "asset_tag": "LAP-0001",
  "category_id": 1,
  "serial_number": "SN123456",
  "brand": "Dell",
  "model": "Latitude 5420",
  "purchase_date": "2026-01-15",
  "purchase_cost": 85000,
  "warranty_expires_at": "2029-01-15",
  "condition": "new",
  "status": "available",
  "notes": ""
}
```
Required: `name`, `asset_tag`, `condition` (`new|good|fair|poor|damaged`).
`status` is optional (`available|maintenance|retired|lost`). Dates are `Y-m-d`.
