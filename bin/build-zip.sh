#!/usr/bin/env bash
#
# Build the distributable plugin zip.
#
#   bash bin/build-zip.sh            -> dist/duty-schedule-board.zip
#
# The zip contains a single duty-schedule-board/ folder, which is what
# WordPress expects when installing or updating from a file.

set -euo pipefail

SLUG="duty-schedule-board"
ROOT="$(cd "$(dirname "${BASH_SOURCE[0]}")/.." && pwd)"
DIST="${ROOT}/dist"
STAGE="${DIST}/${SLUG}"

# Everything that should not ship to users.
EXCLUDE=(
	".git"
	".github"
	".gitignore"
	".distignore"
	"bin"
	"dist"
	"tests"
	"node_modules"
	"*.zip"
	".DS_Store"
)

VERSION="$(grep -m1 "^ \* Version:" "${ROOT}/${SLUG}.php" | awk '{print $3}')"

if [[ -z "${VERSION}" ]]; then
	echo "Could not read the version from ${SLUG}.php" >&2
	exit 1
fi

rm -rf "${DIST}"
mkdir -p "${STAGE}"

RSYNC_ARGS=()
for pattern in "${EXCLUDE[@]}"; do
	RSYNC_ARGS+=(--exclude "${pattern}")
done

if command -v rsync >/dev/null 2>&1; then
	rsync -a "${RSYNC_ARGS[@]}" "${ROOT}/" "${STAGE}/"
else
	# Fallback for machines without rsync.
	( cd "${ROOT}" && tar --exclude-vcs \
		--exclude=./dist --exclude=./bin --exclude=./.github --exclude=./tests \
		--exclude=./node_modules --exclude='*.zip' \
		-cf - . ) | ( cd "${STAGE}" && tar -xf - )
fi

# Translations must be compiled before shipping.
if [[ ! -f "${STAGE}/languages/${SLUG}-ja.mo" ]]; then
	echo "warning: languages/${SLUG}-ja.mo is missing — Japanese will fall back to English" >&2
fi

( cd "${DIST}" && zip -rq "${SLUG}.zip" "${SLUG}" )
rm -rf "${STAGE}"

echo "dist/${SLUG}.zip  (version ${VERSION})"
