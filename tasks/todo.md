# KENS build plan

## Phase 0 · Setup
- [x] Scaffold Laravel 13 + Svelte starter kit (Fortify auth, Pest) on orphan `main` branch
- [x] Local MySQL databases `kens` + `kens_testing`, app user `kens`
- [x] Copy designs into `docs/design/`, spec into `docs/SPEC.md`
- [x] Boost (Claude Code only) + php-qrcode; Svelte skills via the installed Svelte plugin
- [x] npm packages: signature_pad, browser-image-compression, exifr, idb, unplugin-icons, material-symbols, fontsource
- [x] Config: app name, Africa/Lagos timezone, file cache, NSD contact config, `.env.example`
- [x] Strip starter features not in spec: registration, email verification, passkeys, 2FA, welcome page, settings pages
- [x] Design tokens → Tailwind v4 `@theme` + CSS variables (light / dark / auto via `data-theme`)
- [x] Self-hosted fonts (Public Sans, IBM Plex Mono) — drop Bunny fonts
- [x] Icons via unplugin-icons (Material Symbols Rounded)
- [x] Base UI primitives (Button, Field, TextInput, PasswordInput, Avatar, Logo, MobileHeader, BottomBar, EmptyState, Toaster, UserMenu, ThemeSwitcher)
- [x] App shells: contractor (mobile + desktop header), admin (sidebar + bottom tabs), rep (header + profile menu), auth (hero/split)
- [x] Lazy-loaded Inertia pages per role (import.meta.glob)
- [x] Tests + `npm run build` pass; update CLAUDE.md status; commit

## Phase 1 · Auth and accounts
- [x] Enums: Role, UserStatus, NemsaCategory (backed)
- [x] Migrations: users (uuid, phone, role, status, must_change_password, last_active_at, soft deletes), contractor_profiles, service_areas, rep_service_area
- [x] Models + factories (User, ContractorProfile, ServiceArea) with states per role/status
- [x] Fortify: custom authentication — suspended accounts get the AU-05 state, soft-deleted can't sign in
- [x] Password rules match AU-03 (8+, number, upper & lower, symbol); reset links expire in 30 min
- [x] Middleware: role, must_change_password (AU-03 first sign-in), active-account guard, last_active_at
- [x] `/` redirects by role; role route groups (admin, contractor, rep)
- [x] Pages: sign-in (incl. suspended), first-login password, forgot password (AU-04 with NSD call/email), reset password, profile (CH-03), change password
- [x] Shared `auth.user` via UserResource (initials, subtitle, badge, areas)
- [x] `app:create-admin {email} {name}` prints a temporary password
- [x] Pest: suspended can't sign in, first sign-in forces password change, role gates, create-admin, password change
- [x] Visual check of shells and auth screens vs designs; build + tests; commit

## Phase 2 · Admin management
- [x] fee_schedules table + FeeSchedule model (current / scheduled), Money helper, launch fee seeder
- [x] Actions: CreateContractor, UpdateContractor, SaveRep, ResendLoginDetails, SetSuspended, DeleteAccount
- [x] Queued LoginDetails + reset-password notifications
- [x] Contractors: list (search, summary, pagination), create/edit drawer & phone sheet, row menu & action sheet, in-page delete confirm with "Suspend instead"
- [x] Service reps: list, drawer with 1–3 area picker showing who covers each area
- [x] Service areas: add, rename inline, deactivate/reactivate
- [x] Fee settings: current card, schedule form, cancel scheduled, history
- [x] Admin nav counts + current fee shared on admin responses
- [x] Pest: contractor CRUD/validation, account actions, rep areas, areas, fee timing
- [x] Contractor INSP. and area inspection counts (wired in Phase 3)

## Phase 3 · Inspection form
- [x] Enums for every inspection field; inspections, inspection_circuits, inspection_attachments tables with spec indexes
- [x] Models, policies (view / update / pay / print), visibleTo scope mirrored by policy
- [x] InspectionChecklist (server) + checklist.ts (client) for full validation; soft warnings never block
- [x] StartInspection / SaveDraft (upsert, circuits replace, signature PNG) / StoreAttachment actions
- [x] Contractor home: drafts with progress + resume, submitted list with search and pagination, empty state
- [x] 9-step form: phone header + progress, desktop top bar + step rail, CF-03 step check, offline banner, autosave chip
- [x] Steps A (GPS states), B1 (warnings), B2 (stepper), B3, B4 (cards + sheet / table + inline editor), C, Attachments (EXIF + compression + progress), D (signature), Review (fix list, edit links)
- [x] Authorised attachment + signature routes
- [x] Pest: drafts, upsert, circuits, signature storage, ownership, submitted lock, attachments (MIME, size, private disk, rep/area access), checklist

