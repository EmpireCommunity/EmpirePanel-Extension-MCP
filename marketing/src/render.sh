#!/bin/bash
# usage: render.sh name W H [scale] [outname]
D="$(cd "$(dirname "$0")/.." && pwd -W)"
"/c/Program Files/Google/Chrome/Application/chrome.exe" --headless=new --disable-gpu --hide-scrollbars --force-device-scale-factor=${4:-1} --window-size=$2,$3 --user-data-dir="C:\Users\Leonn\AppData\Local\Temp\claude\4df870c414aaa491\c56e763b-3472-4f62-a835-6ca15938997c\scratchpad\chrome-prof" --screenshot="$D/out/${5:-$1}.png" "file:///$D/src/$1.html" 2>&1 | grep -i "written"
