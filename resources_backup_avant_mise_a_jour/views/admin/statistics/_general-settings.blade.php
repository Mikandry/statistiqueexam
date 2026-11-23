{{-- Paramètres généraux (marges, capacités, pages par matière, axes et points de largage, ordre de tirage). --}}
<form method="POST" action="{{ route('admin.statistics.settings.general') }}" class="space-y-5">
    @csrf

    <div class="grid gap-3 md:grid-cols-3">
        <div>
            <label class="mb-1 block text-sm font-semibold text-slate-700" for="bepc_copy_margin_percent">Marge BEPC feuilles (%)</label>
            <input id="bepc_copy_margin_percent" type="number" step="0.01" min="0" max="100" name="bepc_copy_margin_percent" value="{{ old('bepc_copy_margin_percent', $globalSetting?->bepc_copy_margin_percent ?? 5) }}" class="w-full rounded-lg border border-slate-200 bg-white px-3 py-2 text-sm">
        </div>
        <div>
            <label class="mb-1 block text-sm font-semibold text-slate-700" for="subject_soubique_ge_capacity">GE max / soubique sujets</label>
            <input id="subject_soubique_ge_capacity" type="number" min="1" max="100" name="subject_soubique_ge_capacity" value="{{ old('subject_soubique_ge_capacity', $globalSetting?->subject_soubique_ge_capacity ?? 6) }}" class="w-full rounded-lg border border-slate-200 bg-white px-3 py-2 text-sm">
        </div>
        <div>
            <label class="mb-1 block text-sm font-semibold text-slate-700" for="subject_soubique_subject_capacity">Matières max / soubique sujets</label>
            <input id="subject_soubique_subject_capacity" type="number" min="1" max="100" name="subject_soubique_subject_capacity" value="{{ old('subject_soubique_subject_capacity', $globalSetting?->subject_soubique_subject_capacity ?? 9) }}" class="w-full rounded-lg border border-slate-200 bg-white px-3 py-2 text-sm">
        </div>
    </div>

    <div class="grid gap-3 md:grid-cols-3">
        <div>
            <label class="mb-1 block text-sm font-semibold text-slate-700" for="sord_sheet_page_capacity">Capacité pages SORD / feuille</label>
            <input id="sord_sheet_page_capacity" type="number" min="1" max="200" name="sord_sheet_page_capacity" value="{{ old('sord_sheet_page_capacity', $globalSetting?->sord_sheet_page_capacity ?? 16) }}" class="w-full rounded-lg border border-slate-200 bg-white px-3 py-2 text-sm">
        </div>
    </div>

    <div class="rounded-xl border border-slate-200 bg-white p-4">
        <h3 class="mb-3 text-sm font-semibold uppercase tracking-wide text-slate-500">Dispatching et largage</h3>
        <div class="grid gap-3 md:grid-cols-2">
            <div>
                <label class="mb-1 block text-sm font-semibold text-slate-700" for="dispatching_axes">Axes de dispatching</label>
                <textarea id="dispatching_axes" name="dispatching_axes" rows="5" class="w-full rounded-lg border border-slate-200 bg-white px-3 py-2 text-sm" placeholder="Un axe par ligne">{{ old('dispatching_axes', $globalSetting?->dispatching_axes ?? '') }}</textarea>
                <p class="mt-1 text-xs text-slate-500">Ces valeurs alimentent la liste déroulante dans l'écran de saisie.</p>
            </div>
            <div>
                <label class="mb-1 block text-sm font-semibold text-slate-700" for="dispatching_drop_points">Points de largage BEPC</label>
                <textarea id="dispatching_drop_points" name="dispatching_drop_points" rows="5" class="w-full rounded-lg border border-slate-200 bg-white px-3 py-2 text-sm" placeholder="Un point par ligne">{{ old('dispatching_drop_points', $globalSetting?->dispatching_drop_points ?? '') }}</textarea>
                <p class="mt-1 text-xs text-slate-500">Pour le CEPE, le point de largage sera automatiquement la CISCO sélectionnée.</p>
            </div>
        </div>
    </div>

    <div class="rounded-xl border border-slate-200 bg-white p-4">
        <h3 class="mb-3 text-sm font-semibold uppercase tracking-wide text-slate-500">Pages par matière CEPE</h3>
        <div class="grid gap-3 md:grid-cols-4">
            <div><label class="mb-1 block text-sm font-semibold text-slate-700" for="cepe_pages_francais">Français</label><input id="cepe_pages_francais" type="number" min="0" max="50" name="cepe_pages_francais" value="{{ old('cepe_pages_francais', $globalSetting?->cepe_pages_francais ?? 1) }}" class="w-full rounded-lg border border-slate-200 bg-white px-3 py-2 text-sm"></div>
            <div><label class="mb-1 block text-sm font-semibold text-slate-700" for="cepe_pages_connaissances_usuelles">Connaissances usuelles</label><input id="cepe_pages_connaissances_usuelles" type="number" min="0" max="50" name="cepe_pages_connaissances_usuelles" value="{{ old('cepe_pages_connaissances_usuelles', $globalSetting?->cepe_pages_connaissances_usuelles ?? 1) }}" class="w-full rounded-lg border border-slate-200 bg-white px-3 py-2 text-sm"></div>
            <div><label class="mb-1 block text-sm font-semibold text-slate-700" for="cepe_pages_geographie">Géographie</label><input id="cepe_pages_geographie" type="number" min="0" max="50" name="cepe_pages_geographie" value="{{ old('cepe_pages_geographie', $globalSetting?->cepe_pages_geographie ?? 1) }}" class="w-full rounded-lg border border-slate-200 bg-white px-3 py-2 text-sm"></div>
            <div><label class="mb-1 block text-sm font-semibold text-slate-700" for="cepe_pages_malagasy">Malagasy</label><input id="cepe_pages_malagasy" type="number" min="0" max="50" name="cepe_pages_malagasy" value="{{ old('cepe_pages_malagasy', $globalSetting?->cepe_pages_malagasy ?? 1) }}" class="w-full rounded-lg border border-slate-200 bg-white px-3 py-2 text-sm"></div>
            <div><label class="mb-1 block text-sm font-semibold text-slate-700" for="cepe_pages_operation">Opération</label><input id="cepe_pages_operation" type="number" min="0" max="50" name="cepe_pages_operation" value="{{ old('cepe_pages_operation', $globalSetting?->cepe_pages_operation ?? 1) }}" class="w-full rounded-lg border border-slate-200 bg-white px-3 py-2 text-sm"></div>
            <div><label class="mb-1 block text-sm font-semibold text-slate-700" for="cepe_pages_probleme">Problème</label><input id="cepe_pages_probleme" type="number" min="0" max="50" name="cepe_pages_probleme" value="{{ old('cepe_pages_probleme', $globalSetting?->cepe_pages_probleme ?? 1) }}" class="w-full rounded-lg border border-slate-200 bg-white px-3 py-2 text-sm"></div>
            <div><label class="mb-1 block text-sm font-semibold text-slate-700" for="cepe_pages_tffmom">TFFMOM</label><input id="cepe_pages_tffmom" type="number" min="0" max="50" name="cepe_pages_tffmom" value="{{ old('cepe_pages_tffmom', $globalSetting?->cepe_pages_tffmom ?? 1) }}" class="w-full rounded-lg border border-slate-200 bg-white px-3 py-2 text-sm"></div>
        </div>
    </div>

    <div class="rounded-xl border border-slate-200 bg-white p-4">
        <h3 class="mb-3 text-sm font-semibold uppercase tracking-wide text-slate-500">Pages par matière BEPC</h3>
        <div class="grid gap-3 md:grid-cols-5">
            <div><label class="mb-1 block text-sm font-semibold text-slate-700" for="bepc_pages_malagasy">Malagasy</label><input id="bepc_pages_malagasy" type="number" min="0" max="50" name="bepc_pages_malagasy" value="{{ old('bepc_pages_malagasy', $globalSetting?->bepc_pages_malagasy ?? 1) }}" class="w-full rounded-lg border border-slate-200 bg-white px-3 py-2 text-sm"></div>
            <div><label class="mb-1 block text-sm font-semibold text-slate-700" for="bepc_pages_svt">SVT</label><input id="bepc_pages_svt" type="number" min="0" max="50" name="bepc_pages_svt" value="{{ old('bepc_pages_svt', $globalSetting?->bepc_pages_svt ?? 1) }}" class="w-full rounded-lg border border-slate-200 bg-white px-3 py-2 text-sm"></div>
            <div><label class="mb-1 block text-sm font-semibold text-slate-700" for="bepc_pages_francais">Français</label><input id="bepc_pages_francais" type="number" min="0" max="50" name="bepc_pages_francais" value="{{ old('bepc_pages_francais', $globalSetting?->bepc_pages_francais ?? 1) }}" class="w-full rounded-lg border border-slate-200 bg-white px-3 py-2 text-sm"></div>
            <div><label class="mb-1 block text-sm font-semibold text-slate-700" for="bepc_pages_anglais">Anglais</label><input id="bepc_pages_anglais" type="number" min="0" max="50" name="bepc_pages_anglais" value="{{ old('bepc_pages_anglais', $globalSetting?->bepc_pages_anglais ?? 1) }}" class="w-full rounded-lg border border-slate-200 bg-white px-3 py-2 text-sm"></div>
            <div><label class="mb-1 block text-sm font-semibold text-slate-700" for="bepc_pages_esp">Esp</label><input id="bepc_pages_esp" type="number" min="0" max="50" name="bepc_pages_esp" value="{{ old('bepc_pages_esp', $globalSetting?->bepc_pages_esp ?? 1) }}" class="w-full rounded-lg border border-slate-200 bg-white px-3 py-2 text-sm"></div>
            <div><label class="mb-1 block text-sm font-semibold text-slate-700" for="bepc_pages_pc">PC</label><input id="bepc_pages_pc" type="number" min="0" max="50" name="bepc_pages_pc" value="{{ old('bepc_pages_pc', $globalSetting?->bepc_pages_pc ?? 1) }}" class="w-full rounded-lg border border-slate-200 bg-white px-3 py-2 text-sm"></div>
            <div><label class="mb-1 block text-sm font-semibold text-slate-700" for="bepc_pages_math">Math</label><input id="bepc_pages_math" type="number" min="0" max="50" name="bepc_pages_math" value="{{ old('bepc_pages_math', $globalSetting?->bepc_pages_math ?? 1) }}" class="w-full rounded-lg border border-slate-200 bg-white px-3 py-2 text-sm"></div>
            <div><label class="mb-1 block text-sm font-semibold text-slate-700" for="bepc_pages_hg">HG</label><input id="bepc_pages_hg" type="number" min="0" max="50" name="bepc_pages_hg" value="{{ old('bepc_pages_hg', $globalSetting?->bepc_pages_hg ?? 1) }}" class="w-full rounded-lg border border-slate-200 bg-white px-3 py-2 text-sm"></div>
            <div><label class="mb-1 block text-sm font-semibold text-slate-700" for="bepc_pages_all">ALL</label><input id="bepc_pages_all" type="number" min="0" max="50" name="bepc_pages_all" value="{{ old('bepc_pages_all', $globalSetting?->bepc_pages_all ?? 1) }}" class="w-full rounded-lg border border-slate-200 bg-white px-3 py-2 text-sm"></div>
        </div>
    </div>

    <div class="rounded-xl border border-slate-200 bg-white p-4">
        <h3 class="mb-3 text-sm font-semibold uppercase tracking-wide text-slate-500">Ordre de tirage</h3>
        <div class="grid gap-3 md:grid-cols-2">
            <div>
                <label class="mb-1 block text-sm font-semibold text-slate-700" for="bepc_print_order">BEPC</label>
                <textarea id="bepc_print_order" name="bepc_print_order" rows="3" class="w-full rounded-lg border border-slate-200 bg-white px-3 py-2 text-sm" placeholder="malagasy, francais, math, svt, pc, hg, anglais, all, esp">{{ old('bepc_print_order', $globalSetting?->bepc_print_order ?? '') }}</textarea>
                <p class="mt-1 text-xs text-slate-500">Clés acceptées: malagasy, svt, francais, anglais, esp, pc, math, hg, all</p>
            </div>
            <div>
                <label class="mb-1 block text-sm font-semibold text-slate-700" for="cepe_print_order">CEPE</label>
                <textarea id="cepe_print_order" name="cepe_print_order" rows="3" class="w-full rounded-lg border border-slate-200 bg-white px-3 py-2 text-sm" placeholder="francais, connaissances_usuelles, geographie, malagasy, operation, probleme, tffmom">{{ old('cepe_print_order', $globalSetting?->cepe_print_order ?? '') }}</textarea>
                <p class="mt-1 text-xs text-slate-500">Clés acceptées: francais, connaissances_usuelles, geographie, malagasy, operation, probleme, tffmom</p>
            </div>
        </div>
    </div>

    <div class="flex justify-end">
        <button class="rounded-lg bg-slate-900 px-4 py-2 text-sm font-semibold text-white" type="submit">Enregistrer</button>
    </div>
</form>
