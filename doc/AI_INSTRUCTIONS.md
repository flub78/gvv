# AI Instructions for GVV Project

This file provides comprehensive guidance for AI assistants (Claude Code, GitHub Copilot, Gemini CLI, and others) when working with code in this repository.

---

## Project Overview

**GVV (Gestion Vol à voile)** is a web application for managing gliding clubs, developed in PHP since 2011. It handles member management, aircraft fleet management, flight logging, billing, basic accounting, flight calendars, and email communications. Currently used by 5-6 gliding associations.

- **Languages**: PHP 8.4, MySQL 5.x, HTML, CSS, JavaScript
- **Framework**: CodeIgniter 2.x (legacy version), Bootstrap 5 for UI
- **Database**: MySQL with migrations managed via CodeIgniter
- **Size**: ~100 controllers, extensive model layer, multi-language support (French, English, Dutch)
- **Status**: Deployed since 2011, stable, in maintenance mode

---

## Code Change Approval Policy

Get explicit approval before implementing code changes: the user reviews and approves proposed changes before they are applied.

When the user asks you to:
- **"Analyze"** → provide analysis and findings, without changing code
- **"Suggest a fix"** → describe the problem and propose a solution, without changing code
- **"Investigate"** → research and report findings, without changing code
- **"Propose"** → present recommendations, without changing code
- **"Review"** → provide feedback and suggestions, without changing code

**Only implement code changes when explicitly instructed:**
- ✅ "Apply the fix"
- ✅ "Implement this change"
- ✅ "Make these modifications"
- ✅ "Fix this issue"
- ✅ "Update the code"

**If unclear whether to implement, ASK FIRST.** The user wants to review and approve proposed changes before they are applied.

---

## Git Workflow: Branches and Pull Requests

GVV uses feature branches and pull requests reviewed on GitHub via the `gh` CLI, worked from a single checkout (no worktrees) — whichever branch is checked out in this repo is what `http://gvv.net/` serves, since it's bind-mounted to the same filesystem. Four commands support this workflow:

- **`/branch <description>`** — creates a branch from an up-to-date `main` (direct checkout in this same directory)
- **`/create-pr [title]`** — pushes the current branch and opens the GitHub pull request
- **`/pr-review <PR number>`** — reviews a PR's diff with the same criteria as `/code-review`, and posts a single synthesis comment on GitHub grouping every occurrence of a repeated problem into one remark instead of repeating it per location
- **`/merge-pr <PR number>`** — checks CI status and mergeability, performs a simple merge (no squash, no rebase) after explicit user confirmation, then deletes the branch

**When to propose this workflow**: propose `/branch` and `/create-pr` when a change generates a database migration, or touches more than 5 files. This is always a proposal, never automatic — never create a branch or a PR without the user explicitly agreeing, consistent with the Code Change Approval Policy above.

**Visible actions**: pushing, opening a PR, posting a `/pr-review` comment, and merging via `/merge-pr` are all visible on the shared GitHub repo — always confirm with the user before `/merge-pr` executes the merge.

---

## Environment Setup

Source the environment setup before running PHP commands; without it the wrong PHP version runs and commands fail:

```bash
source setenv-php8.sh   # PHP 8.4
```

---

## Common Development Commands

### Testing

```bash
# All phpunit test suites with no coverage - fast
./run-all-tests.sh

# All phpunit test suites with coverage - ~60 seconds
./run-all-tests.sh --coverage


# View coverage report
firefox build/coverage/index.html

# End to end tests
cd playwright; npx playwright test --reporter=line
```
### Local test server

It is installed at http://gvv.net/
Do not use localhost, it is not configured. 

### PHP Validation

```bash
# Validate individual file
php -l application/controllers/welcome.php

# Validate entire directory
find application/controllers -name "*.php" -exec php -l {} \;
```

### Test Organization

- **Unit Tests**: `application/tests/unit/` - Helpers, models, libraries, i18n
- **Integration Tests**: `application/tests/integration/` - Real database operations, metadata
- **Enhanced CI Tests**: `application/tests/enhanced/` - CI framework-dependent helpers/libraries (with enhanced mock CI environment)
- **MySQL Tests**: `application/tests/mysql/` - Real database CRUD operations

