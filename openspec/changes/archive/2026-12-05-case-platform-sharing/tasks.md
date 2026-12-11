# Tasks: case-platform-sharing

- [x] 1.1 Declare `configuration.platformSharing: true` on the `case` schema in `register.d/99-case-platform-sharing.json`, case at 1.80.0; record its digest.
- [x] 1.2 `tests/Unit/Settings/CasePlatformSharingDeclarationTest.php`: the merged case carries the key as `true`, keeps its other configuration, and only `case` opts in.
