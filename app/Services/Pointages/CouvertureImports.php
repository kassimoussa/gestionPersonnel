<?php

namespace App\Services\Pointages;

use App\Enums\SourcePointage;
use App\Models\Pointage;
use Carbon\CarbonImmutable;

/**
 * Jusqu'où les pointages de la pointeuse ont été importés. L'import se fait une fois par semaine : passé
 * ce rythme, le dernier jour importé est jugé trop ancien et l'application rappelle d'importer.
 */
class CouvertureImports
{
    /** Rythme attendu entre deux imports, en jours : une semaine. */
    public const JOURS_ENTRE_IMPORTS = 7;

    /**
     * Dernier jour qui a des pointages importés, quel que soit l'employé. Les saisies manuelles ne comptent
     * pas : elles corrigent un employé, elles ne prouvent pas que la pointeuse a été importée.
     */
    public function dernierJourImporte(): ?CarbonImmutable
    {
        $date = Pointage::query()->where('source', SourcePointage::Import)->max('date');

        return $date === null ? null : CarbonImmutable::parse($date)->startOfDay();
    }

    /**
     * Jours écoulés depuis le dernier jour importé, ou null si rien n'a jamais été importé.
     */
    public function joursDepuisLeDernierImport(): ?int
    {
        $dernier = $this->dernierJourImporte();

        return $dernier === null ? null : max(0, (int) $dernier->diffInDays(CarbonImmutable::today()));
    }

    /**
     * Rien n'a jamais été importé, ou le dernier jour importé date de plus d'une semaine.
     */
    public function estEnRetard(): bool
    {
        $jours = $this->joursDepuisLeDernierImport();

        return $jours === null || $jours > self::JOURS_ENTRE_IMPORTS;
    }
}
