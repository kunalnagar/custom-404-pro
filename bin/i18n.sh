#!/usr/bin/env bash
#
# Translation helpers for the bundled languages/*.po files. Needs GNU gettext
# (msgfmt, msgmerge): `brew install gettext` or `apt-get install gettext`.
#
#   bin/i18n.sh compile [dir]  Compile every languages/*.po into its .mo.
#   bin/i18n.sh update  [dir]  Merge new and changed strings from the .pot into
#                              every .po. They arrive untranslated (shown in
#                              English until someone translates them); strings
#                              the plugin no longer uses are commented out.
#
# [dir] is the plugin root, default: the directory above this script.

set -euo pipefail

command="${1:-}"
root="${2:-$(cd "$(dirname "$0")/.." && pwd)}"
languages="$root/languages"

shopt -s nullglob
po_files=("$languages"/custom-404-pro-*.po)
if [ ${#po_files[@]} -eq 0 ]; then
	echo "No languages/custom-404-pro-*.po files found." >&2
	exit 1
fi

case "$command" in
	compile)
		for po in "${po_files[@]}"; do
			msgfmt --check -o "${po%.po}.mo" "$po"
			echo "Compiled $(basename "${po%.po}.mo")"
		done
		;;
	update)
		for po in "${po_files[@]}"; do
			msgmerge --quiet --update --backup=none --no-wrap --no-fuzzy-matching "$po" "$languages/custom-404-pro.pot"
			echo "Updated $(basename "$po"): $(msgfmt --statistics -o /dev/null "$po" 2>&1)"
		done
		;;
	*)
		echo "Usage: $0 compile|update [plugin root]" >&2
		exit 2
		;;
esac
