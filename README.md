# Quicklip

SaaS AI clipper: video panjang → YouTube Shorts 9:16 dengan caption, siap publish.
Spesifikasi produk: [PRD](PRD%20—%20Quicklip%20AI%20Clipper%20SaaS%20untuk%20YouTube%20Shorts.md). Design system: **Cutline**.

## Struktur

| Folder | Isi |
| --- | --- |
| `api/` | Laravel 13 + Sanctum: auth, workspace, upload berpotongan, kredit (ledger), orkestrasi job, publish, billing |
| `worker/` | Python 3.12: konsumen Redis Streams. ffmpeg (proxy, crop 9:16, render), caption PNG (Pillow), transkrip & analisis highlight |
| `web/` | Nuxt 4 + Tailwind v4: landing (SSR), dashboard, editor clip, publish (SPA) |
| `storage-media/` | Media bersama API ↔ worker saat development (di produksi diganti R2) |

Alur: browser upload → Laravel `ffprobe` + estimasi kredit → `POST /videos/{id}/process` reserve kredit dan `XADD quicklip:jobs` → worker menjalankan `ingest → transcribe → analyze → refine → render_preview`, melapor tiap tahap ke `/api/internal/*` → job gagal = kredit di-refund otomatis.

## Menjalankan

Prasyarat: PHP 8.3, Composer, Node 22+, PostgreSQL, Redis, ffmpeg, Python 3.12.

```bash
# sekali saja
createdb quicklip && createdb quicklip_test
cd api && composer install && cp .env.example .env && php artisan key:generate   # isi DB_* dan QUICKLIP_WORKER_SECRET
php artisan migrate --seed            # plan + akun demo
cd ../worker && python3.12 -m venv .venv && .venv/bin/pip install -r requirements.txt
cp .env.example .env                  # QUICKLIP_WORKER_SECRET sama dengan api/.env
cd ../web && npm install

# setiap kali
./dev.sh   # API :8000, queue, scheduler, worker AI, web :3000
```

Buka http://localhost:3000. Akun demo: `contact@jcdigital.co.id` / `password`.

## Tes

```bash
cd api && php artisan test          # alur upload → proses → refund, publish rules, isolasi workspace, SlopGuard
cd worker && .venv/bin/python -m pytest -q   # analisis, quality gate, anti-slop, caption, crop
```

## AI sungguhan: Whisper + Claude

Default-nya masih mock (tanpa biaya). Untuk memakai AI asli, ubah `worker/.env` lalu restart worker:

```env
TRANSCRIBE_PROVIDER=whisper   # faster-whisper lokal, word timestamps + confidence
WHISPER_MODEL=small           # large-v3-turbo untuk akurasi terbaik (lebih lambat di CPU)
ANALYZE_PROVIDER=claude       # Claude memilih momen, skor, alasan, judul, hashtag
CLAUDE_MODEL=claude-opus-5-5
ANTHROPIC_API_KEY=sk-ant-...  # atau kosongkan dan jalankan `ant auth login`
```

- **Transkripsi tetap memakai Whisper**, karena Claude tidak menerima input audio. Model Whisper diunduh otomatis saat pertama dipakai. Diarization belum ada, jadi semua kata dianggap satu pembicara.
- **Claude** menerima transkrip yang dipecah per kalimat dan bernomor, lalu mengembalikan JSON dengan skema ketat (structured outputs). Claude memilih *rentang kalimat*, bukan timestamp bebas, sehingga potongan selalu jatuh di batas kalimat. Hasilnya tetap melewati dedupe, quality gate, dan slop guard yang sama dengan mode mock. Jika ditolak classifier keamanan, API otomatis mencoba model cadangan (`fallbacks: "default"`).
- Kode: `worker/quicklip/transcribe.py` (`whisper_transcribe`) dan `worker/quicklip/llm.py`.

## Import dari link YouTube

