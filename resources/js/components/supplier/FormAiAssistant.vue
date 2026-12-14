<script setup>
/**
 * Remplissage intelligent des formulaires produit et service :
 * à partir de la saisie, d'une photo ou d'un vocal, ou en améliorant les textes d'une fiche.
 * Remplit directement le `form` (useForm) du parent ; le vendeur relit puis enregistre.
 */
import { Button } from '@/components/ui/button';
import { isRecordingSupported, startRecording } from '@/lib/wavRecorder';
import axios from 'axios';
import { Camera, Loader2, Mic, Sparkles, Square, Undo2, Wand2 } from 'lucide-vue-next';
import { computed, onBeforeUnmount, ref } from 'vue';
import { useI18n } from 'vue-i18n';

const props = defineProps({
    shopId: { type: [Number, String], required: true },
    form: { type: Object, required: true },
    kind: { type: String, default: 'product', validator: (v) => ['product', 'service'].includes(v) },
    /** suggest (compléter) ou improve (améliorer, pour une fiche existante), puis image et voice. */
    modes: { type: Array, default: () => ['suggest', 'image', 'voice'] },
    /** Ajoute la photo analysée à form.medias (formulaires de création avec médias). */
    attachPhoto: { type: Boolean, default: false },
});

/** Champs remplis par l'IA, pour que le parent les mette en évidence. */
const highlighted = defineModel('highlighted', { type: Array, default: () => [] });

const CONFIG = {
    product: {
        fields: ['name', 'description', 'long_description', 'price', 'promotion_price', 'quantity', 'origin', 'in_stock', 'category_id'],
        // Valeurs par défaut du formulaire : tant que le vendeur ne les a pas changées, l'IA peut les remplacer.
        defaults: { origin: 'local', in_stock: true },
    },
    service: {
        fields: ['title', 'description', 'long_description', 'quote_only', 'price', 'city', 'category_id'],
        defaults: { quote_only: false },
    },
};
const NUMERIC = ['price', 'promotion_price', 'quantity'];
// Dans ces modes, l'IA peut remplacer ce que le vendeur a saisi (il l'a demandé).
const OVERWRITE_MODES = ['voice', 'improve'];
const MAX_SECONDS = 120;

const FIELDS = computed(() => CONFIG[props.kind].fields);
const DEFAULTS = computed(() => CONFIG[props.kind].defaults);

const { t, locale } = useI18n();

const status = ref('idle'); // idle | recording | converting | analyzing | done
const error = ref('');
const result = ref(null);
const snapshot = ref(null);
const addPhotoToMedias = ref(true);
const photoInput = ref(null);
const elapsed = ref(0);
const slow = ref(false); // l'IA met plus de 8 s : Google essaie d'autres modèles

let recording = null;
let timer = null;

const busy = computed(() => ['converting', 'analyzing'].includes(status.value));
const voiceSupported = isRecordingSupported();
// Sur une fiche existante, le vocal sert surtout à dire ce qu'il faut changer.
const voiceHint = computed(() => t(props.modes.includes('improve') ? 'aiFill.voiceEditHint' : 'aiFill.voiceHint'));
const elapsedLabel = computed(() => {
    const s = Math.floor(elapsed.value);
    return `${Math.floor(s / 60)}:${String(s % 60).padStart(2, '0')}`;
});

const isUntouched = (key) => {
    const value = props.form[key];
    if (value === '' || value === null || value === undefined) return true;
    return key in DEFAULTS.value && value === DEFAULTS.value[key];
};

async function ask(mode, file = null) {
    error.value = '';
    status.value = 'analyzing';
    slow.value = false;
    const slowTimer = setTimeout(() => { slow.value = true; }, 8000);

    const data = new FormData();
    data.append('mode', mode);
    data.append('locale', locale.value);
    for (const key of FIELDS.value) {
        const value = props.form[key];
        if (value === '' || value === null || value === undefined) continue;
        data.append(`fields[${key}]`, typeof value === 'boolean' ? (value ? '1' : '0') : String(value));
    }
    if (mode === 'image') data.append('image', file);
    if (mode === 'voice') data.append('audio', file, 'description.wav');

    try {
        const response = await axios.post(
            route('backoffice.supplier.shops.ai-fill', { shop: props.shopId, kind: props.kind }),
            data,
        );
        apply(mode, response.data);
    } catch (e) {
        error.value = e.response?.data?.message || t('aiFill.genericError');
        status.value = 'idle';
    } finally {
        clearTimeout(slowTimer);
        slow.value = false;
    }
}

