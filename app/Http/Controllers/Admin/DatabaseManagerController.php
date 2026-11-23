<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\AuditLog;
use App\Services\Admin\DatabaseSchemaService;
use App\Services\Admin\QueryBuilderService;
use App\Services\Admin\SqlDumpService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\View\View;
use InvalidArgumentException;
use PhpOffice\PhpSpreadsheet\Cell\Coordinate;
use PhpOffice\PhpSpreadsheet\Cell\DataType;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Style\Alignment;
use PhpOffice\PhpSpreadsheet\Style\Fill;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;

/**
 * Gestion de la base de données (administrateur) : sauvegarde .sql, requêtes « par choix » sur toutes les tables,
 * export Excel / CSV avec colonnes choisies et réordonnées. Aucune écriture dans la base : lecture seule.
 */
class DatabaseManagerController extends Controller
{
    private const XLSX_MAX_ROWS = 50000;

    public function __construct(
        private readonly DatabaseSchemaService $schema,
        private readonly QueryBuilderService $builder,
        private readonly SqlDumpService $dumper,
    ) {
    }

    public function index(Request $request): View
    {
        $config = null;
        if ($request->filled('query')) {
            $saved = DB::table('db_saved_queries')->where('id', (int) $request->query('query'))->first();
            $config = $saved ? json_decode((string) $saved->config, true) : null;
        } elseif ($request->filled('table') && isset($this->schema->tables()[(string) $request->query('table')])) {
            $config = ['source' => (string) $request->query('table')];
        }

        // Après un refus d'export, on remet la requête telle que l'administrateur l'avait construite.
        if ($config === null && old('config')) {
            $decoded = json_decode((string) old('config'), true);
            $config = is_array($decoded) ? $decoded : null;
        }

        return $this->render($request, ['config' => $config]);
    }

    /** Exécute la requête construite et affiche l'aperçu. */
    public function run(Request $request): View
    {
        $result = null;
        $error = null;
        $config = $this->decode($request);

        try {
            $normalized = $this->builder->normalize($config);
            $config = $normalized;
            $result = $this->builder->preview($normalized);
            AuditLog::record($request, 'db_requete', ['table' => $normalized['source'], 'lignes' => $result['total'], 'sql' => mb_substr($result['sql'], 0, 600)]);
        } catch (InvalidArgumentException $e) {
            $error = $e->getMessage();
        } catch (\Throwable $e) {
            $error = 'La base de données a refusé la requête : '.$e->getMessage();
        }

        return $this->render($request, ['config' => $config, 'result' => $result, 'error' => $error]);
    }

    public function export(Request $request, string $format)
    {
        abort_unless(in_array($format, ['csv', 'xlsx'], true), 404);

        try {
            $config = $this->builder->normalize($this->decode($request));
            $headers = $this->builder->headers($config);
        } catch (InvalidArgumentException $e) {
            return back()->withInput()->with('db_error', $e->getMessage());
        }

        $base = 'requete-'.Str::slug($config['source']).'-'.now()->format('Ymd-His');
        AuditLog::record($request, 'db_export_'.$format, ['table' => $config['source'], 'colonnes' => count($headers)]);

        if ($format === 'csv') {
            return response()->streamDownload(function () use ($config, $headers) {
                $out = fopen('php://output', 'w');
                fwrite($out, "\xEF\xBB\xBF");
                fputcsv($out, $headers, ';');
                $this->builder->stream($config, function (array $row) use ($out) {
                    fputcsv($out, array_map(fn ($v) => $this->cell($v), $row), ';');
                });
                fclose($out);
            }, $base.'.csv', ['Content-Type' => 'text/csv; charset=UTF-8']);
        }

        // Excel : tout est gardé en mémoire, on borne donc le nombre de lignes.
        $rows = [];
        $this->builder->stream($config, function (array $row) use (&$rows) {
            $rows[] = $row;
        }, self::XLSX_MAX_ROWS + 1);
        if (count($rows) > self::XLSX_MAX_ROWS) {
            return back()->withInput()->with('db_error', 'Plus de '.number_format(self::XLSX_MAX_ROWS, 0, ',', ' ').' lignes : exportez en CSV (sans limite) ou ajoutez une limite / des conditions.');
        }

        $path = $this->xlsx($config['source'], $headers, $rows);

        return response()->download($path, $base.'.xlsx')->deleteFileAfterSend(true);
    }

