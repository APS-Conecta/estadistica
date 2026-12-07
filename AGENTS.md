# AGENTS.md — Estadística

Nextcloud 34 app for APS Conecta Gestión: the REM figures DEIS publishes for every establishment in the country, a center's own beside the national ones and its peers', and the Metas Sanitarias month by month.

## Working rules

- **Standards:** the org's code rules are the docs site's [«Estándares de código»](https://aps-conecta.github.io/documentation/desarrollo/estandares-de-codigo.html) page.
- **Seams:** server behaviour is tested in the integration suite (`tests/integration/`, `make deps` and
  `make instance-up`, then `make test-integration`) against the throwaway instance's real PostgreSQL, and in the smoke (`scripts/smoke.sh`,
  `make smoke`) against the same instance; UI behaviour in the browser check (`tools/browser-check.py`,
  `make test-browser`) in Chromium and Firefox against the instance. A PR names the seam its test lives at; a test
  at any other seam is a review finding.
- **Names:** code is English, but a domain term keeps the spelling `CONTEXT.md` gives it (*Pregunta* and
  *Tablero* in new names and UI text, never *question* or *dashboard*). Rename an existing name only inside
  code a change already touches, and never a table, column, route, controller action (an OpenAPI operation
  id) or API field. The existing `Question*` and `Dashboard*` classes are this repo's established code
  spelling: keep them.
- **Threat model:** read `docs/threat-model.md` before any security work.
- **Code style:** one per language, each language's standard tool as shipped (rule 13 of «Estándares de código»):
  `make style`, the first step of `make test`, checks it, and `make format` writes what the tools fix. aps-common's
  copies stay out. The theme check is the org's shared style check, the `style` job of `.github/workflows/ci.yml`.
- **Gate before opening a PR** — what `ci.yml` and `release.yml` run. This repo uses **npm**, not pnpm:
  `git clone --depth 1 https://github.com/APS-Conecta/aps-common.git ../aps-common` if it is missing — aps-common is
  private, so if the clone fails, skip the steps that need it and list them as not run; never edit a workflow to work around it;
  `make aps-drift`; `npm ci`; the org's shared style check at the commit the `style` job of
  `.github/workflows/ci.yml` pins; `npm test`; `make bundles` (builds, then asserts every bundle,
  its `.LICENSE.txt` and each tab's chunk, that no bundle embeds a CSS source map, and the main bundle against `MAIN_BUDGET` in the `Makefile`; never committed — the release packs them); then
  `make test`;
  `make instance-up && make smoke && make test-browser` (Playwright for Python at the version `ci.yml` pins, with Chromium and Firefox), then `make instance-clean`.
  A step you could not run is named in the PR, never reported as passed.
- **`src/` changed → `npm run build`**: `js/` is build output, ignored — nothing to commit. CI and the
  release both run `make bundles`, so a build that drops a bundle, a license file or a tab's chunk, embeds a CSS source map,
  or outgrows the main bundle's budget, fails.
  Never commit `*.js.map` or `node_modules/`.
- **Never edit** `package-lock.json`, `composer.lock`, the dependency lists
  in `package.json`/`composer.json`, `openapi.json` (generated from `ApiController` by `scripts/openapi.sh`;
  `make smoke` fails on drift), or the aps-common copies `src/aps/`, `vendor/aps/common/src/`, `tests/stubs/OC/Hooks/Emitter.php`.
  Exception: a dependency bump the package manager makes, which rewrites the list and regenerates the lockfile itself.
- **Strings:** what a person reads — templates, `RefusedException` messages — is Spanish, written as literals the way the
  surrounding code does; this app uses no `t()` / `$l->t()`, so do not introduce them. Code, comments, commits and PR text English.
- **One concern per PR**, under 50 lines of hand-written source (rebuilt bundle excluded), and it contains every change
  its description claims.

## Agent skills

### Issue tracker

GitHub Issues on `APS-Conecta/estadistica`, via the `gh` CLI. See `docs/agents/issue-tracker.md`.

### Triage labels

Canonical vocabulary, unmodified: `needs-triage`, `needs-info`, `ready-for-agent`, `ready-for-human`,
`wontfix`. All five exist on the repo. See `docs/agents/triage-labels.md`.

### Domain docs

Single-context: [`CONTEXT.md`](CONTEXT.md) for the vocabulary, [`docs/adr/`](docs/adr/) for the
decisions. See `docs/agents/domain.md`.
