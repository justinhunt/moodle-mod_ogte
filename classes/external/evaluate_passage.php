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
 * Evaluate a passage against a word list and its levels.
 *
 * @package    mod_ogte
 * @copyright  2026 Justin Hunt (poodllsupport@gmail.com)
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class evaluate_passage extends external_api {
    /**
     * Parameters for evaluate_passage.
     *
     * @return external_function_parameters
     */
    public static function execute_parameters(): external_function_parameters {
        return new external_function_parameters([
            'listid' => new external_value(PARAM_INT, 'The word list, from list_wordlists'),
            'passage' => new external_value(PARAM_RAW, 'The text to evaluate, as plain text. Up to 15000 characters'),
            'level' => new external_value(
                PARAM_INT,
                'A level number of the list, from 1. If given, the words of the passage above that level are listed',
                VALUE_DEFAULT,
                0
            ),
            'ignore' => new external_value(
                PARAM_RAW,
                'Words to count as known, such as names or words the learners have been taught, separated by spaces',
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
     * Evaluate a passage.
     *
     * @param int $listid
     * @param string $passage
     * @param int $level
     * @param string $ignore
     * @param int $courseid
     * @return array
     */
    public static function execute(int $listid, string $passage, int $level = 0, string $ignore = '', int $courseid = 0): array {
        $params = self::validate_parameters(
            self::execute_parameters(),
            compact('listid', 'passage', 'level', 'ignore', 'courseid')
        );
        tools::require_access($params['courseid']);
        return tools::evaluate($params['listid'], $params['passage'], $params['level'], $params['ignore'], $params['courseid']);
    }

    /**
     * One word and how often the passage uses it.
     *
     * @param bool $withlevel Add the level the word belongs to.
     * @return external_single_structure
     */
    protected static function word_structure(bool $withlevel): external_single_structure {
        $keys = [
            'word' => new external_value(PARAM_TEXT, 'The word'),
            'count' => new external_value(PARAM_INT, 'Times it is used in the passage'),
        ];
        if ($withlevel) {
            $keys['level'] = new external_value(PARAM_INT, 'The number of the level the word belongs to');
        }
        return new external_single_structure($keys);
    }

    /**
     * Return structure for evaluate_passage.
     *
     * @return external_single_structure
     */
    public static function execute_returns(): external_single_structure {
        return new external_single_structure([
            'listid' => new external_value(PARAM_INT, 'The word list'),
            'listname' => new external_value(PARAM_TEXT, 'The word list name'),
            'coveragetarget' => new external_value(PARAM_FLOAT, 'The coverage, in percent, at which a text is at a level'),
            'stats' => new external_single_structure([
                'words' => new external_value(PARAM_INT, 'Words'),
                'sentences' => new external_value(PARAM_INT, 'Sentences'),
                'avgsentence' => new external_value(PARAM_FLOAT, 'Average words per sentence'),
                'longest' => new external_value(PARAM_INT, 'Words in the longest sentence'),
                'fkgrade' => new external_value(PARAM_FLOAT, 'Flesch-Kincaid grade'),
            ]),
            'currentlevel' => new external_value(PARAM_INT, 'The level the passage is at: the lowest level number whose '
                . 'coverage reaches the target, or one more than the top level if none does'),
            'currentlevellabel' => new external_value(PARAM_TEXT, 'The level the passage is at, in words'),
            'levels' => new external_multiple_structure(new external_single_structure([
                'level' => new external_value(PARAM_INT, 'Level number, from 1'),
                'label' => new external_value(PARAM_TEXT, 'Short label, e.g. Level 3 (A2)'),
                'name' => new external_value(PARAM_TEXT, 'Level name'),
                'coverage' => new external_value(PARAM_FLOAT, 'Percent of the passage\'s words within this level. Names '
                    . 'and ignored words count as within it; numbers are not counted'),
                'covered' => new external_value(PARAM_BOOL, 'Does the coverage reach the target'),
            ]), 'The coverage at every level of the list'),
            'leveldetail' => new external_single_structure([
                'level' => new external_value(PARAM_INT, 'Level number'),
                'label' => new external_value(PARAM_TEXT, 'Short label'),
                'coverage' => new external_value(PARAM_FLOAT, 'Coverage at this level, in percent'),
                'covered' => new external_value(PARAM_BOOL, 'Does the coverage reach the target'),
                'outoflevelwords' => new external_value(PARAM_INT, 'Different words in the list but above this level'),
                'outoflistwords' => new external_value(PARAM_INT, 'Different words that are not in the list at all'),
                'outoflevel' => new external_multiple_structure(
                    self::word_structure(true),
                    'Words in the list but above this level, most used first'
                ),
                'outoflist' => new external_multiple_structure(
                    self::word_structure(false),
                    'Words not in the list, most used first'
                ),
            ], 'The words above the level asked for. Only when a level was given', VALUE_OPTIONAL),
        ]);
    }
}
