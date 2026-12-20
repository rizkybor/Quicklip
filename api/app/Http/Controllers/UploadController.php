<?php

namespace App\Http\Controllers;

use App\Http\Resources\VideoResource;
use App\Models\SourceVideo;
use App\Services\Media;
use App\Services\VideoFinalizer;
use Illuminate\Http\Request;
use Illuminate\Support\Str;

/**
 * Upload resumable berpotongan (chunk). Dev menulis ke disk "media";
 * di produksi diganti presigned multipart URL langsung ke R2 (FR-INGEST-01).
 */
class UploadController extends Controller
{
    public function init(Request $request)
    {
        $cfg = config('quicklip.upload');
        $data = $request->validate([
            'filename' => ['required', 'string', 'max:255'],
            'size' => ['required', 'integer', 'min:1', 'max:'.$cfg['max_bytes']],
            'title' => ['nullable', 'string', 'max:200'],
        ], ['size.max' => 'Ukuran file maksimal '.round($cfg['max_bytes'] / 1024 ** 3).' GB.']);

        $ext = Str::lower(pathinfo($data['filename'], PATHINFO_EXTENSION));
        abort_unless(in_array($ext, $cfg['extensions'], true), 422, 'Format didukung: MP4, MOV, MKV, WebM.');
        // Batasi upload paralel per workspace supaya disk tidak bisa dipenuhi upload yang ditinggalkan.
        abort_if($this->workspace()->videos()->where('status', 'uploading')->count() >= $cfg['max_parallel'], 429,
            'Masih ada '.$cfg['max_parallel'].' upload yang belum selesai. Selesaikan atau hapus dulu.');

        $video = SourceVideo::create([
            'workspace_id' => $this->workspace()->id,
            'uploaded_by' => $request->user()->id,
            'origin' => 'upload',
            'title' => ($data['title'] ?? null) ?: Str::of(pathinfo($data['filename'], PATHINFO_FILENAME))->replace(['_', '-'], ' ')->squish()->limit(200, ''),
            'original_filename' => $data['filename'],
            'size_bytes' => $data['size'],
            'status' => 'uploading',
        ]);
        $video->update(['storage_key' => $video->dir()."/source.{$ext}"]);

        return response()->json([
            'video' => new VideoResource($video),
            'chunk_bytes' => $cfg['chunk_bytes'],
        ], 201);
    }

    public function chunk(Request $request, SourceVideo $video)
    {
        $this->ensureOwned($video);
        abort_unless($video->status === 'uploading', 409, 'Upload sudah selesai.');

        $index = (int) $request->validate(['index' => ['required', 'integer', 'min:0']], [], ['index' => 'potongan'])['index'];
        $chunkBytes = config('quicklip.upload.chunk_bytes');
        $body = $request->getContent();
        abort_if(strlen($body) === 0 || strlen($body) > $chunkBytes, 422, 'Ukuran potongan tidak valid.');

        $offset = $index * $chunkBytes;
        abort_if($offset + strlen($body) > $video->size_bytes, 422, 'Potongan melebihi ukuran file.');

        $part = Media::path($video->storage_key.'.part');
        if (! is_dir(dirname($part))) {
            mkdir(dirname($part), 0775, true);
        }
        $fh = fopen($part, 'c');
        fseek($fh, $offset);
        fwrite($fh, $body);
        fclose($fh);

        $video->update(['uploaded_bytes' => min($video->size_bytes, max($video->uploaded_bytes, $offset + strlen($body)))]);

        return response()->json(['uploaded_bytes' => $video->uploaded_bytes]);
    }

    public function complete(SourceVideo $video, VideoFinalizer $finalizer)
    {
        $this->ensureOwned($video);
        abort_unless($video->status === 'uploading', 409, 'Upload sudah selesai.');

        $part = Media::path($video->storage_key.'.part');
        abort_unless(is_file($part) && filesize($part) === (int) $video->size_bytes, 422, 'Upload belum lengkap.');
        rename($part, Media::path($video->storage_key));

        if ($error = $finalizer->finalize($video)) {
            return response()->json(['message' => $error, 'video' => new VideoResource($video)], 422);
        }

        return new VideoResource($video);
    }
}
