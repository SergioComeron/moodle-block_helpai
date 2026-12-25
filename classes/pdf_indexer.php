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
 * PDF indexer for HelpAI block.
 *
 * @package    block_helpai
 * @copyright  2025–2026 Sergio Comerón
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

namespace block_helpai;

/**
 * Class to handle PDF indexing and caching.
 */
class pdf_indexer {
    /**
     * Index all PDFs in a course.
     *
     * Cache rows are keyed by (courseid, cmid). A changed contenthash replaces
     * the previous extract for that module.
     *
     * @param int $courseid Course ID.
     * @return array Statistics about indexing.
     */
    public static function index_course_pdfs($courseid) {
        $stats = [
            'indexed' => 0,
            'skipped' => 0,
            'errors' => 0,
        ];

        $pdfs = pdf_processor::get_course_pdfs($courseid);
        $seen = [];

        foreach ($pdfs as $pdf) {
            $seen[(int)$pdf['cmid']] = true;
            try {
                if (self::is_pdf_indexed($courseid, $pdf['cmid'], $pdf['contenthash'])) {
                    $stats['skipped']++;
                    continue;
                }

                $text = pdf_processor::extract_pdf_text($pdf);

                if (empty($text) || $text === get_string('pdftextnotavailable', 'block_helpai')) {
                    $stats['errors']++;
                    continue;
                }

                $cacheid = self::cache_pdf_content($courseid, $pdf, $text);
                self::index_pdf_content($cacheid, $text);

                $stats['indexed']++;
            } catch (\Exception $e) {
                $stats['errors']++;
                debugging('Error indexing PDF: ' . $e->getMessage(), DEBUG_DEVELOPER);
            }
        }

        self::purge_missing_modules($courseid, array_keys($seen));

        return $stats;
    }

    /**
     * Check if a course module PDF is already indexed with this content hash.
     *
     * @param int $courseid Course ID.
     * @param int $cmid Course module ID.
     * @param string $contenthash File content hash.
     * @return bool True if indexed.
     */
    public static function is_pdf_indexed($courseid, $cmid, $contenthash) {
        global $DB;

        return $DB->record_exists('block_helpai_pdf_cache', [
            'courseid' => $courseid,
            'cmid' => $cmid,
            'contenthash' => $contenthash,
        ]);
    }

    /**
     * Cache PDF content in database, replacing any previous row for this module.
     *
     * @param int $courseid Course ID.
     * @param array $pdf PDF information.
     * @param string $text Extracted text.
     * @return int Cache record ID.
     */
    private static function cache_pdf_content($courseid, $pdf, $text) {
        global $DB;

        $existing = $DB->get_record('block_helpai_pdf_cache', [
            'courseid' => $courseid,
            'cmid' => $pdf['cmid'],
        ]);

        $record = new \stdClass();
        $record->courseid = $courseid;
        $record->cmid = $pdf['cmid'];
        $record->contenthash = $pdf['contenthash'];
        $record->filename = $pdf['filename'];
        $record->pdfname = $pdf['name'];
        $record->content = $text;
        $record->filesize = $pdf['filesize'];
        $record->timemodified = time();

        if ($existing) {
            $record->id = $existing->id;
            $DB->update_record('block_helpai_pdf_cache', $record);
            $DB->delete_records('block_helpai_pdf_index', ['cacheid' => $existing->id]);
            return (int)$existing->id;
        }

        $record->timecreated = time();
        return (int)$DB->insert_record('block_helpai_pdf_cache', $record);
    }

    /**
     * Index PDF content for searching.
     *
     * @param int $cacheid Cache row id.
     * @param string $text Text content to index.
     */
    private static function index_pdf_content($cacheid, $text) {
        global $DB;

        if (!$cacheid) {
            return;
        }

        // Tokenize and count words.
        $words = self::tokenize($text);
        $wordfreq = array_count_values($words);

        // Only index meaningful words (more than 3 characters, appears at least twice).
        $wordfreq = array_filter($wordfreq, function ($freq, $word) {
            return strlen($word) > 3 && $freq >= 2;
        }, ARRAY_FILTER_USE_BOTH);

        // Sort by frequency (descending) and limit to top 500 words.
        arsort($wordfreq);
        $wordfreq = array_slice($wordfreq, 0, 500, true);

        // Insert index records.
        $records = [];
        foreach ($wordfreq as $word => $freq) {
            $record = new \stdClass();
            $record->cacheid = $cacheid;
            $record->word = $word;
            $record->frequency = $freq;
            $records[] = $record;
        }

        if (!empty($records)) {
            $DB->insert_records('block_helpai_pdf_index', $records);
        }
    }

    /**
     * Tokenize text into words.
     *
     * @param string $text Text to tokenize.
     * @return array Array of words.
     */
    private static function tokenize($text) {
        // Convert to lowercase.
        $text = \core_text::strtolower($text);

        // Remove special characters, keep only letters, numbers, and spaces.
        $text = preg_replace('/[^a-z0-9\s\x{00C0}-\x{00FF}]/u', ' ', $text);

        // Split by whitespace.
        $words = preg_split('/\s+/', $text, -1, PREG_SPLIT_NO_EMPTY);

        // Remove stop words (common words).
        $words = self::remove_stopwords($words);

        return $words;
    }

