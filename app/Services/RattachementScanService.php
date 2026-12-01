<?php

namespace App\Services;

class RattachementScanService
{
    public function dossiersSource(): array
    {
        $racine = '/Volumes/AUTRES/SCANNE';
        if (! is_dir($racine)) {
            return [];
        }

        $dossiers = [];
        foreach (scandir($racine) as $nom) {
            if ($nom === '.' || $nom === '..' || ! str_starts_with($nom, 'TF ')) {
                continue;
            }
            $chemin = $racine.DIRECTORY_SEPARATOR.$nom;
            if (is_dir($chemin)) {
                $dossiers[] = $chemin;
            }
        }
        sort($dossiers);

        return $dossiers;
    }

    public function fichiersPdf(): array
    {
        $fichiers = [];
        foreach ($this->dossiersSource() as $dossier) {
            $iterateur = new \RecursiveIteratorIterator(
                new \RecursiveDirectoryIterator($dossier, \FilesystemIterator::SKIP_DOTS)
            );
            foreach ($iterateur as $fichier) {
                if (! $fichier->isFile()) {
                    continue;
                }
                $nom = $fichier->getFilename();
                if (str_starts_with($nom, '._') || ! str_ends_with(strtolower($nom), '.pdf')) {
                    continue;
                }
                $fichiers[] = $fichier->getPathname();
            }
        }
        sort($fichiers);

        return $fichiers;
    }

    /**
     * @return array{statut: string, titres: array<int, array{titre: string, mere: ?string}>}
     */
    public function analyserNom(string $nom): array
    {
        $base = pathinfo($nom, PATHINFO_FILENAME);
        $gardeBis = preg_match('/fusion|morcel/i', $base) === 1;
        $titres = [];

        if (preg_match_all('/(?:TF\s*)?(\d+)\s*(NGA|NA)(?![A-Z])/i', $base, $correspondances, PREG_OFFSET_CAPTURE)) {
            foreach ($correspondances[0] as $index => $plein) {
                $numero = (string) (int) $correspondances[1][$index][0];
                $livre = strtoupper($correspondances[2][$index][0]);
                $reste = substr($base, $plein[1] + strlen($plein[0]));
                $mere = null;
                if (preg_match('/^\s*(?:NGA|NA)?\s*\(\s*(?:DN\s*)?0*(\d+)\s*(bis)?/i', $reste, $detail)) {
                    $mere = (string) (int) $detail[1];
                    if (($detail[2] ?? '') !== '' && $gardeBis) {
                        $mere .= ' bis';
                    }
                }
                $cle = $numero.'/'.$livre;
                if (! isset($titres[$cle]) || ($titres[$cle]['mere'] === null && $mere !== null)) {
                    $titres[$cle] = ['titre' => $cle, 'mere' => $mere];
                }
            }
        }

        if ($titres !== []) {
            return ['statut' => 'ok', 'titres' => array_values($titres)];
        }

        if (preg_match('/TF/i', $base) === 1 && preg_match('/\d/', $base) === 1) {
            return ['statut' => 'illisible', 'titres' => []];
        }

        return ['statut' => 'hors', 'titres' => []];
    }

    public function normaliserTitre(?string $valeur): ?string
    {
        if ($valeur === null) {
            return null;
        }
        $texte = strtoupper(preg_replace('/\s+/', '', trim($valeur)) ?? '');
        $texte = preg_replace('/^TF/', '', $texte) ?? $texte;
        if (! preg_match('/^0*(\d+)\/(NA|NGA)$/', $texte, $detail)) {
            return null;
        }

        return ((string) (int) $detail[1]).'/'.$detail[2];
    }

    public function champVide(mixed $valeur): bool
    {
        return $valeur === null || trim((string) $valeur) === '';
    }

