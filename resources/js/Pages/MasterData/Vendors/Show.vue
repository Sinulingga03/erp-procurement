<script setup>
import AuthenticatedLayout from '@/Layouts/AuthenticatedLayout.vue'

const props = defineProps({
    vendor: Object,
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
                <h2 class="text-xl font-semibold text-gray-800">Detail Vendor: {{ vendor.name }}</h2>
                <div class="flex gap-2">
                    <a :href="route('vendors.edit', vendor)" class="btn-primary">Edit</a>
                    <a :href="route('vendors.index')" class="btn-secondary">Kembali</a>
                </div>
            </div>
        </template>

        <div class="max-w-4xl mx-auto space-y-6">
            <div class="card p-6">
                <h3 class="text-lg font-semibold text-gray-800 mb-4 border-b pb-2">Informasi Vendor</h3>
                <dl class="grid grid-cols-1 md:grid-cols-3 gap-4 text-sm">
                    <div>
                        <dt class="text-gray-500">Kode Vendor</dt>
                        <dd class="font-mono font-medium text-green-800 text-lg">{{ vendor.code }}</dd>
                    </div>
                    <div>
                        <dt class="text-gray-500">Status</dt>
                        <dd class="font-medium">
                            <span :class="vendor.is_active ? 'badge-active' : 'badge-inactive'"
                                  class="inline-flex px-2 py-1 text-xs font-medium rounded-full">
                                {{ vendor.is_active ? 'Aktif' : 'Nonaktif' }}
                            </span>
                        </dd>
                    </div>
                    <div>
                        <dt class="text-gray-500">TOP Default</dt>
                        <dd class="font-medium text-green-800">{{ vendor.default_top_days || '-' }} hari</dd>
                    </div>
                    <div class="md:col-span-2">
                        <dt class="text-gray-500">Nama Lengkap</dt>
                        <dd class="font-medium text-gray-900">{{ vendor.name }}</dd>
                    </div>
                    <div>
                        <dt class="text-gray-500">NPWP</dt>
                        <dd class="font-mono text-sm text-gray-700">{{ vendor.npwp || '-' }}</dd>
                    </div>
                    <div>
                        <dt class="text-gray-500">Telepon</dt>
                        <dd class="text-gray-700">{{ vendor.phone || '-' }}</dd>
                    </div>
                    <div class="md:col-span-3">
                        <dt class="text-gray-500">Email</dt>
                        <dd class="text-gray-700">{{ vendor.email || '-' }}</dd>
                    </div>
                    <div class="md:col-span-3">
                        <dt class="text-gray-500">Alamat</dt>
                        <dd class="text-gray-600">{{ vendor.address || '-' }}</dd>
                    </div>
                </dl>
            </div>

            <div v-if="vendor.contacts && vendor.contacts.length > 0" class="card p-6">
                <h3 class="text-lg font-semibold text-gray-800 mb-4 border-b pb-2">Kontak Person</h3>
                <div class="overflow-x-auto">
                    <table class="w-full text-sm">
                        <thead><tr class="border-b border-gray-200">
                            <th class="px-4 py-2 text-left font-medium text-gray-600">No</th>
                            <th class="px-4 py-2 text-left font-medium text-gray-600">Nama</th>
                            <th class="px-4 py-2 text-left font-medium text-gray-600">Jabatan</th>
                            <th class="px-4 py-2 text-left font-medium text-gray-600">Telepon</th>
                            <th class="px-4 py-2 text-left font-medium text-gray-600">Email</th>
                        </tr></thead>
                        <tbody class="divide-y divide-gray-100">
                            <tr v-for="(c, i) in vendor.contacts" :key="i">
                                <td class="px-4 py-2 text-gray-500">{{ i + 1 }}</td>
                                <td class="px-4 py-2 font-medium">{{ c.name }}</td>
                                <td class="px-4 py-2">{{ c.role }}</td>
                                <td class="px-4 py-2 font-mono">{{ c.phone }}</td>
                                <td class="px-4 py-2">{{ c.email }}</td>
                            </tr>
                        </tbody>
                    </table>
                </div>
            </div>

            <div v-if="vendor.bank_accounts && vendor.bank_accounts.length > 0" class="card p-6">
                <h3 class="text-lg font-semibold text-gray-800 mb-4 border-b pb-2">Rekening Bank</h3>
                <div class="overflow-x-auto">
                    <table class="w-full text-sm">
                        <thead><tr class="border-b border-gray-200">
                            <th class="px-4 py-2 text-left font-medium text-gray-600">No</th>
                            <th class="px-4 py-2 text-left font-medium text-gray-600">Bank</th>
                            <th class="px-4 py-2 text-left font-medium text-gray-600">No. Rekening</th>
                            <th class="px-4 py-2 text-left font-medium text-gray-600">Atas Nama</th>
                        </tr></thead>
                        <tbody class="divide-y divide-gray-100">
                            <tr v-for="(b, i) in vendor.bank_accounts" :key="i">
                                <td class="px-4 py-2 text-gray-500">{{ i + 1 }}</td>
                                <td class="px-4 py-2 font-medium">{{ b.bank_name }}</td>
                                <td class="px-4 py-2 font-mono">{{ b.account_number }}</td>
                                <td class="px-4 py-2">{{ b.account_holder }}</td>
                            </tr>
                        </tbody>
                    </table>
                </div>
            </div>

            <div v-if="vendor.vendor_pos && vendor.vendor_pos.length > 0" class="card p-6">
                <h3 class="text-lg font-semibold text-gray-800 mb-4 border-b pb-2">PO Vendor Terakhir</h3>
                <div class="overflow-x-auto">
                    <table class="w-full text-sm">
                        <thead><tr class="border-b border-gray-200">
                            <th class="px-4 py-2 text-left font-medium text-gray-600">Nomor PO</th>
                            <th class="px-4 py-2 text-left font-medium text-gray-600">Tanggal</th>
                            <th class="px-4 py-2 text-left font-medium text-gray-600">Total</th>
                            <th class="px-4 py-2 text-left font-medium text-gray-600">Status</th>
                        </tr></thead>
                        <tbody class="divide-y divide-gray-100">
                            <tr v-for="po in vendor.vendor_pos" :key="po.id">
                                <td class="px-4 py-2 font-mono font-medium">{{ po.po_number }}</td>
                                <td class="px-4 py-2">{{ formatDate(po.po_date) }}</td>
                                <td class="px-4 py-2 font-mono">Rp {{ Number(po.total_amount).toLocaleString('id-ID') }}</td>
                                <td class="px-4 py-2 capitalize">{{ po.status }}</td>
                            </tr>
                        </tbody>
                    </table>
                </div>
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