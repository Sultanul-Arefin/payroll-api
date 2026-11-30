# Notice module (Digital Notice Board)

Company announcements with targeting (all / department / designation / specific users),
draft → scheduled → published lifecycle, expiry, pinning, attachments, bell notifications
and per-user read tracking.

## Install

1. Copy this folder to `Modules/Notice`.
2. Add to `modules_statuses.json`:  `"Notice": true`
3. `composer dump-autoload`
4. `php artisan migrate`
5. `php artisan storage:link`   (attachments are on the `public` disk)
6. Production:
   - Queue worker running and `QUEUE_CONNECTION` set to `database` or `redis`
     (with the default `sync`, the Publish request waits until every notification is written).
   - Cron: `* * * * * php artisan schedule:run` (publishes scheduled notices).

Config: `Modules/Notice/Config/config.php` (`manager_role_ids`, attachment limits).
Default: only `role_id = 1` (Admin) can manage notices.

## API (all under `/api/v1`, `auth:sanctum`)

### Employee
| Method | URL | Notes |
|---|---|---|
| GET | `/notices` | `?search= &priority= &unread=1 &rows=15 &page=`. Pinned first, then newest. Each item has `is_read`. |
| GET | `/notices/unread-count` | `{ "data": { "unread": 3 } }` for the badge |
| GET | `/notices/{id}` | 404 if not visible to this user |
| POST | `/notices/{id}/read` | Idempotent. Also clears the matching bell notification |

### Admin (`/admin/...`)
| Method | URL | Notes |
|---|---|---|
| GET | `/admin/notices` | `?status=draft\|scheduled\|published &search= &rows=` |
| POST | `/admin/notices` | Create (see body below) |
| GET | `/admin/notices/{id}` | Notice + `recipients_count` (published only) |
| POST | `/admin/notices/{id}` | Update (POST because of file upload) |
| POST | `/admin/notices/{id}/publish` | Publish a draft/scheduled notice now |
| GET | `/admin/notices/{id}/readers` | `?status=read\|unread &search= &rows=`. Returns `summary {total, read, unread}` + paged list |
| DELETE | `/admin/notices/{id}` | Soft delete |

### Create / update body (JSON or multipart)
```json
{
  "title": "Eid holiday",
  "body": "Office will remain closed from ...",
  "priority": "important",
  "is_pinned": true,
  "action": "publish",
  "publish_at": "2026-12-01 09:00:00",
  "expires_at": "2026-12-10 23:59:59",
  "targets": [
    { "type": "all" }
  ]
}
```
- `action`: `draft` | `publish` | `schedule` (create only; `publish_at` required for `schedule`).
- `targets[]`: `{type: all|department|designation|user, id}`. `id` not needed for `all`.
  Ids must belong to the admin's company.
- `priority`: `normal` | `important` | `urgent`.
- Dates are `Y-m-d H:i:s`.
- Files: `attachments[]` (pdf, jpg, png, doc(x), xls(x); 5 files, 5 MB each). On update,
  `remove_attachments[]` takes stored `path` values.
- With multipart, `targets` may be sent as a JSON string.

## Notes
- Body is stored as plain text (tags stripped). Render it as text on the frontend (no `v-html` /
  `dangerouslySetInnerHTML`). If you need rich text, add an HTML purifier first and set `allow_html`.
- Editing a published notice does not re-notify anyone; changing its targets changes who can see it.
- The creator is not notified about their own notice.
- Every query is scoped by `company_id`.
