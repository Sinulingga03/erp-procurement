# Decisions & Audit Log — Smart Request-to-Quotation (PRD v0.1)

## Phase 0 Audit — 2026-11-10

**Scope**: Audit `erp_procurement` against PRD "Smart Request-to-Quotation" (attached). Per PRD §17: "Langkah pertama bukan menulis kode, melainkan membaca skema, migrasi, dan ERD yang ada, lalu melaporkan mana yang bisa dipakai ulang, mana yang perlu diubah, dan mana yang belum ada."

---

## 1. Existing Schema vs PRD Requirements

### 1.1 Tables That Exist & Can Be Reused (with modifications)

| Table | Current Columns | PRD Required Additions | Action |
|-------|----------------|------------------------|--------|
| `requests` | id, request_number, customer_id, vessel_id, pic_id, request_date, status, notes, timestamps, deleted_at | `ordered_by` (string), `source_attachment_id` (FK→attachments), `extraction_status` (enum: extracting/needs_review/in_pricing/…), `version` (unsigned int, optimistic lock) | **ALTER** — add columns, UNIQUE(customer_id, request_number) |
| `request_items` | id, request_id, item_id, quantity, notes, timestamps | `line_no` (int), `name_raw` (string — original PDF text), `item_id` → nullable (pending master match), `qty` → rename `quantity` or add alias, `unit_id` (FK), `spec` (text), `needs_review` (boolean), `version` (int) | **ALTER** — add columns, change `item_id` nullable, add index on `request_id`+`line_no` |
| `quotations` | id, quotation_number, request_id, company_id, pic_id, quotation_date, status, current_revision, notes, timestamps, deleted_at | No new columns (header-level fields move to `quotation_revisions`) | Keep as-is |
| `quotation_revisions` | id, quotation_id, revision_number, company_id, pic_id, revision_date, revision_reason, changes_summary, status, timestamps | `tax_mode` (enum: none/inclusive/exclusive), `tax_rate_id` (FK→tax_rates), `tax_rate_snapshot` (decimal), `subtotal`, `tax_amount`, `total`, `print_remark_columns` (JSON), `approved_by` (FK→users), `approved_at`, `return_reason` (text) | **ALTER** — add columns |
| `quotation_items` | id, quotation_revision_id, item_id, quantity, unit_price, total_price, notes, timestamps | `request_item_id` (FK), `price_option_id` (FK→price_options, nullable), `unit_price` (already), `markup_pct` (decimal nullable), `qty` (alias/rename of quantity), `line_subtotal` (decimal) | **ALTER** — add columns |
| `items` | id, code, name, unit_id, category, reference_price, description, is_active, timestamps, deleted_at | Add `normalized_name` (computed/stored for FULLTEXT), `alias` relation to `item_aliases` | **ALTER** — add `normalized_name` |
| `customers` | id, code, name, address, phone, email, npwp, contacts, is_active, timestamps, deleted_at | No new columns | Keep |
| `vessels` | id, customer_id, code, name, type, imo_number, is_active, timestamps, deleted_at | No new columns | Keep |
| `companies` | id, code, name, type, address, phone, email, npwp, bank_accounts, logo_path, kop_surat_path, numbering_formats, is_active, timestamps, deleted_at | No new columns (template per PT/CV already in `numbering_formats`) | Keep |
| `users` | id, name, email, email_verified_at, password, remember_token, timestamps | No new columns | Keep |
| `units` | id, code, name, is_active, deleted_at, timestamps | No new columns | Keep |
| `attachments` | id, attachable_type, attachable_id, file_name, file_path, file_type, uploaded_by, timestamps | Add `kind` (enum: pdf_source/quo_pdf/other), `original_name`, `mime`, `size`, `sha256`, `owner_type`/`owner_id` (parallel to attachable for domain clarity) | **ALTER** — add columns, keep polymorphic for backward compat |
| `status_histories` | id, model_type, model_id, from_status, to_status, changed_by, reason, timestamps | Matches PRD "status_histories, audit_logs sesuai PRD utama" | Keep |
| `activity_log` | id, log_name, description, subject_type, event, subject_id, causer_type, causer_id, properties, batch_uuid, timestamps | Serves as `audit_logs` (per PRD) | Keep |
| `document_counters` | id, company_id, document_type, year, last_number, timestamps | Used by `DocumentNumberService` | Keep |

---

### 1.2 Tables That Do NOT Exist (Must Create via Migrations)

