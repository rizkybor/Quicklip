<?php

namespace App\Http\Controllers;

use App\Services\DescriptionTemplates;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;

class DescriptionTemplateController extends Controller
{
    public function index(DescriptionTemplates $templates): JsonResponse
    {
        return response()->json(['data' => $templates->forWorkspace($this->workspace())]);
    }

    /** Simpan seluruh daftar template buatan workspace (menggantikan yang lama). */
    public function update(Request $request, DescriptionTemplates $templates): JsonResponse
    {
        $data = $request->validate([
            'templates' => ['present', 'array', 'max:'.config('quicklip.description_template_limit')],
            'templates.*.id' => ['nullable', 'string', 'max:40'],
            'templates.*.name' => ['required', 'string', 'max:60'],
            'templates.*.body' => ['required', 'string', 'max:2000'],
        ]);

        $workspace = $this->workspace();
        $workspace->update([
            'description_templates' => array_map(fn (array $t) => [
                'id' => $t['id'] ?? 'c_'.Str::lower(Str::random(8)),
                'name' => trim($t['name']),
                'body' => trim($t['body']),
            ], $data['templates']),
        ]);

        return response()->json(['data' => $templates->forWorkspace($workspace)]);
    }
}
