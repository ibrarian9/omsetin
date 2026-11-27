<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

#[Fillable([
    'order_id',
    'resi_sent_at',
    'delivered_to_cust_at',
    'delivered_in_app_at',
    'crm_order_at',
    'crm_repeat_at',
    'crm_fu_at',
    'crm_fu_db_at',
    'fu_week_1_at',
    'fu_week_2_at',
    'fu_week_3_at',
    'fu_week_4_at',
    'updated_by_user_id',
    'fu_notes',
])]
class OrderChecklist extends Model
{
    use HasFactory;

    protected function casts(): array
    {
        return [
            'resi_sent_at' => 'datetime',
            'delivered_to_cust_at' => 'datetime',
            'delivered_in_app_at' => 'datetime',
            'crm_order_at' => 'datetime',
            'crm_repeat_at' => 'datetime',
            'crm_fu_at' => 'datetime',
            'crm_fu_db_at' => 'datetime',
            'fu_week_1_at' => 'datetime',
            'fu_week_2_at' => 'datetime',
            'fu_week_3_at' => 'datetime',
            'fu_week_4_at' => 'datetime',
        ];
    }

    public function order(): BelongsTo
    {
        return $this->belongsTo(Order::class);
    }

    public function updatedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'updated_by_user_id');
    }
}
