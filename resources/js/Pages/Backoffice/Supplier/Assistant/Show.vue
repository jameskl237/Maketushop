<script setup>
import SupplierLayout from '@/Layouts/SupplierLayout.vue';
import AssistantCatalog from '@/components/supplier/AssistantCatalog.vue';
import AssistantGuide from '@/components/supplier/AssistantGuide.vue';
import AssistantTabs from '@/components/supplier/AssistantTabs.vue';
import { Button } from '@/components/ui/button';
import { Card, CardContent } from '@/components/ui/card';
import InfoTooltip from '@/components/ui/InfoTooltip.vue';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import InputError from '@/components/InputError.vue';
import { Head, Link, useForm } from '@inertiajs/vue3';
import { AlertCircle, Check, ExternalLink, Link2, MessageCircle, PackageSearch, Rocket, ShieldCheck, Smartphone, Sparkles } from 'lucide-vue-next';
import { computed } from 'vue';
import { useI18n } from 'vue-i18n';
import { date } from '@/lib/orders';

const props = defineProps({
    shop: { type: Object, required: true },
    shops: { type: Array, required: true },
    hasAccess: { type: Boolean, required: true },
    bot: { type: Object, default: null },
    catalogStats: { type: Object, default: null },
    catalog: { type: Object, default: null },
});

const { t } = useI18n();

const form = useForm({
    tone: props.bot?.tone ?? '',
    language: props.bot?.language ?? 'fr',
    delivery_policy: props.bot?.delivery_policy ?? '',
    return_policy: props.bot?.return_policy ?? '',
});
const action = useForm({});

const provisioned = computed(() => !!props.bot?.provisioned);
const connected = computed(() => !!props.bot?.connected);
const active = computed(() => props.bot?.status === 'active');
const needsFinalize = computed(() => connected.value && !active.value && props.bot?.status !== 'inactive');
const whatsappLink = computed(() => {
    const digits = String(props.bot?.whatsapp_phone_number ?? '').replace(/\D/g, '');
    return digits ? `https://wa.me/${digits}` : null;
});

const steps = computed(() => [
    { key: 'stepCreate', tipKey: 'tipStepCreate', done: provisioned.value, icon: Rocket },
    { key: 'stepConnect', tipKey: 'tipStepConnect', done: active.value, icon: Link2 },
    { key: 'stepCatalog', tipKey: 'tipStepCatalog', done: !!props.bot?.catalog_ai_enabled, icon: PackageSearch },
    { key: 'stepTest', tipKey: 'tipStepTest', done: active.value && !!props.bot?.catalog_ai_enabled, icon: MessageCircle },
]);

const doneCount = computed(() => steps.value.filter((step) => step.done).length);
const progress = computed(() => Math.round((doneCount.value / steps.value.length) * 100));
const currentStep = computed(() => {
    const index = steps.value.findIndex((step) => !step.done);

    return index === -1 ? steps.value.length - 1 : index;
});

const stepState = (index) => (steps.value[index].done ? 'done' : index === currentStep.value ? 'current' : 'todo');

const toneExamples = ['toneExample1', 'toneExample2', 'toneExample3'];

const fillExample = () => {
    if (!form.tone) {
        form.tone = t('supplier.assistant.toneExample1');
    }
    if (!form.delivery_policy) {
        form.delivery_policy = t('supplier.assistant.deliveryExample');
    }
    if (!form.return_policy) {
        form.return_policy = t('supplier.assistant.returnExample');
    }
};

const activate = () => form.post(route('backoffice.supplier.assistant.activate', props.shop.id), { preserveScroll: true });
const connect = () => action.post(route('backoffice.supplier.assistant.connect', props.shop.id));
const finalize = () => action.post(route('backoffice.supplier.assistant.finalize', props.shop.id), { preserveScroll: true });
</script>

