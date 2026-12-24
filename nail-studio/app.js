{
const $ = s => document.querySelector(s), $$ = s => [...document.querySelectorAll(s)], N = window.Nails, S = window.SALON;
const calm = matchMedia('(prefers-reduced-motion: reduce)').matches;
const esc = s => String(s).replace(/[&<>"']/g, c => `&#${c.charCodeAt(0)};`);
const FINGER = ['Thumb', 'Index', 'Middle', 'Ring', 'Pinky'];
const SKINS = ['#fad6c8', '#f0bfa6', '#dea080', '#bd8159', '#8f5a3b', '#5d3825'];
const COLORS = [['Milk', '#f5ebe4'], ['Blush', '#efc6bd'], ['Ballet', '#f2a9b8'], ['Hot pink', '#e63d85'], ['Coral', '#f26a55'], ['Red', '#c8102e'], ['Cherry', '#7a0c20'], ['Plum', '#4e1438'], ['Mocha', '#7b4b36'], ['Espresso', '#2f1a14'], ['Caramel', '#c58b57'], ['Gold', '#d9a441'], ['Butter', '#f6dc8b'], ['Matcha', '#9db57c'], ['Emerald', '#0f6b4f'], ['Sky', '#8fbfe6'], ['Cobalt', '#1f45c4'], ['Navy', '#14204a'], ['Lilac', '#c0a6e2'], ['Silver', '#c9ced6'], ['Gray', '#80807f'], ['Black', '#121013'], ['White', '#ffffff']];
const colorName = h => (COLORS.find(c => c[1] === h) || [0, h])[1] && (COLORS.find(c => c[1] === h)?.[0] || h.toUpperCase());

const nail = (color, finish, o = {}) => ({ color, finish, art: 'none', artColor: '#ffffff', gem: 'none', text: '', font: 'script', textColor: '#ffffff', ...o });
const five = (b, over = {}) => [0, 1, 2, 3, 4].map(i => ({ ...b, ...(over[i] || {}) }));
const LOOKS = [
  { name: 'Pro Gold', tag: 'Glam', desc: 'Black gloss, torn gold foil and one full gold chrome nail. The house colors, on your hands.', hi: '#6b4a14', shape: 4, len: 2, nails: five(nail('#121013', 'gloss'), { 1: { art: 'foil', artColor: '#d9a441' }, 2: { gem: 'heart' }, 3: { color: '#d9a441', finish: 'chrome' }, 4: { art: 'vtip', artColor: '#d9a441' } }) },
  { name: 'Cherry Cola', tag: 'Glam', desc: 'Deep cherry cat eye that shifts as you move, with a crystal trio on the ring finger.', hi: '#8d1f33', shape: 3, len: 2, nails: five(nail('#9c1230', 'cateye'), { 3: { finish: 'gloss', color: '#7a0c20', gem: 'trio' }, 0: { finish: 'gloss', color: '#7a0c20' } }) },
  { name: 'Gilded Cocoa', tag: 'Glam', desc: 'Tortoise, caramel and torn gold foil on a long coffin shape.', hi: '#7a4a2a', shape: 4, len: 2, nails: five(nail('#7b4b36', 'gloss'), { 1: { art: 'tortoise', artColor: '#2f1a14', color: '#c58b57' }, 2: { color: '#2f1a14', art: 'foil', artColor: '#d9a441' }, 4: { art: 'tortoise', artColor: '#2f1a14', color: '#c58b57' } }) },
  { name: 'Milk & Pearls', tag: 'Classic', desc: 'Sheer milky almond with hand-set pearls. Made for a wedding day.', hi: '#b98084', shape: 3, len: 1, nails: five(nail('#f5ebe4', 'pearl'), { 3: { gem: 'crown' }, 1: { gem: 'pearls' } }) },
  { name: 'Blue Hour', tag: 'Bold', desc: 'Liquid cobalt chrome, midnight stars and a sharp stiletto tip.', hi: '#2f56b8', shape: 5, len: 2, nails: five(nail('#1f45c4', 'chrome'), { 3: { color: '#14204a', finish: 'gloss', art: 'stars', artColor: '#c9ced6' }, 1: { color: '#14204a', finish: 'gloss', art: 'stars', artColor: '#c9ced6' } }) },
  { name: 'Matcha Garden', tag: 'Floral', desc: 'Soft matcha with little hand-painted daisies on two accent nails.', hi: '#6f8f57', shape: 2, len: 1, nails: five(nail('#9db57c', 'gloss'), { 2: { color: '#f5ebe4', art: 'flowers' , artColor: '#f2a9b8' }, 4: { color: '#f5ebe4', art: 'flowers', artColor: '#f2a9b8' } }) },
  { name: 'Pink Leopard', tag: 'Bold', desc: 'Hot pink French, leopard accents and a bow. Not a quiet set.', hi: '#d84a86', shape: 4, len: 3, nails: five(nail('#efc6bd', 'gloss', { art: 'french', artColor: '#e63d85' }), { 1: { color: '#f2a9b8', art: 'leopard', artColor: '#121013' }, 3: { color: '#e63d85', art: 'none', gem: 'bow' } }) },
  { name: 'First Snow', tag: 'Holiday', desc: 'Silver glitter and fine snowflakes for the holidays.', hi: '#4a8b9c', shape: 3, len: 2, nails: five(nail('#c9ced6', 'glitter'), { 1: { color: '#2f7d95', finish: 'gloss', art: 'snow' }, 3: { color: '#2f7d95', finish: 'gloss', art: 'snow', gem: 'one' } }) },
  { name: 'Classic French', tag: 'Classic', desc: 'Clean white tips on blush. The one everybody comes back to.', hi: '#c98d7c', shape: 0, len: 1, nails: five(nail('#efc6bd', 'gloss', { art: 'french' })) },
  { name: 'Midnight Halo', tag: 'Glam', desc: 'Black cat eye with a ring of crystals around the cuticle.', hi: '#4b3a63', shape: 3, len: 2, nails: five(nail('#4e1438', 'cateye'), { 0: { color: '#121013', finish: 'gloss' }, 2: { color: '#121013', finish: 'gloss', gem: 'halo' }, 4: { color: '#121013', finish: 'gloss' } }) },
  { name: 'Champagne Fade', tag: 'Glam', desc: 'Gold glitter melting into sheer blush. Easy to wear, hard to stop looking at.', hi: '#9a7440', shape: 4, len: 2, nails: five(nail('#efc6bd', 'gloss', { art: 'glitterfade', artColor: '#d9a441' }), { 3: { art: 'none', gem: 'pave' } }) },
  { name: 'Ruby Crown', tag: 'Glam', desc: 'True red with a gold French line and a crystal tip on one nail.', hi: '#8f1420', shape: 4, len: 3, nails: five(nail('#c8102e', 'gloss'), { 1: { art: 'double', artColor: '#d9a441' }, 3: { gem: 'pave' } }) },
  { name: 'Silver Mirror', tag: 'Glam', desc: 'Cool silver chrome from thumb to pinky, one nail left black.', hi: '#5b6370', shape: 5, len: 2, nails: five(nail('#c9ced6', 'chrome'), { 3: { color: '#121013', finish: 'gloss', gem: 'line' } }) },
  { name: 'Bare Blush', tag: 'Classic', desc: 'Short, sheer and neat. Good for work and every day after.', hi: '#b98577', shape: 2, len: 0, nails: five(nail('#efc6bd', 'jelly')) },
  { name: 'Baby Boomer', tag: 'Classic', desc: 'White fading softly into pink, the ombré French.', hi: '#c08f90', shape: 3, len: 1, nails: five(nail('#efc6bd', 'gloss', { art: 'ombre' })) },
  { name: 'Black Tie', tag: 'Classic', desc: 'Matte black with glossy crystal details for a night out.', hi: '#46423e', shape: 4, len: 1, nails: five(nail('#121013', 'matte'), { 3: { finish: 'gloss', gem: 'one' }, 1: { art: 'french', artColor: '#ffffff', finish: 'gloss' } }) },
  { name: 'White Marble', tag: 'Classic', desc: 'Milk white with gray veins and a thin line of gold.', hi: '#77716c', shape: 4, len: 1, nails: five(nail('#f5ebe4', 'gloss'), { 1: { art: 'marble', artColor: '#80807f' }, 2: { art: 'geo', artColor: '#d9a441' }, 4: { art: 'marble', artColor: '#80807f' } }) },
  { name: 'Rose Garden', tag: 'Floral', desc: 'Red roses painted over milk, framed by solid cherry.', hi: '#94293a', shape: 3, len: 2, nails: five(nail('#7a0c20', 'gloss'), { 1: { color: '#f5ebe4', art: 'roses', artColor: '#c8102e' }, 3: { color: '#f5ebe4', art: 'roses', artColor: '#c8102e' } }) },
  { name: 'Daisy Days', tag: 'Floral', desc: 'White daisies on sky blue, with butter yellow between.', hi: '#5f93bf', shape: 1, len: 0, nails: five(nail('#8fbfe6', 'gloss'), { 1: { art: 'daisy' }, 2: { color: '#f6dc8b' }, 4: { art: 'daisy' } }) },
  { name: 'Butterfly Lilac', tag: 'Floral', desc: 'Purple butterflies over a soft lilac aura.', hi: '#8569ad', shape: 4, len: 2, nails: five(nail('#c0a6e2', 'gloss', { art: 'aura', artColor: '#ffffff' }), { 1: { color: '#f5ebe4', art: 'butterfly', artColor: '#8a5fd0' }, 3: { color: '#f5ebe4', art: 'butterfly', artColor: '#8a5fd0' } }) },
  { name: 'Island Time', tag: 'Floral', desc: 'Palm leaves, ocean waves and coral. Vacation ready.', hi: '#1c8378', shape: 3, len: 1, nails: five(nail('#f26a55', 'gloss'), { 1: { color: '#f5ebe4', art: 'leaves', artColor: '#0f6b4f' }, 2: { color: '#f5ebe4', art: 'waves', artColor: '#2b9bb0' }, 4: { color: '#f5ebe4', art: 'leaves', artColor: '#0f6b4f' } }) },
  { name: 'Hot Rod', tag: 'Bold', desc: 'Flames on black. Bring your own attitude.', hi: '#a63a12', shape: 4, len: 3, nails: five(nail('#121013', 'gloss', { art: 'flames', artColor: '#e4401b' }), { 0: { art: 'none' }, 3: { art: 'none', color: '#c8102e' } }) },
  { name: 'Emerald Croc', tag: 'Bold', desc: 'Raised-look croc print in emerald with gold chrome.', hi: '#0f6b4f', shape: 4, len: 2, nails: five(nail('#0f6b4f', 'gloss'), { 1: { color: '#0a2a20', art: 'croc', artColor: '#0f6b4f' }, 2: { color: '#d9a441', finish: 'chrome' }, 4: { color: '#0a2a20', art: 'croc', artColor: '#0f6b4f' } }) },
  { name: 'Zebra Pop', tag: 'Bold', desc: 'Black and white zebra against neon-bright coral.', hi: '#c74b3a', shape: 0, len: 2, nails: five(nail('#f26a55', 'gloss'), { 1: { color: '#ffffff', art: 'zebra', artColor: '#121013' }, 3: { color: '#ffffff', art: 'zebra', artColor: '#121013' } }) },
  { name: 'Evil Eye', tag: 'Bold', desc: 'Cobalt and white with a little protection built in.', hi: '#2a4fc4', shape: 3, len: 1, nails: five(nail('#1f45c4', 'gloss'), { 1: { color: '#ffffff', art: 'eye', artColor: '#1f45c4' }, 3: { color: '#ffffff', art: 'eye', artColor: '#1f45c4' } }) },
  { name: 'Berry Sweet', tag: 'Cute', desc: 'Tiny strawberries, pink gingham checks and short round nails.', hi: '#d0607c', shape: 1, len: 0, nails: five(nail('#f2a9b8', 'gloss'), { 1: { color: '#f5ebe4', art: 'strawberry', artColor: '#c8102e' }, 2: { color: '#ffffff', art: 'plaid', artColor: '#e63d85' }, 4: { color: '#f5ebe4', art: 'strawberry', artColor: '#c8102e' } }) },
  { name: 'Good Mood', tag: 'Cute', desc: 'Smileys, checkers and sunshine yellow.', hi: '#b48a24', shape: 2, len: 0, nails: five(nail('#f6dc8b', 'gloss'), { 1: { color: '#ffffff', art: 'smiley', artColor: '#ffd23c' }, 2: { color: '#ffffff', art: 'checker', artColor: '#121013' }, 3: { color: '#f2a9b8', art: 'smiley', artColor: '#ffd23c' } }) },
  { name: 'Moo Milk', tag: 'Cute', desc: 'Cow print with ballet pink and a small bow.', hi: '#b06a7c', shape: 3, len: 1, nails: five(nail('#f2a9b8', 'gloss'), { 1: { color: '#ffffff', art: 'cow', artColor: '#121013' }, 3: { gem: 'bow' }, 4: { color: '#ffffff', art: 'cow', artColor: '#121013' } }) },
  { name: 'Love Note', tag: 'Cute', desc: 'Little red hearts and one gold charm. For Valentine’s or any date.', hi: '#b23350', shape: 3, len: 1, nails: five(nail('#efc6bd', 'gloss', { art: 'hearts', artColor: '#c8102e' }), { 0: { art: 'none', color: '#c8102e' }, 2: { art: 'none', color: '#c8102e', gem: 'heart' } }) },
  { name: 'Candy Cane', tag: 'Holiday', desc: 'Red and white stripes, holiday lights and a touch of snow.', hi: '#9c1a28', shape: 4, len: 1, nails: five(nail('#c8102e', 'glitter'), { 1: { color: '#ffffff', finish: 'gloss', art: 'candy', artColor: '#c8102e' }, 2: { color: '#ffffff', finish: 'gloss', art: 'lights' }, 4: { finish: 'gloss', art: 'snow' } }) },
  { name: 'Evergreen Plaid', tag: 'Holiday', desc: 'Forest green, red plaid and gold for December.', hi: '#1f5a3c', shape: 0, len: 1, nails: five(nail('#0f4a36', 'gloss'), { 1: { color: '#c8102e', art: 'plaid', artColor: '#0a3224' }, 2: { color: '#d9a441', finish: 'glitter' }, 4: { color: '#c8102e', art: 'plaid', artColor: '#0a3224' } }) },
  { name: 'Spellbound', tag: 'Holiday', desc: 'Silver webs over black and dripping orange for Halloween.', hi: '#b0521a', shape: 5, len: 2, nails: five(nail('#121013', 'gloss'), { 1: { art: 'web', artColor: '#c9ced6' }, 2: { color: '#e8701a', art: 'drip', artColor: '#121013' }, 3: { art: 'web', artColor: '#c9ced6' } }) },
  { name: 'New Year Sparkle', tag: 'Holiday', desc: 'Navy, silver stars and champagne glitter for the countdown.', hi: '#34467e', shape: 3, len: 2, nails: five(nail('#14204a', 'gloss', { art: 'glitterfade', artColor: '#d9a441' }), { 1: { art: 'stars', artColor: '#c9ced6' }, 3: { art: 'none', color: '#d9a441', finish: 'glitter' } }) }
];
const BLACK = '#0a0806'; LOOKS.forEach(l => { l.bg = BLACK; l.img = 'looks/' + l.name.toLowerCase().replace(/[^a-z]+/g, '-') + '.jpg'; }); // nền đen theo logo, mỗi mẫu chỉ đổi quầng sáng
const pick = l => ({ skin: st ? st.skin : 1, nails: l.nails.map(n => ({ shape: l.shape, len: l.len, ...n })) }); // dáng + độ dài lưu riêng từng ngón

/* ---------- trạng thái ---------- */
let st = null, look = 0, sel = -1, tab = 'looks', studio = false, setView = false, zoom = false, past = [], future = [];
st = pick(LOOKS[0]);
const KEY = 'nail-studio-v1';
const valid = d => { // chỉ nhận dữ liệu đúng khuôn (link chia sẻ do người khác tạo)
  try {
    const hex = c => /^#[0-9a-f]{6}$/i.test(c), int = (v, n) => Number.isInteger(v) && v >= 0 && v < n;
    if (!int(d.skin, SKINS.length) || d.nails.length !== 5) return null;
    return { skin: d.skin, nails: d.nails.map(n => { const shape = n.shape ?? d.shape, len = n.len ?? d.len; /* bản lưu cũ để chung cả tay */ if (!int(shape, 6) || !int(len, 4) || !hex(n.color) || !hex(n.artColor) || !hex(n.textColor) || !Object.hasOwn(N.FINISHES, n.finish) || !Object.hasOwn(N.ARTS, n.art) || !Object.hasOwn(N.GEMS, n.gem) || !Object.hasOwn(N.FONTS, n.font)) throw 0; return nail(n.color, n.finish, { shape, len, art: n.art, artColor: n.artColor, gem: n.gem, text: [...String(n.text)].slice(0, 3).join(''), font: n.font, textColor: n.textColor }); }) };
  } catch { return null; }
};
const saved = () => { try { return valid(JSON.parse(localStorage.getItem(KEY))); } catch { return null; } };
const store = () => { try { localStorage.setItem(KEY, JSON.stringify(st)); } catch {} };
const encode = d => 'd-' + [...new TextEncoder().encode(JSON.stringify([0, 0, d.skin, d.nails.map(n => [n.color, n.finish, n.art, n.artColor, n.gem, n.text, n.font, n.textColor, n.shape, n.len])]))].map(b => b.toString(16).padStart(2, '0')).join('');
const decode = h => { try { const [shape, len, skin, ns] = JSON.parse(new TextDecoder().decode(new Uint8Array(h.slice(2).match(/../g).map(x => parseInt(x, 16))))); return valid({ shape, len, skin, nails: ns.map(a => ({ color: a[0], finish: a[1], art: a[2], artColor: a[3], gem: a[4], text: a[5], font: a[6], textColor: a[7], shape: a[8], len: a[9] })) }); } catch { return null; } };

/* ---------- 3D ---------- */
let R3 = null;
function init3d() {
  const T = window.THREE, cv = $('#gl');
  const gl = new T.WebGLRenderer({ canvas: cv, antialias: true, alpha: true, preserveDrawingBuffer: false });
  gl.toneMapping = T.ACESFilmicToneMapping; gl.toneMappingExposure = 1.02; gl.shadowMap.enabled = true; gl.shadowMap.type = T.PCFSoftShadowMap;
  const scene = new T.Scene(), cam = new T.PerspectiveCamera(24, 1, 1, 300);

  // phòng chụp: các hộp đèn để móng có vệt sáng
  const room = new T.Scene(); room.background = new T.Color(.10, .085, .085);
  const lamp = (x, y, z, w, h, k, c = 0xffffff) => { const m = new T.Mesh(new T.PlaneGeometry(w, h), new T.MeshBasicMaterial({ color: new T.Color(c).multiplyScalar(k), side: T.DoubleSide })); m.position.set(x, y, z); m.lookAt(0, 0, 0); room.add(m); };
  lamp(-7, 5, 6, 3, 9, 9); lamp(8, 2, 5, 1.6, 10, 6, 0xfff0e6); lamp(0, 10, 1, 9, 5, 6); lamp(3, -3, 10, 6, 2, .8, 0xffd9cc); lamp(0, 2, -10, 14, 6, 1.2);
  scene.environment = new T.PMREMGenerator(gl).fromScene(room, .025).texture;
  const key = new T.DirectionalLight(0xfff4ea, 1.7); key.position.set(-9, 14, 16); key.castShadow = true; key.shadow.mapSize.set(1024, 1024); key.shadow.bias = -.0006; key.shadow.normalBias = .05; key.shadow.radius = 5;
  Object.assign(key.shadow.camera, { left: -11, right: 11, top: 14, bottom: -14, near: 1, far: 50 }); scene.add(key);
  const rim = new T.DirectionalLight(0xffffff, 1.2); rim.position.set(9, 5, -8); scene.add(rim);

  const rig = new T.Group(); scene.add(rig);
  const H = window.NailHand.build(T);
  const skin = new T.MeshPhysicalMaterial({ vertexColors: true, roughness: .52, sheen: .5, sheenRoughness: .5, sheenColor: new T.Color('#ff9d80'), envMapIntensity: .62, transparent: true });
  // cổ tay mờ dần vào nền
  skin.onBeforeCompile = s => {
    s.vertexShader = s.vertexShader.replace('#include <common>', '#include <common>\nvarying float vY;').replace('#include <begin_vertex>', '#include <begin_vertex>\nvY=position.y;');
    s.fragmentShader = s.fragmentShader.replace('#include <common>', '#include <common>\nvarying float vY;').replace('#include <dithering_fragment>', '#include <dithering_fragment>\ngl_FragColor.a*=smoothstep(-15.5,-9.5,vY);\n#ifdef PREMULTIPLIED_ALPHA\ngl_FragColor.rgb*=smoothstep(-15.5,-9.5,vY);\n#endif');
  };
  const hand = new T.Mesh(H.geometry, skin); hand.castShadow = hand.receiveShadow = true; rig.add(hand);

  const G = { crystal: new T.LatheGeometry([[0, -.75], [.95, .12], [1, .2], [.62, .52], [0, .52]].map(p => new T.Vector2(...p)), 8).rotateX(Math.PI / 2), pearl: new T.SphereGeometry(1, 20, 14) };
  { const s = new T.Shape(); s.moveTo(0, -.9); s.bezierCurveTo(-1.5, .1, -.9, 1.15, 0, .45); s.bezierCurveTo(.9, 1.15, 1.5, .1, 0, -.9);
    G.heart = new T.ExtrudeGeometry(s, { depth: .22, bevelEnabled: true, bevelSize: .14, bevelThickness: .16, bevelSegments: 4, curveSegments: 16 });
    const b = new T.Shape(); b.moveTo(0, 0); b.bezierCurveTo(.5, .55, 1.25, 1.0, 1.35, .45); b.bezierCurveTo(1.4, .1, 1.4, -.2, 1.3, -.45); b.bezierCurveTo(1.15, -.95, .5, -.5, 0, 0);
    G.bow = new T.ExtrudeGeometry(b, { depth: .16, bevelEnabled: true, bevelSize: .1, bevelThickness: .14, bevelSegments: 4, curveSegments: 14 }); }
  const M = {
    crystal: new T.MeshPhysicalMaterial({ color: '#ffffff', metalness: .85, roughness: .06, flatShading: true, envMapIntensity: 2.2, iridescence: 1, iridescenceIOR: 1.9, emissive: '#b9c4d6', emissiveIntensity: .28 }),
    pearl: new T.MeshPhysicalMaterial({ color: '#fbf1e8', roughness: .22, clearcoat: 1, iridescence: .7, iridescenceIOR: 1.6 }),
    heart: new T.MeshStandardMaterial({ color: '#f0bd58', metalness: 1, roughness: .3, envMapIntensity: 1.7, emissive: '#7a4a10', emissiveIntensity: .5 })
  };
  M.bow = new T.MeshPhysicalMaterial({ color: '#fff4f4', roughness: .25, clearcoat: 1 });

  const items = H.nails.map((h, i) => {
    const g = new T.Group(), gemsG = new T.Group(), col = document.createElement('canvas'), mr = document.createElement('canvas');
    const mat = new T.MeshPhysicalMaterial({ clearcoatRoughness: .04, roughness: 1, metalness: 1 });
    const mesh = new T.Mesh(new T.BufferGeometry(), mat); mesh.castShadow = mesh.receiveShadow = true; mesh.userData.i = i;
    g.add(mesh, gemsG); rig.add(g);
    return { h, g, gemsG, col, mr, mat, mesh, fk: '', pk: '' };
  });
  const lenOf = (it, n) => it.h.bed + N.EXT[n.len] * (.75 + it.h.w * .42);
  function apply(d) {
    skin.color.set(SKINS[d.skin]); skin.sheenColor.set(N.mix(SKINS[d.skin], '#ff8a70', .5));
    items.forEach((it, i) => {
      const n = d.nails[i], fk = n.shape + '/' + n.len, L = lenOf(it, n);
      if (it.fk !== fk) {
        it.f = N.form(n.shape, it.h.w, L); it.mesh.geometry.dispose(); it.mesh.geometry = N.geometry(T, it.f); it.fk = fk;
        for (const c of [it.col, it.mr]) { c.width = 300; c.height = Math.round(300 * L / it.f.arc); }
        for (const k of ['map', 'roughnessMap']) it.mat[k]?.dispose();
        const mk = c => { const t = new T.CanvasTexture(c); t.anisotropy = 8; return t; };
        it.mat.map = mk(it.col); it.mat.map.colorSpace = T.SRGBColorSpace; it.mat.roughnessMap = it.mat.metalnessMap = mk(it.mr);
      }
      const pk = fk + JSON.stringify(n); if (it.pk === pk) return; it.pk = pk;
      N.paint(it.col, it.mr, n, Math.max(.1, (L - it.h.bed * .97) / L), i + 1); it.mat.map.needsUpdate = it.mat.roughnessMap.needsUpdate = true;
      it.mat.clearcoat = n.finish === 'matte' ? 0 : 1; it.mat.iridescence = n.finish === 'pearl' ? 1 : 0; it.mat.iridescenceIOR = 1.7; it.mat.envMapIntensity = n.finish === 'chrome' ? 1.35 : 1; it.mat.needsUpdate = true;
      it.gemsG.clear();
      for (const [u, y, s, kind] of N.gems(n.gem, it.f, i + 1)) {
        const p = it.f.at(u, y, 1), a = u * it.f.width(y) * 1.08;
        const add = (geo, sx, z = 0) => { const m = new T.Mesh(geo, M[kind]); m.scale.set(sx * s, s, kind === 'crystal' ? s * .75 : s); m.position.set(p[0], p[1], p[2] + z); m.rotation.y = a; m.castShadow = true; it.gemsG.add(m); return m; };
        if (kind === 'bow') { add(G.bow, 1); const l = add(G.bow, 1); l.rotation.z = Math.PI; const k = add(G.pearl, .34, .04); k.scale.set(s * .34, s * .34, s * .34); }
        else add(G[kind], 1, kind === 'pearl' ? s * .35 : 0);
      }
    });
  }

  // tư thế: gắn trên tay hoặc bày thành bộ
  const q1 = new T.Quaternion(), e1 = new T.Euler(), p1 = new T.Vector3(); let blend = 0;
  function pose(t) {
    items.forEach((it, i) => {
      const k = i - 2, L = it.f.L; e1.set(-.12, 0, -k * .11); q1.setFromEuler(e1); p1.set(k * 1.72, -L / 2 - k * k * .13, 0);
      const s = 1 + .16 * t; it.g.position.copy(it.h.pos).lerp(p1, t); it.g.position.z += Math.sin(t * Math.PI) * 2; it.g.quaternion.copy(it.h.quat).slerp(q1, t); it.g.scale.setScalar(s);
    });
    skin.opacity = 1 - t; hand.visible = t < .98; hand.castShadow = t < .5;
  }

  // vật bay quanh ở trang đầu
  const floats = [], fr = N.rng(5);
  const spotsXY = [[-9.6, 7.8], [8.8, 8.4], [-11.5, -5.8], [10.8, -6.6], [-6.6, -9], [6.8, -9.4], [-6.4, 10.4], [5.8, 10.8]];
  spotsXY.forEach(([x, y], i) => { const k = ['heart', 'pearl', 'crystal'][i % 3], m = new T.Mesh(G[k], M[k]); const s = [.42, .38, .5][i % 3] * (.75 + fr() * .6); m.scale.setScalar(s); m.position.set(x, y, -3 + fr() * 5); m.userData = { y, a: fr() * 6, v: .3 + fr() * .4 }; m.rotation.set(fr() * 2, fr() * 6, fr()); scene.add(m); floats.push(m); });

  const cur = { x: 0, y: 1, d: 60, rx: 0, ry: 0 }; let ry = -.12, rx = 0, W = 1, Hh = 1, first = true, idle = 0;
  const v3 = new T.Vector3();
  function target() {
    let cx = 0, cy = 1.3, w = 14, h = 23;
    const small = innerWidth <= 860;
    if (setView) { cx = 0; cy = 0; w = 10.4; h = 6.5; }
    else if (studio) { cx = .1; cy = small ? 3.7 : 3.2; w = 13; h = small ? 19.5 : 18.5; }
    else if (small) { cy = 3.5 + Math.max(...st.nails.map(n => n.len)) * .15; h = 31.5; w = 14; }
    if (zoom || (studio && sel >= 0 && zoom)) { const it = items[sel < 0 ? 3 : sel]; v3.set(0, it.f.L * .45, 0).applyQuaternion(it.g.quaternion).multiplyScalar(it.g.scale.x).add(it.g.position).applyQuaternion(rig.quaternion); cx = v3.x; cy = v3.y; h = it.f.L + 1.6; w = 3.4; }
    const t = Math.tan(cam.fov * Math.PI / 360);
    return { x: cx, y: cy, d: Math.max(h / 2 / t, w / 2 / t / (W / Hh)) };
  }
  function size() { const b = $('#view').getBoundingClientRect(); if (!b.width || !b.height) return; W = b.width; Hh = b.height; gl.setPixelRatio(Math.min(devicePixelRatio || 1, 2)); gl.setSize(W, Hh, false); cam.aspect = W / Hh; cam.updateProjectionMatrix(); first = true; }
  function frame(now) {
    const t = now / 1000, g = target(), k = first || calm ? 1 : .085; first = false;
    for (const p of ['x', 'y', 'd']) cur[p] += (g[p] - cur[p]) * k;
    const sway = calm || drag || t - idle < 3 ? 0 : 1;
    cur.ry += (ry + (sway ? Math.sin(t * .6) * (zoom ? .1 : .16) : 0) - cur.ry) * (drag ? .35 : .05); cur.rx += (rx - cur.rx) * .12;
    const b = setView ? 1 : 0; blend += (b - blend) * (calm ? 1 : .1); if (Math.abs(b - blend) < .002) blend = b;
    rig.rotation.set(cur.rx, cur.ry, 0); pose(blend);
    floats.forEach(m => { m.visible = !studio; if (!calm) { m.position.y = m.userData.y + Math.sin(t * m.userData.v + m.userData.a) * .5; m.rotation.y += .004; m.rotation.x += .002; } });
    cam.position.set(cur.x, cur.y, cur.d); cam.lookAt(cur.x, cur.y, 0);
    gl.render(scene, cam);
  }
  // chụp ảnh thiết kế
  function shoot(w, h, asSet, bg, hi) {
    const keep = [blend, rig.rotation.x, rig.rotation.y]; const pr = gl.getPixelRatio();
    gl.setPixelRatio(1); gl.setSize(w, h, false); cam.aspect = w / h; cam.updateProjectionMatrix();
    pose(asSet ? 1 : 0); rig.rotation.set(0, asSet ? 0 : -.08, 0); floats.forEach(m => m.visible = false);
    const t = Math.tan(cam.fov * Math.PI / 360), [cy, vh, vw] = asSet ? [-.15, 6.6, 9.5] : [2.4, 19, 13];
    cam.position.set(0, cy, Math.max(vh / 2 / t, vw / 2 / t / cam.aspect)); cam.lookAt(0, cy, 0); gl.render(scene, cam);
    const c = document.createElement('canvas'); c.width = w; c.height = h; const g = c.getContext('2d'), q = g.createRadialGradient(w / 2, h / 2, 0, w / 2, h / 2, h * .7); q.addColorStop(0, hi); q.addColorStop(1, bg); g.fillStyle = q; g.fillRect(0, 0, w, h); g.drawImage(cv, 0, 0, w, h);
    blend = keep[0]; pose(blend); rig.rotation.set(keep[1], keep[2], 0); gl.setPixelRatio(pr); size(); return c.toDataURL('image/jpeg', .88);
  }

  let drag = null; const ray = new T.Raycaster();
  cv.addEventListener('pointerdown', e => { drag = { x: e.clientX, y: e.clientY, ry, rx, mv: 0 }; try { cv.setPointerCapture(e.pointerId); } catch {} });
  cv.addEventListener('pointermove', e => { if (!drag) return; const dx = e.clientX - drag.x, dy = e.clientY - drag.y; drag.mv = Math.max(drag.mv, Math.hypot(dx, dy)); ry = Math.max(-1.25, Math.min(1.25, drag.ry + dx * .008)); if (e.pointerType === 'mouse' || studio) rx = Math.max(-.5, Math.min(.6, drag.rx + dy * .005)); });
  const up = e => {
    if (!drag) return; const d = drag; drag = null; idle = performance.now() / 1000;
    if (e.type === 'pointerup' && d.mv < 7) { const b = cv.getBoundingClientRect(); ray.setFromCamera(new T.Vector2((e.clientX - b.left) / b.width * 2 - 1, 1 - (e.clientY - b.top) / b.height * 2), cam); const hit = ray.intersectObjects(items.map(i => i.mesh))[0]; if (hit) { if (!studio) openStudio(); sel = hit.object.userData.i; ui(); } }
  };
  cv.addEventListener('pointerup', up); cv.addEventListener('pointercancel', up);
  const ro = new ResizeObserver(size); ro.observe($('#view'));
  let on = true; const io = new IntersectionObserver(e => on = e[0].isIntersecting); io.observe($('#view'));
  const loop = now => { requestAnimationFrame(loop); if (on && !document.hidden) frame(now); };
  return { apply, shoot, size, face() { ry = -.12; rx = 0; }, start() { size(); requestAnimationFrame(loop); }, repaint() { items.forEach(i => i.pk = ''); } };
}

/* ---------- giá + ghi chú ---------- */
const services = () => S.services(st);
const price = () => { const l = services(); return '$' + l.reduce((t, x) => t + x[1], 0) + (l.some(x => x[2]) ? ' & up' : ''); };
function notes() {
  const groups = {};
  st.nails.forEach((n, i) => { const d = [`${N.SHAPES[n.shape]} ${N.LENGTHS[n.len].toLowerCase()} ` + colorName(n.color) + ' ' + N.FINISHES[n.finish].toLowerCase(), n.art !== 'none' && N.ARTS[n.art].toLowerCase() + (n.art === 'tortoise' ? '' : ' in ' + colorName(n.artColor).toLowerCase()), n.gem !== 'none' && N.GEMS[n.gem].toLowerCase(), n.text && `"${n.text}"`].filter(Boolean).join(' + '); (groups[d] ||= []).push(FINGER[i]); });
  // cả tay cùng dáng/độ dài thì chỉ ghi một lần ở đầu
  const [a] = st.nails, head = `${N.SHAPES[a.shape]} ${N.LENGTHS[a.len].toLowerCase()} `, same = st.nails.every(n => n.shape === a.shape && n.len === a.len);
  return (same ? head.trim().replace(' ', ', ') + '. ' : '') + Object.entries(groups).map(([d, f]) => `${f.length === 5 ? 'All' : f.join('/')}: ${same ? d.slice(head.length) : d}`).join('. ') + '.';
}

/* ---------- giao diện ---------- */
const edit = fn => { past.push(JSON.stringify(st)); if (past.length > 60) past.shift(); future = []; fn(); changed(); };
const each = fn => edit(() => st.nails.forEach((n, i) => { if (sel < 0 || sel === i) fn(n, i); }));
const changed = () => { store(); R3?.apply(st); ui(); };
const now = k => { const v = sel < 0 ? st.nails.map(n => n[k]) : [st.nails[sel][k]]; return v.every(x => x === v[0]) ? v[0] : null; };
const pressed = b => `aria-pressed="${!!b}"`;
const swatches = (k, id) => `<div class="sw">${COLORS.map(([n, c]) => `<button data-set="${k}" data-v="${c}" ${pressed(now(k) === c)} aria-label="${n}" title="${n}"><i style="background:${c}"></i></button>`).join('')}<label title="Any color"><i></i><input type="color" id="${id}" data-color="${k}" value="${now(k) || '#c8102e'}" aria-label="Any color"></label></div>`;
const shapeSvg = i => { const f = N.form(i, .56, 1.95), pts = []; for (let k = 0; k <= 40; k++) { const y = f.L * (1 - Math.cos(Math.PI * k / 40)) / 2; pts.push([f.at(1, y, 0)[0], y]); } const p = [...pts, ...pts.reverse().map(([x, y]) => [-x, y])].map(([x, y]) => `${(17 + x * 25).toFixed(1)},${(54 - y * 26).toFixed(1)}`).join(' '); return `<svg viewBox="0 0 34 56" aria-hidden="true"><polygon points="${p}" fill="currentColor"/></svg>`; };
const TABS = { looks: 'Looks', shape: 'Shape', color: 'Color', art: 'Art', gems: 'Gems', text: 'Letters', skin: 'Skin' };
const who = () => sel < 0 ? 'all nails' : `the ${FINGER[sel].toLowerCase()} nail`;
const PANES = {
  looks: () => `<h3>${sel < 0 ? 'Swap the whole set for a look' : 'Put a look on ' + who() + ' only'}</h3><div class="cells looks">${LOOKS.map((l, i) => `<button data-look="${i}"><img src="${l.img || ''}" alt="" loading="lazy">${esc(l.name)}</button>`).join('')}</div>`,
  shape: () => `<h3>Shape for ${who()}</h3><div class="cells">${N.SHAPES.map((s, i) => `<button data-set="shape" data-v="${i}" ${pressed(now('shape') === i)}>${shapeSvg(i)}${s}</button>`).join('')}</div><h3>Length for ${who()}</h3><div class="chips">${N.LENGTHS.map((s, i) => `<button data-set="len" data-v="${i}" ${pressed(now('len') === i)}>${s}</button>`).join('')}</div><small>${sel < 0 ? 'Changes every nail. Pick a finger above, or tap a nail on the hand, to change just one.' : 'Only this nail changes. Choose All to change the whole hand.'}</small>`,
  color: () => `<h3>Polish for ${who()}</h3>${swatches('color', 'c1')}<h3>Finish</h3><div class="cells">${Object.entries(N.FINISHES).map(([k, n]) => `<button data-set="finish" data-v="${k}" ${pressed(now('finish') === k)}><canvas data-fin="${k}" width="80" height="124"></canvas>${n}</button>`).join('')}</div>`,
  art: () => `<h3>Art color for ${who()}</h3>${swatches('artColor', 'c2')}${Object.entries(N.ART_GROUPS).map(([g, l]) => `<h3>${g}</h3><div class="cells">${Object.entries(l).map(([k, n]) => `<button data-set="art" data-v="${k}" ${pressed(now('art') === k)}><canvas data-art="${k}" width="80" height="124"></canvas>${n}</button>`).join('')}</div>`).join('')}`,
  gems: () => `<h3>Gems and charms for ${who()}</h3><div class="chips">${Object.entries(N.GEMS).map(([k, n]) => `<button data-set="gem" data-v="${k}" ${pressed(now('gem') === k)}>${n}</button>`).join('')}</div><small>Tip: accent one or two nails. Tap a nail on the hand to choose it.</small>`,
  text: () => `<h3>${sel < 0 ? 'Spell a word across the hand' : 'Letters on ' + who()}</h3><input class="word" id="word" maxlength="${sel < 0 ? 5 : 3}" autocomplete="off" placeholder="${sel < 0 ? 'Up to 5 letters, like BELLA' : 'Up to 3 letters'}" value="${esc(sel < 0 ? st.nails.map(n => [...n.text][0] || ' ').join('').trimEnd() : st.nails[sel].text)}" aria-label="Letters"><h3>Lettering</h3><div class="chips">${Object.entries(N.FONTS).map(([k, f]) => `<button data-set="font" data-v="${k}" ${pressed(now('font') === k)} style="font:${f[3]} 19px ${f[1].replace(/"/g, "'")}">${f[0]}</button>`).join('')}</div><h3>Letter color</h3>${swatches('textColor', 'c3')}`,
  skin: () => `<h3>Match your skin tone</h3><div class="sw">${SKINS.map((c, i) => `<button data-all="skin" data-v="${i}" ${pressed(st.skin === i)} aria-label="Skin tone ${i + 1}"><i style="background:${c}"></i></button>`).join('')}</div><small>Only changes the preview, so you can judge the color against your hand.</small>`
};
const I = { undo: '<path d="M9 14 4 9l5-5M4 9h10a6 6 0 0 1 0 12h-3"/>', redo: '<path d="m15 14 5-5-5-5M20 9H10a6 6 0 0 0 0 12h3"/>', mix: '<path d="M3 7h4l10 10h4M3 17h4l3-3M14 10l3-3h4M18 4l3 3-3 3M18 14l3 3-3 3"/>', hand: '<path d="M8 12V5a1.5 1.5 0 0 1 3 0v5V4a1.5 1.5 0 0 1 3 0v6-4a1.5 1.5 0 0 1 3 0v8a7 7 0 0 1-7 7c-3 0-4-1.500-6-5l-1-2a1.500 1.500 0 0 1 2.500-1.500L8 15"/>', zoom: '<circle cx="11" cy="11" r="6"/><path d="m20 20-4.500-4.500M11 8.500v5M8.500 11h5"/>' };
let dirty = '';
function ui() {
  const l = LOOKS[look]; $('#price').textContent = price();
  if (!studio) return;
  $('#fingers').innerHTML = ['All', ...FINGER].map((f, i) => `<button data-f="${i - 1}" ${pressed(sel === i - 1)}><i style="background:${i ? st.nails[i - 1].color : `linear-gradient(90deg,${st.nails.map((n, k) => `${n.color} ${k * 20}% ${k * 20 + 20}%`).join(',')})`}"></i>${f}</button>`).join('');
  $('#tabs').innerHTML = Object.entries(TABS).map(([k, n]) => `<button role="tab" data-tab="${k}" aria-selected="${tab === k}">${n}</button>`).join('');
  const typing = document.activeElement?.id === 'word' || document.activeElement?.type === 'color';
  if (!typing || dirty !== tab + sel) { const o = $('#opts'), y = dirty === tab + sel ? o.scrollTop : 0; o.innerHTML = PANES[tab](); o.scrollTop = y; dirty = tab + sel; swatchArt(); const s = $('#tabs [aria-selected=true]'), b = $('#tabs'); b.scrollLeft = s.offsetLeft - b.clientWidth / 2 + s.offsetWidth / 2; }
  $('#tools').innerHTML = [['undo', 'Undo', !past.length], ['redo', 'Redo', !future.length], ['mix', 'Surprise me'], ['hand', setView ? 'Show hand' : 'Nails only'], ['zoom', zoom ? 'Zoom out' : 'Zoom in']].map(([k, n, off]) => `<button data-t="${k}" aria-label="${n}" title="${n}" ${off ? 'disabled' : ''}><svg viewBox="0 0 24 24" aria-hidden="true">${I[k]}</svg>${k === 'undo' || k === 'redo' ? '' : `<span>${n}</span>`}</button>`).join('');
}
function swatchArt() {
  const n = st.nails[sel < 0 ? 0 : sel];
  $$('#opts canvas').forEach(c => { const f = c.dataset.fin; N.paint(c, null, f ? nail(n.color, f) : { ...nail(n.color, 'gloss'), art: c.dataset.art, artColor: n.artColor }, .3, 2);
    if (f) { const g = c.getContext('2d'); const q = g.createLinearGradient(0, 0, 80, 0); const a = f === 'matte' ? 0 : f === 'chrome' ? .95 : .45; q.addColorStop(.12, '#fff0'); q.addColorStop(.24, `rgba(255,255,255,${a})`); q.addColorStop(.36, '#fff0'); if (f === 'chrome') { q.addColorStop(.6, '#0007'); q.addColorStop(.85, '#fff9'); } if (f === 'pearl') { q.addColorStop(.6, '#8fd3ff66'); q.addColorStop(.85, '#ff9fd066'); } g.fillStyle = q; g.fillRect(0, 0, 80, 124); } });
}
function theme(l) { const r = document.documentElement.style; r.setProperty('--hi', l.hi); }
function showLook(i) {
  look = i; const l = LOOKS[i]; theme(l); $('#name').textContent = l.name; $('#desc').textContent = l.desc; $('#ghost').textContent = (l.name + '   ').repeat(8);
  $$('#thumbs button').forEach((b, k) => b.setAttribute('aria-pressed', k === i));
  st = pick(l); R3?.apply(st); ui();
}
function openStudio(keep) { studio = true; past = []; future = []; sel = -1; zoom = false; if (!keep) store(); document.documentElement.classList.add('studio'); if (location.hash !== '#studio') { try { history.pushState(null, '', '#studio'); } catch { location.hash = 'studio'; } } scrollTo(0, 0); ui(); R3?.size(); }
function closeStudio() { studio = zoom = setView = false; document.documentElement.classList.remove('studio'); R3?.face(); showLook(look); scrollTo(0, 0); R3?.size(); }
function surprise() {
  const r = Math.random, any = a => a[Math.floor(r() * a.length)], base = any(COLORS)[1], ac = any(COLORS.filter(c => c[1] !== base))[1], arts = Object.keys(N.ARTS).filter(k => k !== 'none'), fin = any(['gloss', 'gloss', 'chrome', 'cateye', 'glitter', 'pearl', 'matte', 'jelly']);
  const shape = Math.floor(r() * 6), len = Math.floor(r() * 4), art = any(arts), a = any([[1, 3], [2], [3], [2, 4]]), gem = any(['one', 'trio', 'line', 'crown', 'pearls', 'heart', 'bow', 'halo', 'pave']);
  st.nails = five(nail(base, fin, { shape, len })); a.forEach(i => Object.assign(st.nails[i], { art, artColor: ac, finish: 'gloss' })); st.nails[any([0, 3])].gem = gem;
}
function bookSheet() {
  const l = LOOKS[look]; $('#shot').src = R3 ? R3.shoot(640, 860, false, l.bg, l.hi) : ''; $('#summary').textContent = notes(); $('#price2').textContent = price(); $('#svc').innerHTML = services().map(([n, p, up]) => `<li><span>${esc(n)}</span><b>${p ? '$' + p + (up ? ' & up' : '') : 'ask salon'}</b></li>`).join(''); $('#copy').textContent = 'Copy design notes';
  const u = new URL(S.bookingUrl); u.searchParams.set('note', notes()); $('#go').href = u; $('#sheet').showModal();
}

document.addEventListener('click', e => {
  const b = e.target.closest('button,a'); if (!b) return; const d = b.dataset;
  if (d.look !== undefined) { const i = +d.look; if (studio && sel >= 0) { const l = pick(LOOKS[i]).nails; edit(() => { st.nails[sel] = l[sel].art !== 'none' || l[sel].gem !== 'none' ? l[sel] : l.find(n => n.art !== 'none' || n.gem !== 'none') || l[sel]; }); } else if (studio) { look = i; theme(LOOKS[i]); edit(() => { st = pick(LOOKS[i]); }); } else showLook(i); if (b.closest('#grid')) openStudio(); }
  else if (d.tag) { tag = d.tag; fill(); $$('#thumbs button').forEach((b, k) => b.setAttribute('aria-pressed', k === look)); $(`[data-tag="${tag}"]`).focus(); }
  else if (d.f) { sel = +d.f; ui(); }
  else if (d.tab) { tab = d.tab; ui(); }
  else if (d.set) each(n => { n[d.set] = d.set === 'shape' || d.set === 'len' ? +d.v : d.v; if (d.set === 'artColor' && n.art === 'none' && sel >= 0) n.art = 'french'; });
  else if (d.all) edit(() => { st[d.all] = +d.v; });
  else if (d.t === 'undo' && past.length) { future.push(JSON.stringify(st)); st = JSON.parse(past.pop()); changed(); }
  else if (d.t === 'redo' && future.length) { past.push(JSON.stringify(st)); st = JSON.parse(future.pop()); changed(); }
  else if (d.t === 'mix') edit(surprise);
  else if (d.t === 'hand') { setView = !setView; R3?.face(); ui(); }
  else if (d.t === 'zoom') { zoom = !zoom; ui(); }
  else if (b.id === 'design' || d.design !== undefined) { if (b.id === 'design') tab = 'shape'; openStudio(); }
  else if (b.id === 'exit') { if (location.hash) { try { history.replaceState(null, '', '#top'); } catch {} } closeStudio(); }
  else if (d.booknow !== undefined) bookSheet();
  else if (b.id === 'close') $('#sheet').close();
  else if (b.id === 'copy') { navigator.clipboard?.writeText(notes()).then(() => b.textContent = 'Copied', () => b.textContent = 'Select the text above to copy'); }
  if (b.classList.contains('logo') && studio) { e.preventDefault(); closeStudio(); }
});
$('#sheet').addEventListener('click', e => { if (e.target.id === 'sheet') e.target.close(); });
document.addEventListener('input', e => {
  const t = e.target;
  if (t.dataset.color) each(n => { n[t.dataset.color] = t.value; });
  if (t.id === 'word') { const c = [...t.value]; edit(() => sel < 0 ? st.nails.forEach((n, i) => n.text = (c[i] || '').trim()) : st.nails[sel].text = t.value.trim()); }
});
document.addEventListener('focusout', e => { if (e.target.id === 'word' || e.target.type === 'color') setTimeout(ui, 0); });
addEventListener('keydown', e => { if ((e.ctrlKey || e.metaKey) && e.key.toLowerCase() === 'z' && studio && e.target.id !== 'word') { e.preventDefault(); $(`[data-t=${e.shiftKey ? 'redo' : 'undo'}]`)?.click(); } });
function route() {
  const h = location.hash.slice(1);
  if (h.startsWith('d-')) { const d = decode(h); if (d) { st = d; R3?.apply(st); openStudio(); } }
  else if (h === 'studio') { if (!studio) { const s = saved(); if (s) { st = s; R3?.apply(st); } openStudio(true); } }
  else if (studio) closeStudio();
}
addEventListener('hashchange', route); addEventListener('popstate', route);

/* ---------- khởi động ---------- */
$$('[data-book]').forEach(a => { a.href = S.bookingUrl; a.target = '_blank'; a.rel = 'noopener'; });
let tag = 'All';
const tile = (l, i) => `<button data-look="${i}" aria-label="${esc(l.name)}" title="${esc(l.name)}"><img src="${l.img || ''}" alt=""></button>`;
const fill = () => { $('#thumbs').innerHTML = LOOKS.map(tile).join(''); $('#all').textContent = `See all ${LOOKS.length} looks`; const T = ['All', ...new Set(LOOKS.map(l => l.tag))]; $('#filter').innerHTML = T.map(t => `<button data-tag="${t}" ${pressed(t === tag)}>${t}</button>`).join(''); $('#grid').innerHTML = LOOKS.map((l, i) => tag !== 'All' && l.tag !== tag ? '' : `<button data-look="${i}"><span style="background:${l.bg}"><img src="${l.img || ''}" alt="" loading="lazy"></span><b>${esc(l.name)}</b><small>${esc(l.desc)}</small></button>`).join(''); };
$('#menu').innerHTML = S.menu.map(([g, l]) => `<div><h3>${esc(g)}</h3><ul>${l.map(([n, p]) => `<li><span>${esc(n)}</span><b>${esc(p)}</b></li>`).join('')}</ul></div>`).join('');
showLook(0);
const fonts = Promise.race([Promise.all(Object.values(N.FONTS).map(f => document.fonts.load(`${f[3]} 40px ${f[1]}`, 'Aa'))), new Promise(r => setTimeout(r, 2500))]).catch(() => {});
requestAnimationFrame(() => setTimeout(() => {
  try {
    R3 = init3d();
    window.bakeLooks = () => LOOKS.map(l => { R3.apply({ ...pick(l), skin: 1 }); return [l.img, R3.shoot(420, 488, true, l.bg, l.hi)]; }); // dùng khi thêm hoặc sửa mẫu, xem HUONG-DAN.txt
    fill(); showLook(0); R3.start(); $('#wait').remove(); route();
    fonts.then(() => { R3.repaint(); R3.apply(st); });
  } catch (err) { console.error(err); fill(); $('#wait').textContent = 'This browser can’t show 3D. Try the latest Chrome or Safari.'; route(); }
}, 30));
}
