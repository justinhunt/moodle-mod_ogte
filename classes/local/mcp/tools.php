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

namespace mod_ogte\local\mcp;

use core_external\external_api;
use mod_ogte\constants;
use mod_ogte\local\ai\generator;
use mod_ogte\local\rewriter;
use mod_ogte\local\text_generator;

/**
 * The OGTE tools as external clients (MCP, REST) use them.
 *
 * The tools in the activity pages work inside one activity, and the browser runs the repair
 * passes. These work without an activity: the site's word lists by default, or a course's
 * lists for a user enrolled in it, and one call runs every pass.
 *
 * Errors a client can put right are moodle_exceptions with their own strings, because a web
 * service only passes on the message of an exception, and that of an
 * invalid_parameter_exception says nothing about what was wrong.
 *
 * @package    mod_ogte
 * @copyright  2026 Justin Hunt (poodllsupport@gmail.com)
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class tools {
    /** @var string The capability every tool needs, in the system context. */
    const CAPABILITY = 'mod/ogte:usemcp';

    /** @var int No new repair pass is started after this many seconds, so a client does not time out. */
    const TIME_BUDGET = 75;

    /** @var int The most words of each kind that evaluate_passage lists. */
    const MAX_WORDS_LISTED = 150;

    /**
     * Check that the user may use the tools, and a course's word lists if one is given.
     *
     * @param int $courseid 0 for the site's word lists only.
     */
    public static function require_access(int $courseid = 0): void {
        global $DB;
        $system = \context_system::instance();
        if ($courseid) {
            if (!$DB->record_exists('course', ['id' => $courseid])) {
                throw new \moodle_exception('mcp_notenrolled', constants::M_COMPONENT, '', $courseid);
            }
            $context = \context_course::instance($courseid);
            external_api::validate_context($context);
            if (!is_enrolled($context, null, '', true)) {
                throw new \moodle_exception('mcp_notenrolled', constants::M_COMPONENT, '', $courseid);
            }
        } else {
            external_api::validate_context($system);
        }
        require_capability(self::CAPABILITY, $system);
    }

    /**
     * The user's courses that have an OGTE activity they can see.
     *
     * @return array Each has id, shortname, fullname, activities and wordlists (the number of
     *     word lists of the course's own).
     */
    public static function courses(): array {
        global $DB;
        $courses = enrol_get_my_courses(['id', 'shortname', 'fullname'], 'fullname ASC');
        if (!$courses) {
            return [];
        }
        $activities = [];
        foreach (get_all_instances_in_courses('ogte', $courses) as $instance) {
            $activities[$instance->course] = ($activities[$instance->course] ?? 0) + 1;
        }
        if (!$activities) {
            return [];
        }
        [$insql, $params] = $DB->get_in_or_equal(array_keys($activities), SQL_PARAMS_NAMED);
        $wordlists = $DB->get_records_sql_menu(
            'SELECT courseid, COUNT(id) FROM {' . constants::M_LISTSTABLE . '}
              WHERE ispropernouns = 0 AND courseid ' . $insql . ' GROUP BY courseid',
            $params
        );
        $ret = [];
        foreach ($courses as $course) {
            if (!isset($activities[$course->id])) {
                continue;
            }
            $context = \context_course::instance($course->id);
            $ret[] = [
                'id' => (int) $course->id,
                'shortname' => format_string($course->shortname, true, ['context' => $context]),
                'fullname' => format_string($course->fullname, true, ['context' => $context]),
                'activities' => $activities[$course->id],
                'wordlists' => (int) ($wordlists[$course->id] ?? 0),
            ];
        }
        return $ret;
    }

    /**
     * The word lists that can be used, with their levels.
     *
     * @param int $courseid 0 for the site's lists only, or a course to add its own lists.
     * @return array See \mod_ogte\external\list_wordlists::execute_returns().
     */
    public static function wordlists(int $courseid = 0): array {
        global $DB;
        $lists = $DB->get_records_select(
            constants::M_LISTSTABLE,
            'ispropernouns = 0 AND (courseid = 0 OR courseid = ?)',
            [$courseid],
            'courseid, id'
        );
        $ret = [];
        foreach ($lists as $list) {
            try {
                $generator = new text_generator($list);
            } catch (\invalid_parameter_exception $e) {
                // A list with no levels.
                continue;
            }
            $levels = [];
            foreach ($generator->levels() as $level) {
                $levels[] = [
                    'level' => $level['number'],
                    'name' => $level['name'],
                    'label' => $generator->level_label($level['number']),
                    'cefr' => $level['cefr'],
                    'toprank' => $level['top'],
                    'avgsentence' => $level['avgsentence'],
                    'maxsentence' => $level['maxsentence'],
                    'description' => $level['description'],
                ];
            }
            $ret[] = [
                'listid' => (int) $list->id,
                'name' => $list->name,
                'description' => (string) $list->description,
                'scope' => $list->courseid ? 'course' : 'site',
                'courseid' => (int) $list->courseid,
                'language' => $list->lang,
                'languagename' => generator::language_name($list->lang),
                'headwords' => (int) $list->headwords,
                'allwords' => (int) $list->allwords,
                'cangenerate' => $generator->has_targets(),
                'levels' => $levels,
            ];
        }
        return $ret;
    }

    /**
     * A word list the caller may use.
     *
     * @param int $listid
     * @param int $courseid 0 for the site's lists only.
     * @return text_generator A rewriter that can also generate, if its list has the targets.
     */
    protected static function list_tool(int $listid, int $courseid): text_generator {
        global $DB;
        $list = $DB->get_record(constants::M_LISTSTABLE, ['id' => $listid, 'ispropernouns' => 0]);
        if (!$list || ($list->courseid != 0 && $list->courseid != $courseid)) {
            throw new \moodle_exception('mcp_listnotavailable', constants::M_COMPONENT, '', $listid);
        }
        try {
            return new text_generator($list);
        } catch (\invalid_parameter_exception $e) {
            throw new \moodle_exception('mcp_listnotavailable', constants::M_COMPONENT, '', $listid);
        }
    }

    /**
     * The index of a level, from its number.
     *
     * @param rewriter $rewriter
     * @param int $level Level number, from 1.
     * @return int Level index, from 0.
     */
    protected static function level_index(rewriter $rewriter, int $level): int {
        $count = count($rewriter->levels());
        if ($level < 1 || $level > $count) {
            throw new \moodle_exception(
                'mcp_unknownlevel',
                constants::M_COMPONENT,
                '',
                ['level' => $level, 'list' => $rewriter->word_list()->name, 'count' => $count]
            );
        }
        return $level - 1;
    }

    /**
     * The AI generator, or an error if no AI provider is set.
     *
     * @return generator
     */
    protected static function ai(): generator {
        $ai = generator::from_settings();
        if (!$ai) {
            throw new \moodle_exception('noaiprovider', constants::M_COMPONENT);
        }
        return $ai;
    }

    /**
     * Evaluate a passage against a word list: its coverage at every level, and the words above
     * one level if a level is given.
     *
     * @param int $listid
     * @param string $passage
     * @param int $level Level number, or 0 for no word detail.
     * @param string $ignore Words to count as known, separated by spaces or commas.
     * @param int $courseid 0 for the site's lists only.
     * @return array See \mod_ogte\external\evaluate_passage::execute_returns().
     */
    public static function evaluate(int $listid, string $passage, int $level = 0, string $ignore = '', int $courseid = 0): array {
        $rewriter = self::list_tool($listid, $courseid);
        $index = $level ? self::level_index($rewriter, $level) : null;
        $ignore = trim(preg_replace('/[\s,;]+/u', ' ', $ignore));

        $analysis = $rewriter->analyse($passage, $ignore);
        $ret = [
            'listid' => $listid,
            'listname' => $rewriter->word_list()->name,
            'coveragetarget' => rewriter::COVERED,
            'stats' => $analysis['stats'],
            'currentlevel' => $analysis['currentlevel'],
            'currentlevellabel' => $analysis['currentlevellabel'],
            'levels' => array_map(fn($row) => [
                'level' => $row['number'],
                'label' => $row['label'],
                'name' => $row['name'],
                'coverage' => $row['coverage'],
                'covered' => $row['covered'],
            ], $analysis['levels']),
        ];
        if ($index !== null) {
            $words = $rewriter->level_words($rewriter->profile($passage, $ignore), $index);
            $row = $analysis['levels'][$index];
            $ret['leveldetail'] = [
                'level' => $row['number'],
                'label' => $row['label'],
                'coverage' => $row['coverage'],
                'covered' => $row['covered'],
                'outoflevelwords' => count($words['outoflevel']),
                'outoflistwords' => count($words['outoflist']),
                'outoflevel' => array_slice($words['outoflevel'], 0, self::MAX_WORDS_LISTED),
                'outoflist' => array_slice($words['outoflist'], 0, self::MAX_WORDS_LISTED),
            ];
        }
        return $ret;
    }

    /**
     * Run a first pass and then repairs, until the targets are met, the repairs run out or the
     * time does. Keeps the best pass, as the browser does in the activity pages.
     *
     * @param callable $pass function(string $current, array $glossary): array, one AI call.
     * @return array The best pass's result, with aicalls added.
     */
    protected static function best_pass(callable $pass): array {
        \core_php_time_limit::raise(600);
        $start = time();
        $best = null;
        $current = '';
        $glossary = [];
        $calls = 0;
        do {
            $result = $pass($current, $glossary);
            $calls++;
            if (!$best || $result['score'] >= $best['score']) {
                $best = $result;
            }
            $current = $result['text'];
            $glossary = $result['glossary'];
        } while (!$result['met'] && $calls <= rewriter::MAX_REPAIRS && time() - $start < self::TIME_BUDGET);
        $best['aicalls'] = $calls;
        return $best;
    }

    /**
     * The parts of a pass's result that both AI tools return.
     *
     * @param array $result From rewriter::simplify() or text_generator::generate(), with aicalls.
     * @param string[] $figurekeys The keys of a row to pass on, besides measure, target and status.
     * @return array
     */
    protected static function shared_result(array $result, array $figurekeys): array {
        $keys = array_flip(array_merge(['measure'], $figurekeys, ['target', 'status']));
        return [
            'text' => $result['text'],
            'met' => $result['met'],
            'level' => $result['levellabel'],
            'glossary' => $result['glossary'],
            'figures' => array_map(
                fn($row) => array_map('strval', array_intersect_key($row, $keys)),
                $result['rows']
            ),
            'notes' => array_column($result['notes'], 'text'),
            'ignore' => implode(' ', $result['ignores']),
            'aicalls' => $result['aicalls'],
        ];
    }

    /**
     * Simplify a passage to a level of a word list, repairing it until it meets the targets.
     *
     * @param int $listid
     * @param int $level Level number, from 1.
     * @param string $passage
     * @param int $courseid 0 for the site's lists only.
     * @param string $glossarywords Words to keep, comma separated.
     * @return array See \mod_ogte\external\simplify_passage::execute_returns().
     */
    public static function simplify(
        int $listid,
        int $level,
        string $passage,
        int $courseid = 0,
        string $glossarywords = ''
    ): array {
        $rewriter = self::list_tool($listid, $courseid);
        $index = self::level_index($rewriter, $level);
        // Check the words before any AI call.
        rewriter::parse_glossary_words($glossarywords);
        $ai = self::ai();
        $result = self::best_pass(
            fn($current, $glossary) => $rewriter->simplify($ai, $passage, $index, $current, $glossary, $glossarywords)
        );
        return ['summary' => $result['title']] + self::shared_result($result, ['original', 'rewritten']);
    }

    /**
     * Write a passage at a level of a word list, repairing it until it meets the targets.
     *
     * @param int $listid
     * @param int $level Level number, from 1.
     * @param string $topic What the text should be about.
     * @param string $texttype fiction or nonfiction.
     * @param int $words Target length.
     * @param string $keywords Words to include.
     * @param int $courseid 0 for the site's lists only.
     * @return array See \mod_ogte\external\generate_passage::execute_returns().
     */
    public static function generate(
        int $listid,
        int $level,
        string $topic,
        string $texttype = 'nonfiction',
        int $words = 300,
        string $keywords = '',
        int $courseid = 0
    ): array {
        $generator = self::list_tool($listid, $courseid);
        if (!$generator->has_targets()) {
            throw new \moodle_exception('mcp_notargets', constants::M_COMPONENT, '', $generator->word_list()->name);
        }
        $index = self::level_index($generator, $level);
        $texttype = strtolower(str_replace('-', '', trim($texttype)));
        if (!in_array($texttype, text_generator::TEXTTYPES)) {
            throw new \moodle_exception('mcp_unknowntexttype', constants::M_COMPONENT);
        }
        $ai = self::ai();
        // Only the first pass gives a title, and a repair may be the best pass.
        $titles = [];
        $settings = [$index, $texttype, $words, $topic, $keywords];
        $result = self::best_pass(function ($current, $glossary) use ($generator, $ai, $settings, &$titles) {
            $result = $generator->generate($ai, ...$settings, ...[$current, $glossary]);
            $titles[] = $result['title'];
            return $result;
        });
        return ['title' => $titles[0], 'words' => $result['words']] + self::shared_result($result, ['value']);
    }
}
