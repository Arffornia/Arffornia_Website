#!/usr/bin/env bash
# Builds resources/item-names/{en,fr}.json: the display name of every item of the pack, by item id,
# read from the Minecraft and mod lang files (en_us, fr_fr). French holds only the ids that have a
# French name; the site falls back to English for the others.
# Usage: scripts/item-names.sh <pack-client-dir> <minecraft-dir> <icon-manifest.json>
#   <pack-client-dir>: a launcher install (holds mods/), the same one scripts/icons/export.sh reads.
#   <minecraft-dir>: a portablemc main dir with versions/1.21.1/1.21.1.jar and the 1.21.1 assets,
#     e.g. ~/.cache/arffornia/icon-export/mc after an icon export.
#   <icon-manifest.json>: the icon export manifest (or https://<site>/icons/manifest.json), whose
#     items are the registered item ids of the pack.
set -euo pipefail

if [[ $# -ne 3 ]]; then
  echo "usage: $0 <pack-client-dir> <minecraft-dir> <icon-manifest.json>" >&2
  exit 2
fi
pack=$(realpath "$1")
mc=$(realpath "$2")
manifest=$3
dest="$(cd "$(dirname "$0")/.." && pwd)/resources/item-names"
work=$(mktemp -d "${TMPDIR:-/tmp}/item-names.XXXXXX")
trap 'rm -rf "$work"' EXIT
mkdir -p "$dest" "$work/en_us" "$work/fr_fr"

if [[ $manifest == http* ]]; then
  curl -fsS "$manifest" -o "$work/manifest.json"
else
  cp "$manifest" "$work/manifest.json"
fi
jq -e '.format == 1 and (.items | length > 0)' "$work/manifest.json" > /dev/null

jar="$mc/versions/1.21.1/1.21.1.jar"
unzip -p "$jar" assets/minecraft/lang/en_us.json > "$work/en_us/000-minecraft.json"
fr_hash=$(jq -r '.objects["minecraft/lang/fr_fr.json"].hash' "$mc/assets/indexes/17.json")
cp "$mc/assets/objects/${fr_hash:0:2}/$fr_hash" "$work/fr_fr/000-minecraft.json"

n=0
for mod in "$pack"/mods/*.jar; do
  n=$((n + 1))
  for locale in en_us fr_fr; do
    unzip -Z1 "$mod" 2>/dev/null | { grep -E "^assets/[^/]+/lang/$locale\.json$" || true; } | while read -r entry; do
      out="$work/$locale/$(printf '%03d' "$n")-$(basename "$mod")-$(echo "$entry" | cut -d/ -f2).json"
      # Some mods ship lang files with comments or trailing commas: those are skipped, not fatal.
      unzip -p "$mod" "$entry" | jq -c 'select(type == "object")' > "$out" 2>/dev/null || rm -f "$out"
    done
  done
done

for pair in en:en_us fr:fr_fr; do
  jq -s --slurpfile manifest "$work/manifest.json" -S '
    (map(select(type == "object")) | add) as $lang
    | [$manifest[0].items | keys[] | . as $id | split(":") as [$ns, $path]
       | ($path | gsub("/"; ".")) as $key
       | ($lang["block.\($ns).\($key)"] // $lang["item.\($ns).\($key)"]) as $name
       | select($name != null and $name != "") | {key: $id, value: $name}]
    | from_entries' "$work/${pair#*:}"/*.json > "$dest/${pair%%:*}.json"
  echo "${pair%%:*}: $(jq length "$dest/${pair%%:*}.json") names"
done
