<script setup>
import AuthenticatedLayout from '@/Layouts/AuthenticatedLayout.vue';
import SelectInput from '@/Components/SelectInput.vue';
import { useForm } from '@inertiajs/vue3';
import { computed } from 'vue';

const props = defineProps({
    vendorInvoice: { type: Object, required: true },
    vendorPos: { type: Array, default: () => [] },
    vendors: { type: Array, default: () => [] }
});

const vendorsOptions = computed(() => props.vendors.map(o => ({ value: o.id, label: o.code ? `${o.code} - ${o.name}` : (o.name || o.po_number || o.pr_number || o.invoice_number || o.do_number || o.quotation_number || o.id) })));
const vendorPosOptions = computed(() => props.vendorPos.map(o => ({ value: o.id, label: o.code ? `${o.code} - ${o.name}` : (o.name || o.po_number || o.pr_number || o.invoice_number || o.do_number || o.quotation_number || o.id) })));

const form = useForm({
    invoice_number: props.vendorInvoice.invoice_number ?? '',
    invoice_date: props.vendorInvoice.invoice_date ? String(props.vendorInvoice.invoice_date).substring(0, 10) : '',
    received_date: props.vendorInvoice.received_date ? String(props.vendorInvoice.received_date).substring(0, 10) : '',
    vendor_id: props.vendorInvoice.vendor_id ?? '',
    vendor_po_id: props.vendorInvoice.vendor_po_id ?? '',
    amount: props.vendorInvoice.amount ?? 0,
    status: props.vendorInvoice.status ?? '',
    notes: props.vendorInvoice.notes ?? ''
});


const submit = () => form.put(route('vendor-invoices.update', props.vendorInvoice.id));
</script>

<template>
    <AuthenticatedLayout>
        <template #header>
            <div class="flex items-center justify-between">
                <div>
                    <h2 class="text-xl font-semibold text-[#1f1e1d]">Edit Invoice Vendor</h2>
                    <p class="text-xs text-[#6b6a68]">{{ vendorInvoice.invoice_number ?? '' }}</p>
                </div>
                <a :href="route('vendor-invoices.index')" class="px-3 py-1.5 text-sm rounded-lg border border-[#e5e4df] text-[#6b6a68] hover:bg-white transition">Kembali</a>
            </div>
        </template>

        <form @submit.prevent="submit" class="max-w-5xl mx-auto space-y-6">
            <div class="bg-white rounded-xl border border-[#e5e4df] p-6 space-y-4">
                <h3 class="text-base font-semibold text-[#1f1e1d]">Informasi Utama</h3>
                <div class="grid grid-cols-1 md:grid-cols-2 gap-4">
                    <div>
                        <label class="block text-sm font-medium text-[#6b6a68] mb-1">No. Invoice *</label>
                        <input type="text" v-model="form.invoice_number" required class="w-full px-3 py-2 border border-[#e5e4df] rounded-lg text-sm focus:ring-2 focus:ring-[#0F5C4D]" />
                        <span v-if="form.errors.invoice_number" class="text-xs text-red-600">{{ form.errors.invoice_number }}</span>
                    </div>
                    <div>
                        <label class="block text-sm font-medium text-[#6b6a68] mb-1">Tanggal Invoice *</label>
                        <input type="date" v-model="form.invoice_date" required class="w-full px-3 py-2 border border-[#e5e4df] rounded-lg text-sm focus:ring-2 focus:ring-[#0F5C4D]" />
                        <span v-if="form.errors.invoice_date" class="text-xs text-red-600">{{ form.errors.invoice_date }}</span>
                    </div>
                    <div>
                        <label class="block text-sm font-medium text-[#6b6a68] mb-1">Tanggal Diterima *</label>
                        <input type="date" v-model="form.received_date" required class="w-full px-3 py-2 border border-[#e5e4df] rounded-lg text-sm focus:ring-2 focus:ring-[#0F5C4D]" />
                        <span v-if="form.errors.received_date" class="text-xs text-red-600">{{ form.errors.received_date }}</span>
                    </div>
                    <div>
                        <label class="block text-sm font-medium text-[#6b6a68] mb-1">Vendor *</label>
                        <SelectInput v-model="form.vendor_id" :options="vendorsOptions" placeholder="Pilih..." />
                        <span v-if="form.errors.vendor_id" class="text-xs text-red-600">{{ form.errors.vendor_id }}</span>
                    </div>
                    <div>
                        <label class="block text-sm font-medium text-[#6b6a68] mb-1">PO Vendor *</label>
                        <SelectInput v-model="form.vendor_po_id" :options="vendorPosOptions" placeholder="Pilih..." />
                        <span v-if="form.errors.vendor_po_id" class="text-xs text-red-600">{{ form.errors.vendor_po_id }}</span>
                    </div>
                    <div>
                        <label class="block text-sm font-medium text-[#6b6a68] mb-1">Jumlah *</label>
                        <input type="number" v-model.number="form.amount" step="any" class="w-full px-3 py-2 border border-[#e5e4df] rounded-lg text-sm focus:ring-2 focus:ring-[#0F5C4D]" />
                        <span v-if="form.errors.amount" class="text-xs text-red-600">{{ form.errors.amount }}</span>
                    </div>
                    <div>
                        <label class="block text-sm font-medium text-[#6b6a68] mb-1">Status</label>
                        <input type="text" v-model="form.status"  class="w-full px-3 py-2 border border-[#e5e4df] rounded-lg text-sm focus:ring-2 focus:ring-[#0F5C4D]" />
                        <span v-if="form.errors.status" class="text-xs text-red-600">{{ form.errors.status }}</span>
                    </div>
                    <div class="md:col-span-2">
                        <label class="block text-sm font-medium text-[#6b6a68] mb-1">Catatan</label>
                        <textarea v-model="form.notes" rows="3" class="w-full px-3 py-2 border border-[#e5e4df] rounded-lg text-sm focus:ring-2 focus:ring-[#0F5C4D]"></textarea>
                        <span v-if="form.errors.notes" class="text-xs text-red-600">{{ form.errors.notes }}</span>
                    </div>
                </div>
            </div>

            <div class="flex justify-end gap-3">
                <a :href="route('vendor-invoices.index')" class="px-4 py-2 border border-[#e5e4df] rounded-lg text-sm text-[#6b6a68] hover:bg-white transition">Batal</a>
                <button type="submit" :disabled="form.processing" class="px-5 py-2 bg-[#0F5C4D] text-white rounded-lg text-sm font-medium hover:bg-[#0d4d41] transition disabled:opacity-50">
                    {{ form.processing ? 'Menyimpan...' : 'Perbarui' }}
                </button>
            </div>
        </form>
    </AuthenticatedLayout>
</template>