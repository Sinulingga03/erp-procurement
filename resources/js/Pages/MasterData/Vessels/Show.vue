<script setup>
import AuthenticatedLayout from '@/Layouts/AuthenticatedLayout.vue'

const props = defineProps({
    vessel: Object,
})

const formatDate = (date) => {
    if (!date) return '-'
    return new Date(date).toLocaleDateString('id-ID', { day: '2-digit', month: 'long', year: 'numeric' })
}
</script>

<template>
    <AuthenticatedLayout>
        <template #header>
            <div class="flex items-center justify-between">
                <h2 class="text-xl font-semibold text-gray-800">Detail Kapal: {{ vessel.name }}</h2>
                <div class="flex gap-2">
                    <a :href="route('vessels.edit', vessel)" class="btn-primary">Edit</a>
                    <a :href="route('vessels.index')" class="btn-secondary">Kembali</a>
                </div>
            </div>
        </template>

        <div class="max-w-4xl mx-auto space-y-6">
            <div class="card p-6">
                <h3 class="text-lg font-semibold text-gray-800 mb-4 border-b pb-2">Informasi Kapal</h3>
                <dl class="grid grid-cols-1 md:grid-cols-3 gap-4 text-sm">
                    <div>
                        <dt class="text-gray-500">Kode Kapal</dt>
                        <dd class="font-mono font-medium text-green-800 text-lg">{{ vessel.code }}</dd>
                    </div>
                    <div>
                        <dt class="text-gray-500">Tipe Kapal</dt>
                        <dd class="font-medium">
                            <span class="inline-flex px-2 py-1 text-xs font-medium rounded-full bg-green-100 text-green-800">
                                {{ vessel.type }}
                            </span>
                        </dd>
                    </div>
                    <div>
                        <dt class="text-gray-500">Status</dt>
                        <dd class="font-medium">
                            <span :class="vessel.is_active ? 'badge-active' : 'badge-inactive'"
                                  class="inline-flex px-2 py-1 text-xs font-medium rounded-full">
                                {{ vessel.is_active ? 'Aktif' : 'Nonaktif' }}
                            </span>
                        </dd>
                    </div>
                    <div class="md:col-span-2">
                        <dt class="text-gray-500">Nama Kapal</dt>
                        <dd class="font-medium text-gray-900">{{ vessel.name }}</dd>
                    </div>
                    <div>
                        <dt class="text-gray-500">Bendera (Flag)</dt>
                        <dd class="text-gray-700">{{ vessel.flag || '-' }}</dd>
                    </div>
                    <div>
                        <dt class="text-gray-500">Gross Tonnage</dt>
                        <dd class="font-mono text-green-800">{{ vessel.gross_tonnage ? Number(vessel.gross_tonnage).toLocaleString() : '-' }} GT</dd>
                    </div>
                    <div>
                        <dt class="text-gray-500">Customer (Pemilik)</dt>
                        <dd class="text-gray-700">{{ vessel.customer?.name || '-' }}</dd>
                    </div>
                    <div class="md:col-span-3">
                        <dt class="text-gray-500">Kode Customer</dt>
                        <dd class="font-mono text-sm text-gray-700">{{ vessel.customer?.code || '-' }}</dd>
                    </div>
                </dl>
            </div>

            <div v-if="vessel.customer_pos && vessel.customer_pos.length > 0" class="card p-6">
                <h3 class="text-lg font-semibold text-gray-800 mb-4 border-b pb-2">PO Customer Terkait</h3>
                <div class="overflow-x-auto">
                    <table class="w-full text-sm">
                        <thead>
                            <tr class="border-b border-gray-200">
                                <th class="px-4 py-2 text-left font-medium text-gray-600">Nomor PO</th>
                                <th class="px-4 py-2 text-left font-medium text-gray-600">Tanggal</th>
                                <th class="px-4 py-2 text-left font-medium text-gray-600">Total</th>
                                <th class="px-4 py-2 text-left font-medium text-gray-600">Status</th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-gray-100">
                            <tr v-for="po in vessel.customer_pos" :key="po.id">
                                <td class="px-4 py-2 font-mono font-medium">{{ po.po_number }}</td>
                                <td class="px-4 py-2">{{ formatDate(po.po_date) }}</td>
                                <td class="px-4 py-2 font-mono">Rp {{ Number(po.total_amount).toLocaleString('id-ID') }}</td>
                                <td class="px-4 py-2 capitalize">{{ po.status }}</td>
                            </tr>
                        </tbody>
                    </table>
                </div>
            </div>

            <div class="card p-6 bg-gray-50">
                <h3 class="text-lg font-semibold text-gray-800 mb-4 border-b pb-2">Metadata</h3>
                <dl class="grid grid-cols-2 gap-4 text-sm text-gray-600">
                    <div>
                        <dt class="text-gray-500">Dibuat</dt>
                        <dd>{{ formatDate(vessel.created_at) }}</dd>
                    </div>
                    <div>
                        <dt class="text-gray-500">Diupdate</dt>
                        <dd>{{ formatDate(vessel.updated_at) }}</dd>
                    </div>
                    <div v-if="vessel.deleted_at">
                        <dt class="text-gray-500">Dihapus</dt>
                        <dd class="text-red-600">{{ formatDate(vessel.deleted_at) }}</dd>
                    </div>
                </dl>
            </div>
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