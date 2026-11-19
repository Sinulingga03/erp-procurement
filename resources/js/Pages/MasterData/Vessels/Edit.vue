<script setup>
import { reactive, ref } from 'vue'
import { router } from '@inertiajs/vue3'
import AuthenticatedLayout from '@/Layouts/AuthenticatedLayout.vue'

const props = defineProps({
    vessel: Object,
    customers: Array,
})

const form = reactive({
    customer_id: props.vessel.customer_id,
    code: props.vessel.code,
    name: props.vessel.name,
    type: props.vessel.type,
    flag: props.vessel.flag || '',
    gross_tonnage: props.vessel.gross_tonnage || '',
    is_active: props.vessel.is_active,
})

const errors = ref({})
const isSubmitting = ref(false)

const vesselTypes = [
    'Tanker', 'Bulk Carrier', 'Container Ship', 'General Cargo',
    'Tug Boat', 'Barge', 'Ferry', 'Passenger Ship', 'Offshore Vessel', 'Lainnya',
]

const submit = () => {
    isSubmitting.value = true
    router.put(route('vessels.update', props.vessel), form, {
        onError: (err) => { errors.value = err; isSubmitting.value = false },
        onFinish: () => { isSubmitting.value = false },
    })
}
</script>

<template>
    <AuthenticatedLayout>
        <template #header>
            <div class="flex items-center justify-between">
                <h2 class="text-xl font-semibold text-gray-800">Edit Kapal: {{ props.vessel.name }}</h2>
                <a :href="route('vessels.index')" class="btn-secondary">Kembali</a>
            </div>
        </template>

        <div class="max-w-3xl mx-auto card p-6">
            <form @submit.prevent="submit" class="space-y-6">
                <div>
                    <label class="block text-sm font-medium text-gray-700 mb-1">Customer (Pemilik Kapal) *</label>
                    <select v-model="form.customer_id" class="input-field w-full" :class="{ 'border-red-500': errors.customer_id }">
                        <option value="">-- Pilih Customer --</option>
                        <option v-for="customer in customers" :key="customer.id" :value="customer.id">
                            {{ customer.name }} ({{ customer.code }})
                        </option>
                    </select>
                    <span v-if="errors.customer_id" class="text-xs text-red-600 mt-1">{{ errors.customer_id }}</span>
                </div>

                <div class="grid grid-cols-1 md:grid-cols-2 gap-4">
                    <div>
                        <label class="block text-sm font-medium text-gray-700 mb-1">Kode Kapal *</label>
                        <input type="text" v-model="form.code" placeholder="KPL-001"
                               class="input-field w-full" :class="{ 'border-red-500': errors.code }" />
                        <span v-if="errors.code" class="text-xs text-red-600 mt-1">{{ errors.code }}</span>
                    </div>
                    <div>
                        <label class="block text-sm font-medium text-gray-700 mb-1">Nama Kapal *</label>
                        <input type="text" v-model="form.name" placeholder="MV SILLO JAYA"
                               class="input-field w-full" :class="{ 'border-red-500': errors.name }" />
                        <span v-if="errors.name" class="text-xs text-red-600 mt-1">{{ errors.name }}</span>
                    </div>
                </div>

                <div class="grid grid-cols-1 md:grid-cols-3 gap-4">
                    <div>
                        <label class="block text-sm font-medium text-gray-700 mb-1">Tipe Kapal *</label>
                        <select v-model="form.type" class="input-field w-full" :class="{ 'border-red-500': errors.type }">
                            <option value="">-- Pilih Tipe --</option>
                            <option v-for="t in vesselTypes" :key="t" :value="t">{{ t }}</option>
                        </select>
                        <span v-if="errors.type" class="text-xs text-red-600 mt-1">{{ errors.type }}</span>
                    </div>
                    <div>
                        <label class="block text-sm font-medium text-gray-700 mb-1">Bendera (Flag)</label>
                        <input type="text" v-model="form.flag" placeholder="Indonesia"
                               class="input-field w-full" />
                    </div>
                    <div>
                        <label class="block text-sm font-medium text-gray-700 mb-1">Gross Tonnage (GT)</label>
                        <input type="number" v-model.number="form.gross_tonnage" min="0" placeholder="1500"
                               class="input-field w-full" />
                    </div>
                </div>

                <div class="pt-2">
                    <label class="inline-flex items-center cursor-pointer">
                        <input type="checkbox" v-model="form.is_active" class="rounded border-gray-300 text-green-700 shadow-sm focus:ring-green-600" />
                        <span class="ml-2 text-sm text-gray-700">Aktif</span>
                    </label>
                </div>

                <div class="flex justify-end gap-3 border-t border-gray-200 pt-4">
                    <a :href="route('vessels.index')" class="btn-secondary">Batal</a>
                    <button type="submit" :disabled="isSubmitting" class="btn-primary">
                        {{ isSubmitting ? 'Menyimpan...' : 'Simpan Perubahan' }}
                    </button>
                </div>
            </form>
        </div>
    </AuthenticatedLayout>
</template>

<style scoped>
.card { @apply bg-white rounded-lg shadow-sm border border-gray-100; }
.input-field { @apply border-gray-300 rounded-md shadow-sm focus:border-green-600 focus:ring-green-600 px-3 py-2 text-sm; }
.btn-primary { @apply inline-flex items-center px-4 py-2 bg-green-700 text-white text-sm font-medium rounded-md hover:bg-green-800 transition-colors disabled:opacity-50; }
.btn-secondary { @apply inline-flex items-center px-4 py-2 border border-gray-300 text-gray-700 text-sm font-medium rounded-md hover:bg-gray-50 transition-colors; }
</style>