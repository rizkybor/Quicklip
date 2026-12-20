/**
 * Filter warna (video & thumbnail): perkiraan CSS untuk pratinjau di editor.
 * Hasil akhir dirender worker (ffmpeg untuk video, Pillow untuk thumbnail) dan bisa sedikit berbeda.
 */
export const COLOR_FILTER_CSS: Record<string, string> = {
  normal: '',
  vivid: 'saturate(1.4) contrast(1.12)',
  cinematic: 'contrast(1.12) saturate(.85) sepia(.18) hue-rotate(-12deg)',
  dramatic: 'contrast(1.35) saturate(.8) brightness(.85)',
  mono: 'grayscale(1) contrast(1.2)',
  glow: 'brightness(1.12) saturate(1.12) contrast(.95)',
  // Gaya gambar: CSS hanya perkiraan kasar (tanpa garis tepi); hasil asli muncul setelah preview dirender.
  manga: 'saturate(1.7) contrast(1.4)',
  anime: 'saturate(1.8) contrast(1.5) brightness(1.04)',
  action: 'saturate(1.3) contrast(1.45) sepia(.2)',
  sketch: 'grayscale(1) contrast(2.2) brightness(1.4)',
}

export function colorFilterCss(id?: string | null) {
  return COLOR_FILTER_CSS[id || 'normal'] || ''
}