---

## High-Level Architecture

### Data-Driven Metadata System

GVV uses a **metadata-driven architecture** centered on `application/libraries/Gvvmetadata.php`. This class defines:

- Database field types, subtypes, and display properties
- Form element rendering (selectors, enumerations, currency, dates)
- Table view generation and formatting
- Input validation rules

**Critical**: When adding new features or modifying existing ones:
1. Define metadata in `Gvvmetadata.php` for proper field rendering
2. Use `$this->gvvmetadata->table()` for table views
3. Use metadata-aware helpers (`array_field`, `input_field`) for forms
4. Follow the established pattern: check logs for missing metadata definitions

### CodeIgniter 2.x MVC Pattern

```
/
├── index.php                    # Main entry point
├── setenv-php8.sh               # MUST run before PHP commands (PHP 8.4)
├── application/
│   ├── controllers/             # Request handling (~100 controllers)
│   ├── models/                  # Database operations (data + metadata)
│   ├── views/                   # HTML templates
│   ├── libraries/               # Business logic (Gvvmetadata.php is central)
│   ├── helpers/                 # Utility functions
│   ├── config/                  # Configuration files
│   │   ├── config.php           # Base URL, Google settings
│   │   ├── database.php         # Copy from database.example.php
│   │   ├── migration.php        # Update version after creating migration
│   │   └── routes.php           # URL routing
│   ├── migrations/              # Database migrations (numbered files)
│   ├── tests/                   # PHPUnit tests
│   └── third_party/             # External libraries (TCPDF, phpqrcode, etc.)
├── system/                      # CodeIgniter core (DO NOT MODIFY)
├── assets/                      # CSS, JS, images
├── themes/                      # UI themes
└── uploads/                     # User-uploaded files (needs +wx permissions)
```

### Development Workflow for New Features

Following `doc/development/workflow.md`:

0. **Design**:
   - Create markdown document in `doc/design_notes` to explain the new feature and its architecture.
   - Create plantuml diagram to explain complex design

1. **Database Migration**:
   - Define table in phpMyAdmin and export schema
   - Create migration in `application/migrations/` (numbered, e.g., `042_feature_name.php`)
   - Update `application/config/migration.php` to latest version number
   - Rebuild the initial schema of a fresh installation: `php bin/gvv_schema_initial.php` (with `GVV_TENANT=<club>` in shared hosting), then commit `install/gvv_init.sql` together with the migration. If a migration fails there, it would also fail on a fresh installation: fix the migration. The work database is prepared once per workstation with `bin/preparer_base_schema.sh`; if it is missing, ask the user to run it.

2. **Model Creation**:
   - Create in `application/models/`
   - Ensure `select_page()` returns primary key even if not displayed
   - Implement joins in `select_page()` for related data

3. **Metadata Definition**:
   - Add field definitions to `application/libraries/Gvvmetadata.php`
   - Define types, subtypes, selectors, enumerations
   - Check logs for missing metadata: `DEBUG - GVV: input_field(...) type=..., subtype=...`

4. **Controller Creation**:
   - Create in `application/controllers/`
   - Extend `CI_Controller` or `Gvv_Controller`
   - Use metadata for form/table generation

5. **Language Files**:
   - Add translations to `application/language/french/`, `english/`, `dutch/`

6. **Views**:
   - Use Bootstrap 5 classes
   - Leverage `$this->gvvmetadata->table()` for table views
   - Use `array_field()` and `input_field()` for proper field rendering

7. **Testing**:
   - Create PHPUnit tests in appropriate `application/tests/` directory
   - Aim for 75% code coverage
   - Update test configs if needed

### Legacy Code

- PHPUnit is the reference test framework for the project.
- Avoid major architectural changes - this is a maintenance-mode project

---

## Key Development Guidelines

