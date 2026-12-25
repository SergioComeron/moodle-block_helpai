# AGENTS.md — block_helpai

Guide for contributors and coding agents working on the HelpAI Moodle block.

## Architecture overview

`block_helpai` is a course-only Moodle block (Moodle 4.5–5.3). Students ask questions about PDF **resource** files in the current course. Text generation goes through Moodle `core_ai` (`generate_text`) when a site provider is configured. A legacy site OpenAI key is used only when `core_ai` cannot run.

Request path:

1. `block_helpai.php` renders Mustache templates and loads AMD modules.
2. AJAX web services in `db/services.php` enforce login, `block/helpai:askquestion`, AI policy, and the daily cap.
3. `pdf_processor` lists PDFs the current user can see (`uservisible` + `mod/resource:view`).
4. Hybrid mode: `local_search` ranks cached extracts and may return snippets without calling AI. Otherwise `pdf_selector` chooses which files/extracts to send.
5. `ai_handler` builds a delimited prompt and calls `core_ai_client` or the legacy OpenAI client.
6. Answers go to personal chat history (`block_helpai_history`) and the teacher log (`block_helpai_questions`).

Schemas are stored once per course module in `block_helpai_schemas` and reused by every user who can see that PDF.

## Key files

| Path | Role |
|---|---|
| `block_helpai.php` | Block class, capability gate, AMD init |
| `settings.php` | Site settings (`core_ai` notes, search mode, daily cap, legacy key) |
| `classes/ai_handler.php` | Search modes, prompts, `core_ai` / OpenAI dispatch |
| `classes/core_ai_client.php` | Moodle AI subsystem wrapper |
| `classes/pdf_processor.php` | Course PDF discovery and per-user visibility |
| `classes/pdf_selector.php` | Rank and cap PDFs sent for one ask |
| `classes/local_search.php` | Keyword index search and snippets |
| `classes/pdf_indexer.php` | Extract cache, search index, schema invalidation |
| `classes/question_log.php` | Teacher log, daily cap, per-user lock |
| `classes/external/*.php` | AJAX web services |
| `classes/privacy/provider.php` | Privacy API export/delete |
| `classes/observer.php` | Cache cleanup on resource/course events |
| `templates/*.mustache` | Boost markup |
| `amd/src/*.js` | Chat and schemas UI (rebuild `amd/build/` after edits) |
| `styles.css` | Boost / Bootstrap tokens only — see `docs/DESIGN.md` |
| `lang/en/block_helpai.php` | English strings shipped with the plugin |
| `tests/` | PHPUnit |
| `.github/workflows/moodle-ci.yml` | Moodle Plugin CI |

Product, design, and security notes: `docs/PRODUCT.md`, `docs/DESIGN.md`, `docs/SECURITY.md`.

## Branching model

- Day-to-day work and pull requests target **`dev`**.
- **`main`** is updated only by a pull request from `dev` when cutting a release.
- Do not open feature PRs against `main`.

## Verify (end-to-end)

Run these from a Moodle root that contains this plugin at `blocks/helpai`, with `moodle-plugin-ci` on `PATH` (or use the equivalent Moodle binaries). PHP 8.3. After any AMD source change, rebuild before grunt.

```bash
# 1. PHP syntax
moodle-plugin-ci phplint blocks/helpai

# 2. Moodle coding standard
moodle-plugin-ci phpcs --standard=moodle --max-warnings 0 blocks/helpai
# Native equivalent from Moodle root:
# vendor/bin/phpcs --standard=moodle blocks/helpai

# 3. Plugin validation and upgrade savepoints
moodle-plugin-ci validate blocks/helpai
moodle-plugin-ci savepoints blocks/helpai

# 4. PHPUnit
moodle-plugin-ci phpunit --fail-on-warning
# Native equivalent from Moodle root, after phpunit init:
# vendor/bin/phpunit --testsuite block_helpai_testsuite

# 5. Mustache templates
moodle-plugin-ci mustache blocks/helpai

# 6. AMD / grunt — amd/build must match amd/src
# Rebuild after editing amd/src:
npx grunt amd --root=blocks/helpai
moodle-plugin-ci grunt -t amd blocks/helpai
```

GitHub Actions (`.github/workflows/moodle-ci.yml`) runs the same checks on Moodle 4.5, 5.0, 5.2, and 5.3 (MariaDB), plus PostgreSQL on 4.5 and 5.3.

UI changes also require rendered desktop and mobile screenshots — see `docs/DESIGN.md`.

## Language packs

Ship only `lang/en/`. Other languages are maintained in AMOS, not in this repository. Do not add `lang/es/` or other locale directories.
