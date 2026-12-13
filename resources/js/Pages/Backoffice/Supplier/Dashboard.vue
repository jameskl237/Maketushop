<script setup>
import SupplierLayout from '@/Layouts/SupplierLayout.vue';
import ShopsGrid from '@/components/supplier/ShopsGrid.vue';
import ShopDeliveryFields from '@/components/supplier/ShopDeliveryFields.vue';
import StatsOverview from '@/components/supplier/StatsOverview.vue';
import { Button } from '@/components/ui/button';
import {
    Dialog,
    DialogDescription,
    DialogFooter,
    DialogHeader,
    DialogScrollContent,
    DialogTitle,
} from '@/components/ui/dialog';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { Textarea } from '@/components/ui/textarea';
import { Head, router, useForm, usePage } from '@inertiajs/vue3';
import { Package, ShoppingCart, Store } from 'lucide-vue-next';
import { computed, ref } from 'vue';
import { useI18n } from 'vue-i18n';
import { countries } from '@/lib/countries';

const props = defineProps({
    shops: {
        type: Array,
        default: () => [],
    },
    publishedProductsCount: {
        type: Number,
        default: 0,
    },
});

const page = usePage();
const createShopDialogOpen = ref(false);
const editShopDialogOpen = ref(false);
const loading = ref(false);
const canCreateShop = computed(() => props.shops.length === 0);
const { t } = useI18n();
const shopToEdit = ref(null);

const selectedCode = ref('+237');
const phoneNumber = ref('');
const editSelectedCode = ref('+237');
const editPhoneNumber = ref('');

const form = useForm({
    name: '',
    description: '',
    city: '',
    district: '',
    phone: '',
    delivery_fee: 0,
    address: '',
    maps_url: '',
    logo: null,
    banner: null,
});

const editForm = useForm({
    name: '',
    description: '',
    city: '',
    district: '',
    phone: '',
    delivery_fee: 0,
    address: '',
    maps_url: '',
    logo: null,
    banner: null,
});

const stats = computed(() => [
    {
        title: t('supplier.stats.activeShops'),
        value: props.shops.length,
        hint: props.shops.length > 0 ? t('supplier.stats.liveTracking') : t('supplier.stats.noShop'),
        icon: Store,
        trendType: props.shops.length > 0 ? 'positive' : 'neutral',
    },
    {
        title: t('supplier.stats.publishedProducts'),
        value: props.publishedProductsCount,
        hint: props.publishedProductsCount > 0 ? t('supplier.stats.linkedProducts') : t('supplier.stats.noProduct'),
        icon: Package,
        trendType: props.publishedProductsCount > 0 ? 'positive' : 'neutral',
    },
    {
        title: t('supplier.stats.orders'),
        value: '-',
        hint: t('supplier.stats.pendingZero'),
        icon: ShoppingCart,
        trendType: 'neutral',
    },
    // {
    //     title: 'Revenus',
    //     value: '45 230 FCFA',
    //     hint: '+18% ce mois',
    //     icon: TrendingUp,
    //     trendType: 'positive',
    // },
]);

const openCreateDialog = () => {
    if (!canCreateShop.value) return;
    
    const userPhone = page.props.auth.user.phone || '';
    if (userPhone) {
        const country = countries.find(c => userPhone.startsWith(c.code.replace('+', '')));
        if (country) {
            selectedCode.value = country.code;
            phoneNumber.value = userPhone.substring(country.code.replace('+', '').length);
        } else {
            selectedCode.value = '+237';
            phoneNumber.value = userPhone;
        }
    } else {
        selectedCode.value = '+237';
        phoneNumber.value = '';
    }
    
    createShopDialogOpen.value = true;
};

const submitShop = () => {
    const index = selectedCode.value.replace('+', '');
    form.phone = index + phoneNumber.value.replace(/\s+/g, '');

    form.post(route('backoffice.supplier.shops.store'), {
        forceFormData: true,
        preserveScroll: true,
        onSuccess: () => {
            createShopDialogOpen.value = false;
            form.reset();
        },
    });
};

