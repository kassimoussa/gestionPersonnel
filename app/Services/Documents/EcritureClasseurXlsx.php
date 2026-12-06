<?php

namespace App\Services\Documents;

use RuntimeException;
use ZipArchive;

/**
 * Écrit un classeur .xlsx sans dépendance : le format est une archive zip contenant du XML, que PHP
 * sait produire nativement. Les cellules portent du texte, des nombres ou un style nommé (gras, couleurs,
 * centrage, bordure) ; chaque feuille peut figer ses premières lignes et colonnes et fixer ses largeurs.
 *
 * Une cellule est une valeur (texte, nombre, null) ou ['valeur' => …, 'style' => 'nom'].
 */
class EcritureClasseurXlsx
{
    /** @var array<int, array{nom: string, lignes: array<int, array<int, mixed>>, largeurs: array<int, float|int>, lignesFigees: int, colonnesFigees: int}> */
    private array $feuilles = [];

    /** @var array<string, int> Texte → rang dans la table des chaînes partagées. */
    private array $chaines = [];

    /** @var array<string, int> Clé de la police, du fond ou de la bordure → rang. */
    private array $polices = [];

    private array $fonds = [];

    private array $bordures = [];

    /** @var array<string, int> Nom du style → rang dans cellXfs (0 : style par défaut). */
    private array $rangsDeStyle = [];

    /**
     * @param  array<string, array{gras?: bool, texte?: string, fond?: string, centre?: bool, bordure?: bool}>  $styles  Couleurs en hexadécimal sans « # ».
     */
    public function __construct(private readonly array $styles = []) {}

    /**
     * @param  array<int, array<int, mixed>>  $lignes
     * @param  array<int, float|int>  $largeurs  Largeur de chaque colonne, en caractères.
     */
    public function feuille(string $nom, array $lignes, array $largeurs = [], int $lignesFigees = 0, int $colonnesFigees = 0): self
    {
        $this->feuilles[] = [
            'nom' => $this->nomDeFeuille($nom),
            'lignes' => $lignes,
            'largeurs' => $largeurs,
            'lignesFigees' => $lignesFigees,
            'colonnesFigees' => $colonnesFigees,
        ];

        return $this;
    }

    /**
     * Le classeur complet, prêt à être envoyé au navigateur.
     */
    public function contenu(): string
    {
        $chemin = tempnam(sys_get_temp_dir(), 'classeur');

        try {
            $this->ecrire($chemin);

            return (string) file_get_contents($chemin);
        } finally {
            unlink($chemin);
        }
    }

    public function ecrire(string $chemin): void
    {
        $archive = new ZipArchive;

        if ($archive->open($chemin, ZipArchive::CREATE | ZipArchive::OVERWRITE) !== true) {
            throw new RuntimeException("Le classeur n'a pas pu être créé.");
        }

        $this->chaines = [];
        $styles = $this->xmlStyles();
        $feuilles = array_map(fn (array $feuille) => $this->xmlFeuille($feuille), $this->feuilles);

        $archive->addFromString('[Content_Types].xml', $this->xmlTypes());
        $archive->addFromString('_rels/.rels', $this->xmlRelationsRacine());
        $archive->addFromString('xl/workbook.xml', $this->xmlClasseur());
        $archive->addFromString('xl/_rels/workbook.xml.rels', $this->xmlRelationsClasseur());
        $archive->addFromString('xl/styles.xml', $styles);
        $archive->addFromString('xl/sharedStrings.xml', $this->xmlChaines());

        foreach ($feuilles as $index => $xml) {
            $archive->addFromString('xl/worksheets/sheet'.($index + 1).'.xml', $xml);
        }

        $archive->close();
    }

    private function xmlTypes(): string
    {
        $feuilles = '';

        foreach (array_keys($this->feuilles) as $index) {
            $feuilles .= '<Override PartName="/xl/worksheets/sheet'.($index + 1).'.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.worksheet+xml"/>';
        }

        return '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
            .'<Types xmlns="http://schemas.openxmlformats.org/package/2006/content-types">'
            .'<Default Extension="rels" ContentType="application/vnd.openxmlformats-package.relationships+xml"/>'
            .'<Default Extension="xml" ContentType="application/xml"/>'
            .'<Override PartName="/xl/workbook.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.sheet.main+xml"/>'
            .'<Override PartName="/xl/styles.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.styles+xml"/>'
            .'<Override PartName="/xl/sharedStrings.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.sharedStrings+xml"/>'
            .$feuilles
            .'</Types>';
    }

    private function xmlRelationsRacine(): string
    {
        return '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
            .'<Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships">'
            .'<Relationship Id="rId1" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/officeDocument" Target="xl/workbook.xml"/>'
            .'</Relationships>';
    }

