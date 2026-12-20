<?php

namespace App\Exceptions;

use Illuminate\Http\JsonResponse;
use RuntimeException;

class InsufficientCredits extends RuntimeException
{
    public function __construct(public readonly int $needed, public readonly int $available)
    {
        parent::__construct("Kredit tidak cukup: butuh {$needed} menit, tersisa {$available} menit.");
    }

    public function render(): JsonResponse
    {
        return response()->json([
            'message' => $this->getMessage(),
            'code' => 'insufficient_credits',
            'needed' => $this->needed,
            'available' => $this->available,
        ], 402);
    }
}