function apply(mode, data) {
    snapshot.value = Object.fromEntries(FIELDS.value.map((key) => [key, props.form[key]]));

    const filled = [];
    for (const [key, value] of Object.entries(data.fields ?? {})) {
        if (!FIELDS.value.includes(key)) continue;
        // Sauf pour la voix et « améliorer », on ne remplace jamais ce que le vendeur a saisi.
        if (!OVERWRITE_MODES.includes(mode) && !isUntouched(key)) continue;
        props.form[key] = NUMERIC.includes(key) ? String(value) : value;
        filled.push(key);
    }

    highlighted.value = filled;
    result.value = data;
    status.value = 'done';
}

function undo() {
    if (!snapshot.value) return;
    Object.assign(props.form, snapshot.value);
    snapshot.value = null;
    result.value = null;
    highlighted.value = [];
    status.value = 'idle';
}

// --- Saisie ---------------------------------------------------------------
function suggest() {
    ask('suggest');
}

function improve() {
    ask('improve');
}

// --- Photo ----------------------------------------------------------------
// Réduit la photo avant envoi : l'IA n'a pas besoin de 12 Mpx, et le réseau mobile remercie.
async function shrinkImage(file, maxSide = 1600) {
    try {
        const bitmap = await createImageBitmap(file);
        const scale = Math.min(1, maxSide / Math.max(bitmap.width, bitmap.height));
        const canvas = document.createElement('canvas');
        canvas.width = Math.round(bitmap.width * scale);
        canvas.height = Math.round(bitmap.height * scale);
        canvas.getContext('2d').drawImage(bitmap, 0, 0, canvas.width, canvas.height);
        bitmap.close?.();

        const blob = await new Promise((resolve) => canvas.toBlob(resolve, 'image/jpeg', 0.85));
        return blob ? new File([blob], 'photo.jpg', { type: 'image/jpeg' }) : file;
    } catch {
        return file; // Navigateur ancien : on envoie l'original.
    }
}

function pickPhoto() {
    photoInput.value?.click();
}

function onPhotoSelected(event) {
    const file = event.target.files?.[0];
    event.target.value = '';
    if (!file) return;

    if (props.attachPhoto && addPhotoToMedias.value && Array.isArray(props.form.medias) && !props.form.medias.includes(file)) {
        props.form.medias = [file, ...props.form.medias];
    }
    status.value = 'analyzing';
    shrinkImage(file).then((small) => ask('image', small));
}

// --- Voix -----------------------------------------------------------------
async function toggleRecording() {
    if (status.value === 'recording') {
        await finishRecording();
        return;
    }

    error.value = '';
    if (!voiceSupported) {
        error.value = t('aiFill.micUnsupported');
        return;
    }

    try {
        recording = await startRecording();
    } catch {
        error.value = t('aiFill.micDenied');
        return;
    }

    status.value = 'recording';
    elapsed.value = 0;
    timer = setInterval(() => {
        elapsed.value = (Date.now() - recording.startedAt) / 1000;
        if (elapsed.value >= MAX_SECONDS) finishRecording();
    }, 250);
}

async function finishRecording() {
    if (!recording) return;
    clearInterval(timer);
    const current = recording;
    recording = null;
    status.value = 'converting';

    let audio;
    try {
        audio = await current.stop();
    } catch {
        error.value = t('aiFill.audioFailed');
        status.value = 'idle';
        return;
    }

    if (audio.duration < 2) {
        error.value = t('aiFill.tooShort');
        status.value = 'idle';
        return;
    }

    ask('voice', audio.blob);
}

onBeforeUnmount(() => {
    clearInterval(timer);
    recording?.cancel();
});
</script>

