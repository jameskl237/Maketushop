<script setup>
import AuthenticatedLayout from '@/Layouts/AuthenticatedLayout.vue';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Head, Link, router, usePage } from '@inertiajs/vue3';
import {
    CheckCircle,
    ChevronRight,
    FileText,
    Heart,
    Package,
    ShoppingBag,
    Sparkles,
    Star,
    Store,
    User as UserIcon,
} from 'lucide-vue-next';
import { computed, ref } from 'vue';
import { TONE_CLASSES, clientStage } from '@/lib/orders';
import { useI18n } from 'vue-i18n';

const props = defineProps({
    orders: { type: Array, default: () => [] },
    favorites: { type: Array, default: () => [] },
    quoteRequests: { type: Array, default: () => [] },
});

const page = usePage();
const user = computed(() => page.props.auth.user);
const { t, locale } = useI18n();

const tabs = computed(() => [
    { key: 'orders', label: t('dashboard.client.orders'), icon: ShoppingBag },
    { key: 'favorites', label: t('dashboard.client.favorites'), icon: Heart },
    { key: 'quotes', label: t('dashboard.client.quotes'), icon: FileText },
    { key: 'profile', label: t('profile.title'), icon: UserIcon },
]);
const activeTab = ref('orders');

const formatDate = (dateString) =>
    new Date(dateString).toLocaleDateString(locale.value === 'en' ? 'en-US' : 'fr-FR', { year: 'numeric', month: 'long', day: 'numeric' });

const formatPrice = (price) =>
    new Intl.NumberFormat('fr-FR', { style: 'currency', currency: 'XAF', maximumFractionDigits: 0 }).format(price ?? 0);

const statusBadgeClass = (status) =>
    status === 'delivered'
        ? 'bg-green-500/10 text-green-600 border-green-500/20'
        : 'bg-amber-500/10 text-amber-600 border-amber-500/20';

const markAsDelivered = (order) => {
    router.patch(route('orders.delivered', { order: order.id }), {}, { preserveScroll: true });
};

const favoriteLink = (fav) =>
    fav.type === 'service'
        ? route('services.show', { service: fav.id })
        : route('products.show', { product: fav.id });
</script>