    public function saveQuery(Request $request): RedirectResponse
    {
        $validated = $request->validate(['name' => ['required', 'string', 'max:160']]);

        try {
            $config = $this->builder->normalize($this->decode($request));
        } catch (InvalidArgumentException $e) {
            return back()->withInput()->with('db_error', $e->getMessage());
        }

        $id = DB::table('db_saved_queries')->insertGetId([
            'name' => trim($validated['name']), 'user_id' => $request->user()?->id,
            'config' => json_encode($config, JSON_UNESCAPED_UNICODE), 'created_at' => now(), 'updated_at' => now(),
        ]);
        AuditLog::record($request, 'db_requete_enregistree', ['nom' => $validated['name'], 'table' => $config['source']]);

        return redirect()->route('admin.database.index', ['tab' => 'builder', 'query' => $id])->with('status', 'Requête « '.trim($validated['name']).' » enregistrée.');
    }

    public function deleteQuery(Request $request, int $id): RedirectResponse
    {
        DB::table('db_saved_queries')->where('id', $id)->delete();
        AuditLog::record($request, 'db_requete_supprimee', ['id' => $id]);

        return redirect()->route('admin.database.index', ['tab' => 'builder'])->with('status', 'Requête supprimée.');
    }

    /** Téléchargement de la sauvegarde .sql. */
    public function dump(Request $request)
    {
        $request->validate([
            'tables' => ['required', 'array', 'min:1'],
            'tables.*' => ['string'],
        ], ['tables.required' => 'Cochez au moins une table à sauvegarder.']);

        $structure = $request->boolean('structure');
        $data = $request->boolean('data');
        if (! $structure && ! $data) {
            return back()->withErrors(['tables' => 'Choisissez la structure, les données, ou les deux.']);
        }
        if (! $this->dumper->supported()) {
            return back()->withErrors(['tables' => 'Sauvegarde .sql disponible pour MySQL, MariaDB et SQLite uniquement.']);
        }

        $all = $this->schema->allTableNames();
        $tables = array_values(array_intersect($all, (array) $request->input('tables')));
        if ($tables === []) {
            return back()->withErrors(['tables' => 'Aucune table valide sélectionnée.']);
        }

        $name = 'sauvegarde-'.Str::slug((string) DB::connection()->getDatabaseName()).'-'.now()->format('Ymd-His').'.sql';
        AuditLog::record($request, 'db_sauvegarde_sql', ['tables' => count($tables), 'structure' => $structure, 'donnees' => $data]);

        @set_time_limit(0);

        return response()->streamDownload(function () use ($tables, $structure, $data) {
            $this->dumper->dump($tables, $structure, $data, function (string $chunk) {
                echo $chunk;
                if (ob_get_level() > 0) {
                    @ob_flush();
                }
                flush();
            });
        }, $name, ['Content-Type' => 'application/sql; charset=UTF-8']);
    }

    // ---------------------------------------------------------------- privé

    /** @return array<string,mixed> */
    private function decode(Request $request): array
    {
        $decoded = json_decode((string) $request->input('config', ''), true);

        return is_array($decoded) ? $decoded : [];
    }

