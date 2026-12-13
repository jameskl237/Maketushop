<script setup>
/**
 * Frais de livraison et localisation d'une boutique : affichés au client au
 * moment de commander, puis après paiement pour venir retirer sa commande.
 */
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { LocateFixed, MapPin, Truck } from 'lucide-vue-next';
import { ref } from 'vue';

const props = defineProps({
    form: { type: Object, required: true },
    idPrefix: { type: String, default: 'shop' },
});

const locating = ref(false);
const locateError = ref('');

// Sur smartphone, le plus simple est souvent d'enregistrer la position depuis la boutique.
const useCurrentPosition = () => {
    if (!navigator.geolocation) {
        locateError.value = 'La localisation n\'est pas disponible sur cet appareil.';
        return;
    }
    locating.value = true;
    locateError.value = '';
    navigator.geolocation.getCurrentPosition(
        ({ coords }) => {
            props.form.maps_url = `https://www.google.com/maps?q=${coords.latitude.toFixed(6)},${coords.longitude.toFixed(6)}`;
            locating.value = false;
        },
        () => {
            locateError.value = 'Position introuvable : autorisez la localisation ou collez un lien Google Maps.';
            locating.value = false;
        },
        { enableHighAccuracy: true, timeout: 15000 },
    );
};
</script>

<template>
    <fieldset class="space-y-4 rounded-xl border border-border p-4">
        <legend class="px-1 text-sm font-semibold">Livraison et localisation</legend>

        <div class="space-y-2">
            <Label :for="`${idPrefix}-delivery-fee`" class="flex items-center gap-1.5">
                <Truck class="h-4 w-4 text-muted-foreground" /> Frais de livraison (FCFA)
            </Label>
            <Input
                :id="`${idPrefix}-delivery-fee`"
                v-model.number="form.delivery_fee"
                type="number"
                inputmode="numeric"
                min="0"
                step="50"
                placeholder="0 = livraison gratuite"
                class="h-11 text-base sm:h-10 sm:text-sm"
            />
            <p class="text-xs text-muted-foreground">
                Ajoutés au prix si le client choisit « Se faire livrer ». Ils vous reviennent entièrement.
                Laissez 0 pour une livraison gratuite (minimum 100 FCFA sinon).
            </p>
            <p v-if="form.errors.delivery_fee" class="text-sm text-destructive">{{ form.errors.delivery_fee }}</p>
        </div>

        <div class="space-y-2">
            <Label :for="`${idPrefix}-address`" class="flex items-center gap-1.5">
                <MapPin class="h-4 w-4 text-muted-foreground" /> Adresse précise / repère
            </Label>
            <Input
                :id="`${idPrefix}-address`"
                v-model="form.address"
                type="text"
                placeholder="Ex : face pharmacie du Rond-point, 2e étage"
                class="h-11 text-base sm:h-10 sm:text-sm"
            />
            <p class="text-xs text-muted-foreground">Communiquée au client après paiement pour retirer sa commande.</p>
            <p v-if="form.errors.address" class="text-sm text-destructive">{{ form.errors.address }}</p>
        </div>

        <div class="space-y-2">
            <Label :for="`${idPrefix}-maps`">Lien Google Maps (facultatif)</Label>
            <div class="flex flex-col gap-2 sm:flex-row">
                <Input
                    :id="`${idPrefix}-maps`"
                    v-model="form.maps_url"
                    type="url"
                    inputmode="url"
                    placeholder="https://maps.app.goo.gl/..."
                    class="h-11 min-w-0 flex-1 text-base sm:h-10 sm:text-sm"
                />
                <button
                    type="button"
                    class="inline-flex h-11 shrink-0 items-center justify-center gap-1.5 rounded-md border border-border px-3 text-sm font-medium hover:bg-muted disabled:opacity-60 sm:h-10"
                    :disabled="locating"
                    @click="useCurrentPosition"
                >
                    <LocateFixed class="h-4 w-4" :class="locating ? 'animate-pulse' : ''" />
                    {{ locating ? 'Localisation…' : 'Ma position actuelle' }}
                </button>
            </div>
            <p v-if="locateError" class="text-xs text-amber-600">{{ locateError }}</p>
            <p v-if="form.errors.maps_url" class="text-sm text-destructive">{{ form.errors.maps_url }}</p>
        </div>
    </fieldset>
</template>
