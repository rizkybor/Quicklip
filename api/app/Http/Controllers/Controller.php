<?php

namespace App\Http\Controllers;

use App\Models\Workspace;
use Illuminate\Database\Eloquent\Model;

abstract class Controller
{
    protected function workspace(): Workspace
    {
        return app(Workspace::class);
    }

    /** Semua resource tenant wajib milik workspace aktif. */
    protected function ensureOwned(Model $model): void
    {
        abort_unless($model->getAttribute('workspace_id') === $this->workspace()->id, 404);
    }
}
