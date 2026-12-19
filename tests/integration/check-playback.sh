#!/usr/bin/env bash
set -euo pipefail

# Only monitor the virtual output created for this invocation.
sink="builder_probe_$$"
module=$(pactl load-module module-null-sink sink_name="$sink")
work=$(mktemp -d)
cleanup() {
    if [[ -n ${recorder:-} ]]; then
        kill "$recorder" 2>/dev/null || true
        wait "$recorder" || true
    fi
    pactl unload-module "$module"
    rm -rf "$work"
}
trap cleanup EXIT
export PULSE_SINK="$sink"
if [[ $1 == flatpak ]]; then
    shift
    set -- flatpak run --user --env=PULSE_SINK="$sink" "$@"
fi
parec --device="$sink.monitor" --raw --format=s16le --rate=16000 --channels=1 \
    --latency-msec=40 > "$work/audio.pcm" &
recorder=$!
sleep 1
timeout 45s xvfb-run -a "$@" | tee "$work/output"
grep -Fxq 'GTK and WAV playback OK' "$work/output"
sleep 0.3
python3 - "$work/audio.pcm" <<'PY'
import array
import sys
from pathlib import Path

samples = array.array('h', Path(sys.argv[1]).read_bytes())
peak = max(map(abs, samples), default=0)
print(f'{len(samples)} samples, peak amplitude {peak}')
if peak == 0:
    sys.exit('No signal on the virtual output')
PY
