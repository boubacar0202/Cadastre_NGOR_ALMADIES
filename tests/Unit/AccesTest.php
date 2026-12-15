<?php

use App\Models\User;
use App\Support\Acces;

function personne(string $role, string $fonction): User
{
    $user = new User;
    $user->forceFill([
        'role' => $role,
        'fonction' => $fonction,
    ]);

    return $user;
}

it('donne à la secrétaire et au bénévole les mêmes écrans', function () {
    $secretaire = personne('user', 'Secrétaire');
    $benevole = personne('user', 'Benevole');

    expect(Acces::tableau($secretaire))->toBe(Acces::tableau($benevole))
        ->and(Acces::peut($secretaire, Acces::DOSSIER))->toBeTrue()
        ->and(Acces::peut($secretaire, Acces::PILOTAGE))->toBeTrue()
        ->and(Acces::peut($secretaire, Acces::PLAN))->toBeFalse()
        ->and(Acces::peut($secretaire, Acces::PARAMETRES))->toBeFalse();
});

it('limite le stagiaire au courrier, à la matrice, aux mutations et au traitement', function () {
    $stagiaire = personne('user', 'Stagiaire');

    expect(Acces::peut($stagiaire, Acces::COURRIER))->toBeTrue()
        ->and(Acces::peut($stagiaire, Acces::MUTATIONS))->toBeTrue()
        ->and(Acces::peut($stagiaire, Acces::DOSSIER))->toBeFalse()
        ->and(Acces::peut($stagiaire, Acces::PILOTAGE))->toBeFalse()
        ->and(Acces::peut($stagiaire, Acces::PLAN))->toBeFalse();
});

it('ouvre le plan au géomètre et le ferme à la secrétaire', function () {
    $geometre = personne('user', 'Géomètre');

    expect(Acces::peut($geometre, Acces::PLAN))->toBeTrue()
        ->and(Acces::peut($geometre, Acces::ENQUETE))->toBeTrue()
        ->and(Acces::peut($geometre, Acces::COURRIER))->toBeFalse()
        ->and(Acces::pourNom('arrivee.create', 'arrivee/create'))->toBe(Acces::COURRIER)
        ->and(Acces::autorise($geometre, Acces::pourNom('plan.create', 'plan/create')))->toBeTrue()
        ->and(Acces::autorise($geometre, Acces::pourNom('arrivee.create', 'arrivee/create')))->toBeFalse()
        ->and(Acces::pourNom('api.generer.polygone', 'api/generer-polygone'))->toBe(Acces::PLAN);
});


it('laisse toutes les pages à l administrateur', function () {
    $admin = personne('admin', 'Chef de Bureau');

    expect(Acces::peut($admin, Acces::PARAMETRES))->toBeTrue()
        ->and(Acces::peut($admin, Acces::PLAN))->toBeTrue()
        ->and(Acces::pourNom('message.create', 'message/create'))->toBeNull();
});
