<?php
// This file is part of Moodle - https://moodle.org/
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
// along with Moodle.  If not, see <https://www.gnu.org/licenses/>.

namespace tool_objectfs\local;

use PHPUnit\Framework\Attributes\CoversClass;

/**
 * Tests for location query helpers.
 *
 * @package tool_objectfs
 * @copyright Catalyst IT
 * @license http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
#[CoversClass(location_query::class)]
final class location_query_test extends \tool_objectfs\tests\testcase {
    /**
     * Location values and their expected bit-column representations.
     *
     * @return array
     */
    public static function location_bits_provider(): array {
        return [
            'orphaned' => [-2, [1, 0, 0]],
            'error' => [-1, [0, 1, 0]],
            'local' => [0, [1, 1, 0]],
            'duplicated' => [1, [1, 1, 1]],
            'external' => [2, [0, 1, 1]],
        ];
    }

    /**
     * Test location values map to their bit-column values.
     *
     * The plugin supports Moodle versions that ignore PHPUnit attributes, so the provider is iterated directly
     * rather than via #[DataProvider].
     */
    public function test_bits(): void {
        foreach (self::location_bits_provider() as $casename => $case) {
            [$location, $expected] = $case;
            $this->assertSame($expected, location_query::bits($location), 'Case ' . $casename);
        }
    }

    /**
     * Test legacy and bit-column SQL conditions, with and without an alias.
     *
     * The plugin supports Moodle versions that ignore PHPUnit attributes, so the provider is iterated directly
     * rather than via #[DataProvider].
     */
    public function test_condition(): void {
        foreach (self::location_bits_provider() as $casename => $case) {
            [$location, $bits] = $case;
            $message = 'Case ' . $casename;

            set_config('locationbitsmigrationcomplete', 0, 'tool_objectfs');
            $this->assertSame('location = ' . $location, location_query::condition($location), $message);
            $this->assertSame('o.location = ' . $location, location_query::condition($location, 'o'), $message);

            set_config('locationbitsmigrationcomplete', 1, 'tool_objectfs');
            $expected = sprintf(
                'in_filedir = %d AND in_mdl_files = %d AND in_remote = %d',
                $bits[0],
                $bits[1],
                $bits[2]
            );
            $expectedaliased = sprintf(
                'o.in_filedir = %d AND o.in_mdl_files = %d AND o.in_remote = %d',
                $bits[0],
                $bits[1],
                $bits[2]
            );
            $this->assertSame($expected, location_query::condition($location), $message);
            $this->assertSame($expectedaliased, location_query::condition($location, 'o'), $message);
        }
    }

    /**
     * Test objects match only when their bit columns represent the location.
     *
     * The plugin supports Moodle versions that ignore PHPUnit attributes, so the provider is iterated directly
     * rather than via #[DataProvider].
     */
    public function test_matches(): void {
        foreach (self::location_bits_provider() as $casename => $case) {
            [$location, $bits] = $case;
            $message = 'Case ' . $casename;
            $object = (object) [
                'in_filedir' => $bits[0],
                'in_mdl_files' => $bits[1],
                'in_remote' => $bits[2],
            ];
            $this->assertTrue(location_query::matches($object, $location), $message);

            foreach (['in_filedir', 'in_mdl_files', 'in_remote'] as $field) {
                $incorrectobject = clone $object;
                $incorrectobject->$field = 1 - $incorrectobject->$field;
                $this->assertFalse(location_query::matches($incorrectobject, $location), $message . ' field ' . $field);
            }
        }
    }

    /**
     * Test matches rejects objects missing a bit column.
     */
    public function test_matches_rejects_missing_bit_column(): void {
        $object = (object) [
            'in_filedir' => 1,
            'in_mdl_files' => 1,
        ];
        $this->assertFalse(location_query::matches($object, 0));
    }
}
