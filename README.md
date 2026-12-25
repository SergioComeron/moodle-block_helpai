# HelpAI Block for Moodle

A Moodle 4.5–5.3 block (`block_helpai`) that lets students ask questions about the PDF resources in **this course**. Text generation goes through Moodle's native AI subsystem (`core_ai` / `generate_text`), so the site uses whichever provider the administrator configured — for example `aiprovider_xai` (Grok). A legacy OpenAI API key remains available only as a fallback when `core_ai` has no generate-text provider. There is no author-side billing, licence server, Stripe integration, or phone-home.

**Owner:** Sergio Comerón  
**Release:** 1.8.0 (MATURITY_BETA)

---

## Moodle AI provider (preferred)

HelpAI calls `\core_ai\manager::process_action()` with a `generate_text` action. Configure the provider at **Site administration → General → AI → AI providers**.

- No separate HelpAI API key is required when `core_ai` is enabled and a generate-text provider is configured.
- If `core_ai` is missing, disabled, or has no provider, HelpAI returns a clear error unless a legacy OpenAI key is set.
- Users must accept Moodle's AI usage policy. HelpAI opens Moodle's standard AI policy dialogue when needed. Course-level AI tool switches are honoured on Moodle 5.1+.

## Legacy OpenAI key (fallback)

HelpAI still accepts a **site-level** OpenAI key (`block_helpai/openai_apikey`) for sites that have not configured `core_ai`.

- The Moodle site (the institution) owns the key and pays OpenAI.
- The key is stored as a password-style admin setting (`admin_setting_configpasswordunmask`).
- The plugin never logs the key.
- This plugin does **not** sell licences, meter usage for the author, or send telemetry.

Configure plugin defaults at: **Site administration → Plugins → Blocks → HelpAI**.

## Socratic Tutor Mode

**Socratic Tutor Mode** can be enabled as a plugin default and overridden on each block instance.

When it is on, the system prompt tells the tutor to:

- Ground all guidance strictly in the course's visible material and PDFs.
- Guide the student with progressive hints, conceptual questions, and step-by-step checks rather than giving direct final answers or solving homework or quiz questions outright.
- Politely decline off-syllabus questions and redirect the student back to the course material.

---

## What it costs (the AI provider, not this plugin)

