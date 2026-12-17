# Trukumb Holdings ERP: Master Blueprint & Copilot Prompt Guide

> Place this file in the project root (and copy section 2 into `.github/copilot-instructions.md`).
> It has two jobs: (1) a reference for you, (2) context you can point Copilot at with `#file:TRUKUMB_ERP_BLUEPRINT.md`.

---

## 0. How to use this file with Copilot

1. Copy **Section 2 (Standing Rules)** into `.github/copilot-instructions.md`. Copilot then reads it on every request.
2. Open **Copilot Chat → Agent mode** (not Ask mode) so it can create and edit files and run terminal commands.
3. Work **one phase and one module at a time**. Never paste the whole ERP into one prompt.
4. Start each session with: `Read #file:TRUKUMB_ERP_BLUEPRINT.md and the existing codebase. We are working on Phase X, Module Y.`
5. After each module: run tests, commit, and tick the checklist in Section 14.
6. Review every migration before running it. Back up the database first.

---

## 1. Vision & Scope

Expand the existing Laravel + MySQL planning system into a **multi-subsidiary ERP** for Trukumb Holdings.

| # | Module | Odoo reference |
|---|--------|----------------|
| 1 | HRM: leave, payroll, employee files, time & attendance (biometrics), performance, disciplinary, ATS, e-learning (SCORM) | Employees, Time Off, Payroll, Recruitment, eLearning |
| 2 | Finance: Accounting, Invoicing, Sales | Accounting, Invoicing, Sales |
| 3 | Fleet management | Fleet |
| 4 | Point of Sale (Talen Vision food court) | PoS Restaurant |
| 5 | Inventory + Purchase | Inventory, Purchase |
| 6 | Company-wide Requisition & Approval | Approvals |
| 0 | **Core/Foundation**: companies (subsidiaries), branding, users, roles, approvals engine, documents | n/a |
| ✓ | **Existing**: Project / Planning system (keep working, integrate) | Project |

**Non-negotiable cross-cutting requirements**

- One system, many subsidiaries. Every record belongs to a **Company** (subsidiary).
- Every printed or PDF document (invoice, payslip, PO, requisition, letter, contract, quotation, receipt) uses the **subsidiary's logo, colors, letterhead, signatories**.
- Group-level users can see and consolidate across subsidiaries; subsidiary users only see their own.
- Full audit trail on every financial, HR and approval action.
- Currency-aware (USD and ZWG at minimum) with stored exchange rates.

---

## 2. Standing Rules for Copilot (copy to `.github/copilot-instructions.md`)

```markdown
# Project: Trukumb Holdings ERP (Laravel + MySQL)

## Always
- FIRST inspect the existing codebase (composer.json, routes, models, migrations, auth, layouts, UI stack) and follow the conventions already in use. Do not assume; look.
- Never break or rewrite the existing Project/Planning module. Integrate with it, do not replace it.
- Use a modular monolith. Each ERP module lives in its own folder/namespace with its own routes, models, migrations, policies, services, views, tests.
- All business logic goes in Service/Action classes, not controllers. Controllers stay thin. Validation goes in Form Requests.
- Every business table has `company_id` (FK to `companies`). Models use the `BelongsToCompany` trait with a global scope. Group-level users may bypass the scope via an explicit, audited method.
- Money: store as integer minor units (cents) OR DECIMAL(18,4), never float. Every money record stores `currency_code`. Use one approach consistently.
- Use database transactions for anything that touches more than one table (posting a journal, stock move, payroll run, approval step).
- Posted accounting entries and closed payroll runs are IMMUTABLE. Corrections happen through reversal entries.
- Use Policies + spatie/laravel-permission for authorization. Never rely on hiding UI buttons alone.
- Use queues for slow work (PDF generation, payroll runs, imports, emails, device sync).
- Every state change on important records is logged with spatie/laravel-activitylog.
- Write Pest (or PHPUnit, whichever exists) tests for every service and every policy. Add factories and seeders.
- All migrations must be reversible and safe on a database that already contains data. Never drop existing tables or columns without an explicit instruction.
- Use enums (PHP 8.1+ backed enums) for statuses. Use Eloquent API Resources for any JSON.
- Documents are rendered through ONE shared branded layout component that reads the active company's branding. Never hardcode a logo, color or signatory in a template.
- Follow PSR-12, strict types, type hints and return types everywhere.

## Never
- No raw SQL string concatenation. No business logic in Blade. No hardcoded tax rates, levies or payroll rates (they live in configurable tables with effective dates).
- No secrets in code. Use `.env` and `config()`.
- Do not install a package without stating why and checking it is maintained and compatible with the installed Laravel version.

## Workflow
- Before coding a module: output a short plan (tables, models, services, routes, screens, tests) and wait for confirmation.
- After coding: list the files created/changed, the commands to run, and how to test manually.
```

---

## 3. Recommended Architecture

### 3.1 Style: Modular Monolith

```
app/
  Core/                  # companies, branding, approvals engine, documents, audit, settings, currencies
  Modules/
    Hrm/
    Payroll/
    Recruitment/
    Learning/
    Accounting/
    Invoicing/
    Sales/
    Purchase/
    Inventory/
    Fleet/
    Pos/
    Requisitions/
    Projects/            # existing planning system, moved or wrapped gradually
```

- Option A: `nwidart/laravel-modules`. Option B: plain namespaces under `app/Modules`. **Pick whichever matches the existing project with the least disruption**, and tell Copilot which.
- Modules talk through **Service classes and domain Events**, never by reaching into each other's tables. Example: `GoodsReceived` event → Accounting listener posts the journal.

### 3.2 Multi-subsidiary strategy

**Single database, `company_id` on every row** (not database-per-tenant). Reason: subsidiaries belong to one group and the board needs consolidated reporting.

- `companies` table = subsidiaries (plus the holding company as the parent, using `parent_id`).
- `company_user` pivot: a user can belong to several companies, with a role per company.
- Active company stored in session; switcher in the top bar.
- `BelongsToCompany` trait: global scope + auto-fill `company_id` on create.
- Sequences (invoice numbers, PO numbers, requisition numbers) are **per company, per document type, per year** with company prefix (e.g. `TVF/INV/2026/00001`). Use a locking `document_sequences` table.

### 3.3 Branding for documents

`companies` (or `company_branding`) holds:
`name, legal_name, registration_no, tax_no (TIN/BP no.), vat_no, address, phone, email, website, logo_path, logo_dark_path, favicon_path, primary_color, secondary_color, accent_color, letterhead_footer_text, bank_details (JSON), default_currency, timezone, fiscal_year_start`

`company_signatories`:
`company_id, name, title, signature_image_path, stamp_image_path, applies_to_document_type (nullable = all), approval_level (nullable), is_active, sort_order`

Implementation:
- A Blade component `<x-document-layout :company="$company">` that outputs header (logo + address), accent colors via CSS variables, footer, and a signature block.
- A `DocumentRenderer` service: `render(Model $document, string $template): PdfResponse` that resolves the company from the document, never from the logged-in user.
- Signatories can be **dynamic** (the person who actually approved, with their stored signature) or **fixed** (e.g. Finance Director on all cheques). Support both.
- Use `barryvdh/laravel-dompdf` or `spatie/laravel-pdf` (Browsershot) for PDFs. Browsershot gives better CSS support if Node/Chrome is available on the server.

### 3.4 Suggested package stack (verify versions against installed Laravel)

| Need | Package |
|------|---------|
| Roles/permissions | `spatie/laravel-permission` |
| Audit trail | `spatie/laravel-activitylog` |
| Files/media | `spatie/laravel-medialibrary` |
| PDFs | `barryvdh/laravel-dompdf` or `spatie/laravel-pdf` |
| Excel import/export | `maatwebsite/excel` |
| Queues & monitoring | Redis + `laravel/horizon` (or database queue if Redis not available) |
| Scheduled alerts | Laravel scheduler (cron) |
| Realtime (KDS, notifications) | Laravel Reverb or Pusher |
| API auth (devices, POS, mobile) | `laravel/sanctum` |
| Tables/UI | Match existing stack (Blade + Livewire, Inertia, etc.) |
| Money | `brick/money` or `moneyphp/money` |
| Charts | Chart.js / ApexCharts |
| Tests | Pest |

---

## 4. Phase Plan (build in this order)

| Phase | Focus | Why first |
|-------|-------|-----------|
| **0** | Audit existing app, set up modular structure, tooling, CI | Safe foundation |
| **1** | Core: companies, branding, signatories, users/roles, currencies, sequences, audit, **approval engine**, document renderer | Everything depends on it |
| **2** | Requisitions & approvals (module 6) | Validates the approval engine early, immediate business value |
| **3** | Inventory + Purchase (module 5) | Requisitions feed purchasing |
| **4** | Accounting + Invoicing + Sales (module 2) | Purchase/Inventory/Sales post into the ledger |
| **5** | HRM core: employee files, leave, job descriptions, disciplinary | Prerequisite for payroll and attendance |
| **6** | Time & attendance with biometrics, then Payroll | Payroll consumes attendance and leave |
| **7** | Performance, ATS, E-learning (SCORM) | Lower dependency, high value |
| **8** | Fleet | Links to purchase, inventory, accounting |
| **9** | POS for Talen Vision food court | Needs inventory, accounting and tax in place |
| **10** | Group reporting, dashboards, hardening, data migration, go-live | |

---

## 5. Phase 0 & 1: Foundation

### Phase 0 prompt (paste into Copilot Agent mode)

```
Read #file:TRUKUMB_ERP_BLUEPRINT.md. Do NOT write code yet.
Audit this Laravel project and report:
1. Laravel/PHP versions, installed packages, frontend stack (Blade/Livewire/Inertia/Vue/React), CSS framework.
2. Existing auth setup, user model, roles/permissions approach.
3. Existing tables/models/migrations and what the planning/project module does.
4. Existing folder structure and coding conventions.
5. Gaps or risks for turning this into a multi-company modular ERP.
Then propose: (a) the module structure that fits this project with least disruption, (b) the package list with reasons, (c) a migration strategy for adding company_id to existing tables safely with existing data (default everything to a "Trukumb Holdings" company).
Wait for my approval before changing anything.
```

### Phase 1 deliverables

1. `companies`, `company_user`, `company_branding`, `company_signatories`
2. `BelongsToCompany` trait, `CompanyScope`, company switcher UI, middleware that resolves the active company
3. Roles & permissions seeded per module (`module.resource.action`, e.g. `inventory.stock-move.approve`)
4. `currencies`, `exchange_rates`
5. `document_sequences` + `SequenceService`
6. `activity log` wired up
7. **Approval engine** (see Section 6)
8. `DocumentRenderer` + branded layout + sample PDF
9. Attachments (polymorphic) with media library
10. Notifications (mail + database; SMS through Omniflex for banking alerts since 1 Dec 2026, WhatsApp later)

### Phase 1 prompt

```
Using #file:TRUKUMB_ERP_BLUEPRINT.md sections 3 and 5, implement Phase 1 Core in the module structure we agreed.
First give me the plan (tables with columns, models, services, policies, routes, screens, tests). After I confirm, implement in this order:
1) companies + branding + signatories + company switching + BelongsToCompany global scope
2) migration that backfills company_id on existing tables with a default company
3) roles/permissions seeder
4) currencies + exchange rates
5) document sequences
6) DocumentRenderer with <x-document-layout> and one sample branded PDF per company
Include factories, seeders for 3 sample subsidiaries (different logos/colors/signatories), and Pest tests proving: a user from Company A cannot read or write Company B data; sequences never collide under concurrency; the PDF picks the correct branding.
```

---

## 6. Generic Approval Engine (Core)

Used by requisitions, purchase orders, leave, expense claims, payroll runs, journal entries, stock adjustments, disciplinary actions, etc.

**Tables**
- `approval_workflows`: `company_id, name, approvable_type, is_active`
- `approval_workflow_steps`: `workflow_id, step_order, approver_type (user|role|position|line_manager|department_head), approver_id, min_amount, max_amount, condition_json, require_all (bool), sla_hours`
- `approval_requests`: `company_id, approvable_type, approvable_id, workflow_id, status (pending|approved|rejected|cancelled|returned), current_step, requested_by, submitted_at, completed_at`
- `approval_actions`: `request_id, step_id, actor_id, action (approve|reject|return|delegate|comment), comment, acted_at, signature_snapshot`
- `approval_delegations`: `from_user_id, to_user_id, starts_at, ends_at`

**Behaviour**
- Rules by **amount thresholds**, **department**, **document type**, and **company**.
- Parallel and sequential steps. Escalation when SLA is breached (scheduled command).
- Approver can approve, reject (comment required), return for correction, or delegate.
- Approver's stored signature is stamped on the PDF at approval time.
- Dashboard "My approvals" with counts, plus email/in-app notifications.
- An approvable model uses a `HasApprovals` trait; the document becomes read-only while pending.

---

## 7. Module Specifications

### 7.1 Requisitions & Approvals (Module 6)

Requisition types: **Purchase**, **Stock/Store issue**, **Petty cash / Cash advance**, **Travel**, **Leave of absence** (links to HRM), **Maintenance / Fleet job**, **IT/Service request**, **Payment requisition**.

- Fields: requisition no. (per company), requester, department, project (link to existing Projects), cost center, required-by date, priority, justification, lines (item/description, qty, unit, estimated price, GL account, budget line), attachments.
- Budget check: warn or block when the department/project budget would be exceeded.
- Status: Draft → Submitted → In Approval → Approved → (Converted to PO / Issued / Paid) → Closed; plus Rejected, Returned, Cancelled.
- **Conversion**: approved purchase requisition → RFQ/PO in Purchase; approved store requisition → stock issue in Inventory; payment requisition → vendor bill/payment in Accounting.
- Branded PDF with signatory block showing every approver and timestamp.
- Reports: pending by approver, ageing, spend by department, turnaround time.

### 7.2 Inventory (Module 5a, like Odoo Inventory)

- Products: type (storable, consumable, service), SKU/barcode, categories, UoM + conversions, variants (optional), costing method (Average / FIFO), tracking (none/lot/serial), reorder rules, preferred suppliers.
- Warehouses → locations (hierarchical), including virtual locations (supplier, customer, production, scrap, adjustment).
- **Stock moves are the single source of truth**: `stock_moves` (+ lines) between locations. On-hand is derived, with cached `stock_quants`.
- Operations: Receipts (from PO), Deliveries (from sales), Internal transfers (inter-warehouse and **inter-subsidiary**, which generates intercompany entries), Adjustments / stocktake, Scrap, Store issues (from requisitions).
- Valuation: every move creates a valuation layer; posts to Accounting (stock valuation, COGS, GRNI).
- Reordering rules and min/max with suggested RFQs; batch/expiry tracking (needed for the food court).
- Barcode scanning (camera or USB scanner) in receipts and stocktake.
- Reports: stock on hand, valuation, movement history, ageing, slow movers, reorder list.

### 7.3 Purchase (Module 5b, like Odoo Purchase)

- Vendors (with company-specific payment terms, tax, bank details), vendor price lists.
- Flow: **RFQ → compare quotations → Purchase Order → Receipt → Vendor Bill → Payment**.
- PO approval via the approval engine (amount-based).
- **Three-way match**: PO vs Goods Receipt vs Vendor Bill with tolerance rules.
- Blanket/agreement orders, multi-currency, landed costs, returns/debit notes.
- Vendor evaluation (on-time %, price variance, rejection rate).
- Branded PO PDF + email to vendor.

### 7.4 Accounting (Module 2a, like Odoo Accounting)

- **Double-entry ledger**: `accounts` (chart of accounts per company, with a group template), `journals` (sales, purchase, bank, cash, general, stock, payroll), `journal_entries`, `journal_entry_lines`, `fiscal_years/periods` with lock dates.
- Partners (customers/vendors) with receivable/payable accounts, **reconciliation** of payments against invoices, partial payments.
- Bank & cash: statements import (CSV/OFX/MT940), reconciliation screen, rules for auto-matching.
- Taxes: configurable tax table (VAT, withholding, etc.) with effective dates, tax reports. Zimbabwe-specific items (ZIMRA VAT returns, fiscal devices/FDMS, multi-currency USD/ZWG revaluation) **must be verified against current ZIMRA rules before implementation**.
- Fixed assets with depreciation schedules (and link vehicles from Fleet).
- Budgets by account/cost center/project; analytic accounts (project, department, subsidiary, vehicle, outlet).
- Reports: Trial balance, General ledger, P&L, Balance sheet, Cash flow, Aged receivables/payables, Tax report, **Consolidated group statements** with intercompany eliminations.
- Intercompany: transactions between subsidiaries create mirrored entries in both companies.
- Rules: posted entries immutable; reverse to correct; period locking; every posting through `PostingService`.

### 7.5 Invoicing (Module 2b, like Odoo Invoicing)

- Customer invoices, credit notes, proforma, recurring invoices, payment terms, early-payment discounts, multi-currency.
- Online/PDF delivery by email with payment links (add provider adapters later, e.g. EcoCash/OneMoney/bank links via a `PaymentProvider` interface).
- Payment reminders (automatic follow-up levels), statements of account.
- Numbering per company; branded PDF with bank details and signatory.
- Fiscalisation hook (`FiscalDeviceInterface`) so ZIMRA-required fiscal data can be added without changing core invoicing.

### 7.6 Sales (Module 2c, like Odoo Sales)

