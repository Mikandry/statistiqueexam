<?php

use App\Http\Controllers\Admin\AnomalyController;
use App\Http\Controllers\Admin\DatabaseManagerController;
use App\Http\Controllers\Admin\ReportDataController;
use App\Http\Controllers\ReportCenterController;
use App\Http\Controllers\RepartitionEquitableController;
use App\Http\Controllers\Admin\StatisticController;
use App\Http\Controllers\CorrectionRequestController;
use App\Http\Controllers\Admin\AuditLogController;
use App\Http\Controllers\Admin\ReferenceManagementController;
use App\Http\Controllers\Admin\UserManagementController;
use App\Http\Controllers\BepcRepartitionController;
use App\Http\Controllers\CapCaeResultController;
use App\Http\Controllers\AuthController;
use App\Http\Controllers\DecisionCentreController;
use App\Http\Controllers\ExamResultController;
use App\Http\Controllers\InventoryController;
use App\Http\Controllers\HomeController;
use App\Http\Controllers\HrAgentController;
use App\Http\Controllers\HrDashboardController;
use App\Http\Controllers\HrDocumentController;
use App\Http\Controllers\HrPersonnelController;
use App\Http\Controllers\Admin\HrSettingsController;
use App\Http\Controllers\CandidateAgeController;
use App\Http\Controllers\ReferenceImportController;
use App\Http\Controllers\RepartitionReportController;
use App\Http\Controllers\SaisieImportController;
use App\Http\Controllers\Vacation2026Controller;
use App\Http\Controllers\Vacation2026DashboardController;
use App\Http\Controllers\Vacation2026BesoinsController;
use Illuminate\Support\Facades\Route;


// Route::get('/', function () {
//     return redirect()->route(auth()->check() ? 'bepc.repartition.create' : 'login');
// });
Route::get('/', function () {
    return redirect()->route(auth()->check() ? 'home' : 'login');
});



Route::middleware('guest')->group(function () {
    Route::get('/login', [AuthController::class, 'showLoginForm'])->name('login');
    Route::post('/login', [AuthController::class, 'login'])->name('login.attempt');
    Route::get('/register', [AuthController::class, 'showRegisterForm'])->name('register');
    Route::post('/register', [AuthController::class, 'register'])->name('register.store');
});

Route::post('/logout', [AuthController::class, 'logout'])
    ->middleware('auth')
    ->name('logout');

