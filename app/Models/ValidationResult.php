<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class ValidationResult extends Model
{
    // Tabel validation_results cuma punya created_at (gak ada updated_at), biar Eloquent gak error
    public const UPDATED_AT = null;

    protected $fillable = [
        'app_version_id',
        'stack_rule_id',
        'status',
        'message',
        'suggestion',
    ];

    // Relasi ke versi aplikasi yg dicek
    public function appVersion(): BelongsTo
    {
        return $this->belongsTo(AppVersion::class);
    }

    // Relasi ke aturan stack (bisa null klo rule-nya dihapus admin)
    public function stackRule(): BelongsTo
    {
        return $this->belongsTo(StackRule::class);
    }
}
