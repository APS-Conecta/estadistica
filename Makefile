# Local dev/test for estadistica — farmacia's harness, cloned (docs/adr/0001).
#
# Two harnesses, on purpose:
#   `make test`       — units in a bare PHP container, no Nextcloud, after `make style`. Fast, the default.
#   `make style`      — rule 13 of «Estándares de código»: each language's standard tool, as shipped.
#   `make format`     — writes what those tools fix.
#   `make instance-*` — a throwaway Nextcloud 34 + PostgreSQL 18 (compose.dev.yaml)
#                       for what the bare container cannot run: the migrations, the
#                       REM job, the read-only executor, occ. NOT the gestion stack.

IMG := estadistica-test
APS ?= $(CURDIR)/../aps-common
DOCKER := docker run --rm -v "$(CURDIR)":/app -v "$(APS)":/aps-common -w /app $(IMG)
COMPOSE := docker compose -f compose.dev.yaml
OCC := $(COMPOSE) exec --user www-data nextcloud php occ

.PHONY: test style format bundles build-test-image aps-check deps test-integration integration test-browser instance-up instance-occ instance-down instance-clean openapi smoke clean aps-sync aps-drift

build-test-image:
	docker build -q -f Dockerfile.test -t $(IMG) . >/dev/null

# A missing $(APS) would reach `docker run -v`, which creates it empty, and composer
# would mirror that emptiness over the committed vendor/aps/common/src (#107): every
# target that reads the sibling checks it first.
aps-check:
	@test -d "$(APS)/src" || { echo "aps-common not found at $(APS) — clone the sibling first"; exit 1; }

# Vendor lands through the container, so no host PHP is needed.
deps: aps-check build-test-image
	$(DOCKER) composer install --no-interaction --no-progress

test: style
	$(DOCKER) vendor/bin/phpunit --configuration phpunit.xml --testdox

