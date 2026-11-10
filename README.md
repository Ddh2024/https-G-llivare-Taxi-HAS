# Aurora Taxi Kiruna – website

A fast static website: HTML, CSS and plain JavaScript, with no framework, no database and no cookies. It can be hosted on Netlify, Cloudflare Pages, GitHub Pages or any Apache or Nginx server.

## What's on the site
- **3-step booking wizard** (Route → Time → Contact). Step 1 has a live route map that zooms to fit the trip, an approximate distance and time, and quick-pick buttons for KRN, Kiruna C, ICEHOTEL, Kiruna and Abisko. The finished request goes to you through **WhatsApp** or **e-mail**, and the site stores nothing.
- **Interactive region map**, drawn in-house with no Google Maps or tracking. It has 12 areas; tapping one filters the list of 28 hotels, sights and destinations.
- **Five destination landing pages** under `taxi/`, so the site can rank for these searches: Kiruna Airport, ICEHOTEL/Jukkasjärvi, Abisko/Riksgränsen, northern lights tours, and Nikkaluokta/Kebnekaise. Each one opens the booking form already filled in for that trip.
- **Three languages**: English, Swedish and German. The site picks one from the browser language or `?lang=sv` / `?lang=de`, and visitors can switch with the language picker.
- **Light and dark themes**: they follow the visitor's system setting, and the toggle cycles auto → light → dark. The hero always stays "night".
- **Live northern-lights Kp index** from NOAA.
- **Installable and offline-capable** (PWA). The call button keeps working with no signal, which matters in the mountains.
- **Modern browser features**, each with a fallback for older browsers: scroll-driven reveal animations, View Transitions when changing step, language or theme, a popover mobile menu, `light-dark()` colours, and an exclusive FAQ accordion that animates open.

## Editing
The HTML pages are **generated**. Don't edit `index.html` or `taxi/*/index.html` by hand.

| What | Where |
|---|---|
| Page layout, texts, landing-page content (EN/SV/DE) | `scripts/build.mjs`, then run `node scripts/build.mjs` |
| Phone, WhatsApp, e-mail, fixed prices | `js/config.js` |
| Places, map areas, road distances, popular routes | `js/places.js` |
| Swedish and German interface text | `js/i18n.js` |
| Design | `css/styles.css` |

**Fixed prices:** add them under `fixedFares` in `js/config.js`, for example `"krn>icehotel": 600`. Without one, the site shows "Price on booking".

**Distances:** trips to or from Kiruna use the `roadKm` values in `js/places.js`. Everything else is a rough estimate from coordinates, and the site always labels it "approx.".

**Releasing changes:** after changing any CSS or JS, bump `VERSION` in **both** `scripts/build.mjs` and `sw.js`, then rebuild. Browsers cache CSS and JS for a year, so a new version number is what makes visitors download the update.

## Security
- A strict **Content-Security-Policy** with no inline JavaScript, no `eval` and no third-party scripts. The only external request goes to NOAA, which you can switch off with `auroraWidget: false`.
- HSTS, `X-Frame-Options: DENY`, `nosniff`, Referrer-Policy, Permissions-Policy and COOP. These are set in `_headers` (Netlify/Cloudflare) and `.htaccess` (Apache); for Nginx, copy them into `add_header … always;` lines.
- **No backend and no personal data stored**, so there's no database to leak. With no cookies or trackers, the site needs no cookie banner.
- Booking input is cleaned and length-limited, with a hidden honeypot field and timing checks against bots.
- All dynamic text, the map included, is written with `textContent` and never `innerHTML`.
- The service worker caches only same-origin GET requests.

## Hero video
Put the clip at `assets/video/hero.mp4` (with an optional `hero.webm`): 1280×720, 8–15 seconds, no sound, under about 6 MB. Film your own driver in your own car, with their written consent. Visitors who have reduced motion or data-saver turned on see the animated sky instead.

```
ffmpeg -i raw.mov -vf "scale=1280:-2,fps=25" -an -c:v libx264 -crf 26 -preset slow -movflags +faststart assets/video/hero.mp4
ffmpeg -i raw.mov -vf "scale=1280:-2,fps=25" -an -c:v libvpx-vp9 -crf 36 -b:v 0 assets/video/hero.webm
```

## Run locally
```
node scripts/build.mjs        # regenerate pages
python3 -m http.server 8000   # open http://localhost:8000
```
The service worker only registers over HTTPS, so it's inactive on localhost.