Di dashboard, tempel link (`youtube.com/watch?v=…`, `youtu.be/…`, `/shorts/…`, `/live/…`) lalu centang pernyataan hak.
Sesuai FR-INGEST-02, **hanya video dari channel yang sudah terhubung ke workspace** yang diterima:

1. Worker mengambil metadata dengan yt-dlp (belum mengunduh), lalu Laravel mencocokkan `channel_id` video dengan channel di workspace. Durasi plan dan siaran live juga dicek di tahap ini.
2. Kalau lolos, video diunduh (maks 1080p, MP4) dan divalidasi ffprobe seperti upload biasa. Statusnya menjadi "Siap diproses".

Di mode mock, isi **ID channel asli** (`UC…`) saat menghubungkan channel di Pengaturan supaya kepemilikan bisa dicocokkan.
yt-dlp butuh runtime JavaScript (`YTDLP_JS_RUNTIME=node`). Kalau YouTube meminta login dari IP server, isi `YTDLP_COOKIES`.
Di produksi, OAuth YouTube (`youtube.readonly`) menggantikan ID manual, dan pengunduhan dari IP datacenter perlu dipantau karena sering diblokir YouTube.

## Kredit sumber, watermark channel, highlight sepak bola

- **Kredit sumber**: clip dari link YouTube selalu memuat baris `Sumber video asli: <channel> — <url>` di deskripsi. Baris ini ditambahkan lagi saat disimpan dan saat publish. Watermark "Sumber: … · YouTube" di video bisa dimatikan per clip.
- **Watermark channel**: atur teks, posisi (pojok atau tengah), ukuran (2–10% lebar), dan transparansi di Pengaturan. Nyalakan atau matikan per clip di editor.
- **Highlight sepak bola**: pilih jenis konten "Pertandingan sepak bola" saat memproses. Momen dicari dari lonjakan sorak penonton dan suara komentator (audio dibandingkan dengan baseline 30 detik di sekitarnya), ditambah kata kunci komentar (gol, penalti, penyelamatan, kartu merah). Clip memakai bingkai seluruh frame dengan latar blur. Dengan `ANALYZE_PROVIDER=claude`, Claude hanya menilai kandidat dari komentar ±10 detik di sekitar puncak, jadi tokennya kecil.
- **Hemat token**: transkrip dikirim dalam format ringkas `[nomor|detik]` dengan label pembicara hanya saat berganti (sekitar 17% lebih pendek), effort default `medium`, dan Claude dilewati bila laga tidak punya komentar.

## Mode mock (yang belum tersambung ke layanan asli)

| Bagian | Sekarang | Untuk produksi |
| --- | --- | --- |
| Transkripsi | `TRANSCRIBE_PROVIDER=mock` (default) atau `whisper` | faster-whisper di GPU (`WHISPER_DEVICE=cuda`, `WHISPER_COMPUTE=float16`) + diarization |
| Pemilihan momen | `ANALYZE_PROVIDER=mock` (default, heuristik) atau `claude` | `claude` |
| Face tracking | Crop tengah + slider reframe manual | MediaPipe di tahap `refine` |
| YouTube | `YOUTUBE_MOCK=true`: channel & upload simulasi | OAuth Google (`youtube.upload`) + audit API, lihat `app/Jobs/PublishClip.php` |
| Pembayaran | `PAYMENT_MOCK=true`: checkout langsung lunas | Midtrans/Xendit; webhook idempotent sudah ada (`/api/billing/webhook/*`) |
| Storage | Disk lokal `storage-media/` + URL bertanda tangan 15 menit | Disk S3 ke Cloudflare R2, upload via presigned multipart |
| Realtime | Polling 2 detik | Laravel Reverb |

Fitur anti AI slop yang sudah aktif: quality gate clip (batas kalimat, durasi, senyap, hook, konteks mandiri), dedupe, ambang skor 40 (tab "Kandidat lain"), penolakan judul generik, aturan hashtag, batas 5 Shorts/channel/hari, nudge clip yang belum diedit.
