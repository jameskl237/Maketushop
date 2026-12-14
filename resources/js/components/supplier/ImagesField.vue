<script setup>
/**
 * Champ « images » d'une fiche (service) : aperçu, ajout, suppression et choix
 * de l'image principale, parmi les images déjà enregistrées comme parmi les
 * nouvelles. Rien n'est envoyé avant l'enregistrement du formulaire parent.
 */
import { ImagePlus, Star, X } from 'lucide-vue-next';
import { computed, onBeforeUnmount, ref, watch } from 'vue';

const props = defineProps({
    /** Images déjà enregistrées : [{ id, full_url, is_principal }]. */
    existing: { type: Array, default: () => [] },
    max: { type: Number, default: 10 },
    error: { type: String, default: '' },
});

/** Nouveaux fichiers à envoyer. */
const files = defineModel('files', { type: Array, default: () => [] });
/** Ids des images enregistrées à supprimer. */
const removedIds = defineModel('removedIds', { type: Array, default: () => [] });
/** Image principale : { kind: 'existing', id } | { kind: 'new', file } | null. */
const principal = defineModel('principal', { type: Object, default: null });

const input = ref(null);
const tooMany = ref(false);
const previews = new Map();

const previewOf = (file) => {
    if (!previews.has(file)) previews.set(file, URL.createObjectURL(file));
    return previews.get(file);
};

// Libère les aperçus des fichiers retirés.
watch(files, (current) => {
    for (const [file, url] of previews) {
        if (!current.includes(file)) {
            URL.revokeObjectURL(url);
            previews.delete(file);
        }
    }
});
onBeforeUnmount(() => previews.forEach((url) => URL.revokeObjectURL(url)));

const items = computed(() => [
    ...props.existing
        .filter((media) => !removedIds.value.includes(media.id))
        .map((media) => ({ key: `e-${media.id}`, kind: 'existing', id: media.id, url: media.full_url ?? media.url })),
    ...files.value.map((file, index) => ({ key: `n-${index}-${file.name}`, kind: 'new', file, url: previewOf(file) })),
]);

const remaining = computed(() => props.max - items.value.length);

const isPrincipal = (item) => {
    const p = principal.value;
    if (p) {
        return item.kind === p.kind && (item.kind === 'existing' ? item.id === p.id : item.file === p.file);
    }
    // Sans choix explicite : l'image principale actuelle, sinon la première.
    const current = items.value.find((i) => i.kind === 'existing' && props.existing.find((m) => m.id === i.id)?.is_principal);
    return (current ?? items.value[0])?.key === item.key;
};

const setPrincipal = (item) => {
    principal.value = item.kind === 'existing' ? { kind: 'existing', id: item.id } : { kind: 'new', file: item.file };
};

const remove = (item) => {
    if (isPrincipal(item)) principal.value = null;
    if (item.kind === 'existing') {
        removedIds.value = [...removedIds.value, item.id];
    } else {
        files.value = files.value.filter((f) => f !== item.file);
    }
};

const onPick = (event) => {
    const picked = Array.from(event.target.files ?? []).filter((f) => f.type.startsWith('image/'));
    tooMany.value = picked.length > remaining.value;
    files.value = [...files.value, ...picked.slice(0, Math.max(0, remaining.value))];
    event.target.value = '';
};
</script>

<template>
    <div class="space-y-2">
        <div class="grid grid-cols-3 gap-2 sm:grid-cols-4">
            <div
                v-for="item in items"
                :key="item.key"
                class="group relative aspect-square overflow-hidden rounded-lg border-2 bg-muted"
                :class="isPrincipal(item) ? 'border-primary' : 'border-border'"
            >
                <img :src="item.url" alt="" class="h-full w-full object-cover" />

                <span
                    v-if="isPrincipal(item)"
                    class="absolute bottom-1 left-1 rounded bg-primary px-1.5 py-0.5 text-[10px] font-bold text-primary-foreground"
                >Principale</span>
                <button
                    v-else
                    type="button"
                    class="absolute bottom-1 left-1 flex items-center gap-1 rounded bg-card/90 px-1.5 py-0.5 text-[10px] font-medium shadow hover:bg-card"
                    title="Définir comme image principale"
                    @click="setPrincipal(item)"
                >
                    <Star class="h-3 w-3" /> Principale
                </button>

                <button
                    type="button"
                    class="absolute right-1 top-1 flex h-6 w-6 items-center justify-center rounded-full bg-card/90 text-destructive shadow hover:bg-card"
                    title="Retirer l'image"
                    @click="remove(item)"
                >
                    <X class="h-3.5 w-3.5" />
                </button>
            </div>

            <button
                v-if="remaining > 0"
                type="button"
                class="flex aspect-square flex-col items-center justify-center gap-1 rounded-lg border-2 border-dashed border-border text-xs text-muted-foreground transition-colors hover:border-primary/60 hover:text-primary"
                @click="input?.click()"
            >
                <ImagePlus class="h-6 w-6" />
                Ajouter
            </button>
        </div>

        <input
            ref="input"
            type="file"
            accept="image/jpeg,image/png,image/webp,image/gif"
            multiple
            class="hidden"
            @change="onPick"
        />

        <p class="text-[11px] text-muted-foreground">
            {{ items.length }}/{{ max }} images · JPG, PNG, WebP ou GIF, 10 Mo max. L'image principale s'affiche sur la carte du service.
        </p>
        <p v-if="tooMany" class="text-[11px] text-amber-600">Maximum {{ max }} images : les images en trop n'ont pas été ajoutées.</p>
        <p v-if="error" class="text-[11px] text-destructive">{{ error }}</p>
    </div>
</template>
