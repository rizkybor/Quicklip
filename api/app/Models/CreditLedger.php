<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;

class CreditLedger extends Model
{
    use HasUuids;

    public const UPDATED_AT = null;

    protected $table = 'credit_ledger';

    protected $guarded = [];
}
