<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

#[Fillable(['role_key', 'allowed_menus_json', 'updated_by_user_id'])]
class RoleMenuPermission extends Model
{
    protected function casts(): array
    {
        return [
            'allowed_menus_json' => 'array',
        ];
    }

    public function updatedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'updated_by_user_id');
    }
}

