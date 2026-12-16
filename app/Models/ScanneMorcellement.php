<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class ScanneMorcellement extends Model
{
    public const NATURES = [
        'dt' => 'Dossier technique',
        'tf' => 'Titre foncier',
    ];

    protected $fillable = [
        'numero_tf',
        'nature',
        'fichier_pdf',
        'user_id',
    ];

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function natureLibelle(): string
    {
        return self::NATURES[$this->nature] ?? $this->nature;
    }
}
