<script setup>
import SupplierLayout from '@/Layouts/SupplierLayout.vue';
import Pagination from '@/Components/Pagination.vue';
import { Button } from '@/components/ui/button';
import { Head, Link, useForm, usePage } from '@inertiajs/vue3';
import { ArrowDownLeft, ArrowDownToLine, ArrowUpRight, Check, Clock, Info, ShoppingBag, Wallet as WalletIcon, X } from 'lucide-vue-next';
import { computed, ref } from 'vue';
import { REQUEST_STATUS, datetime, money, statusMeta } from '@/lib/orders';

const props = defineProps({
    stats: Object,
    transactions: Array,
    withdrawals: Object,
    minWithdrawal: { type: Number, default: 500 },
});

const page = usePage();
const available = computed(() => Number(props.stats.available_balance) || 0);
const canWithdrawAtAll = computed(() => available.value >= props.minWithdrawal);

const sheetOpen = ref(false);
const form = useForm({
    amount: null,
    phone_number: page.props.auth?.user?.phone || '',
    operator: 'ORANGE_MONEY',
});

const amountError = computed(() => {
    if (!form.amount) return null;
    if (form.amount < props.minWithdrawal) return `Minimum ${money(props.minWithdrawal)}.`;
    if (form.amount > available.value) return `Le montant dépasse votre solde (${money(available.value)}).`;
    return null;
});

// Le serveur revalide (solde verrouillé), on évite seulement un aller-retour inutile.
const canSubmit = computed(() => form.amount && !amountError.value && form.phone_number.trim().length >= 8 && !form.processing);

const submit = () =>
    form.post(route('backoffice.supplier.wallet.withdrawal'), {
        preserveScroll: true,
        onSuccess: () => {
            form.reset('amount');
            sheetOpen.value = false;
        },
    });

const OPERATORS = [
    { key: 'ORANGE_MONEY', label: 'Orange Money', logo: '/images/payments/orange-money.svg' },
    { key: 'MTN_MOMO', label: 'MTN MoMo', logo: '/images/payments/mtn-momo.svg' },
];
const operatorLabel = (key) => OPERATORS.find((o) => o.key === key)?.label ?? key;

const pendingWithdrawals = computed(() => (props.withdrawals?.data ?? []).filter((w) => w.status === 'pending' || w.status === 'approved'));
const pendingWithdrawalTotal = computed(() => pendingWithdrawals.value.reduce((sum, w) => sum + Number(w.amount), 0));
</script>