    private function xmlClasseur(): string
    {
        $feuilles = '';

        foreach ($this->feuilles as $index => $feuille) {
            $feuilles .= '<sheet name="'.$this->echapper($feuille['nom']).'" sheetId="'.($index + 1).'" r:id="rId'.($index + 1).'"/>';
        }

        return '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
            .'<workbook xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main" xmlns:r="http://schemas.openxmlformats.org/officeDocument/2006/relationships">'
            .'<sheets>'.$feuilles.'</sheets>'
            .'</workbook>';
    }

    private function xmlRelationsClasseur(): string
    {
        $nombre = count($this->feuilles);
        $relations = '';

        foreach (array_keys($this->feuilles) as $index) {
            $relations .= '<Relationship Id="rId'.($index + 1).'" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/worksheet" Target="worksheets/sheet'.($index + 1).'.xml"/>';
        }

        return '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
            .'<Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships">'
            .$relations
            .'<Relationship Id="rId'.($nombre + 1).'" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/styles" Target="styles.xml"/>'
            .'<Relationship Id="rId'.($nombre + 2).'" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/sharedStrings" Target="sharedStrings.xml"/>'
            .'</Relationships>';
    }

    /**
     * Le rang 0 est le style par défaut ; chaque style nommé reçoit sa police, son fond et sa bordure,
     * dédoublonnés entre styles.
     */
    private function xmlStyles(): string
    {
        $this->polices = ['defaut' => 0];
        $this->fonds = ['aucun' => 0, 'gris125' => 1];
        $this->bordures = ['aucune' => 0];
        $this->rangsDeStyle = [];

        $formats = ['<xf numFmtId="0" fontId="0" fillId="0" borderId="0" xfId="0"/>'];

        foreach ($this->styles as $nom => $definition) {
            $police = $this->rang($this->polices, ($definition['gras'] ?? false ? 'g' : 'n').'|'.($definition['texte'] ?? ''));
            $fond = isset($definition['fond']) ? $this->rang($this->fonds, $definition['fond']) : 0;
            $bordure = ($definition['bordure'] ?? false) ? $this->rang($this->bordures, 'fine') : 0;
            $alignement = ($definition['centre'] ?? false) ? '<alignment horizontal="center" vertical="center"/>' : '';

            $this->rangsDeStyle[$nom] = count($formats);
            $formats[] = sprintf(
                '<xf numFmtId="0" fontId="%d" fillId="%d" borderId="%d" xfId="0" applyFont="1" applyFill="1" applyBorder="1"%s>%s</xf>',
                $police, $fond, $bordure, $alignement !== '' ? ' applyAlignment="1"' : '', $alignement,
            );
        }

        $polices = '';

        foreach (array_keys($this->polices) as $cle) {
            [$gras, $couleur] = $cle === 'defaut' ? ['n', ''] : explode('|', $cle);
            $polices .= '<font>'.($gras === 'g' ? '<b/>' : '').'<sz val="10"/>'.($couleur !== '' ? '<color rgb="FF'.$this->echapper($couleur).'"/>' : '').'<name val="Calibri"/></font>';
        }

        $fonds = '';

        foreach (array_keys($this->fonds) as $cle) {
            $fonds .= match ($cle) {
                'aucun' => '<fill><patternFill patternType="none"/></fill>',
                'gris125' => '<fill><patternFill patternType="gray125"/></fill>',
                default => '<fill><patternFill patternType="solid"><fgColor rgb="FF'.$this->echapper($cle).'"/><bgColor indexed="64"/></patternFill></fill>',
            };
        }

        $bordures = '';

        foreach (array_keys($this->bordures) as $cle) {
            $bordures .= $cle === 'aucune'
                ? '<border><left/><right/><top/><bottom/><diagonal/></border>'
                : '<border>'.implode('', array_map(fn (string $cote) => "<{$cote} style=\"thin\"><color rgb=\"FFD1D5DB\"/></{$cote}>", ['left', 'right', 'top', 'bottom'])).'<diagonal/></border>';
        }

        return '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
            .'<styleSheet xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main">'
            .'<fonts count="'.count($this->polices).'">'.$polices.'</fonts>'
            .'<fills count="'.count($this->fonds).'">'.$fonds.'</fills>'
            .'<borders count="'.count($this->bordures).'">'.$bordures.'</borders>'
            .'<cellStyleXfs count="1"><xf numFmtId="0" fontId="0" fillId="0" borderId="0"/></cellStyleXfs>'
            .'<cellXfs count="'.count($formats).'">'.implode('', $formats).'</cellXfs>'
            .'<cellStyles count="1"><cellStyle name="Normal" xfId="0" builtinId="0"/></cellStyles>'
            .'</styleSheet>';
    }

    /**
     * @param  array<string, int>  $registre
     */
    private function rang(array &$registre, string $cle): int
    {
        return $registre[$cle] ??= count($registre);
    }

