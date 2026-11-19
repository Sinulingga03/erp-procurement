<script setup>
import { onMounted, ref } from 'vue';

const model = defineModel({
    type: String,
    required: true,
});

const input = ref(null);

onMounted(() => {
    if (input.value.hasAttribute('autofocus')) {
        input.value.focus();
    }
});

defineExpose({ focus: () => input.value.focus() });
</script>

<template>
    <input
        class="rounded-md border-[#e5e4df] shadow-sm transition-colors focus:border-[#0F5C4D] focus:ring-[#0F5C4D]/25"
        v-model="model"
        ref="input"
    />
</template>
