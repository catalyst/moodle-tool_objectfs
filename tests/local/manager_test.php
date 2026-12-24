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
 * @covers \tool_objectfs\local\manager
 */

namespace tool_objectfs\local;

/**
 * tool_objectfs manager class tests.
 *
 * @covers \tool_objectfs\local\manager
 */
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
     * @dataProvider all_extensions_whitelisted_provider
     *
     * @param  mixed  $signingwhitelist  Config setting
     * @param  bool   $result            Expected result
     * @throws \dml_exception
     */
    public function test_all_extensions_whitelisted($signingwhitelist, $result): void {
        if (isset($signingwhitelist)) {
            set_config('signingwhitelist', $signingwhitelist, 'tool_objectfs');
        }
        $this->assertEquals($result, manager::all_extensions_whitelisted());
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
     * @dataProvider is_extension_whitelisted_provider
     *
     * @param  mixed   $signingwhitelist  Config setting
     * @param  string  $filename          File name
     * @param  bool    $result            Expected result
     * @throws \dml_exception
     */
    public function test_is_extension_whitelisted($signingwhitelist, $filename, $result): void {
        if (isset($signingwhitelist)) {
            set_config('signingwhitelist', $signingwhitelist, 'tool_objectfs');
        }
        $this->assertEquals($result, manager::is_extension_whitelisted($filename));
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
     * @dataProvider get_header_provider
     *
     * @param  array   $headers     Headers
     * @param  string  $search      What we are searching for
     * @param  bool    $expected    Expected result
     */
    public function test_get_header($headers, $search, $expected): void {
        $actual = manager::get_header($headers, $search);
        $this->assertEquals($expected, $actual);
    }

    /**
     * Background tasks use the file system set in config.php, so they run the same class as web requests.
     */
    public function test_get_filesystem_uses_class_set_in_config_php(): void {
        global $CFG;
        require_once(__DIR__ . '/../fixtures/configured_file_system.php');

        $CFG->alternative_file_system_class = '\\tool_objectfs\\tests\\configured_file_system';
        $config = manager::get_objectfs_config();
        $config->filesystem = '\\tool_objectfs\\tests\\test_file_system';

        $this->assertInstanceOf(\tool_objectfs\tests\configured_file_system::class, manager::get_filesystem($config));
    }

    /**
     * Without an objectfs file system in config.php, the class from the objectfs settings is used.
     *
     * @dataProvider get_filesystem_falls_back_provider
     *
     * @param string|null $configured Value of $CFG->alternative_file_system_class
     */
    public function test_get_filesystem_falls_back_to_setting(?string $configured): void {
        global $CFG;

        if ($configured === null) {
            unset($CFG->alternative_file_system_class);
        } else {
            $CFG->alternative_file_system_class = $configured;
        }
        $config = manager::get_objectfs_config();
        $config->filesystem = '\\tool_objectfs\\tests\\test_file_system';

        $filesystem = manager::get_filesystem($config);
        $this->assertSame(\tool_objectfs\tests\test_file_system::class, get_class($filesystem));
    }

    /**
     * The saved objectfs settings are loaded when no config is passed in.
     */
    public function test_get_filesystem_loads_config_when_not_given(): void {
        global $CFG;

        unset($CFG->alternative_file_system_class);
        set_config('filesystem', '\\tool_objectfs\\tests\\test_file_system', 'tool_objectfs');

        $this->assertSame(\tool_objectfs\tests\test_file_system::class, get_class(manager::get_filesystem()));
    }

    /**
     * Data provider for test_get_filesystem_falls_back_to_setting().
     *
     * @return array
     */
    public static function get_filesystem_falls_back_provider(): array {
        return [
            'not set' => [null],
            'empty' => [''],
            'not an objectfs file system' => ['\\file_system_filedir'],
            'class does not exist' => ['\\tool_objectfs\\tests\\no_such_file_system'],
        ];
    }
}
