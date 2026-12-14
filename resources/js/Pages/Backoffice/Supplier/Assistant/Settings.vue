<script setup>
import SupplierLayout from '@/Layouts/SupplierLayout.vue';
import AssistantGuide from '@/components/supplier/AssistantGuide.vue';
import AssistantTabs from '@/components/supplier/AssistantTabs.vue';
import InputError from '@/components/InputError.vue';
import { Button } from '@/components/ui/button';
import { Card, CardContent } from '@/components/ui/card';
import InfoTooltip from '@/components/ui/InfoTooltip.vue';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { Head, router, useForm } from '@inertiajs/vue3';
import { ChevronDown, ChevronUp, SlidersHorizontal } from 'lucide-vue-next';
import { computed, ref } from 'vue';

const props = defineProps({
    shop: { type: Object, required: true },
    hasAccess: { type: Boolean, required: true },
    settings: { type: Object, required: true },
});

const form = useForm({
    // Saisi en texte libre (virgules) ; dans le formulaire pour activer « Enregistrer ».
    keywords: (props.settings.human_transfer_keywords ?? []).join(', '),
    additional_instructions: props.settings.additional_instructions ?? '',
    ai_temperature: props.settings.ai_temperature ?? '',
    tone: props.settings.tone ?? '',
    language: props.settings.language,
    delivery_policy: props.settings.delivery_policy ?? '',
    return_policy: props.settings.return_policy ?? '',
    welcome_message_enabled: props.settings.welcome_message_enabled,
    welcome_message: props.settings.welcome_message ?? '',
    away_message_enabled: props.settings.away_message_enabled,
    away_message: props.settings.away_message ?? '',
    business_address: props.settings.business_address ?? '',
    ai_share_location: props.settings.ai_share_location,
});

const showAdvanced = ref(
    !!props.settings.additional_instructions
    || (props.settings.ai_temperature !== null && props.settings.ai_temperature !== '' && Number(props.settings.ai_temperature) !== 1),
);

const save = () => form
    .transform(({ keywords, ...data }) => ({
        ...data,
        human_transfer_keywords: keywords.split(',').map((word) => word.trim()).filter(Boolean),
    }))
    .put(route('backoffice.supplier.assistant.settings.update', props.shop.id), { preserveScroll: true });

const isActive = computed(() => props.settings.status === 'active');
const setStatus = (active) => router.post(
    route('backoffice.supplier.assistant.status', props.shop.id),
    { active },
    { preserveScroll: true },
);

const removal = useForm({ confirmation: '' });
const canDelete = computed(() => removal.confirmation === props.shop.name);
const destroy = (message) => {
    if (window.confirm(message)) {
        removal.delete(route('backoffice.supplier.assistant.destroy', props.shop.id));
    }
};
</script>

