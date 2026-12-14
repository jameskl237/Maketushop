<script setup>
import AuthenticatedLayout from '@/Layouts/AuthenticatedLayout.vue';
import { Button } from '@/components/ui/button';
import { Head, Link, router, useForm } from '@inertiajs/vue3';
import {
    ArrowLeft,
    Camera,
    Check,
    CheckCircle2,
    ChevronDown,
    Clock,
    Copy,
    Download,
    ExternalLink,
    Loader2,
    MapPin,
    MessageCircle,
    Phone,
    RotateCcw,
    Store,
    Truck,
    XCircle,
} from 'lucide-vue-next';
import { computed, onBeforeUnmount, onMounted, ref } from 'vue';
import { TONE_CLASSES, clientStage, datetime, money, relative } from '@/lib/orders';

const props = defineProps({
    order: Object,
    shop: Object,
    whatsapp: Object,
    receipt: Object,
    placed: Boolean,
});

const stage = computed(() => clientStage(props.order));
const isPickup = computed(() => props.order.fulfillment === 'pickup');
const isCod = computed(() => props.order.payment_mode === 'cod');
const inProgress = computed(() => props.order.status === 'in_progress');

// --- Paiement pas encore confirmé par Fapshi : on rafraîchit quelques fois.
let pollTimer = null;
let polls = 0;
onMounted(() => {
    if (props.order.is_paid || props.order.status !== 'pending') return;
    pollTimer = setInterval(() => {
        polls += 1;
        if (polls > 24 || props.order.is_paid) return clearInterval(pollTimer);
        router.reload({ only: ['order', 'whatsapp', 'receipt'], preserveScroll: true });
    }, 5000);
});
onBeforeUnmount(() => clearInterval(pollTimer));

// --- Message WhatsApp à la boutique
const notified = ref(Boolean(props.whatsapp?.notified_at));
const showMessage = ref(false);
const copied = ref(false);

const markNotified = () => {
    notified.value = true;
    window.axios?.post(route('orders.vendor-notified', props.order.id)).catch(() => {});
};

const copyMessage = async () => {
    try {
        await navigator.clipboard.writeText(props.whatsapp.message);
        copied.value = true;
        setTimeout(() => (copied.value = false), 2000);
    } catch {
        showMessage.value = true;
    }
};

// --- Frise
const steps = computed(() => [
    { label: 'Payée', done: props.order.is_paid, at: props.order.paid_at },
    { label: 'Boutique prévenue', done: notified.value || props.order.has_delivery_proof, at: props.order.vendor_notified_at },
    { label: isPickup.value ? 'Remise' : 'Livrée', done: props.order.has_delivery_proof, at: props.order.delivery_proof_at },
    { label: 'Reçue', done: props.order.status === 'delivered', at: props.order.confirmed_at },
]);

// --- Actions
const confirmForm = useForm({});
const confirmReception = () => confirmForm.post(route('orders.confirm', props.order.id), { preserveScroll: true });

const refundOpen = ref(false);
const refundForm = useForm({ reason: '' });
const requestRefund = () =>
    refundForm.post(route('orders.refund', props.order.id), {
        preserveScroll: true,
        onSuccess: () => (refundOpen.value = false),
    });

const REFUND_LABEL = {
    pending: { text: 'En cours d\'examen par l\'administration', icon: Clock, cls: 'border-amber-300 bg-amber-50 text-amber-900 dark:border-amber-700 dark:bg-amber-500/10 dark:text-amber-100' },
    refunded: { text: 'Remboursement effectué', icon: CheckCircle2, cls: 'border-emerald-300 bg-emerald-50 text-emerald-900 dark:border-emerald-700 dark:bg-emerald-500/10 dark:text-emerald-100' },
    rejected: { text: 'Demande refusée', icon: XCircle, cls: 'border-destructive/40 bg-destructive/5 text-foreground' },
};
</script>

