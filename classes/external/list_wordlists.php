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
 * List the word lists that can be used, with their levels.
 *
 * @package    mod_ogte
 * @copyright  2026 Justin Hunt (poodllsupport@gmail.com)
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class list_wordlists extends external_api {
    /**
     * Parameters for list_wordlists.
     *
     * @return external_function_parameters
     */
    public static function execute_parameters(): external_function_parameters {
        return new external_function_parameters([
            'courseid' => new external_value(
                PARAM_INT,
                'Leave out for the site word lists only. To add a course\'s own word lists, the id of that course, '
                    . 'from list_courses',
                VALUE_DEFAULT,
                0
            ),
        ]);
    }

    /**
     * The site's word lists, and a course's if one is given.
     *
     * @param int $courseid
     * @return array
     */
    public static function execute(int $courseid = 0): array {
        $params = self::validate_parameters(self::execute_parameters(), ['courseid' => $courseid]);
        tools::require_access($params['courseid']);
        return ['wordlists' => tools::wordlists($params['courseid'])];
    }

    /**
     * Return structure for list_wordlists.
     *
     * @return external_single_structure
     */
    public static function execute_returns(): external_single_structure {
        return new external_single_structure([
            'wordlists' => new external_multiple_structure(new external_single_structure([
                'listid' => new external_value(PARAM_INT, 'The list id, to pass as listid'),
                'name' => new external_value(PARAM_TEXT, 'The list name'),
                'description' => new external_value(PARAM_TEXT, 'What the list is'),
                'scope' => new external_value(PARAM_ALPHA, 'site, or course for a course\'s own list'),
                'courseid' => new external_value(PARAM_INT, 'The course a course list belongs to, 0 for a site list. '
                    . 'Pass it as courseid whenever you use a course list'),
                'language' => new external_value(PARAM_TEXT, 'Language code of the list, e.g. en-US'),
                'languagename' => new external_value(PARAM_TEXT, 'Language of the list, e.g. English'),
                'headwords' => new external_value(PARAM_INT, 'Headwords in the list'),
                'allwords' => new external_value(PARAM_INT, 'Words in the list, counting every form of a headword'),
                'cangenerate' => new external_value(PARAM_BOOL, 'Can generate_passage use this list? It needs every '
                    . 'level to have sentence length targets'),
                'levels' => new external_multiple_structure(new external_single_structure([
                    'level' => new external_value(PARAM_INT, 'The level number, from 1 (easiest), to pass as level'),
                    'name' => new external_value(PARAM_TEXT, 'The level name'),
                    'label' => new external_value(PARAM_TEXT, 'Short label, e.g. Level 3 (A2)'),
                    'cefr' => new external_value(PARAM_TEXT, 'CEFR level, may be empty'),
                    'toprank' => new external_value(PARAM_INT, 'The level covers the list\'s words up to this rank'),
                    'avgsentence' => new external_value(PARAM_INT, 'Target average sentence length in words, 0 if none'),
                    'maxsentence' => new external_value(PARAM_INT, 'Longest sentence allowed in words, 0 if none'),
                    'description' => new external_value(PARAM_TEXT, 'What text at this level is like, may be empty'),
                ])),
            ])),
        ]);
    }
}
