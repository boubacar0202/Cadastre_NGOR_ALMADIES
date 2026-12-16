<?php

namespace App\Http\Controllers;

use App\Models\CodeAcces;
use App\Models\ScanneMorcellement;
use Illuminate\Database\QueryException;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;

class ScanneMorcellementController extends Controller
{
    /** Même code que la suppression d'un lotissement, d'une mutation ou d'un utilisateur. */
    private const CODE_ADMIN = 3;

    public function create(Request $request)
    {
        $recherche = trim((string) $request->query('q', ''));

        $dossiers = ScanneMorcellement::query()
            ->with('user:id,name')
            ->when($recherche !== '', function ($query) use ($recherche) {
                $query->whereRaw('LOWER(numero_tf) LIKE ?', [$this->termeLike($recherche)]);
            })
            ->orderByDesc('updated_at')
            ->orderByDesc('id')
            ->paginate(15)
            ->withQueryString();

        $dossiers->getCollection()->transform(fn (ScanneMorcellement $dossier) => [
            'id' => $dossier->id,
            'numero_tf' => $dossier->numero_tf,
            'nature' => $dossier->nature,
            'nature_libelle' => $dossier->natureLibelle(),
            'fichier_pdf' => $dossier->fichier_pdf,
            'date_libelle' => $dossier->updated_at?->format('d/m/Y H:i'),
            'administrateur' => $dossier->user?->name ?? '—',
        ]);

        return Inertia::render('parametre/scanneMorcellement/create', [
            'dossiers' => $dossiers,
            'natures' => $this->natures(),
            'filtre' => $recherche,
        ]);
    }

    public function store(Request $request)
    {
        $validated = $this->valider($request, true);
        $existant = ScanneMorcellement::query()
            ->where('numero_tf', $validated['numero_tf'])
            ->where('nature', $validated['nature'])
            ->first();

        if ($existant) {
            $this->exigerCode($request);
            $ancien = $existant->fichier_pdf;
            $existant->numero_tf = $validated['numero_tf'];
            $existant->nature = $validated['nature'];
            $existant->fichier_pdf = $request->file('fichier_pdf')->store('scanne-morcellement', 'public');
            $existant->user_id = Auth::id();
            $existant->save();
            $this->effacerPdf($ancien);

            return redirect()
                ->route('parametre.scanneMorcellement.create')
                ->with('success', 'PDF remplacé');
        }

        try {
            ScanneMorcellement::create([
                'numero_tf' => $validated['numero_tf'],
                'nature' => $validated['nature'],
                'fichier_pdf' => $request->file('fichier_pdf')->store('scanne-morcellement', 'public'),
                'user_id' => Auth::id(),
            ]);
        } catch (QueryException $exception) {
            if ((string) $exception->getCode() === '23000') {
                throw ValidationException::withMessages([
                    'remplacement' => 'Un PDF existe déjà pour ce numéro et cette nature.',
                ]);
            }

            throw $exception;
        }

        return redirect()
            ->route('parametre.scanneMorcellement.create')
            ->with('success', 'Enregistré');
    }

    public function edit(Request $request, ScanneMorcellement $scanneMorcellement)
    {
        return Inertia::render('parametre/scanneMorcellement/edit', [
            'dossier' => [
                'id' => $scanneMorcellement->id,
                'numero_tf' => $scanneMorcellement->numero_tf,
                'nature' => $scanneMorcellement->nature,
                'nature_libelle' => $scanneMorcellement->natureLibelle(),
                'fichier_pdf' => $scanneMorcellement->fichier_pdf,
            ],
            'natures' => $this->natures(),
            'recherche' => trim((string) $request->query('q', '')),
        ]);
    }

