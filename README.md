# Victor Galindo Ads Studio

Private advertising studio built with Laravel 13, Blade, Vite and a Python LangGraph engine. It prepares a master prompt for Claude plus a voiceover and an editable project asset library; it does not render the finished advertisement.

## Included in this repository

- Application source, migrations, dependency lockfiles and tests.
- The 15 owner-configured workflows and their animation directions in `workflows/workflows.csv`, with catalog names and character metadata in `config/`.
- Bundled placeholder avatars and frontend assets.
- Deployment scripts for the existing DigitalOcean installation only.

This is a source-code copy, not a backup of the production account. API credentials, login details, runtime databases, uploaded images/videos/audio, generated outputs and private character pose files are excluded. A fresh installation starts with an empty database. Private character files referenced by `config/workflow_characters.php` must be supplied separately in that installation's private storage; projects can upload their own character images.

## Local installation from GitHub

Requirements: PHP 8.4+ with the extensions required by Composer (including SQLite and fileinfo), Composer, Node 22.12+, Python 3.11+ with venv, and FFmpeg/ffprobe available on PATH. Production Composer compatibility is pinned to PHP 8.4.25.

```sh
git clone https://github.com/victoraul1/ads-studio.git
cd ads-studio
composer install
npm ci
python3 -m venv .venv
.venv/bin/python -m pip install -r engine/requirements.lock
cp .env.example .env
php artisan key:generate --no-interaction
touch database/database.sqlite
```

Before continuing, edit the new `.env`:

```dotenv
APP_ENV=local
APP_URL=http://127.0.0.1:8097
SESSION_SECURE_COOKIE=false
ADS_LOCAL_AUTO_LOGIN=false
ADS_GENERATION_ENABLED=false
```

Keep `DB_CONNECTION=sqlite`. Laravel uses `database/database.sqlite` by default; if setting `DB_DATABASE`, use the new installation's absolute database path. Never copy another application's environment or database.

```sh
php artisan migrate --no-interaction
php artisan ads:import-workflows --no-interaction
php artisan ads:admin your-email@example.com
npm run build
bash deploy/local-serve.sh
```

The administrator command prompts privately for a temporary password and requires a password change on first login. Open `http://127.0.0.1:8097/studio`. In another terminal, run this application's queue:

```sh
php artisan queue:work database --queue=ads-studio --tries=1 --timeout=1200
```

## Generation and credentials

Configure only the providers selected for your agents in this installation's `.env`: `OPENAI_API_KEY`, `ANTHROPIC_API_KEY` and/or `XAI_API_KEY`, with corresponding model settings shown in `.env.example`. Users can select providers and models in the interface; availability depends on their provider accounts.

- Each workflow uses its configured animation style by default. A new animation reference overrides it for the project and is analyzed using extracted frames.
- Projects accept 1–5 product images, multiple footage clips, and custom character poses.
- Users can upload their own voiceover up to 90 seconds. OpenAI transcribes it for the prompt; this mode does not call ElevenLabs.
- Generated narration uses ElevenLabs and a maximum of 50 seconds. For this mode, configure `ELEVENLABS_API_KEY` and `ADS_VOICE_IDS`, a JSON mapping of workflow slugs to licensed voice IDs.
- The deliverable includes a master Claude prompt using attachment filenames and voiceover audio in an audio-only MP4 container. Attach the files in Claude to create the final video.
- Project usage includes prior runs. Missing model pricing is shown as unpriced usage rather than a complete cost total.

Generation is off by default. Enable `ADS_GENERATION_ENABLED=true` only after the owner-provided workflow configuration and required integrations have been checked. Live generation consumes provider credits. Saving briefs and uploading assets do not start generation.

After changing environment settings, clear the local config cache and restart the queue worker:

```sh
php artisan config:clear --no-interaction
php artisan queue:restart --no-interaction
```

## Workflows and code

The original CSV is retained at `workflows/source-original.csv`; the current configured workflows are in `workflows/workflows.csv`. Re-importing publishes changed workflow versions while preserving previous project versions. Character names and industry descriptions are in `config/workflow_catalog.php`; private pose metadata is in `config/workflow_characters.php`.

| Area | Location |
|---|---|
| Workflow parsing | `engine/ads_graph/catalog.py` |
| Agent flow | `engine/ads_graph/graph.py` |
| Providers, transcription and narration | `engine/ads_graph/providers.py` |
| Animation reference analysis | `engine/ads_graph/reference.py` |
| Queue bridge and run snapshots | `app/Jobs/RunStudioGraph.php`, `app/Services/StudioEngine.php` |
| Uploads and downloads | `app/Http/Controllers/StudioController.php` |
| Interface | `resources/views/studio/`, `resources/css/app.css`, `resources/js/app.js` |

Private files require authenticated owner access. The repository includes only a silent audio test fixture, not project recordings. Existing run outputs and checkpoints live in private runtime storage and are not versioned.

## Checks

```sh
php artisan test --compact
PYTHONPATH=engine .venv/bin/python -m unittest discover -s engine/tests -v
node --test tests/*.test.mjs
npm run build
```

Provider tests use mocks; they do not establish that live credentials or selected models are available. Some historical expectations may need updating as owner-approved workflow configurations evolve.

## Existing production deployment

Production is hosted at `https://ads.victorgalindo.com` on the existing DigitalOcean droplet under `/var/www/ads-studio`. Deploy only there when explicitly authorized. Cloning and local setup do not deploy or modify production.

The `deploy/` scripts contain installation-specific users, SSH key paths, service names, historical hostname configuration and server paths. Review them before use; they are not a general-purpose installer for another server. Do not rerun bootstrap against an existing installation. Validate Nginx before any reload and do not modify other applications.

Production's dedicated environment, database, storage and backups remain under `/var/www/ads-studio/shared`. They are intentionally absent from GitHub.
