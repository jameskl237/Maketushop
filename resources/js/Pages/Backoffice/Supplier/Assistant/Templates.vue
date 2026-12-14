<script setup>
import SupplierLayout from '@/Layouts/SupplierLayout.vue';
import AssistantGuide from '@/components/supplier/AssistantGuide.vue';
import AssistantTabs from '@/components/supplier/AssistantTabs.vue';
import InputError from '@/components/InputError.vue';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Card, CardContent } from '@/components/ui/card';
import InfoTooltip from '@/components/ui/InfoTooltip.vue';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { Head, router, useForm } from '@inertiajs/vue3';
import { computed, watch } from 'vue';
import { useI18n } from 'vue-i18n';

const props = defineProps({
    shop: { type: Object, required: true },
    hasAccess: { type: Boolean, required: true },
    templates: { type: Array, required: true },
});

const { t } = useI18n();

const form = useForm({
    name: '',
    category: 'MARKETING',
    language: 'fr',
    body: '',
    examples: [],
    footer: '',
    buttons: ['', '', ''],
});

// Même règle que TemplateCatalog::slug côté serveur, pour afficher le nom final.
const slug = computed(() => form.name
    .normalize('NFD').replace(/[̀-ͯ]/g, '')
    .toLowerCase().replace(/[^a-z0-9]+/g, '_').replace(/^_+|_+$/g, ''));

const variableCount = computed(() => new Set(form.body.match(/\{\{\d+\}\}/g) ?? []).size);

const previewBody = computed(() => (form.body
    ? form.body.replace(/\{\{(\d+)\}\}/g, (match, number) => form.examples[Number(number) - 1] || match)
    : t('supplier.assistant.templateBodyPlaceholder')));
const previewButtons = computed(() => form.buttons.filter((button) => button.trim()));

watch(variableCount, (count) => {
    form.examples = Array.from({ length: count }, (_, index) => form.examples[index] ?? '');
});

const submit = () => form.post(route('backoffice.supplier.assistant.templates.store', props.shop.id), {
    preserveScroll: true,
    onSuccess: () => form.reset(),
});

const remove = (template, message) => {
    if (window.confirm(message)) {
        router.delete(route('backoffice.supplier.assistant.templates.destroy', [props.shop.id, template.id]), { preserveScroll: true });
    }
};

const statusVariant = (status) => ({ APPROVED: 'default', REJECTED: 'destructive' }[status] ?? 'outline');
</script>

