<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class MyIdPayout extends Model
{
    use HasFactory;

    protected $table = 'my_id_payouts';

    protected $fillable = [
        'my_id_code',
        'user_id',
        'payout_month',
        'total_offers',
        'offers_usd',
        'offers_bdt',
        'extra_usd',
        'extra_bdt',
        'held_usd',
        'held_bdt',
        'net60_pending_usd',
        'net60_pending_bdt',
        'payable_usd',
        'payable_bdt',
        'paid_usd',
        'paid_bdt',
        'hold_breakdown',
        'period_start',
        'period_end',
        'net30_release_date',
        'net60_release_date',
        'total_usd',
        'total_bdt',
        'payment_method',
        'payment_details',
        'status',
        'admin_notes',
        'payment_reference',
        'completed_at',
        'completed_by',
    ];

    protected function casts(): array
    {
        return [
            'payment_details' => 'array',
            'hold_breakdown' => 'array',
            'total_offers' => 'integer',
            'offers_usd' => 'decimal:4',
            'offers_bdt' => 'decimal:4',
            'extra_usd' => 'decimal:4',
            'extra_bdt' => 'decimal:4',
            'held_usd' => 'decimal:4',
            'held_bdt' => 'decimal:4',
            'net60_pending_usd' => 'decimal:4',
            'net60_pending_bdt' => 'decimal:4',
            'payable_usd' => 'decimal:4',
            'payable_bdt' => 'decimal:4',
            'paid_usd' => 'decimal:4',
            'paid_bdt' => 'decimal:4',
            'total_usd' => 'decimal:2',
            'total_bdt' => 'decimal:2',
            'period_start' => 'date',
            'period_end' => 'date',
            'net30_release_date' => 'date',
            'net60_release_date' => 'date',
            'completed_at' => 'datetime',
        ];
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class, 'user_id');
    }

    public function myId(): BelongsTo
    {
        return $this->belongsTo(MyId::class, 'my_id_code', 'my_id_code');
    }

    public function completedByAdmin(): BelongsTo
    {
        return $this->belongsTo(User::class, 'completed_by');
    }
}
