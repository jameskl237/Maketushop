<script setup>
import SupplierLayout from '@/Layouts/SupplierLayout.vue';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import CopyShopLinkButton from '@/components/supplier/CopyShopLinkButton.vue';
import FormAiAssistant from '@/components/supplier/FormAiAssistant.vue';
import { Card, CardContent, CardHeader, CardTitle } from '@/components/ui/card';
import {
    Dialog,
    DialogScrollContent,
    DialogDescription,
    DialogFooter,
    DialogHeader,
    DialogTitle,
} from '@/components/ui/dialog';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { Textarea } from '@/components/ui/textarea';
import axios from 'axios';
import { Head, Link, router, useForm } from '@inertiajs/vue3';
import { Boxes, Eye, FolderTree, Package, Plus, Search, Store, Trash2, X } from 'lucide-vue-next';
import { computed, ref } from 'vue';
import { useI18n } from 'vue-i18n';

const props = defineProps({
    shop: {
        type: Object,
        required: true,
    },
    products: {
        type: Array,
        default: () => [],
    },
    categories: {
        type: Array,
        default: () => [],
    },
});

const addProductDialogOpen = ref(false);
const deleteProductDialogOpen = ref(false);
const searchQuery = ref('');
const availableCategories = ref([...(props.categories ?? [])]);
const categoriesLoading = ref(false);
const productToDelete = ref(null);
const { t } = useI18n();

const form = useForm({
    name: '',
    description: '',
    long_description: '',
    price: '',
    promotion_price: '',
    quantity: '',
    origin: 'local',
    in_stock: true,
    category_id: '',
    medias: [],
});

const filteredProducts = computed(() => {
    const q = searchQuery.value.trim().toLowerCase();
    if (!q) return props.products;

    return props.products.filter((product) => {
        const values = [
            product.name,
            product.code,
            product.description,
            product.long_description,
            product.price,
            product.promotion_price,
            product.quantity,
            product.origin,
            product.in_stock ? t('supplier.inStock').toLowerCase() : t('supplier.outOfStock').toLowerCase(),
            product.category?.name,
        ]
            .filter(Boolean)
            .join(' ')
            .toLowerCase();

        return values.includes(q);
    });
});

const productsCount = computed(() => props.products.length);

const dominantCategory = computed(() => {
    const counts = new Map();
    for (const product of props.products) {
        const categoryName = product.category?.name ?? t('supplier.noCategory');
        counts.set(categoryName, (counts.get(categoryName) ?? 0) + 1);
    }

    if (counts.size === 0) return t('supplier.none');

    let dominant = t('supplier.none');
    let max = 0;
    for (const [name, count] of counts.entries()) {
        if (count > max) {
            dominant = name;
            max = count;
        }
    }

    return dominant;
});

const mediaCount = computed(() =>
    props.products.reduce((total, product) => total + (product.medias?.length ?? 0), 0),
);

// Champs remplis par l'IA, mis en évidence jusqu'à l'enregistrement.
const aiFilled = ref([]);
const aiClass = (field) => (aiFilled.value.includes(field) ? 'ring-2 ring-primary/50 bg-primary/5' : '');

// On ajoute les fichiers au lieu de remplacer la liste : la photo envoyée à l'IA y est déjà.
const onMediaChange = (event) => {
    form.medias = [...form.medias, ...Array.from(event.target.files ?? [])];
    event.target.value = '';
};

const removeMedia = (index) => {
    form.medias = form.medias.filter((_, i) => i !== index);
};

const loadCategories = async () => {
    categoriesLoading.value = true;
    try {
        const { data } = await axios.get(route('backoffice.supplier.categories.index'));
        availableCategories.value = data.categories ?? availableCategories.value;
    } catch {
        // On garde les catégories déjà fournies par la page.
    } finally {
        categoriesLoading.value = false;
    }
};

const openAddProductModal = async () => {
    addProductDialogOpen.value = true;
    await loadCategories();
};

const submitProduct = () => {
    form.post(route('backoffice.supplier.shops.products.store', { shop: props.shop.id }), {
        forceFormData: true,
        preserveScroll: true,
        onSuccess: () => {
            addProductDialogOpen.value = false;
            form.reset();
            aiFilled.value = [];
        },
    });
};

const goToProductShow = (product) => {
    router.visit(route('backoffice.supplier.shops.products.show', { shop: props.shop.id, product: product.id }));
};

const requestDeleteProduct = (product) => {
    productToDelete.value = product;
    deleteProductDialogOpen.value = true;
};

const confirmDeleteProduct = () => {
    if (!productToDelete.value) return;

    router.delete(route('backoffice.supplier.shops.products.destroy', { shop: props.shop.id, product: productToDelete.value.id }), {
        preserveScroll: true,
        onFinish: () => {
            deleteProductDialogOpen.value = false;
            productToDelete.value = null;
        },
    });
};
</script>