Route::middleware(['auth', 'nonlogistique'])->group(function () {
    Route::get('/carte/coordonnees', [\App\Http\Controllers\MapController::class, 'coordinates'])->name('carte.coordonnees');
    Route::put('/carte/coordonnees', [\App\Http\Controllers\MapController::class, 'saveCoordinates'])->name('carte.coordonnees.save');
    Route::put('/carte/parametres', [\App\Http\Controllers\MapController::class, 'saveSettings'])->name('carte.parametres');
    Route::get('/carte/modele-csv', [\App\Http\Controllers\MapController::class, 'template'])->name('carte.modele');
    Route::post('/carte/import', [\App\Http\Controllers\MapController::class, 'import'])->name('carte.import');
    Route::get('/resultats-cap-cae', [CapCaeResultController::class, 'index'])
        ->name('cap-cae-results.index');
    Route::post('/resultats-cap-cae/import', [CapCaeResultController::class, 'import'])
        ->name('cap-cae-results.import');
    Route::put('/resultats-cap-cae/{batch}/settings', [CapCaeResultController::class, 'updateSettings'])
        ->name('cap-cae-results.settings');
    Route::get('/resultats-cap-cae/{batch}/preview', [CapCaeResultController::class, 'preview'])
        ->name('cap-cae-results.preview');
    Route::get('/resultats-cap-cae/{batch}/pdf', [CapCaeResultController::class, 'exportPdf'])
        ->name('cap-cae-results.pdf');
    Route::get('/resultats-cap-cae/{batch}/excel', [CapCaeResultController::class, 'exportExcel'])
        ->name('cap-cae-results.excel');
    Route::get('/resultats-cap-cae/{batch}/diplomes/preview', [CapCaeResultController::class, 'diplomaPreview'])
        ->name('cap-cae-results.diploma.preview');
    Route::get('/resultats-cap-cae/{batch}/diplomes/pdf', [CapCaeResultController::class, 'diplomaPdf'])
        ->name('cap-cae-results.diploma.pdf');
    Route::get('/resultats-cap-cae/{batch}/diplomes/excel', [CapCaeResultController::class, 'diplomaExcel'])
        ->name('cap-cae-results.diploma.excel');

    Route::get('/bepc/repartition', [BepcRepartitionController::class, 'create'])
        ->name('bepc.repartition.create');
    Route::post('/bepc/repartition', [BepcRepartitionController::class, 'store'])
        ->name('bepc.repartition.store');
            // Import d'un canevas Excel / CSV dans la saisie (CEPE et BEPC).
    Route::get('/bepc/repartition/import/modele', [SaisieImportController::class, 'template'])->name('bepc.repartition.import.template');
    Route::post('/bepc/repartition/import', [SaisieImportController::class, 'analyse'])->name('bepc.repartition.import');
    Route::get('/bepc/repartition/import/{token}', [SaisieImportController::class, 'preview'])->name('bepc.repartition.import.preview');
    Route::post('/bepc/repartition/import/{token}', [SaisieImportController::class, 'confirm'])->name('bepc.repartition.import.confirm');
    // Demande de correction envoyée à l'administrateur (effectif, point de largage, axe, centre à effacer).
    Route::get('/corrections', [CorrectionRequestController::class, 'index'])
        ->name('corrections.index');
    Route::post('/corrections', [CorrectionRequestController::class, 'store'])
        ->name('corrections.store');
        //resaka age min et max
            // Âges minimum et maximum des candidats par examen.
    Route::get('/ages', [CandidateAgeController::class, 'index'])->name('ages.index');
    Route::post('/ages', [CandidateAgeController::class, 'store'])->name('ages.store');
    Route::get('/ages/modele', [CandidateAgeController::class, 'template'])->name('ages.template');
    Route::post('/ages/import', [CandidateAgeController::class, 'import'])->name('ages.import');
    Route::put('/ages/{id}', [CandidateAgeController::class, 'update'])->whereNumber('id')->name('ages.update');
    Route::delete('/ages/{id}', [CandidateAgeController::class, 'destroy'])->whereNumber('id')->name('ages.destroy');
    Route::post('/ages/{id}/verification', [CandidateAgeController::class, 'toggle'])->whereNumber('id')->name('ages.toggle');

    // Centre des rapports : toutes les sorties (aperçu, PDF, Word, Excel, CSV) et le tableau de bord interactif.
    Route::get('/rapports', [ReportCenterController::class, 'index'])->name('reports.index');
    Route::get('/rapports/configurer', [ReportCenterController::class, 'configure'])->name('reports.configure');
    Route::post('/rapports/modeles', [ReportCenterController::class, 'storeTemplate'])->name('reports.templates.store');
    Route::delete('/rapports/modeles/{template}', [ReportCenterController::class, 'destroyTemplate'])->name('reports.templates.destroy');
    Route::get('/rapports/tableau-de-bord', [ReportCenterController::class, 'dashboard'])->name('reports.dashboard');
    Route::get('/rapports/tableau-de-bord/hors-ligne', [ReportCenterController::class, 'dashboardOffline'])->name('reports.dashboard.offline');
    Route::get('/rapports/generer/{output}/{format}', [ReportCenterController::class, 'generate'])
        ->where('output', '[a-z_]+')->where('format', 'html|pdf|docx|xlsx|csv')
        ->name('reports.generate');
    Route::get('/repartition/livre/preview', [RepartitionReportController::class, 'livrePreview'])
        ->name('repartition.livre.preview');
    Route::get('/repartition/livre/pe-ge', [RepartitionReportController::class, 'livrePeGe'])
        ->name('repartition.livre.pe-ge');
    Route::get('/repartition/livre/controle', [RepartitionReportController::class, 'livreControle'])
        ->name('repartition.livre.controle');
    // Répartition équitable du comptage des sujets (PE) et des grandes enveloppes (GE) entre les agents.
    Route::get('/repartition/equitable', [RepartitionEquitableController::class, 'index'])
        ->name('repartition.equitable');
    Route::post('/repartition/equitable/config', [RepartitionEquitableController::class, 'saveConfig'])
        ->name('repartition.equitable.save');
    Route::post('/repartition/equitable/repartir', [RepartitionEquitableController::class, 'generate'])
        ->name('repartition.equitable.generate');
    Route::post('/repartition/equitable/tache/{task}', [RepartitionEquitableController::class, 'updateTask'])
        ->whereNumber('task')->name('repartition.equitable.task');
    Route::get('/repartition/equitable/imprimer', [RepartitionEquitableController::class, 'print'])
        ->name('repartition.equitable.print');
    // Ancienne adresse conservée : les anciens liens mènent à la nouvelle page.
    Route::get('/repartition/livre/controle/auto', fn (\Illuminate\Http\Request $request) => redirect()->route('repartition.equitable', $request->query()))
        ->name('repartition.livre.controle.auto');
    Route::match(['get', 'post'], '/repartition/livre/controle/export/word', [RepartitionReportController::class, 'livreControleWord'])
        ->name('repartition.livre.controle.word');
    Route::match(['get', 'post'], '/repartition/livre/pv/auto/word', [RepartitionReportController::class, 'livrePvAutoWord'])
        ->name('repartition.livre.pv.auto.word');
    Route::get('/repartition/livre/pdf', [RepartitionReportController::class, 'livrePdf'])
        ->name('repartition.livre.pdf');
    Route::get('/repartition/livre/export/xlsx', [RepartitionReportController::class, 'livreExcel'])
        ->name('repartition.livre.excel');
    Route::get('/imports', [ReferenceImportController::class, 'index'])
        ->name('imports.index');
    Route::post('/imports/references', [ReferenceImportController::class, 'importReferences'])
        ->name('imports.references');
    Route::post('/imports/drens', [ReferenceImportController::class, 'importDrens'])
        ->name('imports.drens');
    Route::post('/imports/ciscos', [ReferenceImportController::class, 'importCiscos'])
        ->name('imports.ciscos');
    Route::post('/imports/centres-correction', [ReferenceImportController::class, 'importCentresCorrection'])
        ->name('imports.centres.correction');
    Route::post('/imports/centres-ecrit', [ReferenceImportController::class, 'importCentresEcrit'])
        ->name('imports.centres.ecrit');
});
//old HR
// Route::middleware('auth')->group(function () {
//     Route::get('/rh', [HrDashboardController::class, 'index'])
//         ->middleware('nonlogistique')
//         ->name('hr.dashboard');
//     Route::get('/rh/personnel', [HrPersonnelController::class, 'index'])
//         ->middleware('nonlogistique')
//         ->name('hr.agents.index');
//     Route::post('/rh/personnel', [HrAgentController::class, 'store'])
//         ->middleware('nonlogistique')
//         ->name('hr.agents.store');
//     Route::put('/rh/personnel/{agent}', [HrAgentController::class, 'update'])
//         ->middleware('nonlogistique')
//         ->name('hr.agents.update');
//     Route::post('/rh/personnel/{agent}/affectations', [HrAgentController::class, 'storeAssignment'])
//         ->middleware('nonlogistique')
//         ->name('hr.agents.assignments.store');
//     Route::post('/rh/personnel/{agent}/evenements', [HrAgentController::class, 'storeEvent'])
//         ->middleware('nonlogistique')
//         ->name('hr.agents.events.store');
//     Route::get('/rh/personnel/{agent}/documents/conge/{event}', [HrDocumentController::class, 'leave'])
//         ->middleware('nonlogistique')->name('hr.documents.leave');
//     Route::get('/rh/personnel/{agent}/documents/non-jouissance', [HrDocumentController::class, 'nonLeave'])
//         ->middleware('nonlogistique')->name('hr.documents.non-leave');
//     Route::get('/rh/personnel/{agent}/documents/absence/{event}', [HrDocumentController::class, 'absence'])
//         ->middleware('nonlogistique')->name('hr.documents.absence');
//     Route::get('/rh/personnel/{agent}/documents/mission/{event}', [HrDocumentController::class, 'mission'])
//         ->middleware('nonlogistique')->name('hr.documents.mission');
//     Route::get('/rh/personnel/{agent}/documents/formation/{event}', [HrDocumentController::class, 'training'])
//         ->middleware('nonlogistique')->name('hr.documents.training');
//     Route::get('/rh/personnel/{agent}/documents/{document}/preview/{event?}', [HrDocumentController::class, 'preview'])
//         ->whereIn('document', ['non-jouissance', 'conge', 'absence', 'mission', 'formation'])
//         ->middleware('nonlogistique')->name('hr.documents.preview');
//     Route::get('/rh/personnel/{agent}/documents/{document}/word/{event?}', [HrDocumentController::class, 'word'])
//         ->whereIn('document', ['non-jouissance', 'conge', 'absence', 'mission', 'formation'])
//         ->middleware('nonlogistique')->name('hr.documents.word');

