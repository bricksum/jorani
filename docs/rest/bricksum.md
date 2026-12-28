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

## Carry-over (이월) and next-year leave early (차년도 선사용), signed electronically

Handbook 근무·휴가 ⑥–⑧ (Notion "휴가 기준 및 신청 방법"). Web page `/balance` (controllers/Balance.php,
views/balance), rules in models/Bxbalance_model.php, table `bx_balance_requests` (docker/bricksum/init.php).
One approver for both kinds: `BX_BALANCE_APPROVER_EMAIL`.

- The employee signs on a canvas when making the request (status `pending`); a request made through the API
  (the Slack bot) is `unsigned` until they sign it on its detail page. The approver signs to approve; reject
  needs no signature. Signatures are PNG data URLs (≤300 KB, re-encoded) with time (KST) and address; the
  document text is frozen when the request is made. `/balance/view/{id}` shows both.
- Approval writes entitled days on the person's default (annual) leave type: carry-over +days in the next
  contract period; advance +days now and −days in the next period. Advance is capped at 7 days outstanding
  (approved and not yet deducted, plus unsigned and pending).

| Method and path | Fields | Result |
|---|---|---|
| `POST /api/bx/balance-requests` | `employee`, `kind` (`carryover`/`advance`), `days` (0.5 steps), `startdate`, `enddate`, `reason` | `201 {"id", "status": "unsigned", "credit"}`; 422 `invalid_input`, `exceeds_balance`, `advance_limit`, `no_contract` |
| `GET /api/bx/balance-requests/feed` | | `{"approver", "to_approver": [signed, not yet announced], "to_employee": [decided, not yet announced]}` |
| `POST /api/bx/balance-requests/{id}/decide` | `approver`, `decision` | only `reject` works here (approve needs a drawn signature: 422 `signature_required`); 403 `not_approver`, 409 `not_pending` |
| `POST /api/bx/balance-requests/{id}/notified` | `which` (`request`/`decision`) | marks the announcement done |

Checked 2026-12-28 on a local container: API limits and errors; in a browser, an employee signs and requests,
the approver signs and approves (both signatures on the detail page, +1 / −1 entitled days written), and an
unsigned request is signed later from its detail page.

## Page guides

The question-mark icon on each page opens a short Korean guide in place (libraries/Help.php), instead of
linking to jorani.org's English pages; all 32 page keys have a text.

## Alerts for the Slack bot

`GET /api/bx/alerts` lists diagnostic problems not yet announced and the recipient (`BX_ALERT_EMAIL`, or the
balance approver when empty). One kind today: `overlapping`, the diagnostic page's leave spanning two yearly
periods (`admin/diagnostic#overlapping`). `POST /api/bx/alerts/notified` (`kind`, `ref` = leave id) records the
announcement in `bx_notified`, so a restart of the bot does not repeat it.

## Revision after the legal review (2026-12-28)

- **Seals.** At the employee's signature the model stores `employee_hash` = SHA-256 over the request, document,
  signature, time and address; at approval `approver_hash` chains on it with the decision and the approver's
  signature. `/balance/view/{id}` recomputes both and shows ✓ or ✗; the Slack decision DM carries the seals
  so the employee keeps a copy. The page prints (or saves as PDF) without the menu.
- **Deduction consent separated.** The advance application states it is not a wage-deduction consent. The
  approver drafts a **settlement consent** (`kind = settlement`) at resignation with the days, daily ordinary
  wage, amount and the pay it comes out of; the employee signs (`agreed`) or declines (`declined`, full pay
  then repayment within 14 days). Never out of severance pay. The feed's `to_sign` lists new ones for the bot.
- **Carry-over.** The form needs a tick that pay-out was the alternative and carry-over is the employee's
  choice; the agreement states it and the original and new deadlines.
