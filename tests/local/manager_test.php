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
 * tool_objectfs manager class tests.
 *
 * @package   tool_objectfs
 * @author    Mikhail Golenkov <mikhailgolenkov@catalyst-au.net>
 * @copyright Catalyst IT
 * @license   http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

namespace tool_objectfs\local;

use PHPUnit\Framework\Attributes\CoversClass;

/**
 * tool_objectfs manager class tests.
 */
#[CoversClass(manager::class)]
final class manager_test extends \tool_objectfs\tests\testcase {
    /**
     * Data provider for test_all_extensions_whitelisted().
     *
     * @return array
     */
    public static function all_extensions_whitelisted_provider(): array {
        return [
            [null, false],
            ['', false],
            ['audio', false],
            ['archive,audio', false],
            ['*', true],
        ];
    }

    /**
     * Test all_extensions_whitelisted().
     *
     * The plugin supports Moodle versions that ignore PHPUnit attributes, so the provider is iterated directly
     * rather than via #[DataProvider].
     *
     * @throws \dml_exception
     */
    public function test_all_extensions_whitelisted(): void {
        foreach (self::all_extensions_whitelisted_provider() as $casename => $case) {
            [$signingwhitelist, $result] = $case;
            unset_config('signingwhitelist', 'tool_objectfs');
            if (isset($signingwhitelist)) {
                set_config('signingwhitelist', $signingwhitelist, 'tool_objectfs');
            }
            $this->assertEquals($result, manager::all_extensions_whitelisted(), 'Case ' . $casename);
        }
    }

    /**
     * Data provider for test_is_extension_whitelisted().
     *
     * @return array
     */
    public static function is_extension_whitelisted_provider(): array {
        return [
            [null, 'file.tar', false],
            ['', 'file.tar', false],
            ['*', 'file.tar', true],
            ['audio', 'file.tar', false],
            ['archive', 'file.tar', true],
            ['archive,audio', 'file.tar', true],
            ['audio,image', 'file.tar', false],
        ];
    }

    /**
     * Test is_extension_whitelisted().
     *
     * The plugin supports Moodle versions that ignore PHPUnit attributes, so the provider is iterated directly
     * rather than via #[DataProvider].
     *
     * @throws \dml_exception
     */
    public function test_is_extension_whitelisted(): void {
        foreach (self::is_extension_whitelisted_provider() as $casename => $case) {
            [$signingwhitelist, $filename, $result] = $case;
            unset_config('signingwhitelist', 'tool_objectfs');
            if (isset($signingwhitelist)) {
                set_config('signingwhitelist', $signingwhitelist, 'tool_objectfs');
            }
            $this->assertEquals($result, manager::is_extension_whitelisted($filename), 'Case ' . $casename);
        }
    }

    /**
     * Data provider for test_get_header().
     *
     * @return array
     */
    public static function get_header_provider(): array {
        return [
            [[], '', ''],
            [[], 'Missing header', ''],
            // Test indexed array.
            [['Content-Type: text'], 'Content-Type', 'text'],
            [['Content-Disposition: inline; filename="file.mp4"'], 'Content-Disposition', 'inline; filename="file.mp4"'],
            [['Content-Ranges: bytes 50823168-69632911/69632912'], 'Content-Ranges', 'bytes 50823168-69632911/69632912'],
            [['Content-Type: text', 'Range: bytes=0-499, -500'], 'Range', 'bytes=0-499, -500'],
            [['Content-Type: text', 'Range: bytes=0-499, -500'], 'range', 'bytes=0-499, -500'],
            // Test associative array.
            [['REQUEST_METHOD' => 'GET'], 'REQUEST_METHOD', 'GET'],
            [['REQUEST_METHOD' => 'GET'], 'request_method', 'GET'],
            [['REQUEST_METHOD' => 'GET', 'HTTP_RANGE' => 'bytes=132579328-132619239'], 'HTTP_RANGE', 'bytes=132579328-132619239'],
        ];
    }

    /**
     * Test get_header() method.
     *
     * The plugin supports Moodle versions that ignore PHPUnit attributes, so the provider is iterated directly
     * rather than via #[DataProvider].
     */
    public function test_get_header(): void {
        foreach (self::get_header_provider() as $casename => $case) {
            [$headers, $search, $expected] = $case;
            $actual = manager::get_header($headers, $search);
            $this->assertEquals($expected, $actual, 'Case ' . $casename);
        }
    }
}
