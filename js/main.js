(() => {
  "use strict";

  const BASE = window.AURORA_CONFIG;
  // Copy, because the dashboard (api/public.php) can override prices and contact details at runtime.
  const CFG = { ...BASE, fixedFares: { ...BASE.fixedFares } };
  const PLACES = window.AURORA_PLACES;
  const AREAS = window.AURORA_AREAS;
  const ROUTES = window.AURORA_ROUTES;
  const I18N = window.AURORA_I18N;
  const MAP = window.AuroraMap;

  const $ = (sel, root = document) => root.querySelector(sel);
  const $$ = (sel, root = document) => Array.from(root.querySelectorAll(sel));
  const byId = Object.fromEntries(PLACES.map((p) => [p.id, p]));
  const reduceMotion = matchMedia("(prefers-reduced-motion: reduce)").matches;

  // Dashboard API (only present when the site runs on PHP hosting; a static host simply has none).
  const API = new URL("../api/", $('script[src*="main.js"]').src);
  let LIVE = null;        // settings from api/public.php
  let TARIFF = null;      // { start, perKm, minimum } or null
  let coupon = null;      // applied coupon { code, type, value, minFare }
  let quote = null;       // current price { amount, fixed } or null
  const OV = { en: {}, sv: {}, de: {} }; // text edited in the dashboard

  const store = {
    get(k) { try { return localStorage.getItem(k); } catch { return null; } },
    set(k, v) { try { localStorage.setItem(k, v); } catch { /* storage unavailable */ } },
  };

  // Runs a DOM update inside a View Transition where supported.
  const transition = (fn) => (document.startViewTransition && !reduceMotion ? document.startViewTransition(fn) : fn());

  // ---------- i18n ----------
  const EN = { ...I18N.en };
  $$("[data-i18n]").forEach((el) => { EN[el.dataset.i18n] = el.textContent; });
  $$("[data-i18n-ph]").forEach((el) => { EN[el.dataset.i18nPh] = el.placeholder; });

  let lang = "en";
  const t = (key) => {
    const s = OV[lang][key] || (lang !== "en" && I18N[lang]?.[key]) || OV.en[key] || EN[key] || key;
    const out = s.includes("{days}") ? s.replaceAll("{days}", String((LIVE && LIVE.retentionDays) || 90)) : s;
    return CFG.phoneDisplay !== BASE.phoneDisplay ? out.replaceAll(BASE.phoneDisplay, CFG.phoneDisplay) : out;
  };
  const fill = (s, vars) => s.replace(/\{(\w+)\}/g, (_, k) => vars[k] ?? "");

  function applyLang(next) {
    lang = ["sv", "de"].includes(next) ? next : "en";
    document.documentElement.lang = lang;
    $$("[data-i18n]").forEach((el) => { el.textContent = t(el.dataset.i18n); });
    $$("[data-i18n-ph]").forEach((el) => { el.placeholder = t(el.dataset.i18nPh); });
    $$("[data-lang-block]").forEach((el) => { el.hidden = el.dataset.langBlock !== lang; });
    renderBanner();
    $("#lang").value = lang;
    store.set("lang", lang);
    renderRoutes();
    renderPlaces();
    updateEstimate();
    if (step === 3) renderSummary();
    if (lastKp != null) showKp(lastKp);
    applyTheme(theme);
  }

  // ---------- theme ----------
  const THEMES = ["auto", "light", "dark"];
  let theme = store.get("theme") || "auto";
  function applyTheme(next) {
    theme = THEMES.includes(next) ? next : "auto";
    if (theme === "auto") delete document.documentElement.dataset.theme;
    else document.documentElement.dataset.theme = theme;
    const btn = $("#themeToggle");
    btn.dataset.mode = theme;
    btn.setAttribute("aria-label", t(`js.theme.${theme}`));
    btn.title = t(`js.theme.${theme}`);
    store.set("theme", theme);
  }
  $("#themeToggle").addEventListener("click", () =>
    transition(() => applyTheme(THEMES[(THEMES.indexOf(theme) + 1) % THEMES.length])));
  $("#lang").addEventListener("change", (e) => transition(() => applyLang(e.target.value)));

  // ---------- helpers ----------
  const clean = (s, max) => String(s ?? "").replace(/[\u0000-\u001F\u007F\u2028\u2029]/g, " ").replace(/\s+/g, " ").trim().slice(0, max);
  const findPlace = (name) => {
    const n = clean(name, 120).toLowerCase();
    return PLACES.find((p) => p.name.toLowerCase() === n) || null;
  };

  function distanceKm(a, b) {
    const R = 6371, rad = Math.PI / 180;
    const dLat = (b.lat - a.lat) * rad, dLon = (b.lon - a.lon) * rad;
    const h = Math.sin(dLat / 2) ** 2 + Math.cos(a.lat * rad) * Math.cos(b.lat * rad) * Math.sin(dLon / 2) ** 2;
    const straight = 2 * R * Math.asin(Math.sqrt(h));
    return straight * (straight > 30 ? 1.3 : 1.2); // rough road-distance factor
  }

  // Known road distance when one end is in Kiruna, otherwise a straight-line estimate.
  function roadDistance(a, b) {
    const known = a.area === "kiruna" ? AREAS[b.area]?.roadKm : b.area === "kiruna" ? AREAS[a.area]?.roadKm : null;
    return known || distanceKm(a, b);
  }

  function estimate(a, b) {
    const km = roadDistance(a, b);
    const speed = km < 15 ? 40 : 72;
    const min = Math.max(5, Math.round(((km / speed) * 60 + 3) / 5) * 5);
    const kmRounded = km < 10 ? Math.max(1, Math.round(km)) : Math.round(km / 5) * 5;
    return { km: kmRounded, min };
  }

  const fareFor = (a, b) => CFG.fixedFares[`${a.id}>${b.id}`] ?? CFG.fixedFares[`${b.id}>${a.id}`] ?? null;

  // Fixed price if set, otherwise the dashboard tariff estimate (rounded to 10 kr), otherwise null.
  function priceFor(a, b, km) {
    const fixed = fareFor(a, b);
    if (fixed) return { amount: fixed, fixed: true };
    if (TARIFF && km) {
      const raw = TARIFF.start + TARIFF.perKm * km;
      return { amount: Math.max(TARIFF.minimum, Math.round(raw / 10) * 10), fixed: false };
    }
    return null;
  }

  const couponFits = (amount) => coupon && !(coupon.minFare && amount != null && amount < coupon.minFare);
  const couponOff = (c) => (c.type === "percent" ? `${c.value} %` : `${c.value} kr`);
  const discounted = (amount) =>
    coupon.type === "percent" ? Math.round(amount * (1 - coupon.value / 100)) : Math.max(0, Math.round(amount - coupon.value));

  function priceText() {
    if (!quote) return t("js.onRequest");
    let s = quote.fixed ? `${t("js.fixed")} ${quote.amount} kr` : `${t("js.approx")} ${quote.amount} kr`;
    if (couponFits(quote.amount)) s += ` → ${discounted(quote.amount)} kr ${t("js.with")} ${coupon.code}`;
    return s;
  }

  function formatDuration(min) {
    if (min < 60) return `${min} ${t("js.min")}`;
    const h = Math.floor(min / 60), m = min % 60;
    return m ? `${h} h ${m} ${t("js.min")}` : `${h} h`;
  }

  function toast(msg) {
    const el = $("#toast");
    if (!el || !el.showPopover) return;
    el.textContent = msg;
    try { el.showPopover(); } catch { /* already open */ }
    clearTimeout(toast.timer);
    toast.timer = setTimeout(() => { try { el.hidePopover(); } catch { /* closed */ } }, 6000);
  }

  // ---------- booking wizard ----------
  const form = $("#booking");
  const fromEl = $("#from"), toEl = $("#to");
  const dateEl = $("#date"), timeEl = $("#time");
  const errEl = $("#formError");
  const loadedAt = Date.now();
  let lastSend = 0;
  let step = 1;

  const dl = $("#placeList");
  PLACES.forEach((p) => {
    const o = document.createElement("option");
    o.value = p.name;
    dl.appendChild(o);
  });

  const fillSelect = (sel, from, to, selected) => {
    for (let i = from; i <= to; i++) {
      const o = document.createElement("option");
      o.value = String(i);
      o.textContent = String(i);
      if (i === selected) o.selected = true;
      sel.appendChild(o);
    }
  };
  fillSelect($("#pax"), 1, 8, 2);
  fillSelect($("#bags"), 0, 10, 2);

  const pad = (n) => String(n).padStart(2, "0");
  const localDate = (d) => `${d.getFullYear()}-${pad(d.getMonth() + 1)}-${pad(d.getDate())}`;
  (function initWhen() {
    const d = new Date(Date.now() + 45 * 60000);
    d.setMinutes(Math.ceil(d.getMinutes() / 5) * 5, 0, 0);
    dateEl.value = localDate(d);
    dateEl.min = localDate(new Date());
    const max = new Date(); max.setFullYear(max.getFullYear() + 1);
    dateEl.max = localDate(max);
    timeEl.value = `${pad(d.getHours())}:${pad(d.getMinutes())}`;
  })();

  const isNow = () => form.elements.when.value === "now";
  $$('input[name="when"]', form).forEach((r) =>
    r.addEventListener("change", () => { $("#whenRow").hidden = isNow(); })
  );

  $("#swap").addEventListener("click", () => {
    [fromEl.value, toEl.value] = [toEl.value, fromEl.value];
    updateEstimate();
  });

  $("#quick").addEventListener("click", (e) => {
    const chip = e.target.closest("[data-place]");
    if (!chip || !byId[chip.dataset.place]) return;
    const target = fromEl.value ? toEl : fromEl;
    target.value = byId[chip.dataset.place].name;
    updateEstimate();
  });

  function updateEstimate() {
    const out = $("#estimate");
    const a = findPlace(fromEl.value), b = findPlace(toEl.value);
    MAP.renderRoute($("#routeMap"), { from: a, to: b, areas: AREAS });
    if (!a || !b || a.id === b.id) {
      quote = null;
      out.textContent = t("bk.mapHint");
      out.classList.remove("is-set");
      return;
    }
    const e = estimate(a, b);
    quote = priceFor(a, b, e.km);
    out.textContent = `${t("js.approx")} ${e.km} km · ${formatDuration(e.min)} · ${priceText()}`;
    out.classList.add("is-set");
  }
  fromEl.addEventListener("input", updateEstimate);
  toEl.addEventListener("input", updateEstimate);

  function prefill(fromId, toId) {
    if (fromId && byId[fromId]) fromEl.value = byId[fromId].name;
    if (toId && byId[toId]) toEl.value = byId[toId].name;
    showStep(1);
    updateEstimate();
    form.scrollIntoView({ behavior: reduceMotion ? "auto" : "smooth", block: "start" });
    (fromEl.value ? toEl.value ? $("#next") : toEl : fromEl).focus({ preventScroll: true });
  }

  function showError(key, focusEl) {
    errEl.textContent = t(key);
    errEl.hidden = false;
    if (focusEl) focusEl.focus();
    return false;
  }

  function validate(n) {
    errEl.hidden = true;
    const f = form.elements;
    if (n >= 1 && (!clean(f.from.value, 120) || !clean(f.to.value, 120))) {
      if (step !== 1) showStep(1);
      return showError("js.err.route", clean(f.from.value, 120) ? toEl : fromEl);
    }
    if (n >= 2 && !isNow()) {
      if (!/^\d{4}-\d{2}-\d{2}$/.test(dateEl.value) || !/^\d{2}:\d{2}$/.test(timeEl.value)) {
        if (step !== 2) showStep(2);
        return showError("js.err.when", dateEl);
      }
      const when = new Date(`${dateEl.value}T${timeEl.value}`);
      if (Number.isNaN(when.getTime())) { if (step !== 2) showStep(2); return showError("js.err.when", dateEl); }
      if (when.getTime() < Date.now() - 5 * 60000) { if (step !== 2) showStep(2); return showError("js.err.past", timeEl); }
    }
    if (n >= 3) {
      if (!clean(f.name.value, 60)) return showError("js.err.name", f.name);
      if (!/^\+?[0-9][0-9 ()-]{5,18}$/.test(clean(f.phone.value, 20))) return showError("js.err.phone", f.phone);
    }
    return true;
  }

  function collect() {
    const f = form.elements;
    const data = {
      from: clean(f.from.value, 120),
      to: clean(f.to.value, 120),
      when: isNow() ? t("js.msg.now") : `${dateEl.value} ${timeEl.value}`,
      pax: Math.min(8, Math.max(1, parseInt(f.pax.value, 10) || 1)),
      bags: Math.min(10, Math.max(0, parseInt(f.bags.value, 10) || 0)),
      ref: clean(f.ref.value, 20).replace(/[^A-Za-z0-9 -]/g, ""),
      extras: $$('input[name="extra"]:checked', form).map((c) => c.value).filter((v) => I18N.en[`js.extra.${v}`]),
      note: clean(f.note.value, 400),
      name: clean(f.name.value, 60),
      phone: clean(f.phone.value, 20),
      coupon: coupon ? coupon.code : "",
      price: quote ? priceText() : "",
      amount: quote ? quote.amount : null,
    };
    const est = $("#estimate");
    if (est.classList.contains("is-set")) data.estimate = est.textContent;
    return data;
  }

  function renderSummary() {
    const d = collect();
    const rows = [
      [t("js.msg.from"), d.from], [t("js.msg.to"), d.to], [t("js.msg.when"), d.when],
      [t("js.msg.pax"), `${d.pax} · ${t("js.msg.bags")}: ${d.bags}`],
    ];
    if (d.ref) rows.push([t("js.msg.ref"), d.ref]);
    if (d.extras.length) rows.push([t("js.msg.extras"), d.extras.map((x) => t(`js.extra.${x}`)).join(", ")]);
    if (d.coupon) rows.push([t("js.msg.coupon"), `${d.coupon} (−${couponOff(coupon)})`]);
    if (d.estimate) rows.push(["≈", d.estimate]);
    const dlEl = $("#summary");
    dlEl.textContent = "";
    rows.forEach(([k, v]) => {
      const dt = document.createElement("dt"); dt.textContent = k;
      const dd = document.createElement("dd"); dd.textContent = v;
      dlEl.append(dt, dd);
    });
  }

  function showStep(n) {
    step = n;
    $$(".step", form).forEach((fs) => { fs.hidden = Number(fs.dataset.step) !== n; });
    $$(".steps li", form).forEach((li, i) => {
      li.classList.toggle("is-on", i + 1 === n);
      li.classList.toggle("is-done", i + 1 < n);
      if (i + 1 === n) li.setAttribute("aria-current", "step"); else li.removeAttribute("aria-current");
    });
    $("#back").hidden = n === 1;
    $("#next").hidden = n === 3;
    $("#sendWa").hidden = n !== 3;
    $("#sendMail").hidden = n !== 3;
    if (n === 3) renderSummary();
  }

  function goStep(n) {
    transition(() => showStep(n));
    const first = $(`.step[data-step="${n}"] input:not([type=radio]):not([type=checkbox]), .step[data-step="${n}"] select`, form);
    if (first && n !== 1) setTimeout(() => first.focus({ preventScroll: true }), 30);
  }

  $("#back").addEventListener("click", () => { errEl.hidden = true; goStep(Math.max(1, step - 1)); });

  function buildMessage(d) {
    const lines = [
      `🚖 ${t("js.msg.title")} – ${CFG.name}`,
      `${t("js.msg.from")}: ${d.from}`,
      `${t("js.msg.to")}: ${d.to}`,
      `${t("js.msg.when")}: ${d.when}`,
      `${t("js.msg.pax")}: ${d.pax} · ${t("js.msg.bags")}: ${d.bags}`,
    ];
    if (d.ref) lines.push(`${t("js.msg.ref")}: ${d.ref}`);
    if (d.extras.length) lines.push(`${t("js.msg.extras")}: ${d.extras.map((x) => t(`js.extra.${x}`)).join(", ")}`);
    if (d.note) lines.push(`${t("js.msg.note")}: ${d.note}`);
    if (d.coupon) lines.push(`${t("js.msg.coupon")}: ${d.coupon} (−${couponOff(coupon)})`);
    lines.push(`${t("js.msg.name")}: ${d.name}`, `${t("js.msg.phone")}: ${d.phone}`);
    if (d.estimate) lines.push(`(${d.estimate})`);
    return lines.join("\n");
  }

  form.addEventListener("submit", (ev) => {
    ev.preventDefault();
    if (step < 3) {
      if (validate(step)) goStep(step + 1);
      return;
    }
    // Basic bot protection: honeypot, too-fast submits and rapid repeats.
    if (form.elements.website.value) return;
    if (Date.now() - loadedAt < 2500 || Date.now() - lastSend < 8000) return;
    if (!validate(3)) return;

    const msg = buildMessage(collect());
    lastSend = Date.now();
    const channel = ev.submitter && ev.submitter.value === "email" ? "email" : "whatsapp";
    sendToDashboard(channel);
    if (channel === "email") {
      const d = collect();
      const subject = `${t("js.msg.title")}: ${d.from} → ${d.to}`;
      window.location.href = `mailto:${CFG.email}?subject=${encodeURIComponent(subject)}&body=${encodeURIComponent(msg)}`;
      toast(t("js.toastMail"));
    } else {
      window.open(`https://wa.me/${CFG.whatsapp}?text=${encodeURIComponent(msg)}`, "_blank", "noopener,noreferrer");
      toast(t("js.toast"));
    }
  });

  // ---------- coupon ----------
  const couponEl = $("#coupon"), couponMsg = $("#couponMsg");
  function couponNote(text, ok) {
    couponMsg.textContent = text;
    couponMsg.classList.toggle("is-ok", ok === true);
    couponMsg.classList.toggle("is-bad", ok === false);
  }
  async function applyCouponCode() {
    const code = clean(couponEl.value, 32).toUpperCase();
    coupon = null;
    if (!code) { couponNote("", null); updateEstimate(); return; }
    const btn = $("#applyCoupon");
    btn.disabled = true;
    try {
      const res = await fetch(new URL("coupon.php", API), {
        method: "POST",
        headers: { "Content-Type": "application/json" },
        body: JSON.stringify({ code, price: quote ? quote.amount : null }),
      });
      const j = await res.json();
      if (j.ok) {
        coupon = j.coupon;
        couponNote(fill(t("js.coupon.ok"), { code: coupon.code, off: couponOff(coupon) }), true);
      } else {
        const why = ["invalid", "expired", "used", "minimum"].includes(j.error) ? j.error : "error";
        couponNote(fill(t(`js.coupon.${why}`), { min: Number(j.min) || "" }), false);
      }
    } catch {
      couponNote(t("js.coupon.error"), false);
    } finally {
      btn.disabled = false;
      if (coupon && quote && !couponFits(quote.amount)) {
        couponNote(fill(t("js.coupon.minimum"), { min: coupon.minFare }), false);
        coupon = null;
      }
      updateEstimate();
      if (step === 3) renderSummary();
    }
  }
  if (couponEl) {
    $("#applyCoupon").addEventListener("click", applyCouponCode);
    couponEl.addEventListener("keydown", (e) => { if (e.key === "Enter") { e.preventDefault(); applyCouponCode(); } });
    couponEl.addEventListener("input", () => {
      if (coupon && clean(couponEl.value, 32).toUpperCase() !== coupon.code) {
        coupon = null; couponNote("", null); updateEstimate(); if (step === 3) renderSummary();
      }
    });
  }

  // Sends a copy of the request to the dashboard (when available). Never blocks WhatsApp/e-mail.
  function sendToDashboard(channel) {
    if (!LIVE) return;
    const d = collect();
    const body = JSON.stringify({ ...d, channel, lang, website: form.elements.website.value });
    try {
      fetch(new URL("booking.php", API), { method: "POST", headers: { "Content-Type": "application/json" }, body, keepalive: true }).catch(() => {});
    } catch { /* ignore */ }
  }

  // ---------- dashboard settings ----------
  function renderBanner() {
    const el = $("#banner");
    const b = LIVE && LIVE.banner;
    if (!el) return;
    const text = b ? (b[lang] || b.en || "") : "";
    el.textContent = text;
    el.className = `banner banner--${b && b.style === "warn" ? "warn" : "info"}`;
    el.hidden = !text;
    sizeBanner();
  }
  function sizeBanner() {
    const el = $("#banner");
    const on = !!el && !el.hidden;
    document.body.classList.toggle("has-banner", on);
    document.documentElement.style.setProperty("--banner-h", on ? `${el.offsetHeight}px` : "0px");
  }
  window.addEventListener("resize", sizeBanner, { passive: true });

  // Swaps the original phone, e-mail and WhatsApp details for the ones saved in the dashboard.
  function applyBusiness(b) {
    if (!b || typeof b !== "object") return;
    const str = (v, max) => (typeof v === "string" ? v.slice(0, max) : "");
    const next = {
      name: str(b.name, 80) || BASE.name,
      phoneDisplay: str(b.phoneDisplay, 30) || BASE.phoneDisplay,
      phoneE164: /^\+\d{6,16}$/.test(b.phoneE164) ? b.phoneE164 : BASE.phoneE164,
      whatsapp: /^\d{6,16}$/.test(b.whatsapp) ? b.whatsapp : BASE.whatsapp,
      email: /^[^\s@<>]+@[^\s@<>]+$/.test(b.email) ? b.email : BASE.email,
      address: str(b.address, 160) || BASE.address,
    };
    Object.assign(CFG, next);
    $$('a[href^="tel:"]').forEach((a) => { a.href = `tel:${next.phoneE164}`; });
    $$('a[href*="wa.me/"]').forEach((a) => { a.href = a.href.replace(/wa\.me\/\d+/, `wa.me/${next.whatsapp}`); });
    $$('a[href^="mailto:"]').forEach((a) => { a.href = a.href.replace(/^mailto:[^?]*/, `mailto:${next.email}`); });
    const swaps = [[BASE.phoneDisplay, next.phoneDisplay], [BASE.email, next.email], [BASE.address, next.address]].filter(([o, n]) => o && o !== n);
    if (!swaps.length) return;
    const walker = document.createTreeWalker(document.body, NodeFilter.SHOW_TEXT);
    for (let n = walker.nextNode(); n; n = walker.nextNode()) {
      let v = n.nodeValue;
      swaps.forEach(([o, nw]) => { v = v.replaceAll(o, nw); });
      if (v !== n.nodeValue) n.nodeValue = v;
    }
  }

  async function loadLive() {
    if (!window.fetch) return;
    try {
      const res = await fetch(new URL("public.php", API), { headers: { Accept: "application/json" } });
      if (!res.ok || !(res.headers.get("content-type") || "").includes("json")) return;
      const j = await res.json();
      if (!j || !j.ok) return;
      LIVE = j;
      applyBusiness(j.business);
      // The dashboard is the source of truth for prices once it is in use.
      CFG.fixedFares = j.fixedFares && typeof j.fixedFares === "object" ? j.fixedFares : {};
      const tf = j.tariff;
      TARIFF = tf && [tf.start, tf.perKm, tf.minimum].every(Number.isFinite) ? tf : null;
      ["en", "sv", "de"].forEach((l) => { OV[l] = (j.texts && j.texts[l]) || {}; });
      if ($("#couponRow")) $("#couponRow").hidden = !j.coupons;
      if (j.saveBookings) $$('[data-i18n="bk.fine"]').forEach((el) => { el.dataset.i18n = "bk.fineSaved"; });
      applyLang(lang);
    } catch { /* no dashboard on this host */ }
  }

  // ---------- popular routes ----------
  function renderRoutes() {
    const wrap = $("#routes");
    if (!wrap) return;
    wrap.textContent = "";
    ROUTES.forEach(([fromId, toId]) => {
      const a = byId[fromId], b = byId[toId];
      if (!a || !b) return;
      const e = estimate(a, b);
      const fare = fareFor(a, b);
      const btn = document.createElement("button");
      btn.type = "button";
      btn.className = "route";
      const top = document.createElement("span");
      top.className = "route__path";
      const s1 = document.createElement("small"); s1.textContent = a.name;
      const s2 = document.createElement("b"); s2.textContent = b.name;
      top.append(s1, s2);
      const meta = document.createElement("span");
      meta.className = "route__meta";
      meta.textContent = `${t("js.approx")} ${e.km} km · ${formatDuration(e.min)}${fare ? ` · ${fare} kr` : ""}`;
      const go = document.createElement("span");
      go.className = "route__go";
      go.textContent = t("js.book");
      btn.append(top, meta, go);
      btn.addEventListener("click", () => prefill(fromId, toId));
      wrap.appendChild(btn);
    });
  }

  // ---------- destinations + area map ----------
  let activeCat = "all";
  let activeArea = null;
  const areaCounts = PLACES.reduce((acc, p) => ((acc[p.area] = (acc[p.area] || 0) + 1), acc), {});

  function renderAreaMap() {
    const svg = $("#areaMap");
    if (!svg) return;
    MAP.renderAreas(svg, {
      areas: AREAS, active: activeArea, counts: areaCounts,
      onPick: (id) => {
        activeArea = activeArea === id ? null : id;
        renderAreaMap();
        renderPlaces();
        const pin = $(`#areaMap .map__pin.is-active`);
        if (pin) pin.focus({ preventScroll: true });
      },
    });
  }

  function renderPlaces() {
    const list = $("#placeGrid");
    if (!list) return;
    list.textContent = "";
    const note = $("#areaNote");
    if (activeArea) {
      note.textContent = `${t("js.areaShow")} ${AREAS[activeArea].name} · `;
      const all = document.createElement("button");
      all.type = "button";
      all.className = "linkish";
      all.textContent = t("js.areaAll");
      all.addEventListener("click", () => { activeArea = null; renderAreaMap(); renderPlaces(); });
      note.appendChild(all);
      note.hidden = false;
    } else {
      note.hidden = true;
    }
    PLACES.filter((p) => (activeCat === "all" || p.cat === activeCat) && (!activeArea || p.area === activeArea)).forEach((p) => {
      const li = document.createElement("li");
      li.className = `place place--${p.cat}`;
      const name = document.createElement("strong"); name.textContent = p.name;
      const area = document.createElement("span"); area.className = "place__area";
      const areaName = AREAS[p.area] ? AREAS[p.area].name : "";
      const fromKiruna = p.area === "kiruna" ? "" : ` · ${t("js.approx")} ${estimate(byId["kiruna-centre"], p).km} km`;
      area.textContent = `${areaName}${fromKiruna}`;
      const btn = document.createElement("button");
      btn.type = "button";
      btn.className = "place__btn";
      btn.textContent = t("js.bookHere");
      btn.setAttribute("aria-label", `${t("js.bookHere")}: ${p.name}`);
      btn.addEventListener("click", () => prefill(null, p.id));
      li.append(name, area, btn);
      list.appendChild(li);
    });
  }

  const filters = $("#filters");
  if (filters) {
    filters.addEventListener("click", (e) => {
      const chip = e.target.closest(".chip");
      if (!chip) return;
      activeCat = chip.dataset.cat;
      $$(".chip", filters).forEach((c) => {
        const on = c === chip;
        c.classList.toggle("is-on", on);
        c.setAttribute("aria-pressed", String(on));
      });
      renderPlaces();
    });
  }

  // ---------- northern lights (Kp) ----------
  let lastKp = null;
  function showKp(kp) {
    lastKp = kp;
    const card = $("#kpCard");
    if (!card) return;
    $("#kpValue").textContent = kp.toFixed(1);
    $("#kpVerdict").textContent = t(kp >= 4 ? "js.kp.high" : kp >= 2 ? "js.kp.mid" : "js.kp.low");
    $("#kpBar").style.width = `${Math.min(100, (kp / 9) * 100)}%`;
    card.hidden = false;
  }

  async function loadKp() {
    if (!CFG.auroraWidget || !window.fetch || !$("#kpCard")) return;
    const ctrl = new AbortController();
    const timer = setTimeout(() => ctrl.abort(), 6000);
    try {
      const res = await fetch("https://services.swpc.noaa.gov/json/planetary_k_index_1m.json", {
        signal: ctrl.signal, credentials: "omit", referrerPolicy: "no-referrer", cache: "no-store",
      });
      if (!res.ok) return;
      const rows = await res.json();
      if (!Array.isArray(rows) || !rows.length) return;
      const last = rows[rows.length - 1];
      const kp = Number(last.estimated_kp ?? last.kp_index);
      if (Number.isFinite(kp) && kp >= 0 && kp <= 9) showKp(kp);
    } catch { /* offline or blocked: widget stays hidden */ } finally {
      clearTimeout(timer);
    }
  }

  // ---------- hero video ----------
  function loadHeroVideo() {
    const v = $("#heroVideo");
    const saveData = navigator.connection && navigator.connection.saveData;
    if (!v || reduceMotion || saveData) return;
    const add = (src, type) => {
      const s = document.createElement("source");
      s.src = src; s.type = type;
      v.appendChild(s);
    };
    if (v.dataset.srcWebm) add(v.dataset.srcWebm, "video/webm");
    add(v.dataset.srcMp4, "video/mp4");
    v.addEventListener("canplay", () => { v.classList.add("is-ready"); v.play().catch(() => {}); }, { once: true });
    v.load();
  }

  // ---------- scroll reveal fallback (CSS scroll-driven animations do it where supported) ----------
  function initReveal() {
    if (reduceMotion || (window.CSS && CSS.supports("animation-timeline: view()"))) return;
    if (!("IntersectionObserver" in window)) return;
    document.documentElement.classList.add("io");
    const io = new IntersectionObserver((entries) => {
      entries.forEach((en) => { if (en.isIntersecting) { en.target.classList.add("is-in"); io.unobserve(en.target); } });
    }, { rootMargin: "0px 0px -8% 0px" });
    $$(".reveal").forEach((el) => io.observe(el));
  }

  // ---------- misc ----------
  const nav = $(".nav");
  const onScroll = () => nav.classList.toggle("is-scrolled", window.scrollY > 24);
  window.addEventListener("scroll", onScroll, { passive: true });
  onScroll();

  // Close the mobile menu after picking a link.
  $$("#menu a").forEach((a) => a.addEventListener("click", () => { try { $("#menu").hidePopover(); } catch { /* closed */ } }));

  $("#year").textContent = String(new Date().getFullYear());

  if (form.dataset.defaultFrom && byId[form.dataset.defaultFrom]) fromEl.value = byId[form.dataset.defaultFrom].name;
  if (form.dataset.defaultTo && byId[form.dataset.defaultTo]) toEl.value = byId[form.dataset.defaultTo].name;

  const urlLang = new URLSearchParams(location.search).get("lang");
  const navLang = (navigator.language || "").toLowerCase().slice(0, 2);
  applyLang(urlLang || store.get("lang") || (["sv", "de"].includes(navLang) ? navLang : "en"));
  renderAreaMap();
  initReveal();
  loadHeroVideo();
  loadKp();
  loadLive();

  if ("serviceWorker" in navigator && location.protocol === "https:") {
    window.addEventListener("load", () => {
      const swUrl = new URL("../sw.js", $('script[src*="main.js"]').src);
      navigator.serviceWorker.register(swUrl, { scope: new URL("./", swUrl).pathname }).catch(() => {});
    });
  }
})();
