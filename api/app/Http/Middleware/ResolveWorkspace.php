<?php

namespace App\Http\Middleware;

use App\Models\Workspace;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Menentukan workspace aktif (header X-Workspace atau current_workspace_id user),
 * memastikan user anggota workspace itu, dan menolak mutasi oleh role viewer.
 */
class ResolveWorkspace
{
    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();
        $id = $request->header('X-Workspace') ?: $user->current_workspace_id;

        $workspace = $id ? $user->workspaces()->with('plan')->find($id) : null;
        abort_if(! $workspace, 403, 'Kamu bukan anggota workspace ini.');

        $role = $workspace->pivot->role;
        if ($role === 'viewer' && ! $request->isMethodSafe()) {
            abort(403, 'Role viewer hanya bisa melihat.');
        }

        app()->instance(Workspace::class, $workspace);
        $request->attributes->set('workspace_role', $role);

        return $next($request);
    }
}