//     Route::get('/resultats-examens', [ExamResultController::class, 'index'])
//         ->name('exam-results.index');
//     Route::post('/resultats-examens', [ExamResultController::class, 'store'])
//         ->name('exam-results.store');
//     Route::put('/resultats-examens/{examResult}', [ExamResultController::class, 'update'])
//         ->name('exam-results.update');
//     Route::delete('/resultats-examens/{examResult}', [ExamResultController::class, 'destroy'])
//         ->name('exam-results.destroy');
//     Route::post('/resultats-examens/{examResult}/publier', [ExamResultController::class, 'publish'])
//         ->name('exam-results.publish');
//     Route::get('/resultats-examens/export/excel', [ExamResultController::class, 'exportExcel'])
//         ->name('exam-results.export.excel');
//     Route::get('/resultats-examens/export/pdf', [ExamResultController::class, 'exportPdf'])
//         ->name('exam-results.export.pdf');

//     Route::get('/repartition/dashboard', [RepartitionReportController::class, 'dashboard'])
//         ->name('repartition.dashboard');
//     Route::put('/repartition/besoins-specifiques/{candidate}', [RepartitionReportController::class, 'updateSpecialCandidate'])
//         ->whereNumber('candidate')
//         ->name('repartition.special-candidates.update');
//     Route::get('/repartition/simulation/soubique', [RepartitionReportController::class, 'subjectSoubiqueSimulation'])
//         ->name('repartition.simulation.soubique');
//     Route::get('/repartition/simulation/soubique/pv', [RepartitionReportController::class, 'subjectSoubiquePv'])
//         ->name('repartition.simulation.soubique.pv');
//     Route::get('/repartition/tirage', [RepartitionReportController::class, 'subjectPrintSimulation'])
//         ->name('repartition.tirage');
//     Route::get('/repartition/tirage/export/xlsx', [RepartitionReportController::class, 'subjectPrintExcel'])
//         ->name('repartition.tirage.excel');
//     Route::get('/repartition/groupes', [RepartitionReportController::class, 'groupes'])
//         ->name('repartition.groupes');
//     Route::get('/repartition/recap-saisie', [RepartitionReportController::class, 'saisieRecap'])
//         ->name('repartition.saisie.recap');
//     Route::get('/repartition/statistiques/rapport', [RepartitionReportController::class, 'statsReport'])
//         ->name('repartition.stats.report');
//     Route::get('/repartition/statistiques/rapport/pdf', [RepartitionReportController::class, 'statsReportPdf'])
//         ->name('repartition.stats.report.pdf');
//     Route::get('/repartition/statistiques/rapport/word', [RepartitionReportController::class, 'statsReportWord'])
//         ->name('repartition.stats.report.word');
//     Route::get('/repartition/statistiques/rapport/simple/word', [RepartitionReportController::class, 'statsReportWordSimple'])
//         ->name('repartition.stats.report.simple.word');
//     Route::get('/repartition/statistiques/rapport/simple/pdf', [RepartitionReportController::class, 'statsReportPdfSimple'])
//         ->name('repartition.stats.report.simple.pdf');
//     Route::get('/repartition/statistiques/rapport/centres/xlsx', [RepartitionReportController::class, 'statsReportCentresExcel'])
//         ->name('repartition.stats.report.centres.excel');
//     Route::get('/repartition/export/excel', [RepartitionReportController::class, 'exportExcel'])
//         ->name('repartition.export.excel');
//     Route::get('/repartition/export/dispatching/preview', [RepartitionReportController::class, 'dispatchingPreview'])
//         ->name('repartition.export.dispatching.preview');
//     Route::get('/repartition/export/dispatching', [RepartitionReportController::class, 'exportDispatchingExcel'])
//         ->name('repartition.export.dispatching');
//     Route::get('/repartition/options-langues/stats', [RepartitionReportController::class, 'languageOptionStats'])
//         ->name('repartition.options.langues.stats');
// });
Route::middleware('auth')->group(function () {
    // La carte est visible par tous les comptes connectés ; seuls les agents (Vacation) sont réservés à l'administrateur.
    Route::get('/carte', [\App\Http\Controllers\MapController::class, 'index'])->name('carte.index');
    Route::get('/carte/donnees', [\App\Http\Controllers\MapController::class, 'data'])->name('carte.data');
 Route::get('/home', [HomeController::class, 'index'])->name('home');
    /*
    |--------------------------------------------------------------------------
    | Tableau de bord RH
    |--------------------------------------------------------------------------
    */

    Route::get('/rh', [
        HrDashboardController::class,
        'index'
    ])
        ->middleware('nonlogistique')
        ->name('hr.dashboard');

    Route::get('/rh/mon-dossier', [
        HrPersonnelController::class,
        'myProfile',
    ])->middleware('nonlogistique')->name('hr.my-profile');

    Route::post('/rh/mon-dossier/evenements', [
        HrAgentController::class,
        'storeOwnEvent',
    ])->middleware('nonlogistique')->name('hr.my-events.store');


    /*
    |--------------------------------------------------------------------------
    | ADMINISTRATION DU PERSONNEL
    |--------------------------------------------------------------------------
    */

    Route::middleware('admin')->group(function () {

        Route::get('/rh/personnel', [
            HrPersonnelController::class,
            'index'
        ])->name('hr.agents.index');

        Route::get('/rh/bilan-activites', [\App\Http\Controllers\HrActivityTotalsController::class, 'index'])->name('hr.activity.index');
        Route::get('/rh/bilan-activites/{agent}', [\App\Http\Controllers\HrActivityTotalsController::class, 'show'])->name('hr.activity.show');

        Route::get('/rh/personnel/{agent}', [
            HrPersonnelController::class,
            'show'
        ])->name('hr.agents.show');

        Route::post('/rh/personnel', [
            HrAgentController::class,
            'store'
        ])->name('hr.agents.store');

        Route::put('/rh/personnel/{agent}', [
            HrAgentController::class,
            'update'
        ])->name('hr.agents.update');

        Route::post('/rh/personnel/{agent}/affectations', [
            HrAgentController::class,
            'storeAssignment'
        ])->name('hr.agents.assignments.store');

        Route::post('/rh/personnel/{agent}/evenements', [
            HrAgentController::class,
            'storeEvent'
        ])->name('hr.agents.events.store');

        Route::put('/rh/personnel/{agent}/evenements/{event}/statut', [
            HrAgentController::class,
            'updateEventStatus',
        ])->name('hr.agents.events.status');
    });


    /*
    |--------------------------------------------------------------------------
    | DOCUMENTS
    |--------------------------------------------------------------------------
    |
    | Admin → n'importe quel agent
    | User  → son propre agent
    |
    */

    Route::get(
        '/rh/personnel/{agent}/documents/conge/{event}',
        [HrDocumentController::class, 'leave']
    )
        ->middleware('nonlogistique')
        ->name('hr.documents.leave');

    Route::get(
        '/rh/personnel/{agent}/documents/non-jouissance',
        [HrDocumentController::class, 'nonLeave']
    )
        ->middleware('nonlogistique')
        ->name('hr.documents.non-leave');

    Route::get(
        '/rh/personnel/{agent}/documents/absence/{event}',
        [HrDocumentController::class, 'absence']
    )
        ->middleware('nonlogistique')
        ->name('hr.documents.absence');

    Route::get(
        '/rh/personnel/{agent}/documents/mission/{event}',
        [HrDocumentController::class, 'mission']
    )
        ->middleware('nonlogistique')
        ->name('hr.documents.mission');

    Route::get(
        '/rh/personnel/{agent}/documents/formation/{event}',
        [HrDocumentController::class, 'training']
    )
        ->middleware('nonlogistique')
        ->name('hr.documents.training');

    Route::get(
        '/rh/personnel/{agent}/documents/{document}/preview/{event?}',
        [HrDocumentController::class, 'preview']
    )
        ->whereIn(
            'document',
            [
                'non-jouissance',
                'conge',
                'absence',
                'mission',
                'formation'
            ]
        )
        ->middleware('nonlogistique')
        ->name('hr.documents.preview');
        Route::get(
    '/rh/personnel/{agent}/documents/non-interruption',
    [HrDocumentController::class, 'nonInterruption']
)->middleware('nonlogistique')
 ->name('hr.documents.non-interruption');

        Route::get(
            '/rh/personnel/{agent}/documents/prise-service',
            [HrDocumentController::class, 'serviceStart']
        )->middleware('nonlogistique')
         ->name('hr.documents.service-start');

    Route::get(
        '/rh/personnel/{agent}/documents/administrative',
        [HrDocumentController::class, 'administrative']
    )->middleware('nonlogistique')
     ->name('hr.documents.administrative');

    Route::get(
        '/rh/personnel/{agent}/documents',
        [HrDocumentController::class, 'index']
    )->middleware('nonlogistique')
     ->name('hr.documents.index');

Route::get(
    '/rh/personnel/{agent}/documents/autre/{event?}',
    [HrDocumentController::class, 'other']
)->middleware('nonlogistique')
 ->name('hr.documents.other');
 Route::get(
    '/rh/personnel/{agent}/documents/{document}/preview/{event?}',
    [HrDocumentController::class, 'preview']
)
->whereIn('document', [
    'non-interruption',
    'prise-service',
    'non-jouissance',
    'conge',
    'absence',
    'mission',
    'formation',
    'autre',
    'fiche-administrative',
])
->middleware('nonlogistique')
->name('hr.documents.preview');


Route::get(
    '/rh/personnel/{agent}/documents/{document}/word/{event?}',
    [HrDocumentController::class, 'word']
)
->whereIn('document', [
    'non-interruption',
    'prise-service',
    'non-jouissance',
    'conge',
    'absence',
    'mission',
    'formation',
    'autre',
    'fiche-administrative',
])
->middleware('nonlogistique')
->name('hr.documents.word');


Route::get(
    '/rh/personnel/{agent}/documents/{document}/pdf/{event?}',
    [HrDocumentController::class, 'pdf']
)
->whereIn('document', [
    'non-interruption',
    'prise-service',
    'non-jouissance',
    'conge',
    'absence',
    'mission',
    'formation',
    'autre',
    'fiche-administrative',
])
->middleware('nonlogistique')
->name('hr.documents.pdf');

    Route::get(
        '/rh/personnel/{agent}/documents/{document}/word/{event?}',
        [HrDocumentController::class, 'word']
    )
        ->whereIn(
            'document',
            [
                'non-interruption',
                'prise-service',
                'non-jouissance',
                'conge',
                'absence',
                'mission',
                'formation'
            ]
        )
        ->middleware('nonlogistique')
        ->name('hr.documents.word');
        Route::get('/resultats-examens', [ExamResultController::class, 'index'])
        ->name('exam-results.index');
    Route::post('/resultats-examens', [ExamResultController::class, 'store'])
        ->name('exam-results.store');
    Route::put('/resultats-examens/{examResult}', [ExamResultController::class, 'update'])
        ->name('exam-results.update');
    Route::delete('/resultats-examens/{examResult}', [ExamResultController::class, 'destroy'])
        ->name('exam-results.destroy');
    Route::post('/resultats-examens/{examResult}/publier', [ExamResultController::class, 'publish'])
        ->name('exam-results.publish');
    Route::get('/resultats-examens/export/excel', [ExamResultController::class, 'exportExcel'])
        ->name('exam-results.export.excel');
    Route::get('/resultats-examens/export/pdf', [ExamResultController::class, 'exportPdf'])
        ->name('exam-results.export.pdf');

    Route::get('/repartition/dashboard', [RepartitionReportController::class, 'dashboard'])
        ->name('repartition.dashboard');
    Route::put('/repartition/besoins-specifiques/{candidate}', [RepartitionReportController::class, 'updateSpecialCandidate'])
        ->whereNumber('candidate')
        ->name('repartition.special-candidates.update');
    Route::get('/repartition/simulation/soubique', [RepartitionReportController::class, 'subjectSoubiqueSimulation'])
        ->name('repartition.simulation.soubique');
    Route::get('/repartition/simulation/soubique/pv', [RepartitionReportController::class, 'subjectSoubiquePv'])
        ->name('repartition.simulation.soubique.pv');
    Route::get('/repartition/tirage', [RepartitionReportController::class, 'subjectPrintSimulation'])
        ->name('repartition.tirage');
    Route::get('/repartition/tirage/export/xlsx', [RepartitionReportController::class, 'subjectPrintExcel'])
        ->name('repartition.tirage.excel');
    Route::get('/repartition/groupes', [RepartitionReportController::class, 'groupes'])
        ->name('repartition.groupes');
    Route::get('/repartition/recap-saisie', [RepartitionReportController::class, 'saisieRecap'])
        ->name('repartition.saisie.recap');
    Route::get('/repartition/statistiques/rapport', [RepartitionReportController::class, 'statsReport'])
        ->name('repartition.stats.report');
    Route::get('/repartition/statistiques/rapport/pdf', [RepartitionReportController::class, 'statsReportPdf'])
        ->name('repartition.stats.report.pdf');
    Route::get('/repartition/statistiques/rapport/word', [RepartitionReportController::class, 'statsReportWord'])
        ->name('repartition.stats.report.word');
    Route::get('/repartition/statistiques/rapport/simple/word', [RepartitionReportController::class, 'statsReportWordSimple'])
        ->name('repartition.stats.report.simple.word');
    Route::get('/repartition/statistiques/rapport/simple/pdf', [RepartitionReportController::class, 'statsReportPdfSimple'])
        ->name('repartition.stats.report.simple.pdf');
    Route::get('/repartition/statistiques/rapport/centres/xlsx', [RepartitionReportController::class, 'statsReportCentresExcel'])
        ->name('repartition.stats.report.centres.excel');
    Route::get('/repartition/export/excel', [RepartitionReportController::class, 'exportExcel'])
        ->name('repartition.export.excel');
    Route::get('/repartition/export/dispatching/preview', [RepartitionReportController::class, 'dispatchingPreview'])
        ->name('repartition.export.dispatching.preview');
    Route::get('/repartition/export/dispatching', [RepartitionReportController::class, 'exportDispatchingExcel'])
        ->name('repartition.export.dispatching');
    Route::post('/repartition/export/dispatching/ordre', [RepartitionReportController::class, 'saveDispatchingOrder'])
        ->name('repartition.export.dispatching.order.save');
    Route::get('/repartition/dispatching/colis', [\App\Http\Controllers\DispatchingDocumentController::class, 'colis'])
        ->name('repartition.dispatching.colis');
    Route::put('/repartition/dispatching/colis', [\App\Http\Controllers\DispatchingDocumentController::class, 'saveColis'])
        ->name('repartition.dispatching.colis.save');
    Route::post('/repartition/dispatching/signataires', [\App\Http\Controllers\DispatchingDocumentController::class, 'saveSignatoriesOnly'])
        ->name('repartition.dispatching.signataires');
    Route::get('/repartition/dispatching/document/{doc}/pdf', [\App\Http\Controllers\DispatchingDocumentController::class, 'pdf'])
        ->whereIn('doc', ['fiche', 'accuse'])->name('repartition.dispatching.document.pdf');
    Route::get('/repartition/dispatching/document/{doc}/word', [\App\Http\Controllers\DispatchingDocumentController::class, 'word'])
        ->whereIn('doc', ['fiche', 'accuse'])->name('repartition.dispatching.document.word');
    Route::get('/repartition/options-langues/stats', [RepartitionReportController::class, 'languageOptionStats'])
        ->name('repartition.options.langues.stats');
});

