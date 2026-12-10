<script setup>
import { computed, onBeforeUnmount, onMounted, ref } from 'vue';
import { cn } from '@/utils/cn';

const props = defineProps({
  colors: {
    type: Array,
    default: () => ['#FBFCF4', '#FFF8CC', '#FFE96B', '#EAF7D3', '#C5E87C', '#8FCB4A'],
  },
  grain: {
    type: Number,
    default: 0.16,
  },
  speed: {
    type: Number,
    default: 0.32,
  },
  class: {
    type: String,
    default: '',
  },
});

const canvasRef = ref(null);
const fallbackActive = ref(false);

let gl = null;
let program = null;
let buffer = null;
let rafId = null;
let observer = null;
let isVisible = true;
let startTime = 0;

function hexToVec3(hex) {
  const clean = String(hex).replace('#', '');
  const full = clean.length === 3
    ? clean.split('').map((c) => c + c).join('')
    : clean.padEnd(6, '0');
  const num = parseInt(full.slice(0, 6), 16);
  return [
    ((num >> 16) & 255) / 255,
    ((num >> 8) & 255) / 255,
    (num & 255) / 255,
  ];
}

const fallbackStyle = computed(() => {
  const [c0, c1, c2, c3, c4] = props.colors;
  return {
    backgroundColor: c0 || '#FBFCF4',
    backgroundImage: [
      `radial-gradient(62% 58% at 15% 18%, ${c2 || '#FFE96B'}88 0%, transparent 72%)`,
      `radial-gradient(58% 62% at 85% 24%, ${c4 || '#C5E87C'}99 0%, transparent 74%)`,
      `radial-gradient(70% 60% at 52% 88%, ${c1 || '#FFF8CC'}aa 0%, transparent 75%)`,
      `radial-gradient(55% 55% at 72% 72%, ${c3 || '#EAF7D3'}99 0%, transparent 70%)`,
    ].join(', '),
  };
});

const VERTEX_SHADER = `
attribute vec2 a_position;
varying vec2 v_uv;
void main() {
  v_uv = a_position * 0.5 + 0.5;
  gl_Position = vec4(a_position, 0.0, 1.0);
}
`;

const FRAGMENT_SHADER = `
#ifdef GL_FRAGMENT_PRECISION_HIGH
precision highp float;
#else
precision mediump float;
#endif

varying vec2 v_uv;
uniform float u_time;
uniform vec2 u_resolution;
uniform float u_grain;
uniform vec3 u_c0;
uniform vec3 u_c1;
uniform vec3 u_c2;
uniform vec3 u_c3;
uniform vec3 u_c4;
uniform vec3 u_c5;

float hash12(vec2 p) {
  vec3 p3 = fract(vec3(p.xyx) * 0.1031);
  p3 += dot(p3, p3.yzx + 33.33);
  return fract((p3.x + p3.y) * p3.z);
}

float triangularNoise(vec2 px, float seed) {
  float a = hash12(px + seed);
  float b = hash12(px + seed * 1.37 + 19.19);
  return (a + b) - 1.0;
}

void main() {
  float aspect = u_resolution.x / max(u_resolution.y, 1.0);
  vec2 uv = v_uv;
  vec2 p = vec2((uv.x - 0.5) * aspect, uv.y - 0.5);

  float t = u_time;
  vec2 p1 = vec2(-0.38 * aspect + sin(t * 0.7) * 0.14, 0.24 + cos(t * 0.6) * 0.12);
  vec2 p2 = vec2(0.36 * aspect + cos(t * 0.55) * 0.16, 0.18 + sin(t * 0.75) * 0.14);
  vec2 p3 = vec2(0.05 * aspect + sin(t * 0.5 + 1.2) * 0.22, -0.26 + cos(t * 0.65) * 0.10);
  vec2 p4 = vec2(0.42 * aspect + cos(t * 0.45) * 0.12, -0.22 + sin(t * 0.5) * 0.12);

  float w0 = 0.55;
  float w1 = exp(-dot(p - p1, p - p1) * 1.75);
  float w2 = exp(-dot(p - p2, p - p2) * 1.65);
  float w3 = exp(-dot(p - p3, p - p3) * 1.90);
  float w4 = exp(-dot(p - p4, p - p4) * 2.10);

  vec3 col = (u_c0 * w0 + u_c2 * w1 + u_c4 * w2 + u_c1 * w3 + mix(u_c3, u_c5, 0.45) * w4)
    / (w0 + w1 + w2 + w3 + w4);

  // Film grain lembut dengan bobot midtone agar teks tetap kontras & nyaman dibaca
  float luma = dot(col, vec3(0.299, 0.587, 0.114));
  float midWeight = clamp(1.0 - abs(luma - 0.65) * 1.35, 0.25, 1.0);
  float grainVal = triangularNoise(gl_FragCoord.xy, fract(t * 0.15) * 12.0);
  col += grainVal * u_grain * 0.08 * midWeight;

  gl_FragColor = vec4(clamp(col, 0.0, 1.0), 1.0);
}
`;

