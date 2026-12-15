<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class MyIdExtraEarning extends Model
{
    use HasFactory;

    protected $table = 'my_id_extra_earnings';

    protected $fillable = [
        'my_id_id',
        'my_id_code',
        'earning_month',
        'amount_usd',
        'usd_bdt_rate',
        'amount_bdt',
        'note',
        'created_by',
    ];

    protected function casts(): array
    {
        return [
            'amount_usd' => 'decimal:4',
            'usd_bdt_rate' => 'decimal:2',
            'amount_bdt' => 'decimal:4',
        ];
    }

    public function myId(): BelongsTo
    {
        return $this->belongsTo(MyId::class, 'my_id_id');
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }
}
