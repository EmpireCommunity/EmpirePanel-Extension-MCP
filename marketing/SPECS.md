# BuiltByBit image specs

BuiltByBit (builtbybit.com) returns HTTP 403 to automated fetches (wiki, help threads, forum), and web search found no
official page listing exact resource image sizes. Nothing below is verified by BuiltByBit documentation.

## CONFIRMED (via the pterodactyl.io marketplace API, which mirrors BuiltByBit)
Sources: https://marketplace.pterodactyl.io/v1/products/132971 and https://marketplace.pterodactyl.io/v1/products/131384
(`cover_image_url` presets: `cardr2` = 600x300 card, `fullr1` = full-size cover on the product page).
- Cover ratio is **2:1**: shown as a 600x300 card and up to 2000x1000 on the page (competitor listings uploaded 1280x640 and 2000x1000).
- Use `out/cover-2000x1000.png` (2000x1000) as the cover. `out/cover-card-preview-600x300.png` is a downscale check of how the card will look.
- The 1920x1080 slides (`slide-01..08.png`) are for inline images in the description, not the cover. `cover.png` (16:9) is kept as an extra.
- Icon size, max file size and formats are still unconfirmed (512x512 PNG is the safe default).

## Earlier (unconfirmed) notes
## What was found
- A BuiltByBit forum thread "Resources Cover" (https://builtbybit.com/threads/resources-cover.658507/) only appeared as a search
  snippet: a user is told a banner showing a black bar "was the incorrect size (should be 1024x350)". Community post, unofficial;
  could not be opened to confirm. Treat 1024x350 as a plausible resource banner ratio (about 2.93:1).
- "Resource Changes" (https://builtbybit.com/threads/resource-changes.691584/) is the staff announcement thread; not readable (403).
- Max file size and formats: not found.

## Assets produced to cover the uncertainty (check the upload form at publish time and pick what it asks for)
| Use | File (in `marketing/out/`) | Size |
|---|---|---|
| **Cover 2:1 (confirmed)** | `cover-2000x1000.png` | 2000x1000 |
| Card preview check | `cover-card-preview-600x300.png` | 600x300 |
| Extra 16:9 cover | `cover.png` | 1920x1080 |
| Wide banner (unconfirmed 1024x350) | `banner-1024x350.png`, `banner-2048x700.png` (2x) | 1024x350 / 2048x700 |
| Icon, rounded, transparent | `icon.png` | 512x512 |
| Icon, full-bleed square (if the site rounds it itself) | `icon-square.png` | 512x512 |
| Gallery / showroom | `slide-01.png` ... `slide-08.png` | 1920x1080 |

All PNGs are well under 1 MB each (largest about 850 KB). If the site wants a smaller icon (e.g. 256x256) or JPG, downscale with
Pillow/any editor; the artwork is vector-based and scales cleanly. Use the SVG sources in `marketing/src/` (`logo.svg`) if needed.
