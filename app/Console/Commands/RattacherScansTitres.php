<?php

namespace App\Console\Commands;

use App\Services\RattachementScanService;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

class RattacherScansTitres extends Command
{
    protected $signature = 'titres:rattacher {--simulation : Prépare le rapport sans écrire les PDF ni la base}';

    protected $description = 'Rattache les scans de titres fonciers de 2026 aux terrains';

    public function handle(RattachementScanService $service): int
    {
        if (! $this->verifierAnalyseur($service)) {
            return self::FAILURE;
        }

        if (! Schema::hasColumn('terrains', 'fichierPDF')) {
            $this->error('La colonne terrains.fichierPDF est absente. Lancez la migration.');

            return self::FAILURE;
        }

        $terrains = DB::table('terrains')
            ->select('id', 'txt_num_titre', 'txt_titre_mere', 'titulaire_id', 'fichierPDF')
            ->get()
            ->all();
        $nombreParTitulaire = DB::table('terrains')
            ->select('titulaire_id', DB::raw('COUNT(*) as nombre'))
            ->groupBy('titulaire_id')
            ->pluck('nombre', 'titulaire_id')
            ->all();
        $pdfTitulaire = DB::table('titulaires')->pluck('fichierPDF', 'id')->all();

        $preparation = $service->preparer($terrains, $nombreParTitulaire, $pdfTitulaire);
        $groupes = $preparation['groupes'];
        $lignes = $preparation['lignes'];

        $assemblages = [];
        foreach ($groupes as $cle => $groupe) {
            if ($groupe['resultat'] !== 'pret') {
                continue;
            }
            $empreinte = implode("\n", $groupe['fichiers']);
            $assemblages[$empreinte]['fichiers'] = $groupe['fichiers'];
            $assemblages[$empreinte]['cles'][] = $cle;
        }

        $dossier = storage_path('app/public/numerisation');
        if (! is_dir($dossier) && ! $this->option('simulation')) {
            mkdir($dossier, 0775, true);
        }

        $chemins = [];
        $travaux = [];
        foreach ($assemblages as $empreinte => $assemblage) {
            $cles = $assemblage['cles'];
            sort($cles);
            $nom = implode('_', array_map(
                fn (string $cle) => str_replace('/', '-', $cle),
                $cles
            )).'.pdf';
            $absolu = $dossier.DIRECTORY_SEPARATOR.$nom;
            $relatif = 'numerisation/'.$nom;
            $travaux[$empreinte] = [
                'cles' => $cles,
                'absolu' => $absolu,
                'relatif' => $relatif,
                'fichiers' => $assemblage['fichiers'],
            ];
            if ($this->option('simulation')) {
                $chemins[$empreinte] = $relatif;
            }
        }

        if (! $this->option('simulation') && $travaux !== []) {
            $resultats = $this->assemblerLot($travaux);
            foreach ($travaux as $empreinte => $travail) {
                $resultat = $resultats[$travail['absolu']] ?? ['code' => 1, 'message' => 'Résultat absent'];
                if ($resultat['code'] !== 0) {
                    foreach ($travail['cles'] as $cle) {
                        $groupes[$cle]['resultat'] = $resultat['code'] === 2 ? 'pages_blanches' : 'echec_pdf';
                        $groupes[$cle]['detail'] = $resultat['message'];
                    }
                    continue;
                }
                $chemins[$empreinte] = $travail['relatif'];
                $this->publier($travail['absolu'], $travail['relatif']);
            }
        }

        $rattaches = 0;
        $completes = 0;
        $simulation = $this->option('simulation');

        DB::beginTransaction();
        try {
            foreach ($groupes as $cle => $groupe) {
                $empreinte = implode("\n", $groupe['fichiers']);
                $chemin = $chemins[$empreinte] ?? null;
                if ($groupe['resultat'] !== 'pret' || $chemin === null) {
                    $lignes[] = $this->ligneTerrain($cle, $groupe['resultat'], $groupe['detail']);
                    continue;
                }

                foreach ($groupe['terrains'] as $terrain) {
                    if ($simulation) {
                        $rattaches++;
                        $lignes[] = $this->ligneTerrain($cle, 'simulation', $chemin);
                        continue;
                    }

                    $maj = ['updated_at' => now()];
                    $champs = [];
                    if ($service->champVide($terrain['txt_num_titre'])) {
                        $maj['txt_num_titre'] = $cle;
                        $champs[] = 'txt_num_titre';
                    }
                    if ($service->champVide($terrain['txt_titre_mere']) && $groupe['mere'] !== null) {
                        $maj['txt_titre_mere'] = $groupe['mere'];
                        $champs[] = 'txt_titre_mere';
                    }

                    if ($terrain['plusieurs']) {
                        $maj['fichierPDF'] = $chemin;
                        DB::table('terrains')->where('id', $terrain['id'])->update($maj);
                    } else {
                        if (count($maj) > 1) {
                            DB::table('terrains')->where('id', $terrain['id'])->update($maj);
                        }
                        DB::table('titulaires')->where('id', $terrain['titulaire_id'])->update([
                            'fichierPDF' => $chemin,
                            'updated_at' => now(),
                        ]);
                    }

                    $rattaches++;
                    $completes += count($champs);
                    $detail = $chemin;
                    if ($champs !== []) {
                        $detail .= ' ; complété : '.implode(', ', $champs);
                    }
                    $groupes[$cle]['resultat'] = 'rattache';
                    $groupes[$cle]['detail'] = $detail.' ; terrain '.$terrain['id'];
                    $lignes[] = $this->ligneTerrain($cle, 'rattache', $groupes[$cle]['detail']);
                }
            }

            foreach ($lignes as $index => $ligne) {
                if ($ligne['type'] !== 'fichier' || $ligne['cle'] === '' || ! isset($groupes[$ligne['cle']])) {
                    continue;
                }
                $lignes[$index]['resultat'] = $groupes[$ligne['cle']]['resultat'];
                if ($groupes[$ligne['cle']]['detail'] !== '') {
                    $lignes[$index]['detail'] = $groupes[$ligne['cle']]['detail'];
                }
            }

            if ($simulation) {
                DB::rollBack();
            } else {
                DB::commit();
            }
        } catch (\Throwable $erreur) {
            DB::rollBack();
            $this->error($erreur->getMessage());

            return self::FAILURE;
        }

        $rapport = storage_path('app/rattachement-tf-2026.csv');
        $this->ecrireRapport($rapport, $lignes);

        $comptes = [];
        foreach ($groupes as $groupe) {
            $comptes[$groupe['resultat']] = ($comptes[$groupe['resultat']] ?? 0) + 1;
        }
        foreach ($comptes as $resultat => $nombre) {
            $this->line($resultat.' : '.$nombre);
        }
        $this->info($rattaches.' terrain(s) rattaché(s), '.$completes.' champ(s) complété(s).');
        $this->line('Rapport : '.$rapport);

        return self::SUCCESS;
    }

