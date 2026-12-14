<script setup>
import StoreFooter from '@/components/shop/StoreFooter.vue';
import ProductsNavbar from '@/components/products/layout/ProductsNavbar.vue';
import { Button } from '@/components/ui/button';
import { useCartStore } from '@/stores/cart';
import { Head, Link, router, usePage } from '@inertiajs/vue3';
import {
    AlertTriangle,
    ArrowLeft,
    Banknote,
    Check,
    Loader2,
    Lock,
    MapPin,
    Minus,
    Phone,
    Plus,
    ShieldCheck,
    Store,
    Truck,
    User,
} from 'lucide-vue-next';
import { computed, onMounted, ref, watch } from 'vue';

/**
 * Commande sur la plateforme, une boutique à la fois, sur une seule page :
 *   1. livraison ou retrait en boutique ;
 *   2. coordonnées ;
 *   3. tout payer maintenant, ou payer à la livraison (frais de livraison en ligne) ;
 * le montant en ligne reçoit les frais de service (4 %), calculés comme côté serveur.
 */
const props = defineProps({
    context: { type: String, required: true },
    shop: { type: Object, required: true },
    product: { type: Object, default: null },
    checkout: { type: Object, required: true },
});

const page = usePage();
const cartStore = useCartStore();
const authUser = computed(() => page.props.auth?.user);

const isCart = computed(() => props.context === 'cart');
const quantity = ref(1);

onMounted(() => {
    if (isCart.value) cartStore.hydrateFromServer();
});

// Lignes commandées : le produit seul, ou les produits de cette boutique dans le panier.
const lines = computed(() => {
    if (!isCart.value) {
        return props.product
            ? [{ id: props.product.id, name: props.product.name, image: props.product.image, price: props.product.price, quantity: quantity.value }]
            : [];
    }

    return cartStore.items
        .filter((item) => (item.type ?? 'product') === 'product' && Number(item.shop?.id) === Number(props.shop.id))
        .map((item) => ({ id: item.id, name: item.name, image: item.image, price: Number(item.price) || 0, quantity: item.quantity }));
});

const form = ref({
    first_name: authUser.value?.name?.split(' ')[0] || '',
    last_name: authUser.value?.name?.split(' ').slice(1).join(' ') || '',
    phone_number: authUser.value?.phone || '',
    delivery_address: '',
    fulfillment: 'delivery',
    payment_mode: 'online',
});

const isDelivery = computed(() => form.value.fulfillment === 'delivery');

// Le paiement à la livraison n'existe qu'avec une livraison.
watch(isDelivery, (delivery) => {
    if (!delivery) form.value.payment_mode = 'online';
});

const feePercent = computed(() => Number(props.checkout.fee_percent) || 0);
const serviceFee = (base) => Math.round((base * feePercent.value) / 100);

const pricing = computed(() => {
    const subtotal = lines.value.reduce((sum, line) => sum + line.price * line.quantity, 0);
    const deliveryFee = isDelivery.value ? Math.max(0, Number(props.shop.delivery_fee) || 0) : 0;
    const cod = isDelivery.value && form.value.payment_mode === 'cod';
    const onlineBase = cod ? deliveryFee : subtotal + deliveryFee;
    const fee = serviceFee(onlineBase);

    return {
        subtotal,
        deliveryFee,
        fee,
        online: onlineBase + fee,
        cash: cod ? subtotal : 0,
        cod,
    };
});

const fcfa = (value) => `${new Intl.NumberFormat('fr-FR', { maximumFractionDigits: 0 }).format(Math.round(value || 0))} FCFA`;

const missing = computed(() => {
    const list = [];
    if (!form.value.first_name.trim()) list.push('prénom');
    if (!form.value.last_name.trim()) list.push('nom');
    if (!form.value.phone_number.trim()) list.push('téléphone');
    if (isDelivery.value && !form.value.delivery_address.trim()) list.push('adresse de livraison');
    return list;
});

const needsGateway = computed(() => pricing.value.online > 0);
const blocked = computed(() => !lines.value.length || (needsGateway.value && !props.checkout.online_available));
const canSubmit = computed(() => !missing.value.length && !blocked.value);

const errorMessages = computed(() => {
    const messages = Object.values(page.props.errors ?? {});
    const flashError = page.props.flash?.error;
    return flashError ? [flashError, ...messages] : messages;
});

