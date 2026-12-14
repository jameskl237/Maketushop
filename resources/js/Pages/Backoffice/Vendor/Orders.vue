<script setup>
import SupplierLayout from '@/Layouts/SupplierLayout.vue';
import Pagination from '@/Components/Pagination.vue';
import { Head, Link, router } from '@inertiajs/vue3';
import { Banknote, Camera, ChevronRight, Clock, PackageSearch, Store, Truck } from 'lucide-vue-next';
import { money, relative } from '@/lib/orders';

const props = defineProps({
    orders: Object,
    tab: String,
    tabs: Array,
});

const go = (key) =>
    router.get(route('backoffice.supplier.orders.index'), { tab: key }, { preserveState: true, preserveScroll: true, replace: true });

const EMPTY = {
    todo: 'Aucune commande à livrer. Les nouvelles commandes payées arrivent ici.',
    awaiting: 'Aucune commande en attente de confirmation du client.',
    delivered: 'Aucune commande livrée pour l\'instant.',
    cancelled: 'Aucune commande annulée.',
    all: 'Aucune commande pour l\'instant.',
};

const badge = (order) => {
    if (order.refund_pending) return { text: 'Remboursement demandé', cls: 'bg-red-100 text-red-800 dark:bg-red-500/15 dark:text-red-300' };
    if (order.status === 'delivered') return { text: 'Livrée · payée', cls: 'bg-emerald-100 text-emerald-800 dark:bg-emerald-500/15 dark:text-emerald-300' };
    if (order.status === 'cancelled') return { text: 'Annulée', cls: 'bg-muted text-muted-foreground' };
    if (order.has_proof) return { text: 'Attente du client', cls: 'bg-primary/10 text-primary' };
    return { text: 'Photo de livraison à ajouter', cls: 'bg-amber-100 text-amber-900 dark:bg-amber-500/15 dark:text-amber-200' };
};
</script>

<template>
    <Head title="Mes commandes" />

    <SupplierLayout active-route="backoffice.supplier.orders.index" :can-create-shop="false">
        <div class="mx-auto max-w-4xl space-y-4 p-4 sm:p-6">
            <h1 class="text-xl font-bold sm:text-2xl">Mes commandes</h1>

            <!-- Onglets défilants (mobile) -->
            <nav class="-mx-4 flex gap-2 overflow-x-auto px-4 pb-1 [scrollbar-width:none] sm:mx-0 sm:px-0">
                <button
                    v-for="item in tabs"
                    :key="item.key"
                    type="button"
                    :class="['flex shrink-0 items-center gap-1.5 rounded-full border px-3.5 py-2 text-sm font-medium transition', tab === item.key ? 'border-primary bg-primary text-primary-foreground' : 'border-border bg-card hover:bg-muted']"
                    @click="go(item.key)"
                >
                    {{ item.label }}
                    <span v-if="item.count" :class="['rounded-full px-1.5 text-xs', tab === item.key ? 'bg-white/25' : item.key === 'todo' ? 'bg-amber-500 text-white' : 'bg-muted']">{{ item.count }}</span>
                </button>
            </nav>

            <div v-if="!orders.data.length" class="rounded-2xl border border-dashed border-border bg-card p-10 text-center">
                <PackageSearch class="mx-auto h-10 w-10 text-muted-foreground" />
                <p class="mt-3 text-sm text-muted-foreground">{{ EMPTY[tab] }}</p>
            </div>

            <div v-else class="space-y-3">
                <Link
                    v-for="order in orders.data"
                    :key="order.id"
                    :href="route('backoffice.supplier.orders.show', order.id)"
                    class="block rounded-2xl border border-border bg-card p-3 transition hover:border-primary/50 hover:shadow-sm active:scale-[0.99]"
                >
                    <div class="flex items-center gap-3">
                        <img :src="order.cover || '/images/Maketu1.png'" alt="" class="h-16 w-16 shrink-0 rounded-xl object-cover" />
                        <div class="min-w-0 flex-1">
                            <p class="truncate text-sm font-semibold">
                                {{ order.first_item }}<span v-if="order.total_products > 1" class="font-normal text-muted-foreground"> · {{ order.total_products }} articles</span>
                            </p>
                            <p class="truncate text-xs text-muted-foreground">{{ order.customer_name }} · {{ order.order_number }}</p>
                            <div class="mt-1.5 flex flex-wrap items-center gap-1.5">
                                <span :class="['rounded-full px-2 py-0.5 text-[11px] font-semibold', badge(order).cls]">{{ badge(order).text }}</span>
                                <span class="inline-flex items-center gap-1 rounded-full bg-muted px-2 py-0.5 text-[11px] font-medium">
                                    <component :is="order.fulfillment === 'pickup' ? Store : Truck" class="h-3 w-3" />
                                    {{ order.fulfillment === 'pickup' ? 'Retrait' : 'Livraison' }}
                                </span>
                                <span v-if="order.payment_mode === 'cod'" class="inline-flex items-center gap-1 rounded-full bg-amber-50 px-2 py-0.5 text-[11px] font-medium text-amber-900 dark:bg-amber-500/10 dark:text-amber-200">
                                    <Banknote class="h-3 w-3" /> {{ money(order.cash_due) }} à encaisser
                                </span>
                            </div>
                        </div>
                        <div class="shrink-0 text-right">
                            <p class="text-sm font-bold">{{ money(order.earnings) }}</p>
                            <p class="text-[11px] text-muted-foreground">{{ order.payment_mode === 'cod' ? 'payé en ligne' : 'pour vous' }}</p>
                        </div>
                        <ChevronRight class="hidden h-5 w-5 shrink-0 text-muted-foreground sm:block" />
                    </div>
                    <p v-if="tab === 'todo' && order.paid_at" class="mt-2 flex items-center gap-1 border-t border-border pt-2 text-xs text-muted-foreground">
                        <Camera class="h-3.5 w-3.5" /> Payée {{ relative(order.paid_at) }} — ajoutez la photo après la {{ order.fulfillment === 'pickup' ? 'remise' : 'livraison' }}.
                    </p>
                    <p v-else-if="tab === 'awaiting' && order.proof_at" class="mt-2 flex items-center gap-1 border-t border-border pt-2 text-xs text-muted-foreground">
                        <Clock class="h-3.5 w-3.5" /> Photo envoyée {{ relative(order.proof_at) }}.
                    </p>
                </Link>

                <Pagination v-if="orders.links && orders.last_page > 1" :links="orders.links" class="mt-6" />
            </div>
        </div>
    </SupplierLayout>
</template>
