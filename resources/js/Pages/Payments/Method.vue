<script setup>
import StoreFooter from '@/components/shop/StoreFooter.vue';
import InputError from '@/components/InputError.vue';
import InputLabel from '@/components/InputLabel.vue';
import TextInput from '@/components/TextInput.vue';
import ProductsNavbar from '@/components/products/layout/ProductsNavbar.vue';
import { Button } from '@/components/ui/button';
import { Card, CardContent, CardHeader, CardTitle } from '@/components/ui/card';
import { useCartStore } from '@/stores/cart';
import { Head, Link, router, usePage } from '@inertiajs/vue3';
import { ArrowLeft, Check, CreditCard, Loader2, Lock, MapPin, User, Phone, ArrowRight, Banknote, Globe } from 'lucide-vue-next';
import { computed, onMounted, ref } from 'vue';
import { useI18n } from 'vue-i18n';

const props = defineProps({
    context: {
        type: String,
        required: true,
    },
    product: {
        type: Object,
        default: null,
    },
    methods: {
        type: Array,
        default: () => [],
    },
});

const { t } = useI18n();
const cartStore = useCartStore();
const page = usePage();
const authUser = computed(() => page.props.auth.user);

const currentStep = ref(1);
const selectedMethod = ref(null);

const form = ref({
    first_name: authUser.value?.name?.split(' ')[0] || '',
    last_name: authUser.value?.name?.split(' ').slice(1).join(' ') || '',
    delivery_address: '',
    phone_number: authUser.value?.phone || '',
});

const formatPrice = (value) =>
    new Intl.NumberFormat('fr-FR', {
        style: 'currency',
        currency: page.props.currency || 'XAF',
        maximumFractionDigits: 0,
    }).format(value);

onMounted(() => {
    // Le récapitulatif lit le panier local : on réaligne d'abord les lignes
    // dont le prix est inexploitable, sinon le total afficherait 0.
    if (props.context === 'cart') cartStore.hydrateFromServer();
});

const isCart = computed(() => props.context === 'cart');
const cartItems = computed(() => cartStore.items);
const cartTotal = computed(() => cartStore.totalAmount);
const cartItemsCount = computed(() => cartStore.itemsCount);
// Une ligne au prix non résolu fausserait le total affiché : on le signale
// plutôt que d'annoncer un montant erroné pendant la réhydratation.
const hasUnpricedItems = computed(() => cartStore.hasUnpricedItems);

const isFormValid = computed(() => {
    return form.value.first_name && form.value.last_name && form.value.delivery_address && form.value.phone_number;
});

const canSubmit = computed(() => {
    if (currentStep.value === 1) return isFormValid.value;
    if (currentStep.value === 2 && !selectedMethod.value) return false;
    return true;
});

const nextStep = () => {
    if (currentStep.value === 1 && isFormValid.value) {
        currentStep.value = 2;
        // Un seul mode proposé : inutile de le faire cliquer.
        if (!selectedMethod.value && props.methods.length === 1) {
            selectedMethod.value = props.methods[0];
        }
    }
};

const isOnline = computed(() => selectedMethod.value?.key === 'online');
const onlineOffered = computed(() => props.methods.some((m) => m.key === 'online'));

const prevStep = () => {
    if (currentStep.value === 2) {
        currentStep.value = 1;
    }
};

const methodIcon = (key) => {
    if (key === 'cod') return Banknote;
    return Globe;
};

const processing = ref(false);
const STEP_ONE_FIELDS = ['first_name', 'last_name', 'delivery_address', 'phone_number'];
// Erreurs de validation et message flash renvoyés par le checkout.
const errorMessages = computed(() => {
    const messages = Object.values(page.props.errors ?? {});
    const flashError = page.props.flash?.error;
    return flashError ? [flashError, ...messages] : messages;
});

const submitPayment = () => {
    if (processing.value || !canSubmit.value || currentStep.value !== 2) return;

    const payload = {
        payment_channel: selectedMethod.value.channel,
        ...form.value
    };

    if (isCart.value) {
        payload.items = cartItems.value.map((item) => ({
            id: item.id,
            quantity: item.quantity,
        }));
        router.post(route('checkout.cart'), payload, {
            ...visitOptions,
            // Commande enregistrée : le panier local ne doit plus la reproposer.
            onSuccess: (successPage) => {
                if (!Object.keys(successPage.props.errors ?? {}).length && !successPage.props.flash?.error) {
                    cartStore.clear();
                }
            },
        });
        return;
    }

    router.post(route('checkout.product', { product: props.product.id }), payload, visitOptions);
};

