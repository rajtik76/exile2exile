#!/bin/sh
# Keeps the frontend files of replaced builds: a page opened before a deploy still asks for
# them. The container runs it at its start and then daily, which keeps the files of the build
# it serves fresh, so their age counts from when the build was replaced.
set -eu

KEEP_DAYS=30

cd "$(dirname "$0")/.."
BUILD=public/build/assets
# Through the link to the volume the entrypoint makes.
KEPT=public/previous/build/assets

mkdir -p "$KEPT"

# Copied even when it is there already: the other container may be deleting or serving it
# right now, so a file only ever appears complete.
for file in "$BUILD"/*; do
    [ -f "$file" ] || continue
    name=$(basename "$file")
    copy="$KEPT/.$name.$(hostname).$$"
    cp "$file" "$copy"
    mv -f "$copy" "$KEPT/$name"
done

find "$KEPT/" -type f -mtime "+$KEEP_DAYS" -exec rm -f {} +
