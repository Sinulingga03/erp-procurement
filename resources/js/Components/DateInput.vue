<script setup>
defineProps({
    modelValue: String,
    placeholder: String,
    error: String,
    id: String,
    disabled: Boolean,
    min: String,
    max: String,
})

const emit = defineEmits(['update:modelValue'])
</script>

<template>
    <div>
        <input
            type="date"
            :id="id"
            :value="modelValue"
            @input="$emit('update:modelValue', $event.target.value)"
            :disabled="disabled"
            :min="min"
            :max="max"
            :class="[
                'w-full rounded-md border px-3 py-2 text-sm focus:outline-none focus:ring-1 transition-colors',
                error
                    ? 'border-red-300 focus:border-red-500 focus:ring-red-500'
                    : 'border-gray-300 focus:border-green-600 focus:ring-green-600',
            ]"
        />
        <p v-if="error" class="mt-1 text-sm text-red-600" role="alert">{{ error }}</p>
    </div>
</template>