## Phase 4 · Payment and ticket 
- [x] payments + ticket_counters tables, PaymentStatus enum, Payment / TicketCounter models, PaymentFactory
- [x] MonnifyClient (login token cache, init-transaction, v2 query by paymentReference) — endpoints checked Oct 2026
- [x] Actions: InitPayment, VerifyPayment, FinalizePaidInspection (lockForUpdate, idempotent, snapshot), GenerateTicket
- [x] InspectionSubmitted queued email; TicketQr (chillerlan SVG → /verify/{ticket})
- [x] PaymentController (pay page, start → Inertia::location, return page, verify JSON), MonnifyWebhookController (signature in prod, IP list, re-verify), TicketController; routes; CSRF exemption
- [x] PayPanel component, pages/contractor/Pay.svelte (CP-01)
- [x] pages/contractor/PaymentStatus.svelte (CP-02 polling ≤2 min, CP-03 failed + Try again)
- [x] pages/contractor/Ticket.svelte (CT-01 phone, CK-04 desktop)
- [x] Wire Review: phone footer → /inspections/{uuid}/pay; desktop review grid + PayPanel (CK-03)
- [x] Pest with Http::fake: init, verify paid/pending/failed/underpaid, webhook signature, idempotent finalise, sequential tickets, fee taken at init
- [x] MySQL concurrency test (Process pool on kens_testing) for duplicate-safe finalisation
- [x] Decisions (redirect checkout over Web SDK; duplicate payment keeps first ticket), build, autofixer, visual check, commit

## Phase 5 · Viewing
- [x] InspectionFilters (search, areas, purpose, connection, date range) shared by admin list, rep list and CSV export
- [x] InspectionRowResource (amount for admins only), InspectionReportResource (sections A–D, attachments, summary; payment for admins only)
- [x] Admin: inspections list (AD-02 table / AM-02 cards, filter toolbar + AM-03 sheet), detail (AD-03 / AM-04), streamed CSV export
- [x] Rep: list scoped to assigned areas (SR-D1 / SR-T1 / SR-M1, area chips with counts, SR-M2 empty state), detail (SR-M3)
- [x] Contractor: read-only report for submitted inspections (CD-01); edit redirects there; home rows link to it
- [x] Shared report components: InspectionReport, ReportPage, Lightbox (swipe), ListFilters
- [x] Admin overview (AD-01 / AM-01): month picker, KPI tiles, submissions-by-area chart, recent submissions
- [x] Admin payments (AD-09): monthly summary, status chips, search, CSV export
- [x] Admin nav inspections count
- [x] DemoSeeder: paid submissions, failed/abandoned attempts, placeholder signature and photos
- [x] Pest: rep area isolation (list, detail, attachments, signature), contractor isolation, admin filters, CSV contents/order, payments, overview, nav count
- [x] Light theme is the default (user decision); tests for the server-rendered theme
- [x] Build, types, autofixer; contractor views checked in Chrome (admin/rep visual check deferred to production testing); commit

## Deploy (pulled forward from Phase 8)
- [x] GitHub Actions: lint, PHPStan, svelte-check, Pest (+ MariaDB 11.4 row-locking tests), build assets, publish a `deploy` branch
- [x] Server pull script run by cron: release folders, composer, migrate, caches, atomic switch, lock, log, --force / --rollback (dry-run tested locally)
- [x] Scheduler drains the database queue every minute (pulled forward from Phase 8)
- [x] `deploy/env.production.example`, `docs/DEPLOY.md` one-time setup
- [x] PHPStan clean (fixed: paidOn crash when Monnify omits the date, typed request data, Monnify return shape) and `vp check` clean
- [ ] Server one-time setup (deploy key, clone, shared/.env, cron, first admin) — with the user

