<?php

namespace App\Enums;

/**
 * Étapes du circuit de congé, tel qu'il se déroule à l'ANEFIP : l'employé rapporte
 * sa lettre visée par son chef, le service du personnel saisit la demande et établit
 * l'attestation, le directeur général la signe et le congé est acté.
 */
enum StatutConge: string
{
    case AttestationASigner = 'attestation_a_signer';
    case Acte = 'acte';
    case Refuse = 'refuse';
    case Annule = 'annule';

    public function libelle(): string
    {
        return match ($this) {
            self::AttestationASigner => 'Attestation à faire signer',
            self::Acte => 'Congé acté',
            self::Refuse => 'Refusé',
            self::Annule => 'Annulé',
        };
    }

    /**
     * Ce qu'il reste à faire, affiché au service du personnel.
     */
    public function prochaineEtape(): ?string
    {
        return match ($this) {
            self::AttestationASigner => 'Faire signer l\'attestation, puis enregistrer la signature',
            default => null,
        };
    }

    /**
     * Le congé est acquis : il est décompté du solde de l'employé.
     */
    public function estActe(): bool
    {
        return $this === self::Acte;
    }

    /**
     * La demande suit son cours : elle réserve le solde sans le consommer.
     */
    public function estEnCours(): bool
    {
        return $this === self::AttestationASigner;
    }

    public function estClos(): bool
    {
        return in_array($this, [self::Refuse, self::Annule], true);
    }

    /**
     * Variante du composant <x-badge> (système de badges commun à toute l'application).
     */
    public function varianteBadge(): string
    {
        return match ($this) {
            self::AttestationASigner => 'attention',
            self::Acte => 'succes',
            self::Refuse => 'danger',
            self::Annule => 'neutre',
        };
    }

    /** @return self[] */
    public static function enCours(): array
    {
        return [self::AttestationASigner];
    }

    /** @return string[] */
    public static function valeurs(): array
    {
        return array_column(self::cases(), 'value');
    }
}
