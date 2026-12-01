# BuiltByBit image specs — status: NOT officially confirmed

BuiltByBit (builtbybit.com) returns HTTP 403 to automated fetches (wiki, help threads, forum), and web search found no
official page listing exact resource image sizes. Nothing below is verified by BuiltByBit documentation.

## What was found
- A BuiltByBit forum thread "Resources Cover" (https://builtbybit.com/threads/resources-cover.658507/) only appeared as a search
  snippet: a user is told a banner showing a black bar "was the incorrect size (should be 1024x350)". Community post, unofficial;
  could not be opened to confirm. Treat 1024x350 as a plausible resource banner ratio (about 2.93:1).
- "Resource Changes" (https://builtbybit.com/threads/resource-changes.691584/) is the staff announcement thread; not readable (403).
- Max file size and formats: not found.

## Assets produced to cover the uncertainty (check the upload form at publish time and pick what it asks for)
| Use | File (in `marketing/out/`) | Size |
|---|---|---|
| Cover / thumbnail 16:9 (safe default) | `cover.png` | 1920x1080 |
| Wide banner (unconfirmed 1024x350) | `banner-1024x350.png`, `banner-2048x700.png` (2x) | 1024x350 / 2048x700 |
| Icon, rounded, transparent | `icon.png` | 512x512 |
| Icon, full-bleed square (if the site rounds it itself) | `icon-square.png` | 512x512 |
| Gallery / showroom | `slide-01.png` ... `slide-08.png` | 1920x1080 |

All PNGs are well under 1 MB each (largest about 850 KB). If the site wants a smaller icon (e.g. 256x256) or JPG, downscale with
Pillow/any editor; the artwork is vector-based and scales cleanly. Use the SVG sources in `marketing/src/` (`logo.svg`) if needed.