<template>
    <Head title="Mon portefeuille" />

    <SupplierLayout active-route="backoffice.supplier.wallet.index" :can-create-shop="false">
        <div class="mx-auto max-w-5xl space-y-5 p-4 sm:p-6">
            <h1 class="text-xl font-bold sm:text-2xl">Mon portefeuille</h1>

            <!-- Solde -->
            <section class="overflow-hidden rounded-3xl bg-gradient-to-br from-primary to-primary/80 p-5 text-primary-foreground shadow-lg shadow-primary/20 sm:p-6">
                <p class="flex items-center gap-2 text-sm opacity-90"><WalletIcon class="h-4 w-4" /> Solde disponible</p>
                <p class="mt-1 text-4xl font-black tracking-tight sm:text-5xl">{{ money(available) }}</p>
                <div class="mt-4 grid grid-cols-2 gap-3 text-sm">
                    <div class="rounded-2xl bg-white/15 p-3">
                        <p class="flex items-center gap-1 text-xs opacity-90"><Clock class="h-3 w-3" /> En attente de livraison</p>
                        <p class="mt-0.5 text-lg font-bold">{{ money(stats.pending_balance) }}</p>
                    </div>
                    <div class="rounded-2xl bg-white/15 p-3">
                        <p class="flex items-center gap-1 text-xs opacity-90"><ArrowUpRight class="h-3 w-3" /> Retraits en cours</p>
                        <p class="mt-0.5 text-lg font-bold">{{ money(pendingWithdrawalTotal) }}</p>
                    </div>
                </div>
                <button
                    type="button"
                    class="mt-4 flex h-12 w-full items-center justify-center gap-2 rounded-2xl bg-white text-base font-bold text-primary transition active:scale-[0.98] disabled:opacity-60"
                    :disabled="!canWithdrawAtAll"
                    @click="sheetOpen = true"
                >
                    <ArrowDownToLine class="h-5 w-5" />
                    {{ canWithdrawAtAll ? 'Demander un retrait' : `Retrait possible dès ${money(minWithdrawal)}` }}
                </button>
            </section>

            <div class="flex gap-3 rounded-2xl border border-border bg-card p-4 text-sm text-muted-foreground">
                <Info class="mt-0.5 h-4 w-4 shrink-0 text-primary" />
                <p>
                    Vous recevez le prix de vos articles et vos frais de livraison en entier : les frais de service payés
                    par le client restent à MaketuShop. L'argent d'une commande passe en <strong class="text-foreground">disponible</strong>
                    dès que le client confirme la réception.
                    <Link :href="route('backoffice.supplier.orders.index')" class="font-medium text-primary hover:underline">Voir mes commandes</Link>
                </p>
            </div>

            <div class="grid gap-5 lg:grid-cols-2">
                <!-- Demandes de retrait -->
                <section class="rounded-2xl border border-border bg-card">
                    <h2 class="border-b border-border px-4 py-3 font-semibold">Mes retraits</h2>
                    <p v-if="!withdrawals?.data?.length" class="p-4 text-sm text-muted-foreground">Aucune demande pour l'instant.</p>
                    <ul v-else class="divide-y divide-border">
                        <li v-for="w in withdrawals.data" :key="w.id" class="flex items-center gap-3 px-4 py-3">
                            <span class="flex h-9 w-9 shrink-0 items-center justify-center rounded-full bg-muted">
                                <Check v-if="w.status === 'paid'" class="h-4 w-4 text-emerald-600" />
                                <X v-else-if="w.status === 'rejected'" class="h-4 w-4 text-destructive" />
                                <Clock v-else class="h-4 w-4 text-amber-600" />
                            </span>
                            <div class="min-w-0 flex-1">
                                <p class="font-semibold">{{ money(w.amount) }}</p>
                                <p class="truncate text-xs text-muted-foreground">{{ operatorLabel(w.operator) }} · {{ w.phone_number }} · {{ datetime(w.created_at) }}</p>
                                <p v-if="w.admin_notes" class="mt-0.5 text-xs text-destructive">{{ w.admin_notes }}</p>
                            </div>
                            <span class="shrink-0 rounded-full bg-muted px-2 py-0.5 text-[11px] font-semibold">{{ statusMeta(REQUEST_STATUS, w.status).label }}</span>
                        </li>
                    </ul>
                    <Pagination v-if="withdrawals?.links && withdrawals.last_page > 1" :links="withdrawals.links" class="p-4" />
                </section>

                <!-- Mouvements -->
                <section class="rounded-2xl border border-border bg-card">
                    <h2 class="border-b border-border px-4 py-3 font-semibold">Derniers mouvements</h2>
                    <div v-if="!transactions?.length" class="p-6 text-center text-sm text-muted-foreground">
                        <ShoppingBag class="mx-auto mb-2 h-8 w-8 opacity-30" />
                        Vos ventes apparaîtront ici.
                    </div>
                    <ul v-else class="divide-y divide-border">
                        <li v-for="t in transactions" :key="t.id" class="flex items-center gap-3 px-4 py-3">
                            <span :class="['flex h-9 w-9 shrink-0 items-center justify-center rounded-full', t.direction === 'debit' ? 'bg-red-50 text-destructive dark:bg-red-500/10' : 'bg-emerald-50 text-emerald-600 dark:bg-emerald-500/10']">
                                <ArrowUpRight v-if="t.direction === 'debit'" class="h-4 w-4" />
                                <ArrowDownLeft v-else class="h-4 w-4" />
                            </span>
                            <div class="min-w-0 flex-1">
                                <p class="line-clamp-2 text-sm">{{ t.description }}</p>
                                <p class="text-xs text-muted-foreground">{{ datetime(t.created_at) }}</p>
                            </div>
                            <span :class="['shrink-0 text-sm font-semibold', t.direction === 'debit' ? 'text-destructive' : 'text-emerald-600']">
                                {{ t.direction === 'debit' ? '−' : '+' }}{{ money(t.amount) }}
                            </span>
                        </li>
                    </ul>
                </section>
            </div>
        </div>

        <!-- Feuille de retrait (bas d'écran sur mobile, fenêtre sur ordinateur) -->
        <Transition enter-from-class="opacity-0" enter-active-class="transition" leave-to-class="opacity-0" leave-active-class="transition">
            <div v-if="sheetOpen" class="fixed inset-0 z-50 flex items-end justify-center bg-black/50 sm:items-center sm:p-4" @click.self="sheetOpen = false">
                <form class="max-h-[92vh] w-full overflow-y-auto rounded-t-3xl bg-card p-5 pb-[calc(env(safe-area-inset-bottom)+1.25rem)] sm:max-w-md sm:rounded-3xl" @submit.prevent="submit">
                    <div class="mx-auto mb-4 h-1.5 w-10 rounded-full bg-muted sm:hidden" />
                    <div class="mb-4 flex items-center justify-between">
                        <h2 class="text-lg font-bold">Demander un retrait</h2>
                        <button type="button" class="flex h-9 w-9 items-center justify-center rounded-full hover:bg-muted" aria-label="Fermer" @click="sheetOpen = false">
                            <X class="h-5 w-5" />
                        </button>
                    </div>

                    <label class="block">
                        <span class="text-sm font-medium">Montant</span>
                        <div class="relative mt-1.5">
                            <input
                                v-model.number="form.amount"
                                type="number"
                                inputmode="numeric"
                                :min="minWithdrawal"
                                :max="available"
                                placeholder="0"
                                class="h-14 w-full rounded-xl border border-input bg-background pl-4 pr-20 text-2xl font-bold focus:border-primary focus:outline-none focus:ring-2 focus:ring-primary/20"
                            />
                            <span class="absolute right-4 top-1/2 -translate-y-1/2 text-sm font-semibold text-muted-foreground">FCFA</span>
                        </div>
                    </label>
                    <div class="mt-2 flex gap-2">
                        <button type="button" class="rounded-full border border-border px-3 py-1.5 text-xs font-medium hover:bg-muted" @click="form.amount = Math.floor(available / 2)">50 %</button>
                        <button type="button" class="rounded-full border border-border px-3 py-1.5 text-xs font-medium hover:bg-muted" @click="form.amount = available">Tout ({{ money(available) }})</button>
                    </div>
                    <p v-if="amountError || form.errors.amount" class="mt-2 text-sm text-destructive">{{ amountError || form.errors.amount }}</p>

                    <p class="mt-5 text-sm font-medium">Recevoir sur</p>
                    <div class="mt-1.5 grid grid-cols-2 gap-2">
                        <button
                            v-for="op in OPERATORS"
                            :key="op.key"
                            type="button"
                            :class="['flex h-14 items-center justify-center gap-2 rounded-xl border text-sm font-semibold transition', form.operator === op.key ? 'border-primary bg-primary/5 ring-2 ring-primary/15' : 'border-border']"
                            @click="form.operator = op.key"
                        >
                            <img :src="op.logo" alt="" class="h-6" /> {{ op.label }}
                        </button>
                    </div>
                    <p v-if="form.errors.operator" class="mt-1 text-sm text-destructive">{{ form.errors.operator }}</p>

                    <label class="mt-5 block">
                        <span class="text-sm font-medium">Numéro Mobile Money</span>
                        <input
                            v-model="form.phone_number"
                            type="tel"
                            inputmode="tel"
                            autocomplete="tel-national"
                            placeholder="6XXXXXXXX"
                            class="mt-1.5 h-12 w-full rounded-xl border border-input bg-background px-4 text-base tracking-wider focus:border-primary focus:outline-none focus:ring-2 focus:ring-primary/20"
                        />
                    </label>
                    <p v-if="form.errors.phone_number" class="mt-1 text-sm text-destructive">{{ form.errors.phone_number }}</p>

                    <Button type="submit" class="mt-6 h-12 w-full text-base font-bold" :disabled="!canSubmit">
                        {{ form.processing ? 'Envoi…' : form.amount ? `Retirer ${money(form.amount)}` : 'Retirer' }}
                    </Button>
                    <p class="mt-3 text-center text-xs text-muted-foreground">
                        Le montant est réservé dès l'envoi, puis versé après validation par l'administration.
                    </p>
                </form>
            </div>
        </Transition>
    </SupplierLayout>
</template>