const onLogoChange = (event) => {
    form.logo = event.target.files?.[0] ?? null;
};

const onBannerChange = (event) => {
    form.banner = event.target.files?.[0] ?? null;
};

const goToShopProducts = (shop) => {
    router.visit(route('backoffice.supplier.shops.show', { shop: shop.id }));
};

const openEditDialog = (shop) => {
    shopToEdit.value = shop;
    editForm.reset();
    editForm.name = shop.name ?? '';
    editForm.description = shop.description ?? '';
    editForm.city = shop.city ?? '';
    editForm.district = shop.district ?? '';
    editForm.delivery_fee = shop.delivery_fee ?? 0;
    editForm.address = shop.address ?? '';
    editForm.maps_url = shop.maps_url ?? '';
    
    const phone = shop.phone ?? '';
    const country = countries.find(c => phone.startsWith(c.code.replace('+', '')));
    if (country) {
        editSelectedCode.value = country.code;
        editPhoneNumber.value = phone.substring(country.code.replace('+', '').length);
    } else {
        editSelectedCode.value = '+237';
        editPhoneNumber.value = phone;
    }

    editForm.phone = shop.phone ?? '';
    editForm.logo = null;
    editForm.banner = null;
    editShopDialogOpen.value = true;
};

const onEditLogoChange = (event) => {
    editForm.logo = event.target.files?.[0] ?? null;
};

const onEditBannerChange = (event) => {
    editForm.banner = event.target.files?.[0] ?? null;
};

const submitShopUpdate = () => {
    if (!shopToEdit.value) return;

    const index = editSelectedCode.value.replace('+', '');
    editForm.phone = index + editPhoneNumber.value.replace(/\s+/g, '');

    editForm
        .transform((data) => ({ ...data, _method: 'put' }))
        .post(route('backoffice.supplier.shops.update', { shop: shopToEdit.value.id }), {
            forceFormData: true,
            preserveScroll: true,
            onSuccess: () => {
                editShopDialogOpen.value = false;
                shopToEdit.value = null;
                editForm.reset();
            },
            onFinish: () => {
                editForm.transform((data) => data);
            },
        });
};
</script>

