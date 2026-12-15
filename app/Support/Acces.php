<?php

namespace App\Support;

use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Str;

class Acces
{
    public const DOSSIER = 'dossier';

    public const COURRIER = 'courrier';

    public const DONNEES = 'donnees';

    public const MATRICE = 'matrice';

    public const MUTATIONS = 'mutations';

    public const TRAITEMENT = 'traitement';

    public const ENQUETE = 'enquete';

    public const PLAN = 'plan';

    public const PILOTAGE = 'pilotage';

    public const PARAMETRES = 'parametres';

    public const CLES = [
        self::DOSSIER,
        self::COURRIER,
        self::DONNEES,
        self::MATRICE,
        self::MUTATIONS,
        self::TRAITEMENT,
        self::ENQUETE,
        self::PLAN,
        self::PILOTAGE,
        self::PARAMETRES,
    ];

    private const SECRETAIRE = [
        self::DOSSIER,
        self::COURRIER,
        self::DONNEES,
        self::MATRICE,
        self::MUTATIONS,
        self::TRAITEMENT,
        self::PILOTAGE,
    ];

    private const STAGIAIRE = [
        self::COURRIER,
        self::MATRICE,
        self::MUTATIONS,
        self::TRAITEMENT,
    ];

    private const TERRAIN = [
        self::MATRICE,
        self::ENQUETE,
        self::PLAN,
        self::TRAITEMENT,
    ];

    private const PAR_FONCTION = [
        'Secrétaire' => self::SECRETAIRE,
        'Benevole' => self::SECRETAIRE,
        'Stagiaire' => self::STAGIAIRE,
        'Géomètre' => self::TERRAIN,
        'Géomaticien' => self::TERRAIN,
        'Agent Administratif' => self::TERRAIN,
    ];

    /** @var array<string, string|list<string>> */
    private const NOMS = [
        'secretariat.*' => self::DOSSIER,
        'dossier.verifyDossier' => self::DOSSIER,
        'arrivee.*' => self::COURRIER,
        'depart.*' => self::COURRIER,
        'instance.*' => self::COURRIER,
        'instancearrivee.*' => self::COURRIER,
        'instancedepart.*' => self::COURRIER,
        'courrier.pdf' => self::COURRIER,
        'donnee.*' => self::DONNEES,
        'donnees.create' => self::DONNEES,
        'terrain.destroy' => [self::DONNEES, self::MATRICE],
        'terrain.destroyTerrain' => [self::DONNEES, self::MATRICE],
        'matriceCadastrale.*' => self::MATRICE,
        'matrice.create' => self::MATRICE,
        'matrice.destroy' => self::MATRICE,
        'mutation.*' => self::MUTATIONS,
        'parametre.mutation' => self::MUTATIONS,
        'parametre.mutation.edit' => self::MUTATIONS,
        'parametre.updateMutation' => self::MUTATIONS,
        'parametre.mutation.destroy' => self::MUTATIONS,
        'dossier.verifyLotissement' => self::MUTATIONS,
        'code.verifyLotissement' => [self::MUTATIONS, self::PARAMETRES],
        'geometre.*' => self::ENQUETE,
        'dossier.verify' => self::ENQUETE,
        'plan.*' => self::PLAN,
        'shapefiles.*' => self::PLAN,
        'generer.angles' => self::PLAN,
        'api.generer.polygone' => self::PLAN,
        'traitementDossier.create' => self::TRAITEMENT,
        'traitementDossier.show' => self::TRAITEMENT,
        'traitementDossier.valider' => self::TRAITEMENT,
        'parametre.trimestre.create' => self::PILOTAGE,
        'parametre.chart' => self::PILOTAGE,
        'parametre.rechercheAvancee.create' => self::PILOTAGE,
        'api.chart.data' => self::PILOTAGE,
        'api.stats' => self::PILOTAGE,
        'api.cession.data' => self::PILOTAGE,
        'lotissement.index' => self::PARAMETRES,
        'parametre.lotissement.index' => self::PARAMETRES,
    ];

    /** @var array<string, string|list<string>> */
    private const CHEMINS = [
        'dossier/next' => self::DOSSIER,
        'dossier/last' => self::DOSSIER,
        'verifier-nicad/*' => self::ENQUETE,
        'dossier/verificationEnquete' => self::ENQUETE,
        'parcelles/*' => self::PLAN,
        'api/plan/*' => self::PLAN,
        'shapefiles' => self::PLAN,
        'shapefiles/*' => self::PLAN,
        'generer-angles' => self::PLAN,
        'fetchReferencesLotissement' => [self::DOSSIER, self::MUTATIONS],
        'terrain/search' => [self::DOSSIER, self::DONNEES, self::MATRICE, self::MUTATIONS],
    ];

    /** @return list<string> */
    public static function libelles(?User $user): array
    {
        $noms = [
            self::DOSSIER => 'Dossier',
            self::COURRIER => 'Courrier',
            self::DONNEES => 'Base de données',
            self::MATRICE => 'Matrice',
            self::MUTATIONS => 'Mutations',
            self::TRAITEMENT => 'Traitement',
            self::ENQUETE => 'Enquête cadastrale',
            self::PLAN => 'Plan',
            self::PILOTAGE => 'Trimestres, évaluation, recherche',
            self::PARAMETRES => 'Paramètres',
        ];

        $libelles = [];

        foreach (self::CLES as $cle) {
            if (self::peut($user, $cle)) {
                $libelles[] = $noms[$cle];
            }
        }

        return $libelles;
    }

    public static function peut(?User $user, string $cle): bool
    {
        if (! $user) {
            return false;
        }

        $role = method_exists($user, 'roleEffectif') ? $user->roleEffectif() : $user->role;

        if ($role === 'admin') {
            return true;
        }

        return in_array($cle, self::PAR_FONCTION[$user->fonction] ?? [], true);
    }

    public static function autorise(?User $user, string|array $cles): bool
    {
        foreach ((array) $cles as $cle) {
            if (self::peut($user, $cle)) {
                return true;
            }
        }

        return false;
    }

    /** @return array<string, bool> */
    public static function tableau(?User $user): array
    {
        $tableau = [];

        foreach (self::CLES as $cle) {
            $tableau[$cle] = self::peut($user, $cle);
        }

        return $tableau;
    }

    public static function capacitePour(Request $request): string|array|null
    {
        return self::pourNom($request->route()?->getName(), $request->path());
    }

    public static function pourNom(?string $nom, string $chemin): string|array|null
    {
        if ($nom) {
            foreach (self::NOMS as $motif => $cle) {
                if (Str::is($motif, $nom)) {
                    return $cle;
                }
            }
        }

        $chemin = trim($chemin, '/');

        foreach (self::CHEMINS as $motif => $cle) {
            if (Str::is($motif, $chemin)) {
                return $cle;
            }
        }

        return null;
    }
}
