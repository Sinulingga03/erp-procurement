<script setup>
import AuthenticatedLayout from '@/Layouts/AuthenticatedLayout.vue';
import SelectInput from '@/Components/SelectInput.vue';
import { useForm } from '@inertiajs/vue3';
import { computed } from 'vue';

const props = defineProps({
    delivery: { type: Object, required: true },
    deliveryOrders: { type: Array, default: () => [] }
});

const deliveryOrdersOptions = computed(() => props.deliveryOrders.map(o => ({ value: o.id, label: o.code ? `${o.code} - ${o.name}` : (o.name || o.po_number || o.pr_number || o.invoice_number || o.do_number || o.quotation_number || o.id) })));

const form = useForm({
    delivery_order_id: props.delivery.delivery_order_id ?? '',
    departed_at: props.delivery.departed_at ? String(props.delivery.departed_at).replace(' ', 'T').substring(0, 16) : '',
    arrived_at: props.delivery.arrived_at ? String(props.delivery.arrived_at).replace(' ', 'T').substring(0, 16) : '',
    status: props.delivery.status ?? '',
    handover_notes: props.delivery.handover_notes ?? ''
});


const submit = () => form.put(route('deliveries.update', props.delivery.id));
</script>

<template>
    <AuthenticatedLayout>
        <template #header>
            <div class="flex items-center justify-between">
                <div>
                    <h2 class="text-xl font-semibold text-[#1f1e1d]">Edit Pengantaran</h2>
                    <p class="text-xs text-[#6b6a68]">{{ delivery.id ?? '' }}</p>
                </div>
                <a :href="route('deliveries.index')" class="px-3 py-1.5 text-sm rounded-lg border border-[#e5e4df] text-[#6b6a68] hover:bg-white transition">Kembali</a>
            </div>
        </template>

        <form @submit.prevent="submit" class="max-w-5xl mx-auto space-y-6">
            <div class="bg-white rounded-xl border border-[#e5e4df] p-6 space-y-4">
                <h3 class="text-base font-semibold text-[#1f1e1d]">Informasi Utama</h3>
                <div class="grid grid-cols-1 md:grid-cols-2 gap-4">
                    <div>
                        <label class="block text-sm font-medium text-[#6b6a68] mb-1">Delivery Order *</label>
                        <SelectInput v-model="form.delivery_order_id" :options="deliveryOrdersOptions" placeholder="Pilih..." />
                        <span v-if="form.errors.delivery_order_id" class="text-xs text-red-600">{{ form.errors.delivery_order_id }}</span>
                    </div>
                    <div>
                        <label class="block text-sm font-medium text-[#6b6a68] mb-1">Waktu Berangkat</label>
                        <input type="datetime-local" v-model="form.departed_at" class="w-full px-3 py-2 border border-[#e5e4df] rounded-lg text-sm focus:ring-2 focus:ring-[#0F5C4D]" />
                        <span v-if="form.errors.departed_at" class="text-xs text-red-600">{{ form.errors.departed_at }}</span>
                    </div>
                    <div>
                        <label class="block text-sm font-medium text-[#6b6a68] mb-1">Waktu Tiba</label>
                        <input type="datetime-local" v-model="form.arrived_at" class="w-full px-3 py-2 border border-[#e5e4df] rounded-lg text-sm focus:ring-2 focus:ring-[#0F5C4D]" />
                        <span v-if="form.errors.arrived_at" class="text-xs text-red-600">{{ form.errors.arrived_at }}</span>
                    </div>
                    <div>
                        <label class="block text-sm font-medium text-[#6b6a68] mb-1">Status *</label>
                        <input type="text" v-model="form.status" required class="w-full px-3 py-2 border border-[#e5e4df] rounded-lg text-sm focus:ring-2 focus:ring-[#0F5C4D]" />
                        <span v-if="form.errors.status" class="text-xs text-red-600">{{ form.errors.status }}</span>
                    </div>
                    <div class="md:col-span-2">
                        <label class="block text-sm font-medium text-[#6b6a68] mb-1">Catatan Serah Terima</label>
                        <textarea v-model="form.handover_notes" rows="3" class="w-full px-3 py-2 border border-[#e5e4df] rounded-lg text-sm focus:ring-2 focus:ring-[#0F5C4D]"></textarea>
                        <span v-if="form.errors.handover_notes" class="text-xs text-red-600">{{ form.errors.handover_notes }}</span>
                    </div>
                </div>
            </div>

            <div class="flex justify-end gap-3">
                <a :href="route('deliveries.index')" class="px-4 py-2 border border-[#e5e4df] rounded-lg text-sm text-[#6b6a68] hover:bg-white transition">Batal</a>
                <button type="submit" :disabled="form.processing" class="px-5 py-2 bg-[#0F5C4D] text-white rounded-lg text-sm font-medium hover:bg-[#0d4d41] transition disabled:opacity-50">
                    {{ form.processing ? 'Menyimpan...' : 'Perbarui' }}
                </button>
            </div>
        </form>
    </AuthenticatedLayout>
</template>