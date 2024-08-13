<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class UserMedication extends Model
{
    protected $fillable = [
        'user_id',
        'rxcui',
        'drug_name',
        'base_names',
        'dose_form_group_names',
    ];

    protected $casts = [
        'base_names' => 'array',
        'dose_form_group_names' => 'array',
    ];

    /**
     * Get the user that owns the medication.
     */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
