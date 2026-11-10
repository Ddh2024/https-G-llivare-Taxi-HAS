// Schematic region map drawn as inline SVG (no map tiles, no third parties).
(() => {
  "use strict";

  const NS = "http://www.w3.org/2000/svg";
  const LON0 = 17.2, LON1 = 21.9, LAT0 = 67.0, LAT1 = 68.6;
  const K = Math.cos((67.8 * Math.PI) / 180);
  const W = 1000;
  const S = W / ((LON1 - LON0) * K);
  const H = Math.round((LAT1 - LAT0) * S);

  const xy = (lat, lon) => [
    Math.min(W - 12, Math.max(12, (lon - LON0) * K * S)),
    Math.min(H - 12, Math.max(12, (LAT1 - lat) * S)),
  ];
  const pts = (list) => list.map(([lat, lon]) => xy(lat, lon).map((n) => n.toFixed(1)).join(",")).join(" ");

  const el = (name, attrs = {}, parent) => {
    const n = document.createElementNS(NS, name);
    for (const [k, v] of Object.entries(attrs)) n.setAttribute(k, String(v));
    if (parent) parent.appendChild(n);
    return n;
  };

  const ROADS = [
    [[67.855, 20.26], [67.95, 19.95], [68.12, 19.55], [68.25, 19.2], [68.355, 18.8], [68.408, 18.687], [68.426, 18.126], [68.438, 17.427]],
    [[67.855, 20.26], [67.75, 20.6], [67.647, 21.064], [67.4, 20.95], [67.133, 20.66]],
    [[67.855, 20.26], [67.822, 20.337], [67.851, 20.595]],
    [[67.855, 20.26], [67.83, 19.9], [67.84, 19.5], [67.851, 19.016]],
    [[67.855, 20.26], [67.906, 20.333]],
    [[67.822, 20.337], [67.86, 20.8], [67.893, 21.107]],
    [[67.647, 21.064], [67.682, 21.638]],
  ];
  const LAKE = [[68.44, 18.5], [68.38, 19.0], [68.32, 19.5], [68.22, 19.95], [68.18, 19.92], [68.27, 19.45], [68.33, 18.95], [68.39, 18.45]];
  const BORDER = [[68.6, 18.55], [68.43, 18.11], [68.2, 18.05], [67.95, 17.85], [67.75, 17.6], [67.5, 17.3]];

  function base(svg, labels) {
    svg.setAttribute("viewBox", `0 0 ${W} ${H}`);
    svg.textContent = "";
    const g = el("g", { class: "map__base" }, svg);
    el("polyline", { class: "map__border", points: pts(BORDER) }, g);
    const [nx, ny] = xy(68.0, 17.45);
    if (labels) el("text", { class: "map__country", x: nx, y: ny }, g).textContent = "NORGE";
    el("polygon", { class: "map__lake", points: pts(LAKE) }, g);
    ROADS.forEach((r) => el("polyline", { class: "map__road", points: pts(r) }, g));
    const [kx, ky] = xy(67.9, 18.52);
    el("path", { class: "map__peak", d: `M${kx - 14},${ky + 10} L${kx},${ky - 12} L${kx + 14},${ky + 10} Z` }, g);
    if (labels) el("text", { class: "map__minor", x: kx, y: ky + 30, "text-anchor": "middle" }, g).textContent = "Kebnekaise";
    return g;
  }

  function labelPos(side, x, y) {
    switch (side) {
      case "n": return { x, y: y - 16, a: "middle" };
      case "s": return { x, y: y + 30, a: "middle" };
      case "e": return { x: x + 16, y: y + 6, a: "start" };
      default: return { x: x - 16, y: y + 6, a: "end" };
    }
  }

  // Overview with one pin per area. onPick(areaId) is called on click / Enter.
  function renderAreas(svg, { areas, active, counts, onPick }) {
    base(svg, true);
    const layer = el("g", {}, svg);
    for (const [id, a] of Object.entries(areas)) {
      if (a.offMap) continue;
      const [x, y] = xy(a.lat, a.lon);
      const g = el("g", {
        class: `map__pin${id === active ? " is-active" : ""}`,
        tabindex: 0, role: "button",
        "aria-label": `${a.name} (${counts[id] || 0})`,
        "aria-pressed": id === active,
      }, layer);
      el("circle", { class: "map__halo", cx: x, cy: y, r: 18 }, g);
      el("circle", { class: "map__dot", cx: x, cy: y, r: id === "kiruna" ? 9 : 7 }, g);
      const p = labelPos(a.label, x, y);
      el("text", { x: p.x, y: p.y, "text-anchor": p.a, class: "map__label" }, g).textContent = a.name;
      const pick = () => onPick(id);
      g.addEventListener("click", pick);
      g.addEventListener("keydown", (e) => { if (e.key === "Enter" || e.key === " ") { e.preventDefault(); pick(); } });
    }
  }

  // Route preview between two places (either may be null). Zooms to fit the route.
  function renderRoute(svg, { from, to, areas }) {
    base(svg, false);
    const ends = [from, to].filter(Boolean).map((p) => ({ p, at: xy(p.lat, p.lon) }));
    const ar = svg.clientWidth && svg.clientHeight ? svg.clientWidth / svg.clientHeight : 2.5;
    let vb = [0, 0, W, H];
    if (ends.length) {
      const xs = ends.map((e) => e.at[0]), ys = ends.map((e) => e.at[1]);
      const cx = (Math.min(...xs) + Math.max(...xs)) / 2, cy = (Math.min(...ys) + Math.max(...ys)) / 2;
      const w = Math.min(W * 1.2, Math.max((Math.max(...xs) - Math.min(...xs)) * 1.7, (Math.max(...ys) - Math.min(...ys)) * 1.9 * ar, ends.length === 1 ? 420 : 170));
      const h = w / ar;
      vb = [cx - w / 2, cy - h / 2, w, h];
    }
    svg.setAttribute("viewBox", vb.map((n) => n.toFixed(1)).join(" "));
    const z = vb[2] / W;
    svg.style.setProperty("--z", z.toFixed(3));

    const layer = el("g", {}, svg);
    for (const a of Object.values(areas)) {
      if (a.offMap) continue;
      const [x, y] = xy(a.lat, a.lon);
      el("circle", { class: "map__ghost", cx: x, cy: y, r: 5 * Math.max(z, .4) }, layer);
      if (z < .45) el("text", { class: "map__tiny", x: x + 9 * z, y: y - 9 * z, "font-size": 30 * z }, layer).textContent = a.name;
    }
    if (from && to && from.id !== to.id) {
      const [[x1, y1], [x2, y2]] = [ends[0].at, ends[1].at];
      const mx = (x1 + x2) / 2, my = (y1 + y2) / 2;
      const len = Math.hypot(x2 - x1, y2 - y1) || 1;
      const bend = Math.min(120, len * 0.25);
      const cx = mx + ((y1 - y2) / len) * bend, cy = my + ((x2 - x1) / len) * bend;
      el("path", { class: "map__route", d: `M${x1},${y1} Q${cx},${cy} ${x2},${y2}`, pathLength: 100 }, layer);
    }
    ends.forEach(({ p, at: [x, y] }, i) => {
      const g = el("g", { class: `map__end map__end--${p === from ? "a" : "b"}` }, layer);
      el("circle", { cx: x, cy: y, r: 22 * z * 1.6, class: "map__halo" }, g);
      el("circle", { cx: x, cy: y, r: 13 * z * 1.6, class: "map__dot" }, g);
      el("text", { x, y: y + 6 * z * 1.6, "text-anchor": "middle", class: "map__letter", "font-size": 17 * z * 1.6 }, g).textContent = p === from ? "A" : "B";
      if (i === 0 && ends.length === 2 && ends[0].p.id === ends[1].p.id) g.setAttribute("hidden", "");
    });
  }

  window.AuroraMap = Object.freeze({ renderAreas, renderRoute, size: { W, H } });
})();
