// Generates index.html, the destination landing pages under taxi/ and sitemap.xml.
// Run: node scripts/build.mjs   (no dependencies)
import { writeFileSync, mkdirSync, readFileSync } from "node:fs";
import vm from "node:vm";
import { dirname, join } from "node:path";
import { fileURLToPath } from "node:url";

const ROOT = join(dirname(fileURLToPath(import.meta.url)), "..");
const SITE = "https://www.taxi-aurora-in-kiruna.com";
const PHONE = "+46736726563";
const PHONE_TXT = "+46 73 672 65 63";
const WA = "https://wa.me/46736726563";
const EMAIL = "booking@aurorataxi.se";
const VERSION = "2027.2";

const esc = (s) => String(s).replace(/&/g, "&amp;").replace(/</g, "&lt;").replace(/>/g, "&gt;").replace(/"/g, "&quot;");

// Text in three languages. English is shown first; JS swaps blocks by language.
const tri = (o, tag = "span", cls = "") =>
  ["en", "sv", "de"].map((l) => `<${tag}${cls ? ` class="${cls}"` : ""} data-lang-block="${l}"${l === "en" ? "" : " hidden"}>${o[l]}</${tag}>`).join("");

const icon = {
  phone: `<svg class="i" viewBox="0 0 24 24" aria-hidden="true"><path d="M6.6 10.8a15.1 15.1 0 006.6 6.6l2.2-2.2a1 1 0 011-.25 11.4 11.4 0 003.6.57 1 1 0 011 1V20a1 1 0 01-1 1A17 17 0 013 4a1 1 0 011-1h3.5a1 1 0 011 1c0 1.25.2 2.45.57 3.57a1 1 0 01-.25 1z"/></svg>`,
  wa: `<svg class="i" viewBox="0 0 24 24" aria-hidden="true"><path d="M12 2a10 10 0 00-8.6 15.1L2 22l5-1.3A10 10 0 1012 2zm0 18.2a8.2 8.2 0 01-4.2-1.2l-.3-.2-3 .8.8-2.9-.2-.3A8.2 8.2 0 1112 20.2zm4.5-6.1c-.25-.12-1.47-.72-1.7-.8s-.39-.12-.56.12-.64.8-.78.97-.29.18-.54.06a6.7 6.7 0 01-3.3-2.9c-.25-.43.25-.4.71-1.33a.45.45 0 000-.42c-.06-.12-.56-1.34-.76-1.84s-.4-.42-.56-.43h-.48a.92.92 0 00-.67.31 2.8 2.8 0 00-.87 2.08 4.9 4.9 0 001 2.6 11.2 11.2 0 004.3 3.8c1.6.69 2.2.75 3 .63a2.55 2.55 0 001.68-1.18 2.1 2.1 0 00.14-1.18c-.06-.1-.23-.16-.48-.28z"/></svg>`,
  cal: `<svg class="i" viewBox="0 0 24 24" aria-hidden="true"><path d="M7 2v2H5a2 2 0 00-2 2v14a2 2 0 002 2h14a2 2 0 002-2V6a2 2 0 00-2-2h-2V2h-2v2H9V2zM5 9h14v11H5z"/></svg>`,
  menu: `<svg class="i" viewBox="0 0 24 24" aria-hidden="true"><path d="M3 6h18v2H3zm0 5h18v2H3zm0 5h18v2H3z"/></svg>`,
  plane: `<svg viewBox="0 0 24 24" aria-hidden="true"><path d="M21 16v-2l-8-5V3.5a1.5 1.5 0 00-3 0V9l-8 5v2l8-2.5V19l-2 1.5V22l3.5-1 3.5 1v-1.5L13 19v-5.5z"/></svg>`,
  train: `<svg viewBox="0 0 24 24" aria-hidden="true"><path d="M12 2c-4 0-8 .5-8 4v9.5A3.5 3.5 0 007.5 19L6 20.5v.5h2l2-2h4l2 2h2v-.5L16.5 19a3.5 3.5 0 003.5-3.5V6c0-3.5-4-4-8-4zM7.5 17a1.5 1.5 0 110-3 1.5 1.5 0 010 3zm3.5-7H6V6h5zm2 0V6h5v4zm3.5 7a1.5 1.5 0 110-3 1.5 1.5 0 010 3z"/></svg>`,
  aurora: `<svg viewBox="0 0 24 24" aria-hidden="true"><path d="M2 20l7-12 4 6 3-4 6 10z"/><path d="M3 6c5-4 12-4 18 0" fill="none" stroke="currentColor" stroke-width="1.6"/></svg>`,
  ice: `<svg viewBox="0 0 24 24" aria-hidden="true"><path d="M11 2h2v4.3l3-1.8 1 1.7-4 2.4v2.2l1.9-1.1 3.7-2.2 1 1.7-3.7 2.2L18 12l1.9 1.1 3.7 2.2-1 1.7-3.7-2.2-1.9-1.1L13 13.4v2.2l4 2.4-1 1.7-3-1.8V22h-2v-4.1l-3 1.8-1-1.7 4-2.4v-2.2l-1.9 1.1-3.7 2.2-1-1.7L8 12 4.4 9.6l1-1.7 3.7 2.2L11 11.2V9L7 6.6l1-1.7 3 1.8z"/></svg>`,
  truck: `<svg viewBox="0 0 24 24" aria-hidden="true"><path d="M3 7h11v9H3zM14 10h4l3 3v3h-7zM6.5 19a1.5 1.5 0 110-3 1.5 1.5 0 010 3zm11 0a1.5 1.5 0 110-3 1.5 1.5 0 010 3z"/></svg>`,
  case: `<svg viewBox="0 0 24 24" aria-hidden="true"><path d="M10 3h4a2 2 0 012 2v2h4a2 2 0 012 2v10a2 2 0 01-2 2H4a2 2 0 01-2-2V9a2 2 0 012-2h4V5a2 2 0 012-2zm0 4h4V5h-4z"/></svg>`,
};

// ---------------------------------------------------------------- landing pages
const GUIDES = [
  {
    slug: "kiruna-airport",
    to: "krn", from: null, swap: true,
    km: "≈ 10 km", min: "15–20 min",
    title: "Taxi Kiruna Airport (KRN) – transfers 24/7 | Aurora Taxi",
    desc: "Taxi from Kiruna Airport to Kiruna, ICEHOTEL, Abisko and the whole region. Book in 1 minute via WhatsApp or call +46 73 672 65 63.",
    h1: { en: "Taxi from Kiruna Airport", sv: "Taxi från Kiruna flygplats", de: "Taxi vom Flughafen Kiruna" },
    intro: {
      en: "Kiruna Airport (KRN) lies about 10 km east of the city centre and roughly 15 km from ICEHOTEL in Jukkasjärvi. Book ahead with your flight number and your taxi is planned around your arrival — even late at night.",
      sv: "Kiruna flygplats (KRN) ligger ungefär 10 km öster om centrum och cirka 15 km från ICEHOTEL i Jukkasjärvi. Boka i förväg med ditt flygnummer så planeras taxin efter din ankomst — även sent på natten.",
      de: "Der Flughafen Kiruna (KRN) liegt etwa 10 km östlich des Zentrums und rund 15 km vom ICEHOTEL in Jukkasjärvi entfernt. Buchen Sie vorab mit Ihrer Flugnummer – Ihr Taxi wird auf Ihre Ankunft abgestimmt, auch spät in der Nacht.",
    },
    points: {
      en: ["Flight number = we plan around delays", "Room for skis, prams and big suitcases", "Minivan for groups up to 8", "Price confirmed before the ride"],
      sv: ["Flygnummer = vi planerar efter förseningar", "Plats för skidor, barnvagn och stora väskor", "Minibuss för grupper upp till 8", "Pris bekräftas före resan"],
      de: ["Flugnummer = wir planen Verspätungen ein", "Platz für Ski, Kinderwagen und große Koffer", "Kleinbus für Gruppen bis 8 Personen", "Preis vor der Fahrt bestätigt"],
    },
  },
  {
    slug: "icehotel-jukkasjarvi",
    to: "icehotel", from: "krn",
    km: "≈ 17 km", min: "20–25 min",
    title: "Taxi to ICEHOTEL Jukkasjärvi – from Kiruna & the airport | Aurora Taxi",
    desc: "Taxi to ICEHOTEL in Jukkasjärvi from Kiruna Airport, Kiruna C or your hotel, day and night. Book via WhatsApp or call +46 73 672 65 63.",
    h1: { en: "Taxi to ICEHOTEL, Jukkasjärvi", sv: "Taxi till ICEHOTEL, Jukkasjärvi", de: "Taxi zum ICEHOTEL, Jukkasjärvi" },
    intro: {
      en: "ICEHOTEL lies in the village of Jukkasjärvi on the Torne River, about 17 km from Kiruna and a short drive from the airport. We drive guests there directly from their flight or train — and back into town for dinner.",
      sv: "ICEHOTEL ligger i Jukkasjärvi vid Torneälven, cirka 17 km från Kiruna och en kort resa från flygplatsen. Vi kör gäster direkt från flyget eller tåget — och tillbaka in till stan för middag.",
      de: "Das ICEHOTEL liegt im Dorf Jukkasjärvi am Fluss Torne, etwa 17 km von Kiruna und nur eine kurze Fahrt vom Flughafen entfernt. Wir bringen Gäste direkt vom Flug oder Zug dorthin – und abends zurück in die Stadt zum Essen.",
    },
    points: {
      en: ["Direct from Kiruna Airport or Kiruna C", "Evening rides between Jukkasjärvi and Kiruna", "Jukkasjärvi Church and Nutti Sámi Siida nearby", "Groups up to 8 with luggage"],
      sv: ["Direkt från Kiruna flygplats eller Kiruna C", "Kvällsresor mellan Jukkasjärvi och Kiruna", "Jukkasjärvi kyrka och Nutti Sámi Siida i närheten", "Grupper upp till 8 med bagage"],
      de: ["Direkt vom Flughafen Kiruna oder Bahnhof Kiruna C", "Abendfahrten zwischen Jukkasjärvi und Kiruna", "Kirche Jukkasjärvi und Nutti Sámi Siida in der Nähe", "Gruppen bis 8 Personen mit Gepäck"],
    },
  },
  {
    slug: "abisko",
    to: "stf-abisko", from: "krn",
    km: "≈ 95 km", min: "≈ 1 h 20 min",
    title: "Taxi Kiruna – Abisko, Björkliden & Riksgränsen | Aurora Taxi",
    desc: "Taxi from Kiruna or Kiruna Airport to Abisko, Aurora Sky Station, Björkliden, Riksgränsen and Narvik. Door to door, skis welcome. Call +46 73 672 65 63.",
    h1: { en: "Taxi to Abisko & Riksgränsen", sv: "Taxi till Abisko & Riksgränsen", de: "Taxi nach Abisko & Riksgränsen" },
    intro: {
      en: "Abisko is about 95 km from Kiruna along the E10, past Lake Torneträsk — roughly 1 h 20 min by car. We drive door to door from the airport or your hotel to Abisko National Park, Aurora Sky Station, Björkliden, Riksgränsen and on to Narvik in Norway.",
      sv: "Abisko ligger cirka 95 km från Kiruna längs E10, förbi Torneträsk — ungefär 1 h 20 min med bil. Vi kör dörr till dörr från flygplatsen eller hotellet till Abisko nationalpark, Aurora Sky Station, Björkliden, Riksgränsen och vidare till Narvik i Norge.",
      de: "Abisko liegt etwa 95 km von Kiruna entfernt an der E10, vorbei am See Torneträsk – rund 1 Std. 20 Min. mit dem Auto. Wir fahren von Tür zu Tür vom Flughafen oder Hotel zum Abisko-Nationalpark, zur Aurora Sky Station, nach Björkliden, Riksgränsen und weiter nach Narvik in Norwegen.",
    },
    points: {
      en: ["Door to door, no transfers", "Skis, hiking and camera gear welcome", "Fixed price on request for long trips", "Continue to Narvik (Norway)"],
      sv: ["Dörr till dörr, inga byten", "Skidor, vandrings- och kamerautrustning välkommen", "Fast pris på förfrågan för långa resor", "Vidare till Narvik (Norge)"],
      de: ["Von Tür zu Tür, ohne Umsteigen", "Ski, Wander- und Kameraausrüstung willkommen", "Festpreis auf Anfrage für lange Fahrten", "Weiter nach Narvik (Norwegen)"],
    },
  },
  {
    slug: "northern-lights-tour",
    to: "abisko-np", from: "kiruna-centre",
    km: "", min: "",
    title: "Northern lights tour by private taxi – Kiruna | Aurora Taxi",
    desc: "Private northern lights tour from your hotel in Kiruna: we drive away from the city lights to darker skies and wait with you in a warm car. Book via WhatsApp.",
    h1: { en: "Northern lights by private taxi", sv: "Norrsken med privat taxi", de: "Nordlichter mit dem Privattaxi" },
    intro: {
      en: "Kiruna lies under the auroral oval, so on a clear, dark night between September and March the chances are good. We pick you up at your hotel, drive away from the city lights and wait with you in a warm car for as long as you like. Nature decides — the northern lights can never be guaranteed.",
      sv: "Kiruna ligger under norrskensovalen, så en klar och mörk natt mellan september och mars är chansen god. Vi hämtar dig på hotellet, kör bort från stadens ljus och väntar med dig i en varm bil så länge du vill. Naturen bestämmer — norrsken kan aldrig garanteras.",
      de: "Kiruna liegt unter dem Polarlichtoval – in klaren, dunklen Nächten zwischen September und März stehen die Chancen gut. Wir holen Sie im Hotel ab, fahren weg von den Lichtern der Stadt und warten mit Ihnen im warmen Auto, so lange Sie möchten. Die Natur entscheidet – Nordlichter lassen sich nie garantieren.",
    },
    points: {
      en: ["Private car just for your group", "Pick-up at your hotel or cabin", "We check forecast and cloud cover with you", "Warm car to wait in between shows"],
      sv: ["Privat bil bara för ert sällskap", "Upphämtning vid hotell eller stuga", "Vi kollar prognos och molntäcke med dig", "Varm bil att vänta i mellan visningarna"],
      de: ["Privates Auto nur für Ihre Gruppe", "Abholung am Hotel oder an der Hütte", "Wir prüfen Vorhersage und Bewölkung mit Ihnen", "Warmes Auto zum Warten zwischendurch"],
    },
  },
  {
    slug: "nikkaluokta-kebnekaise",
    to: "nikkaluokta", from: "kiruna-c",
    km: "≈ 66 km", min: "≈ 1 h",
    title: "Taxi Kiruna – Nikkaluokta (Kebnekaise trailhead) | Aurora Taxi",
    desc: "Taxi from Kiruna, Kiruna C or the airport to Nikkaluokta, the trailhead for Kebnekaise. Early departures and pick-up when you return. Call +46 73 672 65 63.",
    h1: { en: "Taxi to Nikkaluokta & Kebnekaise", sv: "Taxi till Nikkaluokta & Kebnekaise", de: "Taxi nach Nikkaluokta & Kebnekaise" },
    intro: {
      en: "Nikkaluokta is the end of the road, about 66 km west of Kiruna and the starting point for the trail to Kebnekaise, Sweden's highest mountain. We drive hikers straight from the airport or the train and pick you up again when you come back down.",
      sv: "Nikkaluokta är vägens slut, cirka 66 km väster om Kiruna och startpunkt för leden till Kebnekaise, Sveriges högsta fjäll. Vi kör vandrare direkt från flyget eller tåget och hämtar er igen när ni kommer ner.",
      de: "Nikkaluokta liegt am Ende der Straße, etwa 66 km westlich von Kiruna, und ist Ausgangspunkt für den Weg zum Kebnekaise, Schwedens höchstem Berg. Wir bringen Wanderer direkt vom Flughafen oder Zug dorthin und holen Sie bei Ihrer Rückkehr wieder ab.",
    },
    points: {
      en: ["Early-morning departures", "Pick-up booked for your return", "Plenty of room for backpacks", "Direct from airport or Kiruna C"],
      sv: ["Avgångar tidigt på morgonen", "Upphämtning bokad till er hemresa", "Gott om plats för ryggsäckar", "Direkt från flygplatsen eller Kiruna C"],
      de: ["Abfahrten am frühen Morgen", "Abholung für die Rückkehr gebucht", "Viel Platz für Rucksäcke", "Direkt vom Flughafen oder Kiruna C"],
    },
  },
];

// ---------------------------------------------------------------- shared partials
const csp = "default-src 'self'; script-src 'self'; style-src 'self'; img-src 'self' data:; media-src 'self'; font-src 'self'; connect-src 'self' https://services.swpc.noaa.gov; worker-src 'self'; manifest-src 'self'; object-src 'none'; base-uri 'self'; form-action 'self'; upgrade-insecure-requests";

function head({ r, url, title, desc, jsonld, hreflang }) {
  return `<!doctype html>
<html lang="en">
<head>
  <meta charset="utf-8">
  <meta name="viewport" content="width=device-width, initial-scale=1, viewport-fit=cover">
  <meta http-equiv="Content-Security-Policy" content="${csp}">
  <meta name="referrer" content="strict-origin-when-cross-origin">
  <meta name="color-scheme" content="dark light">
  <title>${esc(title)}</title>
  <meta name="description" content="${esc(desc)}">
  <meta name="theme-color" content="#070b16">
  <link rel="canonical" href="${url}">${hreflang ? `
  <link rel="alternate" hreflang="en" href="${url}">
  <link rel="alternate" hreflang="sv" href="${url}?lang=sv">
  <link rel="alternate" hreflang="de" href="${url}?lang=de">
  <link rel="alternate" hreflang="x-default" href="${url}">` : ""}
  <link rel="icon" href="${r}assets/icon.svg" type="image/svg+xml">
  <link rel="manifest" href="${r}site.webmanifest">
  <meta property="og:type" content="website">
  <meta property="og:title" content="${esc(title)}">
  <meta property="og:description" content="${esc(desc)}">
  <meta property="og:image" content="${SITE}/assets/img/van-icehotel.jpg">
  <meta property="og:url" content="${url}">
  <link rel="preload" href="${r}css/styles.css?v=${VERSION}" as="style">
  <link rel="stylesheet" href="${r}css/styles.css?v=${VERSION}">
  <script type="application/ld+json">${JSON.stringify(jsonld)}</script>
</head>`;
}

const provider = {
  "@type": "LocalBusiness",
  "@id": `${SITE}/#business`,
  name: "Aurora Taxi Kiruna",
  telephone: PHONE,
  email: EMAIL,
  image: `${SITE}/assets/img/van-icehotel.jpg`,
  address: { "@type": "PostalAddress", streetAddress: "Kyrkogatan 21a", postalCode: "981 42", addressLocality: "Kiruna", addressCountry: "SE" },
  geo: { "@type": "GeoCoordinates", latitude: 67.852, longitude: 20.29 },
  openingHoursSpecification: { "@type": "OpeningHoursSpecification", dayOfWeek: ["Monday", "Tuesday", "Wednesday", "Thursday", "Friday", "Saturday", "Sunday"], opens: "00:00", closes: "23:59" },
  aggregateRating: { "@type": "AggregateRating", ratingValue: "4.9", reviewCount: "32" },
};

function header(r, home) {
  const h = home ? "" : `${r}`;
  return `
  <a class="skip" href="#booking" data-i18n="skip">Skip to booking</a>
  <div class="banner" id="banner" role="status" hidden></div>
  <header class="nav" id="top">
    <div class="wrap nav__inner">
      <a class="brand" href="${r}" aria-label="Aurora Taxi Kiruna – home">
        <svg class="brand__mark" viewBox="0 0 64 40" aria-hidden="true">
          <defs><linearGradient id="aur" x1="0" x2="1"><stop offset="0" stop-color="#3ef2b0" stop-opacity=".15"/><stop offset=".55" stop-color="#3ef2b0"/><stop offset="1" stop-color="#36c6e0"/></linearGradient></defs>
          <path d="M8 14c10-9 26-11 40-4-12-2-24 0-34 7z" fill="url(#aur)"/>
          <path d="M52 3l1.3 3.2L56.5 7.5 53.3 8.8 52 12l-1.3-3.2L47.5 7.5l3.2-1.3z" fill="#f2b632"/>
          <path class="brand__mtn" d="M2 36l14-14 7 6 9-11 9 9 6-5 15 15" fill="none" stroke-width="2.4" stroke-linejoin="round" stroke-linecap="round"/>
        </svg>
        <span class="brand__text"><b>AURORA</b><small>TAXI · KIRUNA</small></span>
      </a>
      <nav class="nav__links" aria-label="Main">
        <a href="${h}#services" data-i18n="nav.services">Services</a>
        <a href="${h}#map" data-i18n="nav.places">Destinations</a>
        <a href="${h}#guides" data-i18n="nav.guides">Guides</a>
        <a href="${h}#faq" data-i18n="nav.faq">FAQ</a>
        <a href="${h}#contact" data-i18n="nav.contact">Contact</a>
      </nav>
      <div class="nav__actions">
        <label class="sr" for="lang">Language</label>
        <select id="lang" class="pill pill--select">
          <option value="en">EN</option><option value="sv">SV</option><option value="de">DE</option>
        </select>
        <button class="pill pill--icon" type="button" id="themeToggle" aria-label="Theme: auto"><span class="theme-ico" aria-hidden="true"></span></button>
        <a class="btn btn--gold btn--sm hide-md" href="tel:${PHONE}">${icon.phone}<span>${PHONE_TXT}</span></a>
        <button class="pill pill--icon show-md" type="button" popovertarget="menu" aria-label="Menu">${icon.menu}</button>
      </div>
    </div>
  </header>
  <div id="menu" class="menu" popover>
    <nav aria-label="Mobile">
      <a href="${h}#booking" data-i18n="cta.book">Book your ride</a>
      <a href="${h}#services" data-i18n="nav.services">Services</a>
      <a href="${h}#map" data-i18n="nav.places">Destinations</a>
      <a href="${h}#guides" data-i18n="nav.guides">Guides</a>
      <a href="${h}#faq" data-i18n="nav.faq">FAQ</a>
      <a href="${h}#contact" data-i18n="nav.contact">Contact</a>
    </nav>
    <a class="btn btn--gold btn--block" href="tel:${PHONE}">${icon.phone} ${PHONE_TXT}</a>
    <button class="btn btn--ghost btn--block" type="button" popovertarget="menu" popovertargetaction="hide" data-i18n="menu.close">Close</button>
  </div>`;
}

function bookingForm({ to = "", from = "" } = {}) {
  return `
        <form class="card book" id="booking" novalidate autocomplete="on" aria-labelledby="booking-title" data-default-to="${to}" data-default-from="${from}">
          <div class="book__head">
            <h2 id="booking-title" data-i18n="bk.title">Book a taxi</h2>
            <ol class="steps" aria-label="Progress">
              <li class="is-on" aria-current="step"><span>1</span> <b data-i18n="bk.s1">Route</b></li>
              <li><span>2</span> <b data-i18n="bk.s2">Time</b></li>
              <li><span>3</span> <b data-i18n="bk.s3">Contact</b></li>
            </ol>
          </div>

          <fieldset class="step" data-step="1">
            <legend class="sr" data-i18n="bk.s1">Route</legend>
            <div class="field field--route">
              <label for="from" data-i18n="bk.from">Pick-up</label>
              <input id="from" name="from" list="placeList" maxlength="120" placeholder="Kiruna Airport (KRN)" data-i18n-ph="bk.fromPh" autocomplete="off">
              <button type="button" class="swap" id="swap" aria-label="Swap pick-up and destination">⇅</button>
            </div>
            <div class="field">
              <label for="to" data-i18n="bk.to">Destination</label>
              <input id="to" name="to" list="placeList" maxlength="120" placeholder="Hotel, address or place" data-i18n-ph="bk.toPh" autocomplete="off">
            </div>
            <datalist id="placeList"></datalist>
            <div class="quick" id="quick" aria-label="Quick picks">
              <button type="button" class="chip" data-place="krn">✈ KRN</button>
              <button type="button" class="chip" data-place="kiruna-c">🚆 Kiruna C</button>
              <button type="button" class="chip" data-place="icehotel">❄ ICEHOTEL</button>
              <button type="button" class="chip" data-place="kiruna-centre">🏙 Kiruna</button>
              <button type="button" class="chip" data-place="stf-abisko">⛰ Abisko</button>
            </div>
            <figure class="book__map">
              <svg id="routeMap" class="map map--mini" role="img" aria-label="Route preview"></svg>
              <figcaption class="estimate" id="estimate" aria-live="polite" data-i18n="bk.mapHint">Choose pick-up and destination</figcaption>
            </figure>
          </fieldset>

          <fieldset class="step" data-step="2" hidden>
            <legend class="sr" data-i18n="bk.s2">Time</legend>
            <div class="seg" role="radiogroup" aria-label="When">
              <label><input type="radio" name="when" value="later" checked> <span data-i18n="bk.later">Schedule</span></label>
              <label><input type="radio" name="when" value="now"> <span data-i18n="bk.now">As soon as possible</span></label>
            </div>
            <div class="row" id="whenRow">
              <div class="field"><label for="date" data-i18n="bk.date">Date</label><input id="date" name="date" type="date"></div>
              <div class="field"><label for="time" data-i18n="bk.time">Time</label><input id="time" name="time" type="time"></div>
            </div>
            <div class="row">
              <div class="field"><label for="pax" data-i18n="bk.pax">Passengers</label><select id="pax" name="pax"></select></div>
              <div class="field"><label for="bags" data-i18n="bk.bags">Suitcases</label><select id="bags" name="bags"></select></div>
            </div>
            <div class="field">
              <label for="ref" data-i18n="bk.ref">Flight / train number (optional)</label>
              <input id="ref" name="ref" maxlength="20" placeholder="SK1046" autocomplete="off">
            </div>
            <div class="checks">
              <label><input type="checkbox" name="extra" value="child-seat"> <span data-i18n="bk.child">Child seat</span></label>
              <label><input type="checkbox" name="extra" value="skis"> <span data-i18n="bk.skis">Skis / sports gear</span></label>
              <label><input type="checkbox" name="extra" value="return"> <span data-i18n="bk.return">Return trip</span></label>
              <label><input type="checkbox" name="extra" value="invoice"> <span data-i18n="bk.invoice">Company invoice</span></label>
            </div>
          </fieldset>

          <fieldset class="step" data-step="3" hidden>
            <legend class="sr" data-i18n="bk.s3">Contact</legend>
            <div class="row">
              <div class="field"><label for="name" data-i18n="bk.name">Your name</label><input id="name" name="name" maxlength="60" autocomplete="name"></div>
              <div class="field"><label for="phone" data-i18n="bk.phone">Mobile number</label><input id="phone" name="phone" type="tel" maxlength="20" autocomplete="tel" inputmode="tel" placeholder="+46…"></div>
            </div>
            <div class="field">
              <label for="note" data-i18n="bk.note">Message to the driver (optional)</label>
              <textarea id="note" name="note" rows="2" maxlength="400"></textarea>
            </div>
            <div class="field coupon" id="couponRow" hidden>
              <label for="coupon" data-i18n="bk.coupon">Coupon code (optional)</label>
              <div class="coupon__row"><input id="coupon" name="coupon" maxlength="32" autocomplete="off" autocapitalize="characters" spellcheck="false"><button type="button" class="btn btn--ghost" id="applyCoupon" data-i18n="bk.apply">Apply</button></div>
              <p class="coupon__msg" id="couponMsg" aria-live="polite"></p>
            </div>
            <dl class="summary" id="summary"></dl>
          </fieldset>

          <div class="hp" aria-hidden="true"><label for="website">Website</label><input id="website" name="website" tabindex="-1" autocomplete="off"></div>
          <p class="form-error" id="formError" role="alert" hidden></p>

          <div class="book__nav">
            <button type="button" class="btn btn--ghost" id="back" hidden data-i18n="bk.back">Back</button>
            <button type="submit" class="btn btn--gold" id="next" data-i18n="bk.next">Continue</button>
            <button type="submit" class="btn btn--wa" id="sendWa" value="whatsapp" hidden>${icon.wa}<span data-i18n="bk.sendWa">Book via WhatsApp</span></button>
            <button type="submit" class="btn btn--ghost" id="sendMail" value="email" hidden data-i18n="bk.sendMail">Send by e-mail</button>
          </div>
          <p class="fine" data-i18n="bk.fine">Your request opens in WhatsApp or your e-mail app — nothing is stored on this website. We confirm price and pick-up by reply.</p>
        </form>`;
}

const sky = `
      <div class="sky" aria-hidden="true">
        <span class="aurora a1"></span><span class="aurora a2"></span><span class="aurora a3"></span><span class="stars"></span>
      </div>`;

function guideCards(r, except) {
  return GUIDES.filter((g) => g.slug !== except).map((g) => `
          <a class="guide reveal" href="${r}taxi/${g.slug}/">
            <span class="guide__t">${tri(g.h1)}</span>
            ${g.km ? `<span class="guide__m">${g.km} · ${g.min}</span>` : `<span class="guide__m" data-i18n="guide.tour">Private tour</span>`}
            <span class="guide__go" aria-hidden="true">→</span>
          </a>`).join("");
}

function contactBlock() {
  return `
    <section class="section section--alt" id="contact" aria-labelledby="contact-title">
      <div class="wrap contact">
        <div class="reveal">
          <h2 id="contact-title" data-i18n="contact.title">Call us day and night</h2>
          <p class="lead" data-i18n="contact.sub">Fastest way to a taxi: call or send a WhatsApp message.</p>
          <ul class="contact__list">
            <li><span data-i18n="contact.phone">Phone</span><a href="tel:${PHONE}">${PHONE_TXT}</a></li>
            <li><span>WhatsApp</span><a href="${WA}" target="_blank" rel="noopener noreferrer">${PHONE_TXT}</a></li>
            <li><span data-i18n="contact.email">E-mail</span><a href="mailto:${EMAIL}">${EMAIL}</a></li>
            <li><span data-i18n="contact.addr">Address</span><a href="https://www.google.com/maps/search/?api=1&amp;query=Aurora+Taxi+Kiruna+Kyrkogatan+21a" target="_blank" rel="noopener noreferrer">Kyrkogatan 21a, 981 42 Kiruna</a></li>
          </ul>
        </div>
        <div class="contact__big card reveal">
          <span class="eyebrow"><span class="dot"></span> <span data-i18n="contact.open">Open 24/7</span></span>
          <a class="contact__phone" href="tel:${PHONE}">${PHONE_TXT}</a>
          <div class="cta-row">
            <a class="btn btn--gold" href="tel:${PHONE}">${icon.phone}<span data-i18n="cta.callNow">Call now</span></a>
            <a class="btn btn--wa" href="${WA}" target="_blank" rel="noopener noreferrer">${icon.wa}WhatsApp</a>
          </div>
        </div>
      </div>
    </section>`;
}

function footer(r) {
  return `
  <footer class="footer">
    <div class="wrap footer__inner">
      <div>
        <p class="footer__brand">Aurora Taxi Kiruna</p>
        <p>Kyrkogatan 21a, 981 42 Kiruna · <a href="tel:${PHONE}">${PHONE_TXT}</a></p>
      </div>
      <nav aria-label="Guides" class="footer__links">
        ${GUIDES.map((g) => `<a href="${r}taxi/${g.slug}/">${tri(g.h1)}</a>`).join("\n        ")}
      </nav>
      <div>
        <p data-i18n="footer.privacy">No cookies. No tracking.</p>
        <p>© <span id="year">2027</span> Aurora Taxi Kiruna</p>
      </div>
    </div>
  </footer>

  <nav class="dock" aria-label="Quick actions">
    <a href="tel:${PHONE}">${icon.phone}<span data-i18n="cta.call">Call</span></a>
    <a href="${WA}" target="_blank" rel="noopener noreferrer" class="dock__wa">${icon.wa}<span>WhatsApp</span></a>
    <a href="#booking" class="dock__main">${icon.cal}<span data-i18n="cta.bookShort">Book</span></a>
  </nav>

  <div class="toast" id="toast" popover="manual" role="status"></div>

  <script src="${r}js/config.js?v=${VERSION}" defer></script>
  <script src="${r}js/places.js?v=${VERSION}" defer></script>
  <script src="${r}js/i18n.js?v=${VERSION}" defer></script>
  <script src="${r}js/map.js?v=${VERSION}" defer></script>
  <script src="${r}js/main.js?v=${VERSION}" defer></script>
</body>
</html>
`;
}

// ---------------------------------------------------------------- home page
function homePage() {
  const r = "./";
  const jsonld = {
    "@context": "https://schema.org",
    "@graph": [
      { ...provider, "@type": ["LocalBusiness", "TaxiService"], url: `${SITE}/`, areaServed: ["Kiruna", "Jukkasjärvi", "Abisko", "Björkliden", "Riksgränsen", "Nikkaluokta", "Gällivare", "Swedish Lapland"] },
    ],
  };
  return `${head({ r, url: `${SITE}/`, title: "Aurora Taxi Kiruna – Taxi in Kiruna & Swedish Lapland, 24/7", desc: "Taxi in Kiruna 24/7: airport transfers, Kiruna C, ICEHOTEL Jukkasjärvi, Abisko, northern lights tours and corporate travel. Book online, via WhatsApp or call +46 73 672 65 63.", jsonld, hreflang: true })}
<body data-page="home">${header(r, true)}

  <main>
    <section class="hero" aria-labelledby="hero-title">${sky}
      <!-- Hero clip: add assets/video/hero.mp4 (+ optional hero.webm). See README. -->
      <video class="hero__video" id="heroVideo" muted loop playsinline preload="none" aria-hidden="true" data-src-mp4="assets/video/hero.mp4" data-src-webm="assets/video/hero.webm"></video>
      <div class="hero__shade" aria-hidden="true"></div>

      <div class="wrap hero__grid">
        <div class="hero__copy">
          <p class="eyebrow"><span class="dot"></span> <span data-i18n="hero.eyebrow">Open 24/7 · Kiruna & Swedish Lapland</span></p>
          <h1 id="hero-title"><span data-i18n="hero.t1">Your safe ride,</span> <em data-i18n="hero.t2">all year round.</em></h1>
          <p class="lead" data-i18n="hero.lead">From Kiruna Airport to the ICEHOTEL, from the train to your cabin in Abisko — local drivers who know every road under the northern lights.</p>
          <div class="cta-row">
            <a class="btn btn--gold" href="tel:${PHONE}">${icon.phone}<span data-i18n="cta.callNow">Call now</span></a>
            <a class="btn btn--wa" href="${WA}" target="_blank" rel="noopener noreferrer">${icon.wa}WhatsApp</a>
          </div>
          <ul class="stats" aria-label="Highlights">
            <li><b>4.9★</b><span data-i18n="trust.reviews">32 Google reviews</span></li>
            <li><b>24/7</b><span data-i18n="trust.always">day & night</span></li>
            <li><b>1–8</b><span data-i18n="trust.seats">passengers</span></li>
          </ul>
        </div>
${bookingForm()}
      </div>
    </section>

    <section class="section" id="services" aria-labelledby="services-title">
      <div class="wrap">
        <div class="section__head reveal">
          <p class="kicker" data-i18n="svc.kicker">Services</p>
          <h2 id="services-title" data-i18n="svc.title">One local taxi for every trip</h2>
        </div>
        <div class="bento">
          <article class="tile tile--photo tile--xl reveal">
            <picture>
              <source srcset="assets/img/van-icehotel.webp" type="image/webp">
              <img src="assets/img/van-icehotel.jpg" width="1440" height="1065" loading="lazy" decoding="async" alt="Black Aurora Taxi minivan in the snow at ICEHOTEL, Jukkasjärvi">
            </picture>
            <div class="tile__body">
              <span class="tile__i">${icon.plane}</span>
              <h3 data-i18n="svc.air">Airport transfers</h3>
              <p data-i18n="svc.airP">Kiruna Airport (KRN) to your door. Share your flight number and we plan around delays.</p>
            </div>
          </article>
          <article class="tile tile--aurora tile--wide reveal" id="kpTile">
            <span class="tile__i">${icon.aurora}</span>
            <h3 data-i18n="svc.aurora">Northern lights tours</h3>
            <p data-i18n="svc.auroraP">We drive away from the city lights to darker skies — and wait with you in a warm car.</p>
            <div class="kp" id="kpCard" hidden>
              <span class="kp__label" data-i18n="kp.now">Kp index now</span>
              <strong class="kp__value" id="kpValue">–</strong>
              <span class="kp__verdict" id="kpVerdict"></span>
              <span class="kp__bar" aria-hidden="true"><span id="kpBar"></span></span>
            </div>
            <a class="tile__link" href="taxi/northern-lights-tour/" data-i18n="svc.more">Read more →</a>
          </article>
          <article class="tile reveal">
            <span class="tile__i">${icon.ice}</span>
            <h3 data-i18n="svc.ice">ICEHOTEL & Jukkasjärvi</h3>
            <p data-i18n="svc.iceP">Direct from the airport or Kiruna C, day and night.</p>
          </article>
          <article class="tile reveal">
            <span class="tile__i">${icon.train}</span>
            <h3 data-i18n="svc.train">Kiruna C</h3>
            <p data-i18n="svc.trainP">We meet the night train — no waiting in the cold.</p>
          </article>
          <article class="tile tile--rating reveal">
            <strong>4.9</strong>
            <span class="stars-row" aria-hidden="true">★★★★★</span>
            <p data-i18n="rev.count">32 reviews on Google</p>
            <a class="tile__link" href="https://www.google.com/maps/search/?api=1&amp;query=Aurora+Taxi+Kiruna" target="_blank" rel="noopener noreferrer" data-i18n="rev.read">Read the reviews →</a>
          </article>
          <article class="tile reveal">
            <span class="tile__i">${icon.truck}</span>
            <h3 data-i18n="svc.mine">Mine & shift transport</h3>
            <p data-i18n="svc.mineP">For LKAB and contractors — early mornings included.</p>
          </article>
          <article class="tile reveal">
            <span class="tile__i">${icon.case}</span>
            <h3 data-i18n="svc.corp">Company accounts</h3>
            <p data-i18n="svc.corpP">Agreements and monthly invoicing.</p>
          </article>
          <article class="tile tile--photo tile--wide reveal">
            <picture>
              <source srcset="assets/img/outlander.webp" type="image/webp">
              <img src="assets/img/outlander.jpg" width="1440" height="1065" loading="lazy" decoding="async" alt="White Aurora Taxi plug-in hybrid SUV on a snowy street in Kiruna">
            </picture>
            <div class="tile__body">
              <h3 data-i18n="fleet.title">Winter-ready fleet</h3>
              <p data-i18n="fleet.sub">Minivan for up to 8 and a plug-in hybrid SUV for up to 4.</p>
            </div>
          </article>
        </div>
      </div>
    </section>

    <section class="section section--alt" aria-labelledby="routes-title">
      <div class="wrap">
        <div class="section__head reveal">
          <p class="kicker" data-i18n="routes.kicker">One tap</p>
          <h2 id="routes-title" data-i18n="routes.title">Popular rides</h2>
          <p data-i18n="routes.sub">Tap a route to fill in the booking. Distances and times are approximate.</p>
        </div>
        <div class="routes" id="routes"></div>
      </div>
    </section>

    <section class="section" id="map" aria-labelledby="map-title">
      <div class="wrap">
        <div class="section__head reveal">
          <p class="kicker" data-i18n="map.kicker">Destinations</p>
          <h2 id="map-title" data-i18n="map.title">Where do you want to go?</h2>
          <p data-i18n="map.sub">Tap an area on the map or pick a place from the list — we drive to any address.</p>
        </div>
        <div class="explore">
          <figure class="explore__map card reveal">
            <svg id="areaMap" class="map map--big" role="group" aria-label="Map of Kiruna and the surrounding region"></svg>
            <figcaption data-i18n="map.note">Schematic map — not for navigation.</figcaption>
          </figure>
          <div class="explore__list">
            <div class="filters" role="toolbar" aria-label="Filter destinations" id="filters">
              <button type="button" class="chip is-on" data-cat="all" aria-pressed="true" data-i18n="cat.all">All</button>
              <button type="button" class="chip" data-cat="transport" aria-pressed="false" data-i18n="cat.transport">Airport & train</button>
              <button type="button" class="chip" data-cat="hotel" aria-pressed="false" data-i18n="cat.hotel">Hotels</button>
              <button type="button" class="chip" data-cat="sight" aria-pressed="false" data-i18n="cat.sight">Sights</button>
              <button type="button" class="chip" data-cat="nature" aria-pressed="false" data-i18n="cat.nature">Nature & ski</button>
              <button type="button" class="chip" data-cat="town" aria-pressed="false" data-i18n="cat.town">Towns</button>
            </div>
            <p class="area-note" id="areaNote" hidden></p>
            <ul class="places" id="placeGrid"></ul>
          </div>
        </div>
      </div>
    </section>

    <section class="section section--alt" id="guides" aria-labelledby="guides-title">
      <div class="wrap">
        <div class="section__head reveal">
          <p class="kicker" data-i18n="guides.kicker">Plan your trip</p>
          <h2 id="guides-title" data-i18n="guides.title">Taxi guides</h2>
          <p data-i18n="guides.sub">Distances, travel times and tips for the most popular trips.</p>
        </div>
        <div class="guides">${guideCards(r)}
        </div>
      </div>
    </section>

    <section class="section" id="faq" aria-labelledby="faq-title">
      <div class="wrap wrap--narrow">
        <div class="section__head reveal">
          <h2 id="faq-title" data-i18n="faq.title">Good to know</h2>
        </div>
        <div class="faq">
          <details name="faq"><summary data-i18n="faq.q1">How do I know the price?</summary><p data-i18n="faq.a1">Send a booking request and we reply with the price before the ride. Every taxi also shows its comparison price (jämförpris) on the window, as Swedish law requires.</p></details>
          <details name="faq"><summary data-i18n="faq.q2">My flight is delayed — what happens?</summary><p data-i18n="faq.a2">Add your flight number when you book. We follow arrivals and adjust the pick-up time.</p></details>
          <details name="faq"><summary data-i18n="faq.q3">Can you take skis, child seats or a big group?</summary><p data-i18n="faq.a3">Yes. Tick the options in the booking. Our minivan seats up to 8 passengers with luggage.</p></details>
          <details name="faq"><summary data-i18n="faq.q4">Do you drive outside Kiruna?</summary><p data-i18n="faq.a4">Yes — Jukkasjärvi, Abisko, Björkliden, Riksgränsen, Nikkaluokta, Gällivare, Narvik and anywhere else in the region. Ask for a fixed price for long trips.</p></details>
          <details name="faq"><summary data-i18n="faq.q5">Can my company pay by invoice?</summary><p data-i18n="faq.a5">Yes. Tick "Company invoice" in the booking or e-mail us to set up an agreement.</p></details>
          <details name="faq"><summary data-i18n="faq.q6">What happens to my personal data?</summary><p data-i18n="faq.a6">This website uses no cookies or tracking and does not store your booking. Your request goes directly to us via WhatsApp or e-mail and is only used to carry out your trip.</p></details>
        </div>
      </div>
    </section>
${contactBlock()}
  </main>
${footer(r)}`;
}

// ---------------------------------------------------------------- landing page
function guidePage(g) {
  const r = "../../";
  const url = `${SITE}/taxi/${g.slug}/`;
  const jsonld = {
    "@context": "https://schema.org",
    "@graph": [
      { "@type": "TaxiService", name: g.h1.en, url, provider, areaServed: "Kiruna" },
      {
        "@type": "BreadcrumbList",
        itemListElement: [
          { "@type": "ListItem", position: 1, name: "Aurora Taxi Kiruna", item: `${SITE}/` },
          { "@type": "ListItem", position: 2, name: g.h1.en, item: url },
        ],
      },
    ],
  };
  const points = ["en", "sv", "de"].map((l) =>
    `<ul class="ticks" data-lang-block="${l}"${l === "en" ? "" : " hidden"}>${g.points[l].map((p) => `<li>${p}</li>`).join("")}</ul>`).join("\n          ");
  return `${head({ r, url, title: g.title, desc: g.desc, jsonld, hreflang: false })}
<body data-page="guide">${header(r, false)}

  <main>
    <section class="hero hero--guide" aria-labelledby="hero-title">${sky}
      <div class="hero__shade" aria-hidden="true"></div>
      <div class="wrap hero__grid">
        <div class="hero__copy">
          <nav class="crumbs" aria-label="Breadcrumb"><a href="${r}">Aurora Taxi</a> <span aria-hidden="true">/</span> <span data-i18n="nav.guides">Guides</span></nav>
          <h1 id="hero-title" class="h1--guide">${tri(g.h1)}</h1>
          ${g.km ? `<ul class="stats stats--sm"><li><b>${g.km}</b><span data-i18n="guide.from">from Kiruna</span></li><li><b>${g.min}</b><span data-i18n="guide.time">by car</span></li><li><b>24/7</b><span data-i18n="trust.always">day & night</span></li></ul>` : ""}
          ${tri(g.intro, "p", "lead")}
          ${points}
          <div class="cta-row">
            <a class="btn btn--gold" href="tel:${PHONE}">${icon.phone}<span data-i18n="cta.callNow">Call now</span></a>
            <a class="btn btn--wa" href="${WA}" target="_blank" rel="noopener noreferrer">${icon.wa}WhatsApp</a>
          </div>
        </div>
${bookingForm({ to: g.to, from: g.from || "" })}
      </div>
    </section>

    <section class="section" id="guides" aria-labelledby="guides-title">
      <div class="wrap">
        <div class="section__head reveal">
          <h2 id="guides-title" data-i18n="guides.more">More taxi guides</h2>
        </div>
        <div class="guides">${guideCards(r, g.slug)}
        </div>
      </div>
    </section>
${contactBlock()}
  </main>
${footer(r)}`;
}

// ---------------------------------------------------------------- write
const out = (rel, html) => {
  const p = join(ROOT, rel);
  mkdirSync(dirname(p), { recursive: true });
  writeFileSync(p, html);
  console.log("wrote", rel);
};

out("index.html", homePage());
GUIDES.forEach((g) => out(`taxi/${g.slug}/index.html`, guidePage(g)));

const urls = [`${SITE}/`, ...GUIDES.map((g) => `${SITE}/taxi/${g.slug}/`)];
out("sitemap.xml", `<?xml version="1.0" encoding="UTF-8"?>
<urlset xmlns="http://www.sitemaps.org/schemas/sitemap/0.9">
${urls.map((u) => `  <url><loc>${u}</loc><changefreq>monthly</changefreq></url>`).join("\n")}
</urlset>
`);

// ---------------------------------------------------------------- admin dashboard defaults
// The dashboard (admin/) lists every data-i18n text with its EN/SV/DE original,
// and the places that fixed prices can use. Both are read from the files above.
const sandbox = { window: {} };
vm.createContext(sandbox);
for (const f of ["js/places.js", "js/i18n.js"]) vm.runInContext(readFileSync(join(ROOT, f), "utf8"), sandbox, { filename: f });
const { AURORA_PLACES, AURORA_I18N } = sandbox.window;

const decode = (s) => s.replace(/&lt;/g, "<").replace(/&gt;/g, ">").replace(/&quot;/g, '"').replace(/&#39;/g, "'").replace(/&amp;/g, "&");
const texts = {};
const addText = (key, en) => {
  if (texts[key]) return;
  texts[key] = { en, sv: AURORA_I18N.sv?.[key] ?? "", de: AURORA_I18N.de?.[key] ?? "" };
};
for (const html of [homePage(), ...GUIDES.map(guidePage)]) {
  for (const m of html.matchAll(/data-i18n="([^"]+)"[^>]*>([^<]*)</g)) addText(m[1], decode(m[2]).trim());
  for (const m of html.matchAll(/data-i18n-ph="([^"]+)"[^>]*?placeholder="([^"]*)"|placeholder="([^"]*)"[^>]*?data-i18n-ph="([^"]+)"/g)) {
    addText(m[1] || m[4], decode(m[2] ?? m[3]));
  }
}
Object.entries(AURORA_I18N.en).forEach(([k, v]) => addText(k, v));
out("app/defaults/texts.json", JSON.stringify(texts, null, 1) + "\n");
out("app/defaults/places.json", JSON.stringify(AURORA_PLACES.map(({ id, name, area }) => ({ id, name, area })), null, 1) + "\n");
