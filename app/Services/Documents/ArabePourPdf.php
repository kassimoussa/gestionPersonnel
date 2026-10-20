<?php

namespace App\Services\Documents;

/**
 * Met le texte arabe en état d'être imprimé par dompdf, qui dessine les caractères de gauche
 * à droite, dans l'ordre où on les lui donne, sans relier les lettres : chaque lettre est
 * remplacée par sa forme isolée, initiale, médiane ou finale, puis la ligne est remise dans
 * l'ordre visuel. Le chiffres et le latin gardent leur sens de lecture.
 */
class ArabePourPdf
{
    /**
     * Formes de présentation (bloc Unicode FE70–FEFC) de chaque lettre :
     * isolée, finale, initiale, médiane. Une lettre sans forme initiale ne se relie
     * pas à la suivante.
     *
     * @var array<int, array{0: int, 1: int|null, 2: int|null, 3: int|null}>
     */
    private const FORMES = [
        0x0621 => [0xFE80, null, null, null],
        0x0622 => [0xFE81, 0xFE82, null, null],
        0x0623 => [0xFE83, 0xFE84, null, null],
        0x0624 => [0xFE85, 0xFE86, null, null],
        0x0625 => [0xFE87, 0xFE88, null, null],
        0x0626 => [0xFE89, 0xFE8A, 0xFE8B, 0xFE8C],
        0x0627 => [0xFE8D, 0xFE8E, null, null],
        0x0628 => [0xFE8F, 0xFE90, 0xFE91, 0xFE92],
        0x0629 => [0xFE93, 0xFE94, null, null],
        0x062A => [0xFE95, 0xFE96, 0xFE97, 0xFE98],
        0x062B => [0xFE99, 0xFE9A, 0xFE9B, 0xFE9C],
        0x062C => [0xFE9D, 0xFE9E, 0xFE9F, 0xFEA0],
        0x062D => [0xFEA1, 0xFEA2, 0xFEA3, 0xFEA4],
        0x062E => [0xFEA5, 0xFEA6, 0xFEA7, 0xFEA8],
        0x062F => [0xFEA9, 0xFEAA, null, null],
        0x0630 => [0xFEAB, 0xFEAC, null, null],
        0x0631 => [0xFEAD, 0xFEAE, null, null],
        0x0632 => [0xFEAF, 0xFEB0, null, null],
        0x0633 => [0xFEB1, 0xFEB2, 0xFEB3, 0xFEB4],
        0x0634 => [0xFEB5, 0xFEB6, 0xFEB7, 0xFEB8],
        0x0635 => [0xFEB9, 0xFEBA, 0xFEBB, 0xFEBC],
        0x0636 => [0xFEBD, 0xFEBE, 0xFEBF, 0xFEC0],
        0x0637 => [0xFEC1, 0xFEC2, 0xFEC3, 0xFEC4],
        0x0638 => [0xFEC5, 0xFEC6, 0xFEC7, 0xFEC8],
        0x0639 => [0xFEC9, 0xFECA, 0xFECB, 0xFECC],
        0x063A => [0xFECD, 0xFECE, 0xFECF, 0xFED0],
        0x0641 => [0xFED1, 0xFED2, 0xFED3, 0xFED4],
        0x0642 => [0xFED5, 0xFED6, 0xFED7, 0xFED8],
        0x0643 => [0xFED9, 0xFEDA, 0xFEDB, 0xFEDC],
        0x0644 => [0xFEDD, 0xFEDE, 0xFEDF, 0xFEE0],
        0x0645 => [0xFEE1, 0xFEE2, 0xFEE3, 0xFEE4],
        0x0646 => [0xFEE5, 0xFEE6, 0xFEE7, 0xFEE8],
        0x0647 => [0xFEE9, 0xFEEA, 0xFEEB, 0xFEEC],
        0x0648 => [0xFEED, 0xFEEE, null, null],
        0x0649 => [0xFEEF, 0xFEF0, null, null],
        0x064A => [0xFEF1, 0xFEF2, 0xFEF3, 0xFEF4],
    ];

    /**
     * Ligatures lam + alef, d'après l'alef : forme isolée puis forme finale.
     *
     * @var array<int, array{0: int, 1: int}>
     */
    private const LIGATURES_LAM_ALEF = [
        0x0622 => [0xFEF5, 0xFEF6],
        0x0623 => [0xFEF7, 0xFEF8],
        0x0625 => [0xFEF9, 0xFEFA],
        0x0627 => [0xFEFB, 0xFEFC],
    ];

