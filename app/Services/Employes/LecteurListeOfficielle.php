<?php

namespace App\Services\Employes;

use App\Services\LecteurClasseurXlsx;
use Carbon\CarbonImmutable;
use Illuminate\Support\Str;
use RuntimeException;

/**
 * Lit le classeur de la liste officielle des employés (colonnes NUM, NOM/PRENOM, Departement, FONCTION,
 * Date d'embauche) et en tire des lignes propres : noms en minuscules capitalisées, fonction nettoyée,
 * département corrigé, antenne déduite de la fonction et date d'embauche convertie.
 */
class LecteurListeOfficielle
{
    /** Le lieu de travail de ceux qui ne sont ni en antenne régionale ni détachés. */
    public const SIEGE = 'Siège';

    /** Le département des agents dont la case est vide dans la liste. */
    public const DEPARTEMENT_VIDE = 'Vide';

    /** Les antennes que la fonction peut citer (« Employée de bureau à Tadjourah »), avec leur nom exact. */
    private const ANTENNES = [
        'pk12' => 'PK12',
        'tadjourah' => 'Tadjourah',
        'obock' => 'Obock',
        'dikhil' => 'Dikhil',
        'arta' => 'Arta',
        'ali sabieh' => 'Ali Sabieh',
    ];

    /** Fautes de frappe de la liste : libellé comparé (sans accent ni casse) → libellé correct. */
    private const DEPARTEMENTS_CORRIGES = ['direction general' => 'Direction Générale'];

    public function __construct(private readonly LecteurClasseurXlsx $classeur) {}

    /**
     * @return array{lignes: list<LigneDeLaListe>, alertes: list<string>}
     *
     * @throws RuntimeException Quand les colonnes attendues sont introuvables.
     */
    public function lire(string $chemin): array
    {
        $rangees = $this->classeur->lignes($chemin);
        $colonnes = $this->colonnes($rangees);

        $lignes = [];
        $alertes = [];

        foreach (array_slice($rangees, $colonnes['rangee'] + 1) as $rangee) {
            $numero = trim($rangee[$colonnes['num']] ?? '');
            $nomComplet = $this->nettoyerLeTexte($rangee[$colonnes['nom']] ?? '');

            if (! ctype_digit($numero) || $nomComplet === '') {
                continue;
            }

            [$prenom, $nom] = $this->separerLeNom($nomComplet);
            $poste = $this->nettoyerLaFonction($rangee[$colonnes['fonction']] ?? '');
            $brut = trim($rangee[$colonnes['date']] ?? '');
            $date = $this->dateEmbauche($brut, "n° {$numero} {$prenom} {$nom}", $alertes);

            $lignes[] = new LigneDeLaListe(
                numero: (int) $numero,
                prenom: $prenom,
                nom: $nom,
                poste: $poste,
                departement: $this->departement($rangee[$colonnes['departement']] ?? ''),
                antenne: $this->antenne($poste),
                dateEmbauche: $date,
            );
        }

        return ['lignes' => $lignes, 'alertes' => $alertes];
    }

    /**
     * Repère la rangée d'en-têtes et la position de chaque colonne.
     *
     * @param  array<int, array<int, string>>  $rangees
     * @return array{rangee: int, num: int, nom: int, departement: int, fonction: int, date: int}
     */
    private function colonnes(array $rangees): array
    {
        foreach ($rangees as $index => $rangee) {
            $entetes = array_map(fn (string $valeur) => $this->cle($valeur), $rangee);
            $trouvees = [];

            foreach (['num' => 'num', 'nom' => 'nom prenom', 'departement' => 'departement', 'fonction' => 'fonction', 'date' => 'date d embauche'] as $role => $libelle) {
                $position = array_search($libelle, $entetes, true);

                if ($position === false) {
                    continue 2;
                }

                $trouvees[$role] = (int) $position;
            }

            return ['rangee' => $index, ...$trouvees];
        }

        throw new RuntimeException("En-têtes introuvables : le classeur doit comporter les colonnes « NUM », « NOM/PRENOM », « Departement », « FONCTION » et « Date d'embauche ».");
    }

