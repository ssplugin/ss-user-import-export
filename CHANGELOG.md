# SS User Import Export Changelog

## 2.0.1 - 2026-12-01 [CRITICAL]
### Security
- Import and export actions are now restricted to control panel requests by admins. Previously they were reachable anonymously.
### Added
- Craft CMS 4 support. Craft 4 sites on 1.x must run `composer require ssplugin/ss-user-import-export:^2.0.1`.
### Fixed
- Users without a group mapping weren't imported. (#11)
- CSV rows over 1000 characters were truncated, and a UTF-8 BOM broke the first column's mapping.
### Changed
- Importing requires Craft Pro on Craft 5 (the Team edition is no longer accepted)

## 2.0.0 - 2024-07-08
### Added
- Craft cms 5 compatibility with most significant changes added.

## 1.0.4 - 2022-06-04
### Added
- Craft cms 4 compatibility.

## 1.0.3 - 2021-08-23
### Fixed
- Default user status does not trigger sendActivationEmail

### Added
- Import can be possibe if allowAdminChanges false

## 1.0.2 - 2021-03-08
### Fixed
- Composer 2 compatibility

### Added
- Default user group and user status added while importing.

## 1.0.1 - 2020-08-26
### Fixed
- User field mapping (language)

## 1.0.0 - 2020-05-12
### Added
- Initial release
