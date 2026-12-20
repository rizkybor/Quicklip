<?php

namespace App\Http\Controllers;

use App\Services\Media;
use Illuminate\Http\Request;

/** Menyajikan file media lewat URL bertanda tangan (mendukung HTTP Range untuk seek video). */
class MediaController extends Controller
{
    public function show(Request $request)
    {
        $key = (string) $request->query('key');
        abort_if($key === '' || str_contains($key, '..'), 404);
        abort_unless(Media::disk()->exists($key), 404);

        $path = Media::path($key);
        if ($name = $request->query('name')) {
            return response()->download($path, basename($name));
        }

        return response()->file($path, ['Cache-Control' => 'private, max-age=600']);
    }
}
