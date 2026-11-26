<script setup>
import { computed } from 'vue';

const props = defineProps({
    modelValue: { type: [String, Number, Object], default: null },
    options: {
        type: Array,
        default: () => [],
    },
    placeholder: String,
    error: String,
    id: String,
    disabled: Boolean,
    // Apakah opsi kosong ('') boleh dipilih; default true bila placeholder diberikan
    allowEmpty: {
        type: Boolean,
        default: undefined,
    },
});

const emit = defineEmits(['update:modelValue', 'change', 'blur']);

const handleChange = (event) => {
    const strValue = event.target.value;
    const value = strValue === ''
        ? ''
        : (optionValueMap.value.get(strValue) ?? strValue);
    emit('update:modelValue', value);
    emit('change', value);
};

const isAllowEmpty = computed(() =>
    props.allowEmpty ?? (props.placeholder !== undefined && props.placeholder !== ''),
);

const normalizedOptions = computed(() =>
    props.options
        .map((opt) => {
            if (opt === null || opt === undefined) return null;

            if (typeof opt === 'string' || typeof opt === 'number') {
                return { value: opt, label: String(opt).replace(/_/g, ' ').toUpperCase() };
            }

            // { value, label } sudah final
            if (opt.value !== undefined && opt.value !== null) {
                return {
                    value: opt.value,
                    label: opt.label ?? String(opt.value).replace(/_/g, ' ').toUpperCase(),
                };
            }

            // Bentuk data master: { id, name | code | label }
            if (opt.id !== undefined) {
                const name = opt.name ?? opt.label ?? opt.title ?? String(opt.id);
                return { value: opt.id, label: opt.code ? `${opt.code} - ${name}` : name };
            }

            return null;
        })
        .filter((opt) => opt !== null),
);

// Lookup string -> nilai asli (agar emit mengembalikan tipe data yang benar)
const optionValueMap = computed(() => {
    const map = new Map();
    normalizedOptions.value.forEach((opt) => map.set(String(opt.value), opt.value));
    return map;
});

// Pastikan select value selalu string untuk native select
const selectValue = computed(() =>
    props.modelValue === null || props.modelValue === undefined ? '' : String(props.modelValue),
);
</script>

<template>
    <div class="relative">
        <select
            :id="id"
            :value="selectValue"
            @change="handleChange"
            @blur="($event) => emit('blur', $event)"
            :disabled="disabled"
            class="
                appearance-none
                w-full rounded-lg border px-3 py-2 pr-10 text-sm
                bg-white
                focus:outline-none focus:ring-2 focus:ring-[#0F5C4D]/20 focus:border-[#0F5C4D]
                transition-colors duration-150
                disabled:opacity-50 disabled:cursor-not-allowed
                placeholder:text-[#9e9d99]
            "
            :class="error ? 'border-red-300' : 'border-[#e5e4df]'"
            :aria-invalid="!!error"
        >
            <template v-if="isAllowEmpty">
                <option value="">{{ placeholder || 'Semua / Pilih...' }}</option>
            </template>
            <option
                v-for="option in normalizedOptions"
                :key="String(option.value)"
                :value="String(option.value)"
            >
                {{ option.label }}
            </option>
        </select>
        <!-- Chevron -->
        <div
            class="absolute inset-y-0 right-0 flex items-center pr-3 pointer-events-none text-[#6b6a68]"
            aria-hidden="true"
        >
            <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M19 9l-7 7-7-7" />
            </svg>
        </div>
        <p v-if="error" class="mt-1 text-sm text-red-600" role="alert">{{ error }}</p>
    </div>
</template>