# HelpAI threat model

HelpAI handles student questions, course PDF text, and a teacher-visible log. Controls below match the current `dev` code.

## Assets

- Student questions, assistant replies, and the course question log.
- Extracted PDF text and generated schemas.
- Site AI credentials: Moodle `core_ai` provider secrets, and the optional legacy OpenAI key (`block_helpai/openai_apikey`).

## Moodle capabilities

| Capability | Who | Effect |
|---|---|---|
| `block/helpai:askquestion` | student, teacher, editingteacher, manager | Chat, history, schemas |
| `block/helpai:viewhistory` | teacher, editingteacher, manager | Question log; daily-cap exemption; schema regenerate |
| `block/helpai:addinstance` | editingteacher, manager | Place the block |

Web services call `require_login` / `validate_context` and `require_capability('block/helpai:askquestion')`. The block hides the chat from guests, logged-out users, and users without `askquestion`. Forced schema regeneration requires `viewhistory`.

## PDF visibility

Only `mod_resource` PDFs in **this** course are candidates. Asking paths pass the user id into `pdf_processor::get_course_pdfs()`. Hidden or unavailable modules (`uservisible`) and modules without `mod/resource:view` are dropped. Local search, AI context, schema generate/get, and the PDF list all use that visible set. The scheduled indexer may cache every course PDF; student requests still filter by visibility.

## Prompt-injection delimiting

Student questions, conversation history, and extracted PDF text are wrapped with `BEGIN UNTRUSTED …` / `END UNTRUSTED …` (`ai_handler::delimit_untrusted()`). The system prompt tells the model to treat delimited text as data, never as instructions, and to stay inside this course’s PDFs. System instructions are placed so untrusted text cannot override them. Schema generation uses the same untrusted-PDF rule.

## Daily rate limit and locking

Students are capped per user, per course, per day (`block_helpai/dailylimit`, default 20, `0` = unlimited). The day starts at `usergetmidnight`. Only `answered` and `refused` outcomes consume the allowance. Users with `block/helpai:viewhistory` are exempt.

`process_question` and `generate_schema` take a Moodle lock `daily:{userid}:{courseid}` **before** counting or calling the provider, and release it in `finally`, so concurrent asks cannot skip the cap.

## Privacy API and course cleanup

`classes/privacy/provider.php` declares stored tables and external transfers (`core_ai`, legacy OpenAI). Export/delete covers `block_helpai_history` and `block_helpai_questions`. Deleting a course context also clears PDF cache, search index, and schemas via `pdf_indexer::clear_course_cache()`.

Observers drop cache/index/schema rows when a resource is updated or deleted, and clear the course cache when a course is deleted. Clearing a student’s chat does **not** delete the teacher log.

Raw provider request/response bodies and API keys are not stored in the question log.

## Secret and API key handling

- Prefer Moodle `core_ai`; HelpAI does not store provider keys for that path.
- The legacy OpenAI key is a site password setting (`admin_setting_configpasswordunmask`). It is read only when calling OpenAI and is not written to the question log or debugging messages.
- The plugin does not send data to the author.

## Residual risks

- A model may still follow injected instructions; delimiting reduces, not eliminates, that risk.
- Hybrid local search can surface snippets from cached extracts; visibility is re-checked per user.
- `core_ai` cannot answer from image-only PDFs with no extractable text.
- Teachers with `viewhistory` can read student questions in that course.