The institution pays the configured AI provider. HelpAI does not bill, meter, or take a cut. When the legacy OpenAI key is used, prices change; check [OpenAI’s pricing](https://platform.openai.com/docs/pricing). Figures below use **GPT-4o** as of 2026: about **$2.50 / 1M input tokens** and **$10 / 1M output tokens**. Output is capped at 1 200 tokens (~$0.01). **Input is the expensive part** because each ask attaches up to 3 PDFs.

Rough cost **per student question** (AI-only):

| What is sent | Ballpark |
|---|---|
| 1–2 small PDFs (a few pages) | **$0.02–0.05** |
| 2–3 typical lecture PDFs (tens of pages) | **$0.10–0.25** |
| Near the 3-file / 20 MB cap | **$0.50+** |

Generating a **schema** is about the same as one one-PDF question.

Worked examples (order of magnitude, not a quote):

- **Pilot, light use:** 100 students × 5 questions/week × $0.15 ≈ **$75/week** (~$300/month).
- **If everyone hits the default cap of 20/day:** 100 students × 20 × $0.15 = **$300/day**. Unlikely, but that is why the cap exists.
- Teachers with `block/helpai:viewhistory` are **not** capped; they can spend more.

What actually limits spend today: daily cap (default 20), max 3 PDFs per ask, 20 MB total, and hybrid mode (local search first; a keyword hit can answer with ranked PDFs and snippets and skip the AI provider). There is **no token dashboard** in the plugin; use the OpenAI usage page.

---

## Daily limit

Students are limited to a number of questions **per user, per course, per day**.

- Admin setting: **Daily questions per student** (`block_helpai/dailylimit`).
- Default: **20**. Set to **0** for no limit.
- Enforced on the server **before** the AI provider is called.
- Hitting the cap returns a translated error. English ships in `lang/en`; other languages come from AMOS.
- **Teachers, editing teachers and managers are not subject to this cap.** Anyone with `block/helpai:viewhistory` is exempt. That is the Moodle-idiomatic option: the same roles that can read the course question log are not blocked as students.

The day boundary uses the current user’s midnight (`usergetmidnight`).

---

## Question log (teacher view)

Every ask is stored in `block_helpai_questions`:

- course, user, question, student-facing answer/summary, timestamp
- whether AI was used
- outcome: answered, not in materials, daily limit, error, or no PDFs

Raw OpenAI request/response payloads are **not** stored.

Teachers open the log from the block (**Question log**) if they have `block/helpai:viewhistory` (editing teacher, teacher, manager). The report lists questions, filterable by user.

Students still have a personal chat history (`block_helpai_history`) they can clear. Clearing chat does **not** delete the teacher log. GDPR export/delete covers both tables.

---

## Stay inside the course

- Only PDF **resource** files in the course where the student is asking are considered.
- Hidden or otherwise unavailable activities are dropped (`uservisible` + `mod/resource:view`).
- PDFs from other courses are never sent to the model.
- If the course PDFs do not contain the answer, the assistant must say so and must not invent. When they do contain it, the reply points at the PDF.

---

## Features

- Chat UI for questions about course PDFs
- Two search modes:
  - **AI only** (default): list every visible PDF title, then send only the most relevant files or extracts (default 3, 20 MB total). With the legacy OpenAI key, GPT-4o / GPT-4 Turbo can receive PDF files; if the model rejects file input, HelpAI falls back to extracted text.
  - **Hybrid**: local keyword search ranks indexed PDFs for this user. On a hit, HelpAI returns the matching PDF titles and short snippets **without** calling the AI provider. If local search finds nothing useful, AI answers from extracted text. Indexing needs extractable PDF text (`pdftotext` or the PHP fallback).
- **Moodle `core_ai` always sends extracted PDF text**, in both search modes. `generate_text` accepts a single text prompt, so image-only PDFs with no extractable text cannot ground an answer.
- PDF schemas/outlines are stored **once per course module** and reused by everyone in the course. Generate and view still check **that user’s** PDF visibility (`uservisible` + `mod/resource:view`). A hidden PDF’s schema is not shown.
- Daily student cap and teacher question log (1.5.0)

## Translations

The plugin ships **only** `lang/en/`. Other languages are maintained in [AMOS](https://lang.moodle.org/) and installed with Moodle language packs. Do not add `lang/es/` or other locale folders to this repository.

## Requirements

- Moodle 4.5 to 5.3
- A configured Moodle AI provider with **Generate text** enabled, or a legacy site OpenAI API key
- Extractable PDF text when using `core_ai` or hybrid mode: `pdftotext` (poppler-utils). A PHP fallback extractor is used when `pdftotext` is missing.

## Installation

1. Copy this directory to `blocks/helpai/`
2. Visit admin notifications to finish install / upgrade
3. Configure an AI provider under **Site administration → General → AI**, or paste a legacy OpenAI key under **Plugins → Blocks → HelpAI**
4. Optionally enable **Socratic Tutor Mode** in the plugin settings or on the block instance
5. Turn editing on in a course and add the **HelpAI** block

### pdftotext (`core_ai` and hybrid mode)

```bash
# Ubuntu/Debian
sudo apt-get install poppler-utils
# CentOS/RHEL
sudo yum install poppler-utils
# macOS
brew install poppler
```

## Capabilities

| Capability | Default roles | Purpose |
|---|---|---|
| `block/helpai:addinstance` | editingteacher, manager | Add the block to a course |
| `block/helpai:myaddinstance` | user | Add to Dashboard (block is course-only in practice) |
| `block/helpai:askquestion` | student, teacher, editingteacher, manager | Ask questions |
| `block/helpai:viewhistory` | teacher, editingteacher, manager | Open the course question log; **exempt from the student daily cap** |

## Privacy

Stored in Moodle (export/delete via the privacy API):

- `block_helpai_history` — personal chat transcript
- `block_helpai_questions` — course question log

Sent through **Moodle core_ai** on each ask or schema generation, to the provider configured by the administrator:

- the student's question (or a “outline this PDF” request)
- extracted text from the PDF files the user can see in that course
- the Moodle user id, used by the AI subsystem for policy and limits

If the legacy OpenAI key is used instead, the PDF files (or extracted text) and the configured model name are sent to **OpenAI** (`api.openai.com`). Name and email are **not** sent. The plugin does not send data to the author. These transfers are declared in the privacy metadata (`add_external_location_link`) and shown as an admin heading under **Plugins → Blocks → HelpAI**.

## Scheduled task

Daily at 02:00 the plugin indexes new course PDFs (hybrid cache). Manual run:

```bash
php admin/cli/scheduled_task.php --execute='\\block_helpai\\task\\index_pdfs'
```

## Documentation

- [AGENTS.md](AGENTS.md) — contributor / agent guide, branching, verify commands
- [docs/PRODUCT.md](docs/PRODUCT.md) — product overview
- [docs/DESIGN.md](docs/DESIGN.md) — Boost / Bootstrap UI tokens
- [docs/SECURITY.md](docs/SECURITY.md) — threat model

## Licence

GNU GPL v3 or later. See [LICENSE](LICENSE).

## Credits

Sergio Comerón, 2025–2026. Built for Moodle 4.5–5.3.

---

# HelpAI (español)

Bloque de Moodle 4.5–5.3 para preguntar sobre los PDF **de este curso**. La generación de texto usa el subsistema de IA de Moodle (`core_ai`), así que el sitio emplea el proveedor que haya configurado el administrador, por ejemplo `aiprovider_xai` (Grok). La clave de OpenAI queda solo como respaldo si `core_ai` no tiene proveedor de generación de texto. No hay facturación del autor, licencias, Stripe ni telemetría.

## Proveedor de IA de Moodle

HelpAI llama a `generate_text` a través de `core_ai`. Configura el proveedor en **Administración del sitio → General → IA**. El modo **Socratic Tutor Mode** se activa en los ajustes del plugin o en la instancia del bloque.

## Costes (paga OpenAI, no este plugin)

OpenAI factura en **USD**. Con **GPT-4o** (por defecto, precios 2026: ~2,50 $/M tokens de entrada y 10 $/M de salida) el gasto lo marcan los PDF adjuntos, no el texto de la pregunta. La salida está limitada a 1 200 tokens (~0,01 $).

Por pregunta (modo Solo IA), orden de magnitud:

- PDF pequeños (pocas páginas): **0,02–0,05 $**
- 2–3 apuntes normales: **0,10–0,25 $**
- Cerca del tope (3 ficheros / 20 MB): **0,50 $ o más**

Un esquema de un PDF cuesta como una pregunta con un solo fichero.

Ejemplos:

- 100 alumnos × 5 preguntas/semana × 0,15 $ ≈ **75 $/semana** (~300 $/mes).
- Si todos agotan el tope de 20/día: 100 × 20 × 0,15 $ = **300 $/día**. Por eso existe el tope.
- Quien tiene `block/helpai:viewhistory` (profesor) **no** está limitado.

Los precios cambian: [tarifa OpenAI](https://platform.openai.com/docs/pricing). El plugin no muestra tokens; hay que mirar el panel de OpenAI.

## Límite diario

Por defecto **20 preguntas por estudiante, por curso y día**. Quien tenga `block/helpai:viewhistory` (profesor / gestor) no está sujeto a ese tope.

## Registro para el profesor

Cada pregunta se guarda (curso, usuario, pregunta, respuesta mostrada, si se usó IA, resultado). El profesor abre **Registro de preguntas** desde el bloque. No se guardan las peticiones crudas a la API.

## Dentro del curso

Solo se usan PDF que el estudiante puede ver en ese curso. Si los materiales no contienen la respuesta, el asistente lo dice y no inventa.

## Privacidad

En Moodle se guardan el chat personal y el registro de preguntas. A OpenAI se envían la pregunta y los PDF visibles del curso (no el id, nombre ni correo del usuario). La retención en OpenAI la marca la cuenta de la institución.
