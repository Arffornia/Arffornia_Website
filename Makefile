# Thin wrappers over the native tools. `make check` is what CI runs.
.PHONY: check lint lint-i18n test test-js build fmt pint-test phpstan phpstan-baseline install tokens tokens-check icons-export icons-publish content-check content-facts

install:
	composer install
	npm ci

# build runs before test: feature tests render Blade views that need public/build/manifest.json.
check: lint build test-js test

lint: lint-i18n
	composer validate --no-check-publish

# Flags user-visible text hardcoded in Blade views (allow-list: .i18n-lint-ignore)
lint-i18n:
	php scripts/lint-i18n.php

test:
	vendor/bin/phpunit

# Progression graph component (packages/progression-graph): types and unit tests
test-js:
	npm run typecheck
	npm test

build:
	npm run build

fmt:
	vendor/bin/pint

pint-test:
	vendor/bin/pint --test

# Existing errors live in phpstan-baseline.neon; regenerate it only after fixing some.
phpstan:
	vendor/bin/phpstan analyse --memory-limit=1G

# Rebuilds the baseline from scratch so entries for deleted or fixed code drop out.
phpstan-baseline:
	grep -v baseline phpstan.neon > phpstan-nobase.neon
	vendor/bin/phpstan analyse -c phpstan-nobase.neon --memory-limit=1G --no-progress --generate-baseline=phpstan-baseline.neon --allow-empty-baseline; status=$$?; rm -f phpstan-nobase.neon; exit $$status

TOKENS_URL := https://raw.githubusercontent.com/Arffornia/Arffornia_Assets/main/ui/tokens/dist/tokens.css

tokens:
	curl -fsSL $(TOKENS_URL) -o public/css/tokens.css

tokens-check:
	curl -fsSL $(TOKENS_URL) | diff -u public/css/tokens.css -

# Item icons (scripts/icons/README.md): PACK is a launcher install of the pack, ICONS a work folder.
ICONS ?= $(HOME)/.cache/arffornia/icons

icons-export:
	scripts/icons/export.sh "$(PACK)" "$(ICONS)"

icons-publish:
	scripts/icons/publish.sh "$(ICONS)"

# Path kits and quests (spec 027, resources/content/README.md). make test runs the same check on the shipped files.
content-check:
	php artisan content:check

# DUMP is a `/arffornia dump recipes` folder, MODEL a progression model document (live export or proposal).
content-facts:
	php artisan content:facts --dump="$(DUMP)" --model="$(MODEL)"
