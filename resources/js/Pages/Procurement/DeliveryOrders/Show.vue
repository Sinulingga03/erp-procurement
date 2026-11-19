<script setup>
import AuthenticatedLayout from '@/Layouts/AuthenticatedLayout.vue';

const props = defineProps({
    deliveryOrder: { type: Object, required: true },
});

const formatDate = (val) => val ? new Date(val).toLocaleDateString('id-ID', { day: '2-digit', month: 'short', year: 'numeric' }) : '-';
const formatDateTime = (val) => val ? new Date(val).toLocaleString('id-ID', { day: '2-digit', month: 'short', year: 'numeric', hour: '2-digit', minute: '2-digit' }) : '-';
const formatCurrency = (val) => new Intl.NumberFormat('id-ID', { style: 'currency', currency: 'IDR', minimumFractionDigits: 0 }).format(val || 0);

const getBadgeClass = (status) => {
    const map = {
        draft: 'bg-gray-100 text-gray-700', submitted: 'bg-blue-100 text-blue-800',
        sent: 'bg-blue-100 text-blue-800', received: 'bg-blue-100 text-blue-800',
        in_quotation: 'bg-purple-100 text-purple-800', in_delivery: 'bg-blue-100 text-blue-800',
        in_progress: 'bg-blue-100 text-blue-800', in_transit: 'bg-blue-100 text-blue-800',
        approved: 'bg-green-100 text-green-800', accepted: 'bg-green-100 text-green-800',
        active: 'bg-green-100 text-green-800', completed: 'bg-green-100 text-green-800',
        delivered: 'bg-green-100 text-green-800', paid: 'bg-green-100 text-green-800',
        verified: 'bg-purple-100 text-purple-800', issued: 'bg-indigo-100 text-indigo-800',
        confirmed: 'bg-green-100 text-green-800', partial: 'bg-yellow-100 text-yellow-800',
        revision: 'bg-yellow-100 text-yellow-800', rejected: 'bg-red-100 text-red-800',
        cancelled: 'bg-red-100 text-red-800', failed: 'bg-red-100 text-red-800',
        pending: 'bg-gray-100 text-gray-700', printed: 'bg-indigo-100 text-indigo-800',
    };
    return map[status] || 'bg-gray-100 text-gray-700';
};
</script>

