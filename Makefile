APP_NAME := grauphel
VERSION  := $(shell tr -d '\r\n' < appinfo/version)
DIST_DIR := dist
ARCHIVE  := $(DIST_DIR)/$(APP_NAME)-$(VERSION).tar.gz

ESM_HOST      := https://esm.sh
CM6_STATE_URL := $(ESM_HOST)/@codemirror/state@6.5.2/es2022/state.bundle.mjs
CM6_VIEW_URL  := $(ESM_HOST)/@codemirror/view@6.36.5/X-ZUBjb2RlbWlycm9yL3N0YXRl/es2022/view.bundle.mjs
CM6_CMD_URL   := $(ESM_HOST)/@codemirror/commands@6.8.0/X-ZUBjb2RlbWlycm9yL3N0YXRlLEBjb2RlbWlycm9yL3ZpZXc/es2022/commands.bundle.mjs

CM6_TARGETS   := js/cm-state.js js/cm-view.js js/cm-commands.js
TEST_PORT     := 8000

.PHONY: all deps validate zip docs clean htmltest test precommit precommit-install precommit-uninstall

all: zip

deps: $(CM6_TARGETS)

js/cm-state.js:
	curl -fsSL "$(CM6_STATE_URL)" -o "$@"

js/cm-view.js:
	curl -fsSL "$(CM6_VIEW_URL)" -o "$@"
	sed -i -E 's|from\s*["'\''][^"'\'']*@codemirror/state[^"'\'']*["'\'']|from "./cm-state.js"|g' "$@"

js/cm-commands.js:
	curl -fsSL "$(CM6_CMD_URL)" -o "$@"
	sed -i -E 's|from\s*["'\''][^"'\'']*@codemirror/state[^"'\'']*["'\'']|from "./cm-state.js"|g' "$@"
	sed -i -E 's|from\s*["'\''][^"'\'']*@codemirror/view[^"'\'']*["'\'']|from "./cm-view.js"|g' "$@"

validate:
	xmllint --noout --schema tools/info.xsd appinfo/info.xml

zip: deps
	@mkdir -p $(DIST_DIR)
	@if [ -e "$(ARCHIVE)" ]; then \
		echo "Error: Release zip file already exists: $(ARCHIVE)" >&2; \
		exit 1; \
	fi
	tar -czf $(ARCHIVE) \
		--transform='s,^\.,$(APP_NAME),' \
		--exclude='./$(DIST_DIR)' \
		--exclude='./.git' \
		--exclude='./.git/*' \
		--exclude='./.forgejo' \
		--exclude='./.forgejo/*' \
		--exclude='./.githooks' \
		--exclude='./.githooks/*' \
		--exclude='./.ai' \
		--exclude='./.ai/*' \
		--exclude='./.pre-commit-config.yaml' \
		--exclude='./.travis.yml' \
		--exclude='.gitignore' \
		--exclude='build.xml' \
		--exclude='Makefile' \
		--exclude='README.html' \
		--exclude='LICENSE' \
		--exclude='./tools/*.xsd' \
		.
	@echo "Built $(ARCHIVE)"

docs:
	@RST=$$(command -v rst2html || command -v rst2html.py); \
	if [ -z "$$RST" ]; then echo "rst2html not found (install python3-docutils)" >&2; exit 1; fi; \
	"$$RST" README.rst README.html && "$$RST" docs/howto.rst docs/howto.html

test:
	phpunit --do-not-cache-result tests/Lib

htmltest: deps
	@python3 -m http.server $(TEST_PORT) >/dev/null 2>&1 & \
	SERVER_PID=$$!; \
	trap "kill $$SERVER_PID 2>/dev/null || true" EXIT INT TERM; \
	sleep 0.5; \
	xdg-open "http://localhost:$(TEST_PORT)/tests/cm6-test.html" >/dev/null 2>&1 || true; \
	echo "Serving tests/cm6-test.html on http://localhost:$(TEST_PORT)/tests/cm6-test.html (Press Ctrl+C to stop)"; \
	wait $$SERVER_PID

precommit:
	pre-commit run --all-files

precommit-install:
	pre-commit install

precommit-uninstall:
	pre-commit uninstall

# DESTRUCTIVE: removes build artifacts and downloaded CodeMirror bundles
clean:
	rm -rf $(DIST_DIR) $(CM6_TARGETS) README.html docs/howto.html