    private const LAM = 0x0644;

    private const DROITE_A_GAUCHE = 'R';

    private const GAUCHE_A_DROITE = 'L';

    private const NEUTRE = 'N';

    /**
     * Une ligne arabe prête à être dessinée de gauche à droite. Un texte sans arabe est rendu tel quel.
     */
    public function visuel(string $texte): string
    {
        if (preg_match('/\p{Arabic}/u', $texte) !== 1) {
            return $texte;
        }

        $unites = $this->resoudreLesNeutres($this->unites($texte));

        return $this->ordonner($unites);
    }

    /**
     * Coupe le texte par mots à la largeur demandée, dans l'ordre de lecture, puis met
     * chaque ligne dans l'ordre visuel.
     *
     * @return string[]
     */
    public function lignes(string $texte, int $largeurMaximale): array
    {
        return array_map(fn (string $ligne) => $this->visuel($ligne), $this->coupe($texte, $largeurMaximale));
    }

    /**
     * Coupe le texte par mots à la largeur demandée, en nombre de caractères. Sert aussi au
     * français : les deux colonnes d'un en-tête bilingue passent alors à la ligne au même endroit
     * que ce qu'on en attend, et leurs lignes se comptent.
     *
     * @return string[]
     */
    public function coupe(string $texte, int $largeurMaximale): array
    {
        $lignes = [];
        $courante = '';

        foreach ($this->mots($texte) as $mot) {
            $candidate = $courante === '' ? $mot : $courante.' '.$mot;

            if ($courante !== '' && mb_strlen($candidate) > $largeurMaximale) {
                $lignes[] = $courante;
                $courante = $mot;
            } else {
                $courante = $candidate;
            }
        }

        if ($courante !== '') {
            $lignes[] = $courante;
        }

        return $lignes;
    }

    /**
     * Répartit le texte par mots sur le nombre de lignes demandé, de longueurs voisines, pour
     * qu'une traduction occupe autant de lignes que son original. Il n'y a jamais plus de
     * lignes que de mots.
     *
     * @return string[]
     */
    public function equilibre(string $texte, int $nombreLignes): array
    {
        $restants = $this->mots($texte);
        $nombreLignes = max(1, min($nombreLignes, count($restants)));
        $lignes = [];

        for ($reste = $nombreLignes; $reste >= 1 && $restants !== []; $reste--) {
            if ($reste === 1) {
                $lignes[] = implode(' ', $restants);

                break;
            }

            $cible = (int) ceil(mb_strlen(implode(' ', $restants)) / $reste);
            $courante = [array_shift($restants)];

            while (count($restants) > $reste - 1 && mb_strlen(implode(' ', [...$courante, $restants[0]])) <= $cible) {
                $courante[] = array_shift($restants);
            }

            $lignes[] = implode(' ', $courante);
        }

        return $lignes;
    }

    /**
     * @return string[]
     */
    private function mots(string $texte): array
    {
        return preg_split('/\s+/u', trim($texte), -1, PREG_SPLIT_NO_EMPTY) ?: [];
    }

    /**
     * Découpe le texte en unités qui gardent leur sens de lecture, les lettres arabes
     * étant déjà remplacées par leur forme reliée. Un signe voyelle suit sa lettre.
     *
     * @return array<int, array{t: string, s: string}>
     */
    private function unites(string $texte): array
    {
        $codes = array_map('mb_ord', mb_str_split($texte));
        $total = count($codes);
        $unites = [];
        $precedentSeRelie = false;

        for ($i = 0; $i < $total; $i++) {
            $code = $codes[$i];

            if ($unites !== [] && $this->estSigneVoyelle($code)) {
                $unites[count($unites) - 1]['t'] .= mb_chr($code);

                continue;
            }

            if (! isset(self::FORMES[$code])) {
                $unites[] = ['t' => mb_chr($code), 's' => $this->sensDe($code)];
                $precedentSeRelie = false;

                continue;
            }

            $suivant = $this->lettreSuivante($codes, $i);

            if ($code === self::LAM && $suivant !== null && isset(self::LIGATURES_LAM_ALEF[$codes[$suivant]])) {
                $formes = self::LIGATURES_LAM_ALEF[$codes[$suivant]];
                $unites[] = ['t' => mb_chr($precedentSeRelie ? $formes[1] : $formes[0]), 's' => self::DROITE_A_GAUCHE];
                $precedentSeRelie = false;
                $i = $suivant;

                continue;
            }

            $formes = self::FORMES[$code];
            $sePeutRelierAuSuivant = $formes[2] !== null && $suivant !== null && self::FORMES[$codes[$suivant]][1] !== null;
            $sePeutRelierAuPrecedent = $precedentSeRelie && $formes[1] !== null;

            $forme = match (true) {
                $sePeutRelierAuPrecedent && $sePeutRelierAuSuivant => $formes[3],
                $sePeutRelierAuPrecedent => $formes[1],
                $sePeutRelierAuSuivant => $formes[2],
                default => $formes[0],
            };

            $unites[] = ['t' => mb_chr($forme), 's' => self::DROITE_A_GAUCHE];
            $precedentSeRelie = $formes[2] !== null;
        }

        return $unites;
    }

