#!/usr/bin/env bash
# Package the plugin for installation. The zip root is the plugin slug.
set -euo pipefail

root="$(cd "$(dirname "$0")/.." && pwd)"
slug="mediaron-fluentcart-mailerlite"
stage="$(mktemp -d)"
dest="$stage/$slug"

mkdir -p "$dest"
cp -R \
	"$root/mediaron-fluentcart-mailerlite.php" \
	"$root/uninstall.php" \
	"$root/readme.txt" \
	"$root/includes" \
	"$root/assets" \
	"$root/blocks" \
	"$root/languages" \
	"$dest"

find "$dest" -name '.DS_Store' -delete

rm -f "$root/$slug.zip"
(
	cd "$stage"
	zip -qr "$root/$slug.zip" "$slug"
)
rm -rf "$stage"

echo "Created $slug.zip"
