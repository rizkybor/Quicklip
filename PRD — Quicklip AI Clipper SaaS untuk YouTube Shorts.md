# PRD — Quicklip: AI Clipper SaaS untuk YouTube Shorts

Dec 20, 2026 · @Ajie · Status: Draft v0.2 (tambah Design System & Anti AI Slop)

## Ringkasan produk

Quicklip adalah SaaS yang mengubah video panjang (podcast, webinar, livestream, vlog) jadi beberapa YouTube Shorts vertikal 9:16 siap upload dalam hitungan menit, lengkap dengan auto-caption, auto-reframe ke wajah pembicara, dan publish langsung ke channel YouTube user.

- **Input:** upload file video atau paste link YouTube milik user sendiri.
- **Proses:** transkripsi → AI cari momen paling “viral-able” → potong 15–60 detik → reframe 9:16 → caption animasi.
- **Output:** clip MP4 1080×1920 + judul, deskripsi, hashtag hasil AI → download atau publish/schedule ke YouTube.
- **Model bisnis:** subscription bulanan berbasis kredit menit-proses, dengan free tier ber-watermark.

Visi: jadi “repurposing engine” nomor satu untuk kreator dan agensi berbahasa Indonesia, dengan kualitas caption dan deteksi momen yang paham konteks bahasa lokal.

## Problem, peluang & kompetitor

Motong 1 video 60 menit jadi 5–10 Shorts secara manual makan 2–4 jam editor; Quicklip menargetkan di bawah 10 menit dengan biaya per menit lebih murah dari pemain global.

**Problem user:**

- Editing manual lama: cari momen bagus, crop vertikal, bikin subtitle, export satu-satu.
- Tools global mahal untuk pasar Indonesia (harga USD) dan deteksi momen/caption bahasa Indonesia + campur Inggris (code-switching) sering meleset.
- Upload ke YouTube masih manual: judul, deskripsi, hashtag, jadwal.

**Lanskap kompetitor (per Nov 2026):**

