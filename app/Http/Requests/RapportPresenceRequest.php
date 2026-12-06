<?php

namespace App\Http\Requests;

use App\Models\Antenne;
use App\Services\Pointages\RapportPresence;
use Carbon\CarbonImmutable;
use Illuminate\Contracts\Validation\Validator;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * Paramètres des exports du rapport de présence (PDF, Excel) : les mêmes que ceux de la page, dans
 * l'adresse. Seuls les comptes qui consultent la présence peuvent exporter.
 */
class RapportPresenceRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->peutConsulterPresence() ?? false;
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'du' => ['required', 'date_format:Y-m-d'],
            'au' => ['required', 'date_format:Y-m-d', 'after_or_equal:du'],
            'departement' => ['nullable', 'integer'],
            'antenne' => ['nullable', 'integer'],
            'q' => ['nullable', 'string', 'max:100'],
            'filtre' => ['nullable', Rule::in([RapportPresence::FILTRE_TOUS, RapportPresence::FILTRE_ANOMALIES])],
        ];
    }

    /**
     * @return array<int, callable>
     */
    public function after(): array
    {
        return [function (Validator $validateur): void {
            if ($validateur->errors()->isNotEmpty()) {
                return;
            }

            if ($this->debut()->diffInDays($this->fin()) + 1 > RapportPresence::JOURS_MAXIMUM) {
                $validateur->errors()->add('au', sprintf('La période ne peut pas dépasser %d jours.', RapportPresence::JOURS_MAXIMUM));
            }
        }];
    }

    public function debut(): CarbonImmutable
    {
        return CarbonImmutable::createFromFormat('!Y-m-d', (string) $this->input('du'));
    }

    public function fin(): CarbonImmutable
    {
        return CarbonImmutable::createFromFormat('!Y-m-d', (string) $this->input('au'));
    }

    /**
     * Le mois visé quand la période est exactement un mois civil (du 1er au dernier jour) : c'est le cas
     * de l'export mensuel des absences, que l'on lance avec « Mois précédent ». Null pour toute autre période.
     */
    public function moisComplet(): ?CarbonImmutable
    {
        $debut = $this->debut();

        return $debut->isSameDay($debut->startOfMonth()) && $this->fin()->isSameDay($debut->endOfMonth()) ? $debut : null;
    }

    public function departementId(): ?int
    {
        return (int) $this->input('departement') ?: null;
    }

    public function antenneId(): ?int
    {
        return (int) $this->input('antenne') ?: null;
    }

    /**
     * Nom de l'antenne choisie, quand le rapport est restreint à l'une d'elles.
     */
    public function libelleAntenne(): ?string
    {
        return $this->antenneId() ? Antenne::find($this->antenneId())?->nom : null;
    }

    public function recherche(): string
    {
        return trim((string) $this->input('q'));
    }

    public function filtre(): string
    {
        return (string) ($this->input('filtre') ?: RapportPresence::FILTRE_TOUS);
    }

    public function seulementAnomalies(): bool
    {
        return $this->filtre() === RapportPresence::FILTRE_ANOMALIES;
    }

    /**
     * Nom du département choisi, ou la portée de l'utilisateur quand aucun ne l'est.
     */
    public function libellePerimetre(): string
    {
        $departement = $this->departementId()
            ? $this->user()->departementsSupervises()->whereKey($this->departementId())->first()
            : null;

        return $departement?->nom ?? ($this->user()->estDg() ? 'Tous les départements' : 'Tous mes départements');
    }

    /**
     * Le rapport de l'utilisateur, avec les filtres de la demande.
     *
     * @return array{lignes: array<int, array<string, mixed>>, synthese: array<string, mixed>, joursSansDonnees: CarbonImmutable[]}
     */
    public function rapport(RapportPresence $rapportPresence): array
    {
        return $rapportPresence->consulter(
            $this->user(),
            $this->debut(),
            $this->fin(),
            $this->departementId(),
            $this->recherche(),
            $this->filtre(),
            $this->antenneId(),
        );
    }

    /**
     * Les jours de la période, du premier au dernier.
     *
     * @return CarbonImmutable[]
     */
    public function jours(): array
    {
        $jours = [];

        for ($jour = $this->debut(); $jour->lessThanOrEqualTo($this->fin()); $jour = $jour->addDay()) {
            $jours[] = $jour;
        }

        return $jours;
    }
}
