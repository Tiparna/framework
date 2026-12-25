#!/bin/sh
# Gives each parallel mutation process a copy of the tests site's database, because the Integration tests share site-wide rows. Runs in wp-env's cli container.
set -eu

dump=$(mktemp)
trap 'rm -f "$dump"' EXIT

wp db export "$dump" --quiet
copies=
for slot in $(seq "$(nproc)"); do
	(
		export WORDPRESS_DB_NAME="wordpress_$slot"
		wp db reset --yes --quiet
		wp db import "$dump" --quiet
	) &
	copies="$copies $!"
done

# A bare wait succeeds even when a copy failed.
for copy in $copies; do
	wait "$copy"
done
