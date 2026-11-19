<script setup>
import { reactive, ref } from 'vue'
import { router } from '@inertiajs/vue3'
import AuthenticatedLayout from '@/Layouts/AuthenticatedLayout.vue'

const props = defineProps({ units: Array })

const form = reactive({
    code: '',
    name: '',
    type: 'barang',
    unit_id: '',
    description: '',
    standard_price: '',
    is_active: true,
})

const errors = ref({})
const isSubmitting = ref(false)

const itemTypes = ['barang', 'jasa', 'sparepart', 'consumable']

const submit = () => {
    isSubmitting.value = true
    router.post(route('items.store'), form, {
        onError: (err) => { errors.value = err; isSubmitting.value = false },
        onFinish: () => { isSubmitting.value = false },
    })
}
</script>

<template>
    <AuthenticatedLayout>
        <template #header>
            <div class="flex items-center justify-between">
                <h2 class="text-xl font-semibold text-gray-800">Tambah Item</h2>
                <a :href="route('items.index')" class="btn-secondary">Kembali</a>
            </div>
        </template>

        <div class="max-w-3xl mx-auto card p-6">
            <form @submit.prevent="submit" class="space-y-6">
                <div class="grid grid-cols-1 md:grid-cols-2 gap-4">
                    <div>
                        <label class="block text-sm font-medium text-gray-700 mb-1">Kode Item *</label>
                        <input type="text" v-model="form.code" placeholder="ITM-001"
                               class="input-field w-full" :class="{ 'border-red-500': errors.code }" />
                        <span v-if="errors.code" class="text-xs text-red-600 mt-1">{{ errors.code }}</span>
                    </div>
                    <div>
                        <label class="block text-sm font-medium text-gray-700 mb-1">Tipe *</label>
                        <select v-model="form.type" class="input-field w-full" :class="{ 'border-red-500': errors.type }">
                            <option v-for="t in itemTypes" :key="t" :value="t" class="capitalize">{{ t }}</option>
                        </select>
                        <span v-if="errors.type" class="text-xs text-red-600 mt-1">{{ errors.type }}</span>
                    </div>
                </div>

                <div>
                    <label class="block text-sm font-medium text-gray-700 mb-1">Nama Item *</label>
                    <input type="text" v-model="form.name" placeholder="Contoh: Oli Mesin SAE 40"
                           class="input-field w-full" :class="{ 'border-red-500': errors.name }" />
                    <span v-if="errors.name" class="text-xs text-red-600 mt-1">{{ errors.name }}</span>
                </div>

                <div class="grid grid-cols-1 md:grid-cols-2 gap-4">
                    <div>
                        <label class="block text-sm font-medium text-gray-700 mb-1">Satuan *</label>
                        <select v-model="form.unit_id" class="input-field w-full" :class="{ 'border-red-500': errors.unit_id }">
                            <option value="">-- Pilih Satuan --</option>
                            <option v-for="u in units" :key="u.id" :value="u.id">{{ u.code }} - {{ u.name }}</option>
                        </select>
                        <span v-if="errors.unit_id" class="text-xs text-red-600 mt-1">{{ errors.unit_id }}</span>
                    </div>
                    <div>
                        <label class="block text-sm font-medium text-gray-700 mb-1">Harga Standar (Rp)</label>
                        <input type="number" v-model.number="form.standard_price" min="0" placeholder="150000"
                               class="input-field w-full" />
                    </div>
                </div>

                <div>
                    <label class="block text-sm font-medium text-gray-700 mb-1">Deskripsi</label>
                    <textarea v-model="form.description" rows="3" placeholder="Detail spesifikasi item..."
                              class="input-field w-full"></textarea>
                </div>

                <div class="pt-2">
                    <label class="inline-flex items-center cursor-pointer">
                        <input type="checkbox" v-model="form.is_active" class="rounded border-gray-300 text-green-700 shadow-sm focus:ring-green-600" />
                        <span class="ml-2 text-sm text-gray-700">Aktif</span>
                    </label>
                </div>

                <div class="flex justify-end gap-3 border-t border-gray-200 pt-4">
                    <a :href="route('items.index')" class="btn-secondary">Batal</a>
                    <button type="submit" :disabled="isSubmitting" class="btn-primary">
                        {{ isSubmitting ? 'Menyimpan...' : 'Simpan Item' }}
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