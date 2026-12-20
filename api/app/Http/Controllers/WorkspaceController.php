<?php

namespace App\Http\Controllers;

use App\Http\Resources\PlanResource;
use App\Http\Resources\WorkspaceResource;
use App\Models\Plan;
use App\Models\Workspace;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

class WorkspaceController extends Controller
{
    public function show()
    {
        return new WorkspaceResource($this->workspace());
    }

    public function update(Request $request)
    {
        $data = $request->validate([
            'name' => ['sometimes', 'string', 'max:100'],
            // Custom vocabulary per workspace untuk akurasi transkrip (nama, istilah, slang).
            'custom_vocabulary' => ['sometimes', 'array', 'max:200'],
            'custom_vocabulary.*' => ['string', 'max:60'],
            'watermark_text' => ['sometimes', 'nullable', 'string', 'max:40'],
            'watermark_default' => ['sometimes', 'boolean'],
            'watermark_style' => ['sometimes', 'array'],
            'watermark_style.position' => ['sometimes', Rule::in(Workspace::WATERMARK_POSITIONS)],
            'watermark_style.size' => ['sometimes', 'numeric', 'between:2,10'],
            'watermark_style.opacity' => ['sometimes', 'integer', 'between:10,100'],
        ]);
        if (isset($data['watermark_style'])) {
            $data['watermark_style'] = array_merge($this->workspace()->watermarkStyle(), $data['watermark_style']);
        }
        if (array_key_exists('watermark_text', $data)) {
            $data['watermark_text'] = trim((string) $data['watermark_text']) ?: null;
        }
        $this->workspace()->update($data);

        return new WorkspaceResource($this->workspace()->fresh('plan'));
    }

    public function plans()
    {
        return PlanResource::collection(Plan::orderBy('sort')->get());
    }
}
