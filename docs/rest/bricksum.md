# bricksum: the Slack bot's endpoints (`/api/bx/*`)

`legacy/application/controllers/Bxapi.php`. OAuth2 client credentials, like the rest of `/api`. Each call
names the person the bot acts for; the endpoint applies the web pages' rules for that person. The bot must
use only these for writes: upstream's `/api/createleave`, `/api/acceptleave` and `/api/rejectleave` accept
anything from any client.

| Method and path | Form fields | Success |
|---|---|---|
| `POST /api/bx/leaves` | `employee`, `type`, `startdate`, `enddate` (YYYY-MM-DD), `startdatetype`, `enddatetype` (`Morning`/`Afternoon`), `cause` | `201 {"id", "status": 2, "duration", "credit_after"}` |
| `POST /api/bx/leaves/{id}/cancel` | `employee` (must own the leave) | `200 {"id", "status"}`: 2 → 6 (canceled), 3 → 5 (cancellation for the manager) |
| `POST /api/bx/leaves/{id}/decide` | `approver`, `decision` (`accept`/`reject`), `comment` | `200 {"id", "status"}`: 3 or 4 |
| `GET /api/bx/users/{id}/types` | | `200 [{"id", "name", "credit", "default"}]`, the types of the person's contract |

The length is computed from the contract's days off; a caller's duration is never read. A request is always
created as "requested" (2).

Errors: `{"error": code, "message": text}` plus details.

| HTTP | `error` | When |
|---|---|---|
| 401 | `invalid_token` (OAuth2 library) | no or bad token |
| 404 | `unknown_employee`, `unknown_leave` | no active user, no leave with that id |
| 422 | `invalid_input` | a date that is not YYYY-MM-DD, a day part, a decision |
| 422 | `end_before_start` | end before start (also same day afternoon → morning) |
| 422 | `unknown_type` | type not in the person's contract |
| 422 | `outside_contract_period` | the leave leaves the yearly contract period |
| 422 | `no_working_day` | the period is only days off |
| 422 | `no_credit` | longer than the balance (`credit`, `duration` given), when `disallow_requests_without_credit` is on |
| 409 | `overlap` | another leave covers part of the period |
| 409 | `not_cancellable`, `not_pending` | the status does not allow it (`status` given for decide) |
| 403 | `not_owner` | cancel of someone else's leave |
| 403 | `not_approver` | decide by anyone but the employee's manager or that manager's delegate, or by the employee |

Decide does not have the web's HR shortcut: from Slack only the line of approval decides. Status changes
are recorded with the acting person as author (history, a rejection's comment).

Checked 2026-12-28 against a local container (MySQL 8.4, days off and a 2-day balance seeded): 26 cases,
one per row above plus the successful paths; a decide response's session cookie does not sign anyone in.

## OAuth client secrets are stored hashed

`core/MY_Controller.php`: `oauth_clients.client_secret` holds `bcrypt(sha256(secret))`, written by the admin
page's create action and checked by the API's token endpoint. A secret saved in clear before this change is
accepted once and replaced by its hash on that use. The admin page shows `••••••` instead of the value, so
note a secret when you create it: it cannot be read back. Checked 2026-12-28 on a local container: an old
clear secret works and turns into a hash, a hashed one works, a wrong secret and the hash itself are refused.
