<?php

namespace App\Http\Controllers;

use App\Models\AuditLog;
use App\Models\GlobalSetting;
use App\Services\BepcInscriptionConfig;
use App\Services\Saisie\SaisieImportParser;
use App\Services\Saisie\SaisieImportResolver;
use App\Services\Saisie\SaisieImportWriter;
use App\Services\Saisie\SaisieTemplateBuilder;
use App\Services\Saisie\TabularFileReader;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\View\View;
use InvalidArgumentException;

/**
 * Import d'un canevas (Excel / CSV) dans la saisie.
 *  - Canevas d'un seul centre, sans noms : le centre est choisi dans la plateforme, les salles préremplissent le formulaire
 *    (l'agent vérifie puis enregistre comme d'habitude).
 *  - Canevas avec noms (un ou plusieurs centres) : les noms viennent du fichier ; un aperçu demande confirmation pour
 *    tout nom absent de la base (ajouter ou rapprocher d'un nom existant) avant d'enregistrer.
 */
class SaisieImportController extends Controller
{
    public function __construct(
        private readonly TabularFileReader $reader,
        private readonly SaisieImportParser $parser,
        private readonly SaisieImportResolver $resolver,
        private readonly SaisieImportWriter $writer,
        private readonly SaisieTemplateBuilder $templates,
        private readonly BepcInscriptionConfig $config,
    ) {
    }

    public function template(Request $request)
    {
        $type = $this->type($request);
        $mode = $request->query('mode') === 'multi' ? 'multi' : 'wide';
        $path = $this->templates->build($type, $mode, (int) $request->query('salles', 8));
        $name = 'canevas-'.strtolower($type).'-'.($mode === 'multi' ? 'plusieurs-centres' : 'un-centre').'.xlsx';

        return response()->download($path, $name)->deleteFileAfterSend(true);
    }

    public function analyse(Request $request): RedirectResponse
    {
        $request->validate(
            ['import_file' => ['required', 'file', 'max:10240', 'mimes:xlsx,xls,ods,csv,txt']],
            ['import_file.required' => 'Choisissez un fichier Excel ou CSV à importer.', 'import_file.mimes' => 'Format accepté : Excel (.xlsx, .xls, .ods) ou CSV.']
        );

        $type = $this->type($request);
        $file = $request->file('import_file');
        $keep = $request->except(['import_file', '_token']);

        try {
            $parsed = $this->parser->parse($this->reader->read($file->getRealPath(), $file->getClientOriginalName()), $type);
        } catch (InvalidArgumentException $e) {
            return back()->withInput($keep)->withErrors(['import_file' => $e->getMessage()]);
        } catch (\Throwable $e) {
            return back()->withInput($keep)->withErrors(['import_file' => 'Lecture impossible : '.$e->getMessage()]);
        }

        // --- Noms dans le canevas : aperçu avec confirmations.
        if ($parsed['named']) {
            $token = Str::random(32);
            Storage::disk('local')->put('saisie-imports/'.$token.'.json', json_encode([
                'type' => $type,
                'annee' => (string) $request->input('annee', ''),
                'default_axe' => (string) $request->input('axe_dispatching', ''),
                'default_point' => (string) $request->input('point_largage', ''),
                'blocks' => $parsed['blocks'],
            ], JSON_UNESCAPED_UNICODE));

            return redirect()->route('bepc.repartition.import.preview', $token);
        }

        // --- Sans noms : on préremplit le formulaire (le centre choisi dans la plateforme est conservé).
        $block = $parsed['blocks'][0];
        if ($block['errors'] !== []) {
            return back()->withInput($keep)->withErrors(['import_file' => implode(' ', array_slice($block['errors'], 0, 4))]);
        }

        $input = $keep;
        $input['nombre_salles'] = $block['nombre_salles'];
        $input['salles_inutilisables'] = implode(',', $block['unavailable']);
        $detail = $type === 'BEPC' && $this->config->isEnabled();
        $totals = [];
        $categories = [];
        $foreign = [];
        foreach ($block['rooms'] as $room => $data) {
            if ($data['unavailable']) {
                continue;
            }
            $totals[$room] = $data['total'];
            if ($detail) {
                $categories[$room] = $data['values'];
            }
            if ($data['foreign'] > 0) {
                $foreign[$room] = $data['foreign'];
            }
        }
        unset($input['effectifs'], $input['effectifs_total'], $input['categories'], $input['foreign_effectifs']);
        if ($type === 'CEPE') {
            $input['effectifs_total'] = $totals;
        } else {
            $input['effectifs'] = $totals;
            if ($detail) {
                $input['categories'] = $categories;
            }
            if ($foreign !== []) {
                $input['foreign_effectifs'] = $foreign;
            }
        }
        if ($block['axe'] !== '') {
            $input['axe_dispatching'] = $block['axe'];
        }
        if ($type === 'BEPC' && $block['point'] !== '') {
            $input['point_largage'] = $block['point'];
        }

        AuditLog::record($request, 'saisie_import_prerempli', ['type' => $type, 'salles' => $block['nombre_salles'], 'indisponibles' => count($block['unavailable']), 'candidats' => $block['candidats']]);

        return redirect()
            ->route('bepc.repartition.create', ['type_examen' => $type, 'nombre_salles' => $block['nombre_salles']])
            ->withInput($input)
            ->with('status', 'Canevas importé : '.$block['nombre_salles'].' salle(s), '.count($block['unavailable']).' indisponible(s), '.number_format($block['candidats'], 0, ',', ' ').' candidats. Vérifiez le centre et les effectifs, puis enregistrez.')
            ->with('import_warnings', array_slice($block['warnings'], 0, 12));
    }