1. **Environment**: ALWAYS `source setenv-php8.sh` before running PHP commands
2. **PHP version**: GVV targets PHP 8.4; tests are run under PHP 8.4 only
3. **Metadata-Driven**: Define field metadata in `Gvvmetadata.php` for proper rendering. **Exception**: `application/controllers/paiements_en_ligne.php` is an integration controller for HelloAsso online payments. It handles webhooks, checkout redirects, and payment state machines — not standard CRUD forms. It intentionally uses no gvvmetadata, no `input_field`/`array_field` helpers, and no `$this->gvvmetadata->table()` calls. Do not add gvvmetadata to this controller.
4. **Code Reuse**: Check existing code before creating new implementations
5. **Bootstrap UI**: Use Bootstrap 5 classes for all UI components
6. **Testing**: Write PHPUnit tests, aim for 75% coverage
7. **Migrations**: Always update `config/migration.php` after creating migration, then run `php bin/gvv_schema_initial.php` and commit `install/gvv_init.sql` with the migration (a PHPUnit test fails while the initial schema lags behind the code)
8. **Audit fields**: Every new database table MUST include `created_at`, `updated_at` (timestamps) and `created_by`, `updated_by` (user references) columns. These fields are mandatory for all tables.
9. **Multi-language**: Support French, English, Dutch in language files
10. **Permissions**: Web-writable directories need `chmod +wx` (logs, uploads, assets/images)
11. **No Composer**: Project uses manual dependency management (predates Composer)
12. **Database access**: Use the credential from configuration/database.php to analyze the database schema or data.
13. **Mockups**: Generate mockups in ASCII art, generate prototypes in self contained HTML files
14. **GUI**: Keep it as user friendly as possible. Never reject an action silently. The result of every action must be obvious to the user.
15. **Documentation**: Do not clutter the project root directory, generate markdown files under doc appropriate subdirectories
16. **PRD**: Limit the PRD documents to the description of requirements, no design elements.
17. **Design notes**: Stay minimalist and focused on architecture, do not describe the implementation. Only include code when it is necessary to understand the design. Use plantuml diagrams for database schemas and classes relationship when it is useful. Enforce clear separation of concerns between components.
18. **Progress tracking**: When working on an implementation plan avoid to create new documents. Do not create additional summaries, todo lists or work description, just update the plan. When adding a new feature or modification to a plan, restructure if necessary, so it does not appeared to be patched.
19. **Propagation**: When asked to modify a PRD also update the design document and plan if they exists. When asked to modify a design also update the PRD and plan if necessary. When asked to modify a plan, update design and PRD if they are impacted.
20. **Do only what instructed**: When you are asked to do something, only do what is requested, do not create additional documents, refactor, change design, implement code if not explicitly requested. If you have suggestions about improvements, refactoring, missing parts or documentations, ask for permission (see "Improvement Suggestions" below)
21. **Plantuml**: when generating diagrams, usually for design notes, manage them into separate files .puml, put them into a subdirectory named diagrams, generate the images and put a link in the design document. The images must appears embedded in the document on github. Before creating or modifying a diagram, read `doc/development/plantuml_conventions.md` and follow it: diagram types used in GVV, meaning of each arrow style, legend when a diagram departs from the convention. Every time a UML diagram is displayed in a document, add directly under the image a link to the internal conventions, pointing to the section of its diagram type: `*Conventions des diagrammes : [PlantUML dans GVV](<relative path>/development/plantuml_conventions.md#<type>).*`
22. **Implementation completion**: When you are working on a whole feature (PRP), before to claim completion, run a phpunit smoke test and a playwright smoke test demonstrating that you can access the feature. In case of failure, enable the development mode in index.php, reproduce the error and fix it. Keep the tests in the test suite for future regression testing. No needs to create migration tests if there are tests that check the feature based on the migration.
23. **Test users**: on the development platform, use the test users defined in the bin/create_test_users.sh script to do testing. If the users are not defined ask the permission to run the script.
24. **Line width**: Whenever possible, keep generated code lines within 80 characters. Exceptions are allowed when wrapping would hurt readability, e.g. tables or data arrays that cannot fit in 80 characters, long URLs or strings that must not be split.
25. **No database in git — ABSOLUTELY FORBIDDEN**: never add, commit or push a database dump, backup or export to the repository, whether production, copy of production, or test data, plain or compressed (`.sql`, `.sql.gz`, `.zip`, `.tar.gz`, `.csv` extracted from a table…), encrypted or not, in any directory. The repository is public on GitHub and its history keeps every file forever: a dump committed once leaks members' personal data and password hashes (see `doc/audit-securite/`). Keep dumps outside the git tree (scratchpad, `/var/lib/gvv`, backup storage). Before every commit, check `git status` and the staged file list for such files. The only exception is the initial schema `install/gvv_init.sql`, generated by `bin/gvv_schema_initial.php` (see Migrations). If a task seems to require committing a database, stop and ask the user.

