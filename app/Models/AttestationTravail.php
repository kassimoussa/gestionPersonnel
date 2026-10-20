<?php

namespace App\Models;

use App\Services\Documents\NumerotationAttestations;
use Database\Factories\AttestationTravailFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Facades\DB;

/**
 * Attestation de travail délivrée à un employé : chaque délivrance est numérotée et gardée au
 * registre, de sorte qu'on peut la télécharger de nouveau sans consommer un nouveau numéro.
 */
class AttestationTravail extends Model
{
    /** @use HasFactory<AttestationTravailFactory> */
    use HasFactory;

    protected $table = 'attestations_travail';

    protected $fillable = ['employe_id', 'annee', 'numero', 'delivree_par_id', 'date_attestation'];

    protected $casts = [
        'annee' => 'integer',
        'numero' => 'integer',
        'date_attestation' => 'datetime',
    ];

    public function employe(): BelongsTo
    {
        return $this->belongsTo(Employe::class);
    }

    public function delivreePar(): BelongsTo
    {
        return $this->belongsTo(User::class, 'delivree_par_id');
    }

    /**
     * Délivre une nouvelle attestation : elle prend le numéro suivant de l'année en cours.
     */
    public static function delivrerPour(Employe $employe, User $utilisateur): self
    {
        return DB::transaction(function () use ($employe, $utilisateur): self {
            $annee = (int) now()->year;

            return $employe->attestationsTravail()->create([
                'annee' => $annee,
                'numero' => app(NumerotationAttestations::class)->prochain($annee),
                'delivree_par_id' => $utilisateur->id,
                'date_attestation' => now(),
            ]);
        });
    }

    /**
     * Référence imprimée sur le document, numérotée par année civile comme le registre papier.
     */
    public function reference(): string
    {
        return sprintf('%d/%s', $this->numero, ParametresApplication::courants()->nom_application);
    }
}
