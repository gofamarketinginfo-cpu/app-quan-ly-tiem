/* Hình dạng móng + vẽ màu, hoa văn, chữ lên móng */
window.Nails = (() => {
  const SHAPES = ['Square', 'Round', 'Oval', 'Almond', 'Coffin', 'Stiletto'];
  const LENGTHS = ['Short', 'Medium', 'Long', 'Extra long'], EXT = [.22, .75, 1.35, 2.1];
  const FINISHES = { gloss: 'Glossy', matte: 'Matte', chrome: 'Chrome', cateye: 'Cat eye', glitter: 'Glitter', pearl: 'Pearl', jelly: 'Jelly' };
  const ART_GROUPS = {
    'Tips and fades': { none: 'None', french: 'French', double: 'Double French', diagonal: 'Diagonal tip', vtip: 'V tip', halfmoon: 'Half moon', drip: 'Drip', ombre: 'Ombré', aura: 'Aura', glitterfade: 'Glitter fade' },
    'Flowers and nature': { flowers: 'Flowers', roses: 'Roses', daisy: 'Daisies', leaves: 'Leaves', butterfly: 'Butterflies', waves: 'Waves', watercolor: 'Watercolor', marble: 'Marble' },
    'Animal prints': { leopard: 'Leopard', zebra: 'Zebra', cow: 'Cow', croc: 'Croc', tortoise: 'Tortoise', snake: 'Snake' },
    'Lines and patterns': { swirl: 'Swirl', foil: 'Foil', geo: 'Fine lines', lace: 'Lace', plaid: 'Plaid', argyle: 'Argyle', checker: 'Checker', stripes: 'Stripes', dots: 'Dots' },
    'Fun and seasonal': { hearts: 'Hearts', stars: 'Stars', cherry: 'Cherries', strawberry: 'Strawberries', smiley: 'Smileys', eye: 'Evil eye', flames: 'Flames', snow: 'Snowflakes', candy: 'Candy cane', lights: 'Holiday lights', web: 'Spider web' }
  };
  const ARTS = Object.assign({}, ...Object.values(ART_GROUPS));
  const GEMS = { none: 'None', one: 'Single crystal', trio: 'Trio', line: 'Crystal line', scatter: 'Scattered', crown: 'Pearl crown', pearls: 'Pearls', heart: 'Gold heart', bow: 'Bow', halo: 'Crystal halo', pave: 'Crystal tip' };
  const FONTS = { script: ['Script', '"Great Vibes",cursive', 1.25, 400], serif: ['Serif', 'Gloock,serif', .95, 400], block: ['Block', 'Figtree,sans-serif', .9, 700], gothic: ['Gothic', 'UnifrakturCook,serif', 1.1, 700] };

  const rgb = h => [1, 3, 5].map(i => parseInt(h.slice(i, i + 2), 16));
  const mix = (a, b, t) => { const p = rgb(a), q = rgb(b); return '#' + p.map((v, i) => Math.round(v + (q[i] - v) * t).toString(16).padStart(2, '0')).join(''); };
  const rng = s => () => { s = s + 0x6D2B79F5 | 0; let t = Math.imul(s ^ s >>> 15, 1 | s); t = t + Math.imul(t ^ t >>> 7, 61 | t) ^ t; return ((t ^ t >>> 14) >>> 0) / 4294967296; };

  /* ---------- hình khối ---------- */
  const ARC = 1.08, THICK = .055;
  function form(shape, w, L) {
    const R = w / Math.sin(ARC), cut = w * .8;
    const tl = [w * .16, w * .6, w * 1.05, Math.max(w * 1.7, L * .6), L * .56, L * .68][shape];
    const width = y => {
      let h = .94 + .06 * Math.min(1, y / (L * .4));
      if (y < cut) h *= Math.pow(Math.max(0, 1 - ((cut - y) / cut) ** 2), .5);
      const t = Math.min(1, Math.max(0, (y - L + tl) / tl)), c = p => Math.sqrt(Math.max(0, 1 - t ** p));
      if (shape === 0) h *= 1 - .14 * (1 - c(2));
      else if (shape < 3) h *= c(2);
      else if (shape === 3) h *= (1 - .5 * t ** 1.5) * c(5);
      else if (shape === 4) h *= (1 - .42 * t ** 1.15) * (1 - .12 * (1 - c(40)));
      else h *= (1 - .86 * t ** 1.2) * c(14);
      return h;
    };
    const at = (u, y, top) => {
      const h = width(y), a = u * h * ARC;
      const z = R * (Math.cos(a) - 1) - .03 * y * y + .05 * Math.sin(Math.PI * Math.min(1, y / L)) + (top ? THICK * (1 - u ** 8) * (1 - .75 * Math.max(0, 1 - y / w) ** 2) : -.02);
      return [R * Math.sin(a), y, z, .5 + .5 * u * h, y / L];
    };
    return { at, L, w, arc: 2 * R * ARC, R, width };
  }
  function geometry(THREE, f) {
    const NU = 28, NV = 60, P = [], U = [], I = [];
    for (const top of [1, 0]) for (let j = 0; j <= NV; j++) for (let i = 0; i <= NU; i++) {
      let y = f.L * (1 - Math.cos(Math.PI * j / NV)) / 2; const u = Math.sin((i / NU - .5) * Math.PI);
      const p = f.at(j === NV ? 0 : u, y, top); P.push(p[0], p[1], p[2]); U.push(p[3], p[4]);
    }
    const o = (NU + 1) * (NV + 1);
    for (let j = 0; j < NV; j++) for (let i = 0; i < NU; i++) {
      const a = j * (NU + 1) + i, b = a + 1, c = a + NU + 1, d = c + 1;
      I.push(a, b, c, b, d, c, o + a, o + c, o + b, o + b, o + c, o + d);
    }
    const g = new THREE.BufferGeometry();
    g.setAttribute('position', new THREE.Float32BufferAttribute(P, 3)); g.setAttribute('uv', new THREE.Float32BufferAttribute(U, 2)); g.setIndex(I); g.computeVertexNormals();
    return g;
  }

  /* ---------- hoa văn: g = canvas, C(màu, độ mờ) ---------- */
  const TAU = Math.PI * 2;
  const disc = (g, x, y, r, r2 = r, a = 0) => { g.beginPath(); g.ellipse(x, y, r, r2, a, 0, TAU); g.fill(); };
  const heart = (g, x, y, s, a = 0) => { g.save(); g.translate(x, y); g.rotate(a); g.scale(s, s); g.beginPath(); g.moveTo(0, .9); g.bezierCurveTo(-1.5, -.1, -.9, -1.15, 0, -.45); g.bezierCurveTo(.9, -1.15, 1.5, -.1, 0, .9); g.fill(); g.restore(); };
  const star = (g, x, y, s, n = 4, k = .28, a = 0) => { g.beginPath(); for (let i = 0; i < n * 2; i++) { const r = i % 2 ? s * k : s, t = a + i * Math.PI / n - Math.PI / 2; g.lineTo(x + Math.cos(t) * r, y + Math.sin(t) * r); } g.fill(); };
  const spots = (w, h, step, r, fn) => { let row = 0; for (let y = step * .4; y < h + step; y += step * .86, row++) for (let x = (row % 2) * step / 2; x < w + step; x += step) fn(x + (r() - .5) * step * .3, y + (r() - .5) * step * .3); };
  const DRAW = {
    none() {},
    french(g, C, w, h, c, r, free) { const y = h * free; g.fillStyle = C(c); g.beginPath(); g.moveTo(0, 0); g.lineTo(w, 0); g.lineTo(w, y + w * .3); g.quadraticCurveTo(w * .5, y - w * .22, 0, y + w * .3); g.fill(); },
    vtip(g, C, w, h, c, r, free) { const y = h * free; g.fillStyle = C(c); g.beginPath(); g.moveTo(0, 0); g.lineTo(w, 0); g.lineTo(w, y * .75); g.lineTo(w * .5, Math.min(h * .72, y + w * .42)); g.lineTo(0, y * .75); g.fill(); },
    ombre(g, C, w, h, c) { const q = g.createLinearGradient(0, 0, 0, h * .8); q.addColorStop(0, C(c)); q.addColorStop(.3, C(c, .85)); q.addColorStop(1, C(c, 0)); g.fillStyle = q; g.fillRect(0, 0, w, h); },
    aura(g, C, w, h, c) { g.save(); g.translate(w / 2, h * .5); g.scale(1, Math.max(1, h / w * .72)); const q = g.createRadialGradient(0, 0, 0, 0, 0, w * .46); q.addColorStop(0, C(c)); q.addColorStop(.35, C(c, .8)); q.addColorStop(1, C(c, 0)); g.fillStyle = q; g.fillRect(-w, -w, w * 2, w * 2); g.restore(); },
    flowers(g, C, w, h, c, r) {
      const spot = [[.33, .24], [.7, .47], [.34, .72]].slice(0, h > w * 1.5 ? 3 : 2);
      for (const [x, y] of spot) {
        const s = w * (.12 + r() * .025), a = r() * 6; g.save(); g.translate(x * w, y * h); g.rotate(a);
        g.fillStyle = C('#5f8a56'); for (const t of [.6, 3.4]) disc(g, Math.cos(t) * s * 1.75, Math.sin(t) * s * 1.75, s * .75, s * .3, t);
        for (let i = 0; i < 5; i++) { const t = i * TAU / 5; g.fillStyle = C(c); disc(g, Math.cos(t) * s * .85, Math.sin(t) * s * .85, s * .72, s * .55, t); g.fillStyle = C(mix(c, '#000000', .16), .55); disc(g, Math.cos(t) * s * .5, Math.sin(t) * s * .5, s * .32, s * .1, t); }
        g.fillStyle = C('#e9b43c'); disc(g, 0, 0, s * .32); g.restore();
      }
    },
    leopard(g, C, w, h, c, r) { spots(w, h, w * .27, r, (x, y) => { const s = w * (.07 + r() * .025), a = r() * 6; g.fillStyle = C(mix(c, '#c98a4b', .55)); disc(g, x, y, s, s * .8, a); g.strokeStyle = C(c); g.lineCap = 'round'; g.lineWidth = w * .042; for (let i = 0; i < 3; i++) { const t = a + i * 2.1; g.beginPath(); g.ellipse(x, y, s * 1.1, s * .9, a, t, t + 1.15 + r() * .4); g.stroke(); } }); },
    marble(g, C, w, h, c, r) { g.lineCap = 'round'; for (let i = 0; i < 6; i++) { let x = r() * w, y = -10; const v = r() * .8 - .4, pts = [[x, y]]; while (y < h) { y += w * .13; x += (v + (r() - .5) * 1.7) * w * .13; pts.push([x, y]); } for (const [lw, al] of [[.13, .10], [.06, .16], [.014, .85]]) { g.strokeStyle = C(c, al * (i % 2 ? .6 : 1)); g.lineWidth = w * lw; g.beginPath(); pts.forEach((p, k) => k ? g.quadraticCurveTo(pts[k - 1][0], pts[k - 1][1], (p[0] + pts[k - 1][0]) / 2, (p[1] + pts[k - 1][1]) / 2) : g.moveTo(...p)); g.stroke(); } } },
    swirl(g, C, w, h, c, r) { g.lineCap = 'round'; const f = r() > .5 ? 1 : 0, X = x => (f ? 1 - x : x) * w; [[c, .13, 0], [mix(c, '#ffffff', .5), .055, .17], [c, .03, -.13]].forEach(([k, lw, o]) => { g.strokeStyle = C(k); g.lineWidth = w * lw; g.beginPath(); g.moveTo(X(.05 + o), -9); g.bezierCurveTo(X(1.25 + o), h * .28, X(-.45 + o), h * .55, X(.95 + o), h * 1.02); g.stroke(); }); },
    foil(g, C, w, h, c, r) { const n = Math.round(h / w * 9); for (let i = 0; i < n; i++) { const x = r() * w, y = r() * h, s = w * (.03 + r() ** 2 * .15); g.fillStyle = C(mix(c, '#ffffff', r() * .3), 1, 1); g.beginPath(); for (let k = 0; k < 7; k++) { const t = k / 7 * TAU, q = s * (.45 + r() * .8); g.lineTo(x + Math.cos(t) * q, y + Math.sin(t) * q); } g.fill(); } },
    hearts(g, C, w, h, c, r) { spots(w, h, w * .42, r, (x, y) => { g.fillStyle = C(c); heart(g, x, y, w * .085, (r() - .5) * .6); }); },
    stars(g, C, w, h, c, r) { spots(w, h, w * .4, r, (x, y) => { g.fillStyle = C(c); r() > .35 ? star(g, x, y, w * (.09 + r() * .06)) : disc(g, x, y, w * .016); }); },
    snow(g, C, w, h, c, r) { spots(w, h, w * .5, r, (x, y) => { const s = w * (.11 + r() * .06), a = r(); g.strokeStyle = g.fillStyle = C(c); g.lineCap = 'round'; g.lineWidth = w * .017; for (let i = 0; i < 6; i++) { g.save(); g.translate(x, y); g.rotate(a + i * TAU / 6); g.beginPath(); g.moveTo(0, 0); g.lineTo(0, -s); g.moveTo(-s * .26, -s * .85); g.lineTo(0, -s * .56); g.lineTo(s * .26, -s * .85); g.stroke(); g.restore(); } disc(g, x + s * 1.5, y + s, w * .016); }); },
    cherry(g, C, w, h, c, r) { spots(w, h, w * .62, r, (x, y) => { const s = w * .075; g.strokeStyle = C('#4c7a3f'); g.lineWidth = w * .02; g.beginPath(); g.moveTo(x - s, y); g.quadraticCurveTo(x - s * .6, y - s * 2, x + s * .5, y - s * 3); g.quadraticCurveTo(x + s, y - s * 1.6, x + s * 1.3, y + s * .3); g.stroke(); g.fillStyle = C('#5f9a4e'); disc(g, x + s * 1.4, y - s * 2.9, s, s * .42, .3); g.fillStyle = C(c); disc(g, x - s, y + s * .4, s); disc(g, x + s * 1.3, y + s * .8, s); g.fillStyle = C('#ffffff', .75); disc(g, x - s * 1.3, y + s * .1, s * .25); disc(g, x + s, y + s * .5, s * .25); }); },
    tortoise(g, C, w, h, c, r) { g.fillStyle = C('#b8691f', .9); g.fillRect(0, 0, w, h); spots(w, h, w * .34, r, (x, y) => { for (const [k, a] of [[1.5, .3], [1.15, .5], [.8, .95]]) { g.fillStyle = C(mix(c, '#2a1006', .5), a); disc(g, x, y, w * .14 * k * (.7 + r() * .5), w * .12 * k * (.7 + r() * .6), r() * 3); } }); },
    dots(g, C, w, h, c) { g.fillStyle = C(c); const s = w * .2; let row = 0; for (let y = s * .5; y < h; y += s * .87, row++) for (let x = (row % 2 ? s : s * .5); x < w; x += s) disc(g, x, y, w * .04); },
    checker(g, C, w, h, c) { const s = w / 6; g.fillStyle = C(c); for (let y = 0; y * s < h; y++) for (let x = 0; x < 6; x++) if ((x + y) % 2) g.fillRect(x * s, y * s, s + .5, s + .5); },
    stripes(g, C, w, h, c) { g.fillStyle = C(c); for (const [x, q] of [[.2, .03], [.3, .1], [.47, .06], [.6, .1], [.77, .03]]) g.fillRect(x * w, 0, q * w, h); }
  };

  Object.assign(DRAW, {
    double(g, C, w, h, c, r, free) { DRAW.french(g, C, w, h, c, r, free * .8); const y = h * free * .8 + w * .16; g.strokeStyle = C(c); g.lineWidth = w * .045; g.beginPath(); g.moveTo(-2, y + w * .3); g.quadraticCurveTo(w * .5, y - w * .22, w + 2, y + w * .3); g.stroke(); },
    diagonal(g, C, w, h, c, r, free) { const y = h * free; g.fillStyle = C(c); g.beginPath(); g.moveTo(0, 0); g.lineTo(w, 0); g.lineTo(w, Math.min(h * .75, y + w * .7)); g.quadraticCurveTo(w * .55, y + w * .1, 0, y * .45); g.fill(); },
    halfmoon(g, C, w, h, c) { g.fillStyle = C(c); disc(g, w / 2, h, w * .36, w * .42); },
    drip(g, C, w, h, c, r, free) { const y = h * free * .7, n = 5, s = w / n; g.fillStyle = C(c); g.fillRect(0, 0, w, y); for (let i = 0; i < n; i++) { const l = w * (.12 + [.35, .1, .62, .2, .45][(i + Math.floor(r() * 2)) % 5]), x = (i + .5) * s; g.fillRect(x - s * .36, y - 1, s * .72, l); disc(g, x, y + l, s * .36); } },
    glitterfade(g, C, w, h, c, r) { for (let i = 0, k = h / w * 1100; i < k; i++) { const y = r() ** 2.1 * h * .85, x = r() * w, s = w * (.008 + r() * .014), t = r(); g.fillStyle = C(mix(c, '#ffffff', t * .7), 1, 1); g.fillRect(x, y, s, s); } },
    roses(g, C, w, h, c, r) { for (const [x, y, k] of [[.32, .2, 1], [.68, .5, 1.15], [.3, .77, .85]]) { const s = w * .2 * k, X = x * w, Y = y * h; g.fillStyle = C('#4d7346'); for (const t of [.5, 2.7, 4.6]) disc(g, X + Math.cos(t) * s * 1.15, Y + Math.sin(t) * s * 1.15, s * .55, s * .24, t); [[1, 0], [.8, .16], [.6, .3], [.4, .42], [.2, .55]].forEach(([q, d], i) => { const t = i * 2.3 + r(); for (let p = 0; p < 5; p++) { const a = t + p * TAU / 5; g.fillStyle = C(mix(c, p % 2 ? '#000000' : '#30000c', d * (p % 2 ? .8 : 1))); disc(g, X + Math.cos(a) * s * q * .42, Y + Math.sin(a) * s * q * .42, s * q * .62, s * q * .48, a + 1.2); } }); } },
    daisy(g, C, w, h, c, r) { spots(w, h, w * .5, r, (x, y) => { const s = w * .13, a = r() * 3; g.fillStyle = C(c); for (let i = 0; i < 9; i++) { const t = a + i * TAU / 9; disc(g, x + Math.cos(t) * s * .62, y + Math.sin(t) * s * .62, s * .42, s * .17, t); } g.fillStyle = C('#f2b632'); disc(g, x, y, s * .28); }); },
    leaves(g, C, w, h, c, r) { g.lineCap = 'round'; for (const [x, a] of [[.12, .35], [.92, -.4]]) { g.save(); g.translate(x * w, h * (x < .5 ? 1.02 : .72)); g.rotate(a); g.strokeStyle = C(c); g.lineWidth = w * .022; const L = h * .72; g.beginPath(); g.moveTo(0, 0); g.lineTo(0, -L); g.stroke(); for (let i = 1; i < 9; i++) { const y = -L * i / 8.5, s = w * (.24 - i * .015); for (const d of [-1, 1]) { g.fillStyle = C(mix(c, d < 0 ? '#ffffff' : '#000000', .13)); disc(g, d * s * .52, y - s * .3, s * .55, s * .17, d * -.6); } } g.restore(); } },
    butterfly(g, C, w, h, c, r) { for (const [x, y, k, a] of [[.42, .27, 1, -.3], [.66, .6, .72, .45], [.27, .82, .5, -.1]]) { const s = w * .25 * k; g.save(); g.translate(x * w, y * h); g.rotate(a); for (const d of [-1, 1]) { g.save(); g.scale(d, 1); for (const [q, col] of [[1, mix(c, '#000000', .72)], [.76, c]]) { g.fillStyle = C(col); disc(g, s * .56, -s * .36, s * .62 * q, s * .42 * q, -.65); disc(g, s * .42, s * .4, s * .42 * q, s * .33 * q, .7); } g.fillStyle = C('#ffffff', .8); disc(g, s * .84, -s * .66, s * .07); disc(g, s * .62, s * .58, s * .06); g.strokeStyle = C('#201418'); g.lineWidth = s * .05; g.beginPath(); g.moveTo(0, -s * .4); g.quadraticCurveTo(s * .08, -s * .8, s * .28, -s * .95); g.stroke(); g.restore(); } g.fillStyle = C('#201418'); disc(g, 0, 0, s * .07, s * .48); g.restore(); } },
    waves(g, C, w, h, c) { for (let i = 0; i < 5; i++) { const y = h * (.12 + i * .19); g.fillStyle = C(mix(c, i % 2 ? '#ffffff' : '#000000', i % 2 ? .55 : i * .07)); g.beginPath(); g.moveTo(0, y); for (let x = 0; x <= w; x += w / 24) g.lineTo(x, y + Math.sin(x / w * 7 + i * 1.7) * w * .09); g.lineTo(w, h); g.lineTo(0, h); g.fill(); } },
    watercolor(g, C, w, h, c, r) { for (let i = 0; i < 9; i++) { const x = r() * w, y = r() * h, s = w * (.22 + r() * .3), k = mix(c, ['#ffffff', '#6a5cff', '#ff8ab0'][i % 3], .35), q = g.createRadialGradient(x, y, 0, x, y, s); q.addColorStop(0, C(k, .5)); q.addColorStop(.75, C(k, .42)); q.addColorStop(.93, C(k, .6)); q.addColorStop(1, C(k, 0)); g.fillStyle = q; g.fillRect(0, 0, w, h); } },
    zebra(g, C, w, h, c, r) { g.fillStyle = C(c); let i = 0; for (let y = -w * .1; y < h + w * .2; y += w * .15, i++) { const L = i % 2, len = w * (.55 + r() * .3), t = w * (.07 + r() * .03), X = x => L ? x : w - x, b = w * (.12 + r() * .12); g.beginPath(); g.moveTo(X(-2), y); g.quadraticCurveTo(X(len * .5), y + b, X(len), y + b * .4); g.quadraticCurveTo(X(len * .5), y + b + t * 1.5, X(-2), y + t); g.fill(); } },
    cow(g, C, w, h, c, r) { g.fillStyle = C(c); spots(w, h, w * .56, r, (x, y) => { const s = w * (.13 + r() * .06), a = r() * 6; g.beginPath(); const p = Array.from({ length: 7 }, (_, i) => { const q = s * (.7 + r() * .65), t = a + i * TAU / 7; return [x + Math.cos(t) * q, y + Math.sin(t) * q * 1.15]; }); p.forEach((k, i) => { const n = p[(i + 1) % 7], m = [(k[0] + n[0]) / 2, (k[1] + n[1]) / 2]; if (!i) { const l = p[6]; g.moveTo((l[0] + k[0]) / 2, (l[1] + k[1]) / 2); } g.quadraticCurveTo(k[0], k[1], ...m); }); g.fill(); }); },
    croc(g, C, w, h, c, r) { let row = 0; for (let y = -w * .04; y < h; row++) { const H = w * (.15 + .05 * (row % 3)), n = 4, off = row % 2 ? -.5 : 0; for (let i = 0; i <= n; i++) { const x = (i + off) * w / n + r() * w * .02, W = w / n - w * .035; g.fillStyle = C(mix(c, i % 2 ? '#ffffff' : '#000000', r() * .14)); g.beginPath(); g.roundRect(x, y, W, H - w * .03, w * .05); g.fill(); } y += H; } },
    snake(g, C, w, h, c) { const s = w / 6; let row = 0; for (let y = 0; y < h + s; y += s * .62, row++) for (let i = -1; i < 7; i++) { const x = (i + (row % 2) / 2 + .5) * s, dark = (row + i * 3) % 6 < 3 && Math.abs(i - 2.5) < 2.6; g.fillStyle = C(dark ? c : mix(c, '#ffffff', .55), dark ? .95 : .55); g.beginPath(); g.moveTo(x, y - s * .52); g.lineTo(x + s * .42, y); g.lineTo(x, y + s * .52); g.lineTo(x - s * .42, y); g.fill(); } },
    geo(g, C, w, h, c, r) { g.strokeStyle = C(c); g.lineWidth = w * .022; const f = r() > .5 ? 1 : 0, X = x => (f ? 1 - x : x) * w; for (const [a, b, d, e] of [[0, .22, 1, .5], [0, .5, 1, .16], [.3, 0, .72, 1], [0, .86, 1, .66]]) { g.beginPath(); g.moveTo(X(a), b * h); g.lineTo(X(d), e * h); g.stroke(); } },
    lace(g, C, w, h, c) { const e = h * .56, s = w * .115; g.save(); g.beginPath(); g.rect(0, 0, w, e); g.clip(); g.strokeStyle = C(c, .85); g.lineWidth = w * .01; for (let k = -h; k < h + w; k += s) { g.beginPath(); g.moveTo(k, 0); g.lineTo(k + e, e); g.moveTo(k, 0); g.lineTo(k - e, e); g.stroke(); } g.fillStyle = C(c); for (const [x, y] of [[.28, .14], [.7, .27], [.3, .42]]) for (let i = 0; i < 6; i++) { const t = i * TAU / 6; disc(g, x * w + Math.cos(t) * w * .07, y * h + Math.sin(t) * w * .07, w * .06, w * .035, t); } g.restore(); g.strokeStyle = g.fillStyle = C(c); g.lineWidth = w * .022; for (let i = 0; i < 5; i++) { const x = (i + .5) * w / 5; g.beginPath(); g.arc(x, e, w / 10, 0, Math.PI); g.stroke(); disc(g, x, e + w * .03, w * .022); } },
    plaid(g, C, w, h, c) { const s = w * .5; for (let y = -s * .2; y < h; y += s) { g.fillStyle = C(c, .5); g.fillRect(0, y, w, s * .42); } for (let x = -s * .2; x < w; x += s) { g.fillStyle = C(c, .5); g.fillRect(x, 0, s * .42, h); } const k = C(mix(c, '#ffffff', .75), .9); g.fillStyle = k; for (let y = s * .5; y < h; y += s) g.fillRect(0, y, w, w * .014); for (let x = s * .5; x < w; x += s) g.fillRect(x, 0, w * .014, h); },
    argyle(g, C, w, h, c) { const s = w / 2, H = s * 1.5; let row = 0; for (let y = 0; y < h + H; y += H / 2, row++) for (let i = -1; i < 3; i++) { if (row % 2) continue; g.fillStyle = C(i % 2 ? c : mix(c, '#ffffff', .4), .92); const x = (i + .5) * s; g.beginPath(); g.moveTo(x, y - H / 2); g.lineTo(x + s / 2, y); g.lineTo(x, y + H / 2); g.lineTo(x - s / 2, y); g.fill(); } g.strokeStyle = C(mix(c, '#ffffff', .85)); g.lineWidth = w * .009; for (let k = -6; k < 12; k++) { g.beginPath(); g.moveTo(-s * .5, (k + .25) * H); g.lineTo(w + s, (k + 3.25) * H); g.moveTo(-s * .5, (k + .75) * H); g.lineTo(w + s, (k - 2.25) * H); g.stroke(); } },
    strawberry(g, C, w, h, c, r) { spots(w, h, w * .5, r, (x, y) => { const s = w * .12; g.save(); g.translate(x, y); g.rotate((r() - .5) * .7); g.fillStyle = C(c); g.beginPath(); g.moveTo(0, s * 1.15); g.bezierCurveTo(-s * .6, s * .8, -s * 1.25, -s * .1, -s * .75, -s * .55); g.quadraticCurveTo(0, -s * .85, s * .75, -s * .55); g.bezierCurveTo(s * 1.25, -s * .1, s * .6, s * .8, 0, s * 1.15); g.fill(); g.fillStyle = C('#4f8a3d'); for (let i = 0; i < 5; i++) { const t = -Math.PI + (i + .5) * Math.PI / 5; disc(g, Math.cos(t) * s * .4, -s * .55 + Math.sin(t) * s * .2, s * .38, s * .13, t); } g.fillStyle = C('#ffe9a8'); for (const [a, b] of [[-.4, -.1], [.1, -.2], [.5, 0], [-.15, .25], [.25, .4], [-.35, .5], [0, .75]]) disc(g, a * s, b * s, s * .05, s * .08); g.restore(); }); },
    smiley(g, C, w, h, c, r) { spots(w, h, w * .5, r, (x, y) => { const s = w * .125; g.save(); g.translate(x, y); g.rotate((r() - .5) * .6); g.fillStyle = C(c); disc(g, 0, 0, s); g.fillStyle = g.strokeStyle = C('#1b1414'); disc(g, -s * .33, -s * .22, s * .09, s * .17); disc(g, s * .33, -s * .22, s * .09, s * .17); g.lineWidth = s * .11; g.lineCap = 'round'; g.beginPath(); g.arc(0, s * .02, s * .55, .35, Math.PI - .35); g.stroke(); g.restore(); }); },
    eye(g, C, w, h, c, r) { for (const [x, y, k] of [[.5, .32, 1], [.3, .62, .5], [.68, .74, .62]]) { const s = w * .23 * k; for (const [q, col] of [[1, c], [.7, '#ffffff'], [.46, mix(c, '#8fd6ff', .6)], [.24, '#0b0b16']]) { g.fillStyle = C(col); disc(g, x * w, y * h, s * q); } g.fillStyle = C('#ffffff'); disc(g, x * w - s * .08, y * h - s * .09, s * .07); } },
    flames(g, C, w, h, c) { for (const [col, k, o] of [[c, 1, 0], [mix(c, '#ffd23c', .6), .72, 0], [mix(c, '#fff3b0', .85), .42, 0]]) { g.fillStyle = C(col); g.beginPath(); g.moveTo(0, 0); const H = [.42, .62, .5, .7, .45], n = 5; for (let i = 0; i < n; i++) { const a = i * w / n, b = (i + 1) * w / n, m = (a + b) / 2, d = h * H[i] * k, v = h * .2 * k; g.bezierCurveTo(a, d * .6, m + w * .07, d * .7, m - w * .03, d); g.bezierCurveTo(m + w * .1, d * .8, b, d * .55, b, v); } g.lineTo(w, 0); g.fill(); } },
    candy(g, C, w, h, c) { const s = w * .3; g.save(); g.translate(w / 2, 0); g.rotate(.6); for (let y = -h; y < h * 1.6; y += s) { g.fillStyle = C(c); g.fillRect(-h * 1.5, y, h * 3, s * .46); g.fillRect(-h * 1.5, y + s * .66, h * 3, s * .08); } g.restore(); },
    lights(g, C, w, h, c, r) { const cols = ['#e5323c', '#ffc93c', '#39a85b', '#3f8ff0', c]; let k = 0; for (let j = 0; j < 4; j++) { const y = h * (.12 + j * .24), d = j % 2 ? -1 : 1; g.strokeStyle = C('#2c3a2c'); g.lineWidth = w * .014; const F = x => y + Math.sin(x * Math.PI) * w * .16 + d * (x - .5) * w * .16; g.beginPath(); for (let i = 0; i <= 20; i++) g.lineTo(i / 20 * w, F(i / 20)); g.stroke(); for (const x of [.12, .32, .52, .72, .9]) { const Y = F(x); g.fillStyle = C(cols[k++ % 5], .25); disc(g, x * w, Y + w * .06, w * .085); g.fillStyle = C(cols[(k - 1) % 5]); disc(g, x * w, Y + w * .06, w * .036, w * .055); g.fillStyle = C('#2c3a2c'); g.fillRect(x * w - w * .016, Y - w * .005, w * .032, w * .022); } } },
    web(g, C, w, h, c) { g.strokeStyle = C(c); g.lineWidth = w * .013; const A = [0, .27, .55, .85, 1.18, Math.PI / 2], R = h * 1.1; for (const a of A) { g.beginPath(); g.moveTo(0, 0); g.lineTo(Math.cos(a) * R, Math.sin(a) * R); g.stroke(); } for (let q = w * .2; q < h * .95; q *= 1.34) { g.beginPath(); A.forEach((a, i) => { const x = Math.cos(a) * q, y = Math.sin(a) * q; if (!i) return g.moveTo(x, y); const m = (a + A[i - 1]) / 2; g.quadraticCurveTo(Math.cos(m) * q * .84, Math.sin(m) * q * .84, x, y); }); g.stroke(); } }
  });

  const MR = { gloss: [.2, 0], matte: [.82, 0], chrome: [.1, 1], cateye: [.24, .55], glitter: [.25, .1], pearl: [.24, .25], jelly: [.12, 0] };
  const SKINBED = '#eab9a5';
  /* vẽ 1 móng: col = canvas màu, mr = canvas độ bóng/kim loại (có thể bỏ) */
  function paint(col, mr, n, free, seed) {
    const w = col.width, h = col.height;
    [col, mr].forEach((cv, pass) => {
      if (!cv) return;
      const g = cv.getContext('2d'), [ro, me] = MR[n.finish], v = (a, b) => `0,${Math.round(a * 255)},${Math.round(b * 255)}`;
      const inkMR = n.finish === 'matte' ? v(.8, 0) : v(.22, n.finish === 'chrome' ? .1 : 0);
      const C = pass ? (c, a = 1, metal = 0) => `rgba(${metal || c === '#d9a441' ? v(.2, 1) : inkMR},${a})` : (c, a = 1) => `rgba(${rgb(c)},${a})`;
      const r = rng(seed * 977 + 13); g.clearRect(0, 0, w, h);
      const base = n.finish === 'jelly' ? mix(n.color, SKINBED, .42) : n.finish === 'chrome' ? mix(n.color, '#ffffff', .22) : n.color;
      g.fillStyle = pass ? `rgb(${v(ro, me)})` : base; g.fillRect(0, 0, w, h);
      if (n.finish === 'jelly' && !pass) { g.fillStyle = C(mix(n.color, '#ffffff', .18), .5); g.fillRect(0, 0, w, h * free); }
      if (n.finish === 'cateye') {
        g.save(); g.translate(w / 2, h / 2); g.rotate(-.5);
        const q = g.createLinearGradient(0, -h * .6, 0, h * .6), b = pass ? null : mix(n.color, '#ffffff', .62), d = pass ? null : mix(n.color, '#000000', .55);
        if (!pass) { q.addColorStop(0, C(d, .9)); q.addColorStop(.36, C(d, .5)); q.addColorStop(.47, C(b, .75)); q.addColorStop(.5, C(b, 1)); q.addColorStop(.54, C(b, .7)); q.addColorStop(.66, C(d, .5)); q.addColorStop(1, C(d, .9)); g.fillStyle = q; g.fillRect(-h, -h, h * 2, h * 2); }
        g.restore();
      }
      if (n.finish === 'glitter') for (let i = 0, k = h / w * 1500; i < k; i++) { const x = r() * w, y = r() * h, s = w * (.004 + r() * .010), t = r(); g.fillStyle = pass ? `rgb(${v(.25, 1)})` : mix(n.color, t > .4 ? '#ffffff' : '#000000', t > .4 ? t * .8 : .3); g.fillRect(x, y, s, s); }
      DRAW[n.art](g, C, w, h, n.artColor, r, free);
      if (n.text) {
        const chars = [...n.text], [, fam, k, wt] = FONTS[n.font]; let s = w * .52 * k; if (chars.length > 1) s *= chars.length === 2 ? .8 : .72;
        g.font = `${wt} ${s}px ${fam}`; g.textAlign = 'center'; g.textBaseline = 'middle'; g.fillStyle = C(n.textColor, 1, n.textColor === '#d9a441');
        const step = s * .92, y0 = h * .5 - (chars.length - 1) * step / 2; chars.forEach((c, i) => g.fillText(c, w / 2, y0 + i * step));
      }
    });
  }

  /* đá: [u, y, cỡ, loại] theo cm */
  function gems(kind, f, seed) {
    const w = f.w, L = f.L, c = w * .55, r = rng(seed * 31 + 7), k = 'crystal', p = 'pearl';
    return ({
      none: [], one: [[0, c, .13, k]], trio: [[0, c, .12, k], [-.27, c + w * .42, .08, k], [.27, c + w * .42, .08, k]],
      line: Array.from({ length: 6 }, (_, i) => [0, c + i * w * .3, .1 - i * .011, k]).filter(q => q[1] < L * .85),
      scatter: Array.from({ length: 9 }, (_, i) => [r() * 1.2 - .6, c + (i + .5) / 9 * (L * .8 - c), .04 + r() * .06, r() > .3 ? k : p]),
      crown: [-3, -2, -1, 0, 1, 2, 3].map(i => [i * .19, c * .75 + Math.abs(i) ** 2 * w * .06, .07 - Math.abs(i) * .005, p]),
      pearls: [[0, c, .12, p], [-.36, L * .42, .07, p], [.3, L * .52, .09, p], [-.1, L * .68, .06, p]].filter(q => q[1] < L * .85),
      halo: Array.from({ length: 9 }, (_, i) => { const a = (i - 4) / 4; return [a * .82, w * (.13 + .62 * Math.abs(a) ** 2.4), .062, k]; }),
      pave: Array.from({ length: 5 }, (_, j) => Array.from({ length: 5 - j % 2 }, (_, i) => [(i - (4 - j % 2) / 2) * .36, L * .9 - j * w * .24, .075, k])).flat(),
      heart: [[0, Math.max(c * 1.2, L * .36), .26, 'heart']], bow: [[0, Math.max(c * 1.15, L * .3), .27, 'bow']]
    })[kind];
  }
  return { SHAPES, LENGTHS, EXT, FINISHES, ARTS, ART_GROUPS, GEMS, FONTS, form, geometry, paint, gems, mix, rng };
})();
