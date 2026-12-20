<?php

return [
    'frontend_url' => env('FRONTEND_URL', 'http://localhost:3000'),

    // Rahasia bersama untuk webhook internal worker → Laravel.
    'worker_secret' => env('QUICKLIP_WORKER_SECRET'),

    'ffprobe' => env('FFPROBE_BIN', 'ffprobe'),

    'upload' => [
        'max_parallel' => 3,
        // FR-INGEST-01: ukuran maks per video (upload & import YouTube), dalam GB.
        'max_bytes' => (int) (env('QUICKLIP_MAX_VIDEO_GB', 3) * 1024 ** 3),
        'max_duration_sec' => 3 * 3600,    // maks 3 jam
        'chunk_bytes' => 4 * 1024 ** 2,    // di bawah post_max_size default PHP (8M)
        'mimes' => ['video/mp4', 'video/quicktime', 'video/x-matroska', 'video/webm'],
        'extensions' => ['mp4', 'mov', 'mkv', 'webm'],
    ],

    // Pustaka backsound per workspace.
    'music' => ['max_kb' => 15 * 1024, 'max_tracks' => 50],

    // Dubbing manual: rekaman suara kreator per clip.
    'dub' => ['max_kb' => 50 * 1024, 'extensions' => ['mp3', 'm4a', 'aac', 'wav', 'ogg', 'webm', 'mp4']],

    // Retensi video sumber (PRD NFR Privasi data), dalam hari.
    'retention_days' => ['free' => 7, 'paid' => 30],

    // FR-HUMAN-02: batas default Shorts per channel per hari, bisa dinaikkan sampai max.
    'publish_daily_limit' => 5,
    'publish_daily_limit_max' => 15,

    // Mode mock: YouTube & payment gateway disimulasikan sampai kredensial asli diisi.
    // Default mati; harus dinyalakan eksplisit di .env. Pembayaran mock tidak pernah aktif di production.
    'youtube_mock' => (bool) env('YOUTUBE_MOCK', false),
    'payment_mock' => (bool) env('PAYMENT_MOCK', false) && env('APP_ENV') !== 'production',

    'topup' => ['credits' => 100, 'price_idr' => 59000, 'valid_days' => 90],

    // FR-META-01: frasa generik yang ditolak di judul. Bisa ditambah lewat env (dipisah "|").
    'banned_phrases' => array_values(array_filter(array_merge([
        'tidak akan percaya', 'gak akan percaya', 'nggak akan percaya',
        'rahasia yang jarang diketahui', 'jarang orang tahu', 'wajib tonton', 'wajib nonton',
        'bikin merinding', 'bikin melongo', 'game changer', 'game-changer', 'unleash', 'dive into',
        'revolusioner', 'kamu harus tahu', 'viral banget', 'auto viral', 'ke level berikutnya',
        "you won't believe", 'mind blowing', 'mind-blowing',
    ], explode('|', (string) env('QUICKLIP_BANNED_PHRASES', ''))))),

    /*
     * Template deskripsi bawaan. Variabel {nama} diisi dari data clip; baris yang variabelnya
     * kosong dibuang. Kredit sumber video asli selalu ditambahkan sistem bila belum ada.
     */
    /*
    | Format keluaran clip per platform. Ukuran = resolusi target 1080p; plan menentukan kualitas
    | maksimum (Free 720p). "custom" memakai lebar & tinggi bebas (genap, 240–3840 px).
    */
    /*
    | Penyedia AI yang bisa dipilih per workspace. "server" = kredensial bawaan server
    | (ANTHROPIC_API_KEY / `ant auth login` di worker).
    */
    'ai_providers' => [
        'server' => ['label' => 'Bawaan server', 'needs_key' => false],
        'claude' => ['label' => 'Claude (Anthropic)', 'needs_key' => true, 'default_model' => 'claude-opus-5-5',
            'base_url' => 'https://api.anthropic.com/v1', 'key_url' => 'https://console.anthropic.com/settings/keys'],
        'gemini' => ['label' => 'Gemini (Google)', 'needs_key' => true,
            'base_url' => 'https://generativelanguage.googleapis.com/v1beta', 'key_url' => 'https://aistudio.google.com/apikey'],
        'openai' => ['label' => 'GPT (OpenAI)', 'needs_key' => true,
            'base_url' => 'https://api.openai.com/v1', 'key_url' => 'https://platform.openai.com/api-keys'],
        'compatible' => ['label' => 'Lainnya (kompatibel OpenAI)', 'needs_key' => true],
    ],

    'output_presets' => [
        ['id' => 'youtube_shorts', 'platform' => 'YouTube', 'name' => 'Shorts', 'width' => 1080, 'height' => 1920],
        ['id' => 'ig_reels', 'platform' => 'Instagram', 'name' => 'Reels', 'width' => 1080, 'height' => 1920],
        ['id' => 'ig_story', 'platform' => 'Instagram', 'name' => 'Story', 'width' => 1080, 'height' => 1920],
        ['id' => 'ig_feed_portrait', 'platform' => 'Instagram', 'name' => 'Feed 4:5', 'width' => 1080, 'height' => 1350],
        ['id' => 'ig_feed_square', 'platform' => 'Instagram', 'name' => 'Feed 1:1', 'width' => 1080, 'height' => 1080],
        ['id' => 'fb_reels', 'platform' => 'Facebook', 'name' => 'Reels', 'width' => 1080, 'height' => 1920],
        ['id' => 'fb_story', 'platform' => 'Facebook', 'name' => 'Story', 'width' => 1080, 'height' => 1920],
        ['id' => 'fb_feed', 'platform' => 'Facebook', 'name' => 'Feed 4:5', 'width' => 1080, 'height' => 1350],
        ['id' => 'fb_landscape', 'platform' => 'Facebook', 'name' => 'Video 16:9', 'width' => 1920, 'height' => 1080],
    ],

    'description_templates' => [
        [
            'id' => 'ringkas',
            'name' => 'Ringkas & rapi',
            'hint' => 'Judul, satu ringkasan, hashtag. Cocok untuk semua niche.',
            'body' => "{judul}\n\n{ringkasan}\n\n{hashtag}",
        ],
        [
            'id' => 'seo',
            'name' => 'SEO lengkap',
            'hint' => 'Kata kunci niche di kalimat pertama agar mudah ditemukan lewat pencarian.',
            'body' => "{judul}: {ringkasan}\n\nDi Short ini: {hook}\n\nTopik: {kata_kunci}\n\nSubscribe {channel} untuk potongan {niche} lainnya.\n\n{hashtag}",
        ],
        [
            'id' => 'cerita',
            'name' => 'Storytelling',
            'hint' => 'Dibuka dengan kalimat pembuka clip, lalu ajakan berdiskusi.',
            'body' => "“{hook}”\n\n{ringkasan}\n\nMenurutmu bagaimana? Tulis pendapatmu di kolom komentar.\n\n{hashtag}",
        ],
        [
            'id' => 'highlight',
            'name' => 'Highlight olahraga',
            'hint' => 'Untuk gol, penyelamatan, dan momen pertandingan.',
            'body' => "{judul}\n\n{ringkasan}\n\nHighlight {niche} pilihan. Ikuti {channel} untuk momen terbaik pertandingan berikutnya.\n\n{hashtag}",
        ],
        [
            'id' => 'edukasi',
            'name' => 'Edukasi & podcast',
            'hint' => 'Poin utama + ajakan menonton video lengkapnya.',
            'body' => "{judul}\n\nPoin utama:\n• {ringkasan}\n\nTopik: {kata_kunci}\nVersi lengkapnya ada di video asli (tautan di bawah).\n\n{hashtag}",
        ],
    ],

    'description_template_limit' => 10,
];
