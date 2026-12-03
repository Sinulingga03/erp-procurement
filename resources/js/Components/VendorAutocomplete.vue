<script setup>
import { ref, computed, watch, onBeforeUnmount } from 'vue';

const props = defineProps({
    modelValue: { type: String, default: '' },
    vendorId: { type: [Number, String, null], default: null },
    placeholder: { type: String, default: 'Ketik atau pilih vendor...' },
    inputClass: { type: String, default: '' },
    maxlength: { type: [Number, String], default: 128 },
    commitOnBlur: { type: Boolean, default: false },
});

const emit = defineEmits(['update:modelValue', 'update:vendorId', 'select', 'commit', 'cancel']);

const inputRef = ref(null);
const open = ref(false);
const loading = ref(false);
const suggestions = ref([]);
const activeIndex = ref(-1);

let debounceTimer = null;
let abortController = null;

const normalizeName = (val) => String(val || '')
    .toLowerCase()
    .replace(/[.,]/g, ' ')
    .replace(/\s+/g, ' ')
    .trim();

const hasExactNormalizedMatch = computed(() => {
    const norm = normalizeName(props.modelValue);
    if (!norm) return true;
    return suggestions.value.some(v => normalizeName(v.name) === norm);
});

const fetchSuggestions = async (query) => {
    if (abortController) {
        abortController.abort();
    }
    abortController = new AbortController();
    loading.value = true;
    try {
        const url = route('requests.search-vendors', { q: query, limit: 20 });
        const res = await fetch(url, {
            credentials: 'same-origin',
            headers: {
                'Accept': 'application/json',
                'X-Requested-With': 'XMLHttpRequest',
            },
            signal: abortController.signal,
        });
        if (!res.ok) return;
        const json = await res.json();
        suggestions.value = Array.isArray(json.data) ? json.data : [];
        activeIndex.value = suggestions.value.length > 0 ? 0 : -1;
    } catch (e) {
        if (e.name !== 'AbortError') {
            suggestions.value = [];
        }
    } finally {
        loading.value = false;
    }
};

const scheduleFetch = (query) => {
    clearTimeout(debounceTimer);
    debounceTimer = setTimeout(() => {
        fetchSuggestions(query);
    }, 250);
};

watch(() => props.modelValue, (val) => {
    if (open.value) {
        scheduleFetch(val);
    }
});

const onFocus = () => {
    open.value = true;
    fetchSuggestions(props.modelValue || '');
};

const onInput = (e) => {
    const text = e.target.value;
    emit('update:modelValue', text);
    emit('update:vendorId', null);
    open.value = true;
    scheduleFetch(text);
};

const chooseVendor = (vendor) => {
    clearTimeout(debounceTimer);
    open.value = false;
    emit('update:modelValue', vendor.name);
    emit('update:vendorId', vendor.id);
    emit('select', { id: vendor.id, name: vendor.name });
    if (props.commitOnBlur) {
        emit('commit', { id: vendor.id, name: vendor.name });
    }
};

const chooseNewVendor = () => {
    const name = String(props.modelValue || '').trim();
    clearTimeout(debounceTimer);
    open.value = false;
    emit('update:modelValue', name);
    emit('update:vendorId', null);
    emit('select', { id: null, name });
    if (props.commitOnBlur) {
        emit('commit', { id: null, name });
    }
};

const onKeydown = (e) => {
    if (e.key === 'ArrowDown') {
        e.preventDefault();
        if (!open.value) {
            open.value = true;
            fetchSuggestions(props.modelValue || '');
            return;
        }
        const total = suggestions.value.length + (!hasExactNormalizedMatch.value && props.modelValue.trim() ? 1 : 0);
        if (total > 0) {
            activeIndex.value = (activeIndex.value + 1) % total;
        }
    } else if (e.key === 'ArrowUp') {
        e.preventDefault();
        const total = suggestions.value.length + (!hasExactNormalizedMatch.value && props.modelValue.trim() ? 1 : 0);
        if (total > 0) {
            activeIndex.value = (activeIndex.value - 1 + total) % total;
        }
    } else if (e.key === 'Enter') {
        e.preventDefault();
        if (open.value && activeIndex.value >= 0 && activeIndex.value < suggestions.value.length) {
            chooseVendor(suggestions.value[activeIndex.value]);
        } else {
            chooseNewVendor();
        }
    } else if (e.key === 'Escape') {
        e.preventDefault();
        open.value = false;
        emit('cancel');
    }
};

const onBlur = () => {
    open.value = false;
    if (props.commitOnBlur) {
        emit('commit', {
            id: props.vendorId || null,
            name: String(props.modelValue || '').trim(),
        });
    }
};

onBeforeUnmount(() => {
    clearTimeout(debounceTimer);
    if (abortController) {
        abortController.abort();
    }
});

defineExpose({
    focus: () => inputRef.value?.focus(),
    select: () => inputRef.value?.select(),
});
</script>

<template>
    <div class="relative">
        <input
            ref="inputRef"
            type="text"
            :value="modelValue"
            :maxlength="maxlength"
            :placeholder="placeholder"
            :class="inputClass"
            autocomplete="off"
            @focus="onFocus"
            @input="onInput"
            @keydown="onKeydown"
            @blur="onBlur"
        />

        <div
            v-if="open && (loading || suggestions.length > 0 || (!hasExactNormalizedMatch && modelValue.trim()))"
            class="absolute z-50 left-0 right-0 mt-1 bg-white border border-[#d6d4cd] rounded-lg shadow-lg max-h-56 overflow-y-auto text-xs"
        >
            <div v-if="loading && suggestions.length === 0" class="px-3 py-2 text-[#6b6a68]">
                Mencari vendor...
            </div>

            <button
                v-for="(v, idx) in suggestions"
                :key="v.id"
                type="button"
                class="w-full text-left px-3 py-2 flex items-center justify-between gap-2 hover:bg-[#eef6f3] transition"
                :class="idx === activeIndex ? 'bg-[#e8f1ed] text-[#0F5C4D] font-medium' : 'text-[#1f1e1d]'"
                @mousedown.prevent="chooseVendor(v)"
            >
                <span class="truncate">{{ v.name }}</span>
                <span v-if="v.code" class="text-[10px] text-[#6b6a68] shrink-0">{{ v.code }}</span>
            </button>

            <button
                v-if="!hasExactNormalizedMatch && modelValue.trim()"
                type="button"
                class="w-full text-left px-3 py-2 border-t border-[#e5e4df] text-[#0F5C4D] hover:bg-[#eef6f3] font-medium"
                :class="activeIndex === suggestions.length ? 'bg-[#e8f1ed]' : ''"
                @mousedown.prevent="chooseNewVendor"
            >
                + Simpan vendor baru: "{{ modelValue.trim() }}"
            </button>
        </div>
    </div>
</template>