    /**
     * Remove common stop words.
     *
     * @param array $words Array of words.
     * @return array Filtered array.
     */
    private static function remove_stopwords($words) {
        // Common stop words in English and Spanish.
        $stopwords = [
            // English.
            'the', 'and', 'for', 'are', 'but', 'not', 'you', 'all', 'can', 'her', 'was', 'one',
            'our', 'out', 'day', 'get', 'has', 'him', 'his', 'how', 'man', 'new', 'now', 'old',
            'see', 'two', 'way', 'who', 'boy', 'did', 'its', 'let', 'put', 'say', 'she', 'too', 'use',
            'with', 'that', 'this', 'have', 'from', 'they', 'will', 'what', 'been', 'more', 'when',
            'your', 'about', 'than', 'into', 'could', 'would', 'there', 'their', 'which', 'other',
            // Spanish.
            'que', 'los', 'del', 'las', 'una', 'por', 'con', 'para', 'como', 'este', 'esta', 'esto',
            'ese', 'eso', 'aquel', 'aquella', 'aquello', 'estos', 'estas', 'esos', 'esas', 'aquellos',
            'aquellas', 'todo', 'toda', 'todos', 'todas', 'otro', 'otra', 'otros', 'otras', 'algo',
            'alguien', 'alguno', 'alguna', 'algunos', 'algunas', 'nada', 'nadie', 'ninguno', 'ninguna',
            'ningunos', 'ningunas', 'mismo', 'misma', 'mismos', 'mismas', 'cual', 'cuales', 'quien',
            'quienes', 'donde', 'cuando', 'porque', 'sino', 'pero', 'aunque', 'sobre', 'entre', 'desde',
            'hasta', 'hacia', 'tras', 'durante', 'mediante', 'excepto', 'salvo', 'menos',
        ];

        return array_filter($words, function ($word) use ($stopwords) {
            return !in_array($word, $stopwords);
        });
    }

    /**
     * Get cached PDF content for a course.
     *
     * @param int $courseid Course ID.
     * @param array|null $cmids Optional list of course-module IDs to keep.
     * @return array Array of cached PDFs.
     */
    public static function get_cached_pdfs($courseid, $cmids = null) {
        global $DB;

        $records = $DB->get_records('block_helpai_pdf_cache', ['courseid' => $courseid]);
        if ($cmids === null) {
            return $records;
        }

        $allowed = array_flip($cmids);
        $filtered = [];
        foreach ($records as $id => $record) {
            if (isset($allowed[$record->cmid])) {
                $filtered[$id] = $record;
            }
        }
        return $filtered;
    }

    /**
     * Clear cache, index, and schema for a specific PDF content hash in one course.
     *
     * @param int $courseid Course ID.
     * @param string $contenthash File content hash.
     */
    public static function clear_pdf_cache($courseid, $contenthash) {
        global $DB;

        $caches = $DB->get_records('block_helpai_pdf_cache', [
            'courseid' => $courseid,
            'contenthash' => $contenthash,
        ]);
        foreach ($caches as $cache) {
            self::invalidate_cmid($courseid, (int)$cache->cmid);
        }
    }

    /**
     * Drop cache, index, and schema rows for one course module.
     *
     * @param int $courseid Course ID.
     * @param int $cmid Course module ID.
     */
    public static function invalidate_cmid($courseid, $cmid) {
        global $DB;

        $cache = $DB->get_record('block_helpai_pdf_cache', [
            'courseid' => $courseid,
            'cmid' => $cmid,
        ]);
        if ($cache) {
            $DB->delete_records('block_helpai_pdf_index', ['cacheid' => $cache->id]);
            $DB->delete_records('block_helpai_pdf_cache', ['id' => $cache->id]);
        }
        $DB->delete_records('block_helpai_schemas', [
            'courseid' => $courseid,
            'cmid' => $cmid,
        ]);
    }

    /**
     * Clear all cache, index, and schema rows for a course.
     *
     * @param int $courseid Course ID.
     */
    public static function clear_course_cache($courseid) {
        global $DB;

        $caches = $DB->get_records('block_helpai_pdf_cache', ['courseid' => $courseid]);
        foreach ($caches as $cache) {
            $DB->delete_records('block_helpai_pdf_index', ['cacheid' => $cache->id]);
        }
        $DB->delete_records('block_helpai_pdf_cache', ['courseid' => $courseid]);
        $DB->delete_records('block_helpai_schemas', ['courseid' => $courseid]);
    }

    /**
     * Remove cache rows whose course modules are no longer PDFs in the course.
     *
     * @param int $courseid Course ID.
     * @param array $currentcmids Course-module IDs that still have a PDF.
     */
    private static function purge_missing_modules($courseid, array $currentcmids) {
        global $DB;

        $caches = $DB->get_records('block_helpai_pdf_cache', ['courseid' => $courseid], '', 'id, cmid');
        $keep = array_flip(array_map('intval', $currentcmids));
        foreach ($caches as $cache) {
            if (!isset($keep[(int)$cache->cmid])) {
                self::invalidate_cmid($courseid, (int)$cache->cmid);
            }
        }
    }
}
