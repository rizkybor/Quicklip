<?php

namespace App\Services;

use App\Models\BrandKit;
use App\Models\Plan;
use App\Models\User;
use App\Models\Workspace;
use App\Models\WorkspaceMember;
use Illuminate\Support\Facades\DB;

class WorkspaceProvisioner
{
    public function __construct(private CreditService $credits) {}

    /** FR-AUTH-02: setiap user punya 1 workspace default di plan Free. */
    public function createDefault(User $user): Workspace
    {
        return DB::transaction(function () use ($user) {
            $plan = Plan::code('free');
            $ws = Workspace::create([
                'name' => 'Workspace '.strtok($user->name, ' '),
                'owner_id' => $user->id,
                'plan_id' => $plan->id,
            ]);
            WorkspaceMember::create(['workspace_id' => $ws->id, 'user_id' => $user->id, 'role' => 'owner']);
            BrandKit::create(['workspace_id' => $ws->id, 'colors' => ['active' => '#C8F542', 'text' => '#FFFFFF']]);
            $user->forceFill(['current_workspace_id' => $ws->id])->save();
            $this->credits->grant($ws, $plan->monthly_credits, "Kredit bulanan plan {$plan->name}");

            return $ws;
        });
    }
}
