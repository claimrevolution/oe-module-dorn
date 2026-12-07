# 2.0.1
- **Order status follows the order.** A successful send moves the order from
  Pending to **Routed**, and once every test on it has a final or corrected
  result filed (by Retrieve or automatic import), the order is **Complete**.
  Nothing moves an order backwards, and a Complete or Canceled order is never
  changed. Orders sent before 2.0.1 keep their status until their next result.
- **Send Test** on the Notifications card now says when it ran ("Test sent at
  20:07:20 UTC: …"), so a second click visibly does something. It used to show
  the same message as Turn On.
- **Result files stay in the results directory.** The order number from the Labs API
  names the saved HL7 file (`result_<order number>.hl7`). It is now cut to its last
  path component, with anything but letters, digits, `.`, `_` and `-` replaced by `_`,
  so a crafted order number cannot write outside the lab's results directory. This
  is the hardening OpenEMR added to the bundled module in openemr/openemr#15177.
- **Each test's diagnoses go under its own test.** In an order with several
  tests, every test's OBR used to carry the diagnoses of all of them, so the lab
  couldn't tell which diagnosis went with which test. The fix from
  openemr/openemr#14267.
- **notify.php touches nothing unless notifications are on.** It needs no
  OpenEMR login, and it used to create or update the module's tables before
  checking the token, even with the module disabled. It now answers 404, after
  reading only two settings, unless the module is enabled and a webhook secret is
  stored.
- **The DORN test backfill can no longer be skipped.** Routes that predate
  `mod_dorn_routes.dorn_environment` are marked DORN test the first time the module
  updates its tables. If that update failed, or the request ended right after the column
  was added, the next request found the column and never marked them, so those routes
  skipped the environment checks on orders. The backfill now runs until the schema
  version is recorded, and the version is recorded only after it succeeds.

# 2.0.0
**Breaking: sign-in moves from Azure AD B2C to ZITADEL.** The DORN API no longer
accepts B2C tokens, so after upgrading each site must upload a ZITADEL key before
the module can reach DORN.

Upgrade steps:
1. Run **Setup > Run Upgrade** for the module (creates `mod_dorn_auth`; the Setup
   tab also creates it on first save).
2. Check **ClaimRev Environment** in Globals (P, S or D).
3. On the new **Setup** tab, upload the ZITADEL service-user key file from ClaimRev
   and press **Save Key and Test Connection**.

Changes:
- **DORN test and production.** The module asks the API which DORN environment
  ClaimRev put the account on (`GET api/Customer/v1/DornEnvironment`, new in
  the API) and shows it on the Connectivity and Setup tabs, with a **TEST**
  banner on every DORN screen while it is DORN test (UAT). It records the
  environment each route was created in (`mod_dorn_routes.dorn_environment`)
  and the environment of the whole setup (`mod_dorn_settings`). When the key's
  account is on the other environment, route creation, compendium install and
  ordering are blocked until **Retire DORN test setup** (Setup tab) retires the
  old routes, deactivates and renames their procedure providers and makes their
  compendium tests inactive. An API without the endpoint (404) or a key not
  linked yet (403) leaves the environment unknown: no banner, nothing blocked.
  Existing routes are marked DORN test. The new columns and table are added on
  the first page load if the module's SQL isn't re-run.
- **Configure Primary rebuilt** as one page, with the primaries on the left and
  the selected one on the right. It needs the Labs API from 2026-12 (route
  counts, `PrimaryRoutes`, route update and primary delete).
  - **The list:** every primary on the account is listed on open, with its NPI,
    route count, and how many routes differ on DORN once known.
  - **Adding:** **+ Add from OpenEMR** fills the form from a facility (billing
    NPI) or a provider with an NPI. **Add blank** starts an empty form. An NPI
    that already has a primary opens that primary instead.
  - **Checks:** the NPI check digit (on add only), the name (no apostrophes or
    commas), phone (10 digits, with a leading + or 1 dropped), email (no
    underscores or +), state (2 letters, upper-cased as you type) and ZIP (5 or
    5+4) are checked in the browser and before saving, and each failed field is
    marked. The NPI can't be changed once saved.
  - **Routes:** the selected primary's lab routes are compared with DORN's copy
    of the route (name, phone, email, address). **Also update the N lab routes
    on DORN** (ticked when any route differs) pushes the saved details to them
    on save and lists each route as updated, skipped or refused with DORN's
    reason.
  - **Delete** is offered only while no lab route uses the primary.
  - **Removed:** the popup editor (`primary_config_edit.php`) and the NPI search.
- **Notifications (webhook).** The Labs API can tell OpenEMR as soon as a result,
  an order update or a new compendium is ready. It needs the Labs API from 2026-12
  (`api/Customer/v1/Webhook`, `ReadyItems`).
  - **Turning it on:** an admin turns it on from the new **Notifications** card on
    the Setup tab. The address is suggested from the site's address and must be
    https and reachable from the internet. The Labs API returns a secret once; it
    is stored encrypted like the ZITADEL key, then a test ping must reach
    `public/notify.php`. **Send Test** and **Turn Off** are on the same card.
  - **notify.php** needs no OpenEMR login. It accepts only a POST with a valid
    HS256 token for this site's address, never one seen in the last 10 minutes.
  - **Results:** they are imported into the chart automatically (the default) or
    only announced with a message ("Only notify me", on the same card). Order
    updates set the order to Routed, and a lab's rejection raises a message.
    Compendiums are never installed automatically.
  - **What is waiting** is shown on the Results tab (a "Results ready" list with
    the import state), on Lab Setup ("New compendium available" with its Install
    button) and on Home (counts).
  - **A background service** (`DORN_Results`, every 5 minutes) finishes
    notifications and, with automatic import on, imports ready results even
    without notifications, as long as OpenEMR background services run. Enabling
    the module turns it on, and disabling the module turns it off.
  - **Reject Results** now asks for a reason, which is sent to the lab. Rejections
    and parse errors are labelled (`rejected:`, `parse:`), so DORN gets coded
    messages.
  - The compendium install date is sent in UTC.
  - New tables: `mod_dorn_inbox` and `mod_dorn_webhook_jti`. They are added on the
    first page load if the module's SQL isn't re-run.
- **Order-entry questions (AOE) work with DORN.** Orders with answers used to be
  refused ("Missing required field OBX-3"). Each answer now names its question in
  OBX-3 with DORN's own question code, the question text and `L`.
  - **Reinstall each lab's compendium** after upgrading. That stores the questions
    under DORN's codes (the old rows are switched off). Answers saved on an order
    before the reinstall don't carry over: answer those orders again.
  - **Yes/No** questions are shown as Yes/No buttons instead of a text box, and a
    **Formatted Input** question is a text box with its format (e.g. `###.##`) as
    the hint, instead of offering the format as an answer. A question type the
    module doesn't know is still asked as free text and is logged.
  - **Known OpenEMR issue:** OpenEMR's order form doesn't save answers to
    multi-select (checkbox) questions, on every OpenEMR version. The one-line fix
    in `interface/orders/qoe.inc.php` is being submitted to OpenEMR. Until a site
    has it, leave multi-select questions unanswered; DORN still takes the order
    when they aren't required.
  - Sending an order DORN already accepted is refused by DORN ("Order is a
    duplicate"); an order DORN refused can be sent again.
- The **API URL** global is optional: blank uses the ClaimRev environment's
  DORN API (production for P, development's for S and D).
- New `ZitadelAuth` (key-file parsing, RS256 assertion, JWT-bearer token request)
  and `ZitadelKeyStore` (encrypted key and cached token), ported from ClaimRev
  Connect 2.2.0.
- New **Setup** tab: upload, test and remove the key. The connection test tells
  apart a key ZITADEL refused, a token the DORN API refused (401), and a service
  user that isn't linked to a DORN account (403).
- **Connectivity** tab shows the ZITADEL instance, project, service user and any
  sign-in error instead of the B2C client settings.
- Removed the B2C **Client ID** and **Client Secret** globals.
- A sign-in failure is logged and the call goes out without a token, so pages show
  their usual API error rather than a fatal error.
- Requires PHP 8.1 or later.
- Unit tests (PHPUnit) and a GitHub Actions workflow.

# 1.0.2
- Fix the blank **Account Number** on the Connectivity tab. The API client now
  sends an `Accept: application/json` header, so bare-string lab-api endpoints
  (`Customer/v1/GetAccountNumber`) return quoted JSON (`"HLTH1"`) instead of
  `text/plain` (`HLTH1`), which `json_decode()` was turning into `null`. Other
  endpoints already returned JSON and are unaffected.
- Move the **Connectivity** tab to the end of the navbar (after Route List).
- Fix blank **Orders / Results / Route List** pages on the 8.0.x patch line and
  7.0.4: the datetimepicker include used the flex-only
  `OEGlobalsBag::getSrcDir()`; replaced with `get('srcdir')`, present on every
  line.
- Fix a fatal **"undefined method `CsrfUtils::checkCsrfInput()`"** on every admin
  POST endpoint (compendium install, ack/get lab results) on 7.0.4 and 8.0.x —
  that method is master/flex-only. `CsrfHelper` now reimplements it from
  `filter_input` + `verifyCsrfToken` + `csrfNotVerified` when absent.
- Quality-of-life hardening across the module: admin ACL on the compendium
  install endpoint, response-handling guards, API-client robustness, and PHI
  scrubbed from request logging.
- Preserve submitted values and surface the API error message on a failed
  primary-info save.

# 1.0.1
Adds operator-facing connectivity and contact features (mirrors ClaimRev Connect):
- Home page now pulls Support/Sales contact info from the ClaimRev public
  SupportInfo API (`ConnectorApi::getSupportInfo`), falling back to the previous
  static values if the call fails.
- New **Connectivity** tab (`public/connectivity.php` + `src/ConnectivityInfo.php`)
  showing the configured authority, client ID, scope, API server, token status,
  the account number (resolved from the new lab-api `Customer/v1/GetAccountNumber`
  endpoint), and the installed module version.
- No remote version/update check is performed; only the locally installed version
  is shown.

# 1.0.0
First standalone Composer release of the DORN lab-integration module, extracted
from the bundled openemr/openemr copy. Single binary runs on OpenEMR 7.x, 8.0.x,
and flex/master via the `src/Compat/` shim layer (KernelCompat, OEGlobalsBagShim,
CryptoInterfaceShim, ServiceContainerShim, CsrfHelper). Resolves the OpenEMR
kernel through `Compat\KernelCompat::resolve()` instead of the flex-only
`OEGlobalsBag::getKernel()`, and reads stored secrets with `decryptStandard`
(present on every supported line).