<template>
    <Head :title="$t('supplier.assistantNav')" />

    <SupplierLayout
        :title="$t('supplier.assistantNav')"
        :subtitle="$t('supplier.assistantSubtitle')"
        active-route="backoffice.supplier.assistant.index"
        :can-create-shop="false"
    >
        <template #content>
            <div class="space-y-4">
                <nav v-if="shops.length > 1" class="flex flex-wrap gap-2" :aria-label="$t('supplier.shops')">
                    <Link
                        v-for="item in shops"
                        :key="item.id"
                        :href="route('backoffice.supplier.assistant.show', item.id)"
                        class="rounded-full border px-3 py-1 text-sm"
                        :class="item.id === shop.id ? 'border-primary bg-primary/10 text-primary' : 'border-border text-muted-foreground'"
                    >
                        {{ item.name }}
                    </Link>
                </nav>

                <AssistantTabs v-if="provisioned" :shop-id="shop.id" :connected="connected" active="activation" />

                <div class="flex flex-wrap items-center gap-2 rounded-lg border border-primary/30 bg-primary/5 p-3 text-sm">
                    <span class="rounded-full bg-primary px-2.5 py-0.5 text-xs font-semibold text-primary-foreground">
                        {{ $t('supplier.assistant.freeBadge') }}
                    </span>
                    <span class="text-muted-foreground">{{ $t('supplier.assistant.freeText') }}</span>
                </div>

                <div v-if="bot?.last_error" class="flex items-start gap-2 rounded-lg border border-destructive/40 bg-destructive/10 p-3 text-sm text-destructive" role="alert">
                    <AlertCircle class="mt-0.5 h-4 w-4 shrink-0" />
                    <span>{{ bot.last_error }}</span>
                </div>

                <AssistantGuide :default-open="!provisioned" />

                <Card>
                    <CardContent class="space-y-4 p-4 sm:p-6">
                        <div class="flex flex-wrap items-center justify-between gap-2">
                            <div>
                                <p class="text-xs font-medium uppercase tracking-wide text-muted-foreground">{{ $t('supplier.assistant.progressLabel') }}</p>
                                <h3 class="text-base font-semibold sm:text-lg">{{ $t('supplier.assistant.progressTitle', { step: currentStep + 1, total: steps.length }) }}</h3>
                            </div>
                            <span class="rounded-full bg-primary/10 px-3 py-1 text-xs font-semibold text-primary">{{ progress }} %</span>
                        </div>

                        <div class="h-2 w-full overflow-hidden rounded-full bg-muted" role="progressbar" :aria-valuenow="progress" aria-valuemin="0" aria-valuemax="100">
                            <div class="h-full rounded-full bg-primary transition-all duration-500" :style="{ width: `${progress}%` }" />
                        </div>

                        <ol class="grid grid-cols-2 gap-2 lg:grid-cols-4">
                            <li
                                v-for="(step, index) in steps"
                                :key="step.key"
                                class="flex items-center gap-2 rounded-lg border p-2.5 text-sm"
                                :class="{
                                    'border-primary/40 bg-primary/5': stepState(index) === 'done',
                                    'border-primary bg-primary/10 ring-1 ring-primary/30': stepState(index) === 'current',
                                    'border-border': stepState(index) === 'todo',
                                }"
                            >
                                <span
                                    class="flex h-6 w-6 shrink-0 items-center justify-center rounded-full text-xs"
                                    :class="stepState(index) === 'todo' ? 'bg-muted text-muted-foreground' : 'bg-primary text-primary-foreground'"
                                >
                                    <Check v-if="stepState(index) === 'done'" class="h-3.5 w-3.5" :aria-label="$t('supplier.assistant.done')" />
                                    <component :is="step.icon" v-else class="h-3.5 w-3.5" aria-hidden="true" />
                                </span>
                                <span class="min-w-0 flex-1 truncate font-medium">{{ $t(`supplier.assistant.${step.key}`) }}</span>
                                <InfoTooltip :text="$t(`supplier.assistant.${step.tipKey}`)" :label="$t('supplier.assistant.tipLabel')" />
                            </li>
                        </ol>
                    </CardContent>
                </Card>

                <Card v-if="!provisioned">
                    <CardContent class="space-y-5 p-4 sm:p-6">
                        <div class="space-y-1">
                            <h3 class="text-base font-semibold sm:text-lg">{{ $t('supplier.assistant.stepCreate') }}</h3>
                            <p class="text-sm text-muted-foreground">{{ $t('supplier.assistant.createIntro') }}</p>
                        </div>

                        <form class="space-y-4" @submit.prevent="activate">
                            <div class="space-y-1.5">
                                <div class="flex items-center gap-1.5">
                                    <Label for="tone">{{ $t('supplier.assistant.tone') }}</Label>
                                    <InfoTooltip :text="$t('supplier.assistant.tipTone')" :label="$t('supplier.assistant.tipLabel')" />
                                </div>
                                <Input id="tone" v-model="form.tone" :placeholder="$t('supplier.assistant.tonePlaceholder')" />
                                <div class="flex flex-wrap items-center gap-1.5 pt-1">
                                    <span class="text-xs text-muted-foreground">{{ $t('supplier.assistant.toneExamplesLabel') }}</span>
                                    <button
                                        v-for="example in toneExamples"
                                        :key="example"
                                        type="button"
                                        class="rounded-full border px-2.5 py-1 text-xs transition-colors"
                                        :class="form.tone === $t(`supplier.assistant.${example}`) ? 'border-primary bg-primary/10 text-primary' : 'border-border text-muted-foreground hover:bg-muted'"
                                        @click="form.tone = $t(`supplier.assistant.${example}`)"
                                    >
                                        {{ $t(`supplier.assistant.${example}`) }}
                                    </button>
                                </div>
                                <InputError :message="form.errors.tone" />
                            </div>

                            <div class="space-y-1.5">
                                <div class="flex items-center gap-1.5">
                                    <Label for="language">{{ $t('supplier.assistant.language') }}</Label>
                                    <InfoTooltip :text="$t('supplier.assistant.tipLanguage')" :label="$t('supplier.assistant.tipLabel')" />
                                </div>
                                <select id="language" v-model="form.language" class="h-10 w-full rounded-md border border-input bg-background px-3 text-sm">
                                    <option value="fr">{{ $t('supplier.assistant.languageFr') }}</option>
                                    <option value="en">{{ $t('supplier.assistant.languageEn') }}</option>
                                </select>
                                <InputError :message="form.errors.language" />
                            </div>

                            <div class="space-y-1.5">
                                <div class="flex items-center gap-1.5">
                                    <Label for="delivery">{{ $t('supplier.assistant.deliveryPolicy') }}</Label>
                                    <InfoTooltip :text="$t('supplier.assistant.tipDeliveryPolicy')" :label="$t('supplier.assistant.tipLabel')" />
                                </div>
                                <textarea id="delivery" v-model="form.delivery_policy" rows="3" class="w-full rounded-md border border-input bg-background p-3 text-sm" :placeholder="$t('supplier.assistant.deliveryPlaceholder')" />
                                <InputError :message="form.errors.delivery_policy" />
                            </div>

                            <div class="space-y-1.5">
                                <div class="flex items-center gap-1.5">
                                    <Label for="return">{{ $t('supplier.assistant.returnPolicy') }}</Label>
                                    <InfoTooltip :text="$t('supplier.assistant.tipReturnPolicy')" :label="$t('supplier.assistant.tipLabel')" />
                                </div>
                                <textarea id="return" v-model="form.return_policy" rows="3" class="w-full rounded-md border border-input bg-background p-3 text-sm" :placeholder="$t('supplier.assistant.returnPlaceholder')" />
                                <InputError :message="form.errors.return_policy" />
                            </div>

                            <div class="flex flex-col gap-2 sm:flex-row sm:items-center">
                                <Button type="button" variant="outline" class="gap-1.5" @click="fillExample">
                                    <Sparkles class="h-4 w-4" />
                                    {{ $t('supplier.assistant.quickFill') }}
                                </Button>
                                <Button type="submit" class="w-full sm:w-auto" :disabled="form.processing || !hasAccess">
                                    <template v-if="form.processing">{{ $t('supplier.assistant.activating') }}</template>
                                    <template v-else>{{ bot ? $t('supplier.assistant.resume') : $t('supplier.assistant.activate') }}</template>
                                </Button>
                            </div>
                            <p class="text-xs text-muted-foreground">{{ $t('supplier.assistant.activateHelp') }}</p>
                        </form>
                    </CardContent>
                </Card>

                <Card v-else>
                    <CardContent class="space-y-4 p-4 sm:p-6">
                        <div class="space-y-1">
                            <h3 class="text-base font-semibold sm:text-lg">{{ $t('supplier.assistant.stepConnect') }}</h3>
                            <p class="text-sm text-muted-foreground">{{ connected ? $t('supplier.assistant.connectedHint') : $t('supplier.assistant.connectIntro') }}</p>
                        </div>

                        <template v-if="connected">
                            <div class="flex items-start gap-3 rounded-lg border border-primary/30 bg-primary/5 p-3">
                                <span class="mt-0.5 flex h-9 w-9 shrink-0 items-center justify-center rounded-full bg-primary text-primary-foreground">
                                    <Check class="h-4 w-4" />
                                </span>
                                <div class="min-w-0 space-y-0.5 text-sm">
                                    <p class="font-medium">{{ $t('supplier.assistant.connectedTitle') }}</p>
                                    <p>{{ $t('supplier.assistant.connectedNumber', { number: bot.whatsapp_phone_number }) }}</p>
                                    <p v-if="bot.quality_rating" class="text-muted-foreground">{{ $t('supplier.assistant.qualityRating', { rating: bot.quality_rating }) }}</p>
                                    <p v-if="bot.token_expires_at" class="text-muted-foreground">{{ $t('supplier.assistant.tokenExpires', { date: date(bot.token_expires_at) }) }}</p>
                                </div>
                            </div>
                            <div v-if="needsFinalize" class="space-y-2">
                                <p class="text-xs text-muted-foreground">{{ $t('supplier.assistant.finalizeHelp') }}</p>
                                <Button size="sm" :disabled="action.processing || !hasAccess" @click="finalize">
                                    {{ $t('supplier.assistant.finalize') }}
                                </Button>
                            </div>
                        </template>

                        <template v-else>
                            <div class="rounded-lg border border-border bg-muted/40 p-3">
                                <p class="mb-2 text-sm font-medium">{{ $t('supplier.assistant.prerequisitesTitle') }}</p>
                                <ul class="space-y-2 text-sm text-muted-foreground">
                                    <li class="flex items-start gap-2">
                                        <Smartphone class="mt-0.5 h-4 w-4 shrink-0 text-primary" />
                                        <span>{{ $t('supplier.assistant.prerequisitePhone') }}</span>
                                    </li>
                                    <li class="flex items-start gap-2">
                                        <ShieldCheck class="mt-0.5 h-4 w-4 shrink-0 text-primary" />
                                        <span>{{ $t('supplier.assistant.prerequisiteMeta') }}</span>
                                    </li>
                                    <li class="flex items-start gap-2">
                                        <Link2 class="mt-0.5 h-4 w-4 shrink-0 text-primary" />
                                        <span>{{ $t('supplier.assistant.prerequisiteRedirect') }}</span>
                                    </li>
                                </ul>
                            </div>
                            <Button class="w-full sm:w-auto" :disabled="action.processing || !hasAccess" @click="connect">
                                <template v-if="action.processing">{{ $t('supplier.assistant.connecting') }}</template>
                                <template v-else>{{ bot.status === 'pending' ? $t('supplier.assistant.connect') : $t('supplier.assistant.retryConnect') }}</template>
                            </Button>
                        </template>
                    </CardContent>
                </Card>

                <AssistantCatalog
                    v-if="provisioned"
                    :shop-id="shop.id"
                    :enabled="bot.catalog_ai_enabled"
                    :has-access="hasAccess"
                    :stats="catalogStats"
                    :catalog="catalog"
                />

                <Card v-if="active">
                    <CardContent class="space-y-3 p-4 sm:p-6">
                        <div class="flex items-center gap-1.5">
                            <h3 class="text-base font-semibold sm:text-lg">{{ $t('supplier.assistant.stepTest') }}</h3>
                            <InfoTooltip :text="$t('supplier.assistant.tipTest')" :label="$t('supplier.assistant.tipLabel')" />
                        </div>
                        <p class="text-sm text-muted-foreground">{{ $t('supplier.assistant.testIntro') }}</p>
                        <ol class="space-y-2 text-sm">
                            <li class="flex items-start gap-2">
                                <span class="flex h-5 w-5 shrink-0 items-center justify-center rounded-full bg-primary/10 text-xs font-semibold text-primary">1</span>
                                <span>{{ $t('supplier.assistant.testStep1') }}</span>
                            </li>
                            <li class="flex items-start gap-2">
                                <span class="flex h-5 w-5 shrink-0 items-center justify-center rounded-full bg-primary/10 text-xs font-semibold text-primary">2</span>
                                <span>{{ $t('supplier.assistant.testStep2') }}</span>
                            </li>
                            <li class="flex items-start gap-2">
                                <span class="flex h-5 w-5 shrink-0 items-center justify-center rounded-full bg-primary/10 text-xs font-semibold text-primary">3</span>
                                <span>{{ $t('supplier.assistant.testStep3') }}</span>
                            </li>
                        </ol>
                        <a v-if="whatsappLink" :href="whatsappLink" target="_blank" rel="noopener noreferrer" class="block sm:inline-block">
                            <Button size="sm" variant="outline" class="w-full gap-1.5 sm:w-auto">
                                <ExternalLink class="h-4 w-4" />
                                {{ $t('supplier.assistant.testLink') }}
                            </Button>
                        </a>
                    </CardContent>
                </Card>
            </div>
        </template>
    </SupplierLayout>
</template>
