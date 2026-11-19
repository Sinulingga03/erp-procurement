<script setup>
import { ref } from 'vue'
import { router } from '@inertiajs/vue3'
import AuthenticatedLayout from '@/Layouts/AuthenticatedLayout.vue'
import Pagination from '@/Components/Pagination.vue'
import SelectInput from '@/Components/SelectInput.vue'
import TextInput from '@/Components/TextInput.vue'

const props = defineProps({
    items: Object,
    units: Array,
    filters: Object,
})

const isDeleteConfirmOpen = ref(false)
const itemToDelete = ref(null)
const statusOptions = [
    { value: '', label: 'Semua Status' },
    { value: 'active', label: 'Aktif' },
    { value: 'inactive', label: 'Nonaktif' },
]
const itemTypeOptions = [
    { value: '', label: 'Semua Tipe' },
    { value: 'barang', label: 'Barang' },
    { value: 'jasa', label: 'Jasa' },
    { value: 'sparepart', label: 'Sparepart' },
    { value: 'consumable', label: 'Consumable' },
]
const perPageOptions = [
    { value: 10, label: '10' },
    { value: 15, label: '15' },
    { value: 25, label: '25' },
    { value: 50, label: '50' },
]

const debounce = (fn, delay) => {
    let timer = null
    return (...args) => {
        clearTimeout(timer)
        timer = setTimeout(() => fn(...args), delay)
    }
}

const reload = debounce(() => {
    const f = { ...props.filters }
    Object.keys(f).forEach(k => {
        if (f[k] === '' || f[k] === null || f[k] === undefined) delete f[k]
    })
    router.get(window.location.pathname, f, {
        preserveState: true,
        preserveScroll: true,
        replace: true,
    })
}, 300)

const confirmDelete = (item) => {
    itemToDelete.value = item
    isDeleteConfirmOpen.value = true
}

const executeDelete = () => {
    if (!itemToDelete.value) return
    router.delete(route('items.destroy', itemToDelete.value), {
        onSuccess: () => {
            isDeleteConfirmOpen.value = false
            itemToDelete.value = null
        },
    })
}
</script>

<template>
    <AuthenticatedLayout>
        <template #header>
            <div class="flex items-center justify-between">
                <h2 class="text-xl font-semibold text-gray-800">Katalog Barang & Jasa</h2>
                <a v-if="$page.props.can.manage_master_data" :href="route('items.create')" class="btn-primary">+ Tambah Item</a>
            </div>
        </template>

        <div class="card p-6">
            <!-- Filter Bar -->
            <div class="flex flex-col md:flex-row gap-4 mb-6">
                <div class="flex-1 max-w-md">
                    <label class="block text-sm font-medium text-gray-700 mb-1">Cari</label>
                    <TextInput v-model="filters.search" @keyup.enter="reload" placeholder="Kode, Nama Item, Deskripsi..." class="w-full" />
                </div>
                <div class="flex-1 max-w-xs">
                    <label class="block text-sm font-medium text-gray-700 mb-1">Tipe</label>
                    <SelectInput v-model="filters.type" :options="itemTypeOptions" @change="reload" placeholder="Semua Tipe" />
                </div>
                <div class="flex-1 max-w-xs">
                    <label class="block text-sm font-medium text-gray-700 mb-1">Satuan</label>
                    <SelectInput v-model="filters.unit_id" :options="units" @change="reload" placeholder="Semua Satuan" />
                </div>
                <div class="flex-1 max-w-xs">
                    <label class="block text-sm font-medium text-gray-700 mb-1">Status</label>
                    <SelectInput v-model="filters.status" :options="statusOptions" @change="reload" placeholder="Semua Status" />
                </div>
                <div class="flex-1 max-w-xs">
                    <label class="block text-sm font-medium text-gray-700 mb-1">Per Halaman</label>
                    <SelectInput v-model="filters.per_page" :options="perPageOptions" @change="reload" placeholder="15" />
                </div>
            </div>

            <!-- Table -->
            <div class="overflow-x-auto">
                <table class="w-full text-sm">
                    <thead>
                        <tr class="border-b border-gray-200 bg-gray-50">
                            <th class="px-4 py-3 text-left font-medium text-gray-600">Kode</th>
                            <th class="px-4 py-3 text-left font-medium text-gray-600">Nama Item</th>
                            <th class="px-4 py-3 text-left font-medium text-gray-600">Tipe</th>
                            <th class="px-4 py-3 text-left font-medium text-gray-600">Satuan</th>
                            <th class="px-4 py-3 text-right font-medium text-gray-600">Harga Standar</th>
                            <th class="px-4 py-3 text-left font-medium text-gray-600">Status</th>
                            <th class="px-4 py-3 text-right font-medium text-gray-600">Aksi</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-gray-100">
                        <tr v-for="item in items.data" :key="item.id" class="hover:bg-gray-50">
                            <td class="px-4 py-3 font-mono text-green-800">{{ item.code }}</td>
                            <td class="px-4 py-3 font-medium">
                                <div>{{ item.name }}</div>
                                <div class="text-xs text-gray-500 truncate max-w-xs">{{ item.description }}</div>
                            </td>
                            <td class="px-4 py-3 capitalize">{{ item.type }}</td>
                            <td class="px-4 py-3 font-mono text-xs">{{ item.unit?.code || '-' }}</td>
                            <td class="px-4 py-3 text-right font-mono">
                                {{ item.standard_price ? 'Rp ' + Number(item.standard_price).toLocaleString('id-ID') : '-' }}
                            </td>
                            <td class="px-4 py-3">
                                <span :class="item.is_active ? 'badge-active' : 'badge-inactive'"
                                      class="inline-flex px-2 py-1 text-xs font-medium rounded-full">
                                    {{ item.is_active ? 'Aktif' : 'Nonaktif' }}
                                </span>
                            </td>
                            <td class="px-4 py-3 text-right">
                                <div class="flex items-center justify-end gap-2">
                                    <a :href="route('items.show', item)" class="btn-sm btn-secondary">Detail</a>
                                    <a v-if="$page.props.can.edit_master_data" :href="route('items.edit', item)" class="btn-sm btn-primary">Edit</a>
                                    <button v-if="$page.props.can.manage_master_data" @click="confirmDelete(item)" class="btn-sm btn-danger">Hapus</button>
                                </div>
                            </td>
                        </tr>
                    </tbody>
                </table>
            </div>

            <!-- Pagination -->
            <Pagination :pagination="items" v-if="items.last_page > 1" />
        </div>

        <!-- Delete Confirm Modal -->
        <div v-if="isDeleteConfirmOpen" class="fixed inset-0 bg-black/50 flex items-center justify-center z-50">
            <div class="bg-white rounded-lg p-6 max-w-md w-full mx-4">
                <h3 class="text-lg font-semibold mb-2">Hapus Item</h3>
                <p class="text-gray-600 mb-4">Yakin hapus <strong>{{ itemToDelete?.name }}</strong> ({{ itemToDelete?.code }})? Data akan di-soft-delete.</p>
                <div class="flex justify-end gap-2">
                    <button @click="isDeleteConfirmOpen = false" class="btn-secondary">Batal</button>
                    <button @click="executeDelete" class="btn-danger">Hapus</button>
                </div>
            </div>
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