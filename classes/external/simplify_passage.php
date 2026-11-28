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

namespace mod_ogte\external;

use core_external\external_api;
use core_external\external_function_parameters;
use core_external\external_multiple_structure;
use core_external\external_single_structure;
use core_external\external_value;
use mod_ogte\local\mcp\tools;

/**
 * Simplify a passage to a level of a word list.
 *
 * @package    mod_ogte
 * @copyright  2026 Justin Hunt (poodllsupport@gmail.com)
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class simplify_passage extends external_api {
    /**
     * Parameters for simplify_passage.
     *
     * @return external_function_parameters
     */
    public static function execute_parameters(): external_function_parameters {
        return new external_function_parameters([
            'listid' => new external_value(PARAM_INT, 'The word list, from list_wordlists'),
            'level' => new external_value(PARAM_INT, 'The level number to simplify to, from 1, from list_wordlists'),
            'passage' => new external_value(PARAM_RAW, 'The text to simplify, as plain text. Up to 15000 characters'),
            'glossarywords' => new external_value(
                PARAM_RAW,
                'Words to keep even if they are above the level, such as the target words of a lesson, separated by '
                    . 'commas. Up to 20. They are kept, listed in the glossary with an explanation and count as covered',
                VALUE_DEFAULT,
                ''
            ),
            'courseid' => new external_value(
                PARAM_INT,
                'Leave out to use the site word lists. To use a course\'s own word list, the id of that course, '
                    . 'from list_courses',
                VALUE_DEFAULT,
                0
            ),
        ]);
    }

    /**
     * Simplify a passage.
     *
     * @param int $listid
     * @param int $level
     * @param string $passage
     * @param string $glossarywords
     * @param int $courseid
     * @return array
     */
    public static function execute(
        int $listid,
        int $level,
        string $passage,
        string $glossarywords = '',
        int $courseid = 0
    ): array {
        $params = self::validate_parameters(
            self::execute_parameters(),
            compact('listid', 'level', 'passage', 'glossarywords', 'courseid')
        );
        tools::require_access($params['courseid']);
        return tools::simplify(
            $params['listid'],
            $params['level'],
            $params['passage'],
            $params['courseid'],
            $params['glossarywords']
        );
    }

    /**
     * Return structure for simplify_passage.
     *
     * @return external_single_structure
     */
    public static function execute_returns(): external_single_structure {
        return new external_single_structure([
            'summary' => new external_value(PARAM_TEXT, 'e.g. Simplified from Level 7 to Level 3 (A2)'),
            'text' => new external_value(PARAM_RAW, 'The passage, as plain text'),
            'met' => new external_value(PARAM_BOOL, 'Does the passage meet the coverage and sentence targets of the '
                . 'level. If false it is the best attempt and misses a target: see figures and notes'),
            'level' => new external_value(PARAM_TEXT, 'The target level, e.g. Level 3 (A2)'),
            'glossary' => new external_multiple_structure(new external_single_structure([
                'word' => new external_value(PARAM_TEXT, 'A word above the level that was kept'),
                'explanation' => new external_value(PARAM_TEXT, 'What it means'),
            ]), 'The few harder words kept in the passage, with what they mean. They are not explained in '
                . 'the passage, so give the glossary with it. They count as covered'),
            'figures' => new external_multiple_structure(new external_single_structure([
                'measure' => new external_value(PARAM_TEXT, 'What is measured'),
                'original' => new external_value(PARAM_TEXT, 'The figure for the original passage'),
                'rewritten' => new external_value(PARAM_TEXT, 'The figure for the simplified passage'),
                'target' => new external_value(PARAM_TEXT, 'The target'),
                'status' => new external_value(PARAM_ALPHA, 'met, notmet, note (see notes) or ref (for reference, no target)'),
            ])),
            'notes' => new external_multiple_structure(new external_value(PARAM_TEXT, 'A note about a missed target')),
            'ignore' => new external_value(PARAM_RAW, 'The names and glossary words of the passage. Pass it as ignore '
                . 'to evaluate_passage to get the same coverage for this passage'),
            'aicalls' => new external_value(PARAM_INT, 'AI calls made: the first attempt and the repairs'),
        ]);
    }
}