const visitOptions = {
    preserveScroll: true,
    onStart: () => { processing.value = true; },
    onFinish: () => { processing.value = false; },
    onError: (errors) => {
        // Une erreur sur nom / adresse / téléphone se corrige à l'étape 1.
        if (Object.keys(errors).some((key) => STEP_ONE_FIELDS.includes(key))) {
            currentStep.value = 1;
        }
    },
};
</script>

<template>
    <Head :title="t('payments.methodTitle')" />

    <div class="min-h-screen bg-background">
        <ProductsNavbar />

        <main class="mx-auto max-w-5xl space-y-6 px-4 py-6 sm:px-6 lg:px-8">
            <div v-if="errorMessages.length" class="rounded-lg border border-destructive/40 bg-destructive/10 p-3 text-sm text-destructive" role="alert">
                <p v-for="(message, index) in errorMessages" :key="index">{{ message }}</p>
            </div>
            <div class="flex items-center justify-between">
                <Link
                    v-if="currentStep === 1"
                    :href="isCart ? route('cart.index') : route('products.buy', { product: product.id })"
                    class="inline-flex items-center gap-2 text-sm text-muted-foreground underline-offset-4 hover:text-foreground hover:underline"
                >
                    <ArrowLeft class="h-4 w-4" />
                    {{ t('payments.back') }}
                </Link>
                <button
                    v-else
                    type="button"
                    @click="prevStep"
                    class="inline-flex items-center gap-2 text-sm text-muted-foreground underline-offset-4 hover:text-foreground hover:underline"
                >
                    <ArrowLeft class="h-4 w-4" />
                    {{ t('payments.previous') }}
                </button>

                <div class="flex items-center gap-4">
                    <div class="flex items-center gap-2">
                        <span :class="['flex h-6 w-6 items-center justify-center rounded-full text-xs font-bold', currentStep >= 1 ? 'bg-primary text-primary-foreground' : 'bg-muted text-muted-foreground']">1</span>
                        <span :class="['text-xs font-medium hidden sm:inline', currentStep >= 1 ? 'text-foreground' : 'text-muted-foreground']">{{ t('payments.step1') }}</span>
                    </div>
                    <div class="h-px w-8 bg-muted"></div>
                    <div class="flex items-center gap-2">
                        <span :class="['flex h-6 w-6 items-center justify-center rounded-full text-xs font-bold', currentStep === 2 ? 'bg-primary text-primary-foreground' : 'bg-muted text-muted-foreground']">2</span>
                        <span :class="['text-xs font-medium hidden sm:inline', currentStep === 2 ? 'text-foreground' : 'text-muted-foreground']">{{ t('payments.step2') }}</span>
                    </div>
                </div>
            </div>

            <div class="grid gap-6 lg:grid-cols-[1fr_340px]">
                <section class="space-y-6">
                    <div v-if="currentStep === 1" class="space-y-4">
                        <div>
                            <h1 class="text-2xl font-bold">{{ t('payments.deliveryInfo') }}</h1>
                            <p class="mt-1 text-sm text-muted-foreground">{{ t('payments.deliverySubtitle') }}</p>
                        </div>

                        <Card>
                            <CardContent class="pt-6">
                                <div class="grid gap-4 sm:grid-cols-2">
                                    <div class="space-y-2">
                                        <InputLabel for="first_name" :value="t('payments.firstName')" />
                                        <div class="relative">
                                            <User class="absolute left-3 top-3 h-4 w-4 text-muted-foreground" />
                                            <TextInput
                                                id="first_name"
                                                v-model="form.first_name"
                                                type="text"
                                                class="block w-full pl-10"
                                                required
                                                autocomplete="given-name"
                                            />
                                        </div>
                                    </div>

                                    <div class="space-y-2">
                                        <InputLabel for="last_name" :value="t('payments.lastName')" />
                                        <div class="relative">
                                            <User class="absolute left-3 top-3 h-4 w-4 text-muted-foreground" />
                                            <TextInput
                                                id="last_name"
                                                v-model="form.last_name"
                                                type="text"
                                                class="block w-full pl-10"
                                                required
                                                autocomplete="family-name"
                                            />
                                        </div>
                                    </div>

                                    <div class="space-y-2 sm:col-span-2">
                                        <InputLabel for="delivery_address" :value="t('payments.deliveryAddress')" />
                                        <div class="relative">
                                            <MapPin class="absolute left-3 top-3 h-4 w-4 text-muted-foreground" />
                                            <TextInput
                                                id="delivery_address"
                                                v-model="form.delivery_address"
                                                type="text"
                                                class="block w-full pl-10"
                                                required
                                                :placeholder="t('auth.exampleAddress')"
                                            />
                                        </div>
                                    </div>

                                    <div class="space-y-2 sm:col-span-2">
                                        <InputLabel for="phone_number" :value="t('payments.phoneNumber')" />
                                        <div class="relative">
                                            <Phone class="absolute left-3 top-3 h-4 w-4 text-muted-foreground" />
                                            <TextInput
                                                id="phone_number"
                                                v-model="form.phone_number"
                                                type="tel"
                                                inputmode="tel"
                                                autocomplete="tel-national"
                                                class="block w-full pl-10 text-base tracking-wider"
                                                required
                                                placeholder="6XXXXXXXX"
                                            />
                                        </div>
                                    </div>
                                </div>
                            </CardContent>
                        </Card>

                        <div class="flex justify-end">
                            <Button size="lg" :disabled="!isFormValid" @click="nextStep">
                                {{ t('payments.next') }}
                                <ArrowRight class="ml-2 h-4 w-4" />
                            </Button>
                        </div>
                    </div>

                    <div v-if="currentStep === 2" class="space-y-4">
                        <div>
                            <h1 class="text-2xl font-bold">{{ t('payments.methodTitle') }}</h1>
                            <p class="mt-1 text-sm text-muted-foreground">{{ t('payments.methodSubtitle') }}</p>
                        </div>

                        <div class="grid gap-4 sm:grid-cols-2">
                            <button
                                v-for="method in methods"
                                :key="method.key"
                                type="button"
                                :class="[
                                    'relative rounded-xl border bg-card p-5 text-left transition-all hover:border-primary/60 hover:shadow-md',
                                    selectedMethod?.key === method.key ? 'border-primary ring-2 ring-primary/10 shadow-sm' : 'border-border',
                                ]"
                                @click="selectedMethod = method"
                            >
                                <span
                                    v-if="selectedMethod?.key === method.key"
                                    class="absolute right-4 top-4 inline-flex h-6 w-6 items-center justify-center rounded-full bg-primary text-primary-foreground"
                                >
                                    <Check class="h-4 w-4" />
                                </span>
                                <div class="flex h-16 w-full items-center justify-center rounded-lg bg-muted/30 p-2">
                                    <img v-if="method.image" :src="method.image" :alt="method.name" class="h-full max-w-full object-contain" />
                                    <component v-else :is="methodIcon(method.key)" class="h-10 w-10 text-muted-foreground" />
                                </div>
                                <span class="mt-4 block text-lg font-bold">{{ method.name }}</span>
                                <span class="mt-1 block text-sm text-muted-foreground">{{ method.description }}</span>
                            </button>
                        </div>

                        <p v-if="!onlineOffered" class="text-sm text-muted-foreground">
                            {{ t('payments.onlineUnavailable') }}
                        </p>

                        <div
                            v-if="isOnline"
                            class="flex gap-3 rounded-xl border border-primary/30 bg-primary/5 p-4 text-sm"
                        >
                            <Lock class="mt-0.5 h-4 w-4 shrink-0 text-primary" />
                            <div class="space-y-1">
                                <p class="font-semibold">{{ t('payments.fapshiInfoTitle') }}</p>
                                <p class="text-muted-foreground">{{ t('payments.fapshiInfo') }}</p>
                            </div>
                        </div>
                        <div
                            v-else-if="selectedMethod?.key === 'cod'"
                            class="flex gap-3 rounded-xl border border-border bg-muted/30 p-4 text-sm text-muted-foreground"
                        >
                            <Banknote class="mt-0.5 h-4 w-4 shrink-0" />
                            <p>{{ t('payments.codInfo') }}</p>
                        </div>

                        <div class="flex justify-between pt-4">
                            <Button variant="outline" @click="prevStep">
                                {{ t('payments.previous') }}
                            </Button>
                        </div>
                    </div>
                </section>

                <aside class="space-y-6">
                    <Card class="sticky top-6">
                        <CardHeader class="pb-3">
                            <CardTitle class="flex items-center gap-2 text-base">
                                <CreditCard class="h-4 w-4 text-primary" />
                                {{ t('payments.summary') }}
                            </CardTitle>
                        </CardHeader>
                        <CardContent class="space-y-4">
                            <div v-if="isCart" class="space-y-3">
                                <div v-if="!cartItems.length" class="rounded-md border border-dashed border-border p-4 text-sm text-muted-foreground">
                                    {{ t('cartPage.empty') }}
                                </div>
                                <div v-else class="space-y-3">
                                    <div
                                        v-for="item in cartItems"
                                        :key="item.id"
                                        class="flex items-start justify-between gap-3 text-sm"
                                    >
                                        <span class="line-clamp-2 leading-relaxed">{{ item.name }} <span class="text-muted-foreground">x{{ item.quantity }}</span></span>
                                        <span class="font-semibold">{{ formatPrice((Number(item.price) || 0) * item.quantity) }}</span>
                                    </div>
                                </div>
                                <div class="border-t border-border pt-4">
                                    <div class="flex items-center justify-between">
                                        <span class="text-sm text-muted-foreground">{{ t('dashboard.client.items', { count: cartItemsCount }) }}</span>
                                        <span class="text-xl font-black text-primary">{{ formatPrice(cartTotal) }}</span>
                                    </div>
                                    <p v-if="hasUnpricedItems" class="mt-2 text-xs text-amber-600">
                                        Actualisation des prix en cours… Le montant débité sera celui du catalogue.
                                    </p>
                                </div>
                            </div>

                            <div v-else class="space-y-4">
                                <div class="flex items-start gap-3">
                                    <img :src="product.image || '/images/Maketu1.png'" alt="Produit" class="h-20 w-20 rounded-lg object-cover shadow-sm" />
                                    <div class="flex-1 min-w-0">
                                        <p class="font-bold truncate">{{ product.name }}</p>
                                        <p class="text-sm text-muted-foreground truncate">{{ product.shop_name }}</p>
                                        <div class="mt-1 font-bold text-primary">
                                            {{ formatPrice(product.price) }}
                                        </div>
                                    </div>
                                </div>
                            </div>

                            <div v-if="currentStep === 2" class="rounded-lg bg-muted/50 p-3 space-y-2 text-xs">
                                <div class="flex items-center gap-2 text-muted-foreground font-semibold uppercase tracking-wider">
                                    <MapPin class="h-3 w-3" />
                                    {{ t('payments.deliveryInfo') }}
                                </div>
                                <p class="font-medium">{{ form.first_name }} {{ form.last_name }}</p>
                                <p class="text-muted-foreground">{{ form.delivery_address }}</p>
                                <p class="text-muted-foreground">{{ form.phone_number }}</p>
                            </div>

                            <Button 
                                class="w-full h-12 text-base font-bold shadow-lg shadow-primary/20 transition-all hover:shadow-primary/30 active:scale-[0.98]" 
                                :disabled="processing || !canSubmit || (currentStep === 2 && !selectedMethod)" 
                                @click="currentStep === 1 ? nextStep() : submitPayment()"
                            >
                                <template v-if="currentStep === 1">
                                    {{ t('payments.next') }}
                                    <ArrowRight class="ml-2 h-4 w-4" />
                                </template>
                                <template v-else-if="processing && isOnline">
                                    <Loader2 class="mr-2 h-4 w-4 animate-spin" />
                                    {{ t('payments.redirecting') }}
                                </template>
                                <template v-else-if="selectedMethod?.key === 'cod'">
                                    <Banknote class="mr-2 h-4 w-4" />
                                    {{ t('payments.payCod') }}
                                </template>
                                <template v-else>
                                    <Lock class="mr-2 h-4 w-4" />
                                    {{ t('payments.payOnline') }}
                                </template>
                            </Button>

                            <p class="text-[11px] text-center text-muted-foreground px-2">
                                En cliquant sur continuer, vous acceptez nos conditions générales de vente et notre politique de confidentialité.
                            </p>
                        </CardContent>
                    </Card>

                    <div class="flex items-center justify-center gap-4 text-muted-foreground opacity-50 grayscale hover:grayscale-0 transition-all">
                         <img src="/images/payments/mtn-momo.svg" class="h-6" alt="MTN" />
                         <img src="/images/payments/orange-money.svg" class="h-6" alt="Orange" />
                    </div>
                </aside>
            </div>
        </main>
        <StoreFooter />
    </div>
</template>
