<script setup>
import { computed, nextTick, onMounted, onUnmounted, ref, watch } from 'vue';

const props = defineProps({
    align: {
        type: String,
        default: 'right',
    },
    width: {
        type: String,
        default: '48',
    },
    offset: {
        type: Number,
        default: 6,
    },
    placement: {
        type: String,
        default: 'bottom',
    },
    contentClasses: {
        type: String,
        default: 'py-1 bg-white',
    },
});

const open = ref(false);
const triggerRef = ref(null);
const panelRef = ref(null);
const position = ref({ top: 0, left: 0, width: 0, placement: 'bottom' });

const panelWidth = computed(() => Number(props.width) * 4);

const updatePosition = () => {
    const trigger = triggerRef.value;
    if (!trigger) return;

    const rect = trigger.getBoundingClientRect();
    const width = panelRef.value?.offsetWidth || panelWidth.value;
    const height = panelRef.value?.offsetHeight || 0;
    const margin = 8;

    let left;
    if (props.align === 'left') {
        left = rect.left;
    } else if (props.align === 'center') {
        left = rect.left + rect.width / 2 - width / 2;
    } else {
        left = rect.right - width;
    }
    left = Math.max(margin, Math.min(left, window.innerWidth - width - margin));

    let top = rect.bottom + props.offset;
    let placement = 'bottom';

    // Balik ke atas bila ruang bawah tidak cukup
    if (height && top + height > window.innerHeight - margin) {
        const above = rect.top - height - props.offset;
        if (above >= margin) {
            top = above;
            placement = 'top';
        }
    }

    position.value = { top, left, width, placement };
};

const menuItems = () => {
    if (!panelRef.value) return [];
    return Array.from(
        panelRef.value.querySelectorAll('[role="menuitem"]:not([disabled]), a[href]:not([disabled]), button:not([disabled])'),
    );
};

const focusItem = (index) => {
    const list = menuItems();
    if (!list.length) return;
    list[(index + list.length) % list.length].focus();
};

const openMenu = async () => {
    open.value = true;
    await nextTick();
    updatePosition();
    focusItem(0);
};

const closeMenu = (returnFocus = false) => {
    if (!open.value) return;
    open.value = false;
    if (returnFocus) triggerRef.value?.focus();
};

const toggleMenu = () => (open.value ? closeMenu() : openMenu());

const onKeydown = (event) => {
    if (!open.value) return;

    const list = menuItems();
    const current = list.indexOf(document.activeElement);

    switch (event.key) {
        case 'Escape':
            event.preventDefault();
            closeMenu(true);
            break;
        case 'ArrowDown':
            event.preventDefault();
            focusItem(current + 1);
            break;
        case 'ArrowUp':
            event.preventDefault();
            focusItem(current - 1);
            break;
        case 'Home':
            event.preventDefault();
            focusItem(0);
            break;
        case 'End':
            event.preventDefault();
            focusItem(list.length - 1);
            break;
        case 'Tab':
            closeMenu();
            break;
        default:
            break;
    }
};

const onDocumentPointerDown = (event) => {
    if (!open.value) return;
    const target = event.target;
    if (panelRef.value?.contains(target) || triggerRef.value?.contains(target)) return;
    closeMenu();
};

const onViewportChange = () => {
    if (open.value) updatePosition();
};

onMounted(() => {
    document.addEventListener('keydown', onKeydown);
    document.addEventListener('pointerdown', onDocumentPointerDown);
    window.addEventListener('resize', onViewportChange);
    window.addEventListener('scroll', onViewportChange, true);
});

onUnmounted(() => {
    document.removeEventListener('keydown', onKeydown);
    document.removeEventListener('pointerdown', onDocumentPointerDown);
    window.removeEventListener('resize', onViewportChange);
    window.removeEventListener('scroll', onViewportChange, true);
});

watch(open, (value) => {
    if (value) nextTick(updatePosition);
});
</script>

<template>
    <div class="inline-block">
        <div
            ref="triggerRef"
            class="inline-block"
            @click="toggleMenu"
            @keydown.down.prevent="openMenu"
            @keydown.enter.prevent="toggleMenu"
            @keydown.space.prevent="toggleMenu"
        >
            <slot name="trigger" :open="open" />
        </div>

        <Teleport to="body">
            <Transition
                enter-active-class="transition ease-out duration-150"
                enter-from-class="opacity-0 scale-95"
                enter-to-class="opacity-100 scale-100"
                leave-active-class="transition ease-in duration-100"
                leave-from-class="opacity-100 scale-100"
                leave-to-class="opacity-0 scale-95"
            >
                <div
                    v-if="open"
                    ref="panelRef"
                    role="menu"
                    class="fixed z-[80] rounded-xl border border-[#e5e4df] bg-white shadow-xl shadow-black/5 focus:outline-none"
                    :class="position.placement === 'top' ? 'origin-bottom' : 'origin-top'"
                    :style="{
                        top: position.top + 'px',
                        left: position.left + 'px',
                        width: (position.width || panelWidth) + 'px',
                    }"
                    @click="closeMenu()"
                >
                    <div class="rounded-xl" :class="contentClasses">
                        <slot name="content" />
                    </div>
                </div>
            </Transition>
        </Teleport>
    </div>
</template>
