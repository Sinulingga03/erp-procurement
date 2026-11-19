<script setup>
import AuthenticatedLayout from '@/Layouts/AuthenticatedLayout.vue';

const props = defineProps({
    delivery: { type: Object, required: true },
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
                        <h2 class="text-xl font-semibold text-[#1f1e1d]">{{ delivery.id ?? '-' }}</h2>
                        <span v-if="delivery.status" class="inline-flex px-2 py-0.5 text-xs font-medium rounded-full" :class="getBadgeClass(delivery.status)">
                            {{ delivery.status }}
                        </span>
                    </div>
                    <p class="text-xs text-[#6b6a68]">DO: {{ delivery.delivery_order?.do_number ?? delivery.delivery_order_id }}</p>
                </div>
                <div class="flex items-center gap-2">

                    <a :href="route('deliveries.edit', delivery.id)" class="px-3 py-1.5 text-sm font-medium text-white bg-[#0F5C4D] rounded-lg hover:bg-[#0d4d41] transition">Edit</a>
                    <a :href="route('deliveries.index')" class="px-3 py-1.5 text-sm rounded-lg border border-[#e5e4df] text-[#6b6a68] hover:bg-white transition">Kembali</a>
                </div>
            </div>
        </template>

        <div class="max-w-5xl mx-auto space-y-6">
            <div class="bg-white rounded-xl border border-[#e5e4df] p-6">
                <h3 class="text-base font-semibold text-[#1f1e1d] mb-4">Informasi</h3>
                <dl class="grid grid-cols-1 md:grid-cols-2 lg:grid-cols-4 gap-4 text-sm">
                    <div>
                        <dt class="text-[#6b6a68]">Delivery Order</dt>
                        <dd class="font-medium text-[#1f1e1d]">{{ delivery.delivery_order?.do_number ?? '-' }}</dd>
                    </div>
                    <div>
                        <dt class="text-[#6b6a68]">Pelanggan</dt>
                        <dd class="font-medium text-[#1f1e1d]">{{ delivery.delivery_order?.customer?.name ?? '-' }}</dd>
                    </div>
                    <div>
                        <dt class="text-[#6b6a68]">Berangkat</dt>
                        <dd class="font-medium text-[#1f1e1d]">{{ formatDateTime(delivery.departed_at) }}</dd>
                    </div>
                    <div>
                        <dt class="text-[#6b6a68]">Tiba</dt>
                        <dd class="font-medium text-[#1f1e1d]">{{ formatDateTime(delivery.arrived_at) }}</dd>
                    </div>
                    <div>
                        <dt class="text-[#6b6a68]">Catatan</dt>
                        <dd class="font-medium text-[#1f1e1d]">{{ delivery.handover_notes ?? '-' }}</dd>
                    </div>
                </dl>
            </div>

        </div>
    </AuthenticatedLayout>
</template>