- CRM-lite: leads/opportunities pipeline (optional but recommended), customers/contacts.
- Quotation → Sales Order → Delivery → Invoice. Quotation templates, discounts, optional products, e-sign/approval of quotation.
- Price lists, margins, salesperson targets and commissions, sales teams.
- Quotation approval for discounts beyond a threshold (approval engine).
- Link to Projects (sales order → project creation) since you already have a planning system.
- Reports: pipeline, sales by product/customer/salesperson/subsidiary, quotation conversion.

### 7.7 HRM: Employee files & Core (Module 1)

- Employee master: personal details, national ID, next of kin, contacts, bank details, tax/NSSA numbers, photo, documents (contracts, certificates, ID copies, medicals) with **expiry alerts**, employment history, positions, department, line manager, grade, cost center, assigned subsidiary (and transfers between subsidiaries with history).
- Contracts: type, start/end, probation, renewal alerts, generated **branded contract/letter templates** (offer, confirmation, warning, termination, reference) with merge fields.
- Org chart, positions/headcount planning.
- Sensitive fields encrypted (`encrypted` cast) and access restricted by permission; every view of a sensitive file logged.
- Self-service portal: employee sees profile, payslips, leave balance, requests.

### 7.8 HRM: Leave & Leave Calendar

- Leave types (annual, sick, maternity/paternity, compassionate, study, unpaid), accrual rules, carry-over, balances ledger (`leave_ledger` entries, not just a counter), public holidays per country/company, half days.
- Request → approval engine → balance deduction → feeds attendance and payroll.
- **Leave calendar**: month/week team views, department filter, conflict and minimum-staffing warnings, public holiday overlay (FullCalendar).

### 7.9 HRM: Time & Attendance with Biometrics

- Devices table: `company_id, name, brand/model, serial, ip, port, location, protocol, last_sync_at, status`.
- **Adapter pattern**: `BiometricDriverInterface` with implementations. Popular devices (ZKTeco and similar) either push data to a server (ADMS/push protocol) or are polled over TCP. Keep the integration behind the interface so brands can be swapped. Verify the exact model and protocol before choosing the approach. A small on-site sync agent (Python/Node) that posts to a secured API endpoint is often the most reliable option for devices on a local network.
- `attendance_raw_logs` (immutable device punches) → processed into `attendance_records` (daily clock-in/out) by a rules engine.
- Shifts & rosters (including night/rotating shifts for the food court and security), grace periods, late/early/overtime rules, break rules, public-holiday multipliers.
- Employee ↔ device user ID mapping, enrolment workflow, duplicate-punch filtering.
- Exceptions inbox: missed punches, manual corrections (require reason + approval, fully audited).
- Time off integration: approved leave auto-fills attendance.
- Timesheets by project (link to the existing planning module) for billable/project costing.
- Outputs to payroll: days worked, overtime hours, absences, lateness deductions.
- Privacy: biometric templates stay on the device; store only punch logs and the device user ID unless there is a clear need. Check Zimbabwe data protection obligations.

### 7.10 HRM: Payroll

- Payroll configuration (all **effective-dated and editable**, never hardcoded): salary structures, earnings, allowances, deductions, benefits-in-kind, statutory contributions, tax tables, currency split (USD/ZWG).
- Zimbabwe statutory items to configure and verify against current legislation: PAYE and AIDS levy, NSSA, ZIMDEF, NEC levies, pension/medical aid, bonus/13th-cheque treatment, leave pay-out, loans/advances. **Do not trust remembered rates. Have your accountant supply the current tables.**
- Run workflow: create run → compute (queued) → review exceptions → approval → lock → post journal to Accounting → generate payslips → bank payment file.
- Payslips as branded PDFs per subsidiary, emailed securely or available in the portal (password-protected PDFs optional).
- Loans, salary advances, garnishees, overtime, back-pay, final-pay/termination calculations.
- Statutory reports: PAYE return, NSSA schedule, ZIMDEF, payroll summary, cost by department, year-end tax certificates (ITF16 equivalent) per current ZIMRA format.
- Payroll data: strictest permissions, encrypted amounts at rest where practical, approval before release.
- **Salaries owed (built, Dec 2026; first called wages owed).** While pay goes out as money comes in rather than on fixed dates, HR keeps a running account per person: amounts owed per month (imported from the salary workbook, chosen by employer) less payments made (imported from the payments workbook, one sheet per department, one column per payment date, or recorded by hand). Shows what is still owed per person, department and employer, with a dated statement and running balance for each, in PDF and Excel. Payment names are matched to people exactly, across word order, or by close spelling for HR to confirm; the spelling used is remembered. Re-importing either workbook replaces the earlier import; hand-recorded lines stay. When an updated payments workbook comes in, the preview lists what is new since the last import and which earlier payments changed, moved or dropped off. These accounts stand apart from employee files and pay runs.

### 7.11 HRM: Performance Management

- **Job descriptions** per position: purpose, duties, KPIs, qualifications, reporting line, versioned; employees acknowledge them digitally.
- Appraisal cycles per company: templates with weighted sections, competencies, goals/KPIs (can link to projects/tasks in the existing system), self → manager → HOD → HR review, calibration, rating scales, development plans, probation and annual appraisals, 360 option.
- Appraisal outcome feeds promotion/increment recommendations (to Payroll through approval).
- Dashboards: completion rate, rating distribution, by department/subsidiary.

### 7.12 HRM: Disciplinary Records

- Case lifecycle: incident report → investigation → notice of hearing → hearing record → outcome (verbal/written/final warning, suspension, dismissal) → appeal.
- Templates for notices and warnings (branded, with signatories), witness statements, evidence attachments, timelines.
- **Warnings expire** (validity period) and are tracked per employee; strict confidentiality permissions; full audit.
- Align templates with the applicable Zimbabwe labour regulations and your company code of conduct. Confirm with HR/legal.

### 7.13 ATS: Recruitment

- Job requisition (approval engine) → job posting → applications → screening → interviews → offer → hire (creates employee record + onboarding checklist).
- Per-subsidiary careers pages. **Multiple source websites** apply through:
  - A public, rate-limited **Applications API** (`POST /api/public/applications`) with per-site API keys, CORS allow-list, honeypot/captcha, file validation and virus scanning of CV uploads.
  - Embeddable apply form/JS widget and a hosted careers page.
  - Optional email-to-application parser and CSV/LinkedIn-style import.
- Pipeline stages (Kanban), scorecards, interview scheduling with calendar invites, email templates, talent pool, duplicate detection, rejection reasons, source analytics, GDPR/data-retention purge.
- Offer letter generation (branded) and e-acceptance.

### 7.14 E-Learning with SCORM (like Odoo eLearning)

- Courses → sections → content (video, PDF, slides, quiz, **SCORM package**), prerequisites, certificates (branded per subsidiary), enrolment (manual, by department/role/position, auto on hire), due dates, reminders, completion tracking.
- **Compliance training**: mandatory courses per role, recurrence (annual refresher), expiry and overdue dashboards, manager visibility, attestation sign-off, HR export for audits.
- **SCORM support (1.2 and 2004)**:
  - Upload ZIP → validate and parse `imsmanifest.xml` → extract to storage → serve content from a same-origin route (SCORM requires same-origin API discovery; do not serve from a different domain).
  - Player page with iframe + JS runtime implementing the SCORM API (`API` for 1.2, `API_1484_11` for 2004). Use an existing open-source runtime such as **scorm-again** rather than writing one.
  - Persist CMI data (`lesson_status`, `score`, `suspend_data`, `session_time`) per attempt via a commit endpoint; resume support.
  - Guard against zip-slip, oversized and malicious archives.