    /**
     * @param  array<int, object>  $terrains
     * @param  array<int|string, int>  $nombreParTitulaire
     * @param  array<int|string, ?string>  $pdfTitulaire
     * @return array{groupes: array<string, array<string, mixed>>, lignes: array<int, array<string, string>>}
     */
    public function preparer(array $terrains, array $nombreParTitulaire, array $pdfTitulaire): array
    {
        $parTitre = [];
        $lignes = [];

        foreach ($this->fichiersPdf() as $chemin) {
            $nom = basename($chemin);
            $analyse = $this->analyserNom($nom);
            if ($analyse['statut'] !== 'ok') {
                $lignes[] = [
                    'type' => 'fichier',
                    'cle' => '',
                    'fichier' => $chemin,
                    'resultat' => $analyse['statut'],
                    'detail' => $analyse['statut'] === 'illisible'
                        ? 'Nom de PDF non lu'
                        : 'PDF sans numéro de titre',
                ];
                continue;
            }

            foreach ($analyse['titres'] as $titre) {
                $cle = $titre['titre'];
                $parTitre[$cle]['fichiers'][$chemin] = $chemin;
                if ($titre['mere'] !== null) {
                    $parTitre[$cle]['meres'][$titre['mere']] = $titre['mere'];
                }
            }
        }

        $index = [];
        foreach ($terrains as $terrain) {
            $cle = $this->normaliserTitre($terrain->txt_num_titre ?? null);
            if ($cle === null) {
                continue;
            }
            $index[$cle][] = $terrain;
        }

        $groupes = [];
        foreach ($parTitre as $cle => $info) {
            $fichiers = array_values($info['fichiers']);
            usort($fichiers, function (string $a, string $b): int {
                $rectificatifA = preg_match('/rectif/i', basename($a)) === 1;
                $rectificatifB = preg_match('/rectif/i', basename($b)) === 1;
                if ($rectificatifA !== $rectificatifB) {
                    return $rectificatifA <=> $rectificatifB;
                }

                return strnatcasecmp(basename($a), basename($b));
            });
            $meres = array_values($info['meres'] ?? []);
            $groupe = [
                'cle' => $cle,
                'fichiers' => $fichiers,
                'mere' => count($meres) === 1 ? $meres[0] : null,
                'terrains' => [],
                'resultat' => 'pret',
                'detail' => '',
            ];

            if (count($meres) > 1) {
                $groupe['resultat'] = 'titres_mere_differents';
                $groupe['detail'] = 'Titres mère '.implode(' et ', $meres);
            } elseif (! isset($index[$cle])) {
                $groupe['resultat'] = 'sans_correspondance';
                $groupe['detail'] = 'Aucune ligne pour '.$cle;
            } elseif (count($index[$cle]) > 1) {
                $groupe['resultat'] = 'plusieurs_lignes';
                $groupe['detail'] = count($index[$cle]).' lignes pour '.$cle;
            } else {
                $terrain = $index[$cle][0];
                $nombre = (int) ($nombreParTitulaire[$terrain->titulaire_id] ?? 1);
                $pdfExistant = $nombre > 1
                    ? ($terrain->fichierPDF ?? null)
                    : ($pdfTitulaire[$terrain->titulaire_id] ?? null);
                if (! $this->champVide($pdfExistant)) {
                    $groupe['resultat'] = 'pdf_deja_present';
                    $groupe['detail'] = 'PDF déjà enregistré pour le terrain '.$terrain->id;
                }
                $groupe['terrains'] = [[
                    'id' => (int) $terrain->id,
                    'titulaire_id' => (int) $terrain->titulaire_id,
                    'plusieurs' => $nombre > 1,
                    'txt_num_titre' => $terrain->txt_num_titre,
                    'txt_titre_mere' => $terrain->txt_titre_mere,
                ]];
            }

            foreach ($fichiers as $fichier) {
                $lignes[] = [
                    'type' => 'fichier',
                    'cle' => $cle,
                    'fichier' => $fichier,
                    'resultat' => $groupe['resultat'],
                    'detail' => $groupe['detail'],
                ];
            }
            $groupes[$cle] = $groupe;
        }

        return ['groupes' => $groupes, 'lignes' => $lignes];
    }
}