    public function update(Request $request, ScanneMorcellement $scanneMorcellement)
    {
        $validated = $this->valider($request, false);
        $this->refuserCollision($scanneMorcellement, $validated['numero_tf'], $validated['nature']);

        $ancien = null;
        if ($request->hasFile('fichier_pdf')) {
            $this->exigerCode($request);
            $ancien = $scanneMorcellement->fichier_pdf;
            $scanneMorcellement->fichier_pdf = $request->file('fichier_pdf')->store('scanne-morcellement', 'public');
        }

        $scanneMorcellement->fill([
            'numero_tf' => $validated['numero_tf'],
            'nature' => $validated['nature'],
            'user_id' => Auth::id(),
        ]);
        $scanneMorcellement->updated_at = now();
        $scanneMorcellement->save();

        if ($ancien && $ancien !== $scanneMorcellement->fichier_pdf) {
            $this->effacerPdf($ancien);
        }

        return redirect()
            ->route('parametre.scanneMorcellement.create', array_filter([
                'q' => trim((string) $request->input('recherche', '')),
            ]))
            ->with('success', $request->hasFile('fichier_pdf') ? 'PDF remplacé' : 'Modifié avec succès');
    }

    public function destroy(Request $request, ScanneMorcellement $scanneMorcellement)
    {
        $request->validate([
            'code' => 'required|string',
        ]);

        if (! CodeAcces::confirme(self::CODE_ADMIN, (string) $request->input('code'))) {
            return response()->json([
                'success' => false,
                'message' => "Code d'accès invalide. Contacter l'administrateur !",
            ], 403);
        }

        $nom = $scanneMorcellement->numero_tf.' — '.$scanneMorcellement->natureLibelle();
        $this->effacerPdf($scanneMorcellement->fichier_pdf);
        $scanneMorcellement->delete();

        return response()->json([
            'success' => true,
            'message' => "Dossier \"$nom\" supprimé avec succès.",
        ]);
    }

    private function valider(Request $request, bool $pdfObligatoire): array
    {
        $request->merge([
            'numero_tf' => trim((string) $request->input('numero_tf')),
        ]);

        return $request->validate([
            'numero_tf' => 'required|string|max:255',
            'nature' => 'required|in:dt,tf',
            'fichier_pdf' => ($pdfObligatoire ? 'required' : 'nullable').'|file|mimes:pdf|max:40960',
            'code' => 'nullable|string|max:100',
        ], [
            'numero_tf.required' => 'Le numéro de TF est requis.',
            'nature.required' => 'La nature du PDF est requise.',
            'nature.in' => 'La nature du PDF est invalide.',
            'fichier_pdf.required' => 'Le PDF est requis.',
            'fichier_pdf.mimes' => 'Le fichier doit être au format PDF.',
            'fichier_pdf.max' => 'La taille du fichier ne doit pas dépasser 40 Mo.',
        ]);
    }

    private function exigerCode(Request $request): void
    {
        if (! $request->filled('code')) {
            throw ValidationException::withMessages([
                'remplacement' => 'Un PDF existe déjà. Confirmez le remplacement avec le code administrateur.',
            ]);
        }

        if (! CodeAcces::confirme(self::CODE_ADMIN, (string) $request->input('code'))) {
            throw ValidationException::withMessages([
                'code' => "Code d'accès invalide. Contacter l'administrateur !",
            ]);
        }
    }

    private function refuserCollision(ScanneMorcellement $dossier, string $numero, string $nature): void
    {
        $occupe = ScanneMorcellement::query()
            ->where('numero_tf', $numero)
            ->where('nature', $nature)
            ->whereKeyNot($dossier->id)
            ->exists();

        if ($occupe) {
            throw ValidationException::withMessages([
                'numero_tf' => 'Ce numéro et cette nature appartiennent déjà à un autre dossier.',
            ]);
        }
    }

    private function effacerPdf(?string $chemin): void
    {
        if ($chemin && Storage::disk('public')->exists($chemin)) {
            Storage::disk('public')->delete($chemin);
        }
    }

    private function termeLike(string $terme): string
    {
        $terme = mb_strtolower(trim($terme));
        $terme = str_replace(['\\', '%', '_'], ['\\\\', '\\%', '\\_'], $terme);

        return '%'.$terme.'%';
    }

    private function natures(): array
    {
        return collect(ScanneMorcellement::NATURES)
            ->map(fn (string $label, string $value) => ['value' => $value, 'label' => $label])
            ->values()
            ->all();
    }
}