Route::middleware(['auth', 'logistics'])->group(function () {
    Route::get('/logistique/comptabilite-matieres', [InventoryController::class, 'index'])
        ->name('inventory.index');
    Route::post('/logistique/comptabilite-matieres/materiels', [InventoryController::class, 'storeMaterial'])
        ->name('inventory.materials.store');
    Route::put('/logistique/comptabilite-matieres/materiels/{material}', [InventoryController::class, 'updateMaterial'])
        ->name('inventory.materials.update');
    Route::delete('/logistique/comptabilite-matieres/materiels/{material}', [InventoryController::class, 'destroyMaterial'])
        ->name('inventory.materials.destroy');
    Route::post('/logistique/comptabilite-matieres/mouvements', [InventoryController::class, 'storeMovement'])
        ->name('inventory.movements.store');
    Route::get('/logistique/comptabilite-matieres/materiels/{material}/historique', [InventoryController::class, 'history'])
        ->name('inventory.materials.history');
    Route::get('/logistique/comptabilite-matieres/rapprochement', [InventoryController::class, 'reconciliation'])
        ->name('inventory.reconciliation');
    Route::post('/logistique/comptabilite-matieres/fournisseurs', [InventoryController::class, 'storeSupplier'])
        ->name('inventory.suppliers.store');
    Route::post('/logistique/comptabilite-matieres/commandes', [InventoryController::class, 'storeOrder'])
        ->name('inventory.orders.store');
    Route::get('/logistique/comptabilite-matieres/export/excel', [InventoryController::class, 'exportExcel'])
        ->name('inventory.export.excel');
    Route::get('/logistique/comptabilite-matieres/export/pdf', [InventoryController::class, 'exportPdf'])
        ->name('inventory.export.pdf');

    Route::get('/repartition/livraison/cepe', [RepartitionReportController::class, 'cepeLivraison'])
        ->name('repartition.livraison.cepe');
    Route::get('/repartition/livraison/cepe/export/xlsx', [RepartitionReportController::class, 'cepeLivraisonExcel'])
        ->name('repartition.livraison.cepe.excel');

    Route::get('/repartition/logistique/bepc-feuilles', [RepartitionReportController::class, 'bepcCopies'])
        ->name('repartition.logistique.bepc-copies');
    Route::post('/repartition/logistique/bepc-feuilles/code-postal', [RepartitionReportController::class, 'saveBepcCopyPostalCode'])
        ->name('repartition.logistique.bepc-copies.postal-code');
    Route::get('/repartition/logistique/bepc-feuilles/export/xlsx', [RepartitionReportController::class, 'bepcCopiesExcel'])
        ->name('repartition.logistique.bepc-copies.excel');
    Route::get('/repartition/logistique/bepc-feuilles/export/word', [RepartitionReportController::class, 'bepcCopiesWord'])
        ->name('repartition.logistique.bepc-copies.word');
    Route::get('/repartition/logistique/bepc-feuilles/pdf', [RepartitionReportController::class, 'bepcCopiesPdf'])
        ->name('repartition.logistique.bepc-copies.pdf');
});

