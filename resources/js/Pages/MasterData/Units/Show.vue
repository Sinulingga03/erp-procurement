<script setup>
import AuthenticatedLayout from '@/Layouts/AuthenticatedLayout.vue'
const props = defineProps({ unit: Object })
const formatDate = (date) => { if (!date) return '-'; return new Date(date).toLocaleDateString('id-ID', { day: '2-digit', month: 'long', year: 'numeric' }) }
</script>

<template>
    <AuthenticatedLayout>
        <template #header>
            <div class="flex items-center justify-between">
                <h2 class="text-xl font-semibold text-gray-800">Detail Satuan: {{ unit.name }}</h2>
                <div class="flex gap-2"><a :href="route('units.edit', unit)" class="btn-primary">Edit</a><a :href="route('units.index')" class="btn-secondary">Kembali</a></div>
            </div>
        </template>

        <div class="max-w-2xl mx-auto space-y-6">
            <div class="card p-6">
                <h3 class="text-lg font-semibold text-gray-800 mb-4 border-b pb-2">Informasi Satuan</h3>
                <dl class="grid grid-cols-2 gap-4 text-sm">
                    <div><dt class="text-gray-500">Kode</dt><dd class="font-mono font-medium text-green-800 text-lg">{{ unit.code }}</dd></div>
                    <div><dt class="text-gray-500">Status</dt><dd class="font-medium"><span :class="unit.is_active ? 'badge-active' : 'badge-inactive'" class="inline-flex px-2 py-1 text-xs font-medium rounded-full">{{ unit.is_active ? 'Aktif' : 'Nonaktif' }}</span></dd></div>
                    <div class="col-span-2"><dt class="text-gray-500">Nama Satuan</dt><dd class="font-medium text-gray-900">{{ unit.name }}</dd></div>
                    <div><dt class="text-gray-500">Item Terpakai</dt><dd class="font-mono text-green-800">{{ unit.items_count || 0 }}</dd></div>
                    <div><dt class="text-gray-500">Quotation Item</dt><dd class="font-mono text-green-800">{{ unit.quotation_items_count || 0 }}</dd></div>
                    <div><dt class="text-gray-500">PO Vendor Item</dt><dd class="font-mono text-green-800">{{ unit.vendor_po_items_count || 0 }}</dd></div>
                </dl>
            </div>
            <div class="card p-6 bg-gray-50"><h3 class="text-lg font-semibold text-gray-800 mb-4 border-b pb-2">Metadata</h3><dl class="grid grid-cols-2 gap-4 text-sm text-gray-600"><div><dt class="text-gray-500">Dibuat</dt><dd>{{ formatDate(unit.created_at) }}</dd></div><div><dt class="text-gray-500">Diupdate</dt><dd>{{ formatDate(unit.updated_at) }}</dd></div><div v-if="unit.deleted_at"><dt class="text-gray-500">Dihapus</dt><dd class="text-red-600">{{ formatDate(unit.deleted_at) }}</dd></div></dl></div>
        </div>
    </AuthenticatedLayout>
</template>

<style scoped>
.card { @apply bg-white rounded-lg shadow-sm border border-gray-100; }
.btn-primary { @apply inline-flex items-center px-4 py-2 bg-green-700 text-white text-sm font-medium rounded-md hover:bg-green-800 transition-colors; }
.btn-secondary { @apply inline-flex items-center px-4 py-2 border border-gray-300 text-gray-700 text-sm font-medium rounded-md hover:bg-gray-50 transition-colors; }
.badge-active { @apply bg-green-100 text-green-800; }
.badge-inactive { @apply bg-gray-100 text-gray-600; }
</style>