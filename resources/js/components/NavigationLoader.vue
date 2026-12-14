<script setup>
import { router } from '@inertiajs/vue3';
import { onBeforeUnmount, ref } from 'vue';
import { useI18n } from 'vue-i18n';

/**
 * Loader global affiché quand le passage à la page suivante n'est pas instantané.
 *
 * - Rien ne s'affiche avant SHOW_DELAY : une navigation rapide (ou préchargée)
 *   reste fluide, sans clignotement.
 * - Une fois affiché, le loader reste au moins MIN_VISIBLE pour ne pas « flasher ».
 * - Ignoré pour les rechargements partiels (polling, `only`), les préchargements,
 *   les requêtes asynchrones et les filtres qui conservent l'état de la page
 *   (recherche en direct) : la barre de progression du haut suffit alors.
 */
const SHOW_DELAY = 300;
const MIN_VISIBLE = 300;

const { t } = useI18n();
const visible = ref(false);

let showTimer = null;
let hideTimer = null;
let shownAt = 0;
let activeVisit = null;

const isPageNavigation = (visit) => !visit.prefetch
    && !visit.async
    && visit.showProgress !== false
    && !(visit.only?.length)
    && !(visit.except?.length)
    && visit.preserveState !== true;

const clearTimers = () => {
    clearTimeout(showTimer);
    clearTimeout(hideTimer);
    showTimer = null;
    hideTimer = null;
};

const removeStart = router.on('start', (event) => {
    const visit = event.detail.visit;
    if (!isPageNavigation(visit)) return;

    activeVisit = visit;
    clearTimers();
    if (visible.value) return;

    showTimer = setTimeout(() => {
        visible.value = true;
        shownAt = Date.now();
    }, SHOW_DELAY);
});

const removeFinish = router.on('finish', (event) => {
    // Une autre visite (ex. polling) peut finir pendant la navigation : on ne
    // masque le loader qu'à la fin de la navigation qui l'a déclenché.
    if (activeVisit && event.detail.visit !== activeVisit) return;

    activeVisit = null;
    clearTimeout(showTimer);
    showTimer = null;

    if (!visible.value) return;

    const remaining = Math.max(0, MIN_VISIBLE - (Date.now() - shownAt));
    hideTimer = setTimeout(() => {
        visible.value = false;
    }, remaining);
});

onBeforeUnmount(() => {
    clearTimers();
    removeStart();
    removeFinish();
});
</script>

<template>
    <Transition
        enter-active-class="transition-opacity duration-200 ease-out"
        enter-from-class="opacity-0"
        leave-active-class="transition-opacity duration-150 ease-in"
        leave-to-class="opacity-0"
    >
        <div
            v-if="visible"
            class="fixed inset-0 z-[9998] flex items-center justify-center bg-background/55 backdrop-blur-[2px]"
            role="status"
            aria-live="polite"
            :aria-label="t('common.loadingPage')"
        >
            <div class="flex items-center gap-3 rounded-2xl border border-border bg-card px-5 py-3.5 shadow-xl shadow-black/10">
                <span class="nav-loader-spinner" aria-hidden="true" />
                <span class="text-sm font-semibold text-foreground">{{ t('common.loadingPage') }}</span>
            </div>
        </div>
    </Transition>
</template>

<style scoped>
.nav-loader-spinner {
    width: 1.35rem;
    height: 1.35rem;
    border-radius: 9999px;
    border: 3px solid rgb(var(--primary-rgb) / 0.2);
    border-top-color: var(--primary);
    animation: nav-loader-spin 0.7s linear infinite;
}

@keyframes nav-loader-spin {
    to {
        transform: rotate(360deg);
    }
}

@media (prefers-reduced-motion: reduce) {
    .nav-loader-spinner {
        animation-duration: 1.6s;
    }
}
</style>
