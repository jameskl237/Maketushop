<script setup>
import { Link } from '@inertiajs/vue3';
import { BarChart3, FileText, Inbox, Megaphone, Rocket, Settings, Users } from 'lucide-vue-next';
import { computed } from 'vue';

const props = defineProps({
    shopId: { type: Number, required: true },
    active: { type: String, required: true },
    // Avant la connexion WhatsApp, seuls l'activation et les paramètres ont un sens.
    connected: { type: Boolean, default: true },
});

const tabs = [
    { key: 'activation', labelKey: 'tabActivation', tipKey: 'tipTabActivation', route: 'backoffice.supplier.assistant.show', icon: Rocket },
    { key: 'inbox', labelKey: 'tabInbox', tipKey: 'tipTabInbox', route: 'backoffice.supplier.assistant.inbox.index', needsConnection: true, icon: Inbox },
    { key: 'clients', labelKey: 'tabClients', tipKey: 'tipTabClients', route: 'backoffice.supplier.assistant.clients.index', needsConnection: true, icon: Users },
    { key: 'templates', labelKey: 'tabTemplates', tipKey: 'tipTabTemplates', route: 'backoffice.supplier.assistant.templates.index', needsConnection: true, icon: FileText },
    { key: 'campaigns', labelKey: 'tabCampaigns', tipKey: 'tipTabCampaigns', route: 'backoffice.supplier.assistant.campaigns.index', needsConnection: true, icon: Megaphone },
    { key: 'settings', labelKey: 'tabSettings', tipKey: 'tipTabSettings', route: 'backoffice.supplier.assistant.settings.edit', icon: Settings },
    { key: 'stats', labelKey: 'tabStats', tipKey: 'tipTabStats', route: 'backoffice.supplier.assistant.stats', icon: BarChart3 },
];

const visibleTabs = computed(() => tabs.filter((tab) => props.connected || !tab.needsConnection));
</script>

<template>
    <nav
        class="-mx-4 flex gap-1 overflow-x-auto border-b border-border px-4 [-ms-overflow-style:none] [scrollbar-width:none] sm:mx-0 sm:flex-wrap sm:overflow-visible sm:px-0 [&::-webkit-scrollbar]:hidden"
        :aria-label="$t('supplier.assistantNav')"
    >
        <Link prefetch
            v-for="tab in visibleTabs"
            :key="tab.key"
            :href="route(tab.route, shopId)"
            :title="$t(`supplier.assistant.${tab.tipKey}`)"
            :aria-current="active === tab.key ? 'page' : undefined"
            class="flex min-h-[2.75rem] shrink-0 items-center gap-1.5 whitespace-nowrap border-b-2 px-3 py-2 text-sm"
            :class="active === tab.key ? 'border-primary font-medium text-primary' : 'border-transparent text-muted-foreground hover:text-foreground'"
        >
            <component :is="tab.icon" class="h-4 w-4" aria-hidden="true" />
            {{ $t(`supplier.assistant.${tab.labelKey}`) }}
        </Link>
    </nav>
</template>