---

## Improvement Suggestions

A small share of the effort goes into spotting improvements. They are proposed, never applied without approval (Code Change Approval Policy and guideline 20 still apply).

### As you go (on every implementation request)
- At the end of the answer, 0 to 3 suggestions at most, only if they deserve attention. No suggestion is better than a weak one.
- Do not explore on purpose: start from what was already read for the task.
- Reason at three levels:
  1. **Detail**: the code or screen being touched.
  2. **Feature**: the user journey this detail belongs to.
  3. **System**: does the project's organization still serve its goal? Ask:
     - Is something maintained twice, by hand (e.g. a document and its export, two equivalent screens, duplicated configuration)?
     - Has an artifact (document, export, tool, step) lost its reason to exist?
     - Does the user take a detour that a small change would remove?
     - Does the current request reinforce an organization that should be questioned?
- Before proposing, check `doc/suggestions.md`: do not propose again an idea that was refused, unless a new fact changes the picture (say so).
- Format, one line per suggestion: **[domain] idea**: benefit; cost S/M/L; first step.
- Then, for suggestions about the work in progress, ask the user to accept or reject them; for the others, ask whether they should be recorded in `doc/suggestions.md`. **Never write to that file without the user's approval**, including from the commands below.

### Domains
Project system and organization · architecture · development methods · interface and user journeys · features (preferably extensions requiring few changes) · performance · security · quality and tests · documentation.

### Suggestions file: `doc/suggestions.md`
- Ideas and improvement proposals that are not decided work live there (not in `doc/todo.md`, which holds decided work only).
- It is a reminder for future work: it records suggestions for other branches or other features than the work in progress. It is not a place to park decisions that have not been made.
- Suggestions about the work in progress never go there: the user accepts or rejects them. An accepted one becomes part of the current work (a step of its plan, or a change to its PRD or design); a rejected one is dropped.
- Keep it organized (index, sections by theme, one card per suggestion): see the structure at the top of the file.
- Never delete a costly, refused or postponed suggestion: change its status and record the reason. It may inspire a future project.
- An accepted suggestion that is done gets the status « faite », with the commit.

### Commands
- `/suggestions [scope] [type]`: suggestions from the recent context.
- `/audit-suggestions [sources] [type]`: step back, re-reads goals, PRDs, design notes and plans.
- `/review-architecture`, `/review-design`, `/review-dev-methods`: specialized reviews.

These commands do not go down to code level: that is the role of `/code-review`, `/pr-review` and `/security-audit`.

---

## Important Integration Patterns

### Form Generation with Metadata
```php
// In controller
$data = $this->model->get_record($id);
// In view - metadata handles rendering
echo $this->gvvmetadata->input_field('table_name', 'field_name', $value, $mode);
```

### Table Views with Metadata
```php
// Controller prepares data
$rows = $this->model->select_page($filters);
// View uses metadata for table generation
echo $this->gvvmetadata->table('view_name', $attrs, $filters);
```

### Selectors and Enumerations
Define in Gvvmetadata.php:
```php
$this->field['table']['field']['Subtype'] = 'selector';
$this->field['table']['field']['Selector'] = 'selector_function_name';
```

---

## Testing Philosophy

- **Fast iteration**: Use `./run-all-tests.sh` (no coverage) during development
- **Pre-commit**: Use `./run-coverage.sh` for coverage before commits
- **Full suite**: Use `./run-all-tests.sh --coverage` for comprehensive validation
- **Unit tests**: No database dependencies, test helpers/libraries in isolation
- **Integration tests**: Real database operations, test component interactions
- **Coverage target**: Aim for 75% overall
- **Never game the tests**: A test passes because the code implements the specification, never by any other means. The following are forbidden:
  - modifying, weakening, skipping or deleting a test to make it pass (changing an assertion, an expected value, a timeout, adding `markTestSkipped`/`test.skip`…);
  - overriding or tampering with comparison/equality operators, `__toString`, assertion helpers or test framework behavior so that a comparison succeeds;
  - keeping hidden state between calls (static variables, globals, call counters, files) so that the code returns what the test expects instead of computing it;
  - hard-coding the expected output for the inputs used by the tests (special-casing test values, ids, names or fixtures).

  If a test contradicts the specification, the PRD or the design, or seems impossible to satisfy without one of these tricks, stop and report the conflict to the user instead of working around it. A test may only be changed when the expected behavior itself has changed, and the change must be stated explicitly.
