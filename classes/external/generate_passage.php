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
 * Write a passage at a level of a word list.
 *
 * @package    mod_ogte
 * @copyright  2026 Justin Hunt (poodllsupport@gmail.com)
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class generate_passage extends external_api {
    /**
     * Parameters for generate_passage.
     *
     * @return external_function_parameters
     */
    public static function execute_parameters(): external_function_parameters {
        return new external_function_parameters([
            'listid' => new external_value(PARAM_INT, 'The word list, from list_wordlists. It must report cangenerate=true'),
            'level' => new external_value(PARAM_INT, 'The level number to write at, from 1, from list_wordlists'),
            'topic' => new external_value(PARAM_RAW, 'What the text should be about: the topic, or the characters, '
                . 'setting and events. Up to 1000 characters'),
            'texttype' => new external_value(PARAM_ALPHA, 'fiction or nonfiction', VALUE_DEFAULT, 'nonfiction'),
            'words' => new external_value(PARAM_INT, 'Target length in words, 50 to 1500', VALUE_DEFAULT, 300),
            'keywords' => new external_value(
                PARAM_RAW,
                'Words the text must include, separated by commas. Up to 200 characters',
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
     * Write a passage.
     *
     * @param int $listid
     * @param int $level
     * @param string $topic
     * @param string $texttype
     * @param int $words
     * @param string $keywords
     * @param int $courseid
     * @return array
     */
    public static function execute(
        int $listid,
        int $level,
        string $topic,
        string $texttype = 'nonfiction',
        int $words = 300,
        string $keywords = '',
        int $courseid = 0
    ): array {
        $params = self::validate_parameters(
            self::execute_parameters(),
            compact('listid', 'level', 'topic', 'texttype', 'words', 'keywords', 'courseid')
        );
        tools::require_access($params['courseid']);
        return tools::generate(
            $params['listid'],
            $params['level'],
            $params['topic'],
            $params['texttype'],
            $params['words'],
            $params['keywords'],
            $params['courseid']
        );
    }

    /**
     * Return structure for generate_passage.
     *
     * @return external_single_structure
     */
    public static function execute_returns(): external_single_structure {
        return new external_single_structure([
            'title' => new external_value(PARAM_TEXT, 'A title for the passage'),
            'words' => new external_value(PARAM_INT, 'Words in the passage'),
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
                'value' => new external_value(PARAM_TEXT, 'The figure for the passage'),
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
