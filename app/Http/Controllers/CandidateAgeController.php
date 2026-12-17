<?php

namespace App\Http\Controllers;

use App\Models\AuditLog;
use App\Services\Reports\ReportText;
use Illuminate\Database\Query\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\View\View;
use PhpOffice\PhpSpreadsheet\Cell\Coordinate;
use PhpOffice\PhpSpreadsheet\Cell\DataType;
use PhpOffice\PhpSpreadsheet\IOFactory;
use PhpOffice\PhpSpreadsheet\Shared\Date as ExcelDate;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Style\Fill;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;

/**
 * Âges minimum et maximum par examen : chaque CISCO (ou DREN) signale ses candidats les plus jeunes et les plus âgés
 * (au moins 2 par CISCO ou par DREN). La plateforme affiche les 5 ou 10 plus jeunes et plus âgés, la couverture par
 * CISCO / DREN, et permet de cocher « source vérifiée » et « déjà appelé » pour chaque candidat.
 */
class CandidateAgeController extends Controller
{
    private const MIN_PER_ZONE = 2;

    public function index(Request $request): View
    {
        $f = $this->filters($request);
        $ref = Carbon::parse($f['ref']);

        $drens = DB::table('drens')->orderBy('nom')->get(['id', 'nom']);
        $ciscos = DB::table('ciscos')->orderBy('nom')->get(['id', 'dren_id', 'nom']);

        // --- Les N plus jeunes et les N plus âgés
        $youngest = $this->decorate($this->scoped($f)->orderByDesc('a.date_naissance')->orderBy('a.id')->limit($f['n'])->get(), $ref);
        $oldest = $this->decorate($this->scoped($f)->orderBy('a.date_naissance')->orderBy('a.id')->limit($f['n'])->get(), $ref);

        // --- Indicateurs
        $totals = $this->base($f)->selectRaw('COUNT(*) as n, COALESCE(SUM(a.source_verifiee), 0) as verif, COALESCE(SUM(a.appele), 0) as called, COALESCE(SUM(CASE WHEN a.genre = \'M\' THEN 1 ELSE 0 END), 0) as garcons, COALESCE(SUM(CASE WHEN a.genre = \'F\' THEN 1 ELSE 0 END), 0) as filles')->first();

        // --- Couverture : au moins 2 candidats par CISCO (ou par DREN)
        $coverage = $this->coverage($f);
        $covered = $coverage->filter(fn ($r) => $r->n >= self::MIN_PER_ZONE)->count();
        $page = max(1, (int) $request->query('page_couverture', 1));
        $shown = $f['manque'] ? $coverage->filter(fn ($r) => $r->n < self::MIN_PER_ZONE)->values() : $coverage;
        $coveragePage = new LengthAwarePaginator($shown->forPage($page, 25)->values(), $shown->count(), 25, $page, ['path' => $request->url(), 'pageName' => 'page_couverture', 'query' => $request->query()]);

        // --- Liste des candidats saisis
        $list = $this->scoped($f)->orderByDesc('a.id')->paginate(25, ['*'], 'page_liste')->withQueryString();
        $list->setCollection($this->decorate($list->getCollection(), $ref));

        return view('ages.index', [
            'f' => $f,
            'drens' => $drens,
            'ciscos' => $ciscos,
            'youngest' => $youngest,
            'oldest' => $oldest,
            'totals' => $totals,
            'coverage' => $coveragePage,
            'covered' => $covered,
            'zones' => $coverage->count(),
            'minPerZone' => self::MIN_PER_ZONE,
            'list' => $list,
            'years' => DB::table('age_candidates')->select('annee')->distinct()->orderByDesc('annee')->pluck('annee'),
            'isAdmin' => (bool) $request->user()?->isAdmin(),
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $data = $this->validated($request, true);
        if ($this->duplicate($data)) {
            return back()->withInput()->withErrors(['nom' => 'Ce candidat (même nom, prénom et date de naissance) est déjà saisi pour cet examen.']);
        }

        $user = $request->user()?->name;
        $now = now();
        $flags = [
            'source_verifiee' => $request->boolean('source_verifiee'),
            'source_verifiee_par' => $request->boolean('source_verifiee') ? $user : null,
            'source_verifiee_le' => $request->boolean('source_verifiee') ? $now : null,
            'appele' => $request->boolean('appele'),
            'appele_par' => $request->boolean('appele') ? $user : null,
            'appele_le' => $request->boolean('appele') ? $now : null,
        ];
        DB::table('age_candidates')->insert($data + $flags + ['saisi_par' => $user, 'created_at' => $now, 'updated_at' => $now]);
        AuditLog::record($request, 'age_candidat_ajoute', ['annee' => $data['annee'], 'examen' => $data['type_examen'], 'nom' => $data['nom'], 'naissance' => $data['date_naissance']]);

        return redirect()->route('ages.index', ['annee' => $data['annee'], 'type_examen' => $data['type_examen']])->with('status', 'Candidat enregistré.');
    }

    public function update(Request $request, int $id): RedirectResponse
    {
        $row = DB::table('age_candidates')->where('id', $id)->first();
        abort_unless($row, 404);

        $v = $request->validate([
            'nom' => ['required', 'string', 'max:120'],
            'prenom' => ['nullable', 'string', 'max:160'],
            'date_naissance' => ['required', 'date', 'before:today', 'after:1900-01-01'],
            'genre' => ['required', 'in:M,F'],
            'remarque' => ['nullable', 'string', 'max:500'],
        ]);
        DB::table('age_candidates')->where('id', $id)->update([
            'nom' => mb_strtoupper(trim($v['nom'])), 'prenom' => trim((string) ($v['prenom'] ?? '')) ?: null,
            'date_naissance' => $v['date_naissance'], 'genre' => $v['genre'], 'remarque' => trim((string) ($v['remarque'] ?? '')) ?: null,
            'updated_at' => now(),
        ]);
        AuditLog::record($request, 'age_candidat_modifie', ['id' => $id, 'avant' => $row->date_naissance, 'apres' => $v['date_naissance']]);

        return back()->with('status', 'Candidat modifié.');
    }

    public function destroy(Request $request, int $id): RedirectResponse
    {
        abort_unless($request->user()?->isAdmin(), 403);
        DB::table('age_candidates')->where('id', $id)->delete();
        AuditLog::record($request, 'age_candidat_supprime', ['id' => $id]);

        return back()->with('status', 'Candidat supprimé.');
    }

    /** Coche / décoche « source vérifiée » ou « déjà appelé » en gardant qui et quand. */
    public function toggle(Request $request, int $id)
    {
        $v = $request->validate(['champ' => ['required', 'in:source,appele'], 'valeur' => ['required']]);
        $row = DB::table('age_candidates')->where('id', $id)->first();
        abort_unless($row, 404);

        $column = $v['champ'] === 'source' ? 'source_verifiee' : 'appele';
        $on = filter_var($v['valeur'], FILTER_VALIDATE_BOOLEAN);
        $user = $request->user()?->name;
        $now = now();
        DB::table('age_candidates')->where('id', $id)->update([
            $column => $on, $column.'_par' => $on ? $user : null, $column.'_le' => $on ? $now : null, 'updated_at' => $now,
        ]);
        AuditLog::record($request, 'age_'.$column, ['id' => $id, 'nom' => $row->nom, 'valeur' => $on]);

        if ($request->expectsJson()) {
            return response()->json(['ok' => true, 'par' => $on ? $user : null, 'le' => $on ? $now->format('d/m/Y H:i') : null]);
        }

        return back();
    }

    public function template()
    {
        $spreadsheet = new Spreadsheet();
        $sheet = $spreadsheet->getActiveSheet();
        $sheet->setTitle('Candidats');
        foreach (['DREN', 'CISCO', 'Nom', 'Prénom(s)', 'Date de naissance', 'Genre (M/F)'] as $i => $label) {
            $sheet->setCellValueExplicit(Coordinate::stringFromColumnIndex($i + 1).'1', $label, DataType::TYPE_STRING);
            $sheet->getColumnDimension(Coordinate::stringFromColumnIndex($i + 1))->setAutoSize(true);
        }
        $sheet->getStyle('A1:F1')->applyFromArray(['font' => ['bold' => true, 'color' => ['rgb' => 'FFFFFF']], 'fill' => ['fillType' => Fill::FILL_SOLID, 'startColor' => ['rgb' => '3B4A66']]]);
        foreach (['NOM DE LA DREN', 'NOM DE LA CISCO', 'RAKOTO', 'Jean', '12/05/2008', 'M'] as $i => $value) {
            $sheet->setCellValueExplicit(Coordinate::stringFromColumnIndex($i + 1).'2', $value, DataType::TYPE_STRING);
        }
        $help = $spreadsheet->createSheet();
        $help->setTitle('Mode d\'emploi');
        foreach ([
            'Une ligne par candidat. Pour chaque CISCO (ou DREN), listez au moins 2 candidats : le plus jeune et le plus âgé.',
            'DREN et CISCO doivent s\'écrire comme dans la plateforme (la CISCO peut rester vide si la collecte se fait par DREN).',
            'Date de naissance : jj/mm/aaaa. Genre : M ou F (ou Masculin / Féminin, Garçon / Fille).',
            'Effacez la ligne d\'exemple avant d\'importer. L\'année et l\'examen sont ceux choisis dans la plateforme au moment de l\'import.',
        ] as $i => $line) {
            $help->setCellValueExplicit('A'.($i + 1), $line, DataType::TYPE_STRING);
        }
        $help->getColumnDimension('A')->setWidth(130);
        $spreadsheet->setActiveSheetIndex(0);
        $path = tempnam(sys_get_temp_dir(), 'ages_tpl_');
        (new Xlsx($spreadsheet))->save($path);

        return response()->download($path, 'modele-ages-candidats.xlsx')->deleteFileAfterSend(true);
    }

    /** Import d'une liste de candidats (Excel ou CSV) : DREN, CISCO, nom, prénom(s), date de naissance, genre. */
    public function import(Request $request): RedirectResponse
    {
        $request->validate([
            'annee' => ['required', 'regex:/^\d{4}-\d{4}$/'],
            'type_examen' => ['required', 'in:BEPC,CEPE'],
            'file' => ['required', 'file', 'max:10240', 'mimes:xlsx,xls,ods,csv,txt'],
        ], ['annee.regex' => 'L\'année scolaire doit avoir la forme 2025-2026.', 'file.mimes' => 'Format accepté : Excel (.xlsx, .xls, .ods) ou CSV.']);

        $annee = (string) $request->input('annee');
        $type = (string) $request->input('type_examen');

        try {
            $rows = $this->readFile($request->file('file')->getRealPath(), $request->file('file')->getClientOriginalName());
        } catch (\Throwable $e) {
            return back()->withInput()->withErrors(['file' => 'Lecture impossible : '.$e->getMessage()]);
        }

        // --- en-têtes
        $patterns = [
            'dren' => '/^dren$|^region$|direction regionale/', 'cisco' => '/^cisco$|circonscription/',
            'nom' => '/^(nom|noms|nom du candidat|nom et prenoms?|nom prenoms?)$/', 'prenom' => '/^(prenoms?|prenom s|prenom du candidat)$/',
            'naissance' => '/naissance|^date$/', 'genre' => '/^(genre|sexe)$/',
        ];
        $headerIndex = null;
        $map = [];
        foreach (array_slice($rows, 0, 15, true) as $i => $row) {
            $found = [];
            foreach ($row as $col => $cell) {
                $n = ReportText::norm($cell);
                foreach ($patterns as $role => $pattern) {
                    if ($n !== '' && ! isset($found[$role]) && preg_match($pattern, $n) === 1) {
                        $found[$role] = $col;
                        break;
                    }
                }
            }
            if (count($found) >= 4 && isset($found['dren'], $found['nom'], $found['naissance'])) {
                $headerIndex = $i;
                $map = $found;
                break;
            }
        }
        if ($headerIndex === null) {
            return back()->withInput()->withErrors(['file' => 'Colonnes non reconnues. Attendu : DREN, CISCO, Nom, Prénom(s), Date de naissance, Genre. Téléchargez le modèle.']);
        }

        // --- référentiel
        $drenByNorm = [];
        foreach (DB::table('drens')->get(['id', 'nom']) as $d) {
            $drenByNorm[ReportText::norm((string) $d->nom)] = (int) $d->id;
        }
        $ciscoByNorm = [];
        foreach (DB::table('ciscos')->get(['id', 'dren_id', 'nom']) as $c) {
            $ciscoByNorm[(int) $c->dren_id][ReportText::norm((string) $c->nom)] = (int) $c->id;
        }

        $user = $request->user()?->name;
        $now = now();
        $ok = 0;
        $errors = [];
        $fillDren = '';
        $fillCisco = '';
        for ($i = $headerIndex + 1, $n = count($rows); $i < $n; $i++) {
            $row = $rows[$i];
            $get = fn (string $role) => isset($map[$role]) ? trim((string) ($row[$map[$role]] ?? '')) : '';
            $line = $i + 1;
            if ($get('nom') === '' && $get('naissance') === '' && $get('dren') === '') {
                continue;
            }
            $drenName = $get('dren') !== '' ? $get('dren') : $fillDren;
            if ($get('dren') !== '' && ReportText::norm($get('dren')) !== ReportText::norm($fillDren)) {
                $fillCisco = '';
            }
            $fillDren = $drenName;
            $ciscoName = $get('cisco') !== '' ? $get('cisco') : $fillCisco;
            $fillCisco = $ciscoName;

            $drenId = $drenByNorm[ReportText::norm($drenName)] ?? null;
            if ($drenId === null) {
                $errors[] = "Ligne {$line} : DREN « {$drenName} » inconnue.";

                continue;
            }
            $ciscoId = null;
            if ($ciscoName !== '') {
                $ciscoId = $ciscoByNorm[$drenId][ReportText::norm($ciscoName)] ?? null;
                if ($ciscoId === null) {
                    $errors[] = "Ligne {$line} : CISCO « {$ciscoName} » inconnue dans la DREN « {$drenName} ».";

                    continue;
                }
            }
            $birth = $this->parseDate($get('naissance'));
            if ($birth === null || $birth >= now()->format('Y-m-d') || $birth < '1900-01-01') {
                $errors[] = "Ligne {$line} : date de naissance « {$get('naissance')} » illisible ou impossible.";

                continue;
            }
            $genre = $this->parseGenre($get('genre'));
            if ($genre === null) {
                $errors[] = "Ligne {$line} : genre « {$get('genre')} » non reconnu (M ou F).";

                continue;
            }
            $nom = mb_strtoupper(mb_substr($get('nom'), 0, 120));
            if ($nom === '') {
                $errors[] = "Ligne {$line} : nom manquant.";

                continue;
            }
            $data = ['annee' => $annee, 'type_examen' => $type, 'dren_id' => $drenId, 'cisco_id' => $ciscoId, 'nom' => $nom, 'prenom' => $get('prenom') !== '' ? mb_substr($get('prenom'), 0, 160) : null, 'date_naissance' => $birth, 'genre' => $genre];
            if ($this->duplicate($data)) {
                $errors[] = "Ligne {$line} : {$nom} déjà saisi (ignoré).";

                continue;
            }
            DB::table('age_candidates')->insert($data + ['saisi_par' => $user, 'created_at' => $now, 'updated_at' => $now]);
            $ok++;
        }

        AuditLog::record($request, 'age_candidats_import', ['annee' => $annee, 'examen' => $type, 'importes' => $ok, 'rejetes' => count($errors)]);
        $redirect = redirect()->route('ages.index', ['annee' => $annee, 'type_examen' => $type])
            ->with('status', "{$ok} candidat(s) importé(s)".($errors !== [] ? ', '.count($errors).' ligne(s) rejetée(s).' : '.'));

        return $errors === [] ? $redirect : $redirect->with('import_errors', array_slice($errors, 0, 25));
    }

    // ---------------------------------------------------------------- privé

    /** @return array<string,mixed> */
    private function filters(Request $request): array
    {
        $annee = trim((string) $request->query('annee', ''));
        if (preg_match('/^\d{4}-\d{4}$/', $annee) !== 1) {
            $annee = (string) (DB::table('age_candidates')->orderByDesc('annee')->value('annee') ?: $this->defaultYear());
        }
        $type = strtoupper((string) $request->query('type_examen', 'BEPC'));
        $ref = (string) $request->query('ref', '');
        try {
            $ref = $ref !== '' ? Carbon::parse($ref)->format('Y-m-d') : now()->format('Y-m-d');
        } catch (\Throwable $e) {
            $ref = now()->format('Y-m-d');
        }

        return [
            'annee' => $annee,
            'type' => in_array($type, ['BEPC', 'CEPE'], true) ? $type : 'BEPC',
            'n' => (int) $request->query('n', 5) === 10 ? 10 : 5,
            'niveau' => $request->query('niveau') === 'dren' ? 'dren' : 'cisco',
            'ref' => $ref,
            'dren_id' => (int) $request->query('dren_id', 0),
            'cisco_id' => (int) $request->query('cisco_id', 0),
            'genre' => in_array($request->query('genre'), ['M', 'F'], true) ? (string) $request->query('genre') : '',
            'q' => trim((string) $request->query('q', '')),
            'manque' => $request->boolean('manque'),
        ];
    }

    private function defaultYear(): string
    {
        $y = (int) now()->format('Y');

        return (int) now()->format('n') >= 8 ? $y.'-'.($y + 1) : ($y - 1).'-'.$y;
    }

    /** Candidats de l'examen et de l'année choisis, avec les filtres (sans colonnes sélectionnées). */
    private function scoped(array $f): Builder
    {
        return $this->base($f)->select(['a.*', 'd.nom as dren', 'c.nom as cisco']);
    }

    private function base(array $f): Builder
    {
        $q = DB::table('age_candidates as a')
            ->leftJoin('drens as d', 'd.id', '=', 'a.dren_id')
            ->leftJoin('ciscos as c', 'c.id', '=', 'a.cisco_id')
            ->where('a.annee', $f['annee'])->where('a.type_examen', $f['type']);
        if ($f['dren_id'] > 0) {
            $q->where('a.dren_id', $f['dren_id']);
        }
        if ($f['cisco_id'] > 0) {
            $q->where('a.cisco_id', $f['cisco_id']);
        }
        if ($f['genre'] !== '') {
            $q->where('a.genre', $f['genre']);
        }
        if ($f['q'] !== '') {
            $q->where(fn ($w) => $w->where('a.nom', 'like', '%'.$f['q'].'%')->orWhere('a.prenom', 'like', '%'.$f['q'].'%'));
        }

        return $q;
    }

    /** Une ligne par CISCO (ou par DREN) : nombre de candidats saisis, le plus jeune, le plus âgé. */
    private function coverage(array $f): Collection
    {
        $byDren = $f['niveau'] === 'dren';
        $query = $byDren
            ? DB::table('drens as d')
                ->leftJoin('age_candidates as a', function ($j) use ($f) {
                    $j->on('a.dren_id', '=', 'd.id')->where('a.annee', '=', $f['annee'])->where('a.type_examen', '=', $f['type']);
                })
                ->groupBy('d.id', 'd.nom')
                ->selectRaw('d.id as zone_id, d.nom as dren, NULL as cisco')
            : DB::table('ciscos as c')
                ->join('drens as d', 'd.id', '=', 'c.dren_id')
                ->leftJoin('age_candidates as a', function ($j) use ($f) {
                    $j->on('a.cisco_id', '=', 'c.id')->where('a.annee', '=', $f['annee'])->where('a.type_examen', '=', $f['type']);
                })
                ->groupBy('c.id', 'c.nom', 'd.nom')
                ->selectRaw('c.id as zone_id, d.nom as dren, c.nom as cisco');

        if ($f['dren_id'] > 0) {
            $query->where('d.id', $f['dren_id']);
        }
        $rows = $query
            ->selectRaw('COUNT(a.id) as n, MIN(a.date_naissance) as plus_age, MAX(a.date_naissance) as plus_jeune, COALESCE(SUM(a.source_verifiee), 0) as verif, COALESCE(SUM(a.appele), 0) as called')
            ->orderBy('d.nom')
            ->when(! $byDren, fn ($q) => $q->orderBy('c.nom'))
            ->get();

        return $rows->map(function ($r) {
            $r->n = (int) $r->n;

            return $r;
        });
    }

    /** Ajoute l'âge (années et mois) à la date de référence. */
    private function decorate(Collection $rows, Carbon $ref): Collection
    {
        return $rows->map(function ($row) use ($ref) {
            $birth = Carbon::parse($row->date_naissance);
            $diff = $birth->diff($ref);
            $row->age_text = $diff->y.' an'.($diff->y > 1 ? 's' : '').($diff->m > 0 ? ' '.$diff->m.' mois' : '');
            $row->age_years = $diff->y;
            $row->naissance_fr = $birth->format('d/m/Y');

            return $row;
        });
    }

    /** @return array<string,mixed> */
    private function validated(Request $request, bool $withContext): array
    {
        $v = $request->validate([
            'annee' => ['required', 'regex:/^\d{4}-\d{4}$/'],
            'type_examen' => ['required', 'in:BEPC,CEPE'],
            'dren_id' => ['required', 'integer', 'exists:drens,id'],
            'cisco_id' => ['nullable', 'integer', 'exists:ciscos,id'],
            'nom' => ['required', 'string', 'max:120'],
            'prenom' => ['nullable', 'string', 'max:160'],
            'date_naissance' => ['required', 'date', 'before:today', 'after:1900-01-01'],
            'genre' => ['required', 'in:M,F'],
            'remarque' => ['nullable', 'string', 'max:500'],
        ], ['annee.regex' => 'L\'année scolaire doit avoir la forme 2025-2026.', 'date_naissance.before' => 'La date de naissance doit être passée.']);

        if (! empty($v['cisco_id']) && ! DB::table('ciscos')->where('id', $v['cisco_id'])->where('dren_id', $v['dren_id'])->exists()) {
            throw \Illuminate\Validation\ValidationException::withMessages(['cisco_id' => 'Cette CISCO n\'appartient pas à la DREN choisie.']);
        }

        return [
            'annee' => $v['annee'], 'type_examen' => $v['type_examen'], 'dren_id' => (int) $v['dren_id'],
            'cisco_id' => ! empty($v['cisco_id']) ? (int) $v['cisco_id'] : null,
            'nom' => mb_strtoupper(trim($v['nom'])), 'prenom' => trim((string) ($v['prenom'] ?? '')) ?: null,
            'date_naissance' => $v['date_naissance'], 'genre' => $v['genre'], 'remarque' => trim((string) ($v['remarque'] ?? '')) ?: null,
        ];
    }

    private function duplicate(array $d): bool
    {
        return DB::table('age_candidates')
            ->where('annee', $d['annee'])->where('type_examen', $d['type_examen'])
            ->where('nom', $d['nom'])->where('date_naissance', $d['date_naissance'])
            ->where(fn ($q) => $d['prenom'] === null ? $q->whereNull('prenom') : $q->where('prenom', $d['prenom']))
            ->exists();
    }

    private function parseDate(string $raw): ?string
    {
        $raw = trim($raw);
        if ($raw === '') {
            return null;
        }
        if (is_numeric($raw) && (float) $raw > 3000 && (float) $raw < 80000) {
            return ExcelDate::excelToDateTimeObject((float) $raw)->format('Y-m-d');
        }
        if (preg_match('#^(\d{1,2})[/\-.](\d{1,2})[/\-.](\d{4})$#', $raw, $m) === 1 && checkdate((int) $m[2], (int) $m[1], (int) $m[3])) {
            return sprintf('%04d-%02d-%02d', $m[3], $m[2], $m[1]);
        }
        if (preg_match('#^(\d{4})[/\-.](\d{1,2})[/\-.](\d{1,2})$#', $raw, $m) === 1 && checkdate((int) $m[2], (int) $m[3], (int) $m[1])) {
            return sprintf('%04d-%02d-%02d', $m[1], $m[2], $m[3]);
        }

        return null;
    }

    private function parseGenre(string $raw): ?string
    {
        $n = ReportText::norm($raw);
        if (in_array($n, ['m', 'h', 'g', 'masculin', 'garcon', 'homme'], true)) {
            return 'M';
        }
        if (in_array($n, ['f', 'feminin', 'fille', 'femme'], true)) {
            return 'F';
        }

        return null;
    }

    /** @return array<int,array<int,string>> */
    private function readFile(string $path, string $name): array
    {
        $ext = strtolower(pathinfo($name, PATHINFO_EXTENSION));
        if (in_array($ext, ['csv', 'txt', 'tsv'], true)) {
            $content = (string) file_get_contents($path);
            $content = preg_replace('/^\xEF\xBB\xBF/', '', $content) ?? $content;
            if (! mb_check_encoding($content, 'UTF-8')) {
                $content = mb_convert_encoding($content, 'UTF-8', 'Windows-1252');
            }
            $lines = preg_split('/\r\n|\r|\n/', $content) ?: [];
            $counts = [';' => substr_count((string) ($lines[0] ?? ''), ';'), ',' => substr_count((string) ($lines[0] ?? ''), ','), "\t" => substr_count((string) ($lines[0] ?? ''), "\t")];
            arsort($counts);
            $delimiter = (string) array_key_first($counts);

            return array_values(array_map(fn ($l) => array_map('trim', str_getcsv($l, $delimiter)), array_filter($lines, fn ($l) => trim($l) !== '')));
        }

        $sheet = IOFactory::load($path)->getActiveSheet();

        return array_map(fn ($row) => array_map(fn ($v) => trim((string) $v), $row), $sheet->toArray(null, true, false, false));
    }
}