<template>
    <Head :title="$t('dashboard.client.title')" />

    <AuthenticatedLayout>
        <template #header>
            <div class="flex items-center justify-between">
                <div>
                    <h2 class="text-2xl font-bold tracking-tight text-foreground">{{ $t('dashboard.client.title') }}</h2>
                    <p class="text-muted-foreground">{{ $t('dashboard.client.subtitle', { name: user.name }) }}</p>
                </div>
                <Link :href="route('products.index')" class="hidden sm:block">
                    <Button>
                        <ShoppingBag class="mr-2 h-4 w-4" />
                        {{ $t('dashboard.client.shopButton') }}
                    </Button>
                </Link>
            </div>
        </template>

        <div class="py-6">
            <div class="mx-auto max-w-5xl space-y-6 px-4 sm:px-6 lg:px-8">
                <!-- Stats -->
                <div class="grid grid-cols-3 gap-2 sm:gap-3">
                    <div class="rounded-2xl border border-border bg-primary/5 p-3 sm:p-4">
                        <ShoppingBag class="h-5 w-5 text-primary" />
                        <p class="mt-2 text-xl font-extrabold sm:text-2xl">{{ orders.length }}</p>
                        <p class="truncate text-[11px] text-muted-foreground">{{ $t('dashboard.client.orders') }}</p>
                    </div>
                    <div class="rounded-2xl border border-border bg-orange/5 p-3 sm:p-4">
                        <Heart class="h-5 w-5 text-orange" />
                        <p class="mt-2 text-xl font-extrabold sm:text-2xl">{{ favorites.length }}</p>
                        <p class="truncate text-[11px] text-muted-foreground">{{ $t('dashboard.client.favorites') }}</p>
                    </div>
                    <div class="rounded-2xl border border-border bg-primary/5 p-3 sm:p-4">
                        <FileText class="h-5 w-5 text-primary" />
                        <p class="mt-2 text-xl font-extrabold sm:text-2xl">{{ quoteRequests.length }}</p>
                        <p class="truncate text-[11px] text-muted-foreground">{{ $t('dashboard.client.quotes') }}</p>
                    </div>
                </div>

                <!-- Tabs -->
                <div class="flex gap-1 overflow-x-auto rounded-2xl border border-border bg-card p-1">
                    <button
                        v-for="tab in tabs"
                        :key="tab.key"
                        type="button"
                        class="flex flex-1 items-center justify-center gap-1.5 whitespace-nowrap rounded-xl px-3 py-2 text-[12px] font-semibold transition-colors"
                        :class="activeTab === tab.key ? 'bg-primary text-white' : 'text-muted-foreground hover:bg-accent'"
                        @click="activeTab = tab.key"
                    >
                        <component :is="tab.icon" class="h-4 w-4" />
                        {{ tab.label }}
                    </button>
                </div>

                <!-- Onglet Commandes -->
                <div v-if="activeTab === 'orders'" class="space-y-3">
                    <div v-if="orders.length === 0" class="rounded-2xl border-2 border-dashed border-border py-12 text-center">
                        <ShoppingBag class="mx-auto mb-3 h-10 w-10 text-muted-foreground opacity-20" />
                        <p class="text-muted-foreground">{{ $t('dashboard.client.noOrders') }}</p>
                        <Link :href="route('products.index')" class="mt-3 inline-block">
                            <Button variant="outline">{{ $t('dashboard.client.discoverShop') }}</Button>
                        </Link>
                    </div>
                    <div
                        v-for="order in orders"
                        :key="order.id"
                        class="overflow-hidden rounded-2xl border border-border bg-card"
                    >
                        <Link :href="route('orders.track', order.id)" class="flex items-center gap-3 p-3 transition hover:bg-muted/40">
                            <img :src="order.cover || '/images/Maketu1.png'" alt="" class="h-16 w-16 shrink-0 rounded-xl object-cover" />
                            <div class="min-w-0 flex-1">
                                <p class="truncate text-sm font-bold text-foreground">
                                    {{ order.first_item ?? order.order_number }}<span v-if="order.total_products > 1" class="font-normal text-muted-foreground"> + {{ order.total_products - 1 }}</span>
                                </p>
                                <p class="flex items-center gap-1 truncate text-[12px] text-muted-foreground">
                                    <Store class="h-3 w-3 shrink-0" /> {{ order.shop_name ?? '—' }} · {{ formatDate(order.created_at) }}
                                </p>
                                <div class="mt-1.5 flex flex-wrap items-center gap-2">
                                    <span :class="['rounded-full px-2 py-0.5 text-[11px] font-semibold', TONE_CLASSES[clientStage(order).tone]]">
                                        {{ clientStage(order).label }}
                                    </span>
                                    <span class="text-sm font-bold">{{ formatPrice(order.subtotal + order.delivery_fee) }}</span>
                                </div>
                            </div>
                            <ChevronRight class="h-5 w-5 shrink-0 text-muted-foreground" />
                        </Link>

                        <!-- Action attendue du client -->
                        <div v-if="order.can_confirm" class="flex items-center gap-2 border-t border-border bg-primary/5 px-3 py-2.5">
                            <p class="flex-1 text-[12px] text-muted-foreground">La boutique a déposé la photo de livraison.</p>
                            <Button size="sm" @click="markAsDelivered(order)">
                                <CheckCircle class="mr-1 h-4 w-4" /> Reçue
                            </Button>
                        </div>
                        <Link
                            v-else-if="clientStage(order).action"
                            :href="route('orders.track', order.id)"
                            class="flex items-center justify-between border-t border-border bg-amber-50 px-3 py-2.5 text-[12px] font-semibold text-amber-900 dark:bg-amber-500/10 dark:text-amber-100"
                        >
                            {{ clientStage(order).label }} <ChevronRight class="h-4 w-4" />
                        </Link>

                        <!-- Commande livrée : inviter à noter les produits -->
                        <div v-if="order.status === 'delivered' && order.products?.length" class="border-t border-border p-3">
                            <p class="mb-2 text-[11px] font-semibold text-muted-foreground">{{ $t('dashboard.client.reviewPrompt') }}</p>
                            <div class="flex flex-wrap gap-2">
                                <Link
                                    v-for="product in order.products"
                                    :key="product.id"
                                    :href="route('products.show', { product: product.id })"
                                    class="inline-flex items-center gap-1 rounded-full border border-border px-3 py-1.5 text-[11px] font-medium text-foreground transition-colors hover:border-primary hover:text-primary"
                                >
                                    <Star class="h-3 w-3 text-amber-400" />
                                    {{ product.name }}
                                </Link>
                            </div>
                        </div>
                    </div>
                    <Link v-if="orders.length" :href="route('orders.index')" class="block text-center text-sm font-medium text-primary hover:underline">
                        Voir tous mes achats
                    </Link>
                </div>

                <!-- Onglet Favoris -->
                <div v-else-if="activeTab === 'favorites'" class="space-y-3">
                    <div v-if="favorites.length === 0" class="rounded-2xl border-2 border-dashed border-border py-12 text-center">
                        <Heart class="mx-auto mb-3 h-10 w-10 text-muted-foreground opacity-20" />
                        <p class="text-muted-foreground">{{ $t('dashboard.client.noFavorites') }}</p>
                    </div>
                    <div class="grid grid-cols-2 gap-3 sm:grid-cols-3">
                        <Link
                            v-for="fav in favorites"
                            :key="`${fav.type}-${fav.id}`"
                            :href="favoriteLink(fav)"
                            class="overflow-hidden rounded-2xl border border-border bg-card transition-transform active:scale-95"
                        >
                            <div class="flex aspect-square items-center justify-center overflow-hidden bg-muted">
                                <img v-if="fav.image" :src="fav.image" :alt="fav.name" class="h-full w-full object-cover" loading="lazy" />
                                <component :is="fav.type === 'service' ? Sparkles : Package" v-else class="h-8 w-8 text-primary/30" />
                            </div>
                            <div class="space-y-1 p-2.5">
                                <Badge v-if="fav.type === 'service'" class="bg-orange/90 text-[9px] text-white">
                                    <Sparkles class="mr-0.5 h-2.5 w-2.5" /> {{ $t('dashboard.client.serviceBadge') }}
                                </Badge>
                                <p class="line-clamp-1 text-[12px] font-bold text-foreground">{{ fav.name }}</p>
                                <p class="text-[11px] text-muted-foreground">{{ fav.shop }}</p>
                                <p class="text-[12px] font-extrabold text-primary">
                                    {{ fav.price == null ? $t('dashboard.client.onQuote') : formatPrice(fav.price) }}
                                </p>
                            </div>
                        </Link>
                    </div>
                </div>

                <!-- Onglet Devis -->
                <div v-else-if="activeTab === 'quotes'" class="space-y-3">
                    <div v-if="quoteRequests.length === 0" class="rounded-2xl border-2 border-dashed border-border py-12 text-center">
                        <FileText class="mx-auto mb-3 h-10 w-10 text-muted-foreground opacity-20" />
                        <p class="text-muted-foreground">{{ $t('dashboard.client.noQuoteRequests') }}</p>
                    </div>
                    <div
                        v-for="quote in quoteRequests"
                        :key="quote.id"
                        class="rounded-2xl border border-border p-4"
                    >
                        <div class="flex items-start justify-between gap-3">
                            <div class="min-w-0">
                                <Link :href="route('services.show', { service: quote.service_id })" class="font-semibold text-foreground hover:text-primary">
                                    {{ quote.service_title || $t('dashboard.client.serviceBadge') }}
                                </Link>
                                <p v-if="quote.budget" class="mt-1 text-[12px] text-muted-foreground">{{ $t('dashboard.client.budgetLabel', { budget: quote.budget }) }}</p>
                                <p v-if="quote.message" class="mt-1 line-clamp-2 text-[12px] text-muted-foreground">{{ quote.message }}</p>
                            </div>
                            <Badge variant="outline" :class="quote.status === 'traite' ? statusBadgeClass('delivered') : statusBadgeClass('pending')">
                                {{ quote.status === 'traite' ? $t('dashboard.client.quoteTreated') : $t('dashboard.client.pending') }}
                            </Badge>
                        </div>
                        <p class="mt-2 text-[11px] text-muted-foreground">{{ formatDate(quote.created_at) }}</p>
                    </div>
                </div>

                <!-- Onglet Profil -->
                <div v-else-if="activeTab === 'profile'" class="space-y-3">
                    <div class="rounded-2xl border border-border p-5">
                        <div class="flex items-center gap-4">
                            <div class="flex h-14 w-14 items-center justify-center rounded-2xl bg-primary/15 text-xl font-bold text-primary">
                                {{ user.name?.charAt(0) }}
                            </div>
                            <div class="min-w-0">
                                <p class="truncate font-bold text-foreground">{{ user.name }}</p>
                                <p class="truncate text-[12px] text-muted-foreground">{{ user.email }}</p>
                                <p v-if="user.phone" class="text-[12px] text-muted-foreground">{{ user.phone }}</p>
                            </div>
                        </div>
                        <Link :href="route('profile.edit')" class="mt-4 block">
                            <Button variant="outline" class="w-full">{{ $t('dashboard.client.editProfile') }}</Button>
                        </Link>
                    </div>
                </div>
            </div>
        </div>
    </AuthenticatedLayout>
</template>
