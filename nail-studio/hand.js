/* Dựng bàn tay 3D bằng công thức (SDF + surface nets), không cần tải model.
   window.NailHand = { build(THREE) -> {geometry, nails:[{pos, quat, w, bed}]} }   đơn vị: cm */
window.NailHand = (() => {
  const V = (x, y, z) => [x, y, z];
  const add = (a, b, k = 1) => [a[0] + b[0] * k, a[1] + b[1] * k, a[2] + b[2] * k];
  const dot = (a, b) => a[0] * b[0] + a[1] * b[1] + a[2] * b[2];
  const norm = a => { const l = Math.hypot(...a) || 1; return [a[0] / l, a[1] / l, a[2] / l]; };
  const cross = (a, b) => [a[1] * b[2] - a[2] * b[1], a[2] * b[0] - a[0] * b[2], a[0] * b[1] - a[1] * b[0]];
  const smin = (a, b, k) => { const h = Math.max(k - Math.abs(a - b), 0) / k; return Math.min(a, b) - h * h * k * .25; };

  // khối nón bo tròn nối 2 điểm
  function cone(a, b, r1, r2) {
    const ba = add(b, a, -1), l2 = dot(ba, ba), rr = r1 - r2, a2 = l2 - rr * rr, il2 = 1 / l2;
    return (x, y, z) => {
      const px = x - a[0], py = y - a[1], pz = z - a[2];
      const yy = px * ba[0] + py * ba[1] + pz * ba[2], zz = yy - l2;
      const qx = px * l2 - ba[0] * yy, qy = py * l2 - ba[1] * yy, qz = pz * l2 - ba[2] * yy;
      const x2 = qx * qx + qy * qy + qz * qz, y2 = yy * yy * l2, z2 = zz * zz * l2;
      const k = Math.sign(rr) * rr * rr * x2;
      if (Math.sign(zz) * a2 * z2 > k) return Math.sqrt(x2 + z2) * il2 - r2;
      if (Math.sign(yy) * a2 * y2 < k) return Math.sqrt(x2 + y2) * il2 - r1;
      return (Math.sqrt(x2 * a2 * il2) + yy * rr) * il2 - r1;
    };
  }

  // gốc ngón, góc xoè, chiều dài 3 đốt, bán kính, độ gập, nửa bề rộng móng, nền móng, độ xoay mặt móng
  const FINGERS = [
    { k: V(-2.5, -6.3, -.35), fan: .60, len: [2.6, 3.2, 2.35], r: [1.12, .92, .86, .66], bend: [.10, -.16, -.04], fanStep: [0, -.20, -.12], w: .66, bed: 1.42, roll: -.1, thumb: 1 },
    { k: V(-2.72, -.2, .02), fan: .135, len: [4.1, 2.55, 1.9], r: [.86, .76, .67, .52], bend: [.02, .13, .10], w: .56, bed: 1.22, roll: -.03 },
    { k: V(-.86, .25, .16), fan: .03, len: [4.5, 2.95, 2.0], r: [.87, .77, .68, .53], bend: [.03, .12, .10], w: .59, bed: 1.27, roll: 0 },
    { k: V(.98, .0, .08), fan: -.075, len: [4.2, 2.75, 1.95], r: [.83, .73, .645, .505], bend: [.06, .15, .11], w: .55, bed: 1.2, roll: .02 },
    { k: V(2.62, -.75, -.12), fan: -.205, len: [3.3, 2.0, 1.7], r: [.73, .63, .55, .43], bend: [.05, .14, .10], w: .455, bed: 1.0, roll: .05 }
  ];

  function skeleton(f) {
    const pts = [f.k]; let bend = 0, fan = f.fan; const dirs = [];
    for (let i = 0; i < 3; i++) {
      bend += f.bend[i]; fan += f.fanStep ? f.fanStep[i] : 0;
      const d = norm([-Math.sin(fan) * Math.cos(bend), Math.cos(fan) * Math.cos(bend), -Math.sin(bend)]);
      dirs.push(d); pts.push(add(pts[i], d, f.len[i]));
    }
    // điểm cuối lùi vào để đầu ngón bo tròn
    const d = dirs[2], side = norm(cross(d, V(Math.sin(f.roll), 0, Math.cos(f.roll)))), n = cross(side, d);
    return { pts, dirs, side, n };
  }

  function build(THREE) {
    const fs = FINGERS.map(f => ({ ...f, ...skeleton(f) }));
    const fingers = fs.map(f => {
      const [a, b, c, d] = f.pts, [r0, r1, r2, r3] = f.r;
      const s1 = cone(a, b, r0, r1), s2 = cone(b, c, r1, r2), s3 = cone(c, d, r2, r3);
      // đệm thịt mặt dưới đầu ngón
      const mid = add(add(c, f.dirs[2], f.len[2] * .62), f.n, -.1);
      const pad = cone(mid, add(mid, f.dirs[2], .35), r2 * .93, r3 * 1.05);
      return (x, y, z) => {
        let q = smin(s1(x, y, z), s2(x, y, z), .06);
        q = smin(q, s3(x, y, z), .06); q = smin(q, pad(x, y, z), .12); return q;
      };
    });
    const wr = V(0, -8.6, -.5);
    const palm = [
      cone(V(-2.55, -.7, -.3), V(-1.35, -7.9, -.55), 1.0, 1.25),
      cone(V(-.86, -.35, -.2), V(-.5, -7.9, -.4), 1.04, 1.3),
      cone(V(.95, -.6, -.28), V(.45, -7.9, -.45), 1.0, 1.28),
      cone(V(2.45, -1.35, -.45), V(1.25, -7.9, -.6), .92, 1.2),
      cone(V(-2.35, -5.6, -.75), V(-1.1, -8.4, -.7), 1.3, 1.25)
    ];
    const arm = [cone(add(wr, V(-.75, 0, 0)), V(-1.0, -22, -.6), 1.42, 1.95), cone(add(wr, V(.8, 0, 0)), V(1.05, -22, -.6), 1.4, 1.95)];
    const web = cone(V(-2.4, -3.0, -.55), V(-2.75, -5.3, -.55), .55, .85);

    const base = (x, y, z) => {
      let p = palm[0](x, y, z);
      for (let i = 1; i < 5; i++) p = smin(p, palm[i](x, y, z), .9);
      p = smin(p, smin(arm[0](x, y, z), arm[1](x, y, z), 1), .7);
      let q = smin(p, web(x, y, z), 1.1);
      q = smin(q, fingers[0](x, y, z), .9);
      let g = fingers[1](x, y, z);
      for (let i = 2; i < 5; i++) g = smin(g, fingers[i](x, y, z), .07);
      return smin(q, g, .55);
    };
    // chi tiết nhỏ: nếp khớp, gân tay
    const creases = [];
    fs.forEach(f => {
      const at = (p, d, off, amp, w) => creases.push({ p: add(p, d, off), d, n: f.n, amp, w, r: f.r[1] });
      if (f.thumb) { at(f.pts[2], f.dirs[1], 0, .010, .13); return; }
      at(f.pts[1], f.dirs[0], .12, .012, .12); at(f.pts[1], f.dirs[0], -.2, .010, .12); at(f.pts[2], f.dirs[1], 0, .010, .12);
    });
    const detail = (x, y, z) => {
      let d = 0;
      for (const c of creases) {
        const px = x - c.p[0], py = y - c.p[1], pz = z - c.p[2];
        if (px * px + py * py + pz * pz > 1.6) continue;
        const u = px * c.d[0] + py * c.d[1] + pz * c.d[2], up = px * c.n[0] + py * c.n[1] + pz * c.n[2];
        if (up <= 0) continue;
        const curve = u + .12 * (1 - up / c.r);
        d += c.amp * Math.exp(-(curve * curve) / (c.w * c.w)) * Math.min(1, up * 1.6);
      }
      return base(x, y, z) + d;
    };

    /* surface nets, bỏ qua các khối ở xa bề mặt */
    const h = .13, B = 6, lo = [-7.2, -17, -3.2], n = [96, 216, 48];
    const nx = n[0] + 1, ny = n[1] + 1, nz = n[2] + 1, F = new Float32Array(nx * ny * nz).fill(9);
    const id = (i, j, k) => i + nx * (j + ny * k);
    const reach = h * B * .5 * Math.sqrt(3) * 1.25 + h;
    const live = [];
    for (let k = 0; k < n[2]; k += B) for (let j = 0; j < n[1]; j += B) for (let i = 0; i < n[0]; i += B) {
      const c = base(lo[0] + (i + B / 2) * h, lo[1] + (j + B / 2) * h, lo[2] + (k + B / 2) * h);
      if (Math.abs(c) > reach) { if (c < 0) for (let a = 0; a <= B; a++) for (let b = 0; b <= B; b++) for (let e = 0; e <= B; e++) { const q = id(i + a, j + b, k + e); if (F[q] === 9) F[q] = -9; } continue; }
      live.push([i, j, k]);
    }
    for (const [i, j, k] of live) for (let e = 0; e <= B; e++) for (let b = 0; b <= B; b++) for (let a = 0; a <= B; a++) {
      const q = id(i + a, j + b, k + e);
      if (Math.abs(F[q]) === 9) F[q] = base(lo[0] + (i + a) * h, lo[1] + (j + b) * h, lo[2] + (k + e) * h);
    }
    const map = new Int32Array(nx * ny * nz).fill(-1), P = [], idx = [], cells = [];
    const off = [0, 1, nx, nx + 1, nx * ny, nx * ny + 1, nx * ny + nx, nx * ny + nx + 1];
    const edges = [[0, 1], [2, 3], [4, 5], [6, 7], [0, 2], [1, 3], [4, 6], [5, 7], [0, 4], [1, 5], [2, 6], [3, 7]];
    for (const [bi, bj, bk] of live) for (let k = bk; k < bk + B; k++) for (let j = bj; j < bj + B; j++) for (let i = bi; i < bi + B; i++) {
      const q = id(i, j, k); let m = 0;
      for (let c = 0; c < 8; c++) if (F[q + off[c]] < 0) m |= 1 << c;
      if (m === 0 || m === 255) continue;
      let x = 0, y = 0, z = 0, cnt = 0;
      for (const [a, b] of edges) {
        const fa = F[q + off[a]], fb = F[q + off[b]];
        if (fa < 0 === fb < 0) continue;
        const t = fa / (fa - fb);
        x += (a & 1) + t * ((b & 1) - (a & 1)); y += (a >> 1 & 1) + t * ((b >> 1 & 1) - (a >> 1 & 1)); z += (a >> 2) + t * ((b >> 2) - (a >> 2)); cnt++;
      }
      map[q] = P.length / 3; P.push(lo[0] + (i + x / cnt) * h, lo[1] + (j + y / cnt) * h, lo[2] + (k + z / cnt) * h); cells.push([i, j, k, q]);
    }
    const quad = (a, b, c, d, flip) => { if (a < 0 || b < 0 || c < 0 || d < 0) return; flip ? idx.push(a, c, b, b, c, d) : idx.push(a, b, c, b, d, c); };
    for (const [i, j, k, q] of cells) {
      const s = F[q] < 0, X = 1, Y = nx, Z = nx * ny;
      if (j && k && s !== F[q + X] < 0) quad(map[q - Y - Z], map[q - Z], map[q - Y], map[q], !s);
      if (i && k && s !== F[q + Y] < 0) quad(map[q - X - Z], map[q - X], map[q - Z], map[q], !s);
      if (i && j && s !== F[q + Z] < 0) quad(map[q - X - Y], map[q - Y], map[q - X], map[q], !s);
    }
    const nails = fs.map(f => {
      const d = f.dirs[2], tip = add(f.pts[3], d, f.r[3]);
      let o = add(tip, d, -f.bed);
      // dò từ ngoài vào để gốc móng nằm đúng trên da
      let t = 2; for (let i = 0; i < 40; i++) { const p = add(o, f.n, t); t -= base(...p); }
      const o2 = add(tip, d, -f.bed * .35); let t2 = 2; for (let i = 0; i < 40; i++) { const p = add(o2, f.n, t2); t2 -= base(...p); }
      const a = add(o, f.n, t), b = add(o2, f.n, Math.max(t2, t - .16));
      const y = norm(add(b, a, -1)), x = norm(cross(y, f.n)), z = cross(x, y);
      const m = new THREE.Matrix4().makeBasis(new THREE.Vector3(...x), new THREE.Vector3(...y), new THREE.Vector3(...z));
      return { a, x, y, z, pos: new THREE.Vector3(...add(a, z, -.01)), quat: new THREE.Quaternion().setFromRotationMatrix(m), w: f.w, bed: f.bed, r: f.r[2] };
    });
    // đưa đỉnh về đúng bề mặt, pháp tuyến + sắc da tính từ công thức
    const N = new Float32Array(P.length), C = new Float32Array(P.length), e = .02;
    const grad = (f, x, y, z) => norm([f(x + e, y, z) - f(x - e, y, z), f(x, y + e, z) - f(x, y - e, z), f(x, y, z + e) - f(x, y, z - e)]);
    const warm = [];
    fs.forEach(f => { warm.push([f.pts[1], .95, .42], [f.pts[2], .7, .3], [add(f.pts[3], f.n, -.2), .95, .8]); if (!f.thumb) warm.push([add(f.pts[0], V(0, -.1, .7)), 1.15, .5]); });
    for (let i = 0; i < P.length; i += 3) {
      let x = P[i], y = P[i + 1], z = P[i + 2];
      const g = grad(base, x, y, z), d = detail(x, y, z);
      x -= g[0] * d; y -= g[1] * d; z -= g[2] * d; P[i] = x; P[i + 1] = y; P[i + 2] = z;
      for (const q of nails) { // hạ da dưới móng xuống để da không đâm qua móng
        const v = [x - q.a[0], y - q.a[1], z - q.a[2]], v0 = dot(v, q.y), u0 = Math.abs(dot(v, q.x)) / q.w, n0 = dot(v, q.z);
        if (v0 < 0 || v0 > 2.2 || u0 > 1.15 || n0 < -.75) continue;
        const k = .11 * Math.min(1, v0 / .16) * Math.min(1, (1.15 - u0) / .25);
        P[i] -= q.z[0] * k; P[i + 1] -= q.z[1] * k; P[i + 2] -= q.z[2] * k;
      }
      const m = grad(detail, x, y, z); N[i] = m[0]; N[i + 1] = m[1]; N[i + 2] = m[2];
      let w = 0; for (const [p, r, a] of warm) { const q = ((x - p[0]) ** 2 + (y - p[1]) ** 2 + (z - p[2]) ** 2) / (r * r); if (q < 6) w += a * Math.exp(-q * 1.4); }
      w = Math.min(1, w); const c = Math.max(0, detail(x, y, z) - base(x, y, z)) * 5;
      C[i] = 1 - c * .5; C[i + 1] = 1 - w * .16 - c; C[i + 2] = 1 - w * .15 - c;
    }
    const geometry = new THREE.BufferGeometry();
    geometry.setAttribute('position', new THREE.Float32BufferAttribute(P, 3));
    geometry.setAttribute('normal', new THREE.BufferAttribute(N, 3));
    geometry.setAttribute('color', new THREE.BufferAttribute(C, 3));
    geometry.setIndex(idx);

    return { geometry, nails };
  }
  return { build };
})();
