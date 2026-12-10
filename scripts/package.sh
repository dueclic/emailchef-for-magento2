#!/usr/bin/env bash
set -euo pipefail

output=$(realpath -m "${1:-dist/plugin-magento2-emailchef.zip}")
root=$(cd "$(dirname "$0")/.." && pwd)
stage=$(mktemp -d)
trap 'rm -rf "$stage"' EXIT

module="$stage/app/code/Dueclic/Emailchef"
mkdir -p "$module" "$(dirname "$output")"
for path in Block Controller Cron Model Observer Plugin etc i18n view composer.json registration.php; do
    cp -R "$root/$path" "$module/"
done
(cd "$stage" && zip -q -X -r package.zip app)
mv "$stage/package.zip" "$output"
unzip -tq "$output"