<template>
    <Head :title="$t('supplier.assistant.tabSettings')" />

    <SupplierLayout
        :title="$t('supplier.assistantNav')"
        :subtitle="shop.name"
        active-route="backoffice.supplier.assistant.index"
        :can-create-shop="false"
    >
        <template #content>
            <div class="space-y-4">
                <AssistantTabs :shop-id="shop.id" :connected="settings.connected" active="settings" />

                <Card v-if="settings.connected">
                    <CardContent class="flex flex-wrap items-center justify-between gap-3 p-4">
                        <div>
                            <div class="flex items-center gap-1.5">
                                <h3 class="font-semibold">{{ $t('supplier.assistant.statusTitle') }}</h3>
                                <InfoTooltip :text="$t('supplier.assistant.tipStatus')" :label="$t('supplier.assistant.tipLabel')" />
                            </div>
                            <p class="text-sm text-muted-foreground">
                                {{ isActive ? $t('supplier.assistant.statusActive') : $t('supplier.assistant.statusInactive') }}
                            </p>
                        </div>
                        <Button v-if="isActive" size="sm" variant="outline" @click="setStatus(false)">{{ $t('supplier.assistant.deactivate') }}</Button>
                        <Button v-else size="sm" :disabled="!hasAccess" @click="setStatus(true)">{{ $t('supplier.assistant.reactivate') }}</Button>
                    </CardContent>
                </Card>

                <AssistantGuide />

                <div class="rounded-lg border border-border bg-muted/40 p-3 text-sm text-muted-foreground">
                    {{ $t('supplier.assistant.settingsIntro') }}
                </div>

                <form class="space-y-4" @submit.prevent="save">
                    <div
                        v-if="form.isDirty"
                        class="fixed inset-x-0 bottom-0 z-40 border-t border-border bg-card/95 p-3 pb-[calc(0.75rem+env(safe-area-inset-bottom))] shadow-lg backdrop-blur sm:hidden"
                    >
                        <Button type="submit" class="w-full" :disabled="form.processing || !hasAccess">
                            {{ form.processing ? $t('supplier.assistant.saving') : $t('supplier.assistant.save') }}
                        </Button>
                    </div>

                    <Card>
                        <CardContent class="space-y-4 p-4">
                            <h3 class="font-semibold">{{ $t('supplier.assistant.settingsAi') }}</h3>

                            <div class="rounded-lg bg-muted/40 p-3">
                                <div class="flex items-center gap-1.5 text-sm">
                                    <span>{{ $t('supplier.assistant.aiModel', { model: settings.ai_model }) }}</span>
                                    <InfoTooltip :text="$t('supplier.assistant.tipAiModel')" :label="$t('supplier.assistant.tipLabel')" />
                                </div>
                                <p class="text-xs text-muted-foreground">{{ $t('supplier.assistant.aiModelHelp') }}</p>
                            </div>

                            <div class="grid gap-3 sm:grid-cols-2">
                                <div class="space-y-1">
                                    <div class="flex items-center gap-1.5">
                                        <Label for="set-tone">{{ $t('supplier.assistant.tone') }}</Label>
                                        <InfoTooltip :text="$t('supplier.assistant.tipTone')" :label="$t('supplier.assistant.tipLabel')" />
                                    </div>
                                    <Input id="set-tone" v-model="form.tone" :placeholder="$t('supplier.assistant.tonePlaceholder')" />
                                    <InputError :message="form.errors.tone" />
                                </div>
                                <div class="space-y-1">
                                    <div class="flex items-center gap-1.5">
                                        <Label for="set-language">{{ $t('supplier.assistant.language') }}</Label>
                                        <InfoTooltip :text="$t('supplier.assistant.tipLanguage')" :label="$t('supplier.assistant.tipLabel')" />
                                    </div>
                                    <select id="set-language" v-model="form.language" class="h-10 w-full rounded-md border border-input bg-background px-3 text-sm">
                                        <option value="fr">{{ $t('supplier.assistant.languageFr') }}</option>
                                        <option value="en">{{ $t('supplier.assistant.languageEn') }}</option>
                                    </select>
                                </div>
                            </div>

                            <div class="space-y-1">
                                <div class="flex items-center gap-1.5">
                                    <Label for="set-delivery">{{ $t('supplier.assistant.deliveryPolicy') }}</Label>
                                    <InfoTooltip :text="$t('supplier.assistant.tipDeliveryPolicy')" :label="$t('supplier.assistant.tipLabel')" />
                                </div>
                                <textarea id="set-delivery" v-model="form.delivery_policy" rows="2" class="w-full rounded-md border border-input bg-background p-3 text-sm" :placeholder="$t('supplier.assistant.deliveryPlaceholder')" />
                                <InputError :message="form.errors.delivery_policy" />
                            </div>
                            <div class="space-y-1">
                                <div class="flex items-center gap-1.5">
                                    <Label for="set-return">{{ $t('supplier.assistant.returnPolicy') }}</Label>
                                    <InfoTooltip :text="$t('supplier.assistant.tipReturnPolicy')" :label="$t('supplier.assistant.tipLabel')" />
                                </div>
                                <textarea id="set-return" v-model="form.return_policy" rows="2" class="w-full rounded-md border border-input bg-background p-3 text-sm" :placeholder="$t('supplier.assistant.returnPlaceholder')" />
                                <InputError :message="form.errors.return_policy" />
                            </div>
                        </CardContent>
                    </Card>

                    <Card>
                        <CardContent class="p-4">
                            <button type="button" class="flex w-full items-center justify-between gap-2 text-left" :aria-expanded="showAdvanced" @click="showAdvanced = !showAdvanced">
                                <span class="flex items-center gap-1.5 font-semibold">
                                    <SlidersHorizontal class="h-4 w-4 text-muted-foreground" />
                                    {{ $t('supplier.assistant.advancedTitle') }}
                                </span>
                                <ChevronUp v-if="showAdvanced" class="h-4 w-4 shrink-0 text-muted-foreground" />
                                <ChevronDown v-else class="h-4 w-4 shrink-0 text-muted-foreground" />
                            </button>
                            <p class="mt-1 text-xs text-muted-foreground">{{ $t('supplier.assistant.advancedHint') }}</p>

                            <div v-if="showAdvanced" class="mt-4 space-y-4">
                                <div class="space-y-1">
                                    <div class="flex items-center gap-1.5">
                                        <Label for="set-temperature">{{ $t('supplier.assistant.temperature') }}</Label>
                                        <InfoTooltip :text="$t('supplier.assistant.tipTemperature')" :label="$t('supplier.assistant.tipLabel')" />
                                    </div>
                                    <Input id="set-temperature" v-model="form.ai_temperature" type="number" min="0" max="2" step="0.1" class="sm:max-w-[10rem]" />
                                    <p class="text-xs text-muted-foreground">{{ $t('supplier.assistant.temperatureHelp') }}</p>
                                    <InputError :message="form.errors.ai_temperature" />
                                </div>
                                <div class="space-y-1">
                                    <div class="flex items-center gap-1.5">
                                        <Label for="set-extra">{{ $t('supplier.assistant.additionalInstructions') }}</Label>
                                        <InfoTooltip :text="$t('supplier.assistant.tipAdditionalInstructions')" :label="$t('supplier.assistant.tipLabel')" />
                                    </div>
                                    <textarea id="set-extra" v-model="form.additional_instructions" rows="3" class="w-full rounded-md border border-input bg-background p-3 text-sm" :placeholder="$t('supplier.assistant.additionalPlaceholder')" />
                                    <InputError :message="form.errors.additional_instructions" />
                                </div>
                            </div>
                        </CardContent>
                    </Card>

                    <Card>
                        <CardContent class="space-y-3 p-4">
                            <h3 class="font-semibold">{{ $t('supplier.assistant.settingsMessages') }}</h3>

                            <div class="rounded-lg border border-border p-3">
                                <div class="flex items-center justify-between gap-2">
                                    <label class="flex items-center gap-2.5 text-sm">
                                        <input v-model="form.welcome_message_enabled" type="checkbox" class="h-4 w-4" />
                                        {{ $t('supplier.assistant.welcomeEnabled') }}
                                    </label>
                                    <InfoTooltip :text="$t('supplier.assistant.tipWelcome')" :label="$t('supplier.assistant.tipLabel')" />
                                </div>
                                <div v-if="form.welcome_message_enabled" class="mt-2 space-y-1">
                                    <textarea v-model="form.welcome_message" rows="2" maxlength="1024" class="w-full rounded-md border border-input bg-background p-3 text-sm" :placeholder="$t('supplier.assistant.welcomePlaceholder')" :aria-label="$t('supplier.assistant.welcomeMessage')" />
                                    <p class="text-right text-[11px] text-muted-foreground">{{ form.welcome_message.length }}/1024</p>
                                    <InputError :message="form.errors.welcome_message" />
                                </div>
                            </div>

                            <div class="rounded-lg border border-border p-3">
                                <div class="flex items-center justify-between gap-2">
                                    <label class="flex items-center gap-2.5 text-sm">
                                        <input v-model="form.away_message_enabled" type="checkbox" class="h-4 w-4" />
                                        {{ $t('supplier.assistant.awayEnabled') }}
                                    </label>
                                    <InfoTooltip :text="$t('supplier.assistant.tipAway')" :label="$t('supplier.assistant.tipLabel')" />
                                </div>
                                <div v-if="form.away_message_enabled" class="mt-2 space-y-1">
                                    <textarea v-model="form.away_message" rows="2" maxlength="1024" class="w-full rounded-md border border-input bg-background p-3 text-sm" :placeholder="$t('supplier.assistant.awayPlaceholder')" :aria-label="$t('supplier.assistant.awayMessage')" />
                                    <p class="text-right text-[11px] text-muted-foreground">{{ form.away_message.length }}/1024</p>
                                    <InputError :message="form.errors.away_message" />
                                </div>
                            </div>
                        </CardContent>
                    </Card>

                    <Card>
                        <CardContent class="space-y-3 p-4">
                            <h3 class="font-semibold">{{ $t('supplier.assistant.settingsTransfer') }}</h3>
                            <div class="space-y-1">
                                <div class="flex items-center gap-1.5">
                                    <Label for="set-keywords">{{ $t('supplier.assistant.transferKeywords') }}</Label>
                                    <InfoTooltip :text="$t('supplier.assistant.tipTransferKeywords')" :label="$t('supplier.assistant.tipLabel')" />
                                </div>
                                <Input id="set-keywords" v-model="form.keywords" />
                                <p class="text-xs text-muted-foreground">{{ $t('supplier.assistant.transferKeywordsHelp') }}</p>
                                <InputError :message="form.errors.human_transfer_keywords" />
                            </div>
                            <div class="space-y-1">
                                <div class="flex items-center gap-1.5">
                                    <Label for="set-address">{{ $t('supplier.assistant.businessAddress') }}</Label>
                                    <InfoTooltip :text="$t('supplier.assistant.tipBusinessAddress')" :label="$t('supplier.assistant.tipLabel')" />
                                </div>
                                <Input id="set-address" v-model="form.business_address" />
                                <InputError :message="form.errors.business_address" />
                            </div>
                            <div class="flex items-center justify-between gap-2 rounded-lg border border-border p-3">
                                <label class="flex items-center gap-2.5 text-sm">
                                    <input v-model="form.ai_share_location" type="checkbox" class="h-4 w-4" />
                                    {{ $t('supplier.assistant.shareLocation') }}
                                </label>
                                <InfoTooltip :text="$t('supplier.assistant.tipShareLocation')" :label="$t('supplier.assistant.tipLabel')" />
                            </div>
                        </CardContent>
                    </Card>

                    <Button type="submit" class="w-full sm:w-auto" :disabled="form.processing || !hasAccess">
                        {{ form.processing ? $t('supplier.assistant.saving') : $t('supplier.assistant.save') }}
                    </Button>
                </form>

                <Card class="border-destructive/40">
                    <CardContent class="space-y-3 p-4">
                        <h3 class="font-semibold text-destructive">{{ $t('supplier.assistant.dangerTitle') }}</h3>
                        <p class="text-sm text-muted-foreground">{{ $t('supplier.assistant.dangerText') }}</p>
                        <div class="space-y-1">
                            <Label for="set-confirm">{{ $t('supplier.assistant.dangerConfirm', { name: shop.name }) }}</Label>
                            <Input id="set-confirm" v-model="removal.confirmation" autocomplete="off" />
                            <InputError :message="removal.errors.confirmation" />
                        </div>
                        <Button variant="destructive" size="sm" :disabled="!canDelete || removal.processing" @click="destroy($t('supplier.assistant.dangerPrompt'))">
                            {{ $t('supplier.assistant.dangerButton') }}
                        </Button>
                    </CardContent>
                </Card>
            </div>
        </template>
    </SupplierLayout>
</template>