<template>
    <!-- Exemple: page Inertia principale du dashboard supplier -->
    <Head :title="$t('supplier.dashboardTitle')" />

    <SupplierLayout
        :title="$t('supplier.spaceTitle')"
        :subtitle="$t('supplier.spaceSubtitle')"
        active-route="backoffice.supplier.dashboard"
        :can-create-shop="canCreateShop"
        @create-shop="openCreateDialog"
    >
        <template #content>
            <StatsOverview :stats="stats" :loading="loading" />

            <ShopsGrid
                :shops="shops"
                :loading="loading"
                :can-create-shop="canCreateShop"
                @create-shop="openCreateDialog"
                @view-shop="goToShopProducts"
                @edit-shop="openEditDialog"
            />
        </template>
    </SupplierLayout>

    <Dialog :open="createShopDialogOpen" @update:open="createShopDialogOpen = $event">
        <DialogScrollContent class="sm:max-w-lg">
            <DialogHeader>
                <DialogTitle>{{ $t('supplier.createShopTitle') }}</DialogTitle>
                <DialogDescription>
                    {{ $t('supplier.createShopDescription') }}
                </DialogDescription>
            </DialogHeader>
                <div class="max-h-[70vh] overflow-y-auto pr-2">
                    <form id="create-shop-dashboard-form" class="space-y-4" @submit.prevent="submitShop">
                <div class="space-y-2">
                    <Label for="shop-name">{{ $t('supplier.shopName') }}</Label>
                    <Input id="shop-name" v-model="form.name" type="text" required />
                    <p v-if="form.errors.name" class="text-sm text-destructive">{{ form.errors.name }}</p>
                </div>

                <div class="grid gap-4 sm:grid-cols-2">
                    <div class="space-y-2">
                        <Label for="shop-city">{{ $t('supplier.city') }}</Label>
                        <Input id="shop-city" v-model="form.city" type="text" required />
                        <p v-if="form.errors.city" class="text-sm text-destructive">{{ form.errors.city }}</p>
                    </div>

                    <div class="space-y-2">
                        <Label for="shop-district">{{ $t('supplier.district') }}</Label>
                        <Input id="shop-district" v-model="form.district" type="text" required />
                        <p v-if="form.errors.district" class="text-sm text-destructive">{{ form.errors.district }}</p>
                    </div>
                </div>

                <ShopDeliveryFields :form="form" id-prefix="create" />

                <div class="space-y-2">
                    <Label for="shop-phone">Numéro de téléphone</Label>
                    <div class="flex gap-2">
                        <select
                            v-model="selectedCode"
                            class="w-24 shrink-0 rounded-md border border-input bg-background pl-2 pr-7 text-base text-foreground shadow-sm focus:border-ring focus:ring-ring sm:w-36 sm:text-sm"
                        >
                            <option v-for="country in countries" :key="country.code" :value="country.code">
                                {{ country.code }} ({{ country.name }})
                            </option>
                        </select>
                        <Input id="shop-phone" v-model="phoneNumber" type="tel" inputmode="tel" autocomplete="tel-national" class="h-10 min-w-0 flex-1 text-base tracking-wider sm:text-sm" placeholder="6XXXXXXXX" required />
                    </div>
                    <p v-if="form.errors.phone" class="text-sm text-destructive">{{ form.errors.phone }}</p>
                </div>

                <div class="space-y-2">
                    <Label for="shop-description">{{ $t('common.description') }}</Label>
                    <Textarea id="shop-description" v-model="form.description" rows="4" />
                    <p v-if="form.errors.description" class="text-sm text-destructive">{{ form.errors.description }}</p>
                </div>

                <div class="space-y-2">
                    <Label for="shop-logo">{{ $t('supplier.shopLogo') }}</Label>
                    <Input id="shop-logo" type="file" accept="image/*" @change="onLogoChange" />
                    <p class="text-xs text-muted-foreground">{{ $t('supplier.imageHint') }}</p>
                    <p v-if="form.errors.logo" class="text-sm text-destructive">{{ form.errors.logo }}</p>
                </div>

                <div class="space-y-2">
                    <Label for="shop-banner">Bannière de la boutique</Label>
                    <Input id="shop-banner" type="file" accept="image/*" @change="onBannerChange" />
                    <p class="text-xs text-muted-foreground">Image large en haut de votre page boutique (format paysage conseillé).</p>
                    <p v-if="form.errors.banner" class="text-sm text-destructive">{{ form.errors.banner }}</p>
                </div>

                </form>
            </div>

            <DialogFooter class="gap-2 sm:gap-0">
                    <Button type="button" variant="outline" @click="createShopDialogOpen = false">
                        {{ $t('common.cancel') }}
                    </Button>
                    <Button type="submit" form="create-shop-dashboard-form" :disabled="form.processing">
                        {{ form.processing ? $t('common.saving') : $t('supplier.createShop') }}
                    </Button>
                </DialogFooter>
        </DialogScrollContent>
    </Dialog>

    <Dialog :open="editShopDialogOpen" @update:open="editShopDialogOpen = $event">
        <DialogScrollContent class="sm:max-w-lg">
            <DialogHeader>
                <DialogTitle>{{ $t('supplier.editShopTitle') }}</DialogTitle>
                <DialogDescription>
                    {{ $t('supplier.editShopDescription') }}
                </DialogDescription>
            </DialogHeader>
            <div class="max-h-[70vh] overflow-y-auto pr-2">
                <form id="edit-shop-dashboard-form" class="space-y-4" @submit.prevent="submitShopUpdate">
                <div class="space-y-2">
                    <Label for="edit-shop-name">{{ $t('supplier.shopName') }}</Label>
                    <Input id="edit-shop-name" v-model="editForm.name" type="text" required />
                    <p v-if="editForm.errors.name" class="text-sm text-destructive">{{ editForm.errors.name }}</p>
                </div>

                <div class="grid gap-4 sm:grid-cols-2">
                    <div class="space-y-2">
                        <Label for="edit-shop-city">{{ $t('supplier.city') }}</Label>
                        <Input id="edit-shop-city" v-model="editForm.city" type="text" required />
                        <p v-if="editForm.errors.city" class="text-sm text-destructive">{{ editForm.errors.city }}</p>
                    </div>

                    <div class="space-y-2">
                        <Label for="edit-shop-district">{{ $t('supplier.district') }}</Label>
                        <Input id="edit-shop-district" v-model="editForm.district" type="text" required />
                        <p v-if="editForm.errors.district" class="text-sm text-destructive">{{ editForm.errors.district }}</p>
                    </div>
                </div>

                <ShopDeliveryFields :form="editForm" id-prefix="edit" />

                <div class="space-y-2">
                    <Label for="edit-shop-phone">Numéro de téléphone</Label>
                    <div class="flex gap-2">
                        <select
                            v-model="editSelectedCode"
                            class="w-24 shrink-0 rounded-md border border-input bg-background pl-2 pr-7 text-base text-foreground shadow-sm focus:border-ring focus:ring-ring sm:w-36 sm:text-sm"
                        >
                            <option v-for="country in countries" :key="country.code" :value="country.code">
                                {{ country.code }} ({{ country.name }})
                            </option>
                        </select>
                        <Input id="edit-shop-phone" v-model="editPhoneNumber" type="tel" inputmode="tel" autocomplete="tel-national" class="h-10 min-w-0 flex-1 text-base tracking-wider sm:text-sm" placeholder="6XXXXXXXX" required />
                    </div>
                    <p v-if="editForm.errors.phone" class="text-sm text-destructive">{{ editForm.errors.phone }}</p>
                </div>

                <div class="space-y-2">
                    <Label for="edit-shop-description">{{ $t('common.description') }}</Label>
                    <Textarea id="edit-shop-description" v-model="editForm.description" rows="4" />
                    <p v-if="editForm.errors.description" class="text-sm text-destructive">{{ editForm.errors.description }}</p>
                </div>

                <div class="space-y-2">
                    <Label for="edit-shop-logo">{{ $t('supplier.shopLogoOptional') }}</Label>
                    <Input id="edit-shop-logo" type="file" accept="image/*" @change="onEditLogoChange" />
                    <p class="text-xs text-muted-foreground">{{ $t('supplier.imageHint') }}</p>
                    <p v-if="editForm.errors.logo" class="text-sm text-destructive">{{ editForm.errors.logo }}</p>
                </div>

                <div class="space-y-2">
                    <Label for="edit-shop-banner">Bannière (optionnel)</Label>
                    <div v-if="shopToEdit?.banner_url" class="overflow-hidden rounded-lg border border-border">
                        <img :src="shopToEdit.banner_url" alt="Bannière actuelle" class="h-20 w-full object-cover" />
                    </div>
                    <Input id="edit-shop-banner" type="file" accept="image/*" @change="onEditBannerChange" />
                    <p class="text-xs text-muted-foreground">Image large en haut de votre page boutique.</p>
                    <p v-if="editForm.errors.banner" class="text-sm text-destructive">{{ editForm.errors.banner }}</p>
                </div>

                </form>
            </div>

            <DialogFooter class="gap-2 sm:gap-0">
                    <Button type="button" variant="outline" @click="editShopDialogOpen = false">
                        {{ $t('common.cancel') }}
                    </Button>
                    <Button type="submit" form="edit-shop-dashboard-form" :disabled="editForm.processing">
                        {{ editForm.processing ? $t('common.saving') : $t('supplier.updateShop') }}
                    </Button>
                </DialogFooter>
        </DialogScrollContent>
    </Dialog>
</template>
