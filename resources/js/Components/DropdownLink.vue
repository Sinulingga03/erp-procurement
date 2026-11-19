<script setup>
import { Link } from '@inertiajs/vue3';

defineProps({
    href: {
        type: String,
        required: true,
    },
    as: {
        type: String,
        default: 'a',
    },
    method: {
        type: String,
        default: 'get',
    },
});
</script>

<template>
    <Link
        :href="href"
        :as="as"
        :method="method"
        role="menuitem"
        class="flex w-full items-center gap-2 px-3 py-2 text-start text-[13px] leading-5 text-[#1f1e1d] transition-colors duration-100 hover:bg-[#f5f4ef] focus:bg-[#ecf7f5] focus:text-[#0F5C4D] focus:outline-none"
    >
        <slot />
    </Link>
</template>