<template>
    <Head :title="`Commande ${order.order_number}`" />

    <AuthenticatedLayout>
        <div class="mx-auto max-w-3xl space-y-4 px-4 py-4 sm:px-6 sm:py-6">
            <!-- En-tête -->
            <div class="flex items-center gap-3">
                <Link :href="route('orders.index')" class="inline-flex h-10 w-10 shrink-0 items-center justify-center rounded-full border border-border bg-card hover:bg-muted" aria-label="Mes commandes">
                    <ArrowLeft class="h-4 w-4" />
                </Link>
                <div class="min-w-0 flex-1">
                    <h1 class="truncate text-lg font-bold sm:text-xl">Commande {{ order.order_number }}</h1>
                    <p class="text-xs text-muted-foreground">{{ datetime(order.created_at) }}</p>
                </div>
                <span :class="['shrink-0 rounded-full px-2.5 py-1 text-xs font-semibold', TONE_CLASSES[stage.tone]]">{{ stage.label }}</span>
            </div>

            <!-- Paiement en attente -->
            <section v-if="order.status === 'pending'" class="rounded-2xl border border-border bg-card p-5 text-center">
                <Loader2 class="mx-auto h-8 w-8 animate-spin text-primary" />
                <h2 class="mt-3 font-semibold">Confirmation du paiement…</h2>
                <p class="mt-1 text-sm text-muted-foreground">
                    Validez la demande sur votre téléphone. Cette page se met à jour toute seule.
                </p>
                <Button variant="outline" class="mt-4" @click="router.reload({ preserveScroll: true })">
                    <RotateCcw class="mr-2 h-4 w-4" /> Actualiser
                </Button>
            </section>

            <!-- Étape clé après paiement : prévenir la boutique -->
            <section
                v-if="whatsapp && inProgress && !order.has_delivery_proof"
                :class="['overflow-hidden rounded-2xl border', notified ? 'border-border bg-card' : 'border-emerald-300 bg-emerald-50 dark:border-emerald-700 dark:bg-emerald-500/10']"
            >
                <div class="flex gap-4 p-4 sm:p-5">
                    <img src="/images/Maketu_panier.png" alt="" class="hidden h-20 w-20 shrink-0 object-contain sm:block" />
                    <div class="min-w-0 flex-1">
                        <p v-if="placed && !notified" class="text-sm font-semibold text-emerald-700 dark:text-emerald-300">
                            {{ isCod ? 'Frais de livraison payés ✓' : 'Paiement réussi ✓' }}
                        </p>
                        <h2 class="font-bold leading-snug">
                            {{ notified ? 'Message envoyé à la boutique' : 'Dernière étape : prévenez la boutique' }}
                        </h2>
                        <p class="mt-1 text-sm text-muted-foreground">
                            {{ notified
                                ? 'Vous pouvez le renvoyer si la boutique ne répond pas.'
                                : 'Le message est déjà prêt, avec votre commande et le lien pour la boutique. Il suffit de l\'envoyer.' }}
                        </p>
                    </div>
                </div>

                <div class="space-y-2 px-4 pb-4 sm:px-5 sm:pb-5">
                    <a
                        v-if="whatsapp.vendor_url"
                        :href="whatsapp.vendor_url"
                        target="_blank"
                        rel="noopener noreferrer"
                        :class="['flex h-12 w-full items-center justify-center gap-2 rounded-xl text-base font-bold transition active:scale-[0.98]', notified ? 'border border-border bg-background hover:bg-muted' : 'bg-[#25D366] text-white shadow-lg shadow-emerald-500/20 hover:bg-[#1ebe5b]']"
                        @click="markNotified"
                    >
                        <MessageCircle class="h-5 w-5" />
                        {{ notified ? 'Renvoyer sur WhatsApp' : 'Envoyer sur WhatsApp' }}
                    </a>
                    <p v-else class="rounded-lg bg-amber-50 p-3 text-sm text-amber-900 dark:bg-amber-500/10 dark:text-amber-100">
                        Cette boutique n'a pas de numéro WhatsApp. Copiez le message et contactez-la autrement.
                    </p>

                    <div class="flex gap-2">
                        <button type="button" class="flex h-10 flex-1 items-center justify-center gap-2 rounded-lg border border-border bg-background text-sm font-medium hover:bg-muted" @click="copyMessage">
                            <Check v-if="copied" class="h-4 w-4 text-emerald-600" />
                            <Copy v-else class="h-4 w-4" />
                            {{ copied ? 'Copié' : 'Copier le message' }}
                        </button>
                        <button type="button" class="flex h-10 flex-1 items-center justify-center gap-2 rounded-lg border border-border bg-background text-sm font-medium hover:bg-muted" @click="showMessage = !showMessage">
                            <ChevronDown :class="['h-4 w-4 transition', showMessage && 'rotate-180']" />
                            {{ showMessage ? 'Masquer' : 'Voir le message' }}
                        </button>
                    </div>
                    <pre v-if="showMessage" class="max-h-72 overflow-auto whitespace-pre-wrap break-words rounded-lg bg-background p-3 font-sans text-xs leading-relaxed text-muted-foreground">{{ whatsapp.message }}</pre>
                </div>
            </section>

            <!-- Frise -->
            <section v-if="order.status !== 'pending' && order.status !== 'cancelled'" class="rounded-2xl border border-border bg-card p-4 sm:p-5">
                <ol class="grid grid-cols-4 gap-1">
                    <li v-for="(step, index) in steps" :key="step.label" class="relative flex flex-col items-center text-center">
                        <span
                            v-if="index > 0"
                            :class="['absolute right-1/2 top-3.5 h-0.5 w-full -translate-y-1/2', step.done ? 'bg-primary' : 'bg-border']"
                        />
                        <span :class="['relative z-10 flex h-7 w-7 items-center justify-center rounded-full border-2 text-xs font-bold', step.done ? 'border-primary bg-primary text-primary-foreground' : 'border-border bg-card text-muted-foreground']">
                            <Check v-if="step.done" class="h-4 w-4" />
                            <template v-else>{{ index + 1 }}</template>
                        </span>
                        <span :class="['mt-1.5 text-[11px] font-medium leading-tight sm:text-xs', step.done ? 'text-foreground' : 'text-muted-foreground']">{{ step.label }}</span>
                    </li>
                </ol>
            </section>

            <!-- Confirmation de réception -->
            <section v-if="order.can_confirm" class="overflow-hidden rounded-2xl border-2 border-primary bg-card">
                <a v-if="order.delivery_proof_url" :href="order.delivery_proof_url" target="_blank" rel="noopener" class="block">
                    <img :src="order.delivery_proof_url" alt="Photo de livraison" class="max-h-72 w-full bg-muted object-cover" />
                </a>
                <div class="space-y-3 p-4 sm:p-5">
                    <div>
                        <h2 class="flex items-center gap-2 font-bold">
                            <Camera class="h-4 w-4 text-primary" />
                            {{ isPickup ? 'La boutique indique vous avoir remis la commande' : 'La boutique indique vous avoir livré' }}
                        </h2>
                        <p class="mt-1 text-sm text-muted-foreground">
                            Confirmez dès que vous avez vos articles : la boutique sera alors payée.
                            Sans réponse, la commande sera clôturée {{ relative(order.auto_confirm_at) }}.
                        </p>
                        <p v-if="isCod && order.cash_due" class="mt-2 rounded-lg bg-amber-50 px-3 py-2 text-sm text-amber-900 dark:bg-amber-500/10 dark:text-amber-100">
                            N'oubliez pas de régler {{ money(order.cash_due) }} en main propre au livreur.
                        </p>
                    </div>
                    <Button class="h-12 w-full text-base font-bold" :disabled="confirmForm.processing" @click="confirmReception">
                        <CheckCircle2 class="mr-2 h-5 w-5" /> J'ai bien reçu ma commande
                    </Button>
                </div>
            </section>

            <!-- Remboursement -->
            <section v-if="order.refund" :class="['flex gap-3 rounded-2xl border p-4', REFUND_LABEL[order.refund.status]?.cls]">
                <component :is="REFUND_LABEL[order.refund.status]?.icon ?? Clock" class="mt-0.5 h-5 w-5 shrink-0" />
                <div class="text-sm">
                    <p class="font-semibold">Remboursement de {{ money(order.refund.amount) }}</p>
                    <p>{{ REFUND_LABEL[order.refund.status]?.text }}</p>
                    <p v-if="order.refund.admin_notes" class="mt-1 opacity-80">« {{ order.refund.admin_notes }} »</p>
                </div>
            </section>

            <section v-else-if="order.can_request_refund" class="rounded-2xl border border-amber-300 bg-amber-50 p-4 dark:border-amber-700 dark:bg-amber-500/10">
                <h2 class="font-semibold text-amber-900 dark:text-amber-100">Toujours rien reçu ?</h2>
                <p class="mt-1 text-sm text-amber-800 dark:text-amber-200">
                    Vous pouvez demander le remboursement de {{ money(order.refundable_amount) }}.
                    Les frais de service ({{ money(order.service_fee) }}) restent acquis à la plateforme.
                </p>
                <div v-if="refundOpen" class="mt-3 space-y-2">
                    <textarea v-model="refundForm.reason" rows="2" maxlength="255" placeholder="Que s'est-il passé ? (facultatif)" class="w-full rounded-lg border border-input bg-background p-3 text-base focus:border-primary focus:outline-none" />
                    <p v-if="refundForm.errors.reason" class="text-sm text-destructive">{{ refundForm.errors.reason }}</p>
                    <div class="flex gap-2">
                        <Button variant="outline" class="flex-1" @click="refundOpen = false">Annuler</Button>
                        <Button variant="destructive" class="flex-1" :disabled="refundForm.processing" @click="requestRefund">Envoyer la demande</Button>
                    </div>
                </div>
                <Button v-else variant="outline" class="mt-3 w-full border-amber-400 bg-transparent" @click="refundOpen = true">
                    Demander un remboursement
                </Button>
            </section>

            <p v-else-if="inProgress && order.refund_available_at && !order.has_delivery_proof" class="flex items-start gap-2 px-1 text-xs text-muted-foreground">
                <Clock class="mt-0.5 h-3.5 w-3.5 shrink-0" />
                Sans réception, un remboursement pourra être demandé {{ relative(order.refund_available_at) }}.
            </p>

            <section v-if="order.status === 'cancelled' && !order.refund" class="flex gap-3 rounded-2xl border border-destructive/40 bg-destructive/5 p-4 text-sm">
                <XCircle class="h-5 w-5 shrink-0 text-destructive" />
                <p>Cette commande a été annulée.</p>
            </section>

            <!-- Boutique -->
            <section v-if="shop" class="rounded-2xl border border-border bg-card p-4 sm:p-5">
                <div class="flex items-center gap-3">
                    <div class="flex h-12 w-12 shrink-0 items-center justify-center overflow-hidden rounded-full border border-border bg-muted">
                        <img v-if="shop.logo" :src="shop.logo" :alt="shop.name" class="h-full w-full object-cover" />
                        <Store v-else class="h-5 w-5 text-muted-foreground" />
                    </div>
                    <div class="min-w-0 flex-1">
                        <Link :href="shop.url" class="block truncate font-semibold hover:underline">{{ shop.name }}</Link>
                        <p class="flex items-start gap-1 text-sm text-muted-foreground">
                            <MapPin class="mt-0.5 h-3.5 w-3.5 shrink-0" />
                            <span class="line-clamp-2">{{ shop.full_address || 'Adresse non renseignée' }}</span>
                        </p>
                    </div>
                </div>
                <div class="mt-4 grid grid-cols-3 gap-2">
                    <a :href="shop.maps_url" target="_blank" rel="noopener" class="flex flex-col items-center gap-1 rounded-xl border border-border py-2.5 text-xs font-medium hover:bg-muted">
                        <MapPin class="h-4 w-4 text-primary" /> Itinéraire
                    </a>
                    <a v-if="shop.phone" :href="`tel:${shop.phone}`" class="flex flex-col items-center gap-1 rounded-xl border border-border py-2.5 text-xs font-medium hover:bg-muted">
                        <Phone class="h-4 w-4 text-primary" /> Appeler
                    </a>
                    <span v-else class="flex flex-col items-center gap-1 rounded-xl border border-border py-2.5 text-xs text-muted-foreground opacity-60">
                        <Phone class="h-4 w-4" /> Appeler
                    </span>
                    <Link :href="shop.url" class="flex flex-col items-center gap-1 rounded-xl border border-border py-2.5 text-xs font-medium hover:bg-muted">
                        <ExternalLink class="h-4 w-4 text-primary" /> Boutique
                    </Link>
                </div>
            </section>

            <!-- Articles et montants -->
            <section class="rounded-2xl border border-border bg-card p-4 sm:p-5">
                <h2 class="mb-3 font-semibold">Articles</h2>
                <ul class="space-y-3">
                    <li v-for="item in order.items" :key="item.id" class="flex items-center gap-3">
                        <img :src="item.image || '/images/Maketu1.png'" :alt="item.name" class="h-14 w-14 shrink-0 rounded-lg object-cover" />
                        <div class="min-w-0 flex-1">
                            <p class="line-clamp-2 text-sm font-medium">{{ item.name }}</p>
                            <p class="text-xs text-muted-foreground">{{ money(item.price) }} × {{ item.quantity }}</p>
                        </div>
                        <span class="text-sm font-semibold">{{ money(item.price * item.quantity) }}</span>
                    </li>
                </ul>

                <dl class="mt-4 space-y-2 border-t border-border pt-4 text-sm">
                    <div class="flex justify-between">
                        <dt class="text-muted-foreground">Articles</dt>
                        <dd>{{ money(order.subtotal) }}</dd>
                    </div>
                    <div class="flex justify-between">
                        <dt class="flex items-center gap-1.5 text-muted-foreground">
                            <component :is="isPickup ? Store : Truck" class="h-3.5 w-3.5" />
                            {{ isPickup ? 'Retrait en boutique' : 'Livraison' }}
                        </dt>
                        <dd>{{ isPickup ? 'Gratuit' : money(order.delivery_fee) }}</dd>
                    </div>
                    <div class="flex justify-between">
                        <dt class="text-muted-foreground">Frais de service</dt>
                        <dd>{{ money(order.service_fee) }}</dd>
                    </div>
                    <div class="flex justify-between border-t border-border pt-2 font-semibold">
                        <dt>Payé en ligne</dt>
                        <dd class="text-primary">{{ money(order.amount_online) }}</dd>
                    </div>
                    <div v-if="order.cash_due" class="flex justify-between rounded-lg bg-amber-50 px-3 py-2 font-medium text-amber-900 dark:bg-amber-500/10 dark:text-amber-100">
                        <dt>À payer à la livraison</dt>
                        <dd>{{ money(order.cash_due) }}</dd>
                    </div>
                </dl>

                <div v-if="!isPickup" class="mt-4 rounded-lg bg-muted/50 p-3 text-sm">
                    <p class="font-medium">{{ order.customer_name }} · {{ order.phone_number }}</p>
                    <p class="text-muted-foreground">{{ order.delivery_address }}</p>
                </div>

                <a v-if="receipt" :href="receipt.download_url" class="mt-4 flex h-11 items-center justify-center gap-2 rounded-xl border border-border text-sm font-medium hover:bg-muted">
                    <Download class="h-4 w-4" /> Télécharger le reçu (PDF)
                </a>
            </section>
        </div>
    </AuthenticatedLayout>
</template>
