#!/bin/bash
# FILE: monthly-refresh.sh
# PATH: aid-tracker/scripts/monthly-refresh.sh
#
# Monthly refresh of the Aid Cuts Tracker (deprogrammer.org/aid-cuts), run by the
# LaunchAgent live.keithratner.aidtracker (aid-tracker/scripts/live.keithratner.aidtracker.plist)
# on the 1st of each month. By hand: bash aid-tracker/scripts/monthly-refresh.sh
#
#   1. check-sources.py: what may have new figures (Impact Counter, new citing papers).
#      Report only. New figures are added to data/estimates.json by hand.
#   2. build-data.py: fresh USAspending funding data -> the plugin's data/tracker.json.
#   3. If tracker.json changed: upload it, clear the site cache, check the page, commit
#      and push that one file.
#   4. Send the summary to Keith's phone (MingChat `phone` command).
#
# Logs: aid-tracker/data/raw/refresh-YYYY-MM-DD.log (gitignored).
set -u
export PATH="/opt/homebrew/opt/python@3.13/libexec/bin:/opt/homebrew/bin:/usr/local/bin:/usr/bin:/bin:$HOME/.local/bin"

REPO="$HOME/Projects/deprogrammer"
AT="$REPO/aid-tracker"
DATA="aid-tracker/wp-plugin/aid-cuts-tracker/data/tracker.json"
LIVE="https://deprogrammer.org/aid-cuts/"
LOG="$AT/data/raw/refresh-$(date +%F).log"
mkdir -p "$AT/data/raw"
exec >"$LOG" 2>&1
cd "$REPO" || exit 1
echo "Aid Cuts Tracker monthly refresh, $(date)"

notify() { phone "$1" >/dev/null 2>&1 || echo "phone: could not send"; }
fail() { echo "FAILED: $1"; notify "Aid Cuts Tracker refresh FAILED: $1. Log: $LOG"; exit 1; }

echo; echo "== check-sources"
CHECK=$(python3 -I "$AT/scripts/check-sources.py" 2>&1); echo "$CHECK"
IC=$(echo "$CHECK" | grep -m1 -E "^\s+total [0-9,]+:" | sed -E 's/^ +//')
PAPERS=$(echo "$CHECK" | sed -n '/^2\. /,/^3\. /p' | grep -m1 -E "citing papers|skipped" | sed -E 's/^ +//')

echo; echo "== build-data"
python3 -I "$AT/scripts/build-data.py" || fail "build-data.py"

# Changed = anything besides the build and pull timestamps.
CHANGED=$(python3 -I - "$REPO/$DATA" <<'PY'
import json, subprocess, sys
def strip(d):
    d.pop("built", None); d.get("funding", {}).pop("pulled", None); return d
new = strip(json.load(open(sys.argv[1])))
try:
    old = strip(json.loads(subprocess.run(["git", "show", "HEAD:aid-tracker/wp-plugin/aid-cuts-tracker/data/tracker.json"],
                                          capture_output=True, check=True, text=True).stdout))
except Exception:
    old = None
print("yes" if new != old else "no")
PY
)
[ "$CHANGED" = no ] && git checkout -q -- "$DATA"
if [ "$CHANGED" = yes ]; then
	CHANGED=yes
	echo; echo "== deploy"
	rsync -az "$REPO/$DATA" namecheap:public_html/wp-content/plugins/aid-cuts-tracker/data/tracker.json || fail "upload"
	ssh -o BatchMode=yes namecheap 'cd public_html && wp eval "do_action(\"litespeed_purge_all\");" --url=https://deprogrammer.org/' || echo "cache purge failed (page still updates when the cache expires)"
	code=$(curl -s -o /dev/null -w '%{http_code}' "$LIVE?refresh=$(date +%s)")
	[ "$code" = 200 ] || fail "live page returned $code after upload"
	echo; echo "== commit"
	BR=$(git branch --show-current)
	if [ "$BR" != master ]; then
		echo "repo is on $BR, not master: tracker.json is live but not committed"
	else
	git commit -m "Aid Cuts Tracker: monthly data refresh $(date +%F)" -- "$DATA" || fail "git commit"
	git push -q origin HEAD || { git pull -q --rebase --autostash origin "$(git branch --show-current)" && git push -q origin HEAD; } || echo "push failed: commit is local only"
	fi
fi

FUND=$(python3 -I -c "
import json; d=json.load(open('$REPO/$DATA'))
print(f\"implied deaths on the map {d['funding'].get('implied_deaths_total',0):,}\")" 2>/dev/null)
MSG="Aid Cuts Tracker monthly refresh: data $( [ $CHANGED = yes ] && echo 'updated and live' || echo 'unchanged' ) ($FUND).
Impact Counter: ${IC:-not read}.
Papers: ${PAPERS:-not read}.
To do (HQ): read the new papers and the hand-check list in $LOG, add any new figures to estimates.json.
$LIVE"
echo; echo "== summary"; echo "$MSG"
notify "$MSG"
