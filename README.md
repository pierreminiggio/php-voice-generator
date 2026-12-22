# voice-generator (PHP)

Generates speech in a cloned voice from PHP. One call: it starts the `generate.yml` workflow of the public `voice-generator` Github repository, waits for the run, downloads the audio from the release the run created in your **private** repository, and deletes that release (and its tag).

```
generate() ──► start the workflow (public repo) ──► wait ──► find the release (private repo) ──► download the mp3 ──► delete the release
```

- PHP 8.0 or later, `ext-curl`.
- Built on `github-action-run-starter`, `github-release-detailer`, `github-release-asset-downloader` and `github-release-deleter`.

## Install

```bash
composer require pierreminiggio/voice-generator
```

## Setup (once)

1. The workflow repository (`voice-generator`, public) and the private repository (`voice-cloner`, with the voices) are set up as described in the README of the `voice-generator` workflow repository.
2. Create a **fine-grained personal access token** for your account, with access to those **two repositories only**:
   - on the public workflow repository: *Actions: Read and write*;
   - on the private repository: *Contents: Read and write* (reads the release, downloads the audio, deletes the release and its tag).

   *Metadata: Read-only* is added by Github. Two tokens work too (one per repository). Keep the token(s) out of the code: environment variable, secret manager.

## Use

```php
use PierreMiniggio\VoiceGenerator\GithubTarget;
use PierreMiniggio\VoiceGenerator\VoiceGeneratorConfig;
use PierreMiniggio\VoiceGenerator\VoiceGeneratorFactory;
use PierreMiniggio\VoiceGenerator\VoiceRequest;

$token = getenv('GITHUB_TOKEN');

$generator = (new VoiceGeneratorFactory())->make(new VoiceGeneratorConfig(
    workflow: new GithubTarget($token, 'your-login', 'voice-generator'),
    releases: new GithubTarget($token, 'your-login', 'voice-cloner')
));

$voice = $generator->generate(
    VoiceRequest::fromTextFile('texts/tuto.md', language: 'fr'),   // a file of the PRIVATE repository
    '/path/to/output/'                                             // a folder, or a file path
);

$voice->path;             // /path/to/output/job-3fa9c2d41b7e.mp3
$voice->releaseDeleted;   // true
```

A generation takes minutes (10 to 20 on the very first run: torch and the models are downloaded). The call blocks until it is done.

### The request

`VoiceRequest` has one property per workflow input. What you leave `null` takes the workflow's default (voice `pierre`, `exaggeration` 0.7, `cfgWeight` 0.3, ...).

| Property | Workflow input | Meaning |
| --- | --- | --- |
| `textFile` | `text_file` | path of a `.txt` / `.md` file **in the private repository** |
| `text` | `text` | the text itself (**public**, see below). Give `textFile` or `text`, not both |
| `voice` | `voice` | folder `voices/<name>` of the private repository |
| `language` | `language` | one of 23 languages (`fr`, `en`, ...), see `VoiceRequest::LANGUAGES` |
| `exaggeration` | `exaggeration` | 0.25 to 2 |
| `cfgWeight` | `cfg_weight` | 0 to 1 |
| `temperature` | `temperature` | 0.05 to 5 |
| `seed` | `seed` | integer, reproduces a take |
| `pauseSentence` / `pauseParagraph` | `pause_sentence` / `pause_paragraph` | seconds, 0 to 5 |
| `loudness` | `loudness` | LUFS, -30 to -5 |
| `chunkMaxChars` | `chunk_max_chars` | 50 to 400 |
| `format` | `format` | `mp3` (default) or `wav` |
| `privateRef` | `private_ref` | branch, tag or commit of the private repository |

`$request->validate()` (called by `generate()` before anything starts) applies the same rules as the workflow and throws `InvalidVoiceRequestException`, with every problem in `$e->problems`: a bad request costs no run.

### Config

`VoiceGeneratorConfig` also takes `workflowFile` (`generate.yml`), `ref` (`main`), `refreshTimeSeconds` (30), `retries` (0: a retry is a whole new generation) and `outputNamePrefix` (`job`).

### Errors

- `InvalidVoiceRequestException`: before anything is started.
- `VoiceGenerationException`: the run failed, the release or the audio was not found, or the download failed (the message then names the release, which is **kept** so that you can fetch it by hand). Messages never hold a token.
- If only the final deletion fails, the audio is yours anyway: `GeneratedVoice::$releaseDeleted` is `false` and `$deleteError` says why.

## What is public

The inputs of a run of a public repository are visible to everyone, **including the inline `text`**. For anything private, put the text in a file of the private repository and use `textFile`. The audio itself only ever travels through the private repository's release.

Two generations started at the very same second on the same workflow can be confused with each other by `github-action-run-starter` (it recognises its run by counting runs); it then fails loudly instead of returning the wrong audio.

Synthetic audio of a real voice should be labelled as such when published.
