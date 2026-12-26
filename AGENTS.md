<!-- aps-agent-rules: start f55540fc5da9596de29fe4dbb6eaa3faaa0cceb9; generated, edit in APS-Conecta/.github -->
<!-- SPDX-FileCopyrightText: 2026 APS Conecta -->
<!-- SPDX-License-Identifier: AGPL-3.0-or-later -->

# AGENTS.md: APS-Conecta/estadistica

These shared rules are written once in APS-Conecta/.github. The rules of this repo alone sit under "This repo", below the block.

- Language: code, identifiers, comments, tests, commits, PRs and issues are English. Text a person reads is Spanish (es-CL) in «tú». Domain terms keep the spelling `CONTEXT.md` gives them.
- Names: a shipped table, column, route, operation id or API field is never renamed; anything else is renamed only in code the change already touches.
- Change: the smallest change that fixes the root cause. DRY, KISS, YAGNI, SOLID.
- Gate: before a PR, run what CI runs (the "This repo" section lists the commands). A step not run is named in the PR, never reported as passed. Never weaken a gate; fix the input.
- Never hand-edit lockfiles, generated files, or dependency lists outside a ticket that names the dependency.
- One ticket per PR, holding every change its description claims; under 50 added lines of hand-written source (deleted lines don't count; generated output, upstream syncs and text-only rewrites excluded). A text-only rewrite changes only text a person reads (strings, prose and the tests that assert that text), never logic, names or structure.
- Commits and PR titles: English Conventional Commits; trailer `Assisted-by: <agent>:<model>`; author = the identity of `main`'s commits; no `Signed-off-by`; never force-push `main`.
- New files carry SPDX headers (`2026 APS Conecta`, `AGPL-3.0-or-later`).
- Secrets never appear on a command line or in a log.
- Security work starts with the repo's threat model when it has one.
- Cross-repo citations: `APS-Conecta/<repo>#N` and `<repo>#ADR-NNNN`.
- Agent skills: issues on GitHub (`APS-Conecta/estadistica`) through `gh`, see `docs/agents/issue-tracker.md`; canonical triage labels, see `docs/agents/triage-labels.md`; `CONTEXT.md` plus `docs/adr/`, see `docs/agents/domain.md`.
- `docs/agents/` and `.github/workflows/aps-agent-rules.yml` are rendered with this block from APS-Conecta/.github: edit them there.
<!-- aps-agent-rules: end -->

## This repo

- **Standards:** the org's code rules are the docs site's [«Estándares de código»](https://aps-conecta.github.io/documentation/desarrollo/estandares-de-codigo.html) page.
- **Seams:** server behaviour is tested in the integration suite (`tests/integration/`, `make deps` and
  `make instance-up`, then `make test-integration`) against the throwaway instance's real PostgreSQL, and in the smoke (`scripts/smoke.sh`,
  `make smoke`) against the same instance; UI behaviour in the browser check (`tools/browser-check.py`,
  `make test-browser`) in Chromium and Firefox against the instance. A PR names the seam its test lives at; a test
  at any other seam is a review finding.
- **Names:** the existing `Question*` and `Dashboard*` classes are this repo's established code spelling of
  *Pregunta* and *Tablero*: keep them.
- **Code style:** one per language, each language's standard tool as shipped (rule 13 of «Estándares de código»):
  `make style`, the first step of `make test`, checks it, and `make format` writes what the tools fix. aps-common's
  copies stay out. The theme check is the org's shared style check, the `style` job of `.github/workflows/ci.yml`.
- **Gate before opening a PR** — what `ci.yml`, `release.yml`, `aps-agent-rules.yml`, `aps-voice-check.yml` and `aps-loading-check.yml` run. This repo uses **npm**, not pnpm:
  `git clone --depth 1 https://github.com/APS-Conecta/aps-common.git ../aps-common` if it is missing;
  `make aps-drift`; `npm ci`; the org's shared style check at the commit the `style` job of
  `.github/workflows/ci.yml` pins; the org's agent rules check at the commit `.github/workflows/aps-agent-rules.yml` pins; the org's voice check at the commit and over the paths `.github/workflows/aps-voice-check.yml` names; the org's loading check at the commit `aps-loading-check.yml` pins, over the whole checkout; `npm test`; `make bundles` (builds, then asserts every bundle,
  its `.LICENSE.txt` and each tab's chunk, that no bundle embeds a CSS source map, and the main bundle against `MAIN_BUDGET` in the `Makefile`); then
  `make test`;
  `make instance-up && make test-integration`, then `make instance-clean`; then, on a fresh instance,
  `make instance-up && make smoke && make test-browser` (Playwright for Python at the version `ci.yml` pins, with Chromium and Firefox), then `make instance-clean`.
- **`src/` changed → `npm run build`**: `js/` is build output, ignored — nothing to commit.
  Never commit `*.js.map` or `node_modules/`.
- **Never edit** `openapi.json` (generated from `ApiController` by `scripts/openapi.sh`;
  `make smoke` fails on drift) or the aps-common copies `src/aps/`, `vendor/aps/common/src/`, `tests/stubs/OC/Hooks/Emitter.php`.
- **Strings:** what a person reads — templates, `RefusedException` messages — is written as literals the way the
  surrounding code does; this app uses no `t()` / `$l->t()`, so do not introduce them.
