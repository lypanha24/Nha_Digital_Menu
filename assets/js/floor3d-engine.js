/**
 * Sauber WebGL 360° Live Floor Renderer (powered by LSP Live Order 3D Kit v0.4)
 * Dependency-free WebGL GPU renderer with automatic Canvas 2D fallback,
 * 360° orbit, tilt, pinch/wheel zoom, 2D top-down mode, and live 3D layout editing.
 */
(() => {
  'use strict';

  const TAU = Math.PI * 2;
  const DEFAULT_ELEVATION = 1.01;
  const MIN_ELEVATION = 0.58;
  const MAX_ELEVATION = Math.PI / 2 - 0.012;
  const FLOOR_X = 9.2;
  const FLOOR_Z = 6.65;
  const COORD_X = 7.5;
  const COORD_Z = 5.55;

  const STATUS_PALETTE = {
    free:      { color: '#10b981', dark: '#047857', soft: '#ecfdf5' },
    occupied:  { color: '#3b82f6', dark: '#1d4ed8', soft: '#eff6ff' },
    new:       { color: '#2563eb', dark: '#1e40af', soft: '#dbeafe' },
    preparing: { color: '#d97706', dark: '#92400e', soft: '#fef3c7' },
    ready:     { color: '#059669', dark: '#065f46', soft: '#d1fae5' },
    served:    { color: '#16a34a', dark: '#166534', soft: '#dcfce7' },
    payment:   { color: '#8b5cf6', dark: '#5b21b6', soft: '#f3e8ff' },
    alert:     { color: '#e11d48', dark: '#9f1239', soft: '#ffe4e6' },
    disabled:  { color: '#64748b', dark: '#334155', soft: '#f1f5f9' }
  };

  const THEME_PALETTE = {
    marble: {
      slab: ['#bfc4b7', '#aeb5a9', '#a3ada0', '#c2c7ba'],
      top: '#d9d9c9', edge: '#b2b7aa', tileBase: [216, 215, 200],
      runner: '#c4c0b0', wallLow: '#c8c6b9', wallSide: '#bbbdaf',
      wallBack: '#d6cbb4', slat: '#a88b66', barBody: '#a88a64',
      barTop: '#e1d9ca', barSlat: '#8c7252', divider: '#c5c6b8', dividerCap: '#8e9c8a',
      tableRound: '#ddd4bd', tableRect: '#b58b59', chairRound: '#809386', chairRect: '#a49a80'
    },
    wood: {
      slab: ['#b89b78', '#a58765', '#967857', '#c2a684'],
      top: '#dfc7a7', edge: '#b99c79', tileBase: [222, 198, 166],
      runner: '#cda982', wallLow: '#d7c4ab', wallSide: '#cbb69c',
      wallBack: '#eadbc7', slat: '#9c7147', barBody: '#8d623a',
      barTop: '#f3e9dc', barSlat: '#6f4b2a', divider: '#d2bfa6', dividerCap: '#6f8f72',
      tableRound: '#f2eadf', tableRect: '#a47148', chairRound: '#6b8e78', chairRect: '#8d775f'
    },
    slate: {
      slab: ['#1e293b', '#172033', '#0f172a', '#243248'],
      top: '#243046', edge: '#334155', tileBase: [38, 50, 72],
      runner: '#1e293b', wallLow: '#334155', wallSide: '#293548',
      wallBack: '#1e293b', slat: '#6366f1', barBody: '#312e81',
      barTop: '#cbd5e1', barSlat: '#4f46e5', divider: '#334155', dividerCap: '#38bdf8',
      tableRound: '#cbd5e1', tableRect: '#64748b', chairRound: '#4f46e5', chairRect: '#0ea5e9'
    },
    terrazzo: {
      slab: ['#cfb49e', '#bfa38d', '#b0937d', '#d8bead'],
      top: '#f4e3d3', edge: '#d4b8a4', tileBase: [243, 225, 210],
      runner: '#e4cbb7', wallLow: '#e8d5c5', wallSide: '#dcc6b4',
      wallBack: '#f7ebe1', slat: '#c08497', barBody: '#b57ba6',
      barTop: '#ffffff', barSlat: '#935d86', divider: '#e5d0c0', dividerCap: '#a78bfa',
      tableRound: '#ffffff', tableRect: '#d4a373', chairRound: '#f472b6', chairRect: '#a78bfa'
    }
  };

  const clamp = (v, lo, hi) => Math.max(lo, Math.min(hi, v));
  const wrapAngle = a => ((a % TAU) + TAU) % TAU;
  const pctToWorldX = px => clamp(((Number(px) - 50) / 50) * COORD_X, -FLOOR_X + 1.35, FLOOR_X - 1.35);
  const pctToWorldZ = py => clamp(((Number(py) - 50) / 50) * COORD_Z, -FLOOR_Z + 1.15, FLOOR_Z - 1.15);
  const worldToPctX = wx => clamp(Math.round((wx / COORD_X) * 50 + 50), 6, 94);
  const worldToPctZ = wz => clamp(Math.round((wz / COORD_Z) * 50 + 50), 6, 94);

  function escapeHTML(v) {
    return String(v ?? '').replace(/[&<>"']/g, c => ({
      '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;'
    }[c]));
  }

  function createEngine(options) {
    const scene = options.scene;
    const canvas = options.canvas;
    const labelsEl = options.labels;
    if (!scene || !canvas || !labelsEl) return null;

    const ctx = canvas.getContext('2d');
    let W = 800, H = 520;
    let zoom = 1, angle = 0, camElevation = DEFAULT_ELEVATION, viewMode = '3d';
    let scale = 30, cx = 400, cy = 260, sinA = 0, cosA = 1, sinE = 0, cosE = 1;
    let currentTheme = 'wood';
    let tableModels = [];
    let fixtureModels = [];
    let selectedCode = '';
    let editSelected = null;
    let editing = false;

    const rgbCache = {};
    const GPU_COLORS = new Map();
    let meshCapture = null, lowGeometry = false, cachedWorld = null, cachedLowWorld = null;
    let faces = [], gpu = null, wheelMoving = false, staticDirty = true, dynamicKey = '';

    function themeColors() {
      return THEME_PALETTE[currentTheme] || THEME_PALETTE.wood;
    }

    function shade(color, factor) {
      if (!rgbCache[color]) {
        const v = color.replace('#', '');
        rgbCache[color] = [
          parseInt(v.slice(0, 2), 16),
          parseInt(v.slice(2, 4), 16),
          parseInt(v.slice(4, 6), 16)
        ];
      }
      return 'rgb(' + rgbCache[color].map(v => Math.min(255, Math.max(0, Math.round(v * factor)))).join(',') + ')';
    }

    function colorRGBA(color) {
      if (GPU_COLORS.has(color)) return GPU_COLORS.get(color);
      let c;
      if (color.startsWith('#')) {
        const hex = color.slice(1);
        c = [
          parseInt(hex.slice(0, 2), 16) / 255,
          parseInt(hex.slice(2, 4), 16) / 255,
          parseInt(hex.slice(4, 6), 16) / 255,
          hex.length === 8 ? parseInt(hex.slice(6, 8), 16) / 255 : 1
        ];
      } else {
        const nums = color.match(/[\d.]+/g).map(Number);
        c = [nums[0] / 255, nums[1] / 255, nums[2] / 255, nums.length > 3 ? nums[3] : 1];
      }
      GPU_COLORS.set(color, c);
      return c;
    }

    function camera() {
      sinA = Math.sin(angle);
      cosA = Math.cos(angle);
      sinE = Math.sin(camElevation);
      cosE = Math.cos(camElevation);
      const projectedWidth = 2 * (FLOOR_X * Math.abs(cosA) + FLOOR_Z * Math.abs(sinA)) + 0.65;
      const projectedHeight = 2 * (FLOOR_X * Math.abs(sinA) + FLOOR_Z * Math.abs(cosA)) * sinE + 2.2 * cosE + 0.65;
      scale = Math.min((W - 18) / projectedWidth, (H - 24) / projectedHeight) * zoom;
      cx = W * 0.5;
      cy = H * 0.51 + scale * 0.12;
    }

    function project(p) {
      const [x, y, z] = p;
      const u = x * cosA - z * sinA;
      const depth = x * sinA + z * cosA;
      return {
        x: cx + u * scale,
        y: cy + (depth * sinE - y * cosE) * scale,
        d: depth * cosE + y * sinE
      };
    }

    function unprojectGround(screenX, screenY) {
      const safeSinE = Math.max(0.18, sinE);
      const u = (screenX - cx) / Math.max(1, scale);
      const depth = (screenY - cy) / (Math.max(1, scale) * safeSinE);
      return {
        x: u * cosA + depth * sinA,
        z: -u * sinA + depth * cosA
      };
    }

    function polygon(points, fill, stroke, width = 0.7) {
      ctx.beginPath();
      points.forEach((p, i) => (i ? ctx.lineTo(p.x, p.y) : ctx.moveTo(p.x, p.y)));
      ctx.closePath();
      if (fill) { ctx.fillStyle = fill; ctx.fill(); }
      if (stroke) { ctx.strokeStyle = stroke; ctx.lineWidth = width; ctx.stroke(); }
    }

    function face(verts, color, edge) {
      if (meshCapture) { meshCapture.push({ verts, color, edge }); return; }
      const pts = verts.map(project);
      faces.push({ pts, color, edge, depth: pts.reduce((a, b) => a + b.d, 0) / pts.length });
    }

    function worldPoint(x, y, z, ox, oz, a) {
      return [ox + x * Math.cos(a) - z * Math.sin(a), y, oz + x * Math.sin(a) + z * Math.cos(a)];
    }

    function box(x, y, z, w, h, d, color, rot = 0, edge = null) {
      const p = [
        [-w / 2, 0, -d / 2], [w / 2, 0, -d / 2], [w / 2, 0, d / 2], [-w / 2, 0, d / 2],
        [-w / 2, h, -d / 2], [w / 2, h, -d / 2], [w / 2, h, d / 2], [-w / 2, h, d / 2]
      ].map(v => worldPoint(v[0], y + v[1], v[2], x, z, rot));
      face([p[0], p[1], p[5], p[4]], shade(color, 0.77), edge);
      face([p[1], p[2], p[6], p[5]], shade(color, 0.88), edge);
      face([p[2], p[3], p[7], p[6]], shade(color, 0.72), edge);
      face([p[3], p[0], p[4], p[7]], shade(color, 0.95), edge);
      face([p[4], p[5], p[6], p[7]], shade(color, 1.08), edge);
    }

    function cylinder(x, y, z, r, h, color, n = 18, rTop = r) {
      if (lowGeometry) n = Math.min(n, 8);
      const bot = [], top = [];
      for (let i = 0; i < n; i++) {
        const a = (TAU * i) / n;
        bot.push([x + Math.cos(a) * r, y, z + Math.sin(a) * r]);
        top.push([x + Math.cos(a) * rTop, y + h, z + Math.sin(a) * rTop]);
      }
      for (let i = 0; i < n; i++) {
        const j = (i + 1) % n;
        const light = 0.77 + 0.19 * (0.5 + 0.5 * Math.cos((TAU * (i + 0.5)) / n - 1));
        face([bot[i], bot[j], top[j], top[i]], shade(color, light));
      }
      face(top, shade(color, 1.08));
    }

    function chair(x, z, rot, upholstery) {
      const p = (dx, dz) => [x + dx * Math.cos(rot) - dz * Math.sin(rot), z + dx * Math.sin(rot) + dz * Math.cos(rot)];
      if (lowGeometry) {
        box(x, 0.05, z, 0.36, 0.45, 0.36, '#756655', rot);
        box(x, 0.50, z, 0.62, 0.14, 0.62, upholstery, rot);
        const back = p(0, -0.27);
        box(back[0], 0.58, back[1], 0.66, 0.47, 0.13, upholstery, rot);
        return;
      }
      for (const dx of [-0.22, 0.22]) {
        for (const dz of [-0.22, 0.22]) {
          const a = p(dx, dz);
          box(a[0], 0.05, a[1], 0.062, 0.49, 0.062, '#695849', rot);
        }
      }
      box(x, 0.50, z, 0.63, 0.14, 0.63, upholstery, rot);
      const back = p(0, -0.27);
      box(back[0], 0.58, back[1], 0.67, 0.48, 0.13, upholstery, rot);
      const a = p(-0.28, -0.05), b = p(0.28, -0.05);
      box(a[0], 0.65, a[1], 0.07, 0.10, 0.46, '#8f8270', rot);
      box(b[0], 0.65, b[1], 0.07, 0.10, 0.46, '#8f8270', rot);
    }

    function placeSetting(x, z, az) {
      cylinder(x, 1.31, z, 0.16, 0.026, '#f2f2e5', 11);
      cylinder(x, 1.336, z, 0.115, 0.012, '#dedfd4', 11);
      const gx = x + Math.cos(az) * 0.19, gz = z + Math.sin(az) * 0.19;
      cylinder(gx, 1.31, gz, 0.05, 0.12, '#d1e2dc', 9, 0.06);
    }

    function centerpiece(x, z) {
      cylinder(x, 1.31, z, 0.095, 0.17, '#b2a285', 10, 0.072);
      cylinder(x, 1.48, z, 0.024, 0.14, '#55724a', 7);
      for (let k = 0; k < 3; k++) {
        const a = (k * TAU) / 3;
        box(x + Math.cos(a) * 0.08, 1.52, z + Math.sin(a) * 0.08, 0.11, 0.042, 0.12, '#718c58', a);
      }
    }

    function furniture(t) {
      const pal = themeColors();
      const x = t.wx, z = t.wz;
      const shape = t.shape || 'square';
      const rot = t.rot === 90 ? Math.PI / 2 : 0;
      const chairsCount = t.chairs != null
        ? clamp(Math.floor(Number(t.chairs)), 0, 8)
        : clamp(Number(t.seats) || 4, 0, 8);
      const isRound = shape === 'round';
      const isWide = shape === 'wide';
      const topColor = isRound ? pal.tableRound : pal.tableRect;
      const chairColor = isRound ? pal.chairRound : pal.chairRect;

      const local = (lx, lz) => [
        x + lx * Math.cos(rot) - lz * Math.sin(rot),
        z + lx * Math.sin(rot) + lz * Math.cos(rot)
      ];

      if (isRound) {
        if (lowGeometry) {
          box(x, 0.06, z, 0.34, 1.10, 0.34, '#756655');
          cylinder(x, 1.16, z, 0.94, 0.14, topColor, 12);
        } else {
          cylinder(x, 0.07, z, 0.38, 0.10, '#685d4e', 16);
          cylinder(x, 0.17, z, 0.10, 1.00, '#756655', 12);
          cylinder(x, 1.16, z, 0.94, 0.14, topColor, 26);
        }
        const nChairs = Math.min(chairsCount, 6);
        for (let i = 0; i < nChairs; i++) {
          const a = rot + (i * TAU) / nChairs;
          const cxPos = x + Math.cos(a) * 1.15;
          const czPos = z + Math.sin(a) * 1.15;
          chair(cxPos, czPos, Math.atan2(x - cxPos, z - czPos) + Math.PI, chairColor);
          if (!lowGeometry && t.occupied) {
            placeSetting(x + Math.cos(a) * 0.56, z + Math.sin(a) * 0.56, a + Math.PI / 2);
          }
        }
        if (!lowGeometry) centerpiece(x, z);
        return;
      }

      const w = isWide ? 2.65 : 1.88;
      const d = isWide ? 1.34 : 1.26;
      if (lowGeometry) {
        box(x, 0.06, z, 0.38, 1.10, 0.38, '#725c44', rot);
        box(x, 1.16, z, w, 0.14, d, topColor, rot);
      } else {
        const lxOff = w * 0.37, lzOff = d * 0.35;
        for (const dx of [-lxOff, lxOff]) {
          for (const dz of [-lzOff, lzOff]) {
            const leg = local(dx, dz);
            box(leg[0], 0.07, leg[1], 0.075, 1.12, 0.075, '#725c44', rot);
          }
        }
        box(x, 1.16, z, w, 0.14, d, topColor, rot);
      }

      if (isWide) {
        const slots = chairsCount >= 7
          ? [
              [-0.82, -1.08, 0, -0.82, -0.42], [0, -1.08, 0, 0, -0.42], [0.82, -1.08, 0, 0.82, -0.42],
              [-0.82, 1.08, Math.PI, -0.82, 0.42], [0, 1.08, Math.PI, 0, 0.42], [0.82, 1.08, Math.PI, 0.82, 0.42],
              [-w / 2 - 0.36, 0, Math.PI / 2, -0.95, 0], [w / 2 + 0.36, 0, -Math.PI / 2, 0.95, 0]
            ]
          : [
              [-0.58, -1.08, 0, -0.58, -0.42], [0.58, 1.08, Math.PI, 0.58, 0.42],
              [0.58, -1.08, 0, 0.58, -0.42], [-0.58, 1.08, Math.PI, -0.58, 0.42],
              [-w / 2 - 0.36, 0, Math.PI / 2, -0.95, 0], [w / 2 + 0.36, 0, -Math.PI / 2, 0.95, 0]
            ];
        for (let i = 0; i < Math.min(chairsCount, slots.length); i++) {
          const [cxOff, czOff, cRot, pxOff, pzOff] = slots[i];
          const cp = local(cxOff, czOff);
          chair(cp[0], cp[1], rot + cRot, chairColor);
          if (!lowGeometry && t.occupied) {
            const ps = local(pxOff, pzOff);
            placeSetting(ps[0], ps[1], rot + cRot);
          }
        }
        if (!lowGeometry) {
          const c1 = local(-0.55, 0), c2 = local(0.55, 0);
          centerpiece(c1[0], c1[1]);
          centerpiece(c2[0], c2[1]);
        }
      } else {
        const slots = chairsCount > 4
          ? [
              [-0.45, -1.12, 0, -0.45, -0.42], [0.45, -1.12, 0, 0.45, -0.42],
              [-0.45, 1.12, Math.PI, -0.45, 0.42], [0.45, 1.12, Math.PI, 0.45, 0.42],
              [-1.18, 0, Math.PI / 2, -0.60, 0], [1.18, 0, -Math.PI / 2, 0.60, 0]
            ]
          : [
              [-1.18, 0, Math.PI / 2, -0.60, 0], [1.18, 0, -Math.PI / 2, 0.60, 0],
              [0, -1.12, 0, 0, -0.42], [0, 1.12, Math.PI, 0, 0.42]
            ];
        for (let i = 0; i < Math.min(chairsCount, slots.length); i++) {
          const [cxOff, czOff, cRot, pxOff, pzOff] = slots[i];
          const cp = local(cxOff, czOff);
          chair(cp[0], cp[1], rot + cRot, chairColor);
          if (!lowGeometry && t.occupied) {
            const ps = local(pxOff, pzOff);
            placeSetting(ps[0], ps[1], rot + cRot);
          }
        }
        if (!lowGeometry) centerpiece(x, z);
      }
    }

    function plant(x, z, size = 1) {
      cylinder(x, 0.03, z, 0.34 * size, 0.64 * size, '#9d9d86', 14, 0.27 * size);
      cylinder(x, 0.67 * size, z, 0.275 * size, 0.025, '#665845', 14);
      cylinder(x, 0.67 * size, z, 0.043 * size, 0.95 * size, '#786645', 8);
      for (let i = 0; i < (lowGeometry ? 4 : 9); i++) {
        const a = i * 2.399, b = 0.22 + 0.05 * (i % 3), h = (0.8 + i * 0.065) * size;
        const inner = [x + 0.025 * Math.cos(a), h, z + 0.025 * Math.sin(a)];
        const end = [x + 0.53 * size * Math.cos(a), h + 0.16 * size, z + 0.53 * size * Math.sin(a)];
        const mid = [x + 0.29 * size * Math.cos(a), h + 0.19 * size, z + 0.29 * size * Math.sin(a)];
        const p1 = [mid[0] + Math.sin(a) * b * size, mid[1] - 0.02, mid[2] - Math.cos(a) * b * size];
        const p2 = [mid[0] - Math.sin(a) * b * size, mid[1] - 0.025, mid[2] + Math.cos(a) * b * size];
        face([inner, p1, end, mid], '#567a45');
        face([inner, mid, end, p2], '#77945b');
      }
    }

    function barCounter3D(x, z, rot = 0) {
      const pal = themeColors();
      box(x, 0.02, z, 4.8, 1.02, 0.84, pal.barBody, rot);
      box(x, 1.04, z, 5.04, 0.14, 1.0, pal.barTop, rot);
      for (let sx = -2.1; sx <= 2.1; sx += lowGeometry ? 0.95 : 0.28) {
        const sp = worldPoint(sx, 0.15, 0.43, x, z, rot);
        box(sp[0], 0.15, sp[2], 0.07, 0.84, 0.05, pal.barSlat, rot);
      }
      for (let cxOff = -1.4; cxOff <= 1.5; cxOff += lowGeometry ? 1.4 : 0.72) {
        const cp = worldPoint(cxOff, 0, -0.02, x, z, rot);
        cylinder(cp[0], 1.18, cp[2], 0.09, 0.26, '#615d4b', 10);
        cylinder(cp[0], 1.44, cp[2], 0.11, 0.04, '#ded0b4', 10);
      }
    }

    function cashierDesk3D(x, z, rot = 0) {
      const pal = themeColors();
      box(x, 0.02, z, 1.85, 1.0, 0.82, pal.barBody, rot);
      box(x, 1.02, z, 1.98, 0.12, 0.94, pal.barTop, rot);
      const pos = worldPoint(0, 0, -0.05, x, z, rot);
      box(pos[0], 1.14, pos[2], 0.46, 0.34, 0.12, '#1e293b', rot);
    }

    function windowFrame3D(x, z, rot = 0) {
      box(x, 0.18, z, 2.8, 1.15, 0.12, '#93c5fd', rot);
      box(x, 0.12, z, 2.92, 0.08, 0.18, '#e2e8f0', rot);
      box(x, 1.33, z, 2.92, 0.08, 0.18, '#e2e8f0', rot);
    }

    function entranceMat3D(x, z, rot = 0) {
      box(x, 0.015, z, 2.4, 0.04, 0.95, '#6b5344', rot);
    }

    function architecture() {
      const pal = themeColors();
      // Perimeter architectural walls & wood slats (from LSP Kit v0.4)
      box(0, 0.03, -6.52, 18.35, 0.36, 0.20, pal.wallLow);
      box(-9.10, 0.03, 0, 0.20, 0.34, 13.1, pal.wallSide);
      box(9.10, 0.03, 0, 0.20, 0.34, 13.1, pal.wallSide);
      box(-5.6, 0.03, -6.45, 6.3, 1.35, 0.26, pal.wallBack);
      box(5.6, 0.03, -6.45, 6.2, 1.35, 0.26, pal.wallBack);
      for (let x = -8.4; x < -2.6; x += lowGeometry ? 1.0 : 0.34) box(x, 0.13, -6.27, 0.055, 1.18, 0.055, pal.slat);
      for (let x = 2.6; x < 8.5; x += lowGeometry ? 1.0 : 0.34) box(x, 0.13, -6.27, 0.055, 1.18, 0.055, pal.slat);

      // Front architectural planters / dividers
      box(-5.62, 0.03, 6.53, 6.94, 0.47, 0.17, pal.divider);
      box(5.62, 0.03, 6.53, 6.94, 0.47, 0.17, pal.divider);
      box(-5.62, 0.50, 6.53, 6.94, 0.075, 0.23, pal.dividerCap);
      box(5.62, 0.50, 6.53, 6.94, 0.075, 0.23, pal.dividerCap);
      plant(-8.35, -5.75, 0.76);
      plant(8.35, -5.75, 0.76);
      plant(-8.35, 5.75, 0.68);
      plant(8.35, 5.75, 0.68);

      // Custom fixtures from user's editable layout
      let hasBar = false;
      fixtureModels.forEach(fx => {
        const rot = fx.rot === 90 ? Math.PI / 2 : 0;
        if (fx.type === 'bar') { hasBar = true; barCounter3D(fx.wx, fx.wz, rot); }
        else if (fx.type === 'plant') plant(fx.wx, fx.wz, 0.72);
        else if (fx.type === 'cashier') cashierDesk3D(fx.wx, fx.wz, rot);
        else if (fx.type === 'window') windowFrame3D(fx.wx, fx.wz, rot);
        else if (fx.type === 'entrance') entranceMat3D(fx.wx, fx.wz, rot);
      });
      if (!hasBar && !fixtureModels.length) {
        barCounter3D(0, -5.65, 0);
      }
    }

    function worldMesh(low = false) {
      if (low && cachedLowWorld) return cachedLowWorld;
      if (!low && cachedWorld) return cachedWorld;
      meshCapture = [];
      lowGeometry = low;
      architecture();
      tableModels.forEach(furniture);
      const result = meshCapture;
      meshCapture = null;
      lowGeometry = false;
      if (low) cachedLowWorld = result;
      else cachedWorld = result;
      return result;
    }

    function groundRect2D(x, z, w, d, color, y = 0) {
      polygon([
        project([x - w / 2, y, z - d / 2]),
        project([x + w / 2, y, z - d / 2]),
        project([x + w / 2, y, z + d / 2]),
        project([x - w / 2, y, z + d / 2])
      ], color);
    }

    function groundEllipse2D(x, z, rx, rz, color) {
      const pts = [];
      for (let i = 0; i < 36; i++) {
        const a = (i / 36) * TAU;
        pts.push(project([x + Math.cos(a) * rx, 0.014, z + Math.sin(a) * rz]));
      }
      polygon(pts, color);
    }

    function drawFloorCanvas2D(fast = false) {
      const pal = themeColors();
      const base = [[-FLOOR_X, -0.23, -FLOOR_Z], [FLOOR_X, -0.23, -FLOOR_Z], [FLOOR_X, -0.23, FLOOR_Z], [-FLOOR_X, -0.23, FLOOR_Z]].map(project);
      const top = [[-FLOOR_X, 0, -FLOOR_Z], [FLOOR_X, 0, -FLOOR_Z], [FLOOR_X, 0, FLOOR_Z], [-FLOOR_X, 0, FLOOR_Z]].map(project);
      ctx.save();
      ctx.shadowColor = '#0f172a33';
      ctx.shadowBlur = 18;
      ctx.shadowOffsetY = 12;
      polygon(base, pal.slab[2]);
      ctx.restore();
      polygon([base[0], base[1], top[1], top[0]], pal.slab[0]);
      polygon([base[1], base[2], top[2], top[1]], pal.slab[1]);
      polygon([base[2], base[3], top[3], top[2]], pal.slab[2]);
      polygon([base[3], base[0], top[0], top[3]], pal.slab[3]);
      polygon(top, pal.top, pal.edge, 1);

      const cols = 18, rows = 13;
      if (!fast) {
        const [tr, tg, tb] = pal.tileBase;
        for (let i = 0; i < cols; i++) {
          for (let j = 0; j < rows; j++) {
            const w = (2 * FLOOR_X) / cols, d = (2 * FLOOR_Z) / rows;
            const x = -FLOOR_X + w * (i + 0.5), z = -FLOOR_Z + d * (j + 0.5);
            const tone = (((i * 13 + j * 7) % 7) - 3) * 1.8;
            const c = `rgb(${clamp(Math.round(tr + tone), 0, 255)},${clamp(Math.round(tg + tone), 0, 255)},${clamp(Math.round(tb + tone), 0, 255)})`;
            groundRect2D(x, z, w - 0.025, d - 0.025, c, 0.004);
          }
        }
      }
      groundRect2D(0, -5.90, 17.8, 1.15, pal.runner, 0.009);

      for (const t of tableModels) {
        const st = STATUS_PALETTE[t.status] || STATUS_PALETTE.free;
        const isSel = t.code === selectedCode || (editing && editSelected?.kind === 'table' && editSelected.id === t.code);
        const wideRot = t.shape === 'wide' && t.rot === 90;
        const rx = t.shape === 'wide' ? (wideRot ? 1.65 : 2.15) : 1.72;
        const rz = t.shape === 'wide' ? (wideRot ? 2.15 : 1.65) : 1.56;
        if (isSel || t.status !== 'free') {
          groundEllipse2D(t.wx, t.wz, rx, rz, st.color + (isSel ? '3A' : '1E'));
          const pts = [];
          for (let k = 0; k < 44; k++) {
            const a = (k / 44) * TAU;
            pts.push(project([t.wx + Math.cos(a) * (rx - 0.05), 0.017, t.wz + Math.sin(a) * (rz - 0.05)]));
          }
          polygon(pts, null, st.color, isSel ? 2.4 : 1.25);
        }
        groundEllipse2D(t.wx + 0.12, t.wz + 0.16, 1.35, 1.14, '#0f172a16');
      }
    }

    function meshPolygon(out, verts, color) {
      const c = colorRGBA(color);
      for (let i = 1; i < verts.length - 1; i++) {
        for (const p of [verts[0], verts[i], verts[i + 1]]) {
          out.push(p[0], p[1], p[2], c[0], c[1], c[2], c[3]);
        }
      }
    }

    function meshRect(out, x, y, z, w, d, color) {
      meshPolygon(out, [
        [x - w / 2, y, z - d / 2], [x + w / 2, y, z - d / 2],
        [x + w / 2, y, z + d / 2], [x - w / 2, y, z + d / 2]
      ], color);
    }

    function meshEllipse(out, x, y, z, rx, rz, color, n = 36) {
      const pts = [];
      for (let i = 0; i < n; i++) {
        const a = (i / n) * TAU;
        pts.push([x + rx * Math.cos(a), y, z + rz * Math.sin(a)]);
      }
      meshPolygon(out, pts, color);
    }

    function meshRing(out, x, y, z, rx, rz, thickness, color, n = 44) {
      for (let i = 0; i < n; i++) {
        const a = (i / n) * TAU, b = ((i + 1) / n) * TAU;
        meshPolygon(out, [
          [x + rx * Math.cos(a), y, z + rz * Math.sin(a)],
          [x + rx * Math.cos(b), y, z + rz * Math.sin(b)],
          [x + (rx - thickness) * Math.cos(b), y, z + (rz - thickness) * Math.sin(b)],
          [x + (rx - thickness) * Math.cos(a), y, z + (rz - thickness) * Math.sin(a)]
        ], color);
      }
    }

    function buildStaticGpuData() {
      const pal = themeColors();
      const out = [], x = FLOOR_X, z = FLOOR_Z;
      const base = [[-x, -0.23, -z], [x, -0.23, -z], [x, -0.23, z], [-x, -0.23, z]];
      const top = [[-x, 0, -z], [x, 0, -z], [x, 0, z], [-x, 0, z]];
      for (let i = 0; i < 4; i++) {
        const j = (i + 1) % 4;
        meshPolygon(out, [base[i], base[j], top[j], top[i]], pal.slab[i]);
      }
      meshPolygon(out, top, pal.top);
      const [tr, tg, tb] = pal.tileBase;
      for (let i = 0; i < 18; i++) {
        for (let j = 0; j < 13; j++) {
          const w = (2 * x) / 18, d = (2 * z) / 13;
          const tone = (((i * 13 + j * 7) % 7) - 3) * 1.8;
          const c = `rgb(${clamp(Math.round(tr + tone), 0, 255)},${clamp(Math.round(tg + tone), 0, 255)},${clamp(Math.round(tb + tone), 0, 255)})`;
          meshRect(out, -x + w * (i + 0.5), 0.008, -z + d * (j + 0.5), w - 0.025, d - 0.025, c);
        }
      }
      meshRect(out, 0, 0.014, -5.90, 17.8, 1.15, pal.runner);
      for (const f of worldMesh(false)) meshPolygon(out, f.verts, f.color);
      return new Float32Array(out);
    }

    function buildDynamicGpuData() {
      const out = [];
      for (const t of tableModels) {
        const st = STATUS_PALETTE[t.status] || STATUS_PALETTE.free;
        const isSel = t.code === selectedCode || (editing && editSelected?.kind === 'table' && editSelected.id === t.code);
        const wideRot = t.shape === 'wide' && t.rot === 90;
        const rx = t.shape === 'wide' ? (wideRot ? 1.65 : 2.15) : 1.74;
        const rz = t.shape === 'wide' ? (wideRot ? 2.15 : 1.65) : 1.58;
        if (isSel || t.status !== 'free') {
          meshEllipse(out, t.wx, 0.021, t.wz, rx, rz, st.color + (isSel ? '3A' : '1E'));
          meshRing(out, t.wx, 0.026, t.wz, rx - 0.04, rz - 0.04, isSel ? 0.075 : 0.038, st.color);
        }
        meshEllipse(out, t.wx + 0.12, 0.030, t.wz + 0.16, 1.35, 1.14, '#0f172a18');
      }
      return new Float32Array(out);
    }

    function makeGpuRenderer() {
      const glCanvas = document.createElement('canvas');
      glCanvas.className = 'gpu-floor';
      glCanvas.setAttribute('aria-hidden', 'true');
      const gl = glCanvas.getContext('webgl', {
        alpha: true, antialias: true, depth: true, stencil: false,
        preserveDrawingBuffer: false, powerPreference: 'high-performance'
      });
      if (!gl) return null;

      function shader(type, source) {
        const sh = gl.createShader(type);
        gl.shaderSource(sh, source);
        gl.compileShader(sh);
        if (!gl.getShaderParameter(sh, gl.COMPILE_STATUS)) throw Error(gl.getShaderInfoLog(sh) || 'Shader error');
        return sh;
      }

      const vs = shader(gl.VERTEX_SHADER, `
        attribute vec3 a_position;
        attribute vec4 a_color;
        uniform vec4 u_basis;
        uniform vec4 u_view;
        varying vec4 v_color;
        void main(){
          float worldX = a_position.x * u_basis.y - a_position.z * u_basis.x;
          float worldZ = a_position.x * u_basis.x + a_position.z * u_basis.y;
          float screenY = worldZ * u_basis.z - a_position.y * u_basis.w;
          float depth = worldZ * u_basis.w + a_position.y * u_basis.z;
          gl_Position = vec4(worldX * u_view.x + u_view.z, -screenY * u_view.y + u_view.w, -depth / 32.0, 1.0);
          v_color = a_color;
        }`);
      const fs = shader(gl.FRAGMENT_SHADER, `precision mediump float; varying vec4 v_color; void main(){ gl_FragColor = v_color; }`);
      const program = gl.createProgram();
      gl.attachShader(program, vs);
      gl.attachShader(program, fs);
      gl.linkProgram(program);
      if (!gl.getProgramParameter(program, gl.LINK_STATUS)) throw Error(gl.getProgramInfoLog(program) || 'Program error');
      gl.deleteShader(vs);
      gl.deleteShader(fs);

      const aPos = gl.getAttribLocation(program, 'a_position');
      const aColor = gl.getAttribLocation(program, 'a_color');
      const uBasis = gl.getUniformLocation(program, 'u_basis');
      const uView = gl.getUniformLocation(program, 'u_view');
      const staticBuffer = gl.createBuffer();
      const dynamicBuffer = gl.createBuffer();
      let staticCount = 0, dynamicCount = 0;

      function bind(buffer) {
        gl.bindBuffer(gl.ARRAY_BUFFER, buffer);
        gl.enableVertexAttribArray(aPos);
        gl.enableVertexAttribArray(aColor);
        gl.vertexAttribPointer(aPos, 3, gl.FLOAT, false, 28, 0);
        gl.vertexAttribPointer(aColor, 4, gl.FLOAT, false, 28, 12);
      }

      const renderer = {
        canvas: glCanvas,
        active: true,
        uploadStatic() {
          const data = buildStaticGpuData();
          gl.bindBuffer(gl.ARRAY_BUFFER, staticBuffer);
          gl.bufferData(gl.ARRAY_BUFFER, data, gl.STATIC_DRAW);
          staticCount = data.length / 7;
          staticDirty = false;
        },
        resize() {
          const pixelRatio = Math.min(window.devicePixelRatio || 1, 1.7, Math.sqrt(1800000 / Math.max(1, W * H)));
          const w = Math.max(1, Math.round(W * pixelRatio));
          const h = Math.max(1, Math.round(H * pixelRatio));
          if (glCanvas.width !== w || glCanvas.height !== h) {
            glCanvas.width = w;
            glCanvas.height = h;
          }
          gl.viewport(0, 0, w, h);
        },
        draw() {
          if (staticDirty) renderer.uploadStatic();
          const nextKey = [
            selectedCode,
            editing ? (editSelected?.kind + ':' + editSelected?.id) : '',
            tableModels.map(t => `${t.code}:${t.status}:${t.wx.toFixed(2)}:${t.wz.toFixed(2)}:${t.shape}`).join('|')
          ].join('~');
          if (nextKey !== dynamicKey) {
            const data = buildDynamicGpuData();
            gl.bindBuffer(gl.ARRAY_BUFFER, dynamicBuffer);
            gl.bufferData(gl.ARRAY_BUFFER, data, gl.DYNAMIC_DRAW);
            dynamicCount = data.length / 7;
            dynamicKey = nextKey;
          }
          gl.viewport(0, 0, glCanvas.width, glCanvas.height);
          gl.clearColor(0, 0, 0, 0);
          gl.clearDepth(1);
          gl.depthMask(true);
          gl.clear(gl.COLOR_BUFFER_BIT | gl.DEPTH_BUFFER_BIT);
          gl.enable(gl.DEPTH_TEST);
          gl.depthFunc(gl.LEQUAL);
          gl.disable(gl.CULL_FACE);
          gl.disable(gl.BLEND);
          gl.useProgram(program);
          gl.uniform4f(uBasis, sinA, cosA, sinE, cosE);
          gl.uniform4f(uView, (2 * scale) / W, (2 * scale) / H, (2 * cx) / W - 1, 1 - (2 * cy) / H);
          if (staticCount > 0) {
            bind(staticBuffer);
            gl.drawArrays(gl.TRIANGLES, 0, staticCount);
          }
          if (dynamicCount > 0) {
            gl.enable(gl.BLEND);
            gl.blendFuncSeparate(gl.SRC_ALPHA, gl.ONE_MINUS_SRC_ALPHA, gl.ONE, gl.ONE_MINUS_SRC_ALPHA);
            gl.depthMask(false);
            bind(dynamicBuffer);
            gl.drawArrays(gl.TRIANGLES, 0, dynamicCount);
            gl.depthMask(true);
            gl.disable(gl.BLEND);
          }
        }
      };

      scene.insertBefore(glCanvas, canvas);
      canvas.style.opacity = '0';
      scene.dataset.renderer = 'webgl';
      glCanvas.addEventListener('webglcontextlost', e => {
        e.preventDefault();
        renderer.active = false;
        glCanvas.hidden = true;
        canvas.style.opacity = '1';
        scene.dataset.renderer = 'canvas';
        resize();
      });
      return renderer;
    }

    function invalidateMesh() {
      cachedWorld = null;
      cachedLowWorld = null;
      staticDirty = true;
      dynamicKey = '';
    }

    function positionLabels() {
      const nodes = Array.from(labelsEl.querySelectorAll('[data-wpos]'));
      const projected = nodes.map(node => {
        const wx = Number(node.dataset.wx) || 0;
        const wz = Number(node.dataset.wz) || 0;
        const wy = Number(node.dataset.wy) || (viewMode === '2d' ? 1.35 : 2.35);
        return { node, q: project([wx, wy, wz]) };
      });
      const tableNodes = projected.filter(p => p.node.classList.contains('lsp-table-label'));
      const colW = W < 420 ? 56 : W < 680 ? 76 : 92;
      const colH = W < 420 ? 32 : 40;
      const collision = !editing && tableNodes.some((a, i) =>
        tableNodes.slice(i + 1).some(b => Math.abs(a.q.x - b.q.x) < colW && Math.abs(a.q.y - b.q.y) < colH)
      );
      scene.classList.toggle('orbit-compact', collision);
      projected.forEach(({ node, q }) => {
        node.style.transform = `translate3d(${q.x.toFixed(2)}px,${q.y.toFixed(2)}px,0) translate(-50%,-50%)`;
        const isSel = node.classList.contains('selected') || node.classList.contains('is-edit-selected');
        node.style.zIndex = isSel ? '100' : String(Math.max(2, 2 + Math.round(q.d + 25)));
      });
    }

    function draw() {
      if (W < 2 || H < 2) return;
      camera();
      if (gpu?.active) {
        gpu.draw();
      } else {
        const fast = scene.classList.contains('orbiting') || wheelMoving;
        ctx.clearRect(0, 0, W, H);
        drawFloorCanvas2D(fast);
        faces = [];
        const source = worldMesh(fast);
        for (const f of source) face(f.verts, f.color, f.edge);
        faces.sort((a, b) => a.depth - b.depth).forEach(f => polygon(f.pts, f.color, f.edge));
      }
      positionLabels();
    }

    let frameRequested = false;
    function scheduleDraw() {
      if (frameRequested) return;
      frameRequested = true;
      requestAnimationFrame(() => {
        frameRequested = false;
        draw();
      });
    }

    // Smooth 60fps camera glide animation (cubic ease-out, shortest-arc yaw)
    let camAnimId = 0;
    let camTarget = { angle, elevation: camElevation, zoom };
    function cancelCameraAnim() {
      if (camAnimId) { cancelAnimationFrame(camAnimId); camAnimId = 0; }
      camTarget = { angle, elevation: camElevation, zoom };
    }
    function animateCameraTo(nextAngle, nextElevation, nextZoom, duration = 280) {
      const reduced = window.matchMedia?.('(prefers-reduced-motion: reduce)').matches;
      const targetA = wrapAngle(nextAngle);
      const targetE = clamp(nextElevation, MIN_ELEVATION, MAX_ELEVATION);
      const targetZ = clamp(nextZoom, 0.68, 1.95);
      camTarget = { angle: targetA, elevation: targetE, zoom: targetZ };
      if (reduced || duration <= 0) {
        cancelCameraAnim();
        angle = targetA; camElevation = targetE; zoom = targetZ;
        scheduleDraw();
        return;
      }
      if (camAnimId) cancelAnimationFrame(camAnimId);
      const startA = angle, startE = camElevation, startZ = zoom;
      let diffA = targetA - startA;
      if (diffA > Math.PI) diffA -= TAU;
      if (diffA < -Math.PI) diffA += TAU;
      const startTime = performance.now();
      const tick = now => {
        const t = Math.min(1, (now - startTime) / duration);
        const ease = 1 - Math.pow(1 - t, 3);
        angle = wrapAngle(startA + diffA * ease);
        camElevation = startE + (targetE - startE) * ease;
        zoom = startZ + (targetZ - startZ) * ease;
        draw();
        if (t < 1) camAnimId = requestAnimationFrame(tick);
        else { camAnimId = 0; angle = targetA; camElevation = targetE; zoom = targetZ; draw(); }
      };
      camAnimId = requestAnimationFrame(tick);
    }

    function applyEditDragMove(kind, id, rawRef, nodeEl, clientX, clientY, shiftKey, rect) {
      camera();
      const pt = unprojectGround(clientX - rect.left, clientY - rect.top);
      const step = shiftKey ? 1 : 2;
      const nextPctX = clamp(Math.round(worldToPctX(pt.x) / step) * step, 6, 94);
      const nextPctY = clamp(Math.round(worldToPctZ(pt.z) / step) * step, 6, 94);
      if (rawRef.x !== nextPctX || rawRef.y !== nextPctY) {
        rawRef.x = nextPctX;
        rawRef.y = nextPctY;
        const nwX = pctToWorldX(nextPctX);
        const nwZ = pctToWorldZ(nextPctY);
        if (nodeEl) { nodeEl.dataset.wx = String(nwX); nodeEl.dataset.wz = String(nwZ); }
        if (kind === 'table') {
          const tm = tableModels.find(m => m.code === id);
          if (tm) { tm.wx = nwX; tm.wz = nwZ; }
        } else {
          const fm = fixtureModels.find(m => m.id === id);
          if (fm) { fm.wx = nwX; fm.wz = nwZ; }
        }
        invalidateMesh();
        scheduleDraw();
      }
    }

    function attachEditDrag(btn, kind, id, rawRef) {
      btn.addEventListener('pointerdown', e => {
        if (!editing || (e.pointerType === 'mouse' && e.button !== 0)) return;
        e.preventDefault();
        e.stopPropagation();
        cancelCameraAnim();
        const rect = scene.getBoundingClientRect();
        if (!rect.width || !rect.height) return;
        try { btn.setPointerCapture(e.pointerId); } catch {}
        btn.classList.add('is-dragging');
        let moved = false, snapshotTaken = false;
        const startX = e.clientX, startY = e.clientY;

        const onMove = ev => {
          if (!moved && Math.hypot(ev.clientX - startX, ev.clientY - startY) > 4) moved = true;
          if (!moved) return;
          if (!snapshotTaken) { snapshotTaken = true; options.onEditBeforeChange?.(); }
          applyEditDragMove(kind, id, rawRef, btn, ev.clientX, ev.clientY, ev.shiftKey, rect);
        };

        const onUp = () => {
          btn.classList.remove('is-dragging');
          btn.removeEventListener('pointermove', onMove);
          btn.removeEventListener('pointerup', onUp);
          btn.removeEventListener('pointercancel', onUp);
          options.onEditSelect?.(kind, id);
        };

        btn.addEventListener('pointermove', onMove);
        btn.addEventListener('pointerup', onUp);
        btn.addEventListener('pointercancel', onUp);
      });
    }

    function renderLabels() {
      labelsEl.replaceChildren();

      fixtureModels.forEach(fx => {
        const showInLive = fx.type === 'zone' || fx.type === 'bar' || fx.type === 'entrance' || fx.type === 'cashier';
        if (!editing && !showInLive) return;
        const tag = document.createElement('button');
        tag.type = 'button';
        const isEditSel = editing && editSelected?.kind === 'fixture' && editSelected.id === fx.id;
        tag.className = `lsp-fixture-tag fx-${fx.type}` + (isEditSel ? ' is-edit-selected' : '') + (editing ? ' is-editable' : '');
        tag.dataset.fxId = fx.id;
        tag.dataset.wpos = '1';
        tag.dataset.wx = String(fx.wx);
        tag.dataset.wz = String(fx.wz);
        tag.dataset.wy = fx.type === 'entrance' ? '0.35' : '1.75';
        const iconMap = { bar: '☕ ', cashier: '💳 ', entrance: '🚪 ', plant: '🪴 ', window: '🪟 ', zone: '' };
        tag.textContent = (iconMap[fx.type] || '') + (fx.label || fx.type.toUpperCase());
        if (editing && fx.raw) {
          attachEditDrag(tag, 'fixture', fx.id, fx.raw);
        } else {
          tag.disabled = true;
        }
        labelsEl.append(tag);
      });

      tableModels.forEach(t => {
        const pal = STATUS_PALETTE[t.status] || STATUS_PALETTE.free;
        const isSel = !editing && t.code === selectedCode;
        const isEditSel = editing && editSelected?.kind === 'table' && editSelected.id === t.code;
        const isDimmed = !editing && (t.status === 'disabled' || t.dimmed);
        const btn = document.createElement('button');
        btn.type = 'button';
        btn.className = 'lsp-table-label' +
          (isSel ? ' selected' : '') +
          (isEditSel ? ' is-edit-selected' : '') +
          (!isDimmed && (t.status === 'new' || t.status === 'alert') ? ' pulse-alert' : '') +
          (isDimmed ? ' dimmed' : '');
        btn.dataset.wpos = '1';
        btn.dataset.tableCode = t.code;
        btn.dataset.wx = String(t.wx);
        btn.dataset.wz = String(t.wz);
        btn.dataset.wy = String(viewMode === '2d' ? 1.32 : 2.42);
        btn.style.setProperty('--label-color', pal.color);
        btn.style.setProperty('--label-dark', pal.dark);
        btn.style.setProperty('--label-soft', pal.soft);
        btn.setAttribute('aria-label', `${t.code} ${t.statusLabel}`);
        const totalHtml = t.totalLabel ? `<span class="lsp-total-tag">${escapeHTML(t.totalLabel)}</span>` : '';
        btn.innerHTML =
          `<b>${escapeHTML(t.code)}${t.badge ? ` <span class="lsp-badge-pill">${escapeHTML(t.badge)}</span>` : ''}</b>` +
          `<small><span class="wide-status">${escapeHTML(t.statusLabel)}</span><span class="compact-status">${escapeHTML(t.shortLabel)}</span>${totalHtml}</small>`;

        if (editing && t.raw) {
          attachEditDrag(btn, 'table', t.code, t.raw);
        } else {
          btn.addEventListener('click', () => options.onSelectTable?.(t.code));
        }
        labelsEl.append(btn);
      });

      positionLabels();
    }

    function resize() {
      const rect = scene.getBoundingClientRect();
      if (rect.width < 2 || rect.height < 2) return;
      W = rect.width;
      H = rect.height;
      if (gpu?.active) {
        canvas.width = 1;
        canvas.height = 1;
        gpu.resize();
      } else {
        const dpr = Math.min(1.5, window.devicePixelRatio || 1, Math.sqrt(1200000 / Math.max(1, W * H)));
        canvas.width = Math.round(W * dpr);
        canvas.height = Math.round(H * dpr);
        ctx.setTransform(dpr, 0, 0, dpr, 0, 0);
      }
      draw();
    }

    function hitTestTable(sx, sy) {
      let best = null, bestDist = Infinity;
      for (const t of tableModels) {
        const p = project([t.wx, 1.15, t.wz]);
        const d = Math.hypot(sx - p.x, sy - p.y);
        if (d < bestDist) { bestDist = d; best = t; }
      }
      return best && bestDist < scale * 1.65 ? best : null;
    }

    // Orbit, Pinch-Zoom & Direct-Canvas Edit Drag Pointer Handling
    let orbitGesture = null, suppressTapUntil = 0;
    const pointers = new Map();
    const point = e => ({ x: e.clientX, y: e.clientY });
    const dist = (a, b) => Math.hypot(a.x - b.x, a.y - b.y);
    function capture(id) { try { scene.setPointerCapture(id); } catch {} }

    scene.addEventListener('pointerdown', e => {
      if (e.target.closest('button')) return;
      if (e.pointerType === 'mouse' && e.button !== 0) return;
      cancelCameraAnim();
      pointers.set(e.pointerId, point(e));
      if (pointers.size === 1) {
        // In Edit Mode, allow grabbing & dragging a 3D table body directly on the canvas!
        if (editing) {
          const rect = scene.getBoundingClientRect();
          const hit = hitTestTable(e.clientX - rect.left, e.clientY - rect.top);
          if (hit && hit.raw) {
            const escCode = window.CSS && CSS.escape ? CSS.escape(hit.code) : hit.code;
            const labelNode = labelsEl.querySelector(`[data-table-code="${escCode}"]`);
            if (labelNode) labelNode.classList.add('is-dragging');
            capture(e.pointerId);
            orbitGesture = {
              type: 'edit-table', table: hit, labelNode, rect,
              x: e.clientX, y: e.clientY, moved: false, snapshotTaken: false
            };
            return;
          }
        }
        orbitGesture = { type: 'drag', x: e.clientX, y: e.clientY, angle, elevation: camElevation, moved: false };
      } else if (pointers.size === 2) {
        const [a, b] = pointers.values();
        orbitGesture = { type: 'pinch', distance: Math.max(1, dist(a, b)), zoom, moved: true };
        for (const id of pointers.keys()) capture(id);
        scene.classList.add('orbiting');
      }
    });

    scene.addEventListener('pointermove', e => {
      if (!pointers.has(e.pointerId) || !orbitGesture) return;
      pointers.set(e.pointerId, point(e));
      if (pointers.size >= 2 && orbitGesture.type === 'pinch') {
        const [a, b] = pointers.values();
        zoom = clamp((orbitGesture.zoom * dist(a, b)) / orbitGesture.distance, 0.68, 1.95);
        camTarget.zoom = zoom;
        scheduleDraw();
        return;
      }
      if (orbitGesture.type === 'edit-table') {
        const dx = e.clientX - orbitGesture.x, dy = e.clientY - orbitGesture.y;
        if (!orbitGesture.moved && Math.hypot(dx, dy) > 4) orbitGesture.moved = true;
        if (!orbitGesture.moved) return;
        if (!orbitGesture.snapshotTaken) { orbitGesture.snapshotTaken = true; options.onEditBeforeChange?.(); }
        applyEditDragMove('table', orbitGesture.table.code, orbitGesture.table.raw, orbitGesture.labelNode, e.clientX, e.clientY, e.shiftKey, orbitGesture.rect);
        return;
      }
      if (orbitGesture.type !== 'drag') return;
      const dx = e.clientX - orbitGesture.x;
      const dy = e.clientY - orbitGesture.y;
      if (!orbitGesture.moved && Math.hypot(dx, dy) > 5) {
        orbitGesture.moved = true;
        capture(e.pointerId);
        scene.classList.add('orbiting');
      }
      if (orbitGesture.moved && viewMode === '3d') {
        angle = wrapAngle(orbitGesture.angle + dx * 0.0125);
        camElevation = clamp(orbitGesture.elevation - dy * 0.005, MIN_ELEVATION, MAX_ELEVATION);
        camTarget.angle = angle;
        camTarget.elevation = camElevation;
        scheduleDraw();
      }
    });

    function endPointer(e, cancel = false) {
      if (!pointers.has(e.pointerId)) return;
      const gesture = orbitGesture;
      const wasTap = gesture?.type === 'drag' && !gesture.moved && !cancel;
      const moved = gesture?.moved;
      pointers.delete(e.pointerId);
      if (gesture?.type === 'edit-table') {
        if (gesture.labelNode) gesture.labelNode.classList.remove('is-dragging');
        orbitGesture = null;
        options.onEditSelect?.('table', gesture.table.code);
        return;
      }
      if (pointers.size === 1) {
        const p = pointers.values().next().value;
        orbitGesture = { type: 'drag', x: p.x, y: p.y, angle, elevation: camElevation, moved: true };
        return;
      }
      if (pointers.size > 1) return;
      if (wasTap && !editing) {
        const rect = scene.getBoundingClientRect();
        const hit = hitTestTable(e.clientX - rect.left, e.clientY - rect.top);
        if (hit) options.onSelectTable?.(hit.code);
      }
      if (moved) suppressTapUntil = performance.now() + 140;
      orbitGesture = null;
      scene.classList.remove('orbiting');
      if (moved) scheduleDraw();
    }

    scene.addEventListener('pointerup', e => endPointer(e));
    scene.addEventListener('pointercancel', e => endPointer(e, true));
    scene.addEventListener('lostpointercapture', e => { if (pointers.has(e.pointerId)) endPointer(e, true); });
    scene.addEventListener('click', e => {
      if (performance.now() < suppressTapUntil) {
        e.preventDefault();
        e.stopPropagation();
      }
    }, true);

    let wheelTimer;
    scene.addEventListener('wheel', e => {
      e.preventDefault();
      cancelCameraAnim();
      wheelMoving = true;
      zoom = clamp(zoom + (e.deltaY < 0 ? 0.09 : -0.09), 0.68, 1.95);
      camTarget.zoom = zoom;
      scheduleDraw();
      clearTimeout(wheelTimer);
      wheelTimer = setTimeout(() => { wheelMoving = false; scheduleDraw(); }, 140);
    }, { passive: false });

    try { gpu = makeGpuRenderer(); } catch (err) { console.warn('WebGL unavailable; falling back to Canvas 2D.', err); gpu = null; }
    if (!gpu) scene.dataset.renderer = 'canvas';
    new ResizeObserver(resize).observe(scene);

    let lastGeometrySignature = '';

    return {
      updateState(state) {
        const nextTheme = state.theme || 'wood';
        editing = Boolean(state.editing);
        selectedCode = state.selectedTable || '';
        editSelected = state.editSelected || null;

        tableModels = (state.tables || []).map(t => ({
          code: t.code,
          seats: Number(t.seats) || 4,
          chairs: t.chairs != null ? clamp(Math.floor(Number(t.chairs)), 0, 8) : null,
          shape: t.shape || 'square',
          rot: Number(t.rot) === 90 ? 90 : 0,
          wx: pctToWorldX(t.x ?? 50),
          wz: pctToWorldZ(t.y ?? 50),
          occupied: Boolean(t.occupied),
          dimmed: Boolean(t.dimmed),
          status: t.status || 'free',
          statusLabel: t.statusLabel || '',
          shortLabel: t.shortLabel || '',
          totalLabel: t.totalLabel || '',
          badge: t.badge || '',
          raw: t.raw || null
        }));

        fixtureModels = (state.fixtures || []).map(fx => ({
          id: fx.id,
          type: fx.type,
          label: fx.label || '',
          rot: Number(fx.rot) === 90 ? 90 : 0,
          wx: pctToWorldX(fx.x ?? 50),
          wz: pctToWorldZ(fx.y ?? 50),
          raw: fx.raw || null
        }));

        const geomSig = JSON.stringify([
          nextTheme,
          tableModels.map(t => [t.code, t.seats, t.chairs, t.shape, t.rot, t.wx, t.wz, t.occupied]),
          fixtureModels.map(f => [f.id, f.type, f.rot, f.wx, f.wz])
        ]);
        currentTheme = nextTheme;
        if (geomSig !== lastGeometrySignature) {
          lastGeometrySignature = geomSig;
          invalidateMesh();
        }
        scene.dataset.floorTheme = currentTheme;
        renderLabels();
        resize();
      },
      setViewMode(next) {
        viewMode = next === '2d' ? '2d' : '3d';
        const targetE = viewMode === '2d' ? MAX_ELEVATION : DEFAULT_ELEVATION;
        const targetA = viewMode === '2d' ? 0 : camTarget.angle;
        renderLabels();
        animateCameraTo(targetA, targetE, camTarget.zoom, 340);
      },
      getViewMode() { return viewMode; },
      rotateBy(delta) {
        if (viewMode === '2d') return;
        animateCameraTo(camTarget.angle + delta, camTarget.elevation, camTarget.zoom, 240);
      },
      tiltBy(delta) {
        if (viewMode === '2d') return;
        animateCameraTo(camTarget.angle, camTarget.elevation + delta, camTarget.zoom, 240);
      },
      zoomBy(delta) {
        animateCameraTo(camTarget.angle, camTarget.elevation, camTarget.zoom + delta, 200);
      },
      resetCamera() {
        animateCameraTo(0, viewMode === '2d' ? MAX_ELEVATION : DEFAULT_ELEVATION, 1, 340);
      },
      resize
    };
  }

  window.SauberFloor3D = { createEngine };
})();