- **Test the behavior, not the source**: A test never reads or copies the application's source code to check it. If an existing test of this kind breaks during a refactoring, replace it with a behavior test (HTTP, model or Playwright); never bend the code to satisfy it. Do not test either that a file, class, method or parameter exists: such a test detects no bug.
  **Exception, architecture guards**: a test may scan the source when it enforces a project-wide rule that no behavior test can check (e.g. no hard-coded club file path, a single write point for a table). Its header comment states the rule and why behavior cannot check it. Existing guards, to keep: `UploadsNoDirectUrlTest`, `MultiClubsConfigAccessTest`, `ReservationsSingleWritePointTest`, `PlaywrightGvvPathsTest`, `MyMigrationCoreCompatibilityTest`. Reading the source to list what to test (`all-pages-smoke.spec.js`) or checking a generated deliverable (`SchemaInitialNiveauTest`) is also allowed.
- **Temporary tests**: Every times that you write a test to validate a modification evaluate if it is worth creating a phpunit test and adding it to the test base. Keep all phpunit tests that demonstrate that a bug has been fixed.
- **Database state**: Tests that touch the real database (integration/enhanced/mysql suites, Playwright) must leave it exactly as they found it — create their own fixtures and delete/deactivate everything they created, including on failure (teardown/afterAll), rather than relying on manual cleanup afterwards. They must not depend on the database's pre-existing state (row counts, specific members/sections/roles already present) to pass, since that state is shared and changes over time; query for what they need or create it themselves instead of assuming it exists. A test that must alter or drop shared rows/tables/columns (e.g. a migration reversibility test) must snapshot the affected data first and restore it identically afterwards (teardown/`finally`), preserving pre-existing rows untouched — never leave the table wiped or a shared flag (`is_default`, associations…) changed.
- **No credentials in tracked files**: Never hard-code database passwords or other secrets in tests, scripts or documentation committed to git (secret scanners such as GitGuardian flag them on pull requests). Playwright tests get the MySQL connection settings with `const { DB_CONFIG } = require('./helpers/gvv-config');`, which reads them from the untracked `application/config/database.php`; PHPUnit tests use the CodeIgniter database connection. When modifying a test that still hard-codes credentials, switch it to `DB_CONFIG`.
- **Filesystem state**: The same rule applies to files. Tests that write files (generated PDFs under `uploads/`, uploaded fixtures, exports…) must delete every file they created, including on failure, and must never modify or delete pre-existing files. When the web server writes the file as another user and the test runner cannot unlink it, treat that as a bug to fix (e.g. generate into a temp path the runner owns, or make the directory group-writable), not an acceptable leak.
- **Behavior description (Gherkin)**: Every new PHPUnit or Playwright test must carry, directly above the test, a description naming its feature and one scenario in Gherkin, written in French (`Scénario`, `Étant donné`, `Quand`, `Alors`, `Et`, `Mais`). When a test is modified and has no description yet, add one.

  **The description states the expected behavior, never the code.** The test itself depends on the code; its description must not. It is written from the point of view of a user or of a business rule, so that it stays true when the code is refactored: if the implementation changes but the behavior does not, the test may need adapting, but its description must remain valid as it stands. The description changes only when the expected behavior changes. It must therefore contain no class, method, table, column, route, CSS selector, role id or technical value. Test: could a club member or administrator who has never seen the code understand it and confirm it is the right rule?

  ```php
  /**
   * @feature Acceptation de documents
   * Scénario: Un membre dont la cotisation est trop ancienne n'est plus sollicité
   *   Étant donné un membre actif dans une section
   *   Et dont la dernière cotisation date d'il y a deux ans
   *   Quand un document à accepter est publié pour tous les membres
   *   Alors ce membre ne fait pas partie des personnes attendues
   *   Et le document ne lui est pas présenté
   */
  public function testResolveTargets_ExcludesMemberWithoutRecentCotisation()
  ```

  ```js
  /**
   * @feature Acceptation de documents
   * Scénario: Le membre voit le document qui lui est destiné
   *   Étant donné un document à accepter destiné à un membre
   *   Quand ce membre se connecte
   *   Alors le document apparaît dans ceux qu'il doit traiter
   */
  test('member sees the item on their dashboard', async ({ page }) => {
  ```

  Avoid, for instance: `Quand resolve_targets() est appelé`, `Alors la table licences contient une ligne`, `Quand je clique sur #target_mode_user`. The description documents the test on its own: it never mentions the test's result, and it does not depend on a run.
