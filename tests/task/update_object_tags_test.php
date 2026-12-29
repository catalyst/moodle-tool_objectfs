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

namespace tool_objectfs\task;

use core\task\manager;
use moodle_exception;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\CoversMethod;
use tool_objectfs\local\tag\tag_manager;
use tool_objectfs\tests\testcase;

/**
 * Tests update_object_tags
 *
 * @package   tool_objectfs
 * @author    Matthew Hilton <matthewhilton@catalyst-au.net>
 * @copyright Catalyst IT
 * @license   http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
#[CoversClass(update_object_tags::class)]
#[CoversMethod(update_object_tags::class, 'get_iteration')]
#[CoversMethod(update_object_tags::class, 'get_status_badge')]
final class update_object_tags_test extends testcase {
    /**
     * Creates object with tags needing to be synced
     * @param string $contents contents of object to create.
     * @return stdClass object record
     */
    private function create_object_needing_tag_sync(string $contents) {
        global $DB;
        $object = $this->create_duplicated_object($contents);
        $DB->set_field('tool_objectfs_objects', 'tagsyncstatus', tag_manager::SYNC_STATUS_NEEDS_SYNC, ['id' => $object->id]);
        return $object;
    }

    /**
     * Tests task exits when the tagging feature is disabled.
     */
    public function test_not_enabled(): void {
        $this->resetAfterTest();

        // By default filesystem does not support and tagging not enabled, so should error.
        $task = new update_object_tags();

        $this->expectException(moodle_exception::class);
        $this->expectExceptionMessage(get_string('tagging:migration:notsupported', 'tool_objectfs'));
        $task->execute();
    }

    /**
     * Tests handles an invalid iteration limit
     */
    public function test_invalid_iteration_limit(): void {
        $this->resetAfterTest();
        $this->enable_filesystem_and_set_tagging(true);

        // This should be greater than 1, if zero should error.
        set_config('maxtaggingiterations', 0, 'tool_objectfs');

        // Give it a valid iteration number though.
        $task = new update_object_tags();
        $task->set_custom_data(['iteration' => 5]);

        $this->expectException(moodle_exception::class);
        $this->expectExceptionMessage(get_string('tagging:migration:invaliditerations', 'tool_objectfs'));
        $task->execute();
    }

    /**
     * Tests handles an invalid number of iterations in custom data
     */
    public function test_invalid_iteration_number(): void {
        $this->resetAfterTest();
        $this->enable_filesystem_and_set_tagging(true);

        // Give it a valid max iteration number.
        set_config('maxtaggingiterations', 5, 'tool_objectfs');

        // But don't set the iteration number on the customdata at all.
        $this->expectException(moodle_exception::class);
        $this->expectExceptionMessage(get_string('tagging:migration:invaliditerations', 'tool_objectfs'));

        $task = new update_object_tags();
        $task->execute();
    }

    /**
     * Tests exits when there are no more objects needing to be synced
     */
    public function test_no_more_objects_to_sync(): void {
        $this->resetAfterTest();
        $this->enable_filesystem_and_set_tagging(true);
        set_config('maxtaggingiterations', 5, 'tool_objectfs');
        $task = new update_object_tags();
        $task->set_custom_data(['iteration' => 1]);

        // This should not error, only output a string since it is successfully completed.
        $this->expectOutputString("No more objects found that need tagging, exiting.\n");
        $task->execute();
    }

    /**
     * Tests maxtaggingiterations is correctly checked
     */
    public function test_max_iterations(): void {
        $this->resetAfterTest();
        $this->enable_filesystem_and_set_tagging(true);

        // Set max 1 iteration.
        set_config('maxtaggingiterations', 1, 'tool_objectfs');
        set_config('maxtaggingperrun', 100, 'tool_objectfs');

        $task = new update_object_tags();

        // Give it an iteration number higher.
        $task->set_custom_data(['iteration' => 5]);

        $this->expectException(moodle_exception::class);
        $this->expectExceptionMessage(get_string('tagging:migration:limitreached', 'tool_objectfs', 5));
        $task->execute();
    }

    /**
     * Tests a successful tagging run where it needs to requeue for further processing
     */
    public function test_tagging_run_with_requeue(): void {
        $this->resetAfterTest();
        $this->enable_filesystem_and_set_tagging(true);

        // Set max 1 object per run.
        set_config('maxtaggingperrun', 1, 'tool_objectfs');
        set_config('maxtaggingiterations', 5, 'tool_objectfs');

        // Create two objects needing sync.
        $this->create_object_needing_tag_sync('object 1');
        $this->create_object_needing_tag_sync('object 2');
        $this->assertCount(2, tag_manager::get_objects_needing_sync(100));

        $task = new update_object_tags();
        $task->set_custom_data(['iteration' => 1]);

        $this->expectOutputString("Requeing self for another iteration.\n");
        $task->execute();

        // Ensure that 1 object had its sync status updated.
        $this->assertCount(1, tag_manager::get_objects_needing_sync(100));

        // Ensure there is another task that was re-queued with the iteration incremented.
        $tasks = manager::get_adhoc_tasks(update_object_tags::class);
        $this->assertCount(1, $tasks);
        $task = current($tasks);
        $this->assertNotEmpty($task->get_custom_data());
        $this->assertEquals(2, $task->get_custom_data()->iteration);
    }

    /**
     * Tests get_iteration
     */
    public function test_get_iteration(): void {
        $task = new update_object_tags();

        // No custom data, should return zero.
        $this->assertEquals(0, $task->get_iteration());

        // Set iteration, it should return that.
        $task->set_custom_data([
            'iteration' => 5,
        ]);
        $this->assertEquals(5, $task->get_iteration());
    }

    /**
     * Tests getting status badge
     */
    public function test_get_status_badge(): void {
        // Spawn three tasks and break each one in a different way.
        // Test their badge output.
        $task1 = new update_object_tags();
        $this->assertStringContainsString(
            get_string('status:waiting', 'tool_objectfs'),
            $task1->get_status_badge()
        );

        $task2 = new update_object_tags();
        $task2->set_fail_delay(1000);
        $this->assertStringContainsString(
            get_string('status:failing', 'tool_objectfs', 1000),
            $task2->get_status_badge()
        );

        $task3 = new update_object_tags();
        $task3->set_timestarted(1000);
        $this->assertStringContainsString(
            get_string('status:running', 'tool_objectfs'),
            $task3->get_status_badge()
        );
    }
}
