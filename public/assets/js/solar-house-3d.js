/**
 * Solaar Hisab — Architectural WebGL 3D Pakistani Flat-Roof Solar House
 *
 * Features an elevated front-corner opening angle (~39 deg above horizontal)
 * framing a detailed 2x4 rooftop solar array with slim brushed-aluminum frames,
 * fine monocrystalline cell grid lines, and anchored galvanized mounting racks.
 * Includes recessed windows/doors across all 4 facades, carved front-porch jaali,
 * matte plaster & concrete textures, ribbed overhead water tank, mumty stair
 * enclosure, organic trees & flowering shrubs, fixed-sunlight 3x3 PCF soft
 * shadows, and continuous 30-second 360-degree orbit with Pause/Resume controls.
 */
(function () {
  'use strict';

  const STAGE_ID = 'solar-house-stage';
  const CANVAS_ID = 'solar-house-canvas';
  const FALLBACK_ID = 'solar-house-fallback';
  const TOGGLE_ID = 'toggle-house-rotation';
  const STATUS_TEXT_ID = 'house-rotation-label';
  const STATUS_ICON_ID = 'house-rotation-icon';

  const CYCLE_MS = 30000;
  const TWO_PI = Math.PI * 2;
  // Opening three-quarter front-corner angle: Front porch (+Z) front-left, Right wall (+X) front-right
  const START_ANGLE = -0.58;

  const stage = document.getElementById(STAGE_ID);
  const canvas = document.getElementById(CANVAS_ID);
  const fallback = document.getElementById(FALLBACK_ID);
  const toggleBtn = document.getElementById(TOGGLE_ID);
  const statusLabel = document.getElementById(STATUS_TEXT_ID);
  const statusIcon = document.getElementById(STATUS_ICON_ID);

  if (!stage || !canvas) {
    return;
  }

  function showFallback(reasonText) {
    canvas.hidden = true;
    if (fallback) {
      fallback.hidden = false;
      fallback.classList.remove('d-none');
    }
    if (toggleBtn) {
      toggleBtn.disabled = true;
      toggleBtn.hidden = true;
    }
    stage.dataset.mode = 'fallback';
    if (reasonText) {
      stage.dataset.fallbackReason = reasonText;
    }
  }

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
    showFallback('webgl-unavailable');
    return;
  }

  // --- Shaders (Shadow Depth Pass + Main Textured Architectural Pass) ---
  const SHADOW_VERT_SRC = `
    attribute vec3 aPos;
    uniform mat4 uLightVP;
    uniform mat4 uModel;
    varying float vDepth;
    void main(void) {
      vec4 clip = uLightVP * (uModel * vec4(aPos, 1.0));
      vDepth = clip.z * 0.5 + 0.5;
      gl_Position = clip;
    }
  `;

  const SHADOW_FRAG_SRC = `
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

  const MAIN_VERT_SRC = `
    attribute vec3 aPos;
    attribute vec3 aNorm;
    attribute vec3 aColor;
    attribute vec2 aUv;
    attribute float aMat;

    uniform mat4 uProj;
    uniform mat4 uView;
    uniform mat4 uModel;
    uniform mat3 uNormMat;
    uniform mat4 uLightVP;

    varying vec3 vNormal;
    varying vec3 vWorldPos;
    varying vec3 vModelPos;
    varying vec3 vModelNorm;
    varying vec3 vColor;
    varying vec2 vUv;
    varying float vMat;
    varying vec4 vLightSpacePos;

    void main(void) {
      vec4 worldPos = uModel * vec4(aPos, 1.0);
      vWorldPos = worldPos.xyz;
      vModelPos = aPos;
      vModelNorm = aNorm;
      vNormal = normalize(uNormMat * aNorm);
      vColor = aColor;
      vUv = aUv;
      vMat = aMat;
      vLightSpacePos = uLightVP * worldPos;
      gl_Position = uProj * uView * worldPos;
    }
  `;

  // Material flags encoded in aMat:
  // 0 = matte color, 1 = solar PV panel, 2 = porch jaali, 3 = matte stucco plaster,
  // 4 = textured concrete, 5 = glass reflective pane, 6 = brushed metal/rack, 7 = warm lantern glow
  const MAIN_FRAG_SRC = `
    precision mediump float;

    varying vec3 vNormal;
    varying vec3 vWorldPos;
    varying vec3 vModelPos;
    varying vec3 vModelNorm;
    varying vec3 vColor;
    varying vec2 vUv;
    varying float vMat;
    varying vec4 vLightSpacePos;

    uniform sampler2D uSolarTex;
    uniform sampler2D uJaaliTex;
    uniform sampler2D uPlasterTex;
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
      float bias = max(0.0042 * (1.0 - ndotl), 0.0018);
      float texel = 1.0 / 1024.0;
      float vis = 0.0;
      for (int dx = -1; dx <= 1; dx++) {
        for (int dy = -1; dy <= 1; dy++) {
          vec2 sampleUv = uv + vec2(float(dx), float(dy)) * texel * 1.35;
          float mapDepth = unpackDepth(texture2D(uShadowMap, sampleUv));
          vis += (curDepth - bias <= mapDepth) ? 1.0 : 0.0;
        }
      }
      return vis / 9.0;
    }

    vec2 triplanarUv(vec3 pos, vec3 nrm, float scale) {
      vec3 an = abs(nrm);
      if (an.y >= an.x && an.y >= an.z) {
        return pos.xz * scale;
      } else if (an.x >= an.z) {
        return pos.zy * scale;
      }
      return pos.xy * scale;
    }

    void main(void) {
      vec3 baseCol = vColor;
      float specStrength = 0.04;
      float shininess = 18.0;
      float emissive = 0.0;

      if (vMat > 0.5 && vMat < 1.5) {
        baseCol = texture2D(uSolarTex, vUv).rgb;
        specStrength = 0.65;
        shininess = 56.0;
      } else if (vMat >= 1.5 && vMat < 2.5) {
        baseCol = texture2D(uJaaliTex, vUv).rgb;
        specStrength = 0.03;
      } else if (vMat >= 2.5 && vMat < 3.5) {
        vec2 pUv = fract(triplanarUv(vModelPos, vModelNorm, 0.42));
        vec3 grain = texture2D(uPlasterTex, pUv).rgb;
        baseCol = vColor * (0.90 + 0.20 * grain);
        specStrength = 0.02;
      } else if (vMat >= 3.5 && vMat < 4.5) {
        vec2 cUv = fract(triplanarUv(vModelPos, vModelNorm, 0.36));
        vec3 cTex = texture2D(uConcreteTex, cUv).rgb;
        baseCol = vColor * (0.86 + 0.24 * cTex);
        specStrength = 0.04;
      } else if (vMat >= 4.5 && vMat < 5.5) {
        baseCol = vColor;
        specStrength = 0.72;
        shininess = 64.0;
      } else if (vMat >= 5.5 && vMat < 6.5) {
        baseCol = vColor;
        specStrength = 0.34;
        shininess = 28.0;
      } else if (vMat >= 6.5) {
        baseCol = vColor;
        emissive = 0.48;
        specStrength = 0.1;
      }

      vec3 N = normalize(vNormal);
      vec3 L1 = normalize(uSunDir);
      vec3 L2 = normalize(vec3(-0.62, 0.42, -0.52));

      float diff1 = max(dot(N, L1), 0.0);
      float diff2 = max(dot(N, L2), 0.0);
      float hemi = 0.5 + 0.5 * N.y;

      float shadow = computeSoftShadow(N);
      // Keep shadow fill realistic yet soft so recessed areas stay crisp
      float directWeight = mix(0.28, 1.0, shadow);

      vec3 ambient = mix(vec3(0.29, 0.33, 0.41), vec3(0.49, 0.52, 0.59), hemi);
      vec3 sunCol = vec3(0.92, 0.87, 0.78);
      vec3 fillCol = vec3(0.24, 0.30, 0.40);

      vec3 lit = baseCol * (ambient + (diff1 * directWeight) * sunCol + diff2 * fillCol + emissive);

      if (specStrength > 0.08) {
        vec3 V = normalize(uCamPos - vWorldPos);
        vec3 H = normalize(L1 + V);
        float spec = pow(max(dot(N, H), 0.0), shininess) * specStrength * directWeight;
        lit += vec3(1.0, 0.96, 0.86) * spec;
      }

      gl_FragColor = vec4(lit, 1.0);
    }
  `;

  function compileShader(type, src) {
    const shader = gl.createShader(type);
    gl.shaderSource(shader, src);
    gl.compileShader(shader);
    if (!gl.getShaderParameter(shader, gl.COMPILE_STATUS)) {
      gl.deleteShader(shader);
      return null;
    }
    return shader;
  }

  function linkProgram(vSrc, fSrc) {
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

  const prog = linkProgram(MAIN_VERT_SRC, MAIN_FRAG_SRC);
  const shadowProg = linkProgram(SHADOW_VERT_SRC, SHADOW_FRAG_SRC);
  if (!prog) {
    showFallback('shader-error');
    return;
  }

  // --- Procedural Architectural Textures ---
  function makeGlTexture(sourceCanvas, repeat) {
    const tex = gl.createTexture();
    gl.bindTexture(gl.TEXTURE_2D, tex);
    gl.texImage2D(gl.TEXTURE_2D, 0, gl.RGBA, gl.RGBA, gl.UNSIGNED_BYTE, sourceCanvas);
    gl.texParameteri(gl.TEXTURE_2D, gl.TEXTURE_MIN_FILTER, gl.LINEAR);
    gl.texParameteri(gl.TEXTURE_2D, gl.TEXTURE_MAG_FILTER, gl.LINEAR);
    const wrap = repeat ? gl.REPEAT : gl.CLAMP_TO_EDGE;
    gl.texParameteri(gl.TEXTURE_2D, gl.TEXTURE_WRAP_S, wrap);
    gl.texParameteri(gl.TEXTURE_2D, gl.TEXTURE_WRAP_T, wrap);
    return tex;
  }

  function createSolarPanelTexture() {
    const c = document.createElement('canvas');
    c.width = 512;
    c.height = 512;
    const ctx = c.getContext('2d');

    const grad = ctx.createLinearGradient(0, 0, 512, 512);
    grad.addColorStop(0, '#1B5799');
    grad.addColorStop(0.5, '#17467A');
    grad.addColorStop(1, '#103158');
    ctx.fillStyle = grad;
    ctx.fillRect(0, 0, 512, 512);

    // Subtle monocrystalline wafer variation
    const cols = 6;
    const rows = 10;
    const pad = 16;
    const cellW = (512 - pad * 2) / cols;
    const cellH = (512 - pad * 2) / rows;

    for (let r = 0; r < rows; r++) {
      for (let col = 0; col < cols; col++) {
        const cx = pad + col * cellW;
        const cy = pad + r * cellH;
        const shade = ((r * 7 + col * 11) % 3) * 0.04;
        ctx.fillStyle = `rgba(255, 255, 255, ${shade.toFixed(2)})`;
        ctx.fillRect(cx + 2, cy + 2, cellW - 4, cellH - 4);
      }
    }

    // Fine silver collector fingers within cells
    ctx.strokeStyle = 'rgba(205, 223, 245, 0.24)';
    ctx.lineWidth = 1;
    for (let cCol = 0; cCol < cols; cCol++) {
      const x1 = pad + cCol * cellW + cellW * 0.33;
      const x2 = pad + cCol * cellW + cellW * 0.67;
      ctx.beginPath();
      ctx.moveTo(x1, pad); ctx.lineTo(x1, 512 - pad);
      ctx.moveTo(x2, pad); ctx.lineTo(x2, 512 - pad);
      ctx.stroke();
    }

    // Primary bright white/silver cell separator grid
    ctx.strokeStyle = 'rgba(229, 238, 249, 0.88)';
    ctx.lineWidth = 2.4;
    for (let cCol = 1; cCol < cols; cCol++) {
      const x = pad + cCol * cellW;
      ctx.beginPath();
      ctx.moveTo(x, pad);
      ctx.lineTo(x, 512 - pad);
      ctx.stroke();
    }
    for (let r = 1; r < rows; r++) {
      const y = pad + r * cellH;
      ctx.beginPath();
      ctx.moveTo(pad, y);
      ctx.lineTo(512 - pad, y);
      ctx.stroke();
    }

    // Chamfered silicon diamond corner accents at cell intersections
    ctx.fillStyle = '#E8F0FA';
    for (let r = 1; r < rows; r++) {
      for (let col = 1; col < cols; col++) {
        const x = pad + col * cellW;
        const y = pad + r * cellH;
        ctx.beginPath();
        ctx.moveTo(x, y - 4);
        ctx.lineTo(x + 4, y);
        ctx.lineTo(x, y + 4);
        ctx.lineTo(x - 4, y);
        ctx.closePath();
        ctx.fill();
      }
    }

    // Crisp slim inner aluminum rim frame
    ctx.strokeStyle = '#DCE5F0';
    ctx.lineWidth = 14;
    ctx.strokeRect(7, 7, 498, 498);

    return makeGlTexture(c, false);
  }

  function createJaaliTexture() {
    const c = document.createElement('canvas');
    c.width = 256;
    c.height = 96;
    const ctx = c.getContext('2d');
    ctx.fillStyle = '#E5C6A0';
    ctx.fillRect(0, 0, 256, 96);

    ctx.fillStyle = '#5E442F';
    for (let y = 16; y < 88; y += 22) {
      for (let x = 16; x < 248; x += 22) {
        ctx.beginPath();
        ctx.moveTo(x, y - 7);
        ctx.lineTo(x + 7, y);
        ctx.lineTo(x, y + 7);
        ctx.lineTo(x - 7, y);
        ctx.closePath();
        ctx.fill();
      }
    }
    ctx.strokeStyle = '#C9A882';
    ctx.lineWidth = 6;
    ctx.strokeRect(3, 3, 250, 90);
    return makeGlTexture(c, false);
  }

  function createPlasterTexture() {
    const c = document.createElement('canvas');
    c.width = 128;
    c.height = 128;
    const ctx = c.getContext('2d');
    ctx.fillStyle = '#E6E6E6';
    ctx.fillRect(0, 0, 128, 128);
    // Deterministic matte stucco grain
    let seed = 1337;
    function rnd() {
      seed = (seed * 16807) % 2147483647;
      return (seed - 1) / 2147483646;
    }
    for (let i = 0; i < 1800; i++) {
      const x = Math.floor(rnd() * 128);
      const y = Math.floor(rnd() * 128);
      const v = Math.floor(216 + rnd() * 34);
      ctx.fillStyle = `rgb(${v},${v},${v})`;
      ctx.fillRect(x, y, 2, 2);
    }
    return makeGlTexture(c, true);
  }

  function createConcreteTexture() {
    const c = document.createElement('canvas');
    c.width = 128;
    c.height = 128;
    const ctx = c.getContext('2d');
    ctx.fillStyle = '#DEDEDE';
    ctx.fillRect(0, 0, 128, 128);
    let seed = 9421;
    function rnd() {
      seed = (seed * 16807) % 2147483647;
      return (seed - 1) / 2147483646;
    }
    for (let i = 0; i < 2200; i++) {
      const x = Math.floor(rnd() * 128);
      const y = Math.floor(rnd() * 128);
      const v = Math.floor(195 + rnd() * 52);
      ctx.fillStyle = `rgb(${v},${v},${v})`;
      ctx.fillRect(x, y, 2, 1);
    }
    // Subtle roof screed slab joint lines
    ctx.strokeStyle = 'rgba(130, 130, 130, 0.25)';
    ctx.lineWidth = 1;
    ctx.strokeRect(0, 0, 64, 64);
    ctx.strokeRect(64, 64, 64, 64);
    return makeGlTexture(c, true);
  }

  const solarTex = createSolarPanelTexture();
  const jaaliTex = createJaaliTexture();
  const plasterTex = createPlasterTexture();
  const concreteTex = createConcreteTexture();

  // --- Offscreen Shadow Map Framebuffer (1024x1024 RGBA Depth Packing) ---
  const SHADOW_SIZE = 1024;
  let shadowFbo = null;
  let shadowTex = null;
  if (shadowProg) {
    shadowTex = gl.createTexture();
    gl.bindTexture(gl.TEXTURE_2D, shadowTex);
    gl.texImage2D(gl.TEXTURE_2D, 0, gl.RGBA, SHADOW_SIZE, SHADOW_SIZE, 0, gl.RGBA, gl.UNSIGNED_BYTE, null);
    gl.texParameteri(gl.TEXTURE_2D, gl.TEXTURE_MIN_FILTER, gl.NEAREST);
    gl.texParameteri(gl.TEXTURE_2D, gl.TEXTURE_MAG_FILTER, gl.NEAREST);
    gl.texParameteri(gl.TEXTURE_2D, gl.TEXTURE_WRAP_S, gl.CLAMP_TO_EDGE);
    gl.texParameteri(gl.TEXTURE_2D, gl.TEXTURE_WRAP_T, gl.CLAMP_TO_EDGE);

    const shadowDepthRb = gl.createRenderbuffer();
    gl.bindRenderbuffer(gl.RENDERBUFFER, shadowDepthRb);
    gl.renderbufferStorage(gl.RENDERBUFFER, gl.DEPTH_COMPONENT16, SHADOW_SIZE, SHADOW_SIZE);

    shadowFbo = gl.createFramebuffer();
    gl.bindFramebuffer(gl.FRAMEBUFFER, shadowFbo);
    gl.framebufferTexture2D(gl.FRAMEBUFFER, gl.COLOR_ATTACHMENT0, gl.TEXTURE_2D, shadowTex, 0);
    gl.framebufferRenderbuffer(gl.FRAMEBUFFER, gl.DEPTH_ATTACHMENT, gl.RENDERBUFFER, shadowDepthRb);

    if (gl.checkFramebufferStatus(gl.FRAMEBUFFER) !== gl.FRAMEBUFFER_COMPLETE) {
      shadowFbo = null;
    }
    gl.bindFramebuffer(gl.FRAMEBUFFER, null);
  }

  // --- Mesh Geometry Builders ---
  const positions = [];
  const normals = [];
  const colors = [];
  const uvs = [];
  const mats = [];
  const indices = [];

  function hexRgb(hex) {
    const clean = hex.replace('#', '');
    return [
      parseInt(clean.slice(0, 2), 16) / 255,
      parseInt(clean.slice(2, 4), 16) / 255,
      parseInt(clean.slice(4, 6), 16) / 255,
    ];
  }

  function addQuad(v0, v1, v2, v3, n, rgb, uvSet, matId) {
    const baseIdx = positions.length / 3;
    const verts = [v0, v1, v2, v3];
    const qUvs = uvSet || [[0, 0], [1, 0], [1, 1], [0, 1]];
    for (let i = 0; i < 4; i++) {
      positions.push(verts[i][0], verts[i][1], verts[i][2]);
      normals.push(n[0], n[1], n[2]);
      colors.push(rgb[0], rgb[1], rgb[2]);
      uvs.push(qUvs[i][0], qUvs[i][1]);
      mats.push(matId || 0);
    }
    indices.push(baseIdx, baseIdx + 1, baseIdx + 2, baseIdx, baseIdx + 2, baseIdx + 3);
  }

  function rotPointX(p, rad, pivot) {
    const py = p[1] - pivot[1];
    const pz = p[2] - pivot[2];
    const c = Math.cos(rad);
    const s = Math.sin(rad);
    return [p[0], pivot[1] + (py * c - pz * s), pivot[2] + (py * s + pz * c)];
  }

  function rotVecX(n, rad) {
    if (rad === 0) return n;
    const c = Math.cos(rad);
    const s = Math.sin(rad);
    return [n[0], n[1] * c - n[2] * s, n[1] * s + n[2] * c];
  }

  function addBox(cx, cy, cz, w, h, d, hexColor, opts) {
    const o = opts || {};
    const rgb = hexRgb(hexColor);
    const hw = w / 2;
    const hh = h / 2;
    const hd = d / 2;
    const tiltX = o.tiltX || 0;
    const pivot = o.pivot || [cx, cy, cz];
    const defaultMat = o.mat || 0;
    const topMat = o.topMat !== undefined ? o.topMat : defaultMat;
    const frontMat = o.frontMat !== undefined ? o.frontMat : defaultMat;
    const backMat = o.backMat !== undefined ? o.backMat : defaultMat;

    const xf = (p) => (tiltX !== 0 ? rotPointX(p, tiltX, pivot) : p);
    const xfn = (n) => rotVecX(n, tiltX);

    const p000 = xf([cx - hw, cy - hh, cz - hd]);
    const p100 = xf([cx + hw, cy - hh, cz - hd]);
    const p110 = xf([cx + hw, cy + hh, cz - hd]);
    const p010 = xf([cx - hw, cy + hh, cz - hd]);

    const p001 = xf([cx - hw, cy - hh, cz + hd]);
    const p101 = xf([cx + hw, cy - hh, cz + hd]);
    const p111 = xf([cx + hw, cy + hh, cz + hd]);
    const p011 = xf([cx - hw, cy + hh, cz + hd]);

    addQuad(p001, p101, p111, p011, xfn([0, 0, 1]), rgb, [[0, 1], [1, 1], [1, 0], [0, 0]], frontMat);
    addQuad(p100, p000, p010, p110, xfn([0, 0, -1]), rgb, [[0, 1], [1, 1], [1, 0], [0, 0]], backMat);
    addQuad(p101, p100, p110, p111, xfn([1, 0, 0]), rgb, null, defaultMat);
    addQuad(p000, p001, p011, p010, xfn([-1, 0, 0]), rgb, null, defaultMat);
    addQuad(p011, p111, p110, p010, xfn([0, 1, 0]), rgb, [[0, 1], [1, 1], [1, 0], [0, 0]], topMat);
    addQuad(p000, p100, p101, p001, xfn([0, -1, 0]), rgb, null, defaultMat);
  }

  // Sculpted tapered cylinder (used for trunks, columns, pots, pipes)
  function addLathe(cx, baseY, cz, profile, segments, hexColor, matId) {
    const rgb = hexRgb(hexColor);
    const step = TWO_PI / segments;

    for (let ring = 0; ring < profile.length - 1; ring++) {
      const [y0, r0] = profile[ring];
      const [y1, r1] = profile[ring + 1];
      const dy = y1 - y0;
      const dr = r0 - r1;
      const nLen = Math.hypot(dy, dr) || 1;
      const ny = dr / nLen;
      const nr = dy / nLen;

      for (let s = 0; s < segments; s++) {
        const a0 = s * step;
        const a1 = (s + 1) * step;
        const c0 = Math.cos(a0), s0 = Math.sin(a0);
        const c1 = Math.cos(a1), s1 = Math.sin(a1);
        const am = (a0 + a1) * 0.5;
        const n = [Math.cos(am) * nr, ny, Math.sin(am) * nr];

        const p00 = [cx + c0 * r0, baseY + y0, cz + s0 * r0];
        const p10 = [cx + c1 * r0, baseY + y0, cz + s1 * r0];
        const p11 = [cx + c1 * r1, baseY + y1, cz + s1 * r1];
        const p01 = [cx + c0 * r1, baseY + y1, cz + s0 * r1];
        addQuad(p00, p10, p11, p01, n, rgb, null, matId || 0);
      }
    }

    // Cap top if radius > 0
    const [topRelY, topR] = profile[profile.length - 1];
    if (topR > 0.001) {
      const topY = baseY + topRelY;
      for (let s = 0; s < segments; s++) {
        const a0 = s * step;
        const a1 = (s + 1) * step;
        const b = positions.length / 3;
        positions.push(
          cx, topY, cz,
          cx + Math.cos(a0) * topR, topY, cz + Math.sin(a0) * topR,
          cx + Math.cos(a1) * topR, topY, cz + Math.sin(a1) * topR
        );
        normals.push(0, 1, 0, 0, 1, 0, 0, 1, 0);
        colors.push(rgb[0], rgb[1], rgb[2], rgb[0], rgb[1], rgb[2], rgb[0], rgb[1], rgb[2]);
        uvs.push(0.5, 0.5, 0, 0, 1, 0);
        mats.push(matId || 0, matId || 0, matId || 0);
        indices.push(b, b + 2, b + 1);
      }
    }
  }

  // Organic displaced ellipsoid cluster (replaces boxy trees and shrubs cleanly)
  function addOrganicBlob(cx, cy, cz, rx, ry, rz, hexColor, seed, matId) {
    const rgb = hexRgb(hexColor);
    const stacks = 7;
    const slices = 11;
    const grid = [];

    for (let st = 0; st <= stacks; st++) {
      const phi = (st / stacks) * Math.PI;
      const sinP = Math.sin(phi);
      const cosP = Math.cos(phi);
      const row = [];
      for (let sl = 0; sl <= slices; sl++) {
        const theta = (sl / slices) * TWO_PI;
        const x = sinP * Math.cos(theta);
        const y = cosP;
        const z = sinP * Math.sin(theta);
        const wave = 1 + 0.13 * Math.sin(x * 3.7 + seed) * Math.cos(y * 3.1 - seed) + 0.07 * Math.sin(z * 4.3 + seed * 1.7);
        const px = cx + x * rx * wave;
        const py = cy + y * ry * wave;
        const pz = cz + z * rz * wave;
        const idx = positions.length / 3;
        positions.push(px, py, pz);
        normals.push(x, y, z);
        colors.push(rgb[0], rgb[1], rgb[2]);
        uvs.push(sl / slices, st / stacks);
        mats.push(matId || 0);
        row.push(idx);
      }
      grid.push(row);
    }

    for (let st = 0; st < stacks; st++) {
      for (let sl = 0; sl < slices; sl++) {
        const i00 = grid[st][sl];
        const i10 = grid[st + 1][sl];
        const i11 = grid[st + 1][sl + 1];
        const i01 = grid[st][sl + 1];
        if (st > 0) indices.push(i00, i10, i11);
        if (st < stacks - 1) indices.push(i00, i11, i01);
      }
    }
  }

  // Sculpted natural botanical tree (tapered trunk + multi-branch Y-fork + soft foliage crown)
  function addTree(x, baseY, z, scale, seed) {
    addLathe(x, baseY, z, [
      [0, 0.085 * scale],
      [0.25 * scale, 0.062 * scale],
      [0.62 * scale, 0.048 * scale],
      [0.88 * scale, 0.032 * scale],
    ], 10, '#5A3D28', 0);
    // Secondary upper branches peeking into crown
    addBox(x - 0.08 * scale, baseY + 0.72 * scale, z + 0.05 * scale, 0.05 * scale, 0.28 * scale, 0.05 * scale, '#5A3D28', { tiltX: 0.35 });
    addBox(x + 0.09 * scale, baseY + 0.74 * scale, z - 0.04 * scale, 0.05 * scale, 0.25 * scale, 0.05 * scale, '#4E3422', { tiltX: -0.32 });

    // Lush layered foliage dome (9 overlapping organic lobes)
    const lobes = [
      [0, 1.00, 0, 0.44, 0.32, 0.44, '#3D722A'],
      [-0.22, 0.94, 0.14, 0.30, 0.24, 0.30, '#4B8933'],
      [0.22, 0.96, 0.10, 0.31, 0.25, 0.29, '#498632'],
      [0.06, 0.93, -0.22, 0.32, 0.25, 0.31, '#3B6D29'],
      [-0.18, 1.06, -0.14, 0.29, 0.24, 0.29, '#55973B'],
      [0.14, 1.12, 0.04, 0.27, 0.23, 0.27, '#64A845'],
      [-0.06, 1.17, 0.08, 0.25, 0.21, 0.24, '#6DB34B'],
      [0.02, 0.84, 0.20, 0.24, 0.18, 0.24, '#386826'],
    ];
    lobes.forEach((l, i) => {
      addOrganicBlob(
        x + l[0] * scale,
        baseY + l[1] * scale,
        z + l[2] * scale,
        l[3] * scale,
        l[4] * scale,
        l[5] * scale,
        l[6],
        seed + i * 2.1,
        0
      );
    });
  }

  // Rounded flowering garden shrub (zero cubes)
  function addBush(x, baseY, z, scale, withFlowers, seed) {
    addOrganicBlob(x, baseY + 0.13 * scale, z, 0.24 * scale, 0.16 * scale, 0.22 * scale, '#3B6F2E', seed, 0);
    addOrganicBlob(x + 0.10 * scale, baseY + 0.16 * scale, z + 0.06 * scale, 0.16 * scale, 0.13 * scale, 0.16 * scale, '#4C893B', seed + 1.4, 0);
    addOrganicBlob(x - 0.10 * scale, baseY + 0.14 * scale, z - 0.05 * scale, 0.15 * scale, 0.12 * scale, 0.15 * scale, '#457F35', seed + 2.7, 0);
    if (withFlowers) {
      addOrganicBlob(x + 0.12 * scale, baseY + 0.23 * scale, z + 0.11 * scale, 0.042 * scale, 0.042 * scale, 0.042 * scale, '#E6738E', seed + 4.0, 0);
      addOrganicBlob(x - 0.06 * scale, baseY + 0.21 * scale, z + 0.14 * scale, 0.036 * scale, 0.036 * scale, 0.036 * scale, '#F192A8', seed + 5.1, 0);
      addOrganicBlob(x + 0.02 * scale, baseY + 0.24 * scale, z - 0.09 * scale, 0.038 * scale, 0.038 * scale, 0.038 * scale, '#E6738E', seed + 6.2, 0);
    }
  }

  // Deep-recessed architectural window with true inset cavity, jambs, sill, lintel & glass sheen
  function addWindow(cx, cy, cz, w, h, face) {
    const recessDepth = 0.12;
    const frameHex = '#2A333E';
    const glassHex = '#233F5E';
    const sillHex = '#CDB28E';
    const revealHex = '#D7BA93';
    const lintelHex = '#DFC29A';

    if (face === 'front' || face === 'back') {
      const sign = face === 'front' ? 1 : -1;
      const faceZ = cz;
      const paneZ = cz - sign * (recessDepth - 0.03);
      // Recessed backing wall & deep dark window aperture
      addBox(cx, cy, paneZ - sign * 0.015, w - 0.02, h - 0.02, 0.03, '#17283A', { mat: 0 });
      // Glass pane inset cleanly inside cavity
      addBox(cx, cy, paneZ, w - 0.08, h - 0.08, 0.02, glassHex, { mat: 5 });
      // Deep plastered side/top/bottom reveal jambs around opening
      addBox(cx - w / 2 + 0.025, cy, faceZ - sign * (recessDepth / 2), 0.05, h, recessDepth, revealHex, { mat: 3 });
      addBox(cx + w / 2 - 0.025, cy, faceZ - sign * (recessDepth / 2), 0.05, h, recessDepth, revealHex, { mat: 3 });
      addBox(cx, cy + h / 2 - 0.025, faceZ - sign * (recessDepth / 2), w, 0.05, recessDepth, revealHex, { mat: 3 });
      // Mullion cross & outer frame recessed cleanly inside reveal
      addBox(cx, cy, paneZ + sign * 0.018, 0.032, h - 0.06, 0.035, frameHex, { mat: 6 });
      addBox(cx - w * 0.18, cy, paneZ + sign * 0.018, 0.022, h - 0.06, 0.03, frameHex, { mat: 6 });
      addBox(cx + w * 0.18, cy, paneZ + sign * 0.018, 0.022, h - 0.06, 0.03, frameHex, { mat: 6 });
      addBox(cx, cy, paneZ + sign * 0.018, w - 0.06, 0.032, 0.035, frameHex, { mat: 6 });
      // Projecting concrete window sill & slim top drip lintel
      addBox(cx, cy - h / 2 - 0.028, faceZ - sign * 0.01, w + 0.12, 0.055, recessDepth + 0.11, sillHex, { mat: 4 });
      addBox(cx, cy + h / 2 + 0.025, faceZ + sign * 0.02, w + 0.10, 0.045, 0.07, lintelHex, { mat: 3 });
    } else {
      const sign = face === 'right' ? 1 : -1;
      const faceX = cx;
      const paneX = cx - sign * (recessDepth - 0.03);
      addBox(paneX - sign * 0.015, cy, cz, 0.03, h - 0.02, w - 0.02, '#17283A', { mat: 0 });
      addBox(paneX, cy, cz, 0.02, h - 0.08, w - 0.08, glassHex, { mat: 5 });
      addBox(faceX - sign * (recessDepth / 2), cy, cz - w / 2 + 0.025, recessDepth, h, 0.05, revealHex, { mat: 3 });
      addBox(faceX - sign * (recessDepth / 2), cy, cz + w / 2 - 0.025, recessDepth, h, 0.05, revealHex, { mat: 3 });
      addBox(faceX - sign * (recessDepth / 2), cy + h / 2 - 0.025, cz, recessDepth, 0.05, w, revealHex, { mat: 3 });
      addBox(paneX + sign * 0.018, cy, cz, 0.035, h - 0.06, 0.032, frameHex, { mat: 6 });
      addBox(paneX + sign * 0.018, cy, cz - w * 0.18, 0.03, h - 0.06, 0.022, frameHex, { mat: 6 });
      addBox(paneX + sign * 0.018, cy, cz + w * 0.18, 0.03, h - 0.06, 0.022, frameHex, { mat: 6 });
      addBox(paneX + sign * 0.018, cy, cz, 0.035, 0.032, w - 0.06, frameHex, { mat: 6 });
      addBox(faceX - sign * 0.01, cy - h / 2 - 0.028, cz, recessDepth + 0.11, 0.055, w + 0.12, sillHex, { mat: 4 });
      addBox(faceX + sign * 0.02, cy + h / 2 + 0.025, cz, 0.07, 0.045, w + 0.10, lintelHex, { mat: 3 });
    }
  }

  // =========================================================================
  // ASSEMBLE THE PAKISTANI FLAT-ROOF RESIDENCE
  // =========================================================================

  // 1. Simplified slim landscape plinth & courtyard edging (replaces chunky base)
  addBox(0, -0.04, 0, 5.10, 0.09, 4.30, '#8A939E', { mat: 4 }); // slim stone perimeter trim
  addBox(0, 0.02, 0, 4.94, 0.05, 4.14, '#4B7D3B', { mat: 0 });  // manicured lawn turf
  // Perimeter courtyard garden curb
  addBox(0, 0.04, 2.09, 5.02, 0.05, 0.06, '#C8BBA8', { mat: 4 });
  addBox(0, 0.04, -2.09, 5.02, 0.05, 0.06, '#C8BBA8', { mat: 4 });
  addBox(-2.48, 0.04, 0, 0.06, 0.05, 4.24, '#C8BBA8', { mat: 4 });
  addBox(2.48, 0.04, 0, 0.06, 0.05, 4.24, '#C8BBA8', { mat: 4 });

  // Stepping stone walkway & wide 3-tier front entry steps
  addBox(0, 0.045, 1.82, 0.96, 0.04, 0.56, '#D2C5B2', { mat: 4 });
  addBox(0, 0.070, 1.66, 0.92, 0.04, 0.44, '#DCD0BE', { mat: 4 });
  addBox(0, 0.095, 1.50, 0.88, 0.04, 0.34, '#E2D6C5', { mat: 4 });

  // 2. Main Single-Story Residence Mass (3.64 m wide x 1.70 m tall x 2.82 m deep)
  // Inset inner core (3.42 x 2.60) so outer 0.11 m plaster facade walls wrap cleanly around true recessed apertures
  addBox(0, 0.94, 0, 3.42, 1.70, 2.60, '#DFBF98', { mat: 3 });
  addBox(0, 0.11, 0, 3.74, 0.14, 2.92, '#C8AA85', { mat: 4 }); // sandstone base skirting

  // Helper to build a 0.11 m thick exterior plaster wall along Z=const (Front/Back) or X=const (Left/Right) pierced around openings
  function addPiercedWallZ(zCenter, minX, maxX, minY, maxY, openings) {
    const t = 0.11;
    const colHex = '#E8CCA8';
    const sorted = openings.slice().sort((a, b) => a.x0 - b.x0);
    let cursorX = minX;
    sorted.forEach((op) => {
      if (op.x0 > cursorX + 0.005) {
        const pw = op.x0 - cursorX;
        addBox(cursorX + pw / 2, (minY + maxY) / 2, zCenter, pw, maxY - minY, t, colHex, { mat: 3 });
      }
      if (op.y0 > minY + 0.005) {
        const sh = op.y0 - minY;
        addBox((op.x0 + op.x1) / 2, minY + sh / 2, zCenter, op.x1 - op.x0, sh, t, colHex, { mat: 3 });
      }
      if (maxY > op.y1 + 0.005) {
        const lh = maxY - op.y1;
        addBox((op.x0 + op.x1) / 2, op.y1 + lh / 2, zCenter, op.x1 - op.x0, lh, t, colHex, { mat: 3 });
      }
      cursorX = Math.max(cursorX, op.x1);
    });
    if (maxX > cursorX + 0.005) {
      const pw = maxX - cursorX;
      addBox(cursorX + pw / 2, (minY + maxY) / 2, zCenter, pw, maxY - minY, t, colHex, { mat: 3 });
    }
  }

  function addPiercedWallX(xCenter, minZ, maxZ, minY, maxY, openings) {
    const t = 0.11;
    const colHex = '#E8CCA8';
    const sorted = openings.slice().sort((a, b) => a.z0 - b.z0);
    let cursorZ = minZ;
    sorted.forEach((op) => {
      if (op.z0 > cursorZ + 0.005) {
        const pw = op.z0 - cursorZ;
        addBox(xCenter, (minY + maxY) / 2, cursorZ + pw / 2, t, maxY - minY, pw, colHex, { mat: 3 });
      }
      if (op.y0 > minY + 0.005) {
        const sh = op.y0 - minY;
        addBox(xCenter, minY + sh / 2, (op.z0 + op.z1) / 2, t, sh, op.z1 - op.z0, colHex, { mat: 3 });
      }
      if (maxY > op.y1 + 0.005) {
        const lh = maxY - op.y1;
        addBox(xCenter, op.y1 + lh / 2, (op.z0 + op.z1) / 2, t, lh, op.z1 - op.z0, colHex, { mat: 3 });
      }
      cursorZ = Math.max(cursorZ, op.z1);
    });
    if (maxZ > cursorZ + 0.005) {
      const pw = maxZ - cursorZ;
      addBox(xCenter, (minY + maxY) / 2, cursorZ + pw / 2, t, maxY - minY, pw, colHex, { mat: 3 });
    }
  }

  // Build 4 exterior pierced walls flush at x = +-1.765, z = +-1.355 (outer faces at +-1.82 / +-1.41)
  addPiercedWallZ(1.355, -1.72, 1.72, 0.16, 1.79, [
    { x0: -1.50, x1: -0.78, y0: 0.57, y1: 1.35 },
    { x0: -0.36, x1: 0.36, y0: 0.16, y1: 1.42 },
    { x0: 0.78, x1: 1.50, y0: 0.57, y1: 1.35 },
  ]);
  addPiercedWallZ(-1.355, -1.72, 1.72, 0.16, 1.79, [
    { x0: -1.44, x1: -0.72, y0: 0.57, y1: 1.35 },
    { x0: -0.37, x1: 0.29, y0: 0.59, y1: 1.33 },
    { x0: 0.65, x1: 1.27, y0: 0.16, y1: 1.42 },
  ]);
  addPiercedWallX(1.765, -1.32, 1.32, 0.16, 1.79, [
    { z0: -1.01, z1: -0.27, y0: 0.57, y1: 1.35 },
    { z0: 0.29, z1: 1.03, y0: 0.57, y1: 1.35 },
  ]);
  addPiercedWallX(-1.765, -1.32, 1.32, 0.16, 1.79, [
    { z0: -0.88, z1: -0.32, y0: 0.58, y1: 1.54 },
    { z0: 0.28, z1: 1.00, y0: 0.57, y1: 1.35 },
  ]);

  // Crisp corner pilasters & upper architectural cornice band under parapet
  const corners = [[-1.79, -1.38], [1.79, -1.38], [-1.79, 1.38], [1.79, 1.38]];
  corners.forEach(([px, pz]) => {
    addBox(px, 0.96, pz, 0.16, 1.74, 0.16, '#E2C39C', { mat: 3 });
  });
  addBox(0, 1.79, 0, 3.80, 0.08, 2.98, '#D7B992', { mat: 4 }); // projecting roof slab drip cornice

  // Deep Recessed Front Entrance Portico (+Z)
  addBox(0, 0.78, 1.315, 0.72, 1.28, 0.04, '#5A321E', { mat: 0 }); // dark walnut recessed double door
  addBox(-0.04, 0.78, 1.345, 0.02, 0.14, 0.02, '#D9A74A', { mat: 6 }); // brass door pulls
  addBox(0.04, 0.78, 1.345, 0.02, 0.14, 0.02, '#D9A74A', { mat: 6 });
  // Portico deep alcove walls, flanking columns & carved jaali header
  addBox(-0.46, 0.82, 1.48, 0.18, 1.44, 0.28, '#E4C59E', { mat: 3 });
  addBox(0.46, 0.82, 1.48, 0.18, 1.44, 0.28, '#E4C59E', { mat: 3 });
  addBox(0, 1.54, 1.50, 1.18, 0.12, 0.38, '#D8BA92', { mat: 4 }); // portico slab overhang
  addBox(0, 1.69, 1.45, 0.92, 0.20, 0.07, '#E5C6A0', { frontMat: 2, backMat: 2, mat: 3 }); // jaali screen
  // Warm sconce lanterns beside entry door
  addBox(-0.46, 1.06, 1.63, 0.055, 0.09, 0.055, '#FFD166', { mat: 7 });
  addBox(0.46, 1.06, 1.63, 0.055, 0.09, 0.055, '#FFD166', { mat: 7 });

  // Deep Recessed Windows across ALL 4 Facades (outer reveal edge flush at +-1.41 / +-1.82)
  // Front (+Z)
  addWindow(-1.14, 0.96, 1.41, 0.72, 0.78, 'front');
  addWindow(1.14, 0.96, 1.41, 0.72, 0.78, 'front');
  // Right (+X)
  addWindow(1.82, 0.96, 0.66, 0.74, 0.78, 'right');
  addWindow(1.82, 0.96, -0.64, 0.74, 0.78, 'right');
  // Back (-Z) with rear shading overhang (chajja) & rear patio door
  addBox(0.96, 0.78, -1.315, 0.62, 1.28, 0.04, '#4E2C1A', { mat: 0 });
  addBox(0.96, 1.44, -1.50, 0.82, 0.06, 0.24, '#D6B78E', { mat: 4 });
  addWindow(-1.08, 0.96, -1.41, 0.72, 0.78, 'back');
  addWindow(-0.04, 0.96, -1.41, 0.66, 0.74, 'back');
  // Left (-X)
  addWindow(-1.82, 1.06, -0.60, 0.56, 0.96, 'left');
  addWindow(-1.82, 0.96, 0.64, 0.72, 0.78, 'left');

  // 3. Textured Concrete Flat Roof Slab & Low Architectural Parapet Edges
  addBox(0, 1.84, 0, 3.68, 0.05, 2.86, '#C8BCB0', { mat: 4 }); // weathered concrete screed deck
  // Low parapet (height 0.18 -> top coping at y = 2.04) so 40-deg view sees solar faces cleanly
  const parapetH = 0.16;
  const parapetY = 1.84 + 0.025 + parapetH / 2;
  const copingY = parapetY + parapetH / 2 + 0.02;
  addBox(0, parapetY, 1.38, 3.74, parapetH, 0.11, '#E7CAA4', { mat: 3 });
  addBox(0, copingY, 1.38, 3.80, 0.045, 0.15, '#D2B38C', { mat: 4 });
  addBox(0, parapetY, -1.38, 3.74, parapetH, 0.11, '#E7CAA4', { mat: 3 });
  addBox(0, copingY, -1.38, 3.80, 0.045, 0.15, '#D2B38C', { mat: 4 });
  addBox(-1.82, parapetY, 0, 0.11, parapetH, 2.74, '#E7CAA4', { mat: 3 });
  addBox(-1.82, copingY, 0, 0.15, 0.045, 2.78, '#D2B38C', { mat: 4 });
  addBox(1.82, parapetY, 0, 0.11, parapetH, 2.74, '#E7CAA4', { mat: 3 });
  addBox(1.82, copingY, 0, 0.15, 0.045, 2.78, '#D2B38C', { mat: 4 });

  // 4. Rooftop Stair Enclosure (Mumty) neatly positioned at Back-Left (-X, -Z) clear of array
  addBox(-1.08, 2.20, -0.92, 1.00, 0.68, 0.80, '#E5C6A0', { mat: 3 });
  addBox(-1.08, 2.56, -0.92, 1.12, 0.07, 0.92, '#D3B58E', { mat: 4 }); // overhanging mumty slab
  addBox(-1.08, 2.18, -0.515, 0.40, 0.58, 0.04, '#5A321E', { mat: 0 }); // roof door facing array
  addBox(-0.80, 2.28, -0.50, 0.045, 0.065, 0.045, '#FFD166', { mat: 7 }); // warm roof sconce
  addBox(-1.08, 2.24, -1.325, 0.36, 0.32, 0.03, '#2A333E', { mat: 6 });
  addBox(-1.08, 2.24, -1.335, 0.30, 0.26, 0.02, '#233F5E', { mat: 5 });
  addBox(-1.08, 2.07, -1.345, 0.42, 0.04, 0.07, '#CDB28E', { mat: 4 });

  // 5. Molded Ribbed Cylindrical Water Tank at Back-Right (+X, -Z) clear of array
  addBox(1.06, 1.90, -0.92, 0.14, 0.09, 0.62, '#A7B0BC', { mat: 4 });
  addBox(1.34, 1.90, -0.92, 0.14, 0.09, 0.62, '#A7B0BC', { mat: 4 });
  addBox(1.20, 1.955, -0.92, 0.62, 0.03, 0.66, '#BCC5D0', { mat: 4 });
  // Lathe profile with 6 crisp horizontal molded stiffening ribs + domed top + manhole lid
  addLathe(1.20, 1.97, -0.92, [
    [0.00, 0.28],
    [0.06, 0.28],
    [0.08, 0.298], [0.10, 0.28],
    [0.16, 0.28],
    [0.18, 0.298], [0.20, 0.28],
    [0.26, 0.28],
    [0.28, 0.298], [0.30, 0.28],
    [0.36, 0.28],
    [0.38, 0.298], [0.40, 0.28],
    [0.46, 0.28],
    [0.48, 0.298], [0.50, 0.28],
    [0.55, 0.275],
    [0.59, 0.22],
    [0.61, 0.14],
    [0.64, 0.14],
    [0.65, 0.125],
  ], 22, '#E2E9F2', 0);
  // Dark gray hatch trim + PVC outlet pipe down to roof
  addLathe(1.20, 2.61, -0.92, [[0, 0.145], [0.025, 0.145]], 18, '#6D7B8D', 6);
  addLathe(0.86, 1.87, -0.92, [[0, 0.022], [0.18, 0.022]], 8, '#95A2B3', 6);

  // 6. Hero Solar Array: 2 rows x 4 columns = 8 Individual Tilted Framed Panels on Anchored Racks
  // Distinct spacing between all columns (0.76 pitch vs 0.65 frame = 0.11 m clear gap) & rows (0.64 pitch)
  const panelTilt = 0.42; // ~24 deg facing Front (+Z) so elevated camera sees full blue faces cleanly
  const rackRows = [
    { z: 0.72, baseY: 2.09 },
    { z: 0.02, baseY: 2.13 },
  ];
  const panelColsX = [-1.14, -0.38, 0.38, 1.14];

  rackRows.forEach((row) => {
    // Anchored galvanized steel roof rails, rear elevated struts & concrete/metal anchor pads
    addBox(0, 1.88, row.z + 0.19, 2.86, 0.025, 0.03, '#9BA8B8', { mat: 6 }); // front lower rail
    addBox(0, 1.90, row.z - 0.19, 2.86, 0.025, 0.03, '#9BA8B8', { mat: 6 }); // rear rail
    panelColsX.forEach((px) => {
      // Baseplates anchored to roof slab
      addBox(px, 1.875, row.z + 0.19, 0.09, 0.02, 0.09, '#798594', { mat: 6 });
      addBox(px, 1.875, row.z - 0.19, 0.09, 0.02, 0.09, '#798594', { mat: 6 });
      // Upright galvanized mounting struts supporting tilted rail
      addBox(px - 0.18, 1.95, row.z + 0.19, 0.03, 0.15, 0.03, '#A8B4C4', { mat: 6 });
      addBox(px + 0.18, 1.95, row.z + 0.19, 0.03, 0.15, 0.03, '#A8B4C4', { mat: 6 });
      addBox(px - 0.18, 2.05, row.z - 0.19, 0.03, 0.36, 0.03, '#98A6B8', { mat: 6 });
      addBox(px + 0.18, 2.05, row.z - 0.19, 0.03, 0.36, 0.03, '#98A6B8', { mat: 6 });

      const pivot = [px, row.baseY, row.z];
      // Tilted aluminum purlin sub-rails under module
      addBox(px - 0.18, row.baseY - 0.02, row.z, 0.03, 0.03, 0.50, '#9EABB9', { tiltX: panelTilt, pivot, mat: 6 });
      addBox(px + 0.18, row.baseY - 0.02, row.z, 0.03, 0.03, 0.50, '#9EABB9', { tiltX: panelTilt, pivot, mat: 6 });

      // Slim brushed-aluminum perimeter tray & bright frame rim (clear gap from neighbor)
      addBox(px, row.baseY, row.z, 0.65, 0.032, 0.53, '#D3DCE6', { tiltX: panelTilt, pivot, mat: 6 });
      // Deep PV blue cell glass face with crisp 512x512 busbar & silver grid texture
      addBox(px, row.baseY + 0.012, row.z, 0.61, 0.018, 0.49, '#17467A', { tiltX: panelTilt, pivot, topMat: 1, mat: 6 });
    });
  });

  // 7. Terracotta entrance planters + Organic corner trees + Rounded flowering shrubs
  [-0.68, 0.68].forEach((px, idx) => {
    addLathe(px, 0.045, 1.62, [
      [0.00, 0.085],
      [0.14, 0.115],
      [0.16, 0.122],
      [0.18, 0.118],
    ], 12, '#B65A3B', 0);
    addBush(px, 0.18, 1.62, 0.52, false, 1.5 + idx * 3.0);
  });

  addTree(-2.14, 0.045, 1.24, 1.04, 1.1);
  addTree(2.14, 0.045, -1.12, 0.94, 4.7);

  addBush(2.12, 0.045, 1.26, 0.92, true, 2.1);
  addBush(2.14, 0.045, 0.25, 0.78, true, 3.4);
  addBush(-2.14, 0.045, -1.04, 0.84, false, 5.2);
  addBush(0.45, 0.045, -1.78, 0.85, true, 6.8);
  addBush(-1.26, 0.045, -1.78, 0.78, false, 8.1);

  // --- Upload Buffers ---
  const posBuf = gl.createBuffer();
  gl.bindBuffer(gl.ARRAY_BUFFER, posBuf);
  gl.bufferData(gl.ARRAY_BUFFER, new Float32Array(positions), gl.STATIC_DRAW);

  const normBuf = gl.createBuffer();
  gl.bindBuffer(gl.ARRAY_BUFFER, normBuf);
  gl.bufferData(gl.ARRAY_BUFFER, new Float32Array(normals), gl.STATIC_DRAW);

  const colBuf = gl.createBuffer();
  gl.bindBuffer(gl.ARRAY_BUFFER, colBuf);
  gl.bufferData(gl.ARRAY_BUFFER, new Float32Array(colors), gl.STATIC_DRAW);

  const uvBuf = gl.createBuffer();
  gl.bindBuffer(gl.ARRAY_BUFFER, uvBuf);
  gl.bufferData(gl.ARRAY_BUFFER, new Float32Array(uvs), gl.STATIC_DRAW);

  const matBuf = gl.createBuffer();
  gl.bindBuffer(gl.ARRAY_BUFFER, matBuf);
  gl.bufferData(gl.ARRAY_BUFFER, new Float32Array(mats), gl.STATIC_DRAW);

  const idxBuf = gl.createBuffer();
  gl.bindBuffer(gl.ELEMENT_ARRAY_BUFFER, idxBuf);
  gl.bufferData(gl.ELEMENT_ARRAY_BUFFER, new Uint16Array(indices), gl.STATIC_DRAW);

  const loc = {
    aPos: gl.getAttribLocation(prog, 'aPos'),
    aNorm: gl.getAttribLocation(prog, 'aNorm'),
    aColor: gl.getAttribLocation(prog, 'aColor'),
    aUv: gl.getAttribLocation(prog, 'aUv'),
    aMat: gl.getAttribLocation(prog, 'aMat'),
    uProj: gl.getUniformLocation(prog, 'uProj'),
    uView: gl.getUniformLocation(prog, 'uView'),
    uModel: gl.getUniformLocation(prog, 'uModel'),
    uNormMat: gl.getUniformLocation(prog, 'uNormMat'),
    uLightVP: gl.getUniformLocation(prog, 'uLightVP'),
    uSolarTex: gl.getUniformLocation(prog, 'uSolarTex'),
    uJaaliTex: gl.getUniformLocation(prog, 'uJaaliTex'),
    uPlasterTex: gl.getUniformLocation(prog, 'uPlasterTex'),
    uConcreteTex: gl.getUniformLocation(prog, 'uConcreteTex'),
    uShadowMap: gl.getUniformLocation(prog, 'uShadowMap'),
    uCamPos: gl.getUniformLocation(prog, 'uCamPos'),
    uSunDir: gl.getUniformLocation(prog, 'uSunDir'),
    uHasShadow: gl.getUniformLocation(prog, 'uHasShadow'),
  };

  const sLoc = shadowProg ? {
    aPos: gl.getAttribLocation(shadowProg, 'aPos'),
    uLightVP: gl.getUniformLocation(shadowProg, 'uLightVP'),
    uModel: gl.getUniformLocation(shadowProg, 'uModel'),
  } : null;

  // --- Minimal Matrix Helpers ---
  function mat4Mul(a, b) {
    const out = new Float32Array(16);
    for (let col = 0; col < 4; col++) {
      for (let row = 0; row < 4; row++) {
        out[col * 4 + row] =
          a[0 * 4 + row] * b[col * 4 + 0] +
          a[1 * 4 + row] * b[col * 4 + 1] +
          a[2 * 4 + row] * b[col * 4 + 2] +
          a[3 * 4 + row] * b[col * 4 + 3];
      }
    }
    return out;
  }

  function mat4Perspective(fovRad, aspect, near, far) {
    const f = 1.0 / Math.tan(fovRad / 2);
    const nf = 1 / (near - far);
    return new Float32Array([
      f / aspect, 0, 0, 0,
      0, f, 0, 0,
      0, 0, (far + near) * nf, -1,
      0, 0, (2 * far * near) * nf, 0,
    ]);
  }

  function mat4Ortho(left, right, bottom, top, near, far) {
    const lr = 1 / (left - right);
    const bt = 1 / (bottom - top);
    const nf = 1 / (near - far);
    return new Float32Array([
      -2 * lr, 0, 0, 0,
      0, -2 * bt, 0, 0,
      0, 0, 2 * nf, 0,
      (left + right) * lr, (top + bottom) * bt, (far + near) * nf, 1,
    ]);
  }

  function mat4LookAt(eye, center, up) {
    let zx = eye[0] - center[0];
    let zy = eye[1] - center[1];
    let zz = eye[2] - center[2];
    let len = Math.hypot(zx, zy, zz);
    zx /= len; zy /= len; zz /= len;

    let xx = up[1] * zz - up[2] * zy;
    let xy = up[2] * zx - up[0] * zz;
    let xz = up[0] * zy - up[1] * zx;
    len = Math.hypot(xx, xy, xz);
    xx /= len; xy /= len; xz /= len;

    const yx = zy * xz - zz * xy;
    const yy = zz * xx - zx * xz;
    const yz = zx * xy - zy * xx;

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

  function mat4RotateY(rad) {
    const c = Math.cos(rad);
    const s = Math.sin(rad);
    return new Float32Array([
      c, 0, -s, 0,
      0, 1, 0, 0,
      s, 0, c, 0,
      0, 0, 0, 1,
    ]);
  }

  function mat3RotateY(rad) {
    const c = Math.cos(rad);
    const s = Math.sin(rad);
    return new Float32Array([
      c, 0, -s,
      0, 1, 0,
      s, 0, c,
    ]);
  }

  // --- Camera & Fixed Daylight Setup (~39.5 deg elevation looking cleanly onto solar roof) ---
  const TARGET_PT = [0, 1.15, 0];
  const CAM_POS = [0, 7.25, 7.38]; // atan2(6.10, 7.38) = 39.6 degrees above horizontal
  const VIEW_MAT = mat4LookAt(CAM_POS, TARGET_PT, [0, 1, 0]);
  let projMat = mat4Perspective((30.5 * Math.PI) / 180, 16 / 11, 0.1, 60);

  // Fixed world-space daylight direction (cast across roof as house rotates)
  const SUN_POS = [6.2, 9.8, 5.4];
  const SUN_LEN = Math.hypot(SUN_POS[0], SUN_POS[1] - 1.15, SUN_POS[2]);
  const SUN_DIR = [SUN_POS[0] / SUN_LEN, (SUN_POS[1] - 1.15) / SUN_LEN, SUN_POS[2] / SUN_LEN];
  const LIGHT_VP = mat4Mul(
    mat4Ortho(-4.4, 4.4, -4.0, 4.0, 2.0, 24.0),
    mat4LookAt(SUN_POS, TARGET_PT, [0, 1, 0])
  );

  const reducedMotionQuery = window.matchMedia
    ? window.matchMedia('(prefers-reduced-motion: reduce)')
    : null;

  let currentAngle = START_ANGLE;
  let manualPaused = reducedMotionQuery ? reducedMotionQuery.matches : false;
  let tabHiddenPaused = document.hidden;
  let offscreenPaused = false;
  let rafId = 0;
  let lastFrameTime = 0;

  function resizeCanvas() {
    const dpr = Math.min(window.devicePixelRatio || 1, 2);
    const rect = stage.getBoundingClientRect();
    const w = Math.max(240, Math.round(rect.width * dpr));
    const h = Math.max(160, Math.round(rect.height * dpr));
    if (canvas.width !== w || canvas.height !== h) {
      canvas.width = w;
      canvas.height = h;
      projMat = mat4Perspective((30.5 * Math.PI) / 180, w / h, 0.1, 60);
    }
    return [w, h];
  }

  function bindAttribute(buf, attrLoc, size) {
    if (attrLoc < 0) return;
    gl.bindBuffer(gl.ARRAY_BUFFER, buf);
    gl.enableVertexAttribArray(attrLoc);
    gl.vertexAttribPointer(attrLoc, size, gl.FLOAT, false, 0, 0);
  }

  function renderFrame() {
    const [cw, ch] = resizeCanvas();
    const modelMat = mat4RotateY(currentAngle);
    const normMat = mat3RotateY(currentAngle);

    // 1. Shadow Depth Pass
    if (shadowFbo && shadowProg && sLoc) {
      gl.bindFramebuffer(gl.FRAMEBUFFER, shadowFbo);
      gl.viewport(0, 0, SHADOW_SIZE, SHADOW_SIZE);
      gl.enable(gl.DEPTH_TEST);
      gl.clearColor(1, 1, 1, 1);
      gl.clear(gl.COLOR_BUFFER_BIT | gl.DEPTH_BUFFER_BIT);
      gl.useProgram(shadowProg);
      bindAttribute(posBuf, sLoc.aPos, 3);
      gl.bindBuffer(gl.ELEMENT_ARRAY_BUFFER, idxBuf);
      gl.uniformMatrix4fv(sLoc.uLightVP, false, LIGHT_VP);
      gl.uniformMatrix4fv(sLoc.uModel, false, modelMat);
      gl.drawElements(gl.TRIANGLES, indices.length, gl.UNSIGNED_SHORT, 0);
      gl.bindFramebuffer(gl.FRAMEBUFFER, null);
    }

    // 2. Main Camera Pass
    gl.viewport(0, 0, cw, ch);
    gl.enable(gl.DEPTH_TEST);
    gl.clearColor(0, 0, 0, 0);
    gl.clear(gl.COLOR_BUFFER_BIT | gl.DEPTH_BUFFER_BIT);

    gl.useProgram(prog);
    bindAttribute(posBuf, loc.aPos, 3);
    bindAttribute(normBuf, loc.aNorm, 3);
    bindAttribute(colBuf, loc.aColor, 3);
    bindAttribute(uvBuf, loc.aUv, 2);
    bindAttribute(matBuf, loc.aMat, 1);
    gl.bindBuffer(gl.ELEMENT_ARRAY_BUFFER, idxBuf);

    gl.uniformMatrix4fv(loc.uProj, false, projMat);
    gl.uniformMatrix4fv(loc.uView, false, VIEW_MAT);
    gl.uniformMatrix4fv(loc.uModel, false, modelMat);
    gl.uniformMatrix3fv(loc.uNormMat, false, normMat);
    gl.uniformMatrix4fv(loc.uLightVP, false, LIGHT_VP);
    gl.uniform3fv(loc.uCamPos, new Float32Array(CAM_POS));
    gl.uniform3fv(loc.uSunDir, new Float32Array(SUN_DIR));
    gl.uniform1f(loc.uHasShadow, shadowFbo ? 1.0 : 0.0);

    gl.activeTexture(gl.TEXTURE0);
    gl.bindTexture(gl.TEXTURE_2D, solarTex);
    gl.uniform1i(loc.uSolarTex, 0);

    gl.activeTexture(gl.TEXTURE1);
    gl.bindTexture(gl.TEXTURE_2D, jaaliTex);
    gl.uniform1i(loc.uJaaliTex, 1);

    gl.activeTexture(gl.TEXTURE2);
    gl.bindTexture(gl.TEXTURE_2D, plasterTex);
    gl.uniform1i(loc.uPlasterTex, 2);

    gl.activeTexture(gl.TEXTURE3);
    gl.bindTexture(gl.TEXTURE_2D, concreteTex);
    gl.uniform1i(loc.uConcreteTex, 3);

    if (shadowTex) {
      gl.activeTexture(gl.TEXTURE4);
      gl.bindTexture(gl.TEXTURE_2D, shadowTex);
      gl.uniform1i(loc.uShadowMap, 4);
    }

    gl.drawElements(gl.TRIANGLES, indices.length, gl.UNSIGNED_SHORT, 0);
    stage.dataset.angleDeg = String(Math.round((((currentAngle - START_ANGLE) * 180 / Math.PI) % 360 + 360) % 360));
  }

  function updateControlUi() {
    if (!toggleBtn || !statusLabel || !statusIcon) return;
    toggleBtn.setAttribute('aria-pressed', manualPaused ? 'true' : 'false');
    if (manualPaused) {
      statusLabel.textContent = 'Resume rotation';
      statusIcon.innerHTML = '<polygon points="6,4 18,12 6,20" fill="currentColor"/>';
    } else {
      statusLabel.textContent = 'Pause rotation';
      statusIcon.innerHTML = '<rect x="6" y="4" width="4" height="16" fill="currentColor"/><rect x="14" y="4" width="4" height="16" fill="currentColor"/>';
    }
    stage.dataset.paused = manualPaused ? 'true' : 'false';
  }

  function shouldAnimate() {
    return !manualPaused && !tabHiddenPaused && !offscreenPaused;
  }

  function stopLoop() {
    if (rafId !== 0) {
      cancelAnimationFrame(rafId);
      rafId = 0;
    }
    lastFrameTime = 0;
  }

  function tick(now) {
    if (!shouldAnimate()) {
      rafId = 0;
      return;
    }
    if (lastFrameTime > 0) {
      const deltaMs = Math.min(80, Math.max(0, now - lastFrameTime));
      currentAngle = (currentAngle + (deltaMs / CYCLE_MS) * TWO_PI) % TWO_PI;
    }
    lastFrameTime = now;
    renderFrame();
    rafId = requestAnimationFrame(tick);
  }

  function syncLoop() {
    updateControlUi();
    if (shouldAnimate()) {
      if (rafId === 0) {
        lastFrameTime = 0;
        rafId = requestAnimationFrame(tick);
      }
    } else {
      stopLoop();
      renderFrame();
    }
  }

  // Expose canvas cleanly & hide static SVG fallback
  canvas.hidden = false;
  if (fallback) {
    fallback.hidden = true;
    fallback.classList.add('d-none');
  }
  stage.dataset.mode = 'webgl';

  if (toggleBtn) {
    toggleBtn.addEventListener('click', function () {
      manualPaused = !manualPaused;
      syncLoop();
    });
  }

  document.addEventListener('visibilitychange', function () {
    tabHiddenPaused = document.hidden;
    syncLoop();
  });

  if (typeof IntersectionObserver !== 'undefined') {
    const observer = new IntersectionObserver(function (entries) {
      if (entries[0]) {
        offscreenPaused = !entries[0].isIntersecting;
        syncLoop();
      }
    }, { threshold: 0.05 });
    observer.observe(stage);
  }

  if (reducedMotionQuery && typeof reducedMotionQuery.addEventListener === 'function') {
    reducedMotionQuery.addEventListener('change', function (e) {
      manualPaused = e.matches;
      syncLoop();
    });
  }

  window.addEventListener('resize', function () {
    renderFrame();
  });

  window.__SOLAAR_HOUSE_3D__ = {
    getState: function () {
      return {
        mode: stage.dataset.mode,
        angleRad: currentAngle,
        cycleMs: CYCLE_MS,
        manualPaused: manualPaused,
        tabHiddenPaused: tabHiddenPaused,
        offscreenPaused: offscreenPaused,
      };
    },
    setAngleDeg: function (deg) {
      currentAngle = START_ANGLE + ((Number(deg) || 0) * Math.PI) / 180;
      renderFrame();
    },
  };

  renderFrame();
  syncLoop();
})();