## Phase 6 · Review, certificate, print and verify
Client decisions (7 Oct 2026): app renamed "Building Electrical Inspection & Certification" (short name KENS stays); certificate issued only after NSD approval; signed by the contractor + Head of NSD; "Print certificate" and "Print full report" are separate actions. Certificate design follows the client's sample layout with Kaduna Electric branding — no coat of arms, NEMSA marks or federal wording.
- [x] Rename: layouts, auth shell, emails, Monnify description, CLAUDE.md
- [x] ReviewStatus enum (pending, changes_requested, approved) + review columns, approver snapshot, certificate signatory settings table
- [x] Actions: ApproveInspection (snapshot signatory), RequestChanges (reason, reopens for edits), ResubmitInspection (no new payment, back to pending)
- [x] Policy: review (admin), update while changes requested, certificate (approved + view), print (submitted + view)
- [x] Notifications: approved (certificate link), changes requested (reason) to the contractor
- [x] Admin: review panel on detail (approve / request changes), review filter + "Pending review" on list, nav count, overview tile
- [x] Contractor: review status on home + report, changes-requested banner, edit + resubmit without paying
- [x] Rep: review status visible; certificate only when approved
- [x] Settings page: NSD signatory name, title, signature image (private disk)
- [x] Full report print `/inspections/{uuid}/print` (PR-01/PR-02, no payment data) + PR-03 phone preview
- [x] Certificate `/inspections/{uuid}/certificate` (A4, one page, QR panel, two signatures, liability clause)
- [x] Public `/verify/{ticket}` (rate-limited; masked owner; review status; no other personal data)
- [x] Pest: review rules and transitions, resubmit without payment, signatory snapshot, print/certificate access by role/area/status, verify masking + rate limit, rename
- [x] Build, types, PHPStan, autofixer, decisions, CLAUDE.md status; commit
- [ ] Visual check of certificate / print / review screens (needs a signed-in session or production)

## Phase 7 · Offline (PWA)
Design: a hand-written service worker (no new dependency) + IndexedDB via `idb`. Only the contractor's own pages are ever cached; everything is cleared at sign-out.
- [x] `public/sw.js`: precache the built app from `/build/manifest.json` (versioned per build); cache-first for `/build`, fonts and images; network-first with cached fallback for contractor pages (`/inspections`, `/inspections/{uuid}/edit`, Inertia JSON and HTML); offline navigation falls back to the cached home
- [x] `manifest.webmanifest` + icons + register the worker in production builds only
- [x] `lib/offline/db.ts`: IndexedDB stores for local drafts (payload, step, dirty flag, pending signature), the upload queue (compressed file + EXIF) and the form bootstrap (areas, options, inspector, fee); everything keyed to the signed-in user
- [x] Autosave writes to IndexedDB on every change, marks clean after the server save; "Sign in to sync" when the session has expired (401/419)
- [x] Form prefers a newer unsynced local copy over the server copy when it opens
- [x] Start a new inspection offline: phone-generated uuid, client-side Inertia visit with the cached bootstrap; synced by the PUT upsert when back online
- [x] Home: local-only and unsynced drafts appear (with "On device"), Resume works offline from the local copy
- [x] Attachment queue: offline (or failed by network) files wait in IndexedDB and upload in order once the draft exists on the server; the form picks them up when they land
- [x] Background sync on reconnect and on app start: dirty drafts first, then uploads
- [x] Sign-out warns about unsynced work, then clears IndexedDB and the page caches
- [x] Decisions, build, checks, test offline in Chrome (server stopped = no network), commit
- [ ] Not yet exercised by hand: the sign-out warning with unsynced work, and a real phone in airplane mode (needs HTTPS — test on production)

## Phase 8 · Production readiness
- [x] Index review: spec indexes present; added (status, submitted_at) on inspections (replaces the single status index) and (status, paid_at) on payments; query plans checked
- [x] N+1 guard: lazy loading throws in development and tests (whole suite passes), logged in production
- [x] `payments:abandon-stale` (hourly): pending > 24 h checked with Monnify, then finalised, failed or abandoned; untouched while Monnify is down
- [x] Scheduler: queue every minute, abandon hourly, prune failed jobs and expired reset tokens daily
- [x] Branded error pages (403/404/429/500/503) for page visits; JSON callers keep JSON; expired page (419) goes back with a toast
- [x] Security headers; rate limits on forgot/reset password
- [x] `deploy.sh` superseded by the pull deploy (see Deployment decisions); `deploy/env.production.example`; DEPLOY.md: scheduled jobs, Monnify go-live, backups, monitoring
- [x] Build, checks, 182 tests; commit

