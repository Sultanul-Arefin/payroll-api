# Pension module

Read-only. Adds up the pension lines of the payslips that already exist; no new tables.

## Where the numbers come from
`payslip_details_for_deductions` (one row per social / other deduction of a payslip):
- `employee_amount` = employee contribution
- `government_or_company_amount` = company contribution
- `employee_amount_rate`, `government_or_company_amount_rate` = rate text shown on the payslip
A line counts as pension when its salary item name contains a word from `name_keywords`
(default `pension`, case-insensitive). Add exact salary item ids in `salary_item_ids` if needed.
"Base" = the payslip's `gross_pay_before_tax`. Months are grouped by the payslip's `first_date`.
Several payslips or several pension items in one month are added together.

## Install
1. Copy to `Modules/Pension`
2. `modules_statuses.json`: `"Pension": true`
3. `composer dump-autoload` and `php artisan optimize:clear` (no migration)

## API (`/api/v1`, `auth:sanctum`)
| Method | URL | Who | Notes |
|---|---|---|---|
| GET | `/my-pension` | any logged-in user | `?year=`. `{ years, months[], totals }` for me only |
| GET | `/admin/pension/summary` | admin | `?year= &search= &rows= &page=`. `{ totals, years, employees (paginated) }` |
| GET | `/admin/pension/employee/{userId}` | admin | `?year=`. `{ employee, years, months[], totals }` |

`months[]` item: `{ month, label, base, employee_amount, company_amount, total, payslips, items[] }`,
newest first. Everything is limited to the logged-in user's company.