    public function preview(Request $request, string $token): View|RedirectResponse
    {
        $payload = $this->load($token);
        if ($payload === null) {
            return $this->expired();
        }

        return $this->render($payload, $token, [], (string) ($payload['default_axe'] ?? ''), (string) ($payload['default_point'] ?? ''), (string) ($payload['annee'] ?? ''));
    }

    // public function confirm(Request $request, string $token): View|RedirectResponse
    // {
    //     $payload = $this->load($token);
    //     if ($payload === null) {
    //         return $this->expired();
    //     }

    //     $request->validate(['annee' => ['required', 'regex:/^\d{4}-\d{4}$/']], ['annee.regex' => 'L\'année scolaire doit avoir la forme 2025-2026.']);
    //     $annee = (string) $request->input('annee');
    //     $defaultAxe = trim((string) $request->input('default_axe', ''));
    //     $defaultPoint = trim((string) $request->input('default_point', ''));
    //     $decisions = array_filter(array_map('strval', (array) $request->input('decisions', [])), fn ($v) => $v !== '');

    //     if ($request->input('action') !== 'import') {
    //         return $this->render($payload, $token, $decisions, $defaultAxe, $defaultPoint, $annee);
    //     }

    //     $type = (string) $payload['type'];
    //     $axes = $this->configured('dispatching_axes');
    //     $points = $this->configured('dispatching_drop_points');
    //     $by = (string) ($request->user()?->name ?? '');
    //     $imported = 0;
    //     $candidats = 0;
    //     $problems = [];
    //     $pending = 0;

    //     foreach ($payload['blocks'] as $i => $block) {
    //         if (! empty($block['done'])) {
    //             continue;
    //         }
    //         $resolved = $this->resolver->resolve($block, $type, $decisions, $defaultAxe, $defaultPoint, $axes, $points);
    //         $label = $this->label($block);

    //         if ($resolved['status'] === 'skip') {
    //             $payload['blocks'][$i]['done'] = true;
    //             $problems[] = $label.' : ignoré à votre demande.';

    //             continue;
    //         }
    //         if ($resolved['status'] === 'error') {
    //             $problems[] = $label.' : '.implode(' ', array_slice(array_merge($block['errors'], array_map(fn ($r) => "salle {$r} sans effectif", $block['empty_rooms'] ?? [])), 0, 3));

    //             continue;
    //         }
    //         if ($resolved['status'] === 'pending') {
    //             $pending++;

    //             continue;
    //         }

    //         try {
    //             $ids = $this->resolver->materialize($resolved, $block, $type);
    //             if ($resolved['axe_add']) {
    //                 $this->writer->appendConfigured('dispatching_axes', $resolved['axe']);
    //             }
    //             if ($resolved['point_add']) {
    //                 $this->writer->appendConfigured('dispatching_drop_points', $resolved['point']);
    //             }
    //             $candidats += $this->writer->save($ids['ce'], $annee, $type, $block, $resolved['axe'], $resolved['point'], $by);
    //             $payload['blocks'][$i]['done'] = true;
    //             $imported++;
    //         } catch (\Throwable $e) {
    //             $problems[] = $label.' : '.$e->getMessage();
    //         }
    //     }

    //     AuditLog::record($request, 'saisie_import_centres', ['type' => $type, 'annee' => $annee, 'centres' => $imported, 'candidats' => $candidats, 'en_attente' => $pending, 'problemes' => count($problems)]);

