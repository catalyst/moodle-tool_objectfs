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

use coding_exception;
use tool_objectfs\local\store\object_file_system;
use tool_objectfs\local\store\signed_url;
use tool_objectfs\local\manager;
use tool_objectfs\local\tag\tag_manager;
use tool_objectfs\tests\test_client;
use tool_objectfs\tests\test_file_system;

/**
 * Test basic operations of object file system.
 *
 * @covers \tool_objectfs\local\store\object_file_system
 * @package   tool_objectfs
 * @copyright Catalyst IT
 * @license   http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class object_file_system_test extends tests\testcase {
    /**
     * set_externalclient_config
     * @param mixed $key
     * @param mixed $value
     *
     * @return void
     */
    public function set_externalclient_config($key, $value) {
        // Get a reflection of externalclient object as a property.
        $reflection = new \ReflectionClass($this->filesystem);
        $externalclientref = $reflection->getParentClass()->getProperty('externalclient');
        $externalclientref->setAccessible(true);

        // Get a reflection of externalclient->$key property.
        $property = new \ReflectionProperty($externalclientref->getValue($this->filesystem), $key);
        $property->setAccessible(true);

        // Set new value for externalclient->$key property.
        $property->setValue($externalclientref->getValue($this->filesystem), $value);
    }

    public function test_get_remote_path_from_storedfile_returns_local_path_if_local(): void {
        $file = $this->create_local_file();
        $expectedpath = $this->get_local_path_from_storedfile($file);

        $reflection = new \ReflectionMethod(object_file_system::class, 'get_remote_path_from_storedfile');
        $reflection->setAccessible(true);
        $actualpath = $reflection->invokeArgs($this->filesystem, [$file]);

        $this->assertEquals($expectedpath, $actualpath);
    }

    public function test_get_remote_path_from_storedfile_returns_external_path_if_not_local(): void {
        $file = $this->create_remote_file();
        $expectedpath = $this->get_external_path_from_storedfile($file);

        $reflection = new \ReflectionMethod(object_file_system::class, 'get_remote_path_from_storedfile');
        $reflection->setAccessible(true);
        $actualpath = $reflection->invokeArgs($this->filesystem, [$file]);

        $this->assertEquals($expectedpath, $actualpath);
    }

    public function test_get_remote_path_from_storedfile_returns_external_path_if_duplicated_and_preferexternal(): void {
        set_config('preferexternal', true, 'tool_objectfs');
        $this->reset_file_system(); // Needed to load new config.
        $file = $this->create_duplicated_file();
        $expectedpath = $this->get_external_path_from_storedfile($file);

        $reflection = new \ReflectionMethod(object_file_system::class, 'get_remote_path_from_storedfile');
        $reflection->setAccessible(true);
        $actualpath = $reflection->invokeArgs($this->filesystem, [$file]);

        $this->assertEquals($expectedpath, $actualpath);
    }

    public function test_get_remote_path_from_empty_storedfile_returns_internal_path_if_duplicated_and_preferexternal(): void {
        set_config('preferexternal', true, 'tool_objectfs');
        $this->reset_file_system(); // Needed to load new config.
        $file = $this->create_duplicated_file('');
        $expectedpath = $this->get_local_path_from_storedfile($file);

        $reflection = new \ReflectionMethod(object_file_system::class, 'get_remote_path_from_storedfile');
        $reflection->setAccessible(true);
        $actualpath = $reflection->invokeArgs($this->filesystem, [$file]);

        $this->assertEquals($expectedpath, $actualpath);
    }

    public function test_get_local_path_from_hash_will_fetch_remote_if_fetchifnotfound(): void {
        $file = $this->create_remote_file();
        $filehash = $file->get_contenthash();
        $expectedpath = $this->get_local_path_from_hash($filehash);

        $reflection = new \ReflectionMethod(object_file_system::class, 'get_local_path_from_hash');
        $reflection->setAccessible(true);
        $actualpath = $reflection->invokeArgs($this->filesystem, [$filehash, true]);

        $this->assertEquals($expectedpath, $actualpath);
        $this->assertTrue(is_readable($actualpath));
    }

    public function test_get_local_path_from_hash_fetch_remote_will_restore_file_permissions(): void {
        global $CFG;
        $file = $this->create_remote_file();
        $filehash = $file->get_contenthash();

        $reflection = new \ReflectionMethod(object_file_system::class, 'get_local_path_from_hash');
        $reflection->setAccessible(true);
        $localpath = $reflection->invokeArgs($this->filesystem, [$filehash, true]);

        $fileperms = substr(sprintf('%04o', fileperms($localpath)), -4);
        $cfgperms = substr(sprintf('%04o', $CFG->filepermissions), -4);
        $this->assertEquals($cfgperms, $fileperms);
    }

    public function test_copy_object_from_external_to_local(): void {
        $file = $this->create_remote_file();
        $filehash = $file->get_contenthash();
        $localpath = $this->get_local_path_from_storedfile($file);

        $location = $this->filesystem->copy_object_from_external_to_local_by_hash($filehash);

        $this->assertEquals(OBJECT_LOCATION_DUPLICATED, $location);
        $this->assertTrue(is_readable($localpath));
    }

    public function test_copy_object_from_external_to_local_by_hash_if_local(): void {
        $file = $this->create_local_file();
        $filehash = $file->get_contenthash();

        $location = $this->filesystem->copy_object_from_external_to_local_by_hash($filehash);

        $this->assertEquals(OBJECT_LOCATION_LOCAL, $location);
    }

    public function test_copy_object_from_external_to_local_by_hash_succeeds_if_already_duplicated(): void {
        $file = $this->create_duplicated_file();
        $filehash = $file->get_contenthash();

        $location = $this->filesystem->copy_object_from_external_to_local_by_hash($filehash);

        $this->assertEquals(OBJECT_LOCATION_DUPLICATED, $location);
    }

    public function test_copy_object_from_external_to_local_by_hash_if_not_local_and_not_remote(): void {
        $fakehash = 'this is a fake hash';

        $location = $this->filesystem->copy_object_from_external_to_local_by_hash($fakehash);

        $this->assertEquals(OBJECT_LOCATION_ERROR, $location);
    }

    public function test_copy_object_from_local_to_external_by_hash(): void {
        $file = $this->create_local_file();
        $filehash = $file->get_contenthash();
        $externalpath = $this->get_external_path_from_storedfile($file);

        $location = $this->filesystem->copy_object_from_local_to_external_by_hash($filehash);

        $this->assertEquals(OBJECT_LOCATION_DUPLICATED, $location);
        $this->assertTrue(is_readable($externalpath));
    }

    public function test_copy_object_from_local_to_external_by_hash_if_remote(): void {
        $file = $this->create_remote_file();
        $filehash = $file->get_contenthash();

        $location = $this->filesystem->copy_object_from_local_to_external_by_hash($filehash);

        $this->assertEquals(OBJECT_LOCATION_EXTERNAL, $location);
    }

    public function test_copy_object_from_local_to_external_by_hash_succeeds_if_already_duplicated(): void {
        $file = $this->create_duplicated_file();
        $filehash = $file->get_contenthash();

        $location = $this->filesystem->copy_object_from_local_to_external_by_hash($filehash);

        $this->assertEquals(OBJECT_LOCATION_DUPLICATED, $location);
    }

    public function test_copy_object_from_local_to_external_by_hash_if_not_local_and_not_remote(): void {
        $fakehash = 'this is a fake hash';

        $location = $this->filesystem->copy_object_from_local_to_external_by_hash($fakehash);

        $this->assertEquals(OBJECT_LOCATION_ERROR, $location);
    }

    public function test_delete_object_from_local_by_hash(): void {
        $file = $this->create_duplicated_file();
        $filehash = $file->get_contenthash();
        $localpath = $this->get_local_path_from_storedfile($file);

        $location = $this->filesystem->delete_object_from_local_by_hash($filehash);

        $this->assertEquals(OBJECT_LOCATION_EXTERNAL, $location);
        $this->assertFalse(is_readable($localpath));
    }

    public function test_delete_object_from_local_by_hash_if_not_remote(): void {
        $file = $this->create_local_file();
        $filehash = $file->get_contenthash();
        $localpath = $this->get_local_path_from_storedfile($file);

        $location = $this->filesystem->delete_object_from_local_by_hash($filehash);

        $this->assertEquals(OBJECT_LOCATION_LOCAL, $location);
        $this->assertTrue(is_readable($localpath));
    }

    public function test_delete_object_from_local_by_hash_if_not_local(): void {
        $fakehash = 'this is a fake hash';

        $location = $this->filesystem->delete_object_from_local_by_hash($fakehash);

        $this->assertEquals(OBJECT_LOCATION_ERROR, $location);
    }

    public function test_delete_object_from_local_by_hash_if_can_verify_external_object(): void {
        $file = $this->create_duplicated_file();
        $contenthash = $file->get_contenthash();
        $externalpath = $this->get_external_path_from_hash($contenthash);
        $localpath = $this->get_local_path_from_storedfile($file);

        $differentfilepath = __DIR__ . '/fixtures/test.txt';
        copy($differentfilepath, $externalpath);

        $location = $this->filesystem->delete_object_from_local_by_hash($contenthash);

        $this->assertEquals(OBJECT_LOCATION_EXTERNAL, $location);
        $this->assertFalse(is_readable($localpath));
    }

    /**
     * delete_empty_folders_provider
     * @return array
     */
    public static function delete_empty_folders_provider(): array {
        return [
            [
                /*
                    /filedir/test/d1/file1
                    /filedir/test/d2/file2
                    deleted: 0 dirs
                */
                ['/d1', '/d2'], ['file1', 'file2'], [true, true], true,
            ],
            [
                /*
                    /filedir/test/d1/file1
                    /filedir/test/d2/
                    deleted: 1dirs
                        - /filedir/test/d2/
                */
                ['/d1', '/d2'], ['file1'], [true, false], true,
            ],
            [
                /*
                    /filedir/test/d1/
                    /filedir/test/d2/file2
                    deleted: 1 dirs
                        - /filedir/test/d1/
                */
                ['/d1', '/d2'], ['', 'file1'], [false, true], true,
            ],
            [
                /*
                    /filedir/test/d1/
                    /filedir/test/d2/
                    deleted: 3 dirs
                        - /filedir/test/d1/
                        - /filedir/test/d2/
                        - /filedir/test/
                */
                ['/d1', '/d2'], [], [false, false], false,
            ],
        ];
    }

    public function test_readfile_if_object_is_local(): void {
        $expectedcontent = 'expected content';
        $file = $this->create_local_file($expectedcontent);

        $this->expectOutputString($expectedcontent);

        $this->filesystem->readfile($file);
    }

    public function test_readfile_if_object_is_remote(): void {
        $expectedcontent = 'expected content';
        $file = $this->create_remote_file($expectedcontent);

        $this->expectOutputString($expectedcontent);

        $this->filesystem->readfile($file);
    }

    public function test_readfile_updates_object_with_error_location_on_fail(): void {
        global $DB;
        $fakefile = $this->create_error_file();

        // Phpunit will fail if PHP warning is thrown (which we want)
        // so we surpress here.
        set_error_handler([$this, 'error_surpressor']);
        $this->filesystem->readfile($fakefile);
        restore_error_handler();

        $location = $DB->get_field('tool_objectfs_objects', 'location', ['contenthash' => $fakefile->get_contenthash()]);
        $this->assertEquals(OBJECT_LOCATION_ERROR, $location);
    }

    public function test_get_content_if_object_is_local(): void {
        $expectedcontent = 'expected content';
        $file = $this->create_local_file($expectedcontent);

        $actualcontent = $this->filesystem->get_content($file);

        $this->assertEquals($expectedcontent, $actualcontent);
    }

    public function test_get_content_if_object_is_remote(): void {
        $expectedcontent = 'expected content';
        $file = $this->create_remote_file($expectedcontent);

        $actualcontent = $this->filesystem->get_content($file);

        $this->assertEquals($expectedcontent, $actualcontent);
    }

    public function test_get_content_updates_object_with_error_location_on_fail(): void {
        global $DB;
        $fakefile = $this->create_error_file();

        // Phpunit will fail if PHP warning is thrown (which we want)
        // so we surpress here.
        set_error_handler([$this, 'error_surpressor']);
        $this->filesystem->get_content($fakefile);
        restore_error_handler();

        $location = $DB->get_field('tool_objectfs_objects', 'location', ['contenthash' => $fakefile->get_contenthash()]);
        $this->assertEquals(OBJECT_LOCATION_ERROR, $location);
    }

    /**
     * error_surpressor
     * @return void
     */
    public function error_surpressor() {
        // We do nothing. We cant surpess warnings
        // normally because phpunit will still fail.
    }

    public function test_xsendfile_returns_false_on_transient_fail(): void {
        $fakefile = $this->create_error_file();

        $result = $this->filesystem->xsendfile($fakefile->get_contenthash());

        $this->assertFalse($result);
    }

    public function test_get_content_file_handle_if_object_is_local(): void {
        $file = $this->create_local_file();

        $filehandle = $this->filesystem->get_content_file_handle($file);

        $this->assertTrue(is_resource($filehandle));
    }

    public function test_get_content_file_handle_if_object_is_remote(): void {
        $file = $this->create_remote_file();

        $filehandle = $this->filesystem->get_content_file_handle($file);

        $this->assertTrue(is_resource($filehandle));
    }

    public function test_get_content_file_handle_will_pull_remote_object_if_gzopen(): void {
        $file = $this->create_remote_file();
        $localpath = $this->get_local_path_from_storedfile($file);

        $filehandle = $this->filesystem->get_content_file_handle($file, \stored_file::FILE_HANDLE_GZOPEN);

        $this->assertTrue(is_resource($filehandle));
        $this->assertTrue(is_readable($localpath));
    }

    public function test_get_content_file_handle_throws_on_fail(): void {
        $fakefile = $this->create_error_file();

        $this->expectException(\Exception::class);
        $this->expectExceptionMessageMatches('/Failed to open object file handle/');

        $this->filesystem->get_content_file_handle($fakefile);
    }

    public function test_get_content_file_handle_does_not_set_error_location_on_transient_fail(): void {
        global $DB;

        // Create a file that physically doesn't exist so the file handle open will fail,
        // but whose DB location is LOCAL (not already -1) so we can verify it stays that way.
        $file = $this->create_local_file('transient fail test content');
        $path = $this->get_local_path_from_storedfile($file);
        unlink($path);
        manager::update_object_by_hash($file->get_contenthash(), OBJECT_LOCATION_LOCAL);

        try {
            $this->filesystem->get_content_file_handle($file);
        } catch (\Exception $e) {
            // Expected — transient failure should throw, not silently record OBJECT_LOCATION_ERROR.
            $this->assertStringContainsString('Failed to open', $e->getMessage());
        }

        $location = $DB->get_field('tool_objectfs_objects', 'location', ['contenthash' => $file->get_contenthash()]);
        $this->assertNotEquals(OBJECT_LOCATION_ERROR, $location);
    }

    public function test_remove_file_will_remove_local_file(): void {
        global $DB;
        $file = $this->create_local_file();
        $filehash = $file->get_contenthash();

        // Delete file record so remove file will remove.
        $DB->delete_records('files', ['contenthash' => $filehash]);
        $this->filesystem->remove_file($filehash);

        $islocalreadable = $this->filesystem->is_file_readable_locally_by_hash($filehash);
        $this->assertFalse($islocalreadable);
    }

    public function test_remove_file_will_not_remove_remote_file(): void {
        global $DB;
        $file = $this->create_remote_file();
        $filehash = $file->get_contenthash();

        // Delete file record so remove file will remove.
        $DB->delete_records('files', ['contenthash' => $filehash]);
        $this->filesystem->remove_file($filehash);

        $isremotereadable = $this->is_externally_readable_by_hash($filehash);
        $this->assertTrue($isremotereadable);
    }

    public function test_file_is_seekable(): void {
        $file = $this->create_remote_file('this is some content for the remote file');
        $filehandle = $this->filesystem->get_content_file_handle($file);

        $metadata = stream_get_meta_data($filehandle);

        $this->assertTrue($metadata['seekable']);
        $this->assertEquals(0, fseek($filehandle, 10, SEEK_SET));
        $this->assertTrue(rewind($filehandle));
    }

    public function test_object_storage_deleter_can_delete_object_if_enabledelete_is_on_and_object_is_local(): void {
        global $CFG;

        $CFG->forced_plugin_settings['tool_objectfs']['deleteexternal'] = TOOL_OBJECTFS_DELETE_EXTERNAL_FULL;
        $this->filesystem = new test_file_system();
        $file = $this->create_local_file();
        $filehash = $file->get_contenthash();
        $this->delete_draft_files($filehash);
        $this->filesystem->remove_file($filehash);
        $this->assertFalse($this->is_locally_readable_by_hash($filehash));
        $this->assertFalse($this->is_externally_readable_by_hash($filehash));
    }

    public function test_object_storage_deleter_can_delete_object_if_enabledelete_is_off_and_object_is_local(): void {
        global $CFG;

        $CFG->forced_plugin_settings['tool_objectfs']['deleteexternal'] = false;
        $this->filesystem = new test_file_system();
        $file = $this->create_local_file();
        $filehash = $file->get_contenthash();
        $this->delete_draft_files($filehash);
        $this->filesystem->remove_file($filehash);
        $this->assertFalse($this->is_locally_readable_by_hash($filehash));
        $this->assertFalse($this->is_externally_readable_by_hash($filehash));
    }

    public function test_object_storage_deleter_can_delete_object_if_enabledelete_is_on_and_object_is_duplicated(): void {
        global $CFG;

        $CFG->forced_plugin_settings['tool_objectfs']['deleteexternal'] = TOOL_OBJECTFS_DELETE_EXTERNAL_FULL;
        $this->filesystem = new test_file_system();
        $file = $this->create_duplicated_file();
        $filehash = $file->get_contenthash();
        $this->delete_draft_files($filehash);
        $this->filesystem->remove_file($filehash);
        $this->assertFalse($this->is_locally_readable_by_hash($filehash));
        $this->assertFalse($this->is_externally_readable_by_hash($filehash));
    }

    public function test_object_storage_deleter_can_delete_object_if_enabledelete_is_off_and_object_is_duplicated(): void {
        global $CFG;

        $CFG->forced_plugin_settings['tool_objectfs']['deleteexternal'] = false;
        $this->filesystem = new test_file_system();
        $file = $this->create_duplicated_file();
        $filehash = $file->get_contenthash();
        $this->delete_draft_files($filehash);
        $this->filesystem->remove_file($filehash);
        $this->assertFalse($this->is_locally_readable_by_hash($filehash));
        $this->assertTrue($this->is_externally_readable_by_hash($filehash));
    }

    public function test_object_storage_deleter_can_delete_object_if_enabledelete_is_on_and_object_is_remote(): void {
        global $CFG;

        $CFG->forced_plugin_settings['tool_objectfs']['deleteexternal'] = TOOL_OBJECTFS_DELETE_EXTERNAL_FULL;
        $this->filesystem = new test_file_system();
        $file = $this->create_remote_file();
        $filehash = $file->get_contenthash();
        $this->delete_draft_files($filehash);
        $this->filesystem->remove_file($filehash);
        $this->assertFalse($this->is_locally_readable_by_hash($filehash));
        $this->assertFalse($this->is_externally_readable_by_hash($filehash));
    }

    public function test_object_storage_deleter_can_delete_object_if_enabledelete_is_off_and_object_is_remote(): void {
        global $CFG;

        $CFG->forced_plugin_settings['tool_objectfs']['deleteexternal'] = false;
        $this->filesystem = new test_file_system();
        $file = $this->create_remote_file();
        $filehash = $file->get_contenthash();
        $this->delete_draft_files($filehash);
        $this->filesystem->remove_file($filehash);
        $this->assertFalse($this->is_locally_readable_by_hash($filehash));
        $this->assertTrue($this->is_externally_readable_by_hash($filehash));
    }

    public function test_object_storage_locker_can_acquire_lock_if_object_is_not_locked(): void {
        $this->filesystem = new test_file_system();
        $file = $this->create_local_file();
        $filehash = $file->get_contenthash();
        $lock = $this->acquire_object_lock($filehash);
        $this->assertEquals(gettype($lock), 'object');
        $this->assertEquals(get_class($lock), 'core\lock\lock');
        $lock->release();
    }

    public function test_can_recover_object_if_deleted_while_duplicated(): void {
        global $CFG;

        $CFG->forced_plugin_settings['tool_objectfs']['deleteexternal'] = TOOL_OBJECTFS_DELETE_EXTERNAL_TRASH;
        $this->filesystem = new test_file_system();
        $file = $this->create_duplicated_file();
        $filehash = $file->get_contenthash();
        $this->delete_draft_files($filehash);
        $this->filesystem->remove_file($filehash);
        $this->recover_file($file);
        $this->assertTrue($this->is_externally_readable_by_hash($filehash));
    }

    public function test_can_recover_object_if_deleted_while_external(): void {
        global $CFG;

        $CFG->forced_plugin_settings['tool_objectfs']['deleteexternal'] = TOOL_OBJECTFS_DELETE_EXTERNAL_TRASH;
        $this->filesystem = new test_file_system();
        $file = $this->create_remote_file();
        $filehash = $file->get_contenthash();
        $this->delete_draft_files($filehash);
        $this->filesystem->remove_file($filehash);
        $this->recover_file($file);
        $this->assertTrue($this->is_externally_readable_by_hash($filehash));
    }

    public function test_can_generate_signed_url_by_hash_if_object_is_external(): void {
        $this->filesystem = new test_file_system();
        $file = $this->create_remote_file();
        $filehash = $file->get_contenthash();
        try {
            $signedurl = $this->filesystem->externalclient->generate_presigned_url($filehash);
            $this->assertTrue($this->is_externally_readable_by_url($signedurl));
        } catch (\coding_exception $e) {
            $this->assertEquals($e->a, 'Pre-signed URLs not supported');
        }
    }

    public function test_can_generate_signed_url_with_headers(): void {
        $this->filesystem = new test_file_system();
        $file = $this->create_remote_file();
        $filehash = $file->get_contenthash();
        try {
            $headers = [
                'Content-Disposition' => 'attachment; filename="filename.txt"',
                'Content-Type' => 'text/plain',
            ];
            $signedurl = $this->filesystem->externalclient->generate_presigned_url($filehash, $headers);
            $this->assertTrue($this->is_externally_readable_by_url($signedurl));
        } catch (\coding_exception $e) {
            $this->assertEquals($e->a, 'Pre-signed URLs not supported');
        }
    }

    public function test_can_generate_signed_url_with_unicode_filename(): void {
        $this->filesystem = new test_file_system();
        $file = $this->create_remote_file();
        $filehash = $file->get_contenthash();
        try {
            $headers = [
                    'Content-Disposition' => 'attachment; filename="😀.txt"',
                    'Content-Type' => 'text/plain',
            ];
            $signedurl = $this->filesystem->externalclient->generate_presigned_url($filehash, $headers);
            $this->assertTrue($this->is_externally_readable_by_url($signedurl));
        } catch (\coding_exception $e) {
            $this->assertEquals($e->a, 'Pre-signed URLs not supported');
        }
    }

    public function test_presigned_url_configured_method_returns_false_if_not_configured(): void {
        $this->filesystem = new test_file_system();
        $this->assertFalse($this->filesystem->presigned_url_configured());
    }

    public function test_presigned_url_configured_method_returns_true_if_configured(): void {
        $this->filesystem = new test_file_system();
        $externalclient = $this->filesystem->get_external_client();

        if (!$externalclient->support_presigned_urls()) {
            $this->markTestSkipped('Pre-signed URLs not supported for given storage.');
        }

        $this->set_externalclient_config('enablepresignedurls', '1');
        $this->assertTrue($this->filesystem->presigned_url_configured());
    }

    /**
     * presigned_url_should_redirect_provider
     * @return array
     */
    public static function presigned_url_should_redirect_provider(): array {
        $provider = [];

        // Testing defaults.
        $provider[] = ['Default', 'Default', false];

        // Testing $enablepresignedurls.
        $provider[] = [1, 'Default', true];
        $provider[] = ['1', 'Default', true];
        $provider[] = [0, 'Default', false];
        $provider[] = ['0', 'Default', false];
        $provider[] = ['', 'Default', false];
        $provider[] = [null, 'Default', false];

        // Testing $presignedminfilesize.
        $provider[] = [1, 0, true];
        $provider[] = [1, '0', true];
        $provider[] = [1, '', true];

        // Testing minimum file size to be greater than file size.
        // 12 is a size of the file with 'test content' content.
        $provider[] = [1, 13, false];
        $provider[] = [1, '13', false];

        // Testing minimum file size to be less than file size.
        // 12 is a size of the file with 'test content' content.
        $provider[] = [1, 11, true];
        $provider[] = [1, '11', true];

        // Testing nulls and empty strings.
        $provider[] = [null, null, false];
        $provider[] = [null, '', false];
        $provider[] = ['', null, false];
        $provider[] = ['', '', false];

        return $provider;
    }

    /**
     * test_presigned_url_should_redirect_provider
     *
     * @dataProvider presigned_url_should_redirect_provider
     * @param mixed $enablepresignedurls enable pre-signed URLs.
     * @param mixed $presignedminfilesize minimum file size to be redirected to pre-signed URL.
     * @param bool $result expected result.
     * @throws \dml_exception
     */
    public function test_presigned_url_should_redirect_method_with_data_provider(
        $enablepresignedurls,
        $presignedminfilesize,
        $result
    ): void {
        $this->filesystem = new test_file_system();
        $externalclient = $this->filesystem->get_external_client();

        if (!$externalclient->support_presigned_urls()) {
            $this->markTestSkipped('Pre-signed URLs not supported for given storage.');
        }

        if ($enablepresignedurls !== 'Default') {
            $this->set_externalclient_config('enablepresignedurls', $enablepresignedurls);
        }

        if ($presignedminfilesize !== 'Default') {
            $this->set_externalclient_config('presignedminfilesize', $presignedminfilesize);
        }

        if ($this->filesystem->presigned_url_configured()) {
            $file = $this->create_local_file('test content');
            set_config('signingwhitelist', '*', 'tool_objectfs');
            $this->assertEquals($result, $this->filesystem->presigned_url_should_redirect($file->get_contenthash()));
            $this->assertEquals($result, $this->filesystem->presigned_url_should_redirect_file($file));
        } else {
            $this->assertEquals($result, false);
        }
    }

    /**
     * is_disallowed_presigned_filearea_provider
     *
     * @return array
     */
    public static function is_disallowed_presigned_filearea_provider(): array {
        return [
            'empty config' => [
                'disallowfileareas' => '',
                'expected' => false,
            ],
            'case-insensitive match' => [
                'disallowfileareas' => 'CORE|UNITTEST',
                'expected' => true,
            ],
            'ignore comments and invalid lines' => [
                'disallowfileareas' => implode("\n", [
                    '# comment line',
                    'invalidline',
                    'core|',
                    '|unittest',
                    'core|unittest',
                ]),
                'expected' => true,
            ],
        ];
    }

    /**
     * test_is_disallowed_presigned_filearea
     *
     * @dataProvider is_disallowed_presigned_filearea_provider
     * @param string $disallowfileareas configured disallowed component|filearea pairs.
     * @param bool $expected expected result.
     *
     * @return void
     */
    public function test_is_disallowed_presigned_filearea(string $disallowfileareas, bool $expected): void {
        set_config('disallowfileareas', $disallowfileareas, 'tool_objectfs');

        $file = $this->create_local_file('test content');
        $this->assertEquals($expected, $this->filesystem->is_disallowed_presigned_filearea($file));
    }

    /**
     * test_is_disallowed_presigned_filearea_refreshes_lookup_when_config_changes
     *
     * @return void
     */
    public function test_is_disallowed_presigned_filearea_refreshes_lookup_when_config_changes(): void {
        $file = $this->create_local_file('test content');

        set_config('disallowfileareas', 'core|unittest', 'tool_objectfs');
        $this->assertTrue($this->filesystem->is_disallowed_presigned_filearea($file));

        set_config('disallowfileareas', 'mod_scorm|content', 'tool_objectfs');
        $this->assertFalse($this->filesystem->is_disallowed_presigned_filearea($file));

        $fs = get_file_storage();
        $syscontext = \context_system::instance();
        $scormfile = $fs->create_file_from_string([
            'contextid' => $syscontext->id,
            'component' => 'mod_scorm',
            'filearea' => 'content',
            'itemid' => 0,
            'filepath' => '/',
            'filename' => md5('scorm content test') . '_scorm',
            'source' => 'Copyright stuff',
            'mimetype' => 'text',
        ], 'scorm content test');

        $this->assertTrue($this->filesystem->is_disallowed_presigned_filearea($scormfile));
    }

    /**
     * Data provider for should_presign_cache_headers().
     *
     * @return array
     */
    public static function should_presign_cache_headers_provider(): array {
        return [
            'public immutable' => [
                'headers' => ['Cache-Control: public, immutable, max-age=60'],
                'expected' => false,
            ],
            'public long max-age' => [
                'headers' => ['Cache-Control: public, max-age=5184000, no-transform'],
                'expected' => false,
            ],
            'public short max-age' => [
                'headers' => ['Cache-Control: public, max-age=3600'],
                'expected' => true,
            ],
            'public short max-age long s-maxage' => [
                'headers' => ['Cache-Control: public, max-age=3600, s-maxage=5184000'],
                'expected' => false,
            ],
            'private immutable' => [
                'headers' => ['Cache-Control: private, immutable, max-age=5184000'],
                'expected' => true,
            ],
            'quoted max-age' => [
                'headers' => ['Cache-Control: public, max-age="5184000"'],
                'expected' => false,
            ],
            'missing cache-control header' => [
                'headers' => ['Content-Type: text/plain'],
                'expected' => true,
            ],
        ];
    }

    /**
     * Tests detection and handling of cache control headers.
     *
     * @dataProvider should_presign_cache_headers_provider
     * @covers ::should_presign_cache_headers
     * @param array $headers response headers.
     * @param bool $expected expected result.
     * @return void
     */
    public function test_should_presign_cache_headers(array $headers, bool $expected): void {
        set_config('presignpublicurls', 0, 'tool_objectfs');
        $this->assertSame($expected, $this->filesystem->should_presign_cache_headers($headers));

        set_config('presignpublicurls', 1, 'tool_objectfs');
        $this->assertTrue($this->filesystem->should_presign_cache_headers($headers));
    }

    /**
     * Data provider for test_get_expiration_time_method_if_supported().
     *
     * @return array
     */
    public static function get_expiration_time_method_if_supported_provider(): array {
        $now = time();

        // Seconds after the minute from X.
        $secondsafternow = ($now % MINSECS);
        $secondsafternowsub100 = $secondsafternow;
        $secondsafternowadd30 = $secondsafternow;
        $secondsafternowadd100 = $secondsafternow;
        $secondsafternowaddweek = ($now + WEEKSECS) % MINSECS;

        return [
            // Default Pre-Signed URL expiration time and int-like 'Expires' header.
            [7200, $now, 0, $now + 7200 + MINSECS - $secondsafternow],
            [7200, $now, $now - 100, $now + (2 * MINSECS) - $secondsafternowsub100],
            [7200, $now, $now + 30, $now + (2 * MINSECS) - $secondsafternowadd30],
            [7200, $now, $now + 100, $now + (2 * MINSECS) - $secondsafternowadd100],
            [7200, $now, $now + WEEKSECS + HOURSECS, $now + WEEKSECS - MINSECS - $secondsafternowaddweek],

            // Default Pre-Signed URL expiration time and string-like 'Expires' header.
            [7200, $now, 'Thu, 01 Jan 1970 00:00:00 GMT', $now + 7200 + MINSECS - $secondsafternow],
            [7200, $now, userdate($now - 100, '%a, %d %b %Y %H:%M:%S'), $now + (2 * MINSECS) - $secondsafternowsub100],
            [7200, $now, userdate($now + 30, '%a, %d %b %Y %H:%M:%S'), $now + (2 * MINSECS) - $secondsafternowadd30],
            [7200, $now, userdate($now + 100, '%a, %d %b %Y %H:%M:%S'), $now + (2 * MINSECS) - $secondsafternowadd100],
            [7200, $now, userdate($now + WEEKSECS + HOURSECS, '%a, %d %b %Y %H:%M:%S'),
            $now + WEEKSECS - MINSECS - $secondsafternowaddweek],

            // Custom Pre-Signed URL expiration time and int-like 'Expires' header.
            [0, $now, 0, $now + (2 * MINSECS) - $secondsafternow],
            [600, $now, 0, $now + 600 + MINSECS - $secondsafternow],
            [600, $now, $now - 100, $now + (2 * MINSECS) - $secondsafternowsub100],
            [600, $now, $now + 30, $now + (2 * MINSECS) - $secondsafternowadd30],
            [600, $now, $now + 100, $now + (2 * MINSECS) - $secondsafternowadd100],
            [600, $now, $now + WEEKSECS + HOURSECS, $now + WEEKSECS - MINSECS - $secondsafternowaddweek],

            // Custom Pre-Signed URL expiration time and string-like 'Expires' header.
            [0, $now, 'Thu, 01 Jan 1970 00:00:00 GMT', $now + (2 * MINSECS) - $secondsafternow],
            [600, $now, 'Thu, 01 Jan 1970 00:00:00 GMT', $now + 600 + MINSECS - $secondsafternow],
            [600, $now, userdate($now - 100, '%a, %d %b %Y %H:%M:%S'), $now + (2 * MINSECS) - $secondsafternowsub100],
            [600, $now, userdate($now + 30, '%a, %d %b %Y %H:%M:%S'), $now + (2 * MINSECS) - $secondsafternowadd30],
            [600, $now, userdate($now + 100, '%a, %d %b %Y %H:%M:%S'), $now + (2 * MINSECS) - $secondsafternowadd100],
            [600, $now, userdate($now + WEEKSECS + HOURSECS, '%a, %d %b %Y %H:%M:%S'),
            $now + WEEKSECS - MINSECS - $secondsafternowaddweek],
        ];
    }

    /**
     * Test S3 and DO clients get_expiration_time() method.
     * Available when running integration tests.
     *
     * @dataProvider get_expiration_time_method_if_supported_provider
     *
     * @param int   $expirationsetting Pre-Signed URL expiration time
     * @param int   $now               Now timestamp
     * @param mixed $expiresheader     'Expires' header
     * @param int   $expectedresult    Expiration timestamp for URL
     */
    public function test_get_expiration_time_method_if_supported($expirationsetting, $now, $expiresheader, $expectedresult): void {
        $this->filesystem = new test_file_system();
        $externalclient = $this->filesystem->get_external_client();

        if (!$externalclient->support_presigned_urls()) {
            $this->markTestSkipped('Pre-signed URLs not supported for given storage.');
        }

        if ($expirationsetting !== 7200) {
            $this->set_externalclient_config('expirationtime', $expirationsetting);
        }

        $this->assertEquals($expectedresult, $externalclient->get_expiration_time($now, $expiresheader));
    }

    /**
     * Test copy_content_from_storedfile() method does direct copying.
     */
    public function test_copy_content_from_storedfile(): void {
        $file = $this->create_remote_file();
        // Confirm, that the file is not readable locally.
        $this->assertFalse($this->filesystem->is_file_readable_locally_by_storedfile($file));
        // Get the current remote path.
        $currentpath = $this->filesystem->get_remote_path_from_storedfile($file);
        // Copy the file to new external path.
        $result = $this->filesystem->copy_content_from_storedfile($file, $currentpath . '_new');
        // Confirm the file copied successfully and method returns true.
        $this->assertTrue($result);
        // Confirm, that the file wasn't downloaded locally and was copied directly to new path.
        $this->assertFalse($this->filesystem->is_file_readable_locally_by_storedfile($file));
    }

    /**
     * Test get_filesize_by_contenthash() returns file size by its contenthash.
     */
    public function test_get_filesize_by_contenthash(): void {
        // Test existing file.
        $file = $this->create_local_file();
        $actual = $this->filesystem->get_filesize_by_contenthash($file->get_contenthash());
        $this->assertEquals($file->get_filesize(), $actual);
        // Test missing file.
        $fakehash = 'this is a fake hash';
        $actual = $this->filesystem->get_filesize_by_contenthash($fakehash);
        $this->assertFalse($actual);
    }

    /**
     * Data provider for test_get_valid_http_ranges().
     *
     * @return array
     */
    public static function get_valid_http_ranges_provider(): array {
        return [
            ['', 0, false],
            ['bytes=0-', 100, (object)['rangefrom' => 0, 'rangeto' => 99, 'length' => 100]],
            ['bytes=0-49/100', 100, (object)['rangefrom' => 0, 'rangeto' => 49, 'length' => 50]],
            ['bytes=50-', 100, (object)['rangefrom' => 50, 'rangeto' => 99, 'length' => 50]],
            ['bytes=50-80/100', 100, (object)['rangefrom' => 50, 'rangeto' => 80, 'length' => 31]],
        ];
    }

    /**
     * Test get_valid_http_ranges() returns range object depending on $_SERVER['HTTP_RANGE'] and file size.
     *
     * @dataProvider get_valid_http_ranges_provider
     *
     * @param string $httprangeheader HTTP_RANGE header.
     * @param int    $filesize        File size.
     * @param mixed  $expectedresult  Expected result.
     */
    public function test_get_valid_http_ranges($httprangeheader, $filesize, $expectedresult): void {
        $_SERVER['HTTP_RANGE'] = $httprangeheader;
        $actual = $this->filesystem->get_valid_http_ranges($filesize);
        $this->assertEquals($expectedresult, $actual);
    }

    /**
     * Data provider for test_curl_range_request_to_presigned_url().
     *
     * @return array
     */
    public static function curl_range_request_to_presigned_url_provider(): array {
        return [
            ['15-bytes string', (object)['rangefrom' => 0, 'rangeto' => 14, 'length' => 15], '15-bytes string'],
            ['15-bytes string', (object)['rangefrom' => 0, 'rangeto' => 9, 'length' => 10], '15-bytes s'],
            ['15-bytes string', (object)['rangefrom' => 5, 'rangeto' => 14, 'length' => 10], 'tes string'],
        ];
    }

    /**
     * Test external client curl_range_request_to_presigned_url() returns expected result.
     *
     * @dataProvider curl_range_request_to_presigned_url_provider
     *
     * @param string $content        File content.
     * @param mixed  $ranges         Request ranges object.
     * @param string $expectedresult Expected result.
     */
    public function test_curl_range_request_to_presigned_url($content, $ranges, $expectedresult): void {
        if (!$this->filesystem->get_external_client()->support_presigned_urls()) {
            $this->markTestSkipped('Pre-signed URLs not supported for given storage.');
        }
        $file = $this->create_remote_file($content);
        $externalclient = $this->filesystem->get_external_client();
        // Test good response.
        $actual = $externalclient->curl_range_request_to_presigned_url($file->get_contenthash(), $ranges, []);
        $this->assertEquals($expectedresult, $actual['content']);
        $this->assertEquals('206 Partial Content', manager::get_header($actual['responseheaders'], 'HTTP/1.1'));
        // Test bad response.
        $actual = $externalclient->curl_range_request_to_presigned_url($file->get_contenthash() . '_fake', $ranges, []);
        $this->assertEquals('404 Not Found', manager::get_header($actual['responseheaders'], 'HTTP/1.1'));
    }

    /**
     * Test external client test_range_request() method.
     */
    public function test_test_range_request(): void {
        $externalclient = $this->filesystem->get_external_client();
        if ($externalclient->support_presigned_urls()) {
            $this->assertTrue($externalclient->test_range_request($this->filesystem)->result);
        } else {
            $this->assertFalse($externalclient->test_range_request($this->filesystem)->result);
        }
    }

    /**
     * Test that is_configured() returns true by default.
     */
    public function test_is_configured_default(): void {
        $this->assertTrue($this->filesystem->is_configured());
    }

    /**
     * Test that is_configured() returns false when the client SDK does not exist.
     */
    public function test_is_configured_fake_autoloader(): void {
        $this->assertTrue($this->filesystem->is_configured());
        $clientref = new \ReflectionClass($this->filesystem->externalclient);
        $autoloaderref = $clientref->getParentClass()->getProperty('autoloader');
        $autoloaderref->setAccessible(true);
        $autoloader = $autoloaderref->getValue($this->filesystem->externalclient);

        // If client does not have autoloader, skip test.
        if (empty($autoloader)) {
            $this->markTestSkipped("Client does not have autoloader");
            return;
        }

        $this->set_externalclient_config('autoloader', $autoloader . '_fake');
        $this->assertFalse($this->filesystem->is_configured());
    }

    /**
     * Test that is_configured() returns false when filesystem set in config.php
     * and filesystem set via admin settings do not match.
     */
    public function test_is_configured_settings_do_not_match(): void {
        global $CFG;
        $this->assertTrue($this->filesystem->is_configured());
        $CFG->alternative_file_system_class = 'fake_file_system';
        $this->assertFalse($this->filesystem->is_configured());
    }

    /**
     * Test that is_configured() returns false when alternative_file_system_class is not set in config.php.
     */
    public function test_is_configured_alternative_file_system_class_is_not_set(): void {
        global $CFG;
        $this->assertTrue($this->filesystem->is_configured());
        unset($CFG->alternative_file_system_class);
        $this->assertFalse($this->filesystem->is_configured());
    }

    /**
     * Test that add_file_from_path() is fine if manager::update_object_by_hash() throws an exception
     *
     * @covers ::add_file_from_path
     */
    public function test_add_file_from_path_update_object_fail(): void {
        global $DB;

        $error = "ERROR!";

        $logger = $this->filesystem->get_logger();
        $mocklogger = $this->createMock(get_class($logger));
        $mocklogger->expects($this->once())->method('error_log')->with($error);
        $this->filesystem->set_logger($mocklogger);

        $db = $DB;
        $DB = $this->createStub(get_class($DB));
        $DB->method('get_record')->willReturnCallback(function ($table, $params) use ($db, $error) {
            throw new \Exception($error);
        });

        $result = $this->filesystem->add_file_from_path(__FILE__);

        $DB = $db;

        $this->assertGreaterThan(0, strlen($result[0]));
        $this->assertGreaterThan(0, $result[1]);
        $this->assertTrue($result[2]);
    }

    /**
     * Test that add_file_from_string() is fine if manager::update_object_by_hash() throws an exception
     *
     * @covers ::add_file_from_string
     */
    public function test_add_file_from_string_update_object_fail(): void {
        global $DB;

        $content = "Hi!";
        $contenthash = \file_storage::hash_from_string($content);
        $error = "ERROR!";

        $logger = $this->filesystem->get_logger();
        $mocklogger = $this->createMock(get_class($logger));
        $mocklogger->expects($this->once())->method('error_log')->with($error);
        $this->filesystem->set_logger($mocklogger);

        $db = $DB;
        $DB = $this->createStub(get_class($DB));
        $DB->method('get_record')->willReturnCallback(function ($table, $params) use ($db, $error) {
            throw new \Exception($error);
        });

        $result = $this->filesystem->add_file_from_string($content);

        $DB = $db;

        $this->assertEquals($contenthash, $result[0]);
        $this->assertEquals(\core_text::strlen($content), $result[1]);
        $this->assertTrue($result[2]);
    }

    /**
     * Test syncing tags throws exception when client does not support tagging.
     */
    public function test_push_object_tags_not_supported(): void {
        global $CFG;
        $CFG->phpunit_objectfs_supports_object_tagging = false;

        // Ensure we are using the test file system, and not the integration one (if in use).
        if (!$this->filesystem->externalclient instanceof test_client) {
            $this->markTestSkipped("Cannot test unsupported tagging while integration testing");
            return;
        }

        $this->expectException(coding_exception::class);
        $this->expectExceptionMessage('Cannot sync tags, external client does not support tagging');
        $this->filesystem->push_object_tags('1234');
    }

    /**
     * Tests syncing object tags where the file is not replicated.
     */
    public function test_push_object_tags_object_not_replicated(): void {
        global $CFG, $DB;
        $CFG->phpunit_objectfs_supports_object_tagging = true;

        // Create object - not replicated to 'external' store yet.
        $object = $this->create_local_object('test syncing local');

        // Sync, this should do nothing but change sync status - cannot sync object tags
        // where the object is not replicated.
        $this->filesystem->push_object_tags($object->contenthash);
        $object = $DB->get_record('tool_objectfs_objects', ['contenthash' => $object->contenthash]);
        $this->assertEquals($object->tagsyncstatus, tag_manager::SYNC_STATUS_COMPLETE);
    }

    /**
     * Provides values to push_object_tags_replicated
     * @return array
     */
    public static function push_object_tags_replicated_provider(): array {
        return [
            // Can override, doesn't matter if envs are different.
            'can override - different env' => [
                'objectenv' => 'prod',
                'pushenv' => 'staging',
                'canoverride' => true,
                'expectedoverride' => true,
            ],
            'can override - same env' => [
                'objectenv' => 'prod',
                'pushenv' => 'prod',
                'canoverride' => true,
                'expectedoverride' => true,
            ],
            'can override - empty env' => [
                'objectenv' => '',
                'pushenv' => 'prod',
                'canoverride' => true,
                'expectedoverride' => true,
            ],
            // Cannot override, env must match or be empty.
            'cannot override - same env' => [
                'objectenv' => 'prod',
                'pushenv' => 'prod',
                'canoverride' => false,
                'expectedoverride' => true,
            ],
            'cannot override - different env' => [
                'objectenv' => 'prod',
                'pushenv' => 'staging',
                'canoverride' => false,
                'expectedoverride' => false,
            ],
            'cannot override - env is empty' => [
                'objectenv' => '',
                'pushenv' => 'staging',
                'canoverride' => false,
                'expectedoverride' => true,
            ],
        ];
    }

    /**
     * Tests push_object_tags when the object is replicated.
     * Tests rules around overriding are correctly applied.
     *
     * @param string $objectenv the env to set when 'uploading' the object
     * @param string $pushenv the env to set when trying to push new tags
     * @param bool $canoverride if filesystem should be able to overwrite existing objects
     * @param bool $expectedoverride if it was expected that the tags were overwritten.
     * @dataProvider push_object_tags_replicated_provider
     */
    public function test_push_object_tags_replicated(
        string $objectenv,
        string $pushenv,
        bool $canoverride,
        bool $expectedoverride
    ): void {
        global $CFG, $DB;
        $CFG->phpunit_objectfs_supports_object_tagging = true;
        set_config('taggingenvironment', $objectenv, 'tool_objectfs');

        set_config('overwriteobjecttags', $canoverride, 'tool_objectfs');
        $this->assertEquals($canoverride, tag_manager::can_overwrite_object_tags());

        $object = $this->create_duplicated_object('test syncing replicated');
        $testtags = tag_manager::gather_object_tags_for_upload($object->contenthash);

        // Fake set the tags in the external store.
        $this->filesystem->get_external_client()->set_object_tags($object->contenthash, $testtags);

        // Ensure tags are set 'externally'.
        $tags = $this->filesystem->get_external_client()->get_object_tags($object->contenthash);
        $this->assertCount(count($testtags), $tags);

        // But tags will not be stored locally (yet).
        $localtags = $DB->get_records('tool_objectfs_object_tags', ['objectid' => $object->id]);
        $this->assertCount(0, $localtags);

        set_config('taggingenvironment', $pushenv, 'tool_objectfs');

        // Sync the file.
        $this->filesystem->push_object_tags($object->contenthash);

        // Tags should now be replicated locally.
        $localtags = $DB->get_records('tool_objectfs_object_tags', ['objectid' => $object->id]);
        $externaltags = $this->filesystem->get_external_client()->get_object_tags($object->contenthash);
        $time = $DB->get_field('tool_objectfs_objects', 'tagslastpushed', ['id' => $object->id]);

        if ($expectedoverride) {
            // If can override, we expect it to be overwritten by the tags defined in the sources.
            $expectednum = count(tag_manager::get_defined_tag_sources());
            $this->assertCount($expectednum, $localtags);

            // Also expect the external store to be updated.
            $this->assertCount($expectednum, $externaltags);

            // Tag push time should be set, since it actually pushed the tags.
            $this->assertNotEquals(0, $time);
        } else {
            // If cannot overwrite, no tags should be synced.
            $this->assertCount(0, $localtags);

            // External store should not be changed.
            $this->assertCount(count($testtags), $externaltags);

            // The tag last push time should remain unchanged, since it didn't actually push any tags.
            $this->assertEquals(0, $time);
        }

        // Ensure status changed to not needing sync.
        $object = $DB->get_record('tool_objectfs_objects', ['contenthash' => $object->contenthash]);
        $this->assertEquals($object->tagsyncstatus, tag_manager::SYNC_STATUS_COMPLETE);
    }

    /**
     * Tests the is_file_stored_externally_by_hash function.
     */
    public function test_is_file_stored_externally_by_hash(): void {
        $this->resetAfterTest();

        $reflection = new \ReflectionMethod(object_file_system::class, 'is_file_stored_externally_by_hash');
        $reflection->setAccessible(true);

        // Create a remote file so that the contenthash will be marked as external.
        $file = $this->create_remote_file();
        $contenthash = $file->get_contenthash();
        $result = $reflection->invokeArgs($this->filesystem, [$contenthash]);
        $this->assertTrue($result);

        // Create a local file so that the contenthash will be marked as local.
        $file = $this->create_local_file('test_content_2');
        $contenthash = $file->get_contenthash();
        $result = $reflection->invokeArgs($this->filesystem, [$contenthash]);
        $this->assertFalse($result);
    }

    /**
     * Data provider for test_normalise_presigned_urls
     *
     * @return array
     */
    public static function normalise_presigned_urls_provider(): array {
        return [
            'default' => [[]],
            's3 style presignedurl' => [[
                'presignedurl' => 'https://bucket.s3.ap-southeast-2.amazonaws.com/bucketkeyprefix/?param1=val1&param2=val2',
            ]],
            'presignedurl uses http' => [[
                'presignedurl' => 'https://presigned.url/x?param1=val1&param2=val2',
            ]],
            'presignedurl already has fragment' => [[
                'presignedurl' => 'https://presigned.url/x?param1=val1#already-fragment',
            ]],
            'invalid presignedurl missing protocol' => [[
                'presignedurl' => 'presigned.url/x?param1=val1',
                'replace' => false,
            ]],
            'invalid presignedurl containing space' => [[
                'presignedurl' => 'https://presigned.url/x?param1=val 1',
                'replace' => false,
            ]],
            'url with embdedded image' => [[
                'text' => '<img src="%s">',
            ]],
            'url in markdown style text' => [[
                'text' => '[link](%s)',
            ]],
            'multiple embedded urls' => [[
                'text' => 'One: https://example.org/unrelated.pdf Two: %s Three: https://example.org/other.pdf',
            ]],
            'multiple embedded urls without space' => [[
                'text' => '<a href="https://example.org/">%s</a>',
            ]],
            'pluginfile with space' => [[
                'pluginfiles' => ['/pluginfile.php/3854/tool_objectfs/content/1/test file.pdf'],
            ]],
            'pluginfile with trailing )' => [[
                'pluginfiles' => ['/pluginfile.php/3854/tool_objectfs/content/1/test-file(1)'],
            ]],
            'pluginfile with trailing /' => [[
                'pluginfiles' => ['/pluginfile.php/3854/tool_objectfs/content/1/test-file/'],
            ]],
            'pluginfile with encoded chars' => [[
                'pluginfiles' => ['/pluginfile.php/1/tool_objectfs/settings/0/%F0%9F%98%80.txt'],
            ]],
            'multiple pluginfiles' => [[
                'text' => 'One: %s Two: %s',
                'pluginfiles' => [
                    '/pluginfile.php/3854/tool_objectfs/content/1/test.pdf',
                    '/pluginfile.php/7316/tool_objectfs/content/2/red.pdf',
                ],
            ]],
            'multiple pluginfiles with no space' => [[
                'text' => '<a href="%s">%s</a>',
                'pluginfiles' => [
                    '/pluginfile.php/3854/tool_objectfs/content/1/test.pdf',
                    '/pluginfile.php/3854/tool_objectfs/content/1/test.pdf',
                ],
            ]],
        ];
    }

    /**
     * Test rewriting pre-signed URLs to pluginfiles.
     *
     * @dataProvider normalise_presigned_urls_provider
     * @covers ::normalise_presigned_urls
     *
     * @param array $config
     */
    public function test_normalise_presigned_urls(array $config): void {
        global $ME;

        $presignedurl = $config['presignedurl'] ?? 'https://presigned.url/x?param1=val1&param2=val2';
        $text = $config['text'] ?? 'File %s link';
        $pluginfiles = $config['pluginfiles'] ?? ['/pluginfile.php/3854/tool_objectfs/content/1/test-file.pdf'];
        $replace = $config['replace'] ?? true;

        // The normalisation logic can be tested with a limited test client.
        $filesystem = $this->getMockBuilder(test_file_system::class)
            ->onlyMethods(['presigned_url_configured'])
            ->getMock();
        $filesystem->method('presigned_url_configured')->willReturn(true);

        $anchorprop = (new \ReflectionClass(\moodle_url::class))->getProperty('anchor');
        $prefix = object_file_system::PLUGINFILE_ORIGIN_SEGMENT_PREFIX;

        $embeddedurls = [];
        $expectedurls = [];
        foreach ($pluginfiles as $pluginfile) {
            $ME = $pluginfile;
            $fullurl = (new signed_url(new \moodle_url($presignedurl), DAYSECS))->url;

            // Verify that origin is added as an anchor when creating signed urls.
            $anchor = $anchorprop->getValue($fullurl);
            $this->assertEquals($prefix . $pluginfile, $anchor);

            // Moodle url automatically encodes the fragment as RFC 3986, which we should keep for the link.
            $fragment = (string)parse_url($fullurl->out(), PHP_URL_FRAGMENT);
            $fullpluginfile = new \moodle_url(substr($fragment, strlen($prefix)));

            // Manually build the embedded text from the provider so we can test poorly copied HTML text.
            $embeddedurl = $presignedurl . '#' . $fragment;
            $embeddedurls[] = $embeddedurl;
            $expectedurls[] = $replace ? $fullpluginfile->out() : $embeddedurl;
        }

        // Verify that embedded pre-signed urls are converted back to the original pluginfiles.
        $this->assertEquals(
            sprintf($text, ...$expectedurls),
            $filesystem->normalise_presigned_urls(sprintf($text, ...$embeddedurls))
        );
    }

    /**
     * Test that get_external_path_from_hash returns the primary path when the file is readable externally.
     */
    public function test_get_external_path_from_hash_returns_primary_path_when_readable(): void {
        $file = $this->create_remote_file();
        $contenthash = $file->get_contenthash();

        $reflection = new \ReflectionMethod(object_file_system::class, 'get_external_path_from_hash');
        $reflection->setAccessible(true);

        $expectedpath = $this->filesystem->get_external_client()->get_fullpath_from_hash($contenthash);
        $actualpath = $reflection->invokeArgs($this->filesystem, [$contenthash]);

        $this->assertEquals($expectedpath, $actualpath);
    }

    /**
     * Test that get_external_path_from_hash with checkreadable=false returns the raw path without hook dispatch.
     */
    public function test_get_external_path_from_hash_skips_hook_when_checkreadable_false(): void {
        $fakehash = sha1('nonexistent file content for testing');

        $reflection = new \ReflectionMethod(object_file_system::class, 'get_external_path_from_hash');
        $reflection->setAccessible(true);

        $hookcalled = false;
        $hookmanager = \core\di::get(\core\hook\manager::class);
        $hookmanager->phpunit_redirect_hook(
            \tool_objectfs\hook\resolve_external_path::class,
            function (\tool_objectfs\hook\resolve_external_path $hook) use (&$hookcalled) {
                $hookcalled = true;
                $hook->set_resolved_path('/tmp/should_not_be_used');
            }
        );

        $expectedpath = $this->filesystem->get_external_client()->get_fullpath_from_hash($fakehash);
        $actualpath = $reflection->invokeArgs($this->filesystem, [$fakehash, false]);

        $this->assertEquals($expectedpath, $actualpath);
        $this->assertFalse($hookcalled, 'Hook should not be dispatched when checkreadable is false');

        $hookmanager->phpunit_stop_redirections();
    }

    /**
     * Test that get_external_path_from_hash does not dispatch the hook when the fallback setting is disabled.
     */
    public function test_get_external_path_from_hash_skips_hook_when_fallback_disabled(): void {
        set_config('enableexternalreadfallback', '0', 'tool_objectfs');
        $fakehash = sha1('nonexistent file for disabled fallback test');

        $reflection = new \ReflectionMethod(object_file_system::class, 'get_external_path_from_hash');
        $reflection->setAccessible(true);

        $hookcalled = false;
        $hookmanager = \core\di::get(\core\hook\manager::class);
        $hookmanager->phpunit_redirect_hook(
            \tool_objectfs\hook\resolve_external_path::class,
            function (\tool_objectfs\hook\resolve_external_path $hook) use (&$hookcalled) {
                $hookcalled = true;
                $hook->set_resolved_path('/tmp/should_not_be_used');
            }
        );

        $expectedpath = $this->filesystem->get_external_client()->get_fullpath_from_hash($fakehash);
        $actualpath = $reflection->invokeArgs($this->filesystem, [$fakehash, true]);

        $this->assertEquals($expectedpath, $actualpath);
        $this->assertFalse($hookcalled, 'Hook should not be dispatched when the fallback setting is disabled');

        $hookmanager->phpunit_stop_redirections();
    }

    /**
     * Test that get_external_path_from_hash dispatches the hook and uses the resolved path
     * when the primary path is not readable.
     */
    public function test_get_external_path_from_hash_uses_hook_fallback_when_unreadable(): void {
        set_config('enableexternalreadfallback', '1', 'tool_objectfs');

        // A hash that does not exist in the external store, so the primary path is unreadable.
        $fakehash = sha1('nonexistent file for hook fallback test');

        $reflection = new \ReflectionMethod(object_file_system::class, 'get_external_path_from_hash');
        $reflection->setAccessible(true);

        $fallbackpath = make_request_directory() . '/fallback_file.txt';
        file_put_contents($fallbackpath, 'fallback content');

        $hookmanager = \core\di::get(\core\hook\manager::class);
        $hookmanager->phpunit_redirect_hook(
            \tool_objectfs\hook\resolve_external_path::class,
            function (\tool_objectfs\hook\resolve_external_path $hook) use ($fallbackpath) {
                $hook->set_resolved_path($fallbackpath);
            }
        );

        $actualpath = $reflection->invokeArgs($this->filesystem, [$fakehash, true]);

        $this->assertEquals($fallbackpath, $actualpath);

        $hookmanager->phpunit_stop_redirections();
    }

    /**
     * Test that get_external_path_from_hash ignores empty resolved paths from the hook
     * and falls back to the primary path.
     */
    public function test_get_external_path_from_hash_ignores_empty_hook_resolution(): void {
        set_config('enableexternalreadfallback', '1', 'tool_objectfs');

        $fakehash = sha1('nonexistent file for empty hook test');

        $reflection = new \ReflectionMethod(object_file_system::class, 'get_external_path_from_hash');
        $reflection->setAccessible(true);

        $hookmanager = \core\di::get(\core\hook\manager::class);
        $hookmanager->phpunit_redirect_hook(
            \tool_objectfs\hook\resolve_external_path::class,
            function (\tool_objectfs\hook\resolve_external_path $hook) {
                $hook->set_resolved_path('');
            }
        );

        $expectedpath = $this->filesystem->get_external_client()->get_fullpath_from_hash($fakehash);
        $actualpath = $reflection->invokeArgs($this->filesystem, [$fakehash, true]);

        $this->assertEquals($expectedpath, $actualpath);

        $hookmanager->phpunit_stop_redirections();
    }

    /**
     * Test that get_external_path_from_hash does not dispatch the hook when the primary path IS readable.
     */
    public function test_get_external_path_from_hash_no_hook_when_primary_readable(): void {
        set_config('enableexternalreadfallback', '1', 'tool_objectfs');

        $file = $this->create_remote_file();
        $contenthash = $file->get_contenthash();

        $reflection = new \ReflectionMethod(object_file_system::class, 'get_external_path_from_hash');
        $reflection->setAccessible(true);

        $hookcalled = false;
        $hookmanager = \core\di::get(\core\hook\manager::class);
        $hookmanager->phpunit_redirect_hook(
            \tool_objectfs\hook\resolve_external_path::class,
            function (\tool_objectfs\hook\resolve_external_path $hook) use (&$hookcalled) {
                $hookcalled = true;
                $hook->set_resolved_path('/tmp/should_not_be_used');
            }
        );

        $expectedpath = $this->filesystem->get_external_client()->get_fullpath_from_hash($contenthash);
        $actualpath = $reflection->invokeArgs($this->filesystem, [$contenthash, true]);

        $this->assertEquals($expectedpath, $actualpath);
        $this->assertFalse($hookcalled, 'Hook should not be dispatched when primary path is readable');

        $hookmanager->phpunit_stop_redirections();
    }

    /**
     * Test that a successful push to external dispatches the after_push_to_external hook.
     */
    public function test_copy_object_from_local_to_external_dispatches_push_hook(): void {
        $file = $this->create_local_file();
        $contenthash = $file->get_contenthash();

        $received = null;
        $hookmanager = \core\di::get(\core\hook\manager::class);
        $hookmanager->phpunit_redirect_hook(
            \tool_objectfs\hook\after_push_to_external::class,
            function (\tool_objectfs\hook\after_push_to_external $hook) use (&$received) {
                $received = $hook;
            }
        );

        $this->filesystem->copy_object_from_local_to_external_by_hash($contenthash, 123);

        $this->assertNotNull($received);
        $this->assertEquals($contenthash, $received->get_contenthash());
        $this->assertEquals(123, $received->get_filesize());
        $this->assertEquals($this->get_local_path_from_storedfile($file), $received->get_localpath());

        $hookmanager->phpunit_stop_redirections();
    }

    /**
     * Test that a successful pull from external dispatches the after_pull_from_external hook.
     */
    public function test_copy_object_from_external_to_local_dispatches_pull_hook(): void {
        $file = $this->create_remote_file();
        $contenthash = $file->get_contenthash();

        $received = null;
        $hookmanager = \core\di::get(\core\hook\manager::class);
        $hookmanager->phpunit_redirect_hook(
            \tool_objectfs\hook\after_pull_from_external::class,
            function (\tool_objectfs\hook\after_pull_from_external $hook) use (&$received) {
                $received = $hook;
            }
        );

        $this->filesystem->copy_object_from_external_to_local_by_hash($contenthash, 456);

        $this->assertNotNull($received);
        $this->assertEquals($contenthash, $received->get_contenthash());
        $this->assertEquals(456, $received->get_filesize());

        $hookmanager->phpunit_stop_redirections();
    }
}
