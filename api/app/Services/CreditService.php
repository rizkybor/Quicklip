<?php

namespace App\Services;

use App\Exceptions\InsufficientCredits;
use App\Models\CreditLedger;
use App\Models\Workspace;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;

/**
 * Saldo kredit tidak pernah di-update langsung: setiap perubahan adalah satu baris
 * credit_ledger di dalam transaksi dengan SELECT … FOR UPDATE pada workspaces (PRD § Aturan integritas).
 */
class CreditService
{
    public function grant(Workspace $ws, int $amount, string $note, ?Model $ref = null): CreditLedger
    {
        return $this->apply($ws, $amount, 'grant', $note, $ref);
    }

    public function topup(Workspace $ws, int $amount, string $note, ?Model $ref = null): CreditLedger
    {
        return $this->apply($ws, $amount, 'topup', $note, $ref);
    }

    /** Reserve kredit saat job mulai; gagal bila saldo tidak cukup. */
    public function consume(Workspace $ws, int $amount, string $note, ?Model $ref = null): CreditLedger
    {
        return $this->apply($ws, -$amount, 'consume', $note, $ref, requireBalance: true);
    }

    public function refund(Workspace $ws, int $amount, string $note, ?Model $ref = null): CreditLedger
    {
        return $this->apply($ws, $amount, 'refund', $note, $ref);
    }

    private function apply(Workspace $ws, int $delta, string $reason, string $note, ?Model $ref, bool $requireBalance = false): CreditLedger
    {
        return DB::transaction(function () use ($ws, $delta, $reason, $note, $ref, $requireBalance) {
            $locked = Workspace::whereKey($ws->id)->lockForUpdate()->firstOrFail();
            $balance = $locked->credit_balance + $delta;

            if ($requireBalance && $balance < 0) {
                throw new InsufficientCredits(needed: -$delta, available: $locked->credit_balance);
            }

            $locked->forceFill(['credit_balance' => $balance])->save();
            $ws->setRawAttributes($locked->getAttributes(), true);

            return CreditLedger::create([
                'workspace_id' => $ws->id,
                'delta' => $delta,
                'reason' => $reason,
                'ref_type' => $ref ? $ref->getMorphClass() : null,
                'ref_id' => $ref?->getKey(),
                'balance_after' => $balance,
                'note' => $note,
            ]);
        });
    }
}