## Phase 9 · Client feedback (Oct 2026) — plan: ~/.claude/plans/reflective-imagining-pretzel.md
### Stage 1 · Wording, validation, form fields
- [x] Certificate statement and liability text (client wording); LECAN state chapter from the area office's state; verify title "Approved and safe for grid connection"
- [x] Service areas carry their state (Kaduna 14, Kebbi 3, Sokoto 3, Zamfara 3), filled by ServiceAreaSeeder
- [x] NEMSA reg. no.: individuals letters+numbers only; corporate CC/CE1F/PR/08634 format; corporate engineer/technologist required (snapshotted onto reports)
- [x] B2: circuit breaker and cut-out fuse each Available / Not available, make, rating, fuse type, standard, poles (max 4)
- [x] B3: DB MCCB count + make; change-over phase + rating; main switch BS EN 60947-3 rating/poles/phase; DB main breaker switch; existing items kept
- [x] Circuits: Ceiling fan; "Breaker rating" / "Conductor size" labels
- [x] Report/review: separate Circuit breaker and Cut-out fuse rows; LECAN logo on the printed report
- [x] Tests (195), PHPStan, lint, types, build, Chrome check
### Stage 2 · Building types & per-type fees
- [x] BuildingType enum (21 types from the client spreadsheet) grouped by use of property; "Essential service" added
- [x] Fees per building type with a default fallback; Fee settings is a per-type table with its own schedule per fee and a type column in history
- [x] Estates: first/last Form 74 number → structure count (≤ 500); fee × structures at payment; breakdown on the pay panel
- [x] Form, review, report, certificate and CSV show building type and the Form 74 range
- [x] Tests (208), PHPStan, lint, types, build, Chrome check
### Stage 3 · Reps create and assign jobs
- [x] Inspection status "assigned"; jobs carry assigned_by/at, owner phone (11 digits) and optional email; contractors carry their state (required in the admin drawer)
- [x] Rep Jobs page (progress tabs, search), New/Edit job form (contractors filtered by the area office's state), cancel/reassign until started; reps land on Jobs
- [x] CSV upload: template, every row checked with per-row problems in a preview, confirm creates the valid rows (rechecked) in one transaction
- [x] JobAssigned email to the contractor (new or reassigned) and to the owner only when an email is given
- [x] Contractor home: "Assigned to you" with Start inspection (needs network once); contractor-created drafts and the offline start path removed
- [x] StepA shows rep-filled customer details read-only; SaveDraft ignores them for jobs
- [x] Tests (230), PHPStan, lint, types, build
- [x] Chrome check (rep: list, form, validation, state-filtered contractors, create; contractor: assigned cards, start, locked details)
- [x] Admin bulk registration of contractors by CSV (template, per-row preview incl. duplicates within the file, confirm registers and emails login details); state required single or bulk
- [x] Shared CsvImport component and CsvRows reader for both uploads; contractor rules shared by the drawer and the import (234 tests)
### Stage 4 · LECAN officials & two-level approval
- [x] Role `lecan` with a state chapter; admin page to add/edit officials (login details emailed), chapter queues with "No official yet" warnings
- [x] Review: pending_lecan → pending_nsd → approved; either level sends back; resubmit starts again with LECAN; existing "pending" reports go to LECAN
- [x] LECAN pages: reports in their state (queue first, oldest first), report view with Approve for NSD / Request changes; shared ReviewPanel with NSD
- [x] Banner, verify page, admin filters and overview use the two queues; contractor email names who sent it back
- [x] Certificate: "Reviewed for LECAN ({State} State Chapter) by {name} on {date}" (name only, no signature image yet)
- [x] DemoSeeder: one official per state; demo reports in every review state
- [x] Tests (245), PHPStan, lint, types, build
- [ ] Chrome check (needs a LECAN sign-in)

## Move to KAEDCO's server (planned Dec 2026)
Target: cPanel account `kadunael` on server.kadunaelectric.com (AlmaLinux 9, Apache + php-fpm, no root, shared with kadunaelectric.com and KEMAP). New address https://bveic.kadunaelectric.com. Move all data. New KAEDCO Monnify account.

Facts (read-only survey, 10 Dec): PHP 8.4.28 and 8.5.13 at /opt/cpanel/ea-phpXX/root/usr/bin/php (CLI default is 8.0, so always the full path); all extensions present; Composer at ~/bin/composer; MySQL 8.0.46 on 127.0.0.1 (cPanel prefix `kadunael_`); git, node 20; crontab works; no supervisor or certbot (AutoSSL); outbound to github.com (HTTPS and SSH) and api.monnify.com OK; ~/.ssh already authenticates to GitHub as the KEMAP deploy key; mail = cPanel mailbox on server.kadunaelectric.com:465; disk 395 GB free.

### A. Code changes (here, before the move)
- [x] deploy/server-pull.sh: no domain default; finds its base through <base>/app, else KENS_BASE (old server's cron keeps working)
- [x] Old-domain links keep working: emailed customer links are signed for kens.buildingelectcert.com.ng and fail on the new host. Accept signatures made for a configured legacy host (KENS_LEGACY_URL), with tests
- [x] env.production.example, .env.example, DEPLOY.md (setup + move runbook), CLAUDE.md: cPanel paths, PHP path, MySQL 8, new domain
- [x] QR default left on the old domain until the switch (production sets KENS_VERIFY_BASE_URL); test unchanged

### B. Prepare the new server (no downtime)
- [ ] cPanel: subdomain bveic.kadunaelectric.com, document root ~/bveic.kadunaelectric.com/public_html (later a symlink to app/public); MultiPHP: PHP 8.5; AutoSSL certificate; DNS A record (check who runs kadunaelectric.com DNS)
- [ ] cPanel: database + user (kadunael_kens), mailbox no-reply@kadunaelectric.com (decided 10 Dec)
- [ ] Separate deploy key for KENS with a Host alias (github-kens) so KEMAP's key is untouched; add it read-only on the KENS repo
- [ ] Bare clone, shared/.env (same APP_KEY as now, new APP_URL, KENS_VERIFY_BASE_URL, DB, MAIL, Monnify sandbox/new keys), first deploy with server-pull.sh, cron lines with KENS_BASE and PHP_BIN
- [ ] Smoke test on the empty database: sign-in page, /up, queue email, scheduler

### C. Cutover (maintenance window, ~1 h)
- [ ] Before: tell inspectors to sync offline drafts (drafts saved only on a phone live under the old address and won't follow); no pending payments (resolve or wait)
- [ ] Old site: `artisan down`; let the queue drain
- [ ] Data: old MariaDB 11.4 → new MySQL 8.0. Schema from `artisan migrate` on the new side; data-only dump from the old side (no create statements, skip migrations/sessions/cache/jobs tables), strip MariaDB's sandbox first line, import with foreign key checks off; compare row counts per table
- [ ] Files: tar shared/storage/app/private (uploads, signatures, certificate signatory) and move it across (old host blocks inbound SSH: upload from old server to the new one with a temporary key, or download and upload through the panels)
- [ ] New site: `artisan optimize`, check a few reports, receipts, certificates and photos
- [ ] Old domain: replace the site with a 301 redirect to https://bveic.kadunaelectric.com (same path and query), so printed certificate QR codes and emailed links keep working. Keep the old domain and hosting renewed for that
- [ ] Monnify: KAEDCO account keys and contract code in .env, webhook https://bveic.kadunaelectric.com/webhooks/monnify; settlement sub-accounts must be re-created under the new account (saved sub-account codes belong to the old one); split stays off until then
- [ ] Remove old crons (schedule:run, server-pull) once the new site is live; keep the old database and files as a backup for a few weeks

### Open
- Decided 10 Dec: repo stays in AbdulsalamAbdulrahman's GitHub; the user has KAEDCO cPanel access and will export the old database; sender no-reply@kadunaelectric.com
- DNS for kadunaelectric.com: check Zone Editor in cPanel once the subdomain exists
- Monnify KAEDCO account readiness (KYC, keys, sub-accounts) and what happens to the Jannats account
