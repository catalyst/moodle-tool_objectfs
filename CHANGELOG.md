# Changelog

## [2026102102] - 2026-12-14

### Changed

- Declare the plugin as part of the Catalyst core plugins package.

## [2026102101] - 2026-11-18

### Changed

- Show supported branches at the top of the readme.

## [2026102100] - 2026-10-21

### Added

- Add an upgrade step and scheduled task to migrate existing files to the new bits storage.

### Fixed

- Speed up the file location report on large sites.

## [2026092200] - 2026-09-23

### Added

- Add an upgrade step and scheduled task for the bits migration.

## [2026041013] - 2026-09-08

### Added

- Add support for Moodle 5.3.

## [2026041012] - 2026-07-22

### Fixed

- Clean up pre-signed URLs pasted into editors.

## [2026041011] - 2026-07-23

### Fixed

- Stop pre-signed URLs being created for files whose cache headers disallow it.

## [2026041010] - 2026-08-25

### Fixed

- Restore the S3 credential provider chain check.

## [2026041009] - 2026-08-05

### Changed

- Check proxy range request support using Moodle's checks page.

## [2026041008] - 2026-07-24

### Fixed

- Correct typos in the readme.

## [2026041007] - 2026-07-21

### Changed

- Improve the readme.

## [2026041006] - 2026-07-16

### Fixed

- Reduce failures caused by brief S3 connection problems.

## [2026041005] - 2026-07-01

### Added

- Allow admins to exclude components and file areas from pre-signed URL redirects.

## [2026041004] - 2026-06-30

### Fixed

- Stop a fatal error when a file is missing from a Swift object store.

## [2026041003] - 2026-06-17

### Fixed

- Improve how the reconcile task detects where a file is stored.

## [2026041002] - 2026-06-17

### Fixed

- Stop the reconcile task flooding the logs.

## [2026041001] - 2026-06-11

### Fixed

- Avoid unneeded requests to the external file system when serving files.

## [2026041000] - 2026-04-02

### Added

- Check that the Swift client is installed when using the Swift file system.