| Tool | Positioning | Catatan |
| --- | --- | --- |
| [Opus Clip](https://www.heygen.com/blog/opus-pro-alternatives) | Market leader AI clipping, viral score | Starter $15/bln untuk 150 menit, Pro $29/bln untuk 300 menit; kredit 1 menit = 1 kredit |
| Vizard, Klap, Submagic | AI clip + caption untuk kreator | Fokus caption animasi & tier gratis |
| Choppity, Quso.ai | Clipping + scheduling/autopost | Jualan transparansi harga & native posting |
| Descript, Riverside | Editor/recording dengan fitur clip | Clipping bukan produk inti |

**Diferensiasi Quicklip:**

1. Harga rupiah + payment lokal (QRIS, VA, e-wallet via Midtrans/Xendit).
2. Model transkripsi & prompt highlight yang dituning untuk Bahasa Indonesia, Jawa/Sunda campuran, dan slang.
3. Workflow agensi: multi-channel, multi-workspace, approval klien.
4. Prompt-based clipping: “cariin momen pas bintang tamu bahas investasi”.

## Target user & persona

Tiga persona utama, dengan kreator solo sebagai beachhead MVP dan agensi sebagai sumber revenue terbesar.

| Persona | Profil | Kebutuhan utama | Plan target |
| --- | --- | --- | --- |
| Kreator solo | Podcaster/YouTuber 1K–100K subs, upload 1–4 video panjang/minggu | Shorts cepat, caption rapi, auto-publish | Free → Creator |
| Clipper profesional | Freelancer yang motong konten kreator lain (dengan izin/kontrak) untuk dibayar per clip | Volume tinggi, batch, multi-channel | Pro |
| Agensi / tim media | Kelola 5–50 channel klien | Workspace, role, brand kit per klien, approval, laporan | Agency |

**User story inti:**

- Sebagai kreator, gue mau paste link podcast 1 jam dan dapet 10 Shorts ber-caption dalam <10 menit.
- Sebagai clipper, gue mau proses 5 video sekaligus dan schedule hasilnya ke 3 channel berbeda.
- Sebagai agensi, gue mau klien approve clip sebelum dipublish ke channel mereka.

## Goals & success metrics

Target 6 bulan pasca-launch: 1.000 paying user dan MRR Rp150 juta, dengan median waktu proses di bawah 0,2× durasi video.

| Kategori | Metric | Target |
| --- | --- | --- |
| Bisnis | Paying users (bulan ke-6) | 1.000 |
| Bisnis | MRR (bulan ke-6) | Rp150 juta |
| Bisnis | Free → paid conversion | ≥ 4% |
| Bisnis | Churn bulanan | ≤ 7% |
| Produk | Clip yang di-download/publish ÷ clip yang digenerate | ≥ 35% |
| Produk | Time-to-first-clip (signup → clip pertama) | < 5 menit |
| Teknis | Waktu proses (video 60 menit) | < 12 menit p50, < 20 menit p95 |
| Teknis | Job success rate | ≥ 98% |
| Teknis | Word Error Rate transkripsi Bahasa Indonesia | < 12% |
| Unit economics | COGS per menit-proses | < Rp250 |
| Kualitas | Slop rate (clip dihapus/ditolak user ≤ 1 menit setelah dilihat) | ≤ 15% |
| Kualitas | Clip diedit user sebelum publish | ≥ 50% |

**Non-goals (v1):** editor timeline penuh ala Premiere, generate video dari nol (text-to-video), dan upload ke TikTok/Instagram (masuk fase 2).

## Scope fitur: MVP vs fase berikutnya

MVP fokus ke satu loop: input video → AI clip → edit ringan → publish ke YouTube Shorts; semua fitur lain ditunda sampai loop ini terbukti dipakai.

| Fitur | MVP (P0) | Fase 2 (P1) | Fase 3 (P2) |
| --- | --- | --- | --- |
| Input | Upload file (≤ 2 GB, ≤ 3 jam), link YouTube milik channel ter-connect | Google Drive, Dropbox, Zoom recording | Livestream auto-clip (VOD Twitch/YT Live) |
| AI highlight | Transkripsi + LLM scoring “viral score” 0–100, 5–20 clip/video | Prompt-based clipping, filter topik/keyword | Model scoring dilatih dari performa Shorts user |
| Reframe 9:16 | Face tracking 1 speaker, center crop fallback | Multi-speaker (split screen/active speaker) | Object/B-roll aware |
| Caption | Auto-caption ID/EN, 5 template animasi, edit teks, highlight keyword | Emoji otomatis, terjemahan caption | Voice dubbing |
| Editor | Trim start/end, ganti template, brand kit (font, warna, logo) | Hook text, progress bar, B-roll stock, musik | Timeline editor multi-track ringan |
| Metadata | AI judul, deskripsi, hashtag (#Shorts) | A/B judul, thumbnail frame picker | SEO keyword research |
| Publish | Download MP4, publish langsung & schedule ke YouTube | TikTok, IG Reels, FB Reels | Autopost rules (“tiap video baru → clip → jadwal”) |
| Akun & billing | Auth, plan, kredit menit, payment lokal, invoice | Team workspace, role, approval flow | White-label agensi, API publik |
| Analytics | Status job & riwayat clip | Views/likes Shorts via YouTube Analytics API | Insight clip mana yang perform |

## User flow

*Diagram: Satu loop inti: video panjang jadi Shorts yang tayang di YouTube (user flow MVP · 7 langkah, 1 keputusan)*

Kredit dicek sebelum job jalan supaya user tidak menunggu proses yang akhirnya gagal; render final 1080p baru dijalankan saat user klik download atau publish.

## Functional requirements

Setiap requirement punya ID supaya bisa dilacak ke ticket; semua di bawah ini scope MVP kecuali ditandai.

**FR-AUTH — Akun & workspace**

- FR-AUTH-01: Signup/login email + password dan Google OAuth.
- FR-AUTH-02: Setiap user punya 1 workspace default; plan Agency bisa bikin banyak workspace + invite member (role: owner, editor, viewer).
- FR-AUTH-03: Connect channel YouTube via OAuth 2.0 (scope `youtube.upload`, `youtube.readonly`); token refresh disimpan terenkripsi.

**FR-INGEST — Input video**

- FR-INGEST-01: Upload langsung ke object storage via presigned multipart URL (resumable), maks 2 GB / 3 jam.
- FR-INGEST-02: Import link YouTube publik dari channel mana pun (bukan siaran live, dalam batas durasi plan). Clip dari video milik orang lain selalu memuat kredit pemilik asli + link sumber di deskripsi; watermark sumber di video bisa dimatikan per clip.
- FR-INGEST-03: Validasi format (MP4, MOV, MKV, WebM), estimasi kredit ditampilkan sebelum proses dimulai.

**FR-AI — Analisis & highlight**

- FR-AI-01: Transkripsi word-level timestamp + speaker diarization.
- FR-AI-02: LLM membaca transkrip per segmen, mengembalikan kandidat clip (start, end, hook, alasan, viral score 0–100) dalam JSON terstruktur.
- FR-AI-03: Snap boundary clip ke akhir kalimat/jeda (silence detection) supaya tidak kepotong di tengah kata.
- FR-AI-04: User bisa set durasi target (15–30, 30–60, 60–90 detik) dan jumlah clip maksimal.

**FR-RENDER — Reframe & caption**

- FR-RENDER-01: Face detection per frame (sampling 2–5 fps) + smoothing untuk crop 9:16 yang tidak goyang.
- FR-RENDER-02: Burn-in caption animasi (word-by-word highlight) dari template; output H.264 1080×1920, 30 fps, AAC.
- FR-RENDER-03: Preview cepat (480p proxy) sebelum render final.
- FR-RENDER-04: Free plan dapat watermark; plan berbayar tanpa watermark.

**FR-EDIT — Editor ringan**

- FR-EDIT-01: Trim in/out berbasis transkrip (klik kata = lompat ke timestamp).
- FR-EDIT-02: Edit teks caption, ganti template, posisi caption, brand kit.
- FR-EDIT-03: Re-render hanya clip yang diedit (tidak memotong kredit ulang untuk analisis).

**FR-PUB — Publish**

- FR-PUB-01: Generate judul (≤ 100 karakter), deskripsi, hashtag via AI; user bisa edit.
- FR-PUB-02: Publish sekarang atau schedule (`status.publishAt`) dengan privacy public/unlisted/private.
- FR-PUB-03: Retry otomatis upload gagal (exponential backoff), status ditampilkan per clip.
- FR-PUB-04: Download MP4 + file SRT.

**FR-BILL — Billing & kredit**

- FR-BILL-01: 1 kredit = 1 menit video sumber yang dianalisis; kredit dipotong saat job sukses, di-refund otomatis jika job gagal.
- FR-BILL-02: Subscription bulanan/tahunan via payment gateway lokal + kartu kredit; top-up kredit add-on.
- FR-BILL-03: Webhook payment idempotent; invoice PDF.

**FR-NOTIF — Notifikasi**

- FR-NOTIF-01: Realtime progress job (WebSocket), email saat job selesai/gagal dan saat publish sukses.

## Non-functional requirements

| Area | Requirement |
| --- | --- |
| Performa | Video 60 menit selesai < 12 menit p50; dashboard LCP < 2,5 detik; API p95 < 300 ms (non-job) |
| Skalabilitas | Worker GPU/CPU autoscale berdasarkan panjang queue; target 200 job paralel di bulan ke-6 |
| Ketersediaan | Uptime web/API 99,5%; job yang gagal karena worker mati otomatis di-requeue |
| Keamanan | OAuth token dienkripsi (AES-256, key di KMS/env terpisah); presigned URL kadaluarsa ≤ 15 menit; rate limit per user & IP; RBAC di level workspace |
| Privasi data | Video sumber dihapus otomatis 7 hari (Free) / 30 hari (berbayar); clip final disimpan selama subscription aktif; patuh UU PDP |
| Observability | Structured log, tracing per job ID, metric durasi tiap tahap pipeline, alert job failure rate > 3% |
| Biaya | Pakai spot/preemptible GPU untuk render & transkripsi; storage lifecycle ke tier murah setelah 7 hari |
| SEO (landing) | Landing & blog SSR/SSG, meta + OpenGraph per halaman, schema `SoftwareApplication` + `FAQPage`, Core Web Vitals hijau |

## Design system: “Cutline”

Quicklip memakai design system bernama **Cutline**: dark-first, kontras tinggi, satu warna aksen yang tegas, supaya video user selalu jadi elemen paling menonjol di layar, bukan UI-nya.

**Prinsip desain:**

1. **Konten user adalah pahlawannya.** UI netral dan gelap seperti ruang edit; warna aksen hanya untuk aksi utama, status penting, dan playhead.
2. **Satu aksen, dipakai hemat.** Volt (lime) adalah satu-satunya warna brand. Kalau semua hal di-highlight, tidak ada yang ter-highlight.
3. **Angka konkret > kata sifat.** Tampilkan “12 clip · 4 mnt 32 dtk · skor 87”, bukan “Clip luar biasa siap!”.
4. **Cepat terasa cepat.** Progress per tahap pipeline selalu terlihat; tidak ada spinner tanpa keterangan.
5. **Aksesibel dari awal.** Semua pasangan teks/latar lolos WCAG 2.2 AA (≥ 4,5:1 untuk teks normal), fokus keyboard selalu terlihat.

### Palet warna

Netral “Ink” sedikit kebiruan (dingin) supaya terasa modern dan tidak kusam; dipadukan dengan **Volt** (lime elektrik) sebagai aksen utama, **Ice** (cyan) untuk seleksi/playhead, dan **Coral** untuk aksi destruktif & status “live/rekam”.

**Ink: netral (dasar seluruh UI)**

| Token | Hex | Pemakaian utama |
| --- | --- | --- |
| `ink-950` | `#07090D` | Latar video player, area canvas editor |
| `ink-900` | `#0B0E14` | Latar aplikasi (dark) |
| `ink-850` | `#11151D` | Sidebar, panel |
| `ink-800` | `#171C26` | Card, input, surface naik |
| `ink-700` | `#232A37` | Border default, divider |
| `ink-600` | `#343D4E` | Border hover/strong, track slider |
| `ink-500` | `#566074` | Ikon non-aktif; teks sekunder di light mode |
| `ink-400` | `#7D879A` | Teks sekunder/muted (dark) |
| `ink-300` | `#A6AFC0` | Label, placeholder kuat |
| `ink-200` | `#CDD3DE` | Border di light mode |
| `ink-100` | `#E6E9EF` | Teks utama (dark), surface light |
| `ink-50` | `#F4F6F9` | Latar aplikasi (light) |

**Volt: aksen brand (primary)**

| Token | Hex | Pemakaian utama |
| --- | --- | --- |
| `volt-300` | `#DBFF7A` | Hover tombol primary (dark) |
| `volt-400` | `#C8F542` | **Brand color**: tombol primary, link aktif, skor viral ≥ 85 |
| `volt-500` | `#A8D920` | Pressed state |
| `volt-700` | `#5A7A08` | Ikon/teks aksen di light mode |
| `volt-800` | `#4A6606` | Teks link di light mode |

**Aksen pendukung & semantic**

| Token | Hex (dark) | Hex (light) | Pemakaian |
| --- | --- | --- | --- |
| `ice-400` | `#6EE7F9` | `#0E7490` | Playhead, seleksi kata di transkrip, info |
| `coral-500` | `#FF5A4E` | `#C8352B` | Danger, hapus, badge “LIVE”/merekam, error |
| `mint-400` | `#3DDC97` | `#047857` | Sukses (publish berhasil, job selesai) |
| `amber-400` | `#FBBF24` | `#B45309` | Warning (kredit menipis, kuota hampir habis) |

**Hasil cek kontras (WCAG):**

| Pasangan | Rasio | Status |
| --- | --- | --- |
| `volt-400` di atas `ink-900` (dan sebaliknya: teks tombol primary) | 15,3 : 1 | AAA |
| `ink-100` di atas `ink-900` (teks utama dark) | 15,9 : 1 | AAA |
| `ink-400` di atas `ink-900` (teks muted dark) | 5,3 : 1 | AA |
| `ink-400` di atas `ink-800` (teks muted di card) | 4,7 : 1 | AA |
| `ice-400` di atas `ink-900` | 13,3 : 1 | AAA |
| `coral-500` di atas `ink-900` | 6,3 : 1 | AA |
| Putih di atas `coral-700` light (`#C8352B`, tombol danger) | 5,3 : 1 | AA |
| `coral-700` di atas `ink-50` (teks error light mode) | 4,9 : 1 | AA |
| `volt-800` di atas putih (link light mode) | 6,6 : 1 | AA |
| `ink-500` di atas putih (teks sekunder light) | 6,3 : 1 | AA |

Aturan keras: `volt-400` **tidak boleh** dipakai sebagai warna teks di latar putih (kontras 1,3 : 1); di light mode pakai `volt-800` untuk teks dan `volt-400` hanya sebagai fill tombol dengan teks `ink-900`.

**Skala warna viral score** (badge di clip card):

| Rentang | Warna | Label |
| --- | --- | --- |
| 85–100 | `volt-400` | Sangat kuat |
| 70–84 | `ice-400` | Kuat |
| 40–69 | `amber-400` | Cukup |
| 0–39 | `ink-400` | Lemah (disembunyikan default) |

Skor selalu ditampilkan sebagai angka + label teks, tidak hanya warna, supaya tetap terbaca oleh user buta warna.

### Semantic token (dipakai di kode, bukan hex langsung)

| Token | Dark | Light |
| --- | --- | --- |
| `--bg` | `ink-900` | `ink-50` |
| `--bg-canvas` | `ink-950` | `ink-100` |
| `--surface` | `ink-800` | `#FFFFFF` |
| `--surface-muted` | `ink-850` | `ink-50` |
| `--border` | `ink-700` | `ink-200` |
| `--border-strong` | `ink-600` | `ink-300` |
| `--text` | `ink-100` | `ink-900` |
| `--text-muted` | `ink-400` | `ink-500` |
| `--accent` | `volt-400` | `volt-400` |
| `--accent-fg` (teks di atas aksen) | `ink-900` | `ink-900` |
| `--accent-text` (link/teks aksen) | `volt-400` | `volt-800` |
| `--focus-ring` | `ice-400` | `#0E7490` |
| `--danger` / `--success` / `--warning` / `--info` | coral-500 / mint-400 / amber-400 / ice-400 | versi light dari tabel di atas |

Dark mode adalah default untuk dashboard & editor; landing page memakai dark dengan section light untuk pricing dan FAQ supaya ritme halaman tidak monoton.

### Tipografi

| Peran | Font | Catatan |
| --- | --- | --- |
| UI & heading | **Plus Jakarta Sans** (variable, 400–800) | Didesain oleh studio Indonesia (Tokotype); karakternya khas tanpa mengorbankan keterbacaan |
| Angka, timecode, kredit | **JetBrains Mono** (400–600) | Tabular, tidak “goyang” saat timecode berjalan |
| Caption video | Ditentukan template caption (lihat di bawah) | Terpisah dari font UI |

**Skala tipe (rem, base 16px, rasio ± 1,25):**

| Token | Ukuran / line-height | Weight | Pemakaian |
| --- | --- | --- | --- |
| `display` | 56 / 60 | 800, tracking −2% | Hero landing |
| `h1` | 36 / 44 | 700, tracking −1% | Judul halaman landing |
| `h2` | 28 / 36 | 700 | Judul section |
| `h3` | 20 / 28 | 600 | Judul card, modal |
| `body-lg` | 18 / 28 | 400 | Paragraf landing |
| `body` | 15 / 22 | 400 | Teks default dashboard |
| `body-sm` | 13 / 20 | 500 | Meta, label form, tabel |
| `caption` | 12 / 16 | 600, uppercase, tracking +4% | Overline, badge |
| `mono` | 13 / 20 | 500, `tabular-nums` | Timecode `00:12:43.120`, kredit |

### Spacing, radius, elevasi, motion

- **Spacing:** grid 4px. Token `1`=4, `2`=8, `3`=12, `4`=16, `5`=20, `6`=24, `8`=32, `10`=40, `12`=48, `16`=64. Padding card 16–24, gap antar section dashboard 32.
- **Layout:** dashboard sidebar 248px (collapse 64px), konten maks 1280px; editor 3 kolom (transkrip 360px · preview 9:16 fleksibel · properti 320px).
- **Radius:** `sm` 6px (badge, input kecil) · `md` 10px (tombol, input) · `lg` 14px (card, modal) · `full` (avatar, pill). Preview clip 9:16 memakai radius `lg`.
- **Elevasi:** di dark mode elevasi = surface lebih terang + border, bukan bayangan tebal. Bayangan hanya untuk overlay: `0 12px 32px -8px rgb(0 0 0 / .5)` (popover, modal).
- **Motion:** durasi `fast` 120ms (hover, toggle), `base` 200ms (dropdown, tab), `slow` 320ms (modal, drawer). Easing `cubic-bezier(.2,.8,.2,1)`. Hormati `prefers-reduced-motion`: matikan animasi non-esensial, progress bar tetap.

### Komponen inti

| Komponen | Varian | Aturan |
| --- | --- | --- |
| Button | primary (volt), secondary (surface + border), ghost, danger (coral) | Tinggi 32 / 40 / 48. Maks 1 primary per area layar. Label kata kerja: “Proses video”, “Publish 3 clip” |
| Input & Select | default, error, disabled | Tinggi 40, border `--border`, fokus = ring 2px `--focus-ring` + offset 2px |
| Clip card | default, selected, published, failed | Thumbnail 9:16, badge skor (angka + label), durasi mono, hook 2 baris, aksi muncul saat hover/fokus |
| Viral score badge | 4 tingkat (lihat skala) | Selalu angka + teks |
| Job progress | per tahap pipeline (ingest → publish) | Stepper horizontal, tahap aktif `ice-400`, selesai `mint-400`, gagal `coral-500` + tombol “Coba lagi” |
| Transcript word | default, hover, selected, in-clip | Kata di dalam range clip diberi latar `volt-400` 12%; kata aktif saat play diberi underline `ice-400` |
| Timeline trim | handle in/out, playhead | Handle volt, playhead ice 2px, snap ke jeda kalimat (getar halus 1 kali) |
| Toast | success, error, info | Kanan bawah, auto-hide 5 detik kecuali error |
| Modal / Drawer | confirm, form | Drawer kanan untuk publish & metadata; modal hanya untuk konfirmasi destruktif |
| Empty state | per halaman | Ilustrasi garis 1 warna + 1 kalimat + 1 aksi; tidak ada maskot/robot |
| Credit meter | normal, < 20% (amber), habis (coral) | Angka mono “148 / 200 mnt” selalu terlihat di sidebar |

**Ikon:** Lucide, stroke 1,75px, ukuran 16/20/24. Tidak memakai emoji sebagai ikon UI.

### Template caption video (output clip)

Lima template MVP; semua di-render di zona aman Shorts (hindari 20% bawah dan 12% kanan yang tertutup UI YouTube).

| Template | Font | Gaya | Cocok untuk |
| --- | --- | --- | --- |
| **Bold Pop** | Plus Jakarta Sans 800 | Putih, outline hitam 6px, kata aktif berubah volt + scale 1,08 | Podcast, talkshow |
| **Clean** | Plus Jakarta Sans 600 | Putih di atas box `ink-900` 70%, radius 10 | Edukasi, webinar |
| **Karaoke** | Montserrat 800 | Kata belum diucap abu-abu, sudah diucap putih | Storytelling |
| **Highlight** | Archivo Black | Kata kunci diberi blok warna brand kit user | Tips, listicle |
| **Minimal** | Inter 500 | Kecil, 2 baris, tanpa animasi | Konten serius/korporat |

Brand kit user bisa override font, warna aktif, dan posisi; warna default kata aktif mengikuti Volt.

### Implementasi (Tailwind v4 + CSS variables)

```css
@theme {
  --color-ink-950: #07090D; --color-ink-900: #0B0E14; --color-ink-850: #11151D;
  --color-ink-800: #171C26; --color-ink-700: #232A37; --color-ink-600: #343D4E;
  --color-ink-500: #566074; --color-ink-400: #7D879A; --color-ink-300: #A6AFC0;
  --color-ink-200: #CDD3DE; --color-ink-100: #E6E9EF; --color-ink-50:  #F4F6F9;

  --color-volt-300: #DBFF7A; --color-volt-400: #C8F542; --color-volt-500: #A8D920;
  --color-volt-700: #5A7A08; --color-volt-800: #4A6606;

  --color-ice-400: #6EE7F9; --color-coral-500: #FF5A4E;
  --color-mint-400: #3DDC97; --color-amber-400: #FBBF24;

  --font-sans: "Plus Jakarta Sans", ui-sans-serif, system-ui, sans-serif;
  --font-mono: "JetBrains Mono", ui-monospace, monospace;

  --radius-sm: 6px; --radius-md: 10px; --radius-lg: 14px;
  --ease-out-quick: cubic-bezier(.2,.8,.2,1);
}

:root[data-theme="dark"] {
  --bg: var(--color-ink-900); --surface: var(--color-ink-800);
  --border: var(--color-ink-700); --text: var(--color-ink-100);
  --text-muted: var(--color-ink-400); --accent: var(--color-volt-400);
  --accent-fg: var(--color-ink-900); --accent-text: var(--color-volt-400);
  --focus-ring: var(--color-ice-400); --danger: var(--color-coral-500);
}
:root[data-theme="light"] {
  --bg: var(--color-ink-50); --surface: #FFFFFF;
  --border: var(--color-ink-200); --text: var(--color-ink-900);
  --text-muted: var(--color-ink-500); --accent: var(--color-volt-400);
  --accent-fg: var(--color-ink-900); --accent-text: var(--color-volt-800);
  --focus-ring: #0E7490; --danger: #C8352B;
}
```

Komponen hanya boleh memakai semantic token (`--surface`, `--text-muted`, dst.); hex langsung di komponen ditolak di code review. Design token juga disimpan di Figma Variables dengan nama yang sama supaya design ↔ code sinkron.

## Anti AI Slop: kualitas output, copy & UI

“AI slop” adalah konten AI yang generik, massal, dan tidak bernilai: clip yang kepotong di tengah kalimat, judul clickbait template, 40 Shorts per hari yang isinya sama, atau landing page dengan gradient ungu dan kata “revolusioner”. Quicklip harus jadi kebalikannya, karena slop merugikan user secara langsung: YouTube menindak konten yang diproduksi massal dan repetitif lewat kebijakan *inauthentic content* di YouTube Partner Program, dan penonton cepat swipe-skip konten generik.

Prinsipnya: **AI membantu memilih dan memotong, manusia tetap jadi editor terakhir.** Kualitas per clip lebih penting daripada jumlah clip.

### Ciri slop yang harus dicegah

| Area | Contoh slop | Standar Quicklip |
| --- | --- | --- |
| Potongan clip | Mulai/berhenti di tengah kata, tanpa konteks, hook baru muncul di detik ke-20 | Boundary di jeda kalimat, hook di 3 detik pertama, clip bisa dipahami tanpa menonton video asli |
| Pilihan momen | 15 clip yang 80% isinya mirip, momen “ngisi waktu” | Dedupe semantik, hanya tampilkan clip dengan skor ≥ ambang batas |
| Caption | Salah transkrip nama/istilah, emoji di setiap kata, animasi berlebihan | Custom vocabulary, emoji maksimal 1–2 per clip (opsional), animasi bisa dimatikan |
| Judul & deskripsi | “Kamu TIDAK AKAN PERCAYA ini!!! 😱🔥”, “Rahasia yang jarang diketahui…”, hashtag 30 buah | Judul spesifik berisi topik nyata dari clip, maks 1 emoji, 3–5 hashtag relevan |
| Volume publish | Auto-post 30 clip/hari ke satu channel | Batas default dan peringatan volume per channel |
| UI & marketing | Gradient ungu-biru, ikon ✨ di mana-mana, robot/otak 3D, copy “Unleash the power of AI” | Design system Cutline, screenshot produk asli, angka konkret |

### Requirement anti-slop (masuk scope MVP)

**FR-QUAL — Quality gate output AI**

- FR-QUAL-01: Clip wajib lolos quality gate sebelum ditampilkan: tidak dimulai/diakhiri di tengah kata (validasi word timestamp), durasi dalam target ± 10%, wajah terdeteksi ≥ 60% durasi untuk mode face-tracking, dan audio tidak senyap > 2 detik berturut-turut.
- FR-QUAL-02: LLM wajib mengembalikan `hook` (kalimat pembuka dalam 3 detik pertama), `standalone_context` (apakah clip bisa dipahami tanpa video asli: true/false), dan `reason`; clip dengan `standalone_context = false` diturunkan ranking-nya.
- FR-QUAL-03: Dedupe semantik antar kandidat (embedding cosine similarity > 0,85 = duplikat, ambil skor tertinggi) dan overlap waktu > 50% digabung.
- FR-QUAL-04: Default hanya menampilkan clip dengan viral score ≥ 40; sisanya ada di tab “Kandidat lain”. Lebih baik 5 clip bagus daripada 20 clip biasa-biasa saja.
- FR-QUAL-05: Transkrip punya confidence per kata; kata dengan confidence rendah diberi garis bawah putus-putus di editor supaya user cepat koreksi sebelum render final.

**FR-META — Metadata yang tidak generik**

- FR-META-01: Generator judul memakai daftar frasa terlarang (bisa diperbarui tanpa deploy), misalnya: “tidak akan percaya”, “rahasia yang jarang diketahui”, “wajib tonton”, “bikin merinding”, “game changer”, “unleash”, “dive into”, “revolusioner”; output yang mengandung frasa ini di-generate ulang (maks 2 kali) lalu ditandai untuk review.
- FR-META-02: Judul wajib memuat minimal 1 entitas atau topik konkret dari transkrip clip (nama orang, angka, istilah); huruf kapital semua maks 1 kata; maks 1 emoji; tanpa tanda seru berulang.
- FR-META-03: Hashtag 3–5 buah, wajib `#Shorts`, sisanya diambil dari topik clip; deskripsi menyertakan tautan/kredit ke video asli secara default.
- FR-META-04: AI memberi 3 opsi judul dengan gaya berbeda (informatif, pertanyaan, kutipan langsung), bukan satu judul template.

**FR-HUMAN — Manusia tetap di loop**

- FR-HUMAN-01: Publish selalu butuh minimal 1 aksi manusia per clip (review preview + klik publish/schedule). Autopost penuh tanpa review baru ada di fase 3 dan hanya untuk channel dengan riwayat publish ≥ 20 clip tanpa takedown.
- FR-HUMAN-02: Batas schedule default 5 Shorts/hari per channel (bisa dinaikkan sampai 15 dengan konfirmasi dan penjelasan risiko kebijakan YouTube).
- FR-HUMAN-03: Sebelum publish, tampilkan “cek orisinalitas” ringan: apakah clip sudah diedit (trim, hook text, caption diubah); clip yang 100% hasil mentah AI diberi nudge, bukan diblok.
- FR-HUMAN-04: Toggle “mengandung konten sintetis” memetakan ke field disclosure YouTube (`containsSyntheticMedia`) bila user memakai fitur AI yang mengubah wajah/suara (fase 3: dubbing).

**Pedoman copy & UI (berlaku untuk app, landing, email):**

- Copy pakai Bahasa Indonesia santai-profesional, kalimat aktif, kata kerja jelas. Hindari: “revolusioner”, “seamless”, “tingkatkan ke level berikutnya”, “kekuatan AI”, “dalam hitungan detik” (kecuali memang terukur).
- Klaim di landing wajib bisa dibuktikan: “Video 60 menit → 10 Shorts dalam ± 9 menit (median beta)”, bukan “super cepat”.
- Visual: screenshot/rekaman produk asli dan contoh clip nyata (dengan izin kreator). Tanpa ilustrasi robot, otak bercahaya, gradient mesh ungu-biru, atau glassmorphism berlapis.
- Ikon ✨ “sparkle” tidak dipakai untuk menandai fitur AI; fitur AI cukup diberi label teks “Otomatis” bila perlu dijelaskan.
- Tidak ada grid “3 kartu fitur dengan ikon + judul + 1 kalimat” di landing sebagai section utama; tunjukkan alur kerja nyata (sebelum → sesudah).
- Empty state & error message menjelaskan apa yang terjadi dan apa langkah berikutnya, tidak memakai humor generik (“Ups! Ada yang salah 🙈”).

**Metric anti-slop (dipantau di dashboard internal):**

| Metric | Definisi | Target |
| --- | --- | --- |
| Slop rate | % clip yang dihapus/di-dislike user dalam 1 menit setelah dilihat | ≤ 15% |
| Edit-before-publish rate | % clip yang diedit (trim/caption/judul) sebelum publish | ≥ 50% (tanda user benar-benar mengkurasi) |
| Title regenerate rate | % judul AI yang diganti total oleh user | ≤ 40% |
| Cut quality | % clip dengan boundary di tengah kata (audit sampling mingguan 200 clip) | < 2% |
| Policy incident | Channel user yang melaporkan demonetisasi/strike terkait konten repetitif | 0 per bulan; tiap kasus wajib post-mortem |

## Arsitektur sistem

*Diagram: Redis queue memisahkan API Laravel dari worker AI Python (arsitektur sistem · 10 komponen)*

Laravel tidak pernah memproses video sendiri: ia hanya menaruh job ke Redis Streams, sehingga worker GPU bisa di-scale atau diganti provider tanpa menyentuh API, dan browser upload langsung ke R2 lewat presigned URL.

## Tech stack & AI pipeline

Laravel jadi core (auth, billing, orkestrasi job), Python worker khusus AI/FFmpeg, keduanya ngobrol lewat Redis queue dan webhook internal.

| Layer | Pilihan | Alasan |
| --- | --- | --- |
| Landing + blog | Nuxt 3 (SSR/SSG) + Tailwind | SEO, Core Web Vitals, satu codebase dengan app |
| Dashboard / editor | Nuxt 3 SPA mode + Pinia, video preview pakai `<video>` + canvas overlay caption | Reuse design system Tailwind |
| Core API | Laravel 12 + Sanctum, Horizon, Cashier-style billing service custom (Midtrans/Xendit) | Ekosistem matang untuk auth, queue, billing |
| Realtime | Laravel Reverb (WebSocket) | Progress job live |
| Database | PostgreSQL 16 (JSONB untuk transkrip & hasil AI) | Relasional + JSON fleksibel |
| Queue & cache | Redis 7 (Horizon untuk job Laravel, Redis Streams untuk job AI) | Satu infra, consumer group per tipe worker |
| AI worker | Python 3.12: faster-whisper / WhisperX (large-v3) di GPU, pyannote untuk diarization, MediaPipe face detection | Self-host = COGS rendah |
| LLM highlight | Claude/GPT via API dengan structured JSON output; fallback model lebih murah untuk Free tier | Kualitas pemahaman konteks |
| Render | FFmpeg (NVENC di GPU), caption via ASS subtitle atau render frame overlay | Cepat & murah |
| Storage | S3-compatible (Cloudflare R2: tanpa egress fee) + CDN | Video besar, preview streaming |
| Infra | Docker, VPS untuk web/API, GPU on-demand (RunPod/Vast/Lambda) autoscale dari queue depth, Supervisor untuk worker non-GPU | Hemat di awal, scale bertahap |
| Observability | Sentry, Grafana + Loki, Horizon dashboard | Debug per job |

**Pipeline per job (urut, tiap tahap = satu step di Redis Stream):**

1. `ingest` — download/validasi, ekstrak audio 16 kHz mono, generate proxy 480p.
2. `transcribe` — Whisper word-level + diarization → simpan JSONB.
3. `analyze` — chunk transkrip (± 5 menit, overlap 30 detik) → LLM kasih kandidat clip → dedupe & ranking global.
4. `refine` — snap boundary ke jeda/kalimat, hitung face track untuk tiap kandidat.
5. `render_preview` — clip 480p dengan caption untuk ditampilkan di editor.
6. `render_final` — on-demand saat user klik export/publish, 1080×1920.
7. `publish` — upload ke YouTube via resumable upload, set metadata + `publishAt`.

Tiap step idempotent (cek output di storage sebelum kerja ulang) dan update `job_steps` + broadcast progress lewat webhook ke Laravel.

## Data model

Semua data tenant di-scope ke `workspace_id`; primary key UUID v7 (urut waktu, aman diekspos di URL), soft delete untuk entitas yang bisa dipulihkan.

| Tabel | Kolom kunci | Relasi | Index |
| --- | --- | --- | --- |
| `users` | id, name, email (unique), password, google\_id | hasMany `workspace_members` | email |
| `workspaces` | id, name, owner\_id, plan\_id, credit\_balance | belongsTo `users`(owner), `plans`; hasMany semua resource | owner\_id |
| `workspace_members` | workspace\_id, user\_id, role (owner/editor/viewer) | pivot users ↔ workspaces | unique(workspace\_id, user\_id) |
| `youtube_channels` | id, workspace\_id, channel\_id, title, access\_token\_enc, refresh\_token\_enc, token\_expires\_at | belongsTo `workspaces`; hasMany `publications` | unique(workspace\_id, channel\_id) |
| `brand_kits` | id, workspace\_id, font, colors (jsonb), logo\_path, caption\_template\_id | belongsTo `workspaces` | workspace\_id |
| `source_videos` | id, workspace\_id, uploaded\_by, origin (upload/youtube), storage\_key, duration\_sec, status, expires\_at | hasOne `transcripts`; hasMany `processing_jobs`, `clips` | (workspace\_id, created\_at), status |
| `transcripts` | id, source\_video\_id, language, words (jsonb), speakers (jsonb) | belongsTo `source_videos` | unique(source\_video\_id) |
| `processing_jobs` | id, workspace\_id, source\_video\_id, type, status, settings (jsonb), credits\_reserved, error, started\_at, finished\_at | hasMany `job_steps` | (status, created\_at), source\_video\_id |
| `job_steps` | id, processing\_job\_id, name, status, attempt, progress, meta (jsonb) | belongsTo `processing_jobs` | (processing\_job\_id, name) |
| `clips` | id, workspace\_id, source\_video\_id, start\_ms, end\_ms, viral\_score, hook, reason, caption\_style (jsonb), crop\_track\_key, preview\_key, final\_key, status | belongsTo `source_videos`; hasMany `publications` | (source\_video\_id, viral\_score desc) |
| `publications` | id, clip\_id, youtube\_channel\_id, youtube\_video\_id, title, description, tags (jsonb), privacy, publish\_at, status, error | belongsTo `clips`, `youtube_channels` | (status, publish\_at), youtube\_video\_id |
| `plans` | id, code, price\_idr, monthly\_credits, max\_video\_minutes, features (jsonb) | hasMany `subscriptions` | code (unique) |
| `subscriptions` | id, workspace\_id, plan\_id, status, period\_start, period\_end, gateway, gateway\_ref | belongsTo `workspaces`, `plans` | workspace\_id, gateway\_ref (unique) |
| `credit_ledger` | id, workspace\_id, delta, reason (grant/consume/refund/topup), ref\_type, ref\_id, balance\_after | belongsTo `workspaces`; polymorphic ref ke job/payment | (workspace\_id, created\_at) |
| `payments` | id, workspace\_id, amount\_idr, gateway, gateway\_ref, status, paid\_at, raw (jsonb) | belongsTo `workspaces` | gateway\_ref (unique) |

**Aturan integritas:**

- Saldo kredit tidak pernah di-update langsung: tiap perubahan = 1 baris `credit_ledger` di dalam transaksi DB dengan `SELECT … FOR UPDATE` pada `workspaces`.
- Job reserve kredit saat mulai (`credits_reserved`), commit saat sukses, refund saat gagal.
- FK `ON DELETE CASCADE` dari `source_videos` ke `transcripts`, `processing_jobs`, `clips`; `publications` pakai `RESTRICT` supaya histori publish tidak hilang.
- Webhook payment idempotent via unique `gateway_ref`.

## Pricing & credit system

Empat plan berbasis kredit menit (1 kredit = 1 menit video sumber), dengan harga per menit sekitar 3× lebih murah dari Opus Clip Starter supaya menang di pasar Indonesia.

| Plan | Harga/bulan | Kredit/bulan | Durasi maks/video | Fitur pembeda |
| --- | --- | --- | --- | --- |
| Free | Rp0 | 30 menit | 30 menit | Watermark, 720p, download saja |
| Creator | Rp99.000 | 200 menit | 2 jam | 1080p, tanpa watermark, 1 channel YouTube, brand kit |
| Pro | Rp249.000 | 600 menit | 3 jam | 3 channel, prompt-based clipping, batch, schedule |
| Agency | Rp749.000 | 2.000 menit | 3 jam | Unlimited workspace & channel, member + approval, prioritas queue |

Tahunan diskon 20%; top-up 100 menit = Rp59.000 (berlaku 90 hari).

**Unit economics (asumsi, perlu divalidasi saat benchmark):**

| Komponen | Estimasi per menit video sumber |
| --- | --- |
| Transkripsi (Whisper self-host GPU) | ± Rp20 |
| LLM analisis highlight | ± Rp60 |
| Face tracking + render preview | ± Rp80 |
| Storage + egress | ± Rp30 |
| **Total COGS** | **± Rp190** |

Dengan Creator di Rp495/menit, gross margin ± 60% bila kredit terpakai penuh; realitanya utilisasi rata-rata 50–70% sehingga margin efektif lebih tinggi. Konversi kurs dipakai Rp16.500/USD untuk perbandingan harga kompetitor.

## Roadmap

*Diagram: MVP siap beta di minggu ke-12, scale dimulai bulan ke-5 (roadmap 12 bulan · 5 fase, 4 gate)*

Tiap fase baru boleh lanjut kalau gate di ujungnya terpenuhi; audit YouTube API diajukan sejak tengah fase MVP karena prosesnya bisa makan beberapa minggu dan jadi syarat sebelum beta publik.

## Risiko, legal & compliance

Risiko terbesar ada di hak cipta konten sumber dan batas YouTube API, bukan di teknologi AI-nya.

| Risiko | Dampak | Mitigasi |
| --- | --- | --- |
| User clip konten orang lain tanpa izin | Strike copyright di channel user, reputasi & legal Quicklip | Import link YouTube hanya dari channel milik sendiri; checkbox pernyataan hak di ToS; tombol report & takedown; fitur “izin kreator” untuk clipper profesional (fase 2) |
| Batas YouTube Data API | Upload gagal saat volume naik | Sekarang `videos.insert` punya bucket kuota sendiri dengan default [100 upload/hari per project](https://developers.google.com/youtube/v3/docs/videos/insert); ajukan quota extension sebelum launch, antrian publish dengan rate limiter, fallback ke download manual |
| API project belum lolos audit Google | Video dari project unverified [terkunci di private](https://developers.google.com/youtube/v3/docs/videos/insert) | Ajukan audit + OAuth verification (scope sensitif) di bulan ke-2 development |
| Kebijakan YouTube soal reused/inauthentic content | Channel user kena demonetisasi | Quality gate & batas publish harian (lihat *Anti AI Slop*), edukasi di onboarding, dorong edit tambahan (hook, caption), label `containsSyntheticMedia` bila relevan |
| Biaya GPU membengkak | Margin turun | Hard limit durasi per plan, spot GPU, cache hasil transkrip, render final hanya on-demand |
| Kualitas transkrip bahasa campur | Caption salah, user churn | Custom vocabulary per workspace, editor caption cepat, evaluasi WER rutin |
| Data pribadi di video (UU PDP) | Denda & kepercayaan | Retensi otomatis, enkripsi at-rest, DPA untuk Agency, hapus data on-request |

## Open questions

- [ ] Cek ketersediaan domain, handle sosmed, dan merek dagang “Quicklip” di PDKI sebelum branding final.
- [ ] Self-host Whisper di GPU sejak MVP, atau mulai pakai API transkripsi dulu lalu migrasi saat volume > 50.000 menit/bulan?
- [ ] LLM provider utama dan budget token per menit video.
- [ ] Target market awal: hanya Indonesia, atau langsung Asia Tenggara (multi-bahasa)?
- [ ] Apakah clipper profesional (motong konten orang lain) didukung resmi di v1, dengan alur izin kreator?
- [ ] Payment gateway: Midtrans vs Xendit (fee, recurring/tokenisasi kartu, QRIS recurring).
- [ ] Retensi video sumber untuk plan berbayar: 30 hari cukup atau perlu opsi lebih lama untuk Agency?
- [ ] Ambang default quality gate (skor ≥ 40, dedupe 0,85, batas 5 Shorts/hari): validasi dengan data beta sebelum dikunci.
- [ ] Lisensi font template caption (Plus Jakarta Sans, Montserrat, Archivo Black, Inter: semua OFL) aman untuk burn-in komersial; perlu dicek ulang bila menambah font baru.
- [ ] Light mode untuk dashboard: dibangun di MVP atau cukup dark mode dulu?
