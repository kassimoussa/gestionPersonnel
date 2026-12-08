<?php

namespace App\Models;

use Database\Factories\PassagePointeuseFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Un passage de badge lu à la pointeuse (qui, quand). Le pointage de la journée n'en retient que le premier et le
 * dernier ; ici sont gardés tous, ceux de la pause compris.
 */
class PassagePointeuse extends Model
{
    /** @use HasFactory<PassagePointeuseFactory> */
    use HasFactory;

    public const UPDATED_AT = null;

    protected $table = 'passages_pointeuse';

    protected $fillable = ['employe_id', 'moment'];

    protected $casts = [
        'moment' => 'datetime',
    ];

    public function employe(): BelongsTo
    {
        return $this->belongsTo(Employe::class);
    }
}
