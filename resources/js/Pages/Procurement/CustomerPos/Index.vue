<script setup>
import AuthenticatedLayout from '@/Layouts/AuthenticatedLayout.vue';
import SelectInput from '@/Components/SelectInput.vue';
import Pagination from '@/Components/Pagination.vue';
import { usePage, router } from '@inertiajs/vue3';

const props = defineProps({
    items: Object,
    filters: Object,
    statusOptions: Array,
})
const applyFilters = () => {
    const f = { ...props.filters }
    Object.keys(f).forEach(k => { if (f[k] === '' || f[k] === null || f[k] === undefined) delete f[k] })
    router.get(window.location.pathname, f, { preserveState: true, preserveScroll: true, replace: true })
}
;

const detailRoute = 'customer-pos.show';
const editRoute = 'customer-pos.edit';
const createRoute = 'customer-pos.create';
const page = usePage();

const getBadgeClass = (status) => {
    const map = {"draft": "bg-gray-100 text-gray-700", "submitted": "bg-blue-100 text-blue-800", "in_quotation": "bg-purple-100 text-purple-800", "po_received": "bg-indigo-100 text-indigo-800", "completed": "bg-green-100 text-green-800", "cancelled": "bg-red-100 text-red-800", "sent": "bg-blue-100 text-blue-800", "revision": "bg-yellow-100 text-yellow-800", "approved": "bg-green-100 text-green-800", "rejected": "bg-red-100 text-red-800", "active": "bg-green-100 text-green-800", "in_delivery": "bg-blue-100 text-blue-800", "received": "bg-blue-100 text-blue-800", "verified": "bg-purple-100 text-purple-800", "paid": "bg-green-100 text-green-800", "issued": "bg-blue-100 text-blue-800", "confirmed": "bg-green-100 text-green-800", "partially_received": "bg-yellow-100 text-yellow-800", "fully_received": "bg-green-100 text-green-800", "partial": "bg-yellow-100 text-yellow-800", "printed": "bg-indigo-100 text-indigo-800", "in_progress": "bg-blue-100 text-blue-800", "delivered": "bg-green-100 text-green-800", "pending": "bg-gray-100 text-gray-700", "in_transit": "bg-blue-100 text-blue-800", "failed": "bg-red-100 text-red-800"};
    return map[status] || 'bg-gray-100 text-gray-700';
};

const statusOpts = ["draft", "active", "in_delivery", "completed", "cancelled"];
const perPageOpts = [{ value: 10, label: '10' }, { value: 15, label: '15' }, { value: 25, label: '25' }, { value: 50, label: '50' }];
</script>

<template>
    <AuthenticatedLayout>
        <template #header>
            <div class="flex items-center justify-between">
                <h2 class="text-xl font-semibold text-[#1f1e1d]">PO Customer</h2>
                <a :href="route(createRoute)" class="px-3 py-1.5 text-sm font-medium text-white bg-[#0F5C4D] rounded-lg hover:bg-[#0d4d41] transition">
                    + Tambah
                </a>
            </div>
        </template>

        <div class="bg-white rounded-xl border border-[#e5e4df] p-6">
            <div class="flex flex-col md:flex-row gap-4 mb-6">
                <div class="flex-1 max-w-md">
                    <label class="block text-sm font-medium text-[#6b6a68] mb-1">Cari</label>
                    <input type="text" v-model="filters.search" @keyup.enter="applyFilters" placeholder="Cari..."
                           class="w-full px-3 py-2 border border-[#e5e4df] rounded-lg text-sm focus:outline-none focus:ring-2 focus:ring-[#0F5C4D] focus:border-transparent" />
                </div>
                <div class="flex-1 max-w-xs">
                    <label class="block text-sm font-medium text-[#6b6a68] mb-1">Status</label>
                    <SelectInput v-model="filters.status" :options="statusOpts" @change="applyFilters" placeholder="Semua Status" />
                </div>
                <div class="flex-1 max-w-xs">
                    <label class="block text-sm font-medium text-[#6b6a68] mb-1">Per Halaman</label>
                    <SelectInput v-model="filters.per_page" :options="perPageOpts" @change="applyFilters" placeholder="15" />
                </div>
            </div>

            <div class="overflow-x-auto">
                <table class="w-full text-sm">
                    <thead>
                        <tr class="border-b border-[#e5e4df] bg-[#faf9f5]">
                            <th class="px-4 py-3 text-left font-medium text-[#6b6a68]">No. PO</th><th class="px-4 py-3 text-left font-medium text-[#6b6a68]">Tanggal</th><th class="px-4 py-3 text-left font-medium text-[#6b6a68]">Pelanggan</th><th class="px-4 py-3 text-left font-medium text-[#6b6a68]">Kapal</th><th class="px-4 py-3 text-left font-medium text-[#6b6a68]">Due Date</th><th class="px-4 py-3 text-left font-medium text-[#6b6a68]">Total</th><th class="px-4 py-3 text-left font-medium text-[#6b6a68]">Status</th><th class="px-4 py-3 text-right font-medium text-[#6b6a68]">Aksi</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-[#e5e4df]">
                        <tr v-for="item in items.data" :key="item.id" class="hover:bg-[#faf9f5]">
                            <td class="px-4 py-3">{ item.po_number ?? '-' }</td><td class="px-4 py-3">{ item.po_date ?? '-' ? new Date(item.po_date ?? '-').toLocaleDateString("id-ID") : "-" }</td><td class="px-4 py-3">{ item.customer?.name ?? '-' }</td><td class="px-4 py-3">{ item.vessel?.name ?? '-' }</td><td class="px-4 py-3">{ item.delivery_due_date ?? '-' ? new Date(item.delivery_due_date ?? '-').toLocaleDateString("id-ID") : "-" }</td><td class="px-4 py-3 text-right font-mono text-[#0F5C4D]">{ new Intl.NumberFormat("id-ID", {style:"currency",currency:"IDR",minimumFractionDigits:0}).format(item.total_amount ?? '-') }</td><td class="px-4 py-3"><span class="inline-flex px-2 py-1 text-xs font-medium rounded-full" :class="getBadgeClass(item.status)">{ item.status }</span></td><td class="px-4 py-3 text-right"><div class="flex items-center justify-end gap-2"><a :href="route(detailRoute, item)" class="btn-sm btn-secondary">Detail</a><a :href="route(editRoute, item)" class="btn-sm btn-primary">Edit</a></div></td>
                        </tr>
                        <tr v-if="!items.data.length">
                            <td :colspan="8" class="px-4 py-8 text-center text-[#6b6a68]">Tidak ada data</td>
                        </tr>
                    </tbody>
                </table>
            </div>

            <Pagination :links="items.links" v-if="items.last_page > 1" />
        </div>
    </AuthenticatedLayout>
</template>
