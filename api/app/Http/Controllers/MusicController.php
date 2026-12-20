<?php

namespace App\Http\Controllers;

use App\Models\MusicTrack;
use App\Services\Media;
use App\Services\MediaProbe;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use RuntimeException;

/** Pustaka backsound workspace: unggah sekali, pakai di banyak clip. */
class MusicController extends Controller
{
    public function index()
    {
        return ['data' => $this->workspace()->musicTracks()->latest()->get()->map->toListItem()];
    }

    public function store(Request $request, MediaProbe $probe)
    {
        $max = config('quicklip.music.max_kb');
        $request->validate([
            'file' => ['required', 'file', 'max:'.$max, 'extensions:'.implode(',', MusicTrack::EXTENSIONS)],
            'name' => ['nullable', 'string', 'max:120'],
        ], [
            'file.max' => 'Ukuran file backsound maksimal '.round($max / 1024).' MB.',
            'file.extensions' => 'Format backsound: MP3, M4A, AAC, WAV, atau OGG.',
        ]);
        $ws = $this->workspace();
        abort_if($ws->musicTracks()->count() >= config('quicklip.music.max_tracks'), 422,
            'Pustaka backsound penuh. Hapus lagu yang tidak dipakai dulu.');

        $file = $request->file('file');
        $id = (string) Str::uuid();
        $key = "workspaces/{$ws->id}/music/{$id}.".strtolower($file->getClientOriginalExtension());
        Media::disk()->putFileAs(dirname($key), $file, basename($key));

        try {
            $meta = $probe->probe(Media::path($key));
        } catch (RuntimeException) {
            $meta = ['has_audio' => false];
        }
        if (! ($meta['has_audio'] ?? false) || ($meta['duration_sec'] ?? 0) < 1) {
            Media::disk()->delete($key);
            abort(422, 'File ini tidak berisi audio yang bisa dibaca.');
        }

        $track = MusicTrack::create([
            'id' => $id,
            'workspace_id' => $ws->id,
            'uploaded_by' => $request->user()->id,
            'name' => $request->input('name') ?: Str::limit(pathinfo($file->getClientOriginalName(), PATHINFO_FILENAME), 120, ''),
            'storage_key' => $key,
            'duration_sec' => $meta['duration_sec'],
            'size_bytes' => $file->getSize(),
        ]);

        return response()->json(['data' => $track->toListItem()], 201);
    }

    public function destroy(MusicTrack $music)
    {
        $this->ensureOwned($music);
        // Clip yang memakai lagu ini kembali tanpa backsound; hasil render lama ditandai usang.
        $music->clips()->update(['music_track_id' => null, 'final_stale' => true]);
        Media::disk()->delete($music->storage_key);
        $music->delete();

        return response()->noContent();
    }
}
