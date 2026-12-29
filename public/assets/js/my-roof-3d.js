/**
 * Solaar Hisab — Personalized "My Roof in 3D" Interactive WebGL Viewer
 *
 * Generates each roof slab, obstruction footprint, and assigned solar panel
 * from the exact millimeter-normalized coordinates computed by PHP for 2D plans.
 * Supports separate labeled previews or optional combined multi-level arrangement,
 * interactive orbit rotation, zoom, reset view, area focus, 2D/3D view switching,
 * soft shadows, and graceful fallback to 2D SVG plans when WebGL is unavailable.
 */
(function () {
  'use strict';

  const STAGE_ID = 'my-roof-3d-stage';
  const CANVAS_ID = 'my-roof-3d-canvas';
  const FALLBACK_NOTICE_ID = 'my-roof-3d-fallback';
  const LABELS_LAYER_ID = 'my-roof-3d-labels';

  const stage = document.getElementById(STAGE_ID);
  const canvas = document.getElementById(CANVAS_ID);
  if (!stage || !canvas) {
    return;
  }

  let sceneData = null;
  try {
    sceneData = JSON.parse(stage.dataset.roofScene || '{}');
  } catch (e) {
    sceneData = null;
  }
  if (!sceneData || !Array.isArray(sceneData.areas) || sceneData.areas.length === 0) {
    return;
  }

  const fallbackNotice = document.getElementById(FALLBACK_NOTICE_ID);
  const labelsLayer = document.getElementById(LABELS_LAYER_ID);
  const btnView3d = document.getElementById('btn-roof-view-3d');
  const btnView2d = document.getElementById('btn-roof-view-2d');
  const pane3d = document.getElementById('roof-3d-pane');
  const pane2d = document.getElementById('roof-2d-pane');
  const btnZoomIn = document.getElementById('btn-roof-3d-zoom-in');
  const btnZoomOut = document.getElementById('btn-roof-3d-zoom-out');
  const btnReset = document.getElementById('btn-roof-3d-reset');
  const areaFilterBtns = document.querySelectorAll('[data-roof-focus]');

  function activateFallback(reason) {
    canvas.hidden = true;
    stage.dataset.mode = 'fallback';
    if (reason) stage.dataset.fallbackReason = reason;
    if (fallbackNotice) fallbackNotice.classList.remove('d-none');
    if (pane2d) pane2d.classList.remove('d-none');
  }

  // Switch between 3D Preview and 2D Plan (accessible even before WebGL init)
  function setViewMode(mode) {
    const show3d = mode === '3d';
    if (pane3d && pane2d) {
      pane3d.classList.toggle('d-none', !show3d);
      pane2d.classList.toggle('d-none', show3d);
    }
    if (btnView3d && btnView2d) {
      btnView3d.classList.toggle('btn-sh-navy', show3d);
      btnView3d.classList.toggle('btn-outline-secondary', !show3d);
      btnView3d.setAttribute('aria-pressed', show3d ? 'true' : 'false');
      btnView2d.classList.toggle('btn-sh-navy', !show3d);
      btnView2d.classList.toggle('btn-outline-secondary', show3d);
      btnView2d.setAttribute('aria-pressed', !show3d ? 'true' : 'false');
    }
    if (show3d && window.__SOLAAR_MY_ROOF_3D__) {
      requestAnimationFrame(() => window.__SOLAAR_MY_ROOF_3D__.redraw());
    }
  }

  if (btnView3d) btnView3d.addEventListener('click', () => setViewMode('3d'));
  if (btnView2d) btnView2d.addEventListener('click', () => setViewMode('2d'));

  const gl = canvas.getContext('webgl', {
    alpha: true,
    antialias: true,
    depth: true,
    powerPreference: 'default',
  }) || canvas.getContext('experimental-webgl', {
    alpha: true,
    antialias: true,
    depth: true,
  });

  if (!gl) {
    activateFallback('webgl-unavailable');
    return;
  }

  const TWO_PI = Math.PI * 2;

  const SHADOW_VERT = `
    attribute vec3 aPos;
    uniform mat4 uLightVP;
    varying float vDepth;
    void main(void) {
      vec4 clip = uLightVP * vec4(aPos, 1.0);
      vDepth = clip.z * 0.5 + 0.5;
      gl_Position = clip;
    }
  `;

  const SHADOW_FRAG = `
    precision mediump float;
    varying float vDepth;
    void main(void) {
      float d = clamp(vDepth, 0.0, 1.0);
      vec3 enc = vec3(1.0, 255.0, 65025.0) * d;
      enc = fract(enc);
      enc -= enc.yzz * vec3(1.0 / 255.0, 1.0 / 255.0, 0.0);
      gl_FragColor = vec4(enc, 1.0);
    }
  `;

  const MAIN_VERT = `
    attribute vec3 aPos;
    attribute vec3 aNorm;
    attribute vec3 aColor;
    attribute vec2 aUv;
    attribute float aMat;

    uniform mat4 uProj;
    uniform mat4 uView;
    uniform mat4 uLightVP;

    varying vec3 vNormal;
    varying vec3 vWorldPos;
    varying vec3 vColor;
    varying vec2 vUv;
    varying float vMat;
    varying vec4 vLightSpacePos;

    void main(void) {
      vWorldPos = aPos;
      vNormal = normalize(aNorm);
      vColor = aColor;
      vUv = aUv;
      vMat = aMat;
      vLightSpacePos = uLightVP * vec4(aPos, 1.0);
      gl_Position = uProj * uView * vec4(aPos, 1.0);
    }
  `;

  // aMat: 0=solid, 1=solar cell face, 2=concrete roof deck, 3=matte plaster/ground, 4=metal frame/strut
  const MAIN_FRAG = `
    precision mediump float;

    varying vec3 vNormal;
    varying vec3 vWorldPos;
    varying vec3 vColor;
    varying vec2 vUv;
    varying float vMat;
    varying vec4 vLightSpacePos;

    uniform sampler2D uSolarTex;
    uniform sampler2D uConcreteTex;
    uniform sampler2D uShadowMap;
    uniform vec3 uCamPos;
    uniform vec3 uSunDir;
    uniform float uHasShadow;

    float unpackDepth(vec4 rgba) {
      return dot(rgba.rgb, vec3(1.0, 1.0 / 255.0, 1.0 / 65025.0));
    }

    float computeSoftShadow(vec3 N) {
      if (uHasShadow < 0.5) return 1.0;
      vec3 proj = vLightSpacePos.xyz / vLightSpacePos.w;
      vec2 uv = proj.xy * 0.5 + 0.5;
      float curDepth = proj.z * 0.5 + 0.5;
      if (uv.x < 0.01 || uv.x > 0.99 || uv.y < 0.01 || uv.y > 0.99 || curDepth > 1.0) {
        return 1.0;
      }
      float ndotl = max(dot(N, uSunDir), 0.0);
      float bias = max(0.0042 * (1.0 - ndotl), 0.0016);
      float texel = 1.0 / 1024.0;
      float vis = 0.0;
      for (int dx = -1; dx <= 1; dx++) {
        for (int dy = -1; dy <= 1; dy++) {
          vec2 sUv = uv + vec2(float(dx), float(dy)) * texel * 1.3;
          float mD = unpackDepth(texture2D(uShadowMap, sUv));
          vis += (curDepth - bias <= mD) ? 1.0 : 0.0;
        }
      }
      return vis / 9.0;
    }

    vec2 triplanar(vec3 p, vec3 n, float s) {
      vec3 an = abs(n);
      if (an.y >= an.x && an.y >= an.z) return p.xz * s;
      if (an.x >= an.z) return p.zy * s;
      return p.xy * s;
    }

    void main(void) {
      vec3 baseCol = vColor;
      float specStr = 0.05;
      float shininess = 20.0;

      if (vMat > 0.5 && vMat < 1.5) {
        baseCol = texture2D(uSolarTex, vUv).rgb;
        specStr = 0.62;
        shininess = 48.0;
      } else if (vMat >= 1.5 && vMat < 2.5) {
        vec2 cUv = fract(triplanar(vWorldPos, vNormal, 0.35));
        vec3 texC = texture2D(uConcreteTex, cUv).rgb;
        baseCol = vColor * (0.88 + 0.22 * texC);
        specStr = 0.04;
      } else if (vMat >= 3.5) {
        baseCol = vColor;
        specStr = 0.38;
        shininess = 28.0;
      }

      vec3 N = normalize(vNormal);
      vec3 L1 = normalize(uSunDir);
      vec3 L2 = normalize(vec3(-0.6, 0.45, -0.5));
      float diff1 = max(dot(N, L1), 0.0);
      float diff2 = max(dot(N, L2), 0.0);
      float hemi = 0.5 + 0.5 * N.y;

      float shadow = computeSoftShadow(N);
      float directW = mix(0.32, 1.0, shadow);

      vec3 ambient = mix(vec3(0.32, 0.36, 0.44), vec3(0.52, 0.55, 0.62), hemi);
      vec3 lit = baseCol * (ambient + diff1 * directW * vec3(0.90, 0.86, 0.78) + diff2 * vec3(0.24, 0.30, 0.39));

      if (specStr > 0.08) {
        vec3 V = normalize(uCamPos - vWorldPos);
        vec3 H = normalize(L1 + V);
        float sp = pow(max(dot(N, H), 0.0), shininess) * specStr * directW;
        lit += vec3(1.0, 0.96, 0.86) * sp;
      }

      gl_FragColor = vec4(lit, 1.0);
    }
  `;

  function compileShader(type, src) {
    const sh = gl.createShader(type);
    gl.shaderSource(sh, src);
    gl.compileShader(sh);
    if (!gl.getShaderParameter(sh, gl.COMPILE_STATUS)) {
      gl.deleteShader(sh);
      return null;
    }
    return sh;
  }

  function linkProg(vSrc, fSrc) {
    const vs = compileShader(gl.VERTEX_SHADER, vSrc);
    const fs = compileShader(gl.FRAGMENT_SHADER, fSrc);
    if (!vs || !fs) return null;
    const p = gl.createProgram();
    gl.attachShader(p, vs);
    gl.attachShader(p, fs);
    gl.linkProgram(p);
    if (!gl.getProgramParameter(p, gl.LINK_STATUS)) {
      gl.deleteProgram(p);
      return null;
    }
    return p;
  }

  const prog = linkProg(MAIN_VERT, MAIN_FRAG);
  const shadowProg = linkProg(SHADOW_VERT, SHADOW_FRAG);
  if (!prog) {
    activateFallback('shader-error');
    return;
  }

  function createSolarTex() {
    const c = document.createElement('canvas');
    c.width = 512;
    c.height = 512;
    const ctx = c.getContext('2d');
    const g = ctx.createLinearGradient(0, 0, 512, 512);
    g.addColorStop(0, '#1B5799');
    g.addColorStop(0.5, '#17467A');
    g.addColorStop(1, '#103158');
    ctx.fillStyle = g;
    ctx.fillRect(0, 0, 512, 512);

    const cols = 6, rows = 10, pad = 16;
    const cw = (512 - pad * 2) / cols, ch = (512 - pad * 2) / rows;
    ctx.strokeStyle = 'rgba(229, 238, 249, 0.88)';
    ctx.lineWidth = 2.4;
    for (let i = 1; i < cols; i++) {
      const x = pad + i * cw;
      ctx.beginPath(); ctx.moveTo(x, pad); ctx.lineTo(x, 512 - pad); ctx.stroke();
    }
    for (let r = 1; r < rows; r++) {
      const y = pad + r * ch;
      ctx.beginPath(); ctx.moveTo(pad, y); ctx.lineTo(512 - pad, y); ctx.stroke();
    }
    ctx.strokeStyle = '#DCE5F0';
    ctx.lineWidth = 14;
    ctx.strokeRect(7, 7, 498, 498);

    const tex = gl.createTexture();
    gl.bindTexture(gl.TEXTURE_2D, tex);
    gl.texImage2D(gl.TEXTURE_2D, 0, gl.RGBA, gl.RGBA, gl.UNSIGNED_BYTE, c);
    gl.texParameteri(gl.TEXTURE_2D, gl.TEXTURE_MIN_FILTER, gl.LINEAR);
    gl.texParameteri(gl.TEXTURE_2D, gl.TEXTURE_MAG_FILTER, gl.LINEAR);
    gl.texParameteri(gl.TEXTURE_2D, gl.TEXTURE_WRAP_S, gl.CLAMP_TO_EDGE);
    gl.texParameteri(gl.TEXTURE_2D, gl.TEXTURE_WRAP_T, gl.CLAMP_TO_EDGE);
    return tex;
  }

  function createConcreteTex() {
    const c = document.createElement('canvas');
    c.width = 128;
    c.height = 128;
    const ctx = c.getContext('2d');
    ctx.fillStyle = '#DEDEDE';
    ctx.fillRect(0, 0, 128, 128);
    let seed = 4321;
    function rnd() { seed = (seed * 16807) % 2147483647; return (seed - 1) / 2147483646; }
    for (let i = 0; i < 1800; i++) {
      const x = Math.floor(rnd() * 128), y = Math.floor(rnd() * 128);
      const v = Math.floor(196 + rnd() * 48);
      ctx.fillStyle = `rgb(${v},${v},${v})`;
      ctx.fillRect(x, y, 2, 1);
    }
    ctx.strokeStyle = 'rgba(130, 130, 130, 0.25)';
    ctx.lineWidth = 1;
    ctx.strokeRect(0, 0, 64, 64);
    ctx.strokeRect(64, 64, 64, 64);

    const tex = gl.createTexture();
    gl.bindTexture(gl.TEXTURE_2D, tex);
    gl.texImage2D(gl.TEXTURE_2D, 0, gl.RGBA, gl.RGBA, gl.UNSIGNED_BYTE, c);
    gl.texParameteri(gl.TEXTURE_2D, gl.TEXTURE_MIN_FILTER, gl.LINEAR);
    gl.texParameteri(gl.TEXTURE_2D, gl.TEXTURE_MAG_FILTER, gl.LINEAR);
    gl.texParameteri(gl.TEXTURE_2D, gl.TEXTURE_WRAP_S, gl.REPEAT);
    gl.texParameteri(gl.TEXTURE_2D, gl.TEXTURE_WRAP_T, gl.REPEAT);
    return tex;
  }

  const solarTex = createSolarTex();
  const concreteTex = createConcreteTex();

  const SHADOW_SIZE = 1024;
  let shadowFbo = null, shadowTex = null;
  if (shadowProg) {
    shadowTex = gl.createTexture();
    gl.bindTexture(gl.TEXTURE_2D, shadowTex);
    gl.texImage2D(gl.TEXTURE_2D, 0, gl.RGBA, SHADOW_SIZE, SHADOW_SIZE, 0, gl.RGBA, gl.UNSIGNED_BYTE, null);
    gl.texParameteri(gl.TEXTURE_2D, gl.TEXTURE_MIN_FILTER, gl.NEAREST);
    gl.texParameteri(gl.TEXTURE_2D, gl.TEXTURE_MAG_FILTER, gl.NEAREST);
    gl.texParameteri(gl.TEXTURE_2D, gl.TEXTURE_WRAP_S, gl.CLAMP_TO_EDGE);
    gl.texParameteri(gl.TEXTURE_2D, gl.TEXTURE_WRAP_T, gl.CLAMP_TO_EDGE);
    const rb = gl.createRenderbuffer();
    gl.bindRenderbuffer(gl.RENDERBUFFER, rb);
    gl.renderbufferStorage(gl.RENDERBUFFER, gl.DEPTH_COMPONENT16, SHADOW_SIZE, SHADOW_SIZE);
    shadowFbo = gl.createFramebuffer();
    gl.bindFramebuffer(gl.FRAMEBUFFER, shadowFbo);
    gl.framebufferTexture2D(gl.FRAMEBUFFER, gl.COLOR_ATTACHMENT0, gl.TEXTURE_2D, shadowTex, 0);
    gl.framebufferRenderbuffer(gl.FRAMEBUFFER, gl.DEPTH_ATTACHMENT, gl.RENDERBUFFER, rb);
    if (gl.checkFramebufferStatus(gl.FRAMEBUFFER) !== gl.FRAMEBUFFER_COMPLETE) shadowFbo = null;
    gl.bindFramebuffer(gl.FRAMEBUFFER, null);
  }

  // --- Scene Mesh Builder driven directly by PHP layout coordinates ---
  function hexRgb(hex) {
    const clean = hex.replace('#', '');
    return [
      parseInt(clean.slice(0, 2), 16) / 255,
      parseInt(clean.slice(2, 4), 16) / 255,
      parseInt(clean.slice(4, 6), 16) / 255,
    ];
  }

  function rotRectOnRoof(x, y, w, l, rw, rl, rotDeg) {
    if (rotDeg === 90) return { x: rl - (y + l), y: x, w: l, l: w };
    if (rotDeg === 180) return { x: rw - (x + w), y: rl - (y + l), w, l };
    if (rotDeg === 270) return { x: y, y: rw - (x + w), w: l, l: w };
    return { x, y, w, l };
  }

  let buffers = null;
  let sceneBounds = { center: [0, 1.5, 0], radius: 6 };
  let labelAnchors = [];
  let assignedPanelsRendered = 0;

  function buildSceneMesh(focusPriority) {
    const pos = [], nrm = [], col = [], uvs = [], mats = [], idx = [];
    labelAnchors = [];
    assignedPanelsRendered = 0;

    function addQuad(v0, v1, v2, v3, n, rgb, uvSet, matId) {
      const b = pos.length / 3;
      const vs = [v0, v1, v2, v3];
      const qUvs = uvSet || [[0, 0], [1, 0], [1, 1], [0, 1]];
      for (let i = 0; i < 4; i++) {
        pos.push(vs[i][0], vs[i][1], vs[i][2]);
        nrm.push(n[0], n[1], n[2]);
        col.push(rgb[0], rgb[1], rgb[2]);
        uvs.push(qUvs[i][0], qUvs[i][1]);
        mats.push(matId || 0);
      }
      idx.push(b, b + 1, b + 2, b, b + 2, b + 3);
    }

    function rotPointX(p, rad, pivot) {
      const py = p[1] - pivot[1], pz = p[2] - pivot[2];
      const c = Math.cos(rad), s = Math.sin(rad);
      return [p[0], pivot[1] + (py * c - pz * s), pivot[2] + (py * s + pz * c)];
    }

    function addBox(cx, cy, cz, w, h, d, hexColor, opts) {
      const o = opts || {};
      const rgb = hexRgb(hexColor);
      const hw = w / 2, hh = h / 2, hd = d / 2;
      const tiltX = o.tiltX || 0;
      const pivot = o.pivot || [cx, cy, cz];
      const mDef = o.mat || 0;
      const mTop = o.topMat !== undefined ? o.topMat : mDef;
      const xf = (p) => (tiltX !== 0 ? rotPointX(p, tiltX, pivot) : p);
      const xfn = (n) => {
        if (tiltX === 0) return n;
        const c = Math.cos(tiltX), s = Math.sin(tiltX);
        return [n[0], n[1] * c - n[2] * s, n[1] * s + n[2] * c];
      };

      const p000 = xf([cx - hw, cy - hh, cz - hd]);
      const p100 = xf([cx + hw, cy - hh, cz - hd]);
      const p110 = xf([cx + hw, cy + hh, cz - hd]);
      const p010 = xf([cx - hw, cy + hh, cz - hd]);
      const p001 = xf([cx - hw, cy - hh, cz + hd]);
      const p101 = xf([cx + hw, cy - hh, cz + hd]);
      const p111 = xf([cx + hw, cy + hh, cz + hd]);
      const p011 = xf([cx - hw, cy + hh, cz + hd]);

      addQuad(p001, p101, p111, p011, xfn([0, 0, 1]), rgb, null, mDef);
      addQuad(p100, p000, p010, p110, xfn([0, 0, -1]), rgb, null, mDef);
      addQuad(p101, p100, p110, p111, xfn([1, 0, 0]), rgb, null, mDef);
      addQuad(p000, p001, p011, p010, xfn([-1, 0, 0]), rgb, null, mDef);
      addQuad(p011, p111, p110, p010, xfn([0, 1, 0]), rgb, [[0, 1], [1, 1], [1, 0], [0, 0]], mTop);
      addQuad(p000, p100, p101, p001, xfn([0, -1, 0]), rgb, null, mDef);
    }

    const activeAreas = sceneData.areas.filter((a) => focusPriority === 0 || a.priority === focusPriority);
    const combineMode = Boolean(sceneData.arrange_together) && focusPriority === 0;

    // Place areas either in combined world coordinates or neatly spaced side by side
    const positionedAreas = [];
    let cursorX = 0;
    activeAreas.forEach((area) => {
      if (combineMode) {
        const rot = area.arrange ? area.arrange.rotation_deg : 0;
        const rotW = (rot === 90 || rot === 270) ? area.length_m : area.width_m;
        const rotL = (rot === 90 || rot === 270) ? area.width_m : area.length_m;
        positionedAreas.push({
          area,
          ox: area.arrange ? area.arrange.x : 0,
          oz: area.arrange ? area.arrange.y : 0,
          rot,
          rotW,
          rotL,
          elevY: area.arrange ? Math.max(0.25, area.arrange.height_m) : 3.0,
        });
      } else {
        positionedAreas.push({
          area,
          ox: cursorX,
          oz: 0,
          rot: 0,
          rotW: area.width_m,
          rotL: area.length_m,
          elevY: 1.6, // clean uniform pedestal height in separate preview mode
        });
        cursorX += area.width_m + 2.6;
      }
    });

    let minX = Infinity, minZ = Infinity, maxX = -Infinity, maxZ = -Infinity, maxY = 1.0;
    positionedAreas.forEach((item) => {
      minX = Math.min(minX, item.ox);
      minZ = Math.min(minZ, item.oz);
      maxX = Math.max(maxX, item.ox + item.rotW);
      maxZ = Math.max(maxZ, item.oz + item.rotL);
      maxY = Math.max(maxY, item.elevY + 1.2);
    });

    const shiftX = -((minX + maxX) / 2);
    const shiftZ = -((minZ + maxZ) / 2);

    // Optional ground reference grid when arranged together across ground level
    if (combineMode) {
      const groundW = Math.max(6, (maxX - minX) + 3.2);
      const groundD = Math.max(6, (maxZ - minZ) + 3.2);
      addBox(0, -0.05, 0, groundW, 0.10, groundD, '#30435E', { mat: 3 });
      addBox(0, 0.004, 0, groundW - 0.18, 0.01, groundD - 0.18, '#3B5475', { mat: 3 });
    }

    positionedAreas.forEach((item) => {
      const a = item.area;
      const sx = item.ox + shiftX;
      const sz = item.oz + shiftZ;
      const cx = sx + item.rotW / 2;
      const cz = sz + item.rotL / 2;
      const roofTopY = item.elevY;

      // Sub-roof architectural plaster volume reaching ground level y=0
      const wallH = Math.max(0.25, roofTopY);
      addBox(cx, wallH / 2, cz, item.rotW, wallH, item.rotL, '#DFC19A', { mat: 3 });
      addBox(cx, 0.08, cz, item.rotW + 0.08, 0.16, item.rotL + 0.08, '#B89A74', { mat: 2 });

      // Concrete roof slab + crisp perimeter parapet rim
      addBox(cx, roofTopY + 0.025, cz, item.rotW, 0.05, item.rotL, '#C8BCB0', { mat: 2 });
      const rimH = 0.16;
      const rimY = roofTopY + 0.05 + rimH / 2;
      addBox(cx, rimY, sz + 0.05, item.rotW + 0.04, rimH, 0.10, '#E7CAA4', { mat: 3 });
      addBox(cx, rimY, sz + item.rotL - 0.05, item.rotW + 0.04, rimH, 0.10, '#E7CAA4', { mat: 3 });
      addBox(sx + 0.05, rimY, cz, 0.10, rimH, item.rotL - 0.12, '#E7CAA4', { mat: 3 });
      addBox(sx + item.rotW - 0.05, rimY, cz, 0.10, rimH, item.rotL - 0.12, '#E7CAA4', { mat: 3 });

      const deckY = roofTopY + 0.05;

      // Exact Obstructions from calculated coordinates
      (a.obstructions || []).forEach((obs) => {
        const rr = rotRectOnRoof(obs.x, obs.y, obs.w, obs.l, a.width_m, a.length_m, item.rot);
        const ox = sx + rr.x + rr.w / 2;
        const oz = sz + rr.y + rr.l / 2;
        const obsH = 0.72;
        addBox(ox, deckY + obsH / 2, oz, Math.max(0.08, rr.w - 0.02), obsH, Math.max(0.08, rr.l - 0.02), '#C94A5A', { mat: 3 });
        addBox(ox, deckY + obsH + 0.025, oz, rr.w + 0.04, 0.05, rr.l + 0.04, '#E8C5A0', { mat: 2 });
      });

      // Exact Solar Panel Coordinates (Assigned vs Spare)
      (a.panels || []).forEach((p) => {
        const rr = rotRectOnRoof(p.x, p.y, p.w, p.l, a.width_m, a.length_m, item.rot);
        const px = sx + rr.x + rr.w / 2;
        const pz = sz + rr.y + rr.l / 2;

        if (p.role !== 'recommended') {
          // Draw faint roof-deck footprint marking unallocated spare slot (zero raised module)
          addBox(px, deckY + 0.008, pz, Math.max(0.08, rr.w - 0.05), 0.008, Math.max(0.08, rr.l - 0.05), '#B3C5D9', { mat: 2 });
          return;
        }

        assignedPanelsRendered += 1;
        const tilt = 0.24; // mounted tilt showing raised frames & clear separation
        const mountClearance = 0.20;
        const panelCenterY = deckY + mountClearance;
        const legSpanX = rr.w * 0.34;
        const legSpanZ = rr.l * 0.34;

        // 4 anchored galvanized roof support legs & footpads + rail crossbars
        addBox(px - legSpanX, deckY + 0.012, pz - legSpanZ, 0.08, 0.024, 0.08, '#7A8694', { mat: 4 });
        addBox(px + legSpanX, deckY + 0.012, pz - legSpanZ, 0.08, 0.024, 0.08, '#7A8694', { mat: 4 });
        addBox(px - legSpanX, deckY + 0.012, pz + legSpanZ, 0.08, 0.024, 0.08, '#7A8694', { mat: 4 });
        addBox(px + legSpanX, deckY + 0.012, pz + legSpanZ, 0.08, 0.024, 0.08, '#7A8694', { mat: 4 });

        const rearLegH = mountClearance + Math.sin(tilt) * legSpanZ;
        const frontLegH = Math.max(0.06, mountClearance - Math.sin(tilt) * legSpanZ);
        addBox(px - legSpanX, deckY + rearLegH / 2, pz - legSpanZ, 0.032, rearLegH, 0.032, '#9CA8B6', { mat: 4 });
        addBox(px + legSpanX, deckY + rearLegH / 2, pz - legSpanZ, 0.032, rearLegH, 0.032, '#9CA8B6', { mat: 4 });
        addBox(px - legSpanX, deckY + frontLegH / 2, pz + legSpanZ, 0.032, frontLegH, 0.032, '#9CA8B6', { mat: 4 });
        addBox(px + legSpanX, deckY + frontLegH / 2, pz + legSpanZ, 0.032, frontLegH, 0.032, '#9CA8B6', { mat: 4 });

        // Raised tilted solar panel with visible gap from adjacent panels (0.04 m trim inset), slim aluminum frame & blue PV cells
        const pivot = [px, panelCenterY, pz];
        const frameW = Math.max(0.10, rr.w - 0.045);
        const frameL = Math.max(0.10, rr.l - 0.045);
        addBox(px, panelCenterY, pz, frameW, 0.032, frameL, '#D3DCE6', { tiltX: tilt, pivot, mat: 4 });
        addBox(px, panelCenterY + 0.014, pz, Math.max(0.08, frameW - 0.04), 0.018, Math.max(0.08, frameL - 0.04), '#17467A', {
          tiltX: tilt,
          pivot,
          topMat: 1,
          mat: 4,
        });
      });

      labelAnchors.push({
        priority: a.priority,
        name: a.name,
        assigned: a.assigned_panels,
        fit: a.panels_that_fit,
        heightM: item.elevY,
        combineMode,
        worldPos: [cx, roofTopY + 0.65, sz - 0.25],
      });
    });

    const spanX = Math.max(2, maxX - minX);
    const spanZ = Math.max(2, maxZ - minZ);
    const radius = Math.max(3.6, Math.hypot(spanX, spanZ, combineMode ? maxY * 1.25 : 2.0) * 0.56);
    sceneBounds = {
      center: [0, combineMode ? (maxY * 0.46) : 1.15, 0],
      radius,
    };

    const makeBuf = (target, data) => {
      const b = gl.createBuffer();
      gl.bindBuffer(target, b);
      gl.bufferData(target, data, gl.STATIC_DRAW);
      return b;
    };

    // Fallback check: keep within 65535 Uint16 vertices comfortably
    buffers = {
      pos: makeBuf(gl.ARRAY_BUFFER, new Float32Array(pos)),
      nrm: makeBuf(gl.ARRAY_BUFFER, new Float32Array(nrm)),
      col: makeBuf(gl.ARRAY_BUFFER, new Float32Array(col)),
      uvs: makeBuf(gl.ARRAY_BUFFER, new Float32Array(uvs)),
      mats: makeBuf(gl.ARRAY_BUFFER, new Float32Array(mats)),
      idx: makeBuf(gl.ELEMENT_ARRAY_BUFFER, new Uint16Array(idx)),
      count: idx.length,
    };

    stage.dataset.assignedPanels = String(assignedPanelsRendered);
    stage.dataset.roofCount = String(activeAreas.length);
  }

  // --- Matrix Math ---
  function mat4Mul(a, b) {
    const o = new Float32Array(16);
    for (let c = 0; c < 4; c++) {
      for (let r = 0; r < 4; r++) {
        o[c * 4 + r] = a[r] * b[c * 4] + a[4 + r] * b[c * 4 + 1] + a[8 + r] * b[c * 4 + 2] + a[12 + r] * b[c * 4 + 3];
      }
    }
    return o;
  }

  function mat4Perspective(fovRad, aspect, near, far) {
    const f = 1 / Math.tan(fovRad / 2), nf = 1 / (near - far);
    return new Float32Array([f / aspect, 0, 0, 0, 0, f, 0, 0, 0, 0, (far + near) * nf, -1, 0, 0, 2 * far * near * nf, 0]);
  }

  function mat4Ortho(l, r, b, t, n, f) {
    const lr = 1 / (l - r), bt = 1 / (b - t), nf = 1 / (n - f);
    return new Float32Array([-2 * lr, 0, 0, 0, 0, -2 * bt, 0, 0, 0, 0, 2 * nf, 0, (l + r) * lr, (t + b) * bt, (f + n) * nf, 1]);
  }

  function mat4LookAt(eye, ctr, up) {
    let zx = eye[0] - ctr[0], zy = eye[1] - ctr[1], zz = eye[2] - ctr[2];
    let len = Math.hypot(zx, zy, zz) || 1;
    zx /= len; zy /= len; zz /= len;
    let xx = up[1] * zz - up[2] * zy, xy = up[2] * zx - up[0] * zz, xz = up[0] * zy - up[1] * zx;
    len = Math.hypot(xx, xy, xz) || 1;
    xx /= len; xy /= len; xz /= len;
    const yx = zy * xz - zz * xy, yy = zz * xx - zx * xz, yz = zx * xy - zy * xx;
    return new Float32Array([
      xx, yx, zx, 0,
      xy, yy, zy, 0,
      xz, yz, zz, 0,
      -(xx * eye[0] + xy * eye[1] + xz * eye[2]),
      -(yx * eye[0] + yy * eye[1] + yz * eye[2]),
      -(zx * eye[0] + zy * eye[1] + zz * eye[2]),
      1,
    ]);
  }

  const loc = {
    aPos: gl.getAttribLocation(prog, 'aPos'),
    aNorm: gl.getAttribLocation(prog, 'aNorm'),
    aColor: gl.getAttribLocation(prog, 'aColor'),
    aUv: gl.getAttribLocation(prog, 'aUv'),
    aMat: gl.getAttribLocation(prog, 'aMat'),
    uProj: gl.getUniformLocation(prog, 'uProj'),
    uView: gl.getUniformLocation(prog, 'uView'),
    uLightVP: gl.getUniformLocation(prog, 'uLightVP'),
    uSolarTex: gl.getUniformLocation(prog, 'uSolarTex'),
    uConcreteTex: gl.getUniformLocation(prog, 'uConcreteTex'),
    uShadowMap: gl.getUniformLocation(prog, 'uShadowMap'),
    uCamPos: gl.getUniformLocation(prog, 'uCamPos'),
    uSunDir: gl.getUniformLocation(prog, 'uSunDir'),
    uHasShadow: gl.getUniformLocation(prog, 'uHasShadow'),
  };

  const sLoc = shadowProg ? {
    aPos: gl.getAttribLocation(shadowProg, 'aPos'),
    uLightVP: gl.getUniformLocation(shadowProg, 'uLightVP'),
  } : null;

  // Interactive Orbit Camera State
  const DEFAULT_YAW = 0.56;
  const DEFAULT_PITCH = 0.68; // ~39 deg above horizontal
  const DEFAULT_ZOOM = 1.0;

  let yaw = DEFAULT_YAW;
  let pitch = DEFAULT_PITCH;
  let zoom = DEFAULT_ZOOM;
  let focusPriority = 0;

  buildSceneMesh(0);

  function bindAttr(buf, attrLoc, size) {
    if (attrLoc < 0) return;
    gl.bindBuffer(gl.ARRAY_BUFFER, buf);
    gl.enableVertexAttribArray(attrLoc);
    gl.vertexAttribPointer(attrLoc, size, gl.FLOAT, false, 0, 0);
  }

  function projectPoint(pt, mvp, cssW, cssH) {
    const x = mvp[0] * pt[0] + mvp[4] * pt[1] + mvp[8] * pt[2] + mvp[12];
    const y = mvp[1] * pt[0] + mvp[5] * pt[1] + mvp[9] * pt[2] + mvp[13];
    const w = mvp[3] * pt[0] + mvp[7] * pt[1] + mvp[11] * pt[2] + mvp[15];
    if (w <= 0.05) return null;
    const ndcX = x / w;
    const ndcY = y / w;
    return {
      left: ((ndcX + 1) * 0.5) * cssW,
      top: ((1 - ndcY) * 0.5) * cssH,
    };
  }

  function updateLabelsOverlay(viewMat, projMat, cssW, cssH) {
    if (!labelsLayer) return;
    const mvp = mat4Mul(projMat, viewMat);
    labelsLayer.innerHTML = '';
    labelAnchors.forEach((a) => {
      const p = projectPoint(a.worldPos, mvp, cssW, cssH);
      if (!p) return;
      if (p.left < 16 || p.left > cssW - 16 || p.top < 4 || p.top > cssH - 8) return;
      const chip = document.createElement('div');
      chip.className = 'sh-roof-3d-label';
      chip.style.left = Math.max(90, Math.min(cssW - 90, p.left)).toFixed(1) + 'px';
      chip.style.top = Math.max(28, p.top).toFixed(1) + 'px';
      const hPart = a.combineMode ? ` · H ${Number(a.heightM).toFixed(1)}m` : '';
      chip.textContent = `#${a.priority} ${a.name} (${a.assigned}/${a.fit} panels${hPart})`;
      labelsLayer.appendChild(chip);
    });
  }

  function drawScene() {
    if (!buffers || buffers.count === 0) return;
    const dpr = Math.min(window.devicePixelRatio || 1, 2);
    const rect = stage.getBoundingClientRect();
    const cssW = Math.max(240, rect.width || 640);
    const cssH = Math.max(200, rect.height || 380);
    const w = Math.round(cssW * dpr);
    const h = Math.round(cssH * dpr);
    if (canvas.width !== w || canvas.height !== h) {
      canvas.width = w;
      canvas.height = h;
    }

    const ctr = sceneBounds.center;
    const dist = (sceneBounds.radius * 2.15) / zoom;
    const camPos = [
      ctr[0] + dist * Math.cos(pitch) * Math.sin(yaw),
      ctr[1] + dist * Math.sin(pitch),
      ctr[2] + dist * Math.cos(pitch) * Math.cos(yaw),
    ];

    const viewMat = mat4LookAt(camPos, ctr, [0, 1, 0]);
    const projMat = mat4Perspective((34 * Math.PI) / 180, w / h, 0.2, 160);

    const spanR = Math.max(6, sceneBounds.radius * 1.45);
    const sunPos = [ctr[0] + spanR * 1.2, ctr[1] + spanR * 1.75, ctr[2] + spanR * 0.95];
    const sLen = Math.hypot(sunPos[0] - ctr[0], sunPos[1] - ctr[1], sunPos[2] - ctr[2]) || 1;
    const sunDir = [(sunPos[0] - ctr[0]) / sLen, (sunPos[1] - ctr[1]) / sLen, (sunPos[2] - ctr[2]) / sLen];
    const lightVP = mat4Mul(
      mat4Ortho(-spanR, spanR, -spanR, spanR, 1.0, spanR * 6),
      mat4LookAt(sunPos, ctr, [0, 1, 0])
    );

    if (shadowFbo && shadowProg && sLoc) {
      gl.bindFramebuffer(gl.FRAMEBUFFER, shadowFbo);
      gl.viewport(0, 0, SHADOW_SIZE, SHADOW_SIZE);
      gl.enable(gl.DEPTH_TEST);
      gl.clearColor(1, 1, 1, 1);
      gl.clear(gl.COLOR_BUFFER_BIT | gl.DEPTH_BUFFER_BIT);
      gl.useProgram(shadowProg);
      bindAttr(buffers.pos, sLoc.aPos, 3);
      gl.bindBuffer(gl.ELEMENT_ARRAY_BUFFER, buffers.idx);
      gl.uniformMatrix4fv(sLoc.uLightVP, false, lightVP);
      gl.drawElements(gl.TRIANGLES, buffers.count, gl.UNSIGNED_SHORT, 0);
      gl.bindFramebuffer(gl.FRAMEBUFFER, null);
    }

    gl.viewport(0, 0, w, h);
    gl.enable(gl.DEPTH_TEST);
    gl.clearColor(0, 0, 0, 0);
    gl.clear(gl.COLOR_BUFFER_BIT | gl.DEPTH_BUFFER_BIT);

    gl.useProgram(prog);
    bindAttr(buffers.pos, loc.aPos, 3);
    bindAttr(buffers.nrm, loc.aNorm, 3);
    bindAttr(buffers.col, loc.aColor, 3);
    bindAttr(buffers.uvs, loc.aUv, 2);
    bindAttr(buffers.mats, loc.aMat, 1);
    gl.bindBuffer(gl.ELEMENT_ARRAY_BUFFER, buffers.idx);

    gl.uniformMatrix4fv(loc.uProj, false, projMat);
    gl.uniformMatrix4fv(loc.uView, false, viewMat);
    gl.uniformMatrix4fv(loc.uLightVP, false, lightVP);
    gl.uniform3fv(loc.uCamPos, new Float32Array(camPos));
    gl.uniform3fv(loc.uSunDir, new Float32Array(sunDir));
    gl.uniform1f(loc.uHasShadow, shadowFbo ? 1.0 : 0.0);

    gl.activeTexture(gl.TEXTURE0);
    gl.bindTexture(gl.TEXTURE_2D, solarTex);
    gl.uniform1i(loc.uSolarTex, 0);

    gl.activeTexture(gl.TEXTURE1);
    gl.bindTexture(gl.TEXTURE_2D, concreteTex);
    gl.uniform1i(loc.uConcreteTex, 1);

    if (shadowTex) {
      gl.activeTexture(gl.TEXTURE2);
      gl.bindTexture(gl.TEXTURE_2D, shadowTex);
      gl.uniform1i(loc.uShadowMap, 2);
    }

    gl.drawElements(gl.TRIANGLES, buffers.count, gl.UNSIGNED_SHORT, 0);
    updateLabelsOverlay(viewMat, projMat, cssW, cssH);
  }

  // Pointer drag orbit + wheel zoom + keyboard controls
  let dragging = false, lastX = 0, lastY = 0;
  canvas.addEventListener('pointerdown', (e) => {
    dragging = true;
    lastX = e.clientX;
    lastY = e.clientY;
    if (canvas.setPointerCapture) canvas.setPointerCapture(e.pointerId);
  });
  canvas.addEventListener('pointermove', (e) => {
    if (!dragging) return;
    const dx = e.clientX - lastX;
    const dy = e.clientY - lastY;
    lastX = e.clientX;
    lastY = e.clientY;
    yaw = (yaw - dx * 0.008) % TWO_PI;
    pitch = Math.max(0.24, Math.min(1.42, pitch + dy * 0.007));
    drawScene();
  });
  const endDrag = () => { dragging = false; };
  canvas.addEventListener('pointerup', endDrag);
  canvas.addEventListener('pointercancel', endDrag);

  canvas.addEventListener('wheel', (e) => {
    e.preventDefault();
    zoom = Math.max(0.55, Math.min(2.6, zoom * (e.deltaY > 0 ? 0.92 : 1.08)));
    drawScene();
  }, { passive: false });

  stage.addEventListener('keydown', (e) => {
    if (e.key === 'ArrowLeft') { yaw -= 0.14; drawScene(); e.preventDefault(); }
    else if (e.key === 'ArrowRight') { yaw += 0.14; drawScene(); e.preventDefault(); }
    else if (e.key === 'ArrowUp') { pitch = Math.min(1.42, pitch + 0.09); drawScene(); e.preventDefault(); }
    else if (e.key === 'ArrowDown') { pitch = Math.max(0.24, pitch - 0.09); drawScene(); e.preventDefault(); }
    else if (e.key === '+' || e.key === '=') { zoom = Math.min(2.6, zoom * 1.12); drawScene(); e.preventDefault(); }
    else if (e.key === '-') { zoom = Math.max(0.55, zoom * 0.88); drawScene(); e.preventDefault(); }
    else if (e.key === 'r' || e.key === 'R') { yaw = DEFAULT_YAW; pitch = DEFAULT_PITCH; zoom = DEFAULT_ZOOM; drawScene(); e.preventDefault(); }
  });

  if (btnZoomIn) btnZoomIn.addEventListener('click', () => { zoom = Math.min(2.6, zoom * 1.18); drawScene(); });
  if (btnZoomOut) btnZoomOut.addEventListener('click', () => { zoom = Math.max(0.55, zoom * 0.84); drawScene(); });
  if (btnReset) {
    btnReset.addEventListener('click', () => {
      yaw = DEFAULT_YAW;
      pitch = DEFAULT_PITCH;
      zoom = DEFAULT_ZOOM;
      drawScene();
    });
  }

  areaFilterBtns.forEach((btn) => {
    btn.addEventListener('click', () => {
      focusPriority = parseInt(btn.getAttribute('data-roof-focus') || '0', 10) || 0;
      areaFilterBtns.forEach((b) => {
        const isOn = b === btn;
        b.classList.toggle('btn-sh-navy', isOn);
        b.classList.toggle('btn-outline-secondary', !isOn);
        b.setAttribute('aria-pressed', isOn ? 'true' : 'false');
      });
      buildSceneMesh(focusPriority);
      yaw = DEFAULT_YAW;
      pitch = DEFAULT_PITCH;
      zoom = DEFAULT_ZOOM;
      drawScene();
    });
  });

  canvas.hidden = false;
  stage.dataset.mode = 'webgl';
  window.addEventListener('resize', drawScene);

  window.__SOLAAR_MY_ROOF_3D__ = {
    redraw: drawScene,
    getState: () => ({
      mode: stage.dataset.mode,
      assignedPanelsRendered,
      roofCount: sceneData.areas.length,
      arrangeTogether: Boolean(sceneData.arrange_together),
      focusPriority,
      yaw,
      pitch,
      zoom,
    }),
  };

  drawScene();
})();