<template>
    <div class="rounded-xl border border-primary/30 bg-primary/5 p-4">
        <div class="flex items-start gap-3">
            <div class="flex h-9 w-9 shrink-0 items-center justify-center rounded-full bg-primary/15 text-primary">
                <Sparkles class="h-4 w-4" />
            </div>
            <div class="min-w-0">
                <p class="text-sm font-semibold">{{ t('aiFill.title') }}</p>
                <p class="text-xs text-muted-foreground">{{ t('aiFill.subtitle') }}</p>
            </div>
        </div>

        <div class="mt-3 grid gap-2 sm:grid-cols-3">
            <Button
                v-if="modes.includes('suggest')"
                type="button"
                variant="outline"
                class="justify-start gap-2"
                :disabled="busy || status === 'recording'"
                :title="t('aiFill.suggestHint')"
                @click="suggest"
            >
                <Sparkles class="h-4 w-4 text-primary" />
                {{ t('aiFill.suggest') }}
            </Button>

            <Button
                v-if="modes.includes('improve')"
                type="button"
                variant="outline"
                class="justify-start gap-2"
                :disabled="busy || status === 'recording'"
                :title="t('aiFill.improveHint')"
                @click="improve"
            >
                <Wand2 class="h-4 w-4 text-primary" />
                {{ t('aiFill.improve') }}
            </Button>

            <Button
                v-if="modes.includes('image')"
                type="button"
                variant="outline"
                class="justify-start gap-2"
                :disabled="busy || status === 'recording'"
                :title="t('aiFill.photoHint')"
                @click="pickPhoto"
            >
                <Camera class="h-4 w-4 text-primary" />
                {{ t('aiFill.fromPhoto') }}
            </Button>
            <input
                ref="photoInput"
                type="file"
                accept="image/jpeg,image/png,image/webp"
                class="hidden"
                @change="onPhotoSelected"
            />

            <Button
                v-if="modes.includes('voice')"
                type="button"
                :variant="status === 'recording' ? 'destructive' : 'outline'"
                class="justify-start gap-2"
                :disabled="busy"
                :title="voiceHint"
                @click="toggleRecording"
            >
                <Square v-if="status === 'recording'" class="h-4 w-4" />
                <Mic v-else class="h-4 w-4 text-primary" />
                {{ status === 'recording' ? t('aiFill.stopRecording') : t('aiFill.voice') }}
            </Button>
        </div>

        <label v-if="attachPhoto && modes.includes('image')" class="mt-2 flex items-center gap-2 text-xs text-muted-foreground">
            <input v-model="addPhotoToMedias" type="checkbox" class="rounded border-input" />
            {{ t('aiFill.addPhotoToMedias') }}
        </label>

        <div class="mt-3 space-y-2 text-sm" aria-live="polite">
            <p v-if="status === 'recording'" class="flex items-center gap-2 font-medium text-destructive">
                <span class="h-2 w-2 animate-pulse rounded-full bg-destructive" />
                {{ t('aiFill.recording', { time: elapsedLabel }) }}
                <span class="text-xs font-normal text-muted-foreground">· {{ t('aiFill.maxDuration') }}</span>
            </p>
            <p v-if="status === 'recording'" class="text-xs text-muted-foreground">{{ voiceHint }}</p>

            <p v-if="busy" class="flex items-center gap-2 text-muted-foreground">
                <Loader2 class="h-4 w-4 animate-spin" />
                {{ status === 'converting' ? t('aiFill.preparingAudio') : t('aiFill.analyzing') }}
            </p>
            <p v-if="status === 'analyzing' && slow" class="text-xs text-muted-foreground">{{ t('aiFill.slow') }}</p>

            <p v-if="error" class="text-destructive">{{ error }}</p>

            <template v-if="status === 'done' && result">
                <div class="flex flex-wrap items-center justify-between gap-2">
                    <p class="text-emerald-700 dark:text-emerald-400">{{ t('aiFill.done') }}</p>
                    <Button type="button" variant="ghost" size="sm" class="gap-1" @click="undo">
                        <Undo2 class="h-3.5 w-3.5" />
                        {{ t('aiFill.undo') }}
                    </Button>
                </div>
                <p v-if="result.price_is_estimate" class="text-amber-700 dark:text-amber-400">
                    {{ t('aiFill.priceEstimate') }}
                </p>
                <ul v-if="result.warnings?.length" class="list-disc space-y-1 pl-5 text-xs text-muted-foreground">
                    <li v-for="(warning, index) in result.warnings" :key="index">{{ warning }}</li>
                </ul>
                <details v-if="result.transcript" class="text-xs text-muted-foreground">
                    <summary class="cursor-pointer">{{ t('aiFill.transcript') }}</summary>
                    <p class="mt-1 whitespace-pre-line italic">« {{ result.transcript }} »</p>
                </details>
            </template>
        </div>
    </div>
</template>