| Table | Purpose (PRD §6) | Key Columns |
|-------|------------------|-------------|
| `request_remark_columns` | Definisi kolom remark per request | id, request_id, position, label, print_on_quotation, print_order, print_label |
| `request_item_remarks` | Nilai remark per item per kolom | id, request_item_id, column_id, value |
| `price_options` | Entitas pembanding harga per item | id, request_item_id, kind (vendor/brand/other), label, vendor_id?, brand?, cost_price, price_includes_tax, lead_time_days, valid_until, note, source (manual/history/quotation/import), is_selected, created_by, timestamps |
| `tax_rates` | Konfigurasi tarif pajak (bukan konstanta) | id, name, rate (decimal 5,4 e.g. 0.1100), active, valid_from, valid_to; seed: 0%, 10%, 11%, 12% |
| `extraction_runs` | Jejak ekstraksi PDF untuk debugging | id, request_id, attachment_id, method (text/ocr/llm), parser_version, status, raw_output (JSON), field_confidence (JSON), duration_ms, error |
| `item_aliases` | Alias nama item untuk pencarian & saran | id, item_id, alias, alias_normalized; unique(item_id, alias_normalized) |
| `quotation_print_remark_columns` (or use JSON in quotation_revisions) | Pilihan remark yang dicetak per revisi | Covered by `quotation_revisions.print_remark_columns` JSON |

---

### 1.3 Indexes & Constraints to Add

- `requests`: `UNIQUE(customer_id, request_number)`
- `request_items`: `INDEX(request_id, line_no)`, `item_id` nullable
- `price_options`: `INDEX(request_item_id)`, partial unique for `is_selected = 1` per `request_item_id` (enforced in app + test)
- `quotation_items`: `INDEX(request_item_id)`, `INDEX(price_option_id)`
- `extraction_runs`: `INDEX(request_id)`, `INDEX(attachment_id)`
- `item_aliases`: `FULLTEXT(alias_normalized)` or `INDEX(alias_normalized)`
- All money columns: `DECIMAL(15,2)` (already used in `stock_movements.quantity`, `customer_po_items.total_price`, etc.)

---

## 2. Controllers & Routes — Current vs Required

| Area | Current | PRD Required | Gap |
|------|---------|--------------|-----|
| `RequestController` | Basic CRUD (index, create, store, show, edit, update, destroy) | PDF upload endpoint, extraction status polling, review/confirm screen, manual item management, ownership filter, optimistic lock on edit | **Large** — need new actions + policies |
| `QuotationController` | Basic CRUD | Pricing page (items + price_options + tax), remark column picker, submit-for-approval, approve/return (Admin), print QUO (template per company), revision flow | **Large** — new actions + policies |
| Routes | RESTful only | Custom: `POST requests/upload-pdf`, `GET requests/{r}/extraction-status`, `POST requests/{r}/confirm-extraction`, `POST requests/{r}/save-pricing`, `POST quotations/{q}/submit`, `POST quotations/{q}/approve`, `POST quotations/{q}/return`, `POST quotations/{q}/revise`, `GET quotations/{q}/print` | **Add** via `Route::resource` + custom |
| Policies | None visible | `RequestPolicy` (owner or admin), `QuotationPolicy` (admin for approve/return, owner for pricing) | **Create** |

---

## 3. Frontend (Vue/Inertia) — Current vs Required

| Page | Current | PRD (§8) | Gap |
|------|---------|----------|-----|
| `Requests/Index.vue` | Basic table/list | Single-page dashboard: search bar, "Saya ▾" filter, status filter, "+ Unggah PDF", expandable rows with inline items, pricing panel, tax radio, remark checkboxes, totals, actions (cetak QUO, minta approval, tambah file) | **Replace entirely** |
| `Requests/Create.vue` | Manual form | Not used — creation via PDF upload or manual "add item" in dashboard | **Remove/Repurpose** |
| `Quotations/Create.vue` | Basic form | Not used — quotation born from request pricing | **Remove/Repurpose** |
| `Quotations/Show.vue` | Read-only | Admin crosscheck view: PDF side-by-side, items, price_options, tax, remark picker, approve/return buttons | **New** |
| Print QUO | `PrintController@quotation` | Template per PT/CV (kop, nomor, rekening) | **Extend** |

---

## 4. PDF Extraction Pipeline — Missing Entirely

