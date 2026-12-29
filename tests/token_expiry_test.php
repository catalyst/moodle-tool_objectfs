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

namespace tool_objectfs;

use core\check\result;
use PHPUnit\Framework\Attributes\CoversClass;
use tool_objectfs\check\token_expiry;
use tool_objectfs\local\manager;
use tool_objectfs\tests\testcase;

/**
 * Token expiry check test.
 *
 * @package   tool_objectfs
 * @copyright Catalyst IT
 * @license   http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
#[CoversClass(token_expiry::class)]
final class token_expiry_test extends testcase {
    /**
     * Provides to test_get_result
     * @return array
     */
    public static function get_result_provider(): array {
        return [
            'ok' => [
                'expirytime' => time() + 10 * DAYSECS,
                'warnperiod' => 5 * DAYSECS,
                'expectedresult' => result::OK,
            ],
            'warning' => [
                'expirytime' => time() + DAYSECS,
                'warnperiod' => 5 * DAYSECS,
                'expectedresult' => result::WARNING,
            ],
            'expired' => [
                'expirytime' => time() - DAYSECS,
                'warnperiod' => 5 * DAYSECS,
                'expectedresult' => result::CRITICAL,
            ],
        ];
    }

    /**
     * Tests getting check result
     *
     * The plugin supports Moodle versions that ignore PHPUnit attributes, so the provider is iterated directly
     * rather than via #[DataProvider].
     */
    public function test_get_result(): void {
        global $CFG;
        foreach (self::get_result_provider() as $casename => $case) {
            $config = manager::get_objectfs_config();
            $config->filesystem = '\\tool_objectfs\\tests\\test_file_system';
            manager::set_objectfs_config($config);

            $CFG->objectfs_phpunit_token_expiry_time = $case['expirytime'];
            set_config('tokenexpirywarnperiod', $case['warnperiod'], 'tool_objectfs');

            $check = new token_expiry();
            $result = $check->get_result();
            $this->assertEquals($case['expectedresult'], $result->get_status(), 'Case ' . $casename);
        }
    }
}