const processing = ref(false);
const showMissing = ref(false);

const submit = () => {
    if (processing.value) return;
    if (!canSubmit.value) {
        showMissing.value = true;
        document.getElementById('checkout-details')?.scrollIntoView({ behavior: 'smooth', block: 'start' });
        return;
    }

    const payload = { ...form.value };
    if (!isDelivery.value) payload.delivery_address = null;

    const options = {
        preserveScroll: true,
        onStart: () => { processing.value = true; },
        onFinish: () => { processing.value = false; },
    };

    if (isCart.value) {
        router.post(route('checkout.cart'), {
            ...payload,
            shop_id: props.shop.id,
            items: lines.value.map((line) => ({ id: line.id, quantity: line.quantity })),
        }, {
            ...options,
            // Commande créée : ces articles quittent le panier local.
            onSuccess: (next) => {
                if (Object.keys(next.props.errors ?? {}).length || next.props.flash?.error) return;
                lines.value.forEach((line) => cartStore.removeItem(line.id));
            },
        });
        return;
    }

    router.post(route('checkout.product', { product: props.product.id }), { ...payload, quantity: quantity.value }, options);
};

const ctaLabel = computed(() => {
    if (pricing.value.online === 0) return 'Confirmer la commande';
    return `Payer ${fcfa(pricing.value.online)}`;
});

const backUrl = computed(() => (isCart.value ? route('cart.index') : route('products.buy', { product: props.product.id })));
</script>