| Component | PRD §9 | Status |
|-----------|--------|--------|
| Queue job (`ExtractPdfJob`) | Laravel queue, status monitorable in UI | ❌ |
| Text extractor (Smalot/pdftotext) | First pass | ❌ |
| OCR fallback (Tesseract ind+eng) | When text empty/sparse | ❌ |
| Parser templates per customer | `app/Extraction/Templates/{Customer}.php` | ❌ |
| LLM fallback (cloud, opt-in) | `EXTRACTION_ALLOW_CLOUD_LLM=false` default | ❌ |
| Master matching (vessel, customer, item aliases) | Suggestions with confidence scores | ❌ |
| `extraction_runs` logging | Every attempt recorded | ❌ |

---

## 5. Business Logic Gaps

| Rule (PRD §7) | Current | Gap |
|---------------|---------|-----|
| UNIQUE(customer_id, request_number) | Not enforced | Add migration + validation |
| One `price_options.is_selected = 1` per item | N/A (table missing) | App-level + test |
| Optimistic locking (`version` column) | Missing on `requests`, `request_items` | Add column + check on update |
| Ownership: `pic_id` set on confirm, immutable except Admin | `pic_id` exists on `requests` but not enforced | Policy + controller |
| Tax rate snapshot on revision | `quotation_revisions` missing tax fields | Add columns |
| Revisions copy previous + reason | Basic revision exists, no tax/remark copy | Extend `QuotationController@store` for revision |
| Attachments stored outside public, SHA-256 | `attachments` table lacks sha256, kind, original_name | Add columns + storage config |

---

## 6. Data Mapping Notes (PRD §5)

| PRD Term | erp_procurement Table | Notes |
|----------|----------------------|-------|
| "PT/CV milik perusahaan" | `companies` | `type` column distinguishes |
| "Kapal" | `vessels` | Belongs to `customers` |
| "Customer / Pemesan" | `customers` | `vessels.customer_id` links |
| "PIC/Purchasing" | `users` (role: purchasing) | `requests.pic_id` |
| "Admin" | `users` (role: finance-admin / it-admin) | Per user prefs |
| "Super Admin" | `users` (role: super-admin) | |
| "Logistik, Finance" | `users` (role: logistics / finance) | Read-only on this module |
| "Harga biaya (vendor)" | `price_options.cost_price` | New |
| "Harga jual (QUO)" | `quotation_items.unit_price` | Existing, add `markup_pct` |

---

## 7. Phase 0 Conclusion & Recommendation

**Compatibility**: ~60% schema reusable with additive migrations. No destructive changes needed. Core tables (`requests`, `quotations`, `quotation_revisions`, `quotation_items`, `items`, `customers`, `vessels`, `companies`, `users`, `units`, `attachments`, `status_histories`, `document_counters`) align with PRD entities.

**Required Work (Additive Only)**:
1. **Migrations** (Phase 1): 7 new tables + 4 ALTERs + indexes + seed `tax_rates`.
2. **Policies & Authorization** (Phase 1): `RequestPolicy`, `QuotationPolicy`.
3. **Controllers** (Phases 2–4): Extend `RequestController`, `QuotationController` with workflow actions.
4. **Queue/Extraction** (Phase 3): Job, parsers, OCR, templates, `extraction_runs` logging.
5. **Frontend** (Phases 2–5): Single-page dashboard (Vue), mobile-responsive, auto-save pricing, remark picker.
6. **Print** (Phase 6): Template per `companies.numbering_formats`, remark columns from JSON.

**Risks**:
- PDF extraction accuracy depends on customer format samples (§11: "Contoh PDF PR/Request dari 5 customer terbanyak" — **need from product owner**).
- Tax rounding rule confirmed per-dokumen (PRD §13: "Pembulatan pajak: per total dokumen (IYA PERDOKUMEN)").
- Item master creation from PDF: PRD says "NAMA ITEM BARANG YANG DI EXTRACT DARI PDF LANGSUNG SIMPAN SEBAGAI MASTER DATA" (open question §13) — **needs decision**.

---

## 8. Next Steps (Per PRD §17)

| Phase | Deliverable | Approval Gate |
|-------|-------------|---------------|
| 0 | **This audit report** (✓ done) | **Product owner reviews & approves** |
| 1 | Migrations + seeders (tax_rates) | Run on dev, verify no data loss |
| 2 | Single-page UI with manual input, ownership, status flow | PIC can create/edit own requests on PC & mobile |
| 3 | PDF upload, extraction, review screen | 5 test formats hit accuracy target |
| 4 | Pricing, tax, price_options, remark picker | §5.4 examples pass tests |
| 5 | Smart suggestion + Accurate history import | Suggestions appear < 300 ms p95 |
| 6 | Approval, print QUO, revision; pilot 1–2 PIC | One real QUO printed from full flow |

---

**Awaiting product owner approval to begin Phase 1 (migrations).**