<template>
    <AuthenticatedLayout>
        <template #header>
            <div class="flex items-center justify-between">
                <div>
                    <div class="flex items-center gap-3">
                        <h2 class="text-xl font-semibold text-[#1f1e1d]">{{ deliveryOrder.do_number ?? '-' }}</h2>
                        <span v-if="deliveryOrder.status" class="inline-flex px-2 py-0.5 text-xs font-medium rounded-full" :class="getBadgeClass(deliveryOrder.status)">
                            {{ deliveryOrder.status }}
                        </span>
                    </div>
                    <p class="text-xs text-[#6b6a68]">Dibuat: {{ formatDate(deliveryOrder.created_at) }}</p>
                </div>
                <div class="flex items-center gap-2">
                    <a :href="route('print.delivery-order', deliveryOrder.id)" target="_blank" class="px-3 py-1.5 text-sm rounded-lg border border-[#e5e4df] text-[#6b6a68] hover:bg-white transition flex items-center gap-1.5">
                        <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M17 17h2a2 2 0 002-2v-4a2 2 0 00-2-2H5a2 2 0 00-2 2v4a2 2 0 002 2h2m2 4h6a2 2 0 002-2v-4H7v4a2 2 0 002 2zm8-12V5a2 2 0 00-2-2H9a2 2 0 00-2 2v4h10z" /></svg>
                        Cetak
                    </a>
                    <a :href="route('delivery-orders.edit', deliveryOrder.id)" class="px-3 py-1.5 text-sm font-medium text-white bg-[#0F5C4D] rounded-lg hover:bg-[#0d4d41] transition">Edit</a>
                    <a :href="route('delivery-orders.index')" class="px-3 py-1.5 text-sm rounded-lg border border-[#e5e4df] text-[#6b6a68] hover:bg-white transition">Kembali</a>
                </div>
            </div>
        </template>

        <div class="max-w-5xl mx-auto space-y-6">
            <div class="bg-white rounded-xl border border-[#e5e4df] p-6">
                <h3 class="text-base font-semibold text-[#1f1e1d] mb-4">Informasi</h3>
                <dl class="grid grid-cols-1 md:grid-cols-2 lg:grid-cols-4 gap-4 text-sm">
                    <div>
                        <dt class="text-[#6b6a68]">Tanggal DO</dt>
                        <dd class="font-medium text-[#1f1e1d]">{{ formatDate(deliveryOrder.do_date) }}</dd>
                    </div>
                    <div>
                        <dt class="text-[#6b6a68]">Perusahaan</dt>
                        <dd class="font-medium text-[#1f1e1d]">{{ deliveryOrder.company?.name ?? '-' }}</dd>
                    </div>
                    <div>
                        <dt class="text-[#6b6a68]">Pelanggan</dt>
                        <dd class="font-medium text-[#1f1e1d]">{{ deliveryOrder.customer?.name ?? '-' }}</dd>
                    </div>
                    <div>
                        <dt class="text-[#6b6a68]">Kapal</dt>
                        <dd class="font-medium text-[#1f1e1d]">{{ deliveryOrder.vessel?.name ?? '-' }}</dd>
                    </div>
                    <div>
                        <dt class="text-[#6b6a68]">PO Customer</dt>
                        <dd class="font-medium text-[#1f1e1d]">{{ deliveryOrder.customer_po?.po_number ?? '-' }}</dd>
                    </div>
                    <div>
                        <dt class="text-[#6b6a68]">Tujuan</dt>
                        <dd class="font-medium text-[#1f1e1d]">{{ deliveryOrder.delivery_destination_type ?? '-' }}</dd>
                    </div>
                    <div>
                        <dt class="text-[#6b6a68]">Driver</dt>
                        <dd class="font-medium text-[#1f1e1d]">{{ deliveryOrder.driver_name ?? '-' }}</dd>
                    </div>
                    <div>
                        <dt class="text-[#6b6a68]">No. HP</dt>
                        <dd class="font-medium text-[#1f1e1d]">{{ deliveryOrder.driver_phone ?? '-' }}</dd>
                    </div>
                    <div>
                        <dt class="text-[#6b6a68]">Penerima</dt>
                        <dd class="font-medium text-[#1f1e1d]">{{ deliveryOrder.recipient_name ?? '-' }}</dd>
                    </div>
                    <div>
                        <dt class="text-[#6b6a68]">Catatan</dt>
                        <dd class="font-medium text-[#1f1e1d]">{{ deliveryOrder.notes ?? '-' }}</dd>
                    </div>
                </dl>
            </div>

            <div class="bg-white rounded-xl border border-[#e5e4df] p-6">
                <h3 class="text-base font-semibold text-[#1f1e1d] mb-4">Daftar Item</h3>
                <div class="overflow-x-auto">
                    <table class="w-full text-sm">
                        <thead><tr class="border-b border-[#e5e4df] bg-[#faf9f5]"><th class="px-4 py-2 text-left font-medium text-[#6b6a68]">No</th><th class="px-4 py-2 text-left font-medium text-[#6b6a68]">Item</th><th class="px-4 py-2 text-right font-medium text-[#6b6a68]">Qty</th><th class="px-4 py-2 text-left font-medium text-[#6b6a68]">Catatan</th></tr></thead>
                        <tbody class="divide-y divide-[#e5e4df]">
                            <tr v-for="(it, idx) in deliveryOrder.items" :key="it.id || idx">
                                <td class="px-4 py-2 text-[#6b6a68]">{{ idx + 1 }}</td><td class="px-4 py-2 font-medium text-[#1f1e1d]">{{ it.item?.name ?? it.item_id }}</td><td class="px-4 py-2 text-right font-mono">{{ it.quantity }}</td><td class="px-4 py-2 text-[#1f1e1d]">{{ it.notes ?? "-" }}</td>
                            </tr>
                            <tr v-if="!deliveryOrder.items?.length">
                                <td colspan="4" class="px-4 py-6 text-center text-[#6b6a68]">Tidak ada item</td>
                            </tr>
                        </tbody>
                    </table>
                </div>
            </div>
        </div>
    </AuthenticatedLayout>
</template>