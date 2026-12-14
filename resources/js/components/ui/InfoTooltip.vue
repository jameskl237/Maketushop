<script setup>
import { Info, X } from 'lucide-vue-next';
import { nextTick, onBeforeUnmount, ref, useId, watch } from 'vue';
import { cn } from '@/lib/utils';

const props = defineProps({
    text: { type: String, required: true },
    label: { type: String, default: '' },
    class: { type: null, required: false },
});

const open = ref(false);
const trigger = ref(null);
const popover = ref(null);
const position = ref({ top: 0, left: 0, width: 288 });
const id = `tooltip-${useId()}`;

const place = () => {
    if (!trigger.value || typeof window === 'undefined') {
        return;
    }

    const margin = 12;
    const rect = trigger.value.getBoundingClientRect();
    const width = Math.min(320, window.innerWidth - margin * 2);
    const left = Math.max(margin, Math.min(rect.left, window.innerWidth - width - margin));
    const top = Math.min(rect.bottom + 8, window.innerHeight - 80);

    position.value = { top, left, width };
};

const show = async () => {
    open.value = true;
    await nextTick();
    place();
};

const hide = () => {
    open.value = false;
};

const toggle = () => {
    if (open.value) {
        hide();
    } else {
        show();
    }
};

const onPointerDown = (event) => {
    const insideTrigger = trigger.value?.contains(event.target);
    const insidePopover = popover.value?.contains(event.target);

    if (open.value && !insideTrigger && !insidePopover) {
        hide();
    }
};

const onKeydown = (event) => {
    if (event.key === 'Escape') {
        hide();
    }
};

const onViewportChange = () => {
    if (open.value) {
        place();
    }
};

watch(open, (value) => {
    if (value) {
        document.addEventListener('pointerdown', onPointerDown);
        document.addEventListener('keydown', onKeydown);
        window.addEventListener('resize', onViewportChange);
        window.addEventListener('scroll', onViewportChange, true);
    } else {
        document.removeEventListener('pointerdown', onPointerDown);
        document.removeEventListener('keydown', onKeydown);
        window.removeEventListener('resize', onViewportChange);
        window.removeEventListener('scroll', onViewportChange, true);
    }
});

onBeforeUnmount(() => {
    document.removeEventListener('pointerdown', onPointerDown);
    document.removeEventListener('keydown', onKeydown);
    window.removeEventListener('resize', onViewportChange);
    window.removeEventListener('scroll', onViewportChange, true);
});
</script>

<template>
    <span :class="cn('relative inline-flex align-middle', props.class)">
        <button
            ref="trigger"
            type="button"
            class="inline-flex h-6 w-6 shrink-0 items-center justify-center rounded-full text-muted-foreground transition-colors hover:bg-muted hover:text-foreground focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-ring"
            :aria-label="label || text"
            :aria-expanded="open"
            :aria-describedby="open ? id : undefined"
            @click.stop="toggle"
        >
            <Info class="h-3.5 w-3.5" aria-hidden="true" />
        </button>
        <Teleport to="body">
            <div
                v-if="open"
                :id="id"
                ref="popover"
                role="dialog"
                aria-modal="false"
                class="fixed z-[100] rounded-xl border border-border bg-popover p-3 text-left text-xs font-normal leading-relaxed text-popover-foreground shadow-xl"
                :style="{ top: `${position.top}px`, left: `${position.left}px`, width: `${position.width}px` }"
            >
                <div class="flex items-start gap-2">
                    <p class="min-w-0 flex-1">{{ text }}</p>
                    <button
                        type="button"
                        class="-mr-1 -mt-1 inline-flex h-6 w-6 shrink-0 items-center justify-center rounded-md text-muted-foreground hover:bg-muted hover:text-foreground focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-ring"
                        :aria-label="$t('common.close')"
                        @click.stop="hide"
                    >
                        <X class="h-3.5 w-3.5" aria-hidden="true" />
                    </button>
                </div>
            </div>
        </Teleport>
    </span>
</template>
