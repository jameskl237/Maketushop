<script setup>
import { Card, CardContent } from '@/components/ui/card';
import { BarChart3, ChevronDown, ChevronUp, Compass, FileText, Inbox, Megaphone, Rocket, Settings, Users } from 'lucide-vue-next';
import { ref } from 'vue';

const props = defineProps({
    defaultOpen: { type: Boolean, default: false },
});

const open = ref(props.defaultOpen);

const items = [
    { key: 'activation', icon: Rocket },
    { key: 'inbox', icon: Inbox },
    { key: 'clients', icon: Users },
    { key: 'templates', icon: FileText },
    { key: 'campaigns', icon: Megaphone },
    { key: 'settings', icon: Settings },
    { key: 'stats', icon: BarChart3 },
];
</script>

<template>
    <Card class="border-primary/20 bg-primary/5">
        <CardContent class="p-3 sm:p-4">
            <button
                type="button"
                class="flex w-full items-center justify-between gap-3 text-left"
                :aria-expanded="open"
                @click="open = !open"
            >
                <span class="flex items-center gap-2 text-sm font-semibold">
                    <Compass class="h-4 w-4 text-primary" />
                    {{ $t('supplier.assistant.guideTitle') }}
                </span>
                <ChevronUp v-if="open" class="h-4 w-4 shrink-0 text-muted-foreground" />
                <ChevronDown v-else class="h-4 w-4 shrink-0 text-muted-foreground" />
            </button>

            <p class="mt-1 text-xs text-muted-foreground">{{ $t('supplier.assistant.guideIntro') }}</p>

            <template v-if="open">
                <ul class="mt-3 space-y-2">
                    <li
                        v-for="item in items"
                        :key="item.key"
                        class="flex items-start gap-2.5 rounded-lg bg-background/70 p-2.5"
                    >
                        <span class="mt-0.5 rounded-md bg-primary/10 p-1.5 text-primary">
                            <component :is="item.icon" class="h-3.5 w-3.5" />
                        </span>
                        <span class="min-w-0">
                            <span class="block text-sm font-medium">{{ $t(`supplier.assistant.tab${item.key.charAt(0).toUpperCase()}${item.key.slice(1)}`) }}</span>
                            <span class="block text-xs text-muted-foreground">{{ $t(`supplier.assistant.guide${item.key.charAt(0).toUpperCase()}${item.key.slice(1)}Desc`) }}</span>
                        </span>
                    </li>
                </ul>
                <p class="mt-3 rounded-lg bg-background/70 p-2.5 text-xs text-muted-foreground">
                    {{ $t('supplier.assistant.guideTip') }}
                </p>
            </template>
        </CardContent>
    </Card>
</template>
