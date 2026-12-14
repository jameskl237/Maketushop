<script setup>
import AuthenticatedLayout from '@/Layouts/AuthenticatedLayout.vue';
import Pagination from '@/Components/Pagination.vue';
import { Head, Link } from '@inertiajs/vue3';
import { ChevronRight, PackageSearch, Store } from 'lucide-vue-next';
import { TONE_CLASSES, clientStage, date, money } from '@/lib/orders';

defineProps({ orders: Object });
</script>

<template>
    <Head title="Mes achats" />

    <AuthenticatedLayout>
        <div class="mx-auto max-w-3xl px-4 py-4 sm:px-6 sm:py-6">
            <h1 class="mb-4 text-xl font-bold sm:text-2xl">Mes achats</h1>

            <div v-if="!orders.data.length" class="rounded-2xl border border-dashed border-border bg-card p-10 text-center">
                <PackageSearch class="mx-auto h-10 w-10 text-muted-foreground" />
                <p class="mt-3 text-sm text-muted-foreground">Vous n'avez pas encore d'achat.</p>
                <Link :href="route('products.index')" class="mt-4 inline-block text-sm font-medium text-primary hover:underline">
                    Parcourir les produits
                </Link>
            </div>

            <div v-else class="space-y-3">
                <Link
                    v-for="order in orders.data"
                    :key="order.id"
                    :href="route('orders.track', order.id)"
                    class="flex items-center gap-3 rounded-2xl border border-border bg-card p-3 transition hover:border-primary/50 hover:shadow-sm active:scale-[0.99]"
                >
                    <img :src="order.cover || '/images/Maketu1.png'" alt="" class="h-16 w-16 shrink-0 rounded-xl object-cover" />
                    <div class="min-w-0 flex-1">
                        <p class="truncate text-sm font-semibold">
                            {{ order.first_item }}<span v-if="order.total_products > 1" class="font-normal text-muted-foreground"> + {{ order.total_products - 1 }}</span>
                        </p>
                        <p class="flex items-center gap-1 truncate text-xs text-muted-foreground">
                            <Store class="h-3 w-3 shrink-0" /> {{ order.shop_name ?? '—' }} · {{ date(order.created_at) }}
                        </p>
                        <div class="mt-1.5 flex flex-wrap items-center gap-2">
                            <span :class="['rounded-full px-2 py-0.5 text-[11px] font-semibold', TONE_CLASSES[clientStage(order).tone]]">
                                {{ clientStage(order).label }}
                            </span>
                            <span class="text-sm font-bold">{{ money(order.subtotal + order.delivery_fee) }}</span>
                        </div>
                    </div>
                    <ChevronRight class="h-5 w-5 shrink-0 text-muted-foreground" />
                </Link>

                <Pagination v-if="orders.links" :links="orders.links" class="mt-6" />
            </div>
        </div>
    </AuthenticatedLayout>
</template>