- **Test documentation**: `php bin/gen_test_docs.php` generates `doc/testing/test_docs.html` from the test sources, without running them and without showing their results. `./run-all-tests.sh` runs it at the end; a test added to Playwright alone therefore appears at the next run. The script warns about scenarios containing traces of code. The page is committed with the tests it documents. Do not edit it by hand: on a merge conflict, regenerate it. `.gitattributes` keeps the current version during a merge once `git config merge.ours.driver true` is set in the clone.
- **Test features**: Every test belongs to exactly one feature of the table below. Use a name from this table for `@feature`, either on the test or once for a whole file (in a comment attached to no test). Without `@feature`, the test goes to the first row, from top to bottom, with a keyword (case-insensitive regular expression, no `|` character) matching its file path. **Keep this table up to date**: when adding a feature or tests the table does not classify correctly, add or adjust a row, keeping specific rows above generic ones. `Socle technique` is the fallback for what belongs to no club feature.

<!-- test-features:start -->
| Feature | Mots-clés des fichiers |
|---|---|
| Documentation des tests | `gen_?test_?docs` |
| Documentation utilisateur | `GuideUtilisateur` |
| Paiements en ligne | `paiement` `helloasso` `FlagsCbParUsage` |
| Synchronisation agenda Google | `agenda.?google` `AgendaGoogle` `SecretBox` |
| Réservations | `reservation` `timeline` |
| Vols de découverte | `decouverte` `\bvd-` `VdBon` |
| Briefing passager | `briefing` |
| Acceptation de documents | `acceptance` |
| Documents archivés | `archived-?documents` `document-types` `AuditDocumentsEmail` |
| Alarmes et notifications | `alarm` `NotificationManager` |
| Listes de diffusion | `email.?list` `EmailExtract` `EmailHelper` |
| Newsletter | `newsletter` |
| Messages du jour | `motd` |
| Formulaires | `forms` `FormSubmission` |
| Formation | `formation` `suivi` `categorie-seance` |
| Maintenance des aéronefs | `maintenance` |
| Carnets de route | `carnet` |
| Facturation et tarifs | `facturation` `tarif` `produit` `ticket` `billing` `payeur` `achats` |
| Cotisations et licences | `licence` `cotisation` |
| Relances | `relance` |
| Comptabilité | `compt` `ecriture` `balance` `journal` `resultat` `bilan` `rapprochement` `reports` `adjustor` `CategorieModel` `AuditFinances` |
| Cartes de membre | `cartes-?member` |
| Membres | `membre` `mnumero` `adherent` `actif-par-section` |
| Calendrier et présences | `calendar` `presences` `deadlines` |
| Saisie des vols | `vols` `plane_flight` `glider-flights` `planeur` `horametre` `preparation` |
| Événements et qualifications | `event` |
| Terrains | `terrain` |
| Pages statiques | `pages_?statiques` `PagesModel` `pages_?emplacements` |
| Recherche dans le menu | `menu.?search` `recherche.?menu` |
| Tableau de bord | `dashboard` `shortcut` |
| Sections | `section` |
| Pièces jointes | `attachment` `upload` |
| Exports | `export` |
| Authentification et autorisations | `mots?_?de_?passe` `authoriz` `access-control` `auth-login` `login` `navigation-policy` `abraracourcix` `asterix` `goudurix` `obelix` `panoramix` `gaulois` `legacy-users` `roles` `DXAuth` |
| Pages publiques | `legal` |
| Configuration | `config` `parametres` `banniere` |
| Opérations serveur | `OperationsServeur` `operations-serveur` |
| Hébergement multi-clubs | `Resolveur_?Club` `Contexte_?Club` `Plateforme_?Clubs` `multi-?clubs` |
| Stockage des fichiers | `GvvStorage` `gvv_?paths` |
| Sauvegarde et migrations | `DatabaseRestore` `FileRotator` `migration` |
| Socle technique | `.` |
<!-- test-features:end -->

