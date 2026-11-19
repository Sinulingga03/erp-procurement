<script setup>
import { ref } from 'vue'

const props = defineProps({
    modelValue: Array,
    error: String,
    id: String,
    multiple: {
        type: Boolean,
        default: true,
    },
    accept: {
        type: String,
        default: '.pdf,.jpg,.jpeg,.png,.doc,.docx,.xls,.xlsx',
    },
    maxSizeMb: {
        type: Number,
        default: 10,
    },
})

const emit = defineEmits(['update:modelValue'])

const fileInput = ref(null)
const dragOver = ref(false)
const localError = ref('')

const formatSize = (bytes) => {
    if (bytes < 1024) return bytes + ' B'
    if (bytes < 1024 * 1024) return (bytes / 1024).toFixed(1) + ' KB'
    return (bytes / (1024 * 1024)).toFixed(1) + ' MB'
}

const handleFiles = (fileList) => {
    localError.value = ''
    const newFiles = [...(props.modelValue || [])]
    for (const file of fileList) {
        if (file.size > props.maxSizeMb * 1024 * 1024) {
            localError.value = `File "${file.name}" melebihi batas ${props.maxSizeMb} MB.`
            continue
        }
        newFiles.push(file)
    }
    emit('update:modelValue', newFiles)
}

const onInputChange = (e) => handleFiles(e.target.files)

const onDrop = (e) => {
    dragOver.value = false
    handleFiles(e.dataTransfer.files)
}

const removeFile = (index) => {
    const files = [...(props.modelValue || [])]
    files.splice(index, 1)
    emit('update:modelValue', files)
}

const openPicker = () => fileInput.value?.click()
</script>

<template>
    <div>
        <!-- Drop Zone -->
        <div
            @dragover.prevent="dragOver = true"
            @dragleave="dragOver = false"
            @drop.prevent="onDrop"
            @click="openPicker"
            :class="[
                'border-2 border-dashed rounded-lg p-5 cursor-pointer transition-colors',
                dragOver
                    ? 'border-green-600 bg-green-50'
                    : error || localError
                        ? 'border-red-300 bg-red-50'
                        : 'border-gray-300 hover:border-green-500 hover:bg-gray-50',
            ]"
        >
            <div class="text-center text-sm text-gray-500">
                <div class="text-3xl mb-2">📎</div>
                <p class="font-medium">Klik atau seret file ke sini</p>
                <p class="text-xs mt-1">{{ accept }} — maks. {{ maxSizeMb }} MB per file</p>
            </div>
        </div>

        <input
            ref="fileInput"
            type="file"
            :accept="accept"
            :multiple="multiple"
            class="hidden"
            @change="onInputChange"
        />

        <!-- File List -->
        <ul v-if="modelValue && modelValue.length > 0" class="mt-2 space-y-1">
            <li v-for="(file, index) in modelValue" :key="index"
                class="flex items-center justify-between text-xs bg-gray-50 rounded px-3 py-1.5 border border-gray-200">
                <div class="flex items-center gap-2 min-w-0">
                    <span class="text-gray-400">📄</span>
                    <span class="truncate font-medium text-gray-700">{{ file.name }}</span>
                    <span class="text-gray-400 shrink-0">({{ formatSize(file.size) }})</span>
                </div>
                <button type="button" @click.stop="removeFile(index)"
                        class="text-red-400 hover:text-red-600 ml-2 shrink-0">✕</button>
            </li>
        </ul>

        <p v-if="error || localError" class="mt-1 text-sm text-red-600">{{ error || localError }}</p>
    </div>
</template>