    //     $message = $imported.' centre(s) enregistré(s), '.number_format($candidats, 0, ',', ' ').' candidats.';
    //     if ($pending === 0) {
    //         Storage::disk('local')->delete('saisie-imports/'.$token.'.json');
    //         $redirect = redirect()->route('bepc.repartition.create', ['type_examen' => $type])->with('status', $message);

    //         return $problems === [] ? $redirect : $redirect->with('import_warnings', $problems);
    //     }

    //     Storage::disk('local')->put('saisie-imports/'.$token.'.json', json_encode($payload, JSON_UNESCAPED_UNICODE));

    //     return redirect()->route('bepc.repartition.import.preview', $token)
    //         ->with('status', $message.' '.$pending.' centre(s) attendent encore une confirmation.')
    //         ->with('import_warnings', $problems);
    // }
        public function confirm(Request $request, string $token): View|RedirectResponse
    {
        $payload = $this->load($token);
        if ($payload === null) {
            return $this->expired();
        }

        $request->validate(['annee' => ['required', 'regex:/^\d{4}-\d{4}$/']], ['annee.regex' => 'L\'année scolaire doit avoir la forme 2025-2026.']);
        $annee = (string) $request->input('annee');
        $defaultAxe = trim((string) $request->input('default_axe', ''));
        $defaultPoint = trim((string) $request->input('default_point', ''));
        $decisions = array_filter(array_map('strval', (array) $request->input('decisions', [])), fn ($v) => $v !== '');
        $provinceChoices = (array) $request->input('provinces', []);

        if ($request->input('action') !== 'import') {
            return $this->render($payload, $token, $decisions, $defaultAxe, $defaultPoint, $annee);
        }

        $type = (string) $payload['type'];
        $axes = $this->configured('dispatching_axes');
        $points = $this->configured('dispatching_drop_points');
        $by = (string) ($request->user()?->name ?? '');
        $levels = ['dren' => 'DREN', 'cisco' => 'CISCO', 'cc' => 'centre de correction', 'ce' => 'centre d\'écrit', 'axe' => 'axe', 'point' => 'point de largage'];
        $imported = 0;
        $candidats = 0;
        $problems = [];
        $done = [];
        $pending = 0;

        foreach ($payload['blocks'] as $i => $block) {
            if (! empty($block['done'])) {
                continue;
            }
            $resolved = $this->resolver->resolve($block, $type, $decisions, $defaultAxe, $defaultPoint, $axes, $points);
            $label = $this->label($block);

            if ($resolved['status'] === 'skip') {
                $payload['blocks'][$i]['done'] = true;
                $problems[] = $label.' : ignoré à votre demande.';

                continue;
            }
            if ($resolved['status'] === 'error') {
                $problems[] = $label.' : non importé — '.implode(' ', array_slice(array_merge($block['errors'], array_map(fn ($r) => "salle {$r} sans effectif", $block['empty_rooms'] ?? [])), 0, 3));

                continue;
            }
            if ($resolved['status'] === 'pending') {
                $pending++;
                $waiting = [];
                foreach ($resolved['items'] as $item) {
                    if (in_array($item['state'], ['pending', 'blocked'], true)) {
                        $waiting[] = ($levels[$item['level']] ?? $item['level']).($item['name'] !== '' ? ' « '.$item['name'].' »' : '');
                    }
                }
                $problems[] = $label.' : non importé, choix manquant pour '.implode(', ', $waiting).'.';

                continue;
            }

            try {
                $ids = $this->resolver->materialize($resolved, $block, $type, $provinceChoices);
                if ($resolved['axe_add']) {
                    $this->writer->appendConfigured('dispatching_axes', $resolved['axe']);
                }
                if ($resolved['point_add']) {
                    $this->writer->appendConfigured('dispatching_drop_points', $resolved['point']);
                }
                $saved = $this->writer->save($ids['ce'], $annee, $type, $block, $resolved['axe'], $resolved['point'], $by);
                $candidats += $saved;
                $payload['blocks'][$i]['done'] = true;
                $imported++;
                $done[] = $label.' → '.($block['nombre_salles'] - count($block['unavailable'])).' salle(s), '.number_format($saved, 0, ',', ' ').' candidats, année '.$annee;
            } catch (\Throwable $e) {
                $problems[] = $label.' : '.$e->getMessage();
            }
        }

        AuditLog::record($request, 'saisie_import_centres', ['type' => $type, 'annee' => $annee, 'centres' => $imported, 'candidats' => $candidats, 'en_attente' => $pending, 'problemes' => count($problems)]);

        $message = $imported.' centre(s) enregistré(s) pour '.$annee.', '.number_format($candidats, 0, ',', ' ').' candidats.';
        if ($pending === 0) {
            Storage::disk('local')->delete('saisie-imports/'.$token.'.json');
            $redirect = redirect()->route('bepc.repartition.create', ['type_examen' => $type])->with('status', $message)->with('import_done', array_slice($done, 0, 30));

            return $problems === [] ? $redirect : $redirect->with('import_warnings', $problems);
        }

        Storage::disk('local')->put('saisie-imports/'.$token.'.json', json_encode($payload, JSON_UNESCAPED_UNICODE));

        return redirect()->route('bepc.repartition.import.preview', $token)
            ->with('status', $message.' '.$pending.' centre(s) attendent encore une confirmation.')
            ->with('import_done', array_slice($done, 0, 30))
            ->with('import_warnings', $problems);
    }