---

## Common Pitfalls to Avoid

1. **Don't skip `source setenv-php8.sh`** - PHP version mismatch causes failures
2. **Don't modify `system/`** - It's CodeIgniter core
3. **Don't create new patterns** - Follow established CodeIgniter 2.x conventions
4. **Don't skip metadata** - Tables/forms won't render correctly without it
5. **Don't forget migration version** - Update `config/migration.php` after creating migration, and rebuild `install/gvv_init.sql` with `php bin/gvv_schema_initial.php`
6. **Don't duplicate code** - Extensive codebase likely has what you need
7. **Don't use Composer** - Project uses manual dependency management
8. **Only build what explicitly asked for** - Never assume, add or change features, infra or logic without a clear request in the PRD or plan to do so.
9. **No Over-Engineering** - Do not introduce features, logs, collections or automation unless directly specified.

---

## Multi-Language Support

All user-facing strings must be defined in language files:
- `application/language/french/` (primary)
- `application/language/english/`
- `application/language/dutch/`

Use: `$this->lang->line('key_name')` in controllers/views

---

## File Permissions

Ensure these directories are web-writable:
```bash
chmod +wx application/logs
chmod +wx uploads
chmod +wx assets/images
```

---

## Third-Party Libraries

Located in `application/third_party/`:
- **TCPDF**: PDF generation
- **phpqrcode**: QR code generation
- **Google API**: Google integration

Handle with care - these are external dependencies.

---

## Prompt Guidelines

When working with AI assistants on GVV:

1. **Reference context**: "Context: GVV project (see AI_INSTRUCTIONS.md)"
2. **Be specific**: Focus on exact requirements, not general architecture
3. **Show integration**: Explain how changes connect to existing GVV components
4. **Work incrementally**: Break complex changes into reviewable steps
5. **Ask when unclear**: Request clarification before proceeding
6. **Reuse first**: Check existing implementations before writing new code
7. **Cleanup after yourself**: Delete all temporary tests

---

## Documentation

Key documentation files:
- `README.md` - Project overview, installation, updates
- `doc/AI_INSTRUCTIONS.md` - This file - comprehensive AI assistant guidance
- `doc/gemini-cli.md` - Gemini CLI usage guide for large codebase analysis
- `doc/development/workflow.md` - Feature development workflow
- `doc/development/phpunit.md` - Testing details

---

# LLM-Specific Instructions

## Claude Code Specific Instructions

When working with Claude Code (claude.ai/code):

### Large Codebase Analysis

For whole-codebase analysis with the Gemini CLI, see **`doc/gemini-cli.md`**. It covers:

- Analyzing entire codebases or large directories
- Comparing multiple large files  
- Understanding project-wide patterns or architecture
- Checking if specific features, patterns, or security measures are implemented
- Verifying the presence of certain coding patterns throughout the codebase

The Gemini CLI document provides detailed syntax, examples, and GVV-specific use cases for effective large-scale code analysis.

---

## GitHub Copilot Specific Instructions

**No specific instructions for GitHub Copilot at this time.**

Follow the general guidelines and project conventions outlined in this document.

---

## Gemini CLI Specific Instructions

For comprehensive Gemini CLI usage instructions, refer to **`doc/gemini-cli.md`**.

This includes:
- File and directory inclusion syntax using `@` notation
- Implementation verification examples
- GVV-specific use cases and patterns
- When to use Gemini CLI vs other tools
- Best practices for large codebase analysis

---

## Other AI Assistants

**No specific instructions for other AI assistants at this time.**

Follow the general guidelines and project conventions outlined in this document.