# One code style per language (rule 13): JS and Vue with Nextcloud's ESLint config (eslint.config.mjs, on the host:
# npm ci first), PHP with Nextcloud's coding standard through php-cs-fixer (.php-cs-fixer.dist.php), Python with ruff
# (ruff.toml) and shell with shellcheck, the last three in the test image. Every check runs before the target fails,
# so one run names every line to change.
STYLE := status=0; \
	vendor/bin/php-cs-fixer check --diff || status=1; \
	ruff format --check --diff || status=1; \
	ruff check || status=1; \
	shellcheck scripts/*.sh .githooks/pre-commit || status=1; \
	exit $$status

style: deps
	npm run lint-js; status=$$?; \
	$(DOCKER) sh -c '$(STYLE)' || status=1; \
	exit $$status

# shellcheck fixes nothing: what it finds is changed by hand.
format: deps
	-npm run lint-js -- --fix
	$(DOCKER) sh -c 'vendor/bin/php-cs-fixer fix && ruff format && ruff check --fix'

# Against the throwaway instance's real PostgreSQL. Needs `make deps` and `make instance-up` first.
test-integration:
	$(COMPOSE) exec --user www-data -w /var/www/html/custom_apps/estadistica nextcloud \
		php vendor/bin/phpunit --configuration phpunit.integration.xml --testdox

# farmacia's short name, on its own line, kept as an alias even though nothing reads
# the Makefile for targets any more: `make integration` is the shape a person types.
integration: test-integration

# A tablero card's figures against the API's, in a real browser (a15), and a
# second user reading the tablero (a8): territorio's tools/browser-check.py
# pattern, Playwright for Python on the host. Needs `make instance-up` and a
# built bundle; it seeds and removes its own synthetic rows.
test-browser:
	python3 tools/browser-check.py

# The enable is the point: it runs the migrations exactly as a clinic's occ app:enable does.
instance-up:
	$(COMPOSE) up -d --wait
	$(OCC) app:enable estadistica
	# The suite keeps its REM in a team folder; the integration suite creates one. Docker creates
	# custom_apps/ root-owned for this repo's bind mount, and the App Store installs there.
	$(COMPOSE) exec nextcloud chown www-data:www-data /var/www/html/custom_apps
	$(OCC) app:enable groupfolders 2>/dev/null || $(OCC) app:install groupfolders
	# Restart AFTER enabling: the web workers cache the route collection and the
	# enabled-app state in APCu for an hour, and occ (CLI SAPI) cannot invalidate
	# it — without this every estadistica route answers 404 / OCS 998 on a fresh
	# instance (farmacia d4b7e43, CI 2026-09-27). `up --wait` blocks on the
	# healthcheck again.
	$(COMPOSE) restart nextcloud
	$(COMPOSE) up -d --wait
	@echo "Instance ready at http://localhost:8092 (admin / admin)"

# Run any occ command:  make instance-occ CMD="app:list"
instance-occ:
	$(OCC) $(CMD)

instance-down:
	$(COMPOSE) down

# Wipe the instance including its database — next instance-up installs from scratch.
instance-clean:
	$(COMPOSE) down -v

# Regenerate openapi.json from ApiController's attributes and docblocks (from Slice 4).
openapi:
	scripts/openapi.sh

# Copy the aps-common package into its committed homes: vendor/aps/common/src
# (the subtree the tarball ships), the OC\Hooks\Emitter test stub, and the js
# half under src/aps/. The sibling checkout must exist beside this repo.
aps-sync: aps-check
	rm -rf vendor/aps/common/src src/aps
	mkdir -p vendor/aps/common tests/stubs/OC/Hooks src/aps
	git -C "$(APS)" archive HEAD src | tar -x -C vendor/aps/common
	cp "$(APS)/stub/OC/Hooks/Emitter.php" tests/stubs/OC/Hooks/Emitter.php
	git -C "$(APS)" archive HEAD js | tar -x -C src/aps --strip-components=1
	rm -f src/aps/*.test.js

# vendor/aps/common/src and src/aps are committed, so they can drift from the
# package the way js/ used to drift from src/ (js/ is built and ignored now; the
# release workflow packs it). `git status --porcelain` (not
# diff --exit-code) so a rename that deletes one file and adds another is seen.
aps-drift: aps-sync
	@drift="$$(git status --porcelain -- vendor/aps/common/src src/aps tests/stubs/OC/Hooks/Emitter.php)"; \
	if [ -n "$$drift" ]; then \
		printf '%s\n' "$$drift"; \
		echo "::error::aps-common artifacts are behind the package. Run 'make aps-sync' and commit the result."; \
		exit 1; \
	fi

# Build, then assert the bundles the release packs. js/ is built, not committed, so
# the failure this guards is a build that drops a bundle, its license file or a
# tab's chunk (#43) — pack-app itself refuses only an empty js/.
# CI's js job, the release's build and the smoke run this one list.
BUNDLES := main.js main.js.LICENSE.txt admin.js admin.js.LICENSE.txt \
	resumen.js consultar.js preguntas.js tableros.js metas.js planillas.js configuracion.js
# Every page loads the main bundle: over this many bytes, `make bundles` fails (#23).
MAIN_BUDGET := 720000
# A bundle that holds `sourcesContent` embeds a css-loader source map: a whole .vue file (#23).

bundles:
	npm run build
	@for f in $(BUNDLES:%=js/estadistica-%); do \
		test -s "$$f" || { echo "::error::npm run build produced no $$f — the release packer would refuse this tree"; exit 1; }; \
	done
	@maps=$$(grep -l sourcesContent js/*.js | xargs); \
	test -z "$$maps" || { echo "::error::$$maps embed a CSS source map"; exit 1; }
	@size=$$(wc -c < js/estadistica-main.js); \
	test "$$size" -le $(MAIN_BUDGET) || { echo "::error::js/estadistica-main.js is $$size bytes, over its $(MAIN_BUDGET)-byte budget"; exit 1; }

# The wiring no unit test can see, against the throwaway instance.
smoke:
	scripts/smoke.sh

clean:
	docker rmi $(IMG) 2>/dev/null || true
