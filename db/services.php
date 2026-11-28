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
 * Service file
 *
 * @package mod_ogte
 * @copyright  1999 onwards Martin Dougiamas  {@link http://moodle.com}
 * @copyright  2021 Tengku Alauddin - din@pukunui.net
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 **/

defined('MOODLE_INTERNAL') || die();

$functions = array(
    'mod_ogte_get_entry' => array(
        'classname'   => 'mod_ogte_external',
        'methodname'  => 'get_entry',
        'classpath'   => 'mod/ogte/externallib.php',
        'description' => 'Gets the user\'s ogte.',
        'type'        => 'read',
        'ajax' => true,
        'services' => array(MOODLE_OFFICIAL_MOBILE_SERVICE)
    ),
    'mod_ogte_set_text' => array(
        'classname'   => 'mod_ogte_external',
        'methodname'  => 'set_text',
        'classpath'   => 'mod/ogte/externallib.php',
        'description' => 'Sets the ogte text.',
        'type'        => 'write',
        'ajax' => true,
        'services' => array(MOODLE_OFFICIAL_MOBILE_SERVICE)
    ),
    'mod_ogte_get_coverage' => array(
        'classname'   => 'mod_ogte_external',
        'methodname'  => 'get_coverage',
        'description' => 'see how a passage is covered by a list/level' ,
        'classpath'   => 'mod/ogte/externallib.php',
        'capabilities' => 'mod/ogte:use',
        'type'        => 'read',
        'ajax'        => true,
    ),
    'mod_ogte_call_ai' => array(
        'classname'   => 'mod_ogte_external',
        'methodname'  => 'call_ai',
        'classpath'   => 'mod/ogte/externallib.php',
        'description' => 'Write, rewrite or correct a passage with the site AI provider.',
        'capabilities' => 'mod/ogte:useai',
        'type'        => 'read',
        'ajax'        => true,
        // A call can take a minute, so do not hold the session lock while it runs.
        'readonlysession' => true,
    ),
    'mod_ogte_analyse_text' => array(
        'classname'   => 'mod_ogte_external',
        'methodname'  => 'analyse_text',
        'classpath'   => 'mod/ogte/externallib.php',
        'description' => 'Text Rewriter: coverage of a passage at each level of a list, and its sentence figures.',
        'capabilities' => 'mod/ogte:use',
        'type'        => 'read',
        'ajax'        => true,
    ),
    'mod_ogte_simplify_text' => array(
        'classname'   => 'mod_ogte_external',
        'methodname'  => 'simplify_text',
        'classpath'   => 'mod/ogte/externallib.php',
        'description' => 'Text Rewriter: simplify a passage to a level, or repair the last attempt, and check it.',
        'capabilities' => 'mod/ogte:useai',
        'type'        => 'read',
        'ajax'        => true,
        'readonlysession' => true,
    ),
    'mod_ogte_generate_text' => array(
        'classname'   => 'mod_ogte_external',
        'methodname'  => 'generate_text',
        'classpath'   => 'mod/ogte/externallib.php',
        'description' => 'Text Generator: write a text at a level, or repair the last attempt, and check it.',
        'capabilities' => 'mod/ogte:useai',
        'type'        => 'read',
        'ajax'        => true,
        'readonlysession' => true,
    ),
    'mod_ogte_preview_prompt' => array(
        'classname'   => 'mod_ogte_external',
        'methodname'  => 'preview_prompt',
        'classpath'   => 'mod/ogte/externallib.php',
        'description' => 'Show an AI prompt as it would be sent for a sample text and word list level. No AI call.',
        'capabilities' => 'mod/ogte:manageprompts',
        'type'        => 'read',
        'ajax'        => true,
        'readonlysession' => true,
    ),
    // The tools for external clients (mcp.php, rest.php), in the ogtemcpservice below. They are not ajax callable:
    // the activity pages have their own functions above, which work inside one activity.
    'mod_ogte_list_courses' => [
        'classname' => 'mod_ogte\\external\\list_courses',
        'methodname' => 'execute',
        'description' => 'List the user\'s courses that use OGTE. Only needed to use a word list that belongs to a '
            . 'course: pass a course id from here as courseid to the other tools.',
        'type' => 'read',
        'capabilities' => 'mod/ogte:usemcp',
        'loginrequired' => true,
    ],
    'mod_ogte_list_wordlists' => [
        'classname' => 'mod_ogte\\external\\list_wordlists',
        'methodname' => 'execute',
        'description' => 'List the word lists a text can be measured against, with the levels of each. Call this '
            . 'first: the other tools need a list id and a level number from here.',
        'type' => 'read',
        'capabilities' => 'mod/ogte:usemcp',
        'loginrequired' => true,
    ],
    'mod_ogte_evaluate_passage' => [
        'classname' => 'mod_ogte\\external\\evaluate_passage',
        'methodname' => 'execute',
        'description' => 'Estimate how hard a passage is: its coverage at every level of a word list, the level it '
            . 'is at, and its sentence figures. With a level, also lists the words above that level. No AI is used.',
        'type' => 'read',
        'capabilities' => 'mod/ogte:usemcp',
        'loginrequired' => true,
    ],
    'mod_ogte_simplify_passage' => [
        'classname' => 'mod_ogte\\external\\simplify_passage',
        'methodname' => 'execute',
        'description' => 'Rewrite a passage so it is at a chosen level of a word list, keeping its meaning. The '
            . 'result is checked against the list and repaired, so a call can take a minute or more.',
        'type' => 'read',
        'capabilities' => 'mod/ogte:usemcp',
        'loginrequired' => true,
    ],
    'mod_ogte_generate_passage' => [
        'classname' => 'mod_ogte\\external\\generate_passage',
        'methodname' => 'execute',
        'description' => 'Write a new passage about a topic at a chosen level of a word list. The result is checked '
            . 'against the list and repaired, so a call can take a minute or more.',
        'type' => 'read',
        'capabilities' => 'mod/ogte:usemcp',
        'loginrequired' => true,
    ],
);

$services = [
    'OGTE MCP Service' => [
        'name' => 'OGTE MCP Service',
        'shortname' => 'ogtemcpservice',
        'functions' => [
            'mod_ogte_list_courses',
            'mod_ogte_list_wordlists',
            'mod_ogte_evaluate_passage',
            'mod_ogte_simplify_passage',
            'mod_ogte_generate_passage',
        ],
        'enabled' => 1,
        'requiredcapability' => 'mod/ogte:usemcp',
        'restrictedusers' => 0,
        'downloadfiles' => 0,
        'uploadfiles' => 0,
    ],
];
