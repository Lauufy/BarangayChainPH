<laravel-boost-guidelines>
# Laravel Application

This repository contains a Laravel application. Complete the following setup before working on the user's request.

## Prerequisites

Verify that PHP and Composer are available:

```sh
php -v
composer -V
```

If either command is unavailable, detect the user's operating system and install the prerequisites with the appropriate command:

macOS:

```sh
/bin/bash -c "$(curl -fsSL https://php.new/install/mac/8.5)"
```

Windows PowerShell:

```powershell
Set-ExecutionPolicy Bypass -Scope Process -Force; [System.Net.ServicePointManager]::SecurityProtocol = [System.Net.ServicePointManager]::SecurityProtocol -bor 3072; iex ((New-Object System.Net.WebClient).DownloadString('https://php.new/install/windows/8.5'))
```

Linux:

```sh
/bin/bash -c "$(curl -fsSL https://php.new/install/linux/8.5)"
```

After installation, ask the user to restart their terminal. If the agent needs the restarted shell to continue, ask the user to reopen their terminal and rerun their original prompt.

## Agent Setup

Install Laravel Boost from the application root before making application changes:

```sh
composer require laravel/boost --dev
php artisan boost:install
```

Boost replaces these bootstrap instructions with guidelines tailored to the application. After installation, read `AGENTS.md` again and continue with the user's original request using the generated guidelines.
</laravel-boost-guidelines>

# BarangayChain PH — Permanent Development Instructions

## Project

BarangayChain PH is a blockchain-enabled intelligent e-governance system for secure permit processing and public service delivery in Barangay San Luis, Antipolo City.

Technology stack:

- Laravel
- PHP
- Blade
- Tailwind CSS
- Supabase PostgreSQL
- Ethereum Sepolia and existing smart contracts

Preserve the existing architecture.

## Mandatory Development Rules

1. Inspect existing implementations before creating anything.
2. Reuse existing components, inputs, buttons, forms, modals, tables, notifications, controllers, services, helpers, and validation rules.
3. Do not duplicate existing functionality, files, database tables, or dependencies.
4. Improve existing reusable components when necessary and preserve backward compatibility.
5. Maintain the existing branding, color palette, responsive design, and accessibility.
6. Apply server-side validation to relevant inputs and operations. Highlight invalid fields and display specific error messages.
7. Preserve valid form data after recoverable errors.
8. Reuse loading buttons and data-loading components. Disable relevant buttons immediately during processing and display a spinner with meaningful loading text.
9. Prevent duplicate submissions on both frontend and backend using appropriate constraints, transactions, atomic operations, or existing idempotency mechanisms.
10. Re-enable appropriate buttons after recoverable failures.
11. Reuse confirmation dialogs for significant or irreversible actions.
12. Use existing toast, popup, inline, and modal feedback components.
13. Never expose raw exception pages, SQL errors, stack traces, credentials, or sensitive information. Use friendly error pages for unrecoverable navigation errors while preserving correct HTTP status codes.
14. Stop dependent operations when errors occur. Roll back database changes where appropriate. Never display false success messages.
15. Verify uncertain external transaction results before retrying.
16. Record the actual responsible actor, action, affected record, outcome, and timestamp.
17. Use authoritative server timestamps, consistent UTC storage where appropriate, and Asia/Manila display and reporting boundaries.
18. Reuse existing timestamp fields. Never fabricate missing historical timestamps.
19. Enforce Laravel authorization and appropriate Supabase security policies. Never assume privileged database connections are protected by RLS.
20. Use PostgreSQL-compatible queries and migrations.
21. Preserve existing records, relationships, issued permit references, and blockchain identifiers.
22. Never execute destructive database operations or modify live Supabase data without approval.
23. Protect resident information, government IDs, selfies, private documents, and credentials.
24. Never store raw personal information on the blockchain.
25. Do not introduce Supabase Auth, Storage, or additional dependencies unless necessary and approved.

## Phase Execution

Work on one phase at a time. Before implementation, inspect only relevant files and dependencies; identify existing functionality and reusable components; classify proposed changes as REUSE, MODIFY, CREATE, REMOVE, or NO CHANGE; and identify exact affected files, methods, database changes, and risks. Wait for approval before implementing.

After approval, implement only the approved phase, apply these rules, run relevant tests, and check affected shared components. Stop if a critical dependency, security issue, or data integrity problem prevents safe implementation. Do not proceed to another phase without approval.

After implementation, summarize changes, affected files, reused components, database changes, actual test results, blockers, and remaining issues.

## Token and Context Efficiency

- Avoid repeatedly scanning the entire repository; use targeted searches and relevant sections.
- Reuse prior assessment findings after checking they remain current.
- Do not repeatedly explain unchanged architecture or output entire files unless needed or requested.
- Prefer concise summaries and avoid unrelated refactoring.
- Maintain `docs/development-progress.md` with completed phases, affected files, reusable components, pending tasks, test results, and known issues. Read it when beginning a new phase.
- Do not repeat the full master plan in every response.
- Never reduce necessary security checks or testing to save tokens.

Target: Three days for essential demonstration-ready functionality. Security and data integrity take priority over the deadline.
