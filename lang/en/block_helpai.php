<?php
// This file is part of Moodle - http://moodle.org/
//
// Moodle is free software: you can redistribute it and/or modify
// it under the terms of the GNU General Public License as published by
// the Free Software Foundation, either version 3 of the License, or
// (at your option) any later version.
//
// Moodle is distributed in the hope that it will be useful,
// but WITHOUT ANY WARRANTY; without even the implied warranty of
// MERCHANTABILITY or FITNESS FOR A PARTICULAR PURPOSE.  See the
// GNU General Public License for more details.
//
// You should have received a copy of the GNU General Public License
// along with Moodle.  If not, see <http://www.gnu.org/licenses/>.

/**
 * English language strings for HelpAI block.
 *
 * @package    block_helpai
 * @copyright  2025–2026 Sergio Comerón
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

$string['pluginname'] = 'HelpAI';
$string['helpai:addinstance'] = 'Add a new HelpAI block';
$string['helpai:myaddinstance'] = 'Add a new HelpAI block to Dashboard';
$string['helpai:askquestion'] = 'Ask questions to HelpAI';
$string['helpai:viewhistory'] = 'View the course HelpAI question log';

// Block content.
$string['welcomemessage'] = 'Hello! Ask me about the PDFs in this course and I\'ll tell you where to find the information.';
$string['askquestion'] = 'Ask your question...';
$string['send'] = 'Send';
$string['notincourse'] = 'This block is only available in course pages.';

// AI responses.
$string['nopdfsavailable'] = 'There are no PDF documents available in this course.';
$string['ainotenabled'] = 'AI is not enabled in this Moodle site. Please contact your administrator.';
$string['ainotconfigured'] = 'AI is not configured. Enable an AI provider under Site administration > General > AI, or set a legacy OpenAI API key in the HelpAI settings.';
$string['noprovideravailable'] = 'No AI provider is available. Please contact your administrator.';
$string['aiusernotaccepted'] = 'Accept the site AI usage policy before using HelpAI.';
$string['aicontextdisabled'] = 'AI tools are disabled in this course.';
$string['invalidairesponse'] = 'Invalid response from AI provider.';
$string['aierror'] = 'Error processing AI request';

// PDF processing.
$string['nopdfs'] = 'No PDF documents found in this course.';
$string['pdftextnotavailable'] = 'PDF text content is not available.';
$string['nopdftextreadable'] = 'No readable text could be extracted from the selected course PDFs.';
$string['pdftoolnotavailable'] = 'PDF text extraction tool is not available on this server.';

// Search.
$string['nokeywords'] = 'Could not extract keywords from your question. Please try rephrasing.';
$string['noresults'] = 'No PDFs found matching your question.';
$string['foundinfo'] = 'I found relevant information in the following PDFs:';

// Tasks.
$string['taskindexpdfs'] = 'Index PDF documents for search';

// Settings.
$string['coreaiheading'] = 'Moodle AI provider';
$string['coreaiheading_desc'] = 'HelpAI sends generate text requests through Moodle\'s AI subsystem. Configure a provider such as xAI (Grok) under Site administration > General > AI > AI providers. The provider chosen there is used automatically.';
$string['socratictutor'] = 'Socratic Tutor Mode';
$string['socratictutor_desc'] = 'When enabled, HelpAI guides students with hints and questions grounded in the course PDFs, and does not give direct final answers to homework or quiz questions. A block instance can override this default.';
$string['socratictutor_default'] = 'Use site default';
$string['socratictutor_on'] = 'Enabled';
$string['socratictutor_off'] = 'Disabled';
$string['openai_apikey'] = 'Legacy OpenAI API Key';
$string['openai_apikey_desc'] = 'Optional fallback used only when Moodle AI (core_ai) has no generate text provider. Leave empty on sites that already configured an AI provider. The Moodle site / institution pays the provider; this plugin does not bill usage, sell licences, or phone home.';
$string['openai_model'] = 'Legacy OpenAI Model';
$string['openai_model_desc'] = 'Used only with the legacy OpenAI API key. GPT-4o and GPT-4 Turbo support PDF analysis.';
$string['searchmode'] = 'Search mode';
$string['searchmode_desc'] = 'Choose how to search PDFs: Hybrid (local search first, then AI) or AI only (always use AI). Moodle core_ai generate text always receives extracted PDF text.';
$string['searchmode_hybrid'] = 'Hybrid (local + AI fallback) - Requires pdftotext';
$string['searchmode_aionly'] = 'AI only (always use AI)';
$string['maxpdfsperask'] = 'PDFs sent per question';
$string['maxpdfsperask_desc'] = 'Maximum number of PDFs whose content is sent for one question (1–10). Default is 3. All PDF titles in the course are still listed. With the legacy OpenAI key, matching files may be attached (subject to a 20 MB total). With Moodle core_ai, extracted text is sent instead of files.';
$string['dailylimit'] = 'Daily questions per student';
$string['dailylimit_desc'] = 'Maximum questions a student may ask per course per day. Default is 20. Set to 0 for no limit. Teachers, editing teachers and managers (anyone with the "View the course HelpAI question log" capability) are not subject to this cap.';
$string['dailylimitreached'] = 'You have reached the daily limit of {$a} questions in this course. Please try again tomorrow.';
$string['noanswerinmaterials'] = 'The PDFs in this course do not contain the answer to that question.';

// History.
$string['clearhistory'] = 'Clear history';
$string['confirmclearhistory'] = 'Are you sure you want to clear your entire conversation history?';
$string['historycleared'] = 'History cleared successfully.';

// Quick actions.
$string['quickactions'] = 'Suggested questions:';
$string['quickaction1'] = 'What topics are covered in the PDFs of this course?';
$string['quickaction2'] = 'Where can I find information about the main course topic?';
$string['quickaction3'] = 'Which PDF should I read first?';

// Schemas.
$string['schemas'] = 'Schemas';
$string['chat'] = 'Chat';
$string['schemas_tab'] = 'PDF Schemas';
$string['schemas_description'] = 'Generate structured outlines of course PDFs to get an overview of the content.';
$string['generate_schema'] = 'Generate schema';
$string['view_schema'] = 'View schema';
$string['regenerate_schema'] = 'Regenerate schema';
$string['generating_schema'] = 'Generating schema...';
$string['schema_generated'] = 'Schema generated successfully';
$string['no_schemas_yet'] = 'No schemas generated yet. Click "Generate schema" to create one.';
$string['schema_generation_failed'] = 'Failed to generate schema. Please try again.';
$string['loading_pdfs'] = 'Loading PDFs...';
$string['no_pdfs_in_course'] = 'No PDFs available in this course.';
$string['schema_for'] = 'Schema for: {$a}';
$string['generated_on'] = 'Generated on: {$a}';
$string['close_schema'] = 'Close schema';

// Teacher question log.
$string['viewquestionlog'] = 'Question log';
$string['questionlog'] = 'HelpAI question log';
$string['questionlog_desc'] = 'Questions asked in this course. Student-facing answers are stored; raw API payloads are not.';
$string['allusers'] = 'All users';
$string['noquestions'] = 'No questions have been logged in this course yet.';
$string['col_time'] = 'Time';
$string['col_user'] = 'User';
$string['col_question'] = 'Question';
$string['col_answer'] = 'Answer';
$string['col_aiused'] = 'AI used';
$string['col_outcome'] = 'Outcome';
$string['outcome_answered'] = 'Answered';
$string['outcome_refused'] = 'Not in materials';
$string['outcome_limit_hit'] = 'Daily limit';
$string['outcome_error'] = 'Error';
$string['outcome_no_pdfs'] = 'No PDFs';

// Privacy.
$string['privacy:metadata'] = 'The HelpAI block stores personal chat history and a course question log. When a student asks a question, the question text and extracted text from the visible PDF files of that course are sent to the AI provider configured in Moodle, or to OpenAI if the legacy API key is used.';
$string['privacy:metadata:coreai'] = 'Question text and extracted PDF text from this course are sent through Moodle\'s AI subsystem to the provider configured by the site administrator. User ID is used by Moodle to apply AI usage limits and policy. This plugin does not send data to the plugin author.';
$string['privacy:metadata:coreai:prompttext'] = 'The student\'s question, the system instructions, and extracted text from visible course PDFs.';
$string['privacy:metadata:coreai:userid'] = 'The Moodle user id of the person asking, used by the AI subsystem.';
$string['privacy:metadata:openai'] = 'When the legacy OpenAI API key is used, question text and the PDF files (or extracted text) from this course are sent to the OpenAI API (api.openai.com) so a reply can be generated. User ID, name and email are not sent. How long OpenAI keeps the data depends on the institution\'s OpenAI account. This plugin does not send data to the plugin author.';
$string['privacy:metadata:openai:prompttext'] = 'The student\'s question, or a request to outline a PDF.';
$string['privacy:metadata:openai:pdfs'] = 'The PDF files from this course that the user is allowed to see, attached as files or as extracted text.';
$string['privacy:metadata:openai:model'] = 'The OpenAI model configured by the site administrator.';
$string['costheading'] = 'What it costs';
$string['costheading_desc'] = 'The institution pays the configured AI provider (this plugin does not bill). Cost depends on that provider and on how much PDF text is sent. The default daily cap of 20 questions per student is the main spend brake.';
$string['privacyheading'] = 'External processing';
$string['privacyheading_desc'] = 'When a student uses HelpAI, their question and extracted text from the PDF files they can see in that course are sent to the AI provider configured in Moodle. If core_ai is not available and a legacy OpenAI key is set, the request goes to OpenAI instead. Identity (name, email) is not included. HelpAI does not send data to the author.';
$string['privacy:metadata:block_helpai_history'] = 'HelpAI personal chat conversation history';
$string['privacy:metadata:block_helpai_history:userid'] = 'User ID who asked the question';
$string['privacy:metadata:block_helpai_history:courseid'] = 'Course ID where the question was asked';
$string['privacy:metadata:block_helpai_history:role'] = 'Message role (user or assistant)';
$string['privacy:metadata:block_helpai_history:message'] = 'Message content';
$string['privacy:metadata:block_helpai_history:timecreated'] = 'Timestamp when the message was created';
$string['privacy:metadata:block_helpai_questions'] = 'HelpAI course question log (visible to teachers)';
$string['privacy:metadata:block_helpai_questions:userid'] = 'User ID who asked the question';
$string['privacy:metadata:block_helpai_questions:courseid'] = 'Course ID where the question was asked';
$string['privacy:metadata:block_helpai_questions:question'] = 'Question text';
$string['privacy:metadata:block_helpai_questions:answer'] = 'Answer or summary shown to the student';
$string['privacy:metadata:block_helpai_questions:aiused'] = 'Whether an AI provider was called';
$string['privacy:metadata:block_helpai_questions:outcome'] = 'Result of the ask (answered, refused, limit, error)';
$string['privacy:metadata:block_helpai_questions:timecreated'] = 'Timestamp when the question was asked';
