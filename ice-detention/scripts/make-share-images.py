#!/usr/bin/env python3
"""
FILE: make-share-images.py
PATH: ice-detention/scripts/make-share-images.py

Renders the ICE Detention page's share images from scripts/share-card.html with headless Chrome:
  wp-plugin/ice-detention/assets/share/og.png  1200x630  (link previews)
  wp-plugin/ice-detention/assets/share/ig.png  1080x1350 (Instagram post)
Run it after build-data.py whenever the headline figures change.

  python3 -I ice-detention/scripts/make-share-images.py
"""
import os
import subprocess
import sys

HERE = os.path.dirname(os.path.abspath(__file__))
OUT = os.path.join(os.path.dirname(HERE), "wp-plugin", "ice-detention", "assets", "share")
CHROME = "/Applications/Google Chrome.app/Contents/MacOS/Google Chrome"
SIZES = {"og": (1200, 630), "ig": (1080, 1350)}

os.makedirs(OUT, exist_ok=True)
for name, (w, h) in SIZES.items():
    dest = os.path.join(OUT, f"{name}.png")
    url = "file://" + os.path.join(HERE, "share-card.html") + f"?size={name}"
    subprocess.run([CHROME, "--headless=new", "--disable-gpu", "--hide-scrollbars",
                    "--allow-file-access-from-files", "--force-device-scale-factor=1",
                    f"--window-size={w},{h}", "--virtual-time-budget=15000",
                    f"--screenshot={dest}", url], check=True, capture_output=True, timeout=120)
    print(f"wrote {dest} ({os.path.getsize(dest) // 1024} KB)", file=sys.stderr)
