<?php

namespace App\Services\Saisie;

use App\Services\BepcInscriptionConfig;
use PhpOffice\PhpSpreadsheet\Cell\Coordinate;
use PhpOffice\PhpSpreadsheet\Cell\DataType;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Style\Fill;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;

/** Modèles Excel à remplir : le canevas suit la configuration (catégories PS / PE du BEPC) et le nombre de salles. */
class SaisieTemplateBuilder
{
    public function __construct(private readonly BepcInscriptionConfig $config)
    {
    }

    /**
     * @param  string  $mode  « wide » : colonnes par salle, un centre choisi dans la plateforme ;
     *                        « multi » : une ligne par salle, plusieurs centres nommés dans le fichier
     * @return string chemin du fichier temporaire
     */
    public function build(string $type, string $mode, int $salles): string
    {
        $salles = max(1, min(SaisieImportParser::MAX_SALLES, $salles));
        $detailed = $type === 'BEPC' && $this->config->isEnabled();
        $categories = $detailed ? $this->config->activeCategories() : [];

        $spreadsheet = new Spreadsheet();
        $sheet = $spreadsheet->getActiveSheet();
        $sheet->setTitle('Canevas '.$type);

        if ($mode === 'multi') {
            $headers = ['DREN', 'CISCO', 'Centre de correction', 'Centre d\'écrit', 'Axe de dispatching', 'Point de largage', 'Salle'];
            if ($detailed) {
                foreach ($categories as $c) {
                    $headers[] = $this->config->fullLabel($c);
                }
            } else {
                $headers[] = 'Candidats';
            }
            if ($type === 'BEPC') {
                $headers[] = 'Candidats étrangers (anglais obligatoire)';
            }
            $headers[] = 'Remarque';
            $this->header($sheet, $headers);

            for ($room = 1; $room <= $salles; $room++) {
                $sheet->setCellValueExplicit('G'.($room + 1), (string) $room, DataType::TYPE_NUMERIC);
            }
            $sheet->setCellValueExplicit('A2', 'NOM DE LA DREN', DataType::TYPE_STRING);
            $sheet->setCellValueExplicit('B2', 'NOM DE LA CISCO', DataType::TYPE_STRING);
            $sheet->setCellValueExplicit('C2', 'NOM DU CENTRE DE CORRECTION', DataType::TYPE_STRING);
            $sheet->setCellValueExplicit('D2', 'NOM DU CENTRE D\'ÉCRIT', DataType::TYPE_STRING);
            $sheet->setCellValueExplicit('E2', 'Nom de l\'axe', DataType::TYPE_STRING);
            $sheet->setCellValueExplicit('F2', $type === 'CEPE' ? '(laisser vide : la CISCO sera utilisée)' : 'Point de largage', DataType::TYPE_STRING);
        } else {
            $headers = ['Rubrique'];
            for ($room = 1; $room <= $salles; $room++) {
                $headers[] = 'Salle '.$room;
            }
            $this->header($sheet, $headers);
            $labels = $detailed ? array_map(fn ($c) => $this->config->fullLabel($c), $categories) : ['Candidats'];
            if ($type === 'BEPC') {
                $labels[] = 'Candidats étrangers (anglais obligatoire)';
            }
            $labels[] = 'Remarque';
            foreach ($labels as $i => $label) {
                $sheet->setCellValueExplicit('A'.($i + 2), $label, DataType::TYPE_STRING);
                $sheet->getStyle('A'.($i + 2))->getFont()->setBold(true);
            }
        }
        $sheet->freezePane($mode === 'multi' ? 'A2' : 'B2');
        for ($c = 1; $c <= 40; $c++) {
            $sheet->getColumnDimension(Coordinate::stringFromColumnIndex($c))->setAutoSize(true);
        }

        $help = $spreadsheet->createSheet();
        $help->setTitle('Mode d\'emploi');
        foreach ($this->instructions($type, $mode, $detailed, $categories) as $i => $line) {
            $help->setCellValueExplicit('A'.($i + 1), $line, DataType::TYPE_STRING);
        }
        $help->getColumnDimension('A')->setWidth(140);
        $spreadsheet->setActiveSheetIndex(0);

        $path = tempnam(sys_get_temp_dir(), 'saisie_tpl_');
        (new Xlsx($spreadsheet))->save($path);

        return $path;
    }

    /** @return array<int,string> */
    private function instructions(string $type, string $mode, bool $detailed, array $categories): array
    {
        $lines = [$type === 'CEPE' ? 'CANEVAS DE SAISIE CEPE' : 'CANEVAS DE SAISIE BEPC', ''];
        if ($mode === 'multi') {
            $lines[] = 'Une ligne par salle. Plusieurs centres peuvent figurer dans le même fichier : les noms (DREN, CISCO, centre de correction, centre d\'écrit) sont lus dans le fichier.';
            $lines[] = 'Les cellules DREN / CISCO / centre vides sont complétées avec la ligne du dessus. Remplacez les noms d\'exemple de la ligne 2 avant d\'importer.';
            $lines[] = 'Axe de dispatching et point de largage : à renseigner pour les deux examens (au CEPE, le point de largage est la CISCO : laissez vide).';
        } else {
            $lines[] = 'Colonnes par salle : une colonne par salle, comme dans le tableau de la saisie. Le centre, la DREN, la CISCO, le centre de correction, l\'axe et le point de largage sont choisis dans la plateforme avant l\'import.';
            $lines[] = 'Vous pouvez aussi ajouter en haut des lignes « DREN », « CISCO », « Centre de correction », « Centre d\'écrit », « Axe de dispatching » ou « Point de largage » avec leur valeur dans la cellule de droite : elles remplacent le choix de la plateforme.';
        }
        $lines[] = '';
        $lines[] = 'SALLE INDISPONIBLE : écrivez « indisponible » (ou « fermée », « hors service »…) dans la ligne / colonne Remarque et laissez les effectifs vides. Une salle absente de la numérotation est aussi considérée indisponible.';
        if ($detailed) {
            $lines[] = '';
            $lines[] = 'BEPC par programme : une colonne / ligne par catégorie. Le total de la salle est calculé automatiquement. Catégories actuelles :';
            foreach ($categories as $c) {
                $lines[] = '   • '.$this->config->fullLabel($c);
            }
            $lines[] = '(Les catégories se modifient dans Référentiels › Inscriptions BEPC ; téléchargez à nouveau le modèle après un changement.)';
        }
        if ($type === 'BEPC') {
            $lines[] = '';
            $lines[] = 'Candidats étrangers : nombre de candidats de la salle composant l\'anglais obligatoire (inclus dans le total, jamais supérieur).';
        }
        $lines[] = '';
        $lines[] = 'Si un nom n\'existe pas dans la base, le logiciel vous le signale avant d\'enregistrer : vous choisissez d\'ajouter le centre ou de le rapprocher d\'un nom existant.';

        return $lines;
    }

    private function header($sheet, array $headers): void
    {
        foreach ($headers as $i => $label) {
            $sheet->setCellValueExplicit(Coordinate::stringFromColumnIndex($i + 1).'1', $label, DataType::TYPE_STRING);
        }
        $last = Coordinate::stringFromColumnIndex(count($headers));
        $sheet->getStyle('A1:'.$last.'1')->applyFromArray([
            'font' => ['bold' => true, 'color' => ['rgb' => 'FFFFFF']],
            'fill' => ['fillType' => Fill::FILL_SOLID, 'startColor' => ['rgb' => '3B4A66']],
        ]);
    }
}
