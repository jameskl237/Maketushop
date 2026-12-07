<?php

namespace App\Http\Controllers;

use App\Models\Shop;
use App\Services\Ai\AiUnavailable;
use App\Services\Ai\FormAssistant;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\App;
use Illuminate\Validation\Rule;

/**
 * Remplissage IA des formulaires produit et service (appelé en AJAX).
 * Ne crée rien : renvoie des propositions que le vendeur relit avant d'enregistrer.
 */
class AiFillController extends Controller
{
    public function __invoke(Request $request, Shop $shop, string $kind, FormAssistant $assistant): JsonResponse
    {
        abort_unless((int) $shop->user_id === (int) $request->user()->id, 403);

        App::setLocale($request->input('locale') === 'en' ? 'en' : 'fr');

        $validated = $request->validate([
            'mode' => ['required', Rule::in(FormAssistant::MODES)],
            'fields' => ['nullable', 'array'],
            'fields.*' => ['nullable', 'max:5000'],
            'image' => ['required_if:mode,image', 'nullable', 'image', 'mimes:jpeg,png,webp', 'max:8192'],
            // Le navigateur convertit l'enregistrement en WAV 16 kHz mono (~32 Ko/s).
            'audio' => ['required_if:mode,voice', 'nullable', 'file', 'mimes:wav', 'max:10240'],
        ]);

        $fields = $validated['fields'] ?? [];

        // « Compléter » et « Améliorer » ont besoin d'un point de départ écrit.
        if (in_array($validated['mode'], ['suggest', 'improve'], true)
            && blank($fields[FormAssistant::NAME_FIELD[$kind]] ?? null)
            && blank($fields['description'] ?? null)
            && blank($fields['long_description'] ?? null)) {
            return response()->json(['message' => __('ai.errors.empty')], 422);
        }

        try {
            $result = $assistant->fill(
                $kind,
                $shop,
                $validated['mode'],
                $fields,
                App::getLocale(),
                $request->file('image'),
                $request->file('audio'),
            );
        } catch (AiUnavailable $e) {
            return response()->json(['message' => $e->getMessage()], $e->getCode());
        }

        return response()->json($result);
    }
}