Route::middleware(['auth', 'admin'])->group(function () {
    Route::get('/admin/rh/parametres', [HrSettingsController::class, 'index'])->name('admin.hr.settings');
    Route::put('/admin/rh/parametres', [HrSettingsController::class, 'update'])->name('admin.hr.settings.update');
    Route::put('/admin/rh/parametres/champs', [HrSettingsController::class, 'updateFields'])->name('admin.hr.settings.fields.update');
    Route::get('/repartition/vacations', [RepartitionReportController::class, 'vacations'])
        ->name('repartition.vacations');
    Route::get('/vacation-2026', [Vacation2026Controller::class, 'index'])
        ->name('vacation2026.index');
    Route::post('/vacation-2026/import', [Vacation2026Controller::class, 'import'])
        ->name('vacation2026.import');
    Route::post('/vacation-2026/settings', [Vacation2026Controller::class, 'updateSetting'])
        ->name('vacation2026.settings.update');
    Route::get('/vacation-2026/calendrier', [Vacation2026Controller::class, 'calendar'])->name('vacation2026.calendar');
    Route::post('/vacation-2026/calendrier/sessions', [Vacation2026Controller::class, 'storeCalendarSession'])->name('vacation2026.calendar.sessions.store');
    Route::post('/vacation-2026/calendrier/{session}/recalculer', [Vacation2026Controller::class, 'recalculateCalendar'])->name('vacation2026.calendar.recalculate');
    Route::put('/vacation-2026/calendrier/plans/{plan}', [Vacation2026Controller::class, 'updateCalendarPlan'])->name('vacation2026.calendar.plans.update');
    Route::post('/vacation-2026/assignments', [Vacation2026Controller::class, 'assign'])
        ->name('vacation2026.assignments.store');
    Route::delete('/vacation-2026/assignments/{assignment}', [Vacation2026Controller::class, 'removeAssignment'])
        ->name('vacation2026.assignments.destroy');
    Route::put('/vacation-2026/activities/{activity}', [Vacation2026Controller::class, 'updateActivity'])
        ->name('vacation2026.activities.update');
    Route::delete('/vacation-2026/activities/{activity}', [Vacation2026Controller::class, 'destroyActivity'])
        ->name('vacation2026.activities.destroy');
    Route::put('/vacation-2026/activity-groups/{group}', [Vacation2026Controller::class, 'updateActivityGroup'])
        ->name('vacation2026.activity-groups.update');
    Route::put('/vacation-2026/centres/{centre}/eps-capacity', [Vacation2026Controller::class, 'updateEpsCapacity'])
        ->name('vacation2026.centres.eps-capacity.update');
    Route::put('/vacation-2026/ciscos/{cisco}/manual-eps-candidates', [Vacation2026Controller::class, 'updateManualEpsCandidates'])
        ->name('vacation2026.ciscos.manual-eps-candidates.update');
    Route::post('/vacation-2026/ciscos/{cisco}/eps-centres', [Vacation2026Controller::class, 'storeEpsCentre'])
        ->name('vacation2026.eps-centres.store');
    Route::put('/vacation-2026/eps-centres/{epsCentre}', [Vacation2026Controller::class, 'updateEpsCentre'])
        ->name('vacation2026.eps-centres.update');
    Route::delete('/vacation-2026/eps-centres/{epsCentre}', [Vacation2026Controller::class, 'destroyEpsCentre'])
        ->name('vacation2026.eps-centres.destroy');
    Route::put('/vacation-2026/eps-role-rates/{epsRoleRate}', [Vacation2026Controller::class, 'updateEpsRoleRate'])
        ->name('vacation2026.eps-role-rates.update');
    Route::post('/vacation-2026/activities', [Vacation2026Controller::class, 'storeActivity'])
        ->name('vacation2026.activities.store');
    Route::get('/vacation-2026/exports/{document}/word', [Vacation2026Controller::class, 'exportWord'])
        ->name('vacation2026.exports.word');
    Route::get('/vacation-2026/exports/{document}/xlsx', [Vacation2026Controller::class, 'exportExcel'])
        ->name('vacation2026.exports.xlsx');
    Route::get('/vacation-2026/exports/{document}/pdf', [Vacation2026Controller::class, 'exportPdf'])
        ->name('vacation2026.exports.pdf');
            // Vacation 2026 — Besoins & Montants (effectifs mobilisés par activité, sans affectation d'agents)
    Route::prefix('/vacation-2026/besoins')->name('vacation2026.besoins.')->group(function () {
        Route::get('/', [Vacation2026BesoinsController::class, 'dashboard'])->name('dashboard');
        Route::get('/activites', [Vacation2026BesoinsController::class, 'activites'])->name('activites');
        Route::get('/province', [Vacation2026BesoinsController::class, 'provinces'])->name('province');
        Route::get('/dren', [Vacation2026BesoinsController::class, 'dren'])->name('dren');
        Route::get('/dren/{dren}', [Vacation2026BesoinsController::class, 'showDren'])->name('dren.show');
        Route::get('/cisco', [Vacation2026BesoinsController::class, 'cisco'])->name('cisco');
        Route::get('/cisco/{cisco}', [Vacation2026BesoinsController::class, 'showCisco'])->whereNumber('cisco')->name('cisco.show');
        Route::get('/centres', [Vacation2026BesoinsController::class, 'centres'])->name('centres');
        Route::get('/centres/{key}', [Vacation2026BesoinsController::class, 'showCentre'])->name('centres.show');
        Route::get('/export', [Vacation2026BesoinsController::class, 'export'])->name('export');
        Route::get('/structure', [Vacation2026BesoinsController::class, 'structure'])->name('structure');
        Route::post('/structure/transcription', [Vacation2026BesoinsController::class, 'storeTranscription'])->name('transcription.store');
        Route::put('/structure/transcription/{transcription}', [Vacation2026BesoinsController::class, 'updateTranscription'])->name('transcription.update');
        Route::delete('/structure/transcription/{transcription}', [Vacation2026BesoinsController::class, 'destroyTranscription'])->name('transcription.destroy');
        Route::get('/baremes', [Vacation2026BesoinsController::class, 'baremes'])->name('baremes');
        Route::put('/baremes', [Vacation2026BesoinsController::class, 'updateBaremes'])->name('baremes.update');
        Route::get('/parametres', [Vacation2026BesoinsController::class, 'parametres'])->name('parametres');
        Route::put('/parametres', [Vacation2026BesoinsController::class, 'updateParametres'])->name('parametres.update');
    });


    // Vacation 2026 Dashboards
    Route::get('/vacation-2026/dashboards/global', [Vacation2026DashboardController::class, 'global'])
        ->name('vacation2026.dashboard.global');
    Route::get('/vacation-2026/dashboards/men-central', [Vacation2026DashboardController::class, 'menCentral'])
        ->name('vacation2026.dashboard.men-central');
    Route::get('/vacation-2026/dashboards/men-central/excel', [Vacation2026DashboardController::class, 'exportMenCentralExcel'])
        ->name('vacation2026.dashboard.men-central.excel');
    Route::get('/vacation-2026/dashboards/dren', [Vacation2026DashboardController::class, 'dren'])
        ->name('vacation2026.dren');
    Route::get('/vacation-2026/dashboards/cisco', [Vacation2026DashboardController::class, 'cisco'])
        ->name('vacation2026.cisco');
    Route::get('/vacation-2026/dashboards/centre', [Vacation2026DashboardController::class, 'centre'])
        ->name('vacation2026.centre');
    Route::get('/vacation-2026/dashboards/eps', [Vacation2026DashboardController::class, 'eps'])
        ->name('vacation2026.dashboard.eps');

    Route::get('/admin/users', [UserManagementController::class, 'index'])
        ->name('admin.users.index');
    Route::post('/admin/users', [UserManagementController::class, 'store'])
        ->name('admin.users.store');
    Route::put('/admin/users/{user}', [UserManagementController::class, 'update'])
        ->name('admin.users.update');
    Route::delete('/admin/users/{user}', [UserManagementController::class, 'destroy'])
        ->name('admin.users.destroy');

    Route::get('/admin/statistics', [StatisticController::class, 'index'])
        ->name('admin.statistics.index');
    Route::put('/admin/statistics/{stat}', [StatisticController::class, 'update'])
        ->name('admin.statistics.update');
    Route::post('/admin/statistics/bulk-update', [StatisticController::class, 'updateBulk'])
        ->name('admin.statistics.bulk-update');
    Route::post('/admin/statistics/settings/general', [StatisticController::class, 'updateGeneralSettings'])
        ->name('admin.statistics.settings.general');
    Route::delete('/admin/statistics/centre/{centreEcritId}', [StatisticController::class, 'destroyCentre'])
        ->name('admin.statistics.destroy-centre');
    Route::put('/admin/centres-ecrit/{centreEcrit}/dispatching', [StatisticController::class, 'updateCentreDispatch'])
        ->name('admin.centres-ecrit.dispatching.update');

    // Centre de contrôle : demandes de correction, anomalies, doublons, historique.
    Route::get('/admin/anomalies', [AnomalyController::class, 'index'])
        ->name('admin.anomalies.index');

    // Base de données : sauvegarde .sql, requêtes par choix (lecture seule), export Excel / CSV.
    Route::get('/admin/base-de-donnees', [DatabaseManagerController::class, 'index'])->name('admin.database.index');
    Route::post('/admin/base-de-donnees/executer', [DatabaseManagerController::class, 'run'])->name('admin.database.run');
    Route::post('/admin/base-de-donnees/exporter/{format}', [DatabaseManagerController::class, 'export'])
        ->where('format', 'csv|xlsx')->name('admin.database.export');
    Route::post('/admin/base-de-donnees/requetes', [DatabaseManagerController::class, 'saveQuery'])->name('admin.database.query.save');
    Route::delete('/admin/base-de-donnees/requetes/{id}', [DatabaseManagerController::class, 'deleteQuery'])
        ->whereNumber('id')->name('admin.database.query.delete');
    Route::post('/admin/base-de-donnees/sauvegarde', [DatabaseManagerController::class, 'dump'])->name('admin.database.dump');

    // Données de comparaison des rapports (N-1, import, rapprochement des noms, sexe).
    Route::get('/rapports/donnees-precedentes', [ReportDataController::class, 'index'])->name('reports.previous.index');
    Route::post('/rapports/donnees-precedentes/totaux', [ReportDataController::class, 'storeTotals'])->name('reports.previous.totals.store');
    Route::delete('/rapports/donnees-precedentes/totaux/{id}', [ReportDataController::class, 'destroyTotals'])->whereNumber('id')->name('reports.previous.totals.destroy');
    Route::get('/rapports/donnees-precedentes/modele', [ReportDataController::class, 'template'])->name('reports.previous.template');
    Route::post('/rapports/donnees-precedentes/import', [ReportDataController::class, 'uploadImport'])->name('reports.previous.import.upload');
    Route::get('/rapports/donnees-precedentes/import/{token}', [ReportDataController::class, 'previewImport'])->name('reports.previous.import.preview');
    Route::post('/rapports/donnees-precedentes/import/{token}', [ReportDataController::class, 'confirmImport'])->name('reports.previous.import.confirm');
    Route::delete('/rapports/donnees-precedentes/import', [ReportDataController::class, 'destroyImport'])->name('reports.previous.import.destroy');
    Route::post('/rapports/donnees-precedentes/rapprochement', [ReportDataController::class, 'applyMatch'])->name('reports.previous.match.apply');
    Route::post('/rapports/donnees-precedentes/sexe', [ReportDataController::class, 'storeSex'])->name('reports.previous.sex.store');
    Route::delete('/rapports/donnees-precedentes/sexe/{id}', [ReportDataController::class, 'destroySex'])->whereNumber('id')->name('reports.previous.sex.destroy');
    Route::post('/admin/anomalies/demandes/{correction}/accepter', [AnomalyController::class, 'approve'])
        ->name('admin.anomalies.approve');
    Route::post('/admin/anomalies/demandes/{correction}/refuser', [AnomalyController::class, 'reject'])
        ->name('admin.anomalies.reject');
    Route::put('/admin/references/inscription-bepc', [ReferenceManagementController::class, 'updateInscription'])
        ->name('admin.references.inscription.update');
    Route::put('/admin/references/centres-correction/{centreCorrection}/nom-doublon', [ReferenceManagementController::class, 'updateDuplicateCentreCorrectionName'])
        ->name('admin.references.centres-correction.duplicate-name.update');
    Route::put('/admin/references/centres-ecrit/{centreEcrit}/nom-doublon', [ReferenceManagementController::class, 'updateDuplicateCentreEcritName'])
        ->name('admin.references.centres-ecrit.duplicate-name.update');

    Route::get('/admin/references', [ReferenceManagementController::class, 'index'])
        ->name('admin.references.index');
    Route::get('/admin/audit-logs', [AuditLogController::class, 'index'])
        ->name('admin.audit-logs.index');
    Route::post('/admin/references/drens', [ReferenceManagementController::class, 'storeDren'])
        ->name('admin.references.drens.store');
    Route::put('/admin/references/drens/{dren}', [ReferenceManagementController::class, 'updateDren'])
        ->name('admin.references.drens.update');
    Route::delete('/admin/references/drens/{dren}', [ReferenceManagementController::class, 'destroyDren'])
        ->name('admin.references.drens.destroy');
    Route::post('/admin/references/ciscos', [ReferenceManagementController::class, 'storeCisco'])
        ->name('admin.references.ciscos.store');
    Route::put('/admin/references/ciscos/{cisco}', [ReferenceManagementController::class, 'updateCisco'])
        ->name('admin.references.ciscos.update');
    Route::delete('/admin/references/ciscos/{cisco}', [ReferenceManagementController::class, 'destroyCisco'])
        ->name('admin.references.ciscos.destroy');
    Route::post('/admin/references/centres-correction', [ReferenceManagementController::class, 'storeCentreCorrection'])
        ->name('admin.references.centres-correction.store');
    Route::put('/admin/references/centres-correction/{centreCorrection}', [ReferenceManagementController::class, 'updateCentreCorrection'])
        ->name('admin.references.centres-correction.update');
    Route::delete('/admin/references/centres-correction/{centreCorrection}', [ReferenceManagementController::class, 'destroyCentreCorrection'])
        ->name('admin.references.centres-correction.destroy');
    Route::post('/admin/references/centres-ecrit', [ReferenceManagementController::class, 'storeCentreEcrit'])
        ->name('admin.references.centres-ecrit.store');
    Route::put('/admin/references/centres-ecrit/{centreEcrit}', [ReferenceManagementController::class, 'updateCentreEcrit'])
        ->name('admin.references.centres-ecrit.update');
    Route::delete('/admin/references/centres-ecrit/{centreEcrit}', [ReferenceManagementController::class, 'destroyCentreEcrit'])
        ->name('admin.references.centres-ecrit.destroy');
    Route::post('/admin/references/dispatching-axes', [ReferenceManagementController::class, 'storeDispatchingAxis'])
        ->name('admin.references.dispatching-axes.store');
    Route::put('/admin/references/dispatching-axes/{index}', [ReferenceManagementController::class, 'updateDispatchingAxis'])
        ->whereNumber('index')
        ->name('admin.references.dispatching-axes.update');
    Route::delete('/admin/references/dispatching-axes/{index}', [ReferenceManagementController::class, 'destroyDispatchingAxis'])
        ->whereNumber('index')
        ->name('admin.references.dispatching-axes.destroy');
    Route::post('/admin/references/dispatching-drop-points', [ReferenceManagementController::class, 'storeDispatchingDropPoint'])
        ->name('admin.references.dispatching-drop-points.store');
    Route::put('/admin/references/dispatching-drop-points/{index}', [ReferenceManagementController::class, 'updateDispatchingDropPoint'])
        ->whereNumber('index')
        ->name('admin.references.dispatching-drop-points.update');
    Route::delete('/admin/references/dispatching-drop-points/{index}', [ReferenceManagementController::class, 'destroyDispatchingDropPoint'])
        ->whereNumber('index')
        ->name('admin.references.dispatching-drop-points.destroy');

    Route::post('/repartition/statistiques/rapport/import', [RepartitionReportController::class, 'importPreviousStats'])
        ->name('repartition.stats.report.import');
    Route::post('/repartition/statistiques/rapport/import-dren', [RepartitionReportController::class, 'importPreviousDrenRecap'])
        ->name('repartition.stats.report.import-dren');
});

Route::get('/decision-centre', [DecisionCentreController::class, 'index'])->name('decision.centre');

Route::get('/repartition/centres-saisie', [RepartitionReportController::class, 'centresSaisie'])
    ->name('repartition.centres.saisie');
Route::get('/repartition/centres-saisie/pdf', [RepartitionReportController::class, 'centresSaisiePdf'])
    ->name('repartition.centres.saisie.pdf');
