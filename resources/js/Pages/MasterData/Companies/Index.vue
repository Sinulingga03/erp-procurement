<script setup>
import { onMounted, ref, computed } from 'vue'
import { usePage, router } from '@inertiajs/vue3'
import AuthenticatedLayout from '@/Layouts/AuthenticatedLayout.vue'
import Pagination from '@/Components/Pagination.vue'

const props = defineProps({
    companies: Object,
    filters: Object,
})

const search = ref(props.filters.search || '')
const statusFilter = ref(props.filters.status || '')
const perPage = ref(props.filters.per_page || 15)

const fetchCompanies = (page = 1) => {
    router.get(route('companies.index'), {
        search: search.value,
        status: statusFilter.value,
        per_page: perPage.value,
        page,
    }, {
        preserveState: true,
        preserveScroll: true,
        replace: true,
    })
}

const deleteCompany = (company) => {
    if (!confirm(`Hapus perusahaan "${company.name}"? Data akan di-soft-delete.`)) return
    router.delete(route('companies.destroy', company), {
        preserveState: true,
        onSuccess: () => fetchCompanies(),
    })
}

const toggleActive = (company) => {
    router.patch(route('companies.toggle-active', company), {}, {
        preserveState: true,
    })
}
</script>

<template>
    <AuthenticatedLayout>
        <template #header>
            <div class="flex items-center justify-between">
                <h2 class="text-xl font-semibold text-gray-800">Data Perusahaan (PT / CV)</h2>
                <a href="/companies/create" class="btn-primary">Tambah Perusahaan</a>
            </div>
        </template>

        <div class="card p-4 mb-6">
            <form @submit.prevent="fetchCompanies" class="flex flex-wrap gap-4 items-end">
                <div class="flex-1 min-w-[250px]">
                    <label class="block text-sm font-medium text-gray-700 mb-1">Cari</label>
                    <input type="text" v-model="search" placeholder="Kode, nama, NPWP..."
                           class="input-field w-full" />
                </div>
                <div class="min-w-[180px]">
                    <label class="block text-sm font-medium text-gray-700 mb-1">Status</label>
                    <select v-model="statusFilter" class="input-field w-full">
                        <option value="">Semua</option>
                        <option value="active">Aktif</option>
                        <option value="inactive">Nonaktif</option>
                    </select>
                </div>
                <div class="min-w-[120px]">
                    <label class="block text-sm font-medium text-gray-700 mb-1">Per Halaman</label>
                    <select v-model="perPage" class="input-field w-full" @change="fetchCompanies">
                        <option :value="10">10</option>
                        <option :value="15">15</option>
                        <option :value="25">25</option>
                        <option :value="50">50</option>
                    </select>
                </div>
                <button type="submit" class="btn-primary h-fit">Filter</button>
                <a :href="route('companies.index')" class="btn-secondary h-fit">Reset</a>
            </form>
        </div>

        <div class="card overflow-hidden">
            <div class="overflow-x-auto">
                <table class="w-full text-sm">
                    <thead class="bg-gray-50 border-b border-gray-200">
                        <tr>
                            <th class="px-4 py-3 text-left font-medium text-gray-600 w-10">#</th>
                            <th class="px-4 py-3 text-left font-medium text-gray-600">Kode</th>
                            <th class="px-4 py-3 text-left font-medium text-gray-600">Nama Perusahaan</th>
                            <th class="px-4 py-3 text-left font-medium text-gray-600">Tipe</th>
                            <th class="px-4 py-3 text-left font-medium text-gray-600">NPWP</th>
                            <th class="px-4 py-3 text-left font-medium text-gray-600">Alamat</th>
                            <th class="px-4 py-3 text-left font-medium text-gray-600 w-24">Status</th>
                            <th class="px-4 py-3 text-left font-medium text-gray-600 w-40">Aksi</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-gray-100">
                        <tr v-for="(company, index) in companies.data" :key="company.id">
                            <td class="px-4 py-3 text-gray-500">
                                {{ (companies.current_page - 1) * companies.per_page + index + 1 }}
                            </td>
                            <td class="px-4 py-3 font-mono font-medium text-green-800">{{ company.code }}</td>
                            <td class="px-4 py-3 font-medium text-gray-900">{{ company.name }}</td>
                            <td class="px-4 py-3">
                                <span class="inline-flex px-2 py-1 text-xs font-medium rounded-full bg-green-100 text-green-800">
                                    {{ company.type }}
                                </span>
                            </td>
                            <td class="px-4 py-3 text-gray-700 font-mono text-sm">{{ company.npwp || '-' }}</td>
                            <td class="px-4 py-3 text-gray-600 max-w-xs truncate">{{ company.address || '-' }}</td>
                            <td class="px-4 py-3">
                                <span :class="company.is_active ? 'badge-active' : 'badge-inactive'"
                                      class="inline-flex px-2 py-1 text-xs font-medium rounded-full">
                                    {{ company.is_active ? 'Aktif' : 'Nonaktif' }}
                                </span>
                            </td>
                            <td class="px-4 py-3">
                                <div class="flex items-center gap-2">
                                    <a :href="route('companies.edit', company)"
                                       class="text-green-700 hover:text-green-900 text-sm font-medium">Edit</a>
                                    <button @click="toggleActive(company)"
                                            :class="company.is_active ? 'text-yellow-600 hover:text-yellow-800' : 'text-green-600 hover:text-green-800'"
                                            class="text-sm font-medium">
                                        {{ company.is_active ? 'Nonaktifkan' : 'Aktifkan' }}
                                    </button>
                                    <button @click="deleteCompany(company)"
                                            class="text-red-600 hover:text-red-800 text-sm font-medium">Hapus</button>
                                </div>
                            </td>
                        </tr>
                        <tr v-if="companies.data.length === 0">
                            <td colspan="8" class="px-4 py-8 text-center text-gray-500">Belum ada data perusahaan</td>
                        </tr>
                    </tbody>
                </table>
            </div>

            <div v-if="companies.last_page > 1" class="px-4 py-3 border-t border-gray-100">
                <Pagination :current-page="companies.current_page"
                            :last-page="companies.last_page"
                            @page-change="fetchCompanies" />
            </div>
        </div>
    </AuthenticatedLayout>
</template>

<style scoped>
.input-field {
    @apply border-gray-300 rounded-md shadow-sm focus:border-green-600 focus:ring-green-600 px-3 py-2 text-sm;
}
.btn-primary {
    @apply inline-flex items-center px-4 py-2 bg-green-700 text-white text-sm font-medium rounded-md hover:bg-green-800 transition-colors;
}
.btn-secondary {
    @apply inline-flex items-center px-4 py-2 border border-gray-300 text-gray-700 text-sm font-medium rounded-md hover:bg-gray-50 transition-colors;
}
.badge-active { @apply bg-green-100 text-green-800; }
.badge-inactive { @apply bg-gray-100 text-gray-600; }
.card { @apply bg-white rounded-lg shadow-sm border border-gray-100; }
</style>