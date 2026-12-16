@AGENTS.md


Phase 2 is finished: its spec is archived at /docs/archive/PHASE2_IMPLEMENTATION_SPEC.md and its log is /CDC/PHASE2_PROGRESS.md. New frontend code is JavaScript (.jsx). DB is MySQL only. Admin actions must be audit-logged.

Phase 3: P0 and PU are merged into main; later Phase 3 work lives on its own branches (see /CDC/PHASE3_PROGRESS.md and /CDC/PHASE3_DECISIONS.md). Later decisions are in /CDC/DECISIONS.md. Rules: new frontend files are .js/.jsx; MySQL only; every admin or mentor change is audit-logged; reuse EligibilityService, BlockingPolicy, MailDispatchService, AuditService, SettingsService, ExportService, SpreadsheetImportService; never send real mail in development (MAIL_MAILER=log); commit as the CDC account with no AI trailer; the owner merges pull requests.
