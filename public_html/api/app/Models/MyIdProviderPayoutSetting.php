<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class MyIdProviderPayoutSetting extends Model
{
    use HasFactory;

    protected $table = 'my_id_provider_payout_settings';

    protected $fillable = [
        'provider_key',
        'provider_name',
        'payout_term_days',
        'is_held',
        'hold_reason',
        'updated_by',
    ];

    protected function casts(): array
    {
        return [
            'payout_term_days' => 'integer',
            'is_held' => 'boolean',
        ];
    }
}