    // ---------------------------------------------------------------- privé

    private function render(array $payload, string $token, array $decisions, string $defaultAxe, string $defaultPoint, string $annee): View
    {
        $type = (string) $payload['type'];
        $axes = $this->configured('dispatching_axes');
        $points = $this->configured('dispatching_drop_points');

        $rows = [];
        $counts = ['ready' => 0, 'pending' => 0, 'error' => 0, 'skip' => 0, 'done' => 0];
        foreach ($payload['blocks'] as $i => $block) {
            if (! empty($block['done'])) {
                $counts['done']++;

                continue;
            }
            $resolved = $this->resolver->resolve($block, $type, $decisions, $defaultAxe, $defaultPoint, $axes, $points);
            $counts[$resolved['status']] = ($counts[$resolved['status']] ?? 0) + 1;
            $rows[] = ['i' => $i, 'block' => $block, 'resolved' => $resolved, 'label' => $this->label($block)];
        }
        $order = ['pending' => 0, 'error' => 1, 'skip' => 2, 'ready' => 3];
        usort($rows, fn ($a, $b) => ($order[$a['resolved']['status']] ?? 9) <=> ($order[$b['resolved']['status']] ?? 9));

        return view('bepc-repartition.import-preview', [
            'token' => $token,
            'type' => $type,
            'annee' => $annee !== '' ? $annee : ((string) ($payload['annee'] ?? '')),
            'rows' => $rows,
            'counts' => $counts,
            'decisions' => $decisions,
            'defaultAxe' => $defaultAxe,
            'defaultPoint' => $defaultPoint,
            'axes' => $axes,
            'points' => $points,
            'provinces' => \App\Models\Province::query()->orderBy('nom')->get(['id', 'nom']),
            'levels' => ['dren' => 'DREN', 'cisco' => 'CISCO', 'cc' => 'Centre de correction', 'ce' => 'Centre d\'écrit', 'axe' => 'Axe de dispatching', 'point' => 'Point de largage'],
        ]);
    }

    /** @return array<string,mixed>|null */
    private function load(string $token): ?array
    {
        if (preg_match('/^[A-Za-z0-9]{32}$/', $token) !== 1 || ! Storage::disk('local')->exists('saisie-imports/'.$token.'.json')) {
            return null;
        }
        $data = json_decode((string) Storage::disk('local')->get('saisie-imports/'.$token.'.json'), true);

        return is_array($data) ? $data : null;
    }

    private function expired(): RedirectResponse
    {
        return redirect()->route('bepc.repartition.create')->withErrors(['import_file' => 'Import expiré ou déjà terminé : recommencez l\'envoi du fichier.']);
    }

    private function type(Request $request): string
    {
        $type = strtoupper((string) ($request->input('type_examen') ?: $request->query('type_examen', 'BEPC')));

        return in_array($type, ['BEPC', 'CEPE'], true) ? $type : 'BEPC';
    }

    private function label(array $block): string
    {
        $n = $block['names'];

        return trim(implode(' › ', array_filter([$n['dren'], $n['cisco'], $n['ce'] !== '' ? $n['ce'] : $n['cc']]))) ?: 'Centre sans nom';
    }

    /** @return array<int,string> */
    private function configured(string $column): array
    {
        $text = (string) (GlobalSetting::query()->value($column) ?? '');

        return array_values(array_unique(array_filter(array_map('trim', preg_split('/\r\n|\r|\n/', $text) ?: []))));
    }
}
