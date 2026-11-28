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

use mod_ogte\constants;
use mod_ogte\external\evaluate_passage;
use mod_ogte\external\generate_passage;
use mod_ogte\external\list_courses;
use mod_ogte\external\list_wordlists;

/**
 * Tests for the tools external clients use: who may use which word lists. No AI calls are made.
 *
 * @package    mod_ogte
 * @copyright  2026 Justin Hunt (poodllsupport@gmail.com)
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
#[\PHPUnit\Framework\Attributes\CoversClass(tools::class)]
#[\PHPUnit\Framework\Attributes\CoversClass(facade::class)]
final class tools_test extends \advanced_testcase {
    /**
     * Make a small two level word list: level 1 is the, cat, sat; level 2 adds on, a, mat.
     *
     * @param int $courseid 0 for a site list.
     * @param bool $targets Give the levels sentence targets.
     * @return \stdClass The list record.
     */
    protected function make_list(int $courseid = 0, bool $targets = false): \stdClass {
        global $DB;
        $extra = $targets ? ['cefr' => 'A1', 'avgsentence' => 5, 'maxsentence' => 8] : [];
        $levels = [
            ['name' => 'One', 'top' => 3, 'bottom' => 1] + $extra,
            ['name' => 'Two', 'top' => 6, 'bottom' => 4] + $extra,
        ];
        $list = (object) ['courseid' => $courseid, 'name' => 'Test list ' . random_string(6), 'lang' => 'en-US',
            'props' => json_encode($levels), 'ispropernouns' => 0, 'hasmultiwordterms' => 0, 'status' => 1,
            'description' => 'A test list', 'timecreated' => time(), 'timemodified' => time()];
        $list->id = $DB->insert_record(constants::M_LISTSTABLE, $list);
        foreach (['the', 'cat', 'sat', 'on', 'a', 'mat'] as $rank => $word) {
            $DB->insert_record(constants::M_WORDSTABLE, ['list' => $list->id, 'listrank' => $rank + 1,
                'word' => $word, 'headword' => $word]);
        }
        return $list;
    }

    /**
     * Make a user who has mod/ogte:usemcp in the system context, and log them in.
     *
     * @return \stdClass
     */
    protected function make_mcp_user(): \stdClass {
        $user = $this->getDataGenerator()->create_user();
        $roleid = $this->getDataGenerator()->create_role();
        assign_capability(tools::CAPABILITY, CAP_ALLOW, $roleid, \context_system::instance());
        role_assign($roleid, $user->id, \context_system::instance());
        $this->setUser($user);
        return $user;
    }

    /**
     * The ids of the lists list_wordlists returns.
     *
     * @param int $courseid
     * @return int[]
     */
    protected function listed_ids(int $courseid = 0): array {
        return array_column(list_wordlists::execute($courseid)['wordlists'], 'listid');
    }

    /**
     * The service and its five functions are installed.
     */
    public function test_service(): void {
        $names = array_map([facade::class, 'short_name'], facade::function_names());
        sort($names);
        $this->assertEquals(
            ['evaluate_passage', 'generate_passage', 'list_courses', 'list_wordlists', 'simplify_passage'],
            $names
        );
    }

    /**
     * Without mod/ogte:usemcp nothing can be used.
     */
    public function test_capability_required(): void {
        $this->resetAfterTest();
        $this->setUser($this->getDataGenerator()->create_user());
        $this->expectException(\required_capability_exception::class);
        list_wordlists::execute();
    }

    /**
     * Only the site's lists by default; a course's lists for a user enrolled in it.
     */
    public function test_wordlists_by_course(): void {
        $this->resetAfterTest();
        $course = $this->getDataGenerator()->create_course();
        $other = $this->getDataGenerator()->create_course();
        $sitelist = $this->make_list();
        $courselist = $this->make_list($course->id, true);
        $otherlist = $this->make_list($other->id);
        $user = $this->make_mcp_user();
        $this->getDataGenerator()->enrol_user($user->id, $course->id);

        $ids = $this->listed_ids();
        $this->assertContains((int) $sitelist->id, $ids);
        $this->assertNotContains((int) $courselist->id, $ids);

        $ids = $this->listed_ids($course->id);
        $this->assertContains((int) $sitelist->id, $ids);
        $this->assertContains((int) $courselist->id, $ids);
        $this->assertNotContains((int) $otherlist->id, $ids);

        $lists = array_column(list_wordlists::execute($course->id)['wordlists'], null, 'listid');
        $this->assertEquals('course', $lists[$courselist->id]['scope']);
        $this->assertTrue($lists[$courselist->id]['cangenerate']);
        $this->assertFalse($lists[$sitelist->id]['cangenerate']);
        $this->assertEquals([1, 2], array_column($lists[$sitelist->id]['levels'], 'level'));
    }

    /**
     * A course's lists are refused to a user who is not enrolled in it.
     */
    public function test_not_enrolled(): void {
        $this->resetAfterTest();
        $course = $this->getDataGenerator()->create_course();
        $this->make_mcp_user();
        try {
            list_wordlists::execute($course->id);
            $this->fail('Expected an exception');
        } catch (\moodle_exception $e) {
            // A course the user cannot enter is refused by core, before our own check.
            $this->assertContains($e->errorcode, ['mcp_notenrolled', 'requireloginerror']);
        }
        // Even an administrator, who can enter any course, must be enrolled.
        $this->setAdminUser();
        try {
            list_wordlists::execute($course->id);
            $this->fail('Expected an exception');
        } catch (\moodle_exception $e) {
            $this->assertEquals('mcp_notenrolled', $e->errorcode);
        }
    }

    /**
     * A course list can only be evaluated against with its course id.
     */
    public function test_evaluate(): void {
        $this->resetAfterTest();
        $course = $this->getDataGenerator()->create_course();
        $courselist = $this->make_list($course->id);
        $user = $this->make_mcp_user();
        $this->getDataGenerator()->enrol_user($user->id, $course->id);
        $passage = 'The cat sat on a mat. The cat ran on.';

        try {
            evaluate_passage::execute($courselist->id, $passage);
            $this->fail('Expected an exception');
        } catch (\moodle_exception $e) {
            $this->assertEquals('mcp_listnotavailable', $e->errorcode);
        }

        $result = evaluate_passage::execute($courselist->id, $passage, 1, '', $course->id);
        $this->assertEquals(10, $result['stats']['words']);
        $this->assertEquals([1, 2], array_column($result['levels'], 'level'));
        $this->assertEquals(50.0, $result['levels'][0]['coverage']);
        $this->assertEquals(90.0, $result['levels'][1]['coverage']);
        $this->assertEquals(3, $result['currentlevel']);
        $detail = $result['leveldetail'];
        $this->assertEquals(['word' => 'on', 'count' => 2, 'level' => 2], $detail['outoflevel'][0]);
        $this->assertEquals([['word' => 'ran', 'count' => 1]], $detail['outoflist']);

        // An ignored word counts as known.
        $result = evaluate_passage::execute($courselist->id, $passage, 0, 'ran', $course->id);
        $this->assertEquals(100.0, $result['levels'][1]['coverage']);
        $this->assertEquals(2, $result['currentlevel']);
        $this->assertArrayNotHasKey('leveldetail', $result);

        try {
            evaluate_passage::execute($courselist->id, $passage, 3, '', $course->id);
            $this->fail('Expected an exception');
        } catch (\moodle_exception $e) {
            $this->assertEquals('mcp_unknownlevel', $e->errorcode);
        }
    }

    /**
     * A list without sentence targets cannot generate, and the AI is only reached after the checks.
     */
    public function test_generate_checks(): void {
        $this->resetAfterTest();
        set_config('aiprovider', '', 'mod_ogte');
        $plain = $this->make_list();
        $withtargets = $this->make_list(0, true);
        $this->make_mcp_user();

        $expected = [[$plain->id, 'nonfiction', 'mcp_notargets'], [$withtargets->id, 'poem', 'mcp_unknowntexttype'],
            [$withtargets->id, 'fiction', 'noaiprovider']];
        foreach ($expected as [$listid, $texttype, $errorcode]) {
            try {
                generate_passage::execute($listid, 1, 'Cats', $texttype);
                $this->fail('Expected an exception');
            } catch (\moodle_exception $e) {
                $this->assertEquals($errorcode, $e->errorcode);
            }
        }
    }

    /**
     * Only the user's courses that have an OGTE activity are listed.
     */
    public function test_list_courses(): void {
        $this->resetAfterTest();
        $with = $this->getDataGenerator()->create_course();
        $without = $this->getDataGenerator()->create_course();
        $notmine = $this->getDataGenerator()->create_course();
        $this->getDataGenerator()->create_module('ogte', ['course' => $with->id]);
        $this->getDataGenerator()->create_module('ogte', ['course' => $notmine->id]);
        $this->make_list($with->id);
        $user = $this->make_mcp_user();
        $this->getDataGenerator()->enrol_user($user->id, $with->id);
        $this->getDataGenerator()->enrol_user($user->id, $without->id);

        $courses = list_courses::execute()['courses'];
        $this->assertEquals([(int) $with->id], array_column($courses, 'id'));
        $this->assertEquals(1, $courses[0]['activities']);
        $this->assertEquals(1, $courses[0]['wordlists']);
    }
}
