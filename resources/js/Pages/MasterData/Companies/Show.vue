<script setup>
import { computed } from 'vue'
import AuthenticatedLayout from '@/Layouts/AuthenticatedLayout.vue'

const props = defineProps({
    company: Object,
})

const formatDate = (date) => {
    if (!date) return '-'
    return new Date(date).toLocaleDateString('id-ID', {
        day: '2-digit',
        month: 'long',
        year: 'numeric',
    })
}
</script>

<template>
    <AuthenticatedLayout>
        <template #header>
            <div class="flex items-center justify-between">
                <h2 class="text-xl font-semibold text-gray-800">Detail Perusahaan: {{ company.name }}</h2>
                <div class="flex gap-2">
                    <a :href="route('companies.edit', company)" class="btn-primary">Edit</a>
                    <a :href="route('companies.index')" class="btn-secondary">Kembali</a>
                </div>
            </div>
        </template>

        <div class="max-w-4xl mx-auto space-y-6">
            <!-- Info Utama -->
            <div class="card p-6">
                <h3 class="text-lg font-semibold text-gray-800 mb-4 border-b pb-2">Informasi Perusahaan</h3>
                <dl class="grid grid-cols-1 md:grid-cols-3 gap-4 text-sm">
                    <div>
                        <dt class="text-gray-500">Kode</dt>
                        <dd class="font-mono font-medium text-green-800 text-lg">{{ company.code }}</dd>
                    </div>
                    <div>
                        <dt class="text-gray-500">Tipe</dt>
                        <dd class="font-medium">
                            <span class="inline-flex px-2 py-1 text-xs font-medium rounded-full bg-green-100 text-green-800">
                                {{ company.type }}
                            </span>
                        </dd>
                    </div>
                    <div>
                        <dt class="text-gray-500">Status</dt>
                        <dd class="font-medium">
                            <span :class="company.is_active ? 'badge-active' : 'badge-inactive'"
                                  class="inline-flex px-2 py-1 text-xs font-medium rounded-full">
                                {{ company.is_active ? 'Aktif' : 'Nonaktif' }}
                            </span>
                        </dd>
                    </div>
                    <div class="md:col-span-3">
                        <dt class="text-gray-500">Nama Lengkap</dt>
                        <dd class="font-medium text-gray-900">{{ company.name }}</dd>
                    </div>
                    <div class="md:col-span-3">
                        <dt class="text-gray-500">NPWP</dt>
                        <dd class="font-mono text-sm text-gray-700">{{ company.npwp || '-' }}</dd>
                    </div>
                    <div class="md:col-span-3">
                        <dt class="text-gray-500">Alamat</dt>
                        <dd class="text-gray-600">{{ company.address || '-' }}</dd>
                    </div>
                </dl>
            </div>

            <!-- Rekening Bank -->
            <div v-if="company.bank_accounts && company.bank_accounts.length > 0" class="card p-6">
                <h3 class="text-lg font-semibold text-gray-800 mb-4 border-b pb-2">Rekening Bank</h3>
                <div class="overflow-x-auto">
                    <table class="w-full text-sm">
                        <thead>
                            <tr class="border-b border-gray-200">
                                <th class="px-4 py-2 text-left font-medium text-gray-600">No</th>
                                <th class="px-4 py-2 text-left font-medium text-gray-600">Bank</th>
                                <th class="px-4 py-2 text-left font-medium text-gray-600">Nomor Rekening</th>
                                <th class="px-4 py-2 text-left font-medium text-gray-600">Atas Nama</th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-gray-100">
                            <tr v-for="(bank, index) in company.bank_accounts" :key="index">
                                <td class="px-4 py-2 text-gray-500">{{ index + 1 }}</td>
                                <td class="px-4 py-2 font-medium">{{ bank.bank_name }}</td>
                                <td class="px-4 py-2 font-mono">{{ bank.account_number }}</td>
                                <td class="px-4 py-2">{{ bank.account_holder }}</td>
                            </tr>
                        </tbody>
                    </table>
                </div>
            </div>

            <!-- Document Counters -->
            <div v-if="company.document_counters && company.document_counters.length > 0" class="card p-6">
                <h3 class="text-lg font-semibold text-gray-800 mb-4 border-b pb-2">Penomoran Dokumen (Tahun Ini)</h3>
                <div class="overflow-x-auto">
                    <table class="w-full text-sm">
                        <thead>
                            <tr class="border-b border-gray-200">
                                <th class="px-4 py-2 text-left font-medium text-gray-600">Jenis Dokumen</th>
                                <th class="px-4 py-2 text-left font-medium text-gray-600">Nomor Terakhir</th>
                                <th class="px-4 py-2 text-left font-medium text-gray-600">Tahun</th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-gray-100">
                            <tr v-for="counter in company.document_counters" :key="counter.id">
                                <td class="px-4 py-2 capitalize">{{ counter.document_type.replace(/_/g, ' ') }}</td>
                                <td class="px-4 py-2 font-mono text-green-800">{{ counter.last_number }}</td>
                                <td class="px-4 py-2">{{ counter.year }}</td>
                            </tr>
                        </tbody>
                    </table>
                </div>
            </div>

            <!-- Metadata -->
            <div class="card p-6 bg-gray-50">
                <h3 class="text-lg font-semibold text-gray-800 mb-4 border-b pb-2">Metadata</h3>
                <dl class="grid grid-cols-2 gap-4 text-sm text-gray-600">
                    <div>
                        <dt class="text-gray-500">Dibuat</dt>
                        <dd>{{ formatDate(company.created_at) }}</dd>
                    </div>
                    <div>
                        <dt class="text-gray-500">Diupdate</dt>
                        <dd>{{ formatDate(company.updated_at) }}</dd>
                    </div>
                    <div v-if="company.deleted_at">
                        <dt class="text-gray-500">Dihapus</dt>
                        <dd class="text-red-600">{{ formatDate(company.deleted_at) }}</dd>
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