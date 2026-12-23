# Expense module

Employees submit expense claims with receipts. A reviewer approves (fully or for a lower amount) or
rejects with a reason, and later someone records the reimbursement. Everything is kept per company.

## Kept apart from salary
This is its own module with its own tables. A reimbursement is **not** a salary payment: it is never
added to a payslip, a payslip item or payroll totals, and no payslip code is touched. Money is paid
through the company's normal payment channel (cash, bank transfer, mobile banking, cheque...) and this
module only records that it was paid: date, method, reference number and who recorded it.

## Install
1. Copy to `Modules/Expense`
2. `modules_statuses.json`: `"Expense": true`
3. `composer dump-autoload`
4. `php artisan migrate --path=Modules/Expense/Database/Migrations`
5. `php artisan storage:link` (receipts are on the `public` disk) and `php artisan optimize:clear`

Excel export needs PHP's `zip` extension (PhpWord already requires it). PDF export uses the
`barryvdh/laravel-dompdf` package that is already in the project.

## Who can do what: `Config/config.php` -> `permissions`
| Permission | Allows | Default |
|---|---|---|
| `view` | open the admin page, see every claim, the audit log | role 1 |
| `approve` | approve / reject (these roles also get the "new claim" bell notification) | role 1 |
| `pay` | mark an approved claim as reimbursed | role 1 |
| `manage` | categories and their limits | role 1 |
| `export` | Excel / PDF report | role 1 |

Give a role more power by adding its `role_id` to the list, e.g. a finance role that only pays:
`'view' => [1, 5], 'pay' => [1, 5]`. A role that approves, pays, manages or exports must also be in
`view`. The screens ask `GET /expense-permissions` and hide the buttons a role cannot use.
(The sidebar menu in the frontend still decides who sees the menu item.)

## Life of a claim
```
pending  -> approved -> reimbursed (paid: final)
   |-> rejected (reason required)  -> employee edits it and sends it again as a NEW claim
   |-> cancelled (by the employee)
```
- **Edit / cancel only while `pending`.** Once approved, rejected or paid, the employee cannot edit or
  cancel it. A paid claim is final.
- **Rejected claim:** it stays as it is (history is never rewritten). The employee uses "Edit & resubmit":
  `POST /my-expenses` with `resubmit_from_id`. A **new** claim is created, its receipts are copied, and it
  points back to the rejected one. A rejected claim can be resubmitted **once**; if the new claim is rejected
  too, that one can be resubmitted in turn.
- Approve may lower the amount (never raise it). Reject needs a reason.
- Nobody can approve or reject their own claim.
- Mark reimbursed works only on an approved claim: payment date, method, reference.

## Duplicate protection
- **Same receipt:** every receipt file gets a SHA-256 fingerprint. A file that is already on another
  pending / approved / paid claim of the company is refused. (Receipts uploaded before this version have no
  fingerprint, so only new uploads are checked.)
- **Same expense:** same employee, same day, same amount, same category as an active claim: refused with a
  message the employee can confirm (`confirm_duplicate=1`), because two identical lunches in a day do happen.

## Category limits
A category can have `max_per_claim` (largest single claim) and `monthly_limit` (most one employee may
claim in that category per calendar month of the *expense date*; pending, approved and paid claims count).
A claim above a limit is refused when it is submitted or edited. Empty = no limit.

## Audit log
`expense_audit_logs` is an append-only record: who, what, when, from/to status, what changed (old and new
amount, title, date, category, receipts added/removed), the note, and the IP address. It records submitted,
resubmitted, edited, cancelled, approved (with the approved amount), rejected (with the reason) and paid
(with method and reference). The employee sees the same events as **Approval history** (without the raw
changes and IP); reviewers see the full **Audit trail**, plus a company-wide **Audit log**.

## Reports
`GET /admin/expenses/export?format=xlsx|pdf` + the same filters as the list. At most 5,000 rows
(`export_max_rows`). The PDF uses the DejaVu font, so Bengali names may not print in the PDF (Excel is fine).

## API (all under `/api/v1`, `auth:sanctum`)

### Any logged-in user
| Method | URL | Notes |
|---|---|---|
| GET | `/expense-permissions` | `{ view, approve, pay, manage, export }` for this user |
| GET | `/expense-categories` | `[{id, name, max_per_claim, monthly_limit, claims_count}]` |
| GET | `/my-expenses` | `?status= &year= &rows= &page=`. Each claim has `can_edit`, `can_cancel`, `can_resubmit`, `resubmitted_as_id` |
| GET | `/my-expenses/summary` | `{ pending, awaiting_payment, reimbursed, rejected }` |
| POST | `/my-expenses` | multipart: `title, category_id?, expense_date, amount, description?, receipts[]`; to resubmit: `resubmit_from_id` and `remove_receipts` (JSON array of the old claim's receipt `path`) |
| GET | `/my-expenses/{id}` | with `history` (approval history) |
| POST | `/my-expenses/{id}` | edit (pending only); `remove_receipts` = JSON array of receipt `path` |
| POST | `/my-expenses/{id}/cancel` | pending only |

Duplicate / limit refusals come back as `422`. The "same expense" one has `errors.possible_duplicate`:
show the message, and if the employee confirms, send the request again with `confirm_duplicate=1`.

### Admin (`view` unless noted)
| Method | URL | Notes |
|---|---|---|
| GET | `/admin/expenses` | `?status= &category_id= &user_id= &from= &to= &search= &rows= &page=` |
| GET | `/admin/expenses/summary` | `{ pending, awaiting_payment, reimbursed, rejected, reimbursed_this_month }` |
| GET | `/admin/expenses/{id}` | full details with the audit trail (`history[].changes`, `ip_address`) |
| GET | `/admin/expenses/audit-log` | `?action= &actor_id= &claim_id= &from= &to= &rows= &page=` |
| GET | `/admin/expenses/export` | `export`: `?format=xlsx\|pdf` + the list filters |
| POST | `/admin/expenses/{id}/approve` | `approve`: `{ approved_amount?, note? }` |
| POST | `/admin/expenses/{id}/reject` | `approve`: `{ note }` (required) |
| POST | `/admin/expenses/{id}/reimburse` | `pay`: `{ reimbursed_at, payment_method (cash\|bank_transfer\|mobile_banking\|cheque\|other), payment_reference? }` |
| POST / PUT / DELETE | `/admin/expense-categories[/{id}]` | `manage`: `{ name, max_per_claim?, monthly_limit? }`; delete is refused if claims use it |

Dates are `Y-m-d`; the expense date cannot be in the future. Amount: 0.01 to 99,999,999.99.
Receipts: pdf, jpg, png; up to 5 files of 5 MB.