<template>
    <Head :title="$t('supplier.assistant.tabTemplates')" />

    <SupplierLayout
        :title="$t('supplier.assistantNav')"
        :subtitle="shop.name"
        active-route="backoffice.supplier.assistant.index"
        :can-create-shop="false"
    >
        <template #content>
            <div class="space-y-4">
                <AssistantTabs :shop-id="shop.id" active="templates" />

                <AssistantGuide />

                <p class="text-sm text-muted-foreground">{{ $t('supplier.assistant.templateHelpIntro') }}</p>

                <Card>
                    <CardContent class="p-4">
                        <p v-if="!templates.length" class="text-sm text-muted-foreground">{{ $t('supplier.assistant.noTemplates') }}</p>
                        <ul class="divide-y divide-border">
                            <li v-for="template in templates" :key="template.id" class="flex flex-wrap items-start justify-between gap-2 py-3 text-sm">
                                <div class="min-w-0 flex-1">
                                    <p class="font-medium">{{ template.name }}</p>
                                    <p class="whitespace-pre-wrap break-words text-xs text-muted-foreground">{{ template.body }}</p>
                                </div>
                                <div class="flex items-center gap-2">
                                    <Badge :variant="statusVariant(template.status)">{{ $t(`supplier.assistant.status${template.status}`) }}</Badge>
                                    <Button size="sm" variant="outline" :disabled="!hasAccess" @click="remove(template, $t('supplier.assistant.confirmDeleteTemplate'))">
                                        {{ $t('supplier.assistant.delete') }}
                                    </Button>
                                </div>
                            </li>
                        </ul>
                    </CardContent>
                </Card>

                <Card>
                    <CardContent class="p-4">
                        <h3 class="mb-3 font-semibold">{{ $t('supplier.assistant.newTemplate') }}</h3>
                        <div class="grid gap-5 lg:grid-cols-[1fr_18rem]">
                            <form class="space-y-3" @submit.prevent="submit">
                                <div class="grid gap-3 sm:grid-cols-3">
                                    <div class="space-y-1">
                                        <div class="flex items-center gap-1.5">
                                            <Label for="tpl-name">{{ $t('supplier.assistant.templateName') }}</Label>
                                            <InfoTooltip :text="$t('supplier.assistant.tipTemplateName')" :label="$t('supplier.assistant.tipLabel')" />
                                        </div>
                                        <Input id="tpl-name" v-model="form.name" required />
                                        <p v-if="slug" class="break-all text-xs text-muted-foreground">{{ $t('supplier.assistant.templateNameHelp', { slug }) }}</p>
                                        <InputError :message="form.errors.name" />
                                    </div>
                                    <div class="space-y-1">
                                        <div class="flex items-center gap-1.5">
                                            <Label for="tpl-category">{{ $t('supplier.assistant.category') }}</Label>
                                            <InfoTooltip :text="$t('supplier.assistant.tipTemplateCategory')" :label="$t('supplier.assistant.tipLabel')" />
                                        </div>
                                        <select id="tpl-category" v-model="form.category" class="h-10 w-full rounded-md border border-input bg-background px-3 text-sm">
                                            <option value="MARKETING">{{ $t('supplier.assistant.categoryMarketing') }}</option>
                                            <option value="UTILITY">{{ $t('supplier.assistant.categoryUtility') }}</option>
                                        </select>
                                    </div>
                                    <div class="space-y-1">
                                        <div class="flex items-center gap-1.5">
                                            <Label for="tpl-language">{{ $t('supplier.assistant.templateLanguage') }}</Label>
                                            <InfoTooltip :text="$t('supplier.assistant.tipLanguage')" :label="$t('supplier.assistant.tipLabel')" />
                                        </div>
                                        <select id="tpl-language" v-model="form.language" class="h-10 w-full rounded-md border border-input bg-background px-3 text-sm">
                                            <option value="fr">{{ $t('supplier.assistant.languageFr') }}</option>
                                            <option value="en">{{ $t('supplier.assistant.languageEn') }}</option>
                                        </select>
                                    </div>
                                </div>
                                <div class="space-y-1">
                                    <div class="flex items-center gap-1.5">
                                        <Label for="tpl-body">{{ $t('supplier.assistant.templateBody') }}</Label>
                                        <InfoTooltip :text="$t('supplier.assistant.tipTemplateBody')" :label="$t('supplier.assistant.tipLabel')" />
                                    </div>
                                    <textarea id="tpl-body" v-model="form.body" required rows="4" maxlength="1024" class="w-full rounded-md border border-input bg-background p-3 text-sm" :placeholder="$t('supplier.assistant.templateBodyPlaceholder')" />
                                    <p class="text-xs text-muted-foreground">{{ $t('supplier.assistant.templateBodyHelp') }}</p>
                                    <InputError :message="form.errors.body" />
                                </div>
                                <div v-for="(_, index) in form.examples" :key="index" class="space-y-1">
                                    <div class="flex items-center gap-1.5">
                                        <Label :for="`tpl-example-${index}`">{{ $t('supplier.assistant.exampleFor', { number: index + 1 }) }}</Label>
                                        <InfoTooltip :text="$t('supplier.assistant.tipTemplateExamples')" :label="$t('supplier.assistant.tipLabel')" />
                                    </div>
                                    <Input :id="`tpl-example-${index}`" v-model="form.examples[index]" required />
                                </div>
                                <InputError :message="form.errors.examples" />
                                <div class="space-y-1">
                                    <div class="flex items-center gap-1.5">
                                        <Label for="tpl-footer">{{ $t('supplier.assistant.footer') }}</Label>
                                        <InfoTooltip :text="$t('supplier.assistant.tipTemplateFooter')" :label="$t('supplier.assistant.tipLabel')" />
                                    </div>
                                    <Input id="tpl-footer" v-model="form.footer" maxlength="60" />
                                </div>
                                <div class="space-y-1">
                                    <div class="flex items-center gap-1.5">
                                        <Label>{{ $t('supplier.assistant.buttonText', { number: 1 }) }}</Label>
                                        <InfoTooltip :text="$t('supplier.assistant.tipTemplateButtons')" :label="$t('supplier.assistant.tipLabel')" />
                                    </div>
                                    <div class="grid gap-3 sm:grid-cols-3">
                                        <Input
                                            v-for="(_, index) in form.buttons"
                                            :key="index"
                                            v-model="form.buttons[index]"
                                            maxlength="25"
                                            :aria-label="$t('supplier.assistant.buttonText', { number: index + 1 })"
                                            :placeholder="$t('supplier.assistant.buttonText', { number: index + 1 })"
                                        />
                                    </div>
                                </div>
                                <Button type="submit" class="w-full sm:w-auto" :disabled="form.processing || !hasAccess">
                                    {{ form.processing ? $t('supplier.assistant.submitting') : $t('supplier.assistant.submitTemplate') }}
                                </Button>
                            </form>

                            <div class="space-y-2">
                                <p class="flex items-center gap-1.5 text-sm font-medium">
                                    {{ $t('supplier.assistant.templatePreview') }}
                                    <InfoTooltip :text="$t('supplier.assistant.tipTemplatePreview')" :label="$t('supplier.assistant.tipLabel')" />
                                </p>
                                <div class="rounded-xl bg-[#e5ddd5] p-3 dark:bg-muted">
                                    <div class="ml-auto max-w-[95%] rounded-lg rounded-tr-none bg-[#dcf8c6] p-2.5 text-sm text-slate-900 shadow-sm dark:bg-primary/20 dark:text-foreground">
                                        <p class="whitespace-pre-wrap break-words">{{ previewBody }}</p>
                                        <p v-if="form.footer" class="mt-1 text-[11px] text-slate-500 dark:text-muted-foreground">{{ form.footer }}</p>
                                        <div v-if="previewButtons.length" class="mt-2 space-y-1 border-t border-black/10 pt-2">
                                            <p v-for="button in previewButtons" :key="button" class="rounded bg-white/70 py-1 text-center text-xs font-medium text-sky-700 dark:bg-background/60 dark:text-primary">
                                                {{ button }}
                                            </p>
                                        </div>
                                    </div>
                                </div>
                            </div>
                        </div>
                    </CardContent>
                </Card>
            </div>
        </template>
    </SupplierLayout>
</template>
