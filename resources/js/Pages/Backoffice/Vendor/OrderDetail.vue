<script setup>
import SupplierLayout from '@/Layouts/SupplierLayout.vue';
import { Button } from '@/components/ui/button';
import { Head, Link, useForm } from '@inertiajs/vue3';
import {
    AlertTriangle,
    ArrowLeft,
    Banknote,
    Camera,
    Check,
    CheckCircle2,
    Clock,
    ImagePlus,
    MapPin,
    MessageCircle,
    Phone,
    RefreshCw,
    Store,
    Truck,
    XCircle,
} from 'lucide-vue-next';
import { computed, ref } from 'vue';
import { datetime, money, relative } from '@/lib/orders';

const props = defineProps({
    order: Object,
    contact: Object,
});

const isPickup = computed(() => props.order.fulfillment === 'pickup');
const isCod = computed(() => props.order.payment_mode === 'cod');
const inProgress = computed(() => props.order.status === 'in_progress');

const steps = computed(() => [
    { label: 'Payée', done: props.order.is_paid },
    { label: 'Photo', done: props.order.has_proof },
    { label: 'Confirmée', done: props.order.status === 'delivered' },
]);

// --- Photo de livraison
const fileInput = ref(null);
const preview = ref(null);
const form = useForm({ proof: null });

const pick = (event) => {
    const file = event.target.files?.[0] ?? null;
    form.proof = file;
    form.clearErrors();
    if (preview.value) URL.revokeObjectURL(preview.value);
    preview.value = file ? URL.createObjectURL(file) : null;
};

const upload = () =>
    form.post(route('backoffice.supplier.orders.deliver', props.order.id), {
        preserveScroll: true,
        forceFormData: true,
        onSuccess: () => {
            form.reset('proof');
            preview.value = null;
        },
    });

const cancelPick = () => {
    form.reset('proof');
    preview.value = null;
    if (fileInput.value) fileInput.value.value = '';
};
</script>