    /**
     * « MOHAMED -YACIN HOUSSEIN SIID » donne le prénom Mohamed-Yacin et le nom Houssein Siid.
     *
     * @return array{0: string, 1: string}
     */
    private function separerLeNom(string $nomComplet): array
    {
        $propre = preg_replace('/\s*-\s*/u', '-', $nomComplet) ?? $nomComplet;
        $mots = explode(' ', mb_convert_case($propre, MB_CASE_TITLE, 'UTF-8'));

        $prenom = array_shift($mots);
        $nom = implode(' ', $mots);

        return [$prenom, $nom !== '' ? $nom : $prenom];
    }

    /**
     * « Conseiller à l"emploi » devient « Conseiller à l'emploi », « EmployéE de bureau » « Employée de bureau »,
     * « formateur » « Formateur ».
     */
    private function nettoyerLaFonction(string $fonction): string
    {
        $propre = str_replace(['"', '’'], "'", $this->nettoyerLeTexte($fonction));
        $propre = preg_replace_callback('/(?<=\p{Ll})\p{Lu}(?=\P{L}|$)/u', fn (array $lettre) => mb_strtolower($lettre[0]), $propre) ?? $propre;

        return mb_strtoupper(mb_substr($propre, 0, 1)).mb_substr($propre, 1);
    }

    private function departement(string $departement): string
    {
        $propre = $this->nettoyerLeTexte($departement);

        if ($propre === '') {
            return self::DEPARTEMENT_VIDE;
        }

        return self::DEPARTEMENTS_CORRIGES[$this->cle($propre)] ?? $propre;
    }

    /**
     * L'antenne que cite la fonction ; le siège quand elle n'en cite aucune ; aucune pour un agent détaché
     * dans une autre administration.
     */
    private function antenne(string $fonction): ?string
    {
        $cle = $this->cle($fonction);

        if (preg_match('/\bdetache/', $cle) === 1) {
            return null;
        }

        foreach (self::ANTENNES as $motif => $nom) {
            if (preg_match('/\b'.preg_quote($motif, '/').'\b/', $cle) === 1) {
                return $nom;
            }
        }

        return self::SIEGE;
    }

    /**
     * Un numéro de série Excel donne la date ; « Fonctionnaire » (agent de l'État, sans date d'embauche), une case vide,
     * une année seule ou un texte illisible laissent la date vide, et les trois derniers cas sont signalés.
     *
     * @param  list<string>  $alertes
     */
    private function dateEmbauche(string $brut, string $agent, array &$alertes): ?CarbonImmutable
    {
        if (mb_strtolower($brut) === 'fonctionnaire') {
            return null;
        }

        $date = null;

        if (ctype_digit($brut) && ((int) $brut < 1900 || (int) $brut > 2100)) {
            $date = CarbonImmutable::create(1899, 12, 30)->addDays((int) $brut);
        } elseif (preg_match('#^(\d{1,2})/(\d{1,2})/(\d{4})$#', $brut, $morceaux) === 1 && checkdate((int) $morceaux[2], (int) $morceaux[1], (int) $morceaux[3])) {
            $date = CarbonImmutable::create((int) $morceaux[3], (int) $morceaux[2], (int) $morceaux[1]);
        }

        if ($date === null || $date->year < 1950 || $date->isFuture()) {
            $lu = $brut === '' ? 'case vide' : "« {$brut} »";
            $alertes[] = "Date d'embauche non reprise : {$agent} ({$lu})";

            return null;
        }

        return $date->startOfDay();
    }

    private function nettoyerLeTexte(string $texte): string
    {
        return trim(preg_replace('/\s+/u', ' ', $texte) ?? $texte);
    }

    /**
     * Texte comparable : sans accent ni casse, ponctuation remplacée par des espaces.
     */
    private function cle(string $texte): string
    {
        return trim(preg_replace('/[^a-z0-9]+/', ' ', mb_strtolower(Str::ascii($texte))) ?? '');
    }
}