<template>
    <Head :title="`${t('supplier.shop')} - ${shop.name}`" />

    <SupplierLayout
        :title="shop.name"
        :subtitle="`${shop.city} - ${shop.district}`"
        active-route="backoffice.supplier.dashboard"
        :can-create-shop="false"
    >
        <template #content>
            <div class="min-w-0 max-w-full space-y-6 overflow-x-hidden">
                <div class="flex flex-col gap-3 sm:flex-row sm:items-center sm:justify-between">
                    <Link :href="route('backoffice.supplier.dashboard')" class="text-sm text-muted-foreground hover:text-foreground">
                        {{ t('supplier.backToDashboard') }}
                    </Link>
                    <Button class="w-full gap-2 sm:w-auto" @click="openAddProductModal">
                        <Plus class="h-4 w-4" />
                        {{ t('supplier.addProduct') }}
                    </Button>
                </div>

                <div class="grid min-w-0 gap-3 grid-cols-2 md:grid-cols-4">
                    <Card>
                        <CardContent class="p-3">
                            <div class="flex items-center justify-between">
                                <div>
                                    <p class="text-sm text-muted-foreground">{{ t('supplier.productCount') }}</p>
                                    <p class="mt-1 text-xl font-semibold">{{ productsCount }}</p>
                                </div>
                                <Package class="h-5 w-5 text-primary" />
                            </div>
                        </CardContent>
                    </Card>
                    <Card>
                        <CardContent class="p-3">
                            <div class="flex items-center justify-between">
                                <div>
                                    <p class="text-sm text-muted-foreground">{{ t('supplier.dominantCategory') }}</p>
                                    <p class="mt-1 text-sm font-semibold">{{ dominantCategory }}</p>
                                </div>
                                <FolderTree class="h-5 w-5 text-primary" />
                            </div>
                        </CardContent>
                    </Card>
                    <Card>
                        <CardContent class="p-3">
                            <div class="flex items-center justify-between">
                                <div>
                                    <p class="text-sm text-muted-foreground">{{ t('supplier.uploadedMedia') }}</p>
                                    <p class="mt-1 text-xl font-semibold">{{ mediaCount }}</p>
                                </div>
                                <Boxes class="h-5 w-5 text-primary" />
                            </div>
                        </CardContent>
                    </Card>
                    <Card>
                        <CardContent class="p-3">
                            <div class="flex items-center justify-between">
                                <div>
                                    <p class="text-sm text-muted-foreground">{{ t('supplier.shop') }}</p>
                                    <p class="mt-1 text-sm font-semibold line-clamp-1">{{ shop.name }}</p>
                                </div>
                                <Store class="h-5 w-5 text-primary" />
                            </div>
                        </CardContent>
                    </Card>
                </div>

                <Card class="min-w-0 max-w-full">
                    <CardHeader>
                        <CardTitle>{{ t('supplier.products') }}</CardTitle>
                    </CardHeader>
                    <CardContent class="min-w-0 max-w-full space-y-4 overflow-x-hidden">
                        <div class="relative">
                            <Search class="absolute left-3 top-1/2 h-4 w-4 -translate-y-1/2 text-muted-foreground" />
                            <Input
                                v-model="searchQuery"
                                type="text"
                                class="pl-9"
                                :placeholder="t('supplier.searchProductsPlaceholder')"
                                :aria-label="t('supplier.searchProductsAria')"
                            />
                        </div>

                        <div v-if="filteredProducts.length === 0" class="rounded-lg border border-dashed border-border p-8 text-center text-sm text-muted-foreground">
                            {{ t('supplier.noProductsFound') }}
                        </div>

                        <div v-else class="w-full max-w-full overflow-x-auto overscroll-x-contain rounded-lg border border-border">
                            <table class="min-w-[900px] text-sm">
                                <thead class="bg-muted/40">
                                    <tr class="text-left">
                                        <th class="px-4 py-3 font-medium">{{ t('supplier.code') }}</th>
                                        <th class="px-4 py-3 font-medium">{{ t('supplier.name') }}</th>
                                        <th class="px-4 py-3 font-medium">{{ t('supplier.category') }}</th>
                                        <th class="px-4 py-3 font-medium">{{ t('supplier.price') }}</th>
                                        <th class="px-4 py-3 font-medium">{{ t('supplier.stock') }}</th>
                                        <th class="px-4 py-3 font-medium">{{ t('supplier.quantityLabel') }}</th>
                                        <th class="px-4 py-3 font-medium">{{ t('supplier.medias') }}</th>
                                        <th class="px-4 py-3 font-medium">{{ t('supplier.actions') }}</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    <tr
                                        v-for="product in filteredProducts"
                                        :key="product.id"
                                        class="border-t border-border transition-all duration-300 hover:bg-muted/30"
                                    >
                                        <td class="px-4 py-3 font-medium">{{ product.code }}</td>
                                        <td class="px-4 py-3">
                                            <div class="font-medium">{{ product.name }}</div>
                                            <div class="line-clamp-1 text-xs text-muted-foreground">
                                                {{ product.description || '-' }}
                                            </div>
                                        </td>
                                        <td class="px-4 py-3">{{ product.category?.name || t('supplier.noCategory') }}</td>
                                        <td class="px-4 py-3">{{ $fcfa(product.price) }}</td>
                                        <td class="px-4 py-3">
                                            <Badge :variant="product.in_stock ? 'secondary' : 'outline'">
                                                {{ product.in_stock ? t('supplier.inStock') : t('supplier.outOfStock') }}
                                            </Badge>
                                        </td>
                                        <td class="px-4 py-3">{{ product.quantity }}</td>
                                        <td class="px-4 py-3">{{ product.medias?.length ?? 0 }}</td>
                                        <td class="px-4 py-3">
                                            <div class="flex items-center gap-2">
                                                <Button
                                                    variant="outline"
                                                    size="icon"
                                                    :aria-label="t('supplier.viewProductAria')"
                                                    @click="goToProductShow(product)"
                                                >
                                                    <Eye class="h-4 w-4" />
                                                </Button>
                                                <Button
                                                    variant="outline"
                                                    size="icon"
                                                    :aria-label="t('supplier.deleteProductAria')"
                                                    @click="requestDeleteProduct(product)"
                                                >
                                                    <Trash2 class="h-4 w-4 text-destructive" />
                                                </Button>
                                            </div>
                                        </td>
                                    </tr>
                                </tbody>
                            </table>
                        </div>
                    </CardContent>
                </Card>
            </div>
        </template>
    </SupplierLayout>

    <Dialog :open="addProductDialogOpen" @update:open="addProductDialogOpen = $event">
        <DialogScrollContent class="max-h-[90vh] overflow-y-auto sm:max-w-3xl">
            <DialogHeader>
                <DialogTitle>{{ t('supplier.addProductTitle') }}</DialogTitle>
                <DialogDescription>
                    {{ t('supplier.addProductDescription') }}
                </DialogDescription>
            </DialogHeader>

            <form class="space-y-4" @submit.prevent="submitProduct">
                <FormAiAssistant v-model:highlighted="aiFilled" kind="product" :shop-id="shop.id" :form="form" attach-photo />

                <div class="grid gap-4 sm:grid-cols-2">
                    <div class="space-y-2 sm:col-span-2">
                        <Label for="product-name">{{ t('supplier.name') }}</Label>
                        <Input id="product-name" v-model="form.name" type="text" required :class="aiClass('name')" />
                        <p v-if="form.errors.name" class="text-sm text-destructive">{{ form.errors.name }}</p>
                    </div>

                    <div class="space-y-2">
                        <Label for="product-category">{{ t('supplier.category') }}</Label>
                        <select
                            id="product-category"
                            v-model="form.category_id"
                            class="h-10 w-full rounded-md border border-input bg-background px-3 text-sm"
                            :class="aiClass('category_id')"
                        >
                            <option value="">{{ t('supplier.noCategory') }}</option>
                            <option v-for="category in availableCategories" :key="category.id" :value="category.id">
                                {{ category.name }}
                            </option>
                        </select>
                        <p v-if="categoriesLoading" class="text-xs text-muted-foreground">{{ t('supplier.loadingCategories') }}</p>
                        <p v-else-if="availableCategories.length === 0" class="text-xs text-muted-foreground">
                            {{ t('supplier.noCategoriesAvailable') }}
                        </p>
                        <p v-if="form.errors.category_id" class="text-sm text-destructive">{{ form.errors.category_id }}</p>
                    </div>

                    <div class="space-y-2">
                        <Label for="product-origin">{{ t('supplier.origin') }}</Label>
                        <select
                            id="product-origin"
                            v-model="form.origin"
                            class="h-10 w-full rounded-md border border-input bg-background px-3 text-sm"
                            :class="aiClass('origin')"
                        >
                            <option value="local">{{ t('supplier.local') }}</option>
                            <option value="imported">{{ t('supplier.imported') }}</option>
                        </select>
                        <p v-if="form.errors.origin" class="text-sm text-destructive">{{ form.errors.origin }}</p>
                    </div>

                    <div class="space-y-2">
                        <Label for="product-price">{{ t('supplier.price') }}</Label>
                        <Input id="product-price" v-model="form.price" type="number" min="0" step="0.01" required :class="aiClass('price')" />
                        <p v-if="form.errors.price" class="text-sm text-destructive">{{ form.errors.price }}</p>
                    </div>

                    <div class="space-y-2">
                        <Label for="product-promo-price">{{ t('supplier.promoPrice') }}</Label>
                        <Input id="product-promo-price" v-model="form.promotion_price" type="number" min="0" step="0.01" :class="aiClass('promotion_price')" />
                        <p v-if="form.errors.promotion_price" class="text-sm text-destructive">
                            {{ form.errors.promotion_price }}
                        </p>
                    </div>

                    <div class="space-y-2">
                        <Label for="product-quantity">{{ t('supplier.quantityLabel') }}</Label>
                        <Input id="product-quantity" v-model="form.quantity" type="number" min="0" step="0.01" required :class="aiClass('quantity')" />
                        <p v-if="form.errors.quantity" class="text-sm text-destructive">{{ form.errors.quantity }}</p>
                    </div>

                    <div class="space-y-2">
                        <Label for="product-stock">{{ t('supplier.availability') }}</Label>
                        <select
                            id="product-stock"
                            v-model="form.in_stock"
                            class="h-10 w-full rounded-md border border-input bg-background px-3 text-sm"
                            :class="aiClass('in_stock')"
                        >
                            <option :value="true">{{ t('supplier.inStock') }}</option>
                            <option :value="false">{{ t('supplier.outOfStock') }}</option>
                        </select>
                        <p v-if="form.errors.in_stock" class="text-sm text-destructive">{{ form.errors.in_stock }}</p>
                    </div>
                </div>

                <div class="space-y-2">
                    <Label for="product-description">{{ t('supplier.shortDescription') }}</Label>
                    <Input id="product-description" v-model="form.description" type="text" :class="aiClass('description')" />
                    <p v-if="form.errors.description" class="text-sm text-destructive">{{ form.errors.description }}</p>
                </div>

                <div class="space-y-2">
                    <Label for="product-long-description">{{ t('supplier.longDescription') }}</Label>
                    <Textarea id="product-long-description" v-model="form.long_description" rows="6" :class="aiClass('long_description')" />
                    <p v-if="form.errors.long_description" class="text-sm text-destructive">
                        {{ form.errors.long_description }}
                    </p>
                </div>

                <div class="space-y-2">
                    <Label for="product-medias">{{ t('supplier.productMediasLabel') }}</Label>
                    <Input
                        id="product-medias"
                        type="file"
                        multiple
                        accept="image/*,video/*"
                        @change="onMediaChange"
                    />
                    <p class="text-xs text-muted-foreground">
                        {{ t('supplier.mediaHint') }}
                    </p>
                    <ul v-if="form.medias.length" class="space-y-1 text-xs">
                        <li
                            v-for="(file, index) in form.medias"
                            :key="`${file.name}-${index}`"
                            class="flex items-center justify-between gap-2 rounded-md border border-border px-2 py-1"
                        >
                            <span class="truncate">{{ file.name }}</span>
                            <button
                                type="button"
                                class="text-muted-foreground hover:text-destructive"
                                :aria-label="t('common.delete')"
                                @click="removeMedia(index)"
                            >
                                <X class="h-3.5 w-3.5" />
                            </button>
                        </li>
                    </ul>
                    <p v-if="form.errors.medias" class="text-sm text-destructive">{{ form.errors.medias }}</p>
                    <p v-if="form.errors['medias.0']" class="text-sm text-destructive">{{ form.errors['medias.0'] }}</p>
                </div>

                <DialogFooter class="gap-2 sm:gap-0">
                    <Button type="button" variant="outline" @click="addProductDialogOpen = false">{{ t('common.cancel') }}</Button>
                    <Button type="submit" :disabled="form.processing">
                        {{ form.processing ? t('supplier.creating') : t('supplier.createProduct') }}
                    </Button>
                </DialogFooter>
            </form>
    </DialogScrollContent>
    </Dialog>

    <Dialog :open="deleteProductDialogOpen" @update:open="deleteProductDialogOpen = $event">
        <DialogScrollContent class="sm:max-w-md">
            <DialogHeader>
                <DialogTitle>{{ t('supplier.deleteConfirmTitle') }}</DialogTitle>
                <DialogDescription>
                    {{ t('supplier.deleteProductConfirmDescription', { product: productToDelete?.name ?? t('supplier.thisProduct') }) }}
                </DialogDescription>
            </DialogHeader>

            <DialogFooter class="gap-2 sm:gap-0">
                <Button
                    type="button"
                    variant="outline"
                    @click="deleteProductDialogOpen = false"
                >
                    {{ t('common.cancel') }}
                </Button>
                <Button
                    type="button"
                    variant="destructive"
                    @click="confirmDeleteProduct"
                >
                    {{ t('common.delete') }}
                </Button>
            </DialogFooter>
    </DialogScrollContent>
    </Dialog>
</template>