    /**
     * Index de la lettre arabe qui suit, en passant les signes voyelles ; null si le
     * caractère suivant n'est pas une lettre arabe.
     *
     * @param  int[]  $codes
     */
    private function lettreSuivante(array $codes, int $position): ?int
    {
        for ($j = $position + 1; $j < count($codes); $j++) {
            if ($this->estSigneVoyelle($codes[$j])) {
                continue;
            }

            return isset(self::FORMES[$codes[$j]]) ? $j : null;
        }

        return null;
    }

    private function estSigneVoyelle(int $code): bool
    {
        return ($code >= 0x064B && $code <= 0x065F) || $code === 0x0670;
    }

    private function sensDe(int $code): string
    {
        $caractere = mb_chr($code);

        return match (true) {
            preg_match('/\p{Nd}/u', $caractere) === 1 => self::GAUCHE_A_DROITE,
            preg_match('/\p{Arabic}/u', $caractere) === 1 && preg_match('/\p{L}/u', $caractere) === 1 => self::DROITE_A_GAUCHE,
            preg_match('/[\p{L}\p{N}]/u', $caractere) === 1 => self::GAUCHE_A_DROITE,
            default => self::NEUTRE,
        };
    }

    /**
     * Un caractère neutre (espace, ponctuation) prend le sens des deux unités qui l'encadrent
     * quand il est le même, sinon le sens de base de la ligne : de droite à gauche.
     *
     * @param  array<int, array{t: string, s: string}>  $unites
     * @return array<int, array{t: string, s: string}>
     */
    private function resoudreLesNeutres(array $unites): array
    {
        $total = count($unites);

        for ($debut = 0; $debut < $total; $debut++) {
            if ($unites[$debut]['s'] !== self::NEUTRE) {
                continue;
            }

            $fin = $debut;
            while ($fin + 1 < $total && $unites[$fin + 1]['s'] === self::NEUTRE) {
                $fin++;
            }

            $avant = $debut > 0 ? $unites[$debut - 1]['s'] : self::DROITE_A_GAUCHE;
            $apres = $fin + 1 < $total ? $unites[$fin + 1]['s'] : self::DROITE_A_GAUCHE;
            $sens = $avant === $apres ? $avant : self::DROITE_A_GAUCHE;

            for ($k = $debut; $k <= $fin; $k++) {
                $unites[$k]['s'] = $sens;
            }

            $debut = $fin;
        }

        return $unites;
    }

    /**
     * Regroupe les unités de même sens, inverse l'ordre des groupes et, dans les groupes
     * qui se lisent de droite à gauche, l'ordre des unités.
     *
     * @param  array<int, array{t: string, s: string}>  $unites
     */
    private function ordonner(array $unites): string
    {
        $groupes = [];

        foreach ($unites as $unite) {
            $dernier = count($groupes) - 1;

            if ($dernier >= 0 && $groupes[$dernier]['s'] === $unite['s']) {
                $groupes[$dernier]['t'][] = $unite['t'];
            } else {
                $groupes[] = ['s' => $unite['s'], 't' => [$unite['t']]];
            }
        }

        $visuel = '';

        foreach (array_reverse($groupes) as $groupe) {
            $visuel .= implode('', $groupe['s'] === self::DROITE_A_GAUCHE ? array_reverse($groupe['t']) : $groupe['t']);
        }

        return $visuel;
    }
}