- Quizzes (question bank, randomisation, pass mark, attempts), gamification (points, badges, leaderboards; fits Hwalima's gamification strength), certificates auto-issued as PDF.
- Optional later: xAPI/cmi5.

### 7.15 Fleet Management (Module 3)

- Vehicles: registration, VIN, make/model, type (bus, truck, LDV, equipment), acquisition cost, ownership company (subsidiary), status, odometer/hour-meter, assigned driver, location/department, **linked fixed asset**.
- Documents with **expiry alerts**: licence/ZINARA, insurance, fitness, route authority/operator licence, road permits, driver licences, defensive-driving certificates.
- Drivers (link to employee), assignments history, vehicle checks/inspections (digital checklists with photos), incident/accident reports.
- Fuel logs (fuel card, bowser, receipts) with consumption analytics and anomaly flags; odometer logs.
- Maintenance: schedules (km/time/hours), service history, work orders, parts (from Inventory), external vendors (Purchase), cost per vehicle; downtime tracking.
- Trips/bookings: pool vehicle requests (requisition type), trip sheets, passenger/route logs for buses.
- Costs & reporting: TCO, cost per km, fuel efficiency, utilisation, renewals due, depreciation (Accounting).
- Optional telematics/GPS integration via adapter interface later.

### 7.16 Point of Sale: Talen Vision Food Court (Module 4)

- **Offline-first PWA** (IndexedDB queue + background sync). Power and connectivity can fail; sales must never be blocked.
- Menu: categories, items, modifiers/variants (size, extras), combos, price lists/happy hour, **recipes (BOM)** so each sale deducts ingredients from Inventory, allergens, availability toggles.
- Restaurant features: floor/table plan, open tabs, split/merge bills, course firing, notes, **Kitchen Display / printed kitchen tickets** per station, order types (dine-in, takeaway, delivery), tips.
- Payments: cash, card/swipe, mobile money (EcoCash/OneMoney via provider adapters), split payments, multi-currency tender with change in a chosen currency, refunds/voids requiring manager PIN.
- Sessions: open/close shifts per cashier with cash counts, X and Z reports, cash-in/out, discrepancies.
- Receipts: thermal printing (ESC/POS), branded receipt for **Talen Vision**, QR/e-receipt. Fiscal device hook for ZIMRA compliance (verify requirements).
- Back-office: sales by item/hour/cashier, wastage, theoretical vs actual stock usage, daily sales auto-posting to Accounting (summary journal per session).
- Roles: cashier, waiter, kitchen, supervisor, manager with PIN login; hardware: receipt printer, cash drawer, barcode scanner, customer display.
- Employee meals/discounts linked to HR, staff tabs deductible via payroll (optional).

---

## 8. Data Conventions

- Table naming: `module_entity` snake_case plural, e.g. `inv_stock_moves`, `acc_journal_entries`, `hr_employees`, `pos_orders`. (Prefix per module avoids collisions with the existing schema.)
- Every table: `id`, `company_id`, timestamps, `created_by`, `updated_by`, soft deletes where deletion is allowed. Financial and stock records are never hard-deleted.
- Foreign keys with explicit `onDelete` behaviour; indexes on `company_id` + the common filter columns.
- Status columns as backed enums with a transition map (`canTransitionTo()`), enforced in the service layer.
- Polymorphic `attachments`, `notes/comments`, `approvals`, `activity` shared across modules.
- Decimal/money rules per Section 2. Quantities `DECIMAL(18,4)`.
- MySQL: InnoDB, `utf8mb4`, use transactions and `lockForUpdate()` for sequences and stock/ledger postings.

---

## 9. Cross-Module Integration Map

| Event | Producer | Consumer / Result |
|-------|----------|-------------------|
| Requisition approved | Requisitions | Creates RFQ/PO, stock issue, or payment bill |
| Goods received | Inventory | Valuation layer → Accounting journal (stock vs GRNI) |
| Vendor bill posted | Purchase/Invoicing | Accounting payable entry, three-way match |
| Sales delivery validated | Inventory | COGS journal |
| Invoice posted / paid | Invoicing | Receivable entry, reconciliation |
| POS session closed | POS | Sales/tax/payment journal, ingredient stock deduction |
| Payroll run approved | Payroll | Payroll journal, bank file, payslips |
| Leave approved | HRM Leave | Attendance + payroll adjustments |
| Hire completed | ATS | Employee record, onboarding checklist, e-learning enrolment |
| Employee exit | HRM | Disable access, final pay, asset/fleet return tasks |
| Vehicle service done | Fleet | Parts issued from Inventory, cost to Accounting |
| Sales order confirmed | Sales | Optional project creation in Projects module |

Implement these with Laravel **Events + Listeners (queued)** so modules stay decoupled.

---

## 10. Security, Compliance & Audit

- Role-based access per company; separate permissions for view/create/edit/approve/post/export on each resource. Segregation of duties (creator cannot approve own document, payroll preparer ≠ approver).
- 2FA for finance, payroll and admin roles (owners and the super admin done 14 Dec 2026). Password policy, session timeout, login audit, IP restrictions for sensitive modules if needed.
- Encrypt sensitive HR/payroll fields; protect file downloads with signed, authorised URLs; never expose files via public storage paths.
- Full activity log with who/what/when/old/new values; immutable accounting and payroll history.
- Backups: nightly DB + files offsite, tested restore. Staging environment that mirrors production.
- Data protection: retention policies for applicant data, consent capture, access logs on HR records. Check the Zimbabwe Cyber and Data Protection Act requirements.
- Rate limiting and validation on all public endpoints (careers API, biometric endpoints, POS API).

---

## 11. Quality Gates (per module)

- [ ] Plan approved before coding
- [ ] Migrations reversible and tested on a copy of production data
- [ ] Factories + seeders + realistic demo data for 3 subsidiaries
- [ ] Policies and permission tests (cross-company isolation proven)
- [ ] Service-level unit tests and feature tests for key flows
- [ ] Branded PDF verified for each subsidiary
- [ ] Audit log verified
- [ ] N+1 queries checked (Debugbar/Telescope), indexes added
- [ ] User guide page (short) added to `/docs`
- [ ] Code formatted (Pint) and static analysis clean (Larastan)

---

## 12. Prompt Library (reusable templates)

### 12.1 Start a module

```
Read #file:TRUKUMB_ERP_BLUEPRINT.md, section [X.Y] and sections 2, 3, 8, 9.
We are building the [MODULE NAME] module inside app/Modules/[Name].
Before coding, give me: tables (columns, types, indexes, FKs), models + relationships, enums, services/actions, events emitted/consumed, policies + permissions, routes, screens (list/create/edit/show/print), and the test plan.
Do not write code until I say "go".
```

### 12.2 Implement after approval

```
Go. Implement the approved plan for [MODULE] in small steps:
1) migrations + models + factories + seeders
2) services/actions with transactions
3) policies/permissions
4) controllers + form requests + resources
5) views matching the existing UI conventions
6) branded PDF templates using <x-document-layout>
7) Pest tests
After each step, list files changed and the command to verify it. Stop after step 3 and wait for my review.
```

### 12.3 Review / harden

```
Review the [MODULE] code against #file:TRUKUMB_ERP_BLUEPRINT.md sections 2, 8, 10, 11.
Check: company_id scoping on every query and relationship, missing policies, missing transactions, float money, hardcoded branding or rates, N+1 queries, missing indexes, untested edge cases, race conditions on sequences and stock.
Produce a prioritised list of problems with file/line references, then fix the critical ones.
```

### 12.4 Add a feature to an existing module

```
In the [MODULE] module, add [FEATURE]. First read the existing models/services/tests in this module and follow the same patterns. Show the plan and any migration impact, then implement with tests. Do not change unrelated files.
```

### 12.5 Data import / go-live

```
Create an import tool (queued, with validation report and dry-run mode) for [employees | products | opening stock | chart of accounts | opening balances | customers | vendors] from Excel/CSV per subsidiary. Provide downloadable templates, row-level error reporting, idempotent re-runs, and an audit record of each import batch.
```

---

## 13. Subsidiary Onboarding Checklist

For each subsidiary, collect before go-live:

- [ ] Legal name, trading name, registration no., TIN/BP no., VAT no.
- [ ] Logo (SVG/PNG, light and dark), brand colors (hex), letterhead footer, addresses, contacts
- [ ] Signatories: name, title, signature image, which documents/approval levels they sign
- [ ] Bank accounts, currencies, fiscal year start, tax settings
- [ ] Chart of accounts (use group template + adjustments), opening balances
- [ ] Departments, positions, cost centers, employees, leave policies, shifts, public holidays
- [ ] Warehouses/stores, products, vendors, customers
- [ ] Approval matrices (who approves what, up to what amount)
- [ ] Vehicles and drivers (where relevant)
- [ ] Biometric devices and network access (where relevant)

---

## 14. Progress Tracker

_Last reviewed: 17 December 2026. 512 automated tests pass._

Legend: `[x]` done and in use · `[~]` partly built (see the note) · `[ ]` not started

- [x] **Phase 0: Audit and structure.** Modular monolith under `app/Modules/*`, Laravel 12 + Inertia React + Pest.
- [x] **Phase 1: Core**
  - [x] Companies (subsidiaries), company switcher, `BelongsToCompany` scope, company members and ERP roles
  - [x] Branding and signatories. Every PDF uses the company's logo, colours and details (uploaded letterheads retired)
  - [x] Currencies and exchange rates
  - [x] Per-company document sequences
  - [x] Audit log of financial, HR and approval actions
  - [x] Approval engine: workflows, steps, amount rules, delegation, "My approvals"
  - [x] Drawn approval maps (offices joined by approve, send-back and forward lines), CEO / Director role, Decision desk across companies, and `erp:workflow-import` for loading real offices and people on the server (1 Dec 2026)
  - [x] Requisition types per company (add, rename, hide, order) and an approval workflow per requisition type (1 Dec 2026)
  - [x] `DocumentRenderer` and shared branded report and document layouts
  - [x] SLA escalation of overdue approvals: hourly job alerts the approvers once per step and tells the company owner(s) who it is waiting on (7 Dec 2026)
- [x] **Phase 2: Requisitions & approvals.** Requisitions, budget checks, project link, PDF, reports, conversion to RFQ and store issue
- [x] **Phase 3: Inventory + Purchase**
  - [x] Units, categories, products (CRUD, import and export), warehouses, locations
  - [x] Stock moves (receipts, issues, transfers), on-hand quantities, stock reports (CSV and PDF)
  - [x] RFQ → quotations → purchase orders → receipts → vendor bills (three-way match) → payments
  - [x] Blanket orders, landed costs, purchase returns, vendor evaluations, vendor price lists
  - [x] Vendor directory: search as you type, add, edit, deactivate, delete if unused, vendor page, PDF list
  - [x] Stock valuation at moving average cost, with journals for stock, GRNI and COGS (30 Nov 2026; FIFO products are valued at average for now)
  - [ ] Reorder rules (min/max) and suggested RFQs; lot and expiry tracking
  - [x] Branded purchase order PDF, emailed to the vendor
- [~] **Phase 4: Accounting + Invoicing + Sales**
  - [x] Chart of accounts, journals, fiscal years and periods with locking
  - [x] Journal posting (balanced, immutable, reversal), trial balance, general ledger, profit & loss, CSV and PDF exports
  - [x] Invoicing: invoices, credit notes, payments, recurring invoices, payment terms, customer statements, payment reminders, branded PDFs, fiscal-device hook
  - [x] Invoices, credit notes and payments post to the ledger; vendor bills and payments post to the ledger
  - [x] Banking: bank accounts, statement import (with undo), statements, inter-company transfers, fund requests with approval, dashboard
  - [x] Banking SMS alerts (Omniflex) to the CEO and finance manager for statement lines, transfers and fund requests, with the new balance
  - [x] SMS delivery reports (Omniflex webhook, signed) and the Omniflex credit balance on the SMS Alerts page
  - [x] SMS message heading (who the alert is from) set on the SMS Alerts page
  - [x] Add account refuses a repeat of an account the company already has (2 Dec 2026)
  - [x] Banking permissions split: opening accounts and correcting the record need their own permissions; imports cannot create companies without company-create rights (2 Dec 2026)
  - [x] Group approval maps: draw a map once, use it in other companies as linked copies and send later changes to them (2 Dec 2026)
  - [x] Requisition form: GL account and budget line removed from each line (2 Dec 2026)
  - [x] Requisition register filters, PDF/CSV export with totals, print at any stage, personal signatures (2 Dec 2026)
  - [x] Quotes / invoices / receipts overview, numbered branded receipts, receipts list, quotation date filter (2 Dec 2026)
  - [x] Type a new customer on an invoice or quotation (saved for next time); invoice lines from products or typed freely (2 Dec 2026)
  - [x] Requisition form without cost center, currency or line description; company currency used (2 Dec 2026)
  - [x] Company currency used across company forms (no pickers); quotation lines pick a product or type freely (2 Dec 2026)
  - [x] Two decimal places across pages; approvers see requisition items; requisition form and page redesigned (2 Dec 2026)
  - [x] Approval journey page; approvers in the chain edit requisitions, only the requester deletes, never once approved (2 Dec 2026)
  - [x] Requester edits a requisition while in approval; language selector removed, English only (2 Dec 2026)
  - [x] Banking SMS alerts in one formal, consistent format (2 Dec 2026)
  - [x] Approval emails when it is your turn, outcome emails to the requester, 07:00 weekday summary with overdue items (2 Dec 2026)
  - [x] Collapsible sidebar groups, tidy phone header, signatories page redesign (2 Dec 2026)
  - [x] Media library visible to every active member of the company (3 Dec 2026)
  - [x] Scheduled jobs: recurring invoices raised daily as drafts, overdue payment reminders at 7, 14 and 30 days, hourly approval escalation to approvers and owners (7 Dec 2026)
  - [x] Separation of duties: whoever prepared a document never decides on it in approval (requisitions, bills, payments, pay runs, purchase documents), and does not post their own vendor payment unless no one else can (7 Dec 2026)
  - [x] Cash flow statement on Financial Reports: cash in and out by operating, investing and financing activity for any date range, with CSV and PDF (7 Dec 2026)
  - [x] Project finance: a project on ledger lines, vendor bills, invoices and fund requests; project budgets; a project profitability report; "Bill this project" from approved billable hours (8 Dec 2026)
  - [x] Fixed asset register with categories, monthly straight-line or reducing-balance depreciation posted to the ledger, and sale or write-off with the gain or loss (8 Dec 2026)
  - [x] Old workspace project invoices read-only, their online payment gateways switched off, and a project picker on hand-made invoices (8 Dec 2026)
  - [x] Leave calendar clash and minimum-staffing warnings (also shown to the approver), and employees confirming they have read their job description (8 Dec 2026)
  - [x] Products priced per metre entered as pieces × length, colour per sales line, and a JSON product import command (8 Dec 2026)
  - [x] Shared projects calendar for everyone: owner-only edit and delete, payment reminders with amounts, colours, email reminders, and a printable period with amounts due (11 Dec 2026)
  - [x] Calendar under Workspace Tools with a redesigned, animated, phone-friendly page (11 Dec 2026)
  - [x] Refused requisition submits show their reason, and a type without a workflow is named (11 Dec 2026)
  - [x] Repeating calendar events and payment reminders, each repeat paid and reminded on its own (11 Dec 2026)
  - [x] Approval map changes reach documents already waiting at an office of the same name (11 Dec 2026)
  - [x] Approvers further along and approval admins can open a waiting approval (11 Dec 2026)
  - [x] Older versions of an approval map folded under the one in use (11 Dec 2026)
  - [x] Approval page explains when your own request needs another approver (11 Dec 2026)
  - [x] Requisition form simplified and made phone-friendly; department, required-by and required justification dropped (11 Dec 2026)
  - [x] Task board: Blocked column removed, columns fit the screen, stage picker on each card; bugs and project budgets removed (14 Dec 2026)
  - [x] Calendar no longer refused to company roles without project management (14 Dec 2026)
  - [x] Milestone report PDF reworked; screen and PDF figures agree (14 Dec 2026)
  - [x] Hours and time tracking removed from projects and project reports; HR timesheets kept (14 Dec 2026)
  - [x] Milestone report: AI look back and two-week plan, on screen and in the PDF (14 Dec 2026)
  - [x] Income calendar: income entries with amounts received per date, payment priorities, and what-to-pay suggestions; repeats every n days (14 Dec 2026)
  - [x] Totals on the calendar PDF and print exports (14 Dec 2026)
  - [x] Automatic nightly off-server backups with smart keep and a weekly restore check (14 Dec 2026)
  - [x] Error monitoring: errors kept and counted, new ones emailed at once, a morning digest (14 Dec 2026)
  - [x] Background queue worker from cron; approval, fund-request and invoice emails sent in the background (14 Dec 2026)
  - [x] Two-factor sign-in with an authenticator app, required for owners and the super admin (14 Dec 2026)
  - [x] Low stock on the ERP home, from a reorder level per product (14 Dec 2026)
  - [x] Clean up records: merge duplicate vendors and customers, and a list of odd records to check (14 Dec 2026)
  - [x] Accounting split into overview, journal entries, chart of accounts, journals and fiscal years pages (14 Dec 2026)
  - [x] Customer and invoice lists: status tabs, icon actions, PDF and Excel export; Excel on vendors (14 Dec 2026)
  - [x] Wages owed: amounts owed less payments as funds come in, per person, department and employer, with statements (16 Dec 2026)
  - [x] Salaries owed redesign, signed salary statements, payroll access for HR officers (16 Dec 2026)
  - [x] Salary statements signed by the HR manager and the owner from saved signatures; the register feeds the staff list (16 Dec 2026)
  - [x] Terminated list on Salaries owed: terminated staff still owed are paid from their own list (16 Dec 2026)
  - [x] Salaries owed: select one, many or all people to terminate or move back; edit or remove any statement line (16 Dec 2026)
  - [x] Salaries owed: a deleted employee record is restored when the register person is re-added (16 Dec 2026)
  - [x] Salaries owed: approved pay runs add net pay; payments post to the books from a cash or bank account (16 Dec 2026)
  - [x] Salaries owed: pay selected people at once; register checked against Net salaries payable (17 Dec 2026)
  - [x] Creditors register: groups, payments, instalment plans and arrears, spreadsheet import (17 Dec 2026)
  - [x] Grades and flat monthly pay rates from a spreadsheet, with name matching and new contracts where missing (17 Dec 2026)
  - [x] Sales: leads, opportunities, quotations with approval, sales orders, delivery from stock, invoice from what was delivered
    - [x] Quotations: list with search and status tabs, multi-line quotation form with live totals, quotation page, branded PDF, email to the customer
    - [x] Quotation actions: edit a draft, duplicate, cancel (withdraws a pending approval), delete (only quotations with no approval or order history), with buttons on the list and the quotation page
    - [x] Sales orders: list with search, status tabs and delivered/invoiced progress; order page with lines, deliveries and invoices; cancel and delete untouched orders
    - [x] Delivery from stock: deliver all or part of each goods line from a chosen store (and lot), stock is issued to the Customers location, the order shows part delivered or delivered
    - [x] Invoice from the order: bills goods up to what was delivered plus service lines, minus what is already invoiced; several invoices per order are linked to it
    - [x] Leads and opportunities pages: search, status tabs, add and edit in a dialog, qualify / lost / reopen, make an opportunity from a lead, won / lost with pipeline totals, quote from an opportunity
    - [x] Cancelling an invoice raised from an order gives its quantities back to the order, so they can be invoiced again
    - [x] Delivery note PDF for every delivery (and a return note for every return), with signature lines
    - [x] Returns from the customer: goods go back into a chosen store, the order counts them as not delivered and reopens for delivery
    - [x] A credit note against an order invoice gives back the credited quantities: goods only as far as they came back, services in full; price allowances change nothing (7 Dec 2026)
  - [x] Balance sheet, aged receivables and aged payables (Financial Reports page, CSV and branded PDF)
  - [x] Cash flow statement (7 Dec 2026)
  - [ ] Bank reconciliation (built 22 Nov 2026, removed from banking 30 Nov 2026 at the owner's request; its tables remain)
  - [ ] Tax table with effective dates, and a VAT report (confirm ZIMRA rules first)
  - [x] Fixed assets and depreciation (8 Dec 2026)
  - [ ] Group consolidation with inter-company eliminations
- [x] **Data import (go-live tooling).** Odoo imports with dry run, row report and undo: products, product variants, contacts (customers and vendors), employees, customer invoices
- [~] **Phase 5: HRM core**
  - [x] Employees (import, export to Excel/CSV/PDF), departments, positions, grades, cost centres, transfers
  - [x] Contracts and contract templates, disciplinary cases with documents and appeals
  - [x] Leave types, balances ledger, requests with approval, public holidays, self-service requests
  - [x] Job descriptions screen: versions per position (draft, published, archived), publish, new version, PDF (1 Dec 2026)
  - [x] Leave calendar: team month/week view, department filter, public holidays, who is away today, PDF export (1 Dec 2026)
  - [x] Document expiry and contract renewal alerts: daily scheduled job, in-app and email (1 Dec 2026)
  - [x] Timesheets under People & HR → Time & Attendance: weekly timesheet per employee (project/task or non-project activity, billable flag, approved leave and holidays shown), approval by the line manager or a timesheet approver, team list, hours report by person and by project (1 Dec 2026)
  - [x] Each company linked to its project workspace (Settings → Company details) so timesheets and requisitions list its projects (1 Dec 2026)
- [~] **Phase 6: Attendance (biometrics) + Payroll.** Still needs the tax rates signed off by Finance and a first live pay run
  - [x] Biometric clock-in / clock-out attendance per company (ZKTeco push terminals, shifts, day board, report, HR fixes) replaces weekly timesheets (2 Dec 2026)
  - [x] Payroll groundwork: monthly pay runs per currency, fixed or attendance pay, editable PAYE/NSSA/AIDS/ZIMDEF/NEC tables, approval, journal posting, PDF payslips (3 Dec 2026)
  - [x] Automatic, unchangeable clock IDs per company for new and existing staff (3 Dec 2026)
  - [x] "Make employee" from Company users; staff names and clock IDs sent to the clock terminals automatically (7 Dec 2026)
- [ ] **Phase 7: Performance + ATS + E-learning (SCORM)**
- [ ] **Phase 8: Fleet**
- [ ] **Phase 9: POS (Talen Vision food court)**
- [ ] **Phase 10: Group reporting, hardening, migration, go-live**

---

## 15. What's next (recommended order)

These are ordered so each step builds on the one before it and finishes work that is already half there.

1. ~~**Close Phase 4 accounting reports.**~~ Balance sheet, aged receivables and aged payables are done (22 Nov 2026); the cash flow statement followed on 7 Dec 2026.
2. **Bank reconciliation.** Removed from banking on 30 Nov 2026 at the owner's request (tables kept). It was built on 22 Nov 2026: Banking → Reconcile suggests the recorded payment for each statement line, matches several payments to one line, explains bank charges and interest, and auto-matches the certain ones. Next step for it: link each bank account to its ledger account so the books balance can be compared with the statement balance.
3. **Sales screen rebuild.** Bring Sales up to the standard of Invoicing and Purchase: list pages with search, multi-line quotations, a quotation PDF, send to customer, and order → delivery → invoice.
   - ~~Part 1: quotations.~~ Done (22 Nov 2026): Sales → Quotations lists every quotation with search and status tabs; New quotation takes any number of lines (product, description, quantity, price, discount, tax) with live totals, notes and terms; each quotation has its own page with Submit for approval, Create sales order, View PDF and Email to customer.
   - ~~Quotation actions.~~ Done (22 Nov 2026): Edit (drafts only), Duplicate (a new draft with the same lines), Cancel (also withdraws an approval that is still waiting) and Delete (only quotations with no approval or order history; the rest are cancelled and kept). Buttons on every list row and on the quotation page.
   - ~~Part 2: orders, delivery, invoicing, leads and opportunities.~~ Done (23 Nov 2026): Sales → Sales Orders lists every order with what has been delivered and invoiced; each order has its own page with Submit for approval, Deliver (all or part, from a chosen store, stock taken out), Create invoice (goods up to what was delivered, plus services) and Cancel / Delete for untouched orders. Sales → Leads and Sales → Opportunities are list pages with search, status tabs and actions; the Sales overview shows what needs attention at each step.
   - ~~Still open: cancelling an invoice gives its quantities back; delivery note PDF; returns from the customer.~~ Done (27 Nov 2026). ~~Follow-up: a credit note against an order invoice reduces the order's invoiced quantities.~~ Done (7 Dec 2026). Sales is complete.
4. ~~**Purchase order PDF and email to the vendor.**~~ Done (22 Nov 2026): each approved order has View PDF and Email to vendor on the Purchase page. The email goes to the vendor's address (it can be changed before sending), carries the PDF, and replies go to the buyer who sent it.
5. ~~**Stock valuation.**~~ Done (30 Nov 2026): moving average cost per product, every stock move valued and posted (stock, goods received not invoiced, cost of goods sold), supplier bills clear goods received, and Inventory → Stock Valuation compares the stock with the books. Still open: true FIFO layers, and an opening journal for stock that moved before valuation began.
6. ~~**Finish HRM core.**~~ Done (1 Dec 2026): Organization → Job Descriptions, Leave → Leave Calendar, and a daily 07:00 alert to HR about documents about to expire and contracts ending within 30 days. The last two items from §7.8, conflict and minimum-staffing warnings on the calendar and employees acknowledging their job description, were done 8 Dec 2026.
7. **Project finance under Finance.** Timesheets moved to HR on 1 Dec 2026. Done 8 Dec 2026: (a) a project on ledger lines, vendor bills and fund requests; (b) "Bill this project" from approved billable hours; (c) project budgets against actuals; (d) a project profitability report. Also done 8 Dec 2026: (e) the old workspace project invoices are read-only and their payment gateways are switched off; (f) a project picker on hand-made invoices. Still to do: spread payroll labour cost onto projects. The old workspace Time Tracking screens stay until users have moved over.
8. **Phase 6 sign-off (needs you).** The clock terminal is confirmed as a ZKTeco SpeedFace M4 (ADMS push), and attendance and the payroll groundwork are built. Still needed: the payroll rules (PAYE, AIDS levy, NSSA, ZIMDEF, NEC) signed off by Finance, then a first live pay run.

---

## 16. Improvements to the existing system

Found while reviewing the code on 22 November 2026, most valuable first.

**Reliability and operations**
- ~~**Background jobs.**~~ Built 14 Dec 2026. The database queue now has a worker: the every-minute scheduler starts `queue:work --stop-when-empty --max-time=55 --tries=3` (no always-on process is needed on cPanel), and failed jobs older than 30 days are cleared nightly. Each job carries the company that queued it and runs inside it (`App\Support\Queue\CompanyAwareQueue`), since company records are only readable inside an active company. Moved to the queue: approval and fund-request emails (the in-app notice is still saved at once; only the email waits), and the invoice **Send** email, whose PDF is now built in the background and attached. A failed job is caught by error monitoring. Quotation and purchase-order emails stay immediate on purpose, so the person sending sees at once if the mail server refuses them. Still to do: imports and payroll PDFs.
- **Scheduler.** Started (1 Dec 2026): `routes/console.php` schedules the HR expiry alerts daily at 07:00 Zimbabwe time; the server cron entry running `php artisan schedule:run` every minute is in place. Added 7 Dec 2026: recurring invoices daily at 06:00 (drafts only), payment reminders weekdays at 08:00, approval escalation hourly. Still to schedule: task due reminders.
- ~~**Automatic backups.**~~ Built 14 Dec 2026. Every night at 01:30 (Harare) `backup:run` dumps the database (mysqldump when the host allows it, otherwise from PHP), zips it with `storage/app/public` and `storage/app/private`, and sends the zip to a private S3-compatible bucket (Cloudflare R2 or Backblaze B2). Smart keep prunes old ones: every night for 14 days, one a week for 8 weeks, one a month for 12 months; the newest is always kept, and the newest one also stays on the server in `storage/app/backups`. Every Sunday at 04:00 `backup:verify` downloads the newest backup and checks it would restore (zip opens, dump complete, every table created, every file there). A failed backup or check emails `BACKUP_NOTIFY`. The test suite restores a dump into an empty database. Nothing runs until the bucket is set in `.env`:
  - `.env` on the server: `BACKUP_S3_KEY`, `BACKUP_S3_SECRET`, `BACKUP_S3_BUCKET`, `BACKUP_S3_ENDPOINT` (R2: `https://<account id>.r2.cloudflarestorage.com`; B2: `https://s3.<region>.backblazeb2.com` and `BACKUP_S3_REGION=<region>`), `BACKUP_NOTIFY=you@example.com`. Optional: `BACKUP_FOLDER` (default `erp`), `BACKUP_KEEP_DAILY/WEEKLY/MONTHLY`, `BACKUP_KEEP_LOCAL` (default 1).
  - Commands: `php artisan backup:run`, `php artisan backup:list`, `php artisan backup:list --download=erp/backup-….zip` (copies it to `storage/app/backups`), `php artisan backup:verify [path]`.
  - Restore: download the zip (`backup:list --download=…` or from the bucket), unzip it, import `database.sql` into an empty database with phpMyAdmin or `mysql -u USER -p DBNAME < database.sql`, copy `files/public/*` to `storage/app/public` and `files/private/*` to `storage/app/private`, then `php artisan optimize:clear`. The zip does not hold `.env`: keep a copy of the server's `.env` (above all `APP_KEY`, which decrypts encrypted fields) somewhere safe off the server.
  - Still to do: restore one real backup into a spare database on the server once, to prove it end to end.
- ~~**Error monitoring.**~~ Built 14 Dec 2026. Every unexpected error (not 404s, validation or sign-in failures) is kept in `error_reports`, one row per error and place with a count, who hit it and where (page or command, without the query string). A new error, or one marked fixed that comes back, is emailed at once to `ERROR_NOTIFY` (falls back to `BACKUP_NOTIFY`), at most `ERROR_MAX_ALERTS_PER_HOUR` (10) an hour; `errors:digest` at 07:30 (Harare) emails the last day's open errors, most frequent first, and sends nothing on a clean day. Errors not seen for `ERROR_KEEP_DAYS` (90) are deleted. On the server: `php artisan errors:list` (open errors), `--show=ID` (full trace), `--resolve=ID` or `--resolve=all` (mark fixed). Recording never breaks error handling: if the database is down it still emails once an hour per error. The log file now rotates daily and keeps 14 days (`LOG_DAILY_DAYS`). Turn it off with `ERROR_MONITORING=false`.

**Security**
- ~~**Two-factor sign-in**~~ Built 14 Dec 2026 for **company owners and the super admin** (required); anyone else may switch it on under Profile, *Two-factor sign-in*. Finance and HR roles are still to decide. It uses an authenticator app (Google or Microsoft Authenticator; RFC 6238 codes made in `App\Services\Auth\TwoFactorAuthenticator`, no extra package; the QR code is drawn in the browser). Setup: *Set up two-factor sign-in*, scan the QR code (or type the key), enter a code to confirm, then save the 8 one-time recovery codes shown once. Sign-in: after the password, `/two-factor-challenge` asks for the code (or a recovery code); 5 wrong codes lock it for 5 minutes, and the password step counts for 10 minutes. A code is accepted once only, and the one either side of now is allowed for phone clock drift. `EnsureTwoFactor` checks every signed-in request, so a session that skipped the code (remember-me cookie, invitation, payment return) is sent to the code screen, and an owner without it can only reach the setup page or sign out. Secrets and recovery codes are stored encrypted with `APP_KEY`. Owners cannot switch it off; others can with their password; recovery codes can be renewed with the password. Lost phone and codes: `php artisan two-factor:reset email@...` on the server. Emergency: `TWO_FACTOR_ENFORCE=false` in `.env` lifts the requirement (people who set it up still need their code). The old unused `google2fa_*` columns are left as they were.
- ~~**Separation of duties.**~~ Done (7 Dec 2026) for approvals and vendor payments. Still open: manual journal entries post at once, so a second person checking them needs a draft-and-approve step first.
- **Protected file downloads.** Serve HR and finance attachments only through authorised, expiring links.

**Usability**
- **Consistent list pages.** Search as you type is now on every list. Customers, invoices, vendors, journal entries and the chart of accounts now share one kit (`list-tools.tsx` plus `ListExporter`): tabs for status with counts, icon actions, a PDF and Excel export of what is filtered, and readable dates. Next, the same for credit notes, receipts, products, purchase orders, sales and the HR lists.
- ~~**Accounting screens.**~~ Split 14 Dec 2026. `/erp/accounting` is now an overview: totals, links to each page, the latest entries, and the trial balance, profit and loss and general ledger. **Journal entries** (`/erp/accounting/entries`) is a list with tabs (All, Posted, Reversed, Reversals), search, journal and date filters, and PDF and Excel export. Each entry has its own page with its lines, where it came from, and a dated *Post reversal*. *New entry* is its own page and shows whether debits equal credits before posting. **Chart of accounts** (`/erp/accounting/accounts`) lists accounts with their balance (normal side positive), tabs for active and inactive, a type filter, export, and view, edit and deactivate buttons. An account's page shows its sub-accounts and latest postings. The edit page fixes the type once the account has postings or sub-accounts, and refuses a parent that is one of its own sub-accounts. **Journals** and **Fiscal years** have their own pages, and a journal can now be deactivated. Invoice and credit-note "Journal" links open the entry itself. The PDF and Excel export is shared (`App\Modules\Core\Services\ListExporter`, `resources/js/components/erp/list-tools.tsx`) so the other lists can use it.
- ~~**Dashboard.**~~ Done. The ERP home shows cash in the bank, owed by customers, owed to vendors and pending work by role (30 Nov 2026), and low stock (14 Dec 2026): each product has an optional *Reorder level* (product form, *Stock* card); when the quantity on hand in the company's own stores is at or below it, the product counts as low. The *Low stock* tile (Procurement & Stores, for anyone who can see inventory) shows how many, out of how many products are watched, and opens the products list filtered to *Low stock*, where each such row says "Low · reorder at n". Services and inactive products are never counted. Logic in `App\Modules\Inventory\Services\LowStockService`.
- ~~**Clean-up of imported data.**~~ Built 14 Dec 2026: *Clean up records* (button on Data import, and *Duplicates* on the vendor list; `/erp/data-import/cleanup`), for vendors (needs `erp.purchase.manage`) and customers (needs `erp.invoicing.manage`). **Possible duplicates** groups records with the same name once legal endings and punctuation are ignored ("Sample Hardware (Pvt) Ltd" = "SAMPLE HARDWARE"), the same tax number, or the same email, with how many documents use each; the most used is offered as the one to keep. Merging moves every document that points at the others to the one kept (the links are read from the database's foreign keys, so new tables are covered), points import ids at it so a re-import updates it, fills its empty contact details from the others, then deletes them; a vendor's monthly ratings for the merged ones are dropped and rebuilt by Refresh. A merge that would put two of the same vendor on one RFQ is refused and changes nothing. Each merge is in the audit log. **To check** lists placeholder names ("Test", "Cash", "N/A"), names that are numbers or emails, extra spaces, broken emails, and an email shared with a differently named record. Logic in `App\Modules\DataImport\Services\RecordCleanupService`.

**Code health**
- **TypeScript errors.** About 2,175 old type errors (mostly in the older project pages) hide new mistakes. Fix them a folder at a time, starting with the ERP pages.
- **Remove leftovers**, for example `InventoryProductImportExportController.php.bak`.
- **Flaky test fixed.** The banking duplicate-import test rebuilt its spreadsheet and sometimes got a different file; it now builds it once.

---

## 17. Open questions (decide early)

1. ~~Frontend stack~~ **Decided:** Inertia + React + TypeScript, Tailwind.
2. ~~Hosting~~ **Decided:** cPanel shared hosting with LiteSpeed and MySQL; deploy by `git pull` with the built assets committed. Cron jobs are available (confirmed 1 Dec 2026); a queue worker runs from the scheduler cron (14 Dec 2026).
3. ~~**Biometric device brand/model.**~~ Answered: ZKTeco SpeedFace M4, pushing to the server over ADMS. Still open: the network layout between sites and the server.
4. **Currency policy**: USD and ZWG are in use. Still to confirm: the reporting currency and where exchange rates come from.
5. **ZIMRA fiscalisation** requirements for invoicing and POS (devices/FDMS), confirmed with your accountant.
6. **Payroll rules** supplied and signed off by Finance/HR (do not infer them).
7. **Existing planning data**: which tables map to which company; are there users who span subsidiaries?
8. **Offline requirements** per site (POS definitely; others?).
9. **Mobile**: responsive web + PWA first; native apps later if needed.
10. **Build vs integrate**: Odoo is being replaced; imports exist for products, contacts, employees and invoices. Still to bring across: opening balances, chart of accounts, open vendor bills.

---

## 18. Change log

- **17 Dec 2026 — Grades and pay rates from a spreadsheet (Payroll → Staff pay → Grades and rates from a spreadsheet).** Reads a sheet laid out as a block per grade (a row with "Grade" and its number, a row with "Rate" and the monthly amount, then the names), plus one-word headings (for example Management, Students) whose people carry their own amount and, if given, their own grade name (for example Official). Header and Total rows are skipped. People are matched to active employees by name (either word order, then close spellings); names found more than once, or two rows landing on the same person, must be picked by hand, and any row can be re-pointed or left out in the preview. On confirm, grades are created or updated (numbered grades as G1, G2…; named groups above them; min and max set from the rates), each person is put on their grade and a fixed monthly salary in the company currency, and their active contract takes the new amount; people without an active contract get a permanent one from a chosen start date. Importing the same sheet again changes nothing. Audit `hrm.payroll.rates_imported` with before and after for each person. Needs payroll manage. 1 new test.

- **17 Dec 2026 — Creditors register (Accounting → Creditors).** One list of everyone the company owes, grouped as Service providers, Statutes / compliance, Projects and Loans (any other group name allowed), with Total owed, Total paid, Balance owing, Next due, status and notes, group subtotals and a grand total per currency; headline tiles (balance, owed, paid, overdue) and what falls due in the next 30 days. Unpaid supplier bills from Purchases can be shown beside them as a read-only group (a debt entered in both places would be counted twice). Each creditor has a statement of amounts owed and payments (add, correct, remove), an optional plan of equal monthly instalments (day kept, short months clamped, last one takes the rounding) with each instalment marked paid, part-paid, overdue, due soon or upcoming and the arrears worked out (payments go to the oldest instalment first), terms, a project, and a link to a Purchases supplier. Import from a spreadsheet: header row with Creditor Name and Total Owed, groups from a Group column or heading rows, Total rows skipped, Instalments + First instalment due columns or an Instalments sheet, and a Payments sheet for dated payments; preview with warnings, then confirm; re-importing replaces what the last import recorded and keeps lines typed by hand. PDF and Excel exports of the list and of each statement. Viewing needs Accounting view, changes need Accounting manage. Not posted to the books yet. Tables `accounting_creditors`, `accounting_creditor_entries`, `accounting_creditor_instalments`. Audit `accounting.creditors.*`. 3 new tests.

- **17 Dec 2026 — Pay many people at once; register checked against the books.** On Salaries owed, people managing salaries can tick people (or all matching) and press **Pay**: everything each is still owed, or the same amount each (never more than owed), with date, reference and, for Finance, the cash or bank account (each payment posted Dr Net salaries payable, Cr that account). People owed nothing are skipped. Audit `hrm.wages.paid_together`. A card above the list compares Still owed with the Net salaries payable balance in the books and explains the gap (owed not through payroll, approved runs not posted, payments without an account); anything left is shown as unexplained. `WagePayrollService::booksCheck`, route `erp.hrm.wages.pay`. 1 new test.

- **16 Dec 2026 — Salaries owed joined to payroll and the books.** When a pay run is approved, each payslip's net pay goes onto Salaries owed as an owed line (source `payroll`, reference = run number, dated the period end, "Nov 2026" style period). It runs once per payslip (`hrm_wage_entries.payslip_id`, unique), makes a register line for employees who have none (surname first, code = employee number) and skips runs not in the company currency. Payments on a person's statement can be posted to the books: Finance picks the cash or bank account it came from and the app posts Dr Net salaries payable, Cr that account through the bank journal (`paid_from_account_id`, `journal_entry_id`). Correcting the amount, date or account of a posted payment reverses the old entry and posts the new one; removing it posts a reversing entry. Posted lines show "In the books · journal no." and payroll lines "From payroll". `WagePayrollService`; migration `2026_12_16_000004`. 2 new tests.

- **16 Dec 2026 — Payroll works in the company's currency.** The tax table and rate forms on Payroll setup, and the new pay run form, offer the company's default currency first (and preselected), plus only other currencies already on active contracts or earlier pay runs, instead of every currency in the system. Test extended.

- **16 Dec 2026 — Payroll setup: missing rates only for the currencies in use.** The "Pay runs cannot be approved until Finance enters" notice listed the tax table and statutory rates for every currency in the system when a company had no active contracts. It now covers the currencies on active contracts and earlier pay runs, else the company's own currency. One new test.

- **16 Dec 2026 — Salaries owed: people whose employee record was deleted.** A person on the salaries register whose linked employee record was deleted from the staff list now counts as not on the staff list again, so the "Add them to employees" banner offers them and every import re-adds them. Re-adding restores that same employee record (same employee number) instead of creating a second one. Matching register people to employees also no longer considers deleted employee records. Test extended.

- **16 Dec 2026 — Salaries owed: select, terminate, and correct any line.** People on the Salaries owed list can be ticked one at a time, a whole page at once, or everyone matching the filters across all pages. On the Current staff list the selection can be terminated (date and optional reason), which terminates their employee records the same way the HR employee page does and moves them to the Terminated list; anyone not yet on the staff list is added first. On the Terminated list the selection can be moved back to current staff, which undoes the termination and keeps the hire date. Both need payroll management plus the employee terminate permission. Every line on a person's statement can now be edited (type, date, amount, period, reference, notes) or removed, including lines brought in from a spreadsheet; those carry a reminder that importing the spreadsheet again restores what it says. Edits and removals are written to the audit log with the before and after values. Two new tests.

- **16 Dec 2026 — Salaries owed: a terminated list.** The Salaries owed page has two lists, Current staff and Terminated, each with its head count and what is still owed. A person moves to the Terminated list when their linked employee record is terminated (people not yet linked stay on Current staff). The Terminated list has everything the current one has: the same tiles, payment rounds, employer cards, department bars, views, filters, sort and exports (titled "Salaries owed to terminated staff"). Payments are recorded on a terminated person's statement as before; it shows when they were terminated, and department or employer statements opened from a list cover only that list. One new test.

- **16 Dec 2026 — Salary statement signers; the salaries register feeds the staff list.** "Compiled by" is now the company's HR manager (a member with the HR Manager role; whoever prints it when there is none). "Authorised by" is the owner. Each signer's signature comes from Company signatories, else the signature they saved on their own profile; their title from their signatory record, else the job (position) on their employee record, else their company role, else "Human Resources Manager" or "Owner". Everyone on the salaries-owed register is linked to an employee record (new column hrm_wage_accounts.employee_id): matched by employee number (the register's code) or by name in either word order, otherwise added as an employee. The register writes names surname first, so that is how they are split; the hire date is the first month owed. Departments come from the payments sheets and are created when missing; people brought in from the amounts-owed sheet (which has no departments) are placed when the payments come in. This runs after every import, and an "Add them to employees" banner on the Salaries owed page covers anyone left (needs payroll and employee management access). One new test.

- **16 Dec 2026 — Salaries owed: redesign, signed statements, HR officers run payroll.** "Wages owed" now reads "Salaries owed" throughout, at /erp/hrm/salaries (the old /wages address redirects). The page opens with what is still owed and a paid-versus-owed bar, then tiles (owed, paid, people still owed, paid in full), a chart of the latest payment rounds (hover for the amount and people), employer cards that filter the list, and departments as paid-versus-owed bars linking to their statements. People sort by most owed, most paid, paid most recently or name, each with a paid-so-far bar; departments and employers show as cards. The PDF is now a "Salary statement" and ends with three sign-off boxes: compiled by the person printing it (with their saved signature, if any, and the date), acknowledged by the employee (name printed, space to sign and date; blank name on department and employer statements), and authorised by the company owner with their saved signature. The HR Officer role gains payroll view and manage in every company (a data migration updates existing companies); posting payroll to the books stays with Finance. One new test.

- **16 Dec 2026 — Wages owed: what is new since the last import.** When HR sends an updated payments workbook, the import preview now compares it with the last import, person by person and sheet by sheet, by date and amount. It shows how many payments are new and their total and dates, which earlier payments are no longer on the sheet as they were (a corrected date or amount shows as one dropped and one new), and people whose line has gone. A "New or changed" tab lists just those names.

- **16 Dec 2026 — Wages owed.** A new page under Human Resources → Payroll for paying wages as money comes in. Import the salary workbook (one row per person, one column per month; tick the employers to bring in) to set what each person is owed, then the payments workbook (one sheet per department, one column per payment date, including ranges like "13 - 24 Aug"). Before saving, HR checks each payment name's match (exact, swapped word order, or close spelling), can leave a name out, and sees where the sheet's own total disagrees with its cells and which columns have amounts under no date heading. The page shows what is owed, paid and still owed per person, department or employer, each with a statement and running balance, in PDF and Excel. Payments and extra amounts owed can also be recorded by hand on a person's statement. Re-importing replaces the earlier import; hand-recorded lines stay. New tables `hrm_wage_accounts` and `hrm_wage_entries`. Six new tests.

- **14 Dec 2026 — Customer and invoice lists match the vendor list.** The customer list is now a table with Active, Inactive and All tabs, what each customer owes (open invoices less unused credit notes, in two queries rather than one per row), a red mark when they are over their credit limit, icon actions (view, edit, new invoice, deactivate, delete) and links to Import and Duplicates. "New invoice" opens with that customer already chosen. The invoice list gains status tabs with counts that follow the other filters, replacing the status drop-down. Customers and invoices export to PDF or Excel; the vendor list gains Excel next to its PDF. Five new tests.

- **14 Dec 2026 — Accounting pages.** The single long Accounting page is now an overview plus separate pages for journal entries (list, view, new), the chart of accounts (list, view, add, edit), journals and fiscal years. Lists export to PDF and Excel. Details in §16.
- **14 Dec 2026 — Clean up records.** New page to merge duplicate vendors and customers (same name ignoring Ltd/(Pvt)/punctuation, same tax number or same email) and to review odd records. Merging moves all their documents to the one kept and deletes the rest; it cannot be undone. Details in §16.
- **14 Dec 2026 — Low stock on the ERP home.** Products have an optional reorder level (new column `inventory_products.reorder_level`). A *Low stock* tile on the ERP home counts active stocked products at or below it and opens the products list filtered to them; the list has a *Low stock* filter and marks each low row. Run the migration on the server.
- **14 Dec 2026 — Two-factor sign-in.** Company owners and the super admin must now sign in with a password and a 6-digit code from an authenticator app; until they set it up they can only reach Profile, *Two-factor sign-in*, or sign out. Anyone else may switch it on there. Eight one-time recovery codes cover a lost phone; `two-factor:reset` clears it from the server. Every signed-in request is checked, so remember-me and other sign-in routes cannot skip the code. New columns `two_factor_secret`, `two_factor_recovery_codes` (both encrypted) and `two_factor_confirmed_at` on `users`. Details in §16.
- **14 Dec 2026 — Background jobs.** A queue worker now runs from the every-minute scheduler and stops when the queue is empty, so emails no longer hold up the page. Jobs run inside the company that queued them. Approval and fund-request emails go through the queue (the in-app notice still appears at once). Invoice **Send** was broken whenever the customer had an email address (customers cannot receive notifications, so it failed with an error); it now marks the invoice sent first, then a background job builds the PDF and emails it to the customer's address with the PDF attached (it was never attached before). Invoices that cannot be sent queue nothing. Before the first deploy, any jobs left waiting in the `jobs` table were checked so old emails do not go out in a burst.
- **14 Dec 2026 — Error monitoring.** Unexpected errors are now kept in a new `error_reports` table (one row per error and place, counted) instead of only the log file. A new error, or a fixed one that comes back, is emailed at once (capped at 10 an hour); `errors:digest` emails the last day's errors at 07:30 and clears ones not seen for 90 days; `errors:list` lists, shows and marks them fixed. The log file rotates daily (14 days kept). Details in §16.
- **14 Dec 2026 — Automatic off-server backups.** `backup:run` nightly at 01:30: database dump plus uploaded and private files in one zip, sent to a private S3-compatible bucket (new `backups` disk, `config/backup.php`), with smart keep (14 nightly, 8 weekly, 12 monthly) and the newest also kept on the server. `backup:verify` every Sunday at 04:00 proves the newest backup would restore; `backup:list` lists and downloads. Failures email `BACKUP_NOTIFY`. Both jobs only run once `BACKUP_S3_BUCKET` is set; run by hand without the bucket settings, `backup:run` names the missing `.env` keys instead of failing with a type error. Setup and restore steps are in §16.
- **14 Dec 2026 — Totals on the calendar PDFs.** The month PDF (*PDF* button) opens with a totals table per currency: payments paid, still due and in total (with the count), income received, and, where there is income, the income expected and income received minus payments. The printed period (*Print*) opens with *Totals for this period* (income received, payments, difference per currency, shortfalls in red); the payments table ends with total paid, total still due and total payments; the income table ends with total expected and total received and how many dates have an amount recorded.
- **14 Dec 2026 — Gold income programme on the calendar.** `php artisan calendar:add-gold-income {email}` adds the mine's recovery programme as repeating income owned by that person, in their current workspace: *Free gold smelt* every 2 days and *CIP Elution A (Tank 2)* every 10 days from 10 Dec 2026, and *CIP Elution B (Tanks 3, 4 & 5)* every 10 days from 15 Dec 2026 (the revised programme). No end date and no amounts; amounts are recorded on the day. `--from`, `--currency` and `--dry-run` are available; running it again skips entries already there.
- **14 Dec 2026 — Income calendar that suggests what to pay.** The shared calendar has a third kind of entry, **Income** (green, *Add Income*): money expected on a date, with an optional expected amount and currency. On the day, whoever added it opens the entry and records the amount actually received (`calendar_events.received_amounts`, one amount per date, so a repeating income such as a smelt every two days keeps each day's figure). Payments now carry a priority (`pay_priority`: 1 inputs & consumables, 2 statutory, 3 other; default 3). Opening an income shows *What to pay*: money on hand (everything received less every payment marked paid, per currency, so whatever is not spent carries over), and the unpaid payments that are overdue or due before the next expected income (or the next 14 days if none is planned), in priority order and earliest due first, suggested until the money runs out; once one does not fit, it and everything after wait for the next income, so statutory is never paid ahead of inputs. Each suggestion has a *Paid* button for the person who added that payment. All income counts towards payments. The side panel lists the month's income, what has been received and the money on hand; the printed period has an income table. Repeats can now be every n days, weeks, months or years (`repeat_interval`), e.g. every 2 days or every 10 days. Logic in `App\Services\Calendar\IncomeAllocator`; new routes `task-calendar.events.received`, `.suggestions`, `.paid`. Run the migration on the server.
- **14 Dec 2026 — Milestone PDF reads as a project report.** The PDF no longer says "AI insights" or credits Mzitshwa: the review section is headed "Project report" and the plan "Focus for the next two weeks", and the AI is told to write as the team and never mention AI. The screen card still says "AI insights" so staff know where the text came from.
- **14 Dec 2026 — Milestone PDF always carries the AI insights.** The download no longer depends on the insights having been written on screen first. If none exist for the current tasks, *Download PDF Report* writes them first (the button shows "Writing AI insights..."), shows them on screen, then opens the PDF in a tab opened at the click so it is not blocked as a pop-up. On the server, the export uses the insights for these exact tasks, else writes them, else falls back to the last insights written for that milestone and date range, so a download never fails because the AI is down. The PDF sections are headed "AI insights · Looking back" and "AI insights · Focus for the next two weeks"; the screen card is titled "AI insights".
- **14 Dec 2026 — Milestone review no longer times out.** On the NVIDIA Nemotron model the review spent its whole time budget reasoning before answering, so it hit the 60-second limit (or, given longer, ran out of length mid-answer). The review now asks NVIDIA for a straight answer (`chat_template_kwargs.enable_thinking = false`, set per provider as `no_thinking` in `config/mzitshwa.php`), waits up to 150 s (`MZITSHWA_BRIEFING_TIMEOUT`), allows 3000 output tokens, and sends a leaner task list (40 tasks, shorter notes). A sample 30-task milestone now comes back in about 22 s. `MZITSHWA_BRIEFING_MODEL` can point the review at a different model from the same provider. A timeout now says the AI took too long instead of "could not reach". The chat assistant is unchanged.
- **14 Dec 2026 — Milestone report: AI review and two-week plan.** On the milestone report screen, *Write review and plan* has Mzitshwa read the milestone's tasks (board column, dates, days late, people, checklists, comments from the last three weeks) and write a headline, what happened, what to watch out for, and three to six things to focus on in the next two weeks, each with who and by when. The reply must be JSON; names not on the milestone and malformed dates are dropped, and an unreadable reply shows an error instead. The result is kept until the tasks change (7 days at most), so the PDF uses the same text: *Looking back* sits under the key figures and *Focus for the next two weeks* closes the report, marked as AI-drafted. The PDF carries it only when one has been written on screen. Uses the existing Mzitshwa provider key; without one the button says it is not set up.
- **14 Dec 2026 — Hours and time tracking taken out of projects.** The projects side no longer shows logged or estimated hours anywhere: the Timesheets menu, the top-bar timer, the dashboard time-tracking card and hours chart, the project page's hours tile, Timesheet tab and time summary, the shared project link's timesheet section, the workload page's logged hours, and the estimated-hours field on project forms are gone. The project report (screen and PDF) and the milestone report (screen and PDF) no longer show hours; the milestone screen shows an Overdue count in its place. HR timesheets and the HR clock are untouched. The project timesheet tables and routes stay in place but nothing links to them.
- **14 Dec 2026 — Milestone report reworked.** The PDF now leads with four figures (complete %, tasks done, overdue, hours), a bar of where the work sits on the board, then open tasks (earliest due first, late ones in red with days late), done tasks, a per-person table and the milestone description. Every figure comes from the board column, and the on-screen milestone report uses the same reading, so the numbers agree (before, "in progress" counted progress % and showed 0 next to a breakdown of 5). Page margins and a numbered footer now work (a `*` reset had wiped them). A milestone outside the current workspace now answers 404 for both the stats and the export. The old GD chart images are gone.
- **14 Dec 2026 — Calendar open to every company role.** The ERP module check treated any page starting with "task" as project management, so "task-calendar" refused people whose company role has no project management (403). The calendar is now exempt (RequireErpModulePermission::OPEN_TO_EVERYONE).
- **14 Dec 2026 — Simpler task board; bugs and project budgets removed.** The board has four columns (To Do, In Progress, Review, Done) that share the screen width, so cards no longer need dragging across a scroll bar. A migration removes every workspace's Blocked stage, moving its tasks to In Progress. Each card has a stage picker to move it without dragging, and a stage can only be one of the task's own workspace. Bugs are gone from the project page, the dashboard and shared project links; project budgets are gone from the menu (now just Expenses), the project page, the dashboard, shared links and the task form. Their tables are kept untouched.
- **11 Dec 2026 — Simpler requisition form, phone-friendly.** The form is now three short steps: type, items (each with quantity, unit and estimated price), and an optional "Anything else?" with priority, project, budget and a note for the approvers. Department and required-by date are no longer asked for (older requisitions keep theirs and still show them), and the business justification became the optional note, since the items usually say what is needed. On a phone the total and Save button stay pinned to the bottom, the items read as a stacked list, and the requisitions list shows cards instead of a wide table.
- **11 Dec 2026 — Own-request note on the approval page.** Nobody may approve a document they raised or prepared, even when named at the office it sits at, but the page only showed the office as deciding. An approver in that position now sees a note that another approver at that office must approve it (ApprovalWorkflowService::blockedAsPreparer, the ownRequest prop).
- **11 Dec 2026 — Map versions folded on the workflows page.** Each version of a map (same name and use) used to show as its own card, so a map saved three times looked like three ICT workflows. The page now shows one card per map (the version in use, or the newest) with its version number, and an "N older versions" toggle underneath that lists the older ones to open. Nothing is deleted.
- **11 Dec 2026 — More people can open an approval.** The approval page used to open only for the person it waits on now, its requester and those who had acted on it, so a director further along the map or the owner who sets up approvals got 403 Forbidden. Approvers at any office of its map and anyone with erp.approvals.manage can now open it (read only unless it waits on them).
- **11 Dec 2026 — Map changes reach documents already waiting.** Saving an approval map that documents already use still makes a new version, but documents waiting on older versions of it (the one replaced, and earlier versions with the same name and kind) now move to the new version when the office they sit at has the same name there. So someone added to an office, e.g. a director, sees those documents on the decision desk. Approvals given at that office in the current round move with them; earlier history stays on the old version. Each move is logged (approval.request.moved_to_new_version), and the save message says how many moved. Saving the current map again moves documents left on older versions.
- **11 Dec 2026 — Repeating calendar events and payments.** Events and payment reminders can repeat every day, week, month or year, optionally until a date (calendar_events.repeat, repeat_until). Monthly and yearly repeats keep month ends (31 Jan, 28 Feb, 31 Mar). Each repeat of a payment is marked paid on its own (paid_dates), and each repeat gets its own reminder email (reminded_for); paid repeats are not reminded. The calendar lists repeats from a year back to two years ahead, and the printed period and PDF include them with a "Repeats" note. Dropdowns now open above dialogs, which had hidden the reminder choices in the event form.
- **11 Dec 2026 — Refused requisition submits now say why.** Submitting a requisition whose type no active workflow covers (none for that type and none for all types) used to pass the first check, fail inside the approval engine and roll back, and the requisition page never showed the error, so it looked submitted but stayed a draft with no approval stage. The check now looks for a workflow covering the requisition's type and names the type and company in the message, and the requisition page shows a red "This was not done" box with the reason whenever a submit, cancel or delete is refused.
- **11 Dec 2026 — Calendar moved to Workspace Tools and redesigned.** The calendar now sits under Workspace Tools in the menu (next to Notes, Google Meetings, Media Library and ICT issues) instead of Overview and Projects. The page has a gradient header with the month, entries this month, the next 7 days and the amount still due; a sliding Month/Week/Day/List switch; filter pills per kind (tasks, meetings, events, payments) with counts; a side panel with the selected day, this month's payments and totals, and what's coming up this week. Week and day views are a proper time grid with a current-time line and open at 7 AM. Months slide in and out, entries fade in, today glows (motion is switched off for people who ask their device for reduced motion). On phones the month shows coloured dots per day, the chosen day's entries show below, and a floating + button adds an event.
- **11 Dec 2026 — Shared projects calendar with payment reminders.** The projects calendar (`/task-calendar`) is now open to everyone in the workspace (no `task_calendar_view` permission needed; it is always in the menu) and anyone can add to it. Events can be edited and deleted only by the person who added them or a super admin (others get 403; the edit and delete buttons show only to them). An entry is either an event (start and end) or a payment reminder (due date, amount, three-letter currency, and a Paid tick when editing). Each can have its own colour (eight presets or any colour) and an email reminder (at the time, 15 minutes, 1 hour, 1 or 2 days, or a week before): `calendar:send-reminders` runs every five minutes from the scheduler and emails the owner (also in the notification bell) once; changing the time or the reminder sends it again; paid payments are skipped. Times are kept as typed (local Harare time). "Print period" opens a printable page for any dates (up to a year) with the payments due, totals still due and already paid per currency, and everything else on the calendar by day. New columns on `calendar_events`: `kind`, `amount`, `currency`, `is_paid`, `color`, `remind_minutes`, `reminded_at`.
- **8 Dec 2026 — Products sold by length and in colours; product import.** A product now has "Selling options" (Inventory → Products → edit): "Priced per metre" and a comma-separated list of colours, kept in `inventory_products.metadata` (`sold_by_length`, `colours`). On a quotation, a new invoice and a draft invoice, picking such a product shows Pieces and Length each (m) boxes under the line: the quantity fills itself in (12 × 3.6 = 43.2 m) and the colour is chosen from the product's list. The choice is kept on the line as text such as "12 × 3.6 m · Blue" (the quotation line notes, which carry on to the sales order and invoice; the invoice line description) and is read back when a draft is opened again. New command `php artisan erp:products-import --spec='{...}'` (or `--file=`) loads a company's price list from JSON: it matches products on SKU (creating or updating), creates missing units (length units for m/mm/cm/km/ft/in, otherwise quantity) and categories, sets the selling options, and with `--dry-run` checks and reports without saving. Customer price lists are passed on the server, not kept in the code.
- **8 Dec 2026 — Leave cover warnings and job description sign-off.** Each department can now have a "Minimum staff at work" (Organization → Departments, `hrm_departments.min_staff`). The leave calendar counts approved and pending leave on working days (weekends and public holidays skipped) and warns, per department and day: **short-staffed** when fewer people than the minimum are left at work (staff are active, probation and on-leave employees), or a **clash** when two or more people from one department are away on the same day. Days carry a Short or Clash mark with an icon, a summary card lists them, and the chosen day shows the details. People see warnings for what they can already see (everyone, a chosen department, or their own department). When an approver opens a pending leave request, a "Check cover before approving" box shows the short days and who else from the department is away (`LeaveCoverService`). **Job descriptions:** staff read their position's current published job description under Self Service → My job description (with its own PDF, no HR permission needed) and press "I have read and understood it"; the self-service page asks them to until they do. Each confirmation is kept per employee and version, with time, user and IP address (`hrm_job_description_acknowledgements`); a new version needs a new confirmation. Organization → Job Descriptions shows "Read by staff" (for example 3 of 5) and who has not confirmed yet. Needs a migration.
- **8 Dec 2026 — Old project invoicing retired; project on hand-made invoices.** The old workspace project invoices (Projects → Invoices) are now read-only: the list and each invoice can still be opened, previewed and exported, but creating, editing, sending, deleting and importing them is refused with a pointer to Finance → Receivables, and their Edit, Send, Pay Now, payment-link and QR controls are gone. Every online payment-gateway route for those invoices (the public payment page and each gateway's invoice payment) now answers 410 Gone. Recording a payment already received (mark as paid, approve or reject a submitted payment) still works so old invoices can be closed. The guard is `App\Http\Middleware\RetireLegacyInvoicing`, attached at the end of `routes/web.php`. Invoices raised by hand in Finance → Receivables now have an optional Project picker (shown when the company has a linked project workspace); a project from any other workspace is refused, and posting puts the project on the revenue lines as before. No migration.
- **8 Dec 2026 — Fixed assets and depreciation.** Accounting → Fixed Assets is an asset register (search, filter by category and status, totals for cost, depreciation and book value, CSV export). Asset Categories set the asset, accumulated depreciation and depreciation expense accounts and the usual method (straight line over a number of months, or reducing balance at a yearly rate). Adding an asset can post its purchase (debit the asset account, credit the account it was paid from) or take the cost as already in the books; an older asset can bring in its depreciation so far and a later start date. Accounting → Depreciation previews what is due up to a chosen month and posts it as one journal entry per run, catching up any months not yet charged; charges stop at the residual value; a month cannot be run twice and only the latest run can be undone (its entry is reversed). Selling or writing off an asset needs depreciation run up to the month before, then posts one entry that takes the cost and depreciation off the books, puts any money received in the chosen account and books the gain or loss. Each asset page shows its depreciation so far and the next 12 months. Needs `erp.accounting.manage` to change anything; every step is audited. Needs a migration. Also fixed: choosing an income account on "Bill this project" was always refused.
- **8 Dec 2026 — Project finance.** Ledger lines, vendor bill lines, invoices and fund requests can now carry a project (one of the company's linked-workspace projects; any other is refused). The project is optional on each manual journal line, each vendor bill line (defaulting to the requisition's project) and on a fund request that needs approval; posted invoices put it on their revenue lines, credit notes on theirs, vendor bills on their expense, goods-received and price-difference lines, and reversals copy it. A new Accounting → Financial reports → Project Profitability page (`erp.accounting.projects.index`) lists each project's income, costs, profit, cost and income budget (with a meter) and unbilled and billed hours for any date range; each project's page shows income and costs by account, recent postings, its invoices, and a budget form (`accounting_project_budgets`, needs erp.accounting.manage, audited as `accounting.project_budget.saved`). "Bill this project" (needs erp.invoicing.manage) lists approved billable hours not yet invoiced, from HR timesheets and the workspace time tracking, by person; give a rate per person, a customer, a date and optionally an income account, and a draft invoice is raised with one line per person and the project set; the hours are marked with the invoice (`invoice_id`) so they cannot be billed twice, and come back if the invoice is cancelled or deleted (audited as `accounting.project.billed`). Needs a migration. Not yet done: keeping the old workspace project invoices read-only and retiring the project payment gateways; payroll labour cost is not spread onto projects; hand-made invoices have no project picker.
- **7 Dec 2026 — Cash flow statement.** A new "Cash flow" tab on Accounting → Financial reports shows cash coming in and going out between two dates (From defaults to the start of the financial year), with CSV and PDF exports. Cash accounts are the asset accounts coded 1000 or 1010 or named with "cash", "bank" or "petty"; the report lists which ones it counted. Every posted entry in the period that touched cash is traced to its other accounts (direct method), so a transfer between two cash accounts nets to nothing. Each other account is placed by type and name (`FinancialStatementService::activityFor`): equity, and liabilities named as loans, borrowings, overdrafts, leases, directors' or shareholders' accounts or dividends, are financing; assets named as equipment, vehicles, machinery, property, land, buildings, furniture, computers, investments or intangibles are investing; everything else is operating. Cash at the start plus the net change is checked against cash at the end, and any difference is shown as a warning.
- **7 Dec 2026 — Separation of duties.** The approval engine already left out the person who submitted a document; it now also leaves out whoever prepared it, read from the document's `requested_by`, `prepared_by` or `created_by` (so a pay run's preparer, or a clerk whose requisition the owner submitted, cannot approve it). They no longer see it in their approvals, are not emailed or escalated about it, and approving, rejecting or returning it is refused (`ApprovalWorkflowService::preparedBy`). They can still comment, and can delegate their step to someone else if they are its only approver. Vendor payments: the person who prepared a draft payment cannot post it while another active member holds `erp.purchase.bills`; a one-person finance office is not blocked (`PurchaseService::mayRelease`). The Purchase page shows "You prepared this payment, so someone else must post it" instead of the Post button. Leave, timesheets and fund requests already blocked self-approval. Manual journal entries are still posted at once by one person.
- **7 Dec 2026 — Credit notes give quantities back to the sales order.** When a credit note is issued against an invoice raised from a sales order, the order lines' invoiced quantities go down (listener `ReleaseCreditedQuantities` on `CreditNoteIssued`, audited as `sales.order.invoice_credited`). Each credit line is matched to the invoice line it reverses (its `invoice_line_id`, else by product and name, else by product), and from there to the order line. Only a credit for quantity counts: the credit line must carry the invoice line's unit price, so a price allowance changes nothing. Goods are given back only as far as they came back from the customer (invoiced above delivered, which a return creates), so goods still with the customer can never be invoiced twice; services are given back in full. Re-delivered goods and given-back services can then go on a new invoice from the order.
- **7 Dec 2026 — Scheduled jobs: recurring invoices, payment reminders and approval escalation.** `invoicing:generate-recurring` runs daily at 06:00 Zimbabwe time and raises the invoices that active recurring templates are due for, in every active company, as **drafts** dated for the period, raised by whoever set the template up; nothing goes to a customer by itself. `invoicing:send-payment-reminders` (weekdays 08:00, `--dry-run` and `--company=` available) emails the customer a first reminder 7 days after the due date, a second at 14 and a final one at 30, each once (`inv_invoices.reminder_level`, `reminded_at`). A reminder only goes within 3 days of crossing its mark, so invoices that were already long overdue, such as Odoo imports, never set off a burst of emails. The reminder email was rewritten (it had a PHP error and linked to the old project invoice payment page) and is sent straight away, since the server has no queue worker. `erp:approval-escalate` runs hourly: a document that has waited at one step longer than the step's target hours (`sla_hours` on the approval map) gets one "Overdue: awaiting your approval" email and in-app alert to its approvers, and one "Overdue approval" alert to the company owner(s) naming who it is waiting on, or saying nobody can decide it. Each step of each round is escalated once (`approval_requests.escalated_key`). The weekday summary uses the same overdue rule. Run the two new migrations on the server.
- **7 Dec 2026 — "Make employee" on the company users page; staff names and clock IDs are sent to the terminals.** On Company users, HR (permission `erp.hrm.employee.manage`) sees a **Make employee** link beside any active member who has no employee record (`POST erp/companies/members/{user}/employee`, `CompanyMemberController::makeEmployee`): the login name is split into first names and surname (last word), the login is linked, the start date is today, and the person gets the next staff number and clock ID through `EmployeeService::createEmployee`; HR lands on the edit page to check the rest. It is audited as `company.member.made_employee`; a second click opens the existing record. Members who are already employees show their staff number and clock ID with a link. New table `hrm_attendance_device_commands` (company, terminal, employee, command, status pending/sent/done/failed, attempts, return code) is a queue of ADMS commands: `GET /iclock/getrequest` hands a terminal up to 20 waiting commands as `C:<id>:DATA UPDATE USERINFO PIN=<clock id>\tName=<name>` (name in plain ASCII, at most 24 characters; only number and name are sent, so faces, fingers, cards and admin rights already on the terminal are kept), and `POST /iclock/devicecmd` files the terminal's answers (`Return` 0 or more is done, negative is refused). A command with no answer is offered again after 10 minutes, up to three times, then marked failed. New starters and name changes are queued for every switched-on terminal of the company by themselves (`Employee` created/updated hooks); Clock Setup has a **Send staff to terminal** button per terminal (`erp.hrm.attendance.devices.push-staff`, timesheet-manage permission) that queues every current member of staff, and shows how many were done, are waiting, or were refused. Leavers are never sent. Nothing is ever deleted from a terminal.

- **3 Dec 2026 — Clock IDs are locked; the media library is shared across each company.** A clock ID, once handed out, can no longer be changed by anyone: Clock Setup shows it read-only (HR only sets the shift), the staff endpoint ignores it, and the `Employee` model keeps the original if code tries to change it. Punches under numbers nobody has are listed so HR can re-enrol that person on the terminal under their own number; they are not counted. The media library now also shows every file and folder uploaded by anyone who is an active member of the same ERP company as the viewer (`MediaLibraryScope::colleagueIds`), on top of the shared workspaces; locked files and folders stay locked, and changing or deleting still belongs to the uploader and the workspace owner.

- **3 Dec 2026 — Clock IDs are handed out automatically.** Every new member of staff gets the next free clock ID in their company when they are added (`Employee::nextClockId`: one more than the highest number anyone in the company has ever held, skipping numbers that already have punches on a terminal so nobody inherits someone else's clock-ins); HR only enrols the person on the terminal under that number. On deploy, current staff without one (leavers excepted) are given numbers in staff-number order (migration `2026_12_03_000002`). Clock Setup explains this and, if anyone is ever left without a number, offers "Give them the next free numbers" (`erp.hrm.attendance.staff.clock-ids`). HR can still change a number when someone was enrolled under a different one. The payroll migration was also made safe to re-run after MySQL rejected an over-long index name.

- **3 Dec 2026 — Payroll groundwork: monthly pay runs per currency, fixed or attendance pay, editable tax tables, approval and posting.** Each person is paid in their contract's currency (USD or ZiG); one pay run covers one month in one currency (`hrm_pay_runs`, numbered `CODE/PAY/YYYY/00001`, unique per company + month + currency). New `hrm_employees.pay_basis`: `fixed` (default, full salary every month; clock-ins never change pay) or `attendance` (overtime from the clock paid at the company's overtime multiplier, default 1.5×, and absent days deducted at the daily rate). Basic salary is the active contract's, turned monthly (weekly × 52/12, fortnightly × 26/12) and pro-rated by calendar days for joiners and leavers; hourly rate = monthly × 12/52 ÷ shift hours per week, daily rate = monthly ÷ working days in the month. HR can override overtime hours and absent days per payslip before approval, always with a reason. Payroll setup (`hrm_payroll_settings`, `hrm_pay_components`, `hrm_tax_bands`, `hrm_statutory_rates`): overtime/absence rules, allowances and deductions (fixed or % of basic, taxable or pre-tax), PAYE band tables per currency with an effective date, and effective-dated rates for AIDS levy, NSSA employee/employer (with optional ceiling), ZIMDEF and NEC. **No rates are built in: tables start empty and a run will not go for approval until Finance enters them.** Staff pay page sets each person's pay basis and allowances/deductions (`hrm_employee_pay_components`). Payslips (`hrm_payslips`, `hrm_payslip_lines`) hold earnings, deductions (PAYE, AIDS levy, NSSA, NEC, components) and employer contributions, with a snapshot of the person; branded PDF payslip, and My Payslips once a run is approved. A run goes through the usual approval workflow (document type "Pay runs"; HR prepares, Finance and the CEO approve, with emails and the decision desk) and, once approved, Finance posts one journal entry dated the month end (salary and employer cost expense against PAYE, NSSA, other deductions and net pay payable, accounts chosen in setup). Permissions `erp.hrm.payroll.view`, `.manage` (HR) and `.finance` (rates, accounts, posting; given to the Finance role). Still to come: bank payment file, statutory returns (PAYE, NSSA, ZIMDEF), loans and advances, year-end certificates (migration `2026_12_03_000001`, routes `erp.hrm.payroll.*`).

- **2 Dec 2026 — Clock-in / clock-out attendance from biometric terminals replaces weekly timesheets.** Each company has its own ZKTeco push terminal (e.g. SpeedFace M4, face/palm/card), registered under People & HR → Time & Attendance → Clock Setup by serial number. Terminals talk to `/iclock/*` (ADMS push protocol, plain text, CSRF-exempt, `IclockController`): `GET cdata` returns the settings, `POST cdata?table=ATTLOG` delivers punches, other calls get `OK`. Only registered, switched-on serials are heard; others are listed on Clock Setup for a week so HR can register them. Every punch is kept as sent (local Africa/Harare time) in `hrm_attendance_punches`, once only (unique terminal + clock ID + time), matched to the person by their clock ID (new `hrm_employees.clock_id`, or their staff number when they have none); punches under a clock ID nobody has yet are linked as soon as HR gives someone that ID. Shifts per company (`hrm_work_schedules`: start, end, break, grace, working days, one default; `hrm_employees.work_schedule_id`) drive the day: first punch = in, last = out, the break comes off days of 5 h or more, late = minutes after start beyond grace, early leaving likewise, overtime = worked beyond the shift (all of it on days off and holidays); days are present, late, at work, no clock-out, absent, not in yet, on leave (approved leave) or public holiday. No night shifts yet. Pages: Attendance (one day, everyone, with filters and counts), Attendance Report (any period up to three months per person, CSV export), My Attendance / a person's month (day by day, every punch), Clock Setup (terminals with online status, shifts, staff clock IDs and unmatched IDs). HR or the person's line manager adds a missed punch or voids a wrong one, always with a reason kept on record, never on their own record. Permissions reused and relabelled: `erp.hrm.timesheet.view` own attendance, `.approve` everyone's attendance and fixes, `.manage` clock setup. Old weekly timesheets stay readable but can no longer be saved; the ERP home tile is now "Clocked in today" (migration `2026_12_02_000001`, routes `erp.hrm.attendance.*`, `iclock`).

- **2 Dec 2026 — Collapsible sidebar groups, a calmer phone header, signatories page redesign.** Sidebar group headings (Overview, Sales & Customers, Banking, ...) are now buttons with a chevron that fold their links away; folded groups are remembered per browser (`nav_collapsed_groups` in localStorage), every group opens while searching and on the icon rail, and opening a page re-opens the folded group it sits in. The mobile sidebar close button is a round X. The top bar no longer overlaps on phones: the company switcher is a pill that truncates its name (with a switch icon when there are several companies), breadcrumbs show from tablet width up, the assistant and light/dark buttons share one rounded pill, and the account button is just the avatar on phones. Signatories stay (they are printed on invoices, credit notes and PDFs, and a linked person's signature is the one recorded with their approvals); the page now has a hero, cards with signature and stamp previews and chips for document type, level and linked person, and adds or edits in a dialog with image drop tiles and live previews, an Active switch, and the name filled in from the linked person. Edits with new images are sent as POST with `_method=patch`, so replacing a signature or stamp now works.

- **2 Dec 2026 — Approval emails and the morning summary.** Document approvals now nudge people by email and in-app notice (`ApprovalNotification`). When a document reaches an office (on submit, when a step completes, or when it is forwarded or sent back to an office on a map), everyone who can decide there is told, including anyone they delegated to and leaving out whoever already acted. Each email carries the company, document and reference, the requester, the amount and the purpose, with an "Open and decide" button to the approval page. The requester is emailed when the document is fully approved, returned (with the comment) or rejected (with the comment). A comment alone emails nobody. Notices go after the save and after the page has answered (`DB::afterCommit` + `defer`), and a mail failure never undoes a decision. New command `erp:approval-digest`, scheduled weekdays at 07:00 Africa/Harare: each approver with `erp.approvals.act` gets one email listing everything still waiting for them across all companies, oldest first, with how long each has waited and items past their step's SLA hours marked OVERDUE, linking to the decision desk. People with nothing waiting get no email. Fund requests keep their own emails as before.

- **2 Dec 2026 — Banking SMS: one formal format.** Users found the alerts too playful and too varied. Every alert of a kind now reads the same, in a fixed bank-alert format with no greeting: `CREDIT ALERT` / `DEBIT ALERT: <account> (<number>) has been credited/debited with <amount> on <date time>. Purpose: <purpose>. Available balance: <balance>.`; `TRANSFER: <amount> has been transferred from <company> (<number>) to <company> (<number>) on <date time>. Purpose: ... Balances: ...`; `FUND REQUEST <ref>: ... Status: Awaiting approval / Approved / Declined / Paid ...`; `TEST ALERT: ...`. The random templates and AI rewording are removed (`OMNIFLEX_AI_WORDING` no longer used). The company is put before the account name only when the name does not already contain it. Texts may run to three SMS parts (459 characters) so a long name never cuts off a balance.

- **2 Dec 2026 — Requester edits while in approval; English only.** The requester may now edit their own requisition while it waits for approval (as well as anyone in the approval chain); the approval amount and budget hold follow the edit. Once approved or rejected nobody edits it. The language selector is removed from the header, sign-in pages and the shared project page; the app always runs in English (the server sends `userLanguage` = `en` and the front end pins i18n to English, clearing any earlier saved choice).

- **2 Dec 2026 — Approval journey and requisition edit/delete rules.** The approval page is rebuilt: a navy hero with the document, status, requester and amount; an "approval journey" of one card per office (approved in gold, the office deciding now with a moving border and pulse, a stopped office in red, offices ahead dashed) joined by flowing connector lines and an overall progress bar, each card naming its approvers and who decided when; the requested items; an activity timeline; and a sticky decision panel (approve, return, reject, comment, map routes) with delegation folded away. Requisitions now follow these rules: the requester edits while it is a draft or returned; anyone in the approval chain (any step, directly or by delegation) may edit it while it waits for approval — the approval amount and budget hold follow the edit and a note "Edited the requisition" (with the old and new total) appears in the activity; only the requester may delete it, from draft, returned, in approval, rejected or cancelled, never once approved (a pending approval is cancelled, budget released and attachments removed). `HasApprovals::editThroughApproval()` lets that approver edit through while every other save stays blocked during approval. Edit, update and attachment routes now need `erp.requisitions.view`; the requisition decides who may.

- **2 Dec 2026 — Two decimal places, approvers see the items, new requisition design.** Every page now shows amounts, quantities and prices with two decimal places: `TwoDecimalResponseFactory` (bound in `AppServiceProvider`) rounds 3–4 place decimal strings in Inertia props to two, while the database keeps four for calculations; exchange rates keep their longer precision. The printed requisition also uses two places. The approval page for a requisition now shows what was requested — type, department, required-by date, project, budget, justification and the same line-item table the requester sees (shared `RequisitionLines` component) — names the approvers of each step instead of user IDs, and labels the submitted context in plain words. The requisition form and page have a new look: navy hero with a live running total, type chips with icons, priority buttons, numbered step cards, item cards, a sticky summary, a progress track (drafted → in approval → decision → fulfilled), detail tiles and a drop zone for documents. The form now also offers the optional Project and Budget, and required-by dates read as dates (the edit form no longer loses them).

- **2 Dec 2026 — One currency per company.** Company forms no longer offer a currency picker: invoices, quotations, customers, recurring invoices, vendors, RFQs, blanket orders, landed costs, vendor price lists, manual journal entries, HR contracts and requisitions are saved in the currency set in company settings. `CompanyCurrency` (called from `ResolveActiveCompany`) fills it in on those saves whatever the browser sends. Documents that follow another keep that document's currency: a vendor bill its purchase order's, a credit note its invoice's, an invoice payment its invoice's. Bank accounts and fund requests keep their own currency. Quotation lines now use the same single item box as invoices: pick a product or type the item.

- **2 Dec 2026 — Simpler requisition form.** The Cost center, Currency and line Description fields are gone from the requisition form. A requisition is always raised in the company's default currency (set on the server, whatever the form sends); an edited draft keeps its currency. The printed requisition shows the currency in place of the cost center.

- **2 Dec 2026 — Typed customers and free-text lines.** Invoices and quotations take a customer by typing a name: an existing customer is matched (case and extra spaces ignored), and a new name is saved as a customer (code CUS-0001…, optional email and phone) in the same transaction as the document, so it is offered next time (`CustomerResolver`). Invoice lines use one box: pick one of the company's products (unit and sale price fill in) or type the item freely; both can be mixed on one invoice. The broken "Accounts" option in the invoice line picker was removed, and the create form now lands on the saved invoice.

### 2 December 2026 — Quotes, invoices and receipts overview; printable receipts

- **Overview** (Finance → Receivables → Overview, `erp.invoicing.overview`): for this month, last month, this year, all time or chosen dates, three figures per currency: quoted (count, value, how many became orders; only for people with `erp.sales.view`), invoiced (issued invoices, drafts and cancelled excluded, with what is still owed) and received (receipts). Quick New quotation / New invoice buttons and the latest invoices and receipts.
- **Receipts.** Every cash payment on an invoice gets a receipt number (`inv_invoice_payments.receipt_number`, sequence `{CODE}/RCT/{year}/00001`); payments recorded earlier are numbered the first time receipts are opened. Credit-note allocations are not receipts. Receipts list (search receipt, invoice, customer or reference; date range; method; totals per currency) and a branded receipt PDF (amount received, invoice total, balance still due, "Received by" with the recorder's personal signature). Print receipt button on each payment of an invoice; this also fixes the payment cards, which read fields payments do not have.
- **Quotation list** filters by the date raised (from/to).
- **Signatories** linked to a member with no image of their own now print that member's personal signature.

### 2 December 2026 — Requisition register, printing and personal signatures

- **Requisition list filters and export.** The list filters by search (reference, requester name, department, justification or line item), date range, type and status, and shows totals per currency for everything filtered (cancelled and rejected excluded). Export the same view as a branded PDF register (rows and totals) or CSV. Role based: people with `erp.requisitions.manage` see and export every requisition; everyone else only their own and those they acted on.
- **Print any requisition at any stage.** A Print button opens the branded PDF in the browser (`?print=1`, inline). The PDF carries an approval record: who raised it, each office's decision with name, date, comment and signature, and, while pending, which office it waits on (marked "this copy is not final").
- **Personal signatures.** Profile settings → Signature: upload a PNG/JPG once (private `local` disk, `users.signature_path`). When someone approves, their signature is snapshotted into the approval action (`signature_disk`), so replaced signatures never change signed documents. A company signatory image, where set, still takes priority.

- **2 Dec 2026:** The requisition form no longer asks for a GL account or budget line on each line; requesters give the item, quantity, unit, estimated price and description. The fields stay in the database and are still accepted (blank), and a requisition that already has them shows the GL / budget column; others hide it.
- **2 Dec 2026:** Group approval maps. A map drawn in one company can be used in the others from the builder ("Use in other companies"): each chosen company gets its own linked copy (shared `approval_workflows.group_key`, migration `2026_12_02_000002`), which replaces the map that company used for the same documents, and keeps its own versions, history and documents in progress. After a change, "Update linked companies" sends the saved map to the copies (updated in place, or as a new version where documents already use it; a new version stays linked). Offices set to a role or a head of department resolve the right people in each company; an office naming people works only where they are members, and a company that cannot take the map (people not there, missing role or requisition type, or no `erp.approvals.manage` for the user there) is skipped with the reason. Cards show "Group map · also in N other companies". Audited as `approval.workflow.shared` on the source and `approval.workflow.map_saved` in each company.
- **2 Dec 2026:** Banking permissions split so day-to-day work and control are apart. `erp.banking.manage` now covers recording lines, moving funds, requesting transfers and importing statements into accounts that already exist. New `erp.banking.accounts` opens, edits, closes and deletes bank accounts (and lets an import open new ones); new `erp.banking.correct` changes or deletes recorded lines and transfers and undoes imports (undo also needs `erp.banking.accounts`). A statement import creates a new company only for someone with the user permission `erp.company.create`; otherwise those sheets are shown as blocked and refused on commit. Routes, services and screens all check the same permission, per account's company. The Admin and Finance roles get both new permissions (migration `2026_12_02_000001`); Finance Clerk and company-made roles keep day-to-day banking only until granted more under Roles. Opening and deleting an account now go on the account's history (`banking.account.opened`, `banking.account.deleted`).
- **2 Dec 2026:** Banking → Add account refuses an account the company already has at the same bank in the same currency under the same name (ignoring case and spacing), and names the existing account. A genuine second account is told apart by its name (for example "Main" and "Payroll"). Statement imports already reuse the matching account.
- **1 Dec 2026:** Requisition types per company, and a workflow per type. Each company now keeps its own list of requisition types (new `requisition_types` table, filled with the standard eight for every company by migration `2026_12_01_000007`, and on first use for new companies). Company Administration → Requisition Types (`erp.settings.requisition-types.*`, permission `erp.requisitions.manage`) adds a type, renames it, hides it from new requisitions (it stays on old ones and in reports), moves it up or down, and removes a type only while no requisition or workflow uses it. A type's key never changes, so renaming is safe. Approval workflows can now be meant for one requisition type (`approval_workflows.applies_to`): "Used for" lists "Requisitions – all types" and "Requisitions – <type>" for each type, with a link to edit the types. A requisition follows the workflow in use for its own type and otherwise the all-types one; saving a workflow only switches off the one it replaces (same document and same type). Requisition pages, reports, PDFs and the Decision desk show each company's own type names. `erp:workflow-import` takes an optional `"requisition_type"` to load a workflow for one type.
- **1 Dec 2026:** Approval workflows you draw. The Approval workflows page now opens a canvas (React Flow, `@xyflow/react`) where each workflow is a map: boxes are offices (one or more named people, a role, or the requester's head of department; optional "only for" requisition type, amount range, all-must-approve and hours) and lines join them. Green *Approve → next* lines are followed automatically (a line with a requisition type or amount rule wins over a plain one; no outgoing approve line means approved); amber *Send back* lines and blue *Forward* lines become buttons for the person at that office, e.g. Finance can send a requisition back to Procurement or the requester, or forward it to the procurement manager. Offices whose rules do not fit, or whose only approver is the requester, are skipped; a map where nobody can approve is refused. Each move starts a new round, so earlier approvals do not count twice. Saving a map that documents already use makes a new version and keeps the old one for those documents (`approval_workflows.is_map`/`version`, step `name`/`pos_x`/`pos_y`, new `approval_workflow_links`, `round` on requests and actions, migration `2026_12_01_000006`; routes `erp.approvals.maps.store|update`, `erp.approvals.route`). New default role **CEO / Director** (`director`): views everything, approves documents, money transfers, leave and timesheets. New **Decision desk** (Overview, for people who approve documents and money transfers; `erp.decisions.index|decide`): one page with everything waiting for them in every company, the amount large, what is being bought, who raised it and what happened so far, and one-tap Approve, Send back (with a reason), Reject and any drawn lines; money transfer requests are listed with a Review & sign link. Real offices and people are loaded on the server with `php artisan erp:workflow-import --file=… [--dry-run]` (JSON: company, document, offices, lines, roles by email); it never creates logins and lists anyone missing.
- **1 Dec 2026:** SMS log tells the truth about Omniflex. Omniflex answers `ok: true` even when it sends nothing, with counts per network (`econet`, `netone`) and the reason (`trial_blocked`, `suppressed`, `unresolved`, `econet_failed`, `netone_rejected`). A text now counts as sent only when Econet or NetOne took it; otherwise it is logged as Failed with a plain reason (trial account blocking the number, opted out, unknown network, refused), and HTTP 401, 402 and 422 get their own reasons too. The reason shows under the status in the SMS log and in the message after *Send test*. The log keeps the heading on its own line, as the phone shows it.
- **1 Dec 2026:** SMS message heading. Banking → SMS Alerts has a *Message heading* box (up to 60 plain characters, saved in the new `banking_sms_settings` table under `heading`, route `erp.banking.sms.settings`, permission `erp.banking.alerts`). When set, every banking text, test texts included, starts with it on its own line, so people know who an alert is from and do not ignore or lose it. The heading is added after any AI rewording, so it is always word for word, and it is stored in the message log as sent. The name itself is entered on the page, not in code.
- **1 Dec 2026:** SMS delivery reports and Omniflex credit. Omniflex now tells the ERP whether each banking alert text reached the phone: a public webhook `POST /webhooks/omniflex` (route `webhooks.omniflex`, CSRF-exempt) accepts `message.delivered` / `message.failed` only when `X-Omniflex-Signature` is the HMAC-SHA256 of the raw body with `OMNIFLEX_WEBHOOK_SECRET`, and otherwise answers 401. Omniflex gives no id when a text is sent, so a report is matched to the latest sent/held text to that phone in the last 7 days; its `log_id` is then stored so a later report (an "assumed delivered" text that actually failed) updates the same text. New columns on `banking_sms_messages`: `delivery_status`, `delivery_at`, `provider_log_id`. The SMS Alerts page shows Delivered / Not delivered in the log, the Omniflex credit balance (cached 5 minutes, red under 50 credits), and whether delivery reports are set up, with the URL to register. Setup: register `https://<domain>/webhooks/omniflex` in Omniflex → Settings → Webhooks with both events, and put the secret it shows in `.env` as `OMNIFLEX_WEBHOOK_SECRET`.
- **1 Dec 2026:** Banking SMS alerts and a statement that opens on today. An account statement now opens on today's lines and balances (opening, credits, debits, closing for the day); *Today* and *Full history* (`?full=1`) buttons sit beside *Show period*, the PDF and Excel downloads follow what is on screen, and an account that opens in the future shows its first day. Banking → SMS Alerts (new permission `erp.banking.alerts`, owners by default) lists who gets a text — name, title, Econet or NetOne mobile, every company or one, and which alerts — with a Send test button and the last 50 texts and what the gateway said. Texts go through Omniflex (`POST /api/sms/send`, key in `OMNIFLEX_API_KEY`, optional `OMNIFLEX_SENDER_ID`) for every hand-entered statement line (money in or out, with account, number, amount, purpose, date and time in Zimbabwe time, and the new balance), every transfer between accounts (both numbers and both new balances), and fund requests when asked for, approved, declined and paid (the payment sends one text, not a second transfer text). Each person gets their own wording picked at random from several templates and, when the AI is set up, rephrased by it; the AI's text is used only when every amount, account number and balance comes back unchanged, otherwise the template goes. Texts are plain characters (one SMS part holds 160), sent after the save and after the page has answered, with an idempotency key so a retry is never sent twice; a gateway failure, missing key or held message is logged and never stops the banking entry. Statement imports do not send texts (`banking_sms_recipients`, `banking_sms_messages`, `erp.banking.sms.*`).
- **1 Dec 2026:** Timesheets are now part of HR. People & HR → Time & Attendance has My Timesheet, Team Timesheets and Hours Report; staff who do not approve find My Timesheet under Overview. Each employee fills in one week at a time (Monday to Sunday): lines for a project (and optionally one of its tasks, marked billable or not) or for admin, meetings, training, travel or other work, with hours per day; approved leave and public holidays show above each day, and no day can go over 24 hours. Submitting tells the employee's line manager (or, without one, everyone who can approve timesheets); the line manager or an approver approves it or sends it back with a reason, and the employee is told. Staff can withdraw a week that is still waiting; HR can reopen an approved one. The hours report adds approved (optionally also pending) hours for any period by person (project, other and billable hours) and by project or activity. New permissions: view and submit own timesheets (everyone), approve timesheets (given to the Manager role) and manage timesheets (HR). The ERP home shows approvers how many timesheets are waiting. Each company can now be linked to its project workspace under Settings → Company details; its projects are the ones offered on timesheets and requisitions. The Timesheets link under Projects in the ERP sidebar was removed (`hrm_timesheets`, `hrm_timesheet_rows`, `companies.workspace_id`, `erp.hrm.timesheets.*`).
- **1 Dec 2026:** The leave calendar exports to PDF. Export PDF on Leave → Leave Calendar opens the month or week on screen, for the same people (everyone, one department, or the viewer's own department), as a landscape PDF: summary figures, the calendar grid with each name in its leave type's colour (pending leave dashed and in italics, public holidays shaded), then a list of every leave request in the period on its own page (`erp.hrm.leave.calendar.pdf`, `pdf.documents.leave-calendar`). Report PDFs now show "Page N" in the footer instead of "Page N of 0" (the PDF engine cannot count total pages).
- **1 Dec 2026:** The daily HR expiry alert now runs at 07:00 Zimbabwe time (`Africa/Harare`) instead of 07:00 UTC; the app's own timezone stays UTC. The server's cron entry (`php artisan schedule:run` every minute) is in place.
- **1 Dec 2026:** HRM core finished. **Job descriptions** (Organization → Job Descriptions, `JobDescriptionController`, uses the position permissions): one versioned description per position with purpose, key duties and KPIs (one per line), qualifications, experience, skills and reporting line. A position has at most one draft at a time; only drafts can be edited or deleted; Publish archives the previously published version; New version copies a published or archived one into a new draft; each version has a PDF (`pdf.documents.job-description`). **Leave calendar** (Leave → Leave Calendar, and Team Leave Calendar under Overview for staff; `LeaveCalendarController`, needs `erp.hrm.leave.view`): month and week views (Monday to Sunday), approved leave in the leave type's colour and pending leave dashed, public holidays (recurring ones included), who is away today, and a day's details on click. HR, managers and approvers see everyone and can filter by department; other staff see their own department. **Expiry alerts** (`ExpiryAlertService`, command `hrm:expiry-alerts`, scheduled daily at 07:00 in `routes/console.php`): employee documents inside their own warning period (`alert_before_days`, default 30) go to people who can manage employees, and active contracts ending within 30 days go to people who can manage contracts; each person gets one summary in the app and by email. Each item is reported once; changing a document's expiry date or a contract's end date makes it due again (new `hrm_contracts.end_alert_sent_at` column, migration `2026_12_01_000001`). The server needs one cron entry running `php artisan schedule:run` every minute. Shared HR list component: fields can be create-only and carry a hint, and rows can be made read-only.
- **30 Nov 2026:** Fix: the ERP home failed to open (server error) for people who can see project tasks, because the "My open tasks" figure looked for a `due_date` column that the `tasks` table does not have. Overdue tasks are now counted by `end_date`, the same date the task's own overdue check uses, and a test now covers this figure.
- **30 Nov 2026:** One home for the whole ERP. The `/dashboard` address (the old bookmark and the logo link) now opens the ERP home of the active company for anyone whose role can see it, using the same choice of company as sign-in (`ErpLandingService`, shared with `/start`); people outside the ERP and the super admin still go to the project dashboard, which now lives at `/project-dashboard` (`projects.dashboard`) and is what the sidebar's Project Dashboard links to. The ERP home's figures follow the new sidebar groups and only appear when the role can open the page behind them: Sales & Customers (open pipeline value, quotations waiting for a decision with expired count, sales orders to deliver with late count), Procurement & Stores (requisitions to fulfil, open RFQs, orders waiting for delivery, stock value at average cost with moves waiting to be posted), Finance (profit this month with income and expenses, what customers owe with overdue count, what the company owes vendors with what falls due in 7 days, cash in the bank), People & HR (employees, leave waiting, contracts ending) and Projects (my open tasks with overdue count). Amounts are shown per currency. Stock value sits under Finance for finance roles without stock access. `StockValuationService::totalValue()` adds up stock on hand at each product's average cost. The module cards gain Sales, and Finance is renamed Accounting & Reports.
- **30 Nov 2026:** The ERP sidebar is grouped by the work people do, so each role finds its pages together: Overview (ERP Home, My Approvals, Requisitions, My Leave, My Requests for every member), Sales & Customers, Procurement & Stores (Procurement with links to approved requisitions, RFQs, purchase orders and vendors; Inventory), Finance (Receivables with the customer statements page now in the menu; Payables with vendor bills and payments; Banking; Accounting with journal entries, chart of accounts, general ledger, fiscal periods and exchange rates; Financial Reports with P&L, trial balance, balance sheet, aged receivables and payables and stock valuation), People & HR (only for the HR team), Projects, Company Administration (company, members, roles, approval workflows, branding and signatories, data import), then Workspace Tools and System Administration. Links can point at a section of a page (`/erp/purchase#bills`) or a report (`?report=aged-payables`); only the best-matching link is highlighted, and a section link opened fresh scrolls to its section. The finance role can now open Stock Valuation (`erp.permission` middleware accepts `a|b`, any of the permissions).
- **30 Nov 2026:** Stock valuation. Every stock move now carries a unit cost and a value in the company currency (new columns stock_move_lines.unit_cost and value, and stock_moves.valuation_status and journal_entry_id; migration 2026_11_30_000001). A product's cost price is its moving average: stock coming in from outside (a purchase receipt at the order price converted to the company currency, a stock count in, a customer return) folds its cost into the average; stock going out leaves at the average; transfers keep their value. Each move posts its own journal: receipt Dr Inventory / Cr Goods received not invoiced; delivery Dr Cost of goods sold / Cr Inventory; department issue to a consumption expense; scrap and counts to a Stock adjustments expense (cost of goods sold until one exists); purchase return Dr Goods received / Cr Inventory; customer return Dr Inventory / Cr Cost of goods sold. Accounts are found by code (1300, 2100, 5000) or by name. When the chart lacks an account, there is no journal, or the period is closed, the move still goes through and waits as pending; Inventory → Stock Valuation lists stock by product at average cost, shows the Inventory account balance and the difference, names any missing account, and has Post to books for the waiting moves. Posting a supplier bill was broken and is fixed: it now posts through the source-entry path (once per bill), stock lines clear Goods received at the order price with any price difference to cost of goods sold, other lines go to their account code or the general expense account, and tax is set against tax payable. The cost price can no longer be typed over while stock is on hand; manual stock moves coming in take an optional unit cost; the product page shows the stock value and each movement's value. Stock that moved before today has no journal; the valuation page shows that difference so it can be put through one journal entry. 4 new tests.
- **30 Nov 2026:** The new dialog look reaches every module. The HR setup lists (leave types, holidays, contract templates and the other simple lists), Inventory setup (categories, units, warehouses, locations), vendors, sales leads (new, edit and make-an-opportunity), opportunities, and the yes / no questions (every delete confirmation, cancelling a quotation or sales order, submitting or cancelling a requisition, running or undoing a data import) now use the shared form dialog: a coloured header with an animated icon (green to add, blue to edit, red to delete or cancel, amber to convert), fields that rise in one after another, and buttons that stay in view while the fields scroll on a short screen. No migration.
- **30 Nov 2026:** Banking dialogs fit any screen and share one look. A shared form dialog (components/erp/form-dialog.tsx) gives a coloured header band with an animated icon, fields with icons that rise in one after another, and a footer whose buttons always stay in view; only the fields scroll when the window is short, and on a phone it fills the width with the buttons stacked. Record transaction, edit line, delete line, edit transfer, Move funds / request funds, open or edit a bank account and reject a fund request all use it. Every other dialog in the app is now capped to the screen height and scrolls, instead of running off the bottom. No migration.
- **30 Nov 2026:** A new Record transaction dialog. A sliding Deposit / Withdrawal switch recolours the dialog (green in, red out), the amount is entered large next to the currency with the balance before and after shown as you type, a withdrawal larger than what is available is flagged and cannot be submitted, and the button names what it will do ("Record withdrawal · 200.00"). The date can't be set before the opening date. The Txn type field is gone: new lines get Cash Dep or Cash Wdl from the direction, and an edit keeps a bank's own type from an import. Editing a line uses the same dialog with the reason box. No migration.
- **30 Nov 2026:** Banking can't spend money that isn't there, fund requests belong to a company, and bank reconciliation is gone. A withdrawal, an edit, a deletion or a transfer is refused when it would take any account's end-of-day balance below zero (an account already overdrawn from an imported statement may not go lower), with a message naming the account, the balance and the day; paying a fund request follows the same rule. Nothing can be dated before an account's opening date, the Record transaction dialog defaults to the opening date for an account that hasn't opened yet, opening balances can't be negative, and a statement starts at any line dated earlier than the opening date so such a line can be found and removed. The fund request register, its awaiting count and the banking dashboard's request figures show only requests from or to the company being worked in. Reconciliation is removed from banking: the Reconcile page, menu item, routes and the home tile of lines to match, and statement lines no longer lock. The old tables stay untouched, so no migration.
- **30 Nov 2026:** Banking lines can be edited and deleted, with a paper trail. Every line on an account statement (entered by hand or imported) now has Edit and Delete; a transfer line has Edit, which changes the transfer on both accounts' statements. An edit needs a reason. A reconciled line keeps its date and amount until the match is undone, and a reconciled or transfer line can't be deleted from the statement. Each change is written to the audit log under the account's company with who made it, when, the old and new values, and the reason, and that holds for adding lines, making, editing and deleting transfers, editing an account and resetting it by undoing an import. The statement marks edited lines ("Edited ×2 · name") and has a History panel listing the account's trail, including lines that have since been deleted. No migration.
- **30 Nov 2026:** Direct ERP links after signing in. Opening an ERP page straight from a bookmark or an emailed link used to show a bare 403 ("Select an active company…") until the person went through the home page. It now carries on in the company they last worked in; with several companies and none remembered, it sends them to the company chooser and, once they pick one, on to the page they asked for. Banking statements for an account whose opening date is still ahead (set up before it starts) now show from that date instead of a period that begins the day before.
- **30 Nov 2026:** Banking: undo an import and start afresh. *Undo import* on a statement import now opens a panel with two choices. **Remove the lines, keep the accounts** deletes every line the import brought in but keeps each account (number, bank, settings and any later lines) and sets its opening balance and opening date to what you enter. The date defaults to the first of next month and each balance to the account's balance at the end of the imported statement. It is refused while an account has hand-entered lines or transfers dated before the new start date, so nothing is counted twice. **Remove the lines and the accounts it opened** is the old undo; it now explains, rather than failing, when an account it would delete is on a fund request. Undo now also checks banking-manage rights in every company whose account it touches. Reconciliation matches on removed lines go with them and their payments return to unreconciled.
- **30 Nov 2026:** Product catalogue rights. Creating, editing, importing and deleting products now has its own permission, *Create, edit, import and delete products* (`erp.inventory.products.manage`), split from *Manage inventory setup* (which keeps units, categories, warehouses and locations). The Procurement Officer role gets it by default, and any role that can manage purchasing or inventory setup has it automatically, so existing procurement roles (including custom ones such as a "Procurement Manager") gain full product CRUD with no migration. View-only inventory roles still cannot change products.
- **27 Nov 2026:** New ERP look and feel, applied to every ERP page through `resources/css/erp.css` and the shared blocks in `components/hrm/ui.tsx`.
    - **Page:** a slow aurora and grid backdrop, and sections that rise in one after another as a page opens.
    - **Cards:** glass cards with a soft highlight. Clickable cards lift and pick up a gold edge.
    - **Buttons:** primary buttons have a gold gradient with a shine sweep.
    - **Forms:** inputs have a gold focus ring, and selects have a custom chevron.
    - **Tables:** table rows get a gold accent bar on hover.
    - **Shared blocks:**
        - Status badges are pills with a dot.
        - Empty states and pagination are polished.
        - Card titles carry a gold marker.
        - A new `Hero` navy banner component.
    - **ERP Home and Accounting:** both use the navy hero. ERP Home's tiles and panels now fill the row.
    - Works in dark mode and on phones, and motion is off for reduced-motion users.
- **27 Nov 2026:** Redesigned the sign-in screens (`auth-layout.tsx`). They now have an animated aurora backdrop, a cursor spotlight, rising sparks, a headline that rotates through product areas, and floating notification cards on wide screens. The form card has a glowing animated border. The login form adds field icons, a show/hide password toggle and a shine on the button. Phones get a compact brand header, and motion is switched off for people who prefer reduced motion. Also fixed the garbled "Â©" and "â€”" characters.
- **27 Nov 2026:** Sales finished. Cancelling an invoice raised from a sales order gives its quantities back to the order (each invoice line now records its order line; older invoices are matched by product and description). Every delivery has a branded delivery note PDF with signature lines. Returns from the customer: Record a return on the order takes goods back into a chosen store (new `customer_return` stock movement, `SALES_RETURN` numbers, `sal_deliveries.kind`), lowers the delivered quantity, reopens the order for delivery, and prints a return note; if the goods were already invoiced it says to raise a credit note.
- **24 Nov 2026:** The app's own JSON endpoints in `routes/api.php` (media library, notifications, assistant, task dependencies and the rest) now run with the login session, cookies and CSRF checks. Since they moved out of the web routes on 11 Nov they had no session, so the server answered "User is not logged in" and pages such as the media library showed nothing.
- **24 Nov 2026:** The media library is shared again and does not depend on the ERP company. Everyone sees every file and folder in each workspace they belong to, whoever uploaded it (before, members only saw their own uploads, and only in the workspace currently selected). Locked files, and files in locked folders, stay hidden from people without access. Locking, sharing, moving and deleting stay with the uploader and the workspace owner (`App\Support\MediaLibraryScope`).
- **24 Nov 2026:** The company picker is now a "Choose a company to work in" screen for people in several companies: a card per company with their role there and an Open button that goes straight to that company's home (switching used to return to the list). Adding a company is tucked behind "Add a new company" and only shown to people allowed to create companies.
- **24 Nov 2026:** Sign-in journey. Signing in now goes to a new `/start` route that picks each person's home: the ERP home of the company they last worked in (remembered on the user as `last_erp_company_id`), the company picker when they belong to several and have not chosen one, or the project dashboard when they are in no ERP company. A link opened before signing in (for example an approval) is honoured. The ERP home is now a "My work" page: approvals waiting for me, my open requisitions (with a New button) and my leave balances, then figures for the work the role covers, grouped as People (employees, leave waiting, contracts ending in 30 days), Buying & stock (approved requisitions to fulfil, open RFQs, orders waiting for delivery with overdue count) and Money (vendor bills due within 7 days, overdue customer invoices, cash in the bank per currency, bank lines to match). Each figure only appears when the role can open the page behind it. The module cards gain Invoicing and Banking, and Human Resources is no longer marked coming soon. The approvals inbox query moved into `ApprovalWorkflowService::pendingFor()` so the home and the inbox agree.
- **24 Nov 2026:** Purchase only shows the vendor bill and payment buttons (create bill, pay a vendor, submit, post) to people who can record bills and payments. Approval workflow steps can now target any of the company's roles, even one nobody holds yet; the list shows each role's name and how many people hold it, and warns that documents cannot be submitted to that step until someone is given the role.
- **23 Nov 2026:** Roles audit. Every company now gets five ready-made job roles beside Owner, Admin, Finance, Manager and Member: **HR Manager** (all of HR), **HR Officer** (employee records and documents, leave, contracts and org structure to view; no pay, terminations or leave approval), **Stores Manager** (requisition approval, purchasing, inventory and stock), **Procurement Officer** (RFQs, purchase orders and receipts, inventory to view) and **Finance Clerk** (vendor bills and payments, invoices and bank entries; no ledger, approvals or settings). All five can raise requisitions and act on their approval steps, and every role can be edited under Members and Roles. Two permissions were split out so junior roles can have buying or HR admin without the sensitive part: *Record and post vendor bills and payments* (`erp.purchase.bills`) and *Terminate, rehire and delete employees* (`erp.hrm.employee.terminate`); a migration gives them to every role that had the broader permission, so nobody loses access. Data Import is now only open to people who can import at least one kind of record. Workspace side: invited members no longer bypass their role in screens that check permissions (the old rule let any account of type "company" through); the workspace owner and super admins keep full access, everyone else gets what their member role grants. The expense approval and timesheet screens now check permissions that exist (they checked five names that were never seeded, so no role could be given them).
- **23 Nov 2026:** Banking date filters default to the current date: a bank statement with no dates chosen runs up to today (or later, only when lines are dated in the future) instead of stopping at the last line, and the dashboard's One month picker shows the current month instead of being blank.
- **23 Nov 2026:** Workspace invitations that were accepted no longer stay pending. The invitation pages ran without the web session, so accepting did not keep the person signed in and errors were never shown; accepting also failed for anyone who already had a (possibly inactive) membership row, matched emails case-sensitively and stopped when the invited role was missing. Accepting now updates the existing membership, closes every open invitation for that person, and the workspace page closes invitations for people who are already active members.
- **23 Nov 2026:** Mzitshwa AI rebuilt. It now runs on a free OpenAI-compatible provider chosen in `.env` (`MZITSHWA_PROVIDER`: NVIDIA by default; Gemini, Groq and OpenRouter also supported; `config/mzitshwa.php`). It answers from live data across the workspace and the whole ERP (profit and loss, balance sheet, trial balance, aged receivables and payables, invoices, customers, bank balances, stock on hand, purchases, requisitions, the sales pipeline, HR and leave, and the user's pending approvals), limited to what the user's ERP role and workspace permissions allow, in the active company only. The ERP is read-only; workspace changes (create, update and assign tasks, report bugs) are only proposed and happen after the user presses Confirm, with permissions checked again. It opens from a sparkle icon in the top bar or Ctrl+/ as a side panel with history; the sidebar entry and floating button are gone. The old routes had no sign-in, so the old assistant never worked; the Groq service was removed and conversations no longer need a workspace (migration). Time logging by chat was dropped.
- **23 Nov 2026:** Notes, Google Meetings (view and join) and the Media Library (browse, upload, download) are open to every signed-in user, whatever their role (`App\Support\GlobalPermissions`); creating meetings and deleting media stay role-based. The Contracts / Contract Types and Website & Marketing (Landing Page) menus are removed from every sidebar; their pages and data are untouched. HRM employee contracts are unaffected.

- **23 Nov 2026:** The ERP sidebar now also shows the workspace tools: Communications & Content (Notes, meetings, Contracts, Media Library, Mzitshwa AI), ICT Support, Website & Marketing and System Control (Currency, Email and Notification Templates, Settings), each under the same permissions as outside the ERP.

- **23 Nov 2026:** Sales orders get a list and their own page. Goods are delivered from stock in parts (stock goes out to the Customers location), and invoices bill what was delivered plus services, with several invoices per order. Leads and opportunities get list pages with search, status tabs, edit, qualify / won / lost and delete; the Sales page becomes an overview. New tables: sal_deliveries, sal_delivery_lines, sal_sales_order_invoices; sales orders gain customer reference and notes.

- **22 Nov 2026:** Quotations get full actions: edit a draft, duplicate, cancel (withdraws a pending approval) and delete, from the list and the quotation page. Each is recorded in the audit log.
- **22 Nov 2026:** Sales quotations rebuilt: list with search and status tabs, multi-line quotation form, quotation page, branded quotation PDF emailed to the customer. Saving leads, opportunities and quotations now checks the ERP sales role (it was refused before), and a missing approval workflow shows a clear message.
- **22 Nov 2026:** Purchase order PDF on company branding, emailed to the vendor from the Purchase page; Purchase page layout reworked for phones.
- **22 Nov 2026:** Bank reconciliation: statement lines matched to customer receipts and vendor payments, with suggestions, split matches, explanations, auto-match and undo.
- **22 Nov 2026:** Financial Reports page: balance sheet, aged receivables and aged payables, with CSV and branded PDF exports.
- **22 Nov 2026:** Vendor directory (list, page, add, edit, deactivate, delete if unused, PDF list); Odoo contacts import handles list exports; search as you type across the app.
- **Nov 2026:** Banking module (statements, import with undo, inter-company transfers, fund requests, dashboard); invoice and credit note PDFs on company branding; Odoo invoice, employee and product imports; HRM module repaired and extended; employee exports.
- **Earlier:** Phases 0 to 3, accounting ledger and reports, invoicing, sales workflows, universal sidebar navigation (shared `use-navigation` hook across sidebar and header layouts).

---

### Closing tip

Keep prompts small, demand a plan first, review migrations and anything touching money, stock, tax or payroll line by line, and commit after every verified step.
