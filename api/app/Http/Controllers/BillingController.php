<?php

namespace App\Http\Controllers;

use App\Http\Resources\WorkspaceResource;
use App\Models\Clip;
use App\Models\Payment;
use App\Models\Plan;
use App\Models\Subscription;
use App\Models\Workspace;
use App\Services\CreditService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * FR-BILL. Mode mock mensimulasikan Midtrans/Xendit: checkout langsung lunas via webhook internal.
 * Webhook idempotent lewat unique gateway_ref.
 */
class BillingController extends Controller
{
    public function ledger()
    {
        return response()->json([
            'data' => $this->workspace()->ledger()->latest('created_at')->limit(100)
                ->get(['id', 'delta', 'reason', 'note', 'balance_after', 'created_at']),
        ]);
    }

    public function checkout(Request $request, CreditService $credits)
    {
        abort_unless(config('quicklip.payment_mock'), 501, 'Payment gateway belum dikonfigurasi.');
        $this->ensureOwner($request);
        $data = $request->validate(['plan' => ['required', 'in:creator,pro,agency'], 'interval' => ['in:month,year']]);
        $plan = Plan::code($data['plan']);
        $yearly = ($data['interval'] ?? 'month') === 'year';
        $amount = $yearly ? (int) round($plan->price_idr * 12 * 0.8) : $plan->price_idr; // tahunan diskon 20%

        $payment = Payment::create([
            'workspace_id' => $this->workspace()->id,
            'amount_idr' => $amount,
            'purpose' => 'subscription',
            'plan_id' => $plan->id,
            'gateway' => 'mock',
            'gateway_ref' => 'MOCK-'.Str::upper(Str::random(12)),
            'status' => 'pending',
            'raw' => ['interval' => $yearly ? 'year' : 'month'],
        ]);
        $this->settle($payment, $credits);

        return new WorkspaceResource($this->workspace()->fresh('plan'));
    }

    public function topup(Request $request, CreditService $credits)
    {
        abort_unless(config('quicklip.payment_mock'), 501, 'Payment gateway belum dikonfigurasi.');
        $this->ensureOwner($request);
        abort_if($this->workspace()->isFree(), 403, 'Top-up kredit tersedia untuk plan berbayar.');
        $cfg = config('quicklip.topup');

        $payment = Payment::create([
            'workspace_id' => $this->workspace()->id,
            'amount_idr' => $cfg['price_idr'],
            'purpose' => 'topup',
            'gateway' => 'mock',
            'gateway_ref' => 'MOCK-'.Str::upper(Str::random(12)),
            'status' => 'pending',
        ]);
        $this->settle($payment, $credits);

        return new WorkspaceResource($this->workspace()->fresh('plan'));
    }

    /** Hanya pemilik workspace yang boleh mengubah plan atau membeli kredit. */
    private function ensureOwner(Request $request): void
    {
        abort_unless($request->attributes->get('workspace_role') === 'owner', 403, 'Hanya pemilik workspace yang bisa mengatur pembayaran.');
    }

    /** Webhook gateway (idempotent). Mock: {gateway_ref, status}. */
    public function webhook(Request $request, CreditService $credits)
    {
        $payment = Payment::where('gateway_ref', $request->input('gateway_ref'))->firstOrFail();
        if ($request->input('status') === 'paid') {
            $this->settle($payment, $credits);
        }

        return response()->json(['ok' => true]);
    }

    private function settle(Payment $payment, CreditService $credits): void
    {
        DB::transaction(function () use ($payment, $credits) {
            $locked = Payment::whereKey($payment->id)->lockForUpdate()->first();
            if ($locked->status === 'paid') {
                return; // sudah diproses: webhook dikirim ulang
            }
            $locked->update(['status' => 'paid', 'paid_at' => now()]);
            $ws = $locked->workspace_id === $this->workspace()->id ? $this->workspace() : Workspace::find($locked->workspace_id);

            if ($locked->purpose === 'topup') {
                $credits->topup($ws, config('quicklip.topup.credits'), 'Top-up 100 menit', $locked);

                return;
            }

            $plan = $locked->plan;
            $interval = $locked->raw['interval'] ?? 'month';
            $ws->subscriptions()->where('status', 'active')->update(['status' => 'canceled']);
            Subscription::create([
                'workspace_id' => $ws->id,
                'plan_id' => $plan->id,
                'status' => 'active',
                'interval' => $interval,
                'period_start' => now(),
                'period_end' => $interval === 'year' ? now()->addYear() : now()->addMonth(),
                'gateway' => $locked->gateway,
                'gateway_ref' => $locked->gateway_ref,
            ]);
            $ws->update(['plan_id' => $plan->id]);
            // Render final lama dibuat dengan aturan plan sebelumnya (watermark/resolusi): render ulang saat dibutuhkan.
            Clip::where('workspace_id', $ws->id)->update(['final_stale' => true]);
            $credits->grant($ws, $plan->monthly_credits, "Kredit bulanan plan {$plan->name}", $locked);
        });
    }
}
