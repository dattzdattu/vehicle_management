# Vehicle Agency API (core PHP, procedural, JWT) - Login and Masters

## Setup (XAMPP)
1. Copy this `api` folder to `htdocs/vehicleAgency/api`.
2. Import `database/01_auth.sql` to `06_pricing.sql` in order.
3. In `config/config.php` set DB user/password and replace JWT_SECRET (`php -r "echo bin2hex(random_bytes(32));"`).
4. Create the first login: `php tools/create_admin.php "Owner" 9876543210 owner@example.com "StrongPassword"`
5. Apache needs mod_rewrite and AllowOverride All. PHP needs mysqli, mbstring, fileinfo.

Base URL: http://localhost/vehicleAgency/api

## Token
POST /auth/login {"login":"mobile or email","password":"...","device_name":"Pixel 8"}
Send `Authorization: Bearer <token>` on every other call. Token lasts 1 day.
POST /auth/refresh {"refresh_token":"..."} gives a new pair (old refresh token stops working).

## Endpoints
| Module | Endpoints |
|---|---|
| auth | POST /auth/login, refresh, logout, change-password, forgot-password, reset-password; GET /auth/me |
| users | GET, POST /users; GET, PUT, DELETE /users/{id} |
| roles | GET /roles; GET, PUT /roles/{id} |
| settings | GET, PUT /settings |
| lookups | CRUD /lookups/{trip-types, expense-categories, payment-modes, cancellation-reasons} |
| customers | CRUD /customers, /customers/{id}/contacts, /customers/{id}/addresses |
| vehicle_categories | CRUD /vehicle-categories |
| vehicles | CRUD /vehicles; GET, POST /vehicles/{id}/documents; GET, DELETE .../{docId}; GET .../{docId}/file |
| drivers | CRUD /drivers; documents as for vehicles; GET /driver/profile (driver app) |
| pricing-rules | CRUD /pricing-rules |
| driver_payment_rules | CRUD /driver-payment-rules |

Lists accept `page`, `per_page` and `search`.
Document upload is multipart/form-data: document_type, document_number, issue_date, expiry_date, file (JPG/PNG/PDF, 5 MB).
Errors: 401 token, 403 permission, 404 missing, 409 conflict, 422 validation, 429 too many logins.

## Notes
- Forgot password emails a code using PHP mail(); configure mail on the server.
- Deletes are soft deletes. A deleted unique value (mobile, registration number) stays reserved.
- Keep `uploads/` and `config/config.php` private. On Nginx, block them in the server config (.htaccess is Apache only).

## Code layout
Every master file has the same functions: `_handle`, `_validate`, `_format`, `_find`, `_list`, `_get`, `_create`, `_update`, `_delete`.
Shared files hold only login, database, field checks and responses (`includes/`).
