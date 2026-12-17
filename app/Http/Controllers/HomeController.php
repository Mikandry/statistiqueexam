<?php

namespace App\Http\Controllers;

use App\Models\CentreEcrit;
use App\Models\Dren;
use App\Models\HrEvent;
use App\Models\InventoryMaterial;
use App\Models\RepartitionSalle;
use App\Models\User;
use Illuminate\Http\Request;

/**
 * Page d'accueil selon le rôle. Les cartes affichées reprennent exactement les droits des routes :
 * la page n'accorde aucun accès, elle ne fait que guider (les routes restent protégées côté serveur
 * par leurs propres middlewares et policies).
 */
class HomeController extends Controller
{
    public function index(Request $request)
    {
        /** @var User $user */
        $user = $request->user();

        if ($user->isLogistique()) {
            return redirect()->route('repartition.logistique.bepc-copies');
        }

        $cards = [];
        $indicators = [];

        $canStats = $user->isAdmin() || $user->isStats() || $user->isExams() || $user->role === User::ROLE_USER;
        if ($canStats) {
            $cards[] = ['title' => 'Statistiques et répartition', 'text' => 'Saisie des salles et candidats, répartitions, rapports.', 'route' => 'bepc.repartition.create', 'tone' => 'blue', 'icon' => 'rooms'];
            $cards[] = ['title' => 'Centre des rapports', 'text' => 'PDF, Word, Excel, tableau de bord interactif et comparaison avec l\'année précédente.', 'route' => 'reports.index', 'tone' => 'teal', 'icon' => 'chart'];
            $cards[] = ['title' => 'Répartition équitable', 'text' => 'Agents, petites et grandes enveloppes : parts égales, suivi et fiches à signer.', 'route' => 'repartition.equitable', 'tone' => 'violet', 'icon' => 'split'];
                        $cards[] = ['title' => 'Âges min / max', 'text' => 'Candidats les plus jeunes et les plus âgés par CISCO et DREN, avec suivi de vérification.', 'route' => 'ages.index', 'tone' => 'amber', 'icon' => 'users'];
            if (! $user->isAdmin()) {
                $cards[] = ['title' => 'Signaler une erreur', 'text' => 'Une erreur de saisie ? Envoyez une demande de correction à l\'administrateur.', 'route' => 'corrections.index', 'tone' => 'rose', 'icon' => 'alert'];
            }
        }

        // Indicateurs : uniquement pour ceux qui peuvent déjà ouvrir les pages correspondantes.
        if ($user->isAdmin() || $user->isStats() || $user->isExams()) {
            $indicators[] = ['label' => 'DREN', 'value' => Dren::query()->count(), 'tone' => 'blue', 'icon' => 'building'];
            $indicators[] = ['label' => "Centres d'écrit", 'value' => CentreEcrit::query()->count(), 'tone' => 'violet', 'icon' => 'map'];
            $indicators[] = ['label' => 'Salles saisies', 'value' => RepartitionSalle::query()->count(), 'tone' => 'teal', 'icon' => 'rooms'];
        }

        if ($user->canAccessRh()) {
            $cards[] = ['title' => 'Ressources humaines', 'text' => 'Personnel, disponibilités, validations en attente.', 'route' => 'hr.dashboard', 'tone' => 'green', 'icon' => 'users'];
            $indicators[] = ['label' => 'Validations RH en attente', 'value' => HrEvent::query()->where('status', 'demande')->count(), 'tone' => 'amber', 'icon' => 'users'];
        } else {
            $cards[] = ['title' => 'Mon dossier personnel', 'text' => 'Mes informations, congés, absences et demandes.', 'route' => 'hr.dashboard', 'tone' => 'green', 'icon' => 'user'];
        }

        if ($user->isAdmin()) {
            $cards[] = ['title' => 'Vacation 2026', 'text' => 'Personnes mobilisées et montants par province, DREN, CISCO et centre.', 'route' => 'vacation2026.besoins.dashboard', 'tone' => 'violet', 'icon' => 'wallet'];
            $cards[] = ['title' => 'Bilan des activités du personnel', 'text' => 'Formations, absences, ateliers et congés par agent.', 'route' => 'hr.activity.index', 'tone' => 'green', 'icon' => 'clipboard'];
            $cards[] = ['title' => 'Comptabilité des matières', 'text' => 'Stocks, mouvements et rapprochement.', 'route' => 'inventory.index', 'tone' => 'amber', 'icon' => 'box'];
            $cards[] = ['title' => 'Anomalies et corrections', 'text' => 'Erreurs de saisie, demandes des utilisateurs, noms en double et historique.', 'route' => 'admin.anomalies.index', 'tone' => 'rose', 'icon' => 'alert'];
            $cards[] = ['title' => 'Base de données', 'text' => 'Requêtes par choix sur toutes les tables, export Excel / CSV et sauvegarde .sql.', 'route' => 'admin.database.index', 'tone' => 'blue', 'icon' => 'database'];
            $cards[] = ['title' => 'Références', 'text' => 'Provinces, DREN, CISCO, centres, dispatching et inscriptions BEPC.', 'route' => 'admin.references.index', 'tone' => 'slate', 'icon' => 'database'];
            $indicators[] = ['label' => 'Matériels en alerte de stock', 'value' => InventoryMaterial::query()->get()->filter->needsSupply()->count(), 'tone' => 'amber', 'icon' => 'box'];
        }

        return view('home', [
            'cards' => $cards,
            'indicators' => $indicators,
            'roleLabel' => match ($user->role) {
                User::ROLE_ADMIN => 'Administrateur national',
                User::ROLE_RH => 'Ressources humaines',
                User::ROLE_STATS => 'Statistiques',
                User::ROLE_EXAMENS => 'Examens',
                default => 'Utilisateur',
            },
        ]);
    }
}