    private function verifierAnalyseur(RattachementScanService $service): bool
    {
        $attendus = [
            'TF 27301 NA(DN21204).pdf' => [['27301/NA', '21204']],
            'TF 27466 NGA(DN21353 bis).pdf' => [['27466/NGA', '21353']],
            'TF 26426 NA(DN 07497).pdf' => [['26426/NA', '7497']],
            'TF 27944 NA(DN 21898 bis) et 27945 NA(DN21899bis).pdf' => [['27944/NA', '21898'], ['27945/NA', '21899']],
            'Fusion du TF 1872 NGA au 1711 NGA.pdf' => [['1872/NGA', null], ['1711/NGA', null]],
            '1771 NGA.pdf' => [['1771/NGA', null]],
            'TF 5600 NGA BE 0484 du 02 juillet 2026 Rectification des limites.pdf' => [['5600/NGA', null]],
            'TF 28383 NA NA(DN22307).pdf' => [['28383/NA', '22307']],
            'TF 21902 NA(12976).pdf' => [['21902/NA', '12976']],
            'Fusion TF 1 NA(DN2 bis).pdf' => [['1/NA', '2 bis']],
        ];

        foreach ($attendus as $nom => $titres) {
            $analyse = $service->analyserNom($nom);
            $obtenus = array_map(fn (array $titre) => [$titre['titre'], $titre['mere']], $analyse['titres']);
            if ($analyse['statut'] !== 'ok' || $obtenus !== $titres) {
                $this->error('Lecture inattendue pour '.$nom);

                return false;
            }
        }

        if ($service->analyserNom('TF 28314 NADN22111).pdf')['statut'] !== 'illisible') {
            $this->error('Le fichier mal formé doit être signalé.');

            return false;
        }
        if ($service->analyserNom('PLAN.pdf')['statut'] !== 'hors') {
            $this->error('PLAN.pdf doit rester hors rattachement.');

            return false;
        }
        if ($service->normaliserTitre('2932 / nga') !== '2932/NGA') {
            $this->error('La comparaison du titre en base est inattendue.');

            return false;
        }
        if ($service->normaliserTitre('2932') !== null) {
            $this->error('Un numéro sans livre ne doit pas correspondre.');

            return false;
        }

        return true;
    }

