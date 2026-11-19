<script setup>
import { ref } from 'vue'
import { router } from '@inertiajs/vue3'
import AuthenticatedLayout from '@/Layouts/AuthenticatedLayout.vue'
import Pagination from '@/Components/Pagination.vue'
import SelectInput from '@/Components/SelectInput.vue'

const props = defineProps({ units: Object, filters: Object })
const applyFilters = () => {
    const f = { ...props.filters }
    Object.keys(f).forEach(k => { if (f[k] === '' || f[k] === null || f[k] === undefined) delete f[k] })
    router.get(window.location.pathname, f, { preserveState: true, preserveScroll: true, replace: true })
}


const isDeleteConfirmOpen = ref(false)
const unitToDelete = ref(null)
const statusOptions = [
    { value: '', label: 'Semua Status' },
    { value: 'active', label: 'Aktif' },
    { value: 'inactive', label: 'Nonaktif' },
]
const perPageOptions = [
    { value: 10, label: '10' },
    { value: 15, label: '15' },
    { value: 25, label: '25' },
    { value: 50, label: '50' },
]

const confirmDelete = (unit) => { unitToDelete.value = unit; isDeleteConfirmOpen.value = true }
const executeDelete = () => { if (!unitToDelete.value) return; router.delete(route('units.destroy', unitToDelete.value), { onSuccess: () => { isDeleteConfirmOpen.value = false; unitToDelete.value = null } }) }
</script>

<template>
    <AuthenticatedLayout>
        <template #header>
            <div class="flex items-center justify-between">
                <h2 class="text-xl font-semibold text-gray-800">Katalog Satuan</h2>
                <a :href="route('units.create')" class="btn-primary">+ Tambah Satuan</a>
            </div>
        </template>

        <div class="card p-6">
            <div class="flex flex-col md:flex-row gap-4 mb-6">
                <div class="flex-1 max-w-md">
                    <label class="block text-sm font-medium text-gray-700 mb-1">Cari</label>
                    <input type="text" v-model="filters.search" @keyup.enter="applyFilters" placeholder="Kode, Nama Satuan..."
                           class="input-field w-full" />
                </div>
                <div class="flex-1 max-w-xs">
                    <label class="block text-sm font-medium text-gray-700 mb-1">Status</label>
                    <SelectInput v-model="filters.status" :options="statusOptions" @change="applyFilters" placeholder="Semua Status" />
                </div>
                <div class="flex-1 max-w-xs">
                    <label class="block text-sm font-medium text-gray-700 mb-1">Per Halaman</label>
                    <SelectInput v-model="filters.per_page" :options="perPageOptions" @change="applyFilters" placeholder="15" />
                </div>
            </div>

            <div class="overflow-x-auto">
                <table class="w-full text-sm">
                    <thead><tr class="border-b border-gray-200 bg-gray-50">
                        <th class="px-4 py-3 text-left font-medium text-gray-600">Kode</th>
                        <th class="px-4 py-3 text-left font-medium text-gray-600">Nama Satuan</th>
                        <th class="px-4 py-3 text-left font-medium text-gray-600">Item</th>
                        <th class="px-4 py-3 text-left font-medium text-gray-600">Quotation Item</th>
                        <th class="px-4 py-3 text-left font-medium text-gray-600">PO Vendor Item</th>
                        <th class="px-4 py-3 text-left font-medium text-gray-600">Status</th>
                        <th class="px-4 py-3 text-right font-medium text-gray-600">Aksi</th>
                    </tr></thead>
                    <tbody class="divide-y divide-gray-100">
                        <tr v-for="unit in units.data" :key="unit.id" class="hover:bg-gray-50">
                            <td class="px-4 py-3 font-mono text-green-800">{{ unit.code }}</td>
                            <td class="px-4 py-3 font-medium">{{ unit.name }}</td>
                            <td class="px-4 py-3 text-gray-600">{{ unit.items_count || 0 }}</td>
                            <td class="px-4 py-3 text-gray-600">{{ unit.quotation_items_count || 0 }}</td>
                            <td class="px-4 py-3 text-gray-600">{{ unit.vendor_po_items_count || 0 }}</td>
                            <td class="px-4 py-3"><span :class="unit.is_active ? 'badge-active' : 'badge-inactive'" class="inline-flex px-2 py-1 text-xs font-medium rounded-full">{{ unit.is_active ? 'Aktif' : 'Nonaktif' }}</span></td>
                            <td class="px-4 py-3 text-right"><div class="flex items-center justify-end gap-2"><a :href="route('units.show', unit)" class="btn-sm btn-secondary">Detail</a><a :href="route('units.edit', unit)" class="btn-sm btn-primary">Edit</a><button @click="confirmDelete(unit)" class="btn-sm btn-danger">Hapus</button></div></td>
                        </tr>
                    </tbody>
                </table>
            </div>

            <Pagination :pagination="units" v-if="units.last_page > 1" />
        </div>

        <div v-if="isDeleteConfirmOpen" class="fixed inset-0 bg-black/50 flex items-center justify-center z-50">
            <div class="bg-white rounded-lg p-6 max-w-md w-full mx-4"><h3 class="text-lg font-semibold mb-2">Hapus Satuan</h3><p class="text-gray-600 mb-4">Yakin hapus <strong>{{ unitToDelete?.name }}</strong> ({{ unitToDelete?.code }})? Data akan di-soft-delete.</p><div class="flex justify-end gap-2"><button @click="isDeleteConfirmOpen = false" class="btn-secondary">Batal</button><button @click="executeDelete" class="btn-danger">Hapus</button></div></div>
        </div>
    </AuthenticatedLayout>
</template>

<style scoped>
.card { @apply bg-white rounded-lg shadow-sm border border-gray-100; }
.input-field { @apply border-gray-300 rounded-md shadow-sm focus:border-green-600 focus:ring-green-600 px-3 py-2 text-sm; }
.btn-primary { @apply inline-flex items-center px-4 py-2 bg-green-700 text-white text-sm font-medium rounded-md hover:bg-green-800 transition-colors; }
.btn-secondary { @apply inline-flex items-center px-4 py-2 border border-gray-300 text-gray-700 text-sm font-medium rounded-md hover:bg-gray-50 transition-colors; }
.btn-sm { @apply px-3 py-1.5 text-xs; }
.btn-danger { @apply bg-red-600 text-white hover:bg-red-700; }
.badge-active { @apply bg-green-100 text-green-800; }
.badge-inactive { @apply bg-gray-100 text-gray-600; }
</style>