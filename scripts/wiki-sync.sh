#!/usr/bin/env bash
# Copies the guide from an Arffornia_Mods checkout into resources/wiki (spec 021).
# Usage: scripts/wiki-sync.sh <path to Arffornia_Mods>
set -euo pipefail

mods=${1:?usage: wiki-sync.sh <Arffornia_Mods checkout>}
dest="$(cd "$(dirname "$0")/.." && pwd)/resources/wiki"
guide=assets/arffornia/guides/arffornia/guide

rm -rf "$dest/guide" "$dest/recipes" "$dest/lang"
mkdir -p "$dest/guide" "$dest/recipes" "$dest/lang"
cp -r "$mods/src/main/resources/$guide/." "$dest/guide/"
cp -r "$mods/src/generated/resources/$guide/." "$dest/guide/"
find "$mods/src/generated/resources/data/arffornia/recipe" -name '*.json' -exec cp {} "$dest/recipes/" \;

for pair in en:en_us fr:fr_fr; do
    jq -S 'with_entries(select(.key | test("^(block|item)\\.arffornia\\.")))' \
        "$mods/src/main/resources/assets/arffornia/lang/${pair#*:}.json" > "$dest/lang/${pair%%:*}.json"
done
