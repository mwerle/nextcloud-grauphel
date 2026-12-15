APP_NAME  := grauphel
VERSION   := $(shell tr -d '\r\n' < appinfo/version)
DIST_DIR  := dist
ARCHIVE   := $(DIST_DIR)/$(APP_NAME)-$(VERSION).tar.gz
TEST_PORT := 8000

.PHONY: all check clean deps distclean docs htmltest js precommit precommit-install precommit-uninstall test validate zip

all: zip

node_modules: package.json package-lock.json
	npm ci
	@touch node_modules

deps: node_modules

js: node_modules
	npm run build

check: js validate test

validate:
	xmllint --noout --schema tools/info.xsd appinfo/info.xml

test:
	phpunit --do-not-cache-result tests/Lib

htmltest: js
	@python3 -m http.server $(TEST_PORT) >/dev/null 2>&1 & \
	SERVER_PID=$$!; \
	trap "kill $$SERVER_PID 2>/dev/null || true" EXIT INT TERM; \
	sleep 0.5; \
	xdg-open "http://localhost:$(TEST_PORT)/tests/cm6-test.html" >/dev/null 2>&1 || true; \
	echo "Serving tests/cm6-test.html on http://localhost:$(TEST_PORT)/tests/cm6-test.html (Press Ctrl+C to stop)"; \
	wait $$SERVER_PID

docs:
	@RST=$$(command -v rst2html || command -v rst2html.py); \
	if [ -z "$$RST" ]; then echo "rst2html not found (install python3-docutils)" >&2; exit 1; fi; \
	"$$RST" README.rst README.html && "$$RST" docs/howto.rst docs/howto.html

zip: check precommit
	@mkdir -p $(DIST_DIR)
	@if [ -e "$(ARCHIVE)" ]; then \
		echo "Error: Release zip file already exists: $(ARCHIVE)" >&2; \
		exit 1; \
	fi
	tar -czf $(ARCHIVE) \
		--transform='s,^\.,$(APP_NAME),' \
		--exclude='./.ai' \
		--exclude='./.forgejo' \
		--exclude='./.git' \
		--exclude='./.githooks' \
		--exclude='./.gitignore' \
		--exclude='./.pre-commit-config.yaml' \
		--exclude='./.travis.yml' \
		--exclude='./build.xml' \
		--exclude='./$(DIST_DIR)' \
		--exclude='./LICENSE' \
		--exclude='./Makefile' \
		--exclude='./node_modules' \
		--exclude='./package-lock.json' \
		--exclude='./package.json' \
		--exclude='./README.html' \
		--exclude='./src' \
		--exclude='./tools/*.xsd' \
		--exclude='./vite.config.js' \
		.
	@echo "Built $(ARCHIVE)"

precommit:
	pre-commit run --all-files

precommit-install:
	pre-commit install

precommit-uninstall:
	pre-commit uninstall

clean:
	rm -rf $(DIST_DIR) docs/howto.html js README.html

distclean: clean
	rm -rf node_modules
