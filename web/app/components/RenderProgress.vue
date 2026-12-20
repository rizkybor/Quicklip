<script setup lang="ts">
/**
 * Animasi proses render: cincin progres (persentase asli dari worker), strip film yang bergerak,
 * dan garis pindai. progress = null → belum mulai (antre): cincin berputar tanpa angka.
 */
const props = withDefaults(defineProps<{ progress?: number | null; label: string; sub?: string; size?: 'md' | 'sm' }>(), { progress: null, size: 'md' })
const R = 44
const C = 2 * Math.PI * R
const pct = computed(() => props.progress == null ? null : Math.max(0, Math.min(100, Math.round(props.progress))))
const dash = computed(() => C * (1 - (pct.value ?? 22) / 100))
</script>

<template>
  <div class="rp flex flex-col items-center gap-3 text-center" :data-size="size" role="status" aria-live="polite">
    <div class="rp-ring relative" :class="pct == null ? 'rp-spin' : ''">
      <svg viewBox="0 0 100 100" class="size-full -rotate-90" aria-hidden="true">
        <defs>
          <linearGradient id="rp-grad" x1="0" y1="0" x2="1" y2="1">
            <stop offset="0%" stop-color="var(--accent)" /><stop offset="100%" stop-color="#6EE7B7" />
          </linearGradient>
        </defs>
        <circle cx="50" cy="50" :r="R" fill="none" stroke="currentColor" stroke-width="6" class="text-line" />
        <circle cx="50" cy="50" :r="R" fill="none" stroke="url(#rp-grad)" stroke-width="6" stroke-linecap="round"
          :stroke-dasharray="C" :stroke-dashoffset="dash" class="rp-arc" />
      </svg>
      <!-- strip film di tengah cincin: frame bergeser + garis pindai -->
      <div class="rp-film absolute inset-[22%] rounded-md overflow-hidden bg-ink-950 border border-line" aria-hidden="true">
        <div class="rp-frames">
          <span v-for="n in 8" :key="n" class="rp-frame" :style="{ opacity: 0.35 + (n % 3) * 0.2 }" />
        </div>
        <span class="rp-scan" />
        <span class="absolute inset-0 grid place-items-center mono font-semibold text-white rp-num">{{ pct == null ? '' : `${pct}%` }}</span>
      </div>
    </div>
    <div class="flex flex-col gap-0.5">
      <p class="font-semibold text-[14px] leading-5">{{ label }}<span class="rp-dots" aria-hidden="true"><i>.</i><i>.</i><i>.</i></span></p>
      <p v-if="sub" class="hint text-xs">{{ sub }}</p>
    </div>
  </div>
</template>

<style scoped>
.rp-ring { width: 112px; height: 112px; }
.rp[data-size="sm"] .rp-ring { width: 72px; height: 72px; }
.rp-num { font-size: 15px; text-shadow: 0 1px 2px rgb(0 0 0 / .6); }
.rp[data-size="sm"] .rp-num { font-size: 11px; }
.rp-arc { transition: stroke-dashoffset .6s cubic-bezier(.2, .8, .2, 1); filter: drop-shadow(0 0 4px rgb(200 245 66 / .45)); }
.rp-spin svg { animation: rp-rotate 1.1s linear infinite; }
@keyframes rp-rotate { to { transform: rotate(270deg); } }
.rp-spin svg { transform-origin: 50% 50%; }

.rp-frames { position: absolute; inset: 0; display: flex; gap: 3px; padding: 18% 0; width: 200%; animation: rp-film 1.6s linear infinite; }
.rp-frame { flex: 1; border-radius: 2px; background: linear-gradient(160deg, #3b4658, #1d2a1a); }
@keyframes rp-film { to { transform: translateX(-50%); } }
.rp-scan { position: absolute; left: 0; right: 0; height: 30%; top: -30%;
  background: linear-gradient(180deg, transparent, rgb(200 245 66 / .35), transparent); animation: rp-scan 1.4s ease-in-out infinite; }
@keyframes rp-scan { to { top: 100%; } }

.rp-dots i { font-style: normal; animation: rp-dot 1.2s infinite; opacity: 0; }
.rp-dots i:nth-child(2) { animation-delay: .2s; }
.rp-dots i:nth-child(3) { animation-delay: .4s; }
@keyframes rp-dot { 30%, 60% { opacity: 1; } }

@media (prefers-reduced-motion: reduce) {
  .rp-frames, .rp-scan, .rp-spin svg, .rp-dots i { animation: none; }
  .rp-dots i { opacity: 1; }
}
</style>
