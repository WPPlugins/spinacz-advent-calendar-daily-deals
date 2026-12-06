"use strict";
(() => {
  // src/link.ts
  function asksForCalendar(hash) {
    return /^#advent-calendar$/i.test(hash);
  }
  var INLINE_MARKER = "advent-calendar";
  function inlineMarker(doc) {
    return doc.getElementById(INLINE_MARKER);
  }
  function webAddress(url, base) {
    if (typeof url !== "string" || !url.trim()) return null;
    try {
      const parsed = new URL(url, base);
      return /^https?:$/.test(parsed.protocol) ? parsed.href : null;
    } catch {
      return null;
    }
  }

  // src/config.ts
  function readConfig(raw, pageLang, base) {
    if (raw === null || typeof raw !== "object") return null;
    const given = raw;
    const api = webAddress(given.api, base);
    if (!api) return null;
    const locale = typeof given.locale === "string" && given.locale.trim() ? given.locale : pageLang || "en";
    return {
      api,
      storeApi: webAddress(given.storeApi, base),
      cartUrl: webAddress(given.cartUrl, base),
      locale,
      inline: given.inline === true
    };
  }
  function endpoint(base, route, query = {}) {
    const url = new URL(base);
    const restRoute = url.searchParams.get("rest_route");
    if (restRoute !== null) url.searchParams.set("rest_route", `${restRoute.replace(/\/+$/, "")}/${route}`);
    else url.pathname = `${url.pathname.replace(/\/+$/, "")}/${route}`;
    for (const [name, value] of Object.entries(query)) url.searchParams.set(name, value);
    return url.href;
  }

  // src/text.ts
  var ENTITIES = {
    amp: "&",
    lt: "<",
    gt: ">",
    quot: '"',
    apos: "'",
    nbsp: "\xA0",
    hellip: "\u2026",
    ndash: "\u2013",
    mdash: "\u2014",
    lsquo: "\u2018",
    rsquo: "\u2019",
    sbquo: "\u201A",
    ldquo: "\u201C",
    rdquo: "\u201D",
    bdquo: "\u201E",
    laquo: "\xAB",
    raquo: "\xBB",
    euro: "\u20AC",
    pound: "\xA3",
    yen: "\xA5",
    cent: "\xA2",
    times: "\xD7",
    middot: "\xB7",
    bull: "\u2022",
    copy: "\xA9",
    reg: "\xAE",
    trade: "\u2122",
    deg: "\xB0"
  };
  function decodeEntity(entity, name) {
    var _a;
    if (name[0] !== "#") return (_a = ENTITIES[name.toLowerCase()]) != null ? _a : entity;
    const point = name[1] === "x" || name[1] === "X" ? parseInt(name.slice(2), 16) : parseInt(name.slice(1), 10);
    return point > 0 && point <= 1114111 ? String.fromCodePoint(point) : entity;
  }
  function plainText(html) {
    return html.replace(/<\/?(?:br|p|div|li)\b[^>]*>/gi, " ").replace(/<[^>]*>/g, "").replace(/&(#x[0-9a-f]+|#\d+|[a-z]+);/gi, decodeEntity).replace(/[ \t\r\n]+/g, " ").trim();
  }

  // src/cart.ts
  var TIMEOUT_MS = 1e4;
  function record(value) {
    return value !== null && typeof value === "object" ? value : {};
  }
  function cartAnswer(status, body) {
    const data = record(body);
    const ok = status >= 200 && status < 300;
    const coupons = (Array.isArray(data.coupons) ? data.coupons : []).map((coupon) => record(coupon).code).filter((code) => typeof code === "string").map((code) => code.toLowerCase());
    const message = !ok && typeof data.message === "string" ? plainText(data.message) || null : null;
    return { ok, message, coupons };
  }
  function nonceRefused(status, body) {
    const code = record(body).code;
    return (status === 401 || status === 403) && typeof code === "string" && code.includes("nonce");
  }
  function hasCoupon(coupons, code) {
    return coupons.includes(code.trim().toLowerCase());
  }
  var StoreCart = class {
    constructor(storeApi, fetcher = (url, init) => fetch(url, init)) {
      this.nonce = "";
      this.base = storeApi;
      this.fetcher = fetcher;
    }
    async cart() {
      const reply = await this.call("cart", { method: "GET" });
      return cartAnswer(reply.status, reply.body);
    }
    addItem(productId) {
      return this.post("cart/add-item", { id: productId, quantity: 1 });
    }
    /** Applies `code` unless the cart, as `current` shows it or as read now, has it already. */
    async applyCoupon(code, current) {
      const cart = current != null ? current : await this.cart();
      if (cart.ok && hasCoupon(cart.coupons, code)) return cart;
      return this.post("cart/apply-coupon", { code });
    }
    async post(route, body) {
      if (!this.nonce) await this.call("cart", { method: "GET" });
      let reply = await this.call(route, this.postInit(body));
      if (nonceRefused(reply.status, reply.body)) {
        await this.call("cart", { method: "GET" });
        reply = await this.call(route, this.postInit(body));
      }
      return cartAnswer(reply.status, reply.body);
    }
    postInit(body) {
      return {
        method: "POST",
        headers: { "Content-Type": "application/json", Nonce: this.nonce },
        body: JSON.stringify(body)
      };
    }
    async call(route, init) {
      const abort = new AbortController();
      const timer = setTimeout(() => abort.abort(), TIMEOUT_MS);
      try {
        const response = await this.fetcher(endpoint(this.base, route), {
          credentials: "same-origin",
          ...init,
          signal: abort.signal
        });
        const nonce = response.headers.get("Nonce");
        if (nonce) this.nonce = nonce;
        return { status: response.status, body: await response.json().catch(() => null) };
      } catch {
        return { status: 0, body: null };
      } finally {
        clearTimeout(timer);
      }
    }
  };
  function refreshMiniCart() {
    document.body.dispatchEvent(new CustomEvent("wc-blocks_added_to_cart", { bubbles: true, cancelable: true }));
    const jQuery = window.jQuery;
    if (typeof jQuery === "function") jQuery(document.body).trigger("wc_fragment_refresh");
  }

  // src/i18n.ts
  function wpI18n() {
    var _a, _b;
    return (_b = (_a = globalThis.wp) == null ? void 0 : _a.i18n) != null ? _b : {};
  }
  function __(text, domain) {
    const i18n = wpI18n();
    return typeof i18n.__ === "function" ? i18n.__(text, domain) : text;
  }
  function _n(single, plural, number, domain) {
    const i18n = wpI18n();
    if (typeof i18n._n === "function") return i18n._n(single, plural, number, domain);
    return number === 1 ? single : plural;
  }
  function sprintf(format, ...args) {
    const i18n = wpI18n();
    return typeof i18n.sprintf === "function" ? i18n.sprintf(format, ...args) : formatText(format, args);
  }
  function formatText(format, args) {
    let next = 0;
    return format.replace(/%(?:(\d+)\$)?([sd%])/g, (match, position, type) => {
      if (type === "%") return "%";
      const value = args[position ? Number(position) - 1 : next++];
      if (value === void 0) return match;
      return type === "d" ? String(Math.trunc(Number(value))) : String(value);
    });
  }
  function aroundSlot(text) {
    const slot = /%(?:1\$)?s/.exec(text);
    if (!slot) return [`${text} `, ""];
    return [text.slice(0, slot.index), text.slice(slot.index + slot[0].length)];
  }

  // src/page.ts
  function placement(bodyClasses, hidden, sheetOpen) {
    const away = bodyClasses.contains("woocommerce-cart") || bodyClasses.contains("woocommerce-checkout");
    return { away, measure: !away && !hidden && !sheetOpen };
  }

  // src/theme.ts
  var DEFAULT_THEME = {
    name: "Classic",
    colors: {
      surface: "#fffaf0",
      text: "#2b1d14",
      muted: "#6b5a4b",
      accent: "#a3161a",
      accentText: "#ffffff",
      gold: "#c9a24a",
      window: "#ffffff",
      windowText: "#2b1d14",
      today: "#a3161a",
      todayText: "#ffffff"
    },
    font: "serif",
    decorations: {
      lights: { enabled: true, colors: ["#ff3b30", "#ffcc00", "#34c759", "#0a84ff", "#ff9f0a"], size: "medium", animation: "twinkle" },
      snow: { enabled: false, amount: 20, color: "#ffffff" },
      baubles: true,
      stars: false
    },
    windows: { shape: "rounded", style: "ribbon", openAnimation: "doors" },
    texts: { title: "Advent calendar", nudge: "Today's window is waiting" },
    button: {
      icon: "gift",
      label: "Calendar",
      size: 64,
      position: "bottom-left",
      shape: "pill",
      animation: "glow",
      badge: "day",
      background: "#a3161a",
      foreground: "#ffffff"
    }
  };
  var HEX = /^#[0-9a-f]{6}$/i;
  var CHOICES = {
    font: ["system", "serif", "elegant", "rounded", "playful"],
    "decorations.lights.size": ["small", "medium", "large"],
    "decorations.lights.animation": ["twinkle", "chase", "steady"],
    "windows.shape": ["rounded", "square", "circle"],
    "windows.style": ["solid", "outline", "ribbon"],
    "windows.openAnimation": ["doors", "flip", "fade"],
    "button.icon": ["gift", "tree", "star", "calendar"],
    "button.position": ["bottom-left", "bottom-right", "none"],
    "button.shape": ["pill", "round"],
    "button.animation": ["none", "glow", "bounce", "wiggle"],
    "button.badge": ["day", "new", "none"]
  };
  var RANGES = {
    "decorations.snow.amount": [5, 60],
    "button.size": [48, 96]
  };
  function record2(value) {
    return value !== null && typeof value === "object" && !Array.isArray(value) ? value : {};
  }
  function fit(raw, fallback, path) {
    var _a;
    if (Array.isArray(fallback)) {
      const colors = Array.isArray(raw) ? raw.filter((c) => typeof c === "string" && HEX.test(c)).slice(0, 6) : [];
      return colors.length ? colors : fallback;
    }
    if (fallback !== null && typeof fallback === "object") {
      const source = record2(raw);
      const result = {};
      for (const [key, value] of Object.entries(fallback)) result[key] = fit(source[key], value, path ? `${path}.${key}` : key);
      return result;
    }
    if (typeof fallback === "boolean") return typeof raw === "boolean" ? raw : fallback;
    if (typeof fallback === "number") {
      const [low, high] = (_a = RANGES[path]) != null ? _a : [fallback, fallback];
      return typeof raw === "number" && Number.isFinite(raw) ? Math.min(Math.max(Math.round(raw), low), high) : fallback;
    }
    if (typeof raw !== "string") return fallback;
    const choices = CHOICES[path];
    if (choices) return choices.includes(raw) ? raw : fallback;
    if (HEX.test(String(fallback))) return HEX.test(raw) ? raw.toLowerCase() : fallback;
    return Array.from(raw).slice(0, 60).join("");
  }
  function sanitizeTheme(raw) {
    return fit(raw, DEFAULT_THEME, "");
  }
  var FONT_STACKS = {
    system: 'system-ui,-apple-system,"Segoe UI",Roboto,Arial,sans-serif',
    serif: 'Georgia,"Times New Roman",Times,serif',
    elegant: '"Didot","Bodoni 72","Bodoni MT","Book Antiqua",Palatino,Georgia,serif',
    rounded: 'ui-rounded,"SF Pro Rounded","Nunito","Varela Round","Trebuchet MS",system-ui,sans-serif',
    playful: '"Comic Neue","Chalkboard SE","Comic Sans MS","Marker Felt",ui-rounded,system-ui,sans-serif'
  };
  function rgb(color) {
    return [parseInt(color.slice(1, 3), 16), parseInt(color.slice(3, 5), 16), parseInt(color.slice(5, 7), 16)];
  }
  function mix(a, b, t) {
    const [ar, ag, ab] = rgb(a);
    const [br, bg, bb] = rgb(b);
    const channel = (x, y) => Math.round(x * t + y * (1 - t)).toString(16).padStart(2, "0");
    return `#${channel(ar, br)}${channel(ag, bg)}${channel(ab, bb)}`;
  }
  function alpha(color, a) {
    const [r, g, b] = rgb(color);
    return `rgba(${r},${g},${b},${a})`;
  }
  function luminance(color) {
    const [r, g, b] = rgb(color).map((c) => {
      const s = c / 255;
      return s <= 0.04045 ? s / 12.92 : ((s + 0.055) / 1.055) ** 2.4;
    });
    return 0.2126 * r + 0.7152 * g + 0.0722 * b;
  }
  function contrast(a, b) {
    const [high, low] = [luminance(a), luminance(b)].sort((x, y) => y - x);
    return (high + 0.05) / (low + 0.05);
  }
  var BULB = { small: 7, medium: 10, large: 14 };
  function themeVars(theme) {
    const c = theme.colors;
    const b = theme.button;
    const light = luminance(c.surface) > 0.4;
    const vars = [
      ["surface", c.surface],
      ["text", c.text],
      ["muted", c.muted],
      ["accent", c.accent],
      ["accent-text", c.accentText],
      ["gold", c.gold],
      ["gold-a", alpha(c.gold, 0.55)],
      ["gold-text", contrast("#1b1b1b", c.gold) >= contrast("#ffffff", c.gold) ? "#1b1b1b" : "#ffffff"],
      ["win", c.window],
      ["win-text", c.windowText],
      ["today", c.today],
      ["today-text", c.todayText],
      ["line", mix(c.text, c.surface, 0.16)],
      ["soft", mix(c.text, c.surface, 0.06)],
      ["faint", mix(c.muted, c.surface, 0.6)],
      ["wire", light ? "#2f3a2c" : "#c8ced6"],
      ["font", FONT_STACKS[theme.font]],
      ["btn", b.background],
      ["btn-text", b.foreground],
      ["btn-glow", alpha(c.gold, 0.6)],
      ["btn-size", `${b.size}px`],
      ["bulb", `${BULB[theme.decorations.lights.size]}px`],
      ["snow", theme.decorations.snow.color]
    ];
    return `:host{${vars.map(([name, value]) => `--${name}:${value}`).join(";")}}`;
  }

  // src/time.ts
  var dayFormats = /* @__PURE__ */ new Map();
  function localeCandidates(locale) {
    var _a;
    const parts = locale.trim().replace(/_/g, "-").split("-").filter(Boolean);
    const tags = [parts.join("-"), parts.slice(0, 2).join("-"), (_a = parts[0]) != null ? _a : "", "en"];
    return [...new Set(tags.filter(Boolean))];
  }
  function dayFormat(locale) {
    let format = dayFormats.get(locale);
    if (format) return format;
    for (const tag of localeCandidates(locale)) {
      try {
        format = new Intl.DateTimeFormat(tag, { day: "numeric", month: "long", timeZone: "UTC" });
        break;
      } catch {
        continue;
      }
    }
    format != null ? format : format = new Intl.DateTimeFormat("en", { day: "numeric", month: "long", timeZone: "UTC" });
    dayFormats.set(locale, format);
    return format;
  }
  function dayLabel(isoDate, locale) {
    const [year, month, day] = isoDate.split("-").map(Number);
    if (!year || !month || !day) return isoDate;
    return dayFormat(locale).format(new Date(Date.UTC(year, month - 1, day))).replace(/ /g, "\xA0");
  }
  function countdown(seconds) {
    const total = Math.max(0, Math.floor(seconds));
    const days = Math.floor(total / 86400);
    const rest = total % 86400;
    const hh = String(Math.floor(rest / 3600)).padStart(2, "0");
    const mm = String(Math.floor(rest % 3600 / 60)).padStart(2, "0");
    const ss = String(rest % 60).padStart(2, "0");
    const clock = `${hh}:${mm}:${ss}`;
    if (days === 0) return clock;
    /* translators: %d: whole days left, shown before the hours, minutes and seconds (04:12:09) */
    return `${sprintf(_n("%d day", "%d days", days, "spinacz-advent-calendar-daily-deals"), days)} ${clock}`;
  }
  function codeTerms(offer, dayText) {
    /* translators: %s: the code's day, as "December 3" */
    const when = offer.expired ? sprintf(__("The code was valid only on %s", "spinacz-advent-calendar-daily-deals"), dayText) : null;
    const terms = [when != null ? when : __("The code works today only, until 23:59", "spinacz-advent-calendar-daily-deals")];
    if (offer.forProduct) terms.push(__("on the product of the day", "spinacz-advent-calendar-daily-deals"));
    /* translators: %s: the smallest order, as "$50.00" */
    if (offer.minOrder) terms.push(sprintf(__("for orders from %s", "spinacz-advent-calendar-daily-deals"), offer.minOrder));
    return `${terms.join(", ")}.`;
  }
  function remaining(serverSeconds, elapsedMs) {
    return Math.max(0, serverSeconds - elapsedMs / 1e3);
  }
  function windowTitle(day, opened, locale) {
    /* translators: %d: the window's number */
    if (day.state === "today" && opened) return sprintf(__("Window %d, today, opened", "spinacz-advent-calendar-daily-deals"), day.n);
    /* translators: %d: the window's number */
    if (day.state === "today") return sprintf(__("Window %d, today, ready to open", "spinacz-advent-calendar-daily-deals"), day.n);
    /* translators: %d: the window's number */
    if (day.state === "past" && opened) return sprintf(__("Window %d, opened", "spinacz-advent-calendar-daily-deals"), day.n);
    /* translators: %d: the window's number */
    if (day.state === "past") return sprintf(__("Window %d, missed", "spinacz-advent-calendar-daily-deals"), day.n);
    const date = dayLabel(day.date, locale);
    /* translators: 1: the window's number, 2: its date, as "December 9" */
    return sprintf(__("Window %1$d, opens on %2$s", "spinacz-advent-calendar-daily-deals"), day.n, date);
  }
  function daysBetween(from, to) {
    const utc = (iso) => {
      const [year, month, day] = iso.split("-").map(Number);
      return Date.UTC(year != null ? year : 0, (month != null ? month : 1) - 1, day != null ? day : 1);
    };
    return Math.round((utc(to) - utc(from)) / 864e5);
  }
  function lockedMessage(day, today, locale) {
    const days = daysBetween(today, day.date);
    /* translators: %d: the window's number */
    if (days <= 1) return sprintf(__("Window %d opens tomorrow.", "spinacz-advent-calendar-daily-deals"), day.n);
    /* translators: 1: the window's number, 2: days until it opens, 3: its date, as "December 9" */
    const text = _n("Window %1$d opens in %2$d day, on %3$s.", "Window %1$d opens in %2$d days, on %3$s.", days, "spinacz-advent-calendar-daily-deals");
    return sprintf(text, day.n, days, dayLabel(day.date, locale));
  }
  function mergeOpened(stored, fromServer = []) {
    let local = [];
    try {
      local = JSON.parse(stored != null ? stored : "[]");
    } catch {
      local = [];
    }
    const all = [...Array.isArray(local) ? local : [], ...fromServer];
    const dates = all.filter((d) => typeof d === "string" && /^\d{4}-\d{2}-\d{2}$/.test(d));
    return [...new Set(dates)].sort();
  }
  function newVisitorId(random = Math.random) {
    let id = "";
    const alphabet = "abcdefghijklmnopqrstuvwxyz0123456789";
    for (let i = 0; i < 20; i += 1) id += alphabet[Math.floor(random() * alphabet.length)];
    return id;
  }
  function todayNumber(state) {
    var _a, _b, _c;
    if ((state == null ? void 0 : state.phase) !== "running" || !state.today) return null;
    return (_c = (_b = (_a = state.days) == null ? void 0 : _a.find((day) => day.date === state.today)) == null ? void 0 : _b.n) != null ? _c : null;
  }
  function badgeText(state, todayOpened, badge, short = false) {
    if (badge === "none" || !state) return null;
    if (state.phase === "teaser") {
      return short ? __("Soon", "spinacz-advent-calendar-daily-deals") : __("Coming soon", "spinacz-advent-calendar-daily-deals");
    }
    const n = todayNumber(state);
    if (n === null || todayOpened) return null;
    if (badge === "new") return __("1 new", "spinacz-advent-calendar-daily-deals");
    /* translators: %d: the number of today's window, on the calendar button's small badge */
    if (short) return sprintf(__("Day %d", "spinacz-advent-calendar-daily-deals"), n);
    /* translators: %d: the number of today's window, on the calendar button's badge */
    return sprintf(__("Window %d today", "spinacz-advent-calendar-daily-deals"), n);
  }
  function sampleState() {
    const days = [];
    for (let n = 1; n <= 24; n += 1) {
      days.push({
        n,
        date: `2026-12-${String(n).padStart(2, "0")}`,
        state: n < 7 ? "past" : n === 7 ? "today" : "future"
      });
    }
    return {
      visible: true,
      phase: "running",
      storeName: __("Your store", "spinacz-advent-calendar-daily-deals"),
      today: "2026-12-07",
      startsOn: "2026-12-01",
      endsOn: "2026-12-24",
      secondsToMidnight: 5 * 3600 + 12 * 60,
      days,
      opened: ["2026-12-01", "2026-12-02", "2026-12-04", "2026-12-05", "2026-12-06"]
    };
  }
  function sampleOffer(day) {
    return {
      date: day.date,
      n: day.n,
      expired: day.state === "past",
      discount: "-15%",
      kind: "percent",
      code: `ADVENT${String(day.n).padStart(2, "0")}SAMPL`,
      message: __("Your deal of the day shows here.", "spinacz-advent-calendar-daily-deals"),
      product: null
    };
  }

  // src/main.ts
  var STYLE = `
:host{all:initial}
*{box-sizing:border-box}
.launch{position:fixed;left:16px;bottom:calc(16px + var(--lift,0px));z-index:2147482000;display:inline-flex;align-items:center;gap:12px;
  padding:6px 22px 6px 6px;border-radius:999px;border:2px solid var(--gold);background:var(--btn);color:var(--btn-text);
  font:700 16px/1.15 var(--font);cursor:pointer;box-shadow:0 10px 30px rgba(0,0,0,.28);
  -webkit-tap-highlight-color:transparent;transition:transform .2s ease}
.launch:hover{transform:translateY(-2px) scale(1.03)}
.launch:focus-visible{outline:3px solid var(--gold);outline-offset:3px}
.launch .disc{position:relative;width:var(--btn-size);height:var(--btn-size);flex:none;border-radius:50%;
  display:grid;place-items:center;background:rgba(255,255,255,.16)}
.launch .disc svg{width:52%;height:52%}
.launch .txt{display:flex;flex-direction:column;align-items:flex-start;gap:5px;text-align:left}
.launch .badge{padding:4px 9px;border-radius:999px;background:var(--gold);color:var(--gold-text);
  font-size:12px;font-weight:700;line-height:1;white-space:nowrap}
.launch .mini{position:absolute;left:22px;right:22px;top:-7px;display:flex;justify-content:space-between;pointer-events:none}
.launch .mini .bulb{--bulb:7px;position:relative}
:host([data-shape=round]) .launch{padding:0;gap:0}
:host([data-shape=round]) .launch .label{position:absolute;width:1px;height:1px;overflow:hidden;clip:rect(0 0 0 0)}
:host([data-shape=round]) .launch .txt{position:absolute;top:-12px;left:50%;transform:translateX(-50%)}
:host([data-shape=round]) .launch .mini{display:none}
.launch .corner{display:none;position:absolute;top:-11px;left:50%;transform:translateX(-50%);padding:4px 8px;border-radius:999px;
  background:var(--gold);color:var(--gold-text);font-size:11.5px;font-weight:700;line-height:1;white-space:nowrap;
  box-shadow:0 2px 6px rgba(0,0,0,.18)}
/* On a computer the button is a round icon with its badge (it sat over the store's own banner
   buttons as a pill); the label opens beside it on hover or keyboard focus. */
@media (min-width:481px){
  :host([data-shape=pill]) .launch{padding:6px;gap:0}
  :host([data-shape=pill]) .launch .txt{max-width:0;opacity:0;overflow:hidden;white-space:nowrap;
    transition:max-width .3s ease,opacity .2s ease,margin .3s ease}
  :host([data-shape=pill]) .launch:hover .txt,:host([data-shape=pill]) .launch:focus-visible .txt{max-width:260px;opacity:1;margin:0 18px 0 12px}
  :host([data-shape=pill]) .launch .mini{display:none}
  :host([data-shape=pill]) .launch .corner{display:block}
  :host([data-shape=pill]) .launch:hover .corner,:host([data-shape=pill]) .launch:focus-visible .corner{display:none}
}
:host([data-pos=bottom-right]) .launch{left:auto;right:16px}
:host([data-attn][data-anim=glow]) .launch{animation:glow 2.6s ease-in-out infinite}
:host([data-attn][data-anim=bounce]) .launch{animation:bounce 3.2s ease-in-out infinite}
:host([data-attn][data-anim=wiggle]) .launch .disc{animation:wiggle 3s ease-in-out infinite}
@keyframes glow{50%{box-shadow:0 10px 30px rgba(0,0,0,.28),0 0 26px 8px var(--btn-glow)}}
@keyframes bounce{0%,40%,100%{transform:translateY(0)}10%{transform:translateY(-14px)}20%{transform:translateY(0)}
  28%{transform:translateY(-6px)}}
@keyframes wiggle{0%,30%,100%{transform:rotate(0)}5%,15%{transform:rotate(-14deg)}10%,20%{transform:rotate(14deg)}25%{transform:rotate(-6deg)}}
.overlay{position:fixed;inset:0;z-index:2147483647;background:rgba(20,18,15,.45);display:flex;
  align-items:center;justify-content:center;padding:16px;font:400 15px/1.45 var(--font);color:var(--text)}
.sheet{position:relative;width:100%;max-width:540px;max-height:calc(100vh - 32px);overflow:auto;
  background:var(--surface);border-radius:16px;padding:22px 22px 20px;box-shadow:0 24px 60px rgba(0,0,0,.25)}
.sheet.lit{padding-top:46px}
.sheet>:not(.decor):not(.hint){position:relative;z-index:1}
.head{display:flex;align-items:flex-start;gap:12px;margin-bottom:16px}
.head .titles{flex:1}
.sheet.baubled .head .titles{padding-right:96px}
.kicker{font-size:12px;font-weight:700;letter-spacing:.08em;text-transform:uppercase;color:var(--accent)}
h2{margin:2px 0 0;font-size:21px;line-height:1.25;font-weight:700}
.close{flex:none;width:36px;height:36px;border-radius:50%;border:1px solid var(--line);background:var(--surface);
  cursor:pointer;display:grid;place-items:center;color:var(--text)}
.close:hover{border-color:var(--text)}
.close svg{width:16px;height:16px}
.grid{display:grid;grid-template-columns:repeat(6,minmax(0,1fr));gap:8px}
.win{appearance:none;position:relative;aspect-ratio:1;border-radius:12px;border:1px solid var(--line);background:var(--win);
  display:flex;flex-direction:column;align-items:center;justify-content:center;gap:2px;padding:4px;
  font:700 20px/1 var(--font);color:var(--win-text);cursor:pointer;transition:transform .15s ease}
.win .n{position:relative;padding:2px 5px;border-radius:8px;background-color:inherit}
.win small{position:relative;max-width:100%;overflow:hidden;text-overflow:ellipsis;white-space:nowrap;font-size:9.5px;font-weight:600;
  letter-spacing:0;padding:1px 2px;border-radius:6px;background-color:inherit}
:host([data-win-shape=square]) .win{border-radius:3px}
:host([data-win-shape=circle]) .win{border-radius:50%}
:host([data-win-style=outline]) .win:not(.today){background-color:transparent;border:1.5px solid var(--gold)}
:host([data-win-style=ribbon]) .win:not(.past):not(.opened){background-image:
  linear-gradient(90deg,transparent calc(50% - 3px),var(--gold) calc(50% - 3px),var(--gold) calc(50% + 3px),transparent calc(50% + 3px)),
  linear-gradient(transparent calc(50% - 3px),var(--gold) calc(50% - 3px),var(--gold) calc(50% + 3px),transparent calc(50% + 3px))}
.win.past{background-color:var(--soft);color:var(--faint);border-color:var(--line)}
.win.future{color:var(--win-text)}
.win.future svg{width:12px;height:12px}
.win.today{background-color:var(--today);border-color:var(--gold);color:var(--today-text);box-shadow:inset 0 0 0 2px var(--gold)}
.win:hover{transform:translateY(-1px)}
.win:active{transform:scale(.96)}
.win.past.missed{border-style:dashed}
.win.opened{background-color:var(--soft);border:1px solid var(--gold);color:var(--text);background-image:none}
.win.today.opened{box-shadow:inset 0 0 0 2px var(--gold)}
.win .ico{position:relative;display:block;line-height:0}
.win.opened svg{width:14px;height:14px;color:var(--accent)}
.win.busy{opacity:.7;cursor:progress}
.win.shake{animation:shake .42s ease}
@keyframes shake{20%,60%{transform:translateX(-4px) rotate(-2deg)}40%,80%{transform:translateX(4px) rotate(2deg)}}
.teaser{text-align:center;margin:4px 0 18px}
.teaser .clock{font:700 30px/1.1 ui-monospace,SFMono-Regular,Menlo,monospace;letter-spacing:.02em;margin-top:6px}
.muted{color:var(--muted);font-size:13.5px}
.offer{display:grid;gap:14px}
.discount{font-size:42px;line-height:1;font-weight:800;color:var(--accent);letter-spacing:-.01em}
.discount.wide{font-size:30px;line-height:1.1}
.codebox{display:flex;align-items:center;gap:10px;flex-wrap:wrap;padding:12px;border:1.5px dashed var(--gold);
  border-radius:12px;background:var(--win);color:var(--win-text)}
.code{flex:1;min-width:150px;font:700 20px/1.2 ui-monospace,SFMono-Regular,Menlo,monospace;letter-spacing:.06em}
.btn{appearance:none;display:inline-flex;align-items:center;justify-content:center;gap:6px;padding:10px 16px;
  border-radius:10px;border:1px solid var(--accent);background:var(--accent);color:var(--accent-text);cursor:pointer;
  font:600 14px/1 var(--font);text-decoration:none}
.btn:hover{filter:brightness(1.08)}
.btn.ghost{background:var(--surface);color:var(--text);border-color:var(--line)}
.btn.ghost:hover{border-color:var(--text);filter:none}
.btn:disabled{opacity:.6;cursor:default}
.product{display:flex;gap:12px;align-items:center;padding:12px;border:1px solid var(--line);border-radius:12px;
  background:var(--win);color:var(--win-text)}
.product img{width:72px;height:72px;object-fit:cover;border-radius:8px;flex:none;background:var(--soft)}
.product .info{flex:1;min-width:0}
.product strong{display:block;font-size:14.5px;line-height:1.3}
.product .price{font-size:14px;opacity:.75;margin:2px 0 8px}
.message{margin:0;font-size:15px}
.status{font-size:13px;opacity:.75;min-height:18px}
.back{margin-top:4px}
.shop{display:flex;flex-wrap:wrap;align-items:center;gap:8px 12px}
.shop .btn{padding:12px 20px;font-size:15px}
.shop .status{min-height:0}
.nudge{position:fixed;left:16px;bottom:calc(var(--btn-size) + 40px + var(--lift,0px));z-index:2147482000;display:flex;align-items:center;
  max-width:calc(100vw - 32px);padding:2px 2px 2px 12px;border-radius:12px;background:var(--btn);color:var(--btn-text);
  box-shadow:0 8px 24px rgba(0,0,0,.18);font:600 14px/1.3 var(--font);animation:rise .35s ease-out}
.nudge::after{content:"";position:absolute;left:30px;bottom:-5px;width:10px;height:10px;background:var(--btn);transform:rotate(45deg)}
:host([data-pos=bottom-right]) .nudge{left:auto;right:16px}
:host([data-pos=bottom-right]) .nudge::after{left:auto;right:30px}
.nudge button{appearance:none;border:0;background:none;color:inherit;font:inherit;cursor:pointer}
.nudge .go{padding:10px 6px 10px 2px;text-align:left}
.nudge .x{flex:none;width:36px;height:36px;display:grid;place-items:center;border-radius:10px}
.nudge .x:hover{background:rgba(255,255,255,.14)}
.nudge .x svg{width:14px;height:14px}
.meta{display:flex;align-items:flex-end;justify-content:space-between;gap:8px 16px;flex-wrap:wrap;margin:0 0 12px}
.progress{flex:1 1 160px;font-size:13px;font-weight:600}
.bar{height:6px;border-radius:999px;background:var(--soft);margin-top:6px;overflow:hidden}
.bar span{display:block;height:100%;background:var(--gold);border-radius:inherit;transition:width .6s ease-out}
.next{font-size:13px;color:var(--muted);white-space:nowrap}
.next b{font:700 14px/1 ui-monospace,SFMono-Regular,Menlo,monospace;color:var(--text);font-variant-numeric:tabular-nums}
.hint{position:sticky;z-index:2;bottom:0;width:fit-content;max-width:100%;margin:12px auto 0;padding:10px 14px;border-radius:10px;
  background:var(--text);color:var(--surface);font-size:13.5px;text-align:center;box-shadow:0 6px 18px rgba(0,0,0,.18);animation:rise .25s ease-out}
.hint:empty{display:none}
.reveal{position:relative;perspective:1400px}
.doors{position:absolute;inset:-4px;z-index:2;display:flex;pointer-events:none}
.door{flex:1;position:relative;background:var(--today);border:2px solid var(--gold);backface-visibility:hidden;
  box-shadow:inset 0 0 0 6px var(--today),inset 0 0 0 7px var(--gold-a);animation:.8s cubic-bezier(.45,0,.25,1) .3s forwards}
.door.l{border-radius:12px 0 0 12px;transform-origin:left center;animation-name:door-l}
.door.r{border-radius:0 12px 12px 0;transform-origin:right center;animation-name:door-r}
.door.one{border-radius:12px;transform-origin:left center;animation-name:door-l;animation-duration:1s}
.door::after{content:"";position:absolute;top:50%;width:8px;height:8px;margin-top:-4px;border-radius:50%;background:var(--gold)}
.door.l::after{right:12px}
.door.r::after{left:12px}
.door.one::after{right:16px}
.doors .num{position:absolute;left:50%;top:50%;transform:translate(-50%,-50%);z-index:1;color:var(--today-text);
  font:800 44px/1 var(--font);animation:fade .25s .15s forwards}
@keyframes door-l{75%{opacity:1}to{transform:rotateY(-108deg);opacity:0}}
@keyframes door-r{75%{opacity:1}to{transform:rotateY(108deg);opacity:0}}
@keyframes fade{to{opacity:0}}
.reveal.opening .offer{animation:appear .55s .5s both}
.reveal.opening.anim-fade .offer{animation:appear .6s .05s both}
@keyframes appear{from{opacity:0;transform:scale(.97)}}
@keyframes rise{from{opacity:0;transform:translateY(6px)}}
.snow{position:absolute;inset:0;z-index:3;overflow:hidden;pointer-events:none}
.flake{position:absolute;top:-12px;border-radius:50%;background:#fff;box-shadow:0 0 0 1px var(--gold-a);
  animation:fall linear forwards}
@keyframes fall{to{transform:translate(var(--dx),110vh);opacity:.15}}
.decor{position:absolute;pointer-events:none;z-index:0}
.garland{top:0;left:0;right:0;display:flex;padding:0 4px}
.garland .seg{flex:1;position:relative;height:18px;border-bottom:2px solid var(--wire);border-radius:0 0 50% 50%/0 0 100% 100%}
.garland .bulb{position:absolute;left:50%;top:17px;margin-left:calc(var(--bulb)/-2)}
.garland .seg:nth-child(odd) .bulb{transform:rotate(-10deg)}
.garland .seg:nth-child(even) .bulb{transform:rotate(10deg)}
.bulb{display:block;width:var(--bulb);height:calc(var(--bulb)*1.45);border-radius:50% 50% 50% 50%/40% 40% 60% 60%;
  background:var(--c);box-shadow:0 0 calc(var(--bulb)*.9) calc(var(--bulb)*.25) var(--c);transform-origin:50% 0}
.bulb::before{content:"";position:absolute;left:50%;top:calc(var(--bulb)*-.35);width:calc(var(--bulb)*.6);
  height:calc(var(--bulb)*.45);margin-left:calc(var(--bulb)*-.3);border-radius:2px;background:var(--wire)}
:host([data-lights=twinkle]) .bulb{animation:twinkle 1.9s ease-in-out infinite}
:host([data-lights=chase]) .bulb{animation:chase 1.8s steps(1,end) infinite}
@keyframes twinkle{50%{opacity:.35;box-shadow:none}}
@keyframes chase{0%{opacity:1}34%{opacity:.3;box-shadow:none}}
.baubles{top:0;right:60px;display:flex;gap:12px;align-items:flex-start}
.bauble{display:flex;flex-direction:column;align-items:center;transform-origin:50% 0;animation:swing 4s ease-in-out infinite}
.bauble i{display:block;width:1px;background:var(--gold)}
.bauble b{position:relative;display:block;width:20px;height:20px;border-radius:50%;margin-top:4px;
  background:radial-gradient(circle at 34% 32%,rgba(255,255,255,.8),rgba(255,255,255,0) 42%),var(--c)}
.bauble b::before{content:"";position:absolute;top:-5px;left:50%;width:8px;height:6px;margin-left:-4px;border-radius:2px;background:var(--gold)}
@keyframes swing{0%,100%{transform:rotate(-4deg)}50%{transform:rotate(4deg)}}
.stars{inset:0}
.star{position:absolute;width:var(--s);height:var(--s);background:var(--gold);opacity:.5;
  clip-path:polygon(50% 0,61% 35%,98% 35%,68% 57%,79% 91%,50% 70%,21% 91%,32% 57%,2% 35%,39% 35%);
  animation:sparkle 3.4s ease-in-out infinite}
@keyframes sparkle{50%{opacity:.15;transform:scale(.7)}}
.ambient{inset:0;overflow:hidden}
.drift{position:absolute;top:-10px;border-radius:50%;background:var(--snow);opacity:.8;animation:drift linear infinite}
@keyframes drift{to{transform:translate(var(--dx),100vh)}}
.discount.expired{color:var(--faint)}
.codebox.expired{border-color:var(--line);background:var(--soft)}
.codebox.expired .code{text-decoration:line-through;opacity:.6}
.tag{font-size:12px;font-weight:600;padding:5px 9px;border-radius:999px;border:1px solid var(--line);color:var(--muted);background:var(--surface)}
.product a.plain{color:inherit;text-decoration:none}
.product a.plain:hover strong{color:var(--accent)}
:host([data-preview]) .launch,:host([data-preview]) .nudge{position:absolute}
:host([data-preview]) .overlay,:host([data-inline]) .overlay{position:relative;inset:auto;z-index:auto;display:block;background:none;padding:0}
:host([data-preview]) .sheet,:host([data-inline]) .sheet{max-height:none;margin:0 auto;box-shadow:0 12px 36px rgba(0,0,0,.16)}
:host([data-inline]) .sheet{border-radius:16px}
:host([data-inline]) .close{display:none}
:host([data-embedded]) .launch,:host([data-embedded]) .nudge{display:none}
@media (max-width:480px){
  .overlay{align-items:flex-end;padding:0}
  .sheet{border-radius:16px 16px 0 0;max-height:88vh;padding:18px 16px}
  .sheet.lit{padding-top:42px}
  h2{font-size:18px}
  .discount{font-size:36px}
  .discount.wide{font-size:26px}
  .grid{grid-template-columns:repeat(4,minmax(0,1fr))}
  .launch{left:12px;bottom:calc(12px + var(--lift,0px));font-size:15px;gap:10px;padding:5px 16px 5px 5px}
  .launch .disc{width:min(var(--btn-size),52px);height:min(var(--btn-size),52px)}
  :host([data-pos=bottom-right]) .launch{right:12px}
  .nudge{left:12px;bottom:calc(min(var(--btn-size),52px) + 34px + var(--lift,0px));max-width:calc(100vw - 24px)}
  :host([data-pos=bottom-right]) .nudge{right:12px}
}
:host([data-away]) .launch,:host([data-away]) .nudge{display:none}
@media (prefers-reduced-motion:reduce){
  *{animation:none!important;transition:none!important}
  .doors,.snow,.ambient{display:none}
}
`;
  var SVG = '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">';
  var ICONS = {
    gift: `${SVG}<rect x="3" y="8" width="18" height="13" rx="2"/><path d="M12 8v13M3 12h18M12 8c-2-3-6-3-6-1s3 1 6 1c3 0 6 1 6-1s-4-2-6 1"/></svg>`,
    tree: `${SVG}<path d="M12 2l4 5h-2.5l4 5H15l4.5 6h-15L9 12H6.5l4-5H8z"/><path d="M12 18v4"/></svg>`,
    star: `${SVG}<path d="M12 2.5l2.9 6.1 6.6.8-4.9 4.6 1.3 6.6L12 17.3l-5.9 3.3 1.3-6.6-4.9-4.6 6.6-.8z"/></svg>`,
    calendar: `${SVG}<rect x="3" y="5" width="18" height="16" rx="2"/><path d="M3 10h18M8 3v4M16 3v4M8 14h2M14 14h2M8 17h2"/></svg>`
  };
  var ICON_CLOSE = '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" aria-hidden="true"><path d="M6 6l12 12M18 6L6 18"/></svg>';
  var ICON_LOCK = `${SVG}<rect x="5" y="11" width="14" height="10" rx="2"/><path d="M8 11V8a4 4 0 0 1 8 0v3"/></svg>`;
  var ICON_OPENED = `${SVG}<path d="M4 11h16v10H4zM12 11v10M2 7h20v4H2zM12 7c-2-3-6-3-6-1s3 1 6 1c3 0 6 1 6-1s-4-2-6 1"/></svg>`;
  var STARS = [
    [6, 12, 10],
    [22, 6, 7],
    [48, 4, 9],
    [71, 9, 7],
    [92, 16, 11],
    [3, 46, 8],
    [96, 52, 8],
    [8, 84, 10],
    [37, 92, 7],
    [64, 95, 9],
    [90, 88, 10]
  ];
  function el(tag, attrs = {}, text) {
    const node = document.createElement(tag);
    for (const [key, value] of Object.entries(attrs)) node.setAttribute(key, value);
    if (text !== void 0) node.textContent = text;
    return node;
  }
  var hintTimer = 0;
  function say(hint, text) {
    clearTimeout(hintTimer);
    hint.textContent = "";
    void hint.offsetWidth;
    hint.textContent = text;
    hintTimer = window.setTimeout(() => {
      hint.textContent = "";
    }, 4e3);
  }
  function bottomLift(host) {
    const width = window.innerWidth;
    const height = window.innerHeight;
    let lift = 0;
    for (const x of [width * 0.08, width * 0.3, width * 0.5]) {
      for (const node of document.elementsFromPoint(x, height - 2)) {
        if (node === host) continue;
        for (let box = node; box && box !== document.body; box = box.parentElement) {
          const position = getComputedStyle(box).position;
          if (position !== "fixed" && position !== "sticky") continue;
          const rect = box.getBoundingClientRect();
          if (rect.bottom >= height - 2 && rect.width >= width / 2 && rect.height < height / 3) {
            lift = Math.max(lift, height - rect.top);
          }
          break;
        }
      }
    }
    return Math.min(Math.round(lift), 160);
  }
  function calm() {
    var _a;
    return !!((_a = window.matchMedia) == null ? void 0 : _a.call(window, "(prefers-reduced-motion: reduce)").matches);
  }
  function storage(key, value) {
    try {
      if (value !== void 0) localStorage.setItem(key, value);
      return localStorage.getItem(key);
    } catch {
      return null;
    }
  }
  var VISITOR_KEY = "advent-calendar:visitor";
  var OPENED_KEY = "advent-calendar:opened";
  var NUDGE_KEY = "advent-calendar:nudge";
  var PROBE_KEY = "advent-calendar:probe";
  var AdventCalendar = class _AdventCalendar {
    constructor(config2, preview = null, mount, inline = false) {
      this.theme = DEFAULT_THEME;
      this.state = null;
      this.stateAt = 0;
      this.overlay = null;
      this.timer = 0;
      this.clockTimer = 0;
      this.launch = null;
      this.nudge = null;
      this.nudgeQueued = false;
      this.lastFocus = null;
      this.opened = /* @__PURE__ */ new Set();
      this.offers = /* @__PURE__ */ new Map();
      this.visitorId = "";
      this.config = config2;
      this.preview = preview;
      this.inline = inline;
      this.cart = config2.storeApi && !preview ? new StoreCart(config2.storeApi) : null;
      this.host = el(
        "div",
        preview ? { "data-advent-calendar-preview": "", "data-preview": "" } : inline ? { "data-advent-calendar-inline": "", "data-inline": "" } : { "data-advent-calendar": "" }
      );
      this.root = this.host.attachShadow({ mode: "open" });
      const style = el("style");
      style.textContent = STYLE;
      this.themeStyle = el("style");
      this.root.append(style, this.themeStyle);
      this.setTheme(DEFAULT_THEME);
      if (mount) {
        mount.appendChild(this.host);
      } else {
        document.body.appendChild(this.host);
        this.watchPage();
        this.watchLinks();
        this.awaitInlineMarker();
      }
    }
    /** Where the page lets the button be: hidden in the cart and the checkout, above a bottom bar
     * elsewhere. The bars are measured again when the tab comes into view, on a resize, and a few
     * seconds after the start, as a theme's bars and banners often arrive late. */
    watchPage() {
      let lift = -1;
      const place = () => {
        this.mountInline();
        const where = placement(document.body.classList, document.hidden, this.overlay !== null);
        if (where.away !== this.host.hasAttribute("data-away")) {
          this.host.toggleAttribute("data-away", where.away);
          if (where.away) this.hideNudge();
        }
        if (!where.away && !where.measure) return;
        const next = where.away ? 0 : bottomLift(this.host);
        if (next !== lift) {
          lift = next;
          this.host.style.setProperty("--lift", `${next}px`);
        }
      };
      place();
      document.addEventListener("visibilitychange", place);
      for (const delay of [1500, 5e3]) window.setTimeout(place, delay);
      let resized = 0;
      window.addEventListener(
        "resize",
        () => {
          clearTimeout(resized);
          resized = window.setTimeout(place, 250);
        },
        { passive: true }
      );
    }
    setTheme(theme) {
      this.theme = theme;
      this.themeStyle.textContent = themeVars(theme);
      const lights = theme.decorations.lights;
      const attributes = {
        "data-pos": theme.button.position,
        "data-shape": theme.button.shape,
        "data-anim": theme.button.animation,
        "data-lights": lights.enabled ? lights.animation : "off",
        "data-win-shape": theme.windows.shape,
        "data-win-style": theme.windows.style
      };
      for (const [name, value] of Object.entries(attributes)) this.host.setAttribute(name, value);
      if (this.launch) this.renderLaunch();
      if (this.overlay) this.renderGrid();
    }
    visitor() {
      var _a;
      if (this.visitorId) return this.visitorId;
      let id = storage(VISITOR_KEY);
      if (!id || !/^[a-z0-9]{20}$/.test(id)) id = (_a = storage(VISITOR_KEY, newVisitorId())) != null ? _a : newVisitorId();
      this.visitorId = id;
      return id;
    }
    /** Remembers an opened day in the browser; the plugin keeps its own record of the visitor. */
    markOpened(day) {
      this.opened.add(day);
      if (!this.preview) storage(OPENED_KEY, JSON.stringify([...this.opened].sort()));
    }
    dayLabel(isoDate) {
      return dayLabel(isoDate, this.config.locale);
    }
    async load() {
      var _a;
      this.state = await fetchState(endpoint(this.config.api, "state", { visitor: this.visitor() }));
      this.stateAt = performance.now();
      if (!this.state || !this.state.visible) {
        (_a = this.launch) == null ? void 0 : _a.remove();
        this.launch = null;
        this.hideNudge();
        this.closeSheet();
        return;
      }
      this.opened = new Set(mergeOpened(storage(OPENED_KEY), this.state.opened));
      this.setTheme(sanitizeTheme(this.state.theme));
      if (this.inline) {
        if (this.overlay) this.renderGrid();
        else this.openSheet();
        this.scheduleRefresh();
        return;
      }
      this.renderLaunch();
      if (this.overlay) this.renderGrid();
      this.scheduleRefresh();
      this.queueNudge();
      this.openFromLink();
    }
    /** The page holds `<div id="advent-calendar">` (the shortcode's element): the grid is drawn
     * there for good, and the floating button keeps away from that page. */
    mountInline() {
      var _a;
      const marker = inlineMarker(document);
      if (marker && !marker.hasAttribute("data-advent-calendar-mounted")) {
        marker.setAttribute("data-advent-calendar-mounted", "");
        if (!((_a = marker.textContent) == null ? void 0 : _a.trim())) marker.textContent = "";
        void new _AdventCalendar(this.config, null, marker, true).load();
      }
      const embedded = !!(marker == null ? void 0 : marker.isConnected);
      if (embedded !== this.host.hasAttribute("data-embedded")) {
        this.host.toggleAttribute("data-embedded", embedded);
        if (embedded) this.hideNudge();
      }
    }
    /** The plugin says the page holds the shortcode, but its element is not there yet: a page
     * builder can draw it late (a tab, a popup), so the page is watched for it for a while. */
    awaitInlineMarker() {
      if (!this.config.inline || inlineMarker(document)) return;
      const watcher = new MutationObserver(() => {
        if (!inlineMarker(document)) return;
        watcher.disconnect();
        this.mountInline();
      });
      watcher.observe(document.body, { childList: true, subtree: true });
      window.setTimeout(() => watcher.disconnect(), 15e3);
    }
    /** A click on the store's own `#advent-calendar` link for this page opens the calendar at
     * once, without the fragment landing in the address; a link to another page goes on, and the
     * calendar opens there. */
    watchLinks() {
      document.addEventListener(
        "click",
        (event) => {
          var _a, _b;
          const target = event.target;
          const link = (_a = target == null ? void 0 : target.closest) == null ? void 0 : _a.call(target, "a[href]");
          if (!link || !asksForCalendar(link.hash) || !((_b = this.state) == null ? void 0 : _b.visible)) return;
          if (link.host !== location.host || link.pathname !== location.pathname) return;
          event.preventDefault();
          this.showCalendar();
        },
        true
      );
      window.addEventListener("hashchange", () => this.openFromLink());
    }
    /** The address carries `#advent-calendar`: the calendar opens, and the fragment goes so that
     * a reload or the back button does not open it again. */
    openFromLink() {
      var _a;
      if (this.preview || !((_a = this.state) == null ? void 0 : _a.visible) || !asksForCalendar(location.hash)) return;
      history.replaceState(history.state, "", location.pathname + location.search);
      this.showCalendar();
    }
    /** A calendar in a page changes height between the grid and a window: its top comes back
     * into view when the switch left it above the screen. */
    keepTopInView() {
      if (this.inline && this.host.getBoundingClientRect().top < 0) {
        this.host.scrollIntoView({ behavior: calm() ? "auto" : "smooth", block: "start" });
      }
    }
    /** The page's own calendar when it has one, otherwise the sheet. */
    showCalendar() {
      const marker = inlineMarker(document);
      if (marker) marker.scrollIntoView({ behavior: calm() ? "auto" : "smooth", block: "start" });
      else this.openSheet();
    }
    /** The admin preview: sample days, the 7th today and not yet opened. */
    showSample() {
      this.state = sampleState();
      this.stateAt = performance.now();
      this.opened = new Set(this.state.opened);
      this.offers.clear();
      if (this.preview === "launch") {
        this.renderLaunch();
        this.hideNudge();
        this.showNudge();
      } else if (this.overlay) {
        this.renderGrid();
      } else {
        this.openSheet();
      }
    }
    /** Reloads the state when the plugin's countdown to the start or to midnight runs out. */
    scheduleRefresh() {
      clearTimeout(this.timer);
      const state = this.state;
      if (!state) return;
      const seconds = state.phase === "teaser" ? state.secondsToStart : state.secondsToMidnight;
      if (seconds === void 0) return;
      const wait = Math.min(remaining(seconds, 0) * 1e3 + 1500, 6 * 3600 * 1e3);
      this.timer = window.setTimeout(() => void this.load(), wait);
    }
    todayWaiting() {
      const state = this.state;
      return (state == null ? void 0 : state.phase) === "running" && !!state.today && !this.opened.has(state.today);
    }
    renderLaunch() {
      var _a;
      if (this.preview === "sheet" || this.inline || !this.state) return;
      if (this.theme.button.position === "none") {
        (_a = this.launch) == null ? void 0 : _a.remove();
        this.launch = null;
        this.hideNudge();
        return;
      }
      if (!this.launch) {
        this.launch = el("button", { class: "launch", type: "button", "aria-haspopup": "dialog" });
        this.launch.addEventListener("click", () => {
          if (!this.preview) this.openSheet();
        });
        this.root.appendChild(this.launch);
      }
      const button = this.theme.button;
      const todayOpened = !!this.state.today && this.opened.has(this.state.today);
      const badge = badgeText(this.state, todayOpened, button.badge, button.shape === "round");
      const label = button.label || __("Calendar", "spinacz-advent-calendar-daily-deals");
      const launch = this.launch;
      launch.textContent = "";
      const disc = el("span", { class: "disc", "aria-hidden": "true" });
      disc.innerHTML = ICONS[button.icon];
      const text = el("span", { class: "txt" });
      text.appendChild(el("span", { class: "label" }, label));
      if (badge) text.appendChild(el("span", { class: "badge", "aria-hidden": "true" }, badge));
      launch.append(disc, text);
      const corner = badgeText(this.state, todayOpened, button.badge, true);
      if (corner) launch.appendChild(el("span", { class: "corner", "aria-hidden": "true" }, corner));
      if (this.theme.decorations.lights.enabled) launch.appendChild(this.lights("mini", 5));
      const long = badgeText(this.state, todayOpened, button.badge);
      launch.setAttribute("aria-label", long ? `${label}, ${long}` : label);
      if (badge || this.todayWaiting()) this.host.setAttribute("data-attn", "");
      else this.host.removeAttribute("data-attn");
    }
    /** One invitation a day, a few seconds after the button appears, and only while today's
     * window waits. Without browser storage there is no way to keep it to once a day: none. */
    queueNudge() {
      var _a;
      const today = (_a = this.state) == null ? void 0 : _a.today;
      if (this.nudgeQueued || this.nudge || !today || !this.todayWaiting()) return;
      if (this.host.hasAttribute("data-away")) return;
      if (storage(PROBE_KEY, "1") !== "1" || storage(NUDGE_KEY) === today) return;
      this.nudgeQueued = true;
      window.setTimeout(() => {
        this.nudgeQueued = false;
        if (this.overlay || !this.launch || !this.todayWaiting() || storage(NUDGE_KEY) === today) return;
        if (this.host.hasAttribute("data-away")) return;
        storage(NUDGE_KEY, today);
        this.showNudge();
      }, 3e3);
    }
    showNudge() {
      if (!this.launch) return;
      const nudge = el("div", { class: "nudge", role: "status" });
      const go = el(
        "button",
        { class: "go", type: "button" },
        this.theme.texts.nudge || __("Today's window is waiting", "spinacz-advent-calendar-daily-deals")
      );
      go.addEventListener("click", () => {
        if (!this.preview) this.openSheet();
      });
      const close = el("button", { class: "x", type: "button", "aria-label": __("Close", "spinacz-advent-calendar-daily-deals") });
      close.innerHTML = ICON_CLOSE;
      close.addEventListener("click", () => this.hideNudge());
      nudge.append(go, close);
      this.root.appendChild(nudge);
      this.nudge = nudge;
      if (this.preview) return;
      window.setTimeout(() => {
        if (this.nudge === nudge) this.hideNudge();
      }, 15e3);
    }
    hideNudge() {
      var _a;
      (_a = this.nudge) == null ? void 0 : _a.remove();
      this.nudge = null;
    }
    openSheet() {
      this.hideNudge();
      if (this.overlay) return;
      this.overlay = el("div", { class: "overlay" });
      if (!this.inline) {
        this.lastFocus = document.activeElement;
        this.overlay.addEventListener("click", (event) => {
          if (event.target === this.overlay) this.closeSheet();
        });
        this.overlay.addEventListener("keydown", (event) => {
          if (event.key === "Escape") this.closeSheet();
        });
      }
      this.root.appendChild(this.overlay);
      this.renderGrid();
      this.clockTimer = window.setInterval(() => {
        if (this.inline && !this.host.isConnected) {
          clearInterval(this.clockTimer);
          clearTimeout(this.timer);
          return;
        }
        this.paintClocks();
      }, 1e3);
    }
    closeSheet() {
      var _a;
      if (this.preview || this.inline && ((_a = this.state) == null ? void 0 : _a.visible)) {
        this.renderGrid();
        return;
      }
      clearInterval(this.clockTimer);
      if (!this.overlay) return;
      this.overlay.remove();
      this.overlay = null;
      if (this.lastFocus instanceof HTMLElement) this.lastFocus.focus();
    }
    /** Every countdown on the sheet: the plugin's seconds less the time since its answer. */
    paintClocks() {
      var _a;
      const elapsed = performance.now() - this.stateAt;
      (_a = this.overlay) == null ? void 0 : _a.querySelectorAll("[data-count]").forEach((node) => {
        node.textContent = countdown(remaining(Number(node.dataset.count), elapsed));
      });
    }
    clock(seconds) {
      return el("b", { "data-count": String(seconds) });
    }
    /** "Next in 05:12:09" while there is a window after today's; `text` holds the clock's `%s`. */
    nextLine(text) {
      const state = this.state;
      if ((state == null ? void 0 : state.phase) !== "running" || state.secondsToMidnight === void 0) return null;
      if (!state.today || !state.endsOn || state.today >= state.endsOn) return null;
      const [before, after] = aroundSlot(text);
      const line = el("div", { class: "next" });
      line.append(before, this.clock(state.secondsToMidnight), after);
      return line;
    }
    /** A string of lights: `garland` swags across the top of the sheet, `mini` sits on the
     * button. Colors take turns; twinkling bulbs keep out of step, chasing ones follow on. */
    lights(kind, count) {
      var _a;
      const lights = this.theme.decorations.lights;
      const string = el("span", { class: kind === "garland" ? "decor garland" : "mini", "aria-hidden": "true" });
      for (let i = 0; i < count; i += 1) {
        const color = (_a = lights.colors[i % lights.colors.length]) != null ? _a : "#ffcc00";
        const delay = lights.animation === "chase" ? i % 5 * 0.36 : i * 7 % 10 * 0.21;
        const bulb = el("i", { class: "bulb" });
        bulb.style.setProperty("--c", color);
        bulb.style.animationDelay = `${delay.toFixed(2)}s`;
        if (kind === "garland") {
          const segment = el("span", { class: "seg" });
          segment.appendChild(bulb);
          string.appendChild(segment);
        } else {
          string.appendChild(bulb);
        }
      }
      return string;
    }
    decorate(sheet) {
      var _a;
      const decorations = this.theme.decorations;
      const colors = this.theme.colors;
      if (decorations.stars) {
        const layer = el("div", { class: "decor stars", "aria-hidden": "true" });
        STARS.forEach(([x, y, size], i) => {
          const star = el("i", { class: "star" });
          star.style.cssText = `left:${x}%;top:${y}%;--s:${size}px;animation-delay:${i * 0.53 % 3}s`;
          layer.appendChild(star);
        });
        sheet.appendChild(layer);
      }
      if (decorations.snow.enabled && !calm()) {
        const layer = el("div", { class: "decor ambient", "aria-hidden": "true" });
        for (let i = 0; i < decorations.snow.amount; i += 1) {
          const size = 3 + Math.random() * 4;
          const duration = 7 + Math.random() * 7;
          const flake = el("i", { class: "drift" });
          flake.style.cssText = `left:${Math.random() * 100}%;width:${size.toFixed(1)}px;height:${size.toFixed(1)}px;--dx:${Math.round(Math.random() * 50 - 25)}px;animation-duration:${duration.toFixed(1)}s;animation-delay:${(-Math.random() * duration).toFixed(1)}s`;
          layer.appendChild(flake);
        }
        sheet.appendChild(layer);
      }
      if (decorations.lights.enabled) {
        sheet.classList.add("lit");
        sheet.appendChild(this.lights("garland", 9));
      }
      if (decorations.baubles) {
        sheet.classList.add("baubled");
        const layer = el("div", { class: "decor baubles", "aria-hidden": "true" });
        const tones = [colors.accent, colors.gold, (_a = decorations.lights.colors[2]) != null ? _a : colors.today];
        [26, 44, 18].forEach((length, i) => {
          var _a2;
          const bauble = el("span", { class: "bauble" });
          bauble.style.animationDelay = `${-i * 1.3}s`;
          const thread = el("i");
          thread.style.height = `${length}px`;
          const ball = el("b");
          ball.style.setProperty("--c", (_a2 = tones[i]) != null ? _a2 : colors.accent);
          bauble.append(thread, ball);
          layer.appendChild(bauble);
        });
        sheet.appendChild(layer);
      }
    }
    sheet(title) {
      const overlay = this.overlay;
      if (!overlay) throw new Error("closed");
      overlay.textContent = "";
      const sheet = el("div", { class: "sheet", role: "dialog", "aria-modal": "true", "aria-label": title });
      this.decorate(sheet);
      const head = el("div", { class: "head" });
      const titles = el("div", { class: "titles" });
      titles.appendChild(
        el("div", { class: "kicker" }, this.theme.texts.title || __("Advent calendar", "spinacz-advent-calendar-daily-deals"))
      );
      titles.appendChild(el("h2", {}, title));
      const close = el("button", { class: "close", type: "button", "aria-label": __("Close", "spinacz-advent-calendar-daily-deals") });
      close.innerHTML = ICON_CLOSE;
      close.addEventListener("click", () => this.closeSheet());
      head.append(titles, close);
      sheet.appendChild(head);
      overlay.appendChild(sheet);
      if (!this.preview && !this.inline) close.focus();
      return sheet;
    }
    renderGrid() {
      var _a;
      const state = this.state;
      if (!state || !this.overlay) return;
      const teaser = state.phase === "teaser";
      const days = (_a = state.days) != null ? _a : [];
      const storeName = state.storeName ? plainText(state.storeName) : "";
      const sheet = this.sheet(
        teaser ? __("Coming soon", "spinacz-advent-calendar-daily-deals") : storeName || __("Deal of the day", "spinacz-advent-calendar-daily-deals")
      );
      if (teaser && state.startsOn && state.secondsToStart !== void 0) {
        const box = el("div", { class: "teaser" });
        /* translators: %s: the first window's date, as "December 1" */
        const opensOn = sprintf(__("The first window opens on %s", "spinacz-advent-calendar-daily-deals"), this.dayLabel(state.startsOn));
        box.appendChild(el("div", { class: "muted" }, opensOn));
        const clock = el("div", { class: "clock", "aria-live": "off" });
        clock.appendChild(this.clock(state.secondsToStart));
        box.appendChild(clock);
        sheet.appendChild(box);
      } else {
        const count = days.filter((day) => this.opened.has(day.date)).length;
        const meta = el("div", { class: "meta" });
        /* translators: 1: windows opened so far, 2: all the calendar's windows */
        const openedText = sprintf(__("Opened %1$d of %2$d", "spinacz-advent-calendar-daily-deals"), count, days.length);
        const progress = el("div", { class: "progress" }, openedText);
        const bar = el("div", { class: "bar", "aria-hidden": "true" });
        bar.appendChild(el("span", { style: `width:${days.length ? 100 * count / days.length : 0}%` }));
        progress.appendChild(bar);
        meta.appendChild(progress);
        /* translators: %s: the countdown to the next window, as 05:12:09 */
        const next = this.nextLine(__("Next in %s", "spinacz-advent-calendar-daily-deals"));
        if (next) meta.appendChild(next);
        sheet.appendChild(meta);
      }
      const grid = el("div", { class: "grid" });
      const hint = el("p", { class: "hint", role: "status" });
      for (const day of days) grid.appendChild(this.windowButton(day, hint));
      sheet.append(grid, hint);
      this.paintClocks();
    }
    windowButton(day, hint) {
      const opened = this.opened.has(day.date);
      const missed = day.state === "past" && !opened;
      const classes = `win ${day.state}${opened ? " opened" : ""}${missed ? " missed" : ""}`;
      const button = el("button", {
        class: classes,
        type: "button",
        "aria-label": windowTitle(day, opened, this.config.locale)
      });
      button.appendChild(el("span", { class: "n" }, String(day.n)));
      if (opened) {
        const icon = el("span", { class: "ico", "aria-hidden": "true" });
        icon.innerHTML = ICON_OPENED;
        button.appendChild(icon);
      }
      if (day.state === "today") {
        if (!opened) button.appendChild(el("small", {}, __("Today", "spinacz-advent-calendar-daily-deals")));
        button.addEventListener("click", () => void this.openWindow(day, button, hint));
      } else if (opened) {
        button.addEventListener("click", () => void this.openWindow(day, button, hint));
      } else if (missed) {
        button.appendChild(el("small", {}, __("Missed", "spinacz-advent-calendar-daily-deals")));
        /* translators: %d: the window's number */
        const passed = sprintf(__("Window %d passed unopened.", "spinacz-advent-calendar-daily-deals"), day.n);
        button.addEventListener("click", () => say(hint, passed));
      } else {
        const lock = el("span", { class: "ico", "aria-hidden": "true" });
        lock.innerHTML = ICON_LOCK;
        button.appendChild(lock);
        button.addEventListener("click", () => {
          var _a, _b;
          say(hint, lockedMessage(day, (_b = (_a = this.state) == null ? void 0 : _a.today) != null ? _b : day.date, this.config.locale));
          button.classList.remove("shake");
          void button.offsetWidth;
          button.classList.add("shake");
        });
      }
      return button;
    }
    /** Today's window, or a past one this visitor opened on its day. The first opening of
     * today's plays the theme's animation; any later look shows the offer straight away. */
    async openWindow(day, button, hint) {
      var _a;
      if (!this.state || button.classList.contains("busy")) return;
      const first = day.state === "today" && !this.opened.has(day.date);
      let offer = (_a = this.offers.get(day.date)) != null ? _a : null;
      if (!offer && this.preview) offer = sampleOffer(day);
      if (!offer) {
        button.classList.add("busy");
        button.setAttribute("aria-busy", "true");
        offer = await this.fetchOffer(day.state === "today" ? void 0 : day.date);
        button.classList.remove("busy");
        button.removeAttribute("aria-busy");
      }
      if (!offer) {
        say(hint, __("Couldn't open the window. Please try again.", "spinacz-advent-calendar-daily-deals"));
        if (day.state === "today") void this.load();
        return;
      }
      if (!this.overlay) return;
      this.offers.set(day.date, offer);
      if (day.state === "today") {
        this.markOpened(day.date);
        this.renderLaunch();
      }
      const animate = first && !calm();
      this.renderOffer(offer, day, animate);
      this.keepTopInView();
      if (animate) this.snow();
    }
    async fetchOffer(date) {
      try {
        const response = await fetch(endpoint(this.config.api, "open"), {
          method: "POST",
          credentials: "omit",
          headers: { "Content-Type": "application/json" },
          body: JSON.stringify({ visitor: this.visitor(), ...date ? { date } : {} })
        });
        return response.ok ? await response.json() : null;
      } catch {
        return null;
      }
    }
    renderOffer(offer, day, animate) {
      /* translators: 1: the window's number, 2: its date, as "December 7" */
      const title = sprintf(__("Window %1$d \xB7 %2$s", "spinacz-advent-calendar-daily-deals"), day.n, this.dayLabel(offer.date));
      const sheet = this.sheet(title);
      const opening = this.theme.windows.openAnimation;
      const reveal = el("div", { class: animate ? `reveal opening anim-${opening}` : "reveal" });
      const body = el("div", { class: "offer" });
      if (offer.discount && offer.code) {
        const expired = offer.expired;
        const discountClass = `discount${expired ? " expired" : ""}${offer.kind === "shipping" ? " wide" : ""}`;
        body.appendChild(el("div", { class: discountClass }, plainText(offer.discount)));
        const box = el("div", { class: expired ? "codebox expired" : "codebox" });
        box.appendChild(el("div", { class: "code" }, offer.code));
        if (expired) {
          box.appendChild(el("span", { class: "tag" }, __("Code expired", "spinacz-advent-calendar-daily-deals")));
        } else {
          const copy = el("button", { class: "btn", type: "button" }, __("Copy code", "spinacz-advent-calendar-daily-deals"));
          copy.addEventListener("click", () => {
            var _a;
            return void this.copy((_a = offer.code) != null ? _a : "", copy);
          });
          box.appendChild(copy);
        }
        body.appendChild(box);
        const minOrder = offer.minOrder ? plainText(offer.minOrder) : null;
        body.appendChild(el("div", { class: "muted" }, codeTerms({ ...offer, minOrder }, this.dayLabel(offer.date))));
      }
      if (offer.message) body.appendChild(el("p", { class: "message" }, plainText(offer.message)));
      const code = offer.code && !offer.expired ? this.codeActions(offer.code, !!offer.product) : null;
      if (offer.product) body.appendChild(this.productCard(offer.product, code));
      if (code) body.appendChild(code.row);
      if (!offer.discount && !offer.message && !offer.product) {
        body.appendChild(
          el(
            "p",
            { class: "message" },
            offer.expired ? __("This window had no deal.", "spinacz-advent-calendar-daily-deals") : __("No deal today. Check back tomorrow.", "spinacz-advent-calendar-daily-deals")
          )
        );
      }
      /* translators: %s: the countdown to the next window, as 05:12:09 */
      const next = this.nextLine(__("Next window in %s", "spinacz-advent-calendar-daily-deals"));
      if (next) body.appendChild(next);
      const back = el("button", { class: "btn ghost back", type: "button" }, __("All windows", "spinacz-advent-calendar-daily-deals"));
      back.addEventListener("click", () => {
        this.renderGrid();
        this.keepTopInView();
      });
      body.appendChild(back);
      reveal.appendChild(body);
      if (animate && opening !== "fade") {
        const doors = el("div", { class: "doors", "aria-hidden": "true" });
        const last = el("div", { class: opening === "flip" ? "door one" : "door r" });
        if (opening === "doors") doors.appendChild(el("div", { class: "door l" }));
        doors.append(last, el("span", { class: "num" }, String(day.n)));
        reveal.appendChild(doors);
        const done = () => {
          doors.remove();
          reveal.classList.remove("opening");
        };
        last.addEventListener("animationend", done, { once: true });
        window.setTimeout(done, 2e3);
      }
      sheet.appendChild(reveal);
      this.paintClocks();
    }
    cartLink() {
      const href = this.config.cartUrl;
      return href ? el("a", { class: "btn", href }, __("Go to cart", "spinacz-advent-calendar-daily-deals")) : null;
    }
    /** "Apply code" puts the code into the cart through the Store API; once it is in, the row
     * offers the cart. A refusal (an empty cart, a minimum not reached) shows in the Store API's
     * own words, and "Copy code" stays above. Without the Store API there is no row. */
    codeActions(code, secondary) {
      const cart = this.cart;
      if (!cart && !this.preview) return null;
      const row = el("div", { class: "shop" });
      const apply = el(
        "button",
        { class: secondary ? "btn ghost" : "btn", type: "button" },
        __("Apply code", "spinacz-advent-calendar-daily-deals")
      );
      const status = el("span", { class: "status muted", role: "status" });
      row.append(apply, status);
      const use = async (current) => {
        var _a;
        if (!cart) return false;
        apply.disabled = true;
        status.textContent = __("Applying\u2026", "spinacz-advent-calendar-daily-deals");
        const answer = await cart.applyCoupon(code, current);
        if (!answer.ok) {
          apply.disabled = false;
          status.textContent = (_a = answer.message) != null ? _a : __("Couldn't apply the code.", "spinacz-advent-calendar-daily-deals");
          return false;
        }
        status.textContent = __("Code applied", "spinacz-advent-calendar-daily-deals");
        const link = this.cartLink();
        if (link) apply.replaceWith(link);
        else apply.remove();
        return true;
      };
      apply.addEventListener("click", async () => {
        if (await use()) refreshMiniCart();
      });
      return { row, use };
    }
    productCard(product, code) {
      const card = el("div", { class: "product" });
      const info = el("div", { class: "info" });
      const href = webAddress(product.url, location.href);
      const image = webAddress(product.image, location.href);
      const name = plainText(product.name);
      if (href) {
        const link = el("a", { class: "plain", href });
        if (image) link.appendChild(el("img", { src: image, alt: "", loading: "lazy" }));
        card.appendChild(link);
        const title = el("a", { class: "plain", href });
        title.appendChild(el("strong", {}, name));
        info.appendChild(title);
      } else {
        if (image) card.appendChild(el("img", { src: image, alt: "", loading: "lazy" }));
        info.appendChild(el("strong", {}, name));
      }
      if (product.price) info.appendChild(el("div", { class: "price" }, plainText(product.price)));
      const status = el("div", { class: "status", role: "status" });
      if (product.purchasable && !product.needsOptions && (this.cart || this.preview)) {
        const add = el("button", { class: "btn", type: "button" }, __("Add to cart", "spinacz-advent-calendar-daily-deals"));
        add.addEventListener("click", () => void this.addToCart(product.productId, add, status, code));
        info.appendChild(add);
      } else if (href) {
        info.appendChild(el("a", { class: "btn", href }, __("View product", "spinacz-advent-calendar-daily-deals")));
      }
      info.appendChild(status);
      card.appendChild(info);
      return card;
    }
    /** The product of the day into the cart, then the day's code; the mini cart catches up after
     * both. The cart link goes where the code row has none to offer. */
    async addToCart(productId, add, status, code) {
      var _a;
      const cart = this.cart;
      if (!cart) return;
      add.disabled = true;
      status.textContent = __("Adding\u2026", "spinacz-advent-calendar-daily-deals");
      const added = await cart.addItem(productId);
      if (!added.ok) {
        add.disabled = false;
        status.textContent = (_a = added.message) != null ? _a : __("Couldn't add it to the cart.", "spinacz-advent-calendar-daily-deals");
        return;
      }
      status.textContent = __("Added to cart", "spinacz-advent-calendar-daily-deals");
      const codeIn = code ? await code.use(added) : false;
      refreshMiniCart();
      const link = codeIn ? null : this.cartLink();
      if (link) add.replaceWith(link);
      else add.remove();
    }
    /** A short snowfall over the sheet for the first opening of the day. */
    snow() {
      const overlay = this.overlay;
      if (!overlay) return;
      const layer = el("div", { class: "snow", "aria-hidden": "true" });
      for (let i = 0; i < 26; i += 1) {
        const size = 4 + Math.random() * 5;
        const flake = el("span", {
          class: "flake",
          style: `left:${Math.random() * 100}%;width:${size}px;height:${size}px;opacity:${0.6 + Math.random() * 0.4};--dx:${Math.round(Math.random() * 60 - 30)}px;animation-duration:${2.4 + Math.random() * 1.6}s;animation-delay:${0.3 + Math.random() * 0.9}s`
        });
        layer.appendChild(flake);
      }
      overlay.appendChild(layer);
      window.setTimeout(() => layer.remove(), 5200);
    }
    async copy(code, button) {
      try {
        await navigator.clipboard.writeText(code);
      } catch {
        const area = el("textarea");
        area.value = code;
        this.root.appendChild(area);
        area.select();
        document.execCommand("copy");
        area.remove();
      }
      button.textContent = __("Copied", "spinacz-advent-calendar-daily-deals");
      window.setTimeout(() => {
        button.textContent = __("Copy code", "spinacz-advent-calendar-daily-deals");
      }, 2e3);
    }
  };
  var statesInFlight = /* @__PURE__ */ new Map();
  function fetchState(url) {
    let pending = statesInFlight.get(url);
    if (!pending) {
      pending = fetch(url, { credentials: "omit" }).then((response) => response.ok ? response.json() : null).catch(() => null).finally(() => statesInFlight.delete(url));
      statesInFlight.set(url, pending);
    }
    return pending;
  }
  var page = window;
  page.AdventCalendarPreview = {
    mount(element, part, theme) {
      const config2 = {
        api: "",
        storeApi: null,
        cartUrl: null,
        locale: document.documentElement.lang || "en",
        inline: false
      };
      const calendar = new AdventCalendar(config2, part, element);
      calendar.setTheme(sanitizeTheme(theme));
      calendar.showSample();
      return {
        update(next) {
          calendar.setTheme(sanitizeTheme(next));
          calendar.showSample();
        }
      };
    }
  };
  var config = readConfig(page.__ADVENT_CALENDAR__, document.documentElement.lang, location.href);
  if (config && !page.__ADVENT_CALENDAR_RUNNING__) {
    page.__ADVENT_CALENDAR_RUNNING__ = true;
    const start = () => void new AdventCalendar(config).load();
    if (document.readyState === "loading") document.addEventListener("DOMContentLoaded", start, { once: true });
    else start();
  }
})();
