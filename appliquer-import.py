#!/usr/bin/env python3
"""Branche l'import de canevas dans le projet : ajoute les 4 routes et le bloc d'import dans le formulaire de saisie.
À lancer UNE fois, depuis la racine du projet (là où se trouve « artisan ») :  python3 appliquer-import.py
Sans risque : sauvegarde .bak de chaque fichier modifié, et on peut le relancer (rien n'est ajouté deux fois)."""
import shutil, sys, os

def read(p):
    with open(p, encoding='utf-8') as f:
        return f.read()

def write(p, s):
    shutil.copyfile(p, p + '.bak')
    with open(p, 'w', encoding='utf-8') as f:
        f.write(s)

if not os.path.exists('artisan'):
    sys.exit("Lancez ce script depuis la racine du projet (dossier contenant « artisan »).")

# --- 1. Routes
p = 'routes/web.php'
s = read(p)
if 'SaisieImportController' in s:
    print('routes : déjà en place')
else:
    use = 'use App\\Http\\Controllers\\SaisieImportController;\n'
    anchor_use = 'use App\\Http\\Controllers\\CorrectionRequestController;\n'
    if anchor_use in s:
        s = s.replace(anchor_use, anchor_use + use, 1)
    else:
        i = s.index('use App\\Http\\Controllers\\')
        s = s[:i] + use + s[i:]
    anchor = "        ->name('bepc.repartition.store');\n"
    if anchor not in s:
        sys.exit("Route « bepc.repartition.store » introuvable dans routes/web.php : ajoutez les routes à la main (voir le message).")
    routes = (
        "\n    // Import d'un canevas Excel / CSV dans la saisie (CEPE et BEPC).\n"
        "    Route::get('/bepc/repartition/import/modele', [SaisieImportController::class, 'template'])->name('bepc.repartition.import.template');\n"
        "    Route::post('/bepc/repartition/import', [SaisieImportController::class, 'analyse'])->name('bepc.repartition.import');\n"
        "    Route::get('/bepc/repartition/import/{token}', [SaisieImportController::class, 'preview'])->name('bepc.repartition.import.preview');\n"
        "    Route::post('/bepc/repartition/import/{token}', [SaisieImportController::class, 'confirm'])->name('bepc.repartition.import.confirm');\n"
    )
    s = s.replace(anchor, anchor + routes, 1)
    write(p, s)
    print('routes : ajoutées')

# --- 2. Formulaire de saisie
p = 'resources/views/bepc-repartition/create.blade.php'
v = read(p)
if '_import-card' in v:
    print('formulaire : déjà en place')
else:
    form_old = '<form method="POST" action="{{ route(\'bepc.repartition.store\') }}">'
    if form_old not in v:
        sys.exit("Formulaire de saisie introuvable dans create.blade.php : voir les 2 modifications manuelles décrites dans le message.")
    v = v.replace(form_old, '<form method="POST" action="{{ route(\'bepc.repartition.store\') }}" enctype="multipart/form-data">', 1)
    hidden = '<input type="hidden" name="type_examen" value="{{ $stickyTypeExamen }}">'
    start = v.index('enctype="multipart/form-data"')
    j = v.index(hidden, start)
    end = j + len(hidden)
    v = v[:end] + "\n\n                        @include('bepc-repartition._import-card')" + v[end:]
    write(p, v)
    print('formulaire : bloc d\'import ajouté')

print('Terminé. Pensez à vider le cache :  php artisan optimize:clear')