    private function publier(string $absolu, string $relatif): void
    {
        $public = public_path('storage');
        if (! is_dir($public) || is_link($public)) {
            return;
        }
        $destination = $public.DIRECTORY_SEPARATOR.$relatif;
        $dossier = dirname($destination);
        if (! is_dir($dossier)) {
            mkdir($dossier, 0775, true);
        }
        if ($destination !== $absolu) {
            copy($absolu, $destination);
        }
    }

    private function assemblerLot(array $travaux): array
    {
        $lot = storage_path('app/rattachement-tf-lot.tsv');
        $fichier = fopen($lot, 'w');
        foreach ($travaux as $travail) {
            $colonnes = array_merge([$travail['absolu']], $travail['fichiers']);
            fwrite($fichier, implode("\t", $colonnes)."\n");
        }
        fclose($fichier);

        $commande = [$this->python(), base_path('scripts/assembler_scan_tf.py'), '--lot', $lot];
        $descripteurs = [0 => ['pipe', 'r'], 1 => ['pipe', 'w'], 2 => ['pipe', 'w']];
        $environnement = array_merge(getenv() ?: [], [
            'PYTHONPATH' => base_path('scripts/.pydeps'),
        ]);
        $processus = proc_open($commande, $descripteurs, $tubes, null, $environnement);
        if (! is_resource($processus)) {
            return [];
        }
        fclose($tubes[0]);
        $resultats = [];
        while (($ligne = fgets($tubes[1])) !== false) {
            $ligne = trim($ligne);
            if (! str_starts_with($ligne, 'RESULT')) {
                continue;
            }
            $morceaux = explode("\t", $ligne);
            $destination = $morceaux[5] ?? '';
            $code = (int) ($morceaux[1] ?? 1);
            $message = 'pages '.$morceaux[2].', retirées '.$morceaux[3].', gardées '.$morceaux[4];
            if (isset($morceaux[6]) && $morceaux[6] !== '') {
                $message = $morceaux[6];
            }
            $resultats[$destination] = ['code' => $code, 'message' => $message];
            $this->line($destination.' : '.$message);
        }
        $erreur = stream_get_contents($tubes[2]);
        fclose($tubes[1]);
        fclose($tubes[2]);
        $code = proc_close($processus);
        if ($code !== 0 && $erreur !== '') {
            $this->error(trim($erreur));
        }

        return $resultats;
    }

    private function python(): string
    {
        foreach (['/usr/bin/python3', '/opt/homebrew/bin/python3', '/usr/local/bin/python3'] as $chemin) {
            if (is_executable($chemin)) {
                return $chemin;
            }
        }

        return 'python3';
    }

    private function ligneTerrain(string $cle, string $resultat, string $detail): array
    {
        return [
            'type' => 'terrain',
            'cle' => $cle,
            'fichier' => '',
            'resultat' => $resultat,
            'detail' => $detail,
        ];
    }

    private function ecrireRapport(string $chemin, array $lignes): void
    {
        $fichier = fopen($chemin, 'w');
        fputcsv($fichier, ['type', 'cle', 'fichier', 'resultat', 'detail'], ';');
        foreach ($lignes as $ligne) {
            fputcsv($fichier, [
                $ligne['type'],
                $ligne['cle'],
                $ligne['fichier'],
                $ligne['resultat'],
                $ligne['detail'],
            ], ';');
        }
        fclose($fichier);
    }
}
