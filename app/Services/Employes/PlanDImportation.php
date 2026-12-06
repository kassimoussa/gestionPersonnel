<?php

namespace App\Services\Employes;

/**
 * Ce que l'importation de la liste officielle ferait, établi sans rien écrire : la simulation l'affiche,
 * l'application le réalise.
 */
final readonly class PlanDImportation
{
    /**
     * @param  list<LigneDeLaListe>  $lignes  Les agents de la liste, qui deviennent chacun une fiche.
     * @param  list<string>  $alertes  Ce que la liste a de douteux (dates inexploitables…), sans bloquer l'importation.
     * @param  array<int, array{ancienne: string, donnees: array<string, mixed>}>  $reprises  Par numéro de la liste : la fiche existante qui lui correspond et les données qu'elle transmet (matricules, dispense, coordonnées).
     * @param  list<int>  $fichesAEffacer  Toutes les fiches existantes (celles qui sont reprises sont recréées) hors fiches de l'administrateur.
     * @param  list<array{nom: string, matricule_pointeuse: ?string}>  $fichesSupprimees  Les fiches existantes qui ne figurent pas dans la liste.
     * @param  list<int>  $comptesASupprimer
     * @param  list<string>  $comptesSupprimes  Les mêmes comptes, nommés pour le compte rendu.
     * @param  list<string>  $comptesConserves  Les administrateurs.
     * @param  list<string>  $fichesConservees  Les fiches liées aux comptes administrateurs.
     * @param  list<string>  $departementsACreer
     * @param  list<string>  $departementsASupprimer
     * @param  list<string>  $antennesACreer
     * @param  array<string, int>  $donneesLiees  Données supprimées avec les fiches : libellé → nombre.
     * @param  list<array{ancienne: string, matricule_pointeuse: ?string, candidats: list<array{numero: int, nom: string}>}>  $ambigus  Fiches dont la liste ne dit pas à qui elles correspondent.
     * @param  list<string>  $bloquants  Ce qui interdit d'appliquer l'importation.
     * @param  ?int  $directeurGeneral  Numéro, dans la liste, du directeur général.
     */
    public function __construct(
        public array $lignes,
        public array $alertes,
        public array $reprises,
        public array $fichesAEffacer,
        public array $fichesSupprimees,
        public array $comptesASupprimer,
        public array $comptesSupprimes,
        public array $comptesConserves,
        public array $fichesConservees,
        public array $departementsACreer,
        public array $departementsASupprimer,
        public array $antennesACreer,
        public array $donneesLiees,
        public array $ambigus,
        public array $bloquants,
        public ?int $directeurGeneral,
    ) {}

    /**
     * Vrai quand rien ne reste à trancher : ni fiche à confirmer, ni obstacle.
     */
    public function estApplicable(): bool
    {
        return $this->ambigus === [] && $this->bloquants === [];
    }
}
