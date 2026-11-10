// Pick-up / drop-off locations in Kiruna and Swedish Lapland.
// Coordinates are approximate and only used for rough distance/time estimates and the schematic map.
// cat: transport | hotel | sight | nature | town      area: key of AURORA_AREAS
window.AURORA_PLACES = Object.freeze([
  // Transport hubs
  { id: "krn", name: "Kiruna Airport (KRN)", cat: "transport", area: "kiruna", lat: 67.822, lon: 20.337 },
  { id: "kiruna-c", name: "Kiruna C – train station", cat: "transport", area: "kiruna", lat: 67.856, lon: 20.236 },
  { id: "kiruna-centre", name: "Kiruna city centre (Stadshuset)", cat: "town", area: "kiruna", lat: 67.852, lon: 20.290 },
  { id: "kiruna-hospital", name: "Kiruna Hospital", cat: "transport", area: "kiruna", lat: 67.858, lon: 20.214 },

  // Hotels & stays
  { id: "icehotel", name: "ICEHOTEL", cat: "hotel", area: "jukkasjarvi", lat: 67.851, lon: 20.594 },
  { id: "camp-ripan", name: "Camp Ripan", cat: "hotel", area: "kiruna", lat: 67.862, lon: 20.233 },
  { id: "scandic-ferrum", name: "Scandic Ferrum", cat: "hotel", area: "kiruna", lat: 67.857, lon: 20.227 },
  { id: "nutti", name: "Nutti Sámi Siida", cat: "hotel", area: "jukkasjarvi", lat: 67.850, lon: 20.591 },
  { id: "stf-abisko", name: "STF Abisko Turiststation", cat: "hotel", area: "abisko", lat: 68.358, lon: 18.784 },
  { id: "abisko-mountain-lodge", name: "Abisko Mountain Lodge", cat: "hotel", area: "abisko", lat: 68.349, lon: 18.830 },
  { id: "bjorkliden", name: "Hotell Fjället Björkliden", cat: "hotel", area: "bjorkliden", lat: 68.408, lon: 18.687 },
  { id: "riksgransen", name: "Riksgränsen ski resort & hotel", cat: "hotel", area: "riksgransen", lat: 68.426, lon: 18.126 },

  // Sights & experiences
  { id: "aurora-sky-station", name: "Aurora Sky Station (Nuolja)", cat: "sight", area: "abisko", lat: 68.358, lon: 18.784 },
  { id: "jukkasjarvi-church", name: "Jukkasjärvi Church", cat: "sight", area: "jukkasjarvi", lat: 67.851, lon: 20.601 },
  { id: "kiruna-church", name: "Kiruna Church", cat: "sight", area: "kiruna", lat: 67.850, lon: 20.298 },
  { id: "lkab-visitor", name: "LKAB Visitor Centre / mine tours", cat: "sight", area: "kiruna", lat: 67.846, lon: 20.214 },
  { id: "esrange", name: "Esrange Space Center", cat: "sight", area: "esrange", lat: 67.893, lon: 21.107 },
  { id: "luossabacken", name: "Luossabacken ski slope", cat: "nature", area: "kiruna", lat: 67.871, lon: 20.212 },

  // Nature & trailheads
  { id: "abisko-np", name: "Abisko National Park", cat: "nature", area: "abisko", lat: 68.357, lon: 18.790 },
  { id: "nikkaluokta", name: "Nikkaluokta (Kebnekaise trailhead)", cat: "nature", area: "nikkaluokta", lat: 67.851, lon: 19.016 },
  { id: "kurravaara", name: "Kurravaara", cat: "nature", area: "kurravaara", lat: 67.906, lon: 20.333 },
  { id: "tornetrask", name: "Lake Torneträsk", cat: "nature", area: "abisko", lat: 68.330, lon: 19.300 },

  // Towns & long distance
  { id: "jukkasjarvi", name: "Jukkasjärvi village", cat: "town", area: "jukkasjarvi", lat: 67.851, lon: 20.597 },
  { id: "svappavaara", name: "Svappavaara", cat: "town", area: "svappavaara", lat: 67.647, lon: 21.064 },
  { id: "vittangi", name: "Vittangi", cat: "town", area: "vittangi", lat: 67.682, lon: 21.638 },
  { id: "gallivare", name: "Gällivare", cat: "town", area: "gallivare", lat: 67.133, lon: 20.660 },
  { id: "narvik", name: "Narvik (Norway)", cat: "town", area: "narvik", lat: 68.438, lon: 17.427 },
  { id: "lulea", name: "Luleå", cat: "town", area: "lulea", lat: 65.584, lon: 22.154 },
]);

// Map pins. `label` sets which side of the pin the name sits on (n, s, e, w).
// `roadKm` is the approximate driving distance from Kiruna, used instead of the straight-line estimate.
window.AURORA_AREAS = Object.freeze({
  kiruna: { name: "Kiruna", lat: 67.855, lon: 20.26, label: "w" },
  jukkasjarvi: { name: "Jukkasjärvi", lat: 67.851, lon: 20.595, label: "e" },
  kurravaara: { name: "Kurravaara", lat: 67.906, lon: 20.333, label: "n" },
  esrange: { name: "Esrange", lat: 67.893, lon: 21.107, label: "e" },
  abisko: { name: "Abisko", lat: 68.355, lon: 18.80, label: "s", roadKm: 95 },
  bjorkliden: { name: "Björkliden", lat: 68.408, lon: 18.687, label: "n", roadKm: 103 },
  riksgransen: { name: "Riksgränsen", lat: 68.426, lon: 18.126, label: "s", roadKm: 130 },
  narvik: { name: "Narvik", lat: 68.438, lon: 17.427, label: "s", roadKm: 175 },
  nikkaluokta: { name: "Nikkaluokta", lat: 67.851, lon: 19.016, label: "s", roadKm: 66 },
  svappavaara: { name: "Svappavaara", lat: 67.647, lon: 21.064, label: "w", roadKm: 45 },
  vittangi: { name: "Vittangi", lat: 67.682, lon: 21.638, label: "n" },
  gallivare: { name: "Gällivare", lat: 67.133, lon: 20.66, label: "e", roadKm: 120 },
  lulea: { name: "Luleå", lat: 65.584, lon: 22.154, offMap: true, roadKm: 345 },
});

window.AURORA_ROUTES = Object.freeze([
  ["krn", "kiruna-centre"],
  ["krn", "icehotel"],
  ["kiruna-c", "camp-ripan"],
  ["kiruna-centre", "stf-abisko"],
  ["kiruna-centre", "nikkaluokta"],
  ["kiruna-centre", "riksgransen"],
  ["kiruna-centre", "esrange"],
  ["kiruna-centre", "gallivare"],
  ["kiruna-centre", "narvik"],
]);