    private function render(Request $request, array $extra): View
    {
        $tab = in_array($request->query('tab'), ['builder', 'tables', 'backup'], true) ? (string) $request->query('tab') : 'builder';
        if ($request->isMethod('post')) {
            $tab = 'builder';
        }

        $tables = $this->schema->tables();
        $data = $extra + [
            'tab' => $tab,
            'schema' => $tables,
            'foreignKeys' => $this->schema->foreignKeys(),
            'operators' => QueryBuilderService::OPERATORS,
            'aggregates' => QueryBuilderService::AGGREGATES,
            'saved' => DB::table('db_saved_queries')->orderByDesc('updated_at')->get(['id', 'name', 'created_at']),
            'driver' => $this->schema->driver(),
            'database' => (string) DB::connection()->getDatabaseName(),
            'dumpSupported' => $this->dumper->supported(),
            'result' => null,
            'error' => null,
            'maxPreview' => QueryBuilderService::MAX_PREVIEW,
        ];

        if (in_array($tab, ['tables', 'backup'], true)) {
            $names = $this->schema->allTableNames();
            $counts = $this->schema->rowCounts($names);
            $data['tableList'] = array_map(fn ($n) => [
                'name' => $n,
                'rows' => $counts[$n] ?? 0,
                'columns' => count($tables[$n]['columns'] ?? []),
                'hidden' => in_array($n, DatabaseSchemaService::HIDDEN_TABLES, true),
                'queryable' => isset($tables[$n]),
            ], $names);
        }

        return view('admin.database.index', $data);
    }

    /** Valeur prête pour CSV / Excel : NULL vide, dates et nombres tels quels, JSON en texte. */
    private function cell(mixed $value): string
    {
        if ($value === null) {
            return '';
        }
        if (is_bool($value)) {
            return $value ? '1' : '0';
        }

        return (string) $value;
    }

    /** @param array<int,string> $headers @param array<int,array<int,mixed>> $rows */
    private function xlsx(string $title, array $headers, array $rows): string
    {
        $spreadsheet = new Spreadsheet();
        $sheet = $spreadsheet->getActiveSheet();
        $sheet->setTitle(mb_substr(preg_replace('/[\\\\\/\*\?:\[\]]+/', ' ', $title) ?: 'Requête', 0, 28));

        foreach ($headers as $i => $label) {
            $sheet->setCellValueExplicit(Coordinate::stringFromColumnIndex($i + 1).'1', (string) $label, DataType::TYPE_STRING);
        }
        $last = Coordinate::stringFromColumnIndex(max(1, count($headers)));
        $sheet->getStyle('A1:'.$last.'1')->applyFromArray([
            'font' => ['bold' => true, 'color' => ['rgb' => 'FFFFFF']],
            'fill' => ['fillType' => Fill::FILL_SOLID, 'startColor' => ['rgb' => '3B4A66']],
            'alignment' => ['vertical' => Alignment::VERTICAL_CENTER, 'wrapText' => true],
        ]);

        foreach ($rows as $r => $row) {
            foreach ($row as $c => $value) {
                if ($value === null || $value === '') {
                    continue;
                }
                $address = Coordinate::stringFromColumnIndex($c + 1).($r + 2);
                $isNumber = is_int($value) || is_float($value)
                    || (is_string($value) && is_numeric($value) && ! preg_match('/^0\d/', $value) && strlen($value) <= 15);
                if ($isNumber) {
                    $sheet->setCellValueExplicit($address, $value + 0, DataType::TYPE_NUMERIC);
                } else {
                    $sheet->setCellValueExplicit($address, (string) $value, DataType::TYPE_STRING);
                }
            }
        }
        foreach (array_keys($headers) as $i) {
            $sheet->getColumnDimension(Coordinate::stringFromColumnIndex($i + 1))->setAutoSize(true);
        }
        $sheet->freezePane('A2');
        if ($rows !== []) {
            $sheet->setAutoFilter('A1:'.$last.(count($rows) + 1));
        }

        $path = tempnam(sys_get_temp_dir(), 'db_xlsx_');
        (new Xlsx($spreadsheet))->save($path);

        return $path;
    }
}
