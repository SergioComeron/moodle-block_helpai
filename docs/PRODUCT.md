# HelpAI product overview

HelpAI (`block_helpai`) is a Moodle course block that helps students find answers in the PDF resources of **the course they are in**. It is a study aid grounded in those files, not a general chatbot.

**Release:** 1.8.0 (beta) · **Moodle:** 4.5–5.3 · **Licence:** GNU GPL v3 or later

## Target users

- **Students** enrolled in a course: ask questions, read PDF schemas, keep a personal chat they can clear.
- **Teachers, editing teachers, and managers**: add the block, read the course question log, regenerate schemas, and (with `block/helpai:viewhistory`) skip the student daily cap.
- **Site administrators**: configure Moodle AI (`core_ai`) or a legacy OpenAI key, search mode, PDF cap, daily limit, and Socratic Tutor Mode.

Guests and logged-out visitors do not get the chat UI.

## Core features

- Course-scoped Q&A over visible PDF resource files.
- Two search modes:
  - **AI only** (default): lists every visible PDF title and sends the most relevant files or extracts to the model.
  - **Hybrid**: local keyword search ranks cached extracts and, on a hit, returns matching PDFs with short snippets. If local search misses, AI answers from extracted text.
- PDF schemas/outlines, stored once per course module and shown only to users who can see that PDF.
- Optional **Socratic Tutor Mode**: hints and questions grounded in the PDFs, without giving final homework or quiz answers.
- Daily student question cap (default 20 per user, per course, per day).
- Teacher question log.
- Privacy API export/delete for chat history and the question log.
- UI strings: English ships in the plugin; other languages come from AMOS.

Text generation uses the site’s Moodle AI provider when `core_ai` has `generate_text`. `core_ai` needs **extractable PDF text**. A legacy OpenAI key remains a fallback.

## Non-goals

- Answering from PDFs in other courses, or from hidden / inaccessible activities.
- Replacing the teacher, grading, or sitting quizzes.
- Author billing, licence servers, Stripe, telemetry, or phone-home.
- Shipping locale packs other than `lang/en` in this repository.
- A custom design system outside Moodle Boost / Bootstrap (see `docs/DESIGN.md`).
- Guaranteeing answers when a PDF has no extractable text under `core_ai`.