<template>
    <Head :title="`Commande ${order.order_number}`" />

    <SupplierLayout active-route="backoffice.supplier.orders.index" :can-create-shop="false">
        <div class="mx-auto max-w-3xl space-y-4 p-4 sm:p-6">
            <div class="flex items-center gap-3">
                <Link :href="route('backoffice.supplier.orders.index')" class="inline-flex h-10 w-10 shrink-0 items-center justify-center rounded-full border border-border bg-card hover:bg-muted" aria-label="Mes commandes">
                    <ArrowLeft class="h-4 w-4" />
                </Link>
                <div class="min-w-0">
                    <h1 class="truncate text-lg font-bold sm:text-xl">Commande {{ order.order_number }}</h1>
                    <p class="text-xs text-muted-foreground">{{ order.shop_name }} · payée {{ datetime(order.paid_at) }}</p>
                </div>
            </div>

            <!-- Frise -->
            <ol v-if="order.status !== 'cancelled'" class="grid grid-cols-3 gap-1 rounded-2xl border border-border bg-card p-4">
                <li v-for="(step, index) in steps" :key="step.label" class="relative flex flex-col items-center text-center">
                    <span v-if="index > 0" :class="['absolute right-1/2 top-3.5 h-0.5 w-full -translate-y-1/2', step.done ? 'bg-primary' : 'bg-border']" />
                    <span :class="['relative z-10 flex h-7 w-7 items-center justify-center rounded-full border-2 text-xs font-bold', step.done ? 'border-primary bg-primary text-primary-foreground' : 'border-border bg-card text-muted-foreground']">
                        <Check v-if="step.done" class="h-4 w-4" />
                        <template v-else>{{ index + 1 }}</template>
                    </span>
                    <span :class="['mt-1.5 text-xs font-medium', step.done ? 'text-foreground' : 'text-muted-foreground']">{{ step.label }}</span>
                </li>
            </ol>

            <!-- Remboursement -->
            <section v-if="order.refund" :class="['flex gap-3 rounded-2xl border p-4 text-sm', order.refund.status === 'pending' ? 'border-red-300 bg-red-50 dark:border-red-800 dark:bg-red-500/10' : 'border-border bg-card']">
                <AlertTriangle class="mt-0.5 h-5 w-5 shrink-0 text-destructive" />
                <div>
                    <p class="font-semibold">
                        {{ order.refund.status === 'pending' ? 'Le client demande un remboursement' : order.refund.status === 'refunded' ? 'Client remboursé — commande annulée' : 'Demande de remboursement refusée' }}
                    </p>
                    <p v-if="order.refund.reason" class="text-muted-foreground">« {{ order.refund.reason }} »</p>
                    <p v-if="order.refund.status === 'pending'" class="mt-1 text-muted-foreground">
                        L'administration examine la demande. Si vous avez livré, ajoutez la photo ci-dessous sans attendre.
                    </p>
                </div>
            </section>

            <!-- Action principale : la photo -->
            <section v-if="order.status === 'delivered'" class="flex gap-3 rounded-2xl border border-emerald-300 bg-emerald-50 p-4 dark:border-emerald-800 dark:bg-emerald-500/10">
                <CheckCircle2 class="mt-0.5 h-5 w-5 shrink-0 text-emerald-600" />
                <div class="text-sm">
                    <p class="font-semibold">{{ order.auto_confirmed ? 'Commande clôturée automatiquement' : 'Réception confirmée par le client' }}</p>
                    <p class="text-muted-foreground">{{ datetime(order.client_confirmed_at) }} — {{ money(order.earnings) }} versés sur votre solde.</p>
                    <Link :href="route('backoffice.supplier.wallet.index')" class="mt-1 inline-block font-medium text-primary hover:underline">Voir mon portefeuille</Link>
                </div>
            </section>

            <section v-else-if="order.status === 'cancelled'" class="flex gap-3 rounded-2xl border border-border bg-card p-4 text-sm">
                <XCircle class="h-5 w-5 shrink-0 text-destructive" />
                <p>Commande annulée.</p>
            </section>

            <section v-else-if="inProgress" class="overflow-hidden rounded-2xl border-2 border-primary bg-card">
                <div class="p-4 sm:p-5">
                    <h2 class="flex items-center gap-2 font-bold">
                        <Camera class="h-5 w-5 text-primary" />
                        {{ order.has_proof ? 'Photo envoyée au client' : isPickup ? 'Photo de la remise au client' : 'Photo de la livraison' }}
                    </h2>
                    <p class="mt-1 text-sm text-muted-foreground">
                        <template v-if="order.has_proof">
                            Le client doit maintenant confirmer la réception. Sans réponse, la commande sera clôturée et vous serez payé {{ relative(order.auto_confirm_at) }}.
                        </template>
                        <template v-else>
                            Prenez une photo du colis remis au client : c'est votre preuve, et elle débloque votre paiement.
                        </template>
                    </p>
                </div>

                <img v-if="preview || order.proof_url" :src="preview || order.proof_url" alt="Photo de livraison" class="max-h-80 w-full bg-muted object-cover" />

                <div class="space-y-2 p-4 sm:p-5">
                    <input ref="fileInput" type="file" accept="image/*" capture="environment" class="hidden" @change="pick" />
                    <p v-if="form.errors.proof" class="text-sm text-destructive">{{ form.errors.proof }}</p>

                    <template v-if="form.proof">
                        <Button class="h-12 w-full text-base font-bold" :disabled="form.processing" @click="upload">
                            <Check class="mr-2 h-5 w-5" /> {{ form.processing ? 'Envoi…' : 'Valider cette photo' }}
                        </Button>
                        <Button variant="outline" class="h-11 w-full" :disabled="form.processing" @click="cancelPick">Changer</Button>
                    </template>

                    <template v-else-if="!order.has_proof">
                        <Button class="h-12 w-full text-base font-bold" @click="fileInput?.click()">
                            <Camera class="mr-2 h-5 w-5" /> Prendre la photo
                        </Button>
                    </template>

                    <template v-else>
                        <a
                            v-if="contact.whatsapp_confirm_url"
                            :href="contact.whatsapp_confirm_url"
                            target="_blank"
                            rel="noopener noreferrer"
                            class="flex h-12 w-full items-center justify-center gap-2 rounded-xl bg-[#25D366] text-base font-bold text-white shadow-lg shadow-emerald-500/20 hover:bg-[#1ebe5b]"
                        >
                            <MessageCircle class="h-5 w-5" /> Demander au client de confirmer
                        </a>
                        <Button variant="outline" class="h-11 w-full" @click="fileInput?.click()">
                            <RefreshCw class="mr-2 h-4 w-4" /> Remplacer la photo
                        </Button>
                    </template>
                </div>
            </section>

            <!-- Client -->
            <section class="rounded-2xl border border-border bg-card p-4 sm:p-5">
                <div class="flex items-start justify-between gap-3">
                    <div class="min-w-0">
                        <p class="font-semibold">{{ order.customer_name }}</p>
                        <p class="text-sm text-muted-foreground">{{ order.customer_phone }}</p>
                    </div>
                    <span class="inline-flex shrink-0 items-center gap-1 rounded-full bg-muted px-2.5 py-1 text-xs font-medium">
                        <component :is="isPickup ? Store : Truck" class="h-3.5 w-3.5" />
                        {{ isPickup ? 'Retrait en boutique' : 'À livrer' }}
                    </span>
                </div>
                <p v-if="!isPickup" class="mt-2 flex items-start gap-1.5 text-sm">
                    <MapPin class="mt-0.5 h-4 w-4 shrink-0 text-primary" /> {{ order.delivery_address }}
                </p>
                <div class="mt-3 grid grid-cols-2 gap-2">
                    <a :href="contact.call_url" class="flex h-11 items-center justify-center gap-2 rounded-xl border border-border text-sm font-medium hover:bg-muted">
                        <Phone class="h-4 w-4 text-primary" /> Appeler
                    </a>
                    <a
                        v-if="contact.whatsapp_url"
                        :href="contact.whatsapp_url"
                        target="_blank"
                        rel="noopener noreferrer"
                        class="flex h-11 items-center justify-center gap-2 rounded-xl border border-border text-sm font-medium hover:bg-muted"
                    >
                        <MessageCircle class="h-4 w-4 text-emerald-600" /> WhatsApp
                    </a>
                </div>
            </section>

            <!-- Encaissement -->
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
                    <div v-if="!isPickup" class="flex justify-between">
                        <dt class="text-muted-foreground">Livraison</dt>
                        <dd>{{ money(order.delivery_fee) }}</dd>
                    </div>
                    <div class="flex justify-between border-t border-border pt-2 font-semibold">
                        <dt>{{ order.status === 'delivered' ? 'Versé sur votre solde' : 'Versé après confirmation' }}</dt>
                        <dd class="text-primary">{{ money(order.earnings) }}</dd>
                    </div>
                    <div v-if="isCod" class="flex items-center justify-between rounded-lg bg-amber-50 px-3 py-2 font-semibold text-amber-900 dark:bg-amber-500/10 dark:text-amber-100">
                        <dt class="flex items-center gap-1.5"><Banknote class="h-4 w-4" /> À encaisser en main propre</dt>
                        <dd>{{ money(order.cash_due) }}</dd>
                    </div>
                </dl>
                <p v-if="inProgress && !order.has_proof" class="mt-3 flex items-start gap-1.5 text-xs text-muted-foreground">
                    <Clock class="mt-0.5 h-3.5 w-3.5 shrink-0" />
                    Sans livraison confirmée 7 jours après le paiement, le client peut demander un remboursement.
                </p>
            </section>
        </div>
    </SupplierLayout>
</template>
