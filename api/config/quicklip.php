<?php

return [
    'frontend_url' => env('FRONTEND_URL', 'http://localhost:3000'),

    // Rahasia bersama untuk webhook internal worker → Laravel.
    'worker_secret' => env('QUICKLIP_WORKER_SECRET'),

    'ffprobe' => env('FFPROBE_BIN', 'ffprobe'),

    'upload' => [
        // FR-INGEST-01: ukuran maks per video (upload & import YouTube), dalam GB.
        'max_bytes' => (int) (env('QUICKLIP_MAX_VIDEO_GB', 8) * 1024 ** 3),
        'max_duration_sec' => 3 * 3600,    // maks 3 jam
        'chunk_bytes' => 4 * 1024 ** 2,    // di bawah post_max_size default PHP (8M)
        'mimes' => ['video/mp4', 'video/quicktime', 'video/x-matroska', 'video/webm'],
        'extensions' => ['mp4', 'mov', 'mkv', 'webm'],
    ],

    // Pustaka backsound per workspace.
    'music' => ['max_kb' => 15 * 1024, 'max_tracks' => 50],

    // Retensi video sumber (PRD NFR Privasi data), dalam hari.
    'retention_days' => ['free' => 7, 'paid' => 30],

    // FR-HUMAN-02: batas default Shorts per channel per hari, bisa dinaikkan sampai max.
    'publish_daily_limit' => 5,
    'publish_daily_limit_max' => 15,

    // Mode mock: YouTube & payment gateway disimulasikan sampai kredensial asli diisi.
    'youtube_mock' => env('YOUTUBE_MOCK', true),
    'payment_mock' => env('PAYMENT_MOCK', true),

    'topup' => ['credits' => 100, 'price_idr' => 59000, 'valid_days' => 90],

    // FR-META-01: frasa generik yang ditolak di judul. Bisa ditambah lewat env (dipisah "|").
    'banned_phrases' => array_values(array_filter(array_merge([
        'tidak akan percaya', 'gak akan percaya', 'nggak akan percaya',
        'rahasia yang jarang diketahui', 'jarang orang tahu', 'wajib tonton', 'wajib nonton',
        'bikin merinding', 'bikin melongo', 'game changer', 'game-changer', 'unleash', 'dive into',
        'revolusioner', 'kamu harus tahu', 'viral banget', 'auto viral', 'ke level berikutnya',
        "you won't believe", 'mind blowing', 'mind-blowing',
    ], explode('|', (string) env('QUICKLIP_BANNED_PHRASES', ''))))),
];
