# AGENTS.md

Working rules and accumulated knowledge for **voice-generator** (`pierreminiggio/voice-generator`), generates a spoken mp3/wav from a text, in a cloned voice, by running the `voice-generator` Github Action and fetching the result.

It belongs to the family of PHP packages around Github releases and Github Action runs, used by `pierreminiggio/voice-generator`. The packages share the rules below word for word; if you improve a rule here, say so in the delivery so the siblings get the same change.

## Delivery workflow (mandatory, every time changes are made)

1. **Return a zip of the changes**: every file **created or edited**, under its proper relative path from the package root, no extra top-level folder, so it can be dragged and dropped onto the package. Even if only one file changed. Do not include unchanged files. (The very first delivery of a package is, of course, the whole package.)
2. **List deletions as `rm` commands in chat** (paths relative to the package root), or say explicitly that there is nothing to delete.
3. **Say what the people who use the package must do**, in the same reply:
   - the **version** to tag (semantic versioning: a breaking change of the public API is a new major version, a new feature a minor, a fix a patch) and the matching entry added to `CHANGELOG.md`;
   - any change of `composer.json` that matters to them (new dependency, new minimum version of a sibling package).
4. **Rehearse the delivery**: unzip all the zips delivered so far into a clean folder (next to the sibling packages it depends on, see "Working next to the sibling packages"), apply the `rm` commands, run `php tests/run.php` and `php bin/check-php80.php` there. A zip that only works on top of the author's working copy is a broken delivery.
5. **Composer**: allowed, but only `composer.json` is delivered (never `vendor/`, never a lock file: a library does not commit one, `.gitignore` says so).

## Development method

- **TDD**: red (a failing test that describes the behaviour or reproduces the bug, run and seen failing for the right reason), green (minimum code), refactor. No behaviour change without a test. Tests ship in the same zip as the code they cover. Run the whole suite before delivering.
- **PHP 8.0 is the floor, on every file we write** (code, tests, scripts). `composer.json` says `"php": ">=8.0"` and `config.platform.php` is `8.0.6`. Avoid anything newer than 8.0: `readonly`, enums, `new` in initialisers (parameter defaults, static variables, constants), first-class callable syntax `f(...)`, pure intersection types, `never`, `final` class constants, fibers, standalone `null`/`false`/`true` types, and functions such as `array_is_list`, `enum_exists`, `json_validate`. Constructor promotion, union types, `match`, named arguments, the nullsafe operator, `str_contains`, `mixed` and `static` are fine. Two safety nets: `php bin/check-php80.php` (must pass) and the CI matrix in `.github/workflows/tests.yml` (PHP 8.0 and the latest).
- **Tests run two ways and must pass both**: `php tests/run.php` (no Composer needed: `tests/Support/phpunit-shim.php` provides the small part of PHPUnit's API that the tests use) and `vendor/bin/phpunit` (real PHPUnit ^9.6). Tests only use assertions the shim has; read the shim before adding a new kind, and if you add one, say so in the delivery. The shim has no mocking: use hand-written fakes (`tests/Support/`) or, for the HTTP layer, `PierreMiniggio\HttpTransport\Testing\FakeHttpTransport`.
- **No network, no clock, no randomness, no real sleep in tests.** HTTP goes through `PierreMiniggio\HttpTransport\HttpTransport`; time and sleeping go through an injected callable; files go through a temporary folder that the test removes.
- **Secrets never appear in chat, in tests, in docs or in committed files.** Tokens are method arguments: the package never reads the environment or `config.php` by itself. Tests and examples use obviously fake tokens. **An exception message, a log line or a `var_dump` never carries a token or a URL that contains one**; there is a test for it each time a new message is added.
- **Keep logic pure and injectable**: gateways around the logic. A class that talks to the outside world has an interface or a replaceable collaborator, and a test double.
- **The public API is what the README documents.** Everything else is `@internal` and may change in any release. Changing a documented signature or exception is a breaking change: new major version, and `CHANGELOG.md` says how to migrate.
- **Documentation ships with the behaviour**: a new option, exception or setup step is in the README in the same delivery.

## Working next to the sibling packages

The packages depend on each other through Composer. Without Composer, `tests/bootstrap.php` finds the sibling packages in the folders **next to this one** (`../php-http-transport`, `../php-github-api-client`, ...). To rehearse a delivery, unzip every package side by side:

    work/
      php-http-transport/
      php-github-api-client/
      php-voice-generator/

A package must never reach into a sibling's internals: only its documented API.

## What this package is, and is not

- `VoiceGenerator::generate()`: starts the `generate.yml` workflow of the public `voice-generator` repository (Python wrapper, see that repository), waits for the run, finds the release it created in the PRIVATE repository, downloads the audio, deletes the release and its tag.
- `VoiceRequest` mirrors the workflow inputs one for one (same names in camelCase, same ranges: if an input is added to or changed in the workflow, change `VoiceRequest` and its tests in the same increment). Only set inputs are sent, the workflow owns the defaults (voice `pierre`, `exaggeration` 0.7, `cfg_weight` 0.3, ...).
- The run is identified by a unique `output_name` generated here: the release tag is `voice-<output_name>-<run id>`, the audio is `<output_name>.<format>`.
- Two repositories, possibly two tokens: the workflow repository (Actions: read and write) and the private release repository (Contents: read and write). Tokens are constructor arguments of `GithubTarget`, never read from the environment.
- Inline `text` is PUBLIC on Github (workflow inputs are visible on a public repository): the README says so, and `textFile` (a path in the private repository) is the way for anything private.
- Everything that talks to Github is a collaborator injected in the constructor (`GithubActionRunner`, `GithubReleaseDetailer`, `GithubReleaseAssetDownloader`, `GithubReleaseDeleter`); tests replace them with fakes (`tests/Support`).