<template>
    <Head title="Finaliser la commande" />

    <div class="min-h-screen bg-muted/30">
        <ProductsNavbar />

        <main class="mx-auto max-w-5xl px-4 pb-40 pt-4 sm:px-6 lg:px-8 lg:pb-12">
            <div class="mb-4 flex items-center gap-3">
                <Link :href="backUrl" class="inline-flex h-10 w-10 shrink-0 items-center justify-center rounded-full border border-border bg-card hover:bg-muted" aria-label="Retour">
                    <ArrowLeft class="h-4 w-4" />
                </Link>
                <div class="min-w-0">
                    <h1 class="text-xl font-bold leading-tight sm:text-2xl">Finaliser la commande</h1>
                    <p class="flex items-center gap-1.5 truncate text-sm text-muted-foreground">
                        <Store class="h-3.5 w-3.5 shrink-0" /> {{ shop.name }}
                    </p>
                </div>
            </div>

            <div v-if="errorMessages.length" class="mb-4 rounded-xl border border-destructive/40 bg-destructive/10 p-3 text-sm text-destructive" role="alert">
                <p v-for="(message, index) in errorMessages" :key="index">{{ message }}</p>
            </div>

            <div class="grid gap-5 lg:grid-cols-[1fr_360px] lg:items-start">
                <div class="space-y-5">
                    <!-- 1. Réception -->
                    <section class="rounded-2xl border border-border bg-card p-4 sm:p-5">
                        <h2 class="mb-3 flex items-center gap-2 font-semibold">
                            <span class="flex h-6 w-6 items-center justify-center rounded-full bg-primary text-xs font-bold text-primary-foreground">1</span>
                            Comment recevoir votre commande ?
                        </h2>
                        <div class="grid gap-3 sm:grid-cols-2">
                            <button
                                type="button"
                                :class="['relative flex items-start gap-3 rounded-xl border p-4 text-left transition', isDelivery ? 'border-primary bg-primary/5 ring-2 ring-primary/15' : 'border-border hover:border-primary/50']"
                                :aria-pressed="isDelivery"
                                @click="form.fulfillment = 'delivery'"
                            >
                                <Truck class="mt-0.5 h-5 w-5 shrink-0 text-primary" />
                                <span class="min-w-0">
                                    <span class="block font-semibold">Se faire livrer</span>
                                    <span class="block text-sm text-muted-foreground">
                                        {{ shop.delivery_fee > 0 ? `Frais de livraison : ${fcfa(shop.delivery_fee)}` : 'Livraison offerte par la boutique' }}
                                    </span>
                                </span>
                                <Check v-if="isDelivery" class="absolute right-3 top-3 h-4 w-4 text-primary" />
                            </button>
                            <button
                                type="button"
                                :class="['relative flex items-start gap-3 rounded-xl border p-4 text-left transition', !isDelivery ? 'border-primary bg-primary/5 ring-2 ring-primary/15' : 'border-border hover:border-primary/50']"
                                :aria-pressed="!isDelivery"
                                @click="form.fulfillment = 'pickup'"
                            >
                                <Store class="mt-0.5 h-5 w-5 shrink-0 text-primary" />
                                <span class="min-w-0">
                                    <span class="block font-semibold">Retrait en boutique</span>
                                    <span class="block text-sm text-muted-foreground">Gratuit · {{ shop.address || shop.city || 'adresse envoyée après paiement' }}</span>
                                </span>
                                <Check v-if="!isDelivery" class="absolute right-3 top-3 h-4 w-4 text-primary" />
                            </button>
                        </div>
                        <p v-if="!isDelivery" class="mt-3 flex items-start gap-2 text-xs text-muted-foreground">
                            <MapPin class="mt-0.5 h-3.5 w-3.5 shrink-0" />
                            Après le paiement, vous recevez la localisation de la boutique et vous la prévenez sur WhatsApp.
                        </p>
                    </section>

                    <!-- 2. Coordonnées -->
                    <section id="checkout-details" class="scroll-mt-20 rounded-2xl border border-border bg-card p-4 sm:p-5">
                        <h2 class="mb-3 flex items-center gap-2 font-semibold">
                            <span class="flex h-6 w-6 items-center justify-center rounded-full bg-primary text-xs font-bold text-primary-foreground">2</span>
                            Vos coordonnées
                        </h2>
                        <div class="grid gap-3 sm:grid-cols-2">
                            <label class="block space-y-1.5">
                                <span class="text-sm font-medium">Prénom</span>
                                <div class="relative">
                                    <User class="pointer-events-none absolute left-3 top-1/2 h-4 w-4 -translate-y-1/2 text-muted-foreground" />
                                    <input v-model="form.first_name" type="text" autocomplete="given-name" class="h-11 w-full rounded-lg border border-input bg-background pl-10 pr-3 text-base focus:border-primary focus:outline-none focus:ring-2 focus:ring-primary/20" />
                                </div>
                            </label>
                            <label class="block space-y-1.5">
                                <span class="text-sm font-medium">Nom</span>
                                <div class="relative">
                                    <User class="pointer-events-none absolute left-3 top-1/2 h-4 w-4 -translate-y-1/2 text-muted-foreground" />
                                    <input v-model="form.last_name" type="text" autocomplete="family-name" class="h-11 w-full rounded-lg border border-input bg-background pl-10 pr-3 text-base focus:border-primary focus:outline-none focus:ring-2 focus:ring-primary/20" />
                                </div>
                            </label>
                            <label class="block space-y-1.5 sm:col-span-2">
                                <span class="text-sm font-medium">Téléphone (WhatsApp)</span>
                                <div class="relative">
                                    <Phone class="pointer-events-none absolute left-3 top-1/2 h-4 w-4 -translate-y-1/2 text-muted-foreground" />
                                    <input v-model="form.phone_number" type="tel" inputmode="tel" autocomplete="tel-national" placeholder="6XXXXXXXX" class="h-11 w-full rounded-lg border border-input bg-background pl-10 pr-3 text-base tracking-wider focus:border-primary focus:outline-none focus:ring-2 focus:ring-primary/20" />
                                </div>
                            </label>
                            <label v-if="isDelivery" class="block space-y-1.5 sm:col-span-2">
                                <span class="text-sm font-medium">Adresse de livraison</span>
                                <div class="relative">
                                    <MapPin class="pointer-events-none absolute left-3 top-3 h-4 w-4 text-muted-foreground" />
                                    <textarea v-model="form.delivery_address" rows="2" autocomplete="street-address" placeholder="Quartier, repère, ville (ex. : Bastos, face pharmacie, Yaoundé)" class="w-full resize-none rounded-lg border border-input bg-background py-2.5 pl-10 pr-3 text-base focus:border-primary focus:outline-none focus:ring-2 focus:ring-primary/20" />
                                </div>
                            </label>
                        </div>
                        <p v-if="showMissing && missing.length" class="mt-3 text-sm text-destructive">
                            À compléter : {{ missing.join(', ') }}.
                        </p>
                    </section>

                    <!-- 3. Quand payer -->
                    <section v-if="isDelivery" class="rounded-2xl border border-border bg-card p-4 sm:p-5">
                        <h2 class="mb-3 flex items-center gap-2 font-semibold">
                            <span class="flex h-6 w-6 items-center justify-center rounded-full bg-primary text-xs font-bold text-primary-foreground">3</span>
                            Quand payer ?
                        </h2>
                        <div class="space-y-3">
                            <button
                                type="button"
                                :class="['relative flex w-full items-start gap-3 rounded-xl border p-4 text-left transition', form.payment_mode === 'online' ? 'border-primary bg-primary/5 ring-2 ring-primary/15' : 'border-border hover:border-primary/50']"
                                @click="form.payment_mode = 'online'"
                            >
                                <Lock class="mt-0.5 h-5 w-5 shrink-0 text-primary" />
                                <span class="min-w-0 flex-1">
                                    <span class="block font-semibold">Tout payer maintenant</span>
                                    <span class="block text-sm text-muted-foreground">Mobile Money. Rien à payer au livreur.</span>
                                </span>
                                <Check v-if="form.payment_mode === 'online'" class="absolute right-3 top-3 h-4 w-4 text-primary" />
                            </button>
                            <button
                                type="button"
                                :class="['relative flex w-full items-start gap-3 rounded-xl border p-4 text-left transition', form.payment_mode === 'cod' ? 'border-primary bg-primary/5 ring-2 ring-primary/15' : 'border-border hover:border-primary/50']"
                                @click="form.payment_mode = 'cod'"
                            >
                                <Banknote class="mt-0.5 h-5 w-5 shrink-0 text-primary" />
                                <span class="min-w-0 flex-1">
                                    <span class="block font-semibold">Payer à la livraison</span>
                                    <span class="block text-sm text-muted-foreground">
                                        Seuls les frais de livraison se paient en ligne. Les articles se règlent en main propre.
                                    </span>
                                </span>
                                <Check v-if="form.payment_mode === 'cod'" class="absolute right-3 top-3 h-4 w-4 text-primary" />
                            </button>
                        </div>
                    </section>

                    <div class="flex gap-3 rounded-2xl border border-primary/20 bg-primary/5 p-4 text-sm">
                        <ShieldCheck class="mt-0.5 h-5 w-5 shrink-0 text-primary" />
                        <div class="space-y-1 text-muted-foreground">
                            <p class="font-semibold text-foreground">Achat protégé par MaketuShop</p>
                            <p>
                                La boutique n'est payée qu'après votre confirmation de réception. Sans réception
                                {{ checkout.refund_after_days }} jours après le paiement, vous pouvez demander un remboursement
                                (hors frais de service de {{ feePercent }} %).
                            </p>
                        </div>
                    </div>
                </div>

                <!-- Récapitulatif -->
                <aside class="lg:sticky lg:top-20">
                    <div class="rounded-2xl border border-border bg-card p-4 sm:p-5">
                        <h2 class="mb-3 font-semibold">Récapitulatif</h2>

                        <p v-if="!lines.length" class="rounded-lg border border-dashed border-border p-4 text-sm text-muted-foreground">
                            Aucun article de cette boutique dans votre panier.
                        </p>

                        <ul v-else class="space-y-3">
                            <li v-for="line in lines" :key="line.id" class="flex items-center gap-3">
                                <img :src="line.image || '/images/Maketu1.png'" :alt="line.name" class="h-14 w-14 shrink-0 rounded-lg object-cover" />
                                <div class="min-w-0 flex-1">
                                    <p class="line-clamp-2 text-sm font-medium leading-snug">{{ line.name }}</p>
                                    <p class="text-xs text-muted-foreground">{{ fcfa(line.price) }}<span v-if="isCart"> × {{ line.quantity }}</span></p>
                                </div>
                                <div v-if="!isCart" class="flex items-center rounded-full border border-border">
                                    <button type="button" class="flex h-8 w-8 items-center justify-center disabled:opacity-40" :disabled="quantity <= 1" aria-label="Diminuer" @click="quantity--">
                                        <Minus class="h-3.5 w-3.5" />
                                    </button>
                                    <span class="w-6 text-center text-sm font-semibold">{{ quantity }}</span>
                                    <button type="button" class="flex h-8 w-8 items-center justify-center disabled:opacity-40" :disabled="quantity >= 99" aria-label="Augmenter" @click="quantity++">
                                        <Plus class="h-3.5 w-3.5" />
                                    </button>
                                </div>
                                <span v-else class="text-sm font-semibold">{{ fcfa(line.price * line.quantity) }}</span>
                            </li>
                        </ul>

                        <dl class="mt-4 space-y-2 border-t border-border pt-4 text-sm">
                            <div class="flex justify-between">
                                <dt class="text-muted-foreground">Articles</dt>
                                <dd>{{ fcfa(pricing.subtotal) }}</dd>
                            </div>
                            <div v-if="isDelivery" class="flex justify-between">
                                <dt class="text-muted-foreground">Livraison</dt>
                                <dd>{{ pricing.deliveryFee > 0 ? fcfa(pricing.deliveryFee) : 'Offerte' }}</dd>
                            </div>
                            <div class="flex justify-between">
                                <dt class="text-muted-foreground">Frais de service ({{ feePercent }} %)</dt>
                                <dd>{{ fcfa(pricing.fee) }}</dd>
                            </div>
                            <div class="flex items-baseline justify-between border-t border-border pt-3">
                                <dt class="font-semibold">À payer maintenant</dt>
                                <dd class="text-xl font-black text-primary">{{ fcfa(pricing.online) }}</dd>
                            </div>
                            <div v-if="pricing.cod" class="flex items-baseline justify-between rounded-lg bg-amber-50 px-3 py-2 text-amber-900 dark:bg-amber-500/10 dark:text-amber-200">
                                <dt class="font-medium">À la livraison (espèces)</dt>
                                <dd class="font-bold">{{ fcfa(pricing.cash) }}</dd>
                            </div>
                        </dl>

                        <p v-if="needsGateway && !checkout.online_available" class="mt-4 flex items-start gap-2 rounded-lg bg-amber-50 p-3 text-xs text-amber-900 dark:bg-amber-500/10 dark:text-amber-200">
                            <AlertTriangle class="mt-0.5 h-4 w-4 shrink-0" />
                            Le paiement en ligne est momentanément indisponible. Réessayez plus tard.
                        </p>

                        <Button class="mt-4 hidden h-12 w-full text-base font-bold lg:flex" :disabled="processing || blocked" @click="submit">
                            <Loader2 v-if="processing" class="mr-2 h-4 w-4 animate-spin" />
                            <Lock v-else class="mr-2 h-4 w-4" />
                            {{ processing ? 'Redirection…' : ctaLabel }}
                        </Button>
                        <div class="mt-3 hidden items-center justify-center gap-3 opacity-70 lg:flex">
                            <img src="/images/payments/mtn-momo.svg" class="h-6" alt="MTN Mobile Money" />
                            <img src="/images/payments/orange-money.svg" class="h-6" alt="Orange Money" />
                        </div>
                    </div>
                </aside>
            </div>
        </main>

        <!-- Barre de paiement fixe (mobile) -->
        <div class="fixed inset-x-0 bottom-0 z-40 border-t border-border bg-card/95 px-4 pb-[calc(env(safe-area-inset-bottom)+0.75rem)] pt-3 shadow-[0_-4px_20px_rgba(0,0,0,0.08)] backdrop-blur lg:hidden">
            <div class="mx-auto flex max-w-5xl items-center gap-3">
                <div class="min-w-0 flex-1">
                    <p class="text-xs text-muted-foreground">{{ pricing.cod ? `+ ${fcfa(pricing.cash)} à la livraison` : 'Total à payer' }}</p>
                    <p class="truncate text-lg font-black text-primary">{{ fcfa(pricing.online) }}</p>
                </div>
                <Button class="h-12 shrink-0 px-6 text-base font-bold" :disabled="processing || blocked" @click="submit">
                    <Loader2 v-if="processing" class="mr-2 h-4 w-4 animate-spin" />
                    {{ processing ? 'Patientez…' : pricing.online === 0 ? 'Confirmer' : 'Payer' }}
                </Button>
            </div>
        </div>

        <StoreFooter />
    </div>
</template>
