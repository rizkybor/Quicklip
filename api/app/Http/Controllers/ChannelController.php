<?php

namespace App\Http\Controllers;

use App\Models\YoutubeChannel;
use Illuminate\Http\Request;
use Illuminate\Support\Str;

/**
 * FR-AUTH-03. Mode mock: channel simulasi sampai OAuth Google (youtube.upload, youtube.readonly) dikonfigurasi.
 */
class ChannelController extends Controller
{
    public function index()
    {
        return response()->json(['data' => $this->workspace()->channels()->latest()->get()]);
    }

    public function store(Request $request)
    {
        abort_unless(config('quicklip.youtube_mock'), 501, 'OAuth YouTube belum dikonfigurasi.');
        $ws = $this->workspace();
        abort_if($ws->channels()->count() >= $ws->plan->max_channels, 403,
            $ws->plan->max_channels === 0
                ? 'Plan Free belum bisa menghubungkan channel. Upgrade ke Creator untuk publish langsung.'
                : "Plan {$ws->plan->name} maksimal {$ws->plan->max_channels} channel.");

        $data = $request->validate([
            'title' => ['required', 'string', 'max:100'],
            // Mode mock: isi ID channel asli (UC…) supaya import link YouTube bisa memverifikasi kepemilikan.
            'channel_id' => ['nullable', 'string', 'regex:/^UC[A-Za-z0-9_-]{22}$/'],
        ], ['channel_id.regex' => 'ID channel YouTube diawali "UC" dan panjangnya 24 karakter.']);
        abort_if(! empty($data['channel_id']) && $ws->channels()->where('channel_id', $data['channel_id'])->exists(), 409, 'Channel ini sudah terhubung.');
        $channel = $ws->channels()->create([
            'channel_id' => $data['channel_id'] ?? 'UC'.Str::random(22),
            'title' => $data['title'],
            'is_mock' => true,
            'access_token_enc' => 'mock-access-'.Str::random(16),
            'refresh_token_enc' => 'mock-refresh-'.Str::random(16),
            'token_expires_at' => now()->addHour(),
        ]);

        return response()->json(['data' => $channel], 201);
    }

    public function destroy(YoutubeChannel $channel)
    {
        $this->ensureOwned($channel);
        abort_if($channel->publications()->whereIn('status', ['scheduled', 'uploading'])->exists(), 409, 'Masih ada publikasi terjadwal di channel ini.');
        abort_if($channel->publications()->exists(), 409, 'Channel punya riwayat publish; putuskan token saja belum didukung.');
        $channel->delete();

        return response()->noContent();
    }
}