function compileShader(context, type, source) {
  const shader = context.createShader(type);
  if (!shader) return null;
  context.shaderSource(shader, source);
  context.compileShader(shader);
  if (!context.getShaderParameter(shader, context.COMPILE_STATUS)) {
    context.deleteShader(shader);
    return null;
  }
  return shader;
}

function resizeCanvas() {
  const canvas = canvasRef.value;
  if (!canvas || !gl) return;
  const rect = canvas.getBoundingClientRect();
  const dpr = Math.min(window.devicePixelRatio || 1, 1.5);
  const w = Math.max(1, Math.floor(rect.width * dpr));
  const h = Math.max(1, Math.floor(rect.height * dpr));
  if (canvas.width !== w || canvas.height !== h) {
    canvas.width = w;
    canvas.height = h;
    gl.viewport(0, 0, w, h);
  }
}

function renderFrame(now) {
  if (!gl || !program || !canvasRef.value) return;
  resizeCanvas();

  const elapsed = ((now - startTime) / 1000) * props.speed;
  gl.uniform1f(gl.getUniformLocation(program, 'u_time'), elapsed);
  gl.uniform2f(gl.getUniformLocation(program, 'u_resolution'), canvasRef.value.width, canvasRef.value.height);
  gl.uniform1f(gl.getUniformLocation(program, 'u_grain'), props.grain);

  const palette = props.colors;
  for (let i = 0; i < 6; i += 1) {
    const rgb = hexToVec3(palette[i] ?? palette[palette.length - 1] ?? '#FBFCF4');
    gl.uniform3f(gl.getUniformLocation(program, `u_c${i}`), rgb[0], rgb[1], rgb[2]);
  }

  gl.drawArrays(gl.TRIANGLE_STRIP, 0, 4);
}

function loop(now) {
  if (isVisible) {
    renderFrame(now);
    rafId = window.requestAnimationFrame(loop);
  }
}

function initWebGL() {
  const canvas = canvasRef.value;
  if (!canvas) {
    fallbackActive.value = true;
    return;
  }

  const context = canvas.getContext('webgl', { alpha: false, antialias: false, powerPreference: 'low-power' });
  if (!context) {
    fallbackActive.value = true;
    return;
  }

  const vs = compileShader(context, context.VERTEX_SHADER, VERTEX_SHADER);
  const fs = compileShader(context, context.FRAGMENT_SHADER, FRAGMENT_SHADER);
  if (!vs || !fs) {
    fallbackActive.value = true;
    return;
  }

  const prog = context.createProgram();
  if (!prog) {
    fallbackActive.value = true;
    return;
  }
  context.attachShader(prog, vs);
  context.attachShader(prog, fs);
  context.linkProgram(prog);
  context.deleteShader(vs);
  context.deleteShader(fs);

  if (!context.getProgramParameter(prog, context.LINK_STATUS)) {
    context.deleteProgram(prog);
    fallbackActive.value = true;
    return;
  }

  gl = context;
  program = prog;
  gl.useProgram(program);

  buffer = gl.createBuffer();
  gl.bindBuffer(gl.ARRAY_BUFFER, buffer);
  gl.bufferData(gl.ARRAY_BUFFER, new Float32Array([-1, -1, 1, -1, -1, 1, 1, 1]), gl.STATIC_DRAW);

  const posLoc = gl.getAttribLocation(program, 'a_position');
  gl.enableVertexAttribArray(posLoc);
  gl.vertexAttribPointer(posLoc, 2, gl.FLOAT, false, 0, 0);

  startTime = performance.now();
  const reducedMotion = window.matchMedia?.('(prefers-reduced-motion: reduce)').matches;
  renderFrame(startTime);

  if (!reducedMotion) {
    rafId = window.requestAnimationFrame(loop);
  }
}

onMounted(() => {
  initWebGL();

  if (canvasRef.value && typeof IntersectionObserver !== 'undefined') {
    observer = new IntersectionObserver((entries) => {
      const visibleNow = Boolean(entries[0]?.isIntersecting);
      if (visibleNow && !isVisible && gl && !rafId) {
        const reducedMotion = window.matchMedia?.('(prefers-reduced-motion: reduce)').matches;
        isVisible = true;
        if (!reducedMotion) rafId = window.requestAnimationFrame(loop);
      } else if (!visibleNow) {
        isVisible = false;
        if (rafId) {
          window.cancelAnimationFrame(rafId);
          rafId = null;
        }
      }
    });
    observer.observe(canvasRef.value);
  }
});

onBeforeUnmount(() => {
  if (rafId) window.cancelAnimationFrame(rafId);
  if (observer) observer.disconnect();
  if (gl) {
    if (buffer) gl.deleteBuffer(buffer);
    if (program) gl.deleteProgram(program);
  }
});
</script>

<template>
  <div :class="cn('pointer-events-none select-none overflow-hidden', props.class)" aria-hidden="true">
    <div
      v-if="fallbackActive"
      class="h-full w-full"
      :style="fallbackStyle"
    />
    <canvas
      v-else
      ref="canvasRef"
      class="block h-full w-full"
    />
  </div>
</template>
