<script setup>
import { computed, ref, watch } from 'vue';
import { useForm, usePage } from '@inertiajs/vue3';
import Modal from '@/components/Modal.vue';
import InputLabel from '@/components/InputLabel.vue';
import TextInput from '@/components/TextInput.vue';
import InputError from '@/components/InputError.vue';
import PrimaryButton from '@/components/PrimaryButton.vue';
import InfoTooltip from '@/components/ui/InfoTooltip.vue';
import { countries } from '@/lib/countries';
import { useI18n } from 'vue-i18n';

const page = usePage();
const { t } = useI18n();
const mustSetWhatsapp = computed(() => Boolean(page.props.auth?.must_set_whatsapp));
const userPhone = computed(() => page.props.auth?.user?.phone || '');

const selectedCode = ref('+237');
const phoneNumber = ref('');

const form = useForm({
    phone: '',
});

const normalizeCode = (code) => code.replace('+', '');

watch(
    userPhone,
    (phone) => {
        if (!phone) return;
        const digits = phone.replace(/\D+/g, '');
        const sorted = [...countries].sort((a, b) => normalizeCode(b.code).length - normalizeCode(a.code).length);
        const match = sorted.find((country) => digits.startsWith(normalizeCode(country.code)));
        if (match) {
            selectedCode.value = match.code;
            phoneNumber.value = digits.slice(normalizeCode(match.code).length);
        } else {
            phoneNumber.value = digits;
        }
    },
    { immediate: true },
);

const submit = () => {
    const index = normalizeCode(selectedCode.value);
    form.phone = `+${index}${phoneNumber.value.replace(/\D+/g, '')}`;

    form.patch(route('profile.phone.update'), {
        preserveScroll: true,
    });
};
</script>

<template>
    <Modal :show="mustSetWhatsapp" :closeable="false">
        <div class="p-6">
            <h2 class="text-lg font-medium text-foreground">
                {{ t('profile.whatsappRequiredTitle') }}
            </h2>

            <p class="mt-1 text-sm text-muted-foreground">
                {{ t('profile.whatsappRequiredHelp') }}
            </p>

            <div class="mt-3 rounded-lg border border-primary/20 bg-primary/5 p-3 text-sm text-muted-foreground">
                {{ t('profile.whatsappRequiredWhy') }}
            </div>

            <form class="mt-6" @submit.prevent="submit">
                <div>
                    <div class="flex items-center gap-1.5">
                        <InputLabel for="mandatory-phone" :value="t('profile.whatsappNumber')" />
                        <InfoTooltip :text="t('profile.whatsappFormatTip')" :label="t('supplier.assistant.tipLabel')" />
                    </div>

                    <div class="mt-1 flex">
                        <select
                            v-model="selectedCode"
                            class="w-24 shrink-0 rounded-l-md border border-input border-r-0 bg-background pl-2 pr-7 text-base text-foreground shadow-sm focus:border-ring focus:ring-ring sm:w-36 sm:text-sm"
                            :aria-label="t('profile.countryCode')"
                        >
                            <option v-for="country in countries" :key="country.code" :value="country.code">
                                {{ country.code }} ({{ country.name }})
                            </option>
                        </select>
                        <TextInput
                            id="mandatory-phone"
                            v-model="phoneNumber"
                            type="tel"
                            inputmode="tel"
                            autocomplete="tel-national"
                            class="block w-full min-w-0 flex-1 rounded-l-none text-base tracking-wider sm:text-sm"
                            required
                            placeholder="Ex: 6XXXXXXXX"
                        />
                    </div>

                    <InputError :message="form.errors.phone" class="mt-2" />
                    <p class="mt-2 text-xs text-muted-foreground">{{ t('profile.whatsappFormatExample') }}</p>
                </div>

                <div class="mt-6 flex justify-end">
                    <PrimaryButton :class="{ 'opacity-25': form.processing }" :disabled="form.processing">
                        {{ t('common.save') }}
                    </PrimaryButton>
                </div>
            </form>
        </div>
    </Modal>
</template>