    /**
     * @param  array{nom: string, lignes: array<int, array<int, mixed>>, largeurs: array<int, float|int>, lignesFigees: int, colonnesFigees: int}  $feuille
     */
    private function xmlFeuille(array $feuille): string
    {
        $colonnes = '';

        foreach ($feuille['largeurs'] as $index => $largeur) {
            $colonnes .= sprintf('<col min="%1$d" max="%1$d" width="%2$s" customWidth="1"/>', $index + 1, $this->nombre((float) $largeur));
        }

        $lignes = '';

        foreach ($feuille['lignes'] as $numero => $cellules) {
            $xml = '';

            foreach (array_values($cellules) as $colonne => $cellule) {
                $xml .= $this->xmlCellule($this->lettre($colonne).($numero + 1), $cellule);
            }

            $lignes .= '<row r="'.($numero + 1).'">'.$xml.'</row>';
        }

        return '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
            .'<worksheet xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main">'
            .$this->xmlVue($feuille['lignesFigees'], $feuille['colonnesFigees'])
            .'<sheetFormatPr defaultRowHeight="15"/>'
            .($colonnes !== '' ? '<cols>'.$colonnes.'</cols>' : '')
            .'<sheetData>'.$lignes.'</sheetData>'
            .'</worksheet>';
    }

    private function xmlVue(int $lignesFigees, int $colonnesFigees): string
    {
        if ($lignesFigees === 0 && $colonnesFigees === 0) {
            return '<sheetViews><sheetView workbookViewId="0"/></sheetViews>';
        }

        $panneau = match (true) {
            $lignesFigees > 0 && $colonnesFigees > 0 => 'bottomRight',
            $lignesFigees > 0 => 'bottomLeft',
            default => 'topRight',
        };

        return '<sheetViews><sheetView workbookViewId="0"><pane'
            .($colonnesFigees > 0 ? ' xSplit="'.$colonnesFigees.'"' : '')
            .($lignesFigees > 0 ? ' ySplit="'.$lignesFigees.'"' : '')
            .' topLeftCell="'.$this->lettre($colonnesFigees).($lignesFigees + 1).'" activePane="'.$panneau.'" state="frozen"/>'
            .'<selection pane="'.$panneau.'"/></sheetView></sheetViews>';
    }

    private function xmlCellule(string $reference, mixed $cellule): string
    {
        $style = 0;

        if (is_array($cellule)) {
            $style = $this->rangsDeStyle[$cellule['style'] ?? ''] ?? 0;
            $cellule = $cellule['valeur'] ?? null;
        }

        $attributStyle = $style > 0 ? ' s="'.$style.'"' : '';

        return match (true) {
            $cellule === null => $style > 0 ? '<c r="'.$reference.'"'.$attributStyle.'/>' : '',
            is_bool($cellule) => '<c r="'.$reference.'"'.$attributStyle.' t="b"><v>'.($cellule ? 1 : 0).'</v></c>',
            is_int($cellule) || is_float($cellule) => '<c r="'.$reference.'"'.$attributStyle.'><v>'.$this->nombre((float) $cellule).'</v></c>',
            default => '<c r="'.$reference.'"'.$attributStyle.' t="s"><v>'.($this->chaines[(string) $cellule] ??= count($this->chaines)).'</v></c>',
        };
    }

    private function xmlChaines(): string
    {
        $chaines = '';

        foreach (array_keys($this->chaines) as $texte) {
            $chaines .= '<si><t xml:space="preserve">'.$this->echapper((string) $texte).'</t></si>';
        }

        return '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
            .'<sst xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main" count="'.count($this->chaines).'" uniqueCount="'.count($this->chaines).'">'
            .$chaines
            .'</sst>';
    }

    /**
     * Nom de colonne d'après son rang à partir de 0 : A … Z, AA, AB…
     */
    private function lettre(int $colonne): string
    {
        $lettre = '';

        for ($n = $colonne + 1; $n > 0; $n = intdiv($n - 1, 26)) {
            $lettre = chr(65 + ($n - 1) % 26).$lettre;
        }

        return $lettre;
    }

    private function nombre(float $valeur): string
    {
        return rtrim(rtrim(sprintf('%.10F', $valeur), '0'), '.');
    }

    private function echapper(string $texte): string
    {
        $texte = (string) preg_replace('/[\x00-\x08\x0B\x0C\x0E-\x1F]/u', '', $texte);

        return htmlspecialchars($texte, ENT_XML1 | ENT_QUOTES, 'UTF-8');
    }

    /**
     * Excel limite le nom d'une feuille à 31 caractères et en interdit certains.
     */
    private function nomDeFeuille(string $nom): string
    {
        $nom = trim((string) preg_replace('/[\\\\\/?*\[\]:]/u', ' ', $nom));

        return mb_substr($nom !== '' ? $nom : 'Feuille', 0, 31);
    }
}
