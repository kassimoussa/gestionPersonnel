<?php

namespace App\Http\Requests;

use App\Models\Antenne;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * Paramètres de l'export des soldes de congé : les filtres de la liste des employés (recherche, statut,
 * antenne), dans l'adresse. Il est ouvert à ceux qui consultent les congés ; chacun n'y retrouve que
 * les employés de son périmètre.
 */
class SoldesCongesRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->peutConsulterConges() ?? false;
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'q' => ['nullable', 'string', 'max:100'],
            'statut' => ['nullable', Rule::in(['tous', 'actifs', 'inactifs'])],
            'antenne' => ['nullable', 'regex:/^(aucune|\d+)$/'],
        ];
    }

    public function recherche(): string
    {
        return trim((string) $this->input('q'));
    }

    public function statut(): string
    {
        return (string) ($this->input('statut') ?: 'tous');
    }

    /**
     * Vide pour toutes les antennes, « aucune » pour les employés sans antenne, ou l'identifiant d'une antenne.
     */
    public function antenne(): string
    {
        return (string) $this->input('antenne');
    }

    /**
     * Ce que dit le filtre d'antenne, pour la feuille d'informations ; null quand toutes sont retenues.
     */
    public function libelleAntenne(): ?string
    {
        return match (true) {
            $this->antenne() === 'aucune' => 'Sans antenne',
            ctype_digit($this->antenne()) => Antenne::find((int) $this->antenne())?->nom,
            default => null,
        };
    